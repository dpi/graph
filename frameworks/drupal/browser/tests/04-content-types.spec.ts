import { test } from '../lib/test';
import { Drupal } from '../lib/drupal';

test('Add content types', async ({ page }) => {
  const drupal = new Drupal(page);
  await test.step('Person', () => drupal.addContentType('Person', 'A speaker or organiser.'));
  await test.step('Venue', () => drupal.addContentType('Venue', 'A place where events happen.'));
  await test.step('Event', () => drupal.addContentType('Event', 'Something happening at a venue, with speakers.'));
  await test.step('Landing page', () => drupal.addContentType('Landing page', 'A page built from paragraphs.'));
});
