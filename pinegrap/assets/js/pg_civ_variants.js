/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/*
 * pg_civ_variants.js
 *
 * Client-side variant chooser for the catalog_item_view widget when the
 * URL slug points at a display_type='select' product_group.
 *
 * Wires:
 *   • <select.pg-civ-variant-attr> elements (one per shared attribute)
 *   • [data-pg-bind="prop:field;..."] elements (every node the designer
 *     bound to a product field — title, price, image, brand, …)
 *   • The wrapping <form data-pg-civ-form> (product_id hidden input)
 *   • The carousel inside the widget (refreshed when image gallery changes)
 *   • The Add to Cart button (disabled until a complete variant is picked)
 *
 * Data flow:
 *   1. PHP emits one or more `window.pgCivVariants.push({...})` blobs
 *      (one per catalog_item_view widget on the page — usually exactly one).
 *   2. On DOMContentLoaded we walk each blob, find the picker DOM, and
 *      attach change listeners.
 *      Options no product has with those chosen before them are closed:
 *      struck through, disabled, their name saying why (closeOptions()).
 *   3. When the visitor picks a complete combination → `applyVariant()`:
 *        - Find the matching product from preloaded data (instant).
 *        - Update every [data-pg-bind] element using the bound field map,
 *          as text unless the key holds markup (HTML_FIELDS); a text goes
 *          into the run of words the design's markup wraps (textSlot()).
 *        - Refresh the carousel: rebuild slides + thumbs from new gallery.
 *        - Update product_id hidden input on the wrapping form.
 *        - Give the quantity box the variant's own limit.
 *        - Dispatch `pg-civ-product-change` on the form (detail.productId),
 *          which the favourite heart follows (pg_wishlist.js).
 *        - Say the product now shown in a role="status" region (its name,
 *          the price to pay, "Out of stock").
 *        - Enable the Add to Cart button.
 *        - Fire a background API call to refresh stock + computed fields.
 *
 * SSR-safe: page works without JS — backend renders the FIRST product in
 * the group as the default. The variant chooser is purely an enhancement
 * that lets the visitor swap to a different product without a page reload.
 */
(function () {
    'use strict';

    // Wait for the queued blobs (PHP pushes via inline scripts above us).
    function init() {
        if (!window.pgCivVariants || !window.pgCivVariants.length) return;
        window.pgCivVariants.forEach(function (data) {
            try { wireVariantChooser(data); } catch (e) { /* swallow per-instance */ }
        });
    }

    /**
     * Wire one variant-chooser instance.
     * @param {Object} data — the JSON payload PHP pushed:
     *   { group_id, group_name, attrs: {aid: {label, options: {oid: label}}},
     *     products: [{id, name, ..., attrs: {aid: oid}, gallery: [url]}],
     *     currency_symbol, api_url }
     */
    function wireVariantChooser(data) {
        if (!data || !data.products || !data.attrs) return;

        // Visitor-facing text comes with the payload (labels, built through
        // lang() on the server); the English text is the fallback.
        function label(key, fallback) {
            return (data.labels && data.labels[key]) ? String(data.labels[key]) : fallback;
        }

        // The stock note of product `p` as its page is drawn: its own
        // message (markup), else "Out of stock" for one that cannot be
        // bought for want of stock.
        function stockNote(p, message) {
            var note = String(message || '');
            if (note.replace(/<[^>]*>|&nbsp;|\s/g, '') !== '' || String(p.out_of_stock) !== '1') return note;
            return label('out_of_stock', 'Out of stock').replace(/&/g, '&amp;').replace(/</g, '&lt;');
        }
        data.products.forEach(function (p) {
            p.out_of_stock_message = stockNote(p, p.out_of_stock_message);
        });

        // The address the refreshes post to, carrying the language a page
        // drawn in another language says it is in (<html data-pg-lang>), as
        // frontend.js adds it to the software's jQuery requests: api.php
        // then answers the product's texts in that language instead of
        // writing the source language over the translated page.
        function apiUrl() {
            var url = String(data.api_url || '');
            var lang = document.documentElement.getAttribute('data-pg-lang');
            if (!url || !lang || /[?&]pg_lang=/.test(url)) return url;
            return url + ((url.indexOf('?') === -1) ? '?' : '&') + 'pg_lang=' + encodeURIComponent(lang);
        }

        // Find any variant-attribute select on the page belonging to this
        // group's attributes. Two layouts emit such elements:
        //   • Legacy `.pg-civ-variant-picker` (auto-injected single block)
        //   • New `variant_attr` content type (one wrap per attribute)
        // The JS doesn't care which one — it just needs ONE select per
        // attribute and the wrapping form. We anchor on the first
        // `.pg-civ-variant-attr` in the document and walk up to its form.
        var anchor = document.querySelector(
            '.pg-civ-variant-picker[data-pg-civ-group-id="' + data.group_id + '"]'
        ) || document.querySelector('.pg-civ-variant-attr[data-pg-civ-attr]');
        if (!anchor) return;

        // The wrapping form (catalog_item_view auto-wraps everything).
        // We look up by walking ancestors so the controls can sit anywhere
        // inside the widget tree without needing a known parent.
        var form = anchor.closest('form[data-pg-civ-form]') || anchor.closest('form');

        // The region that says the variant picked: it stands empty before
        // the first pick, since a region added with its words in it is not
        // read out by every screen reader.
        var said = null;
        var status = null;
        if (form) {
            status = document.createElement('div');
            status.className = 'visually-hidden';
            status.setAttribute('role', 'status');
            form.appendChild(status);
        }

        // Says product `p`: the name the store shows, the price to pay and,
        // when it cannot be bought for want of stock, that. Null empties
        // the region.
        function sayVariant(p, soldOut) {
            said = p;
            if (!status) return;
            var words = p ? [
                p.short_description || p.name,
                p.price_text,
                soldOut ? label('out_of_stock', 'Out of stock') : ''
            ].filter(Boolean).join(', ') : '';
            // The same words are not written again: that would repeat them.
            if (status.textContent !== words) status.textContent = words;
        }

        // Disable Add to Cart until a complete variant is picked. We mark
        // EVERY add_to_cart-bound submit button (the designer may have
        // multiple — e.g. one in the toolbar, one in a sticky footer).
        // Only buttons that submit this form: the "Notify me" button sits
        // inside it in the page but belongs to the back-in-stock request
        // form (form="pg-stock-notify-…"), and must stay usable exactly
        // when the variant is out of stock.
        var addBtns = form ? Array.prototype.filter.call(form.querySelectorAll('button[type="submit"]'), function (b) {
            return b.form === form;
        }) : [];
        addBtns.forEach(function (b) {
            // Only disable submits that look like add-to-cart (the form's
            // PRIMARY action). If the designer added unrelated submits we'd
            // be over-eager — but in practice the auto-wrapped form has
            // exactly one submit (Add to Cart).
            b.setAttribute('data-pg-civ-orig-disabled', b.disabled ? '1' : '0');
            b.disabled = true;
            b.classList.add('pg-civ-awaiting-variant');
        });

        // Track the visitor's current selection. attribute_id → option_id.
        // Pre-fill from data.default_selection so the picker reflects the
        // currently-displayed product (the URL-resolved one). When the URL
        // pointed at /urun/Mocha-Office-Chair, default_selection is
        // {color_attr_id: mocha_option_id} → JS pre-selects Mocha + enables
        // Add to Cart. Visitor still sees ALL options and can switch.
        var selection = {};

        // Id of the product currently on screen. Background API responses
        // (stock refresh, cross-sell) are dropped when they belong to a
        // variant the visitor has already switched away from — otherwise a
        // slow response for an earlier pick would overwrite the name, price
        // and stock state of the variant now shown.
        var currentPid = data.default_product_id ? String(data.default_product_id) : '';
        // Id of the product the options chosen now name, '' while they name
        // none (one left empty, or a combination that does not exist). The
        // page still shows the variant before then, so a stock answer for it
        // may refresh its fields, but not open Add to Cart again.
        var chosenPid = '';
        // The stock requests sent; only the newest one's answer is read.
        var refreshes = 0;
        var defaults = (data.default_selection && typeof data.default_selection === 'object') ? data.default_selection : {};

        // The variant the page was drawn with: until the script first
        // writes a bound element, it shows this variant's value.
        var drawnProduct = null;
        data.products.forEach(function (p) {
            if (String(p.id) === currentPid) drawnProduct = p;
        });
        // A price the API answered, but for a donation whose amount the
        // visitor types: that one keeps its row's, which holds no amount.
        function keptPrice(id, field, value) {
            if (['price_formatted', 'price_range', 'price_block_html'].indexOf(field) === -1) return value;
            data.products.forEach(function (row) {
                if (String(row.id) === String(id) && String(row.amount_asked) === '1') value = row[field];
            });
            return value;
        }
        function drawnValue(field) {
            if (!drawnProduct || !(field in drawnProduct)) return undefined;
            var v = drawnProduct[field];
            return (v === null || v === undefined) ? '' : String(v);
        }
        Object.keys(data.attrs).forEach(function (aid) {
            selection[aid] = defaults[aid] ? String(defaults[aid]) : '';
        });

        // Wire each <select.pg-civ-variant-attr>. Also apply defaults to
        // the actual <select> elements so the visitor sees the matching
        // option already chosen on first paint.
        //
        // For the new variant_attr render styles (radio / btn-group / etc.),
        // the visible inputs are radios/checkboxes paired with a hidden
        // mirror <select.pg-civ-variant-attr.d-none>. We listen to BOTH
        // the mirror selects (for the legacy designer-placed picker) AND
        // the visible radios — radios update the mirror select's value
        // before triggering the standard `change` flow.
        //
        // We also scope the search to the form (not just the picker block)
        // because variant_attr templates can be placed ANYWHERE in the
        // designer's tree — including outside the auto-injected picker.
        var scopeForm = form || document;
        var selects = scopeForm.querySelectorAll('.pg-civ-variant-attr');
        selects.forEach(function (sel) {
            var aid = sel.getAttribute('data-pg-civ-attr');
            if (selection[aid]) {
                sel.value = selection[aid];
            }
            sel.addEventListener('change', function () {
                var attrId = sel.getAttribute('data-pg-civ-attr');
                selection[attrId] = sel.value;
                showChoice(attrId, sel.value);
                onSelectionChanged();
            });
        });

        // The attributes in the order the page draws them; the data's keys
        // are ids, which a browser sorts by number.
        var drawnOrder = [];
        Array.prototype.map.call(selects, function (s) {
            return String(s.getAttribute('data-pg-civ-attr'));
        }).concat(Object.keys(data.attrs)).forEach(function (aid) {
            if (data.attrs[aid] && drawnOrder.indexOf(aid) === -1) drawnOrder.push(aid);
        });

        function optionName(aid, oid) {
            var options = (data.attrs[aid] && data.attrs[aid].options) || {};
            return (oid && options[oid] !== undefined) ? String(options[oid]) : '';
        }

        // Whether some product has every one of `pairs` ([attribute, option]).
        function someHas(pairs) {
            return data.products.some(function (p) {
                return pairs.every(function (pair) {
                    return !!p.attrs && String(p.attrs[pair[0]]) === String(pair[1]);
                });
            });
        }

        // Closes the options no product has with the options chosen in the
        // attributes before their own, and opens the others. Only those
        // before count: held against all of them, a color that comes in one
        // size would keep the visitor from ever choosing another color. A
        // choice that no longer fits stays chosen, closed, and is left out
        // when the attributes after it are held.
        function closeOptions() {
            var held = [];
            drawnOrder.forEach(function (aid) {
                var chosenFits = true;
                Object.keys(data.attrs[aid].options || {}).forEach(function (oid) {
                    var pair = [aid, oid];
                    var why = '';
                    if (held.length && !someHas(held.concat([pair]))) {
                        // One choice that rules it out by itself is named,
                        // else all of them together.
                        var alone = held.filter(function (h) { return !someHas([h, pair]); });
                        var names = (alone.length ? [alone[0]] : held).map(function (h) { return optionName(h[0], h[1]); });
                        why = label('not_available_with', 'Not available with {option}').replace('{option}', function () { return names.join(', '); });
                        if (selection[aid] === oid) chosenFits = false;
                    }
                    closeOption(aid, oid, why);
                });
                if (selection[aid] && chosenFits) held.push([aid, selection[aid]]);
            });
        }

        // Closes option `oid` of attribute `aid` wherever the design draws
        // it, `why` said after its name; '' opens it.
        function closeOption(aid, oid, why) {
            scopeForm.querySelectorAll('.pg-civ-variant-attr-radio[data-pg-civ-attr-mirror="' + aid + '"]').forEach(function (r) {
                if (r.value !== oid || (!why && !r.disabled)) return;
                r.disabled = !!why;
                var lbl = scopeForm.querySelector('label[for="' + r.id + '"]');
                if (!lbl) return;
                var byKind = lbl.classList.contains('pg-attr-option');
                lbl.classList.toggle('pg-attr-closed', !!why);
                // The other styles have no rule for the class.
                if (!byKind) lbl.style.textDecoration = why ? 'line-through' : '';
                var note = lbl.querySelector('.pg-attr-why');
                if (!note && why) {
                    note = document.createElement('span');
                    note.className = byKind ? 'pg-attr-why' : 'pg-attr-why visually-hidden';
                    lbl.appendChild(note);
                }
                if (note) note.textContent = why ? ' (' + why + ')' : '';
                if (why) lbl.title = optionName(aid, oid) + ' (' + why + ')';
                else if (lbl.querySelector('.pg-attr-mark')) lbl.title = optionName(aid, oid);
                else lbl.removeAttribute('title');
            });
            scopeForm.querySelectorAll('select.pg-civ-variant-attr[data-pg-civ-attr="' + aid + '"]').forEach(function (s) {
                if (s.classList.contains('d-none')) return;
                Array.prototype.forEach.call(s.options || [], function (o) {
                    if (o.value !== oid || (!why && !o.disabled)) return;
                    o.disabled = !!why;
                    o.textContent = optionName(aid, oid) + (why ? ' (' + why + ')' : '');
                });
            });
        }

        closeOptions();

        // Shows option `oid` of attribute `aid` ('' for none) in every place
        // the design draws the attribute: the lists, the radios, the chosen
        // option's name beside the title and the buttons' .active, which the
        // server put on the option drawn first (a button stays lit by it,
        // checked or not). Setting a value fires no change event, so one pick
        // stays one pick.
        function showChoice(aid, oid) {
            scopeForm.querySelectorAll('select.pg-civ-variant-attr[data-pg-civ-attr="' + aid + '"]').forEach(function (s) {
                if (s.value !== oid) s.value = oid;
            });
            scopeForm.querySelectorAll('.pg-civ-variant-attr-radio[data-pg-civ-attr-mirror="' + aid + '"]').forEach(function (r) {
                r.checked = (r.value === oid);
                var lbl = scopeForm.querySelector('label[for="' + r.id + '"]');
                if (lbl && lbl.classList.contains('btn')) lbl.classList.toggle('active', r.checked);
            });
            scopeForm.querySelectorAll('[data-pg-civ-attr-chosen="' + aid + '"]').forEach(function (el) {
                var name = optionName(aid, oid);
                if (el.textContent !== name) el.textContent = name;
            });
        }

        // Visible radios / checkboxes from the variant_attr templates →
        // mirror their value into the hidden <select> + dispatch its
        // change event so the existing flow runs (showChoice() then
        // unchecks the attribute's other options).
        var radios = scopeForm.querySelectorAll('.pg-civ-variant-attr-radio');
        radios.forEach(function (r) {
            r.addEventListener('change', function () {
                var aid = r.getAttribute('data-pg-civ-attr-mirror');
                if (!aid) return;
                // Mirror value to the hidden select.
                var mirror = scopeForm.querySelector('select.pg-civ-variant-attr[data-pg-civ-attr="' + aid + '"]');
                if (mirror) {
                    mirror.value = r.checked ? r.value : '';
                    mirror.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
        });

        // Initial pass — when defaults gave us a complete combination, the
        // Add to Cart button enables immediately and stock check fires once.
        // (Page already shows the matching product via SSR — no DOM update
        // needed for the initial frame.)
        var _hasInitialComplete = true;
        Object.keys(selection).forEach(function (aid) {
            if (!selection[aid]) _hasInitialComplete = false;
        });
        if (_hasInitialComplete) {
            // Don't re-apply (the SSR already painted the right product).
            // Just enable Add to Cart and trigger a background stock check.
            addBtns.forEach(function (b) {
                b.classList.remove('pg-civ-awaiting-variant');
            });
            var initialProduct = null;
            (data.products || []).forEach(function (p) {
                if (String(p.id) === String(data.default_product_id)) initialProduct = p;
            });
            chosenPid = currentPid;
            setStockState(initialProduct);
            if (data.default_product_id) refreshFromApi(data.default_product_id);
        }

        // Add to Cart follows the stock of the variant on screen: a variant
        // that cannot be bought for want of stock (out_of_stock '1' in the
        // payload) keeps it disabled from the moment it is picked, not only
        // once the background refresh answers - a refresh that fails left it
        // enabled.
        function setStockState(p) {
            var soldOut = !!p && (String(p.out_of_stock) === '1');
            addBtns.forEach(function (b) {
                b.disabled = soldOut;
                b.classList.toggle('pg-civ-out-of-stock', soldOut);
            });
        }

        function onSelectionChanged() {
            closeOptions();
            // Need every attribute chosen for a complete combination.
            var complete = true;
            chosenPid = '';
            Object.keys(selection).forEach(function (aid) {
                if (!selection[aid]) complete = false;
            });
            if (!complete) {
                // Partial — disable Add to Cart (revert any half-applied).
                addBtns.forEach(function (b) { b.disabled = true; b.classList.add('pg-civ-awaiting-variant'); });
                clearPickerNotice(anchor);
                sayVariant(null);
                return;
            }
            var match = findVariant(selection);
            if (!match) {
                // No product satisfies the chosen combination — surface
                // the situation near the controls rather than silently
                // failing.
                sayVariant(null);
                showPickerNotice(anchor, label('no_match', 'No products match this selection.'));
                addBtns.forEach(function (b) { b.disabled = true; });
                return;
            }
            clearPickerNotice(anchor);
            chosenPid = String(match.id);
            applyVariant(match);
            addBtns.forEach(function (b) { b.classList.remove('pg-civ-awaiting-variant'); });
            setStockState(match);
            sayVariant(match, String(match.out_of_stock) === '1');

            // Background API refresh for stock accuracy + any field not
            // preloaded. Failure is tolerated — the preloaded data is
            // already on screen.
            refreshFromApi(match.id);
        }

        function findVariant(sel) {
            for (var i = 0; i < data.products.length; i++) {
                var p = data.products[i];
                var ok = true;
                Object.keys(sel).forEach(function (aid) {
                    if (String(p.attrs[aid]) !== String(sel[aid])) ok = false;
                });
                if (ok) return p;
            }
            return null;
        }

        // The alt text of the variant's main picture, on the images bound to
        // it. One without a text says what its design has: the alt bound to
        // it, just written, or the one the page had before any text.
        function textPictures(scope, productId) {
            var row = (data.products || []).filter(function (one) { return String(one.id) === String(productId); })[0] || {};
            var text = (row.picture_texts || [])[0] || '';
            scope.querySelectorAll('img[data-pg-bind]').forEach(function (img) {
                var spec = ';' + img.getAttribute('data-pg-bind').replace(/\s/g, '') + ';';
                var bound = /;alt:([^;]+);/.exec(spec);
                if (!/;src:(?:image|thumbnail)_url;/.test(spec)) return;
                if (!(bound && bound[1] in row)) {
                    if (!img.hasAttribute('data-pg-alt')) {
                        if (!text) return;
                        img.setAttribute('data-pg-alt', img.getAttribute('alt') || '');
                    }
                    img.alt = img.getAttribute('data-pg-alt');
                }
                if (text) img.alt = text;
            });
        }

        function applyVariant(p) {
            currentPid = String(p.id);

            // 1. Update every [data-pg-bind] element inside the form.
            //    The data-pg-bind attribute is "prop1:field1;prop2:field2;..."
            //    where prop is HTML prop (text/html/src/alt/href/value) and
            //    field is the product key (name/price_formatted/image_url…).
            var scope = form || document;
            var els = scope.querySelectorAll('[data-pg-bind]');
            els.forEach(function (el) {
                var spec = el.getAttribute('data-pg-bind');
                if (!spec) return;
                spec.split(';').forEach(function (pair) {
                    var parts = pair.split(':');
                    if (parts.length !== 2) return;
                    var prop  = parts[0].trim();
                    var field = parts[1].trim();
                    if (!prop || !field) return;
                    if (!(field in p)) return;
                    var value = p[field];
                    if (value === null || value === undefined) value = '';
                    setProp(el, prop, String(value), field, drawnValue(field));
                });
            });

            textPictures(scope, p.id);

            // 1b. Elements shown only in one state of a flag the variants
            //     differ in: with or without a rating (has_rating /
            //     no_rating), or a product that can be asked for when back
            //     in stock (can_notify). The page carries both states
            //     (data-pg-variant-flag); the one that does not fit the
            //     chosen variant is hidden. rating_count is '' without a
            //     review; out_of_stock is '1' for a product that cannot be
            //     bought for want of stock; amount_asked is '1' for a donation
            //     whose amount the visitor types.
            var rated = ('rating_count' in p) && p.rating_count !== null && p.rating_count !== undefined && String(p.rating_count) !== '';
            scope.querySelectorAll('[data-pg-variant-flag]').forEach(function (el) {
                var flag = el.getAttribute('data-pg-variant-flag');
                if (flag === 'has_rating' && ('rating_count' in p)) el.hidden = !rated;
                else if (flag === 'no_rating' && ('rating_count' in p)) el.hidden = rated;
                else if (flag === 'can_notify' && ('out_of_stock' in p)) el.hidden = String(p.out_of_stock) !== '1';
                // A donation without a price: the amount box in place of
                // the quantity box.
                else if (flag === 'amount_asked' && ('amount_asked' in p)) el.hidden = String(p.amount_asked) !== '1';
                else if (flag === 'quantity_asked' && ('amount_asked' in p)) el.hidden = String(p.amount_asked) === '1';
            });

            // 1c. Boxes marked "hide if empty" around a value just redrawn.
            settleEmptyBoxes(scope);

            // 2. Refresh the carousel — rebuild slides + thumbnails from
            //    the new product's gallery. Walks all carousels inside
            //    the form scope. A variant without a picture shows the
            //    placeholder its own page shows, never the pictures of the
            //    variant picked before; a page drawn with the placeholder
            //    shows the first picture of the variant picked.
            var gallery = (p.gallery && p.gallery.length) ? p.gallery
                : (data.api_url ? [String(data.api_url).replace(/api\.php.*$/, 'assets/images/no-image.svg')] : []);
            if (gallery.length && form) {
                var carousels = form.querySelectorAll('.pg-carousel-wrapper, .carousel.pg-carousel');
                carousels.forEach(function (cw) { rebuildCarousel(cw, gallery, p.picture_texts || []); });
                form.querySelectorAll('.pg-carousel-empty').forEach(function (box) {
                    var picture = box.querySelector('img');
                    if (picture) picture.src = gallery[0];
                });
            }

            // 3. Update product_id hidden input on the form, and on the
            //    back-in-stock form printed after it (data-pg-stock-notify
            //    names it), so a request is for the variant picked.
            if (form) {
                var pidInp = form.querySelector('input[type="hidden"][name="product_id"]');
                if (pidInp) pidInp.value = String(p.id);
                var notifyId = form.getAttribute('data-pg-stock-notify');
                var notifyForm = notifyId ? document.getElementById(notifyId) : null;
                var notifyPid = notifyForm ? notifyForm.querySelector('input[name="product_id"]') : null;
                if (notifyPid) notifyPid.value = String(p.id);
            }

            // 3a. The quantity box lets through what this variant allows.
            setQuantityLimit(p);

            // 3b. Announce the product the form now shows, for the scripts
            //     that follow it (the favourite heart, pg_wishlist.js). The
            //     event bubbles from the form; detail.productId is the id.
            if (form) announceProduct(form, p.id);

            // 4. Update browser URL slug (without reload) so refresh /
            //    bookmark / share lands on the chosen variant. The slug
            //    is the variant's address_name when set.
            if (p.address_name && window.history && window.history.replaceState) {
                try {
                    var u = new URL(window.location.href);
                    var parts = u.pathname.split('/');
                    parts[parts.length - 1] = encodeURIComponent(p.address_name);
                    u.pathname = parts.join('/');
                    window.history.replaceState({}, '', u.pathname + u.search + u.hash);
                } catch (_) {}
            }

            // 5. Refresh cross-sell suggestions for the new product. Cross-sell
            //    is keyed by the source product (different products → different
            //    "ordered together" patterns), so a fresh lookup is needed.
            //    The server draws the widget's part for it.
            refreshCrossSell(p.id);

            // 6. The "Quantity prices" box: each variant has breaks of its
            //    own, worked out on its own price.
            refreshQuantityPrices(p.id);

            // 7. The product's attribute list: the size and the colour of
            //    the variant picked, not of the one the page opened with.
            refreshAttributes(p.id);
        }

        /**
         * Set the max of the form's quantity boxes to the variant's limit
         * (quantity_max, _civ_quantity_limit() on the server), or take it
         * away when there is none (0), and lower a typed quantity above it.
         * Data without the key (a page cached earlier) leaves them alone.
         */
        function setQuantityLimit(p) {
            if (!form || !('quantity_max' in p)) return;
            var limit = parseInt(p.quantity_max, 10) || 0;
            form.querySelectorAll('input[name="quantity"]').forEach(function (box) {
                if (limit <= 0) {
                    box.removeAttribute('max');
                    return;
                }
                box.setAttribute('max', String(limit));
                // "1.250" and "1,250" are both 1250 in a text box.
                var held = String(box.value).trim();
                if (/^\d{1,3}(?:[.,\s]\d{3})+$/.test(held)) held = held.replace(/\D/g, '');
                if (Number(held) > limit) box.value = String(limit);
            });
        }

        /**
         * Redraw the "Quantity prices" box and the product's attribute list
         * for a new product: the server draws the widget's box (its
         * design's own elements) with the variant's rows, and it takes the
         * place of the FIRST element marked for it in the form scope. No
         * row for the variant: the box is hidden until a variant has one.
         */
        function refreshQuantityPrices(productId) {
            refreshListBox(productId, 'data-pg-civ-qty-prices', 'get_quantity_prices_for_product');
        }

        function refreshAttributes(productId) {
            refreshListBox(productId, 'data-pg-civ-attributes', 'get_attributes_for_product');
        }

        function refreshListBox(productId, mark, action) {
            if (!data.api_url || !data.widget_id || !productId || !form) return;
            if (!form.querySelector('[' + mark + ']')) return;
            fetch(apiUrl(), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: action,
                    product: { id: parseInt(productId, 10) },
                    widget_id: parseInt(data.widget_id, 10)
                }),
                credentials: 'same-origin'
            })
                .then(function (r) { return r.json(); })
                .then(function (json) {
                    // A newer variant was picked while this was in flight.
                    if (String(productId) !== currentPid) return;
                    if (!json || json.status !== 'success' || typeof json.html !== 'string') return;
                    var box = form.querySelector('[' + mark + ']');
                    if (!box) return;
                    var holder = document.createElement('div');
                    holder.innerHTML = json.html;
                    var part = holder.querySelector('[' + mark + ']');
                    if (part && box.parentNode) {
                        box.parentNode.replaceChild(part, box);
                    } else if (json.html === '') {
                        box.hidden = true;
                        box.setAttribute('data-pg-empty-wait', '');
                    }
                })
                .catch(function () { /* leave the box as it is */ });
        }

        /**
         * Refresh the cross-sell part for a new source product: the server
         * draws the widget's part (its design's own elements) for the
         * variant, and it takes the place of the FIRST
         * `[data-pg-civ-cross-sell="1"]` element in the form scope.
         */
        function refreshCrossSell(productId) {
            if (!data.api_url || !data.widget_id || !productId || !form) return;
            var cs = form.querySelector('[data-pg-civ-cross-sell="1"]');
            if (!cs) return;

            // The request must be a JSON body: api.php reads it through
            // json_decode(file_get_contents('php://input')) and never looks
            // at $_POST.
            var body = {
                action: 'get_cross_sell_for_product',
                product: { id: parseInt(productId, 10) },
                widget_id: parseInt(data.widget_id, 10)
            };
            if (parseInt(data.detail_page_id, 10) > 0) body.detail_page_id = parseInt(data.detail_page_id, 10);
            fetch(apiUrl(), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(body),
                credentials: 'same-origin'
            })
                .then(function (r) { return r.json(); })
                .then(function (json) {
                    // A newer variant was picked while this was in flight.
                    if (String(productId) !== currentPid) return;
                    // Nothing to suggest for the new variant: rather than
                    // hiding the section mid-flow, the cards shown stay;
                    // they belong to the same product family.
                    if (!json || json.status !== 'success' || typeof json.html !== 'string' || json.html === '') return;
                    var holder = document.createElement('div');
                    holder.innerHTML = json.html;
                    var part = holder.querySelector('[data-pg-civ-cross-sell="1"]');
                    if (part && cs.parentNode) cs.parentNode.replaceChild(part, cs);
                })
                .catch(function () { /* leave existing row in place */ });
        }

        /**
         * Rebuild a carousel's slides + thumbnails from a new gallery list.
         * Preserves the carousel's wrapper/options (thumbsPosition, lightbox,
         * etc.) — only swaps inner images. Bootstrap re-initializes
         * automatically because the carousel root is the same element.
         */
        // The name of image i of the gallery, as pg_carousel_image_label()
        // writes it on the server.
        function imageLabel(i, total) {
            return label('image_of', 'Image {n} of {total}').replace('{n}', String(i + 1)).replace('{total}', String(total));
        }

        function rebuildCarousel(wrapper, gallery, texts) {
            var carouselEl = wrapper.classList.contains('carousel') ? wrapper : wrapper.querySelector('.carousel');
            if (!carouselEl) return;
            var inner = carouselEl.querySelector('.carousel-inner');
            var indicators = carouselEl.querySelector('.carousel-indicators');
            var thumbs = wrapper.querySelector('.pg-carousel-thumbs');
            var crlId = carouselEl.id;
            if (!inner) return;

            // Detect lightbox + Fancybox gallery name — slides use
            // <a data-fancybox="..." href="..."><img></a> wrap.
            var firstLbAnchor = inner.querySelector('a[data-fancybox]');
            var hasLightbox = !!firstLbAnchor;
            var fbGallery = hasLightbox ? (firstLbAnchor.getAttribute('data-fancybox') || '') : '';

            // Detect zoom-on-hover.
            var hasZoom = !!inner.querySelector('.pg-zoom-on-hover');

            // Build new inner — Fancybox needs the anchor wrap to know
            // which URL to open at full size.
            inner.innerHTML = gallery.map(function (url, i) {
                var act = (i === 0) ? ' active' : '';
                var zoomCls = hasZoom ? ' pg-zoom-on-hover' : '';
                var zoomAttr = hasZoom ? ' data-pg-zoom-src="' + escAttr(url) + '"' : '';
                if (hasLightbox) {
                    return '<div class="carousel-item' + act + '">'
                        + '<a href="' + escAttr(url) + '"'
                        + ' data-fancybox="' + escAttr(fbGallery) + '"'
                        + ' class="pg-carousel-slide-link d-block w-100' + zoomCls + '"'
                        + ' aria-label="' + escAttr(texts[i] || imageLabel(i, gallery.length)) + '"'
                        + zoomAttr + '>'
                        + '<img src="' + escAttr(url) + '" class="d-block w-100" alt="' + escAttr(texts[i] || '') + '" loading="lazy">'
                        + '</a>'
                        + '</div>';
                }
                return '<div class="carousel-item' + act + '">'
                    + '<img src="' + escAttr(url) + '" class="d-block w-100' + zoomCls + '"'
                    + ' alt="' + escAttr(texts[i] || imageLabel(i, gallery.length)) + '" loading="lazy"' + zoomAttr + '>'
                    + '</div>';
            }).join('');

            // Rebuild indicators (only when present + multi-slide).
            if (indicators) {
                if (gallery.length > 1) {
                    indicators.innerHTML = gallery.map(function (_, i) {
                        var sel = (i === 0) ? ' class="active" aria-current="true"' : '';
                        return '<button type="button" data-bs-target="#' + crlId + '" data-bs-slide-to="' + i + '"' + sel + ' aria-label="' + escAttr(imageLabel(i, gallery.length)) + '"></button>';
                    }).join('');
                } else {
                    indicators.innerHTML = '';
                }
            }

            // Rebuild thumbs (preserve size + active-border style by reading
            // the first existing thumb's inline style). Fancybox-enabled
            // thumbs use <a data-fancybox> wrap; plain thumbs are buttons.
            if (thumbs && gallery.length > 1) {
                var firstThumb = thumbs.querySelector('.pg-carousel-thumb');
                var thumbStyle = firstThumb ? firstThumb.getAttribute('style') : 'width:60px;height:60px;object-fit:cover;cursor:pointer';
                thumbs.innerHTML = gallery.map(function (url, i) {
                    var actCls = (i === 0) ? ' active' : '';
                    if (hasLightbox) {
                        // Thumbs are triggers (not gallery members) so the
                        // total count stays N (not 2N). data-fancybox-trigger
                        // + data-fancybox-index opens the EXISTING gallery
                        // at the requested index.
                        return '<a href="' + escAttr(url) + '"'
                            + ' data-fancybox-trigger="' + escAttr(fbGallery) + '"'
                            + ' data-fancybox-index="' + i + '"'
                            + ' data-bs-target="#' + crlId + '" data-bs-slide-to="' + i + '"'
                            + ' class="pg-carousel-thumb-link"'
                            + ' aria-label="' + escAttr(texts[i] || imageLabel(i, gallery.length)) + '">'
                            + '<img src="' + escAttr(url) + '"'
                            + ' class="pg-carousel-thumb' + actCls + '" style="' + escAttr(thumbStyle) + '" alt="' + escAttr(texts[i] || '') + '" loading="lazy">'
                            + '</a>';
                    }
                    return '<button type="button" data-bs-target="#' + crlId + '" data-bs-slide-to="' + i + '"'
                        + ' class="d-flex p-0 border-0 bg-transparent">'
                        + '<img src="' + escAttr(url) + '"'
                        + ' class="pg-carousel-thumb' + actCls + '" style="' + escAttr(thumbStyle) + '" alt="' + escAttr(texts[i] || imageLabel(i, gallery.length)) + '" loading="lazy">'
                        + '</button>';
                }).join('');
            } else if (thumbs && gallery.length <= 1) {
                thumbs.innerHTML = '';
            }

            // Tell Bootstrap to reset its internal slide index. Without this
            // the carousel may try to jump to an invalid index after gallery
            // shrinks.
            try {
                var bs = window.bootstrap && window.bootstrap.Carousel;
                if (bs) {
                    var inst = bs.getInstance(carouselEl);
                    if (inst) { inst.dispose(); }
                    new bs(carouselEl);
                }
            } catch (_) {}

            // Re-bind Fancybox so the new <a data-fancybox> elements
            // are picked up. The global init in _pg_fancybox_assets_once()
            // exposes window.pgFancyboxRebind() for exactly this case
            // (unbind + rebind to refresh the gallery).
            try {
                if (typeof window.pgFancyboxRebind === 'function') {
                    window.pgFancyboxRebind();
                }
            } catch (_) {}
        }

        function refreshFromApi(productId) {
            if (!data.api_url || !productId) return;
            var asked = ++refreshes;
            // api.php reads the request body via json_decode(php://input). See
            // refreshCrossSell above for the full reasoning — FormData would
            // make $request null and leak nothing useful into the action.
            fetch(apiUrl(), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'get_product',
                    product: { id: parseInt(productId, 10) }
                }),
                credentials: 'same-origin'
            })
                .then(function (r) { return r.json(); })
                .then(function (json) {
                    // A newer variant was picked while this was in flight, or
                    // this one again: its newer answer counts.
                    if (String(productId) !== currentPid || asked !== refreshes) return;
                    if (!json || json.status !== 'success' || !json.product) return;
                    var p = json.product;
                    // In a market the page's bare amounts are the market's,
                    // the answer's stay in the base currency.
                    if (data.market_prices) {
                        (data.products || []).forEach(function (row) {
                            if (String(row.id) !== String(productId)) return;
                            ['price', 'price_cents', 'price_decimal', 'original_price', 'original_price_cents', 'discount_amount'].forEach(function (field) {
                                if (field in row) p[field] = row[field]; else delete p[field];
                            });
                        });
                    }
                    // out_of_stock_message is the raw rich-text column, sent
                    // whatever the stock; the element bound to it shows the
                    // notice, which is empty while the variant is in stock.
                    p.out_of_stock_message = ('out_of_stock_notice' in p) ? p.out_of_stock_notice : '';
                    p.out_of_stock_message = stockNote(p, p.out_of_stock_message);
                    // The price as the page draws it (__price_formatted,
                    // __price_range): the strike-through block while an
                    // offer lowers it, else the amount. price_formatted is
                    // the amount in the answer, for the layouts that read
                    // it; price_block_html is the block. price_tax_note
                    // (the price per kilo or litre, "Tax included") follows
                    // the price in both, as the server wrote it.
                    if ('price_block_html' in p) {
                        // The design writes the unit price itself.
                        if (data.unit_price_placed) p.price_tax_note = String(p.price_tax_note || '').replace(/ ?<small class="pg-unit-price"[^>]*>[\s\S]*?<\/small>/, '');
                        p.price_block_html += p.price_tax_note || '';
                        p.price_formatted = (String(p.has_discount) === '1') ? p.price_block_html : p.price_formatted + (p.price_tax_note || '');
                        p.price_range = p.price_formatted;
                    }
                    // Re-apply only the fields the API returned (overrides the
                    // preloaded values with fresh stock + computed fields).
                    var scope = form || document;
                    var els = scope.querySelectorAll('[data-pg-bind]');
                    els.forEach(function (el) {
                        var spec = el.getAttribute('data-pg-bind');
                        if (!spec) return;
                        spec.split(';').forEach(function (pair) {
                            var parts = pair.split(':');
                            if (parts.length !== 2) return;
                            var prop  = parts[0].trim();
                            var field = parts[1].trim();
                            if (!(field in p)) return;
                            var v = keptPrice(productId, field, p[field]);
                            if (v === null || v === undefined) v = '';
                            setProp(el, prop, String(v), field, drawnValue(field));
                        });
                    });
                    textPictures(scope, productId);
                    settleEmptyBoxes(scope);
                    // Stock-aware Add to Cart: disable when the API reports
                    // out_of_stock=1 (more authoritative than preloaded data).
                    // A variant back in stock since the page was drawn is
                    // enabled again; one the visitor has left is not.
                    if (String(productId) === chosenPid) setStockState(p);
                    if (said) sayVariant(said, String(p.out_of_stock) === '1');
                })
                .catch(function () { /* ignore — preloaded data is the floor */ });
        }
    }

    /**
     * Elements the design marked pg-hide-if-empty around a value the
     * variant redraws ([data-pg-bind]), or that the server left waiting
     * (data-pg-empty-wait): hidden while their value shows nothing, shown
     * when it does, judged as the server judges them
     * (pg_sw_hide_empty_fields()): the value is the first .pg-field-value
     * inside, else the whole inside. The innermost first, so a box whose
     * rows all emptied goes with them. One a variant flag shows or hides
     * stays the flag's, the "Quantity prices" box and the attribute list
     * refreshListBox()'s.
     */
    function settleEmptyBoxes(scope) {
        var boxes = scope.querySelectorAll('.pg-hide-if-empty');
        for (var i = boxes.length - 1; i >= 0; i--) {
            var el = boxes[i];
            if (el.hasAttribute('data-pg-variant-flag')) continue;
            // The "Quantity prices" box and the attribute list are
            // refreshListBox()'s: they still hold the rows of the variant
            // before.
            if (el.hasAttribute('data-pg-civ-qty-prices') || el.hasAttribute('data-pg-civ-attributes')) continue;
            if (!el.hasAttribute('data-pg-empty-wait') && !el.hasAttribute('data-pg-bind') && !el.querySelector('[data-pg-bind]')) continue;
            var value = (el.tagName === 'IMG') ? el : (el.querySelector('.pg-field-value') || el);
            el.hidden = !showsSomething(value);
            if (el.hidden) el.setAttribute('data-pg-empty-wait', '');
            if (el.id && el.classList.contains('tab-pane')) settleTab(scope, el);
        }
    }

    /**
     * The tab of a pane settleEmptyBoxes() hid or showed goes or comes with
     * it, as the server leaves it (pg_sw_finish_drop_tabs()). The tab the
     * visitor has open stays open; when it is the one that goes, or none is
     * open, the first tab shown opens. With no tab to show, the menu and the
     * frame are hidden too.
     */
    function settleTab(scope, pane) {
        function targetOf(tab) {
            return String(tab.getAttribute('data-bs-target') || tab.getAttribute('href') || '');
        }
        function wait(el, off) {
            el.hidden = off;
            if (off) el.setAttribute('data-pg-empty-wait', '');
        }
        // The li or .nav-item around a tab, else the tab.
        function holderOf(tab) {
            var up = tab.parentNode;
            return (up && (up.tagName === 'LI' || up.classList.contains('nav-item'))) ? up : tab;
        }

        var trigger = Array.prototype.filter.call(scope.querySelectorAll('[data-bs-toggle="tab"], [data-bs-toggle="pill"]'), function (tab) {
            return targetOf(tab) === '#' + pane.id;
        })[0];
        var nav = trigger ? trigger.closest('.nav') : null;
        if (!nav) return;
        wait(holderOf(trigger), pane.hidden);

        var tabs = Array.prototype.slice.call(nav.querySelectorAll('[data-bs-toggle="tab"], [data-bs-toggle="pill"]'));
        var shown = tabs.filter(function (tab) { return !holderOf(tab).hidden; });
        var frame = pane.closest('.tab-content');
        wait(nav, !shown.length);
        if (frame) wait(frame, !shown.length);

        if (shown.some(function (tab) { return tab.classList.contains('active'); })) return;
        tabs.forEach(function (tab) {
            var on = (tab === shown[0]);
            var box = document.getElementById(targetOf(tab).slice(1));
            tab.classList.toggle('active', on);
            tab.setAttribute('aria-selected', on ? 'true' : 'false');
            // Bootstrap takes a closed tab out of the Tab key's order.
            if (on) tab.removeAttribute('tabindex');
            if (!box) return;
            box.classList.toggle('active', on);
            box.classList.toggle('show', on);
        });
    }

    // Whether an element shows anything inside it (a picture: whether it
    // has an address): words, a picture with an address, a player with an
    // address of its own or of a <source>, a frame, a drawing, a link or a
    // form control (pg_sw_has_content()). What is hidden does not count.
    var SHOWN_TAGS = /^(IFRAME|OBJECT|EMBED|SVG|CANVAS|A|INPUT|SELECT|TEXTAREA|BUTTON)$/;
    function playerHasAddress(el) {
        if (el.getAttribute('src')) return true;
        var sources = el.getElementsByTagName('source');
        for (var i = 0; i < sources.length; i++) if (sources[i].getAttribute('src')) return true;
        return false;
    }
    function showsSomething(el) {
        if (el.tagName === 'IMG') return !!el.getAttribute('src');
        if (el.tagName === 'AUDIO' || el.tagName === 'VIDEO') return playerHasAddress(el);
        for (var c = el.firstChild; c; c = c.nextSibling) {
            if (c.nodeType === 3) {
                if (c.nodeValue.replace(/\u00a0/g, ' ').trim() !== '') return true;
                continue;
            }
            if (c.nodeType !== 1 || c.hidden) continue;
            var tag = String(c.tagName).toUpperCase();
            if (tag === 'SCRIPT' || tag === 'STYLE' || tag === 'TEMPLATE') continue;
            if (SHOWN_TAGS.test(tag)) return true;
            if (tag === 'AUDIO' || tag === 'VIDEO') {
                if (playerHasAddress(c)) return true;
                continue;
            }
            if (tag === 'IMG') {
                if (c.getAttribute('src')) return true;
                continue;
            }
            if (showsSomething(c)) return true;
        }
        return false;
    }

    /**
     * The keys whose value the server sends as markup, in the payload and
     * in the get_product answer alike: the operator's rich text
     * (description, details, the stock notice) and the formatted prices
     * (pg_visitor_money() keeps the currency symbol as stored, an entity
     * such as &#8378;; an offer's price is the strike-through block of
     * _pg_format_price_with_discount(); reference_price is the token's
     * text, escaped for this). Every other value is plain text, sent raw,
     * and shown as text, as the server shows its token escaped once
     * (pg_sw_escape_token_values()).
     */
    var HTML_FIELDS = {
        description: 1,
        details: 1,
        out_of_stock_message: 1,
        price_formatted: 1,
        price_range: 1,
        price_block_html: 1,
        original_price_formatted: 1,
        discount_amount_formatted: 1,
        reference_price: 1
    };

    // A run of words as pg_binding_text_slot() counts one: a text holding
    // more than the spaces PHP's trim() takes off (an &nbsp; is a space).
    var WORDS = /[^ \t\n\r\0\x0B]/;
    // A run's spaces before and after its words (PHP's \s), and its words.
    var EDGES = /^([ \t\n\r\f\v]*)([\s\S]*?)([ \t\n\r\f\v]*)$/;

    /**
     * Where a bound text goes in an element that holds markup. A rich text
     * (a heading, a paragraph, a link) bound to a field keeps the markup
     * its design wrapped around one run of words, and the server puts the
     * value in that run's place (pg_binding_text_slot():
     * <a href="/p">^^name^^</a> keeps its link). The script writes there
     * too: the one text node holding words inside the element, when it
     * shows the value the page was drawn with (`drawn`; undefined when the
     * payload has no such key). The place is kept with the spaces around
     * it, so a variant whose value is empty leaves it for the next one.
     * Null when the value takes the whole content: no markup, several runs
     * of words, or none (a page drawn with the value empty shows no words
     * to find the place by), or words that are not the value.
     */
    function textSlot(el, drawn) {
        var kept = el.pgCivTextSlot;
        if (kept && el.contains(kept.node)) return kept;
        if (!el.children || !el.children.length) return null;
        var runs = [];
        (function walk(n) {
            for (var c = n.firstChild; c; c = c.nextSibling) {
                if (c.nodeType === 3) {
                    if (WORDS.test(c.nodeValue.replace(/\u00a0/g, ' '))) runs.push(c);
                } else if (c.nodeType === 1) {
                    walk(c);
                }
            }
        })(el);
        if (runs.length !== 1) return null;
        var m = EDGES.exec(runs[0].nodeValue);
        // The page's text holds the value's line breaks as \n: the browser
        // reads \r\n and \r so.
        if (drawn !== undefined && m[2] !== EDGES.exec(drawn.replace(/\r\n?/g, '\n'))[2]) return null;
        el.pgCivTextSlot = { node: runs[0], lead: m[1], trail: m[3] };
        return el.pgCivTextSlot;
    }

    /**
     * Apply the value of the product key `field` to an element. Handles the
     * prop-name conventions used by the designer's binding system:
     *   text, html → element.textContent, or element.innerHTML for a key
     *                of HTML_FIELDS; a text binding's text goes into the
     *                run of words the design's markup wraps (textSlot())
     *   src   → element.src + element.style.backgroundImage (for css backgrounds)
     *   alt   → element.alt
     *   href  → element.href
     *   value → element.value (form inputs)
     * `drawn` is the key's value on the variant the page was drawn with.
     */
    function setProp(el, prop, val, field, drawn) {
        switch (prop) {
            case 'text':
            case 'html':
                // The key decides, not the prop: the server escapes a plain
                // text token wherever it is bound, so a name holding "<b>"
                // shows the tag as typed there and here. Markup around a
                // key holding markup is not kept: the page cannot tell it
                // from the value's own.
                if (Object.prototype.hasOwnProperty.call(HTML_FIELDS, field)) {
                    el.innerHTML = val;
                    break;
                }
                var slot = (prop === 'text') ? textSlot(el, drawn) : null;
                if (slot) {
                    slot.node.nodeValue = slot.lead + val + slot.trail;
                } else {
                    el.textContent = val;
                }
                break;
            case 'src':
                if (el.tagName === 'IMG') {
                    // A srcset, and the <source>s of a <picture> around the
                    // image, outrank src: the server described the photo the
                    // page was drawn with, and the browser would keep showing
                    // it. The variant's photo is shown as its own file.
                    if (el.getAttribute('src') !== val) {
                        el.removeAttribute('srcset');
                        el.removeAttribute('sizes');
                        var pic = el.parentNode;
                        if (pic && pic.nodeName === 'PICTURE') {
                            Array.prototype.forEach.call(pic.querySelectorAll('source'), function (s) { pic.removeChild(s); });
                        }
                    }
                    el.src = val;
                } else {
                    el.style.backgroundImage = val ? 'url("' + val.replace(/"/g, '\\"') + '")' : '';
                }
                break;
            case 'alt':
                el.alt = val;
                break;
            case 'href':
                el.href = val;
                break;
            case 'value':
                if ('value' in el) el.value = val;
                break;
            default:
                // Unknown prop — no-op (designer might add new bindings).
                break;
        }
    }

    // A bubbling `pg-civ-product-change` event on the widget's form, with
    // detail.productId. CustomEvent's constructor is missing from old
    // browsers; createEvent() builds the same event there.
    function announceProduct(form, productId) {
        var detail = { productId: String(productId) };
        var ev;
        try {
            ev = new CustomEvent('pg-civ-product-change', { bubbles: true, detail: detail });
        } catch (_) {
            ev = document.createEvent('CustomEvent');
            ev.initCustomEvent('pg-civ-product-change', true, false, detail);
        }
        form.dispatchEvent(ev);
    }

    function escAttr(s) {
        return String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    // Where the notice stands: the picker, or the block of the attribute
    // whose <select> is the anchor. A <select> draws nothing put inside it,
    // and the one behind radios or buttons is hidden.
    function noticeHolder(anchor) {
        return anchor.closest('[data-pg-civ-attr-wrap]') || (anchor.tagName === 'SELECT' ? anchor.parentNode : anchor);
    }

    function showPickerNotice(anchor, msg) {
        var holder = noticeHolder(anchor);
        var n = holder.querySelector('.pg-civ-picker-notice');
        if (!n) {
            n = document.createElement('div');
            n.className = 'pg-civ-picker-notice alert alert-warning py-1 mt-2 mb-0';
            n.setAttribute('role', 'alert');
            holder.appendChild(n);
        }
        n.textContent = msg;
    }
    function clearPickerNotice(anchor) {
        var n = noticeHolder(anchor).querySelector('.pg-civ-picker-notice');
        if (n) n.remove();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
