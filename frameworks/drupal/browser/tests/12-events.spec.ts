import { test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 3 of the content, beside the revisions in one language: events, which reference the venues and people of stage
// 2, and the tracks and topics of stage 1.

test('Create the event Opening keynote', async ({ page }) => {
  const editor = new Editor(page);
  await editor.createNode('event', 'Event', 'Opening keynote', async () => {
    await editor.dateTime('Date', '2026-11-03', '09:30:00');
    await editor.pick('Venue', 'Babbage Hall');
    await editor.pickMany('Speakers', ['Ada Lovelace', 'Grace Hopper']);
    await editor.pick('Track', 'Keynotes');
    await editor.pickMany('Topics', ['History of computing', 'Mathematics']);
    // Recordings in a video embed field. The first video is also a remote video media item (10-media), written another
    // way, so the graph has one node of the video, with the event and the media item as origins.
    await editor.videos('Recordings', ['https://youtu.be/GraphDemo01', 'https://vimeo.com/900000010']);
    // The trailer in a YouTube field. The video is also a remote video media item (10-media), written another way, so
    // the graph has one node of the video.
    await editor.type('Trailer', 'https://youtu.be/GraphDemo02');
    const intro = await editor.addParagraph('Body', 'Text');
    await editor.richText('Text', 'Welcome to the conference.\nWe open with two pioneers of computing.', intro);
    const image = await editor.addParagraph('Body', 'Image');
    await editor.chooseMedia('Image', 'keynote.jpg', image);
    await editor.type('Caption', 'The keynote stage in Babbage Hall', image);
    const quote = await editor.addParagraph('Body', 'Quote');
    await editor.type('Quote', 'The Analytical Engine weaves algebraic patterns just as the Jacquard loom weaves flowers and leaves.', quote);
    await editor.type('Attribution', 'Ada Lovelace', quote);
  });
});

test('Create the event Compilers workshop', async ({ page }) => {
  const editor = new Editor(page);
  await editor.createNode('event', 'Event', 'Compilers workshop', async () => {
    await editor.dateTime('Date', '2026-11-03', '14:00:00');
    await editor.pick('Venue', 'The Garden Room');
    await editor.pickMany('Speakers', ['Grace Hopper']);
    await editor.pick('Track', 'Hands-on');
    await editor.pickMany('Topics', ['Compilers', 'Programming languages']);
    await editor.videos('Recordings', ['https://www.youtube.com/watch?v=GraphVideo1&t=90s']);
    await editor.type('Trailer', 'https://www.youtube.com/watch?v=GraphTrail1');
    const text = await editor.addParagraph('Body', 'Text');
    await editor.richText('Text', 'Write a tiny compiler in an afternoon.', text);
  });
});

test('Create the event Machines that think', async ({ page }) => {
  const editor = new Editor(page);
  await editor.createNode('event', 'Event', 'Machines that think', async () => {
    await editor.dateTime('Date', '2026-11-04', '10:00:00');
    await editor.pick('Venue', 'Babbage Hall');
    await editor.pickMany('Speakers', ['Alan Turing', 'Ada Lovelace']);
    await editor.pick('Track', 'Panels');
    await editor.pickMany('Topics', ['Artificial intelligence']);
    const quote = await editor.addParagraph('Body', 'Quote');
    await editor.type('Quote', 'We can only see a short distance ahead, but we can see plenty there that needs to be done.', quote);
    await editor.type('Attribution', 'Alan Turing', quote);
  });
});
