import { test } from '../lib/test';
import { Editor } from '../lib/editor';
import { saveHistory, slug, statesOf, translatedTitle, translationHistories } from '../lib/states';

// Stage 6 of the content, beside the menus and the translations. Builds venues whose translations are in different
// revision states, because each translation has a published flag and revision states of its own. 15-states-hosts has
// the same histories in one language.
//
// Each venue is titled "State: " and the name of the history (lib/states.ts). A translation is titled after the
// venue and the language, such as "State: French archived, in French".
//
// - French never published: English is published (current). French was saved as a Draft only (future).
// - English never published, French published: English is a Draft (future). French is published (current).
// - French archived: English is published (current). French was published, then archived (past).
// - English archived, French published: English was archived (past). French is published (current).
// - draft in German only: English, French and German are published (current). Only German has a draft (future).
// - French draft replaced by draft: English is published (current). French has two Drafts and was never published,
//   so the first Draft is past and the second is future.
//
// Each save writes the directions in the language of the save. The directions link to another site
// (https://states.example.org/<history>/<langcode>-<label>), to a page of this site, and to a file that is not on
// disk (/sites/default/files/states/<history>-<langcode>-<label>.pdf). So each link is in one state, in one language.
// The website link of the venue is the same in every language. The link is in every state of the English and of the
// translations together.

/** The page of this site that the directions link to in each revision state (13-links). */
const pages = {
  past: { link: '/about', text: 'About the conference' },
  current: { link: '/getting-here', text: 'Getting here' },
  future: { link: '/directions', text: 'Directions' },
};

for (const [name, saves] of Object.entries(translationHistories)) {
  test(`State: ${name}`, async ({ page }) => {
    const editor = new Editor(page);
    const title = `State: ${name}`;
    const id = slug(name);
    let created = false;
    await saveHistory(editor, { bundle: 'venue', label: 'Venue' }, title, saves, async ({ langcode, label, state }) => {
      const tag = `${langcode}-${label}`;
      await editor.type('Address', `${translatedTitle(title, langcode)}, ${label}`);
      // The form of a translation hides the fields that every language shares, such as Website.
      if (!created) {
        await editor.links('Website', [{ url: `https://states.example.org/${id}/shared-${statesOf(saves)}`, text: 'Website, shared' }]);
        created = true;
      } else {
        // A new translation starts with the directions of the English.
        await editor.clearRichText('Directions');
      }
      await editor.richText('Directions', [
        `${translatedTitle(title, langcode)}, ${label}.`,
        { link: `https://states.example.org/${id}/${tag}`, text: `A guide, ${tag}` },
        { link: pages[state].link, text: pages[state].text },
        { link: `/sites/default/files/states/${id}-${tag}.pdf`, text: `A map, ${tag}` },
      ]);
    });
  });
}
