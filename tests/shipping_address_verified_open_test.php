<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Shipping Address widget's verified addresses box as
 * elements: the section verified_addresses keeps the markup and the script
 * it always printed (includes/fn/widgets_shipping_address.php), the elements
 * that take its place print the same box and behave the same under their
 * script, and the designer's twins (assets/js/style_designer.src.js) build
 * the same elements. The scripts and the twins run under Node; those checks
 * are skipped on a machine without it.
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

// The body of the named designer function, up to the next one at its indentation.
function sa_open_test_function($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($source, '    function ' . $name . '(');
	pg_assert_true($from !== false, 'the designer has ' . $name . '()');
	$to = strpos($source, "\n    function ", $from + 10);
	pg_assert_true($to !== false, $name . '() has an end');

	return substr($source, $from, $to - $from);
}

// What a script prints as JSON; null without Node.
function sa_open_test_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	$file = tempnam(sys_get_temp_dir(), 'pgsaopen');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// A verified address as _pg_sa_verified_addresses() reads it.
function sa_open_test_address($id, $company, $line, $city, $state_id, $state, $zip, $country, $country_name)
{
	return array('id' => $id, 'company' => $company, 'address_1' => $line, 'address_2' => '', 'city' => $city, 'state_id' => $state_id,
		'state_code' => $state, 'zip_code' => $zip, 'country_code' => $country, 'country_name' => $country_name,
		'label' => ($company !== '' ? $company : $line) . ', ' . $city);
}

function sa_open_test_states()
{
	return array(array('13', 'Tokyo', 'JP'), array('27', 'Osaka', 'JP'), array('5', 'California', 'US'), array('33', 'New York', 'US'));
}

// The addresses, the default country and the choices of each shop case:
// [pick list, value] in the order a visitor makes them, 'use' the button.
function sa_open_test_cases()
{
	$tokyo = sa_open_test_address('1', 'Naval Base "Y"', '1-1 Honcho', 'Chiyoda', '13', '13', '100-0001', 'JP', 'Japan');
	$osaka = sa_open_test_address('2', '', '2-4 <Umeda>', 'Osaka', '27', '27', '530-0001', 'JP', 'Japan');
	$ny = sa_open_test_address('3', 'Pier & Co', '12 Dock St', 'New York', '33', 'NY', '10001', 'US', 'United States');

	return array(
		'one address'                   => array(array($tokyo), 'JP', array(array('state', '13'), array('address', '1'), array('use', ''))),
		'several addresses'             => array(array($tokyo, $osaka), 'JP', array(array('state', '13'), array('state', '27'), array('address', '2'), array('use', ''))),
		'several countries'             => array(array($tokyo, $ny), 'JP', array(array('state', '13'), array('address', '1'), array('country', 'US'), array('state', '33'), array('address', '3'), array('use', ''))),
		'a country with no address'     => array(array($tokyo), 'US', array(array('state', '5'), array('state', ''), array('country', 'JP'))),
		'a country with no state'       => array(array($tokyo), 'AE', array(array('country', 'JP'), array('country', 'AE'), array('country', ''))),
		'no default country'            => array(array($ny), '', array(array('country', 'US'))),
	);
}

function sa_open_test_countries()
{
	return array(array('', ''), array('AE', 'الإمارات <العربية>'), array('JP', '日本'), array('US', 'United States & "co"'));
}

// The opened box as the widget prints it, inside the section's own element.
function sa_open_test_draw($default, $offered = true, $change = null)
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(pg_sw_part_el('div', '', 'Box', array(), pg_sa_part('verified_addresses'))));
	if ($change) {
		$change($tree);
	}
	_eo_apply_visibility_bindings($tree, array('has_verified_addresses' => $offered));
	$open = pg_sa_verified_open($tree, 'pg-sa-verified-w4', sa_open_test_countries(), $default, $offered);
	pg_cf_link_labels($tree);

	return array($open, trim(_render_tree_node($tree, 0, 0)));
}

// The box in $html as nested [tag, attributes, children or text]; the box's
// own id, which only the section carries, is left out.
function sa_open_test_shape($html)
{
	$doc = new DOMDocument();
	@$doc->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>');
	$xpath = new DOMXPath($doc);
	$box = $xpath->query('//div[contains(@class, "pg-sa-verified")]')->item(0);
	pg_assert_true($box !== null, 'the box is printed');
	$box->removeAttribute('id');
	$read = function ($el) use (&$read) {
		$attrs = array();
		foreach ($el->attributes as $a) {
			if ($a->value === '' && $a->name === 'class') continue;
			$attrs[$a->name] = in_array($a->name, array('hidden', 'selected'), true) ? true : $a->value;
		}
		ksort($attrs);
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

	return $read($box);
}

// Runs a box's script over its pieces and makes the choices: what a visitor
// sees after the load and after each choice, and what the form is filled with.
function sa_open_test_play($html, $script, $steps)
{
	$doc = new DOMDocument();
	@$doc->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>');
	$parts = array();
	foreach ((new DOMXPath($doc))->query('//*[@data-pg-sa-v]') as $el) {
		$value = '';
		foreach ($el->getElementsByTagName('option') as $option) {
			if ($option->hasAttribute('selected')) $value = $option->getAttribute('value');
		}
		$parts[$el->getAttribute('data-pg-sa-v')] = array('hidden' => $el->hasAttribute('hidden'), 'value' => $value);
	}
	$code = preg_replace('#^<script>|</script>$#', '', $script);

	return sa_open_test_node('
		var parts = ' . json_encode($parts) . ', steps = ' . json_encode($steps) . ', els = {}, fields = {}, order = [];
		function Option(t, v) { this.t = t; this.v = v; }
		function el(p) {
			var on = {}, css = {}, kids = [], text = "", cls = {};
			return { hidden: p.hidden, value: p.value,
				style: { getPropertyValue: function (n) { return (css[n] || [""])[0]; }, getPropertyPriority: function (n) { return (css[n] || ["", ""])[1] || ""; },
					setProperty: function (n, v, i) { css[n] = [v, i || ""]; }, removeProperty: function (n) { delete css[n]; } },
				classList: { toggle: function (c, b) { cls[c] = !!b; } },
				set innerHTML(v) { kids = []; }, set textContent(v) { kids = []; text = v; },
				appendChild: function (k) { kids.push(k); },
				addEventListener: function (n, f) { on[n] = f; }, dispatchEvent: function (e) { if (on[e.type]) on[e.type](); }, fire: function (n) { on[n](); },
				seen: function () { return this.hidden ? null : [text, kids.map(function (k) { return k.v !== undefined ? [k.v, k.t] : k; }), !!cls["text-danger"]]; },
				css: function () { return css; } };
		}
		Object.keys(parts).forEach(function (n) { els[n] = el(parts[n]); });
		["company", "address_1", "address_2", "city", "zip_code", "country", "state"].forEach(function (n) { fields[n] = { value: "", dispatchEvent: function () { order.push(n + "=" + this.value); } }; });
		function find(s) { var m = s.match(/data-pg-sa-v=([a-z-]+)/); if (m) return els[m[1]] || null; m = s.match(/name="([a-z0-9_]+)"/); return fields[m[1]] || null; }
		var document = { getElementById: function () { return { querySelector: find }; }, createElement: function (t) { return t; }, createTextNode: function (t) { return t; } };
		function Event(t) { this.type = t; }
		function look() { var o = {}; Object.keys(els).forEach(function (n) { o[n] = els[n].seen(); }); o.value = els.country.value; return o; }
		' . $code . '
		var out = [look()];
		steps.forEach(function (s) { if (s[0] === "use") els.use.fire("click"); else { els[s[0]].value = s[1]; els[s[0]].fire("change"); } out.push(look()); });
		var filled = {}; Object.keys(fields).forEach(function (n) { filled[n] = fields[n].value; });
		var wrong = Object.keys(els).filter(function (n) { var d = els[n].css().display; return d && (d[0] === "none") !== els[n].hidden; });
		console.log(JSON.stringify({ seen: out, filled: filled, order: order, wrong: wrong }));');
}

function test_shipping_address_verified_open_prints_the_same_box()
{
	foreach (array('JP', 'US', 'AE', '') as $default) {
		list($open, $html) = sa_open_test_draw($default);
		pg_assert_true($open, 'the box is open');
		$before = pg_sa_verified_box_html('pg-sa-verified-w4', sa_open_test_countries(), $default);
		pg_assert_same(sa_open_test_shape($before), sa_open_test_shape($html), 'the box with the default country "' . $default . '"');
	}
}

function test_shipping_address_verified_open_prints_the_same_box_in_other_languages()
{
	// Arabic has no language file of its own: its site prints the same words
	// in both forms, right to left by the page's direction.
	foreach (array('de' => 'Select a Country:', 'fr' => 'Select a Country:', 'tr' => 'Select a Country:', 'ar' => '') as $code => $translated) {
		pg_tr_hold_language($code, function () use ($code, $translated) {
			list(, $html) = sa_open_test_draw('JP');
			$before = pg_sa_verified_box_html('pg-sa-verified-w4', sa_open_test_countries(), 'JP');
			pg_assert_same(sa_open_test_shape($before), sa_open_test_shape($html), 'the box in ' . $code);
			if ($translated !== '') {
				pg_assert_false(strpos($html, $translated) !== false, 'and not in English in ' . $code);
			}
		});
	}
}

function test_shipping_address_verified_open_without_an_address()
{
	list($open, $html) = sa_open_test_draw('JP', false);
	pg_assert_false($open, 'no script without a verified address');
	pg_assert_false(strpos($html, 'pg-sa-verified') !== false, 'and no box');

	// The condition taken off the box by the designer.
	list($open, $html) = sa_open_test_draw('JP', false, function (&$tree) {
		unset($tree['children'][0]['children'][0]['props']['_bindings']);
	});
	pg_assert_false($open, 'no script either');
	pg_assert_same('', trim(strip_tags($html)), 'nor a list that does nothing');
}

function test_shipping_address_verified_open_with_a_piece_removed_or_doubled()
{
	list($open, $html) = sa_open_test_draw('JP', true, function (&$tree) {
		array_splice($tree['children'][0]['children'][0]['children'], 1, 1);
	});
	pg_assert_false($open, 'without the state list the box does not work');
	pg_assert_false(strpos($html, '<select') !== false, 'so no list is printed');

	list($open, $html) = sa_open_test_draw('JP', true, function (&$tree) {
		$tree['children'][0]['children'][] = $tree['children'][0]['children'][0];
	});
	pg_assert_true($open, 'a copied box leaves the first at work');
	foreach (array('country', 'state', 'address') as $part) {
		pg_assert_same(1, substr_count($html, 'id="pg-sa-verified-w4-' . $part . '"'), 'one ' . $part . ' list');
	}
}

function test_shipping_address_verified_open_keeps_the_designers_changes()
{
	list(, $html) = sa_open_test_draw('JP', true, function (&$tree) {
		$box = &$tree['children'][0]['children'][0];
		$box['children'][0]['children'][0]['props']['text'] = 'Where to?';
		$box['children'][1]['props']['cssClass'] = 'd-flex gap-2';
		$box['children'][1]['children'][1]['props']['id'] = 'my-state';
	});
	pg_assert_contains('Where to?', $html, 'a label rewritten');
	pg_assert_true(preg_match('/<div[^>]*class="d-flex gap-2"[^>]*hidden/', $html) === 1, 'a box restyled still waits hidden');
	pg_assert_contains('for="my-state"', $html, 'an id of the designer is kept and labelled');
	pg_assert_false(strpos($html, h(lang('The chosen address'))) !== false, 'the sample words are not printed');
	pg_assert_false(strpos($html, h(lang('Filled by the server'))) !== false, 'nor the sample option');
}

function test_shipping_address_verified_open_works_as_the_section()
{
	foreach (sa_open_test_cases() as $case => $c) {
		list($addresses, $default, $steps) = $c;
		$before = sa_open_test_play(pg_sa_verified_box_html('pg-sa-verified-w4', sa_open_test_countries(), $default),
			pg_sa_verified_script('f', 'pg-sa-verified-w4', sa_open_test_states(), $addresses), $steps);
		if ($before === null) {
			return;
		}
		list(, $html) = sa_open_test_draw($default);
		$after = sa_open_test_play($html, pg_sa_verified_script('f', '', sa_open_test_states(), $addresses), $steps);
		pg_assert_same($before, $after, $case);
		pg_assert_same(array(), $after['wrong'], $case . ': the inline display follows the hidden attribute');
		if ($case === 'several countries') {
			pg_assert_same('US', $after['filled']['country'], 'the last address fills the form');
			pg_assert_same('NY', $after['filled']['state'], 'with its state');
			pg_assert_same(array('country=US'), $after['order'], 'the country tells the state control');
		}
		if ($case === 'a country with no address') {
			pg_assert_true($after['seen'][1]['message'][2], 'a state with no address says so');
		}
	}
}

function test_shipping_address_verified_section_script_is_unchanged()
{
	$js = pg_sa_verified_script('f', 'box', sa_open_test_states(), array());
	pg_assert_contains('b=document.getElementById("box");', $js, 'the section is looked for by its id');
	pg_assert_contains('function show(n,on){var e=q(n);if(e)e.hidden=!on;}function say(t,bad){if(!msg)return;msg.textContent=t;msg.classList.toggle("text-danger",bad);msg.hidden=false;}', $js,
		'and hidden by the attribute alone');
}

function test_shipping_address_verified_open_designer_twin()
{
	$script = "function _sdT(s) { return s; }\nfunction _sdAnyParent() { return null; }\n"
		. "function _getSystemWidgetRegionType() { return 'shipping_address_and_arrival'; }\n"
		. "function createNode(type, props, children) { return { type: type, props: props || {}, children: children || [] }; }\n";
	foreach (array('_sdPartEl', '_sdShippingAddressPart', '_sdShippingAddressOpens', '_sdShippingAddressSectionToTree') as $fn) {
		$script .= sa_open_test_function($fn) . "\n";
	}
	$js = sa_open_test_node($script . "var node = createNode('semantic', { tag: 'div', cssClass: 'p-2', _bindings: { section: 'verified_addresses', eo_visible_if: 'x' } });
		console.log(JSON.stringify({ part: _sdShippingAddressPart('verified_addresses'), other: _sdShippingAddressPart('custom_shipping_form'), open: _sdShippingAddressSectionToTree(node),
			no: _sdShippingAddressSectionToTree(createNode('semantic', { tag: 'div', _bindings: { section: 'custom_shipping_form' } })) }));");
	if ($js === null) {
		return;
	}
	$sort = function ($v) use (&$sort) {
		if (!is_array($v)) return $v;
		ksort($v);
		return array_map($sort, $v);
	};
	$php = pg_tr_hold_language('en', function () { return pg_sa_part('verified_addresses'); });
	pg_assert_same($sort($php), $sort($js['part']), 'the designer and the server build the same elements');
	pg_assert_same(array(), $js['other'], 'another section does not open');
	pg_assert_same(null, $js['no'], 'nor is it changed');
	pg_assert_same(array('tag' => 'div', 'cssClass' => 'p-2', '_bindings' => array('eo_visible_if' => 'x')), $js['open']['props'], 'the box keeps its class and its other binding');
	pg_assert_same($js['part'], $js['open']['children'], 'and takes the elements');
}

// The one click handler all "Convert to design elements" buttons share,
// taken from the designer's source and clicked with the section selected.
function test_shipping_address_verified_open_by_the_shared_button()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$start = strpos($source, "document.querySelectorAll('#sd-properties [data-sd-op-open]')");
	pg_assert_true($start !== false, 'the shared button has its handler');
	$end = strpos($source, "\n        });", $start);
	$handler = substr($source, $start, $end - $start) . "\n        });";

	$script = "function _sdT(s) { return s; }\nfunction _sdAnyParent() { return null; }\n"
		. "function _getSystemWidgetRegionType() { return 'shipping_address_and_arrival'; }\n"
		. "function createNode(type, props, children) { return { type: type, props: props || {}, children: children || [] }; }\n"
		. "function saveState() { saved++; }\nvar saved = 0, click, selectedNodes = [1];\n"
		. "var document = { querySelectorAll: function () { return [{ addEventListener: function (type, fn) { click = fn; } }]; } };\n";
	foreach (array('_sdPartEl', '_sdShippingAddressPart', '_sdShippingAddressOpens', '_sdShippingAddressSectionToTree') as $fn) {
		$script .= sa_open_test_function($fn) . "\n";
	}
	// Whatever else the handler calls (the other widgets' converters, the
	// drawing of the screen) answers nothing.
	preg_match_all('/(?<![\w.$])([A-Za-z_$][\w$]*)\s*\(/', $handler, $calls);
	foreach (array_unique($calls[1]) as $name) {
		if (in_array($name, array('function', 'if', 'return', 'typeof'), true) || strpos($script, 'function ' . $name . '(') !== false) {
			continue;
		}
		$script .= 'function ' . $name . "() { return null; }\n";
	}
	$js = sa_open_test_node($script . "var selectedNode = createNode('semantic', { tag: 'div', _bindings: { section: 'verified_addresses' } });\n"
		. $handler . "\nclick.call({}, {});\n"
		. "console.log(JSON.stringify({ node: selectedNode, saved: saved, part: _sdShippingAddressPart('verified_addresses') }));");
	if ($js === null) {
		return;
	}
	pg_assert_same($js['part'], $js['node']['children'], 'the button opens the section into its elements');
	pg_assert_true(empty($js['node']['props']['_bindings']['section']), 'and the section is gone');
	pg_assert_same(1, $js['saved'], 'with one step to undo');
}
