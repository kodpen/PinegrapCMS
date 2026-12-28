<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the memory entries an "Ask an assistant" box offers a person
 * (ws_step_assist_memory_offered(), includes/workspace/flow_assist_box.php)
 * on an SQLite database: many entries the person may not read never push the
 * ones they may read out of the list.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/sqlite.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_workspace_flow_assist_memory_offer_reads_past_what_is_closed()
{
	if (!extension_loaded('pdo_sqlite')) {
		pg_test_skip('The pdo_sqlite extension is not loaded.');
	}

	eval('namespace PgTestMemoryOffer;
		class S { public static $pdo, $open = array(); }
		function function_exists($name) { return true; }
		function ws_memory_ready() { return true; }
		function ws_memory_shared_sql() { return "user_id = 0"; }
		function ws_memory_is_general($row) { return (int) $row["channel_id"] === 0; }
		function ws_memory_tags($tags) { return array_filter(explode(",", $tags)); }
		function ws_memory_can_read($viewer, $row) { return in_array((int) $row["channel_id"], S::$open, true); }
		function db_items($sql) { return S::$pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
		function db_values($sql) { return S::$pdo->query($sql)->fetchAll(\PDO::FETCH_COLUMN); }
		' . pg_test_function_source('ws_step_assist_memory_offered'));

	$pdo = \PgTestMemoryOffer\S::$pdo = pg_test_sqlite();
	$pdo->exec('CREATE TABLE ws_channel_memory (id INTEGER PRIMARY KEY, channel_id INT, user_id INT DEFAULT 0, title TEXT, tags TEXT DEFAULT \'\', expires_at INT DEFAULT 0, updated_at INT)');
	$add = $pdo->prepare('INSERT INTO ws_channel_memory (id, channel_id, user_id, title, expires_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)');

	// Channel 9 is closed to the person and busy; channel 5 is older.
	for ($id = 1; $id <= 12; $id++) {
		$add->execute(array($id, 9, 0, 'Closed ' . $id, 0, 1000 + $id));
	}

	foreach (array(array(21, 5, 0, 'Old', 0, 10), array(22, 5, 0, 'Newer', 0, 20), array(23, 0, 0, 'General', 0, 5), array(24, 5, 0, 'Expired', 7, 30), array(25, 0, 3, 'Own', 0, 40)) as $row) {
		$add->execute($row);
	}

	$ids = function ($limit) {
		return array_column(\PgTestMemoryOffer\ws_step_assist_memory_offered(array('id' => 3), $limit), 'id');
	};

	\PgTestMemoryOffer\S::$open = array(0, 5);
	pg_assert_same(array(23, 22, 21), $ids(3), 'the general one first, then the newest');
	pg_assert_same(array(23, 22), $ids(2));
	\PgTestMemoryOffer\S::$open = array(5);
	pg_assert_same(array(22, 21), $ids(3));
	\PgTestMemoryOffer\S::$open = array();
	pg_assert_same(array(), $ids(3), 'nothing readable, nothing offered');
}
