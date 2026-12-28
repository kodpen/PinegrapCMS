<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the panel's assistant is told of a menu no page draws
 * (includes/workspace/ai_menu_use.php): the menus read, the change refused
 * unless the person names the menu itself, the card's line, and a site that
 * draws its classic menu, for which nothing changes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_menu_use.php');

// What one site's assistant is told, in a process of its own.
function ws_ai_menu_use_test_run($case, $request = 'Üst menüdeki "Hakkımızda" yazısını "Hizmetler" yap.', $role = 1)
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/menu_use_run.php') . ' ' . escapeshellarg($case) . ' assistant ' . escapeshellarg($request) . ' ' . (int) $role . ' 2>&1');
	$parts = explode('@@RESULT@@', $output);

	if ((count($parts) !== 2) || ($parts[0] !== '')) {
		throw new Exception('menu_use_run.php printed: ' . substr($output, 0, 2000));
	}

	return json_decode($parts[1], true);
}

function test_ws_ai_menu_use_an_undrawn_menu_is_told_with_the_seen_header()
{
	$run = ws_ai_menu_use_test_run('studio');

	pg_assert_same('on no page', $run['rows'][0]['menu_drawn']);
	pg_assert_contains('site-menu, footer', $run['told']['menus_note']);
	pg_assert_same('Site header', $run['told']['seen_header'][0]['shared_component']);
	pg_assert_same(2, $run['told']['seen_header'][0]['drawn_on_pages']);
	pg_assert_same('https://site.test/pinegrap/edit_system_style.php?component=5', $run['told']['seen_header'][0]['edit_url']);
	pg_assert_same('on no page', $run['site']['data'][1]['menu_drawn']);
	pg_assert_same(array('Hizmetlerimiz'), $run['empty']['seen_header'][0]['link_texts'], 'a word no menu item holds is found in the component');
}

function test_ws_ai_menu_use_a_site_that_draws_its_menu_changes_nothing()
{
	$run = ws_ai_menu_use_test_run('placement');

	pg_assert_same(array(), $run['told']);
	pg_assert_false(isset($run['rows'][0]['menu_drawn']) || isset($run['rows'][1]['menu_drawn']));
	pg_assert_same(array(), $run['empty']);
	pg_assert_same(array('data' => array(array('id' => 12, 'name' => 'site-menu'), array('id' => 13, 'name' => 'footer'))), $run['site']);

	foreach (array('update', 'footer', 'create', 'create_name', 'task') as $change) {
		pg_assert_same('', $run[$change], $change);
	}

	pg_assert_same(array('', ''), $run['card']);
}

function test_ws_ai_menu_use_each_menu_is_told_by_itself()
{
	$run = ws_ai_menu_use_test_run('both');

	pg_assert_same('on no page', $run['rows'][0]['menu_drawn']);
	pg_assert_false(isset($run['rows'][1]['menu_drawn']), 'the drawn one');
	pg_assert_contains('this menu: site-menu.', $run['told']['menus_note']);
	pg_assert_contains('No page draws the menu site-menu', $run['update']);
	pg_assert_same('', $run['footer']);
	pg_assert_same(array('No page draws this menu.', ''), $run['card']);
}

function test_ws_ai_menu_use_no_card_unless_the_menu_is_named()
{
	$run = ws_ai_menu_use_test_run('studio');

	pg_assert_contains('Site header', $run['update']);
	pg_assert_contains('no card was made', $run['create']);
	pg_assert_same('', $run['create_name'], 'the menu alone decides for a new item');
	pg_assert_same('', $run['task'], 'a task\'s own title is read');

	$run = ws_ai_menu_use_test_run('studio', 'site-menu içindeki "Hakkımızda" yazısını "Biz Kimiz" yap.');
	pg_assert_same('', $run['update']);
	pg_assert_same('', $run['create']);
	pg_assert_same('No page draws this menu.', $run['card'][0]);
}

function test_ws_ai_menu_use_who_may_not_edit_designs_gets_no_address()
{
	$run = ws_ai_menu_use_test_run('studio', 'Üst menüyü değiştir', 3);
	$line = $run['told']['seen_header'][0];

	pg_assert_false(isset($line['edit_url']));
	pg_assert_contains('a site designer or an administrator', $line['who_can_edit']);
	pg_assert_true(strpos($run['update'], 'edit_system_style.php') === false);
}

function test_ws_ai_menu_use_a_menu_is_named_by_its_own_name_only()
{
	foreach (array(
		array('Üst menüdeki "Hakkımızda" yazısını "Hizmetler" yap.', 'site-menu', false),
		array('Sitenin üst menüsüne "Kampanyalar" adında bir bağlantı ekle.', 'site-menu', false),
		array('Site menüsünü değiştir', 'site-menu', false),
		array('Üst menü yazısını değiştir', 'Üst Menü', false),
		array('Change the header menu', 'header', false),
		array('Change the "header" menu', 'header', true),
		array('"Üst Menü" menüsünü değiştir', 'Üst Menü', true),
		array("site-menu'deki yazıyı değiştir", 'site-menu', true),
		array('Change SITE-MENU please', 'site-menu', true),
		array('new-site-menu değişsin', 'site-menu', false),
		array('menü 12 içindeki yazı', 'site-menu', true),
		array('menü 123 içindeki yazı', 'site-menu', false),
		array('"Kampanya" adında bir bağlantı ekle', 'Kampanya', false),
		array('Kampanya menüsüne bir bağlantı ekle', 'Kampanya', true),
		array('In the sandbox menu rename Home', 'sandbox-menu', true),
	) as $case) {
		pg_assert_same($case[2], ws_ai_menu_use_named($case[0], 12, $case[1]), $case[0] . ' / ' . $case[1]);
	}

	pg_assert_same(array('Hizmetlerimiz', 'Hizmetler', 'Biz'), ws_ai_menu_use_quoted('"Hizmetlerimiz" yazısını “Hizmetler” ya da \'Biz\' yap, Ali\'nin'));
}

// The change is refused where the tool makes the card, a chain's steps too.
function test_ws_ai_menu_use_is_asked_where_cards_are_made()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
	$refusal = substr($source, strpos($source, 'function ws_ai_propose_refusal('), 6000);

	pg_assert_contains('ws_ai_menu_use_refusal(', $refusal);
	pg_assert_contains('ws_ai_menu_use_card_line(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php'));
}
