<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the visitor rule "Not before this field" of a designed form's
 * date field (form_fields.rules `not_before`,
 * includes/fn/form_date_order.php): its shape, what it compares, its
 * sentence, when it asks nothing, every way a form is copied, a visitor's
 * edit of a record, the browser half and the assistants that write it. The
 * JavaScript runs under Node (skipped on a machine without Node).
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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

class date_order_test_liveform
{
	public $values = array();
	public $errors = array();

	public function __construct($values) { $this->values = $values; }
	public function get_field_value($name) { return $this->values[$name] ?? ''; }
	public function check_field_error($name) { return isset($this->errors[$name]); }
	public function mark_error($name, $message) { $this->errors[$name] = $message; }
}

function date_order_test_row($id, $name, $rules = null, $extra = array())
{
	return $extra + array('id' => $id, 'name' => $name, 'label' => ucfirst($name), 'type' => 'date', 'office_use_only' => 0,
		'rules' => ($rules === null) ? null : json_encode(array('not_before' => $rules)), 'validation_message' => '');
}

// The two rows of a stay: the departure after the arrival.
function date_order_test_stay($same = false, $departure = array(), $arrival = array())
{
	return array(date_order_test_row('1', 'arrival', null, $arrival),
		date_order_test_row('2', 'departure', array('field' => 'Arrival', 'same_day' => $same), $departure));
}

// The error of field 2 on a site submission, null for none.
function date_order_test_error($fields, $first, $second, $submit = true)
{
	$liveform = new date_order_test_liveform(array('1' => $first, '2' => $second));
	foreach ($fields as $field) pg_cf_check_rules($liveform, $field, $fields, $submit);
	return $liveform->errors['2'] ?? null;
}

function date_order_test_input($name, $type = 'date', $cf = array(), $id = '')
{
	return array('_id' => 'n_' . $name, 'type' => 'semantic', 'children' => array(), 'props' => array('tag' => 'input', 'id' => $id, '_attrs' => array(
		array('name' => 'type', 'value' => $type), array('name' => 'name', 'value' => $name)), '_cf' => $cf + array('label' => ucfirst($name))));
}

function date_order_test_tree()
{
	return array('_id' => 'root', 'type' => 'root', 'props' => array(), 'children' => array(
		date_order_test_input('arrival', 'date', array('ids' => array('7' => 70))),
		date_order_test_input('departure', 'date', array('ids' => array('7' => 71), 'rules' => array('min_date' => 'today', 'not_before' => array('field' => 'arrival', 'same_day' => false))))));
}

// That a copied tree's departure is held to the copy's own arrival.
function date_order_test_copy_holds($tree, $page_id, $way)
{
	$controls = _pg_cf_controls($tree, $page_id);
	pg_assert_same(array('field' => 'arrival', 'same_day' => false), $controls['departure']['rules']['not_before'] ?? null, $way . ': the rule');
	$rows = array();
	$id = 900;
	foreach ($controls as $control) $rows[] = array('id' => (string) ++$id, 'rules' => pg_cf_rules_json($control['rules'], $control['type'])) + $control;
	pg_assert_same('901', pg_cf_not_before_of($rows[1], $rows)['id'] ?? null, $way . ': the copy\'s own field');
}

function date_order_test_node($code)
{
	exec('node --version 2>&1', $out, $status);
	if ($status !== 0) return null;
	$file = tempnam(sys_get_temp_dir(), 'pgdateorder');
	file_put_contents($file, $code);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);
	pg_assert_same(0, $status, implode("\n", $out));
	return json_decode(implode("\n", $out), true);
}

// ── The rule ───────────────────────────────────────────────────────────

function test_date_order_rule_shape()
{
	$rule = array('field' => 'arrival', 'same_day' => true);
	pg_assert_same(array('not_before' => $rule), pg_cf_rules_clean('{"not_before":{"field":" arrival ","x":1}}', 'date'), 'the same day is allowed unless it says no');
	pg_assert_same(array('not_before' => $rule), pg_cf_rules_clean(array('not_before' => $rule), 'date and time'));
	pg_assert_same(false, pg_cf_rules_clean(array('not_before' => array('field' => 'arrival', 'same_day' => false)), 'date')['not_before']['same_day']);
	foreach (array('time', 'text box', 'month') as $type) pg_assert_same(array(), pg_cf_rules_clean(array('not_before' => $rule), $type), $type);
	pg_assert_same(array(), pg_cf_rules_clean(array('not_before' => array('field' => '')), 'date'), 'no field, no rule');
	pg_assert_same(array(), pg_cf_rules_clean(array('not_before' => 'arrival'), 'date'));
}

function test_date_order_is_asked_of_a_submission()
{
	$night = date_order_test_stay(false);
	$day = date_order_test_stay(true);
	pg_assert_same(null, date_order_test_error($night, '2030-03-01', '2030-03-02'));
	pg_assert_same(lang(array('string' => '{var:1} must be after {var:2}.', 'vars' => array('Departure', 'Arrival'))), date_order_test_error($night, '2030-03-01', '2030-03-01'), 'a stay has a night');
	pg_assert_same(null, date_order_test_error($day, '2030-03-01', '2030-03-01'));
	pg_assert_same(lang(array('string' => '{var:1} cannot be before {var:2}.', 'vars' => array('Departure', 'Arrival'))), date_order_test_error($day, '2030-03-01', '2030-02-28'));
	pg_assert_true(date_order_test_error($day, '2030-03-01', '2030-02-28', false) !== null, 'saved for later too, as "Not before today"');
	pg_assert_same(null, date_order_test_error($night, '', '2030-03-01'), 'the first is empty');
	pg_assert_same(null, date_order_test_error($night, '2030-03-01', ''), 'the second is empty');
	pg_assert_same(null, date_order_test_error($night, 'soon', '2030-03-01'), 'no date is the type check\'s business');
	pg_assert_same('Vain &lt;b&gt;', date_order_test_error(date_order_test_stay(false, array('validation_message' => 'Vain <b>')), '2030-03-02', '2030-03-01'), 'the field\'s own message');
	pg_assert_contains('&lt;i&gt;المغادرة', date_order_test_error(date_order_test_stay(false, array('label' => '<i>المغادرة'), array('label' => 'الوصول')), '2030-03-02', '2030-03-01'), 'the form\'s own words, escaped');
}

function test_date_order_beside_not_before_today()
{
	$fields = date_order_test_stay(false);
	$fields[1]['rules'] = '{"min_date":"today","not_before":{"field":"arrival","same_day":false}}';
	pg_assert_same(lang(array('string' => '{var:1} cannot be before today.', 'vars' => 'Departure')), date_order_test_error($fields, '2020-01-02', '2020-01-01'));
	pg_assert_true(date_order_test_error($fields, '2099-01-02', '2099-01-01') !== null);
}

function test_date_order_with_a_time()
{
	$timed = array('type' => 'date and time');
	$both = date_order_test_stay(true, $timed, $timed);
	pg_assert_true(date_order_test_error($both, '2030-03-01T10:00', '2030-03-01T09:59') !== null, 'the whole value is compared');
	pg_assert_same(null, date_order_test_error($both, '2030-03-01T10:00', '2030-03-01T10:00'), 'the same moment');
	pg_assert_true(date_order_test_error(date_order_test_stay(false, $timed, $timed), '2030-03-01T10:00', '2030-03-01T10:00') !== null, 'switched off: later than the moment');
	pg_assert_same(null, date_order_test_error(date_order_test_stay(false, $timed, $timed), '2030-03-01T10:00', '2030-03-01T10:01'));
	pg_assert_same(null, date_order_test_error(date_order_test_stay(true, array(), $timed), '2030-03-01T10:00', '2030-03-01'), 'a date beside a date and time: the day');
	pg_assert_true(date_order_test_error(date_order_test_stay(false, $timed), '2030-03-01', '2030-03-01T23:00') !== null);
}

// Another country: month-first dates, and a zone where today is another day.
function test_date_order_reads_the_sites_own_date_order()
{
	foreach (array('month_day' => array('03/04/2030', '04/03/2030'), 'day_month' => array('04/03/2030', '03/04/2030')) as $order => $days) {
		$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); define("DATE_FORMAT", "' . $order . '"); date_default_timezone_set("Pacific/Kiritimati");'
			. 'require PG_FUNCTIONS_DIR . "/includes/fn/forms.php"; require PG_FUNCTIONS_DIR . "/includes/fn/form_date_order.php";'
			. '$d = array(pg_cf_not_before_day("' . $days[0] . '", "date"), pg_cf_not_before_day("' . $days[1] . ' 17:05", "date and time"));'
			. 'echo json_encode(array($d, pg_cf_not_before_broken(array("same_day" => false), $d[1], $d[0])));';
		$out = array();
		exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -r ' . escapeshellarg($code) . ' 2>&1', $out);
		$got = json_decode((string) end($out), true);
		pg_assert_same(array(array('2030-03-04', '2030-04-03 17:05'), false), $got, $order . ': ' . implode("\n", $out));
	}
}

function test_date_order_asks_nothing_when_it_has_nothing_to_ask()
{
	$rule = array('field' => 'arrival', 'same_day' => true);
	$held = function ($arrival) use ($rule) {
		$fields = array(date_order_test_row('1', 'arrival', null, $arrival), date_order_test_row('2', 'departure', $rule));
		return pg_cf_not_before_of($fields[1], $fields) !== null;
	};
	pg_assert_same(true, $held(array()));
	pg_assert_same(false, $held(array('name' => 'other')), 'the field is gone');
	pg_assert_same(false, $held(array('type' => 'text box')), 'no date field any more');
	pg_assert_same(false, $held(array('type' => 'time')), 'nor a time');
	pg_assert_same(false, $held(array('office_use_only' => 1)), 'the staff\'s own field');
	$self = date_order_test_row('2', 'departure', array('field' => 'departure'));
	pg_assert_same(null, pg_cf_not_before_of($self, array($self)), 'the field itself');
}

// Two dates each after the other would lock the form.
function test_date_order_circle_never_locks_a_form()
{
	$pair = array(date_order_test_row('1', 'arrival', array('field' => 'departure', 'same_day' => false)), date_order_test_row('2', 'departure', array('field' => 'arrival', 'same_day' => false)));
	pg_assert_same(null, pg_cf_not_before_of($pair[0], $pair), 'the first question asks nothing');
	pg_assert_same('1', pg_cf_not_before_of($pair[1], $pair)['id'], 'the later question\'s rule stands');
	pg_assert_same(null, date_order_test_error($pair, '2030-03-01', '2030-03-02'));

	$three = array(date_order_test_row('1', 'a', array('field' => 'b')), date_order_test_row('2', 'b', array('field' => 'c')), date_order_test_row('3', 'c', array('field' => 'a')), date_order_test_row('4', 'd', array('field' => 'a')));
	pg_assert_same(array(null, '3', '1', '1'), array_map(function ($f) use ($three) { return pg_cf_not_before_of($f, $three)['id'] ?? null; }, $three), 'three in a circle, and one beside it');
}

// ── The design save ────────────────────────────────────────────────────

function test_date_order_design_save_takes_a_dead_rule_off()
{
	$tree = date_order_test_tree();
	date_order_test_copy_holds($tree, 7, 'the design itself');
	$without = $tree;
	array_shift($without['children']);
	pg_assert_same(array('min_date' => 'today'), _pg_cf_controls($without, 7)['departure']['rules'], 'a deleted field takes the rule off, the other rule stays');
	foreach (array('month', 'week', 'time', 'text') as $type) {
		$other = $tree;
		$other['children'][0] = date_order_test_input('arrival', $type);
		pg_assert_same(array('min_date' => 'today'), _pg_cf_controls($other, 7)['departure']['rules'], 'the first turned into ' . $type);
	}
	$tree['children'][0] = date_order_test_input('arrival', 'datetime-local');
	pg_assert_true(isset(_pg_cf_controls($tree, 7)['departure']['rules']['not_before']), 'a date and time answers it');
}

// ── Every way a form is copied ─────────────────────────────────────────

function test_date_order_goes_with_every_copy_of_a_form()
{
	$tree = date_order_test_tree();

	// Duplicate Page and a design's copy: one widget on both pages, its
	// fields derived again for the new page.
	date_order_test_copy_holds($tree, 8, 'Duplicate Page');

	// A classic form page's rows, column by column.
	$row = date_order_test_row('2', 'departure', array('field' => 'arrival', 'same_day' => false));
	pg_assert_same($row['rules'], pg_cf_copy_row($row, array('page_id' => 8))['rules'], 'a row\'s copy');

	// "Make a copy for this page".
	$fork = pg_page_copy_form_widget_row(array('tree' => $tree, 'config' => array('regionType' => 'custom_form')), 'stay');
	date_order_test_copy_holds(is_string($fork['tree_json'] ?? null) ? json_decode($fork['tree_json'], true) : ($fork['tree'] ?? $fork['tree_json']), 8, 'a copy for this page');

	// A template saved from a design, exported, imported and installed; a
	// site carried to another one goes the same way.
	$template = pg_dtc_tokenize_tree($tree, array('page_ids' => array(), 'folders_by_id' => array()));
	date_order_test_copy_holds(json_decode(json_encode($template), true), 8, 'a design template');
	date_order_test_copy_holds(pg_sw_page_link_resolve_tabs($template, array()), 8, 'a template\'s publish');

	// My library: a section kept, exported and put into another design.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_library.php');
	$item = pg_library_item_from_subtree(array('type' => 'div', 'props' => array()) + $tree, array('name' => 'Stay'), array(), array());
	date_order_test_copy_holds(json_decode(json_encode($item['tree']), true), 8, 'My library');
}

// A draft written onto its live page, a release bundle and an experiment.
function test_date_order_goes_with_a_draft_onto_its_live_page()
{
	$drawn = array_values(_pg_cf_controls(date_order_test_tree(), 0));
	$own = $drawn;
	$own[0]['id'] = 5;
	$own[1]['id'] = 6;
	pg_assert_same(array(), pg_page_copy_form_fields($drawn, $own, false), 'nothing to write');
	unset($own[1]['rules']['not_before']);
	$out = pg_page_copy_form_fields($drawn, $own, false);
	pg_assert_same(6, $out[1]['id'] ?? null, 'the live page\'s own field, though it had a rule already');
	pg_assert_same('arrival', $out[1]['rules']['not_before']['field'] ?? null);
	$out = pg_page_copy_form_fields($drawn, array(), true);
	pg_assert_same('arrival', $out[1]['rules']['not_before']['field'] ?? null, 'an experiment beside a page without a form');
}

// "Convert to design elements" of a form whose rows carry rules.
function test_date_order_goes_with_a_converted_layout()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
	$cf = _pg_lfc_cf(array('id' => 9, 'type' => 'date', 'rules' => array('min_date' => 'today', 'not_before' => array('field' => 'arrival', 'same_day' => false))), 8);
	pg_assert_same(array('min_date' => 'today', 'not_before' => array('field' => 'arrival', 'same_day' => false)), $cf['rules']);
	$cf = _pg_lfc_cf(array('id' => 9, 'type' => 'date'), 8);
	pg_assert_true(!isset($cf['rules']), 'a row without a rule');
}

// ── A visitor's edit of a record ───────────────────────────────────────

function date_order_test_edit($posted, $stored, $hidden = array(), $completing = false, $fields = null)
{
	$fields = $fields ?: date_order_test_stay(false);
	$liveform = new date_order_test_liveform($posted);
	pg_submitted_form_check_date_order($liveform, $fields, $posted + $stored, $stored, $hidden, array_keys($posted), $completing);
	return array_map('strval', array_keys($liveform->errors));
}

function test_date_order_holds_a_visitors_edit()
{
	$stored = array('1' => '2030-03-01', '2' => '2030-03-05');
	pg_assert_same(array('2'), date_order_test_edit(array('1' => '2030-03-06', '2' => '2030-03-05'), $stored), 'the arrival alone was moved');
	pg_assert_same(array('2'), date_order_test_edit(array('1' => '2030-03-01', '2' => '2030-02-01'), $stored));
	pg_assert_same(array('1'), date_order_test_edit(array('1' => '2030-03-06'), $stored), 'a page drawing the arrival alone');
	pg_assert_same(array(), date_order_test_edit(array('1' => '2030-03-02', '2' => '2030-03-05'), $stored));
	pg_assert_same(array(), date_order_test_edit(array('1' => '2030-03-06', '2' => '2030-03-05'), $stored, array('1' => true)), 'a hidden question');
	$wrong = array('1' => '2030-03-06', '2' => '2030-03-05');
	pg_assert_same(array(), date_order_test_edit($wrong, $wrong), 'what staff recorded, left as it is');
	pg_assert_same(array('2'), date_order_test_edit($wrong, $wrong, array(), true), 'a draft sent now');
	pg_assert_true((bool) preg_match('/if \(!\$office_use_only_access\) \{\s*pg_submitted_form_check_date_order\(/', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php')), 'not staff');
}

// ── The browser ────────────────────────────────────────────────────────

function test_date_order_is_drawn_on_the_control()
{
	$fields = date_order_test_stay(false, array('label' => 'Sortie "A"'));
	pg_assert_same(array('data-pg-not-before' => '1', 'data-pg-not-before-same' => '0',
		'data-pg-not-before-text' => lang(array('string' => '{var:1} must be after {var:2}.', 'vars' => array('Sortie "A"', 'Arrival')))),
		pg_cf_not_before_attrs($fields[1], $fields), 'as text: the renderer escapes an attribute');
	pg_assert_same(array(), pg_cf_not_before_attrs($fields[0], $fields));
}

function test_date_order_first_day_in_the_browser()
{
	$cases = array(
		array(array('2030-03-01', true, false, '2029-01-01'), '2030-03-01'),
		array(array('2030-02-28', false, false, ''), '2030-03-01'),
		array(array('2028-02-28', false, false, ''), '2028-02-29'),
		array(array('2030-12-31', false, false, ''), '2031-01-01'),
		array(array('', false, false, '2029-01-01'), '2029-01-01'),
		array(array('2020-01-01', true, false, '2029-01-01'), '2029-01-01'),
		array(array('2030-03-01T10:00', true, true, ''), '2030-03-01T10:00'),
		array(array('2030-03-01T23:59', false, true, ''), '2030-03-02T00:00'),
		array(array('2030-03-01T10:00', false, false, ''), '2030-03-02'),
		array(array('2030-03-01', false, true, ''), '2030-03-02T00:00'),
		array(array('0002-03-01', false, false, ''), '0002-03-02'),
		array(array('9999-12-31', false, false, ''), ''),
	);
	// Zones with a clock change, and far from UTC.
	foreach (array('America/New_York', 'Asia/Tehran', 'Pacific/Kiritimati') as $zone) {
		$got = date_order_test_node('process.env.TZ=' . json_encode($zone) . ';var R=require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_form_rules.js') . ');'
			. 'console.log(JSON.stringify(' . json_encode(array_column($cases, 0)) . '.map(function(a){return R.firstDay.apply(null,a);})));');
		if ($got === null) return;
		pg_assert_same(array_column($cases, 1), $got, $zone);
	}
}

// ── The Form Field panel ───────────────────────────────────────────────

function test_date_order_panel_says_why_a_rule_is_off()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($source, '    function _cfDayBox(');
	$to = strpos($source, '    // The rule\'s row in the Form Field panel', (int) $from);
	pg_assert_true($from !== false && $to !== false, 'the panel\'s twin');
	$got = date_order_test_node('function _cfInputType(n){return n.t;}function _cfRulesOf(n){return n.r||{};}' . substr($source, $from, $to - $from)
		. 'function f(k,t,to,office){return {key:k,label:k,office_use_only:!!office,lead:{t:t,r:to?{not_before:{field:to}}:{}}};}'
		. 'function why(l){return l.map(function(x){return _cfNotBeforeOf(l,x.lead).why;});}'
		. 'console.log(JSON.stringify([why([f("a","date"),f("b","date","A")]),why([f("b","date","a")]),why([f("a","text"),f("b","date","a")]),'
		. 'why([f("a","date","",true),f("b","date","a")]),why([f("a","date","b"),f("b","date","a")]),why([f("a","date","b"),f("b","date","c"),f("c","date","a"),f("d","date","a")])]));');
	if ($got === null) return;
	pg_assert_same(array(array('none', ''), array('gone'), array('none', 'type'), array('none', 'staff'), array('circle', ''), array('circle', '', '', '')), $got);
	pg_assert_contains("['required_when', 'shown_when', 'not_before'].forEach(function (kind) { _cfRuleRenameField(", $source, 'a renamed field takes the rule with it');
}

// ── Assistants and the API ─────────────────────────────────────────────

function test_date_order_is_known_to_the_assistants()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_form_new.php');
	$fields = array(array('label' => 'Pick-up day', 'type' => 'date'), array('label' => 'Return day', 'type' => 'date', 'not_before' => array('field' => 'pick-up day')), array('label' => 'Note', 'type' => 'text box'));
	$made = ws_assist_fn_fields($fields);
	pg_assert_same(array('field' => $made[0]['name'], 'same_day' => true), $made[1]['not_before'] ?? null);
	pg_assert_true(!isset($made[0]['not_before']));
	pg_assert_same($made, ws_assist_fn_fields(json_decode(json_encode($made), true)), 'read again before it is made');
	$controls = array_values(_pg_cf_controls(ws_assist_fn_tree($made, 'Send'), 0));
	pg_assert_same($made[1]['not_before'], $controls[1]['rules']['not_before'] ?? null, 'the form\'s own control');
	pg_assert_same($made, ws_assist_fn_read_fields($controls), 'read back as made, so it can be undone');

	$refused = $fields;
	$refused[1]['not_before'] = array('field' => 'Note');
	pg_assert_contains('fields[1]: not_before.field', (string) ws_assist_fn_fields($refused));
	$refused = $fields;
	$refused[2]['not_before'] = array('field' => 'Return day');
	pg_assert_contains('fields[2]: not_before', (string) ws_assist_fn_fields($refused));
	$refused = $fields;
	$refused[0]['not_before'] = array('field' => 'Return day');
	pg_assert_contains('two dates', (string) ws_assist_fn_fields($refused));

	$fields[2]['type'] = 'text';
	$check = pg_design_ai_site_check(array('op' => 'add_form', 'title' => 'Rent', 'address' => 'rent', 'fields' => $fields), false);
	pg_assert_same('', $check['error']);
	$controls = _pg_cf_controls(pg_design_ai_site_form_tree($check['add']['fields'], ''), 0);
	pg_assert_same(array('field' => 'pick_up_day', 'same_day' => true), $controls['return_day']['rules']['not_before'] ?? null, 'the Studio\'s Assistant');
	pg_assert_contains('Not before this field', json_encode(ws_assist_fn_tool(array('form_new' => array('create')))), 'the rule by the panel\'s name');
	pg_assert_contains('Not before this field', json_encode(pg_design_ai_site_add_tools()));
}

function test_date_order_is_in_the_api_field()
{
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
	pg_assert_contains("'not_before'      => 'FormFieldNotBefore?'", $api);
	pg_assert_contains('pg_cf_not_before_of($field_row, $field_rows)', $api);
	pg_assert_contains("'FormFieldNotBefore' => 'api_form_field_not_before_schema'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/openapi.php'));
}

// ── Templates ──────────────────────────────────────────────────────────

function test_date_order_in_the_templates()
{
	foreach (array(
		// A hotel stay has a night.
		'pinegrap-hotel'     => array('departure_date' => array('arrival_date', false)),
		'pinegrap-campsite'  => array('departure_date' => array('arrival_date', true)),
		'pinegrap-carrental' => array('return_date' => array('pickup_date', true)),
		'pinegrap-ferry'     => array('return_date' => array('outward_date', true)),
		'pinegrap-marina'    => array('departure_date' => array('arrival_date', true), 'end_date' => array('start_date', true)),
	) as $id => $want) {
		$template = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/' . $id . '.php');
		$got = array();
		foreach ($template['widgets'] as $widget) {
			if (($widget['config']['regionType'] ?? '') !== 'custom_form') continue;
			foreach (_pg_cf_controls($widget['tree'], 0) as $key => $field) {
				if (isset($field['rules']['not_before'])) $got[$key] = array_values($field['rules']['not_before']);
			}
		}
		ksort($got);
		pg_assert_same($want, $got, $id);
	}
}
