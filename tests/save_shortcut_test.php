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

	pg_assert_true(strpos($orders, 'action="edit_orders.php" method="post" class="view_orders disable_shortcut"') !== false, 'the Orders list form');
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
// or marked. A button tied to its form from outside (form="...") is not found
// either, as the lookup reads the buttons inside the form.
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

			if ((strpos($button, ' form="') === false) && preg_match('/name="submit_(save|create)"|data-pg-save-shortcut/', $button)) {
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

// Every screen with a Save in its save bar is reached by the key, but for
// two whose buttons sit outside their form and the ERP export, which makes a
// download and stores nothing.
function test_save_shortcut_reaches_every_save_bar()
{
	pg_assert_same(
		array('erp_export.php', 'erp_stock_count.php', 'view_system_style_source.php'),
		save_shortcut_test_unfound_screens(),
		'only the bars outside their form and the download are left'
	);
}
