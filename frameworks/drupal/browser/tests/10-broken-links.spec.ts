import { expect, test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 1 of the content, beside the media: the broken-links page needs only the landing page type.
//
// Broken links: a page whose rich text and link field lead to pages and files that do not exist. The graph has the
// URLs and files that the links name, and nothing else to find the targets. The links are to:
// - pages and files of this site, by path and absolute (on another base URL of the site, with a query and a
//   fragment).
// - a percent-encoded file name, an image style derivative, and a missing file in the private file system
//   (/system/files/…).
// - pages and files of other sites, protocol-relative too.
// - pages of other sites that redirect, in the link field. Several links end at one final URL, after one to three
//   redirects, so the Links report of the Reachability module has redirects to show. One link is the final URL of
//   another link, and has no redirect.
//
// The links are in every element that loads or links to a URL (HtmlUrls), except the <area> of <map>, which CKEditor
// drops. A few links are made with the Link button. The rest are written with the Source button, as no other button
// makes most of the elements. The "Restrict images to this site" filter of Rich text swaps an <img> of a missing or
// remote file for an error icon, but keeps the srcset.

/** Gets the URL of a file in the public files directory of the site, by path. */
const files = (path: string) => `/sites/default/files/2026-01/${path}`;

/** Links made with the Link button. */
const typed = [
  { link: '/no-such-page', text: 'A page that is not there' },
  { link: files('programme.pdf'), text: 'The programme' },
  { link: 'https://cdn.example.org/brochures/falkor-2026.pdf', text: 'The brochure' },
];

/** Links to pages of other sites that redirect. The links of each group end at the same final URL. */
const redirected = [
  // Each link ends at https://classic.drupal.org/project/drupal.
  { url: 'https://drupal.org/project/drupal', text: 'Drupal core, short host' },
  { url: 'https://www.drupal.org/node/3060', text: 'Drupal core, by node id' },
  { url: 'https://drupal.org/node/3060', text: 'Drupal core, short host and node id' },
  // Each link ends at https://github.com/drupal/drupal.
  { url: 'https://www.github.com/drupal/drupal', text: 'Drupal on GitHub, with www' },
  { url: 'https://github.com/drupal/drupal.git', text: 'Drupal on GitHub, clone URL' },
  // The first link ends at the second link, which has no redirect.
  { url: 'https://php.net/strlen', text: 'strlen, short host' },
  { url: 'https://www.php.net/strlen', text: 'strlen, direct' },
];

/** Links written with the Source button. */
const written = [
  { link: '/node/999999', text: 'Content that is not there' },
  { link: files('caf%C3%A9%20menu.pdf'), text: 'The café menu' },
  { link: '/sites/default/files/styles/large/public/2026-01/poster.jpg', text: 'The poster, large' },
  { link: '/system/files/board/minutes.pdf', text: 'The board minutes' },
  { link: `https://graph.ddev.site${files('floor-plan.pdf')}?v=2#page=3`, text: 'The floor plan, on the dev site' },
  { link: 'http://localhost/gone-away?from=newsletter#top', text: 'A page that went away, locally' },
  { link: 'https://example.com/conference/2025/', text: 'The 2025 conference' },
];

const html = `
${written.map(({ link, text }) => `<p><a href="${link}">${text}</a></p>`).join('\n')}
<p><img src="${files('banner.jpg')}" srcset="${files('banner-640.jpg')} 640w, https://images.example.com/banner-1280.jpg 1280w" sizes="100vw" alt="Banner"></p>
<p><img src="https://images.example.com/sponsor.png" alt="Sponsor"></p>
<video src="${files('welcome.mp4')}" poster="${files('welcome-poster.jpg')}" controls><track src="${files('welcome.vtt')}" kind="captions" srclang="en" label="English"></video>
<video controls><source src="https://video.example.net/highlights.webm" type="video/webm"><source src="${files('highlights.mp4')}" type="video/mp4"></video>
<audio src="https://podcasts.example.net/episodes/42.mp3" controls></audio>
<iframe src="https://maps.example.com/embed?venue=babbage-hall" title="Map to the venue"></iframe>
<iframe src="/forms/registration-closed" title="Registration"></iframe>
<object data="${files('seating.svg')}" type="image/svg+xml"></object>
<embed src="//cdn.example.org/widgets/countdown.js" type="text/javascript">
`;

test('Link to pages and files that are not there', async ({ page }) => {
  const editor = new Editor(page);
  await editor.createNode('landing_page', 'Landing page', 'Broken links', async () => {
    const text = await editor.addParagraph('Sections', 'Text');
    await editor.richText('Text', ['Links that lead nowhere.', ...typed, { html }], text);
    await editor.links('Useful links', [
      { url: '/no-such-page', text: 'Nowhere' },
      { url: '/node/999999', text: 'No content' },
      { url: files('schedule.pdf'), text: 'The schedule' },
      { url: 'https://graph.ddev.site/old/programme', text: 'The old programme' },
      { url: 'https://example.com/tickets', text: 'Tickets' },
      ...redirected,
    ]);
  });

  // Each link and element is on the page as written, after CKEditor and the format filters.
  for (const { link, text } of [...typed, ...written]) {
    await expect(page.getByRole('link', { name: text, exact: true })).toHaveAttribute('href', link);
  }
  const content = page.locator('main');
  await expect(content.locator(`img[srcset*="${files('banner-640.jpg')}"]`)).toHaveCount(1);
  await expect(content.locator(`video[src="${files('welcome.mp4')}"][poster="${files('welcome-poster.jpg')}"]`)).toHaveCount(1);
  await expect(content.locator(`track[src="${files('welcome.vtt')}"]`)).toHaveCount(1);
  await expect(content.locator(`source[src="${files('highlights.mp4')}"]`)).toHaveCount(1);
  await expect(content.locator('audio[src="https://podcasts.example.net/episodes/42.mp3"]')).toHaveCount(1);
  await expect(content.locator('iframe[src="/forms/registration-closed"]')).toHaveCount(1);
  await expect(content.locator(`object[data="${files('seating.svg')}"]`)).toHaveCount(1);
  await expect(content.locator('embed[src="//cdn.example.org/widgets/countdown.js"]')).toHaveCount(1);
  await expect(page.getByRole('link', { name: 'The schedule', exact: true })).toHaveAttribute('href', files('schedule.pdf'));
});
