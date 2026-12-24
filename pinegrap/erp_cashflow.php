<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the cash flow report screen.
 *
 * A period, a bucket size and optionally one till; the money in and out per
 * bucket with the running position, the same period till by till, and the
 * split by payment method. The address carries the whole state so a view can
 * be bookmarked. CSV of the period table.
 *
 * ?view=forecast is the other side: what the books say is still to come
 * over the next 30, 60 or 90 days (includes/erp/cash_forecast.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
if (!validate_erp_access($user, 'cash')) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
include_once('liveform.class.php');
$liveform = new liveform('erp_cashflow');

// Two views: what happened (the report below) and what is ahead (the
// forecast, includes/erp/cash_forecast.php), a segmented control at the
// start of the tools row.
$output_view_pills = function ($active) {
    return '<span class="pg-seg">
                    <a class="pg-seg-item' . (($active === 'flow') ? ' is-active" aria-current="page' : '') . '" href="erp_cashflow.php">' . lang('What happened') . '</a>
                    <a class="pg-seg-item' . (($active === 'forecast') ? ' is-active" aria-current="page' : '') . '" href="erp_cashflow.php?view=forecast">' . lang('What is ahead') . '</a>
                </span>';
};

// The address values a select of the tools row carries along when it
// sends its own form (the values of this request, as given).
$output_keep = function (array $keys) {
    $hidden = '';
    foreach ($keys as $key) {
        if (isset($_GET[$key]) && is_scalar($_GET[$key]) && ((string) $_GET[$key] !== '')) {
            $hidden .= '<input type="hidden" name="' . h($key) . '" value="' . h((string) $_GET[$key]) . '" />';
        }
    }

    return $hidden;
};

// A select of the tools row, sent on change: options => text.
$output_select = function ($id, $name, array $options, $current, $form = '') {
    $items = '';
    foreach ($options as $value => $text) {
        $items .= '<option value="' . h((string) $value) . '"' . (((string) $value === (string) $current) ? ' selected' : '') . '>' . h((string) $text) . '</option>';
    }

    return '<select class="form-control" id="' . h($id) . '" name="' . h($name) . '"' . (($form !== '') ? ' form="' . h($form) . '"' : '') . ' onchange="this.form.submit()">' . $items . '</select>';
};

if (($_GET['view'] ?? '') === 'forecast') {
    $forecast = erp_cash_forecast($_GET['horizon'] ?? 90);
    $kinds = erp_cash_forecast_kinds();
    $bucket_keys = array_keys($forecast['buckets']);

    // An empty bucket reads as a dash, as in the money in and out rows.
    $signed = function ($kurus) {
        $kurus = (int) $kurus;
        if ($kurus === 0) {
            return '<span class="fg-secondary">—</span>';
        }
        $class = ($kurus > 0) ? 'fg-success' : 'fg-danger';

        return '<span class="' . $class . '">' . h((($kurus > 0) ? '+' : '') . erp_money_out($kurus)) . '</span>';
    };

    $plain = function ($kurus) {
        return ((int) $kurus === 0) ? '<span class="fg-secondary">—</span>' : h(erp_money_out((int) $kurus));
    };

    // Column headings: past due, then each thirty days with its dates.
    $range_labels = array(30 => lang('1-30 days'), 60 => lang('31-60 days'), 90 => lang('61-90 days'));
    $output_heads = '';
    foreach ($forecast['buckets'] as $key => $bucket) {
        $caption = ($key === 'overdue') ? lang('Past due') : $range_labels[(int) substr($key, 1)];
        $dates = ($key === 'overdue') ? '' : '<div class="pg-text-meta fw-normal text-nowrap">'
            . h(prepare_form_data_for_output($bucket['start'], 'date', false) . ' – ' . prepare_form_data_for_output($bucket['end'], 'date', false)) . '</div>';
        $output_heads .= '<th class="text-end">' . h($caption) . $dates . '</th>';
    }

    $output_kind_rows = '';
    foreach ($kinds as $kind => $info) {
        $cells = '';
        foreach ($bucket_keys as $key) {
            $cells .= '<td class="text-end">' . $plain($forecast['kinds'][$kind][$key]) . '</td>';
        }
        $output_kind_rows .= '
                            <tr>
                                <th scope="row" class="fw-normal"><i class="bi ' . (($info['direction'] === 'in') ? 'bi-arrow-down-left fg-success' : 'bi-arrow-up-right fg-danger') . ' me-3" aria-hidden="true"></i>' . h($info['label']) . '</th>
                                ' . $cells . '
                                <td class="text-end fw-semibold">' . $plain($forecast['kinds'][$kind]['total']) . '</td>
                            </tr>';
    }

    $total_row = function ($label, $values, $format, $class = '') use ($bucket_keys) {
        $cells = '';
        foreach ($bucket_keys as $key) {
            $cells .= '<td class="text-end">' . $format($values[$key]) . '</td>';
        }

        return '
                            <tr class="' . $class . '">
                                <th scope="row"' . (($class !== '') ? '' : ' class="fw-normal"') . '>' . h($label) . '</th>
                                ' . $cells . '
                                <td class="text-end">' . $format($values['total']) . '</td>
                            </tr>';
    };

    $balance_out = function ($kurus) {
        return '<span class="' . (((int) $kurus < 0) ? 'fg-danger' : '') . '">' . h(erp_money_out((int) $kurus)) . '</span>';
    };

    $output_item_rows = '';
    foreach (array_slice($forecast['items'], 0, ERP_CASH_FORECAST_MAX_ITEMS) as $item) {
        $in = ($item['direction'] === 'in');
        $title = ((string) $item['title'] !== '') ? h((string) $item['title']) : '—';
        $output_item_rows .= '
                            <tr>
                                <td class="text-nowrap' . (($item['bucket'] === 'overdue') ? ' fg-danger' : '') . '">' . h(prepare_form_data_for_output((string) $item['date'], 'date', false)) . '</td>
                                <td>' . h($kinds[$item['kind']]['label']) . '</td>
                                <td>' . (((string) $item['url'] !== '') ? '<a class="pg-link-body-emphasis" href="' . h((string) $item['url']) . '">' . $title . '</a>' : $title) . '</td>
                                <td>' . h((string) $item['party']) . '</td>
                                <td class="text-end fg-success">' . ($in ? h(erp_money_out((int) $item['amount'])) : '') . '</td>
                                <td class="text-end fg-danger">' . ($in ? '' : h(erp_money_out((int) $item['amount']))) . '</td>
                            </tr>';
    }


    $notes = array(lang('Amounts past their date are counted as if they settled today. Draft invoices and cancelled documents are not counted.'));
    if ($forecast['cheque_tills'] > 0) {
        $notes[] = lang('The tills the cheques and notes are kept in are left out of the cash today; the cheques and notes are counted on their due dates instead.');
    }
    if ($forecast['foreign_tills'] > 0) {
        $notes[] = lang('Tills kept in another currency are not added into the cash today.');
    }
    if ($forecast['unpriced'] > 0) {
        $notes[] = lang(array('string' => '{var:1} repeating document(s) in another currency are left out: no exchange rate is recorded for today.', 'vars' => (int) $forecast['unpriced']));
    }
    if (count($forecast['items']) > ERP_CASH_FORECAST_MAX_ITEMS) {
        $notes[] = lang(array('string' => 'The list shows the first {var:1} of {var:2} movements; the table counts them all.', 'vars' => array(ERP_CASH_FORECAST_MAX_ITEMS, count($forecast['items']))));
    }

    $output_notes = '';
    foreach ($notes as $note) {
        $output_notes .= '<p class="mb-1">' . h($note) . '</p>';
    }

    $last_day = end($forecast['buckets'])['end'];

    // The summary figures as the report screens' cards.
    $output_figures = pg_report_figures_html(array(
        pg_report_view_figure(lang('Cash today'), erp_money_out($forecast['cash']), 'bi-safe', 'blue', prepare_form_data_for_output($forecast['today'], 'date', false)),
        pg_report_view_figure(lang('Expected in'), erp_money_out($forecast['in']['total']), 'bi-arrow-down-left', 'teal') + array('class' => 'fg-success'),
        pg_report_view_figure(lang('Expected out'), erp_money_out($forecast['out']['total']), 'bi-arrow-up-right', 'rose') + array('class' => 'fg-danger'),
        pg_report_view_figure(lang('Expected balance'), erp_money_out($forecast['position']['total']), 'bi-calendar-check', 'violet', prepare_form_data_for_output($last_day, 'date', false)) + array('class' => ($forecast['position']['total'] < 0) ? 'fg-danger' : ''),
    ));

    echo
    pg_page_shell(array(
            'title' => lang('Cash forecast'),
            'extra classes' => 'erp erp_cash pg-measure-report',
            'icon' => 'erp',
            'heading' => lang('Cash forecast'),
            'heading_description' => lang('What the books say will come in and go out over the coming days: open invoices, unpaid expenses, repeating documents and cheques on their due dates, and where the tills would stand.'),
            'cancel' => array('enable' => 'true', 'url' => 'erp_cash.php', 'title' => lang('Cash and Bank')),
            'breadcrumb' => array(
                array('label' => lang('Cash and Bank'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_cash.php'),
                array('label' => lang('Cash forecast')),
            ),
        )) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            <form method="get" action="erp_cashflow.php" class="pg-report-tools disable_shortcut">
                ' . $output_view_pills('forecast') . '
                <input type="hidden" name="view" value="forecast" />
                <span class="pg-report-field">
                    <label class="pg-report-label" for="horizon">' . lang('Period') . '</label>
                    ' . $output_select('horizon', 'horizon', erp_cash_forecast_horizons(), (string) $forecast['horizon']) . '
                </span>
            </form>

            <div class="pg-report-view">' . $output_figures . '</div>

            <section class="pg-card pg-report-frame">
                <div class="pg-report-frame-head"><h3 class="pg-report-frame-title">' . h(erp_cash_forecast_horizons()[$forecast['horizon']]) . '</h3></div>
                <div class="pg-report-frame-body">
                    <table class="pg-report-table">
                        <thead>
                            <tr>
                                <th scope="col">' . lang('Type') . '</th>
                                ' . $output_heads . '
                                <th class="text-end">' . lang('Total') . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $output_kind_rows . '
                        </tbody>
                        <tfoot>'
                            . $total_row(lang('Money in'), $forecast['in'], $plain)
                            . $total_row(lang('Money out'), $forecast['out'], $plain)
                            . $total_row(lang('Net change'), $forecast['net'], $signed)
                            . $total_row(lang('Expected balance'), $forecast['position'], $balance_out, 'pg-report-total') . '
                        </tfoot>
                    </table>
                </div>
                <div class="pg-report-frame-note px-7 py-5">' . $output_notes . '</div>
            </section>

            <section class="pg-card pg-report-frame">
                <div class="pg-report-frame-head"><h3 class="pg-report-frame-title">' . lang('Expected movements') . '</h3></div>
                <div class="pg-report-frame-body">' . (($output_item_rows === '')
                    // In the table's place: a row spanning every column sat
                    // in the middle of a table wider than a phone, cut off.
                    ? '<p class="text-center fg-secondary py-7 px-7 mb-0">' . lang('Nothing is due in this period.') . '</p>'
                    : '
                    <table class="pg-report-table">
                        <thead>
                            <tr>
                                <th>' . lang('Due date') . '</th>
                                <th>' . lang('Type') . '</th>
                                <th>' . lang('Document') . '</th>
                                <th>' . lang('Account') . '</th>
                                <th class="text-end">' . lang('In') . '</th>
                                <th class="text-end">' . lang('Out') . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $output_item_rows . '
                        </tbody>
                    </table>') . '
                </div>
            </section>
        </div>
    </div>
</main>
' .
    output_footer();

    $liveform->remove_form();
    exit();
}

// The quick ranges of the toolbar's period select. A range picked there
// arrives as ?range=<key> and stands for both ends of the period; it is
// written into from/to before they are read, so everything below (and the
// values the bucket select carries along) sees an ordinary from/to.
$quick_ranges = array(
    'this_month' => array(lang('This month'), date('Y-m-01'), date('Y-m-d')),
    'last_month' => array(lang('Last month'), date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))),
    'last_90' => array(lang('Last 90 days'), date('Y-m-d', strtotime('-89 days')), date('Y-m-d')),
    'this_year' => array(lang('This year'), date('Y-01-01'), date('Y-m-d')),
);
$quick_key = is_string($_GET['range'] ?? null) ? $_GET['range'] : '';
if (isset($quick_ranges[$quick_key])) {
    $_GET['from'] = $quick_ranges[$quick_key][1];
    $_GET['to'] = $quick_ranges[$quick_key][2];
}

$options = erp_cashflow_options(array(
    'from' => $_GET['from'] ?? '',
    'to' => $_GET['to'] ?? '',
    'group' => $_GET['group'] ?? '',
    'till' => $_GET['till'] ?? 0,
));

$report = erp_cashflow_report($options);

$query_base = 'from=' . $options['from'] . '&to=' . $options['to'] . '&till=' . $options['till'];
$query = $query_base . '&group=' . $options['group'];

// The file: the period table, written before any page output.
if (!empty($_GET['csv'])) {
    $csv = erp_cashflow_csv($report, $options);
    pg_list_excel_capture(erp_cashflow_csv_types($report), lang('Cash flow'));

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="cashflow_' . $options['from'] . '_' . $options['to'] . '.csv"');
    header('Cache-Control: no-store');

    erp_export_write_csv($csv['columns'], $csv['rows'], 'php://output');
    exit();
}

$tills = erp_cashflow_tills();
$by_till = erp_cashflow_by_till($options);
$by_method = erp_cashflow_by_method($options);
$groups = erp_cashflow_groups();

$kind_labels = array(
    'cash' => lang('Cash'),
    'bank' => lang('Bank'),
    'pos' => lang('Card terminal'),
    'credit_card' => lang('Credit card'),
);

$money = function ($kurus, $muted_zero = true) {
    $kurus = (int) $kurus;
    $class = ($kurus === 0 && $muted_zero) ? ' fg-secondary' : '';

    return '<span class="' . trim($class) . '">' . h(erp_money_out($kurus)) . '</span>';
};

$signed = function ($kurus) {
    $kurus = (int) $kurus;
    $class = ($kurus > 0) ? 'fg-success' : (($kurus < 0) ? 'fg-danger' : 'fg-secondary');

    return '<span class="' . $class . '">' . h((($kurus > 0) ? '+' : '') . erp_money_out($kurus)) . '</span>';
};

// ----------------------------------------------------------------- toolbar

$output_till_options = '<option value="0"' . (((int) $options['till'] === 0) ? ' selected' : '') . '>' . lang('All tills') . '</option>';
foreach ($tills as $till) {
    $output_till_options .= '<option value="' . (int) $till['id'] . '"' . (((int) $options['till'] === (int) $till['id']) ? ' selected' : '') . '>' . h($till['name']) . (((int) $till['is_active'] === 1) ? '' : ' (' . lang('passive') . ')') . '</option>';
}

$period_text = prepare_form_data_for_output($options['from'], 'date', false) . ' – ' . prepare_form_data_for_output($options['to'], 'date', false);

// Bucket and period as two selects that keep each other and the till,
// each sending a form of its own (the form attribute) from inside the
// tools row. A period that is not one of the quick ranges is listed by its
// dates.
$output_group_filter = $output_select('group', 'group', $groups, (string) $options['group'], 'erp_cashflow_group');

$period_options = array();
$period_current = '';
foreach ($quick_ranges as $key => $range) {
    $period_options[$key] = $range[0];
    if (($options['from'] === $range[1]) && ($options['to'] === $range[2])) {
        $period_current = $key;
    }
}
if ($period_current === '') {
    $period_options = array('' => $period_text) + $period_options;
}
$output_period_filter = $output_select('range', 'range', $period_options, $period_current, 'erp_cashflow_range');

// ------------------------------------------------------------ period rows
$output_rows = '';

foreach ($report['rows'] as $row) {
    $quiet = ($row['count'] === 0) && ($row['difference'] === 0);

    $output_rows .= '
                            <tr' . ($quiet ? ' class="fg-secondary"' : '') . '>
                                <td class="align-middle text-nowrap" data-sort="' . h(str_replace('-', '', (string) $row['start'])) . '">' . h($row['label']) . '</td>
                                <td class="align-middle text-end" data-sort="' . (int) $row['in'] . '">' . $money($row['in']) . '</td>
                                <td class="align-middle text-end" data-sort="' . (int) $row['out'] . '">' . $money($row['out']) . '</td>
                                <td class="align-middle text-end" data-sort="' . (int) $row['net'] . '">' . $signed($row['net']) . '</td>'
                                . ($report['has_difference'] ? '
                                <td class="align-middle text-end" data-sort="' . (int) $row['difference'] . '">' . $signed($row['difference']) . '</td>' : '') . '
                                <td class="align-middle text-end" data-sort="' . (int) $row['count'] . '">' . (($row['count'] === 0) ? '—' : pg_format_number($row['count'], 0)) . '</td>
                                <td class="align-middle text-end fw-bold' . (($row['balance'] < 0) ? ' fg-danger' : '') . '" data-sort="' . (int) $row['balance'] . '">' . h(erp_money_out($row['balance'])) . '</td>
                            </tr>';
}

// -------------------------------------------------------------- till rows
$output_till_rows = '';

foreach ($by_till as $row) {
    $name = h($row['name']) . (($row['is_active']) ? '' : ' <span class="badge theme-secondary">' . lang('passive') . '</span>');
    $note = (!$row['in_base']) ? '<div class="pg-text-meta fg-secondary">' . h(lang(array('string' => 'Kept in {var:1}; movements at their booked base value, the opening figure left out.', 'vars' => $row['currency']))) . '</div>' : '';

    $output_till_rows .= '
                            <tr>
                                <td class="align-middle"><a href="edit_erp_till.php?id=' . (int) $row['id'] . '" class="pg-link-body-emphasis">' . $name . '</a>' . $note . '</td>
                                <td class="align-middle">' . h($kind_labels[$row['kind']] ?? $row['kind']) . '</td>
                                <td class="align-middle text-end" data-sort="' . (int) $row['opening'] . '">' . h(erp_money_out($row['opening'])) . '</td>
                                <td class="align-middle text-end" data-sort="' . (int) $row['in'] . '">' . $money($row['in']) . '</td>
                                <td class="align-middle text-end" data-sort="' . (int) $row['out'] . '">' . $money($row['out']) . '</td>
                                <td class="align-middle text-end" data-sort="' . (int) $row['net'] . '">' . $signed($row['net']) . '</td>
                                <td class="align-middle text-end" data-sort="' . (int) $row['count'] . '">' . (($row['count'] === 0) ? '—' : pg_format_number($row['count'], 0)) . '</td>
                                <td class="align-middle text-end fw-bold' . (($row['closing'] < 0) ? ' fg-danger' : '') . '" data-sort="' . (int) $row['closing'] . '">' . h(erp_money_out($row['closing'])) . '</td>
                            </tr>';
}

// An empty table says so in its place: a message row spanning every column
// sat in the middle of a table wider than a phone and was cut off.
$output_empty = function ($text) {
    return '<p class="text-center fg-secondary py-7 px-7 mb-0">' . $text . '</p>';
};

// ------------------------------------------------------------ method rows
$output_method_rows = '';

foreach ($by_method as $row) {
    $output_method_rows .= '
                            <tr>
                                <td class="align-middle">' . h($row['label']) . '</td>
                                <td class="align-middle text-end" data-sort="' . (int) $row['in'] . '">' . $money($row['in']) . '</td>
                                <td class="align-middle text-end" data-sort="' . (int) $row['out'] . '">' . $money($row['out']) . '</td>
                                <td class="align-middle text-end" data-sort="' . (int) ($row['in'] - $row['out']) . '">' . $signed($row['in'] - $row['out']) . '</td>
                                <td class="align-middle text-end" data-sort="' . (int) $row['count'] . '">' . pg_format_number($row['count'], 0) . '</td>
                            </tr>';
}


// -------------------------------------------------------------- footnotes
$notes = array();

if ($options['trimmed']) {
    $notes[] = lang(array('string' => 'The report covers at most {var:1} days at a time.', 'vars' => ERP_CASHFLOW_MAX_DAYS));
}
if ((int) $options['till'] === 0) {
    $notes[] = lang('Transfers between your own tills are left out of the figures above; they appear in the table by till, where they are real movements.');
}
if ($report['has_difference']) {
    $notes[] = lang('The exchange difference is what the rate did in transfers between tills of two currencies. It is neither money in nor money out, and it is counted in the balance.');
}
if ($report['foreign_tills'] > 0) {
    $notes[] = lang('Tills kept in another currency are counted at the base value each movement was booked at; their opening figures are not added in.');
}
if (!$options['group_chosen']) {
    $notes[] = lang(array('string' => 'The bucket size was picked from the length of the period ({var:1} days).', 'vars' => (int) $options['days']));
}

$output_notes = '';
foreach ($notes as $note) {
    $output_notes .= '<p class="mb-1">' . h($note) . '</p>';
}

// The summary figures as the report screens' cards.
$net_class = ($report['net'] > 0) ? 'fg-success' : (($report['net'] < 0) ? 'fg-danger' : 'fg-secondary');
$output_figures = pg_report_figures_html(array_merge(array(
    pg_report_view_figure(lang('Opening'), erp_money_out($report['opening']), 'bi-door-open', 'blue', prepare_form_data_for_output($options['from'], 'date', false)),
    pg_report_view_figure(lang('Money in'), erp_money_out($report['in']), 'bi-arrow-down-left', 'teal') + array('class' => 'fg-success'),
    pg_report_view_figure(lang('Money out'), erp_money_out($report['out']), 'bi-arrow-up-right', 'rose') + array('class' => 'fg-danger'),
    pg_report_view_figure(lang('Net change'), (($report['net'] > 0) ? '+' : '') . erp_money_out($report['net']), 'bi-plus-slash-minus', 'amber', lang(array('string' => '{var:1} movement(s)', 'vars' => (int) $report['count']))) + array('class' => $net_class),
), $report['has_difference'] ? array(
    pg_report_view_figure(lang('Exchange difference'), (($report['difference'] > 0) ? '+' : '') . erp_money_out($report['difference']), 'bi-currency-exchange', 'teal')
        + array('class' => ($report['difference'] > 0) ? 'fg-success' : (($report['difference'] < 0) ? 'fg-danger' : 'fg-secondary')),
) : array(), array(
    pg_report_view_figure(lang('Closing'), erp_money_out($report['closing']), 'bi-door-closed', 'violet', prepare_form_data_for_output($options['to'], 'date', false)) + array('class' => ($report['closing'] < 0) ? 'fg-danger' : ''),
)));

echo
pg_page_shell(array(
        'title' => lang('Cash flow'),
        'extra classes' => 'erp erp_cash pg-measure-report',
        'icon' => 'erp',
        'heading' => lang('Cash flow'),
        'heading_description' => lang('What came into the tills and what went out over a period, in the base currency, and where the position stood.'),
        'cancel' => array('enable' => 'true', 'url' => 'erp_cash.php', 'title' => lang('Cash and Bank')),
        'breadcrumb' => array(
            array('label' => lang('Cash and Bank'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_cash.php'),
            array('label' => lang('Cash flow')),
        ),
    )) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            <form method="get" action="erp_cashflow.php" class="pg-report-tools disable_shortcut" id="erp_cashflow_period">
                ' . $output_view_pills('flow') . '
                <input type="hidden" name="group" value="' . h($options['group_chosen'] ? $options['group'] : '') . '" />
                <span class="pg-report-field">
                    <label class="pg-report-label" for="group">' . lang('Bucket') . '</label>
                    ' . $output_group_filter . '
                </span>
                <span class="pg-report-field">
                    <label class="pg-report-label" for="range">' . lang('Period') . '</label>
                    ' . $output_period_filter . '
                </span>
                <span class="pg-report-field">
                    <label class="pg-report-label" for="from">' . lang('Start') . '</label>
                    <input type="date" data-pg-date class="form-control" id="from" name="from" value="' . h($options['from']) . '" max="' . h(date('Y-m-d')) . '" />
                </span>
                <span class="pg-report-field">
                    <label class="pg-report-label" for="to">' . lang('End') . '</label>
                    <input type="date" data-pg-date class="form-control" id="to" name="to" value="' . h($options['to']) . '" max="' . h(date('Y-m-d')) . '" />
                </span>
                <span class="pg-report-field">
                    <label class="visually-hidden" for="till">' . lang('Till') . '</label>
                    <select class="form-control" id="till" name="till">' . $output_till_options . '</select>
                </span>
                <button type="submit" class="pg-button pg-button-quiet"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>' . lang('Show') . '</button>
                <a class="pg-button pg-button-quiet ms-auto" href="erp_cashflow.php?' . h($query) . '&amp;csv=1"><i class="bi bi-filetype-csv" aria-hidden="true"></i>' . lang('Download CSV') . '</a>
                ' . pg_list_excel_link('erp_cashflow.php?' . $query . '&csv=1', 'pg-button pg-button-quiet') . '
            </form>
            <form method="get" action="erp_cashflow.php" class="disable_shortcut" id="erp_cashflow_group">' . $output_keep(array('from', 'to', 'till')) . '</form>
            <form method="get" action="erp_cashflow.php" class="disable_shortcut" id="erp_cashflow_range">' . $output_keep(array('from', 'to', 'till', 'group')) . '</form>

            <div class="pg-report-view">' . $output_figures . '</div>

            <section class="pg-card pg-report-frame">
                <div class="pg-report-frame-head">
                    <h3 class="pg-report-frame-title">' . h($groups[$options['group']]) . '</h3>
                    <span class="pg-report-frame-note">' . h($period_text) . '</span>
                </div>
                <div class="pg-report-frame-body">
                    <table class="pg-report-table" data-pg-sort>
                        <thead>
                            <tr>
                                <th>' . lang('Period') . '</th>
                                <th class="text-end">' . lang('Money in') . '</th>
                                <th class="text-end">' . lang('Money out') . '</th>
                                <th class="text-end">' . lang('Net change') . '</th>'
                                . ($report['has_difference'] ? '
                                <th class="text-end">' . lang('Exchange difference') . '</th>' : '') . '
                                <th class="text-end">' . lang('Movements') . '</th>
                                <th class="text-end">' . lang('Balance') . '</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="pg-report-l1" data-pg-sort-fixed="top">
                                <td>' . lang('Opening Balance') . '</td>
                                <td colspan="' . ($report['has_difference'] ? 5 : 4) . '"></td>
                                <td class="text-end">' . h(erp_money_out($report['opening'])) . '</td>
                            </tr>' . $output_rows . '
                        </tbody>
                        <tfoot>
                            <tr class="pg-report-total">
                                <td>' . lang('Total') . '</td>
                                <td class="text-end">' . h(erp_money_out($report['in'])) . '</td>
                                <td class="text-end">' . h(erp_money_out($report['out'])) . '</td>
                                <td class="text-end">' . $signed($report['net']) . '</td>'
                                . ($report['has_difference'] ? '
                                <td class="text-end">' . $signed($report['difference']) . '</td>' : '') . '
                                <td class="text-end">' . pg_format_number($report['count'], 0) . '</td>
                                <td class="text-end">' . h(erp_money_out($report['closing'])) . '</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                ' . (($output_notes !== '') ? '<div class="pg-report-frame-note px-7 py-5">' . $output_notes . '</div>' : '') . '
            </section>

            <div class="row g-5">
                <div class="col-12 2xl:col-8">
                    <section class="pg-card pg-report-frame">
                        <div class="pg-report-frame-head"><h3 class="pg-report-frame-title">' . lang('By till') . '</h3></div>
                        <div class="pg-report-frame-body">' . (($output_till_rows === '') ? $output_empty(lang('There are no tills yet.')) : '
                            <table class="pg-report-table" data-pg-sort>
                                <thead>
                                    <tr>
                                        <th>' . lang('Till') . '</th>
                                        <th>' . lang('Type') . '</th>
                                        <th class="text-end">' . lang('Opening') . '</th>
                                        <th class="text-end">' . lang('Money in') . '</th>
                                        <th class="text-end">' . lang('Money out') . '</th>
                                        <th class="text-end">' . lang('Net change') . '</th>
                                        <th class="text-end">' . lang('Movements') . '</th>
                                        <th class="text-end">' . lang('Closing') . '</th>
                                    </tr>
                                </thead>
                                <tbody>' . $output_till_rows . '
                                </tbody>
                            </table>') . '
                        </div>
                        ' . (((int) $options['till'] === 0) ? '<p class="pg-report-frame-note px-7 py-5 mb-0">' . lang('Transfers are counted here: what left one till arrived in another.') . '</p>' : '') . '
                    </section>
                </div>
                <div class="col-12 2xl:col-4">
                    <section class="pg-card pg-report-frame">
                        <div class="pg-report-frame-head"><h3 class="pg-report-frame-title">' . lang('By payment method') . '</h3></div>
                        <div class="pg-report-frame-body">' . (($output_method_rows === '') ? $output_empty(lang('No movements in this period.')) : '
                            <table class="pg-report-table" data-pg-sort>
                                <thead>
                                    <tr>
                                        <th>' . lang('Payment method') . '</th>
                                        <th class="text-end">' . lang('In') . '</th>
                                        <th class="text-end">' . lang('Out') . '</th>
                                        <th class="text-end">' . lang('Net change') . '</th>
                                        <th class="text-end">#</th>
                                    </tr>
                                </thead>
                                <tbody>' . $output_method_rows . '
                                </tbody>
                            </table>') . '
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </div>
</main>
' . get_date_picker_format() . pg_fields_script() .
output_footer();

$liveform->remove_form();
