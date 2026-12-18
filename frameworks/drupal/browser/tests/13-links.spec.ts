import { expect, test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 4 of the content, beside the landing pages: the links pages need only the events. One event is the target of a
// redirect.
//
// Links between pages of the site, in every way a link reaches a page:
// - by the page URL (/node/12) or the URL alias.
// - by a redirect (Redirect module) to an alias or to the page URL.
// - absolute, on another base URL of the site (graph.settings base-urls, set by the graph_dev recipe).
//
// Also a link to a private file, by the /system/files URL. The links are in rich text and in a link field. The link
// field also links to content by title (entity:node/12) and to the front page. The graph leads from each link,
// through the URLs, to the page.
//
// A link to another site leads to one remote node per page, however the link is written. Each way of writing the
// link, other than the remote node URL, gets a verbatim link node.
test('Link pages by their URLs, aliases and redirects', async ({ page }) => {
  const editor = new Editor(page);
  await editor.createNode('landing_page', 'Landing page', 'About the conference', async () => {
    await editor.urlAlias('/about');
  });
  const gettingHere = await editor.createNode('landing_page', 'Landing page', 'Getting here', async () => {
    await editor.urlAlias('/getting-here');
  });
  // The page is now at the alias.
  await expect(page).toHaveURL(/\/getting-here$/);

  // Old URLs: one to an alias, one to a page's own URL.
  await editor.addRedirect('directions', '/getting-here');
  await editor.addRedirect('keynote', `/node/${await editor.nodeId('Opening keynote')}`);
  await page.goto('/directions');
  await expect(page).toHaveURL(/\/getting-here$/);

  // A document in the private file system (10-media), which Drupal serves at /system/files/…. Nothing references the
  // media item. Only this link leads to the file.
  const agreement = await editor.mediaFileUrl('speaker-agreement');
  expect(agreement).toMatch(/^\/system\/files\//);

  await editor.createNode('landing_page', 'Landing page', 'Useful links', async () => {
    const links = await editor.addParagraph('Sections', 'Text');
    await editor.richText('Text', [
      'Everything you need before you arrive.',
      { link: `/node/${gettingHere}`, text: 'How to get here' },
      { link: '/about', text: 'About the conference' },
      { link: '/directions', text: 'Directions' },
      { link: '/keynote', text: 'The keynote' },
      { link: agreement, text: 'The speaker agreement' },
      // The same page on other base URLs of the site.
      { link: 'http://localhost/about', text: 'About, locally' },
      { link: 'https://graph.ddev.site/getting-here', text: 'Getting here, on the dev site' },
      // Another site's page.
      { link: 'https://www.computerhistory.org/babbage/', text: 'The Difference Engine' },
      // The same page written other ways, each a verbatim link node leading to the one remote node
      // (https://www.computerhistory.org/babbage); the last written as that URL, so no verbatim link node.
      { link: 'https://www.computerhistory.org/babbage#engine', text: 'The engine' },
      { link: 'http://www.computerhistory.org/babbage/?utm_source=falkor', text: 'The Difference Engine, tracked' },
      { link: 'https://www.computerhistory.org/babbage', text: 'The Difference Engine, as normalised' },
      // A video written three ways, one remote node (https://www.youtube.com/watch?v=dQw4w9WgXcQ).
      { link: 'https://youtu.be/dQw4w9WgXcQ?si=falkor', text: 'The talk, shared' },
      { link: 'https://m.youtube.com/watch?v=dQw4w9WgXcQ&t=42s', text: 'The talk, from 42 seconds' },
      { link: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', text: 'The talk' },
    ], links);
    await editor.links('Useful links', [
      { url: '/about', text: 'About' },
      { url: `Getting here (${gettingHere})`, text: 'Getting here' },
      { url: '<front>', text: 'Home' },
      { url: '<nolink>', text: 'More to come' },
      { url: 'https://www.computerhistory.org/', text: 'Computer History Museum' },
      // The same site written another way: both are https://www.computerhistory.org/.
      { url: 'http://WWW.computerhistory.org', text: 'Computer History Museum, again' },
      { url: 'http://localhost/directions', text: 'Directions, locally' },
    ]);
  });
  await expect(page.getByRole('link', { name: 'Directions', exact: true })).toHaveAttribute('href', '/directions');
});
