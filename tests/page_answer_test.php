<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page a request names by its number
 * (includes/fn/page_answer.php): it is named only to somebody who may open
 * it, and everything else is one answer. And for the head of a page whose
 * address names a product or product group that is gone or not on sale: it
 * says nothing of the item.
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

function _page_answer_run($who)
{
	static $results = array();

	if (!isset($results[$who])) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/page_answer_run.php') . ' ' . escapeshellarg($who) . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$results[$who] = json_decode((string) ($parts[1] ?? ''), true);

		if (!is_array($results[$who]) || ($parts[0] !== '')) {
			throw new Exception('page_answer_run.php printed: ' . substr($output, 0, 2000));
		}
	}

	return $results[$who];
}

// The product's PHP files that call $name, path => source.
function _page_answer_files_calling($name)
{
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', $file->getPathname());

		if (($file->getExtension() === 'php') && (strpos($path, '/data/') === false) && (strpos($source = (string) file_get_contents($path), $name) !== false)) {
			$found[substr($path, strlen(PG_FUNCTIONS_DIR) + 1)] = $source;
		}
	}

	return $found;
}

function _page_answer_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

// The numbers a visitor gets a page's name for.
function _page_answer_named($who)
{
	return array_filter(_page_answer_run($who)['pages'], 'is_string');
}

function test_page_answer_names_a_page_to_whoever_may_open_it()
{
	pg_assert_same(array('11' => 'shop-1'), _page_answer_named('guest'), 'signed out: the public page');
	pg_assert_same(array('11' => 'shop-1', '15' => 'shop-5'), _page_answer_named('chosen-guest'), 'browsing as a guest: the guest folder too');
	pg_assert_same(array('11' => 'shop-1', '12' => 'shop-2', '15' => 'shop-5'), _page_answer_named('member'), 'signed in');
	pg_assert_same(array('11' => 'shop-1', '12' => 'shop-2', '13' => 'shop-3', '14' => 'shop-4', '15' => 'shop-5'), _page_answer_named('member-in'), 'signed in, with access to the private folder and a membership');
}

// Sent to the page itself, a visitor is asked to sign up there: such a folder
// opens to anybody, a private or membership one does not.
function test_page_answer_sends_on_to_a_page_one_may_sign_up_for()
{
	pg_assert_same(array('11' => 'shop-1', '12' => 'shop-2', '15' => 'shop-5'), array_filter(_page_answer_run('guest')['sent on'], 'is_string'));
}

function test_page_answer_a_designed_page_with_the_form_counts()
{
	pg_assert_same(array('apply', null, null), _page_answer_run('guest')['designed']);
}

function test_page_answer_staff_open_every_page_of_the_type()
{
	pg_assert_same(array('11' => 'shop-1', '12' => 'shop-2', '13' => 'shop-3', '14' => 'shop-4', '15' => 'shop-5', '16' => 'shop-6', '100' => 'shop-90', '101' => 'shop-91'), _page_answer_named('manager'), 'archived and binned pages included, a page of another type not');
}

function test_page_answer_scripts_ask_and_have_one_refusal()
{
	foreach (array('browse_catalog_menu.php' => "'catalog', true)", 'email_a_friend.php' => "'email a friend')") as $file => $type) {
		$source = _page_answer_source($file);

		pg_assert_same(1, preg_match("/pg_page_for_visitor\([^;]*'current_page_id'[^;]*" . preg_quote($type, '/') . ";\n\nif \(\\\$page === null\) \{\n(?:    log_activity\([^\n]*\n)?    pg_page_not_found\(\);/", $source), $file . ' asks, and refuses in one way');
		pg_assert_false(strpos($source, 'get_page_name('), $file . ' names no page of its own');
	}

	pg_assert_contains("(enabled = '1')", _page_answer_source('browse_catalog_menu.php'), 'a switched off group is not named');
}

function test_page_answer_cart_asks_before_it_reads_the_cart()
{
	$source = _page_answer_source('shopping_cart.php');
	$ask = strpos($source, "\$cart_page = pg_page_for_visitor(\$_POST['page_id'] ?? '', 'shopping cart', true);\n\nif (\$cart_page === null) {\n    pg_page_not_found();");

	pg_assert_true($ask !== false);
	pg_assert_true($ask < strpos($source, "\ninitialize_order();"));
	pg_assert_false(strpos($source, "get_page_name(\$_POST['page_id']"), 'the way back is the page that was asked for');
}

function test_page_answer_affiliate_form_comes_back_to_an_open_page_only()
{
	$source = _page_answer_source('affiliate_sign_up_form.php');

	pg_assert_same(2, substr_count($source, "pg_page_for_visitor(\$_POST['current_page_id'] ?? '', 'affiliate sign up form', true)"), 'signed out and signed in');
	pg_assert_false(strpos($source, 'get_page_name($'), 'no page is named by its number alone');
}

function test_page_answer_form_payment_discard_asks()
{
	$source = _page_answer_source('includes/fn/form_payment_step.php');
	$start = strpos($source, 'function pg_form_payment_retry(');
	$retry = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains("pg_page_for_visitor(\$page_id, 'custom form', true)", $retry);
	pg_assert_contains('pg_page_not_found();', $retry);
	pg_assert_false(strpos($retry, 'get_page_name('), 'no page is named by its number alone');
}

function test_page_answer_not_found_is_a_404()
{
	$body = _page_answer_source('includes/fn/page_answer.php');

	pg_assert_same(1, substr_count($body, 'output_error('), 'one answer');
	pg_assert_contains("output_error(lang('Sorry, the page could not be found.'), 404);", $body);
}

function test_page_answer_the_page_asks_the_same_reader()
{
	pg_assert_contains('if (pg_page_put_away($folder_id, $folder_archived))', _page_answer_source('get_page.php'));
}

// A System region that names another page: the folders whose pages it draws.
function test_region_right_is_the_named_pages_own()
{
	foreach (array(
		'guest'        => array(1, 6),
		'chosen-guest' => array(1, 5, 6),
		'member'       => array(1, 2, 5, 6),
		'member-in'    => array(1, 2, 3, 4, 5, 6),
		'manager'      => array(1, 2, 3, 4, 5, 6, 90, 91),
	) as $who => $folders) {
		$run = _page_answer_run($who);

		pg_assert_same($folders, array_keys(array_filter($run['region'])), $who . ': registration 2, private 3, membership 4, guest 5, the bin 90 and a public folder in it 91');
		pg_assert_same($run['region'], $run['cart region'], $who . ': the cart of a named page is priced only when the region draws it');
		pg_assert_same(array(), array_diff_key($run['region sent'], array_filter($run['region sent'])), $who . ': an e-mail being sent draws its regions');
	}
}

function test_region_right_is_asked_before_the_named_page_runs()
{
	$source = _page_answer_source('get_page_content.php');
	$ask = strpos($source, "if (!pg_region_page_shown(\$system_region_properties['page_id'], \$system_region_properties['page_folder'], \$email && !empty(\$dynamic_properties['email_sent']))) {\n                    \$content = pg_system_region_fill(\$content, \$system_page_name, '');\n                    continue;");

	pg_assert_true($ask !== false, 'asked, and nothing is drawn for a refusal');
	pg_assert_same(1, substr_count($source, 'pg_region_page_shown('), 'in one place');
	pg_assert_true($ask > strpos($source, 'WHERE page_name = ?"'), 'of the page the region names');
	pg_assert_true($ask > strpos($source, "if (\$system_region_properties['page_id'] != \$page_id) {"), 'not of the page itself');
	pg_assert_true($ask < strpos($source, "\$edit_access = false;"), 'before the edit buttons');
	pg_assert_true($ask < strpos($source, "\$system_region_properties['system_region_header'];"), 'before its header');
}

// Every call that draws an e-mail to be sent says so itself, and no other one:
// the page's address, whatever is added to it, does not.
function test_region_right_every_sender_says_so()
{
	$senders = 0;

	foreach (_page_answer_files_calling('get_page_content(') as $path => $source) {
		preg_match_all('/get_page_content(\((?:[^()]++|(?1))*\))/', $source, $calls);

		foreach ($calls[1] as $call) {
			// A campaign's body is drawn for whoever makes it.
			$sends = ($path !== 'includes/fn/email_campaign_create.php') && preg_match("/('preview',\s*true|\\\$email = true)\s*[,)]/", $call) === 1;
			$senders += $sends ? 1 : 0;

			pg_assert_same($sends, strpos($call, "array('email_sent' => true") !== false, $path . ': ' . $call);
		}
	}

	pg_assert_true($senders >= 22, 'the senders are found');
	pg_assert_contains("return get_page_content(\$page_id, '', '', \$view_page_mode, \$email_mode, array() , \$toolbar, \$device_type);", _page_answer_source('get_page.php'));
}

function test_page_answer_catalog_menu_keeps_the_language()
{
	pg_assert_contains("(pg_tr_active() ? '<input type=\"hidden\" name=\"pg_lang\" value=\"' . h(pg_tr_language()) . '\" />' : '')", _page_answer_source('get_catalog.php'));
}

function test_item_gone_classic_addresses()
{
	$run = _page_answer_run('guest');

	pg_assert_same(array('chairs' => false, 'old-chairs' => true, 'empty-set' => true, 'set' => false, 'lamp' => true, 'old-lamp' => true, 'nothing' => true), $run['gone']['catalog'], 'the shop page lists groups');
	pg_assert_same(array('chairs' => false, 'old-chairs' => true, 'empty-set' => true, 'set' => false, 'lamp' => false, 'old-lamp' => true, 'nothing' => true), $run['gone']['catalog detail'], 'the product page');
	pg_assert_same(array(false), array_values(array_unique($run['gone']['standard'])), 'a designed page says it itself');
	pg_assert_same(array(false, true), $run['bare'], 'without an address the shop page is a page, the product page has no product');
	pg_assert_same(array(false, false), $run['root'], 'the home page');
	pg_assert_false($run['panel'], 'the panel preview of a product page');
	pg_assert_false($run['search'], 'search results are not the group');
	pg_assert_false($run['shop off'], 'the shop switched off has its own rule');
	pg_assert_false($run['seo'], 'the SEO pass draws no address');
}

function test_item_gone_the_drawn_page_asks_the_same()
{
	pg_assert_same(2, substr_count(_page_answer_source('get_catalog.php'), '$refusal = pg_catalog_group_refusal($row, $current_product_group_id, isset($product_group_address_name));'), 'both layouts of the shop page');
	pg_assert_contains('$refusal = pg_catalog_item_refusal($item);', _page_answer_source('get_catalog_detail.php'), 'the product page');
}

function test_item_gone_head_decided_before_the_address()
{
	$content = _page_answer_source('get_page_content.php');
	$gone = strpos($content, '$pg_item_gone = $pg_catalog_gone || (!$email && function_exists(\'pg_sw_item_missing\') && pg_sw_item_missing());');

	pg_assert_true($gone !== false, 'classic and designed pages');
	pg_assert_true($gone < strpos($content, '$canonical_url = URL_SCHEME'), 'before the address is built');
	pg_assert_contains("            && !\$pg_item_gone\n            && (isset(\$_GET['page']) && (mb_strpos(\$_GET['page'], '/') !== FALSE))\n        ) {\n            // get address name", $content, 'the canonical, og:url and the share buttons');
}

function test_item_gone_head_has_no_title_picture_or_description()
{
	$content = _page_answer_source('get_page_content.php');

	pg_assert_contains("!pg_shop_off_page_feed(\$page_type) && !\$pg_item_gone) {\n        // if there is a forward", $content, 'title, description and picture');
	pg_assert_contains("(\$page_type == 'catalog detail') && !pg_shop_off_page_feed(\$page_type) && !\$pg_item_gone) {\n            \$og_item", $content, 'og:type');
}

function test_item_gone_head_has_no_canonical_and_is_not_indexed()
{
	$content = _page_answer_source('get_page_content.php');

	pg_assert_contains('$pg_item_missing = $pg_catalog_gone || (function_exists', $content);
	pg_assert_contains('$pg_head_closed = $pg_item_missing || $pg_sw_form_item_staff;', $content);
	pg_assert_contains("(\$pg_head_closed ? '' : '        <link rel=\"canonical\"", $content, 'the language links are built from it');
}

function test_item_gone_head_has_no_feed_or_structured_data()
{
	$content = _page_answer_source('get_page_content.php');

	pg_assert_contains("&& !(\$pg_catalog_gone && \$primary_system_region)\n            ) {\n                // Get RSS URL", $content, 'classic: feed, icon, Product and ItemList');
	pg_assert_contains('$_pg_sw_listing_widget = ($pg_item_gone || ', $content, 'designed list');
	pg_assert_contains('$_pg_sw_item_widget    = $pg_item_gone ? null : ', $content, 'designed product');
	pg_assert_contains('$_pg_sw_no_page_feed = (!$pg_item_gone && ', $content, 'the lists of the page');
	pg_assert_contains('if (!$pg_item_gone && (($_pg_sw_first_list_id > 0', $content, 'the lists of the page');
}

// A page with a product list and a product detail: each leaves an address it
// does not know to the other.
function test_item_gone_when_both_catalog_widgets_leave_it()
{
	pg_sw_catalog_left(false);
	pg_assert_false(pg_sw_catalog_left(), 'nothing left');
	pg_assert_false(pg_sw_catalog_left('catalog_listing'), 'the detail may show it');
	pg_assert_true(pg_sw_catalog_left('catalog_item_view'), 'neither does');
	pg_sw_catalog_left(false);
	pg_assert_false(pg_sw_catalog_left('catalog_item_view'), 'the list may open it');
	pg_sw_catalog_left(false);

	$content = _page_answer_source('get_page_content.php');
	pg_assert_contains("pg_sw_catalog_left()) {\n        pg_sw_item_missing(true);", $content);
}
