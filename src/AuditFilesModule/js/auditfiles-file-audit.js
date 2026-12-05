/**
 * @file
 * Applies the File audit diagram data, and tilts the diagram toward the pointer.
 *
 * The diagram is the same for every request (auditfiles-file-audit-diagram.html.twig), so the page can be cached. The
 * script fetches the diagram data from the `data-url` of the diagram, and applies the data. The data has the state and
 * findings of each report, and the count of each record. The state of a report is a class on the report arrow, the
 * arrow head and the report label. So the stylesheet (auditfiles-file-audit.css) blends each colour to the state
 * colour, and splits the arrow of a failing report. Each count rolls to the new count, like an odometer.
 *
 * The diagram tilts toward the pointer. The side of the diagram under the pointer is pushed in, a few degrees about
 * each axis. The tilt grows as the pointer moves away from the centre of the diagram. When the pointer leaves, the
 * diagram is level again. The pointer position is measured against the diagram frame, which does not tilt, so the
 * tilt does not move the frame that the tilt is measured against.
 *
 * The tilt is two custom properties for the diagram transform, set through the CSSOM. A strict Content Security
 * Policy does not allow a style attribute, but allows the CSSOM. With reduced motion, the diagram does not tilt, and
 * the stylesheet stops the blending, splitting and rolling.
 */

// The tilt in degrees, with the pointer at the edge of the diagram.
const TILT = 6;
// The report states, which are the classes of the report arrow, head and label. A report is pending until the diagram
// data arrives.
const STATES = ['pending', 'ok', 'failing', 'empty'];
// The counter size in diagram units: the minimum counter width, the width of the counter ends, and the width of each
// character. The template uses the same sizes.
const BADGE = { least: 34, ends: 16, each: 7 };
const FINDINGS = { least: 28, ends: 14, each: 6.5 };
const SVG = 'http://www.w3.org/2000/svg';

const diagram = document.querySelector('.auditfiles-diagram');
const frame = diagram?.closest('.auditfiles-diagram-frame');
const reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
let format;
try {
  format = new Intl.NumberFormat(document.documentElement.lang || undefined, { numberingSystem: 'latn' });
}
catch {
  format = new Intl.NumberFormat(undefined, { numberingSystem: 'latn' });
}

/**
 * Creates an element of the diagram, in the SVG namespace.
 */
const element = (name, attributes) => {
  const created = document.createElementNS(SVG, name);
  for (const [attribute, value] of Object.entries(attributes)) {
    created.setAttribute(attribute, value);
  }
  return created;
};

/**
 * The layout of each counter, the same as in the template.
 *
 * The layout has the centre and baseline of the count. The layout also has the extra width of each rect of the
 * counter, compared with the last rect, which is the counter rect. For example, the ring around a badge is wider.
 */
const layouts = new WeakMap();
// The number of counter windows created so far, so the clip of each window has a separate id.
let windows = 0;

/**
 * Rolls a counter to a count, like an odometer.
 *
 * The counter is a record badge, or the findings counter of a report. Each digit is a column of 0 to 9 behind a window
 * in the shape of the counter. The column moves to the digit. The counter shows a dash when the count is NULL.
 *
 * The counter is resized to the count first, the same as the template sizes the counter, so the window matches the
 * counter.
 */
const roll = (counter, count, size) => {
  const text = count === null ? '–' : format.format(count);
  const rects = [...counter.querySelectorAll(':scope > rect')];
  const own = rects[rects.length - 1];
  if (!layouts.has(counter)) {
    const label = counter.querySelector(':scope > text');
    const least = parseFloat(own.getAttribute('width'));
    layouts.set(counter, {
      centre: parseFloat(label.getAttribute('x')),
      baseline: parseFloat(label.getAttribute('y')) - parseFloat(own.getAttribute('y')),
      margins: rects.map((rect) => parseFloat(rect.getAttribute('width')) - least),
    });
  }
  const { centre, baseline, margins } = layouts.get(counter);
  const width = Math.max(size.least, size.ends + size.each * text.length);
  rects.forEach((rect, i) => {
    rect.setAttribute('width', width + margins[i]);
    rect.setAttribute('x', centre - (width + margins[i]) / 2);
  });

  // When only the digits change, the columns stay, and roll from the digits that the columns show.
  const shape = text.replace(/\d/g, '0');
  let odometer = counter.querySelector(':scope > .odometer');
  const top = parseFloat(own.getAttribute('y'));
  const height = parseFloat(own.getAttribute('height'));
  if (odometer?.dataset.shape !== shape) {
    const left = centre - width / 2;
    // The window is a clip in the shape of the counter rect.
    const id = `auditfiles-window-${++windows}`;
    const clip = element('clipPath', { id });
    clip.append(element('rect', { x: left, y: top, width, height, rx: own.getAttribute('rx') }));
    diagram.querySelector('defs').append(clip);
    const replaced = odometer ?? counter.querySelector(':scope > text');
    if (odometer) {
      document.getElementById(odometer.dataset.window)?.remove();
    }
    odometer = element('g', { class: 'odometer', 'clip-path': `url(#${id})` });
    odometer.dataset.shape = shape;
    odometer.dataset.window = id;
    replaced.replaceWith(odometer);

    // The width of each character, measured in the counter font. While the counter is not rendered, the width is the
    // template width of a character.
    const probe = element('text', { x: 0, y: top + baseline, visibility: 'hidden' });
    odometer.append(probe);
    const advance = (character) => {
      probe.textContent = character;
      return probe.getComputedTextLength() || size.each;
    };
    const widths = [...text].map(advance);
    probe.remove();

    let x = left + (width - widths.reduce((sum, w) => sum + w, 0)) / 2;
    [...text].forEach((character, i) => {
      const middle = x + widths[i] / 2;
      x += widths[i];
      if (!/\d/.test(character)) {
        const fixed = element('text', { x: middle, y: top + baseline, 'text-anchor': 'middle' });
        fixed.textContent = character;
        odometer.append(fixed);
        return;
      }
      // A column of 0 to 9, one window height apart, so only one digit shows at a time.
      const column = element('g', { class: 'digit' });
      for (let digit = 0; digit <= 9; digit++) {
        const glyph = element('text', { x: middle, y: top + baseline + digit * height, 'text-anchor': 'middle' });
        glyph.textContent = String(digit);
        column.append(glyph);
      }
      odometer.append(column);
    });
    // The new columns show 0 before the columns roll, so the rolling is a transition from 0.
    odometer.getBoundingClientRect();
  }

  const digits = [...text].filter((character) => /\d/.test(character));
  [...odometer.querySelectorAll('.digit')].forEach((column, i) => {
    // The digits further right roll for longer, like an odometer.
    column.style.transitionDuration = `${0.7 + 0.2 * i}s`;
    column.style.transform = `translateY(${-Number(digits[i]) * height}px)`;
  });
};

/**
 * Applies the diagram data.
 *
 * The data has the state of each report, the findings of a failing report, and the count of each record.
 */
const apply = ({ reports, counts }) => {
  for (const [key, { state, findings }] of Object.entries(reports)) {
    // The report arrow, the arrow head and the report label. The label outline is skipped, because the outline is the
    // page colour.
    for (const stated of diagram.querySelectorAll(`.${key}:not(.halo)`)) {
      stated.classList.remove(...STATES);
      stated.classList.add(state);
    }
    const counter = diagram.querySelector(`.report.${key} .findings`);
    // A findings counter shows only when the report is failing. The counter keeps the count while the counter hides.
    if (counter && state === 'failing') {
      roll(counter, findings, FINDINGS);
    }
  }
  for (const [key, count] of Object.entries(counts)) {
    const badge = diagram.querySelector(`.record.${key} .badge`);
    if (badge) {
      roll(badge, count, BADGE);
    }
  }
};

if (diagram?.dataset.url) {
  fetch(diagram.dataset.url, { headers: { Accept: 'application/json' } })
    .then((response) => {
      if (!response.ok) {
        throw new Error(`${response.status} ${response.statusText}`);
      }
      return response.json();
    })
    // The data is applied one frame after the diagram is drawn as pending, so the colours blend from pending even when
    // the data arrives first.
    .then((data) => window.requestAnimationFrame(() => window.requestAnimationFrame(() => apply(data))))
    // The diagram stays pending and grey when the data cannot be fetched.
    .catch((error) => console.error('The File audit diagram\'s data cannot be fetched:', error));
}

if (diagram && frame) {
  let pending = 0;
  const tilt = (x, y) => {
    diagram.style.setProperty('--auditfiles-tilt-x', `${x}deg`);
    diagram.style.setProperty('--auditfiles-tilt-y', `${y}deg`);
  };

  frame.addEventListener('pointermove', (event) => {
    if (reduce.matches || pending) {
      return;
    }
    pending = window.requestAnimationFrame(() => {
      pending = 0;
      const box = frame.getBoundingClientRect();
      // The pointer position across the frame, from -1 to 1, with 0 at the centre.
      const x = ((event.clientX - box.left) / box.width) * 2 - 1;
      const y = ((event.clientY - box.top) / box.height) * 2 - 1;
      // A positive rotateX pushes the top in, and a positive rotateY the right.
      tilt((-y * TILT).toFixed(2), (x * TILT).toFixed(2));
    });
  });

  frame.addEventListener('pointerleave', () => {
    window.cancelAnimationFrame(pending);
    pending = 0;
    tilt(0, 0);
  });
}
