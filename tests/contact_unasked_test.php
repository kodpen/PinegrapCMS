<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for contacts.opt_in_unasked (includes/fn/contact_unasked.php): a
 * contact whose opt_in of 0 the code wrote because nobody was asked is no
 * refusal of its address, a given answer takes the mark off, and every write
 * of contacts.opt_in minds the mark.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The contacts after the calls, id => '1', '0' or '0 unasked', and the
 * calls' answers. Null without pdo_sqlite.
 */
function _contact_unasked_run(array $contacts, array $calls, $ready = true)
{
	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/contact_unasked_run.php') . ' '
		. escapeshellarg((string) json_encode(array('ready' => $ready, 'contacts' => $contacts, 'calls' => $calls))) . ' 2>&1');
	$seen = json_decode((string) $output, true);

	if (!is_array($seen)) {
		return array('answers' => array($output), 'contacts' => array());
	}

	return empty($seen['skipped']) ? $seen : null;
}

/** The table after the calls is as expected. */
function _contact_unasked_after(array $expected, array $contacts, array $calls, $label, $ready = true)
{
	$seen = _contact_unasked_run($contacts, $calls, $ready);

	if ($seen === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same($expected, $seen['contacts'], $label . (($seen['contacts'] === array()) ? ': ' . $seen['answers'][0] : ''));
}

function _contact_unasked_row($id, $opt_in, $unasked = 0, $email = 'ada@example.com')
{
	return array('id' => $id, 'email_address' => $email, 'opt_in' => $opt_in, 'opt_in_unasked' => $unasked);
}

// A subscriber stays one when a contact nobody asked has the address too and
// a third one arrives through a door that keeps a refusal.
function test_contact_unasked_is_no_refusal_of_its_address()
{
	$subscriber = _contact_unasked_row(1, 1);

	_contact_unasked_after(array(1 => '1', 2 => '0 unasked', 3 => '1'), array($subscriber),
		array(array('make', 2, 'ada@example.com', false, 0), array('arrive', 3, 'ada@example.com')), 'nobody was asked');

	_contact_unasked_after(array(1 => '0', 2 => '0', 3 => '0'), array($subscriber, _contact_unasked_row(2, 0)),
		array(array('arrive', 3, 'ada@example.com')), 'a given no takes all of the address');

	_contact_unasked_after(array(1 => '0', 2 => '0', 3 => '0', 4 => '0'), array($subscriber, _contact_unasked_row(2, 0, 1), _contact_unasked_row(3, 0)),
		array(array('arrive', 4, 'ada@example.com')), 'a given no reaches the unasked contact as well');

	// The unasked contact itself moves to a subscriber's address.
	_contact_unasked_after(array(1 => '1', 2 => '0 unasked'), array($subscriber, _contact_unasked_row(2, 0, 1)),
		array(array('pg_email_keep_opt_out', 2, 'ada@example.com')), 'its own 0 is no opt-out');
}

// A form that does not ask leaves its new contact subscribed beside an
// unasked one, as with no other contact, and opts it out beside a refusal.
function test_contact_unasked_beside_a_form_contact()
{
	$call = array(array('pg_cf_new_contact_keep_opt_out', 3, false, 0));

	_contact_unasked_after(array(2 => '0 unasked', 3 => '1'), array(_contact_unasked_row(2, 0, 1), _contact_unasked_row(3, 1)), $call, 'beside an unasked contact');
	_contact_unasked_after(array(2 => '0', 3 => '0'), array(_contact_unasked_row(2, 0), _contact_unasked_row(3, 1)), $call, 'beside a refusal');
}

// Each writer that carries an answer takes the mark off every contact it
// answers for, also one whose opt_in stays 0.
function test_contact_unasked_answers_clear_the_mark()
{
	$contacts = array(_contact_unasked_row(1, 1), _contact_unasked_row(2, 0, 1), _contact_unasked_row(3, 0, 1, 'other@example.com'));
	$no = array(1 => '0', 2 => '0', 3 => '0 unasked');
	$yes = array(1 => '1', 2 => '1', 3 => '0 unasked');

	foreach (array(
		array('the unsubscribe of an e-mail', $no, array('pg_email_unsubscribe', 'ada@example.com')),
		array('a complaint', $no, array('pg_mail_bounce_withdraw_consent', 'ada@example.com')),
		array('the switch of the contact screens, off', $no, array('pg_contact_form_sync_opt_in', 1, 'ada@example.com', '0')),
		array('the switch of the contact screens, on', $yes, array('pg_contact_form_sync_opt_in', 1, 'ada@example.com', '1')),
		array('a no in an imported file', $no, array('pg_contact_import_refuse_address', 'ada@example.com', 0, array())),
		array('the API', array(1 => '1', 2 => '0', 3 => '0 unasked'), array('api_customer_sync_opt_in', 1, 'ada@example.com', '0')),
		array('the API, a yes', $yes, array('api_customer_sync_opt_in', 1, 'ada@example.com', '1')),
	) as $case) {
		_contact_unasked_after($case[1], $contacts, array($case[2]), $case[0]);
	}

	_contact_unasked_after(array(2 => '0'), array(_contact_unasked_row(2, 0, 1)), array(array('pg_mail_bounce_withdraw_consent', 'ada@example.com')), 'a complaint of an address nobody asked');

	$seen = _contact_unasked_run(array(_contact_unasked_row(2, 0, 1)), array(array('pg_contact_import_refuse_address', 'ada@example.com', 0, array())));
	pg_assert_same(array(array()), ($seen === null) ? array(array()) : $seen['answers'], 'the import counts only the contacts it switched off');
}

// An address typed into Create Campaign gets the campaign; the contact made
// of it was asked nothing, and one that is there keeps its answer.
function test_contact_unasked_typed_campaign_address()
{
	$pick = function ($typed, $role = 0) {
		return array('pg_email_campaign_pick_recipients', array('id' => 7, 'role' => $role), 'commercial', array(), $typed);
	};

	_contact_unasked_after(array(1 => '0 unasked'), array(), array($pick('Ada@example.com')), 'a new contact');
	_contact_unasked_after(array(1 => '0'), array(), array($pick('ada@example.com')), 'before the upgrade', false);
	_contact_unasked_after(array(1 => '1'), array(_contact_unasked_row(1, 1, 0, 'other@example.com')), array($pick('ada@example.com', 3)), 'the user role adds none');

	foreach (array(_contact_unasked_row(1, 1), _contact_unasked_row(1, 0), _contact_unasked_row(1, 0, 1)) as $row) {
		_contact_unasked_after(array(1 => $row['opt_in'] . ($row['opt_in_unasked'] ? ' unasked' : '')), array($row), array($pick('ada@example.com')), 'a contact on file');
	}

	// The next contact of the address does not take the typed one's 0 for a no.
	_contact_unasked_after(array(1 => '0 unasked', 2 => '1'), array(), array($pick('ada@example.com'), array('arrive', 2, 'ada@example.com')), 'no refusal');

	$seen = _contact_unasked_run(array(), array($pick('Ada@example.com')));

	if ($seen !== null) {
		pg_assert_same(array('ada@example.com'), $seen['answers'][0]['recipients'], 'the campaign goes to it');
		pg_assert_same(array(), $seen['answers'][0]['contact_ids'], 'as typed, not by the contact');
	}
}

// Undo in the Workspace: an opt-in that stays 0 was not answered, one that
// is switched was.
function test_contact_unasked_after_an_undo()
{
	$marked = array(_contact_unasked_row(2, 0, 1));

	_contact_unasked_after(array(2 => '0 unasked'), $marked, array(array('undo', array('own' => 0, 'stamp' => 0), 2)), 'only the address went back');
	_contact_unasked_after(array(2 => '1'), $marked, array(array('undo', array('own' => 1, 'stamp' => 0), 2)), 'opted in again');
	_contact_unasked_after(array(2 => '0 unasked'), $marked, array(array('undo', array('own' => 1, 'stamp' => 7), 2)), 'written meanwhile: left as it is');
	_contact_unasked_after(array(2 => '0'), array(_contact_unasked_row(2, 1)), array(array('undo', array('own' => 0, 'stamp' => 0), 2)), 'switched off');
	_contact_unasked_after(array(2 => '1'), $marked, array(array('ws_contact_opt_in_others_back', array('others' => array(2 => array('to' => 1, 'stamp' => 0))))), 'another contact of the address');
}

// The addresses MailChimp is told to unsubscribe are those that refused.
function test_contact_unasked_mailchimp_hears_refusals_only()
{
	$contacts = array(_contact_unasked_row(1, 0, 1), _contact_unasked_row(2, 0, 0, 'no@example.com'), _contact_unasked_row(3, 0, 1, 'no@example.com'));
	$seen = _contact_unasked_run($contacts, array(array('rows', 'pg_mailchimp_opt_out_query')));

	pg_assert_same(array(array(array('address' => 'no@example.com'))), ($seen === null) ? array(array(array('address' => 'no@example.com'))) : $seen['answers']);
}

// Before the upgrade has run there is no mark: every 0 reads as a no.
function test_contact_unasked_before_the_upgrade()
{
	$row = function ($id, $opt_in) {
		return array('id' => $id, 'email_address' => 'ada@example.com', 'opt_in' => $opt_in);
	};

	_contact_unasked_after(array(1 => '0', 2 => '0', 3 => '0'), array($row(1, 1)),
		array(array('make', 2, 'ada@example.com', false, 0), array('arrive', 3, 'ada@example.com')), 'as before', false);

	foreach (array(
		array('pg_email_unsubscribe', 'ada@example.com'),
		array('pg_mail_bounce_withdraw_consent', 'ada@example.com'),
		array('pg_contact_form_sync_opt_in', 1, 'ada@example.com', '0'),
		array('pg_contact_import_refuse_address', 'ada@example.com', 0, array()),
		array('undo', array('own' => 0, 'stamp' => 0), 1),
	) as $call) {
		_contact_unasked_after(array(1 => '0', 2 => '0'), array($row(1, 1), $row(2, 0)), array($call), $call[0], false);
	}
}

function test_contact_opt_in_columns_go_together()
{
	pg_assert_same(array('opt_in' => '0', 'opt_in_unasked' => '1'), pg_contact_opt_in_columns(false, true, 1, true), 'a new contact nobody asked');
	pg_assert_same(array('opt_in' => '0', 'opt_in_unasked' => '0'), pg_contact_opt_in_columns(true, true, 0, true), 'a new contact that said no');
	pg_assert_same(array('opt_in' => '1', 'opt_in_unasked' => '0'), pg_contact_opt_in_columns(true, false, 1, true), 'an answer');
	pg_assert_same(array(), pg_contact_opt_in_columns(false, false, 1, true), 'a contact found and not asked is left alone');
	pg_assert_same(array('opt_in' => '0'), pg_contact_opt_in_columns(false, true, 0, false), 'before the upgrade');
}

function test_contact_refused_reads_the_mark()
{
	pg_assert_true(pg_contact_refused(array('opt_in' => '0')), 'without the column');
	pg_assert_true(pg_contact_refused(array('opt_in' => '0', 'opt_in_unasked' => '0')));
	pg_assert_false(pg_contact_refused(array('opt_in' => '0', 'opt_in_unasked' => '1')));
	pg_assert_false(pg_contact_refused(array('opt_in' => '1', 'opt_in_unasked' => '0')));
}

function test_contact_merged_opt_in()
{
	$yes = array('opt_in' => '1', 'opt_in_unasked' => '0');
	$no = array('opt_in' => '0', 'opt_in_unasked' => '0');
	$unasked = array('opt_in' => '0', 'opt_in_unasked' => '1');

	pg_assert_same(array('opt_in' => 1, 'opt_in_unasked' => 0), pg_contact_merged_opt_in(array($unasked, $yes)), 'the subscriber stays one');
	pg_assert_same(array('opt_in' => 1, 'opt_in_unasked' => 0), pg_contact_merged_opt_in(array($yes, $unasked)), 'whichever is kept');
	pg_assert_same(array('opt_in' => 0, 'opt_in_unasked' => 0), pg_contact_merged_opt_in(array($yes, $unasked, $no)), 'a refusal holds');
	pg_assert_same(array('opt_in' => 0, 'opt_in_unasked' => 1), pg_contact_merged_opt_in(array($unasked, $unasked)), 'still nobody asked');
	pg_assert_same(array('opt_in' => 0), pg_contact_merged_opt_in(array(array('opt_in' => '1'), array('opt_in' => '0'))), 'before the upgrade, as before');
	pg_assert_same(array('opt_in' => 1), pg_contact_merged_opt_in(array(array('opt_in' => '1'), array('opt_in' => '1'))));
}

/**
 * The statements of a PHP source that write contacts.opt_in in SQL, one
 * string each, white space folded. A condition stands in brackets or after a
 * word (WHERE, AND, WHEN), a write after SET, a comma or a quote.
 */
function _contact_unasked_writes($source)
{
	$statements = array('');

	foreach (token_get_all($source) as $token) {
		if (is_array($token) && in_array($token[0], array(T_COMMENT, T_DOC_COMMENT), true)) {
			continue;
		}

		if (in_array($token, array(';', '{', '}'), true)) {
			$statements[] = '';
			continue;
		}

		$statements[count($statements) - 1] .= is_array($token) ? $token[1] : $token;
	}

	$writes = array();

	foreach ($statements as $statement) {
		$statement = trim((string) preg_replace('/\s+/', ' ', $statement));

		// orders.opt_in and the lists of a contact (the table opt_in) are other things.
		if (preg_match('/\b(UPDATE|INTO|LOCK TABLES) (orders|opt_in)\b/', $statement)) {
			continue;
		}

		if (preg_match('/(?:\bSET |, ?|["\'] ?)opt_in = ?(?:\?|\'|"|0|1|IF\()/', $statement)
			|| preg_match('/INSERT INTO contacts \([^)]*\bopt_in\b/', $statement)) {
			$writes[] = $statement;
		}
	}

	return $writes;
}

// A write of contacts.opt_in that leaves the mark out would keep "nobody was
// asked" beside an answer.
function test_contact_unasked_every_write_minds_the_mark()
{
	pg_assert_same(3, count(_contact_unasked_writes('<?php db("UPDATE contacts SET opt_in = \'0\' WHERE id = 1"); $set[] = "opt_in = \'" . $value . "\'"; db("INSERT INTO contacts (email_address, opt_in) VALUES (\'a\', 1)"); db("SELECT id FROM contacts WHERE (opt_in = 0)"); db("UPDATE orders SET total = 1, opt_in = 0");')), 'the reader finds writes and leaves the rest');

	// Writes that leave the mark as it is, each with its reason.
	$left = array(
		'includes/iys/client.php' => 1,          // a refusal pulled from the consent service: only opted-in contacts, which carry no mark
		'includes/import/write_contact.php' => 1, // the shop import's new contact: the export's answer, the column starts at 0
	);
	$writers = 0;

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$name = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($name, -4) !== '.php') || preg_match('~^(data|install|includes/(migrations|install|local|phpmailer|stripe|iyzipay-php|boxpacker|dompdf)|assets)/~', $name)) {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if ((strpos($source, 'opt_in') === false) || (strpos($source, 'contact') === false)) {
			continue;
		}

		$missing = 0;

		foreach (_contact_unasked_writes($source) as $statement) {
			$writers++;

			if (!preg_match('/pg_contact_answered_sql\(|pg_contact_opt_in_(?:sql|columns)\(|opt_in_unasked/', $statement)) {
				$missing++;

				if ($missing > ($left[$name] ?? 0)) {
					pg_assert_true(false, $name . ' writes opt_in without its mark: ' . substr($statement, 0, 200));
				}
			}
		}

		pg_assert_same($left[$name] ?? 0, $missing, $name);
	}

	pg_assert_true($writers >= 12, 'the writers are found: ' . $writers);
}
