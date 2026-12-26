<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The consent log rows nobody but the site writes for a person: the e-mail
 * marketing answer staff or an application set on a contact (sources panel
 * and api), and the refusal an erasure of personal data stands for (source
 * erasure). A marketing refusal belongs to the address, so it is kept with
 * the address's token whoever wrote it down.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The source of an answer set in this request: api for an application, panel
 * for staff. '' where neither acts (a visitor, a scheduled job): then nobody
 * answered.
 *
 * @return string
 */
function pg_consent_staff_source()
{
    $actor = pg_audit_actor();

    return in_array($actor['source'], array('panel', 'api'), true) ? $actor['source'] : '';
}

/**
 * Whether an answer of staff adds a row: it differs from the last one
 * recorded for the address, or from the contact's own last one (a contact
 * that had another address before). A no is also new over a file's no, which
 * gives way to a later file where staff's does not, and after a confirmation
 * mail that is not answered (pg_consent_log_mail_waits()). Pure.
 *
 * @param array[] $rows       consent_log rows of the address and the contact
 * @param string  $token      the address's token, '' for none
 * @param int     $contact_id
 * @param bool    $answer     true = yes
 * @return bool
 */
function pg_consent_staff_due(array $rows, $token, $contact_id, $answer)
{
    $last = function ($column, $value) use ($rows) {
        $current = pg_consent_log_current(array_filter($rows, function ($row) use ($column, $value) {
            return ((string) $row[$column] === (string) $value) && ($row['channel'] === 'email') && ($row['purpose'] === 'marketing');
        }));

        return $current['email:marketing'] ?? null;
    };

    $of_address = ($token !== '') ? $last('person_token', $token) : null;
    $of_contact = ((int) $contact_id > 0) ? $last('contact_id', (int) $contact_id) : null;

    if ((pg_consent_log_change($of_address, $answer) !== '') || (!$answer && ($of_address['source'] === 'import'))) {
        return true;
    }

    if (!$answer && pg_consent_log_mail_waits(pg_consent_log_current($rows), $of_address)) {
        return true;
    }

    return ($of_contact !== null) && (pg_consent_log_change($of_contact, $answer) !== '');
}

/**
 * Record the e-mail marketing answer staff or an application set on some
 * contacts, after the save. One row an address, only where the answer changes
 * (pg_consent_staff_due()). The customer did not answer in this request, so
 * its address and browser are not recorded. A contact without an address has
 * no answer to keep. Unlike pg_consent_log_answers() it lifts no bounce or
 * complaint block: the contact screen has a button of its own for that.
 *
 * @param array[] $people   list of array('contact_id' => .., 'email' => ..)
 * @param bool    $answer   true = yes
 * @param array   $options  source: panel or api, read from the request when
 *                          left out; announce: false for a bulk path
 * @return int  rows written
 */
function pg_consent_log_staff_many(array $people, $answer, array $options = array())
{
    $source = $options['source'] ?? pg_consent_staff_source();
    $of_token = array();
    $marked = array();

    if (($source === '') || !pg_consent_log_ready()) {
        return 0;
    }

    foreach ($people as $person) {
        $token = pg_privacy_person_token($person['email'] ?? '');

        if ($token !== '') {
            $of_token += array($token => $person);
            $marked += array($token => (string) $person['email']);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');

    $written = 0;

    foreach (array_chunk($of_token, 500, true) as $chunk) {
        $contact_ids = array_filter(array_map('intval', array_column($chunk, 'contact_id')));
        $rows = array();
        $emails = array_intersect_key($marked, $chunk);
        $of_mark = array_map(function ($email) use ($emails) {
            return (string) array_search($email, $emails, true);
        }, pg_person_marks_of($emails));

        // Two statements, each by its own index.
        foreach (array('person_token' => array_keys($of_mark), 'contact_id' => $contact_ids) as $column => $values) {
            $found = $values ? db_items(
                "SELECT id, created_at, person_token, contact_id, channel, purpose, status, source
                FROM consent_log
                WHERE
                    (" . $column . " IN ('" . implode("', '", $values) . "'))
                    AND (channel = 'email')
                    AND ((purpose = 'marketing') OR (purpose LIKE 'group:%'))") : array();

            foreach (is_array($found) ? $found : array() as $row) {
                // An answer under an earlier key is the address's as well.
                $row['person_token'] = $of_mark[$row['person_token']] ?? $row['person_token'];
                $rows['person_token:' . $row['person_token']][(int) $row['id']] = $row;
                $rows['contact_id:' . (int) $row['contact_id']][(int) $row['id']] = $row;
            }
        }

        foreach ($chunk as $token => $person) {
            $contact_id = (int) ($person['contact_id'] ?? 0);
            $own = ($rows['person_token:' . $token] ?? array()) + ($rows['contact_id:' . $contact_id] ?? array());

            if (!pg_consent_staff_due($own, $token, $contact_id, $answer)) {
                continue;
            }

            $written += (pg_consent_log_record(array(
                'channel'      => 'email',
                'purpose'      => 'marketing',
                'status'       => $answer ? 'granted' : 'refused',
                'source'       => $source,
                'person_token' => $token,
                'contact_id'   => $contact_id,
                'ip'           => '',
                'user_agent'   => '',
                'announce'     => $options['announce'] ?? true,
            )) > 0) ? 1 : 0;
        }
    }

    return $written;
}

/**
 * pg_consent_log_staff_many() for one contact.
 *
 * @param int    $contact_id
 * @param string $email   its address after the save
 * @param bool   $answer  true = yes
 * @param array  $options
 * @return int  rows written
 */
function pg_consent_log_staff($contact_id, $email, $answer, array $options = array())
{
    return pg_consent_log_staff_many(array(array('contact_id' => (int) $contact_id, 'email' => (string) $email)), $answer, $options);
}

/**
 * The refusals an erasure a person asked for stands for: for each address no
 * to marketing e-mail and SMS, for each phone number no to SMS. A row carries
 * the token alone. Pure.
 *
 * @param string[] $tokens   person tokens of the addresses
 * @param string[] $numbers  pg_privacy_number_token() of the phone numbers
 * @param int      $at       when it was erased
 * @return array[]  for pg_consent_log_row()
 */
function pg_consent_erasure_events(array $tokens, array $numbers, $at)
{
    $events = array();

    foreach (array('email' => $tokens, 'sms' => array_merge($tokens, $numbers)) as $channel => $people) {
        foreach (array_unique(array_filter($people, 'pg_privacy_is_person_token')) as $token) {
            $events[] = array(
                'channel'      => $channel,
                'purpose'      => 'marketing',
                'status'       => 'refused',
                'source'       => 'erasure',
                'person_token' => $token,
                'created_at'   => (int) $at,
                'ip'           => '',
                'user_agent'   => '',
            );
        }
    }

    return $events;
}

/**
 * Record the refusals of an erasure just done, once the engine has been
 * through the consent log. An address or number that stays with somebody
 * else's records gets none, and one whose last row says so already no second.
 *
 * @param array    $scope  pg_privacy_erase_scope(), as it was erased
 * @param string[] $marks  the marks its audit line keeps
 *                         (pg_privacy_erase_audit_entry())
 * @return int  rows written
 */
function pg_consent_log_erasure(array $scope, array $marks)
{
    if (!pg_consent_log_ready()) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_numbers.php');

    $numbers = array_map('strval', $scope['phones']);

    foreach (pg_privacy_number_holders($numbers) as $number => $contacts) {
        if (array_diff(array_map('intval', array_column($contacts, 'id')), array_map('intval', $scope['contact_ids']))) {
            $numbers = array_diff($numbers, array((string) $number));
        }
    }

    $emails = array_diff($scope['emails'], _pg_privacy_erase_shared_emails($scope['emails'], $scope));
    $written = 0;

    foreach (pg_consent_erasure_events(
        array_diff(array_map('pg_privacy_person_token', $emails), $marks),
        array_diff(array_map('pg_privacy_number_token', $numbers), $marks),
        time()) as $event) {
        $last = db_item(
            "SELECT status, source
            FROM consent_log
            WHERE
                (person_token = '" . e($event['person_token']) . "')
                AND (channel = '" . $event['channel'] . "')
                AND (purpose = 'marketing')
            ORDER BY created_at DESC, id DESC
            LIMIT 1");

        if (is_array($last) && (($last['source'] ?? '') === 'erasure')) {
            continue;
        }

        $written += (pg_consent_log_record($event) > 0) ? 1 : 0;
    }

    return $written;
}
