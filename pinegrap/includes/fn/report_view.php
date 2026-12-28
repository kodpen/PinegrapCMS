<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The report screens' shared view (the order, visitor, shipping and ERP
 * tax reports): from a report's result (its first summarize-by level, the
 * groups of that level, the grand total) the summary figures and the
 * chart the screen draws (assets/js/pg_report_view.js). The table under
 * them stays the screen's own. Every function here is pure: the figures
 * are the ones the table prints, read from the same buckets.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The rows a bar chart or a map lists at most.
 */
if (!defined('PG_REPORT_VIEW_ROWS')) {
    define('PG_REPORT_VIEW_ROWS', 10);
}

/**
 * The chart a first summarize-by level gets. Pure.
 *
 * A line over time for year, month and day; the world map for the billing
 * or shipping country; no chart without a level or for a level whose
 * groups are one person's details (a name, an address, a card number), as
 * a chart of those says nothing; bars for every other named level.
 *
 * @param string $level the first summarize-by value ('' for none)
 * @return string 'line', 'map', 'bars' or 'none'
 */
function pg_report_view_chart_kind($level)
{
    $level = (string) $level;

    if ($level === '') {
        return 'none';
    }

    if (in_array($level, array('year', 'month', 'day'), true)) {
        return 'line';
    }

    if (in_array($level, array('billing_country', 'shipping_country', 'country'), true)) {
        return 'map';
    }

    $none = array(
        'ip_address', 'cardholder', 'card_number', 'po_number', 'reference_code', 'tracking_code',
        'billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company',
        'billing_address_1', 'billing_address_2', 'billing_zip_code', 'billing_phone_number',
        'billing_fax_number', 'billing_email_address',
    );

    return in_array($level, $none, true) ? 'none' : 'bars';
}

/**
 * The groups a line is drawn over: the finest of the date levels the report
 * starts with (year, then month, then day), in the query's order, each
 * named as a date (pg_report_view_date_name()). A report by year alone
 * draws its years; one by year, month and day draws its days, so a single
 * year is not a line of one point. A year, month or day between two others
 * with nothing in it is a point at zero, and so is one of the report's
 * period before the first or after the last. Pure.
 *
 * @param array    $results the report's first level, each group holding
 *                          its next level in 'results'
 * @param array    $levels  the summarize-by values in order
 * @param callable $name    (raw name, level) => the name the table prints
 * @param array    $period  unix times the period begins and ends, the end no
 *                          later than now; 0 leaves that side as it is
 * @return array array(groups, names, the date level drawn), keys 0..n-1;
 *               the level is '' when the report starts with no date level
 */
function pg_report_view_time_groups($results, $levels, $name, $period = array(0, 0))
{
    $depth = 0;

    $levels = array_values((array) $levels);

    foreach ($levels as $level) {
        if (!in_array((string) $level, array('year', 'month', 'day'), true)) {
            break;
        }

        $depth++;
    }

    $groups = array();
    $names = array();
    $dates = array();
    $walk = function ($level_groups, $index, $date) use (&$walk, &$groups, &$names, &$dates, $levels, $depth, $name) {
        foreach ((array) $level_groups as $group) {
            $own = $date + array((string) $levels[$index] => (string) ($group['name'] ?? ''));

            if (($index + 1 < $depth) && !empty($group['results'])) {
                $walk($group['results'], $index + 1, $own);
            } else {
                $groups[] = $group;
                $names[] = pg_report_view_date_name($own, $name);
                $dates[] = implode('-', $own);
            }
        }
    };

    if ($depth > 0) {
        $walk($results, 0, array());

        if (array_slice($levels, 0, $depth) === array_slice(array('year', 'month', 'day'), 0, $depth)) {
            list($groups, $names) = pg_report_view_time_filled($groups, $names, $dates, $depth, $name, $period);
        }
    }

    return array($groups, $names, ($depth > 0) ? (string) $levels[$depth - 1] : '');
}

/**
 * A line's point named by the date levels it stands under: a year, month and
 * day as the site writes a date, as the period above the chart is written
 * ("Tue 24 Nov 2026"); a month with its year after it ("November 2026"); a
 * month and day without a year in the site's order ("24 Nov"). Any other
 * levels, and values that are no date, are the names the table prints, in
 * the levels' order. Pure.
 *
 * @param array    $parts level => raw value, in the levels' order
 * @param callable $name  (raw value, level) => the name the table prints
 * @return string plain text
 */
function pg_report_view_date_name($parts, $name)
{
    $parts = array_map('strval', (array) $parts);
    // A leap year stands in for a year that is not asked for: 29 February.
    $year = isset($parts['year']) ? $parts['year'] : '2000';

    if (isset($parts['month']) && ctype_digit($year) && ctype_digit($parts['month'])
        && checkdate((int) $parts['month'], isset($parts['day']) ? (int) $parts['day'] : 1, (int) $year)) {
        $time = mktime(12, 0, 0, (int) $parts['month'], isset($parts['day']) ? (int) $parts['day'] : 1, (int) $year);

        if (isset($parts['day'], $parts['year'])) {
            return get_absolute_time(array('timestamp' => $time, 'type' => 'date', 'format' => 'plain_text'));
        }

        if (isset($parts['day'])) {
            return strtr(date(pg_date_pattern('plain', null, false), $time), pg_short_month_names());
        }

        if (isset($parts['year'])) {
            return call_user_func($name, $parts['month'], 'month') . ' ' . $parts['year'];
        }
    }

    $texts = array();

    foreach ($parts as $level => $value) {
        $texts[] = call_user_func($name, $value, $level);
    }

    return trim(implode(' ', $texts));
}

/**
 * The points a line gets at most once its empty ones are drawn; a longer one
 * is left with the groups that hold something.
 */
define('PG_REPORT_VIEW_LINE_POINTS', 1100);

/**
 * A line's groups with the empty years, months or days between them put in,
 * and those of the report's period around them: a shop closed from October to
 * April falls to zero there, not on a straight line from September to May.
 * Groups out of time order (a report sorted by its totals) or with a name
 * that is no date stay as they are. Pure.
 *
 * @param array    $groups in the query's order, keys 0..n-1
 * @param array    $names  the same keys
 * @param string[] $dates  the same keys: "2026", "2026-10" or "2026-10-31"
 * @param int      $depth  1 years, 2 months, 3 days
 * @param callable $name   (raw name, level) => the name the table prints
 * @param array    $period unix times it begins and ends, 0 for no bound
 * @return array array(groups, names)
 */
function pg_report_view_time_filled($groups, $names, $dates, $depth, $name, $period = array(0, 0))
{
    $units = array(1 => 'year', 2 => 'month', 3 => 'day');
    $format = substr('Y-m-d', 0, (2 * $depth) - 1);
    $sorted = $dates;
    sort($sorted, SORT_STRING);

    if (!$dates || (count(array_unique($dates)) !== count($dates)) || ($sorted !== $dates)
        || preg_grep('/^\d{4}(-\d{2}){' . ($depth - 1) . '}$/', $dates, PREG_GREP_INVERT)) {
        return array($groups, $names);
    }

    $first = $dates[0];
    $last = $dates[count($dates) - 1];
    $spans = array(array($first, $last));

    // The whole period first; when its points are too many, the gaps alone.
    array_unshift($spans, array(
        ((int) $period[0] > 0) ? min($first, date($format, (int) $period[0])) : $first,
        ((int) $period[1] > 0) ? max($last, date($format, (int) $period[1])) : $last,
    ));

    $keys = array_flip($dates);

    foreach ($spans as $span) {
        $filled = array(array(), array());

        for ($date = $span[0]; ($date <= $span[1]) && (count($filled[0]) <= PG_REPORT_VIEW_LINE_POINTS);) {
            $parts = explode('-', $date);

            if (isset($keys[$date])) {
                $filled[0][] = $groups[$keys[$date]];
                $filled[1][] = $names[$keys[$date]];
            } else {
                $filled[0][] = array('name' => $parts[$depth - 1], 'count' => 0, 'total' => 0);
                $filled[1][] = pg_report_view_date_name(array_combine(array_slice($units, 0, $depth), $parts), $name);
            }

            // Noon in UTC: no clock change moves the day.
            $date = gmdate($format, strtotime(implode('-', $parts + array(1 => '01', 2 => '01')) . ' 12:00 UTC +1 ' . $units[$depth]));
        }

        if (count($filled[0]) <= PG_REPORT_VIEW_LINE_POINTS) {
            return $filled;
        }
    }

    return array($groups, $names);
}

/**
 * Money in minor units as plain text, the base currency's symbol decoded
 * for textContent. Pure.
 *
 * @param int|float $minor
 * @param string    $symbol the stored symbol (may be an HTML entity)
 * @return string
 */
function pg_report_view_money($minor, $symbol)
{
    return pg_money_text(round((float) $minor) / 100, (string) $symbol);
}

/**
 * One summary figure as its card draws it: the name beside an icon tile,
 * the figure, and under it an optional note. Pure.
 *
 * @param string $label
 * @param string $text the figure as the table prints it
 * @param string $icon a Bootstrap Icons class (bi-bag)
 * @param string $tint the tile's tone: blue, violet, amber, teal, rose, gray
 * @param string $note a line under the figure
 * @param string $tone 'bad' draws the note as a warning
 * @return array label, text, icon, tint, note, tone
 */
function pg_report_view_figure($label, $text, $icon, $tint, $note = '', $tone = '')
{
    return array('label' => (string) $label, 'text' => (string) $text, 'icon' => (string) $icon, 'tint' => (string) $tint, 'note' => (string) $note, 'tone' => (string) $tone);
}

/**
 * A figure's text as its card prints it: the unit (a currency symbol or a
 * percent sign) at the start or the end is drawn smaller than the number,
 * as assets/js/pg_report_view.js figureValue() does. Pure.
 *
 * @param string $text "₺12.632,91", "-1.250,00 TL", "€ -5,00", "45.23%", "7"
 * @return string HTML, escaped
 */
function pg_report_figure_value_html($text)
{
    $text = (string) $text;
    $space = '[\s\x{00A0}\x{202F}]';

    if (preg_match('/^(-?)([^\d\s\x{00A0}\x{202F}.,-]+)' . $space . '?(-?\d[\d.,\s\x{00A0}\x{202F}]*)$/u', $text, $match)) {
        return h($match[1]) . '<small>' . h($match[2]) . '</small>' . h($match[3]);
    }

    if (preg_match('/^(-?\d[\d.,\s\x{00A0}\x{202F}]*?)' . $space . '?([^\d\s\x{00A0}\x{202F}.,-]+)$/u', $text, $match)) {
        return h($match[1]) . '<small>' . h($match[2]) . '</small>';
    }

    return h($text);
}

/**
 * The summary figures drawn on the server, the same cards the report view
 * draws in the browser: up to five share one row, more go in two even rows
 * of at most four. Pure.
 *
 * Each figure is pg_report_view_figure()'s array and may add 'url' (the
 * card then leads there) and 'class' (classes of the figure itself, such
 * as fg-danger for a figure below zero).
 *
 * @param array $figures
 * @return string '' when there is none
 */
function pg_report_figures_html(array $figures)
{
    $tints = array('blue', 'violet', 'amber', 'teal', 'rose', 'gray');
    $html = '';

    foreach ($figures as $figure) {
        $tint = in_array((string) ($figure['tint'] ?? ''), $tints, true) ? (string) $figure['tint'] : 'gray';
        $url = (string) ($figure['url'] ?? '');
        $label = h((string) ($figure['label'] ?? ''));
        $class = trim((string) ($figure['class'] ?? ''));
        $note = (string) ($figure['note'] ?? '');

        $html .= '<div class="pg-card pg-report-fig' . (($url !== '') ? ' position-relative' : '') . '">'
            . '<dt class="pg-report-fig-name"><span class="pg-icon-tile pg-tone-' . $tint . '" aria-hidden="true"><span class="bi ' . h((string) ($figure['icon'] ?? '')) . '"></span></span>'
            . (($url !== '') ? '<a class="stretched-link pg-link-body-emphasis text-decoration-none" href="' . h($url) . '">' . $label . '</a>' : $label) . '</dt>'
            . '<dd class="pg-report-fig-value' . (($class !== '') ? ' ' . h($class) : '') . '">' . pg_report_figure_value_html((string) ($figure['text'] ?? '')) . '</dd>'
            . (($note !== '') ? '<dd class="pg-report-fig-note' . ((($figure['tone'] ?? '') === 'bad') ? ' is-bad' : '') . '">' . h($note) . '</dd>' : '')
            . '</div>';
    }

    if ($html === '') {
        return '';
    }

    $count = count($figures);
    $columns = ($count <= 5) ? $count : min(4, (int) ceil($count / 2));

    return '<dl class="pg-report-figs" style="--pg-report-figs: ' . $columns . '">' . $html . '</dl>';
}

/**
 * The texts the view's script writes itself: the figures' name, the map's
 * legend ends and the line a level without a chart gets.
 *
 * @return array
 */
function pg_report_view_strings()
{
    return array(
        'figures' => lang('Summary'),
        'legend' => array(lang('Few'), lang('Many')),
        'no_chart' => lang('No chart fits this level; the summary figures and the table are shown.'),
    );
}

/**
 * The period beside the calendar icon, one shape on every report screen:
 * the panel's date text (get_absolute_time(), type date) of the first and
 * the last day joined by an en dash; a period of one day names it once.
 * Pure.
 *
 * @param string $start the first day's date text (HTML)
 * @param string $stop  the last day's date text (HTML)
 * @return string HTML
 */
function pg_report_view_range($start, $stop)
{
    return ($stop === $start) ? (string) $start : $start . ' – ' . $stop;
}

/**
 * The summary figures over the chart: the order count and every money
 * column the table's Grand Total row prints, in its order (the charge
 * columns and the two sale columns only when the table shows them). Pure.
 *
 * @param array  $grand          the grand total bucket (pg_order_report_bucket())
 * @param array  $charge_columns pg_order_report_charge_columns($grand)
 * @param string $symbol         the base currency's stored symbol
 * @param array  $sale_columns   pg_order_report_sale_columns($grand)
 * @return array of pg_report_view_figure()
 */
function pg_report_view_figures($grand, $charge_columns, $symbol, $sale_columns = array())
{
    // Each column's name, icon and tone.
    $columns = array(
        'subtotal' => array(lang('Subtotal'), 'bi-basket2', 'violet'),
        'discount' => array(lang('Discount'), 'bi-tag', 'amber'),
        'tax' => array(lang('Tax'), 'bi-percent', 'gray'),
        'shipping' => array(lang('Shipping'), 'bi-truck', 'teal'),
        'gift_card_discount' => array(lang('Gift card'), 'bi-gift', 'rose'),
        'surcharge' => array(lang('Card surcharge'), 'bi-credit-card', 'gray'),
        'installment_charges' => array(lang('Installment Charge'), 'bi-calendar3', 'gray'),
        'return_paid' => array(lang('Paid by a return'), 'bi-arrow-return-left', 'gray'),
        'total' => array(lang('Total'), 'bi-cash-stack', 'blue'),
        'gift_cards_sold' => array(lang('Gift cards sold'), 'bi-gift', 'violet'),
        'net_sales' => array(lang('Net sales'), 'bi-bar-chart', 'teal'),
    );

    $figures = array(
        pg_report_view_figure(lang('Orders'), pg_format_number((int) ($grand['count'] ?? 0), 0), 'bi-bag', 'teal'),
    );

    foreach (array_merge(array('subtotal', 'discount', 'tax', 'shipping'), (array) $charge_columns, array('total'), (array) $sale_columns) as $name) {
        $figures[] = pg_report_view_figure($columns[$name][0], pg_report_view_money($grand[$name] ?? 0, $symbol), $columns[$name][1], $columns[$name][2]);
    }

    return $figures;
}

/**
 * The visitor report's summary figures, each the text of its cell in the
 * table's Grand Total row: visitors, page views, the share of visitors who
 * submitted a form and, with e-commerce, the share who completed an order,
 * the order total and the average order amount. Pure.
 *
 * @param array  $grand     count, page_views, custom_form_submitted,
 *                          order_completed, order_total (minor units)
 * @param bool   $ecommerce whether the table shows its order columns
 * @param string $symbol    the base currency's stored symbol
 * @return array of pg_report_view_figure()
 */
function pg_report_view_visitor_figures($grand, $ecommerce, $symbol)
{
    $count = (int) ($grand['count'] ?? 0);
    $percent = function ($part) use ($count) {
        return lang(array('string' => '{var:1}%', 'vars' => pg_format_number(($count > 0) ? $part / $count * 100 : 0, 2)));
    };

    $figures = array(
        pg_report_view_figure(lang('Visitors'), pg_format_number($count, 0), 'bi-people', 'blue'),
        pg_report_view_figure(lang('Page Views'), pg_format_number((int) ($grand['page_views'] ?? 0), 0), 'bi-eye', 'violet'),
        pg_report_view_figure(lang('Custom Form Submitted') . ' %', $percent((int) ($grand['custom_form_submitted'] ?? 0)), 'bi-ui-checks', 'rose'),
    );

    if ($ecommerce) {
        $total = (float) ($grand['order_total'] ?? 0);

        $figures[] = pg_report_view_figure(lang('Order Completed') . ' %', $percent((int) ($grand['order_completed'] ?? 0)), 'bi-bag-check', 'teal');
        $figures[] = pg_report_view_figure(lang('Order Total'), pg_report_view_money($total, $symbol), 'bi-cash-stack', 'blue');
        $figures[] = pg_report_view_figure(lang('Order amount per visitor'), pg_money_text((($count > 0) ? $total / $count : 0) / 100, $symbol), 'bi-basket2', 'violet');
    }

    return $figures;
}

/**
 * The shipping report's summary figures, from its Grand Total row: the
 * products listed, then the units before the period, in it (the sum of its
 * days), after it and in all. Units without a ship date have a figure of
 * their own before "Before", only when there are any, so the figures always
 * add up to the total. Units are those of the status chosen (to ship,
 * shipped or either). Pure.
 *
 * @param array $totals   the screen's totals: 'no_date', 'before', each date,
 *                        'after', 'total'
 * @param array $dates    the period's dates (Y-m-d), in order
 * @param int   $products the number of product rows
 * @return array of pg_report_view_figure()
 */
function pg_report_view_shipping_figures($totals, $dates, $products)
{
    $period = 0;

    foreach ($dates as $date) {
        $period += (int) ($totals[$date] ?? 0);
    }

    $figures = array(
        pg_report_view_figure(lang('Products'), pg_format_number((int) $products, 0), 'bi-box-seam', 'teal'),
    );

    if ((int) ($totals['no_date'] ?? 0) > 0) {
        $figures[] = pg_report_view_figure(lang('No date'), pg_format_number((int) $totals['no_date'], 0), 'bi-calendar-x', 'amber');
    }

    return array_merge($figures, array(
        pg_report_view_figure(lang('Before'), pg_format_number((int) ($totals['before'] ?? 0), 0), 'bi-chevron-double-left', 'gray'),
        pg_report_view_figure(lang('In this period'), pg_format_number($period, 0), 'bi-calendar3', 'blue'),
        pg_report_view_figure(lang('After'), pg_format_number((int) ($totals['after'] ?? 0), 0), 'bi-chevron-double-right', 'gray'),
        pg_report_view_figure(lang('Total'), pg_format_number((int) ($totals['total'] ?? 0), 0), 'bi-truck', 'violet'),
    ));
}

/**
 * The shipping report's chart: a line of units over the period's ship
 * dates, one point a day, as the table's day columns count them. None for
 * a period of one day (a line of one point) or with no unit in it. Pure.
 *
 * @param array $totals the screen's totals, keyed by date among others
 * @param array $dates  the period's dates (Y-m-d), in order
 * @param array $names  each date's name as the table heads it, same keys
 *                      as $dates
 * @return array|null
 */
function pg_report_view_shipping_chart($totals, $dates, $names)
{
    if (count($dates) < 2) {
        return null;
    }

    $groups = array();
    $sum = 0;

    foreach (array_values($dates) as $i => $date) {
        $groups[$i] = array('count' => (int) ($totals[$date] ?? 0));
        $sum += $groups[$i]['count'];
    }

    if ($sum <= 0) {
        return null;
    }

    return pg_report_view_chart_by('line', $groups, array_values($names), lang('Units by ship date'), array(
        'series' => lang('Units'),
        'raw' => function ($group) {
            return (int) ($group['count'] ?? 0);
        },
        'value' => function ($raw) {
            return (int) $raw;
        },
        'note' => function ($raw) {
            return pg_format_number($raw, 0);
        },
        'tip' => function ($name, $group) {
            $count = (int) ($group['count'] ?? 0);

            return $name . ': ' . lang(array('string' => '{var:1} unit{suffix:1}', 'vars' => pg_format_number($count, 0), 'suffix' => ($count == 1) ? '' : 's'));
        },
    ));
}

/**
 * The ERP tax report's summary figures, the cards it had: calculated,
 * deductible, the difference and, with withholding, the VAT withheld on
 * sales; each with its note. Money is written by $money (erp_money_out()
 * on the screen), so the figures read as the report's tables. Pure.
 *
 * @param array    $totals      erp_vat_report()['totals']
 * @param bool     $withholding whether the report shows withholding
 * @param array    $names       'calculated', 'deductible' (the tax's
 *                              captions, erp_tax_label())
 * @param callable $money       minor units => text
 * @return array of pg_report_view_figure()
 */
function pg_report_view_vat_figures($totals, $withholding, $names, $money)
{
    $difference = (int) ($totals['difference'] ?? 0);
    $hint = ($difference > 0)
        ? lang('Calculated exceeds deductible')
        : (($difference < 0) ? lang('Deductible exceeds calculated') : lang('Calculated and deductible are equal'));

    $figures = array(
        pg_report_view_figure($names['calculated'], $money((int) ($totals['calculated'] ?? 0)), 'bi-receipt', 'teal', lang('Sales less sales returns')),
        pg_report_view_figure($names['deductible'], $money((int) ($totals['deductible'] ?? 0)), 'bi-cart', 'violet', lang(array('string' => 'Purchases {var:1} · expenses {var:2}', 'vars' => array($money((int) ($totals['deductible_purchases'] ?? 0)), $money((int) ($totals['deductible_expenses'] ?? 0)))))),
        pg_report_view_figure(lang('Difference'), $money($difference), 'bi-plus-slash-minus', 'amber', $hint, ($difference < 0) ? 'bad' : ''),
    );

    if ($withholding) {
        $figures[] = pg_report_view_figure(lang('Withholding'), $money((int) ($totals['withheld_sales'] ?? 0)), 'bi-scissors', 'gray', lang(array('string' => 'On sales; on purchases {var:1}', 'vars' => $money((int) ($totals['withheld_purchases'] ?? 0)))));
    }

    return $figures;
}

/**
 * The ERP tax report's chart. Over more than one month: a line of the
 * calculated tax by month with the deductible tax dashed beside it, the
 * gap between them the month's difference (both from the By month table).
 * Over one month: the tax of each kind of document as rows (sales, sales
 * returns, purchases, returns to suppliers, the expenses' deductible tax),
 * only with two kinds or more. The line draws from zero up, so a month below zero (more returns than
 * sales) is drawn at zero; its tip says the real figure. Pure.
 *
 * @param array    $report erp_vat_report(): 'months', 'kinds', 'totals'
 * @param array    $names  'tax' (the tax's name, the line's title),
 *                         'calculated', 'deductible' captions, 'kinds'
 *                         (erp_vat_kind_labels()), 'months' (month =>
 *                         its name)
 * @param callable $money  minor units => text
 * @return array|null
 */
function pg_report_view_vat_chart($report, $names, $money)
{
    $months = (array) ($report['months'] ?? array());

    if (count($months) > 1) {
        // The title names both lines (calculated and deductible): the tax.
        $chart = array('kind' => 'line', 'label' => lang(array('string' => '{var:1} by month', 'vars' => (string) ($names['tax'] ?? $names['calculated']))), 'series' => (string) $names['calculated'], 'compare_label' => (string) $names['deductible'], 'values' => array(), 'compare' => array(), 'names' => array(), 'notes' => array(), 'compare_notes' => array(), 'extras' => array(), 'tips' => array());
        $any = false;

        foreach ($months as $month => $figures) {
            $calculated = (int) ($figures['calculated'] ?? 0);
            $deductible = (int) ($figures['deductible_purchases'] ?? 0) + (int) ($figures['deductible_expenses'] ?? 0);
            $any = $any || ($calculated !== 0) || ($deductible !== 0);

            $chart['values'][] = round(max(0, $calculated) / 100, 2);
            $chart['compare'][] = round(max(0, $deductible) / 100, 2);
            $chart['names'][] = (string) $names['months'][$month];
            $chart['notes'][] = $money($calculated);
            $chart['compare_notes'][] = $money($deductible);
            $chart['extras'][] = array('label' => lang('Difference'), 'text' => $money((int) ($figures['difference'] ?? 0)));
            $chart['tips'][] = $names['months'][$month] . ': ' . $names['calculated'] . ' ' . $money($calculated) . ' · ' . $names['deductible'] . ' ' . $money($deductible) . ' · ' . lang('Difference') . ' ' . $money((int) ($figures['difference'] ?? 0));
        }

        if (!$any) {
            return null;
        }

        return $chart;
    }

    $kinds = (array) ($report['kinds'] ?? array());
    $amounts = array(
        'sales' => (int) ($kinds['sales']['vat'] ?? 0),
        'sales_return' => (int) ($kinds['sales_return']['vat'] ?? 0),
        'purchase' => (int) ($kinds['purchase']['vat'] ?? 0),
        'purchase_return' => (int) ($kinds['purchase_return']['vat'] ?? 0),
        'expense' => (int) ($report['totals']['deductible_expenses'] ?? 0),
    );
    $rows = array();

    foreach ($amounts as $key => $amount) {
        if ($amount > 0) {
            $rows[] = array('text' => (string) $names['kinds'][$key], 'value' => round($amount / 100, 2), 'note' => $money($amount));
        }
    }

    // One kind of document is one bar: it compares nothing.
    return (count($rows) > 1) ? array('kind' => 'bars', 'label' => lang('Tax by document type'), 'rows' => $rows) : null;
}

/**
 * What the figure box says over one group: its name, its total and its
 * order count. Pure.
 *
 * @param string $name
 * @param array  $group a bucket
 * @param string $symbol
 * @return string
 */
function pg_report_view_tip($name, $group, $symbol)
{
    $count = (int) ($group['count'] ?? 0);

    return $name . ': ' . pg_report_view_money($group['total'] ?? 0, $symbol) . ' · '
        . lang(array('string' => '{var:1} order{suffix:1}', 'vars' => pg_format_number($count, 0), 'suffix' => ($count == 1) ? '' : 's'));
}

/**
 * Four shading steps by rank among the groups that sold: the top quarter
 * darkest. Pure.
 *
 * @param array $totals key => total
 * @return array key => 1-4 (none for a total of zero or less)
 */
function pg_report_view_steps($totals)
{
    $sold = array_filter($totals, function ($total) {
        return $total > 0;
    });

    arsort($sold);
    $count = count($sold);
    $steps = array();
    $rank = 0;

    foreach ($sold as $key => $total) {
        $steps[$key] = 4 - (int) floor($rank * 4 / $count);
        $rank++;
    }

    return $steps;
}

/**
 * The chart's data. Pure.
 *
 * line: 'series' (what the line measures), 'values' (each group's total,
 * in the query's order, which is the time order), 'names' and 'notes'
 * (each point's name and its figure as text), 'extras' (a further line of
 * the point's box: label, text) and 'tips' (the point in one sentence, for
 * a screen reader).
 * bars: 'rows' (the largest totals, at most PG_REPORT_VIEW_ROWS), each with
 * its 'share' of all groups.
 * map:  'map' (the file under assets/maps/), 'shades' (code => step),
 * 'places' (code, text) and 'rows'; a group no code is found for is in the
 * rows only.
 *
 * @param string $kind   pg_report_view_chart_kind()
 * @param array  $groups the first level's buckets, in the query's order
 * @param array  $names  their names as the table prints them, same keys
 * @param string $label  the level's label ("Billing Country")
 * @param string $symbol the base currency's stored symbol
 * @param array  $codes  map: each group's country code, same keys
 * @param int|null $whole the total the shares are of, null for the groups' sum
 * @return array|null null when there is nothing to draw
 */
function pg_report_view_chart($kind, $groups, $names, $label, $symbol, $codes = array(), $whole = null)
{
    return pg_report_view_chart_by($kind, $groups, $names, lang(array('string' => 'Total by {var:1}', 'vars' => $label)), array(
        'series' => lang('Total'),
        'extra' => function ($group) {
            return array('label' => lang('Orders'), 'text' => pg_format_number((int) ($group['count'] ?? 0), 0));
        },
        'raw' => function ($group) {
            return (float) ($group['total'] ?? 0);
        },
        'value' => function ($raw) {
            return round($raw / 100, 2);
        },
        'note' => function ($raw) use ($symbol) {
            return pg_report_view_money($raw, $symbol);
        },
        'tip' => function ($name, $group) use ($symbol) {
            return pg_report_view_tip($name, $group, $symbol);
        },
        'whole' => $whole,
    ), $codes);
}

/**
 * The visitor report's chart: the same kinds, measured in visitors (the
 * group's count), with no money. Pure.
 *
 * @param string $kind   pg_report_view_chart_kind()
 * @param array  $groups the first level's groups, each with its 'count'
 * @param array  $names  their names as the table prints them, same keys
 * @param string $label  the level's label ("Country")
 * @param array  $codes  map: each group's country code, same keys
 * @return array|null null when there is nothing to draw
 */
function pg_report_view_visitor_chart($kind, $groups, $names, $label, $codes = array())
{
    return pg_report_view_chart_by($kind, $groups, $names, lang(array('string' => 'Visitors by {var:1}', 'vars' => $label)), array(
        'series' => lang('Visitors'),
        'raw' => function ($group) {
            return (int) ($group['count'] ?? 0);
        },
        'value' => function ($raw) {
            return (int) $raw;
        },
        'note' => function ($raw) {
            return pg_format_number($raw, 0);
        },
        'tip' => function ($name, $group) {
            $count = (int) ($group['count'] ?? 0);

            return $name . ': ' . lang(array('string' => '{var:1} visitor{suffix:1}', 'vars' => pg_format_number($count, 0), 'suffix' => ($count == 1) ? '' : 's'));
        },
    ), $codes);
}

/**
 * The chart's data by one measure. Pure. $measure holds 'series' (the
 * measure's name), four callables: 'raw' (group => the number ranked and
 * shaded), 'value' (raw => the number drawn), 'note' (raw => its text in a
 * row) and 'tip' (name, group => the text over a point or a place), and an
 * optional 'extra' (group => a further line of a point's box: label,
 * text). A map place sums its groups' 'total' and 'count', so both
 * measures read it as a group.
 */
function pg_report_view_chart_by($kind, $groups, $names, $title, $measure, $codes = array())
{
    if (($kind === 'none') || empty($groups)) {
        return null;
    }

    $chart = array('kind' => $kind, 'label' => $title);

    if ($kind === 'line') {
        $chart += array('series' => (string) ($measure['series'] ?? ''), 'values' => array(), 'names' => array(), 'notes' => array(), 'tips' => array());

        foreach ($groups as $key => $group) {
            $raw = $measure['raw']($group);
            $chart['values'][] = $measure['value']($raw);
            $chart['names'][] = (string) $names[$key];
            $chart['notes'][] = $measure['note']($raw);
            $chart['tips'][] = $measure['tip']((string) $names[$key], $group);

            if (isset($measure['extra'])) {
                $chart['extras'][] = $measure['extra']($group);
            }
        }

        return $chart;
    }

    $totals = array();

    foreach ($groups as $key => $group) {
        $totals[$key] = $measure['raw']($group);
    }

    // A row's share is of every group, not of the rows listed; of 'whole'
    // when a record can stand in several groups, as the table's shares are.
    $sum = $measure['whole'] ?? array_sum($totals);
    arsort($totals);
    $chart['rows'] = array();

    foreach (array_slice(array_keys($totals), 0, PG_REPORT_VIEW_ROWS) as $key) {
        $chart['rows'][] = array(
            'text' => (string) $names[$key],
            'value' => $measure['value']($totals[$key]),
            'note' => $measure['note']($totals[$key]),
            'share' => ($sum > 0) ? lang(array('string' => '{var:1}%', 'vars' => pg_format_number($totals[$key] / $sum * 100, 2))) : '',
        );
    }

    if ($kind === 'map') {
        // Two spellings of one country (TR, Turkey) are one place on the map.
        $places = array();

        foreach ($groups as $key => $group) {
            $code = strtoupper((string) ($codes[$key] ?? ''));

            if ($code === '') {
                continue;
            }

            if (!isset($places[$code])) {
                $places[$code] = array('name' => (string) $names[$key], 'total' => 0, 'count' => 0);
            }

            $places[$code]['total'] += (float) ($group['total'] ?? 0);
            $places[$code]['count'] += (int) ($group['count'] ?? 0);
        }

        $chart['map'] = 'world-countries.svg';
        $chart['shades'] = (object) pg_report_view_steps(array_map(function ($place) use ($measure) {
            return $measure['raw']($place);
        }, $places));
        $chart['places'] = array();

        foreach ($places as $code => $place) {
            $chart['places'][] = array('id' => (string) $code, 'text' => $measure['tip']($place['name'], $place));
        }
    }

    return $chart;
}

/**
 * A country level's group as the screen names it: the site's row for a
 * stored country code through pg_geo_country_label() (a name the site edited
 * as typed, an unedited one in the panel's language), else the stored text
 * (a name, an unknown code). The export and the map keep the stored value.
 * Pure.
 *
 * @param string $level a summarize-by value
 * @param string $value the group's stored text
 * @param array  $names upper-case code => name (pg_report_view_country_names())
 * @return string
 */
function pg_report_view_country_name($level, $value, $names)
{
    if (!in_array($level, array('billing_country', 'shipping_country', 'country'), true)) {
        return (string) $value;
    }

    $code = strtoupper(trim((string) $value));

    return (($code !== '') && isset($names[$code])) ? pg_geo_country_label((string) $names[$code], $code) : (string) $value;
}

/**
 * The site's country names by code (the countries table), read once a
 * request.
 *
 * @return array upper-case code => name
 */
function pg_report_view_country_names()
{
    static $names = null;

    if ($names === null) {
        $names = array();

        foreach ((array) db_items("SELECT code, name FROM countries WHERE code <> '' AND name <> ''") as $row) {
            $names[strtoupper(trim((string) $row['code']))] = (string) $row['name'];
        }
    }

    return $names;
}

/**
 * The ERP profit report's chart over more than one month: a line of the net
 * sales by month with the costs and expenses (cost of goods, goods lost,
 * goods sent again, costs from purchase invoices, expenses) dashed beside it, the net profit of
 * the month in its tip (all from the By month table). The line draws from zero up, so
 * a month below zero is drawn at zero; its tip says the real figure. Null
 * for one month or when every month is empty. Pure.
 *
 * @param array    $months erp_profit_report()['months']: month => figures
 *                         'revenue', 'cogs', 'goods_lost', 'goods_sent_again',
 *                         'purchase_costs', 'expenses', 'given_up', 'net'
 * @param array    $names  month => its name
 * @param callable $money  minor units => text
 * @return array|null
 */
function pg_report_view_profit_chart($months, $names, $money)
{
    $months = (array) $months;

    if (count($months) < 2) {
        return null;
    }

    $sales = lang('Net sales');
    $costs_label = lang('Costs and expenses');
    $profit = lang('Net profit');
    $chart = array('kind' => 'line', 'label' => lang('Net sales and costs by month'), 'series' => $sales, 'compare_label' => $costs_label, 'values' => array(), 'compare' => array(), 'names' => array(), 'notes' => array(), 'compare_notes' => array(), 'extras' => array(), 'tips' => array());
    $any = false;

    foreach ($months as $month => $figures) {
        $revenue = (int) ($figures['revenue'] ?? 0);
        $costs = (int) ($figures['cogs'] ?? 0) + (int) ($figures['goods_lost'] ?? 0) + (int) ($figures['goods_sent_again'] ?? 0) + (int) ($figures['purchase_costs'] ?? 0) + (int) ($figures['expenses'] ?? 0) + (int) ($figures['given_up'] ?? 0);
        $net = (int) ($figures['net'] ?? 0);
        $name = (string) ($names[$month] ?? $month);
        $any = $any || ($revenue !== 0) || ($costs !== 0);

        $chart['values'][] = round(max(0, $revenue) / 100, 2);
        $chart['compare'][] = round(max(0, $costs) / 100, 2);
        $chart['names'][] = $name;
        $chart['notes'][] = $money($revenue);
        $chart['compare_notes'][] = $money($costs);
        $chart['extras'][] = array('label' => $profit, 'text' => $money($net));
        $chart['tips'][] = $name . ': ' . $sales . ' ' . $money($revenue) . ' · ' . $costs_label . ' ' . $money($costs) . ' · ' . $profit . ' ' . $money($net);
    }

    return $any ? $chart : null;
}
