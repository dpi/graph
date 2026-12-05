import { test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 1 of the content, beside the media: a reusable block of the Text type, which layouts otherwise use only inline.
// The block references nothing, so the block is made first. The schedule layout (14-layouts) and the Stark footer
// (15-block-layout) place the block.
test('Create the text block Code of conduct', async ({ page }) => {
  const editor = new Editor(page);
  await editor.createBlock('text', 'Text', 'Code of conduct', () =>
    editor.richText('Body', 'Be kind, be curious, and let everyone finish their sentence.'));
});
