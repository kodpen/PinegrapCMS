<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests which new widgets come with "Include the contents in translation"
 * on: the rule (pg_tr_new_record_widget()) and its twin in the visual
 * designer, the two pages made with a collection, and every widget of the
 * ready designs.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_pages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');

// Settings of a new widget, whether its form is a collection, and whether
// the key is written.
function widget_translated_by_default_cases()
{
	return array(
		'list, no collection'            => array(array('regionType' => 'form_list_view'), false, false),
		'record view, no collection'     => array(array('regionType' => 'form_item_view', 'access_control' => 'public'), false, false),
		'list of a collection'           => array(array('regionType' => 'form_list_view'), true, true),
		'public record view'             => array(array('regionType' => 'form_item_view', 'access_control' => 'public'), true, true),
		'record view behind a sign-in'   => array(array('regionType' => 'form_item_view', 'access_control' => 'logged_in'), true, true),
		'each person their own'          => array(array('regionType' => 'form_item_view', 'access_control' => 'submitter_only'), true, false),
		'another kind of widget'         => array(array('regionType' => 'custom_form'), true, false),
		'no kind'                        => array(array(), true, false),
	);
}

function test_widget_translated_by_default_rule()
{
	foreach (widget_translated_by_default_cases() as $name => $case) {
		list($config, $collection, $on) = $case;
		$expected = $on ? $config + array('translate_records' => true) : $config;
		pg_assert_same($expected, pg_tr_new_record_widget($config, $collection), $name);
	}

	$off = array('regionType' => 'form_list_view', 'translate_records' => false);
	pg_assert_same($off, pg_tr_new_record_widget($off, true), 'a switch set already stays');
}

// A stored widget without the key is one of a running site: it reads as off.
function test_widget_translated_by_default_missing_key_is_off()
{
	pg_assert_same(0, pg_tr_widget_record_form('{"regionType":"form_list_view","custom_form_page_id":7}'));
	pg_assert_same(7, pg_tr_widget_record_form('{"regionType":"form_list_view","custom_form_page_id":7,"translate_records":true}'));
}

// Runs functions of the designer's source in Node; null without Node.
function widget_translated_by_default_node($names, $script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$js = '';

	foreach ($names as $name) {
		$found = preg_match('/^    function ' . preg_quote($name, '/') . '\(.*?^    \}\n/ms', $source, $match);
		pg_assert_same(1, $found, 'the designer has ' . $name . '()');
		$js .= $found ? $match[0] : '';
	}

	$file = tempnam(sys_get_temp_dir(), 'pgtrdef');
	file_put_contents($file, $js . "\n" . $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_widget_translated_by_default_designer_twin()
{
	$cases = array();

	foreach (widget_translated_by_default_cases() as $name => $case) {
		$cases[] = array('name' => $name, 'config' => (object) $case[0], 'collection' => $case[1]);
	}

	$answer = widget_translated_by_default_node(array('_swNewRecordWidget'),
		'console.log(JSON.stringify(' . json_encode($cases) . '.map(function (c) { return _swNewRecordWidget(c.config, c.collection).translate_records === true; })));');

	if ($answer === null) {
		return;
	}

	pg_assert_same(array_column(array_values(widget_translated_by_default_cases()), 2), $answer);
}

function test_widget_translated_by_default_designer_form_chosen()
{
	$answer = widget_translated_by_default_node(array('_swNewRecordWidget', '_swFormBound'), <<<'JS'
var on = function (cfg, form, coll) { var c = _swFormBound(cfg, form, coll); return c.translate_records === undefined ? null : c.translate_records; };
console.log(JSON.stringify({
	fresh: on({ regionType: 'form_list_view' }, 4, true),
	plain: on({ regionType: 'form_list_view' }, 4, false),
	to_plain: on({ regionType: 'form_list_view', custom_form_page_id: 3, translate_records: true }, 4, false),
	to_collection: on({ regionType: 'form_item_view', custom_form_page_id: 3, translate_records: false }, 4, true),
	same_off: on({ regionType: 'form_list_view', custom_form_page_id: 4, translate_records: false }, 4, true),
	same_missing: on({ regionType: 'form_list_view', custom_form_page_id: 4 }, 4, true),
	older_name: on({ regionType: 'blog_list', form_page_id: 3 }, 4, true),
	none: on({ regionType: 'form_list_view', custom_form_page_id: 3, translate_records: true }, 0, false)
}));
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		'fresh' => true, 'plain' => null, 'to_plain' => null, 'to_collection' => true,
		'same_off' => false, 'same_missing' => null, 'older_name' => true, 'none' => null,
	), $answer);
}

// The widget's own "Collection" row turns its switch on; the row of a
// classic page's region has no widget and names none.
function test_widget_translated_by_default_designer_wiring()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('_swFormBound(cfg, newFormId, _swFormCollOn(newFormId))', $js, 'the form chosen in the panel');
	pg_assert_contains('_swFormCollSwitchHtml(_curFormId, null, sid)', $js, 'the widget\'s Collection row names the widget');
	pg_assert_contains('_patchSysCfg(sid, function (cfg) { _swNewRecordWidget(cfg, true); }', $js, 'made a collection from the widget');
	pg_assert_same(false, strpos($js, 'Off by default: the'), 'the comment tells the rule');
}

function test_widget_translated_by_default_collection_pages()
{
	foreach (array('list' => 'form_list_view', 'detail' => 'form_item_view', 'collection' => 'custom_form') as $what => $kind) {
		$res = pg_coll_pages_check(array(
			'what' => $what, 'title' => 'Teachers', 'name' => 'teachers', 'collection' => 'Teachers', 'collection_page_id' => 12,
			'widget_tree' => '{"_id":"root","type":"root","props":{},"children":[]}',
			'widget_config' => json_encode(array('regionType' => $kind, 'custom_form_page_id' => 12)),
		));
		pg_assert_true($res['ok'], $what);
		pg_assert_same($what !== 'collection', isset($res['config']['translate_records']) && $res['config']['translate_records'] === true, $what);
	}
}

// The names of the fields in a form widget's tree.
function widget_translated_by_default_field_names($node)
{
	$names = array();

	foreach ($node as $child) {
		if (!is_array($child)) {
			continue;
		}

		if (isset($child['name'], $child['value']) && $child['name'] === 'name') {
			$names[] = $child['value'];
		}

		$names = array_merge($names, widget_translated_by_default_field_names($child));
	}

	return $names;
}

// The widgets a part of a design places, those of the shared parts and
// widgets it holds included. $seen collects them by 'templateWidget:<key>'.
function widget_translated_by_default_placed($node, $tpl, &$seen)
{
	foreach ($node as $key => $value) {
		if (is_array($value)) {
			widget_translated_by_default_placed($value, $tpl, $seen);
		} elseif (($key === 'templateWidget' || $key === 'templateShared') && !isset($seen[$key . ':' . $value])) {
			$seen[$key . ':' . $value] = true;
			$from = ($key === 'templateWidget') ? 'widgets' : 'shared';

			if (isset($tpl[$from][$value]) && is_array($tpl[$from][$value])) {
				widget_translated_by_default_placed($tpl[$from][$value], $tpl, $seen);
			}
		}
	}
}

// Of every ready design: a form whose records join the translation is shown
// by a widget with the key on a public page. A list behind a sign-in then
// sends nothing that is not public already.
function test_widget_translated_by_default_public_forms_only()
{
	$behind = 0;
	$only_behind = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		$tpl = pg_tr_template_record_widgets(_pg_tpl_include($file));
		$public = array();

		foreach ($tpl['pages'] as $page) {
			$open = isset($page['folder'], $tpl['folders'][$page['folder']]) && $tpl['folders'][$page['folder']]['access'] === 'public';
			$seen = array();
			widget_translated_by_default_placed($page, $tpl, $seen);

			foreach (array_keys($seen) as $name) {
				$public[$name] = $open || !empty($public[$name]);
			}
		}

		$forms = array();

		foreach (isset($tpl['widgets']) ? $tpl['widgets'] : array() as $key => $widget) {
			if (empty($widget['config']['translate_records'])) {
				continue;
			}

			$form = $widget['config']['custom_form_page_id'];
			$open = !empty($public['templateWidget:' . $key]);
			$behind += $open ? 0 : 1;
			$forms[$form] = $open || !empty($forms[$form]);
		}

		foreach (array_keys($forms, false, true) as $form) {
			$only_behind[] = $id . ' ' . $form;
		}

		unset($tpl);
		gc_collect_cycles();
	}

	pg_assert_same(array(), $only_behind, 'no form joins only through pages that are not public');
	pg_assert_same(23, $behind, 'the widgets with the key on no public page');
}

// A design's own value wins over the rule, for the directory too.
function test_widget_translated_by_default_design_value_wins()
{
	$widget = function ($form, $more = array()) {
		return array('config' => array('regionType' => 'form_list_view', 'custom_form_page_id' => '{{tab:' . $form . '}}') + $more);
	};
	$tpl = pg_tr_template_record_widgets(array(
		'pages'   => array(
			array('key' => 'staff_entry', 'form' => array('collection' => true)),
			array('key' => 'trainer_new', 'form' => array('collection' => true)),
		),
		'widgets' => array(
			'directory'     => $widget('staff_entry'),
			'directory_on'  => $widget('staff_entry', array('translate_records' => true)),
			'trainers'      => $widget('trainer_new'),
			'trainers_off'  => $widget('trainer_new', array('translate_records' => false)),
		),
	));
	$keys = array_map(function ($one) {
		return isset($one['config']['translate_records']) ? $one['config']['translate_records'] : null;
	}, $tpl['widgets']);
	pg_assert_same(array('directory' => null, 'directory_on' => true, 'trainers' => true, 'trainers_off' => false), $keys);
}

// Of every ready design: the widgets of a collection form that do not show
// each person their own records carry the key, no other widget does. The
// staff directory, whose form is 'staff_entry' in every design, is left out
// wherever it is shown.
function test_widget_translated_by_default_ready_designs()
{
	$count = array('on' => 0, 'own' => 0, 'no collection' => 0, 'directory' => 0);
	$designs = 0;
	$directories = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		$tpl = pg_tr_template_record_widgets(_pg_tpl_include($file));
		$forms = array();
		$designs++;

		foreach ($tpl['pages'] as $page) {
			$forms['{{tab:' . $page['key'] . '}}'] = !empty($page['form']['collection']);
		}

		foreach (isset($tpl['widgets']) ? $tpl['widgets'] : array() as $key => $widget) {
			$config = isset($widget['config']) ? $widget['config'] : array();

			// The directory is the one collection that asks for a person's
			// e-mail address, phone number and a few words about them.
			if (isset($config['regionType'], $widget['page']) && $config['regionType'] === 'custom_form' && !empty($forms['{{tab:' . $widget['page'] . '}}'])
				&& !array_diff(array('email', 'phone', 'bio'), widget_translated_by_default_field_names($widget['tree']))) {
				pg_assert_same('staff_entry', $widget['page'], $id . ' keeps its directory under the fixed key');
				$directories++;
			}

			$has = isset($config['translate_records']);

			if (!in_array(isset($config['regionType']) ? $config['regionType'] : '', array('form_list_view', 'form_item_view'), true)) {
				pg_assert_false($has, $id . '/' . $key . ' is no record widget');
				continue;
			}

			$form = $config['custom_form_page_id'];
			pg_assert_true(isset($forms[$form]), $id . '/' . $key . ' names a form of the design');
			$kind = ($form === '{{tab:staff_entry}}') ? 'directory' : (!$forms[$form] ? 'no collection' : ((isset($config['access_control']) && $config['access_control'] === 'submitter_only') ? 'own' : 'on'));
			$count[$kind]++;
			pg_assert_same($kind === 'on', $has && $config['translate_records'] === true, $id . '/' . $key . ' (' . $kind . ')');
		}

		unset($tpl);
		gc_collect_cycles();
	}

	pg_assert_same($designs, $directories, 'every design has its directory');
	pg_assert_true($count['directory'] >= $designs, $count['directory'] . ' widgets show a directory');
	pg_assert_same(522, $count['on'], 'the widgets that carry the key; a design that adds or drops one changes this number');
	pg_assert_true($count['own'] >= 6, $count['own'] . ' show each person their own');
	pg_assert_true($count['no collection'] > 0);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	$from = strpos($source, 'function _pg_tpl_builtin_load(');
	pg_assert_contains('pg_tr_template_record_widgets($tpl)', substr($source, $from, strpos($source, "\n}", $from) - $from), 'the one place a shipped design is read');
}
