<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for My Account's closed blocks: the order history and the bookings
 * open into lists of the designer's own elements (pg_acct_part(), the
 * account.orders and the two booking lists), drawn with the words the
 * sections print; the sections are now built from the same rows
 * (pg_acct_order_history_html(), pg_booking_customer_view_rows() and
 * pg_booking_customer_view_html()) and print what development printed. The
 * canvas twins in assets/js/style_designer.src.js are cut out and run under
 * Node (skipped on a machine without Node).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_event_tickets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_support_requests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_referral.php');

// prepare_amount() prints the base currency's symbol: the value the other
// tests define, as the constant is set once for the whole run.
if (!defined('BASE_CURRENCY_SYMBOL')) {
	define('BASE_CURRENCY_SYMBOL', '$');
}

// What the volunteering card's times and addresses are written with.
foreach (array('DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap') as $constant => $value) {
	if (!defined($constant)) {
		define($constant, $value);
	}
}

function account_blocks_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

// The body of the named function, up to the next function at the same indentation.
function account_blocks_test_function($source, $name)
{
	$from = strpos($source, '    function ' . $name . '(');
	pg_assert_true($from !== false, 'the designer has ' . $name . '()');
	$to = strpos($source, "\n    function ", $from + 10);
	pg_assert_true($to !== false, $name . '() has an end');

	return substr($source, $from, $to - $from);
}

// Runs a JavaScript expression over the cut twins; null without Node.
function account_blocks_test_run($expr)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	$source = account_blocks_test_source();
	$script = "function esc(s) { if (!s && s !== 0) return ''; return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\"/g, '&quot;'); }\n"
		. "function _sdT(s, v, plain) { return plain || s; }\n"
		. "function createNode(type, props, children) { return { type: type, props: props || {}, children: children || [] }; }\n";
	foreach (array('_sdPartEl', '_sdPartWhen', '_sdPartSentence', '_sdAccountPart', '_sdAccountOrderHistoryHtml', '_sdAccountBookingsHtml',
		'_sdAccountSubscriptionsHtml', '_sdAccountSubscriptionActionsHtml', '_sdAccountSubscriptionAddressHtml', '_sdAccountCreditCardsHtml', '_sdAccountStoreCreditHtml',
		'_sdAccountTicketsHtml', '_sdAccountRequestsHtml', '_sdAccountReferralHtml', '_sdAccountReferralLinkHtml',
		'_sdAccountVolunteeringPart', '_sdAccountVolunteerList', '_sdSentenceIsMark') as $fn) {
		$script .= account_blocks_test_function($source, $fn) . "\n";
	}
	$script .= 'console.log(JSON.stringify(' . $expr . '));';
	$file = tempnam(sys_get_temp_dir(), 'pgacct');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The order history as development printed it, from the orders the history
// reads, the view order page and the date format.
function account_blocks_test_history_as_development_printed($orders, $view, $date_format)
{
	$html = '<div class="list-group pg-sw-order-history">';
	foreach ($orders as $o) {
		$inner = '<span><span class="fw-semibold">#' . h((string)$o['order_number']) . '</span>'
			. '<span class="text-body-secondary small ms-2">' . h(_pg_sw_short_date((int)$o['order_date'], $date_format)) . '</span>'
			. ($o['status'] === 'cancelled' ? '<span class="badge text-bg-secondary ms-2">' . h(lang('Cancelled')) . '</span>' : '')
			. '</span><span>' . prepare_amount($o['total']) . '</span>';
		$cls = 'list-group-item d-flex justify-content-between align-items-center';
		$html .= ($view !== '')
			? '<a href="' . h($view . '?id=' . (int)$o['id']) . '" class="' . $cls . ' list-group-item-action">' . $inner . '</a>'
			: '<div class="' . $cls . '">' . $inner . '</div>';
	}
	return $html . '</div>';
}

// The bookings section as development printed it.
function account_blocks_test_bookings_as_development_printed($rows, $now)
{
	$split = pg_booking_customer_split($rows, $now);

	if (!$split['upcoming'] && !$split['past']) {
		return '';
	}

	$context = pg_booking_message_context(array('id' => 0, 'end_at' => 0, 'status' => 'cancelled'));
	$policy = pg_booking_policy();
	$badges = array('requested' => 'text-bg-warning', 'confirmed' => 'text-bg-success');
	$html = '';

	foreach (array('upcoming' => lang('Upcoming'), 'past' => lang('Past')) as $part => $heading) {
		if (!$split[$part]) {
			continue;
		}

		$html .= '<h6 class="mt-3 mb-2">' . h($heading) . '</h6><div class="list-group pg-sw-bookings">';

		foreach ($split[$part] as $row) {
			$times = pg_booking_message_times((int) $row['start_at'], (int) $row['end_at'], $context['zone'], $context['date_code'], $context['time_code']);
			$status = (string) $row['status'];
			$deposit = pg_booking_deposit_label(pg_booking_deposit_view($row));
			$html .= '<div class="list-group-item">'
				. '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">'
				. '<span class="fw-semibold">' . h((string) $row['service_name']) . '</span>'
				. '<span class="badge ' . (isset($badges[$status]) ? $badges[$status] : 'text-bg-secondary') . '">' . h(pg_booking_customer_status_label($status)) . '</span>'
				. '</div>'
				. '<div class="small text-body-secondary">' . h($times['date'] . ' ' . $times['time'] . ' (' . $times['zone'] . ')')
				. (((string) $row['staff_name'] !== '') ? ' · ' . h((string) $row['staff_name']) : '')
				. (($deposit !== '') ? ' · ' . h($deposit) : '') . '</div>';

			$url = ($part === 'upcoming') ? pg_booking_manage_url((int) $row['id'], (string) $row['manage_token']) : '';

			if (($url !== '') && ((string) $row['manage_token'] !== '')) {
				$rights = pg_booking_manage_rights($row, $policy, $now);
				$html .= '<div class="d-flex flex-wrap gap-2 mt-2">'
					. '<a href="' . h($url) . '" class="btn btn-sm btn-outline-primary" rel="nofollow">'
					. h(($rights['cancel'] || $rights['reschedule']) ? lang('Change or cancel') : lang('View booking')) . '</a>'
					. '<a href="' . h($url . '&ics=1') . '" class="btn btn-sm btn-outline-secondary" rel="nofollow">' . h(lang('Add to calendar')) . '</a>'
					. '</div>';
			}

			$html .= '</div>';
		}

		$html .= '</div>';
	}

	return $html;
}

// A member's orders: one complete, one cancelled with a name to escape.
function account_blocks_test_orders()
{
	return array(
		array('id' => 42, 'order_number' => '1042', 'order_date' => 4000000000, 'total' => 1183.9, 'status' => 'complete'),
		array('id' => 41, 'order_number' => '1041<b>', 'order_date' => 1799000000, 'total' => 150, 'status' => 'cancelled'),
	);
}

// A member's bookings at a fixed time: an upcoming confirmed one with staff,
// an upcoming requested one, a past done one and a cancelled one.
function account_blocks_test_bookings(&$now)
{
	$now = 4000000000;
	$b = function ($id, $service, $status, $start, $staff) {
		return array('id' => $id, 'service_name' => $service, 'status' => $status, 'start_at' => $start, 'end_at' => $start + 2700,
			'staff_name' => $staff, 'manage_token' => hash('sha256', 'tok' . $id), 'deposit_amount' => 0, 'deposit_status' => '', 'order_id' => 0, 'paid_at' => 0);
	};
	return array($b(1, 'Cut & Style', 'confirmed', $now + 86400, 'Ana'), $b(2, 'Colour', 'requested', $now + 3600, ''),
		$b(3, 'Cut', 'done', $now - 86400, 'Ana'), $b(4, 'Massage', 'cancelled', $now + 7200, ''));
}

// The visible words of $html on one line, without white space between boxes.
function account_blocks_test_text($html)
{
	$html = preg_replace('#<(?:br|/?(?:div|li|ul|ol|p|h6|a))\b[^>]*>#i', ' ', $html);
	return preg_replace('/\s+/u', '', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

// A part of the my account widget drawn with its lists filled from $rows.
function account_blocks_test_draw($section, $rows, $flags, $sections = array(), $values = array(), $tree = null)
{
	static $sid = 70;
	$tree = ($tree !== null) ? $tree : array('type' => 'root', 'props' => array(), 'children' => pg_acct_part($section));
	pg_cf_apply_section_bindings($tree, $sections);
	_eo_apply_visibility_bindings($tree, $flags);
	$scope = pg_sw_finish_open(array('sid' => ++$sid, 'kind' => 'my_account', 'email' => false));
	try {
		$html = trim(_render_tree_node($tree, 0, 0));
		pg_sw_list_publish('account', $rows);
		$html = _pg_member_apply_tokens($html, array('account_id' => '7') + $values);
	} finally {
		pg_sw_finish_close();
	}
	return pg_sw_finish_widget_html($html, $scope);
}

// The subscriptions section as development printed it.
function account_blocks_test_subscriptions_as_development_printed($rows, $action_url, $send_to, $token)
{
	if (!$rows) {
		return '';
	}

	$date_format = pg_sw_default_date_format('date');
	$button_labels = array(
		'pause'       => lang('Pause'),
		'resume'      => lang('Resume'),
		'update_card' => lang('Update card'),
	);
	$html = '<div class="list-group pg-sw-subscriptions">';

	foreach ($rows as $row) {
		$id = (int) $row['id'];
		$amount = (int) $row['amount'];
		$next = (int) $row['next_charge_at'];
		$status = (string) $row['status'];
		$event = pg_subscription_customer_event_label((string) $row['last_kind']);
		$confirm = pg_subscription_customer_confirm_url($row, array('kind' => $row['renewal_kind'], 'detail' => $row['renewal_detail']));

		$html .= '<div class="list-group-item">'
			. '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">'
			. '<span class="fw-semibold text-break">' . h((string) $row['product_name']) . '</span>'
			. '<span>' . h(trim(pg_format_number($amount / 100, 2) . ' ' . (string) $row['currency'])) . '</span>'
			. '</div>'
			. '<div class="small text-body-secondary">'
			. '<span class="badge ' . (($status === 'past_due') ? 'text-bg-warning' : (($status === 'active') ? 'text-bg-success' : 'text-bg-secondary')) . ' me-2">'
			. h(pg_subscription_customer_status_label($status)) . '</span>';

		if (($next > 0) && in_array($status, array('active', 'past_due', 'paused'), true)) {
			$html .= '<span class="me-2">' . h(($row['status'] === 'paused') ? lang('Next charge if resumed') . ':' : lang('Next charge:')) . ' ' . h(_pg_sw_short_date($next, $date_format)) . '</span>';
		} elseif (($status === 'cancelled') && ($next > 0) && ((int) $row['retry_count'] === 0)) {
			$html .= '<span class="me-2">' . h(lang('Runs until:')) . ' ' . h(_pg_sw_short_date($next, $date_format)) . '</span>';
		}

		$pending = $row['price_pending'] ?? null;

		if (is_array($pending) && in_array($status, array('active', 'past_due', 'paused'), true)) {
			$html .= '<span class="me-2">' . h(lang(array(
				'string' => 'New amount from {var:1}: {var:2}',
				'vars'   => array(_pg_sw_short_date((int) strtotime($pending['date']), $date_format), trim(pg_format_number($pending['amount'] / 100, 2) . ' ' . (string) $row['currency'])),
			))) . '</span>';
		}

		if ((string) $row['card_last4'] !== '') {
			$html .= '<span class="me-2">' . h(lang(array('string' => 'Card ending {var:1}', 'vars' => array((string) $row['card_last4'])))) . '</span>';
		}

		if ($event !== '') {
			$html .= '<span>' . h(lang('Last event:')) . ' ' . h($event)
				. (((int) $row['last_at'] > 0) ? ' (' . h(_pg_sw_short_date((int) $row['last_at'], $date_format)) . ')' : '') . '</span>';
		}

		$html .= '</div>';

		if ($confirm !== '') {
			$html .= '<div class="mt-2"><a href="' . h($confirm) . '" class="btn btn-sm btn-warning" rel="noopener noreferrer">'
				. h(lang('Confirm the payment')) . '</a></div>';
		}

		$actions = pg_subscription_customer_actions($row);

		if ($actions) {
			$html .= '<div class="d-flex flex-wrap gap-2 mt-2">';

			foreach ($actions as $action) {
				$fields = '<input type="hidden" name="token" value="' . h($token) . '">'
					. '<input type="hidden" name="id" value="' . $id . '">'
					. '<input type="hidden" name="action" value="' . h($action) . '">'
					. '<input type="hidden" name="send_to" value="' . h($send_to) . '">';

				if ($action === 'cancel') {
					// Asked twice without a script: the button that cancels
					// shows only once the customer opened this.
					$html .= '<details class="pg-sw-subscription-cancel"><summary class="btn btn-sm btn-outline-danger">' . h(lang('Cancel subscription')) . '</summary>'
						. '<form method="post" action="' . h($action_url) . '" class="mt-2">' . $fields
						. '<p class="small mb-2">' . h(($status !== 'past_due')
							? lang('No further charges will be made. The subscription runs until the end of the period already paid.')
							: lang('No further charges will be made and the subscription ends.')) . ' ' . h(lang('This cannot be undone.')) . '</p>'
						. '<button type="submit" class="btn btn-sm btn-danger">' . h(lang('Yes, cancel')) . '</button>'
						. '</form></details>';
				} else {
					$html .= '<form method="post" action="' . h($action_url) . '">' . $fields
						. '<button type="submit" class="btn btn-sm btn-outline-secondary">' . h($button_labels[$action]) . '</button>'
						. '</form>';
				}
			}

			$html .= '</div>';
		}

		$html .= '</div>';
	}

	return $html . '</div>';
}

// The store credit section as development printed it.
function account_blocks_test_credit_as_development_printed(array $view)
{
	if (empty($view['shown'])) {
		return '';
	}

	$badges = array('open' => 'text-bg-success', 'used' => 'text-bg-secondary', 'expired' => 'text-bg-warning');

	$html = '<div class="pg-sw-store-credit">'
		. '<p class="mb-3">' . h(lang('Balance')) . ': <span class="fw-semibold">' . h($view['balance_info']) . '</span></p>';

	$convert = $view['convert'];

	if (!empty($convert['shown'])) {
		$html .= '<form action="' . h($convert['url']) . '" method="post" class="mb-3">'
			. $convert['token_field']
			. '<input type="hidden" name="send_to" value="' . h($convert['send_to']) . '">'
			. '<label for="pg_sw_reward_points_convert" class="form-label">'
			. h(lang(array('string' => 'Reward points: {var:1}', 'vars' => array(pg_format_number($convert['points'], 0))))) . '</label>'
			. '<div class="input-group" style="max-width: 24rem">'
			. '<input type="text" inputmode="numeric" autocomplete="off" id="pg_sw_reward_points_convert" name="points" class="form-control" value="' . (int) $convert['points'] . '" required>'
			. '<button type="submit" class="btn btn-outline-primary">' . h(lang('Convert to store credit')) . '</button>'
			. '</div>'
			. '<div class="form-text">' . h(lang(array('string' => 'All your points are worth {var:1}.', 'vars' => array(html_entity_decode($convert['value_info'], ENT_QUOTES, 'UTF-8'))))) . '</div>'
			. '</form>';
	}

	if (!empty($view['cards'])) {
		$html .= '<div class="list-group">';

		foreach ($view['cards'] as $card) {
			$html .= '<div class="list-group-item">'
				. '<div class="d-flex justify-content-between align-items-start gap-2">'
				. '<span><span class="fw-semibold">' . h($card['kind_label']) . '</span>'
				. ' <span class="badge ' . $badges[$card['state']] . ' ms-1">' . h($card['state_label']) . '</span>'
				. (($card['reason'] !== '') ? '<span class="d-block small text-body-secondary text-break">' . h($card['reason']) . '</span>' : '')
				. '</span>'
				. '<span class="text-end"><span class="fw-semibold">' . h($card['balance_info']) . '</span>'
				. '<span class="d-block small text-body-secondary">' . h(lang(array('string' => 'of {var:1}', 'vars' => array($card['amount_info'])))) . '</span></span>'
				. '</div>'
				. (($card['last_day_info'] !== '') ? '<div class="small text-body-secondary">' . h(lang(array('string' => 'Last day: {var:1}', 'vars' => array($card['last_day_info'])))) . '</div>' : '');

			if (!empty($card['uses'])) {
				$html .= '<ul class="list-unstyled small mb-0 mt-1">';

				foreach ($card['uses'] as $use) {
					$number = '#' . h($use['order_number']);
					$html .= '<li>' . (($use['view_url'] !== '') ? '<a href="' . h($use['view_url']) . '">' . $number . '</a>' : $number)
						. ' <span class="text-body-secondary">' . h($use['date_info']) . '</span> −' . h($use['amount_info']) . '</li>';
				}

				$html .= '</ul>';
			}

			$html .= '</div>';
		}

		$html .= '</div>';
	}

	return $html . '</div>';
}

// A member's subscriptions: an active one with a price change told and a
// name to escape, a paused one, one waiting for a payment confirmation and
// a cancelled one running to the end of its period.
function account_blocks_test_subscriptions()
{
	$s = function ($id, $status, $next, $extra = array()) {
		return array_merge(array('id' => $id, 'user_id' => 7, 'product_name' => 'Box ' . $id, 'amount' => 14950, 'currency' => 'TRY',
			'status' => $status, 'next_charge_at' => $next, 'retry_count' => 0, 'card_last4' => '', 'last_kind' => '', 'last_at' => 0,
			'renewal_kind' => '', 'renewal_detail' => '', 'price_pending' => null), $extra);
	};
	return array(
		$s(4, 'active', 4000000000, array('product_name' => 'Coffee & Tea', 'card_last4' => '4242', 'last_kind' => 'renewed', 'last_at' => 1799000000,
			'price_pending' => array('date' => '2027-01-01', 'amount' => 15900))),
		$s(3, 'paused', 4000500000, array('last_kind' => 'status_paused', 'last_at' => 1799100000)),
		$s(2, 'past_due', 4000000000, array('retry_count' => 1, 'renewal_kind' => 'confirm_needed', 'renewal_detail' => 'https://pay.example/c?x=1&y=2',
			'last_kind' => 'confirm_needed')),
		$s(1, 'cancelled', 4001000000, array('last_kind' => 'status_cancelled')),
	);
}

// The member's store credit as pg_credit_account_view() gives it: an open
// card spent on two orders (one without a view order page), a used one and
// an expired one; points enough to convert.
function account_blocks_test_credit_view()
{
	$use = function ($no, $url) {
		return array('order_id' => 1, 'order_number' => $no, 'order_date' => 1799000000, 'amount' => 1500,
			'amount_info' => '₺15,00', 'date_info' => '14.10.2026', 'view_url' => $url);
	};
	$card = function ($id, $state, $label, $reason, $last, $uses) {
		return array('id' => $id, 'kind' => 'manual', 'kind_label' => 'Manual', 'reason' => $reason, 'amount' => 5000, 'balance' => 3500,
			'amount_info' => '₺50,00', 'balance_info' => '₺35,00', 'last_day' => '', 'last_day_info' => $last, 'state' => $state,
			'state_label' => $label, 'uses' => $uses);
	};
	return array(
		'shown' => true, 'balance' => 3500, 'balance_info' => '₺35,00',
		'cards' => array(
			$card(6, 'open', 'Open', 'Late <delivery>', '31.12.2026', array($use('1042', '/order?id=1042&a=1'), $use('1041<b>', ''))),
			$card(5, 'used', 'Used', '', '', array()),
			$card(4, 'expired', 'Expired', '', '01.01.2026', array()),
		),
		'convert' => array('enabled' => true, 'shown' => true, 'points' => 1200, 'minimum' => 100, 'url' => '/s/convert_reward_points.php',
			'token_field' => '<input type="hidden" name="token" value="abc">', 'send_to' => '/account', 'value_info' => '&#8378;12,00'),
	);
}

// The subscriptions and store credit sections built from their rows print
// what development printed.
function test_account_blocks_subscription_credit_sections_unchanged()
{
	$rows = account_blocks_test_subscriptions();
	$old = account_blocks_test_subscriptions_as_development_printed($rows, '/s/subscription_action.php', '/account', 'tok"x');
	pg_assert_contains('Coffee &amp; Tea', $old, 'the fixture reaches the subscriptions');
	pg_assert_contains('Confirm the payment', $old, 'and the confirmation link');
	pg_assert_same($old, pg_subscription_customer_section_html($rows, '/s/subscription_action.php', '/account', 'tok"x'), 'subscriptions, byte for byte');
	pg_assert_same('', pg_subscription_customer_section_html(array(), '/s/subscription_action.php', '/account', 'tok'), 'no subscription, nothing');

	$view = account_blocks_test_credit_view();
	$old = account_blocks_test_credit_as_development_printed($view);
	pg_assert_contains('pg_sw_reward_points_convert', $old, 'the fixture reaches the conversion form');
	pg_assert_same($old, pg_credit_account_section_html($view), 'store credit, byte for byte');
	$view['convert']['shown'] = false;
	pg_assert_same(account_blocks_test_credit_as_development_printed($view), pg_credit_account_section_html($view), 'store credit without the form');
	$view['cards'] = array();
	pg_assert_same(account_blocks_test_credit_as_development_printed($view), pg_credit_account_section_html($view), 'store credit without a card');
	pg_assert_same('', pg_credit_account_section_html(array('shown' => false)), 'nothing to show');
}

// The opened subscriptions and store credit say what the sections say; the
// forms are the sections' own, with the form token.
function test_account_blocks_subscription_credit_parts()
{
	$view = pg_subscription_customer_view_rows(account_blocks_test_subscriptions(), '/s/subscription_action.php', '/account', 'tok"x');
	$view[0]['address'] = 'Delivery address: Ada, Lyon';
	$view[0]['address_note'] = 'Back to the first one';
	$old = pg_subscription_customer_view_html($view);
	$new = account_blocks_test_draw('subscriptions', pg_sw_list_account_subscription_rows(7, $view), array('has_subscriptions' => true));
	pg_assert_same(account_blocks_test_text($old), account_blocks_test_text($new), 'subscriptions: the same words');
	preg_match_all('/class="([^"]*)"/', $old, $m);
	foreach (array_unique($m[1]) as $class) {
		pg_assert_contains('class="' . $class . '"', $new, 'class ' . $class);
	}
	pg_assert_same(substr_count($old, '<form method="post"'), substr_count($new, '<form method="post"'), 'every action form');
	pg_assert_same(substr_count($old, 'name="token" value="tok&quot;x"'), substr_count($new, 'name="token" value="tok&quot;x"'), 'each with the form token, escaped once');
	pg_assert_contains('href="https://pay.example/c?x=1&amp;y=2"', $new, 'the confirmation link escaped once');
	pg_assert_contains('>Coffee &amp; Tea</span>', $new, 'the name escaped once');
	pg_assert_same('', trim(account_blocks_test_draw('subscriptions', pg_sw_list_account_subscription_rows(7, array()), array('has_subscriptions' => false))),
		'nothing without a subscription');

	$credit = account_blocks_test_credit_view();
	$old = pg_credit_account_section_html($credit);
	$rows = pg_sw_list_account_credit_rows(7, $credit['cards']);
	$flags = array('has_store_credit' => true, 'has_store_credit_cards' => true);
	$new = account_blocks_test_draw('store_credit', $rows, $flags, array('store_credit_convert' => pg_credit_account_convert_html($credit['convert'])),
		array('__store_credit_balance' => h($credit['balance_info'])));
	pg_assert_same(account_blocks_test_text($old), account_blocks_test_text($new), 'store credit: the same words');
	preg_match_all('/class="([^"]*)"/', $old, $m);
	foreach (array_unique($m[1]) as $class) {
		// A use's date and amount add ms-1 (the canvas draws no white space).
		pg_assert_contains('class="' . $class, $new, 'class ' . $class);
	}
	pg_assert_contains('<input type="hidden" name="token" value="abc">', $new, 'the conversion form keeps its token');
	pg_assert_contains('href="/order?id=1042&amp;a=1"', $new, 'the order link escaped once');
	pg_assert_contains('Late &lt;delivery&gt;', $new, 'the reason escaped once');
	$credit['convert']['shown'] = false;
	$credit['cards'] = array();
	$old = pg_credit_account_section_html($credit);
	$new = account_blocks_test_draw('store_credit', pg_sw_list_account_credit_rows(7, array()), array('has_store_credit' => true, 'has_store_credit_cards' => false),
		array('store_credit_convert' => ''), array('__store_credit_balance' => h($credit['balance_info'])));
	pg_assert_same(account_blocks_test_text($old), account_blocks_test_text($new), 'balance alone');
	pg_assert_same(false, strpos($new, '<form'), 'no form without points enough');
}

// Tickets: one order with valid tickets, one whose tickets are used up.
function account_blocks_test_tickets()
{
	return array(
		array('order_number' => '1042', 'date' => '18.11.2026', 'titles' => 'Jazz & Blues', 'count' => 4, 'count_label' => '4 tickets',
			'valid' => 4, 'state_label' => '4 valid', 'tone' => 'success', 'url' => '/tickets.php?o=1&t=a'),
		array('order_number' => '1041<b>', 'date' => '02.10.2026', 'titles' => 'Autumn concert', 'count' => 1, 'count_label' => '1 ticket',
			'valid' => 0, 'state_label' => 'None valid', 'tone' => 'secondary', 'url' => '/tickets.php?o=2&t=b'),
	);
}

// Requests in each state, answered and not.
function account_blocks_test_requests($proven = array(9, 8, 7))
{
	$row = function ($id) use ($proven) {
		return array('id' => $id, 'proven' => in_array($id, $proven, true), 'created_at' => 1700000000, 'last_in_at' => 1700000000);
	};

	return pg_support_request_account_view(array(
		array('subject' => 'Broken <b>mug</b> & lid', 'status' => 'waiting', 'last_out_at' => 1700049600) + $row(9),
		array('subject' => 'My address', 'status' => 'open', 'last_out_at' => 0) + $row(8),
		array('subject' => 'Late parcel', 'status' => 'closed', 'last_out_at' => 1700049600) + $row(7),
	), str_repeat('k', 64), '/support_request.php', 'd.m.Y');
}

// The opened tickets and requests say what the sections say, in their classes.
function test_account_blocks_ticket_request_parts()
{
	$tickets = account_blocks_test_tickets();
	$requests = account_blocks_test_requests();
	pg_assert_same(3, count($requests), 'the fixture reaches the requests');
	foreach (array(
		'tickets' => array(pg_event_tickets_account_html($tickets), pg_sw_list_account_ticket_rows(7, $tickets), pg_sw_list_account_ticket_rows(7, array())),
		'requests' => array(pg_support_request_account_html($requests), pg_sw_list_account_request_rows(7, $requests), pg_sw_list_account_request_rows(7, array())),
	) as $section => $case) {
		list($old, $rows, $none) = $case;
		$new = account_blocks_test_draw($section, $rows, array('has_' . $section => true));
		pg_assert_same(account_blocks_test_text($old), account_blocks_test_text($new), $section . ': the same words');
		preg_match_all('/class="([^"]*)"/', $old, $m);
		foreach (array_unique($m[1]) as $class) {
			pg_assert_same(substr_count($old, 'class="' . $class . '"'), substr_count($new, 'class="' . $class . '"'), $section . ': class ' . $class);
		}
		preg_match_all('/href="[^"]*"/', $old, $m);
		foreach ($m[0] as $href) {
			pg_assert_contains($href, $new, $section . ': the link, escaped once');
		}
		pg_assert_same('', trim(account_blocks_test_draw($section, $none, array('has_' . $section => false))), $section . ': nothing without a row');
	}
	pg_assert_contains('Broken &lt;b&gt;mug&lt;/b&gt; &amp; lid', $new, 'the subject escaped once');
}

// The request rows carry the view's words, raw.
function test_account_blocks_request_rows()
{
	$rows = pg_sw_list_account_request_rows('7', account_blocks_test_requests());
	pg_assert_same(array(7), array_keys($rows['account.requests']), 'filed under the account');
	$rows = $rows['account.requests'][7];
	pg_assert_same(array_column(pg_sw_list_sources()['account.requests']['tokens'], 0), array_keys($rows[0]), 'exactly the source\'s tokens');
	pg_assert_same(array('#T9', '#T8', '#T7'), array_column($rows, '__request_number'));
	pg_assert_same('Broken <b>mug</b> & lid', $rows[0]['__request_subject'], 'raw, escaped once by the pass');
	pg_assert_same(array('15.11.2023', '', '15.11.2023'), array_column($rows, '__request_last_answer'));
	pg_assert_same(array('waiting', 'open', 'closed'), array_column($rows, '__request_state'));
	pg_assert_same(array('warning', 'success', 'secondary'), array_column($rows, '__request_tone'));
}

// The member's requests are filed with the family's other rows, for the
// member they were read for only, on a site without a shop too.
function test_account_blocks_requests_filed_with_the_account_rows()
{
	$view = account_blocks_test_requests();
	pg_support_request_account_shown(71, $view);
	$rows = pg_sw_list_account_rows('71', array(), '', 'd.m.Y');
	pg_assert_same(array('account.orders', 'account.requests', 'account.referrals'), array_keys($rows));
	pg_assert_same(pg_sw_list_account_request_rows(71, $view)['account.requests'], $rows['account.requests']);
	pg_assert_same(array(72 => array()), pg_sw_list_account_rows(72, array(), '', 'd.m.Y')['account.requests'], 'another member sees none of them');
	pg_support_request_account_shown(71, array());
	pg_assert_same(array(71 => array()), pg_sw_list_account_rows(71, array(), '', 'd.m.Y')['account.requests'], 'the last read counts');
}

// The editor builds the same two parts and draws both sections as the site.
function test_account_blocks_ticket_request_twins()
{
	$tickets = account_blocks_test_tickets();
	$requests = account_blocks_test_requests();
	$drawn = account_blocks_test_run('[_sdAccountPart("tickets"), _sdAccountPart("requests"), '
		. '_sdAccountTicketsHtml(' . json_encode(pg_sw_list_account_ticket_rows(7, $tickets)['account.tickets'][7]) . '), '
		. '_sdAccountRequestsHtml(' . json_encode(pg_sw_list_account_request_rows(7, $requests)['account.requests'][7]) . ')]');
	if ($drawn === null) {
		return;
	}
	pg_assert_true(pg_acct_part('tickets') !== array(), 'the tickets open');
	pg_assert_true(pg_acct_part('requests') !== array(), 'the requests open');
	pg_assert_same(json_decode(json_encode(pg_acct_part('tickets')), true), $drawn[0], 'the tickets part');
	pg_assert_same(json_decode(json_encode(pg_acct_part('requests')), true), $drawn[1], 'the requests part');
	pg_assert_same(pg_event_tickets_account_html($tickets), $drawn[2], 'the tickets section');
	pg_assert_same(pg_support_request_account_html($requests), $drawn[3], 'the requests section');
}

// An account whose address is not proven: the opened list says what the
// section says, without a link, and the editor draws the section as the site.
function test_account_blocks_requests_without_links()
{
	$requests = account_blocks_test_requests(array());
	$note = 'Sent to a***@example.com & kept.';
	$section = pg_support_request_account_html($requests, $note);
	$tree = array('type' => 'root', 'props' => array(), 'children' => pg_acct_part('requests'));
	pg_support_request_account_unlink($tree, $note);
	$opened = account_blocks_test_draw('requests', pg_sw_list_account_request_rows(7, $requests), array('has_requests' => true), array(), array(), $tree);
	pg_assert_same(account_blocks_test_text($section), account_blocks_test_text($opened), 'the same words');
	foreach (array('<a', 'href', 'list-group-item-action') as $absent) {
		pg_assert_false(strpos($section . $opened, $absent) !== false, 'nothing to press: ' . $absent);
	}
	pg_assert_same(2, substr_count($opened, lang('Answered by e-mail')), 'the two that were answered');
	$drawn = account_blocks_test_run('_sdAccountRequestsHtml(' . json_encode(pg_sw_list_account_request_rows(7, $requests)['account.requests'][7]) . ', ' . json_encode($note) . ')');
	if ($drawn !== null) {
		pg_assert_same($section, $drawn, 'the twin');
	}
}

// One request with its link beside others without: the opened list, whose
// button and whose row with a condition of its own follow each request.
function test_account_blocks_requests_some_with_links()
{
	$requests = account_blocks_test_requests(array(7));
	$rows = pg_sw_list_account_request_rows(7, $requests);
	$section = pg_support_request_account_html($requests, 'The sentence');
	$tree = array('type' => 'root', 'props' => array(), 'children' => pg_acct_part('requests'));
	pg_support_request_account_unlink($tree, 'The sentence');
	$opened = account_blocks_test_draw('requests', $rows, array('has_requests' => true), array(), array(), $tree);

	pg_assert_same(account_blocks_test_text($section), account_blocks_test_text($opened), 'the same words');
	foreach (array('section' => $section, 'opened' => $opened) as $label => $html) {
		pg_assert_same(1, substr_count($html, '<a '), $label . ': one link');
		pg_assert_same(1, substr_count($html, 'support_request.php'), $label);
		pg_assert_contains('?c=7&amp;t=', $html, $label);
		pg_assert_same(1, substr_count($html, lang('Answered by e-mail')), $label . ': the answered one without a link');
	}

	$bound = array('_bindings' => array('href' => '__request_url'));
	$tree = array('type' => 'root', 'props' => array(), 'children' => pg_acct_part('requests'));
	$row = array('type' => 'semantic', 'props' => array('tag' => 'a', 'text' => 'Mine') + pg_sw_part_when('__request_last_answer', 'not_empty'), 'children' => array());
	$row['props']['_bindings'] += $bound['_bindings'];
	$any = $row;
	$any['props']['text'] = 'Either';
	$any['props']['_bindParams']['show_if']['join'] = 'any';
	$tree['children'][0]['children'][0]['children'] = array($row, $any, array('type' => 'semantic', 'props' => array('tag' => 'button', 'text' => 'Go') + $bound, 'children' => array()));
	pg_support_request_account_unlink($tree, 'The sentence');
	$opened = account_blocks_test_draw('requests', $rows, array('has_requests' => true), array(), array(), $tree);

	foreach (array('Mine' => 2, 'Either' => 2, 'Go' => 1) as $word => $count) {
		pg_assert_same($count, substr_count($opened, $word), $word);
	}
	pg_assert_same(2, substr_count($opened, '<a '), 'the links of the one request');
	$drawn = account_blocks_test_run('_sdAccountRequestsHtml(' . json_encode($rows['account.requests'][7]) . ', "The sentence")');
	if ($drawn !== null) {
		pg_assert_same($section, $drawn, 'the twin');
	}
}

// The list is known to the editor, with a card, a second row and a starter.
function test_account_blocks_request_wiring()
{
	$js = account_blocks_test_source();
	$from = (int) strpos($js, "\n        'account.requests': {");
	pg_assert_true($from > 0, 'the editor knows the list');
	$block = substr($js, $from, (int) strpos($js, "\n        },", $from) - $from);
	foreach (pg_sw_list_sources()['account.requests']['tokens'] as $pair) {
		pg_assert_contains("['" . $pair[0] . "',", $block, 'the editor offers ' . $pair[0]);
		pg_assert_contains("\n        " . $pair[0] . ':', $js, 'a sample of ' . $pair[0]);
	}
	pg_assert_contains("\n        'account.requests': [", $js, 'a second sample row');
	pg_assert_contains("extra: { listSource: 'account.requests' }", $js, 'in the palette');
	pg_assert_contains("if (source === 'account.requests') return _sdAccountPart('requests')[0];", $js, 'a new list is the part');
	pg_assert_contains("if (source === 'account.tickets') return _sdAccountPart('tickets')[1];", $js);
	pg_assert_contains("'l:account.requests': {", $js, 'found by its words');
	$account = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_support_requests.php');
	pg_assert_contains('pg_support_request_account_shown($user_id, $view);', $account, 'the account read hands its rows on');
}

// The referral part of a member in one state; a friend's name needs escaping.
function account_blocks_test_referral($reason, $rows = true, $smallest = '$20.00')
{
	$link = ($reason === 'ready') ? 'https://shop.example/?a=R7-AB&x=1' : '';

	return array(
		'reason'        => $reason,
		'link'          => $link,
		'share'         => pg_referral_share_links($link, 'Tea & cups'),
		'reward_info'   => '$5.00',
		'smallest_info' => $smallest,
		'view'          => array('rows' => $rows ? array(
			array('friend' => 'A. <K>', 'date' => '18.11.2026', 'state' => 'rewarded', 'state_label' => 'Rewarded', 'tone' => 'success', 'amount_info' => '$5.00'),
			array('friend' => 'M. Y.', 'date' => '02.10.2026', 'state' => 'taken_back', 'state_label' => 'Taken back', 'tone' => 'secondary', 'amount_info' => '$5.00'),
		) : array(), 'rewarded' => 1, 'taken_back' => 1, 'earned' => 500, 'earned_info' => '$5.00'),
	);
}

// The referral section as development printed it.
function account_blocks_test_referral_as_development_printed(array $part)
{
	$reason = (string) ($part['reason'] ?? 'hidden');

	if (!in_array($reason, array('ready', 'no_order', 'affiliate'), true)) {
		return '';
	}

	$html = '<div class="pg-sw-referral">';

	if ($reason === 'ready') {
		$html .= '<p class="mb-2">' . h(lang(array('string' => 'Share your link. When a friend\'s first order is complete, you earn {var:1} in store credit.',
			'vars' => array((string) $part['reward_info']))));

		if ((string) ($part['smallest_info'] ?? '') !== '') {
			$html .= ' ' . h(lang(array('string' => 'The order must be at least {var:1}.', 'vars' => array((string) $part['smallest_info']))));
		}

		// Copy selects the box first, so a browser without the clipboard
		// API still leaves the link ready to copy by hand.
		$html .= '</p><div class="input-group mb-2">'
			. '<input type="text" id="pg_sw_referral_link" class="form-control" value="' . h($part['link']) . '" readonly aria-label="' . h(lang('Your referral link')) . '" onclick="this.select()">'
			. '<button type="button" class="btn btn-outline-primary" data-pg-done="' . h(lang('Copied')) . '"'
			. ' onclick="var i=document.getElementById(\'pg_sw_referral_link\');i.select();var b=this,d=function(){b.textContent=b.getAttribute(\'data-pg-done\');},o=function(){i.select();if(document.execCommand(\'copy\')){d();}};if(navigator.clipboard){navigator.clipboard.writeText(i.value).then(d,o);}else{o();}">'
			. h(lang('Copy')) . '</button></div>';

		if (!empty($part['share'])) {
			$html .= '<div class="d-flex flex-wrap gap-2 mb-3">';

			foreach ($part['share'] as $share) {
				$html .= '<a href="' . h($share['url']) . '" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener nofollow">' . h($share['label']) . '</a>';
			}

			$html .= '</div>';
		}
	} elseif ($reason === 'no_order') {
		$html .= '<p class="mb-3 text-body-secondary">' . h(lang('You can refer friends once you have a completed order.')) . '</p>';
	} else {
		$html .= '<p class="mb-3 text-body-secondary">' . h(lang('As an affiliate, share your affiliate link instead: it earns you commission.')) . '</p>';
	}

	$view = (array) ($part['view'] ?? array());

	if (empty($view['rows'])) {
		return $html . ($reason === 'ready' ? '<p class="small text-body-secondary mb-0">' . h(lang('No referrals yet.')) . '</p>' : '') . '</div>';
	}

	// Each total stays whole and the two wrap as items: a separator between
	// them was left hanging at a line end on a phone.
	$html .= '<p class="mb-2 d-flex flex-wrap column-gap-3">'
		. '<span class="text-nowrap">' . h(lang(array('string' => 'Rewards earned: {var:1}', 'vars' => array((int) $view['rewarded'])))) . '</span>'
		. '<span class="text-nowrap">' . h(lang(array('string' => 'Store credit earned: {var:1}', 'vars' => array((string) $view['earned_info'])))) . '</span></p>'
		. '<div class="list-group pg-sw-referrals">';

	foreach ($view['rows'] as $row) {
		$html .= '<div class="list-group-item d-flex justify-content-between align-items-center gap-2">'
			. '<span><span class="fw-semibold">' . h($row['friend']) . '</span>'
			. '<span class="text-body-secondary small ms-2">' . h($row['date']) . '</span></span>'
			. '<span><span class="me-2">' . h($row['amount_info']) . '</span>'
			. '<span class="badge text-bg-' . h($row['tone']) . '">' . h($row['state_label']) . '</span></span>'
			. '</div>';
	}

	return $html . '</div></div>';
}

// The opened referral part drawn as the widget draws it.
function account_blocks_test_referral_draw($part)
{
	$open = pg_referral_account_open($part);
	$values = array();
	foreach ($open['links'] as $token => $value) {
		$values[$token] = h($value);
	}

	return account_blocks_test_draw('referral', pg_sw_list_account_referral_rows(7, $part['view']['rows']),
		array('has_referral' => true, 'can_refer' => ($part['reason'] === 'ready')) + $open['flags'],
		array('referral_link' => $open['link_box']), $values);
}

// The opened referral says what the section says, in its classes, whatever
// the member is told: the link, why there is none, no referral yet.
function test_account_blocks_referral_part()
{
	foreach (array(
		'ready'           => account_blocks_test_referral('ready'),
		'no smallest'     => account_blocks_test_referral('ready', true, ''),
		'ready, none yet' => account_blocks_test_referral('ready', false),
		'no order'        => account_blocks_test_referral('no_order', false),
		'no order, rows'  => account_blocks_test_referral('no_order'),
		'affiliate'       => account_blocks_test_referral('affiliate', false),
		'affiliate, rows' => account_blocks_test_referral('affiliate'),
	) as $name => $part) {
		$old = pg_referral_account_html($part);
		pg_assert_same(account_blocks_test_referral_as_development_printed($part), $old, $name . ': the section unchanged');
		$new = account_blocks_test_referral_draw($part);
		pg_assert_same(account_blocks_test_text($old), account_blocks_test_text($new), $name . ': the same words');
		preg_match_all('/class="([^"]*)"/', $old, $m);
		foreach (array_unique($m[1]) as $class) {
			pg_assert_same(substr_count($old, 'class="' . $class . '"'), substr_count($new, 'class="' . $class . '"'), $name . ': class ' . $class);
		}
		preg_match_all('/href="[^"]*"/', $old, $m);
		foreach ($m[0] as $href) {
			pg_assert_contains($href, $new, $name . ': the share link, escaped once');
		}
		pg_assert_same(substr_count($old, 'rel="noopener nofollow"'), substr_count($new, 'rel="noopener nofollow"'), $name . ': rel');
		pg_assert_same(substr_count($old, 'target="_blank"'), substr_count($new, 'target="_blank"'), $name . ': target');
	}
	$new = account_blocks_test_referral_draw(account_blocks_test_referral('ready'));
	pg_assert_contains(pg_referral_account_link_html('https://shop.example/?a=R7-AB&x=1'), $new, 'the link box and its Copy script as the section prints them');
	pg_assert_same(1, preg_match('#credit\.</span>\s*<span[^>]*> The order must be at least#', $new), 'a space between the two sentences');
	pg_assert_contains('A. &lt;K&gt;', $new, 'the friend escaped once');
	$none = account_blocks_test_referral_draw(account_blocks_test_referral('hidden', false));
	pg_assert_same(false, strpos($none, 'pg_sw_referral_link'), 'no link box without a link');
	pg_assert_same('', trim(account_blocks_test_draw('referral', array(), array('has_referral' => false))), 'nothing while the programme is off');
}

// The rows carry the view's words, raw, and are filed with the account's
// other lists for the member they were read for only.
function test_account_blocks_referral_rows()
{
	$part = account_blocks_test_referral('ready');
	$rows = pg_sw_list_account_referral_rows('7', $part['view']['rows']);
	pg_assert_same(array(7), array_keys($rows['account.referrals']), 'filed under the account');
	$row = $rows['account.referrals'][7][0];
	pg_assert_same(array_column(pg_sw_list_sources()['account.referrals']['tokens'], 0), array_keys($row), 'exactly the source\'s tokens');
	pg_assert_same('A. <K>', $row['__referral_friend'], 'raw, escaped once by the pass');
	pg_referral_account_shown(73, $part['view']['rows']);
	$filed = pg_sw_list_account_rows(73, array(), '', 'd.m.Y');
	pg_assert_same($rows['account.referrals'][7], $filed['account.referrals'][73]);
	pg_assert_same(array(74 => array()), pg_sw_list_account_rows(74, array(), '', 'd.m.Y')['account.referrals'], 'another member sees none of them');
	pg_referral_account_shown(73, array());
}

// The editor builds the same part and draws the section as the site does.
function test_account_blocks_referral_twins()
{
	$part = account_blocks_test_referral('ready');
	$labels = array_column($part['share'], 'label');
	$drawn = account_blocks_test_run('[_sdAccountPart("referral"), _sdAccountReferralHtml(' . json_encode(array(
		'link' => $part['link'], 'reward' => $part['reward_info'], 'smallest' => $part['smallest_info'], 'count' => '1', 'earned' => $part['view']['earned_info'],
		'share' => array_map(function ($s) { return array($s['label'], $s['url']); }, $part['share']),
	)) . ', ' . json_encode(pg_sw_list_account_referral_rows(7, $part['view']['rows'])['account.referrals'][7]) . ')]');
	pg_assert_same(4, count($labels), 'the four share links');
	if ($drawn === null) {
		return;
	}
	pg_assert_true(pg_acct_part('referral') !== array(), 'the referral opens');
	pg_assert_same(json_decode(json_encode(pg_acct_part('referral')), true), $drawn[0], 'the part');
	// The canvas box is inert: it runs no Copy script.
	$old = preg_replace('/ onclick="[^"]*"/', '', pg_referral_account_html($part));
	pg_assert_same(str_replace('&#039;', "'", $old), $drawn[1], 'the section');
}

// The list, the values and the conditions are known to the editor.
function test_account_blocks_referral_wiring()
{
	$js = account_blocks_test_source();
	$from = (int) strpos($js, "\n        'account.referrals': {");
	pg_assert_true($from > 0, 'the editor knows the list');
	$block = substr($js, $from, (int) strpos($js, "\n        },", $from) - $from);
	foreach (pg_sw_list_sources()['account.referrals']['tokens'] as $pair) {
		pg_assert_contains("['" . $pair[0] . "',", $block, 'the editor offers ' . $pair[0]);
		pg_assert_contains("\n        " . $pair[0] . ':', $js, 'a sample of ' . $pair[0]);
	}
	$open = pg_referral_account_open(account_blocks_test_referral('ready'));
	foreach (array_keys($open['links']) as $token) {
		pg_assert_contains("\n            ['" . $token . "',", $js, 'the editor offers ' . $token);
		pg_assert_same(1, preg_match('/[\s{]' . $token . ': /', $js), 'a sample of ' . $token);
	}
	foreach (array_keys($open['flags']) as $flag) {
		pg_assert_contains("\n            ['" . $flag . "',", $js, 'the editor offers ' . $flag);
	}
	pg_assert_contains("\n        'account.referrals': [", $js, 'a second sample row');
	pg_assert_contains("extra: { listSource: 'account.referrals' }", $js, 'in the palette');
	pg_assert_contains("'l:account.referrals': {", $js, 'found by its words');
	pg_assert_contains("out.push(['referral_link',", $js, 'the link box is a section');
	$defaults = _pg_my_account_extras(false);
	pg_assert_same(array(), array_diff_key($open['links'], $defaults['links']), 'signed out, every value is there and empty');
	pg_assert_same(array(), array_diff_key($open['flags'], $defaults['flags']), 'signed out, every condition is known');
	pg_assert_same('', $defaults['sections']['referral_link']);
}

// The list rows carry the views' words, raw; the uses under their card.
function test_account_blocks_subscription_credit_rows()
{
	$view = pg_subscription_customer_view_rows(account_blocks_test_subscriptions(), '/s/subscription_action.php', '/account', 'tok');
	pg_assert_same(array('success', 'secondary', 'warning', 'secondary'), array_column($view, 'tone'), 'the badge tone by status');
	pg_assert_same('149.50 TRY', $view[0]['amount'], 'the amount from minor units');
	pg_assert_same('', $view[3]['actions_html'], 'a cancelled row offers nothing');
	pg_assert_contains('value="resume"', $view[1]['actions_html'], 'a paused row resumes');
	$rows = pg_sw_list_account_subscription_rows(7, $view)['account.subscriptions'][7];
	pg_assert_same('Coffee & Tea', $rows[0]['__subscription_product'], 'raw, escaped once by the pass');
	pg_assert_same(true, isset(pg_sw_raw_token_keys()['__subscription_actions_html']), 'the forms are markup');
	$credit = pg_sw_list_account_credit_rows(7, account_blocks_test_credit_view()['cards']);
	pg_assert_same(array('success', 'secondary', 'warning'), array_column($credit['account.store_credit'][7], '__credit_tone'));
	pg_assert_same(array('1', '', ''), array_column($credit['account.store_credit'][7], '__credit_has_uses'));
	pg_assert_same(array(6, 5, 4), array_keys($credit['account.store_credit_uses']), 'the uses keyed by card');
	pg_assert_same(array('1042', '1041<b>'), array_column($credit['account.store_credit_uses'][6], '__credit_use_order_no'));
}

// The sections built from the rows print what development printed.
function test_account_blocks_sections_unchanged()
{
	$orders = account_blocks_test_orders();
	$fmt = pg_sw_default_date_format('date');
	foreach (array('/order', '') as $view) {
		$rows = pg_sw_list_account_rows(0, $orders, $view, $fmt);
		pg_assert_same(account_blocks_test_history_as_development_printed($orders, $view, $fmt),
			pg_acct_order_history_html($rows['account.orders'][0], $view !== '', array_column($orders, 'total')), 'order history, view page "' . $view . '"');
	}
	$now = 0;
	$bookings = account_blocks_test_bookings($now);
	$old = account_blocks_test_bookings_as_development_printed($bookings, $now);
	pg_assert_contains('Cut &amp; Style', $old, 'the fixture reaches the bookings');
	pg_assert_same($old, pg_booking_customer_section_html($bookings, $now), 'bookings, byte for byte');
	pg_assert_same('', pg_booking_customer_section_html(array(), $now), 'no booking, nothing');
}

// What an exchange still has to be paid stands under the total.
function test_account_blocks_history_says_what_is_left_to_pay()
{
	$orders = account_blocks_test_orders();
	$rows = pg_sw_list_account_rows(0, $orders, '/order', pg_sw_default_date_format('date'))['account.orders'][0];
	$totals = array_column($orders, 'total');
	$html = pg_acct_order_history_html($rows, true, $totals, array('<4> to pay'));

	pg_assert_same(1, substr_count($html, '<span class="d-block small text-body-secondary">&lt;4&gt; to pay</span></span></a>'));
	pg_assert_same(pg_acct_order_history_html($rows, true, $totals), pg_acct_order_history_html($rows, true, $totals, array('', '')), 'nothing where nothing is open');
}

// The opened parts, drawn with their lists, say what the sections say.
function test_account_blocks_parts_print_the_sections_words()
{
	$orders = account_blocks_test_orders();
	$rows = pg_sw_list_account_rows(7, $orders, '/order', pg_sw_default_date_format('date'));
	$old = pg_acct_order_history_html($rows['account.orders'][7], true, array_column($orders, 'total'));
	$new = account_blocks_test_draw('order_history', $rows, array());
	pg_assert_same(account_blocks_test_text($old), account_blocks_test_text($new), 'order history: the same words');
	pg_assert_contains('href="/order?id=42"', $new, 'a link to the order');
	pg_assert_contains('>1041&lt;b&gt;</span>', $new, 'the number escaped once');
	pg_assert_same(2, substr_count($new, 'list-group-item-action'), 'links while the site has a view order page');
	$plain = account_blocks_test_draw('order_history', pg_sw_list_account_rows(7, $orders, '', pg_sw_default_date_format('date')), array());
	pg_assert_same(0, substr_count($plain, 'list-group-item-action'), 'plain items without one');
	pg_assert_same(2, substr_count($plain, '<div class="list-group-item d-flex justify-content-between align-items-center"'), 'one plain item per order');

	// Bookings with their manage pages (the sandbox has no booking page).
	$view = array(
		'upcoming' => array(
			array('id' => 2, 'service' => 'Colour', 'status' => 'requested', 'status_label' => 'Requested', 'tone' => 'warning', 'details' => 'Mon 10:00 – 11:00',
				'manage_url' => '/b?id=2&t=x', 'manage_label' => 'View booking', 'ics_url' => '/b?id=2&t=x&ics=1'),
			array('id' => 1, 'service' => 'Cut & Style', 'status' => 'confirmed', 'status_label' => 'Confirmed', 'tone' => 'success', 'details' => 'Tue 9:00 · Ana',
				'manage_url' => '/b?id=1&t=y', 'manage_label' => 'Change or cancel', 'ics_url' => '/b?id=1&t=y&ics=1'),
		),
		'past' => array(
			array('id' => 3, 'service' => 'Cut', 'status' => 'done', 'status_label' => 'Done', 'tone' => 'secondary', 'details' => 'Sun 9:00 · Ana',
				'manage_url' => '', 'manage_label' => '', 'ics_url' => ''),
		),
	);
	$old = pg_booking_customer_view_html($view);
	$new = account_blocks_test_draw('bookings', pg_sw_list_account_booking_rows(7, $view), array('has_upcoming_bookings' => true, 'has_past_bookings' => true));
	pg_assert_same(account_blocks_test_text($old), account_blocks_test_text($new), 'bookings: the same words');
	preg_match_all('/class="([^"]*)"/', $old, $m);
	foreach (array_unique($m[1]) as $class) {
		pg_assert_contains('class="' . $class . '"', $new, 'class ' . $class);
	}
	pg_assert_contains('href="/b?id=1&amp;t=y&amp;ics=1"', $new, 'the calendar link escaped once');
	pg_assert_same(4, substr_count($new, 'rel="nofollow"'), 'the manage links keep rel nofollow');
	$upcoming = account_blocks_test_draw('bookings', pg_sw_list_account_booking_rows(7, array('upcoming' => $view['upcoming'], 'past' => array())),
		array('has_upcoming_bookings' => true, 'has_past_bookings' => false));
	pg_assert_same(false, strpos($upcoming, 'Past'), 'no past heading without past bookings');
	pg_assert_same(array(), pg_acct_part('store_credit_convert'), 'the conversion form stays a section');
}

// The booking rows carry the view's words; each list under the member.
function test_account_blocks_booking_rows()
{
	$now = 0;
	$view = pg_booking_customer_view_rows(account_blocks_test_bookings($now), $now);
	pg_assert_same(array(2, 1), array_column($view['upcoming'], 'id'), 'soonest first');
	pg_assert_same(array(4, 3), array_column($view['past'], 'id'), 'cancelled ones are past, latest first');
	pg_assert_same(array('warning', 'success'), array_column($view['upcoming'], 'tone'), 'the badge tone by status');
	$zone = pg_booking_message_context(array('id' => 0, 'end_at' => 0, 'status' => 'cancelled'))['zone'];
	pg_assert_true($zone !== '', 'the site has a time zone');
	foreach (array_merge($view['upcoming'], $view['past']) as $row) {
		pg_assert_true((bool) preg_match('/^\S+ [^·]*\d \(' . preg_quote($zone, '/') . '\)( · |$)/u', $row['details']),
			'the zone stands beside the time, before the staff: ' . $row['details']);
	}
	$rows = pg_sw_list_account_booking_rows(7, $view);
	pg_assert_same(array('account.upcoming_bookings', 'account.past_bookings'), array_keys($rows));
	pg_assert_same(array(7), array_keys($rows['account.upcoming_bookings']));
	pg_assert_same('Cut & Style', $rows['account.upcoming_bookings'][7][1]['__booking_service'], 'raw, escaped once by the pass');
	pg_assert_same(array('secondary', 'secondary'), array_column($rows['account.past_bookings'][7], '__booking_tone'));
}

// The editor builds the same parts and draws the sections as the site.
function test_account_blocks_twins()
{
	$orders = account_blocks_test_orders();
	$rows = pg_sw_list_account_rows(0, $orders, '/order', pg_sw_default_date_format('date'))['account.orders'][0];
	$totals = array_map('prepare_amount', array_column($orders, 'total'));
	$view = array('upcoming' => array(array('service' => 'Cut & Style', 'tone' => 'success', 'status_label' => 'Confirmed', 'details' => 'Tue · Ana',
		'manage_url' => '/b?id=1&t=y', 'manage_label' => 'Change or cancel', 'ics_url' => '/b?id=1&t=y&ics=1')),
		'past' => array(array('service' => 'Cut', 'tone' => 'secondary', 'status_label' => 'Done', 'details' => 'Sun', 'manage_url' => '', 'manage_label' => '', 'ics_url' => '')));
	$drawn = account_blocks_test_run('[_sdAccountPart("order_history"), _sdAccountPart("bookings"), _sdAccountPart("subscriptions"), '
		. '_sdAccountOrderHistoryHtml(' . json_encode($rows) . ', true, ' . json_encode($totals) . '), '
		. '_sdAccountOrderHistoryHtml(' . json_encode($rows) . ', false, ' . json_encode($totals) . '), '
		. '_sdAccountBookingsHtml(' . json_encode($view) . '), _sdAccountBookingsHtml({ upcoming: [], past: [] })]');
	if ($drawn === null) {
		return;
	}
	pg_assert_same(json_decode(json_encode(pg_acct_part('order_history')), true), $drawn[0], 'the order history part');
	pg_assert_same(json_decode(json_encode(pg_acct_part('bookings')), true), $drawn[1], 'the bookings part');
	pg_assert_same(json_decode(json_encode(pg_acct_part('subscriptions')), true), $drawn[2], 'the subscriptions part');
	pg_assert_same(pg_acct_order_history_html($rows, true, array_column($orders, 'total')), $drawn[3], 'order history, linked');
	pg_assert_same(pg_acct_order_history_html($rows, false, array_column($orders, 'total')), $drawn[4], 'order history, plain');
	pg_assert_same(pg_booking_customer_view_html($view), $drawn[5], 'bookings');
	pg_assert_same('', $drawn[6], 'no booking');

	$rows = account_blocks_test_subscriptions();
	$rows[0]['delivery'] = array('address' => 'Delivery address: Ada <b>, Lyon', 'address_note' => 'Gone & back', 'changeable' => true);
	$subs = pg_subscription_customer_view_rows($rows, '/s/subscription_action.php', '/account', 'tok');
	$credit = account_blocks_test_credit_view();
	$drawn = account_blocks_test_run('[_sdAccountPart("store_credit"), _sdAccountPart("store_credit_convert"), '
		. '_sdAccountSubscriptionsHtml(' . json_encode($subs) . '), _sdAccountSubscriptionsHtml([]), '
		. '_sdAccountStoreCreditHtml(' . json_encode($credit['balance_info']) . ', ' . json_encode(pg_credit_account_convert_html($credit['convert'])) . ', '
		. json_encode($credit['cards']) . '), _sdAccountStoreCreditHtml("x", "", []), '
		. '["active", "paused", "past_due", "cancelled"].map(_sdAccountSubscriptionActionsHtml), _sdAccountSubscriptionAddressHtml("Coffee & Tea")]');
	pg_assert_same(json_decode(json_encode(pg_acct_part('store_credit')), true), $drawn[0], 'the store credit part');
	pg_assert_same(array(), $drawn[1], 'the conversion form stays the section\'s');
	pg_assert_same(pg_subscription_customer_view_html($subs), $drawn[2], 'subscriptions');
	pg_assert_same('', $drawn[3], 'no subscription');
	$marks = account_blocks_test_run('["/ {var:1}", "of {var:1}", "#{var:1}", "−{var:1}", "Last day: {var:1}", "{var:1}"].map(_sdSentenceIsMark)');
	pg_assert_same(array(true, true, true, true, false, false), $marks, 'a mark glued to its value keeps one line on the canvas');
	pg_assert_same(pg_credit_account_section_html($credit), $drawn[4], 'store credit');
	pg_assert_same(pg_credit_account_section_html(array('shown' => true, 'balance_info' => 'x', 'cards' => array(), 'convert' => array())), $drawn[5], 'balance alone');
	// The canvas draws the forms without their hidden fields.
	foreach (array('active', 'paused', 'past_due', 'cancelled') as $i => $status) {
		$row = array('id' => 1, 'status' => $status, 'next_charge_at' => 4000000000);
		$site = preg_replace('/<input type="hidden"[^>]*>/', '', pg_subscription_customer_actions_html($row, '#', '/account', 'tok'));
		pg_assert_same($site, $drawn[6][$i], 'the forms of a ' . $status . ' row');
	}
	pg_assert_same(preg_replace('/href="[^"]*"/', 'href="#"', pg_subscription_address_account_html(array('changeable' => true), 4, 'Coffee & Tea', '#', '/account', 'tok')),
		$drawn[7], 'the link to the address form');
}

// The widget publishes the booking rows with the orders, the starter opens
// both parts, the section panel offers the button.
function test_account_blocks_wiring()
{
	$widgets = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains("+ pg_sw_list_account_booking_rows(\$values['account_id'], \$extras['bookings'])", $widgets);
	$account = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');
	pg_assert_contains("\$out['sections']['bookings'] = pg_booking_customer_view_html(\$out['bookings']);", $account);
	pg_assert_contains("'has_upcoming_bookings' => false, 'has_past_bookings' => false", $account);
	$js = account_blocks_test_source();
	pg_assert_contains("customName: _sdT('Order History') }, _sdAccountPart('order_history')),", $js);
	pg_assert_contains("customName: _sdT('My Bookings') }, _sdAccountPart('bookings')),", $js);
	pg_assert_contains("if (_sdAccountOpens(kind, section)) {", $js);
	pg_assert_contains("_sdOrderPreviewSectionToTree(selectedNode) || _sdAccountSectionToTree(selectedNode)", $js);
	pg_assert_contains("var _acSample = _sdAccountSectionSample(_sec, doc);", $js);
	pg_assert_contains("['has_upcoming_bookings', _sdT('The member has upcoming bookings')],", $js);
	pg_assert_contains("+ pg_sw_list_account_subscription_rows(\$values['account_id'], \$extras['subscriptions'])", $widgets);
	pg_assert_contains("+ pg_sw_list_account_credit_rows(\$values['account_id'], \$extras['store_credit']['cards'])", $widgets);
	pg_assert_contains("\$values['__store_credit_balance'] = h(\$extras['store_credit']['balance_info']);", $widgets);
	pg_assert_contains("\$out['sections']['subscriptions'] = pg_subscription_customer_view_html(\$out['subscriptions']);", $account);
	pg_assert_contains("\$out['sections']['store_credit_convert'] = pg_credit_account_convert_html(\$credit['convert']);", $account);
	pg_assert_contains("customName: _sdT('Store credit') }, _sdAccountPart('store_credit')),", $js);
	pg_assert_contains("['has_subscriptions', _sdT('The member has subscriptions')]", $js);
	pg_assert_contains("'__subscription_actions_html', '__schedule_period_options_html',", $js);
}

// The member's volunteer programmes as pg_volunteer_self_view() reads them: an
// open one with every part, a paused one with nothing, one applied for, one
// the member paused; names, notes and roles that need escaping.
function account_blocks_test_volunteering()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_volunteering.php');
	$shift = function ($id, $note = '') {
		return array('id' => $id, 'start' => '2027-01-0' . $id . ' 14:00:00', 'end' => '2027-01-0' . $id . ' 18:00:00', 'place' => 'Depot & "yard"', 'note' => $note);
	};
	$signup = function ($id, $state, $offered, $swap, $asked, $actions, $note = '') use ($shift) {
		return array('id' => $id * 10, 'shift_id' => $id, 'role' => 'r1', 'state' => $state, 'offered_at' => $offered, 'swap_from' => $swap, 'asked' => $asked,
			'actions' => $actions, 'shift' => $shift($id, $note));
	};
	$programme = function ($name, $state, $documents, $channels) {
		return array('id' => 1, 'name' => $name, 'state' => $state, 'roles' => array('r1' => array('name' => 'Driver <b>', 'documents' => $documents)), 'call_channels' => $channels);
	};
	$volunteer = function ($id, $state) {
		return array('id' => $id, 'state' => $state, 'calls' => '1', 'call_channel' => 'sms');
	};

	$views = array(
		array('programme' => $programme('Food <i>bank</i> & more', 'open', array('Licence'), array('email', 'sms')), 'volunteer' => $volunteer(4, 'active'), 'approved_minutes' => 450,
			'mine' => array(
				$signup(1, 'signed', 0, 0, false, array('cancel', 'offer'), 'Bring <gloves>'),
				$signup(2, 'signed', 5, 0, false, array('keep')),
				$signup(3, 'signed', 5, 0, true, array()),
				$signup(4, 'waiting', 0, 0, false, array('cancel')),
				$signup(5, 'waiting', 0, 7, false, array('cancel')),
			),
			'open' => array(
				array('shift' => $shift(6, 'Heavy > light'), 'choices' => array(array('action' => 'sign_up', 'role' => 'r1', 'signup' => 0), array('action' => 'waitlist', 'role' => 'r1', 'signup' => 0))),
				array('shift' => $shift(7), 'choices' => array(array('action' => 'take', 'role' => 'r1', 'signup' => 3))),
			),
			'documents' => array(
				array('kind' => 'Licence <A>', 'valid_until' => '2099-12-31', 'file_name' => 'volunteer-doc-4-ab.pdf'),
				array('kind' => 'First aid', 'valid_until' => '2020-01-31', 'file_name' => ''),
				array('kind' => 'Training', 'valid_until' => null, 'file_name' => null),
			)),
		array('programme' => $programme('Park', 'paused', array(), array()), 'volunteer' => $volunteer(5, 'active'), 'approved_minutes' => 0, 'mine' => array(), 'open' => array(), 'documents' => array()),
		array('programme' => $programme('Museum', 'open', array('Licence'), array('email')), 'volunteer' => $volunteer(6, 'applied'), 'approved_minutes' => 0, 'mine' => array(), 'open' => array(), 'documents' => array()),
		array('programme' => $programme('Library', 'open', array(), array()), 'volunteer' => $volunteer(7, 'paused'), 'approved_minutes' => 0, 'mine' => array(), 'open' => array(), 'documents' => array()),
		array('programme' => $programme('Kitchen', 'open', array(), array()), 'volunteer' => $volunteer(8, 'active'), 'approved_minutes' => 60, 'mine' => array(), 'open' => array(), 'documents' => array()),
	);

	// Every channel of the programme reaches these volunteers.
	return array_map(function ($view) {
		return $view + array('call_channels' => $view['programme']['call_channels']);
	}, $views);
}

// The section as development printed it.
function account_blocks_test_volunteering_as_development_printed(array $views, array $form, array $classes)
{
	$c = $classes;
	$pill = function ($label, $tone) use ($c) {
		return '<span class="' . $c['pill'] . $c['tones'][$tone] . '">' . h($label) . '</span>';
	};
	$html = '';

	foreach ($views as $view) {
		$programme = $view['programme'];
		$volunteer = $view['volunteer'];
		$profile = array('p' => (int) $volunteer['id']);
		$state_note = array(
			'applied' => lang('Your application is being reviewed. You can sign up for shifts once it is approved.'),
			'paused'  => lang('Your volunteering is paused. Ask the coordinator to make it active again.'),
		);
		$html .= '<section class="' . $c['box'] . '"><div class="' . $c['body'] . '">'
			. '<h2 class="h5 mb-3">' . h($programme['name']) . '</h2>';

		if (isset($state_note[$volunteer['state']])) {
			$html .= '<p class="' . $c['meta'] . '">' . h($state_note[$volunteer['state']]) . '</p>';
		} elseif ($programme['state'] === 'paused') {
			$html .= '<p class="' . $c['meta'] . '">' . h(lang('This programme takes no new sign-ups for now.')) . '</p>';
		}

		$html .= '<h3 class="h6 mb-2">' . h(lang('My next shifts')) . '</h3>';
		$rows = '';

		foreach ($view['mine'] as $signup) {
			$label = pg_volunteer_signup_label($signup);
			$fields = $profile + array('shift' => (int) $signup['shift_id']);
			$buttons = '';

			foreach ($signup['actions'] as $action) {
				if ($action === 'cancel') {
					// A waiting row with swap_from asks to take an offered
					// place: it is no waitlist place.
					$leave = ((int) $signup['swap_from'] > 0) ? lang('Withdraw my request') : lang('Leave the waitlist');
					$buttons .= _pg_volunteer_page_button($form, $c['danger'], ($signup['state'] === 'waiting') ? $leave : lang('Cancel'), $fields + array('action' => 'cancel'),
						($signup['state'] === 'signed') ? lang('Cancel this shift? Your place goes to the next volunteer.') : '');
				} elseif ($action === 'offer') {
					$buttons .= _pg_volunteer_page_button($form, $c['quiet'], lang('Offer my place'), $fields + array('action' => 'offer'));
				} elseif ($action === 'keep') {
					$buttons .= _pg_volunteer_page_button($form, $c['quiet'], lang('Keep my place'), $fields + array('action' => 'keep'));
				}
			}

			$rows .= '<div class="' . $c['item'] . '"><span><span class="fw-semibold">' . h(pg_volunteer_shift_when($signup['shift'])) . '</span>'
				. '<span class="d-block ' . $c['meta'] . '">' . h(pg_volunteer_role_name($programme, $signup['role'])) . ' ' . $pill($label[0], $label[1]) . '</span>'
				. (((string) ($signup['shift']['note'] ?? '') !== '') ? '<span class="d-block ' . $c['meta'] . '">' . h($signup['shift']['note']) . '</span>' : '') . '</span>'
				. (($buttons !== '') ? '<span class="d-flex flex-wrap gap-2">' . $buttons . '</span>' : '') . '</div>';
		}

		$html .= ($rows !== '') ? '<div class="' . $c['list'] . '">' . $rows . '</div>' : '<p class="' . $c['meta'] . '">' . h(lang('No shifts yet.')) . '</p>';

		if (($programme['state'] === 'open') && ($volunteer['state'] === 'active')) {
			$html .= '<h3 class="h6 mb-2">' . h(lang('Shifts for you')) . '</h3>';
			$rows = '';
			$words = array('sign_up' => lang('Sign up'), 'waitlist' => lang('Join the waitlist'), 'take' => lang('Take this place'));

			foreach ($view['open'] as $open) {
				$buttons = '';

				foreach ($open['choices'] as $choice) {
					$buttons .= _pg_volunteer_page_button($form, ($choice['action'] === 'sign_up') ? $c['fill'] : $c['quiet'], $words[$choice['action']] . ' · ' . pg_volunteer_role_name($programme, $choice['role']),
						$profile + array('shift' => (int) $open['shift']['id'], 'action' => $choice['action'], 'role' => $choice['role'], 'target' => (int) $choice['signup']));
				}

				$rows .= '<div class="' . $c['item'] . '"><span><span class="fw-semibold">' . h(pg_volunteer_shift_when($open['shift'])) . '</span>'
					. (($open['shift']['note'] !== '') ? '<span class="d-block ' . $c['meta'] . '">' . h($open['shift']['note']) . '</span>' : '') . '</span>'
					. '<span class="d-flex flex-wrap gap-2">' . $buttons . '</span></div>';
			}

			$html .= ($rows !== '') ? '<div class="' . $c['list'] . '">' . $rows . '</div>' : '<p class="' . $c['meta'] . '">' . h(lang('No shifts for you right now.')) . '</p>';
		}

		if ($volunteer['state'] === 'active') {
			$html .= '<h3 class="h6 mb-2">' . h(lang('Hours')) . '</h3>'
				. '<p class="' . $c['meta'] . '">' . h(lang('At your shift, scan the QR poster of your place to check in and out.')) . ' <a href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/volunteer_check_in.php') . '">' . h(lang('Scan the poster')) . '</a></p>'
				. '<p class="' . $c['meta'] . '">' . h(lang(array('string' => 'Approved hours this year: {var:1}.', 'vars' => array(pg_volunteer_hours_number($view['approved_minutes']))))) . ' <a href="' . h(pg_volunteer_certificate_url(array('p' => (int) $profile['p']))) . '" target="_blank" rel="noopener">' . h(lang('Get my certificate')) . '</a></p>'
				. pg_volunteer_page_hours_values($form, $c, $profile, 0)['form_html'];
		}

		$kinds = pg_volunteer_programme_kinds($programme);

		if ($view['documents'] || $kinds) {
			$html .= '<h3 class="h6 mb-2">' . h(lang('My documents')) . '</h3>';
			$rows = '';

			foreach ($view['documents'] as $document) {
				// The volunteer's own file, opened through get_file.php's
				// volunteer door.
				$open = ((string) ($document['file_name'] ?? '') !== '')
					? ' <a class="' . $c['link'] . '" href="' . h(OUTPUT_PATH . encode_url_path($document['file_name'])) . '" target="_blank" rel="noopener">' . h(lang('Open it')) . '</a>'
					: '';
				$date = pg_volunteer_document_date_text($document['valid_until'], date('Y-m-d'));
				$rows .= '<div class="' . $c['item'] . '"><span>' . h($document['kind']) . $open . '</span><span class="' . ($date[1] ? $c['expired'] : $c['meta']) . '">'
					. h($date[0]) . '</span></div>';
			}

			$html .= ($rows !== '') ? '<div class="' . $c['list'] . ' mb-0">' . $rows . '</div>' : '<p class="' . $c['meta'] . ' mb-0">' . h(lang('No documents yet.')) . '</p>';
			$html .= pg_volunteer_doc_form_html($form, $c, $volunteer, $kinds);
		}

		$calls = pg_volunteer_calls_form_html($form, $c, $volunteer, $programme['call_channels']);
		$html .= ($calls !== '') ? '<h3 class="h6 mt-5 mb-2">' . h(lang('Shift calls')) . '</h3>' . $calls
			. '<p class="' . $c['meta'] . ' mt-2 mb-0">' . h(lang('The reminder the day before your shift comes either way.')) . '</p>' : '';
		$moves = pg_volunteer_self_move_html($form, $c, $volunteer);
		$html .= ($moves !== '') ? '<div class="d-flex flex-wrap gap-2 mt-5">' . $moves . '</div>' : '';
		$html .= '</div></section>';
	}

	return $html;
}

// The section and the volunteer's own page print what they printed.
function test_account_blocks_volunteering_section_unchanged()
{
	$views = account_blocks_test_volunteering();
	$form = array('action' => '/pinegrap/volunteer.php', 'hidden' => '<input type="hidden" name="token" value="t">');
	foreach (array('the site' => pg_volunteer_page_site_classes(), 'the signed page' => pg_volunteer_page_secure_classes()) as $look => $classes) {
		// Whether a document has run out is asked of today's date.
		list($old, $new) = pg_test_in_one(PG_TEST_ONE_DAY, function () use ($views, $form, $classes) {
			return array(account_blocks_test_volunteering_as_development_printed($views, $form, $classes), pg_volunteer_page_html($views, $form, $classes));
		});
		pg_assert_same($old, $new, $look);
	}
	$programmes = pg_volunteer_account_programmes($views, '/my-account');
	pg_assert_same(5, substr_count(pg_volunteer_account_html($programmes), 'pg-sw-volunteering'), 'a card a programme');
	pg_assert_same('', pg_volunteer_account_html(array()), 'nothing without a programme');
}

// The opened part prints the section's words, classes, links and forms.
function test_account_blocks_volunteering_part()
{
	foreach (array_merge(array(account_blocks_test_volunteering()), array_map(function ($view) {
		return array($view);
	}, account_blocks_test_volunteering())) as $views) {
		$programmes = pg_volunteer_account_programmes($views, '/my-account');
		$name = count($views) . ' ' . $views[0]['programme']['name'];
		$old = str_replace('list-group mb-3 mb-0', 'list-group mb-3', pg_volunteer_account_html($programmes));
		$new = account_blocks_test_draw('volunteering', pg_sw_list_account_volunteer_rows(7, $programmes), array('has_volunteering' => true));
		// Each row's ids are made its own on the page.
		$new = preg_replace('/_pgw\d+r\d+/', '', $new);
		pg_assert_same(account_blocks_test_text($old), account_blocks_test_text($new), $name . ': the same words');
		preg_match_all('/class="([^"]*)"/', $old, $m);
		foreach (array_unique($m[1]) as $class) {
			pg_assert_same(substr_count($old, 'class="' . $class . '"'), substr_count($new, 'class="' . $class . '"'), $name . ': class ' . $class);
		}
		preg_match_all('/href="[^"]*"/', $old, $m);
		foreach ($m[0] as $href) {
			pg_assert_same(substr_count($old, $href), substr_count($new, $href), $name . ': ' . $href);
		}
		preg_match_all('#<form.*?</form>#s', $old, $m);
		foreach ($m[0] as $form) {
			pg_assert_contains($form, $new, $name . ': the form as the server prints it');
		}
	}
	pg_assert_same('', trim(account_blocks_test_draw('volunteering', pg_sw_list_account_volunteer_rows(7, array()), array('has_volunteering' => false))), 'nothing without a programme');
}

// The rows carry exactly their source's tokens, raw, a card's lists under its volunteer.
function test_account_blocks_volunteering_rows()
{
	$filed = pg_sw_list_account_volunteer_rows('7', pg_volunteer_account_programmes(account_blocks_test_volunteering(), '/my-account'));
	pg_assert_same(array(7), array_keys($filed['account.volunteer_programmes']), 'filed under the account');
	foreach ($filed as $source => $keys) {
		foreach ($keys as $rows) {
			foreach ($rows as $row) {
				pg_assert_same(array_column(pg_sw_list_sources()[$source]['tokens'], 0), array_keys($row), $source . ': exactly the source\'s tokens');
			}
		}
	}
	pg_assert_same(array(4, 5, 6, 7, 8), array_keys($filed['account.volunteer_shifts']), 'by the programme\'s volunteer');
	pg_assert_same('Food <i>bank</i> & more', $filed['account.volunteer_programmes'][7][0]['__volunteer_programme'], 'raw, escaped once by the pass');
	pg_assert_same(array('success', 'warning', 'info', 'warning', 'info'), array_column($filed['account.volunteer_shifts'][4], '__volunteer_shift_tone'));
	pg_assert_same(array('1', '1', '', '1', '1'), array_column($filed['account.volunteer_shifts'][4], '__volunteer_shift_has_actions'));
	pg_assert_same(array('', '1', ''), array_column($filed['account.volunteer_documents'][4], '__volunteer_document_is_expired'));
	foreach ($filed as $keys) {
		foreach ($keys as $rows) {
			foreach ($rows as $row) {
				foreach ($row as $token => $value) {
					if (substr($token, -5) === '_html') pg_assert_true(isset(pg_sw_raw_token_keys()[$token]), $token . ' is markup');
				}
			}
		}
	}
}

// The editor builds the same part, starts each list from it and knows the sources.
function test_account_blocks_volunteering_twin()
{
	$js = account_blocks_test_source();
	$sources = array('account.volunteer_programmes', 'account.volunteer_shifts', 'account.volunteer_offers', 'account.volunteer_documents');
	foreach ($sources as $source) {
		$from = (int) strpos($js, "\n        '" . $source . "': {");
		pg_assert_true($from > 0, 'the editor knows ' . $source);
		$block = substr($js, $from, (int) strpos($js, "\n        },", $from) - $from);
		foreach (pg_sw_list_sources()[$source]['tokens'] as $pair) {
			pg_assert_contains("['" . $pair[0] . "',", $block, 'the editor offers ' . $pair[0]);
		}
		pg_assert_contains("extra: { listSource: '" . $source . "' }", $js, 'in the palette');
		pg_assert_contains("'l:" . $source . "': {", $js, 'found by its words');
	}
	$drawn = account_blocks_test_run('[_sdAccountPart("volunteering"), ' . json_encode(array_slice($sources, 1))
		. '.map(function (s) { var box = _sdAccountVolunteerList(_sdAccountPart("volunteering")[0], s); return [box.props.tag, box.children[0].props.source]; })]');
	if ($drawn === null) {
		return;
	}
	pg_assert_same(json_decode(json_encode(pg_acct_part('volunteering')), true), $drawn[0], 'the part');
	pg_assert_same(array(array('div', $sources[1]), array('div', $sources[2]), array('div', $sources[3])), $drawn[1], 'a list starts as the box around it');
}

// A saved My Account that names the store credit nowhere shows it under the
// orders; one with a place for it is left as it is.
function test_my_account_store_credit_reaches_a_saved_layout()
{
	$section = function ($name) {
		return array('type' => 'semantic', 'props' => array('tag' => 'div', '_bindings' => array('section' => $name)), 'children' => array());
	};
	$orders = $section('order_history');
	$tree = $before = array('type' => 'root', 'props' => array(), 'children' => array($orders, $section('tickets')));
	pg_assert_false(pg_acct_place_store_credit($tree, ''), 'nothing to show');
	pg_assert_same($before, $tree);
	pg_assert_true(pg_acct_place_store_credit($tree, '<p>45</p>'));
	pg_assert_same(3, count($tree['children']));
	pg_assert_contains('Store credit</h2><p>45</p>', $tree['children'][1]['props']['html'], 'under the orders');

	$tree = $before = array('type' => 'root', 'props' => array(), 'children' => array($orders, $section('store_credit')));
	pg_assert_false(pg_acct_place_store_credit($tree, '<p>45</p>'));
	pg_assert_same($before, $tree, 'its own place');

	$tree = array('type' => 'root', 'props' => array(), 'children' => array(array('type' => 'semantic', 'props' => array('tag' => 'span', 'text' => 'Hi'), 'children' => array())));
	pg_assert_false(pg_acct_place_store_credit($tree, '<p>45</p>'), 'a greeting in a page header');
}
