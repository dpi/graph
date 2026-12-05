import { test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 6 of the content, beside the menus: translations of content from the earlier stages, the latest being the
// programme (stage 4). The translations of a node share one test, so two saves of the same node never race. The
// translator makes each translation, so the translations have a separate creator.

test('Translate Ada Lovelace into French', async ({ as }) => {
  const editor = new Editor(await as('translator'));
  await editor.translateNode(await editor.nodeId('Ada Lovelace'), 'French', 'Ada Lovelace', async () => {
    await editor.type('Job title', 'Mathématicienne');
  });
});

test('Translate Opening keynote into French and German', async ({ as }) => {
  const editor = new Editor(await as('translator'));
  const nid = await editor.nodeId('Opening keynote');
  await editor.translateNode(nid, 'French', "Discours d'ouverture");
  await editor.translateNode(nid, 'German', 'Eröffnungsrede');
});

test('Translate Babbage Hall into Spanish', async ({ as }) => {
  const editor = new Editor(await as('translator'));
  await editor.translateNode(await editor.nodeId('Babbage Hall'), 'Spanish', 'Sala Babbage');
});

test('Translate Programme into Spanish', async ({ as }) => {
  const editor = new Editor(await as('translator'));
  await editor.translateNode(await editor.nodeId('Programme'), 'Spanish', 'Programa');
});
