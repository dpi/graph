import { expect, test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 1 of the content, beside the media: landing pages that relate landing pages by the dynamic entity reference, in
// three shapes. Arrows point from a page to the related pages. The pages need no other content, so the pages are made
// first. Each test uses different titles, so the autocomplete finds the right page. 13-related relates content and
// media with the same field.

/** Fills the Related field with landing pages, by title. */
function relating(editor: Editor, titles: string[]) {
  return () => editor.pickTyped('Related', titles.map((title) => ({ type: 'Content', title })));
}

/** Asserts the page shown links to each of the titles. */
async function expectLinks(editor: Editor, titles: string[]) {
  for (const title of titles) {
    await expect(editor.page.getByRole('link', { name: title, exact: true })).toBeVisible();
  }
}

test('Converging: Landing page -> Landing page <- Landing page', async ({ page }) => {
  const editor = new Editor(page);
  await editor.createNode('landing_page', 'Landing page', 'Converging hub');
  for (const title of ['Converging left', 'Converging right']) {
    await editor.createNode('landing_page', 'Landing page', title, relating(editor, ['Converging hub']));
    await expectLinks(editor, ['Converging hub']);
  }
});

test('Diverging: Landing page <- Landing page -> Landing page', async ({ page }) => {
  const editor = new Editor(page);
  const ends = ['Diverging left', 'Diverging right'];
  for (const title of ends) await editor.createNode('landing_page', 'Landing page', title);
  await editor.createNode('landing_page', 'Landing page', 'Diverging hub', relating(editor, ends));
  await expectLinks(editor, ends);
});

test('Mutual: Landing page <-> Landing page <-> Landing page', async ({ page }) => {
  const editor = new Editor(page);
  const [left, hub, right] = ['Mutual left', 'Mutual hub', 'Mutual right'];

  // A page can relate only a page saved earlier. The hub is related both ways, so the hub relates the ends after the
  // ends are saved.
  const hubNid = await editor.createNode('landing_page', 'Landing page', hub);
  for (const title of [left, right]) {
    await editor.createNode('landing_page', 'Landing page', title, relating(editor, [hub]));
    await expectLinks(editor, [hub]);
  }
  await editor.editNode(hubNid, 'Landing page', hub, relating(editor, [left, right]));
  await expectLinks(editor, [left, right]);
});
