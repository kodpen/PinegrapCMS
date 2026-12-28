/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Memory screen: the general memory, a channel's and the
 * person's own as tabs, the records (a title, a project, a text, tags,
 * pinned, an expiry, who wrote them last) as rows under folding project
 * headings, and the drawer beside them a row opens, which adds, changes and
 * deletes a record or, for whoever only reads that memory, shows it. The
 * Workspace list opens it as a drawer; a channel shows it as its Memory tab
 * where an agent is in it, and opens it from the channel settings elsewhere.
 * Agents see the index of the same entries in every brief
 * (includes/workspace/channel_memory.php).
 *
 * It follows what an assistant writes meanwhile (pg_record_follow.js), and
 * the tab Mine carries the switch "Use my memory".
 *
 * assets/js/workspace.js mounts it through window.PGWsMemory.mount(), or
 * opens it as a drawer with open(); a link marked data-pg-memory (an
 * assistant's "My memory", a card's record) opens that drawer in place. The
 * helpers come through window.PGWsKit. Every text comes from the
 * #ws-config block.
 *
 * Served minified inside assets/js/workspace.min.js (pg_js_bundles(),
 * includes/fn/output.php); after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // A day as the date field takes it (YYYY-MM-DD), in the site's time zone:
    // the server reads the field in that zone.
    function day(unix) {
        return window.PGWsDates.text(unix, 'iso', window.PGWsKit.cfg.timezone);
    }

    function dayShown(unix) {
        return window.PGWsDates.text(unix, 'date', window.PGWsKit.cfg.timezone);
    }

    /**
     * Draws the Memory screen into a node: opened from a channel on that
     * channel's tab, else on the general memory's.
     *
     * @param {HTMLElement} pane
     * @param {object|null} channel the channel as the screen holds it (id),
     *                              null outside a channel
     * @param {object}      [start] opens New record with these (title, text),
     *                              as /memory without a text asks; not named
     *                              fill, which the list's fill() would hide
     * @param {object}      [at]    tab: the tab it opens on, record: the id
     *                              of the record whose drawer opens
     */
    function mount(pane, channel, start, at) {
        var h = window.PGWsKit;

        if (!h || !pane) {
            return;
        }

        var t = h.t;
        var el = h.el;
        var part = h.form;
        var root = el('div', 'ws-memory');
        // The tab that is open: general, channel or person; the server says
        // with each answer which of them this person has here.
        var kind = (at && at.tab) || (channel ? 'channel' : 'general');
        // The tabs this person has here; outside a channel both others until
        // the server has said so.
        var tabs = channel ? [] : ['general', 'person'];
        // The projects already named in each tab, offered when a record is filed.
        var projects = {};
        // Which headings the reader folded, kept while the screen is open.
        var folded = {};
        // The words searched, kept while the screen is open.
        var query = '';
        // Which answer of ws_memory_list is the newest asked for.
        var asked = 0;
        // The record's drawer that is open: its id and what hands it the
        // record as it stands now.
        var opened = null;

        pane.appendChild(root);

        // An assistant wrote a record: the open tab is read again.
        root.setAttribute('data-pg-records', 'memory_record');
        root.pgRecordsList = { again: again };

        // Where a list or a write goes.
        function target(of) {
            return (of === 'general') ? { general: 1 } : ((of === 'person') ? { mine: 1 } : { channel_id: channel.id });
        }

        function iconButton(iconName, label, className) {
            return h.button('pg-icon-button pg-button-sm' + (className ? ' ' + className : ''), '', iconName, label);
        }

        // Who wrote a record last, at its row's end: a person's face, the
        // assistant's mark before the person it worked for, or the
        // application's name.
        function writerNode(entry) {
            var name = entry.updated_by.name || '?';
            var box = el('div', 'ws-memory-writer');
            var faces = entry.via ? [entry.via, entry.writer] : [entry.writer];

            box.title = entry.via ? t('mem_last_via', name, entry.via.name) : name;

            if (entry.writer.app && !entry.writer.avatar) {
                box.appendChild(el('span', 'pg-text-meta', name));
                return box;
            }

            faces.forEach(function (who) {
                box.appendChild(h.avatar(who, '1.5rem'));
            });
            box.appendChild(el('span', 'visually-hidden', box.title));

            return box;
        }

        // Who wrote a record, and who changed it last when it was changed.
        // The assistant is the last writing's, so it stands with that one.
        function writtenLine(entry) {
            var changed = entry.updated_at !== entry.created_at;
            var via = entry.via ? entry.via.name : '';
            var author = entry.author.name || '?';
            var first = (via && !changed) ? t('mem_by_via', author, via, dayShown(entry.created_at)) : t('mem_by', author, dayShown(entry.created_at));

            if (!changed) {
                return first;
            }

            var last = entry.updated_by.name || '?';

            return first + ', ' + (via ? t('mem_changed_via', last, via, dayShown(entry.updated_at)) : t('mem_changed', last, dayShown(entry.updated_at)));
        }

        function rowNode(entry, info) {
            var row = el('div', 'ws-memory-row' + (entry.expired ? ' ws-memory-expired' : ''));
            row.setAttribute('data-ws-memory-id', String(entry.id));
            var pin = el('span', 'ws-memory-pin');

            if (entry.pinned) {
                pin.appendChild(h.icon('bi-pin-angle-fill', 'fg-emphasis-primary'));
                pin.title = t('mem_pin_mark');
                pin.setAttribute('aria-label', t('mem_pin_mark'));
            }

            row.appendChild(pin);

            var main = el('div', 'ws-memory-main');
            var name = el('div', 'ws-memory-name');
            // The name opens the record for the keyboard; the whole row does
            // for the pointer.
            var open = el('button', 'ws-memory-open', entry.title);

            open.type = 'button';
            name.appendChild(open);
            row.addEventListener('click', function (event) {
                if (!event.target.closest('.ws-memory-actions') && !String(window.getSelection())) {
                    form(entry, null, info);
                }
            });

            if (entry.new) {
                name.appendChild(el('span', 'pg-pill pg-tone-blue ms-2', t('mem_new')));
            }

            if (entry.expired) {
                name.appendChild(el('span', 'pg-pill ms-2', t('mem_expired')));
            }

            main.appendChild(name);

            if (entry.first_line) {
                var line = el('div', 'ws-memory-line pg-text-meta', entry.first_line);
                line.title = entry.text || '';
                main.appendChild(line);
            }

            row.appendChild(main);

            var tags = el('div', 'ws-memory-tags');

            entry.tags.forEach(function (tag) {
                tags.appendChild(el('span', 'pg-pill', '#' + tag));
            });

            row.appendChild(tags);

            var when = el('div', 'ws-memory-date pg-text-meta', dayShown(entry.updated_at));
            when.title = writtenLine(entry) + ((entry.expires_at && !entry.expired) ? ' · ' + t('mem_until', dayShown(entry.expires_at)) : '');
            row.appendChild(when);
            row.appendChild(writerNode(entry));

            var actions = el('div', 'ws-memory-actions');

            if (info.can_move) {
                var move = iconButton('bi-box-arrow-up-right', t('mem_move'));
                move.addEventListener('click', function () {
                    h.ask(t('mem_move_ask'), t('mem_move')).then(function (yes) {
                        if (!yes) {
                            return;
                        }

                        h.api('ws_memory_move', { id: entry.id }).then(function () {
                            h.toast(t('mem_moved'));
                            list();
                        }).catch(h.fail);
                    });
                });
                actions.appendChild(move);
            }

            row.appendChild(actions);

            return row;
        }

        // A project's heading, which folds its rows; open unless folded.
        function groupNode(group, info) {
            var key = info.key + ':' + group.project.toLowerCase();
            var box = el('details', 'ws-memory-project');
            var head = el('summary', 'ws-memory-project-head');

            box.open = !folded[key];
            head.appendChild(h.icon('bi-chevron-right', 'ws-memory-chevron'));
            head.appendChild(el('span', 'ws-memory-project-name', group.project || t('mem_no_project')));
            head.appendChild(el('span', 'pg-pill', String(group.entries.length)));
            box.appendChild(head);
            box.addEventListener('toggle', function () {
                folded[key] = !box.open;
            });

            var rows = el('div', 'ws-memory-rows');

            group.entries.forEach(function (entry) {
                rows.appendChild(rowNode(entry, info));
            });

            box.appendChild(rows);

            return box;
        }

        // "Use my memory", with "Paused" beside it while it is off.
        function useNode(on) {
            var box = el('div', 'ws-memory-use');
            var paused = el('span', 'pg-pill', t('mem_paused'));
            var use = part.switchRow(t('mem_use'), on);

            paused.hidden = on;
            box.appendChild(paused);
            box.appendChild(use.row);
            use.input.addEventListener('change', function () {
                var wanted = use.input.checked;

                use.input.disabled = true;
                h.api('ws_memory_use', { on: wanted ? 1 : 0 }).then(function (data) {
                    // Every window of an assistant, and this mark, hear it.
                    document.dispatchEvent(new CustomEvent('pg-assistant-memory', { detail: { on: data.on } }));
                }).catch(function (problem) {
                    use.input.checked = !wanted;
                    h.fail(problem);
                }).then(function () {
                    use.input.disabled = false;
                    use.input.focus();
                });
            });
            box.pgMemoryUse = function (now) {
                use.input.checked = now;
                paused.hidden = now;
            };

            return box;
        }

        // A tab's first line (who reads it and what never goes in; its end is
        // free for what belongs to the whole tab), then its records.
        function partNode(info, searching) {
            var section = el('section', 'ws-memory-part');
            var lead = el('div', 'ws-memory-lead');

            lead.appendChild(el('p', 'pg-text-meta mb-0', t('mem_lead_' + info.key)));

            if (typeof info.use === 'boolean') {
                lead.appendChild(useNode(info.use));
            }

            section.appendChild(lead);

            if (!info.groups.length) {
                var empty = el('div', 'ws-empty');
                empty.appendChild(h.icon(searching ? 'bi-search' : 'bi-bookmark'));
                empty.appendChild(document.createTextNode(searching ? t('mem_search_none') : t({ general: 'mem_general_empty', channel: 'mem_empty', person: 'mem_person_empty' }[info.key])));

                if (!searching) {
                    empty.appendChild(el('div', 'pg-text-meta mt-1', t('mem_example')));
                }

                section.appendChild(empty);
                return section;
            }

            info.groups.forEach(function (group) {
                section.appendChild(groupNode(group, info));
            });

            if (info.more) {
                section.appendChild(el('p', 'ws-memory-more pg-text-meta mb-0', t('mem_search_more')));
            }

            return section;
        }

        // The tabs, the open one pressed; one alone needs no strip.
        function drawTabs(results) {
            var old = root.querySelector('.ws-memory-tabs');

            if (old) {
                old.remove();
            }

            if (tabs.length < 2) {
                return;
            }

            var seg = part.seg(t('tab_memory'), tabs.map(function (key) {
                return [key, t('mem_tab_' + key)];
            }), function (key) {
                if (key !== kind) {
                    kind = key;
                    press();
                    fill(results);
                }
            }, 'ws-memory-tabs');

            function press() {
                Object.keys(seg.items).forEach(function (key) {
                    seg.items[key].setAttribute('aria-pressed', (key === kind) ? 'true' : 'false');
                });
            }

            press();
            root.insertBefore(seg.node, results);
        }

        // The open tab, filled from ws_memory_list with the words searched;
        // an answer overtaken by a newer one is dropped. A refusal is said
        // where the records would stand.
        function fill(results, drawn) {
            var fields = target(kind);
            var mine = ++asked;
            var add = root.querySelector('.ws-memory-add');

            fields.search = query;

            if (channel) {
                fields.channel_id = channel.id;
            }

            add.hidden = true;

            h.api('ws_memory_list', fields).then(function (data) {
                if (mine !== asked) {
                    return;
                }

                var info = data.part;

                // Left alone while they stay the same, or the pressed one
                // would lose the keyboard.
                if (String(tabs) !== String(data.tabs)) {
                    tabs = data.tabs;
                    drawTabs(results);
                }

                // The projects offered by the form: every one, not the hits'.
                if (!data.search) {
                    projects[info.key] = info.groups.map(function (group) { return group.project; }).filter(Boolean);
                }

                add.hidden = !info.can_post;
                add.onclick = function () { form(null, null, info); };
                h.clear(results);
                results.appendChild(partNode(info, !!data.search));

                if (drawn) {
                    drawn(info);
                }
            }).catch(function (problem) {
                if (mine !== asked) {
                    return;
                }

                var refused = el('div', 'ws-empty', (problem && problem.message) ? problem.message : String(problem || ''));

                refused.setAttribute('role', 'alert');

                h.clear(results);
                results.appendChild(refused);
            });
        }

        // A record of the tab as its list has it now, null for none.
        function found(info, id) {
            return info.groups.reduce(function (list, group) {
                return list.concat(group.entries);
            }, []).filter(function (entry) { return entry.id === id; })[0] || null;
        }

        // The open tab read again behind what stands over it: the keyboard's
        // row keeps the focus, and an open drawer takes what changed, but for
        // what is typed in it. In a drawer that is closed nothing is asked: it
        // is drawn anew when it is opened.
        function again() {
            if (!root.getClientRects().length) {
                return;
            }

            var row = root.contains(document.activeElement) ? document.activeElement.closest('.ws-memory-row') : null;
            var id = row ? row.getAttribute('data-ws-memory-id') : '';

            fill(root.querySelector('.ws-memory-results'), function (info) {
                var now = opened ? found(info, opened.id) : null;
                var back = id ? root.querySelector('.ws-memory-row[data-ws-memory-id="' + id + '"] .ws-memory-open') : null;

                if (now) {
                    opened.take(now);
                }

                if (back) {
                    back.focus();
                }
            });
        }

        // The search box and New record, then the open tab; drawn runs once
        // it is on the page.
        function list(drawn) {
            var bar = el('div', 'pg-toolbar ws-pane-toolbar ws-memory-bar');
            var search = el('label', 'pg-input pg-input-sm ws-bar-search');
            var input = el('input', '');
            var results = el('div', 'ws-memory-results');

            h.clear(root);
            search.appendChild(h.icon('bi-search', ''));
            input.type = 'search';
            input.value = query;
            input.placeholder = t('mem_search');
            input.setAttribute('aria-label', t('mem_search'));
            search.appendChild(input);
            bar.appendChild(search);

            var add = h.button('pg-button pg-button-fill pg-button-sm ws-memory-add', t('mem_add'), 'bi-plus-lg');

            add.hidden = true;
            bar.appendChild(add);
            root.appendChild(bar);
            root.appendChild(results);
            drawTabs(results);

            input.addEventListener('input', h.debounce(function () {
                if (input.value.trim() !== query) {
                    query = input.value.trim();
                    fill(results);
                }
            }, 300));

            fill(results, typeof drawn === 'function' ? drawn : null);
        }

        // The rows' tint once a save has listed them again: the saved row
        // is scrolled into view and its ground lit for a moment.
        function showSaved(id) {
            var row = root.querySelector('.ws-memory-row[data-ws-memory-id="' + id + '"]');

            if (!row) {
                return;
            }

            var box = row.closest('details');

            if (box && !box.open) {
                box.open = true;
            }

            row.scrollIntoView({ block: 'nearest' });
            row.classList.remove('ws-memory-row-saved');
            void row.offsetWidth;
            row.classList.add('ws-memory-row-saved');
        }

        // A record's drawer, New record's too: the look's form drawer from
        // the right, so the list, its search words and its folds stay behind
        // it. A refused field is said under that field and the drawer stays
        // open with what was typed; closing it with changed fields asks
        // first. Whoever only reads the memory (info.can_post) gets the
        // fields read only.
        function form(entry, given, info) {
            var old = document.getElementById('ws-memory-form');

            if (old) {
                old.remove();
            }

            given = given || {};

            var node = h.drawer.make('ws-memory-form', entry ? t('mem_edit_title') : t('mem_add'));
            var head = node.querySelector('.drawer-header');
            var heading = node.querySelector('.drawer-title');
            var words = el('div', 'flex-grow-1 min-w-0');
            var body = node.querySelector('.drawer-body');
            var foot = node.querySelector('.drawer-footer');
            var errors = {};
            // Set once the drawer may close without asking: saved, deleted,
            // or the changes given up.
            var leaving = false;

            node.style.setProperty('--pg-drawer-width', '46rem');
            heading.id = 'ws-memory-form-title';
            node.setAttribute('aria-labelledby', heading.id);
            head.classList.add('gap-3', 'p-5');
            words.appendChild(heading);
            words.appendChild(el('p', 'pg-text-meta mb-0 mt-1', t('mem_lead_' + info.key)));
            head.insertBefore(words, head.firstChild);
            body.classList.add('p-5');
            foot.classList.remove('d-none');

            // A field with the line its refusal is said in.
            function add(label, control, help, key) {
                var field = part.field(label, control, help);
                var error = part.error('');

                error.setAttribute('role', 'alert');
                field.appendChild(error);
                errors[key] = error;
                body.appendChild(field);
            }

            var title = part.input('text', entry ? entry.title : (given.title || ''));
            title.maxLength = 150;
            add(t('mem_title'), title, '', 'title');

            var project = part.input('text', entry ? entry.project : '');
            var known = el('datalist');
            known.id = 'ws-mem-projects-' + Math.random().toString(36).slice(2);
            (projects[info.key] || []).forEach(function (name) {
                var option = el('option');
                option.value = name;
                known.appendChild(option);
            });
            project.maxLength = 80;
            project.setAttribute('list', known.id);
            add(t('mem_project'), project, t('mem_project_help'), 'project');
            body.appendChild(known);

            var text = part.textarea(entry ? entry.text : (given.text || ''), 8);
            text.maxLength = 4000;
            add(t('mem_text'), text, '', 'text');

            // The text box grows with what is typed, never below its 8 rows.
            function grow() {
                text.style.height = '';

                if (text.scrollHeight > text.clientHeight) {
                    text.style.height = (text.scrollHeight + text.offsetHeight - text.clientHeight) + 'px';
                }
            }

            text.addEventListener('input', grow);

            var tags = part.input('text', entry ? entry.tags.join(', ') : '');
            tags.maxLength = 400;
            add(t('mem_tags'), tags, t('mem_tags_help'), 'tags');

            var expires = part.input('date', (entry && entry.expires_at) ? day(entry.expires_at) : '');
            // The field holds a day only: left as it was, the stored moment stays.
            add(t('mem_expires'), expires, t('mem_expires_help'), 'expires_at');

            var pinned = part.switchRow(t('mem_pinned'), !!(entry && entry.pinned));
            body.appendChild(pinned.row);

            // A refusal no field owns stands over the fields.
            var error = part.error('');
            error.setAttribute('role', 'alert');
            error.classList.add('mb-3');
            body.insertBefore(error, body.firstChild);

            var written = el('p', 'pg-text-meta mb-0 mt-3', entry ? writtenLine(entry) : '');
            body.appendChild(written);

            // Each field by its key: what it holds, and what the record holds.
            var fields = {
                title: [title, function (of) { return of.title; }],
                project: [project, function (of) { return of.project; }],
                text: [text, function (of) { return of.text; }],
                tags: [tags, function (of) { return of.tags.join(', '); }],
                expires_at: [expires, function (of) { return of.expires_at ? day(of.expires_at) : ''; }]
            };
            var start = {};

            function remember() {
                Object.keys(fields).forEach(function (key) {
                    start[key] = fields[key][0].value;
                });
                start.pinned = pinned.input.checked;
            }

            function touched() {
                return (pinned.input.checked !== start.pinned) || Object.keys(fields).some(function (key) {
                    return fields[key][0].value !== start[key];
                });
            }

            function say(line, message) {
                line.textContent = message;
                line.classList.remove('d-none');
            }

            remember();

            // Somebody saved the record meanwhile: a field left alone takes
            // what is stored now, a typed one keeps its text and says beneath
            // what is stored, and the next save goes over this version.
            function merge(now) {
                Object.keys(fields).forEach(function (key) {
                    var control = fields[key][0];
                    var stored = fields[key][1](now);

                    if (control.value === start[key]) {
                        control.value = stored;

                        if (control === expires) {
                            h.dateShown(control);
                        }
                    } else if ((stored !== start[key]) && (stored !== control.value)) {
                        say(errors[key], t('mem_stored', stored || t('mem_stored_none')));
                    }

                    start[key] = stored;
                });

                if (pinned.input.checked === start.pinned) {
                    pinned.input.checked = now.pinned;
                }

                start.pinned = now.pinned;
                entry = now;
                written.textContent = writtenLine(now);
                grow();
            }

            function close(then) {
                leaving = true;
                h.drawer.hide(node, then);
            }

            var remove = null;

            if (entry && info.can_post) {
                remove = part.remove(t('mem_delete'));
                remove.addEventListener('click', function () {
                    h.ask(t('mem_delete_ask'), t('mem_delete'), true).then(function (yes) {
                        if (!yes) {
                            return;
                        }

                        remove.disabled = true;
                        h.api('ws_memory_delete', { id: entry.id }).then(function () {
                            close(list);
                        }).catch(function (problem) {
                            remove.disabled = false;
                            h.fail(problem);
                        });
                    });
                });
                foot.appendChild(remove);
            }

            var back = h.button('pg-button pg-button-quiet pg-button-sm', info.can_post ? t('mem_cancel') : t('close'));
            back.addEventListener('click', function () { h.drawer.hide(node); });
            foot.appendChild(back);

            var save = part.save(t('mem_save'));

            if (info.can_post) {
                foot.appendChild(save);
            } else {
                body.insertBefore(el('p', 'pg-text-meta mb-3', info.read_only), body.firstChild);
                [title, project, text, tags].forEach(function (control) { control.readOnly = true; });
                pinned.input.disabled = true;
                // The date box draws a control of its own beside the field.
                expires.disabled = true;
            }

            save.addEventListener('click', function () {
                var sent = target(info.key);

                save.disabled = true;
                error.classList.add('d-none');
                Object.keys(errors).forEach(function (key) {
                    errors[key].classList.add('d-none');
                });

                sent.id = entry ? entry.id : 0;
                sent.version = entry ? entry.version : '';
                sent.title = title.value;
                sent.project = project.value;
                sent.text = text.value;
                sent.tags = tags.value;
                sent.expires = expires.value;
                sent.expires_kept = (entry && (expires.value === start.expires_at)) ? 1 : 0;
                sent.pinned = pinned.input.checked ? 1 : 0;

                h.api('ws_memory_save', sent).then(function (data) {
                    var id = (data && data.entry) ? data.entry.id : (entry ? entry.id : 0);

                    h.toast(t('mem_saved'));
                    close(function () {
                        list(function () { showSaved(id); });
                    });
                }).catch(function (problem) {
                    var line = (problem && problem.field && errors[problem.field]) ? errors[problem.field] : error;

                    save.disabled = false;
                    say(line, (problem && problem.message) ? problem.message : String(problem || ''));

                    if (problem && (problem.code === 'memory_changed') && problem.entry) {
                        merge(problem.entry);
                    } else if (problem && (problem.code === 'memory_gone')) {
                        entry = null;
                        remove.remove();
                        written.textContent = '';
                    }

                    line.scrollIntoView({ block: 'nearest' });
                });
            });

            opened = {
                id: entry ? entry.id : 0,
                take: function (now) {
                    if (entry && !leaving && (now.version !== entry.version)) {
                        merge(now);
                    }
                }
            };

            // Esc, the cross or Cancel with changed fields asks first.
            window.pgUI.drawer.on(node, 'hide', function (event) {
                if (leaving || !touched()) {
                    return;
                }

                event.preventDefault();
                h.ask(t('mem_unsaved'), t('mem_discard'), true).then(function (yes) {
                    if (yes) {
                        close();
                    }
                });
            });

            window.pgUI.drawer.on(node, 'hidden', function () {
                opened = null;
                node.remove();

                // Opened over the Memory drawer, which stays open.
                if (document.querySelector('dialog.drawer[open]')) {
                    document.body.classList.add('ws-drawer-open');
                }
            });

            h.drawer.show(node);
            setTimeout(function () {
                grow();

                if (info.can_post) {
                    title.focus();
                }
            }, 50);
        }

        list(function (info) {
            if (!at || !at.record) {
                return;
            }

            var entry = found(info, at.record);

            if (entry) {
                form(entry, null, info);
            } else {
                h.toast(t('mem_not_found'), 'warning');
            }
        });

        if (start) {
            form(null, start, { key: 'channel', can_post: true });
        }
    }

    /**
     * The Memory screen as a drawer, which ws_memory_list refuses to whoever
     * may not read it.
     *
     * @param {object} [at] the address's parts: channel (the channel whose
     *                      memory it is), tab (mine), record
     */
    function open(at) {
        var h = window.PGWsKit;

        if (!h) {
            return;
        }

        var node = h.drawer.make('ws-memory-general', h.t('tab_memory'));
        var body = h.clear(node.querySelector('.drawer-body'));
        var channel = parseInt((at || {}).channel || 0, 10);

        // Wide enough for a row's tags and date beside its name.
        node.style.setProperty('--pg-drawer-width', '48rem');
        node.querySelector('.drawer-footer').classList.add('d-none');
        mount(body, channel ? { id: channel } : null, null, {
            tab: ((at || {}).tab === 'mine') ? 'person' : '',
            record: parseInt((at || {}).record || 0, 10)
        });
        h.drawer.show(node);
    }

    // A link to the Memory screen on a page that has it.
    document.addEventListener('click', function (event) {
        var link = (event.target && event.target.closest) ? event.target.closest('a[data-pg-memory]') : null;

        if (!link || !window.PGWsKit || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }

        var at = {};

        new URL(link.href).searchParams.forEach(function (value, key) { at[key] = value; });
        event.preventDefault();
        open(at);
    });

    // The switch pressed in this tab or in another one.
    document.addEventListener('pg-assistant-memory', function (event) {
        Array.prototype.forEach.call(document.querySelectorAll('.ws-memory-use'), function (box) {
            box.pgMemoryUse(event.detail.on);
        });
    });

    window.PGWsMemory = { mount: mount, open: open };
}());
