import { test } from '../lib/test';
import { Drupal } from '../lib/drupal';

test('Add paragraph types and their fields', async ({ page }) => {
  const drupal = new Drupal(page);

  await test.step('Text: a block of formatted text', async () => {
    await drupal.addParagraphType('Text', 'A block of formatted text.');
    await drupal.addField({ paragraph: 'text' }, { label: 'Text', group: 'Formatted text', type: 'Long text', required: true });
  });

  await test.step('Image: one image from the media library', async () => {
    await drupal.addParagraphType('Image', 'An image from the media library.');
    await drupal.addField({ paragraph: 'image' }, { label: 'Image', group: 'Media', targets: ['Image'], required: true });
    await drupal.addField({ paragraph: 'image' }, { label: 'Caption', group: 'Plain text', type: 'Short text' });
  });

  await test.step('Quote: a quotation and who said it', async () => {
    await drupal.addParagraphType('Quote', 'A quotation and who said it.');
    await drupal.addField({ paragraph: 'quote' }, { label: 'Quote', group: 'Plain text', type: 'Long text', required: true });
    await drupal.addField({ paragraph: 'quote' }, { label: 'Attribution', group: 'Plain text', type: 'Short text' });
  });

  await test.step('People: a list of Person nodes', async () => {
    await drupal.addParagraphType('People', 'A list of people.');
    await drupal.addField({ paragraph: 'people' }, { label: 'Heading', group: 'Plain text', type: 'Short text' });
    await drupal.addField({ paragraph: 'people' }, { label: 'People', group: 'Reference', type: 'Content', targets: ['Person'], unlimited: true });
  });

  // Accordion contains Accordion items, which contain Text and Card: paragraphs three levels deep. Each type is added
  // before the type that contains it, so the inner type can be selected as a target.
  await test.step('Card: a photo linking to a person, venue or event', async () => {
    await drupal.addParagraphType('Card', 'A photo linking to a person, venue or event.');
    await drupal.addField({ paragraph: 'card' }, { label: 'Photo', group: 'Media', targets: ['Image'] });
    await drupal.addField({ paragraph: 'card' }, { label: 'Links to', group: 'Reference', type: 'Content', targets: ['Person', 'Venue', 'Event'] });
  });

  await test.step('Accordion item: a summary and the paragraphs it opens to', async () => {
    await drupal.addParagraphType('Accordion item', 'A summary that opens to show its details.');
    await drupal.addField({ paragraph: 'accordion_item' }, { label: 'Summary', group: 'Plain text', type: 'Short text', required: true });
    await drupal.addField({ paragraph: 'accordion_item' }, { label: 'Details', group: 'Paragraphs', targets: ['Text', 'Card'] });
  });

  await test.step('Accordion: a list of accordion items', async () => {
    await drupal.addParagraphType('Accordion', 'A list of items that open one at a time.');
    await drupal.addField({ paragraph: 'accordion' }, { label: 'Items', group: 'Paragraphs', targets: ['Accordion item'] });
  });
});
