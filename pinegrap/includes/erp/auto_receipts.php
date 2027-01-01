<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the setting of the automatic receipts: the switch and the till the
 * money of a paid order goes to, one for each payment method and currency.
 *
 * Two rows of config_text: erp_auto_receipts ('1' is on) and
 * erp_auto_receipt_tills (JSON: payment method => currency => till id). They
 * are read by erp_auto_receipts_settings() and written by
 * erp_auto_receipts_save() alone. A till holds one currency, so the map needs
 * both. A till that was taken off, deleted or moved to another currency reads
 * as none named: erp_auto_receipt_till() says which.
 *
 * Nothing here writes a receipt: that is auto_receipt_writer.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_settings_fold.php');

// The config_text rows.
define('ERP_AUTO_RECEIPTS_SWITCH', 'erp_auto_receipts');
define('ERP_AUTO_RECEIPTS_TILLS', 'erp_auto_receipt_tills');

// The map's key for an order paid at the door. orders.payment_method holds
// 'Offline Payment' for it and for a bank transfer; the mark in front keeps it
// apart from a method an added provider brings.
define('ERP_AUTO_RECEIPTS_COD', '#cod');

// The same for a booking's deposit, paid at the counter on arrival.
define('ERP_AUTO_RECEIPTS_ARRIVAL', '#arrival');

/**
 * Whether the card is drawn and saved: the table the setting is kept in is
 * there.
 *
 * @return bool
 */
function erp_auto_receipts_ready()
{
    return pg_schema_has('config_text');
}

/**
 * The setting from its two stored texts. Anything but '1' is off; an entry
 * that is no method, currency code and till id is left out. Pure.
 *
 * @param string $switch
 * @param string $map JSON
 * @return array on (bool), tills (method => currency => till id)
 */
function erp_auto_receipts_parse($switch, $map)
{
    $tills = array();
    $decoded = json_decode((string) $map, true);

    foreach (is_array($decoded) ? $decoded : array() as $method => $currencies) {
        if (((string) $method === '') || !is_array($currencies)) {
            continue;
        }

        foreach ($currencies as $currency => $till_id) {
            if ((preg_match('/^[A-Z]{3}$/', (string) $currency) === 1) && is_scalar($till_id) && ((int) $till_id > 0)) {
                $tills[$method][$currency] = (int) $till_id;
            }
        }
    }

    return array('on' => ((string) $switch === '1'), 'tills' => $tills);
}

/**
 * The map as it is stored: '' when no till is named. Pure.
 *
 * @param array $tills method => currency => till id
 * @return string|false false when it cannot be written as JSON
 */
function erp_auto_receipts_encode($tills)
{
    $tills = array_filter((array) $tills);

    return empty($tills) ? '' : json_encode($tills, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT);
}

/**
 * The setting as stored.
 *
 * @return array on (bool), tills (method => currency => till id)
 */
function erp_auto_receipts_settings()
{
    return erp_auto_receipts_parse(pg_config_text(ERP_AUTO_RECEIPTS_SWITCH), pg_config_text(ERP_AUTO_RECEIPTS_TILLS));
}

/**
 * The map's key for an order's payment, '' for one that brings no money into
 * a till by itself: an order put on the customer's account, or one without a
 * payment method. Pure.
 *
 * @param string   $payment_method orders.payment_method
 * @param bool|int $on_account     orders.erp_on_account
 * @param bool     $cod_on         pg_cod_event_on()
 * @param bool|int $hands_over     pg_order_hands_over()
 * @param bool     $on_arrival     pg_order_paid_on_arrival(), asked first as
 *                                 pg_order_offline_unpaid_label() does
 * @return string
 */
function erp_auto_receipt_method($payment_method, $on_account, $cod_on, $hands_over, $on_arrival = false)
{
    if ((bool) (int) $on_account) {
        return '';
    }

    if ($on_arrival) {
        return ERP_AUTO_RECEIPTS_ARRIVAL;
    }

    return pg_order_is_cod($payment_method, $on_account, $cod_on, $hands_over) ? ERP_AUTO_RECEIPTS_COD : (string) $payment_method;
}

/**
 * Why a till named in the map cannot take money in a currency, '' when it
 * can. Pure.
 *
 * @param array|null $till     erp_cash_accounts row: currency, is_active
 * @param string     $currency
 * @param string     $base     erp_base_currency()
 * @return string deleted, closed, currency or ''
 */
function erp_auto_receipt_till_state($till, $currency, $base)
{
    if (!is_array($till)) {
        return 'deleted';
    }

    if ((int) $till['is_active'] !== 1) {
        return 'closed';
    }

    return (erp_transfer_till_currency($till['currency'], $base) === (string) $currency) ? '' : 'currency';
}

/**
 * The till of a payment method and currency. Pure.
 *
 * @param array  $map      method => currency => till id
 * @param array  $tills    erp_cash_accounts rows by id
 * @param string $method   erp_auto_receipt_method()
 * @param string $currency the order's currency
 * @param string $base     erp_base_currency()
 * @return array till (0 for none), reason (none, deleted, closed, currency or '')
 */
function erp_auto_receipt_till_pick($map, $tills, $method, $currency, $base)
{
    $currency = strtoupper(trim((string) $currency));
    $till_id = (int) ($map[$method][$currency] ?? 0);
    $reason = ($till_id > 0) ? erp_auto_receipt_till_state($tills[$till_id] ?? null, $currency, $base) : 'none';

    return array('till' => ($reason === '') ? $till_id : 0, 'reason' => $reason);
}

/**
 * erp_auto_receipt_till_pick() from the stored setting. It does not ask
 * whether the automatic receipts are switched on.
 *
 * @param string $method
 * @param string $currency
 * @return array till, reason
 */
function erp_auto_receipt_till($method, $currency)
{
    return erp_auto_receipt_till_pick(erp_auto_receipts_settings()['tills'], erp_auto_receipt_tills(), $method, $currency, erp_base_currency());
}

/**
 * Every till and bank account by id, in the order of the till pickers.
 *
 * @return array id => id, name, currency, is_active
 */
function erp_auto_receipt_tills()
{
    $tills = array();

    foreach ((array) db_items("SELECT id, name, currency, is_active FROM erp_cash_accounts ORDER BY sort_order ASC, name ASC") as $till) {
        $tills[(int) $till['id']] = $till;
    }

    return $tills;
}

/**
 * A map key's label. An offline payment is named by how its money comes.
 *
 * @param string $method erp_auto_receipt_method()
 * @return string plain text
 */
function erp_auto_receipt_method_label($method)
{
    switch ((string) $method) {
        case 'Offline Payment':
            return lang('Bank transfer');
        case ERP_AUTO_RECEIPTS_COD:
            return lang('Payment on delivery');
        case ERP_AUTO_RECEIPTS_ARRIVAL:
            return lang('Payment on arrival');
        default:
            return pg_payment_method_label($method);
    }
}

/**
 * The payment methods a till can be named for: every installed one, a
 * provider a module adds included, and the payment at the door and the one
 * on arrival beside the bank transfer.
 *
 * @return array method => label
 */
function erp_auto_receipt_methods()
{
    $methods = array();

    foreach (pg_payment_method_values() as $method) {
        foreach (($method === 'Offline Payment') ? array($method, ERP_AUTO_RECEIPTS_COD, ERP_AUTO_RECEIPTS_ARRIVAL) : array($method) as $key) {
            $methods[$key] = erp_auto_receipt_method_label($key);
        }
    }

    return $methods;
}

/**
 * Which methods the checkout offers now, so the card can put them first.
 *
 * @return array method => bool
 */
function erp_auto_receipt_methods_offered()
{
    $offered = pg_payment_builtin_switches() + array_fill_keys(array_keys(pg_payment_checkout_driver_keys()), true);
    $offline = !empty($offered['Offline Payment']);
    $cod = pg_cod_event_on();
    $offered['Offline Payment'] = $offline && !$cod;
    $offered[ERP_AUTO_RECEIPTS_COD] = $offline && $cod;
    $offered[ERP_AUTO_RECEIPTS_ARRIVAL] = $offline && pg_booking_deposit_ready()
        && ((int) db_value("SELECT COUNT(*) FROM booking_services WHERE deposit > 0") > 0);

    return $offered;
}

/**
 * The currencies an order can be charged in: the store's own first, then
 * those of the markets switched on.
 *
 * @return string[]
 */
function erp_auto_receipt_currencies()
{
    return array_values(array_unique(array_merge(
        array(erp_base_currency()),
        array_values(array_filter(array_column(pg_market_site_markets(), 'currency_code'), 'strlen'))
    )));
}

/**
 * Whether a method can charge an order in a currency, by the checkout's own
 * rule (pg_payment_method_takes_currency_decide()).
 *
 * @param string $method
 * @param string $currency
 * @return bool
 */
function erp_auto_receipt_method_takes($method, $currency)
{
    $method = in_array($method, array(ERP_AUTO_RECEIPTS_COD, ERP_AUTO_RECEIPTS_ARRIVAL), true) ? 'Offline Payment' : (string) $method;
    $key = ($method === 'Offline Payment') ? '' : pg_payment_order_driver($method);
    $takes = ($key !== '') && pg_payment_can($key, 'order_currency');

    return pg_payment_method_takes_currency_decide($method, $takes, $currency, erp_base_currency(), $takes ? pg_payment_driver_currencies($key) : null);
}

/**
 * The name of the field of a method and currency. A method is any text an
 * added provider chose, in any script, so its digest stands in the name.
 * Pure.
 *
 * @param string $method
 * @param string $currency
 * @return string
 */
function erp_auto_receipt_field($method, $currency)
{
    return 'auto_receipt_till_' . substr(md5((string) $method), 0, 12) . '_' . strtolower((string) $currency);
}

/**
 * The card's fields in reading order: each currency, and in it each method
 * that can charge it. Pure.
 *
 * @param array    $methods    erp_auto_receipt_methods()
 * @param string[] $currencies erp_auto_receipt_currencies()
 * @param array    $offered    erp_auto_receipt_methods_offered()
 * @param callable $takes      erp_auto_receipt_method_takes()
 * @return array rows: method, label, currency, field, offered
 */
function erp_auto_receipt_rows($methods, $currencies, $offered, $takes)
{
    $rows = array();

    foreach ($currencies as $currency) {
        foreach ($methods as $method => $label) {
            if (call_user_func($takes, (string) $method, $currency)) {
                $rows[] = array(
                    'method' => (string) $method,
                    'label' => (string) $label,
                    'currency' => (string) $currency,
                    'field' => erp_auto_receipt_field($method, $currency),
                    'offered' => !empty($offered[$method]),
                );
            }
        }
    }

    return $rows;
}

/**
 * erp_auto_receipt_rows() of this shop.
 *
 * @return array
 */
function erp_auto_receipt_shop_rows()
{
    return erp_auto_receipt_rows(erp_auto_receipt_methods(), erp_auto_receipt_currencies(), erp_auto_receipt_methods_offered(), 'erp_auto_receipt_method_takes');
}

/**
 * The map after a post. A field that did not come and an entry that has no
 * field on the screen stay as they are; an empty field takes its entry out. A
 * till that can no longer be used stays while nobody changes it, so a save of
 * something else does not lose it. Pure but for lang().
 *
 * @param array  $stored method => currency => till id
 * @param array  $post
 * @param array  $rows   erp_auto_receipt_rows()
 * @param array  $tills  erp_cash_accounts rows by id
 * @param string $base   erp_base_currency()
 * @param bool   $fx_on  erp_fx_enabled()
 * @return array tills, refusals (field => sentence)
 */
function erp_auto_receipts_merge($stored, $post, $rows, $tills, $base, $fx_on)
{
    $map = (array) $stored;
    $refusals = array();

    foreach ($rows as $row) {
        if (!isset($post[$row['field']]) || !is_string($post[$row['field']])) {
            continue;
        }

        $value = trim($post[$row['field']]);
        $was = (int) ($map[$row['method']][$row['currency']] ?? 0);

        if (($value === '') || ($value === '0')) {
            unset($map[$row['method']][$row['currency']]);
            continue;
        }

        if ($value === (string) $was) {
            continue;
        }

        $till = ctype_digit($value) ? ($tills[(int) $value] ?? null) : null;
        $refusal = erp_cash_till_row_refusal($till);

        if ($refusal === '') {
            $refusal = erp_receipt_till_currency_refusal($till['currency'], $row['currency'], $base, $fx_on);
        }

        if ($refusal !== '') {
            $refusals[$row['field']] = $refusal;
            continue;
        }

        $map[$row['method']][$row['currency']] = (int) $value;
    }

    return array('tills' => array_filter($map), 'refusals' => $refusals);
}

/**
 * What a save of the card would refuse, for a screen that saves several
 * cards at once and checks all of them before it writes.
 *
 * @param array $post
 * @return array field => sentence
 */
function erp_auto_receipts_refusals($post)
{
    return erp_auto_receipts_merge(erp_auto_receipts_settings()['tills'], $post, erp_auto_receipt_shop_rows(), erp_auto_receipt_tills(), erp_base_currency(), erp_fx_enabled())['refusals'];
}

/**
 * Save the card: nothing is written when a till is refused.
 *
 * @param array $post erp_auto_receipts ('1' is on) and the till fields
 * @return array ['success' => bool, 'field' => string, 'error' => string]
 */
function erp_auto_receipts_save($post)
{
    $failed = array('success' => false, 'field' => ERP_AUTO_RECEIPTS_SWITCH, 'error' => lang('The settings could not be saved.'));

    if (!erp_auto_receipts_ready()) {
        return $failed;
    }

    $before = erp_auto_receipts_settings();
    $merged = erp_auto_receipts_merge($before['tills'], $post, erp_auto_receipt_shop_rows(), erp_auto_receipt_tills(), erp_base_currency(), erp_fx_enabled());

    foreach ($merged['refusals'] as $field => $error) {
        return array('success' => false, 'field' => $field, 'error' => $error);
    }

    $on = (($post[ERP_AUTO_RECEIPTS_SWITCH] ?? '') === '1');
    $map = erp_auto_receipts_encode($merged['tills']);

    // The tills first: a write that fails between the two never leaves the
    // switch on beside the tills of before.
    if (($map === false) || !pg_config_text_save(ERP_AUTO_RECEIPTS_TILLS, $map) || !pg_config_text_save(ERP_AUTO_RECEIPTS_SWITCH, $on ? '1' : '')) {
        return $failed;
    }

    if (($on !== $before['on']) || ($merged['tills'] != $before['tills'])) {
        log_activity(lang('erp automatic receipt settings were changed'), (string) ($_SESSION['sessionusername'] ?? ''));
    }

    return array('success' => true, 'field' => '', 'error' => '');
}

/**
 * One till field: the active tills of the currency, and the stored till when
 * it can no longer be used, with a line that says why. Pure but for lang().
 *
 * @param array  $row     one of erp_auto_receipt_rows()
 * @param int    $till_id the stored till, 0 for none
 * @param array  $tills   erp_cash_accounts rows by id
 * @param string $base    erp_base_currency()
 * @return string HTML
 */
function erp_auto_receipt_field_html($row, $till_id, $tills, $base)
{
    $till_id = (int) $till_id;
    $state = ($till_id > 0) ? erp_auto_receipt_till_state($tills[$till_id] ?? null, $row['currency'], $base) : '';
    $name = (string) ($tills[$till_id]['name'] ?? '');
    $options = '<option value="0">' . h(lang('No till chosen')) . '</option>';

    foreach ($tills as $id => $till) {
        if (erp_auto_receipt_till_state($till, $row['currency'], $base) === '') {
            $options .= '<option value="' . (int) $id . '"' . (((int) $id === $till_id) ? ' selected' : '') . '>' . h($till['name']) . '</option>';
        }
    }

    switch ($state) {
        case 'deleted':
            $name = lang('Deleted till');
            $warning = lang('The till chosen here was deleted, so no receipt is written. Choose another one.');
            break;
        case 'closed':
            $warning = lang(array('string' => '{var:1} was taken off, so no receipt is written. Choose another till or make it active again.', 'vars' => array($name)));
            break;
        case 'currency':
            $warning = lang(array('string' => '{var:1} is not kept in {var:2} any more, so no receipt is written. Choose another till.', 'vars' => array($name, $row['currency'])));
            break;
        default:
            $warning = '';
    }

    if ($warning !== '') {
        $options .= '<option value="' . $till_id . '" selected>' . h($name) . '</option>';
    }

    return '
                            <div class="col-12 sm:col-6">
                                <label class="form-label" for="' . $row['field'] . '">' . h($row['label']) . '</label>
                                <select class="form-control" id="' . $row['field'] . '" name="' . $row['field'] . '"' . (($warning !== '') ? ' aria-describedby="' . $row['field'] . '_help"' : '') . '>' . $options . '</select>' . (($warning !== '') ? '
                                <div class="form-text fg-warning" id="' . $row['field'] . '_help">' . h($warning) . '</div>' : '') . '
                            </div>';
}

/**
 * The card's fields: the switch, then the tills, a group for each currency
 * when there are several. A method the checkout does not offer now stands
 * folded at the group's end, unless a till is named for it. A currency no
 * till is kept in has a line that says so in place of its fields. Pure but
 * for lang().
 *
 * @param array  $settings erp_auto_receipts_settings()
 * @param array  $tills    erp_cash_accounts rows by id
 * @param array  $rows     erp_auto_receipt_rows()
 * @param string $base     erp_base_currency()
 * @param bool   $fx_on    erp_fx_enabled()
 * @param bool|null $can_open Whether the reader may open a till; null asks
 * @return string HTML
 */
function erp_auto_receipts_card_html($settings, $tills, $rows, $base, $fx_on, $can_open = null)
{
    $groups = array();

    foreach ($rows as $row) {
        $till_id = (int) ($settings['tills'][$row['method']][$row['currency']] ?? 0);
        $groups[$row['currency']][($row['offered'] || ($till_id > 0)) ? 'shown' : 'folded'][] = erp_auto_receipt_field_html($row, $till_id, $tills, $base);
    }

    $output = '';

    foreach ($groups as $currency => $fields) {
        $usable = 0;

        foreach ($tills as $till) {
            $usable += (erp_auto_receipt_till_state($till, $currency, $base) === '') ? 1 : 0;
        }

        if ($usable > 0) {
            $missing = '';
        } elseif (!$fx_on && ($currency !== $base)) {
            $missing = '<p class="form-text mt-0 mb-5">' . h(lang(array('string' => 'No active till or bank account is kept in {var:1}. Switch foreign currencies on in the accounting settings to open one.', 'vars' => array($currency)))) . '</p>';
        } else {
            $missing = '<p class="form-text mt-0 mb-5">' . h(lang(array('string' => 'No active till or bank account is kept in {var:1}.', 'vars' => array($currency))))
                . erp_till_open_way('add_erp_till.php', $can_open) . '</p>';
        }

        // Fields with nothing to choose are not drawn; a save keeps what has
        // no field.
        if (($usable === 0) && empty(array_filter(array_column($settings['tills'], $currency)))) {
            $fields = array();
        }

        $output .= '
                        <div class="mt-7">
                            <div class="pg-group-label mb-3">' . h((count($groups) > 1)
                                ? lang(array('string' => 'Till for orders in {var:1}', 'vars' => array($currency)))
                                : lang('Till for each payment method')) . '</div>' . $missing . (isset($fields['shown']) ? '
                            <div class="row g-5">' . implode('', $fields['shown']) . '
                            </div>' : '') . (isset($fields['folded']) ? '
                            <details class="mt-5">
                                <summary class="form-text">' . h(lang('Payment methods the checkout does not offer now')) . '</summary>
                                <div class="row g-5 mt-1">' . implode('', $fields['folded']) . '
                                </div>
                            </details>' : '') . '
                        </div>';
    }

    return '
                        <div class="row gy-5">' . pg_accounting_guide_button('auto-receipts')
        . pg_accounting_settings_switch(ERP_AUTO_RECEIPTS_SWITCH, !empty($settings['on']), lang('Write the receipt of a paid order by itself'), lang('The money goes into the till named here for the way the order was paid.')) . '
                        </div>' . $output;
}

/**
 * The card's fields for this shop, '' while the card is not to be drawn.
 *
 * @return string HTML
 */
function erp_auto_receipts_fields()
{
    if (!erp_auto_receipts_ready()) {
        return '';
    }

    return erp_auto_receipts_card_html(erp_auto_receipts_settings(), erp_auto_receipt_tills(), erp_auto_receipt_shop_rows(), erp_base_currency(), erp_fx_enabled());
}

/**
 * How many payment methods have a till that can be used, in whichever
 * currency, and how many entries of the map one that cannot. Pure.
 *
 * @param array  $map   method => currency => till id
 * @param array  $tills erp_cash_accounts rows by id
 * @param string $base  erp_base_currency()
 * @return array named, broken
 */
function erp_auto_receipts_count($map, $tills, $base)
{
    $count = array('named' => 0, 'broken' => 0);

    foreach ($map as $currencies) {
        $usable = 0;

        foreach ($currencies as $currency => $till_id) {
            $usable += (erp_auto_receipt_till_state($tills[$till_id] ?? null, $currency, $base) === '') ? 1 : 0;
        }

        $count['named'] += ($usable > 0) ? 1 : 0;
        $count['broken'] += count($currencies) - $usable;
    }

    return $count;
}

/**
 * Where the user sets the automatic receipts: Site Settings › Accounting, or
 * ERP Settings for a role 3 user with that right; '' for nobody else.
 *
 * @return string
 */
function erp_auto_receipts_settings_url()
{
    if (defined('USER_ROLE') && (USER_ROLE < 3)) {
        return pg_settings_link('accounting', 'pgset-auto-receipts');
    }

    return (defined('USER_MANAGE_ERP_SETTINGS') && USER_MANAGE_ERP_SETTINGS && !(defined('USER_ERP_READONLY') && USER_ERP_READONLY))
        ? 'erp_settings.php#erp_auto_receipts_card' : '';
}

/**
 * The card on ERP Settings, a form with its own Save; '' while it is not to
 * be drawn.
 *
 * @return string HTML
 */
function erp_auto_receipts_card()
{
    $fields = erp_auto_receipts_fields();

    if ($fields === '') {
        return '';
    }

    return '
            <form action="erp_settings.php" method="post" id="erp_auto_receipts_card" class="card my-7">
                ' . get_token_field() . '
                <input type="hidden" name="auto_receipts" value="1">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Automatic receipts') . '</h2>
                <div class="card-body">' . $fields . '
                    <div class="mt-5"><button type="submit" class="pg-button pg-button-fill"><i class="bi bi-check2" aria-hidden="true"></i>' . lang('Save') . '</button></div>
                </div>
            </form>';
}

/**
 * The entries of the card's "How does this work?" drawer
 * (pg_accounting_guide_body()).
 *
 * @return array title, text
 */
function erp_auto_receipts_guide()
{
    return array(
        array('title' => '', 'text' => lang('When an order is paid, a receipt is written into the till named for its payment method and currency. Where no till is named, none is written and the order is paid as usual.')),
        array('title' => lang('What gets no receipt here'), 'text' => lang('The part a gift card or store credit pays, an order put on the customer\'s account, a counter sale, whose till is chosen at the counter, and a marketplace order, whose money comes with the marketplace\'s payout.')),
        array('title' => lang('The payment provider\'s commission'), 'text' => lang('The receipt is for the whole amount the customer paid. When the provider pays it out to your bank, record that as a transfer and its commission as an expense.')),
    );
}
