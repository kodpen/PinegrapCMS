/**
 * Pinegrap - Enterprise Website Platform
 *
 * One picture's menu on the Pictures card of the product and product group
 * screens (pg_pb_render_image_picker()): opened by a tile's three dots or a
 * right click. Its head says the facts the tile was printed with (the
 * data-pg-* attributes of pg_pb_render_picture_tile() and pgPicsTile()), so
 * nothing is asked of the server. Below 576 px it is a sheet from the foot
 * of the screen and adds Move earlier and Move later.
 *
 * The menu only draws and reports the entry chosen; product_builder.js
 * does what each one means (opts.run). The pure part is window.pgPicsMenu.pure,
 * run by tests/product_picture_tiles_test.php in node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function (root) {
    'use strict';

    if (root.pgPicsMenu) {
        return;
    }

    /* ---------------------------------------------------------- pure part */

    // The kind as a person names it: JPEG for every spelling of it.
    function kindLabel(type) {
        type = String(type || '').toLowerCase();

        if (type === 'jpg' || type === 'jpeg' || type === 'jpe') {
            return 'JPEG';
        }

        return (type === 'tif') ? 'TIFF' : type.toUpperCase();
    }

    // The menu's entries, '-' a line between groups, '~' before a key
    // drawn greyed. The cover has no Make cover; a deleted file nothing to
    // view; only a file in the File Manager is shown there. The file
    // actions (the Artifact Canvas, Optimize, Scale down, the two turns) are
    // the File Manager's own: only on a file the person may edit (facts.edit),
    // greyed on a picture kept as an address. Optimize turns into the
    // inactive "Optimized" once done; Scale down shows only above the shop's
    // ceiling. The phone sheet adds the two moves where there is room.
    function entries(facts, place, phone, ceiling) {
        var state = (facts && facts.state) || 'file';
        var index = place.index || 0;
        var out = [];

        if (index > 0) {
            out.push('cover');
        }

        if (phone) {
            if (index > 0) {
                out.push('earlier');
            }
            if (index < (place.total || 1) - 1) {
                out.push('later');
            }
        }

        if (state !== 'gone') {
            out.push('view');
        }

        if (state === 'address') {
            out.push('~edit', '-', '~optimize', '~rotate_left', '~rotate_right');
        } else if (state === 'file' && facts.edit) {
            out.push('edit', '-', facts.optimized ? '~optimized' : 'optimize');

            if (ceiling > 0 && Math.max(facts.width || 0, facts.height || 0) > ceiling) {
                out.push('scale');
            }

            out.push('rotate_left', 'rotate_right');
        }

        out.push('-', 'replace');

        if (state === 'file') {
            out.push('files');
        }

        out.push('-', 'remove');

        return out;
    }

    // What the line under the tiles says after a file action answered:
    // {tone, lead, rest}. A turn says which way; Optimize and Scale down the
    // weight before and after, or that nothing was gained.
    function said(answer, name, label, size) {
        answer = answer || {};

        if (answer.status !== 'success') {
            return { tone: 'bad', lead: String(answer.message || label('failed')), rest: '' };
        }

        var file = function (key) {
            return label(key).replace('{file}', name);
        };
        var facts = answer.facts || {};
        var weight = label('bytes').replace('{before}', size(answer.bytes_before)).replace('{after}', size(answer.bytes_after));

        switch (answer.action) {
            case 'rotate_left':
                return { tone: 'ok', lead: file('turned_left'), rest: '' };
            case 'rotate_right':
                return { tone: 'ok', lead: file('turned_right'), rest: '' };
            case 'optimize':
            case 'scale':
                if (!answer.changed) {
                    return { tone: 'ok', lead: file('as_small'), rest: '' };
                }
                if (answer.action === 'scale') {
                    return { tone: 'ok', lead: file('scaled').replace('{w}', facts.width).replace('{h}', facts.height), rest: weight };
                }
                return { tone: 'ok', lead: file('optimized'), rest: weight };
        }

        return null;
    }

    // The head's second line: "4000 × 3000 px · 2.8 MB · JPEG", a part the
    // tile does not know left out.
    function factsLine(facts, label, size) {
        facts = facts || {};

        if (facts.state === 'gone') {
            return label('gone');
        }

        if (facts.state === 'address') {
            return label('address') + (facts.host ? ' · ' + facts.host : '');
        }

        var parts = [];

        if (facts.width > 0 && facts.height > 0) {
            parts.push(label('px').replace('{w}', facts.width).replace('{h}', facts.height));
        }

        if (facts.bytes > 0) {
            parts.push(size(facts.bytes));
        }

        if (facts.type) {
            parts.push(kindLabel(facts.type));
        }

        return parts.join(' · ');
    }

    /* The image_profile an upload from the card is sent with: 'product'
       (compressed, scaled down to the shop's ceiling) unless the options
       sheet's "Compress and scale down" switch is off or greyed, when the
       field is left out and add_file.php stores the file as sent. A card
       without the switch keeps sending 'product'. */
    function uploadProfile(sw) {
        return (!sw || (sw.checked && !sw.disabled)) ? 'product' : '';
    }

    var pure = { kindLabel: kindLabel, entries: entries, factsLine: factsLine, said: said, uploadProfile: uploadProfile };
    var doc = root.document;

    if (!doc || !doc.createElement) {
        root.pgPicsMenu = { pure: pure };
        return;
    }

    /* ------------------------------------------------------------ the DOM */

    var ICONS = {
        cover: 'bi-star',
        earlier: 'bi-arrow-left',
        later: 'bi-arrow-right',
        view: 'bi-eye',
        replace: 'bi-arrow-left-right',
        files: 'bi-folder2-open',
        remove: 'bi-x-lg',
        edit: 'bi-pencil',
        optimize: 'bi-lightning-charge',
        optimized: 'bi-check-lg',
        scale: 'bi-arrows-angle-contract',
        rotate_left: 'bi-arrow-counterclockwise',
        rotate_right: 'bi-arrow-clockwise'
    };

    var current = null;

    function esc(value) {
        return String(value === undefined || value === null ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    // What the tile was printed with.
    function readFacts(tile) {
        var number = function (name) {
            return parseInt(tile.getAttribute('data-pg-' + name), 10) || 0;
        };
        var name = tile.getAttribute('data-pg-name') || '';
        var host = '';

        if (/^https?:\/\//i.test(name)) {
            host = name.replace(/^https?:\/\//i, '').split(/[/?#]/)[0];
        }

        return {
            state: tile.getAttribute('data-pg-state') || 'file',
            id: number('id'),
            folder: number('folder'),
            width: number('w'),
            height: number('h'),
            bytes: number('bytes'),
            type: tile.getAttribute('data-pg-type') || '',
            optimized: tile.getAttribute('data-pg-opt') === '1',
            edit: tile.getAttribute('data-pg-edit') === '1',
            name: name,
            host: host
        };
    }

    function items() {
        return current ? Array.prototype.slice.call(current.menu.querySelectorAll('.menu-item:not([disabled])')) : [];
    }

    function close(focusOpener) {
        if (!current) {
            return;
        }

        var was = current;
        current = null;

        doc.removeEventListener('pointerdown', outside, true);
        root.removeEventListener('keydown', keys, true);
        root.removeEventListener('resize', closeQuietly);
        root.removeEventListener('scroll', closeOnScroll, true);

        was.menu.remove();
        if (was.scrim) {
            was.scrim.remove();
        }
        was.tile.classList.remove('is-menu');
        was.opener.setAttribute('aria-expanded', 'false');
        doc.documentElement.classList.remove('pg-pics-menu-open');

        if (focusOpener && was.opener.isConnected) {
            was.opener.focus();
        }
    }

    function closeQuietly() {
        close(false);
    }

    // A scroll inside the menu (a long sheet) keeps it open.
    function closeOnScroll(event) {
        if (current && !current.phone && !current.menu.contains(event.target)) {
            close(false);
        }
    }

    // A press outside closes it without moving the focus.
    function outside(event) {
        if (current && !current.menu.contains(event.target) && !current.opener.contains(event.target)) {
            close(false);
        }
    }

    function keys(event) {
        if (!current) {
            return;
        }

        var list = items();
        var at = list.indexOf(doc.activeElement);
        var to = -1;

        switch (event.key) {
            case 'Escape':
                event.preventDefault();
                event.stopPropagation();
                close(true);
                return;
            case 'Tab':
                close(false);
                return;
            case 'ArrowDown':
                to = (at + 1) % list.length;
                break;
            case 'ArrowUp':
                to = (at <= 0) ? list.length - 1 : at - 1;
                break;
            case 'Home':
                to = 0;
                break;
            case 'End':
                to = list.length - 1;
                break;
            default:
                return;
        }

        if (current.menu.contains(doc.activeElement) || at === -1) {
            event.preventDefault();
            event.stopPropagation();
            if (list[to]) {
                list[to].focus();
            }
        }
    }

    // Under the opener, its right edge on the button's; above it when there
    // is no room below; at the pointer after a right click. Kept on screen.
    function place(menu, opener, point) {
        var rect = opener.getBoundingClientRect();
        var width = menu.offsetWidth;
        var height = menu.offsetHeight;
        var gap = 6;
        var left = point ? point.x : rect.right - width;
        var top = point ? point.y : rect.bottom + gap;

        if (top + height > root.innerHeight - 8) {
            top = Math.max(8, (point ? point.y : rect.top - gap) - height);
        }

        left = Math.min(Math.max(8, left), root.innerWidth - width - 8);
        menu.style.left = left + 'px';
        menu.style.top = top + 'px';
    }

    /**
     * Opens the menu of one tile.
     *
     * opts: tile and opener (elements), point ({x, y} after a right click),
     * place ({index, total}), label(key), size(bytes), fileUrl(facts),
     * editUrl(facts) (the Artifact Canvas on the file), ceiling (the shop's
     * long-edge ceiling in px, 0 for none) and run(key, tile, facts).
     */
    function open(opts) {
        close(false);

        var tile = opts.tile;
        var opener = opts.opener;
        var facts = readFacts(tile);
        var phone = !!(root.matchMedia && root.matchMedia('(max-width: 575.98px)').matches);
        var label = opts.label;
        var list = entries(facts, opts.place, phone, opts.ceiling || 0);
        var name = (facts.state === 'address') ? facts.host || facts.name : facts.name;
        var html = '<div class="pg-pics-menu-head"><b>' + esc(name) + '</b><small>' + esc(factsLine(facts, label, opts.size)) + '</small></div>';

        list.forEach(function (key) {
            if (key === '-') {
                html += '<div class="menu-divider" role="separator"></div>';
                return;
            }

            var greyed = (key.charAt(0) === '~');

            key = greyed ? key.substring(1) : key;

            var words = (key === 'scale') ? label(key).replace('{px}', opts.ceiling || 0) : label(key);
            var inner = '<i class="bi ' + ICONS[key] + '" aria-hidden="true"></i><span>' + esc(words) + '</span>'
                + ((key === 'optimize' && !greyed) ? '<span class="pg-pics-menu-note">' + esc(label('not_yet')) + '</span>' : '');

            // Opened beside the product screen, so nothing typed on it is lost.
            if (key === 'files' || (key === 'edit' && !greyed)) {
                html += '<a class="menu-item" role="menuitem" data-pg-key="' + key + '" href="' + esc(key === 'files' ? opts.fileUrl(facts) : opts.editUrl(facts)) + '" target="_blank" rel="noopener">' + inner + '</a>';
            } else {
                html += '<button type="button" class="menu-item' + (key === 'remove' ? ' fg-emphasis-danger' : '') + '" role="menuitem" data-pg-key="' + key + '"' + (greyed ? ' disabled aria-disabled="true"' : '') + '>' + inner + '</button>';
            }
        });

        var menu = doc.createElement('div');
        menu.className = 'menu show pg-pics-menu' + (phone ? ' pg-pics-menu-sheet' : '');
        menu.setAttribute('role', 'menu');
        menu.setAttribute('aria-label', label('menu') + ': ' + name);
        menu.innerHTML = html;

        var scrim = null;

        if (phone) {
            scrim = doc.createElement('div');
            scrim.className = 'pg-pics-menu-scrim';
            doc.body.appendChild(scrim);
            doc.documentElement.classList.add('pg-pics-menu-open');
        }

        doc.body.appendChild(menu);

        if (!phone) {
            place(menu, opener, opts.point || null);
        }

        current = { menu: menu, scrim: scrim, tile: tile, opener: opener, phone: phone };
        tile.classList.add('is-menu');
        opener.setAttribute('aria-expanded', 'true');

        menu.addEventListener('click', function (event) {
            var item = event.target.closest('.menu-item');

            if (!item) {
                return;
            }

            var key = item.getAttribute('data-pg-key');

            // The link opens its tab itself; the menu just goes. After the
            // Artifact Canvas the tile reads its picture again (opts.run).
            if (key === 'files' || key === 'edit') {
                close(false);
                if (key === 'edit') {
                    opts.run(key, tile, facts);
                }
                return;
            }

            // Back on the three dots, so the viewer and the picker give the
            // focus back there; Remove moves it to the next tile itself.
            close(key !== 'remove');
            opts.run(key, tile, facts);
        });

        doc.addEventListener('pointerdown', outside, true);
        // On the window's capture phase: Bootstrap binds its .menu keys on
        // the document's, and would move the focus a second time.
        root.addEventListener('keydown', keys, true);
        root.addEventListener('resize', closeQuietly);
        root.addEventListener('scroll', closeOnScroll, true);

        var first = menu.querySelector('.menu-item');

        if (first) {
            first.focus();
        }
    }

    root.pgPicsMenu = { pure: pure, open: open, close: close, readFacts: readFacts };
}(typeof window !== 'undefined' ? window : this));
