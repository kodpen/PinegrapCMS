<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: what the doors that hand a file on say and count
// when it is one the person may not open. Whether they may is asked in one
// place, pg_file_open() (includes/fn/file_open.php): a copy, an archive entry
// or a channel's copy is a new file that belongs to nothing the original
// belonged to, so it is not made for who may not open the original.
//
// Loaded by functions.php through require_once, never on its own.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The sentence about files left out of a copy or an archive because the
// person may not open them: the file's name when it is the one they chose,
// else how many. '' when none was. Pure but for lang().
function pg_files_left_out_message($count, $name = '')
{
    $count = (int) $count;

    if ($count <= 0) {
        return '';
    }

    if (($count === 1) && ((string) $name !== '')) {
        return lang(array('string' => 'You may not open {var:1}, so it was left out.', 'vars' => array((string) $name)));
    }

    return ($count === 1)
        ? lang('1 file was left out because you may not open it.')
        : lang(array('string' => '{var:1} files were left out because you may not open them.', 'vars' => array($count)));
}

// The sentence about a file that was not moved, renamed or changed, as who
// may not open it does not give it another place either.
function pg_file_held_message($name)
{
    return lang(array('string' => 'You may not open {var:1}, so it stays where it is.', 'vars' => array((string) $name)));
}

// The same about a folder that was not moved because of a file in it.
function pg_folder_left_message($name)
{
    return lang(array('string' => '{var:1} holds files you may not open, so it stays where it is.', 'vars' => array((string) $name)));
}

// The same about a folder whose access was not changed.
function pg_folder_right_refused_message($name)
{
    return lang(array('string' => '{var:1} holds files you may not open, so its access was not changed.', 'vars' => array((string) $name)));
}

// Why an end date typed for a folder right is not taken
// (pg_folder_right_end()). $name is the folder's, or the folders'.
function pg_folder_right_end_message($name)
{
    return lang(array('string' => 'The access to {var:1} cannot end on the last day of the year 9999 or later. For an access without end, leave the end date empty.', 'vars' => array((string) $name)));
}

// $items (picker items with id) with each one whose id is in $refused marked
// 'refused' with $text, so a picker lists it but it cannot be chosen. An item
// already marked keeps its own reason. Pure.
function pg_files_mark_refused($items, $refused, $text)
{
    $refused = array_map('intval', (array) $refused);

    foreach ((array) $items as $index => $item) {
        if (isset($item['id']) && empty($item['mark']) && in_array((int) $item['id'], $refused, true)) {
            $items[$index]['mark'] = 'refused';
            $items[$index]['mark_text'] = (string) $text;
        }
    }

    return $items;
}
