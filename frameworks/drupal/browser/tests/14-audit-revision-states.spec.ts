import { test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 5 of the content, beside the revision states of the graph. Builds one sample for each File audit report that
// counts references by revision state (the Revisions setting of the File audit, current and future by default). Each
// sample is a venue with three revisions: published, published again, then a draft. Venues are moderated
// (09-moderation), so the first revision is past, the second is current, and the draft is future. Each revision
// references something else, named after the state, so each thing is referenced in one state only.
//
// What to look at on the built site, with the default setting. Checking Past, or unchecking Future, in the File audit
// settings swaps the past and the future sample of each report.
//
// - Stale usage: the signage of the first revision (signage-past.jpg) is listed, because Drupal keeps the usage of an
//   older revision. The signage of the draft (signage-future.jpg) is not listed. Files outside media lists all three
//   files, and only the current and future files have the venue in Used by.
// - Unused media: the photo of the first revision (audit-photo-past) is listed. The photo of the draft
//   (audit-photo-future) is not listed.
// - Missing media: each photo was deleted after the venue was saved. The reference of the first revision
//   (audit-withdrawn-past) is not listed. The references of the current revision and of the draft are listed.
// - Broken file links: the directions of each revision link to a file that is not on disk. The link of the first revision
//   (map-past.pdf) is not listed. The links of the current revision and of the draft are listed.
// - Files outside media: the image of a media item (audit-replaced) was replaced, so the first image
//   (audit-replaced.jpg) is in a past revision of the media item only, and is listed. Stale usage lists the file too.
//
// Each media item is a fixture uploaded under a name of its own, so no other spec, which finds media by the fixture's
// name, finds one of these. RevisionStatesTest (the auditfiles module's Kernel tests) makes the same samples and
// checks what each report lists.

/** The revisions of each sample: the moderation state, and the name of the revision state. */
const revisions = [
  { moderation: 'Published', state: 'past' },
  { moderation: 'Published', state: 'current' },
  { moderation: 'Draft', state: 'future' },
];

/** Saves a venue once for each revision. `fill` changes what the revision references, by the name of the state. */
const history = async (editor: Editor, title: string, fill: (state: string, first: boolean) => Promise<void>) => {
  let nid = 0;
  for (const [i, { moderation, state }] of revisions.entries()) {
    const fields = async () => {
      await editor.type('Address', `${title}, ${state}`);
      await fill(state, i === 0);
      await editor.moderate(moderation);
      await editor.logMessage(`The ${state} revision.`);
    };
    if (i === 0) nid = await editor.createNode('venue', 'Venue', title, fields);
    else await editor.editNode(nid, 'Venue', title, fields);
  }
};

test('Stale usage: a file in an image field, in one state each', async ({ page }) => {
  const editor = new Editor(page);
  await history(editor, 'File audit: signage', async (state, first) => {
    const upload = first ? editor.uploadToField.bind(editor) : editor.replaceUpload.bind(editor);
    await upload('Signage', 'hall.jpg', `The signage, ${state}`, `signage-${state}.jpg`);
  });
});

test('Unused media: a photo, in one state each', async ({ page }) => {
  const editor = new Editor(page);
  for (const { state } of revisions) {
    await editor.uploadImage('image', 'garden.jpg', `A photo, ${state}`, `audit-photo-${state}.jpg`);
  }
  await history(editor, 'File audit: photos', async (state, first) => {
    if (first) await editor.chooseMedia('Photos', `audit-photo-${state}.jpg`);
    else await editor.replaceMedia('Photos', `audit-photo-${state}.jpg`);
  });
});

test('Missing media: a deleted photo, in one state each', async ({ page }) => {
  const editor = new Editor(page);
  for (const { state } of revisions) {
    await editor.uploadImage('image', 'keynote.jpg', `A withdrawn photo, ${state}`, `audit-withdrawn-${state}.jpg`);
  }
  await history(editor, 'File audit: withdrawn photos', async (state, first) => {
    if (first) await editor.chooseMedia('Photos', `audit-withdrawn-${state}.jpg`);
    else await editor.replaceMedia('Photos', `audit-withdrawn-${state}.jpg`);
  });
  // Each revision still references its photo, which the graph keeps as a broken reference (the missing-entities
  // feature).
  for (const { state } of revisions) {
    await editor.deleteMedia(`audit-withdrawn-${state}`);
  }
});

test('Broken file links: a link to a file that is not there, in one state each', async ({ page }) => {
  const editor = new Editor(page);
  await history(editor, 'File audit: maps', async (state, first) => {
    if (!first) await editor.clearRichText('Directions');
    await editor.richText('Directions', [`How to get here, ${state}.`, { link: `/sites/default/files/2026-02/map-${state}.pdf`, text: `The map, ${state}` }]);
  });
});

test('Files outside media: the image of a media item replaced', async ({ page }) => {
  const editor = new Editor(page);
  await editor.uploadImage('image', 'alan.jpg', 'The first image', 'audit-replaced.jpg');
  await editor.replaceMediaImage('audit-replaced', 'grace.jpg', 'The image that replaced the first', 'audit-replacement.jpg');
  // A venue shows the media item, so the media item is not unused.
  await editor.createNode('venue', 'Venue', 'File audit: replaced image', async () => {
    await editor.type('Address', 'File audit: replaced image');
    await editor.chooseMedia('Photos', 'audit-replaced.jpg');
    await editor.moderate('Published');
  });
});
