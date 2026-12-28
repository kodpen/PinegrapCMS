<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contacts list (includes/fn/contact_list.php): the view names,
 * the filter's SQL and bound values for a manager (no database for the
 * views other than the duplicates one), the sort, the search columns, the
 * duplicates order, the address line and a row; the mass delete's group
 * names, raw for the log line and escaped for the notice.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');

// Without a request the site sits at the root, as elsewhere in the tests.
foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours', 'AFFILIATE_PROGRAM' => true) as $contact_list_test_name => $contact_list_test_value) {
	if (!defined($contact_list_test_name)) {
		define($contact_list_test_name, $contact_list_test_value);
	}
}

function contact_list_test_state($state)
{
	$_SESSION['software']['view_contacts'] = array_merge(array(
		'start_month' => '1', 'start_day' => '2', 'start_year' => '2025',
		'stop_month' => '3', 'stop_day' => '4', 'stop_year' => '2026',
		'contact_group' => '[' . lang('All') . ']',
		'advanced_filters' => false,
	), $state);
	unset($_SESSION['software']['list_state']['view_contacts']);
}

function contact_list_test_placeholders($list)
{
	return substr_count($list['from'] . $list['where'], '?');
}

function test_contact_list_filter_names()
{
	pg_assert_same('default', pg_contact_list_filter_name(''));
	pg_assert_same('default', pg_contact_list_filter_name('<x>'));
	pg_assert_same('default', pg_contact_list_filter_name(array('my_members')));
	pg_assert_same('my_members', pg_contact_list_filter_name('my_members'));
	pg_assert_same('all_duplicate_contacts', pg_contact_list_filter_name('all_duplicate_contacts'));

	pg_assert_true(isset(pg_contact_list_filters(2)['all_duplicate_contacts']), 'a manager may look for duplicates');
	pg_assert_false(isset(pg_contact_list_filters(3)['all_duplicate_contacts']), 'a user may not');

	pg_assert_same('business_', pg_contact_list_address_prefix('my_contacts_by_business_address'));
	pg_assert_same('home_', pg_contact_list_address_prefix('my_contacts_by_home_address'));
	pg_assert_same('', pg_contact_list_address_prefix('default'));
}

function test_contact_list_filter_default_view()
{
	contact_list_test_state(array());
	$list = pg_contact_list_filter(array('role' => 0, 'id' => 1), 'default', array());

	pg_assert_same('WHERE (contacts.timestamp >= ?) AND (contacts.timestamp <= ?)', $list['where'], '[All] for a manager adds no group condition');
	pg_assert_same(array(mktime(0, 0, 0, 1, 2, 2025), mktime(23, 59, 59, 3, 4, 2026)), $list['params']);
	pg_assert_false($list['advanced']);
	pg_assert_same('contacts.timestamp desc, contacts.id asc', $list['order_by']);
	pg_assert_same(lang('All My Contacts'), $list['heading']);
}

// The default range holds every contact: its condition is then no index
// range, as the timestamp index made each row a read of its own.
function test_contact_list_filter_whole_period()
{
	contact_list_test_state(array());
	$user = array('role' => 0, 'id' => 1);
	$range = pg_contact_list_filter($user, 'default', array());
	$whole = pg_contact_list_filter($user, 'default', array(), true);

	pg_assert_same('WHERE (contacts.timestamp + 0 >= ?) AND (contacts.timestamp + 0 <= ?)', $whole['where']);
	pg_assert_same($range['params'], $whole['params'], 'the same seconds');
	pg_assert_same('FROM contacts', $whole['from_ids'], 'the ids of a list need no join');
}

// Suppressed is the address's state today, whenever the contact last
// changed: like the hot and duplicates views it reads no date range, or a
// contact edited before the period on screen was missing from it.
function test_contact_list_suppressed_view_reads_no_period()
{
	pg_assert_true(pg_contact_list_reads_period('default'));
	pg_assert_true(pg_contact_list_reads_period('my_members'));
	pg_assert_false(pg_contact_list_reads_period('suppressed'));
	pg_assert_false(pg_contact_list_reads_period('hot_contacts'));
	pg_assert_false(pg_contact_list_reads_period('all_duplicate_contacts'));

	contact_list_test_state(array());
	$list = pg_contact_list_filter(array('role' => 0, 'id' => 1), 'suppressed', array());
	pg_assert_false(strpos($list['where'], 'contacts.timestamp') !== false, 'no date range');
	pg_assert_same(array(), $list['params']);

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_contacts.php');
	pg_assert_contains('if (pg_contact_list_reads_period($filter)) {', $screen, 'the period bar follows');
}

function test_contact_list_filter_user_role_keeps_to_its_groups()
{
	contact_list_test_state(array());
	$groups = array(array('id' => '4', 'name' => 'A'), array('id' => '9', 'name' => 'B'));

	$list = pg_contact_list_filter(array('role' => 3, 'id' => 5), 'default', $groups);
	pg_assert_contains('((contacts.id IN (SELECT contacts_contact_groups_xref.contact_id FROM contacts_contact_groups_xref WHERE contacts_contact_groups_xref.contact_group_id IN (?, ?))))', $list['where']);
	pg_assert_same(array('4', '9'), array_slice($list['params'], 2));
	pg_assert_same(contact_list_test_placeholders($list), count($list['params']));

	$list = pg_contact_list_filter(array('role' => 3, 'id' => 5), 'default', array());
	pg_assert_contains('(0 = 1)', $list['where'], 'no group, no contact');
}

function test_contact_list_filter_picked_group_and_none()
{
	contact_list_test_state(array('contact_group' => "4' OR '1"));
	$list = pg_contact_list_filter(array('role' => 1, 'id' => 1), 'my_members', array());
	pg_assert_contains("(contacts.member_id != '')", $list['where']);
	pg_assert_contains('(contacts_contact_groups_xref.contact_group_id IN (?)) LIMIT 1) = 1)', $list['where'], 'the few members are asked for their groups');
	pg_assert_same("4' OR '1", end($list['params']));
	pg_assert_false(strpos($list['where'], "4'") !== false, 'no value in the SQL text');
	pg_assert_same(lang('Member'), $list['membership_label']);

	$list = pg_contact_list_filter(array('role' => 1, 'id' => 1), 'default', array());
	pg_assert_contains('(contacts.id IN (SELECT contacts_contact_groups_xref.contact_id FROM contacts_contact_groups_xref WHERE contacts_contact_groups_xref.contact_group_id IN (?)))', $list['where'], 'every contact: the set of the members');
	pg_assert_same("4' OR '1", end($list['params']));

	contact_list_test_state(array('contact_group' => '[' . lang('None') . ']'));
	$list = pg_contact_list_filter(array('role' => 1, 'id' => 1), 'default', array());
	pg_assert_contains('(contacts.id NOT IN (SELECT contacts_contact_groups_xref.contact_id FROM contacts_contact_groups_xref))', $list['where']);
}

function test_contact_list_filter_advanced_boxes()
{
	contact_list_test_state(array(
		'advanced_filters' => true,
		'contact_groups' => array('7', '[' . lang('None') . ']'),
		'last_name' => 'Kaya',
		'opt_in_status' => 'opt_out',
		'membership_status' => 'active_member',
		'affiliate_code' => 'A%',
	));
	$list = pg_contact_list_filter(array('role' => 0, 'id' => 1), 'default', array());

	pg_assert_true($list['advanced']);
	pg_assert_contains('(((SELECT 1 FROM contacts_contact_groups_xref WHERE (contacts_contact_groups_xref.contact_id = contacts.id) AND (contacts_contact_groups_xref.contact_group_id IN (?)) LIMIT 1) = 1) OR (NOT EXISTS (', $list['where'], 'a typed box leaves few contacts to ask');
	pg_assert_same('7', end($list['params']), 'the groups come after the boxes');
	pg_assert_contains('CONVERT(contacts.last_name USING utf8mb4) COLLATE utf8mb4_unicode_520_ci LIKE ?', $list['where'], 'a name, found without its marks');
	pg_assert_contains("(contacts.opt_in = '0')", $list['where']);
	pg_assert_contains("(contacts.expiration_date IS NULL)))", $list['where'], 'the active member condition');
	pg_assert_contains('(contacts.affiliate_code LIKE ?)', $list['where']);
	pg_assert_true(in_array('%kaya%', $list['params'], true));
	pg_assert_true(in_array('%A\\%%', $list['params'], true), 'a typed % is a plain character');
	pg_assert_same(contact_list_test_placeholders($list), count($list['params']), 'one value per placeholder');
	pg_assert_same(substr_count($list['where'], '('), substr_count($list['where'], ')'), 'balanced brackets');

	contact_list_test_state(array('advanced_filters' => true, 'contact_groups' => array()));
	$list = pg_contact_list_filter(array('role' => 0, 'id' => 1), 'my_subscribers', array());
	pg_assert_contains('(0 = 1)', $list['where'], 'no checked group finds nothing');
}

function test_contact_list_filter_membership_view_keeps_its_own_status()
{
	contact_list_test_state(array('advanced_filters' => true, 'contact_groups' => array('3'), 'membership_status' => 'non_member'));
	$list = pg_contact_list_filter(array('role' => 0, 'id' => 1), 'my_expired_members', array());

	pg_assert_false(strpos($list['where'], "(contacts.member_id = '')") !== false, 'the view decides the membership');
	pg_assert_contains('(contacts.expiration_date < CURRENT_DATE())', $list['where']);
}

function test_contact_list_sort_by_view()
{
	contact_list_test_state(array());
	$_SESSION['software']['list_state']['view_contacts'] = array('sort' => 'city', 'order' => 'asc');

	$sort = pg_contact_list_sort('my_contacts_by_home_address');
	pg_assert_same('contacts.home_city asc, contacts.id asc', $sort['order_by']);
	pg_assert_false(isset($sort['sort_columns']['email']), 'no e-mail column in an address view');

	$sort = pg_contact_list_sort('all_duplicate_contacts');
	pg_assert_same('contacts.email_address asc, contacts.id asc', $sort['order_by'], 'duplicates by address');
}

function test_contact_list_search_columns()
{
	$columns = pg_contact_list_search_columns('default', false, array());
	pg_assert_true(in_array('contacts.email_address', $columns, true));
	$users = array_column(array_filter($columns, 'is_array'), 'in');
	pg_assert_same(2, count($users), 'the editor and the account, each a set of ids');

	$columns = pg_contact_list_search_columns('my_contacts_by_business_address', true, array(array('id' => '6', 'name' => 'G')));
	pg_assert_true(in_array('contacts.business_city', $columns, true));
	pg_assert_false(in_array('contacts.email_address', $columns, true), 'no e-mail column in an address view');
	pg_assert_contains('search_group.id IN (6)', end($columns)['in'], 'only the groups the user may edit');

	// A name of a group is looked for in one subquery, not once per contact.
	$group = pg_list_search_where(array('Işık'), array(end($columns)), array(), 'utf8mb4');
	pg_assert_same(1, substr_count($group['sql'], 'SELECT'));
	pg_assert_false(strpos($group['sql'], 'search_xref.contact_id = contacts.id') !== false, 'the subquery does not name the contact');
	pg_assert_true(substr_count($group['sql'], 'search_group.name') > 1, 'every spelling inside it');
	pg_assert_same(substr_count($group['sql'], '('), substr_count($group['sql'], ')'), 'balanced brackets');
	pg_assert_same(substr_count($group['sql'], '?'), count($group['params']));

	$where = pg_list_search_where(array('x'), $columns);
	pg_assert_same(substr_count($where['sql'], '?'), count($where['params']));
}

function test_contact_list_duplicates_order()
{
	$contacts = array(
		array('id' => 1, 'email_address' => 'a@x', 'user_id' => ''),
		array('id' => 2, 'email_address' => 'a@x', 'user_id' => '8'),
		array('id' => 3, 'email_address' => 'b@x', 'user_id' => ''),
		array('id' => 4, 'email_address' => 'b@x', 'user_id' => ''),
	);

	pg_assert_same(array(2, 1, 3, 4), array_column(pg_contact_list_duplicates_order($contacts), 'id'), 'the copy with a user account first');
	pg_assert_same(array(), pg_contact_list_duplicates_order(array()));
}

function test_contact_list_address_line()
{
	pg_assert_same('Home: 1 Main St, Springfield, IL 62701, US', pg_contact_list_address_line('Home', array('address_1' => '1 Main St', 'city' => 'Springfield', 'state' => 'IL', 'zip_code' => '62701', 'country' => 'US')));
	pg_assert_same('Home: Moda Cd. 5 Kadıköy, İstanbul 34710 TR', pg_contact_list_address_line('Home', array('address_1' => 'Moda Cd. 5', 'city' => 'Kadıköy', 'state' => 'İstanbul', 'zip_code' => '34710', 'country' => 'TR')));
	pg_assert_same('', pg_contact_list_address_line('Home', array()));
	pg_assert_same('Business: Ankara', pg_contact_list_address_line('Business', array('city' => 'Ankara')));
}

function test_contact_list_row_default_view()
{
	$contact = array(
		'id' => '15', 'image' => '', 'file_id' => '0', 'first_name' => '<b>Ali</b>', 'last_name' => 'Veli', 'company' => '',
		'business_phone' => '1', 'home_phone' => '', 'mobile_phone' => '2', 'email_address' => 'a@x', 'opt_in' => '1',
		'last_modified_username' => 'ed', 'user_id' => '3', 'user_username' => 'ali', 'user_role' => '3', 'timestamp' => time(),
	);

	$row = pg_contact_list_row($contact, array('role' => 2), 'default', 'G1', '');

	pg_assert_same('15', $row['id']);
	pg_assert_same(array('picture', 'first_name', 'last_name', 'company', 'actions', 'business_phone', 'home_phone', 'mobile_phone', 'email', 'user', 'opt_in', 'groups', 'last_modified'), array_keys($row['cells']), 'picture, 3 names, edit, 3 phones, e-mail, user, opt-in, groups, modified');
	pg_assert_contains('edit_contact.php?id=15', $row['cells']['picture']['html']);
	pg_assert_contains('edit_contact.php?id=15', $row['cells']['actions']['html']);
	pg_assert_same('&lt;b&gt;Ali&lt;/b&gt;', $row['cells']['first_name']['html']);
	pg_assert_same('2', $row['cells']['mobile_phone']['html']);
	pg_assert_contains('mailto:a@x', $row['cells']['email']['html']);
	pg_assert_contains('edit_user.php?id=3', $row['cells']['user']['html'], 'a manager may open a user account');
	pg_assert_contains('task_alt', $row['cells']['opt_in']['html']);
	pg_assert_same('G1', $row['cells']['groups']['html']);

	$row = pg_contact_list_row($contact, array('role' => 3), 'default', '', '');
	pg_assert_same('ali', $row['cells']['user']['html'], 'a user may not');
}

function test_contact_list_row_address_and_duplicates_views()
{
	$contact = array(
		'id' => '15', 'image' => 'http://x/a.png', 'file_id' => '0', 'first_name' => 'A', 'last_name' => 'B', 'company' => 'C',
		'business_phone' => '', 'home_phone' => '', 'mobile_phone' => '', 'email_address' => 'a@x', 'opt_in' => '0',
		'address_1' => 'L1', 'address_2' => 'L2', 'city' => 'Ci', 'state' => 'St', 'zip_code' => 'Z', 'country' => 'Co',
		'business_address_1' => 'B1', 'business_address_2' => '', 'business_city' => 'BC', 'business_state' => '', 'business_zip_code' => '', 'business_country' => '',
		'home_address_1' => '', 'home_address_2' => '', 'home_city' => '', 'home_state' => '', 'home_zip_code' => '', 'home_country' => '',
		'last_modified_username' => '', 'user_id' => null, 'user_username' => null, 'user_role' => null, 'timestamp' => time(),
	);

	$row = pg_contact_list_row($contact, array('role' => 0), 'my_contacts_by_home_address', '', '');
	pg_assert_false(isset($row['cells']['email']), 'the address views show no e-mail');
	pg_assert_same('L1', $row['cells']['address']['html']);
	pg_assert_same('L2', $row['cells']['address_2']['html']);
	pg_assert_same('Ci', $row['cells']['city']['html']);
	pg_assert_contains('data-src="http://x/a.png"', $row['cells']['picture']['html'], 'a picture by address, loaded lazily');

	$row = pg_contact_list_row($contact, array('role' => 0), 'all_duplicate_contacts', 'G', '');
	pg_assert_contains('mailto:a@x', $row['cells']['email']['html']);
	pg_assert_same(h(lang('Business') . ': B1 BC'), $row['cells']['address']['html']);
	pg_assert_same('G', $row['cells']['groups']['html']);

	$contact['file_id'] = '5';
	$row = pg_contact_list_row($contact, array('role' => 0), 'default', '', 'pic.png');
	pg_assert_contains('data-src="/pic.png"', $row['cells']['picture']['html'], 'a picture from the file manager');
}

function test_contact_list_merge_needs_a_role_above_user()
{
	// Merging deletes contacts and moves their records, so a user with the
	// user role (3) may not run it from any filter of the list.
	pg_assert_same(true, pg_contact_list_may_merge(array('role' => 0)), 'an administrator may merge');
	pg_assert_same(true, pg_contact_list_may_merge(array('role' => 2)), 'a manager may merge');
	pg_assert_same(false, pg_contact_list_may_merge(array('role' => 3)), 'a user may not merge');
	pg_assert_same(false, pg_contact_list_may_merge(array('role' => '3')), 'a stored role string counts');
	pg_assert_same(false, pg_contact_list_may_merge(array()), 'no role, no merge');

	// The list's merge action asks it before anything is read.
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_contacts.php');
	$branch = substr($source, strpos($source, "== 'Merge Contacts') {"));
	$check = strpos($branch, 'pg_contact_list_may_merge($user)');
	pg_assert_true(($check !== false) && ($check < strpos($branch, 'merge_contacts(')), 'the merge action checks the role first');
}

// A group the list does not offer (deleted, or [Tümü] left from a panel in
// another language) falls back to [All], so the picker and the list agree.
function test_contact_list_clean_groups_keeps_only_offered_groups()
{
	$all = '[' . lang('All') . ']';
	$none = '[' . lang('None') . ']';

	$state = pg_contact_list_clean_groups(array('contact_group' => '99999'), array('4', '9'), true);
	pg_assert_same($all, $state['contact_group'], 'a deleted group');

	$state = pg_contact_list_clean_groups(array('contact_group' => '[Tümü-x]'), array('4'), true);
	pg_assert_same($all, $state['contact_group'], 'a label of another language');

	$state = pg_contact_list_clean_groups(array('contact_group' => array('4')), array('4'), true);
	pg_assert_same($all, $state['contact_group'], 'an array');

	$state = pg_contact_list_clean_groups(array('contact_group' => '9'), array('4', 9), true);
	pg_assert_same('9', $state['contact_group'], 'an offered group stays');

	$state = pg_contact_list_clean_groups(array('contact_group' => $none), array('4'), true);
	pg_assert_same($none, $state['contact_group'], '[None] above the user role');

	$state = pg_contact_list_clean_groups(array('contact_group' => $none), array('4'), false);
	pg_assert_same($all, $state['contact_group'], 'no [None] for the user role');

	$state = pg_contact_list_clean_groups(array('contact_groups' => array('4', '99999', $none, array('9'))), array('4', '9'), true);
	pg_assert_same(array('4', $none), $state['contact_groups'], 'checked groups lose what is not offered');

	$state = pg_contact_list_clean_groups(array('contact_groups' => 'x'), array('4'), true);
	pg_assert_false(isset($state['contact_groups']), 'checked groups that are no list');
	pg_assert_same($all, $state['contact_group'], 'a missing group is [All]');
}

// Opening the advanced filters from [All] leaves the list as it was: the
// contacts in no group stay ([None] checked).
function test_contact_list_initial_checked_groups()
{
	$all = '[' . lang('All') . ']';
	$none = '[' . lang('None') . ']';

	pg_assert_same(array('4', '9', $none), pg_contact_list_initial_checked($all, array('4', 9), true));
	pg_assert_same(array('4', '9'), pg_contact_list_initial_checked($all, array('4', '9'), false), 'no [None] for the user role');
	pg_assert_same(array('9'), pg_contact_list_initial_checked('9', array('4', '9'), true), 'a picked group');
}

function test_contact_list_filter_description_in_every_view()
{
	contact_list_test_state(array('advanced_filters' => true, 'contact_groups' => array('3'), 'description' => 'xyz', 'opt_in_status' => 'opt_out'));

	$list = pg_contact_list_filter(array('role' => 0, 'id' => 1), 'my_subscribers', array());
	pg_assert_contains('contacts.description LIKE ?', $list['where'], 'the subscribers view filters by description');
	pg_assert_false(strpos($list['where'], "(contacts.opt_in = '0')") !== false, 'but has no opt-in box');
	pg_assert_same(contact_list_test_placeholders($list), count($list['params']), 'one value per placeholder');

	$list = pg_contact_list_filter(array('role' => 0, 'id' => 1), 'default', array());
	pg_assert_contains('contacts.description LIKE ?', $list['where']);
	pg_assert_contains("(contacts.opt_in = '0')", $list['where']);
}

function test_contact_list_filter_box_matches_like_the_search()
{
	contact_list_test_state(array('advanced_filters' => true, 'contact_groups' => array('3'), 'first_name' => 'AÇIKLAMA'));
	$list = pg_contact_list_filter(array('role' => 0, 'id' => 1), 'default', array());
	$expected = pg_list_search_where(array('AÇIKLAMA'), array(pg_name_search_column('contacts.first_name')));

	pg_assert_contains($expected['sql'], $list['where'], 'the box condition is the search condition');
	pg_assert_same(contact_list_test_placeholders($list), count($list['params']), 'one value per placeholder');
}

// A dotted Turkish date is read; one that is no date is left out instead of
// failing the query.
function test_contact_list_filter_expiration_date()
{
	contact_list_test_state(array('advanced_filters' => true, 'contact_groups' => array('3'), 'expiration_date' => '31.12.2026'));
	$list = pg_contact_list_filter(array('role' => 0, 'id' => 1), 'default', array());
	pg_assert_contains('(contacts.expiration_date = ?)', $list['where']);
	pg_assert_same(array('2026-12-31', '3'), array_slice($list['params'], -2), 'the date, then the group');

	foreach (array('abc', '32/13/2026', '0000-00-31.12.2026') as $bad) {
		contact_list_test_state(array('advanced_filters' => true, 'contact_groups' => array('3'), 'expiration_date' => $bad));
		$list = pg_contact_list_filter(array('role' => 0, 'id' => 1), 'default', array());
		pg_assert_false(strpos($list['where'], 'contacts.expiration_date = ?') !== false, $bad . ' is left out');
		pg_assert_same(contact_list_test_placeholders($list), count($list['params']), 'one value per placeholder');
	}
}

function test_contact_list_screen_wiring()
{
	$source = pg_test_read_source(dirname(__DIR__) . '/pinegrap/view_contacts.php');

	pg_assert_contains('pg_contact_list_prepare($user, $contact_groups, $_REQUEST)', $source, 'the screen hands its range to the prepare step');
	pg_assert_contains("array('filter' => \$filter, 'list_tab' => \$list_tab)", $source, 'the period links keep the view');
	pg_assert_contains('csv_cell($value)', $source, 'the export guards formula cells');
	pg_assert_true(strpos($source, '$show_hide_contact_group_select = ($filter == \'all_duplicate_contacts\')') < strpos($source, '$output_contact_group_selection = \''), 'the duplicates view hides the group picker before its markup is built');
	pg_assert_contains("ORDER BY contacts.last_name, contacts.first_name, contacts.id\", \$list_filter['params'])", $source, 'the export reads the ids of the view it is on');
}

function test_contact_list_organized_count_counts_changed_contacts_once()
{
	pg_assert_same(0, pg_contact_list_organized_count(array()), 'nothing moved counts nothing');
	pg_assert_same(2, pg_contact_list_organized_count(array(
		4 => array('added' => array(219, 220)),
		5 => array('removed' => array(219)),
	)), 'a contact moved in two groups counts once');
	pg_assert_same(1, pg_contact_list_organized_count(array(
		4 => array('added' => array('7'), 'removed' => array(7)),
		6 => array(),
	)), 'ids are compared as whole numbers; an empty group entry adds nothing');
}

function test_contact_list_organize_dialog_in_page()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_contacts.php');
	$module = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');
	$popup = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/organize_contacts.php');
	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_contacts.php');

	pg_assert_false(strpos($screen, "window.open(\\'organize_contacts.php") !== false, 'Organize Selected opens no popup window');
	pg_assert_contains('data-bs-target="#organize_contacts_dialog"', $screen, 'Organize Selected opens the dialog');
	pg_assert_contains('pgUI.dialog.hide(dialog).then(', $screen, 'the list form is posted once the dialog has closed');
	pg_assert_contains('WHERE " . pg_audience_hand_sql() . "', $module, 'groups filled by rules are not offered');
	pg_assert_contains("go(PATH . SOFTWARE_DIRECTORY . '/view_contacts.php');", $popup, 'the old popup address leads back to the list');
	pg_assert_contains('$number_of_contacts = pg_contact_list_organized_count($moved);', $save, 'only contacts whose groups changed are counted');
	pg_assert_contains("lang('No contact group was selected.')", $save, 'an organize with no group says so');
}

function test_contact_list_posted_group_ids_read_only_text()
{
	pg_assert_same(array('3', '7'), pg_contact_list_posted_group_ids('3,7'), 'the dialog posts a comma-separated list');
	pg_assert_same(array(), pg_contact_list_posted_group_ids(''), 'an empty field names no group');
	pg_assert_same(array(), pg_contact_list_posted_group_ids(array('3')), 'a field sent as an array names no group');
	pg_assert_same(array(), pg_contact_list_posted_group_ids(null), 'a missing field names no group');

	$save = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_contacts.php');
	pg_assert_contains("pg_contact_list_posted_group_ids(\$_POST['add_to_contact_groups'] ?? '')", $save, 'the added groups are read as text');
	pg_assert_contains("pg_contact_list_posted_group_ids(\$_POST['remove_from_contact_groups'] ?? '')", $save, 'the removed groups are read as text');
}

// The mass delete names its groups as plain text: the log line keeps them
// raw (Site Log escapes once), and the screen escapes them where they enter
// the notice. A group the user may not see, or one that is gone, is left
// out rather than named or turned into a PHP warning.
function test_contact_list_deleted_groups_label()
{
	$groups = array(
		array('id' => '3', 'name' => '<img src=x onerror=alert(1)>'),
		array('id' => '7', 'name' => 'Ali & Veli'),
	);
	$none = '[' . lang('None') . ']';
	$all = '[' . lang('All') . ']';

	pg_assert_same('<img src=x onerror=alert(1)>', pg_contact_list_deleted_groups_label(false, array(), '3', $groups));
	pg_assert_same('&lt;img src=x onerror=alert(1)&gt;', h(pg_contact_list_deleted_groups_label(false, array(), '3', $groups)));
	pg_assert_same($all, pg_contact_list_deleted_groups_label(false, array(), $all, $groups));
	pg_assert_same($all, h(pg_contact_list_deleted_groups_label(false, array(), $all, $groups)));
	pg_assert_same($none, pg_contact_list_deleted_groups_label(false, array(), $none, $groups));
	pg_assert_same('', pg_contact_list_deleted_groups_label(false, array(), '99', $groups));

	pg_assert_same($none . ', Ali & Veli', pg_contact_list_deleted_groups_label(true, array($none, '7', '99'), '3', $groups));
	pg_assert_same($none . ', Ali &amp; Veli', h(pg_contact_list_deleted_groups_label(true, array($none, '7', '99'), '3', $groups)));
	pg_assert_same('', pg_contact_list_deleted_groups_label(true, '', '3', $groups));

	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_contacts.php');
pg_assert_contains('pg_contact_list_deleted_groups_label($advanced_filters', $screen, 'the delete notice names the groups through the helper');
	pg_assert_contains("log_activity(lang(array('string'=>'{var:1} contact(s) from contact group(s) ({var:2}) were deleted','vars'=>array(pg_format_number(\$number_of_contacts, 0), \$contact_group_list)))", $screen, 'the log line carries the raw names');
	pg_assert_contains("\$liveform->add_notice(lang(array('string'=>'{var:1} contact(s) from contact group(s) ({var:2}) were deleted','vars'=>array(pg_format_number(\$number_of_contacts, 0), h(\$contact_group_list)))))", $screen, 'the notice carries the escaped names');
}

// With no contact the range starts on the default month, never at the
// timestamp 0 ("January 1, 1970"); a contact stamped 0 is a real start.
function test_contact_list_range_start()
{
	pg_assert_same(null, pg_contact_list_range_start(null), 'no contact: the default month');
	pg_assert_same(null, pg_contact_list_range_start(''), 'no value read');
	pg_assert_same(1700000000, pg_contact_list_range_start('1700000000'), 'the oldest contact');
	pg_assert_same(0, pg_contact_list_range_start('0'), 'a contact stamped 0');

	$now = mktime(12, 0, 0, 12, 1, 2026);
	$state = pg_list_period_state(array(), array(), $now, pg_contact_list_range_start(null));
	pg_assert_same('2026', $state['start_year'], 'the empty list does not start in 1970');
	pg_assert_same(date('Y', pg_contact_list_year_start(null, $now)), '2026', 'the year picker starts this year');
	pg_assert_same(date('Y', pg_contact_list_year_start('1700000000', $now)), '2023', 'the year picker starts with the oldest contact');
}

// The table's empty text: the doors when the site has no contact, the
// driver's own line when a filter matches nothing.
function test_contact_list_empty_text()
{
	$none = pg_contact_list_none_empty();
	pg_assert_contains(h(lang('No contact yet.')), $none, 'the sentence');
	pg_assert_contains('href="add_contact.php"', $none, 'Create Contact');
	pg_assert_contains(h(lang('Create Contact')), $none, 'its label');
	pg_assert_contains('href="import_contacts.php"', $none, 'Import');
	// Two buttons, as the Forms list and Create Campaign draw their doors:
	// two bare links side by side read as one phrase ("Create Contact Import").
	pg_assert_same(2, substr_count($none, 'class="pg-button pg-button-quiet pg-button-sm"'), 'two buttons');
	pg_assert_contains('bi-person-plus', $none, 'Create Contact\'s icon');
	pg_assert_contains('bi-upload', $none, 'Import\'s icon');

	pg_assert_same($none, pg_contact_list_empty_text('all_contacts', false, false), 'no contact on the site');
	pg_assert_same('', pg_contact_list_empty_text('all_contacts', true, false), 'a filter that matches nothing keeps the driver\'s line');
	pg_assert_same(pg_contact_list_hot_empty(true), pg_contact_list_empty_text('hot_contacts', true, true), 'the hot view keeps its own line');
	pg_assert_same(pg_contact_list_hot_empty(false), pg_contact_list_empty_text('hot_contacts', false, false), 'the hot view even with no contact');
}

// The advanced filters' Update with every group unticked posts no
// contact_groups at all; the form's marker tells it from a request that
// does not send the groups (a period arrow, the view picker), so the
// session forgets the groups instead of keeping the old ones.
function test_contact_list_sent_groups()
{
	pg_assert_same(null, pg_contact_list_sent_groups(array('filter' => 'my_subscribers')), 'a request without the form keeps the session');
	pg_assert_same(array(), pg_contact_list_sent_groups(array('contact_groups_sent' => '1')), 'every box unticked');
	pg_assert_same(array('4', '[' . lang('None') . ']'), pg_contact_list_sent_groups(array('contact_groups_sent' => '1', 'contact_groups' => array('4', '[' . lang('None') . ']'))), 'the ticked boxes');
	pg_assert_same(array(), pg_contact_list_sent_groups(array('contact_groups_sent' => '1', 'contact_groups' => 'x')), 'a value that is no list');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_contacts.php');
	pg_assert_contains('<input type="hidden" name="contact_groups_sent" value="1">', $screen, 'the advanced filters form sends the marker');
	pg_assert_contains('$sent_groups = pg_contact_list_sent_groups($_GET);', $screen, 'the screen reads it');
}

// Organize Selected keeps a User's (role 3) contact in one of their groups,
// as the contact card and the list's groups cell do: the removals that
// would leave it in none are not made.
function test_contact_list_organize_removals_keep_a_group()
{
	$may_edit = function ($id) { return in_array((string) $id, array('4', '9'), true); };

	pg_assert_same(array('4'), pg_contact_list_organize_removals(array('role' => 2), array('4'), array('4'), $may_edit), 'a manager may leave no group');
	pg_assert_same(array(), pg_contact_list_organize_removals(array('role' => 3), array('4'), array('4'), $may_edit), 'their only group stays');
	pg_assert_same(array(), pg_contact_list_organize_removals(array('role' => 3), array('4', '9'), array('4', '9'), $may_edit), 'both of their groups stay');
	pg_assert_same(array(), pg_contact_list_organize_removals(array('role' => 3), array('4', '7'), array('4'), $may_edit), 'another user\'s group does not keep it for them');
	pg_assert_same(array('4'), pg_contact_list_organize_removals(array('role' => 3), array('4', '9'), array('4'), $may_edit), 'one of their groups is left');
	pg_assert_same(array('4'), pg_contact_list_organize_removals(array('role' => 3), array('4', '12'), array('4'), function ($id) { return in_array((string) $id, array('4', '12'), true); }), 'a group of theirs filled by rules, which Organize never changes, keeps it');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_contacts.php');
	pg_assert_contains('pg_contact_list_organize_removals($user, pg_contact_quick_member_ids($contact_id), $remove_from_contact_groups, $may_edit)', $screen, 'the organize asks it per contact');
}

// Merge Selected reads each selected contact once: joined to its groups,
// a contact in two groups was a "duplicate" of itself and was merged with
// itself (a merge line in the Audit Trail, nothing merged).
function test_contact_list_merge_selected_reads_each_contact_once()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_contacts.php');
	$start = strpos($screen, "case 'merge':");
	$merge = substr($screen, $start, strpos($screen, '= merge_contacts(', $start) - $start);

	pg_assert_true(strpos($merge, 'contacts_contact_groups_xref') === false, 'the merge read has no group join');
	pg_assert_contains('LEFT JOIN user AS contact_user ON contacts.id = contact_user.user_contact', $merge, 'the account join stays');
}

// The Organize Selected dialog's two Select All switches carry ids of their
// own: the advanced filters' groups list already uses
// multiselect-checkbox-checker-0, and a label pointing at a shared id ticked
// the other list's switch.
function test_contact_list_organize_select_all_ids_are_its_own()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_contacts.php');

	pg_assert_contains("\$checker = 'organize_groups_checker_' . \$organize_list[0];", $screen, 'the dialog names its own switches');
	pg_assert_contains('<input id="multiselect-checkbox-checker-0" class="multiselect-checkbox-checker"', $screen, 'the advanced filters keep theirs');
	pg_assert_false(strpos($screen, "\$checker = 'multiselect-checkbox-checker-'") !== false, 'the dialog no longer shares the advanced filters\' id');
}

// Organize Selected adds only to groups that still exist: a dialog left open
// while the group was deleted wrote rows for a group id nobody has, and the
// contact dropped out of [None] while it showed in no group.
function test_contact_list_existing_group_ids()
{
	pg_assert_same(array(3, 7), pg_contact_list_existing_group_ids(array(3, 9, 7), array('7', '3', '12')), 'a deleted group is left out');
	pg_assert_same(array(), pg_contact_list_existing_group_ids(array(9), array()), 'no group left, nothing added');
	pg_assert_same(array(), pg_contact_list_existing_group_ids(array(), array('3')), 'nothing asked, nothing added');

	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_contacts.php');
	pg_assert_contains("pg_contact_list_existing_group_ids(\$add_split['hand'], db_values(\"SELECT id FROM contact_groups\"))", $save, 'the save asks which groups exist');
}

// A merge pairs contacts by e-mail address: contacts without one are no
// copies of each other. Fed a view with them, every contact without an
// address was merged into one.
function test_contact_merge_addressed_leaves_out_blank_addresses()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php');

	$rows = array(
		array('id' => '1', 'email_address' => 'a@example.com'),
		array('id' => '2', 'email_address' => ''),
		array('id' => '3', 'email_address' => '  '),
		array('id' => '4', 'email_address' => 'A@example.com'),
		array('id' => '5'),
	);

	pg_assert_same(array('1', '4'), array_column(pg_contact_merge_addressed($rows), 'id'), 'only contacts with an address are merged');
	pg_assert_same(array(), pg_contact_merge_addressed(array()), 'nothing in, nothing out');

	$module = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php');
	pg_assert_contains("\$contacts = pg_contact_merge_keyed(\$contacts, \$by_phone['pairs']);", $module, 'merge_contacts() pairs only contacts with an address or, ticked by hand, a shared phone number');
}
