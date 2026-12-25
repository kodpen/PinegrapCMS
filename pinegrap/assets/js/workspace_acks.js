/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - read receipts on the channel screen: the "I have read it"
 * button and the "N / M read" count under a message that asks for them, the
 * same in the bar of the pinned message, the list of who has read it and who
 * has not with its Ask again button, and the overview's list of messages
 * waiting for the reader.
 *
 * assets/js/workspace.js draws the conversation and calls in here with its
 * own helpers. What may be done - ask, answer, see the list - is decided by
 * the server (includes/workspace/acks.php) and checked again when it is
 * sent. Every text comes from the #ws-config block.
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

    // A button of the look's recipes (.pg-button): its gap spaces the icon,
    // so the icon carries no margin.
    function lookButton(h, className, label, iconName, title) {
        var node = h.button(className, label, '', title);

        if (iconName) {
            node.insertBefore(h.icon(iconName, ''), node.firstChild);
        }

        return node;
    }

    // Who has read the message and who has not, in a drawer; a receipt from
    // before the message was edited says so, and so does somebody who joined
    // too late to be reminded. Ask again names how many it tells
    // (person.asks), where target.ack.can_again allows it; done(data) gets its
    // answer.
    function people(target, h, done) {
        var t = h.t;
        var el = h.el;
        var node = h.offcanvas('ws-ack-people', t('ack_people'));
        var body = h.clear(node.querySelector('.drawer-body'));

        var footer = h.clear(node.querySelector('.drawer-footer'));
        footer.classList.add('d-none');

        h.api('ws_ack_people', { message_id: target.id }).then(function (data) {
            var asked = (data.read || []).concat(data.unread || []).filter(function (person) { return person.asks; }).length;

            [['read', t('ack_read')], ['unread', t('ack_unread')]].forEach(function (part) {
                var list = data[part[0]] || [];

                body.appendChild(el('div', 'pg-field-label mt-3', part[1] + ' (' + list.length + ')'));

                if (!list.length && part[0] === 'unread') {
                    body.appendChild(el('div', 'small fg-secondary', t('ack_nobody_left')));
                }

                list.forEach(function (person) {
                    var row = el('div', 'ws-ack-person');
                    var face = h.avatar(person, '1.6rem');
                    face.classList.add('flex-shrink-0');
                    row.appendChild(face);
                    row.appendChild(el('span', 'flex-grow-1 text-break', person.name));

                    if (person.time) {
                        var when = el('small', 'fg-secondary text-end flex-shrink-0', person.time);

                        if (person.before_change) {
                            when.appendChild(el('span', 'd-block', t('ack_before_change')));
                        }

                        row.appendChild(when);
                    } else if (person.joined_later) {
                        row.appendChild(el('small', 'fg-secondary text-end flex-shrink-0', t('ack_joined_later')));
                    }

                    body.appendChild(row);
                });
            });

            if (target.ack.can_again && asked) {
                var again = lookButton(h, 'pg-button pg-button-fill', t('ack_again') + ' (' + asked + ')', 'bi-arrow-repeat');

                again.addEventListener('click', function () {
                    again.disabled = true;

                    h.api('ws_ack_request', { message_id: target.id, on: 1, again: 1 }).then(function (answer) {
                        h.hideOffcanvas(node);
                        h.toast(t('ack_again_done'), 'success');
                        done(answer);
                    }).catch(function (error) {
                        again.disabled = false;
                        h.fail(error);
                    });
                });
                footer.appendChild(again);
                footer.classList.remove('d-none');
            }
        }).catch(function (error) {
            h.hideOffcanvas(node);
            h.fail(error);
        });

        h.showOffcanvas(node);
    }

    // The row under a message (or in the pinned bar): the button for the
    // people asked, the count, the list for those who may see it.
    // target: {id, ack}; done(data) gets the answer of ws_ack.
    function node(target, h, done) {
        var t = h.t;
        var el = h.el;
        var ack = target.ack;
        var row = el('div', 'ws-ack' + (ack.done ? ' ws-ack-done' : ''));

        if (ack.can_ack) {
            var read = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', t('ack_button'), 'bi-eye');

            read.addEventListener('click', function (event) {
                event.stopPropagation();
                read.disabled = true;

                h.api('ws_ack', { message_id: target.id }).then(function (data) {
                    done(data);
                }).catch(function (error) {
                    read.disabled = false;
                    h.fail(error);
                });
            });
            row.appendChild(read);
        } else if (ack.mine) {
            var mine = el('span', 'ws-ack-mine');
            mine.appendChild(h.icon('bi-check2', 'me-1'));
            mine.appendChild(document.createTextNode(t('ack_done_mine')));
            row.appendChild(mine);
        }

        var count = ack.can_list ? h.button('ws-ack-count', t('ack_count', ack.count, ack.total), ack.done ? 'bi-check2-all' : 'bi-eye')
            : el('span', 'ws-ack-count', t('ack_count', ack.count, ack.total));

        if (ack.can_list) {
            count.title = t('ack_people');
            count.addEventListener('click', function (event) {
                event.stopPropagation();
                people(target, h, done);
            });
        }

        row.appendChild(count);

        return row;
    }

    // Under a message of the conversation.
    function messageNode(message, view, h) {
        return node(message, h, function (data) {
            if (data && data.message) {
                view.replaceMessage(data.message);
            }

            view.sync();
        });
    }

    // Ask for read receipts on a message, or stop asking.
    function request(message, on, view, h, after) {
        var run = function () {
            h.api('ws_ack_request', { message_id: message.id, on: on ? 1 : 0 }).then(function (data) {
                if (data && data.message) {
                    view.replaceMessage(data.message);
                }

                if (after) {
                    after(data);
                }

                view.sync();
            }).catch(h.fail);
        };

        if (on) {
            run();
            return;
        }

        h.ask(h.t('ack_unrequest_confirm'), h.t('ack_unrequest'), true).then(function (yes) {
            if (yes) {
                run();
            }
        });
    }

    // In the bar of the pinned message: the same row, or a way to ask.
    function pinNode(pin, view, h) {
        var redraw = function (data) {
            if (data && data.message) {
                pin.ack = data.message.ack;
                pin.ack_can_request = !!data.message.ack_can_request;

                if (view.findMessage(data.message.id)) {
                    view.replaceMessage(data.message);
                }
            }

            view.drawBar();
        };

        if (pin.ack) {
            return node(pin, h, redraw);
        }

        if (!pin.ack_can_request) {
            return null;
        }

        var ask = h.button('pg-icon-button pg-icon-button-sm', '', 'bi-eye', h.t('ack_request'));

        ask.addEventListener('click', function () {
            request({ id: pin.id }, true, view, h, redraw);
        });

        return ask;
    }

    // The messages waiting for the reader's receipt, as rows of the
    // Today page's Waiting for you card; answers how many it put there.
    function homeRows(data, view, h, into) {
        var items = (data && data.acks) || [];
        var t = h.t;
        var el = h.el;

        items.forEach(function (item) {
            var row = h.button('ws-today-row ws-today-unread');
            var text = el('span', 'ws-today-row-text');
            var meta = el('small', 'ws-today-row-meta');

            var sign = el('span', 'ws-today-sign');
            sign.appendChild(h.icon('bi-eye'));
            row.appendChild(sign);
            meta.appendChild(el('b', '', item.asker));
            meta.appendChild(document.createTextNode(' ' + t('ack_home_asks') + ' · '));
            meta.appendChild(h.icon(item.channel['private'] ? 'bi-lock' : 'bi-hash'));
            meta.appendChild(document.createTextNode(item.channel.name + ' · ' + item.time));
            text.appendChild(meta);
            text.appendChild(el('span', 'ws-today-row-quote', item.text));
            row.appendChild(text);
            row.title = t('ack_home');
            row.addEventListener('click', function () { view.open(item.channel.id, item.message_id); });
            into.appendChild(row);
        });

        return items.length;
    }

    window.PGWsAcks = {
        node: messageNode,
        request: request,
        pinNode: pinNode,
        homeRows: homeRows
    };
})();
