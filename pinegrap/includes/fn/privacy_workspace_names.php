<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An erased person's name in what the Workspace wrote by itself: the name of
 * a customer channel, a guest's name and the Workspace's own lines in the
 * rooms of the person. A room is theirs by its customer, never by a name;
 * what people wrote stays and is listed (privacy_names_left.php), and so
 * does an e-mail, SMS or WhatsApp conversation.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit('No direct script access allowed.');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_copied_texts.php');

/**
 * Whether a text is one of the names and nothing else: case, spaces and
 * Turkish letters aside. Pure.
 *
 * @param string   $text
 * @param string[] $names
 * @return bool
 */
function pg_privacy_ws_is_name($text, array $names)
{
    $pattern = pg_privacy_names_pattern($names, true);

    return ($pattern !== '') && (preg_match($pattern, (string) $text) === 1)
        && (preg_replace('/[\s\p{Z}]+/u', '', (string) preg_replace($pattern, '', (string) $text, 1)) === '');
}

/**
 * The name a channel of the person carries from now on, or '' when it
 * stays. Replaced is only a name the software made: the customer's name,
 * numbered or not ("Ada Deniz (2)"), and the guest's part of a guest room's
 * ("Guest · Ada Deniz · Order"). Pure.
 *
 * @param array    $channel  name, kind
 * @param string[] $made     what the software names a channel of theirs after
 * @param string[] $guests   the replaced guest names of the room
 * @param string   $name     what stands there from now on
 * @return string
 */
function pg_privacy_ws_channel_name(array $channel, array $made, array $guests, $name)
{
    $old = trim((string) $channel['name']);

    if ((string) $channel['kind'] === 'guest') {
        $parts = explode(' · ', $old);

        if ($guests && isset($parts[1]) && pg_privacy_ws_is_name(preg_replace('/ \(\d+\)$/', '', $parts[1]), $guests)) {
            $parts[1] = $name;

            return implode(' · ', $parts);
        }
    }

    $bare = mb_strtolower((string) preg_replace('/ \(\d+\)$/', '', $old), 'UTF-8');

    foreach ($made as $candidate) {
        // Cut as ws_lead_channel_names() cuts a long one to make room for
        // its number.
        $candidate = mb_strtolower(mb_substr(trim((string) $candidate), 0, 80), 'UTF-8');

        if (($candidate !== '') && (($bare === $candidate) || (($bare !== mb_strtolower($old, 'UTF-8')) && (mb_strlen($bare, 'UTF-8') >= 75) && (strpos($candidate, $bare) === 0)))) {
            return $name;
        }
    }

    return '';
}

/**
 * What an erasure changes in the Workspace's names, for its entries
 * ws_channels, ws_guests, ws_guest_sessions and ws_own_lines. Read before
 * anything is written.
 *
 * @param array $scope  see pg_privacy_copied_scope(), with its names
 * @return array  the scope with ws_channel_ids, ws_guest_ids,
 *                ws_room_guest_ids, ws_line_ids, ws_named_channel_ids (whose
 *                name is replaced whole), ws_room_ids (every room of
 *                theirs), ws_conversations (how many of their conversations
 *                stay) and ws_names (channels: id => the columns written;
 *                lines: id => the pattern of the names in it)
 */
function pg_privacy_ws_names_scope(array $scope)
{
    $scope += array('ws_channel_ids' => array(), 'ws_guest_ids' => array(), 'ws_room_guest_ids' => array(), 'ws_line_ids' => array(), 'ws_named_channel_ids' => array(), 'ws_room_ids' => array(),
        'ws_conversations' => pg_privacy_ws_conversations($scope), 'ws_names' => array('channels' => array(), 'lines' => array()));

    if (!pg_schema_has('ws_channels', 'contact_id')) {
        return $scope;
    }

    $name = lang('Deleted customer');
    $names = (array) $scope['names'];
    $typed = pg_schema_has('ws_channels', 'customer_type');
    $tie = function ($type, $ids) use ($typed) {
        $in = $typed ? _pg_privacy_export_in('customer_id', (array) $ids) : '';

        return ($in === '') ? '' : "(customer_type = '" . $type . "' AND " . $in . ')';
    };
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    $where = _pg_privacy_export_any(array(pg_privacy_scope_contact_rows('ws_channels', $scope), $tie('contact', pg_privacy_scope_contact_numbers($scope)),
        $tie('user_account', $scope['user_ids']), $tie('erp_account', $scope['account_ids'])));
    $channels = ($where === '') ? array() : (array) db_items("SELECT id, name, kind, topic, contact_id" . ($typed ? ', customer_type, customer_id' : '') . " FROM ws_channels WHERE " . $where . " ORDER BY id");

    if (!$channels) {
        return $scope;
    }

    $made = array_merge($names, pg_privacy_ws_made_names((array) $scope['contact_ids']));
    $whole = pg_privacy_names_pattern($names);
    $guests = array();
    $ids = _pg_privacy_export_column($channels, 'id');
    // The rooms an earlier run of the same erasure cleared stay in the list.
    $scope['ws_room_ids'] = array_values(array_unique(array_merge(array_map('intval', $scope['ws_room_ids']), array_map('intval', $ids))));

    foreach (pg_schema_has('ws_guests', 'name') ? (array) db_items("SELECT id, channel_id, name FROM ws_guests WHERE " . _pg_privacy_export_in('channel_id', $ids)) : array() as $guest) {
        $scope['ws_room_guest_ids'][] = (int) $guest['id'];

        if (pg_privacy_ws_is_name($guest['name'], $names)) {
            $scope['ws_guest_ids'][] = (int) $guest['id'];
            $guests[(int) $guest['channel_id']][] = (string) $guest['name'];
        }
    }

    foreach ($channels as $channel) {
        $id = (int) $channel['id'];
        $write = array();
        $new = pg_privacy_ws_channel_name($channel, $made, $guests[$id] ?? array(), $name);

        if ($new !== '') {
            $write['name'] = $new;

            if (($whole === '') || (preg_match($whole, $new . "\n" . $channel['topic']) !== 1)) {
                $scope['ws_named_channel_ids'][] = $id;
            }
        }

        // A tie to a record that goes; a current account stays, nameless.
        if (in_array((int) $channel['contact_id'], pg_privacy_scope_plain_contacts($scope), true) || in_array($id, (array) ($scope['old_ws_channels_ids'] ?? array()), true)) {
            $write['contact_id'] = 0;
        }

        $gone = array('contact' => 'contact_ids', 'user_account' => 'user_ids')[(string) ($channel['customer_type'] ?? '')] ?? '';

        if (($gone !== '') && in_array((int) $channel['customer_id'], ($gone === 'contact_ids') ? pg_privacy_scope_contact_numbers($scope) : array_map('intval', (array) $scope[$gone]), true)) {
            $write['customer_type'] = '';
            $write['customer_id'] = 0;
        }

        if ($write) {
            $scope['ws_channel_ids'][] = $id;
            $scope['ws_names']['channels'][$id] = $write;
        }

        // A guest is said by the name staff gave, one word too.
        $pattern = isset($guests[$id]) ? pg_privacy_names_pattern(array_merge($names, $guests[$id]), true) : $whole;
        $like = pg_privacy_names_like('body', array_merge($names, $guests[$id] ?? array()), false, isset($guests[$id]));

        if (($pattern === '') || ($like === '')) {
            continue;
        }

        foreach ((array) db_items("SELECT id, body FROM ws_messages WHERE channel_id = '" . $id . "' AND sender_kind = 'system' AND " . $like) as $line) {
            $body = pg_privacy_name_replaced($line['body'], $pattern, $name);

            if ($body !== (string) $line['body']) {
                $scope['ws_line_ids'][] = (int) $line['id'];
                $scope['ws_names']['lines'][(int) $line['id']] = $pattern;
            }
        }
    }

    return $scope;
}

/**
 * What the software names a channel opened for these contacts after
 * (ws_lead_channel_name()): a contact without a name gives its company or
 * its address.
 *
 * @param int[] $contact_ids
 * @return string[]
 */
function pg_privacy_ws_made_names(array $contact_ids)
{
    $where = _pg_privacy_export_in('id', $contact_ids);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');

    if (($where === '') || !pg_user_ws_load()) {
        return array();
    }

    return array_map(function ($contact) {
        return ws_lead_channel_name($contact, (int) $contact['id']);
    }, (array) db_items("SELECT id, first_name, last_name, company, email_address, business_country FROM contacts WHERE " . $where));
}

/**
 * The erasure's steps for the entries ws_channels and ws_own_lines
 * (pg_privacy_erase_run()). Two open channels never share a name: a second
 * one is numbered.
 */
function _pg_privacy_erase_apply_ws_channels($where, array $fields, array $scope, $name)
{
    foreach ($scope['ws_names']['channels'] as $id => $write) {
        if (isset($write['name'])) {
            $base = $write['name'];

            for ($number = 2; ($number < 1000) && pg_privacy_ws_channel_name_held($write['name'], $id); $number++) {
                $write['name'] = mb_substr($base, 0, 73) . ' (' . $number . ')';
            }
        }

        pg_privacy_copied_write('ws_channels', 'id', array($id => $write));
    }
}

function _pg_privacy_erase_apply_ws_own_lines($where, array $fields, array $scope, $name)
{
    foreach ($scope['ws_names']['lines'] as $id => $pattern) {
        // As it stands now: another section may have emptied the line since.
        $now = (string) db_value("SELECT body FROM ws_messages WHERE id = '" . (int) $id . "'");
        $body = pg_privacy_name_replaced($now, $pattern, $name);

        if ($body === $now) {
            continue;
        }

        // Touched, so an open screen draws the line again.
        pg_privacy_copied_write('ws_messages', 'id', array($id => array('body' => $body) + (pg_schema_has('ws_messages', 'touched_at') ? array('touched_at' => time()) : array())));
    }
}

/**
 * Whether another open channel has this name (ws_channel_name_taken(),
 * which the Workspace loads).
 *
 * @param string $name
 * @param int    $id  the channel that is to get it
 * @return bool
 */
function pg_privacy_ws_channel_name_held($name, $id)
{
    return function_exists('ws_channel_name_taken') && ws_channel_name_taken($name, $id);
}

/**
 * How many e-mail, SMS and WhatsApp conversations of the person stay in the
 * Workspace, with the name, the address or number and the text: one rule for
 * the three. Only the raw WhatsApp row (whatsapp_inbox) is erased. One found
 * by a number is counted as the export takes it.
 *
 * @param array $scope  see pg_privacy_erase_scope()
 * @return int
 */
function pg_privacy_ws_conversations(array $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
    $conditions = array(pg_schema_has('ws_mail_conversations', 'customer_phone')
        ? pg_privacy_address_where('ws_mail_conversations', 'customer_phone', (array) ($scope['phones'] ?? array()), $scope['number_meant'] ?? null) : '');

    foreach (array('customer_email' => 'emails', 'contact_id' => 'contact_ids', 'user_id' => 'user_ids') as $column => $key) {
        $conditions[] = pg_schema_has('ws_mail_conversations', $column) ? _pg_privacy_export_in($column, (array) ($scope[$key] ?? array())) : '';
    }

    $conditions[] = _pg_privacy_export_in('id', array_merge((array) ($scope['old_ws_mail_conversations_ids'] ?? array()), (array) ($scope['former_ws_mail_conversations_ids'] ?? array())));
    $where = _pg_privacy_export_any($conditions);

    return ($where === '') ? 0 : (int) db_value("SELECT COUNT(*) FROM ws_mail_conversations WHERE " . $where);
}

/**
 * What the erasure's screen and the list of what stays say of those.
 *
 * @return string
 */
function pg_privacy_ws_conversations_line()
{
    return lang('E-mail, SMS and WhatsApp conversations stay in the Workspace as they are, with the name, the address or number and what was written.');
}

/**
 * The Data tables that go with these accounts, as pg_privacy_own_tables_erase()
 * asks for them (pg_privacy_own_tables_where()).
 *
 * @param array $user_ids
 * @return string '' when there is no account or the Workspace has no tables
 */
function pg_privacy_tables_gone_where(array $user_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_tables.php');

    if (!pg_user_ws_load() || !ws_wtables_ready()) {
        return '';
    }

    $site = array();

    if (pg_data_site_ready()) {
        foreach (array_keys(pg_data_site_actions()) as $action) {
            $site[] = 'site_' . $action;
        }
    }

    return pg_privacy_own_tables_where($user_ids, ws_wtable_home_ready() ? ws_wtable_home_kinds() : array(), $site);
}

/**
 * The Data table kinds of pg_privacy_names_left_kinds(): a register keeps the
 * name, the address or the number as typed text, which no id ties to the
 * person, so the erasure does not touch it. A table is listed by its number
 * alone and opens only to who may read it; the tables that go with the
 * person's account are left out.
 *
 * @param array $scope  see pg_privacy_ws_names_scope()
 * @param array $also   the addresses and numbers, see pg_privacy_names_left_kinds()
 * @return array
 */
function pg_privacy_tables_left_kinds(array $scope, array $also)
{
    $users = array_filter(array_map('intval', (array) ($scope['user_ids'] ?? array())));
    $own = $users ? pg_privacy_tables_gone_where($users) : '';
    $kept = function ($rows) use ($own) {
        return ($own === '') ? array() : array('where' => 'NOT EXISTS (SELECT 1 FROM ws_wtables WHERE ws_wtables.id = ' . $rows . '.table_id AND ' . $own . ')');
    };
    $kind = array('texts' => array('cells'), 'tied' => '', 'ref' => 'table_id', 'url' => 'workspace_wtables.php?id=', 'area' => 'manager', 'also' => $also);

    return array(
        'ws_table_rows' => array('label' => lang('Rows of Data tables'), 'table' => 'ws_wtable_rows') + $kept('ws_wtable_rows') + $kind,
        'ws_table_bin' => array('label' => lang('Rows in the Recycle Bin of Data tables'), 'table' => 'ws_wtable_row_bin') + $kept('ws_wtable_row_bin') + $kind,
    );
}

/**
 * The Workspace's kinds of pg_privacy_names_left_kinds(): what people wrote
 * or named themselves. A channel is listed by its number alone and opens
 * only to who may read it.
 *
 * @param array $scope  see pg_privacy_ws_names_scope()
 * @return array
 */
function pg_privacy_ws_names_left_kinds(array $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_memory.php');
    // Colleagues write an address or a number without the name as well.
    $also = array('column' => 'id') + pg_privacy_memory_also($scope);
    $channel = array('tied' => '', 'ref' => 'channel_id', 'url' => 'workspace.php?channel=', 'area' => 'manager', 'also' => $also);
    $task = array('tied' => '', 'url' => 'workspace_tasks.php?task=', 'area' => 'manager', 'also' => $also);
    $list = array('tied' => '', 'area' => 'manager');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');
    $memory = array('table' => 'ws_channel_memory', 'texts' => array('title', 'text', 'tags', 'project'), 'also' => pg_privacy_memory_also($scope));
    $owned = pg_schema_has('ws_channel_memory', 'user_id');
    $own = _pg_privacy_export_in('user_id', (array) ($scope['user_ids'] ?? array()));

    return array(
        'ws_channels' => array('label' => lang('Names, topics and summaries of channels'), 'table' => 'ws_channels', 'texts' => array('name', 'topic', 'summary'),
            'tied' => _pg_privacy_export_in('id', $scope['ws_room_ids'] ?? array()), 'skip' => $scope['ws_named_channel_ids'] ?? array(), 'ref' => 'id') + $channel,
        'ws_guests' => array('label' => lang('Workspace guests under this name; may be somebody else with this name'), 'table' => 'ws_guests', 'texts' => array('name'), 'exact' => true,
            'skip' => $scope['ws_guest_ids'] ?? array()) + array_diff_key($channel, array('also' => 0)),
        'ws_messages' => array('label' => lang('Messages in channels'), 'table' => 'ws_messages', 'texts' => array('body', 'file_name'),
            'where' => "sender_kind <> 'mail'", 'skip' => $scope['ws_line_ids'] ?? array()) + $channel,
        'ws_forwards' => array('label' => lang('Forwarded messages'), 'table' => 'ws_message_forwards', 'texts' => array('body', 'file_name'),
            'where' => "source_sender_kind <> 'mail'", 'ref' => '(SELECT channel_id FROM ws_messages WHERE id = ws_message_forwards.message_id)') + $channel,
        'ws_voice' => array('label' => lang('Transcripts of voice messages'), 'table' => 'ws_voice', 'texts' => array('transcript')) + $channel,
        'ws_ai' => array('label' => lang('Questions to the assistant'), 'table' => 'ws_ai_requests', 'texts' => array('note_text', 'note_reply')) + $channel,
        'ws_mcp' => array('label' => lang('Calls of MCP tools'), 'table' => 'ws_mcp_calls', 'texts' => array('arguments')) + $channel,
        'ws_tasks' => array('label' => lang('Tasks'), 'table' => 'ws_tasks', 'texts' => array('title', 'description', 'fields'), 'ref' => 'id') + $task,
        'ws_task_notes' => array('label' => lang('Notes of tasks'), 'table' => 'ws_task_notes', 'texts' => array('body'), 'ref' => 'task_id') + $task,
        'ws_memory' => array('label' => lang('General memory'), 'where' => 'channel_id = 0' . ($owned ? ' AND user_id = 0' : ''), 'url' => 'workspace.php?view=home&panel=memory') + $memory + $list,
        'ws_channel_memory' => array('label' => lang('Channel memory'), 'where' => 'channel_id > 0' . ($owned ? ' AND user_id = 0' : '')) + $memory + $channel,
        // Other people's own: whose, never what or how much is written there.
        'ws_own_memory' => array('label' => lang('People\'s own assistant memory'), 'where' => $owned ? 'user_id > 0 AND user_id <> ' . PG_SITE_KEEPER_ID . (($own !== '') ? ' AND NOT (' . $own . ')' : '') : '1 = 0',
            'ref' => $owned ? 'user_id' : '0', 'people' => true, 'url' => '',
            'by' => lang('Nobody else can open it. Ask these people to look for the name, the address and the phone number in it themselves.')) + $memory + $list,
        // Not a person's: the administrators read it.
        'ws_keeper_notebook' => array('label' => lang('Notebook of the Site keeper'), 'where' => $owned ? 'user_id = ' . PG_SITE_KEEPER_ID : '1 = 0', 'url' => '') + $memory + $list,
        // The block goes on working, so the address stays.
        'ws_mail_blocks' => array('label' => lang('Blocked senders'), 'table' => 'ws_mail_blocks', 'texts' => array('value'),
            'also' => array('emails' => $scope['plain_emails'] ?? array(), 'usernames' => array(), 'column' => 'value', 'cleaned' => array()), 'url' => 'workspace_settings.php#ws-mail') + $list,
    ) + pg_privacy_tables_left_kinds($scope, $also);
}
