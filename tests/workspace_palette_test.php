<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace search box (includes/workspace/palette.php): where
 * a found message says it was written, the order of the people an @ search
 * lists, and the task search the Tasks group reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// A direct message's channel row has no name: its lines name the other
// person, never a bare "#".
function test_workspace_palette_where_names_a_direct_message()
{
	pg_assert_same('#sales', ws_palette_where(array('kind' => 'public', 'name' => 'sales'), ''), 'a channel by its name');
	pg_assert_same('#plans', ws_palette_where(array('kind' => 'private', 'name' => 'plans'), ''), 'a private channel too');
	pg_assert_same('Ayşe Yılmaz', ws_palette_where(array('kind' => 'direct', 'name' => ''), 'Ayşe Yılmaz'), 'a direct message by the other person');
	pg_assert_same(lang('Direct message'), ws_palette_where(array('kind' => 'direct', 'name' => ''), ''), 'nobody else in it');

	$source = pg_test_function_source('ws_palette_message_items');

	pg_assert_contains('ws_palette_where(', $source, 'the message lines name their place through it');
	pg_assert_contains('ws_direct_other_id(', $source, 'the other person of a direct message');
}

// The Tasks group asks ws_tasks_list(): its words fold the Turkish i as the
// other groups' do, so "YANIT" finds "Yanıt hazırla".
function test_workspace_palette_task_search_folds_the_turkish_i()
{
	$source = pg_test_function_source('ws_tasks_filters_sql');

	pg_assert_contains("ws_text_like_sql('t.title', ", $source, 'the title is searched through the folding condition');
	pg_assert_true(strpos($source, "t.title LIKE '%") === false, 'no plain LIKE of its own');
	pg_assert_contains('ws_tasks_filters_sql($filters)', pg_test_function_source('ws_tasks_list'), 'the list takes the shared conditions');
	pg_assert_contains("REPLACE(REPLACE(CONVERT(t.title USING utf8mb4)", ws_text_like_sql('t.title', 'YANIT', 'utf8mb4'), 'a word with an i letter adds the folded column');
}

// An @ search: the people of the open channel first, then by name in the
// Turkish alphabet's order ("Çağla" after "Can", not after
// "Zeynep").
function test_workspace_palette_people_order()
{
	$people = array(
		array('id' => 1, 'name' => 'Zeynep Kaya'),
		array('id' => 2, 'name' => 'Çağla Demir'),
		array('id' => 3, 'name' => 'Ali Vural'),
		array('id' => 4, 'name' => 'Şule Ak'),
		array('id' => 5, 'name' => 'Can Er'),
		array('id' => 6, 'name' => 'Ömer Taş'),
	);
	$ids = function ($list) { return array_map(function ($person) { return $person['id']; }, $list); };

	pg_assert_same(array(3, 5, 2, 6, 4, 1), $ids(ws_palette_people_order($people, array())), 'by name in the Turkish alphabet');
	pg_assert_same(array(4, 1, 3, 5, 2, 6), $ids(ws_palette_people_order($people, array(1 => 0, 4 => 1))), 'the channel\'s people first');

	pg_assert_contains('ws_palette_people_order(', pg_test_function_source('ws_palette_people'), 'the @ search sorts through it');
}

// A / search finds a command whatever case it is typed in, as the writing
// box runs it: "/INVITE" and "/Invite" find /invite, "/IZIN" finds /izin
// (a capital I lower-cases to a dotless ı in Turkish), "/ozet" finds /özet.
function test_workspace_palette_commands_match_any_case()
{
	$titles = function ($query) {
		return array_map(function ($row) { return $row['title']; }, ws_palette_commands($query, null));
	};

	pg_assert_contains('/invite', $titles('INVITE'), 'capitals');
	pg_assert_contains('/invite', $titles('Invite'), 'a capital first letter, as a phone types it');
	pg_assert_contains('/izin', $titles('IZIN'), 'a capital I is an i here');
	pg_assert_contains('/izin', $titles('İzin'), 'a dotted capital İ');
	pg_assert_contains('/görev', $titles('gör'), 'the name as typed');
	pg_assert_same(array('/görev'), array_values(array_filter($titles('gö'), function ($title) { return strpos($title, '/g') === 0; })), 'one line a command, the name as typed');
	pg_assert_same(array(), $titles('zzq'), 'nothing that no name starts with');
}

// The box's keyboard and scope (assets/js/workspace_palette.js): Ctrl+K
// searches everywhere even after a channel's own search, and Enter opens no
// line of the words before while the answer to the new ones is on its way.
function test_workspace_palette_script_scope_and_enter()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_palette.js');

	pg_assert_contains("state.scope = (state.here && options && (options.scope === 'here')) ? 'here' : 'all';", $js, 'open() sets the scope every time');

	$enter = substr($js, (int) strpos($js, "if (event.key === 'Enter' && !event.isComposing) {"), 1600);

	pg_assert_contains("if (state.waiting) {\n                return;\n            }", $enter, 'Enter waits while a search is on its way');
	pg_assert_true(strpos($enter, 'if (state.waiting) {') < strpos($enter, 'choose(state.active);'), 'before a line is chosen');
	pg_assert_contains("state.waiting = mine;\n\n        k.api('ws_palette', {", $js, 'set as the search is asked');
	pg_assert_same(2, substr_count($js, "if (mine === state.serial) {\n                state.waiting = 0;"), 'cleared by its answer or its failure');
}
