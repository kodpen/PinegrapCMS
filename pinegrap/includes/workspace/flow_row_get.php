<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the box of a flow that reads one row of a workflow table
 * (kind row_get): the row found by its number as the table lists it, by its
 * id or as the last row, the first two typed or given by one value of the
 * run (ws_step_row_way()), or the first row that meets conditions
 * (ws_step_row_match(), flow_rows_get.php), read
 * with the flow owner's rights as they stand when the box runs. It gives the
 * boxes after it the row's id, whether the row was found (1 or 0) and one
 * value per column of the table, as a row start box gives its cells
 * (ws_flow_row_cell_text()). A row that is not there is no failure: the box
 * is done, found is 0 and every cell is empty, so a later condition decides.
 * A table whose owner has left the team pauses the box until they are back,
 * as the boxes that write rows do (ws_step_row_wait()).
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
 * Checks a box that reads a row with somebody's rights, the owner as they
 * publish and again each time the box runs: a table they may read
 * (ws_wtable_flow_check() at view) whose owner is in the team (else the box
 * waits for them: paused), and a row named by its id or by one value alone,
 * or conditions that fit the table's columns (ws_step_where_refusal()). A
 * row id that names no row is checked as the box runs: it reads no row.
 *
 * @param array $viewer the flow's owner
 * @param array $config ws_step_config_normalize('row_get')
 * @return array ok, error, paused, action (type, table_id, table_name, by, row; match and where by match)
 */
function ws_step_row_get_check($viewer, $config)
{
    $refuse = function ($error, $paused = false) {
        return array('ok' => false, 'error' => $error, 'paused' => $paused, 'action' => null);
    };

    if (!function_exists('ws_wtable_flow_check') || !ws_wtables_ready()) {
        return $refuse(lang('The database has to be updated first.'));
    }

    $table = ws_wtable((int) ($config['table_id'] ?? 0));
    $gate = $table ? ws_wtable_flow_check($viewer, (int) $table['id'], 'view') : 'refused';

    // Not by its name: whoever asks may not reach the table.
    if ($gate === 'paused') {
        return $refuse(lang('The owner of this table has left the team: no row is read from it until they are back.'), true);
    }

    if ($gate !== '') {
        return $refuse(ws_flow_list_refusal($viewer, 'tables', (int) ($config['table_id'] ?? 0)) ?: lang('Choose a table you may read.'));
    }

    $by = (string) ($config['by'] ?? 'id');
    $row = (string) ($config['row'] ?? '');
    $refusal = ($by === 'match') ? ws_step_where_refusal(ws_wtable_columns((int) $table['id']), $config, true) : ws_step_row_refusal($by, $row);

    if ($refusal !== '') {
        return $refuse($refusal);
    }

    $action = array(
        'type'       => 'row_get',
        'table_id'   => (int) $table['id'],
        'table_name' => (string) $table['name'],
        'by'         => $by,
        'row'        => $row,
    );

    // Only a row found by conditions carries them, so a try lists no empty
    // conditions for another way.
    if ($by === 'match') {
        $action += array('match' => (string) ($config['match'] ?? 'all'), 'where' => (string) ($config['where'] ?? ''));
    }

    return array('ok' => true, 'error' => '', 'paused' => false, 'action' => $action);
}

/**
 * What a box that reads a row gives, from the row read: its id, found 1,
 * and each column's cell as {{node.*}} fills it in; for no row, no id,
 * found 0 and every cell empty. Pure but for the site's formats.
 *
 * @param array      $columns column id => column (ws_wtable_columns())
 * @param array|null $cells   column id => value of the row read, null for none
 * @param int        $row_id
 * @param int[]      $written the columns whose value is given as the table writes it too, where they have one
 * @param array      $targets column id => the column a lookup or rollup shows
 * @return array row_id, found, cell_<column id>, cell_<column id>_text
 */
function ws_step_row_get_data($columns, $cells, $row_id, $written = array(), $targets = array())
{
    $found = is_array($cells);
    $out = array('row_id' => $found ? (int) $row_id : 0, 'found' => $found ? 1 : 0);

    foreach ((array) $columns as $column) {
        $id = (int) ($column['id'] ?? 0);

        if ($id > 0) {
            $out['cell_' . $id] = $found ? ws_flow_row_cell_text($cells[(string) $id] ?? ($cells[$id] ?? null)) : '';

            if (in_array($id, array_map('intval', (array) $written), true)
                && (ws_flow_row_written_type($column['type'] ?? '') || ws_wtable_joined_type($column['type'] ?? ''))) {
                $out['cell_' . $id . '_text'] = $found ? ws_flow_row_cell_written($column, $cells[(string) $id] ?? ($cells[$id] ?? null), $targets[(string) $id] ?? null) : '';
            }
        }
    }

    return $out;
}

/**
 * ws_step_row_get_data() with every written value, so that a try offers
 * them all, while the box's result keeps it whole (WS_FLOW_RESULT_BYTES,
 * past which ws_flow_result_pack() drops the longest value); else with
 * those the flow reads alone. Pure but for the site's formats.
 *
 * @param array      $columns
 * @param array|null $cells
 * @param int        $row_id
 * @param int[]      $reads   ws_flow_row_written_reads()
 * @param array      $targets
 * @return array
 */
function ws_step_row_get_fit($columns, $cells, $row_id, $reads, $targets = array())
{
    $data = ws_step_row_get_data($columns, $cells, $row_id, array_column((array) $columns, 'id'), $targets);
    $json = (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

    // Room beside them for the box's own sentence.
    return (strlen($json) + 1024 <= WS_FLOW_RESULT_BYTES) ? $data : ws_step_row_get_data($columns, $cells, $row_id, $reads, $targets);
}

/**
 * Reads the row a box names, with the flow owner's rights checked
 * (ws_step_row_get_check()), its formulas worked out as a read does
 * (ws_wtable_row_out()). The row is found by the box's way
 * (ws_step_row_find(), or ws_step_row_match() for conditions), the row
 * text or the conditions filled in already: one that names no row of the
 * table, or no number at all, reads nothing, and the box is done with
 * found 0. A table gone meanwhile fails the box.
 *
 * @param array $owner  the flow's owner, checked
 * @param array $action ws_step_row_get_check(), filled
 * @param int[] $reads  the columns whose written value the flow reads (ws_flow_row_written_reads())
 * @return array ok, text, row_id, data
 */
function ws_step_row_get_do($owner, $action, $reads = array())
{
    $table = ws_wtable((int) $action['table_id']);
    $name = $table ? (string) $table['name'] : (string) $action['table_name'];

    if (!$table) {
        return array('ok' => false, 'text' => lang(array('string' => 'The table “{var:1}” is gone.', 'vars' => $name)), 'row_id' => 0, 'data' => array());
    }

    $by = (string) ($action['by'] ?? 'id');
    $columns = ws_wtable_columns((int) $table['id']);

    if ($by === 'match') {
        $read = ws_step_row_match((int) $table['id'], $columns, $action);
    } else {
        $stored = ws_step_row_find((int) $table['id'], $by, (string) $action['row']);
        $read = $stored ? ws_wtable_row_out($stored, $columns) : null;
    }

    // Its joined columns, with the owner's rights.
    $read = $read ? (ws_wtable_joined_fill($owner, $columns, array($read))[0] ?? $read) : null;
    $cells = $read ? (array) ws_wtable_row_present($read)['cells'] : null;
    $data = ws_step_row_get_fit($columns, $cells, $read ? (int) $read['id'] : 0, $reads, $read ? ws_wtable_joined_targets($owner, $columns) : array());

    return array(
        'ok'     => true,
        'text'   => ($cells !== null)
            ? (((int) $read['number'] > 0)
                ? lang(array('string' => 'Read the row #{var:1} of the table “{var:2}”.', 'vars' => array((int) $read['number'], $name)))
                : lang(array('string' => 'Read the row {var:1} of the table “{var:2}”.', 'vars' => array((int) $read['position'], $name))))
            : ws_step_row_missing_text($by, (string) $action['row'], $name) . ' ' . lang('Nothing was read.'),
        'row_id' => (int) $data['row_id'],
        'data'   => $data,
    );
}

/**
 * What a box that reads a row does, in words: the row it names when typed,
 * the last row, the first that meets its conditions; a row given by a
 * value is known only as the box runs. Pure but for lang().
 *
 * @param array $action ws_step_row_get_check()
 * @return string
 */
function ws_step_row_get_text($action)
{
    $table = (string) ($action['table_name'] ?? '');
    $by = (string) ($action['by'] ?? 'id');
    $number = ws_step_row_id((string) ($action['row'] ?? ''));

    if ($by === 'last') {
        return lang(array('string' => 'Reads the last row of the table “{var:1}”.', 'vars' => $table));
    }

    if ($by === 'match') {
        return lang(array('string' => 'Reads the first row of the table “{var:1}” that meets its conditions.', 'vars' => $table));
    }

    if (($number > 0) && ($by === 'position')) {
        return lang(array('string' => 'Reads the row {var:1} of the table “{var:2}”.', 'vars' => array($number, $table)));
    }

    if (($by === 'key') && (trim((string) ($action['row'] ?? '')) !== '') && (strpos((string) $action['row'], '{{') === false)) {
        return lang(array('string' => 'Reads the row with the key “{var:1}” of the table “{var:2}”.', 'vars' => array(mb_substr(trim((string) $action['row']), 0, 60), $table)));
    }

    if (($number > 0) && ($by === 'number')) {
        return lang(array('string' => 'Reads the row #{var:1} of the table “{var:2}”.', 'vars' => array($number, $table)));
    }

    if ($number > 0) {
        return lang(array('string' => 'Reads the row with the id {var:1} of the table “{var:2}”.', 'vars' => array($number, $table)));
    }

    return lang(array('string' => 'Reads a row of the table “{var:1}”.', 'vars' => $table));
}
