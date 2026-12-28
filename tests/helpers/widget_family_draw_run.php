<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Hands a page to _expand_system_widgets() in a process that has only what
 * functions.php loads, one widget at a time, and prints as JSON which widget
 * files each one brought and which undefined function or class ended it. The
 * widgets' rows are given here (kind, or kind:mode); what a renderer reads itself finds no
 * connection and ends there, after its file has come. A process of its own,
 * because the test runner loads the families for the tests that call them.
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

error_reporting(0);
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_TEST_RUNNER', true);
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');
define('ECOMMERCE', true);

require PG_FUNCTIONS_DIR . '/functions.php';
require __DIR__ . '/source_reader.php';

function widget_family_draw_rows($rows = null)
{
	static $kept = array();

	return ($rows === null) ? $kept : ($kept = $rows);
}

eval('namespace WidgetFamilyDraw;
function db_items($sql) { return \widget_family_draw_rows(); }
' . pg_test_function_source('_expand_system_widgets'));

$widget_files = function () {
	return array_values(preg_grep('/^widgets_/', array_map('basename', get_included_files())));
};
$draw = function ($page, $kind) use ($widget_files) {
	widget_family_draw_rows(($kind === '') ? array() : array(array(
		'id' => 7,
		'name' => 'One',
		'tree_json' => '{"type":"root","props":{},"children":[{"type":"heading","props":{"content":"Text"},"children":[]}]}',
		'system_region_config' => json_encode(array_filter(array('regionType' => strtok($kind . ':', ':'), 'mode' => (string) substr((string) strstr($kind, ':'), 1)))),
	)));
	$before = $widget_files();
	$ended = '';
	$html = '';
	ob_start();

	try {
		$html = \WidgetFamilyDraw\_expand_system_widgets($page, 'live');
	} catch (\Throwable $error) {
		$ended = $error->getMessage();
	}

	ob_end_clean();

	return array(
		'files' => array_values(array_diff($widget_files(), $before)),
		'undefined' => (stripos($ended, 'undefined') !== false) ? $ended : '',
		'html' => $html,
	);
};

$answer = array('plain' => $draw('<p>No widget</p>', ''), 'kinds' => array());

foreach (array_slice($argv, 1) as $kind) {
	$answer['kinds'][$kind] = $draw('<div><!--pg-system-widget:7--></div>', $kind);
}

echo 'answer:' . json_encode($answer);
