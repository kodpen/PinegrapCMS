<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Waiting content changes: the changes content editors saved on live pages
 * while "Content changes wait for approval" is on (includes/fn/content_proposals.php).
 * A designer compares each with the page, applies it, dismisses it with a
 * reason, or takes back one they applied. For the Designer role and above.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
validate_area_access($user, 'designer');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals_compare.php');

// An action, then back to the list with what it did.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_token_field();

    $id = isset($_POST['proposal_id']) ? (int) $_POST['proposal_id'] : 0;
    $action = (isset($_POST['action']) && is_string($_POST['action'])) ? $_POST['action'] : '';
    $reason = (isset($_POST['reason']) && is_string($_POST['reason'])) ? $_POST['reason'] : '';

    if ($action === 'apply') {
        $result = pg_content_proposals_apply($user, $id);
        $done = lang('The change was applied to the page.');
    } elseif ($action === 'dismiss') {
        $result = pg_content_proposals_dismiss($user, $id, $reason);
        $done = lang('The change was dismissed.');
    } elseif ($action === 'revert') {
        $result = pg_content_proposals_revert($user, $id);
        $done = lang('The change was taken back.');
    } else {
        $result = array('ok' => false, 'error' => lang('Unknown action.'));
        $done = '';
    }

    $_SESSION['software']['content_changes_said'] = array('ok' => $result['ok'], 'text' => $result['ok'] ? $done : $result['error']);
    go(PATH . SOFTWARE_DIRECTORY . '/content_changes.php');
}

$said = isset($_SESSION['software']['content_changes_said']) ? $_SESSION['software']['content_changes_said'] : null;
unset($_SESSION['software']['content_changes_said']);

$tones = array(
    'pending'   => array('pg-tone-amber', lang('Waiting')),
    'stale'     => array('pg-tone-rose', lang('Page changed since')),
    'applied'   => array('pg-tone-teal', lang('Applied')),
    'reverted'  => array('pg-tone-blue', lang('Taken back')),
    'dismissed' => array('pg-tone-gray', lang('Dismissed')),
);

$form = function ($row, $action, $label, $class) {
    return '<form method="post">' . get_token_field()
        . '<input type="hidden" name="proposal_id" value="' . (int) $row['id'] . '"/>'
        . '<input type="hidden" name="action" value="' . h($action) . '"/>'
        . '<button type="submit" class="pg-button ' . $class . ' pg-button-sm">' . h($label) . '</button></form>';
};

// Dismiss opens its own reason field, so the field reads as Dismiss's.
$dismiss = function ($row) {
    $field = 'reason_' . (int) $row['id'];

    return '<details class="flex-grow-1"><summary class="pg-button pg-button-quiet pg-button-sm d-inline-flex">' . h(lang('Dismiss')) . '</summary>'
        . '<form method="post" class="mt-2">' . get_token_field()
        . '<input type="hidden" name="proposal_id" value="' . (int) $row['id'] . '"/><input type="hidden" name="action" value="dismiss"/>'
        . '<label class="pg-field-label" for="' . $field . '">' . h(lang('Reason')) . '</label>'
        . '<input type="text" name="reason" id="' . $field . '" class="pg-input" maxlength="' . PG_CONTENT_PROPOSALS_REASON_MAX . '" aria-describedby="' . $field . '_help"/>'
        . '<div class="pg-text-meta" id="' . $field . '_help">' . h(lang(array('string' => 'Optional, at most {var:1} characters.', 'vars' => array(PG_CONTENT_PROPOSALS_REASON_MAX)))) . '</div>'
        . '<button type="submit" class="pg-button pg-button-danger pg-button-sm mt-2">' . h(lang('Dismiss the change')) . '</button></form></details>';
};

$rows_html = '';

$changes = pg_content_proposals_order(pg_content_proposals_list(), time());

// The list shows every change that waits: opening it reads the bell rows of
// the pages on it for the person who opened it.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
pg_notification_record_opened('page', array_column($changes, 'page_id'), $user);

foreach ($changes as $row) {
    $status = (string) $row['status'];
    $tone = isset($tones[$status]) ? $tones[$status] : array('pg-tone-gray', $status);
    $ops = json_decode((string) $row['ops'], true);
    $steps = json_decode((string) $row['steps'], true);
    $lines = '';
    $names = array();

    foreach (pg_content_proposals_compare_page_ids($ops) as $page_id) {
        $names[$page_id] = (string) db_value((string) pg_db_bind("SELECT page_name FROM page WHERE page_id = ?", array($page_id), 'escape'));
    }

    $names = array_filter($names, 'strlen');

    foreach (is_array($ops) ? $ops : array() as $op) {
        $name = (string) ($op['op'] ?? '');

        if ($name === 'text') {
            $lines .= pg_content_proposals_compare_line(lang('Text'), $op['was'], $op['text']);
        } elseif ($name === 'src') {
            $lines .= pg_content_proposals_compare_line(lang('Picture'), $op['was'], $op['src'], true);
        } elseif ($name === 'note') {
            $lines .= pg_content_proposals_compare_line(lang('Note'), $op['was'], $op['note']);
        } elseif ($name === 'area') {
            $lines .= pg_content_proposals_compare_line(lang('Editable area'), lang('As on the site'), lang('Rewritten by the editor'));
        } elseif ($name === 'place') {
            // A place without values of its own shows the component as it is.
            $place = array();

            foreach (array('was', 'place') as $side) {
                $text = pg_content_proposals_place_text($op[$side] ?? array());
                $place[$side] = ($text !== '') ? $text : lang('As the shared component');
            }

            $lines .= pg_content_proposals_compare_line(lang('This place of a shared component'), $place['was'], $place['place']);
        } elseif ($name === 'tree') {
            $lines .= pg_content_proposals_compare_line(lang('Page'), lang('As on the site'), lang('Rewritten by the editor'));
        } elseif ($name === 'fields') {
            foreach ((array) $op['fields'] as $key => $value) {
                $lines .= pg_content_proposals_compare_line(pg_content_proposals_compare_field_label($key),
                    pg_content_proposals_compare_field_shown($key, $op['was'][$key] ?? null, $names), pg_content_proposals_compare_field_shown($key, $value, $names));
            }
        }
    }

    // The page row is gone (LEFT JOIN): deleted, or the Recycle Bin emptied.
    $page_gone = ($row['page_name'] === null);
    $actions = '';

    if ($status === 'pending') {
        $actions .= $form($row, 'apply', lang('Apply'), 'pg-button-fill');
    }

    if (in_array($status, array('pending', 'stale'), true)) {
        $actions .= $dismiss($row);
    }

    if (($status === 'applied') && !$page_gone && ((int) $row['decided_by'] === (int) $user['id'])) {
        $actions .= $form($row, 'revert', lang('Take back the change'), 'pg-button-quiet');
    }

    $note = '';
    $decider = pg_content_proposals_compare_person($row['decider_name']);
    $editor = pg_content_proposals_compare_person($row['editor_name']);

    if (($status === 'stale') && $page_gone) {
        $note = lang('The page of this change was deleted; it can only be dismissed.');
    } elseif ($status === 'stale') {
        $note = lang('The page was changed after this change was saved; it can only be dismissed.');
    } elseif (($status === 'applied') && ((int) $row['decided_by'] === (int) $user['id'])) {
        // The one who applied it has the button; nobody else may take it back.
        $note = lang(array('string' => 'Applied by {var:1}.', 'vars' => array($decider)));
    } elseif ($status === 'applied') {
        $note = lang(array('string' => 'Applied by {var:1}. Only they can take it back.', 'vars' => array($decider)));
    } elseif ($status === 'reverted') {
        $note = lang(array('string' => 'Applied and taken back by {var:1}.', 'vars' => array($decider)));
    } elseif ($status === 'dismissed') {
        $note = !empty($steps['reason'])
            ? lang(array('string' => 'Dismissed by {var:1}: {var:2}', 'vars' => array($decider, (string) $steps['reason'])))
            : lang(array('string' => 'Dismissed by {var:1}.', 'vars' => array($decider)));
    }

    $page_name = pg_row_own_name((string) $row['page_name'], $row['page_id']);
    $page_link = ((int) $row['page_style'] > 0)
        ? '<a href="edit_system_style.php?id=' . (int) $row['page_style'] . '&amp;page=' . (int) $row['page_id'] . '">' . h($page_name) . '</a>'
        : h($page_gone ? lang('Deleted page') : $page_name);

    $rows_html .= '<div class="pg-list-row is-read"><span class="pg-initials" aria-hidden="true">' . h(pg_initials_upper(mb_substr($editor, 0, 2))) . '</span><div class="pg-list-row-main">'
        . '<div class="pg-list-row-title text-break">' . $page_link . ' <span class="pg-list-row-title-verb">' . h(lang(array('string' => 'by {var:1}', 'vars' => array($editor)))) . '</span></div>'
        . '<div class="d-flex flex-wrap align-items-center gap-2"><span class="pg-pill ' . $tone[0] . '">' . h($tone[1]) . '</span>'
        . '<span class="pg-text-meta">' . get_relative_time(array('timestamp' => (int) $row['created_at'])) . '</span>'
        . '<span class="pg-text-meta">' . h(pg_content_proposals_compare_count_text(pg_content_proposals_compare_count($ops))) . '</span></div>'
        . (($note !== '') ? '<div class="pg-list-row-text">' . h($note) . '</div>' : '')
        . '<details><summary class="pg-text-2">' . h(lang('Compare')) . '</summary><div class="mt-2">' . $lines . '</div></details>'
        . (($actions !== '') ? '<div class="pg-list-row-actions d-flex flex-wrap align-items-start gap-2">' . $actions . '</div>' : '')
        . '</div></div>';
}

if ($rows_html === '') {
    $rows_html = '<p class="pg-text-2 p-4 mb-0">' . h(lang('No content change is waiting.')) . '</p>';
}

// Changes already waiting stay here when the switch is turned off; new
// saves go live again.
$off = pg_content_proposals_on() ? '' : '<div class="alert theme-info" role="status">'
    . h(lang('"Content changes wait for approval" is off, so new saves go live at once. Changes that were already waiting stay here.'))
    . ' <a href="settings_features.php#pgset-content-approval">' . h(lang('Site Settings')) . '</a></div>';

echo
pg_page_shell(array(
        'title'               => lang('Waiting Content Changes'),
        'icon'                => 'page',
        'help'                => 'pages#editing-page-content-approval',
        'heading'             => lang('Waiting Content Changes'),
        'heading_description' => lang('Changes that wait for a designer.'),
    )) . '
<main id="content" class="container">
    <h2 class="pg-title-screen md:d-none">' . h(lang('Waiting Content Changes')) . '</h2>
    ' . ($said ? '<div class="alert ' . ($said['ok'] ? 'theme-success' : 'theme-danger') . '" role="status">' . h($said['text']) . '</div>' : '') . $off . '
    <div class="pg-card">' . $rows_html . '</div>
</main>
' .
output_footer();
