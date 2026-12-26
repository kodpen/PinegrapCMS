<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the import forms (pg_list_run_screens()) show and take of a run that
 * was cut off (list_import_run.php): the question whether the same file sent again
 * goes on or begins again, and the line above the form that offers to
 * continue it or give it up. Only the person who started a run is offered
 * it, behind the screen's own access check.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_rows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_records.php');

/**
 * The choices of a posted import form, to go on with: neither its token nor
 * the fields of the questions asked in between, nor the character set, as the
 * rows are kept as they were read.
 *
 * @param array $post
 * @return array
 */
function pg_list_run_choices(array $post)
{
    return array_diff_key($post, array_flip(array('token', 'pg_sheet', 'pg_sheet_token', 'submit_import', 'submit_import_products', 'saved_once_key', 'list_run', 'list_run_answer', 'encoding')));
}

/**
 * Whether two sets of choices import a file in the same way. Pure.
 *
 * @param array $first
 * @param array $second
 * @return bool
 */
function pg_list_run_same_choices(array $first, array $second)
{
    unset($first['send_to'], $second['send_to']);
    ksort($first);
    ksort($second);

    return $first === $second;
}

/**
 * Whether a file sent again is read as the rows kept of its first time were.
 * A guess keeps the lines that are UTF-8 by themselves and a pick does not,
 * so the two differ in the same set too. Pure.
 *
 * @param array|null $first pg_csv_read_state(), null for a run kept without it
 * @param array|null $now
 * @return bool
 */
function pg_list_run_same_set($first, $now)
{
    $picked = (($now['source'] ?? '') === 'pick');

    if (!is_array($first) || !is_array($now)) {
        return !$picked;
    }

    return ($first['encoding'] === $now['encoding']) && (($now['encoding'] === 'utf-8') || (($first['source'] === 'pick') === $picked));
}

/**
 * @return string
 */
function pg_list_run_running_text()
{
    return lang('This file is being imported at this moment. Wait until it is done; its result is shown in the window that started it.');
}

/**
 * What the import form posted about a run that was cut off: Continue, Begin
 * Again or Give Up. Continue puts the choices of the first time back into
 * the request, so the screen checks and reads them as it did then.
 *
 * @param string $kind one of pg_list_run_screens()
 * @param array  $user
 * @return array|null null when a file was sent instead; else 'answer' (go,
 *                    again, drop) and 'refusal', plain text, '' for none,
 *                    and what pg_list_run_begin() takes
 */
function pg_list_run_answer($kind, $user)
{
    $token = $_POST['list_run'] ?? null;
    $answer = $_POST['list_run_answer'] ?? null;

    if (!is_string($token) || ($token === '')) {
        return null;
    }

    $fail = function ($text) use ($answer) {
        return array('answer' => $answer, 'refusal' => $text);
    };
    $lost = lang('This import is done or was given up, so there is nothing to continue.');
    $head = pg_list_run_head($token);

    if (!$head || ($head['kind'] !== $kind) || ((int) $head['user_id'] !== (int) $user['id']) || !in_array($answer, array('go', 'again', 'drop'), true)) {
        return $fail($lost);
    }

    $erased = pg_list_run_erased_mark();
    $lock = pg_list_run_lock($token);

    if (!$lock) {
        return $fail(pg_list_run_running_text());
    }

    // Read again under the lock: it may have ended meanwhile.
    $head = pg_list_run_unfinished($token);

    if (!$head) {
        return $fail($lost);
    }

    if ($answer === 'drop') {
        pg_list_run_leave(array('token' => $token, 'lock' => $lock, 'head' => $head));
        pg_list_run_delete($token);
        fclose($lock);
    } elseif ($answer === 'go') {
        if ($head['date_format'] !== DATE_FORMAT) {
            return $fail(lang('The date order of the site was changed after this import began, so the rest of its dates would be read the other way round. Change it back to continue, or give the import up.'));
        }

        if (isset($head['numbers']) && ($head['numbers'] !== pg_number_separators())) {
            return $fail(lang('Numbers are written another way than when this import began, so the rest of the file would be read differently. Choose the panel language of that time to continue, or give the import up.'));
        }

        $_POST = $head['post'] + array('token' => (string) ($_POST['token'] ?? ''));
        $_REQUEST['send_to'] = $head['post']['send_to'] ?? '';
    } elseif (in_array($kind, array('contacts', 'users'), true)) {
        $head = array('post' => pg_list_run_choices($_POST), 'date_format' => DATE_FORMAT, 'marks' => pg_list_run_marks($kind)) + $head;
    } else {
        // The rows as this time's choices read them. A question answered
        // late, after another one or an erasure, has none.
        $again = pg_list_run_again_head($token);

        if (!$again || !pg_list_run_same_choices($again['post'], pg_list_run_choices($_POST)) || ($again['date_format'] !== DATE_FORMAT)) {
            return $fail(lang('Send the file once more to begin again.'));
        }

        $head = array('marks' => pg_list_run_marks($kind)) + $again;
        $_POST = $head['post'] + array('token' => (string) ($_POST['token'] ?? ''));
    }

    // A form's fields are read from the request as a whole.
    $_REQUEST = $_POST + $_REQUEST;
    unset($head['token'], $head['done'], $head['time']);

    return array('answer' => $answer, 'refusal' => '', 'token' => $token, 'lock' => $lock, 'erased' => $erased, 'head' => $head);
}

/**
 * Whether the person's last import on a screen was of this very file and its
 * result still waits to be shown: the connection was lost before the answer
 * came, and the file sent again would import every row a second time.
 *
 * @param string $kind  one of pg_list_run_screens()
 * @param string $token
 * @return bool
 */
function pg_list_run_unseen($kind, $token)
{
    $list = new liveform(pg_list_run_screens()[$kind]['liveform']);

    return (($_SESSION['software']['list_run_done'][$kind] ?? '') === $token) && ($list->get_notices() !== array());
}

/**
 * The run of a file just sent. When the person's last import of the same
 * file was cut off, asks whether to go on or begin again and ends the
 * request; when it was done without its result being seen, shows that.
 *
 * @param string $kind    one of pg_list_run_screens()
 * @param array  $user
 * @param array  $upload  the file's entry in $_FILES, a CSV by now
 * @param array  $columns its headings
 * @param string $escape  how its backslashes are read
 * @param string $title   the screen's title
 * @param array|null $read what it was read as (pg_csv_read_state())
 * @param array  $more    what else the screen needs to go on, into the head
 * @param array  $again   'rows' and 'keys' as for pg_list_run_begin(), kept
 *                        while the person is asked, for Begin Again
 * @return array as pg_list_run_answer(), 'answer' new
 */
function pg_list_run_file($kind, $user, $upload, array $columns, $escape, $title, $read = null, array $more = array(), array $again = array())
{
    $run = array('answer' => 'new', 'refusal' => '', 'token' => '', 'lock' => null, 'head' => array(
        'kind'        => $kind,
        'user_id'     => (int) $user['id'],
        'name'        => (string) $upload['name'],
        'columns'     => $columns,
        'total'       => 0,
        'date_format' => DATE_FORMAT,
        'marks'       => pg_list_run_marks($kind),
        'post'        => pg_list_run_choices($_POST),
        'read'        => $read,
    ) + $more);

    // Without a folder of its own the import runs as one that cannot go on.
    if (pg_list_run_directory() === '') {
        return $run;
    }

    pg_list_run_sweep();
    $run['token'] = pg_list_run_token($kind, $user['id'], $upload['tmp_name'], $escape);

    if (pg_list_run_unseen($kind, $run['token'])) {
        pg_list_run_go($kind, lang('This file was imported just before; this is its result. Send it once more to import it again.'));
    }

    $run['erased'] = pg_list_run_erased_mark();
    $run['lock'] = pg_list_run_lock($run['token']);

    if (!$run['lock']) {
        $run['refusal'] = pg_list_run_running_text();

        return $run;
    }

    $old = pg_list_run_unfinished($run['token']);

    if ($old) {
        if ($again && !pg_list_run_keep_again($run, $again['rows'], $again['keys'])) {
            $run['refusal'] = pg_csv_open_message('write');

            return $run;
        }

        fclose($run['lock']);
        echo pg_list_run_question($old, $title, $read, $again !== array());
        exit();
    }

    return $run;
}

/**
 * Ends the request on the screen that shows a kind's results.
 *
 * @param string $kind
 * @param string $notice plain text
 * @return void
 */
function pg_list_run_go($kind, $notice)
{
    $screen = pg_list_run_screens()[$kind];
    (new liveform($screen['liveform']))->add_notice(h($notice));
    go(PATH . SOFTWARE_DIRECTORY . '/' . $screen['list']);
}

/**
 * Where a run stands, in one sentence.
 *
 * @param array $run pg_list_run_unfinished()
 * @return string plain text
 */
function pg_list_run_state_text(array $run)
{
    return lang(array('string' => 'The import of {var:1} was cut off on {var:2}: {var:3} of {var:4} rows are done.', 'vars' => array(
        $run['name'],
        get_absolute_time(array('timestamp' => $run['time'], 'format' => 'plain_text')),
        pg_format_number($run['done'], 0),
        pg_format_number($run['total'], 0),
    )));
}

/**
 * The page that asks what to do with a file whose import was cut off.
 *
 * @param array  $run   pg_list_run_unfinished()
 * @param string $title the screen's title
 * @param array|null $read what the file was read as now; in another set than
 *                         the first time, the rows kept cannot be begun again
 * @param bool   $again whether the rows as they were read now are kept too
 * @return string HTML
 */
function pg_list_run_question(array $run, $title, $read = null, $again = false)
{
    $same_set = pg_list_run_same_set($run['read'] ?? null, $read);
    $same = pg_list_run_same_choices($run['post'], pg_list_run_choices($_POST)) && ($same_set || !$again);
    $same_set = $same_set || $again;
    $url = pg_list_run_url($run['kind']);

    return pg_page_shell(array(
        'title'               => $title,
        'extra classes'       => 'pg-measure-edit',
        'icon'                => 'upload_file',
        'heading'             => $title,
        'heading_description' => lang('This file was being imported before. Continue where it stopped, or begin again.'),
    )) . '
<main id="content" class="container-fluid">
    <form action="' . h($url) . '" method="post">
        ' . get_token_field() . '
        ' . pg_sheet_import_hidden_fields(pg_list_run_choices($_POST)) . '
        <input type="hidden" name="list_run" value="' . h($run['token']) . '">
        <section class="pg-card p-5 my-7" aria-labelledby="pg_list_run_file">
            <h2 class="pg-title-section mb-4 text-break" id="pg_list_run_file">' . h($run['name']) . '</h2>
            <p class="text-break">' . h(pg_list_run_state_text($run)) . '</p>
            <p class="pg-field-help">' . h(lang('Continue: the rows that are done are not imported a second time.') . ($same ? '' : ' ' . lang('The choices of the first time stay in force, not the ones you made now.'))) . '</p>
            <p class="pg-field-help">' . h($same_set
                ? lang('Begin Again: every row is imported anew with the choices you made now, also the ones that are done.')
                : lang('The file is now read in another character set than the first time. Continue goes on in the first one. To import it in the other one, give this import up and send the file again; the rows that are done stay.')) . '</p>
            <div class="d-flex flex-wrap gap-3 mt-5">
                <button type="submit" class="pg-button pg-button-fill" name="list_run_answer" value="go">' . h(lang('Continue')) . '</button>
                ' . ($same_set
                    ? '<button type="submit" class="pg-button pg-button-quiet" name="list_run_answer" value="again">' . h(lang('Begin Again')) . '</button>'
                    : '<button type="submit" class="pg-button pg-button-danger" name="list_run_answer" value="drop">' . h(lang('Give Up')) . '</button>') . '
                <a class="pg-button pg-button-quiet" href="' . h($url) . '">' . h(lang('Cancel')) . '</a>
            </div>
        </section>
    </form>
</main>' . output_footer();
}

/**
 * The person's runs of a screen that were cut off, above its form, each with
 * Continue and Give Up. One that another request works on has neither.
 *
 * @param string $kind
 * @param array  $user
 * @return string HTML
 */
function pg_list_run_notes($kind, $user)
{
    $html = '';

    foreach (pg_list_run_own($kind, $user['id']) as $run) {
        $lock = pg_list_run_lock($run['token']);

        if (!$lock) {
            $html .= '
            <div class="alert theme-primary mb-7 text-break" role="status">'
                . h(lang(array('string' => '{var:1} is being imported at this moment: {var:2} of {var:3} rows are done.', 'vars' => array($run['name'], pg_format_number($run['done'], 0), pg_format_number($run['total'], 0))))) . '</div>';
            continue;
        }

        fclose($lock);
        $html .= '
            <form class="alert theme-warning d-flex flex-wrap align-items-center gap-3 mb-7" action="' . h(pg_list_run_url($kind)) . '" method="post">
                ' . get_token_field() . '
                <input type="hidden" name="list_run" value="' . h($run['token']) . '">
                <span class="flex-grow-1 text-break">' . h(pg_list_run_state_text($run)) . '</span>
                <button type="submit" class="pg-button pg-button-quiet pg-button-sm" name="list_run_answer" value="go">' . h(lang('Continue')) . '</button>
                <button type="submit" class="pg-button pg-button-danger pg-button-sm" name="list_run_answer" value="drop" data-confirm-content="'
                . h(lang('Give this import up? The rows that are done stay. The rest is not imported, and the file sent again begins anew.')) . '">' . h(lang('Give Up')) . '</button>
            </form>';
    }

    return $html;
}

/**
 * What the result adds: the character set the file was read as, and what is
 * to say of a run that was cut off and went on.
 *
 * @param array $run
 * @param array $cut_groups pg_list_run_announce()
 * @return array 'notices' and 'warnings', plain text
 */
function pg_list_run_result(array $run, array $cut_groups)
{
    $set = pg_csv_read_text($run['head']['read'] ?? null);
    $result = array('notices' => ($set === '') ? array() : array($set), 'warnings' => array());

    if ($run['resumed']) {
        $result['notices'][] = lang('This import was cut off and continued. The figures are of the whole file.');
    }

    if ($cut_groups) {
        $result['warnings'][] = lang(array('string' => 'The import was cut off while it started the campaign profiles and flows that follow joining these contact groups, so some contacts may have been left out: {var:1}', 'vars' => array(implode(', ', $cut_groups))));
    }

    return $result;
}
