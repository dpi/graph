import { test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 4 of the content: the programme, which features the events of stage 3.
test('Create a landing page built from paragraphs', async ({ page }) => {
  const editor = new Editor(page);
  await editor.createNode('landing_page', 'Landing page', 'Programme', async () => {
    const intro = await editor.addParagraph('Sections', 'Text');
    await editor.richText('Text', 'Two days of talks and workshops on the history of computing.', intro);
    const speakers = await editor.addParagraph('Sections', 'People');
    await editor.type('Heading', 'Speakers', speakers);
    await editor.pickMany('People', ['Ada Lovelace', 'Grace Hopper', 'Alan Turing'], speakers);
    const image = await editor.addParagraph('Sections', 'Image');
    await editor.chooseMedia('Image', 'hall.jpg', image);
    await editor.pickMany('Featured events', ['Opening keynote', 'Compilers workshop', 'Machines that think']);
  });
});

// Paragraphs three levels deep: an Accordion, its Accordion items, and the Text and Cards inside each item.
test('Create a landing page with an accordion of nested paragraphs', async ({ page }) => {
  const editor = new Editor(page);
  await editor.createNode('landing_page', 'Landing page', 'Visitor information', async () => {
    const accordion = await editor.addParagraph('Sections', 'Accordion');

    // Items allows only Accordion items, so the accordion starts with one.
    const gettingThere = editor.paragraphs('Items', accordion).first();
    await editor.type('Summary', 'Getting there', gettingThere);
    const directions = await editor.addParagraph('Details', 'Text', gettingThere);
    await editor.richText('Text', 'Babbage Hall is a short walk from the station.', directions);
    const hall = await editor.addParagraph('Details', 'Card', gettingThere);
    await editor.chooseMedia('Photo', 'hall.jpg', hall);
    await editor.pick('Links to', 'Babbage Hall', hall);

    const whatsOn = await editor.addParagraph('Items', 'Accordion item', accordion);
    await editor.type('Summary', "What's on", whatsOn);
    const keynote = await editor.addParagraph('Details', 'Card', whatsOn);
    await editor.chooseMedia('Photo', 'keynote.jpg', keynote);
    await editor.pick('Links to', 'Opening keynote', keynote);
    const host = await editor.addParagraph('Details', 'Card', whatsOn);
    await editor.chooseMedia('Photo', 'garden.jpg', host);
    await editor.pick('Links to', 'Grace Hopper', host);
  });
});
