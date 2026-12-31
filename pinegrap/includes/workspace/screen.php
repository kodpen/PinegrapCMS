<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the screens hand to assets/js/workspace.js: the settings
 * block, every text the script shows (translated here, so the script holds
 * none), and the Workspace button the order, contact and product screens
 * carry.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * A text with numbered holes the script fills: {1}, {2}. {suffix:N} is the
 * English plural's ending of the count in hole N: it becomes {sN}, which the
 * script empties when that count is 1.
 *
 * @param string $string the English text with {var:N}
 * @param int    $holes
 * @return string
 */
function ws_js_template($string, $holes)
{
    $vars = array();
    $suffixes = array();

    for ($i = 1; $i <= $holes; $i++) {
        $vars[] = '{' . $i . '}';
        $suffixes[] = '{s' . $i . '}';
    }

    return lang(array('string' => $string, 'vars' => (count($vars) === 1) ? $vars[0] : $vars, 'suffix' => $suffixes));
}

/**
 * Every text the workspace script shows.
 *
 * @return array key => text
 */
function ws_js_strings()
{
    return array(
        'about_records'          => lang('Tagged records'),
        'add_here'               => lang('Add here'),
        'add_note'               => lang('Add a note'),
        'add_people'             => lang('Add people'),
        'add_people_confirm'     => lang('Add to the channel'),
        'add_plan_item'          => lang('Add to the plan'),
        'add_reaction'           => lang('Add a reaction'),
        'all_day'                => lang('All day'),
        // An application's one-line messages (workspace.js foldAppLines()).
        'apl_all'                => lang('Show every application line'),
        'apl_count'              => ws_js_template('{var:1} application lines', 1),
        'apl_fold'               => lang('Fold the lines'),
        'apl_folded'             => lang('Fold application lines'),
        'apl_hidden'             => lang('Hide application lines'),
        'apl_more'               => ws_js_template('+{var:1} line{suffix:1}', 1),
        'apl_one'                => lang('1 application line'),
        'all_departments'        => lang('All departments'),
        'all_items_done'         => lang('Every item is done.'),
        'all_tasks'              => lang('All tasks'),
        'archive'                => lang('Archive the channel'),
        'archived_channels'      => lang('Archived channels'),
        'archived_readonly'      => lang('This channel is archived. It can be read but not written in.'),
        'attach'                 => lang('Attach a file'),
        // The writing box's "+" on a phone and the lines of its sheet.
        'box_tools'              => lang('Tools'),
        'box_insert'             => lang('Insert'),
        'box_format'             => lang('Format'),
        'audit_bar'              => lang('You are reading this private channel for inspection. The members were told; you cannot write in it.'),
        'audit_confirm'          => ws_js_template('Open #{var:1} for inspection? A line saying you opened it is written into the channel and the log.', 1),
        'audit_help'             => lang('Private channels you are not a member of. Opening one leaves a line in the channel and in the log, so the members know.'),
        'audit_readonly'         => lang('Opened for inspection: reading only.'),
        'audit_row'              => ws_js_template('Owner: {var:1} · {var:2} member{suffix:2}', 2),
        'away'                   => lang('Away'),
        'board_empty'            => lang('Nobody to show. Add people to the team in the user settings.'),
        'bar_clear'              => lang('Clear'),
        'bar_filter'             => lang('Filter'),
        'bar_filter_count'       => ws_js_template('Filter, {var:1} set', 1),
        'bar_found_none'         => lang('Nothing found'),
        'bar_remove_filter'      => ws_js_template('Remove the filter: {var:1}', 1),
        'tasks_views'            => lang('Which tasks'),
        'tasks_found_none'       => lang('No task matches the filters or the search.'),
        'tasks_finished'         => ws_js_template('{var:1} finished tasks match', 1),
        'tasks_finished_one'     => lang('1 finished task matches'),
        'tasks_finished_show'    => lang('Show finished tasks'),
        'tasks_none_title'       => lang('No tasks'),
        'board_none_title'       => lang('Nobody on the board'),
        'board_found_none'       => lang('Nobody in this department is on the board.'),
        'board_span'             => lang('How many days'),
        'conflicts_count'        => ws_js_template('Clashes: {var:1}', 1),
        'calendar_shows'         => lang('What the calendar shows'),
        'cancel'                 => lang('Cancel'),
        'cannot_post'            => lang('You cannot write in this channel.'),
        'cell_title'             => ws_js_template('{var:1} h planned of {var:2} h', 2),
        'channel_created'        => lang('The channel was created.'),
        'channel_gone'           => lang('This channel is no longer open to you.'),
        'answer_only_you'        => lang('Only you can see this'),
        'channel_kind'           => lang('Who can see it'),
        'channel_list'           => ws_js_template('The list in #{var:1}, by {var:2}', 2),
        'channel_name'           => lang('Channel name'),
        'channel_name_help'      => lang('Short and plain: the customer, the project or the subject.'),
        'channel_saved'          => lang('The channel was saved.'),
        'channel_topic'          => lang('What it is about'),
        'channels'               => lang('Channels'),
        'channels_show'          => lang('Show the channel list'),
        'close'                  => lang('Close'),
        'closed_tasks'           => lang('Finished tasks'),
        'cmd_example'            => ws_js_template('e.g. {var:1}', 1),
        'cmd_extra_estimate'     => lang('How long it takes, like ~2h'),
        'cmd_extra_people'       => lang('Who does it: a person or a department'),
        'cmd_extra_priority'     => lang('How urgent it is, like !urgent'),
        'cmd_flow_meta'          => lang('Start this flow'),
        'cmd_flows'              => lang('Flows'),
        'cmd_keys'               => lang('Tab: write · ↑↓: choose · Esc: close'),
        'commands'               => lang('Slash commands'),
        'completed_on'           => ws_js_template('Finished {var:1}', 1),
        'composer_placeholder'   => ws_js_template('Write to #{var:1}', 1),
        'thread_composer_placeholder' => lang('Reply in the discussion'),
        'conflicts'              => lang('Clashes'),
        'conflicts_help'         => lang('People over their day, and work falling on somebody\'s leave, in the next two weeks.'),
        'conversations'          => lang('Conversations'),
        'create_anyway'          => lang('Create it anyway'),
        'create_channel'         => lang('Create the channel'),
        'create_task'            => lang('Create the task'),
        'created_by'             => ws_js_template('Created by {var:1}, {var:2}', 2),
        'customer'               => lang('Customer'),
        'customer_channel'       => lang('Customer channel'),
        'customer_channels'      => lang('Customer channels'),
        'customer_help'          => lang('A channel about a customer shows on the customer\'s card in the address book.'),
        'day_capacity'           => ws_js_template('{var:1} h a day', 1),
        'decision'               => lang('Decision'),
        'delete'                 => lang('Delete'),
        'delete_confirm'         => lang('Delete this message? It goes from the conversation without a trace.'),
        'delete_item_confirm'    => lang('Remove this item from the plan?'),
        'delete_note_confirm'    => lang('Delete this note?'),
        'department'             => lang('Department'),
        'dept_archived'          => lang('(archived)'),
        'description'            => lang('Description'),
        'description_help'       => lang('Lines that start with - [ ] become the task\'s checklist.'),
        'description_help_rich'  => lang('A checklist in the description (the list button, or lines that start with - [ ]) becomes the task\'s checklist.'),
        'add_item'               => lang('Add an item'),
        'add_item_placeholder'   => lang('Add an item to the list…'),
        'save_description_first' => lang('Save the change to the description first: the new item goes into it.'),
        'due_date'               => lang('Due'),
        'earlier_message'        => lang('An earlier message'),
        'edit'                   => lang('Edit'),
        'edit_channel'           => lang('Channel settings'),
        'cs_tab_general'         => lang('General'),
        'cs_tab_people'          => lang('People and agents'),
        'cs_tab_conversation'    => lang('The conversation'),
        'cs_tab_events'          => lang('Record events'),
        'cs_open'                => lang('Open the memory'),
        'edit_plan_item'         => lang('Plan item'),
        'edit_summary'           => lang('Edit the summary'),
        'audit_locked'           => lang('A member of staff is in this private channel. It cannot be opened for inspection.'),
        'edited'                 => lang('(edited)'),
        'editing_message'        => lang('Editing your message. Esc to stop.'),
        'emoji_activity'         => lang('Celebration and activities'),
        'emoji_food'             => lang('Food and drink'),
        'emoji_nature'           => lang('Nature'),
        'emoji_objects'          => lang('Objects'),
        'emoji_people'           => lang('People and hands'),
        'emoji_recent'           => lang('Recently used'),
        'emoji_smileys'          => lang('Smileys'),
        'emoji_symbols'          => lang('Symbols'),
        'emoji_travel'           => lang('Travel and places'),
        'emoji_search'           => lang('Search emoji'),
        'emoji_found'            => lang('Found'),
        'emoji_none'             => lang('No emoji matches that.'),
        'reaction_take_back'     => lang('Take back my reaction'),
        'end_date'               => lang('Last day'),
        'end_time'               => lang('End time'),
        'error_generic'          => lang('Something went wrong. Please try again.'),
        'error_no_answer'        => lang('The site did not answer. Check the connection and try again.'),
        'send_signed_out'        => lang('You are signed out, so the message was not sent. What you wrote stays in the box: sign in again, then send it.'),
        'estimate'               => lang('Estimate'),
        'estimate_help'          => ws_js_template('Left empty, {var:1} is counted.', 1),
        'estimate_hours'         => lang('Estimate (hours)'),
        'event_customer'         => lang('Customer (optional)'),
        'event_customer_clear'   => lang('Remove the customer'),
        'event_customer_help'    => lang('The contact the visit is with. The visit shows on that customer\'s card and history.'),
        'event_customer_hidden'  => lang('A customer you cannot open. It stays as it is.'),
        'event_customer_none'    => lang('No contact found.'),
        'event_title_help'       => lang('Left empty, the kind is used as the title.'),
        'event_where_company'    => lang('Added to the team plan; it shows on everyone\'s row.'),
        'event_where_dept'       => lang('Added to the team plan; it shows on the row of everyone in the department you choose.'),
        'event_where_people'     => lang('Added to the team plan; it shows on the rows of the people you choose.'),
        'file_too_large'         => ws_js_template('The file is larger than {var:1} MB.', 1),
        'first_day'              => lang('First day'),
        'go_to_message'          => lang('Go to the message'),
        'holiday'                => lang('Holiday'),
        'inbox'                  => lang('Inbox'),
        'inbox_empty'            => lang('Inbox zero - nothing is waiting for you.'),
        'insert'                 => lang('Insert a table, calculation, checklist or poll'),
        'insert_calc'            => lang('Calculation'),
        'insert_checklist'       => lang('Checklist'),
        'insert_emoji'           => lang('Insert an emoji'),
        'insert_table'           => lang('Table'),
        'invite_people'          => lang('Invite people'),
        'join'                   => lang('Join'),
        'kind'                   => lang('Kind'),
        'kind_private'           => lang('Private'),
        'kind_private_help'      => lang('Only the people invited see it. The owner can open it to everyone later.'),
        'kind_public'            => lang('Everyone in the team'),
        'kind_public_help'       => lang('Everyone in the team can find it, read it and join it.'),
        'leave_blocks'           => lang('Somebody on this task is away then. Only a lead or somebody with the team board can hand it over anyway.'),
        'leave_channel'          => lang('Leave the channel'),
        // The channel's export (workspace_channel_export.php).
        'chx_menu'               => lang('Export'),
        'chx_title'              => lang('Export the channel'),
        'chx_help'               => lang('What you see in the channel, oldest first, with its decisions and file list. Leave the dates empty for the whole current conversation; earlier versions are not in it.'),
        'chx_from'               => lang('First day'),
        'chx_to'                 => lang('Last day'),
        'chx_format'             => lang('Format'),
        'chx_markdown'           => lang('Markdown file'),
        'chx_print'              => lang('Print page (save as PDF)'),
        'chx_go'                 => lang('Export'),
        'chx_dates'              => lang('The first date comes after the last one.'),
        'leave_confirm'          => lang('Leave this channel? You can join it again at any time.'),
        'leave_private_confirm'  => lang('Leave this private channel? Only a member can bring you back.'),
        'legend_away'            => lang('On leave or a holiday'),
        'legend_full'            => lang('Nearly full'),
        'legend_ok'              => lang('Has room'),
        'legend_over'            => lang('Over the day'),
        'lighter_people'         => lang('Lighter that week:'),
        'list_hidden'            => lang('This list is in a channel you cannot open; it still counts towards the progress.'),
        'list_link_info'         => ws_js_template('The checklist in the channel becomes this task\'s list ({var:1} item{suffix:1}). Ticked in the channel or here, the progress of the task follows.', 1),
        'list_task_title'        => lang('Checklist'),
        'list_to_task'           => lang('Make the list a task'),
        'loading'                => lang('Loading…'),
        'script_missing'         => lang('A script of this screen did not load. Reload the page.'),
        'make_private'           => lang('Make it private'),
        'make_private_confirm'   => ws_js_template('Make this channel private? Its {var:1} members keep it; the rest of the team stops seeing it, what was written in it and the notes shared only here. Claude reads a private channel only if it is let in.', 1),
        'make_private_confirm_one' => lang('Make this channel private? Its 1 member keeps it; the rest of the team stops seeing it, what was written in it and the notes shared only here. Claude reads a private channel only if it is let in.'),
        'make_public'            => lang('Open it to everyone'),
        'make_public_confirm'    => lang('Open this channel to the whole team? Everything written in it so far becomes readable by everyone. Staff can make it private again, but what was read stays read.'),
        'mark_all_read'          => lang('Mark everything read'),
        'mark_decision'          => lang('Mark as a decision'),
        'mark_done'              => lang('Mark done'),
        'mark_note'              => lang('Keep as a note'),
        'mention_not_here'       => ws_js_template('Not in this channel: {var:1}', 1),
        'mention_invite'         => lang('Invite to the channel'),
        'mention_invite_help'    => lang('They are added to the channel and the mention reaches them.'),
        'mention_invited'        => ws_js_template('Added to the channel: {var:1}. The mention reached them.', 1),
        'marked_decision'        => lang('Kept as a decision.'),
        'marked_note'            => lang('Kept as a note.'),
        'members'                => lang('Members'),
        'channel_info'           => lang('Channel info'),
        'info_close'             => lang('Close the channel info'),
        'info_status'            => lang('Status'),
        'info_notify'            => lang('Notifications'),
        'info_time'              => lang('Time spent'),
        'info_time_line'         => ws_js_template('This month {var:1} · total {var:2}', 2),
        'notify_short_all'       => lang('Every message'),
        'notify_short_mentions'  => lang('When mentioned'),
        'notify_short_none'      => lang('Off'),
        'qh_title'               => lang('Quiet hours'),
        'qh_hint'                => lang('For all your channels. Phone and browser notifications wait until the quiet hours end; the inbox, the badge and e-mail notices do not change.'),
        'qh_from'                => lang('Start time'),
        'qh_to'                  => lang('End time'),
        'qh_off_days'            => lang('Also quiet on the days I do not work'),
        'qh_save'                => lang('Save'),
        'qh_clear'               => lang('Clear'),
        'qh_saved'               => lang('Quiet hours saved.'),
        'qh_cleared'             => lang('Quiet hours cleared.'),
        'channel_search'         => lang('Search in this channel'),
        'purpose'                => lang('Purpose'),
        'mention'                => lang('Mention someone'),
        'everyone_meta'          => lang('Everyone in the room but you'),
        'mention_flow_meta'      => lang('Starts this flow'),
        'message_deleted'        => lang('This message was deleted.'),
        'minutes_short'          => ws_js_template('{var:1} min', 1),
        'more'                   => lang('More'),
        // A message's grouped menu (workspace.js groupMessageMenu()).
        'menu_make'              => lang('Make of it'),
        'menu_back'              => lang('Back'),
        'move_anyway'            => lang('Move it anyway'),
        'move_despite'           => lang('Moving the task there causes these clashes:'),
        'mt_add'                 => lang('Add a task…'),
        'mt_add_hint'            => lang('Enter adds it to your tasks; Tab opens it in New task.'),
        'mt_add_label'           => lang('Add a task'),
        'mt_add_lost'            => ws_js_template('“{var:1}” was not added: {var:2}', 2),
        // My Tasks' layouts (workspace_my_tasks_board.js).
        'mt_layout'              => lang('List or board'),
        'mt_layout_board'        => lang('Board'),
        'mt_layout_list'         => lang('List'),
        'mt_move'                => lang('Move'),
        'mt_move_column'         => lang('Column'),
        'mt_move_q'              => ws_js_template('Move {var:1} to which column?', 1),
        'mt_move_to'             => lang('Move to…'),
        // A task opened to read in the task drawer (workspace_task_read.js).
        // The page's top: the chips, "Add" and "Add to the task"'s tiles.
        'tr_add'                 => lang('Add'),
        'tr_add_to_task'         => lang('Add to the task'),
        'tr_add_nothing'         => lang('The task holds everything it can.'),
        'tr_channel_fields'      => lang('This channel’s fields'),
        'tr_change_cover'        => lang('Change the cover'),
        'tr_due_add'             => lang('Due date'),
        'tr_labels_change'       => lang('Add or remove labels'),
        'tr_tile_assistant'      => lang('Hand to an assistant'),
        'tr_tile_checklist'      => lang('Checklist'),
        'tr_tile_dependency'     => lang('Dependency'),
        'tr_tile_file'           => lang('File'),
        'tr_tile_priority'       => lang('Priority'),
        'tr_tile_record'         => lang('Tagged record'),
        'tr_tile_reminder'       => lang('Reminder'),
        'tr_tile_start'          => lang('Start date'),
        'tr_approval'            => lang('Customer approval'),
        'tr_assistant'           => lang('Assistant'),
        'tr_back'                => lang('Back'),
        'tr_clear'               => lang('Clear'),
        'tr_discard'             => lang('Give up what you wrote in the description?'),
        'tr_draft_over'          => lang('The description was changed after you wrote this. Saving puts your words in its place.'),
        'tr_discard_yes'         => lang('Give up'),
        'tr_due_time'            => lang('Due time'),
        'tr_done'                => lang('Done'),
        'tr_estimate'            => lang('Estimate'),
        'tr_more_actions'        => lang('More actions'),
        'tr_next_month'          => lang('Next month'),
        'tr_next_week'           => lang('Next week'),
        'tr_quick_dates'         => lang('Quick dates'),
        'tr_tomorrow'            => lang('Tomorrow'),
        'tr_task_title'          => lang('Task title'),
        'tr_none'                => lang('None'),
        'tr_files'               => lang('Files'),
        'tr_cover'               => lang('Cover'),
        'tr_use_cover'           => lang('Use as cover'),
        // The task menu's cover and labels rows, the cover box and its toast
        // (workspace_task_cover.js), the Board card's "⋯".
        'cv_select'              => lang('Select a cover…'),
        'cv_choice_add'          => lang('Add'),
        'cv_choice_select'       => lang('Select'),
        'cv_no_pictures'         => lang('This task has no picture yet: Add one from this device.'),
        'cv_change'              => lang('Change the cover…'),
        'cv_labels'              => lang('Labels…'),
        'cv_title'               => lang('Cover'),
        'cv_none'                => lang('No cover'),
        'cv_rest'                => ws_js_template('{var:1} more in the task', 1),
        'cv_added'               => ws_js_template('Cover added to {var:1}', 1),
        'cv_changed'             => lang('Cover changed'),
        'cv_removed'             => lang('Cover removed'),
        'cv_hidden'              => lang('Covers are hidden: Filter › Show covers'),
        'cv_not_picture'         => lang('Choose a picture: jpg, png, gif, webp or avif.'),
        'cv_more'                => ws_js_template('More actions for {var:1}', 1),
        'cv_drop_cover'          => lang('Drop to make it the cover'),
        'cv_drop_file'           => lang('Drop to add the file'),
        'cv_file_added'          => ws_js_template('File added to {var:1}', 1),
        'cv_files_added'         => ws_js_template('Files added to {var:1}', 1),
        'cv_undo'                => lang('Undo'),
        // The menu's verb; the shared lang('Open') is the state word.
        'tr_file_open'           => lang('Open it'),
        'tr_file_menu'           => ws_js_template('What to do with {var:1}', 1),
        'tr_add_description'     => lang('Add a description…'),
        'tr_write_note'          => lang('Write a note…'),
        'tr_show_all'            => ws_js_template('Show all {var:1}', 1),
        'tr_part_of'             => ws_js_template('Part of {var:1}', 1),
        'tr_prev_month'          => lang('Previous month'),
        'tr_remind'              => lang('Remind'),
        'tr_repeat'              => lang('Repeat'),
        'tr_saved'               => lang('Saved'),
        'tr_search_people'       => lang('Search people'),
        'tr_status'              => lang('Status'),
        'tr_title_hint'          => lang('Enter saves · Esc gives up'),
        'mt_later'               => lang('Later'),
        'mt_no_date'             => lang('No date'),
        // My Tasks' group of the tasks that hold a notification, and the
        // accessible name of a row's unread dot.
        'mt_noticed'             => lang('With a notification'),
        'mt_notices'             => ws_js_template('{var:1} notification(s)', 1),
        'mt_overdue'             => lang('Overdue'),
        'mt_week'                => lang('This week'),
        'my_channels'            => lang('My channels'),
        'my_tasks'               => lang('My Tasks'),
        'new_channel'            => lang('New channel'),
        'new_poll'               => lang('New poll'),
        'edit_poll'              => lang('Edit the poll'),
        'new_task'               => lang('New task'),
        'next'                   => lang('Later days'),
        'no_archived'            => lang('No archived channels.'),
        'no_channel'             => lang('No channel'),
        'no_channels'            => lang('All quiet here - no channels yet.'),
        'no_conflicts'           => lang('No clashes in the next two weeks.'),
        'no_customer'            => lang('Not about a customer'),
        'decisions_older'        => lang('Show older decisions'),
        'no_decisions'           => lang('No decisions or notes yet. Any message can be kept as one from its menu.'),
        // An agent channel's Decisions tab and the channel form's Agent
        // channel switch (agent_channel.php).
        'dec_scope'              => lang('Which decisions'),
        'dec_scope_channel'      => lang('This channel'),
        'dec_scope_agents'       => lang('All agent channels'),
        'dec_in_channel'         => ws_js_template('In #{var:1}', 1),
        'agent_channel_label'    => lang('Agent channel'),
        'agent_channel_help'     => lang('Its decisions stay apart from the other channels\' decisions, and it reads the decisions of every agent channel. Only a manager of the channel may switch it.'),
        'no_department'          => lang('No department'),
        'no_files'               => lang('No files have been posted here yet.'),
        'no_messages'            => lang('No messages yet. Say what the channel is for.'),
        'no_notes'               => lang('No notes yet.'),
        'no_private_channels'    => lang('No private channels you are not in.'),
        'no_records'             => lang('No records tagged.'),
        'no_tasks'               => lang('All clear - no tasks here.'),
        'not_discussed'          => lang('Not talked about in any channel you can read.'),
        'not_estimated'          => lang('no estimate'),
        'not_joined'             => lang('You are reading this channel without being a member.'),
        'note'                   => lang('Note'),
        'note_placeholder'       => lang('Write a note… @ mentions someone, # tags a record'),
        'notes'                  => lang('Notes'),
        'notes_count'            => ws_js_template('{var:1} note{suffix:1}', 1),
        'files_count'            => ws_js_template('{var:1} file{suffix:1}', 1),
        'nothing_found'          => lang('Nothing found.'),
        'notify_all'             => lang('Tell me about every message'),
        'notify_mentions'        => lang('Only when I am mentioned'),
        'notify_none'            => lang('Never'),
        'ok'                     => lang('OK'),
        'older_messages'         => lang('Earlier messages'),
        'older_on_paper'         => lang('The conversation starts earlier: the messages before this one are not on this paper.'),
        'newer_messages'         => lang('Later messages'),
        'one_week'               => lang('1 week'),
        'only_me'                => lang('Only me'),
        'open'                   => lang('Go to the channel'),
        'open_for_audit'         => lang('Open for inspection'),
        'open_list_task'         => ws_js_template('Open the task: {var:1}', 1),
        'open_tasks'             => lang('Open tasks'),
        'other_channels'         => lang('Other channels'),
        'owner'                  => lang('Owner'),
        'people'                 => lang('Responsible people'),
        'people_help'            => lang('Everyone chosen is responsible for the task.'),
        'percent'                => ws_js_template('{var:1}%', 1),
        'not_workday'            => lang('Not a working day'),
        'person'                 => lang('Team member'),
        'pick_channel'           => lang('Choose a channel from the channel list, or create one.'),
        'plan_saved'             => lang('The plan was saved.'),
        // Under the hours of a plan that passes midnight (formParts.night()).
        'plan_next_day'          => ws_js_template('Ends the next day, {var:1}.', 1),
        'planning_board'         => lang('Planning Board'),
        'poll_add_option'        => lang('Add an option'),
        'poll_anonymous'         => lang('Anonymous'),
        'poll_anonymous_help'    => lang('Everyone sees the counts; nobody sees who voted for what. That is kept until the poll closes, and then no longer.'),
        'poll_anonymous_label'   => lang('Anonymous voting'),
        'poll_close'             => lang('Close the poll'),
        'poll_close_short'       => lang('Close'),
        'poll_close_confirm'     => lang('Close the poll now? The result is written into the channel.'),
        'poll_closed_on'         => ws_js_template('Closed {var:1}', 1),
        'poll_closes'            => ws_js_template('Closes {var:1}', 1),
        'poll_closes_help'       => lang('Left empty, it stays open until someone closes it.'),
        'poll_closes_label'      => lang('Closes on'),
        'poll_closes_time'       => lang('Closing time'),
        'poll_multiple'          => lang('Multiple choice'),
        'poll_multiple_help'     => lang('Each person may tick more than one option.'),
        'poll_multiple_label'    => lang('Allow more than one choice'),
        'poll_open'              => lang('Open until someone closes it'),
        'poll_option_n'          => ws_js_template('Option {var:1}', 1),
        'poll_options'           => lang('Options'),
        'poll_options_help'      => lang('Between 2 and 10. Enter moves to the next one.'),
        'poll_option_voted'      => lang('Somebody voted for this option, so it stays as it is.'),
        'poll_locked_voted'      => lang('Somebody has voted, so these two no longer change.'),
        'poll_question'          => lang('Question'),
        'poll_result'            => lang('See the result'),
        'poll_result_help'       => lang('When it closes, a clear winner is written into the channel as a decision and lands on the Decisions tab. A tie is left to the team.'),
        'poll_share'             => ws_js_template('{var:1} · {var:2}%', 2),
        'poll_title'             => lang('Poll'),
        // The agent question's box (agent_question.php).
        'aq_answered'            => lang('Answered'),
        'aq_answered_by'         => ws_js_template('{var:1} answered · {var:2}', 2),
        'aq_asks'                => ws_js_template('asks {var:1}', 1),
        'aq_choose_first'        => lang('Tick an answer or write your own first.'),
        'aq_click_answers'       => lang('The option you choose is the answer.'),
        'aq_earlier'             => lang('The earlier question'),
        'aq_only'                => ws_js_template('Only {var:1} can answer.', 1),
        'aq_taken_back_note'     => lang('The question was taken back.'),
        'aq_title'               => lang('Agent question'),
        'aq_waiting'             => lang('Not answered yet'),
        'poll_voters'            => ws_js_template('{var:1} people voted', 1),
        'poll_voters_one' => lang('1 person voted'),
        'poll_voters_split'      => ws_js_template('People: {var:1} · Agents: {var:2}', 2),
        'poll_withdraw'          => lang('Take back my vote'),
        // The poll box's option parts, take back and ask again.
        'poll_again_help'        => lang('The new poll goes to the end of the channel. This one is taken back if it is still open.'),
        'poll_ask_again'         => lang('Ask again'),
        'poll_asked_again'       => lang('Asked again'),
        'poll_earlier'           => lang('The earlier poll'),
        'poll_option_description' => lang('Description'),
        'poll_option_description_ph' => lang('A line under the option'),
        'poll_option_link_add'   => lang('Add a link'),
        'poll_option_link_label' => lang('Link text'),
        'poll_option_link_url'   => lang('Address (https://…)'),
        'poll_option_more'       => lang('Description, picture and links'),
        'poll_option_picture_choose' => lang('Choose a picture from this channel'),
        'poll_option_picture_none' => lang('No picture has been posted in this channel yet. Post it first, then choose it here.'),
        'poll_option_picture_remove' => lang('Remove the picture'),
        'poll_option_recommended' => lang('Mark it as recommended'),
        'poll_other_help'        => lang('People who choose it write their own answer.'),
        'poll_other_label'       => lang('Add an "Other" option'),
        'poll_other_placeholder' => lang('Write your own answer'),
        'poll_other_shown'       => lang('Your words are shown to everyone without your name.'),
        'poll_picture_open'      => ws_js_template('Open the picture of {var:1}', 1),
        'poll_question_picture_open' => lang('Open the question\'s picture'),
        'poll_pictures_count'    => ws_js_template('{var:1} pictures', 1),
        'poll_question_picture'  => lang('Question picture'),
        'poll_question_picture_help' => lang('One picture shown large beside the options. It is sent with the question and needs no message of its own.'),
        'poll_question_picture_upload' => lang('Upload a picture'),
        'poll_question_picture_locked' => lang('Somebody has answered, so the question keeps the picture it was asked with.'),
        'poll_recommended'       => lang('Recommended'),
        'poll_take_back'         => lang('Take back the poll'),
        'poll_take_back_confirm' => lang('Take this poll back? It stays in the channel greyed out, takes no more votes and writes no result.'),
        'poll_taken_back'        => lang('Taken back'),
        'poll_taken_back_note'   => lang('The asker took this poll back.'),
        'post_card_in'           => lang('Post the card in'),
        'presence_away'          => lang('Away'),
        'presence_offline'       => lang('Offline'),
        'presence_online'        => lang('Online'),
        'head_members'           => ws_js_template('{var:1} member{suffix:1}', 1),
        'head_online'            => ws_js_template('{var:1} online', 1),
        'preview_keys'           => lang('Enter: create · Esc: cancel'),
        'previous'               => lang('Earlier days'),
        'priority'               => lang('Task priority'),
        'private_channels_audit' => lang('Private channels'),
        'progress'               => lang('Progress'),
        'progress_text'          => ws_js_template('{var:1} of {var:2} item{suffix:2} · {var:3}%', 3),
        'react_with'             => ws_js_template('React with {var:1}', 1),
        'reacted_by'             => ws_js_template('{var:1} reacted with {var:2}', 2),
        'remove'                 => lang('Remove'),
        'member_remove_menu'     => lang('Remove from the channel'),
        'member_more'            => ws_js_template('More for {var:1}', 1),
        'make_owner'             => lang('Make the owner'),
        'make_owner_confirm'     => ws_js_template('Make {var:1} the owner of #{var:2}?', 2),
        'make_owner_stays'       => lang('The present owner stays a member of the channel.'),
        'reopen'                 => lang('Open it again'),
        'reply'                  => lang('Reply'),
        'replying_to'            => ws_js_template('Replying to {var:1}: {var:2}', 2),
        'save'                   => lang('Save'),
        'save_anyway'            => lang('Save it anyway'),
        'save_despite'           => lang('Saving the task like this causes these clashes:'),
        'scope_all'              => lang('Everyone'),
        'scope_company'          => lang('The whole company'),
        'scope_created'          => lang('Given by me'),
        'scope_department'       => lang('My departments'),
        'scope_dept'             => lang('A department'),
        'scope_mine'             => lang('Mine'),
        'scope_people'           => lang('Chosen people'),
        'search_contacts'        => lang('Search the address book'),
        'search_messages'        => lang('Search messages'),
        'search_records'         => lang('Search to tag a record'),
        'search_results'         => lang('Search results'),
        'search_tasks'           => lang('Search tasks'),
        'searching'              => lang('Searching…'),
        'send'                   => lang('Send'),
        'share'                  => lang('Share'),
        'share_in_channel'       => lang('Share in a channel'),
        'share_placeholder'      => lang('A line about it (optional)'),
        'shared'                 => lang('Shared in the channel.'),
        'show_in_conversation'   => lang('Show in the conversation'),
        'side_collapse'          => lang('Close the section'),
        'side_expand'            => lang('Open the section'),
        'sound_on'               => lang('Play a sound when something comes for me'),
        'sound_on_done'          => lang('A sound plays in this browser when something comes for you.'),
        'sound_off_done'         => lang('No sound plays any more when something comes for you.'),
        'start_date'             => lang('Starts'),
        'start_poll'             => lang('Start a poll'),
        'start_time'             => lang('Start time'),
        'summary_empty'          => lang('No summary yet. Write down what a newcomer to this channel should know first.'),
        'summary_help'           => lang('The plan, the people to call, the rules. @ and # tags work here too.'),
        'summary_saved'          => lang('The summary was saved.'),
        'tab_decisions'          => lang('Decisions'),
        'tab_files'              => lang('Files'),
        'tab_messages'           => lang('Messages'),
        'tab_summary'            => lang('Summary'),
        'tab_tasks'              => lang('Tasks'),
        'task_agents'            => lang('Agent channels'),
        'task_agents_help'       => lang('Only the tasks of agent channels; they are left out otherwise.'),
        // My Tasks', where the switch is on at first.
        'task_agents_mine_help'  => lang('Tasks of agent channels are shown with the others; switch off to leave them out.'),
        // The toast of a task made here that the list does not show.
        'task_made_open'         => lang('Open it'),
        'task_made_by'           => lang('Made by agents'),
        'task_made_by_all'       => lang('Made by anyone'),
        'task_made_by_people'    => lang('Made by people'),
        'task_made_by_apps'      => lang('Made by agents'),
        'task_status_filter'     => lang('Task status'),
        'tab_decisions_count'    => ws_js_template('Decisions and notes: {var:1}', 1),
        'tab_tasks_count'        => ws_js_template('{var:1} open task{suffix:1}', 1),
        'tab_summary_written'    => lang('The summary is written'),
        'table_column'           => ws_js_template('Column {var:1}', 1),
        'table_size'             => ws_js_template('{var:1} column{suffix:1} × {var:2} row{suffix:2}', 2),
        'tag_record'             => lang('Tag a record'),
        'task'                   => lang('Task'),
        'task_card_thread_note'  => lang('Posted in the channel it is made from, the card shows in this discussion too.'),
        'task_created'           => lang('The task was created.'),
        'task_from_item'         => lang('Make this item a task'),
        'task_from_message'      => lang('Make a task of it'),
        'task_own_list'          => lang('The task\'s own list'),
        'task_preview'           => lang('The task that will be created'),
        'task_saved'             => lang('The task was saved.'),
        'tasks'                  => lang('Tasks'),
        'title'                  => lang('Title'),
        'title_required'         => lang('Give the task a title.'),
        'today'                  => lang('Today'),
        'two_weeks'              => lang('2 weeks'),
        'unarchive'              => lang('Bring back from the archive'),
        'undated'                => ws_js_template('{var:1} undated', 1),
        'unmark'                 => lang('Make it a plain message'),
        'unmarked'               => lang('It is a plain message again.'),
        'uploading'              => lang('Uploading…'),
        // An attachment on its way (uploadCard() in workspace.js).
        'upload_cancel'          => lang('Cancel upload'),
        'upload_cancelled'       => lang('Upload cancelled.'),
        'upload_sent'            => ws_js_template('{var:1} of {var:2}', 2),
        'upload_too_large_server' => lang('The upload is larger than this server accepts in one request.'),
        'upload_leave'           => lang('A job is still running on this screen. If you leave now it stops where it is.'),
        'who'                    => lang('Who'),
        'workspace'              => lang('Workspace'),
        'workspace_settings'     => lang('Workspace Settings'),
        'wtables'                => lang('Data'),
        'all_types'              => lang('All'),
        'ref_kind'               => lang('Kind of record'),
        'type_to_search'         => lang('Type to search every kind of record, or pick one.'),
        // The # list of the writing boxes (drawPicker() in workspace.js).
        'hash_recent'            => lang('Recently tagged'),
        'hash_kinds'             => lang('Kinds'),
        'hash_blocks'            => lang('Titled blocks'),
        'hash_show_all'          => lang('Show all'),
        'hash_every_kind'        => lang('Search every kind'),
        'hash_nothing'           => ws_js_template('Nothing matches “{var:1}”.', 1),
        'hash_remove_kind'       => ws_js_template('Remove the kind: {var:1}', 1),
        'hash_back_kinds'        => lang('back to the kinds'),
        'hash_key_move'          => lang('to move'),
        'hash_key_choose'        => lang('to choose'),
        'hash_key_narrow'        => lang('to narrow to the kind'),
        'hash_key_close'         => lang('to close'),
        'busiest_channels'       => lang('Busiest channels'),
        'busiest_day'            => ws_js_template('Busiest day: {var:1} ({var:2} task{suffix:2}, {var:3} message{suffix:3})', 3),
        'channel_opened_by'      => ws_js_template('#{var:1} opened by {var:2}', 2),
        'chat_unavailable'       => lang('The chat is not available on this screen.'),
        'copied'                 => lang('Copied.'),
        'copy_link'              => lang('Copy the link'),
        'copy_number'            => lang('Copy the task number'),
        'duplicate_task'         => lang('Duplicate'),
        'task_delete_ask'        => lang('Delete this task?'),
        'task_delete_note'       => ws_js_template('It can be brought back for {var:1} days.', 1),
        'task_deleted'           => lang('Task deleted'),
        'task_undo'              => lang('Undo'),
        'task_restored'          => lang('Task restored'),
        'task_restore'           => lang('Restore'),
        'task_bin_view'          => lang('Deleted tasks'),
        'task_bin_empty'         => lang('No deleted tasks.'),
        'task_bin_by'            => ws_js_template('Deleted by {var:1}, {var:2}', 2),
        'task_bin_left'          => ws_js_template('{var:1} day{suffix:1} left', 1),
        'task_purge'             => lang('Delete for good'),
        'task_purge_ask'         => lang('Delete this task for good?'),
        'task_purge_note'        => lang('It cannot be brought back.'),
        'task_purged'            => lang('Task deleted for good'),
        'task_copy_note'         => ws_js_template('A copy of {var:1}. Its dates, notes and time spent are not copied.', 1),
        'copy_text'              => lang('Copy the text'),
        // A reader's highlights (assets/js/workspace_highlights.js).
        'hl_toolbar'             => lang('Highlight'),
        'hl_for_everyone'        => lang('For everyone'),
        'hl_bar_everyone'        => lang('Highlight for everyone'),
        'hl_bar_everyone_hint'   => lang('Everyone who can read this message sees the highlight. Nobody is notified.'),
        'hl_bar_me'              => lang('Highlight for me'),
        'hl_bar_sentence'        => ws_js_template('Highlight for {var:1}', 1),
        'hl_bar_word_everyone'   => lang('everyone'),
        'hl_bar_word_me'         => lang('me'),
        'hl_bar_me_hint'         => lang('Only you see this highlight.'),
        'hl_only_you'            => lang('Only you'),
        'hl_shorter'             => lang('Select a shorter part'),
        'hl_card'                => lang('Highlights'),
        'hl_add_note'            => lang('Add a note'),
        'hl_edit_note'           => lang('Edit note'),
        'hl_note'                => lang('Note'),
        'hl_remove'              => lang('Remove'),
        'hl_save'                => lang('Save'),
        'hl_cancel'              => lang('Cancel'),
        'hl_mine'                => lang('My highlights'),
        'hl_mine_all'            => lang('All'),
        'hl_mine_everyone'       => lang('Everyone'),
        'hl_mine_only_me'        => lang('Only me'),
        'hl_mine_more'           => lang('Show more'),
        'hl_mine_select_all'     => lang('Select all'),
        'hl_mine_pick'           => lang('Select this highlight'),
        'hl_mine_remove'         => ws_js_template('Remove ({var:1})', 1),
        'hl_mine_confirm'        => ws_js_template('Remove {var:1} highlight{suffix:1}? The ones everyone sees disappear for everyone.', 1),
        'hl_mine_removed'        => ws_js_template('{var:1} highlight{suffix:1} removed.', 1),
        'hl_mine_kept'           => ws_js_template('{var:1} could not be removed: you can no longer react in that conversation.', 1),
        'hl_mine_empty'          => lang('No highlights yet. Select text in a message and press Highlight.'),
        'hl_mine_none_here'      => lang('No highlights in this list.'),
        // Translate on a message (assets/js/workspace_translate.js).
        'tr_translate'           => lang('Translate'),
        'tr_mark'                => ws_js_template('Translated from {var:1}', 1),
        'tr_show_original'       => lang('Show original'),
        'tr_show_translation'    => lang('Show translation'),
        'tr_working'             => lang('Translating…'),
        'tr_preparing'           => lang('The browser is preparing this language; it does so once.'),
        'tr_preparing_percent'   => ws_js_template('The browser is preparing this language: {var:1}%', 1),
        'tr_same'                => ws_js_template('This message is already in {var:1}.', 1),
        'tr_unknown'             => lang('The browser could not tell the language of this message.'),
        'tr_unavailable'         => ws_js_template('The browser cannot translate from {var:1}.', 1),
        'tr_failed'              => lang('The message could not be translated.'),
        'tr_nothing'             => lang('This message has no text to translate.'),
        'erp_quote_copy'         => lang('Copy as a new sales quote'),
        'sales_quote_new'        => lang('New sales quote'),
        'copy_all'               => lang('Copy all'),
        'copy_refused'           => lang('The browser did not let the text be copied. Select it and copy it from here.'),
        'copy_select_help'       => lang('Press and hold to select the part you need, then copy it.'),
        'select_text'            => lang('Select the text'),
        'direct_message'         => lang('Send a direct message'),
        'direct_message_to'      => ws_js_template('Message {var:1}', 1),
        'documents'              => lang('Documents'),
        'download'               => lang('Download'),
        'drop_here'              => ws_js_template('Drop the files to add them to the message in #{var:1}', 1),
        'drop_rules'             => lang('What the file manager takes: no PHP, .htaccess, web.config, shell scripts or programs.'),
        'everyone'               => lang('Everyone'),
        'fig_channels'           => lang('channels opened'),
        'fig_done'               => lang('done'),
        'fig_messages'           => lang('messages'),
        'fig_open'               => lang('open'),
        'fig_overdue'            => lang('late'),
        'fig_tasks'              => lang('tasks'),
        // A note's picture whose file does not load (workspace.js).
        'media_missing'          => lang('This file is not available.'),
        'file_too_large_named'   => ws_js_template('{var:1} is larger than {var:2} MB.', 2),
        // A file put in the writing box: refused when it is added, the chip
        // of one waiting for Send, the strip of them.
        'file_refused_named'     => ws_js_template('Sorry, {var:1} was not accepted. Files of that type cannot be uploaded here.', 1),
        'file_refused_macro'     => ws_js_template('Sorry, {var:1} was not accepted. Office files with macros cannot be added here; save it without macros (.docx, .xlsx or .pptx) and try again.', 1),
        'wait_remove'            => ws_js_template('Take {var:1} out of the message', 1),
        'wait_files'             => lang('Files to send with the message'),
        'sm_no_files'            => lang('A file cannot be sent later. Send it now, or take it out of the message first.'),
        'give_task'              => lang('Give a task'),
        'hand_to'                => ws_js_template('Hand over to {var:1}', 1),
        'images'                 => lang('Pictures'),
        'least_tasks'            => lang('Least work'),
        'mark_leave_day'         => lang('Mark the day as leave'),
        'mark_leave_day_of'      => ws_js_template('Mark the day as leave: {var:1}', 1),
        'mark_leave_day_mine'    => lang('Mark the day as my leave'),
        'mark_waiting'           => lang('Mark as waiting'),
        'messages_count'         => ws_js_template('{var:1} message{suffix:1}', 1),
        'month_in_figures'       => lang('The month in figures'),
        // The bar's button that folds the Work Calendar's side column.
        'cal_figures'            => lang('Figures'),
        'cal_figures_hide'       => lang('Hide the figures and widen the calendar'),
        'cal_figures_show'       => lang('Show the month in figures beside the calendar'),
        'more_count'             => ws_js_template('+{var:1} more', 1),
        'most_tasks'             => lang('Most work'),
        'new_task_about'         => lang('New task about it'),
        'new_task_here'          => lang('New task for this day'),
        'next_month'             => lang('Next month'),
        'open_board_week'        => lang('Open the week on the board'),
        'open_file'              => lang('Open the file'),
        'open_in_new_tab'        => lang('Open in a new tab'),
        'open_channel'           => lang('Open the channel'),
        'open_record'            => lang('Open the record'),
        'open_task'              => lang('Open task'),
        'people_this_month'      => lang('People this month'),
        // The people picker (workspace.js peoplePicker()).
        'pp_clear'               => lang('Clear the search'),
        'pp_more'                => ws_js_template('+{var:1} more', 1),
        'pp_none'                => ws_js_template('Nobody matches "{var:1}".', 1),
        'pp_search'              => lang('Search people'),
        'pp_selected'            => ws_js_template('{var:1} selected', 1),
        'pp_take_out'            => ws_js_template('Take out {var:1}', 1),
        'person_left'            => lang('Not in the team'),
        'person_figures'         => ws_js_template('{var:1} done · {var:2} open · {var:3} late · {var:4}', 4),
        'pin'                    => lang('Pin to the top'),
        'pinned'                 => lang('Pinned'),
        'pinned_done'            => lang('Pinned to the top.'),
        'plan_items'             => lang('Plan items'),
        'postpone_day'           => lang('Put off by a day'),
        'postpone_week'          => lang('Put off by a week'),
        'preview'                => lang('Preview'),
        'previous_month'         => lang('Previous month'),
        'record_workspace'       => lang('Where else it came up'),
        'show_day'               => lang('Show the day'),
        'start_work'             => lang('Start work'),
        'task_count'             => ws_js_template('{var:1} task{suffix:1}', 1),
        'task_span'              => ws_js_template('From {var:1} to {var:2}', 2),
        'jump_to_end'            => lang('Go to the newest message'),
        'all_priorities'         => lang('All priorities'),
        'priority_hot'           => lang('Urgent and high'),
        'urgent_soon'            => lang('Pressing, coming up'),
        'urgent_soon_help'       => lang('Urgent and high priority tasks due within a week, the overdue ones included.'),
        'home_tasks_hot'         => ws_js_template('{var:1} pressing', 1),
        'reply_go_to'            => lang('Show the message this answers'),
        'seen_by'                => lang('Who has seen it'),
        'mark_unread'            => lang('Mark as unread'),
        'delete_which'           => lang('Delete this message?'),
        'delete_for_me'          => lang('Delete for me'),
        'delete_for_me_help'     => lang('It goes from your view only; the others still see it.'),
        'delete_for_me_confirm'  => lang('Delete this message from your view? The others still see it.'),
        'delete_for_everyone'    => lang('Delete for everyone'),
        'delete_for_everyone_help' => lang('It goes from the conversation for everyone, without a trace.'),
        // A delete for everyone after somebody else wrote (ws_message_delete_traces()).
        'delete_trace'           => lang('Somebody wrote after this message: a line saying it was deleted stays in its place.'),
        'seen_by_read'           => lang('Seen'),
        'seen_by_not_yet'        => lang('Not seen yet'),
        'seen_by_none'           => lang('Nobody has seen it yet.'),
        'seen_by_everyone'       => lang('Everyone in the channel has seen it.'),
        'seen_by_alone'          => lang('Nobody but the writer is in this channel.'),
        'seen_by_help'           => lang('Counted among the members of the channel: seen means the conversation was open on their screen as far as this message.'),
        'seen_by_quiet'          => ws_js_template('Not woken by this message: {var:1}', 1),
        'seen_by_agents_help'    => lang('An agent counts as seen once it took or answered the request this message woke it with, or answered or reacted under it.'),
        'edited_at'              => ws_js_template('Edited {var:1}', 1),
        'channel_settings'       => lang('Channel settings'),
        'channel_manage_denied'  => lang('Only the owner of the channel can change it.'),
        'jump_new_count'         => ws_js_template('{var:1} new message{suffix:1} below', 1),
        'their_board'            => lang('Their week on the board'),
        'edit_user'              => lang('Edit the user'),
        'edit_user_title'        => ws_js_template('Open the account of {var:1}', 1),
        'their_calendar'         => lang('Their month'),
        'this_month'             => lang('This month'),
        'unassigned_count'       => ws_js_template('{var:1} tasks have nobody on them.', 1),
        'unassigned_count_one' => lang('1 task has nobody on it.'),
        'unpin'                  => lang('Unpin'),
        'unpinned_done'          => lang('Unpinned.'),
        'uploading_count'        => ws_js_template('Uploading {var:1} of {var:2}…', 2),
        // A message whose file was deleted for good.
        'file_gone'              => lang('This file was deleted.'),
        // Files sent together (ws_file_groups.php).
        'group_files'            => ws_js_template('{var:1} file{suffix:1}', 1),
        'group_more_files'       => ws_js_template('{var:1} more file{suffix:1}', 1),
        'group_file_delete'      => lang('Delete this file'),
        'group_file_delete_confirm' => ws_js_template('Delete {var:1}? It is taken out of the message alone.', 1),
        'group_delete_confirm'   => ws_js_template('Delete this message and its {var:1} file{suffix:1}?', 1),
        'videos'                 => lang('Videos'),
        // A video's frame in a message, a group and the Files tab (video_frame.php).
        'video_play'             => ws_js_template('Play {var:1}', 1),
        'video_length'           => ws_js_template('Length: {var:1}', 1),
        'video_hour'             => lang('1 hour'),
        'video_hours'            => ws_js_template('{var:1} hours', 1),
        'video_minute'           => lang('1 minute'),
        'video_minutes'          => ws_js_template('{var:1} minutes', 1),
        'video_second'           => lang('1 second'),
        'video_seconds'          => ws_js_template('{var:1} seconds', 1),
        'voice_and_audio'        => lang('Voice messages and audio'),
        'view_image'             => lang('View the picture'),
        'who_carries'            => lang('Who carries the work'),
        'work_calendar'          => lang('Work Calendar'),
        'brief_recap'            => lang('Sum up what I missed'),
        'catchup_go'             => lang('Go to new messages'),
        'new_line_one'           => lang('New · 1 message'),
        'new_line'               => ws_js_template('New · {var:1} messages', 1),
        'catchup_mention'        => lang('Go to where you were mentioned'),
        'catchup_mention_one'    => lang('a mention'),
        'catchup_mentions'       => ws_js_template('{var:1} mentions', 1),
        'catchup_tasks'          => lang('Overdue tasks'),
        'brief_recap_wait'       => lang('Pinegrap AI is reading…'),
        'brief_recap_by'         => lang('Summed up by Pinegrap AI'),
        'replies_title'          => lang('Saved replies'),
        'replies_none'           => lang('You have no saved replies yet. Save a text you often write, then type ; and its shortcut in a message to put it in.'),
        'replies_not_ready'      => lang('The database has to be updated first.'),
        'reply_new'              => lang('New saved reply'),
        'replies_mine'           => lang('Your replies'),
        'replies_team'           => lang('Team'),
        'replies_team_none'      => lang('The team has no saved replies yet. Every member can put in what you save here.'),
        'replies_team_none_read' => lang('The team has no saved replies yet.'),
        'reply_new_team'         => lang('New team reply'),
        'reply_team_help'        => lang('A team reply is offered to every member of the workspace.'),
        'reply_use'              => lang('Put into the message'),
        'reply_shortcut'         => lang('Shortcut'),
        'reply_shortcut_help'    => lang('One word typed after ; in the message box, such as ;thanks.'),
        'reply_body'             => lang('Text'),
        'reply_body_help'        => lang('{customer} and {order} are filled with the channel\'s customer and their latest order when the reply is put in.'),
        'reply_delete_ask'       => ws_js_template('Delete the saved reply {var:1}?', 1),
        'reply_deleted'          => lang('Deleted.'),
        'saved'                  => lang('Saved.'),
    );
}

/**
 * The texts of the writing box and its design windows
 * (assets/js/workspace_editor.js).
 *
 * @return array key => text
 */
function ws_editor_js_strings()
{
    return array(
        'add_column'                => lang('Add a column'),
        'add_item'                  => lang('Add an item'),
        'add_row'                   => lang('Add a row'),
        'align_center'              => lang('Align center'),
        'align_left'                => lang('Align left'),
        'align_right'               => lang('Align right'),
        'block_checklist'           => ws_js_template('Checklist · {var:1} item{suffix:1}', 1),
        'block_code'                => ws_js_template('Code · {var:1} line{suffix:1}', 1),
        'block_edit'                => lang('Click to edit'),
        'block_remove'              => lang('Remove from the message'),
        'block_remove_note'         => lang('Remove from the note'),
        'block_table'               => ws_js_template('Table · {var:1} column{suffix:1}, {var:2} row{suffix:2}', 2),
        'checklist_count'           => ws_js_template('{var:1} list items', 1),
        'checklist_count_one'       => ws_js_template('{var:1} list item', 1),
        'checklist_hint'            => lang('Enter starts the next item; Backspace on an empty item removes it.'),
        'code_language'             => lang('Code language'),
        'code_language_placeholder' => lang('e.g. php, sql, js'),
        'code_placeholder'          => lang('Paste or write the code here'),
        'col_left'                  => lang('Insert a column on the left'),
        'col_right'                 => lang('Insert a column on the right'),
        'delete_column'             => lang('Delete the column'),
        'delete_row'                => lang('Delete the row'),
        'designer_checklist'        => lang('Design a checklist'),
        'designer_code'             => lang('Share code'),
        'designer_table'            => lang('Design a table'),
        'emoji_suggest'             => lang('Matching emoji'),
        'find_and_replace'          => lang('Find and replace'),
        'find_case'                 => lang('Match case'),
        'find_channel'              => lang('Search in this channel'),
        'find_close'                => lang('Close find'),
        'find_count'                => ws_js_template('{var:1} of {var:2}', 2),
        'find_in_channel'           => ws_js_template('Search in #{var:1}', 1),
        'find_next'                 => lang('Go to the next match'),
        'find_none'                 => lang('No matches'),
        'find_prev'                 => lang('Go to the previous match'),
        'find_replace'              => lang('Replace'),
        'find_replace_all'          => lang('Replace all'),
        'find_replace_with'         => lang('Replace with this'),
        'find_title'                => lang('Find in the text'),
        'fmt_bold'                  => lang('Bold'),
        'fmt_code'                  => lang('Code'),
        'fmt_italic'                => lang('Italic'),
        'fmt_link'                  => lang('Link'),
        'fmt_strike'                => lang('Strikethrough'),
        'fmt_highlight'             => lang('Highlight'),
        'insert_code'               => lang('Code block'),
        'insert_to_message'         => lang('Add to the message'),
        'item_done'                 => lang('Mark as done'),
        'item_placeholder'          => lang('What needs doing?'),
        'keys_autoformat'           => lang('Format as you type'),
        'keys_autoformat_help'      => lang('==words== becomes a highlight; "- ", "1. " or "> " at the start of a line becomes a list or a quote. Ctrl+Z gives back what you typed.'),
        'keys_close'                => lang('Close'),
        'keys_newline'              => lang('New line'),
        'keys_redo'                 => lang('Redo'),
        'keys_send'                 => lang('Send the message'),
        'keys_title'                => lang('Keyboard shortcuts'),
        'keys_undo'                 => lang('Undo'),
        'link_invalid'              => lang('Only http, https and mailto addresses can be linked.'),
        'link_open'                 => lang('Open the link'),
        'link_placeholder'          => lang('Paste or type the address'),
        'link_remove'               => lang('Remove the link'),
        'link_save'                 => lang('Apply the link'),
        'link_text'                 => lang('Text to show (the address when left empty)'),
        'move_down'                 => lang('Move down'),
        'move_left'                 => lang('Move left'),
        'move_right'                => lang('Move right'),
        'move_up'                   => lang('Move up'),
        'row_above'                 => lang('Insert a row above'),
        'row_below'                 => lang('Insert a row below'),
        // The table window: its head's name and size, the bar, the status
        // line under the grid, the menus of a column's letter and a row's
        // number.
        'table_untitled'            => lang('Untitled table'),
        'table_size'                => ws_js_template('{var:1} column{suffix:1} × {var:2} row{suffix:2}', 2),
        'table_size_one_column'     => ws_js_template('{var:1} column × {var:2} row{suffix:2}', 2),
        'table_tools'               => lang('Table tools'),
        'table_alignment'           => lang('Alignment'),
        'table_status'              => ws_js_template('Choose a cell and type; Enter keeps it, Esc takes it back, Tab goes to the next cell. · To add, delete, move or align, click a row\'s number or a column\'s letter. · A cell that starts with = is worked out: =B2*C2, =SUM(D2:D5), IF; the names of the calculations in the same text work too (=B2*Rate). · The header is row 1. At most {var:1} columns, {var:2} rows.', 2),
        'table_column_menu'         => ws_js_template('Column {var:1}: insert, delete, move or align', 1),
        'table_row_menu'            => ws_js_template('Row {var:1}: insert, delete or move', 1),
        'table_head_row'            => lang('Row 1: the header row'),
        'table_paste_cut'           => ws_js_template('Some pasted cells did not fit and were left out: a table holds at most {var:1} columns and {var:2} rows.', 2),
        'table_delete_column_named' => ws_js_template('Delete column {var:1}', 1),
        'table_delete_row_named'    => ws_js_template('Delete row {var:1}', 1),
        'table_formula_bar'         => lang('The formula or the value of the cell'),
        'insert_to_note'            => lang('Add to the note'),
        'insert_to_text'            => lang('Add to the text'),
        'block_calc'                => ws_js_template('Calculation · {var:1} line(s)', 1),
        'designer_calc'             => lang('Calculation'),
        'calc_placeholder'          => lang('Total = Rent + Dues'),
        'calc_untitled'             => lang('Untitled calculation'),
        'calc_lines'                => ws_js_template('{var:1} lines', 1),
        'calc_lines_one'            => ws_js_template('{var:1} line', 1),
        'calc_hint'                 => lang('One value a line, as "Name = expression"; a later line may use the names above it, and the tables of the same text may use them too. "Name:" starts a group whose name is the total of the lines under it, up to a blank line. A line starting with _ is worked out but not shown.'),
        'calc_template'             => lang('Template'),
        'calc_functions'            => lang('Functions'),
        'calc_add'                  => lang('Add'),
        'calc_subtract'             => lang('Subtract'),
        'calc_multiply'             => lang('Multiply'),
        'calc_divide'               => lang('Divide'),
        'calc_percent'              => lang('Percent'),
        'calc_brackets'             => lang('Brackets'),
        'calc_group'                => lang('Group'),
        'calc_group_help'           => lang('A group around the selected lines: its name becomes their total'),
        'calc_group_name'           => lang('Group'),
        'calc_hide'                 => lang('Hide'),
        'calc_hide_help'            => lang('Worked out but not shown (a _ at the start of the line)'),
        'calc_gap'                  => lang('Blank line'),
        'calc_gap_help'             => lang('A gap in the table; it also ends a group'),
        'calc_remark'               => lang('Remark'),
        'calc_remark_help'          => lang('A line of words (# at the start)'),
        'calc_decimals'             => lang('Decimals'),
        'calc_decimals_auto'        => lang('Automatic'),
        'calc_unit'                 => lang('Unit'),
        'calc_unit_placeholder'     => lang('e.g. ₺, kg'),
        'calc_names'                => lang('Names'),
        'calc_live_try'             => lang('Another figure'),
        'calc_live_reset'           => lang('Reset'),
        'calc_live_note'            => lang('The figures you change are only for you to see and are not saved.'),
        'table_fx_col_sum'          => lang('Total of the column above'),
        'table_fx_col_avg'          => lang('Average of the column above'),
        'table_fx_col_max'          => lang('Largest in the column above'),
        'table_fx_col_min'          => lang('Smallest in the column above'),
        'table_fx_row_sum'          => lang('Total of the row to the left'),
        'table_fx_mul'              => lang('The two cells to the left multiplied'),
        'table_fx_diff'             => lang('The difference of the two cells to the left'),
        'table_fx_change'           => lang('Change between the two cells to the left (%)'),
        'table_fx_add_pct'          => lang('The cell to the left plus a percentage (VAT)'),
        'table_fx_discount'         => lang('The cell to the left less a discount'),
        'table_fx_share'            => lang('Share of the column total (%)'),
        'table_fx_if'               => lang('A condition (IF)'),
        'table_total_row'           => lang('Add a total row'),
        'table_total'               => lang('Total'),
        'table_fill_down'           => lang('Copy the formula to the cells below'),
        'update_block'              => lang('Update'),
        // The rows of tools under a box (PGWsEditor.toolbar()).
        'tool_bar'                  => lang('Text tools'),
        'tool_bar_message'          => lang('Message tools'),
        'tool_bar_note'             => lang('Note tools'),
        'tool_undo'                 => lang('Undo (Ctrl+Z)'),
        'tool_redo'                 => lang('Redo (Ctrl+Y)'),
        'tool_bold'                 => lang('Bold (Ctrl+B)'),
        'tool_italic'               => lang('Italic (Ctrl+I)'),
        'tool_strike'               => lang('Strikethrough (Ctrl+Shift+X)'),
        'tool_highlight'            => lang('Highlight (Ctrl+Shift+H)'),
        'tool_code'                 => lang('Code (Ctrl+E)'),
        'tool_link'                 => lang('Link (Ctrl+K)'),
        'tool_bullets'              => lang('Bulleted list'),
        'tool_numbers'              => lang('Numbered list'),
        'tool_quote'                => lang('Quote'),
        'tool_heading1'             => lang('Heading 1 (# at a line\'s start)'),
        'tool_heading2'             => lang('Heading 2 (## at a line\'s start)'),
        'tool_heading3'             => lang('Heading 3 (### at a line\'s start)'),
        'tool_rule'                 => lang('Divider line'),
        'tool_checklist'            => lang('Checklist'),
        'tool_table'                => lang('Table'),
        'tool_calc'                 => lang('Calculation'),
        'tool_codeblock'            => lang('Code block'),
        // The composer's "Aa" switch to its expanded box, and the hint
        // under it there.
        'tool_expand'               => lang('Larger box: Enter for a new line, Ctrl+Enter sends'),
        'tool_expand_hint'          => lang('@ someone · # a record · / a command · Ctrl+Enter to send'),
        'slash_inserts'             => lang('Insert into the note'),
        // The composer's length meter near WS_MESSAGE_MAX, spoken to screen
        // readers, and the server's own refusal past it.
        'meter_near'                => ws_js_template('{var:1} character{suffix:1} left', 1),
        'meter_over'                => ws_js_template('{var:1} character{suffix:1} over the limit of {var:2}', 2),
        'msg_too_long'              => ws_js_template('A message can be at most {var:1} characters long.', 1),
        // The composer's "Rewrite with AI" (the ai_write panel action).
        'tool_ai_rewrite'           => lang('Rewrite with AI'),
        // A window in which something is made (a block window, "Add a
        // table", "Write a note") asks before a close drops its changes.
        'window_close_unsaved'      => lang('Close without saving? What you changed in this window is lost.'),
        'window_close_discard'      => lang('Discard the changes'),
    );
}

/**
 * The Monday the board opens on: this week, or the week of ?from= (a plan
 * item's tag links there).
 *
 * @return string Y-m-d
 */
function ws_screen_board_from()
{
    $asked = (string) ($_GET['from'] ?? '');
    $time = preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $asked) ? strtotime($asked . ' 12:00:00') : false;

    if ($time === false) {
        $time = time();
    }

    // The week the day falls in, from its Monday.
    return date('Y-m-d', strtotime('monday this week', $time));
}

/**
 * The model that rewrites a message in the composer of the channel screen,
 * '' where the screen has no composer, the site writes no drafts or the
 * viewer's "May use assistants" is off (ws_user_may_use_assistants(), the
 * switch ai_write's gate asks too).
 *
 * @param string $mode
 * @param array  $viewer
 * @return string pinegrap | browser | ''
 */
function ws_screen_ai_rewrite($mode, $viewer)
{
    if (($mode !== 'channels') || !function_exists('pg_ai_write_engine') || !ws_user_may_use_assistants($viewer)) {
        return '';
    }

    return pg_ai_write_engine();
}

/**
 * What the script is told when a screen opens.
 *
 * @param array  $viewer
 * @param string $mode  channels | tasks | board | calendar | timeline | notes | flows | record
 * @param array  $extra merged in (open_channel, ...)
 * @return array
 */
function ws_screen_config($viewer, $mode, $extra = array())
{
    // Whether a note can be brought in from Notion or OneNote: two files that
    // bootstrap.php leaves to the screens that ask.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_notion.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_onenote.php');

    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';

    // The estimate hint quotes the default the board counts for a task
    // nobody estimated.
    $strings = ws_js_strings();
    $strings['estimate_help'] = str_replace('{1}', ws_minutes_label(WS_DEFAULT_TASK_MINUTES), $strings['estimate_help']);

    // The writing box and its design windows (assets/js/workspace_editor.js).
    $strings = array_merge($strings, ws_editor_js_strings());

    // Direct messages in the channel view (includes/workspace/direct.php).
    if (function_exists('ws_direct_js_strings')) {
        $strings = array_merge($strings, ws_direct_js_strings());
    }

    // The typing line above the writing box (includes/workspace/typing.php).
    $strings = array_merge($strings, ws_typing_js_strings());

    if (function_exists('ws_talk_side_js_strings')) {
        $strings = array_merge($strings, ws_talk_side_js_strings());
    }

    // The repeat field in the task drawer (assets/js/workspace_recurrence.js).
    if (function_exists('ws_recurrence_js_strings')) {
        $strings = array_merge($strings, ws_recurrence_js_strings());
    }

    // Asking Claude in a channel (includes/workspace/claude.php).
    if (function_exists('ws_claude_js_strings')) {
        $strings = array_merge($strings, ws_claude_js_strings());
    }

    // Asking Pinegrap AI (includes/workspace/ai.php).
    if (function_exists('ws_ai_js_strings')) {
        $strings = array_merge($strings, ws_ai_js_strings());
    }

    // Asking an MCP server by its alias (includes/workspace/mcp_ask.php).
    if (function_exists('ws_mcp_js_strings')) {
        $strings = array_merge($strings, ws_mcp_js_strings());
    }

    // Page changes the assistants propose (includes/designer_ai.php).
    if (function_exists('ws_design_ai') && ws_design_ai()) {
        $strings = array_merge($strings, pg_design_ai_ws_strings());
    }

    // The tour of the channel screen (includes/workspace/tour.php).
    if (function_exists('ws_tour_js_strings')) {
        $strings = array_merge($strings, ws_tour_js_strings());
    }

    // The time and e-mail reminder box of the task drawer (reminders.php).
    if (function_exists('ws_task_reminders_js_strings')) {
        $strings = array_merge($strings, ws_task_reminders_js_strings());
    }

    // Talking with a guest (guests.php).
    if (function_exists('ws_guests_js_strings')) {
        $strings = array_merge($strings, ws_guests_js_strings());
    }

    // The decision timeline (includes/workspace/timeline.php).
    if (function_exists('ws_timeline_js_strings')) {
        $strings = array_merge($strings, ws_timeline_js_strings());
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/home.php');

    // The overview and the sidebar's groups (includes/workspace/home.php).
    $strings = array_merge($strings, ws_home_js_strings());

    // Personal notes (includes/workspace/notes.php) and the windows that edit
    // a file of a conversation (includes/workspace/file_edits.php).
    if (function_exists('ws_notes_js_strings')) {
        $strings = array_merge($strings, ws_notes_js_strings());
    }

    // A channel's Data table card in the conversation (wtable_card.php).
    if (function_exists('ws_wtable_card_js_strings')) {
        $strings = array_merge($strings, ws_wtable_card_js_strings(), ws_wtable_window_js_strings());
    }

    // The notes lock on the My Notes screen (note_lock_screen.php).
    if (function_exists('ws_note_lock_js_strings')) {
        $strings = array_merge($strings, ws_note_lock_js_strings());
    }

    if (function_exists('ws_file_edit_js_strings')) {
        $strings = array_merge($strings, ws_file_edit_js_strings());
    }

    // New canvas in a channel and in a note (includes/workspace/canvas.php).
    if (function_exists('ws_canvas_js_strings')) {
        $strings = array_merge($strings, ws_canvas_js_strings(), ws_page_card_js_strings(), ws_page_bridge_js_strings(), ws_canvas_tables_js_strings(), ws_canvas_binding_js_strings(), ws_canvas_consents_js_strings());
    }

    // A file of the file manager picked under the paperclip (library.php).
    $strings = array_merge($strings, ws_library_js_strings());

    // Scheduled actions (includes/workspace/scheduled.php) and the messages
    // scheduled from the writing box (scheduled_messages.php).
    if (function_exists('ws_scheduled_js_strings')) {
        $strings = array_merge($strings, ws_scheduled_js_strings(), ws_scheduled_messages_js_strings(), ws_scheduled_draft_js_strings());
    }

    // The window of a flow draft's card (flow_draft.php).
    if (function_exists('ws_flow_draft_js_strings')) {
        $strings = array_merge($strings, ws_flow_draft_js_strings());
    }

    // The event rule of a scheduled action and a channel's watch switch
    // (includes/workspace/watch.php, assets/js/workspace_events.js).
    if (function_exists('ws_events_js_strings')) {
        $strings = array_merge($strings, ws_events_js_strings());
    }

    // Discussions (includes/workspace/threads.php) and the assistants' bulk
    // changes (includes/workspace/bulk.php).
    $strings = array_merge($strings, ws_threads_js_strings(), ws_bulk_js_strings());

    // Channel templates (includes/workspace/templates.php).
    $strings = array_merge($strings, ws_templates_js_strings(), ws_board_import_js_strings());

    // Colours and groups of channels, versions of a conversation.
    $strings = array_merge($strings, ws_groups_js_strings(), ws_channel_icon_js_strings(),ws_eras_js_strings(), ws_pins_js_strings(), ws_forward_js_strings(), ws_blocks_js_strings(), ws_customer_js_strings(), ws_quick_edit_js_strings());

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/palette.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_activity.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/conversation_timeline.php');

    // The search box of every screen (palette.php) and a channel's board
    // (channel_board.php).
    $strings = array_merge($strings, ws_palette_js_strings(), ws_channel_board_js_strings(), ws_memory_js_strings(), ws_channel_agents_js_strings(), ws_channel_activity_js_strings(), ws_conversation_timeline_js_strings(), ws_agent_card_js_strings(), ws_agent_feedback_js_strings(), ws_person_card_js_strings(), ws_person_status_js_strings(), ws_message_ref_js_strings(), ws_labels_js_strings());
    // The time spent on tasks and the tasks they wait for
    // (assets/js/workspace_task_time.js, workspace_task_links.js).
    $strings = array_merge($strings, ws_task_time_js_strings(), ws_task_links_js_strings());
    // Approval requests, the people outside the team they ask, read
    // receipts and answers by e-mail (approvals.php, approval_guests.php,
    // acks.php, mail_reply.php, mail_send.php, mail_compose.php, mail_forward.php).
    $strings = array_merge($strings, ws_approvals_js_strings(), ws_approval_guests_js_strings(), ws_acks_js_strings(), ws_mail_js_strings(), ws_mail_status_js_strings(), ws_mail_send_js_strings(), ws_mail_compose_js_strings(), ws_mail_signature_js_strings(), ws_mail_away_js_strings(), ws_mail_forward_js_strings(), ws_mail_phone_js_strings());
    // Send later's words (mail_later.php).
    $strings = array_merge($strings, ws_mail_later_js_strings());
    // The link card's "Remove preview" (link_preview.php).
    $strings = array_merge($strings, ws_link_preview_js_strings());
    // Share by link on an item of an agent channel (share_links.php).
    $strings = array_merge($strings, ws_share_link_js_strings());
    // A channel's own task fields: the drawer's rows, the window "Task
    // fields", the Board card's line (task_fields.php).
    $strings = array_merge($strings, ws_task_field_js_strings());
    // Remind me later's words (mail_remind.php).
    $strings = array_merge($strings, ws_mail_remind_js_strings());
    // Add to my calendar on a mail (personal_plan_mail.php).
    $strings = array_merge($strings, ws_personal_plan_mail_js_strings());
    // Voice messages: the recording row and the player (voice.php,
    // assets/js/workspace_voice.js).
    $strings = array_merge($strings, ws_voice_js_strings());
    // Calls: the button, the ringing card, the call window (calls.php,
    // assets/js/workspace_calls.js).
    $strings = array_merge($strings, ws_call_js_strings());
    // Status updates and check-ins (status.php, assets/js/workspace_status.js).
    $strings = array_merge($strings, ws_status_js_strings());
    // The open items line over the conversation (open_items.php,
    // assets/js/workspace.js, drawOpenItems()).
    $strings = array_merge($strings, ws_open_items_js_strings());
    $strings = array_merge($strings, ws_question_stack_js_strings());
    // A task handed to an assistant (delegation.php,
    // assets/js/workspace_task_delegate.js).
    $strings = array_merge($strings, ws_delegation_js_strings());
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/meetings.php');

    // Meetings on the plan: the call, the meeting note (meetings.php).
    $strings = array_merge($strings, ws_meetings_js_strings());
    // Flows and their canvas (flows.php, assets/js/workspace_flow.js).
    $strings = array_merge($strings, ws_flow_js_strings());
    // The work card of an assistant's job (assist_card.php,
    // assets/js/workspace_assist.js).
    $strings = array_merge($strings, ws_assist_card_js_strings());
    // The canvas core under the flow canvas (includes/fn/graph_canvas.php,
    // assets/js/pg_graph_canvas.js).
    $strings = array_merge($strings, pg_graph_canvas_js_strings());

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/office.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/office_format.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/office_formula.php');

    pg_picture_load();

    return array_merge(array(
        'mode'         => (string) $mode,
        'api_url'      => $base . 'api.php',
        'token'        => isset($_SESSION['software']['token']) ? (string) $_SESSION['software']['token'] : '',
        'me'           => (int) $viewer['id'],
        'me_role'      => (int) $viewer['role'],
        'locale'       => (string) lang(array('info' => '')),
        // The site's own clock, which the time labels are written in.
        'timezone'     => date_default_timezone_get(),
        'today'        => date('Y-m-d'),
        // The reader's own day, which a task's "Today" and "overdue" mean
        // (ws_task_reader_today()), and the zone it is counted on in.
        'reader_today'    => ws_task_reader_today(),
        'reader_timezone' => pg_time_uses_user_zone(array()) ? (string) USER_TIMEZONE : date_default_timezone_get(),
        // The page counts the day on from here (siteDay() in workspace.js).
        'now'          => time(),
        'board_from'   => ws_screen_board_from(),
        'event_kinds'  => ws_event_kinds(),
        'meetings'     => ws_meetings_ready(),
        // A visit can name its customer (ws_events.contact_id).
        'event_contacts' => ws_event_contacts_ready(),
        'poll'         => array('active' => 4),
        // Calls from the channel's head (workspace_calls.js): the public
        // route the browsers ask for, null while the database has no calls.
        // relay: the Calls card's address, for who may open it, named when
        // a pair cannot connect.
        'calls'        => ws_calls_on() ? array('ice' => ws_call_ice_servers(), 'ring' => WS_CALL_RING, 'max' => WS_CALL_MAX_MEMBERS, 'background' => ws_call_background_config(ws_calls_settings()), 'relay' => ws_calls_settings_allowed($viewer) ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_settings_return_url('workspace_channels', 'pgset-ws-calls') : '') : null,
        'open_channel' => 0,
        // Direct messages are on (direct.php): a person's Message opens
        // theirs, and the list's "+" offers a new one.
        'direct'       => function_exists('ws_direct_on') && ws_direct_on(),
        // The Workspace off: the screen holds direct messages only.
        'talks'        => !ws_enabled() && ($mode === 'channels'),
        'talk_empty'   => lang('Choose a conversation or start one.'),
        // The longest message body the server takes (the composer's meter).
        'message_max'  => WS_MESSAGE_MAX,
        // The Design Canvas's icon on New canvas, in one colour like its neighbours.
        'canvas_icon'  => pg_design_canvas_icon_one_colour(),
        // The drawings of the main menu rows a place of the screen stands
        // for (the My Notes empty screen), at rest (pg_menu_icon_cite()).
        'menu_icons'   => array(
            'notes' => pg_menu_icon_cite('notes'),
        ),
        // Which model rewrites a message in the composer (pg_ai_write_engine():
        // pinegrap | browser), '' for no button. The screen's gate has
        // already let only the team in (pg_ai_write_user_may()'s rule).
        'ai_rewrite'   => ws_screen_ai_rewrite($mode, $viewer),
        'urls'         => array(
            'workspace' => $base . 'workspace.php',
            'tasks'     => $base . 'workspace_tasks.php',
            'board'     => $base . 'workspace_board.php',
            'calendar'  => $base . 'workspace_calendar.php',
            'my_calendar' => $base . 'workspace_my_calendar.php',
            'mail'      => $base . 'messages_mail.php',
            'timeline'  => $base . 'workspace_timeline.php',
            'notes'     => $base . 'workspace_notes.php',
            'flows'     => $base . 'workspace_flows.php',
            'wtables'   => $base . 'workspace_wtables.php',
            'notes_export' => $base . 'workspace_notes_export.php',
            'channel_export' => $base . 'workspace_channel_export.php',
            'notes_import' => $base . 'workspace_notes_import.php',
            'board_import' => $base . 'workspace_board_import.php',
            'file_save' => $base . 'workspace_file_save.php',
            // Where the site serves its files: a note line linking only to
            // one is drawn as the file (note_media.php, workspace_editor.js).
            'files'     => URL_SCHEME . HOSTNAME_SETTING . PATH,
            'settings'  => $base . pg_settings_workspace_link(),
            // Where a From OneNote Connect button posts (connect.php).
            'connect'   => $base . 'connect.php',
            'edit_user' => $base . 'edit_user.php',
            // The quote editor's copy (?copy=<id>), for whoever may write
            // ERP documents: the accountant's read-only right saves none.
            'erp_quote_copy' => (!empty($viewer['erp']) && empty($viewer['erp_readonly'])) ? $base . 'add_erp_quote.php' : '',
        ),
        // The flow canvas's scripts in their order, which a flow draft's card
        // fetches once when it is first opened (workspace.js flowEmbedKit());
        // the Flows screen prints them (ws_screen_scripts()).
        'flow_scripts' => array_merge(pg_js_bundle_urls('assets/js/pg_graph_canvas.min.js'), pg_js_bundle_urls('assets/js/workspace_flow.min.js')),
        'notes'        => function_exists('ws_notes_ready') && ws_notes_ready(),
        // My highlights in My Notes (highlights.php, workspace_highlights.js).
        'highlights'   => function_exists('ws_highlights_ready') && ws_highlights_ready(),
        // Note groups as folders in My Notes (note_groups.php,
        // workspace_note_groups.js).
        'notes_groups' => function_exists('ws_note_groups_ready') && ws_note_groups_ready(),
        // The notes lock on My Notes (note_lock.php, workspace_note_lock.js).
        'notes_lock'   => function_exists('ws_note_lock_ready') && ws_note_lock_ready(),
        // What one import of notes may send (workspace_notes_import.php): its
        // size, how many files the server takes in one request and the kinds
        // of file it reads; and how many notes a person keeps.
        'notes_import' => function_exists('ws_note_import_upload_max') ? array(
            'max'   => ws_note_import_upload_max(),
            'files' => ws_note_import_files_max(),
            'types' => ws_note_import_extensions(),
            'limit' => WS_NOTE_LIMIT,
            // The "Character set" choice of every import form, as HTML.
            'set_field' => pg_csv_set_field('', false, true, lang('For a text file or web page whose letters come out wrong: choose the set it was saved in. A file in UTF-8 is read as it is.')),
        ) : null,
        // "From a Trello board" in the New channel window
        // (workspace_board_import.php): a member's, once columns and labels
        // are installed; the largest file it takes.
        'board_import' => array(
            'ready' => !empty($viewer['member']) && ws_channel_stages_ready() && ws_labels_ready(),
            'max'   => ws_board_import_bytes_max(),
        ),
        // A From Notion part in the import window: the site has a Notion
        // MCP server (notes_notion.php).
        'notes_notion' => function_exists('ws_note_notion_server') && (ws_note_notion_server() !== null),
        // A From OneNote part: the site's Microsoft application is set up
        // (notes_onenote.php); the person connects their own account there.
        'notes_onenote' => function_exists('ws_note_onenote_offered') && ws_note_onenote_offered(),
        // The paperclip also picks from the file manager: the picker's kind
        // channel_file (library.php), for a member while the module is on.
        'library'      => function_exists('ws_library_refusal') && function_exists('pg_picker_script'),
        // Word and Excel files of a conversation, drawn by a script fetched
        // on first use (includes/fn/office.php).
        'office'       => array(
            'script'  => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_office_view.js?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_office_view.js'),
            'strings' => pg_office_view_strings() + pg_office_format_view_strings(),
        ),
        // Insert's "Add a table" window (wtable_card.php).
        'table_window' => function_exists('ws_wtable_window_js_config') ? ws_wtable_window_js_config($viewer) : null,
        'strings'      => $strings,
        'recurrence'   => function_exists('ws_recurrence_js_config') ? ws_recurrence_js_config() : array('ready' => false),
        'reminders'    => function_exists('ws_task_reminders_js_config') ? ws_task_reminders_js_config() : array('ready' => false),
        'scheduled'    => function_exists('ws_scheduled_js_config') ? ws_scheduled_js_config($viewer) : null,
        'scheduled_messages' => function_exists('ws_can_schedule_messages') && ws_can_schedule_messages($viewer),
        'threads'      => ws_threads_ready(),
        'palette'      => ws_channel_colors_ready() ? ws_palette_js() : array(),
        'channel_icons' => ws_channel_icons_ready() ? ws_channel_icon_choices_js() : array(),
        'groups'       => ws_can_manage_groups($viewer) ? array('manage' => true, 'depth' => WS_GROUP_DEPTH) : array('manage' => false, 'depth' => WS_GROUP_DEPTH),
        'eras'         => ws_eras_ready(),
        'agent_channels' => ws_agent_channel_ready(),
        'pins'         => ws_pins_ready(),
        'approvals'    => ws_approvals_ready() ? array('max' => WS_APPROVAL_MAX_PEOPLE, 'guests' => ws_approval_can_ask_guests($viewer) ? WS_APPROVAL_MAX_GUESTS : 0) : null,
        'acks'         => ws_acks_ready(),
        'status'       => ws_status_js_config(),
        'blocks'       => ws_blocks_ready(),
        'saved_replies' => ws_saved_replies_ready(),
        'customer'     => ws_customer_ready(),
        'templates'    => ws_templates_js_config($viewer),
        'calc'         => function_exists('ws_calc_js_config') ? ws_calc_js_config() : array(),
        'task_time'    => ws_task_time_ready() ? array('ready' => true, 'manager' => ws_task_time_is_manager($viewer)) : array('ready' => false),
        'task_links'   => ws_task_links_ready(),
        // The bin of tasks (ws_task_bin.php): its days, 0 before the upgrade.
        'task_bin_days' => ws_task_bin_ready() ? ws_task_bin_days() : 0,
        // The person's own quiet hours, set in a channel's Notifications (notify.php).
        'quiet_hours'  => (!empty($viewer['member']) && function_exists('ws_quiet_hours_ready') && ws_quiet_hours_ready()) ? array('ready' => true, 'value' => ws_quiet_hours_get((int) $viewer['id'])) : array('ready' => false),
        // The person's own status and the marks beside names
        // (person_status_screen.php): null for a guest or before the column.
        'person_status' => ws_person_status_js_config($viewer),
        'delegation'   => ws_delegation_js_config(),
        'guests'       => function_exists('ws_guests_js_config') ? ws_guests_js_config($viewer) : array('can_host' => false, 'durations' => array()),
        'forwards'     => ws_forwards_ready() ? array('max' => WS_FORWARD_MAX) : null,
        // Forward as e-mail on the channel screen (mail_forward.php).
        'mail_forward' => ($mode === 'channels') && function_exists('ws_mail_forward_may') && ws_mail_forward_may($viewer),
        'flows'        => ws_flow_js_config($viewer, (string) $mode),
        'tour'         => (($mode === 'channels') && function_exists('ws_tour_js_config')) ? ws_tour_js_config($viewer) : null,
    ), $extra);
}

/**
 * Whether the page has the Workspace script, or the loader that fetches it
 * at a record's button, already: false the first time it is asked.
 *
 * @return bool
 */
function ws_screen_printed()
{
    static $printed = false;

    $was = $printed;
    $printed = true;

    return $was;
}

/**
 * The settings block and the script, once per page.
 *
 * The scripts come from pg_js_bundles() (includes/fn/output.php): one
 * minified file for what every screen runs, plus the search box on the
 * workspace's own screens, the channel board and tour on the channel screen
 * and the canvas on the flows screen. A record's screen prints none of it:
 * its drawer reads settings and script when it is first opened
 * (ws_record_loader()).
 *
 * @param array  $viewer
 * @param string $mode
 * @param array  $extra
 * @return string
 */
function ws_screen_assets($viewer, $mode, $extra = array())
{
    if (ws_screen_printed()) {
        return '';
    }

    $json = json_encode(ws_screen_config($viewer, $mode, $extra), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    // The panel's picture viewer, for the pictures in a conversation.
    $lightbox = function_exists('_pg_lightbox_assets_once') ? _pg_lightbox_assets_once() : '';

    pg_picture_load();

    // The image editor's loader: its files are fetched the first time a
    // picture is edited or a canvas drawn (assets/js/workspace.js).
    if (($mode === 'channels') || ($mode === 'notes')) {
        $lightbox .= pg_image_editor_includes();
    }

    // The picker (assets/js/pg_picker.js): the paperclip's "From the file
    // manager" in a channel, the Files field of a mail's forms on Incoming
    // e-mail, and the page an e-mail box sends on the flow canvas (its name
    // is read through the picker's resolve).
    if ((($mode === 'channels') || ($mode === 'flows') || ($mode === 'mail')) && function_exists('pg_picker_script')) {
        $lightbox .= pg_picker_script();
    }

    $output = $lightbox . '
<script type="application/json" id="ws-config">' . $json . '</script>';

    // The date-and-time control (assets/js/pg_fields.js) of the fields the
    // script builds.
    $fields = pg_fields_script();

    if ($fields !== '') {
        $output .= get_date_picker_format() . $fields;
    }

    // "Rewrite with AI" in the composer: the draft panel's script and words
    // (assets/js/pg_ai_write.js), before the composer is drawn.
    if (ws_screen_ai_rewrite($mode, $viewer) !== '') {
        pg_ai_write_buttons_drawn(true);
        $output .= pg_ai_write_assets();
    }

    // The document head (assets/js/pg_doc_head.js): My Notes' note, a
    // channel note's Edit window and a file's preview window draw it.
    $output .= pg_doc_head_includes();

    // The cards under an assistant's answer, for every reader: in a channel
    // and on a task, whose drawer opens on every screen.
    ws_ai_cards_load();
    $output .= ws_ai_made_script();

    // "Convert to text" under a voice message (pg_voice_text.js), which the
    // player in workspace.min.js asks for.
    $output .= pg_js_bundle_tags('assets/js/pg_voice_text.min.js');

    $output .= pg_js_bundle_tags('assets/js/workspace.min.js');

    // The search box, on every workspace screen; it searches the
    // Workspace's channels and records, so the Flows screen opened with the
    // module off has none (Ctrl+K opens the panel's own search there).
    if (ws_enabled()) {
        $output .= pg_js_bundle_tags('assets/js/workspace_palette.min.js');
    }

    // The card on which an agent asks for a push door, for whoever may
    // decide it; before the channel is drawn.
    if (($mode === 'channels') && defined('USER_ROLE') && ((int) USER_ROLE === 0)) {
        $output .= pg_js_bundle_tags('assets/js/workspace_agent_door.min.js');
    }

    if ($mode === 'channels') {
        $output .= pg_js_bundle_tags('assets/js/workspace_board_channel.min.js')
            . pg_js_bundle_tags('assets/js/workspace_tour.min.js');
    }

    // My Tasks' Board layout draws its columns with the channel's board.
    if ($mode === 'tasks') {
        $output .= pg_js_bundle_tags('assets/js/workspace_board_channel.min.js');
    }

    // The flow canvas (assets/js/workspace_flow.js), started by workspace.js
    // once the team is known, after the canvas core it draws with
    // (assets/js/pg_graph_canvas.js).
    if ($mode === 'flows') {
        $output .= pg_js_bundle_tags('assets/js/pg_graph_canvas.min.js')
            . pg_js_bundle_tags('assets/js/workspace_flow.min.js');
    }

    return $output;
}

/**
 * What a record's screen carries in place of the workspace script, once per
 * page: assets/js/workspace_record.js with its words. The first click on a
 * Workspace button (data-ws-record) opens the drawer with loading rows and
 * reads the rest from workspace_record_drawer.php (ws_record_drawer_parts()).
 * No query: record screens are opened far more often than the drawer is.
 *
 * @return string
 */
function ws_record_loader()
{
    if (ws_screen_printed()) {
        return '';
    }

    $words = array(
        'read'    => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace_record_drawer.php',
        'title'   => lang('Workspace'),
        'close'   => lang('Close'),
        'loading' => lang('Loading…'),
        'failed'  => lang('This part could not be loaded.'),
        'again'   => lang('Try again'),
    );

    return '
<script type="application/json" id="ws-record-words">' . json_encode($words, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>'
        . pg_js_bundle_tags('assets/js/workspace_record.min.js');
}

/**
 * The reader of a kind of record's Workspace drawer: the module on, in the
 * team, and the right on the kind (ws_ref_types()).
 *
 * @param array  $user validate_user()
 * @param string $type one of ws_record_type_keys()
 * @return array|null the viewer; null for whoever gets no drawer
 */
function ws_record_viewer($user, $type)
{
    if (!ws_ready() || !ws_enabled()) {
        return null;
    }

    $viewer = ws_viewer($user);

    return ($viewer['member'] && isset(ws_ref_types($viewer)[$type])) ? $viewer : null;
}

/**
 * The reader of one record's drawer as it is opened: ws_record_viewer()
 * again, and the right on the record itself, which its screen asked when it
 * was drawn (a contact's groups, a form's folder, a booking's agenda). A
 * record that is gone is nobody's to refuse: its drawer lists where it was
 * talked about. A page is opened from the visual designer, which asks its
 * own right on each page and offers the drawer on the kind's alone.
 *
 * @param array  $user validate_user()
 * @param string $type
 * @param int    $id
 * @return array|null the viewer; null when a right is missing
 */
function ws_record_drawer_viewer($user, $type, $id)
{
    if (((int) $id <= 0) || !in_array($type, ws_record_type_keys(), true)) {
        return null;
    }

    $viewer = ws_record_viewer($user, $type);

    if (($viewer === null) || ($type === 'page')) {
        return $viewer;
    }

    $refs = ws_refs_resolve($viewer, array(array('type' => $type, 'id' => (int) $id)));

    return ws_record_ref_refused($refs[$type . ':' . (int) $id] ?? null) ? null : $viewer;
}

/**
 * Whether a resolved record (a row of ws_refs_resolve()) is there and not
 * this reader's to see. Pure.
 *
 * @param array|null $ref
 * @return bool
 */
function ws_record_ref_refused($ref)
{
    return !is_array($ref) || (empty($ref['known']) && empty($ref['gone']));
}

/**
 * What a record's drawer needs beside the record, read when it is first
 * opened: the script's settings, and the files as tags, which
 * workspace_record.js puts in the page in this order. fields, the
 * date-and-time control (assets/js/pg_fields.js), is for a screen without
 * one of its own.
 *
 * @param array $viewer ws_record_drawer_viewer()
 * @return array config, tags, fields, scripts
 */
function ws_record_drawer_parts($viewer)
{
    ws_ai_cards_load();

    return array(
        'config'  => ws_screen_config($viewer, 'record'),
        // The panel's picture viewer, for the pictures in a conversation, and
        // the cards under an assistant's answer.
        'tags'    => _pg_lightbox_assets_once() . ws_ai_made_script(),
        'fields'  => get_date_picker_format() . pg_fields_script_tags(),
        // "Convert to text" under a voice message (pg_voice_text.js) comes
        // before the player that asks for it.
        'scripts' => pg_js_bundle_tags('assets/js/pg_voice_text.min.js', false) . pg_js_bundle_tags('assets/js/workspace.min.js', false),
    );
}

/**
 * Stops a workspace screen for somebody who is not in the team, or when the
 * module is off or not installed yet. The Flows screen ($flows) opens with
 * the module off too, once flows run on the site (pg_flows_enabled()),
 * Incoming e-mail ($mail) once mail is on (ws_mail_on()), and the channel
 * screen ($talks) with direct messages only once they are on
 * (ws_direct_on()), and Data ($data) once its tables are there
 * (pg_data_enabled()): the same team, the same rights.
 *
 * @param array $user  validate_user()
 * @param bool  $flows the Flows screen (workspace_flows.php)
 * @param bool  $mail  Incoming e-mail (messages_mail.php)
 * @param bool  $talks the channel screen (workspace.php)
 * @param bool  $data  the Data screen (workspace_wtables.php)
 * @return array the viewer
 */
function ws_screen_gate($user, $flows = false, $mail = false, $talks = false, $data = false)
{
    $settings_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_settings_return_url('features', 'pgset-features');

    if (!ws_ready()) {
        output_error(lang('The workspace is not installed yet: the database has to be updated first.'));
    }

    if (!ws_enabled() && !($flows && pg_flows_enabled()) && !($mail && ws_mail_on()) && !($talks && ws_direct_on()) && !($data && pg_data_enabled())) {
        output_error(lang('The workspace is not switched on.') . ' <a href="' . h($settings_url) . '">' . lang('Settings') . '</a>');
    }

    $viewer = ws_viewer($user);

    if (!$viewer['member']) {
        log_activity(lang('access denied to the workspace'), $_SESSION['sessionusername'] ?? '');
        output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    return $viewer;
}

/**
 * The Workspace button a record's own screen carries: how often the record was
 * talked about, and a drawer with the conversations, the tasks and a way to
 * share it. Empty for anybody outside the team, and when the module is off.
 *
 * @param array  $user  validate_user()
 * @param string $type  one of ws_record_type_keys()
 * @param int    $id
 * @param string $label how the record is called in the drawer's title
 * @param string $class the button's classes
 * @return string
 */
function ws_record_button($user, $type, $id, $label = '', $class = 'pg-button pg-button-quiet pg-button-sm')
{
    $viewer = ((int) $id > 0) ? ws_record_viewer($user, $type) : null;

    if ($viewer === null) {
        return '';
    }

    $count = ws_record_ref_count($viewer, $type, (int) $id);

    return '<a href="#" class="' . h($class) . '" data-ws-record="' . h($type . ':' . (int) $id) . '" data-ws-label="' . h($label) . '" title="' . h(lang('Conversations and tasks about this record')) . '">'
        . '<i class="bi bi-clipboard2-check me-1" aria-hidden="true"></i>' . h(lang('Workspace'))
        . (($count > 0) ? ' <span class="badge rounded-pill theme-secondary ms-1">' . (int) $count . '</span>' : '')
        . '</a>' . ws_record_loader();
}

/**
 * The drawer of ws_record_button() without the button, for a screen that
 * opens it on records it learns only in the browser: the visual designer's
 * tabs, whose "Workspace tasks" item makes its own data-ws-record click.
 * The same gates as the button; empty when the reader may not see the kind.
 *
 * @param array  $user validate_user()
 * @param string $type one of ws_record_type_keys()
 * @return string
 */
function ws_record_drawer_assets($user, $type)
{
    return (ws_record_viewer($user, $type) === null) ? '' : ws_record_loader();
}

/**
 * The operation messages a Workspace screen shows as corner toasts instead
 * of the panel's "Notice:" / "Warning:" / "Error:" boxes. The liveform keeps
 * each message as escaped markup; a toast takes plain text, so the markup is
 * read back to text. One link (a notice's "Open ..." link) is handed over
 * apart when it points at the site or at http(s), so the toast still offers
 * it; any other link stays as its words. A repeated message is given once.
 *
 * Pure: no query, no session.
 *
 * @param array $errors   messages of output_errors()
 * @param array $warnings messages of get_warnings()
 * @param array $notices  messages of output_notices()
 * @return array list of array('variant' => danger|warning|success, 'message' => text[, 'link' => array('url', 'label')])
 */
function ws_screen_toasts($errors, $warnings, $notices)
{
    $toasts = array();
    $seen = array();

    foreach (array('danger' => $errors, 'warning' => $warnings, 'success' => $notices) as $variant => $list) {
        foreach ((array) $list as $markup) {
            if (!is_string($markup)) {
                continue;
            }

            $link = null;

            if (preg_match('~<a\s[^>]*href\s*=\s*"([^"]*)"[^>]*>(.*?)</a>~is', $markup, $match)) {
                $url = trim(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'));
                $label = ws_screen_toast_text($match[2]);

                if ($label !== '' && preg_match('~^(https?://|/(?!/))~i', $url)) {
                    $link = array('url' => $url, 'label' => $label);
                    $markup = str_replace($match[0], ' ', $markup);
                }
            }

            $text = ws_screen_toast_text($markup);

            if ($text === '' && $link === null) {
                continue;
            }

            $key = $variant . "\n" . $text . "\n" . ($link ? $link['url'] : '');

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $toast = array('variant' => $variant, 'message' => $text);

            if ($link) {
                $toast['link'] = $link;
            }

            $toasts[] = $toast;
        }
    }

    return $toasts;
}

/**
 * Escaped message markup as one line of plain text.
 *
 * @param string $markup
 * @return string
 */
function ws_screen_toast_text($markup)
{
    $markup = preg_replace('~<br\s*/?>|</p>|</li>~i', ' ', (string) $markup);
    $text = html_entity_decode(strip_tags($markup), ENT_QUOTES, 'UTF-8');

    return trim((string) preg_replace('/\s+/u', ' ', $text));
}

/**
 * The inline script that shows the toasts once the panel's script and
 * Bootstrap are ready (pgUI.ready(), as pgToast() needs pgUI.toast).
 *
 * @param array $toasts list of ws_screen_toasts()
 * @return string '' when there is nothing to show
 */
function ws_screen_toasts_script($toasts)
{
    if (empty($toasts)) {
        return '';
    }

    $json = json_encode(array_values($toasts), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);

    if ($json === false) {
        return '';
    }

    return '<script>
(function () {
    var toasts = ' . $json . ';
    function show() {
        if (typeof window.pgToast !== "function") {
            return;
        }
        toasts.forEach(function (toast) {
            // A toast with a link stays long enough to reach the link.
            if (toast.link) {
                toast.delay = 10000;
            }
            window.pgToast(toast);
        });
    }
    if (window.pgUI && typeof pgUI.ready === "function") {
        pgUI.ready(show);
    } else {
        document.addEventListener("DOMContentLoaded", show);
    }
})();
</script>';
}

/**
 * A Workspace screen's pending liveform messages as toasts: the errors,
 * warnings and notices are read and turned into the script; the screen
 * still calls remove_form() once it is drawn.
 *
 * @param liveform $liveform
 * @return string
 */
function ws_screen_messages($liveform)
{
    return ws_screen_toasts_script(ws_screen_message_toasts($liveform));
}

/**
 * The operation's result as toasts (ws_screen_toasts()), for a screen that
 * tells some of them another way before it prints the rest.
 *
 * @param liveform $liveform
 * @return array
 */
function ws_screen_message_toasts($liveform)
{
    $warnings = array();

    if (isset($_SESSION['software']['liveforms'][$liveform->form][$liveform->index]['warnings'])) {
        $warnings = (array) $_SESSION['software']['liveforms'][$liveform->form][$liveform->index]['warnings'];
    }

    return ws_screen_toasts($liveform->get_errors(), $warnings, $liveform->get_notices());
}

/**
 * An empty screen printed by the server, the twin of emptyScreen() in
 * assets/js/workspace.js: in the content's card, a 44 px tile in the
 * screen's tone, a short title, the one sentence and the screen's main
 * action as a quiet button (the bar keeps the one filled button).
 *
 * @param string $tone   a look tone: blue, violet, amber, teal, rose, gray
 * @param string $icon   a Bootstrap icon name
 * @param string $title  the title, plain text
 * @param string $text   the sentence, plain text; '' for none
 * @param string $action the action's markup (a button or link of class
 *                       "pg-button pg-button-quiet pg-button-sm", or
 *                       pg-button-fill where the bar has no main action
 *                       then, as a list screen's empty list); '' for none
 * @return string
 */
function ws_empty_screen_html($tone, $icon, $title, $text = '', $action = '')
{
    return '<div class="pg-card"><div class="ws-empty-screen">'
        . '<span class="pg-icon-tile ws-empty-screen-tile pg-tone-' . h((string) $tone) . '" aria-hidden="true"><i class="bi ' . h((string) $icon) . '"></i></span>'
        . '<div class="pg-title-section ws-empty-screen-title">' . h((string) $title) . '</div>'
        . (((string) $text !== '') ? '<p class="pg-text-2 ws-empty-screen-text">' . h((string) $text) . '</p>' : '')
        . (string) $action
        . '</div></div>';
}

/**
 * The "new" action of a Workspace list screen's bar under 576 px (board L1
 * of the rounder look): a round filled icon button with the plus sign, its
 * name as title and aria-label. From 576 px the bar's worded button stands
 * in its place (sm:d-none here, d-none sm:d-inline-flex there). Inside
 * .pg-round it is a 40 px circle on a phone.
 *
 * @param string $name  the action's name ("New table", "New note"), plain text
 * @param string $attrs further attributes, already escaped (' data-bs-toggle=…')
 * @return string
 */
function ws_bar_new_html($name, $attrs = '')
{
    return '<button type="button" class="pg-icon-button pg-icon-button-fill ws-bar-new sm:d-none"' . (string) $attrs
        . ' title="' . h((string) $name) . '" aria-label="' . h((string) $name) . '"><i class="bi bi-plus-lg" aria-hidden="true"></i></button>';
}

/**
 * A "⋯" icon button and its menu (look A's menu): each item with its icon
 * and its word; a danger item comes last, under a divider. A list bar puts
 * here, under 576 px, every action but "new", the search and the views
 * (board L1 line 6); a list row puts its actions here on a phone card.
 *
 * @param array  $items list of array('label', 'icon' (a Bootstrap icon
 *                      name), 'url' (a link) or 'attrs' (a button's
 *                      further attributes, already escaped), 'class' (more
 *                      classes on the item), 'current' (bool, the page
 *                      shown), 'danger' (bool))
 * @param string $class classes on the wrap (sm:d-none for a bar's)
 * @param string $name  the button's name; '' for "More actions"
 * @param bool   $later the menu waits in a <template> until its button is
 *                      first pressed (the screen's script puts it in): a
 *                      list row's words then stay out of its search text
 * @return string '' without items
 */
function ws_more_menu_html(array $items, $class = '', $name = '', $later = false)
{
    $list = '';
    $divided = false;

    foreach ($items as $item) {
        $danger = !empty($item['danger']);
        $current = !empty($item['current']);
        $classes = 'menu-item' . ($danger ? ' fg-emphasis-danger' : '') . ($current ? ' active' : '')
            . (((string) ($item['class'] ?? '') !== '') ? ' ' . (string) $item['class'] : '');
        $inner = '<i class="bi ' . h((string) ($item['icon'] ?? '')) . ' me-3" aria-hidden="true"></i>' . h((string) ($item['label'] ?? ''));

        if ($danger && !$divided && ($list !== '')) {
            $list .= '<li><hr class="menu-divider"></li>';
            $divided = true;
        }

        $list .= '<li>' . (isset($item['url'])
            ? '<a class="' . h($classes) . '" href="' . h((string) $item['url']) . '"' . ($current ? ' aria-current="page"' : '') . (string) ($item['attrs'] ?? '') . '>' . $inner . '</a>'
            : '<button type="button" class="' . h($classes) . '"' . (string) ($item['attrs'] ?? '') . '>' . $inner . '</button>') . '</li>';
    }

    if ($list === '') {
        return '';
    }

    $name = ((string) $name !== '') ? (string) $name : lang('More actions');

    // Fixed: a list card's overflow would cut the menu under a short list.
    return '<span class="pg-menu-wrap ws-more' . (((string) $class !== '') ? ' ' . h((string) $class) : '') . '">'
        . '<button type="button" class="pg-icon-button" data-bs-toggle="menu" data-bs-strategy="fixed" aria-haspopup="menu" aria-expanded="false" title="' . h($name) . '" aria-label="' . h($name) . '">'
        . '<i class="bi bi-three-dots" aria-hidden="true"></i></button>'
        . ($later ? '<template>' : '') . '<ul class="menu pg-menu-end">' . $list . '</ul>' . ($later ? '</template>' : '') . '</span>';
}
