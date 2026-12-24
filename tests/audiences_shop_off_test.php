<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule editor of a contact group while the shop is switched
 * off: which conditions need the shop, what the editor offers a new and a
 * stored condition (assets/js/pg_audience_editor.js, run in Node), and what
 * the save refuses.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function audiences_shop_off_test_rules(array $conditions)
{
	return json_encode(array('match' => 'all', 'conditions' => $conditions));
}

function test_audiences_shop_off_marks_what_the_shop_feeds()
{
	$needs = array(
		'customer', 'order_count', 'order_total', 'last_order', 'bought_product', 'bought_product_group', 'left_cart', 'rhythm_stage',
		'returned', 'subscription', 'visited', 'landing_page', 'utm_source', 'utm_campaign', 'interest_product_group',
	);
	$marked = function (array $list, $id) {
		$out = array();

		foreach ($list as $entry) {
			if ($entry['shop']) {
				$out[] = $entry[$id];
			}
		}

		return $out;
	};
	$off = pg_audience_editor_data(false);
	$on = pg_audience_editor_data(true);

	pg_assert_same($needs, $marked($off['conditions'], 'key'), 'shop off');
	pg_assert_same(array('contract:preinfo', 'contract:contract'), $marked($off['consents'], 'id'), 'the answers only a checkout gives');
	pg_assert_same(array(), $marked($on['conditions'], 'key'), 'shop on: nothing marked');
	pg_assert_same(array(), $marked($on['consents'], 'id'), 'shop on: no consent marked');
	pg_assert_same(count($on['conditions']), count($off['conditions']), 'the catalogue stays whole, a stored condition is read from it');
}

function test_audiences_shop_off_save_refuses_new_and_keeps_stored()
{
	$orders = array('key' => 'order_count', 'op' => 'gte', 'value' => 2);
	$country = array('key' => 'country', 'op' => 'eq', 'value' => 'DE');
	$preinfo = array('key' => 'consent', 'op' => 'granted', 'value' => 'contract:preinfo');
	$marketing = array('key' => 'consent', 'op' => 'granted', 'value' => 'email:marketing');
	$stored = audiences_shop_off_test_rules(array($orders, $country));
	$refused = function (array $conditions, $stored, $on = false) {
		return pg_audience_shop_refused(audiences_shop_off_test_rules($conditions), $stored, $on);
	};

	pg_assert_true($refused(array($orders), null), 'a first rule');
	pg_assert_true($refused(array($orders), ''), 'a first rule on an empty column');
	pg_assert_true($refused(array(array('match' => 'any', 'conditions' => array($orders))), null), 'in a nested group');
	pg_assert_true($refused(array($orders, $orders), $stored), 'a second one beside the stored one');
	pg_assert_true($refused(array(array('key' => 'customer', 'op' => 'yes')), $stored), 'another shop condition in its place');
	pg_assert_true($refused(array($preinfo), audiences_shop_off_test_rules(array($marketing))), 'a consent only the checkout asks');

	pg_assert_false($refused(array($orders, $country), $stored), 'saved as it is');
	pg_assert_false($refused(array(array('key' => 'order_count', 'op' => 'lte', 'value' => 9)), $stored), 'its value and operator changed');
	pg_assert_false($refused(array($country, array('match' => 'any', 'conditions' => array($orders))), $stored), 'moved into a nested group');
	pg_assert_false($refused(array($country), $stored), 'removed');
	pg_assert_false($refused(array($preinfo, $marketing), audiences_shop_off_test_rules(array($preinfo))), 'a stored consent');
	pg_assert_false($refused(array(array('key' => 'interest_score', 'op' => 'gte', 'value' => 50), array('key' => 'interest_folder', 'op' => 'yes', 'value' => 4)), null), 'interest from page visits');
	pg_assert_false($refused(array($orders, $orders, $preinfo), null, true), 'shop on');
}

function test_audiences_shop_off_screen_asks_before_it_saves()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_contact_group.php');
	$check = strpos($screen, "pg_audience_save_refusals(\$id, \$posted_rules, \$group_rules['rules'], ");

	pg_assert_true($check !== false, 'asked with the stored row, not the request');
	pg_assert_true($check < strpos($screen, 'pg_audience_save($id'), 'before the write');
}

// Runs the editor in Node on a small document and returns what $steps log;
// null when Node cannot run.
function audiences_shop_off_test_run($rules, $shop_on, $steps)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$tmp = @tempnam(sys_get_temp_dir(), 'pgau');

	if ($tmp === false) {
		return null;
	}

	$text = array('shop_off' => 'shop off');
	$config = array('catalogue' => pg_audience_editor_data($shop_on, true), 'rules' => $rules, 'labels' => array(), 'source' => '', 'group' => 1, 'text' => $text);

	file_put_contents($tmp, 'var CONFIG = ' . json_encode(json_encode($config)) . ', SCRIPT = ' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_audience_editor.js') . ';
function Node_(tag) { this.tag = tag; this.attrs = {}; this.children = []; this.parentNode = null; this.own = ""; this.listeners = {}; }
Node_.prototype = {
	setAttribute: function (n, v) { this.attrs[n] = String(v); },
	getAttribute: function (n) { return n in this.attrs ? this.attrs[n] : null; },
	hasAttribute: function (n) { return n in this.attrs; },
	appendChild: function (c) { c.parentNode = this; this.children.push(c); return c; },
	removeChild: function (c) { this.children.splice(this.children.indexOf(c), 1); },
	replaceChild: function (f, o) { f.parentNode = this; this.children[this.children.indexOf(o)] = f; },
	addEventListener: function (n, f) { this.listeners[n] = f; },
	focus: function () {},
	contains: function () { return true; },
	all: function () { return this.children.reduce(function (l, c) { return l.concat([c], c.all()); }, []); },
	is: function (s) { var m = s.match(/^\[([\w-]+)(?:="(.*)")?\]$/); return !!m && this.hasAttribute(m[1]) && (m[2] === undefined || this.attrs[m[1]] === m[2]); },
	closest: function (s) { var n = this; while (n && !n.is(s)) { n = n.parentNode; } return n; },
	querySelectorAll: function (s) { return this.all().filter(function (n) { return n.is(s); }); },
	querySelector: function (s) {
		if (s.indexOf(":scope") !== 0) { return this.querySelectorAll(s)[0] || null; }
		var level = [this];
		s.split(">").slice(1).forEach(function (step) {
			var deep = step.trim().split(" ");
			level = level.reduce(function (l, n) { return l.concat(n.children); }, []).filter(function (n) {
				return deep[0].charAt(0) === "[" ? n.is(deep[0]) : (deep[0].charAt(0) === "." ? (n.attrs["class"] || "").split(" ").indexOf(deep[0].slice(1)) >= 0 : n.tag === deep[0]);
			});
			if (deep[1]) { level = level.reduce(function (l, n) { return l.concat(n.querySelectorAll(deep[1])); }, []); }
		});
		return level[0] || null;
	},
	get firstChild() { return this.children[0]; },
	get lastChild() { return this.children[this.children.length - 1]; },
	get textContent() { return this.own; },
	set textContent(v) { this.own = v; this.children = []; },
	get id() { return this.attrs.id || ""; },
	set id(v) { this.attrs.id = v; },
	get options() { return this.all().filter(function (n) { return n.tag === "option"; }); },
	get value() {
		if (this.tag !== "select") { return this.attrs.value || ""; }
		var o = this.options, on = o.filter(function (n) { return n.selected || n.hasAttribute("selected"); })[0] || o[0];
		return o.length ? on.attrs.value : "";
	},
	set value(v) {
		if (this.tag !== "select") { this.attrs.value = String(v); return; }
		this.options.forEach(function (n) { delete n.attrs.selected; n.selected = n.attrs.value === String(v); });
	}
};
var root = new Node_("div"), store = new Node_("input");
root.setAttribute("data-pg-audience", CONFIG);
global.window = {};
global.document = {
	readyState: "complete",
	createElement: function (t) { return new Node_(t); },
	addEventListener: function () {},
	getElementById: function (i) { return i === "pg_audience_editor" ? root : (i === "rules" ? store : null); }
};
require("vm").runInThisContext(require("fs").readFileSync(SCRIPT, "utf8"));
function rows() { return root.querySelectorAll("[data-kind=\"condition\"]"); }
function part(row, name) { return row.querySelectorAll("[data-part=\"" + name + "\"]")[0]; }
function texts(node) { return node.options.map(function (n) { return n.own; }); }
function choose(node, value) { node.value = value; root.listeners.change({ target: node }); }
function press(action) { root.listeners.click({ target: root.querySelectorAll("[data-action=\"" + action + "\"]").pop() }); }
var log = [];
' . $steps . '
console.log(JSON.stringify(log));');

	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 12)));

	return json_decode(implode("\n", $out), true);
}

function test_audiences_shop_off_editor_keeps_a_stored_condition_marked()
{
	$rules = array('match' => 'all', 'conditions' => array(
		array('key' => 'order_count', 'op' => 'gte', 'value' => 2),
		array('match' => 'any', 'conditions' => array(array('key' => 'consent', 'op' => 'granted', 'value' => 'contract:preinfo'))),
	));
	$log = audiences_shop_off_test_run($rules, false, '
log.push(JSON.parse(store.value));
log.push(texts(part(rows()[0], "key")).filter(function (t) { return /shop off|Has bought|Total spent|Visited/.test(t); }));
log.push(texts(part(rows()[1], "value")));
choose(part(rows()[0], "op"), "lte");
log.push([part(rows()[0], "key").value, part(rows()[0], "op").value, part(rows()[0], "value").value]);
choose(part(rows()[0], "key"), "country");
log.push(texts(part(rows()[0], "key")).indexOf("Number of orders (shop off)") >= 0);
choose(part(rows()[0], "key"), "order_count");
log.push(part(rows()[0], "key").value);
choose(part(rows()[1], "value"), "email:marketing");
choose(part(rows()[1], "op"), "not_granted");
log.push(texts(part(rows()[1], "value")).indexOf("Pre-information form (shop off)") >= 0);
');

	if ($log === null) {
		return;
	}

	pg_assert_same($rules, $log[0], 'opened and not changed, the rules are posted as stored');
	pg_assert_same(array('Number of orders (shop off)'), $log[1], 'its own condition stays, marked; the others are not offered');
	pg_assert_true(in_array('Pre-information form (shop off)', $log[2], true), 'a stored consent stays, marked');
	pg_assert_false(in_array('Distance sales contract', $log[2], true), 'the other checkout consent is not offered');
	pg_assert_same(array('order_count', 'lte', '2'), $log[3], 'another operator keeps the condition and its value');
	pg_assert_true($log[4], 'still there after another condition was tried');
	pg_assert_same('order_count', $log[5], 'and can be chosen again');
	pg_assert_true($log[6], 'the consent too, after another operator');
}

function test_audiences_shop_off_editor_offers_a_new_condition_none()
{
	$steps = '
press("add");
var key = part(rows()[0], "key");
log.push(texts(key));
log.push(key.children.map(function (n) { return n.attrs.label; }));
choose(key, "consent");
log.push(texts(part(rows()[0], "value")));
press("add_nested");
log.push(texts(part(rows()[1], "key")).length);
';
	$off = audiences_shop_off_test_run(array('match' => 'all', 'conditions' => array()), false, $steps);
	$on = audiences_shop_off_test_run(array('match' => 'all', 'conditions' => array()), true, $steps);

	if (($off === null) || ($on === null)) {
		return;
	}

	$all = array_map(function ($entry) { return $entry['label']; }, pg_audience_conditions());

	pg_assert_same(array_values($all), $on[0], 'shop on: every condition, none marked');
	pg_assert_same(array_values(pg_audience_consents()), $on[2], 'shop on: every consent');
	pg_assert_same(count($all) - 15, count($off[0]), 'shop off: fifteen fewer');
	pg_assert_same(count($off[0]), $off[3], 'a nested group too');
	pg_assert_true(in_array('Interest score', $off[0], true) && in_array('Interested in a folder', $off[0], true), 'interest from page visits stays');
	pg_assert_false((bool) preg_grep('/shop off|Interested in a product group|Subscription|return/', $off[0]), 'no shop condition');
	pg_assert_same(array('Contact', 'Consent', 'Membership', 'Forms', 'Bookings', 'Interest', 'Surveys', 'Contact Groups'), $off[1], 'no empty family');
	pg_assert_same(4, count($off[2]), 'the two checkout consents are not offered');
}
