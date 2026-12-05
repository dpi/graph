import { expect, test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 4 of the content, beside the landing pages: a dynamic entity reference to content and media of the earlier
// stages: media, people, venues and events. 10-related-pages relates landing pages with the same field.
test('Relate content and media with a dynamic entity reference', async ({ page }) => {
  const editor = new Editor(page);
  const related = [
    { type: 'Content', title: 'Opening keynote' },
    { type: 'Content', title: 'Ada Lovelace' },
    { type: 'Content', title: 'Babbage Hall' },
    { type: 'Media', title: 'keynote' },
    { type: 'Media', title: 'hall' },
  ];

  await editor.createNode('landing_page', 'Landing page', 'Further reading', async () => {
    await editor.pickTyped('Related', related);
  });

  // The default display of the field shows the label of each item as a link to the item.
  for (const { title } of related) {
    await expect(page.getByRole('link', { name: title, exact: true })).toBeVisible();
  }
});
