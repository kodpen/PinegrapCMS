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

/* ---------------------------------------------------------------------------
   data_rows.php: the token, the limits, the rows a site page reads
   --------------------------------------------------------------------------- */

// How long a token from start is good for, in seconds.
const PG_DATA_ROWS_TOKEN_TTL = 7200;

// The cookie that binds a token to the browser of a visitor not signed in.
const PG_DATA_ROWS_COOKIE = 'pg_data';

// Rows one list or mine answer holds.
const PG_DATA_ROWS_PAGE = 100;

// The largest request body data_rows.php reads, in bytes.
const PG_DATA_ROWS_BODY_MAX = 65536;

/**
 * The limits by address: kind => array(requests, window in seconds). start
 * hands out tokens, read is list and mine, write is add, update and delete.
 *
 * @return array
 */
function pg_data_rows_limits()
{
    return array(
        'start' => array(30, 300),
        'read' => array(120, 300),
        'write' => array(20, 600),
    );
}

/**
 * The kind of limit an operation counts on, '' for no operation. Pure.
 *
 * @param string $do
 * @return string
 */
function pg_data_rows_kind($do)
{
    $kinds = array('start' => 'start', 'list' => 'read', 'mine' => 'read');

    return (is_string($do) && isset($kinds[$do])) ? $kinds[$do] : '';
}

/**
 * Whether a visitor cookie value is one start could have set: 64 lowercase
 * hex. Pure.
 *
 * @param mixed $value
 * @return bool
 */
function pg_data_rows_cookie_valid($value)
{
    return is_string($value) && (strlen($value) === 64) && ctype_xdigit($value) && (strtolower($value) === $value);
}

/**
 * What a token is bound to: the session of a signed-in member, or the
 * visitor cookie of someone not signed in; '' when there is none, and no
 * token is then made or accepted. Both are read on the server, never from
 * the request's body. Pure.
 *
 * @param int    $user_id    the signed-in account, 0 when signed out
 * @param string $session_id session_id()
 * @param mixed  $cookie     the visitor cookie as sent
 * @return string
 */
function pg_data_rows_binding_for($user_id, $session_id, $cookie)
{
    if (pg_data_site_whole($user_id) > 0) {
        return (is_string($session_id) && ($session_id !== '')) ? 'member:' . $session_id : '';
    }

    return pg_data_rows_cookie_valid($cookie) ? 'visitor:' . $cookie : '';
}

/**
 * A token's signature: an HMAC of the payload and the binding under the
 * site's key, so a token of another site, session or browser never fits.
 * Pure.
 *
 * @param string $payload table.user.issued
 * @param string $binding pg_data_rows_binding_for()
 * @param string $key     ENCRYPTION_KEY
 * @return string 64 hex
 */
function pg_data_rows_token_signature($payload, $binding, $key)
{
    return hash_hmac('sha256', 'data:' . $payload . ':' . $binding, $key);
}

/**
 * A token for one table, one account (0 signed out) and one binding:
 * table.user.issued.signature; '' without a binding or a key. Pure.
 *
 * @param int    $table_id
 * @param int    $user_id
 * @param int    $issued  unix time
 * @param string $binding
 * @param string $key
 * @return string
 */
function pg_data_rows_token_make($table_id, $user_id, $issued, $binding, $key)
{
    $table_id = pg_data_site_whole($table_id);
    $user_id = pg_data_site_whole($user_id);
    $issued = pg_data_site_whole($issued);

    if (($table_id <= 0) || ($user_id < 0) || ($issued <= 0) || !is_string($binding) || ($binding === '') || !is_string($key) || ($key === '')) {
        return '';
    }

    $payload = $table_id . '.' . $user_id . '.' . $issued;

    return $payload . '.' . pg_data_rows_token_signature($payload, $binding, $key);
}

/**
 * Whether a token holds for this table, account and binding now: its shape,
 * its table and account, its signature compared timing-safe, then its two
 * hours. Gives the time it was issued, 0 when it does not hold. Pure.
 *
 * @param mixed  $token
 * @param int    $table_id
 * @param int    $user_id
 * @param string $binding
 * @param string $key
 * @param int    $now
 * @return int
 */
function pg_data_rows_token_issued($token, $table_id, $user_id, $binding, $key, $now)
{
    if (!is_string($token) || !preg_match('/^([1-9][0-9]{0,9})\.(0|[1-9][0-9]{0,9})\.([1-9][0-9]{0,10})\.([0-9a-f]{64})$/D', $token, $parts)) {
        return 0;
    }

    if (((int) $parts[1] !== pg_data_site_whole($table_id)) || ((int) $parts[2] !== pg_data_site_whole($user_id))) {
        return 0;
    }

    if (!is_string($binding) || ($binding === '') || !is_string($key) || ($key === '')) {
        return 0;
    }

    $payload = $parts[1] . '.' . $parts[2] . '.' . $parts[3];

    if (!hash_equals(pg_data_rows_token_signature($payload, $binding, $key), $parts[4])) {
        return 0;
    }

    $issued = (int) $parts[3];

    return (($issued <= (int) $now) && ((int) $now - $issued < PG_DATA_ROWS_TOKEN_TTL)) ? $issued : 0;
}

/**
 * Why a visitor may take none of some actions on a table: 'sign_in' when
 * they are signed out and one of the actions is open to members or named
 * people, else 'closed'; '' when one of them is allowed. Pure.
 *
 * @param array    $table   ws_wtables row
 * @param string[] $actions
 * @param int      $user_id
 * @param array    $people  action => user ids
 * @return string
 */
function pg_data_rows_refusal($table, $actions, $user_id, $people)
{
    $sign_in = false;

    foreach ((array) $actions as $action) {
        if (pg_data_site_may($table, $action, $user_id, isset($people[$action]) ? $people[$action] : array())) {
            return '';
        }

        $level = pg_data_site_level($table, $action);
        $sign_in = $sign_in || in_array($level, array(PG_DATA_SITE_NAMED, PG_DATA_SITE_MEMBERS), true);
    }

    return ($sign_in && (pg_data_site_whole($user_id) <= 0)) ? 'sign_in' : 'closed';
}

/**
 * The columns the site reads, in the table's order: those the rules name
 * that the table still has and whose kind the site may read. Pure.
 *
 * @param array $columns column id => column (ws_wtable_columns())
 * @param array $rules   pg_data_site_rules_read()
 * @return array column id => column
 */
function pg_data_rows_open_columns($columns, $rules)
{
    $named = isset($rules['columns']) ? array_map('intval', (array) $rules['columns']) : array();
    $open = array();

    foreach ((array) $columns as $id => $column) {
        if (in_array((int) $id, $named, true) && in_array((string) ($column['type'] ?? ''), pg_data_site_open_kinds(), true)) {
            $open[(string) (int) $id] = $column;
        }
    }

    return $open;
}

/**
 * The open columns as a page's script is told them: id, name and type.
 * Pure.
 *
 * @param array $open pg_data_rows_open_columns()
 * @return array[]
 */
function pg_data_rows_columns_out($open)
{
    $out = array();

    foreach ((array) $open as $id => $column) {
        $out[] = array('id' => (int) $id, 'name' => (string) ($column['name'] ?? ''), 'type' => (string) ($column['type'] ?? ''));
    }

    return $out;
}

/**
 * The query a list or mine asks for, checked against the open columns
 * only: its conditions (where, at most WS_WTABLE_WHERE_MAX), join, sort
 * column, direction and the offset of the page (from). A condition or a
 * sort on a column that is not open is refused naming it, whether the
 * table has it or not. Pure but for lang().
 *
 * @param array $request the decoded body
 * @param array $open    pg_data_rows_open_columns()
 * @return array query (ws_wtable_query()) and from, or error, message and column (0 for none)
 */
function pg_data_rows_query($request, $open)
{
    $invalid = function ($message, $column = 0) {
        return array('error' => 'invalid', 'message' => $message, 'column' => (int) $column);
    };

    $request = is_array($request) ? $request : array();

    foreach (array('join', 'dir') as $key) {
        if (isset($request[$key]) && !is_string($request[$key])) {
            return $invalid(lang('Invalid request.'));
        }
    }

    $sort = isset($request['sort']) ? pg_data_site_whole($request['sort']) : 0;
    $from = isset($request['from']) ? pg_data_site_whole($request['from']) : 0;

    if (($sort < 0) || ($from < 0) || ($from > PG_DATA_SITE_ROWS_MAX)) {
        return $invalid(lang('Invalid request.'));
    }

    $query = ws_wtable_query(isset($request['where']) ? $request['where'] : array(),
        isset($request['join']) ? $request['join'] : 'all', $sort, isset($request['dir']) ? $request['dir'] : 'asc');

    foreach (is_array($query['where']) ? $query['where'] : array() as $condition) {
        if (((int) $condition['column'] > 0) && !isset($open[(string) (int) $condition['column']])) {
            return $invalid(lang('A column that is not shown here cannot be compared.'), $condition['column']);
        }
    }

    if (($sort > 0) && !isset($open[(string) $sort])) {
        return $invalid(lang('A column that is not shown here cannot be sorted by.'), $sort);
    }

    $refusal = ws_wtable_query_refusal($open, $query);

    return ($refusal !== '') ? $invalid($refusal) : array('query' => $query, 'from' => $from);
}

/**
 * One page of rows as the site gets them: the rows a query keeps, from its
 * offset, PG_DATA_ROWS_PAGE at most, each holding only the open columns'
 * cells; with ids, each row's id and revision too (mine). next is the
 * offset of the next page, null on the last. Pure.
 *
 * @param array[] $rows    ws_wtable_rows(), every column worked out
 * @param array   $open    pg_data_rows_open_columns()
 * @param array   $asked   pg_data_rows_query()
 * @param bool    $ids
 * @return array rows, next
 */
function pg_data_rows_page($rows, $open, $asked, $ids = false)
{
    $kept = ws_wtable_query_rows($open, (array) $rows, $asked['query']);
    $page = ws_wtable_query_page($kept, (int) $asked['from'], PG_DATA_ROWS_PAGE);
    $out = array();

    foreach ($page['rows'] as $row) {
        $cells = array();

        foreach (array_keys($open) as $id) {
            $cells[(string) $id] = array_key_exists($id, (array) $row['cells']) ? $row['cells'][$id] : null;
        }

        $out[] = $ids ? array('id' => (int) $row['id'], 'revision' => (int) $row['revision'], 'cells' => (object) $cells) : (object) $cells;
    }

    return array('rows' => $out, 'next' => $page['next']);
}

/**
 * The rows a member added: created_by is their account. A signed-out
 * visitor owns none. Pure.
 *
 * @param array[] $rows
 * @param int     $user_id
 * @return array[]
 */
function pg_data_rows_own($rows, $user_id)
{
    $user_id = pg_data_site_whole($user_id);
    $own = array();

    foreach ((array) $rows as $row) {
        if (($user_id > 0) && (pg_data_site_whole(isset($row['created_by']) ? $row['created_by'] : 0) === $user_id)) {
            $own[] = $row;
        }
    }

    return $own;
}

/**
 * The account signed in on this request, 0 when none.
 *
 * @return int
 */
function pg_data_rows_user_id()
{
    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN || !defined('USER_ID')) {
        return 0;
    }

    return max(0, (int) USER_ID);
}

/**
 * The visitor cookie this request carries; with $create, one is set when
 * there is none: a random value, a session cookie on the site's path,
 * HttpOnly, Lax, Secure on https. A necessary cookie, listed in the cookie
 * notice (pg_consent_catalogue()).
 *
 * @param bool $create
 * @return string '' without one
 */
function pg_data_rows_cookie($create)
{
    $value = isset($_COOKIE[PG_DATA_ROWS_COOKIE]) ? $_COOKIE[PG_DATA_ROWS_COOKIE] : '';

    if (pg_data_rows_cookie_valid($value)) {
        return $value;
    }

    if (!$create || headers_sent()) {
        return '';
    }

    $value = bin2hex(random_bytes(32));
    $secure = function_exists('pg_request_is_https') && pg_request_is_https();

    if (PHP_VERSION_ID >= 70300) {
        setcookie(PG_DATA_ROWS_COOKIE, $value, array('expires' => 0, 'path' => PATH, 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax'));
    } else {
        setcookie(PG_DATA_ROWS_COOKIE, $value, 0, PATH . '; samesite=Lax', '', $secure, true);
    }

    $_COOKIE[PG_DATA_ROWS_COOKIE] = $value;

    return $value;
}

/**
 * The binding of this request (pg_data_rows_binding_for()).
 *
 * @param int  $user_id
 * @param bool $create  set the visitor cookie when there is none (start)
 * @return string
 */
function pg_data_rows_binding($user_id, $create)
{
    if ($user_id > 0) {
        return pg_data_rows_binding_for($user_id, (string) session_id(), '');
    }

    return pg_data_rows_binding_for(0, '', pg_data_rows_cookie($create));
}

/**
 * Counts one request on its address and answers how many seconds to wait
 * when it is over the limit, 0 when it is not. An address the firewall does
 * not count is shared by everyone behind it and is not limited here. A
 * refusal is logged and counts as one offence a minute toward a ban.
 *
 * @param string $kind start, read or write
 * @return int
 */
function pg_data_rows_throttled($kind)
{
    $limits = pg_data_rows_limits();

    if (!isset($limits[$kind]) || !function_exists('waf_rate_exceeded') || !function_exists('waf_client_ip') || !function_exists('waf_ip_subject') || !function_exists('waf_ip_is_counted')) {
        return 0;
    }

    $ip = (string) waf_client_ip();

    if (($ip === '') || !waf_ip_is_counted($ip)) {
        return 0;
    }

    list($limit, $window) = $limits[$kind];

    if (!waf_rate_exceeded(waf_ip_subject($ip), 'data_rows_' . $kind, $limit, $window)) {
        return 0;
    }

    $blocking = (!function_exists('waf_mode') || (waf_mode() === 'block'));

    if (function_exists('waf_log_event')) {
        waf_log_event($blocking ? 'block' : 'would-block', 'rate-data-rows-' . $kind, 'rate', 5, 'data_rows.php', $limit . '/' . (int) round($window / 60) . 'min');
    }

    if (function_exists('waf_text_log')) {
        waf_text_log('DENY', $ip, array('status' => 429, 'rule' => 'rate-data-rows-' . $kind));
    }

    if (function_exists('waf_register_offence')) {
        waf_register_offence($ip, 5, $blocking, true);
    }

    return $window;
}

/**
 * The people named on a table, by action.
 *
 * @param int $table_id
 * @return array action => user ids
 */
function pg_data_rows_people($table_id)
{
    $people = array_fill_keys(array_keys(pg_data_site_actions()), array());
    $names = array_flip(pg_data_site_actions());

    foreach ((array) db_items("SELECT action, user_id FROM ws_wtable_site_people WHERE table_id = '" . (int) $table_id . "'") as $row) {
        if (isset($names[(int) $row['action']])) {
            $people[$names[(int) $row['action']]][] = (int) $row['user_id'];
        }
    }

    return $people;
}

/**
 * A refusal as data_rows.php sends it.
 *
 * @param string $code   closed, sign_in, token or invalid
 * @param string $message
 * @param int    $column the column a value or a condition is refused on, 0 for none
 * @return array status, body
 */
function pg_data_rows_refused($code, $message = '', $column = 0)
{
    $statuses = array('closed' => 403, 'sign_in' => 401, 'token' => 403, 'invalid' => 422);
    $messages = array(
        'closed' => lang('This table is not open to you.'),
        'sign_in' => lang('Sign in to see this table.'),
        'token' => lang('The page has been open too long. Reload it and try again.'),
        'invalid' => lang('Invalid request.'),
    );

    $body = array('ok' => false, 'error' => $code, 'message' => ($message !== '') ? $message : $messages[$code]);

    if ((int) $column > 0) {
        $body['column'] = (int) $column;
    }

    return array('status' => $statuses[$code], 'body' => $body);
}

/**
 * Answers start, list and mine for the visitor of this request. The table
 * id comes from the body; whom it is for, the binding, the rows reached and
 * the columns shown are worked out here. The Workspace's functions are
 * loaded (includes/workspace/bootstrap.php).
 *
 * start -> {ok, token, expires_at, may: {view, add, update, delete}, columns: [{id, name, type}]}
 * list  -> {ok, rows: [{column id: value}], next}, for whoever may view
 * mine  -> {ok, rows: [{id, revision, cells}], next}, the signed-in member's own rows
 *
 * @param string $do
 * @param array  $request the decoded body
 * @param int    $now
 * @return array status, body
 */
function pg_data_rows_answer($do, $request, $now)
{
    if (!function_exists('pg_data_enabled') || !pg_data_enabled() || !pg_data_site_ready()) {
        return pg_data_rows_refused('closed');
    }

    $table_id = pg_data_site_whole(isset($request['table']) ? $request['table'] : null);
    $table = ($table_id > 0) ? ws_wtable($table_id) : null;

    if (!is_array($table)) {
        return pg_data_rows_refused('closed');
    }

    $user_id = pg_data_rows_user_id();
    $people = pg_data_rows_people($table_id);
    $key = defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '';
    $rules = pg_data_site_rules_read(isset($table['site_rules']) ? $table['site_rules'] : null);
    $columns = ws_wtable_columns($table_id);
    $open = pg_data_rows_open_columns($columns, $rules);

    if ($do === 'start') {
        $refusal = pg_data_rows_refusal($table, array_keys(pg_data_site_actions()), $user_id, $people);

        if ($refusal !== '') {
            return pg_data_rows_refused($refusal);
        }

        $token = pg_data_rows_token_make($table_id, $user_id, $now, pg_data_rows_binding($user_id, true), $key);

        if ($token === '') {
            return pg_data_rows_refused('closed');
        }

        $may = array();

        foreach (array_keys(pg_data_site_actions()) as $action) {
            $may[$action] = pg_data_site_may($table, $action, $user_id, $people[$action]);
        }

        return array('status' => 200, 'body' => array('ok' => true, 'token' => $token, 'expires_at' => $now + PG_DATA_ROWS_TOKEN_TTL,
            'may' => $may, 'columns' => pg_data_rows_columns_out($open)));
    }

    if (!pg_data_rows_token_issued(isset($request['token']) ? $request['token'] : null, $table_id, $user_id, pg_data_rows_binding($user_id, false), $key, $now)) {
        return pg_data_rows_refused('token');
    }

    if (($do === 'mine') && ($user_id <= 0)) {
        return pg_data_rows_refused('sign_in');
    }

    $refusal = pg_data_rows_refusal($table, ($do === 'mine') ? array_keys(pg_data_site_actions()) : array('view'), $user_id, $people);

    if ($refusal !== '') {
        return pg_data_rows_refused($refusal);
    }

    $asked = pg_data_rows_query($request, $open);

    if (isset($asked['error'])) {
        return pg_data_rows_refused('invalid', $asked['message'], $asked['column']);
    }

    $rows = ws_wtable_rows($table_id, $columns);

    if ($do === 'mine') {
        $rows = pg_data_rows_own($rows, $user_id);
    }

    return array('status' => 200, 'body' => array('ok' => true) + pg_data_rows_page($rows, $open, $asked, ($do === 'mine')));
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

/* ---------------------------------------------------------------------------
   The Share window's Site access tab (workspace_wtables.php) and its save
   --------------------------------------------------------------------------- */

/**
 * The words of the four levels as the Site access tab offers them.
 *
 * @return array level => label
 */
function pg_data_site_level_labels()
{
    return array(
        PG_DATA_SITE_NOBODY   => lang('Nobody'),
        PG_DATA_SITE_NAMED    => lang('Named people'),
        PG_DATA_SITE_MEMBERS  => lang('Every signed-in member'),
        PG_DATA_SITE_EVERYONE => lang('Everyone'),
    );
}

/**
 * The words of the four actions as the Site access tab names its rows.
 *
 * @return array action => label
 */
function pg_data_site_action_labels()
{
    return array(
        'view'   => lang('View'),
        'add'    => lang('Add'),
        'update' => lang('Update'),
        'delete' => lang('Delete'),
    );
}

/**
 * The levels an action may be given: everyone only on view and add. Pure.
 *
 * @param string $action
 * @return int[]
 */
function pg_data_site_action_levels($action)
{
    return in_array($action, array('view', 'add'), true)
        ? array(PG_DATA_SITE_NOBODY, PG_DATA_SITE_NAMED, PG_DATA_SITE_MEMBERS, PG_DATA_SITE_EVERYONE)
        : array(PG_DATA_SITE_NOBODY, PG_DATA_SITE_NAMED, PG_DATA_SITE_MEMBERS);
}

/**
 * The one line under an action's row that says what its level costs.
 *
 * @param string $action view, add, update or delete
 * @param int    $level
 * @return string
 */
function pg_data_site_price($action, $level)
{
    $level = (int) $level;

    if ($level === PG_DATA_SITE_EVERYONE) {
        return ($action === 'view')
            ? lang('Anyone can read these columns, also without the page that shows them.')
            : lang('Visitors who are not signed in add rows. A value cannot be proven true; only checks, limits and the row ceiling guard the table.');
    }

    if (in_array($action, array('update', 'delete'), true)) {
        if ($level === PG_DATA_SITE_MEMBERS) {
            return lang('Each member changes only the rows they added.');
        }

        if ($level === PG_DATA_SITE_NAMED) {
            return lang('These people change every row.');
        }
    }

    if ($level === PG_DATA_SITE_MEMBERS) {
        return ($action === 'view') ? lang('Every signed-in member can read these columns.') : lang('Every signed-in member adds rows.');
    }

    if ($level === PG_DATA_SITE_NAMED) {
        return ($action === 'view') ? lang('Only these people read these columns.') : lang('Only these people add rows.');
    }

    return lang('Closed to the site.');
}

/**
 * A table's columns as the rules' check takes them: column id => kind.
 * Pure.
 *
 * @param array $columns ws_wtable_columns()
 * @return array id => kind
 */
function pg_data_site_column_kinds($columns)
{
    $kinds = array();

    foreach ((array) $columns as $id => $column) {
        $kinds[(int) $id] = (string) ($column['type'] ?? '');
    }

    return $kinds;
}

/**
 * The Site access tab's posted fields as the levels, the named people and
 * the rules a save stores. A value that is not a number where one is asked
 * is kept as it was typed, so the checks refuse it and say so; a check of a
 * column the site does not write is dropped, as it would guard nothing. The
 * captcha and the events are not on the tab: they keep what is stored.
 * Pure.
 *
 * @param array $post   the posted fields
 * @param array $stored pg_data_site_rules_read() of the table
 * @return array levels, people, rules
 */
function pg_data_site_form_read($post, $stored)
{
    $post = is_array($post) ? $post : array();
    $field = function ($key) use ($post) {
        return (isset($post[$key]) && is_array($post[$key])) ? $post[$key] : array();
    };
    $ids = function ($values) {
        $list = array();

        foreach ((array) $values as $value) {
            if (is_scalar($value) && (pg_data_site_whole($value) > 0)) {
                $list[] = pg_data_site_whole($value);
            }
        }

        return array_values(array_unique($list));
    };
    // A number as typed: an int, a decimal, or the text itself to be refused.
    $number = function ($text) {
        $text = trim((string) $text);

        if (preg_match('/^-?\d{1,15}$/', $text)) {
            return (int) $text;
        }

        return is_numeric($text) ? (float) $text : $text;
    };

    $levels = array();
    $people = array();
    $posted_levels = $field('site_level');
    $posted_people = $field('site_people');

    foreach (array_keys(pg_data_site_actions()) as $action) {
        $levels[$action] = (isset($posted_levels[$action]) && is_scalar($posted_levels[$action])) ? pg_data_site_whole($posted_levels[$action]) : -1;

        if ($levels[$action] === PG_DATA_SITE_NAMED) {
            $people[$action] = isset($posted_people[$action]) && is_array($posted_people[$action]) ? $posted_people[$action] : array();

            // More than an action holds is passed on whole, for the check
            // to refuse; a smaller list is cleaned.
            if (count($people[$action]) <= PG_DATA_SITE_PEOPLE_MAX) {
                $people[$action] = $ids($people[$action]);
            }
        }
    }

    $rules = array(
        'columns' => $ids($field('site_columns')),
        'write'   => $ids($field('site_write')),
        'fixed'   => array(),
        'checks'  => array(),
        'limits'  => array(),
        'captcha' => !empty($stored['captcha']),
        'events'  => array_values((array) ($stored['events'] ?? array())),
    );

    $fixed_values = $field('site_fixed_value');

    foreach ($field('site_fixed') as $id => $mode) {
        $id = pg_data_site_whole($id);

        if (($id <= 0) || !is_string($mode)) {
            continue;
        }

        if (in_array($mode, array('now', 'elapsed'), true)) {
            $rules['fixed'][$id] = $mode;
        } elseif ($mode === 'value') {
            $value = $fixed_values[$id] ?? '';
            $rules['fixed'][$id] = is_scalar($value) ? trim((string) $value) : '';
        }
    }

    foreach ($field('site_check') as $id => $checks) {
        $id = pg_data_site_whole($id);

        if (($id <= 0) || !is_array($checks) || !in_array($id, $rules['write'], true)) {
            continue;
        }

        $kept = array();

        foreach (array('min', 'max') as $key) {
            if (isset($checks[$key]) && is_scalar($checks[$key]) && (trim((string) $checks[$key]) !== '')) {
                $kept[$key] = $number($checks[$key]);
            }
        }

        if (isset($checks['max_length']) && is_scalar($checks['max_length']) && (trim((string) $checks['max_length']) !== '')) {
            $length = trim((string) $checks['max_length']);
            $kept['max_length'] = preg_match('/^\d{1,9}$/', $length) ? (int) $length : $length;
        }

        if (isset($checks['pattern']) && is_string($checks['pattern']) && (trim($checks['pattern']) !== '')) {
            $kept['pattern'] = trim($checks['pattern']);
        }

        if (isset($checks['one_of']) && is_string($checks['one_of'])) {
            $choices = array_values(array_filter(array_map('trim', preg_split('/\R/u', $checks['one_of'])), 'strlen'));

            if ($choices) {
                $kept['one_of'] = $choices;
            }
        }

        if ($kept) {
            $rules['checks'][$id] = $kept;
        }
    }

    foreach ($field('site_limit') as $key => $value) {
        if (is_scalar($value) && (trim((string) $value) !== '')) {
            $value = trim((string) $value);
            $rules['limits'][(string) $key] = preg_match('/^\d{1,9}$/', $value) ? (int) $value : $value;
        }
    }

    return array('levels' => $levels, 'people' => $people, 'rules' => $rules);
}

/**
 * The sentence a refused save shows for the first thing wrong. Pure.
 *
 * @param string[] $problems pg_data_site_levels_check(), _people_check()
 *                           as 'people:<action>', _rules_check()
 * @return string
 */
function pg_data_site_problem_text($problems)
{
    $first = (string) (reset($problems) ?: '');
    $key = strtok($first, ':');

    if (isset(pg_data_site_actions()[$first])) {
        return lang('Choose who may do each thing again: Everyone is only for View and Add.');
    }

    switch ($key) {
        case 'people':
            return lang(array('string' => 'Name at most {var:1} people for each action.', 'vars' => PG_DATA_SITE_PEOPLE_MAX));
        case 'columns':
        case 'write':
            return lang('Only text, number, money, date, status, checkbox and list columns open to the site; a formula is only read.');
        case 'fixed':
            return lang('A fixed value does not fit its column, or the site also writes that column.');
        case 'checks':
            return lang('A check does not fit: the lowest above the highest, a length that is not a whole number, or a pattern that does not work.');
        case 'limits':
            return lang(array('string' => 'Limits are whole numbers from 0, the rows at most {var:1}.', 'vars' => PG_DATA_SITE_ROWS_MAX));
    }

    return lang('The site access could not be saved.');
}

/**
 * The rules as they are stored: null while nothing is open, so a table
 * closed again reads as one never opened. Pure.
 *
 * @param array $rules
 * @return string|null
 */
function pg_data_site_rules_text($rules)
{
    if ($rules == pg_data_site_rules_read(null)) {
        return null;
    }

    return json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * May the person store a table's site access, and is it right? Only who
 * manages the table, against the table's revision as the page read it.
 *
 * @param array      $viewer
 * @param array|null $table ws_wtable() row
 * @param array      $input revision, levels, people, rules
 *                          (pg_data_site_form_read())
 * @return array ok, error, field, status, message
 */
function ws_wtable_site_save_check($viewer, $table, $input)
{
    if (!pg_data_site_ready()) {
        return ws_wtable_refusal('not_ready', '', 503);
    }

    $access = ws_wtable_access($viewer, $table);

    if ($access === '') {
        return ws_wtable_refusal('not_found', '', 404);
    }

    if (!ws_wtable_may($access, 'manage')) {
        return ws_wtable_refusal('forbidden', '', 403);
    }

    if (!isset($input['revision']) || ((string) $input['revision'] !== (string) $table['revision'])) {
        return ws_wtable_refusal('revision_missing', '', 409);
    }

    $problems = array_merge(
        pg_data_site_levels_check($input['levels'] ?? null),
        array_map(function ($action) {
            return 'people:' . $action;
        }, pg_data_site_people_check($input['people'] ?? array())),
        pg_data_site_rules_check($input['rules'] ?? null, pg_data_site_column_kinds(ws_wtable_columns((int) $table['id'])))
    );

    if ($problems) {
        return ws_wtable_refusal('site_invalid', (string) $problems[0]) + array('message' => pg_data_site_problem_text($problems));
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'status' => 200);
}

/**
 * Store a table's site access: the four levels, the rules and the named
 * people of each action at Named people. A named id with no account left is
 * dropped. The table's revision is not moved: the rows and the columns stay
 * as they are.
 *
 * @param array      $viewer
 * @param array|null $table
 * @param array      $input pg_data_site_form_read() with revision
 * @return array ok, error, field, status, message
 */
function ws_wtable_site_save($viewer, $table, $input)
{
    $check = ws_wtable_site_save_check($viewer, $table, $input);

    if (!$check['ok']) {
        return $check;
    }

    $table_id = (int) $table['id'];
    $sets = array();

    foreach (array_keys(pg_data_site_actions()) as $action) {
        $sets[] = 'site_' . $action . " = '" . (int) $input['levels'][$action] . "'";
    }

    $text = pg_data_site_rules_text($input['rules']);
    $sets[] = 'site_rules = ' . (($text === null) ? 'NULL' : "'" . e($text) . "'");

    db("UPDATE ws_wtables SET " . implode(', ', $sets) . " WHERE id = '" . $table_id . "'");
    db("DELETE FROM ws_wtable_site_people WHERE table_id = '" . $table_id . "'");

    $values = array();

    foreach ((array) ($input['people'] ?? array()) as $action => $ids) {
        if (((int) $input['levels'][$action] !== PG_DATA_SITE_NAMED) || empty($ids)) {
            continue;
        }

        $known = (array) db_values("SELECT user_id FROM user WHERE user_id IN ('" . implode("', '", array_map('intval', $ids)) . "')");

        foreach ($known as $user_id) {
            $values[] = "('" . $table_id . "', '" . (int) pg_data_site_actions()[$action] . "', '" . (int) $user_id . "')";
        }
    }

    if ($values) {
        db("INSERT IGNORE INTO ws_wtable_site_people (table_id, action, user_id) VALUES " . implode(', ', $values));
    }

    log_activity(lang(array('string' => 'site access of workspace table ({var:1}) was changed', 'vars' => (string) $table['name'])), (string) ($_SESSION['sessionusername'] ?? ''));

    return $check;
}

/**
 * The people named on a table, by action, each with the text a picker
 * shows (pg_user_picker_text()); an id with no account left is dropped.
 *
 * @param int $table_id
 * @return array action => array(user id => text)
 */
function pg_data_site_people_named($table_id)
{
    $named = array_fill_keys(array_keys(pg_data_site_actions()), array());
    $names = array_flip(pg_data_site_actions());

    if (!pg_data_site_ready() || ((int) $table_id <= 0)) {
        return $named;
    }

    $rows = (array) db_items("SELECT p.action, p.user_id, u.user_username, c.first_name, c.last_name
        FROM ws_wtable_site_people AS p
        JOIN user AS u ON u.user_id = p.user_id
        LEFT JOIN contacts AS c ON c.id = u.user_contact
        WHERE p.table_id = '" . (int) $table_id . "'
        ORDER BY u.user_username");

    foreach ($rows as $row) {
        if (isset($names[(int) $row['action']])) {
            $named[$names[(int) $row['action']]][(int) $row['user_id']] = function_exists('pg_user_picker_text')
                ? pg_user_picker_text($row['first_name'], $row['last_name'], $row['user_username'])
                : (string) $row['user_username'];
        }
    }

    return $named;
}

/**
 * The Site access tab of a table's Share window, for whoever manages it:
 * the closed line, the four actions with their level, price and named
 * people, the columns the site sees and writes, then Fixed values, Checks
 * and Limits folded. The form is posted by the Save of the window's foot
 * (its form attribute names this form).
 *
 * @param array  $table      ws_wtable() row with site_* and revision
 * @param array  $columns    ws_wtable_columns()
 * @param array  $named      pg_data_site_people_named()
 * @param string $action_url the screen's address the form posts to
 * @param string $search_url user_search_action.php, '' when the person
 *                           may not search the site's users
 * @return string HTML
 */
function pg_data_site_access_pane($table, $columns, $named, $action_url, $search_url)
{
    $rules = pg_data_site_rules_read($table['site_rules'] ?? null);
    $levels = pg_data_site_level_labels();
    $open_read = pg_data_site_open_kinds(false);
    $open_write = pg_data_site_open_kinds(true);
    $types = function_exists('ws_wtable_column_types') ? ws_wtable_column_types() : array();
    $kind_label = function ($column) use ($types) {
        return (string) ($types[(string) $column['type']] ?? $column['type']);
    };

    $rows = '';

    foreach (pg_data_site_action_labels() as $action => $label) {
        $level = pg_data_site_level($table, $action);
        $field_id = 'ws_wt_site_' . $action;
        $options = '';

        foreach (pg_data_site_action_levels($action) as $value) {
            $options .= '<option value="' . $value . '"' . (($value === $level) ? ' selected' : '') . ' data-ws-site-price="' . h(pg_data_site_price($action, $value)) . '">' . h($levels[$value]) . '</option>';
        }

        $chosen = '';

        foreach ((array) ($named[$action] ?? array()) as $user_id => $text) {
            $chosen .= '<option value="' . (int) $user_id . '" selected>' . h($text) . '</option>';
        }

        $picker = '<select class="pg-input pg-input-sm" name="site_people[' . $action . '][]" id="' . $field_id . '_people" multiple data-pg-combobox'
            . ' data-placeholder="' . h(lang('Choose people…')) . '" aria-label="' . h(lang(array('string' => 'People who may: {var:1}', 'vars' => $label))) . '"'
            . (($search_url !== '') ? ' data-pg-source="' . h($search_url) . '" data-pg-min-length="2"' : '') . '>' . $chosen . '</select>'
            . (($search_url === '') ? '<div class="pg-field-help">' . h(lang('Only someone who may see the site\'s users can name more people.')) . '</div>' : '');

        $rows .= '
                <div class="pg-card-inner-row flex-wrap" data-ws-site-action="' . $action . '">
                    <label class="pg-list-row-title flex-grow-1 min-w-0" for="' . $field_id . '">' . h($label) . '</label>
                    <select class="pg-input pg-input-sm w-auto" name="site_level[' . $action . ']" id="' . $field_id . '" data-ws-site-level>' . $options . '</select>
                    <div class="pg-text-meta w-100" data-ws-site-price-line>' . h(pg_data_site_price($action, $level)) . '</div>
                    <div class="w-100" data-ws-site-people' . (($level === PG_DATA_SITE_NAMED) ? '' : ' hidden') . '>' . $picker . '</div>
                </div>';
    }

    $list = function ($name, $open, $chosen) use ($columns, $kind_label) {
        $items = '';

        foreach ($columns as $id => $column) {
            if (!in_array((string) $column['type'], $open, true)) {
                continue;
            }

            $field_id = 'ws_wt_site_' . $name . '_' . (int) $id;
            $items .= '<div class="pg-card-inner-row">'
                . '<input type="checkbox" class="pg-checkbox" name="site_' . $name . '[]" value="' . (int) $id . '" id="' . $field_id . '"' . (in_array((int) $id, $chosen, true) ? ' checked' : '') . '>'
                . '<label class="pg-text-2 flex-grow-1 min-w-0 text-truncate" for="' . $field_id . '">' . h($column['name']) . '</label>'
                . '<span class="pg-text-meta">' . h($kind_label($column)) . '</span></div>';
        }

        return ($items !== '') ? '<div class="pg-card-inner mb-5">' . $items . '</div>'
            : '<p class="pg-text-meta mb-5">' . h(lang('No column of a kind that opens to the site.')) . '</p>';
    };

    // Fixed values: a column the site does not write may be set by the
    // server, to a value, the moment of the add or the seconds since the
    // page opened.
    $fixed = '';
    $checks = '';

    foreach ($columns as $id => $column) {
        $type = (string) $column['type'];

        if (!in_array($type, $open_write, true)) {
            continue;
        }

        $id = (int) $id;
        $stored = array_key_exists($id, $rules['fixed']) ? $rules['fixed'][$id] : null;
        $mode = ($stored === null) ? '' : (in_array($stored, array('now', 'elapsed'), true) ? $stored : 'value');
        $modes = array('' => lang('Not fixed'), 'value' => lang('This value'));

        if ($type === 'date') {
            $modes['now'] = lang('The moment it is added');
        } elseif ($type === 'number') {
            $modes['elapsed'] = lang('Seconds since the page opened');
        }

        $mode_options = '';

        foreach ($modes as $value => $label) {
            $mode_options .= '<option value="' . h($value) . '"' . (($value === $mode) ? ' selected' : '') . '>' . h($label) . '</option>';
        }

        $fixed .= '<div class="mb-3" data-ws-site-fixed>
                        <label class="pg-field-label" for="ws_wt_site_fixed_' . $id . '">' . h($column['name']) . '</label>
                        <div class="d-flex flex-wrap gap-2">
                            <select class="pg-input pg-input-sm w-auto" name="site_fixed[' . $id . ']" id="ws_wt_site_fixed_' . $id . '">' . $mode_options . '</select>
                            <input type="text" class="pg-input pg-input-sm flex-grow-1" name="site_fixed_value[' . $id . ']" value="' . h(($mode === 'value') ? (string) $stored : '') . '" maxlength="500" aria-label="' . h(lang(array('string' => 'Value of {var:1}', 'vars' => $column['name']))) . '"' . (($mode === 'value') ? '' : ' hidden') . '>
                        </div>
                    </div>';

        if (!in_array($type, array('text', 'number'), true)) {
            continue;
        }

        $check = (array) ($rules['checks'][$id] ?? array());
        $input = function ($key, $label, $kind = 'text', $width = 'col-12 sm:col-6') use ($id, $check) {
            $value = $check[$key] ?? '';
            $value = is_array($value) ? implode("\n", $value) : (string) $value;
            $field_id = 'ws_wt_site_check_' . $id . '_' . $key;
            $name = 'site_check[' . $id . '][' . $key . ']';

            return '<div class="' . $width . '"><label class="pg-field-label" for="' . $field_id . '">' . h($label) . '</label>'
                . (($kind === 'lines')
                    ? '<textarea class="pg-input pg-input-sm" name="' . $name . '" id="' . $field_id . '" rows="3">' . h($value) . '</textarea>'
                    : '<input type="' . $kind . '" class="pg-input pg-input-sm" name="' . $name . '" id="' . $field_id . '" value="' . h($value) . '"' . (($kind === 'number') ? ' min="0" step="1"' : '') . '>')
                . '</div>';
        };

        $checks .= '<div class="mb-5" data-ws-site-check="' . $id . '"><div class="pg-text-meta mb-2">' . h($column['name']) . '</div><div class="row g-3">'
            . (($type === 'number')
                ? $input('min', lang('Lowest'), 'text') . $input('max', lang('Highest'), 'text')
                : $input('max_length', lang('Longest, in characters'), 'number') . $input('pattern', lang('Pattern'))
                    . $input('one_of', lang('One of, a value a line'), 'lines', 'col-12'))
            . '</div></div>';
    }

    $limit_labels = array(
        'rows_per_member' => lang('Rows a member may add'),
        'adds_per_day'    => lang('Rows added a day'),
        'rows'            => lang('Rows the table may hold'),
    );
    $limits = '<div class="row g-3">';

    foreach ($limit_labels as $key => $label) {
        $limits .= '<div class="col-12 sm:col-4"><label class="pg-field-label" for="ws_wt_site_limit_' . $key . '">' . h($label) . '</label>'
            . '<input type="number" class="pg-input pg-input-sm" name="site_limit[' . $key . ']" id="ws_wt_site_limit_' . $key . '" min="0" step="1"' . (($key === 'rows') ? ' max="' . PG_DATA_SITE_ROWS_MAX . '"' : '')
            . ' value="' . h(isset($rules['limits'][$key]) ? (string) $rules['limits'][$key] : '') . '"></div>';
    }

    $limits .= '</div><div class="pg-field-help">' . h(lang(array('string' => 'Empty or 0 is no limit of its own; a table holds at most {var:1} rows.', 'vars' => PG_DATA_SITE_ROWS_MAX))) . '</div>';

    $folds = '';

    if (function_exists('pg_settings_fold_row')) {
        $folds = '<div class="pg-card-inner mb-5">'
            . pg_settings_fold_row(array(
                'key'  => 'ws-wt-site-fixed',
                'name' => lang('Fixed values'),
                'icon' => 'bi-pin-angle',
                'tone' => 'pg-tone-gray',
                'line' => lang('Values the server sets on a row added from the site'),
                'pill' => empty($rules['fixed']) ? null : array((string) count($rules['fixed']), 'pg-tone-blue'),
                'html' => ($fixed !== '') ? $fixed : '<p class="pg-text-meta mb-0">' . h(lang('No column of a kind that opens to the site.')) . '</p>',
            ), false)
            . pg_settings_fold_row(array(
                'key'  => 'ws-wt-site-checks',
                'name' => lang('Checks on values'),
                'icon' => 'bi-check2-square',
                'tone' => 'pg-tone-gray',
                'line' => lang('What a value written from the site must meet'),
                'pill' => empty($rules['checks']) ? null : array((string) count($rules['checks']), 'pg-tone-blue'),
                'html' => (($checks !== '') ? $checks : '<p class="pg-text-meta mb-0">' . h(lang('No text or number column.')) . '</p>')
                    . '<div class="pg-field-help">' . h(lang('A check holds only on a column the site writes.')) . '</div>',
            ), false)
            . pg_settings_fold_row(array(
                'key'  => 'ws-wt-site-limits',
                'name' => lang('Limits'),
                'icon' => 'bi-speedometer2',
                'tone' => 'pg-tone-gray',
                'line' => lang('How many rows the site may add'),
                'pill' => empty(array_filter($rules['limits'])) ? null : array((string) count(array_filter($rules['limits'])), 'pg-tone-blue'),
                'html' => $limits,
            ), false)
            . '</div>';
    }

    return '
                    <form method="post" action="' . h($action_url) . '" id="ws_wt_site_form" class="disable_shortcut">
                        ' . get_token_field() . '
                        <input type="hidden" name="wt_action" value="site_save">
                        <input type="hidden" name="wt_table" value="' . (int) $table['id'] . '">
                        <input type="hidden" name="revision" value="' . (int) $table['revision'] . '">
                        <p class="pg-text-2 mb-5"><i class="bi bi-lock me-1" aria-hidden="true"></i>' . h(lang('The table is closed to the site until a permission below is opened.')) . '</p>
                        <div class="pg-card-inner mb-5">' . $rows . '
                        </div>
                        <div class="pg-text-meta mb-2">' . h(lang('Columns the site sees')) . '</div>
                        ' . $list('columns', $open_read, $rules['columns']) . '
                        <div class="pg-text-meta mb-2">' . h(lang('Columns the site writes')) . '</div>
                        ' . $list('write', $open_write, $rules['write']) . '
                        <p class="pg-text-meta mb-5">' . h(lang('A person, a row link, a record link, a lookup and a rollup column stay closed to the site.')) . '</p>
                        ' . $folds . '
                    </form>';
}
