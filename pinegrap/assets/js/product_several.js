/**
 * Pinegrap - Enterprise Website Platform
 *
 * The option lists of Create and Edit Product for attributes a product can
 * have several of (includes/forms/product_several_form.php): the search, the
 * All / Chosen switch, the chosen options as tags and "Add Option". The check
 * boxes post by themselves.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function ($) {
    'use strict';

    var TAG_LIMIT = 12;

    /* Case, the Turkish i and accents do not matter. */
    function fold(text) {
        text = String(text).replace(/[İIı]/g, 'i').toLowerCase();
        return text.normalize ? text.normalize('NFD').replace(/[\u0300-\u036f]/g, '') : text;
    }

    function start(card) {

        var $card   = $(card);
        var $list   = $card.find('.pg-several-list');
        var $search = $card.find('[data-pg-several-search]');
        var $tags   = $card.find('[data-pg-several-tags]');
        var $new    = $card.find('[data-pg-several-new]');
        var $add    = $card.find('[data-pg-several-add]');
        var view    = 'all';

        function name(box) {
            return $(box).next('span').text();
        }

        /* Shows the rows the search and All / Chosen leave. A row unticked
           in Chosen stays until the view is drawn again, so a slip of the
           hand can be taken back. */
        function filter() {

            var wanted = fold($search.val() || '').trim();
            var shown  = 0;

            $list.children('li').each(function () {
                var box     = $(this).find('input')[0];
                var visible = ((view === 'all') || box.checked) && (!wanted || fold(name(box)).indexOf(wanted) !== -1);
                $(this).toggleClass('d-none', !visible);
                shown += visible ? 1 : 0;
            });

            $card.find('[data-pg-several-empty]').text(shown ? '' : (wanted ? card.getAttribute('data-none') : card.getAttribute('data-none-chosen')));
        }

        function draw() {

            /* The row of a radio list that chooses none is no choice. */
            var $ticked = $list.find('input:checked').filter(function () {
                return this.value !== '';
            });

            $card.find('[data-pg-several-count]').text($ticked.length);
            $tags.empty().prop('hidden', $ticked.length === 0);

            if (!$tags.length) {
                return;
            }

            $ticked.slice(0, TAG_LIMIT).each(function () {
                var text  = name(this);
                var label = card.getAttribute('data-remove').replace('{name}', function () { return text; });

                $('<span class="ws-bar-tag" role="listitem"></span>')
                    .append($('<span class="pg-group-pick-tag-name"></span>').attr('title', text).text(text))
                    .append($('<button type="button" class="ws-bar-tag-remove"><i class="bi bi-x" aria-hidden="true"></i></button>')
                        .attr({ 'title': label, 'aria-label': label, 'data-pg-several-remove': this.value }))
                    .appendTo($tags);
            });

            if ($ticked.length > TAG_LIMIT) {
                $('<button type="button" class="pg-button pg-button-ghost pg-button-sm" data-pg-several-more></button>')
                    .text(card.getAttribute('data-more').replace('{n}', $ticked.length - TAG_LIMIT)).appendTo($tags);
            }
        }

        function show(next) {
            view = next;
            $card.find('[data-pg-several-view]').each(function () {
                $(this).attr('aria-pressed', (this.getAttribute('data-pg-several-view') === view) ? 'true' : 'false');
            });
            filter();
        }

        function add() {

            var label = $new.val().trim();

            if (!label || $add.prop('disabled')) {
                $new.trigger('focus');
                return;
            }

            $add.prop('disabled', true);

            window.pgProductAction({ action: 'create_option', attribute_id: card.getAttribute('data-pg-several'), label: label }).done(function (option) {

                /* A number may name an option the list has. */
                var $row = $list.find('input').filter(function () {
                    return this.value === String(option.id);
                }).closest('li');

                if ($row.length) {
                    $row.find('input').prop('checked', true);
                } else {
                    $row = $list.children('li').first().clone();
                    $row.find('input').nextAll().not(':first-of-type').remove();
                    $row.find('input').next('span').text(option.label);
                    $row.find('input').val(option.id).prop('checked', true);
                    $list.append($row);
                }

                $new.val('').trigger('focus');
                $search.val('');
                draw();
                show('all');
                /* Told to the unsaved changes guard, as a tick by hand. */
                $row.find('input').trigger('change');
                $list.scrollTop($row[0].offsetTop - $list[0].offsetTop);

            }).fail(function (message) {
                window.pgToast({ message: message, variant: 'danger' });
            }).always(function () {
                $add.prop('disabled', false);
            });
        }

        $list.on('change', 'input', draw);
        $search.on('input', filter);
        $add.on('click', add);

        /* Enter in either box would save the product. */
        $search.add($new).on('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                if (this === $new[0]) {
                    add();
                }
            }
        });

        $card.on('click', '[data-pg-several-view]', function () {
            show(this.getAttribute('data-pg-several-view'));
        });

        $card.on('click', '[data-pg-several-more]', function () {
            show('chosen');
            $card.find('[data-pg-several-view="chosen"]').trigger('focus');
        });

        /* An "x" unticks its option; the focus goes to the next tag, else to
           the search. */
        $tags.on('click', '[data-pg-several-remove]', function () {
            var index = $tags.find('[data-pg-several-remove]').index(this);
            $list.find('input[value="' + this.getAttribute('data-pg-several-remove') + '"]').prop('checked', false).trigger('change');
            $list.find('input[type="radio"][value=""]').prop('checked', true);
            filter();
            var $next = $tags.find('[data-pg-several-remove]').eq(index);
            ($next.length ? $next : $search).trigger('focus');
        });

        draw();
        filter();

        /* Back after a refused save: the browser puts the ticks back once
           the page has loaded. */
        $(window).on('pageshow', function () {
            draw();
            filter();
        });
    }

    $(function () {
        $('[data-pg-several]').each(function () {
            start(this);
        });
    });

})(jQuery);
