<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's Database step: server, database name, user name and
 * password. Its Continue tests the connection (install_action=test_database)
 * and says a fault in words under the fields; there is no test button.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

function pg_install_ui_database_step($liveform, $password_again = false)
{
    $body = '<div class="pg-install-grid">'
        . pg_install_ui_field(lang('Database server'), $liveform->output_field(array(
            'type' => 'text',
            'name' => 'db_host',
            'id' => 'db_host',
            'class' => 'pg-input',
            'value' => 'localhost',
            'aria-describedby' => 'db_host_help db_host_error',
            'spellcheck' => 'false',
        )), 'db_host', lang('Usually localhost; otherwise the name your host gives, such as mysql.example.com.'))
        . pg_install_ui_field(lang('Database Name'), $liveform->output_field(array(
            'type' => 'text',
            'name' => 'db_database',
            'id' => 'db_database',
            'class' => 'pg-input',
            'autocomplete' => 'off',
            'aria-describedby' => 'db_database_error',
            'spellcheck' => 'false',
        )), 'db_database')
        . pg_install_ui_field(lang('Database Username'), $liveform->output_field(array(
            'type' => 'text',
            'name' => 'db_username',
            'id' => 'db_username',
            'class' => 'pg-input',
            'autocomplete' => 'off',
            'aria-describedby' => 'db_username_error',
            'spellcheck' => 'false',
        )), 'db_username')
        . pg_install_ui_field(lang('Database Password'), pg_install_ui_password($liveform->output_field(array(
            'type' => 'password',
            'name' => 'db_password',
            'id' => 'db_password',
            'autocomplete' => 'new-password',
            'aria-describedby' => ($password_again ? 'db_password_help ' : '') . 'db_password_error',
        ))), 'db_password', $password_again ? lang('The language was changed. Type the password again.') : '')
        . '</div>'
        . '<div class="pg-field-help pg-field-error pg-install-fault" id="pg_db_fault" role="alert" hidden></div>';

    return pg_install_ui_panel(2, lang('Database'), lang('An empty database is enough. You can find this information in the databases section of your hosting panel.'), $body, pg_install_ui_foot(true, true));
}
