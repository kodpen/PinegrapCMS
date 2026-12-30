<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - whether anybody saw what the Site keeper mailed at once. Such
 * a mail goes to the first of the report addresses. Its link opens the panel
 * and an administrator signed in there has seen it: nothing acts from the
 * mail itself. Unseen after a set time it goes to the next address, and at
 * last to every administrator. "Away until" puts a deputy first for those
 * days. All of it is one row of config_text and holds codes and numbers, no
 * words of an assistant and no customer's data.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

define('WS_KEEPER_SEEN_ROW', 'ws_site_keeper_seen');

/** How long a mail waits to be seen: minutes by default, and the range it may be set in. */
define('WS_KEEPER_SEEN_WAIT', 120);
define('WS_KEEPER_SEEN_WAIT_LEAST', 15);
define('WS_KEEPER_SEEN_WAIT_MOST', 2880);

/** The most mails that wait at once: the oldest goes first. */
define('WS_KEEPER_SEEN_MOST', 30);

/**
 * The row read into its shape. Pure.
 *
 * @param string $text
 * @param int    $keeper_id the mails of another keeper count as none
 * @return array wait (minutes), away (until, deputy), mails (mark => at,
 *               step, last, lines, duty, trial)
 */
function ws_keeper_seen_read($text, $keeper_id)
{
    $kept = json_decode((string) $text, true);
    $kept = is_array($kept) ? $kept : array();
    $wait = is_int($kept['wait'] ?? null) ? $kept['wait'] : WS_KEEPER_SEEN_WAIT;

    return array(
        'wait'  => max(WS_KEEPER_SEEN_WAIT_LEAST, min(WS_KEEPER_SEEN_WAIT_MOST, $wait)),
        'away'  => array('until' => max(0, (int) ($kept['away']['until'] ?? 0)), 'deputy' => (string) ($kept['away']['deputy'] ?? '')),
        'mails' => (((int) ($kept['keeper'] ?? 0) === (int) $keeper_id) && is_array($kept['mails'] ?? null)) ? $kept['mails'] : array(),
    );
}

/**
 * Changes the row, read anew each time, so that two at once lose nothing.
 *
 * @param int      $keeper_id
 * @param callable $change gets ws_keeper_seen_read(), returns it changed
 * @return array|null as it was before, null where it could not be written
 */
function ws_keeper_seen_change($keeper_id, $change)
{
    for ($try = 0; $try < 5; $try++) {
        $kept = &pg_config_texts_kept();
        unset($kept[WS_KEEPER_SEEN_ROW]);
        $text = pg_config_text(WS_KEEPER_SEEN_ROW);
        $was = ws_keeper_seen_read($text, $keeper_id);
        $next = $change($was);

        if (($next === $was) || pg_config_text_claim(WS_KEEPER_SEEN_ROW, $text, (string) json_encode(array('keeper' => (int) $keeper_id) + $next, JSON_UNESCAPED_UNICODE))) {
            return $was;
        }
    }

    return null;
}

/**
 * Who is mailed, in order: the report addresses, with the deputy first while
 * somebody is away. A deputy is one of those addresses. Pure.
 *
 * @param string[] $to   ws_keeper_report_to()
 * @param array    $away until, deputy
 * @param int      $now
 * @return string[]
 */
function ws_keeper_seen_order($to, $away, $now)
{
    if (((int) $away['until'] <= (int) $now) || !in_array($away['deputy'], $to, true)) {
        return array_values($to);
    }

    return array_values(array_unique(array_merge(array($away['deputy']), $to)));
}

/**
 * Sends a matter's mail to the first of the list that takes it and keeps it
 * as unseen.
 *
 * @param array  $keeper
 * @param array  $lines ws_keeper_report_lines()
 * @param string $duty
 * @param bool   $trial
 * @param int    $now
 * @param bool   $keep a mail nobody took is kept, the last address's
 * @return array sent, why
 */
function ws_keeper_seen_send($keeper, $lines, $duty, $trial, $now, $keep = false)
{
    $row = ws_keeper_seen_read(pg_config_text(WS_KEEPER_SEEN_ROW), $keeper['id']);
    $to = ws_keeper_seen_order(ws_keeper_report_to($keeper), $row['away'], $now);
    $mark = bin2hex(random_bytes(12));
    $done = array('sent' => false, 'why' => 'no_address');
    $told = array();

    // An address the mail server does not take is passed over at once.
    foreach ($to as $address) {
        $told[] = $address;
        $done = ws_keeper_report_send($keeper, ws_keeper_matter_mail($lines, $duty, $trial, $mark, $keeper), $address, $keep && ($address === end($to)));

        if ($done['sent']) {
            break;
        }
    }

    if ($done['sent']) {
        ws_keeper_seen_change($keeper['id'], function ($row) use ($mark, $lines, $duty, $trial, $now, $told) {
            $row['mails'][$mark] = array('at' => (int) $now, 'last' => (int) $now, 'told' => $told, 'lines' => $lines, 'duty' => $duty, 'trial' => (bool) $trial);
            $row['mails'] = array_slice($row['mails'], -WS_KEEPER_SEEN_MOST, null, true);

            return $row;
        });
    }

    return $done;
}

/**
 * Sends each mail nobody has seen in time one step further: to the next
 * address that the mail server takes, else once to the administrators. It is
 * claimed before it goes, so of two jobs at once one sends it. Where nobody
 * at all took it, it is tried again after a quarter of an hour.
 *
 * @param array $keeper ws_site_keeper()
 * @param int   $now
 * @return int how many went on
 */
function ws_keeper_seen_look($keeper, $now)
{
    $sent = 0;
    $row = ws_keeper_seen_read(pg_config_text(WS_KEEPER_SEEN_ROW), $keeper['id']);

    foreach ($row['mails'] as $mark => $mail) {
        $mark = (string) $mark;

        if ((int) $mail['last'] + $row['wait'] * 60 > (int) $now) {
            continue;
        }

        // What becomes of it, null for its end; one seen meanwhile stays gone.
        $keep = function ($next, $was = null) use ($keeper, $mark) {
            return ws_keeper_seen_change($keeper['id'], function ($row) use ($mark, $next, $was) {
                if (!isset($row['mails'][$mark]) || (($was !== null) && ($row['mails'][$mark] !== $was))) {
                    return $row;
                }

                if ($next === null) {
                    unset($row['mails'][$mark]);
                } else {
                    $row['mails'][$mark] = $next;
                }

                return $row;
            });
        };
        $before = $keep(array('last' => (int) $now) + $mail, $mail);

        // Seen, or taken by another job, in this moment.
        if (!$before || (($before['mails'][$mark] ?? null) !== $mail)) {
            continue;
        }

        if (!empty($mail['lines']['pages']) || !empty($mail['lines']['changes'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_changed_told.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_pages_changed.php');
            $mail['lines']['pages'] = ws_keeper_pages_standing((array) ($mail['lines']['pages'] ?? array()), (int) ($mail['lines']['from']['run'] ?? 0));
            $mail['lines']['changes'] = ws_keeper_changes_standing((array) ($mail['lines']['changes'] ?? array()));

            // Whoever took the changes back has seen them: nothing is left to tell.
            if (!$mail['lines']['pages'] && !$mail['lines']['changes'] && empty($mail['lines']['saw']) && empty($mail['lines']['made'])) {
                $keep(null);
                continue;
            }
        }

        $told = $mail['told'];
        $build = ws_keeper_matter_mail($mail['lines'], (string) $mail['duty'], !empty($mail['trial']), $mark, $keeper);
        $done = array('sent' => false);

        foreach (array_diff(ws_keeper_seen_order(ws_keeper_report_to($keeper), $row['away'], $now), $told) as $address) {
            $told[] = $address;
            $done = ws_keeper_report_send($keeper, $build, $address);

            if ($done['sent']) {
                break;
            }
        }

        if ($done['sent']) {
            $keep(array('last' => (int) $now, 'told' => $told) + $mail);
            $sent++;
            continue;
        }

        $last = array_values(array_diff(ws_keeper_seen_administrators(), $told));
        $done = $last ? ws_keeper_report_deliver($last, ws_keeper_matter_mail($mail['lines'], (string) $mail['duty'], !empty($mail['trial']), '', $keeper)) : $done;

        if ($done['sent'] || (!$last && ($told === $mail['told']))) {
            $keep(null);
            $sent += $done['sent'] ? 1 : 0;
            continue;
        }

        // The mail server took none: the others wait for the next look too.
        $keep(array('last' => (int) $now - $row['wait'] * 60 + 900) + $mail);
        break;
    }

    return $sent;
}

/**
 * The e-mail addresses of the administrators whose accounts are open.
 *
 * @return string[]
 */
function ws_keeper_seen_administrators()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
    $ids = array_map('intval', ws_site_keeper_administrators());

    return $ids ? array_values(array_unique(array_filter(array_map('strval', (array) db_values("SELECT user_email FROM user WHERE user_id IN (" . implode(',', $ids) . ")"))))) : array();
}

/**
 * An administrator opened the mail's link in the panel: the matter is seen
 * and goes no further. A mark that is not known is nobody's concern.
 *
 * @param array|null $viewer
 * @param mixed      $mark
 * @return bool whether it was still unseen
 */
function ws_keeper_seen_mark($viewer, $mark)
{
    $keeper = ws_site_keeper();

    if (!ws_site_keeper_may($viewer) || !$keeper || !is_string($mark) || !preg_match('/\A[0-9a-f]{24}\z/', $mark)) {
        return false;
    }

    $before = ws_keeper_seen_change($keeper['id'], function ($row) use ($mark) {
        unset($row['mails'][$mark]);

        return $row;
    });

    return $before && isset($before['mails'][$mark]);
}

/**
 * Sets how long a mail waits to be seen, and who is away until when.
 *
 * @param array|null $viewer
 * @param mixed      $wait   minutes
 * @param mixed      $until  YYYY-MM-DD, the last day of it, '' for nobody away,
 *                           null to leave who is away as it is
 * @param mixed      $deputy one of the report addresses
 * @param int        $now
 * @return array ok, error, field
 */
function ws_keeper_seen_save($viewer, $wait, $until, $deputy, $now)
{
    $refuse = function ($error, $field = '') {
        return array('ok' => false, 'error' => $error, 'field' => $field);
    };

    if (!ws_site_keeper_may($viewer)) {
        return $refuse(lang('Only an administrator sets up or changes the Site keeper.'));
    }

    $keeper = ws_site_keeper();

    if (!is_numeric($wait) || ((int) $wait < WS_KEEPER_SEEN_WAIT_LEAST) || ((int) $wait > WS_KEEPER_SEEN_WAIT_MOST)) {
        return $refuse(lang(array('string' => 'Give {var:1} to {var:2} minutes.', 'vars' => array(WS_KEEPER_SEEN_WAIT_LEAST, WS_KEEPER_SEEN_WAIT_MOST))), 'wait');
    }

    $away = array('until' => 0, 'deputy' => '');

    if (($until !== null) && ((string) (is_scalar($until) ? $until : 'x') !== '')) {
        $day = (is_string($until) && preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $until, $part) && checkdate((int) $part[2], (int) $part[3], (int) $part[1]))
            ? (int) mktime(0, 0, 0, (int) $part[2], (int) $part[3] + 1, (int) $part[1]) : 0;

        if ($day <= (int) $now) {
            return $refuse(lang('Choose a day that is not over.'), 'until');
        }

        if (!is_string($deputy) || !in_array($deputy, ws_keeper_report_to($keeper), true)) {
            return $refuse(lang('Choose the deputy among the addresses under "Report to".'), 'deputy');
        }

        $away = array('until' => $day, 'deputy' => $deputy);
    }

    $written = $keeper ? ws_keeper_seen_change($keeper['id'], function ($row) use ($wait, $until, $away) {
        return array('wait' => (int) $wait, 'away' => ($until === null) ? $row['away'] : $away) + $row;
    }) : null;

    return $written ? array('ok' => true, 'error' => '', 'field' => '') : $refuse(lang('The Site keeper could not be saved. Try again.'));
}
