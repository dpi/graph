import { test } from '../lib/test';
import { Editor } from '../lib/editor';
import { histories, saveHistory, slug, statesOf } from '../lib/states';

// Stage 6 of the content, beside the menus and the translations. Builds one venue for each history of moderated
// content, so the Graph tab, the Reachability reports and the File audit reports have content in each revision state
// and in each combination of states. Venues are moderated, and the Editorial workflow has Draft, Published and
// Archived (09-moderation, 09-workflow-states).
//
// Each venue is titled "State: " and the name of the history (lib/states.ts):
//
// - never published: one Draft. The revision is future, and the venue has no current revision.
// - published once: one Published revision, which is current.
// - published then revised: past, then current.
// - published with draft: current, then future.
// - published, revised, with draft: past, current, then future.
// - draft replaced by draft: two Drafts, never published. The first is past and the second is future.
// - archived: Published, then Archived. Both revisions are past, and the venue has no current or future revision.
// - archived then edited: Published and Archived are past. The Draft saved afterwards is future.
// - archived then published again: Published and Archived are past. The last Published revision is current.
//
// Each save is labelled by number and by the revision state of the save, such as "r2-future". Each save replaces the
// things below by things named after the label, so each thing is in the one state that the name says. The things
// named "kept" stay in every save, so they are in every state of the history, such as "kept-past-future".
//
// - Website (link field): https://states.example.org/<history>/<label>, and the kept link.
// - Directions (rich text): a link to another site (https://guides.example.net/<history>/<label>), a link to a page
//   of this site (About for past, Getting here for current, the Directions redirect for future), and links to files
//   that are not on disk (/sites/default/files/states/<history>-<label>.pdf and the kept file), for the Broken file
//   links report.
// - Signage (image field): the file state-<history>-<label>.jpg, for the Stale usage and Files outside media reports.
// - Photos (media reference): the image media item state-photo-<history>-<label>, for the Unused media report.
// - Tour video (remote video): the video "State tour: <history>" is kept, for the Reachability Media report.
//
// 15-states-references has the states of the things that content references, and 15-states-translations has the
// states of translations.

/** The tour video of each history. The titles come from the graph_dev oEmbed fixtures: "State tour: <history>". */
const videos: Record<string, string> = {
  'never published': 'https://www.youtube.com/watch?v=GraphStat01',
  'published once': 'https://www.youtube.com/watch?v=GraphStat02',
  'published then revised': 'https://www.youtube.com/watch?v=GraphStat03',
  'published with draft': 'https://www.youtube.com/watch?v=GraphStat04',
  'published, revised, with draft': 'https://www.youtube.com/watch?v=GraphStat05',
  'draft replaced by draft': 'https://vimeo.com/900000011',
  'archived': 'https://vimeo.com/900000012',
  'archived then edited': 'https://vimeo.com/900000013',
  'archived then published again': 'https://vimeo.com/900000014',
};

/** The page of this site that the directions link to in each revision state (13-links). */
const pages = {
  past: { link: '/about', text: 'About the conference' },
  current: { link: '/getting-here', text: 'Getting here' },
  future: { link: '/directions', text: 'Directions' },
};

for (const [name, saves] of Object.entries(histories)) {
  test(`State: ${name}`, async ({ page }) => {
    const editor = new Editor(page);
    const title = `State: ${name}`;
    const id = slug(name);
    const kept = statesOf(saves);
    await editor.addRemoteVideo(videos[name]);

    await saveHistory(editor, { bundle: 'venue', label: 'Venue' }, title, saves, async ({ first, label, state }) => {
      await editor.type('Address', `${title}, ${label}`);
      // The signage is uploaded before the media library opens. After the media library closes, the form ignores a
      // file given to the upload field.
      if (first) {
        await editor.uploadToField('Signage', 'hall.jpg', `Signage, ${label}`, `state-${id}-${label}.jpg`);
        await editor.chooseMedia('Tour video', `State tour: ${name}`);
        await editor.chooseMedia('Photos', `state-photo-${id}-${label}.jpg`);
      } else {
        await editor.replaceUpload('Signage', 'hall.jpg', `Signage, ${label}`, `state-${id}-${label}.jpg`);
        await editor.replaceMedia('Photos', `state-photo-${id}-${label}.jpg`);
        await editor.clearRichText('Directions');
      }
      await editor.links('Website', [
        { url: `https://states.example.org/${id}/kept-${kept}`, text: `Kept, ${kept}` },
        { url: `https://states.example.org/${id}/${label}`, text: `Website, ${label}` },
      ]);
      await editor.richText('Directions', [
        `${title}, ${label}.`,
        { link: `https://guides.example.net/${id}/${label}`, text: `A guide, ${label}` },
        { link: pages[state].link, text: pages[state].text },
        { link: `/sites/default/files/states/${id}-${label}.pdf`, text: `A map, ${label}` },
        { link: `/sites/default/files/states/${id}-kept-${kept}.pdf`, text: `A map, kept, ${kept}` },
      ]);
    }, async ({ label }) => {
      // The photo of each save is uploaded before the form of the save opens.
      await editor.uploadImage('image', 'garden.jpg', `A photo, ${label}`, `state-photo-${id}-${label}.jpg`);
    });
  });
}
