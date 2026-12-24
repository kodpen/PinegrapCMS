<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "View your order" button of the e-mails an order sends its customer,
 * and the address it opens. Only the order's own account may open an order,
 * so a visitor who is not signed in is asked to sign in first and comes back
 * to it, and the e-mail of an order that belongs to no account is sent
 * without the button.
 *
 * The button is known by where it leads, never by its words: an e-mail may
 * be a shipped template in any language or one a site designed itself. It is
 * taken out of the drawn e-mail, no stored page is changed.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * Whether an order's e-mail draws the button: the order names the buyer's
 * account and that account is still there. A counter sale names the member of
 * staff who sold it, so nobody who gets its e-mail could open it. Pure.
 *
 * @param array|false|null $order user_id (the order's), account_id (that
 *                                account's own row, empty when it is gone) and
 *                                type ('local' for a counter sale)
 * @return bool
 */
function pg_order_mail_button_has_account($order)
{
    return is_array($order)
        && ((string) ($order['type'] ?? '') !== 'local')
        && ((int) ($order['user_id'] ?? 0) > 0)
        && ((int) ($order['account_id'] ?? 0) === (int) $order['user_id']);
}

/**
 * Whether the e-mails of an order draw the button that opens it. Every
 * e-mail with such a link asks here, after the order was given its account.
 *
 * @param int $order_id
 * @return bool
 */
function pg_order_mail_button_drawn($order_id)
{
    return pg_order_mail_button_has_account(db_item(
        "SELECT orders.user_id, user.user_id AS account_id" . (pg_schema_has('orders', 'type') ? ', orders.type' : '') . "
        FROM orders
        LEFT JOIN user ON user.user_id = orders.user_id
        WHERE orders.id = '" . (int) $order_id . "'"));
}

/**
 * An order's drawn e-mail as it is sent: as it is when the order's account
 * can open it, else without the button.
 *
 * @param string $html
 * @param int    $order_id
 * @return string
 */
function pg_order_mail_button_fitted($html, $order_id)
{
    if (pg_order_mail_button_drawn($order_id)) {
        return (string) $html;
    }

    return pg_order_mail_button_removed($html, $order_id, array(
        'host' => HOSTNAME,
        'software' => SOFTWARE_DIRECTORY,
        'order_page' => (string) get_page_type_url('view order'),
    ));
}

/**
 * Whether an address opens this order on a page of the site. The order view
 * reads the order from order_id, oid or id; id is read by other pages too, so
 * it counts only on the site's order page. A script of the software directory
 * and an address on another site are not the order's page. Pure.
 *
 * @param string $href     as an attribute holds it, entities included
 * @param int    $order_id
 * @param array  $site     host, software (the software directory's name) and
 *                         order_page (the address of the order page, or '')
 * @return bool
 */
function pg_order_mail_button_href($href, $order_id, array $site)
{
    $parts = parse_url(trim(html_entity_decode((string) $href, ENT_QUOTES, 'UTF-8')));

    if (!is_array($parts) || !isset($parts['query']) || ((int) $order_id <= 0)) {
        return false;
    }

    if (isset($parts['scheme']) && !in_array(strtolower($parts['scheme']), array('http', 'https'), true)) {
        return false;
    }

    $host = strtolower((string) ($parts['host'] ?? ''));

    if (($host !== '') && ($host !== strtolower((string) preg_replace('~:\d+$~', '', (string) ($site['host'] ?? ''))))) {
        return false;
    }

    $path = (string) ($parts['path'] ?? '');
    $software = (string) ($site['software'] ?? '');

    if (($software !== '') && (stripos($path, '/' . $software . '/') !== false)) {
        return false;
    }

    parse_str($parts['query'], $query);

    foreach (array('order_id', 'oid') as $name) {
        if (isset($query[$name]) && ((string) (int) $order_id === $query[$name])) {
            return true;
        }
    }

    $order_page = (string) parse_url((string) ($site['order_page'] ?? ''), PHP_URL_PATH);

    return ($order_page !== '') && ($path === $order_page)
        && isset($query['id']) && ((string) (int) $order_id === $query['id']);
}

/**
 * An e-mail's HTML without the links that open this order. Pure.
 *
 * A link that stands on its own goes with the elements left empty around it
 * and with the paragraph that led to it ("... on the order page:"). One in the
 * middle of a sentence, or one written on the order's number, leaves its words.
 *
 * @param string $html
 * @param int    $order_id
 * @param array  $site     see pg_order_mail_button_href()
 * @return string
 */
function pg_order_mail_button_removed($html, $order_id, array $site)
{
    $html = (string) $html;
    $offset = 0;
    $link = '~<a\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*+>(.*?)</a\s*>~is';

    while (preg_match($link, $html, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
        $start = (int) $match[0][1];
        $end = $start + strlen($match[0][0]);
        $tag = substr($match[0][0], 0, (int) $match[1][1] - $start);
        $offset = $end;

        if ((preg_match('~\shref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $tag, $href) !== 1)
            || !pg_order_mail_button_href(end($href), $order_id, $site)) {
            continue;
        }

        $before = substr($html, 0, $start);
        $after = (string) substr($html, $end);
        $words = (string) $match[1][0];

        if (pg_order_mail_button_in_text($before, $after) || (preg_match('~\d~', html_entity_decode(strip_tags($words), ENT_QUOTES, 'UTF-8')) === 1)) {
            $before .= $words;
        } else {
            list($before, $after) = pg_order_mail_button_cut($before, $after);
        }

        $html = $before . $after;
        $offset = strlen($before);
    }

    return $html;
}

/**
 * Whether what was between two parts of an e-mail stood in a sentence: words
 * touch it on either side. Pure.
 *
 * @param string $before
 * @param string $after
 * @return bool
 */
function pg_order_mail_button_in_text($before, $after)
{
    $space = '(?:\s|&nbsp;|&#160;|\xC2\xA0)*+';

    return (preg_match('~[^>\s]$~', (string) preg_replace('~(?:\s|&nbsp;|&#160;|\xC2\xA0)+$~', '', substr($before, -200))) === 1)
        || (preg_match('~^' . $space . '[^<\s]~', $after) === 1);
}

/**
 * The two parts of an e-mail around a link that was taken out, without the
 * elements it left empty and the paragraph that led to it. A table cell beside
 * others stays, as its row needs it, but loses its button's colour. Pure.
 *
 * @param string $before
 * @param string $after
 * @return string[] before, after
 */
function pg_order_mail_button_cut($before, $after)
{
    $lead_in = true;

    while (true) {
        $open = rtrim($before);
        $at = strrpos($open, '<');

        if (($at === false) || (substr($open, -1) !== '>')) {
            break;
        }

        $tag = substr($open, $at);

        // An element with nothing left in it.
        if ((preg_match('~^<(p|div|span|center|strong|b|em|i|font|ul|ol|li|table|tbody|tr|td|h[1-6])\b~i', $tag, $name) === 1)
            && (preg_match('~^\s*</' . $name[1] . '\s*>~i', $after, $close) === 1)) {
            $outer = substr($open, 0, $at);
            $rest = (string) substr($after, strlen($close[0]));

            if ((strtolower($name[1]) === 'td')
                && ((preg_match('~<tr\b[^<]*>\s*$~i', substr($outer, (int) strrpos($outer, '<'))) !== 1) || (preg_match('~^\s*</tr\s*>~i', $rest) !== 1))) {
                return array($outer . '<td>', $after);
            }

            $before = $outer;
            $after = $rest;
            continue;
        }

        // The paragraph that ends in a colon led to the link, when nothing
        // follows that it may lead to as well.
        if ($lead_in && (strcasecmp($tag, '</p>') === 0)) {
            $lead_in = false;
            $paragraph = strripos($open, '<p');
            $content = ($paragraph === false) ? '' : substr($open, $paragraph);
            $text = trim(html_entity_decode(strip_tags($content), ENT_QUOTES, 'UTF-8'));

            if ((preg_match('~^<p[\s>]~i', $content) === 1) && (preg_match('~[:：]$~u', $text) === 1)
                && (preg_match('~<(?:a|img)\b~i', $content) !== 1)
                && (preg_match('~^\s*(?:</|$)~', $after) === 1)) {
                $before = substr($open, 0, $paragraph);
                continue;
            }
        }

        break;
    }

    return array($before, $after);
}

/**
 * Whether a visitor who opens an order's address is asked to sign in first:
 * nobody is signed in, and it is not the order this session has just placed.
 * Whether there is such an order is not said, so the answer gives nothing
 * away. Pure.
 *
 * @param bool $signed_in
 * @param int  $order_id           the order the address names, 0 for none
 * @param int  $completed_order_id the order this session placed, 0 for none
 * @return bool
 */
function pg_order_sign_in_asked($signed_in, $order_id, $completed_order_id)
{
    return !$signed_in && ((int) $order_id > 0) && ((int) $order_id !== (int) $completed_order_id);
}

/**
 * Sends a visitor who is not signed in from an order's address to the
 * sign-in screen, which says why and leads back to the order, and ends the
 * request. Returns for everybody else, and where no visitor's page is drawn:
 * an e-mail, the search engines' pass, the editor's Preview.
 *
 * @param int $order_id
 * @return void
 */
function pg_order_sign_in_first($order_id)
{
    $viewer = pg_preview_as_viewer();
    $context = pg_sw_render_context();

    if ($viewer['preview'] || !empty($context['email']) || pg_seo_rendering() || headers_sent()
        || !in_array($_SERVER['REQUEST_METHOD'] ?? '', array('GET', 'HEAD'), true)
        || !pg_order_sign_in_asked($viewer['signed_in'], $order_id, $_SESSION['ecommerce']['completed_order_id'] ?? 0)) {
        return;
    }

    $page_id = pg_sw_drawn_page_id();
    $back = pg_visitor_return_url();
    $url = pg_sw_sign_in_url($back, pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/index.php', $back)), 'login', pg_sw_page_is_visual($page_id), $page_id);

    // A page that holds both the order and the sign-in form stays.
    if (parse_url($url, PHP_URL_PATH) === parse_url($back, PHP_URL_PATH)) {
        return;
    }

    // The address opened twice still says it once.
    $form = new liveform('login');
    $notice = lang('Sign in to see your order');

    if (!in_array($notice, (array) $form->get_notices(), true)) {
        $form->add_notice($notice);
    }

    $_SESSION['software']['order_sign_in'] = array('url' => $back);

    header('Location: ' . URL_SCHEME . HOSTNAME . $url);
    exit();
}

/**
 * The return address of a sign-in that an order's address asked for, '' for
 * every other one. The sign-in widget's own next page (My Account in the
 * shipped templates) gives way to it: the visitor came to see that order. An
 * address that is no path on this site is dropped.
 *
 * @param string $send_to the sign-in page's send_to
 * @return string
 */
function pg_order_sign_in_return($send_to)
{
    $asked = $_SESSION['software']['order_sign_in']['url'] ?? '';

    return (is_string($asked) && ($asked !== '') && ($asked === (string) $send_to)) ? pg_local_return_address($asked) : '';
}
