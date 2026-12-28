<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the daily digest's sheet: what needs somebody, gathered by the
 * site with no assistant and only what the asker may read. A row is one of
 * four kinds (waiting, changed, ahead, broke) with its facts in words and
 * its record's tag. The digest's writer, Pinegrap AI or Claude
 * (digest_claude.php), is given the sheet and words it; a sheet with no
 * rows asks nothing of it, and the day is marked quiet in the
 * ws_daily_digest row so the sheet is gathered once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest_claude.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/runs_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest_sheet_ahead.php');

/** The records of one kind a row names, the oldest first; the rest are counted. */
define('WS_DIGEST_SHEET_NAMED', 5);

/** The most characters of a record's name on a row; its tag names it whole. */
define('WS_DIGEST_SHEET_NAME', 80);

/** How far, in percent, a figure must stand from the usual day to be a row. */
define('WS_DIGEST_SHEET_DEVIATION', 30);

/** The fewest visits a usual day must have before a change in them is a row. */
define('WS_DIGEST_SHEET_VISITS_FLOOR', 20);

/** The pages of 100 failed flow runs read at most; past them "or more". */
define('WS_DIGEST_SHEET_RUN_PAGES', 10);

/**
 * The kinds of row, in the order the sheet lists them.
 *
 * @return string[]
 */
function ws_digest_sheet_kinds()
{
    return array('waiting', 'changed', 'ahead', 'broke');
}

/**
 * One row of the sheet. Pure.
 *
 * @param string $kind  waiting, changed, ahead or broke
 * @param string $topic a ws_digest_topics() key
 * @param string $facts what it is, in plain English words
 * @param string $tag   its record's tag such as <#order:12>, '' for none
 * @return array kind, topic, facts, tag
 */
function ws_digest_sheet_row($kind, $topic, $facts, $tag = '')
{
    return array(
        'kind'  => in_array($kind, ws_digest_sheet_kinds(), true) ? $kind : 'changed',
        'topic' => (string) $topic,
        'facts' => trim((string) $facts),
        'tag'   => (string) $tag,
    );
}

/**
 * A record's name as a row holds it: on one line, whatever breaks it was
 * typed or imported with (a row is a line of the sheet), and cut when long.
 * Pure.
 *
 * @param string $name
 * @return string
 */
function ws_digest_sheet_name($name)
{
    $name = trim((string) preg_replace('/\s+/u', ' ', (string) $name));

    return (mb_strlen($name) > WS_DIGEST_SHEET_NAME) ? rtrim(mb_substr($name, 0, WS_DIGEST_SHEET_NAME - 1)) . '…' : $name;
}

/**
 * How long something has waited, in words the model reads. Pure.
 *
 * @param int $since
 * @param int $now
 * @return string
 */
function ws_digest_sheet_age($since, $now)
{
    $seconds = max(0, (int) $now - (int) $since);

    if ($seconds < 3600) {
        return 'under an hour';
    }

    if ($seconds < 172800) {
        $hours = (int) floor($seconds / 3600);

        return $hours . (($hours === 1) ? ' hour' : ' hours');
    }

    return (int) floor($seconds / 86400) . ' days';
}

/**
 * The working days gone by since a time: whole days after its own, up to
 * today's midnight in the site's zone. Pure.
 *
 * @param int           $since
 * @param int           $now
 * @param callable|null $day_off given 'YYYY-MM-DD', why it is not worked or ''
 *                               (ws_day_off()); null: Monday to Friday
 * @return int
 */
function ws_digest_sheet_working_days($since, $now, $day_off = null)
{
    $day = strtotime('+1 day', strtotime(date('Y-m-d', (int) $since)));
    $today = strtotime(date('Y-m-d', (int) $now));
    $count = 0;

    // A month at most: an older order is left behind anyway.
    for ($i = 0; ($day < $today) && ($i < 31); $i++) {
        if (($day_off === null) ? ((int) date('N', $day) <= 5) : ((string) call_user_func($day_off, date('Y-m-d', $day)) === '')) {
            $count++;
        }

        $day = strtotime('+1 day', $day);
    }

    return $count;
}

/**
 * The midnight before which something has waited for over two working days:
 * ws_digest_sheet_working_days() is above two for a time before it and for
 * none after it. A closure with no working day in two months ends the search
 * there. Pure.
 *
 * @param int           $now
 * @param callable|null $day_off as for ws_digest_sheet_working_days()
 * @return int
 */
function ws_digest_sheet_two_working_days($now, $day_off = null)
{
    $day = strtotime(date('Y-m-d', (int) $now));

    for ($i = 0; ($i < 62) && (ws_digest_sheet_working_days($day, $now, $day_off) <= 2); $i++) {
        $day = strtotime('-1 day', $day);
    }

    return strtotime('+1 day', $day);
}

/**
 * The mail rows: one a mailbox, its conversations open with no answer for
 * over a day, their count and the oldest one's age. Never a subject, a name
 * or an address. Pure.
 *
 * @param array[] $boxes name, channel_id, count, oldest (last_in_at)
 * @param int     $now
 * @return array[]
 */
function ws_digest_sheet_mail_rows($boxes, $now)
{
    $rows = array();

    foreach ((array) $boxes as $box) {
        $count = (int) ($box['count'] ?? 0);

        if ($count <= 0) {
            continue;
        }

        $rows[] = ws_digest_sheet_row('waiting', 'mail', sprintf(
            'Mailbox "%s": %d %s open with no answer for over a day; the oldest has waited %s.',
            ws_digest_sheet_name($box['name']),
            $count,
            ($count === 1) ? 'conversation' : 'conversations',
            ws_digest_sheet_age((int) $box['oldest'], $now)
        ), ((int) ($box['channel_id'] ?? 0) > 0) ? '<#channel:' . (int) $box['channel_id'] . '>' : '');
    }

    return ws_digest_sheet_named($rows, function ($more) {
        return ws_digest_sheet_row('waiting', 'mail', $more . ' more ' . (($more === 1) ? 'mailbox holds' : 'mailboxes hold') . ' mail with no answer for over a day.');
    });
}

/**
 * The order rows of one kind: the oldest WS_DIGEST_SHEET_NAMED, each with
 * its tag and how long it waits, then how many more. Pure.
 *
 * @param string   $kind   shipping, cod, account, refund or payment
 * @param array[]  $orders id, since (the time it waits from), oldest first
 * @param int      $now
 * @param int|null $total  how many wait when $orders holds only the oldest
 * @return array[]
 */
function ws_digest_sheet_order_rows($kind, $orders, $now, $total = null)
{
    $about = array(
        'shipping' => 'Paid and not shipped for over two working days',
        'cod'      => 'To be paid on delivery and not shipped for over two working days',
        'account'  => 'Put on the customer\'s account and not shipped for over two working days',
        'refund'   => 'A refund asked for and not answered',
        'payment'  => 'A payment waited for over a day',
    );
    $rows = array();

    foreach ((array) $orders as $order) {
        $rows[] = ws_digest_sheet_row('waiting', 'orders',
            $about[$kind] . ': waiting ' . ws_digest_sheet_age((int) $order['since'], $now) . '.',
            '<#order:' . (int) $order['id'] . '>');
    }

    return ws_digest_sheet_named($rows, function ($more) use ($about, $kind) {
        return ws_digest_sheet_row('waiting', 'orders', $about[$kind] . ': ' . $more . ' more ' . (($more === 1) ? 'order' : 'orders') . ' besides these.');
    }, $total);
}

/**
 * The rows of what waits for the asker's answer: approvals and agent
 * questions with their age, the oldest WS_DIGEST_SHEET_NAMED of each, then
 * how many more. Pure.
 *
 * @param array[]  $approvals title ('' when it is not for every reader of
 *                            the digest), message_id, created_at
 * @param array[]  $questions message_id, created_at
 * @param int      $now
 * @param int|null $approvals_total how many wait when $approvals holds only
 *                                  the oldest
 * @return array[]
 */
function ws_digest_sheet_waiting_rows($approvals, $questions, $now, $approvals_total = null)
{
    $rows = array();
    $lists = array(
        'approval' => array((array) $approvals, 'An approval asked for', (int) $approvals_total),
        'question' => array((array) $questions, 'An agent\'s question', 0),
    );

    foreach ($lists as $kind => $list) {
        $entries = $list[0];
        usort($entries, function ($a, $b) {
            return (int) $a['created_at'] - (int) $b['created_at'];
        });

        foreach (array_slice($entries, 0, WS_DIGEST_SHEET_NAMED) as $entry) {
            $title = ($kind === 'approval') ? ws_digest_sheet_name($entry['title'] ?? '') : '';

            $rows[] = ws_digest_sheet_row('waiting', 'approvals',
                $list[1] . (($title !== '') ? ' ("' . $title . '")' : '') . ' waits for an answer: ' . ws_digest_sheet_age((int) $entry['created_at'], $now) . '.',
                '<#message:' . (int) $entry['message_id'] . '>');
        }

        $more = max(count($entries), $list[2]) - WS_DIGEST_SHEET_NAMED;

        if ($more > 0) {
            $rows[] = ws_digest_sheet_row('waiting', 'approvals', $more . ' more ' . (($kind === 'approval') ? 'approvals' : 'agent questions') . ' wait besides these.');
        }
    }

    return $rows;
}

/**
 * The rows of flows that failed: the flow and its id (read_flow reads it),
 * the box that failed last, how many runs failed since yesterday. Pure.
 *
 * @param array[] $flows id, name, runs, box (the box that failed, '' unknown),
 *                       more (not every run was counted)
 * @return array[]
 */
function ws_digest_sheet_flow_rows($flows)
{
    $rows = array();
    // With runs left unread, flows may be too.
    $unread = (bool) array_filter(array_column((array) $flows, 'more'));

    foreach ((array) $flows as $flow) {
        $runs = (int) ($flow['runs'] ?? 0);

        if ($runs <= 0) {
            continue;
        }

        $box = ws_digest_sheet_name($flow['box'] ?? '');

        $rows[] = ws_digest_sheet_row('broke', 'flows', sprintf(
            'Flow "%s" (id %d): %d%s %s failed since yesterday%s.',
            ws_digest_sheet_name($flow['name']),
            (int) $flow['id'],
            $runs,
            !empty($flow['more']) ? ' or more' : '',
            (($runs === 1) && empty($flow['more'])) ? 'run' : 'runs',
            ($box !== '') ? ', last at its box "' . $box . '"' : ''
        ));
    }

    return ws_digest_sheet_named($rows, function ($more) use ($unread) {
        return ws_digest_sheet_row('broke', 'flows', $more . ($unread ? ' or more other ' : ' more ') . ((($more === 1) && !$unread) ? 'flow' : 'flows') . ' failed since yesterday besides these.');
    });
}

/**
 * How many runs failed by flow, and each flow's newest, from pages of runs
 * read newest first. Pure but for what $read does.
 *
 * @param callable $read  function (int $before_id): array rows, next
 *                        (ws_flow_runs_across())
 * @param int      $pages the most pages read
 * @return array counts (flow id => runs), newest (flow id => run),
 *               more (runs were left unread)
 */
function ws_digest_sheet_flow_tally($read, $pages)
{
    $out = array('counts' => array(), 'newest' => array(), 'more' => false);
    $before = 0;

    for ($i = 0; $i < (int) $pages; $i++) {
        $page = $read($before);

        foreach ((array) $page['rows'] as $run) {
            $flow_id = (int) $run['flow_id'];
            $out['counts'][$flow_id] = ($out['counts'][$flow_id] ?? 0) + 1;

            if (!isset($out['newest'][$flow_id])) {
                $out['newest'][$flow_id] = $run;
            }
        }

        if ($page['next'] === null) {
            return $out;
        }

        $before = (int) $page['next'];
    }

    $out['more'] = true;

    return $out;
}

/**
 * How far a figure stands from the average of the four same weekdays before
 * it, in whole percent; null when there is no usual day to stand against
 * (fewer than four weeks, or an average under the floor). Pure.
 *
 * @param int   $value
 * @param int[] $before the four weeks before, the same weekday
 * @param int   $floor  the smallest average worth comparing
 * @return int|null
 */
function ws_digest_sheet_deviation($value, $before, $floor = 1)
{
    $before = array_values(array_map('intval', (array) $before));

    if (count($before) < 4) {
        return null;
    }

    $average = array_sum($before) / count($before);

    if (($average <= 0) || ($average < $floor)) {
        return null;
    }

    return (int) round((((int) $value - $average) / $average) * 100);
}

/**
 * Were figures kept through every day compared? The days before the first
 * one kept (a young site, a shop just opened) are unknown, not zeros, and an
 * average with them would put every day far above its usual. Pure.
 *
 * @param int[] $days  midnights
 * @param int   $first the time of the first figure kept, 0 for none
 * @return bool
 */
function ws_digest_sheet_days_kept($days, $first)
{
    return $days && ((int) $first > 0) && ((int) $first <= (int) min($days));
}

/**
 * A figure's row, only when it stands WS_DIGEST_SHEET_DEVIATION percent or
 * more from the usual day. Pure.
 *
 * @param string $what   visits or orders
 * @param string $when   yesterday, or today so far
 * @param int    $value
 * @param int[]  $before the four same weekdays before it
 * @param string $weekday the weekday's English name
 * @param int    $floor
 * @return array|null
 */
function ws_digest_sheet_figure_row($what, $when, $value, $before, $weekday, $floor = 1)
{
    $deviation = ws_digest_sheet_deviation($value, $before, $floor);

    if (($deviation === null) || (abs($deviation) < WS_DIGEST_SHEET_DEVIATION)) {
        return null;
    }

    $average = (int) round(array_sum(array_map('intval', $before)) / 4);

    return ws_digest_sheet_row('changed', 'figures', sprintf(
        '%s %s: %d, %d%% %s the average of the four %ss before (%d).',
        ucfirst($what),
        $when,
        (int) $value,
        abs($deviation),
        ($deviation > 0) ? 'above' : 'below',
        $weekday,
        $average
    ));
}

/**
 * The rows of the reads the dashboard's brief works out, called and not
 * written again: traffic against orders (pg_dashboard_brief_traffic_order_reads())
 * and pages slower than the day before (pg_dashboard_brief_pages_slower()).
 * Pure but for lang() in the reads.
 *
 * @param array    $perf          pg_dashboard_brief_perf_window()
 * @param int|null $orders_today  orders in the last day, null when not read
 * @param int|null $orders_before orders in the day before it
 * @return array[]
 */
function ws_digest_sheet_read_rows($perf, $orders_today, $orders_before)
{
    $rows = array();
    $move = (($perf['hits_today'] ?? null) !== null) && (($perf['hits_before'] ?? null) !== null)
        ? pg_dashboard_brief_traffic_move($perf['hits_today'], $perf['hits_before'])
        : '';

    foreach (pg_dashboard_brief_traffic_order_reads($move === 'up', $move === 'down', $orders_today, $orders_before) as $read) {
        $rows[] = ws_digest_sheet_row('changed', 'figures', (string) $read['text']);
    }

    if ((($perf['perf_today'] ?? null) !== null) && (($perf['perf_before'] ?? null) !== null)
        && pg_dashboard_brief_pages_slower($perf['perf_today'], $perf['perf_before'])) {
        $rows[] = ws_digest_sheet_row('changed', 'figures', sprintf(
            'Pages answered in %d ms on average over the last day, against %d ms the day before; the performance log names the slow pages.',
            (int) $perf['perf_today'],
            (int) $perf['perf_before']
        ));
    }

    return $rows;
}

/**
 * The sheet as the data block's text, one row a line: its kind, its facts,
 * its tag. Pure.
 *
 * @param array[] $rows ws_digest_sheet()
 * @return string
 */
function ws_digest_sheet_text($rows)
{
    $lines = array();

    foreach ((array) $rows as $row) {
        $lines[] = '- [' . $row['kind'] . '] ' . $row['facts'] . (($row['tag'] !== '') ? ' ' . $row['tag'] : '');
    }

    return implode("\n", $lines);
}

/**
 * The chosen topics the asker may read, in the topics' order: e-mail and
 * what waits through the gates the assistant's tools use, orders for whoever
 * reads orders, tasks for a reader of the digest's channel (or of forms),
 * stock for whoever reads products or offers, figures for a manager (as the
 * dashboard's brief).
 *
 * @param array    $row    ws_ai_requests row (or its shape before it is made);
 *                         its agent, ai or claude, is who writes the digest
 * @param array    $asker  ws_ai_viewer()
 * @param string[] $topics ws_digest_config()['topics']
 * @return string[]
 */
function ws_digest_sheet_topics($row, $asker, $topics)
{
    if (!is_array($asker) || !$asker) {
        return array();
    }

    $claude = (($row['agent'] ?? 'ai') === 'claude');
    $agent = $claude ? 'claude' : 'ai';
    $readable = array(
        'mail'      => function () use ($row, $asker, $claude) {
            if ($claude) {
                return ws_digest_claude_mail_offered();
            }

            return function_exists('ws_mail_ai_offered') && ws_mail_ai_offered($row, $asker);
        },
        'orders'    => function () use ($asker, $agent) {
            return !empty($asker['ecommerce']) && isset(ws_digest_sheet_readable($asker, $agent)['order']);
        },
        'approvals' => function () use ($row, $asker, $claude) {
            if ($claude) {
                return ws_digest_claude_scope_held('workspace:read');
            }

            return function_exists('ws_runs_ai_waiting_offered') && ws_runs_ai_waiting_offered($row, $asker);
        },
        'flows'     => function () use ($row, $asker, $claude) {
            if ($claude) {
                return ws_digest_claude_flows_offered($asker);
            }

            return function_exists('ws_runs_ai_flows_offered') && ws_runs_ai_flows_offered($row, $asker);
        },
        'tasks'     => function () use ($row, $asker, $agent) {
            return ws_digest_sheet_tasks_readable($asker, (int) ($row['channel_id'] ?? 0)) || ws_digest_sheet_forms_readable($asker, $agent);
        },
        'stock'     => function () use ($asker, $agent) {
            $types = ws_digest_sheet_readable($asker, $agent);

            return !empty($asker['ecommerce']) && (isset($types['product']) || isset($types['offer']));
        },
        'figures'   => function () use ($asker) {
            return ((int) $asker['role'] < 3);
        },
    );
    $out = array();

    foreach (array_keys(ws_digest_topics()) as $key) {
        if (in_array($key, (array) $topics, true) && $readable[$key]()) {
            $out[] = $key;
        }
    }

    return $out;
}

/**
 * The kinds of record the digest's writer may be told of for the asker:
 * what the asker may see, narrowed to what the writer's application reads.
 *
 * @param array  $asker
 * @param string $agent ai or claude
 * @return array type => label
 */
function ws_digest_sheet_readable($asker, $agent)
{
    // The Site keeper's digest: what its duty may read.
    if (isset($asker['sheet_types'])) {
        return $asker['sheet_types'];
    }

    return ($agent === 'claude') ? ws_digest_claude_readable_types($asker) : ws_ai_readable_types($asker);
}

/**
 * A channel by id when the digest's writer may be told of what waits in it
 * for the asker; null when out of reach.
 *
 * @param array  $asker
 * @param int    $channel_id
 * @param string $agent ai or claude
 * @return array|null
 */
function ws_digest_sheet_channel($asker, $channel_id, $agent)
{
    return ($agent === 'claude') ? ws_digest_claude_channel($asker, $channel_id) : ws_runs_ai_channel($asker, $channel_id);
}

/**
 * Gathers the sheet: the rows of the topics given, read with the asker's
 * rights and no assistant, waiting first, then changed, ahead and broke.
 *
 * @param array    $asker  ws_ai_viewer()
 * @param string[] $topics ws_digest_sheet_topics()
 * @param int      $now
 * @param string   $agent  who writes the digest, ai or claude: the channels
 *                         and the kinds of record open to it
 * @return array[] ws_digest_sheet_row()
 */
function ws_digest_sheet($asker, $topics, $now, $agent = 'ai')
{
    $read = array(
        'mail'      => 'ws_digest_sheet_mail',
        'orders'    => 'ws_digest_sheet_orders',
        'approvals' => 'ws_digest_sheet_waiting',
        'flows'     => 'ws_digest_sheet_flows',
        'tasks'     => 'ws_digest_sheet_tasks',
        'stock'     => 'ws_digest_sheet_stock',
        'figures'   => 'ws_digest_sheet_figures',
    );
    $rows = array();

    foreach ((array) $topics as $topic) {
        if (isset($read[$topic])) {
            $rows = array_merge($rows, (array) call_user_func($read[$topic], $asker, (int) $now, (string) $agent));
        }
    }

    return ws_digest_sheet_sorted($rows);
}

/**
 * The rows by kind, in ws_digest_sheet_kinds()' order, each kind's rows as
 * they came. Pure.
 *
 * @param array[] $rows
 * @return array[]
 */
function ws_digest_sheet_sorted($rows)
{
    $out = array();

    foreach (ws_digest_sheet_kinds() as $kind) {
        foreach ((array) $rows as $row) {
            if ($row['kind'] === $kind) {
                $out[] = $row;
            }
        }
    }

    return $out;
}

/**
 * The channels still open: mail in an archived one is answered by nobody
 * (ws_mail_can_answer()). Pure but for what $channel_of reads.
 *
 * @param int[]    $ids
 * @param callable $channel_of function (int $id): array|null, ws_channel()
 * @return int[]
 */
function ws_digest_sheet_open_channels($ids, $channel_of)
{
    return array_values(array_filter(array_map('intval', (array) $ids), function ($id) use ($channel_of) {
        $channel = $channel_of($id);

        return is_array($channel) && $channel && ((int) ($channel['archived_at'] ?? 0) === 0);
    }));
}

/**
 * The query of the conversations waiting for an answer over a day, by
 * mailbox; those of a mailbox since removed stay in their channel but have
 * no way out, so they are left out. Pure.
 *
 * @param int[] $channel_ids
 * @param int   $now
 * @return string SQL: box_id, name, channel_id, count, oldest
 */
function ws_digest_sheet_mail_sql($channel_ids, $now)
{
    return "SELECT c.box_id, MAX(b.name) AS name, MIN(c.channel_id) AS channel_id, COUNT(*) AS count, MIN(c.last_in_at) AS oldest
        FROM ws_mail_conversations c
        INNER JOIN ws_mail_boxes b ON b.id = c.box_id
        WHERE c.channel_id IN (" . implode(',', array_map('intval', (array) $channel_ids)) . ") AND c.message_id > 0
            AND c.status <> 'closed' AND c.last_in_at > c.last_out_at AND c.last_in_at <= '" . ((int) $now - 86400) . "'
        GROUP BY c.box_id
        ORDER BY oldest ASC";
}

/**
 * E-mail: by mailbox, the conversations of the channels the asker reaches
 * whose newest mail came in over a day ago and has no answer.
 *
 * @param array  $asker
 * @param int    $now
 * @param string $agent ai or claude
 * @return array[]
 */
function ws_digest_sheet_mail($asker, $now, $agent = 'ai')
{
    $channel_ids = ws_digest_sheet_open_channels(($agent === 'claude') ? ws_digest_claude_mail_channel_ids($asker) : ws_mail_ai_channel_ids($asker), 'ws_channel');

    if (empty($channel_ids)) {
        return array();
    }

    return ws_digest_sheet_mail_rows((array) db_items(ws_digest_sheet_mail_sql($channel_ids, $now)), $now);
}

/**
 * The conditions the order queries share, on the money and the parcels of
 * an order. Pure but for the names of the payment methods.
 *
 * @param int   $now
 * @param array $known paid (orders.paid_at is there), short
 *                     (orders.gift_card_short is there), cod
 *                     (pg_cod_event_on()), on_account
 *                     (orders.erp_on_account is there), parcels
 *                     (pg_shipment_rows_ready()), scope
 *                     (pg_dashboard_ops_shipping_scope(), null when the shop
 *                     ships nothing)
 * @return array awaiting (its payment is waited for as the orders list says),
 *               cod (its money comes with the parcel), account (the
 *               customer's ERP account pays it by its due date), parcel (it is to
 *               ship, as the orders list and the Operations Desk count)
 */
function ws_digest_sheet_order_conditions($now, $known)
{
    $paid = !empty($known['paid']);
    $today = date('Y-m-d', (int) $now);
    $parcel = !empty($known['scope'])
        ? pg_order_list_quick_sql('to_ship', $today, $paid, !empty($known['parcels']), !empty($known['short']), !empty($known['cod']), !empty($known['on_account']))
        : '(0 = 1)';

    return array(
        'awaiting' => pg_order_list_quick_sql('awaiting_payment', $today, $paid, false, !empty($known['short'])),
        'cod'      => pg_order_is_cod_sql(!empty($known['cod']), !empty($known['on_account'])),
        'account'  => pg_order_on_account_sql(!empty($known['on_account'])),
        'parcel'   => $parcel,
    );
}

/**
 * The queries of the orders with a parcel not shipped for over two working
 * days, the longest wait first. A paid order waits from the later of its day
 * and its payment's: a transfer that came today has waited for no one. An
 * advance order waits from the day its goods could be sent, as on the
 * Operations Desk. An order whose money is still waited for is not paid and
 * is left to the payment rows, but for cash on delivery and an order on the
 * ERP account, which ship unpaid.
 *
 * @param string $kind  shipping (paid), cod (to be paid on delivery) or
 *                      account (on the customer's ERP account)
 * @param int    $now
 * @param array  $known ws_digest_sheet_order_conditions(), with a scope, and
 *                      day_off as for ws_digest_sheet_working_days() and
 *                      begins (pg_preorder_order_waiting_since_sql(); the
 *                      order's day without it)
 * @return array ws_digest_sheet_list_sql(), each id, since
 */
function ws_digest_sheet_shipping_sql($kind, $now, $known)
{
    $is = ws_digest_sheet_order_conditions($now, $known);
    $before = ws_digest_sheet_two_working_days($now, $known['day_off'] ?? null);
    // Before paid_at nothing is known to be unpaid.
    $awaiting = !empty($known['paid']) ? $is['awaiting'] : '(0 = 1)';
    $begins = (string) ($known['begins'] ?? 'orders.order_date');
    $since = !empty($known['paid']) ? 'CASE WHEN orders.paid_at > ' . $begins . ' THEN orders.paid_at ELSE ' . $begins . ' END' : $begins;

    return ws_digest_sheet_list_sql(
        'orders.id, ' . $since . ' AS since',
        "FROM orders
        WHERE orders.order_date >= '" . (int) $known['scope']['since'] . "' AND orders.order_date < '" . (int) $before . "'"
            . (!empty($known['paid']) ? " AND orders.paid_at < '" . (int) $before . "'" : '')
            . (($begins !== 'orders.order_date') ? ' AND ' . $begins . ' < ' . (int) $before : '') . "
            AND " . (in_array($kind, array('cod', 'account'), true) ? $awaiting . ' AND ' . $is[$kind] : 'NOT ' . $awaiting) . "
            AND " . $is['parcel'],
        'since ASC, orders.id ASC'
    );
}

/**
 * The queries of the orders whose payment is waited for over a day, 30 days
 * back: the orders list's Awaiting payment (pg_order_list_quick_sql()), so
 * the sheet names what that filter lists. Cash on delivery comes with its
 * parcel, and an order on the ERP account is sent before it is paid, so either
 * is waited for only once it is shipped.
 *
 * @param int   $now
 * @param array $known ws_digest_sheet_order_conditions()
 * @return array ws_digest_sheet_list_sql(), each id, since; empty before
 *               both columns
 */
function ws_digest_sheet_payments_sql($now, $known)
{
    if (empty($known['paid']) && empty($known['short'])) {
        return array();
    }

    $is = ws_digest_sheet_order_conditions($now, $known);

    return ws_digest_sheet_list_sql(
        'orders.id, orders.order_date AS since',
        "FROM orders
        WHERE " . $is['awaiting'] . "
            AND orders.order_date <= '" . ((int) $now - 86400) . "' AND orders.order_date >= '" . ((int) $now - (30 * 86400)) . "'"
            . ((!empty($known['paid']) && !empty($known['scope'])) ? "
            AND NOT ((" . $is['cod'] . " OR " . $is['account'] . ") AND " . $is['parcel'] . ")" : ''),
        'orders.order_date ASC, orders.id ASC'
    );
}

/**
 * Orders: paid and not shipped for over two working days, a refund asked
 * and not answered, a payment waited for over a day; the Operations Desk's
 * conditions and reads where it has them, so the sheet and the dashboard
 * never disagree.
 *
 * @param array $asker
 * @param int   $now
 * @return array[]
 */
function ws_digest_sheet_orders($asker, $now)
{
    // The Operations Desk's file wants the widgets' loader (its gate and
    // shared helpers) outside the dashboard too.
    if (!function_exists('pg_dashboard_ops_shipping_scope')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_9.php');
    }

    $known = array(
        'paid'       => pg_schema_has('orders', 'paid_at'),
        'short'      => pg_order_gift_card_short_ready(),
        'cod'        => pg_cod_event_on(),
        'on_account' => pg_schema_has('orders', 'erp_on_account'),
        'parcels'    => pg_shipment_rows_ready(),
        'day_off'    => 'ws_day_off',
        'scope'      => (defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING) ? pg_dashboard_ops_shipping_scope() : null,
    );
    $rows = array();

    if ($known['scope']) {
        $known['begins'] = pg_preorder_order_waiting_since_sql($known['scope']['window_days'], $now);
    }

    foreach ($known['scope'] ? array('shipping', 'cod', 'account') : array() as $kind) {
        $found = ws_digest_sheet_read(ws_digest_sheet_shipping_sql($kind, $now, $known));
        $rows = array_merge($rows, ws_digest_sheet_order_rows($kind, $found['rows'], $now, $found['total']));
    }

    if (pg_schema_has('orders', 'refund_status')) {
        $refunds = array();

        foreach (pg_dashboard_ops_refund_list(WS_DIGEST_SHEET_NAMED + 1) as $order) {
            $refunds[] = array('id' => (int) $order['id'], 'since' => (int) $order['cancelled_at']);
        }

        $total = (count($refunds) > WS_DIGEST_SHEET_NAMED)
            ? (int) db_value("SELECT COUNT(*) FROM orders WHERE refund_status IN " . pg_dashboard_ops_refund_states_sql())
            : count($refunds);
        $rows = array_merge($rows, ws_digest_sheet_order_rows('refund', $refunds, $now, $total));
    }

    $sql = ws_digest_sheet_payments_sql($now, $known);

    if ($sql) {
        $found = ws_digest_sheet_read($sql);
        $rows = array_merge($rows, ws_digest_sheet_order_rows('payment', $found['rows'], $now, $found['total']));
    }

    return $rows;
}

/**
 * May an approval's title stand on the sheet? Only what everybody who reads
 * the digest's channel may read: a public channel's, or that channel's own.
 * Pure.
 *
 * @param array|null $channel           the approval's channel
 * @param int        $digest_channel_id
 * @return bool
 */
function ws_digest_sheet_title_shown($channel, $digest_channel_id)
{
    return is_array($channel) && (((string) ($channel['kind'] ?? '') === 'public') || ((int) ($channel['id'] ?? 0) === (int) $digest_channel_id));
}

/**
 * The approvals waiting for the asker, the oldest first, in the channels the
 * digest's writer may be told of: counted by channel first, so each
 * channel's right is asked once however many wait in it.
 *
 * @param array  $asker
 * @param int    $now
 * @param string $agent ai or claude
 * @return array rows (title, message_id, created_at), total
 */
function ws_digest_sheet_approvals($asker, $now, $agent)
{
    $out = array('rows' => array(), 'total' => 0);

    if (!function_exists('ws_approvals_waiting_from_sql') || !ws_approvals_ready()) {
        return $out;
    }

    $from = ws_approvals_waiting_from_sql((int) $asker['id'], $now);
    $channels = array();

    foreach (db_items("SELECT a.channel_id, COUNT(*) AS waiting " . $from . " GROUP BY a.channel_id") as $row) {
        $channel = ws_digest_sheet_channel($asker, (int) $row['channel_id'], $agent);

        // Only where the answer can be given, as ws_approvals_waiting().
        if ($channel && ws_can_post_channel($asker, $channel)) {
            $channels[(int) $row['channel_id']] = $channel;
            $out['total'] += (int) $row['waiting'];
        }
    }

    if (!$channels) {
        return $out;
    }

    $digest_channel_id = (int) (ws_digest_config()['channel_id'] ?? 0);

    foreach (ws_titles_as_read($asker, db_items("SELECT a.message_id, a.channel_id, a.title, a.created_at " . $from . "
            AND a.channel_id IN (" . implode(',', array_keys($channels)) . ")
        ORDER BY a.created_at ASC, a.id ASC LIMIT " . WS_DIGEST_SHEET_NAMED)) as $row) {
        $out['rows'][] = array(
            'title'      => ws_digest_sheet_title_shown($channels[(int) $row['channel_id']], $digest_channel_id) ? (string) $row['title'] : '',
            'message_id' => (int) $row['message_id'],
            'created_at' => (int) $row['created_at'],
        );
    }

    return $out;
}

/**
 * Approvals and agent questions waiting for the asker's answer, in the
 * channels the assistant may tell of for them.
 *
 * @param array  $asker
 * @param int    $now
 * @param string $agent ai or claude
 * @return array[]
 */
function ws_digest_sheet_waiting($asker, $now, $agent = 'ai')
{
    $approvals = ws_digest_sheet_approvals($asker, $now, $agent);
    $questions = array();

    // Whom a question waits for is read from its message, so every open one
    // is looked at anyway: no limit, or the oldest would go unnamed.
    foreach ((function_exists('ws_agent_questions_for') ? (array) ws_agent_questions_for($asker, PHP_INT_MAX) : array()) as $question) {
        if (ws_digest_sheet_channel($asker, (int) $question['channel']['id'], $agent)) {
            $questions[] = array('message_id' => (int) $question['message_id'], 'created_at' => (int) ($question['created_at'] ?? $now));
        }
    }

    return ws_digest_sheet_waiting_rows($approvals['rows'], $questions, $now, $approvals['total']);
}

/**
 * Flows whose runs ended failed since yesterday's midnight, whenever they
 * began, of the flows the asker reaches, each with how many and the box the newest stopped at.
 *
 * @param array  $asker
 * @param int    $now
 * @param string $agent ai or claude
 * @return array[]
 */
function ws_digest_sheet_flows($asker, $now, $agent = 'ai')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');

    $flows = array();

    foreach ((array) ws_flows_list($asker) as $flow) {
        $flows[(int) $flow['id']] = $flow;
    }

    $since = strtotime('-1 day', strtotime(date('Y-m-d', (int) $now)));
    $tally = ws_digest_sheet_flow_tally(function ($before) use ($asker, $flows, $since, $agent) {
        return ws_flow_runs_across($asker, $flows, array('status' => 'failed', 'finished_since' => $since, 'before_id' => $before, 'limit' => 100), function ($run) use ($asker, $agent) {
            return ($agent === 'claude') ? (ws_digest_claude_run_reached($run) && ((ws_flow_run_channel_id($run) <= 0) || ws_answer_tells_of($asker, ws_flow_run_channel_id($run)))) : ws_runs_ai_run_reached($run, $asker);
        });
    }, WS_DIGEST_SHEET_RUN_PAGES);
    $newest = $tally['newest'];
    $boxes = ws_runs_ai_failed_boxes(array_values($newest));
    $out = array();

    foreach ($newest as $flow_id => $run) {
        $out[] = array(
            'id'   => $flow_id,
            'name' => (string) $flows[$flow_id]['name'],
            'runs' => (int) $tally['counts'][$flow_id],
            'more' => $tally['more'],
            'box'  => (string) ($boxes[(int) $run['id']]['box'] ?? ''),
        );
    }

    return ws_digest_sheet_flow_rows($out);
}

/**
 * Figures: visits (the visitor roll-up) and orders, yesterday and today so
 * far, each against the same weekday of the four weeks before; then the
 * reads the dashboard's brief works out.
 *
 * @param array $asker
 * @param int   $now
 * @return array[]
 */
function ws_digest_sheet_figures($asker, $now)
{
    if (!function_exists('pg_dashboard_brief_perf_window')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/brief.php');
    }

    $rows = array();
    $midnight = strtotime(date('Y-m-d', (int) $now));
    $hour = (int) date('G', (int) $now);
    $yesterday = strtotime('-1 day', $midnight);
    $shop = !empty($asker['ecommerce']);

    // Yesterday whole; today only the hours gone by, against the same hours.
    $windows = array(
        'yesterday'   => array($yesterday, 24),
        'today so far' => array($midnight, $hour),
    );

    foreach ($windows as $when => $window) {
        list($day, $hours) = $window;

        if ($hours <= 0) {
            continue;
        }

        $days = array($day);

        for ($week = 1; $week <= 4; $week++) {
            $days[] = strtotime('-' . (7 * $week) . ' days', $day);
        }

        $weekday = date('l', $day);
        $visits = ws_digest_sheet_visits($days, $hours);

        if ($visits !== null) {
            $row = ws_digest_sheet_figure_row('visits', $when, $visits[0], array_slice($visits, 1), $weekday, WS_DIGEST_SHEET_VISITS_FLOOR);

            if ($row) {
                $rows[] = $row;
            }
        }

        if ($shop) {
            $orders = ws_digest_sheet_order_counts($days, $hours);
            $row = ($orders !== null) ? ws_digest_sheet_figure_row('orders', $when, $orders[0], array_slice($orders, 1), $weekday) : null;

            if ($row) {
                $rows[] = $row;
            }
        }
    }

    $orders_today = null;
    $orders_before = null;

    if ($shop) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
        $counted = db_item("SELECT
                SUM(CASE WHEN order_date >= " . ((int) $now - 86400) . " THEN 1 ELSE 0 END) AS today,
                SUM(CASE WHEN order_date < " . ((int) $now - 86400) . " THEN 1 ELSE 0 END) AS before_today
            FROM orders WHERE status != 'incomplete' AND order_date >= " . ((int) $now - 172800) . pg_order_own_sale_sql());
        $orders_today = (int) ($counted['today'] ?? 0);
        $orders_before = (int) ($counted['before_today'] ?? 0);
    }

    return array_merge($rows, ws_digest_sheet_read_rows(pg_dashboard_brief_perf_window($now), $orders_today, $orders_before));
}

/**
 * The new visitors of each day given, its first $hours hours, from the
 * hourly roll-up; null without it, or when it begins after the first day.
 *
 * @param int[] $days  midnights
 * @param int   $hours 1-24
 * @return int[]|null in the order of $days
 */
function ws_digest_sheet_visits($days, $hours)
{
    if (!pg_schema_has('visitor_stats_hourly')) {
        return null;
    }

    $first = (string) db_value("SELECT MIN(stat_date) FROM visitor_stats_hourly");

    if (!ws_digest_sheet_days_kept($days, ($first !== '') ? (int) strtotime($first) : 0)) {
        return null;
    }

    $dates = array();

    foreach ($days as $day) {
        $dates[] = "'" . e(date('Y-m-d', $day)) . "'";
    }

    $found = (array) db_items("SELECT stat_date, SUM(new_visitors) AS visits FROM visitor_stats_hourly
        WHERE stat_date IN (" . implode(',', $dates) . ") AND stat_hour < " . (int) $hours . "
        GROUP BY stat_date");
    $by_date = array_column($found, 'visits', 'stat_date');
    $out = array();

    foreach ($days as $day) {
        $out[] = (int) ($by_date[date('Y-m-d', $day)] ?? 0);
    }

    return $out;
}

/**
 * The orders (not baskets) of each day given, its first $hours hours; null
 * when the shop's first order came after the first day.
 *
 * @param int[] $days  midnights
 * @param int   $hours 1-24
 * @return int[]|null in the order of $days
 */
function ws_digest_sheet_order_counts($days, $hours)
{
    $first = (int) db_value("SELECT order_date FROM orders WHERE status != 'incomplete' AND order_date > 0 ORDER BY order_date ASC LIMIT 1");

    if (!ws_digest_sheet_days_kept($days, $first)) {
        return null;
    }

    $sums = array();

    foreach (array_values($days) as $i => $day) {
        $end = ($hours >= 24) ? strtotime('+1 day', $day) : strtotime('+' . (int) $hours . ' hours', $day);
        $sums[] = "SUM(CASE WHEN order_date >= " . (int) $day . " AND order_date < " . (int) $end . " THEN 1 ELSE 0 END) AS d" . $i;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    $found = (array) db_item("SELECT " . implode(', ', $sums) . " FROM orders
        WHERE status != 'incomplete' AND order_date >= " . (int) min($days) . pg_order_own_sale_sql());
    $out = array();

    foreach (array_keys(array_values($days)) as $i) {
        $out[] = (int) ($found['d' . $i] ?? 0);
    }

    return $out;
}

/**
 * Is the assistant asked? Only when the sheet has a row; with no topic the
 * person may read, it is asked too, so its failure says why on the
 * Assistant card. Pure.
 *
 * @param string[] $topics ws_digest_sheet_topics()
 * @param array[]  $rows   ws_digest_sheet()
 * @return bool
 */
function ws_digest_sheet_asks($topics, $rows)
{
    return empty($topics) || !empty($rows);
}

/**
 * Marks today quiet in the ws_daily_digest row: the sheet had nothing, so
 * nothing is asked today and the Assistant card says so. The row is
 * written as stored, with only the mark changed, so its writer stays as
 * the administrator chose it (ws_digest_writer()).
 *
 * @param int $now
 * @return bool
 */
function ws_digest_sheet_mark_quiet($now)
{
    if (!pg_schema_has('config_text')) {
        return false;
    }

    $stored = json_decode((string) db_value("SELECT value FROM config_text WHERE name = '" . e(WS_DIGEST_SETTING) . "'"), true);

    if (!is_array($stored)) {
        return false;
    }

    $stored['quiet'] = date('Y-m-d', (int) $now);
    $ok = pg_config_text_save(WS_DIGEST_SETTING, json_encode($stored));
    ws_digest_config(true);

    return $ok;
}

/**
 * Is today marked quiet? Pure.
 *
 * @param array $digest ws_digest_config()
 * @param int   $now
 * @return bool
 */
function ws_digest_sheet_quiet($digest, $now)
{
    return ((string) ($digest['quiet'] ?? '') !== '') && ((string) $digest['quiet'] === date('Y-m-d', (int) $now));
}
