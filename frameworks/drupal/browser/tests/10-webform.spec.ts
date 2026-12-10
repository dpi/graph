import { readFileSync } from 'node:fs';
import path from 'node:path';
import { expect, test } from '../lib/test';
import { Editor } from '../lib/editor';
import type { Page } from '@playwright/test';

// Stage 1 of the content, beside the media: the webform page needs only the landing page type and the Text
// paragraphs. The Contact webform of Webform is a config entity, and Entity Embed still embeds the webform by uuid.
test('Embed a webform in rich text', async ({ page }) => {
  const editor = new Editor(page);

  await editor.createNode('landing_page', 'Landing page', 'Get in touch', async () => {
    const contact = await editor.addParagraph('Sections', 'Text');
    await editor.richText('Text', [
      'Questions about the programme? Write to us.',
      { webform: 'Contact' },
    ], contact);
  });

  // The Display embedded entities filter renders every embed, so no <drupal-entity> is left. The Rendered entity
  // display shows the webform form.
  await expect(page.locator('drupal-entity')).toHaveCount(0);
  const embed = page.locator('.embedded-entity[data-embed-button="embed_webform"][data-entity-type="webform"]');
  await expect(embed).toHaveCount(1);
  for (const label of ['Your Name', 'Your Email', 'Subject', 'Message']) {
    await expect(embed.getByRole('textbox', { name: label })).toBeVisible();
  }
  await expect(embed.getByRole('button', { name: 'Send message' })).toBeVisible();
});

// Job applications to the webform of 09-webforms, by logged in users and by a visitor. Each upload has a file name of its
// own, so no other spec finds the files.

test('Apply for a job with a CV and photos', async ({ page }) => {
  await apply(page, 'Ada Lovelace', { cv: 'ada-lovelace-cv.pdf', photos: ['ada-lovelace-portrait.jpg', 'ada-lovelace-desk.jpg'] });
});

test('Apply for a job without logging in', async ({ browser }, testInfo) => {
  // A visitor, with no session. The submission and the uploads belong to the anonymous user.
  const context = await browser.newContext({ baseURL: testInfo.project.use.baseURL, storageState: { cookies: [], origins: [] } });
  const page = await context.newPage();
  await apply(page, 'Grace Hopper', { cv: 'grace-hopper-cv.pdf', photos: ['grace-hopper-portrait.jpg'] });
  await context.close();
});

test('Withdrawn CV: apply for a job, then delete the CV file', async ({ page }) => {
  await apply(page, 'Alan Turing', { cv: 'alan-turing-cv.pdf' });

  // The submission still names the deleted file, which the graph keeps as a broken reference (the missing-entities
  // feature). The Delete link of the Files view is in the operations dropbutton, after Graph, and has a destination.
  await page.goto('/admin/content/files?filename=alan-turing-cv');
  const remove = page.getByRole('row', { name: /alan-turing-cv/ }).locator('a[href*="/delete"]');
  await page.goto((await remove.getAttribute('href'))!);
  await new Editor(page).save('Delete');
  await expect(page.locator('[data-drupal-messages]')).toContainText(/The file alan-turing-cv(_\d+)?\.pdf has been deleted/);
});

const FIXTURES = path.resolve(__dirname, '../fixtures');

/** Gets a fixture to upload under another file name: documents/speaker-agreement.pdf, or images/<name>.jpg. */
function upload(as: string, fixture: string) {
  const mimeType = as.endsWith('.pdf') ? 'application/pdf' : 'image/jpeg';
  return { name: as, mimeType, buffer: readFileSync(path.join(FIXTURES, fixture)) };
}

/** Submits the Job application webform with a CV, and photos when given, as the user of the page. */
async function apply(page: Page, name: string, files: { cv: string; photos?: string[] }) {
  await page.goto('/form/job-application');
  await page.getByRole('textbox', { name: 'Your name' }).fill(name);
  // One file at a time: each upload replaces the element, and the next file is chosen in the new element.
  const images = ['ada.jpg', 'alan.jpg', 'grace.jpg'];
  for (const [i, photo] of (files.photos ?? []).entries()) {
    await chooseFiles(page, 'photos', [upload(photo, `images/${images[i % images.length]}`)]);
    await expect(page.getByText(uploaded(photo))).toBeVisible();
  }
  await chooseFiles(page, 'cv', [upload(files.cv, 'documents/speaker-agreement.pdf')]);
  await expect(page.getByText(uploaded(files.cv))).toBeVisible();
  await page.getByRole('button', { name: 'Submit' }).click();
  await expect(page.getByText('New submission added to Job application.')).toBeVisible();
}

/**
 * Chooses files for a file element of the Job application webform, which uploads the files.
 *
 * The files upload only once Drupal has attached file.js to the input, and while no file input is disabled. file.js
 * disables the other file inputs for a second during an upload.
 */
async function chooseFiles(page: Page, key: string, files: ReturnType<typeof upload>[]) {
  const input = page.locator(`input[type="file"][name^="files[${key}]"]`);
  await expect(input).toHaveAttribute('data-once', /\bauto-file-upload\b/);
  await expect(page.locator('input[type="file"]:disabled')).toHaveCount(0);
  const reply = page.waitForResponse((r) => r.url().includes('ajax_form=1'));
  await input.setInputFiles(files);
  await reply;
  await new Editor(page).waitForAjax();
}

/**
 * Matches the name of an uploaded file, as the form shows the file.
 *
 * Drupal adds `_0`, `_1`, ... to the file name when the folder already has a file of that name.
 */
function uploaded(fileName: string): RegExp {
  const [, base, extension] = /^(.*)(\.\w+)$/.exec(fileName)!;
  return new RegExp(`^${base}(_\\d+)?${extension.replace('.', '\\.')}$`);
}
