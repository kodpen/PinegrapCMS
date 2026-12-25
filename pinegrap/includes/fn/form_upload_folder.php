<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The folder a form field's uploads go into, as a save of the form writes it:
 * the stored one stays when the save does not change it, a new one asks for
 * the right to edit it.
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
 * The upload folder a save writes. Pure.
 *
 * @param mixed    $wanted the folder the save names, 0 for none
 * @param mixed    $stored the folder the field has, 0 for none or a new field
 * @param callable $exists folder id => whether the folder is there
 * @param callable $may    folder id => whether the person saving may edit it
 * @return array array('folder' => int, 'refused' => bool): a new folder that
 *               was refused leaves the stored one
 */
function pg_form_upload_folder_saved($wanted, $stored, $exists, $may)
{
    $wanted = max(0, (int) $wanted);
    $stored = max(0, (int) $stored);
    $kept   = ($stored > 0 && call_user_func($exists, $stored)) ? $stored : 0;

    if ($wanted === 0 || $wanted === $stored) {
        return array('folder' => ($wanted === 0) ? 0 : $kept, 'refused' => false);
    }
    if (!call_user_func($exists, $wanted)) {
        return array('folder' => $kept, 'refused' => false);
    }
    if (!call_user_func($may, $wanted)) {
        return array('folder' => $kept, 'refused' => true);
    }

    return array('folder' => $wanted, 'refused' => false);
}

/**
 * pg_form_upload_folder_saved() for the person saving now. In a job nobody
 * is signed in, and only the stored folder stays. A new folder that was
 * refused is noted for the save's answer (pg_form_upload_folder_refused()).
 *
 * @param mixed  $wanted the folder the save names, null when it says nothing
 * @param mixed  $stored the folder there is now
 * @param string $what   the field, or the field's option, as the answer names it
 * @return int
 */
function pg_form_upload_folder_checked($wanted, $stored, $what)
{
    $saved = pg_form_upload_folder_saved(($wanted === null) ? $stored : $wanted, $stored, function ($folder) {
        return (int) db_value("SELECT COUNT(*) FROM folder WHERE folder_id = '" . (int) $folder . "'") > 0;
    }, function ($folder) {
        return check_edit_access($folder) == true;
    });

    if ($saved['refused']) {
        pg_form_upload_folder_refused((string) $what);
    }

    return $saved['folder'];
}

/**
 * The upload folder a save of a designed form writes for one field.
 *
 * @param int    $field_id 0 for a new field
 * @param mixed  $wanted   the folder its control names, null when it names none
 * @param string $label
 * @return int
 */
function pg_form_upload_folder_for_save($field_id, $wanted, $label)
{
    $stored = ((int) $field_id > 0)
        ? (int) db_value("SELECT upload_folder_id FROM form_fields WHERE id = '" . (int) $field_id . "'") : 0;

    return pg_form_upload_folder_checked($wanted, $stored, $label);
}

/**
 * The fields whose newly chosen upload folder this request's saves refused.
 * A text adds one; without one the list is returned and emptied.
 *
 * @param string|null $text
 * @return string[]
 */
function pg_form_upload_folder_refused($text = null)
{
    static $list = array();

    if ($text !== null) {
        $list[$text] = $text;
        return array();
    }

    $refused = array_values($list);
    $list = array();

    return $refused;
}

/**
 * What a save says of the upload folders it refused, '' for none. Plain
 * text; the list is emptied.
 *
 * @return string
 */
function pg_form_upload_folder_refused_text()
{
    $refused = pg_form_upload_folder_refused();

    return $refused ? lang(array(
        'string' => 'The upload folder chosen for {var:1} was not saved, because you may not edit that folder. What was set before stays.',
        'vars'   => array(strip_tags(implode(', ', $refused))),
    )) : '';
}
