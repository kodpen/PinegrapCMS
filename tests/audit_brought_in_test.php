<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The audit trail's lines of texts an import or a supplier's feed brought in:
 * how they are marked, that they are no hand of the site, and that each
 * writer leaves one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/audit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_whose_words.php');

function test_audit_brought_in_mark_is_first()
{
	pg_assert_same('{"brought_in":1}', pg_audit_brought_json(null), 'a record made, with nothing told of it');
	pg_assert_same('{"brought_in":1}', pg_audit_brought_json('{}'));
	pg_assert_same(array('brought_in' => 1, 'title' => 'Lamp'), json_decode(pg_audit_brought_json('{"title":"Lamp"}'), true));
	pg_assert_same(array('brought_in' => 1, 'truncated' => true, 'fields' => array('title')), json_decode(pg_audit_brought_json(pg_audit_json(array('title' => str_repeat('a', 70000)))), true), 'too large to keep');

	pg_assert_same(false, pg_audit_as_brought(), 'off until asked');
	pg_assert_same(false, pg_audit_as_brought(true));
	pg_assert_same(true, pg_audit_as_brought(false), 'answers the state before');
	pg_assert_same(false, pg_audit_as_brought());
}

function test_audit_brought_in_figures_alone_bring_no_words()
{
	$none = '/' . WS_KEEPER_WORDS_NONE . '/';

	pg_assert_same(1, preg_match($none, pg_audit_brought_json('{"price":"1200","enabled":"1"}')), 'a price list');
	pg_assert_same(0, preg_match($none, pg_audit_brought_json('{"price":"1200","title":"Lamp"}')));
}

function test_audit_brought_in_is_no_hand_of_the_site()
{
	foreach (array('panel', 'job', 'site') as $source) {
		pg_assert_same(false, ws_keeper_words_hand('product', 0, array('source' => $source, 'user_id' => 0, 'after_json' => '{"brought_in":1,"title":"Lamp"}')), $source);
	}

	pg_assert_same(true, ws_keeper_words_hand('product', 0, array('source' => 'job', 'user_id' => 0, 'after_json' => '{"title":"Lamp"}')), 'the software\'s own job');
	pg_assert_same(true, ws_keeper_words_hand('product', 0, array('source' => 'job', 'user_id' => 0, 'after_json' => '{"title":"{\"brought_in\":1}"}')), 'only as the first key');
}

function test_audit_brought_in_line_marks_its_texts()
{
	$line = function ($kind, $action, $after) {
		return ws_keeper_words_line($kind, array('id' => 1, 'created_at' => 5, 'action' => $action, 'after_json' => $after), false);
	};
	$row = array('name' => 'LAMP-1', 'title' => 'Lamp', 'full_description' => 'A lamp', 'price' => '1200');
	$marks = function ($events) use ($row) {
		return ws_keeper_words_marked('product', $events, $row);
	};

	pg_assert_same(array('*'), $line('product', 'create', '{"brought_in":1}')['fields'], 'all it held');
	pg_assert_same(array('*'), $line('page', 'create', '{"brought_in":1}')['fields']);
	pg_assert_same(array('title'), $line('product', 'update', '{"brought_in":1,"title":"Lamp","price":"1200"}')['fields'], 'only the text that changed');
	pg_assert_same(array(), $line('product', 'update', '{"brought_in":1,"price":"1200"}')['fields']);
	pg_assert_same(array('options'), $line('product_attribute', 'update', '{"brought_in":1,"options":["Red"]}')['fields']);

	$made = $line('product', 'create', '{"brought_in":1}');
	$edit = function ($fields) {
		return array('at' => 6, 'rank' => 1, 'id' => 2, 'own' => true, 'fields' => $fields);
	};
	pg_assert_same(array('name', 'title', 'full_description'), $marks(array($made)));
	pg_assert_same(array('full_description'), $marks(array($made, $edit(array('title')))), 'the other text waits for its own edit');
	pg_assert_same(array(), $marks(array($made, $edit(array('title', 'full_description')))), 'staff wrote both anew');
}

// Every writer that brings texts in, and how often it leaves the line.
function test_audit_brought_in_every_writer_leaves_a_line()
{
	$writers = array(
		'import_products.php'                   => array("pg_audit_brought_record('create', 'products'" => 1, "pg_audit_brought_record('update', 'products'" => 1, 'pg_audit_record(' => 0),
		'import_design.php'                     => array("pg_audit_brought('page'" => 1, "pg_audit_brought('files'" => 1),
		'import_zip.php'                        => array("pg_audit_brought('page'" => 1, "pg_audit_brought('files'" => 1),
		'includes/designer_import.php'          => array("pg_audit_brought('page'" => 1, "pg_audit_brought('files'" => 1, "pg_audit_brought('folder'" => 1),
		'includes/import/write_product.php'     => array("pg_audit_brought('products'" => 2, "pg_audit_brought('product_groups'" => 2, "pg_audit_brought('product_attributes'" => 1),
		'includes/import/write_redirect.php'    => array("pg_audit_brought('short_links'" => 1),
		'includes/fn/short_link_redirects.php'  => array("pg_audit_brought('short_links'" => 1, "pg_audit('update', 'short_link'" => 1),
		'includes/fn/supplier_feed_drafts.php'  => array("pg_audit_brought('products'" => 2, "pg_audit_brought('product_groups'" => 1, 'pg_audit_as_brought(true)' => 1),
	);

	foreach ($writers as $file => $calls) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		foreach ($calls as $call => $times) {
			pg_assert_same($times, substr_count($source, $call), $file . ': ' . $call);
		}

		pg_assert_same(substr_count($source, 'pg_audit_as_brought(true)'), substr_count($source, 'pg_audit_as_brought($was)'), $file . ': switched back');
	}
}
