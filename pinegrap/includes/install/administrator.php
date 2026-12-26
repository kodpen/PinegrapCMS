<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's Administrator step: the site's name (not asked for a
 * restored backup), the e-mail address, the user name, and the password
 * with show/hide and its strength. Each is asked once; the server takes the
 * confirm values from them (pg_install_fill_confirm_fields()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

function pg_install_ui_administrator_step($liveform, $password_again = false)
{
    $body = '<div id="pg_site_name_row">'
        . pg_install_ui_field(lang('Site name'), $liveform->output_field(array(
            'type' => 'text',
            'id' => 'site_name',
            'name' => 'site_name',
            'maxlength' => (string) pg_install_site_name_max_length(),
            'class' => 'pg-input',
            'aria-describedby' => 'site_name_help site_name_error',
            'autocomplete' => 'organization',
        )), 'site_name', lang('Shown in the browser\'s title, in e-mails and in search results. It can be changed later.'))
        . '</div>'
        . pg_install_ui_field(lang('E-mail Address'), $liveform->output_field(array(
            'type' => 'email',
            'id' => 'admin_email_address',
            'name' => 'admin_email_address',
            'maxlength' => (string) pg_install_admin_max_length(),
            'inputmode' => 'email',
            'class' => 'pg-input',
            'autocomplete' => 'email',
            'aria-describedby' => 'admin_email_address_help admin_email_address_error',
        )), 'admin_email_address', lang('Password reset e-mails go to this address.'))
        . pg_install_ui_field(lang('Username'), $liveform->output_field(array(
            'type' => 'text',
            'id' => 'admin_username',
            'name' => 'admin_username',
            'maxlength' => (string) pg_install_admin_max_length(),
            'class' => 'pg-input',
            'autocomplete' => 'username',
            'aria-describedby' => 'admin_username_error',
            'spellcheck' => 'false',
            'autocapitalize' => 'none',
        )), 'admin_username')
        . pg_install_ui_field(lang('Password'), pg_install_ui_password($liveform->output_field(array(
            'type' => 'password',
            'id' => 'admin_password',
            'name' => 'admin_password',
            'autocomplete' => 'new-password',
            'aria-describedby' => 'admin_password_help admin_password_error',
        ))) . '<div class="pg-install-strength">' . pg_password_strength_meter('admin_password', true) . pg_password_strength_script() . '</div>'
            . ($password_again ? '<div class="pg-field-help">' . h(lang('The language was changed. Type the password again.')) . '</div>' : '')
            . '<div class="pg-field-help" id="admin_password_help">' . get_strong_password_requirements() . '</div>', 'admin_password');

    return pg_install_ui_panel(3, lang('Administrator'), lang('The first account that manages the site.'), $body, pg_install_ui_foot(true, true));
}
