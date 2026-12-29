<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * User pickers of the panel: the text a picker shows for a user, who may
 * search the users, and the search user_search_action.php answers a
 * server-search combobox (data-pg-source) with. A short list (staff only)
 * is printed whole and searched in the browser; a list that can hold every
 * account asks this search as the operator types.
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
 * A user as a picker names it: "First Last (username)", the username alone
 * when the contact has no name.
 *
 * @param string|null $first_name
 * @param string|null $last_name
 * @param string|null $username
 * @param string|null $country the contact's business_country, for the order
 *                             of the names; '' for the site's
 * @return string
 */
function pg_user_picker_text($first_name, $last_name, $username, $country = '')
{
    $name = pg_person_name($first_name, $last_name, $country);
    $username = trim((string) $username);

    if ($name === '') {
        return $username;
    }

    return ($username === '') ? $name : $name . ' (' . $username . ')';
}

/**
 * Whether a viewer of this role may search the users: the right the users
 * list asks for (view_users.php: 'manager', role 2 or above).
 *
 * @param mixed $role the viewer's role number
 * @return bool
 */
function pg_user_picker_may_search($role)
{
    return is_numeric($role) && ((int) $role >= 0) && ((int) $role <= 2);
}

/**
 * The search condition: every word of the query is found in the username,
 * the e-mail address, the first or the last name (the users list's own
 * search: a name in any spelling pg_name_search_where() knows, with İ, I, ı and i as one letter when $charset is given), among
 * the accounts the viewer sees on the users list (an administrator every
 * one, a designer or manager the roles below their own), staff only when
 * asked. Null when the viewer may not search or the query has no word.
 *
 * @param string      $query
 * @param mixed       $viewer_role
 * @param bool        $staff_only true keeps the roles below 3
 * @param string|null $charset    the connection charset CONVERT() names
 *                                ('utf8mb4' or 'utf8'), '' for the plain
 *                                match only; null reads the connection's
 * @return array|null array('sql' => condition, 'params' => its values)
 */
function pg_user_picker_search_where($query, $viewer_role, $staff_only = false, $charset = null)
{
    if (!pg_user_picker_may_search($viewer_role) || !is_string($query)) {
        return null;
    }

    $terms = pg_list_search_terms($query);

    if (!$terms) {
        return null;
    }

    if ($charset === null) {
        $charset = pg_list_search_connection_charset();
    }

    $where = pg_list_search_where($terms, array(pg_name_search_column('user.user_username'), 'user.user_email',
        pg_name_search_column('contacts.first_name'), pg_name_search_column('contacts.last_name')), array(), (string) $charset);

    return array(
        'sql' => '(' . $where['sql'] . ')'
            . pg_panel_search_scope_sql('user_role', (int) $viewer_role, 'user.user_role')
            . ($staff_only ? ' AND (user.user_role < 3)' : ''),
        'params' => $where['params']);
}

/**
 * The order of the search answers, applied before the cap: for a one-word
 * query the account whose username or e-mail address is the word comes
 * first, then the usernames that start with it, then the rest by username.
 * Sorted by username alone, an exact "ali" fell behind 30 usernames such as
 * "aaliyah" on a site with many customers and could not be found by typing
 * more. A query of more words (a full name) is sorted by username.
 *
 * @param string $query
 * @return array array('sql' => ORDER BY list, 'params' => its values)
 */
function pg_user_picker_search_order($query)
{
    $terms = is_string($query) ? pg_list_search_terms($query) : array();

    if (count($terms) !== 1) {
        return array('sql' => 'user.user_username', 'params' => array());
    }

    $term = $terms[0];

    return array(
        'sql' => '(user.user_username = ?) DESC, (user.user_email = ?) DESC, (user.user_username LIKE ?) DESC, user.user_username',
        'params' => array($term, $term, substr(pg_list_like_pattern($term), 1)));
}

/**
 * The users a picker offers for a query: at most $limit enabled accounts,
 * the closest match first (pg_user_picker_search_order()), each as the id
 * the field stores and the text it shows.
 *
 * @param string $query
 * @param mixed  $viewer_role
 * @param array  $options 'staff' => true for the roles below 3,
 *                        'value' => 'username' to store the username
 *                        instead of the user id, 'limit' => 1 to 50 (30)
 * @return array list of array('id' => int|string, 'text' => string)
 */
function pg_user_picker_search($query, $viewer_role, $options = array())
{
    $search = pg_user_picker_search_where($query, $viewer_role, !empty($options['staff']));

    if ($search === null) {
        return array();
    }

    $by_username = (($options['value'] ?? '') === 'username');
    $limit = max(1, min(50, (int) ($options['limit'] ?? 30)));
    $order = pg_user_picker_search_order($query);

    $result = db_q(
        "SELECT user.user_id, user.user_username, contacts.first_name, contacts.last_name, contacts.business_country
        FROM user
        LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE " . $search['sql'] . pg_user_enabled_sql('user')
        . ' ORDER BY ' . $order['sql'] . ' LIMIT ' . $limit,
        array_merge($search['params'], $order['params']));

    $results = array();

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $results[] = array(
            'id' => $by_username ? (string) $row['user_username'] : (int) $row['user_id'],
            'text' => pg_user_picker_text($row['first_name'], $row['last_name'], $row['user_username'], $row['business_country']));
    }

    return $results;
}

/**
 * The text of the option a picker prints for its stored user, so the choice
 * stays shown and posted when the user is outside the list: the picker text
 * of the account, "#id (deleted)" for an id with no account left, an
 * unknown username as it is. '' for nothing stored.
 *
 * @param mixed  $value the stored user id or username
 * @param string $by    'id' or 'username'
 * @return string
 */
function pg_user_picker_label($value, $by = 'id')
{
    if (!is_scalar($value) || (trim((string) $value) === '') || (($by === 'id') && ((int) $value <= 0))) {
        return '';
    }

    $row = db_item(
        "SELECT user.user_username, contacts.first_name, contacts.last_name, contacts.business_country
        FROM user
        LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE " . (($by === 'username') ? pg_email_address_sql('user.user_username', $value) : "user.user_id = '" . (int) $value . "'") . "
        LIMIT 1");

    if (is_array($row) && isset($row['user_username'])) {
        return pg_user_picker_text($row['first_name'], $row['last_name'], $row['user_username'], $row['business_country']);
    }

    return ($by === 'username') ? (string) $value : '#' . (int) $value . ' ' . lang('(deleted)');
}
