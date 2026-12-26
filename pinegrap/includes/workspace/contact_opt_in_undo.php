<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the e-mail opt-in on Undo of a contact change
 * (agent_tiers.php). A change that gives a contact another address, turns its
 * opt-in or makes a contact can switch the opt-in of every contact with the
 * address (ws_change_contact_address_kept()). What it switched is kept with
 * the change, and Undo gives exactly that back, an opt-in only while it is
 * certain that nobody answered it since.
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
 * The most contacts of an address a change keeps the opt-in of; past it
 * nothing is kept and Undo leaves the opt-outs.
 */
define('WS_CONTACT_OPT_IN_MAX', 500);

/**
 * How long after its contact's write a change's own row is stamped at most.
 */
define('WS_CONTACT_OPT_IN_WRITE_SECONDS', 2);

/**
 * The contacts with one of these addresses, and the contact itself.
 *
 * @param string[] $addresses
 * @param int      $contact_id 0 for one that is not made yet
 * @return array|null id => row (id, email_address, opt_in, timestamp, and
 *                    opt_in_unasked where the column is there); null when
 *                    they cannot be read or are too many
 */
function ws_contact_opt_in_rows($addresses, $contact_id)
{
    $where = array();
    $addresses = array_filter(array_map('trim', array_map('strval', $addresses)), 'strlen');

    if ($addresses) {
        $where[] = pg_email_addresses_sql('email_address', $addresses);
    }

    if ((int) $contact_id > 0) {
        $where[] = "id = '" . (int) $contact_id . "'";
    }

    if (!$where) {
        return array();
    }

    $found = db_items("SELECT id, email_address, opt_in, " . (pg_contact_unasked_ready() ? 'opt_in_unasked, ' : '') . "timestamp FROM contacts WHERE (" . implode(') OR (', $where) . ") ORDER BY id LIMIT " . (WS_CONTACT_OPT_IN_MAX + 1));

    if (!is_array($found) || (count($found) > WS_CONTACT_OPT_IN_MAX)) {
        return null;
    }

    $rows = array();

    foreach ($found as $row) {
        $rows[(int) $row['id']] = $row;
    }

    return $rows;
}

/**
 * What the write of a contact is about to touch, read before it. Null when
 * it writes neither the address nor the opt-in, or when what is answered
 * later could not be read.
 *
 * @param array|null $record the contact before the write, null for a new one
 * @param array      $values field => new value
 * @return array|null
 */
function ws_contact_opt_in_watch($record, $values)
{
    if ((!array_key_exists('email', $values) && !array_key_exists('opt_in', $values)) || !pg_consent_log_ready() || !pg_audit_ready()) {
        return null;
    }

    $addresses = array((string) ($record['email_address'] ?? ''), (string) ($values['email'] ?? ''));
    $rows = ws_contact_opt_in_rows($addresses, (int) ($record['id'] ?? 0));

    // Read before the write: an answer that comes while it runs is newer.
    return ($rows === null) ? null : array(
        'addresses' => $addresses,
        'rows'      => $rows,
        'consent'   => (int) db_value("SELECT MAX(id) FROM consent_log"),
    );
}

/**
 * What the write switched, read after it and its audit lines.
 *
 * @param array|null $watch      ws_contact_opt_in_watch()
 * @param int        $contact_id the contact written
 * @return array|null
 */
function ws_contact_opt_in_journal($watch, $contact_id)
{
    if (!is_array($watch)) {
        return null;
    }

    $after = ws_contact_opt_in_rows($watch['addresses'], (int) $contact_id);

    if ($after === null) {
        return null;
    }

    return ws_contact_opt_in_switched($watch['rows'], $after, $contact_id)
        + array('consent' => (int) $watch['consent'], 'own' => ws_contact_opt_in_own_rows($watch, $contact_id), 'audit' => (int) db_value("SELECT MAX(id) FROM audit_log"));
}

/**
 * The consent log rows the write itself added (pg_consent_log_staff()): they
 * are the change, not an answer given since.
 *
 * @param array $watch      ws_contact_opt_in_watch()
 * @param int   $contact_id the contact written
 * @return int[]
 */
function ws_contact_opt_in_own_rows($watch, $contact_id)
{
    $who = array("contact_id = '" . (int) $contact_id . "'");

    foreach (array_filter(array_map('pg_privacy_person_token', $watch['addresses']), 'strlen') as $token) {
        $who[] = "person_token = '" . e($token) . "'";
    }

    return array_map('intval', array_column((array) db_items("SELECT id FROM consent_log WHERE id > '" . (int) $watch['consent'] . "' AND source IN ('panel', 'api') AND (" . implode(' OR ', $who) . ") ORDER BY id"), 'id'));
}

/**
 * The opt-ins two readings of the contacts differ in, with the last-change
 * time of each contact that is opted out after the write. Pure.
 *
 * @param array $before     id => row
 * @param array $after      id => row
 * @param int   $contact_id the contact written: its opt-in before is kept
 *                          also when it did not change
 * @return array was (id => 0 | 1), stamps (id => timestamp)
 */
function ws_contact_opt_in_switched($before, $after, $contact_id)
{
    $was = array();
    $stamps = array();

    foreach ($after as $id => $row) {
        $now = ((int) $row['opt_in'] === 1) ? 1 : 0;

        if (isset($before[$id])) {
            $held = ((int) $before[$id]['opt_in'] === 1) ? 1 : 0;

            if (($held !== $now) || ((int) $id === (int) $contact_id)) {
                $was[(int) $id] = $held;
            }
        }

        if (($now === 0) || ((int) $id === (int) $contact_id)) {
            $stamps[(int) $id] = (int) $row['timestamp'];
        }
    }

    return array('was' => $was, 'stamps' => $stamps);
}

/**
 * Keeps the journal with the change: beside its e-mail item, else its opt-in.
 *
 * @param int        $change_id ws_ai_changes
 * @param array      $fields    the change's items
 * @param array|null $journal   ws_contact_opt_in_journal()
 * @return void
 */
function ws_contact_opt_in_keep($change_id, $fields, $journal)
{
    if (!is_array($journal)) {
        return;
    }

    foreach (array('email', 'opt_in') as $name) {
        foreach ($fields as $at => $item) {
            if (($item['name'] ?? '') === $name) {
                $fields[$at]['opt_in_was'] = $journal;
                db("UPDATE ws_ai_changes SET fields = '" . e(json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "' WHERE id = '" . (int) $change_id . "'");

                return;
            }
        }
    }
}

/**
 * The journal of a change, null for one without it. Pure.
 *
 * @param array $fields the change's items
 * @return array|null
 */
function ws_contact_opt_in_kept($fields)
{
    foreach ($fields as $item) {
        $journal = $item['opt_in_was'] ?? null;

        if (is_array($journal) && is_array($journal['was'] ?? null) && is_array($journal['stamps'] ?? null) && isset($journal['consent'], $journal['audit'])) {
            return $journal;
        }
    }

    return null;
}

/**
 * What a person's consent rows say of e-mail marketing: the answer given
 * after a row of the log ('' for none; the last one written counts, an answer
 * pulled from İYS carries an older time), and whether the last one refuses.
 * Pure.
 *
 * @param array[] $rows consent_log rows
 * @param int     $mark the last row when the change was made
 * @param int[]   $own  the rows the change itself wrote, which do not count
 * @return array since, refused
 */
function ws_contact_opt_in_answers($rows, $mark, $own = array())
{
    $since = '';
    $last = (int) $mark;
    $mine = array();

    foreach ($rows as $row) {
        if ((($row['channel'] ?? '') !== 'email') || (($row['purpose'] ?? '') !== 'marketing') || (($row['status'] ?? '') === 'pending') || in_array((int) $row['id'], array_map('intval', (array) $own), true)) {
            continue;
        }

        $mine[] = $row;

        if ((int) $row['id'] > $last) {
            $last = (int) $row['id'];
            $since = (string) $row['status'];
        }
    }

    $current = pg_consent_log_current($mine);

    return array('since' => $since, 'refused' => (($current['email:marketing']['status'] ?? '') === 'refused'));
}

/**
 * Whether every contact that refused is one the change left opted out, not
 * written since (a contact nobody asked says nothing): a repeated unsubscribe of a contact that is off already
 * shows only in its last-change time. Pure.
 *
 * @param array $rows      the contacts now, id => row
 * @param array $stamps    the journal's
 * @param array $explained id => true: written by another Workspace change
 * @return bool
 */
function ws_contact_opt_in_untouched($rows, $stamps, $explained)
{
    foreach ($rows as $id => $row) {
        if (pg_contact_refused($row)
            && (!isset($stamps[$id]) || (((int) $stamps[$id] !== (int) $row['timestamp']) && empty($explained[$id])))) {
            return false;
        }
    }

    return true;
}

/**
 * The opt-in a contact gets back. Pure.
 *
 * @param int  $was     before the change
 * @param int  $now
 * @param bool $sure    certain that nobody answered since
 * @param bool $yes     somebody turned it on since
 * @param bool $refused the address it goes back to refused since
 * @return int 0 | 1
 */
function ws_contact_opt_in_back($was, $now, $sure, $yes, $refused)
{
    if ($refused) {
        return 0;
    }

    if ($was === $now) {
        return $now;
    }

    return ($was === 1) ? ($sure ? 1 : 0) : ($yes ? 1 : 0);
}

/**
 * The opted-out contacts whose newer last-change time another Workspace
 * change explains; what that one did to an opt-in is in the audit trail.
 *
 * @param array $rows      id => row
 * @param array $stamps    the journal's
 * @param int   $change_id the change being undone, which explains nothing: its
 *                         row carries the time of this Undo already
 * @return array id => true
 */
function ws_contact_opt_in_explained($rows, $stamps, $change_id)
{
    $explained = array();

    foreach ($rows as $id => $row) {
        $at = (int) $row['timestamp'];

        if (isset($stamps[$id]) && ($at !== (int) $stamps[$id])
            && ((int) db_value("SELECT COUNT(*) FROM ws_ai_changes
                WHERE id <> '" . (int) $change_id . "' AND record_type = 'contact' AND record_id = '" . (int) $id . "'
                    AND ((decided_at BETWEEN '" . $at . "' AND '" . ($at + WS_CONTACT_OPT_IN_WRITE_SECONDS) . "')
                        OR (undone_at BETWEEN '" . ($at - WS_CONTACT_OPT_IN_WRITE_SECONDS) . "' AND '" . $at . "'))") > 0)) {
            $explained[$id] = true;
        }
    }

    return $explained;
}

/**
 * Whether the audit trail saw a contact's opt-in or İYS status written after
 * a line of it.
 *
 * @param int $contact_id
 * @param int $mark
 * @return bool
 */
function ws_contact_opt_in_audited($contact_id, $mark)
{
    return (int) db_value("SELECT COUNT(*) FROM audit_log
        WHERE entity_type = 'contact' AND entity_id = '" . (int) $contact_id . "' AND id > '" . (int) $mark . "'
            AND (after_json LIKE '%\"opt_in\"%' OR after_json LIKE '%\"iys_email_status\"%')") > 0;
}

/**
 * Whether a refusal of an address may have come while no contact had it, so
 * that it left no trace: a complaint blocks the address alone, and an İYS
 * refusal is written to contacts only.
 *
 * @param string $email
 * @param bool   $away  the contact did not have the address meanwhile
 * @return bool
 */
function ws_contact_opt_in_unseen($email, $away)
{
    if (pg_mail_bounce_blocked_among(pg_mail_bounce_lookup_addresses($email))) {
        return true;
    }

    if (!$away) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/iys/client.php');

    return pg_iys_email_on();
}

/**
 * What Undo does to the opt-ins, read before it writes. Null when the change
 * touched none, or when it only moved the address and kept no journal: the
 * contact is then written as any other change writes it.
 *
 * @param array $change ws_ai_changes, as it was applied
 * @param array $record the contact now
 * @return array|null own (the contact's opt-in to write, null for a contact
 *                    that is deleted), stamp (its last-change time), keep
 *                    (an opt-out goes to the whole earlier address), others
 *                    (id => to, stamp), held (an opt-in stays off), log
 *                    (the addresses whose answer the consent log is told
 *                    after it: address => whether it refused before the
 *                    change), own_rows (what the change wrote there)
 */
function ws_contact_opt_in_plan($change, $record)
{
    $fields = json_decode((string) $change['fields'], true);
    $fields = is_array($fields) ? $fields : array();
    $items = array_column($fields, null, 'name');

    if (!isset($items['email']) && !isset($items['opt_in'])) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');

    $made = ((string) ($change['action'] ?? 'update') === 'create');
    $id = (int) $record['id'];
    $now = ((int) $record['opt_in'] === 1) ? 1 : 0;
    $here = (string) $record['email_address'];
    $back = (!$made && isset($items['email'])) ? (string) ($items['email']['from'] ?? '') : $here;
    $moved = pg_email_given($here, $back);
    $journal = ws_contact_opt_in_kept($fields);
    $rows = ($journal && pg_consent_log_ready() && pg_audit_ready()) ? ws_contact_opt_in_rows(array($here, $back), $id) : null;
    $plan = array('own' => null, 'stamp' => (int) $record['timestamp'], 'keep' => false, 'others' => array(), 'held' => false, 'log' => array(),
        'own_rows' => array_map('intval', (array) ($journal['own'] ?? array())));

    foreach (array_unique(array($here, $back)) as $address) {
        if (trim($address) !== '') {
            $before = ws_contact_opt_in_answers(pg_consent_log_rows(array('email' => $address)), $journal['consent'] ?? 0, $plan['own_rows']);
            $plan['log'][$address] = ($before['since'] === '') && $before['refused'];
        }
    }

    if ($rows === null) {
        if ($made || !isset($items['opt_in'])) {
            return null;
        }

        // An opt-in switched off cannot come back, one switched on goes off.
        return array('own' => 0, 'keep' => $moved, 'held' => !empty($items['opt_in']['from'])) + $plan;
    }

    $answers = function ($email, $contact_id) use ($journal, $plan) {
        return ws_contact_opt_in_answers(pg_consent_log_rows(array('email' => $email, 'contact_id' => $contact_id)), $journal['consent'], $plan['own_rows']);
    };

    $untouched = ws_contact_opt_in_untouched($rows, $journal['stamps'], ws_contact_opt_in_explained($rows, $journal['stamps'], (int) $change['id']));

    if (!$made) {
        $was = (int) ($journal['was'][$id] ?? $now);
        $of_back = $answers($back, 0);
        $of_person = $answers($back, $id);
        $of_here = $answers($here, 0);
        $audited = ws_contact_opt_in_audited($id, $journal['audit']);
        $since = ($of_person['since'] !== '') || ($of_here['since'] !== '');
        $refused = $moved && ($of_back['since'] === 'refused');

        // Somebody with the earlier address opted out while the contact was
        // away from it.
        foreach ($rows as $row_id => $row) {
            if ($moved && ($row_id !== $id) && pg_contact_refused($row) && !isset($journal['stamps'][$row_id]) && !pg_email_given($back, $row['email_address'])) {
                $refused = true;
            }
        }

        $sure = $untouched && !$since && !$of_person['refused'] && !$audited && !ws_contact_opt_in_unseen($back, $moved);
        $yes = $audited || ($of_person['since'] === 'granted') || ($of_here['since'] === 'granted');

        $plan['own'] = ws_contact_opt_in_back($was, $now, $sure, $yes, $refused);
        $plan['held'] = ($was === 1) && ($plan['own'] === 0);
        $plan['keep'] = $moved && ($plan['own'] === 0)
            && ($plan['held'] || $refused || ($of_person['since'] === 'refused') || ($of_here['since'] === 'refused'));
    }

    foreach ($journal['was'] as $other => $was) {
        $other = (int) $other;

        // Gone, or moved to an address the change had nothing to do with.
        if (($other === $id) || !isset($rows[$other]) || pg_email_given($here, $rows[$other]['email_address'])) {
            continue;
        }

        $of_other = $answers($here, $other);
        $audited = ws_contact_opt_in_audited($other, $journal['audit']);
        $on = ((int) $rows[$other]['opt_in'] === 1) ? 1 : 0;
        $sure = $untouched && ($of_other['since'] === '') && !$of_other['refused'] && !$audited && !ws_contact_opt_in_unseen($here, false);
        $to = ws_contact_opt_in_back((int) $was, $on, $sure, $audited || ($of_other['since'] === 'granted'), false);

        if ($to !== $on) {
            $plan['others'][$other] = array('to' => $to, 'stamp' => (int) $rows[$other]['timestamp']);
        } elseif ((int) $was !== $on) {
            $plan['held'] = $plan['held'] || ((int) $was === 1);
        }
    }

    return $plan;
}

/**
 * The SQL that sets the contact's own opt-in, put before its last-change
 * time in the UPDATE. An unsubscribe that came after the plan was read
 * stamped the contact, and holds. The mark of a contact nobody asked goes
 * with an opt-in that is switched and stays with a 0 that was there; it is
 * written first, as MySQL reads a column assigned before with its new value.
 *
 * @param array $plan ws_contact_opt_in_plan()
 * @return string
 */
function ws_contact_opt_in_set_sql($plan)
{
    $on = ((int) $plan['own'] === 1);
    $switched = $on ? "timestamp = '" . (int) $plan['stamp'] . "'" : "(opt_in = '1')";

    return (pg_contact_unasked_ready() ? "opt_in_unasked = IF(" . $switched . ", '0', opt_in_unasked), " : '')
        . ($on ? "opt_in = IF(" . $switched . ", '1', opt_in)" : "opt_in = '0'");
}

/**
 * After Undo wrote the contact back: an opt-out that stays holds for the
 * whole earlier address, and the other contacts get theirs back.
 *
 * @param array  $plan
 * @param int    $contact_id
 * @param string $here the address the change had given
 * @param string $back the contact's address now
 * @return void
 */
function ws_contact_opt_in_after($plan, $contact_id, $here, $back)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');

    $keep = $plan['keep'];

    if (!$keep && ((int) $plan['own'] === 1) && pg_email_given($here, $back)) {
        $keep = ((int) db_value("SELECT opt_in FROM contacts WHERE id = '" . (int) $contact_id . "'") !== 1);
    }

    if ($keep) {
        pg_email_keep_opt_out($contact_id, $back);
    }

    ws_contact_opt_in_others_back($plan);
}

/**
 * Tells the consent log what stands for the change's addresses once Undo has
 * written the contacts: a refusal while a contact of the address is one, else
 * a yes that takes back the no the change itself wrote, never one somebody
 * else gave. With no contact left the refusal from before the change stands
 * again.
 *
 * @param array $plan ws_contact_opt_in_plan()
 * @return void
 */
function ws_contact_opt_in_logged_back($plan)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent_staff.php');

    foreach ($plan['log'] as $address => $refused) {
        $address = (string) $address;
        $refusing = 0;
        $opted_in = 0;

        foreach ((array) ws_contact_opt_in_rows(array($address), 0) as $id => $row) {
            $refusing = (($refusing === 0) && pg_contact_refused($row)) ? $id : $refusing;
            $opted_in = (($opted_in === 0) && ((int) $row['opt_in'] === 1)) ? $id : $opted_in;
        }

        if (($refusing > 0) || ($refused && ($opted_in === 0))) {
            pg_consent_log_staff($refusing, $address, false);
        } elseif ($opted_in > 0) {
            $last = pg_consent_log_current(pg_consent_log_rows(array('email' => $address, 'contact_id' => $opted_in)))['email:marketing'] ?? array();

            if ((($last['status'] ?? '') === 'refused') && in_array((int) $last['id'], $plan['own_rows'], true)) {
                pg_consent_log_staff($opted_in, $address, true);
            }
        }
    }
}

/**
 * Gives the other contacts of the address the opt-in they had before the
 * change, with their audit lines.
 *
 * @param array $plan
 * @return void
 */
function ws_contact_opt_in_others_back($plan)
{
    if (!$plan['others']) {
        ws_contact_opt_in_logged_back($plan);

        return;
    }

    $audit_before = pg_audit_fetch_many('contacts', array_keys($plan['others']));

    foreach ($plan['others'] as $id => $other) {
        db("UPDATE contacts SET opt_in = '" . (int) $other['to'] . "'" . pg_contact_answered_sql() . " WHERE id = '" . (int) $id . "' AND timestamp = '" . (int) $other['stamp'] . "'");
    }

    pg_audit_record_many('update', 'contacts', $audit_before);
    ws_contact_opt_in_logged_back($plan);
}
