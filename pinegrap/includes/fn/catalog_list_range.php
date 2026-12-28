<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The designed Catalog List's filter of a number attribute (a range between
 * two amounts) and of a yes or no one (one tick). Loaded by the listing
 * (widgets_catalog.php) when it offers the attribute filters, not by
 * functions.php. In a shop without these kinds nothing here asks or draws.
 *
 * In the address the filter is the attribute's own parameter:
 *   pg_attr_5=10..25    from 10 to 25; "10.." and "..25" are open at one end,
 *                       a point is the decimal mark in every language
 *   pg_attr_5[min]=10&pg_attr_5[max]=25   the form's two boxes as typed, read
 *                       by the page's decimal mark
 *   pg_attr_5=31        an option, from an address saved before: its amount
 *   pg_attr_7=31        a yes or no attribute, ticked
 * What cannot be read is no filter.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds_write.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');

/**
 * The attributes this file filters by.
 *
 * @return array attribute id => PG_ATTRIBUTE_KIND_NUMBER or _YESNO
 */
function pg_catalog_range_kinds()
{
    $kinds = array();

    foreach (pg_product_attribute_settings() as $id => $setting) {
        if (($setting['role'] !== PG_ATTRIBUTE_ROLE_VIEW) && in_array($setting['kind'], array(PG_ATTRIBUTE_KIND_NUMBER, PG_ATTRIBUTE_KIND_YESNO), true)) {
            $kinds[$id] = $setting['kind'];
        }
    }

    return $kinds;
}

/* ------------------------------------------------------------------ *
 * The address
 * ------------------------------------------------------------------ */

/**
 * One end of a range as a visitor typed it, read as the shop's other amounts
 * are: "2,5" and "2.5" are two and a half. Digits past the fourth decimal
 * place are rounded, as the stored amounts have four.
 *
 * @param mixed $typed
 * @return string|null canonical, null for no number and one too large
 */
function pg_catalog_range_typed($typed)
{
    $typed = pg_posted_digits(array('typed' => is_scalar($typed) ? (string) $typed : ''))['typed'];
    $figure = pg_amount_typed_unreadable($typed) ? '' : pg_amount_typed_figure($typed);

    if (preg_match('/^-?\d{1,11}\.\d{5,}$/D', $figure)) {
        $figure = number_format((float) $figure, 4, '.', '');
    }

    return ($figure === '') ? null : pg_product_attribute_amount_text($figure);
}

/**
 * The ends as the address writes them, the smaller first. Pure.
 *
 * @param string|null $min
 * @param string|null $max
 * @return string '' without an end
 */
function pg_catalog_range_text($min, $max)
{
    if (($min !== null) && ($max !== null) && ((float) $min > (float) $max)) {
        list($min, $max) = array($max, $min);
    }

    return (($min === null) && ($max === null)) ? '' : $min . '..' . $max;
}

/**
 * The two ends of a range in an address; each is null when it is open or
 * cannot be read. Pure.
 *
 * @param string $value
 * @return array min, max
 */
function pg_catalog_range_ends($value)
{
    $ends = explode('..', $value);

    return (count($ends) !== 2) ? array(null, null) : array_map(function ($end) {
        return preg_match('/^-?\d+(?:\.\d+)?$/D', $end) ? pg_product_attribute_amount_text($end) : null;
    }, $ends);
}

/**
 * The range one option of an attribute stands for, which an address saved
 * while the attribute was a list asks for.
 *
 * @param int $attribute_id
 * @param int $option_id
 * @return string '' for an option no product the visitor may see has, or that is no number
 */
function pg_catalog_range_of_option($attribute_id, $option_id)
{
    $rows = (array) db_items("SELECT pao.amount FROM product_attribute_options pao
        WHERE pao.id = " . (int) $option_id . " AND pao.product_attribute_id = " . (int) $attribute_id . "
          AND " . pg_catalog_range_counts_sql('pao') . "
          AND EXISTS (SELECT 1 FROM products_attributes_xref pax
                      INNER JOIN products p ON p.id = pax.product_id AND p.enabled = 1" . pg_catalog_open_holders_sql('option_id', array($option_id), 'p') . "
                      WHERE pax.option_id = pao.id)");
    $amount = $rows ? pg_product_attribute_amount_text((string) $rows[0]['amount']) : null;

    return pg_catalog_range_text($amount, $amount);
}

/**
 * The filters of these attributes, read from the address and put back into it
 * in their one form, so that every link and hidden input of the list carries
 * that; one that cannot be read is taken out.
 *
 * @param array $filters attribute id => option id, of the other attributes
 * @param array $query   the address's parameters ($_GET)
 * @param array $kinds   pg_catalog_range_kinds()
 * @return array $filters with attribute id => "10..25" of a number, 1 or more of a tick
 */
function pg_catalog_range_filters($filters, &$query, $kinds)
{
    foreach ($kinds as $id => $kind) {
        $param = 'pg_attr_' . $id;
        $value = $query[$param] ?? '';
        $option = (is_scalar($value) && preg_match('/^\d{1,10}$/D', (string) $value)) ? (int) $value : 0;
        unset($filters[$id], $query[$param]);

        if ($kind === PG_ATTRIBUTE_KIND_YESNO) {
            $chosen = $option;
        } elseif (is_array($value)) {
            $chosen = pg_catalog_range_text(pg_catalog_range_typed($value['min'] ?? ''), pg_catalog_range_typed($value['max'] ?? ''));
        } elseif ($option) {
            $chosen = pg_catalog_range_of_option($id, $option);
        } else {
            list($min, $max) = pg_catalog_range_ends((string) $value);
            $chosen = pg_catalog_range_text($min, $max);
        }

        if ($chosen) {
            $filters[$id] = $chosen;
            $query[$param] = (string) $chosen;
        }
    }

    return $filters;
}

/* ------------------------------------------------------------------ *
 * The products
 * ------------------------------------------------------------------ */

/**
 * The condition that an option stands for a number: the amount of one whose
 * label is no number ("Custom", kept by an import) is 0. Pure.
 *
 * @param string $alias of product_attribute_options
 * @return string
 */
function pg_catalog_range_counts_sql($alias)
{
    return "$alias.no_value = 0 AND ($alias.amount <> 0 OR $alias.label LIKE '%0%')";
}

/**
 * The condition of one filter on products.id. A number is compared by its
 * amount, never by its label. Pure.
 *
 * @param int        $attribute_id
 * @param string     $kind
 * @param string|int $value pg_catalog_range_filters()
 * @return string starts with AND
 */
function pg_catalog_range_sql($attribute_id, $kind, $value)
{
    $where = '_pao.no_value = 0';

    if ($kind === PG_ATTRIBUTE_KIND_NUMBER) {
        list($min, $max) = pg_catalog_range_ends((string) $value);
        $where = pg_catalog_range_counts_sql('_pao')
            . (($min === null) ? '' : ' AND _pao.amount >= ' . $min)
            . (($max === null) ? '' : ' AND _pao.amount <= ' . $max);
    }

    return " AND EXISTS (
                SELECT 1 FROM products_attributes_xref _pax
                INNER JOIN product_attribute_options _pao ON _pao.id = _pax.option_id
                WHERE _pax.product_id   = products.id
                  AND _pax.attribute_id = " . (int) $attribute_id . "
                  AND $where
            ) ";
}

/**
 * What the products of the list say of these attributes: the smallest and
 * the largest amount, and the option of a tick. One query for all of them.
 *
 * @param array  $kinds       pg_catalog_range_kinds()
 * @param string $scope_list  the groups listed, comma separated, '' for every product
 * @param string $open_sql    pg_catalog_open_below_sql() of the open group:
 *                            a product closed to the visitor says nothing
 * @return array attribute id => attr_label, options (none), low, high, places, option_id
 */
function pg_catalog_range_facts($kinds, $scope_list, $open_sql)
{
    $ticks = array_keys($kinds, PG_ATTRIBUTE_KIND_YESNO, true);
    $facts = array();

    foreach ((array) db_items("SELECT pax.attribute_id AS attr_id, MIN(pa.name) AS attr_name, MIN(pa.label) AS attr_label,
               MIN(pao.amount) AS low, MAX(pao.amount) AS high, MIN(pao.id) AS option_id,
               MAX(CASE WHEN pao.amount = ROUND(pao.amount, 0) THEN 0 WHEN pao.amount = ROUND(pao.amount, 1) THEN 1
                        WHEN pao.amount = ROUND(pao.amount, 2) THEN 2 WHEN pao.amount = ROUND(pao.amount, 3) THEN 3 ELSE 4 END) AS places
        FROM products"
        . (($scope_list === '') ? '' : "
        INNER JOIN products_groups_xref pgx ON pgx.product = products.id AND pgx.product_group IN ($scope_list)") . "
        INNER JOIN products_attributes_xref pax ON pax.product_id = products.id AND pax.attribute_id IN (" . implode(',', array_keys($kinds)) . ")
        INNER JOIN product_attributes pa ON pa.id = pax.attribute_id
        INNER JOIN product_attribute_options pao ON pao.id = pax.option_id
        WHERE products.enabled = 1" . (($open_sql === '') ? '' : " AND $open_sql") . "
          AND (" . ($ticks ? '(pao.no_value = 0 AND pax.attribute_id IN (' . implode(',', $ticks) . ')) OR ' : '') . '(' . pg_catalog_range_counts_sql('pao') . "))
        GROUP BY pax.attribute_id
        ORDER BY pax.attribute_id") as $row) {
        $facts[(int) $row['attr_id']] = array(
            'attr_label' => pg_product_attribute_title($row['attr_label'], $row['attr_name']),
            'options'    => array(),
            'low'        => (string) pg_product_attribute_amount_text((string) $row['low']),
            'high'       => (string) pg_product_attribute_amount_text((string) $row['high']),
            'places'     => (int) $row['places'],
            'option_id'  => (int) $row['option_id'],
        );
    }

    return $facts;
}

/* ------------------------------------------------------------------ *
 * What the visitor sees
 * ------------------------------------------------------------------ */

/**
 * An amount as the boxes and the chip write it: the page's decimal mark, the
 * decimals it has.
 *
 * @param string|null $amount canonical
 * @return string '' for none
 */
function pg_catalog_range_shown($amount)
{
    return ($amount === null) ? '' : pg_format_input_amount($amount, strlen((string) strrchr($amount, '.')) - ((strpos($amount, '.') === false) ? 0 : 1));
}

/**
 * How the filters are drawn, for pg_catalog_attribute_filters_html().
 *
 * @param array    $facts   pg_catalog_range_facts()
 * @param array    $filters pg_catalog_range_filters()
 * @param array    $kinds   pg_catalog_range_kinds()
 * @param callable $hidden  function ($param): the hidden inputs that keep the
 *                          rest of the address
 * @return array attribute id => pg_catalog_range_filter_html()'s $look
 */
function pg_catalog_range_looks($facts, $filters, $kinds, $hidden)
{
    $looks = array();

    foreach (array_intersect_key($facts, $kinds) as $id => $fact) {
        $look = array('kind' => $kinds[$id], 'hidden' => $hidden('pg_attr_' . $id));

        if ($kinds[$id] === PG_ATTRIBUTE_KIND_YESNO) {
            $looks[$id] = $look + array('value' => $fact['option_id'], 'ticked' => !empty($filters[$id]));
            continue;
        }

        list($min, $max) = pg_catalog_range_ends((string) ($filters[$id] ?? ''));
        $looks[$id] = $look + array(
            'unit'  => pg_product_attribute_setting($id)['unit'],
            'min'   => pg_catalog_range_shown($min),
            'max'   => pg_catalog_range_shown($max),
            'low'   => pg_catalog_range_shown($fact['low']),
            'high'  => pg_catalog_range_shown($fact['high']),
            // The slider's own numbers have a point; none where there is one
            // amount to choose.
            'slide' => ($fact['low'] === $fact['high']) ? null : array(
                'low'  => $fact['low'],
                'high' => $fact['high'],
                'step' => ($fact['places'] > 0) ? '0.' . str_repeat('0', $fact['places'] - 1) . '1' : '1',
                'from' => $min ?? $fact['low'],
                'to'   => $max ?? $fact['high'],
                'mark' => pg_number_separators()['decimal'],
            ),
        );
    }

    return $looks;
}

/**
 * The filter of one attribute: the range's two boxes with a slider over the
 * same ends, or one tick. Without script the slider is not shown, the boxes
 * and the tick have their button. Pure; the designer's canvas draws its twin
 * (_sdCatalogRangeFilterHtml()).
 *
 * @param int    $attribute_id
 * @param array  $attribute attr_label
 * @param array  $look      pg_catalog_range_looks()
 * @param int    $widget_id for the box's id
 * @return string
 */
function pg_catalog_range_filter_html($attribute_id, $attribute, $look, $widget_id)
{
    $param = 'pg_attr_' . $attribute_id;
    $title = (string) $attribute['attr_label'];

    if ($look['kind'] === PG_ATTRIBUTE_KIND_YESNO) {
        $id = 'pg-af-' . (int) $widget_id . '-' . $attribute_id;

        return '<form method="get" class="pg-sw-yesno-filter">' . $look['hidden']
            . '<div class="form-check"><input class="form-check-input" type="checkbox" name="' . $param . '" value="' . (int) $look['value'] . '" id="' . $id . '"' . ($look['ticked'] ? ' checked' : '') . ' onchange="this.form.submit()">'
            . '<label class="form-check-label" for="' . $id . '">' . h(pg_product_attribute_title_alone($title)) . '</label></div>'
            . '<noscript><button type="submit" class="btn btn-sm btn-outline-secondary">' . h(lang('Apply')) . '</button></noscript></form>';
    }

    $slider = '';
    $data = '';

    if ($look['slide']) {
        $slide = $look['slide'];
        $data = ' data-pg-range="' . h($slide['mark']) . '"';
        $slider = '<div class="pg-range-slider">';

        foreach (array('from' => lang('Minimum'), 'to' => lang('Maximum')) as $end => $name) {
            $slider .= '<input type="range" min="' . h($slide['low']) . '" max="' . h($slide['high']) . '" step="' . h($slide['step']) . '" value="' . h($slide[$end]) . '" autocomplete="off" aria-label="' . h($name) . '">';
        }

        $slider .= '</div>';
    }

    return '<div class="small fw-semibold mb-1">' . h($title) . '</div>'
        . pg_catalog_range_form_html('pg-sw-range-filter', ' role="group" aria-label="' . h(pg_product_attribute_title_alone($title)) . '"' . $data, $look['hidden'], '', array(
            array($param . '[min]', $look['min'], $look['low'], lang('Minimum')),
            array($param . '[max]', $look['max'], $look['high'], lang('Maximum')),
        ), (($look['unit'] === '') ? '' : '<span class="small text-muted" data-pg-unit>' . h($look['unit']) . '</span>'), $slider);
}

/**
 * The names of filtered attributes no product of the open group has: a filter
 * brought along into it still says what it is. Read from products the visitor may see.
 *
 * @param int[] $ids
 * @return array attribute id => attr_label, options (none)
 */
function pg_catalog_range_names($ids)
{
    $names = array();

    foreach ($ids ? (array) db_items("SELECT pa.id, pa.name, pa.label FROM product_attributes pa
        WHERE pa.id IN (" . implode(',', array_map('intval', $ids)) . ")
          AND EXISTS (SELECT 1 FROM products_attributes_xref pax
                      INNER JOIN products p ON p.id = pax.product_id AND p.enabled = 1" . pg_catalog_open_holders_sql('attribute_id', $ids, 'p') . "
                      WHERE pax.attribute_id = pa.id)") : array() as $row) {
        $names[(int) $row['id']] = array('attr_label' => pg_product_attribute_title($row['label'], $row['name']), 'options' => array());
    }

    return $names;
}

/**
 * The words of a filter's chip: "Length: 10–25 cm", "Length: ≥ 10 cm", and
 * the name alone of a tick. Its parts come in the page's language, as the
 * whole line is no text of the Translations screen.
 *
 * @param int        $attribute_id
 * @param string     $kind
 * @param string|int $value pg_catalog_range_filters()
 * @param string     $title the attribute's, '' when it is not known
 * @return string
 */
function pg_catalog_range_chip($attribute_id, $kind, $value, $title)
{
    $title = ($title === '') ? lang('Attribute') : pg_product_attribute_title_alone($title);

    if ($kind === PG_ATTRIBUTE_KIND_YESNO) {
        return $title;
    }

    list($min, $max) = pg_catalog_range_ends((string) $value);
    $range = ($min === null) ? '≤ ' . pg_catalog_range_shown($max)
        : (($max === null) ? '≥ ' . pg_catalog_range_shown($min)
        : (($min === $max) ? pg_catalog_range_shown($min) : pg_catalog_range_shown($min) . '–' . pg_catalog_range_shown($max)));

    return $title . ': ' . pg_product_attribute_value_text($attribute_id, $range);
}

/**
 * The slider's styles and script, once a page; '' for a list without these
 * filters. Without script the slider is not drawn and the list's Filters
 * panel, which only a script opens, stands open in the page.
 *
 * @param string $html what the list draws
 * @return string HTML
 */
function pg_catalog_range_assets($html)
{
    $slider = (strpos($html, 'pg-range-slider') !== false);

    if (!$slider && (strpos($html, 'pg-sw-range-filter') === false) && (strpos($html, 'pg-sw-yesno-filter') === false)) {
        return '';
    }

    $once = &_pg_once_state();
    $out = '';

    if ($slider && empty($once['catalog_range_slider'])) {
        $once['catalog_range_slider'] = true;
        // bump v on every change of the script
        $out = pg_catalog_range_styles()
            . '<script src="' . h((defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software')) . '/assets/js/pg_catalog_range.js?v=1" defer></script>';
    }

    if (empty($once['catalog_range_plain'])) {
        $once['catalog_range_plain'] = true;
        $out .= '<noscript><style>.pg-range-slider{display:none}.pg-sw-filters-offcanvas{position:static!important;width:auto!important;max-width:none!important;visibility:visible!important;transform:none!important}</style></noscript>';
    }

    return $out;
}

/**
 * Two range inputs on one line, drawn in the text's own color so that a dark
 * design needs nothing of its own: the inputs let the pointer through, their
 * thumbs take it. Sizes are in px, as a theme may set the root's font to 10px.
 *
 * @return string <style> element
 */
function pg_catalog_range_styles()
{
    $thumb = '{-webkit-appearance:none;appearance:none;box-sizing:border-box;width:24px;height:24px;margin:0;border:7px solid currentColor;border-radius:50%;background:Canvas;cursor:pointer;pointer-events:auto}';

    return '<style>'
        . '.pg-range-slider{position:relative;flex:0 1 280px;min-width:200px;height:32px;--pg-from:0%;--pg-to:100%}'
        . '.pg-range-slider::before,.pg-range-slider::after{content:"";position:absolute;top:14px;height:4px;border-radius:2px;background:currentColor;forced-color-adjust:none}'
        . '.pg-range-slider::before{inset-inline:0;opacity:.25}'
        . '.pg-range-slider::after{inset-inline:var(--pg-from) calc(100% - var(--pg-to))}'
        . '.pg-range-slider input{-webkit-appearance:none;appearance:none;position:absolute;z-index:1;top:4px;left:0;width:100%;height:24px;margin:0;padding:0;background:none;color:inherit;pointer-events:none}'
        . '.pg-range-slider input.pg-range-over{z-index:2}'
        . '.pg-range-slider input:focus{outline:0}'
        . '.pg-range-slider input::-webkit-slider-runnable-track{height:24px;background:none}'
        . '.pg-range-slider input::-moz-range-track{height:24px;background:none}'
        . '.pg-range-slider input::-webkit-slider-thumb' . $thumb
        . '.pg-range-slider input::-moz-range-thumb' . $thumb
        . '.pg-range-slider input:focus-visible::-webkit-slider-thumb{box-shadow:0 0 0 5px color-mix(in srgb,currentColor 35%,transparent)}'
        . '.pg-range-slider input:focus-visible::-moz-range-thumb{box-shadow:0 0 0 5px color-mix(in srgb,currentColor 35%,transparent)}'
        . '</style>';
}
