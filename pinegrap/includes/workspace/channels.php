<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - channels: where a conversation about a customer, a project or a
 * department lives, together with the decisions taken in it and the tasks it
 * produced.
 *
 * Two kinds. A public channel is open to the whole team: anyone can read it
 * without joining, and joining only means hearing about it. A private channel
 * exists for the people invited to it. Its owner can open it to the team;
 * the other way round is not offered, because what the team has already read
 * cannot be made private again by a switch.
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
 * The highest unread count a channel gets in the main menu's Workspace list
 * (ws_side_payload()): the list shows any count over 99 as "99+".
 */
define('WS_SIDE_UNREAD_CAP', 100);

/**
 * How many channels one capped unread read (ws_unread_capped_sql()) counts.
 */
define('WS_UNREAD_CAPPED_CHUNK', 50);

/**
 * The ids of the open channels ws_channels_for() gives, for a caller that
 * needs nothing else of them: no message is counted.
 *
 * @param array $viewer
 * @return int[]
 */
function ws_channel_ids_for($viewer)
{
    if (!$viewer['member']) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT c.id
        FROM ws_channels c
        LEFT JOIN ws_channel_members m ON m.channel_id = c.id AND m.user_id = '" . (int) $viewer['id'] . "'
        WHERE c.archived_at = 0
        AND (c.kind = 'public' OR m.user_id IS NOT NULL) AND c.kind NOT IN ('thread', 'mailbox', 'direct', 'assistant')"));
}

/**
 * Reads the channel a screen draws once more and keeps its row: ws_channel()
 * answers from it for the rest of the request. Called after the last write
 * to the channel, as a held row is not read again.
 *
 * @param int $channel_id
 */
function ws_channel_hold($channel_id)
{
    $held = &ws_channel_rows_held();
    $held = ws_channels_by_ids(array((int) $channel_id)) + $held;
}

/**
 * The channels this person can see, with their unread counts.
 *
 * With $unread_cap each channel's count stops at that number: a reader of a
 * busy team who never opened some channels has hundreds of thousands of
 * unread messages, and counting them all made the main menu's Workspace
 * list (drawn with every workspace screen) take half a second or more. The
 * list shows any count over 99 as "99+", so it and its live look (ws_sync)
 * ask for WS_SIDE_UNREAD_CAP, as does a caller that shows no count. The API
 * and Today give the whole number.
 *
 * @param array $viewer
 * @param bool  $archived   the archived ones instead
 * @param int   $unread_cap 0 for the whole count
 * @return array[]
 */
function ws_channels_for($viewer, $archived = false, $unread_cap = 0)
{
    if (!$viewer['member']) {
        return array();
    }

    $me = (int) $viewer['id'];

    // Pinned first, then each person's own order, then by name.
    $ordered = ws_channel_order_ready();

    $rows = (array) db_items("SELECT c.*, m.user_id AS my_member, m.last_read_id AS my_last_read, m.notify AS my_notify, m.role AS my_role"
        . ($ordered ? ", m.sort AS my_sort, m.pinned AS my_pinned" : '') . "
        FROM ws_channels c
        LEFT JOIN ws_channel_members m ON m.channel_id = c.id AND m.user_id = '" . $me . "'
        WHERE c.archived_at " . ($archived ? '> 0' : '= 0') . "
        AND (c.kind = 'public' OR m.user_id IS NOT NULL) AND c.kind NOT IN ('thread', 'mailbox', 'direct', 'assistant')
        ORDER BY " . ($ordered ? "(m.pinned = 1) DESC, (COALESCE(m.sort, 0) = 0), m.sort, " : '') . "c.name");

    // As ws_can_read_channel(), for the reader of an answer.
    if (isset($viewer['answers_in'])) {
        $rows = array_values(array_filter($rows, function ($row) use ($viewer) {
            return ws_answer_draws_on($viewer['answers_in'], $row);
        }));
    }

    // Unread messages and unread mentions for every joined channel, two
    // grouped reads however many channels there are; with a cap, one read
    // per WS_UNREAD_CAPPED_CHUNK channels.
    $unread = array();
    $unread_where = "NOT (msg.sender_kind = 'user' AND msg.sender_id = '" . $me . "') AND msg.deleted_at = 0 AND msg.sender_kind <> 'system'"
        // A group of files counts once, by its head.
        . ws_file_group_counted_sql('msg')
        // A message deleted for oneself is no longer there to read.
        . ws_unread_hidden_sql($me, 'msg');

    if ((int) $unread_cap > 0) {
        $last_read = array();

        foreach ($rows as $row) {
            if (!empty($row['my_member'])) {
                $last_read[(int) $row['id']] = (int) $row['my_last_read'];
            }
        }

        foreach (ws_unread_capped_sql($last_read, $unread_where, (int) $unread_cap) as $sql) {
            foreach ((array) db_items($sql) as $row) {
                $unread[(int) $row['channel_id']] = (int) $row['unread'];
            }
        }
    } else {
        foreach ((array) db_items("SELECT msg.channel_id, COUNT(*) AS unread
            FROM ws_messages msg
            INNER JOIN ws_channel_members m ON m.channel_id = msg.channel_id AND m.user_id = '" . $me . "'
            WHERE msg.id > m.last_read_id AND " . $unread_where . "
            GROUP BY msg.channel_id") as $row) {
            $unread[(int) $row['channel_id']] = (int) $row['unread'];
        }
    }

    $mentions = array();

    foreach ((array) db_items("SELECT channel_id, COUNT(*) AS mentions
        FROM ws_inbox
        WHERE user_id = '" . $me . "' AND read_at = 0 AND kind = 'mention'
        GROUP BY channel_id") as $row) {
        $mentions[(int) $row['channel_id']] = (int) $row['mentions'];
    }

    $out = array();
    // Read once for all: ws_channel_brief() asks for each.
    pg_contact_since_list(array_column($rows, 'contact_id'));

    foreach ($rows as $row) {
        $out[] = ws_channel_brief($row, $unread[(int) $row['id']] ?? 0, $mentions[(int) $row['id']] ?? 0);
    }

    return $out;
}

/**
 * The reads that count each channel's unread messages up to $cap: per
 * channel a derived table that stops at $cap rows, walked on idx_channel
 * from the reader's last read message, so a channel costs at most $cap
 * matching rows however far behind the reader is. The channels go
 * WS_UNREAD_CAPPED_CHUNK to a statement, joined with UNION ALL. A channel
 * with nothing unread gives a row with 0. Pure.
 *
 * @param array<int,int> $last_read channel id => the reader's last_read_id
 * @param string         $where     the conditions on ws_messages msg past
 *                                  its channel and id, without a leading AND
 * @param int            $cap       the highest count, at least 1
 * @return string[] the statements, each giving channel_id and unread
 */
function ws_unread_capped_sql($last_read, $where, $cap)
{
    $cap = max(1, (int) $cap);
    $parts = array();

    foreach ((array) $last_read as $channel_id => $read_id) {
        $channel_id = (int) $channel_id;

        if ($channel_id <= 0) {
            continue;
        }

        $parts[] = "SELECT " . $channel_id . " AS channel_id, COUNT(*) AS unread FROM (SELECT 1 FROM ws_messages msg"
            . " WHERE msg.channel_id = " . $channel_id . " AND msg.id > " . max(0, (int) $read_id)
            . ((trim((string) $where) !== '') ? " AND " . $where : '')
            . " LIMIT " . $cap . ") AS capped";
    }

    $out = array();

    foreach (array_chunk($parts, WS_UNREAD_CAPPED_CHUNK) as $chunk) {
        $out[] = implode("\nUNION ALL\n", $chunk);
    }

    return $out;
}

/**
 * The short form of a channel for the sidebar.
 *
 * @param array $row      the channel, optionally with my_member / my_notify / my_role
 * @param int   $unread
 * @param int   $mentions
 * @return array
 */
function ws_channel_brief($row, $unread = 0, $mentions = 0)
{
    $row = ws_channel_as_held($row);

    return array(
        'id'         => (int) $row['id'],
        'name'       => (string) $row['name'],
        'kind'       => (string) $row['kind'],
        'topic'      => (string) $row['topic'],
        'joined'     => !empty($row['my_member']),
        'notify'     => (string) ($row['my_notify'] ?? 'all'),
        'owner'      => ((string) ($row['my_role'] ?? '') === 'owner'),
        'contact_id' => (int) $row['contact_id'],
        'customer_type' => (string) ($row['customer_type'] ?? ''),
        'customer_id' => (int) ($row['customer_id'] ?? 0),
        'icon'       => ws_channel_icon($row),
        // Whether the icon was chosen (channel_icons.php), the mark of the
        // channel's kind drawn in its corner when it was, and the icon the
        // kind gives (the channel form's "none").
        'icon_chosen' => (ws_channel_icon_chosen($row) !== ''),
        'icon_badge' => ws_channel_icon_badge($row),
        'kind_icon'  => ws_channel_kind_icon($row),
        'department_id' => (int) $row['department_id'],
        'archived'   => ((int) $row['archived_at'] > 0),
        // Set by ws_agent_channel_set() (agent_channel.php): the command,
        // Channel settings and the New channel form.
        'agent_channel' => !empty($row['agent_channel']),
        'unread'     => (int) $unread,
        'mentions'   => (int) $mentions,
        'pinned'     => !empty($row['my_pinned']),
        'sort'       => (int) ($row['my_sort'] ?? 0),
        'last_message_at' => (int) $row['last_message_at'],
        'color'      => (int) ($row['color'] ?? 0),
        'hex'        => ws_palette_hex($row['color'] ?? 0),
        'group_id'   => (int) ($row['group_id'] ?? 0),
    );
}

/**
 * Everything the channel screen needs about one channel.
 *
 * @param array $viewer
 * @param array $channel
 * @return array
 */
function ws_channel_detail($viewer, $channel)
{
    $membership = ws_channel_membership($channel['id'], $viewer['id']);
    $brief = ws_channel_brief(array_merge($channel, array(
        'my_member' => $membership ? 1 : 0,
        'my_notify' => $membership['notify'] ?? 'all',
        'my_role'   => $membership['role'] ?? '',
    )));

    $member_ids = array_map('intval', (array) db_values("SELECT user_id FROM ws_channel_members
        WHERE channel_id = '" . (int) $channel['id'] . "' ORDER BY role = 'owner' DESC, joined_at"));

    $summary_tokens = ws_tokens($channel['summary']);

    // Everybody the channel's head names, read at once: ws_people() keeps them.
    ws_people(array_merge($member_ids, array((int) $channel['owner_user_id'], (int) $channel['summary_updated_by']), array_column(array_filter($summary_tokens, function ($token) {
        return $token['type'] === 'user';
    }), 'id')));

    $brief['members'] = array_values(ws_people($member_ids));
    $brief['owner_id'] = (int) $channel['owner_user_id'];
    $brief['owner_name'] = ws_person_name($channel['owner_user_id']);
    $brief['can_post'] = ws_can_post_channel($viewer, $channel);
    $brief['can_manage'] = ws_can_manage_channel($viewer, $channel);
    // A direct message: the other person, as its head draws them
    // (direct.php); null for any other channel.
    $brief['direct'] = function_exists('ws_direct_present') ? ws_direct_present($viewer, $channel) : null;
    // A talk with an assistant: its tag, so the screen draws the talk as
    // the Workspace shows it (assistant_talk_side.php) instead of a
    // channel; null for any other channel.
    $brief['assistant_talk'] = (ws_channel_is_assistant_talk($channel) && ws_talk_assistant_known((string) ($channel['assistant'] ?? ''))) ? (string) $channel['assistant'] : null;

    // The channel's agents beside its people (channel_agents_panel.php),
    // and a person's last seen, which only a manager reads.
    $brief['agents'] = ws_channel_member_agents($channel, time());
    // Whether the reader may change its agents (the settings section's
    // can_edit) and there is an agent to change or add: a discussion's
    // "Edit discussion" draws its agents' part and its people drawer
    // "Manage" only then.
    $brief['agents_can_edit'] = function_exists('ws_channel_agents_can_edit') && ws_channel_agents_can_edit($viewer, $channel)
        && (!empty($brief['agents']) || ((int) db_value("SELECT COUNT(*) FROM ws_agents") > 0));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_activity.php');

    // Whether the channel has a repository link this reader may see: with
    // an agent, it gives Channel info its Activity tab (channel_activity.php).
    $brief['repository_linked'] = ws_channel_activity_link_name($viewer, $channel) !== '';
    $seen = ws_channel_member_seen($brief['can_manage'], $member_ids, time());

    // A disabled account stays in the channel but is given nothing new
    // (the e-mail card's holder select leaves it out).
    $disabled = array_flip(ws_disabled_ids($member_ids));

    foreach ($brief['members'] as $index => $member) {
        if (isset($seen[(int) $member['id']])) {
            $brief['members'][$index]['seen'] = $seen[(int) $member['id']];
        }

        if (isset($disabled[(int) $member['id']])) {
            $brief['members'][$index]['disabled'] = true;
        }
    }

    // The guests with an open share, beside People and Agents (guests.php).
    $brief['guests'] = function_exists('ws_channel_info_guests') ? ws_channel_info_guests($channel, $brief['can_manage']) : array();
    // The open links to its items, in an agent channel; null elsewhere
    // (share_links.php): the head's share mark and Channel info's Sharing.
    // The stamp is read first: a link made in between moves the next look's.
    $brief['share_links_stamp'] = function_exists('ws_share_links_stamp') ? ws_share_links_stamp($channel) : '';
    $brief['share_links'] = function_exists('ws_channel_share_links') ? ws_channel_share_links($viewer, $channel) : null;
    $brief['can_change_kind'] = ws_can_change_channel_kind($viewer, $channel);
    $brief['can_clear'] = ws_can_clear_channel($viewer, $channel);
    // What the question before a clear says it closes; '' when nothing is
    // open or the reader may not clear (eras.php).
    $brief['clear_closes'] = $brief['can_clear'] ? ws_channel_clear_closes_text(ws_channel_clear_open($channel['id'])) : '';
    $brief['can_pin'] = ws_can_pin($viewer, $channel);
    $brief['pin'] = ws_channel_pin_present($viewer, $channel, $membership);
    $brief['can_group'] = ws_can_move_channel_group($viewer, $channel);
    $brief['eras'] = ws_eras_ready() ? (int) db_value("SELECT COUNT(*) FROM ws_channel_eras WHERE channel_id = '" . (int) $channel['id'] . "'") : 0;
    $brief['claude'] = function_exists('ws_claude_channel_state') ? ws_claude_channel_state($channel) : null;
    $brief['ai'] = function_exists('ws_ai_channel_state') ? ws_ai_channel_state($channel) : null;

    // Whether its voice messages are transcribed, for the menu's switch
    // (voice.php); null where it cannot be switched.
    $brief['voice'] = function_exists('ws_voice_channel_state') ? ws_voice_channel_state($channel) : null;
    // Why the assistants would not hear a recording made here ('' when they
    // will): the recorder's hint (voice.php, ws_voice_channel_unheard()).
    $brief['voice_unheard'] = function_exists('ws_voice_channel_unheard') ? ws_voice_channel_unheard($channel) : '';
    // Whether the sender's browser writes a recording out before it is
    // posted, where no service does (ws_voice_browser_channel()).
    $brief['voice_browser'] = function_exists('ws_voice_browser_channel') && ws_voice_browser_channel($channel);
    // Whether an assistant's answer to a recording here gets a spoken sound
    // (ws_voice_answer_spoken()): the screen waits a moment for it before
    // the browser reads the words itself (speakAnswer()).
    $brief['voice_speaks'] = function_exists('ws_voice_speech_ready') && ws_voice_channel_allowed($channel) && ws_voice_speech_ready();

    // The outside applications a mention here reaches, for the @ picker
    // (app_handles.php).
    $agent_rows = function_exists('ws_agent_reach_rows') ? ws_agent_reach_rows($channel) : array();
    $brief['apps'] = function_exists('ws_channel_app_picker') ? ws_channel_app_picker($channel, $agent_rows) : array();

    // The flows a mention by name starts here, for the same picker
    // (flow_mention.php).
    $brief['mention_flows'] = function_exists('ws_flow_mention_picker') ? ws_flow_mention_picker($channel) : array();

    // The agents "Ask for approval" offers beside the people
    // (approval_agents.php).
    $brief['approval_agents'] = function_exists('ws_approval_agent_choices') ? ws_approval_agent_choices($channel, $agent_rows) : array();

    // A room with a guest in it (guests.php): who, where their link stands,
    // what the reader may do. The assistants are never asked there.
    $brief['guest'] = function_exists('ws_guest_channel_state') ? ws_guest_channel_state($viewer, $channel) : null;

    // A channel of the team shared with guests: who reads along, and the
    // reader's way to share it (guests.php).
    $brief['shares'] = function_exists('ws_channel_shares_state') ? ws_channel_shares_state($viewer, $channel) : null;
    $brief['can_share'] = function_exists('ws_channel_can_share') && ws_channel_can_share($viewer, $channel);

    // A guest's own room offers no agent; a channel of the team shared with
    // a guest offers what it offers unshared, as a guest's line asks nobody.
    if ($brief['guest'] !== null) {
        $brief['claude'] = null;
        $brief['ai'] = null;
        $brief['apps'] = array();
        $brief['mention_flows'] = array();
        $brief['approval_agents'] = array();
    }
    $brief['audit'] = !$membership && ($channel['kind'] === 'private');
    $brief['summary'] = (string) $channel['summary'];
    $summary_refs = ws_refs_resolve($viewer, $summary_tokens);
    $brief['summary_html'] = ws_render_body((string) $channel['summary'], $summary_refs);

    // The names of the tags in the summary, for the formatted box to show
    // them as chips again when it is edited.
    $brief['summary_labels'] = array();

    foreach ($summary_tokens as $token) {
        $key = $token['type'] . ':' . $token['id'];

        if (isset($summary_refs[$key])) {
            $brief['summary_labels']['<' . $token['sigil'] . $key . '>'] = $summary_refs[$key]['label'];
        }
    }

    $brief['summary_updated'] = ((int) $channel['summary_updated_at'] > 0)
        ? lang(array('string' => 'Updated by {var:1}, {var:2}', 'vars' => array(ws_person_name($channel['summary_updated_by']), ws_time_label($channel['summary_updated_at']))))
        : '';
    $brief['contact'] = null;

    if ((int) $brief['contact_id'] > 0) {
        $refs = ws_refs_resolve($viewer, array(array('sigil' => '#', 'type' => 'contact', 'id' => (int) $brief['contact_id'])));
        $contact = $refs['contact:' . (int) $brief['contact_id']] ?? null;

        if ($contact) {
            $brief['contact'] = array('id' => $contact['id'], 'label' => $contact['label'], 'url' => $contact['url'], 'html' => ws_chip_html($contact));
        }
    }

    // The customer as it was chosen - a contact, a user or a current account -
    // with the records tied to it. The ties are read once here, for the card
    // and for the sales quote lookup below.
    list($customer_type, $customer_id) = ws_channel_customer_of($channel);
    $customer_links = ($customer_type !== '') ? ws_customer_links($viewer, $customer_type, $customer_id) : array();
    $brief['customer'] = ws_channel_customer_present($viewer, $channel, $customer_links);

    // "New sales quote" in the channel's menu: the quote editor opened on
    // the customer's current account, built here so the screen never names
    // an account itself; empty for whoever may not write ERP documents. The
    // reader is the signed-in person (ws_handle_action() builds the viewer
    // from validate_user()), whose read-only ERP right the constant holds.
    $quote_account_id = ws_channel_sales_quote_account($viewer, $channel, defined('USER_ERP_READONLY') && USER_ERP_READONLY, $customer_links);
    $brief['sales_quote_url'] = ($quote_account_id > 0)
        ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_erp_quote.php?account_id=' . $quote_account_id
        : '';

    // "New e-mail" in the channel's menu: a mailbox this person may send
    // from keeps its mail here (mail_compose.php).
    $brief['mail_new'] = function_exists('ws_mail_send_ready') && ws_mail_send_ready() && !empty($viewer['member'])
        && ws_mail_compose_in_channel(ws_mail_send_boxes($viewer), (int) $channel['id']);

    $brief['department'] = null;

    if ((int) $channel['department_id'] > 0) {
        $department = ws_department($channel['department_id']);

        if ($department) {
            $brief['department'] = array('id' => (int) $department['id'], 'name' => $department['name'], 'color' => $department['color']);
        }
    }

    // Whether the events of the records tied to it are written in it
    // (watch.php): null where that cannot be had.
    $brief['watch'] = function_exists('ws_watch_channel_state') ? ws_watch_channel_state($channel) : null;

    $brief['tab_counts'] = ws_channel_tab_counts($channel);

    // The channel's memory (channel_memory.php): its own tab where an agent
    // is in the channel, otherwise reached from the channel settings.
    $brief['memory'] = ws_memory_ready() ? array('tab' => ws_memory_tab_shown($channel['id'])) : null;

    // The newest status update, shown beside the name (status.php).
    $brief['status'] = function_exists('ws_status_channel_state') ? ws_status_channel_state($channel) : null;

    // A discussion (threads.php): what it is about, and no pin of its own.
    if (ws_channel_is_thread($channel)) {
        $thread = ws_thread($channel['id']);
        $brief['thread'] = $thread ? ws_thread_present($viewer, $thread, $channel) : null;
        $brief['can_pin'] = false;
        $brief['can_share'] = false;
    }

    // The reader's own messages waiting to be posted here
    // (scheduled_messages.php).
    $brief['scheduled_mine'] = (function_exists('ws_can_schedule_messages') && ws_can_schedule_messages($viewer))
        ? (int) db_value("SELECT COUNT(*) FROM ws_scheduled_actions
            WHERE channel_id = '" . (int) $channel['id'] . "' AND kind = 'message' AND created_by = '" . (int) $viewer['id'] . "' AND status IN ('active', 'failed')")
        : 0;

    return $brief;
}

/**
 * What the channel's tabs hold, for the marks beside their names: the
 * decisions and notes, the open tasks, the files posted, and whether the
 * summary is written. Three counts on indexes led by channel_id
 * (ws_messages.idx_kind and idx_touched, ws_tasks.idx_channel).
 *
 * @param array $channel
 * @return array decisions, tasks, files, summary
 */
function ws_channel_tab_counts($channel)
{
    $channel_id = (int) $channel['id'];

    return array(
        'decisions' => (int) db_value("SELECT COUNT(*) FROM ws_messages
            WHERE channel_id = '" . $channel_id . "' AND kind IN ('decision', 'note') AND deleted_at = 0"),
        'tasks'     => (int) db_value("SELECT COUNT(*) FROM ws_tasks
            WHERE channel_id = '" . $channel_id . "' AND status NOT IN ('done', 'cancelled') AND " . ws_task_live_sql()),
        // Every file of the channel, as ws_channel_file_rows() reads them
        // without its page limit: the tab says how many there are.
        'files'     => (int) db_value("SELECT COUNT(*) FROM ws_messages
            WHERE channel_id = '" . $channel_id . "' AND file_id > 0 AND deleted_at = 0"),
        'summary'   => (trim((string) ($channel['summary'] ?? '')) !== ''),
        // The notes written in it (notes.php): the Notes tab shows from one.
        'notes'     => function_exists('ws_note_channel_count') ? ws_note_channel_count($channel_id) : 0,
    );
}

/**
 * A channel name as it is kept: trimmed, the leading # dropped, spaces
 * collapsed, at most 80 characters.
 *
 * @param string $name
 * @return string
 */
function ws_channel_clean_name($name)
{
    $name = trim(preg_replace('/\s+/u', ' ', (string) $name));
    $name = ltrim($name, '# ');

    return mb_substr($name, 0, 80);
}

/**
 * Is the name taken by another open channel? Two channels called "acme" are
 * two places to look for the same conversation.
 *
 * @param string $name
 * @param int    $except_id
 * @return bool
 */
function ws_channel_name_taken($name, $except_id = 0)
{
    // A discussion is named after what it talks over, and the room of a
    // mailbox kept in no channel after its mailbox: neither is a place to
    // look among the channels.
    return (int) db_value("SELECT COUNT(*) FROM ws_channels
        WHERE archived_at = 0 AND kind NOT IN ('thread', 'mailbox', 'direct', 'assistant') AND LOWER(name) = LOWER('" . e($name) . "') AND id <> '" . (int) $except_id . "'") > 0;
}

/**
 * People as the mentions a system line names them by, comma separated.
 * Pure.
 *
 * @param int[] $user_ids
 * @return string
 */
function ws_channel_people_mentions($user_ids)
{
    $mentions = array();

    foreach ((array) $user_ids as $user_id) {
        if ((int) $user_id > 0) {
            $mentions[] = '<@user:' . (int) $user_id . '>';
        }
    }

    return implode(', ', $mentions);
}

/**
 * The line a person joining a public channel on their own writes in it.
 * Pure.
 *
 * @param int $user_id
 * @return string
 */
function ws_channel_join_line($user_id)
{
    return lang(array('string' => '{var:1} joined the channel', 'vars' => '<@user:' . (int) $user_id . '>'));
}

/**
 * The line of people brought into a channel by somebody; a discussion says
 * it in its own words, as its leaving line does. Pure.
 *
 * @param array $channel  the channel
 * @param int   $actor_id who brought them in
 * @param int[] $user_ids who came in
 * @return string the line, '' for nobody
 */
function ws_channel_added_line($channel, $actor_id, $user_ids)
{
    $people = ws_channel_people_mentions($user_ids);

    if ($people === '') {
        return '';
    }

    $vars = array('<@user:' . (int) $actor_id . '>', $people);

    return ((string) ($channel['kind'] ?? '') === 'thread')
        ? lang(array('string' => '{var:1} brought {var:2} into the discussion', 'vars' => $vars))
        : lang(array('string' => '{var:1} added {var:2}', 'vars' => $vars));
}

/**
 * The line a person going out of a channel writes in it: left on their own,
 * or removed by somebody who manages it. A concluded discussion is kept as
 * it was (threads.php), and an archived channel says only that it was
 * archived, so neither gets one. Pure.
 *
 * @param array  $channel   the channel as it was before
 * @param bool   $concluded a discussion already concluded
 * @param int    $actor_id  who did it
 * @param int    $user_id   who went out
 * @return string the line, '' for none
 */
function ws_channel_leave_line($channel, $concluded, $actor_id, $user_id)
{
    if ($concluded || ((int) ($channel['archived_at'] ?? 0) > 0)) {
        return '';
    }

    $vars = array('<@user:' . (int) $actor_id . '>', '<@user:' . (int) $user_id . '>');

    if ((int) $actor_id !== (int) $user_id) {
        return lang(array('string' => '{var:2} was removed by {var:1}', 'vars' => $vars));
    }

    return ((string) ($channel['kind'] ?? '') === 'thread')
        ? lang(array('string' => '{var:1} left the discussion', 'vars' => $vars))
        : lang(array('string' => '{var:1} left the channel', 'vars' => $vars));
}

/**
 * What follows the owner going out of a channel: the channel passes to the
 * member who has been in it longest ('owner'), or, with nobody left, a
 * channel other than a public one is archived ('archive'). Somebody else
 * going out changes neither (''). Pure.
 *
 * @param array $channel the channel as it was before
 * @param int   $user_id who went out
 * @param int   $next    the member in it longest after them, 0 for nobody
 * @return string owner | archive | ''
 */
function ws_channel_leave_outcome($channel, $user_id, $next)
{
    if ((int) ($channel['owner_user_id'] ?? 0) !== (int) $user_id) {
        return '';
    }

    if ((int) $next > 0) {
        return 'owner';
    }

    return ((string) ($channel['kind'] ?? '') !== 'public') ? 'archive' : '';
}

/**
 * The line written after the leave line for what followed it
 * (ws_channel_leave_outcome()): the new owner, or the archiving of a
 * channel nobody is left in. A discussion nobody is left in is concluded
 * instead and says so by its conclude line; a direct conversation, a talk
 * with an assistant and a channel archived before get none. Pure.
 *
 * @param array  $channel the channel as it was before
 * @param string $outcome ws_channel_leave_outcome()
 * @param int    $next    the new owner
 * @return string the line, '' for none
 */
function ws_channel_leave_after_line($channel, $outcome, $next)
{
    $kind = (string) ($channel['kind'] ?? '');

    if (in_array($kind, array('direct', 'assistant', 'mailbox'), true) || ((int) ($channel['archived_at'] ?? 0) > 0)) {
        return '';
    }

    if (($outcome === 'owner') && ((int) $next > 0)) {
        return ($kind === 'thread')
            ? lang(array('string' => '{var:1} is now the owner of this discussion.', 'vars' => '<@user:' . (int) $next . '>'))
            : lang(array('string' => '{var:1} is now the owner of this channel.', 'vars' => '<@user:' . (int) $next . '>'));
    }

    if (($outcome === 'archive') && ($kind !== 'thread')) {
        return lang('Nobody is left in this channel, so it was archived.');
    }

    return '';
}

/**
 * Why a channel cannot be handed to a person ("Make the owner"), '' when it
 * can. The channel's kind is asked first: nobody hands a direct message, a
 * mailbox's room or a talk with an assistant over, and a discussion keeps
 * its starter. Then the right to manage it, then the person: a member of the
 * channel, on the team, not its owner already. Pure.
 *
 * @param array $channel    the channel as it is
 * @param bool  $can_manage whether the actor manages it (ws_can_manage_channel())
 * @param int   $user_id    who is to be the owner
 * @param bool  $member     whether they are in the channel
 * @param bool  $in_team    whether they are on the team now
 * @return string kind | thread | archived | forbidden | owner | not_member | not_team | ''
 */
function ws_channel_owner_refusal($channel, $can_manage, $user_id, $member, $in_team)
{
    $kind = (string) ($channel['kind'] ?? '');

    if (in_array($kind, array('direct', 'mailbox', 'assistant'), true)) {
        return 'kind';
    }

    if ($kind === 'thread') {
        return 'thread';
    }

    if ((int) ($channel['archived_at'] ?? 0) > 0) {
        return 'archived';
    }

    if (!$can_manage) {
        return 'forbidden';
    }

    if (((int) $user_id > 0) && ((int) $user_id === (int) ($channel['owner_user_id'] ?? 0))) {
        return 'owner';
    }

    if (((int) $user_id <= 0) || !$member) {
        return 'not_member';
    }

    return $in_team ? '' : 'not_team';
}

/**
 * The words of a refusal of ws_channel_owner_refusal().
 *
 * @param string $code
 * @return string
 */
function ws_channel_owner_refusal_text($code)
{
    switch ((string) $code) {
        case 'kind':
            return lang('This conversation has no owner to hand over.');

        case 'thread':
            return lang('A discussion keeps the person who started it as its owner.');

        case 'archived':
            return lang('This channel is archived. It can be read but not written in.');

        case 'forbidden':
            return lang('Only the owner of the channel can change it.');

        case 'owner':
            return lang('This person is already the owner of the channel.');

        case 'not_member':
            return lang('Only a member of the channel can be made its owner.');

        case 'not_team':
            return lang('Only a member of the team can be made the owner of a channel.');
    }

    return '';
}

/**
 * The line a channel gets when it is handed to somebody. Pure.
 *
 * @param int $actor_id who handed it over
 * @param int $user_id  the new owner
 * @return string
 */
function ws_channel_owner_line($actor_id, $user_id)
{
    return lang(array('string' => '{var:1} made {var:2} the owner of this channel.', 'vars' => array('<@user:' . (int) $actor_id . '>', '<@user:' . (int) $user_id . '>')));
}

/**
 * The line a saved department writes in its channel for the people it
 * brought in, one line for them all. Pure.
 *
 * @param string $name     the department's name
 * @param int[]  $user_ids the people it brought in
 * @return string the line, '' when it brought nobody
 */
function ws_channel_department_line($name, $user_ids)
{
    $people = ws_channel_people_mentions($user_ids);

    if ($people === '') {
        return '';
    }

    return lang(array(
        'string' => 'The department “{var:1}” brought {var:2} into this channel.',
        'vars'   => array((string) $name, $people),
    ));
}

/**
 * Adds people to a channel; the ones who were not in it hear about it.
 *
 * @param array $viewer
 * @param array $channel
 * @param int[] $user_ids
 * @param bool  $announce write a line in the channel
 * @return int[] the people who were added
 */
function ws_channel_add_members($viewer, $channel, $user_ids, $announce = true)
{
    $added = array();
    $now = time();

    foreach ((array) $user_ids as $user_id) {
        $user_id = (int) $user_id;

        if (($user_id <= 0) || !ws_is_team_member($user_id) || ws_channel_membership($channel['id'], $user_id)) {
            continue;
        }

        // A room with a guest in it has staff in it and nobody else.
        if (((string) $channel['kind'] === 'guest') && ((int) (ws_rights_for_id($user_id)['role'] ?? 3) > 2)) {
            continue;
        }

        // A discussion takes in only people who read its channel.
        if (((string) $channel['kind'] === 'thread') && !ws_can_read_channel(ws_rights_for_id($user_id), ws_thread_parent_channel($channel))) {
            continue;
        }

        db("INSERT IGNORE INTO ws_channel_members (channel_id, user_id, role, last_read_id, joined_at)
            VALUES ('" . (int) $channel['id'] . "', '" . $user_id . "', 'member', '" . (int) $channel['last_message_id'] . "', '" . $now . "')");

        $added[] = $user_id;

        if ($user_id !== (int) $viewer['id']) {
            ws_notify($user_id, 'invited', array('channel_id' => $channel['id'], 'actor_id' => $viewer['id']));
        }
    }

    ws_channel_membership_forget();

    if (!empty($added)) {
        ws_channel_folder_access($channel, $added, true);

        // Back in a channel only its members read: what their inbox said
        // about it is theirs again.
        if ((string) $channel['kind'] !== 'public') {
            ws_inbox_reach_regained($channel, $added);
        }
    }

    if ($announce && !empty($added)) {
        ws_message_system($channel['id'], ws_channel_added_line($channel, (int) $viewer['id'], $added));

        // The scheduled actions that greet newcomers (scheduled.php). Not for
        // the people a channel is made with.
        if (function_exists('ws_scheduled_joined')) {
            ws_scheduled_joined(ws_channel($channel['id']), $added);
        }
    }

    return $added;
}

/**
 * Why the person may not make a channel about the contact they picked: the
 * user role (3) names only a contact filed in a contact group given to them
 * (ws_viewer_contacts_open()), as their contact search offers them and the
 * Workspace API asks (ws_api_channel_customer_write()). One outside reads
 * as a missing one. A contact the channel already has may stay.
 *
 * @param array      $viewer
 * @param array|null $customer from ws_customer_input()
 * @param array|null $channel  the channel being changed
 * @return string the error, '' when allowed or not a contact
 */
function ws_channel_customer_refusal($viewer, $customer, $channel = null)
{
    if (!is_array($customer) || !$customer['ok'] || ($customer['type'] !== 'contact') || ((int) $customer['id'] <= 0)) {
        return '';
    }

    if (is_array($channel) && (ws_channel_customer_of($channel) === array('contact', (int) $customer['id']))) {
        return '';
    }

    if (!empty(ws_viewer_contacts_open($viewer, array((int) $customer['id'])))) {
        return '';
    }

    return lang('That contact could not be found.');
}

/**
 * Creates a channel.
 *
 * @param array $viewer
 * @param array $data name, kind, topic, contact_id, department_id, members (ids), color, icon;
 *                    contact_groups true when the person picked the customer
 *                    (ws_channel_customer_refusal())
 * @return array ok, error, field, channel_id
 */
function ws_channel_create($viewer, $data)
{
    if (!$viewer['member']) {
        return array('ok' => false, 'error' => lang('Access denied.'), 'field' => '', 'channel_id' => 0);
    }

    $name = ws_channel_clean_name($data['name'] ?? '');

    if ($name === '') {
        return array('ok' => false, 'error' => lang('A channel needs a name.'), 'field' => 'name', 'channel_id' => 0);
    }

    if (ws_channel_name_taken($name)) {
        return array('ok' => false, 'error' => lang('There is already a channel with this name.'), 'field' => 'name', 'channel_id' => 0);
    }

    // Asked before anything is written: the channel is made in several steps.
    $icon = ws_channel_icon_check($data['icon'] ?? '');

    if (!$icon['ok']) {
        return array('ok' => false, 'error' => $icon['error'], 'field' => 'icon', 'channel_id' => 0);
    }

    $kind = (($data['kind'] ?? 'public') === 'private') ? 'private' : 'public';
    $customer = ws_customer_input($viewer, $data);
    $department_id = max(0, (int) ($data['department_id'] ?? 0));

    if (is_array($customer) && !$customer['ok']) {
        return array('ok' => false, 'error' => $customer['error'], 'field' => $customer['field'], 'channel_id' => 0);
    }

    // Only a customer the person picked meets the contact groups; a flow's
    // lead step opens its channel as its owner without the flag.
    $refused = !empty($data['contact_groups']) ? ws_channel_customer_refusal($viewer, $customer) : '';

    if ($refused !== '') {
        return array('ok' => false, 'error' => $refused, 'field' => 'customer', 'channel_id' => 0);
    }

    $contact_id = is_array($customer) ? (int) $customer['contact_id'] : 0;

    if (($department_id > 0) && !ws_department($department_id)) {
        $department_id = 0;
    }

    $now = time();

    db("INSERT INTO ws_channels (name, kind, topic, owner_user_id, contact_id, department_id, created_by, created_at, last_message_at)
        VALUES (
            '" . e($name) . "',
            '" . $kind . "',
            '" . e(mb_substr(trim((string) ($data['topic'] ?? '')), 0, 255)) . "',
            '" . (int) $viewer['id'] . "',
            '" . $contact_id . "',
            '" . $department_id . "',
            '" . (int) $viewer['id'] . "',
            '" . $now . "',
            '" . $now . "')");

    $channel_id = (int) mysqli_insert_id(db::$con);

    if ($channel_id <= 0) {
        return array('ok' => false, 'error' => lang('The channel could not be saved.'), 'field' => '', 'channel_id' => 0);
    }

    db("INSERT IGNORE INTO ws_channel_members (channel_id, user_id, role, joined_at)
        VALUES ('" . $channel_id . "', '" . (int) $viewer['id'] . "', 'owner', '" . $now . "')");

    ws_channel_membership_forget();

    if (is_array($customer) && ($customer['type'] !== '') && ws_customer_ready()) {
        db("UPDATE ws_channels SET " . implode(', ', ws_customer_set($customer)) . " WHERE id = '" . $channel_id . "'");
    }

    $channel = ws_channel($channel_id);

    ws_message_system($channel_id, lang(array(
        'string' => '{var:1} created this channel',
        'vars'   => array('<@user:' . (int) $viewer['id'] . '>'),
    )));

    ws_channel_add_members($viewer, ws_channel($channel_id), (array) ($data['members'] ?? array()), false);

    if (ws_channel_colors_ready() && (ws_palette_place($data['color'] ?? 0) > 0)) {
        db("UPDATE ws_channels SET color = '" . ws_palette_place($data['color']) . "' WHERE id = '" . $channel_id . "'");
    }

    if (($icon['icon'] !== '') && ws_channel_icons_ready()) {
        db("UPDATE ws_channels SET icon = '" . e($icon['icon']) . "' WHERE id = '" . $channel_id . "'");
    }

    // Made inside a group (staff): the access given on it lets its people in.
    $group_id = (int) ($data['group_id'] ?? 0);

    if (($group_id > 0) && ws_can_manage_groups($viewer) && ws_group($group_id)) {
        db("UPDATE ws_channels SET group_id = '" . $group_id . "' WHERE id = '" . $channel_id . "'");
        ws_group_sync_channel($viewer, ws_channel($channel_id), $group_id);
    }

    log_activity(lang(array('string' => 'workspace channel ({var:1}) was created', 'vars' => $name)), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('ok' => true, 'error' => '', 'field' => '', 'channel_id' => $channel_id);
}

/**
 * Renames a channel or changes its topic, customer, department, colour or
 * icon.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $data
 * @return array ok, error, field
 */
function ws_channel_update($viewer, $channel, $data)
{
    if (!ws_can_manage_channel($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('Only the owner of the channel can change it.'), 'field' => '');
    }

    $set = array();

    if (array_key_exists('name', $data)) {
        $name = ws_channel_clean_name($data['name']);

        if ($name === '') {
            return array('ok' => false, 'error' => lang('A channel needs a name.'), 'field' => 'name');
        }

        if (ws_channel_name_taken($name, $channel['id'])) {
            return array('ok' => false, 'error' => lang('There is already a channel with this name.'), 'field' => 'name');
        }

        $set[] = "name = '" . e($name) . "'";
    }

    if (array_key_exists('topic', $data)) {
        $set[] = "topic = '" . e(mb_substr(trim((string) $data['topic']), 0, 255)) . "'";
    }

    $customer = ws_customer_input($viewer, $data, $channel);

    if (is_array($customer)) {
        if (!$customer['ok']) {
            return array('ok' => false, 'error' => $customer['error'], 'field' => $customer['field']);
        }

        $refused = ws_channel_customer_refusal($viewer, $customer, $channel);

        if ($refused !== '') {
            return array('ok' => false, 'error' => $refused, 'field' => 'customer');
        }

        $set = array_merge($set, ws_customer_set($customer));
    }

    if (array_key_exists('department_id', $data)) {
        $department_id = max(0, (int) $data['department_id']);
        $set[] = "department_id = '" . ((($department_id > 0) && ws_department($department_id)) ? $department_id : 0) . "'";
    }

    if (array_key_exists('color', $data) && ws_channel_colors_ready()) {
        $set[] = "color = '" . ws_palette_place($data['color']) . "'";
    }

    // The icon is the channel's like its name: whoever may rename it may
    // choose one, from the list only.
    if (array_key_exists('icon', $data)) {
        $icon = ws_channel_icon_check($data['icon']);

        if (!$icon['ok']) {
            return array('ok' => false, 'error' => $icon['error'], 'field' => 'icon');
        }

        if (ws_channel_icons_ready()) {
            $set[] = "icon = '" . e($icon['icon']) . "'";
        }
    }

    // Whether the events of its records are written in it (watch.php); a
    // discussion and a guest's room never hear them.
    if (array_key_exists('watch', $data) && function_exists('ws_watch_channel_state') && (ws_watch_channel_state($channel) !== null)) {
        $set[] = "watch = '" . (!empty($data['watch']) ? 1 : 0) . "'";
    }

    if (!empty($set)) {
        db("UPDATE ws_channels SET " . implode(', ', $set) . " WHERE id = '" . (int) $channel['id'] . "'");

        // One line naming what the save changed (channel_state_lines.php).
        ws_channel_state_lines_write($channel, (int) $viewer['id'], is_array($customer));
    }

    // The channel's folder in the file manager keeps its name.
    if (isset($name) && ($name !== (string) $channel['name'])) {
        ws_channel_folder_rename($channel, $name);
    }

    return array('ok' => true, 'error' => '', 'field' => '');
}

/**
 * Opens a private channel to the whole team.
 *
 * @param array $viewer
 * @param array $channel
 * @return array ok, error
 */
function ws_channel_make_public($viewer, $channel)
{
    if ($channel['kind'] !== 'private') {
        return array('ok' => true, 'error' => '');
    }

    if (!ws_can_change_channel_kind($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('Only staff who are in the channel can make it public or private.'));
    }

    db("UPDATE ws_channels SET kind = 'public' WHERE id = '" . (int) $channel['id'] . "'");

    // The notes shared here follow: the whole team reads them now, and what
    // their inbox said about it.
    ws_channel_folder_access($channel, array(), true);
    ws_inbox_reach_regained($channel);

    ws_message_system($channel['id'], lang(array(
        'string' => '{var:1} opened this channel to the whole team. Everything written in it can now be read by every team member.',
        'vars'   => array('<@user:' . (int) $viewer['id'] . '>'),
    )));

    log_activity(lang(array('string' => 'workspace channel ({var:1}) was opened to the team', 'vars' => $channel['name'])), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('ok' => true, 'error' => '');
}

/**
 * May this person make the channel public or private? Staff only (Erdal,
 * 2026-09-26), and only from inside it: a private channel is changed by a
 * member of it, and the one who closes a public channel stays in it.
 *
 * @param array $viewer
 * @param array $channel
 * @return bool
 */
function ws_can_change_channel_kind($viewer, $channel)
{
    return is_array($channel) && $viewer['member'] && ($viewer['role'] < 3)
        && ((int) $channel['archived_at'] === 0)
        && in_array((string) $channel['kind'], array('public', 'private'), true)
        && (bool) ws_channel_membership($channel['id'], $viewer['id']);
}

/**
 * Closes a public channel: from now on only its members read it. Who is in
 * it stays in it; the others stop seeing it, what was written in it and the
 * notes shared only there. Files of the channel's folder were given to its
 * members all along, so the folder needs nothing.
 *
 * @param array $viewer
 * @param array $channel
 * @return array ok, error
 */
function ws_channel_make_private($viewer, $channel)
{
    if ($channel['kind'] !== 'public') {
        return array('ok' => true, 'error' => '');
    }

    if (!ws_can_change_channel_kind($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('Only staff who are in the channel can make it public or private.'));
    }

    db("UPDATE ws_channels SET kind = 'private' WHERE id = '" . (int) $channel['id'] . "'");

    ws_channel_folder_access($channel, array(), true);

    // The rest of the team no longer sees what their inbox said about it,
    // nor keeps its own highlights there.
    ws_inbox_reach_lost($channel);
    ws_highlights_reach_lost($channel);

    $members = (int) db_value("SELECT COUNT(*) FROM ws_channel_members WHERE channel_id = '" . (int) $channel['id'] . "'");

    ws_message_system($channel['id'], (($members === 1) ? lang(array('string' => '{var:1} made this channel private. From now on only its 1 member reads it; the rest of the team no longer sees it.', 'vars' => '<@user:' . (int) $viewer['id'] . '>')) : lang(array(
        'string' => '{var:1} made this channel private. From now on only its {var:2} members read it; the rest of the team no longer sees it.',
        'vars'   => array('<@user:' . (int) $viewer['id'] . '>', $members),
    ))));

    log_activity(lang(array('string' => 'workspace channel ({var:1}) was made private', 'vars' => $channel['name'])), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('ok' => true, 'error' => '');
}

/**
 * May the archive switch archive the channel or bring it back? Not a
 * discussion: it is concluded (ws_thread_close()), read only until its purge
 * deletes it, and never opened again. Bringing its channel row back would let
 * its people write in a discussion whose purge still waits; archiving it
 * would close it without concluding it, so it would never be purged.
 *
 * @param array|null $channel
 * @return bool
 */
function ws_channel_archivable($channel)
{
    return is_array($channel) && ((string) ($channel['kind'] ?? '') !== 'thread');
}

/**
 * Does the archive switch change the channel: archive an open one, or bring
 * back an archived one? Asking for what already is (a second tab, a double
 * click) writes nothing. Pure.
 *
 * @param array $channel
 * @param bool  $archive
 * @return bool
 */
function ws_channel_archive_changes($channel, $archive)
{
    return ((int) ($channel['archived_at'] ?? 0) > 0) !== (bool) $archive;
}

/**
 * A channel's row as it reads once brought back from the archive, to ask who
 * could write in it then. Pure.
 *
 * @param array|null $channel
 * @return array|null
 */
function ws_channel_unarchived($channel)
{
    return is_array($channel) ? array_merge($channel, array('archived_at' => 0)) : $channel;
}

/**
 * Archives a channel, or brings it back. Asking for what already is changes
 * nothing and writes no line (ws_channel_archive_changes()).
 *
 * A guest's link or an item's share link that would work again with the
 * channel is ended with the bring-back, before the channel is open, unless
 * $links is 'keep' and the person may keep them (channel_back.php). With
 * 'ask' nothing is written while there is one: the answer's ask names them.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param bool   $archive
 * @param string $links   end | keep | ask, when it is brought back
 * @return array ok, error, ask (ws_channel_back_ask(), with 'ask' alone)
 */
function ws_channel_archive($viewer, $channel, $archive = true, $links = 'end')
{
    if (!ws_can_manage_channel($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('Only the owner of the channel can change it.'));
    }

    if (!ws_channel_archivable($channel)) {
        return array('ok' => false, 'error' => lang('A discussion is concluded, not archived.'));
    }

    if (!ws_channel_archive_changes($channel, $archive)) {
        return array('ok' => true, 'error' => '');
    }

    if (!$archive && ws_channel_name_taken($channel['name'], $channel['id'])) {
        return array('ok' => false, 'error' => lang('There is already a channel with this name.'));
    }

    $back = $archive ? null : ws_channel_back($viewer, $channel);

    if ($back && ($links === 'ask') && ws_channel_back_any($back)) {
        return array('ok' => true, 'error' => '', 'ask' => ws_channel_back_ask($channel, $back));
    }

    $ended = ($back && !ws_channel_back_kept($back, $links)) ? ws_channel_back_end($viewer, $back) : null;

    db("UPDATE ws_channels SET archived_at = '" . ($archive ? time() : 0) . "' WHERE id = '" . (int) $channel['id'] . "'");

    $actor = '<@user:' . (int) $viewer['id'] . '>';

    ws_message_system($channel['id'], $archive
        ? lang(array('string' => '{var:1} archived this channel', 'vars' => $actor))
        : lang(array('string' => '{var:1} brought this channel back', 'vars' => $actor)));

    if ($ended) {
        ws_channel_back_ended_lines($viewer, $channel, $ended);
    }

    return array('ok' => true, 'error' => '');
}

/**
 * Joins a public channel.
 *
 * @param array $viewer
 * @param array $channel
 * @return array ok, error
 */
function ws_channel_join($viewer, $channel)
{
    if (($channel['kind'] !== 'public') || !$viewer['member']) {
        return array('ok' => false, 'error' => lang('Access denied.'));
    }

    if (!ws_channel_membership($channel['id'], $viewer['id'])) {
        db("INSERT IGNORE INTO ws_channel_members (channel_id, user_id, role, last_read_id, joined_at)
            VALUES ('" . (int) $channel['id'] . "', '" . (int) $viewer['id'] . "', 'member', '" . (int) $channel['last_message_id'] . "', '" . time() . "')");

        ws_channel_membership_forget();
        ws_channel_folder_access($channel, array((int) $viewer['id']), true);

        if ((int) ($channel['archived_at'] ?? 0) === 0) {
            ws_message_system($channel['id'], ws_channel_join_line((int) $viewer['id']));
        }

        if (function_exists('ws_scheduled_joined')) {
            ws_scheduled_joined($channel, array((int) $viewer['id']));
        }
    }

    return array('ok' => true, 'error' => '');
}

/**
 * Leaves a channel. An owner who leaves hands the channel to the member who
 * has been in it longest; a private channel nobody is left in stays, archived.
 *
 * @param array $viewer
 * @param array $channel
 * @param int   $user_id someone else, removed by the owner
 * @return array ok, error
 */
function ws_channel_leave($viewer, $channel, $user_id = 0)
{
    // Who reads a mailbox kept in no channel is chosen on the mailbox.
    if (ws_channel_is_mailbox($channel)) {
        return array('ok' => false, 'error' => lang('The people of a mailbox are chosen in its settings.'));
    }

    $user_id = ((int) $user_id > 0) ? (int) $user_id : (int) $viewer['id'];

    if (($user_id !== (int) $viewer['id']) && !ws_can_manage_channel($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('Only the owner of the channel can change it.'));
    }

    $membership = ws_channel_membership($channel['id'], $user_id);

    if (!$membership) {
        return array('ok' => true, 'error' => '');
    }

    db("DELETE FROM ws_channel_members WHERE channel_id = '" . (int) $channel['id'] . "' AND user_id = '" . $user_id . "'");
    ws_channel_membership_forget();

    // Out of the channel, out of its folder, and out of what their inbox
    // said about it.
    ws_channel_folder_access($channel, array($user_id), false);
    ws_inbox_reach_lost($channel, array($user_id));
    ws_highlights_reach_lost($channel, array($user_id));

    $next = 0;

    // The member of the team in it longest; with nobody of the team left,
    // any member, so that a channel with members is not archived.
    if ((int) $channel['owner_user_id'] === $user_id) {
        $next = ws_channel_gone_successor($channel['id'], $user_id);

        if ($next <= 0) {
            $next = (int) db_value("SELECT user_id FROM ws_channel_members WHERE channel_id = '" . (int) $channel['id'] . "' ORDER BY joined_at LIMIT 1");
        }
    }

    $outcome = ws_channel_leave_outcome($channel, $user_id, $next);

    if ($outcome === 'owner') {
        db("UPDATE ws_channels SET owner_user_id = '" . $next . "' WHERE id = '" . (int) $channel['id'] . "'");
        db("UPDATE ws_channel_members SET role = 'owner' WHERE channel_id = '" . (int) $channel['id'] . "' AND user_id = '" . $next . "'");
    } elseif ($outcome === 'archive') {
        db("UPDATE ws_channels SET archived_at = '" . time() . "' WHERE id = '" . (int) $channel['id'] . "'");
    }

    // A concluded discussion is kept as it was (threads.php): no line.
    $thread = (($channel['kind'] === 'thread') && function_exists('ws_thread')) ? ws_thread($channel['id']) : null;
    $concluded = $thread && ((int) $thread['closed_at'] > 0);

    $line = ws_channel_leave_line($channel, $concluded, (int) $viewer['id'], $user_id);

    if ($line !== '') {
        ws_message_system($channel['id'], $line);
    }

    // What followed the leave is said after it: the new owner, or the
    // archiving of a channel nobody is left in. A discussion says it by its
    // conclude line below.
    $after = ws_channel_leave_after_line($channel, $outcome, $next);

    if ($after !== '') {
        ws_message_system($channel['id'], $after);
    }

    // The new owner hears it, unless they did it themselves.
    if (($outcome === 'owner') && ($next !== (int) $viewer['id']) && !in_array((string) $channel['kind'], array('direct', 'assistant'), true)) {
        ws_notify($next, 'owner', array('channel_id' => $channel['id'], 'actor_id' => $viewer['id']));
    }

    // Somebody removed by another hears it, in every kind of channel; the
    // line outlives their reach of it (ws_inbox_kind_outlives_reach()).
    if ($user_id !== (int) $viewer['id']) {
        ws_notify($user_id, 'removed', array('channel_id' => $channel['id'], 'actor_id' => $viewer['id']));
    }

    // A discussion its last person left is concluded, whichever door they
    // left by; the bar under its message counts its people again.
    if ($thread) {
        ws_thread_conclude_left($channel, $thread, (int) $viewer['id']);
        ws_message_touch((int) $thread['message_id']);
    }

    return array('ok' => true, 'error' => '');
}

/**
 * Whether a person is on the team now (ws_team_condition()): not disabled,
 * not taken out on Team and working hours, holding the Workspace.
 *
 * @param int $user_id
 * @return bool
 */
function ws_channel_owner_in_team($user_id)
{
    if ((int) $user_id <= 0) {
        return false;
    }

    return (int) db_value("SELECT u.user_id FROM user u
            LEFT JOIN ws_profiles p ON p.user_id = u.user_id
        WHERE u.user_id = '" . (int) $user_id . "' AND " . ws_team_condition()) > 0;
}

/**
 * Whether the viewer may hand a channel to a person, the panel's "Make the
 * owner" and POST /workspace/channels/{id}/owner alike.
 *
 * @param array $viewer
 * @param array $channel
 * @param int   $user_id
 * @return array ok, code (ws_channel_owner_refusal()), error
 */
function ws_channel_owner_check($viewer, $channel, $user_id)
{
    $user_id = (int) $user_id;
    $member = ($user_id > 0) && (bool) ws_channel_membership($channel['id'], $user_id);
    $code = ws_channel_owner_refusal($channel, ws_can_manage_channel($viewer, $channel), $user_id, $member, $member && ws_channel_owner_in_team($user_id));

    return array('ok' => ($code === ''), 'code' => $code, 'error' => ws_channel_owner_refusal_text($code));
}

/**
 * Hands a channel to one of its members: the channel row and both roles, the
 * line "{actor} made {person} the owner of this channel." and the `owner`
 * notification, unless the new owner did it themselves. The owner before
 * stays a member.
 *
 * @param array $viewer
 * @param array $channel
 * @param int   $user_id
 * @return array ok, code, error
 */
function ws_channel_make_owner($viewer, $channel, $user_id)
{
    $user_id = (int) $user_id;
    $checked = ws_channel_owner_check($viewer, $channel, $user_id);

    if (!$checked['ok']) {
        return $checked;
    }

    $id = (int) $channel['id'];

    db("UPDATE ws_channels SET owner_user_id = '" . $user_id . "' WHERE id = '" . $id . "'");
    db("UPDATE ws_channel_members SET role = 'member' WHERE channel_id = '" . $id . "' AND role = 'owner' AND user_id <> '" . $user_id . "'");
    db("UPDATE ws_channel_members SET role = 'owner' WHERE channel_id = '" . $id . "' AND user_id = '" . $user_id . "'");
    ws_channel_membership_forget();

    ws_message_system($channel['id'], ws_channel_owner_line((int) $viewer['id'], $user_id));

    if ($user_id !== (int) $viewer['id']) {
        ws_notify($user_id, 'owner', array('channel_id' => $id, 'actor_id' => (int) $viewer['id']));
    }

    return $checked;
}

/**
 * Opens a private channel an administrator is not in, for inspection.
 *
 * Reading is all it grants, and it is never quiet: the channel gets a line
 * saying who opened it, and the activity log keeps it.
 *
 * @param array $viewer
 * @param array $channel
 * @return array ok, error
 */
function ws_channel_audit_open($viewer, $channel)
{
    if (($viewer['role'] >= 3) || !$viewer['member'] || ($channel['kind'] !== 'private')) {
        return array('ok' => false, 'error' => lang('Access denied.'));
    }

    if (ws_channel_membership($channel['id'], $viewer['id']) || ws_audit_open($channel['id'], $viewer)) {
        return array('ok' => true, 'error' => '');
    }

    if (!ws_can_audit_channel($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('A member of staff is in this private channel. It cannot be opened for inspection.'));
    }

    $_SESSION['software']['ws_audit'][(int) $channel['id']] = time();

    ws_message_system($channel['id'], lang(array(
        'string' => '{var:1} opened this private channel for inspection',
        'vars'   => array('<@user:' . (int) $viewer['id'] . '>'),
    )));

    log_activity(lang(array('string' => 'private workspace channel ({var:1}) was opened for inspection', 'vars' => $channel['name'])), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('ok' => true, 'error' => '');
}

/**
 * The private channels an administrator could open for inspection: their
 * names, owners and sizes, never their content.
 *
 * @param array $viewer
 * @return array[]
 */
function ws_private_channels_for_audit($viewer)
{
    if ($viewer['role'] >= 3) {
        return array();
    }

    $rows = (array) db_items("SELECT c.id, c.name, c.topic, c.owner_user_id, c.archived_at,
            (SELECT COUNT(*) FROM ws_channel_members m WHERE m.channel_id = c.id) AS member_count
        FROM ws_channels c
        LEFT JOIN ws_channel_members me ON me.channel_id = c.id AND me.user_id = '" . (int) $viewer['id'] . "'
        WHERE c.kind = 'private' AND me.user_id IS NULL
        ORDER BY c.name");

    $out = array();

    foreach ($rows as $row) {
        $out[] = array(
            'id'       => (int) $row['id'],
            'name'     => (string) $row['name'],
            'topic'    => (string) $row['topic'],
            'owner'    => ws_person_name($row['owner_user_id']),
            'members'  => (int) $row['member_count'],
            'archived' => ((int) $row['archived_at'] > 0),
            'opened'   => ws_audit_open($row['id'], $viewer),
            // A member of staff is in it: listed, never opened.
            'locked'   => ws_channel_has_staff($row['id']),
        );
    }

    return $out;
}

/**
 * Keeps the channel's summary: the plan, the people to call, the rules - the
 * page a newcomer reads first.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param string $summary
 * @return array ok, error
 */
function ws_channel_set_summary($viewer, $channel, $summary)
{
    if (!ws_can_post_channel($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('You cannot post in that channel.'));
    }

    $summary = mb_substr(ws_tokens_normalise(trim((string) $summary)), 0, 20000);
    $changed = ($summary !== (string) ($channel['summary'] ?? ''));

    db("UPDATE ws_channels SET
            summary = '" . e($summary) . "',
            summary_updated_by = '" . (int) $viewer['id'] . "',
            summary_updated_at = '" . time() . "'
        WHERE id = '" . (int) $channel['id'] . "'");

    // The line names no words of the summary: the summary is read in its pane.
    if ($changed && ws_channel_state_line_due($channel)) {
        ws_message_system((int) $channel['id'], ws_channel_summary_line((int) $viewer['id']));
    }

    return array('ok' => true, 'error' => '');
}

/**
 * How loudly a channel may call for this person.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param string $notify all | mentions | none
 * @return array ok, error
 */
function ws_channel_set_notify($viewer, $channel, $notify)
{
    if (!in_array($notify, array('all', 'mentions', 'none'), true)) {
        return array('ok' => false, 'error' => lang('Invalid request.'));
    }

    if (!ws_channel_membership($channel['id'], $viewer['id'])) {
        $join = ws_channel_join($viewer, $channel);

        if (!$join['ok']) {
            return $join;
        }
    }

    db("UPDATE ws_channel_members SET notify = '" . e($notify) . "'
        WHERE channel_id = '" . (int) $channel['id'] . "' AND user_id = '" . (int) $viewer['id'] . "'");

    ws_channel_membership_forget();

    return array('ok' => true, 'error' => '');
}

/**
 * The WHERE condition of the reader's unread notification lines in a channel
 * up to a message: every kind but a call's, and the lines that name no
 * message. A call's line in a conversation of two is read only by accepting
 * or declining it, and a missed call's stays unread; a group's call line is
 * read by opening the channel too ($group, call_notice.php). Ids are bare
 * integers: a quoted id makes MySQL 8 compare as text ('9' > '157'). Pure.
 *
 * @param int  $channel_id
 * @param int  $user_id
 * @param int  $message_id read up to this message; 0 or less reads only the lines with no message
 * @param bool $group      the channel has three people or more
 * @return string empty when there is no channel or no reader
 */
function ws_channel_notices_condition($channel_id, $user_id, $message_id, $group = false)
{
    $channel_id = (int) $channel_id;
    $user_id = (int) $user_id;
    $message_id = max(0, (int) $message_id);

    if (($channel_id <= 0) || ($user_id <= 0)) {
        return '';
    }

    return "user_id = " . $user_id . " AND channel_id = " . $channel_id . " AND read_at = 0" . ($group ? '' : " AND kind <> 'call'") . " AND (message_id = 0 OR message_id <= " . $message_id . ")";
}

/**
 * Marks read the reader's notification lines of a channel up to a message,
 * whatever their kind, member or not: a notification is done once its place
 * is opened. The bell follows.
 *
 * @param int $channel_id
 * @param int $user_id
 * @param int $message_id
 */
function ws_channel_notices_read($channel_id, $user_id, $message_id)
{
    $group = function_exists('ws_call_channel_people') && (ws_call_channel_people($channel_id) > 2);
    $where = ws_channel_notices_condition($channel_id, $user_id, $message_id, $group);

    if ($where === '') {
        return;
    }

    db("UPDATE ws_inbox SET read_at = '" . time() . "' WHERE " . $where);

    if (mysqli_affected_rows(db::$con) > 0) {
        ws_bell_sync_read($user_id);
    }
}

/**
 * Marks a channel read up to a message, and its notification lines with it.
 *
 * @param int $channel_id
 * @param int $user_id
 * @param int $message_id
 */
function ws_channel_mark_read($channel_id, $user_id, $message_id)
{
    $message_id = (int) $message_id;

    ws_channel_notices_read($channel_id, $user_id, $message_id);

    if ($message_id <= 0) {
        return;
    }

    // A bare integer: a quoted id makes MySQL 8 compare as text ('9' > '157').
    db("UPDATE ws_channel_members SET last_read_id = GREATEST(last_read_id, " . $message_id . ")
        WHERE channel_id = '" . (int) $channel_id . "' AND user_id = '" . (int) $user_id . "'");
}

/**
 * The read mark "Mark as unread" leaves: the message before the chosen one,
 * so that it and every message after it count as unread again. Unlike
 * ws_channel_mark_read() the mark may move back. A channel, a discussion, a
 * direct message and a guest's room have it; a talk with an assistant and a
 * mailbox's room do not, nor a system line or a message of an earlier
 * version (at or under the floor), which no unread count would show.
 *
 * @param array      $channel    the channel row
 * @param array|null $membership the person's ws_channel_members row; null when not in the channel
 * @param array|null $message    the chosen message row
 * @param int        $floor      ws_channel_floor() of the channel
 * @return int|string the new last_read_id, or why it cannot be set
 */
function ws_channel_unread_mark($channel, $membership, $message, $floor = 0)
{
    if (in_array((string) ($channel['kind'] ?? ''), array('assistant', 'mailbox'), true)) {
        return lang('Messages here cannot be marked as unread.');
    }

    if (!is_array($membership)) {
        return lang('Only the people in a channel keep a read mark in it.');
    }

    if (!is_array($message) || ((int) $message['channel_id'] !== (int) $channel['id']) || ((int) $message['id'] <= (int) $floor)) {
        return lang('That message could not be found.');
    }

    if (((string) $message['kind'] === 'system') || ((string) ($message['sender_kind'] ?? '') === 'system')) {
        return lang('Messages here cannot be marked as unread.');
    }

    return (int) $message['id'] - 1;
}

/**
 * Whether the person may mark a message of the channel as unread, and the
 * mark it would leave; read by the panel's action and the Site API's route
 * before either writes. The caller has checked that the channel can be read.
 *
 * @param array $viewer     ws_viewer()
 * @param array $channel
 * @param int   $message_id
 * @return array ok, and mark or error
 */
function ws_channel_unread_check($viewer, $channel, $message_id)
{
    $mark = ws_channel_unread_mark($channel, ws_channel_membership($channel['id'], $viewer['id']), ws_message((int) $message_id), ws_channel_floor($channel['id']));

    return is_string($mark) ? array('ok' => false, 'error' => $mark) : array('ok' => true, 'mark' => $mark);
}

/**
 * Sets the person's own read mark in a channel, back as well as forward
 * ("Mark as unread", ws_channel_unread_check()). Nobody else's mark, no
 * notification line and no read receipt changes.
 *
 * @param int $channel_id
 * @param int $user_id
 * @param int $mark
 */
function ws_channel_mark_unread($channel_id, $user_id, $mark)
{
    db("UPDATE ws_channel_members SET last_read_id = " . max(0, (int) $mark) . "
        WHERE channel_id = '" . (int) $channel_id . "' AND user_id = '" . (int) $user_id . "'");
}

/**
 * Which channels "Mark all as read" reads, and up to which message: a
 * membership row whose channel's newest message is past the reader's mark,
 * and a channel the reader holds an unread notification line in, joined or
 * not (last_read_id null). Direct messages and talks with an assistant are
 * read like any channel, as the Unread filter lists them; a mailbox room is
 * left out. A channel met twice is read once, up to its newest message (0
 * when it has none).
 *
 * @param array[] $rows channel_id, last_read_id, newest_id, optional notices (unread lines) and kind
 * @return int[] channel id => message id to mark read up to
 */
function ws_read_all_marks($rows)
{
    $out = array();

    foreach ((array) $rows as $row) {
        $channel_id = (int) ($row['channel_id'] ?? 0);
        $newest = (int) ($row['newest_id'] ?? 0);
        $past_mark = ($row['last_read_id'] ?? null) !== null && ($newest > (int) $row['last_read_id']);

        if (($channel_id <= 0) || ((string) ($row['kind'] ?? '') === 'mailbox')) {
            continue;
        }

        if ($past_mark || ((int) ($row['notices'] ?? 0) > 0)) {
            $out[$channel_id] = max($newest, $out[$channel_id] ?? 0);
        }
    }

    return $out;
}

/**
 * Marks read every channel and discussion the reader is a member of, muted
 * ones too, each up to its last message, as if each were opened: the read
 * mark and the inbox and bell rows of those messages. A channel the reader
 * holds an unread notification line in is read too, joined or not. Direct
 * messages and talks with an assistant are read too; archived channels and
 * mailbox rooms are left alone; nothing else is written (no read receipt,
 * no answer).
 *
 * @param array $viewer ws_viewer()
 * @return int how many conversations were marked
 */
function ws_read_all($viewer)
{
    if (empty($viewer['member'])) {
        return 0;
    }

    $me = (int) $viewer['id'];
    $rows = (array) db_items("SELECT m.channel_id, m.last_read_id, MAX(msg.id) AS newest_id
        FROM ws_channel_members m
        INNER JOIN ws_channels c ON c.id = m.channel_id AND c.archived_at = 0 AND c.kind <> 'mailbox'
        INNER JOIN ws_messages msg ON msg.channel_id = m.channel_id AND msg.id > m.last_read_id
        WHERE m.user_id = '" . $me . "'
        GROUP BY m.channel_id, m.last_read_id");
    // The channels holding the reader's unread lines, joined or not.
    $notice_rows = (array) db_items("SELECT i.channel_id, c.kind, COUNT(*) AS notices, MAX(m.last_read_id) AS last_read_id,
            (SELECT MAX(msg.id) FROM ws_messages msg WHERE msg.channel_id = i.channel_id) AS newest_id
        FROM ws_inbox i
        INNER JOIN ws_channels c ON c.id = i.channel_id AND c.archived_at = 0 AND c.kind <> 'mailbox'
        LEFT JOIN ws_channel_members m ON m.channel_id = i.channel_id AND m.user_id = " . $me . "
        WHERE i.user_id = " . $me . " AND i.read_at = 0 AND i.channel_id > 0
        GROUP BY i.channel_id, c.kind");
    $marked = 0;

    foreach (ws_read_all_marks(array_merge($rows, $notice_rows)) as $channel_id => $message_id) {
        if (!ws_can_read_channel($viewer, ws_channel($channel_id))) {
            continue;
        }

        ws_channel_mark_read($channel_id, $me, $message_id);
        $marked++;
    }

    return $marked;
}

/**
 * On a workspace that has no channel yet, the first visitor finds one: a
 * public "general" channel for the whole team, with everyone in it.
 *
 * @param array $viewer
 */
function ws_ensure_first_channel($viewer)
{
    // The room of a mailbox kept in no channel is no channel to find.
    if (!$viewer['member'] || ((int) db_value("SELECT COUNT(*) FROM ws_channels WHERE kind NOT IN ('mailbox', 'direct', 'assistant')") > 0)) {
        return;
    }

    $result = ws_channel_create($viewer, array(
        'name'  => lang('general'),
        'kind'  => 'public',
        'topic' => lang('Anything the whole team should know.'),
    ));

    if ($result['ok']) {
        $channel = ws_channel($result['channel_id']);
        $now = time();

        foreach (ws_team_ids() as $user_id) {
            db("INSERT IGNORE INTO ws_channel_members (channel_id, user_id, role, joined_at)
                VALUES ('" . (int) $channel['id'] . "', '" . (int) $user_id . "', 'member', '" . $now . "')");
        }

        ws_channel_membership_forget();
    }
}

/**
 * The channels tied to a customer.
 *
 * @param array $viewer
 * @param int   $contact_id
 * @return array[]
 */
function ws_contact_channels($viewer, $contact_id)
{
    $out = array();

    foreach ((array) db_items("SELECT * FROM ws_channels WHERE contact_id = '" . (int) $contact_id . "'" . pg_contact_since_sql('ws_channels', $contact_id) . " ORDER BY archived_at, last_message_at DESC") as $channel) {
        if (ws_can_read_channel($viewer, $channel)) {
            $out[] = ws_channel_brief($channel);
        }
    }

    return $out;
}

/**
 * Can a person pin and order their channels yet (4.84)?
 *
 * @return bool
 */
function ws_channel_order_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_channel_members', 'pinned');
    }

    return $ready;
}

/**
 * Pins a channel to the top of this person's list, or takes the pin off.
 *
 * @param array $viewer
 * @param array $channel
 * @param bool  $pinned
 * @return array ok, error
 */
function ws_channel_pin($viewer, $channel, $pinned)
{
    if (!ws_channel_order_ready()) {
        return array('ok' => false, 'error' => lang('The workspace is not installed yet: the database has to be updated first.'));
    }

    // Pinning is for a channel one is in; a public one is joined on the way.
    if (!ws_channel_membership($channel['id'], $viewer['id'])) {
        $joined = ws_channel_join($viewer, $channel);

        if (!$joined['ok']) {
            return $joined;
        }
    }

    db("UPDATE ws_channel_members SET pinned = '" . ($pinned ? 1 : 0) . "'
        WHERE channel_id = '" . (int) $channel['id'] . "' AND user_id = '" . (int) $viewer['id'] . "'");

    ws_channel_membership_forget();

    return array('ok' => true, 'error' => '');
}

/**
 * Keeps the order this person dragged their channels into.
 *
 * @param array $viewer
 * @param int[] $channel_ids in the order wanted
 * @return array ok, error
 */
function ws_channel_order($viewer, $channel_ids)
{
    if (!ws_channel_order_ready()) {
        return array('ok' => false, 'error' => lang('The workspace is not installed yet: the database has to be updated first.'));
    }

    $position = 0;

    foreach ((array) $channel_ids as $channel_id) {
        $position++;

        db("UPDATE ws_channel_members SET sort = '" . $position . "'
            WHERE channel_id = '" . (int) $channel_id . "' AND user_id = '" . (int) $viewer['id'] . "'");
    }

    return array('ok' => true, 'error' => '');
}

/**
 * Moves a channel to a place in this person's own order, the way dragging it
 * in the list does, and numbers the channels they are in again from the top
 * as the list shows them. Pinned channels come first: a pinned one takes a
 * place among them, any other one after them, and a place past either end
 * is taken as the nearest it can be. A public channel is joined on the way.
 *
 * @param array $viewer
 * @param array $channel
 * @param int   $place 1 for the top; 0 keeps the place it holds now
 * @return array ok, error
 */
function ws_channel_place($viewer, $channel, $place = 0)
{
    if (!ws_channel_order_ready()) {
        return array('ok' => false, 'error' => lang('The workspace is not installed yet: the database has to be updated first.'));
    }

    if (!ws_channel_membership($channel['id'], $viewer['id'])) {
        $joined = ws_channel_join($viewer, $channel);

        if (!$joined['ok']) {
            return $joined;
        }
    }

    // The channels of the same list (open or archived) in the order
    // ws_channels_for() gives them.
    $rows = (array) db_items("SELECT c.id, m.pinned
        FROM ws_channels c
        INNER JOIN ws_channel_members m ON m.channel_id = c.id AND m.user_id = '" . (int) $viewer['id'] . "'
        WHERE c.archived_at " . (((int) $channel['archived_at'] > 0) ? '> 0' : '= 0') . " AND c.kind NOT IN ('thread', 'mailbox', 'direct', 'assistant')
        ORDER BY (m.pinned = 1) DESC, (m.sort = 0), m.sort, c.name");

    $ids = array();
    $pinned = 0;
    $is_pinned = false;
    $held = 0;

    foreach ($rows as $row) {
        if ((int) $row['id'] === (int) $channel['id']) {
            $is_pinned = !empty($row['pinned']);
            $held = count($ids) + 1;
            continue;
        }

        $ids[] = (int) $row['id'];
        $pinned += empty($row['pinned']) ? 0 : 1;
    }

    $place = ((int) $place > 0) ? (int) $place : (($held > 0) ? $held : count($ids) + 1);
    $place = $is_pinned ? min($place, $pinned + 1) : max($place, $pinned + 1);
    $place = max(1, min($place, count($ids) + 1));

    array_splice($ids, $place - 1, 0, array((int) $channel['id']));

    return ws_channel_order($viewer, $ids);
}
