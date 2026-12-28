<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a product's sale settings as fields of a product change: the
 * recurring payment, the gift card, the required product, the commission, the
 * e-mail and the contact group after the order, the custom form and the
 * comment a purchase makes, and the product's own form. product_reach_fields.php
 * calls these beside its own fields.
 *
 * The names and the rules are those of GET and PATCH
 * /products/{id}/sale-settings (includes/api/product_sale_settings.php): this
 * file only says how a card carries and shows them.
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
 * Loads the reader of the settings, which answers only to a request of the
 * API or to the panel's own code.
 */
function ws_ps_load()
{
    if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
        define('PG_API_PANEL', true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/api/product_fields.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/api/product_sale_settings.php');
}

/**
 * Every setting, by the route's names and in its order. Pure.
 *
 * @return string[]
 */
function ws_ps_names()
{
    return array('recurring', 'recurring_schedule_editable_by_customer', 'start_days', 'number_of_payments', 'payment_period',
        'gift_card', 'gift_card_email_subject', 'gift_card_email_format', 'gift_card_email_body', 'gift_card_email_page_id',
        'required_product_id', 'commissionable', 'commission_rate_limit',
        'order_receipt_bcc_email_address', 'email_page_id', 'email_bcc', 'contact_group_id',
        'submit_form', 'submit_form_custom_form_page_id', 'submit_form_create', 'submit_form_create_fields',
        'submit_form_update', 'submit_form_update_fields', 'submit_form_update_where_field', 'submit_form_update_where_value', 'submit_form_quantity_type',
        'add_comment', 'add_comment_page_id', 'add_comment_name', 'add_comment_message', 'add_comment_only_for_submit_form_update',
        'product_form', 'form_name', 'form_label_column_width', 'form_quantity_type');
}

/**
 * Whether a new product starts taxable: what the change says of tax wins; a
 * gift card it says nothing of starts without, as on Add Product, since tax
 * is taken when the card is spent. A rate or a rate class given is said too:
 * it would do nothing on an untaxed product. Pure.
 *
 * @param array $values the change's values
 * @return bool
 */
function ws_ps_new_taxable($values)
{
    if (isset($values['taxable'])) {
        return (bool) $values['taxable'];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/new_product_defaults.php');

    $said = (((string) ($values['tax_rate'] ?? '')) !== '') || (((string) ($values['tax_class'] ?? '')) !== '');

    return pg_new_product_defaults(!empty($values['gift_card']) && !$said)['taxable'];
}

/**
 * The product screen's settings around these that neither the change nor the
 * route writes: column of products => the reason's file, as the rows of
 * ws_ai_parity_writes() name it. Pure.
 *
 * @return string[]
 */
function ws_ps_left_out()
{
    return array_fill_keys(
        array('grant_private_access', 'private_folder', 'private_days', 'send_to_page', 'membership_renewal', 'code'),
        'left_out:workspace/product-sale-settings-for-both'
    );
}

/**
 * A product row with its settings in the shape a change keeps, each under
 * "__sale_" and its name; no page, product or group is 0. Pure.
 *
 * @param array $row
 * @param array $form_values api_product_sale_stored_values()
 * @return array
 */
function ws_ps_record($row, $form_values)
{
    ws_ps_load();

    $settings = api_product_sale_present($row, $form_values);

    foreach (ws_ps_names() as $name) {
        $value = $settings[$name];
        $row['__sale_' . $name] = ($value === null) ? 0 : (is_bool($value) ? (int) $value : $value);
    }

    return $row;
}

/**
 * The route's answer to the settings a change names, asked for one product (0
 * for a new one). Null when it names none.
 *
 * @param int        $id
 * @param array      $values field => new value
 * @param array|null $viewer whose pages, products and groups may be chosen;
 *                           null while a change that passed ws_ps_check() is
 *                           written
 * @return array|null
 */
function ws_ps_read($id, $values, $viewer = null)
{
    $values = array_intersect_key((array) $values, array_flip(ws_ps_names()));

    if (!$values) {
        return null;
    }

    ws_ps_load();

    $site = api_product_sale_site($id, (array) $viewer);

    if ($viewer === null) {
        $site = array_fill_keys(array('page', 'form_page', 'product', 'contact_group'), function () {
            return true;
        }) + $site;
    }

    return api_product_sale_read($values, api_product_sale_stored($id), $site);
}

/**
 * A refusal of the reader as a card says it: the field by its label in place
 * of the route's name; '' when nothing was refused. Pure.
 *
 * @param mixed $read
 * @param array $fields the kind's fields
 * @return string
 */
function ws_ps_refusal($read, $fields)
{
    if (!is_array($read) || !isset($read['refused'])) {
        return '';
    }

    $name = (string) $read['refused']['field'];
    $label = (string) ($fields[$name][2] ?? $name);
    $message = (string) $read['refused']['message'];

    if (strpos($message, $name) === 0) {
        return $label . substr($message, strlen($name));
    }

    return (mb_stripos($message, $label) !== false) ? $message : $label . ': ' . $message;
}

/**
 * Why the settings of a change cannot be written, or ''.
 *
 * @param array|null $viewer
 * @param int        $id     0 for a new product
 * @param array      $values
 * @param array      $fields the kind's fields
 * @return string
 */
function ws_ps_check($viewer, $id, $values, $fields)
{
    return ws_ps_refusal(ws_ps_read($id, $values, (array) $viewer), $fields);
}

/**
 * Writes the settings ws_ps_read() answered.
 *
 * @param int        $id
 * @param array|null $read
 */
function ws_ps_write($id, $read)
{
    if ($read !== null) {
        ws_ps_load();
        api_product_sale_write($id, $read);
    }
}

/**
 * The words the product screen shows a value of its lists by.
 *
 * @param string $name
 * @return string[] value => label
 */
function ws_ps_choices($name)
{
    $choices = array(
        'payment_period'                 => array_flip(get_payment_period_options()),
        'gift_card_email_format'         => array('plain_text' => lang('Plain Text'), 'html' => lang('HTML')),
        'submit_form_quantity_type'      => array('One Form per Quantity' => lang('One form/comment per quantity'), 'One Form per Product' => lang('One form/comment per product')),
        'form_quantity_type'             => array('One Form per Quantity' => lang('One form per quantity'), 'One Form per Product' => lang('One form per product')),
        'submit_form_update_where_field' => array('reference_code' => lang('Reference Code')),
    );

    return $choices[$name] ?? array();
}

/**
 * Form fields by their labels, a field without one by its name.
 *
 * @param array $ids
 * @return string[] id => words
 */
function ws_ps_form_field_labels($ids)
{
    $ids = array_filter(array_map('intval', (array) $ids));
    $labels = array();

    foreach ($ids ? (array) db_items("SELECT id, name, label FROM form_fields WHERE id IN (" . implode(', ', $ids) . ")") : array() as $row) {
        $label = trim(html_entity_decode(strip_tags((string) $row['label']), ENT_QUOTES, 'UTF-8'));
        // A label is often written with the colon the card adds itself.
        $label = rtrim($label, ': ');
        $labels[(int) $row['id']] = ($label !== '') ? $label : (string) $row['name'];
    }

    return $labels;
}

/**
 * A setting as a card and a decision show it: a page, a product and a form
 * field by name, one that is gone by its number. Null for a value
 * ws_change_show() shows itself.
 *
 * @param string $name
 * @param mixed  $value
 * @param int    $limit
 * @return string|null
 */
function ws_ps_show($name, $value, $limit = 300)
{
    $id = is_scalar($value) ? (int) $value : 0;

    switch ($name) {
        case 'commission_rate_limit':
            // The screen leaves a rate and a number of payments without a limit blank.
            return ((float) $value > 0) ? (string) $value . '%' : lang('(empty)');

        case 'number_of_payments':
            return ($id > 0) ? (string) $id : lang('(empty)');

        case 'form_label_column_width':
            return ($id > 0) ? $id . '%' : lang('(empty)');

        case 'payment_period':
        case 'gift_card_email_format':
        case 'submit_form_quantity_type':
        case 'form_quantity_type':
            $text = ws_ps_choices($name)[(string) $value] ?? (string) $value;
            break;

        case 'submit_form_update_where_field':
            $text = ws_ps_choices($name)[(string) $value] ?? (($id > 0) ? (ws_ps_form_field_labels(array($id))[$id] ?? '#' . $id) : (string) $value);
            break;

        case 'gift_card_email_page_id':
        case 'email_page_id':
        case 'submit_form_custom_form_page_id':
        case 'add_comment_page_id':
            $text = ($id > 0) ? ((string) db_value("SELECT page_name FROM page WHERE page_id = '" . $id . "'") ?: '#' . $id) : '';
            break;

        case 'required_product_id':
            $product = ($id > 0) ? db_item("SELECT name, short_description FROM products WHERE id = '" . $id . "' LIMIT 1") : null;
            $text = $product ? pg_bundle_item_label($product) : (($id > 0) ? '#' . $id : '');
            break;

        case 'contact_group_id':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

            // Its name is for a reader who reaches it (ws_change_reader_field()).
            $text = ($id > 0) ? ws_ai_cn_groups_hidden() : '';
            break;

        case 'submit_form_create_fields':
        case 'submit_form_update_fields':
            // The empty side of a deletion comes as ''.
            $value = is_array($value) ? $value : array();
            $labels = ws_ps_form_field_labels(array_column($value, 'form_field_id'));
            $text = implode(' · ', array_map(function ($item) use ($labels) {
                return ($labels[(int) $item['form_field_id']] ?? '#' . (int) $item['form_field_id']) . ': ' . (((string) $item['value'] === '') ? lang('(empty)') : $item['value']);
            }, $value));
            break;

        default:
            return null;
    }

    if ($text === '') {
        return lang('(empty)');
    }

    return (mb_strlen($text) > $limit) ? rtrim(mb_substr($text, 0, $limit - 1)) . '…' : $text;
}
