import { test } from '../lib/test';
import { history } from '../lib/revisions';

// Stage 3 of the content, beside the events: venues with revision histories in English only. The venues need only the
// media, and use the workers that the three events leave idle. Each history is a separate test, so histories run in
// parallel. 14-revisions-three-languages has the same histories in three languages.
//
// - Forward revision: Published revisions, then a Draft. The last Published revision is current. The Draft is
//   future. The earlier revisions are past.
// - No published default: only Drafts. The venue was never published, so the newest Draft is future and the venue
//   has no current revision. The earlier Drafts are past.
// - Published default: Drafts, then Published revisions. The newest revision is current. The earlier revisions are
//   past.
//
// The editor creates each venue and the reviewer revises the venue, so each venue has a creator, a last modifier and
// revisers. The last modifier of a forward revision shows in preview only.

test('Forward revision, one language', async ({ page, as }) => {
  const { create, revise, expectAddress } = history(page);
  const reviewer = history(await as('reviewer'));
  const title = 'Jacquard Loom Room';
  const nid = await create(title, 'Published', '1 Loom Row, Lyon', 'Opened.', 'hall.jpg');
  await reviewer.revise(nid, title, 'Published', '2 Loom Row, Lyon', 'Moved next door.', 'garden.jpg');
  await reviewer.revise(nid, title, 'Published', '3 Loom Row, Lyon', 'Moved again.');
  // A draft by the editor: the reviewer is the last modifier of the live venue, the editor in preview.
  await revise(nid, title, 'Draft', '4 Loom Row, Lyon', 'Next move, not announced yet.', 'keynote.jpg');
  await expectAddress(nid, '3 Loom Row, Lyon', '4 Loom Row, Lyon');
});

test('No published default, one language', async ({ page, as }) => {
  const { create, revise, expectAddress } = history(page);
  const reviewer = history(await as('reviewer'));
  const title = 'Difference Engine Shed';
  const nid = await create(title, 'Draft', 'Plot A, Marylebone', 'First plans.', 'hall.jpg');
  await reviewer.revise(nid, title, 'Draft', 'Plot B, Marylebone', 'Second plans.', 'garden.jpg');
  await revise(nid, title, 'Draft', 'Plot C, Marylebone', 'Third plans.', 'keynote.jpg');
  await expectAddress(nid, 'Plot C, Marylebone');
});

test('Published default, one language', async ({ page, as }) => {
  const { create, revise, expectAddress } = history(page);
  const reviewer = history(await as('reviewer'));
  const title = 'Colossus Gallery';
  const nid = await create(title, 'Draft', 'Block F, Dollis Hill', 'First plans.', 'hall.jpg');
  await revise(nid, title, 'Draft', 'Block H, Dollis Hill', 'Second plans.', 'garden.jpg');
  await reviewer.revise(nid, title, 'Published', 'Block H, Dollis Hill', 'Opened.', 'keynote.jpg');
  await reviewer.revise(nid, title, 'Published', 'Block H, Bletchley Park', 'Moved.');
  await expectAddress(nid, 'Block H, Bletchley Park');
});
