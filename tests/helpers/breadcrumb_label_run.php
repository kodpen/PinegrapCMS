<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Draws a catalog widget's saved tree in the given language over an SQLite
 * store that holds a reviewed translation of every text extraction lists,
 * and prints as JSON the path's label, the texts extraction listed, what the
 * page counted and its robots verdict.
 * Usage: php breadcrumb_label_run.php <language, '' for the site's own>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_TEST_LANGUAGE', isset($argv[1]) ? (string) $argv[1] : '');
define('SOFTWARE_LANGUAGE', 'tr');

if (PG_TEST_LANGUAGE !== '') {
	define('FRONTEND_LANGUAGE', PG_TEST_LANGUAGE);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE translation_strings (id INTEGER PRIMARY KEY, hash TEXT)');
$pdo->exec('CREATE TABLE translation_uses (string_id INTEGER, owner_type TEXT)');
$pdo->exec('CREATE TABLE translations (string_id INTEGER, language TEXT, text TEXT, engine TEXT, status TEXT)');

function e($value) { return str_replace("'", "''", (string) $value); }
function db_items($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $items = db_items($sql); return $items ? $items[0] : null; }
function db_values($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : null; }
function pg_tr_language() { return PG_TEST_LANGUAGE; }
function pg_tr_source_language() { return 'tr'; }
function pg_tr_ui_has_file($code) { return pg_lang_source($code) !== null; }

require PG_FUNCTIONS_DIR . '/includes/fn/lang_files.php';
require PG_FUNCTIONS_DIR . '/includes/fn/lang.php';
require PG_FUNCTIONS_DIR . '/includes/fn/widgets_conditions.php';
require PG_FUNCTIONS_DIR . '/includes/fn/widget_helpers.php';
require PG_FUNCTIONS_DIR . '/includes/fn/widgets_parts.php';
require PG_FUNCTIONS_DIR . '/includes/translate/store.php';
require PG_FUNCTIONS_DIR . '/includes/translate/extract.php';
require PG_FUNCTIONS_DIR . '/includes/translate/render.php';

// The page: a heading, the path as the editor saves it, and the main loop.
function breadcrumb_label_tree($label)
{
	list($path) = pg_sw_part_catalog_breadcrumb('pg-sw-breadcrumb mb-3');

	if ($label !== null) {
		$path['props']['_attrs'][0]['value'] = $label;
	}

	return array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'h1', 'text' => 'Mağazamız'), 'children' => array()),
		$path,
		array('type' => 'loop_area', 'props' => array(), 'children' => array(
			array('type' => 'semantic', 'props' => array('tag' => 'div', 'text' => 'Kart'), 'children' => array()),
		)),
	));
}

function breadcrumb_label_draw($node, &$label)
{
	$props = (PG_TEST_LANGUAGE !== '') ? pg_tr_render_props($node['props'], $node['type']) : $node['props'];

	if (isset($props['tag']) && ($props['tag'] === 'nav')) {
		$label = $props['_attrs'][0]['value'];
	}

	foreach ($node['children'] as $child) {
		breadcrumb_label_draw($child, $label);
	}
}

$out = array();

foreach (array('stored' => null, 'own' => 'Neredesiniz', 'untranslated' => 'Neredesiniz') as $case => $label) {
	$saved = json_encode(breadcrumb_label_tree($label));
	$segments = array();
	$refs = array();
	$position = 0;
	pg_tr_walk_tree(json_decode($saved, true), $segments, $refs, $position);
	$pdo->exec('DELETE FROM translation_strings');
	$pdo->exec('DELETE FROM translation_uses');
	$pdo->exec('DELETE FROM translations');

	// "stored" keeps the path's label untranslated if it was listed: the
	// state a site is in after its own texts are translated.
	foreach ($segments as $segment) {
		$pdo->exec("INSERT INTO translation_strings (hash) VALUES ('" . e($segment['hash']) . "')");
		$id = (int) $pdo->lastInsertId();
		$pdo->exec("INSERT INTO translation_uses VALUES ($id, 'system_region')");

		if (($segment['text'] !== 'breadcrumb') && !(($case === 'untranslated') && ($segment['text'] === $label))) {
			$pdo->exec("INSERT INTO translations VALUES ($id, '" . e(PG_TEST_LANGUAGE) . "', '" . e('T:' . $segment['text']) . "', 'manual', 'reviewed')");
		}
	}

	pg_tr_map(PG_TEST_LANGUAGE, true);
	pg_tr_render_counter('reset');

	$tree = pg_sw_default_parts_apply($saved, 'catalog_listing');
	$tree = function_exists('pg_sw_say_labels') ? pg_sw_say_labels($tree) : $tree;
	$drawn = '';
	breadcrumb_label_draw(json_decode($tree, true), $drawn);
	$counts = pg_tr_render_counter('get');

	$out[$case] = array(
		'label'   => $drawn,
		'texts'   => array_column($segments, 'text'),
		'missing' => $counts['total'] - $counts['hits'],
		'noindex' => pg_tr_render_noindex('reviewed', 1, $counts),
	);
}

echo json_encode($out);
