import { test } from '../lib/test';
import { Editor } from '../lib/editor';
import { history } from '../lib/revisions';

// Stage 5 of the content, together with the layouts. Builds revision histories for the three revision states of the
// graph: past, current (the default revision) and latest. Each page is saved and then revised, so something is only in
// a past revision, and Past, Current and Latest on the Graph tab show different things. Landing pages are not
// moderated, so every save makes a new revision that is also the default revision. Venues are moderated
// (09-moderation), so a draft is latest only.
//
// - Replaced reference: a featured event (entity reference) replaced by another.
// - Replaced dynamic reference: related content and media (dynamic entity reference) replaced by others.
// - Removed paragraphs: an image paragraph removed, so the image is past only, through the paragraph.
// - Removed nested paragraphs: an accordion removed, so its cards, photos and the pages they link to are past only.
// - Replaced links: links (a link field) to another site and a page of the site, replaced by others.
// - Translations: the French links replaced, so the old French links are past, in French only.
// - Draft replaced by a draft: a published venue, then two drafts with other photos. The first draft's photo is past
//   only, the second's latest only.
// - External media in every state: a venue's tour video (remote video, oEmbed) replaced in a published revision, then
//   in a draft. "As it was" is past only, "as it is" current only, and "as it will be" latest only. Nothing else uses
//   the three videos, so the URL of each is in one revision state, for the reachability reports too. The venue's
//   website links change in each revision too: the hall's own site is in all three, the archive past only, the
//   tickets current and latest, and the extension latest only (Future in the Reachability Links report).
// - External media in two or more states: three venues, each keeping its tour video. Pilot ACE Hall is published twice
//   then drafted (past, current and latest), Colossus Hall published then drafted (current and latest), and
//   Manchester Baby Hall published twice (past and current), for the Reachability Media report.
//
// 12-revisions-one-language and 14-revisions-three-languages have the venue histories, which have past revisions too.

test('Replaced reference: Featured events', async ({ page }) => {
  const editor = new Editor(page);
  const title = 'Revisions: featured events';
  const nid = await editor.createNode('landing_page', 'Landing page', title, async () => {
    await editor.pick('Featured events (value 1)', 'Opening keynote');
  });
  await editor.editNode(nid, 'Landing page', title, async () => {
    await editor.repick('Featured events (value 1)', 'Compilers workshop');
    await editor.logMessage('Feature the workshop instead of the keynote.');
  });
});

test('Replaced dynamic reference: Related', async ({ page }) => {
  const editor = new Editor(page);
  const title = 'Revisions: related';
  const nid = await editor.createNode('landing_page', 'Landing page', title, async () => {
    await editor.pickTyped('Related', [{ type: 'Content', title: 'Ada Lovelace' }, { type: 'Media', title: 'hall' }]);
  });
  await editor.editNode(nid, 'Landing page', title, async () => {
    const widget = page.locator('.field--widget-dynamic-entity-reference-default');
    for (const [i, item] of [{ type: 'Content', title: 'Grace Hopper' }, { type: 'Media', title: 'garden' }].entries()) {
      const row = widget.locator('tbody > tr').nth(i);
      await row.getByRole('combobox', { name: /^Type/ }).selectOption({ label: item.type });
      await editor.repick('Label', item.title, row);
    }
    await editor.logMessage('Relate Grace Hopper and the garden instead.');
  });
});

test('Removed paragraphs: an image', async ({ page }) => {
  const editor = new Editor(page);
  const title = 'Revisions: removed image';
  const nid = await editor.createNode('landing_page', 'Landing page', title, async () => {
    const text = await editor.addParagraph('Sections', 'Text');
    await editor.richText('Text', 'The image below is removed in the next revision.', text);
    const image = await editor.addParagraph('Sections', 'Image');
    await editor.chooseMedia('Image', 'keynote.jpg', image);
  });
  await editor.editNode(nid, 'Landing page', title, async () => {
    await editor.removeParagraph('Sections', editor.paragraphs('Sections').last());
    await editor.logMessage('Remove the image.');
  });
});

test('Removed nested paragraphs: an accordion', async ({ page }) => {
  const editor = new Editor(page);
  const title = 'Revisions: removed accordion';
  const nid = await editor.createNode('landing_page', 'Landing page', title, async () => {
    const text = await editor.addParagraph('Sections', 'Text');
    await editor.richText('Text', 'The accordion below is removed in the next revision.', text);
    const accordion = await editor.addParagraph('Sections', 'Accordion');
    const item = editor.paragraphs('Items', accordion).first();
    await editor.type('Summary', 'Retired venues', item);
    const card = await editor.addParagraph('Details', 'Card', item);
    await editor.chooseMedia('Photo', 'garden.jpg', card);
    await editor.pick('Links to', 'Babbage Hall', card);
  });
  await editor.editNode(nid, 'Landing page', title, async () => {
    await editor.removeParagraph('Sections', editor.paragraphs('Sections').last());
    await editor.logMessage('Remove the accordion.');
  });
});

test('Replaced links, and the French translation', async ({ page, as }) => {
  const editor = new Editor(page);
  const title = 'Revisions: links';
  const nid = await editor.createNode('landing_page', 'Landing page', title, async () => {
    await editor.links('Useful links', [
      { url: 'https://www.bletchleypark.org.uk/', text: 'Bletchley Park' },
      { url: '/about', text: 'About' },
    ]);
  });
  await editor.editNode(nid, 'Landing page', title, async () => {
    await editor.links('Useful links', [
      { url: 'https://www.tnmoc.org/', text: 'The National Museum of Computing' },
      { url: '/getting-here', text: 'Getting here' },
    ]);
    await editor.logMessage('Replace the links.');
  });

  const translator = new Editor(await as('translator'));
  const french = 'Révisions : liens';
  await translator.translateNode(nid, 'French', french, async () => {
    await translator.links('Useful links', [{ url: 'https://www.museedesartsetmetiers.fr/', text: 'Musée des Arts et Métiers' }]);
  });
  await translator.editNode(nid, 'Landing page', french, async () => {
    await translator.links('Useful links', [{ url: 'https://www.cite-sciences.fr/', text: 'Cité des sciences' }]);
    await translator.logMessage('Remplacer le lien.');
  }, 'fr');
});

test('External media in every state: a tour video', async ({ page }) => {
  const editor = new Editor(page);
  const title = 'Elliott Brothers Hall';
  const site = { url: 'https://www.elliott-hall.example/', text: 'Elliott Brothers Hall' };
  const tickets = { url: 'https://tickets.example.org/elliott', text: 'Tickets' };
  const fields = (state: string, address: string, log: string, video: string, links: { url: string; text: string }[]) => async () => {
    await editor.type('Address', address);
    await editor.replaceMedia('Tour video', video);
    await editor.links('Website', links);
    await editor.moderate(state);
    await editor.logMessage(log);
  };
  const nid = await editor.createNode('venue', 'Venue', title, fields('Published', 'Borehamwood', 'Opened.', 'Elliott Hall tour, as it was', [site, { url: 'https://archive.example.org/elliott', text: 'History' }]));
  await editor.editNode(nid, 'Venue', title, fields('Published', 'Borehamwood', 'Refurbished: a new tour.', 'Elliott Hall tour, as it is', [site, tickets]));
  await editor.editNode(nid, 'Venue', title, fields('Draft', 'Borehamwood', 'A tour of the extension, not built yet.', 'Elliott Hall tour, as it will be', [site, tickets, { url: 'https://extension.example.org/elliott', text: 'The extension' }]));
});

test('External media in two or more states: tour videos kept', async ({ page }) => {
  const editor = new Editor(page);
  const venues = [
    { title: 'Pilot ACE Hall', video: 'Pilot ACE Hall tour', states: ['Published', 'Published', 'Draft'] },
    { title: 'Colossus Hall', video: 'Colossus Hall tour', states: ['Published', 'Draft'] },
    { title: 'Manchester Baby Hall', video: 'Manchester Baby Hall tour', states: ['Published', 'Published'] },
  ];
  for (const { title, video, states } of venues) {
    const [first, ...rest] = states;
    const nid = await editor.createNode('venue', 'Venue', title, async () => {
      await editor.type('Address', 'Revision 1');
      await editor.chooseMedia('Tour video', video);
      await editor.moderate(first);
      await editor.logMessage('Opened, with a tour.');
    });
    for (const [i, state] of rest.entries()) {
      await editor.editNode(nid, 'Venue', title, async () => {
        await editor.type('Address', `Revision ${i + 2}`);
        await editor.moderate(state);
        await editor.logMessage('The same tour.');
      });
    }
  }
});

test('Draft replaced by a draft', async ({ page }) => {
  const { create, revise } = history(page);
  const title = 'Harwell Dekatron Hall';
  const nid = await create(title, 'Published', '1 Dekatron Way, Harwell', 'Opened.', 'hall.jpg');
  await revise(nid, title, 'Draft', '2 Dekatron Way, Harwell', 'A first plan to move.', 'garden.jpg');
  await revise(nid, title, 'Draft', '3 Dekatron Way, Harwell', 'A second plan replaces the first.', 'keynote.jpg');
});
