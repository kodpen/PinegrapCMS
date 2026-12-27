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

    // The kinds the server's image engine optimizes and scales down
    // (pg_optimizable_image_types()) and turns (pg_file_rotatable_types()).
    var ENGINE_TYPES = {
        optimize: ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'webp'],
        rotate: ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'tif', 'webp']
    };

    // The menu's entries, '-' a line between groups, '~' before a key
    // drawn greyed. The cover has no Make cover; a deleted file nothing to
    // view; only a file in the File Manager is shown there. The file
    // actions (the Artifact Canvas, Optimize, Scale down, the two turns) are
    // the File Manager's own: only on a file the person may edit (facts.edit),
    // greyed on a picture kept as an address. Optimize turns into the
    // inactive "Optimized" once done; Scale down shows only above the shop's
    // ceiling. The phone sheet adds the two moves where there is room. Alt
    // text is on a product's pictures alone (facts.alts).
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

        if (facts && facts.alts) {
            out.push('alt');
        }

        if (state === 'address') {
            out.push('~edit', '-', '~optimize', '~rotate_left', '~rotate_right');
        } else if (state === 'file' && facts.edit) {
            // A kind the image engine cannot take (an SVG) is refused by the
            // server; an unknown kind is left to it.
            var type = String(facts.type || '').toLowerCase();
            var optimizable = !type || ENGINE_TYPES.optimize.indexOf(type) !== -1;
            var turnable = !type || ENGINE_TYPES.rotate.indexOf(type) !== -1;

            out.push('edit', '-', facts.optimized ? '~optimized' : (optimizable ? 'optimize' : '~optimize'));

            if (optimizable && ceiling > 0 && Math.max(facts.width || 0, facts.height || 0) > ceiling) {
                out.push('scale');
            }

            out.push(turnable ? 'rotate_left' : '~rotate_left', turnable ? 'rotate_right' : '~rotate_right');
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
            return label(key).replace('{file}', function () { return name; });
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
       field is left out and the upload stores the file as sent. A card
       without the switch keeps sending 'product'. */
    function uploadProfile(sw) {
        return (!sw || (sw.checked && !sw.disabled)) ? 'product' : '';
    }

    /* What a tile posts of its alt text: '' while it stands as the screen
       was opened with it, so a save changes only the texts changed here. */
    function altPosted(name, alt, was) {
        return (alt === was) ? '' : JSON.stringify({ name: name, alt: alt });
    }

    /* A variant row's strip on the product screen: the names of its
       pictures in order, the first its cover. Each returns a new list. */

    // One picture moved from one place to another (a drag's old and new
    // index, or an arrow key); a place outside the list moves nothing.
    function variantMove(list, from, to) {
        var out = list.slice();

        if (from < 0 || from >= out.length || to < 0 || to >= out.length || from === to) {
            return out;
        }

        out.splice(to, 0, out.splice(from, 1)[0]);

        return out;
    }

    // A click in the plus's sheet: off when the variant has it, otherwise
    // on at the end.
    function variantToggle(list, name) {
        var out = list.slice();
        var at = out.indexOf(name);

        if (!name) {
            return out;
        }

        if (at === -1) {
            out.push(name);
        } else {
            out.splice(at, 1);
        }

        return out;
    }

    // Pictures chosen from Files or uploaded in the sheet join the variant
    // only, each once, at the end.
    function variantBring(list, names) {
        var out = list.slice();

        (names || []).forEach(function (name) {
            if (name && out.indexOf(name) === -1) {
                out.push(name);
            }
        });

        return out;
    }

    // The sheet's rows: the product's pictures in the card's order, ticked
    // when the variant has them, then the variant's own (brought in the
    // sheet, not on the product), ticked, so they can be unticked too.
    function variantSheet(product, list) {
        var rows = product.map(function (name) {
            return { name: name, on: list.indexOf(name) !== -1, own: false };
        });

        list.forEach(function (name) {
            if (product.indexOf(name) === -1) {
                rows.push({ name: name, on: true, own: true });
            }
        });

        return rows;
    }

    var pure = {
        kindLabel: kindLabel, entries: entries, engineTypes: ENGINE_TYPES, factsLine: factsLine, said: said, uploadProfile: uploadProfile, altPosted: altPosted,
        variantMove: variantMove, variantToggle: variantToggle, variantBring: variantBring, variantSheet: variantSheet
    };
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
        alt: 'bi-card-text',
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
            alts: tile.hasAttribute('data-pg-alt'),
            alt: tile.getAttribute('data-pg-alt') || '',
            name: name,
            host: host
        };
    }

    // The rows the arrow keys walk: a menu's items, or a variant sheet's
    // pictures and its two buttons.
    function items() {
        return current ? Array.prototype.slice.call(current.menu.querySelectorAll('.menu-item:not([disabled]), [data-pg-sheet-item]')) : [];
    }

    function close(focusOpener) {
        if (!current) {
            return;
        }

        var was = current;
        current = null;

        doc.removeEventListener('pointerdown', outside, true);
        root.removeEventListener('keydown', keys, true);
        root.removeEventListener('resize', closeOnResize);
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

    // A phone's keyboard resizes the screen as it opens for a text field.
    function closeOnResize() {
        if (current && !(current.field && current.phone)) {
            close(false);
        }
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

        // The keys that write and move the caret stay the field's.
        if (current.field && ['Escape', 'Tab'].indexOf(event.key) === -1) {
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
                // From the text to its button and back; past either the
                // focus goes to the opener.
                if (current.field && list[at + (event.shiftKey ? -1 : 1)]) {
                    return;
                }
                // A sheet gives the focus back to its plus, so the next Tab
                // goes on along the variant row.
                if (current.sheet) {
                    event.preventDefault();
                    close(true);
                    return;
                }
                // The menu sits at the end of <body>: with the focus left on
                // a removed entry Tab would leave the page. Back on the dots
                // first, Tab and Shift+Tab move on from the tile.
                close(true);
                return;
            case 'ArrowDown':
            case 'ArrowRight':
                if (event.key === 'ArrowRight' && !current.sheet) {
                    return;
                }
                to = (at + 1) % list.length;
                break;
            case 'ArrowUp':
            case 'ArrowLeft':
                if (event.key === 'ArrowLeft' && !current.sheet) {
                    return;
                }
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
        // A second press on the open menu's dots (aria-expanded) closes it;
        // a right click opens it again at the pointer.
        if (current && current.opener === opts.opener && !current.sheet && !opts.point) {
            close(true);
            return;
        }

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
                + (((key === 'optimize' && !greyed) || (key === 'alt' && !facts.alt)) ? '<span class="pg-pics-menu-note">' + esc(label('not_yet')) + '</span>' : '');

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

            // The link opens its tab itself; the menu just goes, the focus
            // back on the dots (a removed entry would leave it on <body>).
            // After the Artifact Canvas the tile reads its picture again
            // (opts.run).
            if (key === 'files' || key === 'edit') {
                close(true);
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
        root.addEventListener('resize', closeOnResize);
        root.addEventListener('scroll', closeOnScroll, true);

        var first = menu.querySelector('.menu-item');

        if (first) {
            first.focus();
        }
    }

    /**
     * Opens the sheet of a variant row's plus: "Pictures of <variant>", the
     * product's pictures to tick on and off, then "Choose from Files" and
     * "Upload" for a picture the product lacks. Below 576 px it is the
     * phone sheet, like the menu.
     *
     * opts: opener (the plus), title, sub (the line under it), rows
     * ({name, on, own, src} from pure.variantSheet() with the picture's
     * address), label(key), toggle(name) (returns whether it is now on),
     * choose() and upload().
     *
     * With one: true a single picture is chosen: a click closes the sheet,
     * and the foot holds opts.button ({text, icon, run}) or nothing.
     */
    function sheet(opts) {
        // A second press on the plus of the open sheet closes it.
        if (current && current.opener === opts.opener && current.sheet) {
            close(true);
            return;
        }

        close(false);

        var opener = opts.opener;
        var label = opts.label;
        var phone = !!(root.matchMedia && root.matchMedia('(max-width: 575.98px)').matches);
        var html = '<h3 class="pg-title-status pg-pics-vsheet-title">' + esc(opts.title) + '</h3>'
            + '<p class="pg-pics-vsheet-sub">' + esc(opts.sub) + '</p>';

        if (opts.rows.length) {
            html += '<div class="pg-pics-vsheet-grid">';
            opts.rows.forEach(function (row) {
                html += '<button type="button" class="pg-pics-vsheet-pt' + (row.on ? ' is-on' : '') + '" data-pg-sheet-item data-pg-name="' + esc(row.name) + '"'
                    + ' aria-pressed="' + (row.on ? 'true' : 'false') + '" aria-label="' + esc(row.name) + '" title="' + esc(row.name) + '">'
                    + '<img class="pg-pic-img" src="' + esc(row.src) + '" alt="" draggable="false" onerror="this.style.visibility=\'hidden\'" /></button>';
            });
            html += '</div>';
        }

        if (opts.one) {
            html += opts.button ? '<div class="pg-pics-vsheet-foot"><button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-sheet-item data-pg-key="button">'
                + '<i class="bi ' + esc(opts.button.icon) + '" aria-hidden="true"></i>' + esc(opts.button.text) + '</button></div>' : '';
        } else {
            html += '<div class="pg-pics-vsheet-foot">'
            + '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-sheet-item data-pg-key="choose"><i class="bi bi-images" aria-hidden="true"></i>' + esc(label('Choose from Files')) + '</button>'
            + '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-sheet-item data-pg-key="upload"><i class="bi bi-upload" aria-hidden="true"></i>' + esc(label('Upload')) + '</button>'
            + '</div>';
        }

        var menu = doc.createElement('div');
        menu.className = 'menu show pg-pics-menu pg-pics-vsheet' + (phone ? ' pg-pics-menu-sheet' : '');
        menu.setAttribute('role', 'dialog');
        menu.setAttribute('aria-label', opts.title);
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
            place(menu, opener, null);
        }

        current = { menu: menu, scrim: scrim, tile: opener, opener: opener, phone: phone, sheet: true };
        opener.classList.add('is-menu');
        opener.setAttribute('aria-expanded', 'true');

        menu.addEventListener('click', function (event) {
            var item = event.target.closest('[data-pg-sheet-item]');

            if (!item) {
                return;
            }

            var key = item.getAttribute('data-pg-key');

            // A picture stays in the sheet, ticked or not; the two buttons
            // close it before the picker or the file chooser opens.
            if (!key) {
                var on = !!opts.toggle(item.getAttribute('data-pg-name'));

                if (opts.one) {
                    close(true);
                    return;
                }

                item.classList.toggle('is-on', on);
                item.setAttribute('aria-pressed', on ? 'true' : 'false');
                return;
            }

            close(true);

            if (key === 'button') {
                opts.button.run();
            } else if (key === 'choose') {
                opts.choose();
            } else {
                opts.upload();
            }
        });

        doc.addEventListener('pointerdown', outside, true);
        root.addEventListener('keydown', keys, true);
        root.addEventListener('resize', closeOnResize);
        root.addEventListener('scroll', closeOnScroll, true);

        var first = (opts.one && menu.querySelector('.is-on')) || menu.querySelector('[data-pg-sheet-item]');

        if (first) {
            first.focus();
        }
    }

    /**
     * Opens a picture's alt text in a sheet of its own.
     *
     * opts: opener (the tile's dots), tile, name (the line under the title),
     * value, max (letters), label(key) ('alt', 'alt_help', 'alt_done') and
     * change(value), called as it is typed, so closing it in any way keeps it.
     */
    function text(opts) {
        close(false);

        var phone = !!(root.matchMedia && root.matchMedia('(max-width: 575.98px)').matches);
        var menu = doc.createElement('div');
        var scrim = null;

        menu.className = 'menu show pg-pics-menu pg-pics-vsheet' + (phone ? ' pg-pics-menu-sheet' : '');
        menu.setAttribute('role', 'dialog');
        menu.setAttribute('aria-label', opts.label('alt') + ': ' + opts.name);
        menu.innerHTML = '<h3 class="pg-title-status pg-pics-vsheet-title">' + esc(opts.label('alt')) + '</h3>'
            + '<p class="pg-pics-vsheet-sub text-break">' + esc(opts.name) + '</p>'
            + '<textarea class="pg-input" rows="3" maxlength="' + opts.max + '" data-pg-sheet-item aria-label="' + esc(opts.label('alt')) + '" aria-describedby="pg_pics_alt_help"></textarea>'
            + '<p class="pg-field-help mb-0" id="pg_pics_alt_help">' + esc(opts.label('alt_help')) + '</p>'
            + '<div class="pg-pics-vsheet-foot"><button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-sheet-item>' + esc(opts.label('alt_done')) + '</button></div>';

        if (phone) {
            scrim = doc.createElement('div');
            scrim.className = 'pg-pics-menu-scrim';
            doc.body.appendChild(scrim);
            doc.documentElement.classList.add('pg-pics-menu-open');
        }

        doc.body.appendChild(menu);

        if (!phone) {
            place(menu, opts.opener, null);
        }

        current = { menu: menu, scrim: scrim, tile: opts.tile, opener: opts.opener, phone: phone, sheet: true, field: true };
        opts.tile.classList.add('is-menu');
        opts.opener.setAttribute('aria-expanded', 'true');

        var field = menu.querySelector('textarea');

        field.value = opts.value;
        field.addEventListener('input', function () {
            opts.change(field.value);
        });
        // One line is stored: Enter is done, but for the one that ends a
        // word of an input method.
        field.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && !event.isComposing) {
                event.preventDefault();
                close(true);
            }
        });
        menu.querySelector('button').addEventListener('click', function () {
            close(true);
        });

        doc.addEventListener('pointerdown', outside, true);
        root.addEventListener('keydown', keys, true);
        root.addEventListener('resize', closeOnResize);
        root.addEventListener('scroll', closeOnScroll, true);

        field.focus();
        field.setSelectionRange(field.value.length, field.value.length);
    }

    root.pgPicsMenu = { pure: pure, open: open, sheet: sheet, text: text, close: close, readFacts: readFacts };
}(typeof window !== 'undefined' ? window : this));
