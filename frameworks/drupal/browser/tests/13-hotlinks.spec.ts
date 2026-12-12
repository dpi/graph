import { expect, test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 4 of the content, beside the landing pages. The hotlinks page needs only the media, and waits until now to use
// the workers that the landing pages leave idle (playwright.config.ts).
//
// Only the images on disk are hotlinked. The headshots are in the bucket of Flysystem, served by Drupal
// (/flysystem/files/fly?file=…), and the "Restrict images to this site" filter of Rich text removes an image that is
// not a local file.
const hotlinked = ['keynote', 'hall', 'garden'];

const KEYNOTE_VIDEO = 'https://youtu.be/GraphDemo01?si=aG90bGluaw';

test('Hotlink media files from rich text', async ({ page }) => {
  const editor = new Editor(page);
  const files: Record<string, string> = {};
  for (const name of hotlinked) {
    files[name] = await editor.mediaFileUrl(name);
  }

  await editor.createNode('landing_page', 'Landing page', 'Welcome', async () => {
    const keynote = await editor.addParagraph('Sections', 'Text');
    await editor.richText('Text', [
      'The keynote opens the conference.',
      { image: files.keynote, alt: 'Keynote stage' },
      // The keynote recording, as in the remote media (10-media) but shared another way. Both URLs are the same video
      // in the graph.
      { link: KEYNOTE_VIDEO, text: 'Watch the keynote again' },
    ], keynote);
    const venues = await editor.addParagraph('Sections', 'Text');
    await editor.richText('Text', [
      'Talks are in Babbage Hall, workshops in The Garden Room.',
      { image: files.hall, alt: 'Babbage Hall' },
      { image: files.garden, alt: 'The Garden Room' },
    ], venues);
  });
  // The page shows the original files, straight from the files directory, not image styles.
  await expect(page.getByRole('link', { name: 'Watch the keynote again' })).toHaveAttribute('href', KEYNOTE_VIDEO);
  for (const name of hotlinked) {
    const img = page.locator(`img[src="${files[name]}"]`);
    await expect(img).toBeVisible();
    await expect.poll(() => img.evaluate((el: HTMLImageElement) => el.naturalWidth)).toBeGreaterThan(0);
  }
});
