import { test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 4 of the content, beside the landing pages: reusable Promo blocks in the block library, which the layouts of
// stage 5 place. Promos reference an event of stage 3 and topics of stage 1. The Text block is 10-text-block.
const promos: [string, string, string, string[]][] = [
  ['Keynote promo', 'Doors open at nine; the keynote starts at half past.', 'Opening keynote', ['History of computing']],
  ['Workshop promo', 'Bring a laptop: we write a compiler together.', 'Compilers workshop', ['Compilers', 'Programming languages']],
  ['Panel promo', 'Two pioneers on whether machines can think.', 'Machines that think', ['Artificial intelligence', 'Mathematics']],
];

for (const [description, message, event, topics] of promos) {
  test(`Create the promo block ${description}`, async ({ page }) => {
    const editor = new Editor(page);
    await editor.createBlock('promo', 'Promo', description, async () => {
      await editor.richText('Message', message);
      await editor.pick('Event', event);
      await editor.pickMany('Topics', topics);
    });
  });
}
