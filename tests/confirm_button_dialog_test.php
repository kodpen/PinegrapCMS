<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a control's data-confirm-content question asked in the panel's
 * own dialog: the main button's label, the delete's soft rose button, where
 * the question goes, and the three handlers that ask through it.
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

function confirm_button_dialog_js()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
}

function confirm_button_dialog_part($js, $start)
{
	$at = strpos($js, $start);
	pg_assert_true($at !== false, $start . ' is there');

	return (string) substr($js, (int) $at, (int) strpos($js, "\n}", (int) $at) - (int) $at) . "\n}";
}

// The pure parts, run in node when it is there.
function test_confirm_button_dialog_pure_parts()
{
	$js = confirm_button_dialog_js();
	$fns = confirm_button_dialog_part($js, 'function pgConfirmButtonLabel(') . "\n"
		. confirm_button_dialog_part($js, 'function pgConfirmButtonDeletes(') . "\n"
		. confirm_button_dialog_part($js, 'function pgConfirmQuestionParts(');
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));

	if ($node === '') {
		pg_assert_contains("/delete|remove|purge|erase|destroy/i", $fns);
		return;
	}

	$cases = "console.log(JSON.stringify(["
		. "pgConfirmButtonLabel('\\n  Delete \\n user ', '', ''), pgConfirmButtonLabel('', 'Remove', ''), pgConfirmButtonLabel(' ', '', 'Purge cache'), pgConfirmButtonLabel('', null, null),"
		. "pgConfirmButtonDeletes('btn btn-solid theme-danger', '', ''), pgConfirmButtonDeletes('pg-button', 'submit_delete', 'Delete'), pgConfirmButtonDeletes('pg-button pg-button-danger', '', ''),"
		. "pgConfirmButtonDeletes('btn theme-primary', 'submit_send', 'Send'), pgConfirmButtonDeletes('pg-job-btn', '', ''),"
		. "pgConfirmQuestionParts('Delete this user? It cannot be undone.', 'Delete'), pgConfirmQuestionParts('Are you sure?', 'Delete'),"
		. "pgConfirmQuestionParts('This will empty the cache.', 'Purge')]));";
	$file = tempnam(sys_get_temp_dir(), 'pgconfirm');
	file_put_contents($file, $fns . "\n" . $cases);
	$out = trim((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file)));
	unlink($file);

	pg_assert_same(
		'["Delete user","Remove","Purge cache","",true,true,true,false,false,'
		. '{"title":"Delete this user?","message":"It cannot be undone."},{"title":"Are you sure?","message":""},'
		. '{"title":"Purge","message":"This will empty the cache."}]',
		$out
	);
}

// The three handlers ask through pgConfirmClick(), not the browser's box.
function test_confirm_button_dialog_handlers_use_the_panel_dialog()
{
	$js = confirm_button_dialog_js();

	foreach (array(
		"'.pg-list-table button.no-submit[data-confirm-content]', function (event) {\n        window.pgConfirmClick(this, event);",
		"'.pg-job-btn[data-confirm-content], [data-pg-tool][data-confirm-content]', function (event) {\n        window.pgConfirmClick(this, event);",
		"} else if (result != true && typeof window.pgConfirm === 'function') {\n                window.pgConfirmClick(this, event);",
	) as $needle) {
		pg_assert_contains($needle, $js);
	}

	$click = confirm_button_dialog_part($js, 'window.pgConfirmClick = function');
	pg_assert_contains("look: 'a'", $click, 'look A buttons');
	pg_assert_contains('afterClose: true', $click, 'answered once the dialog has closed');
	pg_assert_contains('el.click();', $click, 'a yes sends the click again');
	pg_assert_false(strpos($click, "lang('OK')") !== false, 'the main button never reads OK');

	$confirm = confirm_button_dialog_part($js, '    window.pgConfirm = function');
	pg_assert_contains("'pg-button pg-button-danger'", $confirm, 'a delete is the soft rose button');
}

// The main button reads the control's words without its icon: a Material
// Icons glyph is a word the font draws ("delete"), and Edit Country's Delete
// asked under "deleteDelete" with a button reading the same.
function test_confirm_button_dialog_label_leaves_icons_out()
{
	$js = confirm_button_dialog_js();
	$fns = confirm_button_dialog_part($js, 'function pgConfirmControlText(');
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));

	pg_assert_contains('pgConfirmButtonLabel(pgConfirmControlText(el)', confirm_button_dialog_part($js, 'window.pgConfirmClick = function'));

	if ($node === '') {
		return;
	}

	$cases = "function t(v){return {nodeType:3,nodeValue:v};}"
		. "function e(cls,kids,hidden){return {nodeType:1,className:cls,childNodes:kids,getAttribute:function(n){return n==='aria-hidden'&&hidden?'true':null;}};}"
		. "console.log(JSON.stringify(["
		. "pgConfirmControlText(e('btn',[e('material-icons me-3',[t('delete')]),e('pg-btn-label',[t('Delete')])])),"
		. "pgConfirmControlText(e('btn',[e('material-symbols-outlined',[t('close')]),t(' Remove ')])),"
		. "pgConfirmControlText(e('btn',[e('bi bi-trash',[t('x')],true),t('Purge')])),"
		. "pgConfirmControlText(e('btn',[e('',[t('Send ')]),e('badge',[t('3')])]))"
		. "]));";
	$file = tempnam(sys_get_temp_dir(), 'pgconfirm');
	file_put_contents($file, $fns . "\n" . $cases);
	$out = trim((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file)));
	unlink($file);

	pg_assert_same('["Delete"," Remove ","Purge","Send 3"]', $out);
}

// After a yes on a form's own question (data-pg-confirm, a ticked box) the
// form goes out as the pressed button sent it. Without requestSubmit() its
// name and value ride in a hidden field, and the form is not left marked
// as answered.
function test_confirm_button_dialog_submit_after_yes_keeps_the_button()
{
	$js = confirm_button_dialog_js();
	$fn = confirm_button_dialog_part($js, 'window.pgSubmitConfirmed = function');
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));

	pg_assert_contains('window.pgSubmitConfirmed(form, submitter);', $js);

	if ($node === '') {
		return;
	}

	$cases = "var window = { setTimeout: function (f) { f(); } };\n" . $fn . ";\n"
		. "function form(modern){var f={attrs:{},kids:[],sent:null,"
		. "setAttribute:function(n,v){this.attrs[n]=v;},"
		. "appendChild:function(c){c.parentNode=this;this.kids.push(c);},"
		. "removeChild:function(c){this.kids.splice(this.kids.indexOf(c),1);c.parentNode=null;},"
		. "ownerDocument:{createElement:function(){return {};}},"
		. "submit:function(){this.sent=this.kids.map(function(k){return k.name+'='+k.value;}).join('&')||'plain';}};"
		. "if(modern){f.requestSubmit=function(b){this.sent=b?b.name+'='+b.value:'default';};}return f;}\n"
		. "var a=form(true),b=form(false),c=form(false),d=form(true);\n"
		. "window.pgSubmitConfirmed(a,{form:a,name:'submit_delete',value:'Delete'});\n"
		. "window.pgSubmitConfirmed(b,{form:b,name:'submit_delete',value:'Delete'});\n"
		. "window.pgSubmitConfirmed(c,null);\n"
		. "window.pgSubmitConfirmed(d,{form:a,name:'x',value:'1'});\n"
		. "console.log(JSON.stringify([a.sent,'confirmed' in a.attrs,b.sent,'confirmed' in b.attrs,b.kids.length,c.sent,d.sent]));";
	$file = tempnam(sys_get_temp_dir(), 'pgconfirm');
	file_put_contents($file, str_replace("'data-pg-confirmed'", "'confirmed'", $cases));
	$out = trim((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1'));
	unlink($file);

	pg_assert_same('["submit_delete=Delete",true,"submit_delete=Delete",false,0,"plain","default"]', $out);
}

// Ctrl+S while a question is open saves nothing behind it: the page under a
// modal dialog is inert, and Ctrl+S on "Delete this country?" posted the
// country's form with submit_save and left the page.
function test_confirm_button_dialog_ctrl_s_stays_out_of_the_page_behind()
{
	$js = confirm_button_dialog_js();
	$fn = confirm_button_dialog_part($js, 'function pgShortcutFormInReach(');
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));

	pg_assert_contains('pgSaveShortcutButton($(this)).length > 0 && pgShortcutFormInReach(this, document)', $js);
	pg_assert_contains('if (form.length && !pgShortcutFormInReach(form[0], document)) {', $js);

	if ($node === '') {
		return;
	}

	$cases = $fn . "\n"
		. "function box(kids){var b={kids:kids||[],contains:function(n){if(n===b)return true;for(var i=0;i<b.kids.length;i++){if(b.kids[i]===n||(b.kids[i].contains&&b.kids[i].contains(n)))return true;}return false;}};return b;}\n"
		. "function doc(modals,active,old){return {activeElement:active,querySelectorAll:function(q){if(old&&q==='dialog:modal'){throw new Error('x');}return modals;}};}\n"
		. "var pageForm=box(),button=box(),confirmDlg=box([button]),drawerForm=box(),drawer=box([drawerForm]),inner=box(),outerForm=box([inner]);\n"
		. "console.log(JSON.stringify(["
		. "pgShortcutFormInReach(pageForm,doc([],null)),"
		. "pgShortcutFormInReach(pageForm,doc([confirmDlg],button)),"
		. "pgShortcutFormInReach(drawerForm,doc([drawer],null)),"
		. "pgShortcutFormInReach(drawerForm,doc([drawer,confirmDlg],button)),"
		. "pgShortcutFormInReach(outerForm,doc([inner],null)),"
		. "pgShortcutFormInReach(null,doc([confirmDlg],button)),"
		. "pgShortcutFormInReach(pageForm,doc([confirmDlg],button,true))"
		. "]));";
	$file = tempnam(sys_get_temp_dir(), 'pgconfirm');
	file_put_contents($file, $cases);
	$out = trim((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1'));
	unlink($file);

	pg_assert_same('[true,false,true,false,true,false,false]', $out);
}

// The designer's Delete (edit_system_style.php) asks its own question, "Delete
// the design" (style_designer.src.js, #sd-delete-style). Without no-submit the
// shared handler asked first, with the delete button focused, and the
// designer's dialog asked a second time after the yes.
function test_confirm_button_dialog_designer_delete_asked_once()
{
	$php = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_system_style.php');
	$sd = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_true(preg_match('/<button[^>]*id="sd-delete-style"[^>]*>/', $php, $match) === 1, 'the designer Delete button is there');
	pg_assert_contains("getElementById('sd-delete-style')", $sd);
	pg_assert_true(preg_match('/class="[^"]*\bno-submit\b/', $match[0]) === 1, 'the shared confirm handler leaves the designer Delete alone');
}
