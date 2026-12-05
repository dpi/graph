import { test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 1 of the content, beside the media: the terms people and events are tagged with. Each vocabulary is one test,
// since the terms refer to terms made earlier: a parent, or a topic to see also.

test('Create the tracks, two levels deep', async ({ page }) => {
  const editor = new Editor(page);
  const tracks = [
    ['Talks', undefined],
    ['Keynotes', 'Talks'],
    ['Panels', 'Talks'],
    ['Workshops', undefined],
    ['Hands-on', 'Workshops'],
  ];
  for (const [name, parent] of tracks) {
    await test.step(name!, () => editor.createTerm('tracks', name!, { parent }));
  }
});

test('Create the topics, each seeing also the ones before it', async ({ page }) => {
  const editor = new Editor(page);
  const topics: [string, string, string[]][] = [
    ['Mathematics', 'Numbers, structure and proof.', []],
    ['History of computing', 'From the Analytical Engine to the stored-program computer.', ['Mathematics']],
    ['Programming languages', 'How people tell machines what to do.', ['History of computing']],
    ['Compilers', 'Programs that translate programs.', ['Programming languages']],
    ['Artificial intelligence', 'Whether machines can think, and how.', ['Mathematics', 'History of computing']],
  ];
  for (const [name, description, seeAlso] of topics) {
    await test.step(name, () => editor.createTerm('topics', name, {
      fill: async () => {
        await editor.richText('Description', description);
        if (seeAlso.length) await editor.pickMany('See also', seeAlso);
      },
    }));
  }
});
