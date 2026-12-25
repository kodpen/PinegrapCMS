<?php

/**
 * Pinegrap
 *
 * Staff who act as a customer ("Log in as this user", or a ghost session):
 * what they tick is no answer of the customer, and the site log names them.
 */

function checkout_staff_session_with(array $software, $fn)
{
	$had = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array('software' => $software);

	try {
		return $fn();
	} finally {
		if ($had === null) {
			unset($_SESSION);
		} else {
			$_SESSION = $had;
		}
	}
}

/** A form as the checkout handlers read it: only what the function calls. */
class checkout_staff_session_form
{
	public $values;

	public function __construct(array $values)
	{
		$this->values = $values;
	}

	public function get_field_value($name)
	{
		return $this->values[$name] ?? '';
	}

	public function assign_field_value($name, $value)
	{
		$this->values[$name] = $value;
	}
}

function test_checkout_staff_session_is_told_apart()
{
	pg_assert_true(pg_consent_staff_session(array('logged_in_as_different_user' => true)), 'Log in as this user');
	pg_assert_true(pg_consent_staff_session(array('ghost' => true)), 'a ghost session');
	pg_assert_false(pg_consent_staff_session(array()), 'the customer');
	pg_assert_false(pg_consent_staff_session(array('logged_in_as_different_user' => false)), 'the flag off');
	pg_assert_false(pg_consent_staff_session(null), 'no session');
}

function test_checkout_staff_session_is_asked_no_box()
{
	$box = function (array $software, $subscribed) {
		return checkout_staff_session_with($software, function () use ($subscribed) {
			return pg_consent_checkout_box($subscribed);
		});
	};

	pg_assert_same('true', $box(array(), false), 'the customer is asked');
	pg_assert_same('false', $box(array(), true), 'a subscribed customer is not');
	pg_assert_same('', $box(array('logged_in_as_different_user' => true), false), 'staff are not asked for the customer');
	pg_assert_same('false', $box(array('logged_in_as_different_user' => true), true), 'a subscribed customer stays so on the order');
}

// A page or a layout that still draws the box posts it.
function test_checkout_staff_session_answers_for_nobody()
{
	$post = array('opt_in_displayed' => 'true', 'opt_in' => '1', 'opt_in_sms_shown' => '1', 'opt_in_sms' => '1', 'notes' => 'x');
	$read = function (array $software, array $post) {
		return checkout_staff_session_with($software, function () use ($post) {
			$form = new checkout_staff_session_form($post);
			pg_consent_checkout_staff_quiet($form);
			return $form->values;
		});
	};

	pg_assert_same($post, $read(array(), $post), 'the customer\'s own answers stay');

	$staff = $read(array('logged_in_as_different_user' => true), $post);
	pg_assert_same('', $staff['opt_in_displayed'], 'the e-mail box was not the customer\'s');
	pg_assert_same('', $staff['opt_in'], 'nor its tick');
	pg_assert_same('', $staff['opt_in_sms_shown'], 'the SMS box neither');
	pg_assert_same('x', $staff['notes'], 'nothing else is touched');
	pg_assert_same(null, pg_consent_contact_opt_in($staff['opt_in_displayed'] === 'true', false, $staff['opt_in']), 'the contact keeps its opt-in');

	$kept = $read(array('logged_in_as_different_user' => true), array('opt_in_displayed' => 'false'));
	pg_assert_same('false', $kept['opt_in_displayed'], 'a subscribed customer stays subscribed on the order');
}

function test_checkout_staff_session_handlers_ask_the_rule()
{
	foreach (array('express_order.php', 'submit_order.php', 'billing_information.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$quiet = strpos($source, 'pg_consent_checkout_staff_quiet($liveform);');
		$reads = strpos($source, "\$liveform->get_field_value('opt_in_displayed')");
		pg_assert_true(($quiet !== false) && ($quiet < $reads), $file . ': before the answer is read');
	}

	foreach (array('get_express_order.php', 'get_billing_information.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same(2, substr_count($source, 'pg_consent_checkout_box('), $file . ': both layouts');
	}
}

// Staff who change the customer's e-mail preferences for them are staff: the
// row says so and carries no address or browser as the customer's.
function test_checkout_staff_session_preferences_are_staffs()
{
	$mark = function (array $software, $source) {
		return pg_consent_answer_origin($source, $software);
	};

	pg_assert_same(array('source' => 'account'), $mark(array(), 'account'), 'the customer');
	pg_assert_same(array('source' => 'panel', 'ip' => '', 'user_agent' => ''), $mark(array('logged_in_as_different_user' => true), 'account'), 'staff');
	pg_assert_same(array('source' => 'panel', 'ip' => '', 'user_agent' => ''), $mark(array('ghost' => true), 'unsubscribe'), 'a ghost session');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
	pg_assert_contains('pg_consent_answer_origin($source, $_SESSION[\'software\'] ?? null)', $source, 'the writer asks the rule');
}

// The browser is the staff member's: its cookie answer and its notifications
// are not the customer's.
function test_checkout_staff_session_browser_is_staffs()
{
	foreach (array('consent_answer.php', 'includes/fn/site_push.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('!pg_consent_staff_session($_SESSION[\'software\'] ?? null)', $source, $file);
		pg_assert_false(strpos($source, "empty(\$_SESSION['software']['ghost'])"), $file . ': not the ghost session alone');
	}
}

function test_checkout_staff_session_log_line_names_the_operator()
{
	pg_assert_same('Order completed (1001)', pg_log_operator_line('Order completed (1001)', array()), 'the customer on their own');
	pg_assert_contains('carl', pg_log_operator_line('Order completed (1001)', array('carl')), 'the operator');
	pg_assert_same(0, strpos(pg_log_operator_line('Order completed (1001)', array('dora', 'carl')), 'Order completed (1001)'), 'the line comes first');
	pg_assert_contains('dora, carl', pg_log_operator_line('Order completed (1001)', array('dora', 'carl')), 'one after another');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');
	pg_assert_contains('pg_log_operator_line((string) $description, pg_log_operators())', $source, 'the site log asks');
}
