import { expect, test } from '../lib/test';

// Sets the reachability settings to record URLs in every revision state, including past. The module records current
// and future by default. With past too, the venue tour videos and website links of 14-revision-states are tracked in
// every state they have.
test('Reachability records every revision state', async ({ page }) => {
  await page.goto('/admin/config/graph/reachability');
  await page.getByRole('group', { name: 'Revisions' }).getByRole('checkbox', { name: 'Past' }).check();
  await page.getByRole('button', { name: 'Save configuration' }).click();
  await expect(page.getByText('The configuration options have been saved.')).toBeVisible();
});
