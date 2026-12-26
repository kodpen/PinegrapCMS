<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - write a quote.
 *
 * The invoice editor, for an offer: the account, the lines and the date the
 * offer runs to. Saving gives the quote its number; nothing is posted to the
 * account. The work lives in includes/erp/quotes.php.
 *
 * ?copy=<id> opens the editor filled from another quote (account, currency,
 * notes and lines), dated today with the usual run; it is a new open quote
 * and takes its own number when saved.
 *
 * ?account_id=<id> opens it on that account: the account card's "New
 * quote" and a Workspace channel's "New sales quote" (the channel's
 * customer's account, found by ws_channel_sales_quote_account()). The id
 * only chooses the account box's option; the editor lists active accounts
 * alone and saving checks the account again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
// The read-only accountant is told on arrival, not after filling the form in.
if (!validate_erp_access($user)
    || (defined('USER_ERP_READONLY') && USER_ERP_READONLY && !validate_erp_access($user, 'write'))) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
include_once('liveform.class.php');
$liveform = new liveform('add_erp_quote');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_quotes.php';
$self_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_erp_quote.php';

if (!$_POST) {

    // Read before the prefill writes the form into the session: a form
    // already there is one sent back with an error, and keeps what was typed.
    $fresh = !$liveform->field_in_session('issue_date');

    erp_invoice_form_prefill($liveform, null, 'sales');

    $card_options = array('quote' => true, 'valid_days' => ERP_QUOTE_VALID_DAYS, 'currency_follows' => $fresh);
    // The document to copy and the account card the screen was opened from
    // are one value each: an array (?copy[]=x) cast to 1 and took the first.
    $copy_id = max(0, is_scalar($_GET['copy'] ?? null) ? (int) $_GET['copy'] : 0);

    if ($copy_id > 0) {
        $source = erp_quote($copy_id);

        if ($source === null) {
            $liveform->mark_error('', lang('The quote could not be found.'));
        } else {
            // The stored lines (line_data), not the form as it was posted:
            // they are what was priced and what an invoice would be made of.
            $known = erp_quote_lines_known(erp_quote_lines($source));
            $card_options['lines'] = erp_invoice_form_lines($liveform, erp_quote_editor_rows(array('line_data' => json_encode($known['lines']))));

            if ($fresh) {
                $liveform->assign_field_value('account_id', (string) (int) $source['account_id']);
                $liveform->assign_field_value('currency', strtoupper(trim((string) $source['currency'])));
                $liveform->assign_field_value('notes', (string) $source['notes']);
                $liveform->add_notice(h(lang(array('string' => 'Copied from quote {var:1}', 'vars' => (string) $source['full_number']))));

                if ($known['dropped'] > 0) {
                    $liveform->add_warning(h(lang(array('string' => 'Products deleted since the quote was written: {var:1}. Their lines keep the description; pick a product again if one is needed.', 'vars' => pg_format_number($known['dropped'], 0)))));
                }
            }
        }
    }

    // A quote started from an account's card opens on that account.
    $card_account_id = is_scalar($_GET['account_id'] ?? null) ? (int) $_GET['account_id'] : 0;
    if (($card_account_id > 0) && !$liveform->field_in_session('account_id')) {
        $liveform->assign_field_value('account_id', (string) $card_account_id);
        $liveform->assign_field_value('currency', erp_fx_account_currency($card_account_id));
    }

    if (!erp_quotes_ready()) {
        $liveform->mark_error('', lang('Quotes come with the software update; run the update to use them.'));
    }

    $output_templates = erp_quotes_ready() ? erp_quote_templates_box($liveform, (int) $user['id']) : '';

    echo
    pg_page_shell([
        'title' => lang('New quote'),
        'extra classes' => 'erp erp_invoices pg-measure-edit',
        'icon' => 'erp',
        'heading' => lang('New quote'),
        'heading_description' => lang('A priced offer to a customer. It moves no money and no stock; once the customer says yes it becomes an invoice at the prices quoted.'),
        'cancel' => array('enable' => 'true', 'url' => 'erp_quotes.php'),
        'breadcrumb' => array(
            array('label' => lang('Quotes'), 'url' => $list_url),
            array('label' => lang('New quote')),
        ),
    ]) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->get_warnings() . '
    ' . $liveform->output_notices() . '

    <form name="form" action="add_erp_quote.php" method="post" autocomplete="off">
        ' . get_token_field() . pg_form_saved_once_field() . '
        ' . erp_invoice_form_cards($liveform, array_merge($card_options, array(
            'account_picker' => true,
            'columns' => true,
            // The templates fill and keep the lines, so they sit with the
            // form, above the quote, not in the status column.
            'lead' => $output_templates,
            'save_bar' => '
            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                <div class="container">
                    <button type="submit" data-pg-save-shortcut class="btn my-1 btn-solid theme-success"' . (erp_quotes_ready() ? '' : ' disabled') . '><i class="bi bi-file-earmark-text me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Save the quote') . '</span></button>
                </div>
            </nav>',
        ))) . '
    </form>
    ' . pg_picker_script() . erp_account_quick_modal() . '
</main>' .
    output_footer();

    $liveform->remove_form();

} else {

    validate_token_field();
    pg_form_saved_once_open('add_erp_quote');

    // Every field of the form but the lines is one value. One posted as an
    // array counts as not given: (int) read an array account as account 1,
    // (string) wrote "Array" into the notes and trim() stopped the request.
    pg_request_single_values(array_merge(erp_invoice_form_single_fields(), array('template_action', 'template_id', 'template_name', 'template_scope')));

    $liveform->add_fields_to_session();

    $template_action = (string) ($_POST['template_action'] ?? '');
    $readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;

    if ($template_action === 'apply') {
        $template = erp_quote_template_find((int) $liveform->get_field_value('template_id'), (int) $user['id']);

        if ($template === null) {
            $liveform->mark_error('template_id', lang('The template could not be found.'));
        } else {
            // The lines alone, drawn the way the editor draws stored lines. A
            // product deleted since the template was kept is let go: its
            // line stays with its description. Prices kept in another
            // currency than the quote's are left empty for the operator.
            $lines = erp_quote_template_lines($template['form_data']);
            $ids = array_filter(array_map('intval', array_column($lines, 'product_id')));
            $known = erp_quote_template_lines_known($lines, $ids ? (array) db_values("SELECT id FROM products WHERE id IN (" . implode(', ', array_unique($ids)) . ")") : array());
            $template_currency = erp_quote_template_currency($template['form_data']);
            $quote_currency = erp_fx_enabled() ? (string) $liveform->get_field_value('currency') : erp_base_currency();
            $priced = erp_quote_template_fill_prices($known['lines'], $template_currency, $quote_currency, erp_base_currency());
            $rows = erp_quote_editor_rows(array('line_data' => json_encode($priced['lines'])));
            $display = array();
            foreach ($rows as $row) {
                $line = erp_invoice_form_line($row, true);
                if ($priced['empty_prices']) {
                    $line['unit_price'] = '';
                }
                $display[] = $line;
            }
            $liveform->assign_field_value('lines', $display);
            // The lines as they were posted (erp_invoice_form_take_packed())
            // would take the template's place when the form is drawn.
            $liveform->assign_field_value('lines_packed', '');
            $liveform->add_notice(h(lang(array('string' => 'Lines filled from the template {var:1}.', 'vars' => (string) $template['name']))));
            if ($priced['emptied'] > 0) {
                $liveform->add_warning(h(lang(array('string' => 'The template\'s prices are in {var:1}, so {var:2} unit prices were left empty; type them in the quote\'s currency.', 'vars' => array($template_currency, pg_format_number($priced['emptied'], 0))))));
            } elseif ($priced['check']) {
                $liveform->add_warning(h(lang('The template does not name the currency of its prices; check the unit prices before sending the quote. Saving the template again under its name records the currency.')));
            }
            if ($known['dropped'] > 0) {
                $liveform->add_warning(h(lang(array('string' => 'Products deleted since the template was kept: {var:1}. Their lines keep the description; pick a product again if one is needed.', 'vars' => pg_format_number($known['dropped'], 0)))));
            }
        }

        go($self_url);
    } elseif ($template_action === 'save') {
        $read = erp_invoice_form_read($liveform, $user);
        $saved = $read['success']
            ? erp_quote_template_save($liveform->get_field_value('template_name'), (string) $liveform->get_field_value('template_scope'), $read['data']['lines'], (int) $user['id'], $readonly, (string) ($read['data']['currency'] ?? ''))
            : array('success' => false, 'name' => '', 'error' => $read['error']);

        if ($saved['success']) {
            $liveform->assign_field_value('template_id', (string) (int) $saved['template_id']);
            $liveform->assign_field_value('template_name', '');
            $liveform->add_notice(h(lang(array('string' => 'The lines were saved as the template {var:1}.', 'vars' => $saved['name']))));
            log_activity(lang(array('string' => 'erp quote template ({var:1}) was saved', 'vars' => $saved['name'])), $_SESSION['sessionusername']);
        } else {
            // A line out of bounds is marked on its own box; the rest on the name.
            $field = (string) ($saved['field'] ?? '');
            $liveform->mark_error((strpos($field, 'lines[') === 0) ? $field : 'template_name', h($saved['error']));
        }

        go($self_url);
    } elseif ($template_action === 'delete') {
        $deleted = erp_quote_template_delete((int) $liveform->get_field_value('template_id'), (int) $user['id'], $readonly);

        if ($deleted['success']) {
            $liveform->assign_field_value('template_id', '');
            $liveform->add_notice(h(lang(array('string' => 'The template {var:1} was deleted.', 'vars' => $deleted['name']))));
            log_activity(lang(array('string' => 'erp quote template ({var:1}) was deleted', 'vars' => $deleted['name'])), $_SESSION['sessionusername']);
        } else {
            $liveform->mark_error('template_id', h($deleted['error']));
        }

        go($self_url);
    }

    // An empty date gives the quote the usual run; the form reader would put
    // the account's payment term there instead.
    $valid_typed = trim((string) $liveform->get_field_value('due_date'));

    $read = erp_invoice_form_read($liveform, $user);

    if (!$read['success']) {
        $liveform->mark_error($read['field'], $read['error']);
        go($self_url);
    }

    $data = $read['data'];

    if ($valid_typed === '') {
        $data['due_date'] = '';
    }

    $result = erp_quote_save($data, 0, (int) $user['id']);

    if (!$result['success']) {
        $liveform->mark_error($result['field'] ?? '_error', h($result['error']));
        go($self_url);
    }

    log_activity(lang(array('string' => 'erp quote ({var:1}) was created', 'vars' => $result['full_number'])), $_SESSION['sessionusername']);

    $liveform->remove_form();
    $liveform_quote = new liveform('edit_erp_quote');
    $liveform_quote->add_notice(h(lang(array('string' => 'Quote {var:1} saved.', 'vars' => $result['full_number']))));

    pg_form_saved_once_remember('add_erp_quote', PATH . SOFTWARE_DIRECTORY . '/edit_erp_quote.php?id=' . (int) $result['quote_id'], 'edit_erp_quote');

    go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_quote.php?id=' . (int) $result['quote_id']);
}
