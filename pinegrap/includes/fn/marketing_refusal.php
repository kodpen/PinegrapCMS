<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether an address refused marketing before, asked by the imports before
 * they opt anybody in: a refusal outlives the contact it was given for. Every
 * answer is in the consent log by the address's token: the person's own,
 * staff's and an application's, a file's, and an erasure of personal data
 * (includes/fn/consent_staff.php).
 *
 * Loaded by the importers (require_once), not by functions.php.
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
 * Whether the answers recorded for an address end in a refusal. Pure.
 *
 * What a file said stands behind what the person or staff said: its yes never
 * lifts their no, and its no gives way to the clear yes of a later file once
 * the contact it was written for is gone. It is left out before the last
 * answer is looked for, so it hides no refusal given before it.
 *
 * @param array[] $answers  at, id, refused (bool), import (bool: said by a
 *                          file), gone (bool: that contact is deleted); in any
 *                          order
 * @param bool    $file_yes the file says yes for this very row; false for the
 *                          switch of a file without the column
 * @return bool
 */
function pg_marketing_answers_refuse(array $answers, $file_yes)
{
    // As pg_consent_log_current() reads the answer in force: time, then id.
    usort($answers, function ($a, $b) {
        return ((int) $a['at'] <=> (int) $b['at']) ?: ((int) $a['id'] <=> (int) $b['id']);
    });

    $by_person = false;
    $by_file = false;

    foreach ($answers as $answer) {
        if (empty($answer['import'])) {
            $by_person = !empty($answer['refused']);
            $by_file = false;
        } elseif (empty($answer['refused'])) {
            $by_file = false;
        } elseif (!$file_yes || empty($answer['gone'])) {
            $by_file = true;
        }
    }

    return $by_person || $by_file;
}

/**
 * Whether an address refused marketing e-mail before: a contact on file opted
 * out of it, or its last recorded answer is a refusal, also one whose contact
 * is gone. Ask it before a new contact of the address is written.
 *
 * @param string $address
 * @param int    $except  a contact whose own refusal at a checkout does not
 *                        count: the guest who gave it is at the box again
 * @return bool
 */
function pg_marketing_address_refused($address, $except = 0)
{
    if (trim((string) $address) === '') {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_unasked.php');

    return ((int) db_value("SELECT COUNT(*) FROM contacts WHERE (" . pg_email_address_sql('email_address', $address) . ") AND " . pg_contact_refused_sql()
            . (((int) $except > 0) ? (" AND (id != '" . (int) $except . "')") : '')) > 0)
        || pg_marketing_refused_before($address, 'email', false, '', $except);
}

/**
 * Whether an import has to leave an address opted out for an answer given
 * before. The log is read by its index on the token.
 *
 * @param string $address
 * @param string $channel  email or sms
 * @param bool   $file_yes the file says yes for this very row; false for the
 *                         switch of a file without the column
 * @param string $number   for sms the number of the row (pg_sms_number()): an
 *                         erasure keeps a refusal for a number too
 * @param int    $except   pg_marketing_address_refused()
 * @return bool
 */
function pg_marketing_refused_before($address, $channel, $file_yes, $number = '', $except = 0)
{
    $tokens = array(pg_privacy_person_token((string) $address));

    if ((string) $number !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_numbers.php');
        $tokens[] = pg_privacy_number_token($number);
    }

    $tokens = array_filter($tokens, 'strlen');

    if (!$tokens || !pg_consent_log_ready()) {
        return false;
    }

    $rows = db_items(
        "SELECT consent_log.id, consent_log.created_at, consent_log.status, consent_log.source, contacts.id AS held_by
        FROM consent_log
        LEFT JOIN contacts ON contacts.id = consent_log.contact_id
        WHERE
            (consent_log.person_token IN ('" . implode("', '", array_map('e', $tokens)) . "'))
            AND (consent_log.channel = '" . e((string) $channel) . "')
            AND (consent_log.purpose = 'marketing')
            AND (consent_log.status IN ('granted', 'refused'))"
            . (((int) $except > 0) ? (" AND NOT ((consent_log.contact_id = '" . (int) $except . "') AND (consent_log.source = 'checkout'))") : ''));

    return pg_marketing_answers_refuse(array_map(function ($row) {
        return array(
            'at'      => (int) $row['created_at'],
            'id'      => (int) $row['id'],
            'refused' => ($row['status'] === 'refused'),
            'import'  => ($row['source'] === 'import'),
            'gone'    => ((int) $row['held_by'] === 0),
        );
    }, is_array($rows) ? $rows : array()), (bool) $file_yes);
}
