<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
validate_ecommerce_access($user);

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile): a "not found" screen instead
// of a half-empty form and PHP notices from the unchecked row below.
// The id is the one the handlers below act on: POST on a submit, GET on
// the form.
$requested_currency_id = $_POST ? ($_POST['id'] ?? '') : ($_GET['id'] ?? '');
$id = is_scalar($requested_currency_id) ? (int) $requested_currency_id : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM currencies WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/currency_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/base_move_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
$liveform = new liveform('edit_currency', $id);

// Whether the stored row is the base currency: it can be neither deleted nor
// switched off, or the store falls back to USD for every price and payment.
$stored_base = (int) db_value("SELECT base FROM currencies WHERE id = '" . $id . "'");

if (!$_POST) {
    // if edit currency screen has not been submitted already, pre-populate fields with data
    // A refused Delete leaves only its message in the session: the stored
    // values still fill the boxes then.
    if (!isset($_SESSION['software']['liveforms']['edit_currency'][$id]['name']['value'])) {
        // get currency information
        $query =
            "SELECT
                name,
                base,
                code,
                symbol,
                exchange_rate" . (pg_store_currency_keep_rate_ready() ? ",
                keep_rate" : '') . "
            FROM currencies
            WHERE id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        
        // Assign the values to the fields.
        $liveform->assign_field_value('name', $row['name']);
        $liveform->assign_field_value('base', $row['base']);
        $liveform->assign_field_value('code', $row['code']);
        $liveform->assign_field_value('symbol', $row['symbol']);
        $liveform->assign_field_value('exchange_rate', pg_format_input_amount($row['exchange_rate'], PG_STORE_CURRENCY_RATE_DECIMALS));
        $liveform->assign_field_value('keep_rate', $row['keep_rate'] ?? 0);
        $liveform->assign_field_value('opened_values', pg_form_opened_text($row, pg_currency_form_opened_kinds()));
    }

    // A save that changes the base currency came back to be answered: the
    // question takes the form's place and carries what was typed.
    $question = '';

    if (isset($_GET['question']) && ((string) $liveform->get_field_value('name') !== '')) {
        $question = pg_currency_form_question($liveform, $id, 'edit_currency.php');
    }

    print
    pg_page_shell(
        array(
            'title'=> lang(array('string'=>'Edit {var:1}','vars'=>lang('Currency'))),
            'extra classes'=>'setting pg-measure-edit',
            'icon'=>'setting', 
            'heading'=> lang(array('string'=>'Edit {var:1}','vars'=>lang('Currency'))),
            'heading_description' => lang('Edit this currency conversion selectable by customers.'),
            'cancel'=>array('enable'=>'true','url'=>'view_currencies.php')
        ,
            'breadcrumb' => array(array('label' => lang('All Currencies'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_currencies.php'), array('label' => lang(array('string'=>'Edit {var:1}','vars'=>lang('Currency'))))),
        )
    ) . '
<main id="content" class="container-fluid">
            <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . '
                ' . pg_base_move_sale_card($id) . '
                ' . pg_base_move_card($id, $stored_base == 1, isset($_GET['go_on'])) . '
                ' . (($question !== '') ? $question : '<form name="form" action="edit_currency.php" method="post"' . pg_record_form_attributes('currency', $id, (bool) $liveform->check_form_errors()) . '>
                    ' . get_token_field() . '
                    <input type="hidden" name="id" value="' . h($id) . '" />
                    ' . pg_form_opened_field($liveform->get_field_value('opened_values')) . '
                    ' . pg_currency_form_layout(
                        pg_currency_form_cards($liveform, $stored_base == 1, pg_store_currency_keep_rate_ready(), pg_currency_rates_table_exists() ? pg_store_currency_rate_day((string) db_value("SELECT code FROM currencies WHERE id = '" . (int) $id . "'")) : null),
                        '
                                ' . pg_save_bar_return_button() . '
                                ' . (($stored_base == 1) ? '' : '<button type="submit" name="submit_delete" value="Delete" formnovalidate class="btn my-1  btn-solid theme-danger " data-confirm-content="' . lang(array('string'=>'WARNING: This {var:1} will be permanently deleted.','vars'=>array(lang('currency')))) . '"><span class="material-icons me-3">delete</span><span class="pg-btn-label" >' . lang(array('string'=>'Delete') ) . '</span></button>') . '
                                <button type="submit" id="submit_save" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><span class="material-icons me-3">save</span><span class="pg-btn-label">' . lang(array('string'=>'Save') ) . '</span></button>'
                    ) . '
                </form>') . '
            </div>
        </div>
</main>' .
        output_footer();
    
    $liveform->remove_form();

} else {
    validate_token_field();

    // The form draws no list: a field posted as one is refused before it
    // reaches the session.
    pg_request_refuse_lists($liveform, 'edit_currency.php?id=' . $id);

    // The next turn of a move that holds the shop's sales; no currency is saved.
    if (isset($_POST['submit_base_move'])) {
        $turn = pg_base_move_sale_turn();

        if ($turn['ok']) {
            $liveform->add_notice(h($turn['message']));
        } else {
            $liveform->mark_error('', h($turn['message']));
        }

        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/edit_currency.php?id=' . $id);
        exit();
    }

    // The move carried on from its card; the page goes on until it is through.
    if (isset($_POST['submit_base_move_on'])) {
        $stopped = pg_base_move_go_on();
        $move = pg_base_move_decode((string) pg_base_move_read());
        $on = pg_base_move_is_open($move);

        if ($stopped !== '') {
            $liveform->mark_error('', h(lang(array('string' => 'The conversion stopped: {var:1}', 'vars' => array($stopped)))));
        } elseif (($move !== null) && !$on) {
            $liveform->add_notice(lang('The move is complete.'));
        }

        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/edit_currency.php?id=' . $id . (($on && ($stopped === '')) ? '&go_on=1' : ''));
        exit();
    }

    // if currency was selected for delete
    if (isset($_POST['submit_delete']) && ($_POST['submit_delete'] ?? '') === 'Delete') {
        $delete_error = pg_currency_form_delete_error($stored_base);

        // A market priced in it would be left in a currency nobody chose.
        if ($delete_error === '') {
            $delete_error = pg_store_currency_market_refusal($id, null);
        }

        if ($delete_error === '') {
            $delete_error = h(pg_base_move_delete_refusal($id));
        }

        if ($delete_error !== '') {
            $liveform->mark_error('', $delete_error);
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/edit_currency.php?id=' . $id);
            exit();
        }

        // get currency name for the log
        $query = "SELECT name FROM currencies WHERE id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        $currency_name = $row['name'];
        
        if (!pg_store_currency_delete($id)) {
            output_error('Query failed.');
        }
        
        log_activity(lang(array('string'=>'{var:1} ({var:2}) was deleted','vars'=>array(lang('currency'), $currency_name) )), $_SESSION['sessionusername']);

        $liveform->remove_form();
        $liveform_view_currencies = new liveform('view_currencies');
        $liveform_view_currencies->add_notice(lang(array('string'=>'The currency ({var:1}) has been deleted.','vars'=>array(h(pg_currency_label($currency_name))))));
        
        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/view_currencies.php');
        
        
    // else the currency was not selected for delete
    } else {
        $liveform->add_fields_to_session();
        $liveform->assign_field_value('code', pg_currency_form_code($liveform->get_field_value('code')));
        
        $liveform->validate_required_field('name', lang(array('string'=>'{var:1} is required','vars'=>array(lang(array('string'=>'{var:1} Name','vars'=>lang('Currency')))) )));
        $liveform->validate_required_field('code', lang(array('string'=>'{var:1} is required','vars'=>array(lang('Code')) )));

        if (!$liveform->check_field_error('code') && (($code_error = pg_currency_form_code_error($liveform->get_field_value('code'))) !== '')) {
            $liveform->mark_error('code', $code_error);
        }

        $base_error = pg_currency_form_base_error($stored_base, $liveform->get_field_value('base'));

        if ($base_error !== '') {
            $liveform->mark_error('base', $base_error);
        }

        if (!$liveform->check_field_error('code') && (($market_error = pg_store_currency_market_refusal($id, (string) $liveform->get_field_value('code'))) !== '')) {
            $liveform->mark_error('code', $market_error);
        }

        // if there is an error, forward user back to edit currency screen
        if ($liveform->check_form_errors() == true) {
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/edit_currency.php?id=' . $id);
            exit();
        }
        
        // if code is already in use, prepare error and forward user back to screen
        if (pg_currency_form_code_in_use($liveform->get_field_value('code'), (string) $id)) {
            $liveform->mark_error('code', lang('The code that you entered is already in use by another currency, please enter a different code.'));
            // forward user to edit currency screen
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/edit_currency.php?id=' . $id);
            exit();
        }

        // a non-base currency needs a rate above zero: checkout divides by it
        $exchange_rate_error = pg_currency_form_exchange_rate_error($liveform->get_field_value('exchange_rate'), $liveform->get_field_value('base'));

        if ($exchange_rate_error !== '') {
            $liveform->mark_error('exchange_rate', $exchange_rate_error);
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/edit_currency.php?id=' . $id);
            exit();
        }

        $exchange_rate = pg_currency_form_exchange_rate($liveform->get_field_value('exchange_rate'), $liveform->get_field_value('base'));
        
        // The one way to save a currency (includes/fn/base_move_door.php): a
        // changed base that has to be answered comes back as the question.
        $answer = pg_base_move_posted_answer($_POST);
        $values = array(
            'name' => (string) $liveform->get_field_value('name'),
            'base' => (int) $liveform->get_field_value('base'),
            'code' => (string) $liveform->get_field_value('code'),
            'symbol' => (string) $liveform->get_field_value('symbol'),
            'exchange_rate' => (string) $exchange_rate,
            'keep_rate' => (int) $liveform->get_field_value('keep_rate'),
            'rate_today' => (int) $liveform->get_field_value('rate_today'),
        );
        $saved = pg_base_move_save($id, $values, (int) $user['id'],
            pg_currency_form_kept($liveform->get_field_value('opened_values'), $values), $answer['answer'], $answer['rate']);

        if ($saved['id'] <= 0) {
            pg_currency_form_not_saved($liveform, $saved, $answer);
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/edit_currency.php?id=' . $id . (in_array($saved['code'], array('question', 'refused', 'rate'), true) ? '&question=1' : ''));
            exit();
        }

        log_activity(lang(array('string'=>'{var:1} ({var:2}) was modified','vars'=>array(lang('Currency'),$liveform->get_field_value('name') ))), $_SESSION['sessionusername']);
        $liveform->remove_form();
        // A move that was started is followed on the new base's own screen.
        $liveform_view_currencies = $saved['move'] ? $liveform : new liveform('view_currencies');
        $liveform_view_currencies->add_notice(lang('The currency has been saved.'));

        if (($values['rate_today'] === 1) && ($values['base'] !== 1) && (($rate_day = pg_store_currency_rate_day($values['code'])) !== '')) {
            $liveform_view_currencies->add_notice(h(pg_store_currency_rate_day_note($values['code'], $rate_day)));
        }

        if (($base_move_note = pg_currency_form_saved_note($saved, $answer['answer'])) !== '') {
            $liveform_view_currencies->add_warning(h($base_move_note));
        }

        // Rates the new base could not rebase keep theirs until the next refresh.
        if (($unwritten = pg_store_currency_rebase_unwritten()) !== array()) {
            $liveform_view_currencies->add_warning(lang(array('string' => 'The rate of {var:1} could not be worked out on the new base and is kept until the next rate update.', 'vars' => h(implode(', ', $unwritten)))));
        }

        if ($saved['stopped'] !== '') {
            $liveform_view_currencies->add_warning(h(lang(array('string' => 'The conversion stopped: {var:1}', 'vars' => array($saved['stopped'])))));
        }

        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/' . ($saved['move'] ? 'edit_currency.php?id=' . $id : 'view_currencies.php'));
    }
}
?>