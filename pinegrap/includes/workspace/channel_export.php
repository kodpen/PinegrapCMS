<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a channel's conversation leaving as a file: a Markdown file, or
 * a page the browser prints or saves as PDF (workspace_channel_export.php).
 *
 * The export holds what the reader sees on the screen, oldest first: who
 * wrote, when, the text with names in place of tags, a discussion's messages
 * under the message it is about (when the reader is in it), a poll or an
 * approval request as one line with its outcome, a task posted to the
 * channel as one line with its number, title and status, a file as its name
 * and link, and what an assistant's answer made
 * (assistant_channel_cards.php). Deleted messages and the ones the reader
 * hid stay out (ws_message_payloads()). It opens with the channel's name, the range, who
 * exported and when, then the channel's decisions, and ends with its files.
 * Of a channel whose conversation was cleared it holds the current
 * conversation only, in all three parts, and the range says so.
 *
 * The reading (ws_channel_export_collect()) touches the database; the
 * Markdown is built by pure functions over what it read, so the tests reach
 * them.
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
 * The most messages one export holds; a longer range is refused.
 */
define('WS_CHANNEL_EXPORT_MAX', 5000);

/**
 * The messages read from the database at a time.
 */
define('WS_CHANNEL_EXPORT_PAGE', 200);

/**
 * The range asked for, from the drawer's two dates (Y-m-d, either empty).
 * Pure but for the site's time zone.
 *
 * @param string $from
 * @param string $to
 * @return array from, to (timestamps, 0 for open), from_date, to_date (the
 *               dates kept, '' for open), ok, error
 */
function ws_channel_export_range($from, $to)
{
    $out = array('from' => 0, 'to' => 0, 'from_date' => '', 'to_date' => '', 'ok' => true, 'error' => '');

    foreach (array('from' => $from, 'to' => $to) as $key => $value) {
        $value = trim((string) $value);

        if ($value === '') {
            continue;
        }

        $date = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) ? DateTime::createFromFormat('!Y-m-d', $value) : false;

        if (!$date || ($date->format('Y-m-d') !== $value)) {
            return array_merge($out, array('ok' => false, 'error' => lang('Enter the dates as day, month and year.')));
        }

        // The last day of the range counts to its end, read on the clock: a
        // day the clocks change on is 23 or 25 hours long.
        $out[$key] = ($key === 'to') ? (int) $date->setTime(23, 59, 59)->format('U') : (int) $date->format('U');
        $out[$key . '_date'] = $value;
    }

    if (($out['from'] > 0) && ($out['to'] > 0) && ($out['from'] > $out['to'])) {
        return array_merge($out, array('ok' => false, 'error' => lang('The first date comes after the last one.')));
    }

    return $out;
}

/**
 * The range as the export's head names it. Where the channel has earlier
 * versions of its conversation, it says that they are left out.
 *
 * @param array $range ws_channel_export_range(), marked with earlier by
 *                     ws_channel_export_collect()
 * @return string
 */
function ws_channel_export_range_label($range)
{
    if (!empty($range['earlier'])) {
        return (($range['from_date'] === '') && ($range['to_date'] === ''))
            ? lang('The current conversation; earlier versions are left out')
            : lang(array('string' => '{var:1} (the current conversation; earlier versions are left out)', 'vars' => ws_channel_export_range_label(array('earlier' => false) + $range)));
    }

    $show = function ($date) {
        return ($date === '') ? '' : date('d.m.Y', (int) strtotime($date));
    };

    if (($range['from_date'] === '') && ($range['to_date'] === '')) {
        return lang('All messages');
    }

    if ($range['to_date'] === '') {
        return lang(array('string' => 'Messages from {var:1} on', 'vars' => $show($range['from_date'])));
    }

    if ($range['from_date'] === '') {
        return lang(array('string' => 'Messages up to {var:1}', 'vars' => $show($range['to_date'])));
    }

    return $show($range['from_date']) . ' – ' . $show($range['to_date']);
}

/**
 * Of these messages, the ones the export holds: deleted ones and the ones
 * outside the range stay out.
 *
 * @param array[] $messages payloads (ws_message_payload()), each may carry body
 * @param int     $from     0 for open
 * @param int     $to       0 for open
 * @return array[]
 */
function ws_channel_export_keep($messages, $from, $to)
{
    return array_values(array_filter((array) $messages, function ($message) use ($from, $to) {
        $time = (int) ($message['timestamp'] ?? 0);

        return empty($message['deleted'])
            && (((int) $from === 0) || ($time >= (int) $from))
            && (((int) $to === 0) || ($time <= (int) $to));
    }));
}

/**
 * A link that starts at the site's root, made to open from outside it.
 *
 * @param string $url
 * @param string $base scheme and host
 * @return string
 */
function ws_channel_export_url($url, $base)
{
    $url = (string) $url;

    return (($url !== '') && ($url[0] === '/') && ($base !== '')) ? rtrim($base, '/') . $url : $url;
}

/**
 * The name a message's writer is shown under.
 *
 * @param array $message payload
 * @return string
 */
function ws_channel_export_sender($message)
{
    $name = trim((string) ($message['sender']['name'] ?? ''));

    if ($name !== '') {
        return $name;
    }

    return ((string) ($message['sender_kind'] ?? '') === 'system') ? lang('Workspace') : lang('Unknown');
}

/**
 * A poll as one line: its question, each answer with its votes (the words
 * of "Other" beside it), and whether it is
 * closed or taken back. An agent question has no counts: its answer and who
 * gave it, or whom it waits for.
 *
 * @param string $question the question, tags written out already
 * @param array  $poll     the payload's poll (ws_polls_map())
 * @return string
 */
function ws_channel_export_poll_line($question, $poll)
{
    $question = trim((string) $question);
    $withdrawn = !empty($poll['withdrawn']);

    if (!empty($poll['agent_question'])) {
        if ($withdrawn) {
            return lang(array('string' => 'Agent question (taken back): {var:1}', 'vars' => $question));
        }

        if (!empty($poll['closed'])) {
            $who = trim((string) ($poll['answered_by']['name'] ?? ''));

            return lang(array('string' => 'Agent question: {var:1} — {var:2} ({var:3})', 'vars' => array($question, trim((string) preg_replace('/\s+/u', ' ', (string) ($poll['answer'] ?? ''))), $who)));
        }

        $asked = array();

        foreach ((array) ($poll['asked'] ?? array()) as $person) {
            $asked[] = trim((string) ($person['name'] ?? ''));
        }

        return lang(array('string' => 'Agent question: {var:1} (waiting for {var:2})', 'vars' => array($question, implode(', ', array_filter($asked)))));
    }

    require_once(dirname(__FILE__) . '/poll_agent_votes.php');
    $answers = array();

    foreach ((array) ($poll['options'] ?? array()) as $option) {
        $line = ws_poll_split_text(trim((string) $option['label']) . ' ' . (int) $option['count'], (int) $option['count'], (int) ($option['agents'] ?? 0));
        // An anonymous poll's words come alone, a named one's with the voters.
        $words = array_map(function ($text) {
            return trim((string) preg_replace('/\s+/u', ' ', (string) $text));
        }, array_values((array) ($option['words'] ?? array())));

        foreach ((array) ($option['voters'] ?? array()) as $voter) {
            if (trim((string) ($voter['text'] ?? '')) !== '') {
                $words[] = trim((string) preg_replace('/\s+/u', ' ', (string) $voter['text']));
            }
        }

        $answers[] = (!empty($option['other']) && $words) ? $line . ' (' . implode('; ', $words) . ')' : $line;
    }

    $sentence = $withdrawn ? 'Poll (taken back): {var:1} — {var:2}' : (empty($poll['closed']) ? 'Poll: {var:1} — {var:2}' : 'Poll (closed): {var:1} — {var:2}');

    return lang(array('string' => $sentence, 'vars' => array($question, implode(' · ', $answers))));
}

/**
 * An approval request as one line: its title and outcome.
 *
 * @param array $approval the payload's approval
 * @return string
 */
function ws_channel_export_approval_line($approval)
{
    $sentences = array(
        'approved'  => 'Approved: {var:1}',
        'rejected'  => 'Rejected: {var:1}',
        'expired'   => 'Expired without a decision: {var:1}',
        'withdrawn' => 'Closed without a decision: {var:1}',
    );
    $outcome = (string) ($approval['outcome'] ?? '');
    $title = trim((string) ($approval['title'] ?? ''));

    if (!empty($approval['open']) || !isset($sentences[$outcome])) {
        return lang(array('string' => 'Approval request: {var:1} (waiting)', 'vars' => $title));
    }

    return lang(array('string' => $sentences[$outcome], 'vars' => $title));
}

/**
 * A task's due date as the export writes it: the day, and the time when the
 * task has one; '' for none. A fixed date, not the screen's "Today" or
 * "Tomorrow", as the file is read later.
 *
 * @param array $task ws_tasks row (due_date, due_time)
 * @return string
 */
function ws_channel_export_task_due($task)
{
    $due = (string) ($task['due_date'] ?? '');

    if ((preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) !== 1) || ($due === '0000-00-00')) {
        return '';
    }

    $label = substr($due, 8, 2) . '.' . substr($due, 5, 2) . '.' . substr($due, 0, 4);
    $time = (string) ($task['due_time'] ?? '');

    return ($time !== '') ? $label . ' ' . substr($time, 0, 5) : $label;
}

/**
 * A task posted to the channel as one line: its number, title and status,
 * then its due date, people, the channel's own task fields and labels when
 * it has them. On a board with its own columns the status reads as the
 * column's name with the status after it, as the card's pill names the
 * column. A task the reader may not see is only its number, as its card on
 * the screen.
 *
 * @param array $task number, title, status (its label), column (the
 *                    column's name, '' when it says no more than the
 *                    status: ws_channel_stage_chip()), due ('' for none),
 *                    people (names), fields ("name: value" texts of the
 *                    channel's own task fields), labels (names), hidden
 * @return string
 */
function ws_channel_export_task_line($task)
{
    $number = (string) ($task['number'] ?? '');

    if (!empty($task['hidden'])) {
        return lang(array('string' => 'Task: {var:1}', 'vars' => $number));
    }

    $status = (string) ($task['status'] ?? '');
    $column = trim((string) ($task['column'] ?? ''));

    if ($column !== '') {
        $status = ($status !== '') ? $column . ' (' . $status . ')' : $column;
    }

    $parts = array($number, trim((string) ($task['title'] ?? '')), $status);

    if ((string) ($task['due'] ?? '') !== '') {
        $parts[] = lang(array('string' => 'Due: {var:1}', 'vars' => (string) $task['due']));
    }

    if (!empty($task['people'])) {
        $parts[] = implode(', ', (array) $task['people']);
    }

    foreach ((array) ($task['fields'] ?? array()) as $field) {
        $parts[] = (string) $field;
    }

    if (!empty($task['labels'])) {
        $parts[] = lang(array('string' => 'Labels: {var:1}', 'vars' => implode(', ', (array) $task['labels'])));
    }

    return lang(array('string' => 'Task: {var:1}', 'vars' => implode(' · ', array_filter($parts, 'strlen'))));
}

/**
 * A task's values of its channel's own fields as "name: value" texts, in
 * the fields' order; an empty value is left out.
 *
 * @param array $task   ws_tasks row
 * @param array $people user id => name
 * @return string[]
 */
function ws_channel_export_task_fields($task, $people)
{
    $values = ws_task_field_values($task);
    $out = array();

    foreach (ws_task_fields((int) $task['channel_id']) as $field) {
        $text = array_key_exists((string) (int) $field['id'], $values) ? ws_task_field_value_text($field, $values[(string) (int) $field['id']], $people) : '';

        if ($text !== '') {
            $out[] = (string) $field['name'] . ': ' . $text;
        }
    }

    return $out;
}

/**
 * One message's words as Markdown: the text with its tags written out, or
 * the line of its poll or approval request, its task's line, its file as a
 * link, and what an assistant's answer made: its pictures and videos as
 * links, its documents quoted.
 *
 * @param array  $message payload with body (the stored text)
 * @param array  $refs    ws_refs_resolve() output for the export's tokens
 * @param string $base
 * @return string
 */
function ws_channel_export_text($message, $refs, $base)
{
    $body = rtrim(str_replace("\r\n", "\n", (string) ($message['body'] ?? '')));
    $text = ws_note_export_tokens($body, $refs, $base);

    if (!empty($message['poll'])) {
        $text = ws_channel_export_poll_line($text, $message['poll']);
    } elseif (!empty($message['approval'])) {
        $text = ws_channel_export_approval_line($message['approval']);
    }

    // A task message's text is empty: the task is what was posted.
    if (!empty($message['task'])) {
        $line = ws_channel_export_task_line($message['task']);
        $text = ($text === '') ? $line : $text . "\n\n" . $line;
    }

    if (!empty($message['file']['name'])) {
        $link = '[' . str_replace(array('[', ']'), array('(', ')'), (string) $message['file']['name']) . '](' . str_replace(' ', '%20', ws_channel_export_url($message['file']['url'] ?? '', $base)) . ')';
        $text = ($text === '') ? $link : $text . "\n\n" . $link;
    } elseif (!empty($message['file_gone']['name'])) {
        // Deleted for good: its name without an address.
        $line = str_replace(array('[', ']'), array('(', ')'), (string) $message['file_gone']['name']) . ' — ' . lang('This file was deleted.');
        $text = ($text === '') ? $line : $text . "\n\n" . $line;
    }

    foreach (ws_channel_export_made_files($message, $base) as $file) {
        $line = ($file['url'] === '') ? $file['name'] : '[' . str_replace(array('[', ']'), array('(', ')'), $file['name']) . '](' . str_replace(' ', '%20', $file['url']) . ')';
        $text = ($text === '') ? $line : $text . "\n\n" . $line;
    }

    // Quoted: its headings are its own, not the export's.
    foreach ((array) ($message['made']['documents'] ?? array()) as $document) {
        $words = '**' . str_replace('*', '\\*', (string) $document['title']) . "**\n\n" . ws_note_export_tokens(str_replace("\r\n", "\n", rtrim((string) $document['text'])), $refs, $base);
        $quoted = implode("\n", array_map(function ($line) {
            return rtrim('> ' . $line);
        }, explode("\n", $words)));
        $text = ($text === '') ? $quoted : $text . "\n\n" . $quoted;
    }

    return $text;
}

/**
 * The pictures and videos an assistant's answer made, by name and address;
 * one that was never drawn has no address and says so after its name. Pure.
 *
 * @param array  $message payload, made (ws_ai_made_of())
 * @param string $base
 * @return array[] name, url
 */
function ws_channel_export_made_files($message, $base)
{
    return array_map(function ($card) use ($base) {
        return empty($card['failed'])
            ? array('name' => (string) $card['name'], 'url' => ws_channel_export_url($card['url'], $base))
            : array('name' => $card['name'] . ' · ' . $card['size'], 'url' => '');
    }, array_merge((array) ($message['made']['pictures'] ?? array()), (array) ($message['made']['videos'] ?? array())));
}

/**
 * One message as a block of Markdown: the writer and the time, then its words.
 *
 * @param array  $message
 * @param array  $refs
 * @param string $base
 * @param string $time_format date() format of the time shown
 * @return string
 */
function ws_channel_export_block($message, $refs, $base, $time_format)
{
    $head = '**' . str_replace('*', '\\*', ws_channel_export_sender($message)) . '** · ' . date($time_format, (int) $message['timestamp']);
    $text = ws_channel_export_text($message, $refs, $base);

    return ($text === '') ? $head : $head . "\n" . $text;
}

/**
 * The whole export as one Markdown file.
 *
 * @param array   $head      channel, range (label), by, at (timestamp)
 * @param array[] $messages  payloads with body, oldest first; one may carry
 *                           discussion: title, messages
 * @param array[] $decisions payloads with body
 * @param array[] $files     payloads
 * @param array   $refs
 * @param string  $base
 * @return string
 */
function ws_channel_export_markdown($head, $messages, $decisions, $files, $refs, $base = '')
{
    $lines = array('# ' . (string) $head['channel'], '');
    $lines[] = lang(array('string' => 'Range: {var:1}', 'vars' => (string) $head['range'])) . '  ';
    $lines[] = lang(array('string' => 'Exported by {var:1} on {var:2}', 'vars' => array((string) $head['by'], date('d.m.Y H:i', (int) $head['at']))));

    if (!empty($decisions)) {
        $lines[] = '';
        $lines[] = '## ' . lang('Decisions');
        $lines[] = '';

        foreach ($decisions as $decision) {
            $text = preg_replace('/\s*\n\s*/', ' ', ws_channel_export_text($decision, $refs, $base));
            $lines[] = '- ' . date('d.m.Y', (int) $decision['timestamp']) . ' · ' . ws_channel_export_sender($decision) . ': ' . $text;
        }
    }

    $lines[] = '';
    $lines[] = '## ' . lang('Messages');

    if (empty($messages)) {
        $lines[] = '';
        $lines[] = lang('No messages in this range.');
    }

    $day = '';

    foreach ($messages as $message) {
        $date = date('d.m.Y', (int) $message['timestamp']);

        if ($date !== $day) {
            $day = $date;
            $lines[] = '';
            $lines[] = '### ' . $date;
        }

        $lines[] = '';
        $lines[] = ws_channel_export_block($message, $refs, $base, 'H:i');

        // A discussion under its message, quoted.
        if (!empty($message['discussion']['messages'])) {
            $quoted = array('**' . lang(array('string' => 'Discussion: {var:1}', 'vars' => (string) $message['discussion']['title'])) . '**');

            foreach ($message['discussion']['messages'] as $reply) {
                $quoted[] = '';
                $quoted[] = ws_channel_export_block($reply, $refs, $base, 'd.m.Y H:i');
            }

            $lines[] = '';

            foreach (explode("\n", implode("\n", $quoted)) as $line) {
                $lines[] = rtrim('> ' . $line);
            }
        }
    }

    if (!empty($files)) {
        $lines[] = '';
        $lines[] = '## ' . lang('Files');
        $lines[] = '';

        foreach ($files as $file) {
            if (empty($file['file']['name'])) {
                continue;
            }

            $lines[] = '- ' . ws_channel_export_text(array('file' => $file['file']), $refs, $base) . ' — ' . ws_channel_export_sender($file) . ', ' . date('d.m.Y', (int) $file['timestamp']);
        }
    }

    return implode("\n", $lines) . "\n";
}

/**
 * The name of the file offered: the channel's name made safe, and the date.
 *
 * @param string $channel
 * @return string without extension
 */
function ws_channel_export_name($channel)
{
    $name = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', '-', (string) $channel), " .-\t");

    if ($name === '') {
        $name = 'channel';
    }

    return mb_substr($name, 0, 80) . '-' . date('Y-m-d');
}

/**
 * The stored texts of these messages: the payloads carry only the reader's
 * own (raw).
 *
 * @param int[] $ids
 * @return array id => row: id, sender_kind, body
 */
function ws_channel_export_bodies($ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
    $out = array();

    foreach (array_chunk($ids, WS_CHANNEL_EXPORT_PAGE) as $chunk) {
        foreach ((array) db_items("SELECT id, sender_kind, body FROM ws_messages WHERE id IN (" . implode(',', $chunk) . ")") as $row) {
            $out[(int) $row['id']] = $row;
        }
    }

    return $out;
}

/**
 * Where reading a channel for a range starts: just above its last message
 * written by the range's end, so a range that ended long ago does not read
 * every newer message page by page first.
 *
 * @param int $channel_id
 * @param int $to the range's end, 0 for open
 * @return int the id to read below; 0 for the newest, -1 when nothing was
 *             written by the range's end
 */
function ws_channel_export_start($channel_id, $to)
{
    if ((int) $to <= 0) {
        return 0;
    }

    $id = (int) db_value("SELECT id FROM ws_messages WHERE channel_id = '" . (int) $channel_id . "' AND created_at <= '" . (int) $to . "' ORDER BY id DESC LIMIT 1");

    return ($id > 0) ? $id + 1 : -1;
}

/**
 * The rows of a channel's current conversation within the range, oldest
 * first, read page by page from the newest.
 *
 * @param int $channel_id
 * @param int $from
 * @param int $to
 * @param int $room how many may still be taken
 * @return array[]|null null when more than $room are in the range
 */
function ws_channel_export_rows($channel_id, $from, $to, $room)
{
    $rows = array();
    $before = ws_channel_export_start($channel_id, $to);

    if ($before < 0) {
        return $rows;
    }

    while (true) {
        $page = ws_messages_page($channel_id, $before, WS_CHANNEL_EXPORT_PAGE);

        if (empty($page)) {
            break;
        }

        $before = (int) $page[0]['id'];

        for ($i = count($page) - 1; $i >= 0; $i--) {
            $time = (int) $page[$i]['created_at'];

            if (($to > 0) && ($time > $to)) {
                continue;
            }

            if (($from > 0) && ($time < $from)) {
                break 2;
            }

            if ((int) $page[$i]['deleted_at'] > 0) {
                continue;
            }

            $rows[] = $page[$i];

            if (count($rows) > $room) {
                return null;
            }
        }

        if (count($page) < WS_CHANNEL_EXPORT_PAGE) {
            break;
        }
    }

    return array_reverse($rows);
}

/**
 * The file messages of a channel within the range, newest first, read page
 * by page: the channel's file list (ws_channel_files()) holds only its
 * newest 300, so an older range or a channel with more files lost the rest.
 * At most WS_CHANNEL_EXPORT_MAX are kept.
 *
 * @param callable $read function ($before, $limit): rows newest first, below
 *                       the id $before (0 for the newest), as
 *                       ws_channel_file_rows() reads them
 * @param int      $from  0 for open
 * @param int      $to    0 for open
 * @param int      $start the id the first read starts below
 *                        (ws_channel_export_start()), 0 for the newest
 * @return array[]
 */
function ws_channel_export_file_rows($read, $from, $to, $start = 0)
{
    $rows = array();
    $before = max(0, (int) $start);

    while (true) {
        $page = (array) call_user_func($read, $before, WS_CHANNEL_EXPORT_PAGE);

        foreach ($page as $row) {
            $time = (int) $row['created_at'];

            if (($from > 0) && ($time < $from)) {
                return $rows;
            }

            if (($to > 0) && ($time > $to)) {
                continue;
            }

            $rows[] = $row;

            if (count($rows) >= WS_CHANNEL_EXPORT_MAX) {
                return $rows;
            }
        }

        if (count($page) < WS_CHANNEL_EXPORT_PAGE) {
            return $rows;
        }

        $before = (int) $page[count($page) - 1]['id'];
    }
}

/**
 * The text of a message the export writes, as the screen draws it: an MCP
 * agent's answer is kept in the name of the person who asked, with a first
 * line telling who answered through which tool, and drawn under the agent
 * (ws_mcp_agent_answer_view(): the payload's sender is then an
 * application); the text after that line is the answer. Pure.
 *
 * @param array $row     ws_messages row: sender_kind, body
 * @param array $payload its payload: sender_kind
 * @return string
 */
function ws_channel_export_row_body($row, $payload)
{
    $body = (string) ($row['body'] ?? '');

    if (((string) ($row['sender_kind'] ?? '') !== 'user') || ((string) ($payload['sender_kind'] ?? '') !== 'app')) {
        return $body;
    }

    $cut = strpos($body, "\n");

    return ($cut === false) ? $body : substr($body, $cut + 1);
}

/**
 * Rows as the reader sees them, each payload with its stored text.
 *
 * @param array   $viewer
 * @param array[] $rows
 * @return array[]
 */
function ws_channel_export_payloads($viewer, $rows)
{
    $out = array();

    foreach (array_chunk((array) $rows, WS_CHANNEL_EXPORT_PAGE) as $chunk) {
        $by_id = array();
        $chunk = ws_rows_as_read($viewer, $chunk);

        foreach ($chunk as $row) {
            $by_id[(int) $row['id']] = $row;
        }

        foreach (ws_message_payloads($viewer, $chunk) as $payload) {
            $payload['body'] = isset($by_id[(int) $payload['id']]) ? ws_channel_export_row_body($by_id[(int) $payload['id']], $payload) : '';
            $out[] = $payload;
        }
    }

    return $out;
}

/**
 * The tasks posted in these messages (kind task), each given the parts of
 * its line (ws_channel_export_task_line()) as task, for this reader: the
 * same tasks the screen draws as cards (ws_message_payload()). A task the
 * reader may not see is its number only. Four queries in all: the tasks,
 * their people, the people's names, their labels.
 *
 * @param array   $viewer
 * @param array[] $messages payloads; a discussion's messages included
 * @return array[] the messages
 */
function ws_channel_export_tasks($viewer, $messages)
{
    $is_task = function ($message) {
        return ((string) ($message['kind'] ?? '') === 'task') && ((int) ($message['task_id'] ?? 0) > 0);
    };
    $ids = array();

    foreach ($messages as $message) {
        foreach (array_merge(array($message), $message['discussion']['messages'] ?? array()) as $one) {
            if ($is_task($one)) {
                $ids[(int) $one['task_id']] = (int) $one['task_id'];
            }
        }
    }

    if (empty($ids)) {
        return $messages;
    }

    $tasks = array();

    foreach (array_chunk(array_values($ids), WS_CHANNEL_EXPORT_PAGE) as $chunk) {
        foreach ((array) db_items("SELECT * FROM ws_tasks WHERE id IN (" . implode(',', $chunk) . ") AND " . ws_task_live_sql()) as $row) {
            $tasks[(int) $row['id']] = $row;
        }
    }

    $assignees = ws_task_assignees_map(array_keys($tasks));
    $everyone = array();

    foreach ($assignees as $user_ids) {
        foreach ($user_ids as $user_id) {
            $everyone[$user_id] = $user_id;
        }
    }

    // The people its person fields name are read with the rest.
    foreach ($tasks as $task) {
        foreach (ws_task_fields((int) $task['channel_id']) as $field) {
            $value = ws_task_field_values_kept(array($field), (string) ($task['fields'] ?? ''))[(string) (int) $field['id']] ?? null;

            if (((string) $field['type'] === 'person') && is_int($value)) {
                $everyone[$value] = $value;
            }
        }
    }

    $people = ws_people(array_values($everyone));
    $names_by_id = array();

    foreach ($people as $user_id => $person) {
        $names_by_id[(int) $user_id] = (string) $person['name'];
    }

    $labels = function_exists('ws_task_labels_map') ? ws_task_labels_map(array_keys($tasks)) : array();
    $lines = array();

    foreach ($tasks as $task_id => $task) {
        $on = $assignees[$task_id] ?? array();

        if (!ws_can_see_task($viewer, $task, $on)) {
            $lines[$task_id] = array('number' => ws_task_number($task_id), 'hidden' => true);
            continue;
        }

        $names = array();

        foreach ($on as $user_id) {
            if (isset($people[$user_id])) {
                $names[] = (string) $people[$user_id]['name'];
            }
        }

        $lines[$task_id] = array(
            'number' => ws_task_number($task_id),
            'title'  => (string) $task['title'],
            'status' => ws_task_status_label((string) $task['status']),
            'column' => ws_channel_stage_chip(ws_task_stage($task), ws_task_status_label((string) $task['status'])),
            'due'    => ws_channel_export_task_due($task),
            'people' => $names,
            'fields' => ws_channel_export_task_fields($task, $names_by_id),
            'labels' => array_column($labels[$task_id] ?? array(), 'name'),
        );
    }

    $attach = function ($message) use ($is_task, $lines) {
        if ($is_task($message) && isset($lines[(int) $message['task_id']])) {
            $message['task'] = $lines[(int) $message['task_id']];
        }

        return $message;
    };

    foreach ($messages as $index => $message) {
        $messages[$index] = $attach($message);

        if (!empty($message['discussion']['messages'])) {
            $messages[$index]['discussion']['messages'] = array_map($attach, $message['discussion']['messages']);
        }
    }

    return $messages;
}

/**
 * Everything an export of a channel holds, for this reader: its current
 * conversation. A decision or a file belongs to the conversation its message
 * stands in, so those of an earlier version stay out with its messages.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $range ws_channel_export_range(), by reference: earlier is
 *                     set to whether the channel has earlier versions, for
 *                     ws_channel_export_range_label()
 * @return array ok, error, messages, decisions, files, refs, count
 */
function ws_channel_export_collect($viewer, $channel, &$range)
{
    $floor = ws_channel_floor((int) $channel['id']);
    $range['earlier'] = ($floor > 0);

    $too_many = lang(array('string' => 'This range holds more than {var:1} messages. Choose a shorter range.', 'vars' => number_format(WS_CHANNEL_EXPORT_MAX, 0, ',', '.')));
    $refused = array('ok' => false, 'error' => $too_many, 'messages' => array(), 'decisions' => array(), 'files' => array(), 'refs' => array(), 'count' => 0);

    $rows = ws_channel_export_rows((int) $channel['id'], $range['from'], $range['to'], WS_CHANNEL_EXPORT_MAX);

    if ($rows === null) {
        return $refused;
    }

    $messages = ws_channel_export_keep(ws_channel_export_payloads($viewer, $rows), $range['from'], $range['to']);
    $count = count($messages);
    $tokens = array();

    // A discussion's messages under the message it is about, when the
    // reader is in it (ws_can_read_channel()); they count to the limit.
    foreach ($messages as $index => $message) {
        if (empty($message['thread']['id'])) {
            continue;
        }

        $thread = ws_channel((int) $message['thread']['id']);

        if (!$thread || !ws_can_read_channel($viewer, $thread)) {
            continue;
        }

        $thread_rows = ws_channel_export_rows((int) $thread['id'], 0, 0, WS_CHANNEL_EXPORT_MAX - $count);

        if ($thread_rows === null) {
            return $refused;
        }

        $replies = ws_channel_export_keep(ws_channel_export_payloads($viewer, $thread_rows), 0, 0);
        $count += count($replies);

        if (!empty($replies)) {
            $messages[$index]['discussion'] = array('title' => ws_titles_as_read($viewer, array($thread), 'name')[0]['name'], 'messages' => $replies);
        }
    }

    $messages = ws_channel_export_tasks($viewer, $messages);

    // Oldest first, as the messages.
    $decisions = array_reverse(ws_channel_export_keep(ws_channel_decisions($viewer, (int) $channel['id'], null, WS_CHANNEL_EXPORT_MAX, $floor), $range['from'], $range['to']));
    $bodies = ws_rows_as_read($viewer, ws_channel_export_bodies(array_map(function ($decision) { return (int) $decision['id']; }, $decisions)));

    foreach ($decisions as $index => $decision) {
        // What it made stands under the message itself.
        unset($decisions[$index]['made']);
        $decisions[$index]['body'] = isset($bodies[(int) $decision['id']]) ? ws_channel_export_row_body($bodies[(int) $decision['id']], $decision) : '';
    }

    $start = ws_channel_export_start((int) $channel['id'], $range['to']);
    $files = ($start < 0) ? array() : ws_channel_export_keep(ws_channel_export_payloads($viewer, ws_channel_export_file_rows(function ($before, $limit) use ($channel, $floor) {
        return ws_channel_file_rows((int) $channel['id'], $before, $limit, $floor);
    }, $range['from'], $range['to'], $start)), $range['from'], $range['to']);

    // Every tag of the export resolved once, for this reader.
    $texts = array();

    foreach ($messages as $message) {
        foreach (array_merge(array($message), $message['discussion']['messages'] ?? array()) as $one) {
            $texts[] = $one['body'];
            $texts = array_merge($texts, array_column((array) ($one['made']['documents'] ?? array()), 'text'));
        }
    }

    foreach ($decisions as $decision) {
        $texts[] = $decision['body'];
    }

    foreach ($texts as $text) {
        foreach (ws_tokens($text) as $token) {
            $tokens[] = $token;
        }
    }

    return array(
        'ok'        => true,
        'error'     => '',
        'messages'  => $messages,
        'decisions' => $decisions,
        'files'     => array_reverse($files),
        'refs'      => ws_refs_resolve($viewer, $tokens),
        'count'     => $count,
    );
}

/**
 * One message on the print page: the writer, the time, and what the screen
 * draws of it (ws_render_body() through the payload), or its line.
 *
 * @param array  $message payload
 * @param string $time_format
 * @return string HTML
 */
function ws_channel_export_print_message($message, $time_format)
{
    $html = '<div class="msg"><div class="who"><strong>' . h(ws_channel_export_sender($message)) . '</strong> · '
        . h(date($time_format, (int) $message['timestamp'])) . '</div>';

    if (!empty($message['poll'])) {
        // The question as text: the drawn HTML's entities decoded, so h()
        // escapes it once.
        $question = html_entity_decode(trim(strip_tags((string) $message['html'])), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $html .= '<p>' . h(ws_channel_export_poll_line($question, $message['poll'])) . '</p>';
    } elseif (!empty($message['approval'])) {
        $html .= '<p>' . h(ws_channel_export_approval_line($message['approval'])) . '</p>';
    } else {
        $html .= '<div class="body ws-body">' . (string) $message['html'] . '</div>';
    }

    if (!empty($message['file']['name'])) {
        $html .= '<div class="file"><a href="' . h((string) $message['file']['url']) . '">' . h((string) $message['file']['name']) . '</a></div>';
    } elseif (!empty($message['file_gone']['name'])) {
        $html .= '<div class="file">' . h((string) $message['file_gone']['name']) . ' — ' . h(lang('This file was deleted.')) . '</div>';
    }

    foreach (ws_channel_export_made_files($message, '') as $file) {
        $html .= '<div class="file">' . (($file['url'] === '') ? h($file['name']) : '<a href="' . h($file['url']) . '">' . h($file['name']) . '</a>') . '</div>';
    }

    foreach ((array) ($message['made']['documents'] ?? array()) as $document) {
        $html .= '<div class="thread"><div class="thread-title">' . h((string) $document['title']) . '</div><div class="body ws-body">' . (string) $document['html'] . '</div></div>';
    }

    if (!empty($message['task_html'])) {
        $html .= '<div class="body ws-body">' . (string) $message['task_html'] . '</div>';
    }

    if (!empty($message['discussion']['messages'])) {
        $html .= '<div class="thread"><div class="thread-title">' . h(lang(array('string' => 'Discussion: {var:1}', 'vars' => (string) $message['discussion']['title']))) . '</div>';

        foreach ($message['discussion']['messages'] as $reply) {
            $html .= ws_channel_export_print_message($reply, 'd.m.Y ' . pg_time_format_code());
        }

        $html .= '</div>';
    }

    return $html . '</div>';
}
