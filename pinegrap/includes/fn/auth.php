<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: Sign-in, passwords, remember-me tokens and device limits, CAPTCHA, login throttling, the upgrade bridge, and the validate_*_access() gates.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}
/**
 * Google's mark as inline SVG at the requested pixel size. One copy for every
 * place it appears (the sign-in button, the account notice), because these
 * paths are a brand asset and must not drift between copies.
 */
function pg_google_logo_svg($size = 18)
{
    $size = (int) $size;
    if ($size <= 0) {
        $size = 18;
    }

    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 18 18" aria-hidden="true">'
        . '<path fill="#4285F4" d="M17.64 9.2c0-.64-.06-1.25-.16-1.84H9v3.48h4.84a4.14 4.14 0 0 1-1.8 2.72v2.26h2.92c1.71-1.57 2.68-3.89 2.68-6.62z"/>'
        . '<path fill="#34A853" d="M9 18c2.43 0 4.47-.8 5.96-2.18l-2.92-2.26c-.81.54-1.85.86-3.04.86-2.34 0-4.32-1.58-5.03-3.7H.96v2.33A9 9 0 0 0 9 18z"/>'
        . '<path fill="#FBBC05" d="M3.97 10.72a5.4 5.4 0 0 1 0-3.44V4.95H.96a9 9 0 0 0 0 8.1l3.01-2.33z"/>'
        . '<path fill="#EA4335" d="M9 3.58c1.32 0 2.51.46 3.44 1.35l2.58-2.58C13.46.9 11.43 0 9 0A9 9 0 0 0 .96 4.95L3.97 7.3C4.67 5.17 6.66 3.58 9 3.58z"/>'
        . '</svg>';
}

/**
 * A compact "this account signs in with Google" line for the my-account
 * screens: the mark, a short label, and - while the account still has no
 * password of its own (algo 3) - a link to the change-password screen, which
 * renders in set-a-password mode for exactly this case. Returns '' when the
 * account has no Google connection, so a layout can print it unconditionally.
 */
function pg_google_account_notice()
{
    $user_id = (int) ($_SESSION['sessionuserid'] ?? 0);
    if ($user_id <= 0) {
        return '';
    }

    $identities = function_exists('pg_signin_identities') ? pg_signin_identities($user_id) : array();

    if (!isset($identities['google'])) {
        return '';
    }

    $row = db_item("SELECT user_password_algo AS algo FROM user WHERE user_id = '" . $user_id . "'");

    $output =
        '<span class="pg-google-account" style="display:inline-flex;align-items:center;gap:6px;flex-wrap:wrap">'
        . pg_google_logo_svg(16)
        . '<span>' . h(lang('Connected with Google')) . '</span>';

    // No password of its own yet: point at the screen that sets the first one.
    if (((int) ($row['algo'] ?? 0)) === 3) {
        $notice_change_password_url = get_page_type_url('change password');
        $output .= '<span>&middot;</span><span>' . h(lang('No password set')) . '</span>';

        if ($notice_change_password_url) {
            $output .= '<a href="' . h($notice_change_password_url) . '">' . h(lang('Set a password')) . '</a>';
        }
    }

    return $output . '</span>';
}

/**
 * Lifetime of the "remember me" login cookies, in seconds.
 *
 * These cookies carry a credential, not a preference: the stored value is the
 * password hash that the login query matches on, so whoever holds the pair is
 * signed in until the password itself changes. They used to be written with a
 * ten year expiry, which meant a copy taken off a shared or lost machine
 * outlived the machine.
 *
 * The constant is read defensively so an install that has not added it to
 * data/config.php keeps the default, and it is clamped so that a typo cannot
 * bring the ten year expiry back by accident.
 */
function pg_remember_me_lifetime()
{
    $days = 30;

    if (defined('REMEMBER_ME_DAYS') && ((int) REMEMBER_ME_DAYS > 0)) {
        $days = min((int) REMEMBER_ME_DAYS, 365);
    }

    return $days * 86400;
}

// ============================================================================
// Password storage and session tokens (2026.4.4).
// Full rationale: docs/_plan_parola_oturum_google.md.
//
// These are the pure building blocks: hashing, verify-and-upgrade, batch
// wrapping, and the auth_tokens store. Nothing here reads a session or a
// cookie; the sign-in flows and initialize_user() call in. Kept together so
// the whole authentication core is one block.
// ============================================================================

// The one place a new password hash is produced. PASSWORD_DEFAULT (bcrypt
// today) rather than a pinned Argon2: a bcrypt hash verifies on every PHP 5.5+
// build a backup might be restored onto, which Argon2 does not.
function pg_password_hash($password)
{
    return password_hash((string) $password, PASSWORD_DEFAULT);
}

// Store the modern hash for a user and stamp the column as algo 2.
function pg_password_store($user_id, $password)
{
    $hash = pg_password_hash($password);

    db("UPDATE user
        SET user_password = '" . escape($hash) . "', user_password_algo = 2
        WHERE user_id = '" . (int) $user_id . "'");

    return $hash;
}

// The password fragments for an INSERT INTO user that a screen builds by hand
// (add_user.php, import_users.php): the quoted user_password value and, when
// the column exists, the user_password_algo column and value with trailing
// commas, ready to drop into the column and value lists. The hash is the same
// modern shape validate_login() writes on a successful sign-in (algo 2). On a
// schema that predates the algo column (the upgrade has not run yet) the
// legacy MD5 is written instead, because a modern hash under algo 0 would
// never verify; the batch job and the first sign-in upgrade it later.
function pg_password_insert_fragments($password)
{
    if (pg_user_has_password_algo()) {
        return array(
            'password'    => "'" . escape(pg_password_hash($password)) . "'",
            'algo_column' => 'user_password_algo,',
            'algo_value'  => '2,',
        );
    }

    return array(
        'password'    => "'" . md5((string) $password) . "'",
        'algo_column' => '',
        'algo_value'  => '',
    );
}

// The one place a customer-facing (role 3) member account row is written, so a
// modern password hash is set from the start (no transient MD5) and a caller
// cannot forget the algo stamp. Each caller keeps its own surrounding flow -
// contact groups, remember-me, the confirmation e-mail, the redirect - and hands
// the finished account here. Google sign-up (Faz 6) calls this with no password
// and a provider id instead of being a seventh INSERT INTO user.
//
//   $data keys: email, username (both required; the caller uniquifies username),
//   password (optional plaintext -> modern hash, algo 2; omit/empty for an
//   external provider-only account -> stored empty, algo 3), contact_id, home
//   (start page id), password_hint, role (default '3'), google_id, disabled_at (a
//   timestamp: the account starts disabled). Returns the
//   new user_id.
function create_member_user($data)
{
    $email    = isset($data['email'])    ? pg_email_one_spelling($data['email']) : '';
    $username = isset($data['username']) ? pg_email_one_spelling($data['username']) : '';
    $role     = (isset($data['role']) && ($data['role'] !== '')) ? (string) $data['role'] : '3';

    // A supplied password is stored as a modern hash (algo 2). No password means
    // an external account (e.g. Google) that can never be signed into with a
    // password: stored empty and marked algo 3, which pg_password_verify rejects.
    if (isset($data['password']) && ($data['password'] !== '')) {
        $password_value = pg_password_hash((string) $data['password']);
        $password_algo  = 2;
    } else {
        $password_value = '';
        $password_algo  = 3;
    }

    // Required columns, always written (this column order is self-contained, so
    // it need not match the table or the old per-site INSERTs).
    $columns = array('user_username', 'user_email', 'user_role', 'user_password', 'user_password_algo');
    $values  = array(
        "'" . escape($username) . "'",
        "'" . escape($email) . "'",
        "'" . escape($role) . "'",
        "'" . escape($password_value) . "'",
        (int) $password_algo,
    );

    // Optional columns, written only when the caller opts in, so each site keeps
    // the exact column set it had. password_hint is written whenever the key is
    // present (even empty), matching membership/registration which always set it.
    if (isset($data['contact_id']) && ($data['contact_id'] !== '')) {
        $columns[] = 'user_contact';
        $values[]  = "'" . escape($data['contact_id']) . "'";
    }
    if (isset($data['home']) && ($data['home'] !== '')) {
        $columns[] = 'user_home';
        $values[]  = "'" . escape($data['home']) . "'";
    }
    if (isset($data['password_hint'])) {
        $columns[] = 'user_password_hint';
        $values[]  = "'" . escape($data['password_hint']) . "'";
    }
    if (isset($data['google_id']) && ($data['google_id'] !== '')) {
        $columns[] = 'user_google_id';
        $values[]  = "'" . escape($data['google_id']) . "'";
    }

    // A brand new account's password is as old as the account, so the stamp is
    // the creation time. Skipped on a schema that predates the column.
    if (pg_user_has_password_changed_at()) {
        $columns[] = 'user_password_changed_at';
        $values[]  = 'UNIX_TIMESTAMP()';
    }

    // An account made disabled (an imported author) carries the moment it was
    // disabled; everything else starts enabled with the column's default.
    if (!empty($data['disabled_at']) && pg_user_has_disabled_at()) {
        $columns[] = 'user_disabled_at';
        $values[]  = (int) $data['disabled_at'];
    }

    // Creation time last, as the old INSERTs had it.
    $columns[] = 'user_timestamp';
    $values[]  = 'UNIX_TIMESTAMP()';

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_number.php');

    $new_user_id = pg_user_insert(implode(', ', $columns), implode(', ', $values));

    pg_user_created_stamp($new_user_id);

    return $new_user_id;
}

// When did this account come into being?
//
// user_timestamp is rewritten every time an account is saved, so it answers
// "last touched", not "signed up". user_created is written once, by whichever
// screen creates the account, and offers that ask for a new customer read it.
// Sites that have not run the upgrade have no such column yet, so the write is
// skipped rather than failing the sign-up it belongs to.
function pg_user_created_stamp($user_id)
{
    if (!$user_id || !pg_schema_has('user', 'user_created')) {
        return;
    }
    db("UPDATE user SET user_created = UNIX_TIMESTAMP() WHERE (user_id = '" . e($user_id) . "') AND (user_created = '0')");
}

// Read the claims (payload) of a JWT without verifying its signature. This is
// only safe on an id_token fetched directly from a provider's TLS token
// endpoint, authenticated with the client secret (includes/fn/signin.php) -
// never on a token received from a browser. Returns the claims array, or null if the token is
// malformed.
function pg_google_jwt_payload($jwt)
{
    $parts = explode('.', (string) $jwt);
    if (count($parts) !== 3) {
        return null;
    }

    // base64url -> base64, then pad to a multiple of four.
    $payload = strtr($parts[1], '-_', '+/');
    $pad = strlen($payload) % 4;
    if ($pad) {
        $payload .= str_repeat('=', 4 - $pad);
    }

    $json = base64_decode($payload, true);
    if ($json === false) {
        return null;
    }

    $claims = json_decode($json, true);
    return is_array($claims) ? $claims : null;
}

// Whether a sign-in with Google, Microsoft or Apple may open an account here
// at all (signin.php asks before honouring the screen's own flag).
function pg_google_signup_allowed()
{
    // Self-registration is not a setting in this product: a site expresses it
    // by publishing (or not publishing) an entrance page. A site that wants
    // sign-in only removes those pages - and then Google must not quietly
    // create accounts behind its back either. A designed page carrying the
    // registration or membership widget is an entrance page too. A page in
    // the Recycle Bin keeps its page_type and is not one.
    if ((pg_page_type_live_row('registration entrance') !== null)
        || (pg_page_type_live_row('membership entrance') !== null)) {
        return true;
    }
    return function_exists('pg_member_widget_published')
        && (pg_member_widget_published('registration') || pg_member_widget_published('membership'));
}

// The address the "Sign in with Google" button points at, or '' when the
// feature is off. Split from the button so a designed page can put its own
// element on the same address (the visual designer binds a link's href to
// it) without a second copy of the URL rules.
//
// $signup is what this screen may do with a Google identity nobody here
// matches: 'create' opens a member account (registration), 'membership'
// hands it to the membership form, 'none' signs in only (the staff login);
// booleans keep working for older call sites. The flag travels in the URL,
// so signin.php pairs it with pg_google_signup_allowed() rather than
// trusting it on its own.
function pg_google_signin_url($send_to = '', $signup = 'create')
{
    return function_exists('pg_signin_url') ? pg_signin_url('google', $send_to, $signup) : '';
}

// The Google button alone, for custom layouts written before the other
// providers: the same button pg_signin_buttons() prints among the others.
function pg_google_signin_button($send_to = '', $signup = 'create')
{
    return function_exists('pg_signin_button') ? pg_signin_button('google', $send_to, $signup) : '';
}

/**
 * Marks the fields of a member's form whose text is longer than its column
 * (user and contacts: names 50 characters, addresses, usernames and password
 * hints 100). The session is not strict, so a longer text would be cut
 * without an error: an address cut that way is another address, which the
 * person cannot sign in with and no mail reaches. A field that is absent or
 * already carries an error is left as it is.
 *
 * @param liveform $form
 * @param array    $fields field names of the form, by what they hold:
 *                         first_name, last_name, username, email, password_hint
 */
function pg_member_text_lengths($form, $fields)
{
    $columns = array(
        'first_name'    => array(50, lang('First Name')),
        'last_name'     => array(50, lang('Last Name')),
        'username'      => array(100, lang('Username')),
        'email'         => array(100, lang('Email')),
        'password_hint' => array(100, lang('Password Hint')),
    );

    foreach ($fields as $kind => $name) {
        list($limit, $label) = $columns[$kind];

        if (($form->check_field_error($name) == false) && pg_name_too_long($form->get_field_value($name), $limit)) {
            $form->mark_error($name, lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array($label, $limit))));
        }
    }
}

// Whether the address typed a second time on a sign-up form (email_verify,
// or email_address_verify on the membership entrance's own screen) agrees
// with the first. The second copy is optional - the software's own forms ask
// for the address once (WCAG 2.2 3.3.7, redundant entry) - so none, or one
// left empty, passes; one that was typed in has to be the same address, so a
// layout that keeps the field still catches a typo. Both values come trimmed
// from liveform::add_fields_to_session().
function pg_member_email_repeat_ok($email, $repeat)
{
    if (($repeat === null) || ($repeat === '')) {
        return true;
    }

    if (!is_scalar($repeat) || !is_scalar($email)) {
        return false;
    }

    return (pg_email_one_spelling($repeat) === pg_email_one_spelling($email));
}

// Whether a member widget's tree (the decoded shared_components.tree_json)
// asks the marketing question: it has a control named opt_in (opt_in_sms for
// the SMS question), the names pg_member_register() and pg_member_activate()
// read the answers from. A hidden input of that name is not a question the
// visitor saw, and a control bound to the opt_in column under another name
// is never read.
function pg_member_tree_asks_opt_in(array $tree, $name = 'opt_in')
{
    if (!function_exists('_pg_member_controls')) {
        return false;
    }

    foreach (_pg_member_controls($tree) as $control) {
        if (($control['name'] === (string) $name) && ($control['type'] !== 'hidden')) {
            return true;
        }
    }

    return false;
}

// Whether a member widget's tree asks for the mobile number: a visible
// control bound to the contact's mobile_phone column. Without one the SMS
// box has no number to stand for and is not drawn.
function pg_member_tree_asks_mobile(array $tree)
{
    if (!function_exists('_pg_member_controls')) {
        return false;
    }

    foreach (_pg_member_controls($tree) as $control) {
        if (($control['contact_field'] === 'mobile_phone') && ($control['type'] !== 'hidden')) {
            return true;
        }
    }

    return false;
}

// Whether the member widget a sign-up was posted from showed the marketing
// question, read from the widget's own tree the way
// pg_member_widget_register_opts() reads it. $type is the widget type the
// entrance serves ('registration' or 'membership'); an id that names no
// widget of that type answers false, as nothing shows the question was on
// the screen. $name 'opt_in_sms' asks for the SMS question, which the widget
// draws only while SMS is on and it asks for the mobile number.
function pg_member_widget_asks_opt_in($widget_id, $type = 'registration', $name = 'opt_in')
{
    $widget_id = (int) $widget_id;
    if ($widget_id <= 0) {
        return false;
    }

    $row = db_item("SELECT tree_json, system_region_config FROM shared_components WHERE id = '" . $widget_id . "' LIMIT 1");
    if (empty($row)) {
        return false;
    }
    $cfg = json_decode((string) $row['system_region_config'], true);
    if (!is_array($cfg) || !isset($cfg['regionType']) || ($cfg['regionType'] !== (string) $type)) {
        return false;
    }
    $tree = json_decode((string) $row['tree_json'], true);

    if (!is_array($tree) || !pg_member_tree_asks_opt_in($tree, $name)) {
        return false;
    }

    return ($name !== 'opt_in_sms') || pg_consent_sms_offered(pg_member_tree_asks_mobile($tree));
}

// The settings (system_region_config) of the widget a form was posted from,
// when $widget_id names a widget of $type ('registration', 'membership',
// 'affiliate_sign_up_form'); null for any other id, so a post cannot borrow
// another widget's settings.
function pg_member_widget_cfg($widget_id, $type)
{
    $widget_id = is_scalar($widget_id) ? (int) $widget_id : 0;
    if ($widget_id <= 0) {
        return null;
    }

    $config = db_value("SELECT system_region_config FROM shared_components WHERE id = '" . $widget_id . "' LIMIT 1");
    $cfg = json_decode((string) $config, true);

    return (is_array($cfg) && isset($cfg['regionType']) && ($cfg['regionType'] === (string) $type)) ? $cfg : null;
}

// The notice a designed sign-up page shows when the visitor stays on it (no
// next page): the widget's confirmation_message, plain text with its line
// breaks kept, else $default (a translated sentence, already markup).
function pg_member_confirmation_notice($cfg, $default)
{
    $message = (is_array($cfg) && isset($cfg['confirmation_message']) && is_string($cfg['confirmation_message']))
        ? trim(str_replace("\r\n", "\n", $cfg['confirmation_message'])) : '';

    return ($message !== '') ? nl2br(h($message), false) : (string) $default;
}

// The marketing answers a sign-up records: the e-mail one when the screen
// asked it, the SMS one when it asked it and the contact has a mobile
// number after the save (pg_consent_sms_answers()).
function pg_member_consent_answers($form, array $opts, $opt_in, $contact_id)
{
    $answers = array();

    if (!empty($opts['opt_in_asked'])) {
        $answers['email:marketing'] = ($opt_in === '1');
    }

    if (!empty($opts['sms_opt_in_asked'])) {
        $answers += pg_consent_sms_answers(true,
            pg_consent_sms_contact_known($contact_id),
            $form->get_field_value('opt_in_sms'));
    }

    return $answers;
}

// Register a member from the 'register' liveform: the validation and the
// writes the registration entrance has always done, in one place, so the
// legacy screen and a designed page (the registration widget) run the same
// rules. The caller has already run validate_token_field(), require_cookies()
// and check_banned_ip_addresses(), and has put the POST on the form with
// add_fields_to_session(); it also decides where the visitor goes next.
//
// $opts:
//   contact_fields    column => value pairs written to the new contact row on
//                     top of the core columns (the widget's contact-bound
//                     controls; the caller resolved the columns, never the
//                     visitor).
//   contact_group_id  group the contact joins; the site setting when absent.
//   opt_in_asked      true when the screen that posted showed the marketing
//                     question; only then is the answer written to the new
//                     contact, and to the others with this address once it
//                     is proven, and recorded in consent_log. Without it the
//                     new contact starts at 0 (pg_contact_opt_in_columns()).
//   sms_opt_in_asked  the same for the SMS question (opt_in_sms); recorded
//                     only when the contact has a mobile number after the
//                     save.
//   kvkk_consent      true when the visitor ticked the store's explicit KVKK
//                     consent box (pg_legal_kvkk_consent_given()); recorded
//                     in consent_log as a granted contract:kvkk answer.
//   without_browser   true for a caller that is no browser (the storefront
//                     API): the same checks and writes, but no CAPTCHA is
//                     asked, no session is opened, no cookie written, and
//                     the caller sends the staff notice.
//
// Field names are the entrance screen's: first_name, last_name, username,
// email, email_verify, password, password_verify, password_hint, opt_in,
// register_remember_me (remember_me is accepted too), and the CAPTCHA fields.
// A form that never asked for a username gets one derived from the address;
// email_verify is optional (pg_member_email_repeat_ok()).
//
// Returns array('ok' => bool, 'user_id' => int, 'contact_id' => int,
// 'taken' => ''). When ok is false the errors are on the form and nothing
// was written; taken then names the field, email or username, another
// account already has. sent, with ok false: the site does not say whether an
// address has an account (pg_email_confirmation_on()); the one sentence about
// the e-mail is on the form and the rest follows its link. $opts then carries
// send_to, return_to and widget_id too: where the page the form stood on leads.
function pg_member_register($form, $opts = array())
{
    if (!is_array($opts)) $opts = array();
    $out = array('ok' => false, 'user_id' => 0, 'contact_id' => 0, 'taken' => '');

    // Each of these fields holds one value. One posted as a list (email[]=)
    // counts as not given: the string casts below turned it into "Array",
    // with a warning, and stored that as the member's name or password.
    pg_liveform_single_values($form, array('first_name', 'last_name', 'username', 'email', 'email_verify',
        'password', 'password_verify', 'password_hint', 'opt_in', 'opt_in_sms', 'register_remember_me', 'remember_me'));
    pg_liveform_email_spelling($form, array('email', 'username'));

    $has_username = $form->field_in_session('username');

    // While the site does not say whether an address has an account, the form
    // reads the same for every address and the account opens from the page
    // behind the link of an e-mail.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_confirmation.php');
    $after_link = pg_email_confirmation_on();

    $form->validate_required_field('first_name', lang('First Name is required.'));
    $form->validate_required_field('last_name', lang('Last Name is required.'));
    if ($has_username) {
        $form->validate_required_field('username', lang('Username is required.'));
    }
    $form->validate_required_field('email', lang('Email is required.'));
    if ($after_link) {
        // The password is chosen after the link; one a site's own layout or
        // an application still sends is not read.
        foreach (array('password', 'password_verify', 'password_hint') as $field) {
            $form->assign_field_value($field, '');
        }
    } else {
        $form->validate_required_field('password', lang('New Password is required.'));
        $form->validate_required_field('password_verify', lang('Please type new password again.'));
    }

    pg_member_text_lengths($form, array('first_name' => 'first_name', 'last_name' => 'last_name',
        'username' => 'username', 'email' => 'email', 'password_hint' => 'password_hint'));

    $email = (string) $form->get_field_value('email');

    // Username: an address, taken by an account, or already someone's address.
    if ($has_username && ($form->check_field_error('username') == false) && !pg_member_username_free($form, $taken) && $taken) {
        $out['taken'] = 'username';
    }

    // Email: a second copy, when one was typed, agrees; the address is valid,
    // not blocked, not in use.
    if (($form->check_field_error('email') == false)
        && !pg_member_email_repeat_ok($email, $form->get_field_value('email_verify'))) {
        $form->mark_error('email', lang('The two email addresses you entered did not match.'));
        $form->mark_error('email_verify');
    }
    if (($form->check_field_error('email') == false) && (validate_email_address($email) == false)) {
        $form->mark_error('email', lang('The email address you entered is invalid.'));
        $form->mark_error('email_verify');
    }
    if (($form->check_field_error('email') == false) && pg_email_blocked($email)) {
        $form->mark_error('email', lang('This email address cannot be used on this site.'));
    }
    if (!$after_link && ($form->check_field_error('email') == false)) {
        if (db_value(
            "SELECT COUNT(*) FROM user
            WHERE (" . pg_email_address_sql('user_email', $email) . ") OR (" . pg_email_address_sql('user_username', $email) . ")") > 0) {
            $form->mark_error('email', lang('The email address you entered is already in use. Please enter a different email address.'));
            $form->mark_error('email_verify');
            $out['taken'] = 'email';
        }
    }

    // Password: the two copies agree, strong when the site asks, not in the hint.
    $password = (string) $form->get_field_value('password');
    if (($form->check_field_error('password') == false) && ($form->check_field_error('password_verify') == false)) {
        if ($password != $form->get_field_value('password_verify')) {
            $form->mark_error('password', lang('The two passwords you entered did not match.'));
            $form->mark_error('password_verify');
            $form->assign_field_value('password', '');
            $form->assign_field_value('password_verify', '');
        }
    }
    $password_refusal = (!$after_link && ($form->check_field_error('password') == false) && ($form->check_field_error('password_verify') == false))
        ? pg_password_refusal($password, (STRONG_PASSWORD == true), lang('The password you entered does not meet the requirements. Please enter a different password.'))
        : '';
    if ($password_refusal !== '') {
        $form->mark_error('password', $password_refusal);
        $form->mark_error('password_verify');
        $form->assign_field_value('password', '');
        $form->assign_field_value('password_verify', '');
    }
    $password_hint = (string) $form->get_field_value('password_hint');
    if (($password_hint != '') && ($password != '')) {
        if (
            ($password_hint == $password)
            || (mb_strpos(mb_strtolower($password_hint), mb_strtolower($password)) !== false)
        ) {
            $form->mark_error('password_hint', lang('Your password hint cannot contain your password.'));
            $form->assign_field_value('password_hint', '');
        }
    }

    if ((CAPTCHA == TRUE) && empty($opts['without_browser'])) {
        validate_captcha_answer($form);
    }

    if ($form->check_form_errors()) {
        return $out;
    }

    return ($after_link ? pg_sign_up_request($form, $opts, $email) : pg_member_register_write($form, $opts, $email)) + $out;
}

// The field another sign-up took since the form was checked, 'email' or
// 'username', with its message on the form; '' when both are free. Asked
// inside the lock of pg_member_register_write().
function pg_member_sign_up_taken($form, $email, $has_username)
{
    if ($has_username && !pg_member_username_free($form)) {
        return 'username';
    }

    if (pg_link_request_address_known($email)) {
        $form->mark_error('email', lang('The email address you entered is already in use. Please enter a different email address.'));
        $form->mark_error('email_verify');

        return 'email';
    }

    return '';
}

// The writes of a sign-up whose form is checked: the contact, the account,
// the answers, the sign-in and the staff mail. Reads first_name, last_name,
// username, password, password_hint, opt_in, opt_in_sms and remember_me from
// $form. $opts: pg_member_register()'s, and from the page behind the link of
// the e-mail email_proven, answered_at (when the form was sent),
// answered_before (its consent answers) and changed_at_link (whether
// something entered on it was changed since).
function pg_member_register_write($form, array $opts, $email)
{
    $out = array('ok' => false, 'user_id' => 0, 'contact_id' => 0);
    $has_username = ((string) $form->get_field_value('username') !== '');

    // One sign-up at a time from here to the account's row: two at one moment
    // both passed the form's checks and opened two accounts for one address.
    // GET_LOCK names belong to the whole database server.
    $lock = "CONCAT('pg_sign_up_', MD5(DATABASE()))";
    db_value("SELECT GET_LOCK(" . $lock . ", 10)");
    $taken = pg_member_sign_up_taken($form, $email, $has_username);

    if ($taken !== '') {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");

        return array('taken' => $taken) + $out;
    }

    // Read after validation: the checks may have blanked fields.
    $password      = (string) $form->get_field_value('password');
    $password_hint = (string) $form->get_field_value('password_hint');
    $opt_in        = ($form->get('opt_in') ? '1' : '0');
    $username      = $has_username
        ? (string) $form->get_field_value('username')
        : get_unique_username((string) strtok($email, '@'));

    // The contact first: the core columns, then whatever the caller mapped.
    // Column names come from the caller (the widget's tree), never from the
    // visitor, and are checked against the address book's own field list.
    // The new contact takes the box's answer where it was asked and starts
    // at 0 where it was not. A yes for an address that refused waits until
    // the address is proven.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_answers_unproven.php');
    $proven = !empty($opts['email_proven']);
    $opt_in_written = pg_email_unproven_opt_in(!empty($opts['opt_in_asked']), true, $opt_in, $email, $proven ? false : null);
    $columns = array(
        'first_name'    => (string) $form->get_field_value('first_name'),
        'last_name'     => (string) $form->get_field_value('last_name'),
        'email_address' => $email,
    ) + $opt_in_written['columns'];
    if (!empty($opts['contact_fields']) && is_array($opts['contact_fields'])) {
        $allowed = function_exists('pg_cf_contact_fields') ? pg_cf_contact_fields() : array();
        foreach ($opts['contact_fields'] as $column => $value) {
            $column = (string) $column;
            if ($column === '' || $column === 'image' || !isset($allowed[$column])) continue;
            if (isset($columns[$column])) continue;
            if (is_array($value)) $value = implode(', ', array_map('strval', $value));
            $columns[$column] = (string) $value;
        }
    }
    $contact_set = '';
    foreach ($columns as $column => $value) {
        $contact_set .= $column . " = '" . escape($value) . "', ";
    }
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number.php');
    $contact_id = pg_contact_insert($contact_set . 'timestamp = UNIX_TIMESTAMP()');

    // The other contacts that have the address keep their own answers until it
    // is confirmed.
    pg_audit_site_record('create', 'contacts', $contact_id, array(), empty($opts['changed_at_link']) ? null
        : pg_audit_label_of('contacts', $columns) . ' · ' . pg_log_lang('values changed at the link of the e-mail'));

    $group_id = (isset($opts['contact_group_id']) && (int) $opts['contact_group_id'] > 0)
        ? (int) $opts['contact_group_id']
        : (int) REGISTRATION_CONTACT_GROUP_ID;
    // Skips a group filled by rules (pg_audience_hand_sql()) and announces the join.
    pg_audience_door_join($contact_id, $group_id);

    // The account. create_member_user() writes the modern hash and returns
    // the id; contact, start page and hint travel as data.
    $start_page_id = pg_sign_up_start_page_id();
    $create = array(
        'username'      => $username,
        'email'         => $email,
        'password'      => $password,
        'password_hint' => $password_hint,
        'contact_id'    => $contact_id,
    );
    if ($start_page_id > 0) {
        $create['home'] = $start_page_id;
    }
    $new_user_id = (int) create_member_user($create);
    db_value("SELECT RELEASE_LOCK(" . $lock . ")");

    if ($proven) {
        pg_user_email_verified_stamp($new_user_id);
    }

    // CompleteRegistration for the ad services, only with consent, which only
    // a visitor's browser carries.
    if (empty($opts['without_browser'])) {
        pg_ad_conversion_registration($new_user_id, $email);
    }

    // The marketing answers, once per sign-up however many contacts share the
    // address, and only when they differ from the person's last recorded ones.
    $person = array('email' => $email, 'user_id' => $new_user_id, 'contact_id' => $contact_id);

    if ($proven) {
        pg_sign_up_answers($form, $opts, $opt_in, $person);
    } else {
        pg_email_sign_up_answers($form, $opts, $opt_in, $opt_in_written['kept'], $person);
    }

    // Explicit KVKK consent: only a ticked box is an answer (no refusal row),
    // and a person who gave it before adds nothing.
    if (!$proven && !empty($opts['kvkk_consent'])) {
        pg_consent_log_answers($person, array('contract:kvkk' => true), 'signup');
    }

    if (!empty($opts['without_browser'])) {
        $out['ok']         = true;
        $out['user_id']    = $new_user_id;
        $out['contact_id'] = $contact_id;
        return $out;
    }

    // Remember me: the entrance screen's field name first, the login form's
    // as the designed page may use it.
    $remember = false;
    if (REMEMBER_ME == TRUE) {
        $remember = ($form->get_field_value('register_remember_me') == 1)
                 || ($form->get_field_value('remember_me') == 1);
        setcookie('software[remember_me]', $remember ? 'true' : 'false', time() + 315360000, '/');
    }

    pg_session_sign_in($new_user_id, $username, 'new_account');

    // The device token, remembered or a session one, is minted and bound to
    // this session in one place: a token minted beside it left the session
    // unbound, so revoking the device did not end it (session-token-binding).
    pg_login_set_device_cookie($new_user_id, $remember);

    require_once(PG_FUNCTIONS_DIR . '/connect_user_to_order.php');
    connect_user_to_order();

    pg_member_registration_notice();

    $form->remove();

    $out['ok']         = true;
    $out['user_id']    = $new_user_id;
    $out['contact_id'] = $contact_id;
    return $out;
}

/**
 * Tells the Registration e-mail address (Site Settings, Security) that a
 * member account was opened: the sign-up form and an account opened by a
 * provider sign-in (signin.php). The notice names the account signed in in
 * this session, so it is sent after pg_session_sign_in(). Nothing when no
 * address is set.
 */
function pg_member_registration_notice()
{
    if (!defined('REGISTRATION_EMAIL_ADDRESS') || !REGISTRATION_EMAIL_ADDRESS) {
        return;
    }

    // Staff read the software language and follow the link from their
    // mailbox: build the notice outside the page's language and point its
    // link at the site's own host, never the sign-up's Host header.
    list($subject, $body) = pg_staff_lang(function () {
        return array(
            lang('Registration Confirmation'),
            get_registration_confirmation_screen(HOSTNAME_SETTING));
    });

    email(array(
        'to'                 => REGISTRATION_EMAIL_ADDRESS,
        'from_name'          => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => $subject,
        'format'             => 'html',
        'body'               => $body,
        // Queued: the new member does not wait on the mail server, and a
        // notice it refuses is tried again.
        'source'             => 'account',
        'queue'              => true));
}

// A request to activate a membership from the 'membership_entrance' liveform,
// shared by the legacy screen and the membership widget: the checks that do
// not depend on the membership, then pg_membership_activation_request(). A
// membership is activated only through the address on file. The caller
// validated the token, cookies and IP, put the POST on the form, and decides
// where the visitor goes next.
//
// Field names are the entrance screen's: first_name, last_name, member_id,
// username, email_address, email_address_verify, opt_in,
// register_remember_me; the password is asked for after the link
// (confirm_membership.php). A designed page may name the
// address fields email / email_verify instead; both spellings are read, and
// the second copy is optional (pg_member_email_repeat_ok()).
// A form that never asked for a username gets one derived from the address.
//
// A Google sign-in that matched no account arrives here with a pending
// record in the session: the address is the verified one.
//
// $opts: contact_fields (column => value written to the member's contact,
// found or created), contact_group_id (the site setting when absent),
// opt_in_asked, sms_opt_in_asked and kvkk_consent (as in pg_member_register());
// send_to, return_to and widget_id: where the page the form stood on leads.
//
// Returns ok, user_id and contact_id when the membership is active and the
// visitor signed in; sent when the answer is the one sentence about the
// e-mail, already on the form. Neither: the errors are on the form.
function pg_member_activate($form, $opts = array())
{
    if (!is_array($opts)) $opts = array();
    $out = array('ok' => false, 'user_id' => 0, 'contact_id' => 0, 'sent' => false);

    // Each of these fields holds one value. One posted as a list counts as
    // not given: the string casts below turned it into "Array" with a
    // warning, and escape() of the first name stopped the request.
    pg_liveform_single_values($form, array('first_name', 'last_name', 'member_id', 'username',
        'email_address', 'email_address_verify', 'email', 'email_verify', 'password', 'password_verify',
        'password_hint', 'opt_in', 'opt_in_sms', 'register_remember_me', 'remember_me'));

    $email_field  = $form->field_in_session('email_address') ? 'email_address' : 'email';
    $verify_field = ($email_field === 'email_address') ? 'email_address_verify' : 'email_verify';
    $has_username = $form->field_in_session('username');

    $google_pending = $_SESSION['software']['google_membership_pending'] ?? null;
    $google_signup  = (is_array($google_pending)
        && ((time() - ((int) ($google_pending['time'] ?? 0))) <= 900));
    if ($google_signup) {
        $form->assign_field_value($email_field, (string) ($google_pending['email'] ?? ''));
        $form->assign_field_value($verify_field, (string) ($google_pending['email'] ?? ''));
    }

    $form->validate_required_field('first_name', lang('First Name is required.'));
    $form->validate_required_field('last_name', lang('Last Name is required.'));
    $form->validate_required_field('member_id', lang(array('string' => '{var:1} is required.', 'vars' => h(MEMBER_ID_LABEL))));
    if ($has_username) {
        $form->validate_required_field('username', lang('Username is required.'));
    }
    $form->validate_required_field($email_field, lang('Email is required.'));
    pg_liveform_email_spelling($form, array($email_field, 'username'));

    pg_member_text_lengths($form, array('first_name' => 'first_name', 'last_name' => 'last_name',
        'username' => 'username', 'email' => $email_field));

    $email = (string) $form->get_field_value($email_field);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_confirmation.php');

    if ($has_username && ($form->check_field_error('username') == false)) {
        pg_member_username_free($form);
    }

    if (($form->check_field_error($email_field) == false)
        && !pg_member_email_repeat_ok($email, $form->get_field_value($verify_field))) {
        $form->mark_error($email_field, lang('The two email addresses you entered did not match.'));
        $form->mark_error($verify_field);
    }
    if (($form->check_field_error($email_field) == false) && (validate_email_address($email) == false)) {
        $form->mark_error($email_field, lang('The email address you entered is invalid.'));
        $form->mark_error($verify_field);
    }
    if (($form->check_field_error($email_field) == false) && pg_email_blocked($email)) {
        $form->mark_error($email_field, lang('This email address cannot be used on this site.'));
        $form->mark_error($verify_field);
    }
    $known = false;

    if ($form->check_field_error($email_field) == false) {
        $known = pg_link_request_address_known($email);

        // While the site does not say whether an address has an account, the
        // request ends with the sentence every other one ends with.
        if ($known && !pg_email_confirmation_on()) {
            $form->mark_error($email_field, lang('The email address you entered is already in use. Please enter a different email address.'));
            $form->mark_error($verify_field);
        }
    }

    if ($form->check_form_errors()) {
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership_activation.php');

    return pg_membership_activation_request($form, $opts, $email, $google_signup ? $google_pending : null, $known);
}

// The address-book columns a membership widget's own controls fill
// (contact_fields of $opts), without those the activation writes itself.
function pg_member_activate_contact_fields(array $opts)
{
    $extra = array();
    if (!empty($opts['contact_fields']) && is_array($opts['contact_fields'])) {
        $allowed = function_exists('pg_cf_contact_fields') ? pg_cf_contact_fields() : array();
        foreach ($opts['contact_fields'] as $column => $value) {
            $column = (string) $column;
            if ($column === '' || $column === 'image' || !isset($allowed[$column])) continue;
            if (in_array($column, array('first_name', 'last_name', 'email_address', 'opt_in', 'member_id', 'expiration_date'), true)) continue;
            if (is_array($value)) $value = implode(', ', array_map('strval', $value));
            $extra[$column] = (string) $value;
        }
    }

    return $extra;
}

// The writes of an activation whose address is confirmed: the member's
// contact, the account, the answers, the sign-in and the staff mail. Reads
// first_name, username, password, password_hint, opt_in, opt_in_sms and
// remember_me from $form.
//
// $contact_id 0 opens the account without a contact, for a contact that has
// no address on file: staff tie the two (pg_membership_activation_staff()).
//
// $opts: pg_member_activate()'s, provider (the pending record of a provider
// sign-in to bind) and email_proven (the address was proven by its link).
function pg_member_activate_write($form, array $opts, $contact_id, $email)
{
    $out = array('ok' => false, 'user_id' => 0, 'contact_id' => 0);
    $contact_id = (int) $contact_id;
    $has_username = ((string) $form->get_field_value('username') !== '');

    $password      = (string) $form->get_field_value('password');
    $password_hint = (string) $form->get_field_value('password_hint');
    $opt_in        = ($form->get('opt_in') ? '1' : '0');
    $username      = $has_username
        ? (string) $form->get_field_value('username')
        : get_unique_username((string) strtok($email, '@'));

    // Extra address-book columns from the caller (see pg_member_register()).
    $extra = pg_member_activate_contact_fields($opts);
    $extra_set = '';
    foreach ($extra as $column => $value) {
        $extra_set .= ", " . $column . " = '" . escape($value) . "'";
    }

    // The member's own contact. Its address becomes the account's; the one it
    // had is kept for the consent log below.
    $previous_email = (string) db_value("SELECT email_address FROM contacts WHERE id = '" . $contact_id . "'");
    $audit_before = pg_audit_fetch('contacts', $contact_id);

    // The box's answer where the screen asked it; without the box the
    // member's contact and the others with this address keep theirs. A yes
    // for an address that refused waits until the address is confirmed.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_answers_unproven.php');
    $address_proven = pg_email_sign_up_proven($opts, $email);
    $opt_in_kept = !$address_proven
        && pg_email_unproven_opt_in(!empty($opts['opt_in_asked']), false, $opt_in, $email)['kept'];
    $contact_opt_in = pg_contact_opt_in_sql(!empty($opts['opt_in_asked']) && !$opt_in_kept, false, $opt_in);
    $opt_in_set = ($contact_opt_in !== '') ? (', ' . $contact_opt_in) : '';

    if ($contact_id > 0) {
        db("UPDATE contacts
            SET
                first_name = '" . escape($form->get_field_value('first_name')) . "',
                email_address = '" . escape($email) . "'" . $opt_in_set . $extra_set . "
            WHERE id = '" . $contact_id . "'");
        pg_audit_site_record('update', 'contacts', $contact_id, $audit_before);
    }

    // The others that have the address follow only when it is confirmed.
    if ($address_proven && ($contact_opt_in !== '')) {
        $audit_same_address = pg_audit_fetch_by('contacts', 'email_address', $email);
        unset($audit_same_address[$contact_id]);
        db("UPDATE contacts SET " . $contact_opt_in . " WHERE " . pg_email_address_sql('email_address', $email) . " AND id <> '" . (int) $contact_id . "'");
        pg_audit_site_record_many('update', 'contacts', $audit_same_address);
    }

    $group_id = (isset($opts['contact_group_id']) && (int) $opts['contact_group_id'] > 0)
        ? (int) $opts['contact_group_id']
        : (int) MEMBERSHIP_CONTACT_GROUP_ID;
    // Skips a group filled by rules (pg_audience_hand_sql()) or one the
    // contact is already in, and announces the join.
    if ($contact_id > 0) {
        pg_audience_door_join($contact_id, $group_id);
    }

    $create = array(
        'username'      => $username,
        'email'         => $email,
        'password'      => $password,
        'password_hint' => $password_hint,
        'contact_id'    => ($contact_id > 0) ? $contact_id : '',
    );
    // Bind the account to the identity that started this (Google, or a
    // provider of signin.php, which names itself in the record), and spend
    // the pending record so it cannot be replayed.
    $google_pending = is_array($opts['provider'] ?? null) ? $opts['provider'] : null;
    $pending_provider = ($google_pending !== null) ? (string) ($google_pending['provider'] ?? 'google') : '';
    if ($google_pending !== null) {
        unset($_SESSION['software']['google_membership_pending']);
    }
    $start_page_id = pg_sign_up_start_page_id($contact_id);
    if ($start_page_id > 0) {
        $create['home'] = $start_page_id;
    }
    $new_user_id = (int) create_member_user($create);
    if ($new_user_id && ($pending_provider !== '') && function_exists('pg_signin_identity_add')) {
        pg_signin_identity_add($new_user_id, $pending_provider, (string) ($google_pending['sub'] ?? ''), $email);
        // The provider vouched for its address (signin.php hands over only a
        // verified one); the account counts it as proven when it kept it.
        if (pg_email_address_matches((string) ($google_pending['email'] ?? ''), $email)) {
            pg_user_email_verified_stamp($new_user_id);
        }
    }
    if ($new_user_id && !empty($opts['email_proven'])) {
        pg_user_email_verified_stamp($new_user_id);
    }
    pg_ad_conversion_registration($new_user_id, $email);

    // The marketing answers (see pg_member_register()). The contact id and
    // the address the contact had before find what the member answered
    // earlier; a one-click unsubscribe is recorded under the address alone.
    pg_email_sign_up_answers($form, $opts, $opt_in, $opt_in_kept,
        array('email' => $email, 'user_id' => $new_user_id, 'contact_id' => $contact_id, 'previous_email' => $previous_email));

    // Explicit KVKK consent (see pg_member_register()).
    if (!empty($opts['kvkk_consent'])) {
        pg_consent_log_answers(
            array('email' => $email, 'user_id' => $new_user_id, 'contact_id' => $contact_id, 'previous_email' => $previous_email),
            array('contract:kvkk' => true),
            'signup');
    }

    $remember = false;
    if (REMEMBER_ME == TRUE) {
        $remember = ($form->get_field_value('register_remember_me') == 1)
                 || ($form->get_field_value('remember_me') == 1);
        setcookie('software[remember_me]', $remember ? 'true' : 'false', time() + 315360000, '/');
    }

    pg_session_sign_in($new_user_id, $username, 'new_account');

    // Minted and bound in one place, as in pg_member_register().
    pg_login_set_device_cookie($new_user_id, $remember);

    require_once(PG_FUNCTIONS_DIR . '/connect_user_to_order.php');
    connect_user_to_order();

    // An account that waits for staff is told on the bell instead.
    if ($contact_id <= 0) {
        $form->remove();

        return array('ok' => true, 'user_id' => $new_user_id, 'contact_id' => 0);
    }

    if (MEMBERSHIP_EMAIL_ADDRESS) {
        // Staff read the software language and follow the link from their
        // mailbox: build the notice outside the page's language and point
        // its link at the site's own host, never the sign-up's Host header.
        list($subject, $body) = pg_staff_lang(function () {
            return array(
                lang('Membership Confirmation'),
                get_membership_confirmation_screen(HOSTNAME_SETTING));
        });

        email(array(
            'to'                 => MEMBERSHIP_EMAIL_ADDRESS,
            'from_name'          => ORGANIZATION_NAME,
            'from_email_address' => EMAIL_ADDRESS,
            'subject'            => $subject,
            'format'             => 'html',
            'body'               => $body,
            // Queued: the new member does not wait on the mail server, and a
            // notice it refuses is tried again.
            'source'             => 'account',
            'queue'              => true));
    }

    $form->remove();

    $out['ok']         = true;
    $out['user_id']    = $new_user_id;
    $out['contact_id'] = $contact_id;
    return $out;
}

// A short, human label for a browser User-Agent, for the device list. Best
// effort: names the common browser and OS, otherwise a trimmed UA.
/**
 * Role name for a user row. view_users.php has had its own copy forever, but
 * it is a page-local function, so anything outside that screen could not name
 * a role at all.
 */
function pg_user_role_name($role)
{
    switch ((int) $role) {
        case 0:
            return lang('Administrator');
        case 1:
            return lang('Designer');
        case 2:
            return lang('Manager');
        default:
            return lang('User');
    }
}

/**
 * Whether edit_user.php would let $user open an account of $target_role: an
 * administrator opens any, a designer or manager only a strictly lower role
 * (not their own), role 3 none. Screens print the name without a link when
 * this says no.
 *
 * @param array      $user        validate_user() row
 * @param int|string $target_role user_role of the account
 * @return bool
 */
function pg_can_open_user($user, $target_role)
{
    $role = (int) $user['role'];

    return ($role === 0) || (($role <= 2) && ($role < (int) $target_role));
}

/**
 * Whether edit_contact.php would let $user open a contact: roles below 3
 * always, role 3 with contacts access and the contact in one of their groups.
 * A list passes $contacts_access, validate_contacts_access($user, true) run
 * once per screen, so each row costs only the group lookup. Code that has no
 * user row at hand (the ERP drawer and order flow) passes null for the
 * signed-in viewer, loaded once and only for role 3.
 *
 * @param array|null $user            validate_user() row, or null for the viewer
 * @param int        $contact_id
 * @param bool|null  $contacts_access precomputed contacts access, or null
 * @return bool
 */
function pg_can_open_contact($user, $contact_id, $contacts_access = null)
{
    static $viewer = null;

    if ((int) $contact_id < 1) {
        return false;
    }

    if ($user === null) {
        if (defined('USER_ROLE') && ((int) USER_ROLE < 3)) {
            return true;
        }

        if ($viewer === null) {
            $viewer = validate_user();
        }

        $user = $viewer;
    }

    if ((int) $user['role'] < 3) {
        return true;
    }

    if ($contacts_access === null) {
        $contacts_access = validate_contacts_access($user, true);
    }

    return $contacts_access && validate_contact_access($user, (int) $contact_id);
}

/**
 * The WHERE fragment that keeps a panel search query to the records whose
 * edit screen would let a viewer of $role in, appended inside the query so
 * the per-type cap and Load More paging count only those. '' when the role
 * passes the rule; ' AND (0 = 1)' when nothing passes.
 *
 * folder         $column IN the folders the viewer may edit ($ids, from
 *                get_folders_that_user_has_access_to()), for role 3; as
 *                check_edit_access() in edit_page.php and the file window
 * contact_group  $column (a contact id) in one of the viewer's contact groups
 *                ($ids), for role 3; as validate_contact_access() in
 *                edit_contact.php
 * user_role      $column (an account's role) strictly above the viewer's for
 *                roles 1-2, none for role 3; as edit_user.php
 * Any other rule lists nothing.
 *
 * @param string     $rule   folder, contact_group or user_role
 * @param int|string $role   viewer's role (0 administrator ... 3 user)
 * @param string     $column column the rule compares, as written in the query
 * @param array      $ids    folder or contact group ids the viewer holds
 * @return string
 */
function pg_panel_search_scope_sql($rule, $role, $column, $ids = array())
{
    $role = (int) $role;

    if ($rule === 'user_role') {
        if ($role === 0) {
            return '';
        }

        return ($role <= 2) ? ' AND (' . $column . ' > ' . $role . ')' : ' AND (0 = 1)';
    }

    if (($rule !== 'folder') && ($rule !== 'contact_group')) {
        return ' AND (0 = 1)';
    }

    if ($role < 3) {
        return '';
    }

    $list = array();

    foreach ((array) $ids as $id) {
        $id = (int) $id;

        if ($id > 0) {
            $list[$id] = $id;
        }
    }

    if (empty($list)) {
        return ' AND (0 = 1)';
    }

    $list = implode(',', $list);

    if ($rule === 'folder') {
        return ' AND (' . $column . ' IN (' . $list . '))';
    }

    return ' AND (' . $column . ' IN (SELECT contact_id FROM contacts_contact_groups_xref WHERE contact_group_id IN (' . $list . ')))';
}

/**
 * How an account signs in, as short badges: one per connected provider, a
 * warning when one provider is the only way in (removing it would lock the
 * account out), or nothing connected. Shared by the sessions table and the
 * connected-accounts table so the two never drift apart.
 *
 * @param array|string $providers provider keys, or a comma-separated list
 * @param int          $password_algo
 * @return string
 */
function pg_connected_account_label($providers, $password_algo)
{
    if (!is_array($providers)) {
        $providers = ((string) $providers === '') ? array() : explode(',', (string) $providers);
    }

    return pg_signin_identity_badges($providers, $password_algo);
}

function pg_user_agent_label($ua)
{
    $ua = (string) $ua;

    if ($ua === '') {
        return lang('Unknown device');
    }

    // Browser, most specific first: Edge, Opera and Samsung all carry "Chrome"
    // in their string, and Chrome and Firefox on iOS carry "Safari", so a
    // looser order would label half the world Chrome. The major version is
    // part of the answer: two Chromes that differ by a version are two
    // different installs, which is exactly what an operator is trying to tell
    // apart when a member says "sign out my other computer".
    $browser = '';
    $patterns = array(
        'Edge'             => '~Edg(?:e|A|iOS)?/(\d+)~i',
        'Opera'            => '~(?:OPR|OPiOS|Opera)/(\d+)~i',
        'Samsung Internet' => '~SamsungBrowser/(\d+)~i',
        'Yandex'           => '~YaBrowser/(\d+)~i',
        'Chrome'           => '~(?:CriOS|Chrome)/(\d+)~i',
        'Firefox'          => '~(?:FxiOS|Firefox)/(\d+)~i',
        'Safari'           => '~Version/(\d+)[.\d]*\s+.*Safari~i',
    );

    foreach ($patterns as $name => $pattern) {
        if (preg_match($pattern, $ua, $m)) {
            $browser = $name . ' ' . $m[1];
            break;
        }
    }

    if (($browser === '') && (stripos($ua, 'Safari') !== false)) {
        $browser = 'Safari';
    }

    // Operating system, with a version where the string carries one. Windows
    // NT 10.0 covers both 10 and 11 - Microsoft stopped telling browsers
    // apart - so it is reported honestly as "Windows 10/11".
    $os = '';
    if (preg_match('~Windows NT ([\d.]+)~i', $ua, $m)) {
        $windows = array('10.0' => '10/11', '6.3' => '8.1', '6.2' => '8', '6.1' => '7', '6.0' => 'Vista', '5.1' => 'XP');
        $os = 'Windows' . (isset($windows[$m[1]]) ? (' ' . $windows[$m[1]]) : '');
    } elseif (preg_match('~Android ([\d.]+)~i', $ua, $m)) {
        $os = 'Android ' . $m[1];
    } elseif (preg_match('~(?:iPhone|CPU) OS ([\d_]+)~i', $ua, $m)) {
        $os = ((stripos($ua, 'iPad') !== false) ? 'iPadOS ' : 'iOS ') . str_replace('_', '.', $m[1]);
    } elseif (stripos($ua, 'CrOS') !== false) {
        $os = 'ChromeOS';
    } elseif (preg_match('~Mac OS X ([\d_.]+)~i', $ua, $m)) {
        $os = 'macOS ' . str_replace('_', '.', $m[1]);
    } elseif (stripos($ua, 'Mac OS') !== false) {
        $os = 'macOS';
    } elseif (stripos($ua, 'Linux') !== false) {
        $os = 'Linux';
    } elseif (stripos($ua, 'Windows') !== false) {
        $os = 'Windows';
    }

    // Form factor: the quickest way for a member to recognise a session
    // ("that is my phone"), and it does not depend on the browser at all.
    if ((stripos($ua, 'iPad') !== false)
        || (stripos($ua, 'Tablet') !== false)
        || ((stripos($ua, 'Android') !== false) && (stripos($ua, 'Mobile') === false))) {
        $kind = lang('Tablet');
    } elseif ((stripos($ua, 'Mobi') !== false)
        || (stripos($ua, 'iPhone') !== false)
        || (stripos($ua, 'Android') !== false)) {
        $kind = lang('Mobile');
    } else {
        $kind = lang('Desktop');
    }

    $parts = array();
    if ($browser !== '') {
        $parts[] = $browser;
    }
    if ($os !== '') {
        $parts[] = $os;
    }
    $parts[] = $kind;

    // Nothing recognisable (a script, a rare browser): show the raw string
    // rather than a confident label that would be wrong.
    if (count($parts) === 1) {
        return mb_substr($ua, 0, 60);
    }

    return implode(' · ', $parts);
}

/**
 * This browser's own row of auth_tokens: the selector its cookie names, or
 * the one its session is bound to when the browser keeps no cookie or got it
 * with this very answer. '' for a session without a row.
 *
 * @param string $cookie_selector '' without a cookie
 * @return string
 */
function pg_account_current_selector($cookie_selector)
{
    return ($cookie_selector !== '') ? (string) $cookie_selector : (string) ($_SESSION['software']['auth_selector'] ?? '');
}

/**
 * The statement that reads the sessions of a person that still run, and this
 * browser's own whatever its time says, the last used first. Pure.
 *
 * @param int      $user_id
 * @param string   $current_selector '' for a session without a row
 * @param int      $now
 * @param string[] $columns          what auth_tokens has beside the usual ones
 * @return string
 */
function pg_account_devices_sql($user_id, $current_selector, $now, $columns = array())
{
    $own = (preg_match('/^[a-f0-9]{24}$/', (string) $current_selector) === 1) ? " OR (selector = '" . $current_selector . "')" : '';

    return "SELECT " . implode(', ', array_merge(array('selector', 'user_agent', 'ip_address', 'created_at', 'last_used_at', 'expires_at'), $columns)) . "
        FROM auth_tokens
        WHERE (user_id = '" . (int) $user_id . "') AND ((expires_at > '" . (int) $now . "')" . $own . ")
        ORDER BY (last_used_at = 0) ASC, last_used_at DESC, created_at DESC";
}

/**
 * The devices a person is signed in on, for the lists of My Account, as All
 * Sessions shows them. Ended rows stay in the table until a sign-in happens
 * to sweep them (pg_auth_token_sweep()), so they are left out here.
 *
 * @param int    $user_id
 * @param string $current_selector pg_account_current_selector()
 * @return array[] auth_tokens rows
 */
function pg_account_devices($user_id, $current_selector)
{
    if (!pg_auth_tokens_table_exists()) {
        return array();
    }

    $columns = array_keys(array_filter(array(
        'pinned'     => pg_auth_tokens_have_pin(),
        'passkey_id' => pg_auth_tokens_have_passkey(),
        'kind'       => pg_auth_tokens_have_kind(),
    )));
    $rows = db_items(pg_account_devices_sql($user_id, $current_selector, time(), $columns));

    return is_array($rows) ? $rows : array();
}

/**
 * Whether the one device listed is the browser that asks. Pure.
 *
 * @param array[] $devices          pg_account_devices()
 * @param string  $current_selector
 * @return bool
 */
function pg_account_only_this_device($devices, $current_selector)
{
    return (count($devices) === 1) && ($current_selector !== '') && hash_equals((string) $devices[0]['selector'], (string) $current_selector);
}

// The "sign-in and devices" block on the my-account screen: the Google,
// Microsoft and Apple link status (with a disconnect that is withheld when the
// provider is the only way in, and a "Connect" button for each provider that
// is on and not connected yet), the active remember-me sessions, and a
// sign-out-everywhere button. Returns '' when nobody is signed in. It only
// renders; every change goes through account_security.php, which re-checks the
// CSRF token and re-enforces the only-way-in guard server-side.
function pg_account_security_section()
{
    pg_widget_load('account');
    $user_id = (int) ($_SESSION['sessionuserid'] ?? 0);
    if ($user_id <= 0) {
        return '';
    }

    $action_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/account_security.php';
    $token = get_token_field();

    // The selector of this very browser's token, to mark "this device".
    $current_selector = pg_sign_in_cookie_selector();

    $algo = (int) db_value("SELECT user_password_algo FROM user WHERE user_id = '" . $user_id . "'");

    // Google, Microsoft, Apple and the other providers of signin.php: a
    // disconnect only while another way in remains.
    $identity_html = '';

    foreach (pg_signin_identities($user_id) as $identity_provider => $identity) {
        $identity_label = pg_signin_provider_label($identity_provider);

        if (!pg_signin_can_remove($user_id, $identity_provider)) {
            $identity_html .=
                '<p>' . h(lang(array('string' => 'This account signs in with {var:1}.', 'vars' => $identity_label))) . ' '
                . h(lang(array('string' => 'To disconnect {var:1}, set a password first with Forgot Password, otherwise you would lose access.', 'vars' => $identity_label))) . '</p>';
        } else {
            $identity_html .=
                '<p>' . h(lang(array('string' => 'This account is connected to {var:1}.', 'vars' => $identity_label))) . '</p>'
                . '<form method="post" action="' . h($action_url) . '" style="margin-bottom:1em">' . $token
                . '<input type="hidden" name="pg_security_action" value="unlink_' . h($identity_provider) . '"/>'
                . '<button type="submit" class="software_input_submit_secondary">' . h(lang(array('string' => 'Disconnect {var:1}', 'vars' => $identity_label))) . '</button></form>';
        }
    }

    // Connecting one while signed in: the provider account is tied to this
    // account whatever its e-mail address (signin.php, &connect=).
    $connect_html = pg_signin_connect_buttons($user_id, get_request_uri());

    if ($connect_html !== '') {
        $identity_html .= '<p style="margin-bottom:0">' . h(lang('Connect another account to sign in with it too:')) . '</p>'
            . $connect_html;
    }

    if ($identity_html !== '') {
        $identity_html = '<div class="pg-account-signins" style="margin-bottom:1.5em">'
            . '<p style="font-weight:bold;margin-bottom:.5em">' . h(lang('Connected sign-ins')) . '</p>'
            . $identity_html . '</div>';
    }

    // Active remember-me sessions, and the shop applications the person is
    // signed in to as a customer.
    $rows_html = '';
    $count = 0;
    $pin_column = pg_auth_tokens_have_pin();

    // The passkey a session was opened with is named on its row, with a form
    // that removes it, which signs out every session it opened.
    $passkey_column = function_exists('pg_auth_tokens_have_passkey') && pg_auth_tokens_have_passkey();
    $passkey_names = array();
    $passkey_proofs = null;

    if ($passkey_column) {
        foreach (pg_passkeys_of_user($user_id) as $passkey) {
            $passkey_names[(int) $passkey['id']] = ($passkey['name'] !== '') ? $passkey['name'] : lang('Passkey');
        }

        if (empty($_SESSION['software']['logged_in_as_different_user'])) {
            $passkey_proofs = pg_passkey_reauth_fields($algo, pg_mfa_table_exists() && pg_mfa_enabled($user_id));
        }
    }

    $current_selector = pg_account_current_selector($current_selector);
    $devices = pg_account_devices($user_id, $current_selector);

    foreach ($devices as $r) {
        $count++;
        $is_current = ($current_selector !== '' && hash_equals((string) $r['selector'], $current_selector));
        $fresh = max((int) $r['last_used_at'], (int) $r['created_at']);
        // get_relative_time() returns a <time> element, not plain text.
        $last = ((time() - $fresh) < 300)
            ? '<span class="badge bg-success fw-light">' . h(lang('Online')) . '</span>'
            : get_relative_time(array('timestamp' => $fresh));
        // Two installs of the same browser on the same machine produce the
        // same label and the same address; the raw string and the moment
        // this session began are what still tell them apart, so both are
        // on the row as a tooltip rather than in another column.
        $device_title = trim((string) $r['user_agent']);
        $device_title = (($device_title !== '') ? ($device_title . "\n") : '')
            . lang('First seen') . ': ' . date('Y-m-d ' . pg_time_format_code(), (int) $r['created_at']);

        $passkey_id = $passkey_column ? (int) $r['passkey_id'] : 0;
        $passkey_html = '';

        if (isset($passkey_names[$passkey_id])) {
            $passkey_html = '<div style="margin-top:.25em">' . h(lang(array(
                'string' => 'Signed in with the passkey {var:1}',
                'vars'   => $passkey_names[$passkey_id]))) . '</div>';

            if ($passkey_proofs !== null) {
                $passkey_html .= '<details style="margin-top:.25em"><summary style="cursor:pointer">' . h(lang('Sign out and remove the passkey')) . '</summary>'
                    . pg_passkey_remove_form($passkey_id, $passkey_proofs, $action_url, $token,
                        'pg_session_passkey_' . $count . '_', lang('Sign out and remove the passkey'))
                    . '</details>';
            }
        }

        $rows_html .=
            '<tr><td style="padding:.4em .6em"><span title="' . h($device_title) . '">' . h(pg_account_session_label($r)) . '</span>'
            . ($is_current ? ' <span class="badge bg-success fw-light">' . h(lang('This device')) . '</span>' : '')
            . $passkey_html
            . '</td><td style="padding:.4em .6em">' . h((string) $r['ip_address'])
            . '</td><td style="padding:.4em .6em">' . $last
            . '</td><td style="padding:.4em .6em;text-align:right">'
            // A locked device shows why it has no button instead of
            // offering one that would only refuse.
            . (($pin_column && isset($r['pinned']) && (((int) $r['pinned']) === 1) && pg_auth_token_row_is_web($r))
                ? '<span class="badge bg-secondary fw-light"><i class="bi bi-pin-angle-fill"></i> ' . h(lang('Locked')) . '</span>'
                : ('<form method="post" action="' . h($action_url) . '" style="margin:0">' . $token
                    . '<input type="hidden" name="pg_security_action" value="revoke_device"/>'
                    . '<input type="hidden" name="pg_selector" value="' . h((string) $r['selector']) . '"/>'
                    . '<button type="submit" class="software_input_submit_secondary">' . h(lang('Sign out')) . '</button>'
                    . '</form>'))
            . '</td></tr>';
    }

    if ($count > 0) {
        $devices_html =
            (pg_account_only_this_device($devices, $current_selector) ? '<p>' . h(lang('No other device is signed in to your account.')) . '</p>' : '')
            . '<table style="width:100%;border-collapse:collapse" class="table">'
            . '<thead><tr>'
            . '<th style="text-align:left;padding:.4em .6em">' . h(lang('Device')) . '</th>'
            . '<th style="text-align:left;padding:.4em .6em">' . h(lang('IP address')) . '</th>'
            . '<th style="text-align:left;padding:.4em .6em">' . h(lang('Last used')) . '</th>'
            . '<th style="padding:.4em .6em"></th>'
            . '</tr></thead><tbody>' . $rows_html . '</tbody></table>'
            . '<form method="post" action="' . h($action_url) . '" style="margin-top:1em">' . $token
            . '<input type="hidden" name="pg_security_action" value="logout_all"/>'
            . '<button type="submit" class="software_input_submit_secondary">' . h(lang('Sign out of all devices')) . '</button></form>';
    } else {
        $devices_html = '<p>' . h(lang('No remembered devices.')) . '</p>';
    }

    // Two-step verification (includes/fn/mfa.php) and passkeys
    // (includes/fn/passkeys.php) come last: each carries its own heading, so
    // they do not read as part of the device list.
    $mfa_html = pg_mfa_account_section($user_id, $algo, $action_url, $token);
    $passkey_html = pg_passkey_account_section($user_id, $algo, $action_url, $token);

    return
        '<div class="pg-account-security" style="margin-top:2em;max-width:640px">'
        . '<div class="heading" style="margin-bottom:10px">' . h(lang('Sign-in and devices')) . '</div>'
        . $identity_html . $devices_html . $mfa_html . $passkey_html . '</div>';
}

// The configured cap on concurrent "remember me" devices per account (Settings).
// 0 means unlimited. A missing column - before the migration runs - reads as 0.
function pg_device_limit()
{
    // Off unless the operator switched it on, regardless of the stored number.
    $enabled = defined('REMEMBER_ME_DEVICE_LIMIT_ENABLED') ? (int) REMEMBER_ME_DEVICE_LIMIT_ENABLED : 0;
    if (!$enabled) {
        return 0;
    }
    // Enabled always means at least one device - a stored 0 must never turn
    // into "no device may sign in", so floor it at 1.
    $limit = defined('REMEMBER_ME_DEVICE_LIMIT') ? (int) REMEMBER_ME_DEVICE_LIMIT : 0;
    return ($limit < 1) ? 1 : $limit;
}

// How many un-expired remember-me tokens the account currently holds: its
// devices, so website sessions only.
function pg_auth_token_count($user_id)
{
    return (int) db_value(
        "SELECT COUNT(*) FROM auth_tokens WHERE user_id = '" . (int) $user_id . "' AND expires_at > '" . time() . "'" . pg_auth_token_web_sql());
}

// Would remembering this account on one more device pass its limit? Always
// false when the feature is off (limit 0), which is the default - so existing
// sites never reach the gate.
function pg_device_limit_exceeded($user_id)
{
    $limit = pg_device_limit();
    if ($limit <= 0) {
        return false;
    }
    return (pg_auth_token_count($user_id) >= $limit);
}

// Which tokens the device limit may sign out so that only $keep remain.
// $rows are the account's active tokens newest first, each with 'selector' and
// 'pinned'. A pinned token is a device and counts toward $keep, but is never
// chosen; the unpinned ones go oldest first. When too few are unpinned to get
// down to $keep, nothing is chosen at all: signing out some devices and then
// refusing the sign-in anyway would cost the member a device for nothing.
function pg_device_limit_pick_evictions(array $rows, $keep)
{
    $excess = count($rows) - max(0, (int) $keep);
    if ($excess <= 0) {
        return array();
    }

    $picked = array();
    foreach (array_reverse($rows) as $row) {
        if (count($picked) >= $excess) {
            break;
        }
        if (((int) ($row['pinned'] ?? 0)) === 1) {
            continue;
        }
        $picked[] = (string) $row['selector'];
    }

    return (count($picked) < $excess) ? array() : $picked;
}

// The selectors pg_device_limit_pick_evictions() chooses for this account,
// ranked by the most recent touch (last use, or creation for a token never
// used). The confirmation screen counts them; the confirm action revokes them.
function pg_device_limit_evictable($user_id, $keep)
{
    // Pinned sessions are counted but never evicted - that is the whole point
    // of pinning. The column arrives with a migration, so it is asked for.
    $pin_column = pg_auth_tokens_have_pin();

    $rows = array();
    $result = db_q(
        "SELECT selector" . ($pin_column ? ", pinned" : "") . " FROM auth_tokens
         WHERE user_id = ? AND expires_at > ?" . pg_auth_token_web_sql() . "
         ORDER BY GREATEST(last_used_at, created_at) DESC, created_at DESC", array((string) (int) $user_id, (string) time()));
    if ($result) {
        while ($r = mysqli_fetch_assoc($result)) {
            $rows[] = array('selector' => $r['selector'], 'pinned' => $pin_column ? (int) $r['pinned'] : 0);
        }
    }

    return pg_device_limit_pick_evictions($rows, $keep);
}

// Revoke the least-recently-active unpinned tokens until only $keep active
// ones remain, so a new device can be added without passing the limit.
// Revokes nothing when the pinned ones leave too little room; the caller
// notices the account is still full and refuses. Returns how many went.
function pg_device_limit_revoke_oldest($user_id, $keep)
{
    $selectors = pg_device_limit_evictable($user_id, $keep);

    foreach ($selectors as $selector) {
        pg_auth_token_revoke($selector);
    }

    return count($selectors);
}

// The sign-in gate: call it where a remembered sign-in is about to create a
// token, before the session is set. When the account is over its device limit
// it stashes a short-lived pending sign-in and diverts to the confirmation
// screen without returning; otherwise it returns and the caller proceeds. A
// no-op unless a limit is set and already reached, so it is safe to place in
// every login flow. $mfa_passed says the second step was already taken
// (mfa.php); device_limit.php refuses a pending record without it for an
// account that has a second factor.
function pg_device_limit_gate($user_id, $username, $send_to, $remember = false, $mfa_passed = false)
{
    if (!pg_device_limit_exceeded($user_id)) {
        return;
    }

    // Locked devices: no offer to sign the others out, because that offer is
    // exactly what makes a shared account workable - two people take turns
    // evicting each other and both keep using it. Here the credentials were
    // correct and the sign-in still does not happen; the way back in is to
    // sign out properly on a device that is already in, or to ask the site
    // owner, who can free a slot from the sessions screen.
    if (pg_device_limit_strict()) {
        log_activity(pg_log_lang(array(
            'string' => 'sign-in refused because the account is at its device limit ({var:1})',
            'vars'   => array((string) $username))), (string) $username);

        output_error(lang('This account is already signed in on the maximum number of devices. Sign out on one of those devices and try again, or ask the site owner for help.'));
    }

    $_SESSION['software']['device_limit_pending'] = array(
        'user_id'    => (int) $user_id,
        'username'   => (string) $username,
        'send_to'    => (string) $send_to,
        'remember'   => $remember ? 1 : 0,
        'mfa_passed' => $mfa_passed ? 1 : 0,
        'time'       => time(),
    );

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/device_limit.php');
    exit();
}

/**
 * Whether the CURRENT request actually arrived over HTTPS - directly, on the
 * standard TLS port, or behind a proxy/tunnel that says so in a forwarded
 * header (pg_forwarded_https(); e.g. Cloudflare Tunnel). Used for cookie
 * Secure flags instead of URL_SCHEME: URL_SCHEME is a static setting, and a
 * Secure cookie set over a plain-http request (localhost, LAN) is silently
 * discarded by the browser - the sign-in would look successful but the token
 * cookie would never stick. The peer is deliberately not checked
 * (pg_https_peer_trusted() is Secure Mode's concern): spoofing the forwarded
 * header gains an attacker nothing, since the browser itself refuses to store
 * a Secure cookie received over plain http, while a proxy not yet listed on
 * Trusted Proxies must still get a cookie that sticks.
 */
function pg_request_is_https()
{
    if (!empty($_SERVER['HTTPS']) && (strtolower((string) $_SERVER['HTTPS']) !== 'off')) {
        return true;
    }

    if (isset($_SERVER['SERVER_PORT']) && (((int) $_SERVER['SERVER_PORT']) === 443)) {
        return true;
    }

    return pg_forwarded_https($_SERVER);
}

// Re-issue the session cookie with SameSite=None so that a cross-site POST
// back from a payment gateway (3-D Secure, PayPal Express, Pay With Iyzico)
// still carries the session. Browsers default a cookie without the attribute
// to Lax, which drops it on such a POST, and the session extension has no
// per-page switch for it, so the checkout screens that expect a gateway
// return call this once per load.
//
// The header is written by hand: setcookie() only learned SameSite in PHP 7.3
// and the product runs on 7.0. Path, domain and lifetime are read from the
// session cookie's own parameters and HttpOnly is always set, so this
// replaces the cookie the session started with instead of leaving a second,
// script-readable copy at the script directory. SameSite=None is only honoured
// together with Secure; on plain http the cookie is re-issued as Lax and a
// cross-site return cannot keep the session there.
function pg_session_cookie_allow_cross_site()
{
    if ((session_status() !== PHP_SESSION_ACTIVE) || headers_sent()) {
        return;
    }

    $params = session_get_cookie_params();
    $path   = (isset($params['path']) && ($params['path'] !== '')) ? (string) $params['path'] : '/';
    $secure = pg_request_is_https() || !empty($params['secure']);

    $cookie = session_name() . '=' . session_id() . '; Path=' . $path;
    if (!empty($params['domain'])) {
        $cookie .= '; Domain=' . $params['domain'];
    }
    if (!empty($params['lifetime'])) {
        $cookie .= '; Expires=' . gmdate('D, d M Y H:i:s', time() + (int) $params['lifetime']) . ' GMT'
            . '; Max-Age=' . (int) $params['lifetime'];
    }
    if ($secure) {
        $cookie .= '; Secure';
    }
    $cookie .= '; HttpOnly; SameSite=' . ($secure ? 'None' : 'Lax');

    header('Set-Cookie: ' . $cookie, false);

    // Earlier releases issued this cookie without a path, which the browser
    // files under the script directory (e.g. /pinegrap) as a cookie of its own
    // beside the session's at /. Both hold the same id until the id changes -
    // a sign-in now regenerates it - after which the browser sends the stale,
    // more specific one first and PHP takes the first: the customer would be
    // signed out on every screen under that directory. Expire that copy while
    // it can still be around; nothing is sent when it would be the same cookie.
    $request_path = isset($_SERVER['REQUEST_URI']) ? (string) strtok((string) $_SERVER['REQUEST_URI'], '?') : '';
    $default_path = (substr_count($request_path, '/') > 1)
        ? substr($request_path, 0, strrpos($request_path, '/'))
        : '/';
    if (($default_path !== '') && ($default_path !== $path) && ($default_path !== rtrim($path, '/'))) {
        header('Set-Cookie: ' . session_name() . '=; Path=' . $default_path
            . '; Expires=Thu, 01 Jan 1970 00:00:00 GMT; Max-Age=0', false);
    }
}

/**
 * Whether a browser sent this request from a page of another site. The
 * session-only JSON actions (api.php's public site actions, booking_slots.php)
 * carry no form token and lean on the Lax session cookie, which a cross-site
 * POST does not carry; but once pg_session_cookie_allow_cross_site() has
 * re-issued the cookie as SameSite=None, it does, and a page elsewhere can
 * post a text/plain body that decodes as their JSON. Sec-Fetch-Site decides
 * when the browser sends it (same-site is a sibling subdomain, kept); else
 * an Origin naming another host and port, or the opaque "null", is
 * cross-site. A request with neither header is not a browser's cross-site
 * request.
 *
 * @param array $server $_SERVER
 * @return bool
 */
function pg_request_cross_site(array $server)
{
    if (isset($server['HTTP_SEC_FETCH_SITE']) && is_string($server['HTTP_SEC_FETCH_SITE']) && (trim($server['HTTP_SEC_FETCH_SITE']) !== '')) {
        return (strtolower(trim($server['HTTP_SEC_FETCH_SITE'])) === 'cross-site');
    }

    $origin = (isset($server['HTTP_ORIGIN']) && is_string($server['HTTP_ORIGIN'])) ? trim($server['HTTP_ORIGIN']) : '';

    if ($origin === '') {
        return false;
    }

    if (strtolower($origin) === 'null') {
        return true;
    }

    $host = (isset($server['HTTP_HOST']) && is_string($server['HTTP_HOST'])) ? strtolower(trim($server['HTTP_HOST'])) : '';
    $parts = parse_url($origin);

    if (($host === '') || !is_array($parts) || empty($parts['host'])) {
        return true;
    }

    $from = strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');

    return !hash_equals($host, $from);
}

// Non-remember logins get a session-scoped token only so they can be counted
// against the device limit; it dies with the browser and is swept afterwards.
function pg_device_limit_strict()
{
    // Only meaningful while the device limit is on: with no limit there is
    // nothing to be strict about.
    return ((pg_device_limit() > 0)
        && defined('REMEMBER_ME_DEVICE_LIMIT_STRICT')
        && (((int) REMEMBER_ME_DEVICE_LIMIT_STRICT) === 1));
}

function pg_device_session_ttl()
{
    // How long a sign-in WITHOUT "remember me" keeps its row in auth_tokens.
    //
    // It is not how long anyone stays signed in: that cookie is a session
    // cookie, so the browser drops it when it closes, whatever this says. What
    // this number decides is how long an abandoned row lingers - visible in
    // the session lists, and counted by the device limit - and how long a
    // browser that is never closed can go before its session ends.
    //
    // Set to match the remember-me lifetime, chosen deliberately over a short
    // sweep window: nobody is dropped mid-work, at the cost of closed browsers
    // still appearing as a device until the row expires. If those phantom rows
    // become a nuisance under a tight device limit, this is the one number to
    // lower - the device limit already revokes the oldest excess by itself, so
    // a stale row costs a confirmation screen, never a lockout.
    // Strict mode changes the arithmetic: a slot nobody can hand back is a
    // lockout waiting to happen, so a browser that closes without signing out
    // releases its slot in half a day instead of a month. The visitor who
    // simply went home gets in tomorrow without anyone's help; the account
    // being passed around does not.
    if (pg_device_limit_strict()) {
        return 43200; // 12 hours while devices are locked
    }

    return 2592000; // 30 days
}

// Create the sign-in token and set its cookie for a completed sign-in.
// Remembered logins get a persistent cookie and a full-lifetime token, as
// before. A non-remembered login gets nothing UNLESS the device limit is on -
// then it gets a session cookie (dies on browser close) and a short-lived token
// so it, too, counts as one device. With the limit off this is a no-op for
// non-remembered logins, so default behaviour is unchanged.
//
// $send_cookie false binds the session to its row and gives the browser no
// cookie: a form's own sign-in (pg_form_account_opened_session()) lasts as
// long as its session. An earlier sign-in's cookie is cleared then, as the
// new one would have replaced it: it names another row, and the binding check
// would end the session on its next request.
function pg_login_set_device_cookie($user_id, $remember, $send_cookie = true)
{
    // Upgrade bridge: no auth_tokens table yet means no token to mint. The
    // sign-in still completes as a plain session; the caller that reads the
    // selector back (change_password.php) already treats an empty one as
    // "nothing to pin".
    if (!pg_auth_tokens_table_exists()) {
        return '';
    }

    if ($remember) {
        $lifetime = pg_remember_me_lifetime();
        $cookie_expiry = time() + $lifetime;
    } else {
        // Every sign-in carries a token - device limit on or off - so every
        // session shows up in the session lists (my account, the admin
        // Sessions screen) and can be signed out remotely. Enforcement of the
        // LIMIT stays behind pg_device_limit(); this is only visibility and
        // revocability.
        $lifetime = pg_device_session_ttl();
        $cookie_expiry = 0; // session cookie
    }

    $auth_cookie = pg_auth_token_create($user_id, $lifetime);

    // A sign-in with a passkey names it on its token, so the account page
    // shows it and removing the passkey ends this session.
    if (function_exists('pg_passkey_signin_marked') && isset($_SESSION['software'])) {
        $passkey_id = pg_passkey_signin_marked($_SESSION['software']['signin_passkey'], $user_id, time());

        if (($passkey_id > 0) && pg_auth_tokens_have_passkey()) {
            db("UPDATE auth_tokens SET passkey_id = '" . $passkey_id . "'
                WHERE selector = '" . escape(strtok($auth_cookie, ':')) . "'");
        }
    }

    if ($send_cookie) {
        pg_sign_in_cookie_set($auth_cookie, $cookie_expiry);
    } elseif (pg_sign_in_cookie() !== '') {
        pg_sign_in_cookie_clear();
    }

    // The session is bound to the row just minted (pg_session_bind_token()),
    // so revoking the row ends the session whether or not the browser keeps
    // sending the cookie.
    $selector = strtok($auth_cookie, ':');
    pg_session_bind_token($selector, $user_id);

    // The new selector, so a caller that had to replace a token (a password
    // change does) can carry a pin onto the replacement instead of dropping
    // the operator's decision on the floor.
    return $selector;
}

// Sign the browser in after it has just set the account's password through a
// reset link. Returns true when the session was opened, false when the
// account must go through the sign-in screen instead (see
// pg_post_password_signin_refusal()).
function pg_post_password_signin($user_id, $username)
{
    $row = db_item("SELECT user_role, user_email FROM user WHERE user_id = '" . (int) $user_id . "'");

    $has_factor = function_exists('pg_mfa_has_factor') && pg_mfa_has_factor($user_id);

    $refusal = pg_post_password_signin_refusal(
        $has_factor,
        is_array($row) ? $row['user_role'] : 3,
        is_array($row) && pg_email_blocked((string) $row['user_email']),
        !$has_factor && function_exists('pg_mfa_required_for_user') && pg_mfa_required_for_user($user_id));

    if ($refusal === 'blocked') {
        log_activity(pg_log_lang(array(
            'string' => 'sign-in refused because the email address is blocked ({var:1})',
            'vars'   => array((string) $row['user_email']))), '');
    }

    if ($refusal !== '') {
        return false;
    }

    pg_session_sign_in($user_id, $username, 'reset_link');
    return true;
}

/**
 * Why a password just set through a reset link opens no session, or '' when
 * it may: an account that asks for a second factor cannot be opened by a
 * password alone ('factor'), nor can one whose role requires a second factor
 * it has not set up yet, which the sign-in screen sends to the setup first
 * (pg_mfa_gate()); a member whose address is on the block list is refused
 * ('blocked'), as validate_login() refuses their password; the link only
 * sets the password, so it is no way around either. Pure.
 *
 * @param bool       $has_factor    pg_mfa_has_factor() of the account
 * @param int|string $role          user_role of the account
 * @param bool       $email_blocked pg_email_blocked() of its address
 * @param bool       $factor_owed   the role requires a second factor and the
 *                                  account has none (pg_mfa_required_for_user())
 * @return string
 */
function pg_post_password_signin_refusal($has_factor, $role, $email_blocked, $factor_owed = false)
{
    if ($has_factor || $factor_owed) {
        return 'factor';
    }

    return pg_login_email_block_refuses($role, $email_blocked) ? 'blocked' : '';
}

/**
 * Whether the block list refuses this account a sign-in that checks no
 * password (a remembered device): a member whose address is listed.
 *
 * @param int $user_id
 * @return bool
 */
function pg_user_id_login_blocked($user_id)
{
    $row = db_item("SELECT user_role, user_email FROM user WHERE user_id = '" . (int) $user_id . "'");

    return is_array($row) && pg_login_email_block_refuses($row['user_role'], pg_email_blocked((string) $row['user_email']));
}

// ── Upgrade bridge ──────────────────────────────────────────────────────────
//
// Code lands before the database does. software_update.php swaps the files and
// only THEN sends the administrator to install/index.php to apply the schema;
// a site updated by hand may not even get that far. Between those two moments
// every request runs this release's code on the previous release's tables -
// and, for whoever was signed in, on the previous release's session shape.
//
// So the sign-in path, the installer's own lock and initialize_user() have to
// work on the previous schema and accept the previous session, because they
// are the only way to reach the upgrade that would make everything current.
// 2026.4.4 shipped without this once: a 4.3 site lost its session on the
// redirect (no sessionuserid in the old shape), the login then selected
// user_password_algo, and the site was locked out of itself.
//
// Rule for the code base: anything on that path that touches a column or
// table added by an unapplied migration goes through a probe first, the way
// pg_auth_tokens_have_pin() does. Everything behind the gate can assume the
// current schema.

// The newest version this code knows: the last line of
// includes/migrations/versions.php. Read with a regex rather than included,
// because that file exits unless the installer constant is defined.
function pg_code_version()
{
    static $version = null;

    if ($version === null) {
        $version = '';
        $list = @file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/versions.php');

        if (is_string($list) && preg_match_all("/^\\s*'([0-9][0-9.]*)'\\s*,?\\s*$/m", $list, $found)) {
            $version = end($found[1]);
        }
    }

    return $version;
}

// True while the database (config.version, VERSION) is behind the code. False
// outside init.php (VERSION undefined - the installer runs functions.php
// without it) and false when the list cannot be read, so a broken read can
// never lock a healthy site into the installer.
function pg_schema_upgrade_pending()
{
    static $pending = null;

    if ($pending === null) {
        $code = pg_code_version();
        $pending = (defined('VERSION') && ($code !== '') && (version_compare((string) VERSION, $code, '<')));
    }

    return $pending;
}

// The gate. Every control-panel entry - validate_user(), the sign-in screen -
// calls this first: while the schema is behind, the visitor is sent to the
// upgrade instead of to code that would fail on the old tables. The installer
// then either recognises the session (see check_if_administrator_is_logged_in
// there, which accepts the previous release's shape) or asks for the password
// with a check that itself tolerates the old schema. Background calls get a
// 503 with a plain sentence rather than an HTML redirect they cannot follow.
function pg_require_current_schema()
{
    if (!pg_schema_upgrade_pending()) {
        return;
    }

    $is_background = (PHP_SAPI === 'cli')
        || (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest')
        || defined('API_USERNAME');

    if ($is_background) {
        header('HTTP/1.1 503 Service Unavailable');
        header('Content-Type: text/plain; charset=utf-8');
        exit('The database has not been upgraded to this version yet. Open install/index.php to run the upgrade.');
    }

    // A member's site form is kept and answered with a notice, not dropped.
    // The order screens ask the same before they write anything.
    pg_upgrade_member_post_gate(basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')));

    // Plain install/index.php, not ?automated_upgrade=true: that flag answers a
    // visitor it cannot recognise with a bare 403, while the plain screen shows
    // the lock (or, for a session it does recognise, the upgrade itself).
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/install/index.php');
    exit();
}

// An installation cut before it finished may still owe its last steps or its
// design template (data/temp/restore.json, includes/fn/install_owed.php). Its
// versions are done once the schema gate has let the request through, so an
// administrator opening a panel screen is sent once a session to the
// installer, which applies them, shows the result and leads back to the
// panel. The session is marked first: while another window holds the steps'
// lock, the installer shows the existing-site screen and sends nobody back.
// Nothing is read or loaded while the state file is missing.
function pg_require_owed_install_run($row)
{
    if ((PHP_SAPI === 'cli') || defined('API_USERNAME') || !is_file(pg_restore_state_path())) {
        return;
    }

    if (!is_array($row) || !isset($row['user_role'])) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php');

    $checked = !empty($_SESSION['software']['install_owed_checked']);

    if (!pg_install_owed_panel_request($_SERVER, $row['user_role'], $checked, PATH . SOFTWARE_DIRECTORY)) {
        return;
    }

    $_SESSION['software']['install_owed_checked'] = true;

    $state = pg_restore_state_read();

    if (!is_array($state) || !isset($state['phase'], $state['owed']) || ($state['phase'] !== 'upgrade')
        || !pg_install_owed_outstanding($state['owed'], pg_install_design_waits(pg_install_owed_design_note_path()), time())) {
        return;
    }

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/install/index.php');
    exit();
}

// Does the user table carry user_password_algo yet? It arrives with a
// 2026.4.4 step; until then every row is a bare MD5 (algo 0). Asked once per
// request, and only on the bridge - after the gate the column is a given.
function pg_user_has_password_algo()
{
    static $has = null;

    if ($has === null) {
        $has = pg_schema_has('user', 'user_password_algo');
    }

    return $has;
}

// Does the user table carry user_disabled_at yet? It arrives with a
// 2026.11.0 step (11.0.160). Until then no account is disabled; the sign-in
// paths run on the bridge, so they ask here instead of assuming the column.
function pg_user_has_disabled_at()
{
    static $has = null;

    if ($has === null) {
        $has = pg_schema_has('user', 'user_disabled_at');
    }

    return $has;
}

// Is this user row disabled? A disabled account (an imported author, or one
// switched off on the user screen) matches no credential: no password, reset
// link, provider, passkey or API key signs it in, and a live session ends at
// the next validate_user(). A row read before the column existed is enabled.
// Pure.
function pg_user_is_disabled($row)
{
    return is_array($row) && ((int) ($row['user_disabled_at'] ?? 0) > 0);
}

// The same answer by id, for paths that read only a few columns.
function pg_user_id_is_disabled($user_id)
{
    if (((int) $user_id <= 0) || !pg_user_has_disabled_at()) {
        return false;
    }

    return (int) db_value("SELECT user_disabled_at FROM user WHERE user_id = '" . (int) $user_id . "'") > 0;
}

// May this user row run a manager tool from its session: a manager or above
// whose account is not disabled? The scripts that sign nobody in (the audit
// buttons, the search index run, the Search and audits JSON calls) read the
// session's account again with pg_session_manager_row(), because the session
// outlives a disabled account until the next validate_user(). Pure.
function pg_user_row_runs_manager_tools($row)
{
    if (!is_array($row) || !isset($row['user_role']) || pg_user_is_disabled($row)) {
        return false;
    }

    return (int) $row['user_role'] < 3;
}

// The role and, once the column exists, the disabled stamp of a session's
// account, for pg_user_row_runs_manager_tools(). Null for no or an unknown id.
function pg_session_manager_row($user_id)
{
    $user_id = (int) $user_id;

    if ($user_id <= 0) {
        return null;
    }

    $row = db_item(
        "SELECT user_role" . (pg_user_has_disabled_at() ? ', user_disabled_at' : '') . "
        FROM user
        WHERE user_id = '" . $user_id . "'");

    return is_array($row) ? $row : null;
}

// A WHERE fragment that keeps disabled accounts out of a credential lookup
// (leading AND, nothing on a schema that predates the column).
function pg_user_enabled_sql($alias = '')
{
    if (!pg_user_has_disabled_at()) {
        return '';
    }

    return ' AND ' . (($alias !== '') ? $alias . '.' : '') . 'user_disabled_at = 0';
}

// Does the user table carry user_password_changed_at yet? It arrives with a
// 2026.4.4 step. Asked the same way as the algo column above, so a site running
// this code against an older schema writes the password and skips the stamp
// instead of failing the UPDATE.
function pg_user_has_password_changed_at()
{
    static $has = null;

    if ($has === null) {
        $has = pg_schema_has('user', 'user_password_changed_at');
    }

    return $has;
}

// The SET fragment that stamps a password change, ready to drop into an UPDATE
// (leading comma, nothing when the column is missing). Only the paths that
// actually change the password use it: the rehash-on-verify path writes the same
// password in a stronger shape and must leave the date alone.
function pg_password_changed_sql()
{
    return pg_user_has_password_changed_at()
        ? ", user_password_changed_at = UNIX_TIMESTAMP()"
        : '';
}

// The SET fragment that ends a pending reset or set password link when an
// address change moves the account away from the mailbox the link went to,
// ready to drop into an UPDATE before user_email is assigned (MySQL assigns
// left to right, so user_email is still the stored one here). Compared
// byte for byte: the column's collation folds case and accents, and an
// address that differs only so is still a different string. An unchanged
// address leaves a link the owner just asked for alone. A new address is
// not proven yet either: user_email_verified_at goes back to 0 with it
// (pg_user_email_verified_at_column()); the same address in another letter
// case is no new one and stays proven. $verified_column true/false says
// whether that column is there; null asks the schema. Pure when it is given.
function pg_user_reset_link_clear_sql($new_email, $verified_column = null)
{
    $same = "BINARY user_email = BINARY '" . escape(pg_email_one_spelling($new_email)) . "'";

    if ($verified_column === null) {
        $verified_column = pg_user_email_verified_at_column();
    }

    return "token = IF(" . $same . ", token, NULL), token_timestamp = IF(" . $same . ", token_timestamp, 0),"
        . ($verified_column ? " user_email_verified_at = IF(" . pg_email_address_exact_sql('user_email') . " = " . pg_email_address_exact_sql("'" . escape(pg_email_one_spelling($new_email)) . "'") . ", user_email_verified_at, 0)," : '');
}

// Does the user table carry user_email_verified_at yet (11.0.324)? 0 means
// the address was not proven, 1 that the account existed before the column
// did, a later value the time it was proven. Code that lands before the
// upgrade runs reads and writes nothing there.
function pg_user_email_verified_at_column()
{
    static $has = null;

    if ($has === null) {
        $has = pg_schema_has('user', 'user_email_verified_at');
    }

    return $has;
}

// Records that the account's address was proven now; its support requests
// and the marketing answers kept back until now follow it. Nothing before
// the upgrade added the column.
function pg_user_email_verified_stamp($user_id)
{
    if (((int) $user_id <= 0) || !pg_user_email_verified_at_column()) {
        return;
    }

    db("UPDATE user SET user_email_verified_at = UNIX_TIMESTAMP() WHERE user_id = '" . (int) $user_id . "'");

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_request_address.php');
    pg_support_requests_follow_account((int) $user_id);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_answers_unproven.php');
    pg_email_answers_kept_apply((int) $user_id);
}

// The columns the sign-in queries read, with or without the algo column, so
// validate_login(), the API sign-in and the installer's lock build the same
// SELECT and read the algo the same way (pg_password_row_algo()).
function pg_password_select_columns()
{
    return pg_user_has_password_algo()
        ? 'user_id, user_password, user_password_algo'
        : 'user_id, user_password';
}

function pg_password_row_algo($row)
{
    return (is_array($row) && isset($row['user_password_algo'])) ? (int) $row['user_password_algo'] : 0;
}

// The single entry point for every password check. Returns true/false, and on a
// correct password held in an older shape it upgrades the row in place - which
// is what migrates the whole member list without anyone noticing.
//
//   algo 0 legacy   bare MD5           -> compared, then rewritten as modern
//   algo 1 wrapped   password_hash(md5)-> md5 then verify, then rewritten
//   algo 2 modern    password_hash(pw) -> verify, rehashed if the cost moved
//   algo 3 external  no password       -> always false
function pg_password_verify($user_id, $password, $stored, $algo)
{
    $algo = (int) $algo;

    // No password on file can ever be signed into with one. Without this an
    // empty submitted password would meet an empty column on a Google-only
    // account and authenticate.
    if (($algo === 3) || ($stored === null) || ($stored === '')) {
        return pg_password_dummy_verify($password);
    }

    if ($algo === 0) {

        // hash_equals over the hex MD5, constant time, so a wrong password
        // cannot be told from a missing user by how long the compare takes.
        if (!hash_equals((string) $stored, md5((string) $password))) {
            return false;
        }

    } elseif ($algo === 1) {

        if (!password_verify(md5((string) $password), (string) $stored)) {
            return false;
        }

    } else {

        if (!password_verify((string) $password, (string) $stored)) {
            return false;
        }

        if (!password_needs_rehash((string) $stored, PASSWORD_DEFAULT)) {
            return true;
        }
    }

    // Correct password in an older or weaker shape: write the modern one now -
    // unless the column that records the shape is not there yet (bridge: the
    // upgrade has not run). Then the row is left as it is; the upgrade's
    // batch job rewrites it later, and a legacy MD5 keeps verifying meanwhile.
    if (pg_user_has_password_algo()) {
        pg_password_store($user_id, $password);
    }

    return true;
}

// Wrap a batch of still-legacy MD5 rows into password_hash(md5). Called from the
// general job once the verifier ships, never from the migration - wrapping a row
// while the verifier still checked WHERE user_password = md5(input) would lock it
// out the instant it was wrapped. Re-runnable: only rows still at algo 0 with a
// 32 character value are selected, and the UPDATE re-checks the marker so two
// overlapping runs cannot double-wrap.
function pg_password_wrap_batch($limit)
{
    $limit = (int) $limit;

    if ($limit <= 0) {
        return 0;
    }

    $rows = db_items("SELECT user_id, user_password FROM user
                      WHERE user_password_algo = 0 AND CHAR_LENGTH(user_password) = 32
                      ORDER BY user_id LIMIT " . $limit);

    if (!is_array($rows)) {
        return 0;
    }

    $wrapped = 0;

    foreach ($rows as $row) {

        db("UPDATE user
            SET user_password = '" . escape(password_hash($row['user_password'], PASSWORD_DEFAULT)) . "',
                user_password_algo = 1
            WHERE user_id = '" . (int) $row['user_id'] . "' AND user_password_algo = 0");

        $wrapped++;
    }

    return $wrapped;
}

// Wrap a batch of legacy rows on each general-job run, until none remain. Config
// gated so it costs one tiny query once the whole table is done. Called from
// job.php. Batches of 500 keep a single run's password_hash() cost bounded.
function pg_password_wrap_run()
{
    // Nothing to wrap into before the upgrade has added the columns; job.php
    // runs on the bridge like everything else.
    if (!pg_user_has_password_algo()) {
        return;
    }

    $row = db_item("SELECT password_wrap_done FROM config");

    if (!is_array($row) || ((int) $row['password_wrap_done'] === 1)) {
        return;
    }

    $wrapped = pg_password_wrap_batch(500);

    // A short batch means the legacy rows are exhausted; stop looking.
    if ($wrapped < 500) {
        db("UPDATE config SET password_wrap_done = 1");
    }
}

// ---- auth_tokens: the "remember me" store, done as selector:validator --------
//
// The cookie carries selector:validator; the table stores only
// sha256(validator). Reading the table therefore yields nothing that can be
// pasted into a cookie to sign in, unlike the old scheme where the stored
// password hash WAS the cookie. selector is looked up (indexed, not secret);
// validator is only ever compared as a hash, in constant time.

// Mint a token for a user, insert its row, and return the selector:validator
// string for the caller to put in the cookie.
function pg_auth_token_create($user_id, $lifetime_seconds)
{
    $selector  = bin2hex(random_bytes(12));   // 24 hex, matches CHAR(24)
    $validator = bin2hex(random_bytes(32));   // 64 hex

    $now = time();

    $user_agent = isset($_SERVER['HTTP_USER_AGENT'])
        ? mb_substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255)
        : '';

    $ip_address = pg_auth_request_address();

    db("INSERT INTO auth_tokens
            (selector, validator_hash, user_id, expires_at, created_at, last_used_at, user_agent, ip_address)
        VALUES
            ('" . escape($selector) . "',
             '" . escape(hash('sha256', $validator)) . "',
             '" . (int) $user_id . "',
             '" . ($now + (int) $lifetime_seconds) . "',
             '" . $now . "',
             '0',
             '" . escape($user_agent) . "',
             '" . escape($ip_address) . "')");

    return $selector . ':' . $validator;
}

/**
 * Does auth_tokens carry the "pinned" column yet? It arrives with migration
 * 4.17, and every query that mentions it would be a fatal error on a database
 * that has not been upgraded, so each one asks here first. Answered once per
 * request - this is on the sign-in path.
 */
// Is the auth_tokens table there at all? It arrives with 2026.4.4; on the
// upgrade bridge (this code, the previous schema) a sign-in must still work
// without it - as a plain session, the way the previous release signed in.
function pg_auth_tokens_table_exists()
{
    static $exists = null;

    if ($exists === null) {
        $exists = pg_schema_has('auth_tokens');
    }

    return $exists;
}

function pg_auth_tokens_have_pin()
{
    static $have = null;

    if ($have === null) {
        $have = pg_schema_has('auth_tokens', 'pinned');
    }

    return $have;
}

/**
 * Does auth_tokens say what a row is for yet (kind, 2026.11.0, 11.0.352)?
 *
 * @return bool
 */
function pg_auth_tokens_have_kind()
{
    static $have = null;

    if ($have === null) {
        $have = pg_schema_has('auth_tokens', 'kind');
    }

    return $have;
}

/**
 * The condition that keeps a query on auth_tokens to website sessions, with
 * its leading AND. Empty before the column exists: every row is one then.
 *
 * For what lists, counts or keeps sessions. What ends a person's sign-ins
 * takes every row and does not use it.
 *
 * @param string $prefix the table's name or alias with its dot, '' without one
 * @return string
 */
function pg_auth_token_web_sql($prefix = '')
{
    return pg_auth_tokens_have_kind() ? " AND " . $prefix . "kind = 'web'" : '';
}

/**
 * The condition that spares pinned sessions from a revoke, with its leading
 * AND. Only a website session can be pinned: a row of another kind goes
 * whatever its pinned column says.
 *
 * @return string
 */
function pg_auth_token_unpinned_sql()
{
    if (!pg_auth_tokens_have_pin()) {
        return '';
    }

    return pg_auth_tokens_have_kind() ? " AND (pinned = 0 OR kind != 'web')" : " AND pinned = 0";
}

/**
 * Is this session pinned? A pinned session survives everything the member can
 * do from their own screens and everything the device limit does on its own;
 * only an operator (or a deliberate sign-out on that very device) releases it.
 */
function pg_auth_token_pinned($selector)
{
    if (!pg_auth_tokens_have_pin()) {
        return false;
    }

    return (((int) db_value("SELECT pinned FROM auth_tokens WHERE selector = '" . escape($selector) . "'" . pg_auth_token_web_sql())) === 1);
}

// Revoke every token a user holds, of every kind - what a password change and
// a "sign out everywhere" both call. Its single-selector sibling lives in
// includes/authentication.php with the rest of the token primitives.
// $keep_device is the external API's device that stays signed in, 0 for none.
function pg_auth_token_revoke_user($user_id, $respect_pin = false, $keep_device = 0)
{
    $where = "user_id = '" . (int) $user_id . "'";

    if ($respect_pin) {
        $where .= pg_auth_token_unpinned_sql();
    }

    // Device notifications end with the sign-in of their browser, as they do
    // for a single token (pg_auth_token_revoke()); a pinned session that stays
    // keeps its own. Read first, while the tokens still name them; the
    // selectors are listed rather than joined so the two columns' collations
    // never have to agree.
    if (function_exists('pg_auth_push_bound') && pg_auth_push_bound()) {
        $selectors = array();
        foreach ((array) db_values("SELECT selector FROM auth_tokens WHERE " . $where) as $selector) {
            $selectors[] = "'" . escape((string) $selector) . "'";
        }
        if ($selectors) {
            db("DELETE FROM push_subscriptions WHERE auth_selector IN (" . implode(', ', $selectors) . ")");
        }
    }

    // Asked while the rows are still there; the cookie is cleared by its answer.
    pg_sign_in_cookie_former_here();

    db("DELETE FROM auth_tokens WHERE " . $where);

    // Devices signed in to the external API are sessions of the same person.
    // A new password or "sign out everywhere" that left a phone signed in
    // would not be what either of them says.
    require_once(PG_FUNCTIONS_DIR . '/includes/api/devices.php');

    api_devices_revoke_user($user_id, $keep_device);
}

/**
 * Signs out the browsers of the given tokens, each through
 * pg_auth_token_revoke(), so their device notifications end with them. For a
 * group of one account's tokens picked by a condition (the sessions a
 * passkey opened, the remembered devices a new two-step rule drops), where
 * deleting the rows directly would leave those browsers subscribed.
 *
 * @param array $selectors auth_tokens.selector values
 */
function pg_auth_token_revoke_selectors($selectors)
{
    foreach ((array) $selectors as $selector) {
        if (is_scalar($selector) && ((string) $selector !== '')) {
            pg_auth_token_revoke((string) $selector);
        }
    }
}

// Probabilistic cleanup of expired rows, the same one-in-two-hundred approach
// waf_rate_sweep() uses, so no cron job is needed.
function pg_auth_token_sweep()
{
    if (mt_rand(1, 200) !== 1) {
        return;
    }

    db("DELETE FROM auth_tokens WHERE expires_at < " . time() . " LIMIT 5000");
}

// The username property can either be a username or email address.
// pg_email_fold() lives in includes/authentication.php, beside the block list
// match get_file.php shares.

/**
 * Is this address on the block list?
 *
 * Removing someone's Google connection does not stop them connecting it again,
 * and deleting an account does not stop the same address signing up again -
 * this list is what does. An entry is either a whole address
 * ("someone@example.com") or a domain ("example.com", "@example.com",
 * "*@example.com"), which is where the list earns its keep: disposable-mail
 * domains arrive as an endless supply of fresh addresses.
 *
 * Honest about its limits: it stops a known offender and known domains, not a
 * determined stranger who can make a new mailbox in a minute. Rate limiting,
 * the captcha and the firewall are what work against volume.
 */
function pg_email_blocked($email)
{
    // The match folds letter case multibyte-aware (pg_email_fold()): an
    // address written with Turkish or accented letters matches however the
    // operator typed it.
    if (!defined('BANNED_EMAIL_ADDRESSES')) {
        return false;
    }

    return pg_auth_email_on_list($email, (string) BANNED_EMAIL_ADDRESSES);
}

/**
 * Whether the block list refuses a password sign-in to an account: a member
 * (role 3) whose address is listed. Staff are never refused, for the reason
 * validate_login() gives. Every flow that checks a password asks this, so
 * the sign-in screens and api.php cannot disagree.
 *
 * @param int|string $role          user_role of the account
 * @param bool       $email_blocked pg_email_blocked() of its address
 * @return bool
 */
function pg_login_email_block_refuses($role, $email_blocked)
{
    return $email_blocked && (((int) $role) === 3);
}

function validate_login($username, $password)
{
    // $password is now the RAW password, not an MD5. The stored hash is checked
    // in PHP by pg_password_verify(), which also upgrades a legacy or wrapped row
    // to the modern hash on a correct password - the mechanism that migrates the
    // member list one sign-in at a time.
    //
    // Returns the user id (truthy) so a caller can open a session, or false. The
    // id compares the same as the old boolean did against == true / == false, so
    // existing callers keep working; the sign-in flows read the id.
    //
    // The algo column is asked for only when it exists (upgrade bridge, see
    // pg_user_has_password_algo()); a row without it is a legacy MD5 row.
    $row = db_item("SELECT " . pg_password_select_columns() . ", user_email, user_role
        FROM user
        WHERE
            (
                (" . pg_email_address_sql('user_username', $username) . ")
                OR (" . pg_email_address_sql('user_email', $username) . ")
            )" . pg_user_enabled_sql() . "
        LIMIT 1");

    // An unknown name (or a disabled account, which the lookup above skips)
    // is checked against a stand-in hash, so it costs the same as a wrong
    // password and the time taken does not tell the two apart.
    if (!is_array($row) || !isset($row['user_id'])) {
        pg_password_dummy_verify($password);
        return false;
    }

    // A blocked address cannot sign in either - blocking someone who already
    // has an account would be half a measure otherwise.
    //
    // Members only (role 3). An operator who mistypes their own address into
    // the block list would otherwise lock themselves out of the screen that
    // holds the list, and there is no way back in from there. Staff accounts
    // are stopped by deleting or demoting them, which already exists.
    if (pg_login_email_block_refuses($row['user_role'], pg_email_blocked($row['user_email']))) {
        log_activity(pg_log_lang(array(
            'string' => 'sign-in refused because the email address is blocked ({var:1})',
            'vars'   => array($row['user_email']))), '');
        pg_password_dummy_verify($password);
        return false;
    }

    if (pg_password_verify($row['user_id'], $password, $row['user_password'], pg_password_row_algo($row))) {
        return (int) $row['user_id'];
    }

    return false;
}

// A fixed bcrypt hash at the cost password_hash() uses on this PHP (10, and
// 12 from PHP 8.4), which is also the cost password_needs_rehash() brings
// every stored hash to. Its password is never accepted anywhere.
function pg_password_dummy_hash()
{
    if (PHP_VERSION_ID >= 80400) {
        return '$2y$12$cRw5uiniJnS5egEKMe2qL.La8f0t7A.NG8IfrW2X.CczTFWaNFhA.';
    }

    return '$2y$10$8d78LxjPMkcan.rahcgELOY.mDd8cf5LTJN2M6pWsPe1tN2crBTdG';
}

// Spends one password_verify() on the stand-in hash and refuses. A refusal
// that needs no real hash (unknown name, blocked address, an account without
// a password) calls it so it costs what a wrong password costs.
function pg_password_dummy_verify($password)
{
    password_verify(is_string($password) ? $password : '', pg_password_dummy_hash());

    return false;
}

// The one message a sign-in screen gives when validate_login() refuses, for an
// unknown name and a wrong password alike, so the screen does not tell which
// accounts exist. The site log still records which half was wrong.
function pg_login_refused_message($forgot_password_link = false, $current_password = false)
{
    $message = $current_password
        ? lang('The email address, username or current password you entered is incorrect. Please remember that passwords are case sensitive.')
        : lang('The email address, username or password you entered is incorrect. Please remember that passwords are case sensitive.');

    if ($forgot_password_link) {
        $message .= lang(' If you have forgotten your password, please click on the forgot password link below.');
    }

    return $message;
}

// Where a refused sign-in on the standard form goes back to: the form at
// $login_url, carrying the posted send_to while it is a path on this site,
// since the form reads send_to from the query string only. Without it the
// next, correct try landed on the start page instead of the page asked for.
function pg_login_refused_url($login_url, $send_to)
{
    $send_to = pg_safe_redirect_path($send_to, '/__none__');

    if ($send_to === '/__none__') {
        return $login_url;
    }

    return $login_url . '?send_to=' . urlencode($send_to);
}

// True when this session holds a signed-in user that still exists. Replaces the
// old pg_session_signed_in()
// page guard: the session id is the credential now (it is server side and cannot
// be forged from the browser), so no password is re-checked - only that the user
// row is still there, which catches an account deleted under a live session.
function pg_session_signed_in()
{
    if (!isset($_SESSION['sessionuserid']) || ($_SESSION['sessionuserid'] === '')) {
        return false;
    }

    return (bool) db_value("SELECT user_id FROM user
        WHERE user_id = '" . (int) $_SESSION['sessionuserid'] . "'" . pg_user_enabled_sql() . " LIMIT 1");
}

/**
 * The signed-in account's id held by a session, the key a member screen finds
 * the account by.
 *
 * The session's username is only a copy taken at sign-in: an e-mail change in
 * another browser renames the account and leaves that copy stale, and a later
 * account can take the old name. The id never changes, and it is what
 * pg_session_signed_in() checks.
 *
 * @param array|null $session the session ($_SESSION)
 * @return int the user id, 0 when the session holds none
 */
function pg_session_user_id($session)
{
    $id = (is_array($session) && isset($session['sessionuserid'])) ? $session['sessionuserid'] : null;

    if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
        return 0;
    }

    return max(0, (int) $id);
}

/**
 * The username a session keeps beside its account: the loaded account's when
 * it is the session's own, so a rename made elsewhere (an administrator, the
 * person's other browser) reaches this one with its next request. Screens
 * that find the account by the copy would otherwise find none, or the one
 * that took the old name since. Pure.
 *
 * @param array $session $_SESSION
 * @param array $user    pg_load_user_row()
 * @return string|null   null when the session holds no username
 */
function pg_session_username($session, $user)
{
    $kept = isset($session['sessionusername']) ? (string) $session['sessionusername'] : null;

    if (($kept === null) || (pg_session_user_id($session) !== (int) ($user['id'] ?? 0))) {
        return $kept;
    }

    return (string) $user['username'];
}

/**
 * Where the sign-out that ends a "log in as" session (login_as_user.php)
 * sends the operator, when it hands them back their own account.
 *
 * logout() keeps the operator's remember-me cookie after "log in as", and
 * the next request signs them in with it. Sent to the site's logout page,
 * as an ordinary sign-out is, they were greeted there signed in as
 * themselves and asked "Do you want to log out?", which reads as the
 * sign-out of the account they left and signs them out too. They go back
 * to Edit User of that account instead, or to the users list when it is
 * gone.
 *
 * Read before logout(), which ends the session it looks at.
 *
 * @return array url (the panel path to go to), user_id and username (the
 *               account left); empty for an ordinary sign-out, and when no
 *               valid cookie of an enabled account brings the operator back,
 *               so the sign-out ends both and the logout page follows
 */
function pg_logout_login_as_return()
{
    if (empty($_SESSION['software']['logged_in_as_different_user'])
        || !defined('REMEMBER_ME') || (REMEMBER_ME != true)
        || !pg_auth_tokens_table_exists()
        || (pg_sign_in_cookie() === '')) {
        return array();
    }

    $operator_id = pg_auth_token_verify(pg_sign_in_cookie());

    if (!$operator_id || pg_user_id_is_disabled($operator_id)) {
        return array();
    }

    $left_id = (int) ($_SESSION['sessionuserid'] ?? 0);
    $left_exists = ($left_id > 0) && (bool) db_value("SELECT user_id FROM user WHERE user_id = '" . $left_id . "' LIMIT 1");

    return array(
        'url'      => $left_exists ? 'edit_user.php?id=' . $left_id : 'view_users.php',
        'user_id'  => $left_exists ? $left_id : 0,
        'username' => (string) ($_SESSION['sessionusername'] ?? ''),
    );
}
/**
 * Which remember-me tokens a sign-out revokes, and whether it clears the
 * browser's sign-in cookie. Pure.
 *
 * The session's own binding (pg_session_bind_token()) is revoked when it is
 * the signed-in account's: a browser that stopped sending the cookie keeps no
 * live row behind. The cookie's token only when its validator verified, so a
 * selector typed into a cookie revokes nobody's device. After "log in as" the
 * cookie is the operator's own and stays, unless it names the session's
 * binding (a token minted for the account left).
 *
 * @param string $cookie_selector the selector of the sign-in cookie
 * @param int    $cookie_owner    pg_auth_token_verify() of the cookie, 0 when not asked or refused
 * @param string $bound_selector  $_SESSION['software']['auth_selector']
 * @param int    $bound_user      $_SESSION['software']['auth_user_id']
 * @param int    $session_user    $_SESSION['sessionuserid']
 * @param bool   $login_as        the session was opened with "log in as"
 * @return array{revoke: string[], clear_cookie: bool}
 */
function pg_logout_token_plan($cookie_selector, $cookie_owner, $bound_selector, $bound_user, $session_user, $login_as)
{
    $cookie_selector = (string) $cookie_selector;
    $bound_selector = (string) $bound_selector;
    $session_user = (int) $session_user;
    $revoke = array();

    if (preg_match('/^[a-f0-9]{24}$/', $bound_selector) && ($session_user > 0) && ((int) $bound_user === $session_user)) {
        $revoke[] = $bound_selector;
    }

    if (!$login_as && ((int) $cookie_owner > 0) && preg_match('/^[a-f0-9]{24}$/', $cookie_selector)
        && !in_array($cookie_selector, $revoke, true)) {
        $revoke[] = $cookie_selector;
    }

    return array(
        'revoke'       => $revoke,
        'clear_cookie' => !$login_as || (($cookie_selector !== '') && in_array($cookie_selector, $revoke, true)),
    );
}

// Writes the e-mail addresses among a form's named fields in their one
// spelling (pg_email_one_spelling()), a user name that is one included: it
// signs in as an address does. liveform does it for a posted form; a form a
// caller filled itself (the storefront API) comes here as it was given.
function pg_liveform_email_spelling($form, array $fields)
{
    foreach ($fields as $field) {
        $value = $form->get_field_value($field);

        if (is_string($value) && (($address = pg_email_one_spelling($value)) !== $value)) {
            $form->assign_field_value($field, $address);
        }
    }
}

// The username can either be a username or email address for a user.
function validate_username($username)
{
    $query = "SELECT user_id FROM user WHERE (" . pg_email_address_sql('user_username', $username) . ") OR (" . pg_email_address_sql('user_email', $username) . ")";
    $result = db_q($query) or output_error(lang('Query failed'));
    if (mysqli_num_rows($result) > 0) {
        return true;
    } else {
        return false;
    }
}
// checks that user is logged in and returns array with user information
function validate_user()
{
    // Schema behind the code: to the upgrade, before anything below runs on
    // tables that are not there yet. See pg_require_current_schema().
    pg_require_current_schema();

    // The session id is the credential now, so there is no password in the
    // session to re-check. No signed-in user -> send to the login screen.
    if ((!isset($_SESSION['sessionuserid'])) || ($_SESSION['sessionuserid'] === '')) {
        include_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
        $liveform = new liveform('login');
        $liveform->mark_error('', lang('You have not logged in, or your session has expired. Please login.'));

        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/index.php?send_to=' . urlencode(get_request_uri()));
        exit();
    }
    $query = "SELECT * FROM user WHERE user_id = ?";
    $result = db_q($query, array((string) (int) $_SESSION['sessionuserid'])) or output_error(lang('Query failed'));
    $row = mysqli_fetch_array($result);
    $num_rows = mysqli_num_rows($result);
    // The account was deleted or disabled under a live session: clear it and
    // send back to the login screen, the same end state the old invalid-login
    // branch reached.
    if (($num_rows == 0) || pg_user_is_disabled($row)) {
        $logged_in_as_different_user = $_SESSION['software']['logged_in_as_different_user'] ?? false;
        session_unset();
        session_destroy();
        pg_session_end_clear_cache();
        if ($logged_in_as_different_user == false) {
            pg_sign_in_cookie_clear();
        }
        output_error('<a href="javascript:history.go(-1)">' . lang('Invalid login') . '</a>');
    }
    // An installation that still owes its last steps: to the installer first.
    pg_require_owed_install_run($row);
    // A panel screen opened as a page ends the site toolbar's remembered open
    // state, or the next visit to the site comes up with the bar open.
    if (pg_site_toolbar_state_ends($_SERVER['SCRIPT_NAME'] ?? '', $_SERVER['HTTP_SEC_FETCH_DEST'] ?? '')) {
        $_SESSION['software']['toolbar_enabled'] = false;
    }
    // initialize variables
    $user_id = $row['user_id'];
    $user_username = $row['user_username'];
    $user_email = $row['user_email'];
    $user_password = $row['user_password'];
    $user_role = $row['user_role'];
    $user_manage_contacts = $row['user_manage_contacts'];
    $user_manage_visitors = $row['user_manage_visitors'];
    $user_manage_ecommerce = $row['user_manage_ecommerce'];
    $user_view_card_data = $row['user_view_card_data'];
    $manage_ecommerce_reports = $row['manage_ecommerce_reports'];
    $manage_erp = $row['manage_erp'] ?? 0;
    $manage_erp_cash = $row['manage_erp_cash'] ?? 0;
    $manage_erp_settings = $row['manage_erp_settings'] ?? 0;
    $manage_erp_readonly = $row['manage_erp_readonly'] ?? 0;
    $manage_packing = $row['manage_packing'] ?? 0;
    $manage_workspace = $row['manage_workspace'] ?? 0;
    $manage_workspace_assign = $row['manage_workspace_assign'] ?? 0;
    $manage_workspace_board = $row['manage_workspace_board'] ?? 0;
    $manage_workspace_settings = $row['manage_workspace_settings'] ?? 0;
    $user_set_offline_payment = $row['user_set_offline_payment'];
    $user_create_pages = $row['user_create_pages'];
    $user_delete_pages = $row['user_delete_pages'];
    $user_manage_forms = $row['user_manage_forms'];
    $user_manage_calendars = $row['user_manage_calendars'];
    $user_publish_calendar_events = $row['user_publish_calendar_events'];
    $user_manage_emails = $row['user_manage_emails'];
    $user_home = $row['user_home'];
    $user_set_page_type_email_a_friend = $row['user_set_page_type_email_a_friend'];
    $user_set_page_type_folder_view = $row['user_set_page_type_folder_view'];
    $user_set_page_type_photo_gallery = $row['user_set_page_type_photo_gallery'];
    $user_set_page_type_custom_form = $row['user_set_page_type_custom_form'];
    $user_set_page_type_custom_form_confirmation = $row['user_set_page_type_custom_form_confirmation'];
    $user_set_page_type_form_list_view = $row['user_set_page_type_form_list_view'];
    $user_set_page_type_form_item_view = $row['user_set_page_type_form_item_view'];
    $user_set_page_type_form_view_directory = $row['user_set_page_type_form_view_directory'];
    $user_set_page_type_calendar_view = $row['user_set_page_type_calendar_view'];
    $user_set_page_type_calendar_event_view = $row['user_set_page_type_calendar_event_view'];
    $user_set_page_type_catalog = $row['user_set_page_type_catalog'];
    $user_set_page_type_catalog_detail = $row['user_set_page_type_catalog_detail'];
    $user_set_page_type_express_order = $row['user_set_page_type_express_order'];
    $user_set_page_type_order_form = $row['user_set_page_type_order_form'];
    $user_set_page_type_shopping_cart = $row['user_set_page_type_shopping_cart'];
    $user_set_page_type_shipping_address_and_arrival = $row['user_set_page_type_shipping_address_and_arrival'];
    $user_set_page_type_shipping_method = $row['user_set_page_type_shipping_method'];
    $user_set_page_type_billing_information = $row['user_set_page_type_billing_information'];
    $user_set_page_type_order_preview = $row['user_set_page_type_order_preview'];
    $user_set_page_type_order_receipt = $row['user_set_page_type_order_receipt'];
    $user_reward_points = $row['user_reward_points'];
    if ($user_manage_contacts == 'yes') {
        $user_manage_contacts = true;
    } else {
        $user_manage_contacts = false;
    }
    if ($user_manage_visitors == 'yes') {
        $user_manage_visitors = true;
    } else {
        $user_manage_visitors = false;
    }
    if ($user_manage_ecommerce == 'yes') {
        $user_manage_ecommerce = true;
    } else {
        $user_manage_ecommerce = false;
    }
    if ($user_manage_forms == 'yes') {
        $user_manage_forms = true;
    } else {
        $user_manage_forms = false;
    }
    if ($user_manage_calendars == 'yes') {
        $user_manage_calendars = true;
    } else {
        $user_manage_calendars = false;
    }
    if ($user_publish_calendar_events == 'yes') {
        $user_publish_calendar_events = true;
    } else {
        $user_publish_calendar_events = false;
    }
    if ($user_manage_emails == 'yes') {
        $user_manage_emails = true;
    } else {
        $user_manage_emails = false;
    }
    // convert integer database values to boolean values for newer fields
    settype($user_view_card_data, 'boolean');
    settype($manage_ecommerce_reports, 'boolean');
    settype($manage_erp, 'boolean');
    settype($manage_erp_cash, 'boolean');
    settype($manage_erp_settings, 'boolean');
    settype($manage_erp_readonly, 'boolean');
    settype($manage_packing, 'boolean');
    settype($manage_workspace, 'boolean');
    settype($manage_workspace_assign, 'boolean');
    settype($manage_workspace_board, 'boolean');
    settype($manage_workspace_settings, 'boolean');
    settype($user_set_offline_payment, 'boolean');
    settype($user_create_pages, 'boolean');
    settype($user_delete_pages, 'boolean');
    settype($user_set_page_type_email_a_friend, 'boolean');
    settype($user_set_page_type_folder_view, 'boolean');
    settype($user_set_page_type_photo_gallery, 'boolean');
    settype($user_set_page_type_custom_form, 'boolean');
    settype($user_set_page_type_custom_form_confirmation, 'boolean');
    settype($user_set_page_type_form_list_view, 'boolean');
    settype($user_set_page_type_form_item_view, 'boolean');
    settype($user_set_page_type_form_view_directory, 'boolean');
    settype($user_set_page_type_calendar_view, 'boolean');
    settype($user_set_page_type_calendar_event_view, 'boolean');
    settype($user_set_page_type_catalog, 'boolean');
    settype($user_set_page_type_catalog_detail, 'boolean');
    settype($user_set_page_type_express_order, 'boolean');
    settype($user_set_page_type_order_form, 'boolean');
    settype($user_set_page_type_shopping_cart, 'boolean');
    settype($user_set_page_type_shipping_address_and_arrival, 'boolean');
    settype($user_set_page_type_shipping_method, 'boolean');
    settype($user_set_page_type_billing_information, 'boolean');
    settype($user_set_page_type_order_preview, 'boolean');
    settype($user_set_page_type_order_receipt, 'boolean');
    $user = array(
        "id" => $user_id,
        "username" => $user_username,
        "email_address" => $user_email,
        "role" => $user_role,
        "manage_contacts" => $user_manage_contacts,
        "manage_visitors" => $user_manage_visitors,
        "manage_ecommerce" => $user_manage_ecommerce,
        "view_card_data" => $user_view_card_data,
        "manage_ecommerce_reports" => $manage_ecommerce_reports,
        "manage_erp" => $manage_erp,
        "manage_erp_cash" => $manage_erp_cash,
        "manage_erp_settings" => $manage_erp_settings,
        "manage_erp_readonly" => $manage_erp_readonly,
        "manage_packing" => $manage_packing,
        "manage_workspace" => $manage_workspace,
        "manage_workspace_assign" => $manage_workspace_assign,
        "manage_workspace_board" => $manage_workspace_board,
        "manage_workspace_settings" => $manage_workspace_settings,
        "set_offline_payment" => $user_set_offline_payment,
        "create_pages" => $user_create_pages,
        "delete_pages" => $user_delete_pages,
        "manage_forms" => $user_manage_forms,
        "manage_calendars" => $user_manage_calendars,
        "publish_calendar_events" => $user_publish_calendar_events,
        "manage_emails" => $user_manage_emails,
        "home" => $user_home,
        'set_page_type_email_a_friend' => $user_set_page_type_email_a_friend,
        'set_page_type_folder_view' => $user_set_page_type_folder_view,
        'set_page_type_photo_gallery' => $user_set_page_type_photo_gallery,
        'set_page_type_custom_form' => $user_set_page_type_custom_form,
        'set_page_type_custom_form_confirmation' => $user_set_page_type_custom_form_confirmation,
        'set_page_type_form_list_view' => $user_set_page_type_form_list_view,
        'set_page_type_form_item_view' => $user_set_page_type_form_item_view,
        'set_page_type_form_view_directory' => $user_set_page_type_form_view_directory,
        'set_page_type_calendar_view' => $user_set_page_type_calendar_view,
        'set_page_type_calendar_event_view' => $user_set_page_type_calendar_event_view,
        'set_page_type_catalog' => $user_set_page_type_catalog,
        'set_page_type_catalog_detail' => $user_set_page_type_catalog_detail,
        'set_page_type_express_order' => $user_set_page_type_express_order,
        'set_page_type_order_form' => $user_set_page_type_order_form,
        'set_page_type_shopping_cart' => $user_set_page_type_shopping_cart,
        'set_page_type_shipping_address_and_arrival' => $user_set_page_type_shipping_address_and_arrival,
        'set_page_type_shipping_method' => $user_set_page_type_shipping_method,
        'set_page_type_billing_information' => $user_set_page_type_billing_information,
        'set_page_type_order_preview' => $user_set_page_type_order_preview,
        'set_page_type_order_receipt' => $user_set_page_type_order_receipt,
        "reward_points" => $user_reward_points,
        // Which guided tours this person has already watched.  The column is
        // read straight off the row that was fetched anyway, so a screen can
        // ask the question without a query of its own.  Whether the column is
        // there at all comes from the same row: a column that does not exist
        // cannot come back as a key, which saves pg_tour_ready() a SHOW
        // COLUMNS on every screen that carries a tour.
        'tours_seen' => (isset($row['tours_seen']) ? (string) $row['tours_seen'] : ''),
        'tours_ready' => (is_array($row) && array_key_exists('tours_seen', $row)),
        // "May use assistants", read off the same row so the top bar asks
        // no query for the Assistant column; null before the column exists.
        'use_assistants' => ((is_array($row) && array_key_exists('use_assistants', $row)) ? (int) $row['use_assistants'] : null)
    );
    return ($user);
}

// check that user has access to area of software
function validate_area_access($user, $minimum_role)
{
    // convert role description into number
    switch ($minimum_role) {
        case 'administrator':
            $minimum_role_num = 0;
            break;
        case 'designer':
            $minimum_role_num = 1;
            break;
        case 'manager':
            $minimum_role_num = 2;
            break;
        case 'user':
            $minimum_role_num = 3;
            break;
    }
    // if user has a user role and does not have edit rights -> output error and return false
    if (($user['role'] == 3) && (no_acl_check($user['id']) == false)) {
        log_activity(lang('access denied because user had no edit rights'), $_SESSION['sessionusername']);
        output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        return false;
    }
    // if user's role is high enough, then user has access -> return true
    if ($user['role'] <= $minimum_role_num) {
        return true;
        // else user's role is not high enough -> output error and return false
    } else {
        log_activity(lang('access denied because user attempted to access area for higher role'), $_SESSION['sessionusername']);
        output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        return false;
    }
}
function validate_contact_access($user, $contact_id)
{
    // if user has a role greater than user role, user has access, so return true
    if ($user['role'] < 3) {
        return true;
        // else user does not have a role greater than user role, so do further checks to see if user has access
    } else {
        // the contact is in one of the contact groups the user was given
        $query = "SELECT contacts_contact_groups_xref.contact_group_id

            FROM contacts_contact_groups_xref

            INNER JOIN users_contact_groups_xref ON users_contact_groups_xref.contact_group_id = contacts_contact_groups_xref.contact_group_id

            WHERE

                (contacts_contact_groups_xref.contact_id = ?)

                AND (users_contact_groups_xref.user_id = ?)

            LIMIT 1";
        $result = db_q($query, array((string) $contact_id, (string) $user['id'])) or output_error(lang('Query failed.'));

        return mysqli_num_rows($result) > 0;
    }
}
function validate_contacts_access($user, $only_return = false)
{
    // if user has a role greater than user role, return true
    if ($user['role'] < 3) {
        return true;
        // else if user has access to manage contacts
    } elseif ($user['manage_contacts'] == true) {
        // if user has access to at least one contact group, return true
        if (pg_contact_group_rights_of($user['id'])) {
            return true;
            // else user does not have access to at least one contact group
        } else {
            if ($only_return == false) {
                log_activity(lang('access denied to contacts because user did not have access to at least one contact group'), $_SESSION['sessionusername']);
                output_error(lang('Access denied') . '. ' . lang('You do not have access to contacts because you do not have access to at least one contact group') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
            }
            return false;
        }
        // else user does not have access, so return false
    } else {
        if ($only_return == false) {
            log_activity(lang('access denied to contacts'), $_SESSION['sessionusername']);
            output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }
        return false;
    }
}
/**
 * The contact group rights this request has read: of (user id => group id =>
 * true), read (when the first of them was read) and asks (ws_person_asks at
 * that time). A reading is used for PG_FOLDER_RIGHTS_SECONDS, as the folder
 * rights are, so a request that waits or a long job does not go on with a
 * right taken away meanwhile; ws_person_ask_again() ends it at once.
 *
 * @return array
 */
function &pg_contact_group_rights_kept()
{
    static $kept = array('of' => array(), 'read' => 0, 'asks' => 0);

    $now = microtime(true);
    $asks = (int) ($GLOBALS['ws_person_asks'] ?? 0);

    // A clock set back counts as time passed.
    if ((abs($now - $kept['read']) >= PG_FOLDER_RIGHTS_SECONDS) || ($kept['asks'] !== $asks)) {
        $kept = array('of' => array(), 'read' => $now, 'asks' => $asks);
    }

    return $kept;
}
/**
 * Drops the contact group rights read so far when a statement may change
 * them: one that names their table, one that takes writes back, and a lock,
 * for which another request that changed them may have been waited for.
 * pg_folder_rights_drop() passes on every statement the database helpers run.
 *
 * @param string $query
 */
function pg_contact_group_rights_drop($query)
{
    $kept = &pg_contact_group_rights_kept();

    // Nothing to drop on most requests.
    if (!$kept['of']) {
        return;
    }

    if (preg_match('/^[\s(]*(SELECT|SHOW)\b/i', $query)) {
        $drop = (stripos($query, 'GET_LOCK') !== false);
    } else {
        $drop = (preg_match('/\busers_contact_groups_xref\b|^\s*ROLLBACK\b/i', $query) === 1);
    }

    if ($drop) {
        $kept['of'] = array();
    }
}
/**
 * The contact groups given to a user, all read at once. A read that fails
 * ends the request; where it does not, the user has no group and nothing is
 * kept.
 *
 * @param int|string $user_id
 * @return array group id => true
 */
function pg_contact_group_rights_of($user_id)
{
    $user_id = pg_folder_rights_id($user_id);
    $kept = &pg_contact_group_rights_kept();

    if (isset($kept['of'][$user_id])) {
        return $kept['of'][$user_id];
    }

    $result = db_q("SELECT contact_group_id FROM users_contact_groups_xref WHERE user_id = ?", array((string) $user_id)) or output_error(lang('Query failed.'));

    if (!$result) {
        return array();
    }

    $groups = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $groups[(int) $row['contact_group_id']] = true;
    }

    if (count($kept['of']) >= PG_FOLDER_RIGHTS_USERS) {
        $kept['of'] = array();
    }

    $kept['of'][$user_id] = $groups;

    return $groups;
}
function validate_contact_group_access($user, $contact_group_id)
{
    // if user has a role greater than user role, user has access, so return true
    if ($user['role'] < 3) {
        return true;
    }

    return isset(pg_contact_group_rights_of($user['id'])[pg_folder_rights_id($contact_group_id)]);
}
/**
 * Gate for the ERP screens.
 *
 * Two questions, answered in order: is the module switched on for this site at
 * all, and may this person see it. A module that is off gets the operator sent
 * to the setting that turns it on rather than a flat refusal - refusing to
 * explain why a screen is missing is how a feature gets reported as broken.
 *
 * @param array  $user
 * @param string $area  '', 'cash' or 'settings'; for the read-only right also
 *                      'read' (a form that only reads), 'accountant' (the
 *                      accountant's pack) and 'write' (a change made without
 *                      a form)
 * @return bool
 */
function validate_erp_access($user, $area = '')
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        $liveform_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_settings_return_url('accounting', 'pgset-erp');
        output_error(lang('The ERP module is not switched on.') . ' <a href="' . h($liveform_url) . '">' . lang('Settings') . '</a>');
        return false;
    }

    $allowed = ($user['role'] < 3) || !empty($user['manage_erp']);

    if ($allowed && ($area === 'cash')) {
        $allowed = ($user['role'] < 3) || !empty($user['manage_erp_cash']);
    }

    if ($allowed && ($area === 'settings')) {
        $allowed = ($user['role'] < 3) || !empty($user['manage_erp_settings']);
    }

    // The accountant's right (manage_erp_readonly): the books to read and the
    // packs to take away, nothing to change. Every ERP form reaches this gate
    // before its screen acts on it, so a sent form is refused here; the few
    // screens whose forms only read (an export, the accountant's pack) say so
    // with their area. 'write' is a request that changes something without a
    // form, such as running a job by hand.
    if ($allowed && ((int) $user['role'] >= 3) && !empty($user['manage_erp_readonly'])) {
        $posting = (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST');

        if (in_array($area, array('settings', 'write'), true) || ($posting && !in_array($area, array('read', 'accountant'), true))) {
            log_activity(lang('access denied to erp'), $_SESSION['sessionusername']);
            output_error(lang('Your account can read the ERP but not change anything in it.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');

            return false;
        }
    }

    if ($allowed) {
        return true;
    }

    log_activity(lang('access denied to erp'), $_SESSION['sessionusername']);
    output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');

    return false;
}

function validate_ecommerce_access($user)
{
    // if user has a role greater than user role OR user has access to manage e-commerce, return true
    if ($user['role'] < 3 || $user['manage_ecommerce'] == true) {
        return true;
        // else user does not have access, so return false
    } else {
        log_activity(lang('access denied to commerce'), $_SESSION['sessionusername']);
        output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        return false;
    }
}
// Used by the order report & shipping report screens to verify that the user
// has access.
function validate_ecommerce_report_access()
{
    if (!USER_LOGGED_IN or ((USER_ROLE == 3) and !USER_MANAGE_ECOMMERCE_REPORTS)) {
        log_activity(lang('access denied to commerce reports'));
        output_error(lang('Access denied') . '.');
    }
}
function validate_forms_access($user)
{
    // if user has a role greater than user role OR user has access to manage forms, return true
    if ($user['role'] < 3 || $user['manage_forms'] == true) {
        return true;
        // else user does not have access, so return false
    } else {
        log_activity(lang('access denied to forms'), $_SESSION['sessionusername']);
        output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        return false;
    }
}
function validate_visitors_access($user)
{
    // if user has a role greater than user role OR user has access to manage visitors, return true
    if ($user['role'] < 3 || $user['manage_visitors'] == true) {
        return true;
        // else user does not have access, so return false
    } else {
        output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        return false;
    }
}
function validate_calendars_access($user, $only_return = false)
{
    // if user has a role greater than user role, return true
    if ($user['role'] < 3) {
        return true;
        // else if user has access to manage calendars
    } elseif ($user['manage_calendars'] == true) {
        // check if user has access to at least one calendar
        $query = "SELECT count(*)

            FROM users_calendars_xref

            WHERE user_id = ?";
        $result = db_q($query, array((string) $user['id'])) or output_error(lang('Query failed.'));
        $row = mysqli_fetch_row($result);
        // if user has access to at least one calendar, return true
        if ($row[0] > 0) {
            return true;
            // else user does not have access to at least one calendar
        } else {
            if ($only_return == false) {
                log_activity(lang('access denied to calendars because user did not have access to at least one calendar'), $_SESSION['sessionusername']);
                output_error(lang('Access denied') . '. ' . lang('You do not have access to calendars because you do not have access to at least one calendar.') . '<a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
            }
            return false;
        }
        // else user does not have access, so return false
    } else {
        if ($only_return == false) {
            log_activity(lang('access denied to calendars'), $_SESSION['sessionusername']);
            output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }
        return false;
    }
}
function validate_calendar_access($calendar_id)
{
    // if user has a role greater than user role, user has access, so return true
    if (USER_ROLE < 3) {
        return true;
        // else user does not have a role greater than user role, so do further checks to see if user has access
    } else {
        // check to see if user has access to calendar
        $query = "SELECT user_id

            FROM users_calendars_xref

            WHERE

                (user_id = ?)

                AND (calendar_id = ?)";
        $result = db_q($query, array((string) USER_ID, (string) $calendar_id)) or output_error(lang('Query failed.'));
        // if user has access to calendar, return true
        if (mysqli_num_rows($result) > 0) {
            return true;
            // else user does not have access to calendar, so return false
        } else {
            return false;
        }
    }
}
function validate_calendar_event_access($calendar_event_id)
{
    // if user has a role greater than user role, user has access, so return true
    if (USER_ROLE < 3) {
        return true;
        // else user does not have a role greater than user role, so do further checks to see if user has access
    } else {
        // get all calendars that this event is in
        $query = "SELECT calendar_id

            FROM calendar_events_calendars_xref

            WHERE calendar_event_id = ?";
        $result = db_q($query, array((string) $calendar_event_id)) or output_error(lang('Query failed.'));
        $selected_calendars = array();
        // loop through all selected calendars in order to build array
        while ($row = mysqli_fetch_assoc($result)) {
            $selected_calendars[] = $row['calendar_id'];
        }
        // loop through all selected calendars in order to determine if user has access to any calendars that this calendar event is in
        foreach ($selected_calendars as $calendar_id) {
            // if user has access to calendar, then user has access to calendar event, so return true
            if (validate_calendar_access($calendar_id) == true) {
                return true;
            }
        }
        // if we have gotten here then the user does not have access to any calendars that calendar event is in, so return false
        return false;
    }
}
// Whether a person has the campaign right: any role above the user role, or
// the right to manage e-mails. $user is a validate_user() array, whose rights
// are booleans. Pure.
function pg_user_email_access($user)
{
    return ($user['role'] < 3) || ($user['manage_emails'] == true);
}
function validate_email_access($user)
{
    // if user has a role greater than user role OR user has access to manage emails, return true
    if (pg_user_email_access($user)) {
        return true;
        // else user does not have access, so return false
    } else {

        log_activity(lang('access denied to e-mail page'), $_SESSION['sessionusername']);
        output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        return false;
    }
}
function check_folder_access_in_array($folder_id, $folders_that_user_has_access_to)
{
    global $user;
    // if user has a role that is greater than a basic user or user has access to folder, then return true
    if (((isset($user['role']) == true) && ($user['role'] < 3)) || (in_array($folder_id, $folders_that_user_has_access_to) == true)) {
        // but for a Workspace folder whose files they may not open
        if (!function_exists('pg_folder_hidden')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');
        }
        return !pg_folder_hidden($folder_id);
        // else user does not have access
    } else {
        return false;
    }
}
function get_folders_that_user_has_access_to($user_id)
{
    // get folders with access set that user has access to
    $folders_with_access_set = array();
    $query = "SELECT aclfolder_folder as folder_id

        FROM aclfolder

        WHERE

            (aclfolder_user = ?)

            AND (aclfolder_rights = '2')";
    $result = db_q($query, array((string) $user_id)) or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) {
        $folders_with_access_set[] = $row['folder_id'];
    }
    // get all folders
    $folders = array();
    $query = "SELECT

            folder_id as id,

            folder_parent as parent_folder_id

        FROM folder";
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) {
        $folders[] = $row;
    }
    $folders_that_user_has_access_to = array();
    // loop through all folders with access set
    foreach ($folders_with_access_set as $folder_id) {
        // add folder to folders that user has access to
        $folders_that_user_has_access_to[] = $folder_id;
        // add child folders to folders that user has access to
        $folders_that_user_has_access_to = array_merge($folders_that_user_has_access_to, get_child_folders($folder_id, $folders));
    }
    // remove duplicate folders from array
    $folders_that_user_has_access_to = array_unique($folders_that_user_has_access_to);
    // but for the Workspace folders whose files they may not open
    if (!function_exists('pg_folder_hidden')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');
    }
    if (array_intersect_key(array_flip($folders_that_user_has_access_to), pg_folder_rooms())) {
        $folders_that_user_has_access_to = array_values(array_diff($folders_that_user_has_access_to, pg_folders_hidden_ids(array('id' => (int) $user_id))));
    }
    return $folders_that_user_has_access_to;
}
function get_child_folders($folder_id, $folders)
{
    $child_folders = array();
    // loop through all folders
    foreach ($folders as $folder) {
        // if folder is a child, then add folder to array
        if ($folder['parent_folder_id'] == $folder_id) {
            $child_folders[] = $folder['id'];
            $child_folders = array_merge($child_folders, get_child_folders($folder['id'], $folders));
        }
    }
    return $child_folders;
}

// get_child_folders() without the Recycle Bin: the bin folder and every
// folder below it are left out, so a gallery or a listing whose top is the
// site's root never reaches deleted folders. A $bin_id of 0 (no bin) gives
// the same answer as get_child_folders().
function pg_child_folders_outside_bin($folder_id, $folders, $bin_id)
{
    $bin_id = (int) $bin_id;
    $child_folders = array();

    foreach ($folders as $folder) {
        if ($folder['parent_folder_id'] != $folder_id) {
            continue;
        }

        if (($bin_id > 0) && ((int) $folder['id'] === $bin_id)) {
            continue;
        }

        $child_folders[] = $folder['id'];
        $child_folders = array_merge($child_folders, pg_child_folders_outside_bin($folder['id'], $folders, $bin_id));
    }

    return $child_folders;
}

// Determine whether this server hosts the site.
// Checks hostname(s) and server IP against known values.
// Compatible with PHP 7.1 - 8.6.

function we_host()
{
    // Known hostnames / IPs for this server
    $known_hosts = array(
        'cpls43.srvpanel.com',
        '94.73.151.12'
    );
    $candidates = array();
    // gethostname() available in PHP 5.3+
    if (function_exists('gethostname')) {
        $candidates[] = gethostname();
    }
    // php_uname('n') returns node name
    $candidates[] = function_exists('php_uname') ? @php_uname('n') : ''; // disable_functions on some hosts
    // common server vars
    if (!empty($_SERVER['SERVER_NAME'])) {
        $candidates[] = preg_replace('/:\d+$/', '', $_SERVER['SERVER_NAME']);
    }
    if (!empty($_SERVER['HTTP_HOST'])) {
        $candidates[] = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST']);
    }
    if (!empty($_SERVER['SERVER_ADDR'])) {
        $server_addr = $_SERVER['SERVER_ADDR'];
    } else {
        $server_addr = null;
    }
    // normalize and filter candidates
    $candidates = array_filter(array_map('strtolower', array_unique($candidates)));
    // direct hostname check
    foreach ($candidates as $c) {
        foreach ($known_hosts as $known) {
            if (filter_var($known, FILTER_VALIDATE_IP)) {
                // skip IP here
                continue;
            }
            if ($c !== '' && stripos($c, strtolower($known)) !== false) {
                return true;
            }
        }
    }
    // check server address directly against known IPs
    if ($server_addr) {
        foreach ($known_hosts as $known) {
            if (filter_var($known, FILTER_VALIDATE_IP) && $server_addr === $known) {
                return true;
            }
        }
        // check reverse DNS for SERVER_ADDR
        $rdns = function_exists('gethostbyaddr') ? @gethostbyaddr($server_addr) : '';
        if ($rdns && stripos($rdns, 'cpls43.srvpanel.com') !== false) {
            return true;
        }
    }
    // resolve known hostnames and compare to server IP (if available)
    if ($server_addr) {
        foreach ($known_hosts as $known) {
            if (!filter_var($known, FILTER_VALIDATE_IP)) {
                $resolved = function_exists('gethostbyname') ? @gethostbyname($known) : '';
                if ($resolved && $resolved !== $known && $resolved === $server_addr) {
                    return true;
                }
            }
        }
    }
    return false;
}


function get_access_control_type_name($access_control_type)
{
    switch ($access_control_type) {
        case 'public':
            return lang('Public');
            break;
        case 'guest':
            return lang('Guest');
            break;
        case 'private':
            return lang('Private');
            break;
        case 'registration':
            return lang('Registration');
            break;
        case 'membership':
            return lang('Membership');
            break;
    }
}
// A folder's access level for a list cell: the file manager's icon for the
// level and its name for screen readers, so the cell's colour is not the only
// sign of it.
function pg_folder_access_mark($access_control_type)
{
    $icons = array(
        'public' => 'bi-people-fill',
        'guest' => 'bi-incognito',
        'registration' => 'bi-person-fill',
        'membership' => 'bi-person-vcard-fill',
        'private' => 'bi-lock-fill',
    );

    // A folder without a type of its own is stored with NULL, no array key
    // from PHP 8.6 on.
    $access_control_type = (string) $access_control_type;

    if (!isset($icons[$access_control_type])) {
        return '';
    }

    return '<i class="bi ' . $icons[$access_control_type] . ' me-1" aria-hidden="true"></i><span class="visually-hidden">' . h(get_access_control_type_name($access_control_type)) . '</span>';
}

// The folder cell of the files, pages, design files and themes lists: the
// access mark, the folder ligature and the name in a badge that wraps, so a
// long name is read in full rather than cut in a fixed-width box.
function pg_folder_list_name($folder_name, $access_control_type = '')
{
    return pg_folder_access_mark($access_control_type) . '<span class="material-icons d-inline" aria-hidden="true">folder</span><span class="badge fw-light fg-reset d-inline text-wrap text-break">' . h($folder_name) . '</span>';
}
// The option text of a folder in a filtered picker: the parents the filter
// left out lead its name ("pinegrap_cafe › private"), so folders sharing a
// name under different parents can be told apart.
function pg_folder_option_label($folder_name, $left_out_parents = array())
{
    $parts = array();

    foreach ((array) $left_out_parents as $parent_name) {
        $parts[] = (string) $parent_name;
    }

    $parts[] = (string) $folder_name;

    return implode(' › ', $parts);
}
/**
 * The Workspace's own folder (config.ws_folder_id), 0 while the Workspace
 * never made it. Read, never created: ws_root_folder_id() makes the folder
 * on first use, which a settings screen must not do.
 *
 * @return int
 */
function pg_workspace_folder_id()
{
    static $id = null;

    if ($id === null) {
        $id = (function_exists('waf_table_has_column') && waf_table_has_column('config', 'ws_folder_id'))
            ? (int) db_value("SELECT ws_folder_id FROM config")
            : 0;
    }

    return $id;
}

/**
 * Whether a folder may be a Site Settings folder choice (product images,
 * API uploads, the folder an order grants access to). Not the Workspace's
 * folder nor anything below it: its files belong to conversations, other
 * customers' guest channels and internal notes, and an order granting
 * access there would open them to every buyer. Not the Recycle Bin either.
 * 0 (nothing chosen) is allowed. Pure over the rows.
 *
 * @param int   $folder_id
 * @param array $rows      folder_id => folder_parent
 * @param int   $workspace the Workspace folder, 0 when none
 * @param int   $bin       the Recycle Bin folder, 0 when none
 * @return bool
 */
function pg_settings_folder_choice_verdict($folder_id, $rows, $workspace, $bin)
{
    $folder_id = (int) $folder_id;

    if ($folder_id <= 0) {
        return true;
    }

    return !pg_folder_in_bin_chain($rows, $folder_id, (int) $workspace)
        && !pg_folder_in_bin_chain($rows, $folder_id, (int) $bin);
}

/**
 * pg_settings_folder_choice_verdict() over the site's folders.
 *
 * @param int $folder_id
 * @return bool
 */
function pg_settings_folder_choice_ok($folder_id)
{
    $tree = pg_folder_access_tree();

    return pg_settings_folder_choice_verdict($folder_id, $tree['rows'], pg_workspace_folder_id(), $tree['bin']);
}

/**
 * The options of a Site Settings folder picker: select_folder() without the
 * Workspace's folder and what is below it. A stored folder the list leaves
 * out is added selected and marked, so the screen shows what is saved; the
 * save refuses it until another folder is chosen.
 *
 * @param int    $folder_id           the stored choice
 * @param string $access_control_type as select_folder()
 * @return string
 */
function pg_settings_select_folder($folder_id, $access_control_type = '')
{
    $folder_id = (int) $folder_id;
    $output = select_folder($folder_id, 0, pg_workspace_folder_id(), 0, array(), array(), $access_control_type);

    if (($folder_id > 0) && !pg_settings_folder_choice_ok($folder_id)) {
        $output .= '<option value="' . $folder_id . '" selected>' . h(pg_folder_shown_name($folder_id)) . ' ' . lang('(no longer offered)') . '</option>';
    }

    return $output;
}

/**
 * A stored folder's name for a picker's option: its number where the File
 * Manager keeps the folder from this person.
 *
 * @param int $folder_id
 * @return string
 */
function pg_folder_shown_name($folder_id)
{
    if (!function_exists('pg_folder_hidden')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');
    }

    return pg_folder_hidden($folder_id) ? '#' . (int) $folder_id
        : (string) db_value("SELECT folder_name FROM folder WHERE folder_id = '" . (int) $folder_id . "'");
}

/**
 * Whether a page picker leaves a folder out: the Workspace's folder and what
 * is below it. A page is never filed under the Workspace; the Recycle Bin is
 * left to select_folder() as before.
 *
 * @param int   $folder_id
 * @param array $rows      folder_id => array('folder_parent' => …)
 * @param int   $workspace the Workspace's folder, 0 when there is none
 * @return bool
 */
function pg_page_folder_left_out($folder_id, $rows, $workspace)
{
    return ((int) $folder_id > 0) && pg_folder_in_bin_chain($rows, (int) $folder_id, (int) $workspace);
}

/**
 * pg_page_folder_left_out() over the site's folders, for every write that
 * files a page somewhere. A folder made after the request read the tree (a
 * folder's copy) is not in it, so its parents are asked for up to one that is.
 *
 * @param int $folder_id
 * @return bool
 */
function pg_page_folder_in_workspace($folder_id)
{
    $workspace = (int) pg_workspace_folder_id();

    if ($workspace <= 0) {
        return false;
    }

    $rows = pg_folder_access_tree()['rows'];
    $current = (int) $folder_id;

    while (($current > 0) && !isset($rows[$current])) {
        $rows[$current] = array('folder_parent' => (int) db_value("SELECT folder_parent FROM folder WHERE folder_id = '" . $current . "'"));
        $current = $rows[$current]['folder_parent'];
    }

    return pg_page_folder_left_out($folder_id, $rows, $workspace);
}

/**
 * Whether moving a folder would put a page into the Workspace's folder: it
 * comes from outside and it, or a folder below it, holds one.
 *
 * @param int $folder_id the folder that moves
 * @param int $target_id its new parent
 * @return bool
 */
function pg_folder_brings_pages($folder_id, $target_id)
{
    if (!pg_page_folder_in_workspace($target_id) || pg_page_folder_in_workspace($folder_id)) {
        return false;
    }

    $rows = pg_folder_access_tree()['rows'];
    $ids = array((int) $folder_id);

    foreach (array_keys($rows) as $id) {
        if (pg_folder_in_bin_chain($rows, $id, (int) $folder_id)) {
            $ids[] = (int) $id;
        }
    }

    return (int) db_value("SELECT COUNT(*) FROM page WHERE page_folder IN (" . implode(',', array_unique($ids)) . ")") > 0;
}

/**
 * What every refusal of a page in the Workspace's folder says.
 *
 * @return string
 */
function pg_page_workspace_text()
{
    return lang('A page cannot be placed in the Workspace folder. Please select another folder.');
}

/**
 * A folder picker's options with the stored folder kept when it is in the
 * Recycle Bin. select_folder() leaves the bin and every folder in it out, so
 * the browser would select the first folder and a Save that changed only
 * another field would move the item out of the bin. The folder is appended
 * selected and marked "(in the Recycle Bin)"; the save keeps it only while it
 * is the stored one. Pure.
 *
 * @param string $options_html   the <option> tags select_folder() gave
 * @param int    $folder_id      the stored folder, 0 for none
 * @param string $name           that folder's name
 * @param array  $bin_folder_ids the Recycle Bin and every folder inside it
 * @return string
 */
function pg_folder_options_keep_binned($options_html, $folder_id, $name, array $bin_folder_ids)
{
    $folder_id = (int) $folder_id;

    if (
        ($folder_id <= 0)
        || !in_array($folder_id, array_map('intval', $bin_folder_ids), true)
        || (strpos($options_html, '<option value="' . $folder_id . '"') !== false)
    ) {
        return $options_html;
    }

    // A folder sent to the bin is stored under a parked name.
    $name = pg_row_own_name($name, $folder_id);

    return $options_html . '<option value="' . $folder_id . '" selected>' . h(trim($name . ' ' . lang('(in the Recycle Bin)'))) . '</option>';
}

/**
 * Whether a page or file was sent to the Recycle Bin itself, by the folder
 * it is stored in: such a row sits in the bin folder, under a parked name
 * ("pgbin_<id>_...") and with a recycle_bin record, so a save of its folder
 * alone would put it on the site under that name. Only a restore, or the
 * File Manager's move, takes it out. One carried in with its folder sits in
 * that folder under its own name and has no record of its own. Pure.
 *
 * @param mixed $folder_id the folder the row is stored in
 * @param int   $bin_id    the Recycle Bin folder, 0 when there is none
 * @return bool
 */
function pg_folder_holds_binned_row($folder_id, $bin_id)
{
    return ((int) $bin_id > 0) && ((int) $folder_id === (int) $bin_id);
}

/**
 * A folder's, page's or file's own name: the stored one without the prefix
 * the Recycle Bin parked it under (pg_explorer_own_name()), for screens that
 * do not load the File Manager.
 *
 * @param string $name the stored name
 * @param int    $id   the row's id
 * @return string
 */
function pg_row_own_name($name, $id)
{
    require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

    return pg_explorer_own_name($name, $id);
}

/**
 * The name a page or file is shown under on its edit screens. A row sent to
 * the Recycle Bin itself is stored under a parked name ("pgbin_<id>_...") and
 * is shown under its own, the name a restore gives back. Any other row's name
 * is the stored one.
 *
 * @param string $name      the stored name
 * @param int    $id        the page's or file's id
 * @param mixed  $folder_id the folder the row is stored in
 * @param int    $bin_id    the Recycle Bin folder, 0 when there is none
 * @return string
 */
function pg_row_shown_name($name, $id, $folder_id, $bin_id)
{
    return pg_folder_holds_binned_row($folder_id, $bin_id) ? pg_row_own_name($name, $id) : (string) $name;
}

/**
 * Whether a save asks for another name for a row in the Recycle Bin. Its own
 * name, which its form shows, and the parked one both mean no change; the
 * save then writes the stored name again, never the typed one.
 *
 * @param string $typed     the posted name
 * @param string $stored    the stored name
 * @param int    $id        the page's or file's id
 * @param mixed  $folder_id the folder the row is stored in
 * @param int    $bin_id    the Recycle Bin folder, 0 when there is none
 * @return bool false for a row that is not in the bin itself
 */
function pg_binned_row_renamed($typed, $stored, $id, $folder_id, $bin_id)
{
    if (!pg_folder_holds_binned_row($folder_id, $bin_id)) {
        return false;
    }

    $typed = trim((string) $typed);

    return ($typed !== trim((string) $stored)) && ($typed !== trim(pg_row_shown_name($stored, $id, $folder_id, $bin_id)));
}

/**
 * The options of the Folder field of such a page or file: the bin alone,
 * selected, as the save takes no other folder. Pure.
 *
 * @param int $bin_id the Recycle Bin folder
 * @return string
 */
function pg_folder_options_bin_only($bin_id)
{
    return '<option value="' . (int) $bin_id . '" selected>' . h(lang('Recycle Bin')) . '</option>';
}

/**
 * The options of a page folder picker (Add Page, Edit Page, the Pages
 * list's move picker): select_folder() without the Workspace's folder and
 * what is below it. A page already filed there keeps its folder, added
 * selected and marked, so the stored value is shown and not rewritten.
 *
 * A page already in the Recycle Bin, or in a folder inside it, keeps that
 * folder when $stored_folder_id names it (Edit Page), so a Save that changes
 * another field does not bring the page out of the bin. A page sent to the
 * bin itself is offered the bin alone: it leaves by a restore.
 *
 * @param int $folder_id        the choice to select, 0 for none
 * @param int $stored_folder_id the folder the page is in, 0 on a new page
 * @return string
 */
function pg_page_select_folder($folder_id = 0, $stored_folder_id = 0)
{
    $folder_id = (int) $folder_id;
    $bin_id = (int) pg_recycle_bin_folder_id();

    if (pg_folder_holds_binned_row($stored_folder_id, $bin_id)) {
        return pg_folder_options_bin_only($bin_id);
    }

    $workspace = (int) pg_workspace_folder_id();
    $output = select_folder($folder_id, 0, $workspace);

    if (($folder_id > 0) && ($folder_id === (int) $stored_folder_id)) {
        $output = pg_folder_options_keep_binned(
            $output,
            $folder_id,
            (string) db_value("SELECT folder_name FROM folder WHERE folder_id = '" . $folder_id . "'"),
            pg_recycle_bin_folder_ids()
        );
    }

    if (($folder_id > 0) && ($workspace > 0)) {
        $tree = pg_folder_access_tree();

        if (pg_page_folder_left_out($folder_id, $tree['rows'], $workspace)) {
            $output .= '<option value="' . $folder_id . '" selected>' . h(pg_folder_shown_name($folder_id)) . ' ' . lang('(no longer offered)') . '</option>';
        }
    }

    return $output;
}

// You can pass the access control type in order to limit the folders to those with that type of access control.
// $left_out_parents holds the names of the parents above this level that the
// access type filter did not print; the next printed folder carries them.
function select_folder($folder_id = 0, $parent_folder_id = 0, $excluded_folder_id = 0, $level = 0, $folders = array(), $folders_that_user_has_access_to = array(), $access_control_type = '', $left_out_parents = array())
{
    global $user;
    $output = '';
    // if this is the first time this function has run, then get folders and folders that user has has access to
    if ($parent_folder_id == 0) {
        // get all folders
        $query = "SELECT
                folder_id as id,
                folder_name as name,
                folder_parent as parent_folder_id,
                folder_archived as archived,
                folder_access_control_type as folder_access_control
            FROM folder

            ORDER BY folder_level, folder_order, folder_name";
        $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
        $recycle_bin_folder_id = pg_recycle_bin_folder_id();
        if (!function_exists('pg_folder_hidden')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');
        }
        while ($row = mysqli_fetch_assoc($result)) {
            // Nor is a Workspace folder whose files this person may not open.
            if (pg_folder_hidden($row['id'])) {
                continue;
            }
            // The Recycle Bin is not a destination. Skipping its row also
            // skips everything inside it: a binned folder is only reachable
            // through the bin as its parent.
            if (($recycle_bin_folder_id > 0) && ($row['id'] == $recycle_bin_folder_id)) {
                continue;
            }
            $folders[] = $row;
        }
        // if user is a basic user, then get folders that user has access to
        if ($user['role'] == 3) {
            $folders_that_user_has_access_to = get_folders_that_user_has_access_to($user['id']);
        }
    }
    $child_folders = array();
    // loop through folders array in order to get all folders that are in parent folder
    foreach ($folders as $folder) {
        // if the parent folder id for this folder is equal to the parent folder id, then this is a child folder, so add to array
        if ($folder['parent_folder_id'] == $parent_folder_id) {
            $child_folders[] = $folder;
        }
    }

    // loop through child folders
    foreach ($child_folders as $folder) {
        // if folder id is not equal to excluded folder id, then continue to prepare option and get child folders
        if ($folder['id'] != $excluded_folder_id) {
            // If user has access to folder, or if the folder is the selected folder,
            // and the access control type is valid, then output option for folder.
            $next_level = 0;
            $child_left_out_parents = array();
            $has_access = ((check_folder_access_in_array($folder['id'], $folders_that_user_has_access_to) == true) || ($folder['id'] == $folder_id));
            if ($has_access && (($access_control_type == '') || ($access_control_type == get_access_control_type($folder['id'])))) {
                // prepare indentation
                $indentation = '';
                for ($i = 1; $i <= $level; $i++) {
                    $indentation .= '&nbsp;&nbsp;';
                }
                $next_level = $level + 1;
                // if this folder is the selected folder, then this option should be selected
                if ($folder['id'] == $folder_id) {
                    $selected = ' selected';
                } else {
                    $selected = '';
                }
                $archived_label = '';
                // if this folder is archived, then output archived beside the folder name
                if ($folder['archived'] == '1') {
                    $archived_label = ' [' . lang('ARCHIVED') . ']';
                }
                $output_folder_class = '';
                if ($folder['folder_access_control']) {
                    $output_folder_class = 'class="' . $folder['folder_access_control'] . '"';
                }
                // output option row
                $output .= '<option value="' . $folder['id'] . '"' . $selected . ' ' . $output_folder_class . '>' . $indentation . h(pg_folder_option_label($folder['name'], $left_out_parents) . $archived_label) . '</option>';
            } elseif ($has_access && ($access_control_type != '') && ($parent_folder_id != 0)) {
                // Left out by the access type filter only: its name goes
                // before the folders printed below it. A folder the user has
                // no access to is never named, nor is the root folder, which
                // would only lead every path.
                $child_left_out_parents = $left_out_parents;
                $child_left_out_parents[] = $folder['name'];
            }
            // get options for child folders
            $output .= select_folder($folder_id, $folder['id'], $excluded_folder_id, $next_level, $folders, $folders_that_user_has_access_to, $access_control_type, $child_left_out_parents);
        }
    }
    return $output;
}
// output selection field for selecting access control for a folder
function select_access_control_type($access_control_type = '', $default = true)
{
    $output = '';
    if ($default == true) {
        $output .= '<option value="">' . lang('Default') . ' (' . lang('inherit') . ')</option>';
    }
    // let's list access control types
    $access_control_types[] = 'Public';
    $access_control_types[] = 'Guest';
    $access_control_types[] = 'Registration';
    $access_control_types[] = 'Membership';
    $access_control_types[] = 'Private';
    foreach ($access_control_types as $label => $value) {
        // if this access control type is the selected access control type, select this option
        if ((mb_strtolower($value) == mb_strtolower($access_control_type))) {
            $selected = ' selected="selected"';
        } else {
            $selected = '';
        }
        $output .= '<option value="' . mb_strtolower($value) . '"' . $selected . ' class="' . mb_strtolower($value) . '">' . lang($value) . '</option>';
    }
    return $output;
}
// outputs the form's <select> style list for selecting a style
// this function will only get non-mobile styles
function select_style($style = '', $default_label = 'Default (inherit)')
{
    $output = '';

    $output .= '<option value="0">' . h(lang($default_label)) . '</option>';
    // Visual-editor designs are not offered: a design belongs to the pages
    // it was built with, and assigning it to a folder (or to a page made in
    // the page screen) would send those pages to the visual editor with no
    // layout of their own. The one currently stored is kept in the list so
    // an existing choice is not silently dropped on save.
    $result = db_q(
        "SELECT style_id, style_name FROM style
         WHERE style_layout != 'one_column_mobile'
           AND (style_layout != 'visual_designer' OR style_id = ?)
         ORDER BY style_name", array((string) $style)) or output_error(lang('Query failed'));
    while ($row = mysqli_fetch_assoc($result)) {
        // find if style is selected
        if ($row['style_id'] == $style) {
            $selected = ' selected';
        } else {
            $selected = '';
        }
        // output option row
        $output .= '<option value="' . $row['style_id'] . '"' . $selected . '>' . h($row['style_name']) . '</option>';
    }
    return $output;
}
// create function that will get options for the mobile style pick list
function get_mobile_style_options($mobile_style_id = '', $default_label = 'Default (inherit)')
{
    $output = '<option value="0">' . h(lang($default_label)) . '</option>';
    $sql_mobile_style_filter = "";
    // If mobile is enabled in the site settings,
    // then only get styles that can be mobile styles.
    if (MOBILE == true) {
        $sql_mobile_style_filter = "WHERE (style_type = 'custom') OR (style_layout = 'one_column_mobile')";
    }
    // get all styles that might be mobile styles
    $query = "SELECT

            style_id AS id,

            style_name AS name

        FROM style

        $sql_mobile_style_filter

        ORDER BY style_name ASC";
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    $mobile_styles = mysqli_fetch_items($result);
    // loop through the mobile styles in order to prepare options
    foreach ($mobile_styles as $mobile_style) {
        // if this mobile style is the selected mobile style, then select it
        if ($mobile_style['id'] == $mobile_style_id) {
            $selected = ' selected="selected"';
            // else this mobile style is not the selected mobile style, so do not select it
        } else {
            $selected = '';
        }
        $output .= '<option value="' . $mobile_style['id'] . '"' . $selected . '>' . h($mobile_style['name']) . '</option>';
    }
    return $output;
}
// returns content for column header depending on asc or desc
function asc_or_desc($column, $type, $extras = '')
{
    $sort = isset($_GET['sort']) ? $_GET['sort'] : '';
    $order = isset($_GET['order']) ? $_GET['order'] : '';

    if ($sort == $column) {
        if ($order == 'desc') {
            return ("<a href=\"$type.php?sort=$column&order=asc$extras\" class=\"link-top-row btn btn-sm\">$column</a> <span class=\"material-icons\">keyboard_arrow_down</span>");
        } else {
            return ("<a href=\"$type.php?sort=$column&order=desc$extras\" class=\"link-top-row btn btn-sm\">$column</a> <span class=\"material-icons\">keyboard_arrow_up</span>");
        }
    } else {
        return ("<a href=\"$type.php?sort=$column$extras\" class=\"link-top-row btn btn-sm\">$column</a>");
    }
}
// return content for column heading
// $key is the value the link sorts by and $sort is compared with; it defaults
// to the heading, for screens that still keep the heading as their sort.
// $sort may instead be the list of sort levels pg_list_state() returns, for a
// screen that sorts by more than one column; pg_list_sort_heading() draws it.
function get_column_heading($column, $sort, $order, $extras = '', $key = null)
{
    if ($key === null) {
        $key = $column;
    }

    if (is_array($sort)) {
        return pg_list_sort_heading($column, $key, $sort, $extras);
    }

    if ($key == $sort) {
        if ($order == 'asc') {
            return ('<a href="' . h($_SERVER["PHP_SELF"]) . '?sort=' . h(urlencode($key)) . '&order=desc' . $extras . '" class="link-top-row btn btn-sm">' . h($column) . '</a> <span class="material-icons">keyboard_arrow_up</span></a>');
        } else {
            return ('<a href="' . h($_SERVER["PHP_SELF"]) . '?sort=' . h(urlencode($key)) . '&order=asc' . $extras . '" class="link-top-row btn btn-sm">' . h($column) . '</a> <span class="material-icons">keyboard_arrow_down</span></a>');
        }
    } else {
        return ('<a href="' . h($_SERVER["PHP_SELF"]) . '?sort=' . h(urlencode($key)) . '&order=asc' . $extras . '" class="link-top-row btn btn-sm">' . h($column) . '<span class="material-icons">unfold_more</span></a>');
    }
}
// The view tree lists only private folders, so a folder's parents that are
// not private are left out of it: they lead its label
// ("pinegrap_cafe › private") through $left_out_parents (never the root
// folder, as in select_folder()), and the indentation
// counts only the folders printed above it, as many sites hold several
// folders named 'private' under different parents.
// $expiration_dates (folder id => date as typed) refills the view tree's
// expiry fields of a form sent back unsaved; a folder without one reads the
// user's stored date.
function get_acl_folder_tree($type, $parent_folder_id = 0, $level = 0, $folders = array(), $folders_that_user_has_access_to = array(), $user_id = '', $left_out_parents = array(), $expiration_dates = array())
{
    // The view tree's expiry fields are drawn by pgDatePicker
    // (pg_fields.js), bound by backend.src.js when a box opens.
    $output = ($type == 'view' && $parent_folder_id == 0) ? pg_fields_script() : '';
    // if this is the first time this function has run, then get folders
    if ($parent_folder_id == 0) {
        // get all folders
        $query = "SELECT

                folder_id as id,

                folder_name as name,

                folder_parent as parent_folder_id

            FROM folder

            ORDER BY folder_level, folder_order, folder_name";
        $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
        $recycle_bin_folder_id = pg_recycle_bin_folder_id();
        if (!function_exists('pg_folder_hidden')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');
        }
        while ($row = mysqli_fetch_assoc($result)) {
            // Nor is a Workspace folder whose files this person may not open.
            if (pg_folder_hidden($row['id'])) {
                continue;
            }
            // Rights are never granted over the Recycle Bin; skipping its row
            // hides the binned subtree with it.
            if (($recycle_bin_folder_id > 0) && ($row['id'] == $recycle_bin_folder_id)) {
                continue;
            }
            $folders[] = $row;
        }
    }
    $child_folders = array();
    // loop through folders array in order to get all folders that are in parent folder
    foreach ($folders as $folder) {
        // if the parent folder id for this folder is equal to the parent folder id, then this is a child folder, so add to array
        if ($folder['parent_folder_id'] == $parent_folder_id) {
            $child_folders[] = $folder;
        }
    }
    // loop through child folders
    foreach ($child_folders as $folder) {
        // The depth goes to the label as a variable the stylesheet turns into
        // a start padding (.pg-perm-list in backend.src.css), so a long name's
        // wrapped line stays under its indent; spaces in the text did not.
        $indentation = ($level > 0) ? ' style="--pg-acl-depth: ' . (int) $level . '"' : '';
        $next_level = $level + 1;
        $child_left_out_parents = array();
        // if type is edit or type is view and folder is private, then output line for this folder
        $folder_is_listed = (($type == 'edit') || (($type == 'view') && (get_access_control_type($folder['id']) == 'private')));
        if (!$folder_is_listed) {
            // The root folder is never named: it would only lead every path.
            $next_level = $level;
            $child_left_out_parents = ($parent_folder_id != 0) ? array_merge($left_out_parents, array($folder['name'])) : $left_out_parents;
        }
        if ($folder_is_listed) {
            $checked = '';
            // if the user has access to this folder, then prepare to check check box
            if (in_array($folder['id'], $folders_that_user_has_access_to) == true) {
                $checked = ' checked="checked"';
            }
            $output_onclick = '';
            $output_expiration_date_container = '';
            // If the type if view, then output expiration date field.
            if ($type == 'view') {
                // No onclick: the expiry line follows the checkbox's state, and
                // backend.src.js syncs it. An inline handler would miss every
                // programmatic change ("select all" is one) and would be a
                // second mechanism doing the same job.
                $output_onclick = '';
                // Assume that the expiration date field should not be shown until we find out otherwise.
                $output_expiration_date_container_style = ' style="display: none"';
                $output_expiration_date = '';
                $output_expiration_date_style = '';
                // If the check box is checked, then show expiration date field and get expiration date if one exists.
                if (($checked != '') && isset($expiration_dates[$folder['id']])) {
                    $output_expiration_date_container_style = '';
                    $output_expiration_date = h((string) $expiration_dates[$folder['id']]);
                } elseif ($checked != '') {
                    $output_expiration_date_container_style = '';
                    // Get expiration date if one exists.
                    $expiration_date = db_value("SELECT expiration_date

                        FROM aclfolder

                        WHERE

                            (aclfolder_user = '" . escape($user_id) . "')

                            AND (aclfolder_folder = '" . $folder['id'] . "')

                            AND (aclfolder_rights = '1')");
                    // If an expiration date was found, then prepare to prefill field with value.
                    if ($expiration_date != '0000-00-00') {
                        $output_expiration_date = prepare_form_data_for_output($expiration_date, 'date');
                        // If the expiration date has expired, then make expiration date red.
                        if ($expiration_date < date('Y-m-d')) {
                            $output_expiration_date_style = '; color: red';
                        }
                    }
                }
                // Own line under the folder it belongs to, rather than trailing
                // the label: the label is as wide as the folder name plus its
                // indentation, so an inline field wraps and lands under the
                // checkbox column at any narrow width. Sizing lives in
                // backend.src.css (.pg-acl-expiry); the only inline style left
                // is the red an expired date carries, which onfocus clears.
                // Two states in one box. Closed it is a small button at the end
                // of the folder's own line, so a grant with no expiry costs no
                // height - which matters after "select all", where every row
                // would otherwise grow an empty date field. Open it wraps onto
                // its own line and shows the field. The input is in the DOM
                // either way, so it posts whatever it holds; backend.src.js
                // opens the box for a folder that already has a date.
                $output_expiration_date_container = '<span class="pg-acl-expiry" id="view_' . $folder['id'] . '_expiration_date_container"' . $output_expiration_date_container_style . '>'
                    . '<button type="button" class="pg-acl-expiry-add" aria-expanded="false"><i class="bi bi-calendar-plus"></i><span>' . h(lang('Add an expiry')) . '</span></button>'
                    . '<span class="pg-acl-expiry-field">'
                        . '<span class="pg-acl-expiry-label">' . lang('Expiration Date') . '</span>'
                        . '<input type="text" class="form-control form-control-sm pg-acl-expiry-input" id="view_' . $folder['id'] . '_expiration_date" name="view_' . $folder['id'] . '_expiration_date" value="' . $output_expiration_date . '" maxlength="10" aria-label="' . h(lang(array('string' => 'Expiration date of {var:1}', 'vars' => (string) $folder['name']))) . '"' . (($output_expiration_date_style != '') ? ' style="color: red"' : '') . ' onfocus="this.style.color = \'\'" />'
                        . '<button type="button" class="pg-acl-expiry-clear" title="' . h(lang('Remove the expiry')) . '" aria-label="' . h(lang('Remove the expiry')) . '"><i class="bi bi-x-lg"></i></button>'
                    . '</span>'
                    . '</span>';
            }
            $output .= '<div class="form-field"><input type="checkbox" name="' . $type . '_' . $folder['id'] . '" id="' . $type . '_' . $folder['id'] . '" value="1" class="check  multiselect-checkbox"' . $checked . $output_onclick . ' /><label class="" for="' . $type . '_' . $folder['id'] . '"' . $indentation . '>' . h(pg_folder_option_label($folder['name'], $left_out_parents)) . '</label>' . $output_expiration_date_container . '</div>';
        }
        // get lines for child folders
        $output .= get_acl_folder_tree($type, $folder['id'], $next_level, $folders, $folders_that_user_has_access_to, $user_id, $child_left_out_parents, $expiration_dates);
    }
    return $output;
}
// find if there is an entry for the user in the access control list to edit any folder
function no_acl_check($user_id)
{
    $result = db_q("SELECT aclfolder_user FROM aclfolder WHERE aclfolder_user = ? AND aclfolder_rights = '2'", array((string) $user_id)) or output_error(lang('Query failed'));
    if (mysqli_num_rows($result)) {
        return true;
    } else {
        return false;
    }
}
// The panel scores with a copy of these rules (assets/js/pg_password_strength.js);
// change both together.
function validate_password_strength($password)
{
    // if there are less than 10 characters then return false
    if (mb_strlen($password) < 10) {
        return false;
    }
    // if there is not a capital letter, then return false
    if (preg_match('/[A-Z]/', $password) == 0) {
        return false;
    }
    // if there are less than 2 numbers, then return false
    if (preg_match_all('/[0-9]/', $password, $matches) < 2) {
        return false;
    }
    // if there is not a non-alphanumeric character, then return false
    if (preg_match('/[^A-Za-z0-9]/', $password) == 0) {
        return false;
    }
    // if we have gotten here, then the password is strong so return true
    return true;
}
// The fewest characters a password a person chooses may have while
// "Require a strong password" (STRONG_PASSWORD) is off; on, it is the 10 of
// validate_password_strength(). Before, a site with the setting off took a
// password of any length, one character included.
function pg_password_min_length()
{
    return 8;
}

// The refusal of a password a person chooses (sign-up, membership
// activation, set password, change password, the installer's administrator),
// '' when it is accepted. Strong passwords on: the strength rules and the
// sentence the screens always gave ($strong_message). Off: the minimum
// length, counted in characters like mb_strlen(). A password that is too
// long or that matches the hint is the caller's own check.
function pg_password_refusal($password, $strong, $strong_message)
{
    $password = (string) $password;

    if ($strong) {
        return validate_password_strength($password) ? '' : (string) $strong_message;
    }

    if (mb_strlen($password) < pg_password_min_length()) {
        return lang(array('string' => 'The password must be at least {var:1} characters long.', 'vars' => (string) pg_password_min_length()));
    }

    return '';
}

// The Bootstrap 6 Strength meter for the password field with the id
// $input_id, scored by assets/js/pg_password_strength.js (load it with
// pg_password_strength_script()). $strict is "Require Strong Password"
// (STRONG_PASSWORD): on, the meter reads strong only for a password
// validate_password_strength() accepts; off, Bootstrap's default scoring only
// advises. Panel chrome only: sites run Bootstrap 5.3.8, which has no
// Strength. No data-bs-strength in the markup: Bootstrap's data API would
// start its own scoring on the element; the script sets it as levels change.
function pg_password_strength_meter($input_id, $strict)
{
    $messages = array(
        'weak' => lang('Weak'),
        'fair' => lang('Fair'),
        'good' => lang('Good'),
        'strong' => lang('Strong'),
    );

    return '<div class="strength" data-pg-strength'
        . ' data-pg-strength-input="' . h('#' . $input_id) . '"'
        . ' data-pg-strength-strict="' . ($strict ? '1' : '0') . '"'
        . ' data-pg-strength-messages="' . h(json_encode($messages)) . '">'
        . str_repeat('<div class="strength-segment"></div>', 4)
        . '</div>'
        . '<span class="strength-text" role="status" aria-live="polite"></span>';
}

// The script behind pg_password_strength_meter(), once per page.
function pg_password_strength_script()
{
    static $printed = false;

    if ($printed) {
        return '';
    }

    $printed = true;

    return '<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_password_strength.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_password_strength.js') . '" defer></script>';
}

function get_strong_password_requirements()
{
    return '
    <div>' . lang('Your password must contain at least') . ':</div>
    <ul>
        <li>' . lang(array('string' => '{var:1} characters', 'vars' => '10')) . '</li>
        <li>' . lang(array('string' => '{var:1} capital letter', 'vars' => '1')) . '</li>
        <li>' . lang(array('string' => '{var:1} numbers', 'vars' => '2')) . '</li>
        <li>' . lang(array('string' => '{var:1} non-alphanumeric character (e.g. !, $)', 'vars' => '1')) . '</li>
    </ul>';
}
// Create function that will be used to get a fake answer to store in a hidden form field
// in order to trick spammers.
function get_fake_captcha_answer($real_answer)
{
    // Get random fake answer between 0 and 18.
    $fake_answer = rand(0, 18);
    // If the fake answer happens to be the real answer, then get different fake answer.
    if ($fake_answer == $real_answer) {
        return get_fake_captcha_answer($real_answer);
        // Else the fake answer is not the real answer, so use it.
    } else {
        return $fake_answer;
    }
}
/**
 * Issue a form captcha question and keep its answer in the session.
 *
 * The hidden captcha_validation field used to carry the answer itself, only
 * thinly encoded, so a script could read it back and never look at the
 * question. It now carries a random key and nothing else; the answer stays
 * in the session under that key. One entry per rendered form, so two open
 * tabs do not cancel each other out. An entry is consumed by the first check
 * and expires after an hour; the store holds at most twenty pending
 * questions and drops the oldest first.
 *
 * The entry names the form it was drawn for ($form, "name/index"): a form
 * emptied right after it was drawn (the comment and the sign-up form) then
 * still reads as one nobody sent (pg_page_cache_session_captcha_drawn()).
 *
 * Returns the key to put in the hidden field.
 */
function pg_form_captcha_issue($answer, $form = '')
{
    $pending = array();

    if (isset($_SESSION['software']['form_captcha']) && is_array($_SESSION['software']['form_captcha'])) {
        $pending = $_SESSION['software']['form_captcha'];
    }

    $now = time();

    foreach ($pending as $key => $entry) {
        if (!is_array($entry) || !isset($entry['issued']) || (((int) $entry['issued'] + 3600) < $now)) {
            unset($pending[$key]);
        }
    }

    // Insertion order is kept, so the first key is the oldest question.
    while (count($pending) >= 20) {
        reset($pending);
        unset($pending[key($pending)]);
    }

    $key = bin2hex(random_bytes(16));

    $pending[$key] = array('answer' => (int) $answer, 'issued' => $now, 'form' => (string) $form);

    $_SESSION['software']['form_captcha'] = $pending;
    pg_captcha_questions($key);

    // The question is this visitor's: the page that prints it is never kept,
    // though the session that holds it stays anonymous until a form is sent
    // (pg_page_cache_session_captcha_drawn()).
    if (function_exists('pg_page_cache_personal')) {
        pg_page_cache_personal('captcha');
    }

    return $key;
}

/**
 * The questions this request issued: with a key, notes it, and with $drawn how
 * get_captcha_fields() printed it (html, form, answer_id) or what
 * get_captcha_info() gave a layout (key, words). A question that was only issued stays
 * null: nobody knows how it stands in the page.
 *
 * @param string|null $key
 * @param array|null  $drawn
 * @return array key => array|null
 */
function pg_captcha_questions($key = null, $drawn = null)
{
    static $questions = array();

    if ($key !== null) {
        $questions[$key] = $drawn;
    }

    return $questions;
}

/**
 * A new question for a form: its words, the key the session keeps the answer
 * under and the fake answer for the hidden field.
 *
 * @param string $form liveform "name/index"
 * @return array question, key, fake
 */
function pg_captcha_question_new($form)
{
    $first_number = rand(0, 9);
    $second_number = rand(0, 9);

    return array(
        'question' => lang(array('string' => 'What is {var:1} + {var:2} ?', 'vars' => array($first_number, $second_number))),
        'key' => pg_form_captcha_issue($first_number + $second_number, $form),
        'fake' => (string) get_fake_captcha_answer($first_number + $second_number),
    );
}

/**
 * Whether a question this session was given can still be answered for as long
 * as the values of a form count ($left seconds). Pure.
 *
 * @param mixed $pending $_SESSION['software']['form_captcha']
 * @param mixed $key
 * @param int   $now
 * @param int   $left
 * @return bool
 */
function pg_form_captcha_held($pending, $key, $now, $left = 600)
{
    return is_string($key) && is_array($pending) && isset($pending[$key]['issued'])
        && ((int) $pending[$key]['issued'] + 3600 - (int) $left >= (int) $now);
}

/**
 * Whether this visitor is asked the built-in question: the CAPTCHA is on, no
 * provider takes its place and the visitor is not staff.
 *
 * @return bool
 */
function pg_captcha_question_asked()
{
    return defined('CAPTCHA') && CAPTCHA && !pg_user_has_panel_access()
        && !(function_exists('pg_captcha_active') && is_array(pg_captcha_active()));
}

/**
 * Check a submitted answer against the question issued under $key, and
 * consume that question either way so it cannot be answered twice.
 */
function pg_form_captcha_check($key, $answer)
{
    // Somebody sent a form: from here on the session is a person's for the
    // page cache, whatever is left in it (pg_page_cache_session_anonymous()).
    $_SESSION['software']['form_sent'] = 1;

    // A key or an answer posted as a list (captcha_submitted_answer[]=) is no
    // key or answer: the string casts logged "Array to string conversion".
    $key = is_scalar($key) ? (string) $key : '';

    if (($key == '') || !isset($_SESSION['software']['form_captcha'][$key]) || !is_array($_SESSION['software']['form_captcha'][$key])) {
        return false;
    }

    $entry = $_SESSION['software']['form_captcha'][$key];

    unset($_SESSION['software']['form_captcha'][$key]);

    if (!isset($entry['answer']) || !isset($entry['issued']) || (((int) $entry['issued'] + 3600) < time())) {
        return false;
    }

    $answer = is_scalar($answer) ? trim((string) $answer) : '';

    return (preg_match('/^\d{1,2}$/', $answer) && ((int) $answer === (int) $entry['answer']));
}

/**
 * The id of the CAPTCHA answer box: captcha_submitted_answer for the first
 * CAPTCHA a page prints, numbered from the second on (two forms on one page).
 *
 * @param int $number 1 for the page's first CAPTCHA
 * @return string
 */
function pg_captcha_answer_id($number)
{
    $number = (int) $number;

    return 'captcha_submitted_answer' . (($number > 1) ? '_' . $number : '');
}

/**
 * Whether the signed-in person has work in the control panel. Staff skip the
 * CAPTCHA, the firewall's sensitive limit and the form submission limits;
 * a signed-in member answers and is counted like any visitor. The rule and
 * its cache live in waf.php (waf_user_is_staff()), which init.php loads on
 * every request; without it nobody counts as staff.
 *
 * @return bool
 */
function pg_user_has_panel_access()
{
    return function_exists('waf_user_is_staff') && waf_user_is_staff();
}

/**
 * The built-in question as it stands in a form: its hidden fields, the line
 * above it, the words as the label of the answer box, and the box.
 *
 * @param string $hidden
 * @param string $answer_id
 * @param string $words HTML
 * @param string $box
 * @param string $label more attributes of the label, a space before each
 * @return string
 */
function pg_captcha_question_html($hidden, $answer_id, $words, $box, $label = '')
{
    return $hidden . '<div class="software_captcha_label" style="font-weight: bold; margin-bottom: .5em">' . lang('To prevent spam, please tell us') . ':</div>'
        . '<label class="software_captcha_question" for="' . h($answer_id) . '"' . $label . '>' . $words . '</label>' . $box;
}

// The box the built-in question is answered in.
function pg_captcha_answer_box($liveform, $answer_id)
{
    return $liveform->output_field(array(
                        'type' => 'number',
                        'name' => 'captcha_submitted_answer',
                        'id' => $answer_id,
                        'required' => 'true',
                        'min' => '0',
                        'max' => '18',
                        'class' => 'software_input_text software_captcha_answer'
                    ));
}

/**
 * The place of a question in a page the page cache keeps: the same block
 * without a question, which assets/js/pg_form_values.js puts in when the form
 * is touched. A browser without scripts reads that the question comes after the
 * button: the page is then drawn afresh with one.
 *
 * @param array $drawn pg_captcha_questions()
 * @return string
 */
function pg_captcha_place_html(array $drawn)
{
    return pg_captcha_question_html(
        '<input type="hidden" name="captcha_correct_answer" value="" autocomplete="off"><input type="hidden" name="captcha_validation" value="" autocomplete="off">',
        $drawn['answer_id'],
        ' ' . pg_captcha_place_words(),
        pg_captcha_place_box(pg_captcha_answer_box($drawn['form'], $drawn['answer_id'])),
        ' data-pg-captcha')
        . pg_captcha_place_line();
}

// The answer box before there is a question: as it is drawn, but the form goes
// without an answer. The page's script asks for one again. Not read-only or
// disabled: a theme draws such a box another way.
function pg_captcha_place_box($box)
{
    return str_replace('<input', '<input autocomplete="off"', preg_replace('~\srequired(?:="[^"]*")?(?=[\s/>])~i', ' data-pg-required', $box));
}

// The words that stand in a question's place, with and without scripts.
function pg_captcha_place_words()
{
    return '<span class="pg-captcha-place">' . h(lang('The question appears when you start filling in the form.')) . '</span>'
        . '<noscript><style>.pg-captcha-place{display:none}</style>' . h(lang('The question comes after you press the button.')) . '</noscript>';
}

// The line behind the answer box that tells of a question in place of another.
function pg_captcha_place_line()
{
    return ' <span role="status" data-pg-captcha-changed="' . h(lang('The question has changed. Please answer the new one.')) . '"></span>';
}

function get_captcha_fields($liveform)
{
    // How many CAPTCHAs this request has printed (pg_captcha_answer_id()).
    static $captcha_count = 0;

    if (!CAPTCHA) {
        return '';
    }
    $output_captcha_fields = '';
    // A provider chosen in the Security settings (includes/fn/captcha.php)
    // replaces the question with its own widget; the honeypot stays.
    $captcha_provider = (!pg_user_has_panel_access() && function_exists('pg_captcha_active')) ? pg_captcha_active() : null;

    if (is_array($captcha_provider)) {
        $output_captcha_fields = '<div class="captcha">

                <div style="display: none">' . $liveform->output_field(array(
                        'type' => 'textarea',
                        'name' => 'body',
                        'cols' => '30',
                        'rows' => '4',
                        'class' => 'software_textarea'
                    )) . '</div>

                <div class="software_captcha_label" style="font-weight: bold; margin-bottom: .5em">' . lang('To prevent spam, please confirm you are not a robot') . '</div>
                ' . pg_captcha_widget($captcha_provider) . '

            </div>';
    // Everyone but staff answers the question (pg_user_has_panel_access()).
    } else if (!pg_user_has_panel_access()) {
        $captcha_question = pg_captcha_question_new($liveform->form . '/' . $liveform->index);
        // The hidden field carries only the key the session stores the answer under.
        $liveform->assign_field_value('captcha_validation', $captcha_question['key']);
        // store incorrect, fake answer in hidden form field
        $liveform->assign_field_value('captcha_correct_answer', $captcha_question['fake']);
        // set the value for the submitted answer field to blank
        $liveform->assign_field_value('captcha_submitted_answer', '');
        // The body field is a honeypot field which we will use to determine if the submitter is a bot.
        // The captcha_correct_answer field actually contains a fake, incorrect answer.
        // The answer box is labelled by its question. Its id is the one the
        // classic themes style (input#captcha_submitted_answer); a second
        // CAPTCHA on the same page numbers its own.
        $answer_id = pg_captcha_answer_id(++$captcha_count);
        $captcha_block = pg_captcha_question_html(
            $liveform->output_field(array(
                        'type' => 'hidden',
                        'name' => 'captcha_correct_answer'
                    )) . '

                ' . $liveform->output_field(array(
                        'type' => 'hidden',
                        'name' => 'captcha_validation'
                    )),
            $answer_id, ' ' . $captcha_question['question'], pg_captcha_answer_box($liveform, $answer_id));
        // A page the page cache keeps shows the question's place instead.
        pg_captcha_questions($captcha_question['key'], array('html' => $captcha_block, 'form' => $liveform, 'answer_id' => $answer_id));
        $output_captcha_fields = '<div class="captcha">

                <div style="display: none">' . $liveform->output_field(array(
                        'type' => 'textarea',
                        'name' => 'body',
                        'cols' => '30',
                        'rows' => '4',
                        'class' => 'software_textarea'
                    )) . '</div>

                ' . $captcha_block . '

            </div>';
    }
    return $output_captcha_fields;
}
// This is a slightly different version from the function above
// that is used by custom layouts to display captcha info.
// It is different from the function above because it does not
// output the captcha heading or question, because the custom layout will contain that.
function get_captcha_info($form)
{
    // No CAPTCHA when it is switched off or for staff; a signed-in member
    // answers it like any visitor.
    if (!CAPTCHA || pg_user_has_panel_access()) {
        return false;
    }
    // With a provider there is no question, so the layout drops its answer
    // box, and the widget is printed with the form's system fields.
    $captcha_provider = function_exists('pg_captcha_active') ? pg_captcha_active() : null;

    if (is_array($captcha_provider)) {
        return array(
            'question' => '',
            'system' => '<div style="display: none">

            <textarea name="body" cols="30" rows="4"></textarea>

        </div>

        ' . pg_captcha_widget($captcha_provider)
        );
    }
    $captcha_question = pg_captcha_question_new($form->form . '/' . $form->index);
    // The hidden field carries only the key the session stores the answer under.
    $form->assign_field_value('captcha_validation', $captcha_question['key']);
    // store incorrect, fake answer in hidden form field
    $form->assign_field_value('captcha_correct_answer', $captcha_question['fake']);
    $question = $captcha_question['question'];
    // The layout prints the words where it likes, escaped.
    pg_captcha_questions($captcha_question['key'], array('key' => $captcha_question['key'], 'words' => h($question)));
    // set the value for the submitted answer field to blank
    $form->assign_field_value('captcha_submitted_answer', '');
    // For a layout whose answer box is a text field; a number field gets none.
    $form->set('captcha_submitted_answer', 'maxlength', 2);
    $form->set('captcha_submitted_answer', 'required', true);
    // The body field is a honeypot field which we will use to determine if the submitter is a bot.
    // The captcha_correct_answer field actually contains a fake, incorrect answer.
    $system = '<div style="display: none">

            <textarea name="body" cols="30" rows="4"></textarea>

        </div>

        <input type="hidden" name="captcha_correct_answer">

        <input type="hidden" name="captcha_validation">';
    return array(
        'question' => $question,
        'system' => $system
    );
}
function validate_captcha_answer($liveform)
{
    // Everyone but staff must answer the question (pg_user_has_panel_access()).
    if (!pg_user_has_panel_access()) {
        // A form was sent, also when its answer is empty and never compared
        // (pg_form_captcha_check()): the session is a person's from here on.
        $_SESSION['software']['form_sent'] = 1;

        // If the honeypot field was filled out, then that means the submitter is a bot,
        // because the field is hidden with CSS, so add error.
        if ($liveform->get_field_value('body') != '') {
            $liveform->mark_error('captcha_submitted_answer', lang('Sorry, the answer that you entered for the question is not valid. Please try again.'));
        // A provider's token is checked with the provider; the blacklist is
        // asked only after it passed, as after a correct answer.
        } else if (function_exists('pg_captcha_active') && is_array($captcha_provider = pg_captcha_active())) {
            if (pg_captcha_check($liveform, $captcha_provider) === 'pass') {
                pg_form_spam_check($liveform);
            }
            // Else the honeypot field was not filled out, so determine if the answer is correct.
        } else {
            // check to see if there is a submitted answer
            $liveform->validate_required_field('captcha_submitted_answer', lang('You must answer the question before continuing. Please try again.'));
            // If there is not already an error for the answer field, then determine if answer is correct.
            if ($liveform->check_field_error('captcha_submitted_answer') == false) {
                // Look the question up by the key the form carried and compare the answer;
                // the question is spent whatever the outcome, and a fresh one is issued
                // when the form is shown again.
                if (!pg_form_captcha_check($liveform->get_field_value('captcha_validation'), $liveform->get_field_value('captcha_submitted_answer'))) {
                    $liveform->mark_error('captcha_submitted_answer', lang('The answer you entered for the question was incorrect. Please try again.'));
                } else {
                    // Only after a correct answer, to keep requests to the
                    // blacklist service down.
                    pg_form_spam_check($liveform);
                }
            }
        }
    }
}

/**
 * Whether submissions are checked against StopForumSpam: the Security
 * setting (config.form_spam_blacklist, off by default), or the BLACKLIST
 * constant an older data/config.php may still define.
 *
 * @return bool
 */
function pg_form_spam_enabled()
{
    if (defined('BLACKLIST') && BLACKLIST) {
        return true;
    }

    return function_exists('waf_setting') && ((int) waf_setting('form_spam_blacklist', 0) === 1);
}

/**
 * Ask StopForumSpam whether an address is listed as a spam source.
 *
 * Over https with the software's certificate rules and user agent, four
 * seconds at most. Fails open: a service that cannot be reached, or that
 * answers with an error, lets the submission through and leaves a line in
 * the activity log, as the check always has.
 *
 * @param string $ip The visitor's address (waf_client_ip())
 * @return bool True only when the service answered and lists the address
 */
function pg_form_spam_ip_listed($ip)
{
    $ip = (string) $ip;

    if (($ip === '') || !function_exists('curl_init')) {
        return false;
    }

    $answer = pg_curl_run('GET', 'https://api.stopforumspam.org/api?ip=' . urlencode($ip) . '&json', array(
        'timeout'         => 4,
        'connect_timeout' => 4,
    ));

    $response = json_decode($answer['body'], true);

    if (!is_array($response) || empty($response['success'])) {
        $error = '';
        // If the service returned an error, then include it in the log message.
        if (is_array($response) && !empty($response['error']) && is_string($response['error'])) {
            $error = ' (' . $response['error'] . ')';
        }
        log_activity(pg_log_lang(array('string' => 'an error occurred when communicating with the spam protection service {var:1}, so visitor\'s request was accepted', 'vars' => array($error))), 'UNKNOWN');
        return false;
    }

    if (empty($response['ip']['appears'])) {
        return false;
    }

    log_activity(pg_log_lang(array('string' => 'visitor\'s request was denied because the spam protection service reported that visitor\'s IP address was used by spammers. (confidence: {var:1}%, frequency: {var:2})', 'vars' => array(round((float) ($response['ip']['confidence'] ?? 0)), pg_staff_lang(function () use ($response) {
        return pg_format_number((int) ($response['ip']['frequency'] ?? 0), 0);
    })))), 'UNKNOWN');

    return true;
}

/**
 * Refuse the submission when the switch is on and StopForumSpam lists the
 * visitor's address. Asks once per request: the CAPTCHA check and the custom
 * form's own protections both call it.
 *
 * @param object $liveform
 * @return void
 */
function pg_form_spam_check($liveform)
{
    static $listed = null;

    if (!pg_form_spam_enabled()) {
        return;
    }

    if ($listed === null) {
        $ip = function_exists('waf_client_ip') ? (string) waf_client_ip() : (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $listed = pg_form_spam_ip_listed($ip);
    }

    if ($listed) {
        $liveform->mark_error('', lang('Sorry, we were not able to accept your request.'));
    }
}
// create function to detect and set device type (i.e. desktop or mobile) in session and cookie if it has not already been done
function initialize_device_type()
{
    // if the device type (desktop or mobile) for this visitor's session is not known yet,
    // then get device type
    if (isset($_SESSION['software']['device_type']) == false) {
        // If mobile site setting is disabled,
        // or if this script is being run by the update search index process,
        // then don't detect device type and just set it to desktop.
        if ((MOBILE == false) || (defined('UPDATE_SEARCH_INDEX') and UPDATE_SEARCH_INDEX)) {
            $_SESSION['software']['device_type'] = 'desktop';
            // Otherwise detect device type.
        } else {
            // if the visitor's device type is stored in a cookie, then use that.
            // The value ends up in SQL column names (activated_<type>_theme), so only
            // the two known device types are accepted; anything else is treated as
            // no cookie and the device type is detected again below.
            if (
                (isset($_COOKIE['software']['device_type']) == true)
                && (in_array($_COOKIE['software']['device_type'], array('desktop', 'mobile'), true) == true)
            ) {
                $_SESSION['software']['device_type'] = $_COOKIE['software']['device_type'];
                // else the visitor's device type is not stored in a cookie, so determine if we should detect it
            } else {
                // if the device type is mobile (based on the user agent), then set that in the session
                // we got the following code from detectmobilebrowsers.com
                if ((isset($_SERVER['HTTP_USER_AGENT']) == true) && ((preg_match('/android.+mobile|avantgo|bada\/|blackberry|blazer|compal|elaine|fennec|hiptop|iemobile|ip(hone|od)|iris|kindle|lge |maemo|midp|mmp|opera m(ob|in)i|palm( os)?|phone|p(ixi|re)\/|plucker|pocket|psp|symbian|treo|up\.(browser|link)|vodafone|wap|windows (ce|phone)|xda|xiino/i', $_SERVER['HTTP_USER_AGENT'])) || (preg_match('/1207|6310|6590|3gso|4thp|50[1-6]i|770s|802s|a wa|abac|ac(er|oo|s\-)|ai(ko|rn)|al(av|ca|co)|amoi|an(ex|ny|yw)|aptu|ar(ch|go)|as(te|us)|attw|au(di|\-m|r |s )|avan|be(ck|ll|nq)|bi(lb|rd)|bl(ac|az)|br(e|v)w|bumb|bw\-(n|u)|c55\/|capi|ccwa|cdm\-|cell|chtm|cldc|cmd\-|co(mp|nd)|craw|da(it|ll|ng)|dbte|dc\-s|devi|dica|dmob|do(c|p)o|ds(12|\-d)|el(49|ai)|em(l2|ul)|er(ic|k0)|esl8|ez([4-7]0|os|wa|ze)|fetc|fly(\-|_)|g1 u|g560|gene|gf\-5|g\-mo|go(\.w|od)|gr(ad|un)|haie|hcit|hd\-(m|p|t)|hei\-|hi(pt|ta)|hp( i|ip)|hs\-c|ht(c(\-| |_|a|g|p|s|t)|tp)|hu(aw|tc)|i\-(20|go|ma)|i230|iac( |\-|\/)|ibro|idea|ig01|ikom|im1k|inno|ipaq|iris|ja(t|v)a|jbro|jemu|jigs|kddi|keji|kgt( |\/)|klon|kpt |kwc\-|kyo(c|k)|le(no|xi)|lg( g|\/(k|l|u)|50|54|e\-|e\/|\-[a-w])|libw|lynx|m1\-w|m3ga|m50\/|ma(te|ui|xo)|mc(01|21|ca)|m\-cr|me(di|rc|ri)|mi(o8|oa|ts)|mmef|mo(01|02|bi|de|do|t(\-| |o|v)|zz)|mt(50|p1|v )|mwbp|mywa|n10[0-2]|n20[2-3]|n30(0|2)|n50(0|2|5)|n7(0(0|1)|10)|ne((c|m)\-|on|tf|wf|wg|wt)|nok(6|i)|nzph|o2im|op(ti|wv)|oran|owg1|p800|pan(a|d|t)|pdxg|pg(13|\-([1-8]|c))|phil|pire|pl(ay|uc)|pn\-2|po(ck|rt|se)|prox|psio|pt\-g|qa\-a|qc(07|12|21|32|60|\-[2-7]|i\-)|qtek|r380|r600|raks|rim9|ro(ve|zo)|s55\/|sa(ge|ma|mm|ms|ny|va)|sc(01|h\-|oo|p\-)|sdk\/|se(c(\-|0|1)|47|mc|nd|ri)|sgh\-|shar|sie(\-|m)|sk\-0|sl(45|id)|sm(al|ar|b3|it|t5)|so(ft|ny)|sp(01|h\-|v\-|v )|sy(01|mb)|t2(18|50)|t6(00|10|18)|ta(gt|lk)|tcl\-|tdg\-|tel(i|m)|tim\-|t\-mo|to(pl|sh)|ts(70|m\-|m3|m5)|tx\-9|up(\.b|g1|si)|utst|v400|v750|veri|vi(rg|te)|vk(40|5[0-3]|\-v)|vm40|voda|vulc|vx(52|53|60|61|70|80|81|83|85|98)|w3c(\-| )|webc|whit|wi(g |nc|nw)|wmlb|wonu|x700|xda(\-|2|g)|yas\-|your|zeto|zte\-/i', mb_substr($_SERVER['HTTP_USER_AGENT'], 0, 4))))) {
                    $_SESSION['software']['device_type'] = 'mobile';
                    // else the device type is desktop so set that in the session
                } else {
                    $_SESSION['software']['device_type'] = 'desktop';
                }
                // store the device type in a cookie for 10 years
                // so that we can remember the device type for the next visit
                setcookie('software[device_type]', $_SESSION['software']['device_type'], time() + 315360000, '/');
            }
        }
    }
}
// Create function that will generate a token and add it to a visitor's session if it has not already been done,
// in order to prevent CSRF attacks.
function initialize_token()
{
    // If a token has not been generated for this visitor yet,
    // then generate token and set it in session.
    if (isset($_SESSION['software']['token']) == false) {
        if (function_exists('random_bytes')) {
            $_SESSION['software']['token'] = bin2hex(random_bytes(32));
        } elseif (function_exists('openssl_random_pseudo_bytes')) {
            $_SESSION['software']['token'] = bin2hex(openssl_random_pseudo_bytes(32));
        } else {
            $_SESSION['software']['token'] = md5(uniqid(mt_rand(), true));
        }
    }
}
// Create function in order to get hidden form field with a token in order to prevent CSRF attacks.
// This is used in almost all post requests.
// The session has no token once logout() has ended it, and the page that follows
// (the "You are not logged in." notice for a visitor who was not signed in) still
// prints forms, so the field is left empty then, as the query string field is.
function get_token_field()
{
    return '<input type="hidden" name="token" value="' . ($_SESSION['software']['token'] ?? '') . '">';
}
// Create function in order to get query string field with a token in order to prevent CSRF attacks.
// This is used in get requests that change things.
function get_token_query_string_field()
{
    return '&amp;token=' . ($_SESSION['software']['token'] ?? '');
}
// Create function in order to validate the passed token in order to prevent CSRF attacks.
// This is used for almost all post requests and some get requests that change things.
function validate_token_field()
{
    // If the token does not exist in the session,
    // or the passed token does not match the token from the session,
    // then this might be a CSRF attack so output error.
    // We don't log activity anymore for this because the log was getting filled up with these messages
    // when we tried to log it in the past.  Innocent activities (e.g. session expired, web crawlers, spammers)
    // and not CSRF attacks generate most of these errors, so it is not important to log them.
    // hash_equals() compares in constant time and only accepts strings, so a
    // token posted as an array can never match; the loose != it replaces also
    // treated "0" and "" as equal.
    $session_token = (string) ($_SESSION['software']['token'] ?? '');
    $post_token = (isset($_POST['token']) && is_string($_POST['token'])) ? $_POST['token'] : '';
    $get_token = (isset($_GET['token']) && is_string($_GET['token'])) ? $_GET['token'] : '';
    if (($session_token === '') || (!hash_equals($session_token, $post_token) && !hash_equals($session_token, $get_token))) {
        // Which of the three it is: the server could not keep the session, the
        // browser sent no cookie, or the session has ended.
        output_error(pg_session_refusal_page($_COOKIE));
    }
}

/**
 * Where PHP keeps the sessions, as the setting's name and its value, for the
 * administrator: the folder of the files handler, else the handler's name
 * alone, whose save path may hold a password. Pure.
 *
 * @param string $handler  session.save_handler
 * @param string $path     session.save_path: a folder, or "depth;mode;folder"
 * @param string $fallback the folder PHP takes when none is set
 * @return string
 */
function pg_session_store_place($handler, $path, $fallback)
{
    if ($handler !== 'files') {
        return 'session.save_handler: ' . $handler;
    }

    $parts = explode(';', (string) $path);
    $folder = trim((string) end($parts));

    return 'session.save_path: ' . (($folder !== '') ? $folder : $fallback);
}

/**
 * Tells the administrator that the server could not keep a session, on the
 * Site Log: at most one line a day for a place, as every visitor who sends a
 * form meets the same failure. The log itself is the record of the last line,
 * a file could not be written on the disk that is full. Never stops the
 * request.
 */
function pg_session_store_report()
{
    $throws = pg_error_throws();

    // log_activity() would end the request on a failed query.
    pg_error_throws(true);

    try {
        $place = pg_session_store_place((string) ini_get('session.save_handler'), (string) ini_get('session.save_path'), sys_get_temp_dir());

        if (pg_session_store_reported($place, time()) === 0) {
            log_activity(pg_log_lang(array(
                'string' => 'The server could not keep a visitor\'s session, so nobody can sign in or send a form. Check that the folder is writable and its disk is not full ({var:1}). This is written at most once a day.',
                'vars'   => $place,
            )), 'SYSTEM');
        }
    } catch (\Throwable $e) {
        error_log('Pinegrap: the session failure could not be logged: ' . $e->getMessage());
    }

    pg_error_throws($throws);
}

/**
 * When the last day's Site Log line about this place was written. The place is
 * looked for rather than the sentence, whose language a setting changes.
 *
 * @param string $place pg_session_store_place()
 * @param int    $now
 * @return int unix time, 0 for none
 */
function pg_session_store_reported($place, $now)
{
    $result = db_q(
        "SELECT MAX(log_timestamp) FROM log WHERE (log_timestamp > ?) AND (log_user = 'SYSTEM') AND (LOCATE(?, log_description) > 0)",
        array((string) ((int) $now - 86400), (string) $place)
    );
    $row = $result ? mysqli_fetch_row($result) : null;

    return isset($row[0]) ? (int) $row[0] : 0;
}

/**
 * Whether the folder the sessions are kept in takes a session's file now: one
 * of 8 KB is written there and removed. Asked by System Status after a
 * reported failure, so that the problem leaves the screen once it is solved.
 * A file left behind by a request that ended has the name of a session, which
 * PHP's own clean-up removes.
 *
 * @param string $folder
 * @return bool
 */
function pg_session_folder_takes_file($folder)
{
    $file = rtrim((string) $folder, '/\\') . '/sess_pgcheck' . str_replace('.', '', uniqid('', true));
    $handle = @fopen($file, 'xb');

    if ($handle === false) {
        return false;
    }

    $whole = pg_stream_write_all($handle, str_repeat('0', 8192));
    $whole = @fclose($handle) && $whole;
    @unlink($file);

    return $whole;
}

/**
 * The place of a session failure that was reported within a day and is not
 * known to be solved, for System Status.
 *
 * @param int $now
 * @return array|null array('place' => pg_session_store_place(), 'timestamp' => int)
 */
function pg_session_store_open_failure($now)
{
    $place = pg_session_store_place((string) ini_get('session.save_handler'), (string) ini_get('session.save_path'), sys_get_temp_dir());
    $reported = pg_session_store_reported($place, $now);

    if ($reported === 0) {
        return null;
    }

    $setting = 'session.save_path: ';

    if ((strpos($place, $setting) === 0) && pg_session_folder_takes_file(substr($place, strlen($setting)))) {
        return null;
    }

    return array('place' => $place, 'timestamp' => $reported);
}

/**
 * Whether this request renders pages as a visitor who is not signed in,
 * whoever started it: a search index run (UPDATE_SEARCH_INDEX) or an audit
 * run from the panel (audit_run.php) or a design preview (design_preview.php),
 * both PG_ANONYMOUS_RENDER. Such a request
 * loads no user from the session or the remember-me cookie; the script
 * checks its caller's role from the session itself.
 *
 * @return bool
 */
function pg_auth_anonymous_run()
{
    return (defined('UPDATE_SEARCH_INDEX') && UPDATE_SEARCH_INDEX === true)
        || (defined('PG_ANONYMOUS_RENDER') && PG_ANONYMOUS_RENDER === true);
}

/**
 * Whether initialize_user() signs the request in as the session's user.
 * Pure: the session's user id and whether this request is an anonymous run
 * (pg_auth_anonymous_run()), which always renders as a visitor who is not
 * signed in.
 *
 * @param mixed $session_user_id $_SESSION['sessionuserid'], or null
 * @param bool  $anonymous_run   pg_auth_anonymous_run()
 * @return bool
 */
function pg_auth_session_user_applies($session_user_id, $anonymous_run)
{
    if ($anonymous_run) {
        return false;
    }

    return !empty($session_user_id);
}

// Create function to handle remember me and set user information if user is logged in.
function initialize_user()
{
    // Migration from the pre-token session format. A session opened before this
    // release carries sessionusername (and the old sessionpassword) but no
    // sessionuserid, so it can no longer be validated - which showed up as a
    // half-signed-in state: the menu still printed the name while the guards
    // rejected it. Clear just those keys once (cart, kiosk and the rest of the
    // session stay), so the visitor drops to the login screen cleanly and signs
    // in again, exactly the one-time re-login the changelog describes.
    //
    // Not while the database is still behind the code: those two keys are then
    // exactly what carries the administrator across software_update.php's
    // redirect into the installer, which accepts the previous release's session
    // shape (check_if_administrator_is_logged_in() there). Clearing them here
    // would drop the one session that can run the upgrade.
    if (isset($_SESSION['sessionusername'])
        && !isset($_SESSION['sessionuserid'])
        && !defined('API_USERNAME')
        && !pg_schema_upgrade_pending()) {
        unset($_SESSION['sessionusername']);
        unset($_SESSION['sessionpassword']);
    }

    // Same migration on the cookie side. A pre-token release left the old
    // remember-me pair (software[username] / software[password]) in the browser;
    // nothing reads it now, but software[password] is the password hash sitting
    // in the browser, so expire both once. The sign-in cookie (the new token) and
    // software[remember_me] (a preference) are left alone.
    //
    // Again not while the database is behind the code: an administrator whose
    // session is gone but whose browser still holds that pair is exactly who
    // has to reach the upgrade, and the installer accepts the pair the way the
    // previous release did (check_if_administrator_is_logged_in() there). The
    // pair expires on the first request after the schema is current.
    if ((isset($_COOKIE['software']['password']) || isset($_COOKIE['software']['username']))
        && !pg_schema_upgrade_pending()) {
        setcookie('software[username]', '', time() - 1000, '/');
        setcookie('software[password]', '', time() - 1000, '/');
        unset($_COOKIE['software']['username']);
        unset($_COOKIE['software']['password']);
    }

    // Token-bound session. A signed-in session that carries a sign-in
    // cookie's token must be backed by a live auth_tokens row: a row that is gone was
    // revoked - another device's confirm, a password change, sign-out from the
    // device list, an administrator - and the session ends NOW, with or
    // without the device limit; that is what makes a revoke authoritative.
    // While the device limit is on, two more rules apply: a session with no
    // token at all (signed in before the limit was switched on, or its cookie
    // is gone) ends too, because it would neither count toward the limit nor
    // be revocable; and a live token no longer among the account's newest
    // <limit> (the limit was lowered, or a sign-in outside the gate pushed
    // the account over) is revoked here - the oldest excess device signs
    // itself out on its own next request. A token merely close to expiring
    // while its session is active is slid forward, so an active visitor is
    // never swept out from under themselves. A session a form opened has no
    // cookie by design; its row is the one it is bound to, and the same rules
    // apply to it.
    //
    // Upgrade bridge: none of this while the auth_tokens table is not there.
    // That is not only the moment right after a file update - a database
    // restored from a backup taken before this release meets a browser that
    // still holds this release's session and cookie (seen on a site
    // reinstalled at 2026.2.x under current code: every page died here, in the
    // one function every request passes through). Without the table the
    // session is simply a session, the way the previous release treated it.
    if (isset($_SESSION['sessionuserid']) && $_SESSION['sessionuserid']
        && !pg_auth_anonymous_run()
        && pg_auth_tokens_table_exists()) {

        $auth_bind_kick = false;
        $auth_bind_reason = '';

        // The session's own binding first (pg_session_token_binding_broken()):
        // a revoked, expired or foreign row ends the session whether or not
        // the cookie still arrives. The cookie-side rules below only run for
        // a session that passed.
        $auth_bind_reason = pg_session_token_binding_broken();

        if ($auth_bind_reason !== '') {
            $auth_bind_kick = true;
        } elseif ((pg_sign_in_cookie() !== '')
            || (pg_form_account_opened_session($_SESSION) && !empty($_SESSION['software']['auth_selector']))) {
            $auth_bind_selector = pg_account_current_selector(pg_sign_in_cookie_selector());

            if (($auth_bind_selector !== '') && preg_match('/^[a-f0-9]{24}$/', $auth_bind_selector)) {
                $auth_bind_row = db_item(
                    "SELECT *, GREATEST(last_used_at, created_at) AS freshness
                    FROM auth_tokens
                    WHERE selector = '" . escape($auth_bind_selector) . "'");

                if (is_array($auth_bind_row) && isset($auth_bind_row['expires_at'])
                    && ($auth_bind_row['expires_at'] !== '') && ($auth_bind_row['expires_at'] !== null)
                    && pg_auth_token_row_is_web($auth_bind_row)) {

                    if (pg_device_limit() > 0) {
                        // Rank this token among the account's live tokens: how
                        // many are strictly fresher (ties broken by selector so
                        // exactly one order exists)? If at least <limit> are
                        // fresher, this device is the oldest excess - revoke it
                        // and kick below.
                        $auth_bind_fresher = (int) db_value(
                            "SELECT COUNT(*)
                            FROM auth_tokens
                            WHERE user_id = '" . ((int) $auth_bind_row['user_id']) . "'
                                AND expires_at > '" . time() . "'" . pg_auth_token_web_sql() . "
                                AND (GREATEST(last_used_at, created_at) > '" . ((int) $auth_bind_row['freshness']) . "'
                                    OR (GREATEST(last_used_at, created_at) = '" . ((int) $auth_bind_row['freshness']) . "'
                                        AND selector > '" . escape($auth_bind_selector) . "'))");

                        if ($auth_bind_fresher >= pg_device_limit()) {
                            pg_auth_token_revoke($auth_bind_selector);
                            $auth_bind_kick = true;
                            $auth_bind_reason = 'over the device limit';
                        }
                    }

                    if ($auth_bind_kick === false) {
                        // The stamp carries the request's address too, so
                        // the row says where the device is now, not where
                        // it signed in: the session lists read it, and the
                        // firewall asks it before an automatic ban
                        // (waf_address_has_staff_sign_in()).
                        $auth_bind_stamp = "last_used_at = '" . time() . "', ip_address = '" . escape(pg_auth_request_address()) . "'";

                        if ((((int) $auth_bind_row['expires_at']) - time()) < 21600) {
                            // Slide a token close to expiring, stamping the
                            // activity while at it.
                            db("UPDATE auth_tokens SET expires_at = '" . (time() + pg_device_session_ttl()) . "', " . $auth_bind_stamp . " WHERE selector = '" . escape($auth_bind_selector) . "'");
                        } elseif ((time() - ((int) $auth_bind_row['freshness'])) > 50) {
                            // "Last seen": stamp activity at the same cadence
                            // who_is_online() uses for the per-user stamp (50
                            // seconds), so the session lists show when each
                            // device really was last active - and the device
                            // limit's oldest-excess choice follows real
                            // activity rather than sign-in order.
                            db("UPDATE auth_tokens SET " . $auth_bind_stamp . " WHERE selector = '" . escape($auth_bind_selector) . "'");
                        }
                    }
                } else {
                    // The token was revoked: fatal with or without the limit.
                    $auth_bind_kick = true;
                    $auth_bind_reason = 'session token was revoked';
                }
            } elseif (pg_device_limit() > 0) {
                // Malformed token cookie: unbound session, not allowed while a
                // device limit is in force.
                $auth_bind_kick = true;
                $auth_bind_reason = 'malformed session token';
            }
        } elseif (pg_device_limit() > 0) {
            // No token at all: unbound session, not allowed while a device
            // limit is in force.
            $auth_bind_kick = true;
            $auth_bind_reason = 'session carried no device token';
        } elseif (empty($_SESSION['software']['auth_bind_attempted'])
            && empty($_SESSION['software']['auth_selector'])
            && empty($_SESSION['software']['logged_in_as_different_user'])) {
            // No token and no limit: a session from before universal binding.
            // Bind it quietly so it appears in the session lists and can be
            // signed out remotely; from the next request on it is a normal
            // token-bound session. Tried once per session: a browser that
            // does not keep the cookie (blocked, or a Secure cookie reaching
            // it over plain http) would otherwise mint a new auth_tokens row
            // on every request. A session already bound to a live row (the
            // check above passed) is not minted another. Nor is a "log in
            // as" session: the token would be the account's, written into the
            // operator's cookie, and logout() keeps that cookie.
            // A session a form opened is bound without a cookie here too.
            $_SESSION['software']['auth_bind_attempted'] = time();
            pg_login_set_device_cookie((int) $_SESSION['sessionuserid'], false, !pg_form_account_opened_session($_SESSION));
        }

        if ($auth_bind_kick) {
            $auth_bind_username = isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '';

            // Leave a trace: without it a session that ends here looks to the
            // operator like a random logout with no cause anywhere.
            log_activity(pg_log_lang(array(
                'string' => 'session ended on this device ({var:1})',
                'vars'   => array($auth_bind_reason))), $auth_bind_username);

            session_unset();
            session_destroy();
            pg_session_end_clear_cache();
            pg_sign_in_cookie_clear();

            // A form POST would now fail the CSRF check (the token lived in the
            // session we just ended) and the visitor would get a confusing
            // "your session expired" wall on top of a silent sign-out. Send
            // them to the sign-in screen instead - the honest outcome. Only
            // for ordinary form posts: background calls (XHR, the search
            // indexer) must not be answered with a redirect.
            if ((($_SERVER['REQUEST_METHOD'] ?? '') === 'POST')
                && (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'xmlhttprequest')
                && (!defined('UPDATE_SEARCH_INDEX') || UPDATE_SEARCH_INDEX !== true)) {

                header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php');
                exit();
            }

            // The page of this request is still drawn, for a visitor. Without a
            // session its forms got a token that nothing kept, and the first
            // one sent was refused as expired.
            if (!headers_sent()) {
                pg_session_install_open();
            }
        }
    }

    $user = null;

    // 1) Remember-me: a selector:validator token in the sign-in cookie. Only when no
    // session user exists yet, and never during an anonymous run
    // (pg_auth_anonymous_run(): it must not adopt the caller's identity from
    // the cookie).
    //
    // Nor on a request that carries API credentials. Such a request says who it
    // is in its own body and is answered on that alone; letting it fall back to
    // whoever the browser's cookie belongs to would sign in a caller whose
    // password was wrong, and hand the endpoint's token exemption to a request
    // that never proved anything.
    //
    // Nor on a request that opens no session (PG_NO_SESSION: webhooks, feeds,
    // the page speed beacon every page sends). Nothing would keep the sign-in,
    // so each such request made it anew, and a browser's cookie must not
    // decide what those addresses answer.
    //
    // And only once the auth_tokens table exists (upgrade bridge): before
    // that there is nothing to verify against, and the cookie is left alone
    // rather than cleared - after the upgrade it is checked for real.
    if ((REMEMBER_ME == true)
        && (isset($_SESSION['sessionuserid']) == false)
        && !defined('API_USERNAME')
        && !defined('PG_NO_SESSION')
        && !pg_auth_anonymous_run()
        && pg_auth_tokens_table_exists()
        && (pg_sign_in_cookie() !== '')) {

        $token_user_id = pg_auth_token_verify(pg_sign_in_cookie(), $returned);

        // What refuses a remembered device, asked from the one function
        // get_file.php asks too (includes/authentication.php), so a file
        // request never opens a session this would refuse. A disabled
        // account's token signs nobody in; the cookie is cleared like an
        // invalid one. Nor does a member's whose address is on the block
        // list: blocking stops every sign-in of the account
        // (validate_login()), and a remembered device would otherwise keep it
        // in for its whole life.
        $remembered_refusal = $token_user_id ? pg_auth_remembered_signin_refusal($token_user_id) : '';

        if ($remembered_refusal === 'blocked') {
            log_activity(pg_log_lang(array('string' => 'remembered sign-in refused because the email address is blocked')), '');
        }

        if (($remembered_refusal === 'disabled') || ($remembered_refusal === 'blocked')) {
            $token_user_id = false;
        }

        if ($token_user_id) {

            $user = pg_load_user_row($token_user_id);

            // A role that must have a second factor, on an account that has
            // none: the remembered device was signed in before the rule
            // covered it (or the rule was raised since). It does not get a
            // session on the password that was typed back then; the token is
            // retired and the visitor is sent to set the factor up, the way
            // the sign-in screens do.
            if (is_array($user) && isset($user['id']) && ($remembered_refusal === 'factor')) {

                pg_auth_token_revoke(pg_sign_in_cookie_selector());
                pg_sign_in_cookie_clear();

                pg_mfa_gate($user['id'], $user['username'], get_request_uri(), true, 'remember_me');
            }

            if (is_array($user) && isset($user['id'])) {
                pg_session_sign_in($user['id'], $user['username'], $returned ? 'remembered' : 'same_return');
                pg_session_bind_token(pg_sign_in_cookie_selector(), $user['id']);
            } else {
                $user = null;
            }

        } else {
            // Not a valid token: clear the cookie so the browser stops sending it.
            pg_sign_in_cookie_clear();
        }

    // 2) An API request (raw password), or a session that already carries a
    // user id. Not the session user during an anonymous run (a search index
    // run, an audit run from the panel): the index stores and the audits judge
    // what a visitor who is not signed in reads, and a manager pressing the
    // button would otherwise draw every page with edit access (the comments
    // area's watcher list and its e-mail addresses). update_search_index.php
    // and audit_run.php check that person's role from the session itself;
    // the session is left as it is, so nobody is signed out.
    } else if (defined('API_USERNAME')
        || pg_auth_session_user_applies($_SESSION['sessionuserid'] ?? null, pg_auth_anonymous_run())) {

        if (defined('API_USERNAME')) {

            // A password sent to an endpoint is a sign-in like any other, and
            // is counted like one. Without this the sign-in screen's lockout
            // could be walked around by posting the same guesses here, where
            // nothing counted them and the account never closed.
            pg_login_throttle_guard(API_USERNAME);

            // The API sends the raw password; verify it against the stored hash.
            // pg_password_verify() also upgrades a legacy row the first time an
            // API client signs in with it.
            // A disabled account is no match: it costs and answers what an
            // unknown name does.
            $cred = db_item("SELECT " . pg_password_select_columns() . ", user_email, user_role FROM user
                WHERE ((" . pg_email_address_sql('user_username', API_USERNAME) . ") OR (" . pg_email_address_sql('user_email', API_USERNAME) . "))" . pg_user_enabled_sql() . " LIMIT 1");

            $api_password_ok = false;

            if (is_array($cred) && isset($cred['user_id'])) {

                // A member whose address is blocked cannot sign in here
                // either, as on the sign-in screens (validate_login()). The
                // refusal costs what a wrong password costs and is counted
                // like one.
                if (pg_login_email_block_refuses($cred['user_role'], pg_email_blocked($cred['user_email']))) {
                    log_activity(pg_log_lang(array(
                        'string' => 'sign-in refused because the email address is blocked ({var:1})',
                        'vars'   => array($cred['user_email']))), '');
                    pg_password_dummy_verify(API_PASSWORD);
                } else {
                    $api_password_ok = pg_password_verify($cred['user_id'], API_PASSWORD, $cred['user_password'], pg_password_row_algo($cred));
                }

            } else {
                pg_password_dummy_verify(API_PASSWORD);
            }

            if ($api_password_ok && pg_mfa_has_factor($cred['user_id'])) {

                // The password was right, but the account asks for a second
                // step (a code or a passkey) and a request carrying a password
                // has nowhere to give one. No user is loaded (USER_LOGGED_IN stays false) and
                // API_AUTHENTICATED is not set, so the request cannot act and
                // cannot waive the CSRF token; api.php answers mfa_required.
                // The failure counter is still cleared: this was not a guess.
                define('API_MFA_REQUIRED', true);

                pg_login_throttle_pass(API_USERNAME);

            } elseif ($api_password_ok) {

                $user = pg_load_user_row($cred['user_id']);

                // The password was checked and it was right. The endpoints read
                // this, not API_USERNAME, before they waive the CSRF token:
                // sending a user name is something anybody's browser can be made
                // to do, proving it is not.
                define('API_AUTHENTICATED', true);

                pg_login_throttle_pass(API_USERNAME);

            } else {
                pg_login_record_failure(API_USERNAME);
            }

        } else {
            // The session id was verified when it was set; load the row, no
            // password re-check. A disabled account's session loads no user.
            if (!pg_user_id_is_disabled((int) $_SESSION['sessionuserid'])) {
                $user = pg_load_user_row((int) $_SESSION['sessionuserid']);
            }
        }
    }

    // if the user is logged in, then store user info in global constants to be used later
    if (isset($user) && is_array($user)) {
        // Kept from the sign-in until now: a rename made meanwhile reaches it.
        if (isset($_SESSION['sessionusername'])) {
            $_SESSION['sessionusername'] = pg_session_username($_SESSION, $user);
        }

        define('USER_LOGGED_IN', true);
        define('USER_ID', $user['id']);
        define('USER_USERNAME', $user['username']);
        define('USER_EMAIL_ADDRESS', $user['email_address']);
        define('USER_ROLE', $user['role']);
        define('USER_CONTACT_ID', $user['contact_id']);
        define('USER_MEMBER_ID', $user['member_id']);
        define('USER_EXPIRATION_DATE', $user['expiration_date']);
        // If the user is an active member then store that.
        if ((USER_MEMBER_ID != '') && ((USER_EXPIRATION_DATE == '') || (USER_EXPIRATION_DATE == '0000-00-00') || (USER_EXPIRATION_DATE >= date('Y-m-d')))) {
            define('USER_MEMBER', true);
            // Otherwise the user is not an active member, so store that.
        } else {
            define('USER_MEMBER', false);
        }
        define('USER_START_PAGE_ID', $user['start_page_id']);
        if ((USER_ROLE < 3) || ($user['manage_ecommerce'] == 'yes')) {
            define('USER_MANAGE_ECOMMERCE', true);
        } else {
            define('USER_MANAGE_ECOMMERCE', false);
        }
        if ((USER_ROLE < 3) or $user['manage_ecommerce_reports']) {
            define('USER_MANAGE_ECOMMERCE_REPORTS', true);
        } else {
            define('USER_MANAGE_ECOMMERCE_REPORTS', false);
        }
        if ((USER_ROLE < 3) or !empty($user['manage_erp'])) {
            define('USER_MANAGE_ERP', true);
        } else {
            define('USER_MANAGE_ERP', false);
        }
        // Money in the till and the module's own settings are carved out of the
        // gate: seeing what a customer owes is not the same as seeing what is in
        // the bank, and neither is the right to change how documents are numbered.
        if (USER_MANAGE_ERP && ((USER_ROLE < 3) or !empty($user['manage_erp_cash']))) {
            define('USER_MANAGE_ERP_CASH', true);
        } else {
            define('USER_MANAGE_ERP_CASH', false);
        }
        if (USER_MANAGE_ERP && ((USER_ROLE < 3) or !empty($user['manage_erp_settings']))) {
            define('USER_MANAGE_ERP_SETTINGS', true);
        } else {
            define('USER_MANAGE_ERP_SETTINGS', false);
        }
        // The accountant's right: the ERP to read, nothing in it to change
        // (validate_erp_access() refuses the forms).
        define('USER_ERP_READONLY', USER_MANAGE_ERP && (USER_ROLE >= 3) && !empty($user['manage_erp_readonly']));
        // The workspace gate and the three rights behind it. A basic user holds
        // none of the three without the gate; staff hold all four.
        define('USER_MANAGE_WORKSPACE', ((USER_ROLE < 3) or !empty($user['manage_workspace'])));
        define('USER_MANAGE_WORKSPACE_ASSIGN', USER_MANAGE_WORKSPACE && ((USER_ROLE < 3) or !empty($user['manage_workspace_assign'])));
        define('USER_MANAGE_WORKSPACE_BOARD', USER_MANAGE_WORKSPACE && ((USER_ROLE < 3) or !empty($user['manage_workspace_board'])));
        define('USER_MANAGE_WORKSPACE_SETTINGS', USER_MANAGE_WORKSPACE && ((USER_ROLE < 3) or !empty($user['manage_workspace_settings'])));
        if ((USER_ROLE < 3) || ($user['manage_forms'] == 'yes')) {
            define('USER_MANAGE_FORMS', true);
        } else {
            define('USER_MANAGE_FORMS', false);
        }
        // If the user has a timezone set that is not the default,
        // and the PHP version is high enough to support a user timezone,
        // then set user timezone.
        // An old zone name is read as its current one, and one this PHP does
        // not know as none (the site's zone): new DateTimeZone() throws for it.
        if (($user['timezone'] != '') && (version_compare(PHP_VERSION, '5.2.0', '>=') == true)) {
            define('USER_TIMEZONE', pg_timezone_canonical($user['timezone']));
        } else {
            define('USER_TIMEZONE', '');
        }
        // else the user is not logged in, so store that
    } else {
        define('USER_LOGGED_IN', false);
        define('USER_ID', '');
        define('USER_CONTACT_ID', '');
        define('USER_USERNAME', '');
        define('USER_EMAIL_ADDRESS', '');
    }
}
// Create function that is used by various actions (e.g. submit custom form, submit order)
// in order to determine if visitor's IP address is banned
// and therefore should not be allowed to complete action.
// The action is just a text string to describe the action in the log message (e.g. submit custom form).
/**
 * Whether the sign-in throttle can run.
 *
 * Needs the settings columns from 2026.4.4 and the waf_rate table from
 * 2026.2.4 that does the counting. An install that took the code without
 * running the upgrade loses the feature silently instead of failing on an
 * unknown column, the same pattern as pg_page_noindex_ready().
 */
function pg_login_throttle_ready()
{
    static $ready = null;

    if ($ready !== null) {
        return $ready;
    }

    $ready = (function_exists('waf_table_has_column')
        && function_exists('waf_rate_record')
        && waf_table_has_column('config', 'login_throttle'));

    return $ready;
}

/**
 * Is the throttle switched on?
 *
 * This has its own switch rather than riding on the firewall's, for two
 * reasons. The firewall ships in Monitor mode, so gating on it would leave a
 * fresh install with no limit at all; and an operator who switches the
 * firewall off to chase a false positive must not open the password door in
 * the same movement. check_banned_ip_addresses() sits outside the firewall
 * for the same reason.
 *
 * Settings are read through waf_setting() only because that helper already
 * holds the config row this request read - it is not a firewall dependency.
 */
function pg_login_throttle_enabled()
{
    return (pg_login_throttle_ready() && (int) waf_setting('login_throttle', 1) === 1);
}

/**
 * Failures allowed per window, the window length in seconds, and how long a
 * subject stays locked out once it is over.
 */
function pg_login_throttle_limits()
{
    $attempts = (int) waf_setting('login_throttle_attempts', 10);
    $minutes  = (int) waf_setting('login_throttle_minutes', 15);
    $lockout  = (int) waf_setting('login_throttle_lockout', 60);

    $attempts = max(1, min(1000, $attempts));

    return array(
        'attempts' => $attempts,

        // The address is allowed several times the account's failures before
        // it closes, for two reasons that are really one.
        //
        // One person mistyping their own password eleven times must not take
        // their whole office off the sign-in screen. And an operator lifting
        // that person's lock by hand has to actually get them back in, which
        // it would not if the same run had closed the address as well: the
        // unlock button can only reach account counters, because the address
        // is not a property of the account and clearing it would lift the
        // limit for everyone behind it.
        //
        // The address limit exists for a machine spraying one password across
        // many accounts, and that pattern passes this multiple without
        // noticing it.
        'attempts_address' => $attempts * 5,

        'window'   => max(1, min(1440, $minutes)) * 60,
        'lockout'  => max(1, min(43200, $lockout)) * 60);
}

/**
 * What a sign-in failure from this address is counted against: the address,
 * or the /64 for IPv6 (waf_ip_subject()); nothing for an address that is not
 * counted or that the firewall's allow list covers.
 *
 * The allow list is the operator's own office or server: a shared address
 * whose other users fail fifty times would otherwise lock the operator out
 * for an hour, with the firewall off too, and no screen releases the address
 * lock. The account subject still counts there, so guessing at one account
 * from an allowed address is still stopped.
 *
 * @param string $ip      the visitor's address (waf_client_ip())
 * @param bool   $counted waf_ip_is_counted() for it
 * @param array  $allowed the allow list's entries (waf_ip_lists())
 * @return string the subject, or '' when the address is not counted
 */
function pg_login_throttle_address_subject($ip, $counted, array $allowed)
{
    $ip = (string) $ip;

    if (($ip === '') || !$counted) {
        return '';
    }

    if (function_exists('waf_ip_in_any') && waf_ip_in_any($ip, $allowed)) {
        return '';
    }

    return function_exists('waf_ip_subject') ? waf_ip_subject($ip) : $ip;
}

/**
 * The two things a sign-in attempt is counted against.
 *
 * The address catches one machine working through a password list. The
 * account catches the same guessing spread over a botnet, where no single
 * address ever reaches the limit. Neither alone is enough.
 *
 * The account is folded to lower case so that "Ali" and "ali" share a
 * counter, and it is only ever stored as a hash inside waf_rate_key().
 */
function pg_login_throttle_subjects($identifier)
{
    $subjects = array();

    $ip = function_exists('waf_client_ip') ? waf_client_ip() : '';

    // An unresolved or a shared address (the one a proxy not listed under
    // Trusted Proxies gives every visitor) stands for the whole internet
    // rather than one visitor, so counting against it would lock everybody
    // out at once. See waf_ip_is_counted().
    //
    // Counted per subject - the address for IPv4, the /64 for IPv6 - because
    // an IPv6 guesser can otherwise present a fresh address on every attempt.
    // See waf_ip_subject().
    $address_counted = function_exists('waf_ip_is_counted')
        ? waf_ip_is_counted($ip)
        : (!function_exists('waf_ip_is_infrastructure') || !waf_ip_is_infrastructure($ip));

    $allowed = function_exists('waf_ip_lists') ? waf_ip_lists() : array('allow' => array());
    $address_subject = pg_login_throttle_address_subject($ip, $address_counted, $allowed['allow']);

    if ($address_subject !== '') {
        $subjects['a'] = $address_subject;
    }

    $account = pg_login_throttle_account_subject($identifier);

    if ($account !== '') {
        $subjects['u'] = $account;
    }

    return $subjects;
}

/**
 * The account subject of a typed name: the key the user table's collation
 * sorts it under (WEIGHT_STRING()), so every spelling the sign-in query
 * takes for the same account counts on one counter. Lower case alone left
 * "ádmin", "ADMİN" or a full-width "ａdmin" a fresh counter each, while
 * validate_login() found the account "admin" for all of them: the account
 * limit, the one that stops guessing spread over many addresses, never
 * closed. A made-up name is folded the same way, so the counting tells
 * nothing about which names exist. '' for an empty name.
 *
 * @param mixed $identifier the email address or username typed
 * @return string
 */
function pg_login_throttle_account_subject($identifier)
{
    static $keys = array();

    // Both spellings of an address's domain are one account, so one counter.
    $identifier = is_scalar($identifier) ? pg_email_one_spelling(trim((string) $identifier)) : '';

    if ($identifier === '') {
        return '';
    }

    if (isset($keys[$identifier])) {
        return $keys[$identifier];
    }

    $key = '';
    $collation = pg_login_identifier_collation();

    if ($collation !== '') {
        $charset = substr($collation, 0, strpos($collation . '_', '_'));
        $result = db_q("SELECT HEX(WEIGHT_STRING(CONVERT(_utf8mb4? USING " . $charset . ") COLLATE " . $collation . "))", array($identifier));
        $row = $result ? mysqli_fetch_row($result) : null;

        if (is_array($row) && isset($row[0]) && ((string) $row[0] !== '')) {
            $key = 'w:' . strtolower((string) $row[0]);
        }
    }

    // No database to ask (the test runner) or no answer: the same folding
    // done in PHP, without case, the marks a letter decomposes into and
    // compatibility forms.
    if ($key === '') {
        $folded = $identifier;

        if (class_exists('Normalizer')) {
            $decomposed = Normalizer::normalize($folded, Normalizer::FORM_KD);

            if (is_string($decomposed)) {
                $folded = (string) preg_replace('/\p{Mn}+/u', '', $decomposed);
            }
        }

        $key = 'f:' . mb_strtolower($folded, 'UTF-8');
    }

    $keys[$identifier] = $key;

    return $key;
}

/**
 * The collation of user.user_username, the one validate_login() compares
 * the typed name with, read once per request; '' when there is no
 * connection to ask or the answer is not a collation name.
 *
 * @return string
 */
function pg_login_identifier_collation()
{
    static $collation = null;

    if ($collation !== null) {
        return $collation;
    }

    $collation = '';

    if (!class_exists('db', false) || !isset(db::$con) || !db::$con) {
        return $collation;
    }

    $result = @mysqli_query(db::$con, "SHOW FULL COLUMNS FROM user WHERE Field = 'user_username'");
    $row = $result ? mysqli_fetch_assoc($result) : null;
    $name = (is_array($row) && isset($row['Collation'])) ? (string) $row['Collation'] : '';

    if (preg_match('/^[a-z0-9]+_[a-z0-9_]+$/', $name) === 1) {
        $collation = $name;
    }

    return $collation;
}

/**
 * Whether this address or this account is locked out right now: the check
 * of pg_login_throttle_guard() without its answer, for a caller that refuses
 * in its own shape (passkey.php answers JSON). False while the throttle is
 * off.
 */
function pg_login_throttle_locked($identifier)
{
    if (!pg_login_throttle_enabled()) {
        return false;
    }

    $limits = pg_login_throttle_limits();

    foreach (pg_login_throttle_subjects($identifier) as $scope => $subject) {
        if (waf_rate_hold_state($subject, 'lock' . $scope, $limits['lockout'])['hits'] > 0) {
            return true;
        }
    }

    return false;
}

/**
 * Stop the request when this address or this account is already locked out.
 *
 * Called before the password is checked, so a locked-out attempt costs one
 * indexed read and never reaches the credential comparison at all.
 *
 * The message deliberately does not say which of the two limits was hit, and
 * is the same whether or not the account exists: telling an attacker that
 * they found a real username is the one thing a sign-in screen should never
 * volunteer.
 */
function pg_login_throttle_guard($identifier)
{
    if (pg_login_throttle_locked($identifier)) {
        pg_login_throttle_deny(pg_login_throttle_limits());
    }
}

/**
 * Count a failure and open a lockout once the limit is passed.
 *
 * The lockout is a second, longer bucket rather than the counting window
 * itself. With one bucket the attacker simply waits for the window to roll
 * and gets the full allowance again; with two, passing the limit costs them
 * the lockout period no matter where in the window it happened.
 */
function pg_login_record_failure($identifier)
{
    if (!pg_login_throttle_enabled()) {
        return;
    }

    // Rows in waf_rate are only ever created by failures, so the cleaner rides
    // along with them and the mess arrives with its own broom. It cannot ride
    // on waf_sweep(): that sits behind the firewall's off switch, and a site
    // running this throttle with the firewall off would never delete a row.
    //
    // A sign-in attempt against a user name that does not exist is counted
    // like any other failure, which is what stops an attacker learning which
    // names are real by watching what gets counted - but it also means every
    // made-up name an attacker tries writes its own row.
    if (mt_rand(1, 50) === 1) {
        waf_rate_sweep();
    }

    $limits = pg_login_throttle_limits();
    $locked = array();

    foreach (pg_login_throttle_subjects($identifier) as $scope => $subject) {

        $allowed = ($scope === 'a') ? $limits['attempts_address'] : $limits['attempts'];

        if (waf_rate_record($subject, 'fail' . $scope, $limits['window']) <= $allowed) {
            continue;
        }

        waf_rate_hold($subject, 'lock' . $scope);
        $locked[] = $scope;
    }

    if (!$locked) {
        return;
    }

    // Which of the two closed: 'u' the account, 'a' the visitor's address.
    // Both can close on the same attempt, and the account is the more useful
    // one to name because it is the one an operator can lift by hand.
    $account_closed = in_array('u', $locked, true);

    // Both logs are the shop's to read, whatever the sign-in page speaks.
    $subject_label = $account_closed
        ? trim((string) $identifier)
        : pg_log_lang(array('string' => 'this address'));

    // Report the allowance that actually closed, not the account one, or the
    // log would claim an address shut after ten failures when it took fifty.
    $closed_at = $account_closed ? $limits['attempts'] : $limits['attempts_address'];

    log_activity(
        pg_log_lang(array(
            'string' => 'sign-in locked for {var:1} after {var:2} failed attempts',
            'vars'   => array($subject_label, $closed_at))),
        'UNKNOWN');

    // Also recorded in the firewall log. That is the screen an operator
    // watches while a site is being probed, and a sign-in lockout belongs in
    // the same picture as a rate limit. Written whether or not the firewall is
    // switched on: waf_log_event() only needs the log table, and the throttle
    // carries its own switch.
    //
    // The action is 'rate' rather than a new value so that the screen's
    // existing badge and its blocked total both count it; the category is what
    // separates these from request rate limiting.
    if (function_exists('waf_log_event')) {
        waf_log_event(
            'rate',
            'login-lock',
            'login',
            7,
            mb_substr($subject_label, 0, 64),
            $closed_at . '/' . (int) ($limits['window'] / 60) . ' min');
    }

    pg_login_throttle_deny($limits);
}

/**
 * Forget the account's failures after a successful sign-in.
 *
 * The address counter is deliberately left alone. Clearing it would hand an
 * attacker who holds one valid account a way to reset the limit between runs
 * of guesses against every other account.
 */
function pg_login_throttle_pass($identifier)
{
    if (!pg_login_throttle_enabled()) {
        return;
    }

    $subjects = pg_login_throttle_subjects($identifier);

    if (isset($subjects['u'])) {
        waf_rate_clear($subjects['u'], 'failu');
        waf_rate_clear($subjects['u'], 'locku');
    }
}

/**
 * Refuse the attempt.
 *
 * 429 with Retry-After rather than a form error, so that a script reading
 * status codes is told to back off and the browser is not invited to resubmit
 * the login form.
 */
function pg_login_throttle_deny($limits)
{
    // A lockout is a refusal like any other for the plain-text log: a host
    // that keeps arriving at a locked door is what fail2ban is for.
    if (function_exists('waf_text_log') && function_exists('waf_client_ip')) {
        waf_text_log('DENY', waf_client_ip(), array('status' => 429, 'rule' => 'login-lock'));
    }

    // The external API signs people in from devices through these same
    // counters. It answers in its own shape and through its own exit, which
    // also writes the request to its log.
    if (defined('PG_API_ENTRY') && function_exists('api_fail') && function_exists('api_extra_headers')) {
        api_extra_headers('Retry-After', (string) (int) $limits['lockout']);

        api_fail(429, 'rate_limited', lang(array(
            'string' => 'Too many failed sign-in attempts. Please wait {var:1} minutes and try again.',
            'vars'   => (int) ($limits['lockout'] / 60))));
    }

    if (!headers_sent()) {
        http_response_code(429);
        header('Retry-After: ' . (int) $limits['lockout']);
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }

    // An endpoint's caller is reading json, not a page. Sending it the styled
    // error screen would leave it with a parse failure where a plain refusal
    // was meant, and the reason for the refusal would never be seen.
    if (defined('API_USERNAME')) {

        if (!headers_sent()) {
            header('Content-Type: application/json');
        }

        print encode_json(array(
            'status'  => 'error',
            'message' => lang(array(
                'string' => 'Too many failed sign-in attempts. Please wait {var:1} minutes and try again.',
                'vars'   => (int) ($limits['lockout'] / 60)))));

        exit();
    }

    output_error(
        lang(array(
            'string' => 'Too many failed sign-in attempts. Please wait {var:1} minutes and try again.',
            'vars'   => (int) ($limits['lockout'] / 60)))
        . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// ---- The sign-in question: a step between counting and locking out --------
//
// The lockout is the last resort and it is blunt: it turns away the account's
// owner along with the guesser. Before it, from a few failures on, an attempt
// has to answer a small arithmetic question. A person answers it in a second;
// a script working through a password list does not.
//
// A wrong answer is counted as a failed attempt - the same counters, the same
// lockout at the end - and deliberately NOT as a firewall offence. An offence
// count ends in an automatic ban of the whole address, and this question is
// meant to be the step BEFORE the lockout, not something harsher than it: a
// handful of wrong answers from one machine in an office must not put the
// office, its administrator included, behind a 403 for an hour.

/**
 * From how many failures on the question is asked. 0 switches it off.
 */
function pg_login_captcha_after()
{
    if (!pg_login_throttle_enabled()) {
        return 0;
    }

    return max(0, min(100, (int) waf_setting('login_throttle_captcha_after', 3)));
}

/**
 * Does this attempt owe an answer?
 *
 * Decided from the same counters the lockout uses, never from the session:
 * an attacker who discards the cookie discards a session flag with it, but
 * the failures counted against their address and against the account stay
 * counted. Read without counting - asking is not an attempt.
 */
function pg_login_captcha_required($identifier)
{
    $after = pg_login_captcha_after();

    if ($after <= 0) {
        return false;
    }

    $limits = pg_login_throttle_limits();

    foreach (pg_login_throttle_subjects($identifier) as $scope => $subject) {
        if (waf_rate_hits($subject, 'fail' . $scope, $limits['window']) >= $after) {
            return true;
        }
    }

    return false;
}

/**
 * Issue a question and keep its answer in the session.
 *
 * Unlike the form captcha elsewhere in the software, the answer is not
 * carried in the form: this question exists to stop a script, and a script
 * reads a hidden field as easily as a person reads the question. One
 * question per issue; used or wrong, it is gone.
 */
function pg_login_captcha_issue()
{
    $first  = mt_rand(1, 9);
    $second = mt_rand(1, 9);

    $_SESSION['software']['login_captcha'] = array('answer' => $first + $second, 'issued' => time());

    return lang(array('string' => 'What is {var:1} + {var:2} ?', 'vars' => array($first, $second)));
}

/**
 * Check the answer against the question this session was issued, and
 * consume the question either way. Ten minutes to answer.
 *
 * Returns 'ok', 'wrong' (also for a missing or malformed question: a script
 * that drops the session must not escape the counter) or 'expired' (a
 * well-formed question older than ten minutes, whatever the answer).
 */
function pg_login_captcha_check($answer)
{
    $pending = isset($_SESSION['software']['login_captcha']) ? $_SESSION['software']['login_captcha'] : null;

    unset($_SESSION['software']['login_captcha']);

    if (!is_array($pending) || !isset($pending['answer']) || !isset($pending['issued'])) {
        return 'wrong';
    }

    if (((int) $pending['issued'] + 600) < time()) {
        return 'expired';
    }

    // An answer posted as an array (login_captcha_answer[]=) is a wrong one.
    $answer = is_scalar($answer) ? trim((string) $answer) : '';

    return (preg_match('/^\d{1,2}$/', $answer) && ((int) $answer === (int) $pending['answer'])) ? 'ok' : 'wrong';
}

/**
 * Stop a sign-in attempt that owes an answer.
 *
 * Called right after pg_login_throttle_guard(), before the password is
 * looked at. The request ends on the question screen in three cases: no
 * answer was sent, the question ran out, or the answer was wrong. A wrong answer is recorded as a failed
 * attempt and as a firewall log entry, so it is visible and eventually locks
 * the address or the account out like any other failure - but it is not an
 * offence; see above.
 *
 * $screen names the form to rebuild: 'action' (URL), 'identifier' and
 * 'password' (field names). Hidden fields the original form carried travel
 * through the question screen by name; see pg_login_captcha_passthrough().
 */
function pg_login_captcha_gate($identifier, $liveform, $screen)
{
    if (!pg_login_captcha_required($identifier)) {
        return;
    }

    if (!isset($_POST['login_captcha_answer'])) {
        pg_login_captcha_screen($identifier, $liveform, $screen, '');
    }

    $outcome = pg_login_captcha_check($_POST['login_captcha_answer']);

    if ($outcome === 'ok') {
        return;
    }

    // A question left open too long is not a guess: the answer was never
    // compared and the password never looked at, so nothing is counted. The
    // request still ends on a new question, so this opens no way past it.
    if ($outcome === 'expired') {
        if (function_exists('waf_log_event')) {
            waf_log_event('log', 'login-captcha', 'login', 3, mb_substr(trim((string) $identifier), 0, 64), 'question expired');
        }

        pg_login_captcha_screen($identifier, $liveform, $screen, lang('The question was open for more than 10 minutes. Please answer the new one.'));
    }

    if (function_exists('waf_log_event')) {
        waf_log_event('log', 'login-captcha', 'login', 3, mb_substr(trim((string) $identifier), 0, 64), 'wrong answer');
    }

    // Counted like a wrong password: the lockout that follows enough of them
    // is the ceiling on guessing the answer. Ends the request itself when
    // that lockout closes.
    pg_login_record_failure($identifier);

    pg_login_captcha_screen($identifier, $liveform, $screen, lang('That answer is not right. Please try the new question.'));
}

/**
 * The same screen after a refused password, when the next attempt will owe
 * an answer anyway: shown now, with the sign-in error on it, instead of a
 * bounce to the plain form that would only stop the visitor again.
 */
function pg_login_captcha_after_failure($identifier, $liveform, $screen)
{
    if (!pg_login_captcha_required($identifier)) {
        return;
    }

    pg_login_captcha_screen($identifier, $liveform, $screen, '');
}

/**
 * The hidden fields a sign-in form may carry, taken from the request by name
 * so the question screen can hand them on. Names only - nothing else in the
 * request is echoed back.
 */
function pg_login_captcha_passthrough()
{
    $hidden = array();

    foreach (array('login', 'send_to', 'return_to', 'login_region', 'allow_guest', 'remember_me', 'login_remember_me', 'require_cookies') as $name) {
        if (isset($_POST[$name]) && is_scalar($_POST[$name]) && (string) $_POST[$name] !== '') {
            $hidden[$name] = (string) $_POST[$name];
        }
    }

    return $hidden;
}

/**
 * The Bootstrap 6 card a sign-in screen without a site page is drawn on
 * inside output_header_secure(): forgot password, set password, the device
 * limit question, the subscription confirmation and the logout screen.
 * $icon is a Bootstrap Icons name (bi-key), $title plain text, $body HTML.
 */
function pg_secure_card($icon, $title, $body)
{
    return
        '<main class="container py-7 md:py-12">
            <div class="card mx-auto shadow-sm" style="max-width: 28rem;">
                <div class="card-body p-7">
                    <h1 class="h4 mb-5"><i class="bi ' . h($icon) . ' me-3" aria-hidden="true"></i>' . h($title) . '</h1>
                    ' . pg_tr_script_screen($body) . '
                </div>
            </div>
        </main>';
}

/**
 * Two or more cards side by side (one under the other below lg) inside
 * output_header_secure(), for a screen without a site page that offers more
 * than one form: the registration and membership entrance's sign-in and
 * sign-up. $cards is a list of array($icon, $title, $body) as pg_secure_card()
 * takes them; the first title is the page's h1. $messages (HTML) stands above
 * the cards, as both forms' answers do.
 */
function pg_secure_cards(array $cards, $messages = '')
{
    $columns = '';
    $level = 1;

    foreach ($cards as $card) {
        $columns .=
            '<div class="lg:col-6">
                <div class="card shadow-sm h-100">
                    <div class="card-body p-7">
                        <h' . $level . ' class="h4 mb-5"><i class="bi ' . h($card[0]) . ' me-3" aria-hidden="true"></i>' . h($card[1]) . '</h' . $level . '>
                        ' . pg_tr_script_screen($card[2]) . '
                    </div>
                </div>
            </div>';
        $level = 2;
    }

    return
        '<main class="container py-7 md:py-12">
            <div class="mx-auto" style="max-width: 60rem;">
                ' . $messages . '
                <div class="row g-7">
                    ' . $columns . '
                </div>
            </div>
        </main>';
}

/**
 * The mark of a field the form is refused without, for the end of its
 * label. Screen readers say it from the field's `required`.
 *
 * @return string HTML
 */
function pg_secure_required_mark()
{
    return '<span class="pg-required-marker fg-danger ms-1" aria-hidden="true">*</span>';
}

/**
 * The form rows the default entrance and email preferences screens draw in
 * pg_secure_card() / pg_secure_cards(), on look A's field recipes. $field is
 * the input's HTML (liveform::field() keeps the posted value and marks an
 * error); $id the input's id; $help a line under it (HTML), tied to the input
 * by aria-describedby, before the error's text when the field was refused.
 * Pure but for h().
 */
function pg_secure_field_row($label, $id, $field, $help = '')
{
    $help_id = $id . '_help';

    if ($help !== '') {
        $field = preg_replace('/^(\s*<input\b[^>]*\saria-describedby=")/', '$1' . h($help_id) . ' ', (string) $field, 1, $described);

        if (!$described) {
            $field = preg_replace('/^(\s*<input)\b/', '$1 aria-describedby="' . h($help_id) . '"', (string) $field, 1);
        }
    }

    return
        '<div class="mb-5">
            <label class="pg-field-label" for="' . h($id) . '">' . $label . '</label>
            ' . $field
            . (($help === '') ? '' : '<div class="pg-field-help" id="' . h($help_id) . '">' . $help . '</div>') . '
        </div>';
}

/**
 * Ties the refused fields of a site's own layout to the alert that says why:
 * the alert in $messages gets $id, and every refused field is given
 * aria-invalid and an aria-describedby to it, which liveform::prepare()
 * writes into the layout's own tags. liveform::field() does the same for the
 * fields it draws, with a text under each.
 *
 * @param liveform $form
 * @param string   $messages the form's get_messages()
 * @param string   $id       the alert's id
 * @return string $messages
 */
function pg_form_errors_named($form, $messages, $id)
{
    $errors = $form->field_error_texts();

    if (!$errors) {
        return $messages;
    }

    $messages = preg_replace('/<div class="software_error\b/', '<div id="' . h($id) . '" class="software_error', (string) $messages, 1, $named);

    foreach ($named ? array_keys($errors) : array() as $field) {
        $form->set($field, 'aria-invalid', 'true');
        $form->set($field, 'aria-describedby', $id);
    }

    return $messages;
}

/**
 * Moves a layout's autofocus to the first refused control, which names the
 * reason (pg_form_mark_invalid_controls()): with the focus on another field
 * a screen reader reads that field alone. A layout that focuses nothing, or
 * whose focused control was refused itself, stays as it is.
 *
 * @param array $tree   the widget's tree
 * @param array $errors liveform::field_error_texts()
 * @return void
 */
function pg_form_focus_refused_control(&$tree, $errors)
{
    $refused = '';
    $focused = array();

    foreach ($errors ? _pg_member_controls($tree) : array() as $control) {
        if (($refused === '') && array_key_exists($control['name'], $errors)) {
            $refused = $control['name'];
        }

        if (array_key_exists('autofocus', _pg_cf_node_attrs($control['node']))) {
            $focused[] = $control['name'];
        }
    }

    if (($refused === '') || !$focused || array_intersect($focused, array_keys($errors))) {
        return;
    }

    foreach ($focused as $name) {
        _pg_member_edit_control($tree, $name, function (&$node) {
            _pg_member_set_attr($node, 'autofocus', null);
        });
    }

    _pg_member_edit_control($tree, $refused, function (&$node) {
        _pg_member_set_attr($node, 'autofocus', '');
    });
}

/**
 * A checkbox row on look A's checkbox recipe; $box is the input's HTML with
 * class pg-checkbox, $label its text (HTML).
 */
function pg_secure_check_row($id, $box, $label)
{
    return
        '<div class="d-flex align-items-start gap-3 mb-5">
            ' . $box . '
            <label class="pg-text-2" for="' . h($id) . '">' . $label . '</label>
        </div>';
}

/**
 * The "Forgot password?" link of a default entrance screen, carrying the
 * address the visitor goes on to.
 */
function pg_secure_forgot_password_link($send_to)
{
    $query = ((string) $send_to !== '') ? '?send_to=' . urlencode((string) $send_to) : '';

    return '<a class="forgot_button" href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/forgot_password.php' . $query) . '">' . h(lang('Forgot password?')) . '</a>';
}

/**
 * The strong password rules under a sign-up's password field, '' while the
 * site does not ask for a strong password.
 */
function pg_secure_password_rules()
{
    return (STRONG_PASSWORD == true) ? get_strong_password_requirements() : '';
}

/**
 * The registration entrance's default screen (a site without a Registration
 * Entrance page, get_registration_entrance()): Login and Register cards
 * (pg_secure_cards()). $args: login_form, register_form (liveforms),
 * action_url, send_to, allow_guest_hidden_field (HTML), guest (bool: "Continue
 * as a Guest" is offered), forgot_password_link (bool), captcha_fields (HTML).
 * The names, ids and hidden fields are the system layout's.
 */
function pg_registration_entrance_default_cards(array $args)
{
    $login_form = $args['login_form'];
    $register_form = $args['register_form'];
    $action = h($args['action_url']);
    $send_to = h($args['send_to']);
    $guest_field = $args['allow_guest_hidden_field'];

    $login =
        '<form action="' . $action . '" method="post" id="login-form">
            ' . get_token_field() . '
            <input type="hidden" name="login" value="true">
            <input type="hidden" name="send_to" value="' . $send_to . '">
            <input type="hidden" name="require_cookies" value="true">
            ' . $guest_field
        . pg_secure_field_row(h(lang('Email or username')), 'login_email', $login_form->field(array(
            'type' => 'text',
            'id' => 'login_email',
            'name' => 'email',
            'class' => 'pg-input',
            'required' => 'true',
            'autocomplete' => 'username',
            'spellcheck' => 'false')))
        . pg_secure_field_row(h(lang('Password')), 'login_password', $login_form->field(array(
            'type' => 'password',
            'id' => 'login_password',
            'name' => 'password',
            'class' => 'pg-input',
            'required' => 'true',
            'autocomplete' => 'current-password',
            'spellcheck' => 'false')))
        . ((REMEMBER_ME == true) ? pg_secure_check_row('login_remember_me', $login_form->field(array(
            'type' => 'checkbox',
            'id' => 'login_remember_me',
            'name' => 'login_remember_me',
            'value' => '1',
            'class' => 'pg-checkbox')), h(lang('Remember Me'))) : '') . '
            <button type="submit" name="submit_login" value="Login" class="pg-button pg-button-fill w-100 login_button">' . h(lang('Login')) . '</button>
        </form>'
        . ($args['forgot_password_link'] ? '<p class="mt-5 mb-0 text-center">' . pg_secure_forgot_password_link($args['send_to']) . '</p>' : '');

    // A visitor sent here from the checkout may go on without an account.
    if ($args['guest']) {
        $login .=
            '<hr class="my-7">
            <form action="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/registration_entrance.php') . '" method="post" id="guest-form">
                ' . get_token_field() . '
                <input type="hidden" name="continue" value="true">
                <input type="hidden" name="send_to" value="' . $send_to . '">
                ' . $guest_field . '
                <p class="pg-text-2 mb-3">' . h(lang('Continue as a Guest')) . '</p>
                <button type="submit" name="submit_continue" value="Continue" class="pg-button pg-button-quiet w-100 guest_button">' . h(lang('Continue')) . '</button>
            </form>';
    }

    $rules = pg_secure_password_rules();

    $register =
        '<form action="' . $action . '" method="post" id="register-form">
            ' . get_token_field() . '
            <input type="hidden" name="register" value="true">
            <input type="hidden" name="opt_in_displayed" value="true">
            <input type="hidden" name="send_to" value="' . $send_to . '">
            <input type="hidden" name="require_cookies" value="true">
            ' . $guest_field;

    // While the site does not say whether an address has an account, the
    // password is chosen after the link of the e-mail (confirm_sign_up.php).
    $after_link = pg_email_confirmation_on();

    foreach (array(
        array('first_name', 'first_name', 'text', lang('First Name'), 'given-name'),
        array('last_name', 'last_name', 'text', lang('Last Name'), 'family-name'),
        array('username', 'username', 'text', lang('Username'), 'username'),
        array('register_email', 'email', 'email', lang('Email'), 'email'),
        array('register_password', 'password', 'password', lang('Password'), 'new-password'),
        array('password_verify', 'password_verify', 'password', lang('Confirm Password'), 'new-password')) as $field) {

        if ($after_link && ($field[2] === 'password')) {
            continue;
        }

        $register .= pg_secure_field_row(h($field[3]) . pg_secure_required_mark(), $field[0], $register_form->field(array(
            'type' => $field[2],
            'id' => $field[0],
            'name' => $field[1],
            'class' => 'pg-input',
            'required' => 'true',
            'autocomplete' => $field[4],
            'spellcheck' => 'false')), ($field[0] === 'register_password') ? $rules : '');
    }

    if (!$after_link && (PASSWORD_HINT == true)) {
        $register .= pg_secure_field_row(h(lang('Password Hint')), 'password_hint', $register_form->field(array(
            'type' => 'text',
            'id' => 'password_hint',
            'name' => 'password_hint',
            'maxlength' => '100',
            'class' => 'pg-input')));
    }

    if (REMEMBER_ME == true) {
        $register .= pg_secure_check_row('register_remember_me', $register_form->field(array(
            'type' => 'checkbox',
            'id' => 'register_remember_me',
            'name' => 'register_remember_me',
            'value' => '1',
            'class' => 'pg-checkbox')), h(lang('Remember Me')));
    }

    $register .= pg_secure_check_row('opt_in', $register_form->field(array(
            'type' => 'checkbox',
            'id' => 'opt_in',
            'name' => 'opt_in',
            'value' => '1',
            'class' => 'pg-checkbox')), h(OPT_IN_LABEL))
        . $args['captcha_fields'] . '
            <button type="submit" name="submit_register" value="Register" class="pg-button pg-button-fill w-100 register_button">' . h(lang('Register')) . '</button>
            ' . pg_signin_buttons($args['send_to']) . '
        </form>';

    return pg_secure_cards(array(
        array('bi-box-arrow-in-right', lang('Login'), $login),
        array('bi-person-plus', lang('Register'), $register)),
        $login_form->get_messages() . $register_form->get_messages());
}

/**
 * The membership entrance's default screen (a site without a Membership
 * Entrance page, get_membership_entrance()): Login and Register cards on one
 * liveform. $args: form (liveform), action_url, send_to,
 * forgot_password_link (bool), signin_buttons (HTML). The names and hidden
 * fields are the system layout's; the password is asked for after the link of
 * the e-mail (confirm_membership.php).
 */
function pg_membership_entrance_default_cards(array $args)
{
    $form = $args['form'];
    $action = h($args['action_url']);
    $send_to = h($args['send_to']);
    $hidden =
        '<input type="hidden" name="send_to" value="' . $send_to . '">
        <input type="hidden" name="require_cookies" value="true">';

    $login =
        '<form action="' . $action . '" method="post" id="login-form">
            ' . get_token_field() . '
            <input type="hidden" name="login" value="true">
            ' . $hidden
        . pg_secure_field_row(h(lang('Email or username')), 'login_email_address', $form->field(array(
            'type' => 'text',
            'id' => 'login_email_address',
            'name' => 'u',
            'class' => 'pg-input',
            'required' => 'true',
            'autocomplete' => 'username',
            'spellcheck' => 'false')))
        . pg_secure_field_row(h(lang('Password')), 'login_password', $form->field(array(
            'type' => 'password',
            'id' => 'login_password',
            'name' => 'p',
            'class' => 'pg-input',
            'required' => 'true',
            'autocomplete' => 'current-password',
            'spellcheck' => 'false')))
        . ((REMEMBER_ME == true) ? pg_secure_check_row('login_remember_me', $form->field(array(
            'type' => 'checkbox',
            'id' => 'login_remember_me',
            'name' => 'login_remember_me',
            'value' => '1',
            'class' => 'pg-checkbox')), h(lang('Remember Me'))) : '') . '
            <button type="submit" name="submit_login" value="Login" class="pg-button pg-button-fill w-100 login_button">' . h(lang('Login')) . '</button>
        </form>'
        . ($args['forgot_password_link'] ? '<p class="mt-5 mb-0 text-center">' . pg_secure_forgot_password_link($args['send_to']) . '</p>' : '');

    $register =
        '<form action="' . $action . '" method="post" id="register-form">
            ' . get_token_field() . '
            <input type="hidden" name="register" value="true">
            <input type="hidden" name="opt_in_displayed" value="true">
            ' . $hidden;

    foreach (array(
        array('member_id', 'text', MEMBER_ID_LABEL, 'off', 'true'),
        array('first_name', 'text', lang('First Name'), 'given-name', 'true'),
        array('last_name', 'text', lang('Last Name'), 'family-name', 'true'),
        array('username', 'text', lang('Username'), 'username', 'true'),
        array('email_address', 'email', lang('Email'), 'email', 'true')) as $field) {

        $register .= pg_secure_field_row(h($field[2]) . pg_secure_required_mark(), $field[0], $form->field(array(
            'type' => $field[1],
            'id' => $field[0],
            'name' => $field[0],
            'class' => 'pg-input',
            'required' => $field[4],
            'autocomplete' => $field[3],
            'spellcheck' => 'false')));
    }

    if (REMEMBER_ME == true) {
        $register .= pg_secure_check_row('register_remember_me', $form->field(array(
            'type' => 'checkbox',
            'id' => 'register_remember_me',
            'name' => 'register_remember_me',
            'value' => '1',
            'class' => 'pg-checkbox')), h(lang('Remember Me')));
    }

    $register .= pg_secure_check_row('opt_in', $form->field(array(
            'type' => 'checkbox',
            'id' => 'opt_in',
            'name' => 'opt_in',
            'value' => '1',
            'class' => 'pg-checkbox')), h(OPT_IN_LABEL)) . '
            <button type="submit" name="submit_register" value="Register" class="pg-button pg-button-fill w-100 register_button">' . h(lang('Register')) . '</button>
            ' . $args['signin_buttons'] . '
        </form>';

    // Every message, the notice of a provider sign-in that matched no
    // account among them: output_errors() alone left that notice unseen.
    return pg_secure_cards(array(
        array('bi-box-arrow-in-right', lang('Login'), $login),
        array('bi-person-vcard', lang('Register'), $register)),
        $form->get_messages());
}

/**
 * Render the question screen and end the request.
 *
 * The form asks for the account and the password again - the password is
 * never carried across - plus the answer. The liveform's own messages are
 * printed and then cleared, so the plain sign-in form does not repeat them
 * on its next visit.
 *
 * The two credential inputs carry the SAME name and id as the sign-in form
 * they stand in for, and the usual autocomplete tokens. Password managers
 * match a saved entry on those; with ids of this screen's own invention they
 * either left the fields alone or filled a different saved entry, and the
 * visitor - seeing the manager's icon on the field - submitted what looked
 * like their password and was told it was wrong. A screen that asks for a
 * password has to look like the screen the password was saved on.
 */
function pg_login_captcha_screen($identifier, $liveform, $screen, $message)
{
    $question = pg_login_captcha_issue();

    $hidden = '';

    foreach (pg_login_captcha_passthrough() as $name => $value) {
        $hidden .= '<input type="hidden" name="' . h($name) . '" value="' . h($value) . '"/>' . "\n";
    }

    $messages = '';
    $password_refused = false;

    if (is_object($liveform) && method_exists($liveform, 'output_errors')) {
        $messages .= $liveform->output_errors();
        $password_refused = method_exists($liveform, 'check_field_error') && $liveform->check_field_error($screen['password']);

        // The caller copied the posted fields into the session before asking;
        // the password does not stay there while the question is pending.
        if (method_exists($liveform, 'assign_field_value')) {
            $liveform->assign_field_value($screen['password'], '');
        }
    }

    if ($message !== '') {
        $messages .= '<div class="alert theme-danger" role="alert"><i class="bi bi-exclamation-triangle-fill me-3" aria-hidden="true"></i>' . h($message) . '</div>';
    }

    // The focused password field names the message, and so does the answer's
    // field when the message is about the answer.
    $described = '';

    if ($messages !== '') {
        $messages = '<div id="login_captcha_message">' . $messages . '</div>';
        $described = ' aria-describedby="login_captcha_message"';
    }

    // The forgot password link and the other ways in the sign-in card offers.
    // The passkey and provider sign-ins are answered before this gate, so
    // offering them opens no way past the question.
    $send_to = isset($_POST['send_to']) && is_scalar($_POST['send_to']) ? (string) $_POST['send_to'] : '';

    $forgot_password_link = '';

    if (FORGOT_PASSWORD_LINK == true) {
        $forgot_password_link = '<a class="text-center" href="' . h(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/forgot_password.php', $send_to)) . '">' . lang('Forgot password?') . '</a>';
    }

    $signin_buttons = pg_signin_buttons($send_to, false);

    $links = '';

    if (($forgot_password_link !== '') || ($signin_buttons !== '')) {
        $links =
            '<div class="d-flex flex-column gap-3 mt-5">
                ' . $forgot_password_link . '
                ' . $signin_buttons . '
            </div>';
    }

    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }

    echo output_header_secure(array('title' => lang('One More Step')))
        . '<main class="container py-7 md:py-12">
            <div class="card mx-auto shadow-sm" style="max-width: 28rem;">
                <div class="card-body p-7">
                    <h1 class="h4 mb-3"><i class="bi bi-shield-lock me-3" aria-hidden="true"></i>' . lang('One More Step') . '</h1>
                    <p class="fg-secondary mb-5">' . lang('There have been several failed sign-in attempts for this account or from this address. Please sign in again and answer the question below.') . '</p>
                    ' . $messages . '
                    <form name="login_captcha" action="' . h($screen['action']) . '" method="post" autocomplete="on">
                        ' . get_token_field() . '
                        ' . $hidden . '
                        <div class="mb-5">
                            <label for="' . h($screen['identifier']) . '" class="form-label">' . lang('Email or username') . '</label>
                            <input type="text" id="' . h($screen['identifier']) . '" name="' . h($screen['identifier']) . '" value="' . h((string) $identifier) . '" class="form-control" required="required" autocomplete="username" spellcheck="false"/>
                        </div>
                        <div class="mb-5">
                            <label for="' . h($screen['password']) . '" class="form-label">' . lang('Password') . '</label>
                            <input type="password" id="' . h($screen['password']) . '" name="' . h($screen['password']) . '" class="form-control" required="required" autocomplete="current-password" autofocus="autofocus"' . $described . ($password_refused ? ' aria-invalid="true"' : '') . '/>
                        </div>
                        <div class="mb-7">
                            <label for="login_captcha_answer" class="form-label fw-semibold">' . h($question) . '</label>
                            <input type="number" id="login_captcha_answer" name="login_captcha_answer" class="form-control" style="max-width: 8rem;" min="0" max="18" required="required" autocomplete="off" inputmode="numeric"' . (($message !== '') ? $described : '') . '/>
                        </div>
                        <button type="submit" class="btn btn-solid theme-primary w-100">' . lang('Login') . '</button>
                    </form>
                    ' . $links . '
                </div>
            </div>
        </main>'
        . output_footer_secure();

    if (is_object($liveform) && method_exists($liveform, 'unmark_errors')) {
        $liveform->unmark_errors();
    }

    exit();
}

/**
 * Rate limit password reset requests before any expensive work runs.
 *
 * This is a different measure from the sign-in throttle above, which counts
 * FAILURES. A reset request has no failures to count: every accepted one sends
 * an email, and that send holds the request's database connection for as long
 * as the mail server takes to answer.
 *
 * That is what a live site was taken down by on 2026-08-31. A bot posted to
 * forgot_password.php in a loop; each request occupied a connection across an
 * SMTP round trip; max_user_connections filled; and from then on every request
 * to the site - the administrator's own panel included - died before it could
 * reach the firewall that would have stopped the bot.
 *
 * Two counters, because they answer different attacks:
 *
 *   address   one machine hammering the endpoint (the resource exhaustion)
 *   target    many machines aimed at one mailbox (the inbox flood)
 *
 * The window is taken from the sign-in throttle so an operator who widened one
 * widened both, but there is no enable switch: the ceiling sits far above any
 * human use of a password reset form, and the failure it prevents takes the
 * whole site with it. Where waf_rate is unavailable the counter fails open, as
 * every other rate limit in this software does.
 */
function pg_password_reset_limits()
{
    $minutes = (int) waf_setting('login_throttle_minutes', 15);
    $window  = max(1, min(1440, $minutes)) * 60;

    return array(
        // Five in a quarter hour. A person who genuinely lost the email and
        // retried is nowhere near this; a loop reaches it in a second.
        'address'        => 5,
        'address_window' => $window,

        // Three an hour at one mailbox, whatever the source address. The
        // inbox flood is the same attack run from a botnet, and the address
        // counter cannot see it.
        'target'         => 3,
        'target_window'  => 3600);
}

/**
 * The address typed into the forgot password form: one string, else ''
 * (a posted email[] array, which e() would refuse with a TypeError).
 *
 * @param  mixed  $value The form's email field
 * @return string
 */
function pg_password_reset_email($value)
{
    return is_scalar($value) ? (string) $value : '';
}

/**
 * The token the set password form posts back: one string, else '' (a posted
 * k[] list, which hash() refused with a TypeError and an error page on
 * PHP 8; '' answers as a missing token).
 *
 * @param  mixed  $value The form's k field
 * @return string
 */
function pg_set_password_token($value)
{
    return (is_scalar($value) && !is_bool($value)) ? (string) $value : '';
}

// The set password screen: the site's set password page ($page_path, what
// pg_sign_in_screen_url() answers), else the built-in one in the software
// directory, where the links of a site without that page lead. A refused
// password and the confirmation go back there; without the fallback both
// went to the home page, where neither message is printed.
function pg_set_password_screen_path($page_path, $software_path)
{
    if (is_string($page_path) && ($page_path !== '')) {
        return $page_path;
    }

    return $software_path . '/set_password.php';
}

/**
 * The reset link a forgot password request mails: the set password page with
 * the token, and the form's send_to when it names a same-site page other than
 * the home page (the default, which would only override where a staff
 * account lands). get_set_password.php and the set password widget read
 * send_to from their own address and post it back to set_password.php.
 *
 * @param  string $set_password_url Absolute address of the set password page
 * @param  string $token            The plain token
 * @param  mixed  $send_to          The forgot password form's send_to
 * @return string
 */
function pg_password_reset_link($set_password_url, $token, $send_to)
{
    $link = (string) $set_password_url . '?k=' . $token;

    $path = pg_safe_redirect_path($send_to, '/__none__');
    $home = defined('PATH') ? PATH : '/';

    if (($path !== '/__none__') && ($path !== $home)) {
        $link .= '&send_to=' . rawurlencode($path);
    }

    return $link;
}

/**
 * Empty the password fields of a liveform a refused post goes back to. The
 * classic screens' prepare() writes a field's session value into its tag,
 * so a password left there was printed into the page's HTML (and stayed in
 * the session) until the form was drawn.
 *
 * @param  liveform $form
 * @param  array    $fields The password fields' names
 * @return void
 */
function pg_password_fields_clear($form, array $fields)
{
    foreach ($fields as $field) {
        $form->assign_field_value($field, '');
    }
}

/**
 * @param  string $email Address the reset was requested for
 * @param  string $text  What a refusal says, '' for the password reset's
 * @return void          Denies and exits when either ceiling is passed
 */
function pg_password_reset_guard($email = '', $text = '')
{
    if (!function_exists('waf_rate_exceeded') || !isset(db::$con) || !db::$con) {
        return;
    }

    $limits = pg_password_reset_limits();

    $ip = function_exists('waf_client_ip') ? waf_client_ip() : '';

    // Per subject, not per address: for IPv6 that is the /64, or the ceiling
    // would be a fresh allowance on every address of the same sender.
    if ($ip !== '' && function_exists('waf_ip_subject')) {
        $ip = waf_ip_subject($ip);
    }

    if ($ip !== '' && waf_rate_exceeded($ip, 'pwreset-ip', $limits['address'], $limits['address_window'])) {
        pg_password_reset_deny($limits['address_window'], $text);
    }

    $wait = pg_password_reset_target_wait($email);

    if ($wait > 0) {
        pg_password_reset_deny($wait, $text);
    }
}

/**
 * Count a reset request against the mailbox it asks for, and say how long
 * to wait: 0 while the mailbox is within its limit. Half of
 * pg_password_reset_guard(), on its own for a caller whose address is not
 * the visitor's and that refuses in its own shape (the storefront API); one
 * mailbox has one allowance through both.
 *
 * @param  string $email Address the reset was requested for
 * @return int           Seconds, 0 when the request may go on
 */
function pg_password_reset_target_wait($email)
{
    if (!function_exists('waf_rate_exceeded') || !isset(db::$con) || !db::$con) {
        return 0;
    }

    // Normalised and hashed: the counter needs to recognise the same mailbox
    // again, not to keep a list of who asked. Case folding stops Foo@ and foo@
    // counting as two mailboxes.
    $email = trim((string) $email);

    if ($email === '') {
        return 0;
    }

    $limits = pg_password_reset_limits();
    $target = sha1(mb_strtolower($email, 'UTF-8'));

    return waf_rate_exceeded($target, 'pwreset-to', $limits['target'], $limits['target_window']) ? $limits['target_window'] : 0;
}

/**
 * Refuse a reset request that passed a ceiling.
 *
 * The message says nothing about the address it was asked for. This form is
 * reachable without signing in, so anything that varies with whether an
 * account exists is an oracle for harvesting valid addresses.
 */
function pg_password_reset_deny($retry_after, $text = '')
{
    // Recorded in the firewall log, not just refused.
    //
    // The incident that produced this limiter left NO firewall event at all -
    // the operator found it days later in the PHP error log, by chance. A
    // limiter that turns requests away silently would repeat exactly that:
    // the attack stops working and nobody ever learns it happened.
    //
    // Score 7 puts it above the noise floor without auto-banning on its own;
    // waf_register_offence() accumulates it so a persistent source still ends
    // up banned by the normal path, the refusals of one minute as one offence:
    // a reset wave from one company's address is not an attack.
    if (function_exists('waf_log_event') && isset(db::$con) && db::$con) {

        $blocking = (!function_exists('waf_mode') || waf_mode() === 'block');

        waf_log_event(
            $blocking ? 'rate' : 'would-rate',
            'rate-password-reset',
            'rate',
            7,
            'forgot_password.php',
            (int) round($retry_after / 60) . 'min'
        );

        if (function_exists('waf_register_offence') && function_exists('waf_client_ip')) {
            waf_register_offence(waf_client_ip(), 5, $blocking, true);
        }
    }

    if (!headers_sent()) {
        http_response_code(429);
        header('Retry-After: ' . (int) $retry_after);
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }

    output_error(
        (($text !== '') ? h($text) : lang(array(
            'string' => 'Too many password reset requests. Please wait {var:1} minutes and try again.',
            'vars'   => max(1, (int) round($retry_after / 60)))))
        . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

/**
 * The token of a set password link for an account whose password nobody was
 * told: one a form's auto-registration opened. It is an HMAC of the account
 * and the second the link was issued, under the site's encryption key, so a
 * later request of the same session (the confirmation page) draws the same
 * link from the account id alone and no copy of the token is kept anywhere.
 * Only its sha256 is stored, in user.token, where set_password.php and the
 * set password widget look it up; setting the password clears it, and a
 * forgot password request replaces it, so each link works once.
 *
 * @param int    $user_id
 * @param int    $issued_at unix time the link was issued (user.token_timestamp)
 * @param string $key       the site's ENCRYPTION_KEY
 * @return string 64 hex characters, or '' without an account, a time or a key
 */
function pg_set_password_link_token($user_id, $issued_at, $key)
{
    $user_id = (int) $user_id;
    $issued_at = (int) $issued_at;
    $key = (string) $key;

    if (($user_id <= 0) || ($issued_at <= 0) || ($key === '')) {
        return '';
    }

    return hash_hmac('sha256', 'set-password:' . $user_id . ':' . $issued_at, $key);
}

/**
 * Whether a set password link issued at $issued_at is still accepted at $now.
 * Mirrors the 24 hour check of set_password.php and the set password widget,
 * so no link is shown that those would refuse.
 *
 * @param int $issued_at
 * @param int $now
 * @return bool
 */
function pg_set_password_link_live($issued_at, $now)
{
    $issued_at = (int) $issued_at;

    return ($issued_at > 0) && (($issued_at + 86400) >= (int) $now);
}

/**
 * The address of a set password link: the set password page with the token in
 * "k", the parameter set_password.php and the widget read.
 *
 * @param string $origin scheme and host, e.g. URL_SCHEME . HOSTNAME_SETTING
 * @param string $path   root-relative path of the set password page
 * @param string $token
 * @return string '' without a path or a token
 */
function pg_set_password_link_url($origin, $path, $token)
{
    $path = (string) $path;
    $token = (string) $token;

    if (($path === '') || ($token === '')) {
        return '';
    }

    return (string) $origin . $path . ((strpos($path, '?') === false) ? '?' : '&') . 'k=' . rawurlencode($token);
}

/**
 * Issues a set password link for an account: stores the hash of its token and
 * the issue time on the user row (the columns forgot_password.php uses).
 *
 * @param int $user_id
 * @return bool false when the site has no encryption key of its own to sign with
 */
function pg_set_password_link_issue($user_id)
{
    $issued_at = time();
    $token = pg_set_password_link_token($user_id, $issued_at, pg_encryption_key_own());

    if ($token === '') {
        return false;
    }

    return (bool) db(
        "UPDATE user
        SET
            token = '" . e(hash('sha256', $token)) . "',
            token_timestamp = '" . $issued_at . "'
        WHERE user_id = '" . (int) $user_id . "'");
}

/**
 * Who the order receipt being drawn now is for: 'screen' (the receipt page of
 * the session that placed the order; the default), 'customer' (their copy of
 * the receipt e-mail) or 'store' (the copy for the store's BCC addresses).
 * pg_order_complete_receipt() sets it around each copy it draws. Pass a
 * value to set it, nothing to ask.
 *
 * @param string|null $audience
 * @return string
 */
function pg_order_receipt_audience($audience = null)
{
    static $current = 'screen';

    if (in_array($audience, array('screen', 'customer', 'store'), true)) {
        $current = $audience;
    }

    return $current;
}

/**
 * Whether the account an order's auto-registration opened is handed to the
 * reader of the receipt: the customer's e-mail, and the receipt page unless a
 * staff member placed the order for the customer (ghosting) - that session is
 * not the customer's. Never the store's copy.
 *
 * @param string $audience see pg_order_receipt_audience()
 * @param bool   $ghost    the order was placed by a staff member for the customer
 * @return bool
 */
function pg_order_new_account_for_customer($audience, $ghost)
{
    if ($audience === 'customer') {
        return true;
    }

    return ($audience === 'screen') && !$ghost;
}

/**
 * The copies of an order receipt e-mail: one to the customer with the BCC
 * addresses, or, when the customer's copy carries a link that is theirs alone
 * (to set a password, to withdraw from the order), that copy alone and one
 * copy for each BCC address. An order without an e-mail address has the store's
 * copies alone: a message with a BCC and nobody it is sent to does not go.
 *
 * @param string $customer_email_address
 * @param array  $bcc_email_addresses
 * @param bool   $apart the customer's copy is sent alone
 * @return array list of array('to' => string, 'bcc' => array, 'audience' => 'customer'|'store')
 */
function pg_order_receipt_copies($customer_email_address, $bcc_email_addresses, $apart)
{
    $bcc_email_addresses = array_values(array_filter((array) $bcc_email_addresses, 'strlen'));
    $has_customer = (trim((string) $customer_email_address) !== '');

    if ($has_customer && (!$apart || (count($bcc_email_addresses) === 0))) {
        return array(array('to' => (string) $customer_email_address, 'bcc' => $bcc_email_addresses, 'audience' => 'customer'));
    }

    $copies = $has_customer ? array(array('to' => (string) $customer_email_address, 'bcc' => array(), 'audience' => 'customer')) : array();

    foreach ($bcc_email_addresses as $email_address) {
        $copies[] = array('to' => (string) $email_address, 'bcc' => array(), 'audience' => 'store');
    }

    return $copies;
}

/**
 * The account an order's auto-registration opened, for the receipt being
 * drawn now. pg_order_complete_receipt() sets it from the completion's
 * context around the e-mail copies it draws (array('email_address',
 * 'user_id', 'ghost'), or array() when the order opened none), so a request
 * without a visitor hands over the account too; false clears it. Unset, the
 * receipt page reads the account the session's last order opened. Pass a
 * value to set it, nothing to ask.
 *
 * @param array|false|null $entry
 * @return array|null null when the receipt reads the session
 */
function pg_order_receipt_new_account($entry = null)
{
    static $current = null;

    if (is_array($entry)) {
        $current = $entry;
    } elseif ($entry === false) {
        $current = null;
    }

    return $current;
}

/**
 * The new account the receipt being drawn now names: the one set by
 * pg_order_receipt_new_account(), else the session's.
 *
 * @return array|null
 */
function pg_order_new_account_entry()
{
    $entry = pg_order_receipt_new_account();

    if ($entry === null) {
        $entry = pg_form_account_note('auto_registration', 0);
    }

    return is_array($entry) ? $entry : null;
}

/**
 * Whether the receipt page drawn now says that the account's set password
 * link went by e-mail (kiosk mode, where the page never draws the link). The
 * page tells it once: this takes the note out of the session.
 *
 * @return bool
 */
function pg_order_new_account_link_mailed()
{
    if ((pg_order_receipt_audience() !== 'screen') || (pg_order_receipt_new_account() !== null)) {
        return false;
    }

    $entry = pg_form_account_note('auto_registration', 0, true);

    return is_array($entry) && !empty($entry['link_mailed']);
}

/**
 * The e-mail address of the account the order being drawn opened, or ''.
 *
 * @return string
 */
function pg_order_new_account_email()
{
    $entry = pg_order_new_account_entry();

    // An entry that says the same for every address names one to staff alone.
    if (!empty($entry['one_answer']) && (pg_order_receipt_audience() !== 'store')) {
        return '';
    }

    return (is_array($entry) && isset($entry['email_address'])) ? (string) $entry['email_address'] : '';
}

/**
 * Whether the receipt being drawn now may hand that account over (see
 * pg_order_new_account_for_customer()).
 *
 * @return bool
 */
function pg_order_new_account_drawn_for_customer()
{
    $entry = pg_order_new_account_entry();

    return pg_order_new_account_for_customer(pg_order_receipt_audience(), is_array($entry) && !empty($entry['ghost']));
}

/**
 * The set password link of that account for the customer, or '' (someone
 * else's copy, no account, a page in kiosk mode, or the link was used or
 * expired).
 *
 * @return string
 */
function pg_order_new_account_link()
{
    $entry = pg_order_new_account_entry();

    if (!is_array($entry) || empty($entry['user_id']) || !empty($entry['one_answer']) || !pg_order_new_account_drawn_for_customer()) {
        return '';
    }

    if ((pg_order_receipt_audience() === 'screen') && (!empty($entry['kiosk']) || pg_form_account_in_kiosk($_SESSION))) {
        return '';
    }

    return pg_set_password_link((int) $entry['user_id']);
}

/**
 * The "new account" block of an order receipt, plain text or HTML. The
 * customer gets the address and the link to set a password; anyone else only
 * learns that the order opened an account for the address. No password is
 * ever written.
 *
 * @param string $email_address
 * @param string $set_password_url '' when there is no live link
 * @param bool   $for_customer
 * @param bool   $html
 * @param bool   $link_mailed pg_order_new_account_link_mailed()
 * @return string '' without an account
 */
function pg_order_new_account_block($email_address, $set_password_url, $for_customer, $html, $link_mailed = false)
{
    $email_address = (string) $email_address;
    $set_password_url = (string) $set_password_url;

    if ($email_address === '') {
        return '';
    }

    if (!$for_customer) {
        $line = lang(array('string' => 'A new account was created with this order: {var:1}', 'vars' => array($html ? h($email_address) : $email_address)));

        return $html
            ? '<div class="account heading" style="margin-top: 1em">' . lang('New Account') . '</div>' . "\n" . '<div class="account data"><p>' . $line . '</p></div>'
            : "\n\n" . lang('New Account') . ':' . "\n" . '-------------------------' . "\n" . $line;
    }

    $intro = lang('We have created a new account for you so you can view your orders on our site.');

    if ($html) {
        $out =
            '<div class="account heading" style="margin-top: 1em">' . lang('New Account') . '</div>' . "\n" .
            '<div class="account data">' . "\n" .
            '<p>' . $intro . '</p>' . "\n" .
            '<p>' . lang('Email') . ': ' . h($email_address) . '</p>' . "\n";

        $out .= ($set_password_url !== '')
            ? '<p><a href="' . h($set_password_url) . '">' . lang('Set your password') . '</a></p>' . "\n"
            : '<p>' . h(pg_form_account_no_link_text($link_mailed)) . '</p>' . "\n";

        return $out . '</div>';
    }

    $out =
        "\n\n" . lang('New Account') . ':' . "\n" . '-------------------------' . "\n" .
        $intro . "\n" .
        "\n" .
        lang('Email') . ': ' . $email_address . "\n";

    return $out . (($set_password_url !== '')
        ? lang(array('string' => 'Set your password: {var:1}', 'vars' => array($set_password_url)))
        : pg_form_account_no_link_text($link_mailed));
}

/**
 * The set password link issued for an account by pg_set_password_link_issue(),
 * or '' once it was used, replaced by a forgot password request or expired.
 * The page is the site's set password page (the panel's set_password.php,
 * which draws its own form on a GET, when there is none), in the language of
 * the request; the host is the configured one, as for every link that leaves
 * the request.
 *
 * @param int $user_id
 * @return string
 */
function pg_set_password_link($user_id)
{
    $user_id = (int) $user_id;
    $key = pg_encryption_key_own();

    if (($user_id <= 0) || ($key === '')) {
        return '';
    }

    $row = db_item(
        "SELECT token, token_timestamp
        FROM user
        WHERE user_id = '" . $user_id . "'");

    if (!is_array($row) || empty($row['token']) || !pg_set_password_link_live($row['token_timestamp'], time())) {
        return '';
    }

    $token = pg_set_password_link_token($user_id, $row['token_timestamp'], $key);

    if (($token === '') || !hash_equals((string) $row['token'], hash('sha256', $token))) {
        return '';
    }

    $path = pg_set_password_screen_path(pg_sign_in_screen_url('set password', 'set_password.php'), PATH . SOFTWARE_DIRECTORY);

    // A form sent from a page in another language links to that language's
    // set password page; the software directory is left as it is.
    if (function_exists('pg_tr_active') && pg_tr_active()) {
        pg_tr_load();
        $path = html_entity_decode(pg_tr_rewrite_url($path, pg_tr_prefix(pg_tr_language()), true), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    return pg_set_password_link_url(URL_SCHEME . HOSTNAME_SETTING, $path, $token);
}

/**
 * When the account's pending set password link was issued by the panel
 * (pg_set_password_link_issue(): Create User, an import, Reset Password &
 * Send Link), live or run out; 0 when the stored token is none of those (no
 * token, used, or a "Forgot password" request, whose owner still has a
 * password).
 *
 * @param int $user_id
 * @return int
 */
function pg_set_password_link_issued_at($user_id)
{
    $user_id = (int) $user_id;
    $key = pg_encryption_key_own();

    if (($user_id <= 0) || ($key === '')) {
        return 0;
    }

    $row = db_item(
        "SELECT token, token_timestamp
        FROM user
        WHERE user_id = '" . $user_id . "'");

    if (!is_array($row) || empty($row['token'])) {
        return 0;
    }

    $token = pg_set_password_link_token($user_id, $row['token_timestamp'], $key);

    if (($token === '') || !hash_equals((string) $row['token'], hash('sha256', $token))) {
        return 0;
    }

    return (int) $row['token_timestamp'];
}

/**
 * Whether a set password token has the shape of a signed one
 * (pg_set_password_link_token()); the "Forgot password" mail carries a random
 * token of 16 characters. Pure.
 *
 * @param string $token
 * @return bool
 */
function pg_set_password_token_is_signed($token)
{
    return preg_match('/\A[0-9a-f]{64}\z/i', (string) $token) === 1;
}

/**
 * Whether a set password link is refused before its account is looked up: a
 * signed one counts only on a site with an encryption key of its own.
 *
 * @param string $token
 * @return bool
 */
function pg_set_password_token_refused($token)
{
    return pg_set_password_token_is_signed($token) && (pg_encryption_key_own() === '');
}

/**
 * What the screen that made an account, or reset its password, adds when the
 * person is left without a way to set one: no link could be made, as the site
 * has no encryption key of its own, and "Forgot password" does not work
 * either, without a set password page or a way to send e-mail.
 *
 * @param string    $set_password_url the link issued, '' for none
 * @param bool|null $sent             what email() returned, null where none was sent
 * @return string HTML, '' while there is a way
 */
function pg_set_password_no_way_in_html($set_password_url, $sent)
{
    if (((string) $set_password_url !== '') || (pg_encryption_key_own() !== '')) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_settings.php');

    if (($sent !== false) && pg_mail_settings_ready() && (get_page_type_url('set password') !== false)) {
        return '';
    }

    return h(lang('The person cannot set a password yet: this site has no encryption key of its own, so no link could be made, and "Forgot password" needs a set password page and working e-mail. Switch on Reset the encryption key and save, then reset the password of this user to send a link.'))
        . ' <a href="' . h(pg_settings_link('security', 'pgset-encryption')) . '">' . h(lang('Encryption key')) . '</a>';
}

/**
 * Whether setting a password with $token proves the account's e-mail
 * address: true for the link of the "Forgot password" mail, which goes only
 * to the stored address (a random 16 character token, see
 * forgot_password.php); false for a link pg_set_password_link_issue()
 * stored (Create User, an import, Reset Password & Send Link, the order
 * receipt), which is the signed 64 hex character token and may be shown on a
 * screen or passed on by an administrator. The shape also tells a signed
 * token after the encryption key changed. Pure.
 *
 * @param string $token     the token of the link, as posted
 * @param int    $user_id   the account the token belongs to
 * @param int    $issued_at user.token_timestamp
 * @param string $key       the site's ENCRYPTION_KEY, '' without one
 * @return bool
 */
function pg_set_password_link_proves_email($token, $user_id, $issued_at, $key)
{
    $token = (string) $token;

    if (($token === '') || pg_set_password_token_is_signed($token)) {
        return false;
    }

    $signed = pg_set_password_link_token($user_id, $issued_at, $key);

    return ($signed === '') || !hash_equals($signed, $token);
}

/**
 * What the forgotten password link removes from an account when it proves
 * the account's address ($proves, pg_set_password_link_proves_email()): for
 * a member (role 3) whose address was never proven
 * (user.user_email_verified_at 0), the passkeys, the second step and the
 * links to every sign-in provider. The new password stays, and set_password.php
 * ends every session itself. An account counted at the upgrade (1), one
 * proven before (a time), staff, a link that is no proof and a site whose
 * upgrade has not added the column ($verified_at null) lose nothing. Pure.
 *
 * @param bool            $proves
 * @param int|string|null $verified_at
 * @param int|string|null $role
 * @return array keys of pg_signin_address_tie_plan()'s remove
 */
function pg_set_password_proof_removes($proves, $verified_at, $role)
{
    if (!$proves || ($verified_at === null) || ((int) $verified_at !== 0)
        || ($role === null) || ($role === '') || ((int) $role !== 3)) {
        return array();
    }

    return array('passkeys', 'two_step', 'other_providers');
}

/**
 * Carries out the proof of an address by the forgotten password link on an
 * account whose new password was just saved: removes what
 * pg_set_password_proof_removes() names (pg_signin_ways_in_remove(), the
 * removal the provider tie uses), then records the address as proven. Reads
 * the value before the stamp overwrites it. Nothing when $proves is false.
 *
 * @param int  $user_id
 * @param bool $proves pg_set_password_link_proves_email()
 * @return array what was removed and the account had, as
 *               pg_signin_address_tie_told() names it
 */
function pg_set_password_link_proof_apply($user_id, $proves)
{
    $user_id = (int) $user_id;

    if (!$proves || ($user_id <= 0)) {
        return array();
    }

    $column = pg_user_email_verified_at_column();

    $row = $column
        ? db_item("SELECT user_role, user_email_verified_at FROM user WHERE user_id = '" . $user_id . "'")
        : null;

    $remove = is_array($row) ? pg_set_password_proof_removes(true, $row['user_email_verified_at'], $row['user_role']) : array();

    $told = array();

    if ($remove) {
        $told = pg_signin_ways_in_remove($user_id, $remove);

        log_activity(pg_log_lang(array(
            'string' => 'The forgotten password e-mail proved the address of the account {var:1}: its passkeys, two-step sign-in and links to sign-in providers were removed',
            'vars'   => array((string) db_value("SELECT user_email FROM user WHERE user_id = '" . $user_id . "'")))), '');
    }

    pg_user_email_verified_stamp($user_id);

    return $told;
}

/**
 * The notice set_password.php shows once when the proof removed $told
 * (pg_set_password_link_proof_apply()): what went and that each can be added
 * again later. '' when the account had none of them.
 *
 * @param array $told
 * @return string HTML
 */
function pg_set_password_proof_notice_text($told)
{
    $listed = pg_signin_ways_in_names($told);

    if (!$listed) {
        return '';
    }

    return lang('Your e-mail address is now confirmed.') . ' ' . lang(array(
        'string' => 'Removed from the account, and can be added again later: {var:1}.',
        'vars'   => array(h(implode(', ', $listed)))));
}

/**
 * The body of the e-mail add_user.php and import_users.php send when an
 * administrator opens an account and notifies its owner: the address, the
 * link to set a password (or, without one, where to get one) and the sign-in
 * address. The password the account was created with is never written.
 *
 * @param string $email_address
 * @param string $set_password_url '' when no link could be issued
 * @param string $login            the "Login:" lines, or ''
 * @return string plain text
 */
function pg_new_user_email_body($email_address, $set_password_url, $login)
{
    $body =
        lang('An administrator has created a new account for you.') . "\n" .
        "\n" .
        lang('Email') . ': ' . (string) $email_address . "\n";

    if ((string) $set_password_url !== '') {
        $body .= lang(array('string' => 'Set your password: {var:1}', 'vars' => array((string) $set_password_url))) . "\n";
    } else {
        $body .= lang('You can set a password with "Forgot password" on the sign-in page.') . "\n";
    }

    if ((string) $login !== '') {
        $body .= "\n" . (string) $login;
    }

    return $body;
}

/**
 * The body of the e-mail reset_password.php sends when an administrator resets
 * an account's password: the address, the link to set a new password (or,
 * without one, where to get one) and the sign-in address. No password is
 * written: the one the reset stores only locks the old password out.
 *
 * @param string $email_address
 * @param string $set_password_url '' when no link could be issued
 * @param string $login            the "Login:" lines, or ''
 * @return string plain text
 */
function pg_reset_password_email_body($email_address, $set_password_url, $login)
{
    $body =
        lang('Your password was reset by an administrator.') . "\n" .
        "\n" .
        lang('Email') . ': ' . (string) $email_address . "\n";

    if ((string) $set_password_url !== '') {
        $body .= lang(array('string' => 'Set a new password: {var:1}', 'vars' => array((string) $set_password_url))) . "\n";
    } else {
        $body .= lang('You can set a new password with "Forgot password" on the sign-in page.') . "\n";
    }

    if ((string) $login !== '') {
        $body .= "\n" . (string) $login;
    }

    return $body;
}

/**
 * The panel notice after an administrator's password reset, from what
 * actually happened: the e-mail went out with a link, went out without one,
 * or could not be sent. Plain text; the caller escapes it.
 *
 * @param string $set_password_url '' when no link could be issued
 * @param bool   $sent             what email() returned
 * @return string
 */
function pg_reset_password_notice($set_password_url, $sent)
{
    if (!$sent) {
        return lang('The user\'s password has been reset, but the e-mail could not be sent. The user can set a new password with "Forgot password" on the sign-in page.');
    }

    if ((string) $set_password_url !== '') {
        return lang('The user\'s password has been reset, and a link to set a new password has been e-mailed to the user.');
    }

    return lang('The user\'s password has been reset, and the user has been e-mailed to set a new password with "Forgot password" on the sign-in page.');
}

/**
 * The notice after a user was created: whether the new account's e-mail was
 * sent (email()'s answer), and for a user whom no e-mail reached whether a
 * set password link was issued for the administrator to pass on. Never a
 * password, and never the link itself: pg_new_user_notice_link_box() draws
 * that. Not escaped. Pure.
 *
 * @param bool $notified  "Notify User" was on
 * @param bool $sent  email() returned true
 * @param string $set_password_url  The link issued, '' for none
 * @return string
 */
function pg_new_user_notice($notified, $sent, $set_password_url)
{
    $has_link = ((string) $set_password_url !== '');

    if (!$notified) {
        if ($has_link) {
            return lang('The user has been created. ') . lang('The user has not been notified. Pass this link on to set a password; it works once, for 24 hours.');
        }

        return lang('The user has been created. ') . lang('The user has not been notified and can set a password with "Forgot password" on the sign-in page.');
    }

    if (!$sent && $has_link) {
        return lang('The user has been created, but the e-mail could not be sent. Pass this link on to set a password; it works once, for 24 hours.');
    }

    if (!$sent) {
        return lang('The user has been created, but the e-mail could not be sent. The user can set a password with "Forgot password" on the sign-in page.');
    }

    if ($has_link) {
        return lang('The user has been created. ') . lang('A link to set a password has been emailed to the user.');
    }

    return lang('The user has been created. ') . lang('The user has been emailed and can set a password with "Forgot password" on the sign-in page.');
}

/**
 * The set password link of a user whom no e-mail reached, in a read-only box
 * with the look's copy button, for the Create User notice. Inline elements
 * only: the notice is printed inside a paragraph. '' without a link. HTML.
 *
 * @param string $set_password_url
 * @return string
 */
function pg_new_user_notice_link_box($set_password_url)
{
    $set_password_url = (string) $set_password_url;

    if ($set_password_url === '') {
        return '';
    }

    $label = lang('Set password link');

    return '<span class="d-flex align-items-center gap-2 mt-2">'
        . '<input data-pg-secret type="text" class="form-control form-control-sm" id="pg_new_user_link" value="' . h($set_password_url) . '" readonly aria-label="' . h($label) . '">'
        . '<span class="pg-copy">' . pg_copy_button($set_password_url, lang('Copy the link'), 'pg_new_user_link') . '</span>'
        . '</span>';
}


/**
 * Is this account locked out of signing in, and until when?
 *
 * Both the user name and the email address are checked, because the counter is
 * opened under whatever the visitor typed at the sign-in screen and either one
 * reaches the same account.
 *
 * The address half of the throttle is deliberately not reported here. It is
 * not a property of the account: one office behind a single address would
 * otherwise show every user in that office as locked, and clearing it from a
 * user screen would lift the limit for everyone on that address.
 */
function pg_login_lock_state($username, $email)
{
    $state = array('locked' => false, 'until' => 0);

    if (!pg_login_throttle_enabled()) {
        return $state;
    }

    $limits = pg_login_throttle_limits();

    foreach (pg_login_lock_identifiers($username, $email) as $subject) {

        $bucket = waf_rate_hold_state($subject, 'locku', $limits['lockout']);

        if (!$bucket['hits']) {
            continue;
        }

        $state['locked'] = true;
        $state['until']  = max($state['until'], $bucket['window_start'] + $limits['lockout']);
    }

    return $state;
}

/**
 * Lift a sign-in lockout by hand.
 *
 * The failure counter goes with the lockout. Clearing only the lockout would
 * leave the account one mistyped password away from being locked again, which
 * is not what an operator means when they unlock somebody.
 *
 * Gated on _ready() rather than _enabled() so that leftovers can still be
 * cleared after the feature itself has been switched off.
 */
function pg_login_unlock($username, $email)
{
    if (!pg_login_throttle_ready()) {
        return;
    }

    foreach (pg_login_lock_identifiers($username, $email) as $subject) {
        waf_rate_clear($subject, 'failu');
        waf_rate_clear($subject, 'locku');
    }
}

/**
 * The distinct counter subjects one account can be held under, folded the
 * same way pg_login_throttle_subjects() folds them, and the lower case form
 * counters were opened under before that folding, until their lockout runs
 * out.
 */
function pg_login_lock_identifiers($username, $email)
{
    $subjects = array();

    foreach (array($username, $email) as $identifier) {

        $identifier = trim((string) $identifier);

        if ($identifier === '') {
            continue;
        }

        $subjects[pg_login_throttle_account_subject($identifier)] = true;
        $subjects[mb_strtolower($identifier)] = true;
    }

    return array_keys($subjects);
}

function check_banned_ip_addresses($action)
{
    // Delegates to the firewall so there is exactly one implementation of IP
    // matching in the codebase. What this buys over the old inline loop:
    //
    //   * The visitor's REAL address. This used to read REMOTE_ADDR directly,
    //     which behind Cloudflare or any reverse proxy is the proxy, not the
    //     visitor — so a ban either matched nobody or matched everybody.
    //   * CIDR and IPv6 support, not just IPv4 with asterisks.
    //   * The allow list, so an operator cannot lock themselves out.
    //   * Ban expiry, so automatic temporary bans actually lift.
    $ip_address = function_exists('waf_client_ip')
        ? waf_client_ip()
        : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');

    if (!function_exists('waf_ip_is_blocked')) {
        return;
    }

    if (waf_ip_is_allowed($ip_address) || !waf_ip_is_blocked($ip_address)) {
        return;
    }

    log_activity(
        pg_log_lang(array(
            'string' => 'visitor was not allowed to {var:1} because the visitor\'s IP address ({var:2}) was banned',
            'vars'   => array($action, h($ip_address)),
        )),
        isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : ''
    );

    output_error(
        lang('Sorry, we were not able to accept your request.')
        . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.'
    );
}

// ── Puzzle captcha (general purpose) ─────────────────────────────────────
// Slide-the-piece verification. Its first consumer is the live chat's
// anonymous visitor flow; thanks to the scope parameter other screens (e.g.
// login) can reuse the same family later. The existing math-based form
// captcha (CAPTCHA constant) is untouched.
//
// Honest security note: the target is drawn client-side as a visual cutout;
// an advanced JS-running bot can read it from the DOM. The family's real
// value is in its layers: (1) the challenge must be fetched and solved via
// JS — bots that POST the form directly are eliminated outright, (2) solve
// time limit: a "solution" faster than 1 second is not human and is
// rejected, (3) 5 failed attempts lock for 60 seconds; the target is
// regenerated on every attempt, so brute-force odds stay independent of the
// attempt count. This is not a Turnstile-like service; its goal is to stop
// form-spam bots.

function pg_puzzle_captcha_state($scope)
{
    $scope = preg_replace('/[^a-z0-9_]/', '', (string) $scope);

    if (!isset($_SESSION['puzzle_captcha'][$scope]) || !is_array($_SESSION['puzzle_captcha'][$scope])) {
        $_SESSION['puzzle_captcha'][$scope] = array();
    }

    return $scope;
}

function pg_puzzle_captcha_challenge($scope)
{
    $scope = pg_puzzle_captcha_state($scope);
    $state = $_SESSION['puzzle_captcha'][$scope];

    if (isset($state['locked_until']) && time() < $state['locked_until']) {
        return array('locked' => true, 'retry_after' => (int) ($state['locked_until'] - time()));
    }

    // 14%-86%: keeps the piece on the rail and away from the edges, where
    // sticking to an end would be a free guess.
    $target = mt_rand(14, 86);

    $_SESSION['puzzle_captcha'][$scope]['target'] = $target;
    $_SESSION['puzzle_captcha'][$scope]['issued_at'] = microtime(true);
    $_SESSION['puzzle_captcha'][$scope]['solved'] = false;

    return array('locked' => false, 'target' => $target);
}

function pg_puzzle_captcha_verify($scope, $position)
{
    $scope = pg_puzzle_captcha_state($scope);
    $state = $_SESSION['puzzle_captcha'][$scope];

    if (isset($state['locked_until']) && time() < $state['locked_until']) {
        return array('ok' => false, 'locked' => true, 'retry_after' => (int) ($state['locked_until'] - time()));
    }

    if (!empty($state['solved'])) {
        return array('ok' => true);
    }

    if (!isset($state['target']) || !isset($state['issued_at'])) {
        return array('ok' => false, 'locked' => false);
    }

    $elapsed = microtime(true) - (float) $state['issued_at'];

    // A drag faster than 1 second is not human; a challenge older than 3
    // minutes is stale. In both cases this target is burned and a new one
    // must be requested.
    $position_ok = (abs((float) $position - (int) $state['target']) <= 4);

    if ($position_ok && $elapsed >= 1.0 && $elapsed <= 180.0) {
        $_SESSION['puzzle_captcha'][$scope]['solved'] = true;
        $_SESSION['puzzle_captcha'][$scope]['fails'] = 0;
        unset($_SESSION['puzzle_captcha'][$scope]['target']);

        return array('ok' => true);
    }

    unset($_SESSION['puzzle_captcha'][$scope]['target']);

    $fails = isset($state['fails']) ? (int) $state['fails'] : 0;
    $fails++;

    if ($fails >= 5) {
        $_SESSION['puzzle_captcha'][$scope]['locked_until'] = time() + 60;
        $_SESSION['puzzle_captcha'][$scope]['fails'] = 0;

        return array('ok' => false, 'locked' => true, 'retry_after' => 60);
    }

    $_SESSION['puzzle_captcha'][$scope]['fails'] = $fails;

    return array('ok' => false, 'locked' => false);
}

function pg_puzzle_captcha_solved($scope)
{
    $scope = pg_puzzle_captcha_state($scope);

    return !empty($_SESSION['puzzle_captcha'][$scope]['solved']);
}

function pg_puzzle_captcha_reset($scope)
{
    $scope = pg_puzzle_captcha_state($scope);

    $_SESSION['puzzle_captcha'][$scope] = array();
}




/**
 * The configured developer PIN as text, or '' when there is none.
 *
 * DEVELOPER_PIN is a config constant (data/config.php). An empty or blank
 * value locks nothing: it cannot be typed into the lock screen's digit slots,
 * so it counts as not configured. Spaces around the digits are dropped for
 * the same reason.
 *
 * @param mixed $value the constant's value
 * @return string
 */
function pg_developer_pin($value)
{
    if (!is_string($value) && !is_int($value)) {
        return '';
    }

    return trim((string) $value);
}

/**
 * Whether $file_name is a page the developer lock guards: named in
 * LOCKED_PAGES while a PIN is configured.
 *
 * @param string $file_name    the requested script's file name
 * @param mixed  $locked_pages LOCKED_PAGES
 * @param string $pin          pg_developer_pin() of DEVELOPER_PIN
 * @return bool
 */
function pg_developer_page_listed($file_name, $locked_pages, $pin)
{
    return $pin !== '' && is_array($locked_pages) && in_array((string) $file_name, $locked_pages, true);
}

/**
 * Whether a request to $file_name is sent to the developer lock.
 *
 * A page named in LOCKED_PAGES is locked while a PIN is configured and the
 * user's stored unlock (user.user_devpasspin, the MD5 of the PIN they
 * entered) is not the current PIN's: changing the PIN locks everyone again.
 *
 * @param string $file_name    the requested script's file name
 * @param mixed  $locked_pages LOCKED_PAGES
 * @param string $pin          pg_developer_pin() of DEVELOPER_PIN
 * @param mixed  $stored_hash  the user's user_devpasspin
 * @return bool
 */
function pg_developer_page_locked($file_name, $locked_pages, $pin, $stored_hash)
{
    if (!pg_developer_page_listed($file_name, $locked_pages, $pin)) {
        return false;
    }

    return !hash_equals(md5($pin), (string) $stored_hash);
}

/**
 * Send a signed-in user who opens a page named in LOCKED_PAGES to
 * developer_lock.php until they enter DEVELOPER_PIN there; the unlock is kept
 * on the user's row until the PIN changes.
 *
 * @return string|null the last locked page the user was sent away from
 */
function initialize_developer_security()
{
    // Ensure database connection and session user are available
    if (defined('DB_CONNECTED') && isset($_SESSION['sessionusername'])) {

        // Get current script name
        $url_path_parts = explode('/', $_SERVER['SCRIPT_NAME']);
        $file_name = end($url_path_parts);

        $pin = pg_developer_pin(defined('DEVELOPER_PIN') ? DEVELOPER_PIN : '');
        $locked_pages = defined('LOCKED_PAGES') ? LOCKED_PAGES : array();

        // The user's stored unlock is read only for a page the list locks,
        // not on every request of a signed-in user.
        if (pg_developer_page_listed($file_name, $locked_pages, $pin)) {
            $query = "SELECT user_devpasspin FROM user WHERE " . pg_email_address_sql('user_username', $_SESSION['sessionusername']);
            $result = db_q($query, array()) or output_error(lang('Query failed.'));
            $row = mysqli_fetch_assoc($result);
            $devpasspin = is_array($row) ? $row['user_devpasspin'] : '';

            if (pg_developer_page_locked($file_name, $locked_pages, $pin, $devpasspin)) {
                $_SESSION["filename"] = $file_name;
                header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/developer_lock.php');
                exit;
            }
        }

        // Return last attempted filename if available
        if (isset($_SESSION["filename"])) {
            return $_SESSION["filename"];
        }
    }
}

/**
 * Seal a string in the authenticated form (pg_sealed_value_seal()) and return
 * it in two parts: 'pgenc2' and the rest, so that the callers' stored shape
 * "<first>:<second>" is the whole "pgenc2:<base64>" value and their reader
 * hands both parts to decode_ssl_keys(). A value whose IV has a column of
 * its own stores the two parts joined and leaves that column empty.
 *
 * @param string      $plaintext
 * @param string|null $key the key to seal with; null is ENCRYPTION_KEY (a
 *                         key reset seals with the new key while the constant
 *                         still holds the old one)
 * @return array ['pgenc2', base64], or ['', ''] when it cannot be sealed
 */
function encrypt_string_with_iv($plaintext, $key = null)
{
    if ($key === null) {
        $key = defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '';
    }

    $sealed = pg_sealed_value_seal((string) $plaintext, (string) $key);

    return ($sealed === '') ? array('', '') : explode(':', $sealed, 2);
}
