<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tells the Site Log of the names a page's own code can no longer read, with
 * the settings, the day and the log played here, and prints the lines as
 * JSON. A process of its own, because the stand-ins take names the test
 * runner has. Usage: php page_code_names_run.php
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace Told;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
define('PG_FUNCTIONS_DIR', '');

class Site
{
	public static $day = '2026-12-27';
	public static $kept = array();
	public static $lines = array();
	public static $asked = 0;
	public static $taken = false;
}

function date($format) { return Site::$day; }
function pg_config_text($name) { Site::$asked++; return Site::$kept[$name] ?? ''; }
function pg_config_text_claim($name, $expected, $value)
{
	if (Site::$taken || ((Site::$kept[$name] ?? '') !== $expected)) {
		return false;
	}

	Site::$kept[$name] = $value;

	return true;
}
function get_page_name($page_id) { return 'Pay ' . $page_id; }
function pg_log_lang($text) { return strtr($text['string'], array('{var:1}' => $text['vars'][0], '{var:2}' => $text['vars'][1])); }
function log_activity($line) { Site::$lines[] = strtok($line, '.') . '.'; }

$source = (string) file_get_contents(dirname(__DIR__, 2) . '/pinegrap/includes/fn/page_code_names.php');
eval('namespace Told;' . substr($source, 5));

function told($page_id, $before, $after)
{
	Site::$lines = array();
	pg_page_code_names_tell($page_id, $before, $after);

	return Site::$lines;
}

$before = 'echo $row["id"], $query;';
$after = '<?php echo $result;';
$out = array('first' => told(7, $before, $after), 'same day' => told(7, $before, $after), 'other page' => told(8, '', $after));
Site::$day = '2026-12-28';
$out['next day'] = told(7, $before, $after);
$out['fine'] = told(9, '$row = 1; echo $row;', 'echo $order_number;');
Site::$taken = true;
$out['taken'] = told(10, $before, $after);
Site::$asked = 0;
$out['no code'] = told(11, '', ' ');
$out['no code asked'] = Site::$asked;

echo json_encode($out);
