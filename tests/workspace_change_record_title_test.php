<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the words a proposed change's card uses for what it is about
 * (includes/workspace/change_record_title.php): a submission's title, form
 * and answers, an attribute's title, and a word for every stored value.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_card.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs a script over a site with a Blog form, one post in it and a product
 * attribute.
 *
 * @param string $script PHP that gives $out
 * @return array|null null without SQLite or a second PHP
 */
function _workspace_change_record_title_run($script)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$own = '';

	foreach (array('ws_change_chain_meta', 'ws_change_chain_entries', 'ws_change_chain_state', 'ws_change_chain_later_rest', 'ws_change_chain_steps', 'ws_changes_map', 'ws_change_field', 'ws_change_field_held', 'ws_change_record_name', 'ws_change_name_text', 'ws_change_bool_words', 'ws_ai_agenda_form_page', 'ws_ai_agenda_form_name', 'ws_form_ref_name', 'ws_ai_new_called', 'pg_product_attribute_title', 'ws_change_plain_text', 'ws_change_blocks_apart', 'ws_assist_diff_lines', 'ws_assist_diff_untag', 'ws_change_is_item', 'ws_change_moves', 'ws_change_name_value', 'ws_change_bin_of', 'ws_contact_value_called') as $name) {
		$own .= pg_test_function_source($name) . "\n";
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
	$own .= pg_test_function_source('ws_change_job_pictures') . "\n" . pg_test_function_source('ws_change_card_sees') . "\n" . pg_test_function_source('ws_change_card_warning') . "\n";

	foreach (array('change_record_title.php', 'change_difference.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		preg_match_all('/^(?:const \w+ = |define\().*;$/m', $source, $constants);
		$own .= implode("\n", $constants[0]) . "\n" . (string) preg_replace("/require_once\([^;]*\);/", '', substr($source, (int) strpos($source, '/**', 10)));
	}

	$own .= pg_test_function_source('ws_answer_fields_optioned') . "\n" . pg_test_function_source('ws_answer_is_several') . "\n" . pg_test_function_source('ws_answer_lines') . "\n";

	preg_match_all('/(?<!function )\b((?:ws|pg|api)_[a-z0-9_]+)\(/', $own, $called);
	$own = (string) preg_replace("/require_once\(PG_FUNCTIONS_DIR[^;]*\);/", '', $own);

	return pg_test_php_run('$own = ' . var_export($own, true) . '; $called = ' . var_export(array_values(array_unique($called[1])), true) . ";\n" . <<<'PHP'
error_reporting(E_ERROR | E_PARSE);
require($pg_dir . '/../tests/helpers/sqlite.php');
define('PG_FUNCTIONS_DIR', $pg_dir);
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('WS_TIER_IRREVERSIBLE', 3);
$pdo = pg_test_sqlite();
foreach (array(
	"CREATE TABLE page (page_id INT, page_folder INT, page_name TEXT)",
	"CREATE TABLE custom_form_pages (page_id INT, form_name TEXT)",
	"CREATE TABLE form_fields (id INT, page_id INT, name TEXT, label TEXT, rss_field TEXT, office_use_only INT, sort_order INT, type TEXT DEFAULT '', contact_field TEXT DEFAULT '', wysiwyg INT DEFAULT 0, multiple INT DEFAULT 0)",
	"CREATE TABLE forms (id INT, page_id INT, reference_code TEXT)",
	"CREATE TABLE product_attributes (id INT, name TEXT, label TEXT)",
	"CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, request_id INT DEFAULT 0, channel_id INT DEFAULT 11, message_id INT DEFAULT 61, requested_by INT DEFAULT 5, record_type TEXT, action TEXT, record_id INT, fields TEXT, reason TEXT DEFAULT '', snapshot TEXT, status TEXT DEFAULT 'pending', error TEXT DEFAULT '', decided_by INT DEFAULT 0, decided_at INT DEFAULT 0, decision_message_id INT DEFAULT 0, created_at INT DEFAULT 0, task_id INT DEFAULT 0, assist_job_id INT DEFAULT 0, chain_id INT DEFAULT 0, chain_position INT DEFAULT 0)",
	"INSERT INTO page VALUES (7, 1, 'blog-form'), (8, 1, 'ask-us')",
	"INSERT INTO custom_form_pages VALUES (7, 'Blog'), (8, '')",
	"INSERT INTO form_fields (id, page_id, name, label, rss_field, office_use_only, sort_order) VALUES (1, 7, 'body', '<b>Post text</b>:', '', 0, 2), (2, 7, 'title', 'Heading:', 'title', 0, 1), (3, 7, 'cat', '', '', 0, 3), (4, 8, 'secret', 'Score', 'title', 1, 1)",
	"INSERT INTO forms VALUES (12, 7, 'QWERTY12')",
	"INSERT INTO product_attributes VALUES (3, 'tshirt-size', 'Size:'), (4, 'plain', '')",
) as $sql) { $pdo->exec($sql); }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function e($text) { return str_replace("'", "''", (string) $text); }
function h($text) { return (string) $text; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_form_page_sql() { return '1 = 1'; }
function pg_schema_has() { return true; }
function pg_row_own_name($name) { return $name; }
$sees = true;
function ws_changes_ready() { return true; }
function ws_change_sees() { return $GLOBALS['sees']; }
function ws_change_types()
{
	$form = array('label' => 'Form', 'right' => 'forms', 'tag' => 'form', 'names' => array('reference_code'), 'actions' => array('create', 'update', 'delete'), 'fields' => array(
		'form_id' => array('int', 0, 'Form', 'page_id'), 'complete' => array('bool', 0, 'Status', 'complete'), 'answers' => array('answers', 0, 'Answers', '__answers')));
	$booking = array('label' => 'Booking', 'right' => '', 'tag' => '', 'names' => array('name'), 'actions' => array('create', 'update', 'email'), 'fields' => array());
	return array('booking' => $booking, 'form' => $form, 'record_new' => array('label' => 'New record', 'fields' => array('form' => array('int', 0, 'Collection', 'page_id'), 'answers' => array('answers', 0, 'Answers', '__rn_answers'))) + $form);
}
function ws_change_new_cards($rows) { return array('rows' => $rows, 'named' => array()); }
function ws_ai_dk_card() { return array('rows' => array(), 'action' => '', 'note' => ''); }
function ws_ai_bk_card() { return array('rows' => array(), 'warning' => ''); }
function ws_change_show($type, $name, $value) { return is_bool($value) ? ws_change_bool_words($type, $name)[$value ? 0 : 1] : (string) $value; }
function ws_change_item_show($type, $item) { return ws_change_show($type, $item['name'], $item['to']); }
foreach (array('ws_agent_undo_kinds', 'ws_ai_cn_card_rows', 'ws_change_form_sender_rows', 'ws_people', 'ws_refs_resolve', 'ws_tokens') as $name) { eval('function ' . $name . '() { return array(); }'); }
foreach (array('ws_change_points_to', 'ws_ai_tw_warning', 'ws_ai_nk_message_warning', 'ws_ai_setting_renamed', 'ws_plain_text', 'ws_assist_up_change_label') as $name) { eval('function ' . $name . '() { return ""; }'); }
function ws_change_reader_name($viewer, $type, $id) { return ($type === 'booking') ? '#' . $id . ' · Massage' : ''; }
function ws_change_form_complete_warning($action) { return 'warned ' . $action; }
function ws_change_tags_told($viewer, $rows, $out) { return $out; }
function ws_change_cards_told($rows, $out) { return $out; }
function ws_change_gone_told($gone, $out) { return $out; }
function ws_change_binned_told($said, $out) { return $out; }
function ws_change_said_told_cards($viewer, $rows, $out) { return $out; }
function ws_after_look_told($user_id, $rows, $out) { return $out; }
foreach ($called as $name) { if (!function_exists($name) && !preg_match('/^function ' . $name . '\(/m', $own)) { eval('function ' . $name . '() { return null; }'); } }
eval($own);
function card($type, $action, $record_id, $fields)
{
	$GLOBALS['pdo']->exec('DELETE FROM ws_ai_changes');
	$GLOBALS['pdo']->exec("INSERT INTO ws_ai_changes (id, record_type, action, record_id, fields) VALUES (1, '" . $type . "', '" . $action . "', " . $record_id . ", '" . e(json_encode($fields)) . "')");
	$entry = ws_changes_map(array('id' => 5, 'role' => 0), array(61))[61][0];
	$rows = array();
	foreach ($entry['fields'] as $row) { $rows[] = array($row['label'], $row['from'], $row['to']); }
	return array('warning' => $entry['warning'], 'place' => $entry['type_label'], 'name' => $entry['record_label'], 'rows' => $rows);
}
function item($name, $from, $to) { return array('name' => $name, 'from' => $from, 'to' => $to); }
$out = array();
PHP
	. $script . "\necho json_encode(\$out);");
}

// A new post is called by its title, stands in its form and has a row an
// answer, in the form's order and under the form's labels.
function test_workspace_change_record_title_new_changed_and_deleted_posts()
{
	$run = _workspace_change_record_title_run(<<<'PHP'
$answers = array('body' => "<p>Two\n lines</p>", 'title' => 'Autumn news', 'cat' => '', 'lost' => 'x');
$out['new'] = card('form', 'create', 0, array(item('complete', null, false), item('answers', null, $answers)) + array(2 => item('form_id', null, 7)));
$out['job'] = card('record_new', 'create', 0, array(item('form', null, 7), item('answers', null, array('title' => 'By a job'))));
$out['changed'] = card('form', 'update', 12, array(item('complete', false, true), item('answers', array('title' => 'Old', 'body' => 'Same', 'cat' => 'News'), array('title' => 'New', 'body' => 'Same', 'cat' => ''))));
$out['gone'] = card('form', 'delete', 12, array(item('answers', array('title' => 'Old', 'body' => ''), null)));
$out['no title'] = card('form', 'create', 0, array(item('form_id', null, 8), item('answers', null, array('secret' => '9'))));
$GLOBALS['sees'] = false;
$out['unseen'] = card('form', 'create', 0, array(item('form_id', null, 7), item('answers', null, $answers)));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_false(isset($run['error']), json_encode($run));
	pg_assert_same('Blog', $run['new']['place']);
	pg_assert_same('Autumn news', $run['new']['name']);
	pg_assert_same(array('Status', '', 'Incomplete'), $run['new']['rows'][0]);
	pg_assert_same(array(array('Heading', '', 'Autumn news'), array('Post text', '', 'Two lines'), array('lost', '', 'x')), array_slice($run['new']['rows'], 1, 3));
	pg_assert_same(array('Blog', 'By a job'), array($run['job']['place'], $run['job']['name']), 'a record an assistant\'s job makes');

	pg_assert_same('Blog', $run['changed']['place']);
	pg_assert_same(array(array('Status', 'Incomplete', 'Complete'), array('Heading', 'Old', 'New'), array('cat', 'News', '(empty)')), $run['changed']['rows'], 'only what it changes, an emptied one too');

	pg_assert_same('Old', $run['gone']['name']);
	pg_assert_same(array('warned update', 'This deletes the record for good.'), array($run['changed']['warning'], $run['gone']['warning']), 'a deletion is not told as a status set back');
	pg_assert_same(array(array('Heading', 'Old', '')), $run['gone']['rows']);

	pg_assert_same('ask-us', $run['no title']['place'], 'a form without a name goes by its page');
	pg_assert_false(strpos($run['no title']['name'], '9') !== false, 'a staff field is no title');

	pg_assert_same(array('Form', '', array()), array($run['unseen']['place'], (string) $run['unseen']['name'], $run['unseen']['rows']), 'who may not open it reads neither its form nor its title');
}

// A record without a tag is named on the card, so whoever presses sees whose
// link is mailed again; to who may not open it, it is not.
function test_workspace_change_record_title_of_a_record_mailed_about()
{
	$run = _workspace_change_record_title_run(<<<'PHP'
$out['mailed'] = card('booking', 'email', 12, array())['name'];
$out['changed'] = card('booking', 'update', 12, array())['name'];
$GLOBALS['sees'] = false;
$out['unseen'] = card('booking', 'email', 12, array())['name'];
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('#12 · Massage', '#12 · Massage', ''), array($run['mailed'] ?? null, $run['changed'] ?? null, (string) ($run['unseen'] ?? '')), json_encode($run));
}

// A step of a chain is said as a card of its own: its title, form and rows,
// also on the record an earlier step makes.
function test_workspace_change_record_title_steps_of_a_chain()
{
	$run = _workspace_change_record_title_run(<<<'PHP'
$steps = array(
	array(21, 1, 'create', array(item('form_id', null, 7), item('answers', null, array('title' => 'Winter news'))), array()),
	array(22, 2, 'update', array(item('answers', null, array('body' => 'Snow')), item('complete', null, true)), array('on' => 1, 'after' => array(1))),
);
foreach ($steps as $step) {
	$pdo->exec("INSERT INTO ws_ai_changes (id, record_type, action, record_id, fields, snapshot, chain_id, chain_position) VALUES (" . $step[0] . ", 'form', '" . $step[2] . "', 0, '" . e(json_encode($step[3])) . "', '" . e(json_encode(array('chain' => $step[4]))) . "', 21, " . $step[1] . ')');
}
foreach (array(true, false) as $sees) {
	foreach (ws_changes_map(array('id' => 5, 'role' => 0), array(61))[61] as $entry) {
		$out[] = array($entry['type_label'], (string) $entry['record_label'], array_column($entry['fields'], 'label'), $entry['chain']['position'], $entry['can_apply']);
	}
}
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		array('Blog', 'Winter news', array('Form', 'Heading'), 1, false),
		array('Blog', 'Winter news', array('Post text', 'Status'), 2, false),
		array('Form', '', array(), 1, false),
		array('Form', '', array(), 2, false),
	), $run, json_encode($run));
}

// One naming function for a reader who may open the record, an attribute by
// its title, and a proposal called by what it would make.
function test_workspace_change_record_title_one_name()
{
	$run = _workspace_change_record_title_run(<<<'PHP'
$out['title'] = ws_change_card_name('form', array('page_id' => 7, 'reference_code' => 'QWERTY12', '__answers' => array('title' => ' Autumn  news ')));
$out['code'] = ws_change_card_name('form', array('page_id' => 7, 'reference_code' => 'QWERTY12', '__answers' => array('title' => '')));
$out['said'] = ws_ai_new_called(array('type' => 'form', 'fields' => array('form_id' => 7, 'answers' => array('title' => 'Autumn news'))));
$out['axes'] = array(ws_change_attribute_title(array('attribute_id' => 3)), ws_change_attribute_title(array('attribute' => 'tshirt-size')), ws_change_attribute_title(array('attribute_id' => 4)), ws_change_attribute_title(array('attribute' => 'Fabric')), ws_change_attribute_title(array('attribute_id' => 9)));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('Autumn news', $run['title'], json_encode($run));
	pg_assert_same('Blog QWERTY12', $run['code']);
	pg_assert_same('Form “Autumn news”', $run['said']);
	pg_assert_same(array('Size', 'Size', 'plain', 'Fabric', '#9'), $run['axes']);
}

// The person's own talk reads the answers by label; a decision for the whole
// channel names the record by its code, never by its title.
function test_workspace_change_record_title_decisions()
{
	$record = array('id' => 12, 'page_id' => 7, 'reference_code' => 'QWERTY12', '__answers' => array('title' => 'Old'), '__answer_kinds' => array('title' => array('id' => 1, 'type' => 'text box', 'label' => 'Heading:', 'staff' => false)));
	$fields = array(array('name' => 'answers', 'from' => array('title' => 'Old'), 'to' => array('title' => 'New')));
	$values = array('answers' => array('title' => 'New'));
	$own = ws_change_decision_text(ws_change_types(), 'form', 'update', $fields, $values, $record, 12, array('ok' => true), '', true, true)['body'];
	$all = ws_change_decision_text(ws_change_types(), 'form', 'update', $fields, $values, $record, 12, array('ok' => true))['body'];

	pg_assert_contains('Heading: New', $own);
	pg_assert_false(strpos($all, 'New') !== false);
	pg_assert_same(array('Heading' => 'a', 'other' => 'b', 'lost' => 'c'), ws_change_answers_by_label(array('title' => 'a', 'other' => 'b', 'lost' => 'c'), array('title' => array('label' => 'Heading:'), 'other' => array('label' => 'Heading'))), 'two fields of one label stay two');
}

// No stored word is shown as it is stored, whatever the kind.
function test_workspace_change_record_title_every_stored_word_has_its_own()
{
	$kinds = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_kinds_all.php') . ' enums 2>&1'), true);

	if (!is_array($kinds)) {
		pg_assert_true(false, 'the catalogue is read');

		return;
	}

	pg_assert_true(count($kinds) > 10, 'kinds with an enum');
	$raw = array();

	foreach ($kinds as $where => $words) {
		foreach ($words as $stored => $shown) {
			// An English word may stand for itself; a file format is its own name.
			if (((string) $stored === (string) $shown) && preg_match('/^[a-z0-9_]+$/', (string) $stored) && !in_array($where, array('file.format', 'channel_file.new'), true)) {
				$raw[] = $where . ': ' . $stored;
			}
		}
	}

	pg_assert_same(array(), $raw);
}
