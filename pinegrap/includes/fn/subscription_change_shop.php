<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The change of a subscription by the shop, for a customer who asks: the
 * product, the quantity and the product form's answers
 * (edit_subscription.php). What may be chosen, the amount and the write are
 * the customer's own (subscription_change.php); an amount that goes up is
 * told first (pg_subscription_change_effect()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_account.php');

/**
 * The address of the screen that changes a subscription.
 *
 * @param int $id
 * @param int $product_id the product looked at, 0 for the one renewed now
 * @param int $quantity
 * @return string
 */
function pg_subscription_change_shop_url($id, $product_id = 0, $quantity = 0)
{
    return 'edit_subscription.php?id=' . (int) $id . (((int) $product_id > 0) ? '&product=' . (int) $product_id . '&quantity=' . (int) $quantity : '');
}

/**
 * What a change by the shop does, in the shop's words: the amount first, then
 * when it counts. Pure but for the site's number and date form and the words.
 *
 * @param array  $row     the row before the change, with its facts
 * @param array  $effect  pg_subscription_change_effect()
 * @param string $goods   "2 × Name"
 * @return string[] plain text
 */
function pg_subscription_change_shop_words($row, array $effect, $goods)
{
    $money = function ($amount) use ($row) {
        return trim(pg_money_figure((int) $amount / 100, (string) $row['currency']) . ' ' . (string) $row['currency']);
    };
    $day = function ($time) {
        return (string) get_absolute_time(array('timestamp' => (int) $time, 'type' => 'date', 'format' => 'plain_text'));
    };
    $next = (int) $row['next_charge_at'];
    $words = array(pg_subscription_change_after_resume($row)
        ? lang(array('string' => '{var:1} from the first renewal after the subscription is resumed.', 'vars' => array($goods)))
        : lang(array('string' => '{var:1} from the renewal of {var:2} on.', 'vars' => array($goods, $day($next)))));

    // Told before for a day after the next charge.
    $list = array();

    foreach ($effect['steps'] as $step) {
        if ($step['date'] > date('Y-m-d', $next)) {
            $list[] = lang(array('string' => '{var:1} from {var:2} on', 'vars' => array($money($step['amount']), $day((int) strtotime($step['date'])))));
        }
    }

    if ($list) {
        if ($effect['from'] > 0) {
            $list[] = lang(array('string' => '{var:1} from {var:2} on', 'vars' => array($money($effect['amount']), $day($effect['from']))));
        }

        $words[] = lang(array('string' => 'What the customer was told before stands, so {var:1} is charged first, then: {var:2}.', 'vars' => array($money($effect['until']), implode(', ', $list))))
            . ($effect['ends'] ? ' ' . lang(array('string' => 'It would cost {var:1}, but the last payment comes before that amount may be charged.', 'vars' => array($money($effect['amount'])))) : '');
    } elseif ($effect['ends']) {
        $words[] = lang(array('string' => 'It would cost {var:1}, but the last payment comes before a higher amount may be charged: {var:2} stays.', 'vars' => array($money($effect['amount']), $money($effect['until']))));
    } elseif ($effect['from'] > $next) {
        $words[] = lang(array('string' => 'The amount goes up, so the customer is told two weeks ahead: {var:1} is charged until then, and {var:2} from {var:3} on.',
            'vars' => array($money($effect['until']), $money($effect['amount']), $day($effect['from']))));
    } elseif ((int) $effect['amount'] === (int) $row['amount']) {
        $words[] = lang(array('string' => 'The amount stays {var:1}.', 'vars' => array($money($row['amount']))));
    } else {
        $words[] = lang(array('string' => 'New amount: {var:1} (now {var:2}).', 'vars' => array($money($effect['amount']), $money($row['amount']))));
    }

    return $words;
}

/**
 * Whether the customer hears of a change by mail, in words.
 *
 * @param bool $rise whether an amount that goes up waits
 * @return string plain text
 */
function pg_subscription_change_shop_mail_text($rise)
{
    if (pg_subscription_change_mails() || ($rise && pg_subscription_price_mail_on())) {
        return lang('The customer is e-mailed.');
    }

    return lang('No e-mail tells the customer: no campaign profile with the action Subscription Changed is on.');
}

/**
 * What the shop reads before it cancels a subscription: when it ends and
 * whether an e-mail tells the customer. A flow that only may mail is passed
 * over in silence.
 *
 * @param array $row the subscriptions row with pg_subscription_skip_facts_sql()
 * @return string plain text
 */
function pg_subscription_cancel_shop_question($row)
{
    $over = pg_subscription_cancel_ends_now($row);

    if (pg_subscription_told_by_mail('subscription_cancelled', 'subscription.cancelled')) {
        return $over
            ? lang('Nothing more is charged and the subscription ends; the customer is e-mailed. This cannot be undone.')
            : lang('Nothing more is charged. The subscription runs until the end of the period already paid, and the customer is e-mailed. This cannot be undone.');
    }

    return ($over
        ? lang('Nothing more is charged and the subscription ends. This cannot be undone.')
        : lang('Nothing more is charged. The subscription runs until the end of the period already paid. This cannot be undone.'))
        . (pg_event_flow_mails('subscription.cancelled') ? '' : ' ' . lang('No e-mail tells the customer: no campaign profile with the action Subscription Cancelled is on.'));
}

/**
 * A product form's piece as the panel draws it. Bootstrap 6.
 *
 * @param array $block one of _pg_cart_item_form_blocks()
 * @return string HTML
 */
function pg_subscription_change_shop_form_html($block)
{
    $hooks = array('date' => array('date', ' data-pg-date maxlength="10"'), 'datetime-local' => array('date and time', ' data-pg-datetime maxlength="22"'), 'time' => array('time', ' data-pg-time maxlength="11"'));
    $html = ($block['count'] > 1)
        ? '<div class="pg-group-label">' . h(lang(array('string' => '{var:1} of {var:2}', 'vars' => array((int) $block['number'], (int) $block['count'])))) . '</div>' : '';

    foreach ($block['fields'] as $field) {
        $attributes = ' name="' . h($field['name']) . '"' . ($field['control_required'] && ($field['type'] !== 'checkbox') ? ' required' : '');
        $label = '<label class="form-label" for="' . h($field['id']) . '">' . h($field['label']) . '</label>';

        switch ($field['kind']) {
            // The shop's own rich text, as the product's page shows it.
            case 'info':
                $control = '<div class="form-text mt-0">' . $field['info'] . '</div>';
                break;

            case 'select':
                $control = $label . '<select class="form-control" id="' . h($field['id']) . '"' . $attributes . ($field['multiple'] ? ' multiple' : '') . '>' . _pg_cart_item_form_options_html($field) . '</select>';
                break;

            case 'choice':
                $control = '';

                foreach ($field['options'] as $option) {
                    $control .= '<div class="form-field"><input type="' . $field['type'] . '" class="' . (($field['type'] === 'checkbox') ? 'check pg-checkbox' : 'radio') . '" id="' . h($option['id']) . '" value="' . h($option['value']) . '"'
                        . $attributes . ($option['selected'] ? ' checked' : '') . '><label class="pg-text-2" for="' . h($option['id']) . '">' . h($option['label']) . '</label></div>';
                }

                $control = '<fieldset><legend class="form-label">' . h($field['label']) . '</legend>' . $control . '</fieldset>';
                break;

            case 'textarea':
                $control = $label . '<textarea class="form-control pg-fit-text" dir="auto" id="' . h($field['id']) . '" rows="' . max(2, min(10, (int) $field['rows'])) . '"' . $attributes
                    . (($field['maxlength'] > 0) ? ' maxlength="' . (int) $field['maxlength'] . '"' : '') . '>' . h($field['value']) . '</textarea>';
                break;

            default:
                $hook = $hooks[$field['type']] ?? null;
                $value = ($hook && ($field['value'] !== '')) ? prepare_form_data_for_output($field['value'], $hook[0]) : $field['value'];
                $control = $label . '<input type="' . (($field['type'] === 'email') ? 'email' : 'text') . '" class="form-control" dir="auto" autocomplete="off" id="' . h($field['id']) . '" value="' . h($value) . '"' . $attributes
                    . ($hook ? $hook[1] : (($field['maxlength'] > 0) ? ' maxlength="' . (int) $field['maxlength'] . '"' : '')) . '>';
        }

        $html .= '
                        <div class="mb-5' . (($field['type'] === 'date') ? ' pg-field-span-4' : '') . '">' . $control . '</div>';
    }

    return $html;
}

/**
 * The scripts the drawn form's date and time boxes need.
 *
 * @param array $blocks _pg_cart_item_form_blocks()
 * @return string HTML
 */
function pg_subscription_change_shop_scripts(array $blocks)
{
    $types = array();

    foreach ($blocks as $block) {
        $types = array_merge($types, array_column($block['fields'], 'type'));
    }

    $script = in_array('datetime-local', $types, true) ? get_date_time_picker_format() : (in_array('date', $types, true) ? get_date_picker_format() : '');
    $script .= in_array('time', $types, true) ? get_time_picker_format() : '';

    return ($script !== '') ? $script . pg_fields_script() : '';
}

/* ---------------------------------------------------------------------------
   A change asked for without the screen (the API, the assistant)
   --------------------------------------------------------------------------- */

/**
 * A change as the screen's form would post it, checked and priced, with
 * nothing written. Answers that are not given stay as the renewals carry
 * them, by the field or by its name.
 *
 * @param int        $id
 * @param int        $product_id 0 for the one renewed now
 * @param int        $quantity   0 for the one renewed now
 * @param array|null $given      field_id, unit (1 when left out) and value;
 *                               a field with several choices once a choice
 * @return array result ('' when it can be saved, same when it changes
 *               nothing, else a refusal's code or answers) and errors; row,
 *               product, quantity, same, effect and post
 *               (pg_subscription_change_posted()) once the goods are priced
 */
function pg_subscription_change_shop_plan($id, $product_id, $quantity, $given = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');

    $refused = function ($code, $product = null) {
        return array('result' => $code, 'errors' => array(pg_subscription_change_refusal_text($code, $product)));
    };

    if (!pg_subscriptions_ready() || !pg_subscription_line_ready()) {
        return $refused('not_found');
    }

    $io = pg_subscription_change_io();
    $row = call_user_func($io['read'], (int) $id);

    if (!is_array($row)) {
        return $refused('not_found');
    }

    $code = pg_subscription_change_refusal($row);

    if ($code !== '') {
        return $refused($code);
    }

    $product_id = ((int) $product_id > 0) ? (int) $product_id : (int) $row['change_product_id'];
    $quantity = ((int) $quantity > 0) ? (int) $quantity : (int) $row['change_quantity'];
    $product = call_user_func($io['product'], $row, $product_id);
    $code = pg_subscription_change_line_refusal($row, $product, $quantity);

    if ($code !== '') {
        return $refused($code, $product);
    }

    $same = pg_subscription_change_is_same($row, $product_id, $quantity);
    $quote = $same ? array('amount' => (int) $row['amount']) : call_user_func($io['quote'], $row, $product_id, $quantity);

    if (!is_array($quote)) {
        return $refused('gone');
    }

    $fields = pg_subscription_change_fields($product);
    $pieces = $fields ? pg_product_form_pieces($product['form_quantity_type'], $quantity, 0) : 0;
    $filled = pg_subscription_change_shop_answers($fields, pg_subscription_change_answers_dealt(pg_subscription_change_answers_now($row), $fields), (array) $given, $id, $pieces);
    $effect = pg_subscription_change_effect($row, (int) $quote['amount'], true, null, $same);
    $plan = array(
        'result'   => pg_subscription_change_shop_result($row, $same, $given ?: null),
        'errors'   => $filled['errors'],
        'row'      => $row,
        'product'  => $product,
        'quantity' => $quantity,
        'same'     => $same,
        'effect'   => $effect,
        'post'     => array('product' => $product_id, 'quantity' => $quantity, 'amount' => (int) $quote['amount'], 'day' => date('Y-m-d', (int) $row['next_charge_at']),
            'state' => pg_subscription_change_state($row, $effect)) + $filled['post'],
    );

    if (!$plan['errors'] && $fields && ($plan['result'] === '')) {
        $posted = pg_subscription_change_answers_posted($fields, pg_subscription_change_options($fields), $id, $pieces, $plan['post']);
        $plan['errors'] = $posted['errors'];
        $plan['result'] = pg_subscription_change_shop_result($row, $same, $posted['answers']);
    }

    $plan['result'] = $plan['errors'] ? 'answers' : $plan['result'];

    return $plan;
}

/**
 * Whether a change would be written, by the rule pg_subscription_change_set()
 * has for it. Pure.
 *
 * @param array        $row     the row with its facts
 * @param bool         $same    the product and the quantity stay
 * @param array[]|null $answers the form answers it would carry, null for none
 *                              given
 * @return string same when nothing would be, else ''
 */
function pg_subscription_change_shop_result($row, $same, $answers)
{
    return ($same && (($answers === null) || ($answers === pg_subscription_line_answers($row['line_answers'] ?? null)))) ? 'same' : '';
}

/**
 * The answers of a change as the form posts them: those given over those the
 * renewals carry. Pure but for lang().
 *
 * @param array $fields pg_subscription_change_fields()
 * @param array $dealt  pg_subscription_change_answers_dealt()
 * @param array $given  field_id, unit and value
 * @param int   $id     the subscription
 * @param int   $pieces how many pieces have a form
 * @return array post and errors (plain text)
 */
function pg_subscription_change_shop_answers(array $fields, array $dealt, array $given, $id, $pieces)
{
    $types = array_column($fields, 'type', 'id');
    $values = array();
    $errors = array();
    $name = function ($unit, $field_id) use ($id) {
        return 'order_item_' . (int) $id . '_quantity_number_' . (int) $unit . '_form_field_' . (int) $field_id;
    };

    foreach ($dealt as $answer) {
        if ($answer['data'] !== '') {
            $values[$name($answer['quantity_number'], $answer['form_field_id'])][] = $answer['data'];
        }
    }

    $new = array();

    foreach ($given as $answer) {
        // One without a value would empty the answer, and a list be kept as a word.
        if (!is_array($answer) || !is_scalar($answer['field_id'] ?? 0) || !is_scalar($answer['unit'] ?? 1) || !array_key_exists('value', $answer)
            || is_bool($answer['value']) || (!is_scalar($answer['value']) && ($answer['value'] !== null))) {
            $errors[] = lang('Each answer must be an object of {field_id, value}.');
            continue;
        }

        $field_id = (int) ($answer['field_id'] ?? 0);
        $unit = (int) ($answer['unit'] ?? 1);

        if (!isset($types[$field_id]) || in_array((string) $types[$field_id], array('information', 'file upload'), true) || ($unit < 1) || ($unit > (int) $pieces)) {
            $errors[] = lang(array('string' => 'The product has no field {var:1} for piece {var:2}.', 'vars' => array($field_id, $unit)));
            continue;
        }

        $new[$name($unit, $field_id)][] = (string) $answer['value'];
    }

    $several = array();

    foreach ($fields as $field) {
        $several[(int) $field['id']] = !empty($field['multiple']) || ((string) $field['type'] === 'check box');
    }

    $labels = array();

    foreach ($fields as $field) {
        $labels[(int) $field['id']] = (trim((string) ($field['label'] ?? '')) !== '') ? (string) $field['label'] : (string) $field['name'];
    }

    foreach ($new as $key => $list) {
        $field_id = (int) substr($key, strrpos($key, '_') + 1);

        if ((count($list) > 1) && !$several[$field_id]) {
            $errors[] = lang(array('string' => 'The field {var:1} takes one answer and was sent more than once.', 'vars' => array($labels[$field_id])));
        }

        // The form's own check reads a date in the site's order as well, so
        // one in another order would be kept as another day.
        if (in_array((string) $types[$field_id], array('date', 'date and time'), true) && (trim(end($list)) !== '')
            && !preg_match('/^\d{4}-\d{1,2}-\d{1,2}(\s|T|$)/', trim(end($list)))) {
            $errors[] = lang(array('string' => '{var:1} must be a day in YYYY-MM-DD form.', 'vars' => array($labels[$field_id])));
        }
    }

    $post = array();

    foreach ($new + $values as $key => $list) {
        $post[$key] = $several[(int) substr($key, strrpos($key, '_') + 1)] ? $list : end($list);
    }

    return array('post' => $post, 'errors' => array_values(array_unique($errors)));
}
