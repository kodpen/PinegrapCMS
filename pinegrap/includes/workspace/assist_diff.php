<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the difference drawer of an assistant's proposal: "See the
 * difference" on a proposal row of the work card (assist_card.php). The
 * drawer is drawn on the server for the reader, from the change, the job's
 * log and the record: its head (the record, its kind, address and last
 * edit, the proposal's place among the card's proposals), a tab for each
 * changed field, the value on the site now beside the proposed one with
 * the changed words marked, the reason, where the assistant looked and the
 * rule it followed, and the foot (Approve and apply, Edit, Dismiss, Open
 * the record).
 *
 * Edit lets a person who may approve the proposal change a proposed value
 * while it waits: the value is checked as the proposal was and kept on the
 * change, and the job's log gets an edited line, so the card's row says
 * the change was edited once it is approved.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The words one side may hold before the middle of a long text is laid
// against the other as one block: the comparison grows with the product of
// the two sides' word counts.
define('WS_ASSIST_DIFF_CELLS', 4000000);

/**
 * A text cut into words and the spaces between them, each a token of its
 * own, so the marks fall on words and the spaces keep their place. Pure.
 *
 * @param string $text
 * @return string[]
 */
function ws_assist_diff_tokens($text)
{
    $tokens = preg_split('/(\s+)/u', (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

    return is_array($tokens) ? $tokens : array((string) $text);
}

/**
 * Adds a token to a side's segments, joining it to the segment before when
 * both are of the same kind. Pure.
 *
 * @param array[] $segments
 * @param string  $kind  same | del | ins
 * @param string  $text
 * @return array[]
 */
function ws_assist_diff_push($segments, $kind, $text)
{
    $last = count($segments) - 1;

    if (($last >= 0) && ($segments[$last]['kind'] === $kind)) {
        $segments[$last]['text'] .= $text;
    } else {
        $segments[] = array('kind' => $kind, 'text' => $text);
    }

    return $segments;
}

/**
 * The words that changed between the value on the site and the proposed
 * one: each side as segments (kind same, del on the site's side, ins on
 * the proposal's), and how many changed places there are. Spaces only
 * between two changed words are marked with them. A long text keeps the
 * words both ends share and lays its middle against the other side's as
 * one block when it is too long to compare word by word. Pure.
 *
 * @param string $from
 * @param string $to
 * @return array from (segments), to (segments), count
 */
function ws_assist_diff_words($from, $to)
{
    $a = ws_assist_diff_tokens($from);
    $b = ws_assist_diff_tokens($to);
    $head = 0;

    while (($head < count($a)) && ($head < count($b)) && ($a[$head] === $b[$head])) {
        $head++;
    }

    $tail = 0;

    while (($tail < count($a) - $head) && ($tail < count($b) - $head) && ($a[count($a) - 1 - $tail] === $b[count($b) - 1 - $tail])) {
        $tail++;
    }

    $mid_a = array_slice($a, $head, count($a) - $head - $tail);
    $mid_b = array_slice($b, $head, count($b) - $head - $tail);
    $ops = array();

    if (count($mid_a) * count($mid_b) > WS_ASSIST_DIFF_CELLS) {
        foreach ($mid_a as $token) {
            $ops[] = array('del', $token);
        }

        foreach ($mid_b as $token) {
            $ops[] = array('ins', $token);
        }
    } else {
        $ops = ws_assist_diff_ops($mid_a, $mid_b);
    }

    $all = array();

    foreach (array_slice($a, 0, $head) as $token) {
        $all[] = array('same', $token);
    }

    $all = array_merge($all, $ops);

    foreach (array_slice($a, count($a) - $tail) as $token) {
        $all[] = array('same', $token);
    }

    $all = ws_assist_diff_spaces($all);
    $out = array('from' => array(), 'to' => array(), 'count' => 0);
    $open = false;

    foreach ($all as $op) {
        if ($op[0] !== 'ins') {
            $out['from'] = ws_assist_diff_push($out['from'], $op[0], $op[1]);
        }

        if ($op[0] !== 'del') {
            $out['to'] = ws_assist_diff_push($out['to'], $op[0], $op[1]);
        }

        // A changed place is a run of changed words, whatever its side.
        if (($op[0] !== 'same') && !$open) {
            $out['count']++;
        }

        $open = ($op[0] !== 'same');
    }

    return $out;
}

/**
 * The steps from one list of tokens to the other by their longest common
 * part: same, del and ins in reading order, a removal before the insertion
 * that takes its place. Pure.
 *
 * @param string[] $a
 * @param string[] $b
 * @return array[] each array(kind, token)
 */
function ws_assist_diff_ops($a, $b)
{
    $n = count($a);
    $m = count($b);
    $length = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));

    for ($i = $n - 1; $i >= 0; $i--) {
        for ($j = $m - 1; $j >= 0; $j--) {
            $length[$i][$j] = ($a[$i] === $b[$j]) ? $length[$i + 1][$j + 1] + 1 : max($length[$i + 1][$j], $length[$i][$j + 1]);
        }
    }

    $ops = array();
    $i = 0;
    $j = 0;

    while (($i < $n) || ($j < $m)) {
        if (($i < $n) && ($j < $m) && ($a[$i] === $b[$j])) {
            $ops[] = array('same', $a[$i]);
            $i++;
            $j++;
        } elseif (($i < $n) && (($j >= $m) || ($length[$i + 1][$j] >= $length[$i][$j + 1]))) {
            $ops[] = array('del', $a[$i]);
            $i++;
        } else {
            $ops[] = array('ins', $b[$j]);
            $j++;
        }
    }

    return $ops;
}

/**
 * A space kept by both sides between two changed words joins their marks,
 * so "89,90 TL" changed to "104,90 TL" is one place, not two; the removed
 * words come before the inserted ones of a place. Pure.
 *
 * @param array[] $ops
 * @return array[]
 */
function ws_assist_diff_spaces($ops)
{
    $count = count($ops);

    for ($i = 1; $i < $count - 1; $i++) {
        if (($ops[$i][0] === 'same') && (trim($ops[$i][1]) === '') && ($ops[$i - 1][0] !== 'same') && ($ops[$i + 1][0] !== 'same')) {
            $ops[$i] = array('both', $ops[$i][1]);
        }
    }

    // Each run of changed tokens: its removed words, then its inserted ones.
    $out = array();
    $run = array('del' => array(), 'ins' => array());
    $flush = function () use (&$out, &$run) {
        foreach ($run['del'] as $token) {
            $out[] = array('del', $token);
        }

        foreach ($run['ins'] as $token) {
            $out[] = array('ins', $token);
        }

        $run = array('del' => array(), 'ins' => array());
    };

    foreach ($ops as $op) {
        if ($op[0] === 'same') {
            $flush();
            $out[] = $op;
            continue;
        }

        if ($op[0] === 'both') {
            $run['del'][] = $op[1];
            $run['ins'][] = $op[1];
            continue;
        }

        $run[$op[0]][] = $op[1];
    }

    $flush();

    return $out;
}
