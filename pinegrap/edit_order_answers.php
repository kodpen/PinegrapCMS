<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Edit the answers" of View Order: a typing mistake in the product form of
 * one piece of an order line (the name engraved on it) is corrected, until
 * that piece has left the shop. The rules and the write are
 * includes/fn/order_line_answers.php; a file the customer sent is shown and
 * not changed.
 *
 * Called with ?order_id=&item=&piece= and, as View Order, &send_to=.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

if (pg_post_body_discarded()) {
    output_error(lang('The request was too large for this server and arrived empty.'), 413);
}

$user = validate_user();
validate_ecommerce_access($user);

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_answers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/save_bar.php');

// Each of these is one value: one sent as an array counts as not given.
pg_request_single_values(array('order_id', 'item', 'piece'));

$order_id = (int) ($_REQUEST['order_id'] ?? 0);
$item_id = (int) ($_REQUEST['item'] ?? 0);
$piece = (int) ($_REQUEST['piece'] ?? 0);

$line = pg_order_line_answers_line($order_id, $item_id);

if (!$line) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

$liveform = new liveform('edit_order_answers');
$order_url = PATH . SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode(pg_send_to_url(''));

// Back to the order with a message there; nothing typed here is kept.
$leave = function ($refusal, $notice = '', $notice_html = '') use ($liveform, $order_url) {
    $liveform->remove_form();
    $target = new liveform('view_order');

    if ($refusal !== '') {
        $target->mark_error('_error', h($refusal));
    } else {
        $target->add_notice(h($notice) . $notice_html);
    }

    go($order_url);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_token_field();

    // What was typed comes back with a refusal.
    $liveform->add_fields_to_session();

    $posted = array();
    $was = array();
    $opened = array();

    foreach ($_POST as $name => $value) {
        if (preg_match('/^answer_(\d+)(_was|_opened)?$/D', (string) $name, $part) !== 1) {
            continue;
        }

        if (!isset($part[2])) {
            $posted[(int) $part[1]] = $value;
        } elseif ($part[2] === '_was') {
            $was[(int) $part[1]] = $value;
        } else {
            $opened[(int) $part[1]] = $value;
        }
    }

    $saved = pg_order_line_answers_save($order_id, $item_id, $piece, $posted, $was, $opened);

    // The form can answer a busy moment, not a piece that has left.
    if (in_array($saved['refusal'], array('busy', 'failed'), true)) {
        $liveform->mark_error('_error', h(pg_order_line_answers_refusal_text($saved['refusal'])));
        go(pg_order_line_answers_url($order_id, $item_id, $piece));
    }

    if ($saved['refusal'] !== '') {
        $leave(pg_order_line_answers_refusal_text($saved['refusal']));
    }

    foreach ($saved['errors'] as $field_id => $message) {
        $liveform->mark_error('answer_' . $field_id, $message);
    }

    // The other person's text is named; saved again, the typed one replaces it.
    foreach ($saved['conflicts'] as $field_id) {
        $field = $saved['fields'][$field_id];
        $now = implode(', ', (array) $field['shown']);

        if ($field['wysiwyg'] === 1) {
            $now = pg_form_rich_answer_text($now);
        }

        $liveform->mark_error('answer_' . $field_id, ($now === '')
            ? h(lang(array('string' => '{var:1} was emptied by somebody else while this form was open. Save again to put your text there.', 'vars' => array($field['label']))))
            : h(lang(array('string' => '{var:1} was changed by somebody else while this form was open and now reads: {var:2}. Save again to put your text in its place.', 'vars' => array($field['label'], $now)))));
        $liveform->assign_field_value('answer_' . $field_id . '_was', pg_submitted_form_was_value($field['shown']));
        $liveform->assign_field_value('answer_' . $field_id . '_opened', pg_submitted_form_opened_mark($field['shown']));
    }

    if ($saved['errors'] || $saved['conflicts']) {
        go(pg_order_line_answers_url($order_id, $item_id, $piece));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_forms.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_answers.php');
    $kept = pg_subscription_answers_left_html(pg_subscription_answers_left($order_id, $item_id, $piece, $saved['fields'], $saved['changes']), pg_shop_part_open('subscriptions'));
    $leave('', pg_order_line_answers_notice($saved['changed'], pg_order_line_answers_proof_state($order_id, $item_id), pg_order_made_forms_count($item_id)), ($kept === '') ? '' : ' ' . $kept);
}

$refusal = pg_order_line_answers_refusal($line['status'], $piece, $line['pieces'], $line['units']);
$fields = ($refusal === '') ? pg_order_line_answers_fields($item_id, $piece) : array();

if (($refusal === '') && !array_filter(array_column($fields, 'editable'))) {
    $refusal = 'missing';
}

if ($refusal !== '') {
    $leave(pg_order_line_answers_refusal_text($refusal));
}

$output_fields = '';
$pickers = array();
$editors = array();

foreach ($fields as $field) {
    $label = h($field['label']);
    $name = 'answer_' . $field['id'];

    if (!$field['editable']) {
        $output_fields .= '
                        <div class="mb-5">
                            <div class="form-label">' . $label . '</div>
                            ' . ($field['file_html'] ?? h(implode(', ', (array) $field['shown']))) . '
                            <div class="form-text">' . h(lang('A file the customer sent is not changed here.')) . '</div>
                        </div>';
        continue;
    }

    $several = pg_order_line_answers_several($field);

    if (!$liveform->field_in_session($name)) {
        $liveform->assign_field_value($name, $field['shown']);
        $liveform->assign_field_value($name . '_was', pg_submitted_form_was_value($field['shown']));
        $liveform->assign_field_value($name . '_opened', pg_submitted_form_opened_mark($field['shown']));
    }

    $output_label = '<label class="form-label" for="' . $name . '">' . $label . '</label>';
    $required = $field['required'] ? array('required' => 'required') : array();
    $box = array('type' => 'text', 'name' => $name, 'id' => $name, 'class' => 'form-control', 'autocomplete' => 'off') + $required;

    if ($field['maxlength'] > 0) {
        $box['maxlength'] = $field['maxlength'];
    }

    switch ($field['type']) {
        case 'pick list':
            $options = pg_submitted_form_empty_choice(pg_submitted_form_keep_stored_options($field['options'], $field['shown'], $field['id'], $field), $field['shown'], $field);
            $select = array('type' => 'select', 'name' => $name . ($several ? '[]' : ''), 'id' => $name, 'options' => pg_submitted_form_pick_list_options($options), 'class' => 'form-control') + ($several ? array('multiple' => 'multiple') : $required);

            // A list with every choice taken off posts the hidden field alone.
            $output_control = ($several ? '<input type="hidden" name="' . $name . '" value="">' : '') . $output_label . $liveform->output_field($select);
            break;

        case 'radio button':
        case 'check box':
            $output_choices = '';

            foreach (pg_submitted_form_keep_stored_options($field['options'], $field['shown'], $field['id'], $field) as $option) {
                $choice = array('name' => $name . ($several ? '[]' : ''), 'id' => $name . '_' . $option['id'], 'value' => $option['value']);
                $output_choices .= '
                                <div class="form-field">
                                    ' . ($several
                                        ? $liveform->output_field($choice + array('type' => 'checkbox', 'class' => 'check pg-checkbox'))
                                        : $liveform->output_field($choice + array('type' => 'radio', 'class' => 'radio') + $required)) . '
                                    <label class="pg-text-2" for="' . h($name . '_' . $option['id']) . '">' . h($option['label']) . '</label>
                                </div>';
            }

            $output_control = '<input type="hidden" name="' . $name . '" value="">
                            <fieldset>
                                <legend class="form-label">' . $label . '</legend>' . $output_choices . '
                            </fieldset>';
            break;

        case 'text area':
            if ($field['wysiwyg'] === 1) {
                $editors[] = $name;
                unset($box['required']);
            }

            $output_control = $output_label . $liveform->output_field(array('type' => 'textarea', 'rows' => ($field['wysiwyg'] === 1) ? 10 : max(2, min(10, $field['rows'])), 'dir' => 'auto', 'class' => 'form-control pg-fit-text') + $box);
            break;

        case 'date':
            $pickers['date'] = true;
            $output_control = $output_label . $liveform->output_field(array('maxlength' => '10', 'data-pg-date' => '') + $box);
            break;

        case 'date and time':
            $pickers['date and time'] = true;
            $output_control = $output_label . $liveform->output_field(array('maxlength' => '22', 'data-pg-datetime' => '') + $box);
            break;

        case 'time':
            $pickers['time'] = true;
            $output_control = $output_label . $liveform->output_field(array('maxlength' => '11', 'data-pg-time' => '') + $box)
                . '<div class="form-text">' . h(lang(array('string' => 'Format: {var:1}', 'vars' => array(pg_time_format_help())))) . '</div>';
            break;

        case 'email address':
            $output_control = $output_label . $liveform->output_field(array('type' => 'email') + $box);
            break;

        default:
            $output_control = $output_label . $liveform->output_field(array('dir' => 'auto') + $box);
    }

    // A date is as wide as what it holds.
    $output_fields .= '
                        <div class="mb-5' . (($field['type'] === 'date') ? ' pg-field-span-4' : '') . '">
                            ' . $output_control . '
                        </div>';
}

$output_scripts = '';

if (isset($pickers['date and time'])) {
    $output_scripts .= get_date_time_picker_format();
} elseif (isset($pickers['date'])) {
    $output_scripts .= get_date_picker_format();
}

if (isset($pickers['time'])) {
    $output_scripts .= get_time_picker_format();
}

if ($pickers) {
    $output_scripts .= pg_fields_script();
}

if ($editors) {
    $output_scripts .= get_wysiwyg_editor_code($editors, true, 0, false, '', false) . pg_submitted_form_was_editor_script();
}

$editable_names = array();

foreach ($fields as $field) {
    if ($field['editable']) {
        $editable_names[] = 'answer_' . $field['id'];
    }
}

$piece_text = pg_order_line_answers_piece_text($piece, $line['pieces'], ' ');

echo
    pg_page_shell(array(
        'title'               => lang('Edit the answers'),
        'extra classes'       => 'store pg-measure-edit',
        'icon'                => 'store',
        'heading'             => lang('Edit the answers'),
        'heading_description' => h($line['name'] . $piece_text),
        'cancel'              => array('enable' => 'true', 'url' => $order_url),
        'breadcrumb'          => array(
            array('label' => lang('All Orders'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php'),
            array('label' => lang(array('string' => 'Order {var:1}', 'vars' => array($line['order_number']))), 'url' => h($order_url)),
            array('label' => lang('Edit the answers')),
        ),
    )) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->output_notices() . '
    <form method="post" action="edit_order_answers.php" autocomplete="off">
        ' . get_token_field() . '
        <input type="hidden" name="order_id" value="' . $order_id . '">
        <input type="hidden" name="item" value="' . $item_id . '">
        <input type="hidden" name="piece" value="' . $piece . '">
        <input type="hidden" name="send_to" value="' . h(pg_send_to_url('')) . '">
        ' . pg_submitted_form_was_fields($liveform, $editable_names) . '
        <div class="row g-7">
            <div class="col-12 lg:col-8 2xl:col-9 order-1">
                <div class="card mb-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Form') . $piece_text) . '</h2>
                    <div class="card-body">
                        <p class="form-text mt-0 mb-5">' . h(lang('Correct what the customer typed for this product. The prints, the export and the customer\'s order page show the new text; no e-mail is sent.')) . '</p>' . $output_fields . '
                    </div>
                </div>
            </div>
            <div class="col-12 lg:col-4 2xl:col-3 order-2">
                <div class="position-sticky" style="top:3.3rem;">
                    <div class="card mb-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Order')) . '</h2>
                        <div class="card-body pt-0">
                            <dl class="pg-kv">
                                <div><dt>' . h(lang('Order Number')) . '</dt><dd><a class="pg-link-secondary" href="' . h($order_url) . '">' . h($line['order_number']) . '</a></dd></div>
                                <div><dt>' . h(lang('Product')) . '</dt><dd class="text-break">' . h($line['name']) . '</dd></div>
                                ' . ((($line['code'] !== '') && ($line['code'] !== $line['name'])) ? '<div><dt>' . h(lang('SKU')) . '</dt><dd class="text-break">' . h($line['code']) . '</dd></div>' : '') . '
                                <div><dt>' . h(lang('Quantity')) . '</dt><dd>' . (int) $line['quantity'] . '</dd></div>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>
            ' . pg_save_bar('
                <a class="pg-button pg-button-quiet" href="' . h($order_url) . '">' . h(lang('Cancel')) . '</a>
                <button type="submit" data-pg-save-shortcut class="pg-button pg-button-fill">' . h(lang('Save')) . '</button>') . '
        </div>
    </form>
    ' . $output_scripts . '
</main>' . output_footer();

$liveform->remove_form();
