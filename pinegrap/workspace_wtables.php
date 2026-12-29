<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Data: the person's workflow tables, their own and those
 * shared with them or in a channel they read. Without ?id= the Data list
 * on the list table driver (includes/workspace/wtable_list.php), with a new
 * table and a table from a file or a note as windows, and ?view=deleted the
 * person's deleted tables (includes/workspace/wtable_bin.php); with ?id=
 * one table: its rows a page at a time, the row form (?row= opens a row in
 * it), the columns, the name and description, the shares and the rows in
 * the table's bin. Every change is a form posted with the token and goes
 * through the store (includes/workspace/wtables.php, wtable_rows.php,
 * wtable_shares.php), which decides who may do what; wtable_screen.php
 * turns fields into cells.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
include_once('liveform.class.php');

pg_upload_refuse_discarded_body();

$user = validate_user();

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// The Data list is drawn by the list table driver.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen_grid.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_calendar.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_gallery.php');
// The Share window's Site access tab folds its groups with Site Settings'
// fold helper, whose file holds only functions behind this gate, and names
// people through the users' picker.
if (!defined('PG_SETTINGS_ENTRY')) {
    define('PG_SETTINGS_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_picker.php');
pg_picture_load();

// Data opens with the Workspace off too, once its tables are there.
$viewer = ws_screen_gate($user, false, false, false, true);

// With the Workspace off, what lives in a channel is not offered: sharing
// with a channel, a channel's table and its card, a note's table, a canvas
// and Run from table (ws_wtable_action_switch_allows()).
$workspace_on = ws_enabled();

if (!ws_wtables_ready()) {
    output_error(lang('The database has not been upgraded yet. Run the software update first.'));
}

$liveform = new liveform('workspace_wtables');

$self_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace_wtables.php';

// The list of tables has no parent; a table goes back to that list.
$cancel = false;
$breadcrumb = array();

/* ---------------------------------------------------------------------------
   Writes
   --------------------------------------------------------------------------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    validate_token_field();

    pg_request_single_values(array('wt_action', 'wt_table', 'wt_column', 'wt_row', 'wt_share', 'wt_bin', 'revision', 'position', 'after', 'after_id', 'name', 'description', 'type', 'target', 'level', 'channel', 'value', 'note', 'starter', 'samples', 'message', 'sheet', 'wt_back', 'shown', 'to', 'decimals', 'flows_seen'));

    $action = (string) ($_POST['wt_action'] ?? '');
    $table = ws_wtable((int) ($_POST['wt_table'] ?? 0));
    $table_url = $table ? $self_url . '?id=' . (int) $table['id'] : $self_url;
    $back = $table_url;
    $field = function ($name) {
        return isset($_POST[$name]) && is_string($_POST[$name]) ? $_POST[$name] : '';
    };
    $refused = function ($result) use ($liveform) {
        $liveform->add_error(h(ws_wtable_screen_refusal_text($result)));
    };
    // The page of rows and the query a post from the grid or the row
    // drawer came from, which it goes back to.
    $back_qs = ws_wtable_grid_back_qs($field('wt_back'));

    if (!ws_wtable_action_switch_allows($action, $_POST, $workspace_on)) {
        $liveform->add_error(h(lang('The workspace is not switched on.')));
        go($back);
    }

    switch ($action) {

        case 'table_create':
            // An empty table, or one from a starter with its columns made.
            $starter = $field('starter');

            if (($starter !== '') && isset(ws_wtable_starters()[$starter])) {
                $result = ws_wtable_starter_create($viewer, $starter, $field('name'), $field('description'), $field('samples') === '1');

                if ($result['ok']) {
                    $liveform->add_notice(h(lang('The table was made from the starter.')));
                    $back = $self_url . '?id=' . (int) $result['table_id'] . ws_wtable_starter_view_query($starter);
                } else {
                    $refused($result);
                    $_SESSION['software']['ws_wtable_typed'] = ws_wtable_screen_typed($_POST, $result);
                    $back = $self_url;
                }

                break;
            }

            $result = ws_wtable_create($viewer, array('name' => $field('name'), 'description' => $field('description')));

            if ($result['ok']) {
                $liveform->add_notice(h(lang('The table was made: add its columns.')));
                $back = $self_url . '?id=' . (int) $result['table_id'] . '#ws-wt-columns';
            } else {
                $refused($result);
                $_SESSION['software']['ws_wtable_typed'] = ws_wtable_screen_typed($_POST, $result);
                $back = $self_url;
            }

            break;

        case 'table_update':
            $result = ws_wtable_update($viewer, $table, array('name' => $field('name'), 'description' => $field('description')));

            if ($result['ok']) {
                $liveform->add_notice(h(lang('The table was saved.')));
            } else {
                $refused($result);
                $_SESSION['software']['ws_wtable_typed'] = ws_wtable_screen_typed($_POST, $result);
                $back .= '#ws-wt-details';
            }

            break;

        case 'table_delete':
            $result = ws_wtable_delete($viewer, $table);

            if ($result['ok']) {
                log_activity(lang(array('string' => 'workspace table ({var:1}) was deleted', 'vars' => $table['name'])), (string) ($_SESSION['sessionusername'] ?? ''));
                $liveform->add_notice(h(ws_wtable_bin_ready()
                    ? lang(array('string' => 'The table {var:1} was deleted. It is in Deleted tables, where you can restore it.', 'vars' => $table['name']))
                    : lang(array('string' => 'The table {var:1} was deleted.', 'vars' => $table['name']))));
                $back = $self_url . (ws_wtable_bin_ready() ? '?view=deleted' : '');
            } else {
                $refused($result);
            }

            break;

        case 'table_bulk_delete':
            // The selection bar's Delete: the single delete for each chosen
            // table, under the person's right on that table.
            $bulk = ws_wtable_list_bulk_delete($viewer, ws_wtable_list_bulk_ids($_POST['wt_tables'] ?? null));

            foreach ($bulk['deleted'] as $deleted_table) {
                log_activity(lang(array('string' => 'workspace table ({var:1}) was deleted', 'vars' => $deleted_table['name'])), (string) ($_SESSION['sessionusername'] ?? ''));
            }

            $texts = ws_wtable_list_bulk_delete_texts(count($bulk['deleted']), $bulk['left'], $bulk['unreached'], ws_wtable_bin_ready() ? ws_wtable_bin_days() : 0);

            if ($texts['notice'] !== '') {
                $liveform->add_notice(h($texts['notice']));
            } else {
                $liveform->add_error(h($texts['error']));
            }

            // Back to the list, in the scope it was sent from (target).
            $back_scope = ws_wtable_list_scope($field('target'), true);
            $back = $self_url . (($back_scope === 'all') ? '' : '?scope=' . rawurlencode($back_scope));
            break;

        case 'tables_left':
            // The tables left by deleted accounts, for a Manager and above.
            $back = $self_url . '?view=left';

            if ((int) $viewer['role'] > 2) {
                $liveform->add_error(h(lang('Only a Manager, a Designer or an Administrator can decide about these tables.')));
                break;
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_tables_left.php');
            $result = pg_user_tables_gone_answer($_POST, (int) $viewer['id'], (string) ($_SESSION['sessionusername'] ?? ''));
            $result['ok'] ? $liveform->add_notice(h($result['text'])) : $liveform->add_error(h($result['text']));
            break;

        case 'table_restore':
            // A table of the person's own back from the bin, whole.
            $binned = ws_wtable_binned((int) ($_POST['wt_table'] ?? 0));
            $result = ws_wtable_restore($viewer, $binned);

            if ($result['ok']) {
                log_activity(lang(array('string' => 'workspace table ({var:1}) was restored', 'vars' => $binned['name'])), (string) ($_SESSION['sessionusername'] ?? ''));
                $liveform->add_notice(h(lang(array('string' => 'The table {var:1} was restored.', 'vars' => $binned['name']))));
                $back = $self_url . '?id=' . (int) $binned['id'];
            } else {
                $refused($result);
                $back = $self_url . '?view=deleted';
            }

            break;

        case 'column_create':
        case 'column_update':
            $column = ($action === 'column_update') ? ws_wtable_column((int) ($table['id'] ?? 0), (int) ($_POST['wt_column'] ?? 0)) : null;
            $type = $column ? $column['type'] : $field('type');
            $input = array(
                'name'    => $field('name'),
                'options' => ws_wtable_screen_options_from_form(
                    $type,
                    (isset($_POST['options']) && is_array($_POST['options'])) ? $_POST['options'] : array(),
                    $column,
                    ($column && ($type === 'status')) ? ws_wtable_column_held_values((int) $table['id'], (int) $column['id']) : array()
                ),
            );

            if ($column) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype_flows.php');
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_choices.php');

                $result = ws_wtable_column_update($viewer, $table, $column, $input + ws_wtable_retype_flows_input($field('flows_seen'))
                    + array('choice_targets' => ws_wtable_choice_targets_input($_POST['choice_targets'] ?? null)));
            } else {
                $result = ws_wtable_column_create($viewer, $table, $input + array('type' => $type));
            }

            $result['ok'] ? $liveform->add_notice(h(ws_wtable_screen_column_saved_text($result))) : $refused($result);

            // The Columns drawer covers the head that says it was not saved:
            // the reason stands under the column too, with the cells fewer
            // decimals would cut, as a type change lists them.
            if (!$result['ok'] && $table) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype_flows.php');

                $_SESSION['software']['ws_wtable_retype'] = ws_wtable_screen_column_refused($table, $column, $result)
                    + array('flows' => ws_wtable_retype_flows_state($result, $_POST));
                $_SESSION['software']['ws_wtable_typed'] = ws_wtable_screen_typed($_POST, $result, true);
            }

            $back .= '#ws-wt-columns';
            break;

        case 'column_retype':
            $column = ws_wtable_column((int) ($table['id'] ?? 0), (int) ($_POST['wt_column'] ?? 0));
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype_flows.php');

            $result = ws_wtable_column_retype($viewer, $table, $column, ws_wtable_screen_retype_input($field('to'), $field('decimals'), (array) $column)
                + ws_wtable_retype_flows_input($field('flows_seen')));

            if ($result['ok']) {
                $liveform->add_notice(h(lang('The column\'s type was changed.')));
            } else {
                $refused($result);

                // The reason, and the cells that do not convert, stand under
                // the column.
                if ($table && $column) {
                    $_SESSION['software']['ws_wtable_retype'] = ws_wtable_screen_column_refused($table, $column, $result)
                    + array('flows' => ws_wtable_retype_flows_state($result, $_POST));
                }
            }

            $back .= '#ws-wt-columns';
            break;

        case 'column_delete':
            $column = ws_wtable_column((int) ($table['id'] ?? 0), (int) ($_POST['wt_column'] ?? 0));
            $result = ws_wtable_column_delete($viewer, $table, $column);
            $result['ok'] ? $liveform->add_notice(h(lang('The column was deleted.'))) : $refused($result);
            // Deleted from its head in the grid: back to the rows.
            $back .= ($field('target') === 'rows') ? $back_qs . '#ws-wt-rows' : '#ws-wt-columns';
            break;

        case 'column_move':
            // Move left or right from the column's head: its new place.
            $column = ws_wtable_column((int) ($table['id'] ?? 0), (int) ($_POST['wt_column'] ?? 0));
            $result = ws_wtable_column_move($viewer, $table, $column, array('position' => $field('position')));
            $result['ok'] ? $liveform->add_notice(h(lang('The column was moved.'))) : $refused($result);
            $back .= $back_qs . '#ws-wt-rows';
            break;

        case 'row_move':
            // Move up or down from the row's menu, or the row dragged by
            // its handle: its new place, back to the page it was on.
            $row = ws_wtable_row((int) ($table['id'] ?? 0), (int) ($_POST['wt_row'] ?? 0));
            $result = ws_wtable_row_move($viewer, $table, $row, array('position' => $field('position')));
            $result['ok'] ? $liveform->add_notice(h(lang('The row was moved.'))) : $refused($result);
            $back .= ws_wtable_screen_after_qs((int) $field('after'), (int) $field('after_id')) . ($result['ok'] ? '#ws-wt-row-' . (int) $row['id'] : '#ws-wt-rows');
            break;

        case 'row_save':
            $columns = $table ? ws_wtable_columns((int) $table['id']) : array();
            $row = ((int) ($_POST['wt_row'] ?? 0) > 0) ? ws_wtable_row((int) ($table['id'] ?? 0), (int) $_POST['wt_row']) : null;
            $typed = (isset($_POST['cell']) && is_array($_POST['cell'])) ? $_POST['cell'] : array();
            // The fields as they were drawn: what the person changed.
            $was = (isset($_POST['cell_was']) && is_array($_POST['cell_was'])) ? $_POST['cell_was'] : null;
            $cells = array();
            $values = array();

            foreach ($columns as $id => $column) {
                // A row link the form could not offer (a table the person
                // does not read) is not sent, and the row keeps it.
                if (!ws_wtable_type_stores($column['type']) || (($column['type'] === 'row') && !array_key_exists($id, $typed))) {
                    continue;
                }

                $raw = $typed[$id] ?? '';
                $values[$id] = is_string($raw) ? mb_substr($raw, 0, 20000) : '';
                $cells[$id] = ws_wtable_screen_cell_from_form($column, $raw);
            }

            if ($row) {
                $result = ws_wtable_grid_row_save($viewer, $table, $row, array('cells' => $cells, 'revision' => $field('revision')), $columns, $values, $was);
            } elseif ((int) ($_POST['wt_row'] ?? 0) > 0) {
                $result = ws_wtable_refusal('not_found', '', 404);
            } else {
                $result = ws_wtable_row_create($viewer, $table, array('cells' => $cells));
            }

            if ($result['ok']) {
                $liveform->add_notice(h($row ? lang('The row was saved.') : lang('The row was added.')));
                $back .= $back_qs . '#ws-wt-rows';
            } else {
                $refused($result);

                // What was typed comes back into the form with each refused
                // cell named, unless the row is gone.
                if ($result['error'] !== 'not_found') {
                    // On a row there already only what the person changed:
                    // the other fields show the row as it is now.
                    if ($row && ($was !== null)) {
                        $values = array_intersect_key($values, array_flip(ws_wtable_grid_cells_onto($columns, array(), $was, $values)['changed']));
                    }

                    $_SESSION['software']['ws_wtable_row'] = array(
                        'table'  => (int) $table['id'],
                        'row'    => $row ? (int) $row['id'] : 0,
                        'values' => (($result['error'] === 'changed_meanwhile') && ($was === null)) ? null : $values,
                        'errors' => (array) ($result['errors'] ?? array()),
                        'text'   => ws_wtable_screen_refusal_text($result),
                        'clash'  => (array) ($result['clash'] ?? array()),
                    );
                    $back = $table_url . $back_qs . ($row ? '&row=' . (int) $row['id'] : '') . '#ws-wt-row-form';
                }
            }

            break;

        case 'row_delete':
            $row = ws_wtable_row((int) ($table['id'] ?? 0), (int) ($_POST['wt_row'] ?? 0));
            $result = ws_wtable_row_delete($viewer, $table, $row, array('revision' => $field('revision')));
            $result['ok'] ? $liveform->add_notice(h(lang('The row was deleted.'))) : $refused($result);
            $back .= $back_qs . '#ws-wt-rows';
            break;

        case 'row_restore':
            // A row back from the table's bin, at the end of the table.
            $bin = ws_wtable_bin_row((int) ($table['id'] ?? 0), (int) ($_POST['wt_bin'] ?? 0));
            $result = ws_wtable_row_restore($viewer, $table, $bin);

            if (!$result['ok']) {
                $refused($result);
                $back .= '#ws-wt-deleted-rows';
                break;
            }

            $liveform->add_notice(h($result['id_changed']
                ? lang('The row was restored under a new number: the links other rows had to it were not restored.')
                : lang('The row was restored at the end of the table.')));
            $back .= '#ws-wt-row-' . (int) $result['row_id'];
            break;

        case 'bin_row_delete':
            $bin = ws_wtable_bin_row((int) ($table['id'] ?? 0), (int) ($_POST['wt_bin'] ?? 0));
            $result = ws_wtable_bin_row_delete($viewer, $table, $bin);
            $result['ok'] ? $liveform->add_notice(h(lang('The row was deleted for good.'))) : $refused($result);
            $back .= '#ws-wt-deleted-rows';
            break;

        case 'share_set':
            $target = explode(':', $field('target'), 2);
            $result = ws_wtable_share_set($viewer, $table, array(
                'target_type' => $target[0],
                'target_id'   => $target[1] ?? '',
                'level'       => $field('level'),
            ));
            $result['ok'] ? $liveform->add_notice(h(lang('The table was shared.'))) : $refused($result);
            $back .= ($result['ok'] ? '&said=shared' : '') . '#ws-wt-shares';
            break;

        case 'share_remove':
            $result = ws_wtable_share_remove($viewer, $table, (int) ($_POST['wt_share'] ?? 0));
            $result['ok'] ? $liveform->add_notice(h(lang('The share was taken back.'))) : $refused($result);
            $back .= ($result['ok'] ? '&said=share_removed' : '') . '#ws-wt-shares';
            break;

        case 'site_save':
            // The Share window's Site access tab: who on the site may view,
            // add, update and delete, and the rules of its columns.
            $stored = pg_data_site_rules_read(($table && pg_data_site_ready()) ? ($table['site_rules'] ?? null) : null);
            $result = ws_wtable_site_save($viewer, $table, array('revision' => $field('revision')) + pg_data_site_form_read($_POST, $stored));

            if ($result['ok']) {
                $liveform->add_notice(h(lang('The site access was saved.')));
            } else {
                $liveform->add_error(h(isset($result['message']) ? (string) $result['message'] : ws_wtable_screen_refusal_text($result)));
            }

            // A refusal is said in the tab too, where the window hides the
            // head's state: the problem's key, read back into its sentence;
            // any other refusal (a stale revision) by its code.
            if (($result['error'] ?? '') === 'site_invalid') {
                $back .= '&site_problem=' . rawurlencode((string) $result['field']);
            } elseif (!$result['ok']) {
                $back .= '&site_refused=' . rawurlencode((string) ($result['error'] ?? ''));
            }
            // A save that went through is said in the window too, which
            // stays open on its tab and covers the head's toast.
            $back .= $result['ok'] ? '&said=site_saved' : '';
            $back .= '#ws-wt-site-access';
            break;

        case 'table_home':
            // The table moved into a channel, to another one, or out of its
            // channel to the person's own tables (wtable_channel.php).
            $result = ws_wtable_home_set($viewer, $table, $field('channel'));

            if (!$result['ok']) {
                $liveform->add_error(h(ws_wtable_home_refusal_text($result, !ws_wtable_home_is_own($field('channel')))));
            } elseif ($result['changed']) {
                $liveform->add_notice(h(($result['channel_id'] > 0)
                    ? lang(array('string' => 'The table now belongs to the channel {var:1}.', 'vars' => (string) (ws_wtable_home_channel($result['channel_id'])['name'] ?? '')))
                    : lang('The table is now your own.')));
            }

            $back .= '#ws-wt-home';
            break;

        case 'card_post':
            // A channel's table that has no card posts one in its channel
            // (wtable_card.php); the screen stays on the table.
            $result = ws_wtable_card_post($viewer, $table);
            $result['ok']
                ? $liveform->add_notice(h(lang('The table\'s card was posted in its channel.')))
                : $liveform->add_error(h(ws_wtable_card_refusal_text($result)));
            break;

        case 'import_read':
            // A file read and kept, its columns shown for confirmation. With
            // message, the sheet of a channel's file its preview window
            // showed ("Save as data"): a new table then belongs to that
            // channel, and encoding is the character set picked above a
            // .csv's sheet.
            $file = $_FILES['file'] ?? null;
            $message_id = (int) $field('message');
            $append = ($table !== null);
            $back = $append ? $table_url . '&import=1#ws-wt-import' : $self_url . '?import=1#ws-wt-import';

            if ($append && !ws_wtable_may(ws_wtable_access($viewer, $table), 'write')) {
                $refused(ws_wtable_refusal('not_found', '', 404));
                $back = $self_url;
            } elseif (($message_id <= 0) && (($upload_refusal = pg_upload_file_refusal($file, pg_upload_limits()['file_max'])) !== '')) {
                $liveform->add_error(h($upload_refusal));
                $back = $append ? $table_url : $self_url;
            } elseif (($message_id <= 0) && (!is_array($file) || !is_string($file['tmp_name'] ?? null) || ((int) ($file['error'] ?? 1) !== UPLOAD_ERR_OK) || !is_uploaded_file($file['tmp_name']))) {
                $liveform->add_error(h(lang('Choose a file to import.')));
                $back = $append ? $table_url : $self_url;
            } else {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

                $read = ($message_id > 0)
                    ? ws_wtable_import_message_read($viewer, $message_id, (int) $field('sheet'), ws_wtable_limits()['rows'] + 1, $field('encoding'))
                    : ws_wtable_import_file_table($file['tmp_name'], pg_basename((string) $file['name']), ws_wtable_limits()['rows'] + 1, 0, pg_csv_set_posted()) + array('name' => pg_basename((string) $file['name']), 'channel_id' => 0);

                // The form comes back open, with the reason and the character
                // set still chosen.
                if (!$read['ok'] && ($message_id <= 0)) {
                    $liveform->assign_field_value('encoding', pg_csv_set_posted());
                    $liveform->assign_field_value('import_refused', $read['error']);
                }

                if (!$read['ok']) {
                    $liveform->add_error(h($read['error']));
                    $back = $append ? $table_url : $self_url;
                } elseif (count($read['table']) < 2) {
                    $liveform->add_error(h(lang('The file has a header row but no rows under it.')));
                    $back = $append ? $table_url : $self_url;
                } elseif (count($read['table'][0]) > ws_wtable_limits()['columns']) {
                    $refused(ws_wtable_refusal('too_many_columns', '', 409));
                    $back = $append ? $table_url : $self_url;
                } elseif (!ws_wtable_import_keep($read, $read['name'], $append ? (int) $table['id'] : 0, false, $append ? 0 : $read['channel_id'])) {
                    $liveform->add_error(h(lang('The file could not be read.')));
                    $back = $append ? $table_url : $self_url;
                }
            }

            break;

        case 'import_note':
            // One table of a note the person may read, kept like a file.
            $append = ($table !== null);
            $fallback = $append ? $table_url : $self_url;
            $back = $append ? $table_url . '&import=1#ws-wt-import' : $self_url . '?import=1#ws-wt-import';
            $chosen = preg_match('/^([0-9]+):([0-9]+)$/', $field('note'), $match) ? $match : null;

            if ($append && !ws_wtable_may(ws_wtable_access($viewer, $table), 'write')) {
                $refused(ws_wtable_refusal('not_found', '', 404));
                $back = $self_url;
                break;
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

            $read = $chosen ? ws_wtable_import_note_read($viewer, (int) $chosen[1], (int) $chosen[2], ws_wtable_limits()['rows'] + 1) : null;

            if (!$read) {
                $liveform->add_error(h(lang('Choose a note table to import.')));
                $back = $fallback;
            } elseif (!$read['ok']) {
                $liveform->add_error(h($read['error']));
                $back = $fallback;
            } elseif (count($read['table']) < 2) {
                $liveform->add_error(h(lang('The table has a header row but no rows under it.')));
                $back = $fallback;
            } elseif (!ws_wtable_import_keep($read, $read['name'], $append ? (int) $table['id'] : 0, true)) {
                $liveform->add_error(h(lang('The table could not be read.')));
                $back = $fallback;
            }

            break;

        case 'import_write':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

            $kept = ws_wtable_import_kept();
            $chosen = function ($name) {
                return (isset($_POST[$name]) && is_array($_POST[$name])) ? $_POST[$name] : array();
            };

            // One file is kept at a time: a form drawn before another tab
            // read its own file would fill its table with that one's rows.
            if (!$kept || ($kept['table'] !== ($table ? (int) $table['id'] : 0)) || !ws_wtable_import_form_is_for($_SESSION['software']['ws_wtable_import'] ?? null, $_POST['wt_kept'] ?? '')) {
                $liveform->add_error(h(lang('The file is no longer at hand: choose it again.')));
                $back = $table ? $table_url : $self_url;
                break;
            }

            pg_time_limit(300);

            if ($table) {
                // Rows added: each file column into the table column chosen.
                $columns = ws_wtable_columns((int) $table['id']);
                $map = array();

                foreach ($chosen('col_map') as $index => $column_id) {
                    $column_id = (int) (is_string($column_id) ? $column_id : 0);

                    if (isset($kept['names'][(int) $index], $columns[$column_id]) && ws_wtable_type_stores($columns[$column_id]['type']) && !in_array($column_id, $map, true)) {
                        $map[(int) $index] = $column_id;
                    }
                }

                $checked = empty($map) ? null : ws_wtable_import_check($viewer, $table, $kept, array('map' => $map));

                if (!$checked || !$checked['ok']) {
                    $liveform->add_error(h($checked ? ws_wtable_screen_error_text($checked['error']) : lang('Choose at least one column to fill.')));
                    $_SESSION['software']['ws_wtable_typed'] = ws_wtable_screen_typed($_POST, $checked ? $checked : array(), !$checked);
                    $back = $table_url . '&import=1#ws-wt-import';
                    break;
                }

                $result = array('ok' => true, 'table_id' => (int) $table['id'], 'report' => ws_wtable_import_rows($viewer, $table, $kept['rows'], $map));
            } else {
                // A new table: each kept file column in the type chosen.
                $plan = array();
                $offered = ws_wtable_import_suggest($kept['names'], $kept['rows']);
                $names = $chosen('col_name');
                $types = $chosen('col_type');

                foreach ($chosen('col_keep') as $index => $keep) {
                    if (($keep === '1') && isset($kept['names'][(int) $index])) {
                        $name = (isset($names[$index]) && is_string($names[$index]) && (trim($names[$index]) !== '')) ? trim($names[$index]) : $kept['names'][(int) $index];
                        $type = (isset($types[$index]) && is_string($types[$index])) ? $types[$index] : 'text';
                        $plan[] = array('index' => (int) $index, 'name' => $name, 'type' => $type, 'currency' => $offered[(int) $index]['currency']);
                    }
                }

                $checked = empty($plan) ? null : ws_wtable_import_check($viewer, null, $kept, array('name' => $field('name'), 'plan' => $plan));

                if (!$checked || !$checked['ok']) {
                    $liveform->add_error(h($checked ? (isset($checked['column']) ? $checked['column'] . ': ' : '') . ws_wtable_screen_error_text($checked['error']) : lang('Choose at least one column to fill.')));
                    $_SESSION['software']['ws_wtable_typed'] = ws_wtable_screen_typed($_POST, $checked ? $checked : array(), !$checked);
                    $back = $self_url . '?import=1#ws-wt-import';
                    break;
                }

                $result = ws_wtable_import_create($viewer, $field('name'), $plan, $kept['rows'], $workspace_on ? $kept['channel'] : 0);

                if (!$result['ok']) {
                    $liveform->add_error(h((isset($result['column']) ? $result['column'] . ': ' : '') . ws_wtable_screen_error_text($result['error'])));
                    $_SESSION['software']['ws_wtable_typed'] = ws_wtable_screen_typed($_POST, $result);
                    $back = $self_url . '?import=1#ws-wt-import';
                    break;
                }
            }

            ws_wtable_import_drop();
            $_SESSION['software']['ws_wtable_import_report'] = array('table' => (int) $result['table_id'], 'more' => $kept['more']) + $result['report'];
            $liveform->add_notice(h(ws_wtable_import_report_text($result['report'])));
            $back = $self_url . '?id=' . (int) $result['table_id'] . '#ws-wt-import-report';
            break;

        case 'import_cancel':
            // The file of another tab stays for that tab.
            if (ws_wtable_import_form_is_for($_SESSION['software']['ws_wtable_import'] ?? null, $_POST['wt_kept'] ?? '')) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

                ws_wtable_import_drop();
            }

            $back = $table ? $table_url : $self_url;
            break;

        case 'flow_from_table':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_flow.php');

            // The rows compiled once into a new draft flow of the person's,
            // opened on the canvas; what the rows could not give is told here.
            $result = ws_wtable_flow_create($viewer, $table, (isset($_POST['flow_map']) && is_array($_POST['flow_map'])) ? $_POST['flow_map'] : array());

            if (!$result['ok']) {
                $liveform->add_error(h($result['error']));
                break;
            }

            $flow_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace_flows.php?flow=' . (int) $result['flow_id'];
            $notes = ws_wtable_flow_notes($result['compiled']);

            if (empty($notes)) {
                $back = $flow_url;
                break;
            }

            $liveform->add_notice(h(lang('A draft flow was made from the rows.')) . ' ' . h(implode(' ', $notes))
                . ' <a href="' . h($flow_url) . '">' . h(lang('Open the draft flow')) . '</a>');
            break;

        case 'row_status':
            // A card moved on the board: the status cell alone, on the
            // revision the card was drawn with, answered in JSON.
            $columns = $table ? ws_wtable_columns((int) $table['id']) : array();
            $status_id = (int) ($_POST['wt_column'] ?? 0);
            $row = ws_wtable_row((int) ($table['id'] ?? 0), (int) ($_POST['wt_row'] ?? 0));

            if (!isset(ws_wtable_board_status_columns($columns)[$status_id])) {
                $result = ws_wtable_refusal('not_found', '', 404);
            } elseif (!$row) {
                $result = ws_wtable_refusal('not_found', '', 404);
            } else {
                $result = ws_wtable_row_update($viewer, $table, $row, ws_wtable_board_move_input($status_id, $field('value'), $field('revision')));
            }

            header('Content-Type: application/json; charset=utf-8');
            echo pg_json_encode_answer($result['ok']
                ? array('ok' => true, 'message' => lang('The row was saved.'))
                : array('ok' => false, 'message' => ws_wtable_screen_error_text($result['error'])));
            exit;

        case 'row_cell':
            // One cell changed in the grid, on the revision its row was
            // drawn with (another cell somebody wrote meanwhile stays),
            // answered in JSON with the row's cells as they are
            // now (a formula or a lookup may follow the cell), also when
            // somebody changed the row meanwhile.
            $columns = $table ? ws_wtable_columns((int) $table['id']) : array();
            $column_id = (int) ($_POST['wt_column'] ?? 0);
            $row = ws_wtable_row((int) ($table['id'] ?? 0), (int) ($_POST['wt_row'] ?? 0));
            $change = isset($columns[(string) $column_id]) ? ws_wtable_grid_cell_change($column_id, $columns[(string) $column_id], $field('value'), $field('revision')) : null;
            $was = is_string($_POST['was'] ?? null) ? array((string) $column_id => $_POST['was']) : null;
            $result = ($change && $row) ? ws_wtable_grid_row_save($viewer, $table, $row, $change, $columns, array((string) $column_id => (string) $field('value')), $was) : ws_wtable_refusal('not_found', '', 404);
            $answer = array(
                'ok'      => (bool) $result['ok'],
                'error'   => (string) $result['error'],
                'message' => $result['ok'] ? lang('The cell was saved.') : ws_wtable_grid_cell_refusal_text($result, $column_id),
            );
            // Saved, or changed by somebody meanwhile: the row as it is now.
            $now = ($result['ok'] || ($result['error'] === 'changed_meanwhile')) ? ws_wtable_row((int) $table['id'], (int) $row['id']) : null;

            if ($now) {
                $read = ws_wtable_joined_fill($viewer, $columns, array(ws_wtable_row_out($now, $columns)));
                $lookup_targets = ws_wtable_joined_targets($viewer, $columns);
                $person_ids = ws_wtable_lookup_person_ids($lookup_targets, $read);
                $shapes = array();

                foreach ($columns as $id => $column) {
                    if (($column['type'] === 'person') && !empty($read[0]['cells'][$id])) {
                        $person_ids[] = (int) $read[0]['cells'][$id];
                    }

                    $joined = ws_wtable_joined_type($column['type']);
                    $shapes[(string) $id] = ws_wtable_grid_shape($joined ? (string) ($lookup_targets[(string) $id]['type'] ?? '') : $column['type'], $joined ? array() : (array) $column['options']);
                }

                $people = ws_wtable_people_with_lookups(ws_wtable_people_with_links(empty($person_ids) ? array() : ws_people(array_unique($person_ids)),
                    ws_wtable_link_texts($viewer, $columns, $read)), $lookup_targets);
                $people = ws_wtable_people_with_records($people, ws_wtable_record_names($viewer, $columns, $read));
                $answer['revision'] = (int) $read[0]['revision'];
                $answer['cells'] = (object) ws_wtable_grid_row_cells($columns, $shapes, $read[0], $people, true);

                // The totals lines under the grid, when it has them.
                $shown = ws_wtable_grid_shown_ids($field('shown'));

                if (!empty($shown)) {
                    $answer['totals'] = ws_wtable_grid_saved_totals((int) $table['id'], $columns, $shown, $back_qs);
                }
            }

            // A figure the column rounded: what was kept, told under the cell.
            $rounded = $answer['ok'] ? ws_wtable_screen_rounded_text(array_intersect_key($columns, array($column_id => true)), array($column_id => $field('value')), false) : '';

            if ($rounded !== '') {
                $answer['message'] = $rounded;
                $answer['rounded'] = true;
            }

            header('Content-Type: application/json; charset=utf-8');
            echo pg_json_encode_answer($answer);
            exit;

        default:
            $back = $self_url;
    }

    // A row saved with a figure its column rounded: what was kept. A
    // warning, as the head tells a save's notice by its state alone.
    if (($action === 'row_save') && $result['ok']) {
        $rounded = ws_wtable_screen_rounded_text($columns, $typed);

        if ($rounded !== '') {
            $liveform->add_warning(h($rounded));
        }
    }

    go($back);

}

/* ---------------------------------------------------------------------------
   Reads
   --------------------------------------------------------------------------- */

$state = (isset($_SESSION['software']['ws_wtable_row']) && is_array($_SESSION['software']['ws_wtable_row'])) ? $_SESSION['software']['ws_wtable_row'] : null;

unset($_SESSION['software']['ws_wtable_row']);

$retype_state = (isset($_SESSION['software']['ws_wtable_retype']) && is_array($_SESSION['software']['ws_wtable_retype'])) ? $_SESSION['software']['ws_wtable_retype'] : null;

unset($_SESSION['software']['ws_wtable_retype']);

$typed_state = (isset($_SESSION['software']['ws_wtable_typed']) && is_array($_SESSION['software']['ws_wtable_typed'])) ? $_SESSION['software']['ws_wtable_typed'] : null;

unset($_SESSION['software']['ws_wtable_typed']);

$table_id = (is_string($_GET['id'] ?? null) && ((int) $_GET['id'] > 0)) ? (int) $_GET['id'] : 0;
$table = ($table_id > 0) ? ws_wtable_for($viewer, $table_id) : null;

if (($table_id > 0) && !$table) {
    output_error(h(lang('That table could not be found.')) . ' <a href="' . h($self_url) . '">' . h(lang('Back')) . '</a>');
}

// The board's cards, read by the board component.
if ($table && (($_GET['board_json'] ?? '') === '1')) {
    $columns = ws_wtable_columns((int) $table['id']);
    $status_id = ws_wtable_board_column_id($columns, $_GET['by'] ?? 0);
    $rows = array();

    if ($status_id > 0) {
        // The query bar's filter and sort, as the table view reads them: the
        // board shows only the rows the filter keeps, a column's cards in
        // the sort's order.
        $team_names = array();

        foreach (ws_team_members() as $person) {
            $team_names[(int) $person['id']] = array('name' => (string) $person['name']);
        }

        $board_query = ws_wtable_query_from_screen($columns, ws_wtable_query_from_get($_GET), $team_names, defined('DATE_FORMAT') ? (string) DATE_FORMAT : '');
        $rows = ws_wtable_joined_fill($viewer, $columns, ws_wtable_board_rows($columns, ws_wtable_rows((int) $table['id'], $columns), $board_query));
    }

    $lookup_targets = ws_wtable_joined_targets($viewer, $columns);
    $person_ids = ws_wtable_lookup_person_ids($lookup_targets, $rows);

    foreach ($rows as $row) {
        foreach ($columns as $column_id => $column) {
            if (($column['type'] === 'person') && !empty($row['cells'][$column_id])) {
                $person_ids[] = (int) $row['cells'][$column_id];
            }
        }
    }

    $people = ws_wtable_people_with_lookups(ws_wtable_people_with_links(empty($person_ids) ? array() : ws_people(array_unique($person_ids)), ws_wtable_link_texts($viewer, $columns, $rows)), $lookup_targets);
    $people = ws_wtable_people_with_records($people, ws_wtable_record_names($viewer, $columns, $rows));
    $board = ws_wtable_board($columns, $rows, $status_id, $people, ws_wtable_may($table['access'], 'write'), (($_GET['all'] ?? '') === '1'));

    header('Content-Type: application/json; charset=utf-8');
    echo pg_json_encode_answer($board);
    exit;
}

// The table as a download, an Excel workbook or a CSV file: every row in
// the table's order, or with the screen's query (the Download entries that
// keep the filter) the rows it keeps in its order; a query that does not
// fit is left out, as the screen then shows every row. Viewing the table is
// enough, as the screen shows the same cells.
if ($table && in_array($_GET['download'] ?? '', ws_wtable_export_formats(), true)) {
    $format = (string) $_GET['download'];
    $team_names = array();

    foreach (ws_team_members() as $person) {
        $team_names[(int) $person['id']] = array('name' => (string) $person['name']);
    }

    $export_columns = ws_wtable_columns((int) $table['id']);
    $export_query = ws_wtable_query_from_screen($export_columns, ws_wtable_query_from_get($_GET), $team_names, defined('DATE_FORMAT') ? (string) DATE_FORMAT : '');

    if (ws_wtable_query_active($export_query) && (ws_wtable_query_refusal($export_columns, $export_query) !== '')) {
        $export_query = ws_wtable_query(array());
    }

    $path = ws_wtable_export_write($viewer, $table, $format, $export_query);

    if ($path === false) {
        output_error(h(lang('The file could not be written. Check that data/temp is writable.')) . ' <a href="' . h($self_url . '?id=' . (int) $table['id']) . '">' . h(lang('Back')) . '</a>');
    }

    header(($format === 'csv') ? 'Content-Type: text/csv; charset=utf-8' : 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . ws_wtable_export_file_name((string) $table['name'], (int) $table['id'], $format) . '"');
    header('Content-Length: ' . (int) filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    @unlink($path);
    exit;
}

// The Data screen opened: what its cell in the tools dock counts (a table
// shared with the person) is read (notice_places.php), before the list's
// data is written with the page.
ws_notice_tool_read($viewer, 'wtables');

$types = ws_wtable_column_types();
$board_script = '';
$grid_script = '';
$list_script = '';
$levels = ws_wtable_share_levels();
$access_labels = array('owner' => lang('Yours'), 'edit' => lang('Can edit'), 'view' => lang('Can view'));

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

// A file brought in: the form that uploads it, the confirmation of what
// it becomes, and the report of the rows refused.
$kept = ((($_GET['import'] ?? '') === '1') && ($table === null || ws_wtable_may($table['access'], 'write'))) ? ws_wtable_import_kept() : null;
$kept = ($kept && ($kept['table'] === ($table ? (int) $table['id'] : 0))) ? $kept : null;
$report = $_SESSION['software']['ws_wtable_import_report'] ?? null;
$report = (is_array($report) && $table && ((int) $report['table'] === (int) $table['id'])) ? $report : null;

if ($report) {
    unset($_SESSION['software']['ws_wtable_import_report']);
}

$import_upload = function ($table_id, $intro) use ($self_url, $liveform) {
    $refused_text = (string) $liveform->get_field_value('import_refused');

    return '
                    <form method="post" action="' . h($self_url) . '" class="disable_shortcut" enctype="multipart/form-data">
                        ' . get_token_field() . '
                        <input type="hidden" name="wt_action" value="import_read">
                        <input type="hidden" name="wt_table" value="' . (int) $table_id . '">
                        <p class="small fg-secondary">' . h($intro) . '</p>
                        <div class="mb-3">
                            <label class="pg-field-label" for="ws_wt_import_file">' . h(lang('File')) . '</label>
                            <input type="file" class="pg-input pg-input-sm" name="file" id="ws_wt_import_file" accept=".csv,.xlsx,.xlsm,.xls,.ods"' . (($refused_text !== '') ? ' aria-invalid="true" aria-describedby="ws_wt_import_refused"' : '') . ' required>
                            ' . (($refused_text !== '') ? '<div class="pg-field-help pg-field-error" id="ws_wt_import_refused">' . h($refused_text) . '</div>' : '') . '
                            ' . pg_upload_limit_hint() . '
                        </div>
                        ' . pg_csv_set_field($liveform->get_field_value('encoding'), false, true) . '
                        <button type="submit" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Read the file')) . '</button>
                    </form>' . (($refused_text !== '') ? '
                    <script>
                        // A refused file: the window its form stands in opens again.
                        window.addEventListener("load", function () {
                            var box = document.getElementById("ws_wt_import_refused").closest("dialog");
                            if (box && window.pgUI) { window.pgUI[box.classList.contains("drawer") ? "drawer" : "dialog"].show(box); }
                        });
                    </script>' : '');
};

// A note's table brought in the same way: one choice per table. Every note
// of the person is read for it, so the window that holds it asks for it when
// it first opens (?wt_later=notes, ws_wtable_screen_later_html()).
$import_note = function ($table_id, $intro) use ($self_url, $viewer) {
    $note_choices = ws_wtable_import_note_choices($viewer);

    if (empty($note_choices)) {
        return '<p class="small fg-secondary mb-0">' . h(lang('None of your notes holds a table yet.')) . '</p>';
    }

    $options = '';

    foreach ($note_choices as $choice) {
        $options .= '<option value="' . (int) $choice['note'] . ':' . (int) $choice['block'] . '">' . h($choice['label']) . '</option>';
    }

    return '
                    <form method="post" action="' . h($self_url) . '" class="disable_shortcut">
                        ' . get_token_field() . '
                        <input type="hidden" name="wt_action" value="import_note">
                        <input type="hidden" name="wt_table" value="' . (int) $table_id . '">
                        <p class="small fg-secondary">' . h($intro) . '</p>
                        <div class="mb-3">
                            <label class="pg-field-label" for="ws_wt_import_note">' . h(lang('Note table')) . '</label>
                            <select class="pg-input pg-input-sm" name="note" id="ws_wt_import_note" required>' . $options . '</select>
                        </div>
                        <button type="submit" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Read the table')) . '</button>
                    </form>';
};

$import_note_intro = $table
    ? lang('A table in one of your notes whose first row names the columns: each fills the column of its name. The note stays as it is.')
    : lang('A table in one of your notes: its first row names the columns. The note stays as it is.');
$import_note_later = ws_wtable_screen_later_html($self_url . '?' . ($table ? 'id=' . (int) $table['id'] . '&' : '') . 'wt_later=notes');

if (($_GET['wt_later'] ?? '') === 'notes') {
    // Notes are the Workspace's, and rows come in by whoever may write them.
    $later_ok = $workspace_on && (!$table || ws_wtable_may($table['access'], 'write'));

    header('Content-Type: application/json; charset=utf-8');
    echo pg_json_encode_answer(array('ok' => $later_ok, 'html' => $later_ok ? $import_note($table ? (int) $table['id'] : 0, $import_note_intro) : ''));
    exit;
}

$import_card = '';

if ($kept) {
    $kept_key = ws_wtable_import_form_key($_SESSION['software']['ws_wtable_import'] ?? null);
    $columns_now = $table ? ws_wtable_columns((int) $table['id']) : array();
    $match = ws_wtable_import_match($kept['names'], $columns_now);
    $offered = $table ? array() : ws_wtable_import_suggest($kept['names'], $kept['rows']);
    $type_labels = ws_wtable_column_types();
    $lines = '';
    // Whether a column reads dates as the form is drawn; the choices that
    // would make one do so carry data-ws-wt-date, for the screen's script.
    $reads_dates = false;

    foreach ($kept['names'] as $index => $name) {
        $values = array();

        foreach ($kept['rows'] as $row) {
            $values[] = (string) ($row[$index] ?? '');
        }

        $sample = array_slice(array_values(array_filter($values, 'strlen')), 0, 3);
        $sample_text = implode(' · ', array_map(function ($value) {
            return mb_strimwidth($value, 0, 40, '…');
        }, $sample));

        if ($table) {
            $choices = '<option value="0">' . h(lang('(not imported)')) . '</option>';

            foreach ($columns_now as $column_id => $column) {
                if (ws_wtable_type_stores($column['type'])) {
                    $picked = (($match['map'][$index] ?? 0) === (int) $column_id);
                    $dates = ws_wtable_import_reads_dates($column['type'], $values);
                    $reads_dates = $reads_dates || ($picked && $dates);
                    $choices .= '<option value="' . (int) $column_id . '"' . ($picked ? ' selected' : '') . ($dates ? ' data-ws-wt-date' : '') . '>' . h($column['name']) . '</option>';
                }
            }

            $lines .= '<tr><td class="fw-semibold">' . h($name) . '</td>'
                . '<td><select class="pg-input pg-input-sm" name="col_map[' . (int) $index . ']" aria-label="' . h(lang(array('string' => 'Column for {var:1}', 'vars' => $name))) . '">' . $choices . '</select>'
                . (isset($match['reasons'][$index]) ? '<div class="pg-field-help">' . h(ws_wtable_import_reason_text($match['reasons'][$index])) . '</div>' : '') . '</td>'
                . '<td class="small fg-secondary">' . h($sample_text) . '</td></tr>';
        } else {
            $guess = $offered[$index];
            $types_list = '';

            foreach (ws_wtable_import_types() as $type) {
                $picked = ($type === $guess['type']);
                $dates = ws_wtable_import_reads_dates($type, $values);
                $reads_dates = $reads_dates || ($picked && $dates);
                $types_list .= '<option value="' . h($type) . '"' . ($picked ? ' selected' : '') . ($dates ? ' data-ws-wt-date' : '') . '>' . h($type_labels[$type] ?? $type) . '</option>';
            }

            $lines .= '<tr><td><input class="check" type="checkbox" name="col_keep[' . (int) $index . ']" value="1" checked aria-label="' . h(lang(array('string' => 'Import {var:1}', 'vars' => $name))) . '"></td>'
                . '<td><input type="text" class="pg-input pg-input-sm" style="min-width: 9rem;" name="col_name[' . (int) $index . ']" value="' . h($guess['name']) . '" maxlength="' . (int) ws_wtable_limits()['name'] . '" aria-label="' . h(lang('Name')) . '"></td>'
                . '<td><select class="pg-input pg-input-sm" style="min-width: 8rem;" name="col_type[' . (int) $index . ']" aria-label="' . h(lang('Type')) . '">' . $types_list . '</select>'
                . (($guess['currency'] !== '') ? '<div class="pg-field-help">' . h(lang(array('string' => 'Money in {var:1}', 'vars' => $guess['currency']))) . '</div>' : '') . '</td>'
                . '<td class="small fg-secondary" style="min-width: 9rem;">' . h($sample_text) . '</td></tr>';
        }
    }

    $head = $table
        ? '<th scope="col">' . h($kept['note'] ? lang('In the note') : lang('In the file')) . '</th><th scope="col">' . h(lang('Into the column')) . '</th><th scope="col">' . h(lang('First values')) . '</th>'
        : '<th scope="col" aria-label="' . h(lang('Import')) . '"></th><th scope="col">' . h(lang('Column')) . '</th><th scope="col">' . h(lang('Type')) . '</th><th scope="col">' . h(lang('First values')) . '</th>';

    $import_card = '
    <div class="card mb-5 border-primary" id="ws-wt-import">
        <div class="card-header"><h2 class="h6 mb-0"><i class="bi bi-file-earmark-arrow-up me-1" aria-hidden="true"></i>'
            . h($kept['note']
                ? lang(array('string' => '{var:1} row{suffix:1} from the note “{var:2}”', 'vars' => array(count($kept['rows']), $kept['file']), 'suffix' => (count($kept['rows']) === 1) ? '' : 's'))
                : lang(array('string' => '{var:1} row{suffix:1} from “{var:2}”', 'vars' => array(count($kept['rows']), $kept['file']), 'suffix' => (count($kept['rows']) === 1) ? '' : 's'))) . '</h2></div>
        <div class="card-body">
            ' . ($kept['more'] ? '<div class="alert theme-warning small py-3">' . h(lang(array('string' => 'The file has more rows than a table holds: only the first {var:1} are read.', 'vars' => ws_wtable_limits()['rows']))) . '</div>' : '') . (($read_as = pg_csv_read_text($kept['set'])) !== '' ? '
            <p class="small mb-2" id="ws-wt-import-set"><i class="bi bi-fonts me-1" aria-hidden="true"></i>' . h($read_as) . '</p>' : '') . '
            <p class="small fg-secondary">' . h($kept['note'] ? ($table
                ? lang('Each column of the note\'s table fills the table column of its name; choose another, or leave it out. Rows the table refuses are listed afterwards.')
                : lang('Each column of the note\'s table becomes a column of the new table, in the type its values suggest. Change a name or type, or leave a column out.')) : ($table
                ? lang('Each file column fills the table column of its name; choose another, or leave it out. Rows the table refuses are listed afterwards.')
                : lang('Each column of the file becomes a column of the new table, in the type its values suggest. Change a name or type, or leave a column out.'))) . '</p>
            ' . (($workspace_on && !$table && ($kept['channel'] > 0) && ($kept_home = ws_wtable_home_channel($kept['channel']))) ? '<p class="small fg-secondary">' . h(lang(array('string' => 'The new table belongs to the channel {var:1}.', 'vars' => '#' . $kept_home['name']))) . '</p>' : '') . '
            <form method="post" action="' . h($self_url) . '" class="disable_shortcut">
                ' . get_token_field() . '
                <input type="hidden" name="wt_action" value="import_write">
                <input type="hidden" name="wt_kept" value="' . h($kept_key) . '">
                <input type="hidden" name="wt_table" value="' . ($table ? (int) $table['id'] : 0) . '">
                ' . ($table ? '' : '<div class="mb-3" style="max-width: 32rem;"><label class="pg-field-label" for="ws_wt_import_name">' . h(lang('Table name')) . '</label>
                    <input type="text" class="pg-input pg-input-sm" name="name" id="ws_wt_import_name" value="' . h(mb_substr($kept['note'] ? $kept['file'] : pg_file_name_stem($kept['file']), 0, ws_wtable_limits()['name'])) . '" maxlength="' . (int) ws_wtable_limits()['name'] . '" required></div>') . '
                <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr>' . $head . '</tr></thead><tbody>' . $lines . '</tbody></table></div>
                <div role="status"><div class="alert theme-primary py-3 px-5 small mt-5 mb-0" id="ws-wt-import-dates"' . ($reads_dates ? '' : ' hidden') . '><i class="bi bi-info-circle me-1" aria-hidden="true"></i>' . h(pg_import_cell_date_order_text()) . '</div></div>
                <div class="d-flex gap-3 mt-5">
                    <button type="submit" class="pg-button pg-button-fill pg-button-sm">' . h(lang('Import')) . '</button>
                    <button type="button" class="pg-button pg-button-ghost pg-button-sm ws-wt-action" data-action="import_cancel" data-kept="' . h($kept_key) . '">' . h(lang('Cancel')) . '</button>
                </div>
            </form>
        </div>
    </div>';
}

if ($report) {
    $lines = '';

    foreach ((array) $report['refused'] as $refusal) {
        $why = array();

        foreach ((array) $refusal['errors'] as $column_name => $code) {
            $why[] = $column_name . ': ' . ws_wtable_screen_error_text($code);
        }

        $lines .= '<li>' . h(lang(array('string' => 'Row {var:1}', 'vars' => (int) $refusal['line']))) . ' — '
            . h(empty($why) ? ws_wtable_screen_error_text($refusal['error']) : implode('; ', $why)) . '</li>';
    }

    $import_card = '
    <div class="card mb-5" id="ws-wt-import-report">
        <div class="card-header"><h2 class="h6 mb-0"><i class="bi bi-file-earmark-check me-1" aria-hidden="true"></i>'
            . h(ws_wtable_import_report_text($report)) . '</h2></div>
        <div class="card-body small">
            ' . ((int) $report['refused_count'] > 0 ? '<p class="fg-danger mb-3">' . h((((int) $report['refused_count'] === 1) ? lang('1 row was refused (the header is row 1):') : lang(array('string' => '{var:1} rows were refused (the header is row 1):', 'vars' => (int) $report['refused_count'])))) . '</p><ul class="mb-0">' . $lines . '</ul>'
                . ((int) $report['refused_count'] > count((array) $report['refused']) ? '<p class="fg-secondary mt-3 mb-0">' . h(lang('Only the first 100 are listed.')) . '</p>' : '')
                : '<p class="mb-0">' . h(lang('No row was refused.')) . '</p>') . '
            ' . (!empty($report['more']) ? '<p class="fg-warning mt-3 mb-0">' . h(lang(array('string' => 'The file has more rows than a table holds: only the first {var:1} are read.', 'vars' => ws_wtable_limits()['rows']))) . '</p>' : '') . '
        </div>
    </div>';
}

if (!$table) {

    /* -----------------------------------------------------------------------
       The Data list
       ----------------------------------------------------------------------- */

    // Tables that belong to a channel become a scope of their own when the
    // store keeps them; $channels holds each such table's channel as the
    // store resolved it (table id => id, name, kind). A channel_id naming no
    // public or private channel resolves to none: the table stays its maker's.
    $with_channels = $workspace_on && ws_wtable_home_ready();
    $channels = array();
    $scope = ws_wtable_list_scope($_GET['scope'] ?? '', $with_channels);
    $reached = ws_wtables_reached($viewer, 'all');

    foreach ($with_channels ? $reached : array() as $reached_table) {
        $reached_home = ws_wtable_home($reached_table);

        if ($reached_home !== null) {
            $channels[(int) $reached_table['id']] = array('id' => (int) $reached_home['id'], 'name' => (string) $reached_home['name'], 'kind' => (string) $reached_home['kind']);
        }
    }

    $counts = ws_wtable_list_counts($reached, $channels);

    // The person's own deleted tables, each restored whole until the bin
    // lets it go; they are a view of the list, beside the tables.
    $binned = ws_wtables_binned($viewer);
    $deleted_view = ws_wtable_bin_ready() && (($_GET['view'] ?? '') === 'deleted');

    // The tables left by accounts deleted earlier: a hint over the list and a
    // view of their own, for a Manager and above.
    $left_count = 0;

    if ((int) $viewer['role'] <= 2) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_tables_left.php');
        $left_count = pg_user_tables_gone_count();
    }

    $left_view = ((int) $viewer['role'] <= 2) && (($_GET['view'] ?? '') === 'left');

    $bulk_delete = '';
    $empty_list = false;

    if ($left_view) {
        $list_name = WS_WTABLE_LIST;
        $list_html = pg_user_tables_gone_view(pg_user_tables_gone(), $self_url);
    } elseif ($deleted_view) {
        $list_name = WS_WTABLE_LIST_DELETED;
        $list_rows = array();

        foreach ($binned as $item) {
            $list_rows[] = array('id' => (int) $item['id'], 'cells' => ws_wtable_list_deleted_cells($item));
        }

        $list = pg_list_table_printed(array(
            'list'    => $list_name,
            'columns' => ws_wtable_list_deleted_columns(),
            'rows'    => $list_rows,
        ));

        $list_html = '
        <div id="ws-wt-deleted">
            <p class="pg-text-2 fg-secondary mb-3">' . h(lang(array('string' => 'A deleted table stays here for {var:1} days, out of everybody\'s reach; then it is deleted for good.', 'vars' => ws_wtable_bin_days()))) . '</p>
            ' . pg_list_table_html($list['source'], $list['page'], lang('Deleted tables')) . '
        </div>';
    } else {
        $list_name = WS_WTABLE_LIST;
        $list_columns = ws_wtable_list_columns($workspace_on);
        $tables = ws_wtable_list_pick($reached, $scope, $channels);

        // A heading's sort is kept as on every printed list; the store
        // gives the tables the latest changed first, which is the default.
        $list_state = pg_list_state($list_name, pg_list_table_printed_sort_columns($list_columns), array('sort' => 'updated', 'order' => 'desc'));

        // What a delete asks, for the tables the person owns.
        $bin_days = ws_wtable_bin_ready() ? ws_wtable_bin_days() : 0;
        $confirms = array();

        foreach ($tables as $item) {
            if (ws_wtable_may($item['access'], 'manage')) {
                $confirms[(int) $item['id']] = ws_wtable_screen_delete_confirm('table', (string) $item['name'], $bin_days);
            }
        }

        // The selection bar's Delete, when the person owns a table here;
        // each chosen table is checked again on its own when it is sent.
        $bulk_delete = $confirms
            ? '<button type="button" class="pg-button pg-button-danger pg-button-sm ws-wt-bulk-delete" disabled><i class="bi bi-trash" aria-hidden="true"></i>' . h(lang('Delete')) . '</button>'
            : '';

        $list = pg_list_table_printed(array(
            'list'    => $list_name,
            'columns' => $list_columns,
            'levels'  => $list_state['sorts'],
            'rows'    => ws_wtable_list_rows($tables, array(
                'url'      => $self_url,
                'counts'   => ws_wtable_list_column_counts(array_column($tables, 'id')),
                'people'   => empty($tables) ? array() : ws_people(array_column($tables, 'user_id')),
                'channels' => $channels,
                'confirms' => $confirms,
                'canvases' => $workspace_on ? ws_canvas_uses($viewer, array_column($tables, 'id')) : array(),
            )),
        ));

        // Before the first table the list says what a table is for, with
        // New table, filled: the bar leaves its own out, so the screen has
        // one "new". A search that finds nothing is the driver's own line.
        $empty_list = empty($tables);
        $list_html = $empty_list
            ? ws_empty_screen_html('amber', 'bi-table', ($scope === 'shared') ? lang('Nothing is shared with you yet') : lang('No table yet'),
                $workspace_on ? lang('A table keeps rows of your own columns: text, numbers, money, dates, people, statuses and formulas. Share it with a colleague or a channel.')
                    : lang('A table keeps rows of your own columns: text, numbers, money, dates, people, statuses and formulas. Share it with a colleague.'),
                '<button type="button" class="pg-button pg-button-fill pg-button-sm" data-bs-toggle="dialog" data-bs-target="#ws_wt_new"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('New table')) . '</button>')
            : pg_list_table_html($list['source'], $list['page'], lang('Data'), $bulk_delete);
    }

    // The scopes with their counts, each an address; in the deleted view
    // none is pressed and each leads back to the tables.
    $scope_items = array();

    foreach (ws_wtable_list_scopes($with_channels) as $key => $label) {
        $scope_items[] = array('label' => $label, 'url' => $self_url . (($key === 'all') ? '' : '?scope=' . $key), 'count' => $counts[$key], 'current' => (!$deleted_view && !$left_view && ($key === $scope)));
    }

    // Deleted tables, an icon button at the bar's end: pressed, it goes
    // back to the tables.
    $deleted_link = ws_wtable_bin_ready()
        ? array('url' => $deleted_view ? $self_url : $self_url . '?view=deleted', 'current' => $deleted_view, 'count' => count($binned))
        : null;

    $starter_options = '<option value="">' . h(lang('An empty table')) . '</option>';

    foreach (ws_wtable_starters() as $key => $starter) {
        $starter_options .= '<option value="' . h($key) . '">' . h($starter['name']) . '</option>';
    }

    // A new table and a table from a file or a note open as windows over
    // the list.
    $windows = '
    <dialog class="dialog pg-dialog-centered" id="ws_wt_new" aria-labelledby="ws_wt_new_title">
        <form method="post" action="' . h($self_url) . '" class="d-contents disable_shortcut">
            ' . get_token_field() . '
            <input type="hidden" name="wt_action" value="table_create">
            <div class="dialog-header">
                <h5 class="dialog-title" id="ws_wt_new_title">' . h(lang('New table')) . '</h5>
                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
            </div>
            <div class="dialog-body">
                <div class="mb-3">
                    <label class="pg-field-label" for="ws_wt_new_name">' . h(lang('Name')) . '</label>
                    <input type="text" class="pg-input pg-input-sm" name="name" id="ws_wt_new_name" maxlength="' . (int) ws_wtable_limits()['name'] . '" autofocus>
                </div>
                <div class="mb-3">
                    <label class="pg-field-label" for="ws_wt_new_description">' . h(lang('Description')) . '</label>
                    <textarea class="pg-input pg-input-sm" name="description" id="ws_wt_new_description" rows="2" maxlength="' . (int) ws_wtable_limits()['description'] . '"></textarea>
                </div>
                <div class="mb-3">
                    <label class="pg-field-label" for="ws_wt_new_starter">' . h(lang('Start from')) . '</label>
                    <select class="pg-input pg-input-sm" name="starter" id="ws_wt_new_starter">' . $starter_options . '</select>
                    <div class="pg-field-help">' . h(lang('A starter makes its columns; the name and description are its own when left empty.')) . '</div>
                </div>
                <div class="form-field">
                    <input class="check" type="checkbox" name="samples" value="1" id="ws_wt_new_samples" checked>
                    <label class="small" for="ws_wt_new_samples">' . h(lang('Add sample rows to a starter')) . '</label>
                </div>
            </div>
            <div class="dialog-footer">
                <button type="button" class="pg-button pg-button-ghost pg-button-sm" data-bs-dismiss="dialog">' . h(lang('Cancel')) . '</button>
                <button type="submit" class="pg-button pg-button-fill pg-button-sm">' . h(lang('Create')) . '</button>
            </div>
        </form>
    </dialog>
    <dialog class="dialog pg-dialog-centered" id="ws_wt_import_new" aria-labelledby="ws_wt_import_new_title">
        <div class="dialog-header">
            <h5 class="dialog-title" id="ws_wt_import_new_title">' . h(lang('Import from file')) . '</h5>
            <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
        </div>
        <div class="dialog-body">
            <h6 class="pg-group-label">' . h(lang('Table from a file')) . '</h6>
            ' . $import_upload(0, lang('A CSV, Excel or OpenDocument file: its first row names the columns.'))
            // Notes are the Workspace's.
            . ($workspace_on ? '
            <h6 class="pg-group-label mt-5" id="ws-wt-import-note">' . h(lang('Table from a note')) . '</h6>
            ' . $import_note_later : '') . '
        </div>
    </dialog>';

    // The bulk Delete's question; the count is put in when it opens.
    if ($bulk_delete !== '') {
        $windows .= '
    <dialog class="dialog pg-dialog-centered" id="ws_wt_bulk_delete" aria-labelledby="ws_wt_bulk_delete_title" data-pg-question'
            . ' data-one="' . h(($bin_days > 0)
                ? lang(array('string' => 'Delete the chosen table? It stays in Deleted tables for {var:1} days, where you can restore it. A table you do not own is left as it is.', 'vars' => $bin_days))
                : lang('Delete the chosen table with its rows and shares? It cannot be brought back. A table you do not own is left as it is.')) . '"'
            . ' data-many="' . h(($bin_days > 0)
                ? lang(array('string' => 'Delete the {var:1} chosen tables? They stay in Deleted tables for {var:2} days, where you can restore them. A table you do not own is left as it is.', 'vars' => array('__COUNT__', $bin_days)))
                : lang(array('string' => 'Delete the {var:1} chosen tables with their rows and shares? They cannot be brought back. A table you do not own is left as it is.', 'vars' => '__COUNT__'))) . '">
        <div class="dialog-header">
            <h5 class="dialog-title" id="ws_wt_bulk_delete_title">' . h(lang('Delete tables')) . '</h5>
            <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
        </div>
        <div class="dialog-body"><p class="mb-0 ws-wt-bulk-delete-text"></p></div>
        <div class="dialog-footer">
            <button type="button" class="pg-button pg-button-ghost pg-button-sm" data-bs-dismiss="dialog">' . h(lang('Cancel')) . '</button>
            <button type="button" class="pg-button pg-button-danger pg-button-sm ws-wt-bulk-delete-go">' . h(lang('Delete')) . '</button>
        </div>
    </dialog>';
    }

    // The list in the rounder look: its card's buttons are pills, its icon
    // buttons circles; the windows keep their own corners.
    $left_hint = (($left_count > 0) && !$left_view)
        ? '<div class="alert theme-warning small py-3 mb-5"><i class="bi bi-person-x me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'Tables of deleted accounts that nobody can open: {var:1}.', 'vars' => pg_format_number($left_count, 0))))
            . ' <a href="' . h($self_url . '?view=left') . '">' . h(lang('Hand over or delete')) . '</a></div>'
        : '';
    $body = $import_card . '<div class="pg-round ws-wt-list">' . $left_hint . $list_html . '</div>' . $windows;

    $toolbar = ws_wtable_list_bar($list_name, $scope_items, $deleted_link, $empty_list);

    // Workflow tables are the Workspace's Data: the place takes that name,
    // one of them stays a table.
    $title = lang('Data');
    $description = ws_wtable_list_count_text($counts['all']) . ' · ' . lang('Your own tables and those shared with you.');
    $list_script = pg_js_bundle_tags('assets/js/pg_list_table.min.js');

} else {

    /* -----------------------------------------------------------------------
       One table
       ----------------------------------------------------------------------- */

    $id = (int) $table['id'];
    $table_url = $self_url . '?id=' . $id;
    $can_write = ws_wtable_may($table['access'], 'write');
    $can_manage = ws_wtable_may($table['access'], 'manage');
    // The channel the table belongs to, null for a person's own.
    $home = ws_wtable_home($table);
    $columns = ws_wtable_columns($id);

    // A record link column's picker searches the records of a kind the
    // column takes and the reader may tag: a writer's search, answered in
    // JSON (assets/js/workspace_wtable_grid.js).
    if (isset($_GET['wt_pick'])) {
        $pick_column = $columns[(string) (int) $_GET['wt_pick']] ?? null;
        $pick_kind = is_string($_GET['kind'] ?? null) ? (string) $_GET['kind'] : '';
        $pick_kinds = $pick_column ? array_column(ws_wtable_pick_kinds($pick_column, ws_wtable_kind_types($viewer)), 'key') : array();
        $pick_ok = $can_write && in_array($pick_kind, $pick_kinds, true);

        header('Content-Type: application/json; charset=utf-8');
        echo pg_json_encode_answer(array(
            'ok'    => $pick_ok,
            'items' => $pick_ok ? ws_wtable_pick_rows(ws_ref_search($viewer, $pick_kind, is_string($_GET['q'] ?? null) ? mb_substr((string) $_GET['q'], 0, 100) : '', 8)) : array(),
        ));
        exit;
    }

    // The rows a row link field of the row drawer may pick, every row of the
    // linked table: read when the drawer first opens.
    if (($_GET['wt_later'] ?? '') === 'choices') {
        $later_column = is_string($_GET['column'] ?? null) ? ($columns[(string) (int) $_GET['column']] ?? null) : null;
        $later_choices = ($can_write && $later_column && ($later_column['type'] === 'row')) ? ws_wtable_link_choices($viewer, $later_column) : null;
        $later_items = array();

        foreach ((array) $later_choices as $key => $label) {
            $later_items[] = array((string) $key, $label);
        }

        header('Content-Type: application/json; charset=utf-8');
        echo pg_json_encode_answer(array('ok' => ($later_choices !== null), 'items' => $later_items));
        exit;
    }

    // What more than one part of the screen shows is read once: the rows
    // the row links point at, the tables and the channels the person
    // reaches. No count of unread messages is drawn, so none is counted
    // further than the main menu does.
    $linked_kept = array();
    $reached_tables = null;
    $reached = function () use ($viewer, &$reached_tables) {
        if ($reached_tables === null) {
            $reached_tables = ws_wtables_reached($viewer, 'all');
        }

        return $reached_tables;
    };
    $viewer_channels = null;
    $channels_read = function () use ($viewer, &$viewer_channels) {
        if ($viewer_channels === null) {
            $viewer_channels = ws_channels_for($viewer, false, WS_SIDE_UNREAD_CAP);
        }

        return $viewer_channels;
    };

    // Which view is open: the table's page of rows is read for the table view
    // alone, as the others read the rows they show themselves.
    $calendar_id = ws_wtable_calendar_column_id($columns, $_GET['by'] ?? 0);
    $on_calendar = ($calendar_id > 0) && (($_GET['view'] ?? '') === 'calendar');
    $gallery_id = ws_wtable_gallery_column_id($columns, $_GET['by'] ?? 0);
    $on_gallery = !empty($columns) && (($_GET['view'] ?? '') === 'gallery');
    $board_id = ws_wtable_board_column_id($columns, $_GET['by'] ?? 0);
    $on_board = ($board_id > 0) && (($_GET['view'] ?? '') === 'board');
    $on_table = !$on_calendar && !$on_gallery && !$on_board;
    $after = (is_string($_GET['after'] ?? null) && ((int) $_GET['after'] > 0)) ? (int) $_GET['after'] : 0;
    // Two rows may share a position: the page goes on after the last row's id too.
    $after_id = ($after && is_string($_GET['after_id'] ?? null) && ((int) $_GET['after_id'] > 0)) ? (int) $_GET['after_id'] : 0;
    $team = ws_team_members();
    $team_names = array();

    foreach ($team as $person) {
        $team_names[(int) $person['id']] = array('name' => (string) $person['name']);
    }

    // The query bar: conditions as typed, read the screen's way into the
    // values the conditions compare (money to minor units, a status by its
    // label), and a sort. A query that does not fit the table is named and
    // the rows show unfiltered.
    $screen_query = ws_wtable_query_from_get($_GET);
    $query = ws_wtable_query_from_screen($columns, $screen_query, $team_names, defined('DATE_FORMAT') ? (string) DATE_FORMAT : '');

    $query_refusal = ws_wtable_query_active($query) ? ws_wtable_query_refusal($columns, $query) : '';
    $query_on = ws_wtable_query_active($query) && ($query_refusal === '');
    $query_params = ws_wtable_query_params($screen_query);
    $total_columns = array_filter($columns, function ($column) {
        return ws_wtable_total_type($column['type']);
    });
    $totals_all = !empty($total_columns) && (($_GET['totals'] ?? '') === 'all');

    if ($totals_all) {
        $query_params['totals'] = 'all';
    }

    $query_qs = empty($query_params) ? '' : '&' . http_build_query($query_params);
    $from = 0;
    $query_rows = null;
    // "List every row": the table view with all its rows on one page, to
    // read and to print; nothing is changed there, so a row carries no menu
    // and no field.
    $every_row = $on_table && (($_GET['rows'] ?? '') === 'all');
    $grid_write = $can_write && !$every_row;
    $every_qs = $every_row ? '&rows=all' : '';

    // An offset past the last row (the last row of the last page deleted, an
    // old link) steps back to the start of the last page that has rows.
    $offset_with_rows = function ($offset, $count, $limit) {
        return ($offset < $count) ? $offset : (int) (floor(max(0, $count - 1) / $limit) * $limit);
    };

    if ($query_on) {
        // Filtered or sorted: worked out over every row, paged by an offset.
        $from = (is_string($_GET['from'] ?? null) && ((int) $_GET['from'] > 0)) ? (int) $_GET['from'] : 0;
        $after = 0;
        $after_id = 0;
        $query_rows = ws_wtable_query_rows($columns, ws_wtable_rows($id, $columns), $query);
        $from = $offset_with_rows($from, count($query_rows), 100);
        $page = $on_table ? ws_wtable_query_page($query_rows, $from, 100) : null;

        if ($every_row) {
            $from = 0;
            $page = array('rows' => array_values($query_rows), 'next' => null);
        }
    } elseif ($every_row) {
        $after = 0;
        $after_id = 0;
        $query_rows = array_values(ws_wtable_rows($id, $columns));
        $page = array('rows' => $query_rows, 'next' => null);
    } else {
        $page = $on_table ? ws_wtable_rows_page($id, $columns, $after, 100, $after_id) : null;

        if ($totals_all && $on_table) {
            $query_rows = ws_wtable_rows($id, $columns);
        }

        if ($page && empty($page['rows']) && ($after > 0)) {
            // Nothing after the row the address names: the last page that has
            // rows, which starts after the last row of the page before it.
            $all_rows = array_values($query_rows ?? ws_wtable_rows($id, $columns));
            $last_from = $offset_with_rows(count($all_rows), count($all_rows), 100);
            $after = ($last_from > 0) ? (int) $all_rows[$last_from - 1]['position'] : 0;
            $after_id = ($last_from > 0) ? (int) $all_rows[$last_from - 1]['id'] : 0;
            $page = ws_wtable_rows_page($id, $columns, $after, 100, $after_id);
        }
    }

    $page = $page ?? array('rows' => array(), 'next' => null);

    // What a link to this page of rows carries: the query and the page.
    $page_qs = $query_qs . ($query_on ? ($from ? '&from=' . $from : '') : ws_wtable_screen_after_qs($after, $after_id));

    // The calendar view: the rows on the days of a date column, a month at
    // a time, the query bar's filter and sort applied. Its address keeps
    // the view, the column and the month in place of the page.
    $calendar_month = ws_wtable_calendar_month($_GET['month'] ?? '', date('Y-m-d'));
    $calendar_qs = $on_calendar ? ws_wtable_calendar_qs($calendar_id, $calendar_month) : '';

    if ($on_calendar) {
        $page_qs = $query_qs . $calendar_qs;
    }

    // The gallery view: the rows as cards, a page of them at a time, the
    // query bar's filter and sort applied, the covers from a record link
    // column that holds files. Its address keeps the view, the column and
    // the page's offset.
    $gallery_from = ($on_gallery && is_string($_GET['from'] ?? null) && ((int) $_GET['from'] > 0)) ? (int) $_GET['from'] : 0;
    $gallery_qs = $on_gallery ? ws_wtable_gallery_qs($gallery_id) : '';

    if ($on_gallery) {
        $gallery_rows = $query_on ? $query_rows : ws_wtable_rows($id, $columns);
        $gallery_count = count($gallery_rows);
        $gallery_from = $offset_with_rows($gallery_from, $gallery_count, WS_WTABLE_GALLERY_CARDS);
        $page_qs = $query_qs . $gallery_qs . ($gallery_from ? '&from=' . $gallery_from : '');
    }

    // The board view: the rows as cards by a status column, drawn by the
    // channel Board tab's component (assets/js/workspace_board_channel.js).
    // Its address keeps the view and the column beside the query.
    $status_columns = ws_wtable_board_status_columns($columns);
    $board_qs = $on_board ? '&view=board&by=' . $board_id : '';

    // What the address of the view shown keeps beside the query.
    $view_qs = $calendar_qs . $gallery_qs . $board_qs;

    // The row ?row= names, for the row form.
    $edit_id = ($can_write && !empty($columns) && is_string($_GET['row'] ?? null) && ((int) $_GET['row'] > 0)) ? (int) $_GET['row'] : 0;
    $edit_stored = ($edit_id > 0) ? ws_wtable_row($id, $edit_id) : null;
    $edit = $edit_stored ? (ws_wtable_joined_fill($viewer, $columns, array(ws_wtable_row_out($edit_stored, $columns)), $linked_kept)[0] ?? null) : null;

    // The lookups of the rows shown, worked out for the reader.
    $page['rows'] = ws_wtable_joined_fill($viewer, $columns, $page['rows'], $linked_kept);
    $lookup_targets = ws_wtable_joined_targets($viewer, $columns);
    $shown_rows = $edit ? array_merge($page['rows'], array($edit)) : $page['rows'];
    $person_ids = ws_wtable_lookup_person_ids($lookup_targets, $shown_rows);

    foreach ($shown_rows as $row) {
        foreach ($columns as $column_id => $column) {
            if (($column['type'] === 'person') && !empty($row['cells'][$column_id])) {
                $person_ids[] = (int) $row['cells'][$column_id];
            }
        }
    }

    // The rows in the table's bin, for whoever may change the table.
    $bin_days = ws_wtable_bin_ready() ? ws_wtable_bin_days() : 0;
    $bin_rows = $can_write ? (array) ws_wtable_bin_rows($viewer, $table) : array();

    foreach ($bin_rows as $row) {
        foreach ($columns as $column_id => $column) {
            if (($column['type'] === 'person') && !empty($row['cells'][$column_id])) {
                $person_ids[] = (int) $row['cells'][$column_id];
            }
        }

        $person_ids[] = (int) $row['deleted_by'];
    }

    // The texts of the rows that row link cells point at, and how many rows
    // link to each row shown, for its delete confirmation.
    $people = ws_wtable_people_with_lookups(ws_wtable_people_with_links(empty($person_ids) ? array() : ws_people(array_unique($person_ids)),
        ws_wtable_link_texts($viewer, $columns, array_merge($shown_rows, $bin_rows), $linked_kept)), $lookup_targets);
    $people = ws_wtable_people_with_records($people, ws_wtable_record_names($viewer, $columns, array_merge($shown_rows, $bin_rows)));
    $link_counts = ($grid_write && !empty($page['rows'])) ? ws_wtable_link_counts($id, array_column($page['rows'], 'id')) : array();

    // The rows: each column's cells take the width and alignment of the
    // type they show (a lookup or rollup that of the column it reads).
    $head = '';
    $shapes = array();

    foreach ($columns as $column_id => $column) {
        $joined = ws_wtable_joined_type($column['type']);
        $shapes[(string) $column_id] = ws_wtable_grid_shape($joined ? (string) ($lookup_targets[(string) $column_id]['type'] ?? '') : $column['type'], $joined ? array() : (array) $column['options']);
    }

    $place = 0;

    foreach ($columns as $column_id => $column) {
        // A heading opens the column's menu: its sorts, Filter, and for a
        // writer Rename, Change type, the moves and Delete.
        $place++;
        $sorted = ((int) $screen_query['sort'] === (int) $column_id) ? (string) $screen_query['dir'] : '';
        $base_params = array_diff_key($query_params, array('sort' => 1, 'dir' => 1));
        $icon = array('' => '', 'asc' => ' <i class="bi bi-sort-up" aria-hidden="true"></i>', 'desc' => ' <i class="bi bi-sort-down" aria-hidden="true"></i>')[$sorted];
        // A lookup or rollup is worked out after the rows are sorted: it sorts nothing.
        $sort = ws_wtable_joined_type($column['type']) ? null : array(
            'asc'  => $table_url . '&' . http_build_query($base_params + array('sort' => (string) (int) $column_id)) . $every_qs . '#ws-wt-rows',
            'desc' => $table_url . '&' . http_build_query($base_params + array('sort' => (string) (int) $column_id, 'dir' => 'desc')) . $every_qs . '#ws-wt-rows',
            'now'  => $sorted,
        );
        $items = ws_wtable_grid_column_menu_items($column_id, $place, count($columns), $sort, !empty(ws_wtable_where_type_operators($column['type'])),
            $grid_write, $grid_write && !empty(ws_wtable_screen_retype_choices($column)), (string) $column['name']);
        $menu = ws_wtable_grid_menu('ws-wt-col-button', $column['name'] . ' · ' . lang('Column menu'),
            '<span class="ws-wt-cell">' . h($column['name']) . $icon . '</span><i class="bi bi-chevron-down ws-wt-col-caret" aria-hidden="true"></i>', $items);

        $shape = $shapes[(string) $column_id];
        $head .= '<th scope="col" class="ws-wt-c ws-wt-c-' . $shape['width'] . ($shape['end'] ? ' text-end' : '') . '"'
            . (($sorted !== '') ? ' aria-sort="' . (($sorted === 'asc') ? 'ascending' : 'descending') . '"' : '') . '>'
            . (($menu !== '') ? $menu : '<div class="ws-wt-cell" title="' . h($column['name']) . '">' . h($column['name']) . '</div>') . '</th>';
    }

    // A "+" head after the last column opens New column in the Columns drawer.
    $order_free = !$query_on;
    $add_head = $grid_write ? '<th scope="col" class="ws-wt-add-head"><button type="button" class="pg-icon-button pg-icon-button-sm" data-ws-wt-goto="ws-wt-new-column" data-ws-wt-focus="ws_wt_new_column_name"'
        . ' title="' . h(lang('New column')) . '" aria-label="' . h(lang('New column')) . '"><i class="bi bi-plus-lg" aria-hidden="true"></i></button></th>' : '';

    // The totals line: sum, average, smallest and largest of each number,
    // money and formula column, over the rows shown or every row the query
    // keeps.
    $totals_foot = '';
    $totals_switch = '';

    if (!empty($total_columns) && !empty($page['rows'])) {
        $totals_foot = ws_wtable_grid_totals_html($columns, $totals_all ? (array) $query_rows : $page['rows'], $grid_write);
        $totals_switch = '<div class="pg-seg" role="group" aria-label="' . h(lang('Totals over')) . '">';

        foreach (array('page' => lang('Rows shown'), 'all' => $query_on ? lang('All matching rows') : lang('All rows')) as $key => $label) {
            $here = (($key === 'all') === $totals_all);
            $switch_params = array_diff_key($query_params, array('totals' => 1)) + (($key === 'all') ? array('totals' => 'all') : array());
            $totals_switch .= '<a class="pg-seg-item' . ($here ? ' is-active' : '') . '" href="' . h($table_url . (empty($switch_params) ? '' : '&' . http_build_query($switch_params)) . ($query_on ? ($from ? '&from=' . $from : '') : ws_wtable_screen_after_qs($after, $after_id))) . '#ws-wt-rows"'
                . ($here ? ' aria-current="true"' : '') . '>' . h($label) . '</a>';
        }

        // With every row listed the two sets are the same.
        $totals_switch = $every_row ? '' : $totals_switch . '</div>';
    }

    $lines = '';

    foreach ($page['rows'] as $row) {
        // A writer changes a text, number, money, date, checkbox or status
        // cell in the grid itself (workspace_wtable_grid.js).
        $line = implode('', ws_wtable_grid_row_cells($columns, $shapes, $row, $people, $grid_write));

        $tools = '';
        $number = ws_wtable_row_label($row);

        if ($grid_write) {
            // A row's click, or Enter on its number, opens it in the row drawer.
            $open = $table_url . '&row=' . (int) $row['id'] . $page_qs . '#ws-wt-row-form';
            $number = '<a class="ws-wt-open" href="' . h($open) . '" aria-label="' . h(lang(array('string' => 'Row {var:1}', 'vars' => ws_wtable_row_label($row)))) . '">' . $number . '</a>';
            // In the table's own order a row is dragged by its handle, or
            // moved from its menu (workspace_wtable_order.js).
            if ($order_free) {
                $number = '<span class="ws-wt-handle" draggable="true" aria-hidden="true" title="' . h(lang('Drag to move the row')) . '"><i class="bi bi-grip-vertical"></i></span>' . $number;
            }

            $row_label = lang(array('string' => 'Row {var:1}', 'vars' => ws_wtable_row_label($row))) . ' · ' . lang('More actions');
            $tools = ws_wtable_grid_menu('pg-icon-button pg-icon-button-sm', $row_label, '<i class="bi bi-three-dots" aria-hidden="true"></i>',
                ws_wtable_grid_row_menu_items($row, (int) $table['row_count'], $order_free,
                    ws_wtable_screen_delete_confirm('row', (string) $table['name'], $bin_days, (int) ($link_counts[(int) $row['id']] ?? 0))));
        }

        $lines .= '<tr id="ws-wt-row-' . (int) $row['id'] . '"' . ($grid_write ? ' data-ws-wt-open="' . h($open) . '" data-ws-wt-row="' . (int) $row['id'] . '" data-ws-wt-revision="' . (int) $row['revision'] . '"'
            . ($order_free ? ' data-ws-wt-position="' . (int) $row['position'] . '"' : '') : '') . '><td class="ws-wt-num small fg-secondary">' . $number . '</td>' . $line
            . ($grid_write ? '<td></td><td class="text-end text-nowrap">' . $tools . '</td>' : '') . '</tr>';
    }

    $pager = '';
    $paper_note = '';
    // The rows of the view: every one, or those the filter keeps.
    $kept_count = $query_on ? count((array) $query_rows) : (int) $table['row_count'];

    if ($every_row && ($kept_count > 100)) {
        $pager .= '<a class="pg-button pg-button-ghost pg-button-sm" href="' . h($table_url . $query_qs) . '#ws-wt-rows">' . h(lang('Show the rows in pages')) . '</a>';
    } elseif (!$every_row && (count($page['rows']) < $kept_count)) {
        // Ctrl+P prints the rows of the page: the paper says so.
        $paper_note = ws_wtable_grid_paper_note(count($page['rows']), $kept_count);
        $pager .= '<a class="pg-button pg-button-ghost pg-button-sm" href="' . h($table_url . $query_qs . '&rows=all') . '#ws-wt-rows">' . h(lang('List every row')) . '</a>';
    }

    if (($after > 0) || ($from > 0)) {
        $pager .= '<a class="pg-button pg-button-ghost pg-button-sm" href="' . h($table_url . $query_qs) . '#ws-wt-rows"><i class="bi bi-chevron-double-left" aria-hidden="true"></i>' . h(lang('First page')) . '</a>';
    }

    if ($page['next'] !== null) {
        $pager .= '<a class="pg-button pg-button-ghost pg-button-sm ms-auto" href="' . h($table_url . $query_qs . ($query_on ? '&from=' . (int) $page['next'] : ws_wtable_screen_after_qs((int) $page['next'], (int) ($page['next_id'] ?? 0)))) . '#ws-wt-rows">' . h(lang('Next page')) . '<i class="bi bi-chevron-right" aria-hidden="true"></i></a>';
    }

    $rows_grid = false;

    if (empty($columns)) {
        $rows_body = ws_wtable_screen_rows_empty('columns', $can_write);
    } elseif (($lines === '') && $query_on) {
        $rows_body = ws_wtable_screen_rows_empty('query', $can_write);
    } elseif ($lines === '') {
        $rows_body = ws_wtable_screen_rows_empty('rows', $can_write);
    } else {
        $rows_body = ws_wtable_grid_style() . ws_wtable_grid_paper_style() . $paper_note . '<div class="ws-wt-grid" role="region" tabindex="0" aria-label="' . h(lang('Rows')) . '"><table class="table table-sm table-hover align-middle mb-0">
            <thead><tr><th scope="col" class="ws-wt-num">#</th>' . $head . $add_head . ($grid_write ? '<th scope="col" aria-label="' . h(lang('Actions')) . '"></th>' : '') . '</tr></thead>
            <tbody>' . $lines . '</tbody>' . $totals_foot . '
        </table></div>' . ((($pager !== '') || ($totals_switch !== '')) ? '<div class="pg-round d-flex flex-wrap align-items-center gap-3 p-4 border-top ws-wt-pager">' . $totals_switch . $pager . '</div>' : '');
        // The grid fills the card: the card's line is its only frame.
        $rows_grid = true;
    }

    // A writer changes a cell in the grid, and picks a person or a record
    // in the row drawer: the script of this screen alone, with the columns
    // it turns into fields.
    if ($can_write && !empty($columns)) {
        $grid_script = ws_wtable_pick_style() . pg_js_bundle_tags('assets/js/workspace_wtable_grid.min.js') . '
<script type="application/json" id="ws-wt-grid-config">' . str_replace('</', '<\\/', (string) pg_json_encode_answer(ws_wtable_grid_script_config($self_url, $id, (string) ($_SESSION['software']['token'] ?? ''), $columns, ws_wtable_kind_types($viewer), $team, ltrim($page_qs, '&')))) . '</script>';
    }

    // "Filter" in the bar holds the query bar; what it sets is a tag under
    // the bar.
    $filter_form = '';
    $filter_tags = array();

    if (!empty($columns)) {
        // A row link column's rows are listed on the lines that compare it.
        $row_choices = array();
        $compared = array_map('intval', array_column((array) $screen_query['typed'], 'column'));

        foreach ($columns as $column_id => $column) {
            if (($column['type'] === 'row') && in_array((int) $column_id, $compared, true)) {
                $row_choices[(string) $column_id] = ws_wtable_link_choices($viewer, $column);
            }
        }

        $filter_form = ws_wtable_screen_query_bar($self_url, $id, $columns, $screen_query, $team, $totals_all, $row_choices,
            $on_calendar ? array('view' => 'calendar', 'by' => (string) $calendar_id, 'month' => $calendar_month)
                : ($on_gallery ? array_filter(array('view' => 'gallery', 'by' => $gallery_id ? (string) $gallery_id : ''))
                : ($on_board ? array('view' => 'board', 'by' => (string) $board_id) : array())));
        $filter_tags = ws_wtable_screen_query_tags($columns, $screen_query, $team, $table_url . $view_qs, $totals_all, $row_choices);
    }

    // The row form: a new row, or the one ?row= names.
    $row_form = '';

    if ($can_write && !empty($columns)) {
        $mine = ($state && ((int) $state['table'] === $id) && ((int) $state['row'] === ($edit ? (int) $edit['id'] : 0))) ? $state : null;
        $fields = '';

        foreach ($columns as $column_id => $column) {
            // A lookup or rollup is read from other rows: shown, never written here.
            if (ws_wtable_joined_type($column['type']) && $edit) {
                $fields .= '<div class="mb-3"><label class="pg-field-label" for="ws_wt_cell_' . (int) $column_id . '">' . h($column['name']) . '</label>'
                    . '<input type="text" class="pg-input pg-input-sm" id="ws_wt_cell_' . (int) $column_id . '" value="' . h(ws_wtable_screen_cell_text($column, $edit['cells'][$column_id] ?? null, $people)) . '" readonly>'
                    . '<div class="pg-field-help">' . h(($column['type'] === 'rollup') ? lang('Worked out from the rows that link to this row.') : lang('Shown from the linked row; change it there.')) . '</div></div>';
            }

            if (!ws_wtable_type_stores($column['type'])) {
                continue;
            }

            $name = 'cell[' . $column_id . ']';
            $field_id = 'ws_wt_cell_' . $column_id;
            $value = ($mine && is_array($mine['values']) && array_key_exists($column_id, $mine['values']))
                ? (string) $mine['values'][$column_id]
                : ($edit ? ws_wtable_screen_cell_to_form($column, $edit['cells'][$column_id] ?? null) : '');

            // A new row opened from a calendar day's "+" starts on that day.
            if (!$edit && !$mine && $on_calendar && ((int) $column_id === $calendar_id)) {
                $value = ws_wtable_calendar_new_value($column, $_GET['new'] ?? '');
            }
            $error = ($mine && isset($mine['errors'][$column_id])) ? ws_wtable_screen_error_text((string) $mine['errors'][$column_id]) : '';

            // Two people changed this cell: what the other one left in it.
            if ($mine && $edit && in_array((string) $column_id, $mine['clash'], true)) {
                $theirs = ws_wtable_screen_cell_text($column, $edit['cells'][$column_id] ?? null, $people);
                $error = ($theirs !== '')
                    ? lang(array('string' => 'Somebody wrote {var:1} here meanwhile. Save again to put yours in its place.', 'vars' => $theirs))
                    : lang('Somebody emptied this meanwhile. Save again to put yours in its place.');
            }

            $invalid = ($error !== '') ? ' is-invalid' : '';
            $options = (array) $column['options'];
            $hint = '';
            $unsent = false;

            switch ($column['type']) {
                case 'checkbox':
                    $input = '<div class="form-field"><input type="hidden" name="' . h($name) . '" value="0">'
                        . '<input class="check' . $invalid . '" type="checkbox" name="' . h($name) . '" id="' . $field_id . '" value="1"' . (($value === '1') ? ' checked' : '') . '>'
                        . '<label class="small" for="' . $field_id . '">' . h($column['name']) . '</label></div>';
                    break;

                case 'person':
                case 'status':
                    $choices = '<option value="">' . h(lang('(none)')) . '</option>';
                    $list = array();

                    if ($column['type'] === 'person') {
                        foreach ($team as $person) {
                            $list[(string) $person['id']] = (string) $person['name'];
                        }

                        // A colleague who left keeps showing in a row written before.
                        if (($value !== '') && !isset($list[$value])) {
                            $list[$value] = ws_wtable_screen_cell_text($column, (int) $value, ws_people(array((int) $value)));
                        }
                    } else {
                        foreach ((array) ($options['choices'] ?? array()) as $choice) {
                            $list[(string) $choice['key']] = (string) $choice['label'];
                        }
                    }

                    foreach ($list as $key => $label) {
                        $choices .= '<option value="' . h($key) . '"' . (((string) $key === $value) ? ' selected' : '') . '>' . h($label) . '</option>';
                    }

                    // A person column lists the whole team: searched in the
                    // browser once it is long (data-pg-combobox).
                    $input = '<select class="pg-input pg-input-sm' . $invalid . '" name="' . h($name) . '" id="' . $field_id . '"' . (($column['type'] === 'person') ? ' data-pg-combobox' : '') . '>' . $choices . '</select>';
                    break;

                case 'row':
                    // The linked table's rows by their key or first text; a
                    // table the person does not read is not listed, and its
                    // link is not sent, so the row keeps it. The field
                    // stands on the row it links to; the others are read
                    // when the drawer opens (?wt_later=choices).
                    $linked = ws_wtable_link_choice_now($viewer, $column, $value, $linked_kept);

                    if ($linked === null) {
                        $unsent = true;
                        $input = '<input type="text" class="pg-input pg-input-sm" id="' . $field_id . '" value="' . h(($value !== '') ? ws_wtable_link_unread_text() : '') . '" disabled>';
                        break;
                    }

                    $choices = '<option value="">' . h(lang('(none)')) . '</option>';

                    foreach ($linked as $key => $label) {
                        $choices .= '<option value="' . (int) $key . '"' . (((string) $key === $value) ? ' selected' : '') . '>' . h($label) . '</option>';
                    }

                    $input = '<select class="pg-input pg-input-sm' . $invalid . '" name="' . h($name) . '" id="' . $field_id . '" data-pg-combobox'
                        . ' data-ws-wt-choices="' . h($table_url . '&wt_later=choices&column=' . (int) $column_id) . '">' . $choices . '</select>';
                    break;

                case 'date':
                    // A native input keeps the ISO store the cell is saved in.
                    $input = '<input type="' . (!empty($options['time']) ? 'datetime-local' : 'date') . '" class="pg-input pg-input-sm' . $invalid . '" name="' . h($name) . '" id="' . $field_id . '" value="' . h($value) . '" ' . (!empty($options['time']) ? 'data-pg-datetime' : 'data-pg-date') . ' autocomplete="off">';
                    break;

                case 'text':
                case 'list':
                    // Tall enough to show the value whole, two lines at
                    // least; a list takes one item a line.
                    $input = '<textarea class="pg-input pg-input-sm' . $invalid . '" name="' . h($name) . '" id="' . $field_id . '" rows="' . ws_wtable_grid_text_rows($value) . '">' . h($value) . '</textarea>';

                    if ($column['type'] === 'list') {
                        $hint = lang('One item a line.');
                    }

                    break;

                default:
                    $input = '<input type="text" class="pg-input pg-input-sm' . $invalid . '" name="' . h($name) . '" id="' . $field_id . '" value="' . h($value) . '"'
                        . (in_array($column['type'], array('number', 'money'), true) ? ' inputmode="decimal"' : '') . '>';

                    // Money: its currency beside the amount, as a suffix.
                    if (($column['type'] === 'money') && ((string) ($options['currency'] ?? '') !== '')) {
                        $input = '<div class="input-group input-group-sm">' . $input . '<span class="input-group-text">' . h((string) $options['currency']) . '</span></div>';
                    } elseif ($column['type'] === 'link') {
                        // The record search takes this field over: the
                        // chosen record as a chip by its name. Typed
                        // kind:id stays the field's value.
                        $pick_ref = preg_match('/^([a-z_]{1,32}):([0-9]{1,18})$/', $value, $pick_parts)
                            ? (ws_refs_resolve($viewer, array(array('sigil' => '#', 'type' => $pick_parts[1], 'id' => (int) $pick_parts[2])))[$value] ?? null)
                            : null;
                        $input = str_replace(' id="' . $field_id . '"', ' id="' . $field_id . '" data-ws-wt-pick="' . (int) $column_id . '" data-ws-wt-pick-label="'
                            . h(($pick_ref && !empty($pick_ref['known']) && empty($pick_ref['gone'])) ? (string) $pick_ref['label'] : '') . '"', $input);
                        $hint = ws_wtable_kinds_hint($options, ws_wtable_site_kinds());
                    }
            }

            $fields .= '<div class="mb-3">'
                . (($column['type'] !== 'checkbox') ? '<label class="pg-field-label" for="' . $field_id . '">' . h($column['name']) . '</label>' : '')
                . $input
                . (($edit && !$unsent) ? '<input type="hidden" name="cell_was[' . (int) $column_id . ']" value="' . h(ws_wtable_screen_cell_to_form($column, $edit['cells'][$column_id] ?? null)) . '">' : '')
                . (($error !== '') ? '<div class="invalid-feedback d-block">' . h($error) . '</div>' : '')
                . (($hint !== '') ? '<div class="pg-field-help">' . h($hint) . '</div>' : '')
                . '</div>';
        }

        // A row a live page wrote last names its canvas (canvas_consents.php).
        $via_label = $edit ? ws_canvas_via_label($viewer, (int) ($edit['via_message_id'] ?? 0)) : '';

        // The row drawer: opened by a row's click, by New row, or by the
        // address's hash when a refused save comes back to it.
        $row_form = ws_wtable_grid_row_drawer(array(
            'refused' => (string) ($mine['text'] ?? ''),
            'action' => $self_url,
            'title'  => $edit ? lang(array('string' => 'Row {var:1}', 'vars' => ws_wtable_row_label($edit))) : lang('New row'),
            'icon'   => $edit ? 'bi-pencil' : 'bi-plus-lg',
            'submit' => $edit ? lang('Save') : lang('Add'),
            'delete' => $edit ? '<button type="button" class="pg-button pg-button-danger pg-button-sm ws-wt-action" data-action="row_delete" data-row="' . (int) $edit['id'] . '" data-revision="' . (int) $edit['revision'] . '"'
                . ' data-confirm="' . h(ws_wtable_screen_delete_confirm('row', (string) $table['name'], $bin_days, (int) (ws_wtable_link_counts($id, array((int) $edit['id']))[(int) $edit['id']] ?? 0))) . '">'
                . '<i class="bi bi-trash" aria-hidden="true"></i>' . h(lang('Delete')) . '</button>' : '',
            'form'   => (($edit_id > 0) && !$edit ? '<div class="alert theme-warning small py-3">' . h(lang('That row could not be found: it may have been deleted.')) . '</div>' : '')
                . ($via_label !== '' ? '<p class="small fg-secondary mb-3"><i class="bi bi-window-stack me-1" aria-hidden="true"></i>' . h($via_label) . '</p>' : '')
                . get_token_field()
                . '<input type="hidden" name="wt_action" value="row_save">'
                . '<input type="hidden" name="wt_table" value="' . $id . '">'
                . '<input type="hidden" name="wt_back" value="' . h(ltrim($page_qs, '&')) . '">'
                . '<input type="hidden" name="wt_row" value="' . ($edit ? (int) $edit['id'] : 0) . '">'
                . '<input type="hidden" name="revision" value="' . ($edit ? (int) $edit['revision'] : 0) . '">'
                . (($fields !== '') ? $fields : '<p class="small fg-secondary">' . h(lang('Every column of this table is worked out by a formula.')) . '</p>'),
        ));
    }

    // The column form fields of one type: the options it takes.
    $rollup_choices = null;
    $option_fields = function ($type, $column, $prefix) use ($viewer, $id, $columns, $reached, &$rollup_choices) {
        $options = $column ? (array) $column['options'] : array();
        $out = '';

        switch ($type) {
            case 'number':
            case 'money':
                $out .= '<div class="mb-3"><label class="pg-field-label" for="' . $prefix . '_decimals">' . h(lang('Decimals')) . '</label>'
                    . '<input type="number" class="pg-input pg-input-sm" name="options[decimals]" id="' . $prefix . '_decimals" min="0" max="' . (($type === 'money') ? 3 : 6) . '" value="' . h((string) ($options['decimals'] ?? (($type === 'money') ? 2 : 0))) . '"></div>';

                if ($type === 'money') {
                    $out .= '<div class="mb-3"><label class="pg-field-label" for="' . $prefix . '_currency">' . h(lang('Currency')) . '</label>'
                        . '<input type="text" class="pg-input pg-input-sm" name="options[currency]" id="' . $prefix . '_currency" maxlength="3" placeholder="EUR" value="' . h((string) ($options['currency'] ?? '')) . '"></div>';
                }

                break;

            case 'date':
                $out .= '<div class="form-field mb-3"><input type="hidden" name="options[time]" value="0"><input class="check" type="checkbox" name="options[time]" id="' . $prefix . '_time" value="1"' . (!empty($options['time']) ? ' checked' : '') . '>'
                    . '<label class="small" for="' . $prefix . '_time">' . h(lang('With the time of day')) . '</label></div>';
                break;

            case 'status':
                $labels = array();

                foreach ((array) ($options['choices'] ?? array()) as $choice) {
                    $labels[] = (string) $choice['label'];
                }

                $out .= '<div class="mb-3"><label class="pg-field-label" for="' . $prefix . '_choices">' . h(lang('Choices, one a line')) . '</label>'
                    . '<textarea class="pg-input pg-input-sm" name="options[choices]" id="' . $prefix . '_choices" rows="3">' . h(implode("\n", $labels)) . '</textarea></div>';
                break;

            case 'link':
                $out .= ws_wtable_kinds_field($column, $viewer, $prefix);
                break;

            case 'list':
                // Fixed once made, as the type is: a made column shows it.
                $of = $column ? ws_wtable_list_of($column) : 'text';
                $kinds = '';

                foreach (ws_wtable_list_kinds() as $kind => $label) {
                    $kinds .= '<option value="' . h($kind) . '"' . (($kind === $of) ? ' selected' : '') . '>' . h($label) . '</option>';
                }

                $out .= '<div class="mb-3"><label class="pg-field-label" for="' . $prefix . '_of">' . h((lang(array('string' => 'Items (of a list)', 'if_known' => true)) ?? lang('Items'))) . '</label>'
                    . '<select class="pg-input pg-input-sm" name="options[of]" id="' . $prefix . '_of"' . ($column ? ' disabled' : '') . '>' . $kinds . '</select></div>';
                break;

            case 'row':
                // The table its cells link to, among those the person reads;
                // fixed once made, as the type is.
                $linked = $column ? ws_wtable_link_table($column) : 0;
                $tables = '';

                foreach ($reached() as $item) {
                    $tables .= '<option value="' . (int) $item['id'] . '"' . (((int) $item['id'] === $linked) ? ' selected' : '') . '>'
                        . h(((int) $item['id'] === (int) $id) ? lang(array('string' => '{var:1} (this table)', 'vars' => $item['name'])) : $item['name']) . '</option>';
                }

                if (($linked > 0) && (strpos($tables, 'value="' . $linked . '" selected') === false)) {
                    $tables = '<option value="' . $linked . '" selected>' . h(lang('A table you do not read')) . '</option>' . $tables;
                }

                $out .= '<div class="mb-3"><label class="pg-field-label" for="' . $prefix . '_table">' . h(lang('Linked table')) . '</label>'
                    . '<select class="pg-input pg-input-sm" name="options[table]" id="' . $prefix . '_table"' . ($column ? ' disabled' : ' required') . '>' . $tables . '</select>'
                    . '<div class="pg-field-help">' . h(lang('A cell picks one of its rows, shown by its key or first text.')) . '</div></div>';
                break;

            case 'lookup':
                // The row link column and the linked column it shows, in one choice.
                $picked = $column ? implode(':', ws_wtable_lookup_parts($column)) : '';
                $picks = '';

                foreach (ws_wtable_lookup_choices($viewer, $columns) as $value => $label) {
                    $picks .= '<option value="' . h($value) . '"' . (($value === $picked) ? ' selected' : '') . '>' . h($label) . '</option>';
                }

                if (($picked !== '') && (strpos($picks, 'value="' . $picked . '" selected') === false)) {
                    $picks = '<option value="' . h($picked) . '" selected>' . h(ws_wtable_lookup_label($column, $columns, null)) . '</option>' . $picks;
                }

                $out .= '<div class="mb-3"><label class="pg-field-label" for="' . $prefix . '_pick">' . h(lang('Column of the linked row')) . '</label>'
                    . '<select class="pg-input pg-input-sm" name="options[pick]" id="' . $prefix . '_pick" required>'
                    . (($picks === '') ? '<option value="">' . h(lang('Add a row link column first.')) . '</option>' : $picks) . '</select>'
                    . '<div class="pg-field-help">' . h(lang('Shows that column of the row each cell links to; it is read, never written.')) . '</div></div>';
                break;

            case 'rollup':
                // The other table, its link to this table and the column, in
                // one choice; then the operation and the conditions.
                $rolled = $column ? ws_wtable_rollups(array('0' => $column)) : array();
                $rolled = $rolled['0'] ?? null;
                $picked = $rolled ? $rolled['table'] . ':' . $rolled['link'] . ':' . $rolled['column'] : '';
                $picks = '';

                $rollup_choices = $rollup_choices ?? ws_wtable_rollup_choices($viewer, $id, $reached());

                foreach ($rollup_choices as $value => $label) {
                    $picks .= '<option value="' . h($value) . '"' . (($value === $picked) ? ' selected' : '') . '>' . h($label) . '</option>';
                }

                if (($picked !== '') && (strpos($picks, 'value="' . $picked . '" selected') === false)) {
                    $picks = '<option value="' . h($picked) . '" selected>' . h(ws_wtable_rollup_column_label($viewer, $column)) . '</option>' . $picks;
                }

                $ops = '';

                foreach (ws_wtable_rollup_ops() as $op => $label) {
                    $ops .= '<option value="' . h($op) . '"' . (($op === ($rolled['op'] ?? 'sum')) ? ' selected' : '') . '>' . h($label) . '</option>';
                }

                $where = ($rolled && !empty($rolled['where'])) ? (string) json_encode($rolled['where'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
                $matches = '';

                foreach (array('all' => lang('Every condition holds'), 'any' => lang('Any condition holds')) as $match => $label) {
                    $matches .= '<option value="' . h($match) . '"' . (($match === ($rolled['match'] ?? 'all')) ? ' selected' : '') . '>' . h($label) . '</option>';
                }

                $out .= '<div class="mb-3"><label class="pg-field-label" for="' . $prefix . '_pick">' . h(lang('Rows that link here')) . '</label>'
                    . '<select class="pg-input pg-input-sm" name="options[pick]" id="' . $prefix . '_pick" required>'
                    . (($picks === '') ? '<option value="">' . h(lang('No table you read links to this table yet.')) . '</option>' : $picks) . '</select>'
                    . '<div class="pg-field-help">' . h(lang('The rows of another table whose row link points at this row, and the column to total.')) . '</div></div>'
                    . '<div class="mb-3"><label class="pg-field-label" for="' . $prefix . '_op">' . h(lang('Work out')) . '</label>'
                    . '<select class="pg-input pg-input-sm" name="options[op]" id="' . $prefix . '_op">' . $ops . '</select></div>'
                    . '<div class="mb-3"><label class="pg-field-label" for="' . $prefix . '_where">' . h(lang('Only the rows that meet')) . '</label>'
                    . '<input type="text" class="pg-input pg-input-sm font-monospace" name="options[where]" id="' . $prefix . '_where" placeholder="' . h('[{"column":12,"op":"eq","value":"paid"}]') . '" value="' . h($where) . '">'
                    . '<div class="pg-field-help">' . h(lang('Empty for every linked row; else a JSON list of conditions on the other table\'s columns, as the tables API takes them.')) . '</div></div>'
                    . '<div class="mb-3"><label class="pg-field-label" for="' . $prefix . '_match">' . h(lang('Conditions join')) . '</label>'
                    . '<select class="pg-input pg-input-sm" name="options[match]" id="' . $prefix . '_match">' . $matches . '</select></div>';
                break;

            case 'formula':
                $out .= '<div class="mb-3"><label class="pg-field-label" for="' . $prefix . '_expression">' . h(lang('Formula')) . '</label>'
                    . '<input type="text" class="pg-input pg-input-sm font-monospace" name="options[expression]" id="' . $prefix . '_expression" placeholder="' . h(lang('Price * Quantity')) . '" value="' . h((string) ($options['expression'] ?? '')) . '">'
                    . '<div class="pg-field-help">' . h(lang('Name other columns by their names.')) . '</div></div>';
                break;
        }

        // A text or number column may be the table's key.
        if (in_array($type, ws_wtable_key_types(), true)) {
            $out .= '<div class="form-field mb-3"><input type="hidden" name="options[key]" value="0"><input class="check" type="checkbox" name="options[key]" id="' . $prefix . '_key" value="1"' . (!empty($options['key']) ? ' checked' : '') . '>'
                . '<label class="small" for="' . $prefix . '_key">' . h(lang('The table\'s key: filled in and different on every row')) . '</label></div>';
        }

        return $out;
    };

    // A column's Change type form, and the cells that did not convert when
    // the last try was refused.
    $retype_form = function ($column_id, $column, $prefix) use ($self_url, $id, $retype_state) {
        $choices = ws_wtable_screen_retype_choices($column);
        $stopped = !empty($retype_state['flows']) && ((int) $retype_state['table'] === $id) && ((int) $retype_state['column'] === (int) $column_id);

        // A status column keeps its type; a save that takes a choice away
        // stops for its rows and for what names the choice.
        if (empty($choices)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype_flows.php');

            return $stopped ? ws_wtable_retype_flows_html((array) $retype_state['flows'], $column, $self_url) : '';
        }

        $options = '';

        foreach ($choices as $choice => $label) {
            $options .= '<option value="' . h($choice) . '">' . h($label) . '</option>';
        }

        $faults = '';

        if ((!empty($retype_state['faults']) || !empty($retype_state['flows'])) && ((int) $retype_state['table'] === $id) && ((int) $retype_state['column'] === (int) $column_id)) {
            $items = '';

            foreach ((array) $retype_state['faults'] as $fault) {
                $items .= '<li>' . h(ws_wtable_screen_retype_fault_text($fault)) . '</li>';
            }

            $more = (int) $retype_state['count'] - count((array) $retype_state['faults']);
            $faults = ((int) $retype_state['count'] === 0) ? '' : '<div class="alert theme-danger small mt-3" role="alert" id="ws-wt-retype-' . (int) $column_id . '">'
                . '<p class="fw-semibold mb-2">' . h((((int) $retype_state['count'] === 1) ? lang('1 cell does not fit the new type:') : lang(array('string' => '{var:1} cells do not fit the new type:', 'vars' => (int) $retype_state['count'])))) . '</p>'
                . '<ul class="mb-0">' . $items . '</ul>'
                . (($more > 0) ? '<p class="mb-0 mt-2">' . h(lang(array('string' => 'And {var:1} more.', 'vars' => $more))) . '</p>' : '')
                . '</div>';
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype_flows.php');

            $faults .= ws_wtable_retype_flows_html((array) ($retype_state['flows'] ?? array()), $column, $self_url);
        }

        return '<form method="post" action="' . h($self_url) . '" class="disable_shortcut mt-4 pt-3 border-top" data-ws-confirm="' . h(lang(array('string' => 'Change the type of {var:1}? Every cell is converted; if one does not fit, nothing changes and those cells are listed.', 'vars' => $column['name']))) . ' ' . h(lang('Flows and pages of the site that use the column are named before anything changes.')) . '">
                ' . get_token_field() . '
                <input type="hidden" name="wt_action" value="column_retype">
                <input type="hidden" name="wt_table" value="' . $id . '">
                <input type="hidden" name="wt_column" value="' . (int) $column_id . '">
                <p class="small fw-semibold mb-2">' . h(lang('Change type')) . '</p>
                <div class="d-flex flex-wrap gap-3 align-items-end">
                    <div><label class="pg-field-label" for="' . $prefix . '_to">' . h(lang('New type')) . '</label>
                        <select class="pg-input pg-input-sm" name="to" id="' . $prefix . '_to">' . $options . '</select></div>
                    <div><label class="pg-field-label" for="' . $prefix . '_retype_decimals">' . h(lang('Decimals')) . '</label>
                        <input type="number" class="pg-input pg-input-sm" name="decimals" id="' . $prefix . '_retype_decimals" min="0" max="6" placeholder="' . h(lang('Default')) . '"></div>
                    <button type="submit" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Change type')) . '</button>
                </div>
                <div class="pg-field-help">' . h(lang('Decimals count for a number or money only.')) . '</div>
            </form>' . $faults;
    };

    // The columns.
    $column_list = '';

    foreach ($columns as $column_id => $column) {
        $line = '<div class="d-flex align-items-center gap-3">'
            . '<div class="flex-grow-1 min-w-0"><span class="fw-semibold">' . h($column['name']) . '</span> <span class="small fg-secondary">· ' . h($types[$column['type']] ?? $column['type'])
            . (($column['type'] === 'row') ? ' · ' . h((string) (ws_wtable_link_table_read($viewer, ws_wtable_link_table($column))['name'] ?? lang('A table you do not read'))) : '')
            . (($column['type'] === 'lookup') ? ' · ' . h(ws_wtable_lookup_column_label($viewer, $column, $columns)) : '')
            . (($column['type'] === 'rollup') ? ' · ' . h(ws_wtable_rollup_column_label($viewer, $column)) : '') . '</span>'
            . (ws_wtable_is_key($column) ? ' <span class="badge theme-secondary fw-normal"><i class="bi bi-key me-1" aria-hidden="true"></i>' . h(lang('Key')) . '</span>' : '') . '</div>';

        if ($can_write) {
            $line .= ws_wtable_screen_action_button(array('action' => 'column_delete', 'column' => (int) $column_id), lang('Delete'), 'bi-trash',
                lang(array('string' => 'Delete the column {var:1}? Its cells cannot be brought back.', 'vars' => $column['name'])));
        }

        $line .= '</div>';

        if ($can_write) {
            $prefix = 'ws_wt_col_' . (int) $column_id;
            $refused_here = $retype_state && ((int) $retype_state['table'] === $id) && ((int) $retype_state['column'] === (int) $column_id);
            $line = '<details class="py-3 border-bottom" id="ws-wt-col-' . (int) $column_id . '"' . ($refused_here ? ' open' : '') . '><summary class="list-unstyled">' . $line . '</summary>
                <form method="post" action="' . h($self_url) . '" class="disable_shortcut mt-3">
                    ' . get_token_field() . '
                    <input type="hidden" name="wt_action" value="column_update">
                    <input type="hidden" name="wt_table" value="' . $id . '">
                    <input type="hidden" name="wt_column" value="' . (int) $column_id . '">
                    <div class="mb-3"><label class="pg-field-label" for="' . $prefix . '_name">' . h(lang('Name')) . '</label>
                        <input type="text" class="pg-input pg-input-sm" name="name" id="' . $prefix . '_name" value="' . h($column['name']) . '" maxlength="' . (int) ws_wtable_limits()['name'] . '" required></div>
                    ' . $option_fields($column['type'], $column, $prefix) . '
                    <button type="submit" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Save')) . '</button>
                </form>' . ($refused_here ? ws_wtable_screen_column_refused_html($retype_state) : '') . $retype_form($column_id, $column, $prefix) . '
            </details>';
        } else {
            $line = '<div class="py-3 border-bottom">' . $line . '</div>';
        }

        $column_list .= $line;
    }

    $new_column = '';

    if ($can_write) {
        $type_options = '';
        $type_fields = '';

        foreach ($types as $type => $label) {
            $type_options .= '<option value="' . h($type) . '">' . h($label) . '</option>';
            $fields = $option_fields($type, null, 'ws_wt_new_' . $type);

            if ($fields !== '') {
                $type_fields .= '<fieldset class="ws-wt-type-options d-none" data-type="' . h($type) . '" disabled>' . $fields . '</fieldset>';
            }
        }

        $new_column = '
                    <form method="post" action="' . h($self_url) . '" class="disable_shortcut mt-5" id="ws-wt-new-column">
                        ' . get_token_field() . '
                        <input type="hidden" name="wt_action" value="column_create">
                        <input type="hidden" name="wt_table" value="' . $id . '">
                        <h3 class="h6">' . h(lang('New column')) . '</h3>
                        <div class="mb-3"><label class="pg-field-label" for="ws_wt_new_column_name">' . h(lang('Name')) . '</label>
                            <input type="text" class="pg-input pg-input-sm" name="name" id="ws_wt_new_column_name" maxlength="' . (int) ws_wtable_limits()['name'] . '" required></div>
                        <div class="mb-3"><label class="pg-field-label" for="ws_wt_new_column_type">' . h(lang('Type')) . '</label>
                            <select class="pg-input pg-input-sm" name="type" id="ws_wt_new_column_type">' . $type_options . '</select>
                            <div class="pg-field-help">' . h(lang('Text, number, money, date, list and checkbox columns can change type later; the other types cannot.')) . '</div></div>
                        ' . $type_fields . '
                        <button type="submit" class="pg-button pg-button-fill pg-button-sm">' . h(lang('Add column')) . '</button>
                    </form>' . (($retype_state && ((int) $retype_state['table'] === $id) && ((int) $retype_state['column'] === 0)) ? ws_wtable_screen_column_refused_html($retype_state) : '');
    }

    $columns_card = ws_wtable_screen_drawer('ws-wt-columns', 'bi-layout-three-columns', 'blue', lang('Columns'),
        (($column_list !== '') ? $column_list : '<p class="small fg-secondary mb-0">' . h(lang('No column yet')) . '</p>') . $new_column);

    // Rows from a file.
    $import_rows_card = ($can_write && !empty($columns) && !$kept) ? ws_wtable_screen_drawer('ws-wt-import-rows', 'bi-file-earmark-arrow-up', 'teal', lang('Import'),
        '<h6 class="pg-group-label mt-0">' . h(lang('Rows from a file')) . '</h6>'
        . $import_upload($id, lang('A CSV, Excel or OpenDocument file whose first row names the columns: each fills the column of its name.'))
        . ($workspace_on ? '<h6 class="pg-group-label mt-5" id="ws-wt-import-note-rows">' . h(lang('Rows from a note')) . '</h6>'
        . $import_note_later : '')) : '';

    // The name and description.
    $details_card = $can_write ? ws_wtable_screen_drawer('ws-wt-details', 'bi-card-text', 'gray', lang('Name and description'), '
                    <form method="post" action="' . h($self_url) . '" class="disable_shortcut">
                        ' . get_token_field() . '
                        <input type="hidden" name="wt_action" value="table_update">
                        <input type="hidden" name="wt_table" value="' . $id . '">
                        <div class="mb-3"><label class="pg-field-label" for="ws_wt_name">' . h(lang('Name')) . '</label>
                            <input type="text" class="pg-input pg-input-sm" name="name" id="ws_wt_name" value="' . h($table['name']) . '" maxlength="' . (int) ws_wtable_limits()['name'] . '" required></div>
                        <div class="mb-3"><label class="pg-field-label" for="ws_wt_description">' . h(lang('Description')) . '</label>
                            <textarea class="pg-input pg-input-sm" name="description" id="ws_wt_description" rows="2" maxlength="' . (int) ws_wtable_limits()['description'] . '">' . h($table['description']) . '</textarea></div>
                        <button type="submit" class="pg-button pg-button-fill pg-button-sm">' . h(lang('Save')) . '</button>
                    </form>') : '';

    // The shares.
    $share_lines = '';
    $channel_shares = 0;

    foreach ((array) ws_wtable_shares_list($viewer, $table) as $share) {
        $is_channel = ((string) $share['target_type'] === 'channel');
        $channel_shares += $is_channel ? 1 : 0;
        $name = ((string) $share['name'] !== '') ? ($is_channel ? '#' : '') . $share['name'] : ($is_channel ? lang('A channel you do not read') : lang('A former colleague'));

        $share_lines .= '<div class="d-flex align-items-center gap-3 py-2 border-bottom">'
            . '<i class="bi ' . ($is_channel ? 'bi-hash' : 'bi-person') . ' opacity-75" aria-hidden="true"></i>'
            . '<div class="flex-grow-1 min-w-0 text-truncate">' . h($name) . '</div>'
            . '<span class="badge ' . (((string) $share['gives'] === '') ? 'theme-warning' : 'theme-secondary') . ' fw-normal">'
            . h(((string) $share['gives'] === '') ? lang('Gives nothing now') : ($levels[(string) $share['level']] ?? '')) . '</span>'
            . ($can_manage ? ws_wtable_screen_action_button(array('action' => 'share_remove', 'share' => (int) $share['id']), lang('Take back'), 'bi-x-lg', lang(array('string' => 'Take the share with {var:1} back?', 'vars' => $name))) : '')
            . '</div>';
    }

    $share_form = '';

    if ($can_manage) {
        $targets = '<option value="">' . h(lang('Choose…')) . '</option><optgroup label="' . h(lang('Colleagues')) . '">';

        foreach ($team as $person) {
            // Nobody owns a channel's table: its maker may be shared with.
            if (($home !== null) || ((int) $person['id'] !== (int) $table['user_id'])) {
                $targets .= '<option value="user:' . (int) $person['id'] . '">' . h($person['name']) . '</option>';
            }
        }

        $targets .= '</optgroup>' . ($workspace_on ? '<optgroup label="' . h(lang('Channels')) . '">' : '');

        foreach ($workspace_on ? $channels_read() : array() as $channel) {
            if (in_array((string) $channel['kind'], array('public', 'private'), true) && empty($channel['archived']) && (($home === null) || ((int) $channel['id'] !== (int) $home['id']))) {
                $targets .= '<option value="channel:' . (int) $channel['id'] . '">#' . h($channel['name']) . '</option>';
            }
        }

        $targets .= $workspace_on ? '</optgroup>' : '';
        $level_options = '';

        foreach ($levels as $level => $label) {
            $level_options .= '<option value="' . h($level) . '">' . h($label) . '</option>';
        }

        $share_form = '
                    <form method="post" action="' . h($self_url) . '" class="disable_shortcut mt-5">
                        ' . get_token_field() . '
                        <input type="hidden" name="wt_action" value="share_set">
                        <input type="hidden" name="wt_table" value="' . $id . '">
                        <div class="mb-3"><label class="pg-field-label" for="ws_wt_share_target">' . h($workspace_on ? lang('Share with') : lang('Colleague to share with')) . '</label>
                            <select class="pg-input pg-input-sm" name="target" id="ws_wt_share_target" required data-pg-combobox>' . $targets . '</select></div>
                        <div class="mb-3"><label class="pg-field-label" for="ws_wt_share_level">' . h(lang('They may')) . '</label>
                            <select class="pg-input pg-input-sm" name="level" id="ws_wt_share_level">' . $level_options . '</select>
                            <div class="pg-field-help">' . h($workspace_on ? lang('A channel\'s readers can only view the table. Sharing again with the same one changes what they may do.') : lang('Sharing again with the same person changes what they may do.')) . '</div></div>
                        <button type="submit" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Share')) . '</button>
                    </form>';
    }

    // What a save of the Share window did, said in the window under its
    // title (?said=, set by the save's way back), as the Site Settings
    // dialog says its save; the head's toast stands behind the window.
    $shares_said = ws_wtable_screen_said_html((string) ($_GET['said'] ?? ''));
    $team_body = (($share_lines !== '') ? $share_lines : '<p class="small fg-secondary mb-0">' . h(($home !== null) ? lang('Nobody outside the channel reaches this table.') : lang('Nobody else reaches this table.')) . '</p>') . $share_form;

    if ($can_manage && pg_data_site_ready()) {
        // Two tabs for whoever manages the table: Team, the shares as
        // before, and Site access, saved by the foot's Save.
        $tab = function ($key, $label, $selected) {
            return '<button type="button" class="pg-seg-item' . ($selected ? ' active' : '') . '" role="tab" id="ws-wt-share-tab-' . $key . '" aria-controls="ws-wt-share-pane-' . $key . '"'
                . ' aria-selected="' . ($selected ? 'true' : 'false') . '"' . ($selected ? '' : ' tabindex="-1"') . ' data-ws-share-tab="' . $key . '">' . h($label) . '</button>';
        };
        $site_search = pg_user_picker_may_search(USER_ROLE) ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/user_search_action.php' : '';

        $shares_card = ws_wtable_screen_drawer('ws-wt-shares', 'bi-share', 'violet', lang('Share'),
            '<div class="pg-seg pg-list-seg flex-shrink-0 mb-5" role="tablist" aria-label="' . h(lang('Share')) . '">' . $tab('team', lang('Team'), true) . $tab('site', lang('Site access'), false) . '</div>'
            . '<div role="tabpanel" id="ws-wt-share-pane-team" aria-labelledby="ws-wt-share-tab-team">' . $team_body . '</div>'
            . '<div role="tabpanel" id="ws-wt-share-pane-site" aria-labelledby="ws-wt-share-tab-site" hidden><div id="ws-wt-site-access">'
            . (is_string($_GET['site_problem'] ?? null) ? '<div class="alert theme-danger small py-3 mb-5" role="alert">' . h(pg_data_site_problem_text(array((string) $_GET['site_problem']))) . '</div>'
                : (is_string($_GET['site_refused'] ?? null) ? '<div class="alert theme-danger small py-3 mb-5" role="alert">' . h(ws_wtable_screen_error_text((string) $_GET['site_refused'])) . '</div>' : ''))
            . pg_data_site_access_pane($table, $columns, pg_data_site_people_named($id), $self_url, $site_search) . pg_data_site_tab_script() . '</div></div>',
            $shares_said . pg_data_site_foot_html());
    } else {
        $shares_card = ws_wtable_screen_drawer('ws-wt-shares', 'bi-share', 'violet', lang('Shared with'), $team_body, $shares_said);
    }

    // The table's deleted rows: restored at the end of the table, or deleted
    // for good, until the bin lets them go.
    $bin_card = '';

    if (!empty($bin_rows)) {
        $bin_lines = '';

        foreach ($bin_rows as $row) {
            $summary = ws_wtable_screen_bin_summary($columns, (array) $row['cells'], $people);
            $bin_lines .= '
                    <li class="d-flex align-items-start gap-2 py-2 border-bottom">
                        <div class="flex-grow-1 min-w-0">
                            <div class="small text-truncate">' . h(($summary !== '') ? $summary : lang('An empty row')) . '</div>
                            <div class="small fg-secondary">' . h(lang(array('string' => 'Deleted by {var:1}, {var:2} · deleted for good on {var:3}', 'vars' => array(
                                $people[(int) $row['deleted_by']]['name'] ?? lang('somebody'), ws_time_label((int) $row['deleted_at']), pg_short_time_text((int) $row['expires_at'], 'date'))))) . '</div>
                        </div>
                        <button type="button" class="pg-icon-button pg-icon-button-sm ws-wt-action" data-action="row_restore" data-bin="' . (int) $row['bin_id'] . '" title="' . h(lang('Restore')) . '" aria-label="' . h(lang('Restore')) . '"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></button>
                        ' . ws_wtable_screen_action_button(array('action' => 'bin_row_delete', 'bin' => (int) $row['bin_id']), lang('Delete for good'), 'bi-x-lg', lang('Delete this row for good? It cannot be brought back.')) . '
                    </li>';
        }

        $bin_card = ws_wtable_screen_drawer('ws-wt-deleted-rows', 'bi-trash', 'gray', lang(array('string' => 'Deleted rows ({var:1})', 'vars' => count($bin_rows))),
            '<p class="small fg-secondary">' . h(lang(array('string' => 'A deleted row stays here for {var:1} days. Restored, it comes back at the end of the table.', 'vars' => $bin_days))) . '</p>
                    <ul class="list-unstyled mb-0">' . $bin_lines . '</ul>');
    }

    $home_card = $workspace_on ? ws_wtable_home_drawer($viewer, $table, $self_url, $can_manage ? $channels_read() : null) : '';
    $owner_note = '';
    $problems = ws_wtable_workspace_problems($workspace_on, ($home !== null) ? (string) $home['name'] : null, $channel_shares);

    if (!empty($problems)) {
        // A channel's tie kept from the Workspace's days, as a flow's box
        // that needs the Workspace shows its problem.
        $owner_note = '<div class="alert theme-warning small py-3 mb-5" role="alert">' . implode('<br>', array_map('h', $problems)) . '</div>';
    } elseif ($home !== null) {
        $owner_note = ws_wtable_home_note($home, (string) $table['access']);
    } elseif (!$can_manage) {
        $owner = ws_people(array((int) $table['user_id']));
        $owner_note = '<p class="small fg-secondary mb-5"><i class="bi bi-person me-1" aria-hidden="true"></i>'
            . h(lang(array('string' => '{var:1}\'s table · {var:2}', 'vars' => array($owner[(int) $table['user_id']]['name'] ?? '', $access_labels[$table['access']] ?? '')))) . '</p>';
    }

    // The canvases whose live page uses the table, under its title.
    $canvas_uses = $workspace_on ? (ws_canvas_uses($viewer, array((int) $table['id']))[(int) $table['id']] ?? array()) : array();
    $canvas_note = empty($canvas_uses) ? ''
        : '<p class="small fg-secondary mb-5 d-flex flex-wrap align-items-center gap-2"><span>' . h(lang('Canvases that use it')) . '</span>' . ws_canvas_uses_html($canvas_uses, 10) . '</p>';

    // The views in the bar: Table, Board while a status column groups the
    // board, Calendar while a date column dates the rows. Every view keeps
    // the query bar's filter and sort.
    $views = array();
    $view_choices = array('table' => array(lang('Table'), 'bi-table', $query_qs));

    if ($board_id > 0) {
        $view_choices['board'] = array(lang('Board'), 'bi-kanban', '&view=board&by=' . $board_id . $query_qs);
    }

    if ($calendar_id > 0) {
        $view_choices['calendar'] = array(lang('Calendar'), 'bi-calendar3', ws_wtable_calendar_qs($calendar_id, $calendar_month) . $query_qs);
    }

    if (!empty($columns)) {
        $view_choices['gallery'] = array(lang('Gallery'), 'bi-grid-3x2-gap', ws_wtable_gallery_qs($gallery_id) . $query_qs);
    }

    if (count($view_choices) > 1) {
        $view_here = $on_board ? 'board' : ($on_calendar ? 'calendar' : ($on_gallery ? 'gallery' : 'table'));

        foreach ($view_choices as $key => $view) {
            $views[] = array('label' => $view[0], 'icon' => $view[1], 'here' => ($key === $view_here), 'url' => $table_url . $view[2]);
        }
    }

    if ($on_board) {
        $by = '';

        // More than one status column: which one the board groups by.
        if (count($status_columns) > 1) {
            $by = '<div class="pg-seg pg-seg-wrap" role="group" aria-label="' . h(lang('Group by')) . '">';

            foreach ($status_columns as $column_id => $name) {
                $by .= '<a class="pg-seg-item' . (($column_id === $board_id) ? ' is-active" aria-current="page' : '') . '" href="' . h($table_url . '&view=board&by=' . $column_id . $query_qs) . '">' . h($name) . '</a>';
            }

            $by .= '</div>';
        }

        $texts = ws_channel_board_js_strings();
        $texts['cb_more_done'] = ws_js_template('{var:1} more', 1);
        $texts['loading'] = lang('Loading…');
        $texts['error_generic'] = lang('Something went wrong. Please try again.');
        $config = array(
            'read'     => $table_url . '&board_json=1&by=' . $board_id . ($query_on ? '&' . http_build_query(ws_wtable_query_params($screen_query)) : ''),
            'write'    => $self_url,
            'open'     => $table_url . '&row=',
            'token'    => (string) ($_SESSION['software']['token'] ?? ''),
            'table'    => $id,
            'column'   => $board_id,
            'texts'    => $texts,
        );

        $body = '
    ' . $owner_note . '
    <div class="card mb-5" id="ws-wt-board">
        <div class="card-header d-flex flex-wrap align-items-center gap-3"><h2 class="h6 mb-0 flex-grow-1"><i class="bi bi-kanban me-1" aria-hidden="true"></i>'
            . h($query_on && !empty($query['where'])
                ? lang(array('string' => '{var:1} of {var:2} row{suffix:2}', 'vars' => array(count((array) $query_rows), (int) $table['row_count']), 'suffix' => array('', ((int) $table['row_count'] === 1) ? '' : 's')))
                : lang(array('string' => '{var:1} row{suffix:1}', 'vars' => (int) $table['row_count'], 'suffix' => ((int) $table['row_count'] === 1) ? '' : 's'))) . '</h2>' . $by . '</div>
        <div class="card-body ws-wt-board"><div class="small fg-secondary">' . h(lang('Loading…')) . '</div></div>
    </div>';

        $board_script = pg_js_bundle_tags('assets/js/workspace_board_channel.min.js') . '
<script type="application/json" id="ws-wt-board-config">' . str_replace('</', '<\\/', (string) pg_json_encode_answer($config)) . '</script>
<script>
(function () {
    // The board reads the table\'s cards and writes a moved card\'s status
    // through this screen; a card opens its row in the table view.
    var config = JSON.parse(document.getElementById("ws-wt-board-config").textContent);
    function answer(response) {
        return response.json().catch(function () { return { ok: false, message: config.texts.error_generic }; });
    }
    function start() {
        var pane = document.querySelector("#ws-wt-board .ws-wt-board");
        if (!window.PGWsChannelBoard || !window.PGWsChannelBoard.mountSource) {
            pane.textContent = config.texts.error_generic;
            return;
        }
        window.PGWsChannelBoard.mountSource(pane, {
            texts: config.texts,
            load: function (options) {
                return fetch(config.read + (options.all ? "&all=1" : ""), { credentials: "same-origin" }).then(function (response) {
                    if (!response.ok) { throw new Error(config.texts.error_generic); }
                    return response.json();
                });
            },
            move: function (item, drop) {
                var body = new FormData();
                body.append("token", config.token);
                body.append("wt_action", "row_status");
                body.append("wt_table", config.table);
                body.append("wt_column", config.column);
                body.append("wt_row", item.id);
                body.append("revision", item.revision);
                body.append("value", drop);
                return fetch(config.write, { method: "POST", body: body, credentials: "same-origin" }).then(answer).then(function (data) {
                    if (!data.ok) { throw new Error(data.message); }
                    return data.message;
                });
            },
            open: function (item) {
                window.location.href = config.open + item.id + "#ws-wt-row-form";
            }
        });
    }
    if (document.readyState === "loading") { document.addEventListener("DOMContentLoaded", start); } else { start(); }
})();
</script>';
    } elseif ($on_gallery) {
        // The rows count and, with more than one column to take covers
        // from, which one gives them.
        $cover_columns = ws_wtable_gallery_cover_columns($columns);
        $by = '';

        if (count($cover_columns) > 1) {
            $by = '<div class="pg-seg pg-seg-wrap" role="group" aria-label="' . h(lang('Picture column')) . '">';

            foreach ($cover_columns as $column_id => $name) {
                $by .= '<a class="pg-seg-item' . (($column_id === $gallery_id) ? ' is-active" aria-current="page' : '') . '" href="' . h($table_url . $query_qs . ws_wtable_gallery_qs($column_id)) . '">' . h($name) . '</a>';
            }

            $by .= '</div>';
        }

        $gallery_page = ws_wtable_query_page($gallery_rows, $gallery_from, WS_WTABLE_GALLERY_CARDS);
        $gallery_rows = ws_wtable_joined_fill($viewer, $columns, $gallery_page['rows'], $linked_kept);
        $gallery_lookups = ws_wtable_joined_targets($viewer, $columns);
        $gallery_person_ids = ws_wtable_lookup_person_ids($gallery_lookups, $gallery_rows);

        foreach ($gallery_rows as $row) {
            foreach ($columns as $column_id => $column) {
                if (($column['type'] === 'person') && !empty($row['cells'][$column_id])) {
                    $gallery_person_ids[] = (int) $row['cells'][$column_id];
                }
            }
        }

        $gallery_people = ws_wtable_people_with_lookups(ws_wtable_people_with_links(empty($gallery_person_ids) ? array() : ws_people(array_unique($gallery_person_ids)),
            ws_wtable_link_texts($viewer, $columns, $gallery_rows, $linked_kept)), $gallery_lookups);
        $gallery_people = ws_wtable_people_with_records($gallery_people, ws_wtable_record_names($viewer, $columns, $gallery_rows));
        $cards = array();

        foreach ($gallery_rows as $row) {
            $cards[] = ws_wtable_gallery_card($row, $columns, $gallery_id, $gallery_people);
        }

        $gallery_base = $table_url . $query_qs . $gallery_qs;
        $gallery_pager = '';

        if ($gallery_from > 0) {
            $gallery_pager .= '<a class="pg-button pg-button-ghost pg-button-sm" href="' . h($gallery_base) . '"><i class="bi bi-chevron-double-left" aria-hidden="true"></i>' . h(lang('First page')) . '</a>';
        }

        if ($gallery_page['next'] !== null) {
            $gallery_pager .= '<a class="pg-button pg-button-ghost pg-button-sm ms-auto" href="' . h($gallery_base . '&from=' . (int) $gallery_page['next']) . '">' . h(lang('Next page')) . '<i class="bi bi-chevron-right" aria-hidden="true"></i></a>';
        }

        if (!empty($cards)) {
            $gallery_body = ws_wtable_gallery_style() . ws_wtable_gallery_html($cards, ws_wtable_gallery_covers($viewer, $gallery_rows, $gallery_id),
                ($row_form !== '') ? $table_url . $page_qs . '&row=' : '')
                . (($gallery_pager !== '') ? '<div class="d-flex flex-wrap align-items-center gap-3 mt-5">' . $gallery_pager . '</div>' : '');
        } else {
            $gallery_body = ws_wtable_screen_rows_empty($query_on ? 'query' : 'rows', $can_write);
        }

        $body = $import_card . '
        ' . $owner_note . $canvas_note . '
        <div class="card mb-5" id="ws-wt-gallery">
            <div class="card-header d-flex flex-wrap align-items-center gap-3"><h2 class="h6 mb-0 flex-grow-1"><i class="bi bi-grid-3x2-gap me-1" aria-hidden="true"></i>'
                . h($query_on && !empty($query['where'])
                    ? lang(array('string' => '{var:1} of {var:2} row{suffix:2}', 'vars' => array($gallery_count, (int) $table['row_count']), 'suffix' => array('', ((int) $table['row_count'] === 1) ? '' : 's')))
                    : lang(array('string' => '{var:1} row{suffix:1}', 'vars' => (int) $table['row_count'], 'suffix' => ((int) $table['row_count'] === 1) ? '' : 's'))) . '</h2>' . $by . '</div>
            <div class="card-body">' . $gallery_body . '</div>
        </div>
        ' . $row_form;

    } elseif ($on_calendar) {
        // The month's arrows and "This month", the month's name, and the
        // date column it reads when the table has more than one.
        list($month_before, $month_after) = ws_wtable_calendar_month_steps($calendar_month);
        $calendar_url = $table_url . $query_qs . '&view=calendar&by=' . $calendar_id . '&month=';
        $steps = '<div class="ws-bar-steps">'
            . '<a class="pg-icon-button pg-icon-button-sm" href="' . h($calendar_url . $month_before) . '" title="' . h(lang('Previous month')) . '" aria-label="' . h(lang('Previous month')) . '"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>'
            . '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h($calendar_url . date('Y-m')) . '"' . (($calendar_month === date('Y-m')) ? ' aria-current="date"' : '') . '>' . h(lang('This month')) . '</a>'
            . '<a class="pg-icon-button pg-icon-button-sm" href="' . h($calendar_url . $month_after) . '" title="' . h(lang('Next month')) . '" aria-label="' . h(lang('Next month')) . '"><i class="bi bi-chevron-right" aria-hidden="true"></i></a>'
            . '</div>';
        $date_columns = ws_wtable_calendar_date_columns($columns);
        $by = '';

        if (count($date_columns) > 1) {
            $by = '<div class="pg-seg pg-seg-wrap" role="group" aria-label="' . h(lang('Date column')) . '">';

            foreach ($date_columns as $column_id => $name) {
                $by .= '<a class="pg-seg-item' . (($column_id === $calendar_id) ? ' is-active" aria-current="page' : '') . '" href="' . h($table_url . $query_qs . '&view=calendar&by=' . $column_id . '&month=' . $calendar_month) . '">' . h($name) . '</a>';
            }

            $by .= '</div>';
        }

        $calendar_rows = $query_on ? $query_rows : ws_wtable_rows($id, $columns);

        $calendar_days = ws_wtable_calendar_days($calendar_month, date('Y-m-d'));
        $placed = ws_wtable_calendar_place($columns, $calendar_rows, $calendar_id, $calendar_days, (int) $screen_query['sort'] > 0);
        $calendar_base = $table_url . $query_qs . $calendar_qs;
        $grid = ws_wtable_calendar_grid_html($calendar_days, $placed,
            ($row_form !== '') ? $calendar_base . '&row=' : '', ($row_form !== '') ? $calendar_base . '&new=' : '');

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calendar.php');

        $body = $import_card . '
        ' . $owner_note . $canvas_note . '
        <div class="card mb-5" id="ws-wt-calendar" data-ws-wt-cal-field="ws_wt_cell_' . (int) $calendar_id . '">
            <div class="card-header d-flex flex-wrap align-items-center gap-3">' . $steps
                . '<h2 class="h6 mb-0 flex-grow-1"><i class="bi bi-calendar3 me-1" aria-hidden="true"></i>' . h(ws_calendar_month_label($calendar_month)) . '</h2>' . $by . '</div>
            <div class="card-body p-0">' . ws_wtable_calendar_style() . $grid . '</div>'
            . (($placed['undated'] > 0) ? '<div class="card-footer small fg-secondary">' . h(lang(array('string' => 'Rows without a date: {var:1}', 'vars' => (int) $placed['undated']))) . '</div>' : '') . '
        </div>
        ' . $row_form;

    } else {

        $body = $import_card . '
        ' . $owner_note . $canvas_note . (((string) $table['description'] !== '') ? '<p class="fg-secondary mb-5" style="white-space: pre-line;">' . h($table['description']) . '</p>' : '') . '
        <div class="card mb-5" id="ws-wt-rows">
            <div class="card-header d-flex align-items-center gap-3"><h2 class="h6 mb-0 flex-grow-1"><i class="bi bi-table me-1" aria-hidden="true"></i>'
                . h($query_on && !empty($query['where'])
                    ? lang(array('string' => '{var:1} of {var:2} row{suffix:2}', 'vars' => array(count((array) $query_rows), (int) $table['row_count']), 'suffix' => array('', ((int) $table['row_count'] === 1) ? '' : 's')))
                    : lang(array('string' => '{var:1} row{suffix:1}', 'vars' => (int) $table['row_count'], 'suffix' => ((int) $table['row_count'] === 1) ? '' : 's'))) . '</h2></div>
            <div class="card-body' . (empty($rows_grid) ? '' : ' p-0') . '">' . $rows_body . '</div>
        </div>
        ' . $row_form;

    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_choices.php');

    // The drawers "⋯" opens, on both views: the board's menu reaches the
    // columns and the shares as the table's does.
    $body .= $columns_card . (($can_write && $retype_state && ((int) $retype_state['table'] === $id)) ? ws_wtable_choice_question_html((array) ($retype_state['flows'] ?? array()), $self_url) : '') . $import_rows_card . $details_card . $shares_card . $home_card . $bin_card;

    // Run from table: the window that names the columns a draft flow is
    // made of, pre-filled by type; nothing of it is kept on the table.
    $flow_window = '';
    $flow_item = null;

    if ($workspace_on && ws_flows_ready() && ws_can_schedule($viewer) && !empty($columns)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_flow.php');

        $prefill = ws_wtable_flow_prefill($columns);
        $flow_fields = '';
        $has_text = in_array('text', array_column($columns, 'type'), true);
        $hint = array(
            'step'   => lang('A text column: each row with a step becomes a task.'),
            'person' => lang('The person the task is given to.'),
            'days'   => lang('Days the task is due after it becomes ready.'),
            'after'  => lang('The row number the step comes after; the row before when empty.'),
        );

        foreach (ws_wtable_flow_roles() as $role => $part) {
            $options = $part['required'] ? '' : '<option value="0">' . h(lang('None')) . '</option>';

            foreach ($columns as $column_id => $column) {
                if ($column['type'] === $part['type']) {
                    $options .= '<option value="' . (int) $column_id . '"' . (((int) $column_id === $prefill[$role]) ? ' selected' : '') . '>' . h($column['name']) . '</option>';
                }
            }

            $flow_fields .= '
                        <div class="mb-3">
                            <label class="pg-field-label" for="ws_wt_flow_' . $role . '">' . h($part['label']) . '</label>
                            <select class="pg-input pg-input-sm" name="flow_map[' . $role . ']" id="ws_wt_flow_' . $role . '" aria-describedby="ws_wt_flow_' . $role . '_hint"' . ($part['required'] ? ' required' : '') . '>' . $options . '</select>
                            <div class="pg-field-help" id="ws_wt_flow_' . $role . '_hint">' . h($hint[$role]) . '</div>
                        </div>';
        }

        $flow_item = array('label' => lang('Run from table'), 'icon' => 'bi-diagram-3', 'attrs' => 'data-bs-toggle="dialog" data-bs-target="#ws_wt_flow"');
        $flow_window = '
    <dialog class="dialog pg-dialog-centered" id="ws_wt_flow" aria-labelledby="ws_wt_flow_title">
        <form method="post" action="' . h($self_url) . '" class="d-contents disable_shortcut">
            ' . get_token_field() . '
            <input type="hidden" name="wt_action" value="flow_from_table">
            <input type="hidden" name="wt_table" value="' . $id . '">
            <div class="dialog-header">
                <h5 class="dialog-title" id="ws_wt_flow_title">' . h(lang('Run from table')) . '</h5>
                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
            </div>
            <div class="dialog-body">
                <p class="small fg-secondary">' . h(lang('The rows become a draft flow of yours: a task for each step, in row order. Review it on the canvas and publish it to run it.')) . '</p>
                ' . ($has_text ? $flow_fields : '<p class="small mb-0">' . h(lang('Add a text column that names each step first.')) . '</p>') . '
            </div>
            <div class="dialog-footer">
                <button type="button" class="pg-button pg-button-ghost pg-button-sm" data-bs-dismiss="dialog">' . h(lang('Cancel')) . '</button>
                ' . ($has_text ? '<button type="submit" class="pg-button pg-button-fill pg-button-sm">' . h(lang('Make the draft flow')) . '</button>' : '') . '
            </div>
        </form>
    </dialog>';
    }

    // "Show on a canvas": a new canvas with the table as one data layer, in
    // the table's channel for whoever reads it and may post there; a table
    // of no channel asks for the channel when the canvas is sent.
    $show = $workspace_on ? pg_image_editor_data_show_check($viewer, (int) $table['id']) : array('code' => 'workspace');
    $show_items = ($show['code'] === '') ? pg_image_editor_data_show_items() : array();
    $show_assets = '';

    if ($show['code'] === '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/library.php');

        $show_assets = pg_image_editor_data_show_assets(pg_image_editor_data_show_config($show['table'], $show['channel'], $show['channel'] ? array() : ws_library_channels($viewer, $channels_read())));
    }

    // The bar: New row, the views, "Filter" on the table view, and "⋯" with
    // the rest; the cards that stood beside the rows open as drawers from it.
    $menu = $show_items;

    if (!empty($menu)) {
        $menu[] = array('divider' => true);
    }

    if ($flow_item !== null) {
        $menu[] = $flow_item;
    }

    if ($import_rows_card !== '') {
        $menu[] = array('label' => lang('Import'), 'icon' => 'bi-file-earmark-arrow-up', 'drawer' => 'ws-wt-import-rows');
    }

    if (!empty($menu)) {
        $menu[] = array('divider' => true);
    }

    // Download: Excel and CSV, and while the filter is on, both
    // again keeping only what it shows. The divider after them ends the
    // header's group, so the rows below do not read as downloads.
    $menu = array_merge($menu, ws_wtable_export_menu($table_url, $query_on ? '&' . http_build_query(ws_wtable_query_params($screen_query)) : ''));

    $menu[] = array('divider' => true);
    // Each row names its action: a bare noun ("Columns", whose Turkish is
    // the singular "Sütun") read as a heading, not as something to choose.
    $menu[] = array('label' => lang('Edit the columns'), 'icon' => 'bi-layout-three-columns', 'drawer' => 'ws-wt-columns');
    $menu[] = array('label' => lang('Shares'), 'icon' => 'bi-share', 'drawer' => 'ws-wt-shares', 'key' => 'share');

    if ($home_card !== '') {
        $menu[] = array('label' => lang('Belongs to'), 'icon' => 'bi-house', 'drawer' => 'ws-wt-home');
    }

    // A channel's table made in Data has no card in its conversation until
    // this posts one; offered to who may post it, while it has none.
    if ($workspace_on && ws_wtable_card_post_check($viewer, $table)['ok']) {
        $menu[] = array('label' => lang('Show in the channel'), 'icon' => 'bi-chat-square-text', 'action' => 'card_post');
    }

    if ($details_card !== '') {
        $menu[] = array('label' => lang('Edit the name and description'), 'icon' => 'bi-card-text', 'drawer' => 'ws-wt-details');
    }

    if ($bin_card !== '') {
        $menu[] = array('label' => lang(array('string' => 'Deleted rows ({var:1})', 'vars' => count($bin_rows))), 'icon' => 'bi-trash', 'drawer' => 'ws-wt-deleted-rows');
    }

    if ($can_manage) {
        $menu[] = array('divider' => true);
        $menu[] = array('label' => lang('Delete table'), 'icon' => 'bi-trash', 'danger' => true, 'action' => 'table_delete', 'key' => 'delete',
            'confirm' => ws_wtable_screen_delete_confirm('table', (string) $table['name'], $bin_days));
    }

    $filter_on = ($filter_form !== '');
    $toolbar = ws_wtable_screen_bar(array(
        'new_row' => ($row_form !== '') ? $table_url . ((($view_qs !== '') && !$on_board) ? $query_qs . $view_qs : '') . '#ws-wt-row-form' : '',
        'views'   => $views,
        'filter'  => $filter_on ? $filter_form : '',
        'count'   => ws_wtable_screen_query_count($screen_query),
        'menu'    => ws_wtable_screen_menu($menu),
        'tags'    => $filter_on ? ws_wtable_screen_tags_html($filter_tags, $table_url . $view_qs . ($totals_all ? '&totals=all' : '') . ($view_qs === '' ? '#ws-wt-rows' : '')) : '',
        // The table and the person, so the page notes it among the tables
        // they opened last (Today's "My tables").
        'head'    => ws_wtable_screen_head_options((string) $table['name'], (int) $table['row_count'], ws_screen_message_toasts($liveform))
            + array('table' => $id, 'me' => (int) $viewer['id']),
    ))
        // A query that does not fit the table is told under the bar; the
        // rows show unfiltered.
        . (($query_refusal !== '') ? '<div class="alert theme-warning small py-3 mb-5" role="alert">' . h($query_refusal) . ' ' . h(lang('The rows show unfiltered.')) . '</div>' : '')
        . $flow_window . $show_assets . pg_doc_head_includes() . ws_wtable_screen_head_style()
        . '<script src="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_wtable_head.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_wtable_head.js')) . '"></script>';

    $title = (string) $table['name'];
    $cancel = array('enable' => 'true', 'url' => $self_url, 'title' => lang('All tables'));
    $breadcrumb = array(
        array('label' => lang('Data'), 'url' => $self_url),
        array('label' => $title),
    );
    $description = $workspace_on ? lang('A table in the Data of the Workspace.') : lang('A table in Data.');
}

/* ---------------------------------------------------------------------------
   The screen
   --------------------------------------------------------------------------- */

$shell = pg_page_shell(array(
    // The shell prints the title and heading as markup: a table's name is text.
    'title'               => h($title),
    // The list takes the list page width; a table keeps the whole window.
    'extra classes'       => 'workspace workspace_wtables' . ($table ? ' ws-wt-table-page' : ' pg-measure-list'),
    'icon'                => 'workspace',
    // A table's page names the table in its head; the top bar says Data.
    'heading'             => $table ? h(lang('Data')) : h($title),
    'heading_description' => $description,
    'cancel'              => $cancel,
    'breadcrumb'          => $breadcrumb,
));

// The operation's result shows as corner toasts, not the panel's alert boxes;
// on a table's page the head's state tells a save instead.
$liveform_messages = $table
    ? ws_screen_toasts_script(ws_wtable_screen_head_toasts(ws_screen_message_toasts($liveform)))
    : ws_screen_messages($liveform);

$liveform->remove_form();

echo
$shell . '
<main id="content" class="container-fluid p-0">
<div class="ws-shell">
<div class="ws-shell-main">
    ' . $liveform_messages . '
    ' . $toolbar . '
    ' . $body . '

    ' . ws_wtable_screen_action_form($self_url, $table ? (int) $table['id'] : 0, $after ?? 0, $after_id ?? 0, $page_qs ?? '', (string) ($scope ?? '')) . '
</div>
</div>
</main>
' . get_date_picker_format() . pg_fields_script() . (($typed_state && ((int) $typed_state['table'] === ($table ? (int) $table['id'] : 0))) ? '
<script type="application/json" id="ws-wt-typed">' . str_replace('</', '<\\/', (string) pg_json_encode_answer($typed_state)) . '</script>' : '') . '
<script>
(function () {

    // "Show on a canvas": the Design Canvas opens on the views of the table; the
    // canvas sent, the channel opens on it. A table of no channel: "Send the
    // canvas" asks for the channel first (save.ask).
    document.addEventListener("click", function (e) {
        var item = e.target.closest("[data-ws-wt-canvas]");
        var node = document.getElementById("ws_wt_canvas_config");
        if (!item || !node || !window.pgImageEditor) { return; }
        var cfg = JSON.parse(node.textContent), chosen = cfg.channel;
        window.pgImageEditor.load().then(function () {
            window.pgImageEditor.open({
                blank: { width: 1920, height: 1080, background: "#ffffff" },
                fileName: cfg.table.name,
                dataShow: { table: cfg.table, show: item.dataset.wsWtCanvas },
                save: cfg.channel ? { mode: "url", url: cfg.save, label: cfg.label } : { mode: "url", ask: true, label: cfg.label },
                send: cfg.channel ? null : {
                    current: 0,
                    channels: function () { return Promise.resolve(cfg.channels); },
                    url: function (id) { chosen = id; return cfg.save + id; }
                },
                onSave: function (result) {
                    var file = (result && result.file) || {}, id = Number(file.message_id || 0);
                    var open = cfg.open + (cfg.channel ? "" : chosen) + (id ? "&message=" + id : "");
                    // Its layers were not kept: the reason is read here, with
                    // the way to the channel, before anything moves on.
                    if (file.kept === false && file.why_text && window.pgToast) {
                        window.pgToast({ message: file.why_text, variant: "warning", link: { url: open, label: cfg.open_label } });
                        return;
                    }
                    window.location.href = open;
                }
            });
        });
    });

    // The views of the bar as one select on a narrow screen: a choice is the
    // address of its segment.
    document.addEventListener("change", function (e) {
        var go = e.target.closest("select[data-ws-bar-go]");
        if (go && go.value) { window.location.href = go.value; }
    });

    // The line about the date order of an import stands while a kept column is
    // read as dates; a browser going back keeps the choices, so it is asked
    // again when the page shows.
    var importDates = document.getElementById("ws-wt-import-dates");
    function importDatesShow() {
        importDates.hidden = !Array.prototype.some.call(importDates.closest("form").querySelectorAll("tbody tr"), function (row) {
            var keep = row.querySelector("input[type=checkbox]");
            return (!keep || keep.checked) && !!row.querySelector("option[data-ws-wt-date]:checked");
        });
    }
    if (importDates) {
        importDates.closest("form").addEventListener("change", importDatesShow);
        window.addEventListener("pageshow", importDatesShow);
    }

    // "Filter" opens its box under the bar: the first field takes the focus;
    // Escape, Close or a click elsewhere closes it and gives the focus back.
    var filterButton = document.getElementById("ws-wt-filter-button");
    var filterBox = document.getElementById("ws-wt-filter-box");
    function filterShow(on, refocus) {
        filterBox.hidden = !on;
        filterButton.setAttribute("aria-expanded", on ? "true" : "false");
        if (on) {
            var first = filterBox.querySelector("select, input:not([type=hidden]), button");
            if (first) { first.focus(); }
        } else if (refocus) {
            filterButton.focus();
        }
    }
    if (filterButton && filterBox) {
        filterButton.addEventListener("click", function () { filterShow(filterBox.hidden, true); });
        filterBox.addEventListener("click", function (e) {
            if (e.target.closest("[data-ws-wt-filter-close]")) { filterShow(false, true); }
        });
        document.addEventListener("keydown", function (e) {
            if (e.key === "Escape" && !filterBox.hidden) { e.preventDefault(); filterShow(false, true); }
        });
        document.addEventListener("click", function (e) {
            if (!filterBox.hidden && !e.target.closest(".ws-wt-filter") && !e.target.closest(".select2-container, .ui-datepicker, .pg-date-pop")) {
                filterShow(false, false);
            }
        });
    }

    // "Filter by this column" in a column menu opens the Filter box with the
    // column chosen on its empty line and the comparison in focus; it waits
    // for the click to end, which would close the box.
    document.addEventListener("click", function (e) {
        var item = e.target.closest("[data-ws-wt-filter-col]");
        if (!item || !filterButton || !filterBox) { return; }
        e.preventDefault();
        window.setTimeout(function () {
            filterShow(true, false);
            var lines = filterBox.querySelectorAll("select[name$=\"[c]\"]");
            var line = lines.length ? lines[lines.length - 1] : null;
            if (!line || line.value !== "") { return; }
            line.value = item.dataset.wsWtFilterCol;
            line.dispatchEvent(new Event("change", { bubbles: true }));
            var op = filterBox.querySelector("select[name=\"" + line.name.replace("[c]", "[o]") + "\"]");
            (op || line).focus();
        }, 0);
    });

    // Rename and Change type in a column menu, and the "+" head, open the Columns
    // drawer at the column, or at New column, with its field in focus.
    document.addEventListener("click", function (e) {
        var go = e.target.closest("[data-ws-wt-goto]");
        var target = go ? document.getElementById(go.dataset.wsWtGoto) : null;
        var drawer = target ? target.closest("dialog.drawer") : null;
        if (!drawer || !window.pgUI) { return; }
        e.preventDefault();
        if (target.tagName === "DETAILS") { target.open = true; }
        window.pgUI.ready(function () {
            window.pgUI.drawer.show(drawer).then(function () {
                var field = document.getElementById(go.dataset.wsWtFocus || "");
                target.scrollIntoView({ block: "nearest" });
                if (field) {
                    field.focus();
                    if (field.type === "text") { field.select(); }
                }
            });
        });
    });

    // The tabs of the Share window: Team and Site access; the Save of the foot
    // belongs to Site access alone.
    function shareTab(key) {
        document.querySelectorAll("[data-ws-share-tab]").forEach(function (tab) {
            var on = (tab.dataset.wsShareTab === key);
            tab.classList.toggle("active", on);
            tab.setAttribute("aria-selected", on ? "true" : "false");
            tab.tabIndex = on ? 0 : -1;
            document.getElementById(tab.getAttribute("aria-controls")).hidden = !on;
        });
        var foot = document.querySelector("[data-ws-share-foot]");
        if (foot) { foot.hidden = (key !== "site"); }
    }
    document.addEventListener("click", function (e) {
        var tab = e.target.closest("[data-ws-share-tab]");
        if (tab) { shareTab(tab.dataset.wsShareTab); }
    });
    document.addEventListener("keydown", function (e) {
        var tab = e.target.closest ? e.target.closest("[data-ws-share-tab]") : null;
        if (!tab || (e.key !== "ArrowLeft" && e.key !== "ArrowRight")) { return; }
        var other = tab.parentNode.querySelector("[data-ws-share-tab]:not([aria-selected=true])");
        if (other) { e.preventDefault(); shareTab(other.dataset.wsShareTab); other.focus(); }
    });

    // A part the page left out until its window first opens: the notes of an
    // Import window, and the rows a row link field of the row drawer may pick.
    // The field stands on its own row meanwhile, so a save sends the same.
    var laterWords = ' . json_encode(array('wait' => lang('Loading…'), 'failed' => lang('This part could not be loaded.'), 'again' => lang('Try again')), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ';
    function laterRead(url, line, put) {
        line.textContent = laterWords.wait;
        window.fetch(url, { credentials: "same-origin", headers: { Accept: "application/json" } }).then(function (response) {
            return response.json();
        }).then(function (answer) {
            if (!answer.ok) { throw new Error(laterWords.failed); }
            line.remove();
            put(answer);
        }).catch(function () {
            var again = document.createElement("button");
            again.type = "button";
            again.className = "pg-button pg-button-quiet pg-button-sm";
            again.textContent = laterWords.again;
            again.addEventListener("click", function () { laterRead(url, line, put); });
            line.textContent = laterWords.failed + " ";
            line.appendChild(again);
        });
    }
    function laterFill(select, items) {
        var value = select.value;
        var options = document.createDocumentFragment();
        while (select.options.length > 1) { select.remove(1); }
        items.forEach(function (item) { options.appendChild(new Option(item[1], item[0])); });
        select.appendChild(options);
        select.value = value;
        if (select.selectedIndex < 0) { select.selectedIndex = 0; }
        if (window.pgCombobox) { window.pgCombobox.refresh(select); }
    }
    function laterOpen(host) {
        host.querySelectorAll("[data-ws-wt-later], [data-ws-wt-choices]").forEach(function (part) {
            var url = part.dataset.wsWtLater || part.dataset.wsWtChoices;
            var line = document.createElement("div");
            line.className = "pg-field-help";
            line.setAttribute("role", "status");
            if (part.tagName === "SELECT") {
                part.removeAttribute("data-ws-wt-choices");
                part.parentNode.appendChild(line);
                laterRead(url, line, function (answer) { laterFill(part, answer.items); });
            } else {
                part.removeAttribute("data-ws-wt-later");
                part.textContent = "";
                part.appendChild(line);
                laterRead(url, line, function (answer) { part.innerHTML = answer.html; });
            }
        });
    }
    if (window.pgUI) {
        window.pgUI.ready(function () {
            document.querySelectorAll("dialog.drawer, dialog.dialog").forEach(function (host) {
                if (!host.querySelector("[data-ws-wt-later], [data-ws-wt-choices]")) { return; }
                window.pgUI[host.classList.contains("drawer") ? "drawer" : "dialog"].on(host, "show", function () { laterOpen(host); }, { once: true });
            });
        });
    }

    // An address whose hash names a drawer, or something inside one (a
    // column with a refused type change), opens it: a save posted from a
    // drawer comes back to it, on its tab.
    function openFromHash() {
        var id = window.location.hash.slice(1);
        var target = id ? document.getElementById(id) : null;
        var drawer = target ? target.closest("dialog.drawer") : null;
        if (!drawer || !window.pgUI) { return; }
        var pane = target.closest("[role=tabpanel][id^=ws-wt-share-pane-]");
        if (pane) { shareTab(pane.id.replace("ws-wt-share-pane-", "")); }
        // A whole tab opens at its top, under the tabs, where the jump to
        // the hash would have scrolled past them.
        var whole = pane && (target === pane || target.parentNode === pane);
        if (whole) { target = drawer; }
        window.pgUI.ready(function () {
            window.pgUI.drawer.show(drawer).then(function () {
                if (whole) {
                    window.setTimeout(function () { drawer.querySelector(".drawer-body").scrollTop = 0; }, 50);
                }
                if (target !== drawer) { target.scrollIntoView({ block: "nearest" }); }
                // A whole tab opens with the focus on the window itself, as
                // a click on its menu item opens it: no field of the tab is
                // marked before anyone reaches it, and Tab starts at the top.
                if (whole) {
                    if (!drawer.hasAttribute("tabindex")) { drawer.tabIndex = -1; }
                    drawer.focus({ preventScroll: true });
                }
            });
        });
    }
    openFromHash();

    // The question of a save that takes away choices rows hold is asked as
    // the page opens, over the drawer the save came from.
    var ask = document.querySelector("dialog[data-ws-wt-ask]");
    if (ask && window.pgUI) {
        window.pgUI.ready(function () {
            window.setTimeout(function () { window.pgUI.dialog.show(ask); }, 350);
        });

        // Closed, it is asked again from the column. Not data-bs-toggle:
        // inside a drawer it takes the drawer away.
        document.querySelectorAll("[data-ws-wt-ask-again]").forEach(function (button) {
            button.addEventListener("click", function () { window.pgUI.dialog.show(ask); });
        });
    }
    window.addEventListener("hashchange", openFromHash);

    // What a save of the Share window did is said in the window, under its
    // title and never over the Save of its foot, once the window is open;
    // the address forgets it, so a reload does not say it again.
    document.querySelectorAll("[data-ws-wt-said]").forEach(function (host) {
        var drawer = host.closest("dialog.drawer");
        var params = new URLSearchParams(window.location.search);
        if (params.has("said")) {
            params.delete("said");
            window.history.replaceState(null, "", window.location.pathname + (params.toString() ? "?" + params.toString() : "") + window.location.hash);
        }
        if (!drawer || !window.pgUI || (typeof window.pgToast !== "function")) { return; }
        window.pgUI.ready(function () {
            var say = function () {
                var head = drawer.querySelector(".drawer-header");
                if (head) { host.style.top = Math.round(head.getBoundingClientRect().bottom - drawer.getBoundingClientRect().top + 12) + "px"; }
                window.pgToast({ message: host.dataset.wsWtSaid, variant: "success", delay: 5000, host: host });
            };
            if (window.pgUI.drawer.isOpen(drawer)) { say(); } else { window.pgUI.drawer.on(drawer, "shown", say, { once: true }); }
        });
    });

    // A drawer closed takes its hash off the address, so the same link
    // opens it again.
    if (window.pgUI) {
        window.pgUI.ready(function () {
            document.querySelectorAll("dialog.ws-wt-drawer").forEach(function (drawer) {
                window.pgUI.drawer.on(drawer, "hidden", function () {
                    var id = window.location.hash.slice(1);
                    var target = id ? document.getElementById(id) : null;
                    if (target && drawer.contains(target)) {
                        window.history.replaceState(null, "", window.location.pathname + window.location.search);
                    }
                });
            });
        });
    }

    // The text fields of the row drawer grow to show their value whole at
    // the width the drawer has (the rows the server gave are a guess for
    // the widest drawer).
    function fitText(area) {
        area.style.height = "auto";
        area.style.height = (area.scrollHeight + area.offsetHeight - area.clientHeight) + "px";
    }
    var rowDrawer = document.getElementById("ws-wt-row-form");
    if (rowDrawer && window.pgUI) {
        window.pgUI.ready(function () {
            window.pgUI.drawer.on(rowDrawer, "shown", function () {
                rowDrawer.querySelectorAll("textarea").forEach(fitText);
            });
        });
        rowDrawer.addEventListener("input", function (e) {
            if (e.target.matches("textarea")) { fitText(e.target); }
        });
    }

    // A click on a row, and a cell changed in the grid, belong to the
    // script of the grid (assets/js/workspace_wtable_grid.js).

    // New row opens the drawer in place when the page holds the form of a new row;
    // the "+" of a calendar day puts the day in the date field the calendar reads,
    // and New row takes that day out again while the field still holds it; a date
    // the person chose stays. The "+" opened as a link has its day from the server.
    // A calendar chip and a gallery card open their own row, so they follow their link.
    var plusDay = "";
    var calendarGrid = document.getElementById("ws-wt-calendar");
    var dayField = calendarGrid ? document.getElementById(calendarGrid.dataset.wsWtCalField || "") : null;
    if (dayField && new URLSearchParams(window.location.search).has("new")) { plusDay = dayField.defaultValue; }
    function setDay(value) {
        dayField.value = value;
        dayField.dispatchEvent(new Event("input", { bubbles: true }));
        dayField.dispatchEvent(new Event("change", { bubbles: true }));
    }
    document.addEventListener("click", function (e) {
        var link = e.target.closest("a[href$=\"#ws-wt-row-form\"]");
        var drawer = document.getElementById("ws-wt-row-form");
        if (!link || link.closest("tr, .ws-wt-cal-chip, .ws-wt-gallery-card") || !drawer || !drawer.hasAttribute("data-ws-wt-new") || !window.pgUI) { return; }
        e.preventDefault();
        var day = link.dataset.wsWtDate || "";
        if (dayField && day) {
            setDay((dayField.type === "datetime-local") ? day + "T09:00" : day);
            plusDay = dayField.value;
        } else if (dayField && plusDay) {
            if (dayField.value === plusDay) { setDay(""); }
            plusDay = "";
        }
        window.pgUI.drawer.show(drawer).then(function () {
            var first = drawer.querySelector(".drawer-body input:not([type=hidden]), .drawer-body select, .drawer-body textarea");
            if (first) { first.focus(); }
        });
    });

    // "More" in a calendar day shows the rest of its rows in the cell.
    document.addEventListener("click", function (e) {
        var more = e.target.closest("[data-ws-wt-cal-more]");
        if (!more) { return; }
        var day = more.closest(".ws-cal-day");
        day.querySelectorAll(".ws-wt-cal-extra").forEach(function (chip) { chip.hidden = false; });
        var first = day.querySelector(".ws-wt-cal-extra");
        more.remove();
        if (first) { first.focus(); }
    });

    // The "#" column stays in view while the grid scrolls sideways; its edge
    // shows only then, so what passes under it is cut along a line.
    document.querySelectorAll(".ws-wt-grid").forEach(function (grid) {
        var mark = function () { grid.toggleAttribute("data-ws-wt-scrolled", Math.abs(grid.scrollLeft) > 0); };
        grid.addEventListener("scroll", mark, { passive: true });
        mark();
    });

    // A type change of a column asks first.
    document.addEventListener("submit", function (e) {
        var form = e.target.closest("form[data-ws-confirm]");
        if (form && !window.confirm(form.dataset.wsConfirm)) { e.preventDefault(); }
    });

    // The "⋯" of a phone card keeps its menu in a <template>, so the search
    // of the list never reads its words: the first press puts it in before
    // the menu toggle looks for it.
    document.addEventListener("click", function (e) {
        var button = e.target.closest(".ws-wt-card-menu > [data-bs-toggle]");
        var later = button ? button.parentNode.querySelector(":scope > template") : null;
        if (later) {
            button.after(later.content.cloneNode(true));
            later.remove();
        }
    }, true);

    // Details in the "⋯" of a phone card opens the details sheet of its row,
    // as the Details line of the list driver does. The menu closes first:
    // the sheet copies the cells of the row, and a copy taken while the menu was
    // open showed it over the sheet with nothing left to close it.
    document.addEventListener("click", function (e) {
        var item = e.target.closest("[data-ws-wt-details]");
        var row = item ? item.closest("tr") : null;
        var more = row ? row.querySelector("td[data-pg-card-more] > button") : null;
        var toggle = item ? item.closest(".ws-wt-card-menu").querySelector(":scope > [data-bs-toggle]") : null;
        if (!more) { return; }
        (toggle && window.pgUI ? pgUI.menu.hide(toggle) : Promise.resolve()).then(function () { more.click(); });
    });

    // Deletes and restores post through one form outside the cards and the
    // table rows; a delete asks first.
    document.addEventListener("click", function (e) {
        var button = e.target.closest(".ws-wt-action");
        if (!button) { return; }
        e.preventDefault();
        if (button.dataset.confirm && !window.confirm(button.dataset.confirm)) { return; }
        var form = document.getElementById("ws_wt_action_form");
        form.elements.wt_action.value = button.dataset.action;
        form.elements.wt_column.value = button.dataset.column || "";
        form.elements.wt_row.value = button.dataset.row || "";
        form.elements.wt_share.value = button.dataset.share || "";
        form.elements.wt_bin.value = button.dataset.bin || "";
        if (button.dataset.table) { form.elements.wt_table.value = button.dataset.table; }
        form.elements.wt_kept.value = button.dataset.kept || "";
        form.elements.revision.value = button.dataset.revision || "";
        form.elements.position.value = button.dataset.position || "";
        if (button.dataset.target) { form.elements.target.value = button.dataset.target; }
        form.submit();
    });

    // The Delete of the selection bar follows the selection of the list; its dialog
    // names the count, and Delete posts the chosen ids as wt_tables[].
    var bulkList = document.querySelector(".pg-list-table[data-pg-list-table]");
    var bulkButton = document.querySelector(".ws-wt-bulk-delete");
    var bulkDialog = document.getElementById("ws_wt_bulk_delete");
    var bulkIds = [];
    if (bulkList && bulkButton && bulkDialog) {
        bulkList.addEventListener("pg-list-table:selection", function (e) {
            var payload = (e.detail && e.detail.payload) || {};
            bulkIds = Array.isArray(payload.ids) ? payload.ids : [];
            bulkButton.disabled = (bulkIds.length === 0);
        });
        bulkButton.addEventListener("click", function () {
            if (!bulkIds.length) { return; }
            var text = (bulkIds.length === 1) ? bulkDialog.dataset.one : bulkDialog.dataset.many.split("__COUNT__").join(String(bulkIds.length));
            bulkDialog.querySelector(".ws-wt-bulk-delete-text").textContent = text;
            window.pgUI.dialog.show(bulkDialog);
        });
        bulkDialog.querySelector(".ws-wt-bulk-delete-go").addEventListener("click", function () {
            var form = document.getElementById("ws_wt_action_form");
            var box = form.querySelector(".ws-wt-bulk-ids");
            box.textContent = "";
            bulkIds.forEach(function (id) {
                var input = document.createElement("input");
                input.type = "hidden";
                input.name = "wt_tables[]";
                input.value = id;
                box.appendChild(input);
            });
            form.elements.wt_action.value = "table_bulk_delete";
            this.disabled = true;
            form.submit();
        });
    }

    // The new column form shows the options of the chosen type only; the
    // others stay disabled, so they are not posted.
    var type = document.getElementById("ws_wt_new_column_type");
    function showOptions() {
        document.querySelectorAll(".ws-wt-type-options").forEach(function (set) {
            var on = (set.dataset.type === type.value);
            set.classList.toggle("d-none", !on);
            set.disabled = !on;
        });
    }
    if (type) { type.addEventListener("change", showOptions); showOptions(); }

    // A form the server refused: what was typed goes back into it by field
    // name, the field at fault is marked, and a window it stands in opens
    // again (a drawer opens by the hash of the address).
    function typedBack(typed) {
        var has = Object.prototype.hasOwnProperty;
        var form = Array.prototype.filter.call(document.forms, function (item) {
            var column = item.elements.wt_column;
            return item.elements.wt_action && item.elements.wt_action.value === typed.action
                && Number(column ? column.value : 0) === typed.column
                && Array.prototype.some.call(item.elements, function (field) { return field.type !== "hidden" && has.call(typed.values, field.name); });
        })[0];
        if (!form) { return; }
        // The type first: the options of the others are disabled by it.
        var fields = Array.prototype.slice.call(form.elements).filter(function (field) {
            return field.name && ["hidden", "file", "submit", "button", "fieldset"].indexOf(field.type) === -1;
        }).sort(function (a, b) { return Number(b.name === "type") - Number(a.name === "type"); });
        fields.forEach(function (field) {
            if (field.matches(":disabled")) { return; }
            if (field.type === "checkbox") {
                field.checked = typed.values[field.name] === field.value;
            } else if (has.call(typed.values, field.name)) {
                field.value = typed.values[field.name];
            } else {
                return;
            }
            field.dispatchEvent(new Event("change", { bubbles: true }));
        });
        var fault = typed.field ? fields.filter(function (field) { return field.name === typed.field; })[0] : null;
        if (fault) { fault.setAttribute("aria-invalid", "true"); }
        if (typed.text) {
            var line = document.createElement("div");
            line.id = "ws-wt-typed-refused";
            line.textContent = typed.text;
            if (fault) {
                line.className = "pg-field-help pg-field-error";
                fault.setAttribute("aria-describedby", ((fault.getAttribute("aria-describedby") || "") + " " + line.id).trim());
                fault.insertAdjacentElement("afterend", line);
            } else {
                line.className = "alert theme-danger small";
                line.setAttribute("role", "alert");
                (form.querySelector(".dialog-body") || form).insertAdjacentElement("afterbegin", line);
            }
        }
        var host = form.closest("dialog.dialog");
        if (host && window.pgUI) {
            window.pgUI.ready(function () {
                window.pgUI.dialog.show(host).then(function () { if (fault) { fault.focus(); } });
            });
        }
    }
    var typedNote = document.getElementById("ws-wt-typed");
    if (typedNote) { typedBack(JSON.parse(typedNote.textContent)); }

})();
</script>' . $board_script . $grid_script . $list_script . output_footer();
