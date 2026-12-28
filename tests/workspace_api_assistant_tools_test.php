<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the routes that give an application Pinegrap AI's own tools
 * (includes/workspace/api_assistant_tools.php): which kinds of record a
 * search answers for the permissions held, what of a closed channel it
 * leaves out, and that an application changes, deletes and pins only the
 * messages and task notes it wrote itself.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/auth.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/devices.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');

/**
 * Runs $call as a caller of the API and gives what it returned, or the
 * status it was refused with.
 *
 * @param array         $caller scopes, app (its id), client (an OAuth connection's application), device (a team devices session)
 * @param callable      $call
 * @return array returned, status, body
 */
function workspace_api_assistant_tools_test_as($caller, $call)
{
	$app = array('id' => $caller['app'] ?? 5, 'name' => 'Key', 'api_key' => 'k', 'scopes' => $caller['scopes'] ?? array(), 'owner' => array('id' => 4));

	if (isset($caller['client']) || !empty($caller['device'])) {
		$app['device'] = array('id' => 40, 'oauth_client_id' => $caller['client'] ?? 0);
	}

	$had = array(api_current_app(), api_current_scopes(), api_send_capture());
	$out = array('returned' => null, 'status' => 0, 'body' => null);

	api_current_app($app);
	api_current_scopes($caller['scopes'] ?? array());
	api_send_capture(true);

	try {
		$out['returned'] = $call();
	} catch (ApiAnswerCaptured $answer) {
		$out['status'] = $answer->status;
		$out['body'] = $answer->body;
	} finally {
		api_send_capture($had[2]);
		api_current_scopes((array) $had[1]);
		api_current_app(($had[0] === null) ? false : $had[0]);
	}

	return $out;
}

// ── One search over records ────────────────────────────────────────────

// The permission of every kind the search knows, and none for a made-up one.
function test_ws_api_records_scope()
{
	$held = array('orders:read', 'customers:read', 'gift_cards:write', 'commissions:read', 'design:read', 'erp_cash:read');

	pg_assert_same('orders:read', ws_api_records_scope('order', array()));
	pg_assert_same('tasks:read', ws_api_records_scope('task', array('workspace:read')));
	pg_assert_same('users:read', ws_api_records_scope('user_account', array('workspace:read')), 'a user account is not the Workspace\'s to read');
	pg_assert_same('workspace:read', ws_api_records_scope('note', array()));
	pg_assert_same('comments:read', ws_api_records_scope('comment', array()));
	pg_assert_same('', ws_api_records_scope('nothing', $held));

	// A kind whose lines name records of another kind asks for that too.
	pg_assert_same('customers:read', ws_api_records_scope('subscription', array()));
	pg_assert_same('products:read', ws_api_records_scope('subscription', $held));
	pg_assert_same('customers:read', ws_api_records_scope('cart_quote', array('orders:read')));
	pg_assert_same('erp:read', ws_api_records_scope('receipt', $held));
	pg_assert_same('orders:read', ws_api_records_scope('commission', array('commissions:read')));
	pg_assert_same('gift_cards:read', ws_api_records_scope('gift_card', $held), 'the permission to write a gift card reads none');
}

// Every kind the search may answer has its permission here, so a new one is
// not answered for whoever asks.
function test_ws_api_records_scope_of_every_kind()
{
	$viewer = array('id' => 4, 'role' => 0, 'ecommerce' => true, 'contacts' => true, 'users' => true, 'erp' => true, 'erp_cash' => true, 'forms' => true, 'calendars' => true);
	$kinds = array_merge(array_keys(ws_ref_types($viewer)), array_keys(ws_record_ai_kind_labels()), array_keys(ws_record_site_kind_info()));

	pg_assert_true(count($kinds) > 40, 'the kinds are read: ' . count($kinds));

	foreach ($kinds as $kind) {
		pg_assert_true(ws_api_records_scope($kind, array()) !== '', $kind . ' has a permission');
	}
}

// A caller with one permission: the kinds it reads, and nothing of the rest.
function test_ws_api_records_kinds_of_a_caller()
{
	$viewer = array('id' => 4, 'role' => 0, 'member' => true, 'ecommerce' => true, 'contacts' => true, 'users' => true, 'erp' => true, 'erp_cash' => true, 'forms' => true, 'calendars' => true);
	$read = function ($scopes, $viewer) {
		$done = workspace_api_assistant_tools_test_as(array('scopes' => $scopes), function () use ($viewer) {
			return ws_api_as_tool_caller($viewer, function () use ($viewer) {
				return array_keys(ws_ai_readable_types($viewer));
			});
		});

		return $done['returned'];
	};

	pg_assert_same(array('order', 'label', 'plan', 'channel'), $read(array('workspace:read', 'orders:read'), $viewer), 'orders and their labels, which name no customer as a cart quote does');
	pg_assert_same(array('plan', 'channel'), $read(array('workspace:read'), $viewer), 'no user account with the Workspace\'s permission');
	pg_assert_contains('user_account', $read(array('workspace:read', 'users:read'), $viewer));

	// A person with few rights: the permission of the application adds none.
	$few = array('ecommerce' => false, 'contacts' => false, 'users' => false, 'erp' => false, 'erp_cash' => false, 'forms' => false, 'calendars' => false) + $viewer;
	pg_assert_same(array('task', 'plan', 'channel'), $read(array('workspace:read', 'orders:read', 'customers:read', 'erp:read', 'forms:read', 'tasks:read'), $few));

	pg_assert_same(null, ws_ai_tool_caller(), 'nothing is left set after the run');
}

// A kind the caller does not read is refused before anything is looked up,
// and the kinds told to a wrong name are the caller's alone.
function test_ws_api_records_search_refusals()
{
	$names = array('ws_api_records_scope', 'api_fail_scope', 'api_fail_validation', 'ws_ai_tool_run');
	$source = workspace_api_assistant_tools_test_source('ws_api_records_search');
	$last = 0;

	foreach ($names as $name) {
		$at = strpos($source, $name . '(');
		pg_assert_true(($at !== false) && ($at > $last), $name . ' in its order');
		$last = (int) $at;
	}

	// Every kind at once is looked for among the kinds read, so a record of
	// another takes no place and shows by no count.
	pg_assert_contains('ws_ref_search($asker, $type, $try, 10, array_keys($readable), $cut)', workspace_api_assistant_tools_test_source('ws_ai_tool_run'));
}

function workspace_api_assistant_tools_test_source($function)
{
	$found = new ReflectionFunction($function);

	return implode('', array_slice(file($found->getFileName()), $found->getStartLine() - 1, $found->getEndLine() - $found->getStartLine() + 1));
}

// A line of the engine as the API gives it, without what names a record of a
// kind the caller does not read.
function test_ws_api_record_hit_present()
{
	$product = array('tag' => '<#product:7>', 'name' => 'Lamp', 'about' => 'LMP', 'details' => array('price' => 500, 'email_page_id' => 12, 'contact_group_id' => 3));
	$hit = ws_api_record_hit_present($product, array('products:read', 'contact_groups:read'));

	pg_assert_same(array('product', 7, '<#product:7>', 'Lamp', 'LMP'), array($hit['type'], $hit['id'], $hit['tag'], $hit['name'], $hit['about']));
	pg_assert_same(array('price' => 500, 'contact_group_id' => 3), (array) $hit['details'], 'its page is left out without pages:read');

	$comment = array('type' => 'comment', 'id' => 3, 'name' => 'Ada', 'page' => 'secret-page', 'text' => 'Hello');
	pg_assert_same(array('text' => 'Hello'), (array) ws_api_record_hit_present($comment, array('comments:read'))['details'], 'the page a comment stands on is a page');
	pg_assert_same(array('page' => 'secret-page', 'text' => 'Hello'), (array) ws_api_record_hit_present($comment, array('comments:read', 'pages:read'))['details']);

	$quote = array('type' => 'cart_quote', 'id' => 9, 'contact_id' => 4, 'state' => 'open', 'lines' => array(array('name' => 'Lamp')));
	pg_assert_same(array('state' => 'open'), (array) ws_api_record_hit_present($quote, array('orders:read'))['details']);

	// A line with no name takes the word that stands for it; a filter's
	// figures stand under details.
	$campaign = ws_api_record_hit_present(array('type' => 'campaign', 'id' => 2, 'subject' => 'Spring'), array('campaigns:read'));
	pg_assert_same(array('Spring', null), array($campaign['name'], $campaign['tag']));
	$task = ws_api_record_hit_present(array('tag' => '<#task:2>', 'name' => 'T', 'about' => '', 'status' => 'todo', 'due' => ''), array('tasks:read'));
	pg_assert_same(array('status' => 'todo', 'due' => ''), (array) $task['details']);

	pg_assert_same(array_keys(ws_api_record_hit_schema()), array_keys($hit));
}

// A task of a private channel, and the channel itself, are found only while
// the channel is open to the assistants.
function test_ws_api_record_reached_in_a_private_channel()
{
	$viewer = array('id' => 4, 'role' => 0, 'member' => true, 'settings' => true);
	$reached = function ($channel, $task_channel) use ($viewer) {
		$held = &ws_channel_rows_held();
		$before = $held;
		$held[8] = $channel + array('id' => 8, 'owner_user_id' => 4, 'archived_at' => 0, 'assistant' => '', 'ai_access' => 0, 'claude_access' => 0);
		ws_rows_ahead_keep('task', array(2), array(2 => array('id' => 2, 'channel_id' => $task_channel, 'creator_id' => 4, 'deleted_at' => 0, 'department_id' => 0)));
		$done = workspace_api_assistant_tools_test_as(array('scopes' => array('workspace:read', 'tasks:read')), function () use ($viewer) {
			return ws_api_record_reached($viewer, 'task', 2);
		});
		ws_rows_ahead_forget();
		$held = $before;

		return $done['returned'];
	};

	pg_assert_true($reached(array('kind' => 'private'), 0), 'a task of no channel');
	pg_assert_false($reached(array('kind' => 'private'), 8), 'a task of a private channel');
	pg_assert_true($reached(array('kind' => 'private', 'ai_access' => 1), 8), 'once its people opened it');
	pg_assert_false($reached(array('kind' => 'public', 'ai_access' => 2), 8), 'a public one closed on purpose');

	pg_assert_true(ws_ai_channel_allowed(array('kind' => 'public')));
	pg_assert_false(ws_ai_channel_allowed(array('kind' => 'private')), 'private: closed until its people open it');
	pg_assert_true(ws_ai_channel_allowed(array('kind' => 'private', 'ai_access' => 1)));

	foreach (array('ws_search_ai_task_reached(', 'ws_search_ai_channel_reached(', 'ws_claude_channel_allowed(', 'ws_api_note_reachable(', 'ws_api_wtable_reachable(') as $gate) {
		pg_assert_contains($gate, workspace_api_assistant_tools_test_source('ws_api_record_reached'));
	}

	pg_assert_contains('ws_api_record_reached(', workspace_api_assistant_tools_test_source('ws_api_records_search'));
}

// ── A post's homes and a drafted post ──────────────────────────────────

// Neither kind's permission: refused, and no home is named.
function test_ws_api_post_homes_ask_a_permission()
{
	foreach (array(false => 'forms:read', true => 'forms:write') as $write => $needed) {
		$done = workspace_api_assistant_tools_test_as(array('scopes' => array('workspace:read', 'workspace:write', 'orders:read')), function () use ($write) {
			return ws_api_post_homes(array('id' => 4), (bool) $write);
		});

		pg_assert_same(403, $done['status']);
		pg_assert_same('insufficient_scope', $done['body']['error']['code']);
		pg_assert_contains($needed, $done['body']['error']['message']);
	}
}

// The check writes nothing outside a dry run, where the form route it runs
// would.
function test_ws_ai_posts_check_runs_no_route_in_a_real_call()
{
	$source = workspace_api_assistant_tools_test_source('ws_ai_posts_check');

	pg_assert_true(strpos($source, 'if (!api_dry_run_requested())') < strpos($source, 'ws_ai_posts_route_run('));

	$draft = workspace_api_assistant_tools_test_source('ws_api_post_drafts_create');
	pg_assert_true(strpos($draft, 'ws_ai_posts_check(') < strpos($draft, 'api_dry_run_stop('));
	pg_assert_true(strpos($draft, 'api_dry_run_stop(') < strpos($draft, 'ws_ai_posts_save('));
	pg_assert_contains("ws_ai_posts_save(\$viewer, \$all['caller'], \$home, \$params['values'])", $draft, 'a draft, never written live');
}

// ── An application's own messages and notes ────────────────────────────

function workspace_api_assistant_tools_test_messages()
{
	return array(
		'person'       => array('sender_kind' => 'user', 'sender_id' => 4, 'via_client_id' => 0),
		'connection'   => array('sender_kind' => 'user', 'sender_id' => 4, 'via_client_id' => 1),
		'other_app'    => array('sender_kind' => 'user', 'sender_id' => 4, 'via_client_id' => 2),
		'other_person' => array('sender_kind' => 'user', 'sender_id' => 9, 'via_client_id' => 1),
		'key'          => array('sender_kind' => 'app', 'sender_id' => 5, 'via_client_id' => 0),
		'other_key'    => array('sender_kind' => 'app', 'sender_id' => 6, 'via_client_id' => 0),
	);
}

function test_ws_api_message_written_by()
{
	$mine = function ($client, $user, $app) {
		return array_keys(array_filter(workspace_api_assistant_tools_test_messages(), function ($message) use ($client, $user, $app) {
			return ws_api_message_written_by($message, $client, $user, $app);
		}));
	};

	pg_assert_same(array('connection'), $mine(1, 4, 0), 'a connection: what it wrote for this person');
	pg_assert_same(array('other_person'), $mine(1, 9, 0));
	pg_assert_same(array('key'), $mine(0, 4, 5), 'a key: what its application wrote');
	pg_assert_same(array(), $mine(0, 4, 0), 'an assistant\'s key: nothing');
	pg_assert_same(array(), $mine(3, 4, 5), 'a connection takes nothing of the sign-in application\'s own');

	// Before the column there is no telling who wrote it.
	pg_assert_false(ws_api_message_written_by(array('sender_kind' => 'user', 'sender_id' => 4), 1, 4, 0));
}

// The gate the three routes ask: 403 for another's message, for the person's
// own too, and a decision that records a change is not deleted.
function test_ws_api_message_own_writer()
{
	$messages = workspace_api_assistant_tools_test_messages();
	$ask = function ($caller, $message, $delete = false) {
		$done = workspace_api_assistant_tools_test_as($caller, function () use ($message, $delete) {
			return ws_api_message_own_writer(array('id' => 4), $message, $delete);
		});

		return $done['status'] ? $done['body']['error']['code'] : $done['returned'];
	};

	pg_assert_same(0, $ask(array('client' => 1), $messages['connection']), 'as the person it wrote for');

	foreach (array('person', 'other_app', 'other_person', 'key') as $name) {
		pg_assert_same('forbidden', $ask(array('client' => 1), $messages[$name]), $name);
	}

	pg_assert_same('forbidden', $ask(array('client' => 1), array('locked' => 1) + $messages['connection'], true));
	pg_assert_same(0, $ask(array('device' => true), $messages['other_key']), 'the person\'s own session: the rules of the write follow');

	foreach (array('ws_api_messages_update', 'ws_api_messages_delete', 'ws_api_messages_pin') as $handler) {
		$source = workspace_api_assistant_tools_test_source($handler);
		$gate = strpos($source, 'ws_api_message_own_writer(');

		pg_assert_true(($gate !== false) && ($gate > strpos($source, 'ws_api_message_or_404(')) && ($gate < strpos($source, 'api_dry_run_stop(')), $handler . ' asks after the message is found, before the rehearsal');
	}
}

// An application's key changes and deletes its own task notes, whatever its
// owner may; a person's rules stay.
function test_ws_task_notes_of_an_application()
{
	$owner = array('id' => 4, 'role' => 0);
	$mine = array('sender_kind' => 'app', 'sender_id' => 5, 'deleted_at' => 0);
	$others = array('sender_kind' => 'app', 'sender_id' => 6, 'deleted_at' => 0);
	$person = array('sender_kind' => 'user', 'sender_id' => 4, 'deleted_at' => 0);

	pg_assert_true(ws_task_note_edit_check($owner, $mine, 'text', 5)['ok']);
	pg_assert_true(ws_task_note_delete_check($owner, $mine, 5)['ok']);

	foreach (array($others, $person) as $note) {
		pg_assert_false(ws_task_note_edit_check($owner, $note, 'text', 5)['mine']);
		pg_assert_false(ws_task_note_delete_check($owner, $note, 5)['ok'], 'its owner is staff, the application is not');
	}

	pg_assert_true(ws_task_note_edit_check($owner, $person, 'text')['ok']);
	pg_assert_true(ws_task_note_delete_check($owner, $others)['ok'], 'staff may, as before');

}

// A task note a connection wrote: changed by that connection and by the
// person's own session, not by another connection of the same person, nor by
// the same application for somebody else; one from before the connection was
// kept is refused to every connection, in the words of any other.
function test_ws_api_task_note_of_a_connection()
{
	$note = array('id' => 9, 'task_id' => 2, 'sender_kind' => 'user', 'sender_id' => 4, 'via_client_id' => 1, 'deleted_at' => 0);
	$before = array('sender_kind' => 'app', 'sender_id' => 5, 'via_client_id' => 0) + $note;
	$person = array('via_client_id' => 0) + $note;
	$ask = function ($caller, $note, $viewer = 4) {
		return workspace_api_assistant_tools_test_as($caller, function () use ($note, $viewer) {
			return ws_api_task_note_own_words(array('id' => $viewer, 'role' => 0), $note);
		});
	};

	pg_assert_same(0, $ask(array('client' => 1), $note)['returned'], 'the connection that wrote it');
	pg_assert_same(0, $ask(array('device' => true), $note)['returned'], 'the person\'s own session');
	pg_assert_true(ws_task_note_edit_check(array('id' => 4, 'role' => 3), $note, 'text')['ok'], 'whose rule is the writer\'s');
	pg_assert_true(ws_task_note_delete_check(array('id' => 4, 'role' => 3), $note)['ok']);

	$words = array();

	foreach (array(
		'another connection of the person'     => $ask(array('client' => 2), $note),
		'the same application, somebody else'  => $ask(array('client' => 1), $note, 9),
		'a note from before'                   => $ask(array('client' => 1), $before),
		'a note without the column'            => $ask(array('client' => 1), array_diff_key($before, array('via_client_id' => 1))),
		'the person\'s own words'              => $ask(array('client' => 1), $person),
	) as $who => $done) {
		pg_assert_same(403, $done['status'], $who);
		$words[$done['body']['error']['message']] = true;
	}

	pg_assert_same(1, count($words), 'one refusal for all');
	pg_assert_same(array('app_id' => 0, 'via_client_id' => 1), ws_api_message_writer_of(array('oauth_client_id' => 1), 5, true), 'written as a message is');
	pg_assert_same(array('app_id' => 5, 'via_client_id' => 0), ws_api_message_writer_of(array('oauth_client_id' => 1), 5, false), 'as before while the column is not there');

	// The drawer and the API say through what it was written.
	$drawn = ws_task_note_payload(array('id' => 4, 'role' => 3), array('body' => 'x', 'created_at' => 0, 'edited_at' => 0) + $note, array(), array(4 => array('id' => 4, 'name' => 'Ada')), array(1 => 'Claude'));
	pg_assert_same('Claude', $drawn['via']);
	pg_assert_same('WorkspaceMessageVia?', ws_api_task_note_schema()['via']);
}

// Whoever may not write in the task, as they do not see it any more, changes
// and deletes no note there, a connection's own neither: the task is not
// found, before the note is looked at.
function test_ws_api_task_note_needs_its_task()
{
	$gone = array('id' => 4, 'role' => 3, 'member' => true, 'board' => false, 'assign' => false);
	ws_rows_ahead_keep('task_people', array(2), array(2 => array(9)));
	pg_assert_false(ws_can_see_task($gone, array('id' => 2, 'creator_id' => 9, 'channel_id' => 0, 'department_id' => 0)), 'somebody else\'s task');
	pg_assert_true(ws_can_see_task($gone, array('id' => 2, 'creator_id' => 4, 'channel_id' => 0, 'department_id' => 0)), 'their own');
	ws_rows_ahead_forget();

	pg_assert_contains('!ws_can_see_task($viewer, $task)', workspace_api_assistant_tools_test_source('ws_api_task_or_404'));

	foreach (array('ws_api_task_notes_update', 'ws_api_task_notes_delete') as $handler) {
		$source = workspace_api_assistant_tools_test_source($handler);
		$asked = array(strpos($source, 'ws_api_task_or_404('), strpos($source, 'ws_api_task_note_or_404('), strpos($source, 'ws_api_task_note_own_words('), strpos($source, 'api_dry_run_stop('));
		$sorted = $asked;
		sort($sorted);

		pg_assert_false(in_array(false, $asked, true), $handler);
		pg_assert_same($sorted, $asked, $handler . ': the task, the note, its writer, then the rehearsal');
	}
}

// The upgrade step adds the column by the idempotent helper and a new site is
// born with it, in the same place.
function test_ws_task_note_connection_column()
{
	$step = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_contains("install_add_column('ws_task_notes', 'via_client_id', \"INT UNSIGNED NOT NULL DEFAULT 0\");", $step);

	$born = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	$table = substr($born, strpos($born, 'CREATE TABLE `ws_task_notes`'), 700);
	pg_assert_contains("  `deleted_at` int(10) unsigned NOT NULL DEFAULT 0,\n  `via_client_id` int(10) unsigned NOT NULL DEFAULT 0,\n  PRIMARY KEY", $table);
}

// What is a tool, and that a deletion can be rehearsed and says it deletes.
function test_ws_api_assistant_tools_over_mcp()
{
	$routes = array();

	foreach (ws_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	foreach (array('workspace.records.search', 'workspace.screens.find', 'workspace.post_homes.list', 'workspace.post_drafts.create', 'workspace.messages.update', 'workspace.messages.delete', 'workspace.messages.pin', 'workspace.notes.delete') as $id) {
		pg_assert_true(pg_mcp_route_is_offered($routes[$id]), $id . ' is a tool');

		if ($routes[$id]['method'] !== 'GET') {
			pg_assert_true(!empty($routes[$id]['dry_run']), $id . ' rehearses');
		}
	}

	foreach (array('workspace.messages.delete', 'workspace.notes.delete') as $id) {
		pg_assert_true(pg_mcp_tool_from_route($routes[$id])['annotations']['destructiveHint'], $id);
		pg_assert_contains('cannot be undone', $routes[$id]['description']);
	}
}
