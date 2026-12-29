<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - enter a make: what went in, what came out, and what each product that
 * came out cost. The result is worked out by the server while the lists are
 * typed (assets/js/erp_make.js sends the form with preview=1, which writes
 * nothing). A make once saved is not changed: it is undone and entered again,
 * and ?from=<id> opens the form filled in from the one undone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
// Who may only look is told on arrival, not after filling the form in.
if (!validate_erp_access($user)
    || (defined('USER_ERP_READONLY') && USER_ERP_READONLY && !validate_erp_access($user, 'write'))) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/price_box.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/make_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
include_once('liveform.class.php');

if (!erp_make_ready()) {
    output_error(lang('Makes are not ready yet: run the software update first.') . ' <a href="erp_stock.php">' . lang('Stock and cost') . '</a>');
}

if ($_POST) {
    validate_token_field();
    pg_request_single_values(array('preview', 'make_date', 'share_by', 'note'));

    if (isset($_POST['preview'])) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('html' => erp_make_form_cut($_POST) ? '' : erp_make_result_html(erp_make_form_input($_POST, false))));
        exit();
    }

    // The browser's own page still has every line; the ones that arrived
    // would come back looking whole.
    if (erp_make_form_cut($_POST)) {
        output_error(lang('The server did not accept the whole form, so nothing was saved. Save it with fewer lines, or ask the server administrator to raise the max_input_vars PHP setting in the php.ini file.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    pg_form_saved_once_open('add_erp_make');

    $liveform = new liveform('add_erp_make');
    $liveform->add_fields_to_session();

    $input = erp_make_form_input($_POST, true);
    $saved = erp_make_save($input, (int) $user['id']);

    if (!$saved['success']) {
        $box = erp_make_form_refused_box($input, $saved['field'], $saved['product_id']);

        // A box marked from its own name is drawn from the value kept there.
        if (preg_match('/^(out|in)\[(\d+)\]\[(\w+)\]$/', $box, $part)) {
            $line = erp_make_form_line(array_values($_POST[$part[1]])[(int) $part[2]] ?? array());
            $liveform->assign_field_value($box, (string) $line[$part[3]]);
        }

        // The quantity box is too narrow for a sentence: it is only marked.
        if (substr($box, -10) === '[quantity]') {
            $liveform->mark_error($box, '');
            $box = '';
        }

        $liveform->mark_error(($box !== '') ? $box : '_error', h($saved['error']));
        go(PATH . SOFTWARE_DIRECTORY . '/add_erp_make.php');
    }

    $number = erp_make_number($saved['id']);
    $url = PATH . SOFTWARE_DIRECTORY . '/erp_make.php?id=' . (int) $saved['id'];

    log_activity(lang(array('string' => 'erp make ({var:1}) was saved', 'vars' => (int) $saved['id'])), $_SESSION['sessionusername']);

    $liveform->remove_form();
    $liveform_make = new liveform('erp_make');
    $liveform_make->add_notice(h(lang(array('string' => '{var:1} is saved: the goods used left the stock and the goods made are in it.', 'vars' => $number))));

    foreach (erp_stock_waiting_notices() as $stock_notice) {
        $liveform_make->add_notice($stock_notice);
    }

    if ($saved['short']) {
        $place = pg_stock_has_locations() ? (string) pg_stock_location_name(pg_stock_default_location()) : '';

        foreach (erp_stock_shortage_texts($saved['short'], $place, 'erp_stock_counts.php', 'make_saved') as $stock_warning) {
            $liveform_make->add_warning($stock_warning);
        }
    }

    pg_form_saved_once_remember('add_erp_make', $url, 'erp_make');
    go($url);
}

$liveform = new liveform('add_erp_make');
$given = array('out' => array(), 'in' => array());

if (!$liveform->field_in_session('make_date')) {
    $from = erp_make(is_scalar($_GET['from'] ?? null) ? (int) $_GET['from'] : 0);
    $date = date('Y-m-d');

    if ($from !== null) {
        $given = array('out' => $from['out'], 'in' => $from['in']);
        $date = (string) $from['make_date'];
        $liveform->assign_field_value('note', (string) $from['note']);
        $liveform->assign_field_value('share_by', (string) $from['share_by']);
        $liveform->add_notice(h(lang(array('string' => 'Filled in from {var:1}; nothing is saved yet.', 'vars' => $from['number']))));
    }

    $liveform->assign_field_value('make_date', prepare_form_data_for_output($date, 'date', false));
}

$typed = array('make_date' => $liveform->get_field_value('make_date'), 'share_by' => $liveform->get_field_value('share_by'));

foreach (array('out', 'in') as $side) {
    $typed[$side] = erp_make_form_lines($liveform->get_field_value($side), $given[$side]);
}

$share_labels = erp_make_share_labels();
$share_open = ((string) $typed['share_by'] !== '') || $liveform->check_field_error('share_by');
$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_makes.php';
$script = 'assets/js/erp_make.js';

echo
pg_page_shell([
    'title' => lang('New make'),
    'extra classes' => 'erp erp_stock pg-measure-edit',
    'icon' => 'erp',
    'heading' => lang('New make'),
    'heading_description' => lang('Enter the goods that were used and the goods made from them.'),
    'cancel' => array('enable' => 'true', 'url' => 'erp_makes.php'),
    'breadcrumb' => array(
        array('label' => lang('Stock and cost'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_stock.php'),
        array('label' => lang('Make entries'), 'url' => $list_url),
        array('label' => lang('New make')),
    ),
]) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->get_warnings() . '
    ' . $liveform->output_notices() . '

    <form name="form" id="erp_make_form" action="add_erp_make.php" method="post" autocomplete="off">
        ' . get_token_field() . pg_form_saved_once_field() . '
        <div class="row">
            <div class="col-12 lg:col-8 2xl:col-9 order-1">
                ' . erp_make_form_card($liveform, 'out', $given['out']) . '
                ' . erp_make_form_card($liveform, 'in', $given['in']) . '
                <input type="hidden" name="lines_end" value="1" />
                <div class="card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Result') . '</h2>
                    <div class="card-body pt-0" id="erp_make_result" aria-live="polite">' . erp_make_result_html(erp_make_form_input($typed, false)) . '</div>
                </div>
            </div>
            <div class="col-12 lg:col-4 2xl:col-3 order-2">
                <div class="position-sticky" style="top:3.3rem;">
                    <div class="card my-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Details') . '</h2>
                        <div class="card-body pt-0">
                            <div class="mb-5">
                                <label for="make_date" class="form-label">' . lang('Date') . '</label>
                                ' . $liveform->output_field(array(
                                    'type' => 'text', 'id' => 'make_date', 'data-pg-date' => '', 'name' => 'make_date',
                                    'class' => 'form-control', 'size' => '10', 'maxlength' => '10', 'autocomplete' => 'off')) . '
                            </div>
                            <div class="mb-5">
                                <label for="note" class="form-label">' . lang('Note') . '</label>
                                ' . $liveform->output_field(array(
                                    'type' => 'text', 'id' => 'note', 'name' => 'note',
                                    'class' => 'form-control', 'maxlength' => '255', 'autocomplete' => 'off')) . '
                            </div>
                            <details' . ($share_open ? ' open' : '') . '>
                                <summary class="pg-text-2">' . h(lang('Advanced')) . '</summary>
                                <div class="mt-5">
                                    <label for="share_by" class="form-label">' . lang('Share the cost by') . '</label>
                                    ' . $liveform->output_field(array(
                                        'type' => 'select', 'id' => 'share_by', 'name' => 'share_by', 'class' => 'form-control',
                                        'options' => array(lang('Automatic') => '') + array_flip($share_labels))) . '
                                    <div class="form-text">' . lang('Automatic takes the weight when every product that came out has one, else the quantity.') . '</div>
                                </div>
                            </details>
                        </div>
                    </div>
                </div>
            </div>
            ' . pg_save_bar('<button type="submit" id="create_button" name="submit_create" value="Create" class="pg-button pg-button-fill"><i class="bi bi-check-lg" aria-hidden="true"></i>' . lang('Save') . '</button>') . '
        </div>
    </form>
</main>
' . get_date_picker_format() . pg_fields_script() . '
' . trim(erp_price_box_scripts()) . '
<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $script . '?v=' . @filemtime(PG_FUNCTIONS_DIR . '/' . $script) . '"></script>
<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/erp_invoice_editor.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js') . '"></script>
' .
output_footer();

$liveform->remove_form();
