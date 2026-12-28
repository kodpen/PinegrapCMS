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
    $words = array(lang(array('string' => '{var:1} from the renewal of {var:2} on.', 'vars' => array($goods, $day($next)))));

    if ($effect['ends']) {
        $words[] = lang(array('string' => 'It would cost {var:1}, but the last payment comes before a higher amount may be charged: {var:2} stays.', 'vars' => array($money($effect['amount']), $money($effect['charged']))));
    } elseif ($effect['from'] > $next) {
        $words[] = lang(array('string' => 'The amount goes up, so the customer is told two weeks ahead: {var:1} is charged until then, and {var:2} from {var:3} on.',
            'vars' => array($money($effect['charged']), $money($effect['amount']), $day($effect['from']))));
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
