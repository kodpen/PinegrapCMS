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
 * The earlier save of this very form, or null. Pure.
 *
 * @param mixed  $kept    what pg_form_saved_once_keep() returned
 * @param string $screen
 * @param array  $post
 * @return array|null url, form
 */
function pg_form_saved_once_find($kept, $screen, $post)
{
    $key = pg_form_saved_once_key($post);
    $save = (($key !== '') && is_array($kept)) ? ($kept[$screen . ':' . $key] ?? null) : null;

    return (is_array($save) && ($save['contents'] === pg_form_saved_once_contents($post))) ? $save : null;
}

/**
 * The remembered saves with this one added. Pure.
 *
 * @param mixed  $kept
 * @param string $screen
 * @param array  $post
 * @param string $url   the address the save ends on
 * @param string $form  the liveform that screen shows notices of
 * @return array
 */
function pg_form_saved_once_keep($kept, $screen, $post, $url, $form)
{
    $kept = is_array($kept) ? $kept : array();
    $key = pg_form_saved_once_key($post);

    if ($key === '') {
        return $kept;
    }

    unset($kept[$screen . ':' . $key]);
    $kept[$screen . ':' . $key] = array('contents' => pg_form_saved_once_contents($post), 'url' => $url, 'form' => $form);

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
    // tidy $_POST before it saves.
    $GLOBALS['pg_form_saved_once_post'] = $_POST;

    $save = pg_form_saved_once_find($_SESSION['software']['forms_saved_once'] ?? null, $screen, $_POST);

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
        $_SESSION['software']['forms_saved_once'] ?? null, $screen, $GLOBALS['pg_form_saved_once_post'] ?? array(), $url, $form);
}
