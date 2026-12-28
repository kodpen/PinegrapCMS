<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A visitor may ask for the services a booking widget offers on a page they
 * may open (includes/fn/booking_offered.php): the free hours and the booking,
 * asked as each kind of visitor over a site with a widget in every place one
 * can stand.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_offered.php');
require_once(__DIR__ . '/helpers/sqlite.php');

/**
 * A site of its own; the widget numbered n offers the service numbered n.
 * Folders: 1 public, 10 private (user 7 may view), 12 guest, 13 registration,
 * 14 membership, 15 archived, 16 public with a design of its own for computers
 * and phones, 90 the Recycle Bin, 91 Drafts.
 *
 * @return array folder, PDO
 */
function _booking_offered_site()
{
	$folder = sys_get_temp_dir() . '/pgoffered' . str_replace('.', '', uniqid('', true));
	mkdir($folder);
	register_shutdown_function('_booking_offered_remove', $folder);
	$pdo = pg_test_sqlite(array(), $folder . '/site.sqlite');
	$ref = function ($id) {
		return '<div><!--pg-shared-ref:' . $id . '--></div>';
	};

	foreach (array(
		'CREATE TABLE config (page_cache_generation INTEGER, draft_folder_id INTEGER)',
		'INSERT INTO config VALUES (1, 91)',
		'CREATE TABLE folder (folder_id INTEGER PRIMARY KEY, folder_parent INTEGER, folder_access_control_type TEXT, folder_archived INTEGER DEFAULT 0, folder_style INTEGER DEFAULT 0, mobile_style_id INTEGER DEFAULT 0)',
		"INSERT INTO folder (folder_id, folder_parent, folder_access_control_type) VALUES (1, 0, 'public'), (10, 1, 'private'), (12, 1, 'guest'), (13, 1, 'registration'), (14, 1, 'membership'),
			(15, 1, 'public'), (16, 1, 'public'), (17, 16, ''), (90, 1, 'private'), (91, 1, 'private')",
		'UPDATE folder SET folder_archived = 1 WHERE folder_id = 15',
		'UPDATE folder SET folder_style = 5, mobile_style_id = 6 WHERE folder_id = 16',
		'CREATE TABLE aclfolder (aclfolder_user INTEGER, aclfolder_folder INTEGER, aclfolder_rights INTEGER, expiration_date TEXT)',
		"INSERT INTO aclfolder VALUES (7, 10, 1, '0000-00-00')",
		'CREATE TABLE custom_form_pages (page_id INTEGER, confirmation_page_id INTEGER, confirmation_alternative_page_id INTEGER)',
		'INSERT INTO custom_form_pages VALUES (900, 17, 0)',
		'CREATE TABLE experiments (id INTEGER, page_id INTEGER, status TEXT)',
		"INSERT INTO experiments VALUES (1, 1, 'running')",
		'CREATE TABLE experiment_variants (experiment_id INTEGER, draft_page_id INTEGER)',
		'INSERT INTO experiment_variants VALUES (1, 1), (1, 18)',
		'CREATE TABLE page_drafts (page_id INTEGER, folder_id INTEGER)',
		'INSERT INTO page_drafts VALUES (8, 1), (18, 1)',
		'CREATE TABLE cregion (cregion_id INTEGER PRIMARY KEY, cregion_name TEXT, cregion_content TEXT)',
		"INSERT INTO cregion VALUES (1, 'Side Bar', '" . $ref(110) . "'), (2, 'Made Over', '')",
		'CREATE TABLE style (style_id INTEGER PRIMARY KEY, style_code TEXT)',
		"INSERT INTO style VALUES (4, '" . $ref(114) . "'), (5, '<cregion>side bar</cregion>'), (6, '" . $ref(111) . "'), (7, '')",
		'CREATE TABLE pregion (pregion_page INTEGER, pregion_content TEXT)',
		"INSERT INTO pregion VALUES (19, '<p><cregion>Made Over</cregion></p>')",
		'CREATE TABLE auto_dialogs (id INTEGER PRIMARY KEY, enabled INTEGER, url TEXT, width INTEGER, height INTEGER, delay INTEGER, frequency INTEGER, page TEXT, open_on TEXT, open_scroll INTEGER, audience TEXT, place TEXT, content TEXT, component_id INTEGER)',
		"INSERT INTO auto_dialogs VALUES (1, 1, '', 0, 0, 0, 0, 'club', 'delay', 0, 'all', 'centre', 'component', 203), (2, 0, '', 0, 0, 0, 0, '', 'delay', 0, 'all', 'centre', 'component', 204)",
		'CREATE TABLE page (page_id INTEGER PRIMARY KEY, page_name TEXT, page_folder INTEGER, page_type TEXT, page_style INTEGER, mobile_style_id INTEGER, layout_type TEXT, page_tree_code TEXT)',
		'CREATE TABLE shared_components (id INTEGER PRIMARY KEY, category TEXT, tree_json TEXT, system_region_config TEXT)',
	) as $sql) {
		$pdo->exec($sql);
	}

	$page = $pdo->prepare('INSERT INTO page VALUES (?, ?, ?, ?, ?, ?, ?, ?)');

	foreach (array(
		array(1, 'home', 1, 'standard', 0, 0, $ref(101) . $ref(120)),
		array(2, 'club', 10, 'standard', 0, 0, $ref(102) . $ref(120)),
		array(3, 'for-guests', 12, 'standard', 0, 0, $ref(103)),
		array(4, 'for-registered', 13, 'standard', 0, 0, $ref(104)),
		array(5, 'for-members', 14, 'standard', 0, 0, $ref(105)),
		array(6, 'binned', 90, 'standard', 0, 0, $ref(106)),
		array(7, 'archived', 15, 'standard', 0, 0, $ref(107)),
		array(8, 'draft', 91, 'standard', 0, 0, $ref(108)),
		array(9, 'nested', 1, 'standard', 0, 0, $ref(202)),
		array(10, 'inherits', 17, 'standard', 0, 0, null),
		// Drawn with its own code, never with the design it is given.
		array(14, 'own-code', 1, 'standard', 4, 4, '<p>Plain</p>'),
		array(16, 'account', 1, 'my account', 0, 0, $ref(116)),
		array(17, 'thank-you', 13, 'standard', 0, 0, $ref(117)),
		array(18, 'home-b', 91, 'standard', 0, 0, $ref(118)),
		array(19, 'classic', 1, 'standard', 7, 7, ''),
		array(21, 'catalog', 1, 'standard', 0, 0, $ref(121)),
	) as $row) {
		$page->execute(array_merge(array_slice($row, 0, 6), array('system', $row[6])));
	}

	$component = $pdo->prepare('INSERT INTO shared_components VALUES (?, ?, ?, ?)');
	$tree = function ($id) {
		return json_encode(array('type' => 'root', 'children' => array(array('type' => 'shared_ref', 'props' => array('sharedId' => $id)))));
	};

	foreach (range(101, 120) as $id) {
		$component->execute(array($id, '', '{"type":"root","children":[]}', '{"regionType":"booking"}'));
	}

	foreach (array(
		array(121, '', '', '{"regionType":"catalog_listing","title":"booking"}'),
		array(201, '', $tree(109), null),
		array(202, '', $tree(201), null),
		array(203, '', $tree(112), null),
		array(204, '', $tree(113), null),
		// The component a common region was made into.
		array(205, 'common_region:2', $tree(119), null),
	) as $row) {
		$component->execute($row);
	}

	return array($folder, $pdo);
}

function _booking_offered_remove($folder)
{
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
		$entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
	}

	@rmdir($folder);
}

/** One request of the site by the visitor: the services each door answers. */
function _booking_offered_ask($site, $visitor, $reached = '')
{
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/booking_offered_run.php')
		. ' ' . escapeshellarg($site[0]) . ' ' . escapeshellarg($visitor) . ' ' . escapeshellarg($reached) . ' 2>&1');
	$answer = json_decode($out, true);
	pg_assert_true(is_array($answer), $out);

	return $answer;
}

/** The site as it is made, asked once by each visitor. */
function _booking_offered_answers()
{
	static $answers = null;

	if ($answers === null) {
		$site = _booking_offered_site();
		$answers = array();

		foreach (array('visitor', 'as guest', 'form sent', 'customer', 'private', 'member', 'staff') as $visitor) {
			$answers[$visitor] = _booking_offered_ask($site, $visitor);
		}
	}

	return $answers;
}

// On an open page: in its own code, two components deep, a common region of
// the folder's design, the folder's design for phones, the page an experiment
// shows, a common region made into a component, and beside a private page.
function _booking_offered_open()
{
	return array(101, 109, 110, 111, 118, 119, 120);
}

function test_booking_a_visitor_asks_for_what_an_open_page_offers()
{
	$answer = _booking_offered_answers()['visitor'];

	pg_assert_same(_booking_offered_open(), array_keys($answer['hours']), 'the free hours');
	pg_assert_same(_booking_offered_open(), $answer['booking'], 'the booking');
	pg_assert_same(array('month', 'day', 'hold'), $answer['hours'][101], 'each question of the widget');
	pg_assert_same(array(), array_diff_key($answer['hours'], array_filter($answer['hours'], function ($actions) {
		return $actions === array('month', 'day', 'hold');
	})), 'the three questions are answered alike');
}

function test_booking_a_page_access_covers_the_services_its_widget_offers()
{
	$more = array(
		'as guest' => array(103),
		// The confirmation page of the form this visitor sent.
		'form sent' => array(117),
		'customer' => array(103, 104, 116, 117),
		// The pop-up opens on the private page alone.
		'private' => array(102, 103, 104, 112, 116, 117),
		'member' => array(103, 104, 105, 116, 117),
	);

	foreach ($more as $visitor => $services) {
		$expected = array_merge(_booking_offered_open(), $services);
		sort($expected);
		$answer = _booking_offered_answers()[$visitor];

		pg_assert_same($expected, array_keys($answer['hours']), $visitor . ': the free hours');
		pg_assert_same($expected, $answer['booking'], $visitor . ': the booking');
	}
}

function test_booking_a_service_not_offered_is_answered_as_one_that_does_not_exist()
{
	foreach (array('visitor', 'member', 'staff') as $visitor) {
		$refused = array_keys(_booking_offered_answers()[$visitor]['refused']);

		pg_assert_same(1, count($refused), $visitor . ': one answer');
		$answer = json_decode($refused[0], true);
		pg_assert_same('service', $answer['error']);
		pg_assert_contains('sign in again', $answer['message'], 'the words say what to do');
	}
}

function test_booking_one_public_page_offers_every_service_to_everyone()
{
	$site = _booking_offered_site();
	$site[1]->exec('DELETE FROM page WHERE page_id <> 1');
	$site[1]->exec('DELETE FROM experiments');
	$site[1]->exec("UPDATE page SET page_tree_code = '<!--pg-shared-ref:101-->'");

	foreach (array('', 'language', 'frame') as $reached) {
		foreach (array('visitor', 'customer', 'member') as $visitor) {
			$answer = _booking_offered_ask($site, $visitor, $reached);

			pg_assert_same(array('101' => array('month', 'day', 'hold')), $answer['hours'], $visitor . ' ' . $reached);
			pg_assert_same(array(101), $answer['booking'], $visitor . ' ' . $reached);
		}
	}
}

function test_booking_staff_ask_for_every_service()
{
	pg_assert_same(range(101, 121), array_keys(_booking_offered_answers()['staff']['hours']));
	pg_assert_same(range(101, 121), _booking_offered_answers()['staff']['booking']);
}

function test_booking_offered_follows_the_saves_and_reads_the_pages_once()
{
	$site = _booking_offered_site();
	$first = _booking_offered_ask($site, 'visitor');
	pg_assert_true($first['pages_read'] > 0, 'the first question reads the pages');
	pg_assert_same(0, _booking_offered_ask($site, 'customer')['pages_read'], 'the next request does not');

	$site[1]->exec('UPDATE page SET page_folder = 10 WHERE page_id = 1');
	$site[1]->exec('UPDATE config SET page_cache_generation = 2');
	$moved = _booking_offered_ask($site, 'visitor');
	pg_assert_same(array(109, 110, 111, 119), array_keys($moved['hours']), 'a page moved to a private folder');

	// Who may open a folder is asked each time, not kept.
	$site[1]->exec("UPDATE folder SET folder_access_control_type = 'public' WHERE folder_id = 10");
	pg_assert_same(array(101, 102, 109, 110, 111, 112, 118, 119, 120), array_keys(_booking_offered_ask($site, 'visitor')['hours']), 'the folder opened');
}

function test_booking_offered_without_a_widget_reads_no_page()
{
	$site = _booking_offered_site();
	$site[1]->exec('DELETE FROM shared_components WHERE id <= 120');
	$answer = _booking_offered_ask($site, 'visitor');

	pg_assert_same(array(), $answer['hours']);
	pg_assert_same(0, $answer['pages_read']);
}

function test_booking_offered_services_are_the_buttons_drawn()
{
	pg_assert_same(array(3, 12), pg_booking_offered_in('<button type="button" data-pg-booking-service="3">A</button><a data-pg-booking-service="12">B</a><a data-pg-booking-service="3">A</a>'));
	pg_assert_same(array(), pg_booking_offered_in('<div data-pg-booking="{}">data-pg-booking-service=5</div>'));
}

function test_booking_offered_kept_reading_is_whole_and_of_this_content()
{
	$entry = array('created' => 1000, 'generation' => 4, 'version' => '1.0', 'map' => array('widgets' => array(), 'confirmation' => array()));

	pg_assert_true(pg_booking_offered_fresh($entry, 4, '1.0', 1100));
	pg_assert_false(pg_booking_offered_fresh($entry, 5, '1.0', 1100), 'the content changed');
	pg_assert_false(pg_booking_offered_fresh($entry, 4, '1.1', 1100), 'another version');
	pg_assert_false(pg_booking_offered_fresh($entry, 4, '1.0', 1000 + PG_BOOKING_OFFERED_TTL), 'too old');
	pg_assert_false(pg_booking_offered_fresh(array('map' => array('widgets' => array())) + $entry, 4, '1.0', 1100), 'cut short');
	pg_assert_false(pg_booking_offered_fresh(null, 4, '1.0', 1100));
}
