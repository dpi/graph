import { expect, test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 1 of the content, beside the media: one of each finding of the File audit's reports of self-hosted media, and
// a broken reference (the Broken references report, the File audit's Missing media), each its own test, so they run
// side by side. MediaReportTestBase (the auditfiles module's Kernel tests) makes the same
// findings, and a test for each report checks the report lists its own.
//
// Each media item is a fixture uploaded under a name of its own, so no other spec, which finds media by the fixture's
// name, finds one of these.

test('Broken media: delete the file of a media item', async ({ page }) => {
  const editor = new Editor(page);
  await editor.uploadImage('image', 'keynote.jpg', 'An old poster', 'old-poster.jpg');

  // The file entity's ID, from the media item's form: the image field's hidden file ID.
  await page.goto(`/media/${await editor.mediaId('old-poster')}/edit`);
  const fid = await page.locator('input[name="field_media_image[0][fids]"]').inputValue();
  expect(fid).toMatch(/^\d+$/);

  // Deleting the file entity leaves the media item referencing a file that is no longer there. With a destination, as
  // the Files view's Delete links have: without one, core's form links Cancel to the file's own page, which a file
  // entity does not have, and fails.
  await page.goto(`/file/${fid}/delete?destination=/admin/content/files`);
  await editor.save('Delete');
  await expect(page.getByRole('contentinfo', { name: 'Status message' })).toContainText('has been deleted');
});

test('Unused media: upload a media item nothing uses', async ({ page }) => {
  await new Editor(page).uploadImage('image', 'garden.jpg', 'A flyer nobody shows', 'flyer.jpg');
});

test('Files outside media: upload an image straight to a page', async ({ page }) => {
  const editor = new Editor(page);
  await editor.createNode('landing_page', 'Landing page', 'Media audit', async () => {
    await editor.uploadToField('Banner', 'hall.jpg', 'The hall, as a banner', 'banner.jpg');
  });
  await expect(page.locator('main img[src*="banner"]')).toHaveCount(1);
});

test('Shared media files: clone a media item, keeping its file', async ({ page }) => {
  const editor = new Editor(page);
  await editor.uploadImage('image', 'alan.jpg', 'The conference logo', 'logo.jpg');

  // Entity Clone copies the media item; the file is a reference it clones only when asked to, and is not asked.
  await page.goto(`/entity_clone/media/${await editor.mediaId('logo')}`);
  for (const box of await page.getByRole('checkbox').all()) {
    if (await box.isChecked()) await box.uncheck();
  }
  await editor.save('Clone');
  await expect(page.getByRole('contentinfo', { name: 'Status message' })).toContainText('was cloned');
});

test('Missing media: embed a media item in a page, then delete the media item', async ({ page }) => {
  const editor = new Editor(page);
  await editor.uploadImage('image', 'grace.jpg', 'A speaker who withdrew', 'withdrawn-speaker.jpg');
  await editor.createNode('landing_page', 'Landing page', 'Withdrawn speaker', async () => {
    const text = await editor.addParagraph('Sections', 'Text');
    await editor.richText('Text', ['A speaker who withdrew.', { media: 'withdrawn-speaker', type: 'Image' }], text);
  });

  // The page still embeds the media item, which the graph keeps as a broken reference (the missing-entities feature).
  await page.goto(`/media/${await editor.mediaId('withdrawn-speaker')}/delete`);
  await editor.save('Delete');
  await expect(page.getByRole('contentinfo', { name: 'Status message' })).toContainText('has been deleted');
});
