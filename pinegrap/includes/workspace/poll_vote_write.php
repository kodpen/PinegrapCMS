<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Writes a vote. A vote replaces the one its voter cast before: the options
 * chosen now are written in one statement, then the ones no longer chosen go,
 * so a refused write leaves the earlier vote. Two devices of one person doing
 * that at the same moment would leave both choices, so a poll of one answer
 * would count the person twice; and a vote that read the poll open could
 * be stored after the closing had counted. The votes of a poll are written
 * one after the other, each on a poll read again, and the closing waits for
 * the one being written before it counts. A change of the poll holds the
 * votes back too: an option was taken out while somebody voted for it, and
 * the vote stood on no option.
 *
 * Loaded by ws_poll_vote(), ws_guest_vote(), ws_poll_edit() and ws_poll_close()
 * (require_once), not by bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Seconds a vote waits for another vote of the same poll.
define('WS_POLL_VOTE_LOCK_WAIT', 10);

/**
 * The name of a poll's lock. GET_LOCK names belong to the whole database
 * server, so the database is part of the name; hashed, so it never passes the
 * 64 characters a name may have. Pure.
 *
 * @param string $database
 * @param int    $poll_id
 * @return string
 */
function ws_poll_vote_lock_name($database, $poll_id)
{
    return 'pg_poll_' . md5((string) $database . ':' . (int) $poll_id);
}

/**
 * Why a poll read again under its lock takes no vote any more, or ''. Pure.
 *
 * @param array|null $poll closed_at, closes_at, withdrawn_at; null when it is gone
 * @param int        $now
 * @return string '', 'withdrawn' or 'closed'
 */
function ws_poll_vote_late($poll, $now)
{
    if (!is_array($poll) || !$poll) {
        return 'closed';
    }

    if ((int) ($poll['withdrawn_at'] ?? 0) > 0) {
        return 'withdrawn';
    }

    $closes_at = (int) ($poll['closes_at'] ?? 0);

    return (((int) ($poll['closed_at'] ?? 0) > 0) || (($closes_at > 0) && ($closes_at <= (int) $now))) ? 'closed' : '';
}

/**
 * Replaces a voter's vote. An empty choice takes the vote back.
 *
 * @param int    $poll_id
 * @param int    $user_id  0 for a guest
 * @param int    $guest_id 0 for a person of the team
 * @param int[]  $chosen   ids of the poll's options
 * @param int    $other_id the "Other" row, 0 for none
 * @param string $text     the voter's words on it
 * @param bool   $settled  an agent question: settled by this one answer, so
 *                         closed already and with no other vote to wait for
 * @param int    $app_id   the application that votes as itself, with user_id
 *                         and guest_id 0; 0 for a person and a guest
 * @return array ok, error, field
 */
function ws_poll_vote_write($poll_id, $user_id, $guest_id, array $chosen, $other_id = 0, $text = '', $settled = false, $app_id = 0)
{
    require_once(dirname(__FILE__) . '/poll_agent_votes.php');
    $poll_id = (int) $poll_id;
    $user_id = (int) $user_id;
    $guest_id = (int) $guest_id;
    $lock = e(ws_poll_vote_lock_name(defined('DB_DATABASE') ? DB_DATABASE : '', $poll_id));

    if (!$settled && ((int) db_value("SELECT GET_LOCK('" . $lock . "', " . WS_POLL_VOTE_LOCK_WAIT . ")") !== 1)) {
        return array('ok' => false, 'error' => lang('Your vote could not be saved. Please try again.'), 'field' => '');
    }

    $poll = $settled ? null : db_item("SELECT * FROM ws_polls WHERE id = '" . $poll_id . "'");
    $late = $settled ? '' : ws_poll_vote_late($poll, time());

    // The options were read before the vote had its turn.
    $gone = !$settled && ($late === '') && (bool) array_diff(array_map('intval', $chosen),
        array_map('intval', (array) db_values("SELECT id FROM ws_poll_options WHERE poll_id = '" . $poll_id . "'")));

    if (($late === '') && !$gone) {
        // Tables from before guests could vote have no guest_id.
        $guest = ($guest_id > 0) || (function_exists('ws_guest_votes_ready') && ws_guest_votes_ready());

        // The moment is kept before the vote is written (poll_anonymous.php).
        $time = (is_array($poll) && ((int) ($poll['anonymous'] ?? 0) === 1)) ? ws_poll_vote_time(time(), ws_poll_words_since()) : time();

        // Every voter's rows carry the application, 0 for a person and a guest.
        $ready = ws_poll_agent_votes_ready();
        $app_id = (int) $app_id;
        $worded = pg_schema_has('ws_poll_votes', 'other_text');
        $voter = array('poll_id' => $poll_id, 'user_id' => $user_id) + ($guest ? array('guest_id' => $guest_id) : array()) + ($ready ? array('app_id' => $app_id) : array());
        $chosen = array_values(array_unique(array_map('intval', $chosen)));
        $rows = array();

        foreach ($chosen as $option_id) {
            $words = (((int) $other_id > 0) && ($option_id === (int) $other_id)) ? $text : '';
            $rows[] = "('" . implode("', '", $voter) . "', '" . $option_id . "', '" . (int) $time . "'" . ($worded ? ", '" . e($words) . "'" : '') . ")";
        }

        if ($rows) {
            db("INSERT INTO ws_poll_votes (" . implode(', ', array_keys($voter)) . ", option_id, created_at" . ($worded ? ', other_text' : '') . ")
                VALUES " . implode(', ', $rows) . "
                ON DUPLICATE KEY UPDATE created_at = VALUES(created_at)" . ($worded ? ", other_text = VALUES(other_text)" : ''));
        }

        $mine = array();

        foreach ($voter as $column => $value) {
            $mine[] = $column . " = '" . $value . "'";
        }

        db("DELETE FROM ws_poll_votes WHERE " . implode(' AND ', $mine) . ($chosen ? " AND option_id NOT IN (" . implode(', ', $chosen) . ")" : ''));
    }

    if (!$settled) {
        db_value("SELECT RELEASE_LOCK('" . $lock . "')");
    }

    if ($gone) {
        return array('ok' => false, 'error' => lang('That option is no longer in the poll.'), 'field' => 'option_ids');
    }

    if ($late === 'withdrawn') {
        return array('ok' => false, 'error' => ws_poll_withdrawn_text($poll), 'field' => 'withdrawn_at');
    }

    return array('ok' => $late === '', 'error' => ($late === '') ? '' : lang('The poll is closed.'), 'field' => ($late === '') ? '' : 'closes_at');
}

/**
 * Waits for the vote being written and holds the later ones back until
 * ws_poll_votes_release().
 *
 * @param int $poll_id
 * @return string the lock, '' when it was not given in time
 */
function ws_poll_votes_hold($poll_id)
{
    $lock = e(ws_poll_vote_lock_name(defined('DB_DATABASE') ? DB_DATABASE : '', $poll_id));

    return ((int) db_value("SELECT GET_LOCK('" . $lock . "', " . WS_POLL_VOTE_LOCK_WAIT . ")") === 1) ? $lock : '';
}

/**
 * Lets the votes held back be written.
 *
 * @param string $lock what ws_poll_votes_hold() answered
 */
function ws_poll_votes_release($lock)
{
    if ($lock !== '') {
        db_value("SELECT RELEASE_LOCK('" . $lock . "')");
    }
}

/**
 * Waits for the vote being written, so that a poll just closed is counted
 * with it. A vote that comes later reads the poll closed.
 *
 * @param int $poll_id
 */
function ws_poll_votes_wait($poll_id)
{
    ws_poll_votes_release(ws_poll_votes_hold($poll_id));
}
