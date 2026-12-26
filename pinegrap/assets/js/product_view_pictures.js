/**
 * Pinegrap - Enterprise Website Platform
 *
 * The slots of Edit Product for the ways to look at a product
 * (includes/forms/product_view_form.php): the choice among the pictures the
 * Pictures card holds at that moment, and the slots following that card: a
 * picture taken off leaves its slot, one put back returns to it, and a tile
 * says which options it is bound to. The values post by themselves.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function ($) {
    'use strict';

    $(function () {

        var $views = $('#pg_pb_views');
        var $tiles = $('#software_image_picker_container');

        if (!$views.length || !$tiles.length) {
            return;
        }

        var words = JSON.parse($views.attr('data-pg-words'));
        var $slots = $views.find('[data-pg-view-slot]');

        /* What a picture left its slot with: Undo brings it back. */
        var left = {};

        function stored($tile) {
            return String($tile.find('input[name="selected_images[]"]').val() || '');
        }

        /* The product's pictures of this moment, by their stored names. */
        function tiles() {
            var list = {};

            $tiles.children('.item').each(function () {
                var name = stored($(this));

                if (name) {
                    list[name] = $(this);
                }
            });

            return list;
        }

        function box($slot) {
            return $slot.find('input[name^="view_pictures["]');
        }

        function slotName($slot) {
            return String($slot.attr('data-pg-view-name'));
        }

        function draw($slot, $tile) {
            var value = box($slot).val();
            var src = $tile ? $tile.find('.pg-pic-img').attr('data-pg-thumb') : '';
            var text = value ? words.change : words.choose;

            $slot.find('.pg-pics-vt').empty().append(src
                ? $('<img class="pg-pic-img" alt="" draggable="false">').attr('src', src)
                : $('<i class="bi bi-image" aria-hidden="true"></i>'));
            $slot.find('[data-pg-view-file]').text(value ? value.split('/').pop() : words.none);
            $slot.find('[data-pg-view-choose]').text(text).attr('aria-label', text + ': ' + slotName($slot));
        }

        /* Every slot and every tile's badge, from the tiles of now. */
        function sync() {
            var list = tiles();
            var names = {};

            $slots.each(function () {
                var $slot = $(this);
                var id = $slot.attr('data-pg-view-slot');
                var value = box($slot).val();

                if (value && !list[value]) {
                    left[id] = value;
                    box($slot).val('');
                } else if (!value && left[id] && list[left[id]]) {
                    box($slot).val(left[id]);
                    delete left[id];
                }

                value = box($slot).val();
                draw($slot, list[value]);

                if (value) {
                    (names[value] = names[value] || []).push(slotName($slot));
                }
            });

            $tiles.find('.pg-pic-mark-view').remove();

            $.each(names, function (value, bound) {
                $('<span class="pg-pic-mark pg-pic-mark-view"><i class="bi bi-eye" aria-hidden="true"></i></span>')
                    .append($('<span class="text-truncate"></span>').text(bound.join(', '))).appendTo(list[value].find('.pg-pic-marks'));
            });
        }

        function set($slot, value) {
            delete left[$slot.attr('data-pg-view-slot')];
            box($slot).val(value).trigger('change');
            sync();
        }

        $views.on('click', '[data-pg-view-choose]', function () {

            var $slot = $(this).closest('[data-pg-view-slot]');
            var now = box($slot).val();
            var menu = window.pgPicsMenu;
            var rows = [];

            /* A picture whose file was deleted has nothing to show. */
            $.each(tiles(), function (name, $tile) {
                var src = $tile.find('.pg-pic-img').attr('data-pg-thumb');

                if (src) {
                    rows.push({ name: name, on: name === now, own: false, src: src });
                }
            });

            menu.sheet({
                opener: this,
                one: true,
                title: words.title.replace('{option}', function () { return slotName($slot); }),
                sub: rows.length ? words.from : words.empty,
                rows: rows,
                label: function (key) { return key; },
                toggle: function (name) {
                    set($slot, name);
                    return true;
                },
                button: now ? { text: words.off, icon: 'bi-x-lg', run: function () { set($slot, ''); } }
                    : (rows.length ? null : { text: words.pictures, icon: 'bi-images', run: function () {
                        var button = $('#pg_pb_image_drop [data-pg-pics-choose]:visible')[0];

                        if (button) {
                            button.focus();
                            button.scrollIntoView({ block: 'center' });
                        }
                    } })
            });
        });

        $tiles.on('pg:picture-replaced', function (event, from, to) {
            $slots.each(function () {
                if (from && (box($(this)).val() === from)) {
                    box($(this)).val(to);
                }
            });
        });

        new MutationObserver(sync).observe($tiles[0], { childList: true });

        /* The slots as a refused save left them (product_builder.js). */
        window.pgViewPictures = {
            values: function () {
                var values = {};

                $slots.each(function () {
                    values[$(this).attr('data-pg-view-slot')] = box($(this)).val();
                });

                return values;
            },
            put: function (values) {
                $slots.each(function () {
                    var value = values[$(this).attr('data-pg-view-slot')];

                    if (typeof value === 'string') {
                        box($(this)).val(value);
                    }
                });
                left = {};
                sync();
            }
        };

        sync();
    });

})(jQuery);
