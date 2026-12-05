/**
 * Matches the accessible name of a form element by label.
 *
 * The name is the label, plus " *" when the field is required and the admin theme shows the marker (Claro does,
 * Stark does not), or "*" in forms that Layout Builder shows in the front-end theme.
 */
export const named = (label: string) =>
  new RegExp(`^${label.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}( ?\\*)?$`);
