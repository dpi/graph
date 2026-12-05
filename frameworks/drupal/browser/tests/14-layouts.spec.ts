import { test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 5 of the content, beside the revisions in three languages: layout pages, each with a separate layout. A layout
// has sections of inline blocks (Text and Media block content that only the layout uses) and reusable blocks from the
// block library (stages 1 and 4), placed by uuid. A Media block can relate the image to people, venues and events.
// Each page is a separate test, so the pages run in parallel.
test('Lay out the visitor guide in two sections', async ({ page }) => {
  const editor = new Editor(page);
  const nid = await editor.createNode('layout_page', 'Layout page', 'Visitor guide');
  await editor.openLayout(nid);
  await editor.addSection('One column', 'Welcome');
  await editor.addInlineBlock('Welcome', 'Content', 'Text', 'Welcome', (form) =>
    editor.richText('Body', 'Everything you need for two days on campus.', form));
  await editor.addSection('Two column', 'Getting here');
  await editor.addInlineBlock('Getting here', 'First', 'Text', 'Directions', (form) =>
    editor.richText('Body', 'Take the 12 bus to Babbage Hall; the doors open at nine.', form));
  await editor.addInlineBlock('Getting here', 'Second', 'Media', 'The hall', async (form) => {
    await editor.chooseMedia('Media', 'hall.jpg', form);
    await editor.pickMany('Related', ['Babbage Hall', 'Opening keynote'], form);
  });
  await editor.saveLayout();
});

test('Lay out the garden terrace page in one section', async ({ page }) => {
  const editor = new Editor(page);
  const nid = await editor.createNode('layout_page', 'Layout page', 'Garden terrace');
  await editor.openLayout(nid);
  await editor.addSection('Two column', 'Terrace');
  await editor.addInlineBlock('Terrace', 'First', 'Media', 'The terrace', async (form) => {
    await editor.chooseMedia('Media', 'garden.jpg', form);
    await editor.pickMany('Related', ['The Garden Room'], form);
  });
  await editor.addInlineBlock('Terrace', 'Second', 'Text', 'Lunch outside', (form) =>
    editor.richText('Body', 'Lunch is served on the terrace when the weather allows.', form));
  await editor.saveLayout();
});

test('Lay out the keynote page with two media blocks', async ({ page }) => {
  const editor = new Editor(page);
  const nid = await editor.createNode('layout_page', 'Layout page', 'About the keynote');
  await editor.openLayout(nid);
  await editor.addSection('One column', 'Stage');
  await editor.addInlineBlock('Stage', 'Content', 'Media', 'The stage', async (form) => {
    await editor.chooseMedia('Media', 'keynote.jpg', form);
    await editor.pickMany('Related', ['Opening keynote', 'Grace Hopper', 'Alan Turing'], form);
  });
  await editor.addInlineBlock('Stage', 'Content', 'Text', 'Seating', (form) =>
    editor.richText('Body', 'Seats are not reserved; the front rows fill first.', form));
  await editor.addSection('Two column', 'Around the hall');
  // Related is optional: this one relates to nothing.
  await editor.addInlineBlock('Around the hall', 'First', 'Media', 'The hall', (form) =>
    editor.chooseMedia('Media', 'hall.jpg', form));
  // The schedule places this promo too: one reusable block in two layouts.
  await editor.addReusableBlock('Around the hall', 'Second', 'Keynote promo');
  await editor.saveLayout();
});

test('Lay out the schedule from reusable blocks', async ({ page }) => {
  const editor = new Editor(page);
  const nid = await editor.createNode('layout_page', 'Layout page', 'Schedule');
  await editor.openLayout(nid);
  await editor.addSection('One column', 'Introduction');
  await editor.addInlineBlock('Introduction', 'Content', 'Text', 'Two days', (form) =>
    editor.richText('Body', 'Talks in the morning, workshops and panels after lunch.', form));
  await editor.addSection('Three column', 'Highlights');
  await editor.addReusableBlock('Highlights', 'First', 'Keynote promo');
  await editor.addReusableBlock('Highlights', 'Second', 'Workshop promo');
  await editor.addReusableBlock('Highlights', 'Third', 'Panel promo');
  await editor.addSection('One column', 'Small print');
  await editor.addReusableBlock('Small print', 'Content', 'Code of conduct');
  await editor.saveLayout();
});
