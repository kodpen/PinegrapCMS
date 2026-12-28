<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the mention of the person who asked, put once before an
 * assistant's or an application's text. A model now and then opens its text
 * with that person's tag or name itself, which would stand beside the
 * site's. Loaded where it is called.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * A text without the mentions of one person it begins with: their tag, or @
 * and their user name or name in any letter case, each followed by a space,
 * a comma or a colon, by the next of them or by the end. A mention with a
 * suffix is a part of the sentence and stays, as another person's does.
 * Pure.
 *
 * @param string $text
 * @param int    $user_id
 * @param array  $person username, name (ws_people())
 * @return string
 */
function ws_answer_mention_strip($text, $user_id, $person)
{
    $names = array_filter(array_map('trim', array((string) ($person['name'] ?? ''), (string) ($person['username'] ?? ''))), 'strlen');
    $mentions = array('<@user:' . (int) $user_id . '>');

    foreach ($names as $name) {
        // PCRE folds i with I alone, never with the Turkish ı and İ.
        $mentions[] = '@' . preg_replace('/[iıIİ]/u', '[iıIİ]', preg_quote($name, '/'));
    }

    $one = '(?:' . implode('|', $mentions) . ')';
    $rest = preg_replace('/^\s*(?:' . $one . '(?:[\s,:]+|$|(?=' . $one . ')))+/iu', '', (string) $text);

    return is_string($rest) ? $rest : (string) $text;
}

/**
 * A text that mentions the person once in front. One that names them by
 * their tag further in, and not at its start, mentions them already. Pure.
 *
 * @param string $text
 * @param int    $user_id
 * @param array  $person username, name (ws_people())
 * @return string
 */
function ws_answer_mention_put($text, $user_id, $person)
{
    $text = (string) $text;
    $mention = '<@user:' . (int) $user_id . '>';
    $rest = ws_answer_mention_strip($text, $user_id, $person);

    if ((($rest === $text) && (strpos($text, $mention) !== false)) || (strpos($rest, $mention) === 0)) {
        return $rest;
    }

    return $mention . ' ' . $rest;
}

/**
 * ws_answer_mention_put() for a person of the site. Their names are read
 * only when the text opens with a mention written as words.
 *
 * @param string $text
 * @param int    $user_id
 * @return string
 */
function ws_answer_mentioned($text, $user_id)
{
    $user_id = (int) $user_id;
    $named = (strpos(ltrim(ws_answer_mention_strip($text, $user_id, array())), '@') === 0);
    $person = $named ? (ws_people(array($user_id))[$user_id] ?? array()) : array();

    return ws_answer_mention_put($text, $user_id, $person);
}
