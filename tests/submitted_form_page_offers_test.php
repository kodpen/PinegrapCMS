<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A visitor's save from a form item view page writes the fields the page
 * offers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_page_own_form.php');

function test_page_offers_the_fields_its_layout_names()
{
	$field = array('id' => '12', 'name' => 'title');

	pg_assert_true(pg_submitted_form_page_offers($field, array('<h1>^^title^^</h1>')));
	pg_assert_true(pg_submitted_form_page_offers($field, array('<h1>^^Title^^%%M%%</h1>')), 'in any case, with a format');
	pg_assert_true(pg_submitted_form_page_offers($field, array('[[<b>^^title^^</b>||]]')), 'inside a condition');
	pg_assert_true(pg_submitted_form_page_offers($field, array('^^other^^', '^^title^^')), 'in the second collection only');
	pg_assert_false(pg_submitted_form_page_offers($field, array('^^subtitle^^ title', '')));
	pg_assert_false(pg_submitted_form_page_offers($field, array()));
	pg_assert_true(pg_submitted_form_page_offers(array('id' => '3', 'name' => 'a/b (c)'), array('^^a/b (c)^^')), 'a name with pattern characters');
}

// The ids pg_own_form_fields() gives for a text of page 7, in order.
function _page_offers_own($text)
{
	$ids = array_keys(pg_own_form_fields($text, 7));
	sort($ids);

	return $ids;
}

function _page_offers_form($inside, $attributes = 'action="/pinegrap/edit_submitted_form.php" method="post"')
{
	return '<form ' . $attributes . '>' . $inside . '</form>';
}

function test_page_offers_the_fields_a_hand_written_edit_form_prints()
{
	foreach (array('<input name="12">', "<select multiple name='12[]'>", '<input name=12>', '<input type="hidden" NAME = "rows_12" />', '<textarea class="a" name="12"></textarea>', '<input value="<?= h($a > 1 ? "x" : \'y\') ?>" name="12">', '<input value="a > b" name="12">') as $control) {
		pg_assert_same(array(12), _page_offers_own(_page_offers_form($control)), $control);
		pg_assert_same(array(), _page_offers_own($control), 'in no form: ' . $control);
		pg_assert_same(array(3), _page_offers_own(_page_offers_form($control, 'action="/newsletter.php"') . _page_offers_form('<input name="3">')), 'in another form: ' . $control);
	}

	foreach (array('<input name="12_was">', '<input id="12">', '<input data-name="12">', '<a name="12">', '<input name="title">') as $control) {
		pg_assert_same(array(), _page_offers_own(_page_offers_form($control)), $control);
	}

	pg_assert_true(pg_submitted_form_page_offers(array('id' => '12', 'name' => 'title'), array(''), array(12 => true)));
	pg_assert_false(pg_submitted_form_page_offers(array('id' => '12', 'name' => 'title'), array('<input name="12">'), array(3 => true)));
}

function test_page_offers_tells_the_form_of_this_save()
{
	$field = '<input name="12">';
	$here = '<input type="hidden" name="form_item_view_page_id" value="7">';

	pg_assert_same(array(12), _page_offers_own(_page_offers_form($field, 'action="<?= PATH . SOFTWARE_DIRECTORY ?>/edit_submitted_form.php"')), 'an address with code');
	pg_assert_same(array(12), _page_offers_own('<form>' . $here . $field . '</form>'), 'by the hidden page');
	pg_assert_same(array(12), _page_offers_own('<form>' . str_replace('"7"', '"<?= $page_id ?>"', $here) . $field . '</form>'), 'a page given by code');
	pg_assert_same(array(12), _page_offers_own('<form>' . $field . '<button formaction="/pinegrap/edit_submitted_form.php">'), 'by its button, never closed');
	pg_assert_same(array(12), _page_offers_own('<form title=it\'s action="/pinegrap/edit_submitted_form.php"><input name="12"></form>'), 'a quote left open');
	pg_assert_same(array(12), _page_offers_own('<form id="f" action="/pinegrap/edit_submitted_form.php"></form><input form="f" name="12"><input form="g" name="13">'), 'a control outside');

	foreach (array('<input type="hidden" name="form_item_view_page_id" value="77">', '<input value="77" type="hidden" name="form_item_view_page_id">', "<input name=form_item_view_page_id value=77>") as $other) {
		pg_assert_same(array(), _page_offers_own(_page_offers_form($other . $field)), 'the form of another page: ' . $other);
	}

	pg_assert_same(array(), _page_offers_own('<!-- ' . _page_offers_form($field) . ' -->'), 'commented out');
	pg_assert_same(array(), _page_offers_own('<a href="/pinegrap/edit_submitted_form.php?id=3">Edit</a><form action="/cart.php">' . $field . '</form>'), 'a link is no form');
}

function test_page_offers_the_fields_a_script_sends()
{
	$send = 'fetch("/pinegrap/edit_submitted_form.php", {method: "POST", body: body});';

	foreach (array("body.append('12', v);", 'body.set("12[]", v);', "body['12'] = v;", "body = {'12': v};", 'body = {id: 1, 12: v};', "body = 'id=1&12=' + v;", "body = '12=' + v;", "i.name = '12';", "i.setAttribute('name', '12');", "body.append('rows_12', v);") as $code) {
		pg_assert_same(array(12), _page_offers_own('<script>' . $code . $send . '</script>'), $code);
		pg_assert_same(array(), _page_offers_own('<script>' . $code . '</script><a href="edit_submitted_form.php">'), 'sent elsewhere: ' . $code);
	}

	pg_assert_same(array(), _page_offers_own("<script>body.append('form_item_view_page_id', '77'); body.append('12', v);" . $send . '</script>'), 'to another page');
	pg_assert_same(array(12), _page_offers_own("<button onclick=\"b.append('12', 1); fetch('/pinegrap/edit_submitted_form.php', {body: b})\">"), 'an event attribute');
	pg_assert_same(array(12), _page_offers_own("<script>box.innerHTML = '<form action=\"' + base + 'edit_submitted_form.php\"><input name=\"12\" value=\"' + v + '\"></form>';</script>"), 'a form a script writes');
	pg_assert_same(array(12), _page_offers_own("<script>var u = '/pinegrap/edit_submitted_form.php'; box.innerHTML = '<form action=\"' + u + '\"><input name=\"12\"></form>';</script>"), 'its address in a variable');
	pg_assert_same(array(12), _page_offers_own('<?php echo "<form action=\"/pinegrap/edit_submitted_form.php\"><input name=\"12\" value=\"" . h($v) . "\"></form>"; ?>'), 'printed by code');

	$form = '<form id="mine"><input name="12"></form><form id="mine-news"><input name="13"></form>';

	pg_assert_same(array(12), _page_offers_own($form . '<script>var body = new FormData(document.getElementById("mine"));' . $send . '</script>'), 'a form without an address, sent by a script');
	pg_assert_same(array(), _page_offers_own(str_replace('id="mine"', 'id="mine" action="/news.php"', $form) . '<script>new FormData(document.querySelector("#mine"));' . $send . '</script>'), 'one with an address of its own');
}

function test_page_offers_fills_a_region_by_its_name()
{
	$filled = pg_own_form_region_in('<ad>one</ad><address>a</address><ad>two</ad>', 'ad', function ($name) {
		return '[' . $name . ']';
	});

	pg_assert_same('[one]<address>a</address>[two]', $filled);
}

function test_page_offers_reads_a_designs_scripts()
{
	$list = json_encode(array(
		array('type' => 'js', 'content' => 'one'),
		array('type' => 'js', 'content' => 'two', 'enabled' => false),
		array('type' => 'js', 'content' => 'three', 'pages' => array('9')),
		array('type' => 'external-js', 'content' => '/four.js'),
	));

	pg_assert_same('<script>one</script>', pg_own_form_design_scripts($list, 7));
	pg_assert_same('<script>one</script><script>three</script>', pg_own_form_design_scripts($list, 9));
	pg_assert_same('<script>plain</script>', pg_own_form_design_scripts('plain', 7));
	pg_assert_same('', pg_own_form_design_scripts('', 7));
}

class _page_offers_liveform
{
	public function get_field_value($name)
	{
		return $_POST[$name] ?? '';
	}
}

function test_page_offers_a_refused_field_counts_only_when_changed()
{
	$post = $_POST;
	$files = $_FILES;
	$_POST = array('1' => 'new', '2' => "a\r\nb ", '3' => array('B', 'A'), '4' => 'sig', '6' => '');
	$_FILES = array('7' => array('name' => ''), '8' => array('name' => 'a.pdf'));
	$changed = array();

	foreach (array(
		array('1', 'text box', array('old')), array('2', 'text area', array("a\nb")), array('3', 'check box', array('A', 'B')),
		array('4', 'signature', array()), array('5', 'text box', array('kept')), array('6', 'text box', array()),
		array('7', 'file upload', array('x')), array('8', 'file upload', array('x')),
	) as $case) {
		$field = array('id' => $case[0], 'type' => $case[1], 'wysiwyg' => 0);

		if (pg_submitted_form_sends_change(new _page_offers_liveform(), $field, $case[2], 1, 1)) {
			$changed[] = $case[0];
		}
	}

	$_POST = $post;
	$_FILES = $files;

	pg_assert_same(array('1', '8'), $changed);
}

function test_page_offers_the_log_line_names_page_and_fields()
{
	$fields = array_fill(0, 12, array('label' => '', 'name' => 'n'));
	$fields[0] = array('label' => str_repeat('ü', 80), 'name' => 'x');
	$line = pg_submitted_form_refused_line($fields, 'my-record', 'My form', 'ABC123');

	pg_assert_contains('my-record', $line);
	pg_assert_contains('ABC123', $line);
	pg_assert_contains(str_repeat('ü', 59) . '…, n', $line, 'a long name is cut');
	pg_assert_contains(str_repeat('n, ', 9) . '…)', $line, 'a long list is cut');
}

function test_page_offers_asks_no_row_of_a_field_it_does_not_offer()
{
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	$rows = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/collection_rows.php');
	$check = substr($rows, strpos($rows, 'function pg_coll_rows_screen_check('));

	pg_assert_contains('$office_use_only_access, !$submitted_forms_manager, $not_offered, $spared_fields);', $save);
	pg_assert_contains('array_map(\'intval\', $not_offered)', $check);
	pg_assert_true(strpos($check, 'array_map(\'intval\', $not_offered)') < strpos($check, 'pg_coll_rows_screen_refusal('), 'left out before it is asked');
}

function test_page_offers_decides_the_answers_the_rules_read()
{
	$liveform = new class {
		public function get_field_value($name)
		{
			return array('1' => 'Yes', '2' => 'No')[$name] ?? '';
		}
	};
	$fields = array(
		array('id' => '1', 'type' => 'radio button'),
		array('id' => '2', 'type' => 'text box'),
		array('id' => '3', 'type' => 'file upload'),
		array('id' => '4', 'type' => 'file upload'),
	);
	$post = $_POST;
	$files = $_FILES;
	$_POST = array('1' => 'Yes', '2' => 'No');
	$_FILES = array('3' => array('name' => 'a.pdf'), '4' => array('name' => 'b.pdf'));

	$all = pg_submitted_form_posted_answers($liveform, $fields, false);
	$held = pg_submitted_form_posted_answers($liveform, $fields, false, array('2', '4'));

	$_POST = $post;
	$_FILES = $files;

	pg_assert_same(array('1' => 'Yes', '2' => 'No', '3' => 'a.pdf', '4' => 'b.pdf'), $all);
	pg_assert_same(array('1' => 'Yes', '3' => 'a.pdf'), $held, 'the others are left to the stored answers, files too');
}

function test_page_offers_does_not_hold_staff_who_may_edit_the_records()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	$asked = strpos($source, '$page_layouts = $submitted_forms_manager ? null : pg_submitted_form_page_layouts(');
	$guard = strpos($source, 'if ($page_layouts !== null) {', (int) $asked);
	$loop = strpos($source, 'pg_submitted_form_page_offers($field, $page_layouts, $own_form_fields)');

	pg_assert_true($asked !== false, 'no layout is read for them');
	pg_assert_true(($guard !== false) && ($guard < $loop), 'and without one no field is held');
	pg_assert_same(1, substr_count($source, '$not_offered[] ='), 'the only place a field is held');
	pg_assert_same(2, substr_count($source, '$refused_changes[] ='), 'and named, as a visitor\'s own value of a rows field is');
}

function test_page_offers_is_asked_by_the_save()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');

	$offers = strpos($source, 'pg_submitted_form_page_offers($field, $page_layouts, $own_form_fields)');
	pg_assert_true(($offers !== false) && ($offers < strpos($source, 'eval(prepare_for_eval($hook_code))')), 'before the hook code, whose changes are written');
	pg_assert_contains("(isset(\$_FILES[\$field['id']]) == true) && !in_array(\$field['id'], \$not_offered, true)", $source, 'files too');

	$compared = strpos($source, 'pg_submitted_form_sends_change($liveform, $field,');
	pg_assert_true(($compared !== false) && ($compared < strpos($source, "assign_field_value('rows_' . \$field['id'], '')")), 'compared before the stored answer is put back');
	pg_assert_true(strpos($source, 'pg_submitted_form_refused_line(') > strpos($source, 'if ($liveform->check_form_errors() == false)'), 'one line a save that is written');

	pg_assert_contains('pg_submitted_form_posted_answers($liveform, $fields, $submitted_forms_manager, array_merge($not_offered, $not_written))', $source, 'the rules too');

	$module = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php')", $module, 'loaded only where it is asked');
	pg_assert_contains("'drawn'] ?? '') === 'file'", $module, 'no layout text');
}

// The texts of page 7 with the database and the drawn regions faked: its own
// body offers field 3, the drafts of two variants 12 and 14.
function _page_offers_of_variants($experiment)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/experiments.php');

	if (!function_exists('PgPageOffers\\pg_own_form_page_fields')) {
		eval('namespace PgPageOffers;
			function db_item($sql) {
				if (strpos($sql, "FROM page ") !== false) {
					return array("page_id" => 7, "page_name" => "record", "page_folder" => 1, "page_style" => 5, "mobile_style_id" => 0,
						"page_tree_code" => \_page_offers_form("<input name=\"3\">"));
				}
				return array("style_id" => 5, "style_code" => "", "style_type" => "custom", "collection" => "a");
			}
			function get_activated_style($properties) { return array("id" => 5); }
			function pg_experiment_for_page($page_id) { return $GLOBALS["_page_offers_experiment"]; }
			function pg_experiment_variant_code($draft_page_id) {
				$drafts = array(21 => \_page_offers_form("<input name=\"12\">"), 22 => \_page_offers_form("<input name=\"14\">"));
				return $drafts[(int) $draft_page_id] ?? "";
			}
			function pg_own_form_popup_text($page_name) { return ""; }
			function pg_own_form_regions_in($text, $page, $collection) { return $text; }
			' . pg_test_function_source('pg_own_form_page_fields') . "\n" . pg_test_function_source('pg_own_form_page_texts'));
	}

	$GLOBALS['_page_offers_experiment'] = $experiment;
	$ids = array_keys(\PgPageOffers\pg_own_form_page_fields(7));
	sort($ids);

	return $ids;
}

function test_page_offers_the_fields_of_a_running_experiments_variants()
{
	$live = array('draft_page_id' => 0);

	pg_assert_same(array(3), _page_offers_of_variants(null), 'no experiment runs');
	pg_assert_same(array(3, 12), _page_offers_of_variants(array('variants' => array('a' => $live, 'b' => array('draft_page_id' => 21)))), 'the live page and a variant');
	pg_assert_same(array(3, 12, 14), _page_offers_of_variants(array('variants' => array('a' => $live, 'b' => array('draft_page_id' => 21), 'c' => array('draft_page_id' => 22)))), 'every variant');
	pg_assert_same(array(3), _page_offers_of_variants(array('variants' => array('a' => $live, 'b' => array('draft_page_id' => 99)))), 'a draft that is gone');
}
