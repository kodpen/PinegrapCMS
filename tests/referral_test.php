<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the referral programme's rules (includes/fn/referral.php): the
 * signed code, the checks a friend's order passes before the reward, the
 * month's room, the order's value after refunds, the take-back on a cancel
 * and on a refund, the card marker and where each rule is wired.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function referral_test_key()
{
	return 'test-key-0123456789abcdef';
}

// Facts of an order that passes every check; each test spoils one.
function referral_test_facts($changes = array())
{
	return array_merge(array(
		'on'          => true,
		'status'      => 'complete',
		'contact_id'  => 41,
		'affiliate'   => false,
		'referrer'    => array('user_id' => 7, 'contact_id' => 41, 'email' => 'Ayse.Kaya@example.com', 'affiliate_approved' => 0, 'orders' => 2),
		'buyer'       => array('user_id' => 9, 'contact_id' => 52, 'email' => 'friend@example.com'),
		'friend_orders' => 0,
		'value'       => 10000,
		'smallest'    => 5000,
		'month_count' => 1,
		'month_cap'   => 3,
	), $changes);
}

function test_referral_code_round_trip()
{
	$code = pg_referral_code_make(41, referral_test_key());

	pg_assert_true(pg_referral_code_shaped($code), 'a made code has the referral shape');
	pg_assert_same(41, pg_referral_code_contact($code, referral_test_key()), 'the code carries the contact');
	pg_assert_same(41, pg_referral_code_contact(strtolower($code), referral_test_key()), 'a lower-cased link still reads');
	pg_assert_same('', pg_referral_code_make(41, ''), 'no site key: no code');
	pg_assert_same('', pg_referral_code_make(0, referral_test_key()), 'no contact: no code');
	pg_assert_true(strlen($code) <= 19, 'short enough for a link');
}

function test_referral_code_refuses_a_forgery()
{
	$code = pg_referral_code_make(41, referral_test_key());
	$other = pg_referral_code_make(42, referral_test_key());

	pg_assert_same(0, pg_referral_code_contact($code, 'another-site-key'), 'another site\'s key');
	pg_assert_same(0, pg_referral_code_contact(substr($other, 0, strpos($other, '-')) . substr($code, strpos($code, '-')), referral_test_key()), 'one customer\'s signature on another\'s number');
	pg_assert_same(0, pg_referral_code_contact('ABCDE', referral_test_key()), 'an affiliate code');
	pg_assert_same(0, pg_referral_code_contact('', referral_test_key()), 'nothing');
	pg_assert_same(0, pg_referral_code_contact($code, ''), 'no site key');
}

function test_referral_kind_tells_the_two_programmes_apart()
{
	$code = pg_referral_code_make(41, referral_test_key());

	pg_assert_same('referral', pg_referral_commission_kind($code));
	pg_assert_same('affiliate', pg_referral_commission_kind('K7Q2M'));
	pg_assert_same('affiliate', pg_referral_commission_kind('Ayse'));
	pg_assert_same('affiliate', pg_referral_commission_kind(''));
	pg_assert_contains("REGEXP '" . PG_REFERRAL_CODE_PATTERN . "'", pg_referral_row_sql('commissions.affiliate_code', true), 'the SQL twin uses the same pattern');
	pg_assert_contains('NOT REGEXP', pg_referral_row_sql('commissions.affiliate_code', false), 'and its opposite');
}

function test_referral_check_passes_a_good_order()
{
	pg_assert_same('', pg_referral_check(referral_test_facts()));
}

function test_referral_check_refusals()
{
	pg_assert_same('off', pg_referral_check(referral_test_facts(array('on' => false))), 'the card off: nothing');
	pg_assert_same('code', pg_referral_check(referral_test_facts(array('contact_id' => 0))), 'not a signed referral code');
	pg_assert_same('affiliate', pg_referral_check(referral_test_facts(array('affiliate' => true))), 'an approved affiliate\'s code wins');
	pg_assert_same('referrer', pg_referral_check(referral_test_facts(array('referrer' => null))), 'the contact has no account');
	pg_assert_same('referrer', pg_referral_check(referral_test_facts(array('referrer' => array('user_id' => 7, 'contact_id' => 41, 'email' => 'a@example.com', 'affiliate_approved' => 1, 'orders' => 2)))), 'the referrer is an approved affiliate');
	pg_assert_same('referrer', pg_referral_check(referral_test_facts(array('referrer' => array('user_id' => 7, 'contact_id' => 41, 'email' => 'a@example.com', 'affiliate_approved' => 0, 'orders' => 0)))), 'the referrer has no order that counts');
	pg_assert_same('self', pg_referral_check(referral_test_facts(array('buyer' => array('user_id' => 7, 'contact_id' => 52, 'email' => 'x@example.com')))), 'the same account');
	pg_assert_same('self', pg_referral_check(referral_test_facts(array('buyer' => array('user_id' => 0, 'contact_id' => 41, 'email' => 'x@example.com')))), 'the same contact');
	pg_assert_same('self', pg_referral_check(referral_test_facts(array('buyer' => array('user_id' => 0, 'contact_id' => 0, 'email' => ' ayse.kaya+friend@EXAMPLE.com ')))), 'the same e-mail, folded');
	pg_assert_same('friend', pg_referral_check(referral_test_facts(array('friend_orders' => 1))), 'the friend ordered before');
	pg_assert_same('smallest', pg_referral_check(referral_test_facts(array('value' => 4999))), 'under the smallest order');
	pg_assert_same('', pg_referral_check(referral_test_facts(array('value' => 5000))), 'the smallest order itself counts');
	pg_assert_same('smallest', pg_referral_check(referral_test_facts(array('value' => 0, 'smallest' => 0))), 'an order of nothing never counts');
	pg_assert_same('month', pg_referral_check(referral_test_facts(array('month_count' => 3))), 'the month is full');
	pg_assert_same('', pg_referral_check(referral_test_facts(array('month_count' => 30, 'month_cap' => 0))), 'no cap set: no limit');
}

function test_referral_fold_email()
{
	pg_assert_same('ayse.kaya@example.com', pg_referral_fold_email(' Ayse.Kaya+shop@Example.COM '));
	pg_assert_same('aysekaya@gmail.com', pg_referral_fold_email('Ayse.Kaya+x@googlemail.com'), 'gmail ignores dots and the plus part');
	pg_assert_same('', pg_referral_fold_email('not an address'));
}

// #10629: the friend's earlier order counts by account and by the folded
// e-mail together; the buyer's e-mails are the billing one and the account's.
function test_referral_buyer_emails_are_billing_and_account()
{
	pg_assert_same(array('friend@gmail.com'), pg_referral_buyer_emails(' F.riend+2@gmail.com ', 'friend@googlemail.com'), 'one address once, folded');
	pg_assert_same(array('guest@example.com', 'own@example.net'), pg_referral_buyer_emails('Guest@Example.com', 'own@example.net'));
	pg_assert_same(array('own@example.net'), pg_referral_buyer_emails('', 'own@example.net'), 'no billing e-mail');
	pg_assert_same(array(), pg_referral_buyer_emails('', ''));
}

function test_referral_friend_orders_sql_narrows_by_account_and_email()
{
	$sql = pg_referral_friend_orders_sql(array('id' => 30), 9, array('friend@gmail.com', 'a_b@example.com'));

	pg_assert_contains("user_id = '9'", $sql, 'the account');
	pg_assert_contains("LIKE 'f%r%i%e%n%d%@g%mail.com'", $sql, 'gmail: dots and +tag still match');
	pg_assert_contains("LIKE 'a\\\\_b%@example.com'", $sql, 'a LIKE wildcard in the address is literal');
	pg_assert_contains(' OR ', $sql, 'account or e-mail, not account else e-mail');
	pg_assert_contains("id <> '30'", $sql);
	pg_assert_same('', pg_referral_friend_orders_sql(array('id' => 30), 0, array()), 'a guest without an e-mail');
	pg_assert_true(strpos(pg_referral_friend_orders_sql(array('id' => 30), 0, array('x@example.com')), 'user_id') === false, 'a guest: e-mail only');
}

function test_referral_friend_orders_count_folds_in_php()
{
	$rows = array(
		array('user_id' => 0, 'billing_email_address' => 'friend@example.com'),
		array('user_id' => 0, 'billing_email_address' => 'F.Riend+2@googlemail.com'),
		array('user_id' => 0, 'billing_email_address' => 'friends@gmail.com'),
		array('user_id' => 9, 'billing_email_address' => 'other@example.org'),
	);

	pg_assert_same(1, pg_referral_friend_orders_count(array($rows[0]), 9, array('friend@example.com')), 'an earlier guest order of the account holder');
	pg_assert_same(1, pg_referral_friend_orders_count(array($rows[1], $rows[2]), 0, array('friend@gmail.com')), 'a variant counts, a look-alike does not');
	pg_assert_same(1, pg_referral_friend_orders_count(array($rows[3]), 9, array('friend@example.com')), 'by account');
	pg_assert_same(0, pg_referral_friend_orders_count(array($rows[3]), 0, array('friend@example.com')), 'a candidate the fold does not match');
}

// #10631: only an order whose try came back busy waits on referral_pending.
function test_referral_pending_list()
{
	$now = 1800000000;
	$list = pg_referral_pending_add(array(), 30, $now);

	pg_assert_same(array(30 => $now), $list);
	pg_assert_same($list, pg_referral_pending_add($list, 30, $now + 60), 'busy again keeps the first time');
	pg_assert_same(array(), pg_referral_pending_after($list, 30, 'done'), 'any other answer removes it');
	pg_assert_same(array(), pg_referral_pending_after($list, 30, 'month'), 'a refusal too');
	pg_assert_same($list, pg_referral_pending_after($list, 30, 'busy'), 'busy keeps it');
	pg_assert_same(array(), pg_referral_pending_prune(array(30 => $now - 7 * 86400 - 1), $now), 'older than seven days drops');

	$full = array();
	for ($i = 1; $i <= 205; $i++) {
		$full = pg_referral_pending_add($full, $i, $now + $i);
	}
	pg_assert_same(200, count($full), 'at most 200 orders');
	pg_assert_true(!isset($full[1]) && isset($full[205]), 'the oldest go first');

	pg_assert_same(array(30 => $now), pg_referral_pending_parse(pg_referral_pending_text($list)), 'stored and read back');
	pg_assert_same(array(), pg_referral_pending_parse(''));
	pg_assert_same(array(), pg_referral_pending_parse('not json'));
}

function test_referral_pending_is_wired()
{
	$referral = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/referral.php');
	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');

	pg_assert_contains("pg_config_text_claim('referral_pending'", $referral, 'written with a claim');
	pg_assert_contains('pg_referral_pending_note($order_id);', $referral, 'a busy try is noted');
	pg_assert_contains('pg_referral_pending_run(', $job, 'the general job retries');
}

function test_referral_month_start()
{
	$now = mktime(15, 30, 0, 11, 20, 2026);

	pg_assert_same(mktime(0, 0, 0, 11, 1, 2026), pg_referral_month_start($now));
	pg_assert_same(mktime(0, 0, 0, 12, 1, 2026), pg_referral_month_start(mktime(0, 0, 0, 12, 1, 2026)), 'the first moment is in its own month');
}

function test_referral_order_value_less_refunds()
{
	$order = array('total' => 9000, 'gift_card_discount' => 1500, 'surcharge' => 500);

	pg_assert_same(10000, pg_referral_order_value($order, 0), 'what the goods were worth, however paid, without the card surcharge');
	pg_assert_same(6000, pg_referral_order_value($order, 4000), 'less what was refunded');
	pg_assert_same(0, pg_referral_order_value($order, 20000), 'never below zero');
}

function test_referral_order_value_in_base_currency()
{
	$order = array('total' => 9000, 'gift_card_discount' => 1500, 'surcharge' => 500, 'charged_currency' => 'EUR', 'charged_rate' => '35.5');

	pg_assert_same(355000, pg_referral_order_value($order, 0, 'TRY'), 'a euro order counts in lira, for a smallest order set in lira');
	pg_assert_same(213000, pg_referral_order_value($order, 4000, 'TRY'), 'the refund is in the order\'s currency too');
	pg_assert_same(0, pg_referral_order_value(array('charged_rate' => '0') + $order, 0, 'TRY'), 'a rate not known counts nothing, never the foreign figure as lira');
	pg_assert_same(10000, pg_referral_order_value(array('charged_currency' => 'TRY') + $order, 0, 'TRY'), 'an order in the base currency as it is');
	pg_assert_same(10000, pg_referral_order_value(array('total' => 9000, 'gift_card_discount' => 1500, 'surcharge' => 500), 0, 'TRY'), 'a site without the charged columns');
}

function test_referral_take_back_after_a_refund()
{
	pg_assert_same(false, pg_referral_refund_takes_back(6000, 5000), 'one item sent back: the reward stays');
	pg_assert_same(true, pg_referral_refund_takes_back(4999, 5000), 'under the smallest order: taken back');
	pg_assert_same(true, pg_referral_refund_takes_back(0, 0), 'an order emptied by refunds');
	pg_assert_same(false, pg_referral_refund_takes_back(100, 0), 'no smallest order and something left');
}

function test_referral_card_marker()
{
	pg_assert_same('Referral reward of order 305', pg_referral_card_marker(305));
	pg_assert_true(pg_referral_card_marked("Referral reward of order 305\nStore credit voided on 2026-11-20: x", 305), 'the first line names the order');
	pg_assert_true(!pg_referral_card_marked("Referral reward of order 3050", 305), 'another order');
	pg_assert_true(!pg_referral_card_marked("x\nReferral reward of order 305", 305), 'only the first line');
}

function test_referral_take_back_plan_notes_what_was_spent()
{
	$cards = array(array('id' => 3, 'balance' => 400), array('id' => 8, 'balance' => 300));

	pg_assert_same(array('cuts' => array(8 => 300, 3 => 400), 'spent' => 300), pg_referral_take_back_plan($cards, 1000), 'newest card first, the rest was spent');
	pg_assert_same(array('cuts' => array(8 => 300, 3 => 200), 'spent' => 0), pg_referral_take_back_plan($cards, 500), 'all of it still there');
	pg_assert_same(array('cuts' => array(), 'spent' => 1000), pg_referral_take_back_plan(array(), 1000), 'all spent');
}

function test_referral_kind_is_store_credit()
{
	pg_assert_true(array_key_exists('referral', pg_credit_kinds()), 'a store credit kind');
	pg_assert_same('', pg_credit_issue_check(7, 1000, 'referral', 0, time()), 'pg_credit_issue() takes it');
}

function test_referral_migration_step()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_contains('upgrade_2026_11_0_referral_credit();', $source, 'the step is called');
	pg_assert_contains("install_column_info('gift_cards', 'kind')", $source, 'the values are read from the column');
	pg_assert_contains("\$values[] = \"'referral'\";", $source, 'referral appended at the end');
}

function test_referral_is_wired_to_the_order_path()
{
	$root = PG_FUNCTIONS_DIR . '/';
	$completion = (string) file_get_contents($root . 'includes/fn/order_completion.php');
	$ecommerce = (string) file_get_contents($root . 'includes/fn/ecommerce.php');
	$returns = (string) file_get_contents($root . 'includes/fn/returns.php');
	$view_order = (string) file_get_contents($root . 'includes/fn/order_refund.php');
	$commissions = (string) file_get_contents($root . 'includes/fn/commission_list.php');
	$referral = (string) file_get_contents($root . 'includes/fn/referral.php');

	pg_assert_contains('pg_referral_order_completed($order_id, $values[\'affiliate_code\']);', $completion, 'the reward beside the commission');
	pg_assert_true(strpos($completion, 'if ($context[\'affiliate_rate\'] === null)') !== false, 'only when no affiliate commission was earned');
	pg_assert_contains('pg_referral_order_cancelled($order_id);', $ecommerce, 'a cancel takes it back');
	pg_assert_contains('pg_referral_order_restored($order_id);', $ecommerce, 'a restore gives it again');
	pg_assert_contains('pg_referral_order_refunded($return[\'order_id\']);', $returns, 'a return refund');
	pg_assert_contains('pg_referral_order_refunded($order_id);', $view_order, 'the order screen\'s refund');
	pg_assert_contains("pg_referral_commission_kind((string) \$row['affiliate_code']) === 'referral'", $commissions, 'a referral\'s row is never set by hand');
	pg_assert_contains('GET_LOCK', $referral, 'the month\'s room is taken under a named lock');
	pg_assert_contains("status = 'paid'", $referral, 'the take-back moves only a paid row: never twice');
}

// A post of the settings card that passes; each test spoils one box.
function referral_test_post($changes = array())
{
	return array_merge(array(
		'referral_on'          => '1',
		'referral_offer_id'    => '12',
		'referral_reward'      => '50',
		'referral_reward_days' => '90',
		'referral_smallest'    => '200.50',
		'referral_month_cap'   => '5',
	), $changes);
}

function referral_test_offer_exists($offer_id)
{
	return $offer_id === 12;
}

function test_referral_settings_save_writes_what_the_rules_read()
{
	$answer = pg_referral_settings_check(referral_test_post(), 'referral_test_offer_exists');

	pg_assert_same(array(), $answer['errors']);
	pg_assert_same(array(
		'referral_on'          => '1',
		'referral_offer_id'    => '12',
		'referral_reward'      => '5000',
		'referral_reward_days' => '90',
		'referral_smallest'    => '20050',
		'referral_month_cap'   => '5',
	), $answer['values'], 'amounts in minor units, the names pg_referral_settings() reads');

	$empty = pg_referral_settings_check(referral_test_post(array('referral_offer_id' => '', 'referral_reward_days' => '', 'referral_smallest' => '', 'referral_month_cap' => '0')), 'referral_test_offer_exists');

	pg_assert_same(array(), $empty['errors'], 'empty boxes are none, never expires and no limit');
	pg_assert_same('', $empty['values']['referral_offer_id']);
	pg_assert_same('', $empty['values']['referral_reward_days']);
	pg_assert_same('', $empty['values']['referral_smallest']);
	pg_assert_same('', $empty['values']['referral_month_cap']);

	pg_assert_same('1250', pg_referral_settings_check(referral_test_post(array('referral_reward' => '12,50')), 'referral_test_offer_exists')['values']['referral_reward'], 'a decimal comma reads too');
	pg_assert_same('1999', pg_referral_settings_check(referral_test_post(array('referral_reward' => '19.99')), 'referral_test_offer_exists')['values']['referral_reward'], 'rounded, never cut');
}

function test_referral_settings_off_keeps_the_values()
{
	$answer = pg_referral_settings_check(referral_test_post(array('referral_on' => null, 'referral_reward' => '')), 'referral_test_offer_exists');

	pg_assert_same(array(), $answer['errors'], 'off needs no reward');
	pg_assert_same('', $answer['values']['referral_on'], 'off is stored as empty');
	pg_assert_same('90', $answer['values']['referral_reward_days'], 'the other values are kept for the next time');

	$kept = pg_referral_settings_check(referral_test_post(array('referral_on' => '0')), 'referral_test_offer_exists');

	pg_assert_same('', $kept['values']['referral_on']);
	pg_assert_same('5000', $kept['values']['referral_reward']);
}

function test_referral_settings_save_refusals()
{
	$refused = function ($changes) {
		return pg_referral_settings_check(referral_test_post($changes), 'referral_test_offer_exists');
	};

	pg_assert_same(array('referral_reward' => 'reward_needed'), $refused(array('referral_reward' => ''))['errors'], 'on without a reward');
	pg_assert_same(array('referral_reward' => 'reward_needed'), $refused(array('referral_reward' => '0'))['errors'], 'on with a reward of 0');
	pg_assert_same(array('referral_reward' => 'reward'), $refused(array('referral_reward' => '-5'))['errors'], 'a negative reward');
	pg_assert_same(array('referral_reward' => 'reward'), $refused(array('referral_reward' => 'ten'))['errors'], 'letters');
	pg_assert_same(array('referral_reward' => 'reward'), $refused(array('referral_reward' => '42949673'))['errors'], 'above the column');
	pg_assert_same(array(), $refused(array('referral_reward' => '42949672.95'))['errors'], 'the column\'s top still fits');
	pg_assert_same(array('referral_reward' => 'reward'), $refused(array('referral_reward' => array('5')))['errors'], 'not a box value');
	pg_assert_same(array('referral_reward_days' => 'days'), $refused(array('referral_reward_days' => '3651'))['errors'], 'more than ten years');
	pg_assert_same(array(), $refused(array('referral_reward_days' => '3650'))['errors'], 'ten years');
	pg_assert_same(array('referral_reward_days' => 'days'), $refused(array('referral_reward_days' => '1.5'))['errors'], 'part of a day');
	pg_assert_same(array('referral_reward_days' => 'days'), $refused(array('referral_reward_days' => '-1'))['errors'], 'a negative day');
	pg_assert_same(array('referral_smallest' => 'smallest'), $refused(array('referral_smallest' => '-1'))['errors'], 'a negative smallest order');
	pg_assert_same(array('referral_month_cap' => 'month_cap'), $refused(array('referral_month_cap' => '1001'))['errors'], 'above the month\'s limit');
	pg_assert_same(array(), $refused(array('referral_month_cap' => '1000'))['errors'], 'the month\'s limit');
	pg_assert_same(array('referral_month_cap' => 'month_cap'), $refused(array('referral_month_cap' => 'x'))['errors'], 'letters for the month');
	pg_assert_same(array('referral_offer_id' => 'offer'), $refused(array('referral_offer_id' => '13'))['errors'], 'an offer that does not exist');
	pg_assert_same(array('referral_offer_id' => 'offer'), $refused(array('referral_offer_id' => '12 OR 1'))['errors'], 'not an id');

	$two = $refused(array('referral_reward' => '-1', 'referral_month_cap' => '5000'));

	pg_assert_same(array('referral_reward' => 'reward', 'referral_month_cap' => 'month_cap'), $two['errors'], 'every refusal at once');
	pg_assert_same(array(), $two['values'], 'a refused save writes nothing');

	foreach (array('reward', 'reward_needed', 'days', 'smallest', 'month_cap', 'offer') as $code) {
		pg_assert_true(isset(pg_referral_settings_errors()[$code]), 'a sentence for ' . $code);
	}
}

function test_referral_mail_placeholders()
{
	$body = pg_referral_mail_body(array(
		'customer'    => 'Ayşe <Kaya>',
		'amount'      => '₺50,00',
		'balance'     => '₺75,00',
		'last_day'    => '18 February 2027',
		'account_url' => 'https://shop.example.com/my-account',
		'from_name'   => 'Shop & Co',
	));

	pg_assert_contains('Ayşe &lt;Kaya&gt;', $body, 'the name, escaped');
	pg_assert_contains('₺50,00 was added to your account as store credit', $body, 'what they earned');
	pg_assert_contains('Your store credit balance is now ₺75,00.', $body, 'their balance');
	pg_assert_contains('until 18 February 2027', $body, 'the last day');
	pg_assert_contains('href="https://shop.example.com/my-account"', $body, 'the account link');
	pg_assert_contains('Shop &amp; Co', $body, 'the sender, escaped');
	pg_assert_true(strpos($body, '{var:') === false, 'no placeholder left');

	$plain = pg_referral_mail_body(array('amount' => '₺50,00', 'balance' => '₺50,00', 'last_day' => '', 'account_url' => 'javascript:alert(1)'));

	pg_assert_true(strpos($plain, 'until') === false, 'a credit that never expires names no last day');
	pg_assert_true(strpos($plain, 'href=') === false, 'no link but an http address');
	pg_assert_contains('Hello,', $plain, 'no name: a plain greeting');
}

function test_referral_mail_wired_after_the_lock()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/referral.php');
	$release = strpos($source, "SELECT RELEASE_LOCK('\" . e(\$lock)");
	$mail = strpos($source, 'pg_referral_mail_reward($contact_id');

	pg_assert_true(($release !== false) && ($mail !== false) && ($mail > $release), 'the mail is sent once the referrer\'s lock is let go');
	pg_assert_contains("'queue'              => true", $source, 'through the mail queue');
}

// My Account's referral part (includes/fn/widgets_referral.php).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_referral.php');

function referral_test_account_facts($changes = array())
{
	return array_merge(array(
		'on'       => true,
		'ready'    => true,
		'code'     => pg_referral_code_make(41, referral_test_key()),
		'referrer' => array('user_id' => 7, 'contact_id' => 41, 'email' => 'a@example.com', 'affiliate_approved' => 0, 'orders' => 1),
	), $changes);
}

function test_referral_account_reason()
{
	pg_assert_same('ready', pg_referral_account_reason(referral_test_account_facts()), 'a customer with a completed order refers');
	pg_assert_same('hidden', pg_referral_account_reason(referral_test_account_facts(array('on' => false))), 'programme off: no part');
	pg_assert_same('hidden', pg_referral_account_reason(referral_test_account_facts(array('ready' => false))), 'upgrade not run: no part');
	pg_assert_same('hidden', pg_referral_account_reason(referral_test_account_facts(array('code' => ''))), 'no site key or contact: no part');
	pg_assert_same('hidden', pg_referral_account_reason(referral_test_account_facts(array('referrer' => null))), 'a contact without an account: no part');
	pg_assert_same('affiliate', pg_referral_account_reason(referral_test_account_facts(array('referrer' => array('affiliate_approved' => 1, 'orders' => 3)))), 'an approved affiliate is told why');
	pg_assert_same('no_order', pg_referral_account_reason(referral_test_account_facts(array('referrer' => array('affiliate_approved' => 0, 'orders' => 0)))), 'no completed order yet');
}

function test_referral_account_initials()
{
	pg_assert_same('A. K.', pg_referral_initials('ayşe', 'Kaya'), 'first and last name');
	pg_assert_same('Ş. Ö.', pg_referral_initials(' şule ', 'özdemir'), 'multibyte letters upper-cased');
	pg_assert_same('M.', pg_referral_initials('Mehmet', ''), 'one name');
	pg_assert_same('', pg_referral_initials('', '  '), 'no name');
}

function test_referral_account_share_links()
{
	$links = pg_referral_share_links('https://shop.example.com/?a=R15-ABCDEFGHIJ', 'Get an offer & more');
	$urls = array_column($links, 'url', 'key');

	pg_assert_same(array('whatsapp', 'email', 'x', 'facebook'), array_column($links, 'key'), 'four share links in order');
	pg_assert_same('https://wa.me/?text=Get%20an%20offer%20%26%20more%20https%3A%2F%2Fshop.example.com%2F%3Fa%3DR15-ABCDEFGHIJ', $urls['whatsapp'], 'WhatsApp text with the link');
	pg_assert_contains('mailto:?subject=Get%20an%20offer%20%26%20more&body=', $urls['email'], 'e-mail subject');
	pg_assert_contains('url=https%3A%2F%2Fshop.example.com%2F%3Fa%3DR15-ABCDEFGHIJ', $urls['x'], 'X carries the link');
	pg_assert_same('https://www.facebook.com/sharer/sharer.php?u=https%3A%2F%2Fshop.example.com%2F%3Fa%3DR15-ABCDEFGHIJ', $urls['facebook'], 'Facebook carries the link');
	pg_assert_same(array(), pg_referral_share_links('', 'x'), 'no link: no share links');
}

function test_referral_account_view()
{
	$money = function ($cents) {
		return '₺' . number_format($cents / 100, 2, ',', '.');
	};
	$rows = array(
		array('status' => 'paid', 'amount' => 5000, 'created_timestamp' => 1763600000, 'billing_first_name' => 'Ayşe', 'billing_last_name' => 'Kaya'),
		array('status' => 'ineligible', 'amount' => 5000, 'created_timestamp' => 1763500000, 'billing_first_name' => '', 'billing_last_name' => ''),
		array('status' => 'paid', 'amount' => 2500, 'created_timestamp' => 0, 'billing_first_name' => 'Can', 'billing_last_name' => 'Er'),
	);
	$view = pg_referral_account_view($rows, $money, 'd.m.Y');

	pg_assert_same(3, count($view['rows']), 'every row');
	pg_assert_same('A. K.', $view['rows'][0]['friend'], 'the friend as initials only');
	pg_assert_same('A friend', $view['rows'][1]['friend'], 'a friend without a name');
	pg_assert_same('rewarded', $view['rows'][0]['state'], 'paid is rewarded');
	pg_assert_same('success', $view['rows'][0]['tone'], 'rewarded is green');
	pg_assert_same('taken_back', $view['rows'][1]['state'], 'ineligible is taken back');
	pg_assert_same('Taken back', $view['rows'][1]['state_label'], 'its label');
	pg_assert_same('₺50,00', $view['rows'][0]['amount_info'], 'the reward through the formatter');
	pg_assert_same(date('d.m.Y', 1763600000), $view['rows'][0]['date'], 'the date');
	pg_assert_same('', $view['rows'][2]['date'], 'no date for no timestamp');
	pg_assert_same(2, $view['rewarded'], 'rewards kept');
	pg_assert_same(1, $view['taken_back'], 'rewards taken back');
	pg_assert_same(7500, $view['earned'], 'credit earned counts kept rewards only');
	pg_assert_same('₺75,00', $view['earned_info'], 'credit earned, formatted');
}

function test_referral_account_html()
{
	$part = array(
		'reason'        => 'ready',
		'link'          => 'https://shop.example.com/?a=R15-ABCDEFGHIJ&x="y"',
		'share'         => pg_referral_share_links('https://shop.example.com/?a=R15-ABCDEFGHIJ', 'Hi'),
		'reward_info'   => '₺50,00',
		'smallest_info' => '₺200,00',
		'view'          => array('rows' => array(), 'rewarded' => 0, 'taken_back' => 0, 'earned' => 0, 'earned_info' => '₺0,00'),
	);
	$html = pg_referral_account_html($part);

	pg_assert_contains('value="https://shop.example.com/?a=R15-ABCDEFGHIJ&amp;x=&quot;y&quot;"', $html, 'the link, escaped, in a read-only box');
	pg_assert_contains('Copy', $html, 'a Copy button');
	pg_assert_contains('href="https://wa.me/?text=', $html, 'the share links');
	pg_assert_contains('₺50,00', $html, 'the reward named');
	pg_assert_contains('₺200,00', $html, 'the smallest order named');
	pg_assert_contains('No referrals yet.', $html, 'no referral yet');

	$part['view'] = pg_referral_account_view(array(
		array('status' => 'paid', 'amount' => 5000, 'created_timestamp' => 1763600000, 'billing_first_name' => '<b>A', 'billing_last_name' => 'K'),
	), function ($c) { return '₺' . ($c / 100); }, 'd.m.Y');
	$html = pg_referral_account_html($part);
	pg_assert_contains('&lt;. K.', $html, 'initials escaped');
	pg_assert_contains('Rewarded', $html, 'the state');
	pg_assert_true(strpos($html, 'No referrals yet.') === false, 'rows replace the empty note');

	$part['reason'] = 'no_order';
	$html = pg_referral_account_html($part);
	pg_assert_contains('once you have a completed order', $html, 'why they cannot refer yet');
	pg_assert_true(strpos($html, 'wa.me') === false, 'no link or share before they can refer');
	pg_assert_contains('Rewarded', $html, 'past referrals still listed');

	$part['reason'] = 'affiliate';
	pg_assert_contains('affiliate link', pg_referral_account_html($part), 'an affiliate is pointed to their affiliate link');

	$part['reason'] = 'hidden';
	pg_assert_same('', pg_referral_account_html($part), 'hidden: nothing');
}

function test_referral_account_wired_in_my_account()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');

	pg_assert_contains('pg_referral_account($viewer[\'id\']', $source, 'the my account extras read the part');
	pg_assert_contains("'has_referral' => false", $source, 'the flag has a default');
	pg_assert_contains("'referral' => ''", $source, 'the section has a default');
}

// A referral link written with zeros before the contact's number passed its
// signature (the number reads the same), but the month's room counts the
// rows by the exact code, so each such spelling of one customer's code had
// a month of its own.
function test_referral_code_refuses_another_spelling_of_the_number()
{
	$code = pg_referral_code_make(41, referral_test_key());
	$padded = 'R0' . substr($code, 1);
	$padded_more = 'R00' . substr($code, 1);

	pg_assert_true(pg_referral_code_shaped($padded), 'the padded spelling has the referral shape');
	pg_assert_same(0, pg_referral_code_contact($padded, referral_test_key()), 'a zero before the number is not the customer\'s code');
	pg_assert_same(0, pg_referral_code_contact($padded_more, referral_test_key()), 'nor two zeros');
	pg_assert_same(41, pg_referral_code_contact(' ' . strtolower($code) . ' ', referral_test_key()), 'the code itself still reads, in any case');
}

// A friend's two orders by the same link, the later one completed first:
// the earlier one, completed after it, read only orders of a lower id and
// earned a second reward for the same friend.
function test_referral_friend_orders_count_any_other_completed_order()
{
	$by_account = pg_referral_friend_orders_sql(array('id' => 10), 9, array('friend@example.com'));

	pg_assert_contains("(id <> '10')", $by_account, 'every other order of the friend counts, whatever its number');
	pg_assert_contains("user_id = '9'", $by_account, 'by account');
	pg_assert_contains("(status IN ('complete', 'exported'))", $by_account, 'only orders that count');
}

// A referrer whose account e-mail differs from their contact's e-mail
// bought as a guest with the contact's e-mail and was rewarded for it:
// the self check read only the account's address.
function test_referral_check_self_by_the_contact_email()
{
	$referrer = array('user_id' => 7, 'contact_id' => 41, 'email' => 'login@example.com', 'contact_email' => 'Ayse.Kaya@example.com', 'affiliate_approved' => 0, 'orders' => 2);

	pg_assert_same('self', pg_referral_check(referral_test_facts(array(
		'referrer' => $referrer,
		'buyer'    => array('user_id' => 0, 'contact_id' => 0, 'email' => 'ayse.kaya+gift@example.com'),
	))), 'the contact\'s e-mail, folded');
	pg_assert_same('', pg_referral_check(referral_test_facts(array(
		'referrer' => $referrer + array(),
		'buyer'    => array('user_id' => 0, 'contact_id' => 0, 'email' => 'friend@example.com'),
	))), 'a friend\'s own e-mail still passes');
	pg_assert_same('', pg_referral_check(referral_test_facts(array(
		'referrer' => array('contact_email' => '') + $referrer,
		'buyer'    => array('user_id' => 0, 'contact_id' => 0, 'email' => ''),
	))), 'no e-mail on either side is not a match');
}

// "Rewards earned" and "Store credit earned" summed only the rows the part
// lists, the newest 50: a customer with more referrals saw too little. The
// totals come from every referral row of the code.
function test_referral_account_view_totals_over_every_row()
{
	$money = function ($cents) {
		return '₺' . number_format($cents / 100, 2, ',', '.');
	};
	$rows = array(
		array('status' => 'paid', 'amount' => 5000, 'created_timestamp' => 1763600000, 'billing_first_name' => 'Ayşe', 'billing_last_name' => 'Kaya'),
		array('status' => 'ineligible', 'amount' => 5000, 'created_timestamp' => 1763500000, 'billing_first_name' => '', 'billing_last_name' => ''),
	);
	$view = pg_referral_account_view($rows, $money, 'd.m.Y', array('rewarded' => 55, 'taken_back' => 4, 'earned' => 275000));

	pg_assert_same(2, count($view['rows']), 'the listed rows');
	pg_assert_same(55, $view['rewarded'], 'rewards kept, over every row');
	pg_assert_same(4, $view['taken_back'], 'rewards taken back, over every row');
	pg_assert_same(275000, $view['earned'], 'credit earned, over every row');
	pg_assert_same('₺2.750,00', $view['earned_info'], 'formatted');

	pg_assert_same(array('rewarded' => 3, 'taken_back' => 1, 'earned' => 12500), pg_referral_account_totals_from(array(
		array('status' => 'paid', 'rows' => '3', 'amount' => '12500'),
		array('status' => 'ineligible', 'rows' => '1', 'amount' => '5000'),
	)), 'the totals of the grouped rows: paid kept, any other state taken back');
	pg_assert_same(array('rewarded' => 0, 'taken_back' => 0, 'earned' => 0), pg_referral_account_totals_from(array()), 'none');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_referral.php');
	pg_assert_contains('pg_referral_account_totals($code)', $source, 'the part reads the totals of every row');
}

// On a phone the totals line wrapped after its "·", which hung at the end of
// the first line with the credit's amount alone on the next. The two totals
// are kept whole and wrap as two items, with a gap and no separator.
function test_referral_account_totals_wrap_whole()
{
	$part = array(
		'reason' => 'no_order',
		'view'   => pg_referral_account_view(array(
			array('status' => 'paid', 'amount' => 5000, 'created_timestamp' => 1763600000, 'billing_first_name' => 'A', 'billing_last_name' => 'K'),
		), function ($c) { return '₺' . ($c / 100); }, 'd.m.Y'),
	);
	$html = pg_referral_account_html($part);

	pg_assert_contains('<p class="mb-2 d-flex flex-wrap column-gap-3">', $html, 'the totals wrap as items');
	pg_assert_contains('<span class="text-nowrap">', $html, 'each total kept whole');
	pg_assert_true(strpos($html, '·') === false, 'no separator left at a line end');

	$designer = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$start = strpos($designer, 'function _sdAccountReferralHtml(');
	$twin = substr($designer, $start, strpos($designer, 'function _sdAccountBookingsHtml', $start) - $start);
	pg_assert_contains('<p class="mb-2 d-flex flex-wrap column-gap-3">', $twin, 'the designer canvas draws the same');
	pg_assert_true(strpos($twin, '·') === false, 'the canvas has no separator either');
}

// A cancellation that voided the payment (or whose refund staff marked as
// processed) writes refund_status 'refunded' but no refunded_amount and no
// refund row: the whole payment went back all the same.
function test_referral_refunded_amount_counts_a_cancellation_refund()
{
	$order = array('total' => 9000, 'refunded_amount' => 0, 'refund_status' => '');

	pg_assert_same(0, pg_referral_refunded_amount(0, $order), 'nothing refunded');
	pg_assert_same(3000, pg_referral_refunded_amount(3000, $order), 'the refund rows');
	pg_assert_same(4000, pg_referral_refunded_amount(3000, array('refunded_amount' => 4000) + $order), 'at least the payment total the order keeps');
	pg_assert_same(9000, pg_referral_refunded_amount(0, array('refund_status' => 'refunded') + $order), 'a voided payment: all of it went back');
	pg_assert_same(10500, pg_referral_refunded_amount(10500, array('refund_status' => 'refunded') + $order), 'refund rows above the payment (a gift card part) still count');
	pg_assert_same(0, pg_referral_refunded_amount(0, array('refund_status' => 'manual_required') + $order), 'a refund still owed is no refund');
	pg_assert_same(1500, pg_referral_order_value(array('total' => 9000, 'gift_card_discount' => 1500, 'surcharge' => 0), pg_referral_refunded_amount(0, array('refund_status' => 'refunded') + $order)), 'a restored order whose payment was voided keeps only what the gift cards paid');
}

// The order is read again under the referrer's lock: a cancel that ran while
// the reward waited for the lock left a cancelled order rewarded for good.
function test_referral_check_refuses_an_order_no_longer_complete()
{
	pg_assert_same('order', pg_referral_check(referral_test_facts(array('status' => 'cancelled'))), 'cancelled while the reward waited');
	pg_assert_same('order', pg_referral_check(referral_test_facts(array('status' => ''))), 'no order read');
	pg_assert_same('', pg_referral_check(referral_test_facts(array('status' => 'exported'))), 'an exported order counts');
}

// The friend check read the buyer's account e-mail, the self check only the
// billing e-mail: the referrer's second account (a +tag of their own
// address) with another billing e-mail passed as a friend.
function test_referral_check_self_by_the_buyer_account_email()
{
	pg_assert_same('self', pg_referral_check(referral_test_facts(array(
		'buyer' => array('user_id' => 9, 'contact_id' => 52, 'email' => 'someone@example.net', 'account_email' => 'Ayse.Kaya+second@example.com'),
	))), 'the account e-mail folds to the referrer\'s');
	pg_assert_same('', pg_referral_check(referral_test_facts(array(
		'buyer' => array('user_id' => 9, 'contact_id' => 52, 'email' => 'friend@example.com', 'account_email' => 'friend.login@example.com'),
	))), 'a friend\'s own account e-mail still passes');
}

// A cancel or refund takes the reward back under the same lock the reward is
// given under, and the reward reads the order again once it holds the lock.
function test_referral_take_back_runs_under_the_reward_lock()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/referral.php');

	pg_assert_same('pg_referral_17', pg_referral_lock_name(17));
	pg_assert_true(preg_match('/function pg_referral_order_cancelled\(.*?pg_referral_order_locked\(/s', $source) === 1, 'the cancel waits for the reward');
	pg_assert_true(preg_match('/function pg_referral_order_refunded\(.*?pg_referral_order_locked\(/s', $source) === 1, 'the refund waits for the reward');
	pg_assert_true(preg_match('/GET_LOCK.*?\$order = db_item\(\$order_sql\).*?pg_referral_order_reward\(/s', $source) === 1, 'the order is read again under the lock');
}

// The credit was given before the row was written and the write was not
// checked: a failed write left credit no cancel could take back. A restore
// whose credit failed left the row paid with no credit behind it.
function test_referral_reward_row_and_credit_stay_together()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/referral.php');

	pg_assert_true(preg_match('/if \(!db_q\(\s*"INSERT INTO commissions.*?pg_referral_issue_credit\(.*?DELETE FROM commissions/s', $source) === 1, 'the row first, removed when the credit fails');
	pg_assert_true(preg_match('/function pg_referral_order_restored\(.*?if \(\$card_id <= 0\).*?status\s+= \'ineligible\'/s', $source) === 1, 'a restore whose credit failed puts the row back');
}

// Sales a cashier rang up at the counter counted as their own orders: they
// opened their referral code, and refused a reward for the cashier's own
// first order as a friend.
function test_referral_counter_sales_are_not_the_cashiers_orders()
{
	$own = "((orders.user_id = '9') AND NOT (orders.type <=> 'local'))";
	$sql = pg_referral_friend_orders_sql(array('id' => 30), 9, array('friend@example.com'), $own);

	pg_assert_contains('(' . $own . ' OR (LOWER(TRIM(billing_email_address))', $sql, 'the account\'s own orders or its e-mail');
	pg_assert_false(strpos($sql, "(user_id = '9')") !== false, 'never by user_id alone');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/referral.php');
	pg_assert_contains('$own_sql = ($user_id > 0) ? pg_order_rights_orders_sql($user_id) : \'\';', $source, 'the friend\'s orders');
	pg_assert_contains('WHERE (" . pg_order_rights_orders_sql((int) $row[\'user_id\']) . " OR (contact_id', $source, 'the referrer\'s orders');
}
