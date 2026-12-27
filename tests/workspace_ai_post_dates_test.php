<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which posts of a form are its newest
 * (includes/workspace/ai_post_dates.php): the order of the site's own list,
 * the live posts apart from the scheduled and the draft ones, and the words
 * that go with them. The queries run on an SQLite database.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_draft_reads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_post_dates.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_ai_post_dates_fields()
{
	return array(
		array('name' => 'title', 'type' => 'text box'),
		array('name' => 'publish_date', 'type' => 'date'),
		array('name' => 'event_date', 'type' => 'date and time'),
		array('name' => 'state', 'type' => 'pick list', 'role' => 'status', 'options' => array(array('value' => 'Published', 'publishes' => true), array('value' => 'Draft', 'publishes' => false))),
	);
}

// "date at most today", as api_form_visible_clause() gives it.
function workspace_ai_post_dates_clause()
{
	return array('join' => '', 'where' => " AND (IFNULL((SELECT form_data.data FROM form_data WHERE form_data.form_id = forms.id AND form_data.form_field_id = '2' LIMIT 1), '') <= '2026-12-27')");
}

/**
 * The posts of form 12, each id => array(date, complete, sent), read by
 * ws_ai_posts_read() copied under the prefix wpdt_.
 */
function workspace_ai_post_dates_read($posts, $orders, $count, $kind = 'blog', $function = 'ws_ai_posts_read')
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE forms (id INTEGER, page_id INTEGER, complete INTEGER, reference_code TEXT, submitted_timestamp INTEGER); CREATE TABLE form_data (form_id INTEGER, form_field_id INTEGER, data TEXT)');

	foreach ($posts as $id => $post) {
		$db->exec('INSERT INTO forms VALUES (' . $id . ', 12, ' . $post[1] . ", 'R" . $id . "', " . $post[2] . ')');
		$db->exec('INSERT INTO form_data VALUES (' . $id . ", 2, '" . $post[0] . "')");
	}

	$GLOBALS['wpdt'] = array('db' => $db, 'posts' => $posts, 'lists' => array($orders), 'read' => array());

	if (!function_exists('wpdt_ws_ai_posts_read')) {
		$answers = array(
			'db_items'                => 'return $GLOBALS["wpdt"]["db"]->query(func_get_arg(0))->fetchAll(PDO::FETCH_ASSOC);',
			'db_value'                => 'return 2;',
			'e'                       => 'return func_get_arg(0);',
			'ws_ai_pd_lists'          => 'return $GLOBALS["wpdt"]["lists"];',
			'api_form_visible_clause' => 'return workspace_ai_post_dates_clause();',
			'ws_ai_posts_route_run'   => 'return workspace_ai_post_dates_route(func_get_arg(0), func_get_arg(1), func_get_arg(2));',
			'ws_ai_draft_reads_form_open' => 'return true;',
		);
		$copied = array('ws_ai_posts_read', 'ws_ai_pd_read', 'ws_ai_draft_reads_posts');
		$code = '';

		foreach ($answers as $name => $body) {
			$code .= 'function wpdt_' . $name . '() { ' . $body . " }\n";
		}

		foreach ($copied as $name) {
			$code .= pg_test_function_source($name) . "\n";
		}

		eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge($copied, array_keys($answers))) . ')\(/', 'wpdt_$1(', $code));
	}

	$home = array('home' => 12, 'kind' => $kind, '__fields' => workspace_ai_post_dates_fields());

	return ($function === 'ws_ai_posts_read')
		? wpdt_ws_ai_posts_read(array('owner' => array()), $home, $count)
		: wpdt_ws_ai_draft_reads_posts(array('id' => 5), array('owner' => array()), $home, $count);
}

// The form routes as they answer: a list walks by the record's id.
function workspace_ai_post_dates_route($route, $path, $query)
{
	$present = function ($id) {
		$post = $GLOBALS['wpdt']['posts'][$id];

		return array('id' => $id, 'visible' => $post[1] && ($post[0] <= '2026-12-27'), 'submitted_at' => gmdate('c', $post[2]), 'values' => array(
			array('name' => 'title', 'value' => 'Post ' . $id),
			array('name' => 'publish_date', 'value' => $post[0]),
			array('name' => 'state', 'value' => $post[3] ?? 'Published'),
		));
	};

	if ($route === 'forms.submission_get') {
		$GLOBALS['wpdt']['read'][] = $path['submission_id'];

		return array('status' => 200, 'body' => $present($path['submission_id']));
	}

	$ids = array_filter(array_keys($GLOBALS['wpdt']['posts']), function ($id) use ($query) {
		return (bool) $GLOBALS['wpdt']['posts'][$id][1] === ($query['complete'] === 'true');
	});
	rsort($ids);

	return array('status' => 200, 'body' => array('data' => array_map($present, array_slice($ids, 0, (int) $query['limit']))));
}

function workspace_ai_post_dates_sqlite()
{
	return class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true);
}

// "Delete my last blog post": the posts' ids run against their dates.
function test_workspace_ai_post_dates_ids_against_dates()
{
	if (!workspace_ai_post_dates_sqlite()) {
		return;
	}

	$posts = array(1 => array('2026-12-20', 1, 100), 2 => array('2026-12-16', 1, 200), 3 => array('2026-12-12', 1, 300), 4 => array('2026-12-08', 1, 400));
	$order = array(array('publish_date', true));
	$read = workspace_ai_post_dates_read($posts, $order, 2);

	pg_assert_same(array(1, 2), array_column($read['posts'], 'id'), 'by the date, before the first are taken');
	pg_assert_same(array('2026-12-20', '2026-12-16'), array_column($read['posts'], 'date'), 'each says its date');
	pg_assert_same('publish_date', $read['by'], 'and the field it is');
	pg_assert_same(array(1, 2), $GLOBALS['wpdt']['read'], 'only the ones taken are read whole');

	$read = workspace_ai_post_dates_read($posts, array(array('title', false)), 4);
	pg_assert_same(array(4, 3, 2, 1), array_column($read['posts'], 'id'), 'no date to order by: when each was sent');
	pg_assert_same('', $read['by']);
}

// A scheduled post is never the last one, however many wait; a post without
// a date stands last, and equal dates fall to the moment sent, then the id.
function test_workspace_ai_post_dates_scheduled_and_ties()
{
	if (!workspace_ai_post_dates_sqlite()) {
		return;
	}

	$posts = array(1 => array('2026-12-20', 1, 100), 2 => array('', 1, 900), 3 => array('2026-12-20', 1, 300), 4 => array('2026-12-20', 1, 300), 5 => array('2026-12-25', 0, 500));

	for ($id = 10; $id < 50; $id++) {
		$posts[$id] = array('2099-01-' . str_pad((string) ($id - 9 > 28 ? 28 : $id - 9), 2, '0', STR_PAD_LEFT), 1, $id);
	}

	$order = array(array('publish_date', true));
	$read = workspace_ai_post_dates_read($posts, $order, 5);
	pg_assert_same(array(4, 3, 1, 2), array_column($read['posts'], 'id'), 'the live ones alone');
	pg_assert_false(isset($read['posts'][3]['date']), 'a post without the date says none');

	$beside = workspace_ai_post_dates_read($posts, $order, 4, 'blog', 'ws_ai_draft_reads_posts');
	pg_assert_same(array('Draft', 'Scheduled', 'Scheduled', 'Scheduled'), array_column($beside, 'mark'), 'the draft and the scheduled ones, each marked');
}

// Which date a form's lists go by.
function test_workspace_ai_post_dates_pick()
{
	$fields = workspace_ai_post_dates_fields();
	$own = array(array('submitted_date_and_time', true), array('', true));
	$main = array(array('Publish_Date', true), array('submitted_date_and_time', true));
	$read = array(array('recent_views', true), array('publish_date', true));

	pg_assert_same('publish_date', ws_ai_pd_pick(array($main), $fields), 'the field its list is ordered by, in any case');
	pg_assert_same('publish_date', ws_ai_pd_pick(array($own, $own, $main), $fields), 'a chosen date wins over the order a list has anyway');
	pg_assert_same('', ws_ai_pd_pick(array($own, $read, $read), $fields), 'a tie breaker does not');
	pg_assert_same('publish_date', ws_ai_pd_pick(array($read), $fields), 'alone it does');
	pg_assert_same('', ws_ai_pd_pick(array(array(array('event_date', false), array('publish_date', true))), $fields), 'coming events run up: no newest one');
	pg_assert_same('event_date', ws_ai_pd_pick(array($main, array(array('event_date', true)), array(array('event_date', true))), $fields), 'the more used one');
	pg_assert_same('', ws_ai_pd_pick(array(array(array('title', true))), $fields), 'a text is no date');
	pg_assert_same('', ws_ai_pd_pick(array(), $fields), 'no list');
}

// What a sent record that is not on the site is, and the room both lists have.
function test_workspace_ai_post_dates_marks()
{
	$fields = workspace_ai_post_dates_fields();
	$now = strtotime('2026-12-27');
	$mark = function ($date, $state) use ($fields, $now) {
		return ws_ai_draft_reads_sent_mark(array(array('name' => 'publish_date', 'value' => $date), array('name' => 'state', 'value' => $state)), $fields, $now);
	};

	pg_assert_same('Scheduled', $mark('2027-02-01', 'Published'));
	pg_assert_same('Draft', $mark('2027-02-01', 'Draft'), 'its Status keeps it off the site past that date');
	pg_assert_same('Draft', $mark('2026-12-01', 'Published'));

	$rows = function ($from, $many) { return $many ? range($from, $from + $many - 1) : array(); };
	pg_assert_same(array(1, 2, 3, 11, 12), ws_ai_draft_reads_shared($rows(1, 9), $rows(11, 9), 5));
	pg_assert_same(array(1, 2, 3, 4, 11), ws_ai_draft_reads_shared($rows(1, 9), $rows(11, 1), 5));
	pg_assert_same(array(1, 11, 12, 13, 14), ws_ai_draft_reads_shared($rows(1, 1), $rows(11, 9), 5));
	pg_assert_same(array(11), ws_ai_draft_reads_shared(array(), $rows(11, 1), 5));
}

// The answer's words, and no query where no page shows the form.
function test_workspace_ai_post_dates_told()
{
	pg_assert_contains('its field publish_date', ws_ai_pd_told('blog', 'publish_date'));
	pg_assert_contains('when the post was sent', ws_ai_pd_told('blog', ''));
	pg_assert_contains('never the last post', ws_ai_pd_told('form', ''));
	pg_assert_contains('no date of publishing', ws_ai_pd_told('page', ''));
	pg_assert_same('', ws_ai_pd_sql(12, 2, null, true, 5));
	pg_assert_false(strpos(ws_ai_pd_sql(12, 2, null, false, 5), 'NOT IN'), 'with none shown every sent one is off the site');
	pg_assert_contains("'mark' => 'Live'", pg_test_function_source('ws_ai_posts_tool_run'), 'a live post says so');
}
