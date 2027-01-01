<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tax report: the tax a period's orders charged and its refunds gave back, by
 * country, tax name and rate, with a CSV of the same rows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
validate_ecommerce_access($user);

require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_report.php');
include_once('liveform.class.php');
$liveform = new liveform('tax_report');

// The period comes from the address; a value sent as an array counts as not
// given.
$range = in_array($_GET['range'] ?? '', array('month', 'year'), true) ? $_GET['range'] : 'quarter';
$period = pg_tax_report_period($range, is_string($_GET['period'] ?? null) ? $_GET['period'] : '', date('Y-m-d'));

if ($period['error'] !== '') {
    $liveform->add_warning(h(lang('The period could not be read; the current one is shown.')));
}

$report = pg_tax_report_read($period['from'], $period['to']);
$figures = pg_tax_report_rows($report);
$total = $figures['total'];
$currency = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';
$names = pg_report_view_country_names();
// Orders stored without a tax name are read under the name of today's settings.
$word = pg_store_tax_word();
$labels = array(
    'country' => lang('Country'),
    'name' => lang('Tax name'),
    'rate' => lang('Rate'),
    'taxable' => lang('Taxable Amount'),
    'tax' => lang('Tax'),
    'charges' => lang('Tax in shipping and charges'),
    'back' => lang('Tax refunded'),
    'rest' => lang('Tax left'),
    'word' => $word,
    'unnamed' => lang(array('string' => 'Orders stored without a tax name are shown under "{var:1}", the tax name in today\'s settings, in rows of their own after the named taxes. The papers of their day may call the tax something else.', 'vars' => $word)),
    'total' => lang('Total'),
);

// ------------------------------------------------------------------ export
if (($_GET['export'] ?? '') === 'csv') {
    foreach ($figures['figures'] as $name) {
        $labels[$name] .= ' (' . $currency . ')';
    }

    header('Cache-Control: private, no-store');
    pg_csv_download_start('tax_' . $period['value'] . '.csv');

    $out = fopen('php://output', 'w');
    foreach (pg_tax_report_csv_rows($figures, $labels) as $row) {
        fputcsv($out, $row, ',', '"', pg_csv_escape_char());
    }
    fclose($out);
    exit();
}

// ------------------------------------------------------------------ display
$money = function ($cents) use ($currency) {
    return pg_oss_money_text((int) $cents, pg_number_separators(), $currency) . ' ' . $currency;
};

// The figure cells of a row; what is left is the one to file.
$cells = function ($row, $strong = '') use ($figures, $money) {
    $html = '';

    foreach ($figures['figures'] as $name) {
        $html .= '<td class="text-end' . (($name === 'rest') ? $strong : '') . '"><span class="text-nowrap">' . h($money($row[$name])) . '</span></td>';
    }

    return $html;
};

$rows = '';
$previous = null;

foreach ($figures['rows'] as $row) {
    // In the panel's language, unless the site renamed the country.
    $name = ($row['country'] === '') ? lang('No country') : pg_geo_country_label($names[$row['country']] ?? '', $row['country']);
    $name = ($name === '') ? $row['country'] : $name;
    $rows .= '
        <tr' . ((($previous !== null) && ($previous !== $row['country'])) ? ' class="border-top"' : '') . '>
            <th scope="row" class="fw-normal">' . (($previous !== $row['country']) ? h($name) . (($row['country'] !== '') ? ' <span class="small fg-secondary font-monospace">' . h($row['country']) . '</span>' : '') : '<span class="visually-hidden">' . h($name) . '</span>') . '</th>
            <td>' . h(pg_tax_report_name($row, $word)) . '</td>
            <td class="text-end">' . (($row['rate'] === null) ? '–' : h(pg_oss_rate_label($row['rate'], pg_number_separators()['decimal']))) . '</td>
            ' . $cells($row, ' fw-semibold') . '
        </tr>';
    $previous = $row['country'];
}

if ($rows === '') {
    // A sentence, not a table row: a row spanning a table wider than a phone
    // scrolls with the columns and its text is cut off.
    $output_table = '<p class="text-center fg-secondary py-7 px-5 mb-0">' . lang('No completed orders and no refunds in this period.') . '</p>';
} else {
    $heads = '';

    foreach ($figures['figures'] as $name) {
        $heads .= '<th class="text-end">' . h($labels[$name]) . '</th>';
    }

    $output_table = '
        <table class="pg-report-table" id="tax_report_table">
            <thead>
                <tr>
                    <th>' . h($labels['country']) . '</th>
                    <th>' . h($labels['name']) . '</th>
                    <th class="text-end">' . h($labels['rate']) . '</th>
                    ' . $heads . '
                </tr>
            </thead>
            <tbody>' . $rows . '
                <tr class="pg-report-total">
                    <th scope="row">' . h($labels['total']) . '</th>
                    <td></td>
                    <td></td>
                    ' . $cells($total) . '
                </tr>
            </tbody>
        </table>';
}

// The cards print the currency's symbol, as every report's cards do.
$card = function ($cents) {
    return pg_report_view_money($cents, defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : '');
};
$output_figures = pg_report_figures_html(array(
    pg_report_view_figure(lang('Tax charged'), $card($total['tax'] + $total['charges']), 'bi-percent', 'blue',
        ($total['charges'] !== 0) ? lang(array('string' => '{var:1} of it in shipping and charges', 'vars' => $card($total['charges']))) : ''),
    pg_report_view_figure(lang('Tax refunded'), $card($total['back']), 'bi-arrow-counterclockwise', 'rose'),
    pg_report_view_figure(lang('Tax left'), $card($total['rest']), 'bi-cash-stack', 'teal'),
));

// The period picker.
$range_options = '';
foreach (array('year' => lang('Year'), 'quarter' => lang('Quarter'), 'month' => lang('Month')) as $key => $label) {
    $range_options .= '<option value="' . $key . '"' . (($range === $key) ? ' selected' : '') . '>' . h($label) . '</option>';
}

// A period older than the picker's, asked for by its address, is shown too.
$period_values = pg_tax_report_period_values($range, date('Y-m-d'));
if (!in_array($period['value'], $period_values, true)) {
    $period_values[] = $period['value'];
}

$period_options = '';
foreach ($period_values as $value) {
    if ($range === 'month') {
        $label = get_month_name_from_number(substr($value, 5, 2)) . ' ' . substr($value, 0, 4);
    } elseif ($range === 'quarter') {
        $label = lang(array('string' => 'Q{var:1} {var:2}', 'vars' => array(substr($value, 6, 1), substr($value, 0, 4))));
    } else {
        $label = $value;
    }

    $period_options .= '<option value="' . h($value) . '"' . (($value === $period['value']) ? ' selected' : '') . '>' . h($label) . '</option>';
}

$export_url = 'tax_report.php?' . h(http_build_query(array('range' => $range, 'period' => $period['value'], 'export' => 'csv')));

echo
pg_page_shell([
    'title' => lang('Tax Report'),
    'extra classes' => 'tax_report pg-measure-report',
    'icon' => 'orders',
    'heading' => lang('Tax Report'),
    'heading_description' => h(lang('The tax your orders charged and your refunds gave back, by country, tax name and rate.')),
    'cancel' => false,
    'help' => 'commerce-cont#tax-report',
]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            <form method="get" action="tax_report.php" class="pg-report-tools" id="tax_period">
                <span class="pg-report-field">
                    <label class="pg-report-label" for="range">' . lang('Period') . '</label>
                    <select class="form-control" id="range" name="range">' . $range_options . '</select>
                </span>
                <span class="pg-report-field">
                    <label class="visually-hidden" for="period">' . lang('Period') . '</label>
                    <select class="form-control" id="period" name="period">' . $period_options . '</select>
                </span>
                <button type="submit" class="pg-button pg-button-quiet"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>' . lang('Show') . '</button>
                <span class="pg-report-range"><i class="bi bi-calendar3" aria-hidden="true"></i>' . pg_report_view_range(get_absolute_time(array('timestamp' => strtotime($period['from']), 'type' => 'date')), get_absolute_time(array('timestamp' => strtotime($period['to']), 'type' => 'date'))) . '</span>
                <a class="pg-button pg-button-quiet ms-auto" href="' . $export_url . '"><i class="bi bi-filetype-csv" aria-hidden="true"></i>' . lang('CSV') . '</a>
            </form>

            <div class="mb-5">' . $output_figures . '</div>

            <section class="pg-card pg-report-frame">
                <div class="pg-report-frame-head"><h3 class="pg-report-frame-title">' . lang('By country, tax name and rate') . '</h3></div>
                <div class="pg-report-frame-body table-responsive">' . $output_table . '</div>
            </section>

            ' . ($figures['unnamed'] ? '<p class="small fg-secondary mt-5 mb-0" id="tax_report_unnamed">' . h($labels['unnamed']) . '</p>' : '') . '

            <p class="small fg-secondary my-5">' . lang('Completed orders by the day they were placed, after the order discount. A refund stands on the day it was made, also when its order is from an earlier period, so a period you filed does not change. An order cancelled by a refund therefore stays here in its own period; the Order Report leaves it out and takes no refunds off. Money put back on a gift card by hand is not kept with a day, so it is not taken off here.') . ' ' . lang('Goods exchanged for others count as refunded on the day the exchange order was made. A cancelled exchange counts nowhere, not in a period you filed either.') . ((defined('ERP_ENABLED') && ERP_ENABLED) ? ' ' . lang('Goods credited by a return invoice alone, with no refund recorded on the order, are not taken off here; the VAT report in Accounting takes them off.') : '') . '</p>
            <p class="small fg-secondary mb-5">' . lang('For an order without named taxes the tax in shipping and charges is counted when the report is read; it is not stored with the order. An amount taxed under two names stands in both rows and once in the total. Check the figures before you file.') . '</p>
        </div>
    </div>
</main>
<script>
(function () {
    var form = document.getElementById("tax_period");
    var range = document.getElementById("range");
    var period = document.getElementById("period");
    if (form && range && period) {
        // A new range lists its own periods: the current one is asked for.
        range.addEventListener("change", function () { period.disabled = true; form.submit(); });
        period.addEventListener("change", function () { form.submit(); });
    }
})();
</script>
' . output_footer();

$liveform->remove_form();
