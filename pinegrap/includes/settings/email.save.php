<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings › E-mail's save: one tab's old save module, for a tab the
 * reader may open (pg_email_save_parts()). Both tabs are one form: a post
 * carrying one of the Mailboxes tab's own buttons runs the Mailboxes save
 * alone, as E-mail sending's writes every field of its cards from whatever
 * the page held; any other post runs E-mail sending's when its cards were
 * posted (the panel's hidden field, pg_email_tab_panel_html()). Bring in an
 * .eml file posts a form of its own, without the sending cards.
 *
 * Runs in the scope of includes/settings/screen.php or of
 * pg_settings_apply(), after the token check and after post_value() is
 * defined.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_settings_tabs.php');

$email_save_parts = pg_email_save_parts(pg_settings_tabs_open(pg_settings_category('email'), pg_settings_reader($user)), $_POST);

if (in_array('sending', $email_save_parts, true)) {
    include(PG_FUNCTIONS_DIR . '/includes/settings/mail_sending.save.php');
}

if (in_array('mailboxes', $email_save_parts, true)) {
    include(PG_FUNCTIONS_DIR . '/includes/settings/mailboxes.save.php');
}
