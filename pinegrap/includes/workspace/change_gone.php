<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a proposed change whose record was deleted for good after the
 * proposal: its card says so and offers Dismiss alone, as Apply could only
 * answer that the record is gone (ws_change_apply_record_check()).
 *
 * A record in a Recycle Bin is still there: it can be restored before the
 * press, so its card keeps Apply, whose refusal says where the record is.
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
 * Whether a change can still be applied, so that its record is looked for:
 * one that waits, or the step a chain stopped at. Pure.
 *
 * @param array $row ws_ai_changes
 * @return bool
 */
function ws_change_gone_asked($row)
{
    return ((string) $row['status'] === 'pending')
        || (((int) ($row['chain_id'] ?? 0) > 0) && in_array((string) $row['status'], array('failed', 'stale'), true));
}

/**
 * The records a change to many names one by one; none for one that looks for
 * its records as it is applied (all, a group, a search) or makes new ones.
 * Pure.
 *
 * @param array $spec the bulk change
 * @return int[]
 */
function ws_change_gone_named($spec)
{
    if ((string) ($spec['action'] ?? '') === 'create') {
        return array();
    }

    if (ws_bulk_work_is($spec)) {
        $ids = array_column((array) ($spec['rows'] ?? array()), 'id');
    } elseif ((string) ($spec['scope'] ?? '') === 'ids') {
        $ids = (array) ($spec['ids'] ?? array());
    } else {
        $ids = array_keys((array) ($spec['values'] ?? array()));
    }

    return array_values(array_unique(array_filter(array_map('intval', $ids))));
}

/**
 * Of these changes, those that can no longer be applied because the record
 * is gone: of a change to many, every record it names. A read that fails
 * tells nothing gone.
 *
 * @param array[] $rows  ws_ai_changes
 * @param array   $types ws_change_types()
 * @return array change id => true
 */
function ws_change_gone_ids($rows, $types)
{
    $gone = array();
    $asked = array();

    foreach ($rows as $row) {
        $type = (string) $row['record_type'];
        $action = (string) ($row['action'] ?? 'update');

        if (!isset($types[$type]) || ($action === 'create') || !ws_change_gone_asked($row)) {
            continue;
        }

        $table = (string) ($types[$type]['table'] ?? '');
        $key = (string) ($types[$type]['key'] ?? 'id');

        if ($action === 'bulk') {
            $spec = json_decode((string) $row['fields'], true);
            $ids = is_array($spec) ? ws_change_gone_named($spec) : array();

            if ($ids && ($table !== '')
                && ((string) db_value("SELECT COUNT(*) FROM " . $table . " WHERE " . $key . " IN (" . implode(',', $ids) . ")") === '0')) {
                $gone[(int) $row['id']] = true;
            }
        } elseif ((int) $row['record_id'] > 0) {
            // The site's settings are always there; a room and a service's
            // needs are no row of a table of their own.
            if (in_array($type, array('booking_room', 'booking_needs'), true)) {
                if (ws_change_record($type, (int) $row['record_id']) === null) {
                    $gone[(int) $row['id']] = true;
                }
            } elseif (($table !== '') && !in_array($type, array('setting', 'maintenance_page'), true)) {
                $asked[$table . ' ' . $key][] = (int) $row['id'];
            }
        }
    }

    // One read a table, which names the missing ones.
    foreach ($asked as $of => $ids) {
        list($table, $key) = explode(' ', $of);

        foreach (db_values("SELECT c.id FROM ws_ai_changes c LEFT JOIN " . $table . " t ON t." . $key . " = c.record_id
            WHERE c.id IN (" . implode(',', $ids) . ") AND c.record_id > 0 AND t." . $key . " IS NULL") as $id) {
            $gone[(int) $id] = true;
        }
    }

    return $gone;
}

/**
 * The cards of the changes whose record is gone: they say so, and nothing on
 * them applies the change. Dismiss stays with whoever has it. Pure but for
 * lang().
 *
 * @param array $gone ws_change_gone_ids()
 * @param array $out  ws_changes_map(): the cards by message or request
 * @return array $out
 */
function ws_change_gone_told($gone, $out)
{
    foreach ($gone ? $out : array() as $key => $entries) {
        foreach ($entries as $index => $entry) {
            if (!isset($gone[(int) $entry['id']])) {
                continue;
            }

            $entry = array('record_gone' => true, 'can_apply' => false, 'no_right' => false, 'for_good' => null, 'choices_html' => '',
                'warning' => '', 'blocked' => lang('The record is gone.')) + $entry;

            // Nor row by row.
            if (is_array($entry['bulk'] ?? null)) {
                $entry['bulk'] = array_replace($entry['bulk'], array_intersect_key(array('each' => false, 'take_out' => false), $entry['bulk']));
            }

            $out[$key][$index] = $entry;
        }
    }

    return $out;
}

/**
 * The steps of a chain that cannot run any more: those whose record is gone
 * and those that wait on one of them. Pure.
 *
 * @param array[] $steps the chain's, in order
 * @param array   $gone  change id => true
 * @return array position => true
 */
function ws_change_gone_steps($steps, $gone)
{
    $stuck = array();

    foreach ($gone ? $steps : array() as $step) {
        if (!ws_change_gone_asked($step)) {
            continue;
        }

        $after = array_flip(array_map('intval', (array) (ws_change_chain_meta($step)['after'] ?? array())));

        if (isset($gone[(int) $step['id']]) || array_intersect_key($after, $stuck)) {
            $stuck[(int) $step['chain_position']] = true;
        }
    }

    return $stuck;
}
