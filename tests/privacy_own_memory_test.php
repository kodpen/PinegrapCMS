<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A person's own assistant memory in the personal data export and at an
 * erasure: who gets it whole, what every other export says, how a number is
 * found in a text, and that nothing of another person's memory is told but
 * whose it is.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_memory.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_names_left.php');
require_once(__DIR__ . '/privacy_copied_texts_test.php');

function privacy_own_memory_test_row()
{
	return array('id' => 4, 'channel_id' => 0, 'user_id' => 7, 'title' => 'My salary', 'text' => 'It is a secret.', 'tags' => 'money,home', 'project' => 'Me', 'pinned' => 1, 'expires_at' => 0,
		'author_kind' => 'user', 'author_id' => 7, 'updated_by_kind' => 'app', 'updated_by_id' => 2, 'written_via' => 'claude', 'created_at' => 100, 'updated_at' => 200);
}

function test_privacy_own_memory_whole_only_for_its_reader()
{
	$users = array(array('user_id' => 7, 'user_email' => 'Ada@Example.com '), array('user_id' => 8, 'user_email' => 'ada@work.example'));

	pg_assert_same(array(), pg_privacy_own_memory_readers($users, ''), 'a file or a screen staff read');
	pg_assert_same(array(7), pg_privacy_own_memory_readers($users, 'ada@example.com'), 'the account whose own address the link goes to');
	pg_assert_same(array(), pg_privacy_own_memory_readers($users, 'contact@example.com'), 'an account found through a contact');
	pg_assert_same(array(), pg_privacy_own_memory_readers(array(array('user_id' => 9, 'user_email' => '')), ' '), 'no address is nobody\'s');

	$name = function ($kind, $id) {
		return $kind . ' ' . $id;
	};
	$whole = pg_privacy_own_memory_row(privacy_own_memory_test_row(), true, $name);
	pg_assert_same(array('My salary', 'It is a secret.', 'money,home', 'Me', 1, 'user 7', 'app 2', 'claude'), array($whole['title'], $whole['text'], $whole['tags'], $whole['project'], $whole['pinned'], $whole['author'], $whole['updated_by'], $whole['written_via']));

	$short = pg_privacy_own_memory_row(privacy_own_memory_test_row(), false, $name);
	pg_assert_same(array('record' => 'memory', 'id' => 4, 'created_at' => 100, 'updated_at' => 200, 'expires_at' => 0), $short, 'number and dates alone');

	pg_assert_true(pg_privacy_own_memory_line(array($short)) !== '', 'the export says why');
	pg_assert_same('', pg_privacy_own_memory_line(array($whole)));
	pg_assert_same('', pg_privacy_own_memory_line(array(array('record' => 'note'))));
}

// Only the file behind the link is told where it goes, and to the address
// the link is mailed to.
function test_privacy_own_memory_only_the_link_names_an_address()
{
	pg_assert_contains("'sent_to' => (string) \$request['email']", pg_test_function_source('pg_privacy_link_prepare'));
	pg_assert_contains("(string) (\$meta['sent_to'] ?? '')", pg_test_function_source('pg_privacy_export_build'));
	pg_assert_contains('pg_privacy_own_memory_readers($users, $sent_to)', pg_test_function_source('pg_privacy_export_collect'));

	foreach (array('/privacy_export.php', '/includes/fn/privacy_requests.php') as $file) {
		pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . $file), "'sent_to'") !== false, $file);
	}
}

function test_privacy_own_memory_number_in_a_text()
{
	$number = pg_privacy_number_text_pattern(array('905321234567'));

	foreach (array('Call 0532 123 45 67 today', 'tel:+90 (532) 123-45-67', '5321234567', '00905321234567.', "0532\u{00A0}123\u{00A0}45\u{00A0}67") as $text) {
		pg_assert_same(1, preg_match($number['pattern'], $text), $text);
		pg_assert_same(1, preg_match('/' . $number['sql'] . '/', $text), 'the query brings it: ' . $text);
	}

	foreach (array('0532 123 45 68', '95321234567890', 'order 1234567') as $text) {
		pg_assert_same(0, preg_match($number['pattern'], $text), $text);
	}

	pg_assert_same(array('sql' => '', 'pattern' => ''), pg_privacy_number_text_pattern(array()));
	pg_assert_same(array('sql' => '', 'pattern' => ''), pg_privacy_number_text_pattern(array("1' OR 1=1")), 'digits alone reach the query');
}

// A shared number nobody ticked is not looked for.
function test_privacy_own_memory_also_takes_the_persons_numbers()
{
	$scope = array('plain_emails' => array('ada@example.com'), 'phones' => array('905321234567', '905320000000'), 'number_meant' => array('address_only' => false, 'own' => array('905321234567')));
	$also = pg_privacy_memory_also($scope);
	pg_assert_same(array('905321234567'), $also['numbers']);
	pg_assert_same(array(), pg_privacy_memory_also(array())['numbers']);

	$read = pg_privacy_names_left_also($also, array('title', 'text'));
	pg_assert_contains("text LIKE '%ada@example.com%'", $read['where']);
	pg_assert_contains("text REGEXP '", $read['where']);
	pg_assert_true($read['stands'](array('title' => 'Ada', 'text' => 'ring 0532 123 45 67')), 'by the number');
	pg_assert_true($read['stands'](array('title' => 'Ada', 'text' => 'write ada@example.com')), 'by the address');
	pg_assert_false($read['stands'](array('title' => 'Ada', 'text' => 'ring 0532 000 00 00')));
}

// Who sends gifts to three hundred people has as many numbers on file. One
// pattern of them all is refused, by PHP from some 17 numbers on and by the
// database from 268.
function test_privacy_own_memory_takes_the_numbers_of_many_recipients()
{
	$numbers = array();

	for ($i = 0; $i < 300; $i++) {
		$numbers[] = '90532' . str_pad((string) ($i * 7919), 7, '0', STR_PAD_LEFT);
	}

	$read = pg_privacy_names_left_also(array('emails' => array(), 'usernames' => array(), 'column' => 'title', 'numbers' => $numbers), array('text'));

	foreach (array(0, 16, 150, 299) as $i) {
		$text = 'ring 0' . substr($numbers[$i], 2, 3) . ' ' . substr($numbers[$i], 5, 3) . ' ' . substr($numbers[$i], 8);
		pg_assert_true($read['stands'](array('title' => '', 'text' => $text)), $text);
	}

	pg_assert_false($read['stands'](array('title' => '', 'text' => 'ring 0532 000 00 01')), 'a number of nobody');
	pg_assert_same(3, preg_match_all("/text REGEXP '([^']+)'/", $read['where'], $asked));

	foreach ($asked[1] as $pattern) {
		pg_assert_true(strlen($pattern) < 7500, 'a hundred numbers in one condition at most: ' . strlen($pattern));
	}
}

// Every kind of memory is looked through; of other people's own only whose.
function test_privacy_own_memory_of_others_is_only_whose()
{
	$source = pg_test_function_source('pg_privacy_ws_names_left_kinds');

	foreach (array("'ws_memory'", "'ws_channel_memory'", "'ws_own_memory'") as $kind) {
		pg_assert_contains($kind . ' => array(', $source);
	}

	pg_assert_contains("' AND NOT (' . \$own . ')'", $source, 'their own goes with the erasure');

	$found = array('rows' => 2, 'more' => false, 'ids' => array(8, 9));
	$left = array('ws_own_memory' => $found, 'ws_memory' => array('rows' => 1, 'more' => false, 'ids' => array()));

	pg_assert_same(array('ws_memory'), array_keys(pg_privacy_own_memory_unsaid($left)), 'the dry run names nobody');
	pg_assert_same(array('rows' => 2), pg_privacy_names_left_entry($left)['ws_own_memory'], 'the audit line keeps how many people, not who');

	// The answer of a run that wrote nothing is cut whatever stopped it.
	$erase = pg_test_function_source('pg_privacy_erase');
	pg_assert_contains("if (empty(\$result['ran'])) {\n        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_memory.php');\n        \$result['names_left'] = pg_privacy_own_memory_unsaid(\$result['names_left']);", $erase);
	pg_assert_true(strrpos($erase, "\$result['names_left'] = ") < strrpos($erase, 'return $result;'));
	pg_assert_contains('count($found[\'ids\'])', pg_test_function_source('pg_privacy_names_left'), 'people are counted, not records');
}

// Read over a database: the three kinds of memory, found by the name, the
// address and the number, the person's own left out.
function test_privacy_own_memory_an_erasure_reads_every_memory()
{
	$rows = array(
		array(1, 0, 0, 'Style', 'Write to Ada Deniz formally.'),
		array(2, 5, 0, 'Delivery', 'Ring 0532 123 45 67 first.'),
		array(3, 6, 0, 'Delivery', 'Ring 0532 123 45 68 first.'),
		array(4, 0, 8, 'Hidden title', 'Hidden: ada@example.com'),
		array(5, 0, 8, 'Hidden title', 'Hidden: Ada Deniz'),
		array(6, 0, 9, 'Hidden title', 'Mert Kaya'),
		array(7, 0, 7, 'Mine', 'I am Ada Deniz'),
		array(8, 0, 2147483646, 'Notebook', 'Wrote to Ada Deniz'),
	);
	$out = privacy_copied_texts_test_run(array(
		'scope' => array('user_ids' => array(7), 'plain_emails' => array('ada@example.com'), 'phones' => array('905321234567')),
		'titles' => array('Ada Deniz'),
		'tables' => array(
			'user' => array(array('user_id' => 7, 'user_username' => 'ada'), array('user_id' => 8, 'user_username' => 'bora'), array('user_id' => 9, 'user_username' => 'cem')),
			'ws_channel_memory' => array_map(function ($row) {
				return array_combine(array('id', 'channel_id', 'user_id', 'title', 'text'), $row) + array('tags' => '', 'project' => '');
			}, $rows),
		),
	));

	pg_assert_same(1, $out['left1']['ws_memory']['rows'], 'the general memory, by the name');
	pg_assert_same(array(1, array(5)), array($out['left1']['ws_channel_memory']['rows'], $out['left1']['ws_channel_memory']['ids']), 'a channel\'s, by the number: the channel to open');
	pg_assert_same(array(1, array(8)), array($out['left1']['ws_own_memory']['rows'], $out['left1']['ws_own_memory']['ids']), 'one person, though two records hold it');
	pg_assert_same(1, $out['left1']['ws_keeper_notebook']['rows'], 'the Site keeper\'s notebook is named as its own');
	pg_assert_same(array('rows' => 1), $out['entry1']['ws_own_memory']);

	pg_assert_contains('bora.', $out['html1'], 'whose');
	pg_assert_contains('Ask these people', $out['html1']);
	pg_assert_contains('workspace.php?channel=5', $out['html1']);

	foreach (array('Hidden', '#8', 'cem') as $never) {
		pg_assert_false(strpos($out['html1'], $never) !== false, $never);
	}
}
