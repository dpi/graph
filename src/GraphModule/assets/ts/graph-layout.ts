/**
 * @file
 * The Graph tab layout editor (GraphLayout), which writes the layout back to the field as text.
 *
 * Blocks and sections are dragged, and every drag also has a button for the keyboard and screen readers.
 *
 * Each string is written out in full where the string is translated, by Drupal.t, for the locale module to find.
 */

/**
 * The layout: the sections, each with one or two columns, each with the names of the blocks of the column.
 */
type Sections = string[][][];

/**
 * A text of each block, by the name of the block.
 */
type Labels = Record<string, string>;

type Direction = 'up' | 'down' | 'left' | 'right';

/**
 * The most columns a section has (GraphTabLayout::MAX_COLUMNS).
 */
const MAX_COLUMNS = 2;

/**
 * Parses the layout's text.
 */
const parse = (text: string): Sections =>
  text
    .split(/\r?\n/)
    .filter((line) => line.trim() !== '')
    .map((line) =>
      line.split('|').map((column) =>
        column
          .split(',')
          .map((block) => block.trim())
          .filter((block) => block !== ''),
      ),
    );

/**
 * Formats the layout as text (GraphTabLayout::fromText()).
 */
const format = (sections: Sections) =>
  sections
    .map((columns) =>
      columns
        .map((blocks) => blocks.join(', '))
        .join(' | ')
        .trim(),
    )
    .join('\n');

/**
 * Drops unknown and repeated blocks.
 */
const clean = (sections: Sections, labels: Labels): Sections => {
  const seen = new Set<string>();
  return sections.map((columns) =>
    columns.slice(0, MAX_COLUMNS).map((blocks) =>
      blocks.filter((block) => {
        if (!(block in labels) || seen.has(block)) {
          return false;
        }
        seen.add(block);
        return true;
      }),
    ),
  );
};

const element = <K extends keyof HTMLElementTagNameMap>(
  tag: K,
  className: string,
  text?: string,
): HTMLElementTagNameMap[K] => {
  const el = document.createElement(tag);
  el.className = className;
  if (text !== undefined) {
    el.textContent = text;
  }
  return el;
};

const button = (text: string, className: string, onClick: () => void, label?: string) => {
  const el = element('button', `button button--small graph-layout__button ${className}`, text);
  el.type = 'button';
  if (label) {
    el.setAttribute('aria-label', label);
  }
  el.addEventListener('click', onClick);
  return el;
};

Drupal.behaviors.graphLayout = {
  attach(context) {
    once<HTMLTextAreaElement>('graph-layout', 'textarea.graph-layout', context).forEach((textarea) => {
      const labels: Labels = JSON.parse(textarea.dataset.graphLayoutBlocks as string);
      const notes: Labels = JSON.parse(textarea.dataset.graphLayoutNotes || '{}');
      let sections = clean(parse(textarea.value), labels);
      let sortables: Sortable[] = [];
      // One group, so blocks drag between every list.
      const group = `graph-layout-${textarea.id}`;

      const editor = element('div', 'graph-layout-editor');
      editor.setAttribute('role', 'group');
      const title = textarea.id ? document.querySelector(`label[for="${textarea.id}"]`) : null;
      if (title) {
        editor.setAttribute('aria-label', (title.textContent as string).trim());
      }
      // The field's description describes the editor too.
      if (textarea.hasAttribute('aria-describedby')) {
        editor.setAttribute('aria-describedby', textarea.getAttribute('aria-describedby') as string);
      }
      (textarea.closest('.form-textarea-wrapper') ?? textarea).after(editor);
      (textarea.closest<HTMLElement>('.form-textarea-wrapper') ?? textarea).hidden = true;

      let render: () => void;

      /**
       * Saves and redraws the editor, then restores the focus and announces the change.
       */
      const update = (message: string, ...focus: string[]) => {
        sections = clean(sections, labels);
        textarea.value = format(sections);
        textarea.dispatchEvent(new Event('change', { bubbles: true }));
        render();
        focus
          .map((selector) => editor.querySelector<HTMLElement>(selector))
          .find(Boolean)
          ?.focus();
        if (message) {
          Drupal.announce(message);
        }
      };

      /**
       * Describes where a block is, for announcements.
       */
      const where = (block: string) => {
        for (let s = 0; s < sections.length; s++) {
          for (let c = 0; c < sections[s].length; c++) {
            const i = sections[s][c].indexOf(block);
            if (i !== -1) {
              return sections[s].length > 1
                ? Drupal.t('section @section, column @column, position @position', {
                    '@section': s + 1,
                    '@column': c + 1,
                    '@position': i + 1,
                  })
                : Drupal.t('section @section, position @position', { '@section': s + 1, '@position': i + 1 });
            }
          }
        }
        return '';
      };

      /**
       * Moves a block up, down, left or right.
       */
      const move = (s: number, c: number, i: number, direction: Direction) => {
        const column = sections[s][c];
        const block = column[i];
        if (direction === 'up' || direction === 'down') {
          const j = direction === 'up' ? i - 1 : i + 1;
          if (j >= 0 && j < column.length) {
            [column[i], column[j]] = [column[j], column[i]];
          } else {
            const target = sections[direction === 'up' ? s - 1 : s + 1];
            const into = target[Math.min(c, target.length - 1)];
            column.splice(i, 1);
            if (direction === 'up') {
              into.push(block);
            } else {
              into.unshift(block);
            }
          }
        } else {
          const into = sections[s][direction === 'left' ? 0 : 1];
          column.splice(i, 1);
          into.splice(Math.min(i, into.length), 0, block);
        }
        sections = clean(sections, labels);
        const item = `.graph-layout__blocks--column [data-block="${block}"]`;
        const opposite: Partial<Record<Direction, string>> = { left: 'right', right: 'left' };
        update(
          Drupal.t('Moved @block to @where.', { '@block': labels[block], '@where': where(block) }),
          `${item} .graph-layout__move-${direction}`,
          // Across columns, the button that moves the block back.
          `${item} .graph-layout__move-${opposite[direction]}`,
          `${item} .graph-layout__button`,
        );
      };

      /**
       * Reads the layout from the editor after a drag.
       *
       * Redraws on the next frame, as SortableJS is still tidying up during onEnd.
       */
      const sync = () => {
        sections = [...editor.querySelectorAll('.graph-layout__section')].map((section) =>
          [...section.querySelectorAll('.graph-layout__blocks--column')].map(
            (list) =>
              ([...list.children] as HTMLElement[]).map((item) => item.dataset.block).filter(Boolean) as string[],
          ),
        );
        window.requestAnimationFrame(() => update(''));
      };

      const blockItem = (block: string) => {
        const item = element('li', 'graph-layout__block');
        item.dataset.block = block;
        item.append(element('span', 'graph-layout__block-label', labels[block]));
        if (notes[block]) {
          item.append(element('small', 'graph-layout__block-note', notes[block]));
        }
        return item;
      };

      const column = (s: number, c: number, placed: Set<string>) => {
        const wrapper = element('div', 'graph-layout__column');
        const list = element('ul', 'graph-layout__blocks graph-layout__blocks--column');
        list.dataset.empty = Drupal.t('Drag a block here');
        const blocks = sections[s][c];
        blocks.forEach((block, i) => {
          const item = blockItem(block);
          const actions = element('span', 'graph-layout__block-actions');
          const label = { '@block': labels[block] };
          if (s > 0 || i > 0) {
            actions.append(
              button('↑', 'graph-layout__move-up', () => move(s, c, i, 'up'), Drupal.t('Move @block up', label)),
            );
          }
          if (s < sections.length - 1 || i < blocks.length - 1) {
            actions.append(
              button('↓', 'graph-layout__move-down', () => move(s, c, i, 'down'), Drupal.t('Move @block down', label)),
            );
          }
          if (sections[s].length > 1) {
            actions.append(
              c === 0
                ? button(
                    '→',
                    'graph-layout__move-right',
                    () => move(s, c, i, 'right'),
                    Drupal.t('Move @block to column 2', label),
                  )
                : button(
                    '←',
                    'graph-layout__move-left',
                    () => move(s, c, i, 'left'),
                    Drupal.t('Move @block to column 1', label),
                  ),
            );
          }
          actions.append(
            button(
              '×',
              'graph-layout__remove-block',
              () => {
                sections[s][c] = blocks.filter((other) => other !== block);
                update(Drupal.t('Removed @block from the layout.', label), `[data-add="${s}-${c}"]`);
              },
              Drupal.t('Remove @block', label),
            ),
          );
          item.append(actions);
          list.append(item);
        });
        wrapper.append(list);
        sortables.push(
          Sortable.create(list, {
            group,
            animation: 150,
            emptyInsertThreshold: 24,
            filter: '.graph-layout__button',
            preventOnFilter: false,
            onEnd: sync,
          }),
        );

        const free = Object.keys(labels).filter((block) => !placed.has(block));
        if (free.length > 0) {
          const add = element('select', 'form-select form-element--extrasmall graph-layout__add');
          add.dataset.add = `${s}-${c}`;
          add.setAttribute(
            'aria-label',
            sections[s].length > 1
              ? Drupal.t('Add a block to column @column of section @section', { '@column': c + 1, '@section': s + 1 })
              : Drupal.t('Add a block to section @section', { '@section': s + 1 }),
          );
          add.append(new Option(Drupal.t('Add a block…'), ''));
          free.forEach((block) => {
            add.append(new Option(labels[block], block));
          });
          add.addEventListener('change', () => {
            if (add.value !== '') {
              const block = add.value;
              sections[s][c].push(block);
              update(
                Drupal.t('Added @block to @where.', { '@block': labels[block], '@where': where(block) }),
                `[data-add="${s}-${c}"]`,
                `.graph-layout__blocks--column [data-block="${block}"] .graph-layout__button`,
              );
            }
          });
          wrapper.append(add);
        }
        return wrapper;
      };

      const section = (s: number, placed: Set<string>) => {
        const columns = sections[s];
        const item = element('li', 'graph-layout__section');
        const bar = element('div', 'graph-layout__section-bar');
        const handle = element('span', 'graph-layout__handle', '⠿');
        handle.setAttribute('aria-hidden', 'true');
        handle.title = Drupal.t('Drag to move the section');
        bar.append(
          handle,
          element(
            'span',
            'graph-layout__section-title',
            columns.length > 1
              ? Drupal.t('Section @section: two columns', { '@section': s + 1 })
              : Drupal.t('Section @section: one column', { '@section': s + 1 }),
          ),
        );
        const actions = element('span', 'graph-layout__section-actions');
        if (s > 0) {
          actions.append(
            button(
              Drupal.t('Move up'),
              'graph-layout__up',
              () => {
                [sections[s - 1], sections[s]] = [sections[s], sections[s - 1]];
                update(
                  Drupal.t('Moved the section to position @section.', { '@section': s }),
                  `[data-section="${s - 1}"] .graph-layout__up`,
                  `[data-section="${s - 1}"] .graph-layout__down`,
                );
              },
              Drupal.t('Move section @section up', { '@section': s + 1 }),
            ),
          );
        }
        if (s < sections.length - 1) {
          actions.append(
            button(
              Drupal.t('Move down'),
              'graph-layout__down',
              () => {
                [sections[s + 1], sections[s]] = [sections[s], sections[s + 1]];
                update(
                  Drupal.t('Moved the section to position @section.', { '@section': s + 2 }),
                  `[data-section="${s + 1}"] .graph-layout__down`,
                  `[data-section="${s + 1}"] .graph-layout__up`,
                );
              },
              Drupal.t('Move section @section down', { '@section': s + 1 }),
            ),
          );
        }
        actions.append(
          columns.length > 1
            ? button(
                Drupal.t('One column'),
                'graph-layout__columns-toggle',
                () => {
                  sections[s] = [columns.flat()];
                  update(
                    Drupal.t('Section @section has one column.', { '@section': s + 1 }),
                    `[data-section="${s}"] .graph-layout__columns-toggle`,
                  );
                },
                Drupal.t('Make section @section one column', { '@section': s + 1 }),
              )
            : button(
                Drupal.t('Two columns'),
                'graph-layout__columns-toggle',
                () => {
                  sections[s] = [columns[0], []];
                  update(
                    Drupal.t('Section @section has two columns.', { '@section': s + 1 }),
                    `[data-section="${s}"] .graph-layout__columns-toggle`,
                  );
                },
                Drupal.t('Make section @section two columns', { '@section': s + 1 }),
              ),
        );
        actions.append(
          button(
            Drupal.t('Remove'),
            'button--danger graph-layout__remove-section',
            () => {
              sections.splice(s, 1);
              update(Drupal.t('Removed section @section.', { '@section': s + 1 }), '.graph-layout__add-section');
            },
            Drupal.t('Remove section @section', { '@section': s + 1 }),
          ),
        );
        bar.append(actions);
        item.dataset.section = String(s);

        const row = element('div', `graph-layout__columns graph-layout__columns--${columns.length}`);
        columns.forEach((_, c) => {
          row.append(column(s, c, placed));
        });
        item.append(bar, row);
        return item;
      };

      render = () => {
        sortables.forEach((sortable) => {
          sortable.destroy();
        });
        sortables = [];
        editor.replaceChildren();
        const placed = new Set(sections.flat(2));

        const palette = element('div', 'graph-layout__palette');
        palette.append(
          element(
            'p',
            'graph-layout__palette-title',
            Drupal.t('Drag a block into a column, or back here to take the block out of the layout.'),
          ),
        );
        const blocks = element('ul', 'graph-layout__blocks graph-layout__blocks--palette');
        blocks.setAttribute('aria-label', Drupal.t('Blocks'));
        Object.keys(labels).forEach((block) => {
          const item = blockItem(block);
          if (placed.has(block)) {
            item.classList.add('is-placed');
            item.title = Drupal.t('In the layout');
            item.append(element('span', 'visually-hidden', Drupal.t('(in the layout)')));
          }
          blocks.append(item);
        });
        palette.append(blocks);
        sortables.push(
          Sortable.create(blocks, {
            group: { name: group, pull: 'clone', put: true },
            sort: false,
            draggable: '.graph-layout__block:not(.is-placed)',
            // Dropping a block here removes it from the layout.
            onAdd: (event) => event.item.remove(),
            onEnd: sync,
          }),
        );

        const list = element('ol', 'graph-layout__sections');
        list.setAttribute('aria-label', Drupal.t('Sections'));
        sections.forEach((_, s) => {
          list.append(section(s, placed));
        });
        sortables.push(
          Sortable.create(list, {
            handle: '.graph-layout__handle',
            draggable: '.graph-layout__section',
            animation: 150,
            onEnd: sync,
          }),
        );

        const add = element('div', 'graph-layout__add-sections');
        add.append(
          button(Drupal.t('Add a section of one column'), 'graph-layout__add-section', () => {
            sections.push([[]]);
            update(
              Drupal.t('Added section @section, of one column.', { '@section': sections.length }),
              `[data-add="${sections.length - 1}-0"]`,
              `[data-section="${sections.length - 1}"] .graph-layout__button`,
            );
          }),
          button(Drupal.t('Add a section of two columns'), 'graph-layout__add-section-two', () => {
            sections.push([[], []]);
            update(
              Drupal.t('Added section @section, of two columns.', { '@section': sections.length }),
              `[data-add="${sections.length - 1}-0"]`,
              `[data-section="${sections.length - 1}"] .graph-layout__button`,
            );
          }),
        );

        editor.append(palette, list);
        if (sections.length === 0) {
          editor.append(
            element(
              'p',
              'graph-layout__empty',
              Drupal.t('No sections: the Graph tab shows nothing but its tabs. Add a section.'),
            ),
          );
        }
        editor.append(add);
      };

      render();
    });
  },
};
