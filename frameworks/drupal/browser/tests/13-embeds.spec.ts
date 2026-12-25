import { expect, test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 4 of the content, beside the landing pages: rich text embedding the media of stage 1, people of stage 2 and an
// event of stage 3.
test('Embed media and content in rich text', async ({ page }) => {
  const editor = new Editor(page);
  const nid: Record<string, number> = {};
  for (const title of ['Opening keynote', 'Ada Lovelace', 'Grace Hopper']) {
    nid[title] = await editor.nodeId(title);
  }

  await editor.createNode('landing_page', 'Landing page', 'Highlights', async () => {
    const keynote = await editor.addParagraph('Sections', 'Text');
    await editor.richText('Text', [
      'The week opens with the keynote.',
      { content: 'Opening keynote' },
      { media: 'keynote', type: 'Image' },
      { media: 'Opening keynote recording', type: 'Remote video' },
    ], keynote);
    const speakers = await editor.addParagraph('Sections', 'Text');
    await editor.richText('Text', [
      'Meet two of the speakers.',
      { content: 'Ada Lovelace' },
      { media: 'ada', type: 'Headshot' },
      { content: 'Grace Hopper' },
      { media: 'grace', type: 'Headshot' },
    ], speakers);
    // URLs of other sites, embedded with URL Embed (<drupal-url>). The Vimeo video is also a recording of the Opening
    // keynote (12-events), so the graph has one node of the video.
    const elsewhere = await editor.addParagraph('Sections', 'Text');
    await editor.richText('Text', [
      'Seen elsewhere.',
      { html: '<drupal-url data-embed-url="https://player.vimeo.com/video/900000010"></drupal-url>' },
      { html: '<drupal-url data-embed-url="https://social.example.org/@falkor/posts/1"></drupal-url>' },
    ], elsewhere);
    // URLs of other sites, embedded with CKEditor Media Embed (<oembed>), in the format without an editor
    // (03-text-formats).
    const shared = await editor.addParagraph('Sections', 'Text');
    await editor.textFormat('Source HTML', shared);
    await editor.richText('Text', [
      { html: '<p>Shared by the speakers.</p>' },
      { html: '<figure class="media"><oembed url="https://www.youtube.com/watch?v=GraphEmbed1"></oembed></figure>' },
      { html: '<figure class="media"><oembed url="https://social.example.org/@falkor/posts/2"></oembed></figure>' },
    ], shared);
  });

  // The Rich text filters render every embed, so none is left as written.
  await expect(page.locator('drupal-entity, drupal-media')).toHaveCount(0);
  // Display embedded entities: the content as the label, a link to the content, in the Entity Embed wrapper.
  for (const [title, id] of Object.entries(nid)) {
    const embed = page.locator('.embedded-entity[data-embed-button="embed_content"][data-entity-type="node"]')
      .filter({ has: page.getByRole('link', { name: title, exact: true }) });
    await expect(embed).toHaveCount(1);
    await expect(embed.getByRole('link')).toHaveAttribute('href', `/node/${id}`);
  }
  // Embed media: the media is rendered through the display, so the image is an image style, not the original file.
  // The image comes from the files directory, or for a headshot, from the bucket of Flysystem through Drupal
  // (/flysystem/files/fly?file=styles%2F…).
  for (const alt of ['Keynote stage', 'Ada Lovelace', 'Grace Hopper']) {
    const img = page.getByRole('img', { name: alt, exact: true });
    await expect(img).toBeVisible();
    await expect(img).toHaveAttribute('src', /\/files\/styles\/|[?&]file=styles%2F/);
    await expect.poll(() => img.evaluate((el: HTMLImageElement) => el.naturalWidth)).toBeGreaterThan(0);
  }
  // The remote video player, in the Media oEmbed iframe, which shows the graph_dev placeholder for the video.
  const player = page.locator('iframe.media-oembed-content');
  await expect(player).toHaveCount(1);
  await expect(player).toHaveAttribute('src', /\/media\/oembed\?url=https%3A\/\/www\.youtube\.com\/watch%3Fv%3DGraphDemo01/);
  await expect(page.frameLocator('iframe.media-oembed-content').getByText('Opening keynote recording')).toBeVisible();
});
