<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A file of no bytes sent in a form. A phone hands one over for a document
 * that is still in its cloud, and a copy that was cut short leaves one. PHP
 * takes it as an upload that arrived whole, so it answered a required file
 * box, and on a record's own page it took the place of the good file, which
 * was deleted. The doors where a visitor or staff send a file for a form
 * field ask here: the site form, Add and Edit Submitted Form with the record
 * page, a product's form and an application's correction page.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * Why a file that arrived is refused for being empty; '' for a file with
 * something in it, for an empty box and for an upload that failed, which has
 * a sentence of its own.
 *
 * @param mixed $upload one $_FILES entry
 * @return string plain text
 */
function pg_form_upload_empty_refusal($upload)
{
    if (
        !is_array($upload)
        || !is_string($upload['name'] ?? null) || ($upload['name'] === '')
        || ((int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK)
        || !is_numeric($upload['size'] ?? null) || ((int) $upload['size'] > 0)
    ) {
        return '';
    }

    return lang(array('string' => '{var:1} is empty, so it cannot be used.', 'vars' => array(pg_basename($upload['name']))));
}
