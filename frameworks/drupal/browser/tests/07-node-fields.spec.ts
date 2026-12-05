import { test } from '../lib/test';
import { Drupal } from '../lib/drupal';

test('Add fields to content types, including references between them', async ({ page }) => {
  const drupal = new Drupal(page);
  const person = { node: 'person' };
  const venue = { node: 'venue' };
  const event = { node: 'event' };
  const landing = { node: 'landing_page' };

  await test.step('Person: job title, headshot, biography', async () => {
    await drupal.addField(person, { label: 'Job title', group: 'Plain text', type: 'Short text' });
    await drupal.addField(person, { label: 'Photo', group: 'Media', targets: ['Headshot'] });
    await drupal.addField(person, { label: 'Biography', group: 'Formatted text', type: 'Long text' });
  });

  await test.step('Venue: address, capacity, photos, floor plan', async () => {
    await drupal.addField(venue, { label: 'Address', group: 'Plain text', type: 'Long text' });
    await drupal.addField(venue, { label: 'Capacity', group: 'Number', type: 'Integer' });
    await drupal.addField(venue, { label: 'Photos', group: 'Media', targets: ['Image'], unlimited: true });
    // A document in the private file system (05-media-types).
    await drupal.addField(venue, { label: 'Floor plan', group: 'Media', targets: ['Document'] });
  });

  await test.step('Event: date, venue and speakers references, paragraph body', async () => {
    await drupal.addField(event, { label: 'Date', group: 'Date and time', type: 'Datetime', required: true });
    await drupal.addField(event, { label: 'Venue', group: 'Reference', type: 'Content', targets: ['Venue'] });
    await drupal.addField(event, { label: 'Speakers', group: 'Reference', type: 'Content', targets: ['Person'], unlimited: true });
    await drupal.addField(event, { label: 'Body', group: 'Paragraphs', targets: ['Text', 'Image', 'Quote'] });
  });

  await test.step('Landing page: paragraph sections, featured events, related content and media, useful links and a banner', async () => {
    await drupal.addField(landing, { label: 'Sections', group: 'Paragraphs', targets: ['Text', 'Image', 'Quote', 'People', 'Accordion'] });
    await drupal.addField(landing, { label: 'Featured events', group: 'Reference', type: 'Content', targets: ['Event'], unlimited: true });
    // A dynamic entity reference: each item is content or media, whichever the editor selects.
    await drupal.addField(landing, {
      label: 'Related',
      group: 'Reference',
      type: 'Dynamic entity reference',
      unlimited: true,
      entityTypes: { Content: ['Event', 'Landing page', 'Person', 'Venue'], Media: ['Image', 'Headshot'] },
    });
    // Links to pages of the site and of others: paths, content, the front page.
    await drupal.addField(landing, { label: 'Useful links', group: 'Link', unlimited: true });
    // An image uploaded to the page itself, not to the media library. The file entity belongs to no media item, so
    // the Files outside media report of the File audit lists the file (10-media-audit).
    await drupal.addField(landing, { label: 'Banner', group: 'File upload', type: 'Image' });
  });
});
