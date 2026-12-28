<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Shared authentication primitives.
 *
 * The functions that decide who a request belongs to and, further down, which
 * folders that visitor may view or edit. They live here, outside
 * functions.php, because get_file.php serves protected files without ever
 * loading functions.php (router.php dispatches it that way on purpose - a
 * file request should not parse megabytes of PHP), yet it has to make the
 * same sign-in and folder access decisions as every other screen. One copy,
 * two includers:
 *
 *   functions.php   require_once at the top - everything ordinary
 *   get_file.php    require_once at the top - reached through router.php
 *
 * CONTRACT - this file defines no helpers of its own and may only call:
 *
 *   db(), db_value(), db_item(),   provided by whichever file included us;
 *   db_items(), escape()           both includers define all five
 *                                  (includes/fn/core.php and the local
 *                                  copies at the bottom of get_file.php)
 *   hash(), hash_equals(), ...     PHP itself
 *
 * Anything beyond that list would quietly reintroduce the dependency this
 * file exists to avoid, so an addition here must keep to it (see the
 * function_exists() guard in pg_auth_token_revoke() for the pattern).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/**
 * Whether a table has a column, for the sign-in path's probes below.
 *
 * pg_schema_has() answers from its cache file, so a signed-in request no
 * longer asks the database. get_file.php loads this file without
 * functions.php, so pg_schema_has() is not there; that request asks
 * information_schema by exact name instead, once per probe as before.
 *
 * @param string $table
 * @param string $column
 * @return bool
 */
function pg_auth_column_exists($table, $column)
{
    if (function_exists('pg_schema_has')) {
        return pg_schema_has($table, $column);
    }

    if (!isset(db::$con) || !db::$con) {
        return false;
    }

    $result = @mysqli_query(db::$con, "SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = '" . mysqli_real_escape_string(db::$con, (string) $table) . "'
        AND COLUMN_NAME = '" . mysqli_real_escape_string(db::$con, (string) $column) . "'
        LIMIT 1");

    return ($result && (mysqli_num_rows($result) > 0));
}

/**
 * Does the user table carry the ERP permission columns yet?
 *
 * software_update.php replaces the files and runs the upgrade afterwards, and a
 * site whose files were copied by hand may not have run it at all. In that gap
 * this version's code reads the previous version's tables, so the login path
 * cannot name a column that the upgrade has not added: the panel answered
 * "Unknown column user.manage_erp" and locked the operator out of the very
 * screen that runs the upgrade.
 *
 * Asked once per request and cached, the same way the password-algo probe is.
 *
 * @return bool
 */
function pg_user_has_erp_columns()
{
    static $has = null;

    if ($has === null) {
        $has = pg_auth_column_exists('user', 'manage_erp');
    }

    return $has;
}

/**
 * Does the user table carry the workspace permission columns yet?
 *
 * The same gap pg_user_has_erp_columns() covers: new files can be served by
 * the previous version's table until the upgrade runs, and a login query that
 * names a missing column takes the panel down with it. The four columns arrive
 * in one step, so the last of them answers for all four.
 *
 * @return bool
 */
function pg_user_has_ws_columns()
{
    static $has = null;

    if ($has === null) {
        $has = pg_auth_column_exists('user', 'manage_workspace_settings');
    }

    return $has;
}

/**
 * Does the user table carry the ERP's read-only right yet (2026.4.4, 4.78)?
 * Asked for the same reason as pg_user_has_erp_columns(), by exact name.
 *
 * @return bool
 */
function pg_user_has_erp_readonly_column()
{
    static $has = null;

    if ($has === null) {
        $has = pg_auth_column_exists('user', 'manage_erp_readonly');
    }

    return $has;
}

/**
 * Does the user table carry the "Packing only" right yet (2026.11.0, 11.0.264)?
 * Asked for the same reason as pg_user_has_erp_columns(), by exact name.
 *
 * @return bool
 */
function pg_user_has_packing_column()
{
    static $has = null;

    if ($has === null) {
        $has = pg_auth_column_exists('user', 'manage_packing');
    }

    return $has;
}

/**
 * Is this account disabled (user.user_disabled_at > 0)? The get_file.php side
 * of pg_user_id_is_disabled() in includes/fn/auth.php, which this defers to
 * when functions.php is loaded; without it the column is probed by exact name.
 * Before the column exists no account is disabled.
 *
 * @param int $user_id
 * @return bool
 */
function pg_auth_user_disabled($user_id)
{
    if (function_exists('pg_user_id_is_disabled')) {
        return pg_user_id_is_disabled($user_id);
    }

    static $has = null;

    if ($has === null) {
        $has = pg_auth_column_exists('user', 'user_disabled_at');
    }

    if (!$has || ((int) $user_id <= 0)) {
        return false;
    }

    return (int) db_value("SELECT user_disabled_at FROM user WHERE user_id = '" . (int) $user_id . "'") > 0;
}

/**
 * Case-folding for address comparison, multibyte-aware where the extension is
 * there. One function so the block list, its editor and any future caller fold
 * the same way - two different foldings would silently disagree about whether
 * an address is blocked.
 *
 * @param mixed $value
 * @return string
 */
function pg_email_fold($value)
{
    $value = (string) $value;

    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
}

/**
 * Whether a domain written with letters that are not Latin can be turned into
 * its xn-- form here: intl with UTS #46.
 *
 * @return bool
 */
function pg_email_idn_ready()
{
    return function_exists('idn_to_ascii') && function_exists('idn_to_utf8') && defined('INTL_IDNA_VARIANT_UTS46');
}

/**
 * A domain in the one spelling it is stored, compared and mailed in: the
 * xn-- form of one written with letters that are not Latin (例え.jp). A
 * domain of plain Latin letters comes back byte for byte. So does one that
 * cannot be converted, which the address check then refuses. Pure.
 *
 * The rules are the ones PHPMailer sends with: UTS #46 without the
 * transitional mappings, so ß and ς stay letters of their own, and with the
 * checks that keep signs, a misplaced joiner and mixed directions out.
 *
 * @param string    $domain
 * @param bool|null $idn  whether intl may be used; null asks PHP
 * @return string
 */
function pg_email_domain_ascii($domain, $idn = null)
{
    $domain = (string) $domain;

    if (preg_match('/[\x80-\xFF]/', $domain) !== 1) {
        return $domain;
    }

    if (($idn === null) ? !pg_email_idn_ready() : !$idn) {
        return $domain;
    }

    // Two capitals do not have one answer: ẞ is "ss" or "ß" depending on the
    // version of ICU, and İ becomes an i with a dot of its own, a domain other
    // than the one with a plain i. Either could name another firm's domain.
    if (preg_match('/\xE1\xBA\x9E|\xC4\xB0/', $domain) === 1) {
        return $domain;
    }

    $ascii = @idn_to_ascii($domain, IDNA_USE_STD3_RULES | IDNA_CHECK_BIDI | IDNA_CHECK_CONTEXTJ | IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46); // phpcs:ignore PHPCompatibility.Constants.NewConstants -- reached only when pg_email_idn_ready() found UTS #46

    return (is_string($ascii) && (preg_match('/^[a-z0-9.-]+$/iD', $ascii) === 1)) ? strtolower($ascii) : $domain;
}

/**
 * An e-mail address in its one spelling: the domain as pg_email_domain_ascii()
 * gives it, the part before the @ as written. Every save, lookup and
 * comparison of an address goes through here, so info@例え.jp and
 * info@xn--r8jz45g.jp are one address. A plain Latin address, and a text that
 * is not one address, comes back byte for byte. Pure.
 *
 * @param mixed     $address
 * @param bool|null $idn  whether intl may be used; null asks PHP
 * @return string
 */
function pg_email_one_spelling($address, $idn = null)
{
    $address = is_scalar($address) ? (string) $address : '';

    if ((preg_match('/[\x80-\xFF]/', $address) !== 1) || (preg_match('/^[^\s@]+@[^\s@]+$/D', $address) !== 1)) {
        return $address;
    }

    $at = strpos($address, '@') + 1;

    return substr($address, 0, $at) . pg_email_domain_ascii(substr($address, $at), $idn);
}

/**
 * The spellings a domain may be stored under: the xn-- form first, then the
 * one in letters, for rows written before there was one spelling. The second
 * is given only when it leads back to the first, so no other domain is ever
 * named. Pure.
 *
 * @param string    $domain
 * @param bool|null $idn  whether intl may be used; null asks PHP
 * @return string[]
 */
function pg_email_domain_spellings($domain, $idn = null)
{
    $ascii = pg_email_domain_ascii($domain, $idn);

    if ((stripos($ascii, 'xn--') === false) || (($idn === null) ? !pg_email_idn_ready() : !$idn)) {
        return array($ascii);
    }

    $letters = @idn_to_utf8($ascii, IDNA_NONTRANSITIONAL_TO_UNICODE, INTL_IDNA_VARIANT_UTS46); // phpcs:ignore PHPCompatibility.Constants.NewConstants -- reached only when pg_email_idn_ready() found UTS #46

    return (is_string($letters) && ($letters !== $ascii) && (pg_email_domain_ascii($letters, $idn) === strtolower($ascii)))
        ? array($ascii, $letters)
        : array($ascii);
}

/**
 * Whether an address is on a block list as the settings store it: entries
 * split by new lines, commas or semicolons, each a whole address
 * ("someone@example.com") or a domain ("example.com", "@example.com",
 * "*@example.com"). pg_email_blocked() asks it with the site's list;
 * get_file.php asks it through pg_auth_remembered_signin_refusal().
 *
 * @param string $email
 * @param string $list
 * @return bool
 */
function pg_auth_email_on_list($email, $list)
{
    $email = pg_email_fold(pg_email_one_spelling(trim((string) $email)));
    $list = (string) $list;

    if (($email === '') || (trim($list) === '')) {
        return false;
    }

    $at = strrpos($email, '@');
    $domain = ($at === false) ? '' : substr($email, $at);   // keeps the "@"

    foreach (preg_split('/[\r\n,;]+/', $list) as $entry) {
        $entry = ltrim(trim($entry), '*');

        if ($entry === '') {
            continue;
        }

        // The domain is compared in its one spelling, however it was typed.
        $entry_at = strrpos($entry, '@');
        $entry = pg_email_fold(($entry_at === false)
            ? pg_email_domain_ascii($entry)
            : substr($entry, 0, $entry_at + 1) . pg_email_domain_ascii(substr($entry, $entry_at + 1)));

        // A bare domain is written either way round; normalise to "@domain".
        if (strpos($entry, '@') === false) {
            $entry = '@' . $entry;
        }

        if (strpos($entry, '@') === 0) {
            if (($domain !== '') && ($domain === $entry)) {
                return true;
            }
        } elseif ($entry === $email) {
            return true;
        }
    }

    return false;
}

/**
 * Why a remembered device (the sign-in cookie's token) of an account is not
 * signed in: 'disabled' for a disabled account, 'blocked' for a member whose
 * address is on the block list, 'factor' for an account whose role requires
 * a second factor it does not have; '' when nothing refuses it. The first
 * reason wins.
 *
 * @param bool $disabled
 * @param bool $blocked
 * @param bool $factor_owed
 * @return string
 */
function pg_auth_remembered_refusal($disabled, $blocked, $factor_owed)
{
    if ($disabled) {
        return 'disabled';
    }

    if ($blocked) {
        return 'blocked';
    }

    return $factor_owed ? 'factor' : '';
}

/**
 * pg_auth_remembered_refusal() for an account, asked by initialize_user()
 * and by get_file.php before either adopts a remembered token. With
 * functions.php loaded it asks the panel's own helpers. get_file.php has
 * none of them, so it reads the same settings itself; for the second factor
 * it answers 'factor' whenever the role requires one and the account has no
 * authenticator key, a passkey aside (whether a passkey counts depends on
 * the host the panel is opened at). get_file.php then only declines the
 * token and leaves the cookie, so the panel's next request makes the real
 * decision and sends the visitor to the sign-in or the setup.
 *
 * @param int $user_id
 * @return string
 */
function pg_auth_remembered_signin_refusal($user_id)
{
    $user_id = (int) $user_id;

    if (function_exists('pg_user_id_login_blocked')) {
        return pg_auth_remembered_refusal(
            pg_auth_user_disabled($user_id),
            pg_user_id_login_blocked($user_id),
            function_exists('pg_mfa_required_for_user')
                && pg_mfa_required_for_user($user_id)
                && !pg_mfa_has_factor($user_id));
    }

    if (pg_auth_user_disabled($user_id)) {
        return 'disabled';
    }

    $row = db_item("SELECT user_role, user_email FROM user WHERE user_id = '" . $user_id . "'");

    if (!is_array($row)) {
        return '';
    }

    $role = (int) $row['user_role'];

    $config = array();

    foreach (array('banned_email_addresses', 'mfa_required_role') as $column) {
        if (pg_auth_column_exists('config', $column)) {
            $config[$column] = db_value("SELECT " . $column . " FROM config");
        }
    }

    // Staff are never refused by the list (validate_login()).
    $blocked = ($role === 3)
        && pg_auth_email_on_list((string) $row['user_email'], (string) ($config['banned_email_addresses'] ?? ''));

    // pg_mfa_required_for_user(): a role at or below the setting, on a site
    // where a key can be set up (the table, ENCRYPTION_KEY and openssl).
    $required_role = isset($config['mfa_required_role']) ? (int) $config['mfa_required_role'] : 99;
    $factor_owed = ($required_role < 99)
        && ($role <= $required_role)
        && pg_auth_column_exists('user_mfa', 'totp_secret')
        && defined('ENCRYPTION_KEY') && (ENCRYPTION_KEY !== '')
        && extension_loaded('openssl')
        && ((int) db_value(
            "SELECT COUNT(*) FROM user_mfa
            WHERE user_id = '" . $user_id . "' AND enabled_at > 0 AND totp_secret <> ''") === 0);

    return pg_auth_remembered_refusal(false, $blocked, $factor_owed);
}

/**
 * The read-only right as a piece of the user screens' SQL, or '' before the
 * upgrade: 'columns' and 'values' for an INSERT, 'set' for an UPDATE. Each
 * piece ends in a comma, like the lines around it.
 *
 * @param string $mode
 * @param array|null $post  The form's fields, $_POST when not given
 * @return string
 */
function pg_user_erp_readonly_sql($mode, $post = null)
{
    if ($post === null) {
        $post = $_POST;
    }

    if (!pg_user_has_erp_readonly_column()) {
        return '';
    }

    $value = (!empty($post['manage_erp_readonly']) ? 1 : 0);

    if ($mode === 'columns') {
        return 'manage_erp_readonly,';
    }

    if ($mode === 'values') {
        return "'" . $value . "',";
    }

    return "manage_erp_readonly = '" . $value . "',";
}

/**
 * The posted "Packing only" right as SQL for the user INSERT ('columns',
 * 'values') or UPDATE ('set'). Empty when the column is not there yet, so
 * a site between its new files and its upgrade never names it.
 *
 * @param string     $mode
 * @param array|null $post the form's fields, $_POST when not given
 * @return string
 */
function pg_user_packing_sql($mode, $post = null)
{
    if ($post === null) {
        $post = $_POST;
    }

    if (!pg_user_has_packing_column()) {
        return '';
    }

    $value = (!empty($post['manage_packing']) ? 1 : 0);

    if ($mode === 'columns') {
        return 'manage_packing,';
    }

    if ($mode === 'values') {
        return "'" . $value . "',";
    }

    return "manage_packing = '" . $value . "',";
}

/**
 * Whether an auth_tokens row, read whole, is a website session. A row without
 * the kind column is one: before 11.0.352 the table held nothing else.
 *
 * The sign-in reads take SELECT * and ask here instead of naming the column:
 * the files can arrive before the upgrade step has run.
 *
 * @param array $row
 * @return bool
 */
function pg_auth_token_row_is_web($row)
{
    return !isset($row['kind']) || ((string) $row['kind'] === 'web');
}

// Verify a cookie value and return the user id, or false. An expired or
// mismatched token is not trusted; an expired row is also deleted in passing.
// A row of another kind is no cookie's and is left as it is.
// $returned answers whether this request brings the browser back: false while
// the token was in use from the same address in the last ten seconds, as when
// a browser opens several tabs at once and each arrives without a session.
function pg_auth_token_verify($cookie_value, &$returned = null)
{
    $returned = false;

    if (!is_string($cookie_value) || (strpos($cookie_value, ':') === false)) {
        return false;
    }

    list($selector, $validator) = explode(':', $cookie_value, 2);

    // Must be hex of the exact lengths, or it was never one of ours - and this
    // keeps anything odd out of the lookup.
    if (!preg_match('/^[a-f0-9]{24}$/', $selector) || !preg_match('/^[a-f0-9]{64}$/', $validator)) {
        return false;
    }

    $row = db_item("SELECT * FROM auth_tokens WHERE selector = '" . escape($selector) . "'");

    if (!is_array($row) || !isset($row['validator_hash']) || !pg_auth_token_row_is_web($row)) {
        return false;
    }

    if ((int) $row['expires_at'] < time()) {
        pg_auth_token_revoke($selector);
        return false;
    }

    // Constant-time compare of the stored hash against this validator's hash.
    if (!hash_equals((string) $row['validator_hash'], hash('sha256', $validator))) {
        return false;
    }

    // The address follows the activity, as in the session's own stamp
    // (initialize_user(), includes/fn/auth.php). Of requests that arrive
    // together only the first one changes the row, so one of them is the
    // return.
    $address = escape(pg_auth_request_address());
    $before = time() - 10;

    db("UPDATE auth_tokens SET last_used_at = '" . time() . "', ip_address = '" . escape(pg_auth_request_address()) . "'
        WHERE selector = '" . escape($selector) . "'
            AND (((last_used_at < '" . $before . "') AND (created_at < '" . $before . "')) OR (ip_address <> '" . $address . "'))");

    $returned = (db::$con instanceof mysqli) && (mysqli_affected_rows(db::$con) > 0);

    return (int) $row['user_id'];
}

/**
 * The visitor's address as the firewall resolves it, for an auth_tokens row:
 * the proxy-aware answer when waf.php is loaded (every request through
 * router.php or init.php), the peer's address otherwise.
 *
 * @return string
 */
function pg_auth_request_address()
{
    if (function_exists('waf_client_ip')) {
        return (string) waf_client_ip();
    }

    return isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
}

// Revoke one token (by selector) or every token a user holds. The second is
// what a password change and a "sign out everywhere" both call.
function pg_auth_token_revoke($selector, $respect_pin = false)
{
    // $respect_pin is for the actions a MEMBER can trigger and for the device
    // limit's own housekeeping; an operator's revoke, a sign-out on the device
    // itself and account deletion pass it by and remove the row regardless.
    $sql = "DELETE FROM auth_tokens WHERE selector = '" . escape($selector) . "'";

    // Asked while the row is still there; the cookie is cleared by its answer.
    pg_sign_in_cookie_former_here();

    // pg_auth_token_unpinned_sql() stays in functions.php (it asks the schema
    // cache). Every caller that passes $respect_pin = true lives behind
    // functions.php, so the guard changes nothing there - it only keeps a
    // future misuse from get_file.php's side from being a fatal error.
    if ($respect_pin && function_exists('pg_auth_token_unpinned_sql')) {
        $sql .= pg_auth_token_unpinned_sql();
    }

    db($sql);

    // Device notifications belong to the browser this token identifies, so they
    // end when it does: signing out, an operator ending the session from the
    // list, the device limit retiring the oldest one. Written here rather than
    // in each caller because this is the one place all of them pass through.
    //
    // The subscription is not the session - it survives a closed browser on
    // purpose - so nothing else would ever take it away, and the browser would
    // go on being woken about a site nobody on it is signed in to.
    if (pg_auth_push_bound()) {
        db("DELETE FROM push_subscriptions WHERE auth_selector = '" . escape($selector) . "'");
    }
}

// Whether subscriptions record which browser they belong to yet. Files land
// before the schema does, so the column is asked for rather than assumed, by
// exact name: '_' is a wildcard in SHOW COLUMNS LIKE and every name here is
// full of them.
function pg_auth_push_bound()
{
    static $bound = null;

    if ($bound === null) {
        $bound = pg_auth_column_exists('push_subscriptions', 'auth_selector');
    }

    return $bound;
}

// Load one user row with the contacts join and the exact aliases the
// initialize_user() of both includers work with, keyed by user id. The shape
// lives in one place so the two sides can never drift apart. The
// user_manage_* rights are the stored 'yes' or 'no', not booleans: compare
// them with 'yes', or read the row through ws_viewer().
function pg_load_user_row($user_id)
{
    return pg_load_user_rows(array($user_id))[(int) $user_id] ?? null;
}

// Several user rows as pg_load_user_row() gives one, keyed by user id; an
// account that is not there has no entry.
function pg_load_user_rows($user_ids)
{
    $user_ids = array_unique(array_map('intval', $user_ids));

    if (empty($user_ids)) {
        return array();
    }

    // The ERP columns are named only when they exist. Between new files landing
    // and the upgrade running, this query is served by the previous version's
    // table, and naming a column that is not there takes the whole panel down -
    // including the screen that runs the upgrade.
    $erp_columns = pg_user_has_erp_columns()
        ? "user.manage_erp, user.manage_erp_cash, user.manage_erp_settings,"
        : "0 AS manage_erp, 0 AS manage_erp_cash, 0 AS manage_erp_settings,";

    // The ERP's read-only right (4.78), under the same rule.
    $erp_columns .= pg_user_has_erp_readonly_column() ? " user.manage_erp_readonly," : " 0 AS manage_erp_readonly,";

    // The "Packing only" right (11.0.264), under the same rule.
    $erp_columns .= pg_user_has_packing_column() ? " user.manage_packing," : " 0 AS manage_packing,";

    // The workspace rights, under the same rule.
    $ws_columns = pg_user_has_ws_columns()
        ? "user.manage_workspace, user.manage_workspace_assign, user.manage_workspace_board, user.manage_workspace_settings,"
        : "0 AS manage_workspace, 0 AS manage_workspace_assign, 0 AS manage_workspace_board, 0 AS manage_workspace_settings,";

    return array_column((array) db_items("SELECT

            " . $erp_columns . "

            " . $ws_columns . "

            user.user_id AS id,

            user.user_username AS username,

            user.user_email AS email_address,

            user.user_role AS role,

            user.user_home AS start_page_id,

            user.user_manage_ecommerce AS manage_ecommerce,

            user.manage_ecommerce_reports,

            user.user_manage_forms AS manage_forms,

            user.user_manage_contacts AS manage_contacts,

            user.user_manage_calendars AS manage_calendars,

            user.user_manage_emails AS manage_emails,

            user.timezone,

            contacts.id AS contact_id,

            contacts.member_id AS member_id,

            contacts.expiration_date AS expiration_date

        FROM user

        LEFT JOIN contacts ON user.user_contact = contacts.id

        WHERE user.user_id IN (" . implode(',', $user_ids) . ")"), null, 'id');
}

// What a session keeps when another account signs in to it: the visit itself,
// and what the sign-in under way left for its own later steps. Everything
// else belongs to the account before and is dropped. Pure.
function pg_session_leave_account(array $session)
{
    $kept = array();

    foreach (array('currency_id', 'market_country') as $key) {
        if (isset($session['ecommerce'][$key])) {
            $kept['ecommerce'][$key] = $session['ecommerce'][$key];
        }
    }

    foreach (array(
        'visitor_id', 'device_type', 'cookie_id', 'kiosk', 'start_page_id', 'http_referer', 'lead_journey',
        'tracking_code', 'affiliate_code', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content',
        'auth_selector', 'auth_user_id', 'auth_bind_attempted', 'signin_opened', 'signin_passkey', 'mfa_codes_show'
    ) as $key) {
        if (isset($session['software'][$key])) {
            $kept['software'][$key] = $session['software'][$key];
        }
    }

    foreach (array('login', 'register', 'membership_entrance', 'forgot_password', 'set_password', 'change_password', 'my_account') as $form) {
        if (isset($session['software']['liveforms'][$form])) {
            $kept['software']['liveforms'][$form] = $session['software']['liveforms'][$form];
        }
    }

    return $kept;
}

// Promote the current session to a signed-in one. Every sign-in path ends
// here - the password forms, remember-me, Google, registration, activation,
// auto-registration, the device-limit confirmation - so the identity is
// written the same way everywhere and each of them gets a fresh session id.
//
// The fresh id is what defeats session fixation: an id the browser held
// before the visitor authenticated (planted through a link or a script on a
// shared machine) refers to nothing once the sign-in completes, because the
// old session is deleted. $_SESSION itself carries over, so a guest's cart and
// order keys and any pending redirect survive; only the form token is
// renewed, below. Another account's session does not
// (pg_session_leave_account()).
//
// Regeneration needs a running session and unsent headers (the new id
// travels in a Set-Cookie header); when either is missing the identity is
// still written and the id is left as it was - PHP would only warn and keep
// the old id anyway.
//
// Every completed sign-in passes here, so the site log's line about it is
// written here, once. $road names what completed it and $detail what the line
// says about it (pg_sign_in_log_text()).
function pg_session_sign_in($user_id, $username, $road = '', $detail = array())
{
    if ((session_status() === PHP_SESSION_ACTIVE) && !headers_sent()) {
        session_regenerate_id(true);
    }

    $user_before = (int) ($_SESSION['sessionuserid'] ?? 0);

    if (($user_before > 0) && ($user_before !== (int) $user_id)) {
        $_SESSION = pg_session_leave_account($_SESSION);
    }

    // A binding made for another account (login_as_user.php signs an
    // administrator's session in as someone else) must not follow the new
    // identity; one made for this account a moment ago (the sign-in screens
    // mint the token before they call this) is kept.
    if (isset($_SESSION['software']['auth_user_id'])
        && ((int) $_SESSION['software']['auth_user_id'] !== (int) $user_id)) {
        pg_session_unbind_token();
    }

    $_SESSION['sessionuserid']  = $user_id;
    $_SESSION['sessionusername'] = $username;

    // A sign-in is the account's own until login_as_user.php marks it after
    // this call. A mark left from an earlier "log in as" would make logout()
    // keep this account's remember-me token and cookie, and the browser would
    // stay signed in after the sign-out.
    // So do the operators behind it and their sign-in row.
    unset($_SESSION['software']['logged_in_as_different_user'], $_SESSION['software']['login_as_operators'],
        $_SESSION['software']['login_as_selector']);

    // Nor is it a session only a form opened (pg_form_account_mark()):
    // custom_form.php sets that after this call.
    unset($_SESSION['software']['form_account_user']);

    // A request already signed in as someone else (login_as_user.php) is not
    // that person's act.
    $signed_in_as_other = defined('USER_LOGGED_IN') && USER_LOGGED_IN && defined('USER_ID') && ((int) USER_ID !== (int) $user_id);

    // A tab that came back beside another one ('same_return') is no sign-in
    // of its own: its stamp would put the last visit at this moment.
    if (!$signed_in_as_other && ($road !== 'same_return')) {
        pg_session_sign_in_stamp($user_id);
    }

    // The form token is renewed with the identity: a token that was handed
    // out while the visitor was anonymous must not keep authorising the
    // signed-in account's forms. initialize_token() lives behind
    // functions.php; get_file.php signs in without it and gets a token on
    // its next page request.
    if (function_exists('initialize_token')) {
        unset($_SESSION['software']['token']);
        initialize_token();
    }

    // The visitor journey: a person's own sign-in ties the browser that
    // allowed marketing cookies to their contact.
    // functions.php is not loaded by get_file.php.
    if (!$signed_in_as_other && function_exists('pg_lead_sign_in')) {
        pg_lead_sign_in((int) $user_id);
    }

    if (class_exists('db') && (db::$con instanceof mysqli)) {
        pg_sign_in_log($username, $road, $detail);
    }
}

/**
 * The site log's line for a completed sign-in, by the road that completed it.
 * A road this function does not know still gets a line, so a new one is never
 * silent. The line holds no password, code, token or cookie value.
 *
 * @param string   $road   what completed the sign-in
 * @param string[] $detail 'provider' and 'passkey': its name. 'two_step': what
 *                         came first ('' for a password, 'remember_me', or a
 *                         provider's name), then the second step ('app',
 *                         'recovery', 'passkey', 'sms' or 'setup'), then the
 *                         passkey's name or the number of codes left.
 * @return string '' when the sign-in writes no line here
 */
function pg_sign_in_log_text($road, $detail = array())
{
    $detail = array_map('strval', array_values((array) $detail)) + array('', '', '');

    switch ($road) {
        // The same person's session goes on (a password change, a second tab
        // of a browser that came back), or the screen writes a line that
        // names both accounts (login_as_user.php).
        case 'goes_on':
        case 'same_return':
        case 'login_as':
            return '';

        case 'password':
            return pg_log_lang(array('string' => 'user signed in with a password'));

        case 'two_step':
            if ($detail[0] === '') {
                $first = pg_log_lang(array('string' => 'a password'));
            } elseif ($detail[0] === 'remember_me') {
                $first = pg_log_lang(array('string' => 'a remembered browser'));
            } else {
                $first = $detail[0];
            }

            if ($detail[1] === 'recovery') {
                $second = pg_log_lang(array('string' => 'recovery code, {var:1} left', 'vars' => array($detail[2])));
            } elseif ($detail[1] === 'passkey') {
                $second = pg_log_lang(array('string' => 'passkey: {var:1}', 'vars' => array($detail[2])));
            } elseif ($detail[1] === 'sms') {
                $second = pg_log_lang(array('string' => 'code sent by SMS'));
            } elseif ($detail[1] === 'setup') {
                $second = pg_log_lang(array('string' => 'set up at this sign-in'));
            } else {
                $second = pg_log_lang(array('string' => 'code of the authenticator app'));
            }

            return pg_log_lang(array(
                'string' => 'user signed in with {var:1} and two-step verification ({var:2})',
                'vars'   => array($first, $second)));

        case 'remembered':
            return pg_log_lang(array('string' => 'user signed in by a remembered browser'));

        case 'provider':
            return pg_log_lang(array('string' => 'user signed in with {var:1}', 'vars' => array($detail[0])));

        case 'passkey':
            return pg_log_lang(array('string' => 'user signed in with a passkey ({var:1})', 'vars' => array($detail[0])));

        case 'reset_link':
            return pg_log_lang(array('string' => 'User set password and was automatically logged in.'));

        case 'device_limit':
            return pg_log_lang(array('string' => 'user signed in after clearing older devices'));

        case 'new_account':
            return pg_log_lang(array('string' => 'user opened an account and was signed in'));

        case 'form':
            return pg_log_lang(array('string' => 'user was auto-logged in by custom form auto-registration'));

        case 'order':
            return pg_log_lang(array('string' => 'user was auto-logged in by order auto-registration'));

        case 'installation':
            return pg_log_lang(array('string' => 'user signed in from the last screen of the installation'));
    }

    return pg_log_lang(array('string' => 'user signed in'));
}

/**
 * Writes the line of pg_sign_in_log_text(), with the user and the address the
 * site log keeps for every line.
 *
 * @param string   $username
 * @param string   $road
 * @param string[] $detail
 * @return void
 */
function pg_sign_in_log($username, $road, $detail = array())
{
    $text = pg_sign_in_log_text($road, $detail);

    if ($text !== '') {
        log_activity($text, (string) $username);
    }
}

// Note the sign-in time on the person's dashboard_layout row, moving the one
// before into signed_in_before: the new dashboard counts what happened since
// that earlier sign-in. One write per sign-in. The previous release has no
// such table, so a failing query is left alone (the upgrade bridge); it is
// asked through mysqli directly because get_file.php signs in without
// functions.php.
function pg_session_sign_in_stamp($user_id)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !class_exists('db') || !(db::$con instanceof mysqli)) {
        return;
    }

    // The row this writes first carries the new dashboard's switch as the
    // site's default; a row that is there keeps the person's own switch.
    @mysqli_query(db::$con,
        "INSERT INTO dashboard_layout (user_id, role, signed_in_at, enabled)
        VALUES ('" . $user_id . "', 0, '" . time() . "', '" . (pg_session_new_installation() ? 1 : 0) . "')
        ON DUPLICATE KEY UPDATE signed_in_before = signed_in_at, signed_in_at = VALUES(signed_in_at)");
}

// The config_text row the installer writes on a new installation (not on a
// restored backup): its people start on the new dashboard.
function pg_session_new_installation_name()
{
    return 'new_installation';
}

// Whether this site was made by a new installation. Read once a request,
// through mysqli directly for the same reason as the stamp above; a site
// without the table (the previous release) or without the row answers false,
// so an upgraded site switches nobody's dashboard.
function pg_session_new_installation()
{
    static $on = null;

    if ($on !== null) {
        return $on;
    }

    if (!class_exists('db') || !(db::$con instanceof mysqli)) {
        return false;
    }

    $result = @mysqli_query(db::$con, "SELECT 1 FROM config_text WHERE name = '" . pg_session_new_installation_name() . "' LIMIT 1");

    $on = ($result instanceof mysqli_result) && (mysqli_num_rows($result) > 0);

    return $on;
}

// Bind the session to the auth_tokens row that identifies this device.
//
// The token cookie alone does not make a revoke authoritative: a client that
// stops sending the revoked cookie keeps its session, and is even minted a
// fresh token on its next request. So the selector is also kept in the
// session, and initialize_user() asks pg_session_token_binding_broken() on
// every request: the row must still exist, be unexpired and belong to the
// session's user, and a cookie that is sent must name the same selector.
// A password change, "sign out everywhere", an administrator ending the
// session and the device limit all delete the row, and the session ends with
// it. Every minting path passes through pg_login_set_device_cookie(), which
// calls this; the remember-me paths bind the selector they verified.
function pg_session_bind_token($selector, $user_id)
{
    $selector = (string) $selector;

    if (!preg_match('/^[a-f0-9]{24}$/', $selector)) {
        return;
    }

    $_SESSION['software']['auth_selector'] = $selector;
    $_SESSION['software']['auth_user_id']  = (int) $user_id;
}

function pg_session_unbind_token()
{
    unset($_SESSION['software']['auth_selector'], $_SESSION['software']['auth_user_id']);
}

/**
 * Whether a "log in as" session (login_as_user.php) must end: one of its
 * operators was deleted, disabled or demoted, or the account was given a role
 * the operator may not sign in as. Pure.
 *
 * @param int[] $operators the accounts that logged in as the next one, first to last
 * @param int   $user_id   the session's account
 * @param array $people    id => array('role' => int, 'disabled' => bool), a deleted account missing
 * @return bool
 */
function pg_login_as_refused($operators, $user_id, $people)
{
    $chain = array_values((array) $operators);
    $chain[] = (int) $user_id;

    for ($i = 0; $i < count($chain) - 1; $i++) {
        $operator = isset($people[$chain[$i]]) ? $people[$chain[$i]] : null;
        $account = isset($people[$chain[$i + 1]]) ? $people[$chain[$i + 1]] : null;

        if (!$operator || !$account || $operator['disabled']) {
            return true;
        }

        // The rule of login_as_user.php: an administrator any account, a
        // designer or manager only one below their own role.
        if (($operator['role'] !== 0) && (($operator['role'] > 2) || ($operator['role'] >= $account['role']))) {
            return true;
        }
    }

    return false;
}

// pg_login_as_refused() on the accounts as they are now. A session that names
// no operator (not "log in as", or opened before they were kept) and a failed
// query answer false.
function pg_login_as_broken()
{
    if (empty($_SESSION['sessionuserid']) || empty($_SESSION['software']['login_as_operators'])
        || !is_array($_SESSION['software']['login_as_operators'])) {
        return false;
    }

    $operators = array_map('intval', $_SESSION['software']['login_as_operators']);
    $user_id = (int) $_SESSION['sessionuserid'];

    // Asked directly for the reason pg_session_token_binding_broken() gives.
    $result = @mysqli_query(db::$con, "SELECT user_id, user_role FROM user WHERE user_id IN (" . implode(', ', array_merge($operators, array($user_id))) . ")");

    if (!$result) {
        return false;
    }

    $people = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $people[(int) $row['user_id']] = array(
            'role'     => (int) $row['user_role'],
            'disabled' => pg_auth_user_disabled((int) $row['user_id']),
        );
    }

    return pg_login_as_refused($operators, $user_id, $people);
}

// Whether the sign-in row of a "log in as" session's first operator is gone,
// out of date or another account's. A session that names no row is backed by
// nothing and answers true; a failed query (no auth_tokens table yet) false.
function pg_login_as_token_broken()
{
    $selector = (string) ($_SESSION['software']['login_as_selector'] ?? '');
    $operators = array_values((array) ($_SESSION['software']['login_as_operators'] ?? array()));

    // Asked directly for the reason pg_session_token_binding_broken() gives.
    $result = @mysqli_query(db::$con, "SELECT * FROM auth_tokens WHERE selector = '" . escape($selector) . "'");

    if (!$result) {
        return false;
    }

    $row = mysqli_fetch_assoc($result);

    return !is_array($row) || !isset($row['expires_at']) || !pg_auth_token_row_is_web($row)
        || ((int) $row['expires_at'] < time()) || ((int) $row['user_id'] !== (int) ($operators[0] ?? 0));
}

// '' while a bound session is still backed by its token (or carries no
// binding); otherwise the reason it is not, for the activity log.
function pg_session_token_binding_broken()
{
    if (pg_login_as_broken()) {
        return 'the operator may no longer log in as this account';
    }

    if (!empty($_SESSION['software']['logged_in_as_different_user']) && pg_login_as_token_broken()) {
        return 'the operator\'s own sign-in ended';
    }

    if (empty($_SESSION['sessionuserid']) || empty($_SESSION['software']['auth_selector'])) {
        return '';
    }

    $selector = (string) $_SESSION['software']['auth_selector'];

    if ((pg_sign_in_cookie() !== '') && (pg_sign_in_cookie_selector() !== $selector)) {
        return 'session token does not match the device';
    }

    // Asked directly rather than through db_item(): a failed query is the
    // upgrade bridge (no auth_tokens table yet, or a database restored from
    // before it), where there is nothing to verify against and the session is
    // left alone the way the previous release treated it, not a fatal error.
    // Not db_q(): get_file.php loads this file without functions.php, so only
    // the helpers named at the top of this file exist on both paths.
    $result = @mysqli_query(db::$con, "SELECT * FROM auth_tokens WHERE selector = '" . escape($selector) . "'");

    if (!$result) {
        return '';
    }

    $row = mysqli_fetch_assoc($result);

    if (!is_array($row) || !isset($row['expires_at']) || !pg_auth_token_row_is_web($row)) {
        return 'session token was revoked';
    }

    if ((int) $row['expires_at'] < time()) {
        return 'session token expired';
    }

    if ((int) $row['user_id'] !== (int) $_SESSION['sessionuserid']) {
        return 'session token belongs to another account';
    }

    return '';
}

// ---------------------------------------------------------------------------
// Folder access - shared with get_file.php
// ---------------------------------------------------------------------------
//
// get_file.php decides whether a file may be served with the same rules the
// pages use, so these live here rather than in includes/fn/auth.php. They read
// the USER_* constants that initialize_user() defines on either side.

// The folder tree and the Recycle Bin folder id, read once per request. The
// bin id comes from config without a schema probe (get_file.php loads no
// functions.php): SELECT * simply has no recycle_folder_id key before the
// upgrade that adds it, and a stale id that names no folder means no bin.
function pg_folder_access_tree()
{
    static $tree = null;
    static $read_at = 0;

    // Read anew after ws_person_ask_again() (workspace/access.php).
    $asks = (int) ($GLOBALS['ws_person_asks'] ?? 0);

    if (($tree !== null) && ($read_at === $asks)) {
        return $tree;
    }

    $read_at = $asks;
    $rows = array();
    foreach ((array) db_items("SELECT folder_id, folder_parent, folder_access_control_type FROM folder") as $r) {
        $rows[$r['folder_id']] = $r;
    }

    // init.php has read the row already and handed it to the firewall.
    $config = function_exists('waf_config_row') ? waf_config_row() : null;
    if (!is_array($config)) {
        $config = db_item("SELECT * FROM config LIMIT 1");
    }
    $bin_id = (is_array($config) && isset($config['recycle_folder_id'])) ? (int) $config['recycle_folder_id'] : 0;

    if (!isset($rows[$bin_id])) {
        $bin_id = 0;
    }

    $tree = array('rows' => $rows, 'bin' => $bin_id);

    return $tree;
}

// True when the folder is the bin or anywhere below it. Pure over the rows
// (folder_id => folder_parent, folder_access_control_type).
function pg_folder_in_bin_chain($rows, $folder_id, $bin_id)
{
    if ($bin_id <= 0) {
        return false;
    }

    // A folder may have no parent stored (null); null is no array key from
    // PHP 8.6 on, and '' is what it stood for.
    $current = $folder_id ?? '';
    $visited = array(); // guard against malformed loops in folder_parent

    while (isset($rows[$current]) && !isset($visited[$current])) {
        if ((int) $current === (int) $bin_id) {
            return true;
        }
        $visited[$current] = true;
        $current = $rows[$current]['folder_parent'] ?? '';
    }

    return false;
}

// The access type of a folder: the first one set up the parent chain, public
// at the root or when a row is missing (historical behaviour). A folder in the
// Recycle Bin is private whatever type it carries itself: a folder keeps its
// own type when it is binned, so that it comes back with it, and without this
// a public folder in the bin kept serving its pages and files.
function pg_folder_access_resolve($rows, $folder_id, $bin_id)
{
    if (pg_folder_in_bin_chain($rows, $folder_id, $bin_id)) {
        return 'private';
    }

    $current = $folder_id ?? '';
    $visited = array();

    while (isset($rows[$current]) && !isset($visited[$current])) {
        $visited[$current] = true;
        $r = $rows[$current];
        if (!empty($r['folder_access_control_type'])) {
            return $r['folder_access_control_type'];
        }
        if ($r['folder_parent'] == 0) {
            return 'public';
        }
        $current = $r['folder_parent'];
    }

    return 'public';
}

// Determine what access control type a folder has.
function get_access_control_type($folder_id)
{
    // Per-request memoization. A file list asks once for every file row,
    // so the answer is kept per folder.
    static $resolved = array();
    static $read_at = 0;

    if ($read_at !== (int) ($GLOBALS['ws_person_asks'] ?? 0)) {
        $read_at = (int) ($GLOBALS['ws_person_asks'] ?? 0);
        $resolved = array();
    }

    $folder_id = $folder_id ?? '';

    if (isset($resolved[$folder_id])) {
        return $resolved[$folder_id];
    }

    $tree = pg_folder_access_tree();
    $resolved[$folder_id] = pg_folder_access_resolve($tree['rows'], $folder_id, $tree['bin']);

    return $resolved[$folder_id];
}

// Whether a folder is the Recycle Bin or below it: what it holds is offline.
function pg_folder_binned($folder_id)
{
    $tree = pg_folder_access_tree();

    return pg_folder_in_bin_chain($tree['rows'], $folder_id, $tree['bin']);
}

// Create function that will check if a visitor has view access to a folder.
// This does not just check private access.  It checks for all types of access control.
// Since any visitor can get access to registration or guest content by registering or choosing to be a guest,
// you can set $always_grant_access_for_registration_and_guest to true which will grant access
// regardless of whether the visitor is logged in or not.
function check_view_access($folder_id, $always_grant_access_for_registration_and_guest = false)
{
    return pg_folder_view_access($folder_id, pg_session_view_person(), $always_grant_access_for_registration_and_guest);
}

// Who shops in this request: the visitor (the USER_ constants), or the shopper
// a storefront API call names, for whom the constants cannot change
// (pg_storefront_with_cart()). The shop's rules for one customer - their
// prices, offers, limits and closed pages - ask here. $set names the shopper
// (id, contact_id, member; id 0 for a guest), false ends it. A named shopper
// is a customer whatever role the account has.
// Gives named, signed_in, id, contact_id and member.
function pg_buyer($set = null)
{
    static $named = null;

    if ($set !== null) {
        $named = is_array($set) ? $set : null;
    }

    if ($named !== null) {
        $id = (int) ($named['id'] ?? 0);

        return array('named' => true, 'signed_in' => $id > 0, 'id' => $id, 'contact_id' => (int) ($named['contact_id'] ?? 0), 'member' => ($id > 0) && !empty($named['member']));
    }

    return array(
        'named' => false,
        'signed_in' => defined('USER_LOGGED_IN') && (USER_LOGGED_IN == true),
        'id' => defined('USER_ID') ? (int) USER_ID : 0,
        'contact_id' => defined('USER_CONTACT_ID') ? (int) USER_CONTACT_ID : 0,
        'member' => defined('USER_MEMBER') && (USER_MEMBER == true),
    );
}

// The request's own visitor in the shape pg_folder_view_access() takes.
function pg_session_view_person()
{
    $buyer = pg_buyer();

    if ($buyer['named']) {
        return array('signed_in' => $buyer['signed_in'], 'id' => $buyer['id'], 'role' => 3, 'member' => $buyer['member'], 'guest' => false);
    }

    $signed_in = $buyer['signed_in'];

    return array(
        'signed_in' => $signed_in,
        'id' => $signed_in ? (int) USER_ID : 0,
        'role' => $signed_in ? (int) USER_ROLE : 3,
        'member' => $signed_in && defined('USER_MEMBER') && (USER_MEMBER == true),
        'guest' => (($_SESSION['software']['guest'] ?? false) == true),
    );
}

// Whether one person may view what a folder holds. This is the rule
// check_view_access() has always applied to the request's visitor; it takes
// the person as an argument so a mail prepared for somebody else (a comment
// watcher) is held to that person's access rather than the sender's.
// $person: signed_in, id, role, member (an active membership), guest (chose
// to browse as a guest).
function pg_folder_view_access($folder_id, $person, $always_grant_access_for_registration_and_guest = false)
{
    $signed_in = !empty($person['signed_in']);
    $user_id = isset($person['id']) ? (int) $person['id'] : 0;
    $user_role = isset($person['role']) ? (int) $person['role'] : 3;
    // If the user is logged in and the user is an administrator, designer, or manager,
    // then they have view access to all folders, so just grant access.
    if ($signed_in && ($user_role < 3)) {
        return true;
    }
    // Assume that visitor does not have access until we find out otherwise.
    $access = false;
    // Check if visitor has access differently based on the access control type of the folder.
    switch (get_access_control_type($folder_id)) {
        case 'public':
            $access = true;
            break;
        case 'private':
            $access_check = $signed_in ? pg_folder_private_access($folder_id, $user_id, $user_role) : array('access' => false);
            // If the visitor has private access to this folder, then visitor has access.
            if ($access_check['access'] == true) {
                $access = true;
            }
            break;
        case 'guest':
            // If the visitor should always be granted access for guest access control,
            // or if the visitor has logged in, or if the visitor has selected to be a guest,
            // then the visitor has access.
            if (($always_grant_access_for_registration_and_guest == true) || $signed_in || !empty($person['guest'])) {
                $access = true;
            }
            break;
        case 'registration':
            // If the visitor should always be granted access for registration access control,
            // or if the visitor has logged in, then the visitor has access.
            if (($always_grant_access_for_registration_and_guest == true) || $signed_in) {
                $access = true;
            }
            break;
        case 'membership':
            // If the visitor is logged in and is a member
            // or has edit access, then the visitor has access.
            if ($signed_in && (!empty($person['member']) || (pg_folder_edit_right($folder_id, $user_id, $user_role) == true))) {
                $access = true;
            }
            break;
    }
    return $access;
}

// How many seconds the folder rights read by the request are used. A page asks
// for hundreds of rows within them; a request that waits (an assistant's
// answer, a carrier) or a job that runs for minutes reads again, so a right
// taken away meanwhile is not used on.
const PG_FOLDER_RIGHTS_SECONDS = 2;

// How many users' rights are held at a time.
const PG_FOLDER_RIGHTS_USERS = 100;

// The folder rights this request has read: parents (folder id => id of the
// folder above, null when no folder has the id), whole (parents holds every
// folder), rights (user id => folder id => rights and expiration date), read
// (when the first of them was read) and written (a folder or a right was
// written since).
//
// pg_folder_access_tree() is not used: it keeps its first answer for the whole
// request, also after a folder was moved.
function &pg_folder_rights_kept()
{
    static $kept = array('parents' => array(), 'whole' => false, 'rights' => array(), 'read' => 0, 'written' => false);

    $now = microtime(true);

    // A clock set back counts as time passed.
    if (abs($now - $kept['read']) >= PG_FOLDER_RIGHTS_SECONDS) {
        $kept = array('parents' => array(), 'whole' => false, 'rights' => array(), 'read' => $now, 'written' => false);
    }

    return $kept;
}

// Drops the folder rights read so far when a statement may change them. The
// helpers that run statements call it with each one: a statement that names
// the folder or the aclfolder table, one that takes writes back, and a lock,
// for which another request that changed them may have been waited for. The
// contact group rights (includes/fn/auth.php, not loaded by get_file.php) are
// told of the statement here too.
function pg_folder_rights_drop($query)
{
    if (function_exists('pg_contact_group_rights_drop')) {
        pg_contact_group_rights_drop($query);
    }

    if (preg_match('/^[\s(]*(SELECT|SHOW)\b/i', $query)) {
        if (stripos($query, 'GET_LOCK') === false) {
            return;
        }
    } elseif (!preg_match('/\b(acl)?folder\b|^\s*ROLLBACK\b/i', $query)) {
        return;
    }

    $kept = &pg_folder_rights_kept();
    $kept['parents'] = array();
    $kept['whole'] = false;
    $kept['rights'] = array();
    $kept['written'] = true;
}

// A folder id as the database compares it with folder_id: the number a text
// starts with. A number that is not a whole one is no folder's id (-1); what
// the database answers to it depends on the index it reads.
function pg_folder_rights_id($folder_id)
{
    $number = (float) (string) $folder_id;

    return (($number >= 0) && ($number <= 4294967295) && (floor($number) === $number)) ? (int) $number : -1;
}

// The aclfolder rows of one user: folder id => rights, expiration_date. Two
// rows may exist for one folder; the first one counts.
function pg_folder_rights_of($user_id)
{
    $kept = &pg_folder_rights_kept();
    $user_id = (int) $user_id;

    if (!isset($kept['rights'][$user_id])) {
        $rights = array();

        foreach ((array) db_items("SELECT aclfolder_folder, aclfolder_rights AS rights, expiration_date FROM aclfolder WHERE aclfolder_user = '" . $user_id . "'") as $row) {
            $rights += array((int) $row['aclfolder_folder'] => array('rights' => $row['rights'], 'expiration_date' => $row['expiration_date']));
        }

        if (count($kept['rights']) >= PG_FOLDER_RIGHTS_USERS) {
            $kept['rights'] = array();
        }

        $kept['rights'][$user_id] = $rights;
    }

    return $kept['rights'][$user_id];
}

// The folder above a folder, 0 at the root and for an id no folder has. All
// folders are read at once, but one by one after a write: a request that adds
// folders and asks after each would read them all each time.
function pg_folder_rights_parent($folder_id)
{
    $kept = &pg_folder_rights_kept();

    if (!$kept['whole'] && !$kept['written']) {
        foreach ((array) db_items("SELECT folder_id, folder_parent FROM folder") as $row) {
            $kept['parents'][(int) $row['folder_id']] = (int) $row['folder_parent'];
        }

        $kept['whole'] = true;
    }

    if (!$kept['whole'] && !array_key_exists($folder_id, $kept['parents'])) {
        $kept['parents'][$folder_id] = (int) db_value("SELECT folder_parent FROM folder WHERE folder_id = '" . (int) $folder_id . "'");
    }

    return isset($kept['parents'][$folder_id]) ? $kept['parents'][$folder_id] : 0;
}

// The user's rows on a folder and on every folder above it, the folder's own
// first. A loop in the parents ends the way up where it closes.
function pg_folder_rights_way_up($folder_id, $user_id)
{
    $rights = pg_folder_rights_of($user_id);
    $rows = array();
    $visited = array();
    $current = pg_folder_rights_id($folder_id);

    // A user without a row has none on the way up either.
    while ($rights && !isset($visited[$current])) {
        $visited[$current] = true;

        if (isset($rights[$current])) {
            $rows[] = $rights[$current];

            // Edit rights open the folder: nothing above changes that.
            if ($rights[$current]['rights'] == 2) {
                break;
            }
        }

        $current = pg_folder_rights_parent($current);

        if ($current == 0) {
            break;
        }
    }

    return $rows;
}

// Whether one person may edit what a folder holds.
//
// The walk is the one check_edit_access() has always done: a manager or above
// passes everywhere, anybody else needs rights of 2 on the folder itself or on
// one of its parents. It takes the person as arguments instead of reading the
// session because the panel is no longer the only caller - a device
// notification is prepared for people who are not the one making the request,
// and the answer has to be theirs rather than the sender's.
//
// A Workspace channel's or note's folder is out of reach for whoever may not
// open its files, whatever their rank (pg_folder_hidden()).
function pg_folder_edit_access($folder_id, $user_id, $user_role)
{
    if (!pg_folder_edit_right($folder_id, $user_id, $user_role)) {
        return false;
    }

    if (!function_exists('pg_folder_hidden')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');
    }

    return !pg_folder_hidden($folder_id, array('id' => (int) $user_id));
}

// The rank and the given rights alone, without that question: for the file
// gate, which answers it, and for a restore, which says no more than it does.
function pg_folder_edit_right($folder_id, $user_id, $user_role)
{
    if ($user_role < 3) {
        return true;
    }

    foreach (pg_folder_rights_way_up($folder_id, $user_id) as $row) {
        if ($row['rights'] == 2) {
            return true;
        }
    }

    return false;
}

// Create function in order to check if a visitor has edit access to a folder.
// Answers for whoever is signed in; pg_folder_edit_access() is the same test
// asked about somebody else.
function check_edit_access($folder_id)
{
    if ((USER_LOGGED_IN != true) || !pg_folder_edit_right($folder_id, USER_ID, USER_ROLE)) {
        return false;
    }

    if (!function_exists('pg_folder_hidden')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');
    }

    return !pg_folder_hidden($folder_id);
}

// Create function in order to check if a visitor has access to a private folder.
// This function returns an array with two properties: "access" (set to true
// if the user has access and false if user does not have access) and "expired"
// (set to true if the access has expired and false otherwise).
// Visitors with edit rights to a folder also have private access to that folder.
function check_private_access($folder_id)
{
    // If the visitor is logged in, then continue to check if the visitor has private access.
    if (USER_LOGGED_IN == true) {
        return pg_folder_private_access($folder_id, USER_ID, USER_ROLE);
    }
    return array('access' => false, 'expired' => false);
}

// check_private_access() for one person given by id and role, signed in.
// A row on the folder or on any folder above it opens the folder while it is
// valid; the end date is the last day of access. A row that has ended counts as
// no row, so it never closes what a folder above opens. "expired" is set
// only when nothing gives access and a row on the way up has ended.
// A view right opens nothing while the folder is in the Recycle Bin.
function pg_folder_private_access($folder_id, $user_id, $user_role)
{
    // If the user is a manager or above, then the user has private access.
    if ($user_role < 3) {
        return array('access' => true, 'expired' => false);
    }

    $expired = false;

    foreach (pg_folder_rights_way_up($folder_id, $user_id) as $row) {
        // Edit rights to a folder give private access as well.
        if ($row['rights'] == 2) {
            return array('access' => true, 'expired' => false);
        }

        if (($row['rights'] != 1) || pg_folder_binned($folder_id)) {
            continue;
        }

        // date() below must use the site's timezone. init.php sets it
        // up front; get_file.php never runs init.php and sets it
        // lazily with its own initialize_timezone(), which exists
        // only there.
        if (function_exists('initialize_timezone')) {
            initialize_timezone();
        }

        if (($row['expiration_date'] == '0000-00-00') || ($row['expiration_date'] >= date('Y-m-d'))) {
            return array('access' => true, 'expired' => false);
        }

        $expired = true;
    }

    return array('access' => false, 'expired' => $expired);
}

// Whether an address someone gave (typed into a form, or reported by a
// sign-in provider) is an account's stored address, letter case and the
// spelling of the domain (pg_email_one_spelling()) aside.
// A lookup on user.user_email compares under the column's collation, which
// also folds accents: "jane@şirket.com" finds the account of
// "jane@sirket.com" and the other way round, two different domains, where a
// row still holds the letters. A flow
// that sends a secret to the address, or ties an identity to the account,
// asks this after the lookup and treats any other row as not found. A blank
// address on either side never matches. It lives here because get_file.php,
// which never loads includes/fn/, asks it for a submitted form's submitter.
function pg_email_address_matches($given, $stored)
{
    $given  = is_scalar($given) ? trim((string) $given) : '';
    $stored = is_scalar($stored) ? trim((string) $stored) : '';

    if (($given === '') || ($stored === '')) {
        return false;
    }

    return mb_strtolower(pg_email_one_spelling($given), 'UTF-8') === mb_strtolower(pg_email_one_spelling($stored), 'UTF-8');
}

/**
 * Whether an account's stored e-mail address counts as proven, from its
 * user.user_email_verified_at: 0 the address was not proven, 1 the account
 * existed before the column did, a later value the time it was proven. Pure.
 *
 * @param mixed $verified_at null when the column is not there yet: every
 *                           address counts until the upgrade adds it
 * @return bool
 */
function pg_email_verified_at_counts($verified_at)
{
    return ($verified_at === null) || ((int) $verified_at > 0);
}

/**
 * The account's e-mail address when it is proven, else ''. A record that
 * names an address (a submitted form's contact e-mail, a watcher added by
 * address) gives its rights to an account only through this value: ''
 * matches nothing in pg_email_address_matches(), pg_viewer_email_match_sql()
 * and a query that asks for email_address != ''. Asked once per account and
 * request. It lives here because get_file.php never loads includes/fn/.
 *
 * @param mixed $user_id       the signed-in account
 * @param mixed $email_address its stored address
 * @return string
 */
function pg_proven_email_address($user_id, $email_address)
{
    static $proven = array();

    $user_id = is_scalar($user_id) ? (int) $user_id : 0;
    $email_address = is_scalar($email_address) ? trim((string) $email_address) : '';

    if (($user_id <= 0) || ($email_address === '')) {
        return '';
    }

    if (!isset($proven[$user_id])) {
        $verified_at = pg_auth_column_exists('user', 'user_email_verified_at')
            ? (int) db_value("SELECT user_email_verified_at FROM user WHERE user_id = '" . $user_id . "'")
            : null;
        $proven[$user_id] = pg_email_verified_at_counts($verified_at);
    }

    return $proven[$user_id] ? $email_address : '';
}

/**
 * The AES-256-GCM key a value is sealed with, derived from the site's key so
 * it is never the same bytes as any other use of ENCRYPTION_KEY. The label
 * is the one the payment gateway secrets were first sealed under, so every
 * "pgenc2:" value written since opens with it.
 *
 * @param string $key
 * @return string 32 raw bytes
 */
function pg_sealed_value_key($key)
{
    return hash_hmac('sha256', 'pinegrap-gateway-secret-v2', (string) $key, true);
}

/**
 * $plain sealed with $key in the authenticated form: "pgenc2:" + base64 of a
 * 12-byte IV, the 16-byte GCM tag and the ciphertext. The tag makes a wrong
 * key or a changed byte fail on opening instead of giving other bytes. Here
 * rather than in includes/fn/ because get_file.php opens values too and never
 * loads functions.php.
 *
 * @param string $plain
 * @param string $key
 * @return string '' without a key, without OpenSSL or when sealing fails
 */
function pg_sealed_value_seal($plain, $key)
{
    if (((string) $key === '') || !function_exists('openssl_encrypt') || !function_exists('random_bytes')) {
        return '';
    }

    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt((string) $plain, 'aes-256-gcm', pg_sealed_value_key($key), OPENSSL_RAW_DATA, $iv, $tag, '', 16);

    if (($cipher === false) || (strlen($tag) !== 16)) {
        return '';
    }

    return 'pgenc2:' . base64_encode($iv . $tag . $cipher);
}

/**
 * Whether a stored value is in the authenticated form pg_sealed_value_seal()
 * writes.
 *
 * @param string $stored
 * @return bool
 */
function pg_sealed_value_is_sealed($stored)
{
    return strpos((string) $stored, 'pgenc2:') === 0;
}

/**
 * What pg_sealed_value_seal() sealed, opened with $key and its tag checked.
 *
 * @param string $stored
 * @param string $key
 * @return string|null null when the value is not in that form, the key is
 *                     wrong or a byte was changed
 */
function pg_sealed_value_open($stored, $key)
{
    $stored = (string) $stored;

    if (!pg_sealed_value_is_sealed($stored) || ((string) $key === '') || !function_exists('openssl_decrypt')) {
        return null;
    }

    $raw = base64_decode(substr($stored, 7), true);

    if (($raw === false) || (strlen($raw) < 28)) {
        return null;
    }

    $plain = openssl_decrypt((string) substr($raw, 28), 'aes-256-gcm', pg_sealed_value_key($key), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));

    return ($plain === false) ? null : $plain;
}

/**
 * Decrypt API/Secret keys stored in DB. Here rather than in
 * includes/fn/auth.php because get_file.php unseals the object store's secret
 * to sign a file's address, and it never loads functions.php.
 *
 * @param string      $key_base64 the first part encrypt_string_with_iv() gave:
 *                                'pgenc2', a whole "pgenc2:" value, or an
 *                                older value's ciphertext
 * @param string      $iv_base64  the second part: the rest of the value,
 *                                '' beside a whole value, or the older IV
 * @param string|null $key        the key to open with; null is ENCRYPTION_KEY
 * @return string '' when it does not open
 */
function decode_ssl_keys($key_base64, $iv_base64, $key = null)
{
    $decrypted = pg_ssl_keys_open($key_base64, $iv_base64, $key);
    return ($decrypted !== null) ? $decrypted : '';
}

/**
 * What decode_ssl_keys() opens, with null instead of '' when the value does
 * not open, so a caller can tell a failure from an empty plaintext. A value
 * in the authenticated form ("pgenc2:") fails on a wrong key or a changed
 * byte. An older value (AES-256-CBC, "<ciphertext>:<iv>") has no MAC: a
 * wrong key passes its padding check about once in 256 tries and gives
 * garbage instead of null.
 *
 * @param string      $key_base64
 * @param string      $iv_base64
 * @param string|null $key null is ENCRYPTION_KEY
 * @return string|null
 */
function pg_ssl_keys_open($key_base64, $iv_base64, $key = null)
{
    if ($key === null) {
        $key = defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '';
    }
    // The authenticated form: stored whole as "pgenc2:<base64>", which a
    // caller splitting at the first colon hands over as 'pgenc2' and the
    // rest; a value kept beside an IV column of its own comes whole with an
    // empty IV.
    if ((string) $key_base64 === 'pgenc2')
        return pg_sealed_value_open('pgenc2:' . $iv_base64, $key);
    if (pg_sealed_value_is_sealed($key_base64))
        return ((string) $iv_base64 === '') ? pg_sealed_value_open($key_base64, $key) : null;
    if (((string) $key === '') || !function_exists('openssl_decrypt'))
        return null;
    $crypto_method = 'aes-256-cbc';
    $crypto_key = substr(hash('sha256', (string) $key, true), 0, 32);
    $cipher = base64_decode((string) $key_base64);
    $iv = base64_decode((string) $iv_base64);
    if ($cipher === false || $iv === false || strlen($iv) !== 16)
        return null;
    $decrypted = openssl_decrypt($cipher, $crypto_method, $crypto_key, OPENSSL_RAW_DATA, $iv);
    return ($decrypted !== false) ? $decrypted : null;
}

/**
 * Whether a person may open a file a chat message carries: a side (initiator
 * or target) of a conversation carrying it, or a role-0 administrator. In a
 * site chat the initiator is the visitor: the member's account, or, while no
 * account has it, the session it was started in. A chat may carry personal
 * data, so the folder's own permission does not decide.
 *
 * @param int   $user_id         0 when nobody is signed in
 * @param int   $role            the user's role
 * @param array $conversations   rows with id, channel, initiator_user_id and target_user_id
 * @param int   $session_chat_id the site chat this session started, 0 for none
 * @return bool
 */
function pg_chat_attachment_access_verdict($user_id, $role, $conversations, $session_chat_id = 0)
{
    $user_id = (int) $user_id;
    $session_chat_id = (int) $session_chat_id;

    if (($user_id > 0) && ((int) $role === 0)) {
        return true;
    }

    foreach ((array) $conversations as $conversation) {
        if (($session_chat_id > 0)
            && ((int) ($conversation['id'] ?? 0) === $session_chat_id)
            && (($conversation['channel'] ?? '') === 'site')
            && ((int) $conversation['initiator_user_id'] === 0)) {
            return true;
        }

        if ($user_id <= 0) {
            continue;
        }

        if (((int) $conversation['initiator_user_id'] === $user_id) || ((int) $conversation['target_user_id'] === $user_id)) {
            return true;
        }
    }

    return false;
}

/**
 * The files an image editor request names, the ones pg_image_editor_api()
 * opens, saves over or copies: file_id, to and target as ids, file_name as
 * a stored name. Anything but one positive number or one non-empty string
 * names nothing. Pure.
 *
 * @param array|null $request the decoded JSON body
 * @return array ['ids' => int[], 'names' => string[]]
 */
function pg_image_editor_request_files($request)
{
    $files = array('ids' => array(), 'names' => array());

    if (!is_array($request)) {
        return $files;
    }

    foreach (array('file_id', 'to', 'target') as $key) {
        $id = (isset($request[$key]) && is_scalar($request[$key])) ? (int) $request[$key] : 0;

        if (($id > 0) && !in_array($id, $files['ids'], true)) {
            $files['ids'][] = $id;
        }
    }

    if (isset($request['file_name']) && is_string($request['file_name']) && ($request['file_name'] !== '')) {
        $files['names'][] = $request['file_name'];
    }

    return $files;
}
