<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The member's card of ticket check-in (event_check_in.php): the text typed
 * into the guest search, read as a whole member number, answers the name of
 * whoever holds it, whether the membership is good today and when it ends.
 * Nothing else of the contact is read, so nothing else can be shown. It
 * checks nobody in: a member's entry is a ticket.
 *
 * Loaded by the screen only.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The contacts of one member number that are named; more are a group's. */
define('PG_CHECK_IN_MEMBERS_NAMED', 5);

/**
 * The statement that reads who holds a member number: the whole number, by
 * the column's collation as sign-in and renewals compare it. A text the
 * collation reads as empty (a zero-width space) equals the empty number of
 * everybody without a membership, so that one is left out. Pure.
 *
 * @param string $number the trimmed text
 * @return array|null sql, params; null when no number can be it
 */
function pg_check_in_member_sql($number)
{
    $number = (string) $number;

    // contacts.member_id holds 50 characters.
    if (($number === '') || !mb_check_encoding($number, 'UTF-8') || (mb_strlen($number, 'UTF-8') > 50)) {
        return null;
    }

    return array(
        'sql'    => "SELECT first_name, last_name, company, business_country, expiration_date
            FROM contacts
            WHERE (member_id = ?) AND (member_id <> '')
            ORDER BY id
            LIMIT " . (PG_CHECK_IN_MEMBERS_NAMED + 1),
        'params' => array($number),
    );
}

/**
 * A holder of the number as the card draws them. Whether the membership is
 * good is the site's own rule (pg_membership_ended()): its last day still
 * counts, and one without an end is good. Pure but for the language and the
 * site's date format.
 *
 * @param array  $contact a row of pg_check_in_member_sql()
 * @param string $today   the site's date, Y-m-d
 * @return array name, pill, tone, end, ended
 */
function pg_check_in_member_out(array $contact, $today)
{
    $name = pg_contact_heading_name($contact);
    $end = pg_date_input_iso($contact['expiration_date'] ?? '');
    $ended = pg_membership_ended($end, $today);
    $date = ($end !== '') ? prepare_form_data_for_output($end, 'date', false) : '';

    return array(
        'name'  => ($name !== '') ? $name : lang('No name'),
        'pill'  => $ended ? lang('Ended') : lang('Active'),
        'tone'  => $ended ? 'rose' : 'teal',
        'end'   => ($end === '')
            ? lang('No end date')
            : lang(array('string' => $ended ? 'Ended on {var:1}' : 'Valid until {var:1}', 'vars' => array($date))),
        'ended' => $ended,
    );
}

/**
 * The card a typed text gets as a member number. Members of a family may
 * share one number, so each holder is named with their own end; a number
 * more than PG_CHECK_IN_MEMBERS_NAMED contacts hold names nobody, or the
 * search would list a whole group.
 *
 * @param string        $text  what was typed into the search
 * @param string        $today the site's date, Y-m-d
 * @param callable|null $read  function (string $sql, array $params): array,
 *                             pg_check_in_rows() by default
 * @return array|null title, note ('' for a single holder), rows
 *                    (pg_check_in_member_out()); null when nobody holds it
 */
function pg_check_in_member_answer($text, $today, $read = null)
{
    $statement = pg_check_in_member_sql(trim((string) $text));
    $contacts = ($statement === null) ? array() : call_user_func(($read === null) ? 'pg_check_in_rows' : $read, $statement['sql'], $statement['params']);

    if (!$contacts) {
        return null;
    }

    $many = count($contacts) > PG_CHECK_IN_MEMBERS_NAMED;
    $note = (count($contacts) > 1) ? lang('Several contacts hold this member number.') : '';
    $rows = array();

    foreach ($many ? array() : $contacts as $contact) {
        $rows[] = pg_check_in_member_out($contact, $today);
    }

    return array(
        'title' => lang('Member'),
        'note'  => $many ? lang(array('string' => 'More than {var:1} contacts hold this member number, so nobody is named.', 'vars' => array(PG_CHECK_IN_MEMBERS_NAMED))) : $note,
        'rows'  => $rows,
    );
}

// Member numbers one account may look up in an hour.
define('PG_CHECK_IN_MEMBER_HOUR', 600);

/**
 * Whether a typed text is looked up as a member number: it holds a digit,
 * so a guest's name is a guest search alone. Pure.
 *
 * @param string $text
 * @return bool
 */
function pg_check_in_member_number_like($text)
{
    return (preg_match('/[0-9]/', (string) $text) === 1) && (pg_check_in_member_sql(trim((string) $text)) !== null);
}

/**
 * pg_check_in_member_answer() for an account, at most
 * PG_CHECK_IN_MEMBER_HOUR numbers an hour, found or not. Past it the card is
 * one sentence with the time the next hour begins, no contact is read, and
 * the Site Log gets one line for the hour.
 *
 * @param string        $text
 * @param string        $today   the site's date, Y-m-d
 * @param int           $user_id
 * @param int           $now
 * @param callable|null $record  waf_rate_record() by default
 * @param callable|null $log     function (string $line), log_activity() by default
 * @param callable|null $read    as in pg_check_in_member_answer()
 * @return array|null as pg_check_in_member_answer()
 */
function pg_check_in_member_asked($text, $today, $user_id, $now, $record = null, $log = null, $read = null)
{
    if (!pg_check_in_member_number_like($text)) {
        return null;
    }

    $count = (int) call_user_func(($record === null) ? 'waf_rate_record' : $record, 'u:' . (int) $user_id, 'door_member', 3600);

    if ($count <= PG_CHECK_IN_MEMBER_HOUR) {
        return pg_check_in_member_answer($text, $today, $read);
    }

    // The count is this request's own, so one request alone meets this one.
    if ($count === PG_CHECK_IN_MEMBER_HOUR + 1) {
        call_user_func(($log === null) ? 'log_activity' : $log, lang(array(
            'string' => 'Ticket check-in: the account looked up {var:1} member numbers in an hour, and may look up more in the next one.',
            'vars'   => array(PG_CHECK_IN_MEMBER_HOUR))));
    }

    $again = get_absolute_time(array('timestamp' => $now - ($now % 3600) + 3600, 'type' => 'time', 'format' => 'plain_text', 'timezone_type' => 'site'));

    return array(
        'title' => lang('Member'),
        'note'  => lang(array('string' => 'Your account has looked up too many members for now. It may again at {var:1}.', 'vars' => array($again))),
        'rows'  => array(),
    );
}
