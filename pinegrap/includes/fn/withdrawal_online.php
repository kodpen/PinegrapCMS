<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The switch of the online withdrawal (Site Settings, E-Commerce, "Withdrawal
 * online"), the address of its page withdraw.php and the signed link to it.
 * Whatever prints a link asks here:
 *
 *   pg_withdrawal_online_on()   whether the shop has the function on
 *   pg_withdrawal_page_url()    the page's address, of an order or alone
 *   pg_withdrawal_signed_url()  the whole address that proves the order, for
 *                               a mail
 *   pg_withdrawal_online_label() the words of the link
 *
 * and the settings card, its check and the fact System Status tells.
 *
 * Loaded by its callers with require_once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/encryption_key.php');

// How many orders of a shop that is switched off are asked one by one whether
// they can still be withdrawn from.
define('PG_WITHDRAWAL_OPEN_ASKED', 100);

/* ---------------------------------------------------------------------------
   The switch
   --------------------------------------------------------------------------- */

/**
 * Whether buyers can withdraw online: the switch is on, the tables are there
 * and a legal period is set. A shop that is switched off keeps the function
 * while an order it took can still be withdrawn from.
 *
 * @return bool
 */
function pg_withdrawal_online_on()
{
    return (pg_config_text('withdrawal_online') === '1') && pg_withdrawals_ready() && pg_withdrawal_period_set()
        && (!pg_shop_off() || pg_withdrawal_order_still_open(time()));
}

/**
 * Whether an order of a shop that is switched off can still be withdrawn
 * from. The orders are looked through once a day at most: the answer is kept
 * in config_text as "yes <day>", which holds that day, or "no <time> <days>
 * <order>", which holds an hour while the legal period and the newest order
 * are the same. A changed delivery date and the switch take the row away
 * (pg_shop_off_delivery_changed()).
 *
 * @param int $now
 * @return bool
 */
function pg_withdrawal_order_still_open($now)
{
    $kept = pg_config_text('withdrawal_order_open');
    $today = date('Y-m-d', $now);

    if ($kept === 'yes ' . $today) {
        return true;
    }

    $stands = pg_return_period()['legal'] . ' ' . (int) db_value("SELECT MAX(id) FROM orders");

    if ((preg_match('/^no (\d+) (\d+ \d+)\z/', $kept, $match) === 1) && ((int) $match[1] <= $now) && ((int) $match[1] > $now - 3600) && ($match[2] === $stands)) {
        return false;
    }

    $open = pg_withdrawal_open_order_id($now) > 0;
    pg_config_text_save('withdrawal_order_open', $open ? 'yes ' . $today : 'no ' . (int) $now . ' ' . $stands);

    return $open;
}

/**
 * The newest order that can still be withdrawn from. One query leaves out
 * the orders whose goods were all announced as delivered before the period
 * began and those none of whose lines carries the right; the model then says
 * of each that is left (pg_withdrawal_order_state()), the newest first. After
 * PG_WITHDRAWAL_OPEN_ASKED of them the next one is taken as open: a buyer is
 * sooner let in for nothing than kept out.
 *
 * @param int $now
 * @return int 0 for none
 */
function pg_withdrawal_open_order_id($now)
{
    $today = date('Y-m-d', $now);
    $days = (int) round((strtotime(pg_return_period_days_of($today)['legal'] . ' 12:00:00') - strtotime($today . ' 12:00:00')) / 86400);
    $since = strtotime($today . ' 00:00:00 -' . $days . ' days');
    $shipping_on = defined('ECOMMERCE_SHIPPING') && (ECOMMERCE_SHIPPING == true);

    $ids = (array) db_values(
        "SELECT orders.id
        FROM orders
        WHERE (orders.status IN ('complete', 'exported')) AND (orders.type NOT IN ('local', 'marketplace'))
            AND ((orders.order_date >= '" . $since . "')
                OR EXISTS (SELECT 1 FROM ship_tos WHERE (ship_tos.order_id = orders.id)"
                    . (pg_schema_has('ship_tos', 'delivered_told_at') ? " AND ((ship_tos.delivered_told_at = 0) OR (ship_tos.delivered_told_at >= '" . $since . "'))" : "") . ")"
                . ($shipping_on ? "" : "
                OR EXISTS (SELECT 1 FROM order_items WHERE (order_items.order_id = orders.id) AND (order_items.ship_to_id = 0))") . ")
            AND EXISTS (SELECT 1 FROM order_items LEFT JOIN products ON products.id = order_items.product_id
                WHERE (order_items.order_id = orders.id) 
                    AND ((products.withdrawal_exempt = 'purchase') OR ((COALESCE(products.withdrawal_exempt, '') = '') AND (COALESCE(products.selection_type, '') != 'donation'))))
        ORDER BY orders.id DESC
        LIMIT " . (PG_WITHDRAWAL_OPEN_ASKED + 1));

    foreach ($ids as $asked => $id) {
        if (($asked === PG_WITHDRAWAL_OPEN_ASKED) || pg_withdrawal_order_state($id, $today)['open']) {
            return (int) $id;
        }
    }

    return 0;
}

/**
 * The words of the link to the page and of its heading. In each language of
 * the software they are the words Directive (EU) 2023/2673 gives in that
 * language (Directive 2011/83/EU, art. 11a(1)), so no setting changes them.
 *
 * @return string plain text
 */
function pg_withdrawal_online_label()
{
    return lang('Withdraw from contract here');
}

/* ---------------------------------------------------------------------------
   The address
   --------------------------------------------------------------------------- */

/**
 * What the page and its links need of an order.
 *
 * @param int $order_id
 * @return array|null null for an order that is not there or not placed
 */
function pg_withdrawal_order($order_id)
{
    $order = ((int) $order_id > 0) ? db_item(
        "SELECT id, order_number, reference_code, status, type, user_id, contact_id,
            billing_email_address, billing_first_name, billing_last_name, billing_country
        FROM orders
        WHERE (id = '" . (int) $order_id . "') AND (status != 'incomplete')") : null;

    return $order ? $order : null;
}

/**
 * The mark that opens an order's withdrawal page to whoever holds the link.
 * It opens nothing else, and one made before the buyer was erased opens it no
 * more. Pure.
 *
 * @param array  $order pg_withdrawal_order()
 * @param string $key   pg_encryption_key_own()
 * @return string '' when no link can be made
 */
function pg_withdrawal_link_token($order, $key)
{
    if (!is_array($order) || ((int) ($order['id'] ?? 0) <= 0) || ((string) $key === '')) {
        return '';
    }

    return hash_hmac('sha256', "order-withdrawal\n" . (int) $order['id'] . "\n" . (string) ($order['reference_code'] ?? '')
        . (pg_privacy_order_erased($order) ? "\nerased" : ''), (string) $key);
}

/**
 * The page's address without the host, in the language held. Without a token
 * the page asks for the order's own account or its number and address.
 *
 * @param int    $order_id 0 for the page alone
 * @param string $token    pg_withdrawal_link_token()
 * @param int    $receipt  the statement whose receipt is shown, 0 for none
 * @return string
 */
function pg_withdrawal_page_url($order_id = 0, $token = '', $receipt = 0)
{
    $query = array();

    if ((int) $order_id > 0) {
        $query[] = 'order=' . (int) $order_id;

        if ((string) $token !== '') {
            $query[] = 'token=' . rawurlencode((string) $token);
        }

        if ((int) $receipt > 0) {
            $query[] = 'receipt=' . (int) $receipt;
        }
    }

    return pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/withdraw.php' . ($query ? '?' . implode('&', $query) : ''));
}

/**
 * The whole address that opens an order's page with no account, for a mail to
 * its buyer.
 *
 * @param int $order_id
 * @return string '' while the function is off, for an order that is not there
 *                and on a site with no key of its own
 */
function pg_withdrawal_signed_url($order_id)
{
    $order = pg_withdrawal_online_on() ? pg_withdrawal_order($order_id) : null;
    $token = pg_withdrawal_link_token($order, pg_encryption_key_own());

    return ($token !== '') ? URL_SCHEME . HOSTNAME_SETTING . pg_withdrawal_page_url($order['id'], $token) : '';
}

/**
 * How a request opens an order's page. Pure.
 *
 * @param array|null $order     pg_withdrawal_order()
 * @param mixed      $token     the link's mark, '' for none
 * @param string     $key       pg_encryption_key_own()
 * @param int        $user_id   who is signed in, 0 for nobody
 * @param int        $owner_id  pg_order_rights_user_id() of the order
 * @param bool       $looked_up this session proved the order by its number
 *                              and address
 * @return string a source of pg_withdrawal_sources(): link, account, lookup;
 *                '' when it does not
 */
function pg_withdrawal_opened_by($order, $token, $key, $user_id, $owner_id, $looked_up)
{
    if (!is_array($order) || ((string) ($order['status'] ?? '') === 'incomplete')) {
        return '';
    }

    $expected = pg_withdrawal_link_token($order, $key);

    if (($expected !== '') && is_string($token) && hash_equals($expected, $token)) {
        return 'link';
    }

    if (((int) $user_id > 0) && ((int) $user_id === (int) $owner_id)) {
        return 'account';
    }

    return $looked_up ? 'lookup' : '';
}

/* ---------------------------------------------------------------------------
   Site Settings
   --------------------------------------------------------------------------- */

/**
 * Why the switch cannot be turned on. Pure but for lang().
 *
 * @param bool $on         it is being turned on
 * @param int  $legal_days the legal period as this save leaves it
 * @return string plain text, '' when it can
 */
function pg_withdrawal_online_problem($on, $legal_days)
{
    return ($on && ((int) $legal_days <= 0))
        ? lang('Withdrawal online needs a legal return period. Enter its days under Store, "Legal return period (days)", then turn it on.')
        : '';
}

/**
 * The sentence for the shop's own terms, in the site's language, with the
 * page's address (Directive 2011/83/EU, art. 6(1)(h): the buyer is told of
 * the function and where it stands).
 *
 * @return string plain text
 */
function pg_withdrawal_online_terms()
{
    return (string) pg_site_lang(function () {
        return lang(array(
            'string' => 'You can also withdraw from your contract online: open {var:1}, enter your order number and billing e-mail address, state what you withdraw from and press "{var:2}". You receive a confirmation by e-mail without undue delay, with the content of your statement and the date and time you sent it.',
            'vars'   => array(URL_SCHEME . HOSTNAME_SETTING . pg_withdrawal_page_url(), lang('Confirm withdrawal')),
        ));
    });
}

/**
 * The row's line in the folded list of E-Commerce. Pure but for lang().
 *
 * @param bool $on
 * @param int  $legal_days
 * @return string plain text
 */
function pg_withdrawal_online_line($on, $legal_days)
{
    if ((int) $legal_days <= 0) {
        return lang('No legal return period is set');
    }

    return $on
        ? lang(array('string' => 'Buyers can withdraw online for {var:1} days', 'vars' => array((int) $legal_days)))
        : lang('Buyers cannot withdraw online');
}

/**
 * The fields of the card "Withdrawal online".
 *
 * @param bool $on         the switch as stored
 * @param int  $legal_days pg_return_period()'s legal
 * @return string HTML, cells of the card's row
 */
function pg_withdrawal_online_fields_html($on, $legal_days)
{
    $terms = pg_withdrawal_online_terms();
    $page = URL_SCHEME . HOSTNAME_SETTING . pg_withdrawal_page_url();

    return '
                    <input type="hidden" name="withdrawal_online_card" value="1"/>'
        . pg_commerce_settings_switch(
            'withdrawal_online',
            $on,
            lang('Buyers can withdraw from an order online'),
            lang('EU law asks this of shops that sell to consumers online, since 19 June 2026. A buyer needs no account: the order number and the billing e-mail address are enough. You answer each statement; nothing is refunded or cancelled by itself.')) . '
                    <div class="col-12">
                        <p class="mb-3">' . h(((int) $legal_days > 0)
                            ? lang(array('string' => 'Open for the legal return period of {var:1} days, counted from the last delivery, or from the order where nothing is sent.', 'vars' => array((int) $legal_days)))
                            : lang('The legal return period is 0 days, so this cannot be turned on yet.')) . '</p>
                        <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-set-goto="pgset-store"><i class="bi bi-sliders" aria-hidden="true"></i>' . h(lang('Legal return period (days)')) . '</button>
                    </div>
                    <div class="col-12">
                        <div class="d-flex align-items-center justify-content-between gap-3">
                            <label for="withdrawal_online_terms" class="form-label mb-0">' . h(lang('Sentence for your terms')) . '</label>
                            <span class="pg-copy">' . pg_copy_button($terms, lang('Copy'), 'withdrawal_online_terms') . '</span>
                        </div>
                        <textarea class="form-control mt-3" id="withdrawal_online_terms" rows="4" readonly="readonly" aria-describedby="withdrawal_online_terms_help">' . h($terms) . '</textarea>
                        <div class="form-text" id="withdrawal_online_terms_help">' . h(lang('Buyers have to be told of it before they order. Paste this into your terms and your withdrawal policy: nothing is written there for you.')) . '</div>
                    </div>
                    <div class="col-12">
                        <div class="d-flex align-items-center justify-content-between gap-3">
                            <label for="withdrawal_online_address" class="form-label mb-0">' . h(lang('Address for the footer of your site')) . '</label>
                            <span class="pg-copy">' . pg_copy_button($page, lang('Copy'), 'withdrawal_online_address') . '</span>
                        </div>
                        <input type="text" class="form-control mt-3" id="withdrawal_online_address" value="' . h($page) . '" readonly="readonly" aria-describedby="withdrawal_online_address_help">
                        <div class="form-text" id="withdrawal_online_address_help">' . h(lang('The order page, the receipt and shipping e-mails and Track Your Shipment show the link by themselves. A site made from a design template that has it in its footer needs nothing; add this address to any other footer.')) . '</div>
                    </div>';
}

/* ---------------------------------------------------------------------------
   System Status
   --------------------------------------------------------------------------- */

/**
 * Whether the shop should turn the function on: it is under EU law, sells
 * online and has it off.
 *
 * @return bool
 */
function pg_withdrawal_online_wanted()
{
    if (!defined('ECOMMERCE') || (ECOMMERCE !== true) || !pg_withdrawals_ready() || pg_withdrawal_online_on()
        || !pg_vat_eu_member(pg_return_shop_country())) {
        return false;
    }

    // A shop with the till alone has no order of its own site and no page
    // that takes one.
    return (bool) db_value("SELECT 1 FROM express_order_pages LIMIT 1")
        || (bool) db_value("SELECT 1 FROM page WHERE page_type IN ('express order', 'order preview') LIMIT 1")
        || (bool) db_value("SELECT 1 FROM orders WHERE (status IN ('complete', 'exported')) AND (type NOT IN ('local', 'marketplace')) LIMIT 1");
}
