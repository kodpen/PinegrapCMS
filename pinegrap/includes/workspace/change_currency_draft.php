<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the currency of the amounts in a flow and in a scheduled
 * action an assistant drafts. What is converted, what is refused and in
 * which words is change_currency.php's; here is only where a draft keeps its
 * amounts and in which unit: a condition on a count and one on a value a box
 * read take whole units as a person writes them, a record's field and a
 * change's fields take minor units, a workflow table's cells the currency of
 * their column.
 *
 * In a shop with one currency nothing is converted. Loaded with require_once where
 * a draft is made or held against the person's words.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');

/**
 * What the model is told to do about an amount of a flow's box.
 *
 * @return string
 */
function ws_change_currency_box_mend()
{
    return ' Give the figure as they wrote it, in the unit the setting takes, with currency: the code of the currency they named (an object of box id => code where the boxes differ). The site converts it and the card says both. Where it is not clear which currency they mean, ask them and propose nothing yet.';
}

/**
 * The amounts of a flow's boxes, and the same boxes with each amount said to
 * be in another currency converted to the shop's own. A box is one of a new
 * flow, or a change of one that exists: "set" has no kind and only some
 * settings, the rest is read from $graph. An amount of an ERP document, in
 * the document's own currency, and one of what started the run are left as
 * they are.
 *
 * @param mixed $boxes list of id, kind and settings (or config)
 * @param mixed $sent  a currency for all, or box id => currency
 * @param array $graph the flow the changes are for
 * @return array error, boxes, amounts (ws_change_currency_unsaid()), named
 */
function ws_change_currency_boxes($boxes, $sent, $graph = array())
{
    $out = array('error' => '', 'boxes' => $boxes, 'amounts' => array(), 'named' => array());

    if (!is_array($boxes) || !ws_change_currencies()) {
        return $out;
    }

    $base = pg_shop_currency_code();
    $known = array();

    foreach (array_merge((array) ($graph['nodes'] ?? array()), array_values($boxes)) as $box) {
        $id = (is_array($box) && is_scalar($box['id'] ?? null)) ? (string) $box['id'] : '';

        if ($id === '') {
            continue;
        }

        $known[$id] = array(
            'kind'   => is_string($box['kind'] ?? null) ? $box['kind'] : ($known[$id]['kind'] ?? ''),
            'config' => (array) ($box['settings'] ?? ($box['config'] ?? array())) + ($known[$id]['config'] ?? array()),
        );
    }

    $said = ws_change_currency_many() ? ws_change_currency_said($sent, array_keys($known)) : array();

    foreach ($boxes as $at => $box) {
        $id = (is_array($box) && is_scalar($box['id'] ?? null)) ? (string) $box['id'] : '';
        $part = isset($box['settings']) ? 'settings' : 'config';

        if (($id === '') || !is_array($box[$part] ?? null)) {
            continue;
        }

        $code = (string) ($said[$id] ?? '');
        $settings = $box[$part];
        $config = $known[$id]['config'];
        // One figure: $scale 100 for whole units, 1 for minor units.
        $sum = function ($value, $scale) use ($id, $code, $base, &$out) {
            $number = is_scalar($value) ? ws_flow_typed_number((string) $value) : null;
            $minor = ($number === null) ? 0 : (int) round($number * $scale);

            if ($minor === 0) {
                return $value;
            }

            $out['amounts'][] = array('minor' => abs($minor), 'own' => $base, 'said' => $code, 'converts' => true, 'field' => $id, 'box' => $id, 'whole' => $scale === 100, 'mend' => ws_change_currency_box_mend());

            if (($code === '') || ($code === $base)) {
                return $value;
            }

            $made = ws_change_currency_to_base($minor, $code);

            if ($made['error'] !== '') {
                $out['error'] = ($out['error'] !== '') ? $out['error'] : $id . ': ' . $made['error'];

                return $value;
            }

            $out['named'][] = array('code' => $code, 'rate' => (string) ws_change_currencies()[$code]['rate'], 'amounts' => array(array($minor, $made['minor'])));

            return ($scale === 1) ? $made['minor'] : ws_flow_derived_number($made['minor'] / $scale);
        };
        // Fields a change card has as well: read and converted as there.
        $fields = function ($type, $action, $record_id, $fields, $id_of) use ($id, $code, &$out) {
            foreach (ws_change_currency_amounts(array(array('type' => $type, 'action' => $action, 'id' => $record_id, 'fields' => $fields, 'currency' => $code))) as $amount) {
                $out['amounts'][] = array('field' => $id . '.' . $amount['field'], 'box' => $id, 'mend' => $amount['converts'] ? ws_change_currency_box_mend() : '') + $amount;
            }

            $record = ($id_of && is_scalar($record_id) && ctype_digit((string) $record_id) && ((int) $record_id > 0)) ? ws_change_record($type, (int) $record_id) : null;
            $done = ws_change_currency_apply($type, $action, $record, $fields, $code);

            if ($done['error'] !== '') {
                $out['error'] = ($out['error'] !== '') ? $out['error'] : $id . ': ' . $done['error'];
            }

            $out['named'] = array_merge($out['named'], array_values($done['named']));

            return $done['fields'];
        };

        switch ($known[$id]['kind']) {
            case 'condition':
                $rule = $settings['rule'] ?? null;

                if (is_array($rule) && ws_change_currency_rule_money($rule, $known)) {
                    $settings['rule']['value'] = $sum($rule['value'] ?? '', (($rule['type'] ?? '') === 'record') ? 1 : 100);
                }

                break;

            case 'records_find':
                $money = ws_change_currency_read_money($config['record'] ?? '');
                $where = ws_change_currency_list($settings['where'] ?? null);

                foreach ($where as $i => $condition) {
                    if (is_array($condition) && is_scalar($condition['column'] ?? null) && in_array((string) $condition['column'], $money, true)) {
                        $where[$i]['value'] = $sum($condition['value'] ?? '', 100);
                    }
                }

                if ($where) {
                    $settings['where'] = is_string($settings['where']) ? json_encode($where, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $where;
                }

                break;

            case 'change':
                if (is_array($settings['fields'] ?? null) && (($config['action'] ?? '') !== 'delete')) {
                    $settings['fields'] = $fields((string) (is_scalar($config['record'] ?? '') ? ($config['record'] ?? '') : ''), 'update', $config['id'] ?? 0, $settings['fields'], true);
                }

                break;

            // A cell is in its column's currency and is never converted: it
            // is only held against the words.
            case 'row_add':
            case 'row_set':
            case 'rows_get':
            case 'row_get':
                $cells = array();

                foreach (ws_change_currency_list($settings['cells'] ?? null) as $column => $value) {
                    $cells[] = array('column ' . $column => $value);
                }

                foreach (ws_change_currency_list($settings['where'] ?? null) as $condition) {
                    if (is_array($condition) && is_scalar($condition['column'] ?? null)) {
                        $cells[] = array('column ' . $condition['column'] => $condition['value'] ?? '');
                    }
                }

                foreach ($cells as $cell) {
                    $fields('table_row', 'create', 0, array('table_id' => $config['table_id'] ?? 0, 'cells' => $cell), false);
                }

                break;
        }

        $out['boxes'][$at][$part] = $settings;
    }

    return $out;
}

/**
 * A setting that is a list or an object, or the JSON text of one.
 *
 * @param mixed $value
 * @return array
 */
function ws_change_currency_list($value)
{
    $value = is_string($value) ? json_decode($value, true) : $value;

    return is_array($value) ? $value : array();
}

/**
 * The money fields a box reads of a record in the shop's own currency.
 *
 * @param mixed $record a kind of ws_flow_record_get_fields()
 * @return string[]
 */
function ws_change_currency_read_money($record)
{
    // An ERP document's amounts are in the currency it is written in.
    if (!is_string($record) || ($record === 'erp_invoice')) {
        return array();
    }

    return array_map('strval', array_keys(array_filter((array) (ws_flow_record_get_fields()[$record]['fields'] ?? array()), function ($field) {
        return $field[0] === 'money';
    })));
}

/**
 * Whether a condition's rule compares money in the shop's own currency.
 *
 * @param array $rule
 * @param array $known box id => kind, config
 * @return bool
 */
function ws_change_currency_rule_money($rule, $known)
{
    if (($rule['type'] ?? '') !== 'value') {
        return ws_flow_condition_money($rule);
    }

    if (!is_scalar($rule['ref'] ?? null) || (preg_match('/^\{\{node\.([A-Za-z0-9_-]+)\.([a-z_][a-z0-9_]*)\}\}$/', trim((string) $rule['ref']), $match) !== 1)) {
        return false;
    }

    $box = $known[$match[1]] ?? array('kind' => '', 'config' => array());

    return ($box['kind'] === 'record_get') && in_array($match[2], ws_change_currency_read_money($box['config']['record'] ?? ''), true);
}

/**
 * The arguments of propose_flow held against the person's words, with their
 * amounts converted. What was converted is written into the reason, a note
 * of the draft's card, and given for the model to say.
 *
 * @param array  $row     ws_ai_requests
 * @param array  $asker
 * @param string $request the person's line
 * @param array  $args
 * @return array error, args, told, doubts (notes of the draft's card)
 */
function ws_change_currency_flow_args($row, $asker, $request, $args)
{
    $out = array('error' => '', 'args' => $args, 'told' => '', 'doubts' => array());
    $part = is_array($args['boxes'] ?? null) ? 'boxes' : 'changes';

    if (!is_array($args[$part] ?? null) || !ws_change_currencies()) {
        return $out;
    }

    $flow = ((int) ($args['flow_id'] ?? 0) > 0) ? ws_flow_for($asker, (int) $args['flow_id'], 'edit') : null;
    $made = ws_change_currency_boxes($args[$part], $args['currency'] ?? '', $flow ? ws_flow_graph_of($flow) : array());
    $out['error'] = ws_change_currency_held($row, $request, $made['amounts']) ?: $made['error'];
    $out['args'][$part] = $made['boxes'];

    if ($made['named']) {
        $words = ws_change_currency_words($made['named']);
        $out['args']['reason'] = ws_change_currency_note($words, $args['reason'] ?? '');
        $out['told'] = ' The site converted ' . $words . ': say both amounts and the rate.';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency_doubt.php');
    $out['doubts'] = ws_change_currency_draft_doubts($row, $request, $made['amounts']);

    if ($out['doubts']) {
        $out['told'] .= ' The card tells the person: "' . implode(' ', $out['doubts']) . '" Say the same in your answer.';
    }

    return $out;
}

/**
 * A proposed change of the type flow with its amounts converted.
 *
 * @param mixed $change data (nodes), currency, reason
 * @return array error, change
 */
function ws_change_currency_flow_change($change)
{
    if (!is_array($change) || empty($change['currency']) || !is_array($change['data']['nodes'] ?? null)) {
        return array('error' => '', 'change' => $change);
    }

    $made = ws_change_currency_boxes($change['data']['nodes'], $change['currency']);
    $change['data']['nodes'] = $made['boxes'];

    if ($made['named']) {
        $change['reason'] = ws_change_currency_note(ws_change_currency_words($made['named']), $change['reason'] ?? '');
    }

    return array('error' => $made['error'], 'change' => $change);
}

/**
 * What was converted, as a note of a draft's card, before what is there.
 *
 * @param string $words  ws_change_currency_words()
 * @param mixed  $reason
 * @return string
 */
function ws_change_currency_note($words, $reason = '')
{
    return trim(lang('Converted') . ': ' . $words . '. ' . (is_scalar($reason) ? trim((string) $reason) : ''));
}

/**
 * The currency a model may give with propose_flow; nothing in a shop with
 * one currency.
 *
 * @return array
 */
function ws_change_currency_flow_params()
{
    return ws_change_currency_many() ? array(
        'currency' => array('type' => 'string', 'description' => 'The code of the currency the person named the amounts in, when it is not ' . pg_shop_currency_code() . ': give each figure as they wrote it, in the unit its setting takes, and the site converts it. Where boxes differ, a JSON object of box id => code.'),
    ) : array();
}

/**
 * What a scheduled draft's count in money may carry, for the drafting call.
 *
 * @param array $metrics ws_scheduled_draft_lists() metrics
 * @return string
 */
function ws_change_currency_metric_guide($metrics)
{
    return (in_array('money', array_column((array) $metrics, 'kind'), true) && ws_change_currency_many())
        ? ' Money is in ' . pg_shop_currency_code() . '; when the request names another currency, give the figure as written and add "currency":"CODE", never convert it yourself.'
        : '';
}

/**
 * A scheduled draft's condition on a count in money, converted when the
 * drafting call said it is in another currency.
 *
 * @param array $condition ws_scheduled_draft_condition(), value in minor units
 * @param mixed $sent      the currency
 * @param array $metrics   ws_scheduled_draft_lists() metrics
 * @return array error, condition, amounts, named
 */
function ws_change_currency_metric($condition, $sent, $metrics)
{
    $out = array('error' => '', 'condition' => $condition, 'amounts' => array(), 'named' => array());

    if (($condition['type'] !== 'metric') || (($metrics[$condition['metric']]['kind'] ?? '') !== 'money') || ((int) $condition['value'] === 0) || !ws_change_currencies()) {
        return $out;
    }

    $base = pg_shop_currency_code();
    $minor = (int) $condition['value'];
    $code = !ws_change_currency_many() ? '' : (string) (ws_change_currency_said(is_scalar($sent) ? $sent : '', array('value'))['value'] ?? '');
    $out['amounts'][] = array('minor' => abs($minor), 'own' => $base, 'said' => $code, 'converts' => true, 'field' => (string) $condition['metric'], 'whole' => true,
        'mend' => ' Call propose_scheduled_action again with the figure and its currency in the sentence exactly as the person wrote them; the site converts it. Where it is not clear which currency they mean, ask them and propose nothing yet.');

    if (($code === '') || ($code === $base)) {
        return $out;
    }

    $made = ws_change_currency_to_base($minor, $code);
    $out['error'] = $made['error'];

    if ($made['error'] === '') {
        $out['condition']['value'] = $made['minor'];
        $out['named'][] = array('code' => $code, 'rate' => (string) ws_change_currencies()[$code]['rate'], 'amounts' => array(array($minor, $made['minor'])));
    }

    return $out;
}
