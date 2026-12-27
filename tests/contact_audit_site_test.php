<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for contact lines written on the storefront and by the contact
 * merge: pg_audit_as_site() switches the trail's source to "site" (the
 * member, nobody for a guest; a job stays a job), the source is offered by
 * the audit screen, its filter and the API, every storefront contact writer
 * records through pg_audit_site_record*(), merge_contacts() writes its
 * lines in both of its merge branches, the membership and recurring payment
 * jobs write theirs as a job and the checkout tax fill writes one line. The writers need a database and are
 * checked in their source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function contact_audit_site_test_source($relative)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $relative);
}

function test_contact_audit_site_switch_names_a_site_visitor()
{
	pg_assert_false(pg_audit_as_site(), 'off by default');
	pg_assert_false(pg_audit_as_site(true), 'turning it on returns the previous state');
	pg_assert_same(array('source' => 'site', 'user_id' => 0, 'username' => ''), pg_audit_actor(), 'a guest on the site');

	pg_audit_as_job(true);
	pg_assert_same('job', pg_audit_actor()['source'], 'a job stays a job');
	pg_audit_as_job(false);

	pg_assert_true(pg_audit_as_site(false), 'turning it off returns the previous state');
	pg_assert_same('job', pg_audit_actor()['source'], 'off again: the command line is a job');
}

function test_contact_audit_site_source_is_offered_everywhere()
{
	pg_assert_true(in_array('site', pg_audit_sources(), true), 'site is a source');
	pg_assert_true(max(array_map('strlen', pg_audit_sources())) <= 8, 'every source fits audit_log.source VARCHAR(8)');

	$filters = pg_audit_view_filters(array('source' => 'site'));
	pg_assert_same('site', $filters['source'], 'the screen filter keeps site');
	pg_assert_true(pg_audit_view_label('source', 'site') !== 'site', 'site has a label');

	pg_assert_true(strpos(contact_audit_site_test_source('view_audit_log.php'), 'foreach (pg_audit_sources() as $audit_view_source_name)') !== false, 'the screen lists pg_audit_sources()');
	pg_assert_true(strpos(contact_audit_site_test_source('includes/api/schema.php'), "'values' => array('panel', 'api', 'job', 'site')") !== false, 'the API names site');
}

function test_contact_audit_site_storefront_writers_record_their_contacts()
{
	$writers = array(
		'includes/fn/auth.php'      => 3,
		'includes/fn/signin.php'    => 1,
		'includes/fn/member_profile.php' => 2,
		'billing_information.php'   => 1,
		// The contact both checkouts write, and the create line of one the
		// billing step or the express order made.
		'includes/fn/checkout_contact.php' => 2,
		'express_order.php'         => 1,
		// The membership renewal of an order line (pg_order_complete_line_membership())
		// and the reward program's membership (pg_order_complete_rewards()).
		'includes/fn/order_completion.php' => 3,
		// Each of the two forms writes the member's account as well.
		'email_preferences.php'     => 3,
		// An address that stays opted out, and the unsubscribe of a mail.
		'includes/fn/email_address_moved.php' => 2,
		'affiliate_sign_up_form.php' => 3,
		'includes/fn/form_gives.php' => 2,
	);

	foreach ($writers as $file => $count) {
		pg_assert_same($count, preg_match_all('/pg_audit_site_record(?:_many)?\(/', contact_audit_site_test_source($file)), $file . ' records its contact writes as a site visitor');
	}
}

function test_contact_audit_site_merge_writes_its_lines_in_both_branches()
{
	$source = contact_audit_site_test_source('includes/fn/contacts.php');

	pg_assert_same(2, substr_count($source, 'pg_contact_merge_write($child[\'id\'],') + substr_count($source, 'pg_contact_merge_write($remaining_orphan[\'id\'],'), 'both branches write through one function');
	pg_assert_same(1, substr_count($source, '$audit_before = pg_contact_merge_audit_before('), 'which reads the rows before it writes');
	pg_assert_same(1, substr_count($source, 'pg_contact_merge_audit($keep_id, $audit_before);'), 'and writes the lines');
	pg_assert_true(strpos($source, "pg_audit('merge', 'contact'") !== false, 'one merge line for the contact that stays');
	pg_assert_true(pg_audit_view_label('action', 'merge') !== 'merge', 'merge has a label');
}

function test_contact_audit_jobs_record_their_contacts_as_a_job()
{
	foreach (array('membership_job.php', 'recurring_payment_job.php') as $file) {
		$source = contact_audit_site_test_source($file);

		pg_assert_true(strpos($source, 'pg_audit_as_job(true);') !== false, $file . ' writes as a job, also when opened from the panel');
	}

	$source = contact_audit_site_test_source('membership_job.php');
	pg_assert_same(1, substr_count($source, "pg_audit_fetch('contacts'"), 'the membership job reads its contact before the save');
	pg_assert_same(1, substr_count($source, "pg_audit_record('update', 'contacts'"), 'and writes its contact line');

	// The payment job's contacts are written by the function a cancelled
	// order goes through, a line for each of them.
	$source = contact_audit_site_test_source('includes/fn/order_membership_back.php');
	pg_assert_same(1, substr_count($source, "pg_audit_fetch_by('contacts', 'member_id'"), 'the shared function reads the contacts before the save');
	pg_assert_same(1, substr_count($source, "pg_audit_record_many('update', 'contacts'"), 'and writes their lines');
}

function test_contact_audit_checkout_tax_fill_records_once()
{
	$source = contact_audit_site_test_source('includes/fn/contacts.php');

	pg_assert_true(strpos($source, "pg_audit_site_record('update', 'contacts', \$contact_id, \$audit_before);") !== false, 'the tax fill writes its line as a site visitor');
	pg_assert_true(strpos($source, 'if ($filled && $audit)') !== false, 'only a fill that took the number writes one');

	// A contact the checkout made gets its create line after the fill, so the
	// fill writes none for it.
	pg_assert_true(strpos(contact_audit_site_test_source('billing_information.php'), "\$liveform, !\$contact_taken['made']);") !== false, 'the billing step leaves a new contact to its create line');
	pg_assert_same(4, substr_count(contact_audit_site_test_source('includes/fn/checkout_contact.php'), '(int) $user_id, $traced);'), 'the fills and the consents ask the caller');
	pg_assert_true(strpos(contact_audit_site_test_source('express_order.php'), "\$liveform, !\$contact_taken['made']);") !== false, 'the express order leaves a new contact to its create line');
}
