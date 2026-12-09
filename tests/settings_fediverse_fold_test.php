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
	pg_assert_contains('<div class="pg-set-switch-row', $card, 'drawn as the Switch rows pattern, as the Channels pane\'s switches');
	pg_assert_true(strpos($card, 'for="ap_enabled">') > strpos($card, 'pg-set-switch-row') && strpos($card, 'id="ap_enabled" name="ap_enabled"') > strpos($card, 'for="ap_enabled">'), 'the name first, the switch at the row\'s end');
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
	// The list rows' buttons are drawn by the fold module.
	$pane = settings_fediverse_fold_test_pane() . (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/fediverse_settings_fold.php');

	foreach (array('name="ap_block_remove"', 'name="ap_block_add" value="1" class="pg-button pg-button-danger pg-button-sm" onclick="return confirm(', 'name="ap_retry"', 'name="ap_block_kind"', 'name="ap_block_value"') as $part) {
		pg_assert_contains($part, $pane, $part . ' stays');
	}
}

function test_settings_fediverse_fold_list_cut()
{
	pg_assert_same(array(0, 1, 2, 3, 4), pg_fediverse_fold_list_cut(array_fill(0, 6, false)), 'six rows show five');
	pg_assert_same(array(0, 1, 2), pg_fediverse_fold_list_cut(array_fill(0, 3, false)), 'three rows show all three');
	pg_assert_same(array(), pg_fediverse_fold_list_cut(array()), 'an empty list shows nothing');

	$asks = array_fill(0, 9, false);
	$asks[7] = true;
	pg_assert_same(array(7, 0, 1, 2, 3), pg_fediverse_fold_list_cut($asks), 'a failed row at place eight is shown first');

	$asks = array(4 => false, 9 => true, 2 => false);
	pg_assert_same(array(4, 9, 2), pg_fediverse_fold_list_cut($asks), 'no longer than the limit: every row in the list\'s order');
}

function test_settings_fediverse_fold_show_all()
{
	pg_assert_same('', pg_fediverse_fold_show_all_html('fediverse-followers', 5), 'five rows: no button');

	$button = pg_fediverse_fold_show_all_html('fediverse-followers', 6);
	pg_assert_contains('data-bs-target="#pgset-fediverse-followers-all"', $button, 'opens the followers\' drawer');
	pg_assert_contains(h(lang(array('string' => 'Show all {var:1}', 'vars' => array(6)))), $button, 'Show all 6');
	pg_assert_contains('pg-button pg-button-quiet pg-button-sm', $button, 'a quiet small button');
	pg_assert_contains('#pgset-fediverse-deliveries-all', pg_fediverse_fold_show_all_html('fediverse-deliveries', 50), 'opens the deliveries\' drawer');
}

function test_settings_fediverse_fold_rows_drawn()
{
	$follower = pg_fediverse_fold_follower_row(array('name' => '', 'host' => 'mastodon.example', 'actor_id' => 'https://mastodon.example/users/a'), '3 days ago');
	pg_assert_contains('<span class="pg-list-row-title">mastodon.example</span>', $follower, 'no name: the host');
	pg_assert_contains('href="https://mastodon.example/users/a"', $follower, 'the address on the second line');
	pg_assert_contains(h(lang(array('string' => 'Since {var:1}', 'vars' => array('3 days ago')))), $follower, 'and since when');

	$block = pg_fediverse_fold_block_row(array('id' => 7, 'kind' => 'domain', 'value' => 'bad.example'), 'pg_settings_modal_form');
	pg_assert_contains('>' . h(lang('Server')) . '</span>', $block, 'the pill Server');
	pg_assert_contains('form="pg_settings_modal_form" name="ap_block_remove" value="7"', $block, 'Lift posts the settings form');
	pg_assert_contains('>' . h(lang('Account')) . '</span>', pg_fediverse_fold_block_row(array('id' => 8, 'kind' => 'actor', 'value' => 'https://x.example/u/b'), 'f'), 'the pill Account');

	$failed = pg_fediverse_fold_delivery_row(array('id' => 12, 'type' => 'Create', 'host' => 'social.example', 'state' => 'failed', 'attempts' => 6, 'retry' => true), 'yesterday', 'pg_settings_page_form');
	pg_assert_contains('Create · social.example', $failed, 'the activity and the server');
	pg_assert_contains(h(lang(array('string' => '{var:1} attempts', 'vars' => array(6)))) . ' · yesterday', $failed, 'attempts and the time on the second line');
	pg_assert_contains('pg-pill pg-tone-rose', $failed, 'Failed rose');
	pg_assert_contains('form="pg_settings_page_form" name="ap_retry" value="12"', $failed, 'Try again on a failed one');

	$sent = pg_fediverse_fold_delivery_row(array('id' => 13, 'type' => 'Create', 'host' => 'social.example', 'state' => 'sent', 'attempts' => 1, 'retry' => false), '', 'f');
	pg_assert_contains('pg-pill pg-tone-teal', $sent, 'Sent teal');
	pg_assert_false(strpos($sent, 'ap_retry') !== false, 'no Try again on a sent one');
}

function test_settings_fediverse_fold_lists_in_pane()
{
	$pane = settings_fediverse_fold_test_pane();
	$followers = settings_fediverse_fold_test_card('fediverse-followers');
	$deliveries = settings_fediverse_fold_test_card('fediverse-deliveries');

	pg_assert_same(0, substr_count($pane, '<table'), 'no table is left');
	pg_assert_same(2, substr_count($pane, 'pg_fediverse_fold_list_cut('), 'both capped lists use the one cut');
	pg_assert_contains("pg_settings_drawer('pgset-fediverse-followers-all'", $pane, 'the followers\' drawer');
	pg_assert_contains("pg_settings_drawer('pgset-fediverse-deliveries-all'", $pane, 'the deliveries\' drawer');
	pg_assert_contains("pg_fediverse_fold_show_all_html('fediverse-followers'", $followers, 'Show all under the followers');
	pg_assert_contains("pg_fediverse_fold_show_all_html('fediverse-deliveries'", $deliveries, 'Show all under the deliveries');
	pg_assert_contains("\$ap_delivery_asks[\$ap_index] = (\$ap_delivery['state'] === 'failed');", $pane, 'failed ones ask to be shown first');
	pg_assert_true(strpos($followers, 'Blocked accounts and servers') < strpos($followers, 'name="ap_block_add"'), 'the block form under the blocks');
}

// The follow and queue times are words in a row's text: get_absolute_time()'s
// HTML <time> went through h() and showed as markup.
function test_settings_fediverse_fold_row_times_are_words()
{
	$pane = settings_fediverse_fold_test_pane();

	pg_assert_contains("'timestamp' => (int) \$ap_follower['followed_at'], 'format' => 'plain_text'", $pane, 'the follow time as plain text');
	pg_assert_contains("'timestamp' => \$ap_delivery['created_at'], 'format' => 'plain_text'", $pane, 'the queue time as plain text');
}

// One attempt reads in the singular; Lift names the block ("Lift" alone is
// a real-estate feature, translated as an elevator).
function test_settings_fediverse_fold_row_words()
{
	$one = pg_fediverse_fold_delivery_row(array('id' => 4, 'type' => 'Accept', 'host' => 'a.example', 'state' => 'sent', 'attempts' => 1, 'retry' => false), '', 'f');
	$two = pg_fediverse_fold_delivery_row(array('id' => 4, 'type' => 'Accept', 'host' => 'a.example', 'state' => 'failed', 'attempts' => 2, 'retry' => true), '', 'f');

	pg_assert_contains(h(lang(array('string' => '{var:1} attempt{suffix:1}', 'vars' => array(1), 'suffix' => array('')))), $one, 'one attempt');
	pg_assert_contains(h(lang(array('string' => '{var:1} attempt{suffix:1}', 'vars' => array(2), 'suffix' => array('s')))), $two, 'two attempts');

	$block = pg_fediverse_fold_block_row(array('id' => 3, 'kind' => 'domain', 'value' => 'spam.example'), 'f');

	pg_assert_contains(h(lang('Lift the block')), $block, 'the button names the block');
	pg_assert_false(strpos($block, '>' . h(lang('Lift')) . '<') !== false, 'not the shared word Lift');
}

// The delivery job sends nothing while the account is off
// (pg_ap_outbox_run()): a waiting delivery says so instead of reading as on
// its way.
function test_settings_fediverse_fold_deliveries_while_off()
{
	$off = pg_fediverse_fold_deliveries(2, 0, 0, false);
	pg_assert_same(lang(array('string' => '{var:1} waiting, not sent while the account is off', 'vars' => 2)), $off['line'], 'waiting while off');
	pg_assert_false($off['attention'], 'the account row already says Off');

	$failed = pg_fediverse_fold_deliveries(1, 1, 0, false);
	pg_assert_contains(lang(array('string' => '{var:1} could not be delivered', 'vars' => 1)), $failed['line'], 'the failed still named while off');
	pg_assert_true($failed['attention'], 'a failed delivery still asks for attention');

	pg_assert_same(lang(array('string' => '{var:1} waiting', 'vars' => 2)), pg_fediverse_fold_deliveries(2, 0, 0, true)['line'], 'waiting while on');
}

// Sent and failed rows are removed after PG_AP_DELIVERY_KEEP_DAYS: an empty
// log on a site that has delivered before is no proof nothing was ever sent.
function test_settings_fediverse_fold_deliveries_empty_log_words()
{
	$empty = lang(array('string' => 'Nothing was sent in the last {var:1} days', 'vars' => 30));

	pg_assert_same($empty, pg_fediverse_fold_deliveries(0, 0, 0)['line'], 'the row names the kept days');
	pg_assert_contains('h(pg_fediverse_fold_deliveries_empty())', settings_fediverse_fold_test_card('fediverse-deliveries'), 'the card says the same');
	pg_assert_false(strpos(settings_fediverse_fold_test_pane(), 'Nothing has been sent yet') !== false, 'no claim that nothing was ever sent');
}
