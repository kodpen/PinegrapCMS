<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an article taken off the site and put back
 * (includes/fn/activitypub_outbox.php): a server that keeps a tombstone for
 * a deleted address refuses it for good, so the article goes out under a
 * new address read from the log, and everything that knows an object's
 * address (the sweep, replies, likes and boosts, the outbox collection, the
 * object's own answer) knows the new one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_inbox.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_comments.php');

function ap_put_back_test_site()
{
	return array(
		'base'               => 'https://blog.example/',
		'host'               => 'blog.example',
		'handle'             => 'news',
		'name'               => 'Example News',
		'summary'            => '',
		'type'               => 'Organization',
		'icon'               => '',
		'public_key'         => '',
		'software_directory' => 'pinegrap',
		'version'            => '2026.11.0',
		'followers'          => 0,
	);
}

/**
 * One sweep over a log kept in an array, against a server that remembers
 * deleted addresses as Mastodon does.
 *
 * @param array $log     the log's activity addresses, added to
 * @param array $server  shown (address => true), gone (address => true)
 * @param array $current first address => change time
 * @param int   $now
 * @return array the queued steps as "type address"
 */
function ap_put_back_test_sweep(&$log, &$server, $current, $now)
{
	$logged = pg_ap_logged_objects($log);
	$live = pg_ap_live_addresses(array_keys($current), $logged);
	$stamps = array();
	$sent = array();

	foreach ($current as $base => $stamp) {
		$stamps[$live[$base]] = $stamp;
	}

	foreach (pg_ap_sweep_plan($stamps, $logged) as $step) {
		$object = $step['object'];
		$stamp = ($step['type'] === 'Delete') ? $now : $stamps[$object];
		$log[] = $object . '#' . strtolower($step['type']) . '-' . $stamp;
		$sent[] = $step['type'] . ' ' . $object;

		if ($step['type'] === 'Delete') {
			unset($server['shown'][$object]);
			$server['gone'][$object] = true;
		} elseif (!isset($server['gone'][$object])) {
			$server['shown'][$object] = true;
		}
	}

	return $sent;
}

function test_ap_put_back_a_server_that_keeps_tombstones_shows_it_again()
{
	foreach (array('r', 'p') as $kind) {
		$first = 'https://blog.example/@news/' . $kind . '/42';
		$log = array();
		$server = array('shown' => array(), 'gone' => array());

		pg_assert_same(array('Create ' . $first), ap_put_back_test_sweep($log, $server, array($first => 100), 110), 'out');
		pg_assert_same(array(), ap_put_back_test_sweep($log, $server, array($first => 100), 120), 'nothing again');
		pg_assert_same(array('Delete ' . $first), ap_put_back_test_sweep($log, $server, array(), 200), 'off');
		pg_assert_same(array(), ap_put_back_test_sweep($log, $server, array(), 210), 'off, nothing again');

		pg_assert_same(array('Create ' . $first . '/2'), ap_put_back_test_sweep($log, $server, array($first => 100), 300), 'put back');
		pg_assert_same(array($first . '/2' => true), $server['shown'], 'shown again');
		pg_assert_same(array(), ap_put_back_test_sweep($log, $server, array($first => 100), 310), 'put back, nothing again');

		pg_assert_same(array('Update ' . $first . '/2'), ap_put_back_test_sweep($log, $server, array($first => 400), 410), 'changed');
		pg_assert_same(array('Delete ' . $first . '/2'), ap_put_back_test_sweep($log, $server, array(), 500), 'off again');
		pg_assert_same(array(), $server['shown']);
		pg_assert_same(array('Create ' . $first . '/3'), ap_put_back_test_sweep($log, $server, array($first => 400), 600), 'put back twice');
		pg_assert_same(array($first . '/3' => true), $server['shown'], 'shown once more');
	}
}

function test_ap_put_back_live_address_is_read_from_the_log()
{
	$r = 'https://blog.example/@news/r/';
	$logged = pg_ap_logged_objects(array(
		$r . '1#create-10',
		$r . '2#create-10', $r . '2#delete-20',
		$r . '3#create-10', $r . '3#delete-20', $r . '3#create-30',
		$r . '4#create-10', $r . '4#delete-20', $r . '4/2#create-30', $r . '4/2#delete-40',
		$r . '5#create-10', $r . '5#delete-20', $r . '5/2#create-30',
		$r . '71#create-10', $r . '71#delete-20',
	));

	pg_assert_same(array(
		$r . '1' => $r . '1',
		$r . '2' => $r . '2/2',
		$r . '3' => $r . '3',
		$r . '4' => $r . '4/3',
		$r . '5' => $r . '5/2',
		$r . '7' => $r . '7',
	), pg_ap_live_addresses(array($r . '1', $r . '2', $r . '3', $r . '4', $r . '5', $r . '7'), $logged));
	pg_assert_same(array($r . '9' => $r . '9'), pg_ap_live_addresses(array($r . '9'), array()), 'nothing logged');
	pg_assert_same(array(), pg_ap_live_addresses(array(), $logged));

	// The tenth and later addresses are counted as numbers.
	$log = array($r . '6#create-1', $r . '6#delete-2');

	for ($n = 2; $n <= 10; $n++) {
		$log[] = $r . '6/' . $n . '#create-' . $n;
		$log[] = $r . '6/' . $n . '#delete-' . $n;
	}

	pg_assert_same(array($r . '6' => $r . '6/11'), pg_ap_live_addresses(array($r . '6'), pg_ap_logged_objects($log)));
}

function test_ap_put_back_addresses_are_read_back()
{
	$first = 'https://blog.example/@news/r/42';

	pg_assert_same($first . '/2', pg_ap_object_address($first, 2));
	pg_assert_same($first, pg_ap_object_address($first, 1));
	pg_assert_same(array('base' => $first, 'number' => 1), pg_ap_object_split($first));
	pg_assert_same(array('base' => $first, 'number' => 2), pg_ap_object_split($first . '/2'));
	pg_assert_same(array('base' => 'https://blog.example/@news/p/7', 'number' => 12), pg_ap_object_split('https://blog.example/@news/p/7/12'));

	foreach (array($first . '/1', $first . '/0', $first . '/02', $first . '/x', $first . '/2/3', 'https://blog.example/@news/c/4/2', 'https://blog.example/news/p/4/2', 'https://blog.example/@news') as $other) {
		pg_assert_same(null, pg_ap_object_split($other), $other);
	}

	pg_assert_same($first, pg_ap_object_base($first . '/3'));
	pg_assert_same($first, pg_ap_object_base($first));
	pg_assert_same('https://blog.example/first-post', pg_ap_object_base('https://blog.example/first-post'), 'any other address stays');

	pg_assert_same(array('object' => $first . '/2', 'type' => 'create', 'stamp' => 300), pg_ap_activity_key($first . '/2#create-300'));
}

function test_ap_put_back_a_reply_to_either_address_finds_the_article()
{
	$site = ap_put_back_test_site();

	foreach (array('r/42', 'r/42/2', 'r/42/13') as $path) {
		pg_assert_same(array('kind' => 'r', 'id' => 42), pg_ap_reply_ref('https://blog.example/@news/' . $path, $site), $path);
	}

	pg_assert_same(array('kind' => 'p', 'id' => 7), pg_ap_reply_ref('https://blog.example/@news/p/7/2', $site));

	foreach (array('r/42/1', 'r/42/x', 'r/42/2/2', 'c/42/2') as $path) {
		pg_assert_same(null, pg_ap_reply_ref('https://blog.example/@news/' . $path, $site), $path);
	}
}

function test_ap_put_back_a_like_of_either_address_is_one_like()
{
	$site = ap_put_back_test_site();
	$actor = 'https://mastodon.example/users/alice';
	$first = 'https://blog.example/@news/r/42';

	foreach (array('Like', 'Announce') as $type) {
		foreach (array($first, $first . '/2') as $address) {
			$activity = array('id' => $actor . '#likes/9', 'type' => $type, 'actor' => $actor, 'object' => $address);
			$react = pg_ap_inbox_plan($activity, $site)[0];
			$undo = pg_ap_inbox_plan(array('id' => $actor . '#undo/9', 'type' => 'Undo', 'actor' => $actor, 'object' => $activity), $site)[0];

			pg_assert_same('react', $react['do']);
			pg_assert_same($first, $react['object'], $type . ' of ' . $address . ' counts for the article');
			pg_assert_same('unreact', $undo['do']);
			pg_assert_same($first, $undo['object'], 'and its Undo');
		}
	}

	pg_assert_same(array($first), pg_ap_thread_objects($site, 3, 'submitted_form', 42), 'the address the counts are read by');
}

function test_ap_put_back_the_collection_shows_only_the_newest_address()
{
	$first = 'https://blog.example/@news/r/42';
	$create = array('id' => $first . '/2#create-100', 'type' => 'Create', 'object' => array('id' => $first . '/2', 'type' => 'Article'));
	$delete = array('id' => $first . '#delete-200', 'type' => 'Delete', 'object' => array('id' => $first, 'type' => 'Tombstone'));
	$other = array('id' => 'https://blog.example/@news/r/4#create-90', 'type' => 'Create', 'object' => array('id' => 'https://blog.example/@news/r/4', 'type' => 'Article'));

	pg_assert_same(array($create, $other), pg_ap_outbox_visible(array($create, $delete, $other), 20));

	$gone = array('id' => $first . '/2#delete-300', 'type' => 'Delete', 'object' => array('id' => $first . '/2', 'type' => 'Tombstone'));
	pg_assert_same(array($gone), pg_ap_outbox_visible(array($gone, $create, $delete), 20), 'taken off again: no old content');
}

function test_ap_put_back_the_article_carries_the_moment_it_was_put_back()
{
	$site = ap_put_back_test_site();
	$first = 'https://blog.example/@news/p/7';
	$page = array('page_id' => 7, 'page_name' => 'spring-menu', 'page_title' => 'Spring menu', 'page_meta_description' => '', 'published' => 1000, 'updated' => 2000);

	$article = pg_ap_object_for_page(pg_ap_put_back_row($page, $first . '/2', 500000), $site);
	pg_assert_same($first . '/2', $article['id']);
	pg_assert_same('https://blog.example/spring-menu', $article['url'], 'the address a reader opens stays');
	pg_assert_same(pg_ap_time(500000), $article['published'], 'a server shows a post in timelines by this time');
	pg_assert_true(!isset($article['updated']), 'no change since');

	$page['updated'] = 600000;
	$article = pg_ap_object_for_page(pg_ap_put_back_row($page, $first . '/2', 500000), $site);
	pg_assert_same(pg_ap_time(500000), $article['published'], 'kept by an Update');
	pg_assert_same(pg_ap_time(600000), $article['updated']);

	pg_assert_same($page, pg_ap_put_back_row($page, $first, 500000), 'a first address changes nothing');

	$record = array('id' => 42, 'url' => 'https://blog.example/blog/first', 'title' => 'First', 'description' => '', 'published' => 1000, 'updated' => 2000);
	$article = pg_ap_object_for_record(pg_ap_put_back_row($record, 'https://blog.example/@news/r/42/3', 500000), $site);
	pg_assert_same('https://blog.example/@news/r/42/3', $article['id']);
	pg_assert_same(pg_ap_time(500000), $article['published']);

	// The Create says the same time; an Update its own.
	$create = pg_ap_activity($site, 'Create', $article, 2000);
	pg_assert_same('https://blog.example/@news/r/42/3#create-2000', $create['id'], 'named by the change time, as the sweep compares it');
	pg_assert_same(pg_ap_time(500000), $create['published']);
	pg_assert_same(pg_ap_time(600000), pg_ap_activity($site, 'Update', $article, 600000)['published']);
}

function test_ap_put_back_what_an_address_answers()
{
	$first = 'https://blog.example/@news/r/42';
	$out = pg_ap_logged_objects(array($first . '#create-10'));
	$off = pg_ap_logged_objects(array($first . '#create-10', $first . '#delete-20'));
	$back = pg_ap_logged_objects(array($first . '#create-10', $first . '#delete-20', $first . '/2#create-10'));

	pg_assert_same(200, pg_ap_object_status($first, $out, true), 'published');
	pg_assert_same(404, pg_ap_object_status($first, $out, false), 'taken off, its Delete not sent yet');
	pg_assert_same(410, pg_ap_object_status($first, $off, false), 'deleted');
	pg_assert_same(410, pg_ap_object_status($first, $off, true), 'deleted, put back, not sent yet');
	pg_assert_same(404, pg_ap_object_status($first . '/2', $off, true), 'an address not sent yet');
	pg_assert_same(410, pg_ap_object_status($first, $back, true), 'the old address stays gone');
	pg_assert_same(200, pg_ap_object_status($first . '/2', $back, true), 'the new one answers');
	pg_assert_same(404, pg_ap_object_status($first, array(), true), 'published, never sent');

	$gone = pg_ap_tombstone($first, 20);
	pg_assert_same($first, $gone['id']);
	pg_assert_same('Tombstone', $gone['type']);
	pg_assert_same(pg_ap_time(20), $gone['deleted']);
	pg_assert_true(!isset($gone['name']) && !isset($gone['content']), 'nothing of the article');
}

function test_ap_put_back_the_router_hands_over_the_object_addresses()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/router.php');
	pg_assert_same(1, preg_match("/preg_match\('(#\^\(\?:\\\\\.well-known\/\(webfinger[^']+)', \\\$item_name_lowercase/", $source, $match), 'the router\'s pattern');
	$pattern = $match[1];

	foreach (array('@news/r/42' => 'r/42', '@news/p/7' => 'p/7', '@news/r/42/2' => 'r/42/2') as $path => $object) {
		pg_assert_same(1, preg_match($pattern, $path, $hit), $path);
		pg_assert_same('news', $hit[2]);
		pg_assert_same($object, $hit[4]);
	}

	pg_assert_same(1, preg_match($pattern, '@news/followers', $hit));
	pg_assert_same('followers', $hit[3]);
	pg_assert_same(1, preg_match($pattern, '@news'));

	foreach (array('@news/r/0', '@news/r/42/1', '@news/r/42/', '@news/c/4', '@news/r/42/2/2', 'news/r/42') as $path) {
		pg_assert_same(0, preg_match($pattern, $path), $path);
	}
}
