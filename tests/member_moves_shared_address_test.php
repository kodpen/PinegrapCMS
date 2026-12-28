<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the save of Email Preferences by a signed-in member who shares
 * the address with others: which contacts it writes, with and without a new
 * address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_preference_lists.php');

// The part of email_preferences.php that picks the contacts the save writes.
function _member_moves_part()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/email_preferences.php');
	$start = strpos($source, '// get the contacts the page speaks for, so they can be updated');
	$end = strpos($source, 'if ($user_id > 0) {', (int) $start);

	return (($start === false) || ($end === false)) ? '' : substr($source, $start, $end - $start);
}

// The ids it picks, with the database answered from $names (id => first name;
// the contacts of the old address) and $own_name for a member's contact that
// has another one.
function _member_moves_written($names, $contact_id, $new, $own_name = '', $old = 'family@example.com')
{
	if (!function_exists('PgMemberMoves\\pick')) {
		eval('namespace PgMemberMoves;
			function db_q($query, $params = array()) { return new \ArrayIterator($GLOBALS["pg_member_moves_rows"]); }
			function mysqli_fetch_assoc($result) { $row = $result->current(); $result->next(); return $row; }
			function pg_email_lists_where($where) { $GLOBALS["pg_member_moves_where"] = $where; return array(35 => true); }
			class Form { public $new; function get_field_value($name) { return $this->new; } }
			function pick($contact_id, $current_email_address, $new) {
				$user_id = 3; $answers_held = false; $answers_where = ""; $liveform = new Form(); $liveform->new = $new;
				$answer = array("lists" => array(8 => true, 9 => false, 13 => true, 35 => true));
				$lists_shown = array(8 => true, 13 => true, 35 => true);
				$contact_groups = array();
				foreach (array(8 => "open", 9 => "open", 13 => "closed", 35 => "open") as $id => $type) { $contact_groups[] = array("id" => (string) $id, "email_subscription_type" => $type); }
				' . _member_moves_part() . '
				$GLOBALS["pg_member_moves_lists"] = array(array_keys($lists_shown), array_keys($answer["lists"]), array_column($contact_groups, "id"));
				return array_map("intval", array_column($contacts, "id"));
			}');
	}

	$GLOBALS['pg_member_moves_rows'] = array();

	foreach ($names as $id => $name) {
		$GLOBALS['pg_member_moves_rows'][] = array('id' => (string) $id, 'first_name' => $name, 'has_address' => '1');
	}

	if (!isset($names[$contact_id])) {
		$GLOBALS['pg_member_moves_rows'][] = array('id' => (string) $contact_id, 'first_name' => $own_name, 'has_address' => '0');
	}

	return \PgMemberMoves\pick((string) $contact_id, $old, $new);
}

function test_member_moves_only_their_own_contacts()
{
	$family = array(5 => 'Mehmet', 8 => 'Ayşe', 9 => 'Zeynep');

	pg_assert_same(array(8), _member_moves_written($family, 8, 'ayse@example.com'), 'the relatives stay');
	pg_assert_same(array(8, 12), _member_moves_written($family + array(12 => 'AYSE'), 8, 'ayse@example.com'), 'her guest order\'s contact goes along');
}

// An answer about mail belongs to the address while the address stays.
function test_save_without_a_new_address_answers_for_all()
{
	$family = array(5 => 'Mehmet', 8 => 'Ayşe', 9 => 'Zeynep');

	foreach (array('family@example.com', ' Family@Example.com') as $same) {
		pg_assert_same(array(5, 8, 9), _member_moves_written($family, 8, $same), 'every contact of the address');
	}

	pg_assert_same(array(5, 9, 8), _member_moves_written(array(5 => 'Mehmet', 9 => 'Zeynep'), 8, 'family@example.com', 'Ayşe'), 'and the member\'s own at another address');
}

// A list that stood ticked through a relative (8 open, 13 closed) and one the
// member is on (35): the open one reads as ticked now, so the member joins it;
// the closed one is no answer of theirs.
function test_list_of_a_relative_is_joined_or_dropped()
{
	$family = array(5 => 'Mehmet', 8 => 'Ayşe', 12 => 'Ayşe');

	_member_moves_written($family, 8, 'ayse@example.com');
	pg_assert_same('contacts.id IN (8, 12)', $GLOBALS['pg_member_moves_where'], 'the lists of those who move');
	pg_assert_same(array(array(13, 35), array(8, 9, 35), array('8', '9', '35')), $GLOBALS['pg_member_moves_lists'], 'on a new address');

	_member_moves_written($family, 8, 'family@example.com');
	pg_assert_same(array(array(8, 13, 35), array(8, 9, 13, 35), array('8', '9', '13', '35')), $GLOBALS['pg_member_moves_lists'], 'the address stays');

	pg_assert_same(array(8), pg_email_lists_left_behind(array(8 => true, 9 => true, 10 => false, 35 => true), array(8 => true, 10 => true, 35 => true), array(35 => true)), 'ticked now and cleared ones are answers');
	pg_assert_same(array(8), pg_email_lists_left_behind(array(8 => true), array(8 => true), array(8 => false)), 'refused by those who move');
}

// The member's contact holds another address than the account.
function test_member_contact_off_the_address_is_written()
{
	pg_assert_same(array(12, 8), _member_moves_written(array(5 => 'Mehmet', 9 => 'Zeynep', 12 => 'Ayşe'), 8, 'ayse@example.com', 'Ayşe'), 'with the one of her name');
	pg_assert_same(array(8), _member_moves_written(array(), 8, 'ayse@example.com', 'Ayşe'), 'nobody else on the address');
}

// A contact made on this save has no name yet.
function test_member_without_a_name_leaves_the_family()
{
	pg_assert_same(array(20), _member_moves_written(array(5 => 'Mehmet', 9 => 'Zeynep', 20 => ''), 20, 'ayse@example.com'), 'only their own');
	pg_assert_same(array(5, 7, 20), _member_moves_written(array(5 => 'Ayşe', 7 => 'Ayşe Nur', 20 => ''), 20, 'ayse@example.com'), 'one person\'s contacts');
}

// What the loop writes and records are the contacts picked.
function test_member_save_writes_the_picked_contacts()
{
	$source = (string) preg_replace('/\s+/', ' ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/email_preferences.php'));

	pg_assert_same(1, substr_count($source, 'foreach ($contacts as $contact) {'), 'one loop');
	pg_assert_contains("pg_audit_site_record('update', 'contacts', (int) \$contact['id'], \$audit_before);", $source, 'its audit line');
	pg_assert_same(1, substr_count($source, 'UPDATE contacts'), 'no write by address');
}

// A waiting campaign has one recipient for the shared address: when its
// contact moves, the others it was for keep one of their own.
function test_waiting_campaign_stays_for_the_others()
{
	$source = (string) preg_replace('/\s+/', ' ', pg_test_function_source('pg_email_move_waiting_mail'));
	$insert = strpos($source, 'INSERT INTO email_recipients');
	$update = strpos($source, 'UPDATE email_recipients');

	pg_assert_true(($insert !== false) && ($insert < $update), 'before the row is moved');
	pg_assert_contains("(\" . pg_email_address_sql('others.email_address', \$old) . \")", $source, 'somebody still at the old address');
	pg_assert_contains("(lists.type = 'included')", $source, 'in a group of the campaign');
	pg_assert_contains("((email_campaigns.purpose = 'transactional') OR (others.opt_in = '1'))", $source, 'and opted in');
}
