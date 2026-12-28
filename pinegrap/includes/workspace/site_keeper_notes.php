<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - "Notebook" on the Site keeper's screen: a fold a page with its
 * size and its lines, each deletable, what an Undo taught it and which kind
 * of change is paused for that, and the removed lines that can be put back.
 * The lines are the assistant's words and are drawn as text. What it draws
 * is kept by site_keeper_notebook.php and site_keeper_lesson.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notebook.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_lesson.php');

/**
 * What a line is, by its kind. Pure but for lang().
 *
 * @return array kind => name
 */
function ws_keeper_notes_kinds()
{
    return array(
        'seen'    => lang('Seen'),
        'decided' => lang('Decision'),
        'waits'   => lang('Waiting'),
        'way'     => lang('Way of working'),
        'lesson'  => lang('Learned from an Undo'),
    );
}

/**
 * Why a line was removed. Pure but for lang().
 *
 * @param string $why of ws_keeper_lines_remove()
 * @return string '' for a reason nobody named
 */
function ws_keeper_notes_why($why)
{
    $said = array(
        'repeat'   => lang('It stood there twice'),
        'replaced' => lang('A newer line took its place'),
        'closed'   => lang('What it waited for is closed'),
        'gone'     => lang('Its record is no longer there'),
        'duty'     => lang('Its duty was removed'),
    );

    return $said[(string) $why] ?? '';
}

/**
 * One line's row.
 *
 * @param array  $line ws_keeper_line()
 * @param string $page its page's name, for a removed one
 * @return string HTML
 */
function ws_keeper_notes_line_html($line, $page = '')
{
    $record = explode(':', $line['record'], 2);
    $lesson = $line['kind'] === 'lesson';
    $removed = $line['removed'] > 0;
    $facts = array_filter(array(
        !empty($line['no']) ? lang('Learned from a "Dismiss"') : (($lesson && (strpos($line['about'], WS_KEEPER_JUDGED) === 0)) ? lang('Said by a person') : (ws_keeper_notes_kinds()[$line['kind']] ?? '')),
        $page,
        $lesson ? ws_keeper_lesson_label($line['about']) : $line['about'],
        isset($record[1]) ? (ws_change_types()[$record[0]]['label'] ?? $record[0]) . ' #' . (int) $record[1] : '',
        pg_short_time_text($line['at'], 'date'),
        $removed ? ws_keeper_notes_why($line['why']) : '',
    ), 'strlen');
    $short = mb_substr($line['text'], 0, 60);
    $button = function ($do, $label, $icon, $marks = '') use ($line, $short) {
        return '<button type="button" class="pg-icon-button pg-icon-button-sm" data-ws-keeper-do="' . $do . '" data-key="' . $line['id'] . '" aria-label="' . h($label . ': ' . $short) . '" title="' . h($label) . '"' . $marks . '><i class="bi ' . $icon . '" aria-hidden="true"></i></button>';
    };

    return '<li class="ws-keeper-note-row"><div class="ws-keeper-note-text"><div>' . h($line['text']) . '</div><div class="pg-text-meta">' . h(implode(' · ', $facts)) . '</div>'
        . ($line['outside'] ? '<div class="pg-text-meta"><i class="bi bi-chat-left-quote" aria-hidden="true"></i> ' . h(lang('Written after reading words from outside your team')) . '</div>' : '') . '</div>'
        . ($removed ? $button('ws_site_keeper_note_back', lang('Put this line back'), 'bi-arrow-counterclockwise') : '')
        . $button('ws_site_keeper_note_delete', lang('Delete'), 'bi-trash', ' data-title="' . h(lang('Delete this line for good?')) . '" data-message="' . h($short . ((mb_strlen($line['text']) > 60) ? '…' : '')) . '" data-confirm="' . h(lang('Delete')) . '" data-variant="danger"') . '</li>';
}

/**
 * "Notebook".
 *
 * @param array $book ws_keeper_notebook()
 * @return string HTML
 */
function ws_keeper_notes_html($book)
{
    $folds = '';
    $names = array_column($book['pages'], 'name', 'key');

    foreach ($book['pages'] as $page) {
        $paused = ws_keeper_paused_of($page['lines']);
        $body = $paused ? '<div class="alert theme-warning small py-3 mb-0">' . h(lang(array('string' => 'Paused, as people undid it in two runs: {var:1}. To let it go on, delete one of these lessons.', 'vars' => implode(', ', array_map('ws_keeper_lesson_label', $paused))))) . '</div>' : '';
        $body .= ($page['percent'] > 100) ? '<div class="alert theme-warning small py-3 mb-0">' . h(lang('This page is full, so no new line can be written on it.')) . '</div>' : '';
        $body .= $page['lines'] ? '<ul class="ws-keeper-note-list">' . implode('', array_map('ws_keeper_notes_line_html', array_reverse($page['lines']))) . '</ul>' : '<p class="pg-text-2 mb-0">' . h(lang('Nothing is written here yet.')) . '</p>';
        $folds .= pg_sub_fold($page['name'], lang(array('string' => '{var:1}% full', 'vars' => min(100, $page['percent']))), $body, 'ws-keeper-page-' . $page['key']);
    }

    if ($book['removed']) {
        $rows = '';

        foreach ($book['removed'] as $line) {
            $rows .= ws_keeper_notes_line_html($line, $names[$line['page']] ?? lang('A duty that is no longer there'));
        }

        $folds .= pg_sub_fold(lang('Removed lines'), (string) count($book['removed']), '<p class="pg-text-2 mb-0">' . h($book['said']) . '</p><ul class="ws-keeper-note-list">' . $rows . '</ul>', 'ws-keeper-notes-removed');
    }

    return '<section class="pg-card ws-keeper-card" data-ws-keeper-part="notebook" aria-labelledby="ws-keeper-notes"><div><h2 class="pg-title-section mb-0" id="ws-keeper-notes" tabindex="-1">' . h(lang('Notebook')) . '</h2>'
        . '<p class="pg-text-2 mb-0 mt-1">' . h(lang('What it noted for its next runs. It writes a page for each duty and one for all of them.')) . '</p></div>'
        . '<div class="ws-keeper-allow ws-keeper-kept">' . $folds . '</div></section>';
}

/**
 * Deletes a line or puts one back, and draws the notebook again.
 *
 * @param string $action
 * @param array  $viewer
 * @param int    $id
 * @param int    $now
 * @return array ws_action_ok() with part and html, or ws_action_error()
 */
function ws_keeper_notes_action($action, $viewer, $id, $now)
{
    $back = $action === 'ws_site_keeper_note_back';
    $done = $back ? ws_keeper_notebook_put_back($viewer, $id, $now) : ws_keeper_notebook_delete($viewer, $id);

    return $done['ok'] ? ws_action_ok(array('part' => 'notebook', 'html' => ws_keeper_notes_html(ws_keeper_notebook($viewer, $now)), 'said' => $back ? lang('The line is back in the notebook.') : lang('The line is deleted.')))
        : ws_action_error($done['error']);
}
