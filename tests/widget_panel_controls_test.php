<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that no control of the Page Design Studio's widget panels is drawn
 * without anything that reads it: a control nobody listens to looks as if it
 * were saved and is not. The source of assets/js/style_designer.src.js is
 * read, nothing is run.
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

// The editor's source without its comments: an id named in a comment is not
// read by anything.
function widget_panel_controls_test_code($js)
{
	return preg_replace(array('~^\s*//.*$~m', '~^\s*/\*.*?\*/~ms'), '', $js);
}

// The controls of a widget panel (an id of the panels, or data-sw-id) that
// nothing reads by the id, a class of their own or a data attribute. A
// control whose id comes in a variable is held by its caller's literal.
function widget_panel_controls_test_unread($js)
{
	$code = widget_panel_controls_test_code($js);
	$unread = array();
	$seen = 0;
	// A tag may go on over a few lines of the source; it ends before a quote or
	// the next tag.
	preg_match_all('/(?=(<(?:input|select|textarea)\b.{0,900}?>[\'<]))/s', $code, $tags);

	foreach ($tags[1] as $tag) {
		$id = preg_match('/\bid="(sd-(?:sw|cf|dv)-[a-z0-9-]*)/', $tag, $m) ? $m[1] : '';

		if (($id === '') && ((strpos($tag, 'data-sw-id') === false) || preg_match('/(?<![\w-])id="/', $tag))) {
			continue;
		}

		$seen++;
		$readers = array();

		if ($id !== '') {
			$readers[] = '/[\'"]#?' . preg_quote($id, '/') . '(?![a-z0-9-])/';
		}

		$classes = preg_match('/\bclass="([^"\']*)/', $tag, $m) ? preg_split('/\s+/', $m[1]) : array();

		foreach ($classes as $class) {
			// The look every switch has is nobody's own class.
			if ((strpos($class, 'sd-') === 0) && ($class !== 'sd-sw-inp')) {
				$readers[] = '/(?:[\'" ,]\.|contains\(\'|\bon\(\')' . preg_quote(preg_replace('/(?<=-)(?:left|right)$/', '', $class), '/') . '/';
			}
		}

		preg_match_all('/\bdata-([a-z][a-z0-9-]*)/', $tag, $data);

		foreach ($data[1] as $name) {
			if ($name !== 'sw-id') {
				$camel = preg_replace_callback('/-([a-z])/', function ($m) { return strtoupper($m[1]); }, $name);
				$readers[] = '/dataset\.' . $camel . '\b|\[data-' . preg_quote($name, '/') . '\b|Attribute\(\'data-' . preg_quote($name, '/') . '\'/';
			}
		}

		$read = false;

		foreach ($readers as $at => $reader) {
			if (($at === 0) && ($id !== '')) {
				// Its own id="…" and a label's for="…" read nothing.
				$rest = str_replace(array('id="' . $id, 'for="' . $id), '', $code);
				$read = (bool) preg_match($reader, $rest);
			} else {
				$read = (bool) preg_match($reader, $code);
			}

			if ($read) {
				break;
			}
		}

		if (!$read) {
			$unread[] = ($id !== '') ? $id : substr($tag, 0, 120);
		}
	}

	// An id handed to a function that draws the control: named a second time
	// where it is read.
	preg_match_all('/\'(sd-sw-[a-z0-9-]*[a-z0-9])\'/', $code, $names);

	foreach (array_count_values($names[1]) as $name => $times) {
		if (($times === 1) && !preg_match('/(?:getElementById|contains|_sdCondEl)\(\'' . $name . '\'|id="' . $name . '"/', $code)) {
			$unread[] = $name;
		}
	}

	return array('seen' => $seen, 'unread' => array_values(array_unique($unread)));
}

function test_widget_panel_controls_are_all_read()
{
	$found = widget_panel_controls_test_unread((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));

	pg_assert_same(array(), $found['unread'], 'a control of a widget panel that nothing listens to');
	pg_assert_same(true, $found['seen'] > 100, 'the controls are found: ' . $found['seen']);
}

function test_widget_panel_controls_check_finds_a_dead_one()
{
	$js = <<<'JS'
html += '<select class="form-control" id="sd-sw-dead" data-sw-id="' + sid + '">' +
html += '<label for="sd-sw-dead">x</label>';
// getElementById('sd-sw-dead') in a comment reads nothing.
html += '<select id="sd-sw-live" data-sw-id="' + sid + '">' +
html += '<input type="checkbox" class="sd-sw-inp" data-sw-id="' + sid + '">' +
html += '<input type="checkbox" class="sd-sw-inp sd-sw-opt" data-sw-id="' + sid + '">' +
html += '<input class="check" data-pay="x" id="sd-sw-pay">' +
html += picker('sd-sw-helped') + picker('sd-sw-forgotten');
document.getElementById('sd-sw-live');
document.getElementById('sd-sw-helped');
document.querySelectorAll('.sd-sw-opt');
el.dataset.pay;
JS;

	pg_assert_same(array('sd-sw-dead', '<input type="checkbox" class="sd-sw-inp" data-sw-id="\' + sid + \'">\'', 'sd-sw-forgotten'), widget_panel_controls_test_unread($js)['unread']);
}

// The three settings of a select-type group are written alone, over the
// stored settings.
function test_widget_panel_select_group_settings_are_written()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	foreach (array('attribute_display = v', 'show_add_to_cart = on', 'out_of_stock_behavior = v') as $write) {
		$line = '_patchSysCfg(sid, function (cfg) { cfg.' . $write . '; });';
		pg_assert_same(true, strpos($js, $line) !== false, $line);
	}
}
