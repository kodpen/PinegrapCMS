<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Site keeper is given of a form record visitors read, and
 * for the rule that a field it is not given is one it cannot change
 * (includes/workspace/site_keeper_shown.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_shown.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/stopped_patterns.php');

function site_keeper_shown_test_rows()
{
	$row = function ($id, $name, $type = 'text area', $office = 0, $contact = '') {
		return array('id' => (string) $id, 'name' => $name, 'type' => $type, 'office_use_only' => (string) $office, 'contact_field' => $contact);
	};

	return array($row(1, 'Title', 'text box'), $row(2, 'body'), $row(3, 'remark', 'text area', 1), $row(4, 'writer', 'text box', 0, 'first_name'), $row(5, 'reach', 'email address'), $row(6, 'cover', 'file upload'), $row(7, 'source', 'text box'));
}

// A designed page says which fields it draws; a classic one does not.
function test_site_keeper_shown_the_fields_a_page_draws()
{
	$rows = site_keeper_shown_test_rows();
	pg_assert_same(array(1 => 'Title', 2 => 'body', 6 => 'cover'), ws_keeper_shown_of($rows, array('title', 'body', 'cover', 'remark', 'writer')), 'drawn, less the office\'s and a contact\'s');
	pg_assert_same(array(), ws_keeper_shown_of($rows, array()), 'a page that draws none shows none');
	pg_assert_same(array(1 => 'Title', 2 => 'body', 7 => 'source'), ws_keeper_shown_of($rows, null), 'a classic page: no way to reach somebody and no file');
}

// A type that could not be read is not one a page shows.
function test_site_keeper_shown_a_type_not_read_is_not_given()
{
	$rows = site_keeper_shown_test_rows();
	pg_assert_same(array(), pg_test_patterns_stopped(function () use ($rows) {
		return ws_keeper_shown_of($rows, null);
	}));
	pg_assert_same(array(), pg_test_patterns_stopped(function () {
		return ws_keeper_shown_texts_of(array(array('string_id' => 5, 'field' => 'r8:2#0')), 8, array(2 => 'body'));
	}));
	pg_assert_same(array(5), ws_keeper_shown_texts_of(array(array('string_id' => 5, 'field' => 'r8:2#0')), 8, array(2 => 'body')));
}

// Where the texts of the record 8 stand: its title, a body of two parts with a
// picture's alternative text, a remark for the office; and a record 81's.
function site_keeper_shown_test_uses()
{
	$use = function ($id, $field) {
		return array('string_id' => (string) $id, 'field' => $field);
	};

	return array($use(11, 'r8:1'), $use(12, 'r8:2#0'), $use(13, 'r8:2#1'), $use(14, 'r8:2@alt#0'), $use(15, 'r8:3'), $use(16, 'r8:22'), $use(17, 'r81:2'));
}

/**
 * The functions that read the site, as they stand in the source, over one
 * record: number 8 of the form 2, open says who finds it, page that it has one.
 */
function site_keeper_shown_test_on($open, $page = true)
{
	if (!class_exists('PgKeeperShownTest\S', false)) {
		$source = '';

		foreach (array('ws_keeper_shown_fields', 'ws_keeper_shown_texts', 'ws_keeper_form_fields', 'ws_keeper_answer_of', 'ws_keeper_change_not_given', 'ws_keeper_settable', 'ws_keeper_field_refused', 'ws_keeper_unread_refused', 'ws_keeper_second_hidden') as $name) {
			$source .= preg_replace('/^\s*require_once\([^\n]*\n/m', '', pg_test_function_source($name)) . "\n";
		}

		eval('namespace PgKeeperShownTest; class S { public static $open, $page, $log, $own = ""; } ' . $source . '
			function db_value($sql) { return (strpos($sql, "FROM forms WHERE id = \'8\'") !== false) ? 2 : 0; }
			function db_items($sql) { return (strpos($sql, "translation_uses") !== false) ? \site_keeper_shown_test_uses() : \site_keeper_shown_test_rows(); }
			function ws_report_ai_api_load() {}
			function ws_keeper_own_draft($id, $duty) { return (S::$own !== "") && (S::$own === $duty); }
			function api_form_record_page($id) { return S::$page ? array("page_id" => 4) : null; }
			function api_form_visible_ids($id, $ids) { return S::$open ? array_fill_keys($ids, true) : array(); }
			function pg_ap_record_page($id) { return array("page_id" => 4); }
			function api_form_frame($id) { return array("parts" => array(array("field" => "Title"), array("field" => "body"))); }
			function ws_ai_fields_sent($args) { return $args["fields"]; }
			function ws_keeper_run_kept($id) { return array("opened" => array("form:8")); }
			function ws_keeper_change_unread() { return null; }
			function ws_keeper_unread_log($job, $unread, $type) { S::$log = $unread; }');

		foreach (array('ws_keeper_customer_kinds', 'ws_keeper_customer_record', 'ws_keeper_shown_of', 'ws_keeper_shown_record', 'ws_keeper_fields_not_given', 'ws_keeper_visitor_part', 'ws_outside_words_tool', 'ws_keeper_design_change', 'ws_keeper_words_change', 'ws_change_types') as $name) {
			pg_assert_true(function_exists($name) || in_array($name, array('ws_keeper_design_change', 'ws_keeper_words_change'), true), $name);
		}
	}

	\PgKeeperShownTest\S::$open = $open;
	\PgKeeperShownTest\S::$page = $page;
	\PgKeeperShownTest\S::$log = null;
	\PgKeeperShownTest\S::$own = '';
}

// The site is asked, not a rule of the keeper's own.
function test_site_keeper_shown_asks_the_site_who_finds_it()
{
	site_keeper_shown_test_on(true);
	pg_assert_same(array(1 => 'Title', 2 => 'body'), \PgKeeperShownTest\ws_keeper_shown_fields(8));
	pg_assert_same(null, \PgKeeperShownTest\ws_keeper_shown_fields(9), 'no such record');
	site_keeper_shown_test_on(false);
	pg_assert_same(null, \PgKeeperShownTest\ws_keeper_shown_fields(8), 'not live, or for members');
	site_keeper_shown_test_on(true, false);
	pg_assert_same(null, \PgKeeperShownTest\ws_keeper_shown_fields(8), 'no page of its own');
}

// The same record by both tools, found by everybody and not.
function test_site_keeper_shown_both_tools_ask_it()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
	$body = str_repeat('Tea. ', 200) . '0532 123 45 67';
	$record = array('tag' => '<#form:8>', 'name' => 'Tea', 'status' => 'Complete', 'fields' => array('complete' => true, 'answers' => array('body' => $body, 'remark' => 'Slow')));
	$values = array(array('field_id' => 2, 'name' => 'body', 'value' => $body), array('field_id' => 3, 'name' => 'remark', 'value' => 'Slow'), array('field_id' => 7, 'name' => 'source', 'value' => 'x'));
	$one = array('kind' => 'form_submissions', 'read' => array('id' => 8, 'form_id' => 2, 'values' => $values));
	$read = array('type' => 'form', 'id' => 8);
	$module = array('kind' => 'form_submissions', 'id' => 8);

	site_keeper_shown_test_on(true);
	$told = \PgKeeperShownTest\ws_keeper_answer_of('read_record', $read, $record);
	pg_assert_same(array('complete' => true, 'answers' => array('body' => $body)), $told['fields']);
	pg_assert_contains('never a request', $told['visitors']);
	pg_assert_same(array($values[0]), \PgKeeperShownTest\ws_keeper_answer_of('read_module', $module, $one)['read']['values']);

	site_keeper_shown_test_on(false);
	pg_assert_same(array('complete' => true), \PgKeeperShownTest\ws_keeper_answer_of('read_record', $read, $record)['fields']);
	$told = \PgKeeperShownTest\ws_keeper_answer_of('read_module', $module, $one)['read']['values'];
	pg_assert_same(array('body', 'source'), array_column($told, 'name'));
	pg_assert_same(601, mb_strlen($told[0]['value']), 'cut as a visitor\'s text');
}

// The draft its own duty wrote is on no page yet: it is read whole before it is
// put on the site, and by no other duty.
function test_site_keeper_shown_its_own_draft_comes_whole()
{
	$record = array('tag' => '<#form:8>', 'name' => 'Tea', 'fields' => array('complete' => false, 'answers' => array('body' => 'A long text', 'remark' => 'Mine')));
	site_keeper_shown_test_on(false);
	\PgKeeperShownTest\S::$own = 'd_posts';

	$told = \PgKeeperShownTest\ws_keeper_answer_of('read_record', array('type' => 'form', 'id' => 8), $record, 'd_posts');
	pg_assert_same($record['fields'], $told['fields']);
	pg_assert_same(array('complete' => false), \PgKeeperShownTest\ws_keeper_answer_of('read_record', array('type' => 'form', 'id' => 8), $record, 'd_other')['fields']);
	pg_assert_same(array(), \PgKeeperShownTest\ws_keeper_change_not_given('form', 'update', 8, array('answers' => array('remark' => 'x')), false, 'd_posts'));
	pg_assert_same(array('remark'), \PgKeeperShownTest\ws_keeper_change_not_given('form', 'update', 8, array('answers' => array('remark' => 'x')), false, 'd_other'));

	// The second check is shown the draft of the job's own duty.
	$change = array('record_type' => 'form', 'action' => 'update', 'record_id' => 8, 'fields' => json_encode(array(array('name' => 'answers', 'from' => array('remark' => 'Mine'), 'to' => array('remark' => 'Shorter')))));
	pg_assert_same(array(), \PgKeeperShownTest\ws_keeper_second_hidden($change, 'd_posts'));
	pg_assert_same(array('answers'), \PgKeeperShownTest\ws_keeper_second_hidden($change, 'd_other'));

	foreach (array('ws_keeper_held_why', 'ws_keeper_second_start') as $function) {
		pg_assert_contains("(string) (\$job['node_id'] ?? '')", pg_test_function_source($function), $function);
	}

	// The job says which duty asks.
	pg_assert_contains("(string) (\$job['node_id'] ?? ''));", pg_test_function_source('ws_keeper_answer'));
	pg_assert_contains("false, (string) (\$job['node_id'] ?? ''))", pg_test_function_source('ws_keeper_unread_refused'));
	pg_assert_contains("ws_keeper_form_fields(\$body, \$duty)", pg_test_function_source('ws_keeper_outside_least'));
}

// A refused name is answered alike, with the names the run may set, and the
// log says which.
function test_site_keeper_shown_refuses_a_change_of_what_it_was_not_given()
{
	$ask = function ($answers) {
		return \PgKeeperShownTest\ws_keeper_unread_refused(array('id' => 1), array(), 'propose_change', array('type' => 'form', 'action' => 'update', 'id' => 8, 'fields' => array('answers' => $answers)));
	};

	site_keeper_shown_test_on(true);
	pg_assert_same('', $ask(array('body' => 'New')));
	$can = 'Refused: there is no field named "%s" that you can set here. Those you can set are: Title, body. Use one of them, leave it out, or hand the matter over.';
	pg_assert_same(sprintf($can, 'remark'), $ask(array('body' => 'New', 'remark' => 'Fresh')));
	pg_assert_same(array('about' => 'field', 'what' => 'remark'), \PgKeeperShownTest\S::$log);

	// On the form and not given, on no form, in another letter case, a file's.
	foreach (array('remark', 'reach', 'nothing_like_it', 'form.remark', 'BODY', 'Remark', 'cover', '7') as $name) {
		pg_assert_same(sprintf($can, $name), $ask(array($name => 'x')), $name);
		pg_assert_same(sprintf($can, $name), $ask(json_encode(array($name => 'x', 'body' => 'New'))), $name);
	}

	foreach (array('no object', '', '["body"]', array(), '{}', null) as $answers) {
		pg_assert_contains('answers is no JSON object that names a field. A form\'s answers go together in field answers, with value', $ask($answers), json_encode($answers));
	}

	site_keeper_shown_test_on(false);

	foreach (array('body', 'remark', 'nothing_like_it') as $name) {
		pg_assert_same('Refused: there is no field named "' . $name . '" that you can set here. You can set none of its answers: leave it out, or hand the matter over.', $ask(array($name => 'x')));
	}
}

// The same where files are sent, in a chain's step, of a record not opened
// and where the field is not under answers; every other change is not asked.
function test_site_keeper_shown_a_refused_name_is_answered_alike_by_each_way()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php');
	$head = array('type' => 'form', 'action' => 'update', 'id' => 8);
	$say = function ($args) {
		return \PgKeeperShownTest\ws_keeper_unread_refused(array('id' => 1), array(), 'propose_change', $args);
	};
	$ways = array(
		'answers'      => function ($name) use ($head) { return $head + array('fields' => array('answers' => array($name => 'x'))); },
		'files'        => function ($name) use ($head) { return $head + array('fields' => array('files' => array($name => 'a.png'))); },
		'a field'      => function ($name) use ($head) { return $head + array('fields' => array($name => 'x')); },
		'a step'       => function ($name) use ($head) { return array('chain' => array($head + array('fields' => array('complete' => 1)), $head + array('fields' => array('answers' => array($name => 'x'))))); },
		'not opened'   => function ($name) use ($head) { return array('id' => 9) + $head + array('fields' => array('answers' => array($name => 'x'))); },
		'two of them'  => function ($name) use ($head) { return $head + array('fields' => array('answers' => array($name => 'x', $name . '_2' => 'y'))); },
	);

	foreach (array(true, false) as $open) {
		site_keeper_shown_test_on($open);

		foreach ($ways as $way => $args) {
			$hidden = $say($args('remark'));
			pg_assert_contains('"remark"', $hidden, $way);
			pg_assert_same($hidden, str_replace('made_up', 'remark', $say($args('made_up'))), $way);
			pg_assert_same(false, strpos($hidden, 'not given to you'), $way);
			pg_assert_same(false, strpos($hidden, 'reach'), 'no other field is named: ' . $way);
		}
	}

	site_keeper_shown_test_on(true);
	pg_assert_contains('Open the record with read_record', $say($ways['not opened']('remark')));
	pg_assert_contains('the change names no field', $say($head + array('fields' => array('' => ''))));
	pg_assert_same(array(), ws_keeper_field_refused(array('type' => 'form', 'action' => 'create', 'id' => 0, 'fields' => array('answers' => array('x' => 'y'))), array()));
	pg_assert_same(array(), ws_keeper_field_refused(array('type' => 'contact', 'action' => 'update', 'id' => 5, 'fields' => array('phone' => '1')), array()));
}

// Of the fields given, those the part takes; a long list is cut and counted.
function test_site_keeper_shown_the_names_a_run_may_set()
{
	$rows = array_merge(site_keeper_shown_test_rows(), array(array('id' => 8, 'name' => 'agree', 'type' => 'check box', 'options' => array('yes'))));
	$shown = array(1 => 'Title', 2 => 'body', 6 => 'cover', 8 => 'agree');
	pg_assert_same(array('Title', 'body'), ws_keeper_settable_of($rows, $shown, 'answers'));
	pg_assert_same(array('cover'), ws_keeper_settable_of($rows, $shown, 'files'));
	pg_assert_same(array(), ws_keeper_settable_of($rows, null, 'answers'));

	if (!class_exists('PgKeeperShownLong\S', false)) {
		eval('namespace PgKeeperShownLong; class S {} function ws_keeper_settable() { return array_map(function ($n) { return "f" . $n; }, range(1, 33)); } ' . pg_test_function_source('ws_keeper_field_refused'));
	}

	$said = \PgKeeperShownLong\ws_keeper_field_refused(array('type' => 'form', 'action' => 'update', 'id' => 8, 'fields' => array('answers' => array('x' => 'y'))), array('form:8'))['said'];
	pg_assert_contains('f29, f30 and 3 more. Use one', $said);
}

// An article comes whole: longer than a visitor's text is cut at, with what
// would be covered elsewhere, byte for byte.
function test_site_keeper_shown_an_article_comes_whole()
{
	$body = str_repeat('Şeker ve çay. ', 80) . 'Call 0532 123 45 67 or write to shop@made-up.com.';
	$record = array('tag' => '<#form:8>', 'name' => 'Tea', 'about' => 'Jo Doe', 'status' => 'Complete', 'last_changed' => 'by Jo Doe',
		'fields' => array('complete' => true, 'answers' => array('Title' => 'Tea', 'body' => $body, 'remark' => 'Slow writer'), 'files' => array('cover' => array('id' => 3, 'name' => 'tea.jpg'), 'cv' => array('id' => 4, 'name' => 'cv.pdf'))));
	$told = ws_keeper_shown_record($record, array(1 => 'Title', 2 => 'body', 6 => 'cover'));

	pg_assert_same(array('tag', 'name', 'status', 'fields'), array_keys($told));
	pg_assert_same(array('Title' => 'Tea', 'body' => $body), $told['fields']['answers']);
	pg_assert_same(array('cover'), array_keys($told['fields']['files']));

	$whole = array(1 => array('office_use_only' => 0, 'contact_field' => '', 'whole' => 1));
	$one = array('kind' => 'form_submissions', 'read' => array('id' => 8, 'form_id' => 2, 'values' => array(array('field_id' => 1, 'name' => 'body', 'value' => $body), array('field_id' => 3, 'name' => 'remark', 'value' => 'Slow writer'))));
	pg_assert_same(array($one['read']['values'][0]), ws_keeper_visitor_part($one, 'form_submissions', $whole)['read']['values'], 'by read_module and by a route');
	pg_assert_contains("+ array('visitors' => ", pg_test_function_source('ws_keeper_answer_of'), 'and is still said to be a visitor\'s perhaps');
	pg_assert_true(ws_outside_words_tool('read_record', array('type' => 'form')), 'the run counts as one that read words from outside');
}

function test_site_keeper_shown_a_field_not_given_is_not_changed()
{
	$types = ws_change_types();
	$not = function ($type, $fields, $shown = null) use ($types) {
		return ws_keeper_fields_not_given($type, $fields, $shown, $types);
	};

	pg_assert_same(array('staff_note'), $not('order', array('status' => 'complete', 'notes' => 'x', 'staff_note' => 'Fresh words')));
	pg_assert_same(array('phone', 'last_name'), $not('contact', array('phone' => '1', 'opt_in' => 1, 'last_name' => 'Doe')));
	pg_assert_same(array('email', 'role'), $not('user', array('email' => 'a@b.co', 'role' => 3)), 'an account');
	pg_assert_same(array(), $not('order', array('cancellation_reason' => 'Gone', 'restock' => 1)), 'taken by the action, kept nowhere');

	foreach (array_keys((array) $types['order']['money']) as $name) {
		$field = ws_change_field($types['order'], $name);
		pg_assert_same(((string) ($field[3] ?? '') === '') ? array() : array($name), $not('order', array($name => 100)), 'of a refund: ' . $name);
	}

	pg_assert_same(array(), $not('product', array('title' => 'Tea')), 'the site\'s own');
	pg_assert_same(array(), $not('form', array('answers' => array('title' => 'Tea', 'body' => 'x')), array(1 => 'Title', 2 => 'body')));
	pg_assert_same(array('remark'), $not('form', array('answers' => '{"body":"x","remark":"y"}'), array(1 => 'Title', 2 => 'body')), 'the one the page does not show');
	pg_assert_same(array('body'), $not('form', array('answers' => array('body' => 'x'))), 'a record nobody finds');
	pg_assert_same(array('answers'), $not('form', array('answers' => 'no list')), 'what cannot be read');
	pg_assert_same(array(), $not('form', array('complete' => 1)));
}

// Before any other question of the proof, and for a new record not at all.
function test_site_keeper_shown_is_asked_of_every_change()
{
	$source = pg_test_function_source('ws_keeper_unread_refused');
	pg_assert_true(strpos($source, 'ws_keeper_change_not_given(') < strpos($source, 'ws_keeper_change_unread('));
	pg_assert_same(array(), ws_keeper_change_not_given('contact', 'create', 0, array('phone' => '1')), 'a new record replaces nobody\'s words');
	pg_assert_same(array('phone'), ws_keeper_change_not_given('contact', 'create', 0, array('phone' => '1'), true), 'but the second check is not shown them');
	pg_assert_contains('is not given to you', $source);
}

// The second check is not shown a customer's data and does not say yes to it.
function test_site_keeper_shown_the_second_check_says_no_yes_to_what_it_cannot_see()
{
	$change = function ($type, $fields, $action = 'update') {
		$list = array();

		foreach ($fields as $name => $to) {
			$list[] = array('name' => $name, 'from' => 'Before', 'to' => $to);
		}

		return array('id' => 9, 'record_type' => $type, 'action' => $action, 'record_id' => 5, 'fields' => json_encode($list));
	};
	$types = ws_change_types();
	$told = ws_keeper_second_change($change('contact', array('phone' => '0532', 'country' => 'TR')), $types);

	pg_assert_same(array('kind' => $types['contact']['fields']['phone'][0], 'changed' => true), $told['fields']['phone']);
	pg_assert_same('TR', $told['fields']['country']['after']);
	pg_assert_same(array('phone'), ws_keeper_second_hidden($change('contact', array('phone' => '0532', 'country' => 'TR'))));
	pg_assert_same(array(), ws_keeper_second_hidden($change('order', array('cancellation_reason' => 'Gone'))));
	pg_assert_same(array(), ws_keeper_second_hidden($change('page', array('title' => 'Tea'))));

	$source = pg_test_function_source('ws_keeper_held_why');
	pg_assert_true(strpos($source, "return 'unseen';") < strpos($source, "\$config['second_seen']"), 'before a verdict is looked at');
	pg_assert_true(ws_keeper_why_said('unseen') !== '');
}

// A change of a form record keeps every answer, before and after: only what
// differs is asked about and shown.
function test_site_keeper_shown_an_answer_beside_the_changed_one_is_no_change()
{
	$from = array('title' => 'Tea', 'summary' => 'Old', 'remark' => 'Slow writer');
	$change = array('id' => 9, 'record_type' => 'form', 'action' => 'update', 'record_id' => 8,
		'fields' => json_encode(array(array('name' => 'answers', 'from' => $from, 'to' => array('summary' => 'New') + $from), array('name' => 'complete', 'from' => 1, 'to' => 1))));

	pg_assert_same(array('summary' => 'New'), ws_keeper_second_fields($change)['answers']['to']);
	pg_assert_same(array('summary' => 'Old'), ws_keeper_second_fields($change)['answers']['from']);
	pg_assert_same(array('body' => 'x'), ws_keeper_second_fields(array('fields' => json_encode(array(array('name' => 'answers', 'from' => null, 'to' => array('body' => 'x'))))))['answers']['to'], 'nothing before');

	foreach (array('ws_keeper_second_hidden', 'ws_keeper_second_change') as $function) {
		pg_assert_contains('ws_keeper_second_fields($change)', pg_test_function_source($function), $function);
		pg_assert_false(strpos(pg_test_function_source($function), "json_decode((string) \$change['fields']"), $function . ' reads them there alone');
	}
}

// A change of a translation keeps the whole set of the record's texts by id: the
// check is shown the ones that change, and none of a field the run is not given.
function test_site_keeper_shown_the_second_check_reads_the_changed_texts_alone()
{
	$change = function ($to) {
		$from = array(11 => 'Tee', 12 => '', 15 => 'Langsamer Zahler');

		return array('id' => 9, 'record_type' => 'record_translation', 'action' => 'update', 'record_id' => 8,
			'fields' => json_encode(array(array('name' => 'de', 'from' => $from, 'to' => $to + $from))));
	};

	site_keeper_shown_test_on(true);
	pg_assert_same(array(12 => 'Guter Tee'), ws_keeper_second_fields($change(array(12 => 'Guter Tee')))['de']['to']);
	pg_assert_same(array(12 => ''), ws_keeper_second_fields($change(array(12 => 'Guter Tee')))['de']['from']);
	pg_assert_same(array(), \PgKeeperShownTest\ws_keeper_second_hidden($change(array(12 => 'Guter Tee'))));
	pg_assert_same(array('de'), \PgKeeperShownTest\ws_keeper_second_hidden($change(array(15 => 'Zahlt nie'))), 'a text of a field the page does not show');

	$list = array('fields' => json_encode(array(array('name' => 'ids', 'from' => array(3, 4), 'to' => array(3, 5)), array('name' => 'answers', 'from' => array('a' => 'x'), 'to' => array()))));
	pg_assert_same(array(3, 5), ws_keeper_second_fields($list)['ids']['to'], 'a list is whole');
	pg_assert_same(array('a' => 'x'), ws_keeper_second_fields($list)['answers']['from'], 'and so is what is emptied');

	$prices = function ($to) {
		$field = ws_keeper_second_fields(array('fields' => json_encode(array(array('name' => 'market_prices', 'from' => array(3 => 1000, 4 => 2000), 'to' => $to)))))['market_prices'];

		return array($field['from'], $field['to']);
	};
	pg_assert_same(array(array(3 => 1000), array(3 => null)), $prices(array(4 => 2000)), 'a part taken away is said');
	pg_assert_same(array(array(3 => 1000, 4 => 2000), array(4 => 2100, 3 => null)), $prices(array(4 => 2100)), 'beside one that changed');
	pg_assert_same(array(array(3 => 1000, 4 => 2000), array(3 => null, 4 => null)), $prices(array()), 'and all of them');

	$gone = array('id' => 9, 'record_type' => 'record_translation', 'action' => 'update', 'record_id' => 8,
		'fields' => json_encode(array(array('name' => 'de', 'from' => array(11 => 'Tee', 15 => 'Langsamer Zahler'), 'to' => array(11 => 'Tee')))));
	pg_assert_same(array('de'), \PgKeeperShownTest\ws_keeper_second_hidden($gone), 'a text that is not given, taken away');
}

// Every kind whose value has parts, laid as a change of it is stored: each part
// that differs is shown, one taken away with null, and none that stays.
function test_site_keeper_shown_the_second_check_reads_every_kind_with_parts()
{
	foreach (array('product_reach', 'product_reach_fields', 'change_picture', 'assist_translation', 'assist_page_text') as $file) {
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php');
	}

	$pair = function ($kind) {
		return function ($from, $to) use ($kind) {
			return ws_pf_pair(array($kind), $from, $to);
		};
	};
	$file = function ($id) {
		return array('id' => $id, 'name' => 'f' . $id . '.pdf');
	};
	$kinds = array(
		'answers'       => array(array('Title' => 'Tee', 'body' => 'x', 'note' => 'y'), array('body' => 'z', 'note' => ''), 'array_merge'),
		'texts'         => array(array(11 => 'Tee', 12 => 'Kaffee', 13 => 'Milch'), array(12 => 'Mokka', 13 => ''), function ($from, $to) {
			return ws_assist_tr_merge($from, $to)['to'];
		}),
		'words'         => array(array('n1:text' => 'Tea', 'n2:text' => 'Milk'), array('n2:text' => 'Oat'), 'ws_assist_pt_pair'),
		'market_prices' => array(array(3 => 1000, 4 => 2000, 5 => 3000), array(3 => null, 4 => 2100), 'ws_pr_prices_merge'),
		'stock_places'  => array(array(1 => 5, 2 => 7), array(2 => 0), $pair('stock_places')),
		'shelves'       => array(array(1 => 'A1', 2 => 'B2'), array(2 => ''), $pair('shelves')),
		'image_alts'    => array(array('a.jpg' => 'A cup', 'b.jpg' => 'A pot'), array('b.jpg' => ''), $pair('image_alts')),
		'record_files'  => array(array('cover' => $file(4), 'more' => $file(5)), array('more' => $file(6)), $pair('record_files')),
	);
	$gone = array();

	foreach ($kinds as $kind => $of) {
		$laid = $of[2]($of[0], $of[1]);
		$whole = isset($laid['from'], $laid['to']) ? $laid : array('from' => $of[0], 'to' => $laid);
		$row = array('fields' => json_encode(array(array('name' => 'x', 'from' => $whole['from'], 'to' => $whole['to']))));
		$shown = ws_keeper_second_fields($row)['x'];
		$changed = array_keys($of[1]);
		$told = array_keys($shown['to']);
		sort($changed);
		sort($told);
		pg_assert_same($changed, $told, $kind);

		foreach ($changed as $part) {
			pg_assert_same($of[0][$part], $shown['from'][$part], $kind . ' before');

			if ($shown['to'][$part] === null) {
				$gone[] = $kind . ' ' . $part;
			}
		}
	}

	pg_assert_same(array('market_prices 3'), $gone);
}

// The texts a translation is written by come for the fields the page draws,
// so that a post can be written in the site's second language.
function test_site_keeper_shown_the_texts_a_translation_is_written_by()
{
	pg_assert_same(array(11, 12, 13, 14), ws_keeper_shown_texts_of(site_keeper_shown_test_uses(), 8, array(1 => 'Title', 2 => 'body')));

	$texts = array_map(function ($id) {
		return array('id' => $id, 'text' => 'Text ' . $id);
	}, array(11, 12, 13, 14, 15, 16));
	$record = array('tag' => '<#form:8>', 'name' => 'Tea', 'fields' => array('complete' => true, 'answers' => array('body' => 'x', 'remark' => 'Slow')),
		'translations' => array('source_language' => 'en', 'texts' => $texts, 'missing' => array('tr' => array(12, 15), 'de' => array(16)), 'note' => 'Write'));
	$read = array('type' => 'form', 'id' => 8);

	site_keeper_shown_test_on(true);
	$told = \PgKeeperShownTest\ws_keeper_answer_of('read_record', $read, $record);
	pg_assert_same(array(11, 12, 13, 14), array_column($told['translations']['texts'], 'id'), 'not the remark for the office');
	pg_assert_same(array('tr' => array(12), 'de' => array()), $told['translations']['missing']);
	pg_assert_same(array('en', 'Write'), array($told['translations']['source_language'], $told['translations']['note']));

	unset($record['translations']);
	pg_assert_same(false, isset(\PgKeeperShownTest\ws_keeper_answer_of('read_record', $read, $record)['translations']), 'none where the job may not translate');
	site_keeper_shown_test_on(false);
	pg_assert_same(false, isset(\PgKeeperShownTest\ws_keeper_answer_of('read_record', $read, $record + array('translations' => array('texts' => $texts)))['translations']), 'nor of a record nobody finds');
}

// What it is not given it cannot write a translation of either.
function test_site_keeper_shown_refuses_a_translation_of_a_text_it_was_not_given()
{
	$ask = function ($texts) {
		return \PgKeeperShownTest\ws_keeper_unread_refused(array('id' => 1), array(), 'propose_change', array('type' => 'record_translation', 'action' => 'update', 'id' => 8, 'fields' => array('tr' => $texts)));
	};

	site_keeper_shown_test_on(true);
	pg_assert_same('', $ask(array(11 => 'Çay', 13 => 'İki')));
	pg_assert_contains('"text 15" is not given to you', $ask(array(11 => 'Çay', 15 => 'Yavaş')));
	pg_assert_contains('"text 15" is not given to you', $ask(json_encode(array(15 => 'Yavaş'))));
	site_keeper_shown_test_on(false);
	pg_assert_contains('"text 11" is not given to you', $ask(array(11 => 'Çay')), 'a record nobody finds');
}
