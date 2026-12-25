import { test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 1 of the content: the media that everything else shows. Each upload is a separate test, so uploads run in
// parallel.
const media: [type: 'headshot' | 'image', file: string, alt: string][] = [
  ['headshot', 'ada.jpg', 'Ada Lovelace'],
  ['headshot', 'grace.jpg', 'Grace Hopper'],
  ['headshot', 'alan.jpg', 'Alan Turing'],
  ['image', 'hall.jpg', 'Babbage Hall'],
  ['image', 'garden.jpg', 'Garden terrace'],
  ['image', 'keynote.jpg', 'Keynote stage'],
];

for (const [type, file, alt] of media) {
  test(`Upload ${file} to the media library`, async ({ page }) => {
    await new Editor(page).uploadImage(type, file, alt);
  });
}

// Documents in the private file system: the venue floor plans (11-venues), and a speaker agreement that only a link in
// text leads to (13-links), by the /system/files URL.
const documents = ['hall-floor-plan.pdf', 'garden-room-floor-plan.pdf', 'speaker-agreement.pdf'];

for (const file of documents) {
  test(`Upload ${file} to the media library`, async ({ page }) => {
    await new Editor(page).uploadDocument(file);
  });
}

// Remote videos, each URL written as a person would share the URL, with sharing and time parameters. The graph has each
// video once, by the canonical URL, which the links to the videos in text (13-hotlinks) also lead to. The titles come
// from the graph_dev oEmbed fixtures (graph_dev/oembed/videos.json): Opening keynote recording, Grace Hopper on the
// nanosecond, Venue tour: Babbage Hall.
const videos = [
  'https://www.youtube.com/watch?v=GraphDemo01&t=42s',
  'https://youtu.be/GraphDemo02?si=Z3JhcGg',
  'https://player.vimeo.com/video/900000001?badge=0',
  // The tour videos of a venue, one in each revision state (14-revision-states): Elliott Hall tour, as it was, as it
  // is, and as it will be. Nothing else uses them.
  'https://www.youtube.com/watch?v=GraphTour01',
  'https://www.youtube.com/watch?v=GraphTour02',
  'https://vimeo.com/900000002',
  // The tour videos of three venues, each kept in two or three revision states (14-revision-states): Pilot ACE Hall
  // tour, Colossus Hall tour and Manchester Baby Hall tour.
  'https://www.youtube.com/watch?v=GraphTour03',
  'https://www.youtube.com/watch?v=GraphTour04',
  'https://www.youtube.com/watch?v=GraphTour05',
];

for (const url of videos) {
  test(`Add the remote video ${url}`, async ({ page }) => {
    await new Editor(page).addRemoteVideo(url);
  });
}

// An inline frame (Media Inline Frame module): a page of another site, shown in a frame. A venue shows the seating plan
// (11-venues). The graph has the page as a link of the media item.
test('Add the inline frame Babbage Hall seating plan', async ({ page }) => {
  await new Editor(page).addInlineFrame('Babbage Hall seating plan', 'https://plans.example.org/babbage-hall/seating');
});
