<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks for the kept page list of llms.txt (pg_llms_txt_pages_kept()) in the
 * states a site meets, in a PHP of its own: the list itself is a stub that
 * counts how often it was made and whether by views. Prints one JSON object
 * for tests/llms_pages_kept_test.php.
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
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('VERSION', '2026.11.0');
define('PG_LLMS_TXT_KEPT_TTL', 3600);
define('PG_PAGE_CACHE_LOCK_SECONDS', 30);

$generation = 7;
$made = array();

function pg_page_cache_generation() { return $GLOBALS['generation']; }
function pg_llms_txt_pages($limit = 50, $by_views = true)
{
	$GLOBALS['made'][] = $by_views;

	return array(array('title' => 'List ' . count($GLOBALS['made']), 'url' => 'https://example.com/ş', 'description' => '', 'home' => false));
}

foreach (array(
	'includes/fn/ai_crawlers.php' => array('pg_llms_txt_kept_pack', 'pg_llms_txt_kept_unpack', 'pg_llms_txt_pages_kept'),
	'includes/fn/seo.php' => array('pg_sitemap_cache_state'),
	'includes/fn/page_cache.php' => array('pg_page_cache_lock', 'pg_page_cache_unlock', 'pg_page_cache_held_lock', 'pg_page_cache_write'),
) as $file => $functions) {
	foreach ($functions as $function) {
		preg_match('/^function ' . $function . '\(.*?^}/ms', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $code);
		eval($code[0]);
	}
}

$directory = sys_get_temp_dir() . '/pg_llms_kept_' . getmypid();
$file = $directory . '/llms-pages.txt';
$answers = array();
$ask = function ($name) use ($file, &$answers) {
	$GLOBALS['made'] = array();
	$answer = pg_llms_txt_pages_kept($file);
	$answers[$name] = array('cache' => $answer['cache'], 'title' => $answer['pages'][0]['title'], 'made' => $GLOBALS['made'], 'locked' => is_file($file . '.lock'));
};

mkdir($directory);
touch($file . '.lock');
$ask('no copy, another request makes it');
unlink($file . '.lock');
$ask('no copy');
$ask('kept');
$generation = 8;
touch($file . '.lock');
$ask('a write, another request makes it');
unlink($file . '.lock');
$ask('a write');
$ask('kept again');
file_put_contents($file, substr((string) file_get_contents($file), 0, 60));
$ask('a cut file');

array_map('unlink', glob($directory . '/*'));
rmdir($directory);

echo json_encode($answers);
