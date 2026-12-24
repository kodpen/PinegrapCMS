<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the e-mails drawn from a page that was deleted: the product,
 * reward program and recurring payment e-mails are not sent blank, and a
 * gift card's asks for the page too (pg_order_mail_page_exists()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_mails_drawn_from_a_page_ask_whether_it_exists()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');

	foreach (array(
		'pg_order_complete_line_email_page' => 'pg_order_mail_page_exists($page_id',
		'pg_order_complete_line_gift_cards' => 'pg_order_mail_page_exists($line[\'gift_card_email_page_id\']',
		'pg_order_complete_rewards'         => 'pg_order_mail_page_exists(ECOMMERCE_REWARD_PROGRAM_EMAIL_PAGE_ID',
	) as $name => $call) {
		$start = strpos($source, "\nfunction " . $name . '(');
		$body = substr($source, (int) $start, strpos($source, "\n}\n", (int) $start) - (int) $start);
		$asked = strpos($body, $call);
		$drawn = strpos($body, 'get_page_content(');
		pg_assert_true(($start !== false) && ($asked !== false) && ($drawn !== false) && ($asked < $drawn), $name . '() asks before it draws the page');
	}

	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/recurring_payment_job.php');
	$asked = strpos($job, "pg_order_mail_page_exists(\$recurring_profile['recurring_profile_disabled_email_page_id']");
	pg_assert_true(($asked !== false) && ($asked < strpos($job, 'pg_tr_email(get_page_content(')), 'the recurring payment job asks too');
}
