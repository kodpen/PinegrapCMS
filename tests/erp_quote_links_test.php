<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the guest links of sales quotes (includes/erp/quote_links.php,
 * erp_quote.php) that need no database: where a link stands, the kept parts
 * of its token, its end of day, issuing and accepting as the code reads,
 * the migration step, get_tables() and the firewall's list.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/quote_links.php');
require_once(PG_FUNCTIONS_DIR . '/waf.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function erp_quote_links_test_link(array $over = array())
{
	return array_merge(array('expires_at' => 0, 'used_at' => 0, 'revoked_at' => 0), $over);
}

function erp_quote_links_test_quote(array $over = array())
{
	return array_merge(array('status' => 'open', 'valid_until' => date('Y-m-d', strtotime('+10 days')), 'invoice_status' => ''), $over);
}

function test_erp_quote_link_state_of_the_link()
{
	$now = time();
	$quote = erp_quote_links_test_quote();

	pg_assert_same('open', erp_quote_link_state(erp_quote_links_test_link(), $quote, $now), 'fresh');
	pg_assert_same('open', erp_quote_link_state(erp_quote_links_test_link(array('expires_at' => $now)), $quote, $now), 'its last second');
	pg_assert_same('used', erp_quote_link_state(erp_quote_links_test_link(array('used_at' => $now - 5)), erp_quote_links_test_quote(array('status' => 'accepted')), $now), 'used');
	pg_assert_same('revoked', erp_quote_link_state(erp_quote_links_test_link(array('revoked_at' => $now - 5)), $quote, $now), 'revoked');
	pg_assert_same('revoked', erp_quote_link_state(erp_quote_links_test_link(array('revoked_at' => 1, 'used_at' => 1)), $quote, $now), 'revoked wins');
	pg_assert_same('expired', erp_quote_link_state(erp_quote_links_test_link(array('expires_at' => $now - 1)), erp_quote_links_test_quote(array('valid_until' => date('Y-m-d', strtotime('-1 day', $now)))), $now), 'expired by date');
}

// The link runs to the end of the quote's valid until day as it stands now:
// a date moved on after the link was made (an edit, or Open again on an
// expired quote) moves the link with it, as the Guest link card promises.
function test_erp_quote_link_follows_the_quote_date()
{
	$now = time();
	$issued_for = erp_quote_links_test_link(array('expires_at' => $now - 60));

	pg_assert_same('open', erp_quote_link_state($issued_for, erp_quote_links_test_quote(), $now), 'valid until moved on after the link was made');
	pg_assert_same('expired', erp_quote_link_state(erp_quote_links_test_link(array('expires_at' => $now + 86400)), erp_quote_links_test_quote(array('valid_until' => date('Y-m-d', strtotime('-1 day', $now)))), $now), 'valid until moved back');
	pg_assert_same('open', erp_quote_link_state($issued_for, erp_quote_links_test_quote(array('valid_until' => '0000-00-00')), $now), 'a quote without a date');
	pg_assert_same((int) mktime(23, 59, 59, 12, 31, 2026), erp_quote_link_runs_until(erp_quote_links_test_quote(array('valid_until' => '2026-12-31'))), 'what the card prints');
}

function test_erp_quote_link_state_asks_the_quote()
{
	$now = time();
	$link = erp_quote_links_test_link();
	$past = date('Y-m-d', strtotime('-2 days'));

	pg_assert_same('expired', erp_quote_link_state($link, erp_quote_links_test_quote(array('valid_until' => $past)), $now), 'expired quote');
	pg_assert_same('closed', erp_quote_link_state($link, erp_quote_links_test_quote(array('status' => 'invoiced', 'invoice_status' => 'issued')), $now), 'invoiced');
	pg_assert_same('closed', erp_quote_link_state($link, erp_quote_links_test_quote(array('status' => 'cancelled')), $now), 'cancelled');
	pg_assert_same('closed', erp_quote_link_state($link, erp_quote_links_test_quote(array('status' => 'rejected')), $now), 'rejected');
	pg_assert_same('accepted', erp_quote_link_state($link, erp_quote_links_test_quote(array('status' => 'accepted')), $now), 'accepted another way');
	pg_assert_same('closed', erp_quote_link_state($link, erp_quote_links_test_quote(array('signed' => 1)), $now), 'signed, then opened again');
}

// A used link reads "accepted" only while the quote stands accepted (or went
// on to an invoice): a link claimed for a quote whose move was refused, or
// that was cancelled later, is shown as closed.
function test_erp_quote_link_used_follows_the_saved_state()
{
	$now = time();
	$used = erp_quote_links_test_link(array('used_at' => $now - 5));

	pg_assert_same('used', erp_quote_link_state($used, erp_quote_links_test_quote(array('status' => 'accepted', 'signed' => 1)), $now), 'accepted through it');
	pg_assert_same('used', erp_quote_link_state($used, erp_quote_links_test_quote(array('status' => 'invoiced', 'invoice_status' => 'draft', 'signed' => 1)), $now), 'accepted, then invoiced');
	pg_assert_same('closed', erp_quote_link_state($used, erp_quote_links_test_quote(array('status' => 'cancelled', 'signed' => 1)), $now), 'cancelled');
	pg_assert_same('closed', erp_quote_link_state($used, erp_quote_links_test_quote(array('status' => 'rejected', 'signed' => 1)), $now), 'signed, then rejected by staff');
	pg_assert_same('closed', erp_quote_link_state($used, erp_quote_links_test_quote(array('status' => 'open', 'signed' => 1)), $now), 'opened again');
	pg_assert_same('revoked', erp_quote_link_state(erp_quote_links_test_link(array('used_at' => 1, 'revoked_at' => 1)), erp_quote_links_test_quote(array('status' => 'cancelled')), $now), 'revoked still wins');
}

// The claim, the signature and the status move are one transaction under the
// quote's row lock; a refused move rolls all of it back.
function test_erp_quote_link_accept_under_the_quote_lock()
{
	$source = pg_test_function_source('erp_quote_link_accept');
	$begin = strpos($source, 'erp_tx_begin()');
	$lock = strpos($source, 'FOR UPDATE');
	$state = strpos($source, 'erp_quote_link_state(');
	$claim = strpos($source, 'SET used_at = UNIX_TIMESTAMP()');
	$move = strpos($source, '$moved = erp_quote_set_status(');
	$commit = strpos($source, 'erp_tx_commit()');
	$signed = strpos($source, "'erp.quote.signed'");

	pg_assert_true(($begin !== false) && ($lock !== false) && ($begin < $lock), 'the transaction opens, then the quote row is locked');
	pg_assert_true(($state !== false) && ($lock < $state), 'the state is read under the lock');
	pg_assert_true(($claim !== false) && ($state < $claim), 'before the link is claimed');
	pg_assert_true(($move !== false) && ($claim < $move), 'the move\'s answer is kept');
	pg_assert_contains("if (!\$moved['success'])", $source, 'and a refused move is not reported as accepted');
	pg_assert_contains('erp_quote_signature_undo($stored)', $source, 'a refusal rolls back');
	pg_assert_contains('erp_tx_rollback()', pg_test_function_source('erp_quote_signature_undo'), 'through the transaction');
	pg_assert_true(($commit !== false) && ($move < $commit) && ($commit < $signed), 'signed is announced after the commit');
}

// The first plain read of a transaction fixes what every later plain read
// sees: with the link read before the quote's lock, a quote changed while
// the customer's request waited for that lock was compared, signed and
// accepted by its old lines. The lock is the transaction's first statement.
function test_erp_quote_link_accept_reads_nothing_before_the_lock()
{
	$source = pg_test_function_source('erp_quote_link_accept');
	$begin = strpos($source, 'if (!erp_tx_begin())');
	$lock = strpos($source, 'FOR UPDATE');

	pg_assert_true(($begin !== false) && ($lock !== false) && ($begin < $lock), 'the lock is in the transaction');

	$between = substr($source, $begin, $lock - $begin);

	pg_assert_false(strpos($between, 'erp_quote_link_for_token(') !== false, 'the link is not read between the transaction\'s start and the lock');
	pg_assert_same(1, preg_match_all('/SELECT/', $between), 'the locking read is the first read');
	pg_assert_true(strpos($source, 'erp_quote_link_for_token(', $lock) !== false, 'the link is read again under the lock');
}

function test_erp_quote_link_token_parts_and_shape()
{
	$token = pg_short_link_new_token();
	$parts = erp_quote_link_token_parts($token);

	pg_assert_true(erp_quote_link_token_shape($token), 'a new token');
	pg_assert_false(erp_quote_link_token_shape(substr($token, 0, 42)), 'one short');
	pg_assert_false(erp_quote_link_token_shape(array($token)), 'a list');
	pg_assert_same(hash('sha256', $token), $parts['hash']);
	pg_assert_same(64, strlen($parts['hash']), 'fits CHAR(64)');
	pg_assert_same(substr($token, 0, 6), $parts['hint']);
	pg_assert_true(strlen($parts['hint']) <= 8, 'fits VARCHAR(8)');
}

function test_erp_quote_link_expires_at_end_of_day()
{
	pg_assert_same((int) mktime(23, 59, 59, 11, 30, 2026), erp_quote_link_expires_at('2026-11-30'));
	pg_assert_same(0, erp_quote_link_expires_at('0000-00-00'), 'no date');
	pg_assert_same(0, erp_quote_link_expires_at('2026-02-30'), 'no such day');
}

// The lookup compares by hash with hash_equals.
function test_erp_quote_link_lookup_by_hash()
{
	$source = pg_test_function_source('erp_quote_link_for_token');

	pg_assert_contains('erp_quote_link_token_shape(', $source);
	pg_assert_contains('token_hash = ', $source);
	pg_assert_contains('hash_equals(', $source);
}

// A new link revokes the earlier live ones before it is written.
function test_erp_quote_link_issue_revokes_earlier_links()
{
	$issue = pg_test_function_source('erp_quote_link_issue');
	$revoke = pg_test_function_source('erp_quote_link_revoke');

	pg_assert_true(strpos($issue, 'erp_quote_link_revoke(') !== false, 'revokes');
	pg_assert_true(strpos($issue, 'erp_quote_link_revoke(') < strpos($issue, 'INSERT INTO erp_quote_links'), 'before the new row');
	pg_assert_contains('erp_quote_link_expires_at(', $issue, 'expires with valid_until');
	pg_assert_contains('SET revoked_at = UNIX_TIMESTAMP()', $revoke);
	pg_assert_contains('revoked_at = 0 AND used_at = 0', $revoke, 'only live links');
	pg_assert_false(stripos($revoke, 'DELETE') !== false, 'rows are never deleted');
}

// A link sent by e-mail replaces the live one only after the e-mail has
// gone: a refused address or a failed send used to revoke the customer's
// link while the new one reached nobody.
function test_erp_quote_link_mail_rotates_after_the_send()
{
	$issue = pg_test_function_source('erp_quote_link_issue');
	pg_assert_contains('function erp_quote_link_issue($quote_id, $user_id, $replace = true)', $issue);
	pg_assert_contains("if (\$replace) {\n        erp_quote_link_revoke(", $issue, 'the earlier links stay when asked');
	pg_assert_contains("'id' => \$link_id", $issue, 'the new row is named');

	$revoke = pg_test_function_source('erp_quote_link_revoke');
	pg_assert_contains("AND id <> '", $revoke, 'the new link is kept');
	$drop = pg_test_function_source('erp_quote_link_drop');
	pg_assert_contains("WHERE id = '", $drop, 'one row');
	pg_assert_contains("AND quote_id = '", $drop, 'of this quote');

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_quote.php');
	$start = strpos($page, "if (\$action === 'mail') {");
	$branch = substr($page, $start, strpos($page, "go(\$self_url);", $start) - $start);
	pg_assert_contains('erp_quote_mail_send_linked(', $branch, 'the screen sends as the Workspace does');
	pg_assert_false(strpos($branch, 'erp_quote_link_issue('));

	$branch = pg_test_function_source('erp_quote_mail_send_linked');
	$send = strpos($branch, 'erp_quote_mail_send(');

	pg_assert_contains('erp_quote_link_issue($quote_id, $user_id, false)', $branch, 'issued without revoking');
	pg_assert_false(strpos($branch, 'erp_quote_link_revoke(') < $send, 'nothing revoked before the send');
	pg_assert_true(strpos($branch, 'erp_quote_link_drop($quote_id, $link_id)') > $send, 'a failed send drops the new link');
	pg_assert_true(strpos($branch, 'erp_quote_link_revoke($quote_id, $link_id)') > strpos($branch, 'erp_quote_link_drop('), 'the old link goes after a sent e-mail');
}

// Acceptance goes through the refusal, the signature store and the panel's writer.
function test_erp_quote_link_accept_path()
{
	$source = pg_test_function_source('erp_quote_link_accept');

	pg_assert_contains('erp_quote_status_refusal($quote, \'accepted\')', $source);
	pg_assert_contains('erp_signature_store(\'quote\'', $source);
	pg_assert_contains('erp_signature_document_hash_quote(', $source);
	pg_assert_contains('erp_quote_set_status(', $source, 'the panel\'s writer');
	pg_assert_contains('SET used_at = UNIX_TIMESTAMP()', $source, 'the link is marked used');
	pg_assert_false(strpos($source, 'UPDATE erp_quotes') !== false, 'no bare status flip');
}

function test_erp_quote_links_migration_step()
{
	$file = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$start = strpos($file, 'function upgrade_2026_11_0_erp_quote_links()');

	pg_assert_true($start !== false, 'the step exists');
	pg_assert_contains('upgrade_2026_11_0_erp_quote_links();        // 11.0.64', $file, 'called on its ERP label');

	$step = substr($file, $start, strpos($file, "\n}\n", $start) - $start);

	pg_assert_contains("install_create_table('erp_quote_links'", $step);
	foreach (array(
		'id INT UNSIGNED NOT NULL AUTO_INCREMENT',
		'quote_id INT UNSIGNED NOT NULL',
		"token_hash CHAR(64) NOT NULL DEFAULT ''",
		"token_hint VARCHAR(8) NOT NULL DEFAULT ''",
		'expires_at INT UNSIGNED NOT NULL DEFAULT 0',
		'used_at INT UNSIGNED NOT NULL DEFAULT 0',
		'revoked_at INT UNSIGNED NOT NULL DEFAULT 0',
		'created_at INT UNSIGNED NOT NULL DEFAULT 0',
		'created_by INT UNSIGNED NOT NULL DEFAULT 0',
		'UNIQUE KEY idx_token_hash (token_hash)',
		'KEY idx_quote (quote_id)',
	) as $column) {
		pg_assert_contains($column, $step, $column);
	}
	pg_assert_false(stripos($step, 'ALTER TABLE') !== false, 'no bare ALTER');
	pg_assert_false(strpos($step, 'db(') !== false, 'no direct query');
}

function test_erp_quote_links_in_get_tables()
{
	pg_assert_contains("\t\t'erp_quote_links',\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php'));
}

function test_erp_quote_page_is_sensitive_and_offers_no_payment()
{
	pg_assert_true(in_array('erp_quote.php', waf_sensitive_scripts(), true), 'on the sensitive allowance');

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_quote.php');

	pg_assert_contains('noindex', $page);
	pg_assert_contains('validate_token_field()', $page, 'the POST carries the form token');
	pg_assert_contains('erp_quote_link_accept(', $page);
	foreach (array('payment', 'checkout', 'pay_', 'iyzico', 'stripe', 'collection') as $word) {
		pg_assert_false(stripos(preg_replace('#/\*.*?\*/#s', '', $page), $word) !== false, 'no ' . $word);
	}
}

function test_erp_quote_link_refuses_a_signed_quote()
{
	$issue = pg_test_function_source('erp_quote_link_issue');
	pg_assert_contains('erp_quote_link_quote($quote_id)', $issue, 'issue reads the signature');
	pg_assert_true(strpos($issue, "!empty(\$quote['signed'])") < strpos($issue, 'pg_short_link_new_token()'), 'a signed quote is refused before a token is made');
	pg_assert_contains('erp_quote_link_quote(', pg_test_function_source('erp_quote_link_accept'), 'accept reads the signature');
	pg_assert_contains('erp_quote_link_quote(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_quote.php'), 'the page reads the signature');

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_quote.php');
	pg_assert_contains("\$can_link = (\$state === 'open') && (\$signature === null) && erp_quote_links_ready();", $page);
	pg_assert_contains("' . (\$can_link ? '", $page, 'the e-mail switch');
	pg_assert_contains("if (\$can_link) {\n        \$guest_buttons .= \$action_button('guest_link'", $page, 'the create button');
}

function test_erp_quote_screen_texts_and_phone_facts()
{
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_quote.php');
	pg_assert_contains("lang('Mark as accepted')", $page);
	pg_assert_contains("lang('Mark as rejected')", $page);
	pg_assert_contains("\$action_button('guest_link_revoke', lang('Stop the link')", $page);
	pg_assert_contains("(\$state === 'invoiced')\n                    ? lang('The quote was turned into an invoice; changes are made on the invoice.')", $page);
	pg_assert_contains("implode('</span><span>', \$facts)", $page, 'status, account and date in the page body');

	pg_assert_contains('table-responsive position-relative', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_quotes.php'), 'the hidden Signed text stays inside the scroll box');
}

// The customer signs the quote the page showed, not the one that is stored
// when the form comes back: a line or a price changed on the panel while the
// page was open would otherwise be signed unread.
function test_erp_quote_link_signs_only_the_quote_shown()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/signatures.php');

	$quote = erp_quote_links_test_quote(array(
		'line_data' => '[{"description":"Desk","quantity":1,"unit_price":10000}]',
		'subtotal' => 10000, 'grand_total' => 12000, 'currency' => 'TRY', 'full_number' => 'PGFT2026000000007',
	));
	$shown = erp_quote_shown_hash($quote);

	pg_assert_true(erp_quote_link_shown_matches($shown, $quote), 'unchanged quote');

	$changed = array_merge($quote, array('line_data' => '[{"description":"Desk","quantity":1,"unit_price":20000}]', 'grand_total' => 24000));
	pg_assert_false(erp_quote_link_shown_matches($shown, $changed), 'price changed after the page was opened');
	pg_assert_false(erp_quote_link_shown_matches($shown, array_merge($quote, array('notes' => 'Payment up front, no refund.'))), 'the notes, where the terms stand, changed after the page was opened');
	pg_assert_false(erp_quote_link_shown_matches('', $quote), 'nothing posted');
	pg_assert_false(erp_quote_link_shown_matches(array($shown), $quote), 'an array');
	pg_assert_false(erp_quote_link_shown_matches(strtoupper($shown), $quote), 'not the stored shape');

	$accept = pg_test_function_source('erp_quote_link_accept');
	pg_assert_true(strpos($accept, 'erp_quote_link_shown_matches($shown_hash, $quote)') !== false
		&& strpos($accept, 'erp_quote_link_shown_matches(') < strpos($accept, 'SET used_at = UNIX_TIMESTAMP()'), 'checked before the link is claimed');

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_quote.php');
	pg_assert_contains('name="d" value="\' . h(erp_quote_shown_hash($quote)) . \'"', $page, 'the form carries what it showed');
	pg_assert_contains("erp_quote_link_accept(\$token, \$png, \$signer_name, \$shown_hash)", $page);
}

// The Guest link card says the link works only while the customer could
// accept through it: a quote signed, expired, cancelled or invoiced since the
// link was made keeps the link row live, yet the page refuses it.
function test_erp_quote_guest_link_card_reads_the_link_state()
{
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_quote.php');

	pg_assert_contains("erp_quote_link_state(\$live_link, array_merge(\$quote, array('signed' => (\$signature !== null) ? 1 : 0)), time()) === 'open'", $page);
	pg_assert_contains("\$runs_until = erp_quote_link_runs_until(\$quote);", $page, 'the date the link runs to now');
	pg_assert_contains("'A guest link starting with {var:1} is still out, but it does not accept the quote as it stands now.'", $page);
	pg_assert_true(strpos($page, "\$live_link['expires_at']") === false, 'not the date at issue');
}

// Pressing Sign and accept on an empty pad says to draw: the pad posts an
// empty value, which is no drawing that "could not be read".
function test_erp_quote_signing_an_empty_pad()
{
	pg_assert_false(pg_signature_png_from_data_url(''), 'an empty pad posts nothing usable');

	$guest = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_quote.php');
	pg_assert_true(strpos($guest, "if (\$drawn === '') {") !== false
		&& strpos($guest, "if (\$drawn === '') {") < strpos($guest, 'erp_quote_link_accept($token'), 'the guest page');
	pg_assert_contains("lang('Draw the signature in the box before signing.')", $guest);

	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_quote.php');
	pg_assert_true(strpos($panel, "if ((string) (\$_POST['signature'] ?? '') === '') {") !== false
		&& strpos($panel, "if ((string) (\$_POST['signature'] ?? '') === '') {") < strpos($panel, '$stored = erp_quote_panel_sign('), 'Edit Sales Quote');
}

// Sign and accept pressed twice: the second request finds the link used by
// the first, and the page thanks the customer without a refusal above it.
// Once the link takes no signature the state's own sentence is the answer.
function test_erp_quote_page_shows_an_error_only_over_the_form()
{
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_quote.php');

	pg_assert_contains("if ((\$error !== '') && (\$state === 'open')) {", $page);
	pg_assert_same(1, substr_count($page, "h(\$error)"), 'drawn in that one place');
}

// Signed, then changed and marked accepted by staff: the customer is not
// thanked for figures they never accepted, on any link of the quote.
function test_erp_quote_link_does_not_thank_for_a_changed_quote()
{
	$quote = erp_quote_links_test_quote(array('status' => 'accepted', 'signed' => 1));
	$used = erp_quote_links_test_link(array('used_at' => 100));
	$now = mktime(12, 0, 0, 1, 1, 2026);

	pg_assert_same('used', erp_quote_link_state($used, $quote + array('signed_changed' => 0), $now), 'as it was signed');
	pg_assert_same('closed', erp_quote_link_state($used, $quote + array('signed_changed' => 1), $now), 'changed after the signature');
	pg_assert_same('closed', erp_quote_link_state(erp_quote_links_test_link(), $quote + array('signed_changed' => 1), $now), 'a link never used');
	pg_assert_contains("'signed_changed'", pg_test_function_source('erp_quote_link_quote'), 'read with the quote');
}

// The pen beside the status says when the quote is no longer what was signed.
function test_erp_quote_signed_mark()
{
	pg_assert_contains('>Signed<', erp_quote_signed_mark(false), 'unchanged');
	pg_assert_contains('>Changed after it was signed<', erp_quote_signed_mark(true), 'changed');
	pg_assert_contains('erp_quote_signed_mark(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_quotes.php'), 'the list');
	pg_assert_contains('erp_quote_signed_mark(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_quote.php'), 'the quote');
}

// Nobody of the store is there when the customer signs: the bell says it,
// once the signature is kept.
function test_erp_quote_link_accept_rings_the_bell()
{
	$source = pg_test_function_source('erp_quote_link_accept');

	pg_assert_contains('erp_alert_quote_signed((int) $quote[\'id\'])', $source);
	pg_assert_true(strpos($source, 'erp_alert_quote_signed(') > strrpos($source, 'erp_tx_commit()'), 'after the commit');
}
