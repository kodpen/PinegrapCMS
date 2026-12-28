<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the amounts of a drafted flow on its card.
 *
 * A draft keeps an amount as each of its boxes takes it: minor units in a
 * "Change a record" box, whole units in a condition on a count in money. The
 * card names every one of them with its currency and, where the site
 * converted what the person named, says from what: a person sees "$0.08"
 * before they open the draft as a flow. Nothing is converted here; the
 * amounts are found and written with the helpers of change_currency.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most rows of amounts a draft card draws. */
define('WS_FLOW_DRAFT_CARD_AMOUNTS', 12);

/**
 * What the site wrote of a conversion before a draft's reason
 * (ws_change_currency_note()), as the card's "Converted" row says it: read
 * from the reason before and after the site's own step, never from the
 * words of the assistant. Pure.
 *
 * @param mixed $before the reason as it was sent
 * @param mixed $after  the reason the conversion gave
 * @return string '' when nothing was converted
 */
function ws_flow_draft_converted($before, $after)
{
    $before = is_scalar($before) ? trim((string) $before) : '';
    $after = is_scalar($after) ? trim((string) $after) : '';
    $lead = lang('Converted') . ': ';

    if (($after === $before) || (strpos($after, $lead) !== 0) || (($before !== '') && (substr($after, -strlen($before)) !== $before))) {
        return '';
    }

    $words = trim(substr($after, strlen($lead), strlen($after) - strlen($lead) - strlen($before)));

    return (substr($words, -1) === '.') ? substr($words, 0, -1) : $words;
}

/**
 * A draft's notes without the conversion its card has a row for. Pure.
 *
 * @param string[] $notes
 * @param string   $converted ws_flow_draft_converted()
 * @return string[]
 */
function ws_flow_draft_notes_beside($notes, $converted)
{
    $lead = lang('Converted') . ': ' . $converted . '.';

    return array_values(array_filter(array_map(function ($note) use ($lead, $converted) {
        return (($converted !== '') && (strpos($note, $lead) === 0)) ? trim(substr($note, strlen($lead))) : $note;
    }, $notes), 'strlen'));
}

/**
 * The amounts the fields of a change set, in words by field, each in the
 * currency its record keeps it in. One whose currency cannot be told is left
 * out, as is a value of the run.
 *
 * @param string $type   a kind of ws_change_types()
 * @param string $action
 * @param mixed  $id     the record, or a value of the run
 * @param array  $fields field => value
 * @return array[] label, texts
 */
function ws_flow_draft_field_amounts($type, $action, $id, $fields)
{
    $kind = ws_change_types()[$type] ?? null;
    $out = array();

    if (($kind === null) || !ws_change_currency_kind($type)) {
        return $out;
    }

    // Read only where the record itself says the currency.
    $record = (in_array($type, array('order', 'return', 'erp_quote', 'erp_invoice', 'table_row', 'task'), true) && is_scalar($id) && ctype_digit((string) $id) && ((int) $id > 0)) ? ws_change_record($type, (int) $id) : null;
    $known = ws_change_fields_for($kind, $action);

    foreach ($fields as $name => $value) {
        $field = $known[$name] ?? null;

        if (!is_array($field)) {
            continue;
        }

        $texts = array();
        ws_change_currency_walk($type, (string) $name, $field, $value, function ($minor, $key) use (&$texts, $type, $action, $name, $field, $record, $fields) {
            $own = ws_change_currency_own($type, $action, (string) $name, $field, $record, $fields, $key);

            if ($own !== '') {
                $texts[ws_change_currency_text($minor, $own ?? pg_shop_currency_code())] = true;
            }

            return $minor;
        });

        if ($texts) {
            $out[] = array('label' => (string) $field[2], 'texts' => array_map('strval', array_keys($texts)));
        }
    }

    return $out;
}

/**
 * The amounts a drafted flow's boxes hold, in the order of its boxes. The
 * unit of each is the one ws_change_currency_boxes() converts it in.
 *
 * @param array         $graph   ws_flow_graph_normalize()
 * @param string[]|null $touched the boxes a draft that changes a flow adds
 *                               or sets; null for all
 * @return array[] box, name (the field), label ('' to be called by its
 *                 box), texts
 */
function ws_flow_draft_amounts($graph, $touched = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency_draft.php');

    $out = array();
    $known = array();
    $nodes = array_values(array_filter((array) ($graph['nodes'] ?? array()), 'is_array'));

    foreach ($nodes as $node) {
        $known[(string) $node['id']] = array('kind' => (string) $node['kind'], 'config' => (array) ($node['config'] ?? array()));
    }

    // A figure in whole units, or in minor ones, as the box keeps it.
    $sum = function ($value, $scale) {
        $number = is_scalar($value) ? ws_flow_typed_number((string) $value) : null;

        return ($number === null) ? array() : array(ws_money_out((int) round($number * $scale)));
    };

    foreach ($nodes as $node) {
        $id = (string) $node['id'];
        $config = $known[$id]['config'];
        $found = array();

        if (($touched !== null) && !in_array($id, array_map('strval', $touched), true)) {
            continue;
        }

        switch ($known[$id]['kind']) {
            case 'change':
                if (is_array($config['fields'] ?? null) && (($config['action'] ?? '') !== 'delete') && is_scalar($config['record'] ?? null)) {
                    $found = ws_flow_draft_field_amounts((string) $config['record'], 'update', $config['id'] ?? 0, $config['fields']);
                }

                break;

            case 'condition':
                $rule = $config['rule'] ?? null;

                if (is_array($rule) && ws_change_currency_rule_money($rule, $known)) {
                    $found[] = array('label' => '', 'texts' => $sum($rule['value'] ?? '', (($rule['type'] ?? '') === 'record') ? 1 : 100));
                }

                break;

            case 'records_find':
                $money = ws_change_currency_read_money($config['record'] ?? '');
                $texts = array();

                foreach (ws_change_currency_list($config['where'] ?? null) as $condition) {
                    if (is_array($condition) && is_scalar($condition['column'] ?? null) && in_array((string) $condition['column'], $money, true)) {
                        $texts = array_merge($texts, $sum($condition['value'] ?? '', 100));
                    }
                }

                $found[] = array('label' => '', 'texts' => $texts);
                break;

            case 'row_add':
            case 'row_set':
            case 'rows_get':
            case 'row_get':
                $cells = array();

                foreach (ws_change_currency_list($config['cells'] ?? null) as $column => $value) {
                    $cells[] = array('column ' . $column => $value);
                }

                foreach (ws_change_currency_list($config['where'] ?? null) as $condition) {
                    if (is_array($condition) && is_scalar($condition['column'] ?? null)) {
                        $cells[] = array('column ' . $condition['column'] => $condition['value'] ?? '');
                    }
                }

                $texts = array();

                foreach ($cells as $cell) {
                    foreach (ws_flow_draft_field_amounts('table_row', 'create', 0, array('table_id' => $config['table_id'] ?? 0, 'cells' => $cell)) as $one) {
                        $texts = array_merge($texts, $one['texts']);
                    }
                }

                $found[] = array('label' => '', 'texts' => $texts);
                break;
        }

        foreach ($found as $at => $one) {
            if ($one['texts']) {
                $out[] = array('box' => $id, 'name' => $at, 'label' => $one['label'], 'texts' => array_values(array_unique($one['texts'])));
            }
        }
    }

    return $out;
}

/**
 * The first rows of a draft's card: its amounts, then what was converted, as
 * the card of a record change says it (ws_change_currency_rows()). A row is
 * called by its field; one with no field, and one of two boxes that set the
 * same field, by its box as well. The names keep the rows on the channel's
 * card, which leaves out the box_ rows beside its picture.
 *
 * @param array         $graph     ws_flow_graph_normalize()
 * @param string[]|null $touched   ws_flow_draft_amounts()
 * @param string        $converted ws_flow_draft_converted()
 * @return array[] name, label, from, to, html
 */
function ws_flow_draft_amount_rows($graph, $touched = null, $converted = '')
{
    $amounts = ws_flow_draft_amounts($graph, $touched);
    $names = $amounts ? ws_flow_box_names($graph['nodes'], ws_flow_kinds()) : array();
    $labels = array_count_values(array_column($amounts, 'label'));
    $rows = array();

    foreach (array_slice($amounts, 0, WS_FLOW_DRAFT_CARD_AMOUNTS) as $amount) {
        $box = (string) ($names[$amount['box']] ?? $amount['box']);
        $label = ($amount['label'] === '') ? $box : (($labels[$amount['label']] > 1) ? $box . ' · ' . $amount['label'] : $amount['label']);
        $rows[] = array('name' => 'amount_' . $amount['box'] . '_' . $amount['name'], 'label' => $label, 'from' => '', 'to' => implode(', ', $amount['texts']), 'html' => '');
    }

    $more = count($amounts) - WS_FLOW_DRAFT_CARD_AMOUNTS;

    if ($more > 0) {
        $rows[] = array('name' => 'amount_more', 'label' => '', 'from' => '', 'to' => '+' . $more, 'html' => '');
    }

    if ($converted !== '') {
        $rows[] = array('name' => 'converted', 'label' => lang('Converted'), 'from' => '', 'to' => $converted, 'html' => '');
    }

    return $rows;
}

/**
 * The rows of a draft's card for the steps that record a person's agreement
 * to e-mail (a contact's opt-in, asks_yes of its kind) when the flow runs.
 * A no gets none; a value the run fills in is not known and gets one. Pure
 * but for the catalogue.
 *
 * @param array         $graph   ws_flow_graph_normalize()
 * @param string[]|null $touched ws_flow_draft_amounts()
 * @param array|null    $types   ws_change_types()
 * @return array[] name, label, from, to, html
 */
function ws_flow_draft_opt_in_rows($graph, $touched = null, $types = null)
{
    $types = ($types === null) ? ws_change_types() : $types;
    $nodes = array_values(array_filter((array) ($graph['nodes'] ?? array()), 'is_array'));
    $names = array();
    $rows = array();

    foreach ($nodes as $node) {
        $id = (string) $node['id'];
        $config = (array) ($node['config'] ?? array());

        if (((string) $node['kind'] !== 'change') || (($config['action'] ?? '') === 'delete') || !is_scalar($config['record'] ?? null)
            || (($touched !== null) && !in_array($id, array_map('strval', $touched), true))) {
            continue;
        }

        foreach ((array) ($types[(string) $config['record']]['asks_yes'] ?? array()) as $field) {
            $value = is_array($config['fields'] ?? null) ? ($config['fields'][$field] ?? '') : '';

            if (in_array(is_scalar($value) ? strtolower(trim((string) $value)) : 'yes', array('', '0', 'false', 'no', 'off'), true)) {
                continue;
            }

            $names = $names ? $names : ws_flow_box_names($nodes, ws_flow_kinds());
            $rows[] = array('name' => 'agreement_' . $id . '_' . $field, 'label' => lang('Records agreement to e-mail'), 'from' => '', 'to' => (string) ($names[$id] ?? $id), 'html' => '');
        }
    }

    return $rows;
}
