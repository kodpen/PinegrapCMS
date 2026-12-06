<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

// If the user has not submitted the form, then show form.
if (!$_POST) {
    echo get_forgot_password_screen();
    exit();
}

validate_token_field();

// The site's forgot password page outside the Recycle Bin.
$pg_fp_row = pg_page_type_live_row('forgot password', 'page_name');
$page_name = $pg_fp_row ? (string) $pg_fp_row['page_name'] : '';

// A visitor the country restriction keeps to the panel stays on this
// script's own form throughout; see pg_sign_in_kept_to_panel().
$pg_kept_to_panel = pg_sign_in_kept_to_panel();

if (($page_name != '') && !$pg_kept_to_panel) {
    $url = PATH . encode_url_path($page_name);
} else {
    $url = PATH . SOFTWARE_DIRECTORY . '/forgot_password.php';
}

$form = new liveform('forgot_password');

$form->add_fields_to_session();

// One address: an email[] array counts as none and gets the required error.
$email = pg_password_reset_email($form->get_field_value('email'));
$form->assign_field_value('email', $email);
$send_to = $form->get_field_value('send_to');

// A designed page (the forgot_password widget) names itself in return_to;
// every answer below - the error, the confirmation - goes
// back to that page instead of the legacy screen. The widget reads the same
// liveform fields (screen, email) and notices this script leaves behind.
// Such a page also names its widget in pg_widget_id, whose
// reset_email_page_id chooses the e-mail; the legacy screens send neither.
$return_to = $form->get_field_value('return_to');
$pg_widget_id = 0;
if (!$pg_kept_to_panel && is_scalar($return_to) && (string) $return_to !== '') {
    $pg_return_path = pg_safe_redirect_path((string) $return_to, '/__none__');
    if ($pg_return_path !== '/__none__') {
        $url = $pg_return_path;
        $pg_widget_id = (isset($_POST['pg_widget_id']) && is_scalar($_POST['pg_widget_id'])) ? (int) $_POST['pg_widget_id'] : 0;
    }
}

$form->validate_required_field('email', lang(array('string'=>'{var:1} is required.','vars'=>lang('Email') )) );

// The reset link points at the site's set password page (a page of type
// 'set password', or a designed page carrying the set password widget), so
// the password is set in the site's own design. A visitor the country
// restriction keeps to the panel could not open that page: their link opens
// set_password.php, which draws the built-in form on a GET.
// Without such a page there is nowhere to send anyone else, so stop here,
// before the account lookup and the token write, and do not mail a dead link.
// Stopping before the lookup keeps the answer identical for every address.
$set_password_url = pg_sign_in_screen_url('set password', 'set_password.php');

if ($set_password_url === false) {
    log_activity(pg_log_lang(array('string' => 'Forgot Password: no set password page')));
    $form->mark_error('email', lang('Sorry, password reset is not available on this website right now.'));

    go($url);
}

// Rate limit before the account lookup and, above all, before the mail send
// below. That send holds this request's database connection for as long as the
// mail server takes to answer, which is how a bot loop on this endpoint filled
// max_user_connections and took a live site down on 2026-08-31.
pg_password_reset_guard($email);

// The designed reset e-mail the request would get (see
// pg_account_email_setting()), found before the account lookup: the search
// and the page render cost time, and both answers below pay for them alike.
// A visitor kept to the panel gets the built-in e-mail, so nothing is found.
$pg_reset_email = $pg_kept_to_panel ? null : pg_account_email_setting('forgot_password', 'reset', $pg_widget_id);

// If there is not an error then get user info.
if (!$form->check_form_errors()) {
    $user = db_item(
        "SELECT
            user_id AS id,
            user_username AS username,
            user_email AS email
        FROM user
        WHERE user_email = '" . e($email) . "'" . pg_user_enabled_sql());

    // No account for this address (a disabled account counts as none): answer
    // exactly as if there were one.
    //
    // Naming the miss turned this form into a lookup service. Anyone could
    // submit addresses and read back which ones this site holds - a list worth
    // money to whoever sends the phishing that follows, and a plausible motive
    // for the flood this endpoint took on 2026-08-31.
    //
    // The confirmation below is deliberately worded as a condition ("if this
    // address is registered") rather than a claim, so it is true either way
    // and no one is told their mail is on its way when it is not.
    //
    // The column's collation also folds accents, so "jane@exámple.com" finds
    // the account of "jane@example.com". An address that differs from the
    // stored one by more than letter case is treated as unknown: no token is
    // written, and the reset link only ever goes to the stored address.
    if (empty($user['id']) || !pg_password_reset_address_matches($email, $user['email'])) {
        pg_account_email_reset_unsent($pg_reset_email);

        $form->remove();
        $form->assign_field_value('screen', 'confirm');
        $form->add_notice(lang('If this email address is registered, then we have sent password reset instructions to it. Please also check your spam folder.'));

        go($url);
    }
}

// If there is an error, forward user back to previous screen.
if ($form->check_form_errors()) {
    go($url);
}

// The account's password hint is never shown here: a hint for a known
// address and the confirmation for an unknown one would tell anyone which
// addresses hold an account, and what their hint says. The hint stays on the
// forms of a signed-in user (register, change password, Edit User).

// Create a function to get token for email link, because, if the token that we generate is already
// in use, then we will need to use recursion to generate a different token.

function get_token() {

    // Create a random token with lower and uppercase characters and numbers.  We use a length of 16
    // because it will result in a strong token, but it is also short enough so that the link in the
    // email will not break.

    $token['token'] = get_random_string(array(
        'type' => 'letters_and_numbers',
        'length' => 16));

    // Get the hash of the token, because that is how we store it in db.  We store a hash of the
    // token because the token is basically a password that is stored in the db.  If there is a
    // vulnerability that allows someone read access to db, this will prevent attacker from getting
    // token.  Hashing the token is not as important as hashing a password, because the token is
    // not a user's personal password that might be used on multiple sites and token is also
    // time-limited, however we might as well hash it.  We are using sha256 instead of bcrypt,
    // because bcrypt would require us to include user id in set password link in email, which
    // would complicate URL and make it longer, which might result in email client breaking link.

    $token['hash'] = hash('sha256', $token['token']);
    
    // If the token already exists, then use recursion to generate new token.
    if (db("SELECT user_id FROM user WHERE token = '" . $token['hash'] . "' LIMIT 1")) {
        return get_token();
        
    // Otherwise the token is not already in use, so return token.
    } else {
        return $token;
    }
}

$token = get_token();

// Insert token into database
db(
    "UPDATE user 
    SET 
        token = '" . $token['hash'] . "',
        token_timestamp = UNIX_TIMESTAMP()
    WHERE user_id = '" . $user['id'] . "'");

// Send reset password email to user. We use a short query string parameter ("k") for the token, to
// prevent the link from from being too long and breaking in email clients.  We use "k" instead of
// "t" for the token, because "t" is already used for tracking codes.
//
// The link is built from the configured hostname, never from the request's
// Host header: this endpoint takes anonymous posts, so a spoofed header would
// otherwise mail the victim a reset link that hands the token to another host.
//
// Both e-mails go to the address stored on the account, never the one typed,
// and are marked secret: the link is kept out of the failure log and the
// failure notice to the site's address. The designed e-mail (the page the
// forgot password widget names, see pg_account_email_send_reset()) is sent
// when its page shows the link; otherwise, and for a visitor kept to the
// panel (whose link opens the panel's own screen), the built-in text.

// The page the visitor came from (send_to) rides along, so setting the
// password leads back there (see pg_password_reset_link()).
$reset_link = pg_password_reset_link(URL_SCHEME . HOSTNAME_SETTING . $set_password_url, $token['token'], $send_to);

if (
    $pg_kept_to_panel
    || !pg_account_email_send_reset($user['id'], $user['email'], $reset_link, $token['token'], $pg_reset_email)
) {
    email(array(
        'to' => $user['email'],
        'from_name' => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject' => lang('Reset Password'),
        'body' =>
            lang('We received a request to reset your password. You can reset your password by clicking the link below.') . "\n" .
            "\n" .
            $reset_link . "\n" .
            "\n" .
            lang('If you did not make this request, then you may safely ignore this email, and your password will remain the same.'),
        'source' => 'account',
        'queue' => true,
        'secret' => true));
}

log_activity(pg_log_lang(array('string' => 'User requested reset password email.')), $user['username']);

$form->remove();

$form->assign_field_value('screen', 'confirm');

// Word for word the message an unknown address gets. Unifying the outcome is
// the whole point: two confirmations that read differently are still an
// answer to "does this address have an account here", just a politer one.
$form->add_notice(lang('If this email address is registered, then we have sent password reset instructions to it. Please also check your spam folder.'));

go($url);