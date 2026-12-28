<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what of the site's own posts is no reading from outside for the
 * Site keeper (includes/workspace/site_keeper_site_text.php): a published
 * record only staff or the keeper wrote, and nothing that cannot be proved.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_site_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_content.php');

function _site_keeper_site_text_facts($record = array(), $more = array())
{
	return $more + array(
		'record'  => $record + array('complete' => '1', 'user_id' => '12', 'last_modified_user_id' => '12', 'form_editor_user_id' => '0', 'ip_address' => '0', 'contact_id' => '0',
			'order_id' => '0', 'made_by_order_item_id' => '0', 'http_referer' => '', 'tracking_code' => '', 'submitted_timestamp' => '1000', 'last_modified_timestamp' => '2000'),
		'staff'   => array(12 => true, 13 => true),
		'entries' => array(),
		'foreign' => 0,
		'rows'    => array('rows' => 'r1'),
		'apps'    => array(),
		'since'   => 900,
	);
}

function _site_keeper_site_text_entry($more = array(), $rows = 'r1')
{
	return $more + array('status' => 'applied', 'requested_by' => (string) PG_SITE_KEEPER_ID, 'decided_at' => '1000', 'clean' => true,
		'snapshot' => json_encode(array('keeper' => array('duty' => 'd_blog', 'wrote' => array('rows' => $rows)))));
}

function test_site_keeper_site_text_of_staff()
{
	pg_assert_same(true, ws_keeper_site_text_holds(_site_keeper_site_text_facts()));
	pg_assert_same(true, ws_keeper_site_text_holds(_site_keeper_site_text_facts(array('last_modified_user_id' => '13', 'form_editor_user_id' => '13'))));

	foreach (array(
		'a draft'                     => array('complete' => '0'),
		'sent by nobody known'        => array('user_id' => '0'),
		'a member\'s'                 => array('user_id' => '40'),
		'changed by a member'         => array('last_modified_user_id' => '40'),
		'a member may edit it'        => array('form_editor_user_id' => '40'),
		'sent from the site'          => array('ip_address' => '16909060'),
		'a contact\'s'                => array('contact_id' => '3'),
		'paid for'                    => array('order_id' => '4'),
		'made by an order'            => array('made_by_order_item_id' => '4'),
		'came from an address'        => array('http_referer' => 'https://shop.example/'),
		'came with a tracking code'   => array('tracking_code' => 'x'),
	) as $why => $record) {
		pg_assert_same(false, ws_keeper_site_text_holds(_site_keeper_site_text_facts($record)), $why);
	}

	pg_assert_same(false, ws_keeper_site_text_holds(_site_keeper_site_text_facts(array(), array('foreign' => 1))), 'given to an account, or saved through the API');
	pg_assert_same(false, ws_keeper_site_text_holds(array('record' => null) + _site_keeper_site_text_facts()), 'gone');
}

function test_site_keeper_site_text_an_application_was_there()
{
	$holds = function ($from, $to, $more = array()) {
		return ws_keeper_site_text_holds(_site_keeper_site_text_facts(array(), array('apps' => array(array($from, $to))) + $more));
	};

	pg_assert_same(true, $holds(2001, 9000), 'set up after the last save');
	pg_assert_same(true, $holds(100, 1000 - WS_KEEPER_APP_LAG - 1), 'last used before the record was made');
	pg_assert_same(false, $holds(100, 9000));
	pg_assert_same(false, $holds(1500, 1600), 'between the making and the last save');
	pg_assert_same(false, $holds(2000, 2000), 'the same second');
	pg_assert_same(false, $holds(100, 1000 - WS_KEEPER_APP_LAG), 'its last call is noted late');

	$own = array(_site_keeper_site_text_entry());
	pg_assert_same(true, $holds(100, 9000, array('entries' => $own)), 'as the keeper stored it, whoever else was there');
	pg_assert_same(false, $holds(100, 9000, array('entries' => $own, 'rows' => array('rows' => 'r2'))), 'changed since');
	pg_assert_same(false, $holds(100, 9000, array('entries' => $own, 'rows' => array())));
}

function test_site_keeper_site_text_of_the_keeper()
{
	$holds = function ($entries, $more = array()) {
		$own = array('user_id' => (string) PG_SITE_KEEPER_ID, 'last_modified_user_id' => (string) PG_SITE_KEEPER_ID);

		return ws_keeper_site_text_holds(_site_keeper_site_text_facts($more + $own, array('entries' => $entries)));
	};

	pg_assert_same(true, $holds(array(_site_keeper_site_text_entry())));
	pg_assert_same(true, $holds(array(_site_keeper_site_text_entry(array(), 'r2')), array('last_modified_user_id' => '12')), 'corrected by staff');
	pg_assert_same(true, $holds(array(_site_keeper_site_text_entry(array('snapshot' => null)))), 'its proposal, applied by a person');
	pg_assert_same(true, $holds(array(_site_keeper_site_text_entry(array('status' => 'undone')), _site_keeper_site_text_entry())));

	foreach (array(
		'its run read from outside' => array('clean' => false),
		'the keeper before this'    => array('decided_at' => '899'),
		'another assistant\'s'      => array('requested_by' => '12'),
	) as $why => $more) {
		pg_assert_same(false, $holds(array(_site_keeper_site_text_entry($more))), $why);
		pg_assert_same(false, $holds(array(_site_keeper_site_text_entry(), _site_keeper_site_text_entry($more))), $why . ', an earlier change');
	}
}

// Set for one reading, and gone after it whatever became of it.
function test_site_keeper_site_text_narrows_one_reading()
{
	pg_assert_same(null, pg_site_content_narrow());
	pg_assert_same('ws_keeper_site_rows', pg_site_content_narrow('ws_keeper_site_rows'));
	pg_assert_same('ws_keeper_site_rows', pg_site_content_narrow());
	pg_assert_same(null, pg_site_content_narrow(null));

	$run = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_jobs.php');
	pg_assert_true(preg_match('~try \{\s+\$read = ws_assist_reading_run\(\$row, \$state, \$job, \$name, \$args\);\s+\} finally \{.*?pg_site_content_narrow\(null\);~s', $run) === 1);
}
