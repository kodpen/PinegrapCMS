<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - which records a bulk change reaches and whether it may empty a
 * field (bulk.php). A search answers a page of records: its ids are never
 * told as everything that matches, so a bulk change over exactly such a page
 * is refused with the scope that reaches the rest, unless the assistant says
 * the person meant these alone. An empty new value is a value like any other,
 * held against the rules a single record's change meets.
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
 * Why the scope of a bulk change cannot be read, or ''. A change that names
 * some records and leaves its scope out, or gives it as all, would reach
 * every record of the kind; so would a scope there is not. Pure but for
 * lang().
 *
 * @param array $bulk ws_bulk_input()'s
 * @return string
 */
function ws_bulk_scope_refusal($bulk)
{
    $scope = is_scalar($bulk['scope'] ?? '') ? trim((string) ($bulk['scope'] ?? '')) : '?';

    if (in_array($scope, array('group', 'search', 'ids'), true)) {
        return '';
    }

    // A value for each record names the records itself.
    if (((string) ($bulk['action'] ?? '') !== 'delete') && ((string) ($bulk['operation'] ?? '') === 'values')) {
        return '';
    }

    if (($scope !== '') && ($scope !== 'all')) {
        return lang(array('string' => 'scope is one of {var:1}.', 'vars' => 'all, group, search, ids'));
    }

    foreach (array('ids', 'search', 'group_id', 'filter', 'values', 'rows') as $name) {
        $given = $bulk[$name] ?? null;
        $given = is_scalar($given) ? trim((string) $given) : $given;

        if (!in_array($given, array(null, '', '0', '[]', '{}', array()), true)) {
            return lang(array('string' => '{var:1} names some records, but without its scope the change would reach every one: send scope ids with ids, search with search or group with group_id; scope all goes with none of them.', 'vars' => $name));
        }
    }

    return '';
}

/**
 * Keeps, with the request, the page of records a search answered when there
 * may be more of them. Pure.
 *
 * @param array $state  the conversation, by reference
 * @param array $args   search_records' arguments
 * @param mixed $result what the model is told
 */
function ws_bulk_page_seen(&$state, $args, $result)
{
    $results = is_array($result) ? (array) ($result['results'] ?? array()) : array();
    $all = (strtolower(trim(is_scalar($args['type'] ?? null) ? (string) $args['type'] : 'all')) === 'all');
    $ids = array();

    foreach ($results as $item) {
        if (preg_match('/^<#([a-z_]+):([0-9]+)>$/', (string) ($item['tag'] ?? ''), $tag)) {
            $ids[$tag[1]][] = (int) $tag[2];
        }
    }

    // A filter's words and the order asked for are no word of the record.
    $filtered = !isset($result['matched']);

    foreach ($ids as $type => $page) {
        // A search of every kind lists two of each.
        if (!isset($result['shown']) && (count($page) < ($all ? 2 : ($filtered ? WS_SEARCH_AI_RECORDS_MAX : 10)))) {
            continue;
        }

        sort($page);
        $state['bulk_pages'][] = array(
            'type'  => $type,
            'ids'   => $page,
            'query' => $filtered ? null : trim((string) $result['matched']),
            'total' => (!$all && isset($result['shown'], $result['count'])) ? (int) $result['count'] : 0,
        );
        $state['bulk_pages'] = array_slice($state['bulk_pages'], -20);
    }
}

/**
 * The cut page whose records a bulk change names, exactly. Pure.
 *
 * @param array $state
 * @param array $bulk as the assistant sent it
 * @return array|null type, ids, query (null for a filter), total (0 unknown)
 */
function ws_bulk_page_named($state, $bulk)
{
    // A job for many orders or accounts takes its ids without a scope.
    if (((string) ($bulk['scope'] ?? '') !== 'ids') && !(ws_bulk_pressed_is($bulk) && ((string) ($bulk['scope'] ?? '') !== 'all'))) {
        return null;
    }

    $ids = is_array($bulk['ids'] ?? null) ? $bulk['ids'] : preg_split('/[\s,;]+/', (string) ($bulk['ids'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    sort($ids);
    $type = ((string) ($bulk['type'] ?? '') === 'stock') ? 'product' : (string) ($bulk['type'] ?? '');

    foreach (array_reverse((array) ($state['bulk_pages'] ?? array())) as $page) {
        if (($page['type'] === $type) && ($page['ids'] === $ids)) {
            return $page;
        }
    }

    return null;
}

/**
 * How many records the search of a cut page finds and the scope that reaches
 * them, counted as the bulk change itself matches them.
 *
 * @param array $asker
 * @param array $bulk
 * @param array $page ws_bulk_page_named()
 * @return array scope (search | all | filter | '' where none holds it), total
 *               (0 where it is not known)
 */
function ws_bulk_page_reach($asker, $bulk, $page)
{
    if (ws_bulk_work_is($bulk)) {
        // An order's filter holds its status, days and payment, no word.
        $filter = ((string) $bulk['type'] === 'task') || (((string) $bulk['type'] === 'order') && ((string) $page['query'] === ''));

        return array('scope' => $filter ? 'filter' : '', 'total' => $page['total']);
    }

    $query = $page['query'];

    if (($query === null) || (mb_strlen($query) === 1)) {
        return array('scope' => '', 'total' => $page['total']);
    }

    $scope = ($query === '') ? 'all' : 'search';
    $match = ws_bulk_match(array('type' => (string) $bulk['type'], 'action' => (string) ($bulk['action'] ?? 'update'), 'scope' => $scope, 'search' => $query, 'only_empty' => ''), $asker);

    // The search looks in more than the scope does (a phone number).
    if (($match['total'] <= WS_BULK_MAX) && array_diff($page['ids'], $match['ids'])) {
        return array('scope' => '', 'total' => $page['total']);
    }

    return array('scope' => $scope, 'total' => $match['total']);
}

/**
 * Why a bulk change over a cut page is not proposed, or ''. Pure.
 *
 * @param int    $listed how many it names
 * @param array  $reach  ws_bulk_page_reach()
 * @param string $query
 * @return string for the model
 */
function ws_bulk_page_refusal($listed, $reach, $query)
{
    $total = (int) $reach['total'];

    if (($total > 0) && ($total <= $listed)) {
        return '';
    }

    $ways = array(
        'search' => 'scope search with search "' . $query . '" reaches them all',
        'all'    => 'scope all reaches every one, when every one was asked for',
        'filter' => 'filter in place of ids reaches them all',
        ''       => 'no scope holds that condition',
    );

    return 'These ' . (int) $listed . ' ids are one page of a search that was cut: '
        . (($total > 0) ? $total . ' records match' : 'more may match') . ', and ' . $ways[$reach['scope']] . '. '
        . 'When no scope holds what the person asked for (a country, a date), your answer says first, before what is proposed, that not all of them can be reached. '
        . 'Only then, or when the person meant exactly these ' . (int) $listed . ', call again with only_these true.';
}

/**
 * The cut page behind an assistant's bulk change: why it is not proposed, or
 * how many match beside the ones it names.
 *
 * @param array $asker
 * @param array $state
 * @param array $bulk
 * @param mixed $only_these the assistant says the person meant these alone
 * @return array error, of (0 where nothing is to be said)
 */
function ws_bulk_page_check($asker, $state, $bulk, $only_these)
{
    $page = ws_bulk_page_named($state, $bulk);

    // A kind the person may not change is refused by the change's own check.
    if (!$page || !ws_change_allowed($asker, (string) $bulk['type'], 0)) {
        return array('error' => '', 'of' => 0);
    }

    $reach = ws_bulk_page_reach($asker, $bulk, $page);
    $refusal = ws_bulk_page_refusal(count($page['ids']), $reach, (string) $page['query']);

    if (($refusal !== '') && !in_array($only_these, array(true, 1, '1', 'true'), true)) {
        return array('error' => $refusal, 'of' => 0);
    }

    return array('error' => '', 'of' => ($refusal !== '') ? (int) $reach['total'] : 0);
}

/**
 * Where scope search looks, by kind, in the names the fields are sent by.
 *
 * @param string[] $kinds
 * @return string
 */
function ws_bulk_search_told($kinds)
{
    $types = ws_change_types();
    $out = array();

    foreach (array_diff($kinds, array('task', 'plan_item', 'mail_state', 'order')) as $kind) {
        $names = array();

        foreach ((array) ($types[$kind]['names'] ?? array()) as $column) {
            foreach ((array) $types[$kind]['fields'] as $name => $field) {
                if ($field[3] === $column) {
                    $column = ws_change_field_called($kind, $name);
                    break;
                }
            }

            $names[] = $column;
        }

        $out[implode(', ', $names)][] = $kind;
    }

    foreach ($out as $names => $of) {
        $out[$names] = implode(', ', $of) . ': ' . $names;
    }

    return implode('; ', $out);
}

/**
 * Why a bulk change may not empty its field, or '': the first records it
 * would empty all refuse to lose it (the kind's own rule, not one record's).
 *
 * @param array $asker
 * @param array $spec checked by ws_bulk_input()
 * @param int[] $ids  the records it reaches
 * @return string
 */
function ws_bulk_empty_refusal($asker, $spec, $ids)
{
    $empties = array_filter(($spec['operation'] === 'values') ? $spec['values'] : array($spec['value']), 'ws_change_value_empty');

    if (!in_array($spec['operation'], array('set', 'values'), true) || !$empties) {
        return '';
    }

    $type = ws_change_types()[$spec['type']];
    $field = $type['fields'][$spec['field']];

    $refusal = '';
    // Which contact has another name or address is asked of each.
    $most = ($spec['type'] === 'contact') ? WS_BULK_MAX : WS_BULK_ROWS;

    foreach (($spec['operation'] === 'values') ? array_intersect($ids, array_keys($empties)) : $ids as $id) {
        $record = ws_change_record($spec['type'], $id);

        if (($record === null) || ws_change_value_empty(ws_change_current_value($field, $record)) || !ws_change_allowed($asker, $spec['type'], (int) $id)) {
            continue;
        }

        $values = array($spec['field'] => ($spec['operation'] === 'values') ? $spec['values'][$id] : $spec['value']);
        $refusal = ws_change_check($asker, $spec['type'], 'update', $record, $values);

        // One that may lose it: the others are told apart as it is applied.
        if (($refusal === '') || (--$most <= 0)) {
            break;
        }
    }

    return $refusal;
}

/**
 * How many filled fields a bulk change empties among the records it reaches,
 * for the question before it is applied: it has no Undo.
 *
 * @param array $spec checked by ws_bulk_input()
 * @param int[] $ids  the records it reaches
 * @return int
 */
function ws_bulk_empties($spec, $ids)
{
    $type = ws_change_types()[$spec['type']];
    $field = $type['fields'][$spec['field']] ?? null;

    if (!$field || ($field[0] === 'enum') || !in_array($spec['operation'], array('set', 'values'), true)) {
        return 0;
    }

    if ($spec['operation'] === 'values') {
        $ids = array_intersect($ids, array_keys(array_filter($spec['values'], 'ws_change_value_empty')));
    } elseif (!ws_change_value_empty($spec['value'])) {
        return 0;
    }

    if (!$ids) {
        return 0;
    }

    // A column of the record's own table is counted in one query; the zero
    // date is an empty one. A file's words, a barcode are read by record.
    if (waf_table_has_column($type['table'], $field[3])) {
        return (int) db_value("SELECT COUNT(*) FROM " . $type['table'] . " WHERE " . ($type['key'] ?? 'id') . " IN (" . implode(',', array_map('intval', $ids)) . ")
            AND CAST(" . $field[3] . " AS CHAR) NOT IN ('', '0000-00-00')");
    }

    return count(array_filter($ids, function ($id) use ($spec, $field) {
        $record = ws_change_record($spec['type'], $id);

        return ($record !== null) && !ws_change_value_empty(ws_change_current_value($field, $record));
    }));
}

/**
 * What the line of an applied bulk change adds: that nothing was changed, or
 * how many could not be; '' when all went well. Pure but for lang().
 *
 * @param array $progress done, failed
 * @param bool  $create
 * @return string
 */
function ws_bulk_outcome($progress, $create = false)
{
    $failed = (int) ($progress['failed'] ?? 0);

    if ($failed > 0) {
        return $create
            ? lang(array('string' => '{var:1} could not be made', 'vars' => $failed))
            : lang(array('string' => '{var:1} could not be changed', 'vars' => $failed));
    }

    if ((int) ($progress['done'] ?? 0) > 0) {
        return '';
    }

    return $create ? lang('nothing was made') : lang('nothing was changed');
}

/**
 * A field's value as a bulk change keeps it to tell whether somebody changed
 * it since. Pure.
 *
 * @param mixed $value ws_change_current_value()
 * @return string
 */
function ws_bulk_was_mark($value)
{
    return md5((string) json_encode($value, JSON_PARTIAL_OUTPUT_ON_ERROR));
}

/**
 * What each record held when a value was proposed for it.
 *
 * @param array $spec checked by ws_bulk_input(), of the operation values
 * @param int[] $ids  the records it reaches
 * @return array record id => ws_bulk_was_mark()
 */
function ws_bulk_was($spec, $ids)
{
    $field = ws_change_field(ws_change_types()[$spec['type']], $spec['field']);
    $was = array();

    foreach ($ids as $id) {
        $record = ws_change_record($spec['type'], (int) $id);

        if ($record !== null) {
            $was[(int) $id] = ws_bulk_was_mark(ws_change_current_value($field, $record));
        }
    }

    return $was;
}

/**
 * How many of the records a card named are not reached any more as it is
 * applied: deleted, in a Recycle Bin, or not empty any more. A card for every
 * record, a group or a search names none and takes what it reaches. Pure.
 *
 * @param array $spec
 * @param int   $matched as the card said
 * @param int   $found   as it is applied
 * @return int
 */
function ws_bulk_gone($spec, $matched, $found)
{
    return in_array((string) ($spec['scope'] ?? ''), array('ids', 'values'), true) ? max(0, $matched - $found) : 0;
}

/**
 * Those said beside the counts of the card, '' for none. Pure but for lang().
 *
 * @param array $state gone
 * @return string
 */
function ws_bulk_gone_text($state)
{
    $gone = (int) ($state['gone'] ?? 0);

    return ($gone > 0) ? lang(array('string' => '{var:1} of the records on the card could no longer be reached when it was applied: deleted, in the Recycle Bin or filled in since.', 'vars' => $gone)) : '';
}
