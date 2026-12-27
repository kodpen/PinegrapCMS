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
 * The setting is the config_text row page_cache_forms, 1 for on. While it is
 * off no form is marked and a page with a form is never kept.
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
 * Whether the forms of a page may be kept without their values: the page
 * cache runs and the setting is on.
 *
 * @return bool
 */
function pg_page_cache_forms_on()
{
    return (pg_page_cache_ttl() > 0) && (pg_config_text('page_cache_forms') === '1');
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
    return pg_config_text_save('page_cache_forms', $on ? '1' : '') && pg_page_cache_bump();
}

/**
 * The kinds of form that may be marked, each with the scripts it may post to.
 * A form of the kind cart needs the token and nothing else.
 *
 * @return array kind => file names in the software folder
 */
function pg_form_values_kinds()
{
    return array('cart' => array('catalog_detail.php', 'stock_notify.php', 'update_currency.php'));
}

/**
 * The mark a renderer prints into the tag of a form whose values may be
 * fetched, a space before it; '' while the setting is off.
 *
 * @param string $kind pg_form_values_kinds()
 * @return string
 */
function pg_form_values_mark($kind)
{
    return pg_page_cache_forms_on() ? ' data-pg-values="' . h($kind) . '"' : '';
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

    return pg_page_cache_forms_take($html, $token, $folder, '<script defer src="' . h($folder . $file) . '?v='
        . (int) @filemtime(PG_FUNCTIONS_DIR . '/' . $file) . '" data-url="' . h($folder . 'form_values.php') . '"></script>');
}

/**
 * Empties the token field of every marked form, adds the field pg_kept that
 * tells the form came from such a page, and puts the script before </body>.
 * A form is touched only when it posts to a script of its kind in the
 * software folder and holds exactly one token field; any other token stays,
 * and the caller, who counts them, keeps the page out. Pure.
 *
 * @param string $html
 * @param string $token  the session's; '' changes nothing
 * @param string $folder the software folder's address, a slash at both ends
 * @param string $script the tag of the page's script
 * @return string
 */
function pg_page_cache_forms_take($html, $token, $folder, $script)
{
    $end = strripos($html, '</body>');

    if (($token === '') || ($end === false)) {
        return $html;
    }

    $field = '<input type="hidden" name="token" value="' . $token . '">';
    $forms = 0;

    $taken = preg_replace_callback(
        '~(<form\b(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>)([^<]*+(?:<(?!/form\b)[^<]*+)*+)~i',
        function ($match) use ($field, $folder, &$forms) {
            if ((substr_count($match[2], $field) !== 1) || !pg_form_values_marked($match[1], $folder)) {
                return $match[0];
            }

            $forms++;

            // No autocomplete: a browser that goes back would fill in the
            // token the script had put there.
            return $match[1] . str_replace($field, '<input type="hidden" name="token" value="" autocomplete="off">'
                . '<input type="hidden" name="pg_kept" value="1">', $match[2]);
        },
        substr($html, 0, $end));

    return (($taken === null) || ($forms === 0)) ? $html : $taken . $script . substr($html, $end);
}

/**
 * Whether a form's tag carries the mark of a known kind and posts to one of
 * the kind's scripts. Pure.
 *
 * @param string $tag
 * @param string $folder the software folder's address, a slash at both ends
 * @return bool
 */
function pg_form_values_marked($tag, $folder)
{
    if (!preg_match('~\sdata-pg-values="([a-z]+)"~', $tag, $kind)
        || !preg_match('~\saction="([^"]*)"~i', $tag, $action)
        || !preg_match('~\smethod="post"~i', $tag)) {
        return false;
    }

    $kinds = pg_form_values_kinds();
    $action = html_entity_decode($action[1], ENT_QUOTES, 'UTF-8');

    foreach ($kinds[$kind[1]] ?? array() as $script) {
        if ($action === $folder . $script) {
            return true;
        }
    }

    return false;
}

/**
 * The kinds of form a call for values asks for, comma separated. Pure.
 *
 * @param mixed $raw
 * @return string[]|null each kind once; null when it asks for none, for one
 *                       that is not known or for more than PG_FORM_VALUES_MAX
 */
function pg_form_values_asked($raw)
{
    $kinds = is_string($raw) ? explode(',', $raw, PG_FORM_VALUES_MAX + 1) : array();

    if (!$kinds || (count($kinds) > PG_FORM_VALUES_MAX) || array_diff($kinds, array_keys(pg_form_values_kinds()))) {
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
 * @return string an address for Location, or ''
 */
function pg_form_values_again($form, $back, $message = '')
{
    if (!pg_form_values_kept_post($_POST, $_GET, $_SERVER)) {
        return '';
    }

    unset($_POST['pg_kept'], $_REQUEST['pg_kept']);

    pg_upgrade_keep_post($form);

    $liveform = new liveform($form);
    $liveform->add_notice(($message !== '') ? $message : lang('One more step: press the button again.'));

    $back = pg_safe_redirect_path($back);

    if (pg_request_sent_no_cookies($_COOKIE)) {
        list($address, $hash) = array_pad(explode('#', $back, 2), 2, null);
        $back = $address . ((strpos($address, '?') === false) ? '?' : '&') . 'pg_again=1' . (($hash === null) ? '' : '#' . $hash);
    }

    return URL_SCHEME . HOSTNAME . $back;
}
