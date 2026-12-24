<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - Google Cloud Translation (Basic, v2).
 *
 * The site owner's own API key, stored encrypted in the config row. Texts go
 * as HTML so the inline markup of a heading survives; the data tokens the
 * renderer fills in are wrapped in a notranslate span and unwrapped on the
 * way back. A request carries at most a hundred texts and about twenty-five
 * thousand characters, under the limits the service documents.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

define('PG_TR_GOOGLE_ENDPOINT', 'https://translation.googleapis.com/language/translate/v2');
define('PG_TR_GOOGLE_BATCH_ITEMS', 100);
define('PG_TR_GOOGLE_BATCH_CHARS', 25000);

/**
 * The language code Google expects for one of ours. Google's "pt" is
 * Brazilian Portuguese and "pt-PT" the European one, while our "pt" is
 * Portugal's (pt_PT): as a target each asks for its own variant (Google lists Brazil's as "pt"); as a source
 * both are "pt", so a Brazilian source into Portuguese is not read as one
 * language into itself.
 *
 * @param string $code our language code
 * @param string $role target | source
 */
function pg_tr_google_code($code, $role = 'target')
{
    $code = (string) $code;

    if (($code === 'pt') || ($code === 'pt-BR')) {
        if ($role === 'source') {
            return 'pt';
        }

        return ($code === 'pt') ? 'pt-PT' : 'pt';
    }

    return $code;
}

/**
 * Wraps the fixed tokens of a text, and the glossary terms that stay as
 * written, so Google leaves them alone.
 *
 * @param string $text
 * @param array  $keep_terms as pg_tr_keep_terms() lists them
 */
function pg_tr_google_protect($text, $keep_terms = array())
{
    // A tag is matched first and given back as it is: a token or a term in
    // an attribute (an address, a title) is not translated by Google anyway,
    // and a span put there would end the attribute at its first quote.
    $patterns = array_merge(array('<[a-zA-Z\\/!][^>]*>'), pg_tr_token_patterns($text), pg_tr_keep_patterns($keep_terms));

    $protected = preg_replace_callback('/' . implode('|', $patterns) . '/u', function ($m) {
        if ($m[0][0] === '<') {
            return $m[0];
        }

        return '<span class="notranslate">' . $m[0] . '</span>';
    }, (string) $text);

    // The text goes as HTML, where a line break is a space: the lines of a
    // plain text (an e-mail's body) are carried as tags.
    return str_replace("\n", '<br class="pg-line">', (string) $protected);
}

/**
 * Takes the protection off an answer, resolves what the service escaped
 * inside the token, and gives a plain text its lines back.
 */
function pg_tr_google_unprotect($text)
{
    $text = preg_replace('~[ \t]*<br class="pg-line"\s*/?>[ \t]*~i', "\n", (string) $text);

    return preg_replace_callback('~<span class="notranslate">(.*?)</span>~is', function ($m) {
        return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }, (string) $text);
}

/**
 * Translates a set of texts. Texts are sent in batches; a batch that fails
 * leaves its texts out of the answer and sets $error.
 *
 * @param array  $texts  id => text (HTML for inline texts, plain otherwise)
 * @param string $source language code
 * @param string $target language code
 * @param string $error  out: the last error, '' when every batch went through
 * @param array  $keep_terms glossary terms to leave as written
 * @param bool   $lasting out: true when a batch failed with an error that
 *                        trying again cannot mend (pg_tr_google_error_lasting())
 * @return array id => translated text
 */
function pg_tr_google_translate($texts, $source, $target, &$error, $keep_terms = array(), &$lasting = false)
{
    $error = '';
    $lasting = false;
    $key = pg_tr_google_key();
    $out = array();

    if ($key === '') {
        $error = lang('No Google Cloud API key is stored. Enter one on Google Cloud Translation\'s page of Connections.');
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');

    $batch = array();
    $chars = 0;

    $flush = function () use (&$batch, &$chars, &$out, &$error, &$lasting, $key, $source, $target, $keep_terms) {
        if (!$batch) {
            return;
        }

        $result = pg_tr_google_request($batch, $source, $target, $key, $keep_terms);

        if ($result['ok']) {
            foreach ($result['translations'] as $id => $text) {
                $out[$id] = $text;
            }
        } else {
            $error = $result['error'];

            if (!empty($result['lasting'])) {
                $lasting = true;
            }
        }

        $batch = array();
        $chars = 0;
    };

    foreach ($texts as $id => $text) {
        $text = (string) $text;
        $length = mb_strlen($text);

        if ($batch && (($chars + $length > PG_TR_GOOGLE_BATCH_CHARS) || (count($batch) >= PG_TR_GOOGLE_BATCH_ITEMS))) {
            $flush();

            // No answer, or a limit reached, before anything came back: the
            // next batches would wait out the same. The texts are left as
            // they are, for the next run.
            if (($error !== '') && !$lasting && !$out) {
                return $out;
            }
        }

        $batch[$id] = $text;
        $chars += $length;
    }

    $flush();

    return $out;
}

/**
 * One request to the service.
 *
 * @return array('ok' => bool, 'translations' => array id => text, 'error' => string, 'lasting' => bool)
 */
function pg_tr_google_request($batch, $source, $target, $key, $keep_terms = array())
{
    $ids = array_keys($batch);
    $fields = array();

    foreach ($batch as $text) {
        $fields[] = 'q=' . rawurlencode(pg_tr_google_protect($text, $keep_terms));
    }

    $fields[] = 'source=' . rawurlencode(pg_tr_google_code($source, 'source'));
    $fields[] = 'target=' . rawurlencode(pg_tr_google_code($target));
    $fields[] = 'format=html';

    $response = api_http_request('POST', PG_TR_GOOGLE_ENDPOINT . '?key=' . rawurlencode($key), array(
        'body'     => implode('&', $fields),
        'headers'  => array('Content-Type: application/x-www-form-urlencoded; charset=utf-8'),
        'timeout'  => 40,
        'max_body' => 8 * 1024 * 1024,
        'agent'    => 'translate',
    ));

    if (!$response['ok']) {
        $message = $response['error'];
        $body = json_decode((string) $response['body'], true);

        if (is_array($body) && isset($body['error']['message'])) {
            $message = 'Google: ' . $body['error']['message'];
        } elseif ($response['status'] > 0) {
            $message = 'Google: HTTP ' . $response['status'] . ($message !== '' ? ' - ' . $message : '');
        }

        return array('ok' => false, 'translations' => array(), 'error' => $message, 'lasting' => pg_tr_google_error_lasting($response['status'], $body));
    }

    $body = json_decode((string) $response['body'], true);

    if (!is_array($body) || !isset($body['data']['translations']) || !is_array($body['data']['translations'])) {
        return array('ok' => false, 'translations' => array(), 'error' => 'Google: the answer could not be read.', 'lasting' => false);
    }

    $translations = array();

    foreach ($body['data']['translations'] as $i => $item) {
        if (!isset($ids[$i]) || !isset($item['translatedText'])) {
            continue;
        }

        $translations[$ids[$i]] = pg_tr_google_unprotect((string) $item['translatedText']);
    }

    return array('ok' => true, 'translations' => $translations, 'error' => '', 'lasting' => false);
}

/**
 * Whether a refused request would be refused again: HTTP 400 (a bad key,
 * which Google sends as 400 API_KEY_INVALID, a refused language pair, a text
 * too long), 401 and 403. A rate or quota limit is passing even as a 403, and
 * so are 429, 5xx and a request that got no answer.
 *
 * @param int        $status HTTP status, 0 when nothing came back
 * @param array|null $body   Google's decoded error answer
 * @return bool
 */
function pg_tr_google_error_lasting($status, $body)
{
    if (!in_array((int) $status, array(400, 401, 403), true)) {
        return false;
    }

    // Google's documented limit reasons (global domain errors, the
    // google.rpc status and ErrorInfo reasons): waiting mends them.
    $passing = array(
        'concurrentlimitexceeded', 'dailylimitexceeded', 'dailylimitexceededunreg',
        'limitexceeded', 'quotaexceeded', 'ratelimitexceeded', 'ratelimitexceededunreg',
        'servinglimitexceeded', 'userratelimitexceeded', 'userratelimitexceededunreg',
        'variabletermexpireddailyexceeded', 'variabletermlimitexceeded',
        'resource_exhausted', 'rate_limit_exceeded', 'resource_quota_exceeded',
    );

    $error = (is_array($body) && isset($body['error']) && is_array($body['error'])) ? $body['error'] : array();
    $reasons = array();

    if (isset($error['status']) && is_string($error['status'])) {
        $reasons[] = $error['status'];
    }

    foreach (array('errors', 'details') as $list) {
        if (empty($error[$list]) || !is_array($error[$list])) {
            continue;
        }

        foreach ($error[$list] as $item) {
            if (is_array($item) && isset($item['reason']) && is_string($item['reason'])) {
                $reasons[] = $item['reason'];
            }
        }
    }

    foreach ($reasons as $reason) {
        if (in_array(strtolower($reason), $passing, true)) {
            return false;
        }
    }

    return true;
}
