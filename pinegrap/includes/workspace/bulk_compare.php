<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - "Compare" on the card of a change of many records: every record
 * with its old and its new value, whole, a part at a time, and which of them
 * write over a field that is filled. While the card waits the old value is
 * read from the record; once it is decided the record holds another one, so
 * only what was kept with the proposal is called the value from before.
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
 * The most records one part of the list brings.
 */
define('WS_BULK_COMPARE_PART', 50);

/**
 * A part ends after the record that passes this many bytes or seconds.
 */
define('WS_BULK_COMPARE_BYTES', 400000);
define('WS_BULK_COMPARE_SECONDS', 2);

/* ---------------------------------------------------------------------------
   What is written over
   --------------------------------------------------------------------------- */

/**
 * Whether a field holds something a new value would write over. A yes or no
 * and a choice always hold one, a number of nought says that none was given.
 * Pure.
 *
 * @param array|null $field ws_change_field()
 * @param mixed      $value ws_change_current_value()
 * @return bool
 */
function ws_bulk_filled($field, $value)
{
    if (!$field || in_array($field[0], array('bool', 'enum', 'role'), true)) {
        return false;
    }

    if (in_array($field[0], array('money', 'int', 'decimal'), true)) {
        return is_numeric($value) && ((float) $value != 0.0);
    }

    return !in_array($value, array(null, '', false, array()), true);
}

/**
 * Whether a change writes over a filled field: the same value again does not.
 * Pure.
 *
 * @param array|null $field ws_change_field()
 * @param mixed      $from
 * @param mixed      $to
 * @return bool
 */
function ws_bulk_over($field, $from, $to)
{
    return ($from !== $to) && ws_bulk_filled($field, $from);
}

/**
 * The same of a row of several fields (bulk_work.php). Pure.
 *
 * @param array   $kind ws_change_types() entry
 * @param array[] $list name, from, to
 * @return bool
 */
function ws_bulk_over_list($kind, $list)
{
    foreach ((array) $list as $item) {
        if (ws_bulk_over(ws_change_field($kind, (string) ($item['name'] ?? '')), $item['from'] ?? null, $item['to'] ?? null)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a rule writes over a filled field of one record. A text the model
 * has yet to write goes over whatever its fields hold.
 *
 * @param array $spec
 * @param array $kind   ws_change_types() entry
 * @param array $record
 * @return bool
 */
function ws_bulk_over_record($spec, $kind, $record)
{
    foreach ((array) (($spec['fields'] ?? array()) ?: array($spec['field'])) as $name) {
        $field = ws_change_field($kind, $name);
        $from = $field ? ws_change_current_value($field, $record) : null;

        if (!ws_bulk_filled($field, $from)) {
            continue;
        }

        if (($spec['operation'] === 'generate') || (ws_bulk_new_value($spec, $field, $record) !== null)) {
            return true;
        }
    }

    return false;
}

/**
 * Which records a rule writes over, of those it reaches. A plain column is
 * read for all of them together; what a record works out (a file's words, a
 * page's folder) is read one by one.
 *
 * @param array $asker who applies it: a record they may not change is left out
 * @param array $spec  checked by ws_bulk_input()
 * @param int[] $ids   the records it reaches
 * @return int[]
 */
function ws_bulk_over_ids($asker, $spec, $ids)
{
    $type = (string) $spec['type'];
    $kind = ws_change_types()[$type];
    $ids = array_values(array_filter(array_map('intval', (array) $ids)));

    if (!$ids || ((string) $spec['action'] !== 'update')) {
        return array();
    }

    $columns = array();

    foreach ((array) (($spec['fields'] ?? array()) ?: array($spec['field'])) as $name) {
        $field = ws_change_field($kind, $name);

        if (!$field || in_array($field[0], array('bool', 'enum', 'role'), true)) {
            continue;
        }

        $plain = ($type !== 'page') && in_array($field[0], array('text', 'long', 'keywords', 'money', 'int', 'decimal', 'code', 'date', 'email'), true);
        $columns[] = ($plain && waf_table_has_column($kind['table'], $field[3])) ? $field[3] : '';
    }

    if (!$columns) {
        return array();
    }

    $over = array();
    $key = $kind['key'] ?? 'id';

    if (!in_array('', $columns, true)) {
        foreach (array_chunk($ids, 200) as $some) {
            foreach ((array) db_items("SELECT " . $key . " AS id, " . implode(', ', array_unique(array_diff($columns, array('id')))) . " FROM " . $kind['table'] . " WHERE " . $key . " IN (" . implode(',', $some) . ")") as $record) {
                if (ws_bulk_over_record($spec, $kind, $record)) {
                    $over[] = (int) $record['id'];
                }
            }
        }
    } else {
        foreach ($ids as $id) {
            $record = ws_change_record($type, $id);

            if (($record !== null) && ws_bulk_over_record($spec, $kind, $record)) {
                $over[] = $id;
            }
        }
    }

    return array_values(array_filter(array_intersect($ids, $over), function ($id) use ($asker, $type) {
        return ws_change_allowed($asker, $type, (int) $id);
    }));
}

/**
 * The records written over before the others, each in their own order. Pure.
 *
 * @param int[] $ids
 * @param int[] $over
 * @return int[]
 */
function ws_bulk_over_first($ids, $over)
{
    return array_merge(array_values(array_intersect($ids, $over)), array_values(array_diff($ids, $over)));
}

/**
 * The same of a card's rows, as they are kept with the proposal; the rows of
 * one product stay together. Pure.
 *
 * @param array[] $rows over, row
 * @return array[]
 */
function ws_bulk_over_rows_first($rows)
{
    $over = array_filter(array_column(array_filter($rows, function ($row) {
        return !empty($row['over']);
    }), 'row'));
    $first = array_filter($rows, function ($row) use ($over) {
        return !empty($row['over']) || (!empty($row['row']) && in_array($row['row'], $over, true));
    });

    return array_merge(array_values($first), array_values(array_diff_key($rows, $first)));
}

/**
 * How many records the kept rows say are written over, of a card that keeps
 * them all; a product with several rows is one. Pure.
 *
 * @param array[] $rows over, row, state
 * @return int
 */
function ws_bulk_over_count($rows)
{
    $seen = array();

    foreach (array_values((array) $rows) as $at => $row) {
        if (!empty($row['over']) && ((string) ($row['state'] ?? '') === '')) {
            $seen[!empty($row['row']) ? 'r' . (int) $row['row'] : $at] = true;
        }
    }

    return count($seen);
}

/**
 * The card's line: how many records, and how many of them write over a filled
 * field. Pure but for lang().
 *
 * @param int $total
 * @param int $over
 * @return string '' when none does
 */
function ws_bulk_over_said($total, $over)
{
    if ((int) $over < 1) {
        return '';
    }

    return lang(array(
        'string' => ((int) $over === 1) ? '{var:1} record{suffix:1}, {var:2} of them writes over a filled field' : '{var:1} record{suffix:1}, {var:2} of them write over a filled field',
        'vars'   => array((int) $total, (int) $over),
        'suffix' => array(((int) $total === 1) ? '' : 's', ''),
    ));
}

/**
 * What a row that writes over says. Where every record of the card does, the
 * card's line has said it. Pure but for lang().
 *
 * @param bool $over
 * @param int  $count how many do
 * @param int  $total
 * @return string
 */
function ws_bulk_over_mark($over, $count, $total)
{
    return ($over && ((int) $count < (int) $total)) ? lang('Writes over a filled field') : '';
}

/* ---------------------------------------------------------------------------
   The list, a part at a time
   --------------------------------------------------------------------------- */

/**
 * The records the list holds for this reader, by key: a record's id, a row's
 * place or number, and below nought the place of a row kept with the
 * proposal.
 *
 * @param array   $change ws_ai_changes
 * @param array   $spec
 * @param array   $state
 * @param array   $asker  the person who asked
 * @param array[] $rows   the kept rows this reader sees
 * @return int[]
 */
function ws_bulk_compare_keys($change, $spec, $state, $asker, $rows)
{
    if ((string) ($spec['action'] ?? '') === 'create' && !ws_bulk_work_is($spec)) {
        return array_keys((array) ($spec['rows'] ?? array()));
    }

    if (ws_bulk_pictures_is($spec)) {
        // In the order of the card's rows.
        $ids = array_map('intval', array_keys((array) $spec['values']));

        return array_values(array_unique(array_merge(array_intersect(array_map('intval', array_column($rows, 'row')), $ids), $ids)));
    }

    $kept = ws_bulk_compare_kept_keys($rows);

    // Every row of these is kept.
    if (ws_bulk_work_is($spec) || ws_ai_mk_is($spec)) {
        return $kept;
    }

    if ((string) $change['status'] !== 'pending') {
        $named = array_map('intval', array_column($rows, 'id'));

        return array_merge($kept, (count($named) === count($rows)) ? array_values(array_diff(array_map('intval', (array) ($state['ids'] ?? array())), $named)) : array());
    }

    $ids = ws_bulk_match($spec + array('scope' => 'all', 'only_empty' => ''), $asker)['ids'];

    return ws_bulk_over_first($ids, ws_bulk_over_ids($asker, $spec, $ids));
}

/**
 * The keys of the rows kept with a proposal: -1 for the first. Pure.
 *
 * @param array[] $rows
 * @return int[]
 */
function ws_bulk_compare_kept_keys($rows)
{
    return $rows ? array_map('intval', range(-1, -count($rows))) : array();
}

/**
 * The keys a part is asked for, as they were sent: those of the list alone,
 * at most one part. Pure.
 *
 * @param string $asked keys with commas between
 * @param int[]  $keys  ws_bulk_compare_keys()
 * @return int[]
 */
function ws_bulk_compare_asked($asked, $keys)
{
    $asked = array_map('intval', array_filter(explode(',', (string) $asked), 'is_numeric'));

    return array_slice(array_values(array_intersect($asked, $keys)), 0, WS_BULK_COMPARE_PART);
}

/**
 * A row of the list. Pure.
 *
 * @param string  $label
 * @param array[] $fields label, from, to, source (ws_change_pair_show())
 * @param array   $more   over: words of a row that writes over; note: a quiet
 *                        line under the name; said: words for an empty side
 * @param string  $action update | create
 * @return array label, over, note, said, parts: name ('' for a record's only
 *               field), from and to in segments
 */
function ws_bulk_compare_row($label, $fields, $more = array(), $action = 'update')
{
    $parts = ws_change_compare_rows($fields, $action);

    foreach ($parts as $at => $part) {
        $parts[$at] = array('name' => ((count($parts) > 1) || ($action === 'create')) ? $part['label'] : '', 'from' => $part['from'], 'to' => $part['to']);
    }

    return $more + array('label' => (string) $label, 'over' => '', 'note' => '', 'said' => array(), 'parts' => $parts);
}

/**
 * A record of a rule: what its fields hold and would hold, while the card
 * waits; what they hold now, once it was decided.
 *
 * @param array $spec
 * @param array $asker who applies it
 * @param int   $id
 * @param bool  $waits
 * @return array ws_bulk_compare_row(), over true where it writes over
 */
function ws_bulk_compare_record($spec, $asker, $id, $waits)
{
    $type = (string) $spec['type'];
    $kind = ws_change_types()[$type];
    $record = ws_change_record($type, $id);

    if ($record === null) {
        return ws_bulk_compare_row($kind['label'] . ' #' . (int) $id, array(), array('note' => lang('This record is not there any more.')));
    }

    // Applying leaves it out, and its name and words are not theirs to read.
    if (!ws_change_allowed($asker, $type, (int) $id)) {
        return ws_bulk_compare_row($kind['label'], array(), array('note' => lang('Left out: the person who asked may not change this record.')));
    }

    $name = ws_change_card_name($type, $record);
    $name = ($name !== '') ? $name : '#' . (int) $id;

    if ($spec['action'] === 'delete') {
        return ws_bulk_compare_row($name, array());
    }

    $fields = array();
    $same = true;
    $moved = $waits && isset($spec['was'][(int) $id]);
    $writes = ($spec['operation'] === 'generate');

    foreach ((array) (($spec['fields'] ?? array()) ?: array($spec['field'])) as $key) {
        $field = ws_change_field($kind, $key);

        if (!$field) {
            continue;
        }

        $from = ws_change_current_value($field, $record);

        if (!$waits) {
            $fields[] = array('label' => $field[2]) + ws_change_pair_show($type, $field, array('name' => $key, 'from' => '', 'to' => $from), 0, (int) $id, false);
            continue;
        }

        $moved = $moved && ($spec['was'][(int) $id] !== ws_bulk_was_mark($from));
        $to = ($writes || $moved) ? null : ws_bulk_new_value($spec, $field, $record);
        $same = $same && ($to === null);
        $fields[] = array('label' => $field[2]) + ws_change_pair_show($type, $field, array('name' => $key, 'from' => $from, 'to' => ($to === null) ? $from : $to), 0, (int) $id, true, !$writes);
    }

    if (!$waits) {
        return ws_bulk_compare_row($name, $fields, array('note' => lang('What it holds now'), 'said' => array('from' => lang('Not kept'))), 'now');
    }

    return ws_bulk_compare_row($name, $fields, array(
        'over' => !$moved && ws_bulk_over_record($spec, $kind, $record),
        'note' => $moved ? lang('Changed since this was proposed, so it is left as it is.') : (($same && !$writes) ? lang('Stays as it is.') : ''),
        'said' => $writes ? array('to' => lang('Written by Pinegrap AI as it is applied')) : array(),
    ));
}

/**
 * A row of new products or variant sets: each field it gives, whole.
 *
 * @param array      $spec
 * @param int        $index
 * @param array|null $kept  its row kept with the proposal: of a set the
 *                          variants and what is made beside it
 * @return array ws_bulk_compare_row()
 */
function ws_bulk_compare_new($spec, $index, $kept)
{
    $type = (string) $spec['type'];
    $values = (array) ($spec['rows'][$index] ?? array());
    $matrix = ws_bulk_sets_is($spec) ? (array) ($kept['matrix'] ?? array()) : array();
    $fields = array();
    $title = trim((string) ($values['short_description'] ?? ''));
    $name = $matrix ? (string) $kept['label'] : (($title !== '') ? $title : (string) ($values['name'] ?? ''));

    foreach (ws_bulk_create_fields($values) as $key => $value) {
        $field = ws_change_field(ws_change_types()[$type], $key);

        // A set's variants stand with their prices below.
        if (!$field || in_array($value, array(null, '', array()), true) || ($matrix && in_array($key, array('axes', 'variants', 'price_rules'), true))) {
            continue;
        }

        $fields[] = array('label' => $field[2]) + ws_change_pair_show($type, $field, array('name' => $key, 'to' => $value), 0, 0, false);
    }

    if (!empty($values['placeholder'])) {
        $fields[] = array('label' => lang('Pictures'), 'from' => '', 'to' => lang('a placeholder picture'));
    }

    return ws_bulk_compare_row($name, array_merge($fields, ws_bulk_compare_variants($matrix)), array(), 'create');
}

/**
 * The variants of a set as fields: one by its options, with its SKU, price,
 * stock and what else is its own. Pure.
 *
 * @param array $matrix ws_change_vs_matrix_item()
 * @return array[] label, from, to
 */
function ws_bulk_compare_variants($matrix)
{
    $out = array();
    $names = array_slice((array) ($matrix['head'] ?? array()), (int) ($matrix['price'] ?? 0) + 1);

    foreach ((array) ($matrix['rows'] ?? array()) as $row) {
        $says = array((string) ($row['sku'] ?? ''), (string) ($row['price'] ?? '') . (!empty($row['manual']) ? ' (' . $matrix['manual'] . ')' : ''));

        foreach (array_merge(array($row['stock'] ?? ''), (array) ($row['more'] ?? array())) as $place => $text) {
            if (((string) $text !== '') && ($text !== '—')) {
                $says[] = (isset($names[$place]) ? rtrim((string) $names[$place], ': ') . ': ' : '') . $text;
            }
        }

        $out[] = array('label' => implode(' / ', array_map('strval', (array) ($row['options'] ?? array()))), 'from' => '', 'to' => implode(' · ', array_filter($says, 'strlen')));
    }

    return $out;
}

/**
 * A product of a pictures card: every file it has and will have, or the texts
 * of its pictures.
 *
 * @param array   $spec
 * @param int     $id
 * @param array[] $rows its rows kept with the proposal
 * @return array ws_bulk_compare_row()
 */
function ws_bulk_compare_pictures($spec, $id, $rows)
{
    $over = (bool) array_filter(array_column($rows, 'over'));
    $fields = array();

    if ((string) $spec['operation'] === 'picture_texts') {
        foreach ((array) $spec['values'][$id] as $file => $text) {
            $fields[] = array('label' => (string) $file, 'from' => (string) ($spec['had'][$id][$file] ?? ''), 'to' => (string) $text);
        }

        $label = explode(' · ' . ($rows[0]['file'] ?? "\n"), (string) ($rows[0]['label'] ?? ''))[0];
        $row = ws_bulk_compare_row($label, $fields, array('over' => $over));

        foreach ($fields as $at => $field) {
            $row['parts'][$at]['name'] = $field['label'];
        }

        return $row;
    }

    $had = array_map('strval', array_values((array) ($spec['had'][$id] ?? array())));
    $new = array_map('strval', array_values((array) $spec['values'][$id]));
    $after = ws_bulk_pictures_after($had, $new, (string) $spec['value'], ws_bulk_pictures_placeholders($had));

    return ws_bulk_compare_row($rows[0]['label'] ?? '#' . (int) $id, array(array('label' => '', 'from' => implode("\n", $had), 'to' => implode("\n", $after))), array('over' => $over));
}

/**
 * A row of a card of work: each field it gives whole, what it came to, and
 * the sentence of one that is no field (an order's step, a refusal).
 *
 * @param array $viewer
 * @param array $change
 * @param array $spec
 * @param array $shown ws_bulk_work_rows_for()
 * @return array ws_bulk_compare_row()
 */
function ws_bulk_compare_work($viewer, $change, $spec, $shown)
{
    $type = (string) $spec['type'];
    $kind = ws_change_types()[$type];
    $one = $spec['rows'][(int) ($shown['row'] ?? 0)] ?? null;
    $mark = (string) ($shown['mark'] ?? '');
    $mark .= (($mark !== '') && ((string) ($shown['why'] ?? '') !== '')) ? ': ' . $shown['why'] : '';
    $more = array('over' => !empty($shown['over']) && ((string) ($shown['state'] ?? '') === ''), 'note' => $mark);
    $fields = array();

    if (!$one || ws_bulk_pressed_is($spec)) {
        $says = ((string) ($shown['state'] ?? '') === 'refused') ? '' : (string) $shown['to'];

        return ws_bulk_compare_row($shown['label'], ($says !== '') ? array(array('label' => '', 'from' => (string) ($shown['from'] ?? ''), 'to' => $says)) : array(), $more, 'create');
    }

    foreach ((array) $one['fields'] as $item) {
        $field = ws_change_field($kind, (string) $item['name']);

        if (!$field || (($spec['action'] === 'create') && in_array($item['to'], array(null, '', array()), true))) {
            continue;
        }

        $said = ws_bulk_work_shown($viewer, $type, 'update', array($item), WS_CHANGE_WHOLE_MAX);

        // A channel is named as the card names it.
        if ((string) $item['name'] === 'channel_id') {
            $channel = ws_channel((int) (((array) $item['to'])[0] ?? 0));
            $said['to'] = $channel ? '#' . $channel['name'] : $said['to'];
        }

        $fields[] = array('label' => $field[2]) + $said;
    }

    return ws_bulk_compare_row($shown['label'], $fields, $more, (string) $spec['action']);
}

/**
 * Whether an e-mail conversation is still as it was proposed: applying leaves
 * one that moved as it is. A card kept with a part of its rows does not tell
 * which conversation each is.
 *
 * @param array   $spec
 * @param array[] $rows all that are kept, in the order of the ids
 * @param array   $kept one of them
 * @return bool
 */
function ws_bulk_compare_mail_stands($spec, $rows, $kept)
{
    $at = array_search($kept, $rows, true);
    $id = (($at !== false) && (count($rows) === count((array) $spec['ids']))) ? (int) $spec['ids'][$at] : 0;
    $record = ($id > 0) ? ws_change_record('mail_state', $id) : null;

    return ($id < 1) || (($record !== null) && ws_ai_mk_unmoved($spec, $id, $record));
}

/**
 * One part of the list behind "Compare", for a reader whose card is open to
 * them (ws_change_compare()). The first part brings the keys of every record,
 * in the order they are drawn, and each later one is asked for by its keys,
 * so a record changed meanwhile moves no other out of the list.
 *
 * @param array       $viewer
 * @param array       $change ws_ai_changes
 * @param array       $entry  its ws_changes_map() entry for this reader
 * @param string|null $asked  keys with commas between; null for the first part
 * @return array ok, error, list, create (one column of values), gone (names
 *               alone), keys (of the first part), read (how many of the keys
 *               asked for are done), rows, note
 */
function ws_bulk_compare($viewer, $change, $entry, $asked = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_reach.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');

    $spec = (array) json_decode((string) $change['fields'], true);
    $state = (array) json_decode((string) $change['snapshot'], true);
    $waits = ((string) $change['status'] === 'pending');
    $work = ws_bulk_work_is($spec);
    $new = (string) ($spec['action'] ?? '') === 'create';
    $asker = ws_change_viewer_for_id((int) $change['requested_by']);
    $bulk = ws_bulk_present($change);
    $rows = $bulk['rows'];

    if ($work) {
        $rows = ws_bulk_work_rows_for($viewer, $change, $spec, $bulk, (int) $change['requested_by'] === (int) $viewer['id']);
    } elseif (ws_ai_mk_is($spec)) {
        $rows = ws_ai_mk_sample_for($viewer, $rows);
    }

    $keys = is_array($asker) ? ws_bulk_compare_keys($change, $spec, $state, $asker, $rows) : array();
    $part = ($asked === null) ? array_slice($keys, 0, WS_BULK_COMPARE_PART) : ws_bulk_compare_asked($asked, $keys);
    $over = (int) ($entry['bulk']['over'] ?? 0);
    $total = (int) ($entry['bulk']['total'] ?? 0);
    $since = microtime(true);
    $bytes = 0;
    $out = array();

    foreach ($part as $key) {
        if ($new && !$work) {
            $row = ws_bulk_compare_new($spec, $key, $rows[$key] ?? null);
        } elseif (ws_bulk_pictures_is($spec)) {
            $row = ws_bulk_compare_pictures($spec, $key, array_values(array_filter($rows, function ($one) use ($key) {
                return (int) ($one['row'] ?? 0) === (int) $key;
            })));
        } elseif ($work) {
            $row = ws_bulk_compare_work($viewer, $change, $spec, $rows[-$key - 1]);
        } elseif ($key < 0) {
            $kept = $rows[-$key - 1];
            $moved = $waits && ws_ai_mk_is($spec) && !ws_bulk_compare_mail_stands($spec, $bulk['rows'], $kept);
            $row = ws_bulk_compare_row($kept['label'], (($spec['action'] ?? '') === 'delete') ? array() : array(array('label' => '', 'from' => (string) $kept['from'], 'to' => (string) $kept['to'])), array('over' => !$moved && !empty($kept['over']), 'note' => $moved ? lang('Changed since this was proposed, so it is left as it is.') : ''));
        } else {
            $row = ws_bulk_compare_record($spec, $asker, $key, $waits);
        }

        $row['over'] = $waits ? ws_bulk_over_mark((bool) $row['over'], $over, $total) : '';
        $out[] = $row;
        $bytes += strlen((string) json_encode($row));

        if (($bytes > WS_BULK_COMPARE_BYTES) || ((microtime(true) - $since) > WS_BULK_COMPARE_SECONDS)) {
            break;
        }
    }

    // Set aside before it was applied: no list of its records was kept.
    $lost = (($asked === null) && !$waits && !$work && !$new) ? max(0, $total - count($keys)) : 0;

    return array(
        'ok'     => true,
        'error'  => '',
        'list'   => true,
        'create' => $new || ws_bulk_pressed_is($spec),
        'gone'   => (string) ($spec['action'] ?? '') === 'delete',
        'keys'   => ($asked === null) ? $keys : array(),
        'read'   => count($out),
        'rows'   => $out,
        'note'   => (($lost > 0) && !ws_bulk_pictures_is($spec)) ? (($lost === 1) ? lang('1 more record is not listed: its values were not kept.') : lang(array('string' => '{var:1} more records are not listed: their values were not kept.', 'vars' => $lost))) : '',
    );
}
