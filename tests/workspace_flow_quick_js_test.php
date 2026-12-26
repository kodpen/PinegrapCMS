<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The quick setup dialog (assets/js/workspace_flow_quick.js): the area it
 * opens on, the starts of an area, the search over every area, the "Only
 * when" rows it sends and the choices in the shape ws_flow_quick_setup
 * takes; the second stage's recipes, step ids, recipe copies and the graph a
 * step's setting reads; its place in the flow bundle and its texts.
 * The JavaScript runs in Node; skipped where Node cannot run.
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

// A catalogue in the shape ws_flow_quick_catalogue() gives.
function workspace_flow_quick_js_test_catalogue()
{
	$field = function ($key, $type) {
		return array('key' => $key, 'type' => $type, 'label' => $key);
	};

	return array(
		'areas'  => array(
			array('key' => 'often', 'label' => 'Often used', 'icon' => 'bi-star', 'part' => 'top', 'starts' => array('event:order.created', 'manual')),
			array('key' => 'orders', 'label' => 'Orders', 'icon' => 'bi-bag', 'part' => 'site', 'starts' => array('event:order.created', 'event:order.shipped')),
			array('key' => 'forms', 'label' => 'Forms', 'icon' => 'bi-ui-checks', 'part' => 'site', 'starts' => array('event:form.submitted')),
			array('key' => 'hand', 'label' => 'By hand', 'icon' => 'bi-hand-index', 'part' => 'other', 'starts' => array('manual')),
		),
		'starts' => array(
			'event:order.created'   => array('key' => 'event:order.created', 'kind' => 'event', 'event' => 'order.created', 'label' => 'When an order is placed', 'name' => 'Order placed', 'record' => 'order',
				'fields' => array($field('trigger.record_id', 'number'), $field('record.total', 'number'), $field('record.status', 'text'))),
			'event:order.shipped'   => array('key' => 'event:order.shipped', 'kind' => 'event', 'event' => 'order.shipped', 'label' => 'When an order is shipped', 'name' => 'Order shipped', 'record' => 'order', 'fields' => array()),
			'event:form.submitted'  => array('key' => 'event:form.submitted', 'kind' => 'event', 'event' => 'form.submitted', 'label' => 'When a form is sent', 'name' => 'Form sent', 'record' => 'form', 'fields' => array()),
			'manual'                => array('key' => 'manual', 'kind' => 'manual', 'event' => '', 'label' => 'Started by hand', 'name' => 'Started by hand', 'record' => '', 'fields' => array()),
		),
		'groups'  => array(),
		'recipes' => array(),
		'limits'  => array('boxes' => 60, 'only_when' => 2, 'depth' => 3),
	);
}

// Runs $body (JavaScript with Q = PGWsFlowQuick.pure and C, the catalogue)
// and returns what it gives as JSON; null when Node cannot run.
function workspace_flow_quick_js_test_run($body)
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

	$script = "var window = {};\n"
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_quick.js') . "\n"
		. "var Q = window.PGWsFlowQuick.pure;\n"
		. 'var C = ' . json_encode(workspace_flow_quick_js_test_catalogue()) . ";\n"
		. 'process.stdout.write(JSON.stringify((function () {' . $body . '})()));';

	$file = tempnam(sys_get_temp_dir(), 'pgquick') . '.js';
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The rail opens on the site's first area; a start begins in its own area,
// not in Often used; an area's starts come in its order.
function test_workspace_flow_quick_js_areas()
{
	$out = workspace_flow_quick_js_test_run('return [
		Q.firstArea(C),
		Q.firstArea({ areas: [] }),
		Q.areaOfStart(C, "event:order.created"),
		Q.areaOfStart(C, "manual"),
		Q.startsOf(C, "orders").map(function (s) { return s.key; }),
		Q.startsOf(C, "nothing")
	];');

	if ($out === null) {
		return;
	}

	pg_assert_same('orders', $out[0]);
	pg_assert_same('', $out[1]);
	pg_assert_same('orders', $out[2], 'its own area before Often used');
	pg_assert_same('hand', $out[3]);
	pg_assert_same(array('event:order.created', 'event:order.shipped'), $out[4]);
	pg_assert_same(array(), $out[5]);
}

// The search looks in every area, finds each start once, matches every
// word in its sentence, name or area, Turkish letters as their twins.
function test_workspace_flow_quick_js_search()
{
	$out = workspace_flow_quick_js_test_run('var keys = function (list) { return list.map(function (s) { return s.key; }); };
		C.starts["event:order.shipped"].label = "Sipariş kargolandığında";
		return [
			keys(Q.search(C, "order")),
			keys(Q.search(C, "SIPARIS kargo")),
			keys(Q.search(C, "forms")),
			keys(Q.search(C, "hand")),
			keys(Q.search(C, "   ")),
			keys(Q.search(C, "nothing here"))
		];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('event:order.created', 'event:order.shipped'), $out[0], 'once each, in the areas\' order');
	pg_assert_same(array('event:order.shipped'), $out[1]);
	pg_assert_same(array('event:form.submitted'), $out[2], 'by its area');
	pg_assert_same(array('manual'), $out[3]);
	pg_assert_same(array(), $out[4]);
	pg_assert_same(array(), $out[5]);
}

// "Only when" sends a row on a value of the start with a comparison of its
// type and a value, but none for empty; at most the catalogue's limit.
function test_workspace_flow_quick_js_only_when()
{
	$out = workspace_flow_quick_js_test_run('var S = C.starts["event:order.created"];
		return [
			Q.onlyWhen(C, S, [
				{ field: "record.total", op: "gt", value: " 1000 " },
				{ field: "record.status", op: "gt", value: "x" },
				{ field: "record.status", op: "contains", value: "" },
				{ field: "trigger.gone", op: "eq", value: "1" },
				{ field: "record.status", op: "empty", value: "kept" },
				{ field: "record.total", op: "lt", value: "5" }
			]),
			Q.opsFor({ type: "number" }),
			Q.opsFor({ type: "text" }),
			Q.opsFor(null)
		];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		array('field' => 'record.total', 'op' => 'gt', 'value' => '1000'),
		array('field' => 'record.status', 'op' => 'empty', 'value' => ''),
	), $out[0], 'a text is not compared by size, an empty value is no condition, the limit holds');
	pg_assert_same(array('eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'empty', 'not_empty'), $out[1]);
	pg_assert_same(array('eq', 'neq', 'contains', 'empty', 'not_empty'), $out[2]);
	pg_assert_same($out[2], $out[3]);

	// The comparisons are those the server takes for a condition on a value.
	foreach (array_merge($out[1], $out[2]) as $op) {
		pg_assert_true(in_array($op, ws_flow_condition_value_operators(), true), $op);
	}
}

// A value that is one of a few is compared with one of them, never searched.
function test_workspace_flow_quick_js_only_when_one_of_a_few()
{
	$out = workspace_flow_quick_js_test_run('var S = { fields: [{ key: "trigger.source", type: "text", label: "From", values: { site: "Sent on the site", order: "Made by an order" } }] };
		return [Q.opsFor(S.fields[0]), Q.onlyWhen(C, S, [{ field: "trigger.source", op: "neq", value: "order" }, { field: "trigger.source", op: "contains", value: "or" }, { field: "trigger.source", op: "eq", value: "" }])];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('eq', 'neq', 'empty', 'not_empty'), $out[0]);
	pg_assert_same(array(array('field' => 'trigger.source', 'op' => 'neq', 'value' => 'order')), $out[1]);
}

// The choices: an event start names its event, another start box keeps
// what is set, no start gives nothing.
function test_workspace_flow_quick_js_choices()
{
	$out = workspace_flow_quick_js_test_run('return [
		Q.choices(C, { start: "event:order.created", config: { event: "other" }, only_when: [{ field: "record.total", op: "gte", value: "10" }] }),
		Q.choices(C, { start: "manual", config: null, only_when: [] }),
		Q.choices(C, { start: "", only_when: [] }),
		Q.choices(C, { start: "event:nothing" })
	];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('start' => 'event:order.created', 'config' => array('event' => 'order.created'), 'only_when' => array(array('field' => 'record.total', 'op' => 'gte', 'value' => '10'))), $out[0]);
	pg_assert_same(array('start' => 'manual', 'config' => array(), 'only_when' => array()), $out[1]);
	pg_assert_same(null, $out[2]);
	pg_assert_same(null, $out[3]);
}

// The recipes of a start: those naming it, and those for any start about
// a record; none without a start.
function test_workspace_flow_quick_js_recipes()
{
	$out = workspace_flow_quick_js_test_run('C.recipes = [
			{ key: "thank", fits: ["event:order.created"], steps: [] },
			{ key: "task", fits: ["record"], steps: [] },
			{ key: "back", fits: ["no_order"], steps: [] }
		];
		var keys = function (list) { return list.map(function (r) { return r.key; }); };
		return [keys(Q.recipesFor(C, "event:order.created")), keys(Q.recipesFor(C, "manual")), keys(Q.recipesFor(C, "nothing"))];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('thank', 'task'), $out[0]);
	pg_assert_same(array(), $out[1], 'a start about no record');
	pg_assert_same(array(), $out[2]);
}

// The quick setup opened on a recipe (Communication › Automatic sends'
// ?quick=<key>): the first of its starts the catalogue offers; none for a
// recipe of any start about a record, an unknown key or a start not offered.
function test_workspace_flow_quick_js_recipe_opening()
{
	$out = workspace_flow_quick_js_test_run('C.recipes = [
			{ key: "thank", fits: ["event:gone", "event:order.created"], steps: [] },
			{ key: "task", fits: ["record"], steps: [] },
			{ key: "lost", fits: ["event:gone"], steps: [] }
		];
		var start = function (key) { var o = Q.recipeOpening(C, key); return o ? o.start : null; };
		return [start("thank"), start("task"), start("lost"), start("none")];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('event:order.created', '', null, null), $out, 'one for any record asks for its start');
}

// The ready setups: the most used the site can run first, then every one by
// its area; the search reads title, line, start and area, once each; one
// that cannot run is listed, never opened and offered under no start.
function test_workspace_flow_quick_js_ready_setups()
{
	$out = workspace_flow_quick_js_test_run('C.recipe_areas = [{ key: "orders", label: "Orders" }, { key: "forms", label: "Forms" }];
		C.first = ["reply", "thank", "off"];
		C.recipes = [
			{ key: "thank", title: "Teşekkür et", help: "At once", area: "orders", fits: ["event:order.created"], start: "event:order.created", usable: true, steps: [] },
			{ key: "off", title: "By text message", help: "", area: "orders", fits: ["event:order.created"], start: "", usable: false, steps: [] },
			{ key: "reply", title: "Confirm", help: "", area: "forms", fits: ["event:form.submitted"], start: "event:form.submitted", usable: true, steps: [] }
		];
		var keys = function (list) { return list.map(function (r) { return r.key; }); };
		return [
			Q.readyGroups(C).map(function (g) { return [g.key].concat(keys(g.recipes)); }),
			keys(Q.searchReady(C, "tesekkur")),
			keys(Q.searchReady(C, "orders")),
			keys(Q.searchReady(C, "form is sent")),
			keys(Q.searchReady(C, " ")),
			Q.recipeOpening(C, "off"),
			keys(Q.recipesFor(C, "event:order.created")),
			Q.readyGroups({})
		];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('', 'reply', 'thank'), array('orders', 'thank', 'off'), array('forms', 'reply')), $out[0]);
	pg_assert_same(array('thank'), $out[1], 'Turkish letters as their twins');
	pg_assert_same(array('thank', 'off'), $out[2], 'by the area, a dimmed one too');
	pg_assert_same(array('reply'), $out[3], 'by what starts it');
	pg_assert_same(array(), $out[4]);
	pg_assert_same(null, $out[5]);
	pg_assert_same(array('thank'), $out[6]);
	pg_assert_same(array(), $out[7]);
}

// A setup brings its start box's settings and its conditions; a condition
// with no value is asked, and only it.
function test_workspace_flow_quick_js_fresh_from_a_setup()
{
	$out = workspace_flow_quick_js_test_run('var recipe = { config: { time: "09:00" }, only_when: [{ field: "record.total", op: "gt", value: "" }, { field: "record.status", op: "not_empty", value: "" }],
			steps: [{ kind: "notify", config: {} }] };
		var made = Q.fresh("event:order.created", recipe);
		var before = made.only_when.map(Q.asks);
		made.only_when[0].value = "500";
		made.config.time = "10:00";
		var plain = Q.fresh("manual");
		return [made.start, before, made.only_when.map(Q.asks), Q.sent(C, made).only_when, recipe.config.time, made.steps[0].id, plain.only_when, plain.steps, Q.asks({ op: "eq", value: "" }), Q.fresh("manual", { config: [], steps: [] }).config];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('event:order.created', array(true, false), array(false, false)), array_slice($out, 0, 3));
	pg_assert_same(array(array('field' => 'record.total', 'op' => 'gt', 'value' => '500'), array('field' => 'record.status', 'op' => 'not_empty', 'value' => '')), $out[3]);
	pg_assert_same(array('09:00', 'step1', array(), array(), false, array()), array_slice($out, 4), 'the setup itself is not changed; a row the person adds is not asked');
}

// A new step takes the first free id, never the start's or its read box's;
// a recipe's steps are copies after those chosen, held ones after their box;
// a loop counts its End box; the steps are sent with their title.
function test_workspace_flow_quick_js_steps()
{
	$out = workspace_flow_quick_js_test_run('var chosen = [{ id: "step1", kind: "post", config: {}, steps: [] }, { id: "step3", kind: "condition", config: {}, steps: [{ id: "step2", kind: "post", config: {}, steps: [] }] }];
		var recipe = { steps: [{ kind: "email", config: { subject: "Hi" } }, { kind: "for_each", config: {}, steps: [{ kind: "notify", config: {} }] }] };
		var made = Q.fromRecipe(recipe, chosen);
		made[2].config.subject = "Changed";
		return [
			Q.freeId([]),
			Q.freeId(chosen),
			made.map(function (s) { return s.id + ":" + s.kind; }),
			made[3].steps.map(function (s) { return s.id; }),
			recipe.steps[0].config.subject,
			Q.boxCount(made),
			Q.sentSteps([{ id: "step1", kind: "post", label: "Tell", config: { body: "x" }, steps: [], extra: 1 }])
		];');

	if ($out === null) {
		return;
	}

	pg_assert_same('step1', $out[0]);
	pg_assert_same('step4', $out[1], 'a held step\'s id is taken too');
	pg_assert_same(array('step1:post', 'step3:condition', 'step4:email', 'step5:for_each'), $out[2]);
	pg_assert_same(array('step6'), $out[3]);
	pg_assert_same('Hi', $out[4], 'the recipe is copied, not shared');
	pg_assert_same(7, $out[5]);
	pg_assert_same(array(array('id' => 'step1', 'kind' => 'post', 'label' => 'Tell', 'config' => array('body' => 'x'), 'steps' => array())), $out[6]);
}

// The graph a step's setting reads: the start (an event start naming its
// event), the start's Read a record box, the steps chained on their first
// outcome, a condition's held steps on yes and the rest on its no, a loop's
// on each up to its End box; a box's settings are the step's own object.
function test_workspace_flow_quick_js_graph()
{
	$out = workspace_flow_quick_js_test_run('C.starts["event:order.created"].read = { record: "order", id: "{{trigger.record_id}}" };
		var out = function (kind) { return { email: "done", approval: "approved", record_get: "done" }[kind] || ""; };
		var steps = [
			{ id: "step1", kind: "approval", config: {}, steps: [] },
			{ id: "step2", kind: "condition", config: {}, steps: [{ id: "step3", kind: "email", config: {}, steps: [] }] },
			{ id: "step4", kind: "for_each", config: {}, steps: [{ id: "step5", kind: "email", config: {}, steps: [] }] },
			{ id: "step6", kind: "delay", config: null, steps: [] }
		];
		var chosen = { start: "event:order.created", config: {}, only_when: [], steps: steps };
		var graph = Q.graphOf(C, chosen, out);
		var plain = Q.graphOf(C, { start: "manual", config: {}, only_when: [], steps: [] }, out);
		return [
			graph.nodes.map(function (n) { return n.id + ":" + n.kind; }),
			graph.edges.map(function (e) { return e.from + ">" + e.to + ":" + e.on; }),
			graph.nodes[0].config,
			graph.nodes[1].config,
			graph.nodes[2].config === steps[0].config,
			graph.nodes[7].config,
			plain.nodes.map(function (n) { return n.id; }),
			Q.graphOf(C, { start: "", steps: [] }, out)
		];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('start:event', 'read:record_get', 'step1:approval', 'step2:condition', 'step3:email', 'step4:for_each', 'step5:email', 'loop_end1:for_each_end', 'step6:delay'), $out[0]);
	pg_assert_same(array('start>read:next', 'read>step1:done', 'step1>step2:approved', 'step2>step3:yes', 'step3>step4:done', 'step2>step4:no',
		'step4>step5:each', 'step5>loop_end1:done', 'loop_end1>step6:done'), $out[1]);
	pg_assert_same(array('event' => 'order.created'), $out[2]);
	pg_assert_same(array('record' => 'order', 'id' => '{{trigger.record_id}}'), $out[3]);
	pg_assert_true($out[4], 'the setting writes into the step');
	pg_assert_same(array('for_each' => 'step4', 'collect' => ''), $out[5]);
	pg_assert_same(array('start'), $out[6]);
	pg_assert_same(null, $out[7]);
}

// The summary's moves: up and down among siblings, into the condition or
// loop just above (within the depth, no loop in a loop), out after the step
// holding it; a step taken out leaves its held steps in its place.
function test_workspace_flow_quick_js_moves()
{
	$out = workspace_flow_quick_js_test_run('var s = function (id, kind, steps) { return { id: id, kind: kind, config: {}, steps: steps || [] }; };
		var steps = [s("a", "post"), s("c", "condition"), s("b", "email"), s("l", "for_each", [s("x", "post")]), s("m", "for_each")];
		var ids = function (list) { return Q.rows(list).map(function (r) { return r.step.id + "@" + r.depth; }).join(" "); };
		var out = [];
		out.push(Q.moves(steps, "a", 3), Q.moves(steps, "b", 3), Q.moves(steps, "m", 3), Q.moves(steps, "x", 3), Q.moves(steps, "nothing", 3));
		out.push(Q.move(steps, "b", "into", 3), ids(steps));
		out.push(Q.move(steps, "b", "up", 3), Q.move(steps, "a", "down", 3), ids(steps));
		out.push(Q.move(steps, "x", "out", 3), ids(steps));
		out.push(Q.moves([s("c1", "condition"), s("z", "condition", [s("y", "post")])], "z", 2).into);
		out.push(Q.emptyLoop(steps) && Q.emptyLoop(steps).id);
		out.push(Q.remove(steps, "c"), ids(steps), Q.remove(steps, "gone"));
		return out;');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('up' => false, 'down' => true, 'into' => false, 'out' => false), $out[0]);
	pg_assert_same(array('up' => true, 'down' => true, 'into' => true, 'out' => false), $out[1], 'into the condition above');
	pg_assert_same(array('up' => true, 'down' => false, 'into' => false, 'out' => false), $out[2], 'no loop in a loop');
	pg_assert_same(array('up' => false, 'down' => false, 'into' => false, 'out' => true), $out[3]);
	pg_assert_same(array('up' => false, 'down' => false, 'into' => false, 'out' => false), $out[4]);
	pg_assert_true($out[5]);
	pg_assert_same('a@0 c@0 b@1 l@0 x@1 m@0', $out[6]);
	pg_assert_false($out[7], 'the first held step has none above it');
	pg_assert_true($out[8]);
	pg_assert_same('c@0 b@1 a@0 l@0 x@1 m@0', $out[9]);
	pg_assert_true($out[10]);
	pg_assert_same('c@0 b@1 a@0 l@0 x@0 m@0', $out[11], 'out comes right after its box');
	pg_assert_false($out[12], 'deeper than the limit');
	pg_assert_same('l', $out[13], 'the first loop with nothing inside');
	pg_assert_true($out[14]);
	pg_assert_same('b@0 a@0 l@0 x@0 m@0', $out[15]);
	pg_assert_false($out[16]);
}

// What the dialog sends: the first stage's choices, the steps with their
// titles, the name trimmed to 160, the home channel, publish as 0 or 1.
function test_workspace_flow_quick_js_sent()
{
	$out = workspace_flow_quick_js_test_run('var chosen = { start: "manual", config: {}, only_when: [], name: "  " + new Array(200).join("n") + " ",
			steps: [{ id: "step1", kind: "post", label: "Tell", config: { body: "x" }, steps: [] }] };
		return [Q.sent(C, chosen, { home: "7", publish: true }), Q.sent(C, { start: "" }, {})];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('start' => 'manual', 'config' => array(), 'only_when' => array(),
		'steps' => array(array('id' => 'step1', 'kind' => 'post', 'label' => 'Tell', 'config' => array('body' => 'x'), 'steps' => array())),
		'name' => str_repeat('n', 160), 'channel_id' => 7, 'publish' => 1), $out[0]);
	pg_assert_same(null, $out[1]);
}

// The Flows list offers the quick setup beside New flow, once (the empty
// list does not repeat it), to whoever builds flows when the catalogue is served, with the
// comparisons' labels, the home channel and the flow it made opened.
function test_workspace_flow_quick_js_ways_in()
{
	$canvas = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	pg_assert_contains("return !!(FL.build && FL.quick && window.PGWsFlowQuick && !singleFlow());", $canvas);
	pg_assert_contains("window.PGWsFlowQuick.open(K, FL.quick, {", $canvas);
	pg_assert_contains("operators: stepLists().operators,", $canvas);
	pg_assert_contains("onDone: quickMade,", $canvas);
	pg_assert_true(preg_match('~function newFlowButton\(\) \{.*?quickButton\(.*?\n    \}~s', $canvas) === 1, 'beside New flow');
	pg_assert_same(1, substr_count($canvas, 'quickButton(BAR_QUIET)'), 'once, in the bar');
	pg_assert_same(2, substr_count($canvas, 'quickButton('), 'nowhere else: not again under the empty list');
	pg_assert_true(preg_match('~function quickMade\(result\) \{.*?keepEntry\(result\.flow\);\s*show\(result\.flow\);~s', $canvas) === 1, 'the flow made opens');

	$strings = ws_flow_js_strings();

	foreach (array('fl_quick_title', 'fl_quick_started', 'fl_quick_not_started') as $key) {
		pg_assert_true(isset($strings[$key]), $key);
	}
}

// The Summary's marks: a problem under the step whose box it names, the
// start's line holding what no step is, a loop's End box its loop's; any
// problem makes the flow a draft. The dry check's key leaves out the name
// and the switch.
function test_workspace_flow_quick_js_marks()
{
	$out = workspace_flow_quick_js_test_run('
		var steps = [
			{ id: "tell", kind: "notify", config: { text: "Hi" }, steps: [] },
			{ id: "each", kind: "for_each", config: {}, steps: [{ id: "post", kind: "post", config: {}, steps: [] }] }
		];
		var found = Q.marks(steps, [
			{ node: "tell", code: "bad_config", text: "The box Let people know needs the people to tell." },
			{ node: "tell", code: "bad_config", text: "The box Let people know needs the people to tell." },
			{ node: "post", code: "bad_config", text: "Needs a channel." },
			{ node: "only_when1", code: "bad_config", text: "Needs a value." },
			{ node: "loop_end1", code: "bad_config", text: "Collects nothing." }
		]);
		var chosen = { start: "manual", config: {}, only_when: [], steps: steps, name: "A", publish: true };
		var renamed = JSON.parse(JSON.stringify(chosen));

		renamed.name = "B";
		renamed.publish = false;

		var changed = JSON.parse(JSON.stringify(chosen));

		changed.steps[0].config.user_ids = [5];

		return {
			found: found,
			none: Q.marks(steps, []),
			same: Q.checkKey(C, chosen) === Q.checkKey(C, renamed),
			changed: Q.checkKey(C, chosen) !== Q.checkKey(C, changed),
			empty: Q.checkKey(C, { start: "", config: {}, only_when: [], steps: [] })
		};
	');

	if ($out === null) {
		return;
	}

	pg_assert_true($out['found']['draft']);
	pg_assert_same(array('The box Let people know needs the people to tell.'), $out['found']['steps']['tell'], 'once under its step');
	pg_assert_same(array('Needs a channel.'), $out['found']['steps']['post']);
	pg_assert_same(array('Collects nothing.'), $out['found']['steps']['each'], 'the End box is its loop\'s');
	pg_assert_same(array('Needs a value.'), $out['found']['start']);
	pg_assert_same(array('steps' => array(), 'start' => array(), 'draft' => false), $out['none']);
	pg_assert_true($out['same'], 'name and switch are not asked about');
	pg_assert_true($out['changed'], 'a setting is');
	pg_assert_same('', $out['empty']);
}

// A loop with no step inside is refused by the save and by the dry check,
// so the Summary marks it itself: its line says so and the lead no longer
// says the flow is ready. Before, it read "Your flow is ready" and "Start
// the flow" refused only once pressed.
function test_workspace_flow_quick_js_empty_loop_marked()
{
	$out = workspace_flow_quick_js_test_run('
		var name = function (step) { return step.kind + " needs a step"; };
		var steps = [
			{ id: "tell", kind: "notify", config: {}, steps: [] },
			{ id: "each", kind: "for_each", config: {}, steps: [] }
		];
		var full = [{ id: "each", kind: "for_each", config: {}, steps: [{ id: "post", kind: "post", config: {}, steps: [] }] }];

		return { held: Q.heldMarks(steps, name), none: Q.heldMarks(full, name) };
	');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('steps' => array('each' => array('for_each needs a step')), 'start' => array(), 'draft' => false, 'held' => true), $out['held'], 'the empty loop is marked');
	pg_assert_same(null, $out['none'], 'a loop with a step is not');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_quick.js');

	pg_assert_contains('heldMarks(state.chosen.steps,', $source, 'the Summary marks an empty loop');
	pg_assert_contains("t(found.held ? 'fl_quick_held' : 'fl_quick_draft')", $source, 'and its lead says the flow cannot be saved yet');
}

// The Summary asks the dry check and draws what it says: the lead and the
// main button speak of a draft, a late answer is dropped, and a drafted
// flow is not sent to be published.
function test_workspace_flow_quick_js_summary_check()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_quick.js');

	pg_assert_contains("K.api('ws_flow_quick_check',", $source);
	pg_assert_contains("(checkKey(state.quick, state.chosen) !== key)", $source);
	pg_assert_contains("draft ? t('fl_quick_save_draft')", $source);
	pg_assert_contains("lead.textContent = t(found.held ? 'fl_quick_held' : 'fl_quick_draft');", $source);
	pg_assert_contains("publish: !open && state.chosen.publish && !drafted(state)", $source);
}

// The dialog is served in the flow bundle after the canvas, and every text
// it asks for is one of the flow strings.
function test_workspace_flow_quick_js_wiring()
{
	pg_assert_same(array('assets/js/pg_var_chips.js', 'assets/js/workspace_flow.js', 'assets/js/workspace_flow_assist_perm.js', 'assets/js/workspace_flow_assist_limits.js', 'assets/js/workspace_flow_assist_outside.js', 'assets/js/workspace_flow_assist_second.js', 'assets/js/workspace_flow_assist_ready.js', 'assets/js/workspace_flow_assist_trial.js', 'assets/js/workspace_flow_quick.js'), pg_js_bundles()['assets/js/workspace_flow.min.js'] ?? null);

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_quick.js');
	$strings = ws_flow_js_strings();

	preg_match_all("~t\\('(fl_quick_[a-z_]+)'[,)]~", $source, $matches);
	pg_assert_true(count($matches[1]) > 10, 'the dialog asks for its texts');

	foreach (array_unique($matches[1]) as $key) {
		pg_assert_true(isset($strings[$key]), $key . ' is a flow string');
	}

	foreach (array('start', 'steps', 'summary') as $stage) {
		pg_assert_true(isset($strings['fl_quick_stage_' . $stage]), $stage);
	}
}

// A form's start narrowed to one form keeps it, and its Read a record box
// reads that form's answers; no other start keeps a form.
function test_workspace_flow_quick_js_start_form()
{
	$out = workspace_flow_quick_js_test_run('var catalogue = { starts: {
			"event:form.submitted": { key: "event:form.submitted", kind: "event", event: "form.submitted", record: "form", read: { record: "form", id: "{{trigger.record_id}}" }, fields: [] },
			"event:order.created": { key: "event:order.created", kind: "event", event: "order.created", record: "order", read: { record: "order", id: "{{trigger.record_id}}" }, fields: [] }
		} };
		var graph = function (start, page) { return Q.graphOf(catalogue, { start: start, config: { page_id: page }, only_when: [], steps: [] }, function () { return "done"; }).nodes.map(function (node) { return node.config; }); };
		return [graph("event:form.submitted", 7), graph("event:form.submitted", 0), graph("event:order.created", 7)];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('event' => 'form.submitted', 'page_id' => 7), $out[0][0]);
	pg_assert_same(7, $out[0][1]['page_id'] ?? null);
	pg_assert_same(array('event' => 'form.submitted'), $out[1][0]);
	pg_assert_false(isset($out[1][1]['page_id']));
	pg_assert_same(array('event' => 'order.created'), $out[2][0]);
}

// An assistant's job keeps the key of the ready setup that brought it, so
// the server takes its settings from there; no other step has one.
function test_workspace_flow_quick_js_assistant_preset_is_sent()
{
	$out = workspace_flow_quick_js_test_run('var steps = Q.fromRecipe({ steps: [{ kind: "assist", preset: "assist_daily", config: { instruction: "" } }, { kind: "notify", config: {} }] }, []);
		return [steps, Q.sentSteps(steps)];');

	if ($out === null) {
		return;
	}

	foreach ($out as $steps) {
		pg_assert_same('assist_daily', $steps[0]['preset'] ?? null);
		pg_assert_false(isset($steps[1]['preset']));
	}
}

// A flow of a ready setup is named after it; one chosen step by step takes
// its start's sentence.
function test_workspace_flow_quick_js_named_after_the_setup()
{
	$out = workspace_flow_quick_js_test_run('return [Q.fresh("manual", { title: "Give the assistant a daily job", steps: [] }).name, Q.fresh("manual").name];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('Give the assistant a daily job', ''), $out);
}
