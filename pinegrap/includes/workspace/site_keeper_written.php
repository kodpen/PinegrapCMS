<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the Site keeper may write down for a later run, in its
 * notebook (site_keeper_notebook.php) or with a wake it sets: no secret, no
 * way to reach a person, no customer's name, nothing of the duty's own text.
 * It reads no notebook and needs none.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_reading.php');

/**
 * A text on one line, its blanks folded, cut at $max characters. One the
 * pattern gave up on is given back with its blanks as they stand. Pure.
 *
 * @param mixed $text
 * @param int   $max
 * @param bool  $read ws_keeper_reading()
 * @return string
 */
function ws_keeper_one_line($text, $max, &$read = null)
{
    $text = is_scalar($text) ? mb_convert_encoding((string) $text, 'UTF-8', 'UTF-8') : '';
    $done = true;
    $line = ws_keeper_reading('replace', '/[\s\p{Cc}\x{2028}\x{2029}]+/u', $text, $done, ' ');
    $read = (($read === null) || $read) && $done;

    return trim(mb_substr(trim($done ? $line : $text), 0, (int) $max));
}

/**
 * Why a line may not be kept, '' when it may: what the memory others read
 * refuses, a customer's name, the duty's own text, or that one of them was
 * not read to its end. Pure but for lang().
 *
 * @param array    $line  about, text
 * @param string   $duty  the duty's text
 * @param string[] $names of the customers whose records the run opened
 * @param bool     $read  whether the line itself was (ws_keeper_one_line())
 * @return string
 */
function ws_keeper_line_refusal($line, $duty, $names, $read = true)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/memory_secrets.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_memory_write.php');
    $secret = ws_memory_secret_fault(array('title' => $line['about'], 'text' => $line['text']), false);

    if ($secret) {
        return $secret['error'];
    }

    $fold = function ($text) use (&$read) {
        $read = $read && mb_check_encoding((string) $text, 'UTF-8');

        return ws_memory_record_fold(ws_keeper_one_line($text, 100000, $read));
    };
    $text = $fold($line['about'] . ' ' . $line['text']);

    foreach ((array) $names as $name) {
        $name = $fold($name);

        if ((strpos($name, ' ') !== false) && ws_keeper_reading('match', '/(?<![\p{L}\p{N}])' . preg_quote($name, '/') . '(?![\p{N}])/u', $text, $read)) {
            return lang('This names a customer. Name the record by its number instead.');
        }
    }

    $own = $fold($line['text']);

    if ((mb_strlen($own) >= 40) && (strpos($fold($duty), $own) !== false)) {
        return lang('This is the duty\'s own text. Every run is given it from the permission.');
    }

    return $read ? '' : lang('This could not be read to its end, so it is not kept. Shorten it and try again.');
}

/**
 * The customers' names on the records a run opened.
 *
 * @param string[] $opened kind:id
 * @return string[]
 */
function ws_keeper_opened_names($opened)
{
    $ids = array('order' => array(), 'contact' => array());

    foreach ((array) $opened as $key) {
        $part = explode(':', (string) $key);

        if (isset($ids[$part[0]])) {
            $ids[$part[0]][] = (int) ($part[1] ?? 0);
        }
    }

    $rows = array_merge(
        $ids['order'] ? (array) db_items("SELECT billing_first_name AS first, billing_last_name AS last FROM orders WHERE id IN (" . implode(',', $ids['order']) . ")") : array(),
        $ids['contact'] ? (array) db_items("SELECT first_name AS first, last_name AS last FROM contacts WHERE id IN (" . implode(',', $ids['contact']) . ")") : array()
    );

    return array_values(array_unique(array_map(function ($row) {
        return trim($row['first'] . ' ' . $row['last']);
    }, $rows)));
}
