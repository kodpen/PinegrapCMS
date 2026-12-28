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
 * And a proposed task whose tagged record was deleted for good: it is made
 * without that tag, which its card says before the press and after it
 * (ws_change_tags_told(), ws_change_tags_left()).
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
 * A card nothing on applies any more, and why; Dismiss stays with whoever
 * has it. Pure.
 *
 * @param array  $entry a card of ws_changes_map()
 * @param string $why
 * @return array $entry
 */
function ws_change_gone_entry($entry, $why)
{
    $entry = array('record_gone' => true, 'can_apply' => false, 'no_right' => false, 'for_good' => null, 'choices_html' => '',
        'warning' => '', 'blocked' => $why) + $entry;

    // Nor row by row.
    if (is_array($entry['bulk'] ?? null)) {
        $entry['bulk'] = array_replace($entry['bulk'], array_intersect_key(array('each' => false, 'take_out' => false), $entry['bulk']));
    }

    return $entry;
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

            $entry = ws_change_gone_entry($entry, lang('The record is gone.'));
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

/* ---------------------------------------------------------------------------
   A tag of a proposed task whose record is gone
   --------------------------------------------------------------------------- */

/**
 * The table and the key each kind a task is tagged with is kept in. Pure.
 *
 * @return array[] kind => table, key
 */
function ws_change_tag_tables()
{
    return array(
        'order'          => array('orders', 'id'),
        'product'        => array('products', 'id'),
        'product_group'  => array('product_groups', 'id'),
        'offer'          => array('offers', 'id'),
        'cart_quote'     => array('cart_quotes', 'id'),
        'contact'        => array('contacts', 'id'),
        'user_account'   => array('user', 'user_id'),
        'erp_account'    => array('erp_accounts', 'id'),
        'invoice'        => array('erp_invoices', 'id'),
        'waybill'        => array('erp_waybills', 'id'),
        'label'          => array('shipment_labels', 'id'),
        'receipt'        => array('erp_cash_transactions', 'id'),
        'edoc'           => array('erp_edoc_inbox', 'id'),
        'erp_quote'      => array('erp_quotes', 'id'),
        'form'           => array('forms', 'id'),
        'calendar_event' => array('calendar_events', 'id'),
        'booking'        => array('bookings', 'id'),
        'file'           => array('files', 'id'),
        'page'           => array('page', 'page_id'),
        'message'        => array('ws_messages', 'id'),
    );
}

/**
 * Of these tags, those whose record was deleted for good: its row is not
 * there, and the tag resolves to a deleted record (a contact merged into
 * another resolves to that one). A record in a Recycle Bin, one of a feature
 * that is off and one the reader may not see are not gone, and a read that
 * fails tells nothing gone.
 *
 * @param array    $viewer
 * @param string[] $refs "kind:id"
 * @return string[] those of $refs
 */
function ws_change_tags_gone($viewer, $refs)
{
    $tables = ws_change_tag_tables();
    $asked = array();
    $away = array();

    foreach (array_unique(array_filter((array) $refs, 'is_string')) as $ref) {
        list($kind, $id) = array_pad(explode(':', $ref, 2), 2, 0);

        if (isset($tables[$kind]) && ((int) $id > 0)) {
            $asked[$kind][(int) $id] = $ref;
        }
    }

    foreach ($asked as $kind => $of) {
        list($table, $key) = $tables[$kind];
        // The 0 tells a read that found none from one that failed. The row of
        // a deleted message stays.
        $there = array_map('intval', db_values("SELECT 0 UNION ALL SELECT " . $key . " FROM " . $table . "
            WHERE " . $key . " IN (" . implode(',', array_keys($of)) . ")" . (($kind === 'message') ? " AND deleted_at = 0" : '')));

        if ($there) {
            $away = array_merge($away, array_values(array_diff_key($of, array_flip($there))));
        }
    }

    if (!$away) {
        return array();
    }

    $known = ws_refs_resolve($viewer, ws_task_ref_tokens(array_map(function ($ref) {
        return '<#' . $ref . '>';
    }, $away)));

    return array_values(array_filter($away, function ($ref) use ($known) {
        return !empty($known[$ref]['gone']);
    }));
}

/**
 * Tags in words: the kind of each and, where it is known, its name. Those of
 * one kind without a name are counted.
 *
 * @param string[] $refs  "kind:id"
 * @param array    $names "kind:id" => name
 * @return string
 */
function ws_change_tags_words($refs, $names = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_kinds.php');

    $kinds = ws_wtable_kind_types(null);
    $words = array();
    $count = array();

    foreach ($refs as $ref) {
        $kind = explode(':', $ref, 2)[0];
        $label = ($kind === 'message') ? lang('Message') : (string) ($kinds[$kind]['label'] ?? lang('Record'));
        $name = trim((string) ($names[$ref] ?? ''));
        $word = ($name !== '') ? $label . ' “' . $name . '”' : $label;
        $words[$word] = $word;
        $count[$word] = ($count[$word] ?? 0) + 1;
    }

    return implode(', ', array_map(function ($word) use ($count) {
        return ($count[$word] > 1) ? $word . ' (' . $count[$word] . ')' : $word;
    }, $words));
}

/**
 * What is said after the press of the tags left out.
 *
 * @param string $words ws_change_tags_words()
 * @return string
 */
function ws_change_tags_out($words)
{
    return lang(array('string' => 'Left out of the task, as the tagged record was deleted: {var:1}', 'vars' => $words));
}

/**
 * The fields of a proposed task with the names of its tagged records, as the
 * person who asked reads them now: a record deleted later has none left to
 * read. Only kinds whose name is no person's.
 *
 * @param array  $fields       of a change, or of a change to many (rows)
 * @param string $type         its record type
 * @param int    $requested_by
 * @return array $fields
 */
function ws_change_tags_named($fields, $type, $requested_by)
{
    if (($type !== 'task') || !is_array($fields)) {
        return $fields;
    }

    if (is_array($fields['rows'] ?? null)) {
        foreach ($fields['rows'] as $key => $row) {
            if (is_array($row['fields'] ?? null)) {
                $fields['rows'][$key]['fields'] = ws_change_tags_named($row['fields'], $type, $requested_by);
            }
        }

        return $fields;
    }

    foreach ($fields as $index => $item) {
        if (!is_array($item) || (($item['name'] ?? '') !== 'refs')) {
            continue;
        }

        $refs = array_values(array_filter((array) ($item['to'] ?? array()), function ($ref) {
            return is_string($ref) && in_array(explode(':', $ref, 2)[0], array('product', 'product_group', 'offer', 'page', 'calendar_event'), true);
        }));
        $asker = $refs ? ws_change_viewer_for_id($requested_by) : null;
        $known = $asker ? ws_refs_resolve($asker, ws_task_ref_tokens(array_map(function ($ref) {
            return '<#' . $ref . '>';
        }, $refs))) : array();

        foreach ($refs as $ref) {
            if (!empty($known[$ref]['known'])) {
                $fields[$index]['tag_names'][$ref] = mb_substr((string) $known[$ref]['label'], 0, 100);
            }
        }
    }

    return $fields;
}

/**
 * The names kept with a proposal that this person may read: whoever asked
 * for it, while they hold the right to the kind.
 *
 * @param array $viewer
 * @param array $change ws_ai_changes
 * @param array $item   the field "refs" of it
 * @return array "kind:id" => name
 */
function ws_change_tags_names($viewer, $change, $item)
{
    if (((int) $viewer['id'] <= 0) || ((int) $viewer['id'] !== (int) ($change['requested_by'] ?? 0))) {
        return array();
    }

    $kinds = ws_ref_types($viewer);

    return array_filter((array) ($item['tag_names'] ?? array()), function ($ref) use ($kinds) {
        return isset($kinds[explode(':', $ref, 2)[0]]);
    }, ARRAY_FILTER_USE_KEY);
}

/**
 * A change to a task without its tags whose record is gone. A tag the task
 * holds already is none this change adds.
 *
 * @param array      $viewer
 * @param array      $change ws_ai_changes
 * @param array|null $record the task as it is, null for a new one
 * @param array[]    $fields the change's
 * @param array      $values field => value
 * @return array fields, values, gone (the tags left out), words (for this
 *               reader), error (the tag was all the change did)
 */
function ws_change_tags_left($viewer, $change, $record, $fields, $values)
{
    $out = array('fields' => $fields, 'values' => $values, 'gone' => array(), 'words' => '', 'error' => '');

    foreach ($fields as $index => $item) {
        if (!is_array($item) || (($item['name'] ?? '') !== 'refs') || !is_array($values['refs'] ?? null)) {
            continue;
        }

        $held = (array) ($record['__refs'] ?? array());
        $gone = ws_change_tags_gone($viewer, array_diff($values['refs'], $held));

        if (!$gone) {
            return $out;
        }

        $left = array_values(array_diff($values['refs'], $gone));
        $out['gone'] = $gone;
        $out['words'] = ws_change_tags_words($gone, ws_change_tags_names($viewer, $change, $item));
        $out['values']['refs'] = $out['fields'][$index]['to'] = $left;
        unset($out['fields'][$index]['tag_names']);

        // Nothing of the field is left to write.
        if (!array_diff($left, $held) && !array_diff($held, $left)) {
            unset($out['values']['refs'], $out['fields'][$index]);
            $out['fields'] = array_values($out['fields']);
        }

        // Kept with what is written, on whichever field is first: the card
        // goes on saying it.
        if ($out['fields']) {
            $out['fields'][0]['tags_out'] = $gone;
            $out['fields'][0]['tag_names'] = array_intersect_key((array) ($item['tag_names'] ?? array()), array_flip($gone));
        }

        if (($record !== null) && !$out['values']) {
            $out['error'] = lang(array('string' => 'The tagged record was deleted, and the tag was all this change adds: {var:1}', 'vars' => $out['words']));
        }
    }

    return $out;
}

/**
 * The cards of proposed tasks that tag a record deleted since: what Apply
 * leaves out, and once applied what was left out. One that would add nothing
 * else offers Dismiss alone, as a change whose record is gone.
 *
 * @param array   $viewer
 * @param array[] $rows   ws_ai_changes
 * @param array   $out    ws_changes_map(): the cards by message or request
 * @return array $out
 */
function ws_change_tags_told($viewer, $rows, $out)
{
    $parts = array();
    $refs = array();
    $done = array();

    foreach ($rows as $row) {
        // Applied already: what was left out.
        if (((string) $row['record_type'] === 'task') && ((string) $row['status'] === 'applied') && (strpos((string) $row['fields'], '"tags_out"') !== false)) {
            $first = ((array) json_decode((string) $row['fields'], true))[0] ?? array();
            $done[(int) $row['id']] = ws_change_tags_out(ws_change_tags_words((array) ($first['tags_out'] ?? array()), ws_change_tags_names($viewer, $row, $first)));
        }

        if (((string) $row['record_type'] !== 'task') || !ws_change_gone_asked($row) || (strpos((string) $row['fields'], '"refs"') === false)) {
            continue;
        }

        $spec = (array) json_decode((string) $row['fields'], true);
        $bulk = (string) ($row['action'] ?? 'update') === 'bulk';

        if ($bulk) {
            $open = array_intersect_key((array) ($spec['rows'] ?? array()), array_flip(ws_bulk_work_open($spec, (array) json_decode((string) ($row['snapshot'] ?? ''), true))));
        } else {
            $open = array(array('id' => (int) $row['record_id'], 'fields' => $spec));
        }

        foreach ($open as $one) {
            $values = array_column(array_filter((array) ($one['fields'] ?? array()), 'is_array'), 'to', 'name');

            if (is_array($values['refs'] ?? null)) {
                $refs = array_merge($refs, $values['refs']);
                $new = (string) ($one['action'] ?? ($bulk ? ($spec['action'] ?? '') : ($row['action'] ?? ''))) === 'create';
                $parts[(int) $row['id']][] = array('change' => $row, 'bulk' => $bulk, 'id' => $new ? 0 : (int) ($one['id'] ?? 0), 'fields' => $one['fields'], 'values' => $values);
            }
        }
    }

    // A tag that is gone is rare: the tasks are read only for one.
    $gone = $refs ? ws_change_tags_gone($viewer, $refs) : array();
    $words = array();
    $nothing = array();

    foreach ($gone ? $parts : array() as $id => $of) {
        $names = array();
        $mine = array();

        foreach ($of as $part) {
            $record = (($part['id'] > 0) && array_intersect($part['values']['refs'], $gone)) ? ws_change_record('task', $part['id']) : null;
            $left = ws_change_tags_left($viewer, $part['change'], $record, $part['fields'], $part['values']);
            $mine = array_merge($mine, $left['gone']);

            foreach ($part['fields'] as $item) {
                $names += ws_change_tags_names($viewer, $part['change'], $item);
            }

            if (($left['error'] !== '') && !$part['bulk'] && ((int) ($part['change']['chain_id'] ?? 0) <= 0)) {
                $nothing[$id] = $left['error'];
            }
        }

        if ($mine) {
            $words[$id] = lang(array('string' => 'Deleted since this was proposed, so Apply leaves the tag out: {var:1}', 'vars' => ws_change_tags_words(array_values(array_unique($mine)), $names)));
        }
    }

    foreach (($words || $done) ? $out : array() as $key => $entries) {
        foreach ($entries as $index => $entry) {
            $id = (int) $entry['id'];

            if (isset($done[$id]) && empty($entry['hidden'])) {
                $out[$key][$index]['note'] = trim((string) ($entry['note'] ?? '') . ' ' . $done[$id]);
            }

            if (!isset($words[$id]) || !empty($entry['hidden']) || !empty($entry['record_gone'])) {
                continue;
            }

            $out[$key][$index] = isset($nothing[$id]) ? ws_change_gone_entry($entry, $nothing[$id])
                : array('warning' => trim((string) ($entry['warning'] ?? '') . ' ' . $words[$id])) + $entry;
        }
    }

    return $out;
}
