<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the checkout writing the billing e-mail to the buyer's contact
 * (billing_information.php, submit_order.php, express_order.php): an address
 * that had unsubscribed stays unsubscribed where the e-mail box was not
 * drawn, and campaign e-mails that wait for their send time follow.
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

// The three checkout handlers, white space folded.
function _checkout_billing_email_sources()
{
	$sources = array();

	foreach (array('billing_information.php', 'submit_order.php', 'express_order.php') as $file) {
		$sources[$file] = (string) preg_replace('/\s+/', ' ', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file));
	}

	return $sources;
}

// The opt-out is looked at only where the box gave no answer to write (null:
// a contact found, box not drawn) and the address is another one. The
// contact's own 0 counts for a signed-in buyer only.
function test_checkout_billing_email_keeps_an_unsubscribe()
{
	foreach (_checkout_billing_email_sources() as $file => $source) {
		pg_assert_contains(
			"if ((\$contact_opt_in === null) && pg_email_given(\$contact_old_email, \$liveform->get_field_value('billing_email_address'))) {"
				. " pg_email_keep_opt_out((int) \$contact_id, \$liveform->get_field_value('billing_email_address'), true, ((int) \$user_id > 0)); }",
			$source,
			$file . ': the opt-out holds');
		pg_assert_contains("pg_email_move_waiting_mail(\$contact_old_email, \$liveform->get_field_value('billing_email_address'));", $source, $file . ': the waiting e-mails');
	}
}

// The old address is read before the UPDATE; the opt-out is kept after it and
// before the contact's audit line, which then shows the value it ends with.
function test_checkout_billing_email_order_of_the_steps()
{
	foreach (_checkout_billing_email_sources() as $file => $source) {
		$at = 0;

		foreach (array(
			"\$contact_old_email = db_value(\"SELECT email_address FROM contacts WHERE id = '\" . (int) \$contact_id . \"'\");",
			'UPDATE contacts',
			"output_error('Query failed.');",
			'pg_email_keep_opt_out(',
			'pg_email_move_waiting_mail(',
			"pg_audit_site_record('update', 'contacts', (int) \$contact_id, \$audit_before);",
			'pg_consent_log_checkout(',
		) as $step) {
			$found = strpos($source, $step, $at);
			pg_assert_true($found !== false, $file . ': in its place: ' . $step);
			$at = ($found === false) ? $at : $found;
		}
	}
}
