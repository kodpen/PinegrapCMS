<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Data table's site access: who on the site may view, add, update and
 * delete its rows, the rows an update or a delete reaches, the check of the
 * rules that say which columns the site reads and writes, and the named
 * people removed with an account or a table.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: data_site.
//
// ws_wtables carries one level per action in site_view, site_add,
// site_update and site_delete (0 nobody, 1 named people, 2 every signed-in
// member, 3 everyone) and the rules as JSON in site_rules. The people chosen
// by name are ws_wtable_site_people rows (table_id, action 1-4, user_id).
// Every table starts closed: all four 0, rules NULL. Nothing reads or writes
// a table for a site visitor but through pg_data_site_may() and the columns
// its rules open.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

const PG_DATA_SITE_NOBODY = 0;
const PG_DATA_SITE_NAMED = 1;
const PG_DATA_SITE_MEMBERS = 2;
const PG_DATA_SITE_EVERYONE = 3;

// People chosen by name for one action of one table.
const PG_DATA_SITE_PEOPLE_MAX = 200;

// The row ceiling of a table (ws_wtable_limits()['rows']); a site limit on
// rows may lower it, never raise it.
const PG_DATA_SITE_ROWS_MAX = 5000;

/**
 * The four actions and the number each has in ws_wtable_site_people.action.
 *
 * @return array action => number
 */
function pg_data_site_actions()
{
    return array('view' => 1, 'add' => 2, 'update' => 3, 'delete' => 4);
}

/**
 * A level or an account id as a whole number: an int, or a string of digits
 * as the database gives it; -1 for anything else. "0.5", "1e0" or "8abc"
 * would be read as another number than the one a TINYINT or INT UNSIGNED
 * column stores, so they are no number here. Pure.
 *
 * @param mixed $value
 * @return int
 */
function pg_data_site_whole($value)
{
    if (is_int($value)) {
        return $value;
    }

    return (is_string($value) && ($value !== '') && ctype_digit($value)) ? (int) $value : -1;
}

/**
 * Whether the columns and the people's table are there: the files of a
 * release land before its upgrade runs.
 *
 * @return bool
 */
function pg_data_site_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has')
            && pg_schema_has('ws_wtables', 'site_view')
            && pg_schema_has('ws_wtable_site_people');
    }

    return $ready;
}

/**
 * The level a table gives an action, as it is applied. Everyone (3) is only
 * for view and add: on update and delete, or out of range, it reads as
 * nobody. Pure.
 *
 * @param array  $table  ws_wtables row
 * @param string $action view, add, update or delete
 * @return int 0 to 3
 */
function pg_data_site_level($table, $action)
{
    if (!is_array($table) || !is_string($action) || !isset(pg_data_site_actions()[$action])) {
        return PG_DATA_SITE_NOBODY;
    }

    $level = isset($table['site_' . $action]) ? pg_data_site_whole($table['site_' . $action]) : PG_DATA_SITE_NOBODY;

    if (($level < PG_DATA_SITE_NOBODY) || ($level > PG_DATA_SITE_EVERYONE)) {
        return PG_DATA_SITE_NOBODY;
    }

    if (($level === PG_DATA_SITE_EVERYONE) && !in_array($action, array('view', 'add'), true)) {
        return PG_DATA_SITE_NOBODY;
    }

    return $level;
}

/**
 * Whether a site visitor may take an action on a table. Pure: the caller
 * reads the table and the action's named people.
 *
 * @param array  $table   ws_wtables row
 * @param string $action  view, add, update or delete
 * @param int    $user_id the signed-in account, 0 when signed out
 * @param array  $people  user ids named for this action
 * @return bool
 */
function pg_data_site_may($table, $action, $user_id, $people)
{
    $user_id = pg_data_site_whole($user_id);

    switch (pg_data_site_level($table, $action)) {
        case PG_DATA_SITE_NAMED:
            return ($user_id > 0) && in_array($user_id, array_map('pg_data_site_whole', (array) $people), true);

        case PG_DATA_SITE_MEMBERS:
            return $user_id > 0;

        case PG_DATA_SITE_EVERYONE:
            return true;
    }

    return false;
}

/**
 * The rows an allowed action reaches: 'all', 'own' (only rows whose
 * created_by is the member's) or '' (none). Named people update and delete
 * every row; every signed-in member only the rows they added. Viewing and
 * adding are not tied to a row's owner. Pure.
 *
 * @param array  $table
 * @param string $action
 * @param int    $user_id
 * @param array  $people
 * @return string
 */
function pg_data_site_row_scope($table, $action, $user_id, $people)
{
    if (!pg_data_site_may($table, $action, $user_id, $people)) {
        return '';
    }

    if (in_array($action, array('update', 'delete'), true) && (pg_data_site_level($table, $action) === PG_DATA_SITE_MEMBERS)) {
        return 'own';
    }

    return 'all';
}

/**
 * Whether a row is inside a scope. A row's owner is ws_wtable_rows.created_by,
 * which a row keeps through the bin; a row a signed-out visitor added is
 * nobody's own. Pure.
 *
 * @param string $scope   pg_data_site_row_scope()
 * @param array  $row     ws_wtable_rows row
 * @param int    $user_id
 * @return bool
 */
function pg_data_site_row_reached($scope, $row, $user_id)
{
    if ($scope === 'all') {
        return true;
    }

    if ($scope !== 'own') {
        return false;
    }

    $user_id = pg_data_site_whole($user_id);
    $owner = (is_array($row) && isset($row['created_by'])) ? pg_data_site_whole($row['created_by']) : 0;

    return ($user_id > 0) && ($owner === $user_id);
}

/**
 * The actions whose level cannot be stored: missing, out of range, or
 * everyone on update or delete. Pure.
 *
 * @param array $levels action => level
 * @return string[] actions
 */
function pg_data_site_levels_check($levels)
{
    $problems = array();

    foreach (array_keys(pg_data_site_actions()) as $action) {
        $level = (is_array($levels) && isset($levels[$action])) ? pg_data_site_whole($levels[$action]) : -1;
        $top = in_array($action, array('view', 'add'), true) ? PG_DATA_SITE_EVERYONE : PG_DATA_SITE_MEMBERS;

        if (($level < PG_DATA_SITE_NOBODY) || ($level > $top)) {
            $problems[] = $action;
        }
    }

    return $problems;
}

/**
 * The actions whose named people cannot be stored: an unknown action, an id
 * that is not an account, or more than PG_DATA_SITE_PEOPLE_MAX people. Pure.
 *
 * @param array $people action => user ids
 * @return string[] actions
 */
function pg_data_site_people_check($people)
{
    $problems = array();

    foreach ((array) $people as $action => $ids) {
        $valid = isset(pg_data_site_actions()[$action]) && is_array($ids) && (count($ids) <= PG_DATA_SITE_PEOPLE_MAX);

        foreach ($valid ? $ids : array() as $id) {
            if (pg_data_site_whole($id) <= 0) {
                $valid = false;
            }
        }

        if (!$valid) {
            $problems[] = (string) $action;
        }
    }

    return $problems;
}

/**
 * The column kinds the site may read and the ones it may write. A person,
 * a row link, a record link, a lookup and a rollup stay closed: they are
 * worked out with a team reader's rights. A formula is only read.
 *
 * @param bool $write
 * @return string[]
 */
function pg_data_site_open_kinds($write = false)
{
    $kinds = array('text', 'number', 'money', 'date', 'status', 'checkbox', 'list');

    return $write ? $kinds : array_merge($kinds, array('formula'));
}

/**
 * The events a row written from the site may start; all start off.
 *
 * @return string[]
 */
function pg_data_site_events()
{
    return array('flows', 'webhooks', 'notifications');
}

/**
 * A table's stored rules as an array with every key, nothing set where the
 * text is empty or cannot be read. Column ids are ints. Pure.
 *
 * @param string|null $text ws_wtables.site_rules
 * @return array
 */
function pg_data_site_rules_read($text)
{
    $rules = array(
        'columns' => array(),
        'write' => array(),
        'fixed' => array(),
        'checks' => array(),
        'limits' => array(),
        'captcha' => false,
        'events' => array(),
    );

    $decoded = is_string($text) && ($text !== '') ? json_decode($text, true) : null;

    if (!is_array($decoded)) {
        return $rules;
    }

    foreach (array('columns', 'write') as $key) {
        if (isset($decoded[$key]) && is_array($decoded[$key])) {
            $rules[$key] = array_values(array_map('intval', array_filter($decoded[$key], 'is_numeric')));
        }
    }

    foreach (array('fixed', 'checks') as $key) {
        if (isset($decoded[$key]) && is_array($decoded[$key])) {
            foreach ($decoded[$key] as $id => $value) {
                $rules[$key][(int) $id] = $value;
            }
        }
    }

    if (isset($decoded['limits']) && is_array($decoded['limits'])) {
        $rules['limits'] = $decoded['limits'];
    }

    $rules['captcha'] = !empty($decoded['captcha']);

    if (isset($decoded['events']) && is_array($decoded['events'])) {
        $rules['events'] = array_values(array_intersect(pg_data_site_events(), $decoded['events']));
    }

    return $rules;
}

/**
 * What is wrong in a table's rules before they are stored: 'rules' for an
 * unknown key or rules that are not an array, a key alone where its value
 * has the wrong shape, '<key>:<column id>' for one column. Empty when the
 * rules may be stored. Pure.
 *
 * @param array $rules   decoded site_rules
 * @param array $columns column id => kind
 * @return string[]
 */
function pg_data_site_rules_check($rules, $columns)
{
    if (!is_array($rules)) {
        return array('rules');
    }

    $problems = array();
    $known = array('columns', 'write', 'fixed', 'checks', 'limits', 'captcha', 'events');

    if (array_diff(array_keys($rules), $known)) {
        $problems[] = 'rules';
    }

    $kind_of = function ($id) use ($columns) {
        return (is_numeric($id) && isset($columns[(int) $id])) ? (string) $columns[(int) $id] : '';
    };

    foreach (array('columns' => false, 'write' => true) as $key => $write) {
        if (!isset($rules[$key])) {
            continue;
        }

        if (!is_array($rules[$key])) {
            $problems[] = $key;
            continue;
        }

        foreach ($rules[$key] as $id) {
            if (!in_array($kind_of($id), pg_data_site_open_kinds($write), true)) {
                $problems[] = $key . ':' . $id;
            }
        }
    }

    $written = (isset($rules['write']) && is_array($rules['write'])) ? array_map('intval', array_filter($rules['write'], 'is_numeric')) : array();

    if (isset($rules['fixed'])) {
        if (!is_array($rules['fixed'])) {
            $problems[] = 'fixed';
        } else {
            foreach ($rules['fixed'] as $id => $value) {
                $kind = $kind_of($id);
                $valid = in_array($kind, pg_data_site_open_kinds(true), true)
                    && !in_array((int) $id, $written, true)
                    && (is_scalar($value) || ($value === null));

                if ($valid && ($value === 'now')) {
                    $valid = ($kind === 'date');
                } elseif ($valid && ($value === 'elapsed')) {
                    $valid = ($kind === 'number');
                }

                if (!$valid) {
                    $problems[] = 'fixed:' . $id;
                }
            }
        }
    }

    if (isset($rules['checks'])) {
        if (!is_array($rules['checks'])) {
            $problems[] = 'checks';
        } else {
            foreach ($rules['checks'] as $id => $checks) {
                if (!in_array((int) $id, $written, true) || !pg_data_site_checks_valid($checks)) {
                    $problems[] = 'checks:' . $id;
                }
            }
        }
    }

    if (isset($rules['limits']) && !pg_data_site_limits_valid($rules['limits'])) {
        $problems[] = 'limits';
    }

    if (isset($rules['captcha']) && !is_bool($rules['captcha'])) {
        $problems[] = 'captcha';
    }

    if (isset($rules['events']) && (!is_array($rules['events']) || array_diff($rules['events'], pg_data_site_events()))) {
        $problems[] = 'events';
    }

    return $problems;
}

/**
 * Whether one written column's checks are valid: only min, max, max_length,
 * pattern and one_of, each of its kind, min not above max, a pattern that
 * compiles. Pure.
 *
 * @param mixed $checks
 * @return bool
 */
function pg_data_site_checks_valid($checks)
{
    if (!is_array($checks) || array_diff(array_keys($checks), array('min', 'max', 'max_length', 'pattern', 'one_of'))) {
        return false;
    }

    foreach (array('min', 'max') as $key) {
        if (isset($checks[$key]) && (!is_numeric($checks[$key]) || is_string($checks[$key]))) {
            return false;
        }
    }

    if (isset($checks['min'], $checks['max']) && ($checks['min'] > $checks['max'])) {
        return false;
    }

    if (isset($checks['max_length']) && (!is_int($checks['max_length']) || ($checks['max_length'] < 0))) {
        return false;
    }

    if (isset($checks['pattern'])) {
        // The pattern is a body without delimiters, matched as UTF-8.
        if (!is_string($checks['pattern']) || ($checks['pattern'] === '')
            || (@preg_match('~' . str_replace('~', '\\~', $checks['pattern']) . '~u', '') === false)) {
            return false;
        }
    }

    if (isset($checks['one_of'])) {
        if (!is_array($checks['one_of']) || !$checks['one_of']) {
            return false;
        }

        foreach ($checks['one_of'] as $choice) {
            if (!is_scalar($choice)) {
                return false;
            }
        }
    }

    return true;
}

/**
 * Whether the limits are valid: only rows_per_member, adds_per_day and
 * rows, each a whole number from 0 (no limit), rows no higher than the
 * table's ceiling. Pure.
 *
 * @param mixed $limits
 * @return bool
 */
function pg_data_site_limits_valid($limits)
{
    if (!is_array($limits) || array_diff(array_keys($limits), array('rows_per_member', 'adds_per_day', 'rows'))) {
        return false;
    }

    foreach ($limits as $value) {
        if (!is_int($value) || ($value < 0)) {
            return false;
        }
    }

    return !isset($limits['rows']) || ($limits['rows'] <= PG_DATA_SITE_ROWS_MAX);
}

/**
 * A removed account is no longer named on any table.
 *
 * @param int $user_id
 */
function pg_data_site_forget_user($user_id)
{
    if (((int) $user_id > 0) && pg_data_site_ready()) {
        db("DELETE FROM ws_wtable_site_people WHERE user_id = '" . (int) $user_id . "'");
    }
}

/**
 * A table deleted for good loses its named people; one moved to the bin
 * keeps them.
 *
 * @param int $table_id
 */
function pg_data_site_forget_table($table_id)
{
    if (((int) $table_id > 0) && pg_data_site_ready()) {
        db("DELETE FROM ws_wtable_site_people WHERE table_id = '" . (int) $table_id . "'");
    }
}
