import { test } from '../lib/test';
import { Drupal } from '../lib/drupal';

test('Add languages', async ({ page }) => {
  const drupal = new Drupal(page);
  for (const language of ['French', 'German', 'Spanish']) {
    await test.step(language, () => drupal.addLanguage(language));
  }
});

test('Make content and paragraphs translatable', async ({ page }) => {
  const drupal = new Drupal(page);
  // References (terms too), media and numbers are the same in every language. Paragraphs fields must be shared, and
  // the paragraphs in those fields are translated instead.
  await test.step('Content types', () =>
    drupal.enableTranslation('Content', ['Person', 'Venue', 'Event', 'Landing page'], {
      Person: ['Photo', 'Expertise'],
      Venue: ['Capacity', 'Photos', 'Tour video', 'Website'],
      Event: ['Date', 'Venue', 'Speakers', 'Body', 'Track', 'Topics'],
      'Landing page': ['Sections', 'Featured events'],
    }));
  await test.step('Paragraph types', () =>
    drupal.enableTranslation('Paragraph', ['Text', 'Image', 'Quote', 'People'], {
      Image: ['Image'],
      People: ['People'],
    }));
});
