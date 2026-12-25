<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a person still holds: the bookings and customer visits ahead, flows,
 * scheduled messages, campaigns or applications a count in Edit User's
 * questions names (includes/fn/user_held.php), one kind at a time, each row a
 * link to its record. Read only.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_held.php');

$user = validate_user();
validate_area_access($user, 'manager');

// Whose: an account the editor may open on Edit User.
$held_id = is_scalar($_GET['id'] ?? '') ? (int) ($_GET['id'] ?? 0) : 0;
$held_person = ($held_id > 0) ? db_item("SELECT user_id, user_username, user_role FROM user WHERE user_id = '" . $held_id . "'") : null;

if (!is_array($held_person) || empty($held_person)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

if (((int) $user['role'] > 0) && ((int) $user['role'] >= (int) $held_person['user_role'])) {
    log_activity(lang('access denied because user does not have access to edit user'), $_SESSION['sessionusername']);
    output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// The kinds of which there is something and that this editor may open; the
// one asked for stays offered when its last record has just gone.
$held_viewer = pg_user_held_viewer($user);
$held_counts = pg_user_left_behind($held_id);
$held_kind = is_string($_GET['kind'] ?? null) ? $_GET['kind'] : '';
$held_kinds = array();

foreach (pg_user_held_kinds() as $kind => $name) {
    if (pg_user_held_open($kind, $held_viewer !== null, ($held_viewer !== null) && ws_enabled()) && (($held_counts[$kind] > 0) || ($kind === $held_kind))) {
        $held_kinds[$kind] = $name . ' (' . pg_format_number($held_counts[$kind], 0) . ')';
    }
}

if (!isset($held_kinds[$held_kind])) {
    $held_kind = (string) key($held_kinds);
}

$held_records = ($held_kind !== '') ? pg_user_held_rows($held_kind, $held_id, $held_viewer) : array();
$held_columns = array('name' => array('heading' => lang('Name')));

if ($held_kind === 'named') {
    $held_columns['owner'] = array('heading' => lang('Owner'));
    $held_owners = array_column((array) db_items('SELECT user_id, user_username FROM user WHERE user_id IN (' . implode(',', array_merge(array(0), array_column($held_records, 'owner'))) . ')'), 'user_username', 'user_id');
} elseif (!in_array($held_kind, array('flows', 'keys'), true)) {
    $held_columns['at'] = array('heading' => lang('Date'), 'kind' => 'date');
}

$held_rows = array();

foreach ($held_records as $record) {
    $name = h(($record['name'] !== '') ? $record['name'] : lang('No name'));
    $cells = array(
        'name'  => pg_list_cell(($record['url'] !== '') ? '<a href="' . h($record['url']) . '" data-pg-open>' . $name . '</a>' : '<span class="fg-secondary">' . $name . '</span>'),
        'owner' => pg_list_cell(h($held_owners[$record['owner']] ?? '')),
        'at'    => pg_list_table_when_cell($record['at']),
    );

    $held_rows[] = array('id' => $record['id'], 'cells' => array_intersect_key($cells, $held_columns));
}

$held_list = pg_list_table_printed(array('list' => 'user_held', 'columns' => $held_columns, 'levels' => array(), 'rows' => $held_rows));
$held_title = lang(array('string' => 'What {var:1} still holds', 'vars' => $held_person['user_username']));

echo
pg_page_shell(array(
        'title'               => $held_title,
        'extra classes'       => 'users pg-measure-list',
        'icon'                => 'account',
        'heading'             => h($held_title),
        'heading_description' => lang('What this account still holds, one kind at a time. Each row opens the record.'),
        'breadcrumb'          => array(
            array('label' => lang('Users'), 'url' => 'view_users.php'),
            array('label' => (string) $held_person['user_username'], 'url' => 'edit_user.php?id=' . $held_id),
            array('label' => ($held_kind !== '') ? pg_user_held_kinds()[$held_kind] : $held_title),
        ),
        'help'                => 'users#create-edit-user',
    )) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . pg_screen_toolbar(array(
                'secondary' => array(array('label' => lang('Edit User'), 'url' => 'edit_user.php?id=' . $held_id, 'icon' => 'bi-person')),
                'search'    => array_filter(array(
                    (count($held_kinds) > 1) ? pg_filter_select('kind', $held_kinds, $held_kind, array('hidden' => array('id' => $held_id))) : '',
                    pg_list_table_search_box('user_held'),
                )),
            )) . '
            ' . pg_list_table_html($held_list['source'], $held_list['page'], ($held_kind !== '') ? pg_user_held_kinds()[$held_kind] : $held_title) . '
        </div>
    </div>
</main>
' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') .
output_footer();
