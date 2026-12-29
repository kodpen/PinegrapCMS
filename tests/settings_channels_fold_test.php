<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Channels as folded rows: the rows' order and names, each
 * part's one line of state with its pill, and the cards kept whole inside
 * the rows (card ids, field names, the save and the search index unchanged).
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

if (!defined('PG_SETTINGS_MENU')) {
	define('PG_SETTINGS_MENU', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channels_fold.php');

function settings_channels_fold_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_settings_channels_fold_order_and_faces()
{
	pg_assert_same(array('ws-templates', 'ws-github', 'ws-link-preview', 'ws-calls'), ws_channels_fold_order(), 'the rows in the drawing\'s order');

	$names = array();

	foreach (ws_channels_fold_order() as $key) {
		$face = ws_channels_fold_face($key);
		$names[] = $face['name'];
		pg_assert_true(strpos($face['icon'], 'bi-') === 0, $key . ': an icon');
	}

	pg_assert_same(array(lang('Channel templates'), lang('GitHub repositories'), lang('Link previews'), lang('Calls')), $names, 'the rows\' names are the cards\' headings');
}

function test_settings_channels_fold_templates_line()
{
	$six = ws_channels_fold_templates(6, 1);
	pg_assert_same(lang(array('string' => '{var:1} templates', 'vars' => 6)) . ' · ' . lang(array('string' => '{var:1} in the archive', 'vars' => 1)), $six['line'], 'six templates, one in the archive');
	pg_assert_same(null, $six['pill'], 'no pill');
	pg_assert_false($six['attention'], 'nothing to look at');

	pg_assert_same(lang(array('string' => '{var:1} templates', 'vars' => 4)), ws_channels_fold_templates(4, 0)['line'], 'none in the archive: no archive words');
	pg_assert_same(lang('1 template'), ws_channels_fold_templates(1, 0)['line'], 'one template');
	pg_assert_same(lang('No template yet'), ws_channels_fold_templates(0, 0)['line'], 'no template');
}

function test_settings_channels_fold_github_line()
{
	pg_assert_same(lang(array('string' => '{var:1} repositories linked', 'vars' => 2)), ws_channels_fold_github(2)['line'], 'two linked');
	pg_assert_same(lang('1 repository linked'), ws_channels_fold_github(1)['line'], 'one linked');
	pg_assert_same(lang('No repository is linked yet'), ws_channels_fold_github(0)['line'], 'none linked');
	pg_assert_same(null, ws_channels_fold_github(2)['pill'], 'no pill');
}

function test_settings_channels_fold_switch_lines()
{
	$on = ws_channels_fold_link_preview(true, false);
	pg_assert_same(lang('A card under a message\'s first web address'), $on['line'], 'what the switch does');
	pg_assert_same(array(lang('On'), 'pg-tone-teal'), $on['pill'], 'on');

	pg_assert_same(array(lang('Off'), 'pg-tone-gray'), ws_channels_fold_link_preview(false, false)['pill'], 'off');

	$demo = ws_channels_fold_link_preview(true, true);
	pg_assert_same(lang('A demonstration site reads no web addresses.'), $demo['line'], 'a demonstration site has its own sentence');
	pg_assert_same(array(lang('Off'), 'pg-tone-gray'), $demo['pill'], 'and reads as off, as the card says');

	$relay = ws_channels_fold_calls(true, true);
	pg_assert_same(lang('Voice and video calls') . ' · ' . lang('your own relay server'), $relay['line'], 'calls with a relay of the site\'s own');
	pg_assert_same(array(lang('On'), 'pg-tone-teal'), $relay['pill'], 'calls on');

	$lost = ws_channels_fold_calls(true, true, true);
	pg_assert_contains('cannot be read', $lost['line'], 'a relay whose secret does not open is not used by any call');
	pg_assert_true($lost['attention']);
	pg_assert_false(ws_channels_fold_calls(false, true, true)['attention'], 'nothing is missed while calls are off');

	$none = ws_channels_fold_calls(false, false);
	pg_assert_same(lang('Voice and video calls') . ' · ' . lang('no relay of your own'), $none['line'], 'calls without a relay');
	pg_assert_same(array(lang('Off'), 'pg-tone-gray'), $none['pill'], 'calls off');
	pg_assert_false($none['attention'], 'off is a choice, not a fault');
}

function test_settings_channels_fold_rows_keep_the_cards()
{
	$html = pg_settings_fold(array(
		array('key' => 'ws-templates', 'line' => 'x', 'pill' => null, 'attention' => false,
			'html' => '<div id="pgset-ws-templates" class="pg-set-card"><div class="card"><div class="card-body"><button type="submit" name="ws_template_archive" value="7">a</button></div></div></div>') + ws_channels_fold_face('ws-templates'),
		array('key' => 'ws-calls', 'line' => 'y', 'pill' => array('On', 'pg-tone-teal'), 'attention' => false,
			'html' => '<div id="pgset-ws-calls" class="pg-set-card"><div class="card"><div class="card-body"><label for="ws_calls_on">Voice and video calls in the channels</label><input id="ws_calls_on" name="ws_calls_on"></div></div></div>') + ws_channels_fold_face('ws-calls'),
	));

	pg_assert_contains('id="pg-fold-ws-templates"', $html, 'a row per part');
	pg_assert_contains('aria-expanded="true" aria-controls="pg-fold-ws-templates-body"', $html, 'the first row open');
	pg_assert_contains('name="ws_template_archive" value="7"', $html, 'a button\'s name and value stay');
	pg_assert_false(preg_match('/id="pgset-(?!ws-templates"|ws-calls")/', $html) === 1, 'no row id is taken for a card');

	$labels = pg_settings_card_labels($html, array('pgset-ws-templates', 'pgset-ws-calls'));
	pg_assert_same(array('Voice and video calls in the channels'), $labels['pgset-ws-calls'], 'the search reads the card\'s label inside its row');
}

function test_settings_channels_fold_pane()
{
	$pane = settings_channels_fold_test_source('includes/settings/workspace_channels.php');

	pg_assert_contains('pg_settings_fold(', $pane, 'the pane is drawn as folded rows');
	pg_assert_contains('ws_channels_fold_order()', $pane, 'in the rows\' order');

	foreach (array('ws_templates_settings_card(', 'ws_github_links_settings_card(', 'ws_link_preview_settings_card(', 'ws_calls_settings_card(') as $call) {
		pg_assert_contains($call, $pane, $call . ' still draws its part');
	}

	pg_assert_false(strpos(settings_channels_fold_test_source('includes/settings/workspace_channels.save.php'), 'fold') !== false, 'the save knows nothing of rows');
}
