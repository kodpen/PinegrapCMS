<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The words of a job's picture in the site's other languages
 * (includes/workspace/assist_picture_languages.php): how a tool takes them,
 * what is kept, missing or refused, and the places that hand them on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_languages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_cover.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_after_web.php');
require_once(__DIR__ . '/helpers/source_reader.php');

pg_tr_load();

function workspace_assist_pl_tools($languages)
{
	$tool = function ($name) {
		return array('type' => 'function', 'function' => array('name' => $name, 'description' => 'It.', 'parameters' => array('type' => 'object', 'properties' => (object) array('made' => array('type' => 'string')), 'required' => array())));
	};

	return array_column(array_column(ws_assist_pl_tools(array_map($tool, array('find_photos', 'draw_picture', 'draw_canvas', 'edit_canvas', 'write_document')), $languages), 'function'), null, 'name');
}

function test_workspace_assist_picture_languages_tools()
{
	$tools = workspace_assist_pl_tools(array('drawn' => array('de' => 'Deutsch', 'fr' => 'Français'), 'undrawn' => array()));

	foreach (array('draw_picture', 'draw_canvas', 'edit_canvas') as $name) {
		$about = $tools[$name]['parameters']['properties']->words_in['description'] ?? '';
		pg_assert_contains('Deutsch (de), Français (fr)', $about, $name);
	}

	pg_assert_false(isset($tools['find_photos']['parameters']['properties']->words_in) || isset($tools['write_document']['parameters']['properties']->words_in), 'a tool that draws no words');
	$alone = workspace_assist_pl_tools(array('drawn' => array(), 'undrawn' => array()));
	pg_assert_false(isset($alone['draw_picture']['parameters']['properties']->words_in), 'a site of one language');
	pg_assert_same('It.', $alone['draw_picture']['description']);

	// No picture is drawn from right to left: the cover goes without words.
	$right = workspace_assist_pl_tools(array('drawn' => array('de' => 'Deutsch'), 'undrawn' => array('ar' => 'العربية')));
	pg_assert_contains('put no words in a picture', $right['draw_picture']['description']);
	pg_assert_contains('العربية', $right['draw_canvas']['description']);
	pg_assert_false(isset($right['draw_picture']['parameters']['properties']->words_in));
}

function test_workspace_assist_picture_languages_read()
{
	$read = function ($value, $before = array()) {
		return ws_assist_pl_read($value, array('Winter sale', '20% off'), array('de' => 'Deutsch', 'fr' => 'Français'), $before, function () {
			return array();
		});
	};

	$got = $read('{"de": {"Winter  sale": "<b>Winterschlussverkauf</b>", "20% off": "20 % Rabatt", "Not there": "Nicht da"}, "es": {"Winter sale": "Rebajas"}}');
	pg_assert_same(array('de' => array('Winter sale' => 'Winterschlussverkauf', '20% off' => '20 % Rabatt')), $got['words'], 'plain words of the picture\'s own texts, in the site\'s languages');
	pg_assert_same(array('Français' => array('Winter sale', '20% off')), $got['missing'], 'what was not given is named');

	$got = $read(array('de' => array('Winter sale' => '', '20% off' => str_repeat('a', WS_ASSIST_PL_TEXT_MAX + 1))));
	pg_assert_same(array(), $got['words']);
	pg_assert_same(array('Deutsch' => array('Winter sale', '20% off')), $got['refused'], 'an empty and a too long one');

	$got = $read(array('fr' => array('Winter sale' => 'Soldes d’hiver')), array('de' => array('Winter sale' => 'Winterschlussverkauf', 'Gone' => 'Weg')));
	pg_assert_same(array('de' => array('Winter sale' => 'Winterschlussverkauf'), 'fr' => array('Winter sale' => 'Soldes d’hiver')), $got['words'], 'what was given earlier stays, but for a text no longer there');

	foreach (array(null, 'no json', '[]', 7) as $value) {
		pg_assert_same(array(), $read($value)['words']);
	}
}

// In a process of its own: a channel's cards load nothing but the card's file.
function test_workspace_assist_picture_languages_line()
{
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); function lang($a) { return $a; } '
		. 'require PG_FUNCTIONS_DIR . "/includes/workspace/assist_picture_card.php"; '
		. '$list = array("m1" => array("file_id" => 5, "words_in" => array("de" => array("a" => "Schluss", "b" => "Rabatt"), "fr" => array("a" => "Soldes"))), "m2" => array("file_id" => 6)); '
		. 'foreach (array("m1", "m2") as $id) { echo ws_assist_picture_plan_own($id, $list, array())["languages"] ?? "none", "|"; }';
	pg_assert_same('DE: Schluss / Rabatt · FR: Soldes|none|', trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -r ' . escapeshellarg($code) . ' 2>&1')));
}

function test_workspace_assist_picture_languages_ids()
{
	pg_assert_same(array('m1', 'm2'), ws_assist_pl_ids(array(array('name' => 'files', 'to' => array('cover' => 'm1', 'more' => array(array('id' => 'm2'), array('id' => 'm1')))), array('name' => 'title', 'to' => 'm3 is a road'), array('to' => 'p1'))));
	pg_assert_same(array(), ws_assist_pl_ids(null));
}

// The database paths, read from the source.
function test_workspace_assist_picture_languages_places()
{
	$put = pg_test_function_source('ws_assist_pl_put');
	pg_assert_contains('t.string_id IS NULL', $put, 'a text with a translation keeps it');
	pg_assert_contains("'machine'", $put);

	$lay = pg_test_function_source('ws_assist_picture_put');
	pg_assert_true(strpos($lay, 'ws_talk_picture_copied(') < strpos($lay, 'ws_assist_pl_put('), 'written once the copy has its texts');
	pg_assert_contains('ws_assist_pl_shown(', pg_test_function_source('ws_keeper_second_start'), 'the second check reads them');
	pg_assert_contains('ws_assist_pl_record(', pg_test_function_source('ws_keeper_second_start'), 'and those of an article\'s publication');
	$list = pg_test_function_source('ws_keeper_after_web_lists');
	pg_assert_true(strpos($list, 'ws_assist_pl_shown(') < strpos($list, 'ws_keeper_after_web_links('), 'their links are asked about as the article\'s');
	pg_assert_contains('ws_assist_pl_unseen(', pg_test_function_source('ws_assist_pl_edit'), 'a changed picture is checked again');
	pg_assert_contains('!pg_file_open_to_everyone($id) && !ws_assist_made_closed($id, $user)', pg_test_function_source('ws_assist_pl_ground'), 'only what the job may open is copied');

	foreach (array('ws_change_cover_copy', 'ws_talk_picture_copy') as $name) {
		$source = pg_test_function_source($name);
		pg_assert_false(strpos((string) $source, 'ws_assist_pl_') !== false, $name . ': a person\'s own cover is put as before');
	}
}
