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

    // Whether one product has all of the options, each {attribute, option}.
    function together(products, ones) {
        return products.some(function (product) {
            return ones.every(function (one) { return has(product, one.attribute, one.option); });
        });
    }

    /**
     * The options chosen before one that it does not exist with: the first one
     * no product has beside it, or all of them where only together they leave none.
     *
     * @param {Object} one      {attribute, option}
     * @param {Array}  before   the options chosen in the attributes before its own
     * @param {Array}  products each with attributes: [{id, option_id}]
     * @return {String} the labels, '' where a product has it with them
     */
    function against(one, before, products) {
        if (!before.length || together(products, before.concat(one))) {
            return '';
        }

        var alone = before.filter(function (other) { return !together(products, [other, one]); });

        return (alone.length ? [alone[0]] : before).map(function (other) { return other.option.label; }).join(', ');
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
                free(made.attribute, made.attribute.options[made.items.indexOf(item)]);
                put(made.select, id);
                $(made.select).trigger('change');
            }
        }

        // The drop-down holds only what exists with every other choice, the
        // later ones too, so the value may have to be added to it. The change
        // that follows fills it anew.
        function put(field, id) {
            if (field.options && !Array.prototype.some.call(field.options, function (option) { return option.value === id; })) {
                field.add(new Option('', id));
            }

            field.value = id;
        }

        function field_of(attribute) {
            return document.querySelector('[name="attribute_' + attribute.id + '"]');
        }

        // What is chosen in the shown attributes, up to one of them.
        function chosen_before(attribute) {
            var chosen = [];

            properties.attributes.slice(0, properties.attributes.indexOf(attribute)).forEach(function (other) {
                var field = field_of(other);
                var option = (field && other.enabled !== false) ? find(other.options, field.value) : null;

                if (option) {
                    chosen.push({ attribute: other, option: option });
                }
            });

            return chosen;
        }

        // An option is held against the choices before it alone, so a later
        // choice that does not exist with it gives way.
        function free(attribute, option) {
            var kept = chosen_before(attribute).concat({ attribute: attribute, option: option });

            properties.attributes.slice(properties.attributes.indexOf(attribute) + 1).forEach(function (later) {
                var field = field_of(later);
                var own = (field && later.enabled !== false) ? find(later.options, field.value) : null;

                if (!own) {
                    return;
                }

                if (together(properties.products, kept.concat({ attribute: later, option: own }))) {
                    kept.push({ attribute: later, option: own });
                } else {
                    put(field, '');
                }
            });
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
            rows.forEach(function (made) {
                var value = made.select.value;
                var picked = find(made.attribute.options, value);
                var before = chosen_before(made.attribute);
                var stop = null;

                made.attribute.options.forEach(function (option, index) {
                    var item = made.items[index];
                    var other = against({ attribute: made.attribute, option: option }, before, properties.products);
                    var exists = !other;
                    var on = String(option.id) === value;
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
