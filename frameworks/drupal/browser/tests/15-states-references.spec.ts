import { test } from '../lib/test';
import { Editor } from '../lib/editor';
import { histories, saveHistory, slug, statesOf } from '../lib/states';

// Stage 6 of the content, beside the menus and the translations. 15-states-hosts varies the state of the content. This
// spec varies the state of the things that content references, and what holds the reference. Image and Remote video
// media are moderated (09-workflow-states), so a media item has revision states of its own, apart from the content
// that uses the media item.
//
// The state of a media item that published content references:
//
// - "State: published, archived photo": the photo state-photo-archived was archived afterwards, so the photo and its
//   file are past.
// - "State: published, never-published photo": a landing page relates the photo never-published-photo, which was
//   saved as a Draft only. The media library lists published media only, so the Related field holds the reference.
// - "State: published, photo with draft": the photo state-photo-drafted has a draft with another image. The file
//   state-photo-drafted.jpg is current, and state-photo-drafted-future.jpg is future.
// - "State: published, replaced photo": the image of state-photo-replaced was replaced in a published revision. The
//   file state-photo-replaced.jpg is past, and state-photo-replaced-current.jpg is current.
// - "State: published, archived video" and "State: published, video with draft": the same for remote videos. The
//   draft of the video has another URL, which is future.
// - "Videos that nothing uses": a never-published video (future), an archived video (past), and a video whose URL was
//   replaced in a published revision (the first URL is past).
//
// A file and a photo that hosts in two states share:
//
// - "State: shared file, archived host" and "State: shared file, never-published host" share the photo
//   state-shared-past-future, and link to its file in the directions. The photo and the file are past and future.
// - "State: shared file, never-published host" and "State: shared file, published host" share the photo
//   state-shared-current-future in the same way. The photo and the file are current and future.
//
// What holds the reference:
//
// - "State: embeds in text": a venue published, published again, then drafted. The directions of each revision embed
//   another photo (state-embed-<label>) and another person, and the draft also embeds a remote video.
// - "State: event, <history>": events with paragraphs. Each revision has a Text paragraph with a link named after the
//   state. A draft removes the Image paragraph and adds a Quote paragraph.
// - "State: never-published layout" and "State: unpublished layout": layout pages, which are not moderated. The first
//   was never published, so the inline blocks are future. The second was unpublished after publishing, so the
//   inline blocks are past.
// - "State: kept signage, <history>": the file of an image field kept in every revision, so the file is in two or
//   three states.
// - "State: withdrawn photo, <history>": a venue whose photo was deleted afterwards, for the Missing media report.

const venue = { bundle: 'venue', label: 'Venue' };

/** Creates a published venue that shows media in a media field, by the name of the media item. */
const publishedVenue = (editor: Editor, title: string, field: string, media: string) =>
  saveHistory(editor, venue, title, histories['published once'], async () => {
    await editor.type('Address', title);
    await editor.chooseMedia(field, media);
  });

test('State: published, archived photo', async ({ page }) => {
  const editor = new Editor(page);
  await editor.uploadImage('image', 'garden.jpg', 'A photo that was archived', 'state-photo-archived.jpg');
  await publishedVenue(editor, 'State: published, archived photo', 'Photos', 'state-photo-archived.jpg');
  await editor.moderateMedia('state-photo-archived', 'Archived');
});

test('State: published, never-published photo', async ({ page }) => {
  const editor = new Editor(page);
  await editor.uploadImage('image', 'keynote.jpg', 'A photo that was never published', 'never-published-photo.jpg', 'Draft');
  await editor.createNode('landing_page', 'Landing page', 'State: published, never-published photo', async () => {
    await editor.pickTyped('Related', [{ type: 'Media', title: 'never-published-photo' }]);
  });
});

test('State: published, photo with draft', async ({ page }) => {
  const editor = new Editor(page);
  await editor.uploadImage('image', 'hall.jpg', 'A photo, as published', 'state-photo-drafted.jpg');
  await publishedVenue(editor, 'State: published, photo with draft', 'Photos', 'state-photo-drafted.jpg');
  await editor.replaceMediaImage('state-photo-drafted', 'garden.jpg', 'A photo, as drafted', 'state-photo-drafted-future.jpg', 'Draft');
});

test('State: published, replaced photo', async ({ page }) => {
  const editor = new Editor(page);
  await editor.uploadImage('image', 'hall.jpg', 'A photo, as it was', 'state-photo-replaced.jpg');
  await publishedVenue(editor, 'State: published, replaced photo', 'Photos', 'state-photo-replaced.jpg');
  await editor.replaceMediaImage('state-photo-replaced', 'keynote.jpg', 'A photo, as it is', 'state-photo-replaced-current.jpg', 'Published');
});

// The titles of the videos come from the graph_dev oEmbed fixtures.
test('State: published, archived video', async ({ page }) => {
  const editor = new Editor(page);
  await editor.addRemoteVideo('https://www.youtube.com/watch?v=GraphStat10');
  await publishedVenue(editor, 'State: published, archived video', 'Tour video', 'State video: archived');
  await editor.moderateMedia('State video: archived', 'Archived');
});

test('State: published, video with draft', async ({ page }) => {
  const editor = new Editor(page);
  await editor.addRemoteVideo('https://www.youtube.com/watch?v=GraphStat11');
  await publishedVenue(editor, 'State: published, video with draft', 'Tour video', 'State video: with draft');
  await editor.replaceRemoteVideo('State video: with draft', 'https://www.youtube.com/watch?v=GraphStat12', 'Draft');
});

test('Videos that nothing uses: never published, archived, moved', async ({ page }) => {
  const editor = new Editor(page);
  await editor.addRemoteVideo('https://www.youtube.com/watch?v=GraphStat13', 'Draft');
  await editor.addRemoteVideo('https://vimeo.com/900000021');
  await editor.moderateMedia('State video: archived, unused', 'Archived');
  await editor.addRemoteVideo('https://vimeo.com/900000022');
  await editor.replaceRemoteVideo('State video: moved', 'https://vimeo.com/900000023', 'Published');
});

test('State: shared file, hosts in two states', async ({ page }) => {
  const editor = new Editor(page);
  const shared = ['state-shared-past-future', 'state-shared-current-future'];
  await editor.uploadImage('image', 'alan.jpg', 'A photo of an archived and a never-published venue', `${shared[0]}.jpg`);
  await editor.uploadImage('image', 'grace.jpg', 'A photo of a published and a never-published venue', `${shared[1]}.jpg`);
  const file = [await editor.mediaFileUrl(shared[0]), await editor.mediaFileUrl(shared[1])];

  /** Shows the photos in Photos, and links to the file of each photo in the directions. The first file is also hotlinked. */
  const share = (title: string, photos: number[]) => async ({ first }: { first: boolean }) => {
    if (!first) return;
    await editor.type('Address', title);
    for (const i of photos) await editor.chooseMedia('Photos', `${shared[i]}.jpg`);
    await editor.richText('Directions', [
      `${title}.`,
      ...photos.map((i) => ({ link: file[i], text: `A file, ${shared[i]}` })),
      { image: file[photos[0]], alt: `An image, ${shared[photos[0]]}` },
    ]);
  };
  const hosts: [title: string, history: string, photos: number[]][] = [
    ['State: shared file, archived host', 'archived', [0]],
    ['State: shared file, never-published host', 'never published', [0, 1]],
    ['State: shared file, published host', 'published once', [1]],
  ];
  for (const [title, history, photos] of hosts) {
    await saveHistory(editor, venue, title, histories[history], share(title, photos));
  }
});

test('State: embeds in text', async ({ page }) => {
  const editor = new Editor(page);
  const title = 'State: embeds in text';
  const people = { past: 'Ada Lovelace', current: 'Grace Hopper', future: 'Alan Turing' };
  await editor.addRemoteVideo('https://www.youtube.com/watch?v=GraphStat17');
  await saveHistory(editor, venue, title, histories['published, revised, with draft'], async ({ first, label, state }) => {
    await editor.type('Address', `${title}, ${label}`);
    if (!first) await editor.clearRichText('Directions');
    await editor.richText('Directions', [
      `${title}, ${label}.`,
      { media: `state-embed-${label}`, type: 'Image' },
      { content: people[state] },
      ...(state === 'future' ? [{ media: 'State video: embedded in a draft', type: 'Remote video' }] : []),
    ]);
  }, async ({ label }) => {
    await editor.uploadImage('image', 'keynote.jpg', `An embedded photo, ${label}`, `state-embed-${label}.jpg`);
  });
});

for (const name of ['never published', 'published with draft', 'archived', 'archived then edited']) {
  test(`State: event, ${name}`, async ({ page }) => {
    const editor = new Editor(page);
    const title = `State: event, ${name}`;
    const id = `event-${slug(name)}`;
    const notes = async (label: string) => {
      const text = await editor.addParagraph('Body', 'Text');
      await editor.richText('Text', [
        `${title}, ${label}.`,
        { link: `https://states.example.org/${id}/${label}`, text: `Programme notes, ${label}` },
      ], text);
    };
    await editor.uploadImage('image', 'keynote.jpg', `A photo of an event, ${name}`, `state-${id}.jpg`);
    await saveHistory(editor, { bundle: 'event', label: 'Event' }, title, histories[name], async ({ first, label, moderation }) => {
      if (first) {
        await editor.dateTime('Date', '2026-11-05', '11:00:00');
        await editor.pick('Venue', 'Babbage Hall');
        await notes(label);
        const image = await editor.addParagraph('Body', 'Image');
        await editor.chooseMedia('Image', `state-${id}.jpg`, image);
        await editor.type('Caption', `A photo, ${label}`, image);
      } else if (moderation === 'Draft') {
        // The draft removes the Image paragraph, which stays in the earlier revisions.
        await editor.removeParagraph('Body', editor.paragraphs('Body').last());
        const quote = await editor.addParagraph('Body', 'Quote');
        await editor.type('Quote', `A quote that only a draft has, ${label}.`, quote);
        await notes(label);
      }
    });
  });
}

// Layout pages are not moderated. A layout page has the Published checkbox instead of a moderation state.
for (const [title, unpublish] of [['State: never-published layout', false], ['State: unpublished layout', true]] as const) {
  test(title, async ({ page }) => {
    const editor = new Editor(page);
    const id = slug(title.replace('State: ', ''));
    await editor.uploadImage('image', 'garden.jpg', `A photo of a layout, ${id}`, `state-${id}.jpg`);
    const nid = await editor.createNode('layout_page', 'Layout page', title, () => editor.published(unpublish));
    await editor.openLayout(nid);
    await editor.addSection('Two column', 'State');
    await editor.addInlineBlock('State', 'First', 'Text', 'Notes', (form) =>
      editor.richText('Body', [`${title}.`, { link: `https://states.example.org/${id}/block`, text: 'A link in an inline block' }], form));
    await editor.addInlineBlock('State', 'Second', 'Media', 'A photo', (form) =>
      editor.chooseMedia('Media', `state-${id}.jpg`, form));
    await editor.saveLayout();
    if (unpublish) {
      await editor.editNode(nid, 'Layout page', title, async () => {
        await editor.published(false);
        await editor.logMessage('Unpublished.');
      });
    }
  });
}

for (const name of ['published with draft', 'draft replaced by draft', 'published, revised, with draft']) {
  test(`State: kept signage, ${name}`, async ({ page }) => {
    const editor = new Editor(page);
    const title = `State: kept signage, ${name}`;
    const kept = statesOf(histories[name]);
    await saveHistory(editor, venue, title, histories[name], async ({ first, label }) => {
      await editor.type('Address', `${title}, ${label}`);
      if (first) await editor.uploadToField('Signage', 'hall.jpg', `Signage, kept, ${kept}`, `state-kept-${kept}.jpg`);
    });
  });
}

for (const name of ['never published', 'published once', 'archived']) {
  test(`State: withdrawn photo, ${name}`, async ({ page }) => {
    const editor = new Editor(page);
    const title = `State: withdrawn photo, ${name}`;
    const photo = `state-withdrawn-${statesOf(histories[name])}`;
    await editor.uploadImage('image', 'grace.jpg', `A withdrawn photo, ${name}`, `${photo}.jpg`);
    await saveHistory(editor, venue, title, histories[name], async ({ first, label }) => {
      await editor.type('Address', `${title}, ${label}`);
      if (first) await editor.chooseMedia('Photos', `${photo}.jpg`);
    });
    // Each revision still references the photo, which the graph keeps as a broken reference.
    await editor.deleteMedia(photo);
  });
}
