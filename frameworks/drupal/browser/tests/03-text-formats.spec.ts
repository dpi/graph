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
    // Url Embed is last, so the Source button stays clear of the sidebar handle of the admin theme, which covers the
    // end of a full toolbar row.
    buttons: ['Link', 'Bulleted list', 'Numbered list', 'Image', 'Drupal media', 'Embed content', 'Embed webform', 'Source', 'Url Embed'],
    filters: [
      'Limit allowed HTML tags and correct faulty HTML',
      'Restrict images to this site',
      'Embed media',
      'Display embedded entities',
      // URL Embed renders <drupal-url>, which the Url Embed button lets the editor keep. The element is written with
      // the Source button (13-embeds). The graph_dev module renders a placeholder, so nothing is fetched.
      'Display embedded URLs',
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

// CKEditor Media Embed renders <oembed>. The toolbar button of the module needs a CKEditor 5 library built for the
// CKEditor 5 version of core, which the site does not install. So the element is written in a format without an
// editor (13-embeds). The name sorts after Rich text, so formatted text fields still default to Rich text. The
// people of the build are administrators, who can use every format. The graph_dev module renders a placeholder, so
// nothing is fetched.
test('Add a Source HTML format without an editor', async ({ page }) => {
  await new Drupal(page).addTextFormat('Source HTML', { filters: ['Convert Oembed tags to media embeds'] });
});
