import { expect, test } from '../lib/test';
import type { Locator, Page } from '@playwright/test';

// After the content: the map of the Graph tab opens the graph of another node in place (soft navigation). The map is
// kept, and the page is not loaded again. Going back loads the page.
test('Open the graph of a node in place from the map', async ({ page }) => {
  // A landing page related to people, venues, events and media (13-related).
  await page.goto('/admin/content?title=Further+reading');
  const edit = await page.getByRole('link', { name: 'Edit Further reading', exact: true }).getAttribute('href');
  const graph = edit!.replace(/\/edit(\?.*)?$/, '/graph');
  await page.goto(graph);

  const map = page.locator('#graph-map');
  await expect(map).toHaveAttribute('data-soft-navigation', '');
  const subject = await map.getAttribute('data-subject');
  await expect(map.locator('.graph-map__status')).not.toHaveText('Loading…');
  // A full page load drops both marks.
  await page.evaluate(() => {
    (window as unknown as { graphMapTest: boolean }).graphMapTest = true;
    (document.getElementById('graph-map') as unknown as { graphMapTest: boolean }).graphMapTest = true;
  });

  await openAnotherNode(page, map, subject!);

  await expect(page).not.toHaveURL(graph);
  await expect(page).toHaveURL(/\/graph(\/[^/?#]+)?$/);
  expect(await page.evaluate(() => (window as unknown as { graphMapTest?: boolean }).graphMapTest)).toBe(true);
  expect(await page.evaluate(() => (document.getElementById('graph-map') as unknown as { graphMapTest?: boolean }).graphMapTest)).toBe(true);

  // Going back loads the page of the first node, with the map of the first node.
  await page.goBack();
  await expect(page).toHaveURL(graph);
  await expect(map).toHaveAttribute('data-subject', subject!);
  expect(await page.evaluate(() => (window as unknown as { graphMapTest?: boolean }).graphMapTest)).toBeUndefined();
});

/**
 * Ctrl+clicks a node other than the subject on the map canvas, and waits for the map to follow the node.
 *
 * The nodes are drawn on a canvas, so the node positions are not in the page. The pointer moves over a grid of points
 * on the canvas. The canvas shows the pointer cursor over a node.
 */
async function openAnotherNode(page: Page, map: Locator, subject: string): Promise<void> {
  const box = (await map.locator('[data-graph-map-canvas]').boundingBox())!;
  const canvas = map.locator('[data-graph-map-canvas]');
  for (let row = 1; row < 16; row++) {
    for (let column = 1; column < 24; column++) {
      const x = box.x + (box.width * column) / 24;
      const y = box.y + (box.height * row) / 16;
      await page.mouse.move(x, y);
      // The map finds the node under the pointer at the next frame.
      await page.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))));
      if (await canvas.evaluate((element) => element.style.cursor) !== 'pointer') {
        continue;
      }
      await page.keyboard.down('Control');
      await page.mouse.click(x, y);
      await page.keyboard.up('Control');
      // The subject node itself opens the same page: the map keeps the subject.
      try {
        await expect(map).not.toHaveAttribute('data-subject', subject, { timeout: 2_000 });
        return;
      }
      catch {
        continue;
      }
    }
  }
  throw new Error('No node on the map opens the graph of another node.');
}
