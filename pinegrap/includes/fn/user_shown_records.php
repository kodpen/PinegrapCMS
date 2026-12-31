<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The submitted form records of a person that a visitor can open on the site
 * now (an ad, a directory entry, a review). They stay there when the person's
 * account is deleted, so the question before a delete says how many there
 * are, with the way to them in Submitted Forms (user_left_behind.php).
 *
 * Whose a record is follows the rule of the personal data export
 * (privacy_own_forms.php): the contact on it decides, and without one the
 * account that sent it from the site. What staff entered in the panel is not
 * theirs. Shown is what a record view open to everyone shows, by its own
 * filters (reference_choices.php). A record only a list prints has no page of
 * its own and is not counted.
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
 * The records of some people a visitor can open now.
 *
 * @param int[] $user_ids  the people's accounts
 * @param array $viewer    who is told: id, role, manage_forms; only forms the
 *                         Submitted Forms list shows them are counted
 * @param bool  $with_link look for the way to the records too
 * @return array|null count; link (URL relative to the panel's directory, ''
 *                    for none); null when a query failed
 */
function pg_user_shown_records(array $user_ids, array $viewer, $with_link = true)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_forms.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

    $none = array('count' => 0, 'link' => '');
    $user_ids = _pg_privacy_export_ids($user_ids);
    $people = $user_ids ? pg_user_shown_records_read("SELECT user.user_id, user.user_username, user.user_contact, TRIM(CONCAT_WS(' ', contacts.first_name, contacts.last_name)) AS contact_name
        FROM user LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE user.user_id IN (" . implode(',', $user_ids) . ')') : array();

    if (!$people) {
        return ($people === null) ? null : $none;
    }

    $user_ids = _pg_privacy_export_ids(array_column($people, 'user_id'));
    $contact_ids = _pg_privacy_export_ids(array_column($people, 'user_contact'));
    $by_user = _pg_privacy_export_in('forms.user_id', $user_ids);
    $access = pg_submitted_form_list_access($viewer);

    // The forms these people have records in, read once: the table has no
    // index by person, so what follows reads by form. Grouped by an
    // expression, as the index on page_id would lead to every row one by one,
    // several times slower than reading the table through.
    $made = pg_contact_since_sql('forms', $contact_ids);
    $forms = pg_user_shown_records_read(
        'SELECT forms.page_id, MAX(' . $by_user . ' AND (forms.contact_id = 0) AND (forms.ip_address = 0)) AS asked
        FROM forms' . (($access['sql'] !== '') ? ' INNER JOIN page ON page.page_id = forms.page_id' : '') . '
        WHERE (forms.complete = 1)
            AND (' . $by_user . ($contact_ids ? ' OR (' . _pg_privacy_export_in('forms.contact_id', $contact_ids) . $made . ')' : '') . ')'
            . (($access['sql'] !== '') ? ' AND ' . $access['sql'] : '') . '
        GROUP BY forms.page_id + 0',
        $access['params']);

    if (!$forms) {
        return ($forms === null) ? null : $none;
    }

    $shown = array();

    foreach ($forms as $form) {
        $condition = pg_user_shown_records_condition((int) $form['page_id']);

        if ($condition !== null) {
            $shown[(int) $form['page_id']] = "((forms.page_id = '" . (int) $form['page_id'] . "')" . (($condition !== '') ? ' AND ' . $condition : '') . ')';
        }
    }

    if (!$shown) {
        return $none;
    }

    // Only a record without contact and address asks whether its account can
    // have entered it in the panel.
    $asked = array_filter(array_column(array_filter($forms, function ($form) use ($shown) {
        return isset($shown[(int) $form['page_id']]);
    }), 'asked'));
    $members = $asked ? pg_privacy_member_accounts($user_ids) : array();
    $own = pg_privacy_export_forms_where($user_ids, ($made === '') ? $contact_ids : array(), array(), 'forms.', $members);

    // Only what is found by the contact number is held to its day: the
    // account's own submissions stay.
    if ($made !== '') {
        $own = '(' . $own . ' OR (' . _pg_privacy_export_in('forms.contact_id', $contact_ids) . $made . '))';
    }

    $answer = array('count' => 0, 'link' => '');
    $first = null;

    foreach ($shown as $condition) {
        $row = pg_user_shown_records_read('SELECT COUNT(*) AS found, MIN(forms.id) AS id, MIN(forms.submitted_timestamp) AS oldest
            FROM forms WHERE (forms.complete = 1) AND ' . $condition . ' AND ' . $own);

        if ($row === null) {
            return null;
        }

        if ((int) $row[0]['found'] > 0) {
            $answer['count'] += (int) $row[0]['found'];
            $first = array(
                'id'     => ($first === null) ? (int) $row[0]['id'] : $first['id'],
                'oldest' => ($first === null) ? (int) $row[0]['oldest'] : min($first['oldest'], (int) $row[0]['oldest']),
                'forms'  => array_merge(($first === null) ? array() : $first['forms'], array_keys($shown, $condition, true)),
            );
        }
    }

    // Who may not open Submitted Forms (validate_forms_access()) has no way.
    if ($with_link && ($first !== null) && (count($people) === 1) && (((int) $viewer['role'] < 3) || !empty($viewer['manage_forms']))) {
        $answer['link'] = ($answer['count'] === 1)
            ? 'edit_submitted_form.php?id=' . $first['id']
            : pg_user_shown_records_link($people[0], $viewer, $first, $answer['count'], $own, '((forms.complete = 1) AND (' . implode(' OR ', $shown) . '))');
    }

    return $answer;
}

/**
 * The rows of a query, null when it failed: a number that could not be read
 * is not told as none.
 *
 * @param string $sql
 * @param array  $params
 * @return array[]|null
 */
function pg_user_shown_records_read($sql, array $params = array())
{
    $result = db_q($sql, $params);

    if (!$result) {
        return null;
    }

    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    return $rows;
}

/**
 * The condition of a form's records that a visitor who is not signed in can
 * open on a page of their own, '' for all of them, null for none: the form
 * has no record view open to everyone.
 *
 * @param int $form_page_id
 * @return string|null
 */
function pg_user_shown_records_condition($form_page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/reference_choices.php');

    if (!pg_user_shown_records_open(pg_reference_views($form_page_id, true))) {
        return null;
    }

    // Asked as for everyone, not for the staff member signed in.
    $before = pg_seo_rendering();
    pg_seo_rendering(true);

    try {
        return (string) pg_reference_shown_sql($form_page_id);
    } finally {
        pg_seo_rendering($before);
    }
}

/**
 * Whether one of a form's record views is open to everyone. Pure.
 *
 * @param array $views pg_reference_views() for everyone
 * @return bool
 */
function pg_user_shown_records_open(array $views)
{
    foreach ($views as $view) {
        if (!empty($view['viewable']) && ($view['access'] === 'public')) {
            return true;
        }
    }

    return false;
}

/**
 * The way to a person's records: the Submitted Forms list filtered by their
 * user name, else by their contact's name, when it then holds every one of
 * them and nobody else's. Such a filter finds a part of a name too (ali in
 * alice), so the list's own query is asked first.
 *
 * @param array  $person user_username, contact_name
 * @param array  $viewer
 * @param array  $first  oldest (Unix time), forms (page ids)
 * @param int    $count  how many records are shown
 * @param string $own    SQL: the record is the person's
 * @param string $shown  SQL: the record is shown
 * @return string '' when the list cannot be opened on them
 */
function pg_user_shown_records_link(array $person, array $viewer, array $first, $count, $own, $shown)
{
    // Field filters the staff member left on the list would narrow it further.
    $left = preg_grep('/^form_field_/', array_keys((array) ($_SESSION['software']['forms']['view_submitted_forms'] ?? array())));

    foreach (array_filter(array('username' => (string) $person['user_username'], 'contact_name' => (string) $person['contact_name']), 'strlen') as $box => $value) {
        $url = pg_user_shown_records_url(array($box => $value) + array_fill_keys($left, ''), $first['forms'], $first['oldest'], time());
        $list = pg_user_shown_records_list($url, $viewer);
        $row = pg_user_shown_records_read('SELECT SUM(CASE WHEN ' . $own . ' THEN 0 ELSE 1 END) AS others, SUM(CASE WHEN ' . $own . ' AND ' . $shown . ' THEN 1 ELSE 0 END) AS shown '
            . $list['from'] . ' ' . $list['where'], $list['params']);

        if ($row && ((int) $row[0]['others'] === 0) && ((int) $row[0]['shown'] === (int) $count)) {
            return $url;
        }
    }

    return '';
}

/**
 * The address of the Submitted Forms list with its advanced filters open on
 * the complete records of some forms since a moment, every other filter
 * cleared. The advanced filters, as their boxes show what narrows the list and
 * let it be cleared; the plain search text (query) stands nowhere on the
 * screen and stays for the session. Pure.
 *
 * @param array $boxes    filter boxes to fill: name => text
 * @param int[] $form_ids
 * @param int   $oldest   Unix time
 * @param int   $now
 * @return string a URL relative to the panel's directory
 */
function pg_user_shown_records_url(array $boxes, array $form_ids, $oldest, $now)
{
    $parts = explode('?', pg_privacy_unsure_forms_url(array('username' => '', 'oldest' => $oldest), $now), 2);
    parse_str($parts[1], $cleared);

    $filters = $boxes + array(
        'advanced_filters' => 'true',
        'custom_forms'     => array_map('strval', array_values($form_ids)),
        'date_type'        => 'submitted',
        'form_page'        => '',
        'status'           => 'complete',
    ) + $cleared + array_fill_keys(array('reference_code', 'tracking_code', 'affiliate_code', 'http_referer', 'ip_address', 'contact_name', 'username', 'form_editor', 'member_id'), '');

    return $parts[0] . '?' . http_build_query($filters, '', '&');
}

/**
 * The query of the Submitted Forms list as such an address opens it
 * (pg_submitted_form_list_filter()). The list reads its filters from the
 * session, which is put back.
 *
 * @param string $url    pg_user_shown_records_url()
 * @param array  $viewer
 * @return array from, where, params
 */
function pg_user_shown_records_list($url, array $viewer)
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $filters);
    $filters['advanced_filters'] = true;

    $before = $_SESSION['software'] ?? null;
    $_SESSION['software']['forms']['view_submitted_forms'] = $filters;

    try {
        pg_submitted_form_list_defaults(pg_submitted_form_list_filter_forms($viewer)['forms'], $filters);

        return pg_submitted_form_list_filter($viewer);
    } finally {
        if ($before === null) {
            unset($_SESSION['software']);
        } else {
            $_SESSION['software'] = $before;
        }
    }
}

/**
 * What the question before a delete says of them, '' for none or when they
 * could not be counted. Plain text. Pure.
 *
 * @param array|null $records pg_user_shown_records()
 * @param bool       $several of several selected people
 * @return string
 */
function pg_user_shown_records_text($records, $several = false)
{
    $count = (int) ($records['count'] ?? 0);

    if ($count <= 0) {
        return '';
    }

    return lang(array(
        'string' => $several
            ? 'Records of the selected people still shown on the site, which stay there: {var:1}.'
            : 'Records of this person still shown on the site, which stay there: {var:1}.',
        'vars'   => pg_format_number($count, 0),
    ));
}

/**
 * The link the confirm dialog puts after the question, as pgConfirm() takes
 * it. Pure.
 *
 * @param array|null $records pg_user_shown_records()
 * @return array href, text; both '' for none
 */
function pg_user_shown_records_way($records)
{
    $href = (string) ($records['link'] ?? '');

    return array(
        'href' => $href,
        'text' => ($href === '') ? '' : (((int) $records['count'] === 1) ? lang('Open the record') : lang('Open the records')),
    );
}
