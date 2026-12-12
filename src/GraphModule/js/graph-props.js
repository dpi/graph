/**
 * @file
 * A field of node properties (GraphProps): the field's text, pairs separated by commas (`bundle: article, published:
 * true`), shown as a tag per pair by Tom Select, which writes the tags back to the field as the same text.
 *
 * The user types a pair, `bundle: article` or `bundle:article`, and Enter or a comma adds the pair as typed. Tab, as
 * Enter, chooses the active suggestion, or adds the pair typed when no suggestion is active. As the user
 * types, the field asks the suggestions endpoint (data-graph-props-suggestions, PropsSuggestions) for what fits the
 * text, in three groups: a property fills in the property and a colon, and suggests the property's values; a facet adds
 * every pair of the facet's selector; a value adds the value's pair. The endpoint picks the suggestions, so the field
 * shows each suggestion the endpoint returns, without matching the text again.
 *
 * Each string is written out in full where the string is translated, by Drupal.t, for the locale module to find.
 */

((Drupal, once) => {
  /**
   * Whether text is a pair: a property, a colon and a value, with no comma outside a quoted value. The server checks
   * the property and the value (GraphProps::pair()).
   */
  const isPair = (text) => {
    const colon = text.indexOf(':');
    if (colon < 1 || text.slice(0, colon).trim() === '') {
      return false;
    }
    const value = text.slice(colon + 1).trim();
    return value !== '' && (/^['"]/.test(value) || !value.includes(','));
  };

  /**
   * A pair as the field writes a pair: the property, a colon and a space, and the value.
   */
  const normalise = (text) => {
    const colon = text.indexOf(':');
    return `${text.slice(0, colon).trim()}: ${text.slice(colon + 1).trim()}`;
  };

  Drupal.behaviors.graphProps = {
    attach(context) {
      once('graph-props', 'input.graph-props', context).forEach((input) => {
        const endpoint = new URL(input.dataset.graphPropsSuggestions, window.location.origin);
        // The suggestions for each text asked for: Tom Select forgets its options on each load (clearOptions()), so the
        // dropdown shows only the suggestions for the text typed.
        const cache = new Map();

        const select = new window.TomSelect(input, {
          dataAttr: 'data-graph-props',
          // The body's, so a parent that clips what overflows, such as Gin's scroll wrapper of a table, does not clip
          // the dropdown. The dropdown's class styles the dropdown (graph-props.css).
          dropdownParent: 'body',
          dropdownClass: 'ts-dropdown graph-props-dropdown',
          delimiter: ',',
          create: (text) => {
            const pair = normalise(text);
            return { value: pair, text: pair };
          },
          createFilter: isPair,
          clearAfterSelect: true,
          selectOnTab: true,
          preload: 'focus',
          shouldLoad: () => true,
          loadThrottle: 150,
          maxOptions: null,
          // A disabled or read-only field's tags cannot be removed, so the tags have no remove button.
          plugins: input.disabled || input.readOnly ? [] : { remove_button: { title: Drupal.t('Remove') } },
          optgroupField: 'group',
          lockOptgroupOrder: true,
          optgroups: [
            { value: 'properties', label: Drupal.t('Properties') },
            { value: 'facets', label: Drupal.t('Facets') },
            { value: 'values', label: Drupal.t('Values') },
          ],
          score: () => () => 1,
          load(query, callback) {
            const show = (options) => {
              this.clearOptions();
              callback(options);
            };
            if (cache.has(query)) {
              show(cache.get(query));
              return;
            }
            endpoint.searchParams.set('q', query);
            fetch(endpoint, { headers: { Accept: 'application/json' } })
              .then((response) => (response.ok ? response.json() : Promise.reject(response)))
              .then(({ options }) => {
                cache.set(query, options);
                // A response to text the user has since changed is kept for that text, and not shown.
                if (this.inputValue() === query) {
                  show(options);
                }
                else {
                  callback();
                }
              })
              .catch(() => callback());
          },
          render: {
            option: (data, escape) => {
              const description = data.description ? `<small class="graph-props__description">${escape(data.description)}</small>` : '';
              const text = data.group === 'properties' ? `${data.text}:` : data.text;
              return `<div class="graph-props__option"><span>${escape(text)}</span>${description}</div>`;
            },
            item: (data, escape) => `<div>${escape(data.text)}</div>`,
            option_create: (data) => `<div class="create">${Drupal.t('Add <strong>@pair</strong>', { '@pair': normalise(data.input) })}</div>`,
            no_results: () => `<div class="no-results">${Drupal.t('No suggestions')}</div>`,
          },
        });

        // A property fills in the property and a colon, and asks for the property's values; a facet adds the facet's
        // pairs. A value, or a pair typed, is added as Tom Select adds any option.
        const onOptionSelect = select.onOptionSelect.bind(select);
        select.hook('instead', 'onOptionSelect', (event, option) => {
          const data = select.options[option.dataset.value];
          if (data?.group === 'properties') {
            event.preventDefault();
            select.control_input.value = `${data.property}: `;
            select.control_input.dispatchEvent(new Event('input'));
            select.control_input.focus();
            return;
          }
          if (data?.group === 'facets') {
            event.preventDefault();
            select.setTextboxValue();
            data.pairs.forEach((pair) => {
              if (!select.options[pair]) {
                select.addOption({ value: pair, text: pair });
              }
              select.addItem(pair);
            });
            select.load('');
            return;
          }
          onOptionSelect(event, option);
        });
      });
    },
  };
})(Drupal, once);
