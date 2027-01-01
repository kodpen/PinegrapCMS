<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the way from a page only its buyers may open to the product that
 * opens it and back (includes/fn/order_access_sale.php), the note of a
 * refused page that leads a sign-in back (includes/fn/order_mail_button.php)
 * and what the Order View widget tells beside the lines
 * (includes/fn/widgets_order_told.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_sale.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_told.php');

function order_access_sale_test_product(array $own = array())
{
	return $own + array('name' => 'ACC-1', 'short_description' => 'Access', 'quantity' => '8', 'grant_private_access' => '1', 'private_folder' => '7',
		'private_days' => '0', 'shippable' => '0', 'gift_card' => '0', 'membership_renewal' => '0', 'minimum_quantity' => '0');
}

function order_access_sale_test_told(array $own = array())
{
	return $own + array('account_email' => '', 'account_url' => '', 'account_mine' => false, 'waiting' => '', 'no_renewal' => '', 'members' => array(), 'bookings' => array(), 'return_url' => '');
}

// One is enough only where access without an end is all a piece gives.
function test_order_access_one_is_enough()
{
	pg_assert_true(pg_order_access_one_is_enough(order_access_sale_test_product()), 'access without an end');
	pg_assert_true(pg_order_access_one_is_enough(order_access_sale_test_product(array('membership_renewal' => null))), 'no membership column value');

	foreach (array(
		'30 days' => array('private_days' => '30'),
		'a printed book' => array('shippable' => '1'),
		'a gift card' => array('gift_card' => '1'),
		'membership days beside it' => array('membership_renewal' => '365'),
		'a minimum of its own' => array('minimum_quantity' => '5'),
		'only a start page' => array('private_folder' => '0'),
		'no access' => array('grant_private_access' => '0'),
	) as $what => $own) {
		pg_assert_false(pg_order_access_one_is_enough(order_access_sale_test_product($own)), $what);
	}
}

// The quantity's check asks the same rule and says why.
function test_order_access_one_is_enough_is_wired()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$check = substr($source, (int) strpos($source, 'function check_quantity('), 6000);

	pg_assert_contains('pg_order_access_one_is_enough_sql()', $check);
	pg_assert_contains('$one_is_enough ? 1 : $order_item[\'maximum_quantity\']', $check);
	pg_assert_contains('pg_order_access_one_is_enough_html(', $check);

	foreach (array('grant_private_access', 'private_folder', 'private_days', 'shippable', 'gift_card', 'membership_renewal', 'minimum_quantity') as $column) {
		pg_assert_contains('products.' . $column, pg_order_access_one_is_enough_sql(), $column);
	}
}

function test_order_access_quantity_rows()
{
	$timed = array('private_days' => '30');

	pg_assert_same(array(array('name' => 'Access', 'quantity' => 8, 'days' => 30, 'kind' => 'access')), pg_order_access_quantity_rows(array(order_access_sale_test_product($timed))));
	pg_assert_same(array(), pg_order_access_quantity_rows(array(order_access_sale_test_product($timed + array('quantity' => '1')))), 'one piece says nothing');
	pg_assert_same(array(), pg_order_access_quantity_rows(array(order_access_sale_test_product())), 'no end');
	pg_assert_same(array('access', 'membership'), array_column(pg_order_access_quantity_rows(array(order_access_sale_test_product($timed + array('membership_renewal' => '365')))), 'kind'), 'both');
	pg_assert_same('ACC-1', pg_order_access_quantity_rows(array(order_access_sale_test_product($timed + array('short_description' => ''))))[0]['name'], 'its code without a name');

	pg_assert_same('', pg_order_access_quantity_html(array()));
	$html = pg_order_access_quantity_html(array(array('name' => 'A <b>', 'quantity' => 8, 'days' => 30, 'kind' => 'access')));
	pg_assert_contains('A &lt;b&gt;: 8 × 30', $html);
}

// The words name the way only when there is one.
function test_order_access_refusal_words()
{
	$sales = array(array('name' => 'Month <1>', 'price' => '9.00', 'url' => '/shop/month?a=1&b=2'), array('name' => 'Year', 'price' => '', 'url' => '/shop/year'));

	foreach (array(pg_order_access_refused_html($sales), pg_order_access_sign_in_html($sales), pg_order_access_came_for_html($sales)) as $html) {
		pg_assert_contains('<a class="pg-error-link" href="/shop/month?a=1&amp;b=2">Month &lt;1&gt; · 9.00</a>, <a class="pg-error-link" href="/shop/year">Year</a>', $html);
	}

	pg_assert_same('', pg_order_access_sales_html(array()));
	pg_assert_false(strpos(pg_order_access_refused_html(array()), '<a') !== false, 'no product, no link');
	pg_assert_false(strpos(pg_order_access_sign_in_html(array()), '<a') !== false, 'the sign-in page');
	pg_assert_same('Ended. <a class="pg-error-link" href="/o">x</a>', pg_order_access_ended_way('Ended. <a class="pg-error-link" href="/o">x</a>', 7), 'a way is there already');
}

// Only what the site itself refused leads a sign-in back, once.
function test_sign_in_return_needs_a_refusal()
{
	$kept = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array();

	pg_assert_same('', pg_order_sign_in_return('/story?r=1', '/account'), 'a send_to typed into a link');

	pg_sign_in_refused('/story?r=1', 7);
	pg_assert_same('/story?r=1', pg_order_sign_in_return('/story?r=1', '/account'), 'refused there');
	pg_assert_same('/account', pg_sign_in_refused_notes()['/story?r=1']['else'], 'the widget\'s page is kept');
	pg_assert_same('', pg_order_sign_in_return('/story?r=2', '/account'), 'another address');

	$_SESSION['software']['sign_in_refused']['/story?r=1']['used'] = true;
	pg_assert_same('', pg_order_sign_in_return('/story?r=1', '/account'), 'used once');

	pg_sign_in_refused('/story?r=1', 7);
	pg_assert_same('/story?r=1', pg_order_sign_in_return('/story?r=1'), 'refused again');

	// An order's address has no folder: its page decides again.
	pg_sign_in_refused('/order?order_id=12');
	pg_assert_same('/order?order_id=12', pg_sign_in_landing('/order?order_id=12', 5));
	pg_assert_false(isset(pg_sign_in_refused_notes()['/order?order_id=12']), 'used up');
	pg_assert_same('/shop', pg_sign_in_landing('/shop', 5), 'no note, as it came');
	pg_assert_same(array('x'), pg_sign_in_landing(array('x'), 5), 'a list is left to the check of the address');

	foreach (range(1, 9) as $n) {
		pg_sign_in_refused('/p' . $n, 7);
	}
	pg_assert_same(array('/p5', '/p6', '/p7', '/p8', '/p9'), array_keys(pg_sign_in_refused_notes()), 'the last five');

	$_SESSION = $kept;
}

// Every widget and every end of a sign-in ask the one rule.
function test_sign_in_return_is_wired()
{
	$widgets = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_same(2, substr_count($widgets, "pg_order_sign_in_return(_pg_member_query_path('send_to'), \$send_to)"), 'registration, membership');

	// The widget's own page is noted before a refused page takes its place.
	$login = substr($widgets, (int) strpos($widgets, 'function _render_system_widget_login_form('), 3500);
	pg_assert_contains('pg_order_sign_in_return($asked, $send_to)', $login, 'sign-in');
	pg_assert_true(strpos($login, 'pg_sign_in_site_page_note(') < strpos($login, 'pg_order_sign_in_return($asked'), 'the note first');

	$home = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
	pg_assert_true(strpos($home, 'pg_sign_in_landing(') < strpos($home, 'pg_sign_in_site_page_closed('), 'the landing, then the closed check');

	foreach (array('includes/fn/content.php', 'includes/fn/membership_activation.php', 'membership_entrance.php', 'includes/fn/email_confirmation.php') as $file) {
		pg_assert_contains('pg_sign_in_landing(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page.php');
	pg_assert_same(12, substr_count($page, 'pg_sign_in_refused_page($folder_id);'), 'ten sign-ins, two refusals');
	pg_assert_contains('pg_order_access_refused_html(pg_order_access_sales($folder_id), ', $page);
}

function test_order_view_told_block()
{
	pg_assert_same('', pg_order_view_told_html(order_access_sale_test_told(), '{}'), 'nothing to say');

	$told = order_access_sale_test_told(array('account_email' => 'a@example.test', 'account_url' => '/set?k=1&b=2', 'account_mine' => true, 'waiting' => 'It waits <now>', 'no_renewal' => 'No renewal', 'members' => array(5 => 'No: <strong>7</strong>', 6 => 'No: <strong>7</strong>'), 'return_url' => '/story?r=1'));
	$html = pg_order_view_told_html($told, '{}');

	foreach (array('href="/story?r=1"', 'It waits &lt;now&gt;', 'a@example.test', 'href="/set?k=1&amp;b=2"', 'No renewal') as $piece) {
		pg_assert_contains($piece, $html);
	}
	pg_assert_same(1, substr_count($html, 'No: <strong>7</strong>'), 'the membership once');

	// What the layout places itself is not said twice.
	pg_assert_false(strpos(pg_order_view_told_html($told, '{"text":"__new_account_email"}'), 'a@example.test'), 'the account');
	pg_assert_false(strpos(pg_order_view_told_html($told, '{"text":"^^__item_member_line^^"}'), 'No: '), 'the membership');
	pg_assert_false(strpos(pg_order_view_told_html($told, '{"eo_visible_if":"has_access_return"}'), '/story'), 'the way back');

	// Somebody else's copy names the account and carries no link.
	$other = pg_order_view_told_html(order_access_sale_test_told(array('account_email' => 'a@example.test')), '{}');
	pg_assert_contains('a@example.test', $other);
	pg_assert_false(strpos($other, '<a '), 'no link');
}

function test_order_view_told_flags_and_values()
{
	pg_assert_same(array(false), array_values(array_unique(pg_order_view_told_flags(order_access_sale_test_told()), SORT_REGULAR)), 'all off');

	$told = order_access_sale_test_told(array('account_email' => 'a&b@example.test', 'waiting' => 'x'));
	pg_assert_same(array('has_new_account', 'has_access_waiting'), array_keys(array_filter(pg_order_view_told_flags($told))));
	pg_assert_same('a&amp;b@example.test', pg_order_view_told_values($told)['__new_account_email'], 'escaped once');
	pg_assert_same(count(pg_order_view_told_flags($told)) + 1, count(pg_order_view_told_values($told)), 'a flag for each, and the words of the link to withdraw');
}
