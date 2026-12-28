<?php

/**
 * Pinegrap
 *
 * Staff who act as a customer ("Log in as this user", or a ghost session):
 * what they tick is no answer of the customer, and the site log names them.
 */

require_once(__DIR__ . '/helpers/source_reader.php');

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

/**
 * Functions of the product run in a namespace of their own, where a query is
 * kept (or answered from $rows) and none is sent.
 *
 * @return string the namespace
 */
function checkout_staff_session_space($file, array $functions)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$space = 'PgStaffSession' . bin2hex(random_bytes(6));
	$code = 'namespace ' . $space . '; class db { public static $con = true; public static $sql = array(); public static $row = null; }
		function defined($name) { return true; }
		function db($sql) { db::$sql[] = $sql; }
		function db_q($sql, $values) { db::$sql[] = $sql; }
		function mysqli_query($con, $sql) { return true; }
		function mysqli_fetch_assoc($result) { return db::$row; }
		function escape($value) { return $value; }
		function pg_login_as_broken() { return false; }
		function pg_sign_in_cookie() { return ""; }';

	foreach ($functions as $function) {
		pg_assert_same(1, preg_match('/^function ' . $function . '\(.*?^\}$/ms', $source, $match), $function . '() is found');
		$code .= "\n" . str_replace('USER_LOGGED_IN', 'true', $match[0]);
	}

	eval($code);

	return $space;
}

function test_checkout_staff_session_is_no_visit_of_the_customer()
{
	foreach (array('includes/fn/core.php' => 'who_is_online', 'includes/workspace/notify.php' => 'ws_touch_seen') as $file => $function) {
		$count = function (array $software) use ($file, $function) {
			$space = checkout_staff_session_space($file, array($function));

			return checkout_staff_session_with($software, function () use ($space, $function) {
				$_SESSION['sessionuserid'] = 7;
				call_user_func($space . '\\' . $function, 50);
				$class = $space . '\\db';

				return count($class::$sql);
			});
		};

		pg_assert_same(1, $count(array()), $function . '(): the person themselves');
		pg_assert_same(0, $count(array('logged_in_as_different_user' => true)), $function . '(): staff in their account');
	}

	$sign_in = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/authentication.php');
	pg_assert_same(1, preg_match('/if \(!\$signed_in_as_other && \(\$road !== \'same_return\'\)\) \{\s*pg_session_sign_in_stamp\(\$user_id\);/', $sign_in), 'and no sign-in of theirs');
}

function test_checkout_staff_session_ties_no_browser_to_the_panel_notices()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/notifications.php');
	$from = (int) strpos($source, 'function pg_panel_push_subscribe(');
	$subscribe = substr($source, $from, (int) strpos($source, 'function pg_panel_push_unsubscribe(') - $from);
	$refused = strpos($subscribe, "['logged_in_as_different_user']");

	pg_assert_true($refused !== false, 'the door asks whose session it is');
	pg_assert_true($refused < strpos($subscribe, 'pg_push_subscription_delete('), 'before it forgets the browser\'s old address');
	pg_assert_true($refused < strpos($subscribe, 'pg_push_subscription_save('), 'and before it keeps the new one');
	pg_assert_contains("empty(\$_SESSION['software']['logged_in_as_different_user']) ? pg_push_vapid_public_key() : ''", $source,
		'the panel gets no key, so it neither makes nor gives up a subscription');
}

function test_checkout_staff_session_leaves_the_own_one_to_its_token()
{
	$space = checkout_staff_session_space('includes/authentication.php', array('pg_auth_token_row_is_web', 'pg_session_token_binding_broken'));
	$class = $space . '\\db';
	$own = array('auth_selector' => str_repeat('a', 24), 'auth_user_id' => 7);
	$broken = function ($row) use ($space, $class, $own) {
		$class::$row = $row;

		return checkout_staff_session_with($own, function () use ($space) {
			$_SESSION['sessionuserid'] = 7;

			return call_user_func($space . '\\pg_session_token_binding_broken');
		});
	};

	pg_assert_same('', $broken(array('user_id' => 7, 'expires_at' => time() + 60)), 'the operator is signed in');
	pg_assert_same('session token was revoked', $broken(null), 'signed out, password changed, signed out everywhere or switched off');
	pg_assert_same('session token expired', $broken(array('user_id' => 7, 'expires_at' => time() - 1)), 'the session time is over');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/login_as_user.php');
	pg_assert_same(1, preg_match('/if \(empty\(\$_SESSION\[\'software\'\]\[\'auth_selector\'\]\)\) \{\s*\$_SESSION = array\(\);\s*\}\s*pg_session_install_open_fresh\(\);/', $screen),
		'a session no token ends is emptied');
}
