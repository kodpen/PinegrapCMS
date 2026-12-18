<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the gift card e-mail of a cancelled order: the cancellation pauses
 * the card's unsent campaign (pg_gift_card_campaign_stop_sql()), a restore
 * makes it ready again (pg_gift_card_campaign_resume_sql()), both in
 * includes/fn/ecommerce.php, and a card issued before the link column (0) is
 * matched to no campaign.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function pg_test_gift_card_campaign_sql_flat($sql)
{
	return preg_replace('/\s+/', ' ', trim($sql));
}

function test_gift_card_campaign_cancel_pauses_a_ready_campaign()
{
	$sql = pg_test_gift_card_campaign_sql_flat(pg_gift_card_campaign_stop_sql('42'));

	pg_assert_contains('UPDATE email_campaigns INNER JOIN gift_cards ON gift_cards.email_campaign_id = email_campaigns.id', $sql, 'the campaign the card names');
	pg_assert_contains("SET email_campaigns.status = 'paused'", $sql, 'stopped with the existing paused status');
	pg_assert_contains("gift_cards.id = '42'", $sql, 'only this card');
	pg_assert_contains("email_campaigns.status = 'ready'", $sql, 'only a campaign not sent yet; a complete one stays');
	pg_assert_contains("email_campaigns.action = 'gift_card_ordered'", $sql, 'only a gift card campaign');
	pg_assert_false(strpos($sql, "'cancelled'") !== false, 'never cancelled: a restore must bring it back');
}

function test_gift_card_campaign_restore_makes_it_ready_again()
{
	$sql = pg_test_gift_card_campaign_sql_flat(pg_gift_card_campaign_resume_sql(42));

	pg_assert_contains("SET email_campaigns.status = 'ready'", $sql, 'ready again');
	pg_assert_contains("email_campaigns.status = 'paused'", $sql, 'only the paused campaign');
	pg_assert_contains("gift_cards.id = '42'", $sql, 'only this card');
	pg_assert_false(strpos($sql, 'start_time') !== false, 'the start time is kept: a passed delivery date sends at the next run');
}

function test_gift_card_campaign_old_card_matches_nothing()
{
	foreach (array(pg_gift_card_campaign_stop_sql(7), pg_gift_card_campaign_resume_sql(7)) as $sql) {
		pg_assert_contains('gift_cards.email_campaign_id <> 0', pg_test_gift_card_campaign_sql_flat($sql), 'a card from before the column (0) touches no campaign');
	}

	pg_assert_contains("gift_cards.id = '1' AND", pg_test_gift_card_campaign_sql_flat(pg_gift_card_campaign_stop_sql('1 OR 1=1')), 'the id is cast to an integer');
}

function test_gift_card_campaign_wired_in()
{
	$root = dirname(__DIR__) . '/pinegrap/';

	$completion = file_get_contents($root . 'includes/fn/order_completion.php');
	pg_assert_contains("UPDATE gift_cards SET email_campaign_id = '\" . (int) \$email_campaign_id . \"'", $completion, 'the new card names its campaign');

	$ecommerce = file_get_contents($root . 'includes/fn/ecommerce.php');
	pg_assert_contains("db(pg_gift_card_campaign_stop_sql(\$expiring_gift_card['id']));", $ecommerce, 'the cancellation stops the campaign of each card it expires');
	pg_assert_contains("db(pg_gift_card_campaign_resume_sql(\$expired_gift_card['id']));", $ecommerce, 'the restore starts it again for each card whose date it puts back');
	pg_assert_true(substr_count($ecommerce, "pg_schema_has('gift_cards', 'email_campaign_id')") >= 2, 'both behind the column check, for files landed before the upgrade');

	$migration = file_get_contents($root . 'includes/migrations/2026.11.0.php');
	pg_assert_contains("install_add_column('gift_cards', 'email_campaign_id', \"INT UNSIGNED NOT NULL DEFAULT 0\");", $migration, 'the column comes from the open version');
}

// A deleted card's e-mail is cancelled, whether it waits for its delivery
// date (ready) or for its order's restore (paused): it would send a code
// checkout no longer finds.
function test_gift_card_campaign_delete_cancels_an_unsent_campaign()
{
	$sql = pg_test_gift_card_campaign_sql_flat(pg_gift_card_campaign_cancel_sql('42'));

	pg_assert_contains('UPDATE email_campaigns INNER JOIN gift_cards ON gift_cards.email_campaign_id = email_campaigns.id', $sql, 'the campaign the card names');
	pg_assert_contains("SET email_campaigns.status = 'cancelled'", $sql);
	pg_assert_contains("gift_cards.id = '42'", $sql, 'only this card');
	pg_assert_contains("gift_cards.email_campaign_id <> 0", $sql, 'a card before the link column matches no campaign');
	pg_assert_contains("email_campaigns.action = 'gift_card_ordered'", $sql, 'only a gift card campaign');
	pg_assert_contains("email_campaigns.status IN ('ready', 'paused')", $sql, 'a sent campaign stays complete');
}

// Both doors that delete a card cancel its e-mail first, while the card row
// still names the campaign, behind the column check.
function test_gift_card_campaign_delete_doors_cancel_before_delete()
{
	$doors = array(
		'edit_gift_card.php' => "DELETE FROM gift_cards WHERE id = '\" . e(",
		'includes/api/resources/gift_cards.php' => "api_exec(\"DELETE FROM gift_cards",
	);

	foreach ($doors as $file => $delete) {
		$source = file_get_contents(dirname(__DIR__) . '/pinegrap/' . $file);
		$cancel = strpos($source, 'pg_gift_card_campaign_cancel_sql(');
		$deleted = strpos($source, $delete);

		pg_assert_true($cancel !== false, $file . ' cancels the deleted card\'s e-mail');
		pg_assert_true(($cancel !== false) && ($deleted !== false) && ($cancel < $deleted), $file . ' cancels it before the row goes');
		pg_assert_contains("pg_schema_has('gift_cards', 'email_campaign_id')", $source, $file . ' checks the column first');
	}
}
