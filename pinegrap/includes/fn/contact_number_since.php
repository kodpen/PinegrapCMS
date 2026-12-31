<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Since when a contact number is today's holder's. An old database server can
 * give the number of a deleted contact out again, and the records of the one
 * who had it before still carry it. A record belongs to whoever had the
 * number on the day it was made, so a reader that shows, sends or counts a
 * person's records by their contact number leaves out those made up to the
 * last delete line of the number in the audit trail: the rows an erasure
 * leaves out for the same person (includes/fn/privacy_old_numbers.php). The
 * line of an erasure that deleted the contact is such a line too
 * (pg_contact_since_erased()).
 *
 * Every reader takes its condition from pg_contact_since_sql(), puts the rows
 * it has read through pg_contact_since_rows(), or asks pg_contact_since_holds()
 * about one record. A merge leaves the same rows where they are
 * (pg_contact_merge_left()), and a record is followed to the contact its own
 * was merged into by pg_contact_since_line(). One that goes the other way,
 * from a record to the card of the contact it names, takes that contact from
 * pg_contact_since_of(): an earlier holder's record takes no address and no
 * name of today's holder. A number never given again adds
 * nothing to a query. One given again before the audit trail was kept, or
 * whose delete line is gone, cannot be found.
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
 * The day a number became its holder's: that of its last delete line, 0 when
 * every line is of the holder themselves (the same address and no other
 * name), who only got their own number back. Pure.
 *
 * @param array[] $lines   the delete lines: at, email, first_name, last_name
 * @param array   $contact who has the number now: email, first_name, last_name
 * @return int
 */
function pg_contact_since_day(array $lines, array $contact)
{
    $since = 0;
    $others = false;

    foreach ($lines as $line) {
        $since = max($since, (int) $line['at']);
        $same = ((string) $contact['email'] !== '') && ((string) $line['email'] === (string) $contact['email'])
            && !pg_privacy_people_shared(array($line, $contact));
        $others = $others || !$same;
    }

    return $others ? $since : 0;
}

/**
 * Of these contact numbers, those somebody else had before, with the day each
 * became today's holder's. Asked once a request for a number; one no contact
 * has now is nobody's and is not in the answer.
 *
 * @param int[] $contact_ids
 * @return array  number => day
 */
function pg_contact_since_list(array $contact_ids)
{
    static $known = array();

    $ids = array_values(array_unique(array_filter(array_map('intval', $contact_ids), function ($id) {
        return $id > 0;
    })));
    $ask = array_values(array_filter($ids, function ($id) use ($known) {
        return !isset($known[$id]);
    }));

    if ($ask && pg_audit_ready()) {
        foreach (array_chunk($ask, 1000) as $chunk) {
            $known = pg_contact_since_read($chunk) + array_fill_keys($chunk, 0) + $known;
        }
    }

    return array_filter(array_intersect_key($known, array_flip($ids)));
}

/**
 * A delete line as pg_contact_since_day() reads it: when, and of whom. Pure.
 *
 * @param array $row created_at, label, before_json
 * @return array at, email, first_name, last_name
 */
function pg_contact_since_told(array $row)
{
    $before = json_decode((string) ($row['before_json'] ?? ''), true);

    return array(
        'at'         => (int) $row['created_at'],
        'email'      => pg_privacy_normalize_email($row['label']),
        'first_name' => (string) ($before['first_name'] ?? ''),
        'last_name'  => (string) ($before['last_name'] ?? ''),
    );
}

/**
 * Of the delete lines of one number, that of whoever a record made on a day
 * belongs to: the last line whose holder already had the number then. Pure.
 *
 * @param array[] $lines created_at, label, before_json, the oldest first
 * @param int     $at    when the record was made
 * @return array|null the line
 */
function pg_contact_since_line(array $lines, $at)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
    $lines = array_values($lines);
    $told = array_map('pg_contact_since_told', $lines);

    for ($index = count($lines) - 1; $index >= 0; $index--) {
        $since = pg_contact_since_day(array_slice($told, 0, $index), $told[$index]);

        if (($since === 0) || ((int) $at > $since)) {
            return $lines[$index];
        }
    }

    return null;
}

/**
 * The contact numbers the line of an erasure names, when the contacts went
 * with that line: an erasure not finished names them before. Pure.
 *
 * @param string $json its after_json
 * @return int[]
 */
function pg_contact_since_erased_ids($json)
{
    $after = json_decode((string) $json, true);

    if (!is_array($after) || !is_array($after['deleted'] ?? null) || empty($after['deleted']['contacts'])) {
        return array();
    }

    return array_values(array_filter(array_map('intval', explode(',', (string) ($after['contact_ids'] ?? '')))));
}

/**
 * The erasures that deleted the contact of one of these numbers, each as a
 * delete line without an address or a name: an erasure writes no line for the
 * contact itself. All of them are read once a request, by the index on type
 * and id.
 *
 * @param int[]|null $ids null for every number
 * @return array[] id, created_at, request_id, entity_id, action, label,
 *                 before_json, the oldest first
 */
function pg_contact_since_erased($ids = null)
{
    static $lines = null;

    if ($lines === null) {
        $lines = array();

        foreach (pg_audit_ready() ? (array) db_items("SELECT id, created_at, after_json FROM audit_log WHERE (entity_type = 'person') AND (entity_id = 0) AND (action = 'erase') AND (after_json LIKE '%\"contacts\":%') ORDER BY id") : array() as $row) {
            foreach (pg_contact_since_erased_ids($row['after_json']) as $number) {
                $lines[$number][] = array('id' => (int) $row['id'], 'created_at' => (int) $row['created_at'], 'request_id' => '', 'entity_id' => $number, 'action' => 'delete', 'label' => '', 'before_json' => '');
            }
        }
    }

    $found = ($ids === null) ? $lines : array_intersect_key($lines, array_flip(array_map('intval', $ids)));

    return $found ? array_merge(...array_values($found)) : array();
}

/**
 * pg_contact_since_list() read from the audit trail, by its index on the
 * record a line is of.
 *
 * @param int[] $ids
 * @return array  number => day
 */
function pg_contact_since_read(array $ids)
{
    $lines = array();

    foreach ((array) db_items("SELECT id, entity_id, created_at, label FROM audit_log WHERE (entity_type = 'contact') AND (action = 'delete') AND (entity_id IN (" . implode(', ', $ids) . "))") as $row) {
        $lines[(int) $row['entity_id']][] = $row;
    }

    foreach (pg_contact_since_erased($ids) as $row) {
        $lines[$row['entity_id']][] = $row;
    }

    if (!$lines) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
    $since = array();

    foreach ((array) db_items("SELECT id, email_address, first_name, last_name FROM contacts WHERE id IN (" . implode(', ', array_keys($lines)) . ")") as $contact) {
        $contact['email'] = pg_privacy_normalize_email($contact['email_address']);
        $told = array();

        foreach ($lines[(int) $contact['id']] as $row) {
            $line = array('at' => (int) $row['created_at'], 'email' => pg_privacy_normalize_email($row['label']));

            // The names are read only where the address is the holder's.
            if (($line['email'] !== '') && ($line['email'] === $contact['email'])) {
                $before = json_decode((string) db_value("SELECT before_json FROM audit_log WHERE id = '" . (int) $row['id'] . "'"), true);
                $line['first_name'] = (string) ($before['first_name'] ?? '');
                $line['last_name'] = (string) ($before['last_name'] ?? '');
            }

            $told[] = $line;
        }

        $since[(int) $contact['id']] = pg_contact_since_day($told, $contact);
    }

    return $since;
}

/**
 * Since when a contact number is today's holder's.
 *
 * @param int $contact_id
 * @return int  0 when nobody else had it
 */
function pg_contact_since($contact_id)
{
    return pg_contact_since_list(array($contact_id))[(int) $contact_id] ?? 0;
}

/**
 * Every number given again, for a job or a list that reads the records of
 * all contacts. Read once a request.
 *
 * @return array  number => day
 */
function pg_contact_since_all()
{
    static $all = null;

    if ($all === null) {
        $all = array();

        $gone = pg_audit_ready() ? array_values(array_unique(array_merge(pg_contact_since_deleted(), array_column(pg_contact_since_erased(), 'entity_id')))) : array();

        foreach (array_chunk($gone, 1000) as $chunk) {
            $all += pg_contact_since_list((array) db_values("SELECT id FROM contacts WHERE id IN (" . implode(', ', $chunk) . ")"));
        }
    }

    return $all;
}

/**
 * The numbers with a delete line. No index finds those lines, so the numbers
 * are kept with the last line read and only the lines after it are read. The
 * last thousand are read again: a line of a longer transaction shows late.
 *
 * @return int[]
 */
function pg_contact_since_deleted()
{
    $kept = pg_contact_since_kept(pg_config_text('contact_numbers_deleted'));
    $last = (int) db_value("SELECT MAX(id) FROM audit_log");

    // A trail shorter than the one read is another one: read whole.
    if ($last < $kept['line']) {
        $kept = pg_contact_since_kept('');
    }

    $found = db_values("SELECT DISTINCT entity_id FROM audit_log WHERE (id > '" . max(0, $kept['line'] - 1000) . "') AND (id <= '" . $last . "') AND (entity_type = 'contact') AND (action = 'delete')");

    if (!is_array($found)) {
        return $kept['ids'];
    }

    $ids = array_values(array_unique(array_merge($kept['ids'], array_map('intval', $found))));

    if ((count($ids) > count($kept['ids'])) || ($last >= $kept['line'] + 1000)) {
        // Too long a list is not saved and the trail is read whole each time.
        pg_config_text_save('contact_numbers_deleted', pg_contact_since_keep($last, $ids));
    }

    return $ids;
}

/**
 * The text pg_contact_since_deleted() keeps: the last line read and the
 * numbers in order, each as its distance from the one before. Pure.
 *
 * @param int   $line
 * @param int[] $ids
 * @return string
 */
function pg_contact_since_keep($line, array $ids)
{
    sort($ids);
    $steps = array();
    $before = 0;

    foreach ($ids as $id) {
        $steps[] = base_convert((string) ($id - $before), 10, 36);
        $before = $id;
    }

    return (int) $line . ':' . implode(',', $steps);
}

/**
 * pg_contact_since_keep() read back; a text it did not write is an empty
 * list, so the trail is read whole. Pure.
 *
 * @param string $text
 * @return array line, ids
 */
function pg_contact_since_kept($text)
{
    if (!preg_match('/^([0-9]+):([0-9a-z,]*)$/D', (string) $text, $part)) {
        return array('line' => 0, 'ids' => array());
    }

    $ids = array();
    $before = 0;

    foreach (($part[2] === '') ? array() : explode(',', $part[2]) as $step) {
        $before += (int) base_convert($step, 36, 10);
        $ids[] = $before;
    }

    return array('line' => (int) $part[1], 'ids' => $ids);
}

/**
 * Whether a record made then under this number is today's holder's.
 *
 * @param int $contact_id
 * @param int $at          when the record was made, 0 when it does not say
 * @return bool
 */
function pg_contact_since_holds($contact_id, $at)
{
    $since = pg_contact_since($contact_id);

    return ($since === 0) || ((int) $at > $since);
}

/**
 * The contact one record names, 0 when the record was made before the number
 * was today's holder's: nothing of today's card is the record's. The record
 * is read only for a number given again.
 *
 * @param string $table      one of pg_privacy_old_tables() with a day
 * @param int    $id         the record's
 * @param int    $contact_id the contact number on it
 * @return int
 */
function pg_contact_since_of($table, $id, $contact_id)
{
    if (pg_contact_since($contact_id) === 0) {
        return (int) $contact_id;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    $rows = (array) db_items("SELECT id, " . pg_privacy_old_tables()[$table][1] . " FROM " . $table . " WHERE id = '" . (int) $id . "'");

    return $rows ? (int) pg_contact_since_rows($table, array(array('contact_id' => (int) $contact_id) + $rows[0]))[0]['contact_id'] : 0;
}

/**
 * The condition that leaves out the records of a table made before their
 * number was today's holder's, to be put after the reader's own by contact.
 *
 * @param string         $table    one of pg_privacy_old_tables()
 * @param int|int[]|null $contacts the numbers the reader looks for, null for
 *                                 every contact's
 * @param string         $alias    the table's name in the query, its own when ''
 * @param string         $keep     a condition of the rows that stay however old
 * @return string  ' AND …', '' when none of the numbers was given again
 */
function pg_contact_since_sql($table, $contacts, $alias = '', $keep = '')
{
    $since = ($contacts === null) ? pg_contact_since_all() : pg_contact_since_list((array) $contacts);

    if ($since && ($table === 'ws_channels')) {
        $tied = array_keys(pg_contact_since_channels_tied($since));

        if ($tied) {
            $keep = (($keep === '') ? '' : '(' . $keep . ') OR ') . (($alias === '') ? $table : $alias) . '.id IN (' . implode(', ', $tied) . ')';
        }
    }

    $sides = $since ? pg_contact_since_browser_sides($since, pg_contact_since_browser_days($table, array_keys($since))) : array();
    $id = (($alias === '') ? $table : $alias) . '.id';

    if (!empty($sides['theirs'])) {
        $keep = (($keep === '') ? '' : '(' . $keep . ') OR ') . $id . ' IN (' . implode(', ', $sides['theirs']) . ')';
    }

    return $since ? pg_contact_since_condition($table, $since, $alias, $keep)
        . (!empty($sides['earlier']) ? ' AND (' . $id . ' NOT IN (' . implode(', ', $sides['earlier']) . '))' : '') : '';
}

/**
 * The rows made before the number they carry was today's holder's, for days
 * already read. A row that does not say when it was made is one of them; so
 * is, where the table has no day, every row of such a number. Pure.
 *
 * @param string $column the column with the contact number
 * @param string $day    the column with the day, '' for none
 * @param array  $since  number => day, not empty
 * @return string  true for such a row; NULL for one without a contact
 */
function pg_contact_since_older($column, $day, array $since)
{
    $made = '(' . $column . ' IN (' . implode(', ', array_map('intval', array_keys($since))) . '))';

    if ($day !== '') {
        $days = '';

        foreach ($since as $id => $at) {
            $days .= ' WHEN ' . (int) $id . ' THEN ' . (int) $at;
        }

        // An order that was never placed has NULL for its day.
        $made .= ' AND (COALESCE(' . $day . ', 0) <= CASE ' . $column . $days . ' END)';
    }

    return $made;
}

/**
 * The ERP accounts under a number that are an earlier holder's: older than
 * the day of the number, and not named by the card of its contact. An account
 * may be older than that day and still today's holder's, linked to them later;
 * their card names it then (contacts.erp_account_id). erp_accounts.contact_id
 * alone does not tell, as it stays when a contact is deleted.
 *
 * @param array  $since number => day, not empty
 * @param string $alias the name of erp_accounts in the query
 * @return string  true for such an account; NULL for one without a contact
 */
function pg_contact_since_account_older(array $since, $alias = 'erp_accounts')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    $older = pg_contact_since_older($alias . '.contact_id', $alias . '.' . pg_privacy_old_tables()['erp_accounts'][1], $since);

    if (!pg_schema_has('contacts', 'erp_account_id')) {
        return $older;
    }

    return $older . ' AND NOT EXISTS (SELECT 1 FROM contacts AS card WHERE (card.id = ' . $alias . '.contact_id) AND (card.erp_account_id = ' . $alias . '.id))';
}

/**
 * pg_contact_since_sql() for days already read. A row that does not say when
 * it was made is left out. IS NOT TRUE keeps the rows without a contact. Pure.
 *
 * @param string $table
 * @param array  $since  number => day
 * @param string $alias
 * @param string $keep
 * @return string
 */
function pg_contact_since_condition($table, array $since, $alias = '', $keep = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

    $day = pg_privacy_old_tables()[$table][1];
    $name = (($alias === '') ? $table : $alias) . '.';
    $made = pg_contact_since_older($name . 'contact_id', ($day === '') ? '' : $name . $day, $since);

    return ' AND (' . (($keep === '') ? '' : '(' . $keep . ') OR ') . '(' . $made . ') IS NOT TRUE)';
}

/**
 * The day of orders that have none yet: the order of a form's fee or of a
 * booking's deposit gets its day when it is paid, and until then was made
 * with its submission or booking.
 *
 * @param int[] $order_ids
 * @return array order id => day; one of neither is not in it
 */
function pg_contact_since_fee_days(array $order_ids)
{
    $in = implode(', ', array_filter(array_map('intval', $order_ids)));
    $days = array();

    foreach (($in === '') ? array() : array('forms' => 'submitted_timestamp', 'bookings' => 'created_at') as $table => $day) {
        foreach (pg_schema_has($table, 'order_id') ? (array) db_items("SELECT order_id, MIN(" . $day . ") AS made FROM " . $table . " WHERE order_id IN (" . $in . ") GROUP BY order_id") : array() as $row) {
            $days[(int) $row['order_id']] = (int) $row['made'];
        }
    }

    return $days;
}

/**
 * Rows of a table already read, with contact_id 0 on those made before their
 * number was today's holder's: the record stays, its contact is nobody.
 *
 * @param string  $table one of pg_privacy_old_tables() with a day
 * @param array[] $rows  with contact_id and the table's day; an order's id
 *                       too where it may be one not paid yet
 * @return array[]
 */
function pg_contact_since_rows($table, array $rows)
{
    $since = pg_contact_since_list(array_column($rows, 'contact_id'));

    if (!$since) {
        return $rows;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    $day = pg_privacy_old_tables()[$table][1];
    $undated = array();

    foreach (($table === 'orders') ? $rows : array() as $row) {
        if (isset($since[(int) $row['contact_id']]) && ((int) $row[$day] === 0)) {
            $undated[] = (int) ($row['id'] ?? 0);
        }
    }

    $days = pg_contact_since_fee_days($undated);
    $ties = pg_contact_since_browser_days($table, array_keys($since), array_column($rows, 'id'));
    $old = array();

    foreach ($rows as $index => $row) {
        $made = $ties[(int) ($row['id'] ?? 0)]['at'] ?? ((int) $row[$day] ?: ($days[(int) ($row['id'] ?? 0)] ?? 0));

        if (isset($since[(int) $row['contact_id']]) && ($made <= $since[(int) $row['contact_id']])) {
            $old[$index] = (int) ($row['id'] ?? 0);
        }
    }

    $tied = ($old && ($table === 'ws_channels')) ? pg_contact_since_channels_tied($since, $old) : array();

    foreach ($old as $index => $id) {
        if (($tied[$id] ?? 0) !== (int) $rows[$index]['contact_id']) {
            $rows[$index]['contact_id'] = 0;
        }
    }

    return $rows;
}

/**
 * When the browsers and visits of the visitor journey became a contact's: on
 * the day of the tie that gave them the number they have. A visit carries the
 * number its browser had by its last tie, one from before the first tie got it
 * by that one. The journey keeps each tie's day, the browser its last one.
 *
 * @param string     $table       lead_browsers or lead_visits; any other has no such day
 * @param int[]      $contact_ids
 * @param int[]|null $ids         rows of the table, null for all of these numbers
 * @return array row id => contact_id, made (the row's own day), at; a row of
 *               no known tie is not in it
 */
function pg_contact_since_browser_days($table, array $contact_ids, $ids = null)
{
    $numbers = implode(', ', array_filter(array_map('intval', $contact_ids)));
    $only = ($ids === null) ? '' : implode(', ', array_filter(array_map('intval', $ids)));
    $days = array();

    if (!in_array($table, array('lead_browsers', 'lead_visits'), true) || ($numbers === '') || (($ids !== null) && ($only === ''))) {
        return $days;
    }

    if ($table === 'lead_browsers') {
        foreach ((array) db_items("SELECT id, contact_id, created_at, tied_at FROM lead_browsers WHERE (tied_at > 0) AND (contact_id IN (" . $numbers . "))" . (($only !== '') ? " AND (id IN (" . $only . "))" : '')) as $row) {
            $days[(int) $row['id']] = array('contact_id' => (int) $row['contact_id'], 'made' => (int) $row['created_at'], 'at' => (int) $row['tied_at']);
        }

        return $days;
    }

    $ties = array();

    // Kind 1 is a tie (PG_LEAD_JOURNEY_TIE, includes/fn/lead_journey.php).
    foreach (array_merge(
        (array) db_items("SELECT id AS browser_id, contact_id, tied_at AS at FROM lead_browsers WHERE (tied_at > 0) AND (contact_id IN (" . $numbers . "))"),
        (array) db_items("SELECT lead_visits.browser_id, contact_journey.contact_id, contact_journey.at FROM contact_journey INNER JOIN lead_visits ON lead_visits.id = contact_journey.visit_id WHERE (contact_journey.kind = 1) AND (contact_journey.contact_id IN (" . $numbers . "))")
    ) as $tie) {
        $ties[$tie['browser_id'] . ' ' . $tie['contact_id']][] = (int) $tie['at'];
    }

    foreach ($ties ? (array) db_items("SELECT id, browser_id, contact_id, started_at FROM lead_visits WHERE (contact_id IN (" . $numbers . "))" . (($only !== '') ? " AND (id IN (" . $only . "))" : '')) : array() as $row) {
        $at = pg_contact_since_tie_of($ties[$row['browser_id'] . ' ' . $row['contact_id']] ?? array(), (int) $row['started_at']);

        if ($at > 0) {
            $days[(int) $row['id']] = array('contact_id' => (int) $row['contact_id'], 'made' => (int) $row['started_at'], 'at' => $at);
        }
    }

    return $days;
}

/**
 * The tie a visit has its number by: the last one before it, else the first
 * after it. Pure.
 *
 * @param int[] $ties the days its browser was tied to that number
 * @param int   $started_at
 * @return int 0 for none
 */
function pg_contact_since_tie_of(array $ties, $started_at)
{
    $before = array_filter($ties, function ($at) use ($started_at) {
        return $at <= $started_at;
    });

    return $before ? max($before) : ($ties ? min($ties) : 0);
}

/**
 * Of rows with the day of their tie, those that are on the other side of the
 * day of their number than their own day says. Pure.
 *
 * @param array $since number => day
 * @param array $days  pg_contact_since_browser_days()
 * @return array theirs (today's holder's though older), earlier (an earlier
 *               holder's though newer): row ids
 */
function pg_contact_since_browser_sides(array $since, array $days)
{
    $sides = array('theirs' => array(), 'earlier' => array());

    foreach ($days as $id => $row) {
        $day = $since[$row['contact_id']] ?? 0;

        if (($row['at'] > $day) !== ($row['made'] > $day)) {
            $sides[($row['at'] > $day) ? 'theirs' : 'earlier'][] = (int) $id;
        }
    }

    return $sides;
}

/**
 * The channels from before the day that were tied to today's holder by hand
 * after it. The tie has no day of its own; the line the save writes in the
 * channel has (ws_channel_update_line()).
 *
 * @param array      $since       number => day
 * @param int[]|null $channel_ids null for every channel of these numbers
 * @return array channel id => contact id
 */
function pg_contact_since_channels_tied(array $since, $channel_ids = null)
{
    $tied = array();

    foreach ($since ? pg_contact_since_channel_ties(array_keys($since), $channel_ids, min($since)) : array() as $id => $tie) {
        if ($tie['at'] > $since[$tie['contact_id']]) {
            $tied[$id] = $tie['contact_id'];
        }
    }

    return $tied;
}

/**
 * When channels were last tied by hand to the contact number they have.
 *
 * @param int[]      $contact_ids
 * @param int[]|null $channel_ids null for every channel of these numbers
 * @param int        $after       only lines written after it
 * @return array channel id => contact_id, at
 */
function pg_contact_since_channel_ties(array $contact_ids, $channel_ids = null, $after = 0)
{
    $numbers = array_filter(array_map('intval', $contact_ids));
    $ids = array_filter(array_map('intval', (array) $channel_ids));

    if (!$numbers || (($channel_ids !== null) && !$ids)) {
        return array();
    }

    $ties = array();

    foreach ((array) db_items("SELECT ws_channels.id, ws_channels.contact_id, ws_messages.body, ws_messages.created_at
        FROM ws_channels
        INNER JOIN ws_messages ON (ws_messages.channel_id = ws_channels.id) AND (ws_messages.kind = 'system') AND (ws_messages.sender_kind = 'system')
        WHERE (ws_channels.contact_id IN (" . implode(', ', $numbers) . "))"
        . ($ids ? " AND (ws_channels.id IN (" . implode(', ', $ids) . "))" : '') . "
        AND (ws_messages.created_at > " . (int) $after . ") AND (ws_messages.body LIKE '%<#contact:%')") as $row) {
        $id = (int) $row['id'];
        $at = (int) $row['created_at'];

        if (($at > ($ties[$id]['at'] ?? 0)) && pg_contact_since_line_ties($row['body'], (int) $row['contact_id'])) {
            $ties[$id] = array('contact_id' => (int) $row['contact_id'], 'at' => $at);
        }
    }

    return $ties;
}

/**
 * Whether a channel's line says that it was tied to this contact, in any
 * language the panel speaks. A line that only names the contact, or says the
 * tie was taken away, does not. Pure.
 *
 * @param string $body
 * @param int    $contact_id
 * @return bool
 */
function pg_contact_since_line_ties($body, $contact_id)
{
    static $sentences = null;

    if ($sentences === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/software_languages.php');
        $sentences = array();

        foreach (array_keys(pg_software_languages()) as $code) {
            $sentences[] = lang(array('string' => '{var:1} tied this channel to {var:2}.', 'language' => $code));
        }
    }

    foreach (explode("\n", (string) $body) as $line) {
        foreach ($sentences as $sentence) {
            $pattern = strtr(preg_quote($sentence, '/'), array(
                preg_quote('{var:1}', '/') => '<@user:[0-9]+>',
                preg_quote('{var:2}', '/') => '<#contact:' . (int) $contact_id . '>',
            ));

            if (preg_match('/^' . $pattern . '$/uD', trim($line))) {
                return true;
            }
        }
    }

    return false;
}
