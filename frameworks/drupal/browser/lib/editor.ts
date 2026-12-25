import { readFileSync } from 'node:fs';
import path from 'node:path';
import { expect, type Locator, type Page } from '@playwright/test';
import { named } from './named';

/** Where to find a form field: the whole page, or one paragraph. */
type Scope = Page | Locator;

/** Real image files uploaded by the build. See fixtures/images/CREDITS.md. */
const IMAGES = path.resolve(__dirname, '../fixtures/images');

/** Small one-page PDFs made for the build. The Document media type stores the files in the private file system. */
const DOCUMENTS = path.resolve(__dirname, '../fixtures/documents');

/**
 * Gets a fixture image to upload: the file path, or the file contents under another file name.
 */
function fixture(fileName: string, as?: string) {
  const file = path.join(IMAGES, fileName);
  return as === undefined ? file : { name: as, mimeType: 'image/jpeg', buffer: readFileSync(file) };
}

/**
 * A part of rich text content.
 *
 * Each part is one of:
 * - a paragraph of text.
 * - a paragraph of text linked to a URL.
 * - an image hotlinked by URL.
 * - HTML written with the Source button, for what no other button makes (the tags the format allows the editor to
 *   edit, 03-text-formats).
 * - a media item from the media library, by name and the tab of the media type (<drupal-media>).
 * - content embedded with the Embed content button, by title (<drupal-entity>).
 * - a webform embedded with the Embed webform button, by title (<drupal-entity>).
 */
export type RichPart =
  | string
  | { link: string; text: string }
  | { html: string }
  | { image: string; alt: string }
  | { media: string; type: string }
  | { content: string }
  | { webform: string };

/**
 * Edits content through the UI, one step per method.
 *
 * Each method is a step as an editor would describe the step: "upload an image", "type the title", "pick Ada
 * Lovelace as a speaker", "add a Quote paragraph", "save". Fields are found by visible label, never by machine name.
 */
export class Editor {
  constructor(readonly page: Page) {}

  /** Waits for the Drupal jQuery AJAX requests (widgets, dialogs) to finish. */
  async waitForAjax() {
    await this.page.waitForFunction(() => !(window as any).jQuery || (window as any).jQuery.active === 0);
    await expect(this.page.locator('.ajax-progress')).toHaveCount(0);
  }

  // ---------------------------------------------------------------- media

  /**
   * Uploads an image file from fixtures/images as a new media item.
   *
   * The media item is named after the file without the extension (ada.jpg becomes "ada"). With `as`, the fixture is
   * uploaded under that file name instead, so one fixture can be several media items with different names. With
   * `state`, a moderated media item is saved in that moderation state, such as "Draft", instead of Published.
   */
  async uploadImage(mediaType: 'image' | 'headshot' | 'sponsor_logo', fileName: string, alt: string, as?: string, state?: string) {
    const page = this.page;
    await page.goto(`/media/add/${mediaType}`);
    // The upload label depends on the theme ("Add a new file" in Claro, the field label in Stark).
    await page.locator('input[type="file"]').setInputFiles(fixture(fileName, as));
    await this.waitForAjax();
    await page.getByRole('textbox', { name: named('Alternative text') }).fill(alt);
    // Media is named after the file unless the form shows a Name field.
    const name = page.getByRole('textbox', { name: named('Name') });
    if (await name.isVisible()) await name.fill((as ?? fileName).replace(/\.\w+$/, ''));
    if (state) await this.moderate(state);
    await this.save();
    await expect(page.getByRole('status', { name: 'Status message' })).toContainText('has been created');
  }

  /**
   * Uploads a PDF from fixtures/documents as a new Document media item.
   *
   * The media item is named after the file without the extension (speaker-agreement.pdf becomes "speaker-agreement").
   * Documents are stored in the private file system (05-media-types).
   */
  async uploadDocument(fileName: string) {
    const page = this.page;
    await page.goto('/media/add/document');
    await page.locator('input[type="file"]').setInputFiles(path.join(DOCUMENTS, fileName));
    await this.waitForAjax();
    const name = page.getByRole('textbox', { name: named('Name') });
    if (await name.isVisible()) await name.fill(fileName.replace(/\.\w+$/, ''));
    await this.save();
    await expect(page.getByRole('status', { name: 'Status message' })).toContainText('has been created');
  }

  /**
   * Uploads an image file from fixtures/images to an image field of the form, not to the media library.
   *
   * The file is uploaded under the name `as` when given, and the image gets the alternative text.
   */
  async uploadToField(label: string, fileName: string, alt: string, as?: string, scope: Scope = this.page) {
    // Finds the field group by the label: a fieldset legend in Claro, or a collapsible details summary in Gin, which
    // leaves the group without an accessible name. The innermost group with the label is the field group.
    const field = scope.getByRole('group').filter({ has: this.page.getByText(label, { exact: true }) }).last();
    await field.locator('input[type="file"]').setInputFiles(fixture(fileName, as));
    await this.waitForAjax();
    await field.getByRole('textbox', { name: named('Alternative text') }).fill(alt);
  }

  /**
   * Replaces the image of an image field of the form with an image file from fixtures/images.
   *
   * The image in the field is removed first. The new file is uploaded under the name `as` when given.
   */
  async replaceUpload(label: string, fileName: string, alt: string, as?: string, scope: Scope = this.page) {
    const field = scope.getByRole('group').filter({ has: this.page.getByText(label, { exact: true }) }).last();
    await field.getByRole('button', { name: 'Remove' }).click();
    await this.waitForAjax();
    await this.uploadToField(label, fileName, alt, as, scope);
  }

  /**
   * Replaces the image file of an image media item, by name, with an image file from fixtures/images.
   *
   * The media item keeps its name, and saving makes a new revision. So the first file is in a past revision of the
   * media item only. With `state`, the new revision of a moderated media item is saved in that moderation state. For
   * example, "Draft" leaves the first file in the current revision and puts the new file in a future revision.
   */
  async replaceMediaImage(mediaName: string, fileName: string, alt: string, as?: string, state?: string) {
    const page = this.page;
    await page.goto(`/media/${await this.mediaId(mediaName)}/edit`);
    await page.getByRole('button', { name: 'Remove' }).click();
    await this.waitForAjax();
    await page.locator('input[type="file"]').setInputFiles(fixture(fileName, as));
    await this.waitForAjax();
    await page.getByRole('textbox', { name: named('Alternative text') }).fill(alt);
    await page.getByRole('checkbox', { name: 'Create new revision' }).check();
    if (state) await this.moderate(state);
    await this.save();
    await expect(page.getByRole('status', { name: 'Status message' })).toContainText('has been updated');
  }

  /**
   * Saves a new revision of a moderated media item, by name, in a moderation state such as "Archived".
   *
   * Nothing else changes. What references the media item keeps the reference.
   */
  async moderateMedia(mediaName: string, state: string) {
    const page = this.page;
    await page.goto(`/media/${await this.mediaId(mediaName)}/edit`);
    await this.moderate(state);
    await this.save();
    await expect(page.getByRole('status', { name: 'Status message' })).toContainText('has been updated');
  }

  /** Deletes a media item, by name. What references the media item keeps the reference. */
  async deleteMedia(mediaName: string) {
    const page = this.page;
    await page.goto(`/media/${await this.mediaId(mediaName)}/delete`);
    await this.save('Delete');
    await expect(page.getByRole('status', { name: 'Status message' })).toContainText('has been deleted');
  }

  /** Gets the ID of a media item by name, from the media item link in the media overview. */
  async mediaId(mediaName: string): Promise<number> {
    const page = this.page;
    await page.goto('/admin/content/media');
    await page.getByRole('textbox', { name: 'Media name' }).fill(mediaName);
    await page.getByRole('button', { name: 'Filter' }).click();
    const href = await page.getByRole('link', { name: mediaName, exact: true }).getAttribute('href');
    const id = href?.match(/\/media\/(\d+)/)?.[1];
    if (!id) throw new Error(`Media ${mediaName} has no link with its ID`);
    return Number(id);
  }

  /**
   * Adds a remote video from a URL (YouTube, Vimeo) as a new media item.
   *
   * The media item is named after the video title, which Media fetches by oEmbed. The graph_dev module serves the
   * oEmbed resources from fixtures. With `state`, the media item is saved in that moderation state, such as "Draft",
   * instead of Published.
   */
  async addRemoteVideo(url: string, state?: string) {
    const page = this.page;
    await page.goto('/media/add/remote_video');
    await page.getByRole('textbox', { name: named('Remote video URL') }).fill(url);
    if (state) await this.moderate(state);
    await this.save();
    await expect(page.getByRole('status', { name: 'Status message' })).toContainText('has been created');
  }

  /** Adds an Inline frame media item (Media Inline Frame module), by name and the URL of the page in the frame. */
  async addInlineFrame(name: string, url: string) {
    const page = this.page;
    await page.goto('/media/add/inline_frame');
    await page.getByRole('textbox', { name: named('Name') }).fill(name);
    await this.iframe('Inline Frame URL', { url, title: name });
    await this.save();
    await expect(page.getByRole('status', { name: 'Status message' })).toContainText('has been created');
  }

  /**
   * Replaces the URL of a remote video media item, by name, in a new revision saved in a moderation state.
   *
   * The media item keeps its name. "Published" leaves the first URL in a past revision of the media item only. "Draft"
   * leaves the first URL in the current revision and puts the new URL in a future revision.
   */
  async replaceRemoteVideo(mediaName: string, url: string, state: string) {
    const page = this.page;
    await page.goto(`/media/${await this.mediaId(mediaName)}/edit`);
    await page.getByRole('textbox', { name: named('Remote video URL') }).fill(url);
    await this.moderate(state);
    await this.save();
    await expect(page.getByRole('status', { name: 'Status message' })).toContainText('has been updated');
  }

  /**
   * Gets the file URL of a media item: root-relative for a file the site serves, absolute for a file another host serves.
   *
   * The media item is found in the media overview and opened. For example:
   * - a file on disk: /sites/default/files/2026-09/ada.jpg.
   * - a file in the bucket of Flysystem, which Drupal serves: /flysystem/files/fly?file=2026-09%2Fada.jpg.
   * - a file in the private file system: /system/files/2026-09/speaker-agreement.pdf.
   */
  async mediaFileUrl(mediaName: string): Promise<string> {
    const page = this.page;
    await page.goto('/admin/content/media');
    await page.getByRole('textbox', { name: 'Media name' }).fill(mediaName);
    await page.getByRole('button', { name: 'Filter' }).click();
    await page.getByRole('link', { name: mediaName, exact: true }).click();
    const file = page.getByRole('link', { name: new RegExp(`^${mediaName}(_\\d+)?\\.\\w+$`) });
    const href = await file.getAttribute('href');
    if (!href) throw new Error(`Media ${mediaName} has no file link`);
    const url = new URL(href, page.url());
    return url.origin === new URL(page.url()).origin ? url.pathname + url.search : url.href;
  }

  // ---------------------------------------------------------------- form fields

  /** Types into a plain text, number or long text field. */
  async type(label: string, value: string, scope: Scope = this.page) {
    await scope.getByRole('textbox', { name: named(label) })
      .or(scope.getByRole('spinbutton', { name: named(label) }))
      .fill(value);
  }

  /**
   * Chooses the text format of the empty formatted text field in a scope, such as a format without an editor.
   *
   * The scope has one formatted text field, such as a Text paragraph. In a format without an editor, richText() fills
   * the field with the HTML as written.
   */
  async textFormat(format: string, scope: Scope) {
    await scope.getByRole('combobox', { name: named('Text format') }).selectOption({ label: format });
    await expect(scope.getByRole('textbox', { name: /Rich Text Editor/ })).toHaveCount(0);
  }

  /** Empties a formatted text field in CKEditor, so richText() replaces the text of an earlier revision. */
  async clearRichText(label: string, scope: Scope = this.page) {
    const editable = scope.locator('.js-form-type-textarea')
      .filter({ has: this.page.locator('label').getByText(label, { exact: true }) })
      .getByRole('textbox', { name: /Rich Text Editor/ });
    await editable.click();
    await editable.press('Control+a');
    await editable.press('Delete');
    await expect(editable).toHaveText('');
  }

  /**
   * Writes into a formatted text field, one paragraph per part.
   *
   * In CKEditor, image parts are hotlinked: inserted with "Insert image via URL", then given the alternative text.
   * Without CKEditor, the parts are written to the textarea as HTML.
   */
  async richText(label: string, content: string | RichPart[], scope: Scope = this.page) {
    const parts = typeof content === 'string' ? content.split('\n') : content;
    const wrapper = scope.locator('.js-form-type-textarea')
      .filter({ has: this.page.locator('label').getByText(label, { exact: true }) });
    const editable = wrapper.getByRole('textbox', { name: /Rich Text Editor/ });

    if (!(await editable.isVisible())) {
      await wrapper.getByRole('textbox').fill(parts
        .map((part) => {
          if (typeof part === 'string') return part;
          if ('image' in part) return `<img src="${part.image}" alt="${part.alt}">`;
          if ('link' in part) return `<p><a href="${part.link}">${part.text}</a></p>`;
          if ('html' in part) return part.html;
          throw new Error('Embeds need CKEditor');
        })
        .join('\n'));
      return;
    }

    await editable.click();
    await expect(editable).toBeFocused();
    for (const [i, part] of parts.entries()) {
      if (typeof part !== 'string' && 'html' in part) {
        // Appends the HTML to the source, then switches back to the editor, which loads the new source.
        const source = wrapper.getByRole('button', { name: 'Source', exact: true });
        await source.click();
        const html = wrapper.locator('.ck-source-editing-area textarea');
        await html.fill(`${await html.inputValue()}\n${part.html}`);
        await source.click();
        await expect(html).toBeHidden();
        continue;
      }
      if (i > 0) {
        // Starts a new paragraph at the end, also when the last item is a selected image. CKEditor moves the caret,
        // instead of Control+End. After a link, the keys can find the link still selected, and the next part
        // replaces the placeholder.
        await this.caretToEnd(editable);
        await editable.press('Enter');
      }
      if (typeof part === 'string') {
        await editable.pressSequentially(part);
        await expect(editable).toContainText(part);
        continue;
      }
      if ('link' in part) {
        // Types the paragraph text, selects the text, then links the text with the Link button shortcut.
        await editable.pressSequentially(part.text);
        await editable.press('Shift+Home');
        await editable.press('Control+k');
        const url = this.page.getByRole('textbox', { name: 'Link URL' });
        await url.fill(part.link);
        await url.press('Enter');
        await expect(editable.locator(`a[href="${part.link}"]`)).toHaveText(part.text);
        continue;
      }
      if ('media' in part) {
        await this.embedMedia(wrapper, editable, part.media, part.type);
        continue;
      }
      if ('content' in part) {
        await this.embedEntity(wrapper, editable, { button: 'Embed content', type: 'content item', field: 'Title', display: 'Label' }, part.content);
        continue;
      }
      if ('webform' in part) {
        await this.embedEntity(wrapper, editable, { button: 'Embed webform', type: 'webform', field: 'Label', display: 'Rendered entity' }, part.webform);
        continue;
      }
      const dialog = this.page.getByRole('dialog', { name: 'Image via URL' });
      const url = dialog.getByRole('textbox', { name: 'Insert image via URL' });
      // Dispatches a click event instead of a mouse click. From the third image on, CKEditor 5 ignores real mouse and
      // keyboard presses on the button, and the dialog never opens.
      await wrapper.getByRole('button', { name: 'Insert image via URL' }).dispatchEvent('click');
      await expect(url).toBeVisible();
      await url.fill(part.image);
      await dialog.getByRole('button', { name: 'Insert' }).click();
      const image = editable.locator('.ck-widget').filter({ has: this.page.locator(`img[src="${part.image}"]`) });
      await expect(image).toBeVisible();

      // CKEditor asks for the alternative text in a balloon, but opens the balloon by itself only for the first
      // image. Later images show an "Add missing alternative text" button.
      const balloon = this.page.locator('.ck-balloon-panel_visible');
      const altText = balloon.getByRole('textbox', { name: 'Alternative text' });
      const addAlt = image.getByRole('button', { name: 'Add missing alternative text' });
      await expect(altText.or(addAlt)).toBeVisible();
      if (!(await altText.isVisible())) await addAlt.click();
      await altText.fill(part.alt);
      await balloon.getByRole('button', { name: 'Save' }).click();
      await expect(image.locator('img')).toHaveAttribute('alt', part.alt);
    }
    // Checks every link is still there. Otherwise a link lost to a stray selection would only show after saving.
    for (const part of parts) {
      if (typeof part !== 'string' && 'link' in part) {
        await expect(editable.locator(`a[href="${part.link}"]`)).toHaveText(part.text);
      }
    }
  }

  /** Puts the caret at the end of a CKEditor 5 editable, focused, with nothing selected. */
  private async caretToEnd(editable: Locator) {
    await editable.evaluate((element) => {
      const editors = [...(window as any).Drupal.CKEditor5Instances.values()];
      const editor = editors.find((candidate: any) => candidate.ui.getEditableElement() === element);
      editor.editing.view.focus();
      editor.model.change((writer: any) => writer.setSelection(editor.model.document.getRoot(), 'end'));
    });
  }

  /**
   * Embeds a media item in CKEditor from the media library, as <drupal-media>.
   *
   * The media library opens from the Drupal media button. The tab of the media type is selected, then the item by
   * name.
   */
  private async embedMedia(wrapper: Locator, editable: Locator, name: string, type: string) {
    const embeds = editable.locator('.drupal-media');
    const before = await embeds.count();
    await wrapper.getByRole('button', { name: 'Insert Media' }).click();
    const library = this.page.getByRole('dialog', { name: 'Add or select media' });
    await expect(library).toBeVisible();
    await this.waitForAjax();
    // The library has a tab per media type. The first tab is open.
    const tab = library.getByRole('button', { name: `Show ${type} media`, exact: true });
    if (await tab.isVisible()) {
      await tab.click();
      await this.waitForAjax();
    }
    await expect(library.getByRole('button', { name: `Show ${type} media (selected)`, exact: true })).toBeVisible();
    await this.filterLibrary(library, name);
    await library.getByRole('checkbox', { name: new RegExp(`^Select ${name}(_\\d+)?(\\.\\w+)?$`) }).first().check();
    await library.getByRole('button', { name: 'Insert selected' }).click();
    await expect(library).toBeHidden();
    await expect(embeds).toHaveCount(before + 1);
    await this.selectWidget(embeds.last());
  }

  /**
   * Embeds an entity in CKEditor with an Entity Embed button, as <drupal-entity>.
   *
   * The entity is found by label in the dialog autocomplete (`field`), then embedded with the `display` display. The
   * dialog names the entity type by singular label (`type`): "Select content item to embed", then "Embed content
   * item".
   */
  private async embedEntity(
    wrapper: Locator,
    editable: Locator,
    embed: { button: string; type: string; field: string; display: string },
    title: string,
  ) {
    const embeds = editable.locator('.drupal-entity');
    const before = await embeds.count();
    await wrapper.getByRole('button', { name: embed.button }).click();
    const dialog = this.page.getByRole('dialog', { name: `Select ${embed.type} to embed` });
    await expect(dialog).toBeVisible();
    await this.pick(embed.field, title, dialog);
    await dialog.getByRole('button', { name: 'Next' }).click();
    // The same dialog moves on to the next step.
    const step = this.page.getByRole('dialog').filter({ has: this.page.getByRole('heading', { name: `Embed ${embed.type}` }) });
    await expect(step).toBeVisible();
    await step.getByRole('combobox', { name: named('Display as') }).selectOption({ label: embed.display });
    await this.waitForAjax();
    await step.getByRole('button', { name: 'Embed' }).click();
    await expect(step).toBeHidden();
    await expect(embeds).toHaveCount(before + 1);
    if (embed.display === 'Label') await expect(embeds.last()).toContainText(title);
    await this.selectWidget(embeds.last());
  }

  /**
   * Clicks an embed to select the embed, so the next part goes after the embed.
   *
   * The dialog that inserted the embed leaves the editor without a selection, and the next part would go at the start.
   */
  private async selectWidget(widget: Locator) {
    await widget.click();
    await expect(widget).toHaveClass(/\bck-widget_selected\b/);
  }

  /** Fills a date and time field. */
  async dateTime(label: string, date: string, time: string, scope: Scope = this.page) {
    const group = scope.getByRole('group', { name: new RegExp(`^${label}`) });
    await group.getByRole('textbox', { name: /^Date/ }).fill(date);
    await group.getByRole('textbox', { name: /^Time/ }).fill(time);
  }

  /**
   * Types into a reference field and selects the matching suggestion.
   *
   * The field value becomes the title, then the id in brackets. A config entity id is a machine name.
   */
  async pick(label: string, title: string, scope: Scope = this.page) {
    const input = scope.getByRole('textbox', { name: named(label) });
    await input.pressSequentially(title.slice(0, 4));
    const suggestion = this.page.locator('.ui-autocomplete:visible').getByText(title, { exact: true });
    await suggestion.click();
    await expect(input).toHaveValue(new RegExp(`^${title} \\([^)]+\\)$`));
  }

  /** Selects several items in an unlimited reference field, adding rows as needed. */
  async pickMany(label: string, titles: string[], scope: Scope = this.page) {
    for (const [i, title] of titles.entries()) {
      if (i > 0) {
        await scope.locator('.field--widget-entity-reference-autocomplete')
          .filter({ has: this.page.getByRole('heading', { name: label, exact: true }) })
          .getByRole('button', { name: 'Add another item' })
          .click();
        await this.waitForAjax();
      }
      await this.pick(`${label} (value ${i + 1})`, title, scope);
    }
  }

  /**
   * Selects items in an unlimited dynamic entity reference field, each item with an entity type.
   *
   * For each row, the entity type ("Content", "Media") is selected from the Type list, then the item by title from
   * the autocomplete. Rows are added as needed.
   */
  async pickTyped(label: string, items: { type: string; title: string }[], scope: Scope = this.page) {
    const widget = scope.locator('.field--widget-dynamic-entity-reference-default')
      .filter({ has: this.page.getByRole('heading', { name: label, exact: true }) });
    for (const [i, item] of items.entries()) {
      if (i > 0) {
        await widget.getByRole('button', { name: 'Add another item' }).click();
        await this.waitForAjax();
      }
      const row = widget.locator('tbody > tr').nth(i);
      // The autocomplete looks up the selected type, so the type comes first.
      await row.getByRole('combobox', { name: named('Type') }).selectOption({ label: item.type });
      await this.pick('Label', item.title, row);
    }
  }

  /** Opens the media library from a media field and inserts the named item. */
  async chooseMedia(label: string, fileName: string, scope: Scope = this.page) {
    const page = this.page;
    await scope.getByRole('group', { name: named(label) }).getByRole('button', { name: 'Add media' }).click();
    const library = page.getByRole('dialog', { name: 'Add or select media' });
    await expect(library).toBeVisible();
    await this.waitForAjax();
    // Drupal renames duplicate uploads, e.g. hall.png -> hall_0.png.
    const stem = fileName.replace(/\.\w+$/, '');
    await this.filterLibrary(library, stem);
    await library.getByRole('checkbox', { name: new RegExp(`^Select ${stem}(_\\d+)?(\\.\\w+)?$`) }).first().check();
    await library.getByRole('button', { name: 'Insert selected' }).click();
    await expect(library).toBeHidden();
    await this.waitForAjax();
    await expect(scope.getByRole('group', { name: named(label) })).toContainText(stem);
  }

  /**
   * Filters the open media library by name, so the library lists the named media item.
   *
   * The library lists the newest 24 media items of a type. Without the filter, an older media item is on a later
   * page once other tests have uploaded more media.
   */
  private async filterLibrary(library: Locator, name: string) {
    await library.getByRole('textbox', { name: 'Name', exact: true }).fill(name);
    await library.getByRole('button', { name: 'Apply filters' }).click();
    await this.waitForAjax();
  }

  /** Removes every item from a media field, then inserts the named one. */
  async replaceMedia(label: string, fileName: string, scope: Scope = this.page) {
    const remove = scope.getByRole('group', { name: named(label) }).getByRole('button', { name: /^Remove / });
    for (let count = await remove.count(); count > 0; count--) {
      await remove.first().click();
      await this.waitForAjax();
      await expect(remove).toHaveCount(count - 1);
    }
    await this.chooseMedia(label, fileName, scope);
  }

  /**
   * Adds a paragraph of a type to a Paragraphs field and returns the new paragraph.
   *
   * The paragraph fields can then be filled with the other Editor methods. To nest, pass the paragraph that contains
   * the field as `scope`.
   */
  async addParagraph(fieldLabel: string, type: string, scope: Scope = this.page): Promise<Locator> {
    const field = this.paragraphsField(fieldLabel, scope);
    const items = this.paragraphs(fieldLabel, scope);
    const before = await items.count();
    // Nested fields have add buttons too. The add buttons of this field come last, after the table.
    const add = field.getByRole('button', { name: `Add ${type}`, exact: true }).last();
    // Only the first paragraph type shows as a button. The other types are in the dropbutton.
    if (!(await add.isVisible())) {
      await field.getByRole('button', { name: 'List additional actions' }).last().click();
    }
    await add.click();
    await this.waitForAjax();
    await expect(items).toHaveCount(before + 1);
    return items.last();
  }

  /**
   * Removes a paragraph from a Paragraphs field, by the paragraph's row (from paragraphs()).
   *
   * The paragraph stays in the earlier revisions of the host.
   */
  async removeParagraph(fieldLabel: string, row: Locator, scope: Scope = this.page) {
    const items = this.paragraphs(fieldLabel, scope);
    const before = await items.count();
    // The sidebar panel of the form covers the actions of a wide row, so the panel is hidden meanwhile.
    const hide = this.page.getByRole('button', { name: 'Hide sidebar panel' });
    const hidden = await hide.isVisible();
    if (hidden) await hide.click();
    // The actions of the paragraph come first in the row, before the actions of nested paragraphs.
    await row.getByRole('button', { name: 'Toggle Actions' }).first().click();
    await row.getByRole('button', { name: 'Remove', exact: true }).first().click();
    await this.waitForAjax();
    await expect(items).toHaveCount(before - 1);
    if (hidden) await this.page.getByRole('button', { name: 'Show sidebar panel' }).click();
  }

  /**
   * Replaces the item of a single reference field with another, by title.
   */
  async repick(label: string, title: string, scope: Scope = this.page) {
    await scope.getByRole('textbox', { name: named(label) }).fill('');
    await this.pick(label, title, scope);
  }

  /**
   * Gets the paragraphs already in a Paragraphs field.
   *
   * On new content, a field that allows a single paragraph type starts with one paragraph of that type. The result
   * includes that paragraph.
   */
  paragraphs(fieldLabel: string, scope: Scope = this.page): Locator {
    // Matches only the rows of this field. Fields inside a paragraph have separate draggable rows.
    return this.paragraphsField(fieldLabel, scope)
      .locator('table.field-multiple-table').first()
      .locator(':scope > tbody > tr.draggable');
  }

  private paragraphsField(fieldLabel: string, scope: Scope): Locator {
    return scope.locator('.field--widget-paragraphs')
      .filter({ has: this.page.getByRole('heading', { name: fieldLabel, exact: true }) });
  }

  // ---------------------------------------------------------------- layout builder

  /** Gets the Layout Builder sidebar, where Layout Builder opens forms. */
  private get offCanvas(): Locator {
    return this.page.getByRole('dialog').filter({ has: this.page.locator('#drupal-off-canvas') });
  }

  /** Opens the Layout tab of a node. The node layout starts as a copy of the content type layout. */
  async openLayout(nid: number) {
    await this.page.goto(`/node/${nid}/layout`);
    await expect(this.page.getByText(/You are editing the layout for this/)).toBeVisible();
  }

  /** Adds a section at the end of the layout, with a layout such as "Two column" and an administrative label. */
  async addSection(layout: string, label: string) {
    const page = this.page;
    await page.getByRole('link', { name: 'Add section at end of layout' }).click();
    // The link of each layout contains the layout icon, named after the layout, and the layout name.
    await this.offCanvas.getByRole('link', { name: `${layout} ${layout}`, exact: true }).click();
    await this.waitForAjax();
    await this.offCanvas.getByRole('textbox', { name: 'Administrative label' }).fill(label);
    await this.offCanvas.getByRole('button', { name: 'Add section' }).click();
    await expect(this.offCanvas).toBeHidden();
    await expect(page.getByRole('link', { name: `Configure ${label}` })).toBeVisible();
  }

  /**
   * Creates an inline block in a region of a section, e.g. ('Getting here', 'First', 'Text', 'Directions').
   *
   * An inline block is block content of the type that only this layout uses. `fill` completes the block fields,
   * found in the sidebar that `fill` receives.
   */
  async addInlineBlock(section: string, region: string, blockType: string, title: string, fill: (form: Locator) => Promise<void>) {
    const page = this.page;
    await page.getByRole('link', { name: `Add block in ${section}, ${region} region` }).click();
    await this.offCanvas.getByRole('link', { name: 'Create content block' }).click();
    await this.waitForAjax();
    await this.offCanvas.getByRole('link', { name: blockType, exact: true }).click();
    await this.waitForAjax();
    await this.offCanvas.getByRole('textbox', { name: named('Title') }).fill(title);
    await fill(this.offCanvas);
    await this.offCanvas.getByRole('button', { name: 'Add block' }).click();
    await expect(this.offCanvas).toBeHidden();
    await this.waitForAjax();
    await expect(page.getByLabel(`${region} region in ${section}`)).toContainText(title);
  }

  /**
   * Places a reusable block from the block library in a region of a section.
   *
   * The block is found by block description in the sidebar list of blocks. The layout refers to the block by uuid.
   * The block title starts as the block description.
   */
  async addReusableBlock(section: string, region: string, description: string) {
    const page = this.page;
    await page.getByRole('link', { name: `Add block in ${section}, ${region} region` }).click();
    await this.waitForAjax();
    await this.offCanvas.getByRole('link', { name: description, exact: true }).click();
    await this.waitForAjax();
    await expect(this.offCanvas.getByRole('textbox', { name: named('Title') })).toHaveValue(description);
    await this.offCanvas.getByRole('button', { name: 'Add block' }).click();
    await expect(this.offCanvas).toBeHidden();
    await this.waitForAjax();
    await expect(page.getByLabel(`${region} region in ${section}`)).toContainText(description);
  }

  /** Saves the layout being edited. */
  async saveLayout() {
    await this.page.getByRole('button', { name: 'Save layout' }).click();
    await expect(this.page.getByRole('status', { name: 'Status message' }))
      .toContainText('The layout override has been saved.');
  }

  // ---------------------------------------------------------------- URLs

  /**
   * Gives the content being edited a URL alias (`/about`), in the "URL alias" section of the sidebar.
   *
   * The section is closed while the alias is empty. The section summary is a button named after the section and the
   * section contents ("URL alias No alias").
   */
  async urlAlias(alias: string) {
    const page = this.page;
    const field = page.getByRole('textbox', { name: named('URL alias') });
    if (!(await field.isVisible())) await page.getByRole('button', { name: /^URL alias\b/ }).click();
    await field.fill(alias);
  }

  /**
   * Fills a link field, one item per link, adding items as needed.
   *
   * Each link has link text and a URL as the editor types the URL: a path, `<front>`, `<nolink>`, an absolute URL, or
   * content as "Title (id)", which the field saves as `entity:node/<id>`.
   */
  async links(label: string, links: { url: string; text: string }[], scope: Scope = this.page) {
    const field = scope.locator('.field--widget-link-default').filter({ hasText: label });
    for (const [i, link] of links.entries()) {
      if (i > 0 && (await field.getByRole('textbox', { name: named('URL') }).count()) <= i) {
        await field.getByRole('button', { name: /^Add another item/ }).click();
        await this.waitForAjax();
      }
      await field.getByRole('textbox', { name: named('URL') }).nth(i).fill(link.url);
      await field.getByRole('textbox', { name: named('Link text') }).nth(i).fill(link.text);
    }
  }

  /** Fills a video embed field (Video Embed Field module), one item per video URL, adding items as needed. */
  async videos(label: string, urls: string[], scope: Scope = this.page) {
    const field = scope.locator('.field--type-video-embed-field').filter({ hasText: label });
    for (const [i, url] of urls.entries()) {
      if (i > 0 && (await field.getByRole('textbox').count()) <= i) {
        await field.getByRole('button', { name: /^Add another item/ }).click();
        await this.waitForAjax();
      }
      await field.getByRole('textbox').nth(i).fill(url);
    }
  }

  /**
   * Fills an iframe field (Iframe module) with the URL of the page in the frame.
   *
   * The widget needs a width and a height with the URL.
   */
  async iframe(label: string, frame: { url: string; title: string; width?: string; height?: string }, scope: Scope = this.page) {
    const field = scope.locator('.field--type-iframe').filter({ hasText: label });
    await field.getByRole('textbox', { name: named('Iframe URL') }).fill(frame.url);
    await field.getByRole('textbox', { name: named('Iframe Title') }).fill(frame.title);
    await field.getByRole('textbox', { name: named('Iframe Width') }).fill(frame.width ?? '100%');
    await field.getByRole('textbox', { name: named('Iframe Height') }).fill(frame.height ?? '400');
  }

  /**
   * Adds a redirect (Redirect module) in every language.
   *
   * The redirect goes from a path of the site, written without the leading slash (`directions`), to a typed path
   * (`/getting-here`, saved as `internal:/getting-here`).
   */
  async addRedirect(from: string, to: string) {
    const page = this.page;
    await page.goto('/admin/config/search/redirect/add');
    await page.getByRole('textbox', { name: named('Path') }).fill(from);
    await page.getByRole('textbox', { name: named('To') }).fill(to);
    await this.save();
    await expect(page.getByRole('status', { name: 'Status message' })).toContainText('The redirect has been saved.');
  }

  // ---------------------------------------------------------------- saving

  /**
   * Clicks Save.
   *
   * Gin repeats the form buttons in a sticky bar, so the first visible button is clicked.
   */
  async save(name: string | RegExp = 'Save') {
    await this.page.getByRole('button', { name, exact: typeof name === 'string' }).locator('visible=true').first().click();
  }

  /** Creates a node: opens the add form, lets `fill` complete the form, saves, and returns the node ID. */
  async createNode(bundle: string, typeLabel: string, title: string, fill: () => Promise<void> = async () => {}) {
    const page = this.page;
    await page.goto(`/node/add/${bundle}`);
    await page.getByRole('textbox', { name: named('Title') }).fill(title);
    await fill();
    await this.save();
    await expect(page.getByRole('status', { name: 'Status message' }))
      .toContainText(`${typeLabel} ${title} has been created.`);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(title);
    return this.currentNodeId();
  }

  /**
   * Creates a taxonomy term in a vocabulary, by vocabulary machine name.
   *
   * The term goes under a parent term when `parent` is given. `fill` completes the other term fields.
   */
  async createTerm(vocabulary: string, name: string, options: { parent?: string; fill?: () => Promise<void> } = {}) {
    const page = this.page;
    await page.goto(`/admin/structure/taxonomy/manage/${vocabulary}/add`);
    await page.getByRole('textbox', { name: named('Name') }).fill(name);
    await options.fill?.();
    if (options.parent) {
      // The parent list is under Relations, which is closed unless terms can have several parents. A top-level term
      // is listed by name only.
      const parents = page.getByRole('listbox', { name: 'Parent terms' });
      if (!(await parents.isVisible())) await page.getByText('Relations', { exact: true }).click();
      await parents.selectOption({ label: options.parent });
    }
    await this.save();
    await expect(page.getByRole('status', { name: 'Status message' })).toContainText(`Created new term ${name}.`);
  }

  /**
   * Creates a reusable block in the block library.
   *
   * The block content has a block description, and layouts and the block layout can place the block. `fill`
   * completes the block fields.
   */
  async createBlock(bundle: string, typeLabel: string, description: string, fill: () => Promise<void> = async () => {}) {
    const page = this.page;
    await page.goto(`/block/add/${bundle}`);
    await page.getByRole('textbox', { name: named('Block description') }).fill(description);
    await fill();
    await this.save();
    await expect(page.getByRole('status', { name: 'Status message' }))
      .toContainText(`${typeLabel} ${description} has been created.`);
  }

  /**
   * Adds a link to a menu, by menu machine name (e.g. 'main').
   *
   * The link goes to one of:
   * - content selected by title from the Link field autocomplete, saved as `entity:node/<nid>`.
   * - a path typed as is ({ path: '/node/12' }), saved as `internal:/node/12`.
   *
   * The link goes under another link of the menu when `parent` is given.
   */
  async addMenuLink(menu: string, title: string, link: string | { path: string }, parent?: string) {
    const page = this.page;
    await page.goto(`/admin/structure/menu/manage/${menu}/add`);
    await page.getByRole('textbox', { name: named('Menu link title') }).fill(title);
    if (typeof link === 'string') await this.pick('Link', link);
    else await page.getByRole('textbox', { name: named('Link') }).fill(link.path);
    // Dashes show the depth of a link in the tree, one more per level. "-- Programme" is at the top of the menu.
    if (parent) await page.getByRole('combobox', { name: 'Parent link' }).selectOption({ label: `-- ${parent}` });
    await this.save();
    await expect(page.getByRole('status', { name: 'Status message' })).toContainText('The menu link has been saved.');
  }

  /**
   * Moves a link from one menu to the top of another menu.
   *
   * The source menu is given by machine name (e.g. 'account'), the target menu by title (e.g. 'Footer'). The link is
   * opened from the list of links of the source menu. This works for links provided by modules, whose edit form only
   * has the position of the link.
   */
  async moveMenuLink(menu: string, title: string, to: string) {
    const page = this.page;
    await page.goto(`/admin/structure/menu/manage/${menu}`);
    await page.getByRole('row').filter({ has: page.getByRole('link', { name: title, exact: true }) })
      .getByRole('link', { name: 'Edit', exact: true }).click();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(`Edit menu link ${title}`);
    await page.getByRole('combobox', { name: 'Parent link' }).selectOption({ label: `<${to}>` });
    await this.save();
    await expect(page.getByRole('status', { name: 'Status message' })).toContainText('The menu link has been saved.');
  }

  /** Adds a translation of a node, lets `fill` change the translated fields, and saves. */
  async translateNode(nid: number, language: string, title: string, fill: () => Promise<void> = async () => {}) {
    const page = this.page;
    await page.goto(`/node/${nid}/translations`);
    await page.getByRole('row', { name: new RegExp(`^${language} `) }).getByRole('link', { name: 'Add' }).click();
    await page.getByRole('textbox', { name: named('Title') }).fill(title);
    await fill();
    await this.save(/^Save/);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(title);
    await page.goto(`/node/${nid}/translations`);
    await expect(page.getByRole('row', { name: new RegExp(`^${language} ${title}`) })).toBeVisible();
  }

  /**
   * Edits a node in a language, lets `fill` change the content, and saves.
   *
   * The language is a langcode, e.g. 'fr', or the original language when not given. The form starts from the latest
   * revision, including a forward revision.
   */
  async editNode(nid: number, typeLabel: string, title: string, fill: () => Promise<void>, langcode?: string) {
    const page = this.page;
    await page.goto(`${langcode ? `/${langcode}` : ''}/node/${nid}/edit`);
    await fill();
    await this.save(/^Save/);
    await expect(page.getByRole('status', { name: 'Status message' }))
      .toContainText(`${typeLabel} ${title} has been updated.`);
  }

  // ---------------------------------------------------------------- revisions

  /** Selects the moderation state to save in: "Save as" on new content, "Change to" after. */
  async moderate(state: string) {
    await this.page.getByRole('combobox', { name: /^(Save as|Change to)/ }).selectOption({ label: state });
  }

  /**
   * Checks or unchecks Published on the form of content that is not moderated.
   *
   * Content saved unpublished from the start was never published. Unpublishing published content saves a new
   * revision that is not published.
   */
  async published(published: boolean) {
    await this.page.getByRole('checkbox', { name: 'Published', exact: true }).setChecked(published);
  }

  /** Describes the revision being saved in its revision log message. */
  async logMessage(message: string) {
    // A translation form labels the revision fields "(all languages)" when untranslatable fields are hidden.
    await this.page.getByRole('textbox', { name: /^Revision log message( \(all languages\))?( ?\*)?$/ }).fill(message);
  }

  /**
   * Finds a node by title in the content overview and returns the node ID.
   *
   * Tests running in other workers made the content that a test builds on, so workers share titles, not IDs.
   */
  async nodeId(title: string): Promise<number> {
    const page = this.page;
    await page.goto(`/admin/content?title=${encodeURIComponent(title)}`);
    const href = await page.getByRole('link', { name: title, exact: true }).first().getAttribute('href');
    const match = href?.match(/\/node\/(\d+)/);
    if (!match) throw new Error(`No node titled ${title} in the content overview`);
    return Number(match[1]);
  }

  private async currentNodeId(): Promise<number> {
    // A node without an alias is at /node/<nid>. Otherwise the Edit tab links to /node/<nid>.
    const match = this.page.url().match(/\/node\/(\d+)/)
      ?? (await this.page.getByRole('link', { name: 'Edit', exact: true }).first().getAttribute('href'))?.match(/\/node\/(\d+)/);
    if (!match) throw new Error(`No node ID in ${this.page.url()}`);
    return Number(match[1]);
  }
}
