<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Rewrites the links of a page in another language (pg_tr_rewrite_links())
 * with argv[1] addresses of pages and argv[1] of files over an in-memory
 * SQLite database whose file names compare without letter case, once as a page
 * is drawn and once address by address, and prints both with their statements
 * as JSON. A process of its own, because the test runner has the real db_*().
 * With a JSON list of addresses as argv[2] it prints what the link to each
 * becomes, on a site with pages named files and pages (without with argv[3]).
 *
 * Not a test file.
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
set_error_handler(function ($severity, $message, $file, $line) {
	throw new ErrorException($message, 0, $severity, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');
define('HOSTNAME', 'shop.example');
define('HOSTNAME_SETTING', 'shop.example');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$ran = array();

function files_rows($sql)
{
	global $pdo, $ran;

	$ran[] = $sql;

	return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function e($text) { return str_replace("'", "''", (string) $text); }
function db_items($sql) { return files_rows($sql); }
function db_item($sql) { return files_rows($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function db_values($sql) { return array_map('current', files_rows($sql)); }
function pg_tr_prefix_map() { return array('de' => 'de'); }
function pg_tr_source_language() { return 'en'; }
function pg_lang_short_link_path() { return ''; }

require PG_FUNCTIONS_DIR . '/includes/translate/render.php';

$pdo->exec('CREATE TABLE files (name TEXT COLLATE NOCASE)');
$pdo->exec('CREATE TABLE page (page_id INTEGER, page_name, page_home)');
$pdo->exec("INSERT INTO page VALUES (1, 'home', 'yes'), (2, 'shop', 'no'), (3, 'catalogue', 'no'), (4, 'both', 'no')");
$pdo->exec("INSERT INTO files VALUES ('catalogue'), ('Both'), ('o''neil.png'), ('größe.pdf'), ('123')");

if (isset($argv[2])) {
	if (!isset($argv[3])) {
		$pdo->exec("INSERT INTO page VALUES (5, 'files', 'no'), (6, 'pages', 'no')");
	}

	$links = array();

	foreach (json_decode($argv[2], true) as $address) {
		preg_match('~href="([^"]*)"~', pg_tr_rewrite_links('<a href="/' . $address . '">x</a>', 'de'), $match);
		$links[$address] = $match[1];
	}

	echo json_encode($links);
	exit;
}

// A page of links to pages, to files written as they are named and in another
// letter case, relative and whole addresses, and the odd ones.
$html = '<p><a href="/catalogue">the file of that name</a><a href="/both">a file but for the case</a><a href="both">x</a>'
	. "<a href=\"/o'neil.png\">q</a><img src=\"O'NEIL.PNG\"><a href='/größe.pdf'>g</a><a href=\"gr%C3%B6%C3%9Fe.pdf\">g</a><a href=\"/123\">n</a>"
	. '<a href="/shop/%FF%FE">broken bytes</a><a href="/shop?x=1#top">s</a><a href="/">home</a><a href="/pinegrap/cart.php">software</a>'
	. '<a href="/robots.txt">r</a><a href="/files/a.pdf">f</a><a href="/index.php">on disk</a><a href="/nowhere">u</a><a href="nowhere">u</a>'
	. '<a hreflang="en" href="/shop">en</a><a href="https://other.example/shop">o</a><a href="https://shop.example/shop">w</a><form action="/shop"></form></p>';

for ($i = 1; $i <= (int) $argv[1]; $i++) {
	$pdo->exec("INSERT INTO files VALUES ('picture-$i.jpg')");
	$html .= '<a href="/shop/item-' . $i . '"><img src="' . (($i % 3) ? 'picture-' : 'Picture-') . $i . '.jpg"></a><a href="/shop/item-' . $i . '?a=b">again</a>';
}

// Address by address, as one is asked elsewhere.
$alone = pg_tr_rewrite_links_pass($html, 'de');
$answer = array('alone' => $alone, 'alone ran' => count($ran), 'known alone' => pg_tr_files_known()['answers']);

$known = &pg_tr_files_known();
$known['answers'] = array();
$ran = array();
$answer['page'] = pg_tr_rewrite_links($html, 'de');
$answer['page ran'] = count($ran);
$answer['known'] = $known['answers'];

// The second block of a page, and an address asked by itself afterwards.
$ran = array();
$answer['again'] = pg_tr_rewrite_links($html, 'de');
$answer['later'] = array(pg_tr_path_is_file('BOTH'), pg_tr_path_is_file('shop/other'));
$answer['again ran'] = count($ran);

foreach (array('known alone', 'known') as $name) {
	$readable = array();

	foreach ($answer[$name] as $path => $is_file) {
		$readable[rawurlencode($path)] = $is_file;
	}

	ksort($readable);
	$answer[$name] = $readable;
}

echo json_encode($answer);
