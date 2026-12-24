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

// Each of these is one value: one sent as an array (?send_to[]=x) counts as
// not given, instead of urlencode() and h() stopping on it with an error page.
pg_request_single_values(array('send_to', 'allow_guest'));

$login_form = new liveform('login');
$register_form = new liveform('register');

// If the user is already logged in and has a user role, then determine if we should send user to login home.
// We don't want to send managers and above to the login home, because we want to allow them to
// view this screen in case they want to edit it.
if (
    (USER_LOGGED_IN == true)
    && (USER_ROLE == 3)
) { 
    // Get the folder for the registration entrance page, so we can determine if
    // the user has edit access to the page.
    // A page in the Recycle Bin does not count.
    $row = pg_page_type_live_row('registration entrance', 'page_folder AS folder_id');
    $folder_id = $row ? $row['folder_id'] : '';

    // If there is not a registration entrance page or if the user does not have
    // edit access to the registration entrance page, then send user to login home.
    // We don't want to send users with edit access to the login home,
    // because we want to allow them to view this screen in case they want to edit it.
    if (
        ($folder_id == '')
        || (check_edit_access($folder_id) == false)
    ) {
        send_user_to_login_home();
    }
}

// if the user has not submitted the form yet, then output form
if (!$_POST) {
    echo get_registration_entrance_screen();
    $login_form->remove();
    $register_form->remove();
    
// else user has completed registration form, so process form
} else {
    validate_token_field();

    require_cookies();
    
    $query_string = '';
    
    // prepare to add guest value to query string
    if ((($_POST['allow_guest'] ?? '') == "true") || (($_GET['allow_guest'] ?? '') == "true")) {
        $query_string = '?allow_guest=true';
    }
    
    // if there is a send to, then add send to to query string
    if ((isset($_POST['send_to']) == true) && ($_POST['send_to'] != '')) {
        // if query string is blank, then add question mark
        if ($query_string == '') {
            $query_string .= '?';
            
        // else the query string is not blank, so add ampersand
        } else {
            $query_string .= '&';
        }
        
        $query_string .= 'send_to=' . urlencode($_POST['send_to']);
    }
    
    // if the login form was submitted
    if (($_POST['login'] ?? '') == 'true') {

        $login_form->remove();
        $login_form->add_fields_to_session();

        // Each credential field holds one value. One posted as an array
        // (email[]=) counts as not given: it reached escape() in validate_login()
        // and stopped the request with a TypeError on PHP 8.
        pg_liveform_single_values($login_form, array('email', 'password', 'login_remember_me'));

        check_banned_ip_addresses('login');

        $username = $login_form->get_field_value('email');
        // Raw password now; validate_login() checks it against the stored hash.
        $password = $login_form->get_field_value('password');

        // Refuse straight away while this address or account is locked out, so a
        // password list never reaches the credential comparison.
        pg_login_throttle_guard($username);

        // From a few failures on, the attempt must also answer a question; see
        // pg_login_captcha_gate().
        $pg_login_screen = array(
            'action'     => PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php',
            'identifier' => 'email',
            'password'   => 'password',
        );

        pg_login_captcha_gate($username, $login_form, $pg_login_screen);
        
        $login_form->validate_required_field('email', lang('Email or username is required.'));
        $login_form->validate_required_field('password', lang('Password is required.'));
        
        // if there is not already an error, validate login
        if ($login_form->check_form_errors() == false) {
            // if login is not valid, check which part of login is invalid
            $login_user_id = validate_login($username, $password);
            if ($login_user_id === false) {
                // A wrong password is counted before the visitor is told which half was
                // wrong, so the counter cannot be avoided by reading the message.
                pg_login_record_failure($username);

                // The site log records which half was wrong; the visitor gets one
                // message for both, so the screen does not tell which accounts exist.
                if (validate_username($username) == true) {
                    log_activity(pg_log_lang(array('string' => 'access denied (password invalid) (email or username: {var:1})', 'vars' => array($username))), 'UNKNOWN');
                } else {
                    log_activity(pg_log_lang(array('string' => 'access denied (email or username invalid: {var:1})', 'vars' => array($username))), 'UNKNOWN');
                }

                $login_form->mark_error('password', pg_login_refused_message(FORGOT_PASSWORD_LINK == true));
                $login_form->assign_field_value('password', '');
            }
        }
        
        // A refused password that brings the account or the address up to the
        // question threshold is answered with the question screen now.
        if (isset($login_user_id) && $login_user_id === false) {
            pg_login_captcha_after_failure($username, $login_form, $pg_login_screen);
        }

        // if an error does not exist, user has logged in successfully, so forward user to next screen
        if ($login_form->check_form_errors() == false) {
            // Signed in: forget this account's failures. Done before $username is
            // replaced below, because the counter was opened under whatever the
            // visitor typed, which may have been their email address.
            pg_login_throttle_pass($username);

            // Get the actual username for the user, because the user probably entered
            // an email address for the username field.  We need the actual username
            // because it is important that we store the actual username in the session and cookies.
            // We already have the verified user id; read the canonical username by id.
            $username = db_value(
                "SELECT user_username FROM user WHERE user_id = '" . (int) $login_user_id . "'");

            $pg_remember = (REMEMBER_ME == TRUE && $login_form->get_field_value('login_remember_me') == 1);

            // The posted fields, password included, were copied into the session
            // for the error path. Dropped here, before the gates below, because
            // either of them may end this request and the password must not wait
            // in the session.
            $login_form->remove();

            // An account with a second factor (or a role that requires one)
            // continues on mfa.php; nothing is signed in until then.
            pg_mfa_gate($login_user_id, $username, ($_REQUEST['send_to'] ?? ''), $pg_remember, 'registration_entrance.php');

            // Sign the visitor in and, when the device limit is on, count this device.
            // The gate fires for every login (no-op when the limit is off); a remembered
            // login keeps a persistent cookie, a non-remembered one gets a session cookie
            // only while the limit is on.
            pg_device_limit_gate($login_user_id, $username, ($_REQUEST['send_to'] ?? ''), $pg_remember);
            pg_login_set_device_cookie($login_user_id, $pg_remember);

            if (REMEMBER_ME == TRUE) {
                setcookie('software[remember_me]', $pg_remember ? 'true' : 'false', time() + 315360000, '/');
            }

            pg_session_sign_in($login_user_id, $username);

            require_once(dirname(__FILE__) . '/connect_user_to_order.php');
            connect_user_to_order();
            
            // validation complete - we may now continue
            log_activity(pg_log_lang(array('string' => 'user logged into registration area')), $username);

            send_user_to_login_home();
            
        // else an error does exist
        } else {
            // send user back to previous form
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php' . $query_string);
        }
        
    // else if the continue as a guest form was submitted
    } elseif (($_POST['continue'] ?? '') == 'true') {
        // Update their session that they are a guest.
        $_SESSION['software']['guest'] = true;
        
        // forward user to send to
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path(($_POST['send_to'] ?? '')));
        
    // else if the register form was submitted
    } elseif (($_POST['register'] ?? '') == 'true') {

        $register_form->remove();
        $register_form->add_fields_to_session();

        check_banned_ip_addresses('register');

        // A designed page (the registration widget) names itself in
        // return_to and its own widget in pg_widget_id: the contact-bound
        // controls of that widget become extra address-book columns, and
        // every answer goes back to that page. The legacy screen sends
        // neither and keeps its own screens.
        $register_opts = array();
        $return_to     = '';
        if (isset($_POST['return_to']) && is_scalar($_POST['return_to']) && (string) $_POST['return_to'] !== '') {
            $return_to = pg_safe_redirect_path((string) $_POST['return_to'], '/__none__');
            if ($return_to === '/__none__') {
                $return_to = '';
            }
        }
        if ($return_to !== '' && function_exists('pg_member_widget_register_opts')) {
            $register_opts = pg_member_widget_register_opts((int) ($_POST['pg_widget_id'] ?? 0), $register_form);
        }

        // Whether the marketing question was on the screen, so that only an
        // answer the visitor gave is recorded. A widget post asks the
        // widget's tree for the opt_in control. A post without one comes from
        // the legacy screen: its system layout and the shipped custom layouts
        // draw the box, but a custom layout edited to leave it out posts the
        // same as an unticked box, so it still counts as asked and its 0 is
        // recorded as a refusal.
        $register_opts['opt_in_asked'] = isset($_POST['pg_widget_id'])
            ? pg_member_widget_asks_opt_in((int) $_POST['pg_widget_id'], 'registration')
            : true;

        // The SMS question is drawn only by a widget that asks for the mobile
        // number, while SMS is on; the legacy screen asks for no number.
        $register_opts['sms_opt_in_asked'] = isset($_POST['pg_widget_id'])
            && pg_member_widget_asks_opt_in((int) $_POST['pg_widget_id'], 'registration', 'opt_in_sms');

        $kvkk = pg_legal_kvkk_settings();
        $register_opts['kvkk_consent'] = pg_legal_kvkk_consent_given($_POST['legal_kvkk'] ?? null, $kvkk['consent']);

        // An account opened mails the address typed for it, so how many one
        // address may open is limited. An error marked here comes back with
        // the form; only an account that was opened is counted, so a
        // mistyped password costs the visitor nothing.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_write_limit.php');

        if (CAPTCHA != TRUE) {
            pg_visitor_write_spam_check($register_form);
        }

        if (pg_visitor_write_throttled('account', false)) {
            $register_form->mark_error('', lang('Too many submissions. Please try again later.'));
        }

        $registered = pg_member_register($register_form, $register_opts);

        // if an error does not exist
        if ($registered['ok']) {

            pg_visitor_write_throttled('account');

            // The welcome e-mail, when the registration widget names a page
            // for it (the posted widget, else the site's live one).
            pg_account_email_send_welcome($registered['user_id'], 'registration', ($return_to !== '') ? (int) ($_POST['pg_widget_id'] ?? 0) : 0);

            $query_string = '';

            // if there is a send to, then add send to to query string
            if ((isset($_POST['send_to']) == true) && ($_POST['send_to'] != '')) {
                $query_string = '?send_to=' . urlencode($_POST['send_to']);
            }

            // The designed page: a send_to it chose (its next page), else
            // back to itself with the notice its Messages block prints: the
            // widget's confirmation message or the default sentence. The
            // legacy screen: the registration confirmation page.
            if ($return_to !== '') {
                // A page that refused the visitor is followed only when the
                // new account may open it.
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php');
                $done_url = pg_safe_redirect_path(pg_sign_in_landing($_POST['send_to'] ?? '', $registered['user_id']), '/__none__');
                if ($done_url === '/__none__') {
                    $register_form->add_notice(pg_member_confirmation_notice(
                        pg_member_widget_cfg($_POST['pg_widget_id'] ?? 0, 'registration'),
                        lang('Thank you for registering. You are now signed in.')));
                    $done_url = $return_to;
                }
                header('Location: ' . URL_SCHEME . HOSTNAME . $done_url);
                exit();
            }

            // send user to registration confirmation page
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/registration_confirmation.php' . $query_string);

        // else an error does exist
        } else {
            if ($return_to !== '') {
                header('Location: ' . URL_SCHEME . HOSTNAME . $return_to);
                exit();
            }
            // send user back to previous form
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php' . $query_string);
        }
    }
}