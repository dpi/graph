/**
 * @file
 * The keys of the map's controls: how a key is shown, what a key does to a control, and when a key is typed text.
 */

// Backspace is shown as a Mac's keyboard shows the key, or as a PC's.
const MAC = /mac|iphone|ipad/i.test(navigator.userAgentData?.platform ?? navigator.platform);

// The keys (data-graph-map-key, KeyboardEvent.key in lower case) that are not shown as they are: as a Mac's keyboard
// shows them, or as a PC's, and as aria-keyshortcuts names them.
const KEY_NAMES: Record<string, { mac: string; pc: string; aria: string }> = {
  backspace: { mac: '⌫', pc: 'Backspace', aria: 'Backspace' },
  arrowup: { mac: '↑', pc: '↑', aria: 'ArrowUp' },
  arrowdown: { mac: '↓', pc: '↓', aria: 'ArrowDown' },
};

// The zoom's keys, which have no button: in with + (or =, the same key without Shift), out with - (or _).
export const ZOOM_IN = ['+', '='];
export const ZOOM_OUT = ['-', '_'];

/**
 * What a control's keys are shown as on the control, E or ↑/↓, and named as by aria-keyshortcuts, E or
 * ArrowUp ArrowDown.
 */
export function shortcut(keys: string[]) {
  return {
    text: keys.map((key) => KEY_NAMES[key]?.[MAC ? 'mac' : 'pc'] ?? key.toUpperCase()).join('/'),
    aria: keys.map((key) => KEY_NAMES[key]?.aria ?? key.toUpperCase()).join(' '),
  };
}

/**
 * Presses a control by the control's key: a button or a checkbox is clicked, and a number stepped up or down.
 */
export function press(control: HTMLButtonElement | HTMLInputElement, key: string) {
  if (control.disabled || control.hidden) {
    return;
  }
  if (control.type === 'number') {
    if (key === 'arrowup') {
      (control as HTMLInputElement).stepUp();
    } else {
      (control as HTMLInputElement).stepDown();
    }
    control.dispatchEvent(new Event('change', { bubbles: true }));
  } else {
    control.click();
  }
}

/**
 * Whether a key pressed there is typing: in a field of text or numbers, not a checkbox or a button.
 */
export function typing(target: EventTarget | null) {
  if (!(target instanceof Element)) {
    return false;
  }
  if ((target as HTMLElement).isContentEditable || target.closest('textarea, select')) {
    return true;
  }

  return (
    target instanceof HTMLInputElement && !['checkbox', 'radio', 'button', 'submit', 'reset'].includes(target.type)
  );
}
