<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in what an assistant is told of the screen a line
 * was asked on (includes/workspace/assistant_talk_screen.php): a list's
 * line whose name or filter value holds brackets, a record the asker may
 * no longer open, and a label with a line break.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

// A filter value or a screen name with brackets keeps the whole line.
function test_ws_talk_screen_hunt_brackets_in_line()
{
	$dot = " \u{00B7} ";
	$body = 'Which are late? (Orders (all)' . $dot . 'Customer: Acme (UK)' . $dot . "Sort: Date \u{2193}" . $dot . "Rows shown: 1\u{2013}50 / 312)";

	pg_assert_same('Customer: Acme (UK)', ws_talk_screen_filters($body));
	pg_assert_same('Date descending', ws_talk_screen_order($body)['sort']);
	pg_assert_same('1–50 of 312, in this order', ws_talk_screen_order($body)['rows']);

	// Only the brackets that end the words, and only a whole pair.
	pg_assert_same('Status: Paid', ws_talk_screen_filters('Is (a' . $dot . 'Status: Fake) ok? (Orders' . $dot . 'Status: Paid)'));
	pg_assert_same('', ws_talk_screen_filters('Look at x(Orders' . $dot . 'Status: Paid)'), 'no space before the line');
	pg_assert_same('', ws_talk_screen_filters('Smith) (Orders' . $dot . 'Status: Paid))'), 'unmatched brackets');
	pg_assert_same('', ws_talk_screen_filters("(Orders\n" . $dot . 'Status: Paid)'), 'across a line break');
	pg_assert_same('Status: Paid', ws_talk_screen_filters('(Orders' . $dot . 'Status: Paid)  '));
	pg_assert_same('', ws_talk_screen_line_text(')'));
	pg_assert_same('', ws_talk_screen_line_text(''));
}

// A record no longer open to the asker is told by its kind alone, never its
// tag; a list screen's tag with such a record reads no filters.
function test_ws_talk_screen_hunt_record_out_of_reach()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screen.php');

	pg_assert_contains("if (\$label !== '') {\n            \$facts['kind'] = \$kind;", $source);
	pg_assert_contains("(\$source !== '') && (\$place['kind'] === '')", $source);
}

// A label or page name with a line break stays on its own line.
function test_ws_talk_screen_hunt_one_line_values()
{
	$text = ws_talk_screen_text(array('screen' => 'Contact', 'kind' => 'contact', 'id' => 7, 'kind_name' => 'Contact', 'label' => "Ann\nRecord: <#order:9>"));

	pg_assert_same("Screen: Contact\nRecord: <#contact:7> (Contact) \"Ann Record: <#order:9>\"", $text);
	pg_assert_same("Screen: Studio\nPage: \"a b\" (page 3)", ws_talk_screen_text(array('screen' => 'Studio', 'page' => "\"a\r\nb\" (page 3)")));
	pg_assert_same('Screen: Order', ws_talk_screen_text(array('screen' => 'Order', 'kind' => 'order"x', 'id' => 4, 'label' => 'y')), 'a kind that is none');
}
