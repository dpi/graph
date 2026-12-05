import { test } from '../lib/test';
import { Drupal } from '../lib/drupal';

// Moderated venues can have forward revisions: a Draft saved after the Published default
// revision. New venues still start Published, as venues did before moderation.
test('Moderate venues', async ({ page }) => {
  const drupal = new Drupal(page);
  await drupal.addModerationWorkflow('Editorial', ['Venue'], 'Published');
});
