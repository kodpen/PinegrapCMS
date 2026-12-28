<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where a buyer meets the online withdrawal (withdraw.php) while the shop has
 * it on: the order's own page, the order's mails, Track Your Shipment and the
 * footer of a shipped design template; and the line "No right of withdrawal"
 * beside a product that has none. Whether the function is on at all is
 * pg_withdrawal_online_on()'s answer.
 *
 * A page gets the plain address (pg_withdrawal_order_url()): it may be kept,
 * shared or printed, and the page behind it asks who is there. The address
 * that proves the order goes only into a mail to the order's buyer
 * (pg_withdrawal_mail_url()).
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_online.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');

/**
 * pg_withdrawal_online_on() for the places here. Each prints prices as well,
 * so the switch is read in one query with the sign they ask for
 * (pg_money_sign_choice()) and costs a shop that has it off none of its own.
 *
 * @return bool
 */
function pg_withdrawal_links_on()
{
    pg_config_text_ahead(array('currency_sign', 'withdrawal_online'));

    return pg_withdrawal_online_on();
}

/* ---------------------------------------------------------------------------
   The order's page
   --------------------------------------------------------------------------- */

/**
 * The address an order's own page links to, read once a request.
 *
 * @param int $order_id
 * @return string '' while the function is off and for an order nothing of
 *                which can be withdrawn from now
 */
function pg_withdrawal_order_url($order_id)
{
    static $urls = array();

    $order_id = (int) $order_id;

    if (!isset($urls[$order_id])) {
        $urls[$order_id] = (pg_withdrawal_links_on() && pg_withdrawal_order_state($order_id)['open']) ? pg_withdrawal_page_url($order_id) : '';
    }

    return $urls[$order_id];
}

/**
 * The link as the classic order view prints it, after the order.
 *
 * @param int $order_id
 * @return string HTML, '' for none
 */
function pg_withdrawal_classic_block($order_id)
{
    $url = pg_withdrawal_order_url($order_id);

    return ($url === '') ? '' : '<div class="withdrawal data" style="margin-top: 15px; margin-bottom: 15px"><a href="' . h($url) . '">' . h(pg_withdrawal_online_label()) . '</a></div>';
}

/* ---------------------------------------------------------------------------
   The order's mails
   --------------------------------------------------------------------------- */

/**
 * The address a mail about an order links to. The one that proves the order
 * goes to its buyer alone: to the address the order was placed with or the
 * one its mails go to now, and only where nobody gets a copy. Any other mail
 * gets the page's plain address, which asks for the order number and its
 * e-mail address.
 *
 * @param int    $order_id
 * @param string $address who the mail goes to
 * @param bool   $copied  somebody gets a copy of it (BCC)
 * @return string whole address, '' as pg_withdrawal_order_url()
 */
function pg_withdrawal_mail_url($order_id, $address, $copied)
{
    if (!pg_withdrawal_links_on() || !pg_withdrawal_order_state($order_id)['open']) {
        return '';
    }

    $order = pg_withdrawal_order($order_id);
    $signed = (!$copied && pg_withdrawal_mail_is_buyers($address, array($order['billing_email_address'], pg_order_mail_address($order_id))))
        ? pg_withdrawal_signed_url($order_id) : '';

    return ($signed !== '') ? $signed : URL_SCHEME . HOSTNAME_SETTING . pg_withdrawal_page_url();
}

/**
 * Whether a mail's address is one of the buyer's. Pure.
 *
 * @param string   $address
 * @param string[] $own
 * @return bool
 */
function pg_withdrawal_mail_is_buyers($address, array $own)
{
    $plain = function ($value) { return mb_strtolower(trim((string) $value), 'UTF-8'); };

    return ($plain($address) !== '') && in_array($plain($address), array_map($plain, $own), true);
}

/**
 * The link as a mail carries it. Pure but for lang().
 *
 * @param string $url    pg_withdrawal_mail_url()
 * @param string $format html or plain_text
 * @return string '' for no address
 */
function pg_withdrawal_mail_line($url, $format)
{
    if ((string) $url === '') {
        return '';
    }

    return ($format === 'html')
        ? '<a href="' . h($url) . '">' . h(pg_withdrawal_online_label()) . '</a>'
        : pg_withdrawal_online_label() . ': ' . $url;
}

/**
 * The address the receipt drawn now carries: the customer's copy alone. The
 * receipt's page and the store's copy have none.
 *
 * @param int $order_id
 * @return string
 */
function pg_withdrawal_receipt_url($order_id)
{
    if ((pg_order_receipt_audience() !== 'customer') || !pg_withdrawal_links_on()) {
        return '';
    }

    // pg_order_complete_receipt() sends this copy to the order's own address
    // and to nobody else.
    return pg_withdrawal_mail_url($order_id, (string) db_value("SELECT billing_email_address FROM orders WHERE id = '" . (int) $order_id . "'"), false);
}

/**
 * What the shipping and the delivery mail of an order end with, whatever the
 * shop wrote in them (create_auto_email_campaigns(), ending).
 *
 * @param int $order_id
 * @return Closure
 */
function pg_withdrawal_shipping_mail_ending($order_id)
{
    return function ($profile, $address) use ($order_id) {
        return pg_withdrawal_mail_line(pg_withdrawal_mail_url($order_id, $address, trim((string) $profile['bcc_email_address']) !== ''), $profile['format']);
    };
}

/**
 * The address a flow's e-mail to the buyer carries: one started by an order's
 * shipment or delivery, within a day of it. What a flow sends later (a
 * question for a review) is about something else.
 *
 * @param array  $run     ws_flow_runs row
 * @param array  $context ws_flow_run_context()
 * @param string $address the buyer's address, '' for a box that writes to
 *                        addresses typed in it
 * @param bool   $copied  the box has a BCC
 * @param int    $now
 * @return string
 */
function pg_withdrawal_flow_url(array $run, array $context, $address, $copied, $now)
{
    $order_id = (int) ($context['event_payload']['id'] ?? 0);

    if (((string) $address === '') || ($order_id <= 0) || !in_array((string) ($context['event'] ?? ''), array('order.shipped', 'order.delivered'), true)
        || ((int) $now - (int) ($run['started_at'] ?? 0) > 86400)) {
        return '';
    }

    return pg_withdrawal_mail_url($order_id, $address, $copied);
}

/* ---------------------------------------------------------------------------
   A shipped design template's footer
   --------------------------------------------------------------------------- */

/**
 * A shipped template with the link in its footer: after Track Your Shipment,
 * else after My Account, else at the end of the last list of links. It is
 * shown while the function is on (the page fact __shop_withdrawal_online), so
 * a site made before the shop turned it on needs no change. A footer with no
 * link to a page stays as it is.
 *
 * @param array $tpl a file of includes/design_templates/
 * @return array
 */
function pg_withdrawal_template_footer(array $tpl)
{
    // The address as the templates write the parcel page's, whatever language
    // the template is opened in.
    $page = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'pinegrap') . '/withdraw.php';

    foreach ((isset($tpl['shared']) && is_array($tpl['shared'])) ? $tpl['shared'] : array() as $key => $shared) {
        foreach (array('/track_shipment.php', '{{page:my_account}}', '{{page:') as $href) {
            if (isset($shared['tree']) && is_array($shared['tree']) && pg_withdrawal_footer_insert($shared['tree'], $href, $page, false)) {
                $tpl['shared'][$key] = $shared;
                break;
            }
        }
    }

    return $tpl;
}

/**
 * Puts the link after the last link of a footer whose address holds $href, as
 * a copy of what it stands in, so it looks as its neighbours do.
 *
 * @param array  $node      changed in place
 * @param string $href
 * @param string $page      the address the link gets
 * @param bool   $in_footer
 * @return bool whether it was put in
 */
function pg_withdrawal_footer_insert(array &$node, $href, $page, $in_footer)
{
    $in_footer = $in_footer || (($node['props']['tag'] ?? '') === 'footer');
    $children = (isset($node['children']) && is_array($node['children'])) ? $node['children'] : array();

    foreach (array_reverse(array_keys($children)) as $index) {
        $item = $children[$index];
        $listed = ($item['props']['tag'] ?? '') === 'li';
        $link = $listed ? ($item['children'][0] ?? array()) : $item;

        // A link of words among others: not the shop's name, not an icon.
        if ($in_footer && ($listed || (count($children) > 2)) && ((string) ($link['props']['text'] ?? '') !== '') && (strpos((string) ($link['props']['href'] ?? ''), $href) !== false)) {
            $link['props'] = array('text' => pg_withdrawal_online_label(), 'href' => $page) + $link['props'];
            unset($link['props']['_bindings'], $link['props']['_bindParams']);
            $item = $listed ? array('children' => array($link)) + $item : $link;
            $item['props'] = array('_bindings' => array('show_if' => '__shop_withdrawal_online'), '_bindParams' => array('show_if' => array('op' => 'not_empty'))) + $item['props'];
            array_splice($node['children'], $index + 1, 0, array($item));

            return true;
        }

        if (is_array($item) && pg_withdrawal_footer_insert($node['children'][$index], $href, $page, $in_footer)) {
            return true;
        }
    }

    return false;
}

/* ---------------------------------------------------------------------------
   A product without the right
   --------------------------------------------------------------------------- */

/**
 * Reads which of some products have no right of withdrawal, before a list
 * asks one by one. Nothing while the function is off.
 *
 * @param array $ids product ids
 * @return array id => bool, for the ids given
 */
function pg_withdrawal_exempt_products(array $ids)
{
    static $known = array();

    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

    if (!$ids || !pg_withdrawal_links_on()) {
        return array_fill_keys($ids, false);
    }

    $missing = array_diff($ids, array_keys($known));

    if ($missing) {
        $known += array_fill_keys($missing, false);

        foreach ((array) db_items("SELECT id, withdrawal_exempt, selection_type FROM products WHERE (id IN (" . implode(', ', $missing) . ")) AND ((withdrawal_exempt != '') OR (selection_type = 'donation'))") as $product) {
            $known[(int) $product['id']] = pg_withdrawal_line_exempt($product) !== '';
        }
    }

    return array_intersect_key($known, array_flip($ids));
}

/**
 * The line beside the price of a product, or of several that are bought as
 * one choice: then only when none of them has the right.
 *
 * @param int|array $ids
 * @return string HTML, '' for none
 */
function pg_withdrawal_exempt_note_html($ids)
{
    $exempt = pg_withdrawal_exempt_products((array) $ids);

    return ($exempt && !in_array(false, $exempt, true)) ? pg_withdrawal_exempt_note() : '';
}

/**
 * The same beside a cart line: the marks of the whole cart are read at once.
 *
 * @param int $order_id
 * @param int $product_id
 * @return string HTML, '' for none
 */
function pg_withdrawal_exempt_cart_note_html($order_id, $product_id)
{
    static $read = array();

    $order_id = (int) $order_id;

    if (!isset($read[$order_id]) && pg_withdrawal_links_on()) {
        $read[$order_id] = true;
        pg_withdrawal_exempt_products((array) db_values("SELECT DISTINCT product_id FROM order_items WHERE order_id = '" . $order_id . "'"));
    }

    return pg_withdrawal_exempt_note_html((int) $product_id);
}

/**
 * The line itself: a small text of its own size, on a line of its own under
 * the price. Pure but for lang().
 *
 * @return string HTML
 */
function pg_withdrawal_exempt_note()
{
    return ' <small class="pg-no-withdrawal" style="display: block; font-size: max(.8125rem, 13px); font-weight: 400; line-height: 1.4">' . h(lang('No right of withdrawal')) . '</small>';
}
