<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a visitor of a page in another language reads and where a
 * page sends them: a name from the database joined into one of the
 * software's sentences is the translated one (pg_tr_data_text()), as the
 * page's last pass finds only a text that stands alone.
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
require_once(__DIR__ . '/helpers/php_run.php');

foreach (array('product_form_pieces', 'bundle_piece_limit', 'customer_quantity_limit', 'cart_product_changes', 'order_access_sale', 'shipping_forced_methods', 'pasted_order_list') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

/**
 * What named functions answer where every text of the database has a
 * translation: "Mug" is read as "de:Mug", a second pass leaves it.
 *
 * @param string[] $functions the product's functions to run as they are
 * @param string   $script    sets $out
 * @return array
 */
function second_language_visitor_run(array $functions, $script)
{
	$code = 'function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, "UTF-8"); }
function lang($text) { return is_array($text) ? preg_replace_callback("/\\{var:(\\d+)\\}/", function ($m) use ($text) { $vars = (array) $text["vars"]; return $vars[$m[1] - 1]; }, $text["string"]) : $text; }
function pg_tr_data_text($text) { return (((string) $text === "") || (strpos($text, "de:") === 0)) ? $text : "de:" . $text; }
function pg_tr_label($text) { return pg_tr_data_text($text); }
function pg_format_number($number) { return (string) $number; }
';

	foreach (array_merge(array('pg_product_store_name', 'pg_product_pair_name'), $functions) as $function) {
		$code .= pg_test_function_source($function) . "\n";
	}

	// The modules stand in the script already.
	$code = preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR .*$/m', '', $code);

	return pg_test_php_run($code . '$out = array();' . "\n" . $script . "\n" . 'echo json_encode($out);');
}

/**
 * The lines of a product file that hold a text.
 *
 * @param string $file   under pinegrap/
 * @param string $needle
 * @return string[]
 */
function second_language_visitor_lines($file, $needle)
{
	return array_values(array_filter(pg_test_read_source_lines(PG_FUNCTIONS_DIR . '/' . $file), function ($line) use ($needle) {
		return strpos($line, $needle) !== false;
	}));
}

function test_second_language_visitor_a_refusal_names_the_product_in_the_language()
{
	foreach (array('add_to_cart.php', 'cart_action.php', 'catalog_detail.php', 'express_order.php', 'order_form.php', 'shopping_cart.php', 'includes/fn/pasted_order_site.php') as $file) {
		$lines = second_language_visitor_lines($file, "'Sorry, {var:1} is not currently available.'");
		pg_assert_true(count($lines) > 0, $file . ' refuses a product');

		foreach ($lines as $line) {
			pg_assert_contains('pg_tr_data_text(', $line, $file);
		}
	}

	$run = second_language_visitor_run(array('pg_product_form_line_quantity_error', 'pg_bundle_piece_error', 'pg_customer_quantity_left'), '
function pg_product_form_pieces() { return "9"; }
function pg_bundle_piece_most() { return 2; }
$out["pieces"] = pg_product_form_line_quantity_error(array("name" => "MUG-1", "short_description" => "Mug"));
$out["set"] = pg_bundle_piece_error(array("name" => "SET-1", "short_description" => ""), array("name" => "MUG-1", "short_description" => "Mug"));
$out["customer"] = pg_customer_quantity_left(array("maximum_quantity" => 3, "maximum_quantity_scope" => 1, "name" => "Mug"), 0, false)["sentence"];');

	pg_assert_same('de:Mug:', substr($run['pieces'] ?? json_encode($run), 0, 7));
	pg_assert_contains('de:SET-1: each piece of de:Mug in it', $run['set']);
	pg_assert_contains('At most 3 of de:Mug for one customer', $run['customer']);
}

function test_second_language_visitor_a_cart_notice_names_the_product_in_the_language()
{
	$run = second_language_visitor_run(array('pg_required_product_notice', 'pg_required_product_error', 'pg_cart_gone_line_notices', 'pg_cart_unshipped_line_notices', 'pg_cart_price_change_sentences', 'pg_order_access_quantity_text', 'pg_order_access_quantity_html'), '
function pg_base_move_sale_held() { return false; }
function pg_cart_ended_notices() { return array(); }
function pg_line_quantity_refusal_take() { return ""; }
function pg_order_display_begin() { return null; }
function pg_order_display_end() {}
function prepare_price_for_output($price) { return (string) $price; }
$mug = array("name" => "MUG-1", "short_description" => "Mug");
$out["required"] = pg_required_product_notice($mug, array("name" => "LID-1", "short_description" => ""));
$out["error"] = pg_required_product_error("Mug");
$_SESSION["ecommerce"] = array("gone_lines" => array(5 => array("Mug" => true)), "unshipped_lines" => array(5 => array("Mug" => true)));
$out["gone"] = implode("", pg_cart_gone_line_notices(5));
$out["unshipped"] = implode("", pg_cart_unshipped_line_notices(5));
$out["price"] = implode("", pg_cart_price_change_sentences(5, array(array("name" => "Mug", "from" => 1, "to" => 2))));
$out["access"] = pg_order_access_quantity_html(array(array("name" => "Mug", "quantity" => 2, "days" => 30, "kind" => "access")));');

	pg_assert_same('de:Mug requires de:LID-1, so de:LID-1 has been added to your order.', $run['required'] ?? json_encode($run));
	pg_assert_contains('Sorry, de:Mug cannot be ordered now', $run['error']);
	pg_assert_contains('We are sorry, de:Mug has been removed', $run['gone']);
	pg_assert_contains('We have updated your order: de:Mug is no longer shipped', $run['unshipped']);
	pg_assert_contains('The price of de:Mug has changed', $run['price']);
	pg_assert_contains('de:Mug: 2', $run['access']);

	// The checks that look a cart through name a line "SKU - Product Name":
	// the name in it is the translated one.
	foreach (array('includes/fn/ecommerce.php' => 3, 'includes/fn/order_checks.php' => 1) as $file => $count) {
		$lines = array_filter(second_language_visitor_lines($file, '$product_description .= '), function ($line) {
			return strpos($line, "['short_description']") !== false;
		});

		pg_assert_same($count, count($lines), $file);

		foreach ($lines as $line) {
			pg_assert_contains('pg_tr_data_text(', $line, $file);
		}
	}

	pg_assert_contains("pg_tr_data_text((string) \$row['short_description'])", pg_test_function_source('pg_bundle_check_inventory'), 'a bundle');
}

// A redirect made while a page is drawn: the member who opens /de/sign-in and
// the visitor a list, a gallery or the account widget sends to sign in stay in
// the language of the page.
function test_second_language_visitor_a_redirect_of_a_page_keeps_the_language()
{
	pg_assert_contains("pg_header_callback_add('pg_tr_redirect_hook');", pg_test_function_source('send_user_to_login_home'), 'signed in on a sign-in page');

	foreach (array('get_form_view_directory_screen_content.php' => 1, 'get_email_preferences.php' => 2, 'get_photo_gallery.php' => 2) as $file => $count) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$address = "PATH . SOFTWARE_DIRECTORY . '/(?:registration_entrance|email_preferences)\\.php\\?";

		$found = preg_match_all('~(?:HOSTNAME \. |go\(|\$back, )(?:pg_tr_script_url\()?' . $address . '~', $source);

		pg_assert_true($found >= $count, $file . ': the redirects are found (' . $found . ')');
		pg_assert_same($found, preg_match_all('~(?:HOSTNAME \. |go\(|\$back, )pg_tr_script_url\(' . $address . '~', $source), $file);
	}

	pg_assert_same(1, count(second_language_visitor_lines('includes/fn/widgets.php', '$login_url = _pg_sw_page_base() . encode_url_path($login_page_name);')), 'the sign-in page the account widget names');
}

// A pick list joins the product's name with its price and its out-of-stock
// words, so the page's own translation never meets either of them alone.
function test_second_language_visitor_a_pick_list_offers_the_product_in_the_language()
{
	$places = array(
		'get_catalog_detail.php'             => 2,
		'get_order_form.php'                 => 2,
		'get_express_order.php'              => 2,
		'get_shopping_cart.php'              => 2,
		'includes/fn/widgets_order_form.php' => 1,
		'includes/fn/widgets_cart.php'       => 1);

	foreach ($places as $file => $count) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same($count, preg_match_all("~(?:label|\\['description'\\]|text) = (?:\\(string\\) ?)?(?:h\\()?(?:pg_product_pair_name\\([^,]+, )?pg_tr_data_text\\([^\n]*short_description~", $source), $file . ': the name');
		pg_assert_same($count, preg_match_all('~= \(string\) ?pg_tr_data_text\((?:trim\(convert_html_to_text|\$oos\))~', $source), $file . ': the out-of-stock words');
	}
}

function test_second_language_visitor_a_missed_answer_names_its_field_in_the_language()
{
	foreach (array('shopping_cart.php' => 6, 'express_order.php' => 6) as $file => $count) {
		$lines = second_language_visitor_lines($file, "h(pg_tr_label(\$form_field['label']))");

		pg_assert_same($count, count($lines), $file);
		pg_assert_same(array(), second_language_visitor_lines($file, "h(\$form_field['label'])"), $file . ': none is left');
	}

	pg_assert_contains("h(pg_tr_label(\$field['label']))", implode('', second_language_visitor_lines('includes/fn/product_form_uploads.php', '{var:1} is required.')), 'a file');

	$run = second_language_visitor_run(array('pg_product_form_missing_told'), '
function pg_product_form_cart_missing() { return array(array("product" => "Mug", "label" => "Engraving", "name" => "a"), array("label" => "Color", "name" => "b")); }
function pg_sw_cart_url() { return ""; }
$out = pg_product_form_missing_told(5);');

	pg_assert_same(array('a' => 'de:Mug: de:Engraving is required.', 'b' => 'de:Color is required.'), $run, 'told where the order is placed');
}

// A name read aloud, or joined before a refusal, is in the language of the
// page as the row beside it is.
function test_second_language_visitor_a_box_is_named_in_the_language()
{
	$run = second_language_visitor_run(array('pg_sw_quantity_label', 'pg_sw_remove_label', 'pg_sw_amount_label', 'pg_of_refusal_named', 'pg_shipping_refused_names', 'pg_pasted_list_line_text'), '
$out["labels"] = array(pg_sw_quantity_label("Mug"), pg_sw_remove_label("Mug"), pg_sw_amount_label("Mug"), pg_sw_quantity_label());
$mug = array("product_id" => 1, "name" => "MUG-1", "short_description" => "Mug");
$out["row"] = pg_of_refusal_named($mug, "Refused.");
$out["address"] = pg_shipping_refused_names(array($mug), "DE", "", function () { return false; });
$out["pasted"] = pg_pasted_list_line_text(array("state" => "several", "ids" => array(1)), array(1 => $mug));');

	pg_assert_same(array('Quantity of de:Mug', 'Remove de:Mug from the cart', 'Amount: de:Mug', 'Quantity'), $run['labels'] ?? json_encode($run));
	pg_assert_same('de:Mug: Refused.', $run['row']);
	pg_assert_same(array('MUG-1 - de:Mug'), $run['address'], 'what cannot go to the address');
	pg_assert_contains('MUG-1 - de:Mug', $run['pasted']);

	foreach (array('includes/fn/widgets_lists_order.php', 'includes/fn/returns.php') as $file) {
		$lines = second_language_visitor_lines($file, "'How many to return: {var:1}'");
		pg_assert_same(1, count($lines), $file);
		pg_assert_contains('pg_tr_data_text(', $lines[0], $file);
	}

	// A remove link with words of its own is named by them and the product.
	$run = second_language_visitor_run(array('_eo_name_remove_link', '_eo_node_words', '_eo_hide_icons', '_user_attr_value'), '
$link = array("props" => array("text" => "Mug"));
_eo_name_remove_link($link);
$out["link"] = $link["props"]["_attrs"];');

	pg_assert_same(array(array('name' => 'aria-label', 'value' => 'de:Mug: ^^__item_label_name^^')), $run['link'] ?? json_encode($run));

	foreach (array('includes/fn/widgets_express_order.php', 'includes/fn/widgets_cart.php') as $file) {
		$lines = second_language_visitor_lines($file, "__item_label_name");
		$lines = array_values(array_filter($lines, function ($line) { return strpos($line, '=> h(') !== false; }));
		pg_assert_same(1, count($lines), $file);
		pg_assert_contains('=> h(pg_tr_data_text(', $lines[0], $file);
	}
}
