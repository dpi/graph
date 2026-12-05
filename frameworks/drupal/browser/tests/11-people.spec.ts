import { test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 2 of the content, beside the venues: the people that events and landing pages reference, with expertise in the
// topics of stage 1.
const people: [string, string, string, string, string[]][] = [
  ['Ada Lovelace', 'Mathematician', 'ada.jpg', 'Wrote the first published algorithm.\nWorked with Charles Babbage on the Analytical Engine.', ['Mathematics', 'History of computing']],
  ['Grace Hopper', 'Rear Admiral', 'grace.jpg', 'Built the first compiler.\nPopularised the term "debugging".', ['Programming languages', 'Compilers']],
  ['Alan Turing', 'Computer scientist', 'alan.jpg', 'Formalised computation with the Turing machine.', ['Artificial intelligence', 'Mathematics']],
];

for (const [name, job, photo, bio, expertise] of people) {
  test(`Create the person ${name}`, async ({ page }) => {
    const editor = new Editor(page);
    await editor.createNode('person', 'Person', name, async () => {
      await editor.type('Job title', job);
      await editor.chooseMedia('Photo', photo);
      await editor.richText('Biography', bio);
      await editor.pickMany('Expertise', expertise);
    });
  });
}
