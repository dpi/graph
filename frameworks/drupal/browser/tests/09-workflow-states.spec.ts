import { test } from '../lib/test';
import { Drupal } from '../lib/drupal';

// Extends the Editorial workflow of 09-moderation, so content can be in every revision state of the graph (the
// 15-states specs). The transitions are the transitions of the Editorial workflow of the Standard profile.
//
// - Archived is an unpublished state whose revision is the default revision. Archiving published content leaves a
//   past revision, and no current or future revision.
// - Archived content is restored to Draft, which makes a future revision, or to Published.
// - Events are moderated, so the paragraphs of an event can be in a draft or in an archived revision.
// - Image and Remote video media are moderated, so a media item can be archived or have a draft, apart from the
//   content that uses the media item. New events and media still start Published.
test('Add the Archived state to the Editorial workflow', async ({ page }) => {
  const drupal = new Drupal(page);
  await drupal.addModerationState('editorial', 'Archived', { published: false, defaultRevision: true });
  await drupal.addModerationTransition('editorial', 'Archive', ['Published'], 'Archived');
  await drupal.addModerationTransition('editorial', 'Restore to Draft', ['Archived'], 'Draft');
  await drupal.addModerationTransition('editorial', 'Restore', ['Archived'], 'Published');
});

test('Moderate events, images and remote videos', async ({ page }) => {
  const drupal = new Drupal(page);
  await drupal.moderateBundles('editorial', 'Content types', ['Event']);
  await drupal.moderateBundles('editorial', 'Media types', ['Image', 'Remote video']);
});
