<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The contact a merged contact became. A merge deletes the contacts merged
 * away and points every record at the one that stays; what was sent out
 * before, such as a subscription link, still names the old number. The audit
 * trail knows where it went: the merge writes a delete line for each contact
 * merged away and, in the same request, a merge line for the one that stays
 * with the numbers in merged_ids (pg_contact_merge_audit()).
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
 * The contact a contact was merged into, among merge lines of the trail; 0
 * when none of them names it. Pure.
 *
 * @param int     $contact_id
 * @param array[] $lines entity_id, after_json
 * @return int
 */
function pg_contact_merged_into_pick($contact_id, array $lines)
{
    foreach ($lines as $line) {
        $after = json_decode((string) ($line['after_json'] ?? ''), true);
        $merged = is_array($after) ? array_map('intval', explode(',', (string) ($after['merged_ids'] ?? ''))) : array();

        if (((int) $contact_id > 0) && in_array((int) $contact_id, $merged, true)) {
            return (int) ($line['entity_id'] ?? 0);
        }
    }

    return 0;
}

/**
 * Follows merges one after another to a contact that is there. 0 when the
 * trail ends at a contact that is gone. Pure but for the callbacks.
 *
 * @param int      $contact_id
 * @param callable $step  contact id => the contact it was merged into, 0 for none
 * @param callable $there contact id => whether it exists
 * @return int
 */
function pg_contact_merged_into_follow($contact_id, $step, $there)
{
    $contact_id = (int) $contact_id;

    for ($steps = 0; ($contact_id > 0) && ($steps < 10); $steps++) {
        if ($there($contact_id)) {
            return $contact_id;
        }

        $contact_id = (int) $step($contact_id);
    }

    return 0;
}

/**
 * The contact a number stands for now: itself while it exists, else the one
 * it was merged into, 0 when it was deleted, was never there, or the trail
 * no longer reaches back to the merge.
 *
 * @param int $contact_id
 * @return int
 */
function pg_contact_merged_into($contact_id)
{
    return pg_contact_merged_into_follow($contact_id, function ($id) {
        if (!pg_audit_ready()) {
            return 0;
        }

        return pg_contact_merged_into_pick($id, (array) db_items(
            "SELECT merged.entity_id, merged.after_json
            FROM audit_log AS gone
            INNER JOIN audit_log AS merged ON (merged.request_id = gone.request_id)
                AND (merged.entity_type = 'contact') AND (merged.action = 'merge')
            WHERE (gone.entity_type = 'contact') AND (gone.entity_id = '" . (int) $id . "') AND (gone.action = 'delete')
                AND (gone.request_id <> '') AND (merged.after_json LIKE '%merged_ids%" . (int) $id . "%')"));
    }, function ($id) {
        return (int) db_value("SELECT COUNT(*) FROM contacts WHERE id = '" . (int) $id . "'") > 0;
    });
}
