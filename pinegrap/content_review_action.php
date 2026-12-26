<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The actions of the Content review screen (view_content_review.php): Set
 * person, Set review date, Mark reviewed and Clear, on one row or on a
 * selection, in one request; Make a task on one row. The selection is read with the list's own
 * query and the user's rights (includes/fn/content_review_list.php), and
 * every item is written through the rules of includes/fn/content_review.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
pg_post_body_discarded();

$liveform = new liveform('view_content_review');

$user = validate_user();
validate_area_access($user, 'user');
validate_token_field();

// The list's state and its selection are each one JSON text; one sent as a
// list counts as not given, where the cast would log "Array to string
// conversion".
pg_request_single_values(array('list_params', 'selection'));

require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_review_list.php');

$review_params = json_decode((string) ($_POST['list_params'] ?? ''), true);
$review_params = is_array($review_params) ? $review_params : array();
$review_filter = pg_content_review_list_filter($review_params['filter'] ?? null, (int) $user['role']);
$review_back = 'view_content_review.php?filter=' . rawurlencode($review_filter);
$review_action = (isset($_POST['action']) && is_string($_POST['action'])) ? $_POST['action'] : '';

if (!pg_content_review_list_action_allowed($review_action, (int) $user['role'])) {
    log_activity('access denied: content review action ' . substr(preg_replace('/[^a-z_]/', '', $review_action), 0, 20));
    output_error(lang('Access denied'));
}

$review_values = pg_content_review_list_action_values($_POST);

if ($review_values === null) {
    $liveform->mark_error('', lang('Enter a valid date.'));
    go($review_back);
}

$list_source = pg_content_review_list_source($user, array('filter' => $review_filter));

if ($list_source === null) {
    output_error(lang('Access denied'));
}

$review_selection = pg_list_table_selection_parse(json_decode((string) ($_POST['selection'] ?? ''), true), time());

if ($review_selection === null) {
    $liveform->mark_error('', lang('Select at least one item.'));
    go($review_back);
}

$review_ids = pg_list_table_selected_ids($list_source, $review_selection);

if ($review_ids === false) {
    output_error(lang('Query failed.'));
}

if (!empty($review_ids['more'])) {
    $liveform->mark_error('', lang('More than 10,000 items are selected. Narrow the list and try again.'));
    go($review_back);
}

// Ids the list no longer holds for this user (another person's item, a
// page moved to the Recycle Bin) are dropped by the resolver, and counted.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
$review_gone_text = pg_bulk_result_gone_text($_POST['selection'] ?? '', $review_ids['ids']);

if ($review_gone_text !== '') {
    $liveform->add_error(h($review_gone_text));
}

if (!$review_ids['ids']) {
    if ($review_gone_text === '') {
        $liveform->mark_error('', lang('Select at least one item.'));
    }

    go($review_back);
}

// Make a task: one row's item, a task for its person opened as this user;
// an open one is handed back.
if ($review_action === 'make_task') {
    $review_item = (count($review_ids['ids']) === 1) ? pg_content_review_list_id_parts($review_ids['ids'][0]) : null;

    if ($review_item === null) {
        $liveform->mark_error('', lang('Make a task works on one item at a time.'));
        go($review_back);
    }

    $review_task = pg_content_review_task_open($user, $review_item['kind'], $review_item['item_id']);

    if (!$review_task['ok']) {
        $liveform->mark_error('', h($review_task['error']));
        go($review_back);
    }

    $review_task_link = '<a href="workspace_tasks.php?task=' . (int) $review_task['task_id'] . '">' . h(lang('Open the task')) . '</a>';
    $liveform->add_notice(h($review_task['existing'] ? lang('This item already has an open task.') : lang('A task was made for the item\'s person.')) . ' ' . $review_task_link);
    go($review_back);
}

$review_counts = pg_content_review_list_apply($review_action, $review_ids['ids'], $review_values, $user);

if ($review_counts['done'] > 0) {
    $liveform->add_notice(h(($review_counts['done'] === 1) ? lang('1 item was updated.') : lang(array('string' => '{var:1} items were updated.', 'vars' => array($review_counts['done'])))));
}

if ($review_counts['person'] > 0) {
    $liveform->add_error(h(($review_counts['person'] === 1) ? lang('1 item was left as it was: the person may not edit it.') : lang(array('string' => '{var:1} items were left as they were: the person may not edit them.', 'vars' => array($review_counts['person'])))));
}

if ($review_counts['refused'] > 0) {
    $liveform->add_error(h(($review_counts['refused'] === 1) ? lang('1 item could not be changed.') : lang(array('string' => '{var:1} items could not be changed.', 'vars' => array($review_counts['refused'])))));
}

go($review_back);
