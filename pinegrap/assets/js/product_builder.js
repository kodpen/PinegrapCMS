/**
 * Pinegrap — product builder (add_product.php)
 *
 * Owns the client half of one rule:
 *
 *   more than one attribute combination -> a product group plus one product
 *                                          per combination
 *   one combination or none             -> a single product, no group
 *
 * The PHP twin of that rule is pg_pb_mode() in product_builder.php. If the
 * threshold ever changes it has to change in both places, otherwise the summary
 * line promises one thing and the server does another.
 *
 * All user-visible strings arrive from PHP through window.PinegrapProductBuilder
 * so they stay inside lang().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function ($) {
    'use strict';

    var cfg    = window.PinegrapProductBuilder || {};
    var labels = cfg.labels || {};
    var symbol = cfg.currencySymbol || '';

    /* A 2x1 JPEG tagged Orientation=6. Used once, by orientationApplied(), to
       find out whether this browser turns that tag into pixels. */
    var ORIENTATION_PROBE = '/9j/4AAQSkZJRgABAQAAAQABAAD/4QAiRXhpZgAATU0AKgAAAAgAAQESAAMAAAABAAYAAAAAAAD/2wBDABQODxIPDRQSEBIXFRQYHjIhHhwcHj0sLiQySUBMS0dARkVQWnNiUFVtVkVGZIhlbXd7gYKBTmCNl4x9lnN+gXz/2wBDARUXFx4aHjshITt8U0ZTfHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHz/wAARCAABAAIDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDmpf8AWv8A7xooor6yl/Dj6IzqfG/U/9k=';

    var $form = $('#pg_pb_form');

    /* The image picker is drawn on the variant set screens too, and those have
       no #pg_pb_form of their own — pg_pb_render_image_picker() emits the same
       markup there and the same code has to drive it, otherwise the "Upload"
       button and the drop area are decoration.

       So the guard asks whether there is anything here for this file at all,
       and the half that belongs to the product form returns further down, once
       the picker is wired. */
    var $imagePicker = $('#pg_pb_image_drop');

    if (!$form.length && !$imagePicker.length) {
        return;
    }

    var PREVIEW_LIMIT = 24;

    /* ------------------------------------------------------------- helpers */

    // Safe in text and inside a quoted attribute value: option labels, SKUs
    // and short descriptions are written into value="" and aria-label="".
    function esc(value) {
        return String(value === undefined || value === null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function label(key) {
        return labels[key] !== undefined ? labels[key] : key;
    }

    /* Barcode shape, from pg_barcode_format() on the server. One description
       of what a code of this type looks like, so the per-variant box and the
       shared one agree with each other and with the check before storing. */
    var barcodeFormat = cfg.barcodeFormat || { type: 'CODE128', digits_only: false, length: 0, pattern: '', hint: '' };

    function barcodeAttributes() {
        return ' maxlength="' + (barcodeFormat.length || 100) + '"' +
            (barcodeFormat.digits_only ? ' inputmode="numeric"' : '') +
            (barcodeFormat.pattern ? ' pattern="' + esc(barcodeFormat.pattern) + '"' : '') +
            ' title="' + esc(barcodeFormat.type + (barcodeFormat.hint ? ' \u00b7 ' + barcodeFormat.hint : '')) + '"';
    }

    function imagePath(filename) {
        filename = filename || '';
        if (/^https?:\/\//i.test(filename)) {
            return filename;
        }
        return (typeof path !== 'undefined' ? path : '') + filename;
    }

    /* --------------------------------------------------- main image picker */

    /* The cover is the first tile (twice the size, by CSS) and the list is
       sortable, so "first" changes: the cover mark, the cover's full picture
       against the other tiles' panel thumbs, the grip's label, the count and
       the empty state all follow the order here. */
    function refreshCoverBadge() {

        var $container = $('#software_image_picker_container');
        var $items = $container.find('.item');
        var focused = document.activeElement;

        /* Firefox ignores -webkit-user-drag, so the attribute is what stops
           the browser tearing the picture out as a drag payload when the
           operator meant to reorder the list. */
        $items.find('img').attr('draggable', 'false');

        $items.each(function () {
            altOpened($(this));
        });

        /* The Add tile stays last: the picker appends after it. Moved only
           when it is not last already, or the container's observer would
           call this again for ever. */
        var add = $container.children('.pg-pic-add')[0];

        if (add && add !== $container[0].lastElementChild) {
            $container[0].appendChild(add);

            /* A moved element loses the focus it had. */
            if (add.contains(focused)) {
                focused.focus();
            }
        }

        $items.find('.pg-pic-mark-cover').remove();

        $items.each(function(index) {
            var $grip = $(this).find('.pg-pb-move');
            var $img = $(this).find('.pg-pic-img');
            var want = (index === 0) ? $img.attr('data-pg-full') : $img.attr('data-pg-thumb');

            if (want && ($img.attr('src') !== want)) {
                $img.attr('src', want);
            }

            $grip.attr('title', label('reorder_hint'));
            $grip.attr('aria-label', label('move_photo')
                .replace('{position}', index + 1)
                .replace('{total}', $items.length));
        });

        if ($items.length) {
            $items.first().find('.pg-pic-marks').prepend(
                '<span class="pg-pic-mark pg-pic-mark-cover"><i class="bi bi-star-fill" aria-hidden="true"></i>' + esc(label('Cover')) + '</span>');
        }

        $('#pg_pb_pics_count').text($items.length);
        $('#pg_pb_pics_closed').prop('hidden', !$items.filter('[data-pg-closed]').length);
        /* A tile still uploading or refused keeps the grid up too. */
        $('#pg_pb_image_drop').toggleClass('is-empty', !$container.children('.pg-pic').not('.pg-pic-add').length);

        /* The first picture hides the empty card's Choose from Files: the
           picture's menu takes the focus the button had. */
        if ($items.length && focused && focused !== document.body && !focused.getClientRects().length
            && $(focused).closest('#pg_pb_image_drop').length) {
            $items.last().find('.pg-pic-menu').trigger('focus');
        }

        if (typeof updatePreview === 'function') {
            updatePreview();
        }
    }

    /* A picture's alt text (data-pg-alt), where the card has them. A tile
       brings the one it was printed with; a picture chosen or uploaded here
       has none, or the one this product already keeps for it. */
    var storedAlts = {};

    function altOpened($item) {

        if (!$('#pg_pb_image_drop').is('[data-pg-alts]') || ($item.attr('data-pg-alt-was') !== undefined)) {
            return;
        }

        var name = tileStoredName($item);

        if ($item.attr('data-pg-alt') === undefined) {
            $item.attr('data-pg-alt', storedAlts[name] || '');
        } else {
            storedAlts[name] = $item.attr('data-pg-alt');
        }

        $item.attr('data-pg-alt-was', $item.attr('data-pg-alt'));
    }

    /* The text goes with its tile: moved, taken off and put back with it,
       and posted only where it was changed on this screen. */
    function setAlt($item, value) {

        altOpened($item);

        if ($item.attr('data-pg-alt-was') === undefined) {
            return;
        }

        var posted = window.pgPicsMenu.pure.altPosted(tileStoredName($item), value, $item.attr('data-pg-alt-was'));

        $item.attr('data-pg-alt', value).find('input[name="picture_alts[]"]').remove();

        if (posted) {
            $('<input type="hidden" name="picture_alts[]">').val(posted).appendTo($item).trigger('change');
        }
    }

    /* The "Small" mark on a tile uploaded here under the shop's minimum
       (the upload answer's too_small). A picture chosen from the library is never
       measured. */
    function markSmall(name) {

        $('#software_image_picker_container input[name="selected_images[]"]').filter(function () {
            return this.value === name;
        }).closest('.item').find('.pg-pic-marks').each(function () {
            if (!$(this).find('.pg-pic-mark-warn').length) {
                $(this).append('<span class="pg-pic-mark pg-pic-mark-warn"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>' + esc(label('Small')) + '</span>');
            }
        });
    }

    /* ------------------------------------------ the line under the tiles */

    /* One sentence about the last thing that happened (an upload, a warning,
       a removal with Undo) until the next action puts back the hint the card
       was drawn with. */
    var $foot = $('#pg_pb_pics_foot');
    var footRest = $foot.html();
    var footAction = null;
    var heldTile = null;

    var FOOT_ICONS = { ok: 'bi-check-circle-fill', warn: 'bi-exclamation-triangle-fill', bad: 'bi-x-circle', removed: 'bi-x-lg', busy: 'bi-hourglass-split' };

    function footSay(tone, lead, rest, action) {

        if (!$foot.length) {
            return;
        }

        footAction = action ? action.run : null;

        $foot.attr('class', 'pg-pics-foot' + ((tone === 'ok' || tone === 'warn') ? ' is-' + tone : ''))
            .html('<i class="bi ' + FOOT_ICONS[tone] + '" aria-hidden="true"></i>' +
                '<span><b>' + esc(lead) + '</b>' + (rest ? ' ' + esc(rest) : '') + '</span>' +
                (action ? '<button type="button" class="pg-button pg-button-ghost pg-button-sm pg-pics-foot-action">' + esc(action.label) + '</button>' : ''));
    }

    /* The next action: a removed tile is gone for good (its file stays),
       a ringed tile loses its ring, the hint comes back. */
    function footReset() {

        heldTile = null;
        footAction = null;
        $('#software_image_picker_container .pg-pic.is-ringed').removeClass('is-ringed');

        if ($foot.length && footRest !== undefined) {
            $foot.attr('class', 'pg-pics-foot').html(footRest);
        }
    }

    $foot.on('click', '.pg-pics-foot-action', function () {
        if (footAction) {
            footAction();
        }
    });

    function announce(text) {
        if (typeof window.pgAnnounce === 'function') {
            window.pgAnnounce(text);
        }
    }

    function tileName($item) {
        var name = $item.attr('data-pg-name') || $item.find('input[name="selected_images[]"]').val() || '';
        return String(name).split('/').pop();
    }

    /* Remove asks nothing: the tile comes out, the file stays, and the line
       offers Undo until the next action. The tile is kept detached with its
       place, so Undo puts back the very element (its marks too). */
    function removeTile($item, focusClass) {

        var $container = $('#software_image_picker_container');
        var index = $container.children().index($item);
        var $next = $item.nextAll('.item').first();
        var $prev = $item.prevAll('.item').first();
        var name = tileName($item);

        footReset();
        $item.detach();
        heldTile = { $item: $item, index: index };
        refreshCoverBadge();

        footSay('removed', label('pics_removed').replace('{file}', function () { return name; }), label('pics_removed_kept'), {
            label: label('Undo'),
            run: undoRemove
        });
        announce(label('pics_removed').replace('{file}', function () { return name; }));

        var $to = ($next.length ? $next : $prev).find(focusClass || '.pg-pic-remove');

        if ($to.length) {
            $to[0].focus();
        } else {
            $foot.find('.pg-pics-foot-action').trigger('focus');
        }
    }

    function undoRemove() {

        if (!heldTile) {
            return;
        }

        var $container = $('#software_image_picker_container');
        var held = heldTile;
        var $at = $container.children().eq(held.index);

        if ($at.length) {
            held.$item.insertBefore($at);
        } else {
            $container.append(held.$item);
        }

        footReset();
        refreshCoverBadge();
        announce(label('pics_put_back').replace('{file}', function () { return tileName(held.$item); }));
        held.$item.find('.pg-pb-move').trigger('focus');
    }

    /* ------------------------------------------------ a picture's menu */

    function placeOf($item) {
        var $items = $('#software_image_picker_container').children('.item');

        return { index: $items.index($item), total: $items.length };
    }

    function sayPosition($item) {
        var place = placeOf($item);
        var text = label('reorder_position')
            .replace('{position}', place.index + 1)
            .replace('{total}', place.total);

        announce(place.index === 0 ? text + '. ' + label('Cover') : text);
    }

    /* Where Show in File Manager opens: the file's folder with the file
       chosen (view_folders.php's file=). */
    function fileManagerUrl(facts) {
        return 'view_folders.php?' + (facts.folder > 0 ? 'folder=' + facts.folder : 'view=files') + '&file=' + facts.id;
    }

    /* View: the panel's picture viewer over the product's pictures, from
       this one. A deleted file has nothing to show and is left out. */
    function viewPictures($item) {

        if (!window.pgLightbox) {
            return;
        }

        var list = [];
        var start = 0;

        $('#software_image_picker_container').children('.item').each(function () {
            var $img = $(this).find('.pg-pic-img');

            if (!$img.length) {
                return;
            }
            if (this === $item[0]) {
                start = list.length;
            }
            list.push({ src: $img.attr('data-pg-full'), alt: tileName($(this)) });
        });

        window.pgLightbox.open(list, start);
    }

    /* Replace: the picker for one picture; the chosen one takes this tile's
       place, so the order holds. One already on the product is shaken where
       it stands and nothing changes. */
    function replacePicture($item) {

        if (!window.pgEditorPicker || !window.pgEditorPicker.usable()) {
            return;
        }

        var name = tileName($item);

        window.pgEditorPicker.pictures({ multiple: false }).then(function (picks) {

            var pick = (picks || [])[0];

            if (!pick || !$item[0].isConnected) {
                return;
            }

            var $container = $('#software_image_picker_container');
            var count = $container.children('.item').length;

            footReset();

            /* The patched software_image_picker() sends a pick to the
               variant strip that last opened the picker; this one belongs
               to the card. */
            pickerTarget = null;

            window.software_image_picker({
                'return': true,
                image_name: pick.url ? pick.url : encodeURIComponent(pick.name),
                file_id: pick.url ? 0 : pick.id,
                facts: pick.url ? null : pick
            });

            if ($container.children('.item').length > count) {
                var $new = $container.children('.item').last();

                /* A view's slot bound to the picture follows it
                   (product_view_pictures.js). */
                $container.trigger('pg:picture-replaced', [tileStoredName($item), tileStoredName($new)]);
                setAlt($new, $item.attr('data-pg-alt') || '');
                $item.replaceWith($new);
                refreshCoverBadge();
                footSay('ok', label('pics_replaced').replace('{file}', function () { return name; }), '');
                $new.find('.pg-pic-menu').trigger('focus');
            }
        });
    }

    /* ------------------------------------------- a picture's file actions */

    /* The stored name the tile posts: what the picture_file endpoint finds
       the file by. */
    function tileStoredName($item) {
        return String($item.find('input[name="selected_images[]"]').val() || '');
    }

    /* The file's facts read again, onto the tile's data-pg-* attributes,
       so its menu and its head say the new size, weight and state. */
    function applyFacts($item, facts) {

        [['width', 'w'], ['height', 'h'], ['bytes', 'bytes'], ['id', 'id'], ['folder', 'folder']].forEach(function (pair) {
            var value = parseInt(facts[pair[0]], 10) || 0;

            if (value > 0) {
                $item.attr('data-pg-' + pair[1], value);
            } else {
                $item.removeAttr('data-pg-' + pair[1]);
            }
        });

        if (facts.type) {
            $item.attr('data-pg-type', facts.type);
        }

        if (facts.optimized) {
            $item.attr('data-pg-opt', '1');
        } else {
            $item.removeAttr('data-pg-opt');
        }
    }

    /* The picture asked for again past the cache (a file is cached for a
       week): its change time as v= on the picture and on its thumb. */
    function refreshPicture($item, version) {

        var $img = $item.find('.pg-pic-img');

        if (!$img.length || !version) {
            return;
        }

        var full = String($img.attr('data-pg-full') || '').replace(/([?&])v=\d+(&|$)/, function (whole, before, after) {
            return after ? before : '';
        });
        var url = full + (full.indexOf('?') === -1 ? '?' : '&') + 'v=' + version;
        var thumb = window.pgPanelThumbUrl ? window.pgPanelThumbUrl(url) : url;
        var isCover = $('#software_image_picker_container').children('.item').first()[0] === $item[0];

        $img.attr({ 'data-pg-full': url, 'data-pg-thumb': thumb, src: isCover ? url : thumb });
    }

    /* One file action through api.php's picture_file: the file is changed
       wherever it is shown, the tile takes its new facts and picture, the
       line under the tiles says the result. quiet (the facts read again
       after the Artifact Canvas) says nothing and changes only what moved. */
    function runFileAction($item, action, quiet) {

        var name = tileName($item);
        var stored = tileStoredName($item);

        // A busy tile takes no second action and no quiet facts read.
        if (!stored || $item.attr('aria-busy') === 'true') {
            return;
        }

        if (!quiet) {
            footReset();
            footSay('busy', label('pics_optimizing').replace('{file}', function () { return name; }), '');
            $item.attr('aria-busy', 'true');
        }

        withToken(function () {
            return $.ajax({
                url: 'api.php',
                type: 'POST',
                contentType: 'application/json',
                dataType: 'json',
                data: JSON.stringify({ action: 'picture_file', token: formToken(), 'do': action, name: stored })
            });
        }).done(function (answer) {

            if (!$item[0].isConnected) {
                return;
            }

            if (answer && answer.status === 'success') {
                var was = parseInt($item.attr('data-pg-version'), 10) || 0;

                applyFacts($item, answer.facts || {});

                if (answer.changed || (quiet && answer.version && answer.version !== was)) {
                    refreshPicture($item, answer.version);
                }

                $item.attr('data-pg-version', answer.version || 0);
            }

            if (quiet) {
                return;
            }

            var line = window.pgPicsMenu.pure.said(answer, name, function (key) { return label('pics_' + key); }, readableBytes);

            if (line) {
                footSay(line.tone, line.lead, line.rest);
                announce(line.lead + (line.rest ? ' ' + line.rest : ''));
            }
        }).fail(function () {
            if (!quiet) {
                footSay('bad', label('request_failed'), '');
            }
        }).always(function () {
            // Only the request that dimmed the tile lifts it: a quiet facts
            // read that ends while a Rotate or Optimize runs leaves it busy.
            if (!quiet) {
                $item.removeAttr('aria-busy');
            }
        });
    }

    /* Scale down asks first: the file gets smaller on every page that
       shows it, not only on this product. */
    function confirmScale($item) {

        var ceiling = parseInt($('#pg_pb_image_drop').attr('data-pg-ceiling'), 10) || 0;
        var name = tileName($item);
        var ask = window.pgConfirm
            ? window.pgConfirm({
                title: label('pics_scale_title').replace('{file}', function () { return name; }),
                message: label('pics_scale_text').replace('{px}', ceiling),
                confirmText: label('pics_scale_button'),
                variant: 'primary',
                look: 'a',
                afterClose: true
            })
            : Promise.resolve(window.confirm(label('pics_scale_text').replace('{px}', ceiling)));

        ask.then(function (yes) {
            if (yes) {
                runFileAction($item, 'scale');
            } else {
                $item.find('.pg-pic-menu').trigger('focus');
            }
        });
    }

    /* Edit in Artifact Canvas opens in a new tab, so nothing typed here is
       lost; when this screen has the focus again, every tile sent there
       asks for its picture and facts anew. */
    var canvasTiles = [];
    var canvasAsked = 0;

    function canvasReturned() {
        // The window's focus and the tab becoming visible come together.
        if (!canvasTiles.length || Date.now() - canvasAsked < 1000) {
            return;
        }

        canvasAsked = Date.now();
        canvasTiles.forEach(function (item) {
            if (item.isConnected) {
                runFileAction($(item), 'facts', true);
            }
        });
    }

    $(window).on('focus', canvasReturned);
    $(document).on('visibilitychange', function () {
        if (document.visibilityState === 'visible') {
            canvasReturned();
        }
    });

    function runPictureMenu(key, tile) {

        var $item = $(tile);
        var $container = $('#software_image_picker_container');
        var opener = $item.find('.pg-pic-menu')[0];

        if (key === 'remove') {
            removeTile($item, '.pg-pic-menu');
            return;
        }

        if (key === 'view') {
            viewPictures($item);
            return;
        }

        if (key === 'replace') {
            replacePicture($item);
            return;
        }

        if (key === 'alt') {
            window.pgPicsMenu.text({
                opener: opener,
                tile: tile,
                name: tileName($item),
                value: $item.attr('data-pg-alt') || '',
                max: 255,
                label: function (key) { return label('pic_menu_' + key); },
                change: function (value) { setAlt($item, value); }
            });
            return;
        }

        if (key === 'optimize' || key === 'rotate_left' || key === 'rotate_right') {
            runFileAction($item, key);
            return;
        }

        if (key === 'scale') {
            confirmScale($item);
            return;
        }

        if (key === 'edit') {
            if (canvasTiles.indexOf(tile) === -1) {
                canvasTiles.push(tile);
            }
            return;
        }

        footReset();

        if (key === 'cover') {
            $container.prepend($item);
            announce(label('pics_now_cover').replace('{file}', function () { return tileName($item); }));
        } else if (key === 'earlier') {
            $item.insertBefore($item.prev('.item'));
            sayPosition($item);
        } else if (key === 'later') {
            $item.insertAfter($item.next('.item'));
            sayPosition($item);
        }

        refreshCoverBadge();

        /* A moved element loses the focus: it goes back to its dots. */
        if (opener) {
            opener.focus();
        }
    }

    function openPictureMenu($item, opener, point) {

        if (!window.pgPicsMenu || !window.pgPicsMenu.open || !opener) {
            return;
        }

        window.pgPicsMenu.open({
            tile: $item[0],
            opener: opener,
            point: point,
            place: placeOf($item),
            label: function (key) { return label('pic_menu_' + key); },
            size: readableBytes,
            fileUrl: fileManagerUrl,
            editUrl: function () { return 'image_editor_edit.php?file_name=' + encodeURIComponent(tileStoredName($item)); },
            ceiling: parseInt($('#pg_pb_image_drop').attr('data-pg-ceiling'), 10) || 0,
            run: runPictureMenu
        });
    }

    (function mainImages() {

        var $container = $('#software_image_picker_container');

        if (!$container.length) {
            return;
        }

        /* SortableJS (assets/lib/sortablejs/), loaded by product_builder.php.
           A tile is dragged as soon as it moves: the grid wraps, so the drag
           is on both axes. forceFallback keeps it on mouse events: the tiles
           turn the native drag off (user-drag: none in product_builder.php),
           and a native drag would also light up the upload drop area. */
        if (typeof Sortable !== 'undefined') {
            Sortable.create($container[0], {
                draggable: '.item',
                animation: 100,
                forceFallback: true,
                /* On a touch screen a tile is carried after a short hold, so
                   a swipe over the grid still scrolls the screen. */
                delay: 250,
                delayOnTouchOnly: true,
                /* Otherwise a press on Remove starts a sort, and the click
                   that was meant to take the tile out never lands. The grip
                   is a button too but is where a tile is held, so it is let
                   through. preventOnFilter stays off so the click still goes
                   through. */
                filter: 'button:not(.pg-pb-move), a, input',
                preventOnFilter: false,
                /* Nothing goes after the Add tile. */
                onMove: function (event) {
                    return !(event.related && event.related.classList.contains('pg-pic-add'));
                },
                onStart: footReset,
                onUpdate: refreshCoverBadge
            });
        }

        /* Remove takes the picture off the product; the file stays. */
        $container.on('click', '.item .pg-pic-remove', function () {
            removeTile($(this).closest('.item'));
        });

        /* Delete on a tile's grip, menu button or Remove does the same, the
           focus staying on the same tool of the next tile. */
        $container.on('keydown', '.item .pg-pic-tool', function (event) {
            if (event.key === 'Delete') {
                event.preventDefault();
                removeTile($(this).closest('.item'), $(this).hasClass('pg-pb-move') ? '.pg-pb-move' : ($(this).hasClass('pg-pic-menu') ? '.pg-pic-menu' : '.pg-pic-remove'));
            }
        });

        /* A picture's menu (pg_pics_menu.js): the three dots, Enter on
           them, or a right click on the tile. */
        $container.on('click', '.item .pg-pic-menu', function () {
            openPictureMenu($(this).closest('.item'), this, null);
        });

        $container.on('contextmenu', '.item', function (event) {
            if (!window.pgPicsMenu || !window.pgPicsMenu.open) {
                return;
            }
            event.preventDefault();
            openPictureMenu($(this), $(this).find('.pg-pic-menu')[0], { x: event.clientX, y: event.clientY });
        });

        /* Choosing from Files is the next action too. */
        $(document).on('click', '[data-pg-pics-choose]', footReset);

        /* The picker appends tiles from outside this file and the remove button
           is an inline onclick, so neither fires anything we can hook. Watch the
           container instead of guessing when it changed. */
        if ('MutationObserver' in window) {
            new MutationObserver(refreshCoverBadge).observe($container[0], { childList: true });
        }

        /* Arrow keys on a tile's grip: Left and Up earlier, Right and Down
           later, since the grid wraps. The first tile is the cover. */
        $container.on('keydown', '.pg-pb-move', function(event) {

            var step = {ArrowLeft: -1, ArrowUp: -1, ArrowRight: 1, ArrowDown: 1, Home: 'cover'}[event.key];

            if (!step) {
                return;
            }

            event.preventDefault();
            footReset();

            var $item = $(this).closest('.item');

            /* Home makes the tile the cover: the first place. */
            if (step === 'cover') {
                if ($item[0] !== $container.children()[0]) {
                    $container.prepend($item);
                    this.focus();
                    refreshCoverBadge();
                }
            } else {
                var $other = step < 0 ? $item.prev('.item') : $item.next('.item');

                if ($other.length) {
                    if (step < 0) {
                        $item.insertBefore($other);
                    } else {
                        $item.insertAfter($other);
                    }
                    this.focus();
                    refreshCoverBadge();
                }
            }

            var $items = $container.find('.item');
            var position = $items.index($item) + 1;
            var text = label('reorder_position')
                .replace('{position}', position)
                .replace('{total}', $items.length);

            if (typeof window.pgAnnounce === 'function') {
                window.pgAnnounce(position === 1 ? text + '. ' + label('Cover') : text);
            }
        });

        refreshCoverBadge();
    }());

    /* ------------------------------------------------- uploading images */

    /* Extensions accepted for upload.

       This is the image picker, so anything that is not an image is a mistake
       and is worth saying so before the file is sent. It is not the security
       boundary — the library upload accepts any extension by design, because
       it also stores the file manager's files — and data/ is closed to direct requests, so an
       uploaded script sits there without being reachable.

       SVG is deliberately absent even though it is an image: it is a script
       host to a browser, and these files are served from the same origin as
       the control panel.

       A phone's HEIC photo is one, though browsers cannot show it: it goes to
       the server, whose refusal says how to make a JPEG of it. */
    var UPLOAD_TYPES = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff', 'heic', 'heif'];

    function isUploadable(file) {

        var name = file.name || '';
        var ext  = name.slice(name.lastIndexOf('.') + 1).toLowerCase();

        return (name.indexOf('.') !== -1) && (UPLOAD_TYPES.indexOf(ext) !== -1);
    }

    /* Bytes as the operator reads them. The server has convert_bytes_to_string()
       for the same job; this is the one place the browser needs it, and passing
       formatted strings back through the JSON would mean the numbers could not
       be added up here. */
    function readableBytes(bytes) {

        bytes = Number(bytes) || 0;

        var units = ['B', 'KB', 'MB', 'GB'];
        var unit  = 0;

        while ((bytes >= 1024) && (unit < units.length - 1)) {
            bytes = bytes / 1024;
            unit++;
        }

        // The panel language's decimal mark, like the prices on this screen.
        var seps = cfg.moneySeparators || { decimal: '.', thousands: ',' };

        return ((unit === 0) ? bytes : bytes.toFixed(1).replace('.', seps.decimal)) + ' ' + units[unit];
    }

    /* ------------------------------------------------ tiles of an upload */

    /* Each file sent stands as a tile in the place it will keep, with its
       own bar, from the moment it is chosen; the uploaded picture's tile
       takes its place. A file refused here or by the server leaves a tile
       saying why, with Dismiss, and Try again after a failed request. */
    function busyTile(file, preview) {

        var name = file.name || '';
        var $tile = $(
            '<div class="pg-pic pg-pic-busy" data-pg-name="' + esc(name) + '">' +
                '<span class="pg-pic-prog" role="progressbar" aria-label="' + esc(label('pic_uploading').replace('{file}', function () { return name; })) + '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">' +
                    '<span class="pg-pic-prog-head"><span class="pg-pic-prog-name">' + esc(name) + '</span><span class="pg-pic-prog-num">0%</span></span>' +
                    '<span class="pg-pic-prog-track"><span class="pg-pic-prog-bar"></span></span>' +
                '</span>' +
            '</div>');

        /* The photo itself, read from this computer, while it goes up; a
           kind the browser cannot draw (TIFF) leaves the tile plain. */
        if (preview && window.URL && (typeof window.URL.createObjectURL === 'function')) {

            var src = window.URL.createObjectURL(file);

            $('<img class="pg-pic-img" alt="" draggable="false" />')
                .on('error', function () { $(this).remove(); })
                .attr('src', src)
                .prependTo($tile);

            $tile.data('pgBlobUrl', src);
        }

        return $tile;
    }

    function tileProgress($tile, percent) {

        percent = Math.max(0, Math.min(100, Math.round(percent)));

        $tile.find('.pg-pic-prog').attr('aria-valuenow', percent);
        $tile.find('.pg-pic-prog-num').text(percent + '%');
        $tile.find('.pg-pic-prog-bar').css('width', percent + '%');
    }

    function dropTile($tile) {

        var src = $tile.data('pgBlobUrl');
        var img = $tile.find('.pg-pic-img')[0];

        if (!src || !window.URL || !window.URL.revokeObjectURL) {
            return;
        }

        /* Revoked while the photo is still being read, the address fails
           with an error in the console: then it waits for the read. */
        if (img && !img.complete) {
            $(img).off('error').on('load error', function () {
                window.URL.revokeObjectURL(src);
            });
        } else {
            window.URL.revokeObjectURL(src);
        }
    }

    /* What the refused tiles of the running upload say, in order. A tile on a
       phone holds two short lines, so the line under the tiles says it whole. */
    var failSaid = [];

    /* That line's words: the reason itself, and with more than one refused
       photo that the others stand on their tiles. */
    function failWhy() {

        if (!failSaid.length) {
            return label('pics_reason_tile');
        }

        return failSaid[0] + ((failSaid.length > 1) ? ' ' + label('pics_reason_tile') : '');
    }

    /* A refused or failed tile: the reason, Close in the corner (where a
       picture's Remove stands, so a small tile still holds the reason), and
       Try again when retry is the File to send again; null when sending it
       again cannot help (not a picture, too big, a HEIC photo). */
    function failTile($tile, message, retry) {

        dropTile($tile);
        failSaid.push(String(message));

        var $fail = $(
            '<div class="pg-pic pg-pic-fail" role="group" aria-label="' + esc(label('pic_not_uploaded')) + '">' +
                '<b class="pg-pic-fail-title"><i class="bi bi-exclamation-circle" aria-hidden="true"></i><span>' + esc(label('pic_not_uploaded')) + '</span></b>' +
                '<span class="pg-pic-fail-text" title="' + esc(message) + '">' + esc(message) + '</span>' +
                (retry ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-pic-retry>' + esc(label('Try again')) + '</button>' : '') +
                '<button type="button" class="pg-icon-button pg-icon-button-sm pg-pic-fail-close" data-pg-pic-dismiss aria-label="' + esc(label('Close')) + '" title="' + esc(label('Close')) + '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>' +
            '</div>');

        if (retry) {
            $fail.data('pgFile', retry);
        }

        $tile.replaceWith($fail);

        return $fail;
    }

    $(document).on('click', '#software_image_picker_container [data-pg-pic-dismiss]', function () {

        var $tile = $(this).closest('.pg-pic-fail');
        var $next = $tile.nextAll('.pg-pic').first();

        $tile.remove();
        refreshCoverBadge();

        if ($next.length) {
            $next.find('button').first().trigger('focus');
        }
    });

    $(document).on('click', '#software_image_picker_container [data-pg-pic-retry]', function () {

        var $tile = $(this).closest('.pg-pic-fail');
        var file = $tile.data('pgFile');

        if (file) {
            uploadFiles([file], $tile);
        }
    });

    /* ---------------------------------------------- shrinking before upload */

    /* A file that fits goes up untouched. This is only for the one that would
       otherwise be refused.

       The server resamples with Lanczos and re-encodes from the original
       bytes, which is better than anything a canvas will do — so a photo under
       the server's ceiling is never touched here. But a 10 MB photo on a host
       with an 8 MB post_max_size cannot reach that code at all, and a slightly
       worse copy that arrives beats a better one that does not. */

    var SHRINKABLE_TYPES = { 'image/jpeg': 1, 'image/png': 1, 'image/webp': 1 };

    function shrinkableType(file) {

        if (SHRINKABLE_TYPES[file.type]) {
            return file.type;
        }

        /* Some browsers hand over an empty type for a file dragged out of an
           archive or a network share. */
        var name = (file.name || '').toLowerCase();
        var ext  = name.slice(name.lastIndexOf('.') + 1);

        if ((ext === 'jpg') || (ext === 'jpeg')) { return 'image/jpeg'; }
        if (ext === 'png')  { return 'image/png'; }
        if (ext === 'webp') { return 'image/webp'; }

        return '';
    }

    function canShrink() {
        return (typeof window.createImageBitmap === 'function')
            && (typeof window.Promise === 'function')
            && (typeof document.createElement('canvas').toBlob === 'function');
    }

    /* Whether this browser turns an EXIF rotation into pixels when asked.

       It matters more than it looks. A canvas has no metadata, so whatever
       comes off it is final: if the browser decoded a sideways phone photo
       without applying its Orientation tag, the upload is a sideways picture
       with nothing left to say so, and the server's own correction has no tag
       to read. There is no way to feature-detect an ImageBitmapOptions member,
       so this asks the browser directly — a 2x1 JPEG tagged "rotate 90" comes
       back 1x2 from a browser that honours it.

       Answered once, and a browser that fails is simply not asked to shrink
       JPEGs; PNG and WebP carry no orientation and are unaffected. */
    var orientationProbe = null;

    function orientationApplied() {

        if (orientationProbe) {
            return orientationProbe;
        }

        orientationProbe = new Promise(function (resolve) {

            try {
                var raw   = window.atob(ORIENTATION_PROBE);
                var bytes = new Uint8Array(raw.length);
                var i;

                for (i = 0; i < raw.length; i++) {
                    bytes[i] = raw.charCodeAt(i);
                }

                window.createImageBitmap(new Blob([bytes], { type: 'image/jpeg' }),
                    { imageOrientation: 'from-image' })
                    .then(function (bitmap) {
                        var applied = (bitmap.height > bitmap.width);
                        if (bitmap.close) { bitmap.close(); }
                        resolve(applied);
                    })
                    .catch(function () { resolve(false); });

            } catch (error) {
                resolve(false);
            }
        });

        return orientationProbe;
    }

    function canvasToBlob(canvas, type, quality) {
        return new Promise(function (resolve) {
            canvas.toBlob(function (blob) { resolve(blob); }, type, quality);
        });
    }

    function drawScaled(bitmap, edge) {

        var width  = bitmap.width;
        var height = bitmap.height;
        var longest = Math.max(width, height);

        if ((edge > 0) && (longest > edge)) {
            var ratio = edge / longest;
            width  = Math.max(1, Math.round(width * ratio));
            height = Math.max(1, Math.round(height * ratio));
        }

        var canvas = document.createElement('canvas');
        canvas.width  = width;
        canvas.height = height;

        var context = canvas.getContext('2d');

        /* A white ground for JPEG: the format has no alpha, and a transparent
           PNG drawn straight onto an empty canvas and encoded as JPEG comes
           out on black. */
        context.imageSmoothingEnabled = true;
        context.imageSmoothingQuality = 'high';
        context.drawImage(bitmap, 0, 0, width, height);

        return canvas;
    }

    /* Encode, and if it still does not fit, try again with less. Quality first,
       then pixels — a photo at 2400 px and quality 0.6 reads better than the
       same photo at 1400 px and quality 0.85. PNG has no quality knob, so for
       it only the pixels can move. */
    function encodeWithinLimit(bitmap, type, edge, quality, limit) {

        var canvas = drawScaled(bitmap, edge);

        return canvasToBlob(canvas, type, quality).then(function (blob) {

            if (!blob) {
                return null;
            }

            if (!limit || (blob.size <= limit)) {
                return blob;
            }

            if (type === 'image/png') {
                return (edge > 800)
                    ? encodeWithinLimit(bitmap, type, Math.round(edge * 0.75), quality, limit)
                    : null;
            }

            if (quality > 0.55) {
                return encodeWithinLimit(bitmap, type, edge, Math.max(0.55, quality - 0.12), limit);
            }

            return (edge > 800)
                ? encodeWithinLimit(bitmap, type, Math.round(edge * 0.75), 0.72, limit)
                : null;
        });
    }

    /* Resolves with an upload item, or with null when this file cannot be made
       to fit — in which case it is reported by name rather than sent. */
    function shrinkFile(file, edge, limit) {

        var type = shrinkableType(file);

        if (!edge || !type || !canShrink()) {
            return Promise.resolve(null);
        }

        var guard = (type === 'image/jpeg') ? orientationApplied() : Promise.resolve(true);

        return guard.then(function (ok) {

            if (!ok) {
                return null;
            }

            return window.createImageBitmap(file, { imageOrientation: 'from-image' })
                .then(function (bitmap) {

                    var quality = (Number(uploadLimits.shrinkQuality) || 82) / 100;

                    return encodeWithinLimit(bitmap, type, edge, quality, limit)
                        .then(function (blob) {

                            if (bitmap.close) { bitmap.close(); }

                            if (!blob) {
                                return null;
                            }

                            return {
                                blob:   blob,
                                name:   file.name,
                                size:   blob.size,
                                shrunk: true
                            };
                        });
                });

        }).catch(function () {
            return null;
        });
    }

    /* Everything the batching code works on, in one shape: what to send,
       under what name, how big it is, and the tile that stands for it. A
       file that cannot be made to fit turns its tile into a refused one. */
    function prepareFiles(entries, done) {

        var fileMax = Number(uploadLimits.fileMax) || 0;
        var edge    = Number(uploadLimits.shrinkTo) || 0;
        var ready   = [];
        var shrunk  = 0;
        var index   = 0;

        function step() {

            if (index >= entries.length) {
                done({ ready: ready, shrunk: shrunk });
                return;
            }

            var entry = entries[index];
            var file = entry.file;
            var size = Number(file.size) || 0;

            index++;

            if (!fileMax || (size <= fileMax)) {
                ready.push({ blob: file, file: file, name: file.name, size: size, shrunk: false, $tile: entry.$tile });
                step();
                return;
            }

            shrinkFile(file, edge, fileMax).then(function (item) {

                if (item) {
                    item.file = file;
                    item.$tile = entry.$tile;
                    ready.push(item);
                    shrunk++;
                } else {
                    failTile(entry.$tile, label('pic_too_big')
                        .replace('{file}', function () { return file.name || ''; })
                        .replace('{limit}', readableBytes(fileMax)), null);
                }

                step();
            });
        }

        step();
    }

    /* What this server will take in one request, handed over by PHP.
       Zeros mean "no limit known", which is how this behaves on a screen that
       does not send the block. */
    var uploadLimits = cfg.uploadLimits || {};

    /* Split a selection into requests the server will actually accept.

       Everything used to go up in one request. PHP compares that request
       against post_max_size and, when it loses, throws the whole body away
       before the upload handler runs — so the answer came back as an HTML error
       page, arrived here as a parse failure, and the operator was told
       "Sorry, we could not accept your request" about eight photos that were
       individually fine.

       Splitting is the fix rather than a bigger limit, because the limit
       belongs to the server and most operators cannot change it. */
    function uploadBatches(files) {

        var requestMax = Number(uploadLimits.requestMax) || 0;
        var maxFiles   = Number(uploadLimits.maxFiles) || 0;
        var batches    = [];
        var batch      = [];
        var total      = 0;
        var i, size;

        for (i = 0; i < files.length; i++) {

            size = Number(files[i].size) || 0;

            /* batch.length is checked first so a single file over the limit
               still gets its own request — it will be refused, but by the
               server, with a sentence about that file. */
            if (batch.length
                && (((requestMax > 0) && ((total + size) > requestMax))
                    || ((maxFiles > 0) && (batch.length >= maxFiles)))
            ) {
                batches.push(batch);
                batch = [];
                total = 0;
            }

            batch.push(files[i]);
            total += size;
        }

        if (batch.length) {
            batches.push(batch);
        }

        return batches;
    }

    /* The form token in force. The page may be older than it: the sign-in is
       renewed under a page left open, and the token with it. */
    function formToken() {
        return window.software_token || cfg.token || '';
    }

    /* A jQuery request that is sent once more when its form token was refused
       (pgPanelToken, pg_token_retry.js). request() makes it, reading
       formToken() itself. Answers as $.ajax does: a refusal of the token that
       stands is an answer, whatever status it came with. */
    function withToken(request) {
        var told = $.Deferred();

        window.pgPanelToken.ask(function () {
            return new Promise(function (resolve, reject) {
                request().then(resolve, function (xhr) {
                    var answer = xhr && xhr.responseJSON;

                    if (answer && answer.code === 'token') {
                        resolve(answer);
                    } else {
                        reject(xhr);
                    }
                });
            });
        }).then(told.resolve, told.reject);

        return told.promise();
    }

    /* One request. Resolves with the parsed response; never rejects, because a
       batch that fails must not take the batches after it down with it. */
    function sendBatch(files, onProgress, profile) {

        var form = new FormData();
        var i;

        /* The third argument is the filename. It matters for a shrunk photo:
           what goes up is a Blob produced by a canvas, which has no name of
           its own, and without this the server stores it as "blob". */
        for (i = 0; i < files.length; i++) {
            form.append('file[]', files[i].blob, files[i].name);
        }

        form.append('action', 'upload_files');
        form.append('folder', $('#pg_pb_upload_folder').val() || '0');
        form.append('description', '');
        form.append('design', '0');

        /* What marks these as product photos rather than files. The handler
           compresses them and scales anything over the ceiling; without this
           field the same script stores the bytes untouched, which is what
           every other upload on the site still gets, and what the options
           sheet's "Compress and scale down" switch turned off asks for. */
        if (profile) {
            form.append('image_profile', profile);
        }

        return withToken(function () {
            form.set('token', formToken());

            return $.ajax({
                /* The action is in the query string as well as the body. When
                   the body is over post_max_size the body is gone, and that is
                   exactly the request that most needs its own answer (the size
                   sentence) rather than a generic one. */
                url:         'api.php?action=upload_files',
                type:        'POST',
                data:        form,
                dataType:    'json',
                /* jQuery would serialise a FormData into a query string and strip
                   the files out of it. */
                processData: false,
                contentType: false,

                xhr: function () {
                    var xhr = $.ajaxSettings.xhr();

                    if (xhr.upload) {
                        xhr.upload.addEventListener('progress', function (event) {
                            if (event.lengthComputable && onProgress) {
                                onProgress(event.loaded, event.total);
                            }
                        });
                    }

                    return xhr;
                }
            });
        }).then(function (response) {

            /* A refusal answered with a 200 (an expired token) still carries
               its sentence. */
            if (!response || !response.files) {
                return { files: [], failed: [{ message: (response && response.message) ? String(response.message) : label('request_failed') }] };
            }

            return response;

        }, function (xhr) {

            /* The handler answers a request it could not take (a body over
               post_max_size, an expired token, a folder the operator cannot
               write to) with a JSON body and a 4xx, so the reason survives.
               Anything else is the fallback sentence. */
            var payload = xhr && xhr.responseJSON;

            if (!payload && xhr && xhr.responseText) {
                try {
                    payload = JSON.parse(xhr.responseText);
                } catch (error) {
                    payload = null;
                }
            }

            /* A 413 without our sentence is the web server's: it takes less in
               one request than PHP says it does. */
            var unanswered = (xhr && (xhr.status === 413)) ? label('too_large_server') : label('request_failed');

            return $.Deferred().resolve({
                files:  [],
                failed: [{ message: (payload && payload.message) ? payload.message : unanswered }]
            }).promise();
        });
    }

    /* The image_profile of an upload starting now, from the options sheet's
       switch (pgPicsMenu.pure.uploadProfile, pg_pics_menu.js). */
    function uploadProfile() {

        var pure = window.pgPicsMenu && window.pgPicsMenu.pure;

        return (pure && pure.uploadProfile)
            ? pure.uploadProfile(document.getElementById('pg_pb_compress'))
            : 'product';
    }

    /* Uploads go to api.php's upload_files: a multipart batch stored by
       pg_file_store_upload(), the function every library upload goes through.

       The first version of this posted base64 to api.php's upload_file instead,
       which looked equivalent and was not. That endpoint writes the filename
       the browser supplied, untouched, and files it under whatever folder the
       file explorer happened to be showing in this session — on this screen,
       none. So a screenshot uploaded here was written with the spaces still in
       its name, which broke its own URL and left a broken tile on screen, and
       it belonged to no folder, so it never appeared in the file manager again.
       pg_file_store_upload() runs prepare_file_name() and takes a real folder,
       and it is the code that gets fixed when a rule about filenames changes. */
    function uploadFiles(files, $replace) {

        var $container = $('#software_image_picker_container');

        if (!files || !files.length || !$container.length) {
            return;
        }

        footReset();
        failSaid = [];

        /* Every file gets its tile at once, in the order chosen, before the
           Add tile; Try again puts it where the failed tile stood. Shrinking
           a 10 MB photo takes a moment, and a screen that shows nothing while
           it happens is a screen the operator clicks again. */
        var entries = [];
        var total = files.length;
        var i, file, $tile;

        for (i = 0; i < files.length; i++) {

            file = files[i];
            $tile = busyTile(file, isUploadable(file));

            if ($replace && $replace.length) {
                $replace.replaceWith($tile);
                $replace = null;
            } else if ($container.children('.pg-pic-add').length) {
                $tile.insertBefore($container.children('.pg-pic-add'));
            } else {
                $container.append($tile);
            }

            if (isUploadable(file)) {
                entries.push({ file: file, $tile: $tile });
            } else {
                failTile($tile, label('pic_not_picture').replace('{file}', function () { return file.name || ''; }), null);
            }
        }

        refreshCoverBadge();

        /* The target is cleared first. It is left pointing at a variant row
           after the operator uses that row's "+", and it is only reset when
           the picker window is opened again — so without this, dropping
           files on the main area after touching a variant would file them
           under that variant. */
        pickerTarget = null;

        /* Read once per upload, so turning the switch while it runs does
           not split one upload between the two ways. */
        var profile = uploadProfile();

        prepareFiles(entries, function (prepared) {

            var sending = prepared.ready;
            var batches = uploadBatches(sending);
            var result = {
                uploaded: 0,
                failed:   total - sending.length,
                before:   0,
                after:    0,
                small:    [],
                shrunk:   prepared.shrunk,
                minimum:  0,
                asSent:   !profile
            };

            /* Sequential, not parallel. The batches exist because the server
               has a ceiling on one request; firing them together would put the
               same bytes on the wire at the same moment and, on a server that
               also caps concurrent uploads, trade one failure for several. */
            function next(index) {

                if (index >= batches.length) {
                    reportUpload(result, total);
                    return;
                }

                var batch = batches[index];
                var batchBytes = 0;
                var j;

                for (j = 0; j < batch.length; j++) {
                    batchBytes += batch[j].size;
                }

                /* One request carries the batch: its bytes are shared out to
                   the tiles in the order they were sent. */
                sendBatch(batch, function (loaded, sent) {

                    var done = sent ? (loaded / sent) * batchBytes : 0;
                    var offset = 0;

                    for (j = 0; j < batch.length; j++) {
                        tileProgress(batch[j].$tile, batch[j].size ? ((done - offset) / batch[j].size) * 100 : 100);
                        offset += batch[j].size;
                    }

                }, profile).always(function (response) {

                    placeBatch(batch, response || {}, result);

                    if (index + 1 < batches.length) {
                        footSay('ok', label('pics_uploaded_of')
                            .replace('{count}', result.uploaded)
                            .replace('{total}', total), '');
                    }

                    next(index + 1);
                });
            }

            next(0);
        });
    }

    /* The server's answer to one batch, tile by tile. The handler keeps the
       order: what it stored comes in files, what it could not in failed under
       the name it was sent with; an answer with neither (the request itself
       failed) leaves every tile of the batch failed with the reason. */
    function placeBatch(batch, response, result) {

        var $container = $('#software_image_picker_container');
        var stored = (response.files || []).slice();
        var failed = (response.failed || []).slice();
        var fallback = (failed.length && !failed[0].name) ? failed[0].message : label('request_failed');

        if (response.minimum_dimension) {
            result.minimum = response.minimum_dimension;
        }

        $.each(batch, function (position, item) {

            var k, failure = null, file;

            for (k = 0; k < failed.length; k++) {
                if (failed[k].name && (failed[k].name === item.name)) {
                    failure = failed.splice(k, 1)[0];
                    break;
                }
            }

            file = failure ? null : stored.shift();

            if (!file) {
                result.failed++;
                failTile(item.$tile, (failure && failure.message) ? failure.message : fallback, (failure && failure.final) ? null : item.file);
                return;
            }

            result.uploaded++;
            result.before += Number(file.original_size) || 0;
            result.after  += Number(file.size) || 0;

            /* Routed through the shared picker so the tile is built by the
               same code as every other one; it then takes the place of the
               tile that stood for the file. A file already on the product is
               not added twice: its stand-in just goes. */
            var count = $container.children('.item').length;

            window.software_image_picker({
                'return':     true,
                'image_name': encodeURIComponent(file.name),
                'file_id':    file.id,
                /* The answer's facts for the tile's menu. */
                'facts':      file
            });

            dropTile(item.$tile);

            if ($container.children('.item').length > count) {
                item.$tile.replaceWith($container.children('.item').last());
            } else {
                item.$tile.remove();
            }

            if (file.too_small) {
                markSmall(file.name);
                result.small.push(file.name);
            }
        });

        refreshCoverBadge();
    }

    /* What the upload did, in the line under the tiles: the warning about
       small photos first, because it is the part to act on; otherwise how
       many went up and what the compression saved. A saving of a few
       kilobytes is not worth a sentence. */
    function reportUpload(result, total) {

        var rest = [];
        var count = result.small.length;

        if (count) {
            footSay('warn', ((count === 1) ? label('pics_small_one') : label('pics_small').replace('{count}', count))
                .replace('{min}', result.minimum || 0), label('pics_small_why'), {
                label: label('Show'),
                run: function () { ringSmall(result.small); }
            });
            announce($foot.text());
            return;
        }

        if (!result.uploaded) {
            footSay('bad', label('pics_none_uploaded'), failWhy());
            announce($foot.text());
            return;
        }

        if (result.asSent) {
            rest.push(label('pics_as_sent'));
        } else if ((result.before - result.after) > (50 * 1024)) {
            rest.push(label('pics_compressed')
                .replace('{before}', readableBytes(result.before))
                .replace('{after}', readableBytes(result.after)));
        }

        if (result.shrunk) {
            rest.push(label('images_shrunk_in_browser').replace('{count}', result.shrunk));
        }

        if (result.failed) {
            rest.push(failWhy());
        }

        footSay('ok', (result.uploaded < total)
            ? label('pics_uploaded_of').replace('{count}', result.uploaded).replace('{total}', total)
            : ((result.uploaded === 1) ? label('pics_uploaded_one') : label('pics_uploaded').replace('{count}', result.uploaded)),
            rest.join(' '));

        announce($foot.text());
    }

    /* "Show": the small photos' tiles get the ring, the first one scrolled
       to and its grip focused. */
    function ringSmall(names) {

        var $tiles = $('#software_image_picker_container .item').filter(function () {
            return names.indexOf($(this).find('input[name="selected_images[]"]').val()) !== -1;
        });

        $tiles.addClass('is-ringed');

        if ($tiles.length) {
            $tiles[0].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            $tiles.first().find('.pg-pb-move').trigger('focus');
        }
    }

    (function imageDropzone() {

        var $zone = $('#pg_pb_image_drop');

        if (!$zone.length) {
            return;
        }

        var depth = 0;

        /* Whether this drag is carrying files from the desktop.

           dataTransfer.files is empty until the drop actually happens, so
           during dragover the only thing there is to read is the type list.
           Without this check the area lit up for any drag at all, including
           dragging a tile within it to reorder — the operator was told a file
           was about to be uploaded while they were only sorting. */
        function carriesFiles(event) {

            var transfer = event.originalEvent && event.originalEvent.dataTransfer;
            var types    = transfer && transfer.types;
            var i;

            if (!types) {
                return false;
            }

            /* A DOMStringList in older browsers, a plain array in current ones;
               only the latter has indexOf. */
            for (i = 0; i < types.length; i++) {
                if (types[i] === 'Files') {
                    return true;
                }
            }

            return false;
        }

        function hideOverlay() {
            depth = 0;
            $zone.removeClass('is-over');
        }

        /* dragenter/dragleave fire for every child the pointer crosses, so a
           plain enter/leave pair flickers the overlay off as soon as the
           pointer moves over a tile. Counting depth is what keeps it stable. */
        $zone.on('dragenter dragover', function (event) {

            if (!carriesFiles(event)) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();

            if (event.type === 'dragenter') {
                depth++;
            }

            $zone.addClass('is-over');
        });

        $zone.on('dragleave', function (event) {

            if (!carriesFiles(event)) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            depth--;

            if (depth <= 0) {
                hideOverlay();
            }
        });

        $zone.on('drop', function (event) {

            if (!carriesFiles(event)) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            hideOverlay();

            var transfer = event.originalEvent.dataTransfer;

            if (transfer.files && transfer.files.length) {
                uploadFiles(transfer.files);
            }
        });

        /* A drag that ends anywhere — cancelled with Escape, dropped outside
           the window — leaves the counter above zero, and the overlay would
           stay up over the whole area until the page was reloaded. */
        $(document).on('dragend drop', hideOverlay);

        /* Without this the browser navigates away from the half-filled form to
           display the dropped file. */
        $(document).on('dragover drop', function (event) {
            event.preventDefault();
        });

        /* The head's Upload, the empty state's and the Add tile. */
        $zone.on('click', '[data-pg-pics-upload]', function () {
            $('#pg_pb_image_file').trigger('click');
        });

        $zone.on('click', '[data-pg-pics-choose]', function () {
            window.software_image_picker({ initialize: true });
        });

        $('#pg_pb_image_file').on('change', function () {
            if (this.files && this.files.length) {
                uploadFiles(this.files);
            }
            /* Cleared so picking the same file twice in a row still fires. */
            this.value = '';
        });
    }());

    /* Everything past this point belongs to the product screen: the variant
       matrix, the attribute cards, the live preview. The variant set screens
       draw the picker and nothing else, so they stop here. */
    if (!$form.length) {
        return;
    }

    /* -------------------------------------------------- per-variant images */

    /* A variant row's strip: the small picture tile, 38 px (backend.src.css
       "variant strip"). The tile is a grip over the whole picture, so the
       keyboard path stays (arrow keys within the strip, the place read
       out); the cross comes up on the tile pointed at or holding the focus.
       The hidden input's value is what the save posts, in the strip's
       order, the first the variant's cover. */
    function imageChip(filename) {
        return '<span class="pg-pics-vt pg-pb-chip" title="' + esc(filename) + '">' +
            '<img class="pg-pic-img" src="' + esc(stripThumb(filename)) + '" alt="" draggable="false" onerror="this.style.visibility=\'hidden\'" />' +
            '<button type="button" class="pg-pics-vt-grip pg-pb-chip-move" aria-label="' + esc(filename) + '" aria-describedby="pg_pb_strip_hint"></button>' +
            '<button type="button" class="pg-pics-vt-x pg-pb-chip-remove" aria-label="' + esc(label('Remove image')) + '" title="' + esc(label('Remove')) + '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>' +
            '<input type="hidden" class="pg-pb-chip-input" value="' + esc(filename) + '" />' +
            '</span>';
    }

    /* The 320 px thumb of a stored picture; an address is drawn as it is. */
    function stripThumb(filename) {
        var url = imagePath(filename);

        return (!/^https?:\/\//i.test(filename || '') && (typeof window.pgPanelThumbUrl === 'function'))
            ? window.pgPanelThumbUrl(url)
            : url;
    }

    /* What a tile's grip says after its name: how to move it. */
    $('<span id="pg_pb_strip_hint" class="visually-hidden"></span>').text(label('reorder_hint')).appendTo(document.body);

    /* The plus at the strip's end opens the sheet "Pictures of <variant>". */
    function imageAddChip(variant) {
        var title = label('pics_variant_title').replace('{variant}', function () { return variant || ''; });

        return '<button type="button" class="pg-pics-vt pg-pics-vt-add pg-pb-chip-add" aria-haspopup="dialog" aria-expanded="false"' +
            ' data-pg-variant="' + esc(variant || '') + '" aria-label="' + esc(title) + '" title="' + esc(title) + '">' +
            '<i class="bi bi-plus-lg" aria-hidden="true"></i></button>';
    }

    /* The names in a strip, in its order. */
    function stripImages($strip) {
        return $strip.find('.pg-pb-chip-input').map(function () {
            return $(this).val();
        }).get();
    }

    /* Draws a strip from a list of names, the plus kept last. */
    function drawStrip($strip, names) {
        $strip.children('.pg-pb-chip').remove();
        $strip.children('.pg-pb-chip-add').before(names.map(imageChip).join(''));
    }

    function stripPure() {
        return (window.pgPicsMenu && window.pgPicsMenu.pure) || null;
    }

    /* SortableJS on every strip drawn: a tile drags within its own strip
       (no group, so never into another row), the plus staying last. */
    function initStrips() {

        if (typeof Sortable === 'undefined') {
            return;
        }

        $('#pg_pb_matrix .pg-pb-strip').each(function () {

            if (this.getAttribute('data-pg-sortable')) {
                return;
            }

            this.setAttribute('data-pg-sortable', '1');

            Sortable.create(this, {
                draggable: '.pg-pb-chip',
                animation: 100,
                forceFallback: true,
                delay: 250,
                delayOnTouchOnly: true,
                /* The cross takes its click; the grip is where a tile is
                   held. */
                filter: '.pg-pb-chip-remove',
                preventOnFilter: false,
                onMove: function (event) {
                    return !(event.related && event.related.classList.contains('pg-pb-chip-add'));
                }
            });
        });
    }

    /* The shared picker returns its result to whichever list last asked for it.
       Without this it always writes to the main container, because that is the
       only target the original implementation knows about. */
    var pickerTarget  = null;
    var pickerClaimed = false;

    (function patchImagePicker() {

        if (typeof window.software_image_picker !== 'function') {
            return;
        }

        var original = window.software_image_picker;

        window.software_image_picker = function (props) {

            if (props.initialize !== undefined) {
                if (!pickerClaimed) {
                    pickerTarget = null;
                }
                pickerClaimed = false;
                original.call(this, props);
                return;
            }

            if (props.return !== undefined && pickerTarget) {

                var filename = decodeURIComponent(props.image_name || '');

                if (filename) {
                    var duplicate = false;

                    pickerTarget.find('.pg-pb-chip-input').each(function () {
                        if ($(this).val() === filename) {
                            duplicate = true;
                            return false;
                        }
                    });

                    if (!duplicate) {
                        pickerTarget.find('.pg-pb-chip-add').before(imageChip(filename));
                    }
                }
                return;
            }

            original.call(this, props);
        };
    }());

    /* The picker for one strip: what is chosen joins that variant only. */
    function chooseForStrip($strip) {
        pickerTarget  = $strip;
        pickerClaimed = true;
        window.software_image_picker({ initialize: true });
    }

    /* "Upload" in the sheet: the files go up like the card's (upload_files,
       the options sheet's switch read once) and join the variant only; a
       busy tile stands in the strip while they go. */
    var $variantFile = $('<input type="file" class="d-none" accept="image/jpeg,image/png,image/gif,image/webp,image/bmp,image/tiff" multiple />')
        .appendTo(document.body);
    var uploadTarget = null;

    $variantFile.on('change', function () {
        var files = this.files ? Array.prototype.slice.call(this.files) : [];
        var $strip = uploadTarget;

        this.value = '';
        uploadTarget = null;

        if (files.length && $strip && $strip.length) {
            uploadToStrip($strip, files);
        }
    });

    function uploadToStrip($strip, files) {

        var entries = [];
        var refused = [];

        files.forEach(function (file) {
            if (isUploadable(file)) {
                entries.push({ file: file, $tile: $() });
            } else {
                refused.push(label('pic_not_picture').replace('{file}', function () { return file.name || ''; }));
            }
        });

        if (refused.length) {
            notifyError(refused.join(' '));
        }

        if (!entries.length) {
            return;
        }

        var $busy = $('<span class="pg-pics-vt is-busy" role="status"><span class="pg-pics-vt-prog" aria-hidden="true"><span class="pg-pic-prog-bar"></span></span>' +
            '<span class="visually-hidden">' + esc(label('pic_uploading').replace('{file}', function () { return entries[0].file.name || ''; })) + '</span></span>');

        $strip.children('.pg-pb-chip-add').before($busy);

        var profile = uploadProfile();

        prepareFiles(entries, function (prepared) {

            var batches = uploadBatches(prepared.ready);
            var stored = [];
            var failed = [];

            if (prepared.ready.length < entries.length) {
                failed.push(label('pic_too_big')
                    .replace('{file}', '')
                    .replace('{limit}', readableBytes(Number(uploadLimits.fileMax) || 0)).trim());
            }

            function next(index) {

                if (index >= batches.length) {
                    $busy.remove();

                    var pure = stripPure();
                    var now = stripImages($strip);

                    drawStrip($strip, pure ? pure.variantBring(now, stored) : now.concat(stored));

                    if (failed.length) {
                        notifyError(failed.join(' '));
                    }
                    return;
                }

                sendBatch(batches[index], function (loaded, sent) {
                    $busy.find('.pg-pic-prog-bar').css('width', (sent ? Math.round(((index + loaded / sent) / batches.length) * 100) : 0) + '%');
                }, profile).always(function (response) {

                    response = response || {};

                    (response.files || []).forEach(function (file) {
                        if (file && file.name) {
                            stored.push(file.name);
                        }
                    });

                    (response.failed || []).forEach(function (failure) {
                        failed.push((failure && failure.message) ? failure.message : label('request_failed'));
                    });

                    next(index + 1);
                });
            }

            next(0);
        });
    }

    /* The plus: the sheet of the card's pictures of this moment, the row's
       ticked; a click ticks one on or off for this variant. */
    $('#pg_pb_matrix').on('click', '.pg-pb-chip-add', function () {

        var opener = this;
        var $strip = $(this).closest('.pg-pb-strip');
        var menu = window.pgPicsMenu;

        if (!menu || !menu.sheet) {
            chooseForStrip($strip);
            return;
        }

        if (opener.getAttribute('aria-expanded') === 'true') {
            menu.close(true);
            return;
        }

        var product = mainImages();
        var rows = menu.pure.variantSheet(product, stripImages($strip)).map(function (row) {
            row.src = stripThumb(row.name);
            return row;
        });

        menu.sheet({
            opener: opener,
            title: label('pics_variant_title').replace('{variant}', function () { return opener.getAttribute('data-pg-variant') || ''; }),
            sub: product.length ? label('pics_variant_from') : label('pics_variant_none'),
            rows: rows,
            label: label,
            toggle: function (name) {
                var list = menu.pure.variantToggle(stripImages($strip), name);

                drawStrip($strip, list);

                return list.indexOf(name) !== -1;
            },
            choose: function () {
                chooseForStrip($strip);
            },
            upload: function () {
                uploadTarget = $strip;
                $variantFile.trigger('click');
            }
        });
    });

    /* The cross takes the picture off this variant; the focus goes to the
       next tile, or the plus. */
    $('#pg_pb_matrix').on('click', '.pg-pb-chip-remove', function () {
        var $chip = $(this).closest('.pg-pb-chip');
        var $next = $chip.next();

        $chip.remove();
        $next.find('.pg-pb-chip-move').addBack('.pg-pb-chip-add').first().trigger('focus');
    });

    /* Arrow keys on a tile: Left and Up earlier, Right and Down later,
       Home the variant's cover, within this strip; the place read out.
       Delete takes the picture off, like the cross. */
    $('#pg_pb_matrix').on('keydown', '.pg-pb-chip-move', function (event) {

        var $chip = $(this).closest('.pg-pb-chip');
        var $strip = $chip.closest('.pg-pb-strip');

        if (event.key === 'Delete') {
            event.preventDefault();
            $chip.find('.pg-pb-chip-remove').trigger('click');
            return;
        }

        var step = { ArrowLeft: -1, ArrowUp: -1, ArrowRight: 1, ArrowDown: 1, Home: 'cover' }[event.key];
        var pure = stripPure();

        if (!step || !pure) {
            return;
        }

        event.preventDefault();

        var names = stripImages($strip);
        var from = $strip.children('.pg-pb-chip').index($chip);
        var to = (step === 'cover') ? 0 : from + step;
        var list = pure.variantMove(names, from, to);
        var at = list.length ? Math.max(0, Math.min(to, list.length - 1)) : 0;

        if (list.join('\n') !== names.join('\n')) {
            drawStrip($strip, list);
            $strip.children('.pg-pb-chip').eq(at).find('.pg-pb-chip-move').trigger('focus');
        } else {
            at = from;
        }

        var text = label('reorder_position')
            .replace('{position}', at + 1)
            .replace('{total}', list.length);

        if (typeof window.pgAnnounce === 'function') {
            window.pgAnnounce(at === 0 ? text + '. ' + label('Cover') : text);
        }
    });

    /* ------------------------------------------------- reading the picker */

    /* One entry per attribute with at least one option ticked, in the order the
       attribute cards currently sit in the DOM. Order matters: it is the order
       the variant picker renders on the product page. */
    function selectedDimensions() {

        var dimensions = [];

        $('.pg-pb-attribute').each(function () {

            var $card   = $(this);
            var options = [];

            $card.find('.pg-pb-option:checked').each(function () {
                options.push({
                    attr_id:   String($card.data('attr-id')),
                    attr_name: String($card.data('attr-name')),
                    // The title shoppers read; attr_name is the panel's.
                    attr_title: String($card.data('attr-title')),
                    option_id: $(this).val(),
                    label:     $(this).data('label')
                });
            });

            if (options.length) {
                dimensions.push(options);
            }
        });

        return dimensions;
    }

    function cartesian(dimensions) {

        if (!dimensions.length) {
            return [];
        }

        var result = [[]];

        for (var i = 0; i < dimensions.length; i++) {
            var next = [];
            for (var j = 0; j < result.length; j++) {
                for (var k = 0; k < dimensions[i].length; k++) {
                    next.push(result[j].concat([dimensions[i][k]]));
                }
            }
            result = next;
        }

        return result;
    }

    /* Stable identity for a combination, used to carry typed values across a
       regeneration. Option ids are already unique across attributes. */
    function comboKey(combo) {
        return combo.map(function (part) { return part.option_id; }).join('|');
    }

    function comboLabel(combo) {
        return combo.map(function (part) { return part.label; }).join(' / ');
    }

    /* Token matching is deliberately forgiving.
       The operator types the attribute name from memory into a free text box:
       "Ofis Koltuğu Rengi" against a stored "Ofis Koltuğu rengi" is the same
       intent, and an exact string compare answers "no" and leaves {Ofis Koltuğu
       Rengi} sitting in the description. Case, surrounding space and repeated
       inner spaces are all normalised away.

       toLocaleLowerCase('tr') matters here: the ASCII lowercase of "İ" is not
       "i", so a Turkish attribute name would fail to match itself. */
    function normalizeToken(value) {
        return String(value === undefined || value === null ? '' : value)
            .trim()
            .replace(/\s+/g, ' ')
            .toLocaleLowerCase('tr');
    }

    function comboTokenMap(combo) {

        var map = {};

        for (var i = 0; i < combo.length; i++) {
            map[normalizeToken(combo[i].attr_name)] = combo[i].label;
        }

        return map;
    }

    /* Replace every {token} the combination knows about. Tokens it does not
       know are left visible on purpose — a silently emptied placeholder hides
       the fact that the attribute is not among the ones being varied. */
    function applyTemplate(template, combo) {

        var map = comboTokenMap(combo);

        return String(template).replace(/\{([^{}]*)\}/g, function (whole, token) {
            var key = normalizeToken(token);
            return (map[key] !== undefined) ? map[key] : whole;
        });
    }

    /* SKU suffix from the template, e.g. "{Renk}-{Beden}" -> "Kirmizi-S".
       With no template the option labels are joined with a dash. */
    function comboSku(template, combo) {

        template = (template || '').trim();

        if (template === '') {
            return combo.map(function (part) { return part.label; }).join('-');
        }

        return applyTemplate(template, combo);
    }

    function fullSku(base, suffix) {
        base = (base || '').trim();
        return base ? (base + '-' + suffix) : suffix;
    }

    function variantShortDescription(combo) {

        var template = ($('#short_description_template').val() || '').trim();

        if (template !== '') {
            return applyTemplate(template, combo);
        }

        /* No template: the product's own description plus what makes this row
           different. Bare "Kırmızı / S" tells a customer nothing on its own. */
        var base = ($('#short_description').val() || '').trim();

        return base ? (base + ' ' + comboLabel(combo)) : comboLabel(combo);
    }

    /* The images picked for the product as a whole. */
    function mainImages() {

        var images = [];

        $('#software_image_picker_container input[name="selected_images[]"]').each(function () {
            images.push($(this).val());
        });

        return images;
    }

    /* ------------------------------------------------------ attribute chips */

    /* Per-card state: how many options are ticked, whether the default-option
       select is worth showing, and what the "select all" button should say. */
    function refreshAttributeCards() {

        $('.pg-pb-attribute').each(function () {

            var $card    = $(this);
            var total    = $card.find('.pg-pb-option').length;
            var selected = $card.find('.pg-pb-option:checked').length;

            $card.find('.pg-pb-attr-count')
                .text(selected)
                .toggleClass('d-none', selected === 0);

            /* The default option only means anything for an attribute this
               product actually varies on. */
            $card.find('.pg-pb-attr-default-wrap')
                .toggleClass('d-none', selected === 0)
                .toggleClass('d-flex', selected > 0);

            $card.find('.pg-pb-attr-toggle-all')
                .text(selected === total ? label('Clear') : label('Select All'));
        });
    }

    /* What the current selection would produce, before anything is generated.
       Seeing "Kırmızı / S · Kırmızı / M · ..." is what makes the count on the
       summary line concrete. */
    function refreshComboPreview(combos) {

        var $preview = $('#pg_pb_combo_preview');

        if (!$preview.length) {
            return;
        }

        if (combos.length < 2) {
            $preview.addClass('d-none').empty();
            return;
        }

        var html = '';

        for (var i = 0; i < combos.length && i < PREVIEW_LIMIT; i++) {
            html += '<span class="badge badge-subtle theme-secondary border fw-normal">' + esc(comboLabel(combos[i])) + '</span>';
        }

        if (combos.length > PREVIEW_LIMIT) {
            html += '<span class="badge theme-secondary fw-normal">+' + (combos.length - PREVIEW_LIMIT) + '</span>';
        }

        $preview.removeClass('d-none').html(
            '<div class="form-label small fg-secondary mb-1">' + esc(label('Combinations')) + '</div>' +
            '<div class="d-flex flex-wrap gap-1">' + html + '</div>');
    }

    /* -------------------------------------------------------- price rules */

    /* A variant set can be priced from its options: one attribute sets the
       price, others multiply it or add an amount or a percentage. The rules
       fill the price column of the matrix; a price typed into a row is the
       operator's and is left alone.

       pgPriceRuleCompute() is the preview twin of pg_variant_price_compute()
       in includes/fn/ecommerce.php. Same arithmetic, same order, same
       rounding: the server prices every row that was not typed by hand again
       and stores its own figure, so a preview that disagrees would show the
       operator a price that is never saved. */

    /* What the operator has typed, by attribute (mode) and by option (value,
       unit). Kept apart from the markup because the block is redrawn whenever
       an option is ticked. */
    var priceRuleState = { modes: {}, values: {}, units: {} };

    /* The rules as they stand, or null when no ticked attribute has one. */
    var activeRules = null;

    /* The twin of pg_pb_decimal_from_input(): the last separator is always the
       decimal point. Used for multipliers and percentages, which are routinely
       given to more than two places. */
    function decimalToNumber(value) {

        value = String(value === undefined || value === null ? '' : value).replace(/[^0-9.,]/g, '');

        if (value === '') {
            return NaN;
        }

        var pos = Math.max(value.lastIndexOf('.'), value.lastIndexOf(','));

        if (pos < 0) {
            return parseFloat(value);
        }

        var whole    = value.slice(0, pos).replace(/[.,]/g, '');
        var fraction = value.slice(pos + 1);

        return parseFloat((whole === '' ? '0' : whole) + '.' + (fraction === '' ? '0' : fraction));
    }

    /* The parsers above drop every character that is not a digit or a
       separator, the sign included, so the sign is read first. U+2212 is the
       minus sign some keyboards and pasted figures carry. */
    function signOf(value) {
        return /^\s*[-−]/.test(String(value === undefined || value === null ? '' : value)) ? -1 : 1;
    }

    function priceRuleUnit(optionId) {
        return priceRuleState.units[optionId] === 'amount' ? 'amount' : 'percent';
    }

    /* One option's typed value as the server wants it: integer cents for an
       amount, a plain number for a multiplier or a percentage. null when the
       box is blank (no effect), false when it holds something unusable. The
       limits are the ones pg_variant_price_rule_value() checks. */
    function priceRuleValue(mode, unit, raw) {

        raw = String(raw === undefined || raw === null ? '' : raw).trim();

        if (raw === '') {
            return null;
        }

        var sign = signOf(raw);

        if ((mode === 'set') || ((mode === 'adjust') && (unit === 'amount'))) {

            var amount = priceToNumber(raw);

            if (isNaN(amount) || tooFine(amount)) {
                return false;
            }

            var cents = Math.round(amount * 100) * sign;

            if (((mode === 'set') && (cents < 0)) || (Math.abs(cents) > 2000000000)) {
                return false;
            }

            return { amount: cents };
        }

        var number = decimalToNumber(raw);

        if (isNaN(number)) {
            return false;
        }

        number = number * sign;

        if (mode === 'multiply') {
            return ((number > 0) && (number <= 100000)) ? { factor: number } : false;
        }

        return ((number >= -100) && (number <= 100000)) ? { percent: number } : false;
    }

    /* The canonical rules for the ticked options, in attribute card order —
       the shape pg_variant_price_rules_normalize() accepts. */
    function collectPriceRules(dimensions) {

        var attributes = [];
        var setTaken   = false;

        for (var i = 0; i < dimensions.length; i++) {

            var attrId = String(dimensions[i][0].attr_id);
            var mode   = priceRuleState.modes[attrId] || '';

            if (!mode) {
                continue;
            }

            /* One base per price. The mode select does not offer a second
               one; this is for state left over from an attribute that was
               unticked and ticked again. */
            if (mode === 'set') {
                if (setTaken) {
                    continue;
                }
                setTaken = true;
            }

            var options = [];

            for (var j = 0; j < dimensions[i].length; j++) {

                var optionId = String(dimensions[i][j].option_id);
                var value    = priceRuleValue(mode, priceRuleUnit(optionId), priceRuleState.values[optionId]);

                if (value) {
                    options.push($.extend({ option_id: Number(optionId) }, value));
                }
            }

            if (options.length) {
                attributes.push({ attribute_id: Number(attrId), mode: mode, options: options });
            }
        }

        return attributes.length ? { version: 1, attributes: attributes } : null;
    }

    /* The product's own price in cents, the way the server reads it
       (pg_pb_price_to_cents() on $_POST['price']). */
    function baseCents() {
        var value = priceToNumber($('#price').val());
        return isNaN(value) ? 0 : Math.round(value * 100);
    }

    /* Amounts and factors in the formula hint, with the store's separators.
       No currency symbol: the hint sits right under a box that has one. */
    function plainMoney(cents) {

        var seps  = cfg.moneySeparators || { decimal: '.', thousands: ',' };
        var parts = moneyParts(Math.abs(cents) / 100);

        return parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, seps.thousands) + (parts[1] ? seps.decimal + parts[1] : '');
    }

    /* The whole and the fraction an amount prints with: no fraction for a
       whole amount in a currency without a smaller unit
       (pg_money_decimals()). */
    function moneyParts(value) {
        if (cfg.moneyDecimals === 3) {
            return (Math.round(value * 100) / 100).toFixed(3).split('.');
        }
        return value.toFixed(((cfg.moneyDecimals === 0) && (Math.round(value * 100) % 100 === 0)) ? 0 : 2).split('.');
    }

    function plainFactor(value) {
        var seps = cfg.moneySeparators || { decimal: '.', thousands: ',' };
        return String(Number(value.toFixed(4))).replace('.', seps.decimal);
    }

    /* Price one combination. combo is the matrix's own [{attr_id, option_id}].
       Returns the cents, whether the rules went below zero, whether any rule
       touched this row, and the arithmetic as text for the hint. */
    function pgPriceRuleCompute(base, rules, combo) {

        var selection = {};
        var i;

        for (i = 0; i < combo.length; i++) {
            selection[String(combo[i].attr_id)] = String(combo[i].option_id);
        }

        var multiply = 1;
        var add      = 0;
        var factors  = [];
        var amounts  = [];
        var percents = [];
        var applied  = false;

        for (i = 0; i < rules.attributes.length; i++) {

            var attribute = rules.attributes[i];
            var optionId  = selection[String(attribute.attribute_id)];

            if (optionId === undefined) {
                continue;
            }

            for (var j = 0; j < attribute.options.length; j++) {

                var option = attribute.options[j];

                if (String(option.option_id) !== optionId) {
                    continue;
                }

                applied = true;

                if (attribute.mode === 'set') {
                    base = option.amount;
                } else if (attribute.mode === 'multiply') {
                    multiply *= option.factor;
                    factors.push(option.factor);
                } else if (option.percent !== undefined) {
                    percents.push(option.percent);
                } else {
                    add += option.amount;
                    amounts.push(option.amount);
                }

                break;
            }
        }

        var price = (base * multiply) + add;

        /* One factor at a time, as pg_variant_price_compute() does. */
        for (i = 0; i < percents.length; i++) {
            price *= (1 + (percents[i] / 100));
        }

        /* toFixed(6) strips floating-point noise before the cent is decided,
           the server's inner round($price, 6). A price a rule changed is a
           whole amount in a currency without decimals. */
        var step    = (applied && (cfg.moneyDecimals === 0)) ? 100 : 1;
        var cents   = Math.round(Number(price.toFixed(6)) / step) * step;
        var clamped = cents < 0;

        if (clamped) {
            cents = 0;
        }

        var formula = plainMoney(base);

        for (i = 0; i < factors.length; i++) {
            formula += ' × ' + plainFactor(factors[i]);
        }

        for (i = 0; i < amounts.length; i++) {
            formula += ((amounts[i] < 0) ? ' − ' : ' + ') + plainMoney(amounts[i]);
        }

        if (amounts.length && percents.length) {
            formula = '(' + formula + ')';
        }

        for (i = 0; i < percents.length; i++) {
            formula += ' × ' + plainFactor(1 + (percents[i] / 100));
        }

        return { cents: cents, clamped: clamped, applied: applied, formula: formula };
    }

    /* The rules block: one row per ticked attribute, and while that attribute
       has an effect, one small box per ticked option. */
    function renderPriceRules(dimensions) {

        var $body = $('#pg_pb_price_rules_body');

        if (!$body.length) {
            return;
        }

        /* Which attribute holds the base, if any. A second one claiming it
           (state from before an untick) is put back to no effect. */
        var setOwner = '';
        var i;

        for (i = 0; i < dimensions.length; i++) {

            var ownerId = String(dimensions[i][0].attr_id);

            if (priceRuleState.modes[ownerId] === 'set') {
                if (setOwner === '') {
                    setOwner = ownerId;
                } else {
                    priceRuleState.modes[ownerId] = '';
                }
            }
        }

        var hints = {
            set:      label('price_rule_set_hint'),
            multiply: label('price_rule_multiply_hint'),
            adjust:   label('price_rule_adjust_hint')
        };

        var placeholders = { set: label('Unit Price'), multiply: '1', adjust: '0' };

        var html = '';

        for (i = 0; i < dimensions.length; i++) {

            var attrId   = String(dimensions[i][0].attr_id);
            var attrName = dimensions[i][0].attr_name;
            var mode     = priceRuleState.modes[attrId] || '';

            var choice = function (value, text, disabled) {
                return '<option value="' + value + '"' +
                    ((mode === value) ? ' selected="selected"' : '') +
                    (disabled ? ' disabled="disabled"' : '') + '>' + esc(text) + '</option>';
            };

            html += '<div class="pg-pb-pr-attr border rounded-4 px-5 py-3 mb-3" data-attr-id="' + esc(attrId) + '">' +
                '<div class="d-flex flex-wrap align-items-center gap-3">' +
                '<span class="fw-semibold text-break min-w-0">' + esc(attrName) + '</span>' +
                '<select class="form-control form-control-sm pg-pb-pr-mode" aria-label="' + esc(attrName) + '">' +
                choice('', label('No effect on price'), false) +
                choice('set', label('Sets the price'), (setOwner !== '') && (setOwner !== attrId)) +
                choice('multiply', label('Multiplier'), false) +
                choice('adjust', label('Adds a difference'), false) +
                '</select>' +
                (mode ? '<span class="small fg-secondary">' + esc(hints[mode]) + '</span>' : '') +
                '</div>';

            if (mode) {

                html += '<div class="d-flex flex-wrap gap-3 mt-3">';

                for (var j = 0; j < dimensions[i].length; j++) {

                    var part     = dimensions[i][j];
                    var optionId = String(part.option_id);
                    var raw      = priceRuleState.values[optionId] || '';
                    var unit     = priceRuleUnit(optionId);
                    var invalid  = priceRuleValue(mode, unit, raw) === false;

                    html += '<div class="input-group input-group-sm pg-pb-pr-option" data-option-id="' + esc(optionId) + '">' +
                        '<span class="input-group-text">' + esc(part.label) + '</span>' +
                        ((mode === 'multiply') ? '<span class="input-group-text">×</span>' : '') +
                        '<input type="text" inputmode="decimal" autocomplete="off"' +
                        ' class="form-control pg-pb-pr-value' + (invalid ? ' is-invalid' : '') + '"' +
                        ' value="' + esc(raw) + '" placeholder="' + esc(placeholders[mode]) + '"' +
                        ' title="' + (invalid ? esc(label('price_rule_invalid')) : '') + '"' +
                        ' aria-label="' + esc(attrName + ': ' + part.label) + '" />' +
                        /* Not escaped: the symbol is a setting and is often
                           stored as an entity, as in variantRow(). */
                        ((mode === 'set') ? '<span class="input-group-text">' + symbol + '</span>' : '') +
                        ((mode === 'adjust')
                            ? '<select class="form-control pg-pb-pr-unit" aria-label="' + esc(attrName + ': ' + part.label) + '">' +
                                '<option value="percent"' + ((unit === 'percent') ? ' selected="selected"' : '') + '>%</option>' +
                                '<option value="amount"' + ((unit === 'amount') ? ' selected="selected"' : '') + '>' + symbol + '</option>' +
                              '</select>'
                            : '') +
                        '</div>';
                }

                html += '</div>';
            }

            html += '</div>';
        }

        $body.html(html);
    }

    /* Bring one matrix row in line with the rules. A row typed by hand keeps
       its price and shows that it does; a row the rules filled earlier goes
       back to the product price when the rules are switched off. */
    function applyRowPrice($row, base) {

        var $price   = $row.find('.pg-pb-v-price');
        var $formula = $row.find('.pg-pb-v-formula');
        var $manual  = $row.find('.pg-pb-v-manual');

        if (!activeRules) {

            if ($row.attr('data-price-auto') === '1') {
                $price.val(typedPrice(base / 100));
                $row.removeAttr('data-price-auto');
            }

            $formula.addClass('d-none').text('');
            $manual.addClass('d-none').removeClass('d-inline-flex');
            return;
        }

        if ($row.attr('data-price-manual') === '1') {
            $formula.addClass('d-none');
            $manual.removeClass('d-none').addClass('d-inline-flex');
            return;
        }

        var result = pgPriceRuleCompute(base, activeRules, $row.data('combo') || []);

        $price.val(typedPrice(result.cents / 100));
        $row.attr('data-price-auto', '1');
        $manual.addClass('d-none').removeClass('d-inline-flex');

        $formula
            .text(result.formula)
            .toggleClass('d-none', !result.applied)
            .toggleClass('fg-danger', result.clamped)
            .toggleClass('fg-secondary', !result.clamped)
            .attr('title', result.clamped ? label('price_rule_clamped') : '');
    }

    /* The matrix button that copies the product price into every row becomes
       "recalculate" while there are rules: copying one figure into every row
       is exactly what the rules replace. */
    function refreshApplyPriceButton() {

        $('#pg_pb_apply_price').html(activeRules
            ? '<i class="bi bi-calculator me-1" aria-hidden="true"></i>' + esc(label('Recalculate with Rules'))
            : '<i class="bi bi-currency-exchange me-1" aria-hidden="true"></i>' + esc(label('Apply Price to All')));
    }

    function refreshRulePrices() {

        var dimensions = selectedDimensions();
        var base       = baseCents();

        activeRules = (cartesian(dimensions).length > 1) ? collectPriceRules(dimensions) : null;

        $('#pg_pb_matrix .pg-pb-variant').each(function () {
            applyRowPrice($(this), base);
        });

        refreshApplyPriceButton();
        updatePreview();
    }

    /* ------------------------------------------------------ matrix render */

    /* Values the operator typed, keyed by combination, so ticking one more
       option does not wipe the prices already entered. */
    var typedValues = {};

    /* The advanced panel is a separate <tr> that follows the variant row and
       carries the same data-pg-pb-adv index. */
    function advField($row, selector) {
        return $('#pg_pb_matrix .pg-pb-adv-row[data-pg-pb-adv="' + $row.attr('data-pg-pb-adv') + '"]')
            .find(selector).val() || '';
    }

    function captureTypedValues() {

        $('#pg_pb_matrix .pg-pb-variant').each(function () {

            var $row   = $(this);
            var images = [];

            $row.find('.pg-pb-chip-input').each(function () {
                images.push($(this).val());
            });

            typedValues[$row.data('combo-key')] = {
                name:               $row.find('.pg-pb-v-name').val(),
                short_description:  $row.find('.pg-pb-v-short').val(),
                price:              $row.find('.pg-pb-v-price').val(),
                inventory_quantity: $row.find('.pg-pb-v-stock').val(),
                images:             images,
                /* Read from the advanced row, which is a sibling <tr> — it is
                   not inside .pg-pb-variant, so $row.find() would never see it. */
                gtin:               advField($row, '.pg-pb-v-gtin'),
                barcode:            advField($row, '.pg-pb-v-barcode'),
                touched:            $row.data('touched') === true,
                /* Typed by hand / filled by the price rules. */
                priceManual:        $row.attr('data-price-manual') === '1',
                priceAuto:          $row.attr('data-price-auto') === '1'
            };
        });
    }

    function cellLabel(text) {
        return '<span class="pg-pb-cell-label fg-secondary small">' + esc(text) + '</span>';
    }

    /* The cell label above is hidden where the row is a table row (a wide
       card, pg_pb_render_styles()) and tied to no input, so each
       matrix input carries its own name: the column and the combination. */
    function cellName(column, combo) {
        return ' aria-label="' + esc(label(column) + ': ' + comboLabel(combo)) + '"';
    }

    /* -------------------------------------------- per-variant recurring */

    /* Recurring is a product-wide switch, but the schedule is not: a yearly
       licence and a monthly one can be two variants of the same product. The
       toggle only exists while recurring is on — an "advanced settings" button
       that opens a panel about a feature the product does not use is furniture. */
    function recurringIsOn() {
        return $('#recurring').is(':checked');
    }

    /* ClearCommerce has no start delay, so the main form does not render the
       field. The per-variant panel follows whatever the main form offers rather
       than deciding for itself. */
    function hasStartField() {
        return $('#start').length > 0;
    }

    /* Always rendered. It used to appear only while recurring was on, when the
       panel had nothing else in it; the panel now also holds the GTIN and the
       barcode, which every variant has whether or not it is a subscription. */
    function advancedToggle(index, combo) {

        /* Every row has one, so the name carries the combination, the way
           cellName() names the matrix inputs. */
        return '<div class="mt-1">' +
            '<button type="button" class="btn btn-sm btn-link text-decoration-none p-0 pg-pb-adv-toggle" data-pg-pb-adv="' + index + '"' +
            ' aria-controls="pg_pb_adv_' + index + '" aria-expanded="false"' +
            ' aria-label="' + esc(label('Advanced Settings') + ': ' + comboLabel(combo)) + '">' +
            '<i class="bi bi-chevron-down me-1" aria-hidden="true"></i>' + esc(label('Advanced Settings')) +
            '</button></div>';
    }

    function advancedRow(index, defaults, key) {

        var saved = typedValues[key] || {};

        /* GTIN and barcode identify one physical article, so they cannot be
           shared: two sizes of the same shirt are two products to a scanner and
           to Google Shopping, and a feed that repeats a GTIN across variants is
           rejected outright. They live here rather than as two more columns —
           the row needs a wide card for six columns already, and these
           two are filled once and then left alone. */
        /* The format note goes in the label, not under the box. A help line
           under one field and not the others makes that column taller, and in
           a row of bottom-aligned fields everything beside it slides up —
           which is what made this panel look like it was falling over. Every
           field here is now label-then-control and nothing else. */
        var barcodeLabel = label('Barcode') +
            (barcodeFormat.hint ? ' \u00b7 ' + barcodeFormat.type + ' ' + barcodeFormat.hint : '');

        var identifiers =
            '<div>' +
            '<label class="form-label small mb-1" for="pg_pb_v_gtin_' + index + '">' + esc(label('GTIN')) + '</label>' +
            '<input type="text" id="pg_pb_v_gtin_' + index + '" class="form-control form-control-sm pg-pb-v-gtin" value="' + esc(saved.gtin || '') + '" />' +
            '</div>' +

            '<div>' +
            '<label class="form-label small mb-1" for="pg_pb_v_barcode_' + index + '">' + esc(barcodeLabel) + '</label>' +
            '<input type="text" id="pg_pb_v_barcode_' + index + '" class="form-control form-control-sm pg-pb-v-barcode font-monospace"' +
            barcodeAttributes() +
            ' value="' + esc(saved.barcode || '') + '"' +
            ' placeholder="' + esc(label('Leave blank to generate')) + '" />' +
            '</div>';

        if (!recurringIsOn()) {
            /* The recurring fields are gone but the row still has to exist —
               the identifiers above are not conditional. */
            return '<tr class="pg-pb-adv-row d-none" id="pg_pb_adv_' + index + '" data-pg-pb-adv="' + index + '">' +
                '<td colspan="6" class="bg-1">' +
                '<div class="pg-pb-adv-grid">' + identifiers + '</div>' +
                '</td></tr>';
        }

        var startField = '';

        if (hasStartField()) {
            startField =
                '<div>' +
                '<label class="form-label small mb-1" for="pg_pb_v_start_' + index + '">' + esc(label('Start (days)')) + '</label>' +
                '<input type="number" min="0" id="pg_pb_v_start_' + index + '" class="form-control form-control-sm pg-pb-v-start" value="' + esc(defaults.start) + '" />' +
                '</div>';
        }

        /* A second <tr>, hidden with d-none rather than Bootstrap collapse.
           Collapse animates height on the element it is applied to, and a <tr>
           with height:0 and overflow:hidden renders differently in every
           browser. The cell keeps its colspan for the wide card, where the
           rows are a table; in a narrow one row and cell are blocks
           (pg_pb_render_styles()). */
        return '<tr class="pg-pb-adv-row d-none" id="pg_pb_adv_' + index + '" data-pg-pb-adv="' + index + '">' +
            '<td colspan="6" class="bg-1">' +
            '<div class="pg-pb-adv-grid">' +

            '<div class="pg-pb-adv-wide">' +
            '<div class="form-field">' +
            '<div class="switch"><input class="pg-pb-v-editable" type="checkbox" role="switch" id="pg_pb_v_editable_' + index + '" /></div>' +
            '<label class="small" for="pg_pb_v_editable_' + index + '">' + esc(label('Allow customer to set schedule')) + '</label>' +
            '</div></div>' +

            '<div>' +
            '<label class="form-label small mb-1" for="pg_pb_v_payments_' + index + '">' + esc(label('Number of Payments')) + '</label>' +
            '<input type="number" min="0" id="pg_pb_v_payments_' + index + '" class="form-control form-control-sm pg-pb-v-payments" value="' + esc(defaults.payments) + '" />' +
            '</div>' +

            '<div>' +
            '<label class="form-label small mb-1" for="pg_pb_v_period_' + index + '">' + esc(label('Payment Period')) + '</label>' +
            '<select id="pg_pb_v_period_' + index + '" class="form-control form-control-sm pg-pb-v-period">' + defaults.periodOptions + '</select>' +
            '</div>' +

            startField +
            '<hr class="pg-pb-adv-wide my-0" />' +
            identifiers +

            '</div></td></tr>';
    }

    /* Typed input is filtered rather than only flagged: on a numeric type a
       letter cannot become a valid code by adding more characters, so leaving
       it there only produces an error later. Length is left alone — a code
       being typed is short before it is complete. */
    $(document).on('input', '.pg-pb-v-barcode, #pg_pb_barcode', function () {

        if (!barcodeFormat.digits_only) {
            return;
        }

        var cleaned = this.value.replace(/[^0-9]/g, '');

        if (cleaned !== this.value) {
            var at = this.selectionStart;
            this.value = cleaned;
            try { this.setSelectionRange(at - 1, at - 1); } catch (e) {}
        }

        $(this).toggleClass('is-invalid',
            this.value !== '' && barcodeFormat.length > 0 && this.value.length !== barcodeFormat.length);
    });

    $(document).on('click', '.pg-pb-adv-toggle', function () {

        var index = $(this).attr('data-pg-pb-adv');
        var $row  = $('#pg_pb_matrix .pg-pb-adv-row[data-pg-pb-adv="' + index + '"]');
        var open  = $row.hasClass('d-none');

        $row.toggleClass('d-none', !open);
        $(this).attr('aria-expanded', open ? 'true' : 'false');
        $(this).find('i').attr('class', open ? 'bi bi-chevron-up me-1' : 'bi bi-chevron-down me-1');
    });

    function variantRow(index, combo, defaults) {

        var key   = comboKey(combo);
        var saved = typedValues[key] || {};

        var suffix = comboSku($('#sku_template').val(), combo);
        var sku    = saved.touched ? saved.name : fullSku(defaults.baseSku, suffix);
        var short  = saved.touched ? saved.short_description : variantShortDescription(combo);
        var stock  = saved.inventory_quantity !== undefined ? saved.inventory_quantity : defaults.stock;

        /* Price: the rules' figure unless the operator typed one; without
           rules, what was typed before the matrix was rebuilt, as always —
           except a figure the rules filled in, which goes with them. */
        var manual = saved.priceManual === true;
        var priced = (activeRules && !manual) ? pgPriceRuleCompute(baseCents(), activeRules, combo) : null;
        var price;

        if (priced) {
            price = typedPrice(priced.cents / 100);
        } else if ((saved.price !== undefined) && !(saved.priceAuto && !activeRules)) {
            price = saved.price;
        } else {
            price = defaults.price;
        }
        var images = saved.images || [];

        var attributes = combo.map(function (part) {
            return { attribute_id: part.attr_id, option_id: part.option_id };
        });

        var chips = '';

        for (var i = 0; i < images.length; i++) {
            chips += imageChip(images[i]);
        }

        return '' +
            '<tr class="pg-pb-variant"' +
            ' data-pg-pb-adv="' + index + '"' +
            ' data-combo-key="' + esc(key) + '"' +
            ' data-combo-suffix="' + esc(suffix) + '"' +
            (manual ? ' data-price-manual="1"' : '') +
            (priced ? ' data-price-auto="1"' : '') +
            ' data-combo=\'' + JSON.stringify(combo).replace(/'/g, '&#39;') + '\'' +
            ' data-attributes=\'' + JSON.stringify(attributes).replace(/'/g, '&#39;') + '\'>' +

            '<td class="align-middle">' +
            '<span class="badge theme-secondary me-1">' + (index + 1) + '</span>' +
            '<span class="fw-semibold text-break">' + esc(comboLabel(combo)) + '</span>' +
            advancedToggle(index, combo) +
            '</td>' +

            '<td class="align-middle">' +
            cellLabel(label('Product ID / SKU')) +
            '<input type="text" class="form-control form-control-sm pg-pb-v-name" maxlength="100" value="' + esc(sku) + '"' + cellName('Product ID / SKU', combo) + ' />' +
            '</td>' +

            '<td class="align-middle">' +
            cellLabel(label('Product Name')) +
            '<input type="text" class="form-control form-control-sm pg-pb-v-short" maxlength="100" value="' + esc(short) + '"' + cellName('Product Name', combo) + ' />' +
            '</td>' +

            '<td class="align-middle">' +
            cellLabel(label('Unit Price')) +
            '<div class="input-group input-group-sm">' +
            '<input type="text" inputmode="decimal" autocomplete="off" class="form-control pg-pb-v-price" value="' + esc(price) + '"' + cellName('Unit Price', combo) + ' />' +
            /* Not escaped: the currency symbol is a setting, and for most
               non-Latin currencies it is stored as an HTML entity ("&#8378;"
               for the lira). Escaping it prints the entity instead of the
               symbol. Every legacy screen outputs it raw. */
            '<span class="input-group-text">' + symbol + '</span>' +
            '</div>' +
            '<div class="invalid-feedback"></div>' +
            /* What the rules did to this row, or that the operator overrode
               them. Both stay hidden while there are no rules. */
            '<div class="small mt-1 pg-pb-v-formula' +
                ((priced && priced.applied) ? '' : ' d-none') +
                ((priced && priced.clamped) ? ' fg-danger' : ' fg-secondary') + '"' +
                ((priced && priced.clamped) ? ' title="' + esc(label('price_rule_clamped')) + '"' : '') + '>' +
                esc(priced ? priced.formula : '') + '</div>' +
            '<div class="small mt-1 align-items-center gap-1 pg-pb-v-manual' + ((activeRules && manual) ? ' d-inline-flex' : ' d-none') + '">' +
                '<span class="badge rounded-pill badge-subtle theme-secondary border">' + esc(label('Typed by hand')) + '</span>' +
                '<button type="button" class="btn btn-sm btn-link p-0 pg-pb-v-price-reset"' +
                ' title="' + esc(label('Back to the rule')) + '" aria-label="' + esc(label('Back to the rule')) + '">' +
                '<i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></button>' +
            '</div>' +
            '</td>' +

            '<td class="align-middle">' +
            cellLabel(label('Inventory Quantity')) +
            '<input type="number" min="0" class="form-control form-control-sm pg-pb-v-stock" value="' + esc(stock) + '"' + cellName('Inventory Quantity', combo) + ' />' +
            '</td>' +

            '<td class="align-middle">' +
            cellLabel(label('Images')) +
            '<div class="pg-pb-strip">' + chips + imageAddChip(comboLabel(combo)) + '</div>' +
            '</td>' +

            '</tr>' +

            advancedRow(index, defaults, key);
    }

    function currentDefaults() {
        return {
            baseSku:       $('#name').val(),
            price:         matrixPrice($('#price').val()),
            stock:         $('#inventory_quantity').val() || '',
            /* The advanced panel starts from the product-wide schedule, so a
               variant the operator never opens matches what the main form says. */
            payments:      $('#number_of_payments').val() || '',
            start:         $('#start').val() || '0',
            periodOptions: $('#payment_period').html() || ''
        };
    }

    /* The template boxes are free text, so the operator has to know which
       tokens exist right now. Listing them removes the guessing, and their
       absence answers the other half of the question: an attribute with no
       ticked options is not part of any combination, so its token cannot be
       substituted and will not appear here. */
    /* Identifier fields move between the shared card and the variant rows. */
    function setIdentifierScope(perVariant) {

        $('#pg_pb_gtin_field').toggleClass('d-none', perVariant);
        $('#pg_pb_gtin_moved').toggleClass('d-none', !perVariant);

        /* Cleared on the way out so a code typed before the attributes were
           picked cannot be written to all nine variants. */
        if (perVariant) {
            $('#gtin').val('');
            $('#pg_pb_barcode').val('');
        }

        $('#pg_pb_barcode_field').toggleClass('d-none', perVariant);
        $('#pg_pb_barcode_moved').toggleClass('d-none', !perVariant);

        $('#pg_pb_barcode_auto_help').text(perVariant
            ? label('A code is generated for every variant left blank.')
            : label('A code is generated for any product left blank.'));
    }

    function refreshTokenHints(dimensions) {

        var html = '';

        for (var i = 0; i < dimensions.length; i++) {
            var name = dimensions[i][0].attr_name;
            html += '<button type="button" class="btn btn-sm btn-outline theme-secondary py-0 pg-pb-token" ' +
                'data-pg-pb-token="' + esc(name) + '">{' + esc(name) + '}</button>';
        }

        $('.pg-pb-tokens').html(html);
    }

    /* Insert a token at the caret rather than appending: templates are usually
       built by typing around the tokens. */
    $(document).on('click', '.pg-pb-token', function () {

        var $box   = $(this).closest('.pg-pb-tokens');
        var target = document.getElementById($box.attr('data-pg-pb-target'));

        if (!target) {
            return;
        }

        var token = '{' + $(this).attr('data-pg-pb-token') + '}';
        var start = (target.selectionStart !== null) ? target.selectionStart : target.value.length;
        var end   = (target.selectionEnd !== null) ? target.selectionEnd : target.value.length;

        target.value = target.value.slice(0, start) + token + target.value.slice(end);
        target.focus();
        target.setSelectionRange(start + token.length, start + token.length);

        $(target).trigger('input');
    });

    function renderMatrix() {

        /* Editing a product: there is nothing to combine. One option per
           attribute is enforced above, so the matrix would be a table with one
           row describing the product the operator is already looking at — and
           worse, the combination preview would offer to build a set out of it.
           Everything downstream still works because collectVariants() reads the
           chips, not this table. */
        if (cfg.singleOptionPerAttribute) {
            var combos = cartesian(selectedDimensions());
            setIdentifierScope(false);
            $('#pg_pb_matrix').empty();
            $('#pg_pb_matrix_wrapper').addClass('d-none');
            $('#pg_pb_combo_preview').addClass('d-none');
            updatePreview();
            return combos;
        }


        captureTypedValues();
        refreshAttributeCards();

        var dimensions = selectedDimensions();
        var combos     = cartesian(dimensions);

        refreshTokenHints(dimensions);

        updateSummary(combos.length);
        refreshComboPreview(combos);

        /* Before the rows: variantRow() prices from activeRules. */
        renderPriceRules(dimensions);
        activeRules = (combos.length > 1) ? collectPriceRules(dimensions) : null;
        refreshApplyPriceButton();

        /* The shared identifier fields only make sense while there is one
           product to identify. Hidden rather than disabled: a greyed box the
           operator can read but not use invites them to wonder what it is for,
           and the answer ("fill it in under each row instead") is what the
           replacement note says. */
        setIdentifierScope(combos.length > 1);

        if (combos.length < 2) {
            $('#pg_pb_matrix').empty();
            $('#pg_pb_matrix_wrapper').addClass('d-none');
            updatePreview();
            return combos;
        }

        var defaults = currentDefaults();
        var html     = '';

        for (var i = 0; i < combos.length; i++) {
            html += variantRow(i, combos[i], defaults);
        }

        $('#pg_pb_matrix').html(html);

        /* A code or name typed by hand stays marked so, or the next drawing
           would write the made one over it. */
        $('#pg_pb_matrix .pg-pb-variant').each(function () {
            $(this).data('touched', (typedValues[$(this).attr('data-combo-key')] || {}).touched === true);
        });
        initStrips();
        $('#pg_pb_variant_count').text(combos.length);
        $('#pg_pb_matrix_wrapper').removeClass('d-none');
        updatePreview();

        return combos;
    }


    /* ------------------------------------------------------------ preview */

    /* A sketch of the product, updated as it is typed, plus a list of what is
       still empty. The list is the part that earns its place: the screen is
       long enough that "did I fill in the short description" is a real
       question, and the answer used to require scrolling back.

       Nothing here is a validator. It says what is missing, it does not stop
       the save — a product with no short description is allowed, it just
       reads badly in the catalog. The one field the form actually requires
       carries its own required mark. */

    function previewSetLine($line, text) {

        if (text) {
            $line.text(text);
        } else {
            /* Back to the placeholder bar rather than empty: a collapsed line
               makes the card jump around as fields are filled in. */
            $line.html('<div class="pg-pb-wf-bar"></div>');
        }
    }

    function previewSetImage($box, src) {

        $box.css('background-image', src ? 'url("' + src.replace(/"/g, '%22') + '")' : '')
            .toggleClass('has-image', !!src);
    }

    /* Read a typed amount without assuming which separator is the decimal one.
       The twin of pg_pb_price_to_cents() in product_builder.php — same rule,
       and it has to stay the same rule: the preview and the stored price
       disagreeing is worse than no preview.

       pg_typed_amount.js holds it: one mark with three digits behind it is
       read by the panel's own decimal mark (1.234), and never groups behind a
       0 (0.085).

         12,50    -> 12.5       1,223.00 -> 1223
         12.50    -> 12.5       1.223,00 -> 1223

       The first version of this did String(v).replace(',', '.'), which replaces
       only the first comma: "1,223.00" became "1.223.00", and parseFloat stops
       at the second dot and returns 1.223. */
    function priceToNumber(value) {

        /* The sign is dropped, as the save drops it. */
        var typed = window.pgTypedAmount(String(value === undefined || value === null ? '' : value)
            .replace(/[^0-9.,]/g, ''), cfg.moneySeparators);

        return (typed === null) ? NaN : typed;
    }

    /* Whether an amount has a third decimal, which no price keeps. */
    function tooFine(amount) {
        return Math.abs(amount * 100 - Math.round(amount * 100)) > 0.000001 * Math.max(1, Math.abs(amount));
    }

    /* An amount as a matrix row's price box shows it: two decimals, the
       panel's decimal mark, no grouping (1234,56 on a Turkish panel).
       A whole amount in a currency without decimals has none. priceToNumber()
       here and pg_pb_price_to_cents() on the save read it back as the same
       amount. */
    function typedPrice(amount) {

        var seps = cfg.moneySeparators || { decimal: '.', thousands: ',' };

        /* A third decimal is left for the save to refuse by name. */
        if (cfg.moneyDecimals === 3) {
            return amount.toFixed(3).replace('.', seps.decimal);
        }

        if (tooFine(amount)) {
            return String(amount).replace('.', seps.decimal);
        }

        return amount.toFixed(((cfg.moneyDecimals === 0) && (Math.round(amount * 100) % 100 === 0)) ? 0 : 2).replace('.', seps.decimal);
    }

    /* The product price as a matrix row starts with it: the price box groups
       thousands (1.234,56), a row does not. */
    function matrixPrice(value) {

        var number = priceToNumber(value);

        return isNaN(number) ? '0' : typedPrice(number);
    }

    /* Formatted the way prepare_amount() formats, because that is what the
       storefront and every other screen print, the currency symbol where the
       panel's language writes it.

       Not toLocaleString with the browser's language: with the separators
       the server hands over (pg_number_separators()), the same ones the
       catalog, the cart and the receipt write with — a preview that formats
       numbers its own way is telling the operator something untrue about
       their own shop. */
    function previewMoney(value) {

        var seps  = cfg.moneySeparators || { decimal: '.', thousands: ',' };
        var parts = moneyParts(Math.abs(value || 0));
        var whole = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, seps.thousands);

        return window.pgMoneyPlaced(cfg.moneySign, whole + (parts[1] ? seps.decimal + parts[1] : ''), $('<div>').html(symbol).text(), '', value < 0);
    }

    /* What a visitor is shown. One price with one product; with a matrix, the
       range — which is what the catalog prints for a variant set, so printing a
       single figure here would be a preview of something that never appears. */
    function previewPrice() {

        var $rows = $('#pg_pb_matrix .pg-pb-v-price');

        if ($rows.length > 1) {

            var values = [];

            $rows.each(function () {
                var n = priceToNumber($(this).val());
                if (!isNaN(n)) {
                    values.push(n);
                }
            });

            if (values.length) {
                var low  = Math.min.apply(null, values);
                var high = Math.max.apply(null, values);
                return (low === high) ? previewMoney(low) : previewMoney(low) + ' – ' + previewMoney(high);
            }
        }

        var single = priceToNumber($('#price').val());

        return isNaN(single) ? '' : previewMoney(single);
    }

    /* The address a visitor lands on, built the way the server builds it.
       The steps are prepare_catalog_item_address_name()'s: trim, transliterate
       with the server's own table of letters (cfg.asciiTable, from
       pg_address_ascii_table(), in its order: a pair of letters comes before
       the letters it is made of), every character outside A-Z a-z 0-9
       [ ] _ - to an underscore, runs of underscores to one, none at either
       end, cut at 245 characters, and 'item' when nothing is left. The duplicate number the server
       appends ("[1]") needs the database and is not shown.

       The source falls back the way the save does: the catalog name, then the
       short description, then the name. On Edit the save rebuilds the address
       only when the box changed, so a blank or unchanged box shows the stored
       address (cfg.storedAddress) as it is.

       The middle segment is an ellipsis on purpose. A product sits under
       whichever page the catalog is on, and that page is not chosen on this
       screen; printing a guess would be inventing a URL. */
    function previewAddress() {

        var typed  = $.trim($('#address_name').val() || '');
        var stored = cfg.storedAddress || '';

        if (stored && (typed === '' || typed === stored)) {
            return stored;
        }

        var raw = typed ||
                  $.trim($('#short_description').val() || '') ||
                  $.trim($('#name').val() || '');

        if (!raw) {
            return '';
        }

        var table = cfg.asciiTable || {};

        Object.keys(table).forEach(function (accented) {
            raw = raw.split(accented).join(table[accented]);
        });

        return raw
            .replace(/[^A-Za-z0-9\[\]_-]/g, '_')
            .replace(/_{2,}/g, '_')
            .replace(/^_+|_+$/g, '')
            .slice(0, 245)
            .replace(/_+$/, '') || 'item';
    }

    /* Rich text fields are CKEditor 4 instances, and CKEditor hides the original
       textarea and keeps its own document — reading textarea.value returns
       whatever was there when the editor was built, which on this screen is
       always empty. getData() is the only current value.

       Falls back to the textarea so the preview still works if the editor
       failed to load or has not finished starting up. */
    function richTextValue(id) {

        if (window.CKEDITOR && CKEDITOR.instances && CKEDITOR.instances[id]) {
            return CKEDITOR.instances[id].getData();
        }

        return $('#' + id).val() || '';
    }

    /* Tags out, entities decoded, runs of space collapsed. The wireframe shows
       what the text says, not how it is marked up. */
    function plainText(html) {

        return $.trim(
            $('<div>').html(String(html || '').replace(/<[^>]*>/g, ' ')).text()
                .replace(/\s+/g, ' '));
    }

    /* A catalog field as the text the page's title and meta description make of
       it, cut at a word before max characters (0: no limit). The same rule as
       pg_sw_item_text() in includes/fn/seo.php. */
    function pageText(html, max) {

        var text = String(html || '')
            .replace(/<(script|style)\b[^>]*>[\s\S]*?<\/\1\s*>/gi, ' ')
            .replace(/<\s*(br|\/p|\/div|\/li|\/h[1-6])\b[^>]*>/gi, ' ')
            .replace(/<\/?[a-z!][^>]*>/gi, '');

        /* A textarea decodes entities and builds no elements. */
        text = $.trim($('<textarea>').html(text).val().replace(/\s+/g, ' '));

        /* Whole characters: an emoji is two units of a JavaScript string. */
        var chars = text.match(/[\uD800-\uDBFF][\uDC00-\uDFFF]|[\s\S]/g) || [];

        if (!max || chars.length <= max) {
            return text;
        }

        var cut = chars.slice(0, max - 1);
        var space = cut.lastIndexOf(' ');

        if (chars[max - 1] !== ' ' && space >= max * 0.5) {
            cut = cut.slice(0, space);
        }

        return cut.join('').replace(/[ ,.;:-]+$/, '') + '\u2026';
    }

    function updateDetails() {

        var text = plainText(richTextValue('details'));

        if (text) {
            $('#pg_pb_wf_details').text(text);
        } else {
            $('#pg_pb_wf_details').html(
                '<div class="pg-pb-wf-bar"></div>' +
                '<div class="pg-pb-wf-bar"></div>' +
                '<div class="pg-pb-wf-bar"></div>');
        }
    }

    /* CKEditor does not raise input events on the page, so the preview has to
       subscribe to the editor itself. instanceReady fires per editor and this
       screen builds four of them, so the id is checked. */
    if (window.CKEDITOR) {
        CKEDITOR.on('instanceReady', function (event) {
            if (event.editor.name === 'details') {
                event.editor.on('change', updateDetails);
                /* blur as well: change does not fire for every route into the
                   document, source mode and paste among them. */
                event.editor.on('blur', updateDetails);
                updateDetails();
            }
            if (event.editor.name === 'full_description') {
                event.editor.on('change', updateSerp);
                event.editor.on('blur', updateSerp);
                updateSerp();
            }
        });
    }

    function updateSerp() {

        var host    = (cfg.siteUrl || '').replace(/\/+$/, '');
        var address = previewAddress();
        var title   = $.trim($('#title').val() || '');
        var desc    = $.trim($('#meta_description').val() || '');

        $('#pg_pb_wf_url').text(
            host + ' › …' + (address ? ' › ' + address : ''));

        /* With an empty field, what the product's page sends instead, as
           pg_sw_page_item() picks it: the product name, and the stock code
           only without one; for the description the start of the full
           description. Without that either the bar stays: the page then sends
           its own or the site's description, not known here. */
        previewSetLine($('#pg_pb_wf_title'), title
            || pageText($('#short_description').val())
            || $.trim($('#name').val() || ''));
        previewSetLine($('#pg_pb_wf_desc'), desc
            || pageText(richTextValue('full_description'), 160));
    }

    function updatePreview() {

        if (!$('#pg_pb_preview').length) {
            return;
        }

        var cover = $('#software_image_picker_container .item img').first().attr('src') || '';
        var name  = $.trim($('#name').val() || '');
        var short = $.trim($('#short_description').val() || '');
        var price = previewPrice();

        previewSetImage($('#pg_pb_wf_image'),  cover);
        previewSetImage($('#pg_pb_wf_image2'), cover);

        previewSetLine($('#pg_pb_wf_name'),   name);
        previewSetLine($('#pg_pb_wf_name2'),  name);
        previewSetLine($('#pg_pb_wf_short'),  short);
        previewSetLine($('#pg_pb_wf_short2'), short);
        previewSetLine($('#pg_pb_wf_price'),  price);
        previewSetLine($('#pg_pb_wf_price2'), price);

        /* One symbolic dropdown per attribute, which is what the product page
           actually shows: the visitor picks a size and a colour, they are not
           handed a list of every combination.

           The first version listed each combination as a chip. Sixteen variants
           produced sixteen chips on one nowrap line, which ran out of the panel
           and across the form — and it was describing a page that never looks
           like that. A quality of the product is chosen here and by no
           shopper. */
        var dimensions = $.grep(selectedDimensions(), function (options) {
            return !$('.pg-pb-attribute[data-attr-id="' + options[0].attr_id + '"]').is('[data-pg-no-choice]');
        });
        var picks      = '';
        var shown      = Math.min(dimensions.length, 3);
        var i;

        for (i = 0; i < shown; i++) {
            picks += '<div class="pg-pb-wf-select">' +
                '<span class="text-truncate">' + esc(dimensions[i][0].attr_title) + '</span>' +
                '<i class="bi bi-chevron-down"></i></div>';
        }

        if (dimensions.length > shown) {
            picks += '<div class="pg-pb-wf-select">+' + (dimensions.length - shown) + '</div>';
        }

        $('#pg_pb_wf_options').html(picks);

        /* Missing pieces, named in the order the form asks for them. */
        updateSerp();
        updateDetails();

        var todo = [];

        if (!cover) { todo.push(label('Cover image')); }
        if (!short) { todo.push(label('Product Name')); }
        if (!name)  { todo.push(label('Product ID / SKU')); }
        if (!price) { todo.push(label('Unit Price')); }
        if (!$.trim($('#title').val() || ''))            { todo.push(label('Web Browser Title')); }
        if (!$.trim($('#meta_description').val() || '')) { todo.push(label('Web Browser Description')); }

        if (todo.length) {
            $('#pg_pb_todo').html(
                '<div class="d-flex align-items-center gap-3 fg-secondary mb-1">' +
                '<i class="bi bi-list-check"></i><span class="fw-semibold">' + esc(label('Still empty')) + '</span></div>' +
                '<ul class="mb-0 ps-5">' +
                todo.map(function (item) { return '<li>' + esc(item) + '</li>'; }).join('') +
                '</ul>');
        } else {
            $('#pg_pb_todo').html(
                '<div class="d-flex align-items-center gap-3 fg-success">' +
                '<i class="bi bi-check-circle"></i><span>' + esc(label('Ready to create')) + '</span></div>');
        }
    }

    /* Covers the matrix inputs too, which are rebuilt from scratch whenever the
       attribute selection changes. */
    $(document).on('input change',
        '#name, #short_description, #price, #title, #meta_description, #address_name, #pg_pb_matrix input',
        updatePreview);

    updatePreview();

    /* Open the panel of every switch that is already on.

       The server marks those panels with "show", but the collapse-switcher
       handler in backend.src.js syncs panels on ready and strips it — it only
       ever reacts to a change event, so a switch that starts on has its panel
       closed underneath it. Harmless when creating, where nothing starts on;
       on an edit screen it hides the settings of a feature the product is
       actually using.

       Registered here so it runs after that handler: ready callbacks fire in
       the order they were registered and backend.src.js loads first. */
    $(function () {

        $('#pg_pb_form .collapse-switcher').each(function () {

            if (!this.checked) {
                return;
            }

            var target = $(this).attr('data-bs-target') || ('#' + this.id + '_row');

            $(target).addClass('show');
        });
    });

    /* ----------------------------------------------------------- summary */

    /* The screen has to say plainly what the save button will do. A form that
       silently creates a catalog group is how an operator ends up with a
       catalog full of one-product groups they never asked for. */
    /* The line at the top of the preview panel. It used to be an alert box
       wrapped around the save button and was styled as one; now it is a note
       introducing the sketches, so only the icon and the wording change and the
       colour classes are gone. The group case keeps a colour, because creating
       nine products plus a group is the case worth noticing. */
    function updateSummary(comboCount) {

        var $box  = $('#pg_pb_summary');
        var $icon = $('#pg_pb_summary_icon');
        var $text = $('#pg_pb_summary_text');

        if (comboCount > 1) {
            $box.removeClass('fg-secondary').addClass('fg-emphasis-primary');
            $icon.attr('class', 'bi bi-diagram-3 mt-1');
            $text.text(label('group_summary').replace('{count}', comboCount));
            $('.pg-pb-group-only').removeClass('d-none');
            $('.pg-pb-single-only').addClass('d-none');
        } else {
            $box.removeClass('fg-emphasis-primary').addClass('fg-secondary');
            $icon.attr('class', 'bi bi-box mt-1');
            $text.text(label('single_summary'));
            $('.pg-pb-group-only').addClass('d-none');
            $('.pg-pb-single-only').removeClass('d-none');
        }
    }

    /* ------------------------------------------------------- interactions */

    /* Editing a product: one option per attribute.

       A product is a single variant. Ticking a second size on it does not make
       a bigger product, it describes something that would have to be two
       products — which is what the variant set screen is for. Enforced by
       clearing the rest of the row rather than by disabling them, so the
       operator can change their mind in one click; ticking the same chip again
       still clears it, which radio buttons would not allow. */
    if (cfg.singleOptionPerAttribute) {

        $(document).on('change', '.pg-pb-option', function () {

            if (!this.checked) {
                return;
            }

            $(this).closest('.pg-pb-attribute')
                .find('.pg-pb-option:checked')
                .not(this)
                .prop('checked', false);
        });
    }

    $(document).on('change', '.pg-pb-option', renderMatrix);
    $('#sku_template, #short_description_template').on('input', renderMatrix);

    /* The list of consequences only makes sense once there are days to grant.
       At zero none of it happens, and a list describing a thing that does not
       occur is worse than no list. */
    $('#membership_renewal').on('input', function () {

        var days = parseInt($(this).val(), 10);

        if (!days || days < 1) {
            $('#pg_pb_membership_effects').addClass('d-none');
            return;
        }

        $('#pg_pb_membership_summary').text(label('membership_summary').replace('{days}', days));
        $('#pg_pb_membership_quantity').text(daysForTwo(days));
        $('#pg_pb_membership_effects').removeClass('d-none');
    }).trigger('input');

    /* What a quantity gives, with the days in the box: two of the product.
       Quiet while access has no end. */
    function daysForTwo(days) {
        return label('days_for_two').replace('{days}', days).replace('{sum}', days * 2);
    }

    $('#private_days').on('input', function () {

        var days = parseInt($(this).val(), 10) || 0;

        $('#pg_pb_access_quantity').text((days > 0) ? daysForTwo(days) : '').toggleClass('d-none', days < 1);
    }).trigger('input');

    /* When access opens is asked of a product that sells some, or puts its
       buyer into a contact group; with the switch off the group's own box
       says that it does not wait. */
    $('#membership_renewal, #grant_private_access, #contact_group_id, #access_when_paid').on('input change', function () {

        var group = parseInt($('#contact_group_id').val(), 10) > 0;

        $('#access_when_paid').closest('.col-12').toggleClass('d-none',
            !(parseInt($('#membership_renewal').val(), 10) > 0) && !$('#grant_private_access').is(':checked') && !group);
        $('#pg_pb_group_before_payment').toggleClass('d-none', !group || $('#access_when_paid').is(':checked'));
    });

    /* The save button says where it goes. With a product form switched on the
       save cannot finish here — the fields are drawn on the next screen — so the
       button stops promising that it is the last step.

       The label the server rendered is the resting state, read once rather than
       assumed: the same screen is used to create and to edit, and hard-coding
       "Create" here overwrote "Save" on the edit screen the moment the page
       finished loading. */
    var createLabel = $.trim($('#pg_pb_create .pg-btn-label').text()) || label('Create');

    /* Only the switch being turned on changes where the save goes. A product
       that already has a form is not about to be sent to the field designer —
       its fields are drawn — so the button on that screen has no reason to stop
       saying "Save". Comparing against the state at load is what tells the two
       apart; reading the checkbox alone cannot, because on an edit screen it is
       already ticked before the operator touches anything. */
    var formWasOn    = $('#product_form').is(':checked');
    var continueText = (cfg.mode === 'edit') ? label('Save & Continue') : label('Create & Continue');

    $('#product_form').on('change', function () {
        $('#pg_pb_create .pg-btn-label').text(
            (this.checked && !formWasOn) ? continueText : createLabel);
    }).trigger('change');

    /* Turning the variants switch off has to actually clear the selection.
       Leaving the ticks in place behind a collapsed panel would mean a hidden
       control still decides whether a catalog group gets created — the operator
       switched variants off and would get a variant group anyway. */
    $('#pg_pb_has_variants').on('change', function () {
        if (!this.checked) {
            $('.pg-pb-option').prop('checked', false);
            renderMatrix();
        }
    });

    /* Turning recurring on or off changes what a variant row offers, so the
       matrix is rebuilt. Typed prices and SKUs survive — captureTypedValues()
       carries them across by combination. */
    $('#recurring').on('change', renderMatrix);

    /* Without days the access of a product that repeats ends with its
       subscription, that of any other never does. */
    function renderAccessHelp() {
        $('#private_days_help').text(label(recurringIsOn() ? 'access_no_days_recurring' : 'access_no_days'));
    }

    $('#recurring').on('change', renderAccessHelp);
    renderAccessHelp();

    $(document).on('click', '.pg-pb-attr-toggle-all', function () {

        /* Not rendered while editing, but a stale page or a browser extension
           can still fire it, and one click would tick every size at once. */
        if (cfg.singleOptionPerAttribute) {
            return;
        }

        var $card = $(this).closest('.pg-pb-attribute');
        var all   = $card.find('.pg-pb-option').length === $card.find('.pg-pb-option:checked').length;
        $card.find('.pg-pb-option').prop('checked', !all);
        renderMatrix();
    });

    /* Once a SKU or description is edited by hand, stop overwriting it when the
       matrix regenerates. */
    $('#pg_pb_matrix').on('input', '.pg-pb-v-name, .pg-pb-v-short', function () {
        $(this).closest('.pg-pb-variant').data('touched', true);
    });

    /* Base SKU and description feed untouched variant rows. Rebuilding the
       whole matrix on every keystroke would blow away focus, so only the two
       derived fields are rewritten. */
    $('#name, #short_description').on('input', function () {

        var defaults = currentDefaults();

        $('#pg_pb_matrix .pg-pb-variant').each(function () {

            var $row = $(this);

            if ($row.data('touched') === true) {
                return;
            }

            $row.find('.pg-pb-v-name').val(fullSku(defaults.baseSku, $row.data('combo-suffix')));

            var combo = $row.data('combo');

            if (combo) {
                $row.find('.pg-pb-v-short').val(variantShortDescription(combo));
            }
        });
    });

    /* Delegated from document: these three buttons live inside the variant
       switch panel, which is markup this file does not own and may be
       re-rendered. A direct binding made at load survives nothing. */
    $(document).on('click', '#pg_pb_apply_price', function () {

        /* With rules the button recalculates; prices typed by hand are lost
           by that, so it asks first when there are any. */
        if (activeRules) {

            var manualCount = $('#pg_pb_matrix .pg-pb-variant[data-price-manual="1"]').length;

            var recalculate = function () {
                $('#pg_pb_matrix .pg-pb-variant').removeAttr('data-price-manual');
                refreshRulePrices();
            };

            if (!manualCount || (typeof window.pgConfirm !== 'function')) {
                recalculate();
                return;
            }

            window.pgConfirm({
                title:       label('Recalculate with Rules'),
                message:     label('price_rules_reset').replace('{count}', manualCount),
                confirmText: label('Continue'),
                cancelText:  label('Cancel'),
                variant:     'warning'
            }).then(function (ok) {
                if (ok) {
                    recalculate();
                }
            });

            return;
        }

        $('#pg_pb_matrix .pg-pb-v-price').val(matrixPrice($('#price').val()));
        $('#pg_pb_matrix .pg-pb-variant').removeAttr('data-price-manual data-price-auto');
        updatePreview();
    });

    $(document).on('click', '#pg_pb_apply_stock', function () {
        $('#pg_pb_matrix .pg-pb-v-stock').val($('#inventory_quantity').val() || '');
    });

    /* Copy the product's images onto every variant row.
       The server already falls back to these when a row has none, but a variant
       that shows the shared photo only because nothing was set is a different
       thing from one that owns it — and only the second survives editing a
       single variant later. */
    $(document).on('click', '#pg_pb_apply_images', function () {

        var images = mainImages();

        if (!images.length) {
            notifyError(label('no_images_to_apply'));
            return;
        }

        var rows  = 0;

        $('#pg_pb_matrix .pg-pb-strip').each(function () {
            drawStrip($(this), images);
            rows++;
        });

        /* Say it worked. Copying an image the operator is already looking at
           into rows they may have scrolled past otherwise looks like nothing
           happened. */
        if (rows && typeof window.pgToast === 'function') {
            window.pgToast({
                message: label('images_applied').replace('{count}', rows),
                variant: 'success'
            });
        }
    });

    /* Attribute ordering — the order these cards sit in is the order the
       variant picker renders on the product page. */

    /* A card taken out and put back loses the focus its button had: the
       button takes it again, so the next press moves the card on. */
    function keepMoveFocus($card, button) {
        if ($card[0].contains(button)) {
            button.focus();
        }
    }

    $(document).on('click', '.pg-pb-attr-up', function () {
        var $card = $(this).closest('.pg-pb-attribute');
        var $prev = $card.prev('.pg-pb-attribute');
        if ($prev.length) {
            $card.insertBefore($prev);
            keepMoveFocus($card, this);
            renderMatrix();
        }
    });

    $(document).on('click', '.pg-pb-attr-down', function () {
        var $card = $(this).closest('.pg-pb-attribute');
        var $next = $card.next('.pg-pb-attribute');
        if ($next.length) {
            $card.insertAfter($next);
            keepMoveFocus($card, this);
            renderMatrix();
        }
    });

    /* -------------------------------------------------------- gift card */

    /* The Taxable or the Shippable box of a product that becomes a gift card.
       A card is taxed when it is spent and goes by e-mail, so on a product not yet saved (creating) the switch
       takes the tick away, and gives back the one it took when it is switched
       off again. A box the person set while the card was on is theirs and is
       left alone from then on; a saved product's box never changes by itself.
       pg_new_product_defaults() is the same rule in PHP. */
    function pgGiftCardTax(creating) {

        var took = false;
        var own  = false;

        return {
            // The switch was turned: what the box is now.
            card: function (on, taxed) {
                if (!creating || own) {
                    return taxed;
                }
                if (on) {
                    took = took || taxed;
                    return false;
                }
                var back = took;
                took = false;
                return back || taxed;
            },
            // The person set the box.
            chosen: function (on) {
                own = own || on;
            }
        };
    }

    var $cardTaxNote = $('#pg_pb_giftcard_tax');

    /* The consequences only apply once the switch is on. Listing them beside a
       switch that is off would describe something that does not happen. */
    $('#gift_card').on('change', function () {
        $('#pg_pb_giftcard_effects').toggleClass('d-none', !this.checked);
        $cardTaxNote.toggleClass('d-none', !this.checked);
    }).trigger('change');

    /* "click", which the keyboard and the label raise too: a form the browser
       restores on Back raises "change" alone, and its box is already the one
       the person left. */
    if ($cardTaxNote.length) {
        $('#taxable, #shippable').each(function () {
            var $box = $(this);
            var rule = pgGiftCardTax($cardTaxNote.attr('data-pg-new') === '1');

            $('#gift_card').on('click', function () {
                var was = $box.prop('checked');
                var now = rule.card(this.checked, was);

                if (now !== was) {
                    $box.prop('checked', now).trigger('change');
                }
            });

            $box.on('click', function () {
                rule.chosen($('#gift_card').prop('checked'));
            });
        });
    }

    /* ^^code^^ and friends are replaced when the gift card is sent; the
       buttons come from pg_pb_gift_card_variable_buttons(). Clicking inserts
       at the caret, because these go inside a sentence rather than at the end
       of one. */
    $(document).on('click', '.pg-pb-giftvar', function () {

        var $box   = $(this).closest('[data-pg-pb-giftvar-target]');
        var target = document.getElementById($box.attr('data-pg-pb-giftvar-target'));

        if (!target) {
            return;
        }

        var token = '^^' + $(this).attr('data-pg-pb-giftvar') + '^^';
        var start = (target.selectionStart !== null) ? target.selectionStart : target.value.length;
        var end   = (target.selectionEnd !== null) ? target.selectionEnd : target.value.length;

        target.value = target.value.slice(0, start) + token + target.value.slice(end);
        target.focus();
        target.setSelectionRange(start + token.length, start + token.length);
    });

    /* ------------------------------------------- attributes and options */

    /* Creating an attribute or an option must not cost the operator the form
       they have half filled in, which is the whole reason these go through an
       endpoint instead of a link to add_product_attribute.php. */

    /* The card chips have nowhere to put an inline error message, so failures
       surface through the shared toast helper (backend.src.js). */
    function notifyError(message) {
        if (typeof window.pgToast === 'function') {
            window.pgToast({ message: message, variant: 'danger' });
        } else {
            window.alert(message);
        }
    }

    function postAction(payload) {

        return withToken(function () {
            payload.token = formToken();

            return $.post('product_attribute_action.php', payload, null, 'json');
        })
            .then(function (response) {
                if (response && !response.error && response.code === 'session') {
                    return $.Deferred().reject(response.message).promise();
                }
                if (response && response.error) {
                    return $.Deferred().reject(response.error).promise();
                }
                return response;
            }, function () {
                /* Network failure, or an HTML error page where JSON was
                   expected. Either way the operator needs a sentence, not a
                   silent no-op. */
                return $.Deferred().reject(label('request_failed')).promise();
            });
    }

    /* The option lists of product_several.js add theirs the same way. */
    window.pgProductAction = postAction;

    /* ---- inline "add option" on an attribute card */

    $(document).on('click', '.pg-pb-option-add-open', function () {
        var $wrap = $(this).closest('.pg-pb-option-add');
        $(this).addClass('d-none');
        $wrap.find('.pg-pb-option-add-form').removeClass('d-none').find('.pg-pb-option-add-input').val('').trigger('focus');
    });

    /* The small form's fields and buttons go out of sight, so the "+" that
       opened it takes the focus. Not when the operator has moved on while an
       option was being saved. */
    function closeOptionAdd($wrap) {

        /* The number box stays open, empty for the next one. */
        if ($wrap.is('[data-pg-number]')) {
            $wrap.find('.pg-pb-option-add-input').val('').removeClass('is-invalid').trigger('focus');
            return;
        }

        var active = document.activeElement;
        var mine = !active || active === document.body || $wrap[0].contains(active);

        $wrap.find('.pg-pb-option-add-form').addClass('d-none');
        $wrap.find('.pg-pb-option-add-open').removeClass('d-none');

        if (mine) {
            $wrap.find('.pg-pb-option-add-open').trigger('focus');
        }
    }

    $(document).on('click', '.pg-pb-option-add-cancel', function () {
        closeOptionAdd($(this).closest('.pg-pb-option-add'));
    });

    $(document).on('keydown', '.pg-pb-option-add-input', function (event) {
        if (event.key === 'Enter') {
            /* Enter inside the product form would submit the product form. */
            event.preventDefault();
            $(this).closest('.pg-pb-option-add').find('.pg-pb-option-add-save').trigger('click');
        } else if (event.key === 'Escape') {
            closeOptionAdd($(this).closest('.pg-pb-option-add'));
        }
    });

    $(document).on('click', '.pg-pb-option-add-save', function () {

        var $button = $(this);
        var $wrap   = $button.closest('.pg-pb-option-add');
        var $card   = $button.closest('.pg-pb-attribute');
        var $input  = $wrap.find('.pg-pb-option-add-input');
        var value   = $input.val().trim();

        if (!value) {
            $input.addClass('is-invalid').trigger('focus');
            return;
        }

        $button.prop('disabled', true);

        postAction({
            action:       'create_option',
            attribute_id: $card.data('attr-id'),
            label:        value
        }).done(function (option) {

            if (!option.found) {

                /* Insert before the add control so the "+" stays at the end. */
                if ($wrap.is('[data-pg-number]')) {
                    $card.find('.pg-pb-chiprow').append(option.html);
                } else {
                    $wrap.before(option.html);
                }

                /* The default-option select is a second list of the same options. */
                $card.find('.pg-pb-attr-default').append(
                    $('<option>').attr('value', option.id).text(option.text || option.label));
            }

            closeOptionAdd($wrap);

            /* Ticked as a hand would: on Edit Product it takes the place of
               the option the product had, and the variants are drawn again. */
            $card.find('.pg-pb-option').filter(function () {
                return this.value === String(option.id);
            }).prop('checked', true).trigger('change');

        }).fail(function (message) {
            $input.addClass('is-invalid');
            notifyError(message);
        }).always(function () {
            $button.prop('disabled', false);
        });
    });

    /* ---- "new attribute" modal */

    function optionRow() {
        return '<div class="input-group input-group-sm mb-3 pg-pb-attr-option">' +
            '<input type="text" class="form-control pg-pb-attr-option-label" maxlength="255" placeholder="' + esc(label('Option')) + '" />' +
            '<label class="input-group-text">' +
            '<input class="check mt-0 me-3 pg-pb-attr-option-novalue" type="checkbox" />' +
            '<span class="small">' + esc(label("'No Thanks' Option")) + '</span>' +
            '</label>' +
            '<button type="button" class="btn btn-outline theme-danger pg-pb-attr-option-remove" title="' + esc(label('Remove')) + '"><i class="bi bi-trash"></i></button>' +
            '</div>';
    }

    /* Each option row is named by its position ("Option 2"): the placeholder
       alone repeated the word of the attribute's own Label field. */
    function numberOptionRows() {
        $('#pg_pb_attr_options .pg-pb-attr-option-label').each(function (index) {
            $(this).attr('aria-label', label('option_n').replace('{n}', index + 1));
        });
    }

    function resetAttributeModal() {
        $('#pg_pb_attribute_modal_error').addClass('d-none').text('');
        $('#pg_pb_attr_name').val('').removeClass('is-invalid');
        $('#pg_pb_attr_label').val('');
        $('#pg_pb_attr_options').html(optionRow() + optionRow());
        numberOptionRows();
    }

    pgUI.dialog.on('#pg_pb_attribute_modal', 'show', resetAttributeModal);

    $('#pg_pb_attr_add_option').on('click', function () {
        $('#pg_pb_attr_options').append(optionRow());
        numberOptionRows();
        $('#pg_pb_attr_options .pg-pb-attr-option-label').last().trigger('focus');
    });

    $(document).on('click', '.pg-pb-attr-option-remove', function () {
        var $rows = $('#pg_pb_attr_options .pg-pb-attr-option');
        if ($rows.length > 1) {
            $(this).closest('.pg-pb-attr-option').remove();
            numberOptionRows();
        } else {
            $rows.find('.pg-pb-attr-option-label').val('');
        }
    });

    $('#pg_pb_attr_save').on('click', function () {

        var $button = $(this);
        var $error  = $('#pg_pb_attribute_modal_error');
        var $name   = $('#pg_pb_attr_name');

        $error.addClass('d-none').text('');

        if (!$name.val().trim()) {
            $name.addClass('is-invalid').trigger('focus');
            return;
        }

        /* Keys are written without "[]" on purpose. jQuery's $.param appends
           its own brackets for array values, so "option_label[]" would go out
           as option_label[][]= and arrive in PHP as an array of arrays. */
        var payload = {
            action:          'create_attribute',
            name:            $name.val().trim(),
            label:           $('#pg_pb_attr_label').val().trim(),
            option_label:    [],
            option_no_value: []
        };

        /* Parallel arrays: index N of the labels belongs to index N of the
           checkboxes, so blank rows are sent too and dropped server-side. */
        $('#pg_pb_attr_options .pg-pb-attr-option').each(function () {
            payload.option_label.push($(this).find('.pg-pb-attr-option-label').val());
            payload.option_no_value.push($(this).find('.pg-pb-attr-option-novalue').is(':checked') ? '1' : '');
        });

        $button.prop('disabled', true);

        postAction(payload).done(function (attribute) {

            $('#pg_pb_attributes').append(attribute.html);
            $('#pg_pb_attributes_empty').addClass('d-none');

            pgUI.dialog.hide('#pg_pb_attribute_modal');

            renderMatrix();

        }).fail(function (message) {
            $error.removeClass('d-none').text(message);
        }).always(function () {
            $button.prop('disabled', false);
        });
    });

    /* -------------------------------------------------------- validation */

    /* Mark the field, say why underneath it, and jump the nav to the section
       that holds it. A form this long can hide its own error offscreen. */
    function markInvalid($field, message) {

        $field.addClass('is-invalid');

        var $feedback = $field.siblings('.invalid-feedback');

        /* Under an input group, or a box with a sign in it, the sentence
           follows the group, out of reach of the rule that shows it, so it is
           shown by class. */
        if (!$feedback.length) {
            $feedback = $field.closest('.input-group, .form-adorn').siblings('.invalid-feedback').addClass('d-block');
        }

        if ($feedback.length && message) {
            $feedback.text(message);
        }
    }

    $(document).on('input change', '.is-invalid', function () {
        $(this).removeClass('is-invalid').closest('.input-group, .form-adorn').siblings('.invalid-feedback').removeClass('d-block');
    });

    /* Why a row's price cannot be stored, as a label key, '' when it can:
       the twin of pg_pb_variant_prices_problem() in product_builder.php. */
    function rowPriceProblem(value) {

        value = String(value === undefined || value === null ? '' : value).trim();

        if (value === '') {
            return '';
        }

        if (/^-/.test(value) && /[1-9]/.test(value)) {
            return 'price_negative';
        }

        if (!/[0-9]/.test(value) || /[0-9][^0-9.,\s]+[0-9]/.test(value)) {
            return 'price_not_number';
        }

        /* Marks that make no amount (1.2.3): pg_amount_typed_unreadable(). */
        var figure = value.replace(/[^0-9.,]/g, '');
        var marks  = figure.replace(/[0-9]/g, '');

        if ((marks !== '') && (marks.split(marks.slice(-1)).length > 2) &&
            (/\..*,|,.*\./.test(marks) || !/^\d{1,3}(?:[.,]\d{2,3})*[.,]\d{3}$/.test(figure))) {
            return 'price_not_number';
        }

        /* The save has a sentence of its own for a currency with none or
           three decimals. */
        if ((cfg.moneyDecimals !== 0) && (cfg.moneyDecimals !== 3) && tooFine(priceToNumber(value))) {
            return 'price_too_fine';
        }

        return (Math.round(priceToNumber(value) * 100) > 2147483647) ? 'price_too_large' : '';
    }

    /* The sentence of rowPriceProblem() for a price as it was read. */
    function priceProblemText(problem, value) {
        return label(problem).replace('{price}', typedPrice(priceToNumber(value)));
    }

    /* Whether a bundle discount can be stored: the twin of
       pg_pb_bundle_discount_problem() in product_builder.php. */
    function discountReadable(value) {

        value = String(value === undefined || value === null ? '' : value).trim();

        if (value === '') {
            return true;
        }

        value = value.replace(/^\s*%|%\s*$/, '').trim().replace(/,/g, '.');

        return /^\+?([0-9]+\.?[0-9]*|\.[0-9]+)$/.test(value) && (parseFloat(value) <= 100);
    }

    /* Stop a save at a field, so the operator is told beside it rather than
       on the server's error page. */
    function stopSubmit(event, $field, message) {

        event.preventDefault();
        markInvalid($field, message);
        $field[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        $field.trigger('focus');
        return false;
    }

    /* ---------------------------------------------------------- serialise */

    function collectVariants() {

        var combos = cartesian(selectedDimensions());

        /* No attributes ticked: nothing to describe, the main fields are the
           whole product. */
        if (!combos.length) {
            return [];
        }

        /* Exactly one combination: still a single product, but the attribute
           pair has to reach the server so the product records what it is. */
        if (combos.length === 1) {
            return [{
                name:               $('#name').val(),
                short_description:  $('#short_description').val(),
                price:              $('#price').val() || '0',
                inventory:          $('#inventory').is(':checked') ? '1' : '',
                inventory_quantity: $('#inventory_quantity').val() || '',
                /* One combination is still one product, so the identifiers come
                   from the main form — the matrix panel is not shown for it. */
                gtin:               $('#gtin').val() || '',
                barcode:            $('#pg_pb_barcode').val() || '',
                images:             [],
                attributes:         combos[0].map(function (part) {
                    return { attribute_id: part.attr_id, option_id: part.option_id };
                })
            }];
        }

        var trackInventory = $('#inventory').is(':checked') ? '1' : '';
        var variants       = [];

        $('#pg_pb_matrix .pg-pb-variant').each(function () {

            var $row   = $(this);
            var images = [];

            $row.find('.pg-pb-chip-input').each(function () {
                images.push($(this).val());
            });

            var variant = {
                name:               $row.find('.pg-pb-v-name').val(),
                short_description:  $row.find('.pg-pb-v-short').val(),
                price:              $row.find('.pg-pb-v-price').val(),
                inventory:          trackInventory,
                inventory_quantity: $row.find('.pg-pb-v-stock').val(),
                gtin:               advField($row, '.pg-pb-v-gtin'),
                barcode:            advField($row, '.pg-pb-v-barcode'),
                images:             images,
                attributes:         $row.data('attributes') || [],
                /* The server prices every other row from the rules again. */
                price_manual:       ($row.attr('data-price-manual') === '1') ? '1' : ''
            };

            /* The advanced row is a sibling <tr>, not a descendant, so it is
               found by index rather than through the row. Sent only while
               recurring is on; otherwise the server keeps the product-wide
               values and nothing here can quietly override them. */
            if (recurringIsOn()) {

                var $advanced = $('#pg_pb_matrix .pg-pb-adv-row[data-pg-pb-adv="' + $row.attr('data-pg-pb-adv') + '"]');

                if ($advanced.length) {
                    variant.recurring = {
                        recurring_schedule_editable_by_customer: $advanced.find('.pg-pb-v-editable').is(':checked') ? '1' : '',
                        number_of_payments: $advanced.find('.pg-pb-v-payments').val(),
                        payment_period:     $advanced.find('.pg-pb-v-period').val()
                    };

                    if ($advanced.find('.pg-pb-v-start').length) {
                        variant.recurring.start = $advanced.find('.pg-pb-v-start').val();
                    }
                }
            }

            variants.push(variant);
        });

        return variants;
    }

    function collectAttributeMeta() {

        var meta = [];

        $('.pg-pb-attribute').each(function () {

            var $card = $(this);

            if (!$card.find('.pg-pb-option:checked').length) {
                return;
            }

            meta.push({
                id:                String($card.data('attr-id')),
                default_option_id: $card.find('.pg-pb-attr-default').val() || ''
            });
        });

        return meta;
    }

    /* ------------------------------------------- back after a refusal */

    /* A save the server refuses ends on an error page, and Back loads this
       screen again. The browser gives the text boxes their values, but not
       the option ticks (autocomplete="off") nor anything drawn by script (the
       variant rows, the pictures chosen, the products added to the bundle),
       so the submit writes those into #pg_pb_kept, a hidden textarea the browser
       gives back with the rest. On a screen opened anew the field is empty. */
    function keptState() {

        captureTypedValues();

        var recurring = {};

        if (recurringIsOn()) {
            $('#pg_pb_matrix .pg-pb-variant').each(function () {
                var $row = $(this);
                var $adv = $('#pg_pb_matrix .pg-pb-adv-row[data-pg-pb-adv="' + $row.attr('data-pg-pb-adv') + '"]');

                recurring[$row.data('combo-key')] = {
                    editable: $adv.find('.pg-pb-v-editable').is(':checked'),
                    payments: $adv.find('.pg-pb-v-payments').val(),
                    period:   $adv.find('.pg-pb-v-period').val(),
                    start:    $adv.find('.pg-pb-v-start').val()
                };
            });
        }

        return {
            cards: $('.pg-pb-attribute').map(function () {
                return {
                    id:       String($(this).data('attr-id')),
                    fallback: $(this).find('.pg-pb-attr-default').val() || '',
                    options:  $(this).find('.pg-pb-option:checked').map(function () { return this.value; }).get()
                };
            }).get(),
            rules:     priceRuleState,
            rows:      typedValues,
            recurring: recurring,
            pictures:  keptPictures(),
            bundle:    window.pgBundleCard ? window.pgBundleCard.rows() : [],
            views:     window.pgViewPictures ? window.pgViewPictures.values() : {}
        };
    }

    /* The Pictures card's tiles in their order. A tile still uploading has
       no input yet and is left out. */
    function keptPictures() {

        return $('#software_image_picker_container').children('.item').has('input[name="selected_images[]"]').map(function () {

            var $item = $(this);

            return {
                value: tileStoredName($item),
                src:   $item.find('.pg-pic-img').attr('data-pg-full') || '',
                small: $item.find('.pg-pic-mark-warn').length > 0,
                alt:   $item.attr('data-pg-alt'),
                facts: {
                    id:        $item.attr('data-pg-id'),
                    folder:    $item.attr('data-pg-folder'),
                    width:     $item.attr('data-pg-w'),
                    height:    $item.attr('data-pg-h'),
                    size:      $item.attr('data-pg-bytes'),
                    type:      $item.attr('data-pg-type'),
                    optimized: $item.attr('data-pg-opt'),
                    edit:      $item.attr('data-pg-edit') === '1'
                }
            };
        }).get();
    }

    /* The kept state as the hidden field holds it, null when there is none
       or it cannot be read. */
    function readKept(text) {

        var kept = null;

        try {
            kept = JSON.parse(text || 'null');
        } catch (e) {}

        return (kept && Array.isArray(kept.cards) && kept.rules && kept.rows && kept.recurring
            && Array.isArray(kept.pictures) && Array.isArray(kept.bundle)) ? kept : null;
    }

    /* Before the matrix is drawn again: the cards in their order, the
       ticks, and what renderMatrix() draws the rules and the rows from. */
    function takeKept(kept) {

        /* From the last to the first, each put at the top: a card made in
           the meantime stays below them. */
        $.each(kept.cards.slice().reverse(), function (i, card) {

            var $card = $('.pg-pb-attribute').filter(function () {
                return String($(this).data('attr-id')) === card.id;
            });

            $card.prependTo('#pg_pb_attributes');

            $card.find('.pg-pb-option').each(function () {
                this.checked = card.options.indexOf(this.value) !== -1;
            });

            /* The browser fills nameless selects by their place in the page,
               which the order of the cards changes. */
            $card.find('.pg-pb-attr-default option').each(function () {
                this.selected = this.value === card.fallback;
            });
        });

        priceRuleState = kept.rules;
        typedValues    = kept.rows;
    }

    /* The pictures as they stood: the server draws the saved ones, so one
       taken off before the save goes again and one chosen since is drawn. */
    function takeKeptPictures(pictures) {

        var $container = $('#software_image_picker_container');
        var $drawn = $container.children('.item').detach();

        $.each(pictures, function (i, picture) {

            var $tile = $drawn.filter(function () {
                return tileStoredName($(this)) === picture.value;
            }).first();

            $tile = $tile.length ? $tile
                : $(window.pgPicsTile(picture.src, 'selected_images[]', picture.value, picture.value, picture.facts));
            $container.append($tile);

            if (typeof picture.alt === 'string') {
                setAlt($tile, picture.alt);
            }

            if (picture.small) {
                markSmall(picture.value);
            }
        });

        refreshCoverBadge();
    }

    /* After it: the recurring boxes, which a render starts from the main
       form. */
    function takeKeptRecurring(kept) {

        $('#pg_pb_matrix .pg-pb-variant').each(function () {

            var $row  = $(this);
            var saved = kept.recurring[$row.data('combo-key')];

            if (!saved) {
                return;
            }

            var $adv = $('#pg_pb_matrix .pg-pb-adv-row[data-pg-pb-adv="' + $row.attr('data-pg-pb-adv') + '"]');

            $adv.find('.pg-pb-v-editable').prop('checked', saved.editable);
            $adv.find('.pg-pb-v-payments').val(saved.payments);
            $adv.find('.pg-pb-v-period').val(saved.period);
            $adv.find('.pg-pb-v-start').val(saved.start);
        });
    }

    /* ------------------------------------------ filled by an assistant */

    /* The variants and the pictures for pg_assistant_fill.js, which are no
       plain fields. Drawn by the functions above, as a hand would; nothing is
       saved, and an attribute or option the shop does not have is not made,
       since that is stored at once. */

    /* The most combinations a fill draws: WS_AI_FILL_VARIANTS. */
    var FILL_COMBINATIONS = 250;

    function fillCards() {

        return $('.pg-pb-attribute').map(function () {

            var $card = $(this);

            return {
                $card:   $card,
                name:    String($card.attr('data-attr-name')),
                options: $card.find('.pg-pb-option').map(function () {
                    return { id: this.value, label: String($(this).attr('data-label')), box: this };
                }).get()
            };
        }).get();
    }

    /* The one of a list with this name, null for none or for two. */
    function fillNamed(list, field, name) {

        var found = $.grep(list, function (one) {
            return normalizeToken(one[field]) === normalizeToken(name);
        });

        return (found.length === 1) ? found[0] : null;
    }

    function fillTicked(card) {
        return $.grep(card.options, function (option) { return option.box.checked; });
    }

    /* A row's values as the boxes take them, '' when they do. */
    function fillRowProblem(values) {

        var code = values.barcode;

        if ((values.price !== undefined) && (values.price === '' || rowPriceProblem(values.price) !== '')) {
            return 'value';
        }

        if ((values.stock !== undefined) && !/^[0-9]{0,9}$/.test(values.stock)) {
            return 'value';
        }

        if ((values.sku === '') || ((values.sku || '').length > 100) || ((values.name || '').length > 100)) {
            return 'value';
        }

        return (code && ((code.length > (barcodeFormat.length || 100)) ||
            (barcodeFormat.length && (code.length !== barcodeFormat.length)) ||
            (barcodeFormat.digits_only && !/^[0-9]+$/.test(code)) ||
            (barcodeFormat.pattern && !new RegExp('^(?:' + barcodeFormat.pattern + ')$').test(code)))) ? 'value' : '';
    }

    /* What a wanted value comes to on the cards as they stand: the options
       to tick by card, the rows by the options they name. Changes nothing. */
    function fillPlan(wanted) {

        var cards = fillCards();
        var plan  = { why: '', cards: cards, named: [], ticks: cards.map(fillTicked), rows: [] };
        var total = 1;

        $.each(wanted.axes || [], function (i, axis) {

            var card = fillNamed(cards, 'name', axis.name);
            var picks = card ? $.map(axis.options, function (name) {
                return fillNamed(card.options, 'label', name) || false;
            }) : [false];

            if (picks.indexOf(false) !== -1) {
                plan.why = 'option';
                return false;
            }

            plan.named.push(card);
            plan.ticks[cards.indexOf(card)] = $.grep(card.options, function (option) { return picks.indexOf(option) !== -1; });
        });

        $.each(plan.ticks, function (i, options) {
            total *= Math.max(1, options.length);
            if (cfg.singleOptionPerAttribute && (options.length > 1)) {
                plan.why = plan.why || 'value';
            }
        });

        if (total > FILL_COMBINATIONS) {
            plan.why = plan.why || 'value';
        }

        $.each(wanted.rows || [], function (i, row) {

            var ids     = [];
            var covered = 1;

            $.each(row.options, function (j, one) {

                var at = $.map(cards, function (card, index) {
                    var option = (!one.axis || normalizeToken(card.name) === normalizeToken(one.axis))
                        ? fillNamed(plan.ticks[index], 'label', one.option) : null;
                    return option ? option.id : null;
                });

                ids.push(at.length === 1 ? at[0] : null);
            });

            $.each(plan.ticks, function (j, options) {
                if (options.length && !$.grep(options, function (option) { return ids.indexOf(option.id) !== -1; }).length) {
                    covered *= options.length;
                }
            });

            /* A code, name or barcode is one variant's own. */
            if ((total < 2) || (ids.indexOf(null) !== -1) || fillRowProblem(row.values) ||
                ((covered > 1) && (row.values.sku !== undefined || row.values.name !== undefined || row.values.barcode || row.values.gtin))) {
                plan.why = plan.why || 'value';
            }

            plan.rows.push({ ids: ids, values: row.values });
        });

        return plan;
    }

    /* Each drawn row with the values the plan gives it, a later one over an
       earlier. */
    function fillEachRow(plan, run) {

        $('#pg_pb_matrix .pg-pb-variant').each(function () {

            var $row   = $(this);
            var own    = String($row.attr('data-combo-key')).split('|');
            var values = {};

            $.each(plan.rows, function (i, row) {
                if (!$.grep(row.ids, function (id) { return own.indexOf(id) === -1; }).length) {
                    $.extend(values, row.values);
                }
            });

            run($row, values);
        });
    }

    function fillBoxes($row) {

        var $adv = $('#pg_pb_matrix .pg-pb-adv-row[data-pg-pb-adv="' + $row.attr('data-pg-pb-adv') + '"]');

        return {
            sku:     $row.find('.pg-pb-v-name'),
            name:    $row.find('.pg-pb-v-short'),
            price:   $row.find('.pg-pb-v-price'),
            stock:   $row.find('.pg-pb-v-stock'),
            gtin:    $adv.find('.pg-pb-v-gtin'),
            barcode: $adv.find('.pg-pb-v-barcode')
        };
    }

    function fillState() {

        var kept = keptState();

        return JSON.parse(JSON.stringify({
            on:        $('#pg_pb_has_variants').is(':checked'),
            cards:     kept.cards,
            rules:     kept.rules,
            rows:      kept.rows,
            recurring: kept.recurring,
            axes:      $.map(fillCards(), function (card) {
                var on = fillTicked(card);
                return on.length ? { name: card.name, options: $.map(on, function (option) { return option.label; }) } : null;
            }),
            drawn:     $('#pg_pb_matrix .pg-pb-variant').map(function () {
                return { key: $(this).attr('data-combo-key'), label: comboLabel($(this).data('combo') || []) };
            }).get()
        }));
    }

    function fillSwitch(on) {

        var $switch = $('#pg_pb_has_variants');

        if ($switch.is(':checked') !== on) {
            $switch.prop('checked', on).trigger('change');
        }
    }

    window.pgProductFill = {

        single: !!cfg.singleOptionPerAttribute,

        /* The attributes with all their options: [[name, [label]]]. */
        axes: function () {
            return fillCards().map(function (card) {
                return [card.name, card.options.map(function (option) { return option.label; })];
            });
        },

        state: fillState,

        /* '' when the value stands on the screen, else why not and nothing
           is changed. */
        put: function (wanted) {

            var plan = fillPlan(wanted);

            if (plan.why) {
                return plan.why;
            }

            var recurring = keptState();
            var ticked    = $.grep(plan.ticks, function (options) { return options.length; }).length;

            if (ticked) {
                fillSwitch(true);
            }

            /* The order the axes were given in, only before rows stand: it
               is part of what a typed row is known by. */
            if (!$('#pg_pb_matrix .pg-pb-variant').length) {
                $.each(plan.named.slice().reverse(), function (i, card) {
                    card.$card.prependTo('#pg_pb_attributes');
                });
            }

            $.each(plan.cards, function (i, card) {
                $.each(card.options, function (j, option) {
                    option.box.checked = plan.ticks[i].indexOf(option) !== -1;
                });
            });

            renderMatrix();
            takeKeptRecurring(recurring);

            fillEachRow(plan, function ($row, values) {

                $.each(fillBoxes($row), function (part, $box) {
                    if ((values[part] !== undefined) && ($box.val() !== values[part])) {
                        $box.val(values[part]).trigger('input');
                    }
                });

                if (values.pictures) {
                    drawStrip($row.find('.pg-pb-strip'), values.pictures);
                }
            });

            updatePreview();

            return '';
        },

        /* Does a value put here still stand; other fields may have moved the
           rows it does not name. */
        holds: function (wanted) {

            var plan = fillPlan(wanted);
            var ok   = !plan.why;

            $.each(plan.cards, function (i, card) {
                ok = ok && !$.grep(card.options, function (option) {
                    return option.box.checked !== (plan.ticks[i].indexOf(option) !== -1);
                }).length;
            });

            fillEachRow(plan, function ($row, values) {
                $.each(fillBoxes($row), function (part, $box) {
                    ok = ok && ((values[part] === undefined) || ($box.val() === values[part]));
                });
                ok = ok && (!values.pictures || (stripImages($row.find('.pg-pb-strip')).join('\n') === values.pictures.join('\n')));
            });

            return ok;
        },

        /* A state() put back whole. The drawn rows go first, or drawing would
           read their values into the old ones. */
        back: function (state) {

            var kept = JSON.parse(JSON.stringify(state));

            fillSwitch(kept.on);
            $('#pg_pb_matrix').empty();
            takeKept(kept);
            renderMatrix();
            takeKeptRecurring(kept);
        },

        /* An amount as a row's price box holds it. */
        price: typedPrice,

        pictures: keptPictures,

        /* The tiles, cover first: pictures() entries, or a name with the
           file's facts for a picture not there yet. */
        putPictures: function (list) {

            footReset();
            takeKeptPictures(list.map(function (picture) {
                return picture.src ? picture : { value: picture.value, src: imagePath(picture.value), small: false, facts: picture.facts };
            }));
        }
    };

    /* ------------------------------------------------- unsaved changes */

    /* A rich text field's own editor says whether it changed (CKEditor's
       checkDirty()); its textarea is written back only on submit, so it is
       left out of pbState(). */
    function pbRichEditor(id) {

        if (!id) {
            return null;
        }

        if (window.CKEDITOR && CKEDITOR.instances && CKEDITOR.instances[id]) {
            return { dirty: function () { return CKEDITOR.instances[id].checkDirty(); } };
        }

        return null;
    }

    /* Everything the save would send that lives in the page: the fields
       (uploaded photos are hidden inputs), the variant rows and the
       attribute choices held in the script. */
    function pbState() {

        return {
            fields: $form.serializeArray(),
            script: JSON.stringify([collectVariants(), collectAttributeMeta()])
        };
    }

    /* The fields compared without the rich text ones, filtered on both sides
       when compared: a rich text editor may arrive after the snapshot. */
    function pbFields(fields) {

        return JSON.stringify($.grep(fields, function (field) {
            var element = $form[0].elements[field.name];
            return !(element && element.tagName === 'TEXTAREA' && pbRichEditor(element.id));
        }));
    }

    function pbChanged(snapshot) {

        var now = pbState();

        return (now.script !== snapshot.script) || (pbFields(now.fields) !== pbFields(snapshot.fields));
    }

    function pbRichDirty() {

        var dirty = false;

        $form.find('textarea').each(function () {
            var editor = pbRichEditor(this.id);

            if (editor && editor.dirty()) {
                dirty = true;
                return false;
            }
        });

        return dirty;
    }

    $form.on('submit', function (event) {

        var $name = $('#name');

        /* A group with a blank name has nothing to show in the catalog, and a
           product with a blank SKU cannot be told apart in the order table. */
        if (!$name.val().trim()) {
            event.preventDefault();
            markInvalid($name, label('required_sku'));

            var section = document.getElementById('pg_pb_sec_basic');
            if (section) {
                section.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }

            $name.trigger('focus');
            return false;
        }

        /* A blank SKU on a variant row would be dropped server-side without
           saying so, which reads as "it lost my row". */
        var blankRow = null;

        $('#pg_pb_matrix .pg-pb-v-name').each(function () {
            if (!$(this).val().trim()) {
                blankRow = $(this);
                return false;
            }
        });

        if (blankRow) {
            event.preventDefault();
            markInvalid(blankRow, label('required_sku'));
            blankRow[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
            blankRow.trigger('focus');
            return false;
        }

        var priceProblem = '';
        var $badPrice    = $('#pg_pb_matrix .pg-pb-v-price').filter(function () {
            priceProblem = priceProblem || rowPriceProblem($(this).val());
            return rowPriceProblem($(this).val()) !== '';
        }).first();

        if ($badPrice.length) {
            return stopSubmit(event, $badPrice, priceProblemText(priceProblem, $badPrice.val()));
        }

        if (rowPriceProblem($('#price').val()) === 'price_too_fine') {
            return stopSubmit(event, $('#price'), priceProblemText('price_too_fine', $('#price').val()));
        }

        /* The discount counts only while the bundle is on and its price is
           the sum of its products; the box is hidden otherwise. */
        var $discount = $('#bundle_discount');

        if ($discount.length && $('#bundle').prop('checked') && ($('#bundle_pricing').val() === 'sum') &&
            !discountReadable($discount.val())) {
            return stopSubmit(event, $discount, '');
        }

        /* A number typed and not used yet would be left out without a word. */
        var $number = $('[data-pg-number] .pg-pb-option-add-input:visible').filter(function () {
            return this.value.trim() !== '';
        }).first();

        if ($number.length) {
            return stopSubmit(event, $number, label('number_not_used'));
        }

        $('#variants_json').val(JSON.stringify(collectVariants()));
        /* Says the ticks above were read: an empty list then means "no
           attribute", which the edit save writes, rather than a post that
           never went through this handler. */
        $('#pg_pb_attributes_posted').val('1');
        $('#attributes_meta_json').val(JSON.stringify(collectAttributeMeta()));

        /* Read again rather than taken from activeRules: a value typed a
           moment ago is in the state either way, and this is what the server
           will price with. Only a set has rules. */
        var submitDimensions = selectedDimensions();
        var submitRules      = (cartesian(submitDimensions).length > 1) ? collectPriceRules(submitDimensions) : null;

        $('#variant_price_rules').val(submitRules ? JSON.stringify(submitRules) : '');
        $('#pg_pb_kept').val(JSON.stringify(keptState()));

        return true;
    });

    /* ------------------------------------------------- price rule events */

    /* Bound after the generic ".is-invalid" handler above, which clears the
       mark on every input: delegated handlers run in the order they were
       bound, so this one gets the last word on whether a value is usable. */

    function priceRuleMode($el) {
        return priceRuleState.modes[String($el.closest('.pg-pb-pr-attr').data('attr-id'))] || '';
    }

    function markPriceRuleValue($input) {

        var optionId = String($input.closest('.pg-pb-pr-option').data('option-id'));
        var invalid  = priceRuleValue(priceRuleMode($input), priceRuleUnit(optionId), $input.val()) === false;

        $input.toggleClass('is-invalid', invalid)
            .attr('title', invalid ? label('price_rule_invalid') : '');
    }

    $(document).on('change', '.pg-pb-pr-mode', function () {

        priceRuleState.modes[String($(this).closest('.pg-pb-pr-attr').data('attr-id'))] = $(this).val();

        /* Redrawn: the boxes differ per mode, and "sets the price" has to be
           offered to, or withheld from, the other attributes. */
        renderPriceRules(selectedDimensions());
        refreshRulePrices();
    });

    /* Not redrawn on typing — that would take the caret away. */
    $(document).on('input', '.pg-pb-pr-value', function () {

        priceRuleState.values[String($(this).closest('.pg-pb-pr-option').data('option-id'))] = $(this).val();

        markPriceRuleValue($(this));
        refreshRulePrices();
    });

    $(document).on('change', '.pg-pb-pr-unit', function () {

        var $option = $(this).closest('.pg-pb-pr-option');

        priceRuleState.units[String($option.data('option-id'))] = $(this).val();

        markPriceRuleValue($option.find('.pg-pb-pr-value'));
        refreshRulePrices();
    });

    /* A price typed into a row is the operator's. */
    $('#pg_pb_matrix').on('input', '.pg-pb-v-price', function () {

        var $row = $(this).closest('.pg-pb-variant');

        $row.attr('data-price-manual', '1').removeAttr('data-price-auto');

        if (activeRules) {
            $row.find('.pg-pb-v-formula').addClass('d-none');
            $row.find('.pg-pb-v-manual').removeClass('d-none').addClass('d-inline-flex');
        }
    });

    $('#pg_pb_matrix').on('click', '.pg-pb-v-price-reset', function () {

        var $row = $(this).closest('.pg-pb-variant');

        $row.removeAttr('data-price-manual');
        applyRowPrice($row, baseCents());
        updatePreview();
    });

    /* The product price is the base of every rule, so the rows follow it while
       there are rules. Without rules the rows nobody typed a price into follow
       it as well, the way SKU and short description follow #name: a Unit
       Price typed after the options were ticked otherwise left every row at
       0.00 and the set was created at that price. */
    $('#price').on('input change', function () {

        if (activeRules) {
            refreshRulePrices();
            return;
        }

        $('#pg_pb_matrix .pg-pb-variant').not('[data-price-manual="1"]')
            .removeAttr('data-price-auto')
            .find('.pg-pb-v-price').val(matrixPrice($(this).val()));

        updatePreview();
    });

    /* ---------------------------------------------------------- first run */

    renderMatrix();

    /* Leaving the screen asks while the product differs from what it was
       after the first render, except during the form's own submit; a submit
       the checks above prevented (a blank name or SKU) still asks. Taken on
       ready, after the other ready handlers have set the fields up. */
    var pbSnapshot = null;
    var pbSubmit   = null;

    $form.on('submit', function (event) {
        pbSubmit = event;
    });

    $(function () {
        pbSnapshot = pbState();
    });

    /* An assistant changed the product while it is open (pg_record_follow.js):
       the pictures are this script's own to draw, and the new values are what
       the screen now stands at. */
    $form[0].pgRecordOwn = {
        'selected_images[]': function (fresh) {

            footReset();
            takeKeptPictures($(fresh).find('#software_image_picker_container').children('.item').map(function () {

                var $item = $(this);

                return {
                    value: tileStoredName($item),
                    src:   $item.find('.pg-pic-img').attr('data-pg-full') || '',
                    small: false,
                    alt:   $item.attr('data-pg-alt'),
                    facts: {
                        id:        $item.attr('data-pg-id'),
                        folder:    $item.attr('data-pg-folder'),
                        width:     $item.attr('data-pg-w'),
                        height:    $item.attr('data-pg-h'),
                        size:      $item.attr('data-pg-bytes'),
                        type:      $item.attr('data-pg-type'),
                        optimized: $item.attr('data-pg-opt'),
                        edit:      $item.attr('data-pg-edit') === '1'
                    }
                };
            }).get());
        }
    };

    $form[0].pgRecordTyped = function () {
        return (pbSnapshot !== null) && (pbChanged(pbSnapshot) || pbRichDirty());
    };

    $form.on('pg-record-followed', function () {
        updatePreview();
        pbSnapshot = pbState();
    });

    /* The browser fills the fields after the scripts have run, before this
       event. A page it kept whole (persisted) still has its rows; only the
       submit it left with is over, so leaving asks again. */
    window.addEventListener('pageshow', function (event) {

        if (event.persisted) {
            pbSubmit = null;
            return;
        }

        /* A switch the browser put back sent no event, so its panel still
           stands as the page was drawn. */
        $form.find('input.collapse-switcher').filter(function () {
            return this.checked !== this.defaultChecked;
        }).trigger('change');

        var kept = readKept($('#pg_pb_kept').val());

        if (!kept) {
            return;
        }

        takeKeptPictures(kept.pictures);

        if (window.pgBundleCard) {
            window.pgBundleCard.put(kept.bundle);
        }

        if (window.pgViewPictures) {
            window.pgViewPictures.put(kept.views || {});
        }

        /* With the variants switch off no tick may stand behind its closed
           panel (see its change handler above). */
        if ($('#pg_pb_has_variants').is(':checked')) {
            takeKept(kept);
            renderMatrix();
            takeKeptRecurring(kept);
        }
    });

    window.addEventListener('beforeunload', function (event) {

        if (pbSnapshot === null) {
            return;
        }

        if (pbSubmit && !pbSubmit.isDefaultPrevented()) {
            return;
        }

        if (!pbChanged(pbSnapshot) && !pbRichDirty()) {
            return;
        }

        event.preventDefault();
        event.returnValue = '';
    });

}(jQuery));
