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

  await test.step('Venue: address, capacity, photos, floor plan, tour video, website, signage, directions', async () => {
    await drupal.addField(venue, { label: 'Address', group: 'Plain text', type: 'Long text' });
    await drupal.addField(venue, { label: 'Capacity', group: 'Number', type: 'Integer' });
    await drupal.addField(venue, { label: 'Photos', group: 'Media', targets: ['Image'], unlimited: true });
    // A document in the private file system (05-media-types).
    await drupal.addField(venue, { label: 'Floor plan', group: 'Media', targets: ['Document'] });
    // A remote video, so a moderated venue has external media in past, current and draft revisions (14-revision-states).
    await drupal.addField(venue, { label: 'Tour video', group: 'Media', targets: ['Remote video'] });
    // Links of other sites, so a moderated venue has links in past, current and draft revisions, and in two or three of
    // them at once (14-revision-states, the Reachability Links report).
    await drupal.addField(venue, { label: 'Website', group: 'Link', unlimited: true });
    // An image uploaded to the venue itself. A venue is moderated, so the file of a past revision or of a draft is
    // referenced in one revision state only (14-audit-revision-states, the Stale usage report of the File audit).
    await drupal.addField(venue, { label: 'Signage', group: 'File upload', type: 'Image' });
    // Rich text on a moderated type, so a link in text to a file is in one revision state only
    // (14-audit-revision-states, the Broken file links report of the File audit).
    await drupal.addField(venue, { label: 'Directions', group: 'Formatted text', type: 'Long text' });
    // A page of another site in a frame, in a field of the Iframe module. The graph and the Reachability Links report
    // have the venue as the origin of the page.
    await drupal.addField(venue, { label: 'Map', group: 'Iframe' });
    // An inline frame media item (05-media-types), so the page in the frame has the media item as the origin.
    await drupal.addField(venue, { label: 'Seating plan', group: 'Media', targets: ['Inline frame'] });
  });

  await test.step('Event: date, venue and speakers references, paragraph body, recordings, trailer', async () => {
    await drupal.addField(event, { label: 'Date', group: 'Date and time', type: 'Datetime', required: true });
    await drupal.addField(event, { label: 'Venue', group: 'Reference', type: 'Content', targets: ['Venue'] });
    await drupal.addField(event, { label: 'Speakers', group: 'Reference', type: 'Content', targets: ['Person'], unlimited: true });
    await drupal.addField(event, { label: 'Body', group: 'Paragraphs', targets: ['Text', 'Image', 'Quote'] });
    // The videos of the event, in a field of the Video Embed Field module: each value is the URL of a video, with no
    // media item. The graph and the Reachability Media report have the event as the origin of each video.
    await drupal.addField(event, { label: 'Recordings', group: 'Video Embed', unlimited: true });
    // The trailer of the event, in a field of the YouTube Field module: the value is the URL of a video, and the
    // module keeps the id of the video.
    await drupal.addField(event, { label: 'Trailer', group: 'YouTube video' });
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
