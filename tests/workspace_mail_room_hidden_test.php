<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The room of a mailbox kept in no channel (a ws_channels row of kind
 * "mailbox", includes/workspace/mail_room.php) is no place among the
 * channels: no channel list, picker or search shows it, nothing is posted
 * into it and nobody manages it as a channel. A direct message (kind
 * "direct", includes/workspace/direct.php) is no place among the channels
 * either: only its two people read it. Nor is a talk with an assistant (kind
 * "assistant", includes/workspace/assistant_talk.php), which only its one
 * person reads. These tests read every query of the product that reads
 * ws_channels and hold each to what it is listed as in
 * workspace_mail_room_hidden_test_readers(): a query that picks its rows by
 * id, one that names the kinds it reads, one that leaves the three kinds out
 * by name, one that reads by a column none fills, one that reads direct
 * messages or talks by name for their people. A new reader fails the test
 * until it is listed, which is the moment to ask whether it would show the
 * room, a direct message or a talk. The rules that do not live in a query
 * (who may post, manage, leave; the two message searches; the API's channel
 * lookup) are held beside them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// What every reader of ws_channels is, one word for each of its queries in
// the order they are written, keyed "file::function" ("(file)" outside a
// function):
//   id       rows picked by id, or joined to rows that name a channel by id
//   kinds    names the kinds it reads; mailbox, direct and assistant are not
//            among them
//   hidden   lists channels and leaves the room, direct messages and talks
//            with an assistant out by name
//   direct   names the kind direct to read direct messages for their two
//            people
//   own      names the kinds direct and assistant (or assistant alone) to
//            hide direct messages and talks from a caller who does not
//            reach them, or their folders from everybody else
//   talk     names the kind assistant to read a person's talks for them
//   key:<c>  reads by a column neither fills (a group, a contact) or fills
//            as any channel does (its folder: a direct message's opens to its
//            two people only, pg_ws_channel_file_verdict())
//   by:<why> anything else, with the reason
function workspace_mail_room_hidden_test_readers()
{
	return array(
		// A file's channel by its folder, and only a public one opens it to
		// the team; a channel's own note's channel; a shared note's public
		// channel; an old file's channel.
		'includes/fn/contact_number_since.php::pg_contact_since_channel_ties' => array('key:contact_id'),
		'includes/fn/file_open.php::pg_file_open_facts'                    => array('key:folder_id', 'id', 'kinds', 'id'),
		'includes/dashboard/v2/ai_box.php::pg_dashboard_v2_ai_job_channels' => array('kinds', 'kinds', 'kinds', 'kinds'),
		// Every channel's folder is one, the room's as well.
		'includes/fn/image.php::pg_image_warmup_fetch'                     => array('key:folder_id'),
		'includes/fn/privacy_export.php::pg_privacy_export_collect'        => array('key:contact_id'),
		// Whether the channel a note is shared with is still there.
		'includes/fn/privacy_own_notes.php::pg_privacy_own_notes_where'    => array('id'),
		'includes/fn/privacy_own_tables.php::pg_privacy_own_tables_where'  => array('id', 'id'),
		'includes/fn/privacy_own_talks.php::pg_privacy_own_talks_erase' => array('talk'),
		'includes/fn/privacy_own_talks.php::pg_privacy_own_talks_erasure' => array('talk'),
		'includes/fn/privacy_own_talks.php::pg_privacy_own_talks_export' => array('talk'),
		'includes/fn/privacy_own_talks.php::pg_privacy_own_talks_sweep' => array('by:the talks of an account that is gone (pg_privacy_own_talks_gone_sql())'),
		'includes/fn/privacy_own_talks.php::_pg_privacy_own_talks_delete' => array('key:folder_id'),
		// The channels tied to the person whose data is erased.
		'includes/fn/privacy_workspace_names.php::pg_privacy_ws_names_scope' => array('by:the channels tied to the contact, account or current account erased'),
		// Every channel's folder, to know a file moved out of them.
		'includes/fn/privacy_mail_conversations.php::_pg_privacy_mail_files_kept' => array('key:folder_id'),
		// The customer's own channels, for the line about a conversation.
		'includes/fn/privacy_mail_conversations.php::_pg_privacy_mail_customer_lines' => array("by:the channels of the conversation's contact or account"),
		'includes/fn/content_proposals.php::pg_content_proposals_channel_offered' => array('kinds'),
		// The public channels a survey's low scores may be told in.
		'includes/fn/feedback_surveys.php::pg_feedback_survey_choices'      => array('kinds'),
		// The channels a deleted account's Data tables are shared with.
		'includes/fn/user_tables_left.php::pg_user_tables_read'            => array('id'),
		// The channel a waiting content change is also asked in.
		'includes/settings/features.php::(file)'                           => array('kinds'),
		'includes/workspace/access.php::ws_channel'                        => array('id'),
		'includes/workspace/access.php::ws_channels_by_ids'                => array('id'),
		'includes/workspace/agent_activity.php::ws_agent_activity_open'    => array('id'),
		'includes/workspace/agent_door_ask.php::ws_agent_door_ask_channels' => array('hidden'),
		'includes/workspace/agent_door_ask.php::ws_agent_door_asks_ahead'  => array('by:the rows ws_channel() reads by id, read at once for an administrator\'s screen'),
		'includes/workspace/agent_instructions.php::ws_agent_instructions_channels' => array('id'),
		// The channels a scheduled wake reaches and its brief lists.
		'includes/workspace/agent_wake.php::ws_agent_wake_channels_from'   => array('id'),
		'includes/workspace/ai.php::ws_ai_latest_requests'                 => array('id'),
		'includes/workspace/api_resources.php::ws_api_channel_groups_delete' => array('key:group_id'),
		'includes/workspace/api_resources.php::ws_api_message_threads'     => array('id'),
		'includes/workspace/api_threads.php::ws_api_threads_list'          => array('kinds'),
		// The channel of a call that may ring, by the call's channel.
		// Where a guest room's history starts, of the rooms the lines name.
		'includes/workspace/bell_words_ahead.php::ws_bell_words_guests'     => array('id'),
		'includes/workspace/calls.php::ws_call_rings_for'                  => array('id'),
		'includes/workspace/calendar.php::ws_calendar'                     => array('hidden'),
		'includes/workspace/channel_memory.php::ws_memory_sweep'           => array('id'),
		'includes/workspace/poll_anonymous.php::ws_polls_anonymous_sweep'  => array('id'),
		// A gone person's channels: the deleted one's by their memberships
		// (the room's membership goes too, with no line); the owned ones
		// that pass on leave the room, direct messages and talks out.
		'includes/workspace/channel_gone.php::ws_channels_user_deleted'    => array('id'),
		'includes/workspace/channel_gone.php::ws_channels_user_left_team'  => array('hidden'),
		'includes/workspace/channel_gone.php::ws_channels_owner_gone_pass' => array('hidden', 'hidden'),
		// Every channel a kept sentence names, to take a name its reader may
		// not open out of it; no row is shown.
		'includes/workspace/channel_names.php::ws_channel_names_held'      => array('by:the names a kept sentence already holds, taken out where ws_can_read_channel() refuses'),
		'includes/workspace/channels.php::ws_channel_name_taken'           => array('hidden'),
		'includes/workspace/channels.php::ws_channel_place'                => array('hidden'),
		'includes/workspace/channels.php::ws_channels_for'                 => array('hidden'),
		'includes/workspace/channels.php::ws_channel_ids_for'              => array('hidden'),
		'includes/workspace/channels.php::ws_contact_channels'             => array('key:contact_id'),
		'includes/workspace/channels.php::ws_ensure_first_channel'         => array('hidden'),
		'includes/workspace/channels.php::ws_private_channels_for_audit'   => array('kinds'),
		// Mark all as read: the reader's memberships, the room left out.
		'includes/workspace/channels.php::ws_read_all'                     => array("key:kind <> 'mailbox'", "key:kind <> 'mailbox'"),
		'includes/workspace/claude.php::ws_claude_latest_requests'         => array('id'),
		// Deleting the second of two pair rows made at once, by its id; the
		// pair's row and the person's own list by the kind; an event's
		// channel by id.
		'includes/workspace/direct.php::ws_direct_open'                    => array('id'),
		// The Workspace row's count of unread direct messages, by the kind.
		'includes/workspace/access.php::ws_direct_unread_count'            => array('direct'),
		'includes/workspace/direct.php::ws_direct_pair_ids'                => array('direct'),
		'includes/workspace/direct.php::ws_directs_for'                    => array('direct'),
		// The inbox lines a key or a connection passes over, by the kind;
		// the person's own session passes over a talk's lines but in a route
		// that opened the talk's reads.
		'includes/workspace/api_direct.php::ws_api_direct_inbox_rows'      => array('own'),
		'includes/workspace/api_inbox.php::ws_api_inbox_reach_where'       => array('own', 'own'),
		// Pinegrap AI's list_waiting passes over a direct message's and a
		// talk's lines, as a key does; a room's lines by
		// ws_runs_ai_channel_reached().
		'includes/workspace/runs_ai.php::ws_runs_ai_inbox'                 => array('own'),
		// The channel the Site keeper reports to, by its id.
		'includes/workspace/assist_making.php::ws_assist_made_closed'     => array('id'),
		// A person's talk with one assistant, by the kind; deleting the
		// second of two made at once, by its id.
		'includes/workspace/assistant_talk.php::ws_talk_ids'               => array('talk'),
		'includes/workspace/assistant_talk.php::ws_talk_open'              => array('id'),
		// The Workspace list's group "Assistants": the person's own talks,
		// by the kind.
		'includes/workspace/assistant_talk_side.php::ws_talk_side_talks'   => array('talk'),
		// The person's conversations with their assistants, by the kind.
		'includes/workspace/assistant_conversations.php::ws_conversation_talks' => array('talk'),
		// Those the conversation of now goes on from, by the kind.
		'includes/workspace/assistant_talk_continue.php::ws_talk_parts_all' => array('talk'),
		'includes/workspace/assistant_conversation_delete.php::ws_conversation_delete_talks' => array('talk'),
		// The person's own talks a message search leaves out, by the kind.
		'includes/workspace/search_ai.php::ws_search_ai_talks_sql'         => array('talk'),
		'includes/workspace/assistant_conversation_delete.php::ws_conversation_delete_talk' => array('talk', 'key:folder_id', 'talk'),
		'includes/workspace/assistant_conversation_delete.php::ws_conversation_delete_files_free' => array('talk'),
		'includes/workspace/assistant_conversations.php::ws_conversation_later' => array('talk'),
		'includes/workspace/assistant_talk_continue.php::ws_conversation_continue_in' => array('talk'),
		// The files in a talk folder of the person's own, by the kind; the
		// line New conversation wrote, by the talk's rows already read.
		'includes/workspace/assistant_conversations_view.php::ws_conversation_files_seen' => array('talk'),
		'includes/workspace/assistant_talk_view.php::ws_talk_marks'        => array('id'),
		// The Assistant column's picker: when each of the person's own talks
		// had its last line, by the kind.
		'includes/fn/assistant_panel.php::pg_assistant_panel_lasts'        => array('talk'),
		// A picture drawn in the person's own talk: its folder, by the kind
		// (assistant_talk_picture.php); the File Manager's send from it.
		'includes/workspace/assistant_talk_picture.php::ws_talk_picture_named' => array('talk'),
		'includes/workspace/library.php::ws_library_file'                  => array('talk'),
		// The questions of a talk answered one after the other, and the
		// requests asked in one, by the kind.
		'includes/workspace/assistant_talk_ask.php::ws_talk_queue_free_sql' => array('talk'),
		'includes/workspace/assistant_talk_ask.php::ws_talk_request_waits'  => array('talk'),
		'includes/workspace/assistant_talk_ask.php::ws_talk_request_ids'    => array('talk'),
		// Whether the person's talk holds a line, by the id ws_talk_ids() found.
		'includes/workspace/assistant_talk_channel.php::ws_talk_has_history' => array('id'),
		// A person's own talks, searched for a title before its record goes.
		'includes/workspace/assistant_talk_kept.php::ws_talk_kept_before'    => array('talk'),
		'includes/workspace/direct.php::ws_direct_event_quiet'             => array('id'),
		// Moving a chat talk: its direct message locked by its id.
		'includes/workspace/direct_move.php::ws_direct_move_conversation'  => array('id'),
		'includes/workspace/digest.php::ws_digest_channels'                => array('kinds'),
		'includes/workspace/customer.php::ws_customer_channels'            => array('by:the customer a channel is about (contact_id, customer_id), which a room never has'),
		'includes/workspace/bell_words_ahead.php::ws_bell_words_approvals' => array('id'),
		'includes/workspace/eras.php::ws_channel_floor'                    => array('id'),
		'includes/workspace/eras.php::ws_live_messages_join_sql'           => array('id'),
		'includes/workspace/eras.php::ws_cleared_approvals_close'          => array('id'),
		'includes/workspace/eras.php::ws_cleared_approvals_due'            => array('id'),
		'includes/workspace/files.php::ws_channel_folder_id'               => array('id'),
		'includes/workspace/files.php::ws_channel_folder_access'           => array('id'),
		// Every channel's folder is one, the room's as well.
		'includes/workspace/files.php::ws_root_folder_id'                  => array('key:folder_id'),
		'includes/workspace/flow_start_gone.php::ws_flow_start_record_state' => array('id'),
		'includes/workspace/flow_mail_person.php::ws_flow_mail_person'     => array('id'),
		// Whether a box of a flow has a channel to choose.
		'includes/workspace/flow_box_lists.php::ws_flow_list_channels'     => array('kinds'),
		'includes/workspace/flow_sms_box.php::ws_step_sms_person'          => array('id'),
		'includes/workspace/flows.php::ws_flows_channel_names'             => array('id'),
		'includes/workspace/flows.php::ws_flows_nav_visible'               => array('kinds', 'kinds'),
		'includes/workspace/groups.php::ws_group_channel_ids'              => array('key:group_id'),
		'includes/workspace/groups.php::ws_group_reach'                    => array('key:group_id'),
		'includes/workspace/groups.php::ws_group_remove'                   => array('key:group_id'),
		'includes/workspace/groups.php::ws_group_sync_channel'             => array('id'),
		'includes/workspace/groups.php::ws_group_sync_plan'                => array('id'),
		'includes/workspace/groups.php::ws_groups_for'                     => array('key:group_id'),
		'includes/workspace/groups.php::ws_webhook_event_groups'           => array('id'),
		'includes/workspace/home.php::ws_home_joinable'                    => array('kinds'),
		// The menu's count of placed notifications: a line's channel, or a
		// discussion's parent, as ws_channels_for() lists them.
		'includes/workspace/notice_places.php::ws_notice_channel_count_sql' => array('hidden', 'hidden'),
		// A noticed discussion's name by its id; its row is drawn only under
		// a parent ws_channels_for() lists (ws_notice_thread_rows()).
		'includes/workspace/notice_places.php::ws_notice_apply'            => array('id'),
		'includes/workspace/refs.php::ws_ref_search'                       => array('hidden'),
		'includes/workspace/scheduled.php::ws_scheduled_lead'              => array('key:contact_id'),
		'includes/workspace/scheduled_draft.php::ws_scheduled_draft_lists' => array('kinds'),
		'includes/workspace/share_links.php::ws_share_links_sweep'         => array('id'),
		// The agent channels a task can sit in.
		'includes/workspace/tasks.php::ws_tasks_agent_channels'            => array('kinds'),
		// The channels of the counted tasks, each asked ws_can_read_channel().
		'includes/workspace/my_tasks_over_limit.php::ws_my_tasks_visible_sql'               => array('id'),
		'includes/workspace/tasks.php::ws_tasks_view_counts'               => array('id'),
		// The rooms, direct messages and talks with a task in them that the
		// flow's owner is a member of, for the tasks a box finds.
		'includes/workspace/flow_records_find.php::ws_step_records_find_task_reach' => array('by:each asked ws_can_read_channel(), only the tasks of it are read'),
		// The agent channels whose posters keep the general memory.
		'includes/workspace/channel_memory.php::ws_memory_general_can'     => array('kinds'),
		// The memory note: the entry's channel's last message by id, and the
		// agent channels the general memory's note goes to.
		'includes/workspace/channel_memory.php::ws_memory_note'            => array('id'),
		'includes/workspace/channel_memory.php::ws_memory_note_channels'   => array('kinds'),
		// A discussion and the channel it is in: nothing is posted in a
		// room, so none starts there.
		'includes/workspace/threads.php::ws_threads_for'                   => array('kinds', 'kinds'),
		'includes/workspace/threads.php::ws_threads_map'                   => array('id'),
		'includes/workspace/threads.php::ws_threads_purge'                 => array('id', 'id', 'id'),
		'includes/workspace/timeline.php::ws_timeline_channels'            => array('hidden'),
		'includes/workspace/timeline.php::ws_timeline_hidden'              => array('kinds'),
		'includes/workspace/watch.php::ws_events_channels'                 => array('kinds'),
		'includes/workspace/watch.php::ws_watch_channels'                  => array('kinds'),
		// The public channel a table belongs to, then the public ones it is
		// shared in.
		'includes/workspace/wtable_shares.php::ws_wtable_event_channels'   => array('kinds', 'kinds'),
		// A table whose channel_id names no public or private channel stays
		// its maker's: the room is no home for a table.
		'includes/workspace/wtables.php::ws_wtable_own_sql'                => array('kinds'),
	);
}

// Every query of the product that reads ws_channels: "file::function" =>
// the text of each, from the quote its string opens with to the call's end.
// Language files, migrations, the installer and vendored libraries have no
// reader to list.
function workspace_mail_room_hidden_test_found()
{
	$root = PG_FUNCTIONS_DIR;
	$skip = array('includes/local/', 'includes/migrations/', 'install/', 'includes/phpmailer/', 'includes/stripe/', 'includes/iyzipay-php/',
		'includes/boxpacker/', 'includes/dompdf/', 'assets/', 'data/', 'files/');
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', substr((string) $file, strlen($root) + 1));

		if (substr($path, -4) !== '.php') {
			continue;
		}

		foreach ($skip as $prefix) {
			if (strpos($path, $prefix) === 0) {
				continue 2;
			}
		}

		$source = (string) file_get_contents((string) $file);

		if (!preg_match_all('/\b(?:FROM|JOIN)\s+ws_channels\b/', $source, $reads, PREG_OFFSET_CAPTURE)) {
			continue;
		}

		preg_match_all('/^function\s+(\w+)\s*\(/m', $source, $functions, PREG_OFFSET_CAPTURE);

		foreach ($reads[0] as $read) {
			$function = '(file)';

			foreach ($functions[1] as $candidate) {
				if ($candidate[1] < $read[1]) {
					$function = $candidate[0];
				}
			}

			$start = strrpos(substr($source, 0, $read[1]), '"');
			$end = strpos($source, '")', $read[1]);
			$found[$path . '::' . $function][] = preg_replace('/\s+/', ' ', substr($source, (int) $start, ($end === false) ? 600 : $end - (int) $start));
		}
	}

	ksort($found);

	return $found;
}

// '' when a query is what it is listed as, else what is wrong with it.
function workspace_mail_room_hidden_test_wrong($class, $query)
{
	if ($class === 'id') {
		return preg_match('/(?<![a-z_.])id (?:=|IN) |\b[a-z]+\.id = [a-z]+\.(?:channel_id|parent_channel_id|owner_channel_id|target_id)\b/', $query) ? '' : 'does not pick its rows by id';
	}

	if ($class === 'kinds') {
		return (preg_match('/\bkind (?:= \'|IN \()/', $query) && (strpos($query, 'mailbox') === false) && (strpos($query, 'direct') === false) && (strpos($query, "'assistant'") === false)) ? '' : 'does not name the kinds it reads, or names mailbox, direct or assistant';
	}

	if ($class === 'hidden') {
		return preg_match('/\bkind NOT IN \((?:\'thread\', )?\'mailbox\', \'direct\', \'assistant\'\)/', $query) ? '' : 'does not leave the room, direct messages and talks out';
	}

	if ($class === 'direct') {
		return preg_match('/\bkind = \'direct\'/', $query) ? '' : 'does not name the kind direct';
	}

	if ($class === 'own') {
		return preg_match('/\bkind (?:IN \(\'direct\', \'assistant\'\)|= \'assistant\')/', $query) ? '' : 'does not name the kinds direct and assistant';
	}

	if ($class === 'talk') {
		return preg_match('/\bkind = \'assistant\'/', $query) ? '' : 'does not name the kind assistant';
	}

	if (strpos($class, 'key:') === 0) {
		return (strpos($query, substr($class, 4)) !== false) ? '' : 'does not read by ' . substr($class, 4);
	}

	return ((strpos($class, 'by:') === 0) && (strlen($class) > 10)) ? '' : 'has no reason';
}

function test_workspace_mail_room_hidden_every_reader_is_listed()
{
	$listed = workspace_mail_room_hidden_test_readers();
	$found = workspace_mail_room_hidden_test_found();

	pg_assert_true(count($found) > 40, 'the readers were found');

	foreach ($found as $reader => $queries) {
		pg_assert_true(isset($listed[$reader]), $reader . ' reads ws_channels and is not listed: would it show the room of a mailbox kept in no channel?');
		pg_assert_same(count($queries), count($listed[$reader] ?? $queries), $reader . ': one word for each of its queries');
	}

	foreach (array_keys($listed) as $reader) {
		pg_assert_true(isset($found[$reader]), $reader . ' is listed and reads ws_channels no more');
	}
}

function test_workspace_mail_room_hidden_every_reader_is_what_it_is_listed_as()
{
	$found = workspace_mail_room_hidden_test_found();

	foreach (workspace_mail_room_hidden_test_readers() as $reader => $classes) {
		foreach ($classes as $index => $class) {
			pg_assert_same('', isset($found[$reader][$index]) ? workspace_mail_room_hidden_test_wrong($class, $found[$reader][$index]) : 'is not there', $reader . ' #' . ($index + 1) . ' as ' . $class);
		}
	}
}

function test_workspace_mail_room_hidden_the_check_tells_the_classes_apart()
{
	pg_assert_same('', workspace_mail_room_hidden_test_wrong('id', '"SELECT * FROM ws_channels WHERE id = \'" . $id . "\''));
	pg_assert_same('', workspace_mail_room_hidden_test_wrong('id', '"SELECT r.* FROM ws_ai_requests r LEFT JOIN ws_channels c ON c.id = r.channel_id'));
	pg_assert_true(workspace_mail_room_hidden_test_wrong('id', '"SELECT * FROM ws_channels WHERE folder_id = \'3\' AND m.channel_id = c.id') !== '', 'a folder, and the members joined to the channel, are no id');
	pg_assert_true(workspace_mail_room_hidden_test_wrong('kinds', '"SELECT id FROM ws_channels WHERE kind <> \'thread\'') !== '', 'every kind but one names none');
	pg_assert_true(workspace_mail_room_hidden_test_wrong('kinds', '"SELECT id FROM ws_channels WHERE kind IN (\'private\', \'mailbox\')') !== '', 'the room among the kinds');
	pg_assert_true(workspace_mail_room_hidden_test_wrong('kinds', '"SELECT id FROM ws_channels WHERE kind IN (\'private\', \'direct\')') !== '', 'a direct message among the kinds');
	pg_assert_true(workspace_mail_room_hidden_test_wrong('hidden', '"SELECT id FROM ws_channels WHERE kind <> \'thread\'') !== '', 'a list that forgot the room');
	pg_assert_true(workspace_mail_room_hidden_test_wrong('hidden', '"SELECT id FROM ws_channels c WHERE c.kind NOT IN (\'thread\', \'mailbox\')') !== '', 'a list that forgot direct messages');
	pg_assert_true(workspace_mail_room_hidden_test_wrong('hidden', '"SELECT id FROM ws_channels c WHERE c.kind NOT IN (\'thread\', \'mailbox\', \'direct\')') !== '', 'a list that forgot talks with an assistant');
	pg_assert_same('', workspace_mail_room_hidden_test_wrong('hidden', '"SELECT id FROM ws_channels c WHERE c.kind NOT IN (\'thread\', \'mailbox\', \'direct\', \'assistant\')'));
	pg_assert_same('', workspace_mail_room_hidden_test_wrong('hidden', '"SELECT id FROM ws_channels WHERE kind NOT IN (\'mailbox\', \'direct\', \'assistant\')'));
	pg_assert_true(workspace_mail_room_hidden_test_wrong('kinds', '"SELECT id FROM ws_channels WHERE kind IN (\'private\', \'assistant\')') !== '', 'a talk among the kinds');
	pg_assert_same('', workspace_mail_room_hidden_test_wrong('own', '"SELECT 1 FROM ws_channels WHERE ws_channels.kind IN (\'direct\', \'assistant\')'));
	pg_assert_true(workspace_mail_room_hidden_test_wrong('own', '"SELECT 1 FROM ws_channels WHERE ws_channels.kind = \'direct\'') !== '', 'a hider that forgot talks');
	pg_assert_same('', workspace_mail_room_hidden_test_wrong('talk', '"SELECT c.id FROM ws_channels c WHERE c.kind = \'assistant\''));
	pg_assert_same('', workspace_mail_room_hidden_test_wrong('direct', '"SELECT c.id FROM ws_channels c WHERE c.kind = \'direct\''));
	pg_assert_true(workspace_mail_room_hidden_test_wrong('direct', '"SELECT c.id FROM ws_channels c WHERE c.kind = \'private\'') !== '', 'direct by name');
	pg_assert_true(workspace_mail_room_hidden_test_wrong('by:', '"SELECT 1 FROM ws_channels') !== '', 'a reason is asked for');
}

function test_workspace_mail_room_hidden_nothing_is_posted_and_nobody_manages()
{
	$owner = array('id' => 5, 'role' => 0, 'member' => true);
	$room = array('id' => 9, 'kind' => 'mailbox', 'owner_user_id' => 5, 'archived_at' => 0);

	pg_assert_false(ws_can_manage_channel($owner, $room), 'not even an administrator named as its owner');
	pg_assert_false(ws_can_read_channel(array('id' => 5, 'role' => 0, 'member' => false), $room), 'team accounts only');

	// Who is in a room is read from the database: the rest is held in source.
	$read = pg_test_function_source('ws_can_read_channel');
	$post = pg_test_function_source('ws_can_post_channel');

	pg_assert_contains("if (\$channel['kind'] === 'mailbox') {\n        return (bool) ws_channel_membership(\$channel['id'], \$rights['id']);", $read, 'read by its members, never opened for inspection');
	pg_assert_true(strpos($read, "'mailbox'") < strpos($read, 'ws_audit_open('), 'the room answers before the inspection');
	pg_assert_contains("if (\$channel['kind'] === 'mailbox') {\n        return false;", $post, 'nothing is posted into a room');
	pg_assert_contains('ws_channel_is_mailbox($channel)', pg_test_function_source('ws_channel_leave'), 'nobody leaves a room: its people are chosen on the mailbox');
}

function test_workspace_mail_room_hidden_from_search_the_api_and_the_channels_screen()
{
	pg_assert_contains('!ws_channel_is_mailbox($channel)', pg_test_function_source('ws_message_readable_rows'), 'the rows both searches read');
	pg_assert_contains('ws_message_readable_rows($viewer, ', pg_test_function_source('ws_message_search'), 'the message search');
	pg_assert_contains('ws_message_readable_rows($viewer, ', pg_test_function_source('ws_palette_message_rows'), 'the palette\'s searches');
	pg_assert_contains('ws_channel_is_mailbox($channel) ||', pg_test_function_source('ws_api_channel_or_404'), 'no channel to an application');

	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$open = substr($actions, (int) strpos($actions, "case 'ws_channel_open':"), 900);

	pg_assert_contains('if (ws_channel_is_mailbox($channel)) {', $open, 'a room never opens as a channel');
	pg_assert_contains('go($ws_mail_room_url);', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/workspace.php'), 'its address leads to the E-mails screen');
}
