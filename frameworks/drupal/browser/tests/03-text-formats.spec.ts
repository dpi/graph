import { test } from '../lib/test';
import { Drupal } from '../lib/drupal';

// The minimal profile has only Plain text. Rich text sorts first, so formatted text fields default to Rich text.
// The Rich text toolbar embeds media (<drupal-media>, the Drupal media button of Media), content (<drupal-entity>,
// the Embed content button) and webforms (<drupal-entity>, the Embed webform button), so the embed buttons are added
// first.
test('Add a Rich text format with CKEditor 5', async ({ page }) => {
  const drupal = new Drupal(page);
  await test.step('Embed content button', () => drupal.addEmbedButton('Embed content', 'Content'));
  await test.step('Embed webform button', () => drupal.addEmbedButton('Embed webform', 'Webform'));
  await drupal.addCkeditorFormat('Rich text', {
    roles: ['Authenticated user'],
    // With uploads disabled, the Image button inserts images by URL (hotlinking).
    buttons: ['Link', 'Bulleted list', 'Numbered list', 'Image', 'Drupal media', 'Embed content', 'Embed webform', 'Source'],
    filters: [
      'Limit allowed HTML tags and correct faulty HTML',
      'Restrict images to this site',
      'Embed media',
      'Display embedded entities',
    ],
  });
  await drupal.configureSourceEditing('rich_text', [
    '<img srcset sizes>',
    '<source src srcset type media>',
    '<video src poster controls>',
    '<audio src controls>',
    '<track src kind srclang label>',
    '<iframe src title>',
    '<object data type>',
    '<embed src type>',
  ].join(' '));
});
