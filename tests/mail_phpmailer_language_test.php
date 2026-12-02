<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The language PHPMailer writes its own error messages in
 * (pg_mail_phpmailer_language(), includes/fn/mail.php): the panel language
 * whenever PHPMailer ships a file for it, English otherwise.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_mail_phpmailer_language_follows_the_panel()
{
	$dir = PG_FUNCTIONS_DIR . '/includes/phpmailer/language/';

	pg_assert_same('tr', pg_mail_phpmailer_language('tr', $dir), 'Turkish');
	pg_assert_same('de', pg_mail_phpmailer_language('de', $dir), 'German');
	pg_assert_same('', pg_mail_phpmailer_language('en', $dir), 'English is PHPMailer\'s own');
	pg_assert_same('', pg_mail_phpmailer_language('', $dir), 'no language');
	pg_assert_same('', pg_mail_phpmailer_language('xx', $dir), 'no file for it');
	pg_assert_same('', pg_mail_phpmailer_language('../de', $dir), 'never a path');
}
