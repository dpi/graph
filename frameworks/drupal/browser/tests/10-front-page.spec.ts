import { expect, test } from '../lib/test';
import { Drupal } from '../lib/drupal';
import { Editor } from '../lib/editor';

// Stage 1 of the content, beside the media: the front page of the site. The front page is a landing page with a title
// and nothing else, so the page fields reference nothing (only what every page has: the content type and the author),
// and the page is made first. The root of each site URL, and every link to <front>, lead to the front page.
test('Make a mostly blank landing page the front page', async ({ page }) => {
  const editor = new Editor(page);
  const nid = await editor.createNode('landing_page', 'Landing page', 'Falkor Conference');
  await new Drupal(page).setFrontPage(`/node/${nid}`);

  await page.goto('/');
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Falkor Conference');
});
