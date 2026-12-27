/**
 * Pinegrap - Enterprise Website Platform
 *
 * The contact photo on Add Contact and Edit Contact
 * (pg_contact_form_picture_card(), includes/forms/contact_form.php): one
 * picture tile with its menu (pg_pics_menu.js: View, Replace, Remove, the
 * File Manager's file actions), or the dashed tile that opens the picker.
 * The tile posts file_id (and image_url for an Unsplash photo); Remove takes
 * it out, so the contact is saved without a photo, with Undo on the line
 * under the tile until the next action. A pick comes back through
 * software_image_picker() (backend.src.js), which draws the tile.
 *
 * The pure part is window.pgContactPhoto.pure, run by
 * tests/contact_photo_tile_test.php in node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function (root) {
    'use strict';

    /* ---------------------------------------------------------- pure part */

    // A weight as a person reads it: 640 KB, 2.8 MB.
    function readableBytes(bytes) {
        bytes = parseInt(bytes, 10) || 0;

        var units = ['B', 'KB', 'MB', 'GB'];
        var unit = 0;
        var value = bytes;

        while (value >= 1024 && unit < units.length - 1) {
            value /= 1024;
            unit++;
        }

        return ((unit === 0) ? String(value) : String(Math.round(value * 10) / 10)) + ' ' + units[unit];
    }

    // The address asked for again past the cache: its old v= dropped, the
    // file's change time put on.
    function versioned(url, version) {
        url = String(url || '').replace(/([?&])v=\d+(&|$)/, function (whole, before, after) {
            return after ? before : '';
        });

        return url + (url.indexOf('?') === -1 ? '?' : '&') + 'v=' + version;
    }

    var pure = { readableBytes: readableBytes, versioned: versioned };

    if (typeof document === 'undefined' || typeof root.jQuery === 'undefined') {
        root.pgContactPhoto = { pure: pure };
        return;
    }

    /* ------------------------------------------------------------- driver */

    var $ = root.jQuery;

    $(function () {
        var $card = $('#pg_contact_photo');
        var $box = $('#software_image_picker_container');
        var $foot = $('#pg_contact_photo_foot');
        var $choose = $card.find('[data-pg-contact-photo-choose]');
        var labels = {};
        var held = null;
        var footAction = null;
        var canvasTile = null;
        var canvasAsked = 0;

        if (!$card.length || !$box.length) {
            return;
        }

        try {
            labels = JSON.parse($card.attr('data-pg-labels') || '{}') || {};
        } catch (error) {
            labels = {};
        }

        function label(key) {
            return (labels[key] !== undefined) ? String(labels[key]) : key;
        }

        function announce(text) {
            if (typeof root.pgAnnounce === 'function') {
                root.pgAnnounce(text);
            }
        }

        function tile() {
            return $box.children('.item').first();
        }

        function tileName($item) {
            var name = String($item.attr('data-pg-name') || '');

            return /^https?:\/\//i.test(name) ? name.replace(/^https?:\/\//i, '').split(/[/?#]/)[0] : name.split('/').pop();
        }

        // The dashed tile stands in while there is no photo.
        function refresh() {
            $card.toggleClass('is-none', !tile().length);
        }

        var FOOT_ICONS = { ok: 'bi-check-circle-fill', bad: 'bi-x-circle', removed: 'bi-x-lg', busy: 'bi-hourglass-split' };

        // One sentence about the last thing that happened, until the next.
        function footSay(tone, lead, rest, action) {
            footAction = action ? action.run : null;

            var $line = $('<span/>').append($('<b/>').text(lead));

            if (rest) {
                $line.append(document.createTextNode(' ' + rest));
            }

            $foot.attr('class', 'pg-pics-foot' + (tone === 'ok' ? ' is-ok' : '')).empty()
                .append('<i class="bi ' + FOOT_ICONS[tone] + '" aria-hidden="true"></i>')
                .append($line);

            if (action) {
                $foot.append($('<button type="button" class="pg-button pg-button-ghost pg-button-sm pg-pics-foot-action"/>').text(action.label));
            }
        }

        // The next action: a removed photo is gone for good (its file stays).
        function footReset() {
            held = null;
            footAction = null;
            $foot.attr('class', 'pg-pics-foot').empty();
        }

        $foot.on('click', '.pg-pics-foot-action', function () {
            if (footAction) {
                footAction();
            }
        });

        // Remove asks nothing: the tile comes out with what it posts, the
        // dashed tile takes the focus, and the line offers Undo.
        function removePhoto($item) {
            var name = tileName($item);

            footReset();
            $item.detach();
            held = $item;
            refresh();

            footSay('removed', label('pics_removed').replace('{file}', function () { return name; }), ($item.attr('data-pg-state') === 'file') ? label('pics_removed_kept') : '', {
                label: label('Undo'),
                run: undoRemove
            });
            announce(label('pics_removed').replace('{file}', function () { return name; }));
            $choose.trigger('focus');
        }

        function undoRemove() {
            var $item = held;

            if (!$item || tile().length) {
                footReset();
                return;
            }

            footReset();
            $box.empty().append($item);
            refresh();
            announce(label('pics_put_back').replace('{file}', function () { return tileName($item); }));
            $item.find('.pg-pic-menu').trigger('focus');
        }

        // The picker for one picture; the pick takes the tile's place
        // through software_image_picker(), which empties the box first.
        function choose(replacing) {
            if (!root.pgEditorPicker || !root.pgEditorPicker.usable()) {
                root.alert(label('no_picker'));
                return;
            }

            var was = replacing ? tileName(tile()) : '';

            root.pgEditorPicker.pictures({ multiple: false }).then(function (picks) {
                var pick = (picks || [])[0];

                if (!pick) {
                    return;
                }

                footReset();
                root.software_image_picker({
                    'return': true,
                    SingleImage: true,
                    file_input_name: 'file_id',
                    image_name: pick.url ? pick.url : encodeURIComponent(pick.name),
                    file_id: pick.url ? 0 : pick.id,
                    facts: pick.url ? null : pick
                });
                refresh();

                if (replacing && tile().length) {
                    footSay('ok', label('pics_replaced').replace('{file}', function () { return was; }), '');
                }

                tile().find('.pg-pic-menu').trigger('focus');
            });
        }

        function view($item) {
            var $img = $item.find('.pg-pic-img');

            if (root.pgLightbox && $img.length) {
                root.pgLightbox.open([{ src: $img.attr('data-pg-full'), alt: tileName($item) }], 0);
            }
        }

        // The file's facts read again, onto the tile's data-pg-* attributes.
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

        // One file action through api.php's picture_file, the File Manager's
        // own with its rights: the file changes wherever it is shown, the
        // tile takes its new facts and picture, the line says the result.
        // quiet (the facts read again after the Artifact Canvas) says nothing.
        function fileAction($item, action, quiet) {
            var name = tileName($item);
            var stored = String($item.attr('data-pg-name') || '');

            if (!stored || $item.attr('aria-busy') === 'true') {
                return;
            }

            if (!quiet) {
                footReset();
                footSay('busy', label('pics_optimizing').replace('{file}', function () { return name; }), '');
                $item.attr('aria-busy', 'true');
            }

            $.ajax({
                url: 'api.php',
                type: 'POST',
                contentType: 'application/json',
                dataType: 'json',
                data: JSON.stringify({ action: 'picture_file', token: (typeof root.software_token === 'string') ? root.software_token : '', 'do': action, name: stored })
            }).done(function (answer) {
                if (!$item[0].isConnected) {
                    return;
                }

                if (answer && answer.status === 'success') {
                    var was = parseInt($item.attr('data-pg-version'), 10) || 0;
                    var $img = $item.find('.pg-pic-img');

                    applyFacts($item, answer.facts || {});

                    if (answer.version && (answer.changed || (quiet && answer.version !== was))) {
                        var url = versioned($img.attr('data-pg-full'), answer.version);

                        $img.attr({ src: url, 'data-pg-full': url, 'data-pg-thumb': url });
                    }

                    $item.attr('data-pg-version', answer.version || 0);
                }

                if (quiet || !root.pgPicsMenu) {
                    return;
                }

                var line = root.pgPicsMenu.pure.said(answer, name, function (key) { return label('pics_' + key); }, readableBytes);

                if (line) {
                    footSay(line.tone, line.lead, line.rest);
                    announce(line.lead + (line.rest ? ' ' + line.rest : ''));
                }
            }).fail(function () {
                if (!quiet) {
                    footSay('bad', label('pics_failed'), '');
                }
            }).always(function () {
                $item.removeAttr('aria-busy');
            });
        }

        // The Artifact Canvas opens in a new tab; back on this screen the
        // tile asks for its picture and facts anew.
        function canvasReturned() {
            if (!canvasTile || Date.now() - canvasAsked < 1000) {
                return;
            }

            canvasAsked = Date.now();

            if (canvasTile.isConnected) {
                fileAction($(canvasTile), 'facts', true);
            }
        }

        $(root).on('focus', canvasReturned);
        $(document).on('visibilitychange', function () {
            if (document.visibilityState === 'visible') {
                canvasReturned();
            }
        });

        function run(key, element) {
            var $item = $(element);

            switch (key) {
                case 'remove':
                    removePhoto($item);
                    break;
                case 'view':
                    view($item);
                    break;
                case 'replace':
                    choose(true);
                    break;
                case 'optimize':
                case 'rotate_left':
                case 'rotate_right':
                    fileAction($item, key);
                    break;
                case 'edit':
                    canvasTile = element;
                    break;
            }
        }

        // One picture and no order: no Make cover, no moves, and no Scale
        // down (the shop's ceiling is a product photo's).
        function openMenu($item, opener, point) {
            if (!root.pgPicsMenu || !root.pgPicsMenu.open || !opener) {
                return;
            }

            root.pgPicsMenu.open({
                tile: $item[0],
                opener: opener,
                point: point,
                place: { index: 0, total: 1 },
                label: function (key) { return label('pic_menu_' + key); },
                size: readableBytes,
                fileUrl: function (facts) {
                    return 'view_folders.php?' + (facts.folder > 0 ? 'folder=' + facts.folder : 'view=files') + '&file=' + facts.id;
                },
                editUrl: function () {
                    return 'image_editor_edit.php?file_name=' + encodeURIComponent(String($item.attr('data-pg-name') || ''));
                },
                ceiling: 0,
                run: run
            });
        }

        $box.on('click', '.item .pg-pic-menu', function () {
            openMenu($(this).closest('.item'), this, null);
        });

        $box.on('contextmenu', '.item', function (event) {
            if (!root.pgPicsMenu || !root.pgPicsMenu.open) {
                return;
            }
            event.preventDefault();
            openMenu($(this), $(this).find('.pg-pic-menu')[0], { x: event.clientX, y: event.clientY });
        });

        $box.on('click', '.item .pg-pic-remove', function () {
            removePhoto($(this).closest('.item'));
        });

        // Delete on the menu's dots or Remove does the same.
        $box.on('keydown', '.item .pg-pic-tool', function (event) {
            if (event.key === 'Delete') {
                event.preventDefault();
                removePhoto($(this).closest('.item'));
            }
        });

        $choose.on('click', function () {
            choose(false);
        });

        // A pick drawn from outside this file (software_image_picker())
        // takes the dashed tile's place too.
        if ('MutationObserver' in root) {
            new root.MutationObserver(refresh).observe($box[0], { childList: true });
        }

        refresh();
    });

    root.pgContactPhoto = { pure: pure };
}(typeof window !== 'undefined' ? window : this));
