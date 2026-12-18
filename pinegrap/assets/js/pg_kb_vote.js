/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Was this helpful?" on a collection record's page. The server draws the
 * Yes and No buttons hidden (data-pg-kb-vote, data-pg-kb-record:
 * _pg_sw_apply_kb_vote_bindings()) and adds this file only to a page that
 * holds one (pg_kb_vote_inject()). For a record this browser has not
 * answered, the buttons are shown; a press posts the answer to kb_vote.php
 * and the buttons give way to a thank-you line. A record the cookie already
 * lists shows the thank-you line at once, so a page served from a cache
 * still asks only once.
 *
 * Plain ES5 and no jQuery: it has to work whatever the design loads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var config = window.pgKbVote || {};

    function answered(record) {
        var name = String(config.cookie || 'pg_kb_votes') + '=';
        var parts = document.cookie ? document.cookie.split(';') : [];
        for (var i = 0; i < parts.length; i++) {
            var part = parts[i].replace(/^\s+/, '');
            if (part.indexOf(name) === 0) {
                var ids = decodeURIComponent(part.substring(name.length)).split('.');
                for (var j = 0; j < ids.length; j++) {
                    if (ids[j] === record) return true;
                }
            }
        }
        return false;
    }

    function buttonsOf(record) {
        var all = document.querySelectorAll('[data-pg-kb-vote][data-pg-kb-record]');
        var out = [];
        for (var i = 0; i < all.length; i++) {
            if (all[i].getAttribute('data-pg-kb-record') === record) out.push(all[i]);
        }
        return out;
    }

    function show(el, on) {
        if (on) {
            el.removeAttribute('hidden');
            el.classList.remove('d-none');
        } else {
            el.setAttribute('hidden', '');
            el.classList.add('d-none');
        }
    }

    function holds(buttons) {
        for (var i = 0; i < buttons.length; i++) {
            if (document.activeElement === buttons[i]) return true;
        }
        return false;
    }

    // Where the focus may be when the answer comes and the vote still owns
    // it: on one of the buttons (a link keeps the focus while disabled), or
    // on the page itself (Chrome takes the focus off a <button> the moment
    // it is disabled, and it falls to the body).
    function stillHeld(buttons) {
        var active = document.activeElement;
        return !active || active === document.body || holds(buttons);
    }

    // The thank-you line, once per record, after the last of its buttons.
    // When the vote was given with the focus on one of the buttons, which
    // are hidden now, the focus moves to the line (tabindex -1: reached by
    // the script only), so a keyboard or screen reader user is not sent back
    // to the top of the page and hears the line. It is not taken from an
    // element the user moved to while the answer was on its way.
    function thank(record, text, hadFocus) {
        var buttons = buttonsOf(record);
        if (!buttons.length) return null;
        var had = !!hadFocus && stillHeld(buttons);
        for (var i = 0; i < buttons.length; i++) show(buttons[i], false);
        var last = buttons[buttons.length - 1];
        var note = last.parentNode.querySelector('[data-pg-kb-thanks]');
        if (!note) {
            note = document.createElement('p');
            note.className = 'pg-kb-vote-thanks mb-0';
            note.setAttribute('role', 'status');
            note.setAttribute('tabindex', '-1');
            note.setAttribute('data-pg-kb-thanks', '');
            last.parentNode.insertBefore(note, last.nextSibling);
        }
        note.textContent = text;
        if (had && note.focus) note.focus();
        return note;
    }

    function send(button) {
        var record = button.getAttribute('data-pg-kb-record');
        var buttons = buttonsOf(record);
        // Read before the buttons are disabled: disabling a focused <button>
        // takes the focus off it, a link keeps it.
        var hadFocus = holds(buttons);
        for (var i = 0; i < buttons.length; i++) buttons[i].disabled = true;
        var body = 'record=' + encodeURIComponent(record) + '&answer=' + encodeURIComponent(button.getAttribute('data-pg-kb-vote'));
        var request = new XMLHttpRequest();
        request.open('POST', String(config.url || ''), true);
        request.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        request.setRequestHeader('X-PG-Vote', '1');
        request.onreadystatechange = function () {
            if (request.readyState !== 4) return;
            // 409: this browser answered already, from another tab.
            if (request.status === 200 || request.status === 409) {
                thank(record, String(config.thanks || ''), hadFocus);
                return;
            }
            // 404: the record was deleted, unpublished or taken off its
            // collection after the page was opened; 400: the request can
            // never be taken. Asking again would fail the same way.
            if (request.status === 404 || request.status === 400) {
                thank(record, String(config.gone || config.failed || ''), hadFocus);
                return;
            }
            var note = thank(record, String(config.failed || ''), hadFocus);
            for (var k = 0; k < buttons.length; k++) {
                buttons[k].disabled = false;
                show(buttons[k], true);
            }
            // Back to the button pressed, shown again, when the line took
            // the focus.
            if (note && document.activeElement === note) button.focus();
        };
        request.send(body);
    }

    function start() {
        var buttons = document.querySelectorAll('[data-pg-kb-vote][data-pg-kb-record]');
        for (var i = 0; i < buttons.length; i++) {
            var button = buttons[i];
            var record = button.getAttribute('data-pg-kb-record');
            // No record shown (not found, or no access): the buttons stay hidden.
            if (!/^[1-9][0-9]*$/.test(record || '')) continue;
            if (answered(record)) {
                thank(record, String(config.thanks || ''), false);
                continue;
            }
            show(button, true);
            button.addEventListener('click', function (event) {
                event.preventDefault();
                if (!this.disabled) send(this);
            });
            // A link bound to a vote is drawn role="button"; a button
            // answers Space too, which a link does not by itself (a real
            // button gets its click from the browser).
            if (String(button.tagName).toLowerCase() !== 'button') {
                button.addEventListener('keydown', function (event) {
                    if (event.key !== ' ' && event.key !== 'Spacebar') return;
                    event.preventDefault();
                    if (!this.disabled) send(this);
                });
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
