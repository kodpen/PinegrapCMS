<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the one door to the files that read, preview,
// edit and write Word, Excel and PowerPoint files. functions.php loads this
// file and none of those: whoever names a function or a constant of theirs
// calls pg_office_load() before that line, and never asks function_exists().
// A place many requests pass that only asks a file's kind or the words of the
// preview requires that one file instead (office.php and the ones it names).
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Loads the office files, all of them: they call each other.
 */
function pg_office_load()
{
    // Asked for each cell and each message: the list is walked once.
    static $loaded = false;

    if ($loaded) {
        return;
    }

    $loaded = true;

    foreach (array(
        '/includes/fn/office.php',
        '/includes/fn/office_pptx_design.php',
        '/includes/fn/office_edit.php',
        '/includes/fn/office_formula.php',
        '/includes/fn/office_shift.php',
        '/includes/fn/office_sheets.php',
        '/includes/fn/office_format.php',
        '/includes/fn/office_size.php',
        '/includes/fn/office_docx_format.php',
        '/includes/fn/office_docx_kind.php',
        '/includes/fn/office_docx_paragraphs.php',
        '/includes/fn/office_docx_link.php',
        '/includes/fn/office_docx_table.php',
        '/includes/fn/office_docx_picture.php',
        '/includes/fn/office_new.php',
    ) as $file) {
        require_once(PG_FUNCTIONS_DIR . $file);
    }
}
