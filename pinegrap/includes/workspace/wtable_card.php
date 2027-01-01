<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the card of a channel's Data table in the conversation.
 * ws_wtables.card_message_id (2026.11.0) names the message that carries the
 * table's card, 0 for none; a table has one card, the newest. The message
 * also holds a ws_refs line (ref_type wtable_card, ref_id the table), so that
 * a card whose table was deleted for good still says so.
 *
 * Here are the table made in a channel with its card in one move, the card
 * posted for a channel's table that has none, the card of each message of a
 * page as its reader may see it (one grouped read, as ws_note_cards_map()
 * does for notes), and the hooks that keep the card in step: a change of
 * the table touches its message, a deleted message clears the column and
 * leaves the table in Data.
 *
 * The table is a Data table like any other: it is made and checked by the
 * store's own functions (ws_wtable_create_check(), the starters), so its
 * rights, limits, bin, API and webhooks are the ones it has.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The ws_refs type that ties a card's message to its table. */
define('WS_WTABLE_CARD_REF', 'wtable_card');

/** The columns a card shows; the rest are counted. */
define('WS_WTABLE_CARD_COLUMNS', 4);

/** The rows a card shows. */
define('WS_WTABLE_CARD_ROWS', 3);

/* ---------------------------------------------------------------------------
   Rules (pure)
   --------------------------------------------------------------------------- */

/**
 * The state of a card's table: live, binned (in the bin), or gone (deleted
 * for good, so no row is left). Pure.
 *
 * @param array|null $table ws_wtables row
 * @return string live | binned | gone
 */
function ws_wtable_card_state($table)
{
    if (!is_array($table)) {
        return 'gone';
    }

    return ((int) ($table['deleted_at'] ?? 0) > 0) ? 'binned' : 'live';
}

/**
 * Why a card may not be posted for a table, from what is known about it:
 *   ready   bool   the column is there (ws_wtable_card_ready())
 *   access  string the person's access to the table (ws_wtable_access())
 *   home    bool   the table belongs to a public or private channel
 *   binned  bool   the table is in the bin
 *   card    bool   the table has a card in a live message already
 * A table the person does not reach, or one in the bin, is not found; a
 * card is posted by whoever may write in the table, as they may post in
 * its channel. Pure.
 *
 * @param array $facts
 * @return array|null a refusal (ws_wtable_refusal()), null when allowed
 */
function ws_wtable_card_post_refusal($facts)
{
    if (empty($facts['ready'])) {
        return ws_wtable_refusal('not_ready', '', 503);
    }

    $access = (string) ($facts['access'] ?? '');

    if (($access === '') || !empty($facts['binned'])) {
        return ws_wtable_refusal('not_found', '', 404);
    }

    if (empty($facts['home'])) {
        return ws_wtable_refusal('not_channel_table', '', 422);
    }

    if (!ws_wtable_may($access, 'write')) {
        return ws_wtable_refusal('forbidden', '', 403);
    }

    if (!empty($facts['card'])) {
        return ws_wtable_refusal('card_exists', '', 409);
    }

    return null;
}

/**
 * Why a channel's table may not be made from the window, before the store
 * checks the name and the limit:
 *   ready   bool   the column is there
 *   home    bool   the channel is a public or private one (no direct message)
 *   starter string the starter asked for, '' for an empty table
 *   known   bool   that starter is one of ws_wtable_starters()
 * Pure.
 *
 * @param array $facts
 * @return array|null a refusal, null when the store's check comes next
 */
function ws_wtable_channel_new_refusal($facts)
{
    if (empty($facts['ready'])) {
        return ws_wtable_refusal('not_ready', '', 503);
    }

    if (empty($facts['home'])) {
        return ws_wtable_refusal('channel_unwritable', 'channel_id');
    }

    if (((string) ($facts['starter'] ?? '') !== '') && empty($facts['known'])) {
        return ws_wtable_refusal('starter_unknown', 'starter');
    }

    return null;
}

/**
 * Which table's card each message of a page carries: first from the
 * tables' column (card_message_id), then from the messages' ws_refs lines
 * for the rest (a table deleted for good has no row left to name its
 * card). Pure.
 *
 * @param array[] $refs    ws_refs rows: source_id (message), ref_id (table)
 * @param array[] $carried ws_wtables rows: id, card_message_id
 * @return array message id => table id
 */
function ws_wtable_card_links($refs, $carried)
{
    $links = array();

    foreach ((array) $carried as $table) {
        if ((int) $table['card_message_id'] > 0) {
            $links[(int) $table['card_message_id']] = (int) $table['id'];
        }
    }

    foreach ((array) $refs as $ref) {
        if (!isset($links[(int) $ref['source_id']])) {
            $links[(int) $ref['source_id']] = (int) $ref['ref_id'];
        }
    }

    return $links;
}

/**
 * A message's card lines (ws_refs rows of ref_type wtable_card) as the
 * tokens ws_refs_store() writes, so that an edit of the message's words,
 * which writes its lines again from the new words, keeps them. Pure.
 *
 * @param array[] $refs ws_refs rows: ref_id
 * @return array[] type, id
 */
function ws_wtable_card_ref_tokens($refs)
{
    $tokens = array();

    foreach ((array) $refs as $ref) {
        if ((int) ($ref['ref_id'] ?? 0) > 0) {
            $tokens[] = array('type' => WS_WTABLE_CARD_REF, 'id' => (int) $ref['ref_id']);
        }
    }

    return $tokens;
}

/**
 * One cell of a card as the grid shows it: its text, and for a status the
 * colour of its chip ('' otherwise). Pure but for the site's figures.
 *
 * @param array $column ws_wtable_column_from_row()
 * @param mixed $value
 * @param array $people ws_wtable_screen_cell_text()'s people
 * @return array text, color
 */
function ws_wtable_card_cell($column, $value, $people)
{
    $color = '';

    if (((string) ($column['type'] ?? '') === 'status') && ($value !== null) && ($value !== '')) {
        foreach ((array) ($column['options']['choices'] ?? array()) as $choice) {
            if ((string) ($choice['key'] ?? '') === (string) $value) {
                $color = (string) ($choice['color'] ?? '');
            }
        }
    }

    return array('text' => ws_wtable_screen_cell_text($column, $value, $people), 'color' => $color);
}

/**
 * The card of one message for its reader, from what was read for it:
 *   table   array|null the ws_wtables row, binned or not; null when gone
 *   access  string     the reader's access (ws_wtable_access()), '' for none
 *   columns array      ws_wtable_columns() of the table
 *   rows    array[]    its first rows (ws_wtable_row_out(), joined cells filled)
 *   people  array      the people and texts the cells are written with
 *   changed array|null the person who changed it last (ws_person_brief())
 *   url     string     the Data screen's address, without ?id=
 * A table the reader does not reach gives no card; a binned one only its
 * head; a table deleted for good says so, whoever reads the channel.
 * Pure but for the site's figures.
 *
 * @param array $facts
 * @return array|null
 */
function ws_wtable_card_build($facts)
{
    $table = $facts['table'] ?? null;
    $state = ws_wtable_card_state($table);
    $access = (string) ($facts['access'] ?? '');

    if ($state === 'gone') {
        return array(
            'table_id' => (int) ($facts['table_id'] ?? 0), 'state' => 'gone', 'name' => '', 'url' => '',
            'columns' => array(), 'more_columns' => 0, 'rows' => array(), 'row_count' => 0,
            'changed_by' => null, 'changed_at' => 0, 'can_write' => false, 'can_restore' => false,
        );
    }

    if ($access === '') {
        return null;
    }

    $card = array(
        'table_id'     => (int) $table['id'],
        'state'        => $state,
        'name'         => (string) $table['name'],
        'url'          => (string) ($facts['url'] ?? '') . '?id=' . (int) $table['id'],
        'columns'      => array(),
        'more_columns' => 0,
        'rows'         => array(),
        'row_count'    => (int) $table['row_count'],
        'changed_by'   => null,
        'changed_at'   => (int) $table['updated_at'],
        'can_write'    => ($state === 'live') && ws_wtable_may($access, 'write'),
        // A binned channel table is restored by the channel's managers.
        'can_restore'  => ($state === 'binned') && ws_wtable_may($access, 'manage'),
    );

    if ($state === 'binned') {
        return $card;
    }

    $columns = (array) ($facts['columns'] ?? array());
    $shown = array_slice($columns, 0, WS_WTABLE_CARD_COLUMNS, true);
    $card['more_columns'] = max(0, count($columns) - count($shown));

    foreach ($shown as $id => $column) {
        $card['columns'][] = array('id' => (int) $id, 'name' => (string) $column['name'], 'type' => (string) $column['type']);
    }

    foreach (array_slice((array) ($facts['rows'] ?? array()), 0, WS_WTABLE_CARD_ROWS) as $row) {
        $cells = array();

        foreach ($shown as $id => $column) {
            // A formula that failed is written as the grid writes it: #CODE.
            if (((string) $column['type'] === 'formula') && isset($row['formula_errors'][(string) $id])) {
                $cells[] = array('text' => '#' . strtoupper((string) $row['formula_errors'][(string) $id]), 'color' => '');
                continue;
            }

            $cells[] = ws_wtable_card_cell($column, $row['cells'][(string) $id] ?? null, (array) ($facts['people'] ?? array()));
        }

        $card['rows'][] = array('id' => (int) $row['id'], 'cells' => $cells);
    }

    $changed = $facts['changed'] ?? null;

    if (is_array($changed) && ((int) ($changed['id'] ?? 0) > 0)) {
        $card['changed_by'] = array('id' => (int) $changed['id'], 'name' => (string) $changed['name']);
    }

    return $card;
}

/* ---------------------------------------------------------------------------
   Store
   --------------------------------------------------------------------------- */

/**
 * Is the card's column there (2026.11.0)? Before the step has run a
 * channel's table has no card.
 *
 * @return bool
 */
function ws_wtable_card_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_wtable_home_ready() && pg_schema_has('ws_wtables', 'card_message_id');
    }

    return $ready;
}

/**
 * The words of a card's message, for wherever the card itself is not drawn
 * (a device banner, a search, the external API's body).
 *
 * @param array $table
 * @return string
 */
function ws_wtable_card_words($table)
{
    return lang(array('string' => 'Added a table: {var:1}', 'vars' => (string) $table['name']));
}

/**
 * Is the message the table's card, still there and in the channel the table
 * belongs to now? A card left in the channel a table was moved from does
 * not count, so the new home may get one. Pure.
 *
 * @param array      $table   ws_wtables row
 * @param array|null $message ws_messages row (id, channel_id, deleted_at)
 * @return bool
 */
function ws_wtable_card_in_home($table, $message)
{
    $message_id = (int) ($table['card_message_id'] ?? 0);

    return ($message_id > 0) && is_array($message)
        && ((int) ($message['id'] ?? 0) === $message_id)
        && ((int) ($message['deleted_at'] ?? 0) === 0)
        && ((int) ($message['channel_id'] ?? 0) === (int) ($table['channel_id'] ?? 0));
}

/**
 * Does the table's card stand in a message that is still there, in the
 * table's channel?
 *
 * @param array $table ws_wtables row
 * @return bool
 */
function ws_wtable_card_live($table)
{
    $message_id = (int) ($table['card_message_id'] ?? 0);

    if ($message_id <= 0) {
        return false;
    }

    return ws_wtable_card_in_home($table, db_item("SELECT id, channel_id, deleted_at FROM ws_messages WHERE id = '" . $message_id . "'"));
}

/**
 * The tables of a list whose card stands in their channel
 * (ws_wtable_card_live()), their messages read in one query.
 *
 * @param array[] $tables ws_wtables rows
 * @return array table id => true
 */
function ws_wtables_cards_live($tables)
{
    $ids = array();

    foreach ((array) $tables as $table) {
        if ((int) ($table['card_message_id'] ?? 0) > 0) {
            $ids[(int) $table['card_message_id']] = (int) $table['card_message_id'];
        }
    }

    if (empty($ids) || !ws_wtable_card_ready()) {
        return array();
    }

    $messages = array();
    $live = array();

    foreach ((array) db_items("SELECT id, channel_id, deleted_at FROM ws_messages WHERE id IN (" . implode(',', $ids) . ")") as $message) {
        $messages[(int) $message['id']] = $message;
    }

    foreach ((array) $tables as $table) {
        if (ws_wtable_card_in_home($table, $messages[(int) ($table['card_message_id'] ?? 0)] ?? null)) {
            $live[(int) $table['id']] = true;
        }
    }

    return $live;
}

/**
 * Posts the table's card in its channel as the person, with the client
 * their OAuth connection came through beside the name, and makes that
 * message the table's card. The caller has checked that they may.
 *
 * @param array $viewer
 * @param array $channel ws_channels row, the table's home
 * @param array $table   ws_wtables row
 * @return array ok, error, message_id
 */
function ws_wtable_card_write($viewer, $channel, $table)
{
    $sent = ws_message_send($viewer, $channel, ws_wtable_card_words($table), array(
        'via_client_id' => function_exists('ws_api_message_writer') ? ws_api_message_writer()['via_client_id'] : 0,
    ));

    if (!$sent['ok']) {
        return array('ok' => false, 'error' => $sent['error'], 'message_id' => 0);
    }

    $message_id = (int) $sent['message_id'];

    db("INSERT INTO ws_refs (source_type, source_id, channel_id, ref_type, ref_id, created_at)
        VALUES ('message', '" . $message_id . "', '" . (int) $channel['id'] . "', '" . WS_WTABLE_CARD_REF . "', '" . (int) $table['id'] . "', '" . time() . "')");
    db("UPDATE ws_wtables SET card_message_id = '" . $message_id . "' WHERE id = '" . (int) $table['id'] . "'");

    return array('ok' => true, 'error' => '', 'message_id' => $message_id);
}

/**
 * May the person make a table in the channel from the window? The window's
 * own refusals, then the store's (ws_wtable_create_check()), then whether
 * the card's message may be posted.
 *
 * @param array $viewer
 * @param array $channel ws_channels row
 * @param array $input   name, starter, samples
 * @return array ok, error, field, status (and the store's sets)
 */
function ws_wtable_channel_new_check($viewer, $channel, $input)
{
    $starter = (string) ($input['starter'] ?? '');
    $starters = ws_wtable_starters();

    $refusal = ws_wtable_channel_new_refusal(array(
        'ready'   => ws_wtable_card_ready(),
        'home'    => is_array($channel) && in_array((string) $channel['kind'], ws_wtable_home_kinds(), true),
        'starter' => $starter,
        'known'   => isset($starters[$starter]),
    ));

    if ($refusal !== null) {
        return $refusal;
    }

    // A starter's table takes the starter's name when none is given.
    $name = (string) ($input['name'] ?? '');

    if (($starter !== '') && (trim($name) === '')) {
        $name = $starters[$starter]['name'];
    }

    $check = ws_wtable_create_check($viewer, array('name' => $name, 'description' => (string) ($input['description'] ?? ''), 'channel_id' => (int) $channel['id']));

    if (!$check['ok']) {
        return $check;
    }

    $sendable = ws_message_send_check($viewer, $channel, ws_wtable_card_words(array('name' => $name)));

    if (!$sendable['ok']) {
        return ws_wtable_refusal('message_refused', '', 422) + array('message' => $sendable['error']);
    }

    return $check;
}

/**
 * Makes a channel's table from the window and posts its card as the person:
 * an empty table, or one from a starter with its sample rows when asked.
 * A card that could not be posted takes the new table back.
 *
 * @param array $viewer
 * @param array $channel ws_channels row
 * @param array $input   name, description (the external API's; '' from the window), starter, samples
 * @return array ok, error, field, status, table_id, message_id
 */
function ws_wtable_channel_new($viewer, $channel, $input)
{
    $check = ws_wtable_channel_new_check($viewer, $channel, $input);

    if (!$check['ok']) {
        return $check + array('table_id' => 0, 'message_id' => 0);
    }

    $starter = (string) ($input['starter'] ?? '');
    $description = (string) ($input['description'] ?? '');
    $made = ($starter !== '')
        ? ws_wtable_starter_create($viewer, $starter, (string) ($input['name'] ?? ''), $description, !empty($input['samples']), (int) $channel['id'])
        : ws_wtable_create($viewer, array('name' => (string) ($input['name'] ?? ''), 'description' => $description, 'channel_id' => (int) $channel['id']));

    if (!$made['ok']) {
        return ws_wtable_refusal((string) $made['error'], (string) ($made['field'] ?? ''), (int) ($made['status'] ?? 422)) + array('table_id' => 0, 'message_id' => 0);
    }

    $table = ws_wtable((int) $made['table_id']);
    $card = ws_wtable_card_write($viewer, $channel, $table);

    if (!$card['ok']) {
        ws_wtable_delete_final((int) $made['table_id']);

        return ws_wtable_refusal('message_refused', '', 422) + array('message' => $card['error'], 'table_id' => 0, 'message_id' => 0);
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'status' => 201, 'table_id' => (int) $table['id'], 'message_id' => $card['message_id']);
}

/**
 * May the person post the card of a channel's table that has none (the
 * table's "Show in the channel")?
 *
 * @param array      $viewer
 * @param array|null $table ws_wtable(), live tables only
 * @return array ok, error, field, status, channel (the table's home)
 */
function ws_wtable_card_post_check($viewer, $table)
{
    $home = is_array($table) ? ws_wtable_home($table) : null;

    $refusal = ws_wtable_card_post_refusal(array(
        'ready'  => ws_wtable_card_ready(),
        'access' => ws_wtable_access($viewer, $table),
        'home'   => ($home !== null),
        'binned' => is_array($table) && ((int) ($table['deleted_at'] ?? 0) > 0),
        'card'   => is_array($table) && ws_wtable_card_live($table),
    ));

    if ($refusal !== null) {
        return $refusal;
    }

    $sendable = ws_message_send_check($viewer, $home, ws_wtable_card_words($table));

    if (!$sendable['ok']) {
        return ws_wtable_refusal('message_refused', '', 422) + array('message' => $sendable['error']);
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'status' => 200, 'channel' => $home);
}

/**
 * Posts the card of a channel's table that has none and moves the column to
 * that message.
 *
 * @param array      $viewer
 * @param array|null $table
 * @return array ok, error, field, status, message_id
 */
function ws_wtable_card_post($viewer, $table)
{
    // Two presses at once would both find no card and post one each: the
    // check and the write run under a lock of the table, which is read
    // again inside it, so the second sees the first one's card. GET_LOCK
    // names belong to the whole database server, so the database is part
    // of the name.
    $lock = is_array($table) ? "CONCAT('pg_wtable_card_', MD5(CONCAT(DATABASE(), ':', " . (int) $table['id'] . ")))" : '';
    $locked = ($lock !== '') && ((int) db_value("SELECT GET_LOCK(" . $lock . ", 5)") === 1);

    if (is_array($table)) {
        $table = ws_wtable((int) $table['id']);
    }

    $check = ws_wtable_card_post_check($viewer, $table);
    $card = $check['ok'] ? ws_wtable_card_write($viewer, $check['channel'], $table) : null;

    if ($locked) {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
    }

    if (!$check['ok']) {
        return $check + array('message_id' => 0);
    }

    if (!$card['ok']) {
        return ws_wtable_refusal('message_refused', '', 422) + array('message' => $card['error'], 'message_id' => 0);
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'status' => 201, 'message_id' => $card['message_id']);
}

/**
 * A refusal of the two actions as a sentence, as the Data list's "New
 * table" words it.
 *
 * @param array $result
 * @return string
 */
function ws_wtable_card_refusal_text($result)
{
    switch ((string) ($result['error'] ?? '')) {
        case 'message_refused':
            return (string) ($result['message'] ?? lang('You cannot post in that channel.'));
        case 'not_channel_table':
            return lang('Only a channel\'s table has a card in the channel.');
        case 'card_exists':
            return lang('This table has its card in the channel already.');
        case 'starter_unknown':
            return lang('Choose a starter from the list.');
    }

    return ws_wtable_home_refusal_text($result, true);
}

/**
 * The card lines a message holds now, as tokens for its edit
 * (ws_message_edit()): its words are written into ws_refs again and the
 * line that names its table must stay, or a card whose table is deleted
 * for good no longer says so.
 *
 * @param int $message_id
 * @return array[] type, id
 */
function ws_wtable_card_edit_tokens($message_id)
{
    if (!ws_wtable_card_ready() || ((int) $message_id <= 0)) {
        return array();
    }

    return ws_wtable_card_ref_tokens(db_items("SELECT ref_id FROM ws_refs
        WHERE source_type = 'message' AND source_id = '" . (int) $message_id . "' AND ref_type = '" . WS_WTABLE_CARD_REF . "'"));
}

/**
 * After a table changed (a row, a column, its name, the bin): its card's
 * message is touched, so an open conversation draws the card again and
 * changed_since returns it. No message is written.
 *
 * @param int $table_id
 */
function ws_wtable_card_touch($table_id)
{
    if (!ws_wtable_card_ready() || !ws_interact_ready()) {
        return;
    }

    db("UPDATE ws_messages AS m INNER JOIN ws_wtables AS t ON t.card_message_id = m.id
        SET m.touched_at = '" . time() . "' WHERE t.id = '" . (int) $table_id . "'");
}

/**
 * A deleted message no longer carries a card: the column is cleared, the
 * table stays in Data.
 *
 * @param int $message_id
 */
function ws_wtable_card_message_deleted($message_id)
{
    if (ws_wtable_card_ready() && ((int) $message_id > 0)) {
        db("UPDATE ws_wtables SET card_message_id = 0 WHERE card_message_id = '" . (int) $message_id . "'");
    }
}

/**
 * The table cards of a page of messages, as their reader may see them: one
 * read for the messages' cards, one for their tables (binned ones
 * included), one for the columns and one for who changed each last; the
 * first rows a table. An older card of a table that has a newer one gives
 * nothing.
 *
 * @param array $viewer
 * @param int[] $message_ids
 * @return array message id => ws_wtable_card_build()
 */
function ws_wtable_cards_map($viewer, $message_ids)
{
    $message_ids = array_values(array_unique(array_filter(array_map('intval', (array) $message_ids))));

    if (empty($message_ids) || !ws_wtable_card_ready()) {
        return array();
    }

    // The column names the live card even when an edit of the message's
    // words wrote its ws_refs lines again; the ws_refs line alone still
    // names a table deleted for good.
    $links = ws_wtable_card_links(
        (array) db_items("SELECT source_id, ref_id FROM ws_refs
            WHERE source_type = 'message' AND ref_type = '" . WS_WTABLE_CARD_REF . "' AND source_id IN (" . implode(',', $message_ids) . ")"),
        (array) db_items("SELECT id, card_message_id FROM ws_wtables WHERE card_message_id IN (" . implode(',', $message_ids) . ")")
    );

    if (empty($links)) {
        return array();
    }

    $table_ids = array_values(array_unique(array_values($links)));
    $tables = array();

    foreach ((array) db_items("SELECT * FROM ws_wtables WHERE id IN (" . implode(',', $table_ids) . ")") as $row) {
        $tables[(int) $row['id']] = $row;
    }

    // Who changed each live table last: the newest row write.
    $changed = array();
    $live_ids = array_keys(array_filter($tables, function ($table) { return ws_wtable_card_state($table) === 'live'; }));

    if (!empty($live_ids)) {
        foreach ((array) db_items("SELECT r.table_id, r.updated_by FROM ws_wtable_rows AS r
            INNER JOIN (SELECT table_id, MAX(updated_at) AS at FROM ws_wtable_rows WHERE table_id IN (" . implode(',', $live_ids) . ") GROUP BY table_id) AS n
                ON n.table_id = r.table_id AND n.at = r.updated_at") as $row) {
            $changed[(int) $row['table_id']] = (int) $row['updated_by'];
        }
    }

    $columns = array();

    if (!empty($live_ids)) {
        foreach ((array) db_items("SELECT * FROM ws_wtable_columns WHERE table_id IN (" . implode(',', $live_ids) . ") ORDER BY table_id, position, id") as $row) {
            $columns[(int) $row['table_id']][(string) $row['id']] = ws_wtable_column_from_row($row);
        }
    }

    $url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace_wtables.php';
    $out = array();

    foreach ($links as $message_id => $table_id) {
        $table = $tables[$table_id] ?? null;

        // A table has one card, the newest.
        if (is_array($table) && ((int) $table['card_message_id'] !== $message_id)) {
            continue;
        }

        $facts = array('table_id' => $table_id, 'table' => $table, 'access' => '', 'url' => $url);

        if (is_array($table)) {
            $facts['access'] = ws_wtable_access($viewer, $table);
        }

        if (is_array($table) && ($facts['access'] !== '') && (ws_wtable_card_state($table) === 'live')) {
            $table_columns = $columns[(int) $table['id']] ?? array();
            $rows = ws_wtable_joined_fill($viewer, $table_columns, ws_wtable_rows_page((int) $table['id'], $table_columns, 0, WS_WTABLE_CARD_ROWS)['rows']);
            $targets = ws_wtable_joined_targets($viewer, $table_columns);
            $person_ids = ws_wtable_lookup_person_ids($targets, $rows);
            $changer = (int) ($changed[(int) $table['id']] ?? 0);

            foreach ($rows as $row) {
                foreach ($table_columns as $column_id => $column) {
                    if (($column['type'] === 'person') && !empty($row['cells'][$column_id])) {
                        $person_ids[] = (int) $row['cells'][$column_id];
                    }
                }
            }

            if ($changer > 0) {
                $person_ids[] = $changer;
            }

            $people = empty($person_ids) ? array() : ws_people(array_unique($person_ids));
            $facts['columns'] = $table_columns;
            $facts['rows'] = $rows;
            $facts['people'] = ws_wtable_people_with_lookups(ws_wtable_people_with_links($people, ws_wtable_link_texts($viewer, $table_columns, $rows)), $targets);
            $facts['changed'] = ($changer > 0) ? ($people[$changer] ?? null) : null;
        }

        $card = ws_wtable_card_build($facts);

        if ($card !== null) {
            $out[$message_id] = $card;
        }
    }

    return $out;
}

/**
 * The texts of the table's card in the conversation
 * (assets/js/workspace_table_card.js).
 *
 * @return array key => text
 */
function ws_wtable_card_js_strings()
{
    return array(
        'tc_open'         => lang('Open table'),
        'tc_menu'         => lang('Table actions'),
        'tc_new_row'      => lang('New row'),
        'tc_download'     => lang('Download as Excel'),
        'tc_copy_link'    => lang('Copy link'),
        'tc_restore'      => lang('Restore'),
        'tc_empty'        => lang('No rows yet.'),
        'tc_binned'       => lang('This table is in the bin.'),
        'tc_gone'         => lang('This table was deleted.'),
        'tc_rows_region'  => ws_js_template('Rows of {var:1}', 1),
        'tc_more_column'  => ws_js_template('+{var:1} column', 1),
        'tc_more_columns' => ws_js_template('+{var:1} columns', 1),
        'tc_row'          => ws_js_template('{var:1} row', 1),
        'tc_rows'         => ws_js_template('{var:1} row{suffix:1}', 1),
        'tc_changed_by'   => ws_js_template('Changed by {var:1}', 1),
        'tc_just_now'     => lang('Just now'),
        'tc_minute_ago'   => ws_js_template('{var:1} minute ago', 1),
        'tc_minutes_ago'  => ws_js_template('{var:1} minutes ago', 1),
        'tc_hour_ago'     => ws_js_template('{var:1} hour ago', 1),
        'tc_hours_ago'    => ws_js_template('{var:1} hours ago', 1),
        'tc_day_ago'      => ws_js_template('{var:1} day ago', 1),
        'tc_days_ago'     => ws_js_template('{var:1} days ago', 1),
    );
}

/**
 * The texts of the "Add a table" window of the writing box's Insert menu
 * (assets/js/workspace_table_window.js).
 *
 * @return array key => text
 */
function ws_wtable_window_js_strings()
{
    return array(
        'tw_title'          => lang('Add a table'),
        'tw_channel'        => lang('Channel table'),
        'tw_channel_help'   => lang('The same table as in Data: typed columns, formulas, a board view. It belongs to this channel.'),
        'tw_small'          => lang('Small table in the message'),
        'tw_small_help'     => lang('A plain table inside your message.'),
        'tw_excel'          => lang('Excel file'),
        'tw_excel_help'     => lang('An empty .xlsx file, edited in its preview.'),
        'tw_name'           => lang('Name'),
        'tw_name_needed'    => lang('Write a name for the table.'),
        'tw_start_with'     => lang('Start with'),
        'tw_empty_table'    => lang('An empty table'),
        'tw_samples'        => lang('Add sample rows'),
        'tw_create_table'   => lang('Create the table'),
        'tw_insert'         => lang('Insert'),
        'tw_create_file'    => lang('Create the file'),
    );
}

/**
 * What the "Add a table" window needs from the server: whether a channel
 * table may be made at all (the card's column is there and the person is a
 * member; the channel itself is checked in the browser and again by the
 * action), the starters with whether they have sample rows, and the
 * longest name.
 *
 * @param array $viewer
 * @return array channel, starters ([key, name, samples]), name_max
 */
function ws_wtable_window_js_config($viewer)
{
    $starters = array();

    foreach (ws_wtable_starters() as $key => $starter) {
        $starters[] = array('key' => (string) $key, 'name' => (string) $starter['name'], 'samples' => !empty($starter['rows']));
    }

    return array(
        'channel'  => !empty($viewer['member']) && ws_wtables_ready() && ws_wtable_card_ready(),
        'starters' => $starters,
        'name_max' => (int) ws_wtable_limits()['name'],
    );
}
