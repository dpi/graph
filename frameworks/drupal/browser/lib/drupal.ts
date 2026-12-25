import { expect, type Locator, type Page } from '@playwright/test';
import { named } from './named';

/** A bundle by entity type, which gives the URL of the "Manage fields" page. */
export type Bundle =
  | { node: string }
  | { paragraph: string }
  | { media: string }
  | { block: string }
  | { vocabulary: string };

/** The settings of a field, as entered in the "Add field" dialog. */
export interface FieldSpec {
  /** The field label, e.g. "Speakers". */
  label: string;
  /** The card clicked on "Add field", e.g. "Reference", "Plain text", "Paragraphs". */
  group: string;
  /** The radio chosen in the first dialog step, e.g. "Short text", "Content", "Datetime". */
  type?: string;
  /** Allows any number of values. */
  unlimited?: boolean;
  required?: boolean;
  /** The bundles a reference field can point to: content types, media types, paragraph types or vocabularies. */
  targets?: string[];
  /**
   * The entity types a dynamic entity reference field can point to, each with bundles.
   *
   * For example, `{ Content: ['Event'], Media: ['Image'] }`. Only for the type "Dynamic entity reference".
   */
  entityTypes?: Record<string, string[]>;
}

function fieldsUrl(bundle: Bundle): string {
  if ('node' in bundle) return `/admin/structure/types/manage/${bundle.node}/fields`;
  if ('paragraph' in bundle) return `/admin/structure/paragraphs_type/${bundle.paragraph}/fields`;
  if ('block' in bundle) return `/admin/structure/block-content/manage/${bundle.block}/fields`;
  if ('vocabulary' in bundle) return `/admin/structure/taxonomy/manage/${bundle.vocabulary}/overview/fields`;
  return `/admin/structure/media/manage/${bundle.media}/fields`;
}

/**
 * Builds the site through the admin UI, one step per method.
 *
 * Each method is a step as a person would describe the step: "enable Paragraphs", "add a content type called
 * Event", "add a Speakers field". Every method drives the real admin UI (no Drush, no API calls) and ends with an
 * assertion that Drupal confirmed the change.
 */
export class Drupal {
  constructor(readonly page: Page) {}

  // ---------------------------------------------------------------- assertions

  /** Asserts Drupal showed a status message containing the text. */
  async expectStatus(text: string | RegExp) {
    await expect(this.page.getByRole('status', { name: 'Status message' })).toContainText(text);
  }

  /** Asserts no error message is shown on the page. */
  async expectNoErrors() {
    await expect(this.page.getByRole('alert', { name: 'Error message' })).toHaveCount(0);
  }

  /** Waits for the Drupal jQuery AJAX requests (field widgets, dialogs) to finish. */
  async waitForAjax() {
    await this.page.waitForFunction(() => !(window as any).jQuery || (window as any).jQuery.active === 0);
    await expect(this.page.locator('.ajax-progress')).toHaveCount(0);
  }

  /** Waits for the machine name preview that Drupal JavaScript generates from a label. */
  async waitForMachineName(scope: Locator | Page = this.page) {
    await expect(scope.locator('.machine-name-value').first()).not.toBeEmpty();
  }

  // ---------------------------------------------------------------- themes

  /** Installs a theme and makes it the administration theme, including for content editing. */
  async setAdminTheme(name: string) {
    const page = this.page;
    await page.goto('/admin/appearance');
    const theme = page.locator('.theme-selector').filter({ has: page.getByRole('heading', { name: new RegExp(`^${name} `) }) });
    await theme.getByRole('link', { name: 'Install', exact: true }).click();
    await this.expectStatus(`The ${name} theme has been installed.`);
    await page.getByRole('combobox', { name: 'Administration theme' }).selectOption({ label: name });
    await page.getByRole('checkbox', { name: 'Use the administration theme when editing or creating content' }).check();
    await page.getByRole('button', { name: 'Save configuration' }).click();
    await this.expectStatus('The configuration options have been saved.');
    // Admin pages now render in the theme. Gin adds gin--* classes to <body>.
    await page.reload();
    await expect(page.locator('body')).toHaveClass(new RegExp(`\\b${name.toLowerCase()}--`));
  }

  // ---------------------------------------------------------------- site

  /** Makes a path (`/node/12`) the front page of the site, in Basic site settings. */
  async setFrontPage(path: string) {
    const page = this.page;
    await page.goto('/admin/config/system/site-information');
    const field = page.getByRole('textbox', { name: named('Default front page') });
    await field.fill(path);
    await page.getByRole('button', { name: 'Save configuration' }).locator('visible=true').first().click();
    await this.expectStatus('The configuration options have been saved.');
    await expect(field).toHaveValue(path);
  }

  // ---------------------------------------------------------------- modules

  /** Enables modules on the Extend page, confirming any extra dependencies. */
  async enableModules(names: string[]) {
    const page = this.page;
    await page.goto('/admin/modules');
    for (const name of names) {
      await page.getByRole('checkbox', { name, exact: true }).check();
    }
    await page.getByRole('button', { name: 'Install' }).click();
    // Drupal either installs straight away or first asks to add missing dependencies.
    const confirm = page.getByRole('heading', { name: /Some required modules must be/ });
    const status = page.getByRole('status', { name: 'Status message' });
    await expect(confirm.or(status)).toBeVisible();
    if (await confirm.isVisible()) {
      await page.getByRole('button', { name: 'Continue' }).click();
    }
    await this.expectStatus(/been (installed|enabled)/);
    await page.goto('/admin/modules');
    for (const name of names) {
      await expect(page.getByRole('checkbox', { name, exact: true })).toBeChecked();
    }
  }

  // ---------------------------------------------------------------- text formats

  /**
   * Runs an action that makes Drupal send a form AJAX request, and waits for the reply.
   * CKEditor 5's admin UI debounces its requests, so an idle jQuery alone is not enough.
   */
  private async withAjax(action: () => Promise<void>) {
    const reply = this.page.waitForResponse((r) => r.url().includes('ajax_form=1'));
    await action();
    await reply;
    await this.waitForAjax();
  }

  /**
   * Adds a text format that uses CKEditor 5.
   *
   * Checks the roles, moves toolbar buttons from "Available buttons" to "Active toolbar" with the keyboard (focus,
   * then Down arrow), and enables filters.
   */
  async addCkeditorFormat(name: string, options: { roles: string[]; buttons: string[]; filters: string[] }) {
    const page = this.page;
    await page.goto('/admin/config/content/formats/add');
    await page.getByRole('textbox', { name: named('Name') }).fill(name);
    await this.waitForMachineName();
    for (const role of options.roles) {
      await page.getByRole('group', { name: 'Roles' }).getByRole('checkbox', { name: role, exact: true }).check();
    }
    await this.withAjax(() =>
      page.getByRole('combobox', { name: 'Text editor' }).selectOption({ label: 'CKEditor 5' }).then(() => {}));

    const available = page.getByRole('listbox', { name: 'Available buttons' });
    const active = page.getByRole('listbox', { name: 'Active toolbar' });
    for (const button of options.buttons) {
      const option = available.getByRole('option', { name: new RegExp(`^available button ${button}\\.`) });
      await this.withAjax(async () => {
        await option.focus();
        await option.press('ArrowDown');
      });
      await expect(active.getByRole('option', { name: new RegExp(`^active button ${button}\\.`) })).toBeVisible();
    }
    for (const filter of options.filters) {
      await this.withAjax(() => page.getByRole('checkbox', { name: filter, exact: true }).check());
    }

    await page.getByRole('button', { name: 'Save configuration' }).locator('visible=true').first().click();
    await this.expectStatus(`Added text format ${name}.`);
  }

  /** Adds a text format without a text editor, with the named filters enabled and no role. */
  async addTextFormat(name: string, options: { filters: string[] }) {
    const page = this.page;
    await page.goto('/admin/config/content/formats/add');
    await page.getByRole('textbox', { name: named('Name') }).fill(name);
    await this.waitForMachineName();
    for (const filter of options.filters) {
      await page.getByRole('checkbox', { name: filter, exact: true }).check();
    }
    await page.getByRole('button', { name: 'Save configuration' }).locator('visible=true').first().click();
    await this.expectStatus(`Added text format ${name}.`);
  }

  /**
   * Configures the Embed media filter of a text format, by format machine name.
   *
   * The filter renders <drupal-media>. Sets the view mode that media is shown in, and the media types that the media
   * library of the Drupal media button offers.
   */
  async configureMediaEmbed(format: string, options: { defaultViewMode: string; mediaTypes: string[] }) {
    const page = this.page;
    // The filter settings are in a vertical tab. The tab links to a pane, which has no accessible name.
    const open = async () => {
      await page.goto(`/admin/config/content/formats/manage/${format}`);
      const tab = page.getByRole('link', { name: /^Embed media/ });
      await tab.click();
      return page.locator(String(await tab.getAttribute('href')));
    };
    let settings = await open();
    await settings.getByRole('combobox', { name: named('Default view mode') }).selectOption({ label: options.defaultViewMode });
    const types = () => settings.getByRole('group', { name: 'Media types selectable in the Media Library' });
    for (const type of options.mediaTypes) {
      await types().getByRole('checkbox', { name: type, exact: true }).check();
    }
    await this.waitForAjax();
    await page.getByRole('button', { name: 'Save configuration' }).locator('visible=true').first().click();
    await this.expectStatus(/The text format .+ has been updated\./);

    settings = await open();
    await expect(settings.getByRole('combobox', { name: named('Default view mode') }).locator('option:checked'))
      .toHaveText(options.defaultViewMode);
    for (const type of options.mediaTypes) {
      await expect(types().getByRole('checkbox', { name: type, exact: true })).toBeChecked();
    }
  }

  /**
   * Sets the HTML tags that the Source button of a text format can write, by format machine name.
   *
   * The tags go in "Manually editable HTML tags" of the Source editing settings (e.g. `<video src poster>`), for HTML
   * that no other button makes. The allowed HTML of the format includes the tags too.
   */
  async configureSourceEditing(format: string, tags: string) {
    const page = this.page;
    const open = async () => {
      await page.goto(`/admin/config/content/formats/manage/${format}`);
      const tab = page.getByRole('link', { name: /^Source editing/ });
      await tab.click();
      return page.locator(String(await tab.getAttribute('href')));
    };
    await this.withAjax(async () => {
      await (await open()).getByRole('textbox', { name: named('Manually editable HTML tags') }).fill(tags);
      // The editor settings apply the tags when focus leaves the field.
      await page.keyboard.press('Tab');
    });
    await page.getByRole('button', { name: 'Save configuration' }).locator('visible=true').first().click();
    await this.expectStatus(/The text format .+ has been updated\./);

    // Drupal saves the tags sorted, so the tags are compared in any order.
    const sorted = (value: string) => value.split(/(?<=>)\s+(?=<)/).sort();
    const saved = await (await open()).getByRole('textbox', { name: named('Manually editable HTML tags') }).inputValue();
    expect(sorted(saved)).toEqual(sorted(tags));
  }

  /**
   * Adds an Entity Embed button for an entity type, e.g. "Content".
   *
   * CKEditor 5 gets a toolbar button of the same name. The button embeds an entity of the type in rich text, as
   * <drupal-entity>.
   */
  async addEmbedButton(label: string, entityType: string) {
    const page = this.page;
    await page.goto('/admin/config/content/embed/button/add');
    await page.getByRole('textbox', { name: named('Label') }).fill(label);
    await this.waitForMachineName();
    await this.withAjax(() =>
      page.getByRole('combobox', { name: named('Embed type') }).selectOption({ label: 'Entity' }).then(() => {}));
    await this.withAjax(() =>
      page.getByRole('combobox', { name: named('Entity type') }).selectOption({ label: entityType }).then(() => {}));
    await page.getByRole('button', { name: 'Save', exact: true }).locator('visible=true').first().click();
    await this.expectStatus(`The embed button ${label} has been added.`);
  }

  // ---------------------------------------------------------------- bundles

  async addContentType(name: string, description = '') {
    const page = this.page;
    await page.goto('/admin/structure/types/add');
    await page.getByRole('textbox', { name: named('Name') }).fill(name);
    await this.waitForMachineName();
    if (description) await page.getByRole('textbox', { name: 'Description' }).fill(description);
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await this.expectStatus(`The content type ${name} has been added.`);
  }

  /** Adds a media type backed by a media source such as "Image" or "File". */
  async addMediaType(name: string, source: string, description = '') {
    const page = this.page;
    await page.goto('/admin/structure/media/add');
    await page.getByRole('textbox', { name: named('Name') }).fill(name);
    await this.waitForMachineName();
    if (description) await page.getByRole('textbox', { name: 'Description' }).fill(description);
    await page.getByRole('combobox', { name: named('Media source') }).selectOption({ label: source });
    await this.waitForAjax();
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await this.expectStatus(`The media type ${name} has been added.`);
  }

  async addParagraphType(label: string, description = '') {
    const page = this.page;
    await page.goto('/admin/structure/paragraphs_type/add');
    await page.getByRole('textbox', { name: named('Label') }).fill(label);
    await this.waitForMachineName();
    if (description) await page.getByRole('textbox', { name: 'Description' }).fill(description);
    await page.getByRole('button', { name: 'Save and manage fields' }).click();
    await this.expectStatus(`Saved the ${label} Paragraphs type.`);
  }

  /** Adds a block type, a bundle of block content. Layout Builder places block content as inline blocks. */
  async addBlockType(label: string, description = '') {
    const page = this.page;
    await page.goto('/admin/structure/block-content/add');
    await page.getByRole('textbox', { name: named('Label') }).fill(label);
    await this.waitForMachineName();
    if (description) await page.getByRole('textbox', { name: 'Description' }).fill(description);
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await this.expectStatus(`Block type ${label} has been added.`);
  }

  /** Adds a taxonomy vocabulary: a bundle of taxonomy terms. */
  async addVocabulary(name: string, description = '') {
    const page = this.page;
    await page.goto('/admin/structure/taxonomy/add');
    await page.getByRole('textbox', { name: named('Name') }).fill(name);
    await this.waitForMachineName();
    if (description) await page.getByRole('textbox', { name: 'Description' }).fill(description);
    await page.getByRole('button', { name: 'Save', exact: true }).locator('visible=true').first().click();
    await this.expectStatus(`Created new vocabulary ${name}.`);
  }

  // ---------------------------------------------------------------- layout builder

  /**
   * Enables Layout Builder for the default display of a content type, with a custom layout per node of the type.
   */
  async enableLayoutBuilder(contentType: string) {
    const page = this.page;
    await page.goto(`/admin/structure/types/manage/${contentType}/display/default`);
    await page.getByRole('checkbox', { name: 'Use Layout Builder' }).check();
    const custom = page.getByRole('checkbox', { name: /^Allow each content item to have its layout customized/ });
    await expect(custom).toBeEnabled();
    await custom.check();
    await page.getByRole('button', { name: 'Save', exact: true }).locator('visible=true').first().click();
    // Saving with Layout Builder enabled redirects to the default layout.
    await page.goto(`/admin/structure/types/manage/${contentType}/display/default`);
    await expect(page.getByRole('checkbox', { name: 'Use Layout Builder' })).toBeChecked();
    await expect(custom).toBeChecked();
  }

  // ---------------------------------------------------------------- block layout

  /**
   * Places a block in a region of a theme block layout, e.g. ('stark', 'Primary menu', 'Main navigation').
   *
   * The block is named as the "Place block" dialog lists the block: a menu, a reusable block from the block library
   * by block description, or any other block.
   */
  async placeBlock(theme: string, region: string, block: string) {
    const page = this.page;
    await page.goto(`/admin/structure/block/list/${theme}`);
    const place = page.getByRole('link', { name: `Place block in the ${region} region` });
    // A click before the Drupal AJAX behaviour is attached opens the link as a page instead.
    await expect(place).toHaveAttribute('data-once', /\bajax\b/);
    await place.click();
    const list = page.getByRole('dialog').filter({ has: page.getByRole('searchbox', { name: /^Enter a part of the block name/ }) });
    await list.getByRole('row').filter({ has: page.getByRole('cell', { name: block, exact: true }) })
      .getByRole('link', { name: 'Place block' }).click();
    const configure = page.getByRole('dialog').filter({ has: page.getByRole('heading', { name: 'Configure block' }) });
    await expect(configure.getByRole('textbox', { name: named('Title') })).toHaveValue(block);
    await expect(configure.getByRole('combobox', { name: named('Region') }).locator('option:checked')).toHaveText(region);
    await configure.getByRole('button', { name: 'Save block' }).click();
    await this.expectStatus('The block configuration has been saved.');
    await expect(page.getByRole('combobox', { name: named(`Region for ${block} block`) }).locator('option:checked')).toHaveText(region);
  }

  // ---------------------------------------------------------------- fields

  /** Adds a field through the "Add field" dialog and asserts it is listed. */
  async addField(bundle: Bundle, field: FieldSpec) {
    const page = this.page;
    await page.goto(`${fieldsUrl(bundle)}/add-field`);
    await page.getByRole('button', { name: new RegExp(`^${field.group} `) }).click();

    // Step 1: label and, for some groups, the exact field type.
    let dialog = page.getByRole('dialog');
    await dialog.getByRole('textbox', { name: named('Label') }).fill(field.label);
    if (field.type) await dialog.getByRole('radio', { name: field.type, exact: true }).check();
    await this.waitForMachineName(dialog);
    await dialog.getByRole('button', { name: 'Continue' }).click();

    // Step 2: storage and field settings.
    dialog = page.getByRole('dialog', { name: `${field.label} settings` });
    await expect(dialog.getByRole('group', { name: 'Field Storage' })).toBeVisible();
    if (field.unlimited) {
      await dialog.getByRole('combobox', { name: /^Allowed number of values:?$/ }).selectOption('Unlimited');
      await this.waitForAjax();
    }
    if (field.required) await dialog.getByRole('checkbox', { name: 'Required field' }).check();
    for (const target of field.targets ?? []) {
      await dialog.getByRole('checkbox', { name: target, exact: true }).check();
      await this.waitForAjax();
    }
    if (field.entityTypes) {
      // With "Exclude the selected items" checked, the field allows every entity type except the selected ones.
      // Unchecked, the field allows only the selected ones. Each selected entity type gets a group of reference
      // settings, including the bundles.
      await dialog.getByRole('checkbox', { name: 'Exclude the selected items' }).uncheck();
      await this.waitForAjax();
      await dialog.getByRole('listbox', { name: 'Select items' }).selectOption(Object.keys(field.entityTypes));
      await this.waitForAjax();
      for (const [entityType, bundles] of Object.entries(field.entityTypes)) {
        const settings = dialog.getByRole('group')
          .filter({ has: page.getByRole('button', { name: `Reference type for ${entityType}`, exact: true }) });
        for (const bundle of bundles) {
          await settings.getByRole('checkbox', { name: bundle, exact: true }).check();
          await this.waitForAjax();
        }
      }
    }
    await dialog.getByRole('button', { name: 'Save' }).click();

    await this.expectStatus(`Saved ${field.label} configuration.`);
    await expect(page.getByRole('row', { name: new RegExp(`^${field.label} field_`) })).toBeVisible();
  }

  /** Sets the "Upload destination" of a file or image field, e.g. "Flysystem: fly". */
  async setUploadDestination(bundle: Bundle, label: string, destination: string) {
    const page = this.page;
    await page.goto(fieldsUrl(bundle));
    await page.getByRole('row', { name: new RegExp(`^${label} field_`) }).getByRole('link', { name: 'Edit', exact: true }).click();
    const storage = page.getByRole('group', { name: 'Field Storage' });
    const radio = storage.getByRole('radio', { name: destination, exact: true });
    await radio.check();
    // A storage setting rebuilds the form over AJAX, and the radio is disabled during the rebuild. A save before the
    // rebuild finishes skips the disabled radio, and Drupal saves the field unchanged with the same message.
    await this.waitForAjax();
    await expect(radio).toBeChecked();
    await expect(radio).toBeEnabled();
    await page.getByRole('button', { name: 'Save settings', exact: true }).click();
    await this.expectStatus(`Saved ${label} configuration.`);
  }

  // ---------------------------------------------------------------- languages

  /** Adds a predefined language, e.g. "French". */
  async addLanguage(name: string) {
    const page = this.page;
    await page.goto('/admin/config/regional/language/add');
    await page.getByRole('combobox', { name: 'Language name' }).selectOption({ label: name });
    await page.getByRole('button', { name: 'Add language' }).click();
    await this.expectStatus(`The language ${name} has been created`);
  }

  /**
   * Makes bundles translatable on "Content language and translation", e.g.
   * enableTranslation('Content', ['Event', 'Person'], { Event: ['Body', 'Venue'] }).
   *
   * Fields named in `shared` stay untranslatable, so every translation shows the same value.
   */
  async enableTranslation(entityType: string, bundles: string[], shared: Record<string, string[]> = {}) {
    const page = this.page;
    await page.goto('/admin/config/regional/content-language');
    await page.getByRole('checkbox', { name: entityType, exact: true }).check();
    const details = page.locator('details').filter({ has: page.getByRole('button', { name: entityType, exact: true }) });
    const expand = async () => {
      if ((await details.getAttribute('open')) === null) {
        await details.getByRole('button', { name: entityType, exact: true }).click();
      }
    };
    const bundleRow = (bundle: string) =>
      details.getByRole('row').filter({ has: page.getByRole('cell', { name: bundle, exact: true }) });
    // Field rows are named "<bundle> <field>", with " (* unsupported)" after Paragraphs fields.
    const fieldCheckbox = (bundle: string, field: string) =>
      details.getByRole('row', { name: new RegExp(`^${bundle} ${field}( \\(|$)`) }).getByRole('checkbox');

    await expand();
    for (const bundle of bundles) {
      await bundleRow(bundle).getByRole('checkbox').first().check();
      await bundleRow(bundle).getByRole('checkbox', { name: 'Show language selector on create and edit pages' }).check();
      for (const field of shared[bundle] ?? []) {
        await fieldCheckbox(bundle, field).uncheck();
      }
    }
    await page.getByRole('button', { name: 'Save configuration' }).click();
    await this.expectStatus('Settings successfully updated.');

    await expand();
    for (const bundle of bundles) {
      await expect(bundleRow(bundle).getByRole('checkbox').first()).toBeChecked();
      for (const field of shared[bundle] ?? []) {
        await expect(fieldCheckbox(bundle, field)).not.toBeChecked();
      }
    }
  }

  // ---------------------------------------------------------------- workflows

  /**
   * Adds a Content moderation workflow, with its stock Draft and Published states, and
   * applies the workflow to content types. New content starts in `defaultState`.
   */
  async addModerationWorkflow(label: string, contentTypes: string[], defaultState: string) {
    const page = this.page;
    await page.goto('/admin/config/workflow/workflows/add');
    await page.getByRole('textbox', { name: named('Label') }).fill(label);
    await this.waitForMachineName();
    await page.getByRole('combobox', { name: named('Workflow type') }).selectOption({ label: 'Content moderation' });
    await page.getByRole('button', { name: 'Save', exact: true }).locator('visible=true').first().click();
    await this.expectStatus(`Created the ${label} Workflow.`);

    await this.selectModerated('Content types', contentTypes);

    await page.getByRole('combobox', { name: named('Default moderation state') }).selectOption({ label: defaultState });
    await page.getByRole('button', { name: 'Save', exact: true }).locator('visible=true').first().click();
    await this.expectStatus(`Saved the ${label} Workflow.`);
  }

  /**
   * Checks bundles in the dialog that "This workflow applies to" opens, on the edit form of a workflow.
   *
   * The form lists each entity type by the plural label of the bundles, such as "Content types" or "Media types".
   * Saving the dialog saves the workflow.
   */
  private async selectModerated(entityTypes: string, bundles: string[]) {
    const page = this.page;
    const applies = page.getByRole('row', { name: new RegExp(`^${entityTypes}`) });
    const select = applies.getByRole('link', { name: 'Select' });
    // A click before the Drupal AJAX behaviour is attached opens the link as a page instead.
    await expect(select).toHaveAttribute('data-once', /\bajax\b/);
    await select.click();
    const dialog = page.getByRole('dialog', { name: new RegExp(`^Select the ${entityTypes.toLowerCase()}`) });
    await expect(dialog).toBeVisible();
    for (const bundle of bundles) {
      await dialog.getByRole('row').filter({ has: page.getByRole('cell', { name: bundle, exact: true }) })
        .getByRole('checkbox').check();
    }
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(dialog).toBeHidden();
    for (const bundle of bundles) await expect(applies).toContainText(bundle);
  }

  /**
   * Applies a workflow, by machine name, to more bundles of an entity type.
   *
   * The entity type is named as the workflow form lists the entity type, such as "Content types" or "Media types".
   */
  async moderateBundles(workflow: string, entityTypes: string, bundles: string[]) {
    await this.page.goto(`/admin/config/workflow/workflows/manage/${workflow}`);
    await this.selectModerated(entityTypes, bundles);
  }

  /**
   * Adds a moderation state to a Content moderation workflow, by workflow machine name.
   *
   * A state is published or not. A revision in a default revision state becomes the default revision of the content.
   */
  async addModerationState(workflow: string, label: string, options: { published: boolean; defaultRevision: boolean }) {
    const page = this.page;
    await page.goto(`/admin/config/workflow/workflows/manage/${workflow}/add_state`);
    await page.getByRole('textbox', { name: named('State label') }).fill(label);
    await this.waitForMachineName();
    await page.getByRole('checkbox', { name: 'Published', exact: true }).setChecked(options.published);
    await page.getByRole('checkbox', { name: 'Default revision', exact: true }).setChecked(options.defaultRevision);
    await page.getByRole('button', { name: 'Save', exact: true }).locator('visible=true').first().click();
    await this.expectStatus(`Created ${label} state.`);
  }

  /**
   * Adds a transition to a workflow, by workflow machine name: the states content can leave, and the state content
   * moves to. States are given by label.
   */
  async addModerationTransition(workflow: string, label: string, from: string[], to: string) {
    const page = this.page;
    await page.goto(`/admin/config/workflow/workflows/manage/${workflow}/add_transition`);
    await page.getByRole('textbox', { name: named('Transition label') }).fill(label);
    await this.waitForMachineName();
    const states = page.getByRole('group', { name: named('From') });
    for (const state of from) await states.getByRole('checkbox', { name: state, exact: true }).check();
    await page.getByRole('group', { name: named('To') }).getByRole('radio', { name: to, exact: true }).check();
    await page.getByRole('button', { name: 'Save', exact: true }).locator('visible=true').first().click();
    await this.expectStatus(`Created ${label} transition.`);
  }

  // ---------------------------------------------------------------- webforms

  /** Adds a webform without elements, from "Add webform" on the Webforms page. Returns the machine name. */
  async addWebform(title: string): Promise<string> {
    const page = this.page;
    await page.goto('/admin/structure/webform/add');
    await page.getByRole('textbox', { name: named('Title') }).fill(title);
    await this.waitForMachineName();
    await page.getByRole('button', { name: 'Save', exact: true }).locator('visible=true').first().click();
    // Saving opens the Build page of the webform, /admin/structure/webform/manage/{id}.
    const build = /\/admin\/structure\/webform\/manage\/(\w+)$/;
    await expect(page).toHaveURL(build);
    await this.expectNoErrors();
    return build.exec(new URL(page.url()).pathname)![1];
  }

  /**
   * Adds an element to a webform, from the form of the element type, such as `textfield` or `webform_document_file`.
   *
   * With `unlimited`, the element accepts any number of values.
   */
  async addWebformElement(webform: string, type: string, title: string, options: { unlimited?: boolean } = {}) {
    const page = this.page;
    await page.goto(`/admin/structure/webform/manage/${webform}/element/add/${type}`);
    // The help tooltip beside the label is part of the accessible name ("Title Title *"), so the field is found by name.
    await page.locator('input[name="properties[title]"]').fill(title);
    await this.waitForMachineName();
    if (options.unlimited) {
      await page.getByRole('combobox', { name: 'Allowed number of values' }).selectOption({ label: 'Unlimited' });
    }
    await page.getByRole('button', { name: 'Save', exact: true }).locator('visible=true').first().click();
    // Webform shows the message in markup of its own, without the Status message landmark.
    await expect(page.locator('[data-drupal-messages]')).toContainText(`${title} has been created.`);
  }
}
