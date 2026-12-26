<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the forms of a template's preview
 * (includes/fn/design_preview_forms.php), over every shipped template: no
 * field for office use only is drawn, and a form's button and Enter in a
 * field answer that nothing is sent.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Calls $each(template, template id, page key, drawn tree) for every page a
// preview shows of every shipped template.
function _design_preview_forms_each($each)
{
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		// Read from its file: one that needs the store is read without it too.
		$tpl = _pg_tpl_include($file);
		$tpl['id'] = $id;
		$pages = pg_design_template_preview_pages($tpl) + pg_design_template_visitor_pages($tpl) + pg_design_template_email_pages($tpl);
		foreach (array_keys($pages) as $key) $each($tpl, $id, $key, _pg_tpl_preview_tree(_pg_tpl_preview_page($tpl, $key)['tree'], $tpl));
	}
}

// The elements of a drawn tree: rows of the node's props, its attributes and
// whether a form (an element, or a widget marked as one) is around it.
function _design_preview_forms_nodes($node, $in_form = false)
{
	$attrs = _pg_cf_node_attrs($node);
	$props = isset($node['props']) ? $node['props'] : array();
	$tag = isset($props['tag']) ? $props['tag'] : '';
	$out = array(array('tag' => $tag, 'props' => $props, 'attrs' => $attrs, 'in_form' => $in_form));
	$in_form = $in_form || $tag === 'form' || isset($attrs['data-pg-preview-form']);
	foreach (isset($node['children']) ? $node['children'] : array() as $child) {
		foreach (_design_preview_forms_nodes($child, $in_form) as $row) $out[] = $row;
	}
	return $out;
}

function test_design_preview_forms_every_template()
{
	$office = $loose = $asked = $orphans = array();
	$forms = 0;
	_design_preview_forms_each(function ($tpl, $id, $key, $tree) use (&$office, &$loose, &$asked, &$orphans, &$forms) {
		$ids = $labels = array();
		foreach (_design_preview_forms_nodes($tree) as $n) {
			if (!empty($n['props']['_cf']['office_use_only'])) $office[] = $id . '/' . $key . ': ' . $n['attrs']['name'];
			if (isset($n['attrs']['id'])) $ids[$n['attrs']['id']] = true;
			if ($n['tag'] === 'label' && isset($n['attrs']['for'])) $labels[] = $n['attrs']['for'];
			if (isset($n['attrs']['data-pg-preview-form'])) $forms++;
			// A colour or tab chooser and a map's search box send nothing anywhere.
			$type = isset($n['attrs']['type']) ? $n['attrs']['type'] : '';
			$control = $type === 'submit' || (in_array($n['tag'], array('input', 'select', 'textarea'), true)
				&& !in_array($type, array('radio', 'checkbox'), true) && !isset($n['attrs']['data-pg-map-search']));
			if ($control && !$n['in_form']) $loose[] = $id . '/' . $key;
			if (isset($n['props']['_bindings']['section']) && $n['props']['_bindings']['section'] === 'captcha') $asked[] = $id . '/' . $key;
		}
		foreach ($labels as $for) if (!isset($ids[$for])) $orphans[] = $id . '/' . $key . ': ' . $for;
	});
	pg_assert_same(array(), $office, 'no field for office use only');
	pg_assert_same(array(), $orphans, 'no label left without its field');
	pg_assert_same(array(), array_values(array_unique($loose)), 'every field and send button is in a form the script knows');
	pg_assert_true($forms > 200, 'the forms were met: ' . $forms);
}

function test_design_preview_forms_as_the_site_drops_a_field()
{
	$tpl = pg_design_template('pinegrap-bikeshop');
	$layout = $tpl['widgets']['service_form']['tree'];
	$names = function ($tree) {
		$out = array();
		foreach (_design_preview_forms_nodes($tree) as $n) if (isset($n['attrs']['name']) && $n['tag'] !== 'button') $out[$n['attrs']['name']] = true;
		return array_keys($out);
	};
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_preview_forms.php');
	$drawn = _pg_tpl_preview_form_tree($layout);
	pg_assert_same(array('status', 'quote'), array_values(array_diff($names($layout), $names($drawn))), 'the workshop\'s own two fields');
	pg_assert_same(count($layout['children']) - 2, count($drawn['children']), 'their boxes go with them');

	$node = function ($tag, $attrs, $children = array(), $more = array()) {
		$list = array();
		foreach ($attrs as $name => $value) $list[] = array('name' => $name, 'value' => $value);
		return array('type' => 'semantic', 'props' => array('tag' => $tag, '_attrs' => $list) + $more, 'children' => $children);
	};
	$box = function ($value, $office) use ($node) {
		return $node('div', array(), array($node('input', array('type' => 'radio', 'name' => 'Stage', 'id' => 's-' . $value, 'value' => $value), array(), $office ? array('_cf' => array('office_use_only' => true)) : array()),
			$node('label', array('for' => 's-' . $value))));
	};
	$group = _pg_tpl_preview_form_tree(array('type' => 'root', 'props' => array(), 'children' => array($node('div', array(), array($box('new', true), $box('done', false))), $node('p', array()))));
	pg_assert_same(array(), $names($group), 'every box of a group whose first one is the office\'s');
}

function test_design_preview_forms_shown_when()
{
	$html = pg_design_template_preview_html('pinegrap-clinic', 'appointment');
	pg_assert_contains('data-pg-preview-shown="' . h('{"field":"insurance"'), $html, 'the rule stands on the field');
	pg_assert_contains('PgFormRules.ruleHolds', $html, 'and the script reads it');
	pg_assert_false(strpos(pg_design_template_preview_html('pinegrap-bikeshop', 'service_request'), 'PgFormRules') !== false, 'no such script without a rule');
}

function test_design_preview_forms_say_nothing_is_sent()
{
	$html = pg_design_template_preview_html('pinegrap-bikeshop', 'service_request');
	$text = h(lang('This is a preview of the template: the form is not sent.'));
	pg_assert_contains('role="status" data-text="', $html, 'one live region');
	pg_assert_contains('data-form="' . $text . '"', $html, 'a custom form\'s line');
	pg_assert_contains('data-pg-preview-form', $html);
	pg_assert_false(strpos($html, 'name="quote"') !== false, 'the quote is the workshop\'s');
	pg_assert_contains('data-form="' . $text . '"', pg_design_template_preview_html('pinegrap-bikeshop', 'login'), 'the sign-in page\'s line');
	pg_assert_contains('data-form="' . $text . '"', pg_design_template_preview_html('pinegrap-bikeshop', 'search'), 'the search page\'s line');
	pg_assert_contains('<style id="pg-preview-still">form{pointer-events:none}</style>', $html, 'a picture\'s forms take no pointer');
	pg_assert_same(lang('Price quote'), _pg_cf_controls(pg_design_template('pinegrap-bikeshop')['widgets']['service_form']['tree'])['quote']['label'], 'a price quote, not a citation');
}

// The preview's own script run in Node with a page of a few stand-ins:
// what each press answers.
function test_design_preview_forms_script_answers()
{
	$node = trim((string) shell_exec('command -v node 2>/dev/null'));
	if ($node === '') return;
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_preview_forms.php');
	preg_match_all('~<script>(.*?)</script>~s', _pg_tpl_preview_foot('<form></form>'), $m);
	$js = <<<'JS'
var on={},posted=[],note={textContent:"",getAttribute:function(k){return k;}};
var window={name:"pg-design-tour"},parent={postMessage:function(d){posted.push(d.pgDesignPreviewOpen);}};
var location={href:"https://x.test/p?template=t&page=home"};
var document={addEventListener:function(k,f){(on[k]=on[k]||[]).push(f);},getElementById:function(id){return id==="pg-preview-note"?note:null;}};
function setTimeout(){return 0;}function clearTimeout(){}
JS;
	$js .= "\n" . implode("\n", $m[1]) . "\n" . <<<'JS'
function el(tag,type,form,near){return{tagName:tag,type:type,form:form,getAttribute:function(k){return k==="type"?type:(this[k]||null);},
closest:function(q){if(q==="button,input")return this;if(q==="[data-pg-preview-form]")return near||null;return null;}};}
function fire(kind,t,key){note.textContent="";posted=[];var e={target:t,key:key,stopped:false,preventDefault:function(){this.stopped=true;},stopPropagation:function(){}};
on[kind].forEach(function(f){if(kind!=="click"||f.length)f(e);});return [e.stopped,note.textContent,posted.join()];}
function form(a){return{getAttribute:function(){return a;}};}
process.stdout.write(JSON.stringify({
send:fire("click",el("BUTTON","submit",null,{})),
toggle:fire("click",el("BUTTON","button",null,{})),
search:fire("click",el("BUTTON","submit",form("?template=t&page=search"))),
same:fire("click",el("BUTTON","submit",form("?template=t&page=home"))),
bare:fire("click",el("BUTTON","submit",form(null))),
enter:fire("keydown",el("INPUT","email",null,{}),"Enter"),
area:fire("keydown",el("TEXTAREA","textarea",null,{}),"Enter"),
letter:fire("keydown",el("INPUT","text",null,{}),"a"),
outside:fire("keydown",el("INPUT","text",null,null),"Enter")}));
JS;
	$file = tempnam(sys_get_temp_dir(), 'pgpf');
	file_put_contents($file, $js);
	$got = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1'), true);
	unlink($file);
	$says = array(true, 'data-form', '');
	$quiet = array(false, '', '');
	pg_assert_same(array('send' => $says, 'toggle' => $quiet, 'search' => array(true, '', 'search'), 'same' => $says, 'bare' => $says,
		'enter' => $says, 'area' => $quiet, 'letter' => $quiet, 'outside' => $quiet), $got, 'what each press answers');
}
