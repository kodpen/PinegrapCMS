<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a proposed change laid anew on a record that changed under it.
 * A field may hold a whole map or list (a submission's answers, a record's
 * translations, a task's people), and the change then keeps all of it as it
 * was and as it will be. Written as it stands it would put back every other
 * entry somebody corrected meanwhile, so only what the change itself alters
 * is laid on what the record holds now.
 *
 * Loaded with require_once by change_chain_apply.php.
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
 * One item of a change against the record as it is now: "from" is what the
 * record holds, "to" the same with the change's own part laid over it. The
 * two are equal where nothing is left to change.
 *
 * @param array $field  the field's definition, with a column to read it from
 * @param array $item   name, from, to
 * @param array $record ws_change_record()
 * @return array item; gone, the names of what the change alters and the
 *               record has no more (the item is then as it was)
 */
function ws_change_relaid($field, $item, $record)
{
    $now = ws_change_current_value($field, $record);
    $from = $item['from'] ?? null;
    $to = $item['to'] ?? null;
    $keeps = function ($from, $to) use ($item) {
        return array('item' => array('from' => $from, 'to' => $to) + $item, 'gone' => array());
    };

    // These keep the entries they name alone.
    if ($field[0] === 'words') {
        $now = ws_assist_pt_now((array) $now, $to);
        $gone = array_keys(array_filter($now, 'is_null'));

        return $gone ? array('item' => $item, 'gone' => $gone) : $keeps($now, $to);
    }

    if ($field[0] === 'task_fields') {
        $held = array();

        foreach (array_keys((array) $to) as $key) {
            $held[$key] = $now[$key] ?? null;
        }

        return $keeps($held, $to);
    }

    if ($field[0] === 'record_files') {
        $held = ws_pf_now($field, $now, $to);

        // The file the change puts there, under the name the change keeps.
        foreach ((array) $to as $name => $file) {
            if (empty($file['canvas']) && ((int) ($file['id'] ?? 0) === (int) ($held[$name]['id'] ?? -1))) {
                $held[$name] = $file;
            }
        }

        return $keeps($held, $to);
    }

    if (in_array($field[0], array('stock_places', 'shelves', 'image_alts'), true) || ($field[3] === '__cells')) {
        return $keeps(ws_pf_now($field, $now, $to), $to);
    }

    if (!is_array($now) || !is_array($from) || !is_array($to)) {
        return $keeps($now, $to);
    }

    // A form that lost the field has nowhere to write its answer.
    if ($field[0] === 'answers') {
        $gone = array();

        foreach ($to as $name => $answer) {
            if (!array_key_exists($name, $now) && (!array_key_exists($name, $from) || ($from[$name] !== $answer))) {
                $gone[] = (string) $name;
            }
        }

        return $gone ? array('item' => $item, 'gone' => $gone) : $keeps($now, ws_change_relaid_map($from, $to, $now));
    }

    if (($field[0] === 'texts') || ($field[0] === 'market_prices')) {
        $laid = ws_change_relaid_map($from, $to, $now);
        ksort($laid);

        // The engines of the texts it replaces, for an Undo.
        if (isset($item['from_engines'])) {
            $item['from_engines'] = ws_assist_tr_from_engines((array) ($record['__tr_engines:' . substr($field[3], 5)] ?? array()), $now, $laid);
        }

        return array('item' => array('from' => $now, 'to' => $laid) + $item, 'gone' => array());
    }

    $lists = array('ids', 'zones', 'task_refs', 'lines', 'images', 'options', 'bundle_items', 'sale_values', 'objects');

    // One id read from a column of its own is one value.
    if (!in_array($field[0], $lists, true) || (($field[0] === 'ids') && !is_array($record[$field[3]] ?? null))) {
        return $keeps($now, $to);
    }

    $laid = ws_change_relaid_list($field, $from, $to, $now);

    // A set of numbers or references is kept in order (ws_change_current_value()).
    if (in_array($field[0], array('zones', 'task_refs'), true)) {
        sort($laid);
    }

    return $keeps($now, $laid);
}

/**
 * A list laid anew: each entry goes by what tells it from the others, so an
 * entry changed, added, taken out or moved by either side is one step of its
 * own. Pure.
 *
 * @param array $field
 * @param array $from the list the change was made against
 * @param array $to   the list it asks for
 * @param array $now  the record's
 * @return array
 */
function ws_change_relaid_list($field, $from, $to, $now)
{
    $many = ($field[0] === 'options') ? ws_change_relaid_many($from, $to, $now) : array();
    $keyed = array();

    foreach (array('from' => $from, 'to' => $to, 'now' => $now) as $side => $list) {
        $keyed[$side] = array();
        $times = array();

        foreach (array_values($list) as $entry) {
            $key = ws_change_relaid_key($field, $entry, $many);
            $times[$key] = ($times[$key] ?? 0) + 1;
            $keyed[$side][$key . '#' . $times[$key]] = $entry;
        }
    }

    // A step the change adds is there already, by its title: written before
    // the answer was lost, or added by hand.
    if ($field[0] === 'objects') {
        $held = array();

        foreach (array_diff_key($keyed['now'], $keyed['from']) as $key => $entry) {
            $held['new:' . ($entry['title'] ?? '') . '#1'] = $key;
        }

        $sent = array();

        foreach ($keyed['to'] as $key => $entry) {
            $there = isset($keyed['from'][$key]) ? null : ($held[$key] ?? null);
            $sent[$there ?? $key] = ($there === null) ? $entry : (array_intersect_key($keyed['now'][$there], array('id' => 0)) + $entry + $keyed['now'][$there]);
        }

        $keyed['to'] = $sent;
    }

    $ordered = in_array($field[0], array('images', 'objects'), true) || ($field[3] === '__choices');

    // One entry replaced by another is one value: the change's stands.
    if ((count($from) === 1) && (count($to) === 1) && (count($now) === 1) && (key($keyed['from']) !== key($keyed['to']))) {
        return array_values($keyed['to']);
    }

    return array_values(ws_change_relaid_map($keyed['from'], $keyed['to'], $keyed['now'], $ordered));
}

/**
 * The attributes one of the lists gives more than one option of. Pure.
 *
 * @param array ...$lists of attribute_id, option_id
 * @return array attribute_id => true
 */
function ws_change_relaid_many(...$lists)
{
    $many = array();

    foreach ($lists as $list) {
        foreach (array_count_values(array_map('intval', array_column($list, 'attribute_id'))) as $id => $count) {
            if ($count > 1) {
                $many[$id] = true;
            }
        }
    }

    return $many;
}

/**
 * What tells an entry of a list from the others: a product, an attribute, a
 * step by its id; a line that is "name: value" by its name, a day's line by
 * its first day; anything else is itself. Pure.
 *
 * @param array $field
 * @param mixed $entry
 * @param array $many ws_change_relaid_many()
 * @return string
 */
function ws_change_relaid_key($field, $entry, $many = array())
{
    if (is_array($entry)) {
        switch ($field[0]) {
            case 'options':
                return (int) ($entry['attribute_id'] ?? 0) . (isset($many[(int) ($entry['attribute_id'] ?? 0)]) ? ':' . (int) ($entry['option_id'] ?? 0) : '');

            case 'bundle_items':
                return (string) (int) ($entry['product_id'] ?? 0);

            case 'sale_values':
                return (string) (int) ($entry['form_field_id'] ?? 0);

            case 'objects':
                return ((int) ($entry['id'] ?? 0) > 0) ? 'id:' . (int) $entry['id'] : 'new:' . ($entry['title'] ?? '');
        }

        return (string) json_encode($entry);
    }

    $entry = (string) $entry;

    switch (($field[0] === 'lines') ? $field[3] : '') {
        case '__taxes':
            $at = strrpos($entry, ':');
            break;

        case '__base_rates':
        case '__shipping_cutoffs':
            $at = strpos($entry, ':');
            break;

        case '__offered_on':
        case '__days':
            $at = strpos($entry, ' ');
            break;

        default:
            $at = false;
    }

    return ($at === false) ? $entry : trim(substr($entry, 0, $at));
}

/**
 * The record's map now with the change's own part laid over it: what the
 * change alters is as it asks, what it adds is added, what it takes out goes,
 * and every other entry is as the record has it. An entry that is a map is
 * laid the same way. The order is the record's too, unless the change moved
 * entries itself. Pure.
 *
 * @param array $from    key => entry, the record's as the change was made
 * @param array $to      key => entry, asked for
 * @param array $now     key => entry, the record's now
 * @param bool  $ordered whether an order the change asks for is kept
 * @return array
 */
function ws_change_relaid_map($from, $to, $now, $ordered = false)
{
    $laid = array();

    foreach ($now as $key => $entry) {
        $was = array_key_exists($key, $from);

        if (!array_key_exists($key, $to)) {
            if (!$was) {
                $laid[$key] = $entry;
            }
        } elseif ($was && ($from[$key] === $to[$key])) {
            $laid[$key] = $entry;
        } elseif ($was && is_array($from[$key]) && is_array($to[$key]) && is_array($entry)) {
            $laid[$key] = ws_change_relaid_map($from[$key], $to[$key], $entry);
        } else {
            $laid[$key] = $to[$key];
        }
    }

    foreach ($to as $key => $entry) {
        // One the change leaves alone and the record lost since stays out.
        if (!array_key_exists($key, $now) && (!array_key_exists($key, $from) || ($from[$key] !== $entry))) {
            $laid[$key] = $entry;
        }
    }

    $moved = $ordered && (array_keys(array_intersect_key($from, $to)) !== array_keys(array_intersect_key($to, $from)));
    $first = array_keys(array_intersect_key($moved ? $to : $now, $laid));
    $order = array_flip($first);

    // The rest each after the entry it stands after on its own side, and at
    // the end what is added at the end.
    $side = array_keys($moved ? $now : $to);
    $last = -1;

    foreach ($side as $at => $key) {
        $last = isset($order[$key]) ? $at : $last;
    }

    $before = null;

    foreach ($side as $at => $key) {
        if (array_key_exists($key, $laid) && !isset($order[$key])) {
            $place = ($before === null) ? 0 : ((int) array_search($before, $first, true) + 1);
            array_splice($first, ($at > $last) ? count($first) : $place, 0, array($key));
            $order[$key] = true;
        }

        $before = isset($order[$key]) ? $key : $before;
    }

    $out = array();

    foreach ($first as $key) {
        $out[$key] = $laid[$key];
    }

    return $out;
}
