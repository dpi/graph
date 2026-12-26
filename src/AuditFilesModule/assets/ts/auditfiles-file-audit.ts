/**
 * @file
 * Applies the File audit diagram data, and tilts the diagram toward the pointer.
 *
 * The diagram data is not in the page (auditfiles-file-audit-diagram.html.twig), so the page can be cached. The script
 * fetches the diagram data from the `data-url` of the diagram, and applies the data. The data has the state and
 * findings of each report, and the count of each record. The `data-requests` of the diagram splits the data into
 * requests, by the parts of each request. The requests are sent at once, and the data of each request is applied as
 * the data arrives. Each record count is a separate part. A report is empty when the count of the checked record is
 * 0 or a dash. So a report stays pending until the count of the checked record arrives, even when the state of the
 * report arrives first.
 *
 * The state of a report is a class on the report arrow, the arrow head and the report label. So the stylesheet
 * (auditfiles-file-audit.css) blends each colour to the state colour, and splits the arrow of a failing report. Each
 * count rolls to the new count, like an odometer. A counter grows with the count, and the gap in the arrow of a failing
 * report grows with the findings counter.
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
const STATES = ['pending', 'ok', 'failing', 'empty'] as const;
// The counter size in diagram units: the minimum counter width, the width of the counter ends, and the width of each
// character. The template uses the same sizes.
const BADGE = { least: 34, ends: 16, each: 7 };
const FINDINGS = { least: 28, ends: 14, each: 6.5 };
const SVG = 'http://www.w3.org/2000/svg';

/**
 * The size of a counter, in diagram units.
 */
type Size = { least: number; ends: number; each: number };

/**
 * A report of the diagram data: the record that the report is about, the state, and the number of findings.
 */
type Report = { record: string; state: (typeof STATES)[number]; findings: number | null };

/**
 * The diagram data of one request: the reports by key, and the count of each record.
 */
type Data = { reports?: Record<string, Report>; counts?: Record<string, number | null> };

// The functions below run only on a page that has the diagram, so each function reads the diagram as present.
const diagram = document.querySelector<SVGSVGElement>('.auditfiles-diagram');
const frame = diagram?.closest<HTMLElement>('.auditfiles-diagram-frame');
const reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
let format: Intl.NumberFormat;
try {
  format = new Intl.NumberFormat(document.documentElement.lang || undefined, { numberingSystem: 'latn' });
} catch {
  format = new Intl.NumberFormat(undefined, { numberingSystem: 'latn' });
}

/**
 * Creates an element of the diagram, in the SVG namespace.
 */
const element = <K extends keyof SVGElementTagNameMap>(
  name: K,
  attributes: Record<string, string | number | null>,
): SVGElementTagNameMap[K] => {
  const created = document.createElementNS(SVG, name);
  for (const [attribute, value] of Object.entries(attributes)) {
    created.setAttribute(attribute, String(value));
  }
  return created;
};

/**
 * The layout of each counter, the same as in the template.
 *
 * The layout has the centre and baseline of the count. The layout also has the extra width of each rect of the
 * counter, compared with the last rect, which is the counter rect. For example, the ring around a badge is wider.
 */
/**
 * An attribute of an element as a number, which is NaN when the element does not have the attribute.
 */
const numeric = (of: Element, attribute: string) => parseFloat(of.getAttribute(attribute) ?? '');

const layouts = new WeakMap<Element, { centre: number; baseline: number; margins: number[] }>();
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
const roll = (counter: Element, count: number | null, size: Size) => {
  const text = count === null ? '–' : format.format(count);
  const rects = [...counter.querySelectorAll<SVGRectElement>(':scope > rect')];
  const own = rects[rects.length - 1];
  let layout = layouts.get(counter);
  if (!layout) {
    const label = counter.querySelector(':scope > text') as SVGTextElement;
    const least = numeric(own, 'width');
    layout = {
      centre: numeric(label, 'x'),
      baseline: numeric(label, 'y') - numeric(own, 'y'),
      margins: rects.map((rect) => numeric(rect, 'width') - least),
    };
    layouts.set(counter, layout);
  }
  const { centre, baseline, margins } = layout;
  const width = Math.max(size.least, size.ends + size.each * text.length);
  rects.forEach((rect, i) => {
    rect.setAttribute('width', String(width + margins[i]));
    rect.setAttribute('x', String(centre - (width + margins[i]) / 2));
  });

  // When only the digits change, the columns stay, and roll from the digits that the columns show.
  const shape = text.replace(/\d/g, '0');
  let odometer = counter.querySelector<SVGGElement>(':scope > .odometer');
  const top = numeric(own, 'y');
  const height = numeric(own, 'height');
  if (odometer?.dataset.shape !== shape) {
    const left = centre - width / 2;
    // The window is a clip in the shape of the counter rect.
    const id = `auditfiles-window-${++windows}`;
    const clip = element('clipPath', { id });
    clip.append(element('rect', { x: left, y: top, width, height, rx: own.getAttribute('rx') }));
    ((diagram as SVGSVGElement).querySelector('defs') as SVGDefsElement).append(clip);
    const replaced = odometer ?? (counter.querySelector(':scope > text') as SVGTextElement);
    if (odometer) {
      document.getElementById(odometer.dataset.window as string)?.remove();
    }
    const created = element('g', { class: 'odometer', 'clip-path': `url(#${id})` });
    odometer = created;
    odometer.dataset.shape = shape;
    odometer.dataset.window = id;
    replaced.replaceWith(odometer);

    // The width of each character, measured in the counter font. While the counter is not rendered, the width is the
    // template width of a character.
    const probe = element('text', { x: 0, y: top + baseline, visibility: 'hidden' });
    odometer.append(probe);
    const advance = (character: string) => {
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
        created.append(fixed);
        return;
      }
      // A column of 0 to 9, one window height apart, so only one digit shows at a time.
      const column = element('g', { class: 'digit' });
      for (let digit = 0; digit <= 9; digit++) {
        const glyph = element('text', { x: middle, y: top + baseline + digit * height, 'text-anchor': 'middle' });
        glyph.textContent = String(digit);
        column.append(glyph);
      }
      created.append(column);
    });
    // The new columns show 0 before the columns roll, so the rolling is a transition from 0.
    odometer.getBoundingClientRect();
  }

  const digits = [...text].filter((character) => /\d/.test(character));
  [...odometer.querySelectorAll<SVGGElement>('.digit')].forEach((column, i) => {
    // The digits further right roll for longer, like an odometer.
    column.style.transitionDuration = `${0.7 + 0.2 * i}s`;
    column.style.transform = `translateY(${-Number(digits[i]) * height}px)`;
  });
};

/**
 * The distance from a point to the outline of a counter rect.
 *
 * The counter rect is a pill: a rect with round ends, as tall as the ends are wide. The distance is negative inside.
 */
const outside = ({ x, y }: { x: number; y: number }, rect: SVGRectElement) => {
  const left = numeric(rect, 'x');
  const top = numeric(rect, 'y');
  const width = numeric(rect, 'width');
  const radius = numeric(rect, 'height') / 2;
  const closest = Math.min(Math.max(x, left + radius), left + width - radius);
  return Math.hypot(x - closest, y - (top + radius)) - radius;
};

/**
 * The break of each report arrow, as the template draws the break.
 *
 * The break has the clearance between a tick and the findings counter, and the half length of a tick.
 */
const breaks = new WeakMap<Element, { clearance: number; half: number }>();

/**
 * Fits the break of a report arrow to the findings counter.
 *
 * The template draws the gap in the arrow and the ticks of the break around a counter of one or two characters. A
 * wider counter would cover the ticks and the arrow, so the gap grows along the arrow until each tick has the same
 * clearance from the counter as in the template.
 */
const fit = (report: Element, counter: Element) => {
  const arrow = report.querySelector(':scope > .arrow') as SVGPathElement;
  const ticks = report.querySelector(':scope > .break') as SVGPathElement;
  const rect = [...counter.querySelectorAll<SVGRectElement>(':scope > rect')].pop() as SVGRectElement;
  const length = arrow.getTotalLength();
  const { clearance, half } = breaks.get(report) as { clearance: number; half: number };

  // Walks from the middle of the arrow toward one end, until the arrow is clear of the counter.
  const clear = (step: number) => {
    let at = length / 2;
    while (at > 0 && at < length && outside(arrow.getPointAtLength(at), rect) < clearance) {
      at += step;
    }
    return Math.min(Math.max(at, 0), length);
  };
  const from = clear(-0.25);
  const to = clear(0.25);

  // The dashes are in the path length units of the arrow (pathLength), the same as the stylesheet.
  const units = numeric(arrow, 'pathLength');
  const scale = units / length;
  arrow.style.strokeDasharray = `${(from * scale).toFixed(1)} ${((to - from) * scale).toFixed(1)} ${units}`;

  // Each tick crosses the arrow at a right angle.
  const tick = (at: number) => {
    const point = arrow.getPointAtLength(at);
    const before = arrow.getPointAtLength(Math.max(at - 0.5, 0));
    const after = arrow.getPointAtLength(Math.min(at + 0.5, length));
    const along = Math.hypot(after.x - before.x, after.y - before.y) || 1;
    const nx = (-(after.y - before.y) / along) * half;
    const ny = ((after.x - before.x) / along) * half;
    return `M${(point.x + nx).toFixed(1)},${(point.y + ny).toFixed(1)} L${(point.x - nx).toFixed(1)},${(point.y - ny).toFixed(1)}`;
  };
  ticks.setAttribute('d', `${tick(from)} ${tick(to)}`);
};

/**
 * Measures the break of a report arrow, as the template draws the break around the findings counter.
 */
const measure = (report: Element, counter: Element) => {
  const ticks = report.querySelector(':scope > .break');
  const rect = [...counter.querySelectorAll<SVGRectElement>(':scope > rect')].pop();
  const numbers = (ticks?.getAttribute('d')?.match(/-?[\d.]+/g) ?? []).map(Number);
  if (numbers.length !== 8 || !rect) {
    return false;
  }
  const middles = [0, 4].map((i) => ({
    x: (numbers[i] + numbers[i + 2]) / 2,
    y: (numbers[i + 1] + numbers[i + 3]) / 2,
  }));
  breaks.set(report, {
    clearance: Math.min(...middles.map((middle) => outside(middle, rect))),
    half:
      (Math.hypot(numbers[2] - numbers[0], numbers[3] - numbers[1]) +
        Math.hypot(numbers[6] - numbers[4], numbers[7] - numbers[5])) /
      4,
  });
  return true;
};

// The diagram data that arrived so far: the state, findings and checked record of each report, and the count of each
// record. A record is missing until the count of the record arrives.
const arrived: Required<Data> = { reports: {}, counts: {} };

/**
 * Applies the diagram data of one request.
 *
 * The data has the state of each report, the findings of a failing report, and the count of each record. A request
 * can have only some of the reports, and only some of the counts.
 *
 * A report could be empty until the count of the checked record arrives, so the state of a report is applied only
 * after that count arrives. The state of a report is then applied once, and an arrow never changes from ok or failing
 * to empty. Each report waits only for the count of the checked record, not for the other counts.
 */
const apply = ({ reports = {}, counts = {} }: Data) => {
  Object.assign(arrived.reports, reports);
  Object.assign(arrived.counts, counts);
  // The reports of this request with a count, and the earlier reports whose count is in this request.
  const ready = Object.keys(arrived.reports).filter((key) => {
    const { record } = arrived.reports[key];
    return Object.hasOwn(arrived.counts, record) && (Object.hasOwn(reports, key) || Object.hasOwn(counts, record));
  });
  for (const key of ready) {
    const empty = !arrived.counts[arrived.reports[key].record];
    const { state, findings } = empty ? { state: 'empty', findings: 0 } : arrived.reports[key];
    // The report arrow, the arrow head and the report label. The label outline is skipped, because the outline is the
    // page colour.
    for (const stated of (diagram as SVGSVGElement).querySelectorAll(`.${key}:not(.halo)`)) {
      stated.classList.remove(...STATES);
      stated.classList.add(state);
    }
    const report = (diagram as SVGSVGElement).querySelector(`.report.${key}`);
    const counter = report?.querySelector('.findings');
    // A findings counter shows only when the report is failing. The counter keeps the count while the counter hides.
    if (report && counter && state === 'failing') {
      // The break is measured before the counter is resized.
      const fits = breaks.has(report) || measure(report, counter);
      roll(counter, findings, FINDINGS);
      if (fits) {
        fit(report, counter);
      }
    }
  }
  for (const [key, count] of Object.entries(counts)) {
    const badge = (diagram as SVGSVGElement).querySelector(`.record.${key} .badge`);
    if (badge) {
      roll(badge, count, BADGE);
    }
  }
};

if (diagram?.dataset.url) {
  // A page without requests fetches every part in one request.
  const requests = diagram.dataset.requests ? (JSON.parse(diagram.dataset.requests) as string[][]) : [[]];
  for (const parts of requests) {
    const url = new URL(diagram.dataset.url, window.location.href);
    if (parts.length) {
      url.searchParams.set('parts', parts.join(','));
    }
    fetch(url, { headers: { Accept: 'application/json' } })
      .then((response) => {
        if (!response.ok) {
          throw new Error(`${response.status} ${response.statusText}`);
        }
        return response.json();
      })
      // The data is applied one frame after the diagram is drawn as pending, so the colours blend from pending even
      // when the data arrives first.
      .then((data: Data) => window.requestAnimationFrame(() => window.requestAnimationFrame(() => apply(data))))
      // The reports of the request stay pending and grey when the data cannot be fetched. The reports of a record stay
      // pending when the count of the record cannot be fetched.
      .catch((error) => console.error("The File audit diagram's data cannot be fetched:", error));
  }
}

if (diagram && frame) {
  let pending = 0;
  const tilt = (x: number | string, y: number | string) => {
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
