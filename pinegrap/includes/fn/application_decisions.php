<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// An application programme's decisions: accepted, rejected or waitlisted,
// one by one or for the ticked rows; a declined acceptance and the call of
// the next on the waitlist; the decision e-mails from the programme's texts
// with the person's ^^fields^^, previewed with their counts and sent only on
// a press; and the result shown to the submitter once mailed. Loaded with
// require_once by the programme's screen and the form item view.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_ranking.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_repeats.php');

/**
 * The stored decision of a word: accepted 1, rejected 2, waitlisted 3,
 * declined 4; anything else 0 (none).
 *
 * @param mixed $word
 * @return int
 */
function pg_application_decision_code($word)
{
    $codes = array('accepted' => 1, 'rejected' => 2, 'waitlisted' => 3, 'declined' => 4);

    return (is_string($word) && isset($codes[$word])) ? $codes[$word] : 0;
}

/**
 * The word of a stored decision; '' for none or an unknown one.
 *
 * @param mixed $code
 * @return string
 */
function pg_application_decision_key($code)
{
    $keys = array(1 => 'accepted', 2 => 'rejected', 3 => 'waitlisted', 4 => 'declined');

    return $keys[(int) $code] ?? '';
}

/**
 * Whether an entry's decision may change from one to another: to none or
 * one of the three from anything but declined; declined only after an
 * acceptance. A declined place is filled from the waitlist, never handed
 * back by a change of decision.
 *
 * @param int $from
 * @param int $to
 * @return bool
 */
function pg_application_decision_allowed($from, $to)
{
    $from = (int) $from;
    $to = (int) $to;

    if (($from === $to) || ($to < 0) || ($to > 4) || ($from === 4)) {
        return false;
    }

    return ($to !== 4) || ($from === 1);
}

/**
 * The waitlisted entry called when a place in a category is declined: of the
 * category's waitlisted entries, the one of the latest round (it got
 * furthest), then the highest score by the score that ranks, then the
 * earliest entry.
 *
 * @param array  $entries  entry id => array('category', 'decision', 'round',
 *                         'score_raw', 'score_adjusted') (scores times 100)
 * @param string $category
 * @param string $rank_by  'raw' or 'corrected'
 * @return int the entry id; 0 when nobody waits
 */
function pg_application_waitlist_next(array $entries, $category, $rank_by)
{
    $column = ($rank_by === 'corrected') ? 'score_adjusted' : 'score_raw';
    $best = 0;
    $best_key = null;

    foreach ($entries as $id => $entry) {
        if (((int) $entry['decision'] !== 3) || ((string) $entry['category'] !== (string) $category)) {
            continue;
        }

        $key = array((int) $entry['round'], (int) $entry[$column], -(int) $id);

        if (($best_key === null) || ($key > $best_key)) {
            $best = (int) $id;
            $best_key = $key;
        }
    }

    return $best;
}

/**
 * Takes the next on the waitlist for a freed place. One taken for another
 * place between the read and the write leaves this place to the one after:
 * two entries declined at the same moment call two. Pure but for $claim.
 *
 * @param array    $entries  as pg_application_waitlist_next()
 * @param string   $category
 * @param string   $rank_by  'raw' or 'corrected'
 * @param callable $claim    fn(int $id): whether the entry was still waiting and is accepted now
 * @return int the entry id; 0 when nobody waits
 */
function pg_application_waitlist_take(array $entries, $category, $rank_by, callable $claim)
{
    while (($next = pg_application_waitlist_next($entries, $category, $rank_by)) !== 0) {
        if ($claim($next)) {
            return $next;
        }

        unset($entries[$next]);
    }

    return 0;
}

/**
 * The decision e-mails waiting to go, per decision: how many can be sent,
 * how many have no e-mail address, and whether the programme's text for it
 * is written (a subject and a text).
 *
 * @param array $rows  each array('decision', 'mailed_at', 'email')
 * @param array $texts the programme's texts
 * @return array 'accepted'|'rejected'|'waitlisted' => array('send',
 *               'no_address', 'written')
 */
function pg_application_mail_counts(array $rows, array $texts)
{
    $counts = array();

    foreach (array('accepted', 'rejected', 'waitlisted') as $key) {
        $text = $texts[$key] ?? array();
        $counts[$key] = array('send' => 0, 'no_address' => 0, 'written' => (($text['subject'] ?? '') !== '') && (($text['body'] ?? '') !== ''));
    }

    foreach ($rows as $row) {
        $key = pg_application_decision_key($row['decision']);

        if (!isset($counts[$key]) || ((int) $row['mailed_at'] > 0)) {
            continue;
        }

        $counts[$key][((string) $row['email'] !== '') ? 'send' : 'no_address']++;
    }

    return $counts;
}

/**
 * How many decision e-mails a press would send: those with an address of the
 * decisions whose text is written.
 *
 * @param array $counts pg_application_mail_counts()
 * @return int
 */
function pg_application_mail_sendable(array $counts)
{
    $total = 0;

    foreach ($counts as $count) {
        $total += $count['written'] ? $count['send'] : 0;
    }

    return $total;
}

/**
 * Whether the submitter sees an entry's result: a decision that was mailed.
 *
 * @param int $decision
 * @param int $mailed_at
 * @return bool
 */
function pg_application_result_visible($decision, $mailed_at)
{
    return ((int) $decision >= 1) && ((int) $decision <= 4) && ((int) $mailed_at > 0);
}

/**
 * The posted entry ids that belong to the list on the screen, each once.
 *
 * @param mixed $posted
 * @param array $allowed entry id => anything
 * @return array of int
 */
function pg_application_posted_ids($posted, array $allowed)
{
    $ids = array();

    foreach (is_array($posted) ? $posted : array() as $value) {
        if ((is_string($value) || is_int($value)) && preg_match('/^[0-9]{1,10}$/', (string) $value) && isset($allowed[(int) $value])) {
            $ids[(int) $value] = (int) $value;
        }
    }

    return array_values($ids);
}

/**
 * The changes of "Save the chosen decisions": each row's chosen decision
 * where it differs from the one the screen showed, grouped by decision. A
 * row whose stored decision is no longer the one shown was changed by
 * someone else after the screen was drawn and is left as it is, so a save
 * from an older screen never puts back the decision it showed.
 *
 * @param mixed $posted entry id => word ('none', 'accepted', ...)
 * @param mixed $shown  entry id => the decision code the screen showed
 * @param array $listed pg_application_decision_rows(), entry id => row
 * @return array decision code => list of entry ids
 */
function pg_application_decision_changes($posted, $shown, array $listed)
{
    $changes = array();
    $shown = is_array($shown) ? $shown : array();

    foreach (is_array($posted) ? $posted : array() as $id => $word) {
        $id = (int) $id;
        $code = ($word === 'none') ? 0 : pg_application_decision_code($word);
        $was = $shown[$id] ?? null;

        if (!isset($listed[$id]) || (($code === 0) && ($word !== 'none')) || !is_string($was) || (preg_match('/^[0-4]$/', $was) !== 1)) {
            continue;
        }

        if (($code === (int) $was) || ((int) $listed[$id]['decision'] !== (int) $was)) {
            continue;
        }

        $changes[$code][] = $id;
    }

    // Declined (4) last: with the waitlist call on, a decline calls the next
    // waitlisted entry at once, so an entry waitlisted in the same save must
    // be recorded first.
    ksort($changes);

    return $changes;
}

/**
 * The ticked rows of Accept, Reject and Waitlist as the chosen decision of
 * each, for pg_application_decision_changes(). Pure.
 *
 * @param mixed $word    the button's decision
 * @param mixed $entries posted entry ids
 * @param array $listed  pg_application_decision_rows(), entry id => row
 * @return array entry id => word
 */
function pg_application_bulk_choice($word, $entries, array $listed)
{
    return (pg_application_decision_code($word) > 0) ? array_fill_keys(pg_application_posted_ids($entries, $listed), $word) : array();
}

/**
 * How many rows were left as they are because their decision changed after
 * the screen was drawn: rows given another decision here than the one shown
 * and than the one now stored. Pure.
 *
 * @param mixed $posted entry id => word
 * @param mixed $shown  entry id => the decision code the screen showed
 * @param array $listed pg_application_decision_rows(), entry id => row
 * @return int
 */
function pg_application_decision_overtaken($posted, $shown, array $listed)
{
    $count = 0;

    foreach (is_array($posted) ? $posted : array() as $id => $word) {
        $was = is_array($shown) ? ($shown[$id] ?? null) : null;

        if (!isset($listed[$id]) || !is_string($was) || (preg_match('/^[0-4]$/', $was) !== 1)) {
            continue;
        }

        $code = pg_application_decision_code($word);
        $now = (int) $listed[$id]['decision'];
        $count += (($code !== (int) $was) && ($now !== (int) $was) && ($now !== $code)) ? 1 : 0;
    }

    return $count;
}

/**
 * The condition of the entries a filter of the Decisions tab holds: the
 * current round's shortlist, the current round, or every round.
 *
 * @param array  $program decoded
 * @param string $filter  'shortlist', 'round' or 'all'
 * @param array  $search  pg_application_list_search_where(); empty for none
 * @return array array('sql', 'params'); reads application_entries and, with
 *               a search, forms
 */
function pg_application_decision_where(array $program, $filter, array $search = array())
{
    $where = 'application_entries.program_id = ? AND ' . pg_application_entry_counts_sql();
    $params = array((int) $program['id']);

    if ($filter !== 'all') {
        $where .= ' AND application_entries.round = ?';
        $params[] = max(1, (int) $program['round']);
    }

    if ($filter === 'shortlist') {
        // A decided entry stays in sight once the shortlist is cut again.
        $where .= ' AND (application_entries.shortlisted = 1 OR application_entries.decision > 0)';
    }

    if (($search['sql'] ?? '') !== '') {
        $where .= ' AND ' . $search['sql'];
        $params = array_merge($params, $search['params']);
    }

    return array('sql' => $where, 'params' => $params);
}

/**
 * How many entries a search finds within a filter of the Decisions tab.
 *
 * @param array  $program decoded
 * @param string $filter  'shortlist', 'round' or 'all'
 * @param array  $search  pg_application_list_search_where()
 * @return int
 */
function pg_application_decision_found(array $program, $filter, array $search)
{
    $where = pg_application_decision_where($program, $filter, $search);
    $rows = _pg_application_rows("SELECT COUNT(*) AS found FROM application_entries LEFT JOIN forms ON forms.id = application_entries.form_id WHERE " . $where['sql'], $where['params']);

    return $rows ? (int) $rows[0]['found'] : 0;
}

/**
 * The entries the Decisions tab lists, best first; each with its reference
 * code, the score that ranks (times 100) and its decision.
 *
 * @param array  $program decoded
 * @param string $filter  'shortlist', 'round' or 'all'
 * @param array  $part    which of them: 'search' (pg_application_list_search_where()),
 *                        'ids' (a list of entry ids), 'limit' with 'offset'; without it all
 * @return array entry id => row
 */
function pg_application_decision_rows(array $program, $filter, array $part = array())
{
    $round = max(1, (int) $program['round']);
    $rank_by = pg_application_round_settings($program['rounds'][$round - 1] ?? array())['rank_by'];
    $score = ($rank_by === 'corrected') ? 'application_entries.score_adjusted' : 'application_entries.score_raw';
    $where = pg_application_decision_where($program, $filter, $part['search'] ?? array());

    if (isset($part['ids'])) {
        // No entry has the number 0, so an empty list finds nothing.
        $where['sql'] .= ' AND application_entries.id IN (' . implode(',', array_map('intval', $part['ids'] ?: array(0))) . ')';
    }

    $limit = isset($part['limit']) ? ' LIMIT ' . max(0, (int) ($part['offset'] ?? 0)) . ', ' . max(1, (int) $part['limit']) : '';
    $rows = array();

    foreach (_pg_application_rows("SELECT application_entries.id, application_entries.form_id, application_entries.category, application_entries.round,
            application_entries.eligible, application_entries.shortlisted, application_entries.decision, application_entries.decided_at, application_entries.mailed_at,
            application_entries.score_raw, application_entries.score_adjusted, " . $score . " AS score, forms.reference_code
        FROM application_entries LEFT JOIN forms ON forms.id = application_entries.form_id
        WHERE " . $where['sql'] . "
        ORDER BY application_entries.round DESC, " . $score . " DESC, application_entries.id" . $limit, $where['params']) as $row) {
        foreach (array('id', 'form_id', 'round', 'eligible', 'shortlisted', 'decision', 'decided_at', 'mailed_at', 'score_raw', 'score_adjusted', 'score') as $column) {
            $row[$column] = (int) $row[$column];
        }

        $rows[$row['id']] = $row;
    }

    return $rows;
}

/**
 * Records a decision on entries of the programme, each where the change is
 * allowed (pg_application_decision_allowed()). A new decision waits for its
 * e-mail (mailed_at 0); declined keeps the mailed acceptance and, when the
 * programme calls the waitlist by itself, calls the next. Each change is an
 * audit_log line on the entry and is announced as application.decided.
 *
 * With $shown, a row is written only from the decision the screen showed:
 * pg_application_decision_changes() reads the whole list before the first
 * row is written, and a colleague's save can come in between.
 *
 * @param array $program  decoded
 * @param array $entry_ids
 * @param int   $decision 0 to 4
 * @param int   $user_id
 * @param array|null $shown entry id => the decision code the screen showed; null takes the stored one
 * @return array array('changed' => int, 'overtaken' => int, 'called' => list of entry ids)
 */
function pg_application_decide(array $program, array $entry_ids, $decision, $user_id, $shown = null)
{
    $decision = (int) $decision;
    $result = array('changed' => 0, 'overtaken' => 0, 'called' => array());

    foreach ($entry_ids as $entry_id) {
        $rows = _pg_application_rows("SELECT id, decision FROM application_entries WHERE id = ? AND program_id = ? AND " . pg_application_entry_counts_sql(), array((int) $entry_id, (int) $program['id']));

        if (!$rows) {
            continue;
        }

        $from = (int) $rows[0]['decision'];

        if (($shown !== null) && ((string) $from !== (string) ($shown[$entry_id] ?? ''))) {
            $result['overtaken'] += ($from !== $decision) ? 1 : 0;
            continue;
        }

        if (!pg_application_decision_allowed($from, $decision)) {
            continue;
        }

        $mailed = ($decision === 4) ? 'mailed_at' : '0';
        $ok = db_q("UPDATE application_entries SET decision = ?, decided_at = UNIX_TIMESTAMP(), decided_by = ?, mailed_at = " . $mailed . ", updated_at = UNIX_TIMESTAMP()
            WHERE id = ? AND decision = ?", array($decision, (int) $user_id, (int) $entry_id, $from));

        if (!$ok || (mysqli_affected_rows(db::$con) < 1)) {
            $result['overtaken'] += ($ok && ($shown !== null)) ? 1 : 0;
            continue;
        }

        $result['changed']++;
        pg_audit('decision', 'application_entry', (int) $entry_id, array('decision' => $from), array('decision' => $decision));
        $row = pg_application_event_row((int) $entry_id);

        if ($row !== null) {
            pg_announce('application.decided', pg_application_event_payload($row, $program) + array('previous_decision' => (pg_application_decision_key($from) !== '') ? pg_application_decision_key($from) : 'none'));
        }

        if (($decision === 4) && ((int) ($program['waitlist_auto'] ?? 0) === 1)) {
            $called = pg_application_waitlist_call($program, (int) $entry_id, $user_id);

            if ($called > 0) {
                $result['called'][] = $called;
            }
        }
    }

    return $result;
}

/**
 * Whether a declined entry's place was already given to the next on the
 * waitlist: its audit_log line waitlist_call.
 *
 * @param int $entry_id
 * @return bool
 */
function pg_application_waitlist_called($entry_id)
{
    return (int) db_value("SELECT COUNT(*) FROM audit_log WHERE entity_type = 'application_entry' AND entity_id = '" . (int) $entry_id . "' AND action = 'waitlist_call'") > 0;
}

/**
 * The name of the lock a declined entry's waitlist call runs under. GET_LOCK
 * names are server-wide, so the database name keeps two sites on one server
 * apart; at most 64 characters.
 *
 * @param int $declined_id
 * @return string
 */
function pg_application_waitlist_lock_name($declined_id)
{
    $database = defined('DB_DATABASE') ? (string) DB_DATABASE : '';

    return 'pg_app_waitlist_' . substr(md5($database), 0, 8) . '_' . (int) $declined_id;
}

/**
 * Gives a declined entry's place to the next on the waitlist of its
 * category (pg_application_waitlist_next()): accepted, its e-mail waiting
 * for the press. Once per declined entry; an audit_log line on both, and
 * application.decided for the called one.
 *
 * Two presses at the same moment (two managers, two tabs, or the automatic
 * call) would both pass the waitlist_call check, which is written only after
 * the accept, and accept two entries for one place: the check, the pick and
 * the accept run under the declined entry's lock.
 *
 * @param array $program  decoded
 * @param int   $declined_id
 * @param int   $user_id
 * @return int the called entry's id; 0 when nobody was called
 */
function pg_application_waitlist_call(array $program, $declined_id, $user_id)
{
    $lock = pg_application_waitlist_lock_name($declined_id);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 10)") !== 1) {
        return 0;
    }

    $called = pg_application_waitlist_call_locked($program, $declined_id, $user_id);
    db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

    return $called;
}

/**
 * pg_application_waitlist_call()'s work, run while its lock is held.
 *
 * @param array $program  decoded
 * @param int   $declined_id
 * @param int   $user_id
 * @return int the called entry's id; 0 when nobody was called
 */
function pg_application_waitlist_call_locked(array $program, $declined_id, $user_id)
{
    $declined = _pg_application_rows("SELECT id, category FROM application_entries WHERE id = ? AND program_id = ? AND decision = 4", array((int) $declined_id, (int) $program['id']));

    if (!$declined || pg_application_waitlist_called($declined_id)) {
        return 0;
    }

    $round = max(1, (int) $program['round']);
    $rank_by = pg_application_round_settings($program['rounds'][$round - 1] ?? array())['rank_by'];
    $waiting = array();

    foreach (_pg_application_rows("SELECT id, category, decision, round, score_raw, score_adjusted FROM application_entries WHERE program_id = ? AND decision = 3 AND category = ?", array((int) $program['id'], (string) $declined[0]['category'])) as $row) {
        $waiting[(int) $row['id']] = $row;
    }

    $next = pg_application_waitlist_take($waiting, (string) $declined[0]['category'], $rank_by, function ($id) use ($user_id) {
        return db_q("UPDATE application_entries SET decision = 1, decided_at = UNIX_TIMESTAMP(), decided_by = ?, mailed_at = 0, updated_at = UNIX_TIMESTAMP() WHERE id = ? AND decision = 3", array((int) $user_id, $id))
            && (mysqli_affected_rows(db::$con) > 0);
    });

    if ($next === 0) {
        return 0;
    }

    pg_audit('waitlist_call', 'application_entry', (int) $declined_id, array(), array('called' => $next));
    pg_audit('decision', 'application_entry', $next, array('decision' => 3), array('decision' => 1, 'called_for' => (int) $declined_id));
    $row = pg_application_event_row($next);

    if ($row !== null) {
        pg_announce('application.decided', pg_application_event_payload($row, $program) + array('previous_decision' => 'waitlisted'));
    }

    return $next;
}

/**
 * The entries whose decision e-mail waits, with the address it goes to.
 *
 * @param array      $program decoded
 * @param array|null $entries pg_application_repeat_rows() where the caller has read them
 * @return array list of array('id', 'form_id', 'decision', 'mailed_at', 'email')
 */
function pg_application_mail_queue(array $program, $entries = null)
{
    $rows = array();

    foreach (($entries === null) ? pg_application_repeat_rows($program) : $entries as $row) {
        if (!in_array($row['decision'], array(1, 2, 3), true) || ($row['mailed_at'] > 0)) {
            continue;
        }

        $email = trim($row['email']);
        $rows[] = array(
            'id' => $row['id'],
            'form_id' => $row['form_id'],
            'decision' => $row['decision'],
            'mailed_at' => $row['mailed_at'],
            'email' => validate_email_address($email) ? $email : '',
        );
    }

    return $rows;
}

/**
 * One decision e-mail: the programme's subject and text for the decision
 * with the entry's ^^fields^^ filled in, as plain text.
 *
 * @param array  $program decoded
 * @param string $key     'accepted', 'rejected' or 'waitlisted'
 * @param int    $form_id
 * @return array array('subject', 'body')
 */
function pg_application_mail_render(array $program, $key, $form_id)
{
    $text = $program['texts'][$key] ?? array();

    return array(
        'subject' => trim(get_variable_submitted_form_data_for_content((int) $program['page_id'], (int) $form_id, (string) ($text['subject'] ?? ''), false)),
        'body' => get_variable_submitted_form_data_for_content((int) $program['page_id'], (int) $form_id, (string) ($text['body'] ?? ''), false),
    );
}

/**
 * Sends the rows given, one e-mail each. A row is claimed first; one whose
 * e-mail went is recorded, one whose e-mail did not is released and waits
 * for the next press. A failure another try may mend (the mail server does
 * not answer) ends the run, so a press does not wait on that server once
 * per row; a row's own fault, such as an address the mailer refuses, does
 * not. Pure but for the callbacks, each given the row.
 *
 * @param array    $rows
 * @param callable $claim   bool: this press sends the row
 * @param callable $mail    array('sent', 'error', 'permanent')
 * @param callable $release
 * @param callable $record
 * @return array array('sent', 'failed', 'error') the counts and the first failure's reason
 */
function pg_application_mail_send_rows(array $rows, callable $claim, callable $mail, callable $release, callable $record)
{
    $outcome = array('sent' => 0, 'failed' => 0, 'error' => '');

    foreach ($rows as $row) {
        if (!$claim($row)) {
            continue;
        }

        $result = $mail($row);

        if ($result['sent']) {
            $record($row);
            $outcome['sent']++;

            continue;
        }

        $release($row);
        $outcome['failed']++;
        $outcome['error'] = ($outcome['error'] === '') ? (string) $result['error'] : $outcome['error'];

        if (!$result['permanent']) {
            break;
        }
    }

    return $outcome;
}

/**
 * The waiting rows a press can send: those with an address, of a decision
 * whose text is written. Pure.
 *
 * @param array $queue pg_application_mail_queue()
 * @param array $texts the programme's texts
 * @return array list of rows
 */
function pg_application_mail_sendable_rows(array $queue, array $texts)
{
    $counts = pg_application_mail_counts($queue, $texts);

    return array_values(array_filter($queue, function ($row) use ($counts) {
        return ($row['email'] !== '') && $counts[pg_application_decision_key($row['decision'])]['written'];
    }));
}

/**
 * The fields a text prints as they are: the ^^names^^ outside its
 * [[ ... || ... ]] parts, which say themselves what an empty field reads.
 * Pure.
 *
 * @param string $text
 * @return array list of names in lower case, each once
 */
function pg_application_mail_printed_fields($text)
{
    preg_match_all('/\^\^(.+?)\^\^/s', (string) preg_replace('/\[\[.*?\]\]/s', ' ', $text), $found);

    return array_values(array_unique(array_map('mb_strtolower', $found[1])));
}

/**
 * The waiting e-mails that would go out with an empty place: a form field
 * their text prints and their entry holds no answer for. Pure.
 *
 * @param array $sendable pg_application_mail_sendable_rows()
 * @param array $texts    the programme's texts
 * @param array $fields   the form's field names, name in lower case => name
 * @param array $filled   form id => array(name in lower case => true)
 * @return array form id => list of the empty fields' names
 */
function pg_application_mail_gaps(array $sendable, array $texts, array $fields, array $filled)
{
    $printed = array();
    $gaps = array();

    foreach ($sendable as $row) {
        $key = pg_application_decision_key($row['decision']);
        $printed[$key] = $printed[$key] ?? array_intersect_key($fields, array_flip(pg_application_mail_printed_fields(
            ($texts[$key]['subject'] ?? '') . ' ' . ($texts[$key]['body'] ?? '')
        )));
        $empty = array_diff_key($printed[$key], $filled[(int) $row['form_id']] ?? array());

        if ($empty) {
            $gaps[(int) $row['form_id']] = array_values($empty);
        }
    }

    return $gaps;
}

/**
 * The send drawer's notice of the e-mails with an empty place; '' when there
 * is none. The preview shows the first e-mail of a decision alone, and an
 * e-mail that went is not called back. It stops nothing.
 *
 * @param array $program  decoded
 * @param array $rows     pg_application_repeat_rows()
 * @param array $sendable pg_application_mail_sendable_rows()
 * @return string
 */
function pg_application_mail_gaps_html(array $program, array $rows, array $sendable)
{
    if (!$sendable) {
        return '';
    }

    $fields = array();
    $filled = array();

    foreach (_pg_application_rows("SELECT name FROM form_fields WHERE page_id = ? AND name != ''", array((int) $program['page_id'])) as $field) {
        $fields[mb_strtolower($field['name'])] = $field['name'];
    }

    $form_ids = array_map('intval', array_column($sendable, 'form_id'));

    foreach (_pg_application_rows("SELECT DISTINCT form_data.form_id, form_fields.name
        FROM form_data INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE form_data.form_id IN (" . implode(',', $form_ids) . ") AND form_fields.page_id = ?
            AND (TRIM(form_data.data) != '' OR form_data.file_id > 0)", array((int) $program['page_id'])) as $answer) {
        $filled[(int) $answer['form_id']][mb_strtolower($answer['name'])] = true;
    }

    $gaps = pg_application_mail_gaps($sendable, $program['texts'], $fields, $filled);

    if (!$gaps) {
        return '';
    }

    $codes = array();

    foreach ($rows as $row) {
        $codes[(int) $row['form_id']] = pg_application_repeat_code($row);
    }

    $lines = '';

    foreach (array_slice($gaps, 0, PG_APPLICATION_REPEATS_SHOWN, true) as $form_id => $names) {
        $lines .= '<li class="text-break"><a href="edit_submitted_form.php?id=' . $form_id . '">' . h($codes[$form_id] ?? '#' . $form_id) . '</a>: ' . h(implode(', ', $names)) . '</li>';
    }

    $left = count($gaps) - PG_APPLICATION_REPEATS_SHOWN;

    return '<div class="alert theme-warning small py-3 mb-6"><div><strong>'
        . h(lang(array('string' => 'E-mails with an empty place: {var:1}', 'vars' => array(count($gaps))))) . '</strong>'
        . '<ul class="mb-2 ps-5">' . $lines . (($left > 0) ? '<li>' . h(lang(array('string' => 'and {var:1} more', 'vars' => array($left)))) . '</li>' : '') . '</ul>'
        . h(lang('The text prints these fields, and the application has no answer for them. Fill them in before you send.')) . '</div></div>';
}

/**
 * What the send drawer drew, in one field of its form: entry id and
 * decision of each e-mail, so a long list stays one posted value. Pure.
 *
 * @param array $rows pg_application_mail_sendable_rows()
 * @return string
 */
function pg_application_mail_shown(array $rows)
{
    return implode(',', array_map(function ($row) {
        return (int) $row['id'] . ':' . (int) $row['decision'];
    }, $rows));
}

/**
 * The rows that still wait with the decision the drawer drew. Pure.
 *
 * @param array $rows  pg_application_mail_sendable_rows()
 * @param mixed $shown the posted pg_application_mail_shown()
 * @return array list of rows
 */
function pg_application_mail_shown_rows(array $rows, $shown)
{
    $drawn = is_string($shown) ? array_flip(explode(',', $shown)) : array();

    return array_values(array_filter($rows, function ($row) use ($drawn) {
        return isset($drawn[(int) $row['id'] . ':' . (int) $row['decision']]);
    }));
}

/**
 * Sends the waiting decision e-mails the send drawer drew, each claimed by a
 * conditional UPDATE of mailed_at first, so two presses never send one
 * twice. A decision recorded after the drawer was drawn is not sent: nobody
 * saw it counted. Each mail is an audit_log line on the entry.
 *
 * @param array $program decoded
 * @param mixed $shown   the posted pg_application_mail_shown()
 * @return array pg_application_mail_send_rows(), with 'unseen': how many
 *               were left because the drawer did not show them
 */
function pg_application_mail_send(array $program, $shown)
{
    $waiting = pg_application_mail_sendable_rows(pg_application_mail_queue($program), $program['texts']);
    $rows = pg_application_mail_shown_rows($waiting, $shown);

    return array('unseen' => count($waiting) - count($rows)) + pg_application_mail_send_rows($rows, function ($row) {
        return db_q("UPDATE application_entries SET mailed_at = UNIX_TIMESTAMP() WHERE id = ? AND decision = ? AND mailed_at = 0", array((int) $row['id'], (int) $row['decision']))
            && (mysqli_affected_rows(db::$con) > 0);
    }, function ($row) use ($program) {
        $mail = pg_application_mail_render($program, pg_application_decision_key($row['decision']), (int) $row['form_id']);
        $sent = (bool) email(array(
            'to'                 => $row['email'],
            'from_name'          => ORGANIZATION_NAME,
            'from_email_address' => EMAIL_ADDRESS,
            'subject'            => $mail['subject'],
            'format'             => 'plain_text',
            'body'               => $mail['body'],
            'queue'              => true,
            // A refused entry keeps waiting here for the next press.
            'keep_refused'       => false,
        ));

        return array('sent' => $sent, 'error' => $sent ? '' : pg_mail_last_error(), 'permanent' => !$sent && pg_mail_last_error_permanent());
    }, function ($row) {
        // Only while the decision mailed is still the entry's.
        db_q("UPDATE application_entries SET mailed_at = 0 WHERE id = ? AND decision = ?", array((int) $row['id'], (int) $row['decision']));
    }, function ($row) {
        pg_audit('mail', 'application_entry', (int) $row['id'], array(), array('decision' => (int) $row['decision']));
    });
}

/**
 * The result block of a submitted form for its submitter on the form item
 * view: the programme's name and the mailed decision. '' for anyone else,
 * for a form in no programme and before the decision e-mail went.
 *
 * @param array $submitted_form the item view's row (id, submitter_id,
 *                              reference_code)
 * @return string HTML
 */
function pg_application_result_html(array $submitted_form)
{
    if (!pg_application_program_ready()) {
        return '';
    }

    $rows = _pg_application_rows("SELECT application_entries.decision, application_entries.mailed_at, application_programs.name
        FROM application_entries INNER JOIN application_programs ON application_programs.id = application_entries.program_id
        WHERE application_entries.form_id = ?", array((int) $submitted_form['id']));

    if (!$rows || !pg_application_result_visible($rows[0]['decision'], $rows[0]['mailed_at'])) {
        return '';
    }

    // Only the submitter: by this browser session, the account that sent it,
    // or the account whose proven address is the form's contact e-mail.
    $codes = $_SESSION['software']['submitted_form_reference_codes'] ?? array();
    $submitter = (is_array($codes) && in_array($submitted_form['reference_code'], $codes, true))
        || (USER_LOGGED_IN && ((int) USER_ID > 0) && ((int) USER_ID === (int) $submitted_form['submitter_id']))
        || (USER_LOGGED_IN && pg_email_address_matches(pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS), (string) get_submitter_email_address((int) $submitted_form['id'])));

    if (!$submitter) {
        return '';
    }

    $words = array(1 => lang('Accepted'), 2 => lang('Not accepted'), 3 => lang('On the waitlist'), 4 => lang('Place declined'));

    return '<div class="software_application_result"><p><strong>' . h($rows[0]['name']) . '</strong>: ' . h($words[(int) $rows[0]['decision']]) . '</p></div>';
}
