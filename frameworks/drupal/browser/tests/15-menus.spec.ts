import { test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 6 of the content, last: links in the menus that the block layout places, to pages of every earlier stage. Each
// menu is a separate test. The menu links are added top down, so a parent exists before the links under the parent.
test('Add the main navigation: the programme and the visitor guide, with pages under each', async ({ page }) => {
  const editor = new Editor(page);
  await editor.addMenuLink('main', 'Programme', 'Programme');
  await editor.addMenuLink('main', 'Opening keynote', 'Opening keynote', 'Programme');
  await editor.addMenuLink('main', 'Compilers workshop', 'Compilers workshop', 'Programme');
  await editor.addMenuLink('main', 'Visitor guide', 'Visitor guide');
  await editor.addMenuLink('main', 'Garden terrace', 'Garden terrace', 'Visitor guide');
  // A path typed in, rather than content picked: the link is to the path, which the router finds the page at.
  await editor.addMenuLink('main', 'Schedule', { path: `/node/${await editor.nodeId('Schedule')}` });
  // The front page, and another site's.
  await editor.addMenuLink('main', 'Home', { path: '<front>' });
  await editor.addMenuLink('main', 'Computer History Museum', { path: 'https://www.computerhistory.org/' });
});

test('Add the footer menu: getting in touch and further reading, and the account link', async ({ page }) => {
  const editor = new Editor(page);
  await editor.addMenuLink('footer', 'Get in touch', 'Get in touch');
  await editor.addMenuLink('footer', 'Further reading', 'Further reading');
  // The My account link of the User module, not content. The link moves from the user account menu, which no block
  // places.
  await editor.moveMenuLink('account', 'My account', 'Footer');
});
