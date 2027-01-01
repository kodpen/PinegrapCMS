<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a change's write has to say beside the change ("5 units
 * went to order 1042"), and who reads it: each sentence by the right of the
 * record it names, asked by the functions that hide a card's values
 * (ws_change_right_held(), ws_change_right_narrowed(), ws_change_sees()).
 *
 * A writer answers its sentences as notice or told, and beside them
 * `kinds`: sentence => kind of record it names => the record (0 for none in
 * particular). They are kept once with the change, in its snapshot, and in
 * no message's text: the card, the answer of the press and the API's read
 * them there, each for its own reader. A sentence without a kind is read by
 * the person the change was written for alone. Where one is held back, a
 * line that names nothing stands in its place.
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
 * The kinds of record some sentences of one write name. Pure.
 *
 * @param string|string[] $lines sentences, or a notice with one on each line
 * @param array           $kinds kind (ws_record_kinds(), else
 *                               ws_change_types()) => record id, 0 for no
 *                               record in particular; every one is asked
 * @return array sentence => kinds, as a writer answers it in `kinds`
 */
function ws_change_said_kinds($lines, $kinds)
{
    $out = array();

    foreach (is_array($lines) ? $lines : explode("\n", (string) $lines) as $line) {
        $line = trim((string) $line);

        if ($line !== '') {
            $out[$line] = array_map('intval', $kinds);
        }
    }

    return $out;
}

/**
 * A writer's sentences for who reads the change, as plain text, with the
 * kinds they name. Pure.
 *
 * @param array[] $groups list of kinds, sentences (text or HTML; an empty one
 *                        is left out)
 * @return array told, kinds
 */
function ws_change_said_told($groups)
{
    $told = array();
    $kinds = array();

    foreach ($groups as $group) {
        $lines = array_values(array_filter(array_map(function ($line) {
            return trim(html_entity_decode(strip_tags((string) $line), ENT_QUOTES, 'UTF-8'));
        }, $group[1]), 'strlen'));
        $told = array_merge($told, $lines);
        $kinds += ws_change_said_kinds($lines, $group[0]);
    }

    return array('told' => $told, 'kinds' => $kinds);
}

/**
 * The sentences of a write as they are kept: each with its kinds, the
 * bookings a leave falls on with their link. Pure.
 *
 * @param string[]   $lines
 * @param array      $kinds    ws_change_said_kinds()
 * @param array|null $bookings text, label, url
 * @param string[]   $shown    those the card itself tells each of its readers
 * @return array[] text, and kinds, label, url, shown where there are any
 */
function ws_change_said_list($lines, $kinds, $bookings = null, $shown = array())
{
    $out = array();

    foreach (array_filter(array_unique(array_map('strval', (array) $lines)), 'strlen') as $line) {
        $one = array('text' => $line);

        if (is_array($bookings) && ($line === (string) $bookings['text'])) {
            $one += array('label' => (string) $bookings['label'], 'url' => (string) $bookings['url'], 'kinds' => array('booking' => 0));
        } elseif (!empty($kinds[trim($line)])) {
            $one['kinds'] = $kinds[trim($line)];
        }

        if (in_array($line, $shown, true)) {
            $one['shown'] = true;
        }

        $out[] = $one;
    }

    return $out;
}

/**
 * Keeps the sentences with their change, those of applying it and those of
 * undoing it apart. The person it was written for stays who it was as it was
 * applied.
 *
 * @param int     $change_id
 * @param int     $for  the person the change was written for
 * @param array[] $said ws_change_said_list()
 * @param string  $as   said | undo_said
 */
function ws_change_said_keep($change_id, $for, $said, $as = 'said')
{
    if (!$said) {
        return;
    }

    $held = (string) db_value("SELECT snapshot FROM ws_ai_changes WHERE id = '" . (int) $change_id . "'");
    $held = ($held === '') ? array() : json_decode($held, true);

    if (is_array($held)) {
        $for = array('said_for' => (int) $for);
        $new = array($as => $said) + (($as === 'undo_said') ? $held + $for : $for + $held);
        db_q("UPDATE ws_ai_changes SET snapshot = ? WHERE id = ?", array(json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR), (int) $change_id));
    }
}

/**
 * What one record's write had to say, onto the state of the bulk change it is
 * part of: ten sentences at most, one said of several records once. Pure.
 *
 * @param array  $state the card's snapshot
 * @param int    $for   the person the change is written for
 * @param array  $done  ws_change_write()'s: notice, told, kinds, bookings
 * @param string $head  the record's tag, '' for a sentence that names it
 * @return array the state with said and said_for, where there was something
 */
function ws_change_said_many($state, $for, $done, $head = '')
{
    $bookings = $done['bookings'] ?? null;
    $lines = array_merge(ws_change_notice_lines($done), (array) ($done['told'] ?? array()), ($bookings !== null) ? array($bookings['text']) : array());

    foreach (ws_change_said_list($lines, (array) ($done['kinds'] ?? array()), $bookings) as $said) {
        $said['text'] = (($head !== '') ? $head . ': ' : '') . $said['text'];

        if ((count($state['said'] ?? array()) < 10) && !in_array($said, $state['said'] ?? array(), true)) {
            $state['said'][] = $said;
            $state['said_for'] = (int) $for;
        }
    }

    return $state;
}

/**
 * Whether a reader may read a record of a kind: its right, and for a kind
 * whose right is narrowed, or that has none, the record itself. An
 * application needs the scope that reads the kind too.
 *
 * @param array         $viewer
 * @param string        $kind
 * @param int           $id     0 for no record in particular
 * @param string[]|null $scopes ws_change_reader_scopes()
 * @return bool
 */
function ws_change_said_held($viewer, $kind, $id, $scopes = null)
{
    $tag = ws_record_kinds()[(string) $kind] ?? null;
    $type = (($tag !== null) && ($tag['change'] !== '')) ? $tag['change'] : (string) $kind;
    $own = ws_change_types()[$type] ?? null;

    if (($tag === null) && ($own === null)) {
        return false;
    }

    if ($scopes !== null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');

        if (!in_array(($tag !== null) ? $tag['scope'] : ws_change_own_scope($own), $scopes, true)) {
            return false;
        }
    }

    return ws_change_sees($viewer, $type, ($tag !== null) ? $tag['right'] : $own['right'],
        array('record_type' => $type, 'record_id' => (int) $id, 'requested_by' => 0, 'fields' => '', 'action' => 'update'));
}

/**
 * Whether a reader reads what a written row of a card of many orders made
 * (bulk_work.php): the person who asked, who alone applies it, reads it
 * whole, anybody else by the right of every record it names, an application
 * by its scopes too. A row's refusal is no such sentence.
 *
 * @param array         $viewer
 * @param array         $went   the row as the card keeps it: state, words, and
 *                              the kinds they name (ws_change_said_kinds())
 * @param bool          $own    asked for by this reader
 * @param string[]|null $scopes ws_change_reader_scopes()
 * @return bool
 */
function ws_change_said_row($viewer, $went, $own, $scopes = null)
{
    if (((string) ($went[0] ?? '') !== 'done') || ((string) ($went[1] ?? '') === '') || ($own && ($scopes === null))) {
        return true;
    }

    $kinds = (array) ($went[2] ?? array());
    $reads = (bool) $kinds;

    foreach ($kinds as $kind => $id) {
        $reads = $reads && ws_change_said_held($viewer, $kind, $id, $scopes);
    }

    return $reads;
}

/**
 * The kept sentences this reader reads, and whether one was held back.
 *
 * @param array         $viewer
 * @param array         $row    ws_ai_changes
 * @param string[]|null $scopes ws_change_reader_scopes()
 * @param string        $as     said | undo_said
 * @return array lines (text, label, url, shown), held (one was held back),
 *               lacks (one the card does not tell itself), own (written for
 *               this reader), for (the person it was written for, 0 where that is
 *               the Site keeper or nobody)
 */
function ws_change_said_read($viewer, $row, $scopes = null, $as = 'said')
{
    $kept = json_decode((string) ($row['snapshot'] ?? ''), true);
    $kept = is_array($kept) ? $kept : array();
    $for = (int) ($kept['said_for'] ?? 0);
    $own = ($for > 0) && ($for === (int) $viewer['id']);
    $lines = array();
    $held = false;
    $lacks = false;
    $sees = null;

    foreach ((array) ($kept[$as] ?? array()) as $one) {
        // A bulk change of an earlier version: its decision holds the words.
        if (!is_array($one)) {
            continue;
        }

        $kinds = (array) ($one['kinds'] ?? array());
        $reads = $own && ($scopes === null);

        if (!$reads && $kinds) {
            $sees = ($sees === null) ? ws_change_values_read($viewer, $row) : $sees;
            $reads = $sees || $own;

            foreach ($kinds as $kind => $id) {
                $reads = $reads && ws_change_said_held($viewer, $kind, $id, $scopes);
            }
        }

        if ($reads) {
            // A change of many heads each sentence with its record's tag.
            $one['text'] = (strpos((string) $one['text'], '<#') === false) ? (string) $one['text'] : ws_plain_text($viewer, (string) $one['text']);
            $lines[] = array_diff_key($one, array('kinds' => 1));
        } else {
            $held = true;
            $lacks = $lacks || empty($one['shown']);
        }
    }

    return array('lines' => $lines, 'held' => $held, 'lacks' => $lacks, 'own' => $own, 'for' => (($for > 0) && !pg_user_id_is_keeper($for)) ? $for : 0);
}

/**
 * The line that stands in place of what a reader is not given. Pure but for
 * lang().
 *
 * @param int    $for ws_change_said_read()'s for
 * @param bool   $job whether the change is a job's, whose row that person reads
 * @param string $as  said | undo_said
 * @return string
 */
function ws_change_said_line($for, $job, $as = 'said')
{
    if ($as === 'undo_said') {
        return ((int) $for > 0) ? lang('The change was undone. The person it was written for sees the details on its card.') : lang('The change was undone.');
    }

    if ((int) $for <= 0) {
        return lang('The change was applied.');
    }

    return $job ? lang('The change was applied. The person the job runs for sees the details in the job\'s row.')
        : lang('The change was applied. The person it was written for sees the details on its card.');
}

/**
 * Of the lines of a card, those that name nothing. Pure but for lang().
 *
 * @param array[] $lines ws_change_said_card()
 * @return array[]
 */
function ws_change_said_general($lines)
{
    $general = array(ws_change_said_line(1, true), ws_change_said_line(0, true), ws_change_said_line(1, true, 'undo_said'), ws_change_said_line(0, true, 'undo_said'));

    return array_values(array_filter($lines, function ($one) use ($general) {
        return in_array($one['text'], $general, true);
    }));
}

/**
 * What stands on the card of a change for this reader: once it is applied
 * what applying it said, once it is undone what undoing it did.
 *
 * @param array    $viewer
 * @param array    $row   ws_ai_changes
 * @param string[] $there what else the card says already
 * @param bool     $whole for a job's row, which says none of it itself
 * @return array[] text, label, url
 */
function ws_change_said_card($viewer, $row, $there = array(), $whole = false)
{
    $as = array('applied' => 'said', 'undone' => 'undo_said')[(string) ($row['status'] ?? '')] ?? '';

    if (($as === '') || (strpos((string) ($row['snapshot'] ?? ''), '"' . $as . '":') === false)) {
        return array();
    }

    $read = ws_change_said_read($viewer, $row, null, $as);
    $lines = array_values(array_filter($read['lines'], function ($one) use ($there, $whole) {
        return ($whole || empty($one['shown'])) && !in_array($one['text'], $there, true);
    }));

    if ($whole ? $read['held'] : $read['lacks']) {
        $lines[] = array('text' => ws_change_said_line($read['for'], (int) ($row['assist_job_id'] ?? 0) > 0, $as));
    }

    return $lines;
}

/**
 * What the card says of itself, which its sentences do not repeat: what was
 * chosen, what was found after it, an account's other ways in. Pure.
 *
 * @param array $card a change as ws_changes_map() or ws_talk_change_card() gives it
 * @return string[]
 */
function ws_change_said_there($card)
{
    return array_merge((array) ($card['chosen'] ?? array()), (array) ($card['found']['lines'] ?? array()), array_column((array) ($card['ways_in']['pieces'] ?? array()), 'text'));
}

/**
 * The cards of ws_changes_map() with what their writes said (`beside`), each
 * for this reader.
 *
 * @param array   $viewer
 * @param array[] $rows ws_ai_changes
 * @param array   $map  ws_changes_map()
 * @return array
 */
function ws_change_said_told_cards($viewer, $rows, $map)
{
    $rows = array_column(array_filter($rows, function ($row) {
        return strpos((string) ($row['snapshot'] ?? ''), 'said":') !== false;
    }), null, 'id');

    foreach ($rows ? $map : array() as $key => $cards) {
        foreach ($cards as $at => $card) {
            $said = isset($rows[(int) ($card['id'] ?? 0)]) ? ws_change_said_card($viewer, $rows[(int) $card['id']], ws_change_said_there($card)) : array();

            if ($said) {
                $map[$key][$at]['beside'] = $said;
            }
        }
    }

    return $map;
}

/**
 * The answer of a press with what this reader may read of what the write
 * said. A person the change was written for reads it whole. Whoever wrote it
 * for another gets the line also where the write said nothing: the answer
 * does not tell that there was something.
 *
 * @param array         $viewer
 * @param array         $done   ws_change_apply()'s or ws_agent_change_undo()'s
 * @param array|null    $row    ws_ai_changes as it is now
 * @param string[]|null $scopes ws_change_reader_scopes()
 * @param string        $as     said | undo_said
 * @return array the answer: warnings, bookings
 */
function ws_change_said_answer($viewer, $done, $row, $scopes = null, $as = 'said')
{
    if (empty($done['ok']) || !empty($done['waiting']) || !is_array($row)) {
        return $done;
    }

    // A bulk change is only started by the press: it may still be written, or
    // may have written nothing.
    if (($as === 'said') && empty($done['warnings']) && ((string) ($row['status'] ?? '') !== 'applied')) {
        return $done;
    }

    $read = ws_change_said_read($viewer, $row, $scopes, $as);
    // What could not be kept with the change is of no known kind.
    $unkept = !$read['lines'] && !$read['held'] && !empty($done['warnings']);

    if ($unkept && ($scopes === null) && ((int) ($row['decided_by'] ?? 0) === (int) $viewer['id']) && ((int) ($row['assist_job_id'] ?? 0) <= 0)) {
        return $done;
    }

    $warnings = array_column($read['lines'], 'text');
    $another = !$read['own'] && ($as === 'said') && ((int) ($row['assist_job_id'] ?? 0) > 0);

    if ($read['held'] || $unkept || ($another && !$warnings)) {
        $warnings[] = ws_change_said_line($read['for'], (int) ($row['assist_job_id'] ?? 0) > 0, $as);
    }

    $linked = array_values(array_filter($read['lines'], function ($one) {
        return isset($one['url']);
    }));

    return array('warnings' => $warnings, 'bookings' => $linked ? $linked[0] : null) + $done;
}

/**
 * The sentences of a write made with no card to keep them on (the record
 * drawer), for the person who made it: by their own rights, one line in
 * place of the others.
 *
 * @param array    $viewer
 * @param string[] $lines
 * @param array    $kinds ws_change_said_kinds()
 * @return string[]
 */
function ws_change_said_own($viewer, $lines, $kinds)
{
    $out = array();
    $held = false;

    foreach (array_unique($lines) as $line) {
        $reads = !empty($kinds[trim($line)]);

        foreach ($kinds[trim($line)] ?? array() as $kind => $id) {
            $reads = $reads && ws_change_said_held($viewer, $kind, $id);
        }

        if ($reads) {
            $out[] = $line;
        } else {
            $held = true;
        }
    }

    return $held ? array_merge($out, array(ws_change_said_line(0, false))) : $out;
}
