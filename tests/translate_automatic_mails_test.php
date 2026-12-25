<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The subject and the plain-text body of an automatic e-mail (a campaign
 * profile) in the site translation: which profiles are offered, when they are
 * read, and that a translation is drawn before the fields are filled in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function translate_automatic_mails_profile($values = array())
{
	return $values + array('enabled' => '1', 'action' => 'order_shipped', 'format' => 'plain_text',
		'subject' => 'Your order ^^order_number^^ is on its way',
		'body' => "Hello,\r\n\r\nWe sent your order ^^order_number^^.\r\n^^tracking_url^^");
}

// The subject and the plain body, each one whole text with its lines.
function test_translate_automatic_mails_segments()
{
	pg_tr_load();

	$segments = pg_tr_campaign_profile_segments(translate_automatic_mails_profile());

	pg_assert_same(array('subject', 'body'), array_column($segments, 'field'));
	pg_assert_same(array(0, 1), array_column($segments, 'position'));
	pg_assert_same("Hello,\n\nWe sent your order ^^order_number^^.\n^^tracking_url^^", $segments[1]['text']);

	// The hash the mail looks up is that of the text as it is stored.
	pg_assert_same(pg_tr_hash(pg_tr_normalize(translate_automatic_mails_profile()['body'], 'text'), 'text'), $segments[1]['hash']);

	// A changed text is another one: pending, not the old translation.
	$changed = pg_tr_campaign_profile_segments(translate_automatic_mails_profile(array('subject' => 'Your order left us')));
	pg_assert_true($changed[0]['hash'] !== $segments[0]['hash']);
	pg_assert_same($segments[1]['hash'], $changed[1]['hash']);
}

// Only words an e-mail about an order sends are offered.
function test_translate_automatic_mails_only_what_is_sent()
{
	pg_tr_load();

	pg_assert_same(array('subject'), array_column(pg_tr_campaign_profile_segments(translate_automatic_mails_profile(array('format' => 'html'))), 'field'), 'an HTML body is a page');
	pg_assert_same(array(), pg_tr_campaign_profile_segments(translate_automatic_mails_profile(array('enabled' => '0'))), 'a profile that is off');
	pg_assert_same(array('body'), array_column(pg_tr_campaign_profile_segments(translate_automatic_mails_profile(array('subject' => '^^order_number^^'))), 'field'), 'a field alone');

	foreach (array('order_abandoned', 'order_completed', 'order_delivered', 'product_ordered', 'subscription_failed', 'access_ending') as $action) {
		pg_assert_same(2, count(pg_tr_campaign_profile_segments(translate_automatic_mails_profile(array('action' => $action)))), $action);
	}

	foreach (array('booking_reminder', 'credit_issued', 'contact_group_joined', 'email_campaign_sent', 'custom_form_submitted', 'calendar_event_reserved') as $action) {
		pg_assert_same(array(), pg_tr_campaign_profile_segments(translate_automatic_mails_profile(array('action' => $action))), $action . ' names no order');
	}

	pg_assert_contains("enabled = 1 AND action IN ('order_abandoned',", pg_tr_campaign_profiles_sql());
	pg_assert_contains(" AND id = '7'", pg_tr_campaign_profiles_sql('7'));
}

// A group of its own; its scope and its save's scope name its rows.
function test_translate_automatic_mails_group()
{
	pg_tr_load();

	$groups = pg_tr_owner_groups();

	pg_assert_same(array('campaign_profile'), $groups['mails']['types']);
	pg_assert_same(lang('Automatic e-mails'), $groups['mails']['label']);
	pg_assert_same(array(array('campaign_profile', '*')), pg_tr_scope_owners('group:mails'));
	pg_assert_same(array(array('campaign_profile', 5)), pg_tr_scope_owners('campaign_profile:5'));
	pg_assert_same($groups['mails']['label'], pg_tr_activity_scope_label('campaign_profile:5', $groups, array()));

	$lines = pg_tr_screen_use_lines(array(array('owner_type' => 'campaign_profile', 'owner_id' => 5)), array('campaign_profile:5' => 'Shipped <plain>'));
	pg_assert_same(array('Shipped <plain>'), array_column($lines, 'label'));
	pg_assert_same(array(array('group' => 'mails')), array_column($lines, 'scope'));
	pg_assert_same('Shipped <plain>', pg_tr_owner_name('campaign_profile', 'Shipped <plain>'), 'a name typed as plain text');

	$context = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/context.php');
	pg_assert_same(4, substr_count($context, "'campaign_profile'"), 'the order, the owners, the names and their query');
}

// In the site's own language, and for an e-mail about no order, the profile
// goes out as it is written.
function test_translate_automatic_mails_unchanged()
{
	$profile = translate_automatic_mails_profile();

	pg_assert_same($profile, pg_auto_campaign_words_translated($profile, 12), 'no other language is held');
	pg_assert_same($profile, pg_auto_campaign_words_translated($profile, 0));
	pg_assert_same($profile, pg_auto_campaign_words_translated($profile, ''));
}

// Both places translate the stored text, before a field is filled in.
function test_translate_automatic_mails_drawn_before_the_fields()
{
	$mail = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');
	$loop = substr($mail, strpos($mail, 'foreach ($email_campaign_profiles as $email_campaign_profile) {'));
	$drawn = strpos($loop, '$email_campaign_profile = pg_auto_campaign_words_translated($email_campaign_profile, $order_id);');
	pg_assert_true(($drawn !== false) && ($drawn < strpos($loop, "\$email_campaign_profile['subject']")));

	$present = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/campaign_present_text.php');
	$present = substr($present, strpos($present, 'function pg_campaign_present_text('));
	$drawn = strpos($present, 'pg_auto_campaign_words_translated(');
	pg_assert_true(($drawn !== false) && ($drawn > strpos($present, 'pg_auto_campaign_renderer_language();')) && ($drawn < strpos($present, '$build = function')));
}

// Every write of a profile reads its words again, before its waiting mails
// take the present text.
function test_translate_automatic_mails_read_on_every_write()
{
	pg_assert_true(in_array('campaign_profile', pg_tr_saved_owner_types(), true));

	foreach (array('includes/fn/email_campaign_profiles.php' => 3, 'import_email_campaign_profiles.php' => 2,
		'includes/fn/campaign_profile_switch.php' => 3, 'includes/fn/install_first_day.php' => 1) as $file => $count) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($count, preg_match_all('/(?<!function )pg_email_campaign_profile_texts_read\(/', $source), $file);

		$refresh = strpos($source, 'pg_campaign_present_refresh_profile(');

		if ($refresh !== false) {
			pg_assert_true(strpos($source, 'pg_email_campaign_profile_texts_read($') < $refresh, $file . ': read first');
		}
	}
}
