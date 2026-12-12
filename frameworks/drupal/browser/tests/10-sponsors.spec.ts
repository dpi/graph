import { readFileSync } from 'node:fs';
import path from 'node:path';
import { expect, test } from '../lib/test';
import { Drupal } from '../lib/drupal';
import { Editor } from '../lib/editor';
import { S3 } from '../lib/s3';

// Stage 1 of the content, beside the media: the sponsor logos, in the bucket of the S3 File System module (s3fs, the
// s3:// scheme, 05-media-types). s3fs links to each file in the bucket, and the browser fetches the file from RustFS.
//
// The tests run one after another: the last refreshes the s3fs file metadata cache, which would miss an upload made
// while the cache is rebuilt. The graph is checked once build.sh has built the graph (20-s3fs).

test.describe.configure({ mode: 'serial' });

/** The URL of a file in the bucket of s3fs: https://graph.ddev.site/graph-s3fs/2026-09/acme.jpg in DDEV. */
const fileUrl = (name: string) => new RegExp(`^https?://[^/]+/graph-s3fs/\\d{4}-\\d{2}/${name}(_\\d+)?\\.jpg$`);

/** Whether an image has loaded: the browser decoded the image, so the image has a width. */
const loaded = (img: import('@playwright/test').Locator) =>
  expect.poll(() => img.evaluate((el: HTMLImageElement) => el.complete && el.naturalWidth)).toBeGreaterThan(0);

// Each sponsor logo is a fixture uploaded under a name of its own. The landing page embeds the first and links to the
// second (below), and the third loses its file (the last test).
const logos: [file: string, alt: string, as: string][] = [
  ['hall.jpg', 'Difference Engines Ltd', 'difference-engines.jpg'],
  ['garden.jpg', 'Jacquard Looms', 'jacquard-looms.jpg'],
  ['keynote.jpg', 'A sponsor whose sponsorship lapsed', 'lapsed-sponsor.jpg'],
];

for (const [file, alt, as] of logos) {
  const name = as.replace(/\.jpg$/, '');
  test(`Upload the sponsor logo ${as} to the S3 File System`, async ({ page }) => {
    const editor = new Editor(page);
    await editor.uploadImage('sponsor_logo', file, alt, as);

    // The media item links to the file in the bucket, and the form previews the image: an image style, which s3fs
    // makes in the bucket when first asked for.
    await page.goto(`/media/${await editor.mediaId(name)}/edit`);
    await expect(page.getByRole('link', { name: new RegExp(`^${name}(_\\d+)?\\.jpg$`) })).toHaveAttribute('href', fileUrl(name));
    await loaded(page.locator('.image-preview img, .image-widget img').first());

    // The Files listing links to the file in the bucket too.
    await page.goto(`/admin/content/files?filename=${as}`);
    const link = page.getByRole('link', { name: new RegExp(`^${name}(_\\d+)?\\.jpg$`) });
    await expect(link).toHaveAttribute('href', fileUrl(name));

    // The file itself, from RustFS.
    const response = await page.request.get(String(await link.getAttribute('href')));
    expect(response.ok()).toBe(true);
    expect(response.headers()['content-type']).toBe('image/jpeg');
  });
}

// The Our sponsors page embeds one logo from the media library (<drupal-media>), and links to the file of another by
// the file's URL in the bucket. The graph has the link as a link to the file in s3:// (20-s3fs).
test('Show the sponsors on a landing page', async ({ page }) => {
  const editor = new Editor(page);
  const jacquard = await editor.mediaFileUrl('jacquard-looms');
  expect(jacquard).toMatch(fileUrl('jacquard-looms'));

  await editor.createNode('landing_page', 'Landing page', 'Our sponsors', async () => {
    const text = await editor.addParagraph('Sections', 'Text');
    await editor.richText('Text', [
      'Difference Engines Ltd sponsors the keynote.',
      { media: 'difference-engines', type: 'Sponsor logo' },
      { link: jacquard, text: 'The Jacquard Looms logo' },
    ], text);
  });

  // The embedded logo is an image style of the file, from the bucket, or from s3fs's route that makes the image style
  // and then redirects to the bucket.
  const logo = page.getByRole('img', { name: 'Difference Engines Ltd', exact: true });
  await expect(logo).toBeVisible();
  await expect(logo).toHaveAttribute('src', /^https?:\/\/[^/]+\/graph-s3fs\/styles\/|\/s3\/files\/styles\//);
  await loaded(logo);
  await expect(page.getByRole('link', { name: 'The Jacquard Looms logo' })).toHaveAttribute('href', jacquard);
});

// Findings of the File audit (20-s3fs), made in the bucket behind Drupal's back, as another program with the
// credentials would:
// - Orphaned files: an object no file entity has, which an old site left in the bucket.
// - Files not on disk: the object of the lapsed sponsor's logo is deleted, and the file entity stays.
// Then the s3fs file metadata cache is refreshed from the bucket, as after any change to the bucket outside Drupal.
test('Change the bucket outside Drupal, then refresh the s3fs cache', async ({ page }) => {
  const s3 = new S3('graph-s3fs');
  await s3.put('old-site/sponsors/analytical-society.jpg', readFileSync(path.resolve(__dirname, '../fixtures/images/alan.jpg')));

  const lapsed = new URL(await new Editor(page).mediaFileUrl('lapsed-sponsor'));
  await s3.delete(decodeURIComponent(lapsed.pathname.replace(/^\/graph-s3fs\//, '')));
  expect((await page.request.get(lapsed.href)).status()).toBe(404);

  await page.goto('/admin/config/media/s3fs/actions');
  await page.getByRole('button', { name: 'Refresh file metadata cache' }).click();
  await new Drupal(page).expectStatus('The cached list of files has been refreshed');
});
