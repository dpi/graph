import { test as base, expect, type BrowserContext, type Page } from '@playwright/test';

export { expect };

/**
 * Extends the Playwright `test` with a login per worker and person.
 *
 * `test` is logged in as the site editor (DRUPAL_USER), with a session per worker. `as` opens a page logged in as
 * another person that build.sh creates (`reviewer`, `translator`). The password of each person is the same as the
 * name.
 *
 * No login uses the first user (uid 1), which the graph skips. The graph links a page to the people who own, created
 * and revised the page only for people in the graph.
 *
 * Workers run in parallel, and Drupal stores status messages in the session. With one shared session, a page load in
 * one worker can show, and so use up, the "has been created" message that another worker is waiting for. So each
 * worker logs in once as each person, and the tests of the worker reuse that login.
 */
export const test = base.extend<{ as: (user: string) => Promise<Page> }, { logIn: (user: string, pass?: string) => Promise<string>; workerStorageState: string }>({
  storageState: ({ workerStorageState }, use) => use(workerStorageState),

  workerStorageState: [async ({ logIn }, use) => {
    await use(await logIn(process.env.DRUPAL_USER ?? 'editor', process.env.DRUPAL_PASS ?? 'editor'));
  }, { scope: 'worker' }],

  logIn: [async ({ browser }, use, workerInfo) => {
    const files = new Map<string, Promise<string>>();
    const logIn = async (user: string, pass: string) => {
      const file = `.auth/worker-${workerInfo.parallelIndex}-${user}.json`;
      const page = await browser.newPage({ baseURL: workerInfo.project.use.baseURL, storageState: undefined });
      await page.goto('/user/login');
      await page.getByLabel('Username').fill(user);
      await page.getByLabel('Password').fill(pass);
      await page.getByRole('button', { name: 'Log in' }).click();
      await expect(page.getByRole('heading', { level: 1 })).toHaveText(user);
      await page.context().storageState({ path: file });
      await page.close();
      return file;
    };
    await use((user, pass = user) => {
      if (!files.has(user)) files.set(user, logIn(user, pass));
      return files.get(user)!;
    });
  }, { scope: 'worker' }],

  as: async ({ browser, logIn }, use, testInfo) => {
    const contexts: BrowserContext[] = [];
    await use(async (user) => {
      const context = await browser.newContext({ baseURL: testInfo.project.use.baseURL, storageState: await logIn(user) });
      // The same timeout as the page of the test (actionTimeout in playwright.config.ts).
      context.setDefaultTimeout(testInfo.project.use.actionTimeout ?? 0);
      contexts.push(context);
      return context.newPage();
    });
    await Promise.all(contexts.map((context) => context.close()));
  },
});
