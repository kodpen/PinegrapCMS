<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Customers report: repeat purchase, value per customer, first-time against
 * returning customers by month, cohorts, the groups by fixed bounds and the
 * top customers. Everything is read from the summary the general job
 * rebuilds (includes/fn/customer_values.php); this screen sums no order.
 * Names are read from the orders when shown, and only for a reader who may
 * read contacts. The Rhythm part (includes/fn/customer_rhythm_report.php)
 * reads the customer_rhythm rows and summary the same job keeps.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();

validate_ecommerce_report_access();

if (!ECOMMERCE) {
    output_error(lang('Commerce is not enabled on this site.'));
}

$period = pg_customer_value_period_pick(
    isset($_GET['period']) ? $_GET['period'] : null,
    $_SESSION['software']['ecommerce']['view_customer_report']['period'] ?? null
);
$_SESSION['software']['ecommerce']['view_customer_report']['period'] = $period;

$summary = pg_customer_value_summary();
$symbol = BASE_CURRENCY_SYMBOL;
$may_see_names = (bool) validate_contacts_access($user, true);
$may_make_groups = pg_customer_value_may_make_groups($user);
$rhythm_ready = pg_customer_rhythm_ready();
$part = ($rhythm_ready && (($_GET['part'] ?? '') === 'rhythm')) ? 'rhythm' : 'value';
$rhythm_stage = pg_customer_rhythm_stage_pick($_GET['stage'] ?? '');
$rhythm_refused = null;

include_once('liveform.class.php');
$liveform_customer_report = new liveform('view_customer_report');

// The Rhythm part's settings: Manager and above.
if (($_SERVER['REQUEST_METHOD'] === 'POST') && isset($_POST['rhythm_settings'])) {
    validate_token_field();

    if (!$rhythm_ready || !pg_customer_rhythm_may_change($user)) {
        output_error(lang('Access denied.'), 403);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_closed_periods.php');
    $rhythm_settings = pg_customer_rhythm_settings_from_post($_POST);
    // A form opened before it had the list posts none and leaves it as it is.
    $closed_before = pg_shop_closed_periods();
    $closed_posted = isset($_POST['closed_periods']) ? pg_shop_closed_periods_from_post($_POST['closed'] ?? array()) : array('periods' => $closed_before, 'rows' => array());

    if ($closed_posted['rows']) {
        // Nothing is saved; the form is drawn again as it was typed.
        $rhythm_refused = array('settings' => $rhythm_settings, 'rows' => $closed_posted['rows']);
        $part = 'rhythm';
    } else {
        if (!pg_config_text_save('shop_closed_periods', pg_shop_closed_periods_encode($closed_posted['periods']))
            || !pg_config_text_save('customer_rhythm_settings', pg_customer_rhythm_settings_encode($rhythm_settings))) {
            output_error(lang('Query failed.'));
        }

        log_activity(lang('order rhythm settings were changed'), $_SESSION['sessionusername']);
        $liveform_customer_report->add_notice(lang('The rhythm settings have been saved.')
            . (pg_shop_closed_differs($closed_before, $closed_posted['periods'], time()) ? ' ' . lang('The stages are counted anew with the changed closed periods in the next nightly run; flows and webhooks are not told.') : ''));

        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/view_customer_report.php?part=rhythm');
        exit();
    }
}

// "Make a contact group" on a cell: a group filled by the rules that stand
// for the cell, then the group editor opened on it.
if (($_SERVER['REQUEST_METHOD'] === 'POST') && ($rhythm_refused === null)) {
    validate_token_field();

    $cell = pg_customer_value_cell_from($_POST['make_group'] ?? null);

    if (!$may_make_groups || ($cell === null)) {
        log_activity(lang('access denied to add contact group'), $_SESSION['sessionusername']);
        output_error(lang('Access denied.'));
    }

    $group_id = pg_customer_value_group_create($user, $cell[0], $cell[1]);

    if ($group_id < 1) {
        output_error('Query failed.');
    }

    $liveform_edit_contact_group = new liveform('edit_contact_group', $group_id);
    $liveform_edit_contact_group->add_notice(lang('The contact group has been created. It is filled by rules that count every order but a cart, by contact, so its size can differ from the cell of the report.'));

    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/edit_contact_group.php?id=' . $group_id);
    exit();
}

// The top customers as a CSV, names included: only for a reader who may
// read contacts.
if (($_GET['csv'] ?? '') === 'top') {
    if (!$may_see_names) {
        output_error(lang('Access denied.'), 403);
    }

    if ($summary === null) {
        output_error(lang('The figures are worked out from your orders by the scheduled jobs. They appear here after the next run.'));
    }

    $names = pg_customer_value_order_names(array_merge(
        array_column((array) $summary['top']['all'], 0),
        array_column((array) $summary['top']['year'], 0)
    ));

    pg_list_excel_capture(array('rank' => 'number', 'last_order_number' => 'number', 'orders' => 'number', 'value' => 'money'), lang('Top customers'));
    pg_csv_download_start('top_customers.csv');
    print implode("\n", pg_customer_value_top_csv($summary, $names)) . "\n";
    exit();
}

// A stage's customers as a CSV, names included: only for a reader who may
// read contacts.
if (($_GET['csv'] ?? '') === 'rhythm') {
    if (!$rhythm_ready || !$may_see_names) {
        output_error(lang('Access denied.'), 403);
    }

    pg_list_excel_capture(array('orders' => 'number', 'interval_days' => 'number', 'days_since_last_order' => 'number', 'chance' => 'number', 'expected_value' => 'money'), lang('Order rhythm'));
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/export_hold.php');
    pg_export_hold_start();

    echo "\xEF\xBB\xBF";
    pg_customer_rhythm_csv_print($rhythm_stage, $user);

    pg_export_hold_send(pg_csv_download_headers('customer_rhythm' . (($rhythm_stage !== '') ? '_' . $rhythm_stage : '') . '.csv'));
    exit();
}

$output_periods = '';

foreach (pg_customer_value_periods() as $key => $label) {
    // Numeric keys ('12') are integers in a PHP array.
    $current = ((string) $key === $period);
    $output_periods .= '<a class="pg-seg-item' . ($current ? ' is-active" aria-current="true"' : '"') . ' href="view_customer_report.php?period=' . h($key) . '">' . h($label) . '</a>';
}

$output_notices = $liveform_customer_report->output_notices();

if ($rhythm_refused !== null) {
    $output_notices .= '<div class="alert theme-danger" role="alert">' . h(lang('The rhythm settings were not saved: a closed period needs a correction.')) . ' <a href="#pg_closed_periods">' . h(lang('Closed periods')) . '</a></div>';
}

// Until the first rebuild has finished the screen says how far it is.
if (($summary === null) && ($part === 'value')) {
    list(, $pass) = pg_customer_value_pass_read();

    if ((int) $pass['started'] > 0) {
        $output_notices .= '<div class="alert theme-info">' . h(lang(array('string' => 'The figures are being worked out from your orders: {var:1} of {var:2} orders read. They appear here when every order has been read.', 'vars' => array(pg_format_number((int) $pass['done'], 0), pg_format_number((int) $pass['total'], 0))))) . '</div>';
    } else {
        $output_notices .= '<div class="alert theme-info">' . h(lang('The figures are worked out from your orders by the scheduled jobs. They appear here after the next run.')) . '</div>';
    }
}

$output_as_of = '';
$output_sections = '';
$report_view = null;

if ($part === 'rhythm') {
    $rhythm_summary = pg_customer_rhythm_summary();

    if ($rhythm_summary !== null) {
        $output_as_of = h(lang(array('string' => 'As of {var:1}', 'vars' => strip_tags(get_absolute_time(array('timestamp' => (int) $rhythm_summary['at']))))));
    }

    $output_sections = pg_customer_rhythm_report_html($user, $rhythm_stage, $may_see_names, $rhythm_refused);
} elseif ($summary !== null) {
    $output_as_of = h(lang(array('string' => 'As of {var:1}', 'vars' => strip_tags(get_absolute_time(array('timestamp' => (int) $summary['at']))))));

    if (pg_customer_value_too_little($summary)) {
        $output_notices .= '<div class="alert theme-warning">' . h(lang('There are too few customers yet for these figures to say much. They fill in as orders come in.')) . '</div>';
    }

    $tile = isset($summary['tiles'][$period]) ? $summary['tiles'][$period] : array(0, 0, 0, 0, 0.0);
    $months = pg_customer_value_period_months($summary, $period);

    $report_view = array(
        'figures' => pg_customer_value_figures($tile, $symbol),
        'chart' => pg_customer_value_month_chart($months, $symbol),
        'strings' => pg_report_view_strings(),
    );

    // By month: first-time against returning customers.
    $rows = '';
    $foot = array(0, 0, 0, 0);

    foreach (array_reverse($months, true) as $key => $row) {
        $rows .= '<tr>
            <th scope="row" class="fw-normal">' . h(pg_customer_value_month_name($key)) . '</th>
            <td class="text-end">' . pg_format_number($row[0], 0) . '</td>
            <td class="text-end">' . h(pg_report_view_money($row[1], $symbol)) . '</td>
            <td class="text-end">' . pg_format_number($row[2], 0) . '</td>
            <td class="text-end">' . h(pg_report_view_money($row[3], $symbol)) . '</td>
            <td class="text-end">' . h(pg_report_view_money($row[1] + $row[3], $symbol)) . '</td>
        </tr>';

        foreach ($foot as $i => $sum) {
            $foot[$i] = $sum + $row[$i];
        }
    }

    $output_sections .= '
        <section class="pg-card pg-report-frame" aria-labelledby="pg_customer_months_title">
            <div class="pg-report-frame-head"><h3 class="pg-report-frame-title" id="pg_customer_months_title">' . h(lang('By month')) . '</h3><span class="pg-report-frame-note">' . h(lang('A first-time order is a customer\'s first order ever; every later order is a returning one.')) . '</span></div>
            <div class="pg-report-frame-body">
                <table class="pg-report-table">
                    <thead><tr>
                        <th>' . h(lang('Month')) . '</th>
                        <th class="text-end">' . h(lang('First-time orders')) . '</th>
                        <th class="text-end">' . h(lang('First-time value')) . '</th>
                        <th class="text-end">' . h(lang('Returning orders')) . '</th>
                        <th class="text-end">' . h(lang('Returning value')) . '</th>
                        <th class="text-end">' . h(lang('Total')) . '</th>
                    </tr></thead>
                    <tbody>' . $rows . '</tbody>
                    <tfoot><tr class="pg-report-total">
                        <th scope="row">' . h(lang('Total')) . '</th>
                        <td class="text-end">' . pg_format_number($foot[0], 0) . '</td>
                        <td class="text-end">' . h(pg_report_view_money($foot[1], $symbol)) . '</td>
                        <td class="text-end">' . pg_format_number($foot[2], 0) . '</td>
                        <td class="text-end">' . h(pg_report_view_money($foot[3], $symbol)) . '</td>
                        <td class="text-end">' . h(pg_report_view_money($foot[1] + $foot[3], $symbol)) . '</td>
                    </tr></tfoot>
                </table>
            </div>
        </section>';

    // Cohorts: of the customers who first ordered in a month, the share who
    // ordered again in each of the twelve months after it.
    $heads = '';

    for ($k = 1; $k <= 12; $k++) {
        $heads .= '<th class="text-end">' . $k . '</th>';
    }

    $rows = '';

    foreach (pg_customer_value_cohort_rows($summary, 12) as $row) {
        $cells = '';

        foreach ($row['shares'] as $share) {
            $cells .= '<td class="text-end">' . (($share === null) ? '' : h($share)) . '</td>';
        }

        $rows .= '<tr><th scope="row" class="fw-normal">' . h(pg_customer_value_month_name($row['month'])) . '</th><td class="text-end">' . pg_format_number($row['size'], 0) . '</td>' . $cells . '</tr>';
    }

    $output_sections .= '
        <section class="pg-card pg-report-frame" aria-labelledby="pg_customer_cohorts_title">
            <div class="pg-report-frame-head"><h3 class="pg-report-frame-title" id="pg_customer_cohorts_title">' . h(lang('Cohorts')) . '</h3><span class="pg-report-frame-note">' . h(lang('The share of each month\'s new customers who ordered again, 1 to 12 months after their first order.')) . '</span></div>
            <div class="pg-report-frame-body">
                <table class="pg-report-table">
                    <thead><tr><th>' . h(lang('First order')) . '</th><th class="text-end">' . h(lang('Customers')) . '</th>' . $heads . '</tr></thead>
                    <tbody>' . $rows . '</tbody>
                </table>
            </div>
        </section>';

    // Groups by fixed bounds: the last order's age against the number of
    // orders, all time.
    $ages = pg_customer_value_age_labels();
    $group_names = pg_customer_value_group_names();
    $band_labels = pg_customer_value_band_labels();
    $rows = '';

    foreach ($ages as $age => $label) {
        $cells = '';

        for ($band = 0; $band <= 2; $band++) {
            $cell = isset($summary['cells'][$age][$band]) ? $summary['cells'][$age][$band] : array(0, 0);
            $cells .= '<td class="text-end" data-label="' . h($band_labels[$band]) . '"><span class="d-block">' . h(lang(array('string' => '{var:1} customer{suffix:1}', 'vars' => pg_format_number((int) $cell[0], 0), 'suffix' => ((int) $cell[0] == 1) ? '' : 's'))) . '</span>'
                . '<small class="fg-secondary">' . h(pg_report_view_money((int) $cell[1], $symbol)) . ' · ' . h($group_names[pg_customer_value_cell_group($age, $band)]) . '</small>'
                . ($may_make_groups ? '<button type="submit" name="make_group" value="' . $age . '-' . $band . '" class="pg-button pg-button-quiet pg-button-sm d-block ms-auto pg-customer-group-make" aria-label="' . h(lang('Make a contact group') . ': ' . pg_customer_value_cell_group_name($age, $band)) . '"><i class="bi bi-people me-1" aria-hidden="true"></i>' . h(lang('Make a contact group')) . '</button>' : '')
                . '</td>';
        }

        $rows .= '<tr><th scope="row" class="fw-normal">' . h($label) . '</th>' . $cells . '</tr>';
    }

    $legend = array();

    foreach (pg_customer_value_group_bounds() as $key => $bounds) {
        $legend[] = '<span><strong>' . h($group_names[$key]) . '</strong>: ' . h($bounds) . '</span>';
    }

    $output_sections .= '
        <section class="pg-card pg-report-frame" aria-labelledby="pg_customer_groups_title">
            <div class="pg-report-frame-head"><h3 class="pg-report-frame-title" id="pg_customer_groups_title">' . h(lang('Customer groups')) . '</h3><span class="pg-report-frame-note">' . h(lang('Every customer of all time, by the age of their last order and their number of orders. The bounds are fixed: 30, 90, 180 and 365 days; 1, 2 to 3, and 4 or more orders.')) . '</span></div>
            <div class="pg-report-frame-body">
                ' . ($may_make_groups ? '<form action="view_customer_report.php" method="post">' . get_token_field() : '') . '
                <table class="pg-report-table pg-customer-groups">
                    <thead><tr><th>' . h(lang('Last order')) . '</th><th class="text-end">' . h($band_labels[0]) . '</th><th class="text-end">' . h($band_labels[1]) . '</th><th class="text-end">' . h($band_labels[2]) . '</th></tr></thead>
                    <tbody>' . $rows . '</tbody>
                </table>
                ' . ($may_make_groups ? '</form>' : '') . '
                <p class="small fg-secondary m-3 pg-customer-group-terms">' . implode('<span class="pg-customer-group-sep"> · </span>', $legend) . '</p>
                ' . ($may_make_groups ? '<p class="small fg-secondary m-3">' . h(lang('Make a contact group opens a group filled by rules for that cell. The rules count every order but a cart, by contact, so the size of the group can differ from the cell.')) . '</p>' : '') . '
            </div>
        </section>';

    // Top customers: names are read from their last order, and only for a
    // reader who may read contacts.
    $names = array();

    if ($may_see_names) {
        $names = pg_customer_value_order_names(array_merge(
            array_column((array) $summary['top']['all'], 0),
            array_column((array) $summary['top']['year'], 0)
        ));
    }

    $can_open_orders = $may_see_names && defined('USER_MANAGE_ECOMMERCE') && USER_MANAGE_ECOMMERCE;

    foreach (array('all' => lang('Top customers of all time'), 'year' => lang('Top customers of the last 12 months')) as $key => $title) {
        $rows = '';

        foreach (pg_customer_value_top_rows($summary['top'][$key], $names, $may_see_names) as $row) {
            $name = ($row['name'] !== '') ? h($row['name']) : '<span class="fg-secondary">' . h(lang('Name not shown')) . '</span>';

            if ($may_see_names && $can_open_orders && ($row['order_id'] > 0)) {
                $name = '<a href="' . h('view_order.php?id=' . $row['order_id']) . '">' . $name . '</a>';
            }

            $rows .= '<tr>
                <td class="text-end">' . (int) $row['rank'] . '</td>
                ' . ($may_see_names ? '<th scope="row" class="fw-normal">' . $name . '</th>' : '') . '
                <td class="text-end">' . pg_format_number($row['orders'], 0) . '</td>
                <td class="text-end">' . h(pg_report_view_money($row['value'], $symbol)) . '</td>
            </tr>';
        }

        if ($rows === '') {
            $rows = '<tr><td colspan="' . ($may_see_names ? 4 : 3) . '" class="fg-secondary">' . h(lang('No customer yet.')) . '</td></tr>';
        }

        $output_sections .= '
            <section class="pg-card pg-report-frame" aria-labelledby="pg_customer_top_' . $key . '">
                <div class="pg-report-frame-head"><h3 class="pg-report-frame-title" id="pg_customer_top_' . $key . '">' . h($title) . '</h3>'
                    . (!$may_see_names ? '<span class="pg-report-frame-note">' . h(lang('Names are shown to users who may manage contacts.')) . '</span>' : '') . '</div>
                <div class="pg-report-frame-body">
                    <table class="pg-report-table">
                        <thead><tr><th class="text-end">#</th>' . ($may_see_names ? '<th>' . h(lang('Customer')) . '</th>' : '') . '<th class="text-end">' . h(lang('Orders')) . '</th><th class="text-end">' . h(lang('Value')) . '</th></tr></thead>
                        <tbody>' . $rows . '</tbody>
                    </table>
                </div>
            </section>';
    }

    // What the figures leave out.
    $left_out = array();

    foreach ((array) $summary['apart'] as $unit => $row) {
        $left_out[] = lang(array('string' => '{var:1} marketplace order{suffix:1} in {var:2}', 'vars' => array(pg_format_number((int) $row[0], 0), $unit), 'suffix' => ((int) $row[0] == 1) ? '' : 's'));
    }

    if ((int) $summary['unplaced'] > 0) {
        $left_out[] = lang(array('string' => '{var:1} order{suffix:1} with no e-mail and no contact', 'vars' => pg_format_number((int) $summary['unplaced'], 0), 'suffix' => ((int) $summary['unplaced'] == 1) ? '' : 's'));
    }

    if (!empty($left_out)) {
        $output_sections .= '<p class="fg-secondary small">' . h(lang('Not counted in these figures:')) . ' ' . h(implode('; ', $left_out)) . '.</p>';
    }

    $output_sections .= '<p class="fg-secondary small">' . h(lang('Completed and exported orders count, less what was refunded; cancelled orders and orders refunded in full do not. A customer is a billing e-mail address. The figures are worked out again every day.')) . '</p>';
}

// Value and Rhythm, once the rhythm's table is there.
$output_parts = '';

if ($rhythm_ready) {
    foreach (array('value' => lang('Value'), 'rhythm' => lang('Rhythm')) as $key => $label) {
        $output_parts .= '<a class="pg-seg-item' . (($key === $part) ? ' is-active" aria-current="true"' : '"') . ' href="view_customer_report.php' . (($key === 'rhythm') ? '?part=rhythm' : '') . '">' . h($label) . '</a>';
    }

    $output_parts = '<div class="pg-seg" role="group" aria-label="' . h(lang('Part')) . '">' . $output_parts . '</div>';
}

$rhythm_csv = 'view_customer_report.php?csv=rhythm' . (($rhythm_stage !== '') ? '&stage=' . $rhythm_stage : '');

print
    pg_page_shell(
        array(
            'title' => lang('Customers Report'),
            'extra classes' => 'store pg-measure-report',
            'icon' => 'store',
            'heading' => lang('Customers Report'),
            'heading_description' => lang('See how many customers order again, what a customer is worth and which customers you are losing.'),
            'help' => 'commerce-cont#customers-report',
            'cancel' => false
        )
    ) . '
<main id="content" class="container-fluid">
    ' . pg_screen_toolbar(array(
        'secondary' => ($part === 'rhythm')
            ? ($may_see_names ? array(array('label' => lang('Export customers'), 'url' => $rhythm_csv, 'icon' => 'bi-download'), pg_list_excel_action($rhythm_csv)) : '')
            : ((($summary !== null) && $may_see_names) ? array(array('label' => lang('Export top customers'), 'url' => 'view_customer_report.php?csv=top', 'icon' => 'bi-download'), pg_list_excel_action('view_customer_report.php?csv=top')) : ''),
        'search' => ((($summary !== null) && ($part === 'value')) ? '<div class="pg-seg pg-customer-periods" role="group" aria-label="' . h(lang('Period')) . '">' . $output_periods . '</div>' : '')
            . (($output_as_of !== '') ? '<span class="pg-report-range"><i class="bi bi-clock-history" aria-hidden="true"></i>' . $output_as_of . '</span>' : ''),
        'view' => $output_parts,
    ), array('class' => 'pg-report-tools')) . '
    <div class="row">
        <div class="col-12">
            ' . $output_notices . '
            ' . (($report_view !== null) ? '<section class="pg-report-view" id="pg_report_view" aria-label="' . h(lang('Summary')) . '">
                <div class="pg-report-view-figures"></div>
                <div class="pg-report-view-chart"></div>
                <script type="application/json" id="pg_report_view_data">' . (string) json_encode($report_view, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>
            </section>
            ' . pg_js_bundle_tags('assets/js/pg_report_view.min.js') : '') . '
            ' . $output_sections . '
        </div>
    </div>
</main>
' .
output_footer();

$liveform_customer_report->remove_form();
