<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Look and mend: an assistant reads back what it made in a request, with
 * what a check found in it, and mends it. WS_LOOK_ROUNDS rounds a request,
 * whatever it made, counted apart from the request's own calls; a look that
 * finds nothing costs none, and none starts after the answer. The count
 * stands in the request's work file (assistant_talk_cards.php) under looks:
 *
 *   rounds  how many looks were followed by a mend
 *   things  what was looked at ("canvas:<file id>", "pages:0" for the pages
 *           a request changes, "pages:<page id>" for one of Claude's) => of
 *           (the kind), version, open (looked at, a mend may follow), found,
 *           old (the faults it had before the request touched it), mended
 *   last    the newest look: thing, of, found, mended, mend (a round is
 *           left for it), over (none is left), shown (its picture too)
 *
 * A fault is what the kind's own check gives (ws_canvas_check() for a
 * canvas, ws_design_look_check() for the pages of a design); this file counts
 * them and says them, and knows no kind but where its sentences come from
 * (ws_look_said()). Loaded by its callers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The rounds of look and mend a request gets. */
if (!defined('WS_LOOK_ROUNDS')) {
    define('WS_LOOK_ROUNDS', 2);
}

/** The model turns a round adds: to read the thing again and to mend it. */
if (!defined('WS_LOOK_TURNS')) {
    define('WS_LOOK_TURNS', 2);
}

/** The faults kept of a thing, and the things kept of a request. */
if (!defined('WS_LOOK_KEPT')) {
    define('WS_LOOK_KEPT', 30);
}

/* ---------------------------------------------------------------------------
   The count
   ------------------------------------------------------------------------ */

/**
 * A look at a thing just made or changed. A change that follows an open look
 * at it was that look's mend: one round. Pure.
 *
 * @param mixed   $looks   the work file's looks
 * @param string  $thing   "canvas:<file id>"
 * @param string  $of      the kind whose check found them: canvas or page
 * @param int     $version the thing's version now
 * @param array[] $found   its faults now
 * @param bool    $sees    its picture can be shown with this look
 * @param array[] $before  the faults it had before the request first touched
 *                         it: they are not the request's to mend
 * @return array looks
 */
function ws_look_taken($looks, $thing, $of, $version, $found, $sees, $before = array())
{
    $looks = is_array($looks) ? $looks : array();
    $rounds = (int) ($looks['rounds'] ?? 0);
    $things = (array) ($looks['things'] ?? array());
    $known = $things[$thing] ?? null;
    $old = $known ? (array) $known['old'] : array_slice(array_values(array_unique(array_map('ws_look_key', $before))), 0, WS_LOOK_KEPT);
    $found = array_slice(array_values(array_filter($found, function ($fault) use ($old) {
        return !in_array(ws_look_key($fault), $old, true);
    })), 0, WS_LOOK_KEPT);
    $mended = 0;

    if ($known && !empty($known['open'])) {
        $rounds++;
        $mended = max(0, count($known['found']) - count($found));
    }

    $room = ($rounds < WS_LOOK_ROUNDS);
    $shown = $room && $sees;

    // The newest stands last; the oldest go first.
    unset($things[$thing]);
    $things[$thing] = array('of' => $of, 'version' => (int) $version, 'open' => $room && ($found || $shown), 'found' => $found, 'old' => $old,
        'mended' => (int) ($known['mended'] ?? 0) + $mended);

    return array(
        'rounds' => $rounds,
        'things' => array_slice($things, -WS_LOOK_KEPT, null, true),
        'last'   => array('thing' => $thing, 'of' => $of, 'found' => $found, 'mended' => $mended, 'mend' => $room && (count($found) > 0), 'over' => !$room, 'shown' => $shown),
    );
}

/**
 * What tells one fault of a thing from another. Pure.
 *
 * @param array $fault
 * @return string
 */
function ws_look_key($fault)
{
    return implode('|', array($fault['kind'] ?? '', $fault['scene'] ?? '', $fault['layer'] ?? '', $fault['words'] ?? ''));
}

/**
 * The model turns the looks add to a request's own: those of each round
 * mended, and of the one that is open. Pure.
 *
 * @param mixed $looks
 * @return int
 */
function ws_look_turns($looks)
{
    $open = array_filter(array_column((array) ($looks['things'] ?? array()), 'open'));

    return WS_LOOK_TURNS * min(WS_LOOK_ROUNDS, (int) ($looks['rounds'] ?? 0) + ($open ? 1 : 0));
}

/**
 * Takes a look for a request and keeps its count.
 *
 * @param array         $row    the request (ws_ai_requests)
 * @param array         $state  by reference: look_turns, looked
 * @param string        $thing
 * @param string        $of
 * @param int           $version
 * @param array[]       $found
 * @param bool          $sees
 * @param callable|null $before gives the faults it had before; asked only
 *                              the first time the request touches it
 * @return array the look: ws_look_taken()'s last
 */
function ws_look_take($row, &$state, $thing, $of, $version, $found, $sees, $before = null)
{
    $id = (int) $row['id'];
    $known = isset(ws_talk_work_file($id)['looks']['things'][$thing]);
    $had = ($before && !$known) ? (array) call_user_func($before) : array();
    $looks = array();

    ws_talk_work_file_change($id, function ($file) use (&$looks, $thing, $of, $version, $found, $sees, $had) {
        $looks = ws_look_taken($file['looks'] ?? null, $thing, $of, $version, $found, $sees, $had);
        $file['looks'] = $looks;

        return $file;
    });

    // A count that could not be kept opens no round.
    if (!$looks || !isset(ws_talk_work_file($id)['looks'])) {
        return array('mend' => false, 'over' => true, 'shown' => false) + ws_look_taken(null, $thing, $of, $version, $found, false, $had)['last'];
    }

    $state['look_turns'] = ws_look_turns($looks);

    if (ws_look_lines($looks['last'], 0)) {
        $state['looked'] = 1;
    }

    return $looks['last'];
}

/* ---------------------------------------------------------------------------
   The work list
   ------------------------------------------------------------------------ */

/**
 * The lines a look leaves on a work list, after the call that made or
 * changed the thing: what was mended, then the look. None for a look at
 * which nobody saw a picture and that found nothing. Pure.
 *
 * @param array $look ws_look_taken()'s last
 * @param int   $now
 * @return array[] tool (mend or look), ok, report, at, n; a look's of,
 *                 found, over
 */
function ws_look_lines($look, $now)
{
    $lines = array();

    if ($look['mended'] > 0) {
        $lines[] = array('tool' => 'mend', 'ok' => true, 'report' => '', 'at' => (int) $now, 'n' => (int) $look['mended']);
    }

    if ($look['found'] || $look['shown'] || $lines) {
        $lines[] = array('tool' => 'look', 'ok' => true, 'report' => '', 'at' => (int) $now, 'n' => count($look['found']), 'of' => $look['of'],
            'found' => array_slice($look['found'], 0, 3), 'over' => !empty($look['over']));
    }

    return $lines;
}

/**
 * The lines of the look a tool call took, for a list that keeps calls:
 * empty when the call took none. A look the assistant asked for itself
 * (looked 2) says that it found nothing too.
 *
 * @param int   $request_id
 * @param mixed $result what the tool answered
 * @param int   $now
 * @return array[]
 */
function ws_look_lines_after($request_id, $result, $now)
{
    $look = (is_array($result) && isset($result['looked'])) ? (ws_talk_work_file($request_id)['looks']['last'] ?? null) : null;

    if (!is_array($look)) {
        return array();
    }

    if ((int) $result['looked'] === 2) {
        $look['shown'] = true;
    }

    return ws_look_lines($look, $now);
}

/**
 * A mend's or a look's line as a screen draws it. Pure but for lang().
 *
 * @param array $line ws_look_lines(); tokens, what reading it cost
 * @return array text, ok, note, warn (quietly: rounds used up, faults left)
 */
function ws_look_row($line)
{
    $n = (int) ($line['n'] ?? 0);

    if (($line['tool'] ?? '') === 'mend') {
        return array('text' => ($n === 1) ? lang('Mended 1 thing') : lang(array('string' => 'Mended {var:1} things', 'vars' => array($n))), 'ok' => true, 'note' => '', 'warn' => false);
    }

    $left = !empty($line['over']) && ($n > 0);
    $said = $n ? ws_look_said((string) ($line['of'] ?? ''), (array) ($line['found'] ?? array()), $n) : lang('Nothing to mend');
    $tokens = (int) ($line['tokens'] ?? 0);

    return array(
        'text' => $left ? (($n === 1) ? lang('Looked twice; 1 thing left') : lang(array('string' => 'Looked twice; {var:1} things left', 'vars' => array($n)))) : lang('Looked at the result'),
        'ok'   => true,
        'note' => $said . (($tokens > 0) ? ' · ' . lang(array('string' => '{var:1} tokens', 'vars' => array(pg_format_number($tokens, 0)))) : ''),
        'warn' => $left,
    );
}

/**
 * Faults in a few words, by their kind's own sentences. Pure but for lang().
 *
 * @param string  $of    canvas or page
 * @param array[] $found
 * @param int     $n     how many there are, the ones not given counted
 * @return string
 */
function ws_look_said($of, $found, $n)
{
    $lines = array();

    if ($of === 'canvas') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_check_lines.php');
        $lines = ws_canvas_check_lines(array_slice($found, 0, 3));
    } elseif ($of === 'page') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/design_look.php');
        $lines = ws_design_look_lines(array_slice($found, 0, 3));
    }

    if ($n > count($lines)) {
        $lines[] = lang(array('string' => 'And {var:1} more.', 'vars' => array($n - count($lines))));
    }

    return implode(' ', $lines);
}

/**
 * Writes on the newest look's line what the call that read it cost. The
 * request's own count has these tokens already (ws_ai_usage_add()).
 *
 * @param array $row
 * @param int   $tokens
 * @return void
 */
function ws_look_cost($row, $tokens)
{
    if ($tokens <= 0) {
        return;
    }

    $cost = function ($work) use ($tokens) {
        for ($i = count((array) ($work['lines'] ?? array())) - 1; $i >= 0; $i--) {
            if (($work['lines'][$i]['tool'] ?? '') === 'look') {
                $work['lines'][$i]['tokens'] = (int) $tokens;
                break;
            }
        }

        return $work;
    };

    // A Studio's request keeps its list in a file of its own.
    if (((int) ($row['page_id'] ?? 0) > 0) && ws_design_ai() && pg_design_ai_is_design_request($row)) {
        pg_design_ai_work_change((int) $row['id'], $cost);
    } else {
        ws_talk_work_file_change((int) $row['id'], $cost);
    }
}

/* ---------------------------------------------------------------------------
   Under the answer
   ------------------------------------------------------------------------ */

/**
 * What the looks left open of a thing, for its card: '' when they left
 * nothing, or when it was changed since. Pure but for lang().
 *
 * @param mixed  $looks
 * @param string $thing
 * @param int    $version the thing's version now
 * @return string
 */
function ws_look_left($looks, $thing, $version)
{
    $known = $looks['things'][$thing] ?? null;

    if (!is_array($known) || empty($known['found']) || ((int) $known['version'] !== (int) $version)) {
        return '';
    }

    return ws_look_said((string) $known['of'], $known['found'], count($known['found']));
}

/**
 * The looks of a request in one or two rows, where its work list is not
 * drawn (a channel, a task): what was mended and what is left. Pure but for
 * lang().
 *
 * @param mixed $looks
 * @return array[] ws_look_row()'s
 */
function ws_look_summary($looks)
{
    $things = is_array($looks) ? (array) ($looks['things'] ?? array()) : array();
    $mended = (int) array_sum(array_column($things, 'mended'));
    $rows = array();
    $left = array();
    $of = '';

    foreach ($things as $thing) {
        $left = array_merge($left, $thing['found']);
        $of = $thing['found'] ? (string) $thing['of'] : $of;
    }

    if ($mended > 0) {
        $rows[] = ws_look_row(array('tool' => 'mend', 'n' => $mended));
    }

    if ($left) {
        $row = ws_look_row(array('tool' => 'look', 'n' => count($left), 'of' => $of, 'found' => $left, 'over' => ((int) ($looks['rounds'] ?? 0) >= WS_LOOK_ROUNDS)));
        $rows[] = array('warn' => true) + $row;
    }

    return $rows;
}
