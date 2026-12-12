import { expect, test, type Page } from '../lib/test';
import { Editor } from '../lib/editor';

// After the graph: build.sh runs this spec once the graph is built from the content (`dr graph:load`, `dr graph:seed`).
// The graph lists the files of the bucket of the S3 File System module (the s3:// scheme, the s3fs-files feature) and of
// the bucket of Flysystem (the fly:// scheme, the flysystem-files feature). The findings of the File audit were made in
// the bucket of s3fs by 10-sponsors.

/** A table of the Graph tab, by the heading of the table's first column: 'Uses' or 'Used by'. */
const graphTable = (page: Page, column: 'Uses' | 'Used by') =>
  page.getByRole('table').filter({ has: page.getByRole('columnheader', { name: column, exact: true }) });

/** Opens the Graph tab of the file of a media item, by the media item's name. */
async function openFileGraph(page: Page, mediaName: string) {
  await page.goto(`/media/${await new Editor(page).mediaId(mediaName)}/edit`);
  const fid = await page.locator('input[name$="[0][fids]"]').first().inputValue();
  expect(fid).toMatch(/^\d+$/);
  await page.goto(`/file/${fid}/graph`);
}

test('The File systems page lists the S3 File System and Flysystem buckets', async ({ page }) => {
  await page.goto('/admin/config/graph/file-systems');
  const row = (scheme: string) => page.getByRole('row').filter({ has: page.getByRole('cell', { name: `${scheme}://`, exact: true }) });

  await expect(row('s3').getByRole('cell').nth(1)).toHaveText('S3 bucket');
  await expect(row('fly').getByRole('cell').nth(1)).toHaveText('Flysystem');
  // Each bucket leaves out what Drupal generates (the image styles that s3fs and Flysystem make in the bucket), and
  // code. s3fs stores no public or private files here, so s3:// leaves out no folder of those.
  for (const scheme of ['s3', 'fly']) {
    const filter = row(scheme).getByRole('cell').nth(2);
    await expect(filter.getByRole('definition').first()).toHaveText('.htaccess, styles');
    await expect(filter).toContainText('*.php');
    await expect(filter).not.toContainText('s3fs-public');
  }
});

test('The Graph tab of a sponsor logo file shows the file in the bucket of s3fs', async ({ page }) => {
  await openFileGraph(page, 'difference-engines');
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(/^Graph of difference-engines(_\d+)?\.jpg$/);

  const file = graphTable(page, 'Uses').getByRole('row').filter({ hasText: /s3:\/\/\d{4}-\d{2}\/difference-engines(_\d+)?\.jpg/ });
  await expect(file).toHaveCount(1);
  await expect(file).toContainText('s3:// (S3 file)');
  await expect(file).toContainText('URI');

  const media = graphTable(page, 'Used by').getByRole('row').filter({ hasText: 'difference-engines' });
  await expect(media).toContainText('Sponsor logo (Media)');
});

test('The Graph tab of a headshot file shows the file in the bucket of Flysystem', async ({ page }) => {
  await openFileGraph(page, 'ada');
  const file = graphTable(page, 'Uses').getByRole('row').filter({ hasText: /fly:\/\/\d{4}-\d{2}\/ada(_\d+)?\.jpg/ });
  await expect(file).toHaveCount(1);
  await expect(file).toContainText('fly:// (Flysystem file)');
});

// The page embeds a logo (<drupal-media>) and links to the file of another in the bucket (10-sponsors). The link is to
// the file in s3://, not to a file entity: the graph has the file by the bucket URL of s3fs.
test('The Graph tab of the sponsors page shows the embedded logo and the linked file', async ({ page }) => {
  await page.goto('/admin/content?title=Our+sponsors');
  await page.getByRole('link', { name: 'Our sponsors', exact: true }).click();
  await page.goto(`${new URL(page.url()).pathname}/graph`);

  const uses = graphTable(page, 'Uses');
  await expect(uses.getByRole('row').filter({ hasText: 'difference-engines' })).toContainText('Sponsor logo (Media)');
  const linked = uses.getByRole('row').filter({ hasText: /s3:\/\/\d{4}-\d{2}\/jacquard-looms(_\d+)?\.jpg/ });
  await expect(linked).toHaveCount(1);
  await expect(linked).toContainText('s3:// (S3 file)');
  await expect(linked).toContainText('Sections › Text › Text');
});

test('Orphaned files lists the object no file entity has in the bucket of s3fs', async ({ page }) => {
  await page.goto('/admin/reports/file-audit/orphaned-files');
  await expect(page.getByRole('row').filter({ hasText: 's3://old-site/sponsors/analytical-society.jpg' })).toHaveCount(1);
  // Every uploaded sponsor logo has a file entity.
  await expect(page.getByRole('row').filter({ hasText: /s3:\/\/\d{4}-\d{2}\// })).toHaveCount(0);
});

test('Files not on disk lists the sponsor logo whose object was deleted from the bucket of s3fs', async ({ page }) => {
  await page.goto('/admin/reports/file-audit/files-not-on-disk');
  await expect(page.getByRole('row').filter({ hasText: /s3:\/\/\d{4}-\d{2}\/lapsed-sponsor(_\d+)?\.jpg/ })).toHaveCount(1);
  await expect(page.getByRole('row').filter({ hasText: /difference-engines|jacquard-looms/ })).toHaveCount(0);

  // The media item of the logo is broken media: its file entity's file is not in the bucket.
  await page.goto('/admin/reports/file-audit/broken-media');
  await expect(page.getByRole('row').filter({ hasText: 'lapsed-sponsor' })).toHaveCount(1);
});

/** Checks that the Files on disk report links each sponsor logo in s3fs to a URL that serves the file. */
async function expectServedLinks(page: Page) {
  await page.goto('/admin/reports/file-audit/files?file-system=s3');
  const links = page.getByRole('link', { name: /^s3:\/\/\d{4}-\d{2}\/(difference-engines|jacquard-looms)(_\d+)?\.jpg$/ });
  await expect(links).toHaveCount(2);
  for (const href of await links.evaluateAll((elements) => elements.map((element) => (element as HTMLAnchorElement).href))) {
    const response = await page.request.get(href);
    expect(response.status(), href).toBe(200);
    expect(response.headers()['content-type'], href).toBe('image/jpeg');
  }
}

test('Files on disk links each file in the bucket of s3fs to the file', async ({ page }) => {
  await expectServedLinks(page);
});

// s3fs links to the site's own origin in DDEV (build.sh), where Drupal makes the file links site paths. SITE_URL is
// that origin, set only in DDEV (.ddev/docker-compose.playwright.yaml).
test('Files on disk links each file in the bucket of s3fs to the file, on the site origin', async ({ browser }) => {
  test.skip(!process.env.SITE_URL, 'SITE_URL is not set');
  const page = await browser.newPage({ baseURL: process.env.SITE_URL });
  await page.goto('/user/login');
  await page.getByLabel('Username').fill(process.env.DRUPAL_USER ?? 'editor');
  await page.getByLabel('Password').fill(process.env.DRUPAL_PASS ?? 'editor');
  await page.getByRole('button', { name: 'Log in' }).click();
  await expectServedLinks(page);
  await page.close();
});
