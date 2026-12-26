<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An automatic campaign still waiting to go out takes its profile's present
 * text (includes/fn/campaign_present_text.php): the text as a whole or not
 * at all, the sender always, the person's own fields filled again, never a
 * campaign changed by hand; and the places that ask for it.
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
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_present_text.php');

// A waiting reminder of a shop in Portugal beside its profile, corrected
// since the sign-up.
function campaign_present_text_test_row(array $over = array())
{
	return $over + array(
		'id' => '7', 'email_campaign_profile_id' => '3', 'action' => 'calendar_event_reserved', 'action_item_id' => '12', 'order_id' => '0',
		'created_timestamp' => '1766530800', 'page_name' => null, 'page_type' => null,
		'subject' => 'Aula de amanhã', 'profile_subject' => 'Aula de amanhã às 19h00',
		'format' => 'plain_text', 'profile_format' => 'plain_text',
		'body' => 'Olá ^^first_name^^: https://meet.example/old', 'profile_body' => 'Olá ^^first_name^^: https://meet.example/new',
		'page_id' => '0', 'profile_page_id' => '0',
		'from_name' => 'Loja', 'profile_from_name' => 'Loja Lisboa',
		'from_email_address' => 'a@loja.example', 'profile_from_email_address' => 'a@loja.example',
		'reply_email_address' => '', 'profile_reply_email_address' => '',
		'bcc_email_address' => '', 'profile_bcc_email_address' => '',
		'purpose' => 'transactional', 'profile_purpose' => 'transactional',
	);
}

// Refreshes the given rows in a process with a faked database, and gives the
// queries it read by and the writes it made.
function campaign_present_text_test_refresh(array $rows, array $fields = array(), $background = true)
{
	$script = '$rows = ' . var_export($rows, true) . '; $fields = ' . var_export($fields, true) . '; $background = ' . var_export($background, true) . ';' . <<<'PHP'

define('PG_FUNCTIONS_DIR', $pg_dir);
$reads = array();
$writes = array();

function db_items($sql) { global $rows, $reads; $reads[] = $sql; return $rows; }
function db_item($sql) { return array('page_tree_code' => '<p>^^first_name^^</p>', 'style_code' => ''); }
function db_value($sql) { return ''; }
function db_q($sql, array $params = array()) { global $writes; $writes[] = array($sql, $params); return false; }
function e($text) { return addslashes((string) $text); }
function _expand_shared_refs($html) { return $html; }
function pg_email_retry_ready() { return true; }
function pg_cron_is_background_run() { global $background; return $background; }
function pg_tr_request_language($code) { return ''; }
function pg_tr_served_languages() { return array(); }
function pg_tr_data_text($text) { return $text; }
function pg_auto_campaign_order_language($order_id) { return ''; }
function pg_site_lang(callable $build) { return $build(); }
function pg_credit_mail_actions() { return array('credit_issued', 'credit_expiring'); }
function pg_credit_mail_content($id) { global $fields; return $fields ? array('card' => array('id' => $id), 'fields' => $fields) : null; }
function pg_mail_merge_contact_fields($contact) { return array(array('name' => 'name', 'data' => ''), array('name' => 'first_name', 'data' => ''), array('name' => 'last_name', 'data' => '')); }
function replace_variables($properties)
{
	foreach ($properties['fields'] as $field) {
		$properties['content'] = str_replace('^^' . $field['name'] . '^^', $field['data'], $properties['content']);
	}
	return $properties['content'];
}

require($pg_dir . '/includes/fn/campaign_present_text.php');
pg_campaign_present_refresh_due(25);
echo json_encode(array('reads' => $reads, 'writes' => $writes));
PHP;

	return pg_test_php_run($script);
}

// The columns a write sets.
function campaign_present_text_test_columns($write)
{
	preg_match('/SET (.*?)\s+WHERE/s', $write[0], $match);

	return explode(' = ?, ', substr($match[1], 0, -4));
}

function test_campaign_present_text_waiting_reminder_follows_its_profile()
{
	$run = campaign_present_text_test_refresh(array(campaign_present_text_test_row()));

	if ($run === null) {
		return;
	}

	pg_assert_same(1, count($run['writes'] ?? array()), 'one write' . ($run['error'] ?? ''));
	$write = $run['writes'][0];
	pg_assert_same(array('subject', 'body', 'from_name'), campaign_present_text_test_columns($write), 'what differs is written, nothing else');
	pg_assert_same(array('Aula de amanhã às 19h00', 'Olá ^^first_name^^: https://meet.example/new', 'Loja Lisboa', '7'), $write[1], 'the corrected text; the name is left for the send');

	foreach (array('start_time', 'last_modified', 'email_recipients SET', 'status =') as $kept) {
		pg_assert_false(strpos(substr($write[0], 0, strpos($write[0], 'WHERE')), $kept), 'not touched: ' . $kept);
	}
}

function test_campaign_present_text_same_text_writes_nothing()
{
	$row = campaign_present_text_test_row();

	foreach (array('subject', 'body', 'from_name') as $column) {
		$row[$column] = $row['profile_' . $column];
	}

	$run = campaign_present_text_test_refresh(array($row));
	$run === null || pg_assert_same(array(), $run['writes'] ?? $run, 'nothing to write');
}

function test_campaign_present_text_who_follows()
{
	$run = campaign_present_text_test_refresh(array(campaign_present_text_test_row()));

	if ($run === null) {
		return;
	}

	$read = $run['reads'][0];
	$write = $run['writes'][0][0];

	foreach (array($read, $write) as $sql) {
		pg_assert_contains("email_campaigns.type = 'automatic'", $sql, 'an automatic campaign');
		pg_assert_contains("email_campaigns.status IN ('ready', 'paused')", $sql, 'still waiting');
		pg_assert_contains('email_campaigns.last_modified_timestamp = email_campaigns.created_timestamp', $sql, 'not changed by hand');
		pg_assert_contains("email_recipients.complete = '1'", $sql, 'not sent');
		pg_assert_contains('email_recipients.claimed_at > 0', $sql, 'not on its way out');
	}

	pg_assert_contains("email_campaign_profiles.enabled = '1'", $read, 'a profile switched off says nothing more');
	pg_assert_contains('INNER JOIN email_campaign_profiles', $read, 'nor one deleted');
	pg_assert_contains('LIMIT 25', $read, 'no more than the run sends');
}

function test_campaign_present_text_fields_of_the_person()
{
	$row = campaign_present_text_test_row(array('action' => 'credit_expiring', 'profile_subject' => 'Saldo: ^^credit_left^^', 'profile_body' => 'Restam ^^credit_left^^, ^^first_name^^'));
	$run = campaign_present_text_test_refresh(array($row), array(array('name' => 'credit_left', 'data' => '€12,50', 'type' => '')));

	if ($run === null) {
		return;
	}

	pg_assert_same(array('Saldo: €12,50', 'Restam €12,50, ^^first_name^^'), array_slice($run['writes'][0][1] ?? $run, 0, 2), 'filled from the card as it is now');

	$gone = campaign_present_text_test_refresh(array($row));
	pg_assert_same(array('from_name'), campaign_present_text_test_columns($gone['writes'][0]), 'a card that is gone: the text stays, the sender follows');
}

function test_campaign_present_text_lost_fields_keep_the_text()
{
	$row = campaign_present_text_test_row(array('action' => 'order_shipped', 'profile_body' => 'Siga a encomenda: ^^tracking_url^^'));
	$run = campaign_present_text_test_refresh(array($row));

	if ($run === null) {
		return;
	}

	pg_assert_same(array('from_name'), campaign_present_text_test_columns($run['writes'][0]), 'no raw field and no half text');

	$row['profile_body'] = 'A caminho, ^^first_name^^';
	$run = campaign_present_text_test_refresh(array($row));
	pg_assert_same(array('subject', 'body', 'from_name'), campaign_present_text_test_columns($run['writes'][0]), 'without such a field it follows');
}

function test_campaign_present_text_page_that_reads_the_person()
{
	foreach (array('order receipt', 'custom form confirmation') as $type) {
		pg_assert_true(pg_campaign_present_page_reads_person($type, '<p>x</p>'), $type);
	}

	foreach (array('<dregion>a</dregion>', '<?php echo 1; ?>', '<!--pg-custom-php:3-->', '<!--pg-system-widget:9-->') as $code) {
		pg_assert_true(pg_campaign_present_page_reads_person('standard', $code), $code);
	}

	pg_assert_false(pg_campaign_present_page_reads_person('standard', '<pregion></pregion><p>Olá</p>'), 'a page of texts');

	$row = campaign_present_text_test_row(array('action' => 'order_completed', 'profile_format' => 'html', 'format' => 'html', 'profile_page_id' => '5', 'page_id' => '5', 'page_name' => 'mail', 'page_type' => 'order receipt'));
	$run = campaign_present_text_test_refresh(array($row));
	$run === null || pg_assert_same(array('from_name'), campaign_present_text_test_columns($run['writes'][0]), 'a receipt keeps the text drawn for its buyer');

	$row['page_name'] = null;
	$run = campaign_present_text_test_refresh(array($row));
	$run === null || pg_assert_same(array('from_name'), campaign_present_text_test_columns($run['writes'][0]), 'so does one whose page is deleted');
}

function test_campaign_present_text_language_of_the_body()
{
	pg_assert_same('pt-br', pg_campaign_present_body_language('html', '<!DOCTYPE html><html class="a" lang="pt-br"><body>'), 'the page says it');
	pg_assert_same('', pg_campaign_present_body_language('html', '<html><body><p lang="de">'), 'a part of it does not');
	pg_assert_same('de', pg_campaign_present_body_language('plain_text', 'https://shop.example/pinegrap/booking_manage.php?b=1&t=x&pg_lang=de'), 'a link in a plain text');
}

function test_campaign_present_text_places()
{
	$job = pg_test_read_source(PG_FUNCTIONS_DIR . '/email_campaign_job.php');
	$refresh = strpos($job, 'pg_campaign_present_refresh_due(');
	pg_assert_true(($refresh !== false) && ($refresh > strpos($job, 'pg_email_campaigns_close_begun(')) && ($refresh < strpos($job, 'LIMIT $number_of_emails')), 'the job, before it reads who is due');

	$view = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_email_campaign.php');
	$at = strpos($view, 'pg_campaign_present_refresh_one($id)');
	pg_assert_true(($at !== false) && ($at > strpos($view, 'validate_email_access($user)')) && ($at < strpos($view, 'FROM email_campaigns' . "\n")), 'the preview, before it reads the campaign');
	pg_assert_contains("(\$user['role'] < 3)", $view, 'and only for somebody who may see it');

	pg_assert_contains('pg_campaign_present_refresh_profile($profile_id)', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_profiles.php'), 'the form and the API');
	pg_assert_contains('pg_campaign_present_refresh_profile($id)', pg_test_read_source(PG_FUNCTIONS_DIR . '/import_email_campaign_profiles.php'), 'the import');
}

// A mail drawn in the site's own language takes the page's own body, also
// while another language's draw has let the renderer ask for translations.
function test_campaign_present_text_own_language_body_is_the_page()
{
	$drawn = pg_tr_hold_language(pg_tr_source_language(), function () {
		return pg_tr_page_body(1, '<html lang="en"><body>Olá</body></html>', 'style', '');
	});

	pg_assert_same('<html lang="en"><body>Olá</body></html>', $drawn, 'the stored body, no translated copy');
}
