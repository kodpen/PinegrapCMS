<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the people on the new dashboard's Waiting on Me card
 * (includes/dashboard/v2/cards/waiting.php): whoever asks for an approval
 * or a read receipt is drawn with their profile, as the sender of a mention
 * is, so one person has one avatar on the card.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/team.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/waiting.php');

function test_dashboard_v2_waiting_asker_uses_the_profile()
{
	$people = array(119 => array('id' => 119, 'name' => 'ayse.yilmaz', 'initials' => 'AY', 'tone' => 3, 'presence' => 'online'));

	$asker = pg_dashboard_v2_waiting_asker('ayse.yilmaz', 119, $people);
	$sender = pg_dashboard_v2_person(array('name' => 'ayse.yilmaz') + $people[119]);

	pg_assert_same($sender, $asker, 'the asker is drawn as the same person sends a mention');
	pg_assert_same('AY', $asker['initials'], 'the profile\'s letters, not the first letter of the name');
	pg_assert_same('A', pg_dashboard_v2_waiting_asker('ayse.yilmaz', 0, $people)['initials'], 'with no account, the name alone');
}

function test_dashboard_v2_waiting_asks_for_the_askers()
{
	foreach (array('approvals.php', 'acks.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		pg_assert_true(strpos($source, "'asker_id'") !== false, $file . ' names the asker\'s account');
	}
}
