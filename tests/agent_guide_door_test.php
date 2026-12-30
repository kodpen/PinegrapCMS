<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's door to the guide for AI agents: the address the
 * panel head's rel="help" link and the account menu's "AI agent guide" row
 * print (pg_agent_guide_url(), includes/fn/output.php), the line of the
 * panel's foot that names the guide (pg_agent_guide_foot()), and the router
 * line that sends llms.txt in the software folder to agent_guide.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(dirname(__DIR__) . '/pinegrap/includes/fn/agent_guide.php');

if (!defined('PATH')) {
	define('PATH', '/');
}

// SOFTWARE_DIRECTORY is left to the tests that define it for their own
// expectations (pinegrap or software): defining it here would decide theirs.
function test_agent_guide_url_list_and_topic()
{
	if (!defined('SOFTWARE_DIRECTORY')) {
		pg_assert_true(function_exists('pg_agent_guide_url'));
		return;
	}

	$base = PATH . SOFTWARE_DIRECTORY . '/agent_guide.php';

	pg_assert_same($base, pg_agent_guide_url());
	pg_assert_same($base . '?topic=designer', pg_agent_guide_url('designer'));
	pg_assert_same($base . '?topic=a%26b', pg_agent_guide_url('a&b'), 'the topic is encoded');
}

function test_agent_guide_door_files()
{
	$root = dirname(__DIR__) . '/pinegrap';

	$router = (string)file_get_contents($root . '/router.php');
	pg_assert_true(strpos($router, "mb_strtolower(SOFTWARE_DIRECTORY) . '/llms.txt'") !== false, 'llms.txt in the software folder is routed');
	pg_assert_true(strpos($router, "require(dirname(__FILE__) . '/agent_guide.php');") !== false, 'to agent_guide.php');

	$door = (string)file_get_contents($root . '/agent_guide.php');
	pg_assert_true(strpos($door, '$user = validate_user();') !== false, 'the door asks for a panel session');
	pg_assert_true(strpos($door, "Content-Type: text/markdown") !== false, 'it answers Markdown');

	$output = (string)file_get_contents($root . '/includes/fn/output.php');
	pg_assert_true(strpos($output, '<link rel="help" type="text/markdown"') !== false, 'the panel head links the guide');

	$designer = (string)file_get_contents($root . '/includes/designer_screen.php');
	pg_assert_true(strpos($designer, "'agent_guide'  => 'designer'") !== false, 'the Visual Page Editor links the designer topic');
}

// The foot's line: the guide's link and what it gives, then the
// documentation's index, which a private label leaves out.
function test_agent_guide_foot_line()
{
	if (!defined('SOFTWARE_DIRECTORY')) {
		pg_assert_true(function_exists('pg_agent_guide_foot'));
		return;
	}

	$link = '<a href="' . h(pg_agent_guide_url()) . '" target="_blank" rel="noopener"><i class="bi bi-robot me-1" aria-hidden="true"></i>';
	$index = 'href="https://pinegrap.com/llms.txt"';

	$line = pg_agent_guide_foot('', true, false);
	pg_assert_contains($link, $line, 'the topic list, in a new tab');
	pg_assert_contains($index, $line, 'the documentation\'s index');
	pg_assert_same(1, substr_count($line, '<p '), 'one paragraph');
	pg_assert_false(strpos($line, '{var:') !== false, 'every place is filled');
	pg_assert_false(strpos($line, 'llms-full') !== false, 'the index alone');

	pg_assert_contains(h(pg_agent_guide_url('designer')), pg_agent_guide_foot('designer', true, false), 'the topic the screen names');

	$private = pg_agent_guide_foot('', true, true);
	pg_assert_contains($link, $private, 'a private label keeps the site\'s own guide');
	pg_assert_false(stripos($private, 'pinegrap.com') !== false, 'and names no address of the software');

	pg_assert_same('', pg_agent_guide_foot('', false, false), 'nothing while signed out');
	pg_assert_same('', pg_agent_guide_foot(false, true, false), 'nothing on a screen inside a frame');
}

// The line says what the guide gives and orders nobody, in every language the
// panel ships it in; nothing in it is hidden or kept in an attribute.
function test_agent_guide_foot_says_and_does_not_order()
{
	$source = pg_test_function_source('pg_agent_guide_foot');

	pg_assert_same(2, preg_match_all("/'string' => '([^']+)'/", $source, $words), 'two sentences');
	pg_assert_same(0, preg_match('/\b(must|always|never|remember|should|please|read|open the)\b/i', implode(' ', $words[1])), 'no word of an order');
	pg_assert_same(0, preg_match('/visually-hidden|d-none|\shidden|title=|aria-label=|data-/', $source), 'nothing hidden, nothing in an attribute');

	foreach (array('tr', 'de', 'es', 'fr') as $code) {
		$map = pg_lang_map($code);

		foreach ($words[1] as $key) {
			pg_assert_true(isset($map[$key]) && ($map[$key] !== '') && ($map[$key] !== $key), $code . ': ' . $key);
		}
	}
}

// A screen's header notes whether the foot carries the line: not inside a
// frame (hide_menu, the toolbar). The sign-in pages have a foot of their own.
function test_agent_guide_foot_is_noted_by_the_header()
{
	pg_assert_contains("pg_agent_guide_foot_topic(((\$toolbar == true) || !empty(\$properties['hide_menu'])) ? false : \$agent_guide_topic);", pg_test_function_source('output_header'));
	pg_assert_contains('pg_agent_guide_foot(pg_agent_guide_foot_topic(), ', pg_test_function_source('output_footer'));
	pg_assert_contains('pg-print-none', pg_test_function_source('output_footer'), 'the foot is not printed');
	pg_assert_false(strpos(pg_test_function_source('output_footer_secure'), 'agent_guide') !== false, 'no line on a sign-in page');
}

// The start topic says where the guide's door is.
function test_agent_guide_start_names_its_door()
{
	$text = pg_agent_guide_topic_text(pg_agent_guide_registry(), 'start', array());

	pg_assert_contains('"AI agent guide", in the foot of a screen and in the account menu', $text);
	pg_assert_contains('agent_guide.php on this site\'s own address', $text);
}
