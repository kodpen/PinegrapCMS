<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the terms and conditions checkbox of a checkout page
 * (includes/fn/legal_documents.php): the server asks for it only when the
 * page last drawn for the visitor carried it, a posted value cannot skip a
 * drawn control, and every checkout renderer records what it drew.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_checkout_terms_drawn_reads_the_control()
{
	pg_assert_true(pg_checkout_terms_drawn('<div class="order_terms"><input type="checkbox" id="terms" name="terms" value="1" required></div>'), 'the classic control');
	pg_assert_true(pg_checkout_terms_drawn("<input name='terms' type=checkbox>"), 'single quotes');
	pg_assert_true(pg_checkout_terms_drawn('<INPUT type="checkbox" name=terms>'), 'unquoted, upper case');
	pg_assert_false(pg_checkout_terms_drawn('<input type="checkbox" name="legal_contract" value="1">'), 'a legal document box');
	pg_assert_true(pg_checkout_terms_drawn('<input type="checkbox" name="agree_terms" value="1">'), 'the designer express order\'s box');
	pg_assert_false(pg_checkout_terms_drawn('<input type="checkbox" name="my_terms" value="1">'), 'another field ending in terms');
	pg_assert_false(pg_checkout_terms_drawn('<input type="checkbox" name="terms_extra">'), 'another field starting with terms');
	pg_assert_false(pg_checkout_terms_drawn('<a href="/terms">terms and conditions</a>'), 'a link only');
}

function test_checkout_terms_note_keeps_what_the_page_drew()
{
	$saved = $_SESSION ?? null;
	$_SESSION = array();

	$button = '<input type="submit" name="submit_purchase_now" value="Purchase">';

	pg_checkout_terms_note(12, '<form><input type="checkbox" name="terms">' . $button . '</form>');
	pg_assert_same(true, $_SESSION['ecommerce']['terms_drawn'][12], 'drawn');

	pg_checkout_terms_note(12, '<form>' . $button . '</form>');
	pg_assert_same(false, $_SESSION['ecommerce']['terms_drawn'][12], 'the layout without the control');

	pg_checkout_terms_note(12, '<p>Your cart is empty.</p>');
	pg_assert_same(false, $_SESSION['ecommerce']['terms_drawn'][12], 'no purchase button: the last checkout draw stays');

	pg_checkout_terms_note(0, '<form>' . $button . '</form>');
	pg_assert_false(isset($_SESSION['ecommerce']['terms_drawn'][0]), 'no page id, nothing kept');

	$_SESSION = $saved;
}

function test_checkout_terms_required_rule()
{
	pg_assert_false(pg_checkout_terms_required('', 12, array()), 'no terms page');
	pg_assert_false(pg_checkout_terms_required('', 12, array('terms_drawn' => array(12 => true))), 'no terms page, drawn before');
	pg_assert_true(pg_checkout_terms_required('terms', 12, array()), 'nothing recorded: required');
	pg_assert_true(pg_checkout_terms_required('terms', 12, null), 'no cart session: required');
	pg_assert_true(pg_checkout_terms_required('terms', 12, array('terms_drawn' => array(12 => true))), 'drawn: required');
	pg_assert_false(pg_checkout_terms_required('terms', 12, array('terms_drawn' => array(12 => false))), 'drawn without it: not required');
	pg_assert_false(pg_checkout_terms_required('terms', '12', array('terms_drawn' => array(12 => false))), 'posted page id string');
	pg_assert_true(pg_checkout_terms_required('terms', 13, array('terms_drawn' => array(12 => false))), 'another page drawn without it');
	pg_assert_true(pg_checkout_terms_required('terms', 12, array('terms_drawn' => 'x')), 'a malformed record: required');
}

// submit_order.php asks the rule, never the posted fields, and every
// checkout renderer records what it drew.
function test_checkout_terms_wiring()
{
	$submit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	pg_assert_true(strpos($submit, "pg_checkout_terms_required(\$terms_page_name, \$page_id, \$_SESSION['ecommerce'] ?? null)") !== false, 'submit_order.php asks the rule');
	pg_assert_false(strpos($submit, 'if ($terms_page_name) {') !== false, 'no bare terms page check left');

	$content = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_same(2, substr_count($content, 'pg_checkout_terms_note('), 'classic express order and order preview');

	$widget = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_preview.php');
	pg_assert_true(strpos($widget, 'pg_checkout_terms_note($page_id, $rendered)') !== false, 'the designer order preview widget');
}

// The part of a tree that holds both the terms box and the purchase button.
function checkout_terms_drawn_test_part(array $node)
{
	foreach ((array) ($node['children'] ?? array()) as $child) {
		if (is_array($child) && _eo_tree_asks_opt_in($child, 'agree_terms') && (strpos((string) json_encode($child), 'eo_submit_purchase') !== false)) {
			return checkout_terms_drawn_test_part($child);
		}
	}
	return $node;
}

// The summary card of the designer's starter express order (the country list
// elsewhere in the tree reads the database) as a buyer's draw has it: fields
// named, then the terms row left out unless it is drawn.
function checkout_terms_drawn_test_draw($documents_on, $terms_page_name)
{
	$tree = checkout_terms_drawn_test_part(_eo_default_designer_tree());
	$draws = pg_eo_draws_terms_row($documents_on, $terms_page_name);
	_eo_apply_visibility_bindings($tree, array('has_legal_documents' => $documents_on, 'has_terms' => $draws));
	_eo_apply_field_bindings($tree, new pg_liveform_snapshot(array()), 0);
	_eo_apply_action_bindings($tree);
	if (!$draws) {
		pg_eo_leave_out_terms_row($tree);
	}
	return (string) _render_tree_node($tree, 0, 0);
}

// Legal documents on: the two documents are the terms, no third box.
function test_checkout_terms_row_left_out_beside_the_legal_documents()
{
	$html = checkout_terms_drawn_test_draw(true, '');
	pg_assert_false(pg_checkout_terms_drawn($html), 'no box');
	pg_assert_false(strpos($html, 'pg-eo-terms mb-2'), 'no empty row');
	pg_assert_false(strpos($html, 'for="agree_terms"'), 'no label');
	pg_assert_false(strpos($html, 'data-bs-target="#pg-eo-terms-modal"'), 'no link to the starter text');
	pg_assert_contains('name="legal_preinfo"', $html, 'the pre-information form');
	pg_assert_contains('name="legal_contract"', $html, 'the distance sales contract');
	pg_assert_contains('name="opt_in"', $html, 'the box after the row stays');

	$_SESSION['ecommerce'] = array();
	pg_checkout_terms_note(12, $html);
	pg_assert_same(false, $_SESSION['ecommerce']['terms_drawn'][12] ?? null, 'the draw is kept as one without the box');
	unset($_SESSION['ecommerce']);
}

// Off, or on with a Terms Page: the row is drawn, and asked for by its page.
function test_checkout_terms_row_drawn_without_documents_or_with_a_terms_page()
{
	foreach (array(array(false, ''), array(false, 'terms'), array(true, 'terms')) as $case) {
		$name = ($case[0] ? 'on' : 'off') . ', "' . $case[1] . '"';
		$html = checkout_terms_drawn_test_draw($case[0], $case[1]);
		pg_assert_true(pg_checkout_terms_drawn($html), $name . ': the box');
		pg_assert_contains('data-bs-target="#pg-eo-terms-modal"', $html, $name . ': its link');

		$_SESSION['ecommerce'] = array();
		pg_checkout_terms_note(12, $html);
		pg_assert_same($case[1] !== '', pg_checkout_terms_required($case[1], 12, $_SESSION['ecommerce']), $name . ': asked with a Terms Page');
		unset($_SESSION['ecommerce']);
	}
}

// A row the shop built itself: a label around the box goes whole, whatever
// is beside it stays.
function test_checkout_terms_row_left_out_of_a_row_the_shop_built()
{
	$sem = function ($tag, array $children, array $props = array()) {
		return array('type' => 'semantic', 'props' => array('tag' => $tag) + $props, 'children' => $children);
	};
	$box = function ($name) use ($sem) {
		return $sem('input', array(), array('_attrs' => array(array('name' => 'type', 'value' => 'checkbox'), array('name' => 'name', 'value' => $name))));
	};
	$tree = $sem('div', array(
		$sem('label', array($box('agree_terms'), $sem('span', array(), array('text' => 'Our terms')))),
		$sem('label', array($box('opt_in'), $sem('span', array(), array('text' => 'Newsletter')))),
	));
	pg_eo_leave_out_terms_row($tree);
	$html = (string) _render_tree_node($tree, 0, 0);
	pg_assert_false(strpos($html, 'Our terms'), 'the words of the row');
	pg_assert_false(pg_checkout_terms_drawn($html), 'the box');
	pg_assert_contains('Newsletter', $html, 'the other row');
	pg_assert_contains('name="opt_in"', $html, 'the other box');
}

// The renderer decides by the page's Terms Page, as submit_order.php reads it.
function test_checkout_terms_row_renderer_uses_the_rule()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	pg_assert_contains("pg_order_checkout_page_sql('express_order')", $src, 'the Terms Page query of submit_order.php');
	pg_assert_contains("\$_eo_draws_terms ? _eo_render_terms_section(\$_eo_lf) : ''", $src, 'the section');
	pg_assert_contains("'has_terms'          => \$_eo_draws_terms", $src, 'the flag');
	pg_assert_contains('if (!$_eo_draws_terms) pg_eo_leave_out_terms_row($tree_decoded_for_eo);', $src, 'the row');
}
