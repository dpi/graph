import { test } from '../lib/test';
import { Drupal } from '../lib/drupal';

// A webform with file uploads, which 10-webform submits.
test('Add a job application webform with file uploads', async ({ page }) => {
  const drupal = new Drupal(page);
  const webform = await drupal.addWebform('Job application');
  await drupal.addWebformElement(webform, 'textfield', 'Your name');
  await drupal.addWebformElement(webform, 'webform_document_file', 'CV');
  await drupal.addWebformElement(webform, 'webform_image_file', 'Photos', { unlimited: true });
});
