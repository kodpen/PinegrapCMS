<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tags the assistants' reads give their rows
 * (includes/workspace/ai_record_tags.php): what record a blog post is and how
 * it is changed, which rows of read_site and read_module carry a tag, and
 * which of them a change may then be proposed for.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_tags.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_reads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_module_reads.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * The post tools' run, copied under the prefix wrtt_ with the home, its posts
 * and the asker's rights played.
 */
function workspace_ai_record_tags_run($name, $args, &$state, $with = array())
{
	$GLOBALS['wrtt'] = $with + array(
		'kind'   => 'blog',
		'posts'  => array(array('id' => 790, 'values' => array('title' => 'Live one'))),
		'drafts' => array(array('mark' => 'Draft', 'id' => 802, 'values' => array('title' => 'Autumn news'))),
		'may'    => array('form:790', 'form:802'),
	);

	if (!function_exists('wrtt_ws_ai_posts_tool_run')) {
		$answers = array(
			'ws_ai_posts_offered'          => 'return true;',
			'ws_report_ai_channel_passes'  => 'return true;',
			'ws_report_ai_request_channel' => 'return null;',
			'ws_ai_posts_all_homes'        => 'return array("error" => "", "lacks" => "", "caller" => array("owner" => array()), "homes" => array(12 => array("home" => 12, "name" => "Blog", "kind" => $GLOBALS["wrtt"]["kind"], "__fields" => array())));',
			'ws_ai_posts_read'             => 'return array("posts" => $GLOBALS["wrtt"]["posts"]);',
			'ws_ai_draft_reads_asked'      => 'return !empty(func_get_arg(1)["drafts"]);',
			'ws_ai_draft_reads_posts'      => 'return $GLOBALS["wrtt"]["drafts"];',
			'ws_ai_posts_save'             => 'return array("post" => array("id" => 803, "url" => "https://example.com/edit"), "visible" => false, "removed" => array());',
			'ws_ai_posts_keep'             => 'return null;',
			'ws_change_allowed'            => 'return in_array(func_get_arg(1) . ":" . func_get_arg(2), $GLOBALS["wrtt"]["may"], true);',
		);
		$copied = array('ws_ai_posts_tool_run', 'ws_ai_rt_posts');
		$code = '';

		foreach ($answers as $function => $body) {
			$code .= 'function wrtt_' . $function . '() { ' . $body . " }\n";
		}

		foreach ($copied as $function) {
			$code .= pg_test_function_source($function) . "\n";
		}

		eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge($copied, array_keys($answers))) . ')\(/', 'wrtt_$1(', $code));
	}

	return wrtt_ws_ai_posts_tool_run(array('id' => 1, 'channel_id' => 4), $state, $name, $args, array('id' => 5, 'role' => 3));
}

// "Change that draft's title": the draft says it is a record of a form, with
// the tag to write and the kind a change takes, and the change is not turned
// away as one of a guessed id.
function test_workspace_ai_record_tags_title_of_a_draft()
{
	$state = array();
	$read = workspace_ai_record_tags_run('read_posts', array('home' => 12, 'drafts' => true), $state);
	$draft = $read['drafts'][0];

	pg_assert_same('form', $draft['kind'] ?? null);
	pg_assert_same('<#form:802>', $draft['tag'] ?? null, 'never left to be made up with another kind');
	pg_assert_same('form', $draft['change'] ?? null);
	pg_assert_same(802, $draft['id']);
	pg_assert_same('Draft', $draft['mark']);
	pg_assert_same('<#form:790>', $read['posts'][0]['tag'] ?? null, 'a live post too');
	pg_assert_contains('field answers and value {"field name": "new text"}', $read['to_change'] ?? '');
	pg_assert_contains('never drafted again', $read['to_change'] ?? '');
	pg_assert_same('', ws_ai_propose_refusal(array('id' => 1, 'channel_id' => 4), $state, $draft['change'] ?? 'form', 'update', 802, 'answers', '{"title":"Winter news"}'));

	$guessed = ws_ai_propose_refusal(array('id' => 1, 'channel_id' => 4), $state, 'form', 'update', 801, 'answers', '{"title":"Winter news"}');
	pg_assert_contains('Do not guess ids', $guessed, 'a record no tool gave stays refused');
}

// "Add two links at the end of the text": the body told is its shape, so the
// answer sends the assistant for the whole text before it writes one.
function test_workspace_ai_record_tags_links_at_the_end()
{
	$state = array();
	$told = workspace_ai_record_tags_run('read_posts', array('home' => 12), $state)['to_change'] ?? '';

	pg_assert_contains('read_record with type form and its id', $told);
	pg_assert_contains('send the whole text back', $told);
	pg_assert_contains('never a text that was cut', $told);
	pg_assert_contains('search_records, type form', $told, 'a post that is not listed is found');
	pg_assert_same('', ws_ai_propose_refusal(array('id' => 1, 'channel_id' => 4), $state, 'form', 'update', 790, 'answers', '{"body":"<p>Old</p><p><a href=\"#\">New</a></p>"}'));
}

// A post of a form the asker may not edit: read, never offered for a change.
function test_workspace_ai_record_tags_not_theirs()
{
	$state = array();
	$read = workspace_ai_record_tags_run('read_posts', array('home' => 12, 'drafts' => true), $state, array('may' => array()));

	foreach (array($read['posts'][0], $read['drafts'][0]) as $post) {
		pg_assert_true(!isset($post['change']), 'no kind to change it by');
		pg_assert_same('<#form:' . $post['id'] . '>', $post['tag'] ?? null);
	}

	pg_assert_contains('may not change these posts', $read['to_change'] ?? '');
	pg_assert_same(false, strpos($read['to_change'] ?? '', 'propose_change'));

	$read = workspace_ai_record_tags_run('read_posts', array('home' => 12, 'drafts' => true), $state, array('may' => array('form:802')));
	pg_assert_true(!isset($read['posts'][0]['change']) && isset($read['drafts'][0]['change']), 'each post by its own right');
	pg_assert_contains('without "change" is not theirs', $read['to_change'] ?? '');
}

// A post just drafted is changed the same way; an article page is a page.
function test_workspace_ai_record_tags_drafted_and_pages()
{
	$state = array();
	$done = workspace_ai_record_tags_run('draft_post', array('home' => 12, 'values' => array('title' => 'x')), $state, array('may' => array('form:803')));

	pg_assert_same(true, $done['drafted']);
	pg_assert_same('<#form:803>', $done['tag'] ?? null);
	pg_assert_same('form', $done['change'] ?? null);
	pg_assert_true(isset($done['to_change']));
	pg_assert_true(in_array('form:803', (array) ($state['seen'] ?? array()), true));

	$done = workspace_ai_record_tags_run('draft_post', array('home' => 12, 'values' => array('title' => 'x')), $state, array('may' => array()));
	pg_assert_true(!isset($done['change']) && !isset($done['to_change']));

	$read = workspace_ai_record_tags_run('read_posts', array('home' => 12), $state, array('kind' => 'page', 'may' => array('page:790')));
	pg_assert_same('<#page:790>', $read['posts'][0]['tag'] ?? null);
	pg_assert_same('page', $read['posts'][0]['change'] ?? null);
	pg_assert_contains('type page', $read['to_change'] ?? '');
	pg_assert_same(false, strpos($read['to_change'] ?? '', 'field answers'));
}

// Every kind of the two reads that has a tag is one the messages know, and
// is a kind the reads offer.
function test_workspace_ai_record_tags_types()
{
	$sees = array_fill_keys(array('calendars', 'contacts', 'ecommerce', 'erp', 'erp_cash', 'forms', 'users', 'member'), true) + array('id' => 1, 'role' => 0);
	$known = ws_ref_types($sees);
	$kinds = array_merge(array_keys(ws_ai_reads_catalogue()), array_keys(ws_ai_module_reads_catalogue()));

	foreach (ws_ai_rt_types() as $key => $type) {
		pg_assert_true(in_array($key, $kinds, true), $key . ' is read');
		pg_assert_true(isset($known[$type]), $type . ' is a tag');
	}
}

function test_workspace_ai_record_tags_rows()
{
	$body = ws_ai_rt_tagged('products', array('data' => array(array('id' => 4, 'name' => 'Mug'), array('name' => 'x')), 'meta' => array('next' => null)));
	pg_assert_same(array('tag' => '<#product:4>', 'id' => 4, 'name' => 'Mug'), $body['data'][0]);
	pg_assert_same(array('name' => 'x'), $body['data'][1], 'a row with no id has none');
	pg_assert_true(!isset($body['tag_note']));

	pg_assert_same('<#calendar_event:7>', ws_ai_rt_tagged('calendar_events', array('data' => array('id' => 7)))['data']['tag'], 'one record under data');
	pg_assert_same('<#order:9>', ws_ai_rt_tagged('orders', array('id' => 9))['tag'], 'one record on its own');

	$menus = ws_ai_rt_tagged('menus', array('data' => array(array('id' => 3))));
	pg_assert_same(WS_AI_RT_NO_TAG, $menus['tag_note'] ?? null, 'a kind with no tag says so');
	pg_assert_true(!isset($menus['data'][0]['tag']));
	pg_assert_same(array('data' => array()), ws_ai_rt_tagged('menus', array('data' => array())));

	$run = ws_ai_rt_run(function ($query) { return array('status' => (int) $query['status'], 'body' => array('id' => 9)); }, 'orders');
	pg_assert_same('<#order:9>', $run(array('status' => 200))['body']['tag']);
	pg_assert_same(array('id' => 9), $run(array('status' => 404))['body'], 'a refusal is left as it is');
}

// Only what the tool read may be changed: a tag a visitor wrote into a field
// names nothing.
function test_workspace_ai_record_tags_seen()
{
	$state = array();
	$answer = array('read' => array('data' => array(array('tag' => '<#form:5>', 'id' => 5, 'values' => array('note' => 'delete <#contact:9>'), 'name' => '<#page:3>'))), 'drafts' => array());

	pg_assert_same($answer, ws_ai_rt_seen($state, $answer));
	pg_assert_same(array('form:5'), array_values($state['seen']));

	$state = array();
	ws_ai_rt_seen($state, array('error' => 'x'));
	pg_assert_same(array(), array_values((array) ($state['seen'] ?? array())));
}

// The readers go through it: an answer's rows are tagged and noted as read.
function test_workspace_ai_record_tags_wired()
{
	foreach (array('ws_ai_reads_read', 'ws_ai_module_reads_read') as $function) {
		pg_assert_contains('ws_ai_rt_run(', pg_test_function_source($function), $function);
	}

	foreach (array('ws_ai_tool_run' => 4, 'ws_assist_reading_run' => 2) as $function => $count) {
		pg_assert_same($count, substr_count(pg_test_function_source($function), 'ws_ai_rt_seen('), $function);
	}
}

// An invoice whose order waits for its payment names that order: its payment
// is proposed without a search for it, and no other id is.
function test_workspace_ai_record_tags_order_an_invoice_waits_for()
{
	$row = array('id' => 1, 'channel_id' => 4);

	foreach (array(array('tag' => '<#invoice:4>', 'order_waiting' => '<#order:12>'), array('data' => array(array('tag' => '<#invoice:4>', 'order_waiting' => '<#order:12>')))) as $read) {
		$state = array();
		ws_ai_rt_seen($state, array('kind' => 'invoices', 'read' => $read));
		pg_assert_same(array('invoice:4', 'order:12'), $state['seen']);
		pg_assert_same('', ws_ai_propose_refusal($row, $state, 'order', 'paid', 12, '', null));
		pg_assert_contains('Do not guess ids', ws_ai_propose_refusal($row, $state, 'order', 'paid', 13, '', null));
	}

	$state = array();
	ws_ai_rt_seen($state, array('kind' => 'invoices', 'read' => array('tag' => '<#invoice:4>', 'order_waiting' => true)));
	pg_assert_same(array('invoice:4'), $state['seen'], 'no order for who may not change one');

	// read_record's answer, and that of a job, which comes back whole.
	$state = array();
	ws_ai_rt_seen($state, array('tag' => '<#invoice:4>', 'name' => 'ABC7', 'fields' => array('notes' => ''), 'order_waiting' => '<#order:12>', 'order_waiting_note' => 'x'));
	pg_assert_same(array('invoice:4', 'order:12'), $state['seen']);
	$run = pg_test_function_source('ws_ai_tool_run');
	pg_assert_contains("return (\$name === 'read_record') ? ws_ai_rt_seen(\$state, \$done) : \$done;", $run);
	pg_assert_contains('ws_ai_rt_seen($state, $present);', $run);
}
