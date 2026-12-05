import { test } from '../lib/test';
import { Drupal } from '../lib/drupal';

// The minimal profile ships no media types.
test('Add media types', async ({ page }) => {
  const drupal = new Drupal(page);
  await test.step('Image', () => drupal.addMediaType('Image', 'Image', 'Photos and illustrations.'));
  await test.step('Headshot', () => drupal.addMediaType('Headshot', 'Image', 'A portrait photo of a person.'));
  await test.step('Remote video', () => drupal.addMediaType('Remote video', 'Remote video', 'A YouTube or Vimeo video.'));
  await test.step('Document', () => drupal.addMediaType('Document', 'File', 'A PDF for the organisers: floor plans, agreements.'));
});

// Headshots are stored in the S3 bucket (the s3:// scheme of the graph_dev recipe, on RustFS). Images are stored on
// disk.
test('Upload headshots to S3', async ({ page }) => {
  await new Drupal(page).setUploadDestination({ media: 'headshot' }, 'Image', 'Flysystem: s3');
});

// Documents are stored in the private file system (private://, which build.sh sets up outside the web root). Drupal
// serves each file (/system/files/…) to people who can view the media item.
test('Upload documents to the private file system', async ({ page }) => {
  await new Drupal(page).setUploadDestination({ media: 'document' }, 'File', 'Private files');
});

// Entity Clone (installed by the graph_dev recipe) clones only the entity types enabled in the Entity Clone settings.
// Media is enabled for the Shared media files report of the File audit (10-media-audit): a media item cloned with the
// same file.
test('Let Entity Clone clone media', async ({ page }) => {
  await page.goto('/admin/config/system/entity-clone/cloneable-entities');
  await page.locator('input[name="cloneable_entities[table][media][value]"]').check();
  await page.getByRole('button', { name: 'Save configuration' }).click();
  await new Drupal(page).expectStatus('The configuration options have been saved.');
});

// Rich text (03-text-formats) embeds media as <drupal-media>, rendered by the Embed media filter. The filter defaults
// allow every media type, in the Default view mode. The settings are set explicitly here, now that media types exist.
test('Let Rich text embed the media types', async ({ page }) => {
  await new Drupal(page).configureMediaEmbed('rich_text', { defaultViewMode: 'Default', mediaTypes: ['Image', 'Headshot', 'Remote video'] });
});
