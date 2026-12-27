<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A contact group's minimum order value.
 *
 * One settings text (config_text 'contact_group_minimum_order') maps a
 * contact group's id to an amount in whole minor units of the base
 * currency. A signed-in customer whose contact is in such groups must reach
 * the highest of them; a guest and a customer in none order as before. The
 * amount compared is the goods in the cart (price times quantity of the
 * active lines), before discounts, tax and shipping.
 *
 * pg_minimum_order_check() answers both the refusal when the order is sent
 * (submit_order.php, for the express order and the order preview) and the
 * cart's warning before it (includes/fn/widgets_cart.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The config_text row the group => amount map is kept in (JSON).
define('PG_MINIMUM_ORDER_SETTING', 'contact_group_minimum_order');

// The largest minimum in minor units: far below where a float stops holding
// whole minor units and where (int) wraps around.
define('PG_MINIMUM_ORDER_MAX', 100000000000000);

/**
 * The map as stored, read without the database: positive group ids to
 * positive whole amounts; anything else is dropped. Pure.
 *
 * @param mixed $raw
 * @return array group id => minor units
 */
function pg_minimum_order_read($raw)
{
    $data = is_string($raw) ? json_decode($raw, true) : null;
    $out = array();

    foreach (is_array($data) ? $data : array() as $group_id => $amount) {
        if (!is_numeric($group_id) || ((int) $group_id <= 0) || !is_numeric($amount)) {
            continue;
        }

        $amount = (int) round((float) $amount);

        if ($amount > 0) {
            $out[(int) $group_id] = $amount;
        }
    }

    return $out;
}

/**
 * The value stored for a map; '' for an empty one, which removes the row. Pure.
 *
 * @param array $map group id => minor units
 * @return string
 */
function pg_minimum_order_encode($map)
{
    $clean = pg_minimum_order_read((string) json_encode((object) $map));
    ksort($clean);

    return empty($clean) ? '' : (string) json_encode((object) $clean);
}

/**
 * The map with one group's amount set; 0 removes the group. Pure.
 *
 * @param array $map
 * @param int   $group_id
 * @param int   $amount minor units
 * @return array
 */
function pg_minimum_order_put($map, $group_id, $amount)
{
    $map = (array) $map;
    unset($map[(int) $group_id]);

    if (((int) $group_id > 0) && ((int) $amount > 0)) {
        $map[(int) $group_id] = (int) $amount;
    }

    return pg_minimum_order_read((string) json_encode((object) $map));
}

/**
 * The entries of groups that still exist. Pure.
 *
 * @param array $map
 * @param int[] $existing ids of the contact groups there are
 * @return array
 */
function pg_minimum_order_existing($map, $existing)
{
    $existing = array_map('intval', (array) $existing);
    $out = array();

    foreach ((array) $map as $group_id => $amount) {
        if (in_array((int) $group_id, $existing, true)) {
            $out[(int) $group_id] = (int) $amount;
        }
    }

    return $out;
}

/**
 * The minimum a customer in these groups must reach: the highest of theirs,
 * 0 for none. Pure.
 *
 * @param array $map
 * @param int[] $group_ids the customer's contact groups
 * @return int minor units
 */
function pg_minimum_order_for_groups($map, $group_ids)
{
    $minimum = 0;

    foreach ((array) $group_ids as $group_id) {
        $minimum = max($minimum, (int) ($map[(int) $group_id] ?? 0));
    }

    return $minimum;
}

/**
 * An amount in the order's currency turned into the base currency: divided
 * by the currency's rate (units per base unit) and rounded, never cut. A
 * rate of zero or less counts as the base currency. Pure.
 *
 * @param int|float $amount minor units of the order's currency
 * @param float     $rate
 * @return int minor units of the base currency
 */
function pg_minimum_order_base_amount($amount, $rate)
{
    $rate = ((float) $rate > 0) ? (float) $rate : 1.0;

    return (int) round((float) $amount / $rate);
}

/**
 * Whether an amount reaches a minimum, and how much is missing. Pure.
 *
 * @param int $minimum minor units, 0 for none
 * @param int $amount  minor units, base currency
 * @return array ok, minimum, amount, missing
 */
function pg_minimum_order_judge($minimum, $amount)
{
    $minimum = max(0, (int) $minimum);
    $amount = (int) $amount;
    $missing = max(0, $minimum - $amount);

    return array('ok' => ($missing === 0), 'minimum' => $minimum, 'amount' => $amount, 'missing' => $missing);
}

/**
 * Whether the goods of a market's cart reach a minimum, judged in the cart's
 * own currency: its lines are priced in it, so the minimum (base) is
 * converted at the cart's rate, as an offer's threshold is
 * (pg_market_cart_amount_for()), and the missing amount is in the cart's
 * currency. Without a market (null) the goods are taken as base. Pure.
 *
 * @param int        $minimum minor units of the base currency, 0 for none
 * @param int        $amount  the goods, minor units of the cart's currency
 * @param array|null $state   pg_market_cart_state_for()
 * @return array ok, minimum (base), amount, missing, cart_minimum (cart's currency)
 */
function pg_minimum_order_judge_in_cart($minimum, $amount, $state)
{
    $minimum = max(0, (int) $minimum);
    $cart_minimum = ($minimum > 0) ? pg_market_cart_amount_for($state, $minimum) : 0;
    $judged = pg_minimum_order_judge($cart_minimum, $amount);
    $judged['minimum'] = $minimum;
    $judged['cart_minimum'] = $cart_minimum;

    return $judged;
}

/**
 * A missing amount in the visitor's currency: at the rate, rounded up to a
 * whole minor unit, so a refused order never shows 0.00 and adding what is
 * shown reaches the minimum. A rate of zero or less counts as the base. Pure.
 *
 * @param int   $missing minor units of the base currency
 * @param float $rate    visitor units per base unit
 * @param int   $step    the visitor's currency's smallest unit in hundredths
 *                       (pg_currency_minor_step())
 * @return int minor units of the visitor's currency
 */
function pg_minimum_order_shown_missing($missing, $rate, $step = 1)
{
    $rate = ((float) $rate > 0) ? (float) $rate : 1.0;

    if ((int) $missing <= 0) {
        return 0;
    }

    // Rounded to 6 places first, so float noise (3.0000000001) adds no unit.
    $step = max(1, (int) $step);

    return max(1, (int) ceil(round((int) $missing * $rate / $step, 6))) * $step;
}

/**
 * An amount typed in the money box (major units) in whole minor units; 0 for
 * an empty box or zero, null for an amount the setting cannot hold: negative,
 * above zero but below one minor unit (it would round to no minimum), or
 * above PG_MINIMUM_ORDER_MAX (it would wrap around in (int)). Pure.
 *
 * @param mixed $value
 * @return int|null
 */
function pg_minimum_order_posted($value)
{
    if (trim((string) $value) === '') {
        return 0;
    }

    $amount = pg_parse_amount($value);

    if ($amount < 0) {
        return null;
    }

    $minor = round($amount * 100);

    if ((($minor == 0) && ($amount > 0)) || ($minor > PG_MINIMUM_ORDER_MAX)) {
        return null;
    }

    return (int) $minor;
}

/**
 * Why a minimum typed on the edit screen is refused, '' when it is taken: an
 * amount the setting cannot hold, a fraction in a shop whose currency has no
 * decimals, or a third decimal in one counted in thousandths. A fraction stored before may be saved again. Plain text.
 *
 * @param int|null $minor  pg_minimum_order_posted()
 * @param int      $stored the group's minimum now, minor units
 * @param mixed    $typed  the text of the box
 * @return string
 */
function pg_minimum_order_refusal($minor, $stored = 0, $typed = null)
{
    $code = pg_shop_currency_code();

    if ($minor === null) {
        return lang(array(
            'string' => 'Enter a minimum order value from {var:1} to {var:2}, or leave it empty for no minimum.',
            'vars'   => array(pg_format_number(pg_shop_money_step() / 100, pg_currency_decimals($code)), pg_format_number(PG_MINIMUM_ORDER_MAX / 100, 0)),
        ));
    }

    return pg_money_fraction_refusal(lang('Minimum order value'), $minor, $code, $stored, $typed);
}

/**
 * The map in the new base while or after the shop moves to it: an amount the
 * copy taken at the opening has is converted, another was saved since. Pure.
 *
 * @param array        $map   group id => minor units, as it is now
 * @param array        $copy  the same as it was at the opening
 * @param float|string $rate  units of the new base for one of the old
 * @param string       $code  the new base's code
 * @return array group id => minor units
 */
function pg_minimum_order_moved($map, $copy, $rate, $code)
{
    foreach ((array) $map as $group_id => $amount) {
        if (isset($copy[$group_id]) && ((int) $copy[$group_id] === (int) $amount)) {
            $map[$group_id] = pg_base_move_amount($amount, $rate, $code);
        }
    }

    return (array) $map;
}

/**
 * The stored map in the base this request counts in.
 *
 * @return array group id => minor units
 */
function pg_minimum_order_stored()
{
    $copy = pg_base_move_settings_copy(PG_MINIMUM_ORDER_SETTING);
    $map = pg_minimum_order_read(pg_config_text(PG_MINIMUM_ORDER_SETTING));

    return ($copy === null) ? $map : pg_minimum_order_moved($map, pg_minimum_order_read($copy['text']), $copy['rate'], $copy['code']);
}

/**
 * The map of the groups that still exist.
 *
 * @return array group id => minor units
 */
function pg_minimum_order_map()
{
    $map = pg_minimum_order_stored();

    if (empty($map)) {
        return array();
    }

    return pg_minimum_order_existing($map, (array) db_values("SELECT id FROM contact_groups WHERE id IN (" . implode(',', array_map('intval', array_keys($map))) . ")"));
}

/**
 * One group's minimum, 0 for none.
 *
 * @param int $group_id
 * @return int minor units
 */
function pg_minimum_order_of_group($group_id)
{
    return (int) (pg_minimum_order_stored()[(int) $group_id] ?? 0);
}

/**
 * The contact of the customer placing the order: a signed-in visitor's, not
 * while staff look at the site as somebody else; 0 for a guest.
 *
 * @return int
 */
function pg_minimum_order_customer()
{
    $buyer = function_exists('pg_buyer') ? pg_buyer() : array('named' => false);

    // The shopper a storefront API call names.
    if ($buyer['named']) {
        return $buyer['signed_in'] ? $buyer['contact_id'] : 0;
    }

    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN || !empty($_SESSION['software']['ghost'])) {
        return 0;
    }

    return defined('USER_CONTACT_ID') ? (int) USER_CONTACT_ID : 0;
}

/**
 * Whether the customer's order reaches the minimum of their groups, with the
 * sentence to show when it does not: the refusal when the order is sent, or
 * the cart's warning before it. Amounts are shown in the visitor's currency,
 * or in the cart's own while the session's cart is in a market.
 *
 * @param int       $contact_id the customer's contact, 0 for a guest
 * @param int|float $amount     the goods, minor units of the order's currency
 * @param float     $rate       the order currency's rate (1 for the base);
 *                              a market cart's own rate is read from its row
 * @param string    $context    submit | cart
 * @return array ok, minimum, amount, missing, message ('' when ok)
 */
function pg_minimum_order_check($contact_id, $amount, $rate = 1.0, $context = 'submit')
{
    $minimum = 0;

    if ((int) $contact_id > 0) {
        $map = pg_minimum_order_map();

        if (!empty($map)) {
            $minimum = pg_minimum_order_for_groups($map, (array) db_values("SELECT contact_group_id FROM contacts_contact_groups_xref WHERE contact_id = '" . (int) $contact_id . "'"));
        }
    }

    // A cart in a market is priced in the market's currency: judged and
    // shown in it, never its figures taken as base.
    $state = function_exists('pg_market_cart') ? pg_market_cart() : null;
    $judged = ($state !== null)
        ? pg_minimum_order_judge_in_cart($minimum, $amount, $state)
        : pg_minimum_order_judge($minimum, pg_minimum_order_base_amount($amount, $rate));
    $judged['message'] = '';

    if (!$judged['ok'] && ($state !== null)) {
        // The cart's own currency, as its pages print it.
        $display = pg_order_display_begin((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
        $parts = pg_visitor_currency_parts();
        pg_order_display_end($display);
        $vars = array(pg_format_money($judged['cart_minimum'] / 100, $parts['symbol'], h($parts['suffix']), $parts['code']), pg_format_money($judged['missing'] / 100, $parts['symbol'], h($parts['suffix']), $parts['code']));
    } elseif (!$judged['ok']) {
        // The missing amount at the visitor's rate, rounded up: a price's
        // rounding would show 0.00, or less than must still be added.
        $parts = pg_visitor_currency_parts();
        $missing = pg_minimum_order_shown_missing($judged['missing'], pg_visitor_amount(1), pg_money_converts() ? pg_currency_minor_step(VISITOR_CURRENCY_CODE) : 1);
        $vars = array(pg_visitor_money($judged['minimum'] / 100), pg_format_money($missing / 100, $parts['symbol'], h($parts['suffix']), $parts['code']));
    }

    if (!$judged['ok']) {
        $judged['message'] = ($context === 'cart')
            ? lang(array('string' => 'Orders from your account start at {var:1}. Add {var:2} more to place your order.', 'vars' => $vars))
            : lang(array('string' => 'Sorry, the order was not accepted: orders from your account start at {var:1}, and {var:2} is still missing.', 'vars' => $vars));
    }

    return $judged;
}

/**
 * Adds a warning to a page's form unless it is already pending there: a
 * render whose messages are held back (the designer's Preview) leaves it in
 * the session, and the next render would show it twice.
 *
 * @param object|null $liveform get_warning_messages(), add_warning(), defuse_message()
 * @param string      $message
 * @return void
 */
function pg_minimum_order_add_warning_once($liveform, $message)
{
    if (!is_object($liveform) || ((string) $message === '')) {
        return;
    }

    if (!in_array($liveform->defuse_message((string) $message), (array) $liveform->get_warning_messages(), true)) {
        $liveform->add_warning((string) $message);
    }
}

/**
 * Warns the signed-in customer on a page that shows the cart's lines when
 * the goods are below the minimum of their contact groups. Called after the
 * page has refreshed the line prices and offers, before its messages are
 * drawn.
 *
 * @param object|null $liveform the page's form
 * @return array pg_minimum_order_check()
 */
function pg_minimum_order_warn($liveform)
{
    $check = pg_minimum_order_check(pg_minimum_order_customer(), (int) round((float) get_order_subtotal()), 1.0, 'cart');

    if (!$check['ok']) {
        pg_minimum_order_add_warning_once($liveform, $check['message']);
    }

    return $check;
}

/**
 * The statement that removes the settings row only while it still holds the
 * value read. Pure.
 *
 * @param string $read
 * @return array array(sql, params)
 */
function pg_minimum_order_clear_query($read)
{
    return array("DELETE FROM config_text WHERE (name = ?) AND (value = ?)", array(PG_MINIMUM_ORDER_SETTING, (string) $read));
}

/**
 * Sets one group's minimum in the one settings text, 0 removing it. Written
 * only while the text still holds what was read, so two groups saved at the
 * same time do not take each other's amount away.
 *
 * @param int $group_id
 * @param int $amount minor units
 * @return bool
 */
function pg_minimum_order_save($group_id, $amount)
{
    for ($try = 0; $try < 3; $try++) {
        $read = pg_schema_has('config_text')
            ? (string) db_value("SELECT value FROM config_text WHERE name = '" . e(PG_MINIMUM_ORDER_SETTING) . "'") : '';
        $value = pg_minimum_order_encode(pg_minimum_order_put(pg_minimum_order_read($read), $group_id, $amount));

        if ($value === $read) {
            return true;
        }

        if ($value === '') {
            // The last group taken out removes the row, but only while it
            // still holds what was read: a group set meanwhile stays.
            list($sql, $params) = pg_minimum_order_clear_query($read);

            if (db_q($sql, $params) === false) {
                return false;
            }

            if (mysqli_affected_rows(db::$con) === 1) {
                return true;
            }

            continue;
        }

        if (pg_config_text_claim(PG_MINIMUM_ORDER_SETTING, $read, $value)) {
            return true;
        }
    }

    return false;
}

/**
 * May this person set a group's minimum: the shop is on and they have its
 * rights.
 *
 * @param array $user validate_user() row
 * @return bool
 */
function pg_minimum_order_may_set($user)
{
    return defined('ECOMMERCE') && (ECOMMERCE === true) && is_array($user)
        && (((int) ($user['role'] ?? 3) < 3) || !empty($user['manage_ecommerce']));
}

/**
 * The contact group edit screen's card: the minimum order value in the base
 * currency, empty for none.
 *
 * @param liveform $liveform
 * @return string HTML
 */
function pg_minimum_order_card($liveform)
{
    return '
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Minimum Order') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <div class="row">
                                        <div class="col-12 sm:col-6 my-3">
                                            <label for="minimum_order" class="form-label">' . lang('Minimum order value') . '</label>
                                            <div class="input-group">
                                                <span class="input-group-text">' . BASE_CURRENCY_SYMBOL . '</span>
                                                ' . $liveform->output_field(array('type' => 'text', 'name' => 'minimum_order', 'id' => 'minimum_order', 'inputmode' => 'decimal', 'class' => 'form-control', 'aria-describedby' => 'minimum_order_help') + pg_money_box_mask(pg_shop_currency_code())) . '
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <div class="form-text" id="minimum_order_help">' . lang('Signed-in customers in this group can place an order from this value of goods on, before discounts, tax and shipping. In several groups, the highest applies. Leave it empty for no minimum.') . '</div>
                                        </div>
                                    </div>
                                </div>
                            </div>';
}
