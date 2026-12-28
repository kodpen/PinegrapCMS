/**
 * Pinegrap - Enterprise Website Platform
 *
 * The walk-in queue's places list and a place's screen (view_queue_places.php,
 * edit_queue_place.php): opens the Add place and Add desk drawers, fills the
 * desk drawer from a desk row's Edit (and empties it again for Add desk), adds and
 * removes the Set-up rows (services, days off, priority groups) from their
 * <template>s, gives a new service the first free letter and switches the
 * notice texts' tabs, and opens the Set-up row the address names. Nothing is saved here: the forms post it all.
 *
 * Loaded with a plain <script src> by the screens; no .min twin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var phone = window.matchMedia('(max-width: 575.98px)');

    // A drawer opens through pgUI, from the right or, on a phone, as a sheet
    // from the bottom; one carrying data-open opens with the screen.
    function openDrawer(drawer) {
        if (!drawer || !window.pgUI) {
            return;
        }
        drawer.classList.toggle('drawer-end', !phone.matches);
        drawer.classList.toggle('drawer-bottom', phone.matches);
        // Its button empties or fills it anew, so a press beside it or
        // Escape asks before what was typed goes.
        if (window.pgFormKeeper && (drawer.hasAttribute('data-pg-queue-empty') || drawer.hasAttribute('data-pg-queue-desk-drawer'))) {
            window.pgFormKeeper.guardWindow(drawer, { ui: window.pgUI.drawer });
        }
        window.pgUI.drawer.show(drawer);
    }

    // An address naming a Set-up row (#pg-fold-keep, from the settings' keep
    // periods) opens that row and scrolls to it.
    function openNamedRow() {
        var name = String(window.location.hash || '').slice(1);
        var row = /^pg-fold-[a-z0-9-]+$/.test(name) ? document.getElementById(name) : null;

        if (row && window.pgSettingsFoldReveal) {
            window.pgSettingsFoldReveal(row);
            row.scrollIntoView({ block: 'center', behavior: 'instant' });
        }
    }

    function freeLetter(list) {
        var taken = {};
        list.querySelectorAll('[data-pg-queue-letter]').forEach(function (input) {
            taken[input.value.toUpperCase()] = true;
        });
        for (var code = 65; code <= 90; code++) {
            if (!taken[String.fromCharCode(code)]) {
                return String.fromCharCode(code);
            }
        }
        return '';
    }

    // The reason of a refused save goes with the values it was about.
    function dropReason(drawer) {
        drawer.querySelectorAll('.software_error').forEach(function (box) {
            box.remove();
        });
    }

    // The desk drawer serves Add desk and a row's Edit: the title, the
    // button and its name follow, and the fields take the desk's values
    // (desk null: empty name, every service ticked).
    function fillDeskDrawer(drawer, desk) {
        var editing = desk !== null;
        dropReason(drawer);
        var submit = drawer.querySelector('[data-pg-queue-desk-submit]');
        drawer.querySelector('[data-pg-queue-desk-title]').textContent = drawer.getAttribute(editing ? 'data-edit-title' : 'data-add-title');
        submit.textContent = drawer.getAttribute(editing ? 'data-edit-button' : 'data-add-button');
        submit.name = editing ? 'submit_desk_save' : 'submit_desk_add';
        submit.value = editing ? String(desk.id) : '1';
        drawer.querySelector('[name="desk_name"]').value = editing ? desk.name : '';
        drawer.querySelectorAll('[name="desk_services[]"]').forEach(function (box) {
            box.checked = !editing || desk.services.indexOf(box.value) !== -1;
        });
    }

    // A drawer opened from its button starts empty: what a refused add left
    // in it, or was typed before Cancel, goes. A number starts at its least.
    function emptyDrawer(drawer) {
        dropReason(drawer);
        drawer.querySelectorAll('input:not([type="hidden"]), select').forEach(function (field) {
            if (field.tagName === 'SELECT') {
                field.selectedIndex = 0;
            } else if (field.type === 'checkbox') {
                field.checked = false;
            } else {
                field.value = field.type === 'number' ? field.min : '';
            }
        });
    }

    document.addEventListener('click', function (event) {
        var opener = event.target.closest('[data-pg-queue-drawer]');
        if (opener) {
            var target = document.getElementById(opener.getAttribute('data-pg-queue-drawer'));
            if (target && target.hasAttribute('data-pg-queue-desk-drawer')) {
                fillDeskDrawer(target, null);
            } else if (target && target.hasAttribute('data-pg-queue-empty')) {
                emptyDrawer(target);
            }
            openDrawer(target);
            return;
        }

        // Without this script the link reloads the screen with the drawer
        // filled by the server.
        var edit = event.target.closest('[data-pg-queue-desk-edit]');
        var deskDrawer = document.querySelector('[data-pg-queue-desk-drawer]');
        if (edit && deskDrawer && window.pgUI) {
            event.preventDefault();
            fillDeskDrawer(deskDrawer, JSON.parse(edit.getAttribute('data-pg-queue-desk-edit')));
            openDrawer(deskDrawer);
            return;
        }

        var add = event.target.closest('[data-pg-queue-add]');
        if (add) {
            var kind = add.getAttribute('data-pg-queue-add');
            var list = document.querySelector('[data-pg-queue-list="' + kind + '"]');
            var row = document.querySelector('[data-pg-queue-template="' + kind + '"]').content.firstElementChild.cloneNode(true);
            var letter = row.querySelector('[data-pg-queue-letter]');
            if (letter) {
                letter.value = freeLetter(list);
            }
            list.appendChild(row);
            if (window.pgFields) {
                window.pgFields.init(row);
            }
            var first = row.querySelector('input:not([type="hidden"]):not([data-pg-queue-letter])');
            if (first) {
                first.focus();
            }
            return;
        }

        var remove = event.target.closest('[data-pg-queue-remove]');
        if (remove) {
            remove.closest('[data-pg-queue-row]').remove();
            return;
        }

        var tab = event.target.closest('[data-pg-queue-tab]');
        if (tab) {
            var key = tab.getAttribute('data-pg-queue-tab');
            tab.parentElement.querySelectorAll('[data-pg-queue-tab]').forEach(function (other) {
                other.setAttribute('aria-pressed', other === tab ? 'true' : 'false');
            });
            document.querySelectorAll('[data-pg-queue-pane]').forEach(function (pane) {
                pane.hidden = pane.getAttribute('data-pg-queue-pane') !== key;
            });
        }
    });

    // pgUI comes with the footer, after this script.
    window.addEventListener('load', function () {
        document.querySelectorAll('dialog[data-open]').forEach(openDrawer);
        openNamedRow();
    });
})();
