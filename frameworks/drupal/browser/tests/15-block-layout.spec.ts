import { test } from '../lib/test';
import { Drupal } from '../lib/drupal';

// Stage 6 of the content, beside the menus: reusable blocks of the block library (stages 1 and 4) placed in the Stark
// block layout by uuid, as the layouts of stage 5 place blocks. The keynote promo is in two layouts and the sidebar.
test('Place the keynote promo and the code of conduct in Stark', async ({ page }) => {
  const drupal = new Drupal(page);
  await drupal.placeBlock('stark', 'Right sidebar', 'Keynote promo');
  await drupal.placeBlock('stark', 'Footer', 'Code of conduct');
});
