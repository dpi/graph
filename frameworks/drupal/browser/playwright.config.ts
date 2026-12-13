import { defineConfig } from '@playwright/test';

// The build is one story on one site, told in projects:
//
//   config: 03 to 09, one spec at a time, in file order. Each spec saves configuration, which rebuilds caches and
//           routes, so two specs at once would race.
//
//   10 ── 11 ── 12 ── 13 ── 14 ── 15: the content, in stages. Each stage waits for the previous stage.
//
// Playwright runs projects in waves, one dependency level at a time. A wave starts only once the previous wave is
// done, so a stage lasts as long as the longest test of the stage. The tests of a stage run in parallel: the tests
// make separate things, and later stages find those things by title. Within a stage, Playwright starts the tests in
// project order, then file order. Each spec is in the first stage that has everything the spec needs. The exception
// is a spec that nothing later needs, which goes in a stage where workers would otherwise be idle:
//
//   10  media and terms, and what needs no content at all: the front page, the Code of conduct block, the
//       embedded webform, job applications with uploads, landing pages relating landing pages, broken links, the
//       media audit findings
//   11  people (media, topics) and venues (media)
//   12  events (people, venues, terms); beside the events, revisions in one language (media)
//   13  landing pages, promo blocks, embeds, links and related items (events); beside those, hotlinks
//       (media)
//   14  layouts (promo blocks); beside the layouts, revisions in three languages (media)
//   15  menus (layouts, landing pages), the block layout (blocks) and translations (the programme)
//   16  the Graph tab map, with the content of the earlier stages (builds nothing)
//
// Measured with 6 workers, each stage ends with the longest test of the stage: the topics, a person, an event, the
// embeds, a layout and the main menu, about 12, 6, 8, 16, 15 and 8 seconds, 71 in all.
//
// Config and content are not ordered against each other, so run config and content as two runs, config first
// (build.sh does this). The checks of the graph (20-) are a third run, after build.sh has built the graph from the
// content: the reports of the File audit and the files in the S3 buckets are as of the last build of the graph. Each worker logs in with a separate session (lib/test.ts). A failure anywhere stops the run.
// PLAYWRIGHT_WORKERS sets how many browsers run at once (.ddev/docker-compose.playwright.yaml sets the variable).
// Past 6, the workers only slow each other down in Drupal.
const content = { fullyParallel: true };

export default defineConfig({
  testDir: './tests',
  globalSetup: './lib/global-setup.ts',
  workers: Number(process.env.PLAYWRIGHT_WORKERS ?? 6),
  maxFailures: 1,
  timeout: 5 * 60_000,
  expect: { timeout: 15_000 },
  reporter: [['list'], ['html', { open: 'never', outputFolder: 'report' }]],
  use: {
    browserName: 'firefox',
    // DDEV serves the s3fs files (https://graph.ddev.site/graph-s3fs/…) with a certificate the container does not trust.
    ignoreHTTPSErrors: true,
    baseURL: process.env.BASE_URL ?? 'http://web',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    actionTimeout: 30_000,
  },
  projects: [
    { name: 'config', testMatch: /0[1-9]-.*\.spec\.ts/, workers: 1 },
    // Stage 10 is split into two projects, so the terms, listed first, start first. The topics test is the longest
    // test of stage 10.
    { name: 'terms', testMatch: /10-taxonomy\.spec\.ts/, ...content },
    { name: 'media and pages on their own', testMatch: /10-(?!taxonomy).*\.spec\.ts/, ...content },
    { name: 'people and venues', testMatch: /11-.*\.spec\.ts/, dependencies: ['terms', 'media and pages on their own'], ...content },
    { name: 'events', testMatch: /12-.*\.spec\.ts/, dependencies: ['people and venues'], ...content },
    { name: 'landing pages and blocks', testMatch: /13-.*\.spec\.ts/, dependencies: ['events'], ...content },
    { name: 'layouts', testMatch: /14-.*\.spec\.ts/, dependencies: ['landing pages and blocks'], ...content },
    { name: 'menus, block layout and translations', testMatch: /15-.*\.spec\.ts/, dependencies: ['layouts'], ...content },
    // Checks the Graph tab map against the content; builds nothing. The map draws with WebGL, which Firefox has only
    // when headed, so the browser opens in the virtual display that build.sh runs Playwright in (xvfb-run).
    { name: 'graph map', testMatch: /16-.*\.spec\.ts/, dependencies: ['menus, block layout and translations'], ...content, use: { headless: false } },
    { name: 'the graph', testMatch: /20-.*\.spec\.ts/, ...content },
  ],
});
