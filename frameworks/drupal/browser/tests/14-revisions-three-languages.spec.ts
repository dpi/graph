import { test } from '../lib/test';
import { history } from '../lib/revisions';

// Stage 5 of the content, beside the layouts: the histories of 12-revisions-one-language, in English, French and
// German. The histories need only the media, and wait until now to use the workers that the layouts leave idle. Each
// history is a separate test, so histories run in parallel.
//
// The editor creates each venue, the translator translates the venue and revises the translations, and the reviewer
// revises the English, so each language has a separate creator and last modifier.

test('Forward revision, three languages', async ({ page, as }) => {
  const { create, expectAddress } = history(page);
  const { translate, reviseTranslation } = history(await as('translator'));
  const { revise } = history(await as('reviewer'));
  const en = 'Bletchley Pavilion';
  const fr = 'Pavillon Bletchley';
  const de = 'Bletchley-Pavillon';
  const nid = await create(en, 'Published', 'Bletchley Park, Hut 1', 'Opened.', 'hall.jpg');
  await translate(nid, 'French', fr, 'Published', 'Bletchley Park, baraque 1', 'Traduit.');
  await translate(nid, 'German', de, 'Published', 'Bletchley Park, Baracke 1', 'Übersetzt.');
  await revise(nid, en, 'Published', 'Bletchley Park, Hut 2', 'Moved to Hut 2.', 'garden.jpg');
  await reviseTranslation(nid, 'fr', fr, 'Published', 'Bletchley Park, baraque 2', 'Déplacé.');
  await reviseTranslation(nid, 'de', de, 'Published', 'Bletchley Park, Baracke 2', 'Umgezogen.');
  // Forward revisions in English and French; German stays as published.
  await revise(nid, en, 'Draft', 'Bletchley Park, Hut 3', 'Next move, not announced yet.', 'keynote.jpg');
  await reviseTranslation(nid, 'fr', fr, 'Draft', 'Bletchley Park, baraque 3', 'Prochain déménagement.');
  await expectAddress(nid, 'Bletchley Park, Hut 2', 'Bletchley Park, Hut 3');
  await expectAddress(nid, 'Bletchley Park, baraque 2', 'Bletchley Park, baraque 3', 'fr');
  await expectAddress(nid, 'Bletchley Park, Baracke 2', undefined, 'de');
});

test('No published default, three languages', async ({ page, as }) => {
  const { create, expectAddress } = history(page);
  const { translate, reviseTranslation } = history(await as('translator'));
  const { revise } = history(await as('reviewer'));
  const en = 'Analytical Engine Annex';
  const fr = 'Annexe de la machine analytique';
  const de = 'Anbau der Analytischen Maschine';
  const nid = await create(en, 'Draft', 'Dorset Street, plot 1', 'First plans.', 'hall.jpg');
  await translate(nid, 'French', fr, 'Draft', 'Dorset Street, parcelle 1', 'Traduit.');
  await translate(nid, 'German', de, 'Draft', 'Dorset Street, Grundstück 1', 'Übersetzt.');
  await revise(nid, en, 'Draft', 'Dorset Street, plot 2', 'Second plans.', 'garden.jpg');
  await reviseTranslation(nid, 'fr', fr, 'Draft', 'Dorset Street, parcelle 2', 'Deuxièmes plans.');
  await expectAddress(nid, 'Dorset Street, plot 2');
  await expectAddress(nid, 'Dorset Street, parcelle 2', undefined, 'fr');
  await expectAddress(nid, 'Dorset Street, Grundstück 1', undefined, 'de');
});

test('Published default, three languages', async ({ page, as }) => {
  const { create, expectAddress } = history(page);
  const { translate, reviseTranslation } = history(await as('translator'));
  const { revise } = history(await as('reviewer'));
  const en = 'Harvard Mark I Hall';
  const fr = 'Salle Harvard Mark I';
  const de = 'Harvard-Mark-I-Saal';
  const nid = await create(en, 'Draft', 'Cruft Laboratory, floor 1', 'First plans.', 'hall.jpg');
  await translate(nid, 'French', fr, 'Draft', 'Laboratoire Cruft, étage 1', 'Traduit.');
  await translate(nid, 'German', de, 'Draft', 'Cruft-Labor, Etage 1', 'Übersetzt.');
  await revise(nid, en, 'Published', 'Cruft Laboratory, floor 2', 'Opened.', 'garden.jpg');
  await reviseTranslation(nid, 'fr', fr, 'Published', 'Laboratoire Cruft, étage 2', 'Ouvert.');
  await reviseTranslation(nid, 'de', de, 'Published', 'Cruft-Labor, Etage 2', 'Eröffnet.');
  await revise(nid, en, 'Published', 'Science Center, floor 1', 'Moved.', 'keynote.jpg');
  await expectAddress(nid, 'Science Center, floor 1');
  await expectAddress(nid, 'Laboratoire Cruft, étage 2', undefined, 'fr');
  await expectAddress(nid, 'Cruft-Labor, Etage 2', undefined, 'de');
});
