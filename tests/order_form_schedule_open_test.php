<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Order Form widget's payment schedule as elements: the
 * elements that take the place of the row section recurring_schedule
 * (includes/fn/widgets_order_form.php) print what the section prints, for
 * every kind of product, gateway, date order and language, and the
 * designer's twins (assets/js/style_designer.src.js) build the same
 * elements. The twins run under Node; those checks are skipped on a machine
 * without it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Draws rows in a fresh PHP, for the gateway, the payment method and the date
// order are constants. $script sees $draw($product, $posted, $prefill, $open,
// $change), which returns a row's HTML with the section ($open false) or with
// the elements the designer puts in its place; it returns what to compare.
// $shops name the settings of each shop, drawn beside each other. Returns
// each shop's result, null when PHP cannot be started again.
function of_schedule_test_run($shops, $script)
{
	if (!function_exists('popen') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}
	$running = array();
	foreach ($shops as $name => $shop) {
		$file = tempnam(sys_get_temp_dir(), 'pgofsched');
		file_put_contents($file, of_schedule_test_script($shop, $script));
		$running[$name] = array($file, popen(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr ' . escapeshellarg($file) . ' 2>&1', 'r'));
	}
	$results = array();
	foreach ($running as $name => $r) {
		$text = (string) stream_get_contents($r[1]);
		$code = pclose($r[1]);
		unlink($r[0]);
		$out = json_decode($text, true);
		pg_assert_true($code === 0 && is_array($out), $name . ': the rows are drawn: ' . substr($text, 0, 1500));
		$results[$name] = is_array($out) ? $out : array();
	}

	return $results;
}

// The file one shop's rows are drawn by.
function of_schedule_test_script($shop, $script)
{
	$shop += array('language' => 'en', 'dates' => 'day_month', 'card' => false, 'gateway' => '');
	$head = <<<'PHP'
error_reporting(E_ALL);
set_error_handler(function ($no, $text, $file, $line) { throw new ErrorException($text, 0, $no, $file, $line); });
define('SOFTWARE_LANGUAGE', $shop['language'] === 'ar' ? 'en' : $shop['language']);
define('DATE_FORMAT', $shop['dates']);
define('ECOMMERCE_CREDIT_DEBIT_CARD', $shop['card']);
define('ECOMMERCE_PAYMENT_GATEWAY', $shop['gateway']);
define('PATH', '/');
date_default_timezone_set('UTC');
require $pg_dir . '/functions.php';
pg_widget_load('order_form');

class of_schedule_test_form
{
	private $posted;
	public function __construct($posted) { $this->posted = $posted; }
	public function get_field_value($name) { return isset($this->posted[$name]) ? $this->posted[$name] : ''; }
	public function check_field_error($name) { return !empty($this->posted['refused'][$name]); }
}

function of_schedule_test_product($id, $change = array())
{
	return $change + array('id' => $id, 'name' => 'P' . $id, 'short_description' => 'Product ' . $id, 'full_description' => '',
		'image_name' => '', 'selection_type' => 'donation', 'default_quantity' => 1, 'available' => true, 'inventory' => 0,
		'inventory_quantity' => 0, 'out_of_stock_message' => '', 'price_html' => '', 'recurring' => 1,
		'recurring_schedule_editable_by_customer' => 1, 'start' => 3, 'number_of_payments' => 12, 'payment_period' => 'Monthly');
}

$draw = function ($product, $posted = array(), $prefill = true, $open = true, $change = null) {
	$box = $open
		? pg_sw_part_el('div', 'mt-1', 'Box', array('_bindings' => array('eo_visible_if' => 'has_recurring_schedule')), pg_of_part('recurring_schedule'))
		: pg_sw_part_el('div', 'mt-1', 'Box', array('_bindings' => array('section' => 'recurring_schedule')));
	$amount = pg_sw_part_el('input', 'form-control', 'Amount', array('id' => 'f_d', '_bindings' => array('eo_visible_if' => 'order_form_donation'),
		'_attrs' => array(array('name' => 'type', 'value' => 'text'), array('name' => 'name', 'value' => 'donation'))));
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(pg_sw_part_el('div', 'item', 'Row', array(), array(
		pg_sw_part_el('h6', '', 'Name', array('text' => 'x', '_bindings' => array('text' => '__short_description'))), $box, $amount))));
	if ($change) $change($tree['children'][0]);
	pg_cf_link_labels($tree);
	$form = new of_schedule_test_form($posted);
	$id = $product['id'];
	$values = pg_of_row_flags($product)['has_recurring_schedule'] ? _pg_of_schedule_values($product, $form, $prefill) : null;

	return pg_of_row_html($tree, $product, array('donation' => $form->get_field_value('donation_' . $id)), $prefill,
		$values ? _pg_of_schedule_html($id, $values) : '', 4, $values);
};
PHP;

	return "<?php\n" . '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . '; $shop = ' . var_export($shop, true) . ";\n"
		. $head . "\n" . '$run = function () use ($draw) {' . "\n" . $script . "\n};\n"
		. 'echo json_encode($shop["language"] === "en" ? $run() : pg_tr_hold_language($shop["language"], $run));' . "\n";
}

// $html as nested [tag, attributes, children or text]. A label is its words:
// a star the designer can style prints the same text as none. data-pg-bind
// tells the page editor which element holds a record's value.
function of_schedule_test_shape($html)
{
	$doc = new DOMDocument();
	@$doc->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>');
	$read = function ($el) use (&$read) {
		$attrs = array();
		foreach ($el->attributes as $a) {
			if ($a->name === 'data-pg-bind') continue;
			$attrs[$a->name] = in_array($a->name, array('selected', 'data-pg-date'), true) ? true : $a->value;
		}
		ksort($attrs);
		if ($el->nodeName === 'label') {
			return array('label', $attrs, trim($el->textContent));
		}
		$inside = array();
		foreach ($el->childNodes as $child) {
			if ($child->nodeType === XML_ELEMENT_NODE) {
				$inside[] = $read($child);
			} elseif (trim($child->nodeValue) !== '') {
				$inside[] = trim($child->nodeValue);
			}
		}

		return array($el->nodeName, $attrs, $inside);
	};

	return $read($doc->getElementsByTagName('body')->item(0));
}

// The rows of one shop, each drawn from the section and from the elements:
// every kind of product, a first visit and a refused one.
function of_schedule_test_rows()
{
	return <<<'PHP'
	$products = array(
		'without a schedule'     => of_schedule_test_product(1, array('recurring' => 0)),
		'a monthly donation'     => of_schedule_test_product(2),
		'a schedule of the shop' => of_schedule_test_product(3, array('recurring_schedule_editable_by_customer' => 0)),
		'a yearly product'       => of_schedule_test_product(4, array('selection_type' => 'quantity', 'payment_period' => 'Yearly', 'number_of_payments' => 5)),
		'until cancelled'        => of_schedule_test_product(5, array('number_of_payments' => 0)),
		'out of stock'           => of_schedule_test_product(6, array('available' => false)),
	);
	$posted = array('refused' => array('recurring_number_of_payments_2' => true), 'recurring_payment_period_2' => 'Weekly', 'recurring_number_of_payments_2' => '3"<b>', 'recurring_start_date_2' => '31/2/20',
		'donation_2' => '25', 'recurring_payment_period_4' => '', 'recurring_number_of_payments_4' => '0', 'recurring_start_date_4' => '');
	$out = array();
	foreach ($products as $name => $p) {
		$out[$name] = array($draw($p, array(), true, false), $draw($p, array(), true, true));
		$out[$name . ', refused'] = array($draw($p, $posted, false, false), $draw($p, $posted, false, true));
	}
	return $out;
PHP;
}

function test_order_form_schedule_open_prints_the_same()
{
	$shops = array(
		'a shop with no card'            => array(),
		'a shop in the US'               => array('dates' => 'month_day', 'card' => true, 'gateway' => 'Authorize.Net'),
		'a gateway that starts itself'   => array('card' => true, 'gateway' => 'ClearCommerce'),
		'a gateway that needs a number'  => array('dates' => 'month_day', 'card' => true, 'gateway' => 'First Data Global Gateway'),
		'a shop in Germany'              => array('language' => 'de', 'card' => true, 'gateway' => 'PayPal Payments Pro'),
		'a shop in France'               => array('language' => 'fr'),
		'a shop in Turkey'               => array('language' => 'tr'),
		'a right-to-left site'           => array('language' => 'ar'),
	);
	// The start date a row opens with is counted from the moment it is drawn.
	$answers = pg_test_in_one(PG_TEST_ONE_DAY, function () use ($shops) {
		return of_schedule_test_run($shops, of_schedule_test_rows());
	});
	foreach ((array) $answers as $shop => $rows) {
		foreach ($rows as $name => $html) {
			pg_assert_same(of_schedule_test_shape($html[0]), of_schedule_test_shape($html[1]), $shop . ': ' . $name);
		}
		foreach (array('the elements' => 1, 'the section' => 0) as $drawn => $at) {
			$box = function ($row) use ($rows, $at) {
				return preg_match('/<input[^>]*name="recurring_number_of_payments_\d"[^>]*>/', $rows[$row][$at], $m) ? $m[0] : '';
			};
			pg_assert_contains('is-invalid', $box('a monthly donation, refused'), $shop . ': ' . $drawn . ' mark the refused number');
			pg_assert_false(strpos($box('a yearly product, refused') . $box('a monthly donation'), 'is-invalid') !== false, $shop . ': ' . $drawn . ' mark no other');
			pg_assert_contains('inputmode="numeric"', $box('a monthly donation'), $shop . ': ' . $drawn . ' ask for the number keys');
		}
		$fields = ($shop === 'a gateway that starts itself') ? 2 : 3;
		pg_assert_same($fields, preg_match_all('/name="recurring_\w+_2"/', $rows['a monthly donation'][1]), $shop . ': every control is there');
		pg_assert_false(strpos($rows['without a schedule'][1] . $rows['a schedule of the shop'][1] . $rows['out of stock'][1], 'recurring_') !== false, $shop . ': none without a schedule');
		if (in_array($shop, array('a shop in Germany', 'a shop in France', 'a shop in Turkey'), true)) {
			pg_assert_false((bool) preg_match('/>\s*(Payment Schedule|Monthly|\(leave blank)/', $rows['a monthly donation'][1]), $shop . ': in the site\'s words');
		}
	}
}

function test_order_form_schedule_open_writes_the_date_in_the_sites_order()
{
	$formats = array('month_day' => 'n/j/Y', 'day_month' => 'j/n/Y');
	$shops = array('month_day' => array('dates' => 'month_day'), 'day_month' => array('dates' => 'day_month'));
	list($day, $answers) = pg_test_in_one(PG_TEST_ONE_DAY, function () use ($shops) {
		return array(time() + 86400 * 3, of_schedule_test_run($shops, 'return array($draw(of_schedule_test_product(2)));'));
	});
	foreach ((array) $answers as $order => $html) {
		$format = $formats[$order];
		pg_assert_contains('value="' . gmdate($format, $day) . '"', $html[0], $order);
		pg_assert_true(preg_match('/<input[^>]*id="recurring_start_date_2[^>]*data-pg-date/', $html[0]) === 1, 'on the date control');
	}
}

function test_order_form_schedule_open_with_a_control_removed_or_doubled()
{
	$script = <<<'PHP'
	$p = of_schedule_test_product(2);
	$without = function ($fields) {
		return function (&$row) use ($fields) {
			$cells = &$row['children'][1]['children'][0]['children'][1]['children'];
			$cells = array_values(array_diff_key($cells, array_flip($fields)));
		};
	};
	$bare = function (&$row) {
		foreach ($row['children'][1]['children'] as &$n) unset($n['props']['_bindings']);
		unset($n, $row['children'][1]['props']['_bindings']);
	};
	return array(
		'period'  => $draw($p, array(), true, true, $without(array(0))),
		'count'   => $draw($p, array(), true, true, $without(array(1))),
		'alone'   => $draw($p, array(), true, true, $without(array(0, 2))),
		'none'    => $draw($p, array(), true, true, $without(array(0, 1, 2))),
		'doubled' => $draw($p, array(), true, true, function (&$row) { $row['children'][] = $row['children'][1]; }),
		'both'    => $draw($p, array(), true, true, function (&$row) { $row['children'][] = pg_sw_part_el('div', '', 'S', array('_bindings' => array('section' => 'recurring_schedule'))); }),
		'bare'    => $draw(of_schedule_test_product(3, array('recurring' => 0)), array(), true, true, $bare),
	);
PHP;
	$shops = array('any number' => array(), 'needs a number' => array('card' => true, 'gateway' => 'First Data Global Gateway'));
	foreach ((array) of_schedule_test_run($shops, $script) as $shop => $html) {
		$needs = $shop === 'needs a number';
		$names = function ($h) {
			preg_match_all('/name="(recurring_\w+)"/', $h, $m);
			sort($m[1]);
			return $m[1];
		};
		$all = array('recurring_number_of_payments_2', 'recurring_payment_period_2', 'recurring_start_date_2');
		pg_assert_same($all, $names($html['period']), 'the frequency comes back');
		pg_assert_same($all, $names($html['alone']), 'and what is required beside a control left alone');
		pg_assert_same(3, preg_match_all('/class="col-sm-4"/', $html['alone']), 'each in its own box');
		pg_assert_same($needs ? $all : array_values(array_slice($all, 1)), $names($html['count']), 'the number of payments only where it is required');
		pg_assert_same(array(), $names($html['none']), 'a schedule taken away stays away');
		pg_assert_same($all, $names($html['doubled']), 'a copied schedule prints once');
		pg_assert_same(1, substr_count($html['doubled'], '<fieldset'), 'with one box');
		pg_assert_same($all, $names($html['both']), 'nor does a section beside it print another');
		pg_assert_same(array(), $names($html['bare']), 'a product without a schedule prints no control, whatever the conditions');
		pg_assert_false(strpos($html['bare'], 'form-text') !== false || strpos($html['bare'], '<label') !== false, 'nor its label or its hint');
		foreach (array('period', 'count', 'alone', 'doubled') as $case) {
			preg_match_all('/for="([^"]*)"/', $html[$case], $for);
			foreach ($for[1] as $id) pg_assert_same(1, substr_count($html[$case], ' id="' . $id . '"'), $case . ': the label finds its control ' . $id);
			pg_assert_same(substr_count($html[$case], '<label'), count($for[1]), $case . ': every label has one');
		}
	}
}

function test_order_form_schedule_open_keeps_the_designers_changes()
{
	$html = of_schedule_test_run(array('a shop' => array()), <<<'PHP'
	return array($draw(of_schedule_test_product(2), array(), true, true, function (&$row) {
		$set = &$row['children'][1]['children'][0];
		$set['children'][0]['props']['text'] = 'How often?';
		$cells = &$set['children'][1]['children'];
		$cells[0]['children'][1]['props']['id'] = 'my-period';
		$cells[2]['props']['cssClass'] = 'col-12';
		$cells[2]['children'][1]['props']['_attrs'][0]['value'] = 'date';
		$cells = array_reverse($cells);
	}));
PHP
	);
	if ($html === null) {
		return;
	}
	$html = $html['a shop'][0];
	pg_assert_contains('How often?', $html, 'a heading rewritten');
	pg_assert_contains('class="col-12"', $html, 'a box restyled');
	pg_assert_true(preg_match('/<select[^>]*id="(my-period[^"]*)"/', $html, $m) === 1 && strpos($html, 'for="' . $m[1] . '"') !== false, 'an id of the designer is kept and labelled');
	pg_assert_true(strpos($html, 'name="recurring_start_date_2"') < strpos($html, 'name="recurring_payment_period_2"'), 'in the designer\'s order');
	pg_assert_false(strpos($html, 'type="date"') !== false, 'the date is typed in the site\'s order');
	pg_assert_false(strpos($html, 'Filled by the server') !== false, 'the sample option is not printed');
}

// The body of the named designer function, up to the next one at its indentation.
function of_schedule_test_function($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($source, '    function ' . $name . '(');
	pg_assert_true($from !== false, 'the designer has ' . $name . '()');
	$to = strpos($source, "\n    function ", $from + 10);

	return substr($source, $from, $to - $from);
}

// What a script prints as JSON beside the designer's functions; null without Node.
function of_schedule_test_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	$head = "function _sdT(s, v, plain) { return plain || s; }\nfunction _sdAnyParent() { return null; }\nfunction esc(s) { return s; }\n"
		. "function _getSystemWidgetRegionType() { return 'order_form'; }\n"
		. "function createNode(type, props, children) { return { type: type, props: props || {}, children: children || [] }; }\n";
	foreach (array('_sdPartEl', '_sdOrderFormPart', '_sdOrderFormOpens', '_sdOrderFormSectionToTree', '_sdOrderFormSectionSample') as $fn) {
		$head .= of_schedule_test_function($fn) . "\n";
	}
	$file = tempnam(sys_get_temp_dir(), 'pgofopen');
	file_put_contents($file, str_replace('/*designer*/', $head, $script));
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_order_form_schedule_open_designer_twin()
{
	$js = of_schedule_test_node("/*designer*/
		var box = function (b) { return createNode('semantic', { tag: 'div', cssClass: 'p-2', _bindings: b }); };
		var doc = { createElement: function () { return { style: {}, setAttribute: function () {} }; } };
		console.log(JSON.stringify({ part: _sdOrderFormPart('recurring_schedule'), other: _sdOrderFormPart('x'),
			plain: _sdOrderFormSectionToTree(box({ section: 'recurring_schedule' })), bound: _sdOrderFormSectionToTree(box({ section: 'recurring_schedule', eo_visible_if: 'x' })),
			no: _sdOrderFormSectionToTree(box({ section: 'x' })), sample: _sdOrderFormSectionSample('recurring_schedule', doc).innerHTML, none: _sdOrderFormSectionSample('x', doc) }));");
	if ($js === null) {
		return;
	}
	$sort = function ($v) use (&$sort) {
		if (!is_array($v)) return $v;
		ksort($v);
		return array_map($sort, $v);
	};
	$php = pg_tr_hold_language('en', function () { return pg_of_part('recurring_schedule'); });
	pg_assert_same($sort($php), $sort($js['part']), 'the designer and the server build the same elements');
	pg_assert_same(array(array(), null, null), array($js['other'], $js['no'], $js['none']), 'another section does not open');
	pg_assert_same(array('tag' => 'div', 'cssClass' => 'p-2', '_bindings' => array('eo_visible_if' => 'has_recurring_schedule')), $js['plain']['props'],
		'the box keeps its class and goes with the schedule, as the section\'s did');
	pg_assert_same('x', $js['bound']['props']['_bindings']['eo_visible_if'], 'a condition of its own stays');
	pg_assert_same($js['part'], $js['plain']['children'], 'and it takes the elements');
	pg_assert_same(3, substr_count($js['sample'], 'col-sm-4'), 'the section unopened shows its three fields on the canvas');
}

// The one click handler all "Convert to design elements" buttons share,
// taken from the designer's source and clicked with the section selected.
function test_order_form_schedule_open_by_the_shared_button()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$start = strpos($source, "document.querySelectorAll('#sd-properties [data-sd-op-open]')");
	pg_assert_true($start !== false, 'the shared button has its handler');
	$handler = substr($source, $start, strpos($source, "\n        });", $start) - $start) . "\n        });";
	// Whatever else the handler calls answers nothing.
	$stubs = '';
	preg_match_all('/(?<![\w.$])([A-Za-z_$][\w$]*)\s*\(/', $handler, $calls);
	foreach (array_diff(array_unique($calls[1]), array('function', 'if', 'return', 'typeof', 'saveState', '_sdOrderFormSectionToTree')) as $name) {
		$stubs .= 'function ' . $name . "() { return null; }\n";
	}
	$js = of_schedule_test_node("/*designer*/\n" . $stubs
		. "function saveState() { saved++; }\nvar saved = 0, click, selectedNodes = [1];\n"
		. "var document = { querySelectorAll: function () { return [{ addEventListener: function (type, fn) { click = fn; } }]; } };\n"
		. "var selectedNode = createNode('semantic', { tag: 'div', _bindings: { section: 'recurring_schedule' } });\n"
		. $handler . "\nclick.call({}, {});\n"
		. "console.log(JSON.stringify({ node: selectedNode, saved: saved, part: _sdOrderFormPart('recurring_schedule') }));");
	if ($js === null) {
		return;
	}
	pg_assert_same($js['part'], $js['node']['children'], 'the button opens the section into its elements');
	pg_assert_true(empty($js['node']['props']['_bindings']['section']), 'and the section is gone');
	pg_assert_same(1, $js['saved'], 'with one step to undo');
}
