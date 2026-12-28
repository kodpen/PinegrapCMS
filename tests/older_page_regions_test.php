<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the parts of the older page types: the header's cart region
 * (includes/fn/cart_header_late.php), and the comments block of a product page
 * and the Add Comment form (get_page_content.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The source of $file from $from up to $to.
function older_page_regions_part($from, $to, $file = 'get_page_content.php')
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $file);
	$start = strpos($source, $from);
	$end = ($start === false) ? false : strpos($source, $to, $start);

	pg_assert_true($end !== false, 'found: ' . $from);

	return substr($source, (int) $start, (int) $end - (int) $start);
}

// A market's cart keeps its lines in the market's currency: €149.00 was
// printed as €3.99, converted from the base currency once more.
function test_older_page_cart_region_prints_in_the_cart_currency()
{
	$region = older_page_regions_part('function pg_cart_region_html()', "\n}\n", 'includes/fn/cart_header_late.php');
	$begin = strpos($region, '$display = pg_order_display_begin((int) $order_id);');
	$price = strpos($region, 'prepare_price_for_output(get_order_subtotal()');
	$end = strpos($region, 'pg_order_display_end($display);');

	pg_assert_true(($begin !== false) && ($price !== false) && ($end !== false), 'the display is set and put back');
	pg_assert_true(($begin < $price) && ($price < $end), 'around the subtotal');
}

// A product that is gone or switched off (404, 410) offered the review form,
// or asked the visitor to sign in for it.
function test_older_page_catalog_item_state()
{
	$sql = array();
	$rows = array();
	$fetch = function ($query) use (&$sql, &$rows) {
		$sql[] = $query;
		return $rows;
	};

	pg_assert_same('missing', pg_comment_catalog_item_state('', '', $fetch), 'an address that found nothing');
	pg_assert_same('missing', pg_comment_catalog_item_state('product_group', null, $fetch), 'no product group in the shop');
	pg_assert_same('', pg_comment_catalog_item_state('', '0', $fetch), 'the page opened without an item');
	pg_assert_same(array(), $sql, 'no query without an item');

	pg_assert_same('missing', pg_comment_catalog_item_state('product', '29', $fetch), 'a deleted product');
	$rows = array(array('enabled' => '0'));
	pg_assert_same('off', pg_comment_catalog_item_state('product', '29', $fetch), 'a product switched off');
	$rows = array(array('enabled' => '1'));
	pg_assert_same('', pg_comment_catalog_item_state('product_group', 7, $fetch), 'a product group on sale');
	pg_assert_same("SELECT enabled FROM product_groups WHERE id = '7'", end($sql), 'the group is read');
}

function test_older_page_gone_product_offers_no_review_form()
{
	$block = older_page_regions_part('$comments_item_state = pg_comment_catalog_item_state($item_type, $item_id);', '$liveform->remove_form();');

	pg_assert_contains("\$add_comment_shown = \$allow_new_comments && (\$comments_item_state === '');", $block, 'the form needs an item on sale');
	pg_assert_contains('if ($add_comment_shown) {', $block, 'the form');
	pg_assert_contains('if ($add_comment_shown && !$edit_access && pg_review_gate_applies(', $block, 'the invitation to sign in');
	pg_assert_same(1, substr_count($block, 'href="#software_add_comment"'), 'the link to the form is written once');
	pg_assert_contains("!= 0) && (\$comments_item_state === '')) {", $block, 'the watcher area');
	pg_assert_contains("if (\$comments_item_state === 'missing') {\n                    \$_comments_html = '';", $block, 'no thread at all without an item');
}

// A screen reader said "edit" only on the message box and the name field.
function test_older_page_comment_form_fields_have_names()
{
	$form = older_page_regions_part("'<form' . \$enctype . ' action=\"' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_comment.php\" method=\"post\" onsubmit=\"this.querySelector(\\'.add_comment_button\\').disabled = true; return true\" class=\"add_comment_form\"' . \$output_values_mark . '>", '</form>');

	pg_assert_true((bool) preg_match('/<label for="comment_message" style="[^"]+">\' \. \$add_comment_heading \. \'<\/label>/', $form), 'the message box');
	pg_assert_contains("'name'=>'message', 'id'=>'comment_message',", $form, 'the label finds the box');
	pg_assert_contains('$output_comment_name_label . \': \' . $output_comment_name_field', $form, 'the name field');

	$fields = older_page_regions_part('$output_comment_name_label = ', "\$output_rating_field = '';");
	pg_assert_contains('<label for="comment_name"', $fields, 'the name label');
	pg_assert_contains("strpos(\$output_comment_name_field, '<strong>') !== 0", $fields, 'a name that is only shown is no field');

	$rest = older_page_regions_part('// if file attachments are allowed for comments', "// If comment watching is enabled and the visitor is logged in,");
	pg_assert_contains('<label class="file_upload_label" for="comment_file"', $rest, 'the file field');
	// A theme may hide this label beside a file button of its own.
	pg_assert_false(strpos($rest, '<label class="file_upload_label" for="comment_file" style="display') !== false, 'the theme decides whether it shows');
	pg_assert_contains('<label for="publish"', $rest, 'the publish list');
}

// A design that loads no themes/base.css printed its menus, its buttons and
// the address of every link.
function test_older_page_print_stylesheet()
{
	$link = pg_design_print_link('');
	pg_assert_true((bool) preg_match('~^<link rel="stylesheet" id="pg-site-print" media="print" href="[^"]*/assets/css/site_print\.css\?v=[1-9][0-9]*">$~', $link), 'a classic style');
	pg_assert_same($link, pg_design_print_link(pg_design_theme_links('', 'olive')), 'a palette alone loads no base.css');
	pg_assert_same('', pg_design_print_link(pg_design_theme_links('modern-soft', '')), 'a look prints with base.css');

	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/site_print.css');
	$css = preg_replace('/\s+/', ' ', preg_replace('~/\*.*?\*/~s', '', $css));
	$hidden = substr($css, 0, (int) strpos($css, 'display: none !important'));

	foreach (array('.btn:not(.btn-check + .btn)', '.navbar-nav', '.navbar-toggler', '.software_menu', '.mobile-toggle', '.breadcrumb', 'footer form', '.social-list') as $part) {
		pg_assert_contains($part . ',', $hidden, $part);
	}

	pg_assert_contains('a[href]:after, abbr[title]:after { content: none; }', $css, 'no address after a link');

	$page = older_page_regions_part('// On paper a page is its content.', '// embed link to stylesheet');
	pg_assert_contains('if (!$email', $page, 'not in an e-mail');
	pg_assert_contains('$stylesheet = pg_design_print_link($pg_theme_links) . $stylesheet;', $page, 'ahead of the theme');
}

// The two lists of the older Calendar View markup were read as "combo box".
function test_older_page_calendar_lists_have_names()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');

	pg_assert_contains('<select name="calendar_id" class="software_select" aria-label="\' . h(lang(\'Calendar\')) . \'">', $source, 'the calendar list');
	pg_assert_contains('<select name="view" class="software_select" aria-label="\' . h(lang(\'View\')) . \'">', $source, 'the view list');
}

// The Comments widget of a designed product page asks the same question: a
// switched-off product keeps its comments and offers nothing to fill in.
function test_older_page_comments_widget_of_a_product_switched_off()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_comments.php');
	$from = strpos($source, '$allow_new = pg_comments_allow_new($page_id, $post_type');
	pg_assert_true($from !== false, 'the widget reads the switch');
	$part = substr($source, (int) $from, 4200);

	pg_assert_contains('$item_off = (pg_comment_catalog_item_state($post_type, $post_id, \'db_page_items\') !== \'\');', $part, 'asks for the item');
	pg_assert_contains('$takes_new = $allow_new && !$item_off;', $part, 'closed for an item that is off');
	pg_assert_contains('if (!$questions && $takes_new &&', $part, 'no review question for it');
	pg_assert_contains('$watching_on = ($settings[\'watcher_email_page_id\'] > 0) && !$item_off;', $part, 'nothing to watch');
	pg_assert_contains('\'allow_new\' => $takes_new,', $part, 'the flags follow it');
	pg_assert_contains('$allow_new ? \'disallow\' : \'allow\'', $source, 'the staff switch shows the stored setting');

	$flags = pg_comments_widget_thread_flags(array('allow_new' => false, 'require_login' => true, 'review_refusal' => '', 'count' => 2, 'review' => true));
	pg_assert_same(array(false, false, true, true), array($flags['can_comment'], $flags['must_sign_in'], $flags['has_comments'], $flags['comments_closed']), 'comments, no form, no invitation');
}
