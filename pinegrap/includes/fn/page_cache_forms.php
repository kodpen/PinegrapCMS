<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The forms of a page the page cache keeps. A form its renderer marks
 * (pg_form_values_mark()) loses the visitor's token in the copy, and the
 * page's script (assets/js/pg_form_values.js) asks form_values.php for it
 * when the form is touched. A browser without scripts sends the form without
 * a token: the page is then drawn afresh with what was typed, or the form's
 * script answers in its own way.
 *
 * The setting is the config_text row page_cache_forms: on unless it was
 * turned off, which writes 0. While it is off no form is marked and a page with a form is never kept.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The lifetime and the generation of the kept pages.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache.php');

// The most kinds of form one call may ask for.
define('PG_FORM_VALUES_MAX', 10);

/**
 * Whether the setting is on: a site that never chose has it on.
 *
 * @return bool
 */
function pg_page_cache_forms_chosen()
{
    return pg_config_text('page_cache_forms') !== '0';
}

/**
 * Whether the forms of a page may be kept without their values: the page
 * cache runs and the setting is on.
 *
 * @return bool
 */
function pg_page_cache_forms_on()
{
    return (pg_page_cache_ttl() > 0) && pg_page_cache_forms_chosen();
}

/**
 * Turns the setting. Every stored page is made old: a copy holds its forms
 * the way they were when it was drawn.
 *
 * @param bool $on
 * @return bool false when it could not be written
 */
function pg_page_cache_forms_save($on)
{
    return pg_config_text_save('page_cache_forms', $on ? '1' : '0') && pg_page_cache_bump();
}

/**
 * The kinds of form that may be marked, each with the scripts it may post to.
 * A form of the kind cart needs the token and nothing else. A site form is
 * named with its page's id (form:12) and needs its drawn time and its
 * drawing's key as well (pg_form_values_given()). A comment form (comment:12)
 * may ask the CAPTCHA question, as a site form does.
 *
 * @return array kind => file names in the software folder
 */
function pg_form_values_kinds()
{
    return array(
        'cart' => array('catalog_detail.php', 'stock_notify.php', 'update_currency.php', 'reserve_calendar_event.php'),
        'form' => array('custom_form.php'),
        'comment' => array('add_comment.php'),
    );
}

/**
 * The kind of a mark, without the page's id of a site form; '' for a mark
 * nobody may ask for. Pure.
 *
 * @param mixed $mark
 * @return string pg_form_values_kinds()
 */
function pg_form_values_kind($mark)
{
    if (!is_string($mark) || !preg_match('/^([a-z]+)(:[1-9]\d{0,9})?\z/', $mark, $part)
        || (in_array($part[1], array('form', 'comment'), true) !== isset($part[2])) || !array_key_exists($part[1], pg_form_values_kinds())) {
        return '';
    }

    return $part[1];
}

/**
 * What a form needs besides the token, by field name: a site form the time it
 * counts as drawn at, which is now, and the key of this drawing, as
 * pg_cf_issued_field() prints them.
 *
 * With $question the form has a place for the CAPTCHA question, and gets one
 * unless the question it holds can still be answered: every question given
 * pushes the oldest of twenty out of the session.
 *
 * @param string      $mark
 * @param int         $now
 * @param string|null $question the key of the question the form holds, '' for
 *                              none; null when it has no place for one
 * @return array
 */
function pg_form_values_given($mark, $now, $question = null)
{
    $kind = pg_form_values_kind($mark);

    if (!in_array($kind, array('form', 'comment'), true)) {
        return array();
    }

    $given = ($kind === 'comment') ? array() : array(
        'pg_form_issued' => pg_cf_issued_token($now, pg_cf_issued_key()),
        'pg_form_drawing' => bin2hex(random_bytes(16)),
    );

    if (($question !== null) && pg_captcha_question_asked()
        && !pg_form_captcha_held($_SESSION['software']['form_captcha'] ?? null, $question, $now)) {
        $given['captcha'] = pg_captcha_question_new(($kind === 'comment') ? 'add_comment/' . substr($mark, 8) : substr($mark, 5) . '/0');
    }

    return $given;
}

/**
 * Whether this request draws for a visitor whose pages may be kept with their
 * forms: the setting is on and nobody is signed in.
 *
 * @return bool
 */
function pg_form_values_for_visitor()
{
    return !(defined('USER_LOGGED_IN') && USER_LOGGED_IN) && pg_page_cache_forms_on();
}

/**
 * The mark a renderer prints into the tag of a form whose values may be
 * fetched, a space before it; '' while the setting is off and for a person
 * who is signed in, whose pages are never kept.
 *
 * @param string $kind pg_form_values_kinds(), a site form with its page's id
 * @return string
 */
function pg_form_values_mark($kind)
{
    return pg_form_values_for_visitor() ? ' data-pg-values="' . h($kind) . '"' : '';
}

/**
 * A drawn page without the token of its marked forms, for
 * pg_page_cache_apply(); the page as it is while the setting is off.
 *
 * @param string $html
 * @param string $token the session's
 * @return string
 */
function pg_page_cache_forms_taken($html, $token)
{
    if ((strpos($html, 'data-pg-values="') === false) || !pg_page_cache_forms_on()) {
        return $html;
    }

    $folder = PATH . SOFTWARE_DIRECTORY . '/';
    $file = 'assets/js/pg_form_values.js';
    $questions = pg_captcha_questions();
    $places = array();

    foreach (array_filter($questions) as $drawn) {
        $places[] = $drawn + (isset($drawn['html']) ? array('place' => pg_captcha_place_html($drawn)) : array());
    }

    $taken = pg_page_cache_forms_take($html, $token, $folder, '<script defer src="' . h($folder . $file) . '?v='
        . (int) @filemtime(PG_FUNCTIONS_DIR . '/' . $file) . '" data-url="' . h(pg_tr_script_url($folder . 'form_values.php')) . '"></script>', $places);

    if (pg_captcha_questions_gone($taken, $questions)) {
        pg_page_cache_personal_forget('captcha');
    }

    return $taken;
}

/**
 * Whether a page holds none of the questions that were issued for it. One that
 * was issued and not drawn by get_captcha_fields() may stand anywhere, so the
 * page counts as holding it. Pure.
 *
 * @param string $html
 * @param array  $questions pg_captcha_questions()
 * @return bool
 */
function pg_captcha_questions_gone($html, array $questions)
{
    foreach ($questions as $key => $drawn) {
        if (($drawn === null) || (strpos($html, (string) $key) !== false)
            || (isset($drawn['words']) && (strpos($html, $drawn['words']) !== false))) {
            return false;
        }
    }

    return true;
}

/**
 * Empties the token field of every marked form, adds the field pg_kept that
 * tells the form came from such a page, and puts the script before </body>.
 * A form is touched only when it posts to a script of its kind in the
 * software folder and holds its values as they are printed, the token field
 * exactly once; any other token stays, and the caller, who counts them, keeps
 * the page out. So does a page with more kinds of form than one call may ask
 * for. Pure.
 *
 * @param string $html
 * @param string $token  the session's; '' changes nothing
 * @param string $folder the software folder's address, a slash at both ends
 * @param string $script the tag of the page's script
 * @param array  $places CAPTCHA questions as drawn: html with its place, or
 *                       words, a layout's own
 * @return string
 */
function pg_page_cache_forms_take($html, $token, $folder, $script, array $places = array())
{
    $end = strripos($html, '</body>');

    if (($token === '') || ($end === false)) {
        return $html;
    }

    $field = '<input type="hidden" name="token" value="' . $token . '">';
    $marks = array();

    $taken = preg_replace_callback(
        '~(<form\b(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>)([^<]*+(?:<(?!/form\b)[^<]*+)*+)~i',
        function ($match) use ($field, $folder, $places, &$marks) {
            $mark = pg_form_values_marked($match[1], $folder);
            $inside = ($mark === '') ? null : pg_form_values_emptied($match[2], $mark, $places);

            if (($inside === null) || (substr_count($inside, $field) !== 1)) {
                return $match[0];
            }

            $marks[$mark] = true;

            // No autocomplete: a browser that goes back would fill in the
            // token the script had put there. The mark comes last: a browser
            // knows a form by its first fields, and Back may bring the page
            // drawn afresh, where it fills in what was typed.
            return $match[1] . str_replace($field, '<input type="hidden" name="token" value="" autocomplete="off">', $inside)
                . '<input type="hidden" name="pg_kept" value="1">';
        },
        substr($html, 0, $end));

    return (($taken === null) || !$marks || (count($marks) > PG_FORM_VALUES_MAX)) ? $html : $taken . $script . substr($html, $end);
}

/**
 * What a marked form holds, without the values pg_form_values_given() gives:
 * a site form's drawn time (none on a site without an encryption key) and its
 * drawing's key, with the script that keeps the key in the browser's history,
 * which the page's script does once it has one, and its CAPTCHA question. Pure.
 *
 * @param string $html
 * @param string $mark
 * @param array  $places pg_page_cache_forms_take()
 * @return string|null null when they are not there as pg_cf_issued_field()
 *                     prints them
 */
function pg_form_values_emptied($html, $mark, array $places = array())
{
    $kind = pg_form_values_kind($mark);

    if (!in_array($kind, array('form', 'comment'), true)) {
        return $html;
    }

    foreach (($kind === 'comment') ? array() : array(
        'pg_form_issued' => array(0, '~<input type="hidden" name="pg_form_issued" value="[^"]*">~'),
        'pg_form_drawing' => array(1, '~<input type="hidden" name="pg_form_drawing" value="[^"]*"><script>[^<]*</script>~'),
    ) as $name => $printed) {
        $there = substr_count($html, ' name="' . $name . '"');
        $html = preg_replace($printed[1], '<input type="hidden" name="' . $name . '" value="" autocomplete="off">', $html, -1, $emptied);

        if (($there < $printed[0]) || ($there > 1) || ($emptied !== $there)) {
            return null;
        }
    }

    foreach ($places as $drawn) {
        if (isset($drawn['html'])) {
            $html = str_replace($drawn['html'], $drawn['place'], $html);
        } elseif (strpos($html, $drawn['key']) !== false) {
            $html = pg_captcha_layout_emptied($html, $drawn['words']);

            if ($html === null) {
                return null;
            }
        }
    }

    return $html;
}

/**
 * A form of a custom layout with its CAPTCHA question's place in the
 * question's place. The layout writes the words, the box and the hidden
 * fields where it likes, so each is found by itself; the words may be the
 * box's own placeholder. Pure but for lang().
 *
 * @param string $html
 * @param string $words the question, escaped
 * @return string|null null when one of them does not stand there once, the
 *                     words as text or in the box
 */
function pg_captcha_layout_emptied($html, $words)
{
    $html = (string) preg_replace('~<input\b[^>]*\sname="(captcha_correct_answer|captcha_validation)"[^>]*>~i',
        '<input type="hidden" name="$1" value="" autocomplete="off">', $html, -1, $hidden);
    $in_box = false;
    $html = (string) preg_replace_callback('~<input\b([^>]*\sname="captcha_submitted_answer"[^>]*)>~i', function ($box) use ($words, &$in_box) {
        $in_box = (strpos($box[1], $words) !== false);

        return $in_box
            ? pg_captcha_place_box('<input data-pg-captcha' . str_replace($words, h(lang('The question appears when you start filling in the form.')), $box[1]) . '>')
                . '<noscript>' . h(lang('The question comes after you press the button.')) . '</noscript>' . pg_captcha_place_line()
            : pg_captcha_place_box('<input' . $box[1] . '>') . pg_captcha_place_line();
    }, $html, -1, $boxes);

    if (!$in_box) {
        $html = (string) preg_replace('~(>[^<>]*)' . preg_quote($words, '~') . '~',
            '$1<span data-pg-captcha>' . pg_captcha_place_words() . '</span>', $html, -1, $texts);
    }

    return (($hidden === 2) && ($boxes === 1) && ($in_box || ($texts === 1)) && (strpos($html, $words) === false)) ? $html : null;
}

/**
 * The mark of a form's tag, when it is one of a known kind and the form posts
 * to one of the kind's scripts; '' for any other. Pure.
 *
 * @param string $tag
 * @param string $folder the software folder's address, a slash at both ends
 * @return string
 */
function pg_form_values_marked($tag, $folder)
{
    if (!preg_match('~\sdata-pg-values="([a-z0-9:]+)"~', $tag, $mark)
        || !preg_match('~\saction="([^"]*)"~i', $tag, $action)
        || !preg_match('~\smethod="post"~i', $tag)) {
        return '';
    }

    $kinds = pg_form_values_kinds();
    $action = html_entity_decode($action[1], ENT_QUOTES, 'UTF-8');

    foreach ($kinds[pg_form_values_kind($mark[1])] ?? array() as $script) {
        if ($action === $folder . $script) {
            return $mark[1];
        }
    }

    return '';
}

/**
 * The kinds of form a call for values asks for, comma separated, a site form
 * with its page's id. Pure.
 *
 * @param mixed $raw
 * @return string[]|null each kind once; null when it asks for none, for one
 *                       that is not known or for more than PG_FORM_VALUES_MAX
 */
function pg_form_values_asked($raw)
{
    $kinds = is_string($raw) ? explode(',', $raw, PG_FORM_VALUES_MAX + 1) : array();

    if (!$kinds || (count($kinds) > PG_FORM_VALUES_MAX) || in_array('', array_map('pg_form_values_kind', $kinds), true)) {
        return null;
    }

    return array_values(array_unique($kinds));
}

/**
 * Whether a post is the form of a kept page that was sent before it had its
 * values, by a browser without scripts or one whose call failed: the token
 * is there and empty, the copy's own mark beside it, and the post comes from
 * a page of this host. Any other post without a token is refused by
 * validate_token_field() as ever. Pure.
 *
 * @param array $post   $_POST
 * @param array $get    $_GET
 * @param array $server $_SERVER
 * @return bool
 */
function pg_form_values_kept_post(array $post, array $get, array $server)
{
    return (($server['REQUEST_METHOD'] ?? '') === 'POST')
        && (($post['token'] ?? null) === '')
        && (($post['pg_kept'] ?? null) === '1')
        && !isset($get['token'])
        && pg_request_same_origin($server);
}

/**
 * Called by a form's script before validate_token_field(): for the post of a
 * kept page without its values (pg_form_values_kept_post()), keeps what was
 * typed for the next drawing of the form (no password, no card), with a line
 * that asks to press the button again, and gives the address to send the
 * browser to. Nothing else is done with the post. '' for every other post.
 *
 * The session now holds a form, so no copy answers that address. A browser
 * that sent no cookie at all may refuse them: it is given an address no copy
 * is kept for, where the drawn form says so when it is sent.
 *
 * @param string $form    liveform name
 * @param string $back    the form's page, a path
 * @param string $message the line, translated; '' for the usual one
 * @param int    $index   the liveform's index, for a form kept by its record
 * @return string an address for Location, or ''
 */
function pg_form_values_again($form, $back, $message = '', $index = 0)
{
    if (!pg_form_values_kept_post($_POST, $_GET, $_SERVER)) {
        return '';
    }

    unset($_POST['pg_kept'], $_REQUEST['pg_kept']);

    pg_upgrade_keep_post($form, $index);

    $liveform = new liveform($form, $index);
    $liveform->add_notice(($message !== '') ? $message : lang('One more step: press the button again.'));

    $back = pg_safe_redirect_path($back);

    if (pg_request_sent_no_cookies($_COOKIE)) {
        list($address, $hash) = array_pad(explode('#', $back, 2), 2, null);
        $back = $address . ((strpos($address, '?') === false) ? '?' : '&') . 'pg_again=1' . (($hash === null) ? '' : '#' . $hash);
    }

    return URL_SCHEME . HOSTNAME . $back;
}

/**
 * pg_form_values_again() for a site form (custom_form.php): back to the page
 * it was drawn on. A chosen file cannot be kept, and the line says so.
 *
 * @param array $post  $_POST
 * @param array $files $_FILES
 * @return string an address for Location, or ''
 */
function pg_form_values_again_site(array $post, array $files)
{
    $page_id = $post['page_id'] ?? '';

    if (!is_string($page_id) || !preg_match('/^[1-9]\d{0,9}\z/', $page_id)) {
        return '';
    }

    return pg_form_values_again($page_id, $post['send_to'] ?? '', pg_form_values_again_line($post, $files));
}

/**
 * The line of pg_form_values_again() for a form that may hold a file and a
 * CAPTCHA question. Pure but for lang().
 *
 * @param array $post  $_POST
 * @param array $files $_FILES
 * @return string '' for the usual line
 */
function pg_form_values_again_line(array $post, array $files)
{
    $chosen = array_filter(array_column($files, 'name'), function ($name) {
        return is_string($name) && ($name !== '');
    });

    // The page drawn afresh asks the question the copy had only a place for.
    if (($post['captcha_validation'] ?? null) === '') {
        return $chosen ? lang('One more step: choose your file again, answer the question and press the button again.')
            : lang('One more step: answer the question and press the button again.');
    }

    return $chosen ? lang('One more step: choose your file again, then press the button again.') : '';
}

/**
 * pg_form_values_again() for a comment or a product question
 * (add_comment.php). The line goes among the form's errors: the classic
 * comment form shows nothing else.
 *
 * @param array $post  $_POST
 * @param array $files $_FILES
 * @return string an address for Location, or ''
 */
function pg_form_values_again_comment(array $post, array $files)
{
    $page_id = $post['page_id'] ?? '';
    $send_to = $post['send_to'] ?? '';

    if (!is_string($page_id) || !preg_match('/^[1-9]\d{0,9}\z/', $page_id) || !is_string($send_to)) {
        return '';
    }

    $names = pg_product_question_form_names($post['kind'] ?? '');
    $again = pg_form_values_again($names['state'], pg_safe_redirect_path($send_to) . '#' . $names['anchor'],
        pg_form_values_again_line($post, $files), (int) $page_id);

    if ($again !== '') {
        $liveform = new liveform($names['state'], (int) $page_id);
        $said = $liveform->get_notices();
        $liveform->clear_notices();
        $liveform->add_error((string) end($said));
    }

    return $again;
}

/**
 * What a form said for a page that prints no messages of its own (the classic
 * catalog after the currency form), once.
 *
 * @param string $form liveform name
 * @return string '' when there is nothing
 */
function pg_form_values_said($form)
{
    $liveform = new liveform($form);

    if (!$liveform->get_notices()) {
        return '';
    }

    $html = $liveform->output_notices();
    $liveform->clear_notices();

    return $html;
}
