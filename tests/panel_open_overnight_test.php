<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A panel screen left open until its session is gone: a script that keeps a
 * form token of its own sends through the page's keeper of it (window.pgPanelToken,
 * assets/js/pg_token_retry.js), so what was typed or drawn is saved with the
 * renewed token. The keeper and the senders run in Node; which endpoint
 * names a stale token is pinned in source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function panel_overnight_source($path)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

// One function of a script, by its line and indent, to its closing brace.
function panel_overnight_function($source, $name, $indent)
{
	$start = strpos($source, "\n" . $indent . 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	return substr($source, $start, strpos($source, "\n" . $indent . '}', $start) - $start + strlen($indent) + 2);
}

// Runs $script with a page whose session holds the token "new" and whose
// scripts hold "old"; answers its JSON, null without Node.
function panel_overnight_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgpovernight');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var R = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_token_retry.js') . ');' . "\n"
		. 'var window = {}, renewals = 0, signedIn = true, sent = [];' . "\n"
		. 'window.pgPanelToken = R.keeper(function () { renewals++; return Promise.resolve(signedIn ? { status: "success", data: { token: "new" } } : { status: "error", code: "session", message: "ended" }); });' . "\n"
		. $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The canvas: a save, a file's bytes and a picture asked for are each sent
// again with the renewed token, the file whole.
function test_panel_open_overnight_canvas_saves_with_the_renewed_token()
{
	$post = panel_overnight_function(panel_overnight_source('assets/js/pg_image_editor.js'), 'post', '    ');
	pg_assert_true($post !== '', 'the canvas has one way to its server');

	$answer = 'var fetch = function (url, o) {'
		. ' return (typeof o.body === "string" ? Promise.resolve(o.body) : o.body.text()).then(function (text) {'
		. ' var head = JSON.parse(text.split("\n")[0]); sent.push(url + " " + head.token + " " + (head.action || "") + (text.split("\n")[1] ? " " + text.split("\n")[1] : ""));'
		. ' if (head.token !== "new") { return new Response(JSON.stringify({ status: "error", code: "token", message: "stale" }), { status: 403, headers: { "Content-Type": "application/json" } }); }'
		. ' return new Response("pixels", { headers: { "Content-Type": "image/png" } }); }); };' . "\n"
		. 'window.pgImageEditorConfig = { api: "api", token: "old" }; function config() { return window.pgImageEditorConfig; } var tokenHeld = false;' . "\n"
		. $post . "\n";

	$r = panel_overnight_node($answer
		. 'post({ action: "save" }).then(function (res) { return res.text(); }).then(function (a) {'
		. ' return post({ action: "file" }, "other", new Blob(["bytes"])).then(function () {'
		. ' console.log(JSON.stringify({ a: a, sent: sent, renewals: renewals, token: config().token })); }); });');

	if ($r === null) {
		return;
	}

	pg_assert_same(array('a' => 'pixels', 'sent' => array('api old save', 'api new save', 'other new file bytes'), 'renewals' => 1, 'token' => 'new'), $r, 'renewed once, kept for the next request');

	$r = panel_overnight_node($answer . 'signedIn = false;'
		. 'post({ action: "file" }, "", new Blob(["bytes"])).then(function (res) { return res.json().then(function (a) {'
		. ' console.log(JSON.stringify({ ok: res.ok, message: a.message, sent: sent })); }); });');
	pg_assert_same(array('ok' => false, 'message' => 'ended', 'sent' => array('api old file bytes')), $r, 'the sign-in ended meanwhile: its own sentence, as a refused answer');

	$r = panel_overnight_node($answer . 'window.pgPanelToken = undefined;'
		. 'post({ action: "save" }).then(function (res) { return res.json(); }).then(function (a) { console.log(JSON.stringify({ message: a.message, sent: sent })); });');
	pg_assert_same(array('message' => 'stale', 'sent' => array('api old save')), $r, 'a page without the keeper: the refusal can still be read');
}

function test_panel_open_overnight_canvas_parts_send_through_it()
{
	foreach (array('artboard', 'render', 'svg', 'upload', 'versions') as $part) {
		$source = panel_overnight_source('assets/js/pg_image_editor_' . $part . '.js');
		pg_assert_contains('X.post(', $source, $part);
		pg_assert_false(strpos($source, 'cfg.token'), $part . ' keeps no token of its own');
	}

	$api = panel_overnight_source('image_editor_api.php');
	pg_assert_contains("\$image_editor_payload['code'] = 'token';", $api, 'the editor\'s endpoint names a stale token');
	pg_assert_contains("lang('You are signed out, so nothing was saved.", $api, 'signed out: how to keep the drawing');

	$save = panel_overnight_source('workspace_file_save.php');
	pg_assert_contains("403, 'token');", $save, 'the Workspace\'s save names a stale token');
	pg_assert_true(strpos($save, "'code' => 'session'") < strpos($save, '$user = validate_user();'), 'signed out is answered in JSON, not with the sign-in page');
}

function test_panel_open_overnight_chat_sends_with_the_renewed_token()
{
	$api = panel_overnight_function(panel_overnight_source('assets/js/chat_backend.src.js'), 'api', '    ');
	pg_assert_true($api !== '', 'the chat has one way to its server');

	$page = 'var config = { api_url: "api", token: "old" }, tokenHeld = false, down = false;' . "\n"
		. 'var $ = { ajax: function (o) { var b = JSON.parse(o.data); sent.push(b.action + " " + b.token + " " + (b.body || ""));'
		. ' var p = down ? Promise.reject(new Error("down")) : Promise.resolve((b.token === "new") ? { status: "success" } : { status: "error", code: "token", message: "stale" });'
		. ' p.done = function (f) { p.then(f, function () {}); return p; }; p.fail = function (f) { p.catch(f); return p; }; return p; } };' . "\n"
		. $api . "\n";

	$r = panel_overnight_node($page
		. 'api("chat_send", { body: "typed" }, function (a) { api("chat_poll", {}, function () { down = true;'
		. ' api("chat_poll", {}, null, function () { console.log(JSON.stringify({ status: a.status, sent: sent, renewals: renewals })); }); }); });');

	if ($r === null) {
		return;
	}

	pg_assert_same(array(
		'status' => 'success',
		'sent' => array('chat_send old typed', 'chat_send new typed', 'chat_poll new ', 'chat_poll new '),
		'renewals' => 1,
	), $r, 'the message goes out, the polls go on, a lost connection is told');
}

// The screens with an endpoint of their own: the token is read as each
// request leaves, and the endpoint names a stale one before it works.
function test_panel_open_overnight_own_endpoints()
{
	foreach (array(
		'assets/js/translations.js' => 'translations_action.php',
		'assets/js/add_order.js' => 'add_order.php',
		'assets/js/pack.js' => 'pack.php',
		'assets/js/marketplace_products.js' => 'marketplace_products.php',
		'assets/js/pick_waves.js' => 'pick_wave.php',
		'assets/js/event_check_in.js' => 'event_check_in.php',
		'assets/js/erp_account_quick.js' => 'erp_account_quick.php',
		'includes/erp/account_form.php' => 'erp_taxpayer_lookup.php',
	) as $script => $endpoint) {
		$source = panel_overnight_source($script);
		pg_assert_true((bool) preg_match('/pgPanelToken\.ask\(function \(\) \{\s*(body\.set\([\'"]token[\'"], |payload\.token = )window\.software_token/', $source), $script . ' sends through the page\'s token keeper');
		pg_assert_false(strpos($source, "append('token'"), $script . ' keeps no token of its own');
		pg_assert_contains("'code' => 'token'", panel_overnight_source($endpoint), $endpoint . ' names a stale token');
	}
}

function test_panel_open_overnight_pack_scan_counts_with_the_renewed_token()
{
	$post = panel_overnight_function(panel_overnight_source('assets/js/pack.js'), 'post', '    ');
	$r = panel_overnight_node('window.software_token = "old"; window.pgPanelToken.hold(function (t) { window.software_token = t; });'
		. 'var fetch = function (url, o) { sent.push(o.body); var ok = o.body.indexOf("token=new") >= 0;'
		. ' return Promise.resolve(new Response(JSON.stringify(ok ? { ok: true } : { ok: false, code: "token", message: "stale" }), { status: ok ? 200 : 403 })); };' . "\n"
		. $post . "\n"
		. 'post({ code: "869" }).then(function (a) { return post({ code: "870" }).then(function (b) {'
		. ' console.log(JSON.stringify({ a: a.ok, b: b.ok, sent: sent, renewals: renewals })); }); });');

	if ($r === null) {
		return;
	}

	pg_assert_same(array('a' => true, 'b' => true, 'sent' => array('code=869&token=old', 'code=869&token=new', 'code=870&token=new'), 'renewals' => 1), $r, 'one renewal, each scan counted once');
}

// The counter's cart lives in the session: the new session takes up the cart
// and the customer the screen still names, only an unfinished one of its own.
function test_panel_open_overnight_counter_cart_goes_on()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgpovernight');

	if ($file === false) {
		return;
	}

	file_put_contents($file, '<?php
$orders = array(50 => array("local", "incomplete", 7), 51 => array("local", "complete", 7), 52 => array("local", "incomplete", 8), 53 => array("web", "incomplete", 7));
function db_value($sql) {
	global $orders;
	if (preg_match("/^SELECT status FROM orders WHERE id = \'(\d+)\'/", $sql, $m)) { return isset($orders[$m[1]]) ? $orders[$m[1]][1] : ""; }
	if (preg_match("/^SELECT id FROM orders WHERE id = \'(\d+)\' AND type = \'(\w+)\' AND status = \'(\w+)\' AND user_id = \'(\d+)\'/", $sql, $m)) {
		return (isset($orders[$m[1]]) && ($orders[$m[1]] == array($m[2], $m[3], $m[4]))) ? $m[1] : "";
	}
	return "";
}
function db_item($sql) { return preg_match("/FROM contacts WHERE id = \'3\'/", $sql) ? array("id" => 3, "first_name" => "Ada", "last_name" => "Kaya", "company" => "") : array(); }
function pg_contact_heading_name($contact) { return trim($contact["first_name"] . " " . $contact["last_name"]); }
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function pg_schema_has($table, $column = null) { return true; }
define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
require PG_FUNCTIONS_DIR . "/includes/local_sale.php";
$out = array();
foreach (array("own" => array(50, 3), "completed" => array(51, 3), "other operator" => array(52, 3), "web order" => array(53, 3), "empty cart" => array(0, 3)) as $name => $shown) {
	$_SESSION = array();
	local_sale_resume(array("id" => 7, "role" => 2), $shown[0], $shown[1], 0);
	$customer = local_sale_customer();
	$out[$name] = array(local_sale_order_id(), $customer ? $customer["label"] : "");
}
$orders[60] = array("local", "incomplete", 7);
$_SESSION = array("ecommerce" => array("local_sale_order_id" => 60));
local_sale_resume(array("id" => 7, "role" => 2), 50, 3, 0);
$out["a cart of its own"] = array(local_sale_order_id(), local_sale_customer() ? "x" : "");
echo json_encode($out);
');
	$out = array();
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);

	pg_assert_same(array(
		'own' => array(50, 'Ada Kaya'),
		'completed' => array(0, ''),
		'other operator' => array(0, ''),
		'web order' => array(0, ''),
		'empty cart' => array(0, 'Ada Kaya'),
		'a cart of its own' => array(60, ''),
	), json_decode(implode("\n", $out), true), 'which cart a new session goes on with: ' . implode("\n", $out));

	$page = panel_overnight_source('add_order.php');
	pg_assert_true(strpos($page, 'local_sale_resume(') > strpos($page, "'code' => 'token'"), 'after the token was checked');
	pg_assert_contains("'cartId' => \$order_id,", $page, 'the page knows its cart');

	$script = panel_overnight_source('assets/js/add_order.js');
	pg_assert_contains("body.append('cart_id', state.cartId);", $script, 'every action names the cart shown');
	pg_assert_contains('state.cartId = Number(cart.id) || 0;', $script, 'kept from each answer');
	pg_assert_contains('state.customer = customer;', $script, 'and the customer');
}

// "Tomorrow" of a page printed yesterday: counted from the day it is now, in
// the site's zone and on the server's clock.
function test_panel_open_overnight_workspace_day_follows_the_clock()
{
	$source = panel_overnight_source('assets/js/workspace.js');
	$block = substr($source, (int) strpos($source, '    function siteDay('));
	$block = substr($block, 0, (int) strpos($block, "\n    var S = CFG.strings"));
	$add = panel_overnight_function($source, 'addDays', '    ');
	$presets = panel_overnight_function($source, 'smPresets', '    ');
	pg_assert_true(($block !== '') && ($add !== '') && ($presets !== ''), 'the day, addDays() and the send later times');

	// The page printed Monday 21 December 23:30 in Istanbul, the computer's
	// clock two hours behind; nine hours later it is Tuesday.
	$r = panel_overnight_node('var clock = Date.parse("2026-12-21T18:30:00Z"); Date.now = function () { return clock; };'
		. 'var t = function (key) { return key; };'
		. 'var CFG = { today: "2026-12-21", now: Date.parse("2026-12-21T20:30:00Z") / 1000, timezone: "Europe/Istanbul", reader_today: "2026-12-22", reader_timezone: "Pacific/Auckland" };' . "\n"
		. $block . $add . $presets . "\n"
		. 'var when = function () { return [CFG.today].concat(smPresets().slice(1).map(function (p) { return p.when.date; })); };'
		. 'var out = { printed: when(), reader: CFG.reader_today }; clock += 29 * 60000; out.before = CFG.today; clock += 9 * 3600000; out.next = when(); clock += 9 * 3600000; out.later = CFG.reader_today;'
		. 'out.unknown = siteDay(clock, "No/Zone", "2026-12-21"); console.log(JSON.stringify(out));');

	if ($r === null) {
		return;
	}

	pg_assert_same(array(
		'printed' => array('2026-12-21', '2026-12-22', '2026-12-28'),
		'reader' => '2026-12-22',
		'before' => '2026-12-21',
		'next' => array('2026-12-22', '2026-12-23', '2026-12-28'),
		'later' => '2026-12-23',
		'unknown' => '2026-12-21',
	), $r, 'tomorrow is counted from today');

	pg_assert_contains("'now'          => time(),", panel_overnight_source('includes/workspace/screen.php'), 'the server\'s clock goes with the page');
	pg_assert_contains("(self.view === 'home') && self.homeDay && (self.homeDay !== CFG.today + CFG.reader_today)", $source, 'Today is drawn again on another day');
}

// The dashboard: on another day the greeting card comes from the page as it
// is now and the cards are asked again; the sign-in form changes nothing.
function test_panel_open_overnight_dashboard_turns_the_day()
{
	$source = panel_overnight_source('assets/js/pg_dash.js');
	$parts = panel_overnight_function($source, 'dayNow', '    ') . panel_overnight_function($source, 'newDay', '    ') . panel_overnight_function($source, 'refresh', '    ');

	$r = panel_overnight_node('var loaded = [], swapped = 0, fetched = 0, page = "", editing = false;'
		. 'window.location = { href: "welcome.php" }; var pgDash = { edit: { editing: function () { return editing; } } };'
		. 'var config = { timezone: "Asia/Tokyo", timing: { refresh: ["mail"] } }, turning = false;'
		. 'var body = function (fields) { return { querySelectorAll: function () { return fields; } }; };'
		. 'var frames = { mail: { entry: "mail", body: body([]) }, due: { entry: "due", body: body([{ type: "text", value: "", defaultValue: "" }]) }, ask: { entry: "ask", body: body([{ type: "text", value: "typed", defaultValue: "" }]) } };'
		. 'var loadAll = function (entries) { loaded.push(entries.join()); };'
		. 'var document = { visibilityState: "visible", adoptNode: function (n) { return n; }, querySelector: function () { return { replaceWith: function () { swapped++; } }; } };'
		. 'var DOMParser = function () { this.parseFromString = function (html) { return { querySelector: function () { return (html === "dashboard") ? {} : null; } }; }; };'
		. 'var fetch = function () { fetched++; return Promise.resolve({ text: function () { return Promise.resolve(page); } }); };' . "\n"
		. $parts . "\n"
		. 'var day = dayNow(new Date(), config.timezone); var wait = function () { return new Promise(function (r) { setTimeout(r, 5); }); };'
		. 'refresh(); var out = { same: [loaded.join("|"), fetched] }; loaded = []; day = "yesterday"; page = "sign-in"; refresh();'
		. 'wait().then(function () { out.ended = [loaded.join("|"), fetched, swapped]; editing = true; refresh(); out.editing = [loaded.join("|"), fetched]; editing = false; loaded = []; page = "dashboard"; refresh(); return wait(); })'
		. '.then(function () { out.turned = [loaded.join("|"), fetched, swapped]; loaded = []; refresh(); out.after = [loaded.join("|"), fetched];'
		. 'out.zone = dayNow(new Date("2026-12-21T16:00:00Z"), "Asia/Tokyo").split(" ")[1]; console.log(JSON.stringify(out)); });');

	if ($r === null) {
		return;
	}

	pg_assert_same(array(
		'same' => array('mail', 0),
		'ended' => array('', 1, 0),
		'editing' => array('mail', 1),
		'turned' => array('mail,due', 2, 1),
		'after' => array('mail', 2),
		'zone' => '2026-12-22',
	), $r, 'what is asked when the day turns');
}

// Screens that held a copy of the token they were drawn with: an offer, the
// product screen's photos and options, a file picker's upload and a Data
// table's cell go out once more with the session's token.
function test_panel_open_overnight_screens_with_a_copy_of_the_token()
{
	$offer = panel_overnight_function(panel_overnight_source('assets/js/offer_editor.js'), 'api', '    ');
	$product = panel_overnight_source('assets/js/product_builder.js');
	$with = panel_overnight_function($product, 'formToken', '    ') . panel_overnight_function($product, 'withToken', '    ') . panel_overnight_function($product, 'postAction', '    ');
	$cell = panel_overnight_function(panel_overnight_source('assets/js/workspace_wtable_grid.js'), 'post', '    ');
	$picker = panel_overnight_source('assets/js/pg_picker.js');
	$upload = substr($picker, (int) strpos($picker, '    Picker.prototype.sendFile = '));
	$upload = substr($upload, 0, (int) strpos($upload, "    // A stored file joins its folder's tiles"));

	$r = panel_overnight_node('window.pgPanelToken.hold(function (token) { window.software_token = token; }); window.software_token = "old"; var root = window, t = function (k) { return k; };'
		. 'var D = { token: "old" }, C = { api_url: "api.php" }, cfg = { token: "old" }, config = { token: "old", url: "w", table: 1 }, texts = { error: "failed" };'
		. 'var FormData = function () { var d = this.d = {}; this.append = this.set = function (k, v) { d[k] = String(v); }; };'
		// The Data tables screen answers a stale token with an error page.
		. 'var fetch = function (url, options) { var b = (typeof options.body === "string") ? JSON.parse(options.body) : options.body.d; sent.push(url + ":" + b.token);'
		. '  return Promise.resolve({ json: function () { return (b.token === "new") ? Promise.resolve({ status: "success", ok: true }) : ((url === "w") ? Promise.reject(new Error("html")) : Promise.resolve({ status: "error", code: "token", message: "stale" })); } }); };'
		. 'var $ = { Deferred: function () { var res, rej, p = new Promise(function (a, b) { res = a; rej = b; }); return { resolve: res, reject: function (e) { rej(e); return { promise: function () { return p; } }; }, promise: function () { return p; } }; },'
		. '  post: function (url, b) { sent.push(url + ":" + b.token); return Promise.resolve((b.token === "new") ? { id: 7 } : { error: "stale", code: "token" }); } }, label = t;'
		. 'root.FormData = FormData; root.XMLHttpRequest = function () { var self = this, on = {}; this.upload = { addEventListener: function () {} }; this.open = this.setRequestHeader = function () {}; this.addEventListener = function (n, f) { on[n] = f; };'
		. '  this.send = function (form) { sent.push("picker:" + form.d.token); var ok = form.d.token === "new"; self.status = ok ? 200 : 403; self.responseText = JSON.stringify(ok ? { item: { id: 3 } } : { error: "stale", code: "token" }); setTimeout(on.load, 1); }; };'
		. 'var conf = function () { return { token: "old", endpoint: "picker.php" }; }, queryString = function () { return ""; }, refused = [];'
		. 'var Picker = function () { this.rowRefused = function (row, message) { refused.push(message); }; };'
		. 'var grid = { querySelector: function () { return null; } }, row = { dataset: { wsWtRow: "4" } }, state = { cell: { dataset: { wsWtCol: "2" } } };' . "\n"
		. $offer . $with . $cell . "\n" . $upload . "\n"
		. 'var old = function () { window.software_token = "old"; }, picker = new Picker(), out = {}, file = { name: "a.png" };'
		. 'var said = function (p) { return p.then(function (a) { return a; }, function (e) { return { failed: String((e && e.message) || e) }; }); };'
		. '(async function () { out.offer = (await said(api({ type: "offer_save" }))).status; old(); out.option = (await said(postAction({ action: "add" }))).id; old();'
		. ' out.cell = (await said(post(row, state, "x"))).ok; old(); out.file = (await said(picker.sendFile(file, 1, {}))) ; out.sent = sent.slice(); signedIn = false; old();'
		. ' out.ended = [(await said(api({ type: "offer_save" }))).code, (await said(postAction({}))).failed, (await said(post(row, state, "x"))).message, await said(picker.sendFile(file, 1, {})), refused]; console.log(JSON.stringify(out)); })();');

	if ($r === null) {
		return;
	}

	pg_assert_same(array(
		'offer' => 'success',
		'option' => 7,
		'cell' => true,
		'file' => array('id' => 3),
		'sent' => array('api.php:old', 'api.php:new', 'product_attribute_action.php:old', 'product_attribute_action.php:new', 'w:old', 'w:new', 'picker:old', 'picker:new'),
		'ended' => array('session', 'ended', 'ended', null, array('ended')),
	), $r, 'each is sent again with the renewed token, and says why when the sign-in ended');

	pg_assert_contains("'code'  => 'token'", panel_overnight_source('product_attribute_action.php'), 'the options\' endpoint names the refusal');
	pg_assert_contains("Reload the page and try again.'), 'code' => 'token')", panel_overnight_source('picker.php'), 'the picker\'s endpoint names the refusal');
	pg_assert_same(0, preg_match('/token(?:\'|\"|):? ?[:,] ?cfg\.token/', $product), 'the product screen sends no copy');
}

// Once the sign-in ended, "reload the page" would throw away what is typed in
// it: the refusal says that it stays and where to sign in.
function test_panel_open_overnight_the_refusal_keeps_the_page()
{
	foreach (array('api.php', 'erp_account_quick.php', 'event_check_in.php', 'pack.php', 'picker.php') as $file) {
		$source = panel_overnight_source($file);

		pg_assert_contains('You are signed out. What you typed stays on this page: sign in again in a new tab, come back here and try again.', $source, $file);
		pg_assert_same(false, strpos((string) preg_replace('/^.*\'code\' => \'token\'.*$/m', '', $source), 'Your session has expired. Reload the page and sign in again.'), $file . ' does not send the person to a reload');
	}
}
