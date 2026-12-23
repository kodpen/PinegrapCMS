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


require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership_link.php');

function get_membership_entrance($properties = array()) {

    // The default screen (forms.php, a site without a Membership Entrance
    // page) passes no page, so there is no id and no device type.
    $page_id = $properties['page_id'] ?? '';
    $device_type = $properties['device_type'] ?? '';

    $layout_type = get_layout_type($page_id);

    $form = new liveform('membership_entrance');

    // A Google sign-in that matched no account is sent back to this screen to
    // prove its membership. The identity is verified; what is still missing is
    // the membership number, which only this site can check. Prefill what
    // Google told us and let the notice explain the step. Nothing here creates
    // an account - the form's own validation still decides.
    $google_membership = $_SESSION['software']['google_membership_pending'] ?? null;
    $google_signup = pg_signin_membership_pending_live($google_membership, time());

    if ($google_signup) {
        // Prefilled until the form is submitted. Decided before the notice is
        // added: the notice is stored on the form in the session, so the form
        // never reads as empty after it.
        if (!$form->field_in_session('token')) {
            $google_prefill = pg_signin_membership_prefill($google_membership);
            foreach (array('first_name', 'last_name', 'email_address', 'email_address_verify') as $google_field) {
                $form->set($google_field, $google_prefill[$google_field]);
            }
            $form->set('username', get_unique_username($google_prefill['username_base']));
        }

        $form->add_notice(pg_signin_membership_notice($google_membership));
    }

    // The sign-in buttons are not drawn again on the return from one: the
    // visitor has signed in already, and another press comes back here.
    $signin_buttons = $google_signup ? '' : pg_signin_buttons(($_GET['send_to'] ?? ''), 'membership');

    // if software is in secure mode, then make sure that form is submitted to a secure URL
    if (URL_SCHEME == 'https://') {
        $action_url = 'https://' . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/membership_entrance.php';
        
    // else software is not in secure mode, so just use relative URL
    } else {
        $action_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/membership_entrance.php';
    }

    // A signed-in member account links its membership here; the sign-in and
    // sign-up forms are for a visitor who is not signed in.
    if (pg_membership_link_visitor()) {
        $output = pg_membership_link_screen(
            $form,
            $action_url,
            (isset($_GET['send_to']) && is_string($_GET['send_to'])) ? $_GET['send_to'] : '',
            !$page_id ? 'default' : (($layout_type == 'system' || !$layout_type) ? 'system' : 'custom'));

        $form->remove_form();

        return $output;
    }

    // A refused submit comes back with what was typed, but never with a
    // password: it would be printed into the page source as the field's value.
    if ($form->field_in_session('token')) {
        foreach (array('p', 'password', 'password_verify') as $password_field) {
            $form->assign_field_value($password_field, '');
        }
    }

    // If the form has not been submitted yet, then prefill values.
    if (!$form->field_in_session('token')) {

        // If the remember me feature is enabled, then deal with it.
        if (REMEMBER_ME) {
            // If the visitor checked remember me during the last login,
            // then check the remember me check box by default
            if (($_COOKIE['software']['remember_me'] ?? '') == 'true') {
                $form->assign_field_value('login_remember_me', '1');
                $form->assign_field_value('register_remember_me', '1');
            }
        }

        $form->set('opt_in', '1');
    }

    // If the layout type is system or if there is no membership entrance page,
    // and therefore no layout setting, then use system layout.
    if ($layout_type == 'system' || !$layout_type) {
        
        $output_forgot_password_link = '';
        $output_password_hint_field = '';

        $output_login_remember_me_checkbox = '';
        $output_register_remember_me_checkbox = '';

        // if the remember me feature is enabled, then deal with it
        if (REMEMBER_ME == TRUE) {

            $output_login_remember_me_checkbox = 
                '<tr>
                    <td class="mobile_hide">&nbsp;</td>
                    <td>' . $form->output_field(array('type'=>'checkbox', 'name'=>'login_remember_me', 'id'=>'login_remember_me', 'value'=>'1', 'class'=>'software_input_checkbox')) . '<label for="login_remember_me"> ' . lang('Remember Me') . '</label></td>
                </tr>';

            $output_register_remember_me_checkbox = 
                '<tr>
                    <td class="mobile_hide">&nbsp;</td>
                    <td>' . $form->output_field(array('type'=>'checkbox', 'name'=>'register_remember_me', 'id'=>'register_remember_me', 'value'=>'1', 'class'=>'software_input_checkbox')) . '<label for="register_remember_me"> ' . lang('Remember Me') . '</label></td>
                </tr>';
        }
        
        if (FORGOT_PASSWORD_LINK == true) {
            $output_send_to_query_string = '';

            // if there is a send to, then add send to to query string
            if ((isset($_GET['send_to']) == true) && (($_GET['send_to'] ?? '') != '')) {
                $output_send_to_query_string = h('?send_to=' . urlencode(($_GET['send_to'] ?? '')));
            }

            $output_forgot_password_link = '<a class="forgot_button" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/forgot_password.php' . $output_send_to_query_string . '">' . lang('Forgot password?') . '</a><br />' . "\n";
        }
        
        $output_strong_password_requirement_row = '';
        
        // if strong password is enabled, then display password requirements
        if (STRONG_PASSWORD == true) {
            $output_strong_password_requirement_row =
                '<tr>
                    <td colspan="2">
                        ' . get_strong_password_requirements() . '
                    </td>
                </tr>';
        }
        
        // If Password_hint is enabled in the settings, then display the password hint field
        if (PASSWORD_HINT == true) {
            $output_password_hint_field = 
                '<tr>
                    <td>' . lang('Password Hint') . ':</td>
                    <td>' . $form->output_field(array('type'=>'text', 'name'=>'password_hint', 'maxlength'=>'100', 'class'=>'software_input_text')) . '</td>
                </tr>';
        }

        // A visitor Google has already verified may leave the password empty
        // (pg_member_activate() only asks for it on a typed sign-up), so the
        // browser must not demand it either.
        $password_required = $google_signup ? '' : 'true';

        $output = '';

        // No membership entrance page: the default screen, two cards in
        // output_header_secure()'s frame on look A's field and button
        // recipes. The field names stay those of the system layout, which
        // membership_entrance.php reads and prepare() fills.
        if (!$page_id) {
            $output = pg_membership_entrance_default_cards(array(
                'form' => $form,
                'action_url' => $action_url,
                'send_to' => (isset($_GET['send_to']) && is_string($_GET['send_to'])) ? $_GET['send_to'] : '',
                'password_required' => $password_required,
                'forgot_password_link' => (FORGOT_PASSWORD_LINK == true),
                'signin_buttons' => $signin_buttons));

        // Both system layouts print every message, not only the errors:
        // the notice of a provider sign-in that matched no account is one.
        } elseif ($device_type == 'mobile') {
            // output tableless version for wrapping
            $output .=
                $form->get_messages() . '
                <div class="login" style="vertical-align: top; padding-top: 1em; padding-right: 2em">
                    <div class="heading" style="border: none">' . lang('Login') . '</div>
                    <form class="data" action="' . $action_url . '" method="post" class="software" style="margin: 0em">
                        ' . get_token_field() . '
                        <input type="hidden" name="login" value="true">
                        <input type="hidden" name="send_to" value="' . h(($_GET['send_to'] ?? '')) . '" />
                        <input type="hidden" name="require_cookies" value="true" />
                        <table style="margin-bottom: 1em">
                            <tr>
                                <td><label for="login_email_address">' . lang('Email or username') . ':</label></td>
                                <td>' . $form->output_field(array('type'=>'text', 'name'=>'u', 'id'=>'login_email_address', 'class'=>'software_input_text', 'required' => 'true', 'autocomplete'=>'username', 'spellcheck'=>'false')) . '</td>
                            </tr>
                            <tr>
                                <td><label for="login_password">' . lang('Password') . ':</label></td>
                                <td>' . $form->output_field(array('type'=>'password', 'name'=>'p', 'id'=>'login_password', 'autocomplete'=>'current-password', 'class'=>'software_input_password', 'required' => 'true')) . '</td>
                            </tr>
                            ' . $output_login_remember_me_checkbox . '
                        </table>
                        <button type="submit" name="submit_login" value="Login" class="software_input_submit_primary login_button">' . lang('Login') . '</button><br />
                        <br />
                        ' . $output_forgot_password_link . '
                    </form>
                </div>

                <div class="register" style="vertical-align: top; padding-top: 2em">
                    <div class="heading" style="border:none;">' . lang('Register') . '</div>
                    <form class="data" action="' . $action_url . '" method="post" class="software" style="margin: 0em">
                        ' . get_token_field() . '
                        <input type="hidden" name="register" value="true">
                        <input type="hidden" name="send_to" value="' . h(($_GET['send_to'] ?? '')) . '" />
                        <input type="hidden" name="require_cookies" value="true" />
                        <table style="margin-bottom: 1em">
                            <tr>
                                <td>' . h(MEMBER_ID_LABEL) . '*:</td>
                                <td>' . $form->output_field(array('type'=>'text', 'name'=>'member_id', 'autocomplete'=>'off', 'class'=>'software_input_text', 'required' => 'true')) . '</td>
                            </tr>
                            <tr>
                                <td>' . lang('First Name') . '*:</td>
                                <td>' . $form->output_field(array('type'=>'text', 'name'=>'first_name', 'autocomplete'=>'given-name', 'class'=>'software_input_text', 'required' => 'true')) . '</td>
                            </tr>
                            <tr>
                                <td>' . lang('Last Name') . '*:</td>
                                <td>' . $form->output_field(array('type'=>'text', 'name'=>'last_name', 'autocomplete'=>'family-name', 'class'=>'software_input_text', 'required' => 'true')) . '</td>
                            </tr>
                            <tr>
                                <td>' . lang('Username') . '*:</td>
                                <td>' . $form->output_field(array('type'=>'text', 'name'=>'username', 'autocomplete'=>'username', 'class'=>'software_input_text', 'required' => 'true')) . '</td>
                            </tr>
                            <tr>
                                <td>' . lang('Email') . '*:</td>
                                <td>' . $form->output_field(array('type'=>'email', 'name'=>'email_address', 'autocomplete'=>'email', 'class'=>'software_input_text', 'required' => 'true')) . '</td>
                            </tr>
                            ' . $output_strong_password_requirement_row . '
                            <tr>
                                <td>' . lang('Password') . '*:</td>
                                <td>' . $form->output_field(array('type'=>'password', 'name'=>'password', 'autocomplete'=>'new-password', 'class'=>'software_input_password', 'required' => $password_required)) . '</td>
                            </tr>
                            <tr>
                                <td>' . lang('Confirm Password') . '*:</td>
                                <td>' . $form->output_field(array('type'=>'password', 'name'=>'password_verify', 'autocomplete'=>'new-password', 'class'=>'software_input_password', 'required' => $password_required)) . '</td>
                            </tr>
                            ' . $output_password_hint_field . '
                            ' . $output_register_remember_me_checkbox . '

                            <tr>
                                <td class="mobile_hide">&nbsp;</td>
                                <td>' .
                                    $form->output_field(array(
                                        'type' => 'checkbox',
                                        'id' => 'opt_in',
                                        'name' => 'opt_in',
                                        'value' => '1',
                                        'class' => 'software_input_checkbox')) .
                                    '<label for="opt_in"> ' . h(OPT_IN_LABEL) . '</label>
                                </td>
                            </tr>

                        </table>
                        <button type="submit" name="submit_register" value="Register" class="software_input_submit_primary register_button">' . lang('Register') . '</button><br />
                        ' . $signin_buttons . '
                    </form>
                </div>
                <div style="clear: both"></div>';
        } else {  
        //output desktop version with tables for better spacing
        $output .=
            $form->get_messages() . '
            <table width="100%" cellspacing="0" cellpadding="0" border="0">
                <tr>
                    <td class="login desktop_left" style="vertical-align: top; padding-right: 1em">
                        <div class="heading" style="border: none">' . lang('Login') . '</div>
                        <form class="data" action="' . $action_url . '" method="post" class="software" style="margin: 0em">
                            ' . get_token_field() . '
                            <input type="hidden" name="login" value="true">
                            <input type="hidden" name="send_to" value="' . h(($_GET['send_to'] ?? '')) . '" />
                            <input type="hidden" name="require_cookies" value="true" />
                            <table style="margin-bottom: 1em">
                                <tr>
                                    <td><label for="login_email_address">' . lang('Email or username') . ':</label></td>
                                    <td>' . $form->output_field(array('type'=>'text', 'name'=>'u', 'id'=>'login_email_address', 'class'=>'software_input_text', 'required' => 'true', 'autocomplete'=>'username', 'spellcheck'=>'false')) . '</td>
                                </tr>
                                <tr>
                                    <td><label for="login_password">' . lang('Password') . ':</label></td>
                                    <td>' . $form->output_field(array('type'=>'password', 'name'=>'p', 'id'=>'login_password', 'autocomplete'=>'current-password', 'class'=>'software_input_password', 'required' => 'true')) . '</td>
                                </tr>
                                ' . $output_login_remember_me_checkbox . '
                            </table>
                            <button type="submit" name="submit_login" value="Login" class="software_input_submit_primary login_button">' . lang('Login') . '</button><br />
                            <br />
                            ' . $output_forgot_password_link . '
                        </form>
                    </td>
                    <td class="register desktop_right" style="vertical-align: top">
                        <div class="heading" style="border: none">' . lang('Register') . '</div>
                        <form class="data" action="' . $action_url . '" method="post" class="software" style="margin: 0em">
                            ' . get_token_field() . '
                            <input type="hidden" name="register" value="true">
                            <input type="hidden" name="send_to" value="' . h(($_GET['send_to'] ?? '')) . '" />
                            <input type="hidden" name="require_cookies" value="true" />
                            <table style="margin-bottom: 1em">
                                <tr>
                                    <td>' . h(MEMBER_ID_LABEL) . '*:</td>
                                    <td>' . $form->output_field(array('type'=>'text', 'name'=>'member_id', 'autocomplete'=>'off', 'class'=>'software_input_text', 'required' => 'true')) . '</td>
                                </tr>
                                <tr>
                                    <td>' . lang('First Name') . '*:</td>
                                    <td>' . $form->output_field(array('type'=>'text', 'name'=>'first_name', 'autocomplete'=>'given-name', 'class'=>'software_input_text', 'required' => 'true')) . '</td>
                                </tr>
                                <tr>
                                    <td>' . lang('Last Name') . '*:</td>
                                    <td>' . $form->output_field(array('type'=>'text', 'name'=>'last_name', 'autocomplete'=>'family-name', 'class'=>'software_input_text', 'required' => 'true')) . '</td>
                                </tr>
                                <tr>
                                    <td>' . lang('Username') . '*:</td>
                                    <td>' . $form->output_field(array('type'=>'text', 'name'=>'username', 'autocomplete'=>'username', 'class'=>'software_input_text', 'required' => 'true')) . '</td>
                                </tr>
                                <tr>
                                    <td>' . lang('Email') . '*:</td>
                                    <td>' . $form->output_field(array('type'=>'email', 'name'=>'email_address', 'autocomplete'=>'email', 'class'=>'software_input_text', 'required' => 'true')) . '</td>
                                </tr>
                                ' . $output_strong_password_requirement_row . '
                                <tr>
                                    <td>' . lang('Password') . '*:</td>
                                    <td>' . $form->output_field(array('type'=>'password', 'name'=>'password', 'autocomplete'=>'new-password', 'class'=>'software_input_password', 'required' => $password_required)) . '</td>
                                </tr>
                                <tr>
                                    <td>' . lang('Confirm Password') . '*:</td>
                                    <td>' . $form->output_field(array('type'=>'password', 'name'=>'password_verify', 'autocomplete'=>'new-password', 'class'=>'software_input_password', 'required' => $password_required)) . '</td>
                                </tr>
                                ' . $output_password_hint_field . '
                                ' . $output_register_remember_me_checkbox . '

                                <tr>
                                    <td class="mobile_hide">&nbsp;</td>
                                    <td>' .
                                        $form->output_field(array(
                                            'type' => 'checkbox',
                                            'id' => 'opt_in',
                                            'name' => 'opt_in',
                                            'value' => '1',
                                            'class' => 'software_input_checkbox')) .
                                        '<label for="opt_in"> ' . h(OPT_IN_LABEL) . '</label>
                                    </td>
                                </tr>

                            </table>
                            <button type="submit" name="submit_register" value="Register" class="software_input_submit_primary register_button">' . lang('Register') . '</button><br />
                            ' . $signin_buttons . '
                        </form>
                    </td>
                </tr>
            </table>';

        }

    // Otherwise the layout is custom.
    } else {

        $attributes =
            'action="' . $action_url . '" ' .
            'method="post"';

        $form->set('u', 'required', true);
        $form->set('p', 'required', true);

        // For the browser and password managers, on a site's own copy of the
        // layout too: the saved sign-in goes into the sign-in form only.
        $form->set('u', 'autocomplete', 'username');
        $form->set('p', 'autocomplete', 'current-password');

        $login_system =
            get_token_field() . '
            <input type="hidden" name="login" value="true">
            <input type="hidden" name="send_to" value="' . h(($_GET['send_to'] ?? '')) . '">
            <input type="hidden" name="require_cookies" value="true">';

        if (FORGOT_PASSWORD_LINK) {
            $forgot_password_url = PATH . SOFTWARE_DIRECTORY . '/forgot_password.php';

            if (($_GET['send_to'] ?? '') != '') {
                $forgot_password_url .= '?send_to=' . urlencode(($_GET['send_to'] ?? ''));
            }

        } else {
            $forgot_password_url = '';
        }

        $form->set('first_name', 'required', true);
        $form->set('last_name', 'required', true);
        $form->set('member_id', 'required', true);
        $form->set('username', 'required', true);
        $form->set('email_address', 'required', true);

        $form->set('member_id', 'autocomplete', 'off');
        $form->set('first_name', 'autocomplete', 'given-name');
        $form->set('last_name', 'autocomplete', 'family-name');
        $form->set('username', 'autocomplete', 'username');
        $form->set('email_address', 'autocomplete', 'email');
        $form->set('password', 'autocomplete', 'new-password');
        $form->set('password_verify', 'autocomplete', 'new-password');

        // A password is required for a typed sign-up, but not when Google has
        // already proved who this is (see the pending record below). The
        // fields stay on the screen either way, so no layout has to change:
        // filling them in simply adds a second way to sign in.
        if (!$google_signup) {
            $form->set('password', 'required', true);
            $form->set('password_verify', 'required', true);
        }
        
        // If strong password is enabled, then display password requirements.
        if (STRONG_PASSWORD) {
            $strong_password_help = get_strong_password_requirements();
        } else {
            $strong_password_help = '';
        }

        if (PASSWORD_HINT) {
            $form->set('password_hint', 'maxlength', 100);
        }

        $register_system =
            get_token_field() . '
            <input type="hidden" name="register" value="true">
            <input type="hidden" name="send_to" value="' . h(($_GET['send_to'] ?? '')) . '">
            <input type="hidden" name="require_cookies" value="true">';

        $output = render_layout(array(
            'page_id' => $page_id,
            'messages' => pg_form_errors_named($form, $form->get_messages(), 'membership-entrance-error'),
            'form' => $form,
            'attributes' => $attributes,
            'login_system' => $login_system,
            'forgot_password_url' => $forgot_password_url,
            'strong_password_help' => $strong_password_help,
            'opt_in_label' => OPT_IN_LABEL,
            // The membership entrance asks no CAPTCHA question: a sign-up is let
            // through by the membership number and surname on file
            // (pg_member_activate()). Layouts copied from the registration
            // entrance still test $captcha_question, so it is given, empty,
            // and their CAPTCHA block stays hidden as it always has.
            'captcha_question' => '',
            'register_system' => $register_system,
            'google_signin' => $signin_buttons));

        $output = $form->prepare($output);
        
    }

    $form->remove_form();

    return $output;
}