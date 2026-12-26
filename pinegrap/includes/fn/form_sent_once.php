<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A site form sent, gone back to and sent again. Back shows the filled form
 * as it was sent, and a second press of its button made a second submission,
 * a second contact and the e-mails once more. The session keeps which drawing
 * of a form was sent with which answers: the same drawing with the same
 * answers leads to the confirmation the first one led to, with a sentence
 * that the form was received already. Changed answers and a form opened anew
 * are a new submission. A form with a fee has its own check
 * (pg_form_payment_resent()).
 *
 * Loaded by custom_form.php and courses.php (require_once), not by
 * functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Sent forms remembered in the session, the oldest dropped first.
define('PG_FORM_SENT_ONCE_KEPT', 20);

/**
 * One value for a drawing of a form (page_id and pg_form_drawing, see
 * pg_cf_drawing_field()) and the answers posted with it: a digest, so the
 * session holds no answer. What a page loaded again on Back draws anew (the
 * form token, the drawn time, the CAPTCHA's fields) is no answer, nor is the
 * mark of a page that came from the page cache: Back draws that page. '' when the
 * post names no drawing.
 *
 * @param array $post  $_POST as it arrived
 * @param array $files $_FILES as it arrived
 * @return string
 */
function pg_form_sent_once_key($post, $files)
{
    $drawing = $post['pg_form_drawing'] ?? '';

    if (!is_string($drawing) || !preg_match('/^[0-9a-f]{32}\z/', $drawing)) {
        return '';
    }

    unset($post['token'], $post['pg_form_issued'], $post['pg_kept'],
        $post['captcha_submitted_answer'], $post['captcha_validation'], $post['captcha_correct_answer'],
        $post['cf-turnstile-response'], $post['h-captcha-response'], $post['g-recaptcha-response']);
    ksort($post);

    // The temporary name differs with every request; the contents do not.
    foreach ($files as $name => $file) {
        $path = $file['tmp_name'] ?? '';
        unset($files[$name]['tmp_name']);
        $files[$name]['digest'] = (is_string($path) && ($path !== '') && is_file($path)) ? hash_file('sha256', $path) : '';
    }

    ksort($files);

    return hash('sha256', serialize(array($post, $files)));
}

/**
 * What the same form sent earlier in this session led to, or null. Pure.
 *
 * @param mixed  $kept what pg_form_sent_once_keep() returned
 * @param string $key  pg_form_sent_once_key()
 * @return array|null url, notice, saved
 */
function pg_form_sent_once_find($kept, $key)
{
    return (($key !== '') && is_array($kept) && is_array($kept[$key] ?? null)) ? $kept[$key] : null;
}

/**
 * The remembered forms with this one added. Pure.
 *
 * @param mixed  $kept
 * @param string $key    pg_form_sent_once_key()
 * @param string $url    where the visitor is sent
 * @param string $notice a notice the form's page shows there (a failed quiz)
 * @param bool   $saved  saved for later, not submitted
 * @return array
 */
function pg_form_sent_once_keep($kept, $key, $url, $notice = '', $saved = false)
{
    $kept = is_array($kept) ? $kept : array();

    if ($key === '') {
        return $kept;
    }

    unset($kept[$key]);
    $kept[$key] = array('url' => (string) $url, 'notice' => (string) $notice, 'saved' => (bool) $saved);

    return array_slice($kept, -PG_FORM_SENT_ONCE_KEPT, null, true);
}

/**
 * Ends the request on the confirmation of the first submission when this
 * form was received already; otherwise returns and the form is handled.
 * Called before anything changes $_POST or $_FILES, and before the checks
 * whose answer the first submission changed (a spent CAPTCHA question, a
 * title in use, a membership granted).
 *
 * @param int $page_id
 */
function pg_form_sent_once_open($page_id)
{
    $GLOBALS['pg_form_sent_once_key'] = pg_form_sent_once_key($_POST, $_FILES);
    $sent = pg_form_sent_once_find($_SESSION['software']['forms_sent_once'] ?? null, $GLOBALS['pg_form_sent_once_key']);

    if ($sent === null) {
        return;
    }

    if ($sent['notice'] !== '') {
        include_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
        (new liveform($page_id))->add_notice($sent['notice']);
    }

    $_SESSION['software']['form_sent_again'] = array('at' => time(), 'saved' => $sent['saved']);

    go($sent['url']);
}

/**
 * Remembers a form just received, before the redirect.
 *
 * @param string $url    where the visitor is sent, an address of this site
 * @param string $notice a notice the form's page shows there
 * @param bool   $saved  saved for later, not submitted
 */
function pg_form_sent_once_remember($url, $notice = '', $saved = false)
{
    $_SESSION['software']['forms_sent_once'] = pg_form_sent_once_keep(
        $_SESSION['software']['forms_sent_once'] ?? null, $GLOBALS['pg_form_sent_once_key'] ?? '', $url, $notice, $saved);
}

/**
 * Puts the sentence above the form's confirmation message, or at the top of
 * a page that shows none (a next page may be any page). Pure.
 *
 * @param string $content the page
 * @param string $html
 * @return string
 */
function pg_form_sent_again_insert($content, $html)
{
    if (preg_match('/<div class="(?:save_)?confirmation_message\b/', $content, $match, PREG_OFFSET_CAPTURE)) {
        return substr($content, 0, $match[0][1]) . $html . substr($content, $match[0][1]);
    }

    return pg_course_notice_insert($content, $html);
}

/**
 * The page a form sent again leads to, with the sentence that it was
 * received already. Said once; one never drawn is dropped after a minute.
 *
 * @param string $content the page
 * @return string
 */
function pg_form_sent_again_notice_inject($content)
{
    $again = $_SESSION['software']['form_sent_again'] ?? null;

    if (!is_array($again)) {
        return $content;
    }

    unset($_SESSION['software']['form_sent_again']);

    if (time() - (int) $again['at'] > 60) {
        return $content;
    }

    pg_page_cache_personal('form_sent_again');

    // The strip of a lesson's notice: it reads on a theme without Bootstrap
    // and in the dark mode.
    return pg_form_sent_again_insert($content, pg_course_notice_html($again['saved']
        ? lang('This form was saved already, so nothing was saved again. To add another one, open an empty form.')
        : lang('This form was received already, so nothing was sent again.')));
}
