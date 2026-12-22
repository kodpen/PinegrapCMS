<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site upkeep sources and the comments and redirects areas of
 * the assistant box (includes/workspace/assist_upkeep.php): the two kinds,
 * each source's filters and their SQL, the redirect's target check, the
 * comment kind's rights, a reply's write and undo, the card's words and the
 * SEO problems a page is listed for.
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
require_once(__DIR__ . '/helpers/source_reader.php');

function test_workspace_flow_assist_upkeep_kinds()
{
	$types = ws_assist_up_types();

	pg_assert_same(array('comment', 'redirect'), array_keys($types));
	pg_assert_same('', $types['comment']['tag'], 'no tag: the gate reads it as its source lists it');
	pg_assert_same(array('update', 'delete'), $types['comment']['actions']);
	pg_assert_same(array('published', 'reply'), array_keys($types['comment']['fields']));
	pg_assert_same('__reply', $types['comment']['fields']['reply'][3]);
	pg_assert_same(array('page'), array_keys($types['redirect']['fields']));
	pg_assert_same('int', $types['redirect']['fields']['page'][0], 'a page of the site by its id, never an address');
	pg_assert_same('comments', ws_assist_area_of('comment', 'update'));
	pg_assert_same('redirects', ws_assist_area_of('redirect', 'update'));
	pg_assert_same(2, ws_change_tier('comment', 'update', array('reply'), $types), 'a reply can be undone');
	pg_assert_same(2, ws_change_tier('redirect', 'update', array('page'), $types));
}

function test_workspace_flow_assist_upkeep_undo_reverse()
{
	$row = array('record_type' => 'redirect', 'action' => 'update', 'record_id' => 7,
		'fields' => json_encode(array(array('name' => 'page', 'from' => 0, 'to' => 12))));
	$back = ws_agent_undo_reverse($row, ws_assist_up_types());

	pg_assert_same('update', $back['action']);
	pg_assert_same(0, $back['fields'][0]['to'], 'undo takes the redirect away');
	pg_assert_same(12, $back['fields'][0]['from']);
}

function test_workspace_flow_assist_upkeep_reply_step()
{
	pg_assert_same('insert', ws_assist_up_reply_step('Thank you!', '', ''), 'a first reply');
	pg_assert_same('none', ws_assist_up_reply_step('Thank you!', 'Thank you!', ''), 'already there');
	pg_assert_same('remove', ws_assist_up_reply_step('', 'Thank you!', ''), 'undo of a first reply');
	pg_assert_same('remove', ws_assist_up_reply_step('Older words', 'Thank you!', 'Older words'), 'undo over an older reply');
	pg_assert_same('insert', ws_assist_up_reply_step('New words', 'Thank you!', 'Older words'));
	pg_assert_same('none', ws_assist_up_reply_step('  ', '', ''), 'nothing to write');
}

function test_workspace_flow_assist_upkeep_rights()
{
	pg_assert_same(true, ws_assist_up_allowed_decision('comment', 3, true), 'a user who edits the page\'s folder');
	pg_assert_same(false, ws_assist_up_allowed_decision('comment', 3, false), 'a user who does not');
	pg_assert_same(true, ws_assist_up_allowed_decision('comment', 3, null), 'the kind as a whole');
	pg_assert_same(true, ws_assist_up_allowed_decision('redirect', 2, null), 'a manager makes redirects');
	pg_assert_same(false, ws_assist_up_allowed_decision('redirect', 3, null), 'a user does not');
	pg_assert_same(null, ws_assist_up_allowed_decision('page', 0, null), 'another kind is not decided here');
}

function test_workspace_flow_assist_upkeep_target()
{
	$page = array('page_id' => 12, 'page_folder' => 4);

	pg_assert_same('', ws_assist_up_target_refusal(12, $page, array(9)), 'a page of the site');
	pg_assert_same('', ws_assist_up_target_refusal(0, null, array()), 'undo takes it away');
	pg_assert_true(ws_assist_up_target_refusal(13, null, array()) !== '', 'no such page');
	pg_assert_true(ws_assist_up_target_refusal(12, $page, array(4)) !== '', 'a page in the Recycle Bin');

	$value = ws_change_value(ws_assist_up_types()['redirect']['fields']['page'], 'https://example.com/');
	pg_assert_true(!is_int($value) || ($value === 0), 'an outside address is no page id');
}

function test_workspace_flow_assist_upkeep_filters()
{
	$ready = array('replies' => true, 'questions' => true, 'reviews' => true);
	$sql = ws_assist_up_filter_sql('unanswered', 'comments.id', $ready);

	pg_assert_contains('replies.parent_id = comments.id', $sql);
	pg_assert_contains("answers.answer_of = comments.id AND answers.kind = 'answer'", $sql);
	pg_assert_contains("COALESCE(comments.seller_reply, '') = ''", $sql);
	pg_assert_same('1 = 1', ws_assist_up_filter_sql('unanswered', 'comments.id', array()), 'a site before replies');
	pg_assert_contains("comments.published = '0'", ws_assist_up_filter_sql('awaiting', 'comments.id', $ready));
	pg_assert_same("not_found_log.hit_count >= '37'", ws_assist_up_filter_sql('asked', 'not_found_log.id', $ready, 37));

	$kept = ws_assist_filters_normalize(array(array('kind' => 'asked', 'times' => '0'), array('kind' => 'unanswered'), array('kind' => 'awaiting', 'days' => 4)));
	pg_assert_same(array('kind' => 'asked', 'days' => 0, 'times' => 1), $kept[0], 'at least once');
	pg_assert_same(array('kind' => 'unanswered', 'days' => 0), $kept[1]);
	pg_assert_same(array('kind' => 'awaiting', 'days' => 0), $kept[2]);
	pg_assert_same(WS_ASSIST_UP_TIMES_DEFAULT, ws_assist_up_times('many'));
	pg_assert_same('Asked for at least 37 times', ws_assist_filter_label(array('kind' => 'asked', 'times' => 37)));

	$filters = ws_assist_filters();
	$comments = array('upkeep_filters' => array('unanswered', 'awaiting'), 'type' => 'comment');
	$log = array('upkeep_filters' => array('asked'), 'type' => 'redirect');

	pg_assert_true($filters['unanswered']['fits']($comments) && $filters['awaiting']['fits']($comments), 'the comments\' filters');
	pg_assert_true(!$filters['asked']['fits']($comments) && $filters['asked']['fits']($log), 'the log\'s filter');
	pg_assert_true(!$filters['unanswered']['fits'](array('type' => 'page')), 'pages take none of them');
}

function test_workspace_flow_assist_upkeep_seo()
{
	pg_assert_same(array('title long (78 characters)'), ws_assist_up_seo_problems(4, str_repeat('a', 78), 'Fine'));
	pg_assert_same(array('title missing', 'description missing'), ws_assist_up_seo_problems(1 | 32, '', ''));
	pg_assert_same(array(), ws_assist_up_seo_problems(2 | 64, 'Short', 'Short'), 'a short one is not listed');
	pg_assert_same(165, WS_ASSIST_UP_SEO_FLAGS);
}

function test_workspace_flow_assist_upkeep_card_words()
{
	$reply = array(array('name' => 'reply', 'from' => '', 'to' => 'Thank you!'));
	$hide = array(array('name' => 'published', 'from' => true, 'to' => false));

	pg_assert_same('Comment · reply draft · Ceramic mug', ws_assist_up_type_label('comment', $reply, 'pending', array('thread' => 'Ceramic mug')));
	pg_assert_same('Comment · reply · Ceramic mug', ws_assist_up_type_label('comment', $reply, 'applied', array('thread' => 'Ceramic mug')));
	pg_assert_same('Comment · hide', ws_assist_up_type_label('comment', $hide, 'pending', array()));
	pg_assert_same('Redirection → /campaigns · asked for 37 times', ws_assist_up_type_label('redirect', array(), 'pending', array('to' => '/campaigns', 'hits' => 37)));

	$seo = array(array('name' => 'title', 'from' => str_repeat('a', 78), 'to' => str_repeat('b', 56)));
	pg_assert_same('SEO · title 78 → 56 characters', ws_assist_up_type_label('page', $seo, 'pending', array()));
	pg_assert_same('', ws_assist_up_type_label('page', array(array('name' => 'search', 'from' => true, 'to' => false)), 'pending', array()), 'another page change keeps its label');
	pg_assert_same('"' . str_repeat('x', 59) . '…"', ws_assist_up_comment_title(str_repeat('x', 80)));
	pg_assert_same('"Buy followers"', ws_assist_up_comment_title("Buy <b>followers</b>\n"), 'markup and lines dropped');
}

function test_workspace_flow_assist_upkeep_title_keeps_less_than()
{
	pg_assert_same('"I <3 this mug"', ws_assist_up_comment_title('I <3 this mug'), 'a comment is plain text: "<3" is no tag');
	pg_assert_same('"Under <50 and >20 euros"', ws_assist_up_comment_title('Under <50 and >20 euros'));
	pg_assert_same('"Buy followers now"', ws_assist_up_comment_title('Buy <a href="x">followers</a> now'));
}

function test_workspace_flow_assist_upkeep_folders_sql()
{
	pg_assert_same('0 = 1', ws_assist_up_folders_sql('page.page_folder', array()), 'no folder: no row, and a valid condition');
	pg_assert_same("page.page_folder IN ('3', '7')", ws_assist_up_folders_sql('page.page_folder', array('3', 7)));
}

function test_workspace_flow_assist_upkeep_redirect_step()
{
	pg_assert_same('insert', ws_assist_up_redirect_step(12, 0), 'a new redirect');
	pg_assert_same('update', ws_assist_up_redirect_step(15, 7), 'another page moves the link it has, never a second link');
	pg_assert_same('delete', ws_assist_up_redirect_step(0, 7), 'undo takes the link away');
	pg_assert_same('none', ws_assist_up_redirect_step(0, 0));
}

function test_workspace_flow_assist_upkeep_publish_mails()
{
	$record = array('item_type' => 'form', 'item_id' => 0, 'created_user_id' => 4, '__watcher_page' => 9, '__submitter_page' => 0);

	pg_assert_same(array('watchers' => true, 'submitter' => false), ws_assist_up_publish_mails($record, 0), 'the page\'s watchers are mailed');
	pg_assert_same(false, ws_assist_up_publish_mails(array('__watcher_page' => 0) + $record, 0)['watchers'], 'a page without watcher mail');
}

function test_workspace_flow_assist_upkeep_reply_effects()
{
	$question = array('kind' => 'question', 'item_type' => 'product', 'item_id' => 3, '__watcher_page' => 9, '__submitter_page' => 0);

	pg_assert_same(array('asker_mail'), ws_assist_up_reply_effects($question, 'added', 4, 0), 'a first answer mails the asker, as the Answer box does');
	pg_assert_same(array(), ws_assist_up_reply_effects($question, 'changed', 4, 0), 'the asker hears of an answer once');
	pg_assert_same(array(), ws_assist_up_reply_effects($question, 'removed', 4, 0));

	$comment = array('kind' => 'comment', 'item_type' => 'submitted_form', 'item_id' => 12, 'created_user_id' => 7, '__watcher_page' => 9, '__submitter_page' => 5);

	pg_assert_same(array('cancel_scheduled', 'submitter', 'watchers', 'fediverse'), ws_assist_up_reply_effects($comment, 'insert', 4, 8),
		'a published reply is a new comment: what add_comment.php sets off');
	pg_assert_same(array('cancel_scheduled', 'watchers', 'fediverse'), ws_assist_up_reply_effects($comment, 'insert', 8, 8), 'the submitter is not mailed about their own reply');
	pg_assert_same(array('cancel_scheduled', 'fediverse'), ws_assist_up_reply_effects(array('__watcher_page' => 0, '__submitter_page' => 0) + $comment, 'insert', 4, 8));
	pg_assert_same(array(), ws_assist_up_reply_effects($comment, 'remove', 4, 8), 'an undo mails nobody');
	pg_assert_same(array(), ws_assist_up_reply_effects($comment, 'none', 4, 8));
}

// A page that went to the Recycle Bin after the change was proposed: the card
// and the drawer give the address it had, never the parked one.
function test_workspace_flow_assist_upkeep_binned_page_own_name()
{
	$sources = '';

	foreach (array('ws_assist_up_thread_name', 'ws_assist_up_page_name', 'ws_assist_up_type_label', 'ws_assist_up_change_label', 'ws_assist_up_diff_tabs') as $function) {
		$sources .= function_exists($function) ? pg_test_function_source($function) . "\n" : '';
	}

	$file = (string) @tempnam(sys_get_temp_dir(), 'pgupbin');
	$script = "<?php\ndefine('PG_FUNCTIONS_DIR', " . var_export(PG_FUNCTIONS_DIR, true) . ");\n"
		. "require_once(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_names.php');\n"
		. <<<'PHP'
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_row_own_name($name, $id) { $own = pg_recycle_parked_original($name, $id); return ($own !== '') ? $own : (string) $name; }
function ws_assist_up_load() {}
function ws_assist_diff_words($from, $to) { return $to; }
function db_item($sql) { return array('page_id' => 12, 'item_type' => '', 'item_id' => 0); }
function db_value($sql)
{
	if (strpos($sql, 'FROM page ') === false) {
		return 37;
	}

	return (strpos($sql, "'12'") !== false) ? 'pgbin_12_about' : 'team';
}

PHP
		. $sources
		. <<<'PHP'
$redirect = function ($page) { return array(array('name' => 'page', 'from' => 0, 'to' => $page)); };
$row = array('record_id' => 7, 'assist_job_id' => 3, 'status' => 'pending', 'action' => 'update');

echo json_encode(array(
	'thread'  => ws_assist_up_change_label($row + array('record_type' => 'comment', 'fields' => '[]')),
	'card'    => ws_assist_up_change_label($row + array('record_type' => 'redirect', 'fields' => json_encode($redirect(12)))),
	'live'    => ws_assist_up_change_label($row + array('record_type' => 'redirect', 'fields' => json_encode($redirect(13)))),
	'drawer'  => ws_assist_up_diff_tabs('redirect', $redirect(12), array('path' => 'old'))[0]['diff'],
	'removed' => ws_assist_up_diff_tabs('redirect', $redirect(0), array('path' => 'old'))[0]['diff'],
));
PHP;

	file_put_contents($file, $script);
	$answer = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1'), true);
	@unlink($file);

	pg_assert_true(is_array($answer), 'the functions ran');
	pg_assert_same('Comment · about', $answer['thread'], 'a comment\'s page');
	pg_assert_contains(' → /about · ', $answer['card'], 'the redirect\'s card');
	pg_assert_contains(' → /team · ', $answer['live'], 'a page of the site');
	pg_assert_same('/old → /about', $answer['drawer'], 'the drawer');
	pg_assert_same('/old → ', $answer['removed'], 'no target');
}
