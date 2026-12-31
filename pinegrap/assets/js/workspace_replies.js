/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - saved replies on the channel screen: the ; list of the
 * composer (";" and the start of a shortcut suggest the person's replies,
 * then the team's, their {customer} and {order} already filled for the
 * channel by the server) and the drawer that lists, puts in, adds, changes
 * and deletes them.
 *
 * assets/js/workspace.js asks for both through window.PGWsReplies and hands
 * over its own helpers. A personal reply is the person's own; a team reply
 * every member reads, and only a member with the right to manage team
 * replies changes it: the server decides both
 * (includes/workspace/saved_replies.php), the drawer only hides the buttons.
 * Every text comes from the #ws-config block.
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

    // A list read for a channel is used again for this long; the latest
    // order of its customer may change meanwhile.
    var KEEP_MS = 60000;

    // After a failure the list is asked again this much later.
    var AGAIN_MS = 5000;

    // channel id => { at, items, loading }
    var cache = {};

    // What the drawer shows: view counts what it drew, list is set while it
    // is the list. A save that answers late looks here before it draws.
    var shown = { view: 0, list: null };

    // The ; list at the caret, from what is written before it (chips as
    // U+FFFC): ";" and up to 32 letters, digits, - or _ at a line's start,
    // after a space or a chip. Never after a letter or digit, so "a;b" and
    // "&amp;" do not open it. Letters and digits of any script, as
    // ws_saved_reply_shortcut() keeps them (\p{L}\p{N}), so ";café" or a
    // Cyrillic shortcut opens it too. Answers null or { start, word }.
    function at(before) {
        var match = /(^|[\s\uFFFC]);([\p{L}\p{N}_-]{0,32})$/u.exec(before);

        return match ? { start: before.length - match[2].length - 1, word: match[2] } : null;
    }

    // Lower case with the marked Latin letters as their plain ones, so İ,
    // I, ı and i are one letter: the server stores a shortcut through
    // ws_lower(), which keeps "IBAN" as "ıban". workspace.js shares its own
    // foldText() through window.PGWsKit; this copy serves until it has.
    function foldText(value) {
        if (window.PGWsKit && window.PGWsKit.foldText) {
            return window.PGWsKit.foldText(value);
        }

        return String(value || '').toLocaleLowerCase('tr').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/ı/g, 'i').replace(/ł/g, 'l').replace(/đ/g, 'd').replace(/ø/g, 'o')
            .replace(/œ/g, 'oe').replace(/æ/g, 'ae').replace(/ß/g, 'ss').normalize('NFC');
    }

    // The replies a typed word picks: shortcuts starting with it first, then
    // titles holding it, both sides folded (foldText()); at most limit.
    function match(items, word, limit) {
        var typed = foldText(word);
        var first = [];
        var rest = [];

        (items || []).forEach(function (item) {
            if (foldText(item.shortcut).indexOf(typed) === 0) {
                first.push(item);
            } else if (typed !== '' && foldText(item.title).indexOf(typed) !== -1) {
                rest.push(item);
            }
        });

        return first.concat(rest).slice(0, limit);
    }

    // What a row of the ; list shows beside the title: the shortcut, and
    // "Team" for one of the team's.
    function meta(item, t) {
        return ';' + item.shortcut + ((item.scope === 'team') ? ' · ' + t('replies_team') : '');
    }

    // A reply's text on one line, its tags by their names, for a row.
    function preview(item, length) {
        var labels = item.labels || {};
        var text = String(item.text || item.body || '').replace(/<[@#][a-z_]+:[0-9]{1,10}>/g, function (token) {
            return labels[token] || '';
        }).replace(/\s+/g, ' ').trim();

        return (text.length > length) ? text.slice(0, length - 1) + '…' : text;
    }

    // The e-mail, WhatsApp or SMS conversation a box answers, named by
    // data-ws-reply-conversation on the box or around it; 0 for any other.
    function conversationOf(node) {
        var holder = (node && node.closest) ? node.closest('[data-ws-reply-conversation]') : null;

        return holder ? (parseInt(holder.getAttribute('data-ws-reply-conversation'), 10) || 0) : 0;
    }

    // The list for a channel, or null while it is read; done() is called
    // once a list read for the first time is in. An answer to a box's
    // conversation is filled for that conversation's sender, not for the
    // box's channel, whose own customer is somebody else: the conversation
    // is given, or read from the box being written (conversationOf()).
    function cached(channelId, api, done, conversationId) {
        var conversation = (conversationId === undefined)
            ? conversationOf((typeof document !== 'undefined') ? document.activeElement : null)
            : (parseInt(conversationId, 10) || 0);
        var key = conversation ? 'conversation:' + conversation : String(channelId || 0);
        var entry = cache[key];

        if (entry && entry.items && (Date.now() - entry.at < KEEP_MS)) {
            return entry.items;
        }

        if (!entry || !entry.loading) {
            cache[key] = { at: 0, items: entry ? entry.items : null, loading: true };

            api('ws_saved_replies', conversation ? { conversation_id: conversation } : { channel_id: channelId || 0 }).then(function (data) {
                cache[key] = { at: Date.now(), items: data.items || [], loading: false };

                if (done) {
                    done();
                }
            }).catch(function () {
                // What was read before stands, and the list is asked again
                // soon: a failure is not kept as "no replies".
                cache[key] = { at: Date.now() - KEEP_MS + AGAIN_MS, items: (entry && entry.items) || [], loading: false };
            });
        }

        return entry ? entry.items : null;
    }

    // After a change every channel's list is read again.
    function forget() {
        cache = {};
    }

    // The drawer: the person's replies, then the team's, each to put into
    // the box, change or delete, and a form for a new one or a change. The
    // team's part is read-only without the right to manage it.
    function drawer(composer, h) {
        var t = h.t;
        var el = h.el;
        var node = h.offcanvas('ws-replies', t('replies_title'));
        var body = h.clear(node.querySelector('.drawer-body'));
        var footer = h.clear(node.querySelector('.drawer-footer'));
        var channelId = composer.channel ? composer.channel.id : 0;

        footer.classList.add('d-none');

        function list() {
            shown = { view: shown.view + 1, list: list };
            h.clear(body);
            footer.classList.add('d-none');

            var holder = el('div');
            body.appendChild(holder);
            holder.appendChild(el('div', 'small fg-secondary', t('loading')));

            h.api('ws_saved_replies', { channel_id: channelId }).then(function (data) {
                var items = data.items || [];

                h.clear(holder);

                if (!data.ready) {
                    holder.appendChild(el('div', 'small fg-secondary', t('replies_not_ready')));
                    return;
                }

                holder.appendChild(part(items.filter(function (item) { return item.scope !== 'team'; }), 'personal', true, t('replies_mine'), t('reply_new'), t('replies_none')));
                holder.appendChild(part(items.filter(function (item) { return item.scope === 'team'; }), 'team', !!data.manage_team, t('replies_team'), t('reply_new_team'),
                    data.manage_team ? t('replies_team_none') : t('replies_team_none_read')));
            }).catch(function (error) {
                h.clear(holder);
                holder.appendChild(el('div', 'small fg-danger', (error && error.message) || t('error_generic')));
            });
        }

        // One scope's replies under its heading; a new one only where the
        // person may write.
        function part(items, scope, canWrite, heading, addText, noneText) {
            var section = el('div', 'mb-6');
            var head = el('div', 'd-flex align-items-center gap-3 mb-3');

            head.appendChild(el('div', 'fw-semibold flex-grow-1', heading));

            if (canWrite) {
                // The look's button spaces its icon with its own gap.
                var add = h.button('pg-button pg-button-quiet pg-button-sm', '', 'bi-plus-lg');
                add.appendChild(document.createTextNode(addText));
                add.addEventListener('click', function () { form(null, scope); });
                head.appendChild(add);
            }

            section.appendChild(head);

            if (!items.length) {
                section.appendChild(el('div', 'small fg-secondary', noneText));
                return section;
            }

            var group = el('div', 'list-group');

            items.forEach(function (item) {
                group.appendChild(row(item, canWrite));
            });
            section.appendChild(group);

            return section;
        }

        function row(item, canWrite) {
            var line = el('div', 'list-group-item d-flex align-items-start gap-3');
            var text = el('div', 'flex-grow-1 min-w-0');

            text.appendChild(el('div', 'fw-semibold text-truncate', item.title));
            text.appendChild(el('div', 'small fg-secondary', ';' + item.shortcut));
            text.appendChild(el('div', 'small text-truncate', preview(item, 120)));
            line.appendChild(text);

            if (composer.rich && composer.channel && composer.channel.can_post) {
                var use = h.button('pg-icon-button pg-icon-button-sm', '', 'bi-box-arrow-in-down-left', t('reply_use'));
                use.addEventListener('click', function () {
                    h.hideOffcanvas(node, function () {
                        composer.rich.insertStored(0, item.text, item.labels || {});
                        composer.autosize();
                    });
                });
                line.appendChild(use);
            }

            if (!canWrite) {
                return line;
            }

            var edit = h.button('pg-icon-button pg-icon-button-sm', '', 'bi-pencil', t('edit'));
            edit.addEventListener('click', function () { form(item, item.scope); });
            line.appendChild(edit);

            var remove = h.button('pg-icon-button pg-icon-button-sm ws-tool-danger', '', 'bi-trash', t('delete'));
            remove.addEventListener('click', function () {
                h.ask(t('reply_delete_ask', ';' + item.shortcut), t('delete'), true).then(function (yes) {
                    if (!yes) {
                        return;
                    }

                    h.api('ws_saved_reply_delete', { id: item.id, scope: item.scope }).then(function () {
                        forget();
                        h.toast(t('reply_deleted'));
                        list();
                    }).catch(h.fail);
                });
            });
            line.appendChild(remove);

            return line;
        }

        function form(item, scope) {
            var mine = shown.view + 1;

            shown = { view: mine, list: null };
            h.clear(body);

            if (scope === 'team') {
                body.appendChild(el('div', 'small fg-secondary mb-5', t('reply_team_help')));
            }

            var shortcut = el('input', 'pg-input');
            shortcut.type = 'text';
            shortcut.maxLength = 33;
            shortcut.value = item ? ';' + item.shortcut : ';';
            shortcut.setAttribute('autocomplete', 'off');
            body.appendChild(h.formRow(t('reply_shortcut'), shortcut, t('reply_shortcut_help')));

            var title = el('input', 'pg-input');
            title.type = 'text';
            title.maxLength = 100;
            title.value = item ? item.title : '';
            body.appendChild(h.formRow(t('title'), title));

            // The text takes @, # and the lists like the writing box does.
            var wrap = el('div', 'ws-note-compose');
            var field = h.richField(wrap, { placeholder: t('reply_body') });
            var area = null;

            if (field) {
                wrap.appendChild(field.input);
                wrap.appendChild(field.tools(true));
                field.set(item ? item.body : '', item ? item.labels : {});
            } else {
                area = el('textarea', 'pg-input pg-input-sm');
                area.rows = 6;
                area.value = item ? item.body : '';
                wrap.appendChild(area);
            }

            var textRow = el('div', 'mb-5');
            textRow.appendChild(el('div', 'pg-field-label', t('reply_body')));
            textRow.appendChild(wrap);
            textRow.appendChild(el('div', 'form-text', t('reply_body_help')));
            body.appendChild(textRow);

            var error = el('div', 'small fg-emphasis-danger d-none');
            error.setAttribute('role', 'alert');
            body.appendChild(error);

            h.clear(footer).classList.remove('d-none');

            var back = h.button('pg-button pg-button-ghost pg-button-sm', t('cancel'));
            back.addEventListener('click', list);
            footer.appendChild(back);

            var save = h.button('pg-button pg-button-fill pg-button-sm', t('save'));
            footer.appendChild(save);

            save.addEventListener('click', function () {
                save.disabled = true;
                error.classList.add('d-none');

                h.api('ws_saved_reply_save', {
                    id: item ? item.id : 0,
                    scope: scope,
                    shortcut: shortcut.value,
                    title: title.value,
                    body: field ? field.value() : area.value
                }).then(function () {
                    save.disabled = false;
                    forget();
                    h.toast(t('saved'));

                    // Left meanwhile: another form being written stays.
                    if (shown.view === mine) {
                        list();
                    } else if (shown.list) {
                        shown.list();
                    }
                }).catch(function (problem) {
                    save.disabled = false;

                    if (shown.view !== mine) {
                        h.fail(problem);
                        return;
                    }

                    error.textContent = (problem && problem.message) ? problem.message : String(problem || '');
                    error.classList.remove('d-none');
                });
            });

            setTimeout(function () { shortcut.focus(); }, 50);
        }

        list();
        h.showOffcanvas(node);
    }

    window.PGWsReplies = { at: at, match: match, meta: meta, preview: preview, cached: cached, conversationOf: conversationOf, forget: forget, drawer: drawer };
}());
