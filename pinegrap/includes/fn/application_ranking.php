<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// An application programme's entries once they are scored: the reviews of
// the current round combined into each entry's mean and corrected mean, the
// "needs consensus" flag and its settling, the ranking per category, the
// shortlist cut and moving the shortlist into the next round. Loaded with
// require_once by the programme's screen and by "My reviews"; the pure
// rules it builds on are in application_review.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The ranking settings of a programme's round, with their defaults: the
 * spread above which an entry needs consensus (null: never), the score that
 * ranks ('raw' or 'corrected') and the shortlist cut (mode '' when none).
 *
 * @param array $round one item of the programme's rounds JSON
 * @return array array('spread' => float|null, 'rank_by' => string,
 *               'cut_mode' => ''|'cutoff'|'top', 'cut_value' => float|int)
 */
function pg_application_round_settings(array $round)
{
    $spread = $round['spread'] ?? null;
    $cut = is_array($round['cut'] ?? null) ? $round['cut'] : array();
    $mode = in_array($cut['mode'] ?? '', array('cutoff', 'top'), true) ? $cut['mode'] : '';

    return array(
        'spread'    => (is_numeric($spread) && ($spread >= 0)) ? (float) $spread : null,
        'rank_by'   => (($round['rank_by'] ?? '') === 'corrected') ? 'corrected' : 'raw',
        'cut_mode'  => $mode,
        'cut_value' => ($mode === 'top') ? (int) $cut['value'] : (($mode === 'cutoff') ? (float) $cut['value'] : 0),
    );
}

/**
 * The shortlist cut as typed on the Applications tab: a cut-off score (1 to 10,
 * up to two decimals) or a top N (a whole number from 1).
 *
 * @param mixed $mode  'cutoff' or 'top'
 * @param mixed $value
 * @return array|false array('mode', 'value'); false when it cannot be used
 */
function pg_application_cut_input($mode, $value)
{
    $value = is_string($value) ? str_replace(',', '.', trim($value)) : '';

    if ($mode === 'cutoff' && preg_match('/^[0-9]{1,2}(\.[0-9]{1,2})?$/', $value) && ((float) $value >= 1) && ((float) $value <= 10)) {
        return array('mode' => 'cutoff', 'value' => (float) $value);
    }

    if ($mode === 'top' && preg_match('/^[0-9]{1,5}$/', $value) && ((int) $value >= 1)) {
        return array('mode' => 'top', 'value' => (int) $value);
    }

    return false;
}

/**
 * Combines a round's sent reviews into each entry's scores: the mean of the
 * weighted totals, the corrected mean (each reviewer's totals evened out
 * against their own mean and spread, pg_application_leniency_correct(),
 * from that reviewer's fifth sent review), the spread and whether it needs
 * consensus. The spread is taken on the score that ranks, so with the
 * corrected mean a strict and a lenient reviewer who agree on the order do
 * not flag an entry.
 *
 * @param array          $entry_ids List of entry ids.
 * @param array          $reviews   List of array('entry', 'reviewer', 'total'),
 *                                  the sent reviews of the round.
 * @param float|int|null $bound     The round's consensus bound.
 * @param string         $rank_by   'raw' or 'corrected'.
 * @return array Entry id => array('done' => int, 'raw' => float|null,
 *               'corrected' => float|null, 'spread' => float,
 *               'needs' => bool); null scores for an entry with no review.
 */
function pg_application_combine(array $entry_ids, array $reviews, $bound, $rank_by = 'raw')
{
    $known = array_flip(array_map('strval', $entry_ids));
    $scored = array();

    foreach ($reviews as $review) {
        if (isset($known[(string) $review['entry']])) {
            $scored[] = array('reviewer' => $review['reviewer'], 'entry' => $review['entry'], 'score' => (float) $review['total']);
        }
    }

    // A round may hold tens of thousands of reviews: each list goes as soon
    // as the next one is made from it.
    unset($reviews, $known);

    $raw = array();
    $corrected = array();

    $scored = pg_application_leniency_correct($scored);

    foreach ($scored as $review) {
        $raw[(string) $review['entry']][] = $review['score'];
        $corrected[(string) $review['entry']][] = $review['corrected'];
    }

    unset($scored);
    $combined = array();

    foreach ($entry_ids as $id) {
        $totals = $raw[(string) $id] ?? array();
        $ranking = ($rank_by === 'corrected') ? ($corrected[(string) $id] ?? array()) : $totals;

        $combined[$id] = array(
            'done'      => count($totals),
            'raw'       => $totals ? pg_application_mean($totals) : null,
            'corrected' => $totals ? pg_application_mean($corrected[(string) $id]) : null,
            'spread'    => pg_application_spread($ranking),
            'needs'     => pg_application_needs_consensus($ranking, $bound),
        );
    }

    return $combined;
}

/**
 * An entry's stored consensus state after its scores changed: a settled
 * entry (2) stays settled, a flagged one needs consensus (1), else none (0).
 *
 * @param bool $needs  pg_application_combine()'s flag
 * @param int  $stored application_entries.consensus
 * @return int
 */
function pg_application_consensus_state($needs, $stored)
{
    if ((int) $stored === 2) {
        return 2;
    }

    return $needs ? 1 : 0;
}

/**
 * Groups keyed by category, in the language's order of the names shown for
 * them; the entries without a category ('') come first. Pure.
 *
 * @param array $groups  category value => anything
 * @param array $choices category value => label; a value not in it shows
 *                       itself
 * @return array the same groups
 */
function pg_application_categories_in_order(array $groups, array $choices = array())
{
    uksort($groups, function ($a, $b) use ($choices) {
        if (((string) $a === '') || ((string) $b === '')) {
            return ((string) $a !== '') - ((string) $b !== '');
        }

        return pg_geo_label_compare($choices[$a] ?? $a, $choices[$b] ?? $b) ?: strcmp((string) $a, (string) $b);
    });

    return $groups;
}

/**
 * The round's entries ranked per category by the chosen score, with the
 * shortlist the cut gives in each category. Only eligible or let in entries
 * are ranked; an entry with no sent review is not ranked.
 *
 * @param array  $entries Entry id => array('category', 'eligible', 'raw',
 *                        'corrected').
 * @param string $rank_by 'raw' or 'corrected'
 * @param string $mode    the cut: '', 'cutoff' or 'top' (per category)
 * @param mixed  $value
 * @return array Category => array('ranked' => list of entry ids,
 *               'shortlist' => list of entry ids), categories in name order.
 */
function pg_application_ranking(array $entries, $rank_by, $mode, $value)
{
    $groups = array();

    foreach ($entries as $id => $entry) {
        $category = (string) ($entry['category'] ?? '');

        if (!isset($groups[$category])) {
            $groups[$category] = array();
        }

        if (in_array((int) ($entry['eligible'] ?? 0), array(1, 3), true)) {
            $groups[$category][$id] = ($rank_by === 'corrected') ? $entry['corrected'] : $entry['raw'];
        }
    }

    $groups = pg_application_categories_in_order($groups);
    $ranking = array();

    foreach ($groups as $category => $scores) {
        // The cut is judged on the score as the screen, the store and the API
        // show it (two decimals): a mean of 7.4967 shows as 7.50 and is at a
        // cut-off of 7.5, and two entries shown at the same score are a tie.
        // The order within the cut keeps the finer score.
        $shown = array_map(function ($score) {
            return ($score === null) ? null : round((float) $score, 2);
        }, $scores);
        $ranked = pg_application_rank($scores);

        $ranking[$category] = array(
            'ranked'    => $ranked,
            'shortlist' => ($mode !== '') ? array_values(array_intersect($ranked, pg_application_shortlist($shown, $mode, $value))) : array(),
        );
    }

    return $ranking;
}

/**
 * Whether an entry's stored shortlist flag differs from what applying the
 * cut again would write (pg_application_cut_apply()): an entry in the cut is
 * shortlisted; one outside it is taken off unless it already has a decision.
 *
 * @param int  $shortlisted application_entries.shortlisted
 * @param bool $in_cut      the entry is in the cut drawn from fresh scores
 * @param int  $decision    application_entries.decision
 * @return bool
 */
function pg_application_cut_stale($shortlisted, $in_cut, $decision)
{
    if ($in_cut) {
        return (int) $shortlisted !== 1;
    }

    return ((int) $shortlisted === 1) && ((int) $decision === 0);
}

/**
 * The statements that store changed scores, 500 entries each: the first
 * opening after a round's reviews may change thousands of entries. Pure.
 *
 * @param array $changed entry id => array(mean, corrected mean, spread (all
 *                       times 100), consensus state)
 * @return array list of SQL
 */
function pg_application_scores_write_sql(array $changed)
{
    $statements = array();

    foreach (array_chunk($changed, 500, true) as $part) {
        $sets = array();

        foreach (array('score_raw', 'score_adjusted', 'spread', 'consensus') as $index => $column) {
            $cases = '';

            foreach ($part as $id => $stored) {
                $cases .= ' WHEN ' . (int) $id . ' THEN ' . (int) $stored[$index];
            }

            $sets[] = $column . ' = CASE id' . $cases . ' END';
        }

        $statements[] = 'UPDATE application_entries SET ' . implode(', ', $sets) . ', updated_at = UNIX_TIMESTAMP() WHERE id IN (' . implode(',', array_map('intval', array_keys($part))) . ')';
    }

    return $statements;
}

/**
 * The sent reviews of a round as pg_application_combine() takes them.
 *
 * @param array $program decoded
 * @param int   $round
 * @return array list of array('entry', 'reviewer', 'total')
 */
function _pg_application_round_reviews(array $program, $round)
{
    $reviews = array();
    $result = db_q("SELECT entry_id, reviewer_id, total FROM application_reviews WHERE program_id = ? AND round = ? AND status = 2", array((int) $program['id'], (int) $round));

    while ($result && ($row = mysqli_fetch_row($result))) {
        $reviews[] = array('entry' => (int) $row[0], 'reviewer' => (int) $row[1], 'total' => ((int) $row[2]) / 100);
    }

    return $reviews;
}

/**
 * Combines the current round's sent reviews and writes each entry's mean,
 * corrected mean, spread (all times 100) and consensus state where they
 * changed.
 *
 * @param array $program decoded
 * @return array Entry id => the entry row (form_id, category,
 *               eligible, consensus, shortlisted, decision) with
 *               pg_application_combine()'s values added.
 */
function pg_application_scores_refresh(array $program)
{
    $round = max(1, (int) $program['round']);
    $settings = pg_application_round_settings($program['rounds'][$round - 1] ?? array());
    $entries = array();

    foreach (_pg_application_rows("SELECT application_entries.id, application_entries.form_id, application_entries.category, application_entries.eligible,
            application_entries.score_raw, application_entries.score_adjusted, application_entries.spread, application_entries.consensus, application_entries.shortlisted,
            application_entries.decision
        FROM application_entries
        WHERE application_entries.program_id = ? AND application_entries.round = ? AND " . pg_application_entry_counts_sql() . " ORDER BY application_entries.id", array((int) $program['id'], $round)) as $row) {
        $entries[(int) $row['id']] = $row;
    }

    $changed = array();

    // The reviews are handed on without a name here, so they can be freed there.
    foreach (pg_application_combine(array_keys($entries), _pg_application_round_reviews($program, $round), $settings['spread'], $settings['rank_by']) as $id => $combined) {
        $row = $entries[$id];
        $consensus = pg_application_consensus_state($combined['needs'], $row['consensus']);
        $stored = array((int) round(($combined['raw'] ?? 0) * 100), (int) round(($combined['corrected'] ?? 0) * 100), (int) round($combined['spread'] * 100), $consensus);

        if ($stored !== array((int) $row['score_raw'], (int) $row['score_adjusted'], (int) $row['spread'], (int) $row['consensus'])) {
            $changed[$id] = $stored;
        }

        $entries[$id] = array_merge($row, $combined, array('consensus' => $consensus, 'eligible' => (int) $row['eligible'], 'shortlisted' => (int) $row['shortlisted']));
    }

    foreach (pg_application_scores_write_sql($changed) as $sql) {
        db_q($sql);
    }

    return $entries;
}

/**
 * Applies a shortlist cut to the current round: keeps the cut on the round,
 * marks the entries it takes in each category shortlisted and the others
 * not. An audit_log line on the programme.
 *
 * @param array $program decoded
 * @param array $cut     pg_application_cut_input()
 * @return int how many entries are shortlisted
 */
function pg_application_cut_apply(array $program, array $cut)
{
    $round = max(1, (int) $program['round']);

    if (!isset($program['rounds'][$round - 1])) {
        return 0;
    }

    $rounds = $program['rounds'];
    $rounds[$round - 1]['cut'] = $cut;
    $settings = pg_application_round_settings($rounds[$round - 1]);
    $entries = pg_application_scores_refresh($program);
    $listed = array();

    foreach (pg_application_ranking($entries, $settings['rank_by'], $cut['mode'], $cut['value']) as $group) {
        $listed = array_merge($listed, $group['shortlist']);
    }

    db_q("UPDATE application_programs SET rounds = ?, updated_at = UNIX_TIMESTAMP() WHERE id = ?", array(json_encode($rounds, JSON_UNESCAPED_UNICODE), (int) $program['id']));
    db_q("UPDATE application_entries SET shortlisted = 0 WHERE program_id = ? AND round = ? AND decision = 0", array((int) $program['id'], $round));

    if ($listed) {
        db("UPDATE application_entries SET shortlisted = 1 WHERE program_id = '" . (int) $program['id'] . "' AND round = '" . $round . "' AND id IN (" . implode(',', array_map('intval', $listed)) . ")");
    }

    pg_audit('shortlist', 'application_program', (int) $program['id'], array(), array('round' => $round, 'cut' => $cut, 'shortlisted' => count($listed)), $program['name']);

    return count($listed);
}

/**
 * Settles an entry that needs consensus, with the manager's note, which is
 * kept in the entry's audit_log line.
 *
 * @param array  $program decoded
 * @param int    $entry_id
 * @param string $note
 * @return bool false for an empty note or an entry of this programme that
 *              does not need consensus or does not count as one now
 */
function pg_application_consensus_settle(array $program, $entry_id, $note)
{
    $note = mb_substr(trim((string) $note), 0, 1000);

    if ($note === '') {
        return false;
    }

    $ok = db_q("UPDATE application_entries SET consensus = 2, updated_at = UNIX_TIMESTAMP() WHERE id = ? AND program_id = ? AND consensus = 1 AND " . pg_application_entry_counts_sql(), array((int) $entry_id, (int) $program['id']));

    if (!$ok || (mysqli_affected_rows(db::$con) < 1)) {
        return false;
    }

    pg_audit('consensus', 'application_entry', (int) $entry_id, array('consensus' => 1), array('consensus' => 2, 'note' => $note));

    return true;
}

/**
 * Whether a current-round entry moves on with "Start round N": it is
 * shortlisted and has no decision yet or is on the waitlist. An accepted,
 * rejected or declined entry is finished and stays in the round it ended in,
 * so reviewers never judge it again.
 *
 * @param int $shortlisted application_entries.shortlisted
 * @param int $decision    application_entries.decision (0 none, 1 accepted, 2 rejected, 3 waitlisted, 4 declined)
 * @return bool
 */
function pg_application_moves_on($shortlisted, $decision)
{
    return ((int) $shortlisted === 1) && in_array((int) $decision, array(0, 3), true);
}

/**
 * Splits the current round's entries into those "Start round N" moves and
 * the count of shortlisted ones that stay because they are decided. The
 * button's count and the move both read this.
 *
 * @param array $rows rows with id, shortlisted, decision
 * @return array{move: int[], stay: int}
 */
function pg_application_round_move_set(array $rows)
{
    $move = array();
    $stay = 0;

    foreach ($rows as $row) {
        if (pg_application_moves_on($row['shortlisted'], $row['decision'])) {
            $move[] = (int) $row['id'];
        } elseif ((int) $row['shortlisted'] === 1) {
            $stay++;
        }
    }

    return array('move' => $move, 'stay' => $stay);
}

/**
 * The sentence for the shortlisted entries "Start round N" leaves behind,
 * as lang()'s argument; null when none stays.
 *
 * @param int $stay decided shortlisted entries
 * @return array|null
 */
function pg_application_round_stay_text($stay)
{
    $stay = (int) $stay;

    if ($stay < 1) {
        return null;
    }

    if ($stay === 1) {
        return array('string' => '1 decided application stays in this round.');
    }

    return array('string' => '{var:1} decided applications stay in this round.', 'vars' => array($stay));
}

/**
 * The programme's current-round entries split by pg_application_round_move_set().
 *
 * @param array $program decoded
 * @return array{move: int[], stay: int}
 */
function pg_application_round_move_rows(array $program)
{
    return pg_application_round_move_set(_pg_application_rows("SELECT id, shortlisted, decision FROM application_entries WHERE program_id = ? AND round = ? AND " . pg_application_entry_counts_sql() . " ORDER BY id", array((int) $program['id'], max(1, (int) $program['round']))));
}

/**
 * Whether the programme can move its shortlist into the next round: it is
 * closed (entries no longer come in), a next round is set up and the
 * current round has entries that move on (pg_application_moves_on()).
 *
 * @param array $program     decoded
 * @param int   $shortlisted the current round's entries that move on
 * @return bool
 */
function pg_application_next_round_ready(array $program, $shortlisted)
{
    return ((int) $program['status'] === 2) && isset($program['rounds'][max(1, (int) $program['round'])]) && ((int) $shortlisted > 0);
}

/**
 * Moves the shortlist into the next round: the shortlisted entries with no
 * decision or on the waitlist (pg_application_moves_on()) change round with
 * their scores and flags cleared, a waitlisted one keeping its decision, to be given out to the round's
 * reviewers with its own criteria; the others stay in the round they ended
 * in, and every review keeps its round. An audit_log line on the programme.
 *
 * @param array $program decoded
 * @return int how many entries moved; 0 when it cannot be done
 */
function pg_application_next_round(array $program)
{
    $round = max(1, (int) $program['round']);
    $set = pg_application_round_move_rows($program);
    $moving = count($set['move']);

    if (!pg_application_next_round_ready($program, $moving)) {
        return 0;
    }

    db_q("UPDATE application_programs SET round = ?, updated_at = UNIX_TIMESTAMP() WHERE id = ? AND round = ?", array($round + 1, (int) $program['id'], $round));

    if (mysqli_affected_rows(db::$con) < 1) {
        return 0;
    }

    // The ids were read before the programme's round guard; the round and
    // shortlist conditions keep an entry changed since then where it is.
    db_q("UPDATE application_entries SET round = ?, shortlisted = 0, score_raw = 0, score_adjusted = 0, spread = 0, consensus = 0, updated_at = UNIX_TIMESTAMP()
        WHERE program_id = ? AND round = ? AND id IN (" . implode(',', array_map('intval', $set['move'])) . ") AND shortlisted = 1 AND decision IN (0, 3)", array($round + 1, (int) $program['id'], $round));
    $moved = max(0, (int) mysqli_affected_rows(db::$con));
    pg_audit('next_round', 'application_program', (int) $program['id'], array('round' => $round), array('round' => $round + 1, 'entries' => $moved, 'stayed' => $set['stay']), $program['name']);

    return $moved;
}
