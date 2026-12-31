<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A personal data erasure and what the software noted when it sent something:
 * the number in the note of a key code a WhatsApp offer made
 * (includes/fn/whatsapp_offer.php), and the address a reconciliation letter
 * went to (erp_reconciliation_log.sent_to).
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

// The notes one read brings.
const PG_PRIVACY_NOTES_PIECE = 200;

/**
 * What an erasure finds in the key code notes and the letters. Read before
 * it writes: the numbers are the contacts' and the orders'.
 *
 * @param array $scope see pg_privacy_erase_scope()
 * @return array the scope with key_code_note_ids, reconciliation_letter_ids
 */
function pg_privacy_sent_copies_scope(array $scope)
{
    $scope['key_code_note_ids'] = pg_schema_has('key_codes', 'notes') ? pg_privacy_key_code_note_ids(pg_privacy_note_numbers($scope)) : array();
    $scope['reconciliation_letter_ids'] = pg_schema_has('erp_reconciliation_log', 'sent_to') ? pg_privacy_letter_ids($scope) : array();

    return $scope;
}

/**
 * The numbers whose notes go: the person's, less those the erasure asks
 * about (several people have them) and that were not ticked. Pure.
 *
 * @param array $scope phones, number_meant (pg_privacy_number_meant())
 * @return string[] E.164 digits
 */
function pg_privacy_note_numbers(array $scope)
{
    $meant = $scope['number_meant'] ?? null;

    return array_map('strval', (is_array($meant) && !$meant['address_only']) ? $meant['own'] : $scope['phones']);
}

/**
 * The pattern of the numbers, each with or without its plus and never a part
 * of a longer row of digits. Pure.
 *
 * @param string[] $numbers E.164 digits
 * @return string '' for none
 */
function pg_privacy_note_pattern(array $numbers)
{
    $numbers = array_filter($numbers, function ($number) {
        return preg_match('/^[1-9]\d{7,14}$/D', (string) $number) === 1;
    });

    return $numbers ? '/(?<!\d)\+?(?:' . implode('|', $numbers) . ')(?!\d)/' : '';
}

/**
 * The key codes whose note holds one of the numbers. No index serves a text,
 * so the table is walked by its id and only the notes with the digits come.
 *
 * @param string[] $numbers
 * @return int[]
 */
function pg_privacy_key_code_note_ids(array $numbers)
{
    $pattern = pg_privacy_note_pattern($numbers);
    $ids = array();
    $last = 0;

    if ($pattern === '') {
        return $ids;
    }

    $likes = implode(' OR ', array_map(function ($number) {
        return "notes LIKE '%" . e($number) . "%'";
    }, $numbers));

    do {
        $rows = (array) db_items("SELECT id, notes FROM key_codes WHERE id > " . $last . " AND (" . $likes . ") ORDER BY id LIMIT " . PG_PRIVACY_NOTES_PIECE);

        foreach ($rows as $row) {
            $last = (int) $row['id'];

            if (preg_match($pattern, (string) $row['notes']) === 1) {
                $ids[] = $last;
            }
        }
    } while (count($rows) === PG_PRIVACY_NOTES_PIECE);

    return $ids;
}

/**
 * The letters sent to an address that is still readable: those of the
 * person's accounts, and any other sent to one of their addresses, but not
 * one of an account that is somebody else's (pg_privacy_tied_accounts()).
 *
 * @param array $scope account_ids, plain_emails
 * @return int[]
 */
function pg_privacy_letter_ids(array $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');
    $tied = _pg_privacy_export_in('account_id', pg_privacy_tied_accounts($scope));
    $where = _pg_privacy_export_any(array(
        _pg_privacy_export_in('account_id', $scope['account_ids']),
        $scope['plain_emails'] ? '(' . pg_email_addresses_sql('sent_to', $scope['plain_emails']) . (($tied !== '') ? ' AND NOT ' . $tied : '') . ')' : '',
    ));
    $ids = array();

    foreach (($where !== '') ? (array) db_items("SELECT id, sent_to FROM erp_reconciliation_log WHERE sent_to <> '' AND " . $where) : array() as $row) {
        if (!pg_privacy_is_person_token($row['sent_to'])) {
            $ids[] = (int) $row['id'];
        }
    }

    return $ids;
}

/**
 * The erasure's step for key_code_notes: the number goes, the rest of the
 * note and everything else of the code stay.
 */
function _pg_privacy_erase_apply_key_code_notes($where, array $fields, array $scope, $name)
{
    $pattern = pg_privacy_note_pattern(pg_privacy_note_numbers($scope));

    foreach (($pattern !== '') ? array_chunk($scope['key_code_note_ids'], PG_PRIVACY_NOTES_PIECE) : array() as $ids) {
        foreach ((array) db_items("SELECT id, notes FROM key_codes WHERE " . _pg_privacy_export_in('id', $ids)) as $row) {
            db("UPDATE key_codes SET notes = '" . e((string) preg_replace($pattern, '', (string) $row['notes'])) . "' WHERE id = '" . (int) $row['id'] . "'");
        }
    }
}
