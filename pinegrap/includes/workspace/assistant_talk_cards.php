<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: what a screen draws under an answer of a person's talk with
 * an assistant, besides its words. The work list of the request (one row a
 * tool call, kept in a small file a request while it runs and after it is
 * answered), the card of each change the answer proposes (from
 * ws_changes_map(), decided through the Workspace card's own actions), and
 * the link buttons of the records and reports the answer names. The
 * panel's Assistant column reads them through ws_talk_view_lines() and the
 * action assistant_talk_decide (includes/fn/assistant_panel.php).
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
 * How many rows a request's work list keeps; past it the oldest go.
 */
if (!defined('WS_TALK_WORK_LINES')) {
    define('WS_TALK_WORK_LINES', 40);
}

/**
 * How many of a proposal's fields its card shows before "n more".
 */
if (!defined('WS_TALK_CARD_ROWS')) {
    define('WS_TALK_CARD_ROWS', 6);
}

/**
 * How many rows "Compare" lists of a variant set or a bulk change.
 */
if (!defined('WS_TALK_COMPARE_ROWS')) {
    define('WS_TALK_COMPARE_ROWS', 50);
}

/**
 * The prefix of a task card's id ("task:5", a ws_ai_drafts row): a string,
 * so no change's card and no "Apply all" takes it.
 */
if (!defined('WS_TALK_TASK_CARD')) {
    define('WS_TALK_TASK_CARD', 'task:');
}

/**
 * How many link buttons stand under one answer.
 */
if (!defined('WS_TALK_LINKS')) {
    define('WS_TALK_LINKS', 4);
}

/**
 * The file that keeps a talk request's work list: one a request, in data/
 * (closed to the web). No table or column.
 *
 * @param int $request_id
 * @return string '' for no request
 */
function ws_talk_work_path($request_id)
{
    return ((int) $request_id > 0) ? PG_FUNCTIONS_DIR . '/data/assistant_talk/request-' . (int) $request_id . '.json' : '';
}

/**
 * A request's work list as kept: rows of tool, ok, report (the report a
 * read_report call read), at; the page report's row also page, from, to.
 *
 * @param int $request_id
 * @return array[]
 */
function ws_talk_work_read($request_id)
{
    $data = ws_talk_work_file($request_id);

    return (isset($data['lines']) && is_array($data['lines'])) ? array_values($data['lines']) : array();
}

/**
 * A request's work file whole: its work list (lines) and what the job's
 * leave keeps beside it (assistant_talk_leave.php). An empty list when
 * there is none or it cannot be read.
 *
 * @param int $request_id
 * @return array
 */
function ws_talk_work_file($request_id)
{
    $path = ws_talk_work_path($request_id);

    if (($path === '') || !is_file($path)) {
        return array('lines' => array());
    }

    $data = json_decode((string) @file_get_contents($path), true);

    return is_array($data) ? $data : array('lines' => array());
}

/**
 * Changes a request's work file through $change (file in, file out), every
 * other key kept, under one lock so two writers do not lose each other's
 * part.
 *
 * @param int      $request_id
 * @param callable $change
 * @return bool written
 */
function ws_talk_work_file_change($request_id, $change)
{
    $path = ws_talk_work_path($request_id);
    $dir = ($path !== '') ? dirname($path) : '';

    if (($path === '') || (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir))) {
        return false;
    }

    $handle = @fopen($path, 'c+');

    if (!$handle) {
        return false;
    }

    flock($handle, LOCK_EX);
    $data = json_decode((string) stream_get_contents($handle), true);
    $data = $change(is_array($data) ? $data : array('lines' => array()));
    $written = false;

    if (is_array($data)) {
        ftruncate($handle, 0);
        rewind($handle);
        $written = (fwrite($handle, (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) !== false);
        fflush($handle);
    }

    flock($handle, LOCK_UN);
    fclose($handle);

    return $written;
}

/**
 * One more row on a list; past WS_TALK_WORK_LINES the oldest go. Pure.
 *
 * @param array[] $lines
 * @param array   $line
 * @return array[]
 */
function ws_talk_work_append($lines, $line)
{
    $lines = array_values((array) $lines);
    $lines[] = $line;

    return (count($lines) > WS_TALK_WORK_LINES) ? array_slice($lines, -WS_TALK_WORK_LINES) : $lines;
}

/**
 * The row a tool call leaves on the list of a talk's request, or null for
 * a call that is no step of the work (the answer, a refusal to go on),
 * whose lines are the look's own (check_design) or that has proposed nothing
 * yet: it was answered with the rules of a kind, or its draft is made in the
 * next step (ws_scheduled_draft_ai_step()).
 * Pure.
 *
 * @param string $name   the tool
 * @param array  $args   what it was called with
 * @param mixed  $result what the model was told
 * @param int    $now
 * @return array|null tool, ok, report, at; page, from, to for the page report; of for a page read as a visitor
 */
function ws_talk_work_line($name, $args, $result, $now)
{
    $name = (string) $name;

    if (($name === '') || in_array($name, array('answer', 'fail', 'load_tools', 'check_design'), true)) {
        return null;
    }

    if ((strpos($name, 'propose_') === 0) && is_array($result) && !isset($result['error'])
        && (isset($result['rules']) || (($name === 'propose_scheduled_action') && empty($result['drafted'])))) {
        return null;
    }

    // A side read is one row, once it has ended (ai_side_read.php).
    $aside = null;

    if ($name === 'read_aside') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_side_read.php');
        $aside = ws_side_read_line($result);

        if ($aside === null) {
            return null;
        }
    }

    // A 3D drawing laid on the canvas is told as that.
    if (($name === 'change_canvas') && !empty($result['placed'])) {
        $name = 'place_3d';
    }

    // The open canvas took it while the assistant worked (canvas_live.php).
    if (($name === 'change_canvas') && is_array($result) && isset($result['look'])) {
        $name = 'changed_canvas';
    }

    $ok = !(is_array($result) && (isset($result['error']) || (isset($result['refused'], $result['operations']) && ((int) $result['operations'] === 0))));
    $report = (($name === 'read_report') && $ok && is_scalar($args['report'] ?? null)) ? (string) $args['report'] : '';
    $line = array('tool' => $name, 'ok' => $ok, 'report' => $report, 'at' => (int) $now);

    // A report keeps the days its route read (from, to), the page report its
    // page and aging whose invoices (side), for the link button that opens them
    // (ws_talk_report_link()).
    if ($report !== '') {
        $figures = (array) ($result['figures'] ?? array());
        $day = function ($value) {
            return (is_string($value) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}(?=T|\z)/', $value, $match)) ? $match[0] : '';
        };
        $told = explode(' to ', is_string($result['period'] ?? null) ? $result['period'] : '');
        $days = array(
            'from' => $day($figures['from'] ?? '') ?: ((count($told) === 2) ? $day($told[0]) : ''),
            'to'   => $day($figures['to'] ?? ($figures['as_of'] ?? '')) ?: ((count($told) === 2) ? $day($told[1]) : ''),
        );

        if ($report === 'page') {
            $line['page'] = (int) ($figures['page_id'] ?? 0);
            $line += $days;
        } else {
            $line += array_filter($days, 'strlen');
        }

        if (($report === 'aging') && (($figures['direction'] ?? '') === 'purchase')) {
            $line['side'] = 'purchase';
        }
    }

    // The page read as a visitor is named in its row.
    if (($name === 'read_page_as_visitor') && $ok) {
        $line['of'] = mb_substr((string) ($result['page'] ?? ''), 0, 100);
    }

    // The words searched for, the page read on the web (ai_web_search.php).
    if (in_array($name, array('search_web', 'read_web_page'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_web_search.php');
        $line['of'] = ws_ai_web_work_of($name, (array) $args, $result);
    }

    return $line + (array) $aside;
}

/**
 * After each tool call of Pinegrap AI (ws_ai_step()): a request asked in a
 * person's talk keeps the call as a row of its work list.
 *
 * @param array  $row    the request
 * @param string $name
 * @param array  $args
 * @param mixed  $result
 * @return void
 */
function ws_talk_work_tool($row, $name, $args, $result)
{
    $channel_id = (int) ($row['channel_id'] ?? 0);
    $line = ws_talk_work_line($name, is_array($args) ? $args : array(), $result, time());

    $looked = is_array($result) && isset($result['looked']);

    if ((!$line && !$looked) || ($channel_id <= 0) || !function_exists('ws_channel_is_assistant_talk')) {
        return;
    }

    $channel = ws_channel($channel_id);

    if (!is_array($channel) || !ws_channel_is_assistant_talk($channel)) {
        return;
    }

    $lines = $line ? array($line) : array();

    // The look the call took at what it made (ai_look_rounds.php).
    if ($looked) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_look_rounds.php');
        $lines = array_merge($lines, ws_look_lines_after((int) $row['id'], $result, time()));
    }

    if (!$lines) {
        return;
    }

    ws_talk_work_file_change((int) $row['id'], function ($file) use ($lines) {
        foreach ($lines as $line) {
            $file['lines'] = ws_talk_work_append((array) ($file['lines'] ?? array()), $line);
        }

        return $file;
    });
}

/**
 * What a row of the work list says, in the person's language. Pure but for
 * lang().
 *
 * @param string $tool
 * @param string $of   the page a call read as a visitor
 * @param bool   $ok   false for a call that was refused or failed
 * @return string
 */
function ws_talk_work_label($tool, $of = '', $ok = true)
{
    if ($tool === 'read_page_as_visitor') {
        return ($of !== '') ? lang(array('string' => 'Read the page {var:1} as a visitor', 'vars' => $of)) : lang('Read a page as a visitor');
    }

    if (in_array($tool, array('search_web', 'read_web_page'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_web_search.php');

        return ws_ai_web_work_label($tool, $of, $ok);
    }

    if ($tool === 'read_aside') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_side_read.php');

        return ws_side_read_label($of);
    }

    $read = array('read_channel', 'read_task', 'read_record', 'read_flow', 'read_page', 'read_canvas', 'read_live_page', 'read_mail_conversation', 'read_flow_runs', 'read_talk', 'read_site', 'read_module');

    if ($tool === 'read_report') {
        return lang('Read a report');
    }

    if ($tool === 'ask_page_design') {
        return lang('Asked for a page change');
    }

    if ($tool === 'read_card') {
        return lang('Read a card');
    }

    if ($tool === 'search_past_talks') {
        return lang('Looked in past conversations');
    }

    if ($tool === 'read_my_plans') {
        return lang('Read your plans');
    }

    if ($tool === 'read_memory') {
        return lang('Read the memory');
    }

    if (in_array($tool, array('remember', 'correct_memory', 'forget_memory'), true)) {
        return lang('Wrote into the memory');
    }

    if ($tool === 'read_ai_allowance') {
        return lang('Read today\'s AI allowance');
    }

    if (in_array($tool, array('search_records', 'search_messages', 'list_mail', 'list_waiting', 'find_screen', 'match_product_pictures'), true)) {
        return lang('Searched');
    }

    if (in_array($tool, $read, true)) {
        // What was done; the shared lang('Read a record') names a flow's box.
        return lang('Looked up a record');
    }

    if (strpos((string) $tool, 'propose_') === 0) {
        return $ok ? lang('Prepared a proposal') : lang('Proposal not made');
    }

    if ($tool === 'draw_picture') {
        return lang('Drew a picture');
    }

    if ($tool === 'make_video') {
        return lang('Started a video');
    }

    if ($tool === 'write_document') {
        return lang('Wrote a document');
    }

    if ($tool === 'send_voice_message') {
        return lang('Sent a voice message');
    }

    if ($tool === 'ask_person') {
        return lang('Asked you before the job');
    }

    if ($tool === 'ask_to_watch_screen') {
        return lang('Asked to see your screen');
    }

    if ($tool === 'draft_feedback') {
        return lang('Drafted feedback to Kodpen');
    }

    if ($tool === 'piece_drawn_video') {
        return lang('Drew a video');
    }

    if (in_array($tool, array('piece_ended_video', 'piece_ended_picture'), true)) {
        return lang('Not drawn: no panel tab was open.');
    }

    // Asked for in a note and stopped, or its asker lost the right
    // (assistant_note_cards.php).
    if (in_array($tool, array('piece_refused_video', 'piece_refused_picture'), true)) {
        return lang('Not kept: the request was stopped or the right to it was taken back.');
    }

    // The channel was closed to its asker while a tab drew it
    // (ws_ai_made_may_keep()).
    if (in_array($tool, array('piece_shut_video', 'piece_shut_picture'), true)) {
        return lang('Not kept: the channel was archived, or the person who asked can no longer write in it.');
    }

    if (in_array($tool, array('piece_failed_video', 'piece_failed_picture'), true)) {
        return lang('Not drawn: the panel tab could not draw it.');
    }

    // The loop of a 3D drawing on a talk's design (canvas_ai_loop3d.php).
    if ($tool === 'piece_drawn_loop') {
        return lang('Made the loop of the 3D drawing');
    }

    if ($tool === 'piece_stopped_loop') {
        return lang('The loop was stopped: its drawing was changed or taken away.');
    }

    if ($tool === 'piece_used_loop') {
        return lang('No loop was made: today\'s 3D drawings are used up.');
    }

    if (in_array($tool, array('piece_failed_loop', 'piece_ended_loop'), true)) {
        return lang('No loop was made: the 3D drawing stays a still.');
    }

    if ($tool === 'change_canvas') {
        return lang('Prepared changes for the canvas');
    }

    if ($tool === 'changed_canvas') {
        return lang('Changed the open canvas');
    }

    if ($tool === 'read_3d_guide') {
        return lang('Read how a 3D drawing is made');
    }

    if ($tool === 'draw_3d') {
        return lang('Drew a 3D draft');
    }

    if ($tool === 'place_3d') {
        return lang('Placed a 3D drawing');
    }

    if ($tool === 'fill_screen') {
        return lang('Prepared values for the screen');
    }

    if ($tool === 'find_photos') {
        return lang('Looked for free photos');
    }

    if (in_array($tool, array('draw_canvas', 'edit_canvas', 'make_live_page', 'edit_live_page'), true)) {
        return lang('Drew on a canvas');
    }

    if (($tool === 'page_rewrite') || (strpos($tool, 'page_') === 0)) {
        return lang('Changed the page');
    }

    return lang('Used a tool');
}

/**
 * A work list as a screen draws it: each row's words and whether it was
 * done or refused. Pure but for lang().
 *
 * @param array[] $lines ws_talk_work_read()
 * @return array[] text, ok; note and warn for a look (ws_look_row())
 */
function ws_talk_work_rows($lines)
{
    $out = array();

    foreach ((array) $lines as $line) {
        if (in_array($line['tool'] ?? '', array('look', 'mend'), true)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_look_rounds.php');
            $out[] = ws_look_row($line);
            continue;
        }

        $out[] = array('text' => ws_talk_work_label((string) ($line['tool'] ?? ''), (string) ($line['of'] ?? ''), !empty($line['ok'])), 'ok' => !empty($line['ok']));
    }

    return $out;
}

/**
 * The panel screen each report read_report reads opens on, and the words
 * of its button. The Visitors overview shows the traffic, content and
 * page clicks reports too. Pure but for lang().
 *
 * @return array report key => file, text, icon
 */
function ws_talk_report_screens()
{
    $visitors = array('file' => 'visitors.php', 'text' => lang('Open visitors'), 'icon' => 'bi-bar-chart');

    return array(
        'sales'       => array('file' => 'view_order_report.php', 'text' => lang('Open the sales report'), 'icon' => 'bi-graph-up'),
        'products_sold' => array('file' => 'view_order_report.php', 'text' => lang('Open the sales report'), 'icon' => 'bi-graph-up'),
        'visitors'    => $visitors,
        'traffic'     => $visitors,
        'top_content' => $visitors,
        'page_clicks' => $visitors,
        'page'        => $visitors,
        'search'      => array('file' => 'search_console.php', 'text' => lang('Open Search Console'), 'icon' => 'bi-search'),
        'not_found'   => array('file' => 'view_not_found_log.php', 'text' => lang('Open the not found log'), 'icon' => 'bi-signpost-split'),
        'vat'         => array('file' => 'erp_vat_report.php', 'text' => lang('Open the VAT report'), 'icon' => 'bi-receipt'),
        'profit'      => array('file' => 'erp_profit.php', 'text' => lang('Open profit'), 'icon' => 'bi-cash-stack'),
        'aging'       => array('file' => 'erp_aging.php', 'text' => lang('Open aging'), 'icon' => 'bi-hourglass-split'),
    );
}

/**
 * Where a report's link button opens: its screen on the days that were read,
 * in the words of that screen's address, so that it shows the answer's
 * figures; for the page report with that page's clicks and scrolling chosen
 * (includes/visitors/clicks.php). A screen whose address takes no days
 * (Search Console, the not found log) opens as it is. Pure.
 *
 * @param array        $screen ws_talk_report_screens() entry
 * @param string|array $read   a report key, or its work row (report, page, from, to, side)
 * @return string the file and its query
 */
function ws_talk_report_link($screen, $read)
{
    $file = (string) $screen['file'];

    if (!is_array($read)) {
        return $file;
    }

    $from = (string) ($read['from'] ?? '');
    $to = (string) ($read['to'] ?? '');
    $query = array();

    if (($file === 'erp_aging.php') && ($to !== '')) {
        $query = array('direction' => (($read['side'] ?? '') === 'purchase') ? 'purchase' : 'sales', 'as_of' => $to);
    } elseif (($from !== '') && ($to !== '')) {
        if ($file === 'visitors.php') {
            $query = array('p' => 'custom', 'from' => $from, 'to' => $to);
        } elseif (in_array($file, array('erp_vat_report.php', 'erp_profit.php'), true)) {
            $query = array('range' => 'dates', 'from' => $from, 'to' => $to);
        } elseif ($file === 'view_order_report.php') {
            list($query['start_year'], $query['start_month'], $query['start_day']) = explode('-', $from);
            list($query['stop_year'], $query['stop_month'], $query['stop_day']) = explode('-', $to);
        }
    }

    if (((string) ($read['report'] ?? '') !== 'page') || ((int) ($read['page'] ?? 0) <= 0)) {
        return $file . ($query ? '?' . http_build_query($query, '', '&') : '');
    }

    $query['clicks_page'] = (string) (int) $read['page'];

    return $file . '?' . http_build_query($query, '', '&') . '#clicks';
}

/**
 * The link buttons under an answer: first the reports its request read,
 * each opening its panel screen, then the screens its words link that the
 * reader may open (ws_talk_screen_link_buttons()), then the records its
 * words tag, each opening the record's own screen. A record the reader may not open (not
 * known to them, gone, or with no screen) gives none; a web address the
 * model wrote is never one: only tags and reports are read. Each target
 * once, at most WS_TALK_LINKS. Pure.
 *
 * @param array    $reports the report keys the request read for the
 *                          reader, or their work rows (ws_talk_work_line():
 *                          only a read that passed their rights is kept)
 * @param array[]  $tokens  ws_tokens() of the answer's words
 * @param array    $refs    ws_refs_resolve() of those tokens
 * @param array    $screens ws_talk_report_screens()
 * @param string   $base    the panel's address, ending in /
 * @param array[]  $named   ws_talk_screen_link_buttons() of the answer
 * @return array[] text, url, icon
 */
function ws_talk_link_buttons($reports, $tokens, $refs, $screens, $base, $named = array())
{
    $out = array();
    $seen = array();

    foreach ((array) $reports as $read) {
        $key = is_array($read) ? (string) ($read['report'] ?? '') : (string) $read;
        $screen = $screens[$key] ?? null;
        $link = $screen ? ws_talk_report_link($screen, $read) : '';

        if (!$screen || isset($seen[$link])) {
            continue;
        }

        $seen[$link] = true;
        $seen[$base . $link] = true;
        $out[] = array('text' => $screen['text'], 'url' => $base . $link, 'icon' => $screen['icon']);
    }

    foreach ((array) $named as $button) {
        if (isset($seen[$button['url']])) {
            continue;
        }

        $seen[$button['url']] = true;
        $out[] = $button;
    }

    foreach ((array) $tokens as $token) {
        $type = (string) ($token['type'] ?? '');

        // People, groups, applications and messages are no record to open.
        if (in_array($type, array('user', 'dept', 'app', 'message'), true)) {
            continue;
        }

        $ref = $refs[$type . ':' . (int) ($token['id'] ?? 0)] ?? null;

        if (!$ref || empty($ref['known']) || !empty($ref['gone']) || ((string) $ref['url'] === '') || isset($seen[$ref['url']])) {
            continue;
        }

        $seen[$ref['url']] = true;
        $out[] = array('text' => ltrim((string) $ref['label'], '#@'), 'url' => (string) $ref['url'], 'icon' => ((string) $ref['icon'] !== '') ? (string) $ref['icon'] : 'bi-box-arrow-up-right');
    }

    return array_slice($out, 0, WS_TALK_LINKS);
}

/**
 * The line of a decided card: what was chosen, by whom and when, as far as
 * they are known. Pure but for lang().
 *
 * @param string $what Applied | Dismissed | Undone | Opened as a flow
 * @param string $by   the person's name, '' for none
 * @param string $at   the time as the talk writes it, '' for none
 * @return string
 */
function ws_talk_decided_line($what, $by, $at)
{
    // Named one by one, so that the translation check finds them.
    $lines = array(
        'Applied' => array(
            lang('Applied'),
            lang(array('string' => 'Applied · {var:1}', 'vars' => $at)),
            lang(array('string' => 'Applied by {var:1}', 'vars' => $by)),
            lang(array('string' => 'Applied by {var:1} · {var:2}', 'vars' => array($by, $at))),
        ),
        'Dismissed' => array(
            lang('Dismissed'),
            lang(array('string' => 'Dismissed · {var:1}', 'vars' => $at)),
            lang(array('string' => 'Dismissed by {var:1}', 'vars' => $by)),
            lang(array('string' => 'Dismissed by {var:1} · {var:2}', 'vars' => array($by, $at))),
        ),
        'Undone' => array(
            lang('Undone'),
            lang(array('string' => 'Undone · {var:1}', 'vars' => $at)),
            lang(array('string' => 'Undone by {var:1}', 'vars' => $by)),
            lang(array('string' => 'Undone by {var:1} · {var:2}', 'vars' => array($by, $at))),
        ),
        'Opened as a flow' => array(
            lang('Opened as a flow'),
            lang(array('string' => 'Opened as a flow · {var:1}', 'vars' => $at)),
            lang(array('string' => 'Opened as a flow by {var:1}', 'vars' => $by)),
            lang(array('string' => 'Opened as a flow by {var:1} · {var:2}', 'vars' => array($by, $at))),
        ),
    );

    return $lines[$what][(($by !== '') ? 2 : 0) + (($at !== '') ? 1 : 0)];
}

/**
 * One sentence on what a yes to a proposed change does; one that cannot be
 * undone says so in it. Pure but for lang().
 *
 * @param array $change ws_changes_map() entry
 * @return string
 */
function ws_talk_change_does($change)
{
    $type = (string) ($change['type'] ?? '');
    $action = (string) ($change['action'] ?? 'update');
    $bulk = ($action === 'bulk') && is_array($change['bulk'] ?? null) ? $change['bulk'] : null;

    if (($action === 'draft') && in_array($type, array('scheduled', 'flow'), true)) {
        return lang('Opens a new flow you can change before it runs.');
    }

    if ($type === 'mcp_call') {
        return lang('Runs this call on the other service. This cannot be undone.');
    }

    if (in_array($type, array('setting', 'maintenance_page'), true)) {
        return lang('Changes the whole site.');
    }

    $reach = $bulk ? (int) (!empty($bulk['work']) ? ($bulk['open'] ?? ($bulk['total'] ?? 0)) : ($bulk['total'] ?? 0)) : 0;

    // One record is spoken of as one.
    if ($reach === 1) {
        return !empty($bulk['work']) ? lang('Does this to the record.')
            : (!empty($bulk['delete']) ? ((($bulk['bin'] ?? '') !== '') ? lang('Moves this record to the Recycle Bin.') : lang('Deletes this record for good.')) : (!empty($bulk['create']) ? lang('Adds this new record.') : lang('Writes the new values to this record.')));
    }

    // One act on many records (bulk_work.php): its rows say which.
    if ($bulk && !empty($bulk['work'])) {
        return lang(array('string' => 'Does this to {var:1} records at once.', 'vars' => $reach));
    }

    if ($bulk) {
        return lang(array(
            'string' => !empty($bulk['delete']) ? ((($bulk['bin'] ?? '') !== '') ? 'Moves these {var:1} records to the Recycle Bin.' : 'Deletes these {var:1} records for good.')
                : (!empty($bulk['create']) ? 'Makes these {var:1} new records at once.' : 'Changes these {var:1} records at once.'),
            'vars'   => $reach,
        ));
    }

    // A deletion's own sentence says whether the Recycle Bin keeps it.
    if ($action === 'delete') {
        return ((string) ($change['warning'] ?? '') !== '') ? (string) $change['warning'] : lang('Deletes this record.');
    }

    if ($action === 'create') {
        return !empty($change['lasting']) ? lang('Adds this new record. This cannot be undone.') : lang('Adds this new record.');
    }

    if ($action === 'update') {
        // Asked every time and taken back (ws_agent_undo_asked()).
        if (!empty($change['takes_back'])) {
            return lang('Writes the new values to this record. You can undo it for 7 days.');
        }

        return !empty($change['lasting']) ? lang('Writes the new values to this record. This cannot be undone.') : lang('Writes the new values to this record.');
    }

    return !empty($change['lasting']) ? lang('Does this to the record. This cannot be undone.') : lang('Does this to the record.');
}

/**
 * A proposed change as the panel's card draws it, from its entry of
 * ws_changes_map(): the title with the record kind's icon, at most
 * WS_TALK_CARD_ROWS rows and how many more, what the reader may do, the
 * decided line, and the before and after "Compare" shows (none for a new
 * record, nor for a kind the panel does not decide: those are decided in
 * the Workspace). A flow draft (a flow proposed, or a scheduled action
 * drafted) is not applied: while it waits for its person it is opened as a
 * new flow ("Open as a flow", ws_flow_draft_open()) or dismissed; once
 * opened its line links the flow. Pure but for lang().
 *
 * @param array  $change ws_changes_map() entry
 * @param string $icon   the record kind's icon
 * @return array
 */
function ws_talk_change_card($change, $icon)
{
    $action = (string) ($change['action'] ?? 'update');
    $status = (string) ($change['status'] ?? 'pending');
    $here = !in_array((string) ($change['type'] ?? ''), array('scheduled', 'flow'), true) && ($action !== 'draft');
    $bulk = ($action === 'bulk') && is_array($change['bulk'] ?? null) ? $change['bulk'] : null;
    $mcp = ((string) ($change['type'] ?? '') === 'mcp_call');
    $draft = ($action === 'draft') && in_array((string) ($change['type'] ?? ''), array('scheduled', 'flow'), true);
    // The draft's entry carries draft only for the person it waits for,
    // who may still post where it was asked and build flows.
    $can_open = $draft && ($status === 'pending') && !empty($change['draft']);
    $flow_id = $draft ? (int) ($change['flow_id'] ?? 0) : 0;
    $fields = array_values((array) ($change['fields'] ?? array()));
    $rows = array();
    $compare = array();
    // A new record is compared with nothing: "Compare" shows its long values
    // whole.
    $cut = false;

    foreach ($fields as $field) {
        $from = (string) ($field['from'] ?? '');
        $to = (string) ($field['to'] ?? '');
        $rows[] = array('label' => (string) ($field['label'] ?? ''), 'from' => $from, 'to' => $to, 'html' => (string) ($field['html'] ?? ''))
            + (isset($field['steps']) ? array('steps' => $field['steps']) : array())
            + (isset($field['pictures']) ? array('pictures' => $field['pictures']) : array())
            + (isset($field['picture']) ? array('picture' => $field['picture'], 'about' => (string) ($field['about'] ?? '')) : array());

        $cut = $cut || !empty($field['cut']);

        if (($from !== '') || ($action === 'update') || !empty($field['cut'])) {
            $compare[] = array('label' => (string) ($field['label'] ?? ''), 'from' => !empty($field['stands']) ? $to : $from, 'to' => $to);
        }
    }

    $name = ((string) ($change['record_label'] ?? '') !== '') ? (string) $change['record_label'] : '';
    $decided = (string) ($change['decided'] ?? '');
    $by = (string) ($change['decided_by'] ?? '');
    $line = '';

    if (($status === 'applied') && $draft) {
        $line = ws_talk_decided_line('Opened as a flow', $by, $decided);
    } elseif ($status === 'applied') {
        // The decision's own line is not drawn in a talk: the card names the
        // permission nobody was asked under.
        $stood = (string) ($change['stood_on'] ?? '');
        $line = ($stood !== '') ? (($decided !== '') ? rtrim($stood, '.') . ' · ' . $decided : $stood) : ws_talk_decided_line('Applied', $by, $decided);

        // What an assistant wrote into the memory, with its words.
        if ((string) ($change['said'] ?? '') !== '') {
            $words = array_column($fields, ($action === 'delete') ? 'from' : 'to', 'name');
            $line = $change['said'] . (((string) ($words['text'] ?? '') !== '') ? ' · ' . ws_memory_first_line($words['text']) : '');
        }
    } elseif ($status === 'dismissed') {
        // Set aside for its corrected proposal, or closed unanswered.
        $line = ((string) ($change['error'] ?? '') !== '') ? (string) $change['error'] : ws_talk_decided_line('Dismissed', $by, $decided);
    } elseif ($status === 'undone') {
        $line = ws_talk_decided_line('Undone', (string) ($change['undone_by'] ?? ''), (string) ($change['undone'] ?? ''));
    } elseif ($status === 'failed') {
        $line = ((string) ($change['error'] ?? '') !== '') ? (string) $change['error'] : lang('It could not be applied.');
    } elseif ($status === 'stale') {
        // Not written over: the record changed after the proposal.
        $line = lang('The record changed after the proposal, so it was not applied.');
    } elseif ($status === 'applying') {
        $line = lang('Being applied…');
    }

    // A waiting draft says under its rows what was kept with it: what is left
    // to fill in and what the assistant said of it.
    $note = (string) ($draft ? ($change['reason'] ?? '') : ($change['note'] ?? ''));
    $more = max(0, count($rows) - WS_TALK_CARD_ROWS);
    $progress = $bulk ? ($bulk['progress'] ?? null) : null;

    // A bulk change's rows are a few of its records (its title names how
    // many): "and N more" counts the records it reaches, and once applied
    // the quiet line says how it went, as the channel's card does.
    if ($bulk) {
        $total = (int) ($bulk['total'] ?? 0);
        $more = max(0, $total - min(count($rows), WS_TALK_CARD_ROWS));

        if (is_array($progress) && ($status !== 'applying')) {
            $note = lang(array(
                'string' => !empty($bulk['create']) ? '{var:1} made · {var:2} left out · {var:3} could not be made' : '{var:1} changed · {var:2} left as they were · {var:3} could not be changed',
                'vars'   => array((int) ($progress['done'] ?? 0), (int) ($progress['skipped'] ?? 0), (int) ($progress['failed'] ?? 0)),
            ));
        }

        // Nothing written, or some that could not be: said on the folded line.
        if (($status === 'applied') && is_array($progress)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_reach.php');
            $outcome = ws_bulk_outcome($progress, !empty($bulk['create']));
            $line .= ($outcome !== '') ? ' · ' . $outcome : '';
        }

        if (($status === 'applying') && is_array($progress)) {
            $reached = (int) ($progress['done'] ?? 0) + (int) ($progress['skipped'] ?? 0) + (int) ($progress['failed'] ?? 0);
            $line .= ' ' . lang(array('string' => '{var:1} of {var:2} done', 'vars' => array($reached, (int) ($progress['total'] ?? 0))));
        }
    }

    // Pictures for many products (bulk_pictures.php): every row is on the
    // card, those past the first ones folded; a row that was not written
    // is named with its reason.
    $pictures = $bulk && !empty($bulk['pictures']);
    // So is every part of a task given whole (task_whole.php).
    // And every row of a card of work, with what each came to (bulk_work.php).
    $work = $bulk && !empty($bulk['work']);
    // And every set of a card of variant sets (bulk_variant_sets.php).
    $sets = $bulk && !empty($bulk['sets']);
    // And every row of a drafted flow: its amounts, how it starts, its boxes.
    $folds = $pictures || $work || $sets || $draft || (((string) ($change['type'] ?? '') === 'task') && ($action === 'create'));
    $more = ($folds && !$pictures) ? 0 : $more;

    // E-mail conversations: what was left as it was and why, and how an
    // Undo went (ai_mail_kinds.php).
    if ($bulk && ((string) ($change['type'] ?? '') === 'mail_state')) {
        if ($status === 'undone') {
            $note = (string) ($bulk['undone'] ?? '');
        } elseif (is_array($progress) && !empty($progress['errors'])) {
            $note .= ' · ' . implode(' ', (array) $progress['errors']);
        }
    }

    if ($work) {
        $note = trim((string) ($change['note'] ?? '') . ' ' . (string) $bulk['said']);

        foreach ($rows as $index => $row) {
            $rows[$index] += array_intersect_key($fields[$index], array('row' => 1, 'state' => 1, 'mark' => 1, 'why' => 1, 'asks' => 1));
        }

        $more = max(0, (int) $bulk['total'] - count($rows));
    }

    if ($pictures) {
        $more = 0;

        foreach ($rows as $index => $row) {
            $rows[$index]['row'] = (int) ($fields[$index]['row'] ?? 0);
        }

    }

    if (($pictures || $sets) && is_array($progress) && !empty($progress['errors'])) {
        $note .= ' · ' . implode(' · ', (array) $progress['errors']);
    }

    // An MCP call runs with the asker's own account: which one, or what is
    // missing before it can run.
    if ($mcp && is_array($change['account'] ?? null)) {
        $note = lang(array('string' => 'Runs with your own account on @{var:1}.', 'vars' => (string) ($change['account']['alias'] ?? '')));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');

    return array(
        'id'          => (int) ($change['id'] ?? 0),
        // Its kind in the register of asking cards (pg_assistant_ask.js),
        // and what a yes does.
        'ask'         => $draft ? 'flow' : (((string) ($change['type'] ?? '') === 'setting') ? 'setting' : 'change'),
        'does'        => (string) ($change['does'] ?? ws_talk_change_does($change)),
        // A flow draft has no record kind's tag: the Flows icon.
        'icon'        => ((string) ($change['icon'] ?? '') !== '') ? (string) $change['icon'] : (($icon !== '') ? $icon : ($mcp ? 'bi-plug' : ($draft ? 'bi-diagram-3' : 'bi-pencil-square'))),
        'kind'        => (string) ($change['type_label'] ?? ''),
        'action'      => (string) ($change['action_label'] ?? ''),
        'name'        => $name,
        // The written memory record's drawer (ws_memory_record_entry()).
        'record_url'  => (string) ($change['record_url'] ?? ''),
        'record_html' => ($name === '') ? (string) ($change['record_html'] ?? '') : '',
        // What the decided line says before the name, where a name alone does
        // not tell what was done, and the document it made (change_made.php).
        'did'         => in_array($action, array('update', 'create', 'bulk', 'run', 'draft'), true) ? '' : (string) ($change['action_label'] ?? ''),
        'made'        => (($status === 'applied') && is_array($change['made'] ?? null)) ? $change['made'] : null,
        'rows'        => $folds ? $rows : array_slice($rows, 0, WS_TALK_CARD_ROWS),
        'fold'        => $folds ? WS_TALK_CARD_ROWS : 0,
        'take_out'    => ($pictures || $work) && !empty($bulk['take_out']),
        'each'        => $work && !empty($bulk['each']),
        'more'        => $more,
        'hidden'      => !empty($change['hidden']),
        // Nothing brings it back, and it takes a record away: "Apply all"
        // counts those (ws_talk_bulk()).
        'lasting'     => ($status === 'pending') && !empty($change['lasting']),
        'gone'        => ($status === 'pending') && ($action === 'delete') && !empty($change['lasting']),
        'warning'     => (string) ($change['warning'] ?? ''),
        // What the person sets as they press Apply, drawn by the server, and
        // on the applied card what was chosen (change_choices.php).
        'choices_html' => ($here && !$bulk) ? (string) ($change['choices_html'] ?? '') : '',
        'chosen'      => array_values((array) ($change['chosen'] ?? array())),
        // A product that goes on sale without a picture: text, url, link.
        'picture'     => is_array($change['picture'] ?? null) ? $change['picture'] : null,
        // A product switched off that goes on being sold: pieces.
        'off_sale'    => is_array($change['off_sale'] ?? null) ? $change['off_sale'] : null,
        // The other ways in an account keeps when its e-mail changes: pieces.
        'ways_in'     => is_array($change['ways_in'] ?? null) ? $change['ways_in'] : null,
        // A quiet line under the rows (a settings change: "Changes the whole
        // site."), and a card that is applied by itself, never with others.
        'note'        => $note,
        // The note says what a bulk change came to.
        'outcome'     => $bulk && ($status !== 'pending'),
        'nothing'     => ($status === 'applied') && is_array($progress) && ((int) ($progress['done'] ?? 0) === 0),
        // A bulk change and an MCP call are each decided on their own card,
        // never by "Apply all".
        'alone'       => !empty($change['alone']) || $bulk || $mcp,
        // Asked before Apply, as a channel's card asks.
        'confirm'     => ws_change_press_asks($change),
        // The two answers of a change that is asked every time, in place of
        // Apply and Dismiss.
        'yes'         => (string) ($change['words']['apply'] ?? ''),
        'no'          => (string) ($change['words']['dismiss'] ?? ''),
        // "Allow for good" beside them, and the sentence that says what it
        // means (standing_leave.php).
        'for_good'    => ($here && !$bulk && is_array($change['for_good'] ?? null)) ? $change['for_good'] : null,
        // The person who applied a bulk change carries it on a slice at a
        // time while the card is open (ws_ai_bulk_step); the screens' tick
        // and the Workspace job finish what a closed one left.
        'step'        => $bulk && ($status === 'applying') && !empty($bulk['mine']),
        'status'      => $status,
        'line'        => $line,
        // What was found on it once it was applied (change_after_look.php).
        'found'       => ($status === 'applied') ? ($change['found'] ?? null) : null,
        'can_apply'   => $here && !empty($change['can_apply']),
        'can_dismiss' => ($here || $draft) && !empty($change['can_dismiss']),
        'can_undo'    => $here && !empty($change['can_undo']) && ($status === 'applied'),
        'undo_asks'   => (string) ($change['undo_asks'] ?? ''),
        'can_open'    => $can_open,
        'open_flow'   => $can_open ? lang('Open as a flow') : '',
        // A flow of its own: the Flows screen shows it on its canvas without
        // leaving the talk (PGWsFlow.drafts, workspace_flow.js).
        'opens_here'  => $can_open && ((string) $change['type'] === 'flow') && !empty($change['new_flow']),
        // The flow a draft was opened as, linked from its decided line.
        'flow_url'    => (($status === 'applied') && ($flow_id > 0)) ? ws_talk_flow_url($flow_id) : '',
        'flow_link'   => (($status === 'applied') && ($flow_id > 0)) ? lang('Open the flow') : '',
        'no_right'    => !empty($change['no_right']) ? lang('You may not change a record of this kind, so this cannot be applied.') : '',
        // Why an MCP call cannot run yet ("Connect your own account to @x
        // to run it: the call runs with it."), that a step of a chain is
        // applied with the others, or that the record is gone.
        'blocked'     => (($status === 'pending') && ($mcp || !empty($change['chain']) || !empty($change['record_gone']))) ? (string) ($change['blocked'] ?? '') : '',
        'elsewhere'   => (!$here && !$draft && ($status === 'pending')) ? lang('Decide it in the Workspace.') : '',
        'compare'     => ($here && !$bulk && !$mcp && (($action !== 'create') || $cut) && !empty($compare) && empty($change['hidden'])) ? $compare : array(),
        // A card of a kind with rows: every row under "Compare".
        'table'       => ($here && !$mcp && (!$folds || $sets) && empty($change['hidden'])) ? ws_talk_change_table($change) : null,
    ) + (!empty($change['beside']) ? array('said' => $change['beside']) : array());
}

/**
 * The rows of a change whose card shows only some of them, for "Compare":
 * a variant set's variants (its matrix; of many sets, ws_bulk_sets_table()),
 * a bulk change's records before and after, and a new record's fields and lines past the card's rows. At most
 * WS_TALK_COMPARE_ROWS, and how many more there are; null for a change with
 * nothing to add to its card. Pure but for lang().
 *
 * @param array $change ws_changes_map() entry
 * @return array|null head (string[]), rows (string[][]), more, note, keep
 *                    (the columns whose cells stay on one line)
 */
function ws_talk_change_table($change)
{
    $action = (string) ($change['action'] ?? 'update');
    $head = array();
    $rows = array();
    $total = null;
    $note = '';
    $keep = array();

    if (!empty($change['bulk']['sets'])) {
        return ws_bulk_sets_table($change['fields'] ?? array());
    }

    if ($action === 'bulk') {
        $bulk = (array) ($change['bulk'] ?? array());
        $new = !empty($bulk['create']);
        $gone = !empty($bulk['delete']);
        $head = $gone ? array(lang('Record')) : ($new ? array(lang('Record'), lang('Value')) : array(lang('Record'), lang('Before'), lang('After')));

        foreach ((array) ($bulk['rows'] ?? array()) as $row) {
            $label = (string) ($row['label'] ?? '');
            $to = (string) ($row['to'] ?? '');
            $rows[] = $gone ? array($label) : ($new ? array($label, $to) : array($label, (string) ($row['from'] ?? ''), $to));
        }

        $total = max(count($rows), (int) ($bulk['total'] ?? 0));
    } elseif ($action === 'create') {
        $fields = array_values((array) ($change['fields'] ?? array()));

        foreach ($fields as $field) {
            if (!is_array($field['matrix'] ?? null)) {
                continue;
            }

            // An attribute's label is written for a form ("Colour:").
            $head = array_map(function ($name) {
                return rtrim((string) $name, ': ');
            }, (array) ($field['matrix']['head'] ?? array()));

            // The SKU and the price.
            $price = (int) ($field['matrix']['price'] ?? 0);
            $keep = ($price > 0) ? array($price - 1, $price) : array();

            foreach ((array) ($field['matrix']['rows'] ?? array()) as $row) {
                $manual = !empty($row['manual']);
                $note = $manual ? '* ' . (string) ($field['matrix']['manual'] ?? '') : $note;
                $rows[] = array_merge(array_map('strval', (array) ($row['options'] ?? array())), array((string) ($row['sku'] ?? ''), (string) ($row['price'] ?? '') . ($manual ? ' *' : '')),
                    isset($row['stock']) ? array_map('strval', array_merge(array($row['stock']), (array) ($row['more'] ?? array()))) : array());
            }
        }

        if (!$rows && (count($fields) > WS_TALK_CARD_ROWS)) {
            $head = array(lang('Field'), lang('Value'));

            foreach ($fields as $field) {
                $rows[] = array((string) ($field['label'] ?? ''), (string) ($field['to'] ?? ''));
            }
        }
    }

    if (!$rows) {
        return null;
    }

    $total = ($total === null) ? count($rows) : $total;
    $rows = array_slice($rows, 0, WS_TALK_COMPARE_ROWS);

    return array('head' => $head, 'rows' => $rows, 'more' => max(0, $total - count($rows)), 'note' => $note, 'keep' => $keep);
}

/**
 * The Flows canvas's address of a flow (pure).
 *
 * @param int $flow_id
 * @return string
 */
function ws_talk_flow_url($flow_id)
{
    return OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace_flows.php?flow=' . (int) $flow_id;
}

/**
 * The record kinds' icons, by the type of a proposed change.
 *
 * @param array $viewer ws_viewer()
 * @return array change type => icon
 */
function ws_talk_change_icons($viewer)
{
    $tags = ws_ref_types($viewer);
    $out = array();

    foreach (ws_change_types() as $type => $info) {
        $tag = (string) ($info['tag'] ?? '');
        $out[$type] = ($tag !== '') ? (string) ($tags[$tag]['icon'] ?? '') : '';
    }

    return $out;
}

/**
 * What stands under each answer of a talk besides its words: the work
 * list of the request it answered, the cards of the changes it proposes,
 * and its link buttons. Read once for all the lines given: one query for
 * the requests, and the tags' own.
 *
 * @param array   $viewer  ws_viewer()
 * @param array[] $rows    ws_messages rows of the talk
 * @param array   $changes message id => ws_changes_map() entries
 * @param array[] $lines   ws_talk_line() rows
 * @return array[] the lines, an answer with steps, cards and links
 */
function ws_talk_extras($viewer, $rows, $changes, $lines)
{
    $bodies = array();
    $answers = array();

    foreach ((array) $rows as $row) {
        $bodies[(int) $row['id']] = (string) ($row['body'] ?? '');
    }

    foreach ($lines as $line) {
        if (!$line['mine'] && !$line['quiet']) {
            $answers[] = (int) $line['id'];
        }
    }

    if (empty($answers)) {
        return $lines;
    }

    $requests = array();
    $rows_of = array();
    $designs = array();

    foreach ((array) db_items("SELECT id, message_id, reply_message_id, channel_id, requested_by, status, page_id, note_id FROM ws_ai_requests WHERE reply_message_id IN (" . implode(',', $answers) . ")") as $request) {
        $requests[(int) $request['reply_message_id']] = (int) $request['id'];
        $rows_of[(int) $request['reply_message_id']] = $request;

        // A page's request (the Studio's, or one a talk started): its
        // proposals are cards under its answer (designer_ai_reach.php).
        if (((int) $request['page_id'] > 0) && ((int) $request['note_id'] === 0)) {
            $designs[(int) $request['reply_message_id']] = (int) $request['id'];
        }
    }

    // And those that stand under a line itself: asked in the talk, on a task
    // or in a note (assistant_page_proposals.php).
    $design_cards = (function_exists('ws_design_ai') && ws_design_ai()) ? pg_design_ai_answer_cards($answers, $designs, $viewer) : array();
    // The tasks each answer proposed (ws_ai_drafts, claude.php).
    $tasks = function_exists('ws_claude_drafts_map') ? ws_claude_drafts_map($viewer, $answers) : array();

    // The pictures each request drew in the talk (assistant_talk_picture.php).
    $pictures = (function_exists('ws_talk_picture_cards') && $requests) ? ws_talk_picture_cards(array_values($requests)) : array();

    // The job's leave card, "Go on" and the changes still asked under a
    // leave (assistant_talk_leave.php).
    $counts = array();

    foreach ($answers as $id) {
        $counts[$id] = count((array) ($changes[$id] ?? array()));
    }

    $leaves = function_exists('ws_talk_leave_lines') ? ws_talk_leave_lines($viewer, $rows_of, $counts) : array();

    $tokens = array();
    $work = array();
    $files = array();

    foreach ($answers as $id) {
        $tokens[$id] = ws_tokens($bodies[$id] ?? '');
        $files[$id] = isset($requests[$id]) ? ws_talk_work_file($requests[$id]) : array('lines' => array());
        $work[$id] = array_values((array) ($files[$id]['lines'] ?? array()));
    }

    // The videos and documents each request made (assistant_talk_results.php).
    // By answer: only the work files that hold any.
    $made = array();

    foreach ($files as $id => $file) {
        if (!empty($file['videos']) || !empty($file['documents']) || !empty($file['designs']) || !empty($file['redrawn']) || !empty($file['pages']) || !empty($file['voices'])) {
            $made[$id] = $file;
        }
    }

    $results = ($made && function_exists('ws_talk_result_cards')) ? ws_talk_result_cards($made) : array();
    // A document card's "Save as a draft post": the reader's homes, read
    // only when an answer holds a document (ai_posts.php).
    $offer = null;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');

    foreach ($results as $made_id => $result) {
        if (!empty($result['documents']) && ($offer === null) && function_exists('ws_ai_posts_document_offer')) {
            $offer = ws_ai_posts_document_offer(ws_ai_posts_card_homes($viewer)) ?: false;
        }

        foreach ((array) ($result['documents'] ?? array()) as $doc_index => $document) {
            $results[$made_id]['documents'][$doc_index]['post'] = $offer ?: null;
        }
    }

    // The designs each request drew (assistant_talk_design.php).
    $drawn = ($made && function_exists('ws_talk_design_cards')) ? ws_talk_design_cards($made) : array();
    $live = $made ? ws_talk_page_cards($viewer, $made) : array();
    // The voice messages the person asked for (voice_talk.php).
    $voices = array();

    if (array_filter(array_column($made, 'voices'))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/voice_talk.php');
        $voices = ws_voice_talk_cards($made);
    }

    // The requests with a piece still to be drawn, and a note's still at
    // work: the open talk reads their answers again when it is done
    // (pg_assistant_talk.js).
    $drawing = array_column(array_filter(ws_talk_pieces_read((int) $viewer['id']), function ($piece) {
        return (string) ($piece['state'] ?? '') === 'waiting';
    }), 'request', 'request') + array_column(array_filter($rows_of, function ($request) {
        return ((int) $request['note_id'] > 0) && in_array((string) $request['status'], array('queued', 'sent', 'running'), true);
    }), 'id', 'id');
    $refs = ws_refs_resolve($viewer, call_user_func_array('array_merge', array_merge(array(array()), array_values($tokens))));
    $icons = empty($changes) ? array() : ws_talk_change_icons($viewer);
    $screens = ws_talk_report_screens();
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    // The screens the reader may open, read only when an answer links into
    // the panel (assistant_talk_screens.php).
    $full = ws_talk_screens_base();
    // The records of what was decided a moment ago, for the open screens.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open_records.php');
    $written = ws_change_open_records_of($changes ? array_merge(...array_map('array_values', array_values($changes))) : array());
    $path = (string) (parse_url($full, PHP_URL_PATH) ?: '/');
    $mine = null;

    foreach ($lines as $index => $line) {
        $id = (int) $line['id'];

        if (!in_array($id, $answers, true)) {
            continue;
        }

        $reports = array();

        foreach ($work[$id] as $step) {
            if ((string) ($step['report'] ?? '') !== '') {
                $reports[] = $step;
            }
        }

        $asks = (array) ($leaves[$id]['asks'] ?? array());
        $cards = ws_talk_changes_cards($viewer, (array) ($changes[$id] ?? array()), $icons);
        $cards = ws_change_cards_open_records($cards, $written);
        $cards = ws_talk_cards_refused(ws_talk_cards_asks($cards, $asks, (array) ($leaves[$id]['held'] ?? array())), $leaves[$id]['refused'] ?? array());

        $cards = array_merge($cards, (array) ($design_cards[$id] ?? array()));
        // The posts it drafted, as decided cards with Open where the reader
        // may open them (ai_posts.php).
        $cards = array_merge($cards, function_exists('ws_ai_posts_cards') ? ws_ai_posts_cards($files[$id], $viewer) : array());
        // The tasks it proposed (propose_task), opened or set aside as in a
        // channel.
        $cards = array_merge($cards, array_map('ws_talk_task_card', (array) ($tasks[$id] ?? array())));

        $lines[$index]['steps'] = ws_talk_work_rows($work[$id]);
        $lines[$index]['cards'] = $cards;
        $lines[$index]['bulk'] = ws_talk_bulk($cards);
        $lines[$index]['leave'] = $leaves[$id]['leave'] ?? null;
        $lines[$index]['go_on'] = (int) ($leaves[$id]['go_on'] ?? 0);
        // Why the job stopped, and whether it goes on by itself: an open
        // talk that has just read the answer sends the line.
        $next = ws_talk_job_next((array) ($leaves[$id] ?? array()), $cards);
        $lines[$index]['stopped'] = ws_talk_job_stopped($next);
        $lines[$index]['on'] = ($next === 'on') ? $lines[$index]['go_on'] : 0;
        $named = array();

        if (($path !== '/') && (strpos($bodies[$id] ?? '', $path) !== false)) {
            if ($mine === null) {
                $of = ws_talk_screens_of($viewer);
                $mine = $of['sections'] + $of['panel'];
            }

            $named = ws_talk_screen_link_buttons($bodies[$id], $mine, $full, $base);
        }

        $lines[$index]['links'] = ws_talk_link_buttons($reports, $tokens[$id], $refs, $screens, $base, $named);
        $lines[$index]['pictures'] = (array) ($pictures[$requests[$id] ?? 0] ?? array());
        $lines[$index]['videos'] = (array) ($results[$id]['videos'] ?? array());
        $lines[$index]['documents'] = (array) ($results[$id]['documents'] ?? array());
        // Those of earlier answers it changed, for the lines that hold them.
        $lines[$index]['redrawn'] = array_values(array_filter((array) ($drawn[$id] ?? array()), function ($card) {
            return $card['redrawn'];
        }));
        $lines[$index]['designs'] = array_values(array_filter((array) ($drawn[$id] ?? array()), function ($card) {
            return !$card['redrawn'];
        }));
        $lines[$index]['drawing'] = isset($drawing[$requests[$id] ?? 0]);
        $lines[$index]['pages'] = (array) ($live[$id] ?? array());
        $lines[$index]['voices'] = (array) ($voices[$id] ?? array());
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_feedback.php');

        // The message to Kodpen it drafted (ai_feedback.php).
        $lines[$index]['feedback'] = function_exists('ws_ai_feedback_card_of') ? ws_ai_feedback_card_of($requests[$id] ?? 0, $files[$id]) : null;
        // A permission its application lacked (assistant_permission_card.php).
        $lines[$index]['permission'] = function_exists('ws_ai_permission_card_of') ? ws_ai_permission_card_of($requests[$id] ?? 0, $files[$id], $viewer) : null;
        // The operations it carries to the open canvas (assistant_talk_canvas.php).
        $lines[$index]['canvas'] = function_exists('ws_talk_canvas_line_ops') ? ws_talk_canvas_line_ops($files[$id]) : array();
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen_fill.php');

        // The values it wrote into the open form (ai_screen_fill.php).
        $lines[$index]['fill'] = function_exists('ws_ai_fill_line') ? ws_ai_fill_line($requests[$id] ?? 0, $files[$id]) : null;
        // The line its request answers: a canvas runs the operations only
        // under an answer to a line it sent itself, never under one another
        // open canvas of the same talk sent.
        $lines[$index]['asked'] = (int) ($rows_of[$id]['message_id'] ?? 0);
    }

    return $lines;
}

/**
 * The work list of the request of a talk that runs now: the person's
 * newest open one.
 *
 * @param int[] $open ws_talk_open_requests()
 * @return array[] ws_talk_work_rows()
 */
function ws_talk_work_running($open)
{
    $open = array_values((array) $open);

    return $open ? ws_talk_work_rows(ws_talk_work_read((int) $open[count($open) - 1])) : array();
}

/**
 * What the assistant said of a flow it drafted, for the strip over the
 * canvas (pure).
 *
 * @param array $row ws_ai_changes: record_type, snapshot
 * @return string[]
 */
function ws_talk_flow_notes($row)
{
    $draft = ((string) ($row['record_type'] ?? '') === 'flow') ? json_decode((string) ($row['snapshot'] ?? ''), true) : null;

    return array_values(array_filter(array_map(function ($note) {
        return is_scalar($note) ? trim((string) $note) : '';
    }, is_array($draft) ? (array) ($draft['notes'] ?? array()) : array()), 'strlen'));
}

/**
 * Apply, Dismiss, Undo or Open as a flow on a card of the person's own
 * talk: the change must have been proposed in that talk; then the Workspace
 * card's own action decides it, with the person as the decider and their
 * rights (ws_change_apply(), ws_change_dismiss(), ws_agent_change_undo(),
 * ws_flow_draft_open() for a flow draft).
 *
 * @param array  $viewer    ws_viewer()
 * @param array  $talk      the talk
 * @param int    $change_id
 * @param string $decision  apply | dismiss | undo | open | step (the next
 *                          slice of a bulk change the person applied) |
 *                          take_out:<row> (a product's row leaves a card
 *                          of pictures, a row a card of work) |
 *                          apply_row:<row> (one row of a card of work) |
 *                          apply:<key>,<key> (applied with what the person
 *                          set on the card, change_choices.php; what they
 *                          typed as <key>=<text>, URL-encoded)
 * @return array ok, error, card (ws_talk_change_card() as it stands after),
 *               cards (all of the answer's, where another change names this
 *               new record: change_new.php);
 *               after open also flow_url, flow_id, notes (what the
 *               assistant says of the flow) and left (what the flow did not
 *               keep of a drafted scheduled action)
 */
function ws_talk_decide($viewer, $talk, $change_id, $decision)
{
    $actions = ws_talk_decide_actions();
    $given = array();

    if (preg_match('/^(take_out|apply_row):([0-9]{1,10})$/', (string) $decision, $match)) {
        $decision = $match[1];
        $given = array('field' => $decision, 'value' => $match[2]);
    } elseif (preg_match('/^apply:([a-z_]{1,40}(?:=[^,]{0,3000})?(?:,[a-z_]{1,40}(?:=[^,]{0,3000})?){0,9})$/D', (string) $decision, $match)) {
        $decision = 'apply';
        $given = array('choices' => array_map('rawurldecode', explode(',', $match[1])));
    } elseif (preg_match('/^for_good(?::([a-z_]{1,40}(?:,[a-z_]{1,40}){0,9}))?$/D', (string) $decision, $match)) {
        $decision = 'for_good';
        $given = array('for_good' => 1) + (isset($match[1]) ? array('choices' => explode(',', $match[1])) : array());
    }

    $row = ((int) $change_id > 0) ? db_item("SELECT id, channel_id, message_id, record_type, snapshot FROM ws_ai_changes WHERE id = '" . (int) $change_id . "'") : null;

    if (!isset($actions[$decision]) || !is_array($row) || ((int) $row['channel_id'] !== (int) $talk['id'])) {
        return array('ok' => false, 'error' => lang('That proposal could not be found.'), 'card' => null);
    }

    $done = ws_handle_action($actions[$decision], array('change_id' => (int) $row['id']) + $given);
    $refused = (($done['status'] ?? '') !== 'success');

    if ($refused && !ws_talk_decision_over($decision, (string) db_value("SELECT status FROM ws_ai_changes WHERE id = '" . (int) $row['id'] . "'"))) {
        return array('ok' => false, 'error' => (string) ($done['message'] ?? lang('An error occurred.')), 'card' => null);
    }

    $card = null;
    $linked = ws_change_new_named('change:' . (int) $row['id'], (int) $row['message_id']);
    $cards = ws_talk_answer_cards($viewer, (int) $row['message_id']);

    foreach ($cards as $one) {
        if ((int) $one['id'] === (int) $row['id']) {
            $card = in_array($decision, array('apply', 'for_good'), true) ? ws_talk_card_said($one, (array) ($done['data'] ?? array())) : $one;
        }
    }

    // The cards that would have done the same are closed with it.
    $others = ws_talk_twin_lines($viewer, $talk, (int) $row['message_id']);
    $out = array('ok' => true, 'error' => '', 'card' => $card, 'bulk' => ws_talk_bulk($cards), 'others' => $others['lines'])
        + (($linked || $others['here']) ? array('cards' => ws_talk_answer_all_cards($viewer, (int) $row['message_id'])) : array());

    if (($decision === 'open') && !$refused) {
        $out['flow_id'] = (int) ($done['data']['flow_id'] ?? 0);
        $out['flow_url'] = ws_talk_flow_url((int) ($done['data']['flow_id'] ?? 0));
        $out['notes'] = ws_talk_flow_notes($row);
        $out['left'] = array_values(array_map('strval', (array) ($done['data']['left'] ?? array())));
    }

    return $out;
}

/**
 * Whether a refused press met a card that is over: decided at another door,
 * by a press whose answer was lost, or closed by this one because its record
 * changed. The card as it stands says so; one that still takes the decision
 * keeps the refusal beside its buttons. Pure.
 *
 * @param string $decision a key of ws_talk_decide_actions()
 * @param string $status   the proposal's, read after the press
 * @return bool
 */
function ws_talk_decision_over($decision, $status)
{
    return ($status !== '') && ($decision !== 'step') && ($status !== (($decision === 'undo') ? 'applied' : 'pending'));
}

/**
 * The answers of a talk whose cards a decision changed beside its own: those
 * another card's end closed (change_twins.php), as they stand now.
 *
 * @param array $viewer     ws_viewer()
 * @param array $talk
 * @param int   $message_id the answer decided on
 * @return array here (its own cards changed too), lines (id, cards, bulk)
 */
function ws_talk_twin_lines($viewer, $talk, $message_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_twins.php');
    $out = array('here' => false, 'lines' => array());

    foreach (array_slice(ws_change_twins_touched(), 0, 20) as $id) {
        if ($id === (int) $message_id) {
            $out['here'] = true;
        } elseif ((int) db_value("SELECT channel_id FROM ws_messages WHERE id = '" . (int) $id . "' AND deleted_at = 0") === (int) $talk['id']) {
            $cards = ws_talk_answer_all_cards($viewer, $id);
            $out['lines'][] = array('id' => $id, 'cards' => $cards, 'bulk' => ws_talk_bulk($cards));
        }
    }

    return $out;
}

/**
 * An applied card with what its write had to say beside the change, for the
 * person who pressed (ws_change_apply()'s warnings): said, a list of text,
 * the bookings a leave falls on with their label and url. What the card says
 * already (its choices, what was found, the account's ways in) is left out;
 * with nothing left the card stays as it is. Pure.
 *
 * @param array $card   ws_talk_change_card()
 * @param array $answer the data of ws_ai_change_apply: warnings, bookings
 * @return array the card
 */
function ws_talk_card_said($card, $answer)
{
    $there = ws_change_said_there($card);
    $bookings = $answer['bookings'] ?? null;
    $said = array();

    foreach (array_unique(array_map('strval', (array) ($answer['warnings'] ?? array()))) as $line) {
        if (!in_array($line, $there, true)) {
            $said[] = (is_array($bookings) && ($line === (string) $bookings['text']))
                ? array('text' => $line, 'label' => (string) $bookings['label'], 'url' => (string) $bookings['url'])
                : array('text' => $line);
        }
    }

    return $said ? array('said' => $said) + $card : $card;
}

/**
 * The Workspace action each decision of a talk's card runs (pure).
 *
 * @return array decision => ws_handle_action() action
 */
function ws_talk_decide_actions()
{
    return array('apply' => 'ws_ai_change_apply', 'for_good' => 'ws_ai_change_apply', 'dismiss' => 'ws_ai_change_dismiss', 'undo' => 'ws_agent_change_undo', 'open' => 'ws_flow_from_draft', 'step' => 'ws_ai_bulk_step', 'take_out' => 'ws_assist_change_edit', 'apply_row' => 'ws_assist_change_edit');
}

/**
 * One answer's changes as cards, a chain of them as one card.
 *
 * @param array   $viewer  ws_viewer()
 * @param array[] $changes ws_changes_map() entries
 * @param array   $icons   ws_talk_change_icons()
 * @return array[]
 */
function ws_talk_changes_cards($viewer, $changes, $icons)
{
    $card = function ($change) use ($icons) {
        return ws_talk_change_card($change, (string) ($icons[(string) ($change['type'] ?? '')] ?? ''));
    };

    if (!array_filter(array_column($changes, 'chain'))) {
        return array_map($card, array_values($changes));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_cards.php');

    return ws_change_chain_cards($viewer, $changes, $card);
}

/**
 * The cards of one answer as they stand now, oldest first.
 *
 * @param array $viewer     ws_viewer()
 * @param int   $message_id the answer
 * @return array[] ws_talk_change_card()
 */
function ws_talk_answer_cards($viewer, $message_id)
{
    $changes = (array) (ws_bulk_pictures_entries(ws_changes_map($viewer, array((int) $message_id)))[(int) $message_id] ?? array());
    $icons = $changes ? ws_talk_change_icons($viewer) : array();
    $cards = ws_talk_changes_cards($viewer, $changes, $icons);

    if (!$cards) {
        return $cards;
    }

    // The leave's line on a card still asked, and why one was refused under
    // the leave, as ws_talk_extras() draws them: the screen redraws the
    // cards a decision sends back.
    $entry = ws_talk_answer_leave($viewer, (int) $message_id);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open_records.php');
    $cards = ws_change_cards_open_records($cards, ws_change_open_records_of($changes));

    return ws_talk_cards_refused(ws_talk_cards_asks($cards, (array) ($entry['asks'] ?? array()), (array) ($entry['held'] ?? array())), (array) ($entry['refused'] ?? array()));
}

/**
 * Every card of one answer as it stands now, as ws_talk_extras() draws
 * them: its changes, design proposals, drafted posts and proposed tasks.
 *
 * @param array $viewer     ws_viewer()
 * @param int   $message_id the answer
 * @return array[]
 */
function ws_talk_answer_all_cards($viewer, $message_id)
{
    return array_merge(ws_talk_answer_cards($viewer, (int) $message_id), ws_talk_answer_design_cards($viewer, (int) $message_id), ws_talk_answer_post_cards((int) $message_id), ws_talk_answer_task_cards($viewer, (int) $message_id));
}

/**
 * Why a change was not applied under the job's leave, on its card while it
 * still waits; a decided card keeps its own line. Pure.
 *
 * @param array[] $cards   ws_talk_change_card()
 * @param array   $refused change id => sentence (the request's work file)
 * @return array[]
 */
function ws_talk_cards_refused($cards, $refused)
{
    // Where a record in the Recycle Bin is, the card says as it is now.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_binned.php');
    $refused = array_diff(array_filter((array) $refused, 'is_string'), array_column(ws_change_bin_tables(), 'says'));

    foreach ((array) $cards as $index => $card) {
        $id = $card['id'] ?? null;

        if (is_int($id) && isset($refused[$id]) && ((string) ($card['status'] ?? '') === 'pending')) {
            $cards[$index]['trouble'] = $refused[$id];
        }
    }

    return $cards;
}

/**
 * The leave line of each change card: "This cannot be undone, so it is
 * asked." on a card still waiting that the leave left to the person, "This
 * is asked of you each time." where it has a way back, why on one held as
 * the person's own was opened in the conversation, empty on every other
 * change card. A design proposal's card (a string id) is
 * left as it is. The talk's first draw and every answer a decision sends
 * back go through here. Pure but for lang().
 *
 * @param array[] $cards ws_talk_change_card()
 * @param int[]   $asks  change ids the leave left to the person
 *                       (ws_talk_leave_lines() asks)
 * @param int[]   $held  change ids held back (its held)
 * @return array[] the cards, each change card with asks
 */
function ws_talk_cards_asks($cards, $asks, $held = array())
{
    $asks = array_map('intval', (array) $asks);

    foreach ((array) $cards as $index => $card) {
        if (!is_int($card['id'] ?? null)) {
            continue;
        }

        $cards[$index]['asks'] = (in_array($card['id'], $asks, true) && ((string) ($card['status'] ?? '') === 'pending'))
            ? (!empty($card['lasting']) ? lang('This cannot be undone, so it is asked.') : lang('This is asked of you each time.')) : '';

        if (in_array($card['id'], (array) $held, true) && ((string) ($card['status'] ?? '') === 'pending')) {
            $cards[$index]['asks'] = lang('Your own plans or memory were opened in this conversation, so what others read is asked.');
        }
    }

    return $cards;
}

/**
 * One answer's part of its job's leave (ws_talk_leave_lines()): the change
 * ids it leaves to the person (asks), the ones refused under it (refused);
 * empty without a request.
 *
 * @param array $viewer     ws_viewer()
 * @param int   $message_id the answer
 * @return array
 */
function ws_talk_answer_leave($viewer, $message_id)
{
    if (((int) $message_id <= 0) || !function_exists('ws_talk_leave_lines')) {
        return array();
    }

    $request = db_item("SELECT id, message_id, reply_message_id, channel_id, requested_by, status, page_id, note_id FROM ws_ai_requests WHERE reply_message_id = '" . (int) $message_id . "' ORDER BY id DESC LIMIT 1");

    if (!is_array($request)) {
        return array();
    }

    $leaves = ws_talk_leave_lines($viewer, array((int) $message_id => $request), array((int) $message_id => 0));

    return (array) ($leaves[(int) $message_id] ?? array());
}

/**
 * The design proposals' cards of one answer (designer_ai_reach.php), as
 * ws_talk_extras() puts them after its changes.
 *
 * @param array $viewer
 * @param int   $message_id the answer
 * @return array[]
 */
function ws_talk_answer_design_cards($viewer, $message_id)
{
    if (((int) $message_id <= 0) || !function_exists('ws_design_ai') || !ws_design_ai()) {
        return array();
    }

    $request = db_item("SELECT id, page_id, note_id FROM ws_ai_requests WHERE reply_message_id = '" . (int) $message_id . "' ORDER BY id DESC LIMIT 1");

    $design = is_array($request) && ((int) $request['page_id'] > 0) && ((int) $request['note_id'] === 0);

    return (array) (pg_design_ai_answer_cards(array((int) $message_id), $design ? array((int) $message_id => (int) $request['id']) : array(), $viewer)[(int) $message_id] ?? array());
}

/**
 * The drafted posts' cards of one answer (ai_posts.php), as ws_talk_extras()
 * puts them after its design proposals; none without a request.
 *
 * @param int $message_id the answer
 * @return array[]
 */
function ws_talk_answer_post_cards($message_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');

    if (((int) $message_id <= 0) || !function_exists('ws_ai_posts_cards')) {
        return array();
    }

    $request = (int) db_value("SELECT id FROM ws_ai_requests WHERE reply_message_id = '" . (int) $message_id . "' ORDER BY id DESC LIMIT 1");

    return ($request > 0) ? ws_ai_posts_cards(ws_talk_work_file($request)) : array();
}

/**
 * The foot row under an answer's last card, "Apply all (9)" and "Dismiss
 * all": drawn while two or more of its cards still wait with a button. A
 * card decided in the Workspace has none, so it is neither counted nor
 * touched; nor is a design proposal's card (its id a string,
 * pg_design_ai_talk_card_id()), nor a card applied by itself (alone: a
 * site settings change), each decided on its own card. Pure.
 *
 * @param array[] $cards ws_talk_change_card() of one answer
 * @return array|null apply (cards Apply all applies), dismiss (cards Dismiss
 *                    all dismisses), gone (of those applied, the deletions
 *                    for good; only where there is one); null for no row
 */
function ws_talk_bulk($cards)
{
    $waiting = 0;
    $apply = 0;
    $dismiss = 0;
    $gone = 0;

    foreach ((array) $cards as $card) {
        if (!ws_talk_bulk_takes($card) || (empty($card['can_apply']) && empty($card['can_dismiss']))) {
            continue;
        }

        $waiting++;
        $apply += empty($card['can_apply']) ? 0 : 1;
        $dismiss += empty($card['can_dismiss']) ? 0 : 1;
        $gone += (empty($card['can_apply']) || empty($card['gone'])) ? 0 : 1;
    }

    return ($waiting >= 2) ? array('apply' => $apply, 'dismiss' => $dismiss) + (($gone > 0) ? array('gone' => $gone) : array()) : null;
}

/**
 * Whether "Apply all" and "Dismiss all" count and decide a card: one of
 * the answer's own changes (an int id), still waiting, and not one applied
 * by itself. ws_talk_bulk() counts and ws_talk_decide_all() decides the
 * same set through it, so the figure on the button is what is applied.
 * Pure.
 *
 * @param array $card ws_talk_change_card()
 * @return bool
 */
function ws_talk_bulk_takes($card)
{
    return is_int($card['id'] ?? null) && ((string) ($card['status'] ?? '') === 'pending') && empty($card['alone']);
}

/**
 * The one sentence under an answer's cards after "Apply all" or "Dismiss
 * all": "9 applied.", "7 applied, 2 could not be applied." or, with none
 * applied, "2 could not be applied."; "Nothing was waiting to be applied."
 * when no card was left to take, never "0 applied.". Pure but for lang().
 *
 * @param string   $decision apply | dismiss
 * @param int      $done     changes decided
 * @param int      $failed   changes that could not be
 * @param int|null $taken    cards the press took; null counts done and failed
 * @return string
 */
function ws_talk_bulk_sentence($decision, $done, $failed, $taken = null)
{
    $done = max(0, (int) $done);
    $failed = max(0, (int) $failed);
    $taken = ($taken === null) ? ($done + $failed) : max(0, (int) $taken);

    if ($decision === 'dismiss') {
        if ($taken === 0) {
            return lang('Nothing was waiting to be dismissed.');
        }

        if ($done === 0) {
            return lang(array('string' => '{var:1} could not be dismissed.', 'vars' => $failed));
        }

        return ($failed > 0)
            ? lang(array('string' => '{var:1} dismissed, {var:2} could not be dismissed.', 'vars' => array($done, $failed)))
            : lang(array('string' => '{var:1} dismissed.', 'vars' => $done));
    }

    if ($taken === 0) {
        return lang('Nothing was waiting to be applied.');
    }

    if ($done === 0) {
        return lang(array('string' => '{var:1} could not be applied.', 'vars' => $failed));
    }

    return ($failed > 0)
        ? lang(array('string' => '{var:1} applied, {var:2} could not be applied.', 'vars' => array($done, $failed)))
        : lang(array('string' => '{var:1} applied.', 'vars' => $done));
}

/**
 * What "Apply all" or "Dismiss all" did to each change it took, read from
 * the change's card as it stands after the press, not from the action's
 * answer alone: a change counts as applied only when its card says
 * applied (dismissed for Dismiss all). One the action answered success for
 * but which still waits was not written, and its card says so. A card
 * decided otherwise (failed, stale) keeps its own line, so it gets no
 * second sentence. Pure but for lang().
 *
 * @param string  $decision apply | dismiss
 * @param array   $answers  change id => ws_handle_action() answer
 * @param array[] $cards    the answer's cards after the press
 * @return array done, failed, troubles (change id => sentence for a card
 *               still waiting)
 */
function ws_talk_bulk_outcome($decision, $answers, $cards)
{
    $want = ($decision === 'dismiss') ? 'dismissed' : 'applied';
    $after = array();

    foreach ((array) $cards as $card) {
        if (is_int($card['id'] ?? null)) {
            $after[$card['id']] = (string) ($card['status'] ?? '');
        }
    }

    $out = array('done' => 0, 'failed' => 0, 'troubles' => array());

    foreach ((array) $answers as $id => $answer) {
        $status = $after[(int) $id] ?? '';

        if ($status === $want) {
            $out['done']++;
            continue;
        }

        $out['failed']++;

        if ($status !== 'pending') {
            continue;
        }

        $message = ((($answer['status'] ?? '') !== 'success') && ((string) ($answer['message'] ?? '') !== '')) ? (string) $answer['message'] : '';

        if ($message === '') {
            $message = ($decision === 'dismiss') ? lang('It could not be dismissed.') : lang('It could not be applied.');
        }

        $out['troubles'][(int) $id] = $message;
    }

    return $out;
}

/**
 * "Apply all" or "Dismiss all" under one answer of the person's own talk:
 * the answer must be a line of that talk; then each of its cards still
 * waiting goes the road a single card's does, the Workspace card's own
 * action with the person's rights (ws_ai_change_apply(),
 * ws_ai_change_dismiss()). A change that fails does not stop the rest; its
 * card keeps the failure's sentence.
 *
 * @param array  $viewer     ws_viewer()
 * @param array  $talk       the talk
 * @param int    $message_id the answer
 * @param string $decision   apply | dismiss
 * @return array ok, error, cards (as they stand after), bulk, sentence
 */
function ws_talk_decide_all($viewer, $talk, $message_id, $decision)
{
    $actions = array('apply' => 'ws_ai_change_apply', 'dismiss' => 'ws_ai_change_dismiss');
    $channel = ((int) $message_id > 0) ? (int) db_value("SELECT channel_id FROM ws_messages WHERE id = '" . (int) $message_id . "'") : 0;

    if (!isset($actions[$decision]) || ($channel <= 0) || ($channel !== (int) $talk['id'])) {
        return array('ok' => false, 'error' => lang('That proposal could not be found.'), 'cards' => array(), 'bulk' => null, 'sentence' => '');
    }

    $key = ($decision === 'apply') ? 'can_apply' : 'can_dismiss';
    $answers = array();

    foreach (ws_talk_answer_cards($viewer, (int) $message_id) as $card) {
        if (!ws_talk_bulk_takes($card) || empty($card[$key])) {
            continue;
        }

        // Closed meanwhile by one applied just before (change_twins.php): no
        // card was left to take, and none failed.
        if ($answers && ((string) db_value("SELECT status FROM ws_ai_changes WHERE id = '" . (int) $card['id'] . "'") !== 'pending')) {
            continue;
        }

        $answers[(int) $card['id']] = ws_handle_action($actions[$decision], array('change_id' => (int) $card['id']));
    }

    // The answer's design proposals, drafted posts and proposed tasks stand
    // beside its changes, as ws_talk_extras() draws them: the screen takes
    // these cards for the answer's whole list.
    $cards = ws_talk_answer_all_cards($viewer, (int) $message_id);

    // Counted from the changes as they stand now: a success the change
    // does not show was not written.
    $outcome = ws_talk_bulk_outcome($decision, $answers, $cards);

    // A failure the change does not keep (one still waiting) is told on
    // its card, also after the talk is opened again.
    if ($outcome['troubles']) {
        ws_talk_refused_keep((int) db_value("SELECT id FROM ws_ai_requests WHERE reply_message_id = '" . (int) $message_id . "' ORDER BY id DESC LIMIT 1"), $outcome['troubles']);
    }

    foreach ($cards as $index => $card) {
        if (is_int($card['id'] ?? null) && isset($outcome['troubles'][$card['id']])) {
            $cards[$index]['trouble'] = $outcome['troubles'][$card['id']];
        }

        if (($decision === 'apply') && is_int($card['id'] ?? null) && isset($answers[$card['id']])) {
            $cards[$index] = ws_talk_card_said($cards[$index], (array) ($answers[$card['id']]['data'] ?? array()));
        }
    }

    return array('ok' => true, 'error' => '', 'cards' => $cards, 'bulk' => ws_talk_bulk($cards), 'others' => ws_talk_twin_lines($viewer, $talk, (int) $message_id)['lines'], 'sentence' => ws_talk_bulk_sentence($decision, $outcome['done'], $outcome['failed'], count($answers)));
}

/**
 * A task an answer proposed (a ws_ai_drafts row, propose_task), as the
 * talk's card draws it, in the shape of a change's card
 * (ws_talk_change_card()): its title, people, due day, priority and words;
 * while it waits, "Open the task" and Dismiss for who may decide it.
 * Opened: "Opened as T-12 by Zehra" with the task's link; set aside: "Set
 * aside by Zehra". Its id is a string, so "Apply all" never takes it.
 * Pure but for lang().
 *
 * @param array $draft ws_claude_drafts_map() entry
 * @return array
 */
function ws_talk_task_card($draft)
{
    $status = (string) ($draft['status'] ?? 'pending');
    $task_id = (int) ($draft['task_id'] ?? 0);
    $by = (string) ($draft['decided_by'] ?? '');
    $rows = array();
    $values = array(
        lang('People')   => implode(', ', array_map('strval', (array) ($draft['people'] ?? array()))),
        lang('Due date') => (string) ($draft['due'] ?? ''),
        lang('Priority') => ((string) ($draft['priority'] ?? 'normal') !== 'normal') ? (string) ($draft['priority_label'] ?? '') : '',
        ''               => (string) ($draft['description'] ?? ''),
    );

    foreach ($values as $label => $value) {
        if ($value !== '') {
            $rows[] = array('label' => (string) $label, 'from' => '', 'to' => $value, 'html' => '');
        }
    }

    // Accepted with no task yet: the request opening it is still running.
    $card_status = ($status === 'accepted') ? (($task_id > 0) ? 'applied' : 'applying') : (($status === 'dismissed') ? 'dismissed' : 'pending');
    $line = '';

    if ($card_status === 'applied') {
        $line = lang(array('string' => 'Opened as {var:1} by {var:2}', 'vars' => array((string) ($draft['task_number'] ?? ''), $by)));
    } elseif ($card_status === 'applying') {
        $line = lang('Being applied…');
    } elseif ($card_status === 'dismissed') {
        // By nobody: a later answer corrected it, or another card did it.
        $line = ($by !== '') ? ws_talk_decided_line('Dismissed', $by, '') : (((string) ($draft['closed'] ?? '') !== '') ? (string) $draft['closed'] : lang('Replaced'));
    }

    $can = ($card_status === 'pending') && !empty($draft['can_decide']);

    return array(
        'id'          => WS_TALK_TASK_CARD . (int) ($draft['id'] ?? 0),
        'ask'         => 'task',
        'does'        => lang('Opens a task with what stands below.'),
        'icon'        => 'bi-check2-square',
        'kind'        => lang('Task'),
        'action'      => '',
        'name'        => (string) ($draft['title'] ?? ''),
        'record_html' => '',
        'rows'        => array_slice($rows, 0, WS_TALK_CARD_ROWS),
        'more'        => 0,
        'hidden'      => false,
        'warning'     => '',
        'note'        => '',
        'alone'       => true,
        'confirm'     => '',
        'step'        => false,
        'status'      => $card_status,
        'line'        => $line,
        'can_apply'   => false,
        'can_dismiss' => $can,
        'can_undo'    => false,
        'can_open'    => $can,
        'open_flow'   => $can ? lang('Open the task') : '',
        // The task it was opened as, linked from its decided line.
        'flow_url'    => (($card_status === 'applied') && ($task_id > 0)) ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace_tasks.php?task=' . $task_id : '',
        'flow_link'   => (($card_status === 'applied') && ($task_id > 0)) ? lang('Open the task') : '',
        'no_right'    => '',
        'blocked'     => '',
        'elsewhere'   => '',
        'compare'     => array(),
    );
}

/**
 * The proposal a task card's id names (pure).
 *
 * @param mixed $card_id "task:5"
 * @return int ws_ai_drafts id, 0 for none
 */
function ws_talk_task_of($card_id)
{
    if (!is_string($card_id) || !preg_match('/^' . preg_quote(WS_TALK_TASK_CARD, '/') . '([1-9][0-9]*)$/', $card_id, $match)) {
        return 0;
    }

    return (int) $match[1];
}

/**
 * The channel's action each decision of a task card runs (pure).
 *
 * @return array decision => ws_handle_action() action
 */
function ws_talk_task_actions()
{
    return array('open' => 'ws_ai_draft_accept', 'dismiss' => 'ws_ai_draft_dismiss');
}

/**
 * The task cards of one answer, as ws_talk_extras() draws them.
 *
 * @param array $viewer     ws_viewer()
 * @param int   $message_id the answer
 * @return array[] ws_talk_task_card()
 */
function ws_talk_answer_task_cards($viewer, $message_id)
{
    $map = function_exists('ws_claude_drafts_map') ? ws_claude_drafts_map($viewer, array((int) $message_id)) : array();

    return array_map('ws_talk_task_card', (array) ($map[(int) $message_id] ?? array()));
}

/**
 * "Open the task" or Dismiss on a task card of the person's own talk: the
 * proposal must have been made in that talk; then the channel's own action
 * decides it (ws_claude_draft_accept(), ws_claude_draft_dismiss()) with
 * the person's rights.
 *
 * @param array  $viewer   ws_viewer()
 * @param array  $talk     the talk
 * @param int    $draft_id ws_ai_drafts id
 * @param string $decision open | dismiss
 * @return array ok, error, card (ws_talk_task_card() as it stands after);
 *               cards and bulk where a change of the answer names the task
 */
function ws_talk_task_decide($viewer, $talk, $draft_id, $decision)
{
    $actions = ws_talk_task_actions();
    $row = ((int) $draft_id > 0) ? db_item("SELECT id, channel_id, message_id FROM ws_ai_drafts WHERE id = '" . (int) $draft_id . "'") : null;

    if (!isset($actions[$decision]) || !is_array($row) || ((int) $row['channel_id'] !== (int) $talk['id'])) {
        return array('ok' => false, 'error' => lang('That proposal could not be found.'), 'card' => null);
    }

    $done = ws_handle_action($actions[$decision], array('draft_id' => (int) $row['id']));

    if ((($done['status'] ?? '') !== 'success') && !ws_talk_decision_over($decision, (string) db_value("SELECT status FROM ws_ai_drafts WHERE id = '" . (int) $row['id'] . "'"))) {
        return array('ok' => false, 'error' => (string) ($done['message'] ?? lang('An error occurred.')), 'card' => null);
    }

    $card = null;

    foreach (ws_talk_answer_task_cards($viewer, (int) $row['message_id']) as $one) {
        if ($one['id'] === WS_TALK_TASK_CARD . (int) $row['id']) {
            $card = $one;
        }
    }

    $others = ws_talk_twin_lines($viewer, $talk, (int) $row['message_id']);
    $out = array('ok' => true, 'error' => '', 'card' => $card, 'others' => $others['lines']);

    if ($others['here'] || ws_change_new_named('draft:' . (int) $row['id'], (int) $row['message_id'])) {
        $out['cards'] = ws_talk_answer_all_cards($viewer, (int) $row['message_id']);
        $out['bulk'] = ws_talk_bulk($out['cards']);
    }

    return $out;
}
