import { test } from '../lib/test';
import { Drupal } from '../lib/drupal';

// The menus of the front-end theme, as blocks. The minimal profile places only Tools and Administration in Stark, so
// the main navigation and the footer menu go in the regions made for those menus. The menu links are content (stage
// 6, 15-menus), and so are the reusable blocks that the block layout places (15-block-layout).
test('Place the main navigation and footer menus in Stark', async ({ page }) => {
  const drupal = new Drupal(page);
  await drupal.placeBlock('stark', 'Primary menu', 'Main navigation');
  await drupal.placeBlock('stark', 'Footer', 'Footer');
});
