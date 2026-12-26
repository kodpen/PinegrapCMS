<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the read-only share link of a channel's board
 * (includes/workspace/share_links.php keeps the links of a message's items).
 *
 * A board's link is a ws_share_links row of kind 'board': channel_id the
 * channel, message_id 0, item_id the channel's id again, show_people whether
 * the page carries the faces of the people on the tasks. One open link a
 * board. Its days, taking back, the count of opens and the channel's limit
 * of open links are the share links' own.
 *
 * Who makes one: in an agent channel who may post in it, as with its other
 * links; in any other channel who manages it. An application key needs an
 * allowed agent row in an agent channel, and in another channel the person
 * it acts for must manage the channel.
 *
 * The page (workspace_share.php) draws the board's columns "by status" and
 * its cards read only: number, title, labels, the due chip and the steps
 * bar, the faces only with show_people. A card never carries its
 * description, notes, files, cover, priority, a field's value or tagged
 * records, and nothing on the page is a record id beyond the task's number
 * or a file's address (a face is the person's initials, never the picture).
 * The page is cut down by ws_share_link_board_card(), a whitelist.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** How many labels a shared card draws before "+n". */
define('WS_SHARE_LINK_BOARD_LABELS', 3);

/** How many members are tried as the board's reader. */
define('WS_SHARE_LINK_BOARD_READERS', 20);

/**
 * Is the board's link there (2026.11.0, 11.0.318: the kind and show_people)?
 *
 * @return bool
 */
function ws_share_link_board_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_share_links_ready() && pg_schema_has('ws_share_links', 'show_people');
    }

    return $ready;
}

/* ---------------------------------------------------------------------------
   Pure rules
   --------------------------------------------------------------------------- */

/**
 * The switch "Show people's names" as stored: 1 only for a true value. Pure.
 *
 * @param mixed $value
 * @return int 0 | 1
 */
function ws_share_link_board_flag($value)
{
    return (($value === true) || ($value === 1) || ($value === '1') || ($value === 'true') || ($value === 'on')) ? 1 : 0;
}

/**
 * May this person share the channel's board: in an agent channel who may
 * post in it, in any other channel who manages it; never where the channel
 * has no board. Pure.
 *
 * @param bool $board      ws_channel_board_available()
 * @param bool $agent      ws_agent_channel_is()
 * @param bool $can_post   ws_can_post_channel()
 * @param bool $can_manage ws_can_manage_channel()
 * @return bool
 */
function ws_share_link_board_may_share($board, $agent, $can_post, $can_manage)
{
    if (!$board) {
        return false;
    }

    return $agent ? (bool) $can_post : (bool) $can_manage;
}

/**
 * The state of a board's link: revoked when taken back, expired after its
 * end, closed while its channel is gone, archived or has no board (or the
 * row names another channel than its own), open otherwise. Pure.
 *
 * @param array      $link    ws_share_links row of kind board
 * @param int        $now
 * @param array|null $channel the link's channel
 * @param bool       $board   ws_channel_board_available() of it
 * @return string open | revoked | expired | closed
 */
function ws_share_link_board_state($link, $now, $channel, $board)
{
    if ((int) ($link['revoked_at'] ?? 0) > 0) {
        return 'revoked';
    }

    if ((int) ($link['expires_at'] ?? 0) <= (int) $now) {
        return 'expired';
    }

    if (!is_array($channel) || ((int) $channel['archived_at'] > 0) || !$board
        || ((int) $channel['id'] !== (int) ($link['channel_id'] ?? 0)) || ((int) ($link['item_id'] ?? 0) !== (int) $channel['id'])) {
        return 'closed';
    }

    return 'open';
}

/**
 * A person's initials, the face a shared card draws in place of the
 * picture. Pure.
 *
 * @param string $name
 * @return string at most two letters
 */
function ws_share_link_board_initials($name)
{
    $words = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
    $out = '';

    foreach (array_slice((array) $words, 0, 2) as $word) {
        $out .= mb_strtoupper(mb_substr($word, 0, 1));
    }

    return ($out !== '') ? $out : '?';
}

/**
 * A board card as the shared page may show it: a whitelist of the card's
 * number, title, labels (name and tone), due chip, steps and whether it is
 * finished; the people's names and initials only with the switch on. No id
 * of any record stands in it. Pure.
 *
 * @param array $card        ws_channel_board_task_card()
 * @param bool  $show_people the link's show_people
 * @return array number, title, done, labels, more_labels, due, due_tone, steps, people
 */
function ws_share_link_board_card($card, $show_people)
{
    $labels = array();

    foreach (array_values((array) ($card['labels'] ?? array())) as $label) {
        $labels[] = array(
            'name' => (string) ($label['name'] ?? ''),
            'tone' => (string) ($label['tone'] ?? 'gray'),
        );
    }

    $steps = null;
    $progress = $card['progress'] ?? null;

    if (is_array($progress) && ((int) ($progress['total'] ?? 0) > 0)) {
        $total = (int) $progress['total'];
        $done = max(0, min($total, (int) ($progress['done'] ?? 0)));
        $steps = array('done' => $done, 'total' => $total, 'percent' => (int) floor(($done * 100) / $total));
    }

    $people = array();

    if ($show_people) {
        foreach ((array) ($card['assignees'] ?? array()) as $person) {
            $name = (string) ($person['name'] ?? '');
            $people[] = array('name' => $name, 'initials' => ws_share_link_board_initials($name));
        }
    }

    return array(
        'number'      => (string) ($card['number'] ?? ''),
        'title'       => (string) ($card['title'] ?? ''),
        'done'        => empty($card['open']),
        'labels'      => array_slice($labels, 0, WS_SHARE_LINK_BOARD_LABELS),
        'more_labels' => max(0, count($labels) - WS_SHARE_LINK_BOARD_LABELS),
        'due'         => (string) ($card['due_label'] ?? ''),
        'due_tone'    => in_array((string) ($card['due_tone'] ?? ''), array('soon', 'late', 'done'), true) ? (string) $card['due_tone'] : '',
        'steps'       => $steps,
        'people'      => $people,
    );
}

/**
 * The board's columns as the shared page draws them, in the board's order:
 * name, tone, how many tasks it holds (a long column carries only its first
 * cards) and the cards cut down by ws_share_link_board_card(). Pure.
 *
 * @param array[] $columns     ws_channel_board()['columns'], grouped by status
 * @param bool    $show_people
 * @return array[] title, tone, count, cards
 */
function ws_share_link_board_columns($columns, $show_people)
{
    $tones = function_exists('ws_channel_stage_tones') ? ws_channel_stage_tones() : array('gray');
    $out = array();

    foreach ((array) $columns as $column) {
        $tone = (string) ($column['stage']['tone'] ?? 'gray');
        $cards = array();

        foreach ((array) ($column['items'] ?? array()) as $card) {
            if ((string) ($card['kind'] ?? 'task') === 'task') {
                $cards[] = ws_share_link_board_card($card, $show_people);
            }
        }

        $out[] = array(
            'title' => (string) ($column['title'] ?? ''),
            'tone'  => in_array($tone, $tones, true) ? $tone : 'gray',
            'count' => max(count($cards), (int) ($column['total'] ?? 0)),
            'cards' => $cards,
        );
    }

    return $out;
}

/**
 * The board's open link as the board's "⋯" menu shows it: its end, how
 * often it was opened and whether this reader may stop it. Never the
 * address. Pure but for lang().
 *
 * @param array $link       ws_share_links row
 * @param bool  $can_revoke
 * @return array id, until_at, until, opened, show_people, can_revoke
 */
function ws_share_link_board_mark($link, $can_revoke)
{
    return array(
        'id'          => (int) $link['id'],
        'until_at'    => (int) $link['expires_at'],
        'until'       => pg_short_time_text((int) $link['expires_at']),
        'opened'      => ws_share_link_opened_words($link['opens'] ?? 0),
        'show_people' => ((int) ($link['show_people'] ?? 0) === 1),
        'can_revoke'  => (bool) $can_revoke,
    );
}

/**
 * The shared board's page: a slim head with the channel's name, "Read
 * only" and its end, then the columns and their cards. Nothing on it can
 * be pressed but the phone's column picker, which only scrolls the page.
 * Pure but for lang().
 *
 * @param string  $site     the site's name
 * @param string  $name     the channel's name
 * @param array[] $columns  ws_share_link_board_columns()
 * @param int     $until_at the link's end
 * @return string HTML of the page's body
 */
function ws_share_link_board_html($site, $name, $columns, $until_at)
{
    $ends = lang(array('string' => 'Ends on {var:1}', 'vars' => pg_short_time_text((int) $until_at, 'date')));
    $html = '<header class="pg-sb-head">'
        . '<span class="pg-sb-tile" aria-hidden="true"><i class="bi bi-hash"></i></span>'
        . '<div class="pg-sb-head-text"><div class="pg-guest-site">' . h($site) . '</div><h1 class="pg-sb-name">' . h($name) . '</h1>'
        . '<div class="pg-sb-ends pg-sb-ends-narrow">' . h($ends) . '</div></div>'
        . '<span class="pg-sb-pill"><i class="bi bi-eye" aria-hidden="true"></i>' . h(lang('Read only')) . '</span>'
        . '<span class="pg-sb-ends pg-sb-ends-wide">' . h($ends) . '</span>'
        . '</header>';

    // The phone's picker: a list of the columns; a choice shows that column
    // (CSS :target), nothing else changes.
    $pick = '';

    foreach (array_values($columns) as $index => $column) {
        $pick .= '<a class="pg-sb-pick-item" href="#pg-sb-c' . ($index + 1) . '"><span class="pg-sb-dot pg-sb-tone-' . h($column['tone']) . '"></span>'
            . h($column['title']) . '<span class="pg-sb-count">' . (int) $column['count'] . '</span></a>';
    }

    $html .= '<div class="pg-sb-cols">';

    foreach (array_values($columns) as $index => $column) {
        $head = '<span class="pg-sb-dot pg-sb-tone-' . h($column['tone']) . '"></span><span class="pg-sb-col-name">' . h($column['title']) . '</span>'
            . '<span class="pg-sb-count">' . (int) $column['count'] . '</span>';

        $html .= '<section class="pg-sb-col" id="pg-sb-c' . ($index + 1) . '" aria-label="' . h($column['title']) . '">'
            . '<h2 class="pg-sb-col-head">' . $head . '</h2>'
            . '<details class="pg-sb-pick"><summary>' . $head . '<i class="bi bi-chevron-down" aria-hidden="true"></i></summary>'
            . '<nav class="pg-sb-pick-list">' . $pick . '</nav></details>'
            . '<div class="pg-sb-list">';

        foreach ($column['cards'] as $card) {
            $html .= ws_share_link_board_card_html($card);
        }

        if (empty($column['cards'])) {
            $html .= '<div class="pg-sb-empty">' . h(lang('No tasks')) . '</div>';
        }

        if ($column['count'] > count($column['cards'])) {
            $html .= '<div class="pg-sb-part">' . h(lang(array('string' => '{var:1} of {var:2} task{suffix:2}', 'vars' => array(count($column['cards']), (int) $column['count']), 'suffix' => array('', ((int) $column['count'] === 1) ? '' : 's')))) . '</div>';
        }

        $html .= '</div></section>';
    }

    return $html . '</div>';
}

/**
 * One shared card. Pure but for lang().
 *
 * @param array $card ws_share_link_board_card()
 * @return string HTML
 */
function ws_share_link_board_card_html($card)
{
    $html = '<article class="pg-sb-card' . ($card['done'] ? ' is-done' : '') . '">'
        . '<div class="pg-sb-num">' . h($card['number']) . '</div>'
        . '<div class="pg-sb-title">' . h($card['title']) . '</div>';

    if ($card['labels']) {
        $html .= '<div class="pg-sb-labels">';

        foreach ($card['labels'] as $label) {
            $html .= '<span class="pg-sb-label pg-sb-tone-' . h($label['tone']) . '">' . h($label['name']) . '</span>';
        }

        if ($card['more_labels'] > 0) {
            $html .= '<span class="pg-sb-label pg-sb-tone-gray">+' . (int) $card['more_labels'] . '</span>';
        }

        $html .= '</div>';
    }

    $meta = '';

    if ($card['due'] !== '') {
        $meta .= '<span class="pg-sb-due' . (($card['due_tone'] !== '') ? ' is-' . h($card['due_tone']) : '') . '">'
            . '<i class="bi ' . (($card['due_tone'] === 'done') ? 'bi-check2' : 'bi-calendar3') . '" aria-hidden="true"></i>' . h($card['due']) . '</span>';
    }

    if (is_array($card['steps'])) {
        $steps = $card['steps'];
        $meta .= '<span class="pg-sb-steps" title="' . h(lang(array('string' => '{var:1} of {var:2} step{suffix:2}', 'vars' => array($steps['done'], $steps['total']), 'suffix' => array('', ((int) $steps['total'] === 1) ? '' : 's')))) . '">'
            . '<span class="pg-sb-bar"><span style="width:' . (int) $steps['percent'] . '%"></span></span>'
            . (int) $steps['done'] . '/' . (int) $steps['total'] . '</span>';
    }

    if ($card['people']) {
        $meta .= '<span class="pg-sb-faces">';

        foreach ($card['people'] as $person) {
            $meta .= '<span class="pg-sb-face" title="' . h($person['name']) . '">' . h($person['initials']) . '</span>';
        }

        $meta .= '</span>';
    }

    if ($meta !== '') {
        $html .= '<div class="pg-sb-meta">' . $meta . '</div>';
    }

    return $html . '</article>';
}

/* ---------------------------------------------------------------------------
   Reads and writes
   --------------------------------------------------------------------------- */

/**
 * The open link of a channel's board, if any.
 *
 * @param int $channel_id
 * @param int $now
 * @return array|null
 */
function ws_share_link_board_open($channel_id, $now)
{
    if (!ws_share_link_board_ready()) {
        return null;
    }

    return ws_share_link_open_for_item('board', (int) $channel_id, $now);
}

/**
 * May this person share the channel's board (the person an application
 * acts for)?
 *
 * @param array $viewer
 * @param array $channel
 * @return bool
 */
function ws_share_link_board_can_share($viewer, $channel)
{
    if (!is_array($channel) || ((int) $channel['archived_at'] > 0) || !ws_can_read_channel($viewer, $channel)) {
        return false;
    }

    $agent = ws_agent_channel_is($channel);

    return ws_share_link_board_may_share(ws_channel_board_available($channel), $agent,
        $agent && ws_can_post_channel($viewer, $channel), !$agent && ws_can_manage_channel($viewer, $channel));
}

/**
 * The state of a stored board link, read from its channel now.
 *
 * @param array    $link
 * @param int|null $now
 * @return array state, channel, message (null), item (null), name
 */
function ws_share_link_board_read($link, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $channel = ws_channel((int) $link['channel_id']);
    $channel = is_array($channel) ? $channel : null;
    $state = ws_share_link_board_state($link, $now, $channel, $channel && ws_channel_board_available($channel));

    return array(
        'state'   => $state,
        'channel' => $channel,
        'message' => null,
        'item'    => null,
        'name'    => ws_share_link_board_name($channel),
    );
}

/**
 * What a board's link is called in the conversation's line and the
 * channel's Sharing.
 *
 * @param array|null $channel
 * @return string
 */
function ws_share_link_board_name($channel)
{
    return is_array($channel) ? lang(array('string' => 'the board of #{var:1}', 'vars' => (string) $channel['name'])) : lang('the board');
}

/**
 * The checks before a board's link is made, shared by the panel, the API
 * and its dry run. A refusal names the field it is about.
 *
 * @param array      $viewer  the person (the one an application acts for)
 * @param array|null $channel
 * @param mixed      $days    as given (ws_share_link_days_clean())
 * @param array      $maker   ws_share_link_maker()
 * @param int|null   $now
 * @return array ok, error, field, status (403 | 422 | 503), channel, days, expires_at, name
 */
function ws_share_link_board_make_check($viewer, $channel, $days, $maker, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $fail = function ($error, $field = '', $status = 422) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'status' => $status, 'channel' => null, 'days' => 0, 'expires_at' => 0, 'name' => '');
    };

    if (!ws_share_link_board_ready()) {
        return $fail(lang('The database has to be updated first.'), '', 503);
    }

    if (!is_array($channel) || ((int) $channel['archived_at'] > 0) || !ws_channel_board_available($channel)) {
        return $fail(lang('This channel has no board.'), 'id');
    }

    if (!ws_share_link_board_can_share($viewer, $channel)) {
        return $fail(ws_agent_channel_is($channel) ? lang('You cannot post in that channel.') : lang('Only who manages the channel can share its board.'), 'id', 403);
    }

    if (($maker['kind'] === 'app') && ws_agent_channel_is($channel) && !ws_share_link_app_allowed((int) $channel['id'], (int) $maker['id'])) {
        return $fail(lang('Only an agent the channel allows can share its items by link.'), 'id', 403);
    }

    $days = ws_share_link_days_for($maker, $days);

    if ($days <= 0) {
        return $fail(lang(array('string' => 'A link lasts {var:1} days.', 'vars' => str_replace(',', ', ', WS_SHARE_LINK_DAYS))), 'days');
    }

    $open = ws_share_link_board_open((int) $channel['id'], $now);

    if ($open) {
        return $fail(lang(array('string' => 'This board is already shared by link until {var:1}.', 'vars' => pg_short_time_text((int) $open['expires_at']))), 'id');
    }

    if (ws_share_links_open_count((int) $channel['id'], $now) >= WS_SHARE_LINK_MAX_OPEN) {
        return $fail(lang(array('string' => 'A channel holds at most {var:1} open links.', 'vars' => WS_SHARE_LINK_MAX_OPEN)), 'id');
    }

    return array(
        'ok'         => true,
        'error'      => '',
        'field'      => '',
        'status'     => 200,
        'channel'    => $channel,
        'days'       => $days,
        'expires_at' => ws_share_link_expiry($now, $days),
        'name'       => ws_share_link_board_name($channel),
    );
}

/**
 * Makes a board's link after ws_share_link_board_make_check(). The token
 * leaves here once, in the address; only its SHA-256 is kept. The channel
 * gets the share links' line.
 *
 * @param array    $checked     ws_share_link_board_make_check()
 * @param int      $show_people ws_share_link_board_flag()
 * @param array    $maker
 * @param int|null $now
 * @return array ok, error, link (the row), url
 */
function ws_share_link_board_make($checked, $show_people, $maker, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $token = pg_short_link_new_token();
    $channel_id = (int) $checked['channel']['id'];

    db("INSERT INTO ws_share_links (token_hash, channel_id, message_id, kind, item_id, show_people, created_by_kind, created_by_id, created_at, expires_at)
        VALUES ('" . hash('sha256', $token) . "', '" . $channel_id . "', 0, 'board', '" . $channel_id . "',
            '" . ws_share_link_board_flag($show_people) . "', '" . (($maker['kind'] === 'app') ? 'app' : 'user') . "',
            '" . (int) $maker['id'] . "', '" . $now . "', '" . (int) $checked['expires_at'] . "')");

    $id = (int) mysqli_insert_id(db::$con);

    if ($id <= 0) {
        return array('ok' => false, 'error' => lang('The link could not be made.'), 'link' => null, 'url' => '');
    }

    log_activity(lang(array('string' => 'a workspace item was shared by link until {var:1}: {var:2}', 'vars' => array(pg_short_time_text((int) $checked['expires_at']), (string) $checked['name']))));

    ws_message_system($channel_id, ws_share_link_line(true, ws_share_link_who($maker, $channel_id), (string) $checked['name'], (int) $checked['expires_at']));

    return array('ok' => true, 'error' => '', 'link' => ws_share_link($id), 'url' => ws_share_link_url($token));
}

/**
 * The board's share facts for its toolbar's "⋯" menu: the open link
 * (ws_share_link_board_mark()) or null, and whether this reader may make
 * one. Null where the table is not updated yet.
 *
 * @param array $viewer
 * @param array $channel
 * @return array|null open, can_make
 */
function ws_share_link_board_menu($viewer, $channel)
{
    if (!ws_share_link_board_ready()) {
        return null;
    }

    $open = ws_share_link_board_open((int) $channel['id'], time());
    $can_share = ws_share_link_board_can_share($viewer, $channel);

    return array(
        'open'     => $open ? ws_share_link_board_mark($open, ws_share_link_can_revoke($viewer, $open, $channel, ws_share_link_maker((int) $viewer['id']))) : null,
        'can_make' => !$open && $can_share,
    );
}

/**
 * Whose eyes the shared page reads the board with: a member of the channel
 * (its owner first) who reads it. A channel's task is seen by whoever reads
 * the channel (ws_can_see_task()), so any such member reads the same
 * cards; what each may change is never shown. Null when none reads it.
 *
 * @param array $channel
 * @return array|null ws_rights()
 */
function ws_share_link_board_reader($channel)
{
    $ids = array_map('intval', (array) db_values("SELECT user_id FROM ws_channel_members
        WHERE channel_id = '" . (int) $channel['id'] . "' ORDER BY role = 'owner' DESC, joined_at LIMIT " . WS_SHARE_LINK_BOARD_READERS));

    foreach ($ids as $user_id) {
        $rights = ws_rights_for_id($user_id);

        if (!empty($rights['member']) && ws_can_read_channel($rights, $channel)) {
            return $rights;
        }
    }

    return null;
}

/**
 * What the address answers for an open board link: the page's columns, or
 * null when nobody reads the channel any more (one 404 as every fault).
 *
 * @param array $link
 * @param array $channel
 * @return array|null kind, link, channel, columns, name
 */
function ws_share_link_board_answer($link, $channel)
{
    $reader = ws_share_link_board_reader($channel);

    if (!$reader) {
        return null;
    }

    $board = ws_channel_board($reader, $channel, array('group_by' => 'status'));

    return array(
        'kind'    => 'board',
        'link'    => $link,
        'channel' => $channel,
        'name'    => (string) $channel['name'],
        'columns' => ws_share_link_board_columns($board['columns'] ?? array(), (int) ($link['show_people'] ?? 0) === 1),
    );
}

/**
 * The shared board's whole page.
 *
 * @param array $answer ws_share_link_board_answer()
 * @return string HTML
 */
function ws_share_link_board_page($answer)
{
    $software = PATH . SOFTWARE_DIRECTORY;
    $version = function ($file) {
        $path = PG_FUNCTIONS_DIR . $file;

        return is_file($path) ? (string) filemtime($path) : '0';
    };
    $site = (string) ORGANIZATION_NAME;
    $name = (string) $answer['name'];

    return '<!DOCTYPE html>
<html' . pg_guest_page_html_attrs() . '>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title>' . h('#' . $name . (($site !== '') ? ' · ' . $site : '')) . '</title>
<link rel="stylesheet" href="' . $software . '/assets/lib/bootstrap-6/css/bootstrap.min.css?v=' . $version('/assets/lib/bootstrap-6/css/bootstrap.min.css') . '">
<link rel="stylesheet" href="' . $software . '/assets/fonts/bootstrap-icons/bootstrap-icons.min.css?v=' . $version('/assets/fonts/bootstrap-icons/bootstrap-icons.min.css') . '">
<link rel="stylesheet" href="' . $software . '/assets/css/workspace_guest.css?v=' . $version('/assets/css/workspace_guest.css') . '">
</head>
<body class="pg-guest">
<main class="pg-sb">' . ws_share_link_board_html($site, $name, $answer['columns'], (int) $answer['link']['expires_at']) . '</main>
</body>
</html>';
}
