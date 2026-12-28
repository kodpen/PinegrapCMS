<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for where the link to the online withdrawal stands: which orders'
 * pages have it, which mail carries the address that proves the order, the
 * footer of the shipped design templates, the line of a product without the
 * right, and that a shop with the function off shows and reads nothing. The
 * orders run over SQLite in tests/helpers/withdrawal_links_run.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_order_cancel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_sent.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_receipt_notes.php');

function _withdrawal_links_run($switch = 'on')
{
	static $results = array();

	if (!isset($results[$switch])) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/withdrawal_links_run.php') . ' ' . $switch . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}

		$results[$switch] = $result;
	}

	return $results[$switch];
}

function test_withdrawal_links_which_orders()
{
	$run = _withdrawal_links_run();
	$with = array_keys(array_filter($run['pages'], 'strlen'));

	pg_assert_same(array('open', 'mixed', 'business', 'two addresses'), $with,
		'not an order out of its period, cancelled, with only products without the right, of a marketplace, of the counter, withdrawn from whole, nor a cart');
	pg_assert_same('/pinegrap/withdraw.php?order=20', $run['pages']['open'], 'a page never carries the mark that proves the order');
	pg_assert_same(array('first' => true, 'again' => 0), $run['page queries'], 'one page asks twice and reads once');
	pg_assert_contains('<a href="/pinegrap/withdraw.php?order=20">Withdraw from contract here</a>', $run['classic'][0]);
	pg_assert_same('', $run['classic'][1]);
}

function test_withdrawal_links_which_mail_proves_the_order()
{
	$run = _withdrawal_links_run();

	pg_assert_same(array('billing' => 'signed', 'the address now' => 'signed', 'somebody else' => 'plain', 'nobody' => 'plain', 'copied' => 'plain', 'ended' => '', 'no key' => 'plain'), $run['mails']);
	pg_assert_same(array('screen' => '', 'store' => '', 'customer' => 'signed'), $run['receipt'], 'the receipt\'s page and the store\'s copy have no such address');
	pg_assert_same(array('shipped' => 'signed', 'delivered' => 'signed', 'copied' => 'plain', 'days later' => '', 'typed address' => '', 'another event' => '', 'a try' => ''), $run['flow']);
	pg_assert_same('Withdraw from contract here: https://shop.example.test/pinegrap/withdraw.php', $run['ending']['plain'], 'a profile with a BCC');
	pg_assert_same(true, $run['ending']['html']);
}

// While the function is on the customer's receipt goes to nobody else.
function test_withdrawal_links_receipt_is_sent_apart()
{
	$apart = pg_order_receipt_copies('zoe@example.com', array('office@example.test'), true);

	pg_assert_same(array(array(), array()), array_column($apart, 'bcc'), 'no copy beside the customer\'s');
	pg_assert_same(array('customer', 'store'), array_column($apart, 'audience'));

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	pg_assert_contains('$apart = $has_account || $one_answer || pg_withdrawal_online_on();', $source);
	pg_assert_contains('pg_order_receipt_copies($customer_email, $bcc_email_addresses, $apart)', $source);
}

// The address that proves the order is asked for by the mails alone, so no
// page kept for others can hold it.
function test_withdrawal_links_signed_address_is_for_mails()
{
	$callers = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (($file->getExtension() === 'php') && (strpos((string) file_get_contents($file->getPathname()), 'pg_withdrawal_signed_url(') !== false)) {
			$callers[] = $file->getFilename();
		}
	}

	sort($callers);
	pg_assert_same(array('withdrawal_links.php', 'withdrawal_online.php'), $callers);
}

function test_withdrawal_links_mail_bodies()
{
	pg_assert_same("Your own words\n\nWithdraw from contract here: https://a.test/w", pg_mail_body_ended("Your own words\n", 'plain_text', pg_withdrawal_mail_line('https://a.test/w', 'plain_text')));
	$html = pg_mail_body_ended('<body><p>Own page</p><div class="software_email_footer">f</div></body>', 'html', pg_withdrawal_mail_line('https://a.test/w?a=1&b=2', 'html'));
	pg_assert_true(preg_match('#Own page</p><p [^>]*><a href="https://a\.test/w\?a=1&amp;b=2">Withdraw from contract here</a></p><div class="software_email_footer"#', $html) === 1, 'before the footer');
	pg_assert_same('as it was', pg_mail_body_ended('as it was', 'html', pg_withdrawal_mail_line('', 'html')), 'no address, no change');

	$notes = array('members' => array(), 'withdrawal_url' => 'https://a.test/w');
	pg_assert_same(array('withdrawal' => '<p><a href="https://a.test/w">Withdraw from contract here</a></p>'), pg_order_receipt_layout_messages($notes, null), 'a layout file of its own prints the messages');
	pg_assert_same(array(), pg_order_receipt_layout_messages(array('withdrawal_url' => '') + $notes, null));

	foreach (array('/get_order_receipt.php' => "'html'", '/get_order_receipt_in_plain_text.php' => "'plain_text'") as $file => $format) {
		pg_assert_contains("pg_withdrawal_mail_line(\$receipt_notes['withdrawal_url'], " . $format . ')', pg_test_read_source(PG_FUNCTIONS_DIR . $file));
	}
}

function test_withdrawal_links_words_beside_them()
{
	$closed = array('can' => false, 'reason' => 'shipped', 'line' => '', 'url' => '', 'unread' => false);

	pg_assert_contains('shipped. <a class="alert-link text-reset text-decoration-underline" href="/w?a=1&amp;b=2">Withdraw from contract here</a>', pg_customer_order_cancel_block($closed, '/w?a=1&b=2'));
	pg_assert_same(pg_customer_order_cancel_block($closed), pg_customer_order_cancel_block($closed, ''), 'off: the sentence as before');
	pg_assert_false(strpos(pg_customer_order_cancel_block($closed), '<a'));
	pg_assert_same('', pg_customer_order_cancel_block(array('can' => true, 'reason' => '') + $closed, '/w'), 'an order that may be cancelled has no such sentence');

	pg_assert_same('Already withdrawn', pg_return_none_text(array('sent' => 1, 'held' => 1, 'withdrawn' => true)));
	pg_assert_same('Already in a return', pg_return_none_text(array('sent' => 1, 'held' => 1, 'withdrawn' => false)));
	pg_assert_same('Not sent yet', pg_return_none_text(array('sent' => 0, 'held' => 1, 'withdrawn' => true)));
}

function test_withdrawal_links_products_without_the_right()
{
	$run = _withdrawal_links_run();

	pg_assert_same(array('noted' => 50, 'queries' => 2), $run['cart'], 'a cart of 100 lines: its products, then their marks');
	pg_assert_contains('No right of withdrawal', $run['products']['marked']);
	pg_assert_same(array('', '', '', ''), array_values(array_slice($run['products'], 1, 4)));
	pg_assert_contains('No right of withdrawal', $run['products']['donation'], 'no purchase');
}

function test_withdrawal_links_off_shows_and_reads_nothing()
{
	$run = _withdrawal_links_run('off');

	pg_assert_same(array(), array_filter($run['pages'], 'strlen'));
	pg_assert_same(false, $run['page queries']['first'], 'no query for a page');
	pg_assert_same(array(), array_filter($run['mails'] + $run['receipt'] + $run['flow'], 'strlen'));
	pg_assert_same('', $run['ending']['plain']);
	pg_assert_same(array('noted' => 0, 'queries' => 0), $run['cart']);
	pg_assert_same(array(0, array()), array($run['queries'], array_filter($run['products'], 'strlen')));
}

// A shop that closed still owes its buyers the way out: the links stand as the
// page does, until no order is left that may be withdrawn from.
function test_withdrawal_links_commerce_off_says_what_the_page_does()
{
	$closed = _withdrawal_links_run('closed');
	$open = _withdrawal_links_run();

	foreach (array('pages', 'mails', 'receipt', 'flow', 'ending') as $part) {
		pg_assert_same($open[$part], $closed[$part], $part);
	}

	pg_assert_same(array(false, ''), $closed['nothing open']);
	pg_assert_same(array(true, ''), $open['nothing open']);
}

// The nodes under $node that link to the page.
function _withdrawal_links_in($node, $footer = false, $condition = '')
{
	$props = $node['props'] ?? array();
	$footer = $footer || (($props['tag'] ?? '') === 'footer');
	$condition = (($props['_bindings']['show_if'] ?? '') === '__shop_withdrawal_online') ? (string) ($props['_bindParams']['show_if']['op'] ?? '') : $condition;
	$out = (strpos((string) ($props['href'] ?? ''), '/withdraw.php') !== false) ? array(array($footer, $condition, (string) $props['text'])) : array();

	foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
		$out = array_merge($out, _withdrawal_links_in($child, $footer, $condition));
	}

	return $out;
}

function test_withdrawal_links_every_template_footer()
{
	$without = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$tpl = _pg_tpl_include($file);

		if (!is_array($tpl) || empty($tpl['pages'])) {
			continue;
		}

		$tpl = pg_withdrawal_template_footer($tpl);
		$links = array();

		foreach ($tpl['shared'] ?? array() as $shared) {
			$links = array_merge($links, _withdrawal_links_in($shared['tree']));
		}

		if ($links === array()) {
			$without[] = basename($file, '.php');
			continue;
		}

		pg_assert_same(array(array(true, 'not_empty', 'Withdraw from contract here')), $links, basename($file) . ': once, in the footer, while the function is on');
		unset($tpl);
		gc_collect_cycles();
	}

	pg_assert_same(array('pinegrap-playground'), $without, 'its footer has no link to a page, and it sells nothing');
	pg_assert_contains('pg_withdrawal_template_footer($tpl)', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer.php'));
}

function test_withdrawal_links_footer_place()
{
	$link = function ($text, $href) { return array('type' => 'link', 'props' => array('text' => $text, 'href' => $href, 'cssClass' => 'quiet', '_bindings' => array('text' => 'x')), 'children' => array()); };
	$li = function ($child, $props = array()) { return array('type' => 'semantic', 'props' => array('tag' => 'li', 'cssClass' => 'mb-2') + $props, 'children' => array($child)); };
	$tree = function ($items) { return array('type' => 'root', 'props' => array(), 'children' => array(array('type' => 'semantic', 'props' => array('tag' => 'footer'), 'children' => array(array('type' => 'semantic', 'props' => array('tag' => 'ul'), 'children' => $items))))); };
	$done = pg_withdrawal_template_footer(array('shared' => array('footer' => array('tree' => $tree(array($li($link('Track', '/pinegrap/track_shipment.php')), $li($link('My Account', '{{page:my_account}}'), array('_bindings' => array('show_if' => '__visit_signed_in')))))))));
	$items = $done['shared']['footer']['tree']['children'][0]['children'][0]['children'];

	pg_assert_same(array('Track', 'Withdraw from contract here', 'My Account'), array_map(function ($item) { return $item['children'][0]['props']['text']; }, $items));
	pg_assert_same(array('tag' => 'li', 'cssClass' => 'mb-2'), array_intersect_key($items[1]['props'], array('tag' => 1, 'cssClass' => 1)));
	pg_assert_same(array('show_if' => '__shop_withdrawal_online'), $items[1]['props']['_bindings']);
	pg_assert_same('quiet', $items[1]['children'][0]['props']['cssClass']);
	pg_assert_false(isset($items[1]['children'][0]['props']['_bindings']), 'a binding of the neighbour is not copied');

	$signed_in = $tree(array($li($link('My Account', '{{page:my_account}}'), array('_bindings' => array('show_if' => '__visit_signed_in')))));
	$done = pg_withdrawal_template_footer(array('shared' => array('footer' => array('tree' => $signed_in))));
	pg_assert_same(array('show_if' => '__shop_withdrawal_online'), $done['shared']['footer']['tree']['children'][0]['children'][0]['children'][1]['props']['_bindings'], 'shown to a signed-out visitor too');

	$header = $tree(array($li($link('My Account', '{{page:my_account}}'))));
	$header['children'][0]['props']['tag'] = 'header';
	pg_assert_same($header, pg_withdrawal_template_footer(array('shared' => array('h' => array('tree' => $header))))['shared']['h']['tree'], 'nothing outside a footer');
}
