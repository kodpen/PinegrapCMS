/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Permissions tab of the flow box "Complete with an
 * assistant" (includes/workspace/assist_areas.php): the preset, a row for
 * each ready area with its level (the New page row with its template
 * page), "May publish", "May change the site after reading from
 * outside", "Changes that cannot be undone", "Scope"
 * (what an area is narrowed to, opened with Narrow) and "Do not touch" (the box's own records with ×, an
 * add row that searches pages, forms and records by name, and the site's
 * entries, which cannot be removed here).
 *
 * window.PGWsFlowAssistPerm.draw(box, node, h) draws the tab into box for
 * the box node: h.K is window.PGWsKit, h.offer the tab's offer
 * (ws_assist_areas_offer()), h.forms the forms a records area is narrowed
 * to ({id, label}), h.edit whether the flow is being edited, h.changed()
 * saves the box as the canvas does and h.redraw(refocus) draws the panel
 * again. window.PGWsFlowAssistPerm.pure holds the functions that read the
 * settings without the page.
 *
 * Served in assets/js/workspace_flow.min.js after workspace_flow.js
 * (includes/asset_lists/js/workspace_flow.txt); after editing run
 * `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // The levels' words, as ws_assist_areas_js_strings() names them.
    var LEVEL_WORDS = { off: 'fl_assist_level_off', read: 'fl_assist_level_read', propose: 'fl_assist_level_propose', apply: 'fl_assist_level_apply' };
    var PRESET_WORDS = { reads: 'fl_assist_preset_reads', editor: 'fl_assist_preset_editor', full: 'fl_assist_preset_full', custom: 'fl_assist_preset_custom' };

    // The kinds the "Do not touch" search looks in.
    var NEVER_TYPES = ['page', 'form', 'product', 'file'];

    // Whether Narrow is open, by box.
    var narrowOpen = {};

    // The last search of the add row, by box: what was typed and the found.
    var searches = {};

    // The level of each area: what the box keeps, its default for the rest.
    function levelsOf(config, offer) {
        var out = {};
        var kept = (config && config.areas && (typeof config.areas === 'object')) ? config.areas : {};

        Object.keys(offer.defaults || {}).forEach(function (key) {
            out[key] = (typeof kept[key] === 'string') ? kept[key] : offer.defaults[key];
        });

        // A box saved before an area has there what its preset now means
        // (ws_assist_areas_before()).
        var missing = Object.keys(kept).length ? (offer.late || []).filter(function (key) { return typeof kept[key] !== 'string'; }) : [];

        if (missing.length) {
            var map = (offer.late_maps || []).filter(function (levels) {
                return Object.keys(levels).every(function (key) { return (missing.indexOf(key) >= 0) || (out[key] === levels[key]); });
            })[0] || {};

            missing.forEach(function (key) { out[key] = map[key] || 'off'; });
        }

        return out;
    }

    // The preset the levels match on the ready areas, custom for none
    // (ws_assist_preset_of()).
    function presetOf(levels, offer) {
        var keys = (offer.areas || []).map(function (area) { return area.key; });
        var found = 'custom';

        Object.keys(offer.presets || {}).some(function (preset) {
            var same = keys.every(function (key) { return levels[key] === offer.presets[preset][key]; });

            if (same) {
                found = preset;
            }

            return same;
        });

        return found;
    }

    // Page designs are only read where one yes is not enough
    // (ws_assist_design_level()).
    function designHeld(config) {
        var deciders = config.deciders || {};

        return (config.areas.page_design === 'propose') && ((config.partial === 'none')
            || ((deciders.kind === 'chosen') && (deciders.need === 'all') && ((deciders.ids || []).length > 1)));
    }

    // A copy of a preset's levels, all areas.
    function presetLevels(preset, offer) {
        return Object.assign({}, (offer.presets || {})[preset] || {});
    }

    // The box's "Do not touch" list with an entry added once, or one taken out.
    function neverWith(never, entry) {
        var list = (never || []).filter(function (one) { return !((one.type === entry.type) && (one.id === entry.id)); });

        list.push({ type: entry.type, id: entry.id, label: entry.label || '' });

        return list;
    }

    function neverWithout(never, entry) {
        return (never || []).filter(function (one) { return !((one.type === entry.type) && (one.id === entry.id)); });
    }

    // The preset's name for the box's meta on the canvas.
    function presetName(config, offer, t) {
        return t(PRESET_WORDS[presetOf(levelsOf(config, offer), offer)]);
    }

    function draw(box, node, h) {
        var offer = h.offer;
        var config = node.config;

        if (!offer || !(offer.areas || []).length) {
            return;
        }

        config.areas = levelsOf(config, offer);
        config.scope = (config.scope && (typeof config.scope === 'object') && !Array.isArray(config.scope)) ? config.scope : {};
        config.never = Array.isArray(config.never) ? config.never : [];

        drawPreset(box, node, h);
        drawAreas(box, node, h);
        drawPublish(box, node, h);
        drawOutside(box, node, h);
        drawTier3(box, node, h);
        drawScope(box, node, h);
        drawNever(box, node, h);
    }

    // "Preset": the segmented choice; Custom is shown, never chosen.
    function drawPreset(box, node, h) {
        var K = h.K;
        var t = K.t;
        var part = K.el('div', 'mb-5');
        var seg = K.el('div', 'pg-seg pg-seg-wrap');
        var now = presetOf(node.config.areas, h.offer);

        part.appendChild(K.el('div', 'pg-field-label', t('fl_assist_preset')));
        seg.setAttribute('role', 'group');
        seg.setAttribute('aria-label', t('fl_assist_preset'));
        ['reads', 'editor', 'full', 'custom'].forEach(function (preset) {
            var choice = K.lookButton('pg-seg-item', t(PRESET_WORDS[preset]), '');

            choice.setAttribute('aria-pressed', (now === preset) ? 'true' : 'false');
            choice.setAttribute('data-refocus', 'assist-preset-' + preset + '-' + node.id);
            choice.disabled = !h.edit || (preset === 'custom');
            choice.addEventListener('click', function () {
                node.config.areas = presetLevels(preset, h.offer);
                h.changed();
                h.redraw('assist-preset-' + preset + '-' + node.id);
            });
            seg.appendChild(choice);
        });
        part.appendChild(seg);
        box.appendChild(part);
    }

    // A row for each ready area: its label and help, then its level.
    function drawAreas(box, node, h) {
        var K = h.K;
        var t = K.t;
        var list = K.el('div', 'wsf-assist-areas mb-5');

        list.setAttribute('role', 'list');
        list.setAttribute('aria-label', t('fl_assist_area'));
        h.offer.areas.forEach(function (area) {
            var row = K.el('div', 'wsf-assist-area');
            var words = K.el('div', 'wsf-assist-area-words');
            var seg = K.el('div', 'pg-seg');
            var name = K.el('div', 'wsf-assist-area-name', area.label);

            row.setAttribute('role', 'listitem');
            name.id = 'wsf-assist-area-' + area.key + '-' + node.id;
            words.appendChild(name);

            if (area.help) {
                words.appendChild(K.el('div', 'wsf-assist-area-help', area.help));
            }

            if ((area.key === 'page_design') && designHeld(node.config)) {
                words.appendChild(K.el('div', 'wsf-assist-area-help', h.offer.design_held));
            }

            // The New page row's template page, while the area is not off.
            if ((area.key === 'page_new') && h.offer.page_new && (node.config.areas[area.key] !== 'off')) {
                words.appendChild(drawTemplate(node, h));
            }

            // The server draws no picture: said before the box is run.
            if ((area.key === 'makes') && h.offer.makes_closed) {
                words.appendChild(K.el('div', 'wsf-assist-area-help', h.offer.makes_closed));
            }

            seg.setAttribute('role', 'group');
            seg.setAttribute('aria-labelledby', name.id);
            (area.levels || h.offer.levels).forEach(function (level) {
                // What this area makes changes no record: its second level is Makes.
                var word = ((area.key === 'makes') && (level === 'propose')) ? 'fl_assist_level_makes' : LEVEL_WORDS[level];
                var choice = K.lookButton('pg-seg-item', t(word), '');
                var key = 'assist-area-' + area.key + '-' + level + '-' + node.id;

                choice.setAttribute('aria-pressed', (node.config.areas[area.key] === level) ? 'true' : 'false');
                choice.setAttribute('data-refocus', key);
                choice.disabled = !h.edit;
                choice.addEventListener('click', function () {
                    node.config.areas[area.key] = level;
                    h.changed();
                    h.redraw(key);
                });
                seg.appendChild(choice);
            });
            row.appendChild(words);
            row.appendChild(seg);
            list.appendChild(row);
        });
        box.appendChild(list);
    }

    // "Template page" of the New page row (assist_page_new.php): the page a
    // new page is a copy of; the area proposes nothing while none is chosen.
    function drawTemplate(node, h) {
        var K = h.K;
        var words = h.offer.page_new.words;
        var wrap = K.el('div', 'wsf-assist-template');
        var label = K.el('label', 'pg-field-label', words.template);
        var options = [['', words.template_none]].concat((h.offer.page_new.templates || []).map(function (page) { return [String(page.id), page.label]; }));
        var pick = K.select(options, node.config.template ? String(node.config.template) : '');

        pick.className = 'pg-input pg-input-sm';
        pick.id = 'wsf-assist-template-' + node.id;
        pick.disabled = !h.edit;
        pick.title = words.template_help;
        label.htmlFor = pick.id;
        pick.setAttribute('data-refocus', pick.id);
        pick.addEventListener('change', function () {
            node.config.template = parseInt(pick.value, 10) || 0;
            h.changed();
            h.redraw(pick.id);
        });
        wrap.appendChild(label);
        wrap.appendChild(pick);

        return wrap;
    }

    // "May publish": the job may put its draft page on the site, as a
    // second change after the draft; off unless chosen.
    function drawPublish(box, node, h) {
        var K = h.K;

        if (!h.offer.page_new) {
            return;
        }

        var row = K.el('div', 'wsf-assist-publish mb-3');
        var on = K.form.switchRow('', node.config.publish === true);
        var words = K.el('span', 'wsf-assist-tier3-words', h.offer.page_new.words.publish);

        words.appendChild(K.el('span', 'pg-text-meta', ' · ' + h.offer.page_new.words.publish_help));
        on.row.classList.add('wsf-assist-switch');
        on.row.appendChild(words);
        on.input.disabled = !h.edit;
        on.input.setAttribute('data-refocus', 'assist-publish-' + node.id);
        on.input.addEventListener('change', function () {
            node.config.publish = on.input.checked;
            h.changed();
        });
        row.appendChild(on.row);
        box.appendChild(row);
    }

    // "May change the site after reading from outside": off, such a
    // text or picture waits for a person; off unless chosen.
    function drawOutside(box, node, h) {
        var K = h.K;
        var row = K.el('div', 'wsf-assist-publish mb-3');
        var on = K.form.switchRow('', node.config.outside_texts === true);
        var words = K.el('span', 'wsf-assist-tier3-words', K.t('fl_assist_outside_texts'));

        words.appendChild(K.el('span', 'pg-text-meta', ' · ' + K.t('fl_assist_outside_texts_help')));
        on.row.classList.add('wsf-assist-switch');
        on.row.appendChild(words);
        on.input.disabled = !h.edit;
        on.input.setAttribute('data-refocus', 'assist-outside-' + node.id);
        on.input.addEventListener('change', function () {
            node.config.outside_texts = on.input.checked;
            h.changed();
        });
        row.appendChild(on.row);
        box.appendChild(row);
    }

    // "Changes that cannot be undone": a deletion, a price, an order's
    // status (tier 3), off unless chosen; with it on they are proposed, and
    // applied at once only where the site allows it too.
    function drawTier3(box, node, h) {
        var K = h.K;
        var t = K.t;
        var row = K.el('div', 'wsf-assist-tier3 mb-5');
        var on = K.form.switchRow('', node.config.tier3 === true);
        var words = K.el('span', 'wsf-assist-tier3-words', t('fl_assist_irreversible'));

        // The label and its help wrap as one sentence beside the switch.
        words.appendChild(K.el('span', 'pg-text-meta', ' · ' + t('fl_assist_irreversible_help')));
        on.row.classList.add('wsf-assist-switch');
        on.row.appendChild(words);
        on.input.disabled = !h.edit;
        on.input.setAttribute('data-refocus', 'assist-tier3-' + node.id);
        on.input.addEventListener('change', function () {
            node.config.tier3 = on.input.checked;
            h.changed();
        });
        row.appendChild(on.row);
        row.appendChild(K.el('span', 'pg-pill pg-tone-rose', t('fl_assist_irreversible_pill')));
        box.appendChild(row);
    }

    // The areas that can be narrowed now: a records area by forms, a page
    // area by a folder, translations by languages, each while it is not off.
    function narrowable(node, h) {
        return h.offer.areas.filter(function (area) {
            return ((area.narrow === 'forms') || (area.narrow === 'folder') || ((area.narrow === 'languages') && (h.offer.languages || []).length))
                && (node.config.areas[area.key] !== 'off');
        });
    }

    // A row of toggle chips, one a choice: the chosen ones checked. pick(id)
    // is called with the choice clicked.
    function toggleChips(h, label, choices, chosen, key, pick) {
        var K = h.K;
        var chips = K.el('div', 'wsf-assist-chips mb-3');

        chips.setAttribute('role', 'group');
        chips.setAttribute('aria-label', label);
        choices.forEach(function (choice) {
            var on = chosen.indexOf(choice.id) !== -1;
            var chip = K.lookButton('pg-button pg-button-quiet pg-button-sm', '', on ? 'bi-check-lg' : '');

            chip.appendChild(K.el('span', 'text-truncate', choice.label));
            chip.setAttribute('aria-pressed', on ? 'true' : 'false');
            chip.setAttribute('data-refocus', key + choice.id);
            chip.addEventListener('click', function () {
                pick(choice.id, key + choice.id);
            });
            chips.appendChild(chip);
        });

        return chips;
    }

    // "Scope": what each area is narrowed to as chips, Narrow at their end;
    // Narrow opens the forms to check and the folder to choose.
    function drawScope(box, node, h) {
        var K = h.K;
        var t = K.t;
        var areas = narrowable(node, h);
        var scope = node.config.scope;

        if (!areas.length) {
            return;
        }

        var part = K.el('div', 'mb-5');
        var chips = K.el('div', 'wsf-assist-chips');
        var folderName = function (id) {
            var found = (h.offer.folders || []).filter(function (folder) { return folder.id === id; })[0];

            return found ? found.label.trim() : '#' + id;
        };
        var formName = function (id) {
            var found = (h.forms || []).filter(function (form) { return form.id === id; })[0];

            return found ? found.label : '#' + id;
        };

        part.appendChild(K.el('div', 'pg-field-label', t('fl_assist_scope')));
        areas.forEach(function (area) {
            var narrowed = scope[area.key] || {};

            if (area.narrow === 'folder' && narrowed.folder) {
                var folder = K.lookButton('pg-button pg-button-quiet pg-button-sm', '', 'bi-folder');

                // Page information, Page text and New page are narrowed
                // apart: the chip names its area.
                folder.appendChild(K.el('span', 'text-truncate', folderName(narrowed.folder)));
                folder.appendChild(K.el('span', 'wsf-assist-chip-meta', area.label));
                folder.title = area.label;
                folder.tabIndex = -1;
                folder.setAttribute('aria-disabled', 'true');
                chips.appendChild(folder);
            }

            if (area.narrow === 'languages') {
                (narrowed.languages || []).forEach(function (code) {
                    var language = K.lookButton('pg-button pg-button-quiet pg-button-sm', '', 'bi-translate');

                    language.appendChild(K.el('span', 'text-truncate', code.toUpperCase()));
                    language.title = area.label;
                    language.tabIndex = -1;
                    language.setAttribute('aria-disabled', 'true');
                    chips.appendChild(language);
                });
            }

            if (area.narrow === 'forms') {
                (narrowed.forms || []).forEach(function (id) {
                    var form = K.lookButton('pg-button pg-button-quiet pg-button-sm', '', 'bi-ui-checks');

                    form.appendChild(K.el('span', 'text-truncate', formName(id)));
                    form.title = area.label;
                    form.tabIndex = -1;
                    form.setAttribute('aria-disabled', 'true');
                    chips.appendChild(form);
                });
            }
        });

        // Narrow changes the box: outside editing it stays closed, even when
        // it was left open.
        var open = !!narrowOpen[node.id] && !!h.edit;
        var narrow = K.lookButton('pg-button pg-button-ghost pg-button-sm', t('fl_assist_narrow'), 'bi-plus-lg');

        narrow.setAttribute('aria-expanded', open ? 'true' : 'false');
        narrow.setAttribute('data-refocus', 'assist-narrow-' + node.id);
        narrow.disabled = !h.edit;
        narrow.addEventListener('click', function () {
            narrowOpen[node.id] = !open;
            h.redraw('assist-narrow-' + node.id);
        });
        chips.appendChild(narrow);
        part.appendChild(chips);

        // In the card the forms come first, then the folder, as drawn.
        if (open) {
            part.appendChild(narrowPanel(node, h, areas.filter(function (area) { return area.narrow === 'forms'; })
                .concat(areas.filter(function (area) { return area.narrow !== 'forms'; }))));
        }

        box.appendChild(part);
    }

    // The Narrow card: a records area's forms as chips to check, a page
    // area's folder from the panel's folders, the note, Done.
    function narrowPanel(node, h, areas) {
        var K = h.K;
        var t = K.t;
        var card = K.el('div', 'pg-card-inner wsf-assist-narrow mt-2');
        var scope = node.config.scope;
        var folderHead = false;

        areas.forEach(function (area) {
            var narrowed = scope[area.key] || {};

            if (area.narrow === 'forms') {
                var chips = K.el('div', 'wsf-assist-chips mb-3');
                var chosen = narrowed.forms || [];

                card.appendChild(K.el('div', 'pg-field-label', t('fl_assist_scope_forms')));
                chips.setAttribute('role', 'group');
                chips.setAttribute('aria-label', t('fl_assist_scope_forms'));
                (h.forms || []).forEach(function (form) {
                    var on = chosen.indexOf(form.id) !== -1;
                    var key = 'assist-form-' + form.id + '-' + node.id;
                    var chip = K.lookButton('pg-button pg-button-quiet pg-button-sm', '', on ? 'bi-check-lg' : '');

                    chip.appendChild(K.el('span', 'text-truncate', form.label));
                    chip.setAttribute('aria-pressed', on ? 'true' : 'false');
                    chip.setAttribute('data-refocus', key);
                    chip.addEventListener('click', function () {
                        var list = chosen.filter(function (id) { return id !== form.id; });

                        if (!on) {
                            list.push(form.id);
                        }

                        if (list.length) {
                            scope[area.key] = { forms: list };
                        } else {
                            delete scope[area.key];
                        }

                        h.changed();
                        h.redraw(key);
                    });
                    chips.appendChild(chip);
                });
                card.appendChild(chips);
            }

            // "Translations · only these languages": a chip a target language.
            if (area.narrow === 'languages') {
                var codes = narrowed.languages || [];

                card.appendChild(K.el('div', 'pg-field-label', t('fl_assist_scope_languages')));
                card.appendChild(toggleChips(h, t('fl_assist_scope_languages'), (h.offer.languages || []).map(function (language) {
                    return { id: language.code, label: language.code.toUpperCase() };
                }), codes, 'assist-language-' + node.id + '-', function (code, focus) {
                    var list = codes.filter(function (one) { return one !== code; });

                    if (codes.indexOf(code) === -1) {
                        list.push(code);
                    }

                    if (list.length) {
                        scope[area.key] = { languages: list };
                    } else {
                        delete scope[area.key];
                    }

                    h.changed();
                    h.redraw(focus);
                }));
            }

            if (area.narrow === 'folder') {
                var options = [['', h.K.t('fl_assist_scope_any')]].concat((h.offer.folders || []).map(function (folder) { return [String(folder.id), folder.label]; }));
                var pick = K.select(options, narrowed.folder ? String(narrowed.folder) : '');
                var wrap = K.el('div', 'mb-3');
                var label = K.el('label', 'pg-field-label', area.label);

                // "Pages · only this folder" once, then a choice for each
                // page area, named by its area: each is narrowed apart.
                if (!folderHead) {
                    folderHead = true;
                    card.appendChild(K.el('div', 'pg-field-label', t('fl_assist_scope_folder')));
                }

                pick.className = 'pg-input pg-input-sm';
                pick.id = 'wsf-assist-folder-' + area.key + '-' + node.id;
                label.htmlFor = pick.id;
                pick.setAttribute('data-refocus', pick.id);
                pick.addEventListener('change', function () {
                    var id = parseInt(pick.value, 10) || 0;

                    if (id > 0) {
                        scope[area.key] = { folder: id };
                    } else {
                        delete scope[area.key];
                    }

                    h.changed();
                    h.redraw(pick.id);
                });
                wrap.appendChild(label);
                wrap.appendChild(pick);
                card.appendChild(wrap);
            }
        });

        card.appendChild(K.el('div', 'pg-field-help', t('fl_assist_scope_note')));

        var done = K.lookButton('pg-button pg-button-ghost pg-button-sm mt-2', t('fl_assist_done'), '');

        done.addEventListener('click', function () {
            narrowOpen[node.id] = false;
            h.redraw('assist-narrow-' + node.id);
        });
        card.appendChild(done);

        return card;
    }

    // "Do not touch": the site's entries (marked site, kept), the box's
    // own with ×, the add row that searches by name, the note.
    function drawNever(box, node, h) {
        var K = h.K;
        var t = K.t;
        var part = K.el('div', 'mb-5');
        var chips = K.el('div', 'wsf-assist-chips');

        part.appendChild(K.el('div', 'pg-field-label', t('fl_assist_never')));
        (h.offer.never || []).forEach(function (entry) {
            var chip = K.lookButton('pg-button pg-button-quiet pg-button-sm', '', 'bi-lock');

            chip.appendChild(K.el('span', 'text-truncate', entry.label));
            chip.appendChild(K.el('span', 'wsf-assist-chip-meta', t('fl_assist_never_site')));
            chip.tabIndex = -1;
            chip.setAttribute('aria-disabled', 'true');
            chips.appendChild(chip);
        });
        node.config.never.forEach(function (entry) {
            var label = entry.label || ('#' + entry.id);
            var chip = K.lookButton('pg-button pg-button-quiet pg-button-sm', '', 'bi-lock');

            chip.appendChild(K.el('span', 'text-truncate', label));
            chip.appendChild(K.icon('bi-x'));
            chip.title = label;
            chip.setAttribute('aria-label', t('fl_assist_never_remove', label));
            chip.disabled = !h.edit;
            chip.addEventListener('click', function () {
                node.config.never = neverWithout(node.config.never, entry);
                h.changed();
                h.redraw('assist-never-search-' + node.id);
            });
            chips.appendChild(chip);
        });
        part.appendChild(chips);

        if (h.edit) {
            part.appendChild(neverSearch(node, h));
        }

        part.appendChild(K.el('div', 'pg-field-help mt-1', t('fl_assist_never_note')));
        box.appendChild(part);
    }

    // The add row: a search field and what it found, each a button that adds
    // the record to the box's list.
    function neverSearch(node, h) {
        var K = h.K;
        var t = K.t;
        var wrap = K.el('div', 'wsf-assist-never-add mt-2');
        var input = K.el('input', 'pg-input pg-input-sm');
        var held = searches[node.id] || { q: '', items: [] };
        var results = K.el('div', 'wsf-assist-never-found');
        var timer = null;

        input.type = 'search';
        input.value = held.q;
        input.placeholder = t('fl_assist_never_search');
        input.setAttribute('aria-label', t('fl_assist_never_add'));
        input.setAttribute('data-refocus', 'assist-never-search-' + node.id);
        input.autocomplete = 'off';

        var show = function (items) {
            results.textContent = '';
            items.forEach(function (item) {
                var pick = K.lookButton('pg-button pg-button-ghost pg-button-sm wsf-assist-never-item', '', item.icon || 'bi-file-earmark');

                pick.appendChild(K.el('span', 'text-truncate', item.label));
                pick.appendChild(K.el('span', 'wsf-assist-chip-meta', item.meta || item.type));
                pick.addEventListener('click', function () {
                    node.config.never = neverWith(node.config.never, { type: item.type, id: item.id, label: item.label });
                    searches[node.id] = { q: '', items: [] };
                    h.changed();
                    h.redraw('assist-never-search-' + node.id);
                });
                results.appendChild(pick);
            });
        };

        input.addEventListener('input', function () {
            var q = input.value.trim();

            clearTimeout(timer);
            searches[node.id] = { q: input.value, items: [] };

            if (q.length < 2) {
                show([]);
                return;
            }

            timer = setTimeout(function () {
                K.api('ws_ref_search', { type: 'all', q: q, types: NEVER_TYPES }).then(function (data) {
                    var items = (data.items || []).filter(function (item) { return NEVER_TYPES.indexOf(item.type) !== -1; });

                    if (searches[node.id] && (searches[node.id].q.trim() === q)) {
                        searches[node.id].items = items;
                        show(items);
                    }
                }).catch(function () {
                    show([]);
                });
            }, 250);
        });

        wrap.appendChild(input);
        wrap.appendChild(results);
        show(held.items);

        return wrap;
    }

    window.PGWsFlowAssistPerm = {
        draw: draw,
        presetName: presetName,
        pure: { designHeld: designHeld, levelsOf: levelsOf, presetOf: presetOf, presetLevels: presetLevels, neverWith: neverWith, neverWithout: neverWithout }
    };
}());
