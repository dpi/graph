import { test } from '../lib/test';
import { Editor } from '../lib/editor';

// Stage 2 of the content, beside the people: the venues that events take place in, each with a floor plan in the
// private file system.
const venues = [
  ['Babbage Hall', '1 Engine Street\nLondon', '400', 'hall.jpg', 'hall-floor-plan.pdf'],
  ['The Garden Room', '12 Orchard Lane\nCambridge', '60', 'garden.jpg', 'garden-room-floor-plan.pdf'],
];

for (const [title, address, capacity, photo, floorPlan] of venues) {
  test(`Create the venue ${title}`, async ({ page }) => {
    const editor = new Editor(page);
    await editor.createNode('venue', 'Venue', title, async () => {
      await editor.type('Address', address);
      await editor.type('Capacity', capacity);
      await editor.chooseMedia('Photos', photo);
      await editor.chooseMedia('Floor plan', floorPlan);
      if (title === 'Babbage Hall') {
        // A map of another site in an iframe field, and the inline frame media item of the seating plan (10-media).
        await editor.iframe('Map', { url: 'https://maps.example.org/embed?venue=babbage-hall', title: 'Map of Babbage Hall' });
        await editor.chooseMedia('Seating plan', 'Babbage Hall seating plan');
      }
    });
  });
}
