/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - answering an e-mail conversation by e-mail on the channel
 * screen: the "Reply by e-mail" button under a conversation's card, the
 * drawer the answer is written in (with the ; list of saved replies of
 * assets/js/workspace_replies.js, put in as plain text), and the
 * conversation's status and holder, given to anybody of the channel
 * (includes/workspace/mail_status.php). On the E-mails screen the list,
 * its reading pane and the unread marks (screen()).
 *
 * assets/js/workspace.js draws the conversation and calls in here with its
 * own helpers. Whether a card may be answered is decided by the server
 * (includes/workspace/mail_reply.php) and checked again when the answer is
 * sent; the answer then arrives in the card's thread like any message.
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

    // A button of the look's recipes (.pg-button and its ranks): the
    // button's own gap spaces its icon, so the icon carries no margin.
    function lookButton(h, classes, label, iconName) {
        var button = h.button(classes, label, iconName);
        var mark = button.querySelector('.bi');

        if (mark) {
            mark.classList.remove('me-1');
        }

        return button;
    }

    // The drawer: whom the answer goes to, Reply to all, Cc and Bcc, the
    // answer, its files, Send. The server says first whom it goes to and
    // whom Reply to all adds (ws_mail_reply_form); the answer then leaves
    // through the mail queue like a new mail (ws_mail_reply, mail_send.php)
    // and reads Waiting to be sent or Not sent until it has left. A draft
    // fills the answer; nothing leaves before the member presses Send. all:
    // Reply to all is on from the start.
    // Reply by e-mail, on the card and in the E-mails pane alike. A box that
    // cannot send (switched off, deleted, no sending server) keeps the
    // button, disabled, with the server's reason printed beside it
    // (ws_mail_reply_off()); the answer's own check stays on the server.
    // Returns what to insert: the button, or the button and its reason.
    function replyButton(h, classes, off, click) {
        var button = lookButton(h, classes, h.t('mail_reply'), 'bi-reply');

        if (!off) {
            button.addEventListener('click', click);
            return button;
        }

        var place = document.createDocumentFragment();
        var note = h.el('span', 'small fg-secondary ms-2', off);

        note.id = 'ws-mail-reply-off-' + Math.random().toString(36).slice(2, 8);
        button.disabled = true;
        button.setAttribute('aria-describedby', note.id);
        place.appendChild(button);
        place.appendChild(note);

        return place;
    }

    function replyForm(message, view, h, draft, all) {
        h.api('ws_mail_reply_form', { conversation_id: message.mail_reply }).then(function (data) {
            answerForm(message.mail_reply, data, view, h, draft, all, message.mail_seen);
        }).catch(function (error) {
            h.fail(error);
        });
    }

    function answerForm(conversation, data, view, h, draft, all, already) {
        // A draft kept on the server fills the answer and its copies; Send
        // then deletes it (mail_drafts_screen.php).
        var kept = (draft && typeof draft === 'object') ? draft : null;

        draft = kept ? kept.text : draft;

        var t = h.t;
        var el = h.el;
        var node = h.offcanvas('ws-mail-reply', t('mail_reply'));
        var body = h.clear(node.querySelector('.drawer-body'));
        var footer = h.clear(node.querySelector('.drawer-footer'));
        var others = data.others || [];
        // Files the browser still holds for a mail taken back with Undo.
        var files = (kept && kept.uploads) ? kept.uploads.slice() : [];
        var form = el('form', 'ws-mail-answer');
        var everyone = null;

        node.querySelector('.drawer-title').textContent = t('mail_reply');
        footer.classList.remove('d-none');
        form.noValidate = true;
        form.addEventListener('submit', function (event) {
            event.preventDefault();
        });
        body.appendChild(form);
        form.appendChild(el('div', 'small fg-secondary mb-3', t('mail_reply_to', data.name ? data.name + ' <' + data.to + '>' : data.to)));

        // The address is one its account has not confirmed.
        if (data.sender_note) {
            form.appendChild(el('div', 'small fg-secondary mb-3 ws-mail-sender-note', data.sender_note));
        }

        // The account has another address now (ws_mail_answer_form()).
        if (data.notice) {
            form.appendChild(el('div', 'alert theme-warning small mb-5', data.notice));
        }

        function addresses(name, label) {
            var field = el('input', 'pg-input pg-input-sm');

            field.type = 'text';
            field.name = name;
            field.autocomplete = 'off';
            field.inputMode = 'email';
            field.spellcheck = false;
            field.setAttribute('autocapitalize', 'off');

            return { field: field, row: h.formRow(label, field, t('mail_new_addresses')) };
        }

        var cc = addresses('cc', t('mail_new_cc'));
        var bcc = addresses('bcc', t('mail_new_bcc'));

        suggest(h, cc.field);
        suggest(h, bcc.field);
        var copies = el('div', 'ws-mail-new-copies');
        var showCopies = lookButton(h, 'pg-button pg-button-ghost pg-button-sm ws-mail-new-cc-toggle', t('mail_new_cc_bcc'), 'bi-plus-lg');

        function setCopies(open) {
            copies.hidden = !open;
            showCopies.hidden = open;
        }

        // Reply to all: the answered mail's other people as copies, taken
        // out of Cc again when it is switched off.
        if (others.length) {
            var allRow = el('div', 'form-field mb-3');

            everyone = el('input', 'check');
            everyone.type = 'checkbox';
            everyone.id = h.nextId('ws-mail-reply-all-');

            var allLabel = el('label', '', t('mail_reply_all'));

            allLabel.htmlFor = everyone.id;
            allRow.appendChild(everyone);
            allRow.appendChild(allLabel);
            form.appendChild(allRow);
            form.appendChild(el('div', 'small fg-secondary mb-3 text-break', t('mail_reply_all_to', others.join(', '))));
            everyone.addEventListener('change', function () {
                var typed = cc.field.value.split(/[\s,;]+/).filter(function (address) {
                    return address && (others.indexOf(address.toLowerCase()) === -1);
                });

                cc.field.value = (everyone.checked ? others.concat(typed) : typed).join(', ');
                setCopies(!!(cc.field.value || bcc.field.value));
            });
        }

        form.appendChild(showCopies);
        copies.appendChild(cc.row);
        copies.appendChild(bcc.row);
        form.appendChild(copies);
        showCopies.addEventListener('click', function () {
            setCopies(true);
            cc.field.focus();
        });

        var body = mailText(h, view, draft || '', t('mail_reply_text'), false);
        var text = body.input;
        // The ; list fills {customer} and {order} for this conversation's
        // sender (PGWsReplies.cached()), not for the box's channel.
        body.node.setAttribute('data-ws-reply-conversation', String(parseInt(conversation, 10) || 0));
        text.id = h.nextId('ws-mail-reply-');

        var box = el('div', 'ws-mail-reply-box position-relative');
        box.appendChild(body.node);
        form.appendChild(h.formRow(t('mail_reply_text'), box, t('mail_reply_hint')));

        // The writer's lines and the mailbox's Signature, as the answer carries them.
        if (data.box) {
            var signature = el('div', 'ws-mail-new-signature small fg-secondary');

            signature.appendChild(el('div', '', t('mail_new_signature')));
            signature.appendChild(el('div', 'ws-mail-new-signature-text', signatureLines(data.writer, data.own_signature, data.box)));
            box.parentNode.appendChild(signature);
        }

        // The writing box offers them itself; the text area's own list.
        if (!body.rich) {
            savedReplies(text, box, view, h, conversation);
        }

        // Send later (mail_later.php).
        var later = laterField(h);

        form.appendChild(later.node);

        // Remind me if no answer comes (mail_remind.php).
        var noAnswer = noAnswerField(h);

        form.appendChild(noAnswer.node);

        // Files, as New e-mail takes them: from Files or the computer.
        var list = el('ul', 'ws-mail-new-files list-unstyled mb-0');
        var library = [];
        var fileRow = h.formRow(t('mail_new_files'), filesField(h, data.file_field, library, files, function () {
            fileRows(h, list, [library, files]);
        }), t('mail_new_files_hint'));

        fileRow.appendChild(list);
        form.appendChild(fileRow);
        draftKept(h, kept, library, box, function () {
            fileRows(h, list, [library, files]);
        });

        var send = lookButton(h, 'pg-button pg-button-fill', t('mail_reply_send'), 'bi-send');
        // The newest mail the writer had before them: the server says when
        // the customer or a colleague wrote since.
        var seen = (kept && kept.seen) || already || data.seen || 0;

        function sendAnswer(anyway) {
            if (!body.value().trim()) {
                body.focus();
                return;
            }

            send.disabled = true;
            domainWarningClear(footer);

            var post = { conversation_id: conversation, cc: cc.field.value, bcc: bcc.field.value, text: body.value() };

            if (seen) {
                post.seen = seen;
            }

            if (noAnswer.value()) {
                post.remind_days = noAnswer.value();
            }

            if (later.value()) {
                post.send_later = later.value();
            } else {
                // Undo send: the mail waits a few seconds (mail_later.php).
                post.undo = 1;
            }

            if (kept) {
                post.draft_id = kept.id;
            }

            if (library.length) {
                post.file_ids = library.map(function (file) { return file.id; }).join(',');
            }

            if (body.rich) {
                post.format = 'markup';
            }

            if (anyway) {
                post.send_anyway = 1;
            }

            var sentFiles = { library: library.slice(), uploads: files.slice() };

            formPost(h, 'ws_mail_reply', post, files).then(function (result) {
                h.hideOffcanvas(node);
                view.sync();

                if (result.undo) {
                    undoLine(h, result, function (back) {
                        view.sync();
                        replyForm({ mail_reply: back.conversation_id }, view, h, undoDraft(back, sentFiles.library, sentFiles.uploads));
                    });
                    return;
                }

                h.toast(result.state === 'failed' ? t('mail_new_failed') : (result.state === 'later' ? t('mail_later_set') : t('mail_new_sent')), result.state === 'failed' ? 'warning' : 'success');
            }).catch(function (error) {
                send.disabled = false;

                if (error.code === 'unknown_domain') {
                    domainWarning(h, footer, error.message, function () { sendAnswer(true); }, cc.field.value ? cc.field : bcc.field);
                    return;
                }

                if (error.code === 'moved') {
                    // Send anyway answers what was just told, nothing newer.
                    domainWarning(h, footer, error.message, function () {
                        seen = error.seen;
                        sendAnswer(anyway);
                    }, body, h.t('mail_keep_writing'));
                    return;
                }

                h.fail(error);
            });
        }

        send.addEventListener('click', function () {
            sendAnswer(false);
        });

        // While a time is set, Send says it sends later.
        later.onChange(function (on) {
            relabel(h, send, on ? t('mail_later') : t('mail_reply_send'), on ? 'bi-clock' : 'bi-send');
        });

        footer.appendChild(send);

        if (kept) {
            cc.field.value = kept.cc || '';
            bcc.field.value = kept.bcc || '';
            footer.insertBefore(draftSave(h, kept, function () {
                return { cc: cc.field.value, bcc: bcc.field.value, text: body.value(), format: body.rich ? 'markup' : '', file_ids: draftFileIds(library) };
            }), send);
        }

        setCopies(!!(cc.field.value || bcc.field.value));

        if (all && everyone) {
            everyone.checked = true;
            everyone.dispatchEvent(new Event('change'));
        }

        h.showOffcanvas(node);
        body.focus();
    }

    // Recipient suggestions under an address field: the word after the last
    // comma (two characters at least) is asked of the server, which answers
    // the contacts the person may open and the addresses their mailboxes
    // know, a bounced one marked. Arrow keys move, Enter or a click takes
    // the address in place of the word, Escape closes.
    function suggest(h, field) {
        var t = h.t;
        var el = h.el;
        var host = el('div', 'ws-mail-suggest-host');
        var picker = el('div', 'ws-picker ws-mail-suggest');
        var list = el('div', 'ws-picker-list');
        var items = [];
        var index = -1;
        var timer = 0;
        var asked = 0;
        var id = 'ws-mail-suggest-' + field.name + '-' + Math.random().toString(36).slice(2, 8);

        field.parentNode.insertBefore(host, field);
        host.appendChild(field);
        host.appendChild(picker);
        picker.appendChild(list);
        picker.id = id;
        picker.hidden = true;
        picker.setAttribute('role', 'listbox');
        picker.setAttribute('aria-label', t('mail_suggest_label'));
        // A press anywhere in the list keeps the focus in the field, whose
        // blur closes it.
        picker.addEventListener('mousedown', function (event) {
            event.preventDefault();
        });
        field.setAttribute('role', 'combobox');
        field.setAttribute('aria-autocomplete', 'list');
        field.setAttribute('aria-controls', id);
        field.setAttribute('aria-expanded', 'false');

        function close() {
            picker.hidden = true;
            items = [];
            index = -1;
            field.setAttribute('aria-expanded', 'false');
            field.removeAttribute('aria-activedescendant');
        }

        function mark(next) {
            index = next;
            Array.prototype.forEach.call(list.children, function (row, at) {
                row.classList.toggle('active', at === index);
                row.setAttribute('aria-selected', at === index ? 'true' : 'false');

                if (at === index) {
                    field.setAttribute('aria-activedescendant', row.id);
                }
            });
        }

        // The typed word gives way to the address, and the next one may follow.
        function take(item) {
            var value = field.value;
            var cut = Math.max(value.lastIndexOf(','), value.lastIndexOf(';'));
            var head = (cut === -1) ? '' : value.slice(0, cut + 1) + ' ';

            field.value = head + item.address + ', ';
            close();
            field.focus();
            field.dispatchEvent(new Event('input', { bubbles: true }));
        }

        function draw(found) {
            h.clear(list);
            items = found;

            if (!items.length) {
                close();
                return;
            }

            items.forEach(function (item, at) {
                var row = el('div', 'ws-picker-item');
                var text = el('span', 'ws-picker-text');

                row.id = id + '-' + at;
                row.setAttribute('role', 'option');
                text.appendChild(el('span', 'ws-picker-label', item.name || item.address));

                if (item.name) {
                    text.appendChild(el('span', 'ws-picker-detail', item.address));
                }

                row.appendChild(text);

                if (item.bounced) {
                    row.appendChild(el('span', 'pg-pill pg-tone-rose', t('mail_suggest_bounced')));
                }

                // Taken before the field loses its focus.
                row.addEventListener('mousedown', function (event) {
                    event.preventDefault();
                    take(item);
                });
                list.appendChild(row);
            });

            picker.hidden = false;
            field.setAttribute('aria-expanded', 'true');
            mark(0);
        }

        field.addEventListener('input', function (event) {
            if (event.isTrusted === false) {
                return;
            }

            window.clearTimeout(timer);

            var value = field.value;
            var word = value.split(/[,;]/).pop().trim();

            if (word.length < 2) {
                close();
                return;
            }

            timer = window.setTimeout(function () {
                var mine = ++asked;

                h.api('ws_mail_suggest', { q: value }).then(function (data) {
                    // Only the answer to the latest word is drawn.
                    if (mine === asked && field.value === value) {
                        draw(data.items || []);
                    }
                }).catch(close);
            }, 200);
        });

        field.addEventListener('keydown', function (event) {
            if (picker.hidden || !items.length) {
                return;
            }

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                mark((index + (event.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length);
            } else if (event.key === 'Enter' && index > -1) {
                event.preventDefault();
                take(items[index]);
            } else if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                close();
            }
        });

        field.addEventListener('blur', close);
    }

    // The files a form sends, each group's in order, each with a button that
    // takes it out of its group.
    function fileRows(h, list, groups) {
        h.clear(list);
        groups.forEach(function (group) {
            group.forEach(function (file, index) {
                var row = h.el('li', 'd-flex align-items-center gap-2 small mt-2');
                var drop = h.button('pg-icon-button pg-icon-button-sm', '', 'bi-x-lg', h.t('mail_new_remove') + ': ' + file.name);

                row.appendChild(h.icon('bi-paperclip'));
                row.appendChild(h.el('span', 'text-truncate', file.name));
                drop.addEventListener('click', function () {
                    group.splice(index, 1);
                    fileRows(h, list, groups);
                });
                row.appendChild(drop);
                list.appendChild(row);
            });
        });
    }

    // A saved reply as plain text for an e-mail: its tags by their names
    // (the server's labels), its lines kept. {customer} and {order} were
    // already filled for the channel by the server.
    function plain(item) {
        var labels = item.labels || {};

        return String(item.text || item.body || '').replace(/<[@#][a-z_]+:[0-9]{1,10}>/g, function (token) {
            return labels[token] || '';
        });
    }

    // The Files field of a mail's forms: the panel's picker field over Files
    // (the server's file_field, as WhatsApp's answer has it), each pick
    // joining the list under it and the field emptied for the next; "Upload
    // from your computer" opens the browser's chooser without drawing its
    // own control. picked: { id, name } of Files; uploads: File objects.
    function filesField(h, markup, picked, uploads, redraw) {
        var wrap = h.el('div', 'ws-mail-files');

        if (markup) {
            var field = h.el('div', 'ws-mail-files-pick');

            field.innerHTML = markup;
            wrap.appendChild(field);

            var value = field.querySelector('[data-pg-picker-value]');
            var root = field.querySelector('[data-pg-picker-field]');

            if (value) {
                value.addEventListener('change', function () {
                    var id = parseInt(value.value, 10) || 0;
                    var input = field.querySelector('.pg-pfield-input');

                    if (id <= 0) {
                        return;
                    }

                    if (!picked.some(function (file) { return file.id === id; })) {
                        picked.push({ id: id, name: (input && input.value) || ('#' + id) });
                        redraw();
                    }

                    // The field's own clear, else by hand: the next pick starts empty.
                    if (root && root.pgPickerField) {
                        root.pgPickerField.set(null);
                    } else {
                        value.value = '';

                        if (input) {
                            input.value = '';
                        }

                        if (root) {
                            root.classList.add('is-empty');
                        }
                    }
                });
            }
        }

        var chooser = h.el('input');
        var upload = h.button('pg-button pg-button-quiet pg-button-sm mt-2', h.t('mail_upload'), 'bi-upload');

        chooser.type = 'file';
        chooser.multiple = true;
        chooser.hidden = true;
        upload.addEventListener('click', function () {
            chooser.click();
        });
        chooser.addEventListener('change', function () {
            Array.prototype.forEach.call(chooser.files || [], function (file) {
                uploads.push(file);
            });
            chooser.value = '';
            redraw();
        });
        wrap.appendChild(chooser);
        wrap.appendChild(upload);

        return wrap;
    }

    // The text of a written mail: the Workspace's writing box (bold, italic,
    // links, lists and a quote, ";" for a saved reply, @ and # as in a
    // channel), posted as its markup with format "markup", which the server
    // turns into the mail's HTML and text parts (ws_mail_markup_parts()).
    // Where the box is missing (plain), a text area as before.
    function mailText(h, view, value, label, plain) {
        var wrap = h.el('div', 'ws-mail-rich');
        var field = (!plain && h.richField && window.PGWsEditor) ? h.richField(wrap, {}) : null;

        if (!field) {
            var area = h.el('textarea', 'pg-input');

            area.name = 'text';
            area.rows = 10;
            area.maxLength = 50000;
            area.value = value || '';
            wrap.appendChild(area);

            return {
                node: wrap, input: area, rich: false,
                value: function () { return area.value; },
                set: function (text) { area.value = text || ''; },
                focus: function () { area.focus(); }
            };
        }

        // The channel's ";" saved replies, read for the channel the mail is in.
        field.savedReplies = true;
        field.channel = (view && view.channel) ? view.channel : null;
        field.input.setAttribute('aria-label', label);
        field.input.classList.add('form-control');
        wrap.appendChild(field.input);
        wrap.appendChild(window.PGWsEditor.toolbar(field.rich, ['bold', 'italic', 'link', 'bullets', 'numbers', 'quote'], { className: 'ws-mail-rich-tools' }));

        if (value) {
            field.set(value);
        }

        return {
            node: wrap, input: field.input, rich: true,
            value: function () { return field.value(); },
            set: function (text) { field.set(text || ''); },
            focus: function () { field.input.focus(); }
        };
    }

    // The ; list of the person's saved replies under the answer, as in the
    // channel's composer (window.PGWsReplies): ";" and the start of a
    // shortcut suggest them, a pick puts the reply in as plain text in
    // place of ";word". Arrows move, Enter or Tab picks, Escape leaves
    // that ";" alone. {customer} and {order} are filled for the sender of
    // the conversation answered.
    function savedReplies(text, box, view, h, conversation) {
        var R = window.PGWsReplies;

        if (!R || !h.cfg || !h.cfg.saved_replies) {
            return;
        }

        var channelId = view.channel ? view.channel.id : 0;
        var list = null;
        var items = [];
        var active = 0;
        var semi = null;
        // The ; Escape closed, by its place: it does not open again.
        var skip = -1;

        function close() {
            if (list && list.parentNode) {
                list.parentNode.removeChild(list);
            }

            list = null;
            items = [];
        }

        function mark() {
            Array.prototype.forEach.call(list.querySelectorAll('.ws-picker-item'), function (row, index) {
                row.classList.toggle('active', index === active);
            });
        }

        function pick(item) {
            var caret = text.selectionStart;
            var start = semi.start;
            var value = plain(item);

            close();
            text.focus();
            text.setSelectionRange(start, caret);

            // insertText keeps the browser's undo; setRangeText where it is gone.
            if (!document.execCommand || !document.execCommand('insertText', false, value)) {
                text.setRangeText(value, start, caret, 'end');
            }
        }

        function draw() {
            close();
            list = h.el('div', 'ws-picker');
            var inner = h.el('div', 'ws-picker-list');
            // A press anywhere in the list keeps the caret in the answer,
            // whose blur closes it.
            list.addEventListener('mousedown', function (event) {
                event.preventDefault();
            });

            items.forEach(function (item, index) {
                var row = h.el('button', 'ws-picker-item');
                row.type = 'button';
                row.appendChild(h.icon('bi-chat-square-quote'));
                row.appendChild(h.el('span', 'ws-picker-label', item.title));
                // ";shortcut · Team" for a team reply, as the composer's list.
                row.appendChild(h.el('span', 'ws-picker-meta', R.meta(item, h.t)));
                row.title = R.preview(item, 160);
                // Keep the caret in the answer until the pick.
                row.addEventListener('mousedown', function (event) {
                    event.preventDefault();
                });
                row.addEventListener('click', function () {
                    pick(item);
                });

                if (index === active) {
                    row.classList.add('active');
                }

                inner.appendChild(row);
            });

            list.appendChild(inner);
            box.appendChild(list);
        }

        function check() {
            var caret = text.selectionStart;

            semi = (caret === text.selectionEnd && document.activeElement === text) ? R.at(text.value.slice(0, caret)) : null;

            if (!semi || semi.start === skip) {
                close();
                return;
            }

            var replies = R.cached(channelId, h.api, check, conversation || 0);
            var found = R.match(replies || [], semi.word, 8);

            if (!found.length) {
                close();
                return;
            }

            items = found;
            active = 0;
            draw();
        }

        text.addEventListener('input', function () {
            if (skip >= text.value.length || text.value.charAt(skip) !== ';') {
                skip = -1;
            }

            check();
        });
        text.addEventListener('click', check);
        text.addEventListener('blur', close);
        text.addEventListener('keydown', function (event) {
            if (!list || !items.length || event.isComposing) {
                return;
            }

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                active = (active + (event.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length;
                mark();
            } else if (event.key === 'Enter' || event.key === 'Tab') {
                event.preventDefault();
                pick(items[active]);
            } else if (event.key === 'Escape') {
                // The drawer stays open; only the list closes.
                event.preventDefault();
                event.stopPropagation();
                skip = semi ? semi.start : -1;
                close();
            }
        });
    }

    // The GSM 03.38 default alphabet (one place each) and its extension
    // (two places each): the twin of pg_sms_gsm_chars() and
    // pg_sms_gsm_extension_chars() (includes/fn/sms_reply.php).
    var SMS_GSM = '@\u00a3$\u00a5\u00e8\u00e9\u00f9\u00ec\u00f2\u00c7\n\u00d8\u00f8\r\u00c5\u00e5\u0394_\u03a6\u0393\u039b\u03a9\u03a0\u03a8\u03a3\u0398\u039e'
        + '\u00c6\u00e6\u00df\u00c9 !"#\u00a4%&\'()*+,-./0123456789:;<=>?\u00a1ABCDEFGHIJKLMNOPQRSTUVWXYZ\u00c4\u00d6\u00d1\u00dc\u00a7\u00bf'
        + 'abcdefghijklmnopqrstuvwxyz\u00e4\u00f6\u00f1\u00fc\u00e0';
    var SMS_GSM_EXTENSION = '^{}\\[~]|\u20ac\f';

    // The length of an SMS text and the messages it makes, as
    // pg_sms_parts() counts it: GSM-7 (160, then 153 a part) while every
    // character is in the alphabet, else UCS-2 in UTF-16 units (70, then 67).
    function smsParts(text) {
        var plain = String(text).replace(/\r\n?/g, '\n').replace(/\t/g, ' ').replace(/[\x00-\x08\x0B-\x1F\x7F]/g, '').trim();
        var gsm = true;
        var units = 0;

        Array.from(plain).forEach(function (char) {
            if (!gsm) {
                return;
            }

            if (SMS_GSM.indexOf(char) !== -1) {
                units++;
            } else if (SMS_GSM_EXTENSION.indexOf(char) !== -1) {
                units += 2;
            } else {
                gsm = false;
            }
        });

        if (!gsm) {
            units = plain.length;
        }

        var single = gsm ? 160 : 70;
        var perPart = units > single ? (gsm ? 153 : 67) : single;
        var parts = units === 0 ? 0 : Math.ceil(units / perPart);

        return { encoding: gsm ? 'gsm' : 'ucs2', units: units, parts: parts, per_part: perPart, left: Math.max(1, parts) * perPart - units };
    }

    // Reply by WhatsApp or by SMS: whom it goes to and the time left (the
    // customer's 24 hours, or 7 days after their last SMS), asked of the
    // server first (ws_whatsapp_reply_form, ws_sms_reply_form); the answer
    // then waits in its queue (mail_phone.php) and reads Waiting to be sent
    // or Not sent until it left. An SMS answer is text only and counts the
    // messages it makes.
    function whatsappForm(message, view, h, sms) {
        var conversation = sms ? message.sms_reply : message.whatsapp_reply;

        h.api(sms ? 'ws_sms_reply_form' : 'ws_whatsapp_reply_form', { conversation_id: conversation }).then(function (data) {
            whatsappAnswer(conversation, data, view, h, sms);
        }).catch(function (error) {
            h.fail(error);
        });
    }

    // Inside the 24 hours: the answer and one file of Files (its words the
    // caption); after them: an approved template, its preview and a field per
    // variable. Both go through ws_whatsapp_reply as a form.
    function whatsappAnswer(conversation, data, view, h, sms) {
        var t = h.t;
        var el = h.el;
        var title = t(sms ? 'sms_reply' : 'wa_reply');
        var node = h.offcanvas('ws-wa-reply', title);
        var body = h.clear(node.querySelector('.drawer-body'));
        var footer = h.clear(node.querySelector('.drawer-footer'));
        var form = el('form', 'ws-wa-answer');
        var open = data.seconds > 0;
        var templates = data.templates || [];
        var send = lookButton(h, 'pg-button pg-button-fill', t(sms ? 'sms_reply_send' : 'wa_reply_send'), sms ? 'bi-chat-dots' : 'bi-whatsapp');
        var post;

        node.querySelector('.drawer-title').textContent = title;
        footer.classList.remove('d-none');
        form.noValidate = true;
        form.addEventListener('submit', function (event) {
            event.preventDefault();
        });
        body.appendChild(form);
        form.appendChild(el('div', 'small fg-secondary mb-1', t('wa_reply_to', data.name ? data.name + ' (' + data.to + ')' : data.to)));
        form.appendChild(el('div', 'small fg-secondary mb-3', data.window));

        // The number may be somebody else's now; the answer can still go.
        if (data.number_left) {
            form.appendChild(el('p', 'small mb-3', data.number_left));
        }

        if (open) {
            post = whatsappText(form, data, view, h, sms, conversation);
        } else if (templates.length) {
            post = whatsappTemplate(form, templates, h);
        } else {
            form.appendChild(el('p', 'small mb-0', t('wa_reply_no_templates')));
            h.showOffcanvas(node);
            return;
        }

        send.addEventListener('click', function () {
            var request = post();

            if (!request) {
                return;
            }

            send.disabled = true;
            request.fields.conversation_id = conversation;

            formPost(h, sms ? 'ws_sms_reply' : 'ws_whatsapp_reply', request.fields, request.files).then(function (result) {
                h.hideOffcanvas(node);
                h.toast(result.state === 'failed' ? t('wa_reply_failed') : t(sms ? 'sms_reply_sent' : 'wa_reply_sent'), result.state === 'failed' ? 'warning' : 'success');
                view.sync();
            }).catch(function (error) {
                send.disabled = false;
                h.fail(error);
            });
        });

        footer.appendChild(send);
        h.showOffcanvas(node);
    }

    // The answer's words, the saved replies and one file of Files in the
    // panel's file field (pg_picker_field(), its markup from the server).
    // An SMS answer has no file field and counts its length and parts.
    // Returns what the send posts, or null after pointing at what is missing.
    function whatsappText(form, data, view, h, sms, conversation) {
        var t = h.t;
        var el = h.el;
        var text = el('textarea', 'pg-input');

        text.id = h.nextId('ws-wa-reply-');
        text.name = 'text';
        text.rows = 8;
        text.maxLength = data.max || 4096;

        var box = el('div', 'ws-mail-reply-box position-relative');
        box.appendChild(text);
        form.appendChild(h.formRow(t('wa_reply_text'), box, t(sms ? 'sms_reply_hint' : 'wa_reply_hint')));
        savedReplies(text, box, view, h, conversation);

        if (sms) {
            var count = el('div', 'small fg-secondary mb-1');
            var kind = el('div', 'small fg-secondary');
            var counted = function () {
                var parts = smsParts(text.value);

                count.textContent = t('sms_reply_count', Array.from(text.value.trim()).length, text.maxLength, parts.parts);
                kind.textContent = t(parts.encoding === 'gsm' ? 'sms_reply_gsm' : 'sms_reply_ucs2');
            };

            count.setAttribute('aria-live', 'polite');
            text.setAttribute('aria-describedby', count.id = h.nextId('ws-sms-count-'));
            text.addEventListener('input', counted);
            form.appendChild(count);
            form.appendChild(kind);
            counted();
        }

        var value = null;

        if (data.file_field) {
            var field = el('div');

            field.innerHTML = data.file_field;
            form.appendChild(h.formRow(t('wa_reply_file'), field, t('wa_reply_file_hint')));
            value = field.querySelector('[data-pg-picker-value]');
        }

        setTimeout(function () {
            text.focus();
        }, 0);

        return function () {
            var file = value ? value.value : '';

            if (!text.value.trim() && !file) {
                text.focus();
                return null;
            }

            return { fields: { text: text.value, file_id: file }, files: [] };
        };
    }

    // A template's text as WhatsApp draws it: *bold*, _italic_, ~strike~,
    // each variable as its typed value, or its name while it is empty, in a
    // mark.
    function whatsappFormat(source, part, values, names, offer) {
        var marks = [];
        var html = String(source || '').replace(/\{\{\s*([a-z0-9_]+)\s*\}\}/g, function (all, key) {
            var slot = part + ':' + key;
            var typed = values[slot] && values[slot].trim();

            marks.push(typed || names[slot] || offer);
            return '\u0001' + (marks.length - 1) + '\u0002';
        });

        html = html.replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
        html = html.replace(/\*([^*\n]+)\*/g, '<b>$1</b>').replace(/_([^_\n]+)_/g, '<i>$1</i>').replace(/~([^~\n]+)~/g, '<s>$1</s>');

        return html.replace(/\u0001([0-9]+)\u0002/g, function (all, index) {
            return '<mark>' + String(marks[index]).replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            }) + '</mark>';
        }).replace(/\n/g, '<br>');
    }

    // The chosen template as the customer reads it: the template designer's
    // WhatsApp message (.pg-wa-msg in its own colours), redrawn as the values
    // are typed.
    function whatsappPreview(item, values, h) {
        var el = h.el;
        var names = {};
        var shell = el('div', 'pg-wa-designer mb-5');
        var chat = el('div', 'pg-wa-chat rounded');
        var message = el('div', 'pg-wa-msg');
        var offer = h.t('wa_reply_offer');

        item.slots.forEach(function (slot) {
            names[slot.key] = slot.label;
        });

        chat.style.background = 'var(--pg-wa-chat-bg)';
        chat.style.minHeight = '0';

        if (item.header) {
            var head = el('div', 'pg-wa-msg-head');

            head.innerHTML = whatsappFormat(item.header, 'header', values, names, offer);
            message.appendChild(head);
        }

        var body = el('div', 'pg-wa-msg-body');

        body.innerHTML = whatsappFormat(item.body, 'body', values, names, offer);
        message.appendChild(body);

        if (item.footer) {
            message.appendChild(el('div', 'pg-wa-msg-footer', item.footer));
        }

        var time = el('time', '', new Date().toTimeString().slice(0, 5));

        message.appendChild(time);
        (item.buttons || []).forEach(function (label) {
            message.appendChild(el('div', 'pg-wa-msg-button', label));
        });

        chat.appendChild(message);
        shell.appendChild(el('div', 'pg-field-label', h.t('wa_reply_preview')));
        shell.appendChild(chat);

        return shell;
    }

    // The approved templates, the chosen one as the customer reads it and a
    // field per variable, named as the template designer named it.
    function whatsappTemplate(form, templates, h) {
        var t = h.t;
        var el = h.el;
        var choice = h.select([['', t('wa_reply_template_pick')]].concat(templates.map(function (item) {
            return [item.key, item.name + ' (' + item.language + ')'];
        })), '');
        var holder = el('div');
        var inputs = [];

        form.appendChild(h.formRow(t('wa_reply_template'), choice, t('wa_reply_template_hint')));
        form.appendChild(holder);

        function chosen() {
            return templates.filter(function (item) {
                return item.key === choice.value;
            })[0] || null;
        }

        function typed() {
            var values = {};

            inputs.forEach(function (input) {
                values[input.dataset.slot] = input.value;
            });

            return values;
        }

        choice.addEventListener('change', function () {
            var item = chosen();
            var preview = null;

            h.clear(holder);
            inputs = [];

            if (!item) {
                return;
            }

            function redraw() {
                var next = whatsappPreview(item, typed(), h);

                holder.replaceChild(next, preview);
                preview = next;
            }

            preview = whatsappPreview(item, {}, h);
            holder.appendChild(preview);

            if (item.marketing) {
                holder.appendChild(el('p', 'small fg-secondary mb-5', t('wa_reply_marketing')));
            }

            item.slots.forEach(function (slot) {
                var input = el('input', 'pg-input');

                input.type = 'text';
                input.maxLength = 1000;
                input.dataset.slot = slot.key;
                input.addEventListener('input', redraw);
                holder.appendChild(h.formRow(slot.label, input));
                inputs.push(input);
            });
        });

        return function () {
            var item = chosen();
            var empty = null;

            if (!item) {
                choice.focus();
                return null;
            }

            inputs.forEach(function (input) {
                if (!empty && !input.value.trim()) {
                    empty = input;
                }
            });

            if (empty) {
                empty.focus();
                return null;
            }

            return { fields: { template: item.key, values: JSON.stringify(typed()) }, files: [] };
        };
    }

    // Under a mail that is not a conversation's card: Reply, Forward, Send
    // again, the status and holder as select boxes. Given the conversation's
    // card itself, the controls are its foot (cardFoot()).
    function node(message, view, h, card) {
        if (card) {
            return cardFoot(message, view, h, card);
        }

        var row = h.el('div', 'ws-mail-reply mt-1');

        if (message.whatsapp_reply) {
            row.appendChild(whatsappButton(message, view, h));

            if (!(message.whatsapp_window > 0)) {
                row.appendChild(h.el('span', 'small fg-secondary ms-2', h.t('wa_reply_closed')));
            }
        }

        if (message.sms_reply) {
            if (message.sms_window > 0) {
                row.appendChild(smsButton(message, view, h));
            } else {
                row.appendChild(h.el('span', 'small fg-secondary', h.t('sms_reply_closed')));
            }
        }

        if (message.mail_reply) {
            row.appendChild(replyButton(h, 'pg-button pg-button-quiet pg-button-sm', message.mail_reply_off, function (event) {
                event.stopPropagation();
                replyForm(message, view, h);
            }));
        }

        if (footKeys(message, false, h.cfg.mail_forward).indexOf('more') !== -1) {
            var pass = lookButton(h, 'pg-button pg-button-quiet pg-button-sm ms-2', h.t('mail_fwd'), 'bi-envelope-arrow-up');

            pass.addEventListener('click', function (event) {
                event.stopPropagation();
                forwardMail(message, view, h);
            });
            row.appendChild(pass);
        }

        if (message.mail_resend) {
            row.appendChild(resend(message, view, h));
        }

        if (message.mail_state) {
            state(row, message, view, h);
        }

        return row;
    }

    // Which parts a conversation card's foot holds, in their order: the
    // phone answers, Reply, Open (hasLink: the card printed its link), Send
    // again, the status pill and the "⋯" menu holding Forward (canForward:
    // forwarding is on for the site).
    function footKeys(message, hasLink, canForward) {
        var keys = [];

        if (message.whatsapp_reply) {
            keys.push('whatsapp');
        }

        // An SMS goes only within 7 days of the number's last SMS.
        if (message.sms_reply && message.sms_window > 0) {
            keys.push('sms');
        }

        if (message.mail_reply) {
            keys.push('reply');
        }

        if (hasLink) {
            keys.push('open');
        }

        if (message.mail_resend) {
            keys.push('resend');
        }

        if (message.mail_state) {
            keys.push('state');
        }

        if (message.mail_reply && message.mail_forward && canForward) {
            keys.push('more');
        }

        return keys;
    }

    // The status pill's word and its name for a screen reader: the status,
    // then who holds the conversation (nobody, the reader, a member of the
    // channel, or somebody outside it).
    function pillLabel(current, members, t) {
        var status = ['open', 'waiting', 'closed'].indexOf(current.status) !== -1 ? current.status : 'open';
        var holder = t('mail_nobody');
        var text = t('mail_status_' + status);

        if (current.assignee) {
            if (String(current.assignee) === String(current.me)) {
                holder = t('mail_me');
            } else {
                holder = t('mail_other');

                (members || []).forEach(function (member) {
                    if (String(member.id) === String(current.assignee)) {
                        holder = member.name;
                    }
                });
            }
        }

        return { text: text, aria: t('mail_status') + ': ' + text + ' · ' + t('mail_holder') + ': ' + holder };
    }

    // The conversation card's foot, one line under a hairline: Reply, Open
    // e-mail (the card's link) in short words, the status pill that opens
    // the status and holder menu, and "⋯" with Forward. Why a phone answer
    // cannot go stands on a line of its own above it.
    function cardFoot(message, view, h, card) {
        var foot = h.el('div', 'ws-card-foot ws-mail-foot');
        var open = card.querySelector('.ws-mail-card-open');
        var link = open ? open.querySelector('a') : null;
        var keys = footKeys(message, !!link, h.cfg.mail_forward);
        var note = '';

        if (message.whatsapp_reply && !(message.whatsapp_window > 0)) {
            note = h.t('wa_reply_closed');
        } else if (message.sms_reply && !(message.sms_window > 0)) {
            note = h.t('sms_reply_closed');
        }

        if (note) {
            card.appendChild(h.el('div', 'ws-mail-card-note', note));
        }

        if (open) {
            open.parentNode.removeChild(open);
        }

        keys.forEach(function (key) {
            if (key === 'whatsapp') {
                foot.appendChild(longWords(whatsappButton(message, view, h)));
            } else if (key === 'sms') {
                foot.appendChild(longWords(smsButton(message, view, h)));
            } else if (key === 'reply') {
                var reply = replyButton(h, 'pg-button pg-button-quiet pg-button-sm', message.mail_reply_off, function (event) {
                    event.stopPropagation();
                    replyForm(message, view, h);
                });

                // Why Reply cannot send stands above the foot, not in its line.
                if (reply.nodeType === 11) {
                    var off = reply.lastChild;

                    off.className = 'ws-mail-card-note';
                    card.appendChild(off);
                    reply = reply.firstChild;
                }

                shortWords(reply, h.t('mail_reply_short'));
                foot.appendChild(reply);
            } else if (key === 'open') {
                shortWords(link, h.t('mail_open_short'));
                link.querySelector('.bi').classList.remove('me-1');
                foot.appendChild(link);
            } else if (key === 'resend') {
                var again = longWords(resend(message, view, h));

                // The foot parts its buttons itself.
                again.classList.remove('ms-2');
                foot.appendChild(again);
            } else if (key === 'state') {
                // The pill shows status and holder, so the quiet line's
                // copy of them goes.
                var said = card.querySelector('.ws-mail-card-state');

                if (said) {
                    said.parentNode.removeChild(said);
                }

                foot.appendChild(statePill(message, view, h));
            } else if (key === 'more') {
                foot.appendChild(moreMenu(h, [{ icon: 'bi-envelope-arrow-up', label: h.t('mail_fwd'), action: function () { forwardMail(message, view, h); } }]));
            }
        });

        return foot;
    }

    // Reply by WhatsApp while the customer's 24 hours are open; after them
    // the drawer offers the approved templates.
    function whatsappButton(message, view, h) {
        var answer = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', h.t('wa_reply'), 'bi-whatsapp');

        answer.addEventListener('click', function (event) {
            event.stopPropagation();
            whatsappForm(message, view, h);
        });

        return answer;
    }

    function smsButton(message, view, h) {
        var sms = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', h.t('sms_reply'), 'bi-chat-dots');

        sms.addEventListener('click', function (event) {
            event.stopPropagation();
            whatsappForm(message, view, h, true);
        });

        return sms;
    }

    // Forward as e-mail: the New e-mail form filled with this mail.
    function forwardMail(message, view, h) {
        forward(h, { kind: 'mail', ids: [message.mail_forward] }, { sent: function () { view.sync(); } });
    }

    // A foot button shows its short word ("Open it", "Reply"); its full
    // label stays its name and tooltip. The word stands in an element of
    // its own, so a narrow card shows the icon alone (backend.src.css).
    function shortWords(button, words) {
        var label = button ? button.lastChild : null;

        if (!words || !label || label.nodeType !== 3) {
            return;
        }

        var word = document.createElement('span');

        button.setAttribute('aria-label', label.nodeValue);
        button.title = label.nodeValue;
        word.className = 'ws-card-word';
        word.textContent = words;
        button.replaceChild(word, label);
    }

    // A foot button with no short word: its label goes first when the card
    // gets narrow.
    function longWords(button) {
        var label = button.lastChild;

        shortWords(button, label.nodeValue);
        button.lastChild.classList.add('ws-card-word-long');

        return button;
    }

    // The card foot's "⋯".
    function moreMenu(h, items) {
        var more = h.menuButton(h.button('pg-icon-button pg-icon-button-sm', '', 'bi-three-dots', h.t('tr_more_actions')));

        more.addEventListener('click', function (event) {
            var place = more.getBoundingClientRect();

            event.stopPropagation();
            h.menu(Math.max(8, place.right - 220), place.bottom + 4, items);
        });

        return more;
    }

    // Who may hold the conversation: nobody, the reader, the channel's
    // members whose account is not disabled, and a holder who is not among
    // them.
    function holders(current, view, t) {
        var people = [['', t('mail_nobody')], [String(current.me), t('mail_me')]];
        var seen = {};

        seen[people[1][0]] = true;
        ((view.channel && view.channel.members) || []).forEach(function (member) {
            var id = String(member.id);

            if (!seen[id] && !member.disabled) {
                seen[id] = true;
                people.push([id, member.name]);
            }
        });

        if (current.assignee && !seen[String(current.assignee)]) {
            people.push([String(current.assignee), t('mail_other')]);
        }

        return people;
    }

    // Keeps a change of status or holder; the E-mails screen says it was
    // kept and asks its list again, a channel's card is only drawn again.
    // A refused change puts the select back on what is kept (was).
    function changeState(message, view, h, data, control, was) {
        var shown = message.mail_state || {};

        data.conversation_id = message.mail_reply || message.whatsapp_reply || message.sms_reply;
        // What this screen shows: the server refuses a change made over a
        // mail or a holder it does not.
        data.seen_in = shown.last_in || 0;
        data.holder_was = shown.assignee || 0;
        control.disabled = true;

        h.api('ws_mail_conversation', data).then(function () {
            if (view.changed) {
                view.changed(data.status ? 'state_saved' : (data.priority ? 'priority_saved' : 'holder_saved'));
            }

            view.sync();
        }).catch(function (error) {
            control.disabled = false;

            if (was !== undefined) {
                control.value = was;
            }

            // Drawn again with the mail or the holder it did not show.
            if (error.code === 'moved' || error.code === 'holder_moved') {
                view.sync();
            }

            h.fail(error);
        });
    }

    // The card's status pill: pressed (Enter and Space too), the menu lists
    // the statuses, then "Held by" and the people; the menu's own keys move
    // in it and Escape gives the focus back to the pill.
    function statePill(message, view, h) {
        var t = h.t;
        var current = message.mail_state;
        var said = pillLabel(current, (view.channel && view.channel.members) || [], t);
        var pill = h.menuButton(h.el('button', 'pg-pill pg-tone-blue ws-card-push'));

        pill.type = 'button';
        pill.appendChild(h.el('span', 'ws-card-word', said.text));
        pill.appendChild(h.icon('bi-chevron-down', ''));
        pill.title = said.aria;
        pill.setAttribute('aria-label', said.aria);

        pill.addEventListener('click', function (event) {
            var place = pill.getBoundingClientRect();
            var items = [{ header: t('mail_status') }];
            var holder = current.assignee ? String(current.assignee) : '';

            event.stopPropagation();

            ['open', 'waiting', 'closed'].forEach(function (key) {
                items.push({ label: t('mail_status_' + key), checked: current.status === key, action: function () {
                    if (current.status !== key) {
                        changeState(message, view, h, { status: key }, pill);
                    }
                } });
            });

            items.push('-');
            items.push({ header: t('mail_holder') });

            holders(current, view, t).forEach(function (person) {
                items.push({ label: person[1], checked: person[0] === holder, action: function () {
                    if (person[0] !== holder) {
                        changeState(message, view, h, { assign: person[0] === '' ? 'none' : person[0] }, pill);
                    }
                } });
            });

            h.menu(Math.max(8, place.right - 240), place.bottom + 4, items);
        });

        return pill;
    }

    // Send again, under a mail that could not leave: pressed once, the
    // button stays off until the screen draws the card again.
    function resend(message, view, h) {
        var again = lookButton(h, 'pg-button pg-button-quiet pg-button-danger pg-button-sm ms-2', h.t('mail_send_again'), 'bi-arrow-repeat');

        again.addEventListener('click', function (event) {
            event.stopPropagation();
            again.disabled = true;

            h.api('ws_mail_resend', { item_id: message.mail_resend }).then(function () {
                h.toast(h.t('mail_send_again_done'), 'success');
                view.sync();
            }).catch(function (error) {
                again.disabled = false;
                h.fail(error);
            });
        });

        return again;
    }

    // The conversation's status and holder as select boxes, changed at
    // once. Under a mail they are drawn low (py-0); the E-mails screen's
    // pane (roomy) keeps the full height of its buttons, or on a phone they
    // were 23 px high.
    function state(row, message, view, h, roomy) {
        var t = h.t;
        var tight = roomy ? ['d-inline-block', 'w-auto', 'ms-2'] : ['d-inline-block', 'w-auto', 'ms-2', 'py-0'];
        var current = message.mail_state;
        var change = function (data, control, was) {
            changeState(message, view, h, data, control, was);
        };

        var status = h.select(['open', 'waiting', 'closed'].map(function (key) {
            return [key, t('mail_status_' + key)];
        }), current.status);

        status.classList.add.apply(status.classList, tight);
        status.setAttribute('aria-label', t('mail_status'));
        status.addEventListener('change', function () {
            change({ status: status.value }, status, current.status);
        });

        var hold = h.select(holders(current, view, t), current.assignee ? String(current.assignee) : '');
        var held = hold.value;

        hold.classList.add.apply(hold.classList, tight);
        hold.setAttribute('aria-label', t('mail_holder'));
        hold.addEventListener('change', function () {
            change({ assign: hold.value === '' ? 'none' : hold.value }, hold, held);
        });

        row.appendChild(status);
        row.appendChild(hold);

        // The priority, on the Incoming e-mail screen's pane only: the
        // server sends it there once its column is there.
        if (current.priority) {
            var priority = h.select([1, 2, 3, 4].map(function (key) {
                return [String(key), t('mail_priority_' + key)];
            }), String(current.priority));

            priority.classList.add.apply(priority.classList, tight);
            priority.setAttribute('aria-label', t('mail_priority'));
            priority.addEventListener('change', function () {
                change({ priority: priority.value }, priority, String(current.priority));
            });
            row.appendChild(priority);
        }
    }

    // Under Pinegrap AI's suggestion: its reply draft, opened in the drawer.
    function draftNode(message, view, h) {
        var row = h.el('div', 'ws-mail-draft mt-1');
        var open = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', h.t('mail_draft_open'), 'bi-pencil-square');
        var offer = message.mail_draft;

        open.addEventListener('click', function (event) {
            event.stopPropagation();
            replyForm({ mail_reply: offer.conversation_id, sender: { title: offer.to } }, view, h, offer.text);
        });

        row.appendChild(open);

        return row;
    }

    // ── A mail's HTML ──────────────────────────────────────────────────
    //
    // The pane draws a mail's kept HTML in a guarded frame (mail_pane.php
    // ws_mail_pane_body_html(), includes/fn/guarded_frame.php's mail mode).
    // The frame's height follows the mail once its shell reports it. Its
    // pictures from outside wait for Show pictures, which loads the frame's
    // second address and is remembered for the sender in this browser, one
    // list per site and person.

    var PICTURES_PREFIX = 'ws-mail-pictures:';
    var PICTURES_MAX = 500;
    var FRAME_MAX = 100000;

    function picturesKey(site, viewer) {
        return PICTURES_PREFIX + String(site || '') + '|' + (parseInt(viewer, 10) || 0);
    }

    // The remembered senders, lower case, newest first; [] for anything else.
    function picturesSenders(stored) {
        var value = null;
        var out = [];

        try {
            value = JSON.parse(String(stored || ''));
        } catch (error) {
            return out;
        }

        if (!Array.isArray(value)) {
            return out;
        }

        value.forEach(function (sender) {
            if (typeof sender !== 'string') {
                return;
            }

            sender = sender.trim().toLowerCase();

            if (sender !== '' && sender.length <= 320 && out.indexOf(sender) < 0 && out.length < PICTURES_MAX) {
                out.push(sender);
            }
        });

        return out;
    }

    // The list with the sender first; the oldest fall off past the limit.
    function picturesAdd(senders, sender) {
        sender = String(sender || '').trim().toLowerCase();

        var out = (sender !== '' && sender.length <= 320) ? [sender] : [];

        (senders || []).forEach(function (one) {
            if (one !== sender && out.length < PICTURES_MAX) {
                out.push(one);
            }
        });

        return out;
    }

    // A height a frame reports, as whole pixels within bounds; -1 if none.
    function frameHeight(value) {
        if (typeof value !== 'number' || !isFinite(value) || value < 0) {
            return -1;
        }

        return Math.min(Math.round(value), FRAME_MAX);
    }

    // The E-mails screen (workspace_mail.php): a row opens its conversation
    // in the reading pane beside the list, Load more reads the next page
    // under the rows, Mark all as read clears the marks and the menu's
    // number. A row's address is this screen with its conversation, whose
    // pane the server draws, so before the script starts, or without it, a
    // row still opens the mail, never a channel. The pane's HTML is the
    // server's, its texts escaped there (includes/workspace/mail_pane.php).
    function screen(root, h) {
        var words = (h.cfg && h.cfg.mail && h.cfg.mail.strings) || {};
        var pane = root.querySelector('[data-ws-mail-pane]');
        var current = 0;

        function w(key) {
            return words[key] || key;
        }

        function each(selector, callback) {
            Array.prototype.forEach.call(document.querySelectorAll(selector), callback);
        }

        // The unread number of the main menu, as the server draws it
        // (pg_menu_count_badge()): on Communication's row, on the pinned
        // Incoming e-mail row and on Communication's Incoming e-mail entry.
        function badge(count) {
            each('#menu_item_9, #menu_item_27, #menu_panel_9 .pg-menu-panel-body > a[href$="messages_mail.php"]', function (row) {
                var node = row.querySelector('.pg-menu-badge');
                var entry = !row.id;

                if (entry) {
                    row.classList.toggle('pg-menu-has-badge', count > 0);
                }

                if (!(count > 0)) {
                    if (node) {
                        node.parentNode.removeChild(node);
                    }

                    return;
                }

                if (!node) {
                    var text = row.querySelector('.list-group-text');

                    node = h.el('span', 'pg-menu-badge badge rounded-pill theme-danger');
                    row.insertBefore(node, (!entry && text) ? text.nextSibling : null);
                }

                node.textContent = (count > 99) ? '99+' : String(count);
                node.title = w('menu_unread').replace('{1}', String(count));
            });
        }

        // Incoming e-mail pinned to the person's main menu (mail_menu.php),
        // or taken off it: the row under the Workspace is added or taken
        // away without a reload, drawn as the next page's server draws it
        // (output_menu(), slot 27). This page is the tab, so a pinned row
        // lights in Communication's place.
        function menuRow(pinned, data) {
            each('#menu_item_27', function (row) {
                row.parentNode.removeChild(row);
            });

            each('#menu_item_9', function (communication) {
                communication.classList.toggle('active', !pinned);
            });

            if (!pinned) {
                return;
            }

            each('.pg-menu-main', function (list) {
                var communication = list.querySelector('#menu_item_9');
                var row = h.el('a', 'list-group-item list-group-item-action border-0 no-popover active');
                var anchor = null;

                // After the last row of the untitled group that is there.
                ['menu_item_24', 'menu_item_23', 'menu_item_26', 'menu_item_0'].some(function (id) {
                    anchor = list.querySelector('#' + id);

                    return !!anchor;
                });

                row.id = 'menu_item_27';
                row.href = window.location.pathname;
                row.title = w('menu_label');
                row.setAttribute('aria-current', 'page');

                if (communication && communication.getAttribute('target')) {
                    row.setAttribute('target', communication.getAttribute('target'));
                }

                row.innerHTML = data.icon || '';

                if (!row.firstChild) {
                    row.appendChild(h.icon('bi-envelope', 'me-3 campaigns-color'));
                }

                row.appendChild(h.el('span', 'list-group-text', w('menu_label')));
                row.insertAdjacentHTML('beforeend', data.badge || '');

                if (anchor) {
                    anchor.parentNode.insertBefore(row, anchor.nextSibling);
                } else {
                    list.insertBefore(row, list.firstChild);
                }
            });
        }

        // Pin to main menu on the toolbar; its label says what the next
        // click does.
        function menuPin(target) {
            var wanted = target.getAttribute('data-ws-mail-menu-pin') !== '1';

            target.disabled = true;

            h.api('ws_mail_menu_pin', { pinned: wanted ? 1 : 0 }).then(function (data) {
                var pinned = !!data.pinned;

                target.setAttribute('data-ws-mail-menu-pin', pinned ? '1' : '0');
                target.innerHTML = '';
                target.appendChild(h.icon(pinned ? 'bi-pin-angle-fill' : 'bi-pin-angle'));
                target.appendChild(document.createTextNode(w(pinned ? 'menu_unpin' : 'menu_pin')));
                menuRow(pinned, data);
                h.toast(w(pinned ? 'menu_pinned' : 'menu_unpinned'), 'success');
            }).catch(function (error) {
                h.fail(error);
            }).then(function () {
                target.disabled = false;
            });
        }

        function read(row) {
            var hidden = row.querySelector('.ws-mail-who + .visually-hidden');
            var dot = row.querySelector('.ws-mail-row-head > .pg-unread-dot');

            row.classList.remove('ws-mail-unread');

            if (hidden) {
                hidden.parentNode.removeChild(hidden);
            }

            if (dot) {
                dot.parentNode.removeChild(dot);
            }
        }

        // The open conversation stays in the address, for a reload.
        function address(id) {
            if (!window.history || !window.URL) {
                return;
            }

            var url = new URL(window.location.href);

            if (id) {
                url.searchParams.set('conversation', String(id));
            } else {
                url.searchParams.delete('conversation');
            }

            window.history.replaceState(window.history.state, '', url.toString());
        }

        // The phone layout of the stylesheet: the pane in the list's place.
        function phone() {
            return !!(window.matchMedia && window.matchMedia('(max-width: 767.98px)').matches);
        }

        function mark(row) {
            each('.ws-mail-row[aria-current]', function (node) {
                node.removeAttribute('aria-current');
            });

            if (row) {
                row.setAttribute('aria-current', 'true');
            }
        }

        var slot = picturesKey(h.cfg && h.cfg.api_url, h.cfg && h.cfg.me);

        // Every read and write of the list may fail (a private window,
        // blocked storage, a full quota): the pictures then show for this
        // reading only.
        function remembered() {
            var stored = null;

            try {
                stored = window.localStorage.getItem(slot);
            } catch (error) {
                stored = null;
            }

            return picturesSenders(stored);
        }

        function remember(sender) {
            try {
                window.localStorage.setItem(slot, JSON.stringify(picturesAdd(remembered(), sender)));
            } catch (error) {
                // Shown, not remembered.
            }
        }

        // Each of the sender's frames loads with its pictures; its line goes.
        function pictures(sender) {
            Array.prototype.forEach.call(pane.querySelectorAll('.ws-mail-frame[data-ws-mail-pictures-src]'), function (frame) {
                if (frame.getAttribute('data-ws-mail-sender') !== sender) {
                    return;
                }

                var body = frame.closest('[data-ws-mail-body]');
                var line = body && body.querySelector('[data-ws-mail-pictures]');

                frame.setAttribute('src', frame.getAttribute('data-ws-mail-pictures-src'));
                frame.removeAttribute('data-ws-mail-pictures-src');

                if (line) {
                    line.parentNode.removeChild(line);
                }
            });
        }

        // A drawn pane: the senders whose pictures were asked for before.
        function dress() {
            var senders = remembered();

            Array.prototype.forEach.call(pane.querySelectorAll('.ws-mail-frame[data-ws-mail-pictures-src]'), function (frame) {
                var sender = frame.getAttribute('data-ws-mail-sender');

                if (sender && senders.indexOf(sender) >= 0) {
                    pictures(sender);
                }
            });
        }

        // Plain text and back: the frame or the mail's text, one at a time.
        function plainText(button) {
            var body = button.closest('[data-ws-mail-body]');
            var on = button.getAttribute('aria-pressed') !== 'true';
            var frame = body.querySelector('.ws-mail-frame');
            var text = body.querySelector('.ws-mail-text');
            var line = body.querySelector('[data-ws-mail-pictures]');

            button.setAttribute('aria-pressed', on ? 'true' : 'false');
            frame.hidden = on;
            text.hidden = !on;

            if (line) {
                line.hidden = on;
            }
        }

        // A frame's shell reports its mail's height; only a frame of this
        // pane, from this site, is heard.
        window.addEventListener('message', function (event) {
            var data = event.data;

            if (!data || typeof data !== 'object' || data.pg !== 'guarded-frame' || event.origin !== window.location.origin) {
                return;
            }

            var height = frameHeight(data.height);

            if (height < 0) {
                return;
            }

            Array.prototype.forEach.call(pane.querySelectorAll('.ws-mail-frame'), function (frame) {
                if (frame.contentWindow && frame.contentWindow === event.source) {
                    frame.style.height = height + 'px';
                }
            });
        });

        function close() {
            current = 0;
            pane.hidden = true;
            h.clear(pane);
            root.classList.remove('ws-mail-reading');
            mark(null);
            address(0);
        }

        // Whether the address holds a search, whose words the server trims.
        function searching() {
            return (new URLSearchParams(window.location.search).get('q') || '').trim() !== '';
        }

        // Remind me later (mail_remind.php): a menu of times for whoever
        // reads the conversation. Once set, the conversation leaves this
        // person's list (not a search) and the pane closes; while one is set the menu says
        // when and offers Cancel reminder.
        function remind(offer) {
            var t = h.t;
            var id = current;
            var wrap = h.el('div', 'pg-menu-wrap d-inline-block');
            var toggle = lookButton(h, 'pg-button pg-button-ghost pg-button-sm', offer.on ? offer.short : t('mail_remind'), offer.on ? 'bi-alarm-fill' : 'bi-alarm');
            var menu = h.el('ul', 'menu pg-menu-end');

            // A set reminder shows only its short time; the whole sentence
            // is the button's title and accessible name.
            if (offer.on) {
                toggle.title = offer.text;
                toggle.setAttribute('aria-label', offer.text);
            }

            toggle.setAttribute('data-bs-toggle', 'menu');
            toggle.setAttribute('data-bs-placement', 'bottom-end');
            // The pane scrolls and clips: the menu floats over it.
            toggle.setAttribute('data-bs-strategy', 'fixed');
            wrap.appendChild(toggle);
            wrap.appendChild(menu);

            function send(choice, at, done) {
                toggle.disabled = true;

                return h.api('ws_mail_remind', { conversation_id: id, choice: choice, at: at || '' }).then(function (result) {
                    toggle.disabled = false;
                    badge(result.unread || 0);

                    if (done) {
                        done();
                    }

                    if (choice === 'cancel') {
                        h.toast(t('mail_remind_off'), 'success');
                        refresh();
                        open(id);

                        return;
                    }

                    h.toast(t('mail_remind_set'), 'success');

                    // It leaves this person's list until it comes back; a
                    // search still finds it, so there the row stays.
                    var row = root.querySelector('[data-ws-mail-row="' + id + '"]');
                    var gone = false;

                    if (row && row.parentNode && !searching()) {
                        row.parentNode.removeChild(row);
                        gone = true;
                    }

                    if (current === id) {
                        close();
                    }

                    // The last row left: the server says the list is empty,
                    // or draws the rows Load more would have brought.
                    if (gone && !root.querySelector('[data-ws-mail-row]')) {
                        refresh();
                    }
                }).catch(function (error) {
                    toggle.disabled = false;
                    h.fail(error);
                });
            }

            function item(label, iconName, handler) {
                var li = h.el('li');
                var link = h.button('menu-item pg-link-body-emphasis', label, iconName);

                link.addEventListener('click', handler);
                li.appendChild(link);
                menu.appendChild(li);
            }

            item(t('mail_remind_hour'), 'bi-hourglass-split', function () { send('hour'); });
            item(t('mail_remind_morning'), 'bi-sunrise', function () { send('morning'); });
            item(t('mail_remind_week'), 'bi-calendar-week', function () { send('week'); });
            item(t('mail_remind_at'), 'bi-calendar-event', function () { remindAt(send); });

            if (offer.on) {
                var li = h.el('li');

                li.appendChild(h.el('hr', 'menu-divider'));
                menu.appendChild(li);
                item(t('mail_remind_cancel'), 'bi-x-lg', function () { send('cancel'); });
            }

            return wrap;
        }

        // Choose a time: a drawer with the panel's date-and-time control, in
        // the person's own time zone; the server refuses a time too near or
        // too far.
        function remindAt(send) {
            var t = h.t;
            var node = h.offcanvas('ws-mail-remind-at', t('mail_remind_at'));
            var body = h.clear(node.querySelector('.drawer-body'));
            var footer = h.clear(node.querySelector('.drawer-footer'));
            var form = h.el('form', 'ws-mail-remind-at');
            var field = h.el('input', 'pg-input');
            var save = lookButton(h, 'pg-button pg-button-fill', t('mail_remind_save'), 'bi-alarm');

            node.querySelector('.drawer-title').textContent = t('mail_remind_at');
            footer.classList.remove('d-none');
            form.noValidate = true;
            field.id = h.nextId('ws-mail-remind-at-');
            field.name = 'at';

            // The panel's own control (pgDateField() in workspace.js) keeps
            // the ISO value the post reads.
            if (h.dateField) {
                h.dateField(field, 'datetime-local');
            }

            form.appendChild(h.formRow(t('mail_remind_when'), field, t('mail_remind_hint')));
            body.appendChild(form);
            footer.appendChild(save);

            function submit() {
                save.disabled = true;
                send('at', field.value, function () {
                    h.hideOffcanvas(node);
                }).then(function () {
                    save.disabled = false;
                });
            }

            form.addEventListener('submit', function (event) {
                event.preventDefault();
                submit();
            });
            save.addEventListener('click', submit);
            h.showOffcanvas(node);
        }

        // Reply by WhatsApp or by SMS, with the same words as the card once
        // the time to answer in has passed: WhatsApp then takes a template,
        // an SMS none.
        function phoneAnswer(place, before, data, message, view) {
            var open = data.phone_window > 0;

            if (data.phone === 'whatsapp') {
                place.insertBefore(whatsappButton(message, view, h), before);
            } else if (data.phone === 'sms' && open) {
                place.insertBefore(smsButton(message, view, h), before);
            }

            if (!open && data.phone !== 'none') {
                place.parentNode.insertBefore(h.el('div', 'small fg-secondary mt-1', h.t(data.phone === 'sms' ? 'sms_reply_closed' : 'wa_reply_closed')), place);
            }
        }

        // The answer and the status controls, for whoever may write in the
        // conversation's channel; a change draws the pane again.
        function tools(data) {
            var place = pane.querySelector('.ws-mail-pane-tools');
            var shut = lookButton(h, 'pg-button pg-button-ghost pg-button-sm', w('close'), 'bi-x-lg');

            shut.addEventListener('click', close);
            place.appendChild(shut);

            if (data.remind) {
                place.insertBefore(remind(data.remind), shut);
            }

            if (!data.reply) {
                return;
            }

            // A WhatsApp or SMS conversation is answered the way it came.
            var message = { sender: { title: data.to }, mail_state: data.state, mail_seen: data.seen };

            message[data.phone === 'whatsapp' ? 'whatsapp_reply' : (data.phone === 'sms' ? 'sms_reply' : 'mail_reply')] = data.reply;

            var view = {
                channel: { id: data.channel_id, members: data.members || [] },
                // The answer changes its row too (Sends later, the
                // snippet): the list is read again with the pane.
                sync: function () {
                    open(data.reply);
                    refresh();
                },
                changed: function (key) {
                    h.toast(w(key), 'success');
                    refresh();
                }
            };
            var after = place.firstChild;

            if (data.phone) {
                phoneAnswer(place, after, data, message, view);
            } else {
                place.insertBefore(replyButton(h, 'pg-button pg-button-quiet pg-button-sm', data.reply_off, function () {
                    replyForm(message, view, h);
                }), after);
            }

            // Reply to all, when the last mail named anybody besides the
            // customer and the mailbox, and the box can send.
            if (data.others && !data.reply_off && !data.phone) {
                var everyone = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', h.t('mail_reply_all'), 'bi-reply-all');

                everyone.addEventListener('click', function () {
                    replyForm(message, view, h, '', true);
                });
                place.insertBefore(everyone, after);
            }

            if (data.state) {
                state(place, message, view, h, true);
            }
        }

        // The Drafts view (mail_drafts_screen.php): Open fills the reply
        // drawer, beside its conversation, or the New e-mail form; Delete
        // removes the draft. A sent draft leaves the list.
        function draftAction(button) {
            var opens = button.hasAttribute('data-ws-mail-draft-open');
            var id = parseInt(button.getAttribute(opens ? 'data-ws-mail-draft-open' : 'data-ws-mail-draft-remove'), 10);
            var row = button.closest('[data-ws-mail-draft-row]');

            // The last draft leaves the list the words the server draws over
            // an empty one (ws_mail_drafts_view_html()).
            function gone() {
                var list = row && row.parentNode;

                if (!list) {
                    return;
                }

                list.removeChild(row);

                if (list.parentNode && !list.querySelector('[data-ws-mail-draft-row]')) {
                    list.parentNode.replaceChild(h.el('p', 'fg-secondary my-5 px-3', w(searching() ? 'search_none' : 'draft_none')), list);
                }
            }

            if (!opens) {
                // Asked first with the panel's confirm dialog: nothing brings a
                // deleted draft back.
                var asked = (typeof window.pgConfirm === 'function')
                    ? window.pgConfirm({ title: w('delete'), message: w('draft_delete'), confirmText: w('delete'), variant: 'danger' })
                    : Promise.resolve(window.confirm(w('draft_delete')));

                asked.then(function (agreed) {
                    if (!agreed) {
                        return;
                    }

                    button.disabled = true;

                    h.api('ws_mail_draft_remove', { draft_id: id }).then(function () {
                        gone();
                        h.toast(w('draft_deleted'), 'success');
                    }).catch(function (error) {
                        button.disabled = false;
                        h.fail(error);
                    });
                });

                return;
            }

            button.disabled = true;

            h.api('ws_mail_draft_open', { draft_id: id }).then(function (data) {
                var draft = data.draft;

                draft.labels = { save: w('draft_save'), saved: w('draft_saved') };
                button.disabled = false;

                if (draft.kind === 'new') {
                    compose(h, { draft: draft, sent: function (sent) { gone(); open(sent.conversation_id); } });
                    return;
                }

                open(draft.conversation_id);
                replyForm({ mail_reply: draft.conversation_id }, {
                    channel: { id: draft.channel_id, members: [] },
                    sync: function () {
                        gone();
                        open(draft.conversation_id);
                    }
                }, h, draft);
            }).catch(function (error) {
                button.disabled = false;
                h.fail(error);
            });
        }

        function open(id) {
            var row = root.querySelector('[data-ws-mail-row="' + id + '"]');
            var again = (current === id);

            current = id;
            mark(row);
            pane.hidden = false;
            root.classList.add('ws-mail-reading');

            if (!again) {
                h.clear(pane).appendChild(h.el('div', 'ws-empty', w('loading')));
            }

            h.api('ws_mail_pane', { conversation_id: id }).then(function (data) {
                if (current !== id) {
                    return;
                }

                // A redraw replaces the button that had focus (a sent answer
                // returns focus to its Reply button), so focus would fall to
                // the page; the heading keeps the keyboard in the pane.
                var focused = document.activeElement;
                var keep = again && (focused === document.body || pane.contains(focused));

                pane.innerHTML = data.html;
                dress();
                tools(data);
                address(id);
                badge(data.unread || 0);

                if (row) {
                    read(row);
                }

                if (!again) {
                    pane.scrollTop = 0;
                    pane.querySelector('h2').focus();

                    // On a phone the page itself scrolls: the mail starts at
                    // the top of the screen, not where the list was.
                    if (phone()) {
                        root.scrollIntoView({ block: 'start' });
                    }
                } else if (keep) {
                    pane.querySelector('h2').focus({ preventScroll: true });
                }
            }).catch(function (error) {
                if (current === id) {
                    close();
                }

                h.fail(error);
            });
        }

        // Load more is asked once: a key held on the link comes again before
        // the answer. The list may be drawn anew meanwhile (a status changed
        // in the pane, Check e-mail): the answer is then no longer the page
        // after it and is left out.
        function more(link) {
            var data = {};

            if (link.getAttribute('aria-disabled') === 'true') {
                return;
            }

            new URLSearchParams(link.search).forEach(function (value, key) {
                data[key] = value;
            });

            link.classList.add('disabled');
            link.setAttribute('aria-disabled', 'true');

            h.api('ws_mail_rows', data).then(function (result) {
                var holder = link.parentNode;

                if (!root.contains(link)) {
                    return;
                }

                root.querySelector('[data-ws-mail-rows]').insertAdjacentHTML('beforeend', result.html);
                holder.insertAdjacentHTML('afterend', result.more || '');
                holder.parentNode.removeChild(holder);

                // The open conversation's row may be among them.
                if (current > 0) {
                    mark(root.querySelector('[data-ws-mail-row="' + current + '"]'));
                }
            }).catch(function (error) {
                link.classList.remove('disabled');
                link.removeAttribute('aria-disabled');
                h.fail(error);
            });
        }

        // After a change made in the pane (status, holder, a cancelled
        // reminder) the list is asked again as the address filters it, its
        // first page: a conversation that no longer matches leaves it, one
        // that matches again comes back, the open one stays marked. Only the
        // list asked for last is drawn.
        var listTurn = 0;

        function refresh() {
            var turn = ++listTurn;
            var data = { whole: '1', conversation: String(current || 0) };

            new URLSearchParams(window.location.search).forEach(function (value, key) {
                if (key !== 'before' && key !== 'conversation') {
                    data[key] = value;
                }
            });

            h.api('ws_mail_rows', data).then(function (result) {
                var list = root.querySelector('.ws-mail-list');

                if (turn === listTurn && list && typeof result.list === 'string') {
                    list.innerHTML = result.list;
                }
            }).catch(function (error) {
                h.fail(error);
            });
        }

        // Check e-mail: the server reads the person's boxes now (or the box
        // the list is narrowed to) and answers the line over the list; when
        // mail came, the list as the address filters it, the open
        // conversation still marked, and the main menu's unread number.
        function check(button) {
            var line = root.querySelector('[data-ws-mail-check-line]');
            var data = { box_id: button.getAttribute('data-ws-mail-check') || '0', conversation: String(current || 0) };

            new URLSearchParams(window.location.search).forEach(function (value, key) {
                if (key !== 'before' && key !== 'conversation') {
                    data[key] = value;
                }
            });

            // A read can hold the request for many seconds: the button says
            // it is working until the answer comes.
            var label = button.innerHTML;
            var turn = listTurn;

            function done() {
                button.disabled = false;
                button.removeAttribute('aria-busy');
                button.innerHTML = label;
            }

            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            button.innerHTML = '';
            button.appendChild(h.el('span', 'spinner-border spinner-border-sm me-1')).setAttribute('aria-hidden', 'true');
            button.appendChild(document.createTextNode(w('checking')));

            h.api('ws_mail_check', data).then(function (result) {
                var list = root.querySelector('.ws-mail-list');

                done();

                if (line) {
                    line.innerHTML = result.html;
                    line.hidden = false;
                }

                // A change made while the boxes were read may not be in
                // this list: it is asked again.
                if (result.list && list && turn !== listTurn) {
                    refresh();
                } else if (result.list && list) {
                    list.innerHTML = result.list;
                }

                if (typeof result.unread === 'number') {
                    badge(result.unread);
                }
            }).catch(function (error) {
                done();
                h.fail(error);
            });
        }

        // Move to the inbox, in the Blocked view (mail_blocks.php): the mail becomes
        // a conversation, which opens in Incoming.
        function unblock(button) {
            button.disabled = true;

            h.api('ws_mail_unblock', { item_id: parseInt(button.getAttribute('data-ws-mail-unblock'), 10) }).then(function (result) {
                window.location.href = 'messages_mail.php' + (result.conversation_id ? '?conversation=' + parseInt(result.conversation_id, 10) : '');
            }).catch(function (error) {
                button.disabled = false;
                h.fail(error);
            });
        }

        // Block sender's form under a mail (mail_blocks.php): each of its two
        // choices keeps one pressed button; Block sender posts them.
        pane.addEventListener('submit', function (event) {
            var form = event.target.closest('[data-ws-mail-block]');

            if (!form) {
                return;
            }

            event.preventDefault();

            var data = { item_id: parseInt(form.getAttribute('data-ws-mail-block'), 10) };
            var send = form.querySelector('[type="submit"]');

            Array.prototype.forEach.call(form.querySelectorAll('[data-ws-mail-block-choice]'), function (group) {
                var chosen = group.querySelector('[aria-pressed="true"]');

                data[group.getAttribute('data-ws-mail-block-choice')] = chosen ? chosen.getAttribute('data-value') : '';
            });

            function post() {
                send.disabled = true;

                h.api('ws_mail_block', data).then(function (result) {
                    // A domain that holds team addresses: the server's
                    // question in the look's confirm, then the same post
                    // with force.
                    if (result.confirm && !data.force) {
                        send.disabled = false;

                        var asked = (typeof window.pgConfirm === 'function')
                            ? window.pgConfirm({ title: result.confirm.title, message: result.confirm.message, confirmText: result.confirm.button, variant: 'warning', look: 'a' })
                            : Promise.resolve(window.confirm(result.confirm.message));

                        asked.then(function (agreed) {
                            if (agreed) {
                                data.force = 1;
                                post();
                            }
                        });

                        return;
                    }

                    h.toast(result.text, 'success');

                    if (current > 0) {
                        open(current);
                    }
                }).catch(function (error) {
                    send.disabled = false;
                    h.fail(error);
                });
            }

            post();
        });

        // Send now and Cancel under a mail that waits for its time
        // (mail_later.php); the pane is read again after either.
        pane.addEventListener('click', function (event) {
            var later = event.target.closest('[data-ws-mail-later-send], [data-ws-mail-later-cancel]');

            if (!later) {
                return;
            }

            var now = later.hasAttribute('data-ws-mail-later-send');

            later.disabled = true;
            h.api(now ? 'ws_mail_later_send' : 'ws_mail_later_cancel', {
                item_id: parseInt(later.getAttribute(now ? 'data-ws-mail-later-send' : 'data-ws-mail-later-cancel'), 10)
            }).then(function () {
                h.toast(h.t(now ? 'mail_later_now' : 'mail_later_cancel'), 'success');

                if (current > 0) {
                    open(current);
                }

                // Its row leaves "Sends later" too.
                refresh();
            }).catch(function (error) {
                later.disabled = false;
                h.fail(error);
            });
        });

        // The mail's own buttons, in the pane however it was drawn.
        pane.addEventListener('click', function (event) {
            var choice = event.target.closest('[data-ws-mail-block-choice] .pg-seg-item');

            if (choice) {
                Array.prototype.forEach.call(choice.parentNode.querySelectorAll('.pg-seg-item'), function (item) {
                    item.setAttribute('aria-pressed', item === choice ? 'true' : 'false');
                });

                return;
            }

            var target = event.target.closest('[data-ws-mail-plain], [data-ws-mail-show-pictures]');

            if (!target) {
                return;
            }

            if (target.hasAttribute('data-ws-mail-plain')) {
                plainText(target);

                return;
            }

            var body = target.closest('[data-ws-mail-body]');
            var frame = body && body.querySelector('.ws-mail-frame[data-ws-mail-sender]');
            var sender = frame ? frame.getAttribute('data-ws-mail-sender') : '';
            var plain = body && body.querySelector('[data-ws-mail-plain]');

            if (!sender) {
                return;
            }

            remember(sender);
            pictures(sender);

            // The pressed button is gone; the keyboard stays on the mail.
            if (plain) {
                plain.focus();
            }
        });

        // On a phone the views scroll sideways: the chosen one is brought into sight.
        var chosenView = root.querySelector('.pg-toolbar .pg-seg [aria-current="page"]');

        if (chosenView && chosenView.parentNode.scrollWidth > chosenView.parentNode.clientWidth) {
            chosenView.parentNode.scrollLeft = chosenView.offsetLeft - chosenView.parentNode.offsetLeft;
        }

        root.addEventListener('click', function (event) {
            var target = event.target.closest('[data-ws-mail-more], [data-ws-mail-read-all], [data-ws-mail-check], [data-ws-mail-row], [data-ws-mail-new], [data-ws-mail-my-settings], [data-ws-mail-menu-pin], [data-ws-mail-unblock], [data-ws-mail-forward], [data-ws-mail-calendar], [data-ws-mail-close], [data-ws-mail-draft-open], [data-ws-mail-draft-remove], [data-ws-mail-source-chat]');

            // A new tab or window keeps the link's own way.
            if (!target || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
                return;
            }

            event.preventDefault();

            if (target.hasAttribute('data-ws-mail-draft-open') || target.hasAttribute('data-ws-mail-draft-remove')) {
                draftAction(target);
            } else if (target.hasAttribute('data-ws-mail-source-chat')) {
                // The live chat a request was made of, in the panel's chat window.
                if (typeof window.pgChatOpenConversation === 'function') {
                    window.pgChatOpenConversation(parseInt(target.getAttribute('data-ws-mail-source-chat'), 10));
                }
            } else if (target.hasAttribute('data-ws-mail-check')) {
                check(target);
            } else if (target.hasAttribute('data-ws-mail-unblock')) {
                unblock(target);
            } else if (target.hasAttribute('data-ws-mail-my-settings')) {
                mySettings(h);
            } else if (target.hasAttribute('data-ws-mail-menu-pin')) {
                menuPin(target);
            } else if (target.hasAttribute('data-ws-mail-new')) {
                // The new conversation opens in the pane once sent.
                compose(h, { sent: function (data) { open(data.conversation_id); refresh(); } });
            } else if (target.hasAttribute('data-ws-mail-forward')) {
                // A mail of the pane forwarded; the new conversation opens.
                forward(h, { kind: 'mail', ids: [parseInt(target.getAttribute('data-ws-mail-forward'), 10)] }, { sent: function (data) { open(data.conversation_id); } });
            } else if (target.hasAttribute('data-ws-mail-calendar')) {
                // Add to my calendar (workspace_my_calendar.js).
                if (window.PGWsMyCalendar) {
                    // The pane is drawn again after a change: the card then reads as the plan is.
                    window.PGWsMyCalendar.fromMail(h, parseInt(target.getAttribute('data-ws-mail-calendar'), 10),
                        target.getAttribute('data-ws-mail-calendar-mode') || '', function () { open(current); });
                }
            } else if (target.hasAttribute('data-ws-mail-more')) {
                more(target);
            } else if (target.hasAttribute('data-ws-mail-row')) {
                open(parseInt(target.getAttribute('data-ws-mail-row'), 10));
            } else if (target.hasAttribute('data-ws-mail-close')) {
                // The server's Close, until the pane is read again.
                close();
            } else {
                target.disabled = true;

                h.api('ws_mail_read_all').then(function () {
                    target.disabled = false;
                    each('.ws-mail-unread', read);
                    badge(0);
                    h.toast(w('read_all'), 'success');
                }).catch(function (error) {
                    target.disabled = false;
                    h.fail(error);
                });
            }
        });

        var start = parseInt(new URLSearchParams(window.location.search).get('conversation') || '0', 10);

        if (start > 0) {
            // The server drew this conversation's pane for the address
            // (workspace_mail.php): it is read again for the answer and the
            // status controls, without a loading line in between.
            if (pane.querySelector('h2')) {
                current = start;
                dress();
            }

            open(start);
        }
    }

    // ── New e-mail ─────────────────────────────────────────────────────
    //
    // The form (From, Kept in, To, Cc, Bcc, Subject, the text, files) in a
    // drawer, opened from the E-mails screen's toolbar and from the menu of
    // a channel a mailbox keeps its mail in. The mailboxes, their channels
    // and Signatures come from the server (ws_mail_compose); Send posts the
    // form with its files as form parts (ws_mail_new), and the mail leaves
    // through the mail queue (includes/workspace/mail_send.php). The unsent
    // form is kept in this browser, one slot per site and person, like the
    // composer's unsent text (workspace.js draftKey()).
    //
    // Forward as e-mail opens the same form filled from chosen channel
    // messages or one mail (ws_mail_forward, includes/workspace/
    // mail_forward.php): a subject, the original quoted under the person's
    // words and its files carried. Send names the source again
    // (forward_kind, forward_ids, forward_files) and the server reads it
    // anew. An unsent forward has a slot of its own, kept for that source.

    var NEW_PREFIX = 'ws-mail-new:';
    var NEW_DAYS = 14;
    var NEW_FIELDS = ['to', 'cc', 'bcc', 'subject', 'text'];

    function newDraftKey(site, viewer) {
        return NEW_PREFIX + String(site || '') + '|' + (parseInt(viewer, 10) || 0);
    }

    // A kept form as { box, channel, to, cc, bcc, subject, text, at } while
    // it is younger than NEW_DAYS and holds words; null otherwise. A kept
    // forward also names its source.
    function newDraftFresh(stored, now) {
        var value = null;

        try {
            value = JSON.parse(String(stored || ''));
        } catch (error) {
            return null;
        }

        if (!value || (typeof value !== 'object') || (typeof value.at !== 'number') || !(value.at > now - NEW_DAYS * 86400000)) {
            return null;
        }

        var out = { box: parseInt(value.box, 10) || 0, channel: parseInt(value.channel, 10) || 0, at: value.at };
        var words = false;

        if (typeof value.source === 'string') {
            out.source = value.source;
        }

        NEW_FIELDS.forEach(function (field) {
            out[field] = (typeof value[field] === 'string') ? value[field] : '';
            words = words || (out[field].trim() !== '');
        });

        return words ? out : null;
    }

    // Every read and write of the slot may fail (a private window, blocked
    // storage, a full quota): the form then works without it.
    function newDraftStore(key, value) {
        try {
            if (value) {
                window.localStorage.setItem(key, JSON.stringify(value));
            } else {
                window.localStorage.removeItem(key);
            }
        } catch (error) {
            // Nothing kept.
        }
    }

    function newDraftRead(key) {
        try {
            var stored = window.localStorage.getItem(key);
            var value = newDraftFresh(stored, Date.now());

            if (stored && !value) {
                window.localStorage.removeItem(key);
            }

            return value;
        } catch (error) {
            return null;
        }
    }

    // A form posted with its files as form parts (New e-mail, the answer);
    // read as api() reads an answer.
    // The warning of an address whose domain does not exist (code
    // unknown_domain), over the drawer's buttons. Send anyway posts the same
    // form again with send_anyway; Change the address puts the cursor in the
    // address field. Either takes the warning away.
    // The same box tells that somebody wrote meanwhile (code moved): its
    // second button (change_label) goes back to the text.
    function domainWarning(h, footer, message, again, field, change_label) {
        domainWarningClear(footer);

        var box = h.el('div', 'ws-mail-domain-warning alert theme-warning small mx-4 mb-3', '');
        var actions = h.el('div', 'd-flex flex-wrap gap-2 mt-2', '');
        var anyway = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', h.t('mail_send_anyway'), 'bi-send');
        var change = lookButton(h, 'pg-button pg-button-ghost pg-button-sm', change_label || h.t('mail_change_address'), 'bi-pencil');

        box.setAttribute('role', 'alert');
        box.appendChild(h.el('div', '', message));
        anyway.addEventListener('click', function () {
            domainWarningClear(footer);
            again();
        });
        change.addEventListener('click', function () {
            domainWarningClear(footer);
            field.focus();
        });
        actions.appendChild(anyway);
        actions.appendChild(change);
        box.appendChild(actions);
        footer.parentNode.insertBefore(box, footer);
        anyway.focus();
    }

    function domainWarningClear(footer) {
        var old = footer.parentNode ? footer.parentNode.querySelector('.ws-mail-domain-warning') : null;

        if (old) {
            old.parentNode.removeChild(old);
        }
    }

    // Mails without an answer, by what they were (workspace_send_key.js).
    var sendKeys = window.PGWsSendKey ? window.PGWsSendKey.keeper() : null;

    // The line failed: whether the server took the mail is not known. The
    // browser's own words for it are not for people.
    function noAnswer(h) {
        var error = new Error(h.t('error_no_answer'));

        error.lost = true;

        return error;
    }

    // A mail whose answer was lost is sent again as the same mail, by itself
    // once and at the next Send: the customer gets one.
    function formPost(h, action, fields, files) {
        if (!sendKeys || !window.PGWsSendKey.takes(action)) {
            return formPostOnce(h, action, fields, files);
        }

        var sign = action + ' ' + JSON.stringify([fields, files.map(function (file) {
            return [file.name, file.size, file.lastModified, file.type];
        })]);

        return sendKeys.send(sign, function (key) {
            return formPostOnce(h, action, Object.assign({}, fields, { send_key: key }), files);
        });
    }

    function formPostOnce(h, action, fields, files) {
        var form = new FormData();

        form.append('action', action);
        Object.keys(fields).forEach(function (key) {
            form.append(key, fields[key]);
        });
        files.forEach(function (file) {
            form.append('files[]', file, file.name);
        });

        function once() {
            form.set('token', h.cfg.token);

            return fetch(h.cfg.api_url, { method: 'POST', credentials: 'same-origin', body: form }).then(function (response) {
                return response.json().catch(function (error) {
                    // Cut off half way, or a gateway that gave up waiting.
                    throw (!(error instanceof SyntaxError) || (response.status === 502) || (response.status === 504)) ? noAnswer(h) : new Error(h.t('error_generic'));
                });
            }, function () {
                throw noAnswer(h);
            }).then(function (json) {
                if (!json || json.status !== 'success') {
                    var error = new Error((json && json.message) ? json.message : h.t('error_generic'));

                    error.field = json ? json.field : '';
                    error.code = (json && json.code) ? json.code : '';
                    error.seen = (json && json.seen) ? json.seen : 0;
                    // The first request still runs: its answer is not known yet.
                    error.lost = (error.code === 'still_running');
                    throw error;
                }

                return json.data || {};
            });
        }

        // Sent again once when the page's token had gone stale: the server
        // refuses it before the mail is taken.
        return window.pgPanelToken ? window.pgPanelToken.send(once) : once();
    }

    // options.channel: the channel the form was opened from; its first
    // mailbox is chosen. options.sent(data) runs after a send.
    // The lines under "-- " as the mail will carry them: the writer's own
    // signature in place of their name, then the mailbox's Signature or its
    // name (ws_mail_writer_lines(), ws_mail_send_body()).
    function signatureLines(writer, own, box) {
        var lines = String(own || '').replace(/\r\n?/g, '\n').replace(/^[\n ]+|[\n ]+$/g, '') || String(writer || '').trim();
        var under = String(box.signature || '').trim() || String(box.name || '').trim();

        return '-- \n' + [lines, under].filter(function (line) { return line !== ''; }).join('\n');
    }

    // The "I am away" part of My e-mail settings: first and last day, the
    // answer and a stand-in from the team. No first day switches it off;
    // Clear empties the days.
    // A value a script wrote into a drawn date field (pg_fields.js), shown.
    function awayDateShown(input) {
        if (window.pgFields && window.pgFields.refresh) {
            window.pgFields.refresh(input);
        }
    }

    function awayPart(h, form, data) {
        var t = h.t;
        var el = h.el;
        var away = data.away || {};
        var part = el('div', 'ws-mail-away mt-6');
        var grid = el('div', 'row g-3');
        var startCell = el('div', 'col-6');
        var endCell = el('div', 'col-6');
        var start = el('input', 'pg-input pg-input-sm');
        var end = el('input', 'pg-input pg-input-sm');
        var text = el('textarea', 'pg-input');
        var people = [['', t('mail_away_nobody')]].concat((data.people || []).map(function (person) {
            return [String(person.id), person.name];
        }));
        var standIn = h.select(people, away.stand_in ? String(away.stand_in) : '');
        var clear = lookButton(h, 'pg-button pg-button-ghost pg-button-sm', t('mail_away_clear'), 'bi-x-circle');

        h.dateField(start, 'date');
        h.dateField(end, 'date');
        start.id = h.nextId('ws-mail-away-start-');
        end.id = h.nextId('ws-mail-away-end-');
        start.name = 'away_start';
        end.name = 'away_end';
        start.value = away.start || '';
        end.value = away.end || '';
        text.id = h.nextId('ws-mail-away-text-');
        text.name = 'away_text';
        text.rows = 5;
        text.maxLength = data.away_max || 5000;
        text.value = away.text || '';
        standIn.id = h.nextId('ws-mail-away-stand-in-');
        standIn.name = 'away_stand_in';
        clear.type = 'button';

        part.appendChild(el('div', 'pg-title-section mb-1', t('mail_away_title')));
        part.appendChild(el('div', 'form-text mt-0 mb-4', t('mail_away_hint')));
        startCell.appendChild(h.formRow(t('mail_away_start'), start));
        endCell.appendChild(h.formRow(t('mail_away_end'), end));
        grid.appendChild(startCell);
        grid.appendChild(endCell);
        part.appendChild(grid);
        part.appendChild(h.formRow(t('mail_away_text'), text, t('mail_away_text_hint')));
        part.appendChild(h.formRow(t('mail_away_stand_in'), standIn));
        part.appendChild(clear);
        form.appendChild(part);

        // A date written here is redrawn in the drawn date field, which
        // otherwise keeps showing the old day.
        start.addEventListener('change', function () {
            if (start.value && (!end.value || end.value < start.value)) {
                end.value = start.value;
                awayDateShown(end);
            }
        });
        clear.addEventListener('click', function () {
            start.value = '';
            end.value = '';
            awayDateShown(start);
            awayDateShown(end);
        });

        return {
            values: function () {
                return { away_start: start.value, away_end: end.value, away_text: text.value, away_stand_in: standIn.value };
            }
        };
    }

        // My e-mail settings: the person's own signature in a drawer, with the
    // lines a mail will carry under it as it is typed, and "I am away" (a
    // range, the answer senders get, a stand-in) once the site has it.
    function mySettings(h) {
        var t = h.t;
        var el = h.el;

        h.api('ws_mail_my_settings').then(function (data) {
            var node = h.offcanvas('ws-mail-my-settings', t('mail_my_settings'));
            var body = h.clear(node.querySelector('.drawer-body'));
            var footer = h.clear(node.querySelector('.drawer-footer'));
            var form = el('form', 'ws-mail-my-settings');
            var field = el('textarea', 'pg-input');
            var preview = el('div', 'ws-mail-new-signature small fg-secondary');
            var lines = el('div', 'ws-mail-new-signature-text');
            // The box's Signature differs by mailbox: a stand-in under the
            // person's own lines, drawn apart so it never reads as their text.
            var standIn = el('span', 'fst-italic', '[' + t('mail_my_signature_box') + ']');
            var save = lookButton(h, 'pg-button pg-button-fill', t('mail_my_settings_save'), 'bi-check2');

            node.querySelector('.drawer-title').textContent = t('mail_my_settings');
            footer.classList.remove('d-none');
            form.noValidate = true;
            field.id = h.nextId('ws-mail-my-signature-');
            field.name = 'signature';
            field.rows = 6;
            field.maxLength = data.max || 1000;
            field.value = data.signature || '';

            function draw() {
                lines.textContent = signatureLines(data.writer, field.value, { name: '', signature: '' }) + '\n';
                lines.appendChild(standIn);
            }

            form.appendChild(h.formRow(t('mail_my_signature'), field, t('mail_my_signature_hint') + ' ' + t('mail_my_signature_limits')));
            preview.appendChild(el('div', '', t('mail_my_signature_preview')));
            preview.appendChild(lines);
            form.appendChild(preview);

            var away = data.away_ready ? awayPart(h, form, data) : null;

            body.appendChild(form);
            footer.appendChild(save);
            draw();
            field.addEventListener('input', draw);

            function submit() {
                var payload = { signature: field.value };

                save.disabled = true;

                if (away) {
                    Object.assign(payload, away.values());
                }

                h.api('ws_mail_my_settings_save', payload).then(function () {
                    h.hideOffcanvas(node);
                    h.toast(t('mail_my_settings_saved'), 'success');
                }).catch(function (error) {
                    h.fail(error);
                }).then(function () {
                    save.disabled = false;
                });
            }

            form.addEventListener('submit', function (event) {
                event.preventDefault();
                submit();
            });
            save.addEventListener('click', submit);
            h.showOffcanvas(node);
        }).catch(function (error) {
            h.fail(error);
        });
    }

    // Remind me if no answer comes (mail_remind.php): No, or 1, 3 or 7 days
    // from the mail's sending; an incoming mail in the conversation ends it.
    function noAnswerField(h) {
        var t = h.t;
        var choice = h.select([
            ['', t('mail_no_answer_none')], ['1', t('mail_no_answer_1')], ['3', t('mail_no_answer_3')], ['7', t('mail_no_answer_7')]
        ], '');

        choice.classList.add('w-auto');
        choice.id = h.nextId('ws-mail-no-answer-');
        choice.name = 'remind_days';

        return {
            node: h.formRow(t('mail_no_answer'), choice),
            value: function () {
                return choice.value;
            }
        };
    }

    // Send later (mail_later.php): a link that opens a time field, typed in
    // the writer's own zone; Send at once closes and clears it. The server
    // reads the time and refuses one that is past or too far.
    function laterField(h) {
        var t = h.t;
        var el = h.el;
        var wrap = el('div', 'ws-mail-later mb-3');
        var open = lookButton(h, 'pg-button pg-button-ghost pg-button-sm', t('mail_later'), 'bi-clock');
        var field = el('input', 'pg-input pg-input-sm');
        var close = lookButton(h, 'pg-button pg-button-ghost pg-button-sm', t('mail_later_none'), 'bi-x-lg');
        var row;
        var heard = [];

        // Whether a time is set, told to the form so its Send says what it does.
        function tell() {
            var on = !row.hidden && !!field.value;

            heard.forEach(function (callback) { callback(on); });
        }

        // The panel's own date-and-time control (pgDateField() in
        // workspace.js): the input stays the ISO store the post reads.
        if (h.dateField) {
            h.dateField(field, 'datetime-local');
        }

        field.name = 'send_later';
        row = h.formRow(t('mail_later_at'), field, t('mail_later_hint'));
        row.appendChild(close);
        row.hidden = true;
        wrap.appendChild(open);
        wrap.appendChild(row);

        open.addEventListener('click', function () {
            open.hidden = true;
            row.hidden = false;
            field.focus();
            tell();
        });
        close.addEventListener('click', function () {
            field.value = '';
            row.hidden = true;
            open.hidden = false;
            tell();
        });
        field.addEventListener('change', tell);
        field.addEventListener('input', tell);

        return {
            node: wrap,
            value: function () {
                return row.hidden ? '' : field.value;
            },
            onChange: function (callback) {
                heard.push(callback);
            }
        };
    }

    // A button's words and icon changed in place.
    function relabel(h, button, label, iconName) {
        var fresh = lookButton(h, '', label, iconName);

        while (button.firstChild) {
            button.removeChild(button.firstChild);
        }

        while (fresh.firstChild) {
            button.appendChild(fresh.firstChild);
        }
    }

    // A draft kept on the server brings its files into the form's Files
    // list, sent by id and checked again at Send, and, when it keeps a
    // formatted body the form does not show, the server's note under the
    // text (mail_drafts_screen.php).
    function draftKept(h, draft, library, after, redraw) {
        if (!draft) {
            return;
        }

        (draft.files || []).forEach(function (file) {
            if (!library.some(function (picked) { return picked.id === file.id; })) {
                library.push({ id: file.id, name: file.name });
            }
        });

        redraw();

        if (draft.html_note && after && after.parentNode) {
            var note = h.el('p', 'pg-field-help mt-2 mb-0', draft.html_note);

            note.setAttribute('data-ws-mail-draft-html', '');
            after.parentNode.insertBefore(note, after.nextSibling);
        }
    }

    // The Files ids of a form's list, as Save draft keeps them.
    function draftFileIds(library) {
        return library.map(function (file) { return file.id; }).join(',');
    }

    // Undo send (mail_later.php): a mail the panel sent waits data.undo
    // seconds under a notice with "Undo"; after the wait the browser asks
    // for it to leave, and the general job sends it if the page was closed.
    // Undo turns it back into its draft, which reopen(draft) opens.
    function undoLine(h, data, reopen) {
        var t = h.t;
        var done = false;
        var line = null;
        var timer = window.setTimeout(function () {
            done = true;

            if (line && line.hide) {
                line.hide();
            }

            h.api('ws_mail_later_send', { item_id: data.item_id }).then(function (result) {
                h.toast(result.state === 'failed' ? t('mail_new_failed') : t('mail_new_sent'), result.state === 'failed' ? 'warning' : 'success');
            }).catch(function () {
                // The job took it first: it is on its way already.
                h.toast(t('mail_new_sent'), 'success');
            });
        }, data.undo * 1000);

        line = h.toast(t('mail_undo_wait'), 'dark', {
            label: t('mail_undo'),
            delay: data.undo * 1000,
            onClick: function () {
                if (done) {
                    return;
                }

                done = true;
                window.clearTimeout(timer);

                h.api('ws_mail_undo_send', { item_id: data.item_id }).then(function (result) {
                    h.toast(t('mail_undo_done'), 'success');
                    reopen(result.draft);
                }).catch(function (error) {
                    h.fail(error);
                });
            }
        });
    }

    // The draft a mail taken back became, with the files the form had:
    // the Files ones by id, the computer's ones as the browser holds them.
    function undoDraft(draft, library, uploads) {
        draft.files = (draft.files || []).concat(library.map(function (file) {
            return { id: file.id, name: file.name };
        }));
        draft.uploads = uploads;

        return draft;
    }

    // Save draft, beside Send in a form opened from a draft kept on the
    // server: the form's fields written back to it, so a change is never
    // lost by closing the form (mail_drafts_screen.php).
    function draftSave(h, draft, fields) {
        var save = lookButton(h, 'pg-button pg-button-quiet me-2', draft.labels.save, 'bi-floppy');

        save.addEventListener('click', function () {
            save.disabled = true;

            h.api('ws_mail_draft_save', Object.assign({ draft_id: draft.id }, fields())).then(function () {
                save.disabled = false;
                h.toast(draft.labels.saved, 'success');
            }).catch(function (error) {
                save.disabled = false;
                h.fail(error);
            });
        });

        return save;
    }

    function compose(h, options) {
        options = options || {};

        h.api('ws_mail_compose').then(function (data) {
            newForm(h, data.boxes || [], data.writer || '', Object.assign({}, options, { own: data.own_signature || '' }), data.file_field || '');
        }).catch(function (error) {
            h.fail(error);
        });
    }

    // source: { kind: 'messages' | 'mail', ids }. options.channel and
    // options.sent as compose() takes them; the source's channel is the
    // default.
    function forward(h, source, options) {
        options = options || {};

        h.api('ws_mail_forward', { kind: source.kind, ids: source.ids.join(',') }).then(function (data) {
            var fill = data.forward || null;

            newForm(h, data.boxes || [], data.writer || '', {
                channel: options.channel || (fill ? fill.channel_id : 0),
                sent: options.sent,
                fill: fill,
                own: data.own_signature || ''
            });
        }).catch(function (error) {
            h.fail(error);
        });
    }

    function newForm(h, boxes, writer, options, fileField) {
        var t = h.t;
        var el = h.el;
        var fill = options.fill || null;
        var title = fill ? t('mail_fwd') : t('mail_new');
        var node = h.offcanvas('ws-mail-compose', title);
        var body = h.clear(node.querySelector('.drawer-body'));
        var footer = h.clear(node.querySelector('.drawer-footer'));
        // A draft kept on the server fills the form; the browser's kept
        // form is neither read nor written for it (mail_drafts_screen.php).
        var server = options.draft || null;
        // A forward keeps its unsent form apart, and only for its source.
        var key = newDraftKey(h.cfg.api_url, h.cfg.me) + (fill ? '|fwd' : '');
        var kept = server ? null : newDraftRead(key);
        // Files the browser still holds for a mail taken back with Undo.
        var files = (server && server.uploads) ? server.uploads.slice() : [];
        // The source's files the forward carries; each can be taken out.
        var carried = fill ? fill.files.slice() : [];
        var timer = 0;

        if (fill && kept && (kept.source !== fill.source)) {
            kept = null;
        }

        node.querySelector('.drawer-title').textContent = title;

        if (!boxes.length) {
            footer.classList.add('d-none');
            body.appendChild(el('div', 'ws-empty', t('mail_new_none')));
            h.showOffcanvas(node);
            return;
        }

        footer.classList.remove('d-none');

        var form = el('form', 'ws-mail-new');
        form.noValidate = true;
        form.setAttribute('data-ws-mail-new-form', '');
        body.appendChild(form);

        function boxOf(id) {
            return boxes.filter(function (box) { return box.id === id; })[0] || null;
        }

        // The mailbox: the one keeping its mail in the channel the form was
        // opened from, else the kept form's, else the first. A kept forward
        // keeps the mailbox it was given.
        var start = (fill && kept) ? boxOf(kept.box) : null;

        if (!start && options.channel) {
            start = boxes.filter(function (box) {
                return box.channels.some(function (channel) { return channel.id === options.channel; });
            })[0] || null;
        }

        start = start || (server && boxOf(server.box_id)) || (kept && boxOf(kept.box)) || boxes[0];

        var from = h.select(boxes.map(function (box) {
            return [String(box.id), box.name + ' <' + box.address + '>'];
        }), String(start.id));
        from.name = 'box_id';
        form.appendChild(h.formRow(t('mail_new_from'), from));

        // A draft whose mailbox was removed: From starts on another box,
        // and the server's note says so (mail_drafts_screen.php).
        if (server && server.box_note) {
            var boxNote = el('p', 'pg-field-help mb-3', server.box_note);

            boxNote.setAttribute('data-ws-mail-draft-box-note', '');
            form.appendChild(boxNote);
        }

        var where = el('select', 'pg-input pg-input-sm');
        where.name = 'channel_id';
        form.appendChild(h.formRow(t('mail_new_channel'), where, t('mail_new_channel_hint')));

        function input(name, label, type, hint) {
            var field = el('input', 'pg-input pg-input-sm');

            field.type = type || 'text';
            field.name = name;
            field.autocomplete = 'off';

            if (name !== 'subject') {
                // Several addresses, separated by commas.
                field.inputMode = 'email';
                field.spellcheck = false;
                field.setAttribute('autocapitalize', 'off');
            } else {
                field.maxLength = 200;
            }

            var row = h.formRow(label, field, hint);

            form.appendChild(row);

            return { field: field, row: row };
        }

        var to = input('to', t('mail_new_to'), 'text', t('mail_new_addresses'));
        var copies = el('div', 'ws-mail-new-copies');
        var showCopies = lookButton(h, 'pg-button pg-button-ghost pg-button-sm ws-mail-new-cc-toggle', t('mail_new_cc_bcc'), 'bi-plus-lg');

        form.appendChild(showCopies);
        form.appendChild(copies);

        var cc = input('cc', t('mail_new_cc'));
        var bcc = input('bcc', t('mail_new_bcc'));

        copies.appendChild(cc.row);
        copies.appendChild(bcc.row);
        suggest(h, to.field);
        suggest(h, cc.field);
        suggest(h, bcc.field);

        var subject = input('subject', t('mail_new_subject'));
        // A forward's quote is plain text, so it keeps the text area.
        var body = mailText(h, null, '', t('mail_new_text'), !!fill);

        form.appendChild(h.formRow(t('mail_new_text'), body.node));

        // The mailbox's Signature (or its name), as the mail will carry it.
        var signature = el('div', 'ws-mail-new-signature small fg-secondary');

        body.node.parentNode.appendChild(signature);

        var list = el('ul', 'ws-mail-new-files list-unstyled mb-0');
        // Files picked from Files, posted by id (file_ids).
        var library = [];

        // The forward's carried files first, then the person's own.
        function drawFiles() {
            fileRows(h, list, [carried, library, files]);
        }

        var fileRow = h.formRow(t('mail_new_files'), filesField(h, fileField, library, files, drawFiles), t('mail_new_files_hint'));
        // Send later (mail_later.php).
        var later = laterField(h);

        form.appendChild(later.node);

        // Remind me if no answer comes (mail_remind.php).
        var noAnswer = noAnswerField(h);

        form.appendChild(noAnswer.node);
        fileRow.appendChild(list);
        form.appendChild(fileRow);
        draftKept(h, server, library, body.node, drawFiles);

        function drawBox(channelId) {
            var box = boxOf(parseInt(from.value, 10)) || boxes[0];
            var chosen = channelId || parseInt(where.value, 10) || 0;

            h.clear(where);
            box.channels.forEach(function (channel) {
                // A mailbox kept in no channel keeps the mail itself.
                var option = el('option', '', channel.mailbox ? t('mail_new_in_mailbox') : '#' + channel.name);

                option.value = String(channel.id);
                option.selected = (channel.id === chosen);
                where.appendChild(option);
            });

            h.clear(signature);
            signature.appendChild(el('div', '', t('mail_new_signature')));
            signature.appendChild(el('div', 'ws-mail-new-signature-text', signatureLines(writer, options.own, box)));
        }

        function current() {
            var value = {
                box: parseInt(from.value, 10) || 0,
                channel: parseInt(where.value, 10) || 0,
                to: to.field.value,
                cc: cc.field.value,
                bcc: bcc.field.value,
                subject: subject.field.value,
                text: body.value(),
                at: Date.now()
            };

            if (fill) {
                value.source = fill.source;
            }

            return value;
        }

        // The forward's subject and quote, the person's words to go above.
        function filled() {
            subject.field.value = fill.subject;
            body.set(fill.text);
            body.input.setSelectionRange(0, 0);
        }

        // Saved 400 ms after typing pauses; an empty form drops the slot.
        function keep() {
            if (server) {
                return;
            }

            window.clearTimeout(timer);
            timer = window.setTimeout(function () {
                var value = current();

                newDraftStore(key, newDraftFresh(JSON.stringify(value), value.at) ? value : null);
            }, 400);
        }

        function setCopies(open) {
            copies.hidden = !open;
            showCopies.hidden = open;
        }

        if (kept) {
            to.field.value = kept.to;
            cc.field.value = kept.cc;
            bcc.field.value = kept.bcc;
            subject.field.value = kept.subject;
            body.set(kept.text);
        } else if (server) {
            to.field.value = server.to || '';
            cc.field.value = server.cc || '';
            bcc.field.value = server.bcc || '';
            subject.field.value = server.subject || '';
            body.set(server.text || '');
        } else if (fill) {
            filled();
        }

        var keptChannel = (kept && (start.id === kept.box)) ? kept.channel : 0;

        drawBox(fill ? (keptChannel || options.channel || 0) : (options.channel || keptChannel));
        setCopies(!!(cc.field.value || bcc.field.value));
        drawFiles();

        // The source's files that do not fit a mail are named, not carried.
        if (fill && fill.left.length) {
            form.insertBefore(el('div', 'alert theme-warning small mb-5', t('mail_fwd_left', fill.left.join(', '))), form.firstChild);
        }

        from.addEventListener('change', function () {
            drawBox(0);
            keep();
        });
        where.addEventListener('change', keep);
        showCopies.addEventListener('click', function () {
            setCopies(true);
            cc.field.focus();
        });
        form.addEventListener('input', keep);

        if (kept) {
            var note = el('div', 'alert theme-info small d-flex align-items-center gap-3 mb-5', '');
            var discard = lookButton(h, 'pg-button pg-button-ghost pg-button-sm ms-auto', t('mail_new_discard'), 'bi-trash');

            note.appendChild(el('span', '', t('mail_new_draft')));
            discard.addEventListener('click', function () {
                window.clearTimeout(timer);
                newDraftStore(key, null);
                form.reset();
                body.set('');
                files = [];
                carried = fill ? fill.files.slice() : [];
                library.length = 0;

                if (fill) {
                    filled();
                }

                drawFiles();
                drawBox(0);
                setCopies(false);
                note.parentNode.removeChild(note);
                to.field.focus();
            });
            note.appendChild(discard);
            form.insertBefore(note, form.firstChild);
        }

        var send = lookButton(h, 'pg-button pg-button-fill', t('mail_new_send'), 'bi-send');

        // The field a refusal names (ws_mail_send_error_field()) is marked
        // beside the notice and focused, till it is changed.
        function markField(name) {
            var fields = { to: to.field, cc: cc.field, bcc: bcc.field, subject: subject.field, text: body.input };
            var field = fields[name];

            if (!field) {
                return;
            }

            if ((name === 'cc') || (name === 'bcc')) {
                setCopies(true);
            }

            field.classList.add('is-invalid');
            field.setAttribute('aria-invalid', 'true');
            field.addEventListener('input', function () {
                field.classList.remove('is-invalid');
                field.removeAttribute('aria-invalid');
            }, { once: true });
            field.focus();
        }

        function sendNew(anyway) {
            var fields = current();
            var empty = [[to.field, fields.to], [subject.field, fields.subject], [body.input, fields.text]].filter(function (pair) {
                return !pair[1].trim();
            })[0];

            if (empty) {
                empty[0].focus();
                return;
            }

            send.disabled = true;
            domainWarningClear(footer);

            var post = {
                box_id: fields.box, channel_id: fields.channel, to: fields.to, cc: fields.cc, bcc: fields.bcc,
                subject: fields.subject, text: fields.text
            };

            if (body.rich) {
                post.format = 'markup';
            }

            if (anyway) {
                post.send_anyway = 1;
            }

            if (server) {
                post.draft_id = server.id;
            }

            if (noAnswer.value()) {
                post.remind_days = noAnswer.value();
            }

            if (later.value()) {
                post.send_later = later.value();
            } else {
                // Undo send: the mail waits a few seconds (mail_later.php).
                post.undo = 1;
            }

            if (fill) {
                post.forward_kind = fill.kind;
                post.forward_ids = fill.ids.join(',');
                post.forward_files = carried.map(function (file) { return file.id; }).join(',');
            }

            if (library.length) {
                post.file_ids = library.map(function (file) { return file.id; }).join(',');
            }

            // A forward's carried files are Files ids, as the library's are.
            var sentFiles = { library: carried.concat(library), uploads: files.slice() };

            formPost(h, 'ws_mail_new', post, files).then(function (data) {
                window.clearTimeout(timer);
                newDraftStore(key, null);
                send.disabled = false;
                h.hideOffcanvas(node);

                if (data.undo) {
                    undoLine(h, data, function (back) {
                        compose(h, { draft: undoDraft(back, sentFiles.library, sentFiles.uploads), channel: back.channel_id, sent: options.sent });
                    });
                } else {
                    h.toast(data.state === 'failed' ? t('mail_new_failed') : (data.state === 'later' ? t('mail_later_set') : t('mail_new_sent')), data.state === 'failed' ? 'warning' : 'success');
                }

                if (options.sent) {
                    options.sent(data);
                }
            }).catch(function (error) {
                send.disabled = false;

                if (error.code === 'unknown_domain') {
                    domainWarning(h, footer, error.message, function () { sendNew(true); }, to.field);
                    return;
                }

                h.fail(error);
                markField(error.field);
            });
        }

        send.addEventListener('click', function () {
            sendNew(false);
        });

        // While a time is set, Send says it sends later.
        later.onChange(function (on) {
            relabel(h, send, on ? t('mail_later') : t('mail_new_send'), on ? 'bi-clock' : 'bi-send');
        });

        if (server) {
            footer.appendChild(draftSave(h, server, function () {
                var fields = current();

                return { to: fields.to, cc: fields.cc, bcc: fields.bcc, subject: fields.subject, text: fields.text, format: body.rich ? 'markup' : '', file_ids: draftFileIds(library) };
            }));
        }

        footer.appendChild(send);
        h.showOffcanvas(node);
        (to.field.value ? body.input : to.field).focus();
    }

    window.PGWsMail = {
        node: node,
        draft: draftNode,
        plain: plain,
        screen: screen,
        compose: compose,
        forward: forward,
        newDraftKey: newDraftKey,
        newDraftFresh: newDraftFresh,
        picturesKey: picturesKey,
        picturesSenders: picturesSenders,
        picturesAdd: picturesAdd,
        frameHeight: frameHeight,
        footKeys: footKeys,
        pillLabel: pillLabel
    };
})();
