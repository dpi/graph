/**
 * @file
 * The panels of each URL of a report table, in a row under the row of the URL: the history of the URL, opened by the
 * time of the last fetch, and what uses the URL, opened by the count (UrlReportTable::panels()).
 *
 * With a mouse, hovering the cell of a button shows its panel over the rows below, so nothing moves, and the panel
 * hides when the pointer leaves the cell and the panel. Clicking the button pins the panel: the panel is then part of
 * the table and pushes the rows below down, until the button is clicked again. Without a mouse, such as on a phone,
 * the button alone opens and closes the panel. One panel of a URL is pinned at a time, and a panel shown on hover is
 * over the pinned panel.
 *
 * The first time a panel opens, the panel is filled with the skeleton of the panel, from a template of the page. The
 * skeleton has the layout of the panel, with a placeholder in place of each value. htmx then loads the panel and morphs
 * the skeleton into the response, so the panel keeps its size.
 */

((Drupal, once) => {
  /**
   * How long the panel stays after the pointer leaves, in milliseconds, so the pointer can cross from the cell to the
   * panel.
   */
  const HIDE_DELAY = 150;

  Drupal.behaviors.reachabilityPanel = {
    attach(context) {
      once('reachability-panel', '[data-reachability-panel-toggle]', context).forEach((toggle) => {
        const panel = document.getElementById(toggle.getAttribute('aria-controls'));
        const row = panel?.closest('tr');
        const cell = toggle.closest('td');
        if (!panel || !row || !cell) {
          return;
        }

        let timer;
        const fill = () => {
          const template = document.getElementById(panel.dataset.reachabilityPanelTemplate);
          if (!template) {
            return;
          }
          const skeleton = template.content.cloneNode(true);
          // The skeleton table has one row. The panel has the number of rows that the report expects.
          const rows = Number(panel.dataset.reachabilityPanelRows);
          const row = skeleton.querySelector('tbody > tr');
          if (row && rows > 1) {
            row.parentNode.replaceChildren(...Array.from({ length: rows }, () => row.cloneNode(true)));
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
        const preview = (shown) => {
          clearTimeout(timer);
          panel.classList.toggle('is-preview', shown);
          toggle.classList.toggle('is-preview', shown);
          if (shown) {
            load();
          }
        };

        [cell, panel].forEach((element) => {
          element.addEventListener('pointerenter', (event) => {
            if (event.pointerType === 'mouse') {
              preview(true);
            }
          });
          element.addEventListener('pointerleave', (event) => {
            if (event.pointerType === 'mouse') {
              clearTimeout(timer);
              timer = setTimeout(() => preview(false), HIDE_DELAY);
            }
          });
        });

        toggle.addEventListener('click', () => {
          const pinned = toggle.getAttribute('aria-expanded') !== 'true';
          // One panel of a URL is pinned at a time: pinning a panel unpins the other. The other still shows on hover.
          if (pinned) {
            cell.closest('tr').querySelectorAll('[data-reachability-panel-toggle][aria-expanded="true"]').forEach((other) => other.click());
          }
          toggle.setAttribute('aria-expanded', String(pinned));
          panel.classList.toggle('is-pinned', pinned);
          row.classList.toggle('is-pinned', pinned);
          if (pinned) {
            load();
          }
        });

        panel.addEventListener('htmx:responseError', () => {
          panel.textContent = Drupal.t('The panel could not be loaded.');
        });
      });
    },
  };
})(Drupal, once);
