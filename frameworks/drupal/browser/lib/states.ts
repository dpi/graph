import type { Editor } from './editor';

/** A revision state of the graph. */
export type RevisionState = 'past' | 'current' | 'future';

/**
 * One save of a history.
 *
 * The save has the moderation state that the editor selects. The save also has the revision state that the saved
 * revision is in once the whole history is saved. For example, a Published revision is past when a later save
 * publishes again.
 */
export type Save = { moderation: 'Draft' | 'Published' | 'Archived'; state: RevisionState; langcode?: 'en' | 'fr' | 'de' };

/**
 * A save as the steps of a history receive the save.
 *
 * `first` is true for the save that creates the content or the translation. `label` names the save by the number of
 * the save in the language and by the revision state, such as "r2-future". Things named after the label say which
 * state they are in.
 */
export type Step = Required<Save> & { first: boolean; label: string };

const save = (moderation: Save['moderation'], state: RevisionState, langcode?: Save['langcode']): Save => ({ moderation, state, langcode });

/**
 * The histories of moderated content in one language, by name.
 *
 * The Editorial workflow has Draft, Published and Archived (09-moderation, 09-workflow-states). Each history lists
 * the saves, and each save lists the revision state of the saved revision at the end of the history:
 *
 * - Content that was never published has no current revision. The newest revision is future.
 * - The revision that archives published content is past, and so is every earlier revision. Archived content has no
 *   current and no future revision.
 * - A draft saved after archiving is future. Publishing after archiving makes a current revision again.
 */
export const histories: Record<string, Save[]> = {
  'never published': [save('Draft', 'future')],
  'published once': [save('Published', 'current')],
  'published then revised': [save('Published', 'past'), save('Published', 'current')],
  'published with draft': [save('Published', 'current'), save('Draft', 'future')],
  'published, revised, with draft': [save('Published', 'past'), save('Published', 'current'), save('Draft', 'future')],
  'draft replaced by draft': [save('Draft', 'past'), save('Draft', 'future')],
  'archived': [save('Published', 'past'), save('Archived', 'past')],
  'archived then edited': [save('Published', 'past'), save('Archived', 'past'), save('Draft', 'future')],
  'archived then published again': [save('Published', 'past'), save('Archived', 'past'), save('Published', 'current')],
};

/**
 * The histories of moderated content in several languages, by name.
 *
 * Each translation has revision states of its own. A save in one language adds no revision state in the other
 * languages.
 */
export const translationHistories: Record<string, Save[]> = {
  'French never published': [save('Published', 'current', 'en'), save('Draft', 'future', 'fr')],
  'English never published, French published': [save('Draft', 'future', 'en'), save('Published', 'current', 'fr')],
  'French archived': [save('Published', 'current', 'en'), save('Published', 'past', 'fr'), save('Archived', 'past', 'fr')],
  'English archived, French published': [save('Published', 'past', 'en'), save('Published', 'current', 'fr'), save('Archived', 'past', 'en')],
  'draft in German only': [
    save('Published', 'current', 'en'),
    save('Published', 'current', 'fr'),
    save('Published', 'current', 'de'),
    save('Draft', 'future', 'de'),
  ],
  'French draft replaced by draft': [save('Published', 'current', 'en'), save('Draft', 'past', 'fr'), save('Draft', 'future', 'fr')],
};

/** The language names of the translations, as the Translate tab lists the languages. */
const LANGUAGES = { en: 'English', fr: 'French', de: 'German' };

/** Makes the part of a file name or URL path for a history name: "archived then edited" gives "archived-then-edited". */
export const slug = (name: string) => name.toLowerCase().replace(/[^a-z0-9]+/g, '-');

/**
 * Names the revision states of some saves, in the order past, current, future: "past-future".
 *
 * Something that every save of a history keeps is in these states. With a langcode, only the saves in that language
 * count.
 */
export const statesOf = (saves: Save[], langcode?: Save['langcode']) =>
  (['past', 'current', 'future'] as const)
    .filter((state) => saves.some((each) => each.state === state && (langcode === undefined || (each.langcode ?? 'en') === langcode)))
    .join('-');

/** Titles a translation of content, by langcode. The English title is the title as given. */
export const translatedTitle = (title: string, langcode: Save['langcode'] = 'en') =>
  langcode === 'en' ? title : `${title}, in ${LANGUAGES[langcode]}`;

/**
 * Saves moderated content once for each save of a history, and returns the node ID.
 *
 * The first save creates the content, in English. The first save in another language adds the translation, and each
 * later save edits the content in the language of the save. `fill` completes the form of each save. `before` runs
 * before the form of a save opens, for steps on other pages, such as uploading the media that the save selects.
 */
export const saveHistory = async (
  editor: Editor,
  type: { bundle: string; label: string },
  title: string,
  saves: Save[],
  fill: (step: Step) => Promise<void>,
  before: (step: Step) => Promise<void> = async () => {},
): Promise<number> => {
  let nid = 0;
  const count: Record<string, number> = {};
  for (const [i, { moderation, state, langcode = 'en' }] of saves.entries()) {
    count[langcode] = (count[langcode] ?? 0) + 1;
    const step: Step = { moderation, state, langcode, first: count[langcode] === 1, label: `r${count[langcode]}-${state}` };
    const fields = async () => {
      await fill(step);
      await editor.moderate(moderation);
      await editor.logMessage(`${step.label}: saved as ${moderation}, ${state} in the end.`);
    };
    await before(step);
    if (i === 0) nid = await editor.createNode(type.bundle, type.label, title, fields);
    else if (step.first) await editor.translateNode(nid, LANGUAGES[langcode], translatedTitle(title, langcode), fields);
    else await editor.editNode(nid, type.label, translatedTitle(title, langcode), fields, langcode === 'en' ? undefined : langcode);
  }
  return nid;
};
