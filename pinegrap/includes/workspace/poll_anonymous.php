<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The votes of an anonymous poll (ws_polls.anonymous) in ws_poll_votes.
 *
 * While the poll is open a vote names its voter, so that the voter can change
 * it or take it back. Once the poll takes no more votes, each voter becomes a
 * number that is nobody's: user_id WS_POLL_NOBODY and a guest_id counted down
 * from the same number, given in a shuffled order, with the time cleared. A
 * voter's options keep one number, so the count of voters stays. A person's
 * vote has guest_id 0 and a guest's user_id 0: both set is the kind of its
 * own, and no account or guest is ever read from it. An agent's vote
 * (poll_agent_votes.php) becomes such a number too and keeps app_id
 * WS_POLL_NOBODY: that it was an agent's stays, not which one's.
 *
 * The words of the "Other" row are shown to every reader of the poll without
 * a name, picture or time, in an order that says nothing of who voted when.
 * Only words written after the moment ws_poll_words_since() keeps are shown;
 * the ones before it are emptied by the pass below.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The user_id of a replaced voter, and the first guest_id given; no account
// or guest ever has this number (the id columns count up from 1).
define('WS_POLL_NOBODY', 2147483647);

// Polls one run of the pass takes from each of its two lists.
define('WS_POLL_ANONYMOUS_BATCH', 50);

/**
 * Is it an anonymous poll that takes no more votes: closed, taken back, past
 * its closing time, or of an earlier version of the conversation? Such a poll
 * is never opened again. An agent question is never anonymous. Pure.
 *
 * @param array    $poll    ws_polls row
 * @param bool     $in_past its message is in an earlier version
 * @param int|null $now
 * @return bool
 */
function ws_poll_anonymous_over($poll, $in_past = false, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $closes_at = (int) ($poll['closes_at'] ?? 0);

    if (((int) ($poll['anonymous'] ?? 0) !== 1) || ((int) ($poll['agent_question'] ?? 0) === 1)) {
        return false;
    }

    return $in_past || ((int) ($poll['closed_at'] ?? 0) > 0) || ((int) ($poll['withdrawn_at'] ?? 0) > 0)
        || (($closes_at > 0) && ($closes_at <= $now));
}

/**
 * Is the vote's voter replaced by a number that is nobody's? Pure.
 *
 * @param array $vote ws_poll_votes row
 * @return bool
 */
function ws_poll_vote_is_nobodys($vote)
{
    return ((int) ($vote['user_id'] ?? 0) > 0) && ((int) ($vote['guest_id'] ?? 0) > 0);
}

/**
 * Are the words of this vote shown to the poll's readers: typed after the
 * moment, or kept through a closing, which empties the older ones first? Pure.
 *
 * @param array $vote  user_id, guest_id, created_at, other_text
 * @param int   $since ws_poll_words_since(), 0 when it cannot be kept
 * @return bool
 */
function ws_poll_words_shown($vote, $since)
{
    if (((int) $since <= 0) || (trim((string) ($vote['other_text'] ?? '')) === '')) {
        return false;
    }

    return ws_poll_vote_is_nobodys($vote) || ((int) ($vote['created_at'] ?? 0) > (int) $since);
}

/**
 * The words of an option in the order every reader sees: by a hash of the
 * text, so neither the order of voting nor the voter's id is in it. Pure.
 *
 * @param int      $poll_id
 * @param string[] $texts
 * @return string[]
 */
function ws_poll_words_sort($poll_id, $texts)
{
    $texts = array_map('strval', array_values((array) $texts));

    usort($texts, function ($one, $other) use ($poll_id) {
        return strcmp(md5((int) $poll_id . ':' . $one), md5((int) $poll_id . ':' . $other));
    });

    return $texts;
}

/**
 * The numbers the voters get: one each, in a shuffled order, counted down
 * from below the lowest already given. Pure but for the shuffle.
 *
 * @param array $votes  rows of user_id, guest_id, app_id; replaced ones are left out
 * @param int   $lowest the lowest number given in this poll, 0 for none
 * @return array "user_id:guest_id" => number; "0:0:app_id" for an agent
 */
function ws_poll_anonymous_numbers($votes, $lowest = 0)
{
    $voters = array();

    foreach ((array) $votes as $vote) {
        if (!ws_poll_vote_is_nobodys($vote)) {
            $app_id = (int) ($vote['app_id'] ?? 0);
            $voters[(int) $vote['user_id'] . ':' . (int) $vote['guest_id'] . (($app_id > 0) ? ':' . $app_id : '')] = true;
        }
    }

    $voters = array_keys($voters);

    for ($last = count($voters) - 1; $last > 0; $last--) {
        $at = random_int(0, $last);
        $held = $voters[$last];
        $voters[$last] = $voters[$at];
        $voters[$at] = $held;
    }

    $next = ((int) $lowest > 0) ? (int) $lowest - 1 : WS_POLL_NOBODY;
    $numbers = array();

    foreach ($voters as $voter) {
        $numbers[$voter] = $next--;
    }

    return $numbers;
}

/**
 * The moment from which the words of an anonymous poll are typed under the
 * sentence that says they are shown: the first time this is asked on the
 * site, kept once for all. Asked before an anonymous vote is written, so
 * every new vote comes after it (ws_poll_vote_write()).
 *
 * @return int 0 when it cannot be kept; no words are shown then
 */
function ws_poll_words_since()
{
    static $since = 0;

    if ($since > 0) {
        return $since;
    }

    if (!pg_schema_has('config_text')) {
        return 0;
    }

    $read = "SELECT value FROM config_text WHERE name = 'ws_poll_words_since'";
    $since = (int) db_value($read);

    if ($since <= 0) {
        // Of two requests that ask first, one writes and both read the same.
        pg_config_text_claim('ws_poll_words_since', '', (string) time());
        $since = (int) db_value($read);
    }

    return $since;
}

/**
 * The time a vote in an anonymous poll is stored with: now, and always after
 * the moment, so words typed in the same second count as new. Pure.
 *
 * @param int $now
 * @param int $since ws_poll_words_since()
 * @return int
 */
function ws_poll_vote_time($now, $since)
{
    return ((int) $since > 0) ? max((int) $now, (int) $since + 1) : (int) $now;
}

/**
 * May the words of this vote be stored: a form of before the sentence stood
 * under its field sends no mark of it, and its words are refused with the
 * sentence. Pure.
 *
 * @param array  $poll
 * @param string $text
 * @param bool   $told the form showed the sentence
 * @return string the refusal, '' for none
 */
function ws_poll_words_untold($poll, $text, $told)
{
    if (((int) ($poll['anonymous'] ?? 0) !== 1) || $told || (trim((string) $text) === '')) {
        return '';
    }

    return lang('Your words are shown to everyone without your name. Reload the page to send them.');
}

/**
 * Empties the words typed before the moment in one anonymous poll.
 *
 * @param int $poll_id
 * @return int votes emptied
 */
function ws_poll_old_words_empty($poll_id)
{
    $since = ws_poll_parts_ready() ? ws_poll_words_since() : 0;

    if ($since <= 0) {
        return 0;
    }

    db("UPDATE ws_poll_votes SET other_text = ''
        WHERE poll_id = '" . (int) $poll_id . "' AND other_text <> '' AND created_at <= '" . $since . "' AND (user_id = 0 OR guest_id = 0)");

    return max(0, (int) mysqli_affected_rows(db::$con));
}

/**
 * Replaces the voters of an anonymous poll that takes no more votes, under
 * the lock its votes are written with. Words typed before the moment go
 * first: a replaced vote has no time to tell them by. Run again it goes on
 * with the voters left.
 *
 * @param int $poll_id
 * @return array done (nobody is left), voters, words (votes whose old words were emptied)
 */
function ws_poll_anonymise($poll_id)
{
    $poll_id = (int) $poll_id;
    $out = array('done' => false, 'voters' => 0, 'words' => 0);

    if (!function_exists('ws_guest_votes_ready') || !ws_guest_votes_ready()) {
        return $out;
    }

    // Words nobody can tell the age of are not carried over a closing.
    if (ws_poll_parts_ready() && (ws_poll_words_since() <= 0)) {
        return $out;
    }

    require_once(dirname(__FILE__) . '/poll_vote_write.php');
    require_once(dirname(__FILE__) . '/poll_agent_votes.php');
    $agents = ws_poll_agent_votes_ready();
    $lock = e(ws_poll_vote_lock_name(defined('DB_DATABASE') ? DB_DATABASE : '', $poll_id));

    // Held by a vote: the general job comes back to it.
    if ((int) db_value("SELECT GET_LOCK('" . $lock . "', " . WS_POLL_VOTE_LOCK_WAIT . ")") !== 1) {
        return $out;
    }

    $out['words'] = ws_poll_old_words_empty($poll_id);
    $votes = (array) db_items("SELECT DISTINCT user_id, guest_id" . ($agents ? ', app_id' : '') . " FROM ws_poll_votes WHERE poll_id = '" . $poll_id . "' AND (user_id = 0 OR guest_id = 0)");
    $lowest = (int) db_value("SELECT MIN(guest_id) FROM ws_poll_votes WHERE poll_id = '" . $poll_id . "' AND user_id > 0 AND guest_id > 0");
    $numbers = ws_poll_anonymous_numbers($votes, $lowest);

    foreach (array_chunk($numbers, 200, true) as $part) {
        $cases = '';
        $pairs = array();

        foreach ($part as $voter => $number) {
            list($user_id, $guest_id, $app_id) = array_map('intval', explode(':', $voter . ':0'));
            $is = "user_id = '" . $user_id . "' AND guest_id = '" . $guest_id . "'" . ($agents ? " AND app_id = '" . $app_id . "'" : '');
            $cases .= " WHEN " . $is . " THEN " . (int) $number;
            $pairs[] = "(" . $is . ")";
        }

        // guest_id first: MySQL gives a later assignment the new value.
        db("UPDATE ws_poll_votes SET guest_id = CASE" . $cases . " ELSE guest_id END, user_id = '" . WS_POLL_NOBODY . "', created_at = 0" . ($agents ? ", app_id = CASE WHEN app_id > 0 THEN " . WS_POLL_NOBODY . " ELSE 0 END, app_name = ''" : '') . "
            WHERE poll_id = '" . $poll_id . "' AND (" . implode(' OR ', $pairs) . ")");
    }

    db_value("SELECT RELEASE_LOCK('" . $lock . "')");

    $out['voters'] = count($numbers);
    $out['done'] = true;

    return $out;
}

/**
 * The condition that a poll (p, with its channel c and message m) is an
 * anonymous one that takes no more votes: ws_poll_anonymous_over() in SQL,
 * and one whose question was deleted.
 *
 * @param int $now
 * @return string SQL
 */
function ws_polls_anonymous_over_where($now)
{
    return "(p.closed_at > 0 OR (p.closes_at > 0 AND p.closes_at <= '" . (int) $now . "') OR m.id IS NULL OR m.deleted_at > 0"
        . (ws_poll_again_ready() ? ' OR p.withdrawn_at > 0' : '')
        . (ws_eras_ready() ? ' OR p.message_id <= c.era_floor' : '') . ')';
}

/**
 * The general job's pass (workspace_recurring_job.php), a small portion a
 * run: voters still kept in anonymous polls that take no more votes, and
 * words typed before the moment in every anonymous poll. The polls of before
 * the update are counted in one Site Log line once none is left; later runs
 * only catch what a closing could not finish.
 *
 * @param int $limit polls of each list
 * @return array polls, words
 */
function ws_polls_anonymous_sweep($limit = WS_POLL_ANONYMOUS_BATCH)
{
    $out = array('polls' => 0, 'words' => 0);

    if (!ws_interact_ready() || !function_exists('ws_guest_votes_ready') || !ws_guest_votes_ready()) {
        return $out;
    }

    $limit = max(1, (int) $limit);
    $parts = ws_poll_parts_ready();
    $since = $parts ? ws_poll_words_since() : 0;

    if ($parts && ($since <= 0)) {
        return $out;
    }

    $polls = "SELECT DISTINCT p.id FROM ws_polls p
        INNER JOIN ws_poll_votes v ON v.poll_id = p.id AND (v.user_id = 0 OR v.guest_id = 0)
        LEFT JOIN ws_channels c ON c.id = p.channel_id
        LEFT JOIN ws_messages m ON m.id = p.message_id
        WHERE p.anonymous = 1" . (ws_agent_question_ready() ? ' AND p.agent_question = 0' : '');
    $over = array_map('intval', (array) db_values($polls . ' AND ' . ws_polls_anonymous_over_where(time()) . " ORDER BY p.id LIMIT " . $limit));
    $left = (count($over) >= $limit);

    foreach ($over as $poll_id) {
        $done = ws_poll_anonymise($poll_id);
        $out['words'] += $done['words'];
        $out['polls'] += $done['done'] ? 1 : 0;
        $left = $left || !$done['done'];
    }

    // The open ones: their voters stay, their old words go.
    if ($parts) {
        $open = array_map('intval', (array) db_values($polls . " AND v.other_text <> '' AND v.created_at <= '" . $since . "' ORDER BY p.id LIMIT " . $limit));
        $left = $left || (count($open) >= $limit);

        foreach ($open as $poll_id) {
            $out['words'] += ws_poll_old_words_empty($poll_id);
        }
    }

    ws_polls_anonymous_sweep_count($out, $left);

    return $out;
}

/**
 * Adds a run of the pass to the count of the first round, and writes the
 * count to the Site Log when the round is over. Silent afterwards.
 *
 * @param array $run  polls, words
 * @param bool  $left polls of the round are still waiting
 * @return void
 */
function ws_polls_anonymous_sweep_count($run, $left)
{
    $name = 'ws_poll_anonymous_round';
    $kept = (string) db_value("SELECT value FROM config_text WHERE name = '" . $name . "'");

    if ($kept === 'done') {
        return;
    }

    $before = json_decode($kept, true);
    $polls = (int) ($before['polls'] ?? 0) + (int) $run['polls'];
    $words = (int) ($before['words'] ?? 0) + (int) $run['words'];

    if ($left) {
        pg_config_text_save($name, (string) json_encode(array('polls' => $polls, 'words' => $words)));

        return;
    }

    pg_config_text_save($name, 'done');

    if (($polls > 0) || ($words > 0)) {
        log_activity(lang(array('string' => 'workspace anonymous polls: {var:1} closed polls no longer keep who voted, and the words of {var:2} earlier votes were removed', 'vars' => array($polls, $words))));
    }
}
