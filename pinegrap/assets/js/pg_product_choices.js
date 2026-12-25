/**
 * Pinegrap - Enterprise Website Platform
 *
 * The options of the classic product page drawn by their attribute's kind: a
 * color as a dot, a swatch as a small picture, the rest as buttons, over the
 * drop-down of the attribute's row. The drop-down stays the field that is
 * posted and the one software.init_product_attributes() reads and fills with
 * the options that exist with what is chosen; this script shows its state. A
 * row without a drop-down (a layout file with buttons of its own) is left
 * alone. Loaded only where an attribute of the page has such a kind.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    function find(options, id) {
        return options.filter(function (option) { return String(option.id) === String(id); })[0] || null;
    }

    // Whether a product has an option, as software.init_product_attributes()
    // reads it: a "no value" option is also had by a product without the attribute.
    function has(product, attribute, option) {
        var own = product.attributes.filter(function (row) { return String(row.id) === String(attribute.id); });

        return own.some(function (row) { return String(row.option_id) === String(option.id); })
            || (!own.length && String(option.no_value) === '1');
    }

    /**
     * The chosen options an option does not exist with: the first one no
     * product has beside it, or all of them where only together they leave none.
     *
     * @param {Object} attribute the option's
     * @param {Object} option
     * @param {Array}  chosen    [{attribute, option}] of the shown attributes
     * @param {Array}  products  each with attributes: [{id, option_id}]
     * @return {String} the labels, '' where nothing else is chosen
     */
    function against(attribute, option, chosen, products) {
        var others = chosen.filter(function (one) { return one.attribute !== attribute; });
        var alone = others.filter(function (one) {
            return !products.some(function (product) {
                return has(product, attribute, option) && has(product, one.attribute, one.option);
            });
        });

        return (alone.length ? [alone[0]] : others).map(function (one) { return one.option.label; }).join(', ');
    }

    /**
     * Draws the rows and follows the choice.
     *
     * @param {Object} properties what software.init_product_attributes() takes; an
     *                            attribute drawn here has drawn: true and its options look, the
     *                            option's markup
     * @param {String} missing    "Not available with {option}"
     * @return {Object} the same properties
     */
    function start(properties, missing) {
        var $ = window.software_$;
        var rows = [];

        properties.attributes.forEach(function (attribute) {
            var select = attribute.drawn ? document.querySelector('.attribute_' + attribute.id + ' select') : null;

            if (select) {
                rows.push(row(attribute, select));
            }
        });

        // init_product_attributes() says it at the end of each update, the first one too.
        if (rows.length) {
            $('body').on('attribute_update', show);
        }

        return properties;

        function row(attribute, select) {
            var box = document.querySelector('.attribute_' + attribute.id);
            var title = box.querySelector('label') || box.querySelector('strong');
            var arrow = select.closest('.select-option');
            var group = document.createElement('span');
            var said = document.createElement('span');
            var made = { attribute: attribute, select: select, said: said, items: [] };

            group.className = 'pg-choices';
            group.setAttribute('role', 'radiogroup');
            group.setAttribute('aria-label', attribute.label);

            attribute.options.forEach(function (option) {
                var item = document.createElement('span');

                item.className = 'pg-choice';
                item.setAttribute('role', 'radio');
                item.innerHTML = option.look;
                item.addEventListener('click', function () { choose(made, item); });
                group.appendChild(item);
                made.items.push(item);
            });

            group.addEventListener('keydown', function (event) { key(made, event); });

            // The chosen option beside the title, read out when it changes.
            said.className = 'pg-choice-said';
            said.setAttribute('role', 'status');

            if (title) {
                var words = title.lastChild;

                // A label may be saved with a colon of its own.
                if (words && words.nodeType === 3) {
                    words.textContent = words.textContent.replace(/[\s:]+$/, '');
                }

                title.appendChild(said);
            }

            (arrow || select).style.display = 'none';
            (arrow || select).parentNode.insertBefore(group, arrow || select);

            return made;
        }

        function choose(made, item) {
            var id = String(made.attribute.options[made.items.indexOf(item)].id);

            if (item.getAttribute('aria-disabled') === 'true') {
                return;
            }

            item.focus();

            if (made.select.value !== id) {
                made.select.value = id;
                $(made.select).trigger('change');
            }
        }

        // The arrows go round the options that can be chosen and choose; Space chooses.
        function key(made, event) {
            var step = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[event.key];
            var open = made.items.filter(function (item) { return item.getAttribute('aria-disabled') !== 'true'; });
            var at = open.indexOf(document.activeElement);

            if (event.ctrlKey || event.altKey || event.metaKey || at < 0 || (!step && event.key !== ' ')) {
                return;
            }

            event.preventDefault();
            choose(made, open[(at + (step || 0) + open.length) % open.length]);
        }

        function show() {
            var chosen = [];

            properties.attributes.forEach(function (attribute) {
                var field = document.querySelector('[name="attribute_' + attribute.id + '"]');
                var option = (field && attribute.enabled !== false) ? find(attribute.options, field.value) : null;

                if (option) {
                    chosen.push({ attribute: attribute, option: option });
                }
            });

            rows.forEach(function (made) {
                var value = made.select.value;
                var picked = find(made.attribute.options, value);
                var there = Array.prototype.map.call(made.select.options, function (option) { return option.value; });
                var stop = null;

                made.attribute.options.forEach(function (option, index) {
                    var item = made.items[index];
                    var exists = there.indexOf(String(option.id)) >= 0;
                    var on = exists && (String(option.id) === value);
                    var other = exists ? '' : against(made.attribute, option, chosen, properties.products);
                    var note = other ? missing.split('{option}').join(other) : '';

                    item.setAttribute('aria-checked', on ? 'true' : 'false');
                    item.setAttribute('aria-disabled', exists ? 'false' : 'true');
                    item.setAttribute('aria-label', option.label + (note ? ', ' + note : ''));
                    item.title = note || option.label;
                    item.tabIndex = -1;

                    if (on || (exists && !stop)) {
                        stop = item;
                    }
                });

                if (stop) {
                    stop.tabIndex = 0;
                }

                var text = picked ? ': ' + picked.label : '';

                if (made.said.textContent !== text) {
                    made.said.textContent = text;
                }
            });
        }
    }

    window.pg_product_choices = start;
}());
