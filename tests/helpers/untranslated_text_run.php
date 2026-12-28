<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Draws texts in German with includes/translate/render.php and store.php over
 * an SQLite store and a small set of language files, and prints as JSON what
 * each case drew, counted, read from the wording and asked the store.
 * Usage: php untranslated_text_run.php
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

class Site
{
	public static $pdo;
	public static $local;
	public static $language = 'de';
	public static $wording = 0;
	public static $queries = 0;
}

function e($value) { return str_replace("'", "''", (string) $value); }
function db_values($sql) { Site::$queries++; return Site::$pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : null; }
function db_items($sql) { Site::$queries++; return Site::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $items = db_items($sql); return $items ? $items[0] : null; }
function pg_tr_language() { return Site::$language; }
function pg_tr_ui_has_file($code) { return pg_lang_source($code) !== null; }

// Every reader of the software's wording asks for its files or its map first.
function pg_lang_source($code)
{
	Site::$wording++;

	if (($code !== '') && is_dir(Site::$local . '/' . $code)) {
		return Site::$local . '/' . $code;
	}

	return (($code !== '') && is_file(Site::$local . '/' . $code . '.json')) ? Site::$local . '/' . $code . '.json' : null;
}
function pg_lang_map($code)
{
	$source = pg_lang_source($code);
	$map = array();

	foreach (($source === null) ? array() : (is_dir($source) ? glob($source . '/*.json') : array($source)) as $file) {
		$map += json_decode(file_get_contents($file), true);
	}

	return $map;
}

require PG_FUNCTIONS_DIR . '/includes/fn/lang_files.php';
require PG_FUNCTIONS_DIR . '/includes/translate/store.php';
require PG_FUNCTIONS_DIR . '/includes/translate/render.php';

// The language files.
Site::$local = sys_get_temp_dir() . '/pg-untranslated-' . getmypid();
$turkish = array('Search products' => 'Ürün ara', 'Pay "now"' => 'Şimdi öde', 'Up to {var:1} installments' => '{var:1} taksite kadar', ' (optional)' => ' (isteğe bağlı)', 'Our story' => 'Hikayemiz');
$german = array('Search products' => 'Produkte suchen', 'Pay "now"' => 'Jetzt "zahlen"', 'Up to {var:1} installments' => 'Bis zu {var:1} Raten', ' (optional)' => ' (freiwillig)', 'Our story' => 'Unsere Geschichte');

foreach (array('tr' => $turkish, 'de' => $german) as $code => $map) {
	mkdir(Site::$local . '/' . $code, 0777, true);

	foreach (pg_lang_split($map) as $shard => $words) {
		file_put_contents(Site::$local . '/' . $code . '/' . $shard . '.json', pg_lang_file_encode($words));
	}
}

// A language added by hand: one file, written on one line.
file_put_contents(Site::$local . '/nl.json', json_encode(array('Search products' => 'Producten zoeken')));

register_shutdown_function(function () {
	foreach (array_merge(glob(Site::$local . '/*/*.json'), glob(Site::$local . '/*.json')) as $file) {
		unlink($file);
	}

	array_map('rmdir', array(Site::$local . '/tr', Site::$local . '/de', Site::$local));
});

// The store: 40 untranslated texts of the site, one of them worded like the
// software, a translated one, and a text only the interface uses.
Site::$pdo = new PDO('sqlite::memory:');
Site::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Site::$pdo->exec('CREATE TABLE translation_strings (id INTEGER PRIMARY KEY, hash TEXT)');
Site::$pdo->exec('CREATE TABLE translation_uses (string_id INTEGER, owner_type TEXT)');
Site::$pdo->exec('CREATE TABLE translations (string_id INTEGER, language TEXT, text TEXT, engine TEXT, status TEXT)');

$store = function ($text, $owner, $german = null) {
	Site::$pdo->exec("INSERT INTO translation_strings (hash) VALUES ('" . pg_tr_hash($text) . "')");
	$id = (int) Site::$pdo->lastInsertId();
	Site::$pdo->exec("INSERT INTO translation_uses VALUES ($id, '$owner')");

	if ($german !== null) {
		Site::$pdo->exec("INSERT INTO translations VALUES ($id, 'de', '$german', 'manual', 'reviewed')");
	}
};

for ($i = 1; $i <= 39; $i++) {
	$store('Site text number ' . $i, 'page');
}

$store('Unsere Geschichte', 'page');
$store('Welcome', 'page', 'Willkommen');
$store('Produkte suchen', 'ui');

$draw = function ($texts, $scope = 'own') {
	Site::$wording = 0;
	Site::$queries = 0;
	pg_tr_render_counter('reset');
	$before = pg_tr_render_scope($scope);
	$drawn = array();
	$states = array();

	foreach ($texts as $text) {
		$drawn[] = pg_tr_render_text($text, 'text', 'content', $state);
		$states[] = $state;
	}

	pg_tr_render_scope($before);
	$counts = pg_tr_render_counter('get');

	return array('drawn' => $drawn, 'states' => $states, 'total' => $counts['total'], 'hits' => $counts['hits'],
		'data_total' => $counts['data_total'], 'wording' => Site::$wording, 'queries' => Site::$queries);
};

pg_tr_map_load('de');

$out = array(
	'translated' => $draw(array('Welcome')),
	'one'        => $draw(array('Site text number 1', 'Welcome')),
	'data'       => $draw(array('Nobody stored this', 'Produkte suchen'), 'data'),
	'worded'     => $draw(array('Unsere Geschichte')),
	'plain'      => $draw(array('Produkte suchen', 'Jetzt "zahlen"', 'Search products', 'Pay "now"')),
	'many'       => $draw(array_map(function ($i) { return 'Site text number ' . $i; }, range(2, 39))),
	'filled'     => $draw(array('Bis zu 6 Raten', '(freiwillig)', 'Nobody stored this', 'Raten')),
);

pg_tr_map_load('nl');
Site::$language = 'nl';
$out['by_hand'] = $draw(array('Producten zoeken', 'Search products', 'Site text number 1', 'Nobody stored this'));
pg_tr_map_load('ar');
Site::$language = 'ar';
$out['no_file'] = $draw(array('Search products', 'Produkte suchen'));

echo json_encode($out);
