<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the Accountant screen.
 *
 * The accountant's own screen: a period chosen in the head, its figures on
 * the Summary tab, its sales and purchase documents on the Sales and
 * Purchases tabs (the rows the pack is written from), the packs built for it (download, or send the accountant a
 * link), and the settings: where the monthly pack goes and the period lock.
 * The pack and the figures are worked out in includes/erp/accountant.php, the
 * lock lives in includes/erp/lock.php.
 *
 * Whoever may use the ERP reads the figures, builds and downloads packs, the
 * read-only right (the accountant's) included; sending a link needs an
 * account that may change things, and the Settings tab needs the ERP
 * settings right.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
if (!validate_erp_access($user, 'accountant')) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
include_once('liveform.class.php');
$liveform = new liveform('erp_accountant');

$self_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_accountant.php';
$readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;
$can_settings = defined('USER_MANAGE_ERP_SETTINGS') && USER_MANAGE_ERP_SETTINGS && !$readonly;
$can_cash = defined('USER_MANAGE_ERP_CASH') && USER_MANAGE_ERP_CASH;
// Inviting the accountant creates a user: it needs the right to add users
// as well as the ERP settings right.
$may_invite = erp_accountant_access_may_invite($user['role'], $can_settings, pg_user_has_erp_readonly_column());
$cash_refusal = lang('This pack carries the till sheets: downloading or sending it needs the right to see the tills.');
// The "Monthly, by itself" address: the person the monthly pack's link is
// mailed to may download that pack here without the till right.
$monthly_email = (string) (erp_accountant_settings()['email'] ?? '');
$user_email = (string) ($user['email_address'] ?? '');

// The tab and the period stay in the address, so a reload, a link and the
// way back after an action open the same view. A value sent as an array
// counts as not given.
$query_text = function ($name) {
    return is_string($_GET[$name] ?? null) ? trim((string) $_GET[$name]) : '';
};
$tabs = array('summary' => lang('Summary'), 'sales' => lang('Sales'), 'purchases' => lang('Purchases'), 'packs' => lang('Packs'));
if ($can_settings) {
    $tabs['settings'] = lang('Settings');
}
$tab = isset($tabs[$query_text('tab')]) ? $query_text('tab') : 'summary';

$last_month = erp_accountant_last_month();
// The head's own form sends "From - to" as the month select's value.
$by_dates = ($query_text('range') === 'dates') || ($query_text('month') === 'dates');
$period = erp_accountant_period(array(
    'month' => $by_dates ? '' : (($query_text('month') !== '') ? $query_text('month') : substr($last_month['from'], 0, 7)),
    'from' => $query_text('from'),
    'to' => $query_text('to'),
));
$period_error = $period['error'];
if ($period_error !== '') {
    $by_dates = false;
    $period = $last_month + array('error' => '');
}

// The screen's address for a tab, the period shown kept.
$screen_url = function ($to_tab, $from = null, $to = null) use ($self_url, $period) {
    $from = ($from === null) ? $period['from'] : (string) $from;
    $to = ($to === null) ? $period['to'] : (string) $to;
    $month = ((substr($from, 8, 2) === '01') && ($to === date('Y-m-t', strtotime($from)))) ? substr($from, 0, 7) : '';
    $query = ($month !== '') ? array('month' => $month) : array('range' => 'dates', 'from' => $from, 'to' => $to);

    return $self_url . '?' . http_build_query(array('tab' => $to_tab) + $query);
};

// ---------------------------------------------------------------- download
// One number: an array (?download[]=x) cast to 1 and sent the first pack;
// it is not given, so the screen opens as usual.
$download_id = is_scalar($_GET['download'] ?? null) ? (int) $_GET['download'] : null;

if ($download_id !== null) {
    $package = erp_accountant_package($download_id);

    // Any pack can be asked for by its number: one built by someone who sees
    // the tills (or by the monthly job) is not handed to someone who does not.
    if (is_array($package) && !erp_accountant_package_may_download($package, $can_cash, $user_email, $monthly_email)) {
        $liveform->mark_error('_error', $cash_refusal);
        go($screen_url('packs'));
    }

    if (!is_array($package) || !erp_accountant_stream($package)) {
        $liveform->mark_error('_error', lang('That pack is no longer there. Build it again.'));
        go($screen_url('packs'));
    }

    erp_accountant_count_download((int) $package['id']);

    if (function_exists('log_activity')) {
        log_activity(lang(array(
            'string' => 'Accountant pack for {var:1} downloaded.',
            'vars' => erp_profit_period_title((string) $package['period_from'], (string) $package['period_to']),
        )));
    }

    exit();
}

// ------------------------------------------------------------------ actions
if ($_POST) {
    validate_token_field();

    // Every field of the forms is one value. One posted as an array counts as
    // not given: (int) read an array pack as pack 1 and linked or e-mailed
    // that one, (string) read the dates and the address as "Array".
    pg_request_single_values(array('erp_action', 'range', 'month', 'from', 'to', 'pdfs', 'package_id', 'accountant_email', 'accountant_monthly',
        'accountant_pdfs', 'lock_date', 'invite_name', 'invite_email', 'person_id'));

    $action = (string) ($_POST['erp_action'] ?? '');

    if ($action === 'build') {
        $build_period = erp_accountant_period(array(
            'month' => ((string) ($_POST['range'] ?? 'month') === 'month') ? (string) ($_POST['month'] ?? '') : '',
            'from' => (string) ($_POST['from'] ?? ''),
            'to' => (string) ($_POST['to'] ?? ''),
        ));

        // A refused period never reaches here from the screen, which sends
        // the period it shows; the message is kept for a hand-made request.
        if ($build_period['error'] !== '') {
            $liveform->mark_error('_error', h($build_period['error']));
            go($screen_url('summary'));
        }

        $built = erp_accountant_build($build_period['from'], $build_period['to'], array(
            'pdfs' => !empty($_POST['pdfs']),
            // The till sheets are for someone who may see the tills.
            'cash' => $can_cash,
            'created_by' => (int) $user['id'],
        ));

        if (!$built['success']) {
            $liveform->mark_error('_error', h($built['error']));
            go($screen_url('summary', $build_period['from'], $build_period['to']));
        }

        $period_title = erp_profit_period_title($build_period['from'], $build_period['to']);

        if (function_exists('log_activity')) {
            log_activity(lang(array(
                'string' => !empty($_POST['pdfs']) ? 'Accountant pack for {var:1} built with the documents.' : 'Accountant pack for {var:1} built without the documents.',
                'vars' => $period_title,
            )));
        }

        $liveform->add_notice(h(lang(array(
            'string' => 'The pack for {var:1} is ready.',
            'vars' => $period_title,
        ))) . ' <a class="alert-link" href="' . h($self_url . '?download=' . (int) $built['id']) . '">' . lang('Download') . '</a>');

        foreach ($built['warnings'] as $warning) {
            $liveform->add_warning(h($warning));
        }

        go($screen_url('packs', $build_period['from'], $build_period['to']));
    }

    if ($action === 'link') {
        if ($readonly) {
            $liveform->mark_error('_error', lang('Your account can read the ERP but not change anything in it.'));
            go($screen_url('packs'));
        }

        $package = erp_accountant_package((int) ($_POST['package_id'] ?? 0));

        if (!is_array($package) || !$package['exists']) {
            $liveform->mark_error('_error', lang('That pack is no longer there. Build it again.'));
            go($screen_url('packs'));
        }

        if (!$can_cash && erp_accountant_package_has_cash($package)) {
            $liveform->mark_error('_error', $cash_refusal);
            go($screen_url('packs'));
        }

        $link = erp_accountant_new_link((int) $package['id']);

        if ($link === '') {
            $liveform->mark_error('_error', lang('The link could not be made.'));
            go($screen_url('packs'));
        }

        // Only the hash is kept, so the link is shown this once.
        $_SESSION['software']['erp_accountant_link'] = array(
            'id' => (int) $package['id'],
            'url' => $link,
            'expires' => time() + ERP_ACCOUNTANT_LINK_DAYS * 86400,
        );

        if (function_exists('log_activity')) {
            log_activity(lang(array(
                'string' => 'A new link was made for the accountant pack of {var:1}.',
                'vars' => erp_profit_period_title((string) $package['period_from'], (string) $package['period_to']),
            )));
        }

        go($screen_url('packs'));
    }

    if ($action === 'send') {
        if ($readonly) {
            $liveform->mark_error('_error', lang('Your account can read the ERP but not change anything in it.'));
            go($screen_url('packs'));
        }

        $to = trim((string) ($_POST['to'] ?? ''));
        $package = erp_accountant_package((int) ($_POST['package_id'] ?? 0));

        if (is_array($package) && !$can_cash && erp_accountant_package_has_cash($package)) {
            $liveform->mark_error('_error', $cash_refusal);
            go($screen_url('packs'));
        }

        $sent = erp_accountant_send((int) ($_POST['package_id'] ?? 0), $to, (int) $user['id']);

        if (!$sent['success']) {
            $liveform->mark_error('_error', h($sent['error']));
            go($screen_url('packs'));
        }

        $liveform->add_notice(h(lang(array('string' => 'A link to the pack was e-mailed to {var:1}.', 'vars' => $to))));
        go($screen_url('packs'));
    }

    if (in_array($action, array('settings', 'lock', 'unlock'), true)) {
        if (!$can_settings) {
            $liveform->mark_error('_error', lang('Changing this needs the right to change ERP settings.'));
            go($screen_url('settings'));
        }

        if ($action === 'settings') {
            $saved = erp_accountant_save_settings(array(
                'email' => (string) ($_POST['accountant_email'] ?? ''),
                'monthly' => !empty($_POST['accountant_monthly']),
                'pdfs' => !empty($_POST['accountant_pdfs']),
            ));

            if (!$saved['success']) {
                // Keep the typed address and both switches, so the card shows
                // what was refused instead of the stored settings.
                $liveform->add_fields_to_session();
                $liveform->mark_error('accountant_email', h($saved['error']));
                go($screen_url('settings'));
            }

            $liveform->add_notice(lang('The accountant\'s settings were saved.'));
            go($screen_url('settings'));
        }

        // An empty date on Lock is a mistake, not a request to lift the lock:
        // erp_lock_set() reads an empty date as lifting it, which only the
        // Lift the lock button asks for.
        if (($action === 'lock') && (trim((string) ($_POST['lock_date'] ?? '')) === '')) {
            $liveform->add_fields_to_session();
            $liveform->mark_error('lock_date', lang('Enter the lock date as a date.'));
            go($screen_url('settings'));
        }

        $locked = erp_lock_set(($action === 'lock') ? (string) ($_POST['lock_date'] ?? '') : '', (int) $user['id']);

        if (!$locked['success']) {
            // Keep the date sent, so the box shows what was refused.
            $liveform->add_fields_to_session();
            $liveform->mark_error('lock_date', h($locked['error']));
            go($screen_url('settings'));
        }

        $liveform->add_notice(($action === 'lock')
            ? h(lang(array('string' => 'The books are locked up to {var:1}.', 'vars' => prepare_form_data_for_output(erp_lock_date(), 'date', false))))
            : lang('The period lock was lifted.'));
        go($screen_url('settings'));
    }

    // "The accountant": invite, send the invitation again, remove the access.
    if (in_array($action, array('invite', 'invite_again', 'remove_access'), true)) {
        if (!$may_invite) {
            $liveform->mark_error('_error', lang('Inviting an accountant needs the right to add users and to change ERP settings.'));
            go($screen_url('settings'));
        }

        if ($action === 'invite') {
            $invited = erp_accountant_access_invite((string) ($_POST['invite_name'] ?? ''), (string) ($_POST['invite_email'] ?? ''), (int) $user['id']);

            if (!$invited['success']) {
                $liveform->add_fields_to_session();
                $liveform->mark_error(($invited['problem'] === 'name_taken' || $invited['problem'] === 'name_long') ? 'invite_name' : 'invite_email',
                    erp_accountant_access_problem_html($invited['problem'], $invited['holder']));
                go($screen_url('settings'));
            }

            log_activity(lang(array('string' => 'Accountant {var:1} was invited.', 'vars' => $invited['username'])));

            if ($invited['sent']) {
                $liveform->add_notice(h(lang(array('string' => 'The invitation was sent to {var:1}.', 'vars' => trim((string) $_POST['invite_email'])))));
            } else {
                $liveform->add_warning(h(lang(array('string' => 'The account was created, but the invitation could not be sent to {var:1}. Send the invitation again.', 'vars' => trim((string) $_POST['invite_email'])))));
            }

            if ($invited['no_way_in'] !== '') {
                $liveform->add_warning($invited['no_way_in']);
            }

            go($screen_url('settings'));
        }

        $person_id = (int) ($_POST['person_id'] ?? 0);

        if ($action === 'invite_again') {
            $again = erp_accountant_access_invite_again($person_id);

            if (!$again['success']) {
                $liveform->mark_error('_error', lang('That person no longer reads the accounting.'));
                go($screen_url('settings'));
            }

            log_activity(lang(array('string' => 'The accountant invitation was sent again to {var:1}.', 'vars' => $again['username'])));

            if ($again['sent']) {
                $liveform->add_notice(h(lang(array('string' => 'A new invitation was sent to {var:1}; the one before it no longer works.', 'vars' => $again['email']))));
            } else {
                $liveform->add_warning(h(lang(array('string' => 'The invitation could not be sent to {var:1}.', 'vars' => $again['email']))));
            }

            if ($again['no_way_in'] !== '') {
                $liveform->add_warning($again['no_way_in']);
            }

            go($screen_url('settings'));
        }

        $removed = erp_accountant_access_remove($person_id);

        if (!$removed['success']) {
            $liveform->mark_error('_error', lang('That person no longer reads the accounting.'));
            go($screen_url('settings'));
        }

        log_activity(lang(array('string' => 'Accountant {var:1} no longer has access to the accounting.', 'vars' => $removed['username'])));
        $liveform->add_notice(h(lang(array('string' => '{var:1} no longer reads the accounting and stays a user.', 'vars' => $removed['username']))));
        go($screen_url('settings'));
    }

    go($screen_url('summary'));
}

// ------------------------------------------------------------------ display
$ready = erp_accountant_ready();

if (!$ready) {
    $liveform->mark_error('', lang('The accountant pack comes with the software update; run the update to use it.'));
}

if ($period_error !== '') {
    $liveform->add_warning(h($period_error));
}

// The Settings rows are drawn with Site Settings' fold helper, whose file
// holds only functions behind this gate.
if (!defined('PG_SETTINGS_ENTRY')) {
    define('PG_SETTINGS_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');

$settings = erp_accountant_settings();
$lock_date = function_exists('erp_lock_date') ? erp_lock_date() : '';
$period_title = erp_profit_period_title($period['from'], $period['to']);
$period_dates = prepare_form_data_for_output($period['from'], 'date', false) . ' – ' . prepare_form_data_for_output($period['to'], 'date', false);
$period_month = $by_dates ? '' : substr($period['from'], 0, 7);

$money = function ($kurus) {
    return h(erp_money_out((int) $kurus));
};

// ------------------------------------------------------------------- head
// The months offered: the last eighteen, the latest closed month first; a
// month opened by its address further back is added at the end. "From - to"
// is the control's last choice and shows the two dates.
$output_months = '';
$listed = false;
for ($i = 1; $i <= 18; $i++) {
    $month = date('Y-m', strtotime(date('Y-m-01') . ' -' . $i . ' month'));
    $listed = $listed || ($month === $period_month);
    $output_months .= '<option value="' . h($month) . '"' . (($month === $period_month) ? ' selected' : '') . '>' . h(get_month_name_from_number(substr($month, 5, 2)) . ' ' . substr($month, 0, 4)) . '</option>';
}
if (($period_month !== '') && !$listed) {
    $output_months .= '<option value="' . h($period_month) . '" selected>' . h(get_month_name_from_number(substr($period_month, 5, 2)) . ' ' . substr($period_month, 0, 4)) . '</option>';
}
$output_months .= '<option value="dates"' . ($by_dates ? ' selected' : '') . '>' . h(lang('From - to')) . '</option>';

$output_period = '
            <form method="get" action="erp_accountant.php" class="d-flex flex-wrap align-items-center gap-3 disable_shortcut" id="erp_accountant_period">
                <input type="hidden" name="tab" value="' . h($tab) . '" />
                <label class="visually-hidden" for="erp_accountant_month">' . h(lang('Period')) . '</label>
                <select class="pg-input w-auto" id="erp_accountant_month" name="month">' . $output_months . '</select>
                <span class="d-flex flex-wrap align-items-center gap-3' . ($by_dates ? '' : ' d-none') . '" id="erp_accountant_dates">
                    <input type="date" data-pg-date class="pg-input w-auto" name="from" value="' . h($period['from']) . '" aria-label="' . h(lang('Start')) . '"' . ($by_dates ? '' : ' disabled') . ' />
                    <input type="date" data-pg-date class="pg-input w-auto" name="to" value="' . h($period['to']) . '" aria-label="' . h(lang('End')) . '"' . ($by_dates ? '' : ' disabled') . ' />
                    <button type="submit" class="pg-button pg-button-quiet">' . h(lang('Show')) . '</button>
                </span>
                <noscript><button type="submit" class="pg-button pg-button-quiet">' . h(lang('Show')) . '</button></noscript>
            </form>
            <script>
            (function () {
                // A month opens at once; "From - to" shows the two dates,
                // which open with Show.
                var select = document.getElementById("erp_accountant_month");
                var dates = document.getElementById("erp_accountant_dates");
                if (!select || !dates) { return; }
                select.addEventListener("change", function () {
                    var byDates = (select.value === "dates");
                    dates.classList.toggle("d-none", !byDates);
                    dates.querySelectorAll("input").forEach(function (input) { input.disabled = !byDates; });
                    if (!byDates) { select.form.submit(); }
                });
            })();
            </script>';

$output_build_button = '<button type="button" class="pg-button pg-button-fill" id="erp_accountant_build_open"' . ($ready ? '' : ' disabled') . '><i class="bi bi-file-earmark-zip" aria-hidden="true"></i>' . h(lang('Build the pack')) . '</button>';

// The pack is built for the period shown; the dialog asks only about the
// documents.
$output_build_dialog = !$ready ? '' : '
            <dialog class="dialog pg-dialog-centered" id="erp_accountant_build_modal" aria-labelledby="erp_accountant_build_modal_label">
                <form method="post" action="' . h($screen_url($tab)) . '">
                    ' . get_token_field() . '
                    <input type="hidden" name="erp_action" value="build" />
                    <input type="hidden" name="range" value="' . ($by_dates ? 'dates' : 'month') . '" />
                    <input type="hidden" name="month" value="' . h($period_month) . '" />
                    <input type="hidden" name="from" value="' . h($period['from']) . '" />
                    <input type="hidden" name="to" value="' . h($period['to']) . '" />
                    <div class="dialog-header">
                        <h5 class="dialog-title" id="erp_accountant_build_modal_label">' . h(lang(array('string' => 'The pack for {var:1}', 'vars' => $period_title))) . '</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
                    </div>
                    <div class="dialog-body">
                        <div class="d-flex align-items-center gap-3">
                            <input type="checkbox" class="pg-switch" id="erp_accountant_pdfs" name="pdfs" value="1" checked aria-describedby="erp_accountant_pdfs_help" />
                            <label class="pg-text-2" for="erp_accountant_pdfs">' . h(lang('With the documents')) . '</label>
                        </div>
                        <div class="pg-field-help" id="erp_accountant_pdfs_help">' . h(lang('A document that has no kept PDF yet is rendered and kept now.')) . '</div>
                        ' . ($can_cash ? '' : '<p class="pg-text-meta mt-4 mb-0">' . h(lang('The till sheets are left out: your account does not see the tills.')) . '</p>') . '
                    </div>
                    <div class="dialog-footer">
                        <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog">' . h(lang('Cancel')) . '</button>
                        <button type="submit" class="pg-button pg-button-fill"><i class="bi bi-file-earmark-zip" aria-hidden="true"></i>' . h(lang('Build the pack')) . '</button>
                    </div>
                </form>
            </dialog>
            <script>
            (function () {
                var modal = document.getElementById("erp_accountant_build_modal");
                var button = document.getElementById("erp_accountant_build_open");
                if (!modal || !button) { return; }
                button.addEventListener("click", function () {
                    pgUI.ready(function () { pgUI.dialog.show(modal); });
                });
            })();
            </script>';

// The two document tabs are printed lists: the toolbar's search box filters
// the one shown.
$document_list = (in_array($tab, array('sales', 'purchases'), true) && $ready) ? 'erp_accountant_' . $tab : '';
$tab_documents = array('rows' => array());

if ($document_list !== '') {
    $period_documents = erp_accountant_documents($period['from'], $period['to']);
    $tab_documents = erp_accountant_screen_documents($period_documents, erp_accountant_lines($period_documents), ($tab === 'purchases') ? 'purchase' : 'sales');
}

$output_toolbar = pg_screen_toolbar(array(
    'grow' => $output_period,
    'search' => !empty($tab_documents['rows']) ? pg_list_table_search_box($document_list) : '',
    'view' => $output_build_button,
), array('label' => lang('Period')));

$output_tabs = '';
foreach ($tabs as $key => $label) {
    $output_tabs .= '<a class="pg-seg-item' . (($key === $tab) ? ' is-active" aria-current="page' : '') . '" href="' . h($screen_url($key)) . '">' . h($label) . '</a>';
}
// On a phone the row scrolls inside itself (.pg-list-seg). Each tab is a page
// load, so the open one is brought into the row, whole, when it stands past it.
$output_tabs = '<nav class="pg-seg pg-list-seg mb-7" id="erp_accountant_tabs" aria-label="' . h(lang('Accountant')) . '">' . $output_tabs . '</nav>
    <script>
        (function () {
            var row = document.getElementById(\'erp_accountant_tabs\');
            var open = row.querySelector(\'.is-active\');

            if (open) {
                row.scrollLeft += open.getBoundingClientRect().right - row.getBoundingClientRect().right + 3;
            }
        })();
    </script>';

// ----------------------------------------------------------------- summary
$output_panel = '';

if (($tab === 'summary') && $ready) {
    // The till sheets' rule is the pack's: the figures here need no till.
    $collected = erp_accountant_collect($period['from'], $period['to'], array('cash' => $can_cash));
    $screen = erp_accountant_screen_summary($collected['summary'], array('net_withholding' => erp_vat_net_withholding()));
    $tax2_label = (erp_tax2_name() !== '') ? erp_tax2_name() : lang('Second tax');

    if ($screen['empty']) {
        $output_panel = '<div class="pg-card-inner"><div class="ws-empty py-7"><i class="bi bi-inbox" aria-hidden="true"></i>' . h(lang('No document in this period.')) . '</div></div>';
    } else {
        $output_cards = '';

        foreach ($screen['cards'] as $card) {
            $id = 'erp_accountant_card_' . $card['key'];
            $output_cards .= '
                <div class="col-12 md:col-6 xl:col-4">
                    <section class="pg-card pg-report-fig h-100" aria-labelledby="' . $id . '">
                        <h3 class="pg-report-fig-name mb-0" id="' . $id . '"><span class="pg-icon-tile pg-tone-' . h($card['tone']) . '" aria-hidden="true"><span class="bi ' . h($card['icon']) . '"></span></span>' . h($card['title']) . '</h3>
                        <p class="pg-report-fig-value' . (($card['count'] === 0) ? ' fg-secondary' : '') . '">' . pg_format_number($card['count'], 0) . ' <small>' . h(lang('documents')) . '</small></p>
                        <dl class="pg-kv mt-4">
                            <div><dt>' . h(lang('Taxable Amount')) . '</dt><dd>' . $money($card['net']) . '</dd></div>
                            <div><dt>' . h(erp_tax_label('tax')) . '</dt><dd>' . $money($card['vat']) . '</dd></div>
                            ' . ($screen['has_tax2'] ? '<div><dt>' . h($tax2_label) . '</dt><dd>' . $money($card['tax2']) . '</dd></div>' : '') . '
                            <div><dt>' . h(lang('Total')) . '</dt><dd>' . $money($card['total']) . '</dd></div>
                        </dl>
                    </section>
                </div>';
        }

        $result = $screen['result'];
        $difference_class = ($result['difference'] < 0) ? ' class="fg-success"' : '';

        $output_panel = '
            <div class="row g-5">' . $output_cards . '
            </div>
            <section class="pg-card p-7 mt-5" aria-labelledby="erp_accountant_result">
                <div class="d-flex flex-wrap align-items-center gap-3 mb-5">
                    <h3 class="pg-title-section mb-0" id="erp_accountant_result">' . h(erp_tax_label('tax')) . '</h3>
                    <a class="pg-button pg-button-quiet pg-button-sm ms-auto" href="erp_vat_report.php?' . h(http_build_query($by_dates ? array('range' => 'dates', 'from' => $period['from'], 'to' => $period['to']) : array('range' => 'month', 'month' => $period_month))) . '"><i class="bi bi-percent" aria-hidden="true"></i>' . h(erp_tax_label('report')) . '</a>
                </div>
                <dl class="pg-kv">
                    <div><dt>' . h(erp_tax_label('calculated')) . '</dt><dd>' . $money($result['calculated']) . '</dd></div>
                    ' . (($result['withheld'] !== 0) ? '<div><dt>' . h(lang('VAT withheld on sales, declared by the buyer')) . '</dt><dd>' . $money(-$result['withheld']) . '</dd></div>' : '') . '
                    <div><dt>' . h(erp_tax_label('deductible')) . '</dt><dd>' . $money($result['deductible']) . '</dd></div>
                </dl>
                <dl class="pg-kv pg-kv-rule">
                    <div><dt>' . h(erp_vat_difference_label($result['net_withholding'])) . '</dt><dd' . $difference_class . '><strong>' . $money($result['difference']) . '</strong></dd></div>
                </dl>
            </section>';
    }

    $output_panel .= '<p class="pg-field-help mt-5">' . h(lang(array('string' => 'Amounts are in {var:1}; cancelled documents are left out of the figures.', 'vars' => erp_base_currency())))
        . (($screen['cancelled'] > 0) ? ' ' . h(lang(array('string' => 'Cancelled in this period: {var:1}.', 'vars' => $screen['cancelled']))) : '') . '</p>';
}

// -------------------------------------------------------- sales, purchases
// The period's documents of one side, from the rows the pack is written
// from: invoices and returns in one list, a cancelled one grey and outside
// the totals. A row opens its document; there is no bulk action.
if ($document_list !== '') {
    $tab_totals = $tab_documents['totals'];
    $status_words = erp_accountant_words()['status'];
    $status_themes = array('issued' => 'primary', 'partially_paid' => 'warning', 'paid' => 'success', 'cancelled' => 'danger');
    $base = erp_base_currency();
    $list_rows = array();

    foreach ($tab_documents['rows'] as $row) {
        $amount = function ($kurus) use ($row) {
            return h(erp_money_out_currency((int) $kurus, $row['currency']));
        };
        $number = '<a href="' . h('edit_erp_invoice.php?id=' . $row['id'] . '&send_to=' . urlencode(REQUEST_URL)) . '" class="pg-link-body-emphasis" data-pg-open>' . h($row['number']) . '</a>'
            . ($row['is_return'] ? ' ' . pg_pill(lang('Return'), 'warning')
                . (($row['parent_number'] !== '') ? '<div class="pg-text-meta">' . h(lang(array('string' => 'Of {var:1}', 'vars' => $row['parent_number']))) . '</div>' : '')
                : '');

        $cells = array(
            'date' => pg_list_cell(h(prepare_form_data_for_output($row['date'], 'date')), 'align-middle text-nowrap', array('data-pg-sort-value' => $row['date'])),
            'number' => pg_list_cell($number, 'align-middle text-nowrap', array('data-pg-sort-value' => $row['number'])),
            'account' => pg_list_cell('<span class="d-inline-block text-truncate pg-cell-truncate" title="' . h($row['account']) . '">' . h($row['account']) . '</span>', 'align-middle text-nowrap', array('data-pg-sort-value' => $row['account'])),
            'net' => pg_list_cell($amount($row['net']), 'align-middle text-nowrap', array('data-pg-sort-value' => $row['net'])),
            'vat' => pg_list_cell($amount($row['vat']), 'align-middle text-nowrap', array('data-pg-sort-value' => $row['vat'])),
        );

        if ($tab_totals['has_tax2']) {
            $cells['tax2'] = pg_list_cell($amount($row['tax2']), 'align-middle text-nowrap', array('data-pg-sort-value' => $row['tax2']));
        }

        // A foreign document also shows what its total came to in the base
        // currency, the figure the totals add up.
        $cells['total'] = pg_list_cell($amount($row['total'])
            . ($row['foreign'] ? '<div class="pg-text-meta">' . h(erp_money_out($row['total_base'])) . '</div>' : ''),
            'align-middle text-nowrap', array('data-pg-sort-value' => $row['total_base']));
        $cells['status'] = pg_list_cell(pg_pill($status_words[$row['status']] ?? $row['status'], $status_themes[$row['status']] ?? 'secondary'), 'align-middle');

        $list_rows[] = array('id' => $row['id'], 'class' => $row['cancelled'] ? 'fg-secondary' : '', 'cells' => $cells);
    }

    $columns = array(
        'date' => array('heading' => lang('Date'), 'kind' => 'date'),
        'number' => array('heading' => lang('Document Number'), 'kind' => 'link', 'card' => true),
        'account' => array('heading' => lang('Account'), 'card' => true),
        'net' => array('heading' => lang('Taxable Amount'), 'kind' => 'money'),
        'vat' => array('heading' => erp_tax_label('tax'), 'kind' => 'money'),
    );
    if ($tab_totals['has_tax2']) {
        $columns['tax2'] = array('heading' => (erp_tax2_name() !== '') ? erp_tax2_name() : lang('Second tax'), 'kind' => 'money');
    }
    $columns['total'] = array('heading' => lang('Total'), 'kind' => 'money', 'card' => true);
    $columns['status'] = array('heading' => lang('Status'), 'kind' => 'badge', 'card' => true);

    if (empty($list_rows)) {
        $output_panel = '<div class="pg-card-inner"><div class="ws-empty py-7"><i class="bi bi-inbox" aria-hidden="true"></i>' . h(lang('No document in this period.')) . '</div></div>';
    } else {
        // Oldest first, as the pack's sheets; a heading's sort is kept.
        $list_state = pg_list_state($document_list, pg_list_table_printed_sort_columns($columns), array('sort' => 'date', 'order' => 'asc'));
        $list = pg_list_table_printed(array(
            'list' => $document_list,
            'columns' => $columns,
            'levels' => $list_state['sorts'],
            'rows' => $list_rows,
        ));

        $returns_label = ($tab === 'purchases') ? lang('Returns to suppliers') : lang('Sales returns');
        $invoices_label = ($tab === 'purchases') ? lang('Purchase invoices') : lang('Sales invoices');
        $tax2_label = (erp_tax2_name() !== '') ? erp_tax2_name() : lang('Second tax');
        $net = $tab_totals['net'];

        $output_panel = '
            <div class="card">
                ' . pg_list_table_html($list['source'], $list['page'], $tabs[$tab]) . '
            </div>
            <section class="pg-card p-7 mt-5" aria-labelledby="erp_accountant_totals">
                <h3 class="pg-title-section mb-5" id="erp_accountant_totals">' . h(lang('Totals')) . '</h3>
                <dl class="pg-kv">
                    <div><dt>' . h($invoices_label) . ' <span class="pg-text-meta">' . pg_format_number($tab_totals['invoices']['count'], 0) . '</span></dt><dd>' . $money($tab_totals['invoices']['total']) . '</dd></div>
                    <div><dt>' . h($returns_label) . ' <span class="pg-text-meta">' . pg_format_number($tab_totals['returns']['count'], 0) . '</span></dt><dd>' . $money(-$tab_totals['returns']['total']) . '</dd></div>
                </dl>
                <dl class="pg-kv pg-kv-rule">
                    <div><dt>' . h(lang('Taxable Amount')) . '</dt><dd>' . $money($net['net']) . '</dd></div>
                    <div><dt>' . h(erp_tax_label('tax')) . '</dt><dd>' . $money($net['vat']) . '</dd></div>
                    ' . ($tab_totals['has_tax2'] ? '<div><dt>' . h($tax2_label) . '</dt><dd>' . $money($net['tax2']) . '</dd></div>' : '') . '
                    <div><dt>' . h(lang('Total')) . '</dt><dd><strong>' . $money($net['total']) . '</strong></dd></div>
                </dl>
            </section>
            <p class="pg-field-help mt-5">' . h(lang(array('string' => 'Totals are in {var:1}, returns taken off; cancelled documents are listed and left out.', 'vars' => $base)))
                . (($tab_totals['cancelled'] > 0) ? ' ' . h(lang(array('string' => 'Cancelled in this period: {var:1}.', 'vars' => $tab_totals['cancelled']))) : '') . '</p>';
    }

}

// ------------------------------------------------------------------- packs
// A link made a moment ago, shown once.
$output_link = '';
$new_link = $_SESSION['software']['erp_accountant_link'] ?? null;
unset($_SESSION['software']['erp_accountant_link']);

if (is_array($new_link) && !empty($new_link['url'])) {
    // Shown in a window that opens by itself, like the File Manager's
    // one-time link. The QR code is drawn here as inline SVG so the token
    // never goes into an image URL; the download is a data: URI for the same
    // reason. Closing the window leaves nothing behind: the session copy was
    // spent above.
    $link_url = (string) $new_link['url'];
    $link_qr_options = array('label' => lang('QR code for the link'), 'class' => 'd-block w-100');
    $link_qr = pg_qr_svg($link_url, 0, $link_qr_options);

    $output_link_qr = ($link_qr !== '')
        ? '<div class="text-center mb-5"><div data-pg-secret class="d-inline-block border rounded-4 p-3 bg-white" style="width:200px">' . $link_qr . '</div></div>'
        : '';

    $output_link_download = ($link_qr !== '')
        ? '<a class="pg-button pg-button-ghost pg-button-sm" download="accountant-pack-qr.svg" href="' . h(pg_qr_svg_data_uri($link_url, 0, $link_qr_options)) . '"><i class="bi bi-download" aria-hidden="true"></i>' . h(lang('Download SVG')) . '</a>'
        : '';

    $output_link = '
            <dialog class="dialog pg-dialog-centered" id="erp_accountant_link_modal" aria-labelledby="erp_accountant_link_modal_label">
                        <div class="dialog-header">
                            <h5 class="dialog-title" id="erp_accountant_link_modal_label"><i class="bi bi-link-45deg me-3" aria-hidden="true"></i>' . h(lang('Link')) . '</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
                        </div>
                        <div class="dialog-body">
                            <p class="mb-5">' . h(lang(array(
                                'string' => 'A new link to the pack. It works until {var:1}, without a login; the link made before it no longer works.',
                                'vars' => prepare_form_data_for_output(date('Y-m-d', (int) $new_link['expires']), 'date', false),
                            ))) . '</p>
                            ' . $output_link_qr . '
                            <div class="d-flex gap-3">
                                <input data-pg-secret type="text" class="pg-input font-monospace" id="erp_accountant_link" value="' . h($link_url) . '" readonly aria-label="' . h(lang('Link')) . '" />
                                <button type="button" class="pg-button pg-button-quiet text-nowrap" id="erp_accountant_link_copy"><i class="bi bi-clipboard" aria-hidden="true"></i>' . h(lang('Copy')) . '</button>
                            </div>
                            <span class="visually-hidden" role="status" aria-live="polite" id="erp_accountant_link_status" data-copied="' . h(lang('Copied')) . '" data-refused="' . h(lang('The browser did not let the text be copied. Select it and copy it from here.')) . '"></span>
                            <div class="pg-field-help">' . h(lang('It is shown only now. Anyone who has it can download the pack, so send it to the accountant only.')) . '</div>
                            ' . (($output_link_download !== '') ? '<div class="mt-3">' . $output_link_download . '</div>' : '') . '
                        </div>
                        <div class="dialog-footer">
                            <button type="button" class="pg-button pg-button-fill" data-bs-dismiss="dialog">' . h(lang('Done')) . '</button>
                        </div>
            </dialog>
            <script>
            (function () {
                var modal = document.getElementById("erp_accountant_link_modal");
                var button = document.getElementById("erp_accountant_link_copy");
                var input = document.getElementById("erp_accountant_link");
                var status = document.getElementById("erp_accountant_link_status");
                if (!modal || !button || !input || !status) { return; }
                input.addEventListener("focus", function () { input.select(); });
                button.addEventListener("click", function () {
                    // Only the icon changes, so the focused button keeps its
                    // name; the live region says the copy happened.
                    var done = function () {
                        var icon = button.querySelector("i");
                        icon.className = "bi bi-check-lg";
                        status.textContent = status.getAttribute("data-copied");
                        setTimeout(function () {
                            icon.className = "bi bi-clipboard";
                            status.textContent = "";
                        }, 1500);
                    };
                    // Plain http has no clipboard API and a write can be
                    // refused: select the text and copy it the old way, and
                    // when that fails too, leave it selected and say so.
                    var fallback = function () {
                        var copied = false;
                        input.focus();
                        input.select();
                        try { copied = document.execCommand("copy"); } catch (e) {}
                        if (copied) {
                            done();
                        } else {
                            status.textContent = status.getAttribute("data-refused");
                        }
                    };
                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(input.value).then(done, fallback);
                        return;
                    }
                    fallback();
                });
                // The link exists only in this page; once the window is closed
                // it is taken out of the page as well.
                pgUI.dialog.on(modal, "hidden", function () {
                    pgUI.dialog.dispose(modal);
                    modal.parentNode.removeChild(modal);
                });
                // Waits for Bootstrap too: Bootstrap 6 loads as a deferred module.
                var open = function () { pgUI.ready(function () { pgUI.dialog.show(modal); }); };
                if (document.readyState === "loading") {
                    document.addEventListener("DOMContentLoaded", open);
                } else {
                    open();
                }
            })();
            </script>';
}

if ($tab === 'packs') {
    $output_rows = '';

    foreach (erp_accountant_packages(36) as $package) {
        $summary = json_decode((string) $package['summary'], true);
        $summary = is_array($summary) ? $summary : array();
        $row_dates = prepare_form_data_for_output((string) $package['period_from'], 'date', false) . ' – ' . prepare_form_data_for_output((string) $package['period_to'], 'date', false);
        $row_title = erp_profit_period_title((string) $package['period_from'], (string) $package['period_to']);
        $file_exists = is_file(erp_accountant_directory() . '/' . basename((string) $package['file_name']));
        $cash_locked = !erp_accountant_package_may_download($package, $can_cash, $user_email, $monthly_email);
        // Sending stays with whoever sees the tills, the monthly address too.
        $send_locked = !$can_cash && erp_accountant_package_has_cash($package);
        $sent = ((int) $package['sent_at'] > 0)
            ? '<span class="text-break">' . h((string) $package['sent_to']) . '</span><div class="pg-text-meta">' . h(prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $package['sent_at']), 'date and time')) . '</div>'
            : '<span class="fg-secondary">—</span>';

        // Sending opens one shared window below the table, so the row stays as
        // narrow as its two buttons.
        if (!$file_exists) {
            $output_actions = '<span class="pg-text-meta">' . h(lang('The file is no longer there.')) . '</span>';
        } elseif ($cash_locked) {
            $output_actions = '<span class="pg-text-meta">' . h(lang('Needs the right to see the tills.')) . '</span>';
        } else {
            $output_actions = '<div class="d-flex flex-wrap gap-1 justify-content-end">'
                . '<a class="pg-button pg-button-quiet pg-button-sm text-nowrap" href="' . h($self_url . '?download=' . (int) $package['id']) . '"><i class="bi bi-download" aria-hidden="true"></i>' . h(lang('Download')) . ' <span class="pg-text-meta">' . h(erp_accountant_size_text((int) $package['file_size'])) . '</span></a>'
                . ((!$readonly && !$send_locked)
                    ? '<button type="button" class="pg-button pg-button-ghost pg-button-sm text-nowrap" data-erp-pack-send="' . (int) $package['id'] . '" data-erp-pack-period="' . h($row_title) . '"><i class="bi bi-send" aria-hidden="true"></i>' . h(lang('Send link')) . '</button>'
                    : '')
                . '</div>';
        }

        $output_rows .= '
            <tr>
                <td data-sort="' . h(str_replace('-', '', (string) $package['period_from'])) . '">'
                    . (($row_title !== $row_dates) ? h($row_title) . '<div class="pg-text-meta">' . h($row_dates) . '</div>' : h($row_dates)) . '</td>
                <td data-sort="' . (int) $package['created_at'] . '">' . h(prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $package['created_at']), 'date and time'))
                    . '<div class="pg-text-meta">' . ((string) $package['source'] === 'monthly' ? h(lang('Monthly, by itself')) : h((string) ($package['created_by_name'] ?? ''))) . '</div></td>
                <td class="text-end" data-sort="' . (int) $package['documents'] . '">' . (int) $package['documents'] . '<div class="pg-text-meta">' . h(lang(array('string' => '{var:1} file(s)', 'vars' => (int) $package['files_added']))) . '</div></td>
                <td class="text-end text-nowrap" data-sort="' . (int) ($summary['output_vat'] ?? 0) . '">' . $money($summary['output_vat'] ?? 0) . '</td>
                <td class="text-end text-nowrap" data-sort="' . (int) ($summary['input_vat'] ?? 0) . '">' . $money($summary['input_vat'] ?? 0) . '</td>
                <td data-sort="' . (int) $package['sent_at'] . '">' . $sent . '</td>
                <td class="text-end" data-sort="' . (int) $package['downloads'] . '">' . (int) $package['downloads'] . '</td>
                <td class="text-end">' . $output_actions . '</td>
            </tr>';
    }


    // One window for sending any pack: the row's button fills in which one.
    $output_send_dialog = '';

    if (!$readonly) {
        $output_send_dialog = '
            <dialog class="dialog pg-dialog-centered" id="erp_accountant_send_modal" aria-labelledby="erp_accountant_send_modal_label">
                <form method="post" action="' . h($screen_url('packs')) . '">
                    ' . get_token_field() . '
                    <input type="hidden" name="package_id" id="erp_accountant_send_package" value="" />
                    <div class="dialog-header">
                        <h5 class="dialog-title" id="erp_accountant_send_modal_label"><i class="bi bi-send me-3" aria-hidden="true"></i>' . h(lang('Send link')) . ' <span class="fg-secondary" id="erp_accountant_send_period"></span></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
                    </div>
                    <div class="dialog-body">
                        <label class="pg-field-label" for="erp_accountant_send_to">' . h(lang('Accountant\'s e-mail')) . '</label>
                        <input type="email" name="to" id="erp_accountant_send_to" class="pg-input" value="' . h($settings['email']) . '" maxlength="255" required />
                        <div class="pg-field-help">' . h(lang(array('string' => 'A link opens its pack without a login for {var:1} days. Send it by e-mail, or make one to copy into a message; each new link makes the one before it stop working.', 'vars' => ERP_ACCOUNTANT_LINK_DAYS))) . '</div>
                    </div>
                    <div class="dialog-footer">
                        <button type="submit" name="erp_action" value="link" formnovalidate class="pg-button pg-button-quiet"><i class="bi bi-link-45deg" aria-hidden="true"></i>' . h(lang('Make a link to copy')) . '</button>
                        <button type="submit" name="erp_action" value="send" class="pg-button pg-button-fill"><i class="bi bi-send" aria-hidden="true"></i>' . h(lang('Send link')) . '</button>
                    </div>
                </form>
            </dialog>
            <script>
            (function () {
                var modal = document.getElementById("erp_accountant_send_modal");
                if (!modal) { return; }
                document.addEventListener("click", function (event) {
                    var button = event.target.closest("[data-erp-pack-send]");
                    if (!button) { return; }
                    document.getElementById("erp_accountant_send_package").value = button.getAttribute("data-erp-pack-send");
                    document.getElementById("erp_accountant_send_period").textContent = button.getAttribute("data-erp-pack-period");
                    pgUI.ready(function () { pgUI.dialog.show(modal); });
                });
            })();
            </script>';
    }

    // No pack yet: the list's empty state, not a table of one row. The frame
    // body is the positioned box of the table, so the visually hidden
    // "Actions" heading scrolls with it instead of widening the page.
    $output_panel = ($output_rows === '')
        ? '<div class="pg-card-inner"><div class="ws-empty py-7"><i class="bi bi-file-earmark-zip" aria-hidden="true"></i>' . h(lang('No pack has been built yet.')) . '</div></div>'
        : '
            <section class="pg-card pg-report-frame">
                <div class="pg-report-frame-body position-relative">
                    <table class="pg-report-table" data-pg-sort id="erp_accountant_packs">
                        <thead>
                            <tr>
                                <th>' . h(lang('Period')) . '</th>
                                <th>' . h(lang('Built')) . '</th>
                                <th class="text-end">' . h(lang('Documents')) . '</th>
                                <th class="text-end">' . h(erp_tax_label('calculated')) . '</th>
                                <th class="text-end">' . h(lang('Deductible')) . '</th>
                                <th>' . h(lang('Sent to')) . '</th>
                                <th class="text-end">' . h(lang('Downloads')) . '</th>
                                <th data-pg-sort="none"><span class="visually-hidden">' . h(lang('Actions')) . '</span></th>
                            </tr>
                        </thead>
                        <tbody>' . $output_rows . '</tbody>
                    </table>
                </div>
            </section>';
    $output_panel .= '
            <p class="pg-field-help mt-5">' . h(lang(array('string' => 'A link opens its pack without a login for {var:1} days. Send it by e-mail, or make one to copy into a message; each new link makes the one before it stop working.', 'vars' => ERP_ACCOUNTANT_LINK_DAYS))) . '</p>
            ' . $output_send_dialog;
}

// ---------------------------------------------------------------- settings
if (($tab === 'settings') && $can_settings) {
    // After a refused save the row shows what was sent; otherwise what is
    // stored.
    $settings_form = $settings;
    if (!$liveform->prefill() && ((string) $liveform->get_field_value('erp_action') === 'settings')) {
        $settings_form['email'] = (string) $liveform->get_field_value('accountant_email');
        $settings_form['monthly'] = ((string) $liveform->get_field_value('accountant_monthly') !== '');
        $settings_form['pdfs'] = ((string) $liveform->get_field_value('accountant_pdfs') !== '');
    }

    // A refused address is marked on its box, with the reason under it.
    $email_error = null;
    if ($liveform->check_field_error('accountant_email')) {
        $email_error = (string) ($liveform->field_error_texts()['accountant_email'] ?? '');
    }
    $lock_error = $liveform->check_field_error('lock_date');

    $switch = function ($name, $on, $label) {
        return '<div class="d-flex align-items-center gap-3 mb-3"><input type="checkbox" class="pg-switch" id="' . $name . '" name="' . $name . '" value="1"' . ($on ? ' checked' : '') . ' /><label class="pg-text-2" for="' . $name . '">' . h($label) . '</label></div>';
    };

    $monthly_html = '
                <form method="post" action="' . h($screen_url('settings')) . '">
                    ' . get_token_field() . '
                    <input type="hidden" name="erp_action" value="settings" />
                    <label class="pg-field-label" for="accountant_email">' . h(lang('Accountant\'s e-mail')) . '</label>
                    <input type="email" class="pg-input' . ($email_error !== null ? ' is-invalid' : '') . '" id="accountant_email" name="accountant_email" value="' . h($settings_form['email']) . '" maxlength="255" autocomplete="off"' . ($email_error !== null ? ' aria-invalid="true" aria-describedby="accountant_email_error"' : '') . ' />
                    ' . ($email_error !== null ? '<div class="invalid-feedback d-block" id="accountant_email_error">' . h($email_error) . '</div>' : '') . '
                    <div class="mt-5">' . $switch('accountant_monthly', $settings_form['monthly'], lang('Send last month\'s pack by itself')) . '</div>
                    <div class="pg-field-help mb-4">' . h(lang(array('string' => 'On the first days of every month the scheduled job builds the month before and e-mails the accountant a link that works for {var:1} days.', 'vars' => ERP_ACCOUNTANT_LINK_DAYS))) . '</div>
                    ' . $switch('accountant_pdfs', $settings_form['pdfs'], lang('Put the documents in the monthly pack')) . '
                    <button type="submit" class="pg-button pg-button-fill mt-3"><i class="bi bi-check-lg" aria-hidden="true"></i>' . h(lang('Save')) . '</button>
                </form>';

    $monthly_on = $settings['monthly'] && ($settings['email'] !== '');
    $monthly_line = $monthly_on
        ? lang(array('string' => 'Last month\'s pack goes to {var:1} on the first days of the month.', 'vars' => $settings['email']))
        : lang('No pack is sent by itself.');

    $lock_refused = (!$liveform->prefill() && ((string) $liveform->get_field_value('erp_action') === 'lock'))
        ? (string) $liveform->get_field_value('lock_date')
        : null;
    $lock_default = erp_accountant_lock_field_value($lock_date, $last_month['to'], $lock_refused);
    $lock_html = '
                <p class="pg-text-2 mb-4">' . h(($lock_date !== '')
                    ? lang('Documents and receipts dated on or before this day can no longer be issued, cancelled, returned or paid. A return made now is dated now, in the open period.')
                    : lang('Lock a period once its VAT return and books have been filed, so nothing in it changes afterwards.')) . '</p>
                <form method="post" action="' . h($screen_url('settings')) . '" class="d-flex flex-wrap align-items-end gap-3">
                    ' . get_token_field() . '
                    <div>
                        <label class="pg-field-label" for="lock_date">' . h(lang('Lock up to and including')) . '</label>
                        <input type="date" data-pg-date class="pg-input' . ($lock_error ? ' is-invalid' : '') . '" id="lock_date" name="lock_date" value="' . h($lock_default) . '" max="' . h(date('Y-m-d', strtotime('-1 day'))) . '" required />
                    </div>
                    <button type="submit" name="erp_action" value="lock" class="pg-button pg-button-fill text-nowrap"><i class="bi bi-lock" aria-hidden="true"></i>' . h(lang('Lock')) . '</button>
                    ' . (($lock_date !== '') ? '<button type="submit" name="erp_action" value="unlock" formnovalidate class="pg-button pg-button-quiet text-nowrap"><i class="bi bi-unlock" aria-hidden="true"></i>' . h(lang('Lift the lock')) . '</button>' : '') . '
                </form>';

    // "The accountant": who reads the accounting with the read-only right,
    // the invitation and, for each person, the invitation again and the
    // access removed.
    $people = erp_accountant_access_people();
    $invite_form = array('name' => '', 'email' => '');
    if (!$liveform->prefill() && ((string) $liveform->get_field_value('erp_action') === 'invite')) {
        $invite_form['name'] = (string) $liveform->get_field_value('invite_name');
        $invite_form['email'] = (string) $liveform->get_field_value('invite_email');
    }
    $invite_errors = $liveform->field_error_texts();
    $invite_field = function ($name, $type, $label, $value, $help, $required) use ($invite_errors) {
        $error = isset($invite_errors[$name]) ? (string) $invite_errors[$name] : null;

        // field_error_texts() gives the refusal as plain text; the alert at
        // the top carries it as HTML, with the link to the user holding the
        // address.
        return '
                        <div class="col-12 md:col-6">
                            <label class="pg-field-label" for="' . $name . '">' . h($label) . '</label>
                            <input type="' . $type . '" class="pg-input' . ($error !== null ? ' is-invalid' : '') . '" id="' . $name . '" name="' . $name . '" value="' . h($value) . '" maxlength="100" autocomplete="off"' . ($required ? ' required' : '') . ($error !== null ? ' aria-invalid="true" aria-describedby="' . $name . '_error"' : ' aria-describedby="' . $name . '_help"') . ' />
                            ' . ($error !== null ? '<div class="invalid-feedback d-block" id="' . $name . '_error">' . h($error) . '</div>' : '<div class="pg-field-help" id="' . $name . '_help">' . h($help) . '</div>') . '
                        </div>';
    };

    $people_html = '';
    foreach ($people as $person) {
        $pill = erp_accountant_access_pill($person['state']);
        $actions = '';

        if ($may_invite) {
            $actions = '
                        <div class="d-flex flex-wrap gap-3 ms-auto">
                            <form method="post" action="' . h($screen_url('settings')) . '">
                                ' . get_token_field() . '
                                <input type="hidden" name="person_id" value="' . (int) $person['id'] . '" />
                                <button type="submit" name="erp_action" value="invite_again" class="pg-button pg-button-quiet pg-button-sm"><i class="bi bi-envelope" aria-hidden="true"></i>' . h(lang('Send the invitation again')) . '</button>
                            </form>
                            <form method="post" action="' . h($screen_url('settings')) . '" data-pg-confirm="' . h(lang(array('string' => '{var:1} stays a user and no longer reads the accounting.', 'vars' => $person['username']))) . '" data-pg-confirm-title="' . h(lang('Remove access')) . '" data-pg-confirm-ok="' . h(lang('Remove access')) . '">
                                ' . get_token_field() . '
                                <input type="hidden" name="person_id" value="' . (int) $person['id'] . '" />
                                <button type="submit" name="erp_action" value="remove_access" class="pg-button pg-button-danger pg-button-sm"><i class="bi bi-person-dash" aria-hidden="true"></i>' . h(lang('Remove access')) . '</button>
                            </form>
                        </div>';
        }

        $people_html .= '
                    <div class="pg-card-inner-row flex-wrap">
                        <span class="pg-initials" aria-hidden="true">' . h(pg_initials('', '', $person['username'])) . '</span>
                        <div class="flex-grow-1 min-w-0">
                            <strong class="pg-list-row-title d-block">' . h($person['username']) . '</strong>
                            <div class="pg-text-meta text-break">' . h($person['email']) . '</div>
                        </div>
                        <span class="pg-pill ' . h($pill[1]) . '">' . h($pill[0]) . '</span>' . $actions . '
                    </div>';
    }

    $access_html = (($people_html !== '') ? '
                <div class="pg-card-inner mb-5">' . $people_html . '
                </div>' : '
                <p class="pg-text-2 mb-4">' . h(lang('Nobody reads the accounting with the read-only right yet.')) . '</p>');

    if ($may_invite) {
        $access_html .= '
                <form method="post" action="' . h($screen_url('settings')) . '">
                    ' . get_token_field() . '
                    <div class="pg-group-label mb-3">' . h(lang('Invite an accountant')) . '</div>
                    <div class="row g-4 mb-4">'
                    . $invite_field('invite_name', 'text', lang('Name'), $invite_form['name'], lang('Signs in with this name or the e-mail address; left blank, the address is the name.'), false)
                    . $invite_field('invite_email', 'email', lang('E-mail'), $invite_form['email'], lang('The link to set a password goes here; it works once, for 24 hours.'), true) . '
                    </div>
                    <p class="pg-field-help mb-4">' . h(lang('The accountant reads every ERP screen and downloads the packs; nothing can be issued, paid or changed.')) . '</p>
                    <button type="submit" name="erp_action" value="invite" class="pg-button pg-button-fill"><i class="bi bi-send" aria-hidden="true"></i>' . h(lang('Send the invitation')) . '</button>
                </form>';
    } elseif (!pg_user_has_erp_readonly_column()) {
        $access_html .= '
                <p class="pg-field-help">' . h(lang('The read-only right comes with the software update; run the update to invite an accountant.')) . '</p>';
    } else {
        $access_html .= '
                <p class="pg-field-help">' . h(lang('Inviting an accountant needs the right to add users and to change ERP settings.')) . '</p>';
    }

    $access_state = erp_accountant_access_row_state(array_column($people, 'state'));
    $access_line = $people
        ? implode(', ', array_column($people, 'username'))
        : lang('Invite the accountant to read the period here.');
    $access_attention = isset($invite_errors['invite_name']) || isset($invite_errors['invite_email']);

    $output_panel = pg_settings_fold(array(
        array(
            'key' => 'erp-accountant-access',
            'name' => lang('The accountant'),
            'icon' => 'bi-person-badge',
            'tone' => 'pg-tone-teal',
            'line' => $access_line,
            'pill' => erp_accountant_access_pill($access_state),
            'attention' => $access_attention,
            'html' => $access_html,
        ),
        array(
            'key' => 'erp-accountant-monthly',
            'name' => lang('Monthly, by itself'),
            'icon' => 'bi-calendar-check',
            'tone' => 'pg-tone-blue',
            'line' => $monthly_line,
            'pill' => $monthly_on ? array(lang('On'), 'pg-tone-teal') : array(lang('Off'), 'pg-tone-gray'),
            'attention' => ($email_error !== null),
            'html' => $monthly_html,
        ),
        array(
            'key' => 'erp-accountant-lock',
            'name' => lang('Period lock'),
            'icon' => ($lock_date !== '') ? 'bi-lock' : 'bi-unlock',
            'tone' => 'pg-tone-amber',
            'line' => ($lock_date !== '') ? lang(array('string' => 'Locked up to {var:1}', 'vars' => prepare_form_data_for_output($lock_date, 'date', false))) : lang('No period is locked'),
            'pill' => ($lock_date !== '') ? array(lang('Locked'), 'pg-tone-amber') : array(lang('Open'), 'pg-tone-gray'),
            // A link that names the row (pg_settings_home_url()) finds it open;
            // a refused save in a row above still comes first.
            'attention' => $lock_error || (($_GET['row'] ?? '') === 'lock'),
            'html' => $lock_html,
        ),
    ));
}

echo
pg_page_shell(array(
        'title' => lang('Accountant'),
        'extra classes' => 'erp erp_accountant pg-measure-list',
        'icon' => 'erp',
        'heading' => lang('Accountant'),
        'heading_description' => h(lang(array('string' => 'The period\'s figures and packs for the accountant: a pack is one ZIP with a workbook of sales, purchases, returns, {var:1}, receipts, balances and stock value, and the documents as they were issued.', 'vars' => erp_tax_label('tax')))),
        'cancel' => false,
    )) . '
<main id="content" class="container-fluid">
    ' . $output_toolbar . '
    ' . $liveform->output_errors() . '
    ' . $liveform->get_warnings() . '
    ' . $liveform->output_notices() . '
    ' . $output_tabs . '
    <h2 class="visually-hidden">' . h($tabs[$tab] . ' · ' . $period_title) . '</h2>
    ' . $output_panel . '
    ' . $output_build_dialog . '
    ' . $output_link . '
</main>
' . get_date_picker_format() . pg_fields_script() . (($document_list !== '') ? pg_js_bundle_tags('assets/js/pg_list_table.min.js') : '') .
output_footer();

$liveform->remove_form();
