import { expect, type Page } from '@playwright/test';
import { Editor } from './editor';

/**
 * Gets the steps of a venue revision history on one page.
 *
 * Used by 12-revisions-one-language and 14-revisions-three-languages. Venues are moderated (09-moderation), so every
 * save is a new revision, in Draft or Published. English saves also swap the photo, so revisions reference different
 * media. Photos are shared by every language, and the form of a moderated translation hides shared fields, so
 * translations keep the shared fields.
 */
export const history = (page: Page) => {
  const editor = new Editor(page);

  /** Fills the fields that a save changes: the address, the photo, the moderation state and the log message. */
  const fields = (state: string, address: string, log: string, photo?: string) => async () => {
    await editor.type('Address', address);
    if (photo) await editor.replaceMedia('Photos', photo);
    await editor.moderate(state);
    await editor.logMessage(log);
  };
  const create = (title: string, state: string, address: string, log: string, photo: string) =>
    editor.createNode('venue', 'Venue', title, fields(state, address, log, photo));
  const translate = (nid: number, language: string, title: string, state: string, address: string, log: string) =>
    editor.translateNode(nid, language, title, fields(state, address, log));
  const revise = (nid: number, title: string, state: string, address: string, log: string, photo?: string) =>
    editor.editNode(nid, 'Venue', title, fields(state, address, log, photo));
  const reviseTranslation = (nid: number, langcode: string, title: string, state: string, address: string, log: string) =>
    editor.editNode(nid, 'Venue', title, fields(state, address, log), langcode);

  /**
   * Asserts the venue page shows the address of the default revision in a language.
   *
   * When there is a forward revision, also asserts the "Latest version" page shows the latest address.
   */
  const expectAddress = async (nid: number, current: string, latest?: string, langcode?: string) => {
    const prefix = langcode ? `/${langcode}` : '';
    await page.goto(`${prefix}/node/${nid}`);
    await expect(page.getByText(current, { exact: true })).toBeVisible();
    if (latest) {
      await page.goto(`${prefix}/node/${nid}/latest`);
      await expect(page.getByText(latest, { exact: true })).toBeVisible();
    }
  };

  return { create, translate, revise, reviseTranslation, expectAddress };
};
