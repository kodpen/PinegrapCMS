<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a task's number as a person or an assistant writes it in a
 * search: "G-17", "#17", "17", or a list of them. Loaded where a search reads
 * one.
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
 * The letters a task's number is written with, of every panel language, for a
 * pattern.
 *
 * @return string "T|G|A"
 */
function ws_task_number_letters()
{
    return implode('|', array_map('preg_quote', array_unique(array('T', 'G', 'A', lang('T')))));
}

/**
 * The task a search asks for by its number, as the screens write it: "T-41",
 * in the language of the screen or in English, since a number copied into an
 * e-mail keeps the letter it was written with. Pure but for the language.
 *
 * @param string $query
 * @return int 0 when the words are no task number
 */
function ws_task_number_asked($query)
{
    return preg_match('/^(?:' . ws_task_number_letters() . ')-([1-9][0-9]{0,8})$/iu', trim((string) $query), $match) ? (int) $match[1] : 0;
}

/**
 * The tasks a search asks for by number, one or a list: "G-17", "#17", "17",
 * "G-10, G-13 and G-17". Words between the numbers make it no list, and bare
 * numbers are one only with a comma and a blank between them: "17,5" and
 * "2026 12" stand in titles. Pure but for the language.
 *
 * @param string $query
 * @return string[] task id => the number as it was written; empty when the
 *                  words are no such list
 */
function ws_task_numbers_asked($query)
{
    $list = preg_replace('/\s+(?:and|ve|' . preg_quote(lang('and'), '/') . ')\s+/iu', ', ', trim((string) $query));
    $items = preg_split('/[,;\s]+/u', (string) $list, -1, PREG_SPLIT_NO_EMPTY);
    $signed = (count($items) === 1) || preg_match('/[,;]\s/', (string) $list);
    $asked = array();

    foreach ($items as $item) {
        if (!preg_match('/^(#|(?:' . ws_task_number_letters() . ')-)?([1-9][0-9]{0,8})$/iu', $item, $match)) {
            return array();
        }

        $signed = $signed || ($match[1] !== '');
        $asked += array((int) $match[2] => $item);
    }

    return $signed ? $asked : array();
}
