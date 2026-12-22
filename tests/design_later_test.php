<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a new site installed with its design chosen later
 * (includes/fn/design_later.php): where it stands, what its visitors read,
 * which pages count as its first design, the set-up card's first step
 * "Choose your design", and the doors that switch the mode on and off.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');

// The row, a design, maintenance mode: closed with the "being set up" page
// until a design is there, open then; a site without the row is not touched.
function test_design_later_verdict()
{
	pg_assert_same('closed', pg_design_later_verdict(true, true, false), 'no design yet: visitors get the being-set-up page');
	pg_assert_same('open', pg_design_later_verdict(true, true, true), 'a design written opens the site');
	pg_assert_same('open', pg_design_later_verdict(true, false, true), 'a design written clears the row though the site went live before');
	pg_assert_same('waiting', pg_design_later_verdict(true, false, false), 'gone live without a design: open, the step stays');
	pg_assert_same('none', pg_design_later_verdict(false, true, false), 'maintenance mode the owner turned on stays');
	pg_assert_same('none', pg_design_later_verdict(false, true, true), 'a design never ends the owner\'s maintenance mode');
	pg_assert_same('none', pg_design_later_verdict(false, false, false), 'a site without the row is unchanged');
}

// The visitor's words: being set up for such a site, maintenance otherwise.
function test_design_later_visitor_message()
{
	pg_assert_same('This site is being set up and will open soon.', pg_maintenance_message(true));
	pg_assert_same('This site is undergoing maintenance and will be back shortly.', pg_maintenance_message(false));
}

// A page of a visual design outside the bin and the drafts folder.
function test_design_later_designed_where()
{
	pg_assert_same('(page.page_style IN (4))', pg_design_later_designed_where('(page.page_style IN (4))', array()));
	pg_assert_same('(page.page_style IN (4)) AND page.page_folder NOT IN (7,9)', pg_design_later_designed_where('(page.page_style IN (4))', array(7, 9, 7)));
}

// The set-up card of a site waiting for its design: "Choose your design" first,
// a blocker that opens the New design window; it keeps the card open and is
// gone once the design is there.
function test_design_later_setup_card_first_step()
{
	$waiting = array('design_later' => true, 'maintenance' => true, 'https' => true, 'mail_ready' => true);

	foreach (pg_launch_journey_purposes() as $purpose) {
		pg_assert_same('design', pg_launch_journey_steps($purpose, $waiting)[0], 'first step: ' . $purpose);
		pg_assert_false(in_array('design', pg_launch_journey_steps($purpose), true), 'no fact, no step: ' . $purpose);
		pg_assert_false(in_array('design', pg_launch_journey_steps($purpose, array('design_later' => false)), true), 'design there, no step: ' . $purpose);
	}

	$card = pg_launch_journey_card('shop', $waiting, array('design'));
	$first = $card['rows'][0];
	pg_assert_same('design', $first['key'], 'the card\'s first row, even when hidden');
	pg_assert_same('Choose your design', $first['name']);
	pg_assert_same('view_system_styles.php?start=template', $first['url'], '"Do it" opens the New design window');
	pg_assert_same('blocker', $first['level']);
	pg_assert_false($first['hide'], 'no "Not for this site" on it');
	pg_assert_same('Visitors see a "being set up" page until the first design is on the site', $first['line']);
	pg_assert_same('blocked', $card['status']['key']);

	$check = pg_launch_journey_golive_check('other', $waiting, array());
	pg_assert_same(array('maintenance', 'design'), array_slice(array_map(function ($row) {
		return $row['key'];
	}, $check['blockers']), 0, 2), 'go-live names it after maintenance mode');
	pg_assert_false(pg_launch_journey_card_closes('other', $waiting, array()), 'the card stays while it waits');

	pg_assert_same(array('key' => 'design', 'state' => 'done', 'level' => 'none', 'reason' => ''), array('key' => 'design') + pg_launch_journey_rule('design', array(), 'other'));
}

// The doors: the installer's owed step switches the mode on with no end; the
// owner switching it on in Site Settings takes the site's row away; the gate
// asks the row only while the mode holds, before letting staff through.
function test_design_later_doors()
{
	$install = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');
	pg_assert_contains("UPDATE config SET maintenance_mode = '1', maintenance_until = '0'", $install);

	$save = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/maintenance.save.php');
	pg_assert_contains("if (\$maintenance_switched) {\n            pg_config_text_save(pg_install_design_later_name(), '');", $save);

	$gate = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_mode.php');
	$holds = strpos($gate, "if (!pg_maintenance_holds(\$settings['on'], \$settings['until'], \$now)) {");
	$settle = strpos($gate, 'pg_design_later_settle(true)');
	$passes = strpos($gate, "|| pg_maintenance_passes(\$settings['allow'])");
	pg_assert_true(($holds !== false) && ($settle > $holds) && ($passes > $settle), 'held, then the row, then who passes');
}
