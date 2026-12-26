<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Draws the comments of three pages in a process that has only what
 * functions.php loads: one with neither a comments widget nor comments, one
 * with the classic comments block and one with the widget. The lines are
 * get_page_content.php's own (its widget pass around the record of the drawn
 * threads, its load and its question before the classic block) and so is the
 * widget's renderer; the page's row is given here. Prints as JSON which
 * widget files came, the record each pass handed back and whether the classic
 * block is drawn.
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

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_TEST_RUNNER', true);

require PG_FUNCTIONS_DIR . '/functions.php';
require __DIR__ . '/source_reader.php';

$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php'));
$cut = function ($from, $to) use ($source) {
	$start = strpos($source, $from);
	$end = ($start === false) ? false : strpos($source, $to, $start);

	return ($end === false) ? 'missing();' : substr($source, $start, $end + strlen($to) - $start);
};
$pass = $cut('$pg_cw_prev = ', '$pg_cw_pages = pg_comments_widget_pages($pg_cw_prev);');
$load = $cut("            if (\$comments_settings['enabled']) {\n", "\n            }\n");

preg_match('/^ +if \(\$comments_settings\[\'enabled\'\] && .*!pg_comments_widget_drawn\(.*\) \{$/m', $source, $question);

eval('namespace CommentsWidgetRecord;
function pg_cart_link_expand_last($content, $mode, $email, $page_type)
{
	if ($content !== "widget") { return $content; }
	pg_widget_load("comments");
	return _render_drawn();
}
function pass($content)
{
	$mode = "live"; $email = false; $page_type = "standard"; $pg_cw_pages = array();
	' . $pass . '
	return $pg_cw_pages;
}
function classic($enabled, $pg_cw_pages)
{
	$comments_settings = array("enabled" => $enabled); $comments_record = null; $comments_product_view = false;
	$comments_product_item = null; $system_region_properties = array("page_id" => 12);
	' . $load . '
	' . (isset($question[0]) ? $question[0] : 'missing(); {') . ' return true; }
	return false;
}');

$widget_files = function () {
	return array_values(preg_grep('/^widgets_/', array_map('basename', get_included_files())));
};
$before = $widget_files();
$answer = array();

// The renderer's source is read once its file is there: the first two pages
// are drawn before it.
foreach (array('plain' => false, 'classic' => true, 'widget' => true) as $page => $enabled) {
	if ($page === 'widget') {
		eval('namespace CommentsWidgetRecord;
function _pg_comments_widget_page_row($id) { return array("page_id" => $id, "page_type" => "standard", "comments" => 0); }
function pg_sw_record_comment_context($id) { return null; }
function pg_comments_settings($page) { return array("enabled" => false); }
' . pg_test_function_source('_render_system_widget_comments') . '
function _render_drawn()
{
	pg_sw_render_context(array("email" => false, "page_id" => 12));
	return _render_system_widget_comments("{}", 7, array("regionType" => "comments"), "live");
}');
	}

	$pages = \CommentsWidgetRecord\pass($page);
	$answer[$page] = array(
		'pages' => $pages,
		'classic' => \CommentsWidgetRecord\classic($enabled, $pages),
		'files' => array_values(array_diff($widget_files(), $before)),
		'left' => pg_comments_widget_pages(),
	);
}

echo 'answer:' . json_encode($answer);
