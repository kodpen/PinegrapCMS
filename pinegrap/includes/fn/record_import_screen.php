<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Import Submitted Forms, "Correct existing records": the part of
 * import_submitted_forms.php that calls includes/fn/record_import.php.
 *
 * The form's choice (what names a record, the two switches, the restore
 * files kept), the preview with its counts and changes, the write in parts
 * with its progress, the result and the download of the restore file. Every
 * text of a file is escaped here; the rights are asked by the engine.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_import.php');

// Lines of a preview or a result on one page.
define('PG_RECORD_IMPORT_PAGE', 50);

/**
 * The address of a run on the screen.
 *
 * @param string $token
 * @param array  $more  show, p
 * @return string a raw address: h() where it is printed
 */
function pg_record_import_screen_url($token = '', $more = array())
{
    $query = http_build_query((($token !== '') ? array('import' => $token) : array()) + $more);

    return PATH . SOFTWARE_DIRECTORY . '/import_submitted_forms.php' . (($query !== '') ? '?' . $query : '');
}

/**
 * Answers in JSON and ends the request.
 *
 * @param int   $status
 * @param array $body
 * @return void
 */
function pg_record_import_screen_json($status, $body)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($body);
    exit();
}

/**
 * The requests of the screen's script, answered in JSON before
 * validate_user() would answer an ended session with HTML: one part of a
 * write (step=write), and what may name a record of a form (correct_keys).
 * Returns when the request is neither.
 *
 * @return void
 */
function pg_record_import_screen_ajax()
{
    $write = (($_POST['step'] ?? '') === 'write');

    if (!$write && !isset($_GET['correct_keys'])) {
        return;
    }

    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN) {
        pg_record_import_screen_json(401, array('ok' => false, 'message' => lang('Your session has expired. Reload the page and sign in again.')));
    }

    $user = validate_user();

    if (((int) $user['role'] > 2) && empty($user['manage_forms'])) {
        pg_record_import_screen_json(403, array('ok' => false, 'message' => lang('Access denied.')));
    }

    if (!$write) {
        $page_id = is_string($_GET['correct_keys']) ? (int) $_GET['correct_keys'] : 0;
        $refusal = pg_record_import_form_refusal($user, $page_id, $form);
        $keys = array();

        foreach (($refusal === '') ? pg_record_import_key_options($page_id) : array() as $value => $label) {
            $keys[] = array('value' => (string) $value, 'label' => (string) $label);
        }

        pg_record_import_screen_json(200, array('ok' => ($refusal === ''), 'message' => $refusal, 'keys' => $keys, 'restores' => ($refusal === '') ? pg_record_import_screen_restores($user, $page_id) : ''));
    }

    $session_token = (string) ($_SESSION['software']['token'] ?? '');
    $token = is_string($_POST['token'] ?? null) ? $_POST['token'] : '';

    if (($session_token === '') || !hash_equals($session_token, $token)) {
        pg_record_import_screen_json(403, array('ok' => false, 'message' => lang('Your session expired. Reload the page and try again.')));
    }

    pg_record_import_screen_json(200, pg_record_import_write($user, $_POST['import'] ?? '', 6));
}

/**
 * The posts of the screen's buttons: start (Confirm), discard, download.
 * Returns when the post is the import form's own.
 *
 * @param array    $user
 * @param liveform $liveform
 * @return void
 */
function pg_record_import_screen_post($user, $liveform)
{
    $step = (string) (is_string($_POST['step'] ?? null) ? $_POST['step'] : '');

    if (!in_array($step, array('start', 'discard', 'download', 'drop'), true)) {
        return;
    }

    validate_token_field();
    $token = is_string($_POST['import'] ?? null) ? $_POST['import'] : '';

    if ($step === 'download') {
        $file = pg_record_import_restore_file($user, $token);

        if ($file === null) {
            $liveform->add_error(lang('This restore file is no longer kept, or you may not edit the records of its form.'));
            go(pg_record_import_screen_url());
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $file['name'] . '"');
        header('Content-Length: ' . (int) filesize($file['path']));
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        readfile($file['path']);
        exit();
    }

    if ($step === 'discard') {
        $state = pg_record_import_open($user, $token);

        // A run that was confirmed has a restore file and stays.
        if ($state && ($state['status'] === 'preview')) {
            pg_record_import_delete($token);
        }

        go(pg_record_import_screen_url());
    }

    if ($step === 'drop') {
        $run = pg_record_import_give_up($user, $token);

        if (!$run['ok']) {
            $liveform->add_error(h($run['message']));
        }

        go(pg_record_import_screen_url($run['ok'] ? $token : ''));
    }

    // Confirmed anew: the same file's correction that was cut off ends.
    $cut = pg_record_import_open($user, $token)['cut'] ?? '';

    if (($cut !== '') && ((pg_record_import_state_read($cut)['status'] ?? '') === 'writing')) {
        $ended = pg_record_import_give_up($user, $cut);

        if (!$ended['ok']) {
            $liveform->add_error(h($ended['message']));
            go(pg_record_import_screen_url($token));
        }
    }

    // A small file is written at once; the rest is asked for by the screen.
    $run = pg_record_import_write($user, $token, 2);

    $state = pg_record_import_open($user, $token);

    // A preview that is gone or outdated is told by its own page.
    if (!$run['ok'] && $state && (($state['status'] !== 'preview') || !pg_record_import_outdated($state))) {
        $liveform->add_error(h($run['message']));
    }

    go(pg_record_import_screen_url($token));
}

/**
 * Whether the posted file corrects existing records: asked for, or the restore
 * file of a correction, which the screen says to import "as it is". Read as
 * new records, it would copy every record it is to put back.
 *
 * @param mixed  $choice  the posted file_does
 * @param int    $page_id
 * @param string $path
 * @return bool
 */
function pg_record_import_screen_corrects($choice, $page_id, $path)
{
    return ($choice === 'correct') || (pg_record_import_known($page_id, $path) !== '');
}

/**
 * The preview of the posted file, or why there is none.
 *
 * @param array    $user
 * @param liveform $liveform the errors are marked on it
 * @param int      $page_id
 * @param string   $path
 * @return void ends the request
 */
function pg_record_import_screen_preview($user, $liveform, $page_id, $path)
{
    $preview = pg_record_import_preview($user, $page_id, $path, array(
        'key'         => is_string($_POST['correct_key'] ?? null) ? $_POST['correct_key'] : '',
        'empty_cells' => !empty($_POST['correct_empty']),
        'add_new'     => !empty($_POST['correct_new']),
        'encoding'    => pg_csv_set_posted(),
    ));

    if (!$preview['ok']) {
        $liveform->mark_error('file', h($preview['message']));
        go(pg_record_import_screen_url());
    }

    $liveform->remove_form('import_submitted_forms');
    go(pg_record_import_screen_url($preview['token']));
}

/**
 * The card of the import form that asks what the file does.
 *
 * @param array    $user
 * @param liveform $liveform the values of a refused post
 * @return string
 */
function pg_record_import_screen_choice($user, $liveform)
{
    $correct = ($liveform->get_field_value('file_does') === 'correct');
    $page_id = (int) $liveform->get_field_value('custom_form_page_id');
    $ready = ($page_id > 0) && (pg_record_import_form_refusal($user, $page_id, $form) === '');
    $chosen = (string) $liveform->get_field_value('correct_key');
    $options = '';

    foreach ($ready ? pg_record_import_key_options($page_id) : array() as $value => $label) {
        $options .= '<option value="' . h($value) . '"' . (((string) $value === $chosen) ? ' selected' : '') . '>' . h($label) . '</option>';
    }

    $card = function ($value, $icon, $tone, $title, $text, $checked) {
        return '
                                    <div class="form-field form-field-card">
                                        <input class="radio" type="radio" name="file_does" value="' . $value . '" id="file_does_' . $value . '" aria-describedby="file_does_' . $value . '_help"' . ($checked ? ' checked' : '') . '>
                                        <label class="pg-start-head" for="file_does_' . $value . '"><span class="pg-icon-tile pg-tone-' . $tone . '" aria-hidden="true"><i class="bi ' . $icon . '"></i></span><strong>' . h($title) . '</strong><span class="pg-start-mark" aria-hidden="true"><i class="bi bi-check"></i></span></label>
                                        <div class="form-text" id="file_does_' . $value . '_help">' . h($text) . '</div>
                                    </div>';
    };
    $switch = function ($name, $title, $text) use ($liveform) {
        return '
                                        <div class="pg-card-inner-row"><div class="flex-grow-1 min-w-0"><label class="pg-list-row-title" for="' . $name . '">' . h($title) . '</label><div class="pg-text-meta" id="' . $name . '_help">' . h($text) . '</div></div><input type="checkbox" class="pg-switch" id="' . $name . '" name="' . $name . '" value="1" aria-describedby="' . $name . '_help"' . ($liveform->get_field_value($name) ? ' checked' : '') . '></div>';
    };

    return '
                        <div class="card mb-7">
                            <h2 class="card-header bg-reset border-0 pg-title-section" id="file_does_title">
                                ' . h(lang('What the File Does')) . '
                            </h2>
                            <div class="card-body pt-0">
                                <div class="pg-start pg-start-choice my-3" role="radiogroup" aria-labelledby="file_does_title">'
        . $card('add', 'bi-plus-lg', 'blue', lang('Add new records'), lang('Every line becomes a new record.'), !$correct)
        . $card('correct', 'bi-pencil', 'teal', lang('Correct existing records'), lang('Every line changes the record it names. You see the changes first, and they can be undone.'), $correct) . '
                                </div>
                                <div id="correct_fields"' . ($correct ? '' : ' hidden') . '>
                                    <div class="my-5">
                                        <label class="pg-field-label" for="correct_key">' . h(lang('Which column names the record?')) . '</label>
                                        <span class="pg-input"><select id="correct_key" name="correct_key" aria-describedby="correct_key_help"' . ($ready ? '' : ' disabled') . '>' . $options . '</select></span>
                                        <div class="pg-field-help" id="correct_key_help" role="status">' . h($ready ? lang('A line changes the one record that has the same value in this field.') : lang('Select the custom form first.')) . '</div>
                                    </div>
                                    <div class="pg-card-inner my-5">'
        . $switch('correct_empty', lang('An empty cell empties the field'), lang('Off: an empty cell changes nothing.'))
        . $switch('correct_new', lang('Add the lines that match no record'), lang('Off: these lines are counted and left out.')) . '
                                    </div>
                                    <div id="correct_restores">' . ($ready ? pg_record_import_screen_restores($user, $page_id) : '') . '</div>
                                </div>
                            </div>
                        </div>';
}

/**
 * The hidden forms the buttons of the screen post, beside the import form
 * as a form cannot stand in another.
 *
 * @return string
 */
function pg_record_import_screen_forms()
{
    $html = '';

    foreach (array('start', 'discard', 'download', 'drop') as $step) {
        $html .= '
            <form id="record_import_' . $step . '" action="import_submitted_forms.php" method="post" hidden>' . get_token_field() . '<input type="hidden" name="step" value="' . $step . '"></form>';
    }

    return $html;
}

/**
 * The import form's script: the fields of the chosen card, what may name a
 * record of the chosen form, and the words of the button.
 *
 * @return string
 */
function pg_record_import_screen_choice_script()
{
    $json = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

    return '
            <script>
                (function () {
                    var picker = document.getElementById("custom_form_page_id");
                    var fields = document.getElementById("correct_fields");
                    var correct = document.getElementById("file_does_correct");
                    var key = document.getElementById("correct_key");
                    var help = document.getElementById("correct_key_help");
                    var restores = document.getElementById("correct_restores");
                    var button = document.querySelector("#submit_import .pg-btn-label");
                    var words = ' . json_encode(array(
        'add'     => lang('Import Submitted Forms'),
        'correct' => lang('Show the Changes'),
        'help'    => lang('A line changes the one record that has the same value in this field.'),
        'choose'  => lang('Select the custom form first.'),
        'error'   => lang('An error occurred.'),
    ), $json) . ';
                    var asked = 0;
                    function show() {
                        fields.hidden = !correct.checked;
                        button.textContent = correct.checked ? words.correct : words.add;
                    }
                    function ask() {
                        var turn = ++asked;
                        var before = key.value;
                        key.disabled = true;
                        key.textContent = "";
                        restores.textContent = "";
                        help.textContent = words.choose;
                        if (picker.value === "") { return; }
                        fetch("import_submitted_forms.php?correct_keys=" + encodeURIComponent(picker.value), { credentials: "same-origin" }).then(function (response) {
                            return response.json();
                        }).then(function (answer) {
                            if (turn !== asked) { return; }
                            help.textContent = answer.ok ? words.help : (answer.message || words.error);
                            (answer.keys || []).forEach(function (one) {
                                key.add(new Option(one.label, one.value, false, one.value === before));
                            });
                            key.disabled = !answer.ok;
                            restores.innerHTML = answer.restores || "";
                        }).catch(function () {
                            if (turn === asked) { help.textContent = words.error; }
                        });
                    }
                    document.querySelectorAll("input[name=file_does]").forEach(function (radio) { radio.addEventListener("change", show); });
                    picker.addEventListener("change", ask);
                    // The browser may put earlier choices back on return.
                    window.addEventListener("pageshow", function () { show(); if (picker.value !== "" && !key.options.length) { ask(); } });
                })();
            </script>';
}

/**
 * The restore files kept for a form, for whoever may edit its records.
 *
 * @param array $user
 * @param int   $page_id
 * @return string '' when there are none
 */
function pg_record_import_screen_restores($user, $page_id)
{
    $rows = '';

    foreach (pg_record_import_restores($user, $page_id) as $run) {
        $name = (string) db_value("SELECT user_username FROM user WHERE user_id = '" . (int) $run['user_id'] . "'");
        $when = get_absolute_time(array('timestamp' => $run['created'], 'format' => 'plain_text'));
        $rows .= '
                                        <div class="pg-card-inner-row"><div class="flex-grow-1 min-w-0"><strong class="pg-list-row-title">' . h($when . (($name !== '') ? ' · ' . $name : '')) . '</strong><div class="pg-text-meta">'
            . h(lang(array('string' => '{var:1} record(s) as they were. Kept until {var:2}.', 'vars' => array(pg_format_number($run['records'], 0), get_absolute_time(array('timestamp' => $run['expires'], 'type' => 'date', 'size' => 'long', 'format' => 'plain_text')))))) . '</div></div>'
            . pg_record_import_screen_download($run['token'], lang('Download'), lang('Download') . ': ' . $when, true) . '</div>';
    }

    return ($rows === '') ? '' : '
                                    <div class="pg-group-label">' . h(lang('Earlier corrections that can be undone')) . '</div>
                                    <div class="pg-card-inner">' . $rows . '
                                    </div>
                                    <div class="pg-field-help">' . h(lang('To undo a correction, download its file and import it here as it is.')) . '</div>';
}

/**
 * The button that downloads a restore file.
 *
 * @param string $token
 * @param string $text
 * @param string $label the name for a screen reader, '' for the text
 * @param bool   $small
 * @return string
 */
function pg_record_import_screen_download($token, $text, $label = '', $small = false)
{
    return '<button type="submit" form="record_import_download" formnovalidate name="import" value="' . h($token) . '" class="pg-button pg-button-quiet' . ($small ? ' pg-button-sm' : '') . '"' . (($label !== '') ? ' aria-label="' . h($label) . '"' : '') . '><i class="bi bi-download" aria-hidden="true"></i>' . h($text) . '</button>';
}

/**
 * The person's imports that were confirmed and stopped before their end,
 * each with the way on.
 *
 * @param array $user
 * @return string
 */
function pg_record_import_screen_unfinished($user)
{
    $html = '';

    foreach (pg_record_import_unfinished($user) as $run) {
        $form_name = (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '" . (int) $run['page_id'] . "'");
        $html .= '
            <div class="alert theme-warning d-flex flex-wrap align-items-center gap-3 mb-7" role="status"><span class="flex-grow-1">'
            . h(lang(array('string' => 'A correction of {var:1} is not finished: {var:2} of {var:3} line(s) are done.', 'vars' => array($form_name, pg_format_number($run['position'], 0), pg_format_number($run['total'], 0))))) . '</span>
                <a class="pg-button pg-button-quiet pg-button-sm" href="' . h(pg_record_import_screen_url($run['token'])) . '">' . h(lang('Continue')) . '</a>
                <button type="submit" form="record_import_drop" name="import" value="' . h($run['token']) . '" class="pg-button pg-button-danger pg-button-sm" data-confirm-content="'
                . h(lang('Give this correction up? The records that are done stay corrected, and their restore file is kept.')) . '">' . h(lang('Give Up')) . '</button></div>';
    }

    return $html;
}

/**
 * What a preview says when a correction with the very same file was cut off.
 *
 * @param array $state
 * @return string
 */
function pg_record_import_screen_cut($state)
{
    $cut = (($state['cut'] ?? '') !== '') ? pg_record_import_state_read($state['cut']) : null;

    if (!$cut || ($cut['status'] !== 'writing')) {
        return '';
    }

    $run = pg_record_import_progress($cut);

    return '
                        <div class="alert theme-warning d-flex flex-wrap align-items-center gap-3 mb-7" role="status"><span class="flex-grow-1">'
        . h(lang(array('string' => 'A correction with this same file was cut off: {var:1} of {var:2} line(s) are done. Continue it with the choices of the first time, or confirm this preview to begin again.', 'vars' => array(pg_format_number($run['position'], 0), pg_format_number($run['total'], 0))))) . '</span>
                            <a class="pg-button pg-button-quiet pg-button-sm" href="' . h(pg_record_import_screen_url($state['cut'])) . '">' . h(lang('Continue')) . '</a></div>';
}

/**
 * A run's own page: its preview, its progress or its result.
 *
 * @param array  $user
 * @param mixed  $token
 * @param array  $query show (changes, left, new), p
 * @return array 'refusal' => why there is none ('' otherwise), 'main',
 *               'side', 'buttons', 'script'
 */
function pg_record_import_screen_run($user, $token, $query)
{
    $state = pg_record_import_open($user, $token);

    if ($state === null) {
        return array('refusal' => lang('The preview has expired. Upload the file again.'));
    }

    if (($state['status'] === 'preview') && pg_record_import_outdated($state)) {
        return array('refusal' => pg_record_import_outdated_text());
    }

    $form_name = (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '" . (int) $state['page_id'] . "'");
    $parts = array('refusal' => '', 'main' => '', 'side' => pg_record_import_screen_summary($state, $form_name), 'buttons' => '', 'script' => '');
    $back = '<a class="pg-button pg-button-quiet" href="' . h(pg_record_import_screen_url()) . '">' . h(lang('Import Another File')) . '</a>';

    if ($state['status'] === 'preview') {
        $writes = pg_record_import_progress($state)['total'];
        $parts['main'] = pg_record_import_screen_cut($state) . pg_record_import_screen_preview_notes($state) . pg_record_import_screen_figures($state) . pg_record_import_screen_rows($user, $token, $state, $query);
        $parts['buttons'] = '<button type="submit" form="record_import_discard" name="import" value="' . h($token) . '" class="pg-button pg-button-quiet">' . h(lang('Discard the upload')) . '</button>'
            . (($writes > 0) ? '<button type="submit" form="record_import_start" name="import" value="' . h($token) . '" class="pg-button pg-button-fill"><i class="bi bi-check-lg" aria-hidden="true"></i>' . h(($state['restore'] !== '') ? lang('Put the Records Back') : lang('Confirm the Changes')) . '</button>' : '');

        return $parts;
    }

    if ($state['status'] === 'writing') {
        $parts['main'] = pg_record_import_screen_progress($state);
        $parts['script'] = pg_record_import_screen_progress_script($token);

        return $parts;
    }

    $progress = pg_record_import_progress($state);
    $parts['main'] = (!empty($state['given_up']) ? '
                        <div class="alert theme-warning mb-7">' . h(lang(array('string' => 'This correction was given up: {var:1} of {var:2} line(s) are done.', 'vars' => array(pg_format_number($progress['position'], 0), pg_format_number($progress['total'], 0))))) . '</div>' : '') . pg_record_import_screen_figures($state)
        . ($progress['restore'] ? '
                        <div class="card mb-7">
                            <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('The Records as They Were')) . '</h2>
                            <div class="card-body pt-0">
                                <p class="my-3">' . h(lang(array('string' => 'To undo this correction, download this file and import it here as it is: every record it changed gets back what it held. Records that were added stay. The file is kept here until {var:1}.', 'vars' => array(get_absolute_time(array('timestamp' => $state['confirmed'] + PG_RECORD_IMPORT_KEEP, 'type' => 'date', 'size' => 'long', 'format' => 'plain_text')))))) . '</p>
                                ' . pg_record_import_screen_download($token, lang('Download the Restore File')) . '
                            </div>
                        </div>' : '')
        . ((($progress['skipped'] + $state['counts']['left']) > 0) ? pg_record_import_screen_rows($user, $token, $state, $query) : '');
    $parts['buttons'] = $back . '<a class="pg-button pg-button-fill" href="' . h(PATH . SOFTWARE_DIRECTORY . '/view_submitted_forms.php') . '">' . h(lang('Submitted Forms')) . '</a>';

    return $parts;
}

/**
 * The Summary card: the form, what names a record, the two switches.
 *
 * @param array  $state
 * @param string $form_name
 * @return string
 */
function pg_record_import_screen_summary($state, $form_name)
{
    $rows = array(array(lang('Custom Form'), $form_name));

    // Which character set the plan's texts were read in.
    if (pg_csv_read_text($state['set'] ?? null) !== '') {
        $rows[] = array(lang('File'), pg_csv_read_text($state['set']));
    }

    if ($state['restore'] === '') {
        $keys = pg_record_import_key_options($state['page_id']);
        $rows[] = array(lang('A record is named by'), (string) ($keys[$state['key'] ?? ''] ?? ''));
        $rows[] = array(lang('An empty cell empties the field'), !empty($state['empty_cells']) ? lang('Yes') : lang('No'));
        $rows[] = array(lang('Add the lines that match no record'), !empty($state['add_new']) ? lang('Yes') : lang('No'));
    }

    $html = '';

    foreach ($rows as $index => $row) {
        $html .= '
                                    <div class="d-flex justify-content-between gap-3 py-2' . (($index === count($rows) - 1) ? '' : ' border-bottom') . '"><dt class="fw-normal">' . h($row[0]) . '</dt><dd class="mb-0 fw-bold text-end ' . (($index < count($rows) - 2) ? 'text-break' : 'text-nowrap') . '">' . h($row[1]) . '</dd></div>';
    }

    return '
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Summary')) . '</h2>
                                <div class="card-body pt-0"><dl class="mb-0">' . $html . '
                                </dl></div>
                            </div>';
}

/**
 * What a person must know before the counts: a restore file, and the columns
 * that correct nothing.
 *
 * @param array $state
 * @return string
 */
function pg_record_import_screen_preview_notes($state)
{
    // A restore file's plan has no columns.
    $names = array_map('pg_csv_headings_text', $state['headings']);
    $notes = pg_submitted_form_import_notes($state['headings']);

    foreach (array(
        'files'    => lang(array('string' => 'These columns fill a file upload field and are left out, as a file is changed on the record itself: {var:1}', 'vars' => array($names['files']))),
        'seconds'  => lang(array('string' => 'These fields keep hours and minutes, so the seconds in the file are left out: {var:1}. Use a Text Box field for a finish time or a duration.', 'vars' => array($names['seconds']))),
    ) as $list => $sentence) {
        if ($names[$list] !== '') {
            $notes[] = $sentence;
        }
    }

    if (!empty($state['address'])) {
        $notes[] = lang('The file changes the e-mail address of records. The accounts that sent those records go on seeing them; that is changed on the record itself, together with its address.');
    }

    return (($state['restore'] !== '') ? '
                        <div class="alert theme-info mb-7">' . h(lang('This file puts the records back as they were before a correction. What names a record and the two switches do not count for it.')) . '</div>' : '')
        . ($notes ? '
                        <div class="alert theme-warning mb-7">' . implode('<br>', array_map('h', $notes)) . '</div>' : '');
}

/**
 * The counts of a preview or of a run that is done.
 *
 * @param array $state
 * @return string
 */
function pg_record_import_screen_figures($state)
{
    if ($state['status'] === 'done') {
        $figures = array(
            array(lang('Changed'), $state['done']['changed'], ''),
            array(lang('Newly Added'), $state['done']['added'], ''),
            array(lang('Skipped'), $state['done']['skipped'], ''),
            array(lang('Left Out'), $state['counts']['left'], lang('as the preview said')),
        );

        if ($state['counts']['left'] === 0) {
            unset($figures[3]);
        }
    } else {
        $figures = array(
            array(lang('Will Change'), $state['counts']['change'], ''),
            array(lang('New'), $state['counts']['new'], $state['add_new'] ? lang('will be added') : lang('not added: the switch is off')),
            array(lang('Staying the Same'), $state['counts']['same'], lang('the same as now')),
            array(lang('Left Out'), $state['counts']['left'], lang('with the reason')),
        );

        // A restore file adds nothing.
        if ($state['restore'] !== '') {
            unset($figures[1]);
        }
    }

    $html = '';

    foreach ($figures as $figure) {
        $html .= '
                            <div class="pg-card pg-figure"><span class="pg-figure-label">' . h($figure[0]) . '</span><span class="pg-figure-value">' . h(pg_format_number($figure[1], 0)) . '</span>' . (($figure[2] !== '') ? '<span class="pg-figure-note">' . h($figure[2]) . '</span>' : '') . '</div>';
    }

    return '
                        <div class="pg-figures mb-7" style="--pg-figures: ' . count($figures) . ';" role="group" aria-label="' . h(lang('Summary')) . '">' . $html . '
                        </div>';
}

/**
 * One page of the lines: the changes, the new lines and the lines left out
 * of a preview, or what a run skipped.
 *
 * @param array  $user
 * @param string $token
 * @param array  $state
 * @param array  $query show, p
 * @return string
 */
function pg_record_import_screen_rows($user, $token, $state, $query)
{
    $views = array_filter((($state['status'] === 'done') ? array(
        'skipped' => array(lang('Skipped'), $state['done']['skipped']),
    ) : array(
        'change' => array(lang('Changes'), $state['counts']['change']),
        'new'    => array(lang('New'), $state['counts']['new']),
    )) + array('left' => array(lang('Left Out'), $state['counts']['left'])), function ($view) {
        return $view[1] > 0;
    });

    if (!$views) {
        return '
                        <div class="card mb-7"><div class="card-body"><div class="ws-empty py-5" role="status"><i class="bi bi-check2-circle" aria-hidden="true"></i>' . h(lang('The records already hold what the file says. There is nothing to change.')) . '</div></div></div>';
    }

    $show = is_string($query['show'] ?? null) && isset($views[$query['show']]) ? $query['show'] : key($views);
    $total = (int) $views[$show][1];
    $pages = max(1, (int) ceil($total / PG_RECORD_IMPORT_PAGE));
    $page = min($pages, max(1, is_string($query['p'] ?? null) ? (int) $query['p'] : 1));
    $from = ($page - 1) * PG_RECORD_IMPORT_PAGE;
    $rows = pg_record_import_rows($user, $token, $show, $from, PG_RECORD_IMPORT_PAGE);
    $tabs = '';

    foreach ($views as $view => $face) {
        $tabs .= '<a class="pg-seg-item' . (($view === $show) ? ' active" aria-current="true' : '') . '" href="' . h(pg_record_import_screen_url($token, array('show' => $view))) . '">' . h($face[0]) . ' <span class="pg-seg-count">' . h(pg_format_number($face[1], 0)) . '</span></a>';
    }

    $step = function ($to, $label, $icon, $open) use ($token, $show) {
        return $open ? '<a class="pg-icon-button pg-icon-button-sm" href="' . h(pg_record_import_screen_url($token, array('show' => $show, 'p' => $to))) . '" aria-label="' . h($label) . '"><i class="bi ' . $icon . '" aria-hidden="true"></i></a>' : '';
    };
    $body = '';

    foreach ($rows as $row) {
        $body .= pg_record_import_screen_row($show, $row);
    }

    // What a run skipped may be gone from its list since (an erasure).
    if (!$rows) {
        $body = '
                                    <tr><td colspan="4">' . h(lang('These lines are no longer kept.')) . '</td></tr>';
    }

    $columns = array('<th scope="col">' . h(lang('Record')) . '</th>', '<th scope="col" class="pg-embedded-table-tight">' . h(lang('Line in the File')) . '</th>');

    if ($show === 'change') {
        // A restore file's plan names records, not lines.
        $columns = array($columns[0], '<th scope="col">' . h(lang('Field')) . '</th>', '<th scope="col">' . h(lang('Now')) . '</th>', '<th scope="col">' . h(lang('After')) . '</th>');
    } elseif ($show !== 'new') {
        $columns[] = '<th scope="col">' . h(lang('Reason')) . '</th>';
    }

    return '
                        <div class="card overflow-hidden mb-7">
                            <div class="card-header bg-reset border-0 d-flex flex-wrap align-items-center gap-3">' . ((count($views) > 1)
        ? '<nav class="pg-seg" aria-label="' . h(lang('Lines of the file')) . '">' . $tabs . '</nav>'
        : '<h2 class="pg-title-section mb-0">' . h($views[$show][0]) . '</h2>') . '</div>
                            <div class="table-responsive"><table class="table table-hover mb-0 pg-embedded-table">
                                <thead><tr>' . implode('', $columns) . '</tr></thead>
                                <tbody>' . $body . '
                                </tbody>
                            </table></div>' . (($pages > 1) ? '
                            <nav class="pg-embedded-table-foot d-flex align-items-center justify-content-end gap-3" aria-label="' . h(lang('Pages')) . '"><span class="pg-text-meta">' . h(lang(array('string' => '{var:1}–{var:2} of {var:3}', 'vars' => array(pg_format_number($from + 1, 0), pg_format_number(min($total, $from + PG_RECORD_IMPORT_PAGE), 0), pg_format_number($total, 0))))) . '</span>'
        . $step($page - 1, lang('Previous page'), 'bi-chevron-left', $page > 1) . $step($page + 1, lang('Next page'), 'bi-chevron-right', $page < $pages) . '</nav>' : '') . '
                        </div>';
}

/**
 * One line: a change is a table row a field, under its record's name.
 *
 * @param string $show change, new, left or skipped
 * @param array  $row  pg_record_import_rows()
 * @return string
 */
function pg_record_import_screen_row($show, $row)
{
    $key = (string) ($row['key'] ?? '');
    $code = (string) ($row['code'] ?? '');
    $line = (int) ($row['line'] ?? 0);
    $shown = ($key !== '') ? $key : (($code !== '') ? $code : '—');
    // A number or a code stays on one line; a long key wraps.
    $name = '<bdi' . ((mb_strlen($shown, 'UTF-8') <= 20) ? ' class="text-nowrap"' : '') . '>' . h($shown) . '</bdi>';

    if ((int) ($row['id'] ?? 0) > 0) {
        $name = '<a href="edit_submitted_form.php?id=' . (int) $row['id'] . '" target="_blank" rel="noopener">' . $name . '</a>';
    }

    if ($show !== 'change') {
        return '
                                    <tr><td class="pg-embedded-table-text text-break">' . $name . '</td><td class="pg-embedded-table-tight">' . (($line > 0) ? h(pg_format_number($line, 0)) : '') . '</td>' . (($show !== 'new') ? '<td class="pg-embedded-table-text text-break">' . h((string) ($row['reason'] ?? '')) . '</td>' : '') . '</tr>';
    }

    $value = function ($text) {
        return ((string) $text === '') ? '<span class="pg-text-meta">' . h(lang('empty')) . '</span>' : '<bdi>' . nl2br(h($text)) . '</bdi>';
    };
    $fields = $row['fields'] ?? array();
    $html = '';

    foreach ($fields as $index => $field) {
        $html .= '
                                    <tr>' . (($index === 0) ? '<td class="pg-embedded-table-text text-break align-top" rowspan="' . count($fields) . '">' . $name . (($line > 0) ? '<div class="pg-text-meta">' . h(lang(array('string' => 'line {var:1}', 'vars' => array(pg_format_number($line, 0))))) . '</div>' : '') . '</td>' : '')
            . '<td class="pg-embedded-table-text text-break">' . h($field['label']) . '</td><td class="pg-embedded-table-text text-break">' . $value($field['old']) . '</td><td class="pg-embedded-table-text text-break">' . $value($field['new']) . '</td></tr>';
    }

    return $html;
}

/**
 * The card of a write in progress.
 *
 * @param array $state
 * @return string
 */
function pg_record_import_screen_progress($state)
{
    $run = pg_record_import_progress($state);
    $percent = ($run['total'] > 0) ? (int) floor(100 * $run['position'] / $run['total']) : 0;

    return '
                        <div class="card mb-7">
                            <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Correcting the Records')) . '</h2>
                            <div class="card-body pt-0">
                                <p class="my-3" id="record_import_progress" role="status">' . h(lang(array('string' => '{var:1} of {var:2} line(s) are done.', 'vars' => array(pg_format_number($run['position'], 0), pg_format_number($run['total'], 0))))) . '</p>
                                <div class="progress my-3" role="progressbar" aria-label="' . h(lang('Correcting the Records')) . '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $percent . '"><div class="progress-bar" style="width: ' . $percent . '%"></div></div>
                                <p class="pg-text-meta my-3">' . h(lang('Keep this page open. If it is closed, the correction stops where it is and can be continued from Import Submitted Forms.')) . '</p>
                                <button type="button" class="pg-button pg-button-fill" id="record_import_continue" hidden>' . h(lang('Continue')) . '</button>
                            </div>
                        </div>';
}

/**
 * Asks for the parts of a write one after the other. A part that fails is
 * tried again twice, as a lost connection usually comes back; then the
 * reason is shown with a button that goes on.
 *
 * @param string $token
 * @return string
 */
function pg_record_import_screen_progress_script($token)
{
    return '
            <script>
                (function () {
                    var status = document.getElementById("record_import_progress");
                    var bar = document.querySelector(".progress[role=progressbar]");
                    var again = document.getElementById("record_import_continue");
                    var form = document.getElementById("record_import_start");
                    var words = ' . json_encode(array('progress' => lang('{var:1} of {var:2} line(s) are done.'), 'error' => lang('The connection was lost. What was written so far is kept.')), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
                    var number = new Intl.NumberFormat(document.documentElement.lang || undefined);
                    var failed = 0;
                    function stop(text) {
                        status.textContent = text;
                        again.hidden = false;
                    }
                    function part() {
                        var body = new URLSearchParams();
                        body.set("step", "write");
                        body.set("import", ' . json_encode($token) . ');
                        body.set("token", form.elements.token.value);
                        fetch("import_submitted_forms.php", { method: "POST", body: body, credentials: "same-origin" }).then(function (response) {
                            return response.json();
                        }).then(function (run) {
                            failed = 0;
                            if (!run.ok) { stop(run.message || words.error); return; }
                            var percent = run.total ? Math.floor(100 * run.position / run.total) : 100;
                            status.textContent = words.progress.replace("{var:1}", number.format(run.position)).replace("{var:2}", number.format(run.total));
                            bar.setAttribute("aria-valuenow", percent);
                            bar.firstElementChild.style.width = percent + "%";
                            if (run.done) { window.location.reload(); } else { part(); }
                        }).catch(function () {
                            if (++failed < 3) { window.setTimeout(part, 3000); } else { stop(words.error); }
                        });
                    }
                    again.addEventListener("click", function () { again.hidden = true; failed = 0; part(); });
                    part();
                })();
            </script>';
}
