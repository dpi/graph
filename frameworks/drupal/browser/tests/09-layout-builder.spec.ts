import { test } from '../lib/test';
import { Drupal } from '../lib/drupal';

// Block types for inline and reusable blocks, and a content type with a layout per node. Drupal 11 adds no fields to
// a new block type, so each type gets the fields for the type.
test('Add block types, inline and reusable, and a content type built with Layout Builder', async ({ page }) => {
  const drupal = new Drupal(page);

  await test.step('Text block: formatted text', async () => {
    await drupal.addBlockType('Text', 'Formatted text, written in the editor.');
    await drupal.addField({ block: 'text' }, { label: 'Body', group: 'Formatted text', type: 'Long text', required: true });
  });

  await test.step('Media block: one image from the media library, and the content it relates to', async () => {
    await drupal.addBlockType('Media', 'An image from the media library, and the content it relates to.');
    await drupal.addField({ block: 'media' }, { label: 'Media', group: 'Media', targets: ['Image'], required: true });
    await drupal.addField({ block: 'media' }, { label: 'Related', group: 'Reference', type: 'Content', targets: ['Person', 'Venue', 'Event'], unlimited: true });
  });

  // Promo blocks are made in the block library instead of in a layout. Layouts place the reusable blocks by uuid.
  await test.step('Promo block: a message promoting an event, tagged with topics', async () => {
    await drupal.addBlockType('Promo', 'A reusable block promoting an event.');
    await drupal.addField({ block: 'promo' }, { label: 'Message', group: 'Formatted text', type: 'Long text' });
    await drupal.addField({ block: 'promo' }, { label: 'Event', group: 'Reference', type: 'Content', targets: ['Event'], required: true });
    await drupal.addField({ block: 'promo' }, { label: 'Topics', group: 'Reference', type: 'Taxonomy term', targets: ['Topics'], unlimited: true });
  });

  await test.step('Layout page: Layout Builder, with a layout per node', async () => {
    await drupal.addContentType('Layout page', 'A page laid out in sections of blocks.');
    await drupal.enableLayoutBuilder('layout_page');
  });
});
