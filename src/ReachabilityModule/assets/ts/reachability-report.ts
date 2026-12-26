/**
 * @file
 * The panels of each URL of a report table, in a row under the row of the URL: the history of the URL, opened by the
 * status and the time of the last fetch, and what uses the URL, opened by the count (UrlReportTable::panels()).
 *
 * With a mouse, hovering the cell of a button shows its panel over the rows below, so nothing moves, and the panel
 * hides when the pointer leaves the cell and the panel. Clicking the button pins the panel: the panel is then part of
 * the table and pushes the rows below down, until a button of the panel is clicked again. Without a mouse, such as on
 * a phone, the button alone opens and closes the panel. One panel of a URL is pinned at a time, and a panel shown on
 * hover is over the pinned panel.
 *
 * A panel can have more than one button. Each button of a panel shows the same state (aria-expanded).
 *
 * The first time a panel opens, the panel is filled with the skeleton of the panel, from a template of the page. The
 * skeleton has the layout of the panel, with a placeholder in place of each value. htmx then loads the panel and morphs
 * the skeleton into the response, so the panel keeps its size.
 *
 * The file also sets how the browser history works after the filter form loads a filtered page.
 */

/**
 * A list of the filter form loads the filtered page with htmx, which adds the page to the browser history. Going
 * back or forward loads the page, because the scripts of a page that htmx swaps back in would run a second time.
 * The history setting is of htmx 4, and the other settings are of htmx 2.
 */
Drupal.behaviors.reachabilityFilter = {
  attach(context) {
    if (window.htmx && once('reachability-filter', '.reachability-report-filter', context).length) {
      Object.assign(window.htmx.config, { history: 'reload', historyCacheSize: 0, refreshOnHistoryMiss: true });
    }
  },
};

/**
 * How long the panel stays after the pointer leaves, in milliseconds, so the pointer can cross from the cell to the
 * panel.
 */
const HIDE_DELAY = 150;

Drupal.behaviors.reachabilityPanel = {
  attach(context) {
    once('reachability-panel', '.reachability-panel', context).forEach((panel) => {
      const row = panel.closest('tr');
      const urlRow = row?.previousElementSibling;
      const toggles = [...(urlRow?.querySelectorAll<HTMLElement>('[data-reachability-panel-toggle]') ?? [])].filter(
        (toggle) => toggle.getAttribute('aria-controls') === panel.id,
      );
      // A row with toggles is the row of a URL, so the check of the row of the URL changes nothing.
      if (!row || !urlRow || !toggles.length) {
        return;
      }

      let timer: ReturnType<typeof setTimeout> | undefined;
      const fill = () => {
        // The server sets the id of the template on each panel, and the element with the id is a template.
        const id = panel.dataset.reachabilityPanelTemplate as string;
        const template = document.getElementById(id) as HTMLTemplateElement | null;
        if (!template) {
          return;
        }
        const skeleton = template.content.cloneNode(true) as DocumentFragment;
        // The skeleton table has one row. The panel has the number of rows that the report expects.
        const rows = Number(panel.dataset.reachabilityPanelRows);
        const row = skeleton.querySelector('tbody > tr');
        if (row && rows > 1) {
          (row.parentNode as ParentNode).replaceChildren(...Array.from({ length: rows }, () => row.cloneNode(true)));
        }
        panel.replaceChildren(skeleton);
      };
      const load = () => {
        if (panel.dataset.loaded) {
          return;
        }
        panel.dataset.loaded = 'true';
        fill();
        panel.dispatchEvent(new CustomEvent('reachability-panel-load'));
      };
      // Shows the panel on hover of the cell of a button, or hides the panel when the button is null.
      const preview = (button: HTMLElement | null) => {
        clearTimeout(timer);
        panel.classList.toggle('is-preview', button !== null);
        toggles.forEach((toggle) => {
          toggle.classList.toggle('is-preview', toggle === button);
        });
        if (button) {
          load();
        }
      };
      const hide = (event: PointerEvent) => {
        if (event.pointerType === 'mouse') {
          clearTimeout(timer);
          timer = setTimeout(() => preview(null), HIDE_DELAY);
        }
      };
      const pin = (pinned: boolean) => {
        toggles.forEach((toggle) => {
          toggle.setAttribute('aria-expanded', String(pinned));
        });
        panel.classList.toggle('is-pinned', pinned);
        row.classList.toggle('is-pinned', pinned);
        if (pinned) {
          load();
        }
      };

      toggles.forEach((toggle) => {
        const cell = toggle.closest('td');
        cell?.addEventListener('pointerenter', (event) => {
          if (event.pointerType === 'mouse') {
            preview(toggle);
          }
        });
        cell?.addEventListener('pointerleave', hide);

        toggle.addEventListener('click', () => {
          const pinned = toggle.getAttribute('aria-expanded') !== 'true';
          // One panel of a URL is pinned at a time: pinning a panel unpins the other. The other still shows on hover.
          // A click on one button of the other panel unpins that panel, and updates its other buttons, so the
          // state is read again for each button.
          if (pinned) {
            urlRow.querySelectorAll<HTMLElement>('[data-reachability-panel-toggle]').forEach((other) => {
              if (other.getAttribute('aria-controls') !== panel.id && other.getAttribute('aria-expanded') === 'true') {
                other.click();
              }
            });
          }
          pin(pinned);
        });
      });

      // The pointer can cross from the cell to the panel, and the panel stays.
      panel.addEventListener('pointerenter', (event) => {
        if (event.pointerType === 'mouse') {
          clearTimeout(timer);
        }
      });
      panel.addEventListener('pointerleave', hide);

      panel.addEventListener('htmx:responseError', () => {
        panel.textContent = Drupal.t('The panel could not be loaded.');
      });
    });
  },
};
