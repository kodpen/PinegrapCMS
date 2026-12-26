<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a visitor may write to the site from one address in a while: comments
 * (add_comment.php) and new accounts (registration_entrance.php). A script
 * that answers the CAPTCHA wrote hundreds of either from one address, each
 * telling the staff or mailing an address it typed. The custom forms and the
 * site chat count their own. The lists of codes the Order Form reads back
 * (order_form.php) are counted here too.
 *
 * Counted with the firewall's counters, which work with the firewall off.
 * Staff are never counted. The allowance is wide on purpose: an office, a
 * school or a mobile operator shares one address.
 *
 * Loaded by the screens that use it (require_once), not by functions.php.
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
 * The limits: waf_rate scope, how many, in how many seconds. Pure.
 *
 * @return array kind => array(scope, limit, window)
 */
function pg_visitor_write_limits()
{
    return array(
        'comment' => array('scope' => 'cmt_new', 'limit' => 10, 'window' => 600),
        'account' => array('scope' => 'acc_new', 'limit' => 20, 'window' => 3600),
        // Tries of a sign-up with one typed address, whoever sends them.
        'account_address' => array('scope' => 'acc_adr', 'limit' => 10, 'window' => 3600),
        // Lists of codes read back (order_form.php), so that the box is no
        // way to walk through the shop's codes.
        'order_list' => array('scope' => 'ord_list', 'limit' => 40, 'window' => 600),
    );
}

/**
 * Whether this visitor's address has written more of a kind than its limit
 * allows; counts this one. Fails open like every firewall counter, and skips
 * an address that is not counted (a trusted proxy, a private address), so
 * one shared hop never holds every visitor.
 *
 * @param string $kind  a pg_visitor_write_limits() key
 * @param bool   $count false only asks whether one more would be refused:
 *                      for a caller that counts once the record was made
 * @return bool
 */
function pg_visitor_write_throttled($kind, $count = true)
{
    $limits = pg_visitor_write_limits();

    if (!isset($limits[$kind]) || pg_user_has_panel_access()) {
        return false;
    }

    if (!function_exists('waf_rate_exceeded') || !function_exists('waf_client_ip') || !function_exists('waf_ip_subject')) {
        return false;
    }

    $ip = (string) waf_client_ip();

    if (($ip === '') || (function_exists('waf_ip_is_counted') && !waf_ip_is_counted($ip))) {
        return false;
    }

    $limit = $limits[$kind];

    $refused = $count
        ? waf_rate_exceeded(waf_ip_subject($ip), $limit['scope'], $limit['limit'], $limit['window'])
        : (waf_rate_hits(waf_ip_subject($ip), $limit['scope'], $limit['window']) >= $limit['limit']);

    if (!$refused) {
        return false;
    }

    if (function_exists('waf_log_event') && isset(db::$con) && db::$con) {
        waf_log_event('rate', 'rate-new-' . $kind, 'rate', 5, waf_script_name(), $limit['limit'] . '/' . (int) round($limit['window'] / 60) . 'min');
    }

    if (function_exists('waf_text_log')) {
        waf_text_log('DENY', $ip, array('status' => 429, 'rule' => 'rate-new-' . $kind));
    }

    return true;
}

/**
 * Counts a sign-up by the address typed into it, whoever sends it, and says
 * whether the address has been tried too often. Asked only while the site
 * does not say whether an address has an account
 * (pg_email_confirmation_on()). A value that is no address and staff
 * are not counted.
 *
 * @param mixed $email
 * @return bool
 */
function pg_visitor_typed_address_throttled($email)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_confirmation.php');
    $address = pg_email_confirmation_address($email);

    if ((strpos($address, '@') === false) || pg_user_has_panel_access()) {
        return false;
    }

    $limit = pg_visitor_write_limits()['account_address'];

    if (!waf_rate_exceeded($address, $limit['scope'], $limit['limit'], $limit['window'])) {
        return false;
    }

    waf_log_event('rate', 'rate-new-account-address', 'rate', 5, waf_script_name(), $limit['limit'] . '/60min');

    return true;
}

/**
 * "Check visitors against StopForumSpam" (Site Settings) for a comment or a
 * sign-up. validate_captcha_answer() asks it after a right answer, so with
 * the CAPTCHA off nothing asked, though the switch promises both. The
 * service is asked once per request, and staff are not checked.
 *
 * @param liveform $liveform
 * @return void
 */
function pg_visitor_write_spam_check($liveform)
{
    if (!$liveform->check_form_errors() && !pg_user_has_panel_access()) {
        pg_form_spam_check($liveform);
    }
}
