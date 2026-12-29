<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - one make: what went in, what came out and what each product cost. It
 * is undone here; the rules are in includes/erp/makes.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
if (!validate_erp_access($user)) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/make_screen.php');
include_once('liveform.class.php');
$liveform = new liveform('erp_make');

$id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
$make = erp_make($id);

if ($make === null) {
    output_error(lang('The make could not be found.') . ' <a href="erp_makes.php">' . lang('Make entries') . '</a>');
}

$readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;

if ($_POST) {
    validate_token_field();
    pg_request_single_values(array('erp_action', 'reason'));

    if (($_POST['erp_action'] ?? '') === 'undo') {
        $undone = erp_make_undo($id, (string) ($_POST['reason'] ?? ''), (int) $user['id']);

        if ($undone['success']) {
            log_activity(lang(array('string' => 'erp make ({var:1}) was undone', 'vars' => $id)), $_SESSION['sessionusername']);
            $liveform->add_notice(h(lang(array('string' => '{var:1} is undone.', 'vars' => $make['number']))));

            foreach (erp_stock_waiting_notices() as $stock_notice) {
                $liveform->add_notice($stock_notice);
            }

            if ($undone['short']) {
                $place = pg_stock_has_locations() ? (string) pg_stock_location_name(pg_stock_default_location()) : '';

                foreach (erp_stock_shortage_texts($undone['short'], $place, 'erp_stock_counts.php', 'make_undone') as $stock_warning) {
                    $liveform->add_warning($stock_warning);
                }
            }
        } else {
            $liveform->assign_field_value('reason', (string) ($_POST['reason'] ?? ''));
            $liveform->mark_error('_error', h($undone['error']));
        }
    }

    go(PATH . SOFTWARE_DIRECTORY . '/erp_make.php?id=' . $id);
}

$undone = ((string) $make['status'] === 'cancelled');
$people = array();

foreach ((array) db_items("SELECT user_id, user_username FROM user WHERE user_id IN (" . (int) $make['created_by'] . ", " . (int) $make['cancelled_by'] . ")") as $person) {
    $people[(int) $person['user_id']] = (string) $person['user_username'];
}

// Who and when, on one line.
$by = function ($user_id, $time) use ($people) {
    $name = $people[(int) $user_id] ?? '';

    return (($name !== '') ? h($name) . '<br>' : '') . h(prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $time), 'date and time'));
};

$date = prepare_form_data_for_output((string) $make['make_date'], 'date', false);
$output_undone = '';
$output_undo = '';

if ($undone) {
    $output_undone = '
            <div class="alert theme-secondary my-7 d-flex flex-wrap justify-content-between align-items-center gap-3">
                <span class="text-break">' . h(lang(array(
                    'string' => 'Undone on {var:1}: {var:2}',
                    'vars' => array(prepare_form_data_for_output(date('Y-m-d', (int) $make['cancelled_at']), 'date', false), (string) $make['cancel_reason']),
                ))) . '</span>
                ' . (!$readonly ? '<a class="pg-button pg-button-quiet" href="add_erp_make.php?from=' . $id . '"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>' . lang('Enter it again') . '</a>' : '') . '
            </div>';
} elseif (!$readonly) {
    $refusal = erp_make_undo_refusal($make);
    $confirm = lang(array('string' => 'Undo {var:1}?', 'vars' => $make['number'])) . ' '
        . lang('What went in comes back into the stock at the cost it left with, and what came out leaves the stock, dated today. Goods sold since keep the cost they took, and their count does not go below 0.');

    $output_undo = '
                    <div class="card my-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Undo') . '</h2>
                        <div class="card-body pt-0">
                            ' . (($refusal !== '') ? '<p class="mb-0 fg-secondary">' . h($refusal) . '</p>' : '
                            <p class="form-text mt-0 mb-5">' . lang('A saved make is not changed: undo it, then enter it again.') . '</p>
                            <form method="post" action="erp_make.php">
                                ' . get_token_field() . '
                                <input type="hidden" name="id" value="' . $id . '" />
                                <input type="hidden" name="erp_action" value="undo" />
                                <label for="reason" class="form-label">' . lang('Reason') . '</label>
                                ' . $liveform->output_field(array(
                                    'type' => 'text', 'id' => 'reason', 'name' => 'reason', 'class' => 'form-control mb-5',
                                    'maxlength' => '255', 'autocomplete' => 'off', 'required' => 'required')) . '
                                <button type="submit" class="pg-button pg-button-danger" data-confirm-content="' . h($confirm) . '"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>' . lang('Undo') . '</button>
                            </form>') . '
                        </div>
                    </div>';
}

echo
pg_page_shell([
    'title' => h($make['number']),
    'extra classes' => 'erp erp_stock pg-measure-edit',
    'icon' => 'erp',
    'heading' => h($make['number']),
    'heading_description' => h($date),
    'cancel' => array('enable' => 'true', 'url' => pg_send_to_url('erp_makes.php')),
    'breadcrumb' => array(
        array('label' => lang('Make entries'), 'url' => pg_send_to_list_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_makes.php')),
        array('label' => $make['number']),
    ),
]) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->get_warnings() . '
    ' . $liveform->output_notices() . '
    ' . $output_undone . '
    <div class="row">
        <div class="col-12 lg:col-8 2xl:col-9 order-1">
            <div class="card pg-card erp-list-card my-7">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('What went in') . '</h2>
                <div class="card-body p-0">' . erp_make_items_table($make['out'], true) . '</div>
            </div>
            <div class="card pg-card erp-list-card my-7">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('What came out') . '</h2>
                <div class="card-body p-0">' . erp_make_items_table($make['in'], true) . '</div>
            </div>
        </div>
        <div class="col-12 lg:col-4 2xl:col-3 order-2">
            <div class="position-sticky" style="top:3.3rem;">
                <div class="card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Summary') . '</h2>
                    <div class="card-body pt-0">
                        <dl class="pg-kv mb-0">
                            <dt>' . lang('Status') . '</dt>
                            <dd>' . ($undone ? pg_pill(lang('Undone'), 'danger') : pg_pill(lang('Done'), 'success')) . '</dd>
                            <dt>' . lang('Total cost') . '</dt>
                            <dd>' . h(erp_money_out((int) $make['cost_total'])) . '</dd>
                            <dt>' . lang('Cost shared by') . '</dt>
                            <dd>' . h(erp_make_share_labels()[(string) $make['share_by']] ?? '') . '</dd>
                            <dt>' . lang('Entered by') . '</dt>
                            <dd>' . $by($make['created_by'], $make['created_at']) . '</dd>
                            ' . ($undone ? '<dt>' . lang('Undone by') . '</dt>
                            <dd>' . $by($make['cancelled_by'], $make['cancelled_at']) . '</dd>' : '') . '
                            ' . ((trim((string) $make['note']) !== '') ? '<dt>' . lang('Note') . '</dt>
                            <dd class="text-break">' . h((string) $make['note']) . '</dd>' : '') . '
                        </dl>
                    </div>
                </div>
                ' . $output_undo . '
            </div>
        </div>
    </div>
</main>
' .
output_footer();

$liveform->remove_form();
