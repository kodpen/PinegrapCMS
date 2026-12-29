<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A panel create form saved, gone back to and saved again. Back shows the
 * form as it was sent, from the back/forward cache or filled in again by the
 * browser, and a second Save made a second record: a second gift card, a
 * second transfer. Each opened form carries a key; the same form sent again
 * with the same contents opens the screen the first save ended on and says
 * that nothing was saved again. A form whose contents changed is saved, and
 * so is one opened anew.
 *
 * A comment form carries no key: a comment is recognised by its text, among
 * the comments this session sent to the same thread
 * (pg_comment_sent_already()).
 *
 * A form that sends or adds and ends on its own screen (an e-mailed invoice,
 * a scan of a stock count) answers a second sending as it answered the first
 * (pg_form_saved_once_answer()).
 *
 * Loaded by the screens that use it (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Saved forms remembered in the session, the oldest dropped first.
define('PG_FORM_SAVED_ONCE_KEPT', 20);

/**
 * The hidden key of a create form, printed inside the form. When Back loads
 * the page again instead of taking it from the back/forward cache, the server
 * prints a new key; the history entry keeps the first one and the script puts
 * it back. A reload asks for an empty form and keeps the new key.
 *
 * @return string
 */
function pg_form_saved_once_field()
{
    return '<input type="hidden" name="saved_once_key" value="' . bin2hex(random_bytes(16)) . '">'
        . '<script>(function(f){try{var s=history.state||{},n=performance.getEntriesByType("navigation")[0];if(s.pgSavedOnce&&n&&n.type==="back_forward"){f.value=s.pgSavedOnce;}'
        . 'else{history.replaceState(Object.assign({},s,{pgSavedOnce:f.value}),"");}}catch(e){}})(document.currentScript.previousElementSibling);</script>';
}

/**
 * The posted key, '' when there is none that this module printed. Pure.
 *
 * @param array $post
 * @return string
 */
function pg_form_saved_once_key($post)
{
    $key = $post['saved_once_key'] ?? '';

    return (is_string($key) && preg_match('/^[0-9a-f]{32}\z/', $key)) ? $key : '';
}

/**
 * The contents of a posted form as one value; the form token, renewed after
 * a new sign-in, is no part of them. Pure.
 *
 * @param array $post
 * @return string
 */
function pg_form_saved_once_contents($post)
{
    unset($post['token'], $post['saved_once_key']);
    ksort($post);

    return hash('sha256', serialize($post));
}

/**
 * The files a form sent, as field and place => hash of the contents. An
 * empty file field is left out; one that did not arrive in whole has a hash
 * no stored file has.
 *
 * @param mixed $files $_FILES
 * @return array
 */
function pg_form_saved_once_files($files)
{
    $hashes = array();

    foreach ((is_array($files) ? $files : array()) as $field => $file) {
        $names = (array) ($file['name'] ?? array());
        $paths = (array) ($file['tmp_name'] ?? array());

        foreach ($names as $place => $name) {
            if (!is_string($name) || ($name === '')) {
                continue;
            }

            $path = $paths[$place] ?? '';
            $hashes[$field . '.' . $place] = (is_string($path) && ($path !== '') && is_file($path)) ? (string) hash_file('sha256', $path) : 'none';
        }
    }

    return $hashes;
}

/**
 * The earlier save of this very form, or null. Pure.
 *
 * A file chosen anew is a change. A file missing now is none: a form loaded
 * again on Back has empty file fields.
 *
 * @param mixed  $kept    what pg_form_saved_once_keep() returned
 * @param string $screen
 * @param array  $post
 * @param array  $files   pg_form_saved_once_files()
 * @return array|null url, form
 */
function pg_form_saved_once_find($kept, $screen, $post, $files = array())
{
    $key = pg_form_saved_once_key($post);
    $save = (($key !== '') && is_array($kept)) ? ($kept[$screen . ':' . $key] ?? null) : null;

    if (!is_array($save) || ($save['contents'] !== pg_form_saved_once_contents($post))) {
        return null;
    }

    return (array_diff_assoc($files, $save['files'] ?? array()) === array()) ? $save : null;
}

/**
 * The remembered saves with this one added. Pure.
 *
 * @param mixed  $kept
 * @param string $screen
 * @param array  $post
 * @param string $url   the address the save ends on
 * @param string $form  the liveform that screen shows notices of
 * @param array  $files pg_form_saved_once_files()
 * @return array
 */
function pg_form_saved_once_keep($kept, $screen, $post, $url, $form, $files = array())
{
    $kept = is_array($kept) ? $kept : array();
    $key = pg_form_saved_once_key($post);

    if ($key === '') {
        return $kept;
    }

    unset($kept[$screen . ':' . $key]);
    $kept[$screen . ':' . $key] = array('contents' => pg_form_saved_once_contents($post), 'url' => $url, 'form' => $form, 'files' => $files);

    return array_slice($kept, -PG_FORM_SAVED_ONCE_KEPT, null, true);
}

/**
 * Ends the request on the screen of the first save when this form was saved
 * already; otherwise returns and the form is saved. Called right after the
 * form token's check, before $_POST is changed.
 *
 * @param string $screen
 */
function pg_form_saved_once_open($screen)
{
    // The contents as posted, for pg_form_saved_once_remember(): a screen may
    // tidy $_POST and move the uploads before it saves.
    $GLOBALS['pg_form_saved_once_post'] = $_POST;
    $GLOBALS['pg_form_saved_once_files'] = pg_form_saved_once_files($_FILES);

    $save = pg_form_saved_once_find($_SESSION['software']['forms_saved_once'] ?? null, $screen, $_POST, $GLOBALS['pg_form_saved_once_files']);

    if ($save === null) {
        return;
    }

    include_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
    (new liveform($save['form']))->add_notice(lang('This form was saved already, so nothing was saved again. To add another one, open an empty form.'));

    go($save['url']);
}

/**
 * Remembers a form just saved, before the redirect.
 *
 * @param string $screen
 * @param string $url   the address the save ends on, a path of this site
 * @param string $form  the liveform that screen shows notices of
 */
function pg_form_saved_once_remember($screen, $url, $form)
{
    $_SESSION['software']['forms_saved_once'] = pg_form_saved_once_keep(
        $_SESSION['software']['forms_saved_once'] ?? null, $screen, $GLOBALS['pg_form_saved_once_post'] ?? array(), $url, $form, $GLOBALS['pg_form_saved_once_files'] ?? array());
}

/**
 * The answer of a form that ends on its own screen: $run()'s, or the first
 * one's when this very form succeeded before and its answer never reached the
 * browser. One that was refused runs again. Called after the form token's
 * check.
 *
 * @param string   $screen the form's own name
 * @param callable $run    does the work; returns an array with 'success'
 * @return array
 */
function pg_form_saved_once_answer($screen, $run)
{
    $post = $_POST;
    $save = pg_form_saved_once_find($_SESSION['software']['forms_saved_once'] ?? null, $screen, $post);

    if (($save !== null) && is_array($save['answer'] ?? null)) {
        return $save['answer'];
    }

    $answer = $run();
    $key = pg_form_saved_once_key($post);

    if (($key !== '') && !empty($answer['success'])) {
        $kept = pg_form_saved_once_keep($_SESSION['software']['forms_saved_once'] ?? null, $screen, $post, '', '');
        $kept[$screen . ':' . $key]['answer'] = $answer;
        $_SESSION['software']['forms_saved_once'] = $kept;
    }

    return $answer;
}

/**
 * The comment among $rows that says what is being sent, 0 when there is
 * none. Pure.
 *
 * An account is one sender whatever name its comment shows; a visitor is
 * known by the name typed. Other stars or another file make another comment;
 * a file missing now does not, as Back empties the file field.
 *
 * @param array $rows comments of one thread: id, message, name,
 *                    created_user_id, rating, parent_id, kind, file (the hash
 *                    of the attachment's contents, '' for none)
 * @param array $sent message, name, user_id, rating, parent_id, question
 *                    (from the questions form), file (as in $rows)
 * @return int
 */
function pg_comment_sent_already_id($rows, $sent)
{
    // The name as the comments table keeps it.
    $name = ($sent['name'] === '') ? 'Anonymous' : mb_substr($sent['name'], 0, 100);

    foreach ($rows as $row) {
        if (
            ((string) $row['message'] === $sent['message'])
            && ((int) $row['created_user_id'] === $sent['user_id'])
            && (($sent['user_id'] > 0) || ((string) $row['name'] === $name))
            && ((int) $row['rating'] === $sent['rating'])
            && ((int) ($row['parent_id'] ?? 0) === $sent['parent_id'])
            // Under a comment the parent settles the kind.
            && (($sent['parent_id'] > 0) || ((($row['kind'] ?? 'comment') === 'question') === $sent['question']))
            && (($sent['file'] === '') || ($sent['file'] === $row['file']))
        ) {
            return (int) $row['id'];
        }
    }

    return 0;
}

/**
 * The comment this session already sent to the thread with the same text,
 * 0 when there is none. One deleted or edited since is not found, so its
 * text can be sent again.
 *
 * @param mixed $page_id
 * @param mixed $item_type
 * @param mixed $item_id
 * @param array $sent as pg_comment_sent_already_id() takes it, with 'file'
 *                    the uploaded file ($_FILES entry) or null
 * @return int
 */
function pg_comment_sent_already($page_id, $item_type, $item_id, $sent)
{
    $ids = $_SESSION['software']['added_comments'] ?? array();
    $ids = is_array($ids) ? array_filter(array_map('intval', $ids)) : array();

    if (($sent['message'] === '') || !$ids) {
        return 0;
    }

    $rows = db_items(
        "SELECT comments.*, files.name AS file_name
        FROM comments
        LEFT JOIN files ON (comments.file_id = files.id) AND (comments.file_id > 0)
        WHERE
            (comments.id IN (" . implode(',', $ids) . "))
            AND (comments.page_id = '" . e((string) $page_id) . "')
            AND (comments.item_id = '" . e((string) $item_id) . "')
            AND (comments.item_type = '" . e((string) $item_type) . "')
        ORDER BY comments.id DESC");

    $files = pg_form_saved_once_files(($sent['file'] === null) ? array() : array($sent['file']));
    $sent['file'] = $files ? reset($files) : '';

    foreach ($rows as $i => $row) {
        $path = FILE_DIRECTORY_PATH . '/' . $row['file_name'];
        $rows[$i]['file'] = (($sent['file'] !== '') && ((string) $row['file_name'] !== '') && is_file($path)) ? (string) hash_file('sha256', $path) : '';
    }

    return pg_comment_sent_already_id($rows, $sent);
}
