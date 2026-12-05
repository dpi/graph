import { test } from '../lib/test';
import { Drupal } from '../lib/drupal';

// Two vocabularies: Tracks, a hierarchy (Talks above Keynotes and Panels), and Topics, a flat list of terms that
// reference each other. People and events are tagged with terms, and so is the Promo block type (09-layout-builder).
test('Add vocabularies, and term references from people and events', async ({ page }) => {
  const drupal = new Drupal(page);

  await test.step('Tracks: the strands of the programme, nested', () =>
    drupal.addVocabulary('Tracks', 'The strands of the programme, from broad to narrow.'));

  await test.step('Topics: what the programme is about, each related to others', async () => {
    await drupal.addVocabulary('Topics', 'Subjects that people know about and events cover.');
    await drupal.addField({ vocabulary: 'topics' }, { label: 'See also', group: 'Reference', type: 'Taxonomy term', targets: ['Topics'], unlimited: true });
  });

  await test.step('Person: expertise in topics', () =>
    drupal.addField({ node: 'person' }, { label: 'Expertise', group: 'Reference', type: 'Taxonomy term', targets: ['Topics'], unlimited: true }));

  await test.step('Event: one track, any number of topics', async () => {
    await drupal.addField({ node: 'event' }, { label: 'Track', group: 'Reference', type: 'Taxonomy term', targets: ['Tracks'] });
    await drupal.addField({ node: 'event' }, { label: 'Topics', group: 'Reference', type: 'Taxonomy term', targets: ['Topics'], unlimited: true });
  });
});
