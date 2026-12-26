/**
 * @file
 * The colours and the font that the map draws with, read from the page, and the label of the hovered node.
 */

import { badge, KINDS } from './kinds';
import type { EdgeAttributes, NodeAttributes } from './types';

/**
 * The red, green and blue of a computed colour.
 */
function rgb(color: string) {
  const [r, g, b] = (color.match(/[\d.]+/g) ?? [0, 0, 0]).map(Number);

  return [r, g, b];
}

/**
 * A colour faded into the background, for what is not near the node in focus: opaque, so what is behind the faded
 * colour does not show through.
 */
function faded(color: string, background: string) {
  const [r, g, b] = rgb(color);
  const [br, bg, bb] = rgb(background);
  const mix = (a: number, z: number) => Math.round(a * 0.2 + z * 0.8);

  return `rgb(${mix(r, br)}, ${mix(g, bg)}, ${mix(b, bb)})`;
}

/**
 * The colours to draw with, read from the page: each kind's from a badge of the kind, and the canvas's own. Each
 * colour is faded here, once, for what is not near the node in focus, not each time the map is drawn.
 */
export function readTheme(root: HTMLElement, canvas: HTMLElement, legend: HTMLElement) {
  // A badge of each kind the legend does not show, added all at once, so the page's style is worked out once for
  // every badge, then taken out.
  const probes = KINDS.filter((kind) => legend.querySelector(`[data-kind="${kind}"]`) === null).map((kind) =>
    badge(kind, ''),
  );
  legend.append(...probes);
  const style = getComputedStyle(canvas);
  const background = style.backgroundColor;
  const kinds = Object.fromEntries(
    KINDS.map((kind) => {
      const color = getComputedStyle(legend.querySelector(`[data-kind="${kind}"]`) as Element).color;

      return [kind, { color, faded: faded(color, background) }];
    }),
  );
  probes.forEach((probe) => {
    probe.remove();
  });
  const edge = getComputedStyle(canvas, '::before').color;

  return {
    kinds,
    text: style.color,
    background,
    edge,
    fadedEdge: faded(edge, background),
    font: getComputedStyle(root).fontFamily,
  };
}

export type Theme = ReturnType<typeof readTheme>;

type DrawHover = import('sigma/rendering').NodeHoverDrawingFunction<NodeAttributes, EdgeAttributes>;

/**
 * The hover label in the canvas's colours: Sigma's own is always white. The node's label, then what the node is.
 */
export function drawHover(theme: Theme): DrawHover {
  return (context, data, settings) => {
    const lines = [
      { text: data.label || '', font: `600 ${settings.labelSize}px ${settings.labelFont}` },
      { text: data.typeLabel || '', font: `400 ${settings.labelSize - 2}px ${settings.labelFont}` },
    ].filter((line) => line.text !== '');
    if (lines.length === 0) {
      return;
    }
    const widths = lines.map((line) => {
      context.font = line.font;
      return context.measureText(line.text).width;
    });
    const padding = 6;
    const lineHeight = settings.labelSize + 2;
    const x = data.x + data.size + 4;
    const y = data.y - (lines.length * lineHeight) / 2 - padding;

    context.beginPath();
    context.fillStyle = theme.background;
    context.strokeStyle = data.color;
    context.lineWidth = 1;
    context.roundRect(x, y, Math.max(...widths) + padding * 2, lines.length * lineHeight + padding * 2, 6);
    context.fill();
    context.stroke();

    context.beginPath();
    context.fillStyle = data.color;
    context.arc(data.x, data.y, data.size + 3, 0, Math.PI * 2);
    context.fill();

    context.fillStyle = theme.text;
    lines.forEach((line, i) => {
      context.font = line.font;
      context.fillText(line.text, x + padding, y + padding + (i + 1) * lineHeight - 3);
    });
  };
}
