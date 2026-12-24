<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's Ctrl+S shortcut (assets/js/backend.src.js). Without
 * a focused form it falls back to the first visible form with a save button,
 * and it only ever presses that button: a form without one is never
 * submitted, since a bare submit skipped the button's confirmation. A dialog that
 * saves on Ctrl+S itself (Site Settings, a code editor dialog) takes the key
 * first; the shortcut then leaves it alone instead of submitting the screen
 * behind the dialog as well, which saved that form, reloaded the page and
 * closed the dialog before its own answer arrived.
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

// The shortcut's case for the S key, up to the end of its switch.
function save_shortcut_test_case()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$from = strpos($source, "case 's':");

	if ($from === false) {
		return '';
	}

	$to = strpos($source, "\n    });", $from);

	return ($to === false) ? substr($source, $from) : substr($source, $from, $to - $from);
}

// A key something else has already handled stops the shortcut before it looks
// for a form, falls back to one or presses a button.
function test_save_shortcut_leaves_a_handled_key_alone()
{
	$case = save_shortcut_test_case();

	$guard = strpos($case, 'if (event.isDefaultPrevented()) {');
	$closest = strpos($case, "closest('form:not(.disable_shortcut)')");
	$fallback = strpos($case, "\$('form:not(.disable_shortcut)').filter(':visible').filter(");
	$press = strpos($case, 'button[0].click();');

	pg_assert_true($case !== '', 'the shortcut case is found');
	pg_assert_true(preg_match('/if \(event\.isDefaultPrevented\(\)\) \{\s*break;\s*\}/', $case) === 1, 'a handled key ends the case');
	pg_assert_true(($guard !== false) && ($closest !== false) && ($guard < $closest), 'before the focused form is looked for');
	pg_assert_true(($guard !== false) && ($fallback !== false) && ($guard < $fallback), 'before the first form on the screen is taken');
	pg_assert_true(($guard !== false) && ($press !== false) && ($guard < $press), 'before a button is pressed');
}

// The Site Settings dialog takes the key the way the shortcut checks for: it
// prevents the default and saves itself.
function test_save_shortcut_settings_dialog_takes_the_key()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_true(
		preg_match("/el\\.addEventListener\\('keydown', function \\(event\\) \\{\\s*if \\(\\(event\\.ctrlKey \\|\\| event\\.metaKey\\) && \\(\\(event\\.key === 's'\\) \\|\\| \\(event\\.key === 'S'\\)\\)\\) \\{\\s*event\\.preventDefault\\(\\);\\s*save\\(\\);/", $source) === 1,
		'the dialog prevents the default and saves');
}

// The visual designer takes Ctrl+S on the window in the capture phase and
// stops it there. The code dialog (codemirror_modal.js) saves on the key
// inside its editor, so the designer has to leave a key typed in the dialog
// alone; otherwise the whole design was saved and the dialog stayed open with
// its code unapplied.
function test_save_shortcut_designer_leaves_the_code_dialog_alone()
{
	$designer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$dialog = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/codemirror_modal.js');

	pg_assert_true(
		preg_match("/ae\.closest\('[^']*#pgCodeEditorModal[^']*'\)\) return;\s*e\.preventDefault\(\);\s*e\.stopPropagation\(\);\s*_sdSaveShortcut\(\);/", $designer) === 1,
		'the designer returns before it stops the key and saves the design');
	pg_assert_true(strpos($dialog, 'id="pgCodeEditorModal"') !== false, 'the dialog carries the id the designer checks');
	pg_assert_true(strpos($dialog, "{ key: 'Mod-s', run: function () { _saveBtn.click(); return true; } }") !== false, 'the dialog presses its own Save on the key');
}

// The shortcut presses the save button and nothing else: a bare form.submit()
// skipped the button's click handlers and data-confirm-content, so the
// Orders list posted a bulk action refused with "No" (Delete included) and a
// subscription was paused or cancelled without its question.
function test_save_shortcut_never_submits_a_form_without_its_button()
{
	$case = save_shortcut_test_case();

	pg_assert_true($case !== '', 'the shortcut case is found');
	pg_assert_true(strpos($case, '.submit()') === false, 'no bare form submit');
	pg_assert_true(strpos($case, 'pgSaveShortcutButton(form)') !== false, 'the button comes from the shared lookup');
	pg_assert_true(strpos($case, "return pgSaveShortcutButton(\$(this)).length > 0 && pgShortcutFormInReach(this, document);") !== false, 'the fallback form must have a save button');
}

// The hint goes only on the button the shortcut presses, never on the first
// submit button of a form without one ("Create Labels", "New link").
function test_save_shortcut_hint_only_on_the_pressed_button()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$from = strpos($source, "\$('form:not(.disable_shortcut)').each(function () {");
	$hint = ($from === false) ? '' : substr($source, $from, 600);

	pg_assert_true($hint !== '', 'the hint loop is found');
	pg_assert_true(strpos($hint, 'var button = pgSaveShortcutButton($(this));') !== false, 'the hint uses the shortcut lookup');
	pg_assert_true(strpos($hint, '[type=submit]') === false, 'no first submit button fallback');
}

// A bulk action refused with "No" clears the hidden action it wrote before
// the question, so a later submit cannot post it.
function test_save_shortcut_refused_bulk_action_is_cleared()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_true(
		preg_match("/\} else \{\s*(\/\/[^\n]*\n\s*)*if \(result == true\) \{\s*document\.form\.action\.value = '';\s*\}\s*return false;/", $source) === 1,
		'the No branch empties document.form.action');
}

// Forms that only act carry disable_shortcut.
function test_save_shortcut_action_forms_are_excluded()
{
	$orders = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_orders.php');
	$subscriptions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_subscriptions.php');
	$quotes = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_cart_quotes.php');

	pg_assert_true(strpos($orders, 'action="view_orders.php" method="post" class="view_orders disable_shortcut"') !== false, 'the Orders list form');
	pg_assert_true(strpos($subscriptions, 'method="post" class="d-inline-block disable_shortcut"') !== false, 'the subscription action forms');
	pg_assert_true(preg_match('/<form name="form" action="\' \. h\(\$self\) \. \'" method="post" class="disable_shortcut">/', $quotes) === 1, 'the cart quotes list form');
}

// A create screen has no submit_save: the shortcut presses its submit_create
// button and gives it the hint. Before, about forty create screens (Country,
// User, Gift Card, ERP documents) caught the key and saved nothing.
function test_save_shortcut_presses_create_without_save()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$from = strpos($source, 'function pgSaveShortcutButton($form) {');
	$lookup = ($from === false) ? '' : substr($source, $from, 600);

	pg_assert_true($lookup !== '', 'the lookup is found');
	pg_assert_true(strpos($lookup, "['submit_save', 'submit_create']") !== false, 'submit_save first, then submit_create');
	pg_assert_true(strpos($lookup, "\$form.attr('submitshortcut')") !== false, 'a named button still wins');
}

// A form that only issues an ERP invoice from the order screen carries
// submit_create too; it stays out of the shortcut.
function test_save_shortcut_order_invoice_form_is_excluded()
{
	$order = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');

	pg_assert_contains('<form method="post" action="add_erp_invoice.php" class="d-contents disable_shortcut">', $order, 'the Issue the Invoice form');
}

// Screens whose save button carries another name (submit_button, erp_action)
// or none mark it with data-pg-save-shortcut. Before, the key was caught on
// them and nothing was saved. The mark sits on the save button only: never on
// Delete, the quote's template buttons, Issue the Invoice or Delete Draft.
function test_save_shortcut_marked_button_on_other_names()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$from = strpos($source, 'function pgSaveShortcutButton($form) {');
	$lookup = ($from === false) ? '' : substr($source, $from, 900);
	pg_assert_contains('[data-pg-save-shortcut]', $lookup, 'the lookup takes a marked button');

	$screens = array(
		'add_product_group.php' => 1,
		'edit_product_group.php' => 1,
		'includes/templates/edit_key_code.php' => 1,
		'includes/templates/edit_auto_dialog.php' => 1,
		'add_erp_quote.php' => 1,
		'edit_erp_quote.php' => 1,
		'add_erp_purchase_order.php' => 1,
		'edit_erp_purchase_order.php' => 1,
		'edit_erp_invoice_draft.php' => 1,
		'add_erp_manual_invoice.php' => 1,
		'add_cart_quote.php' => 1,
		'create_file.php' => 1,
		'erp_expense_categories.php' => 1,
		'theme_designer.php' => 1,
	);

	foreach ($screens as $file => $count) {
		$php = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($count, substr_count($php, 'data-pg-save-shortcut'), $file . ': one marked button');
		pg_assert_true(preg_match('/<button[^>]*data-pg-save-shortcut[^>]*(Delete|value="issue"|value="delete"|template_action)/', $php) !== 1, $file . ': not on a delete or issue button');
	}

	foreach (array('edit_erp_invoice_draft.php', 'add_erp_manual_invoice.php') as $file) {
		$php = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('name="erp_action" value="draft" data-pg-save-shortcut', $php, $file . ': Save Draft is pressed');
	}
}

// Edit Submitted Form names its buttons after the record's state, so Save,
// or Save for Later on an incomplete record, carries the mark: the key saves
// and never moves the record between complete and incomplete. Add Submitted
// Form marks Save for Later, the button Return already pressed.
function test_save_shortcut_submitted_form_keeps_the_state()
{
	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	$add = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_submitted_form.php');

	pg_assert_same(2, substr_count($edit, 'data-pg-save-shortcut'), 'one mark in each state\'s buttons');
	pg_assert_same(1, preg_match('/<button[^>]* name="save_button"[^>]* data-pg-save-shortcut>/', $edit), 'a complete record: Save');
	pg_assert_same(1, preg_match('/<button[^>]* name="save_for_later_button"[^>]* data-pg-save-shortcut>/', $edit), 'an incomplete record: Save for Later');
	pg_assert_same(1, substr_count($add, 'data-pg-save-shortcut'), 'one mark on Add Submitted Form');
	pg_assert_same(1, preg_match('/<button[^>]* name="save_for_later_button"[^>]* data-pg-save-shortcut>/', $add), 'a new record: Save for Later');
}

// The screens whose save bar has a Save or Create button the shortcut does
// not find: no button inside its form is named submit_save or submit_create
// or marked. A button tied to its form from outside (form="...") counts too.
function save_shortcut_test_unfound_screens()
{
	$found = array();
	$files = array_merge(
		glob(PG_FUNCTIONS_DIR . '/*.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/forms/*.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/templates/*.php')
	);

	foreach ($files as $file) {
		$pieces = explode('<button', (string) pg_test_read_source($file));
		$saves = false;
		$reached = false;

		foreach (array_slice($pieces, 1) as $piece) {
			$button = explode('</button>', $piece)[0];

			if (strpos($button, 'type="submit"') === false) {
				continue;
			}

			if (preg_match('/name="submit_(save|create)"|data-pg-save-shortcut/', $button)) {
				$reached = true;
			}

			if ((strpos($button, 'class="btn my-1') !== false) && preg_match('/lang\((?:array\(\s*\'string\'\s*=>\s*)?\'(?:Save|Create)\b/', $button)) {
				$saves = true;
			}
		}

		if ($saves && !$reached) {
			$found[] = substr($file, strlen(PG_FUNCTIONS_DIR) + 1);
		}
	}

	sort($found);

	return $found;
}

// Every screen with a Save in its save bar is reached by the key, but for the
// ERP export, which makes a download and stores nothing.
function test_save_shortcut_reaches_every_save_bar()
{
	pg_assert_same(
		array('erp_export.php'),
		save_shortcut_test_unfound_screens(),
		'only the download is left'
	);
}

// The lookup run in Node over a small document: each case names the buttons
// inside a form and those anywhere else on the page, and prints the one the
// key presses.
function save_shortcut_test_pressed($cases)
{
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));

	if ($node === '') {
		return null;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$from = strpos($source, 'function pgSaveShortcutButton($form) {');
	$to = ($from === false) ? false : strpos($source, "\n}\n", $from);

	if ($to === false) {
		return 'the lookup is not found';
	}

	$js = substr($source, $from, $to - $from + 3) . <<<'JS'
var page = [];
function matches(node, selector) {
    if (selector === 'button') { return true; }
    var attribute = /^(?:button)?\[([a-z-]+)\]$/.exec(selector);
    if (!attribute) { throw new Error('selector: ' + selector); }
    return node.hasAttribute(attribute[1]);
}
function $(what) {
    var nodes = !what ? [] : (typeof what === 'string') ? page.filter(function (node) { return matches(node, what); }) : [].concat(what);
    var set = {
        length: nodes.length,
        attr: function (name) { return nodes[0].attrs[name]; },
        find: function (selector) { return $(nodes[0].inside.filter(function (node) { return matches(node, selector); })); },
        filter: function (by) { return $(nodes.filter(function (node, i) { return typeof by === 'string' ? matches(node, by) : by.call(node, i, node); })); },
        not: function (other) { var out = other.get(); return $(nodes.filter(function (node) { return out.indexOf(node) < 0; })); },
        first: function () { return $(nodes.slice(0, 1)); },
        get: function () { return nodes.slice(); }
    };
    nodes.forEach(function (node, i) { set[i] = node; });
    return set;
}
function button(label, attrs, form) {
    return { label: label, name: attrs.name || '', attrs: attrs, form: form, hasAttribute: function (name) { return name in this.attrs; } };
}
var other = { attrs: { id: 'other' }, inside: [] };
console.log(JSON.stringify(cases.map(function (item) {
    var form = { attrs: item.form || {}, inside: [] };
    var make = function (row) { return button(row[0], row[1], row[1].form === 'other' ? other : form); };
    form.inside = (item.inside || []).map(make);
    page = (item.before || []).map(make).concat(form.inside, (item.after || []).map(make));
    var pressed = pgSaveShortcutButton($(form));
    return pressed.length ? pressed[0].label : '';
})));
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgsave');
	file_put_contents($file, 'var cases = ' . json_encode($cases) . ";\n" . $js);
	$out = trim((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1'));
	unlink($file);

	return json_decode($out, true) ?? $out;
}

// A save button that names its form from outside is pressed; the other
// buttons of that bar, another form's save and an unnamed button never are.
function test_save_shortcut_finds_the_save_outside_its_form()
{
	$save = array('name' => 'submit_save', 'form' => 'mine');
	$cases = array(
		'named save outside' => array(array('after' => array(array('return', array('form' => 'mine')), array('save', $save), array('save and return', array('name' => 'submit_save_and_return', 'form' => 'mine')))), 'save'),
		'marked save beside apply' => array(array('after' => array(array('apply', array('name' => 'erp_action', 'form' => 'mine')), array('save', array('name' => 'erp_action', 'form' => 'mine', 'data-pg-save-shortcut' => '')))), 'save'),
		'apply and delete alone' => array(array('after' => array(array('apply', array('name' => 'erp_action', 'form' => 'mine')), array('delete', array('name' => 'submit_delete', 'form' => 'mine')))), ''),
		'the save of another form' => array(array('after' => array(array('save', array('name' => 'submit_save', 'form' => 'other')))), ''),
		'inside, but of another form' => array(array('inside' => array(array('stray', array('name' => 'submit_save', 'form' => 'other')))), ''),
		'the inside save stays first' => array(array('before' => array(array('head', $save)), 'inside' => array(array('own', array('name' => 'submit_save')))), 'own'),
		'the mark wins from outside' => array(array('inside' => array(array('named', array('name' => 'submit_save'))), 'after' => array(array('marked', array('form' => 'mine', 'data-pg-save-shortcut' => '')))), 'marked'),
		'submitshortcut from outside' => array(array('form' => array('submitshortcut' => 'go'), 'after' => array(array('marked', array('form' => 'mine', 'data-pg-save-shortcut' => '')), array('go', array('name' => 'go', 'form' => 'mine')))), 'go'),
		'a create button outside' => array(array('after' => array(array('create', array('name' => 'submit_create', 'form' => 'mine')))), 'create'),
	);

	$pressed = save_shortcut_test_pressed(array_column($cases, 0));

	if ($pressed === null) {
		return;
	}

	pg_assert_same(array_combine(array_keys($cases), array_column($cases, 1)), is_array($pressed) ? array_combine(array_keys($cases), $pressed) : $pressed, 'the button pressed in each case');
}

// A stock count: the key saves the counts and never applies or cancels the
// count. The scan box holds the focus when the screen opens, so its form and
// the cancel form step aside and the key reaches the counted lines.
function test_save_shortcut_stock_count_saves_the_counts()
{
	$count = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_stock_count.php');

	pg_assert_same(1, substr_count($count, 'data-pg-save-shortcut'), 'one marked button');
	pg_assert_contains('form="erp_stock_count_lines" name="erp_action" value="save" data-pg-save-shortcut', $count, 'Save the counts is marked');
	pg_assert_contains('<form method="post" action="erp_stock_count.php" id="erp_stock_count_scan" class="card mb-7 disable_shortcut" autocomplete="off">', $count, 'the scan form');
	pg_assert_contains('<form method="post" action="erp_stock_count.php" class="d-inline disable_shortcut">', $count, 'the cancel form');
}
