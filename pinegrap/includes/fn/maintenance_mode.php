<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Maintenance mode and the liveness answer for uptime monitors.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: maintenance mode (Site Settings › Updates and
// maintenance › Maintenance Mode) and health.php's answer.
//
// While maintenance mode is on, a visitor who asks for a page of the site gets
// a 503 with Retry-After, drawn by the designed error page (the error_page
// widget) or the legacy error page - the same screen every other site error
// uses - so search engines keep the pages and come back. Staff (manager and
// above) and the addresses on the list see the site as usual.
//
// Only page renders are held (get_page.php). Files, robots.txt and the
// sitemap are served, the control panel and its sign-in work, and so do the
// endpoints a page already open posts to: a payment provider calling the
// shop back must reach it whatever the mode, or an order that was paid would
// be lost. Nothing here changes a site that never switches the mode on.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The maintenance settings as one array.
 *
 * @return array on (bool, the switch), until (unix time, 0 for no end),
 *               allow (array of address patterns)
 */
function pg_maintenance_settings()
{
    return array(
        'on'    => (defined('MAINTENANCE_MODE') && MAINTENANCE_MODE),
        'until' => defined('MAINTENANCE_UNTIL') ? max(0, (int) MAINTENANCE_UNTIL) : 0,
        'allow' => function_exists('waf_parse_list') ? waf_parse_list(defined('MAINTENANCE_ALLOW_IPS') ? (string) MAINTENANCE_ALLOW_IPS : '') : array(),
    );
}

/**
 * Whether the mode holds at $now: switched on, and before its end time when
 * it has one. A mode whose end has passed is over without anyone having to
 * switch it off.
 *
 * @param bool $on
 * @param int  $until unix time, 0 for no end
 * @param int  $now
 * @return bool
 */
function pg_maintenance_holds($on, $until, $now)
{
    return (bool) $on && (((int) $until < 1) || ((int) $now < (int) $until));
}

/**
 * Whether maintenance mode holds now.
 *
 * @return bool
 */
function pg_maintenance_active()
{
    $settings = pg_maintenance_settings();

    return pg_maintenance_holds($settings['on'], $settings['until'], time());
}

/**
 * The Retry-After a 503 carries: the seconds to the end time, or an hour
 * when there is none. Never under a minute, so a crawler is not asked to come
 * back at once; never over a day, so an end time typed a year ahead does not
 * keep the crawlers away for a year after the mode is switched off early.
 *
 * @param int $until unix time, 0 for no end
 * @param int $now
 * @return int seconds
 */
function pg_maintenance_retry_after($until, $now)
{
    if ((int) $until < 1) {
        return 3600;
    }

    return min(86400, max(60, (int) $until - (int) $now));
}

/**
 * Whether this request is let through while the mode holds: staff signed in
 * (manager and above), or an address on the list. The address is the one the
 * firewall resolves (waf_client_ip()), so a trusted proxy's header counts and
 * anyone else's does not.
 *
 * @param array $allow address patterns (waf_ip_matches())
 * @return bool
 */
function pg_maintenance_passes(array $allow)
{
    if (defined('USER_LOGGED_IN') && USER_LOGGED_IN && defined('USER_ROLE') && ((int) USER_ROLE < 3)) {
        return true;
    }

    if ($allow && function_exists('waf_client_ip') && function_exists('waf_ip_in_any')) {
        $ip = waf_client_ip();

        return ($ip !== '') && waf_ip_in_any($ip, $allow);
    }

    return false;
}

/**
 * Whether an address the firewall resolved is one every visitor arrives
 * with, not a person's own: the server itself (a tunnel or a reverse proxy on
 * the same machine) or a trusted proxy whose header named nobody
 * (waf_ip_is_infrastructure()). Shown on the card, so the operator does not
 * take it for theirs.
 *
 * @param string $ip as waf_client_ip() returns it
 * @return bool
 */
function pg_maintenance_ip_is_shared($ip)
{
    $ip = (string) $ip;

    return ($ip !== '') && function_exists('waf_ip_is_infrastructure') && waf_ip_is_infrastructure($ip);
}

/**
 * Whether a typed address list lets every visitor through: it holds the
 * address this request arrives from, and every visitor shares that address.
 *
 * @param string $list   the list as typed
 * @param string $ip     the address the firewall resolved for this request
 * @param bool   $shared pg_maintenance_ip_is_shared($ip)
 * @return bool
 */
function pg_maintenance_list_opens_to_all($list, $ip, $shared)
{
    $ip = (string) $ip;

    if (!$shared || ($ip === '') || !function_exists('waf_parse_list') || !function_exists('waf_ip_in_any')) {
        return false;
    }

    $patterns = waf_parse_list((string) $list);

    return $patterns ? waf_ip_in_any($ip, $patterns) : false;
}

/**
 * The entries of a typed address list that are not an address, a range
 * (CIDR) or an IPv4 wildcard - the patterns the firewall's lists take.
 *
 * @param string $list
 * @return array
 */
function pg_maintenance_allow_invalid($list)
{
    $invalid = array();

    foreach ((function_exists('waf_parse_list') ? waf_parse_list((string) $list) : array()) as $entry) {
        if (!function_exists('waf_valid_ip_pattern') || !waf_valid_ip_pattern($entry)) {
            $invalid[] = $entry;
        }
    }

    return $invalid;
}

/**
 * An end time as the site writes dates and times, in digits: the month names
 * date() gives are English whatever the visitor reads.
 *
 * @param int $time
 * @return string
 */
function pg_maintenance_time_text($time)
{
    $date = (defined('DATE_FORMAT') && (DATE_FORMAT == 'month_day')) ? 'm/d/Y' : 'd.m.Y';
    $clock = (defined('TIME_FORMAT') && (TIME_FORMAT == 'twelve_hours')) ? 'g:i A' : 'H:i';

    return date($date . ' ' . $clock, (int) $time);
}

/**
 * The end time typed into the card (datetime-local, Y-m-d\TH:i), read in the
 * site's saved time zone (General › Date & Time), not the zone the request
 * runs in: read in the request's, the end time moved by the difference between
 * the two (15:00 typed for Istanbul stored as 15:00 UTC, shown as 18:00 next
 * time). The Maintenance Mode card is saved by the Updates and maintenance
 * category, which passes the stored zone in.
 *
 * @param string $posted    the input's value; seconds, if a browser sends them, are dropped
 * @param string $timezone  the zone the site will have; an unknown one falls back to the request's
 * @return int|false  the timestamp, 0 for no end time, false for a value that is not a date and time
 */
function pg_maintenance_until_parse($posted, $timezone)
{
    $posted = trim((string) $posted);

    if ($posted === '') {
        return 0;
    }

    $value = substr($posted, 0, 16);
    $zone = null;

    if ((string) $timezone !== '') {
        try {
            $zone = new DateTimeZone((string) $timezone);
        } catch (Exception $exception) {
            $zone = null;
        }
    }

    if ($zone === null) {
        $zone = new DateTimeZone(date_default_timezone_get());
    }

    // Whether it is a date and time is asked in UTC, which skips no hour: in
    // the site's zone the hour the clocks jump over on the spring change
    // (02:30 in Berlin) is moved on by an hour and no longer reads back as
    // typed, and a night window ending then was refused as not a date and time.
    $check = DateTime::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('UTC'));

    if (($check === false) || ($check->format('Y-m-d\TH:i') !== $value)) {
        return false;
    }

    // A skipped wall time is the moment an hour later, as PHP reads it.
    $parsed = DateTime::createFromFormat('!Y-m-d\TH:i', $value, $zone);

    return ($parsed === false) ? false : $parsed->getTimestamp();
}

/**
 * Does an end time that has passed refuse the save? Only when the save would
 * switch the mode on or give it a new end: a mode over before it starts. A
 * mode that ended by itself keeps its switch and its passed end, and saving
 * any other general setting must not stop on it.
 *
 * @param bool $on         the switch as posted
 * @param int  $until      the end time as read (0 = none)
 * @param int  $now
 * @param bool $was_on     the stored switch
 * @param int  $was_until  the stored end time
 * @return bool
 */
function pg_maintenance_until_refused($on, $until, $now, $was_on, $was_until)
{
    if (!$on || ((int) $until <= 0) || ((int) $until > (int) $now)) {
        return false;
    }

    return !$was_on || ((int) $until !== (int) $was_until);
}

/**
 * The settings text (config_text) that marks a mode turned on by a change of
 * the Workspace, so its Undo knows the mode is still that one. Pure.
 *
 * @return string
 */
function pg_maintenance_mark_name()
{
    return 'maintenance_mark';
}

/**
 * The switch and the end time as they are stored now, not as the request
 * began with them (MAINTENANCE_*).
 *
 * @return array|null on (0 or 1), until (unix time, 0 for none); null where
 *                    the upgrade that made the columns has not run
 */
function pg_maintenance_state()
{
    $row = pg_schema_has('config', 'maintenance_mode') ? db_item("SELECT maintenance_mode, maintenance_until FROM config LIMIT 1") : null;

    return is_array($row) ? array('on' => (int) $row['maintenance_mode'] ? 1 : 0, 'until' => (int) $row['maintenance_until']) : null;
}

/**
 * Writes maintenance mode, for the Maintenance Mode card and for the change
 * of the Workspace (includes/workspace/change_maintenance.php). The caller
 * writes the Site Log line of a switch.
 *
 * A mark goes with a mode a change turned on. Whoever chooses the switch or
 * the end time anew takes it off, so an Undo pressed later finds that
 * somebody chose since. With $guarded the row is written only while it still
 * holds $was, its mark too when it names one, asked in the one statement.
 *
 * @param array $set     on, until, allow (the address list, left as it is
 *                       without it), mark (with a mode a change turns on)
 * @param array $was     on, until as they were read; mark: the one it must carry
 * @param int   $user_id
 * @param bool  $guarded
 * @return array ok, moved (nothing written: the row is not as $was any
 *               more), switched (true on, false off, null when neither the
 *               switch nor whether it holds changed)
 */
function pg_maintenance_write(array $set, array $was, $user_id, $guarded = false)
{
    $fail = function ($moved) {
        return array('ok' => false, 'moved' => $moved, 'switched' => null);
    };
    $on = $set['on'] ? 1 : 0;
    $until = max(0, (int) $set['until']);
    $chosen = ($on !== (int) $was['on']) || ($until !== (int) $was['until']);
    $marks = $chosen && pg_schema_has('config_text');
    $mark = (string) ($set['mark'] ?? '');
    $name = pg_maintenance_mark_name();
    $kept = $marks ? (string) db_value("SELECT value FROM config_text WHERE name = '" . $name . "'") : '';

    // A mode that could not be taken back is not turned on.
    if (($mark !== '') && !$marks) {
        return $fail(false);
    }

    // The mark goes first, so no mode stands under one that is not its own.
    // An Undo asks for its mark in the statement and takes it off after.
    if ($marks && !isset($was['mark']) && ($mark !== $kept) && !pg_config_text_save($name, $mark)) {
        return $fail(false);
    }

    $sql = "UPDATE config SET maintenance_mode = ?, maintenance_until = ?, last_modified_user_id = ?, last_modified_timestamp = UNIX_TIMESTAMP()";
    $params = array($on, $until, (int) $user_id);

    if (isset($set['allow'])) {
        $sql .= ', maintenance_allow_ips = ?';
        $params[] = (string) $set['allow'];
    }

    if ($guarded) {
        $sql .= ' WHERE maintenance_mode = ? AND maintenance_until = ?';
        array_push($params, (int) $was['on'], (int) $was['until']);

        if (isset($was['mark'])) {
            $sql .= ' AND EXISTS (SELECT 1 FROM config_text WHERE name = ? AND value = ?)';
            array_push($params, $name, (string) $was['mark']);
        }
    }

    $written = db_q($sql, $params) !== false;

    if (!$written || ($guarded && (mysqli_affected_rows(db::$con) < 1))) {
        if ($marks && !isset($was['mark']) && ($mark !== $kept)) {
            pg_config_text_save($name, $kept);
        }

        return $fail($written);
    }

    if ($marks && isset($was['mark'])) {
        pg_config_text_save($name, '');
    }

    if (!$chosen) {
        return array('ok' => true, 'moved' => false, 'switched' => null);
    }

    $now = time();
    $holds = pg_maintenance_holds($on, $until, $now);
    $switched = (($on !== (int) $was['on']) || ($holds !== pg_maintenance_holds($was['on'], $was['until'], $now))) ? $holds : null;

    // System Status is told at once rather than after its ten-minute cache.
    pg_system_status_forget();

    // Turned on by a person, the mode is theirs: a new site waiting for its
    // first design no longer ends it when that design comes
    // (includes/fn/design_later.php).
    if ($switched) {
        pg_config_text_save(pg_install_design_later_name(), '');
    }

    return array('ok' => true, 'moved' => false, 'switched' => $switched);
}

/**
 * What a visitor reads while the mode holds: the site being set up (a new
 * site waiting for its first design, pg_design_later_settle()), or the
 * maintenance message.
 *
 * @param bool $setting_up
 * @return string
 */
function pg_maintenance_message($setting_up)
{
    return $setting_up
        ? lang('This site is being set up and will open soon.')
        : lang('This site is undergoing maintenance and will be back shortly.');
}

/**
 * What a visitor kept off the site's pages sees: the site's name and the
 * message on a card, nothing else of the site. The caller gives the name, so
 * nothing is asked of the database here.
 *
 * @param string $message HTML
 * @param string $name    the site's name; '' gives the maintenance heading
 * @return string HTML for the panel's frame
 */
function pg_maintenance_card($message, $name)
{
    $name = trim((string) $name);

    return pg_secure_card('bi-cone-striped', ($name !== '') ? $name : lang('Down for Maintenance'), '<div>' . $message . '</div>');
}

/**
 * What a visitor reads while the files are newer than the database, that is
 * until the update's database steps have run.
 *
 * @return string
 */
function pg_upgrade_visitor_message()
{
    return lang('This site is being updated and will be back shortly.');
}

/**
 * Whether a page render waits for the update's database steps: a signed-in
 * visitor without work in the panel. An anonymous visitor's page does not
 * read the account tables and is served; staff go on to the upgrade screen
 * (pg_require_current_schema()). Pure.
 *
 * @param bool $pending   pg_schema_upgrade_pending()
 * @param bool $signed_in
 * @param bool $staff     pg_user_has_panel_access()
 * @return bool
 */
function pg_upgrade_holds_member($pending, $signed_in, $staff)
{
    return $pending && $signed_in && !$staff;
}

/**
 * Between an update's files and its database steps, a signed-in member or
 * shopper gets a short notice at the address they asked for, with a 503 and
 * Retry-After, so a reload shows the page once the steps are done. Without it
 * get_page.php's validate_user() sent them to the installer, which asks for
 * an administrator's password.
 *
 * @return void
 */
function pg_upgrade_member_gate()
{
    if (!pg_upgrade_member_waits()) {
        return;
    }

    pg_upgrade_member_answer(h(pg_upgrade_visitor_message()));
}

/**
 * Whether this request is a signed-in member's or shopper's while the
 * update's database steps have not run (pg_upgrade_holds_member()).
 *
 * @return bool
 */
function pg_upgrade_member_waits()
{
    return pg_schema_upgrade_pending()
        && pg_upgrade_holds_member(true, isset($_SESSION['sessionusername']), pg_user_has_panel_access());
}

/**
 * Answers a waiting member with a 503 and Retry-After and ends the request.
 *
 * @param string $message HTML
 * @return void
 */
function pg_upgrade_member_answer($message)
{
    if (!headers_sent()) {
        header('Retry-After: 60');
        header('Cache-Control: no-store');
    }

    output_error($message, 503);
}

/**
 * The liveform a site script's page is drawn from, for the scripts whose
 * post is kept while the update's database steps have not run; '' for every
 * other script, and for a site form that names no page. Pure.
 *
 * @param string $script file name of the script posted to
 * @param array  $post   $_POST
 * @return string
 */
function pg_upgrade_post_form($script, array $post)
{
    $orders = array(
        'shopping_cart.php' => 'shopping_cart',
        'express_order.php' => 'express_order',
        'order_preview.php' => 'order_preview',
    );

    if (isset($orders[$script])) {
        return $orders[$script];
    }

    $page_id = $post['page_id'] ?? '';

    return (($script === 'custom_form.php') && is_string($page_id) && preg_match('/^[1-9][0-9]*$/D', $page_id)) ? $page_id : '';
}

/**
 * What becomes of a posted field while a member's post is kept: 'card' and
 * 'drop' never reach the session (card details; passwords, one-use answers
 * and the form token), 'keep' does. Pure.
 *
 * @param string $name
 * @return string 'card', 'drop' or 'keep'
 */
function pg_upgrade_post_field_kind($name)
{
    $name = strtolower((string) $name);

    if (preg_match('/^(card_number|card_verification_number|cardholder|expiration|expiration_month|expiration_year|payment_token|payment_blik_code|cvv|cvc)$/D', $name)) {
        return 'card';
    }

    if (preg_match('/password|passcode|passwd/', $name)
        || in_array($name, array('token', 'captcha_submitted_answer', 'captcha_validation', 'pg_form_issued'), true)) {
        return 'drop';
    }

    return 'keep';
}

/**
 * Keeps what was posted in the session fields of $form, where a refused
 * submit keeps it too, so the form's page shows it once when it is opened
 * again. The fields that may not be kept are taken out of the request first;
 * what an earlier submit left in the session is cleared by
 * add_fields_to_session().
 *
 * @param string $form  liveform name
 * @param int    $index liveform index
 * @return array card (bool): card details had been typed
 */
function pg_upgrade_keep_post($form, $index = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');

    $card = false;

    foreach ($_REQUEST as $name => $value) {
        $kind = pg_upgrade_post_field_kind($name);

        if ($kind === 'keep') {
            continue;
        }

        if (($kind === 'card') && is_string($value) && (trim($value) !== '')) {
            $card = true;
        }

        unset($_REQUEST[$name], $_POST[$name]);
    }

    $liveform = new liveform($form, $index);
    $liveform->add_fields_to_session();

    return array('card' => $card);
}

/**
 * Whether a file came with the post. Pure.
 *
 * @param array $files $_FILES
 * @return bool
 */
function pg_upgrade_post_has_file(array $files)
{
    foreach ($files as $file) {
        foreach ((array) ($file['name'] ?? '') as $name) {
            if (is_string($name) && ($name !== '')) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Whether a cart's lines were sent with another quantity or donation amount
 * than they hold. The cart screens always draw a line's own figures, so what
 * was typed over them does not come back with the other fields. Pure.
 *
 * @param array $lines      the cart's lines: id, quantity, added_by_offer, amount (price in the visitor's currency)
 * @param mixed $quantities $_POST['quantity'], line id => value
 * @param mixed $donations  $_POST['donations'], line id => value
 * @param array|null $separators pg_number_separators(); null reads the site's
 * @return bool
 */
function pg_upgrade_cart_figures_changed(array $lines, $quantities, $donations, $separators = null)
{
    pg_widget_load('express_order');
    if (pg_express_order_quantities_changed($lines, $quantities, $separators)) {
        return true;
    }

    foreach (is_array($donations) ? $lines : array() as $line) {
        $typed = $donations[$line['id']] ?? null;

        if (is_string($typed) && (abs((float) pg_parse_amount($typed) - (float) $line['amount']) >= 0.005)) {
            return true;
        }
    }

    return false;
}

/**
 * pg_upgrade_cart_figures_changed() of this request and the session's order.
 *
 * @return bool
 */
function pg_upgrade_post_changes_cart()
{
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);

    if (($order_id < 1) || (!isset($_POST['quantity']) && !isset($_POST['donations']))) {
        return false;
    }

    $lines = db_items("SELECT id, quantity, added_by_offer, price FROM order_items WHERE order_id = '" . $order_id . "'") ?: array();

    foreach ($lines as $index => $line) {
        $lines[$index]['amount'] = pg_visitor_amount($line['price'] / 100);
    }

    return pg_upgrade_cart_figures_changed($lines, $_POST['quantity'] ?? null, $_POST['donations'] ?? null);
}

/**
 * What a member reads whose post was kept, as HTML. It prints nothing that
 * was typed and carries no form: the values wait in the session.
 *
 * @param string $url   the page the form is on, '' when it is not known
 * @param bool   $order an order was about to be placed or paid
 * @param bool   $card  card details had been typed
 * @param bool   $file  a file had been chosen
 * @param bool   $cart  a cart line's quantity or amount had been changed
 * @return string
 */
function pg_upgrade_post_notice($url, $order, $card, $file, $cart)
{
    $lines = array(h(pg_upgrade_visitor_message()));

    if ($order) {
        $lines[] = h(lang('No order was placed and no payment was taken.'));
    }

    $lines[] = h(lang('What you filled in was not sent, but it is kept. In a few minutes, open the page again, check it and send it.'));

    if ($cart) {
        $lines[] = h(lang('Quantities and amounts changed in the cart are not kept, please enter them again.'));
    }

    if ($card) {
        $lines[] = h(lang('Card details are not kept, please enter them again.'));
    }

    if ($file) {
        $lines[] = h(lang('Files are not kept, please choose them again.'));
    }

    if ($url !== '') {
        $lines[] = '<a href="' . h($url) . '">' . h(lang('Open the page again')) . '</a>';
    }

    // A designed error page prints the words without the markup: the line
    // break keeps the sentences apart there.
    return implode("<br>\n", $lines);
}

/**
 * Between an update's files and its database steps, a member's cart,
 * checkout or site form is not stored: code for the new tables could stop
 * halfway through an order. What was typed is kept in the session and the
 * member is asked to send it again; the form token stays valid, as the
 * session does. Called after the token check and before the script writes
 * anything, so the second submit gives one record. Returns for everybody
 * else, and for a script whose post is not kept.
 *
 * @param string $script file name of the script posted to
 * @return void
 */
function pg_upgrade_member_post_gate($script)
{
    if (!pg_upgrade_member_waits() || (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST')) {
        return;
    }

    $form = pg_upgrade_post_form($script, $_POST);

    if ($form === '') {
        return;
    }

    $page_id = $_POST['page_id'] ?? '';
    $page_name = (is_string($page_id) && ctype_digit($page_id)) ? (string) get_page_name($page_id) : '';
    $url = ($page_name === '') ? '' : PATH . encode_url_path($page_name);

    // A site form names the address it was drawn at: a form placed on another
    // page, or a page opened with a query.
    if (($script === 'custom_form.php') && isset($_POST['send_to']) && is_string($_POST['send_to']) && ($_POST['send_to'] !== '')) {
        $url = pg_safe_redirect_path($_POST['send_to'], $url);
    }

    $kept = pg_upgrade_keep_post($form);

    pg_upgrade_member_answer(pg_upgrade_post_notice(
        $url,
        in_array($form, array('express_order', 'order_preview'), true),
        $kept['card'],
        pg_upgrade_post_has_file($_FILES),
        in_array($form, array('shopping_cart', 'express_order'), true) && pg_upgrade_post_changes_cart()
    ));
}

/**
 * The gate in front of a page render (get_page.php): while the mode holds,
 * a visitor gets the maintenance screen with a 503 and Retry-After, and the
 * request ends here.
 *
 * @return void
 */
function pg_maintenance_gate()
{
    pg_upgrade_member_gate();

    $settings = pg_maintenance_settings();
    $now = time();

    if (!pg_maintenance_holds($settings['on'], $settings['until'], $now)) {
        return;
    }

    // A new site installed with its design chosen later is held by this mode
    // until its first design is on the site, and then opened here, for staff
    // and visitors alike (includes/fn/design_later.php).
    $later = function_exists('pg_design_later_settle') ? pg_design_later_settle(true) : 'none';

    if (($later === 'open') || pg_maintenance_passes($settings['allow'])) {
        return;
    }

    if (!headers_sent()) {
        header('Retry-After: ' . pg_maintenance_retry_after($settings['until'], $now));
        header('Cache-Control: no-store');
    }

    $message = pg_maintenance_message($later === 'closed');

    if ($settings['until'] > 0) {
        $message .= ' ' . lang(array(
            'string' => 'Expected back at {var:1}.',
            'vars'   => array(pg_maintenance_time_text($settings['until'])),
        ));
    }

    output_error(h($message), 503);
}

/**
 * The answer health.php gives: whether the site is up for visitors and the
 * general job still runs.
 *
 * - maintenance  the mode holds (503)
 * - cron_stalled the general job used to finish and has not for longer than
 *                its limit (503): nothing else on the site says so from
 *                outside
 * - ok           otherwise (200); a site whose general job never ran is not
 *                a failure, as on System Status
 *
 * @param bool     $maintenance pg_maintenance_active()
 * @param int|null $cron_age    seconds since the general job last finished,
 *                              null when it never has
 * @param int      $cron_limit  the general job's stale_after
 * @return array array('code' => int, 'status' => string)
 */
function pg_health_verdict($maintenance, $cron_age, $cron_limit)
{
    if ($maintenance) {
        return array('code' => 503, 'status' => 'maintenance');
    }

    if (($cron_age !== null) && ((int) $cron_age > (int) $cron_limit)) {
        return array('code' => 503, 'status' => 'cron_stalled');
    }

    return array('code' => 200, 'status' => 'ok');
}
