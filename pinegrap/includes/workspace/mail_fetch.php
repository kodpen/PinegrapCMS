<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - incoming e-mail read from each mailbox's IMAP server.
 *
 * ws_mail_fetch() reads one box: it signs in with the box's sealed password,
 * looks for mail past the position it stopped at (uidvalidity / last_uid),
 * skips by its Message-ID what is already in the box without downloading it,
 * hands the rest to ws_mail_ingest(), then marks what it took as read or
 * moves it. A mail held back (a sender over the hourly limit) is left as it
 * is and keeps the position before it, so the next run reads it again.
 * ws_mail_fetch_run() reads every box that is due, within a time budget; the
 * job is workspace_mail_job.php. The client is includes/fn/imap_client.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Mails downloaded from one box in one run. */
define('WS_MAIL_FETCH_MAX', 25);

/** New UIDs looked at (headers only) in one run. */
define('WS_MAIL_FETCH_LOOK', 100);

/** Seconds one box may take in one run. */
define('WS_MAIL_FETCH_BUDGET', 15);

/** Seconds between two reads of one box. */
define('WS_MAIL_FETCH_EVERY', 60);

/**
 * Seconds of a box's budget kept for what follows the downloads: marking or
 * moving the mail taken. No download starts with less left.
 */
define('WS_MAIL_FETCH_KEEP', 3);

/** Seconds a mail may be older than the start of a read by date and still be new: its delivery took days. */
define('WS_MAIL_FETCH_LATE', 7 * 86400);

/** The largest mail downloaded, in bytes; a larger one stays in the box. */
define('WS_MAIL_FETCH_MAX_BYTES', 26214400);

/**
 * What to search for. A box with no position (never read, a dropped
 * position after its server, account or folder was changed, or a read that
 * stored none) or whose folder was renumbered (UIDVALIDITY changed) reads by
 * date from the day before its last good read, or before it was added when
 * it never had one, so years of old mail are not brought in; otherwise every mail past the last UID, read or not, so mail somebody
 * opened in a mail program still reaches the channel. Mail marked \Deleted
 * and not yet expunged is never read: a person deleted it in a mail program,
 * or a move without UID MOVE and UIDPLUS left the original behind, which a
 * renumbered folder's date search would bring in and move a second time.
 *
 * @param array $box      uidvalidity, last_uid, created_at, ok_at
 * @param array $selected pg_imap_select(): uidvalidity
 * @return array reset (bool: the position starts again), criteria
 */
function ws_mail_fetch_plan($box, $selected)
{
    $known = (int) $box['uidvalidity'];

    if (($known === 0) || ($known !== (int) $selected['uidvalidity'])) {
        $from = ((int) $box['ok_at'] > 0) ? (int) $box['ok_at'] : (int) $box['created_at'];

        return array('reset' => true, 'criteria' => 'UNDELETED SINCE ' . pg_imap_search_date(max(0, $from - 86400)));
    }

    return array('reset' => false, 'criteria' => 'UNDELETED UID ' . ((int) $box['last_uid'] + 1) . ':*');
}

/**
 * What a read by date keeps for the reads after it: the mail that was in
 * the folder at its start (until, a UID) and the time before which such a
 * mail is old. A mailbox moved to another provider is filled with copies of
 * its old mail, and many servers give a copy the day it was made: the search
 * by date finds years of old mail, and their own Date alone tells them from
 * new mail. Pure.
 *
 * @param array $box     ok_at, created_at
 * @param int   $uidnext pg_imap_select()
 * @param int[] $found   the search's answer
 * @return array until, before
 */
function ws_mail_fetch_import_of($box, $uidnext, $found)
{
    $from = ((int) $box['ok_at'] > 0) ? (int) $box['ok_at'] : (int) $box['created_at'];

    return array(
        'until'  => max(array_merge(array(0, (int) $uidnext - 1), array_map('intval', (array) $found))),
        'before' => max(0, $from - WS_MAIL_FETCH_LATE),
    );
}

/**
 * Whether a mail is one of the old ones that were in the folder when it was
 * first read. A mail without a Date is not. Pure.
 *
 * @param int   $uid
 * @param int   $date   the mail's own Date, 0 for none
 * @param array $import ws_mail_fetch_import_of(), empty for none
 * @return bool
 */
function ws_mail_fetch_imported($uid, $date, $import)
{
    return ((int) $date > 0) && ((int) $uid <= (int) ($import['until'] ?? 0)) && ((int) $date < (int) ($import['before'] ?? 0));
}

/**
 * The UIDs to look at this run, smallest first. "UID n:*" also answers the
 * newest mail when nothing is past n, so what is not past the position is
 * dropped.
 *
 * @param int[] $uids  the search's answer
 * @param bool  $reset
 * @param int   $last_uid
 * @return int[]
 */
function ws_mail_fetch_candidates($uids, $reset, $last_uid)
{
    $out = array();

    foreach ((array) $uids as $uid) {
        if ($reset || ((int) $uid > (int) $last_uid)) {
            $out[] = (int) $uid;
        }
    }

    sort($out);

    return array_slice(array_values(array_unique($out)), 0, WS_MAIL_FETCH_LOOK);
}

/**
 * The new position: past every candidate in a row that is finished, never
 * past one held back or not reached. A fresh position starts just before
 * the first candidate, or at the newest mail when there is none.
 *
 * @param int   $last_uid
 * @param bool  $reset
 * @param int   $uidnext  pg_imap_select()
 * @param array $outcomes uid => done | held | waiting, smallest first
 * @return int
 */
function ws_mail_fetch_cursor($last_uid, $reset, $uidnext, $outcomes)
{
    ksort($outcomes);

    if ($reset) {
        $last_uid = $outcomes ? ((int) key($outcomes) - 1) : max(0, (int) $uidnext - 1);
    }

    foreach ($outcomes as $uid => $outcome) {
        if ($outcome !== 'done') {
            break;
        }

        $last_uid = max((int) $last_uid, (int) $uid);
    }

    return (int) $last_uid;
}

/**
 * Whether a read knows where its position stands. A fresh position that
 * found no mail starts at the server's UIDNEXT; a server that sent none
 * leaves it unknown, and the next run searches by date again: a position
 * of 0 would read the whole folder from its first mail. Pure.
 *
 * @param bool  $reset
 * @param array $outcomes uid => done | held | waiting
 * @param int   $uidnext  pg_imap_select()
 * @return bool
 */
function ws_mail_fetch_position_known($reset, $outcomes, $uidnext)
{
    return !$reset || (bool) $outcomes || ((int) $uidnext > 0);
}

/**
 * The outcomes the position moves by when the session broke before the mail
 * taken was marked or moved: that mail counts as not reached, so the next
 * run finds it again by its Message-ID (known, not downloaded) and marks or
 * moves it. Passed by the position, it stayed unread in the box for good,
 * and a box that moves read mail kept it in its folder. Pure.
 *
 * @param array $outcomes uid => done | held | waiting
 * @param int[] $taken
 * @param bool  $marked   whether the mark or move command ran
 * @return array
 */
function ws_mail_fetch_unmarked($outcomes, $taken, $marked)
{
    if ($marked) {
        return $outcomes;
    }

    foreach ((array) $taken as $uid) {
        if (isset($outcomes[$uid])) {
            $outcomes[$uid] = 'waiting';
        }
    }

    return $outcomes;
}

/**
 * The Message-ID a header block names, without brackets; '' for none.
 *
 * @param string $headers
 * @return string
 */
function ws_mail_fetch_message_id($headers)
{
    $parsed = pg_mail_parse(rtrim((string) $headers, "\r\n") . "\r\n\r\n");

    return (string) $parsed['message_id'];
}

/**
 * The Message-ID, the sender and the date a header block names, as
 * ws_mail_ingest() reads them: the ID without brackets, the address in lower
 * case (the customer's for a mail the box's former mailbox forwarded,
 * ws_mail_former_customer()); '' for none, 0 for no date.
 *
 * @param string     $headers
 * @param array|null $box ws_mail_boxes row
 * @return array message_id, from, date
 */
function ws_mail_fetch_head($headers, $box = null)
{
    $parsed = pg_mail_parse(rtrim((string) $headers, "\r\n") . "\r\n\r\n");
    $sender = ($box ? ws_mail_former_customer($parsed, $box) : null) ?: $parsed['from'];

    return array(
        'message_id' => (string) $parsed['message_id'],
        'from'       => mb_substr(strtolower(trim((string) ($sender['email'] ?? ''))), 0, 255),
        'date'       => max(0, (int) ($parsed['date'] ?? 0)),
    );
}

/**
 * What a read does with one candidate, from its headers: gone (between the
 * search and the fetch), known (already in the box: marked or moved, not
 * downloaded), imported (an old mail copied into the mailbox before its
 * first read: left as it is), large (over the limit, left in the box), held (its sender
 * is over the hourly limit in this run already: left as it is without a
 * download, so one sender's flood does not spend every download of the run
 * and keep the mail behind it waiting), end (the run's downloads or its
 * time are spent: a download started with too little time left broke the
 * session, and the mail taken before it was never marked) or download. Pure.
 *
 * @param array|null $head          the header FETCH item, null when gone
 * @param bool       $known
 * @param string     $sender        ws_mail_fetch_head()'s from
 * @param array      $held_senders  address => true, held in this run
 * @param int        $downloads     done in this run
 * @param float|null $left          seconds left of the session, null for no limit
 * @param bool       $imported      ws_mail_fetch_imported()
 * @return string gone | known | imported | large | held | end | download
 */
function ws_mail_fetch_step($head, $known, $sender, $held_senders, $downloads, $left = null, $imported = false)
{
    if (!is_array($head)) {
        return 'gone';
    }

    if ($known) {
        return 'known';
    }

    if ($imported) {
        return 'imported';
    }

    if ((int) ($head['RFC822.SIZE'] ?? 0) > WS_MAIL_FETCH_MAX_BYTES) {
        return 'large';
    }

    if (((string) $sender !== '') && isset($held_senders[(string) $sender])) {
        return 'held';
    }

    if (($left !== null) && ((float) $left < WS_MAIL_FETCH_KEEP)) {
        return 'end';
    }

    return ((int) $downloads >= WS_MAIL_FETCH_MAX) ? 'end' : 'download';
}

/**
 * What one ws_mail_ingest() answer means for the mailbox: taken (marked or
 * moved, the position passes it), held (left untouched, the position stops
 * before it) or stop (the box itself is wrong: its channel is gone or
 * nothing could be saved; the run ends and says why).
 *
 * @param array $result ws_mail_ingest()
 * @return string taken | held | stop
 */
function ws_mail_fetch_outcome($result)
{
    if ($result['status'] === 'held') {
        return 'held';
    }

    if (($result['status'] === 'refused') && in_array((string) $result['reason'], array('no_channel', 'not_saved'), true)) {
        return 'stop';
    }

    return 'taken';
}

/**
 * Reads one box.
 *
 * @param array $box a ws_mail_boxes row
 * @return array ok, error, detail, stored (mails brought in), skipped (larger
 *               than the limit, left in the box)
 */
function ws_mail_fetch($box)
{
    if (!function_exists('pg_imap_connect')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/imap_client.php');
    }

    require_once(__DIR__ . '/mail_sent_folder.php');

    $box_id = (int) $box['id'];
    $lock = 'pg_ws_mail_' . $box_id;
    $out = array('ok' => false, 'error' => '', 'detail' => '', 'stored' => 0, 'skipped' => 0);

    // One reader per box: a second job tick, or a run started by hand.
    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 0)") !== 1) {
        return array_merge($out, array('error' => 'locked'));
    }

    $result = ws_mail_fetch_box($box, $out);
    $now = time();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_settings.php');

    $set = "checked_at = '" . $now . "', last_error = '" . e($result['ok'] ? ($result['skipped'] ? ws_mail_last_error('too_large', '') : '') : ws_mail_last_error($result['error'], $result['detail'])) . "'"
        . ($result['ok'] ? ", ok_at = '" . $now . "'" : '');

    // The bound of the old mail goes with the position of the read that found
    // it. A box saved meanwhile keeps its settings, and the next read starts
    // by date again.
    if (isset($result['import'], $result['uidvalidity']) && !ws_mail_fetch_import_keep($box, $result['import'])) {
        unset($result['uidvalidity']);
    }

    if (isset($result['uidvalidity'])) {
        $set .= ", uidvalidity = '" . (int) $result['uidvalidity'] . "', last_uid = '" . (int) $result['last_uid'] . "'";
    }

    if (isset($result['sent_uidvalidity'])) {
        $set .= ", sent_uidvalidity = '" . (int) $result['sent_uidvalidity'] . "', sent_last_uid = '" . (int) $result['sent_last_uid'] . "'";
    }

    db("UPDATE ws_mail_boxes SET " . $set . " WHERE id = '" . $box_id . "'");
    db("SELECT RELEASE_LOCK('" . e($lock) . "')");

    unset($result['uidvalidity'], $result['last_uid'], $result['sent_uidvalidity'], $result['sent_last_uid'], $result['import']);

    return $result;
}

/**
 * Writes the bound of the old mail into the box's settings, only while they
 * are the ones the read began with.
 *
 * @param array $box    ws_mail_boxes row
 * @param array $import ws_mail_fetch_import_of()
 * @return bool
 */
function ws_mail_fetch_import_keep($box, $import)
{
    $settings = ws_mail_box_settings($box);

    if (($settings['import'] ?? null) == $import) {
        return true;
    }

    $settings['import'] = $import;

    return (bool) db("UPDATE ws_mail_boxes SET settings = '" . e(json_encode($settings)) . "'
            WHERE id = '" . (int) $box['id'] . "' AND BINARY settings = '" . e((string) $box['settings']) . "'")
        && (mysqli_affected_rows(db::$con) > 0);
}

/**
 * The IMAP half of ws_mail_fetch(), under the box's lock.
 *
 * @param array $box
 * @param array $out
 * @return array $out, with uidvalidity and last_uid when the position moves
 */
function ws_mail_fetch_box($box, $out)
{
    $settings = ws_mail_box_settings($box);

    if ((string) ($settings['host'] ?? '') === '') {
        return array_merge($out, array('error' => 'no_server'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_settings.php');

    $credentials = ws_mail_box_credentials($box);

    if (!$credentials['ok']) {
        return array_merge($out, array('error' => $credentials['error'], 'detail' => $credentials['detail']));
    }

    $connected = pg_imap_connect((string) $settings['host'], (int) ($settings['port'] ?? 993), array('budget' => WS_MAIL_FETCH_BUDGET));

    if (!$connected['ok']) {
        return array_merge($out, array('error' => $connected['error'], 'detail' => $connected['detail']));
    }

    $session = $connected['session'];
    $failed = function () use (&$session, &$out) {
        $said = array_merge($out, array('error' => $session['error'] ?: 'protocol', 'detail' => $session['detail']));
        pg_imap_logout($session);
        return $said;
    };

    if (!ws_mail_box_login($session, $box, $credentials)) {
        return $failed();
    }

    $selected = pg_imap_select($session, (string) $box['folder'], false);

    if (!$selected['ok'] || ($selected['uidvalidity'] <= 0)) {
        return $failed();
    }

    $plan = ws_mail_fetch_plan($box, $selected);
    $found = pg_imap_uid_search($session, $plan['criteria']);

    if ($found === null) {
        return $failed();
    }

    $import = $plan['reset'] ? ws_mail_fetch_import_of($box, $selected['uidnext'], $found) : (array) ($settings['import'] ?? array());
    $candidates = ws_mail_fetch_candidates($found, $plan['reset'], (int) $box['last_uid']);
    $outcomes = array_fill_keys($candidates, 'waiting');
    $taken = array();
    $stop = null;

    if ($candidates) {
        $heads = pg_imap_uid_fetch($session, $candidates, '(UID RFC822.SIZE BODY.PEEK[HEADER.FIELDS (MESSAGE-ID FROM REPLY-TO DATE)])');

        if ($heads === null) {
            return $failed();
        }

        // Mails already in the box, by Message-ID, are not downloaded again.
        $hashes = array();
        $senders = array();
        $dates = array();

        foreach ($heads as $uid => $head) {
            $parsed = ws_mail_fetch_head((string) pg_imap_fetch_section($head, 'BODY[HEADER'), $box);
            $senders[$uid] = $parsed['from'];
            $dates[$uid] = $parsed['date'];

            if ($parsed['message_id'] !== '') {
                $hashes[$uid] = ws_mail_hash($parsed['message_id'], '');
            }
        }

        $known = array();

        if ($hashes) {
            foreach ((array) db_items("SELECT rfc_message_hash FROM ws_mail_items WHERE box_id = '" . (int) $box['id'] . "'
                AND rfc_message_hash IN ('" . implode("','", array_map('e', array_values($hashes))) . "')") as $row) {
                $known[(string) $row['rfc_message_hash']] = true;
            }
        }

        $downloads = 0;
        $held_senders = array();

        foreach ($candidates as $uid) {
            $step = ws_mail_fetch_step($heads[$uid] ?? null, isset($hashes[$uid], $known[$hashes[$uid]]), $senders[$uid] ?? '', $held_senders, $downloads,
                (float) $session['deadline'] - microtime(true), ws_mail_fetch_imported($uid, $dates[$uid] ?? 0, $import));

            if ($step === 'end') {
                break;
            }

            if ($step === 'held') {
                $outcomes[$uid] = 'held';
                continue;
            }

            if ($step !== 'download') {
                $outcomes[$uid] = 'done';

                if ($step === 'known') {
                    $taken[] = $uid;
                } elseif ($step === 'large') {
                    $out['skipped']++;
                }

                continue;
            }

            $body = pg_imap_uid_fetch($session, array($uid), '(UID BODY.PEEK[])');
            $downloads++;

            if (($body === null) || !isset($body[$uid])) {
                break;
            }

            $raw = (string) pg_imap_fetch_section($body[$uid], 'BODY[]');

            // A box that reads bounces records a failure of the site's own
            // mail (its return path's token signs the address) and files the
            // report out of the channel: marked or moved as taken mail.
            if (ws_mail_fetch_records_bounce($box, $raw)) {
                $outcomes[$uid] = 'done';
                $taken[] = $uid;
                $out['bounces'] = (int) ($out['bounces'] ?? 0) + 1;
                continue;
            }

            $ingested = ws_mail_ingest($raw, $box);
            $outcome = ws_mail_fetch_outcome($ingested);

            if ($outcome === 'stop') {
                $stop = $ingested['reason'];
                break;
            }

            if ($outcome === 'held') {
                $outcomes[$uid] = 'held';

                if (($senders[$uid] ?? '') !== '') {
                    $held_senders[$senders[$uid]] = true;
                }

                continue;
            }

            $outcomes[$uid] = 'done';
            $taken[] = $uid;

            if ($ingested['status'] === 'stored') {
                $out['stored']++;
            }
        }
    }

    $marked = ($session['error'] === '');
    $after = $marked ? ws_mail_fetch_after($session, (string) $box['after_fetch'], (string) ($settings['move_folder'] ?? ''), $taken) : '';
    // A mark or move the broken session could not finish counts as not run.
    $marked = $marked && ($session['error'] === '');
    $outcomes = ws_mail_fetch_unmarked($outcomes, $taken, $marked);

    if (ws_mail_fetch_position_known($plan['reset'], $outcomes, $selected['uidnext'])) {
        $out['uidvalidity'] = $selected['uidvalidity'];

        if ($plan['reset']) {
            $out['import'] = $import;
        }

        $out['last_uid'] = ws_mail_fetch_cursor((int) $box['last_uid'], $plan['reset'], $selected['uidnext'], $outcomes);
    }

    if ($session['error'] !== '') {
        return $failed();
    }

    // The Sent folder after the box's own (mail_sent_folder.php), with what
    // is left of the session's time; its failure never fails the box.
    if (ws_mail_sent_due($settings, ws_mail_sent_ready(), (float) $session['deadline'] - microtime(true))) {
        $sent = ws_mail_sent_read($session, $box, $settings);

        if ($sent) {
            $out = array_merge($out, $sent);
        }
    }

    pg_imap_logout($session);

    if ($stop !== null) {
        return array_merge($out, array('error' => $stop));
    }

    if ($after !== '') {
        return array_merge($out, array('error' => $after));
    }

    return array_merge($out, array('ok' => true));
}

/**
 * Marks the mail a read took as read, or moves it to the box's folder for
 * read mail. A move the server refuses (the folder is not there) leaves the
 * mail where it was and is the run's error, so the box's state says so;
 * the session stays usable for the Sent folder after it.
 *
 * @param array  $session
 * @param string $after_fetch seen | move
 * @param string $move_folder
 * @param int[]  $taken
 * @return string '' when done, else move_folder
 */
function ws_mail_fetch_after(&$session, $after_fetch, $move_folder, $taken)
{
    if (!$taken) {
        return '';
    }

    if ((string) $after_fetch === 'move') {
        return pg_imap_uid_move($session, $taken, (string) $move_folder) ? '' : 'move_folder';
    }

    pg_imap_uid_mark_seen($session, $taken);

    return '';
}

/**
 * Whether a downloaded mail is a bounce of the site's own mail that this
 * box records: the box reads bounces, the mail is a delivery failure or a
 * complaint (pg_mail_parse_dsn()) and one of its return-path tokens signs
 * the address it reports. Anything else goes to ws_mail_ingest() as before.
 *
 * @param array  $box
 * @param string $raw
 * @return bool
 */
function ws_mail_fetch_records_bounce($box, $raw)
{
    $settings = ws_mail_box_settings($box);

    if (empty($settings['reads_bounces']) || !function_exists('pg_mail_bounce_record_dsn') || !pg_mail_bounce_tokens_in($raw)) {
        return false;
    }

    $dsn = pg_mail_parse_dsn($raw);
    $match = pg_mail_bounce_dsn_match($dsn, pg_mail_bounce_key());

    // The same report read again (a held mail before it keeps the position,
    // or a renumbered folder's date search finds it) is taken without a
    // second record: each soft one counted again blocked the address.
    if (($match !== null) && ws_mail_fetch_bounce_known(pg_mail_bounce_row($match['address']), $dsn)) {
        return true;
    }

    return pg_mail_bounce_record_dsn($dsn);
}

/**
 * Whether a bounce report is the one the address's record already holds:
 * the same returned message and the same kind. Pure.
 *
 * @param array|null $row mail_bounces row (kind, message_id), null for none
 * @param array      $dsn pg_mail_parse_dsn() (kind, original_id)
 * @return bool
 */
function ws_mail_fetch_bounce_known($row, $dsn)
{
    // Kept cut to its column (pg_mail_bounce_record()).
    $original = substr(trim((string) ($dsn['original_id'] ?? '')), 0, 255);

    return is_array($row) && ($original !== '') && ((string) ($row['message_id'] ?? '') === $original)
        && ((string) ($row['kind'] ?? '') === (string) ($dsn['kind'] ?? ''));
}

/**
 * Reads every box that is on, has a server and was not read in the last
 * minute, the longest waiting first, until $budget seconds are spent.
 *
 * @param int $budget
 * @return array boxes (read), stored, failed
 */
function ws_mail_fetch_run($budget = 40)
{
    $summary = array('boxes' => 0, 'stored' => 0, 'failed' => 0);

    if (!ws_mail_ready()) {
        return $summary;
    }

    $until = microtime(true) + (int) $budget;

    foreach ((array) db_items("SELECT * FROM ws_mail_boxes
        WHERE enabled = 1 AND transport = 'imap' AND settings LIKE '%\"host\":\"_%' AND checked_at <= '" . (time() - WS_MAIL_FETCH_EVERY) . "'
        ORDER BY checked_at, id LIMIT 50") as $box) {
        // A box needs its whole budget; one that cannot have it waits.
        if (microtime(true) + WS_MAIL_FETCH_BUDGET > $until) {
            break;
        }

        $result = ws_mail_fetch($box);

        if ($result['error'] === 'locked') {
            continue;
        }

        $summary['boxes']++;
        $summary['stored'] += $result['stored'];
        $summary['failed'] += $result['ok'] ? 0 : 1;
    }

    return $summary;
}
