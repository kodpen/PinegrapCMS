<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Draws the fields of one record in German, as the form list and the form
 * item view widgets do, over an SQLite store, and prints as JSON what each
 * case drew and whether the page is kept out of the search engines.
 * Usage: php record_fields_verdict_run.php
 *
 * The record: "title" is translated and reviewed, "note" is in the store
 * without a translation, "loose" is not in the store at all.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('TRANSLATION_READY', true);
define('TRANSLATION_SOURCE_LANGUAGE', 'en');
define('FRONTEND_LANGUAGE', 'de');

$pg_verdict_db = new PDO('sqlite::memory:');
// The software's own wording: one text, none of the record's.
$pg_verdict_wording = tempnam(sys_get_temp_dir(), 'pgverdict');
file_put_contents($pg_verdict_wording, json_encode(array('Search products' => 'Ürün ara')));
register_shutdown_function(function () { unlink($GLOBALS['pg_verdict_wording']); });

$pg_verdict_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function e($value) { return str_replace("'", "''", (string) $value); }
function db_items($sql) { global $pg_verdict_db; return $pg_verdict_db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $items = db_items($sql); return $items ? $items[0] : null; }
function db_values($sql) { global $pg_verdict_db; return $pg_verdict_db->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : null; }
function pg_lang_source($code) { global $pg_verdict_wording; return ($code === 'tr') ? $pg_verdict_wording : null; }
function pg_lang_map($code) { return array('Search products' => 'Ürün ara'); }
function pg_duration_unit($kind) { return ''; }

require PG_FUNCTIONS_DIR . '/includes/fn/lang_files.php';
require PG_FUNCTIONS_DIR . '/includes/fn/translate.php';
require PG_FUNCTIONS_DIR . '/includes/fn/widgets.php';
require PG_FUNCTIONS_DIR . '/includes/translate/store.php';
require PG_FUNCTIONS_DIR . '/includes/translate/render.php';

$pg_verdict_db->exec("CREATE TABLE site_languages (code TEXT, label TEXT, prefix TEXT DEFAULT '', enabled INT DEFAULT 1, engine TEXT DEFAULT '', index_policy TEXT DEFAULT 'reviewed', auto_update INT DEFAULT 0, sort_order INT DEFAULT 0)");
$pg_verdict_db->exec("INSERT INTO site_languages (code, label) VALUES ('en', 'English'), ('de', 'Deutsch')");
$pg_verdict_db->exec('CREATE TABLE translation_strings (id INTEGER PRIMARY KEY, hash TEXT)');
$pg_verdict_db->exec('CREATE TABLE translation_uses (string_id INTEGER, owner_type TEXT)');
$pg_verdict_db->exec('CREATE TABLE translations (string_id INTEGER, language TEXT, text TEXT, engine TEXT, status TEXT)');
$pg_verdict_db->exec("INSERT INTO translation_strings VALUES (1, '" . pg_tr_hash('Garden story') . "'), (2, '" . pg_tr_hash('A note nobody prints') . "')");
$pg_verdict_db->exec("INSERT INTO translation_uses VALUES (1, 'form_record'), (2, 'form_record')");
$pg_verdict_db->exec("INSERT INTO translations VALUES (1, 'de', 'Gartengeschichte', 'manual', 'reviewed')");

$draw = function ($switches, $own) {
	$rows = array();

	foreach (array('title' => 'Garden story', 'note' => 'A note nobody prints', 'loose' => 'Text the store never met') as $name => $text) {
		$rows[] = array('form_id' => 9, 'field_name' => $name, 'data_name' => $name, 'field_label' => ucfirst($name), 'field_type' => 'text box',
			'data' => $text, 'field_translate' => $switches[$name]);
	}

	$index = pg_sw_index_form_data($rows);
	pg_tr_render_counter('reset');
	$fields = pg_tr_record_fields($index[9], $own);
	$counts = pg_tr_render_counter('get');

	return array('title' => $fields['title']['data'], 'note' => $fields['note']['data'],
		'total' => $counts['total'], 'noindex' => pg_tr_render_noindex('reviewed', 1, $counts));
};

$on = array('title' => '1', 'note' => '1', 'loose' => '1');
$off = array('title' => '1', 'note' => '0', 'loose' => '0');

echo json_encode(array(
	'active'   => pg_tr_active(),
	'item_on'  => $draw($on, true),
	'item_off' => $draw($off, true),
	'list_on'  => $draw($on, false),
	'list_off' => $draw($off, false),
));
