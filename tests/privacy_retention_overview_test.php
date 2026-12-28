<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "How long we keep data" overview (pg_privacy_retention_overview()):
 * every period set outside the row, in the screen's order, each with its
 * value today and the card that changes it; the fixed periods with none.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention_overview.php');

function privacy_retention_overview_test_facts()
{
	return array(
		'audit_years'   => 2,
		'consent_years' => 3,
		'waf_days'      => 14,
		'waf_rows'      => 20000,
		'api_days'      => 30,
		'booking_days'  => 400,
		'whatsapp_years' => 2,
		'rules'         => pg_privacy_rules_normalise(array()),
	);
}

function privacy_retention_overview_test_rows($facts)
{
	$rows = array();

	foreach (pg_privacy_retention_overview($facts) as $row) {
		$rows[$row['key']] = $row;
	}

	return $rows;
}

function test_privacy_retention_overview_rows_in_order()
{
	$rows = privacy_retention_overview_test_rows(privacy_retention_overview_test_facts());

	pg_assert_same(array('audit', 'consent', 'waf', 'api', 'bookings', 'whatsapp', 'chats', 'conversations', 'contacts', 'forms', 'carts', 'orders', 'requests'), array_keys($rows), 'every period, in the screen\'s order');

	foreach ($rows as $key => $row) {
		pg_assert_true(($row['name'] !== '') && ($row['line'] !== ''), $key . ': a name and a value');
		pg_assert_true(strpos($row['icon'], 'bi-') === 0, $key . ': an icon');
		pg_assert_false(stripos($row['name'], 'Log Retention') !== false, $key . ': never "Log Retention"');
	}
}

function test_privacy_retention_overview_values_today()
{
	$rows = privacy_retention_overview_test_rows(privacy_retention_overview_test_facts());

	pg_assert_same(lang(array('string' => 'Kept {var:1} year{suffix:1}', 'vars' => 2, 'suffix' => array('s'))), $rows['audit']['line'], 'the audit trail\'s years');
	pg_assert_same(lang(array('string' => 'Kept {var:1} year{suffix:1}, the answer in force always: a fixed period, as proof of consent', 'vars' => 3, 'suffix' => array('s'))), $rows['consent']['line'], 'the consent history');
	pg_assert_same(lang(array('string' => 'Kept {var:1} day{suffix:1}, at most {var:2} rows', 'vars' => array(14, pg_format_number(20000, 0)), 'suffix' => array('s'))), $rows['waf']['line'], 'the firewall log, with its size limit');
	pg_assert_same(lang(array('string' => 'Kept {var:1} day{suffix:1}', 'vars' => 30, 'suffix' => array('s'))), $rows['api']['line'], 'the API log');
	pg_assert_same(lang(array('string' => 'Kept {var:1} day{suffix:1} after their last change: a fixed period, the agenda keeps the rest', 'vars' => 400, 'suffix' => array('s'))), $rows['bookings']['line'], 'cancelled bookings');

	foreach (array('chats', 'conversations', 'contacts', 'forms', 'carts', 'orders', 'requests') as $key) {
		pg_assert_same(lang('Off: kept until deleted'), $rows[$key]['line'], $key . ': every rule is off by default');
	}

	$facts = privacy_retention_overview_test_facts();
	$facts['audit_years'] = 0;
	$facts['api_days'] = 1;
	$facts['rules']['contacts'] = array('on' => true, 'period' => 3, 'approved_at' => 1700000000, 'approved_by' => 1);
	$facts['rules']['carts'] = array('on' => true, 'period' => 90, 'approved_at' => 1700000000, 'approved_by' => 1);
	$facts['rules']['forms']['on'] = true;
	$facts['rules']['orders'] = array('on' => true, 'period' => null, 'approved_at' => 1700000000, 'approved_by' => 1);
	$rows = privacy_retention_overview_test_rows($facts);

	pg_assert_same(lang('Kept until deleted'), $rows['audit']['line'], '0 keeps every line');
	pg_assert_same(lang(array('string' => 'Kept {var:1} day{suffix:1}', 'vars' => 1, 'suffix' => array(''))), $rows['api']['line'], 'one day');
	pg_assert_same(lang(array('string' => 'Kept {var:1} year{suffix:1}', 'vars' => 3, 'suffix' => array('s'))), $rows['contacts']['line'], 'a rule on and approved, in years');
	pg_assert_same(lang(array('string' => 'Kept {var:1} day{suffix:1}', 'vars' => 90, 'suffix' => array('s'))), $rows['carts']['line'], 'a rule in days');
	pg_assert_same(lang('On, waiting for a dry run and your yes: kept until deleted'), $rows['forms']['line'], 'a rule on without its yes runs nothing');
	pg_assert_same(lang('Off: kept until deleted'), $rows['orders']['line'], 'orders with no period are never touched');
}

function test_privacy_retention_overview_change_opens_its_card()
{
	$rows = privacy_retention_overview_test_rows(privacy_retention_overview_test_facts());

	pg_assert_same(array('security', 'pgset-audit'), array($rows['audit']['category'], $rows['audit']['card']), 'the Audit Trail card');
	pg_assert_same(array('firewall', 'pgset-waf-logs'), array($rows['waf']['category'], $rows['waf']['card']), 'the firewall\'s Logs row');
	pg_assert_same(array('api', 'pgset-api-storage'), array($rows['api']['category'], $rows['api']['card']), 'Uploads & Logs');

	foreach (array('chats', 'conversations', 'contacts', 'forms', 'carts', 'orders', 'requests') as $key) {
		pg_assert_same('privacy_centre.php?view=rules#privacy-rules', $rows[$key]['url'], $key . ': the Privacy centre\'s Retention rules view');
	}

	foreach (array('consent', 'bookings', 'whatsapp') as $key) {
		pg_assert_same(array('', '', ''), array($rows[$key]['category'], $rows[$key]['card'], $rows[$key]['url']), $key . ': fixed, no Change');
	}
}

function test_privacy_retention_overview_leaves_out_what_the_site_lacks()
{
	$facts = privacy_retention_overview_test_facts();
	$facts['audit_years'] = null;
	$facts['booking_days'] = null;
	$facts['whatsapp_years'] = null;

	$rows = privacy_retention_overview_test_rows($facts);

	pg_assert_false(isset($rows['audit']), 'no audit row before its column exists');
	pg_assert_false(isset($rows['bookings']), 'no bookings row without bookings');
	pg_assert_false(isset($rows['whatsapp']), 'no WhatsApp row without its table');
	pg_assert_true(isset($rows['consent']), 'the rest stays');
}

// Site chats are a rule of the Privacy centre: off until switched on, then
// their days.
function test_privacy_retention_overview_site_chats_and_fixed_rows()
{
	$facts = privacy_retention_overview_test_facts();
	$facts['rules']['chats'] = array('on' => true, 'period' => 60, 'approved_at' => 1700000000, 'approved_by' => 1);
	$rows = privacy_retention_overview_test_rows($facts);

	pg_assert_same(lang(array('string' => 'Kept {var:1} day{suffix:1}', 'vars' => 60, 'suffix' => array('s'))), $rows['chats']['line'], 'site chats kept their days');
	pg_assert_same(lang('Site chats'), $rows['chats']['name'], 'named as before');
	pg_assert_same(lang(array('string' => 'Kept {var:1} year{suffix:1} after they arrived: a fixed period', 'vars' => 2, 'suffix' => array('s'))), $rows['whatsapp']['line'], 'the raw WhatsApp messages: fixed, no rule');
}

// Customer conversations name the kinds the rule takes beside its years.
function test_privacy_retention_overview_customer_conversations_name_their_kinds()
{
	$facts = privacy_retention_overview_test_facts();
	$facts['rules']['conversations'] = array('on' => true, 'period' => 2, 'approved_at' => 1700000000, 'approved_by' => 1, 'kinds' => array('mail', 'sms'));
	$rows = privacy_retention_overview_test_rows($facts);

	pg_assert_same(lang('Customer conversations'), $rows['conversations']['name']);
	pg_assert_contains(lang(array('string' => 'Kept {var:1} year{suffix:1}', 'vars' => 2, 'suffix' => array('s'))), $rows['conversations']['line']);
	pg_assert_contains(lang('E-mail'), $rows['conversations']['line']);
	pg_assert_contains(lang('SMS'), $rows['conversations']['line']);
	pg_assert_false(strpos($rows['conversations']['line'], lang('WhatsApp')) !== false, 'an unticked kind is not named');
}

// The keep periods set on other screens: a row each, only where the part is
// in use, leading to where the days are set.
function test_privacy_retention_overview_periods_of_other_parts()
{
	$bare = privacy_retention_overview_test_rows(privacy_retention_overview_test_facts() + array('present' => array('volunteers' => false), 'journey_months' => null, 'queue_days' => array(), 'bin_days' => null));

	foreach (array('journey', 'queue', 'volunteers', 'amazon_orders', 'tiktok_shop_orders', 'bin') as $key) {
		pg_assert_false(isset($bare[$key]), $key . ': no row where the part is not in use');
	}

	$facts = privacy_retention_overview_test_facts() + array(
		'present'        => array('volunteers' => true, 'amazon_orders' => true, 'tiktok_shop_orders' => true),
		'journey_months' => 12,
		'queue_days'     => array(7 => 30),
	);
	$rows = privacy_retention_overview_test_rows($facts);

	pg_assert_same(array('audit', 'consent', 'waf', 'api', 'journey', 'bookings', 'queue', 'whatsapp', 'chats', 'conversations', 'contacts', 'forms', 'carts', 'orders', 'requests', 'volunteers', 'amazon_orders', 'tiktok_shop_orders'), array_keys($rows), 'every period, in the screen\'s order');
	pg_assert_same(lang(array('string' => 'Kept {var:1} month{suffix:1}', 'vars' => 12, 'suffix' => array('s'))), $rows['journey']['line'], 'the journey\'s months');
	pg_assert_same('lead_score_keep', $rows['journey']['goto'], 'to its field in the same pane');
	pg_assert_contains('id="' . $rows['journey']['goto'] . '"', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/privacy.php'), 'which is there');
	pg_assert_same('edit_queue_place.php?id=7#pg-fold-keep', $rows['queue']['url'], 'one place: its own row');
	pg_assert_same(lang(array('string' => 'Kept {var:1} day{suffix:1}', 'vars' => 30, 'suffix' => array('s'))), $rows['queue']['line'], 'its days');

	foreach (array('volunteers', 'amazon_orders', 'tiktok_shop_orders') as $key) {
		pg_assert_same('privacy_centre.php?view=rules#privacy-rules', $rows[$key]['url'], $key . ': the Privacy centre\'s rules');
	}

	// A rule on stays in the list though nothing is left for it.
	$facts['present'] = array();
	$facts['rules']['volunteers']['on'] = true;
	pg_assert_true(isset(privacy_retention_overview_test_rows($facts)['volunteers']), 'a rule on is shown');
}

function test_privacy_retention_overview_queue_places()
{
	$facts = privacy_retention_overview_test_facts();
	$facts['queue_days'] = array(3 => 30, 4 => 30);
	$row = privacy_retention_overview_test_rows($facts)['queue'];
	pg_assert_same('view_queue_places.php', $row['url'], 'several places: their list');
	pg_assert_same(lang(array('string' => 'Kept {var:1} day{suffix:1}', 'vars' => 30, 'suffix' => array('s'))), $row['line'], 'the same days everywhere');

	$facts['queue_days'] = array(3 => 90, 4 => 7);
	pg_assert_same(lang(array('string' => 'Kept {var:1} to {var:2} days, set at each place', 'vars' => array(7, 90))), privacy_retention_overview_test_rows($facts)['queue']['line'], 'from the shortest to the longest');
}

// A memory record goes by its own expiry date: the days after it are those
// the Workspace's sweep takes.
function test_privacy_retention_overview_assistant_memory()
{
	pg_assert_false(isset(privacy_retention_overview_test_rows(privacy_retention_overview_test_facts())['memory']), 'no row without the memory');

	$row = privacy_retention_overview_test_rows(privacy_retention_overview_test_facts() + array('memory_days' => PG_PRIVACY_MEMORY_DAYS))['memory'];
	pg_assert_same('Assistant memory', $row['name']);
	pg_assert_same('Kept until deleted; a record with an expiry date goes 30 days after it. A person\'s own goes with their account', $row['line']);
	pg_assert_same(array('', '', ''), array($row['category'], $row['card'], $row['url']), 'no setting to change');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_memory.php');
	pg_assert_contains('time() - ' . PG_PRIVACY_MEMORY_DAYS . ' * 86400', pg_test_function_source('ws_memory_sweep'), 'the sweep\'s days');
}

// The Recycle Bin's days: 0 is read as 30, as the bins do.
function test_privacy_retention_overview_bin_days()
{
	pg_assert_same(30, pg_recycle_days_applied(0), 'unset');
	pg_assert_same(30, pg_recycle_days_applied(null), 'no value');
	pg_assert_same(7, pg_recycle_days_applied('7'), 'stored');

	foreach (array('1' => 1, '365' => 365, ' 45 ' => 45) as $posted => $days) {
		pg_assert_same($days, pg_recycle_days_input($posted, 30), 'taken: ' . $posted);
	}

	foreach (array('', '0', '-1', '366', '1.5', 'abc', '30 days', null, array('5')) as $posted) {
		pg_assert_same(null, pg_recycle_days_input($posted, 30), 'refused: ' . var_export($posted, true));
	}

	pg_assert_same(500, pg_recycle_days_input('500', 500), 'a longer figure set by hand stays while it is not changed');
	pg_assert_same(null, pg_recycle_days_input('501', 500), 'and is refused once changed');

	$facts = privacy_retention_overview_test_facts();
	$facts['bin_days'] = 30;
	$row = privacy_retention_overview_test_rows($facts)['bin'];
	pg_assert_same(array('', '', '', ''), array($row['category'], $row['card'], $row['url'], $row['goto']), 'words without a link for who may not change it');
}

// The save takes the days from an administrator alone, judges them before it
// writes and deletes nothing itself.
function test_privacy_retention_overview_bin_save()
{
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/privacy.save.php');
	$check = strpos($save, "mark_error('recycle_retention_days'");

	pg_assert_true(($check !== false) && ($check < strpos($save, 'pg_visitor_cleanup_reset();')) && ($check < strpos($save, 'db("UPDATE config')), 'judged before anything is written');
	pg_assert_contains("((int) \$user['role'] === 0) && array_key_exists('recycle_retention_days', \$_POST)", $save, 'an administrator\'s field');

	foreach (array('purge', 'hard_delete', 'DELETE') as $word) {
		pg_assert_false(strpos($save, $word) !== false, 'the save never deletes: ' . $word);
	}
}
