<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule that a record tied to another contact or account that
 * still exists is never taken by an address or a number alone
 * (includes/fn/privacy_tied_records.php), over the tables of
 * tests/helpers/privacy_tied_records_run.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');

/** What the run answers, null without pdo_sqlite. */
function _privacy_tied_records_run()
{
	static $got = false;

	if ($got !== false) {
		return $got;
	}

	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return $got = null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_tied_records_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));

	return $got = (is_array($got) ? $got : null);
}

// A record of an address or a number tied to somebody else who still exists
// says that it was not one person's alone, though one has it today.
function test_privacy_tied_records_are_a_sign_of_another_holder()
{
	if (($got = _privacy_tied_records_run()) === null) {
		return;
	}

	pg_assert_same(array(array('Bora Ak', array(2), false), array('Ayla Kaya', array(), true), array('Cem Su', array(), true)), $got['bora_names'], 'who is meant is asked, the others by the name alone');
	pg_assert_same(array('ticked' => false, 'shared' => array('491711234567')), array('ticked' => $got['bora_number']['ticked'] ?? null, 'shared' => $got['bora_number']['shared'] ?? null), 'the tick of the number does not come set');

	foreach (array('bora_unsaid', 'bora_named') as $how) {
		pg_assert_same(array(array(12), array(22), array(32), array(), array(62), array()), array($got[$how]['orders'], $got[$how]['whatsapp_outbox'], $got[$how]['sms_outbox'], $got[$how]['mail_outbox'], $got[$how]['email_recipients'], $got[$how]['waiting_tickets']), $how . ': only what is tied to him');
	}

	pg_assert_same(array(array(), array(92)), array($got['bora_unsaid']['bookings'], $got['bora_named']['bookings']), 'one in his name once he is ticked');
	pg_assert_same(array(31, 33, 34, 35, 36, 38), $got['ayla_all']['sms_outbox'], 'her request takes her own, with the tick what names nobody, never his');
	pg_assert_same(array(array(), array('Ayla Kaya'), array('Ayla Kaya'), array()), array_values($got['signs']), 'a record in the person\'s own name is none, nor a contact of the same name');
}

function test_privacy_tied_records_stay_with_their_contact()
{
	if (($got = _privacy_tied_records_run()) === null) {
		return;
	}

	foreach (array('bora', 'by_address') as $case) {
		pg_assert_same(true, $got[$case]['asked'], 'the number was somebody else\'s too; ticked, as what follows');
		pg_assert_same(array(12, 13, 14, 15), $got[$case]['orders'], 'theirs, nobody\'s, a gone contact\'s and an earlier holder\'s of the number');
		pg_assert_same($got[$case]['orders'], $got[$case]['copied'], 'the copy takes the same');
		pg_assert_same(array(62, 63, 64), $got[$case]['email_recipients'], 'one without a day stays with whoever has the number');
		pg_assert_same(array(43), $got[$case]['waiting_tickets'], 'by the address and by the number');
		pg_assert_same(array(53), $got[$case]['feedback_responses'], 'by the hash of either');
	}
}

function test_privacy_tied_records_a_message_goes_by_what_it_is_about()
{
	if (($got = _privacy_tied_records_run()) === null) {
		return;
	}

	pg_assert_same(array(22, 23, 24), $got['bora']['whatsapp_outbox']);
	pg_assert_same(array(32, 33, 35, 36, 38), $got['bora']['sms_outbox'], 'a campaign\'s and an order\'s; one sent to another number than the order\'s is not its customer\'s');
	pg_assert_same(array(72, 73), $got['bora']['mail_outbox'], 'an e-mail about an order or a form the same');
	pg_assert_same(array(31, 34), $got['ayla']['sms_outbox'], 'the other person has theirs without a tick');
	pg_assert_same(array(21, 25), $got['ayla']['whatsapp_outbox']);
}

function test_privacy_tied_records_stay_with_their_account()
{
	if (($got = _privacy_tied_records_run()) === null) {
		return;
	}

	pg_assert_same(array(82, 83), $got['bora']['watchers'], 'an account that is gone holds nothing');
	pg_assert_same(array(92, 93), $got['bora']['bookings'], 'a booking in the person\'s name is theirs, whoever made it');
	pg_assert_same(array(96), $got['bora']['chat_conversations'], 'a conversation of a shared address goes by its account');
}

function test_privacy_tied_records_keep_their_own_fields()
{
	if (($got = _privacy_tied_records_run()) === null) {
		return;
	}

	pg_assert_same(array(303), $got['bora']['cells'], 'a field of a record of hers stays: the address was hers too');
	pg_assert_same(array(103), $got['bora']['revised'], 'so are the revisions');
	pg_assert_same(array(3, 4), $got['lines'], 'the lines of contacts that have the number now');
	pg_assert_same(array(401, 407), $got['accounts'], 'an account with the address that another contact is linked to, an earlier holder\'s not');
}

// A name on a record of the address without a contact and an account counts
// as a person of it.
function test_privacy_tied_records_a_name_is_a_person()
{
	if (($got = _privacy_tied_records_run()) === null) {
		return;
	}

	$got = $got['name'];
	pg_assert_same(array(true, array('Emre Or', 'Filiz Ay', 'Ayla Kaya')), array($got['not_said']['asked'], $got['not_said']['names']), 'who is meant is asked');
	pg_assert_same(array(array(504), 3), array($got['not_said']['taken'], $got['not_said']['left']), 'nobody asked: what is tied to the contact alone, the rest counted');
	pg_assert_same(array(array(502, 504), 2, 1), array($got['emre']['taken'], $got['emre']['left'], $got['emre']['marked']), 'theirs; the other name and the nameless one are counted and the address is marked');
	pg_assert_same(array(array(501), 2, 1), array($got['filiz']['taken'], $got['filiz']['left'], $got['filiz']['marked']), 'and the other way round');
	pg_assert_same(array(array(501, 502, 503, 504), 0, 0), array($got['both']['taken'], $got['both']['left'], $got['both']['marked']), 'everybody ticked: nothing left but what is tied to another contact');
	pg_assert_same(array(false, array(511)), array($got['same']['asked'], $got['same']['taken']), 'one name, typed another way; one of a conversation does not ask');
	pg_assert_same(array(true, array()), array($got['two']['asked'], $got['two']['taken']), 'two names and no contact');
}

// A number's record in another name is never taken by it, ticked or not.
function test_privacy_tied_records_another_name_on_a_number()
{
	if (($got = _privacy_tied_records_run()) === null) {
		return;
	}

	$got = $got['number'];
	$number = array('491715000001');
	pg_assert_same(array(true, array(602), 2, 2), array($got['berk']['asked'], $got['berk']['taken'], $got['berk']['left'], $got['berk']['named']), 'what carries his name; a text about her order is hers as the queue number is');
	pg_assert_same(array(array(602, 611, 621), 2), array($got['berk_ticked']['taken'], $got['berk_ticked']['named']), 'the tick takes what carries the number alone');
	pg_assert_same(array('left' => 4, 'numbers' => $number), $got['berk']['marked'], 'the erasure counts both and marks the number');
	pg_assert_same(array('left' => 2, 'numbers' => $number), $got['berk_ticked']['marked'], 'also with the tick');
	pg_assert_same(array(array(601, 612), 2, 1), array($got['ayse']['taken'], $got['ayse']['left'], $got['ayse']['named']), 'her request takes her own, who has no contact');
	pg_assert_same(array(601, 611, 612, 621), $got['ayse_ticked']['taken']);
}

function test_privacy_tied_records_a_number_of_one_name()
{
	if (($got = _privacy_tied_records_run()) === null) {
		return;
	}

	$got = $got['number'];
	pg_assert_same(array(false, array(603, 613, 614, 622)), array($got['can']['asked'], $got['can']['taken']), 'nothing is asked, all is taken; an ERP account\'s name is no person\'s');
	pg_assert_same(array(false, array(604, 615)), array($got['one_name']['asked'], $got['one_name']['taken']), 'a contact without a name and one name');
	pg_assert_same(array(true, array(), 1, 2), array($got['two_names']['asked'], $got['two_names']['taken'], $got['two_names']['left'], $got['two_names']['named']), 'two names');
}

// A WhatsApp profile name is a sign, never a name.
function test_privacy_tied_records_a_profile_name()
{
	if (($got = _privacy_tied_records_run()) === null) {
		return;
	}

	$got = $got['number'];
	pg_assert_same(array(true, array(623, 624, 625), 2, 1, 0), array($got['deniz']['asked'], $got['deniz']['taken'], $got['deniz']['left'], $got['deniz']['profiles'], $got['deniz']['named']), 'their name, and the one their contact writes under');
	pg_assert_same(array(623, 624, 625, 626, 627), $got['deniz_ticked']['taken'], 'another goes with the tick');
	pg_assert_same(array(false, array(628, 629)), array($got['eda']['asked'], $got['eda']['taken']), 'seen on another number of the contact\'s');
	pg_assert_same(array(array(630), 1), array($got['fatma']['taken'], $got['fatma']['left']), 'one two contacts write under tells nobody apart');
	pg_assert_same(array(630, 632), $got['fatma_ticked']['taken'], 'the other contact\'s stays');
}

// A Workspace conversation found by a number goes by its contact.
function test_privacy_tied_records_a_conversation_goes_by_its_contact()
{
	if (($got = _privacy_tied_records_run()) === null) {
		return;
	}

	$got = $got['talks'];
	pg_assert_same(array(802, 803), $got['hasan']['taken'], 'theirs and one in their name; not another contact\'s or account\'s');
	pg_assert_same(array(3, 2), array($got['hasan']['others'], $got['hasan']['stays']), 'the others\' are counted, and the erasure counts the same ones as theirs');
	pg_assert_same(array(array(802, 803, 804, 806), 3, 3, array()), array($got['hasan_ticked']['taken'], $got['hasan_ticked']['others'], $got['hasan_ticked']['counted'], $got['hasan_ticked']['marked']), 'a tick takes none of the others\', and they mark nothing');
	pg_assert_same(array(false, array(821, 822), 0, 0, 0), array($got['jale']['asked'], $got['jale']['taken'], $got['jale']['others'], $got['jale']['counted'], $got['jale']['mixed']), 'a number of one person alone: all, as before');
}

// One whose contact is gone, or that an earlier holder of the number left, is
// read as one without a contact.
function test_privacy_tied_records_a_conversation_without_a_living_owner()
{
	if (($got = _privacy_tied_records_run()) === null) {
		return;
	}

	$got = $got['talks'];
	pg_assert_same(array(true, 2, 2), array($got['hasan']['asked'], $got['hasan']['left'], $got['hasan']['profiles']), 'under another name both wait for the tick');
	pg_assert_same(array(5, array('491715000010')), array($got['hasan']['counted'], $got['hasan']['marked']), 'without it they are counted and mark the number');
	pg_assert_same(array(false, array(851, 852, 853), 0), array($got['nihal']['asked'], $got['nihal']['taken'], $got['nihal']['counted']), 'the person\'s own name, none, and one seen on a conversation of their contact ask nothing');
}

// The name one without a contact came in under is a sign, as a message's.
function test_privacy_tied_records_a_conversation_under_another_name()
{
	if (($got = _privacy_tied_records_run()) === null) {
		return;
	}

	$got = $got['talks'];
	pg_assert_same(array(true, array(811, 812, 814), 1, 1), array($got['ilke']['asked'], $got['ilke']['taken'], $got['ilke']['left'], $got['ilke']['profiles']), 'a name seen on a conversation of their contact is theirs, on another number too');
	pg_assert_same(array(1, array('491715000011')), array($got['ilke']['counted'], $got['ilke']['marked']), 'without the tick it is counted and marks the number');
	pg_assert_same(array(array(811, 812, 813, 814), 0), array($got['ilke_ticked']['taken'], $got['ilke_ticked']['counted']), 'it goes with the tick');
	pg_assert_same(array(array(841), 2, 1, 1), array($got['lale']['taken'], $got['lale']['left'], $got['lale']['profiles'], $got['lale']['others']), 'two contacts have the number');
	pg_assert_same(array(841, 843, 844), $got['lale_ticked']['taken']);
}

// One that holds two people's messages goes whole, and it is said.
function test_privacy_tied_records_a_conversation_of_two_writers()
{
	if (($got = _privacy_tied_records_run()) === null) {
		return;
	}

	$got = $got['talks'];
	pg_assert_same(array(array(831, 832, 833), 1, 1), array($got['kaan']['taken'], $got['kaan']['mixed'], $got['kaan']['others']), 'a name of their own messages is no other writer; another contact\'s is not looked into');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_number_talks.php');
	pg_assert_same('', pg_privacy_talks_text(0, 0));
	$texts = array(pg_privacy_talks_text(1, 0), pg_privacy_talks_text(2, 0), pg_privacy_talks_text(0, 1), pg_privacy_talks_text(0, 2));
	pg_assert_same(4, count(array_unique(array_filter($texts, 'strlen'))));
	pg_assert_same($texts[0] . ' ' . $texts[2], pg_privacy_talks_text(1, 1));

	$card = pg_privacy_people_card('x.php', array('talks' => array('others' => 1)), array(), false, 0);
	pg_assert_true((strpos($card, h($texts[0])) !== false) && (strpos($card, '<form') === false), 'said by itself');
	pg_assert_same('', pg_privacy_people_card('x.php', array('talks' => array('others' => 1), 'choose' => true), array(), false, 0), 'not until the person is chosen');
	pg_assert_contains("'number_talks'", pg_test_function_source('pg_privacy_request_answer_pane'), 'and where a request is answered');
}

function test_privacy_tied_records_a_rule_counts_what_it_leaves()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php');

	$counts = pg_privacy_rule_counts_add(pg_privacy_rule_counts_add(pg_privacy_rule_counts(), array('skip' => '', 'tables' => array(), 'left' => 2)), array('skip' => '', 'tables' => array(), 'left' => 1));
	pg_assert_same(3, pg_privacy_rule_audit_entry('contacts', array('period' => 3), $counts)['left']);
	pg_assert_false(isset(pg_privacy_rule_audit_entry('contacts', array('period' => 3), pg_privacy_rule_counts())['left']), 'none left out');
}

function test_privacy_tied_records_the_row()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');

	$whose = pg_privacy_whose(array('person' => array('contact_ids' => array(2), 'user_ids' => array(10), 'emails' => array('a@example.com')), 'contacts' => array(array('first_name' => 'Bora', 'last_name' => 'Ak'))));
	$live = array('contacts' => array(1, 2), 'users' => array(9, 10));
	$tied = function ($contact_id, $user_id, $name = '', $first = false) use ($whose, $live) {
		return pg_privacy_row_is_tied(array('contact_id' => $contact_id, 'user_id' => $user_id, 'name' => $name), $whose, $live, $first);
	};

	pg_assert_same(array(true, true, false, false), array($tied(1, 0), $tied(0, 9), $tied(2, 9), $tied(1, 10)), 'a tie of the person\'s own decides');
	pg_assert_same(array(false, false, false), array($tied(0, 0), $tied(99, 0), $tied(0, 0, 'Dora Er')), 'nobody, a contact that is gone, a name alone');
	pg_assert_same(array(true, false, true), array($tied(1, 0, 'Bora Ak'), $tied(1, 0, 'BORA ak', true), $tied(1, 0, 'Ayla', true)), 'the name first only where the table says so');

	$meant = array('contact_ids' => array(1));
	pg_assert_same($meant, pg_privacy_whose(array('meant' => $meant)), 'a shared address: the people ticked');
}

function test_privacy_tied_records_what_a_message_is_about()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');

	foreach (array(
		'order:12:shipped:4'  => array('orders', 12),
		'form:7'              => array('forms', 7),
		'volunteer:3:8:start' => array('volunteers', 8),
		'smscampaign:3:8'     => array('contacts', 8),
		'feedback:5:r'        => array('feedback_responses', 5),
	) as $about => $record) {
		pg_assert_same(array('table' => $record[0], 'id' => $record[1]), pg_privacy_message_about($about), $about);
	}

	foreach (array('', null, 'order', 'order:0', 'order:x', 'flow:1:2:3', 'smscampaign:3') as $about) {
		pg_assert_same(null, pg_privacy_message_about($about), (string) $about);
	}
}

// A scope emptied for a trial run asks for nobody, by a number either.
function test_privacy_tied_records_an_emptied_scope()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_sent_copies.php');

	$whose = pg_privacy_whose(array('person' => array('contact_ids' => array(2), 'user_ids' => array(), 'emails' => array('a@example.com')), 'contacts' => array()));
	$empty = pg_privacy_erase_empty_scope(array('meant' => $whose, 'number_meant' => $whose, 'phones' => array('491711234567'), 'emails' => array('a@example.com')));
	pg_assert_same(array(null, null), array($empty['meant'], $empty['number_meant']));
	pg_assert_same(array(), pg_privacy_note_numbers($empty), 'no number to look for');
	pg_assert_same('', pg_privacy_erase_where(array('recipient' => 'phones'), $empty, 'sms_outbox'));
}

// Every lookup of the copy and of the erasure says whose the records are.
function test_privacy_tied_records_every_reader_asks()
{
	foreach (array('pg_privacy_export_collect', 'pg_privacy_erase_scope') as $reader) {
		$source = pg_test_function_source($reader);
		pg_assert_contains('$meant = pg_privacy_whose($found);', $source, $reader);
		preg_match_all('/pg_privacy_address_where\(/', $source, $calls);
		pg_assert_true(count($calls[0]) > 1, $reader);

		foreach (explode("\n", $source) as $line) {
			pg_assert_true((strpos($line, 'pg_privacy_address_where(') === false) || (strpos($line, 'meant') !== false), trim($line));
		}
	}

	pg_assert_contains('pg_privacy_whose($found)', pg_test_function_source('pg_privacy_person_numbers'));

	foreach (array('_pg_privacy_erase_document_mail_rows', 'pg_privacy_letter_ids') as $reader) {
		pg_assert_contains('pg_privacy_tied_accounts($scope)', pg_test_function_source($reader), $reader);
	}

	pg_assert_same(array('chat_conversations', 'erp_accounts', 'ws_mail_conversations'), (function () {
		$names = array_keys(array_filter(pg_privacy_address_owners(), function ($owners) { return !empty($owners['by_address']); }));
		sort($names);
		return $names;
	})(), 'the tables read by the address as they stand');
}

/** What waits, as the run judged it in one case; every place alike. */
function _privacy_waiting_case($case)
{
	$got = _privacy_tied_records_run();

	if ($got === null) {
		return null;
	}

	$got = $got['waiting'][$case];
	pg_assert_same($got['events'], $got['starts'], $case . ': a queued start as the event');
	pg_assert_same($got['events'], $got['runs'], $case . ': a run as the event');
	pg_assert_same(array($got['said'][0], $got['said'][0]), array($got['said'][1], $got['said'][2]), $case . ': a mention in each place alike');

	return $got;
}

// What waits in a queue goes as the record it came from: of two people with
// one address and one number, each request takes that one's own.
function test_privacy_waiting_goes_as_its_record()
{
	if (($berk = _privacy_waiting_case('berk')) === null) {
		return;
	}

	$own = array('berk_booking', 'berk_customer', 'berk_named', 'berk_order', 'berk_ticket');
	pg_assert_same(array($own, array()), array($berk['events'], $berk['said'][0]), 'his own; hers is not touched, nor what names nobody');
	pg_assert_same($own, $berk['webhooks']);
	// In four places: a booking of hers, one whose record is gone, one and a
	// bounce without a name, an order of nobody.
	pg_assert_same(20, $berk['left'], 'counted with the records of the address');
	pg_assert_same(array('ticked' => false, 'only' => array('491716000001'), 'left' => 5, 'named' => 4), $berk['number'], 'and those of the number beside its tick');

	$ayse = _privacy_waiting_case('ayse');
	$own = array('ayse_booking', 'ayse_by_number', 'ayse_customer', 'ayse_named', 'ayse_order', 'ayse_ticket');
	pg_assert_same(array($own, $own), array($ayse['events'], $ayse['webhooks']), 'her request takes hers');
	pg_assert_same(20, $ayse['left']);
}

// The ticks take what carries the address or the number alone, never what is
// somebody else's or in another name.
function test_privacy_waiting_the_ticks()
{
	if (($berk = _privacy_waiting_case('berk_ticked')) === null) {
		return;
	}

	$nobody = array('bounce', 'nameless', 'nobody_order', 'nobody_ticket');
	pg_assert_same(array_merge(array('berk_booking', 'berk_customer', 'berk_named', 'berk_order', 'berk_ticket'), $nobody), $berk['events']);
	pg_assert_same($berk['events'], $berk['webhooks']);
	pg_assert_same(8, $berk['left'], 'the two in her name are still counted');
	pg_assert_same(array('ticked' => true, 'only' => array('491716000001'), 'left' => 5, 'named' => 4), $berk['number'], 'the tick says the same number as before');

	$ayse = _privacy_waiting_case('ayse_ticked');
	pg_assert_same(array_merge(array('ayse_booking', 'ayse_by_number', 'ayse_customer', 'ayse_named', 'ayse_order', 'ayse_ticket'), $nobody), $ayse['events']);
}

// One person's address and number: all of it, but what is somebody else's.
function test_privacy_waiting_of_one_person()
{
	if (($can = _privacy_waiting_case('can')) === null) {
		return;
	}

	pg_assert_same(array('can_booking', 'can_customer', 'can_linked', 'can_nameless', 'can_ticket'), $can['events'], 'not the booking for a child, a ticket and a booking tied to Eda, one in a strange name');
	pg_assert_same(4, $can['left'], 'the strange name is counted');
	pg_assert_same(array(), $can['said'][0], 'a shared address stays in another record\'s words');
	pg_assert_same(array('id' => 895, 'user_id' => 0, 'name' => 'Gone', 'email' => null), $can['payloads']['can_booking'] ?? null);
	pg_assert_false(isset($can['payloads']['eda_booking']) || isset($can['payloads']['eda_ticket']), 'her address and number stay with her booking and ticket');
}

// A number another contact has too, with nothing but what waits left of it.
function test_privacy_waiting_offers_the_tick_of_a_number()
{
	if (($lale = _privacy_waiting_case('lale')) === null) {
		return;
	}

	pg_assert_same(array(array(), 8, true), array($lale['events'], $lale['number']['left'] ?? 0, $lale['asked']), 'left, counted and asked about');
	$lale = _privacy_waiting_case('lale_ticked');
	pg_assert_same(array(array('last_profile', 'last_ticket'), 8), array($lale['events'], $lale['number']['left'] ?? 0));
}
