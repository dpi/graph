import { request, type FullConfig } from '@playwright/test';

/**
 * Loads the login page once, before any worker starts.
 *
 * Drupal creates a cache table the first time something writes to the table. The page cache is written only for
 * anonymous visitors, which in this build is only the login page. When all workers log in at once on a site that has
 * not served the page yet, the workers race to create cache_page, and some fail with "Table 'cache_page' doesn't
 * exist".
 */
export default async function globalSetup(config: FullConfig) {
  const context = await request.newContext({ baseURL: config.projects[0].use.baseURL });
  const response = await context.get('/user/login');
  if (!response.ok()) throw new Error(`The login page answered ${response.status()}`);
  await context.dispose();
}
