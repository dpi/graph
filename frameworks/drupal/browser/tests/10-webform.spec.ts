import { expect, test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 1 of the content, beside the media: the webform page needs only the landing page type and the Text
// paragraphs. The Contact webform of Webform is a config entity, and Entity Embed still embeds the webform by uuid.
test('Embed a webform in rich text', async ({ page }) => {
  const editor = new Editor(page);

  await editor.createNode('landing_page', 'Landing page', 'Get in touch', async () => {
    const contact = await editor.addParagraph('Sections', 'Text');
    await editor.richText('Text', [
      'Questions about the programme? Write to us.',
      { webform: 'Contact' },
    ], contact);
  });

  // The Display embedded entities filter renders every embed, so no <drupal-entity> is left. The Rendered entity
  // display shows the webform form.
  await expect(page.locator('drupal-entity')).toHaveCount(0);
  const embed = page.locator('.embedded-entity[data-embed-button="embed_webform"][data-entity-type="webform"]');
  await expect(embed).toHaveCount(1);
  for (const label of ['Your Name', 'Your Email', 'Subject', 'Message']) {
    await expect(embed.getByRole('textbox', { name: label })).toBeVisible();
  }
  await expect(embed.getByRole('button', { name: 'Send message' })).toBeVisible();
});
