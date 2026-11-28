<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Fediverse as folded rows: the rows' order and names, each
 * part's line of state with its pill, a delivery state's pill, the account
 * and "What is published" opened, the note alone before the upgrade, and the
 * names that stay (card ids, field and button names, the save).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/fediverse_settings_fold.php');

function settings_fediverse_fold_test_pane()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/fediverse.php');
}

// The part of fediverse.php from one card's assignment to the next.
function settings_fediverse_fold_test_card($key)
{
	$source = settings_fediverse_fold_test_pane();
	$start = strpos($source, "\$ap_parts['" . $key . "'] = ");

	if ($start === false) {
		return '';
	}

	$end = strpos($source, '$ap_parts[\'', $start + 10);
	$rows = strpos($source, '// ── The rows', $start);
	$end = ($end === false) ? $rows : min($end, $rows);

	return substr($source, $start, $end - $start);
}

function test_settings_fediverse_fold_order_and_names()
{
	pg_assert_same(array('fediverse', 'fediverse-publish', 'fediverse-followers', 'fediverse-deliveries'), pg_fediverse_fold_order(), 'the rows in the plan\'s order, each its card id without pgset-');

	$names = array();

	foreach (pg_fediverse_fold_order() as $key) {
		$face = pg_fediverse_fold_face($key);
		$names[] = $face['name'];
		pg_assert_true(strpos($face['icon'], 'bi-') === 0, $key . ': an icon');
	}

	pg_assert_same(array(lang('Fediverse account'), lang('What is published'), lang('Followers and blocks'), lang('Deliveries')), $names, 'the rows keep the cards\' names');
}

function test_settings_fediverse_fold_account_line()
{
	$on = pg_fediverse_fold_account(true, 'news', 'example.com');
	pg_assert_same('@news@example.com', $on['line'], 'the site\'s address');
	pg_assert_same(array(lang('On'), 'pg-tone-teal'), $on['pill'], 'the pill On');
	pg_assert_false($on['attention'], 'no attention');

	$off = pg_fediverse_fold_account(false, 'news', 'example.com');
	pg_assert_same(lang('Off: the site has no Fediverse address'), $off['line'], 'off');
	pg_assert_same(null, $off['pill'], 'no pill while off');
}

function test_settings_fediverse_fold_publish_line()
{
	pg_assert_same(lang(array('string' => 'Records of {var:1} form{suffix:1}', 'vars' => 2, 'suffix' => array('s'))) . ' · ' . lang(array('string' => 'pages of {var:1} folder{suffix:1}', 'vars' => 1, 'suffix' => array(''))), pg_fediverse_fold_publish(true, 2, 1)['line'], 'forms and folders');
	pg_assert_same(lang(array('string' => 'Records of {var:1} form{suffix:1}', 'vars' => 1, 'suffix' => array(''))), pg_fediverse_fold_publish(true, 1, 0)['line'], 'one form');
	pg_assert_same(lang(array('string' => 'Pages of {var:1} folder{suffix:1}', 'vars' => 3, 'suffix' => array('s'))), pg_fediverse_fold_publish(true, 0, 3)['line'], 'folders alone start the sentence');

	$none = pg_fediverse_fold_publish(true, 0, 0);
	pg_assert_same(lang('Nothing is published yet'), $none['line'], 'nothing chosen');
	pg_assert_true($none['attention'], 'nothing published asks for attention while the account is on');
	pg_assert_false(pg_fediverse_fold_publish(false, 0, 0)['attention'], 'no attention while the account is off');
	pg_assert_false(pg_fediverse_fold_publish(true, 2, 1)['attention'], 'no attention when something is published');
}

function test_settings_fediverse_fold_followers_line()
{
	pg_assert_same(lang(array('string' => '{var:1} follower{suffix:1}', 'vars' => 128, 'suffix' => array('s'))) . ' · ' . lang(array('string' => '{var:1} blocked', 'vars' => 2)), pg_fediverse_fold_followers(128, 2)['line'], 'followers and blocks');
	pg_assert_same(lang(array('string' => '{var:1} follower{suffix:1}', 'vars' => 1, 'suffix' => array(''))), pg_fediverse_fold_followers(1, 0)['line'], 'one follower, nothing blocked');
	pg_assert_same(lang('No followers yet'), pg_fediverse_fold_followers(0, 0)['line'], 'no followers');
	pg_assert_same(null, pg_fediverse_fold_followers(0, 3)['pill'], 'no pill');
}

function test_settings_fediverse_fold_deliveries_line()
{
	$failed = pg_fediverse_fold_deliveries(3, 1, 10);
	pg_assert_same(lang(array('string' => '{var:1} waiting', 'vars' => 3)) . ' · ' . lang(array('string' => '{var:1} could not be delivered', 'vars' => 1)), $failed['line'], 'waiting and failed');
	pg_assert_same(array(lang(array('string' => '{var:1} failed', 'vars' => 1)), 'pg-tone-rose'), $failed['pill'], 'a rose pill for the failed');
	pg_assert_true($failed['attention'], 'a failed delivery asks for attention');

	$waiting = pg_fediverse_fold_deliveries(2, 0, 0);
	pg_assert_same(lang(array('string' => '{var:1} waiting', 'vars' => 2)), $waiting['line'], 'waiting alone');
	pg_assert_same(null, $waiting['pill'], 'waiting carries no pill');
	pg_assert_false($waiting['attention'], 'waiting is no fault');

	pg_assert_same(lang('Everything was delivered'), pg_fediverse_fold_deliveries(0, 0, 5)['line'], 'all sent');
	pg_assert_same(lang('Nothing has been sent yet'), pg_fediverse_fold_deliveries(0, 0, 0)['line'], 'an empty log');
}

function test_settings_fediverse_fold_state_pill()
{
	pg_assert_same(array(lang('Waiting'), 'pg-tone-gray'), pg_fediverse_fold_state_pill('queued'), 'Waiting grey');
	pg_assert_same(array(lang('Sent'), 'pg-tone-teal'), pg_fediverse_fold_state_pill('sent'), 'Sent teal');
	pg_assert_same(array(lang('Failed'), 'pg-tone-rose'), pg_fediverse_fold_state_pill('failed'), 'Failed rose');
	pg_assert_same(array('odd', 'pg-tone-gray'), pg_fediverse_fold_state_pill('odd'), 'an unknown state as stored');
}

function test_settings_fediverse_fold_pane_is_rows()
{
	$pane = settings_fediverse_fold_test_pane();

	pg_assert_contains('$pg_settings_cards[] = pg_settings_fold($ap_rows);', $pane, 'the pane is one list of folded rows');
	pg_assert_same(2, substr_count($pane, '$pg_settings_cards[]'), 'the rows, and the note alone before the upgrade');
	pg_assert_contains("These settings arrive with the 2026.11.0 upgrade, which this site has not run yet.", $pane, 'the note before the upgrade stays');
	pg_assert_true(strpos($pane, 'return;') < strpos($pane, 'pg_settings_fold('), 'the note returns before any row is drawn');
	pg_assert_same(0, substr_count($pane, 'class="switch"'), 'no old switch drawing');

	foreach (array('pgset-fediverse', 'pgset-fediverse-publish', 'pgset-fediverse-followers', 'pgset-fediverse-deliveries') as $id) {
		pg_assert_contains("\$ap_card('" . $id . "'", $pane, $id . ': the card id stays');
	}
}

function test_settings_fediverse_fold_account_opened()
{
	$card = settings_fediverse_fold_test_card('fediverse');

	pg_assert_contains('class="pg-switch"', $card, 'the switch is a pg-switch row');
	pg_assert_contains('name="ap_enabled"', $card, 'its name stays');
	pg_assert_contains('id="ap_enabled_help"', $card, 'with its help line');
	pg_assert_contains("lang('Profile')", $card, 'Profile as a group');
	pg_assert_contains('form-adorn-end', $card, 'the host as a fixed end of the handle');
	pg_assert_contains('class="pg-seg flex-wrap"', $card, 'Account type as a pg-seg');
	pg_assert_contains('$ap_type_options', $card, 'the account type\'s choices');
	pg_assert_contains('name="ap_type"', settings_fediverse_fold_test_pane(), 'posting ap_type as the select did');
	pg_assert_false(strpos(settings_fediverse_fold_test_pane(), '<select name="ap_type"') !== false, 'no select left');

	foreach (array('ap_handle', 'ap_name', 'ap_summary') as $field) {
		pg_assert_contains('name="' . $field . '"', $card, $field . ' stays');
	}

	pg_assert_contains('$ap_icon_field', $card, 'the avatar picker stays');
	pg_assert_contains('name="ap_lookup" value="1" class="pg-button pg-button-quiet pg-button-sm"', $card, 'Look me up a quiet button');
	pg_assert_true(strrpos($card, 'ap_lookup') > strpos($card, '$ap_icon_field'), 'Look me up at the end');
	pg_assert_contains('pg_fediverse_fold_account(', $card, 'the row\'s line');
}

function test_settings_fediverse_fold_publish_opened()
{
	$card = settings_fediverse_fold_test_card('fediverse-publish');

	pg_assert_contains('name="ap_forms[]"', $card, 'the forms\' multi-select stays');
	pg_assert_contains('name="ap_folders[]"', $card, 'the folders\' multi-select stays');
	pg_assert_true(strpos($card, 'ap_forms[]') < strpos($card, 'ap_folders[]'), 'forms over folders');
	pg_assert_same(2, substr_count($card, 'class="form-text"'), 'each with its help line');
	pg_assert_contains('pg_fediverse_fold_publish(', $card, 'the row\'s line');
}

function test_settings_fediverse_fold_buttons_stay()
{
	$pane = settings_fediverse_fold_test_pane();

	foreach (array('name="ap_block_remove"', 'name="ap_block_add" value="1" class="pg-button pg-button-danger pg-button-sm" onclick="return confirm(', 'name="ap_retry"', 'name="ap_block_kind"', 'name="ap_block_value"') as $part) {
		pg_assert_contains($part, $pane, $part . ' stays');
	}
}
