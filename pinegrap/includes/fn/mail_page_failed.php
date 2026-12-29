<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An e-mail whose page cannot be drawn: a dynamic region or PHP code on the
 * page that throws, or a screen that ends in an error message. The e-mail is
 * left out and named in the Site Log; what was sending it goes on with the
 * next row or the next step.
 *
 * Loaded by its callers with require_once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

/**
 * Writes a Site Log line unless the last day already has the same one: a pass
 * that meets the same broken page on every run says so once a day.
 *
 * @param string $line pg_log_lang()
 * @param string $user
 * @return bool whether it was written
 */
function pg_mail_page_failed_log($line, $user = 'UNKNOWN')
{
	if (db_value("SELECT log_id FROM log WHERE (log_timestamp > '" . (time() - 86400) . "') AND (log_description = '" . e((string) $line) . "') LIMIT 1")) {
		return false;
	}

	log_activity($line, $user);

	return true;
}

/**
 * Draws the body of an e-mail from its page.
 *
 * @param string   $email what the e-mail is, as the Site Log names it
 * @param callable $draw  returns the body
 * @return string|null null when the page could not be drawn; the Site Log says so
 */
function pg_mail_page_body($email, $draw)
{
	$drawn = pg_mail_page_drawn($draw);

	if ($drawn['error'] === '') {
		return $drawn['html'];
	}

	pg_mail_page_failed_log(pg_log_lang(array('string' => 'The page of an e-mail ({var:1}) could not be drawn: {var:2}', 'vars' => array($email, $drawn['error']))));

	return null;
}
