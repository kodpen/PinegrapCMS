<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a form item view prints for a signature whose picture its reader
 * cannot load.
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
 * The words that stand for a signature's picture, null where the picture
 * itself is printed. A signature's drawing is an upload, which opens only to
 * whom the site shows the record. A mail program asks for it with no session,
 * so in an e-mail it never loads, and neither does it for a visitor the file
 * is closed to: both would see an empty frame and could not tell a signed
 * form from an unsigned one. Pure.
 *
 * @param bool   $email   the view is drawn into an e-mail
 * @param bool   $refused the reader may not open the drawing
 * @param string $note    how it was signed when it was not drawn, or ''
 * @return string|null
 */
function pg_form_view_signature_words($email, $refused, $note)
{
    if (!$email && !$refused) {
        return null;
    }

    return ($note !== '') ? $note : lang('Signed');
}

/**
 * The same for one signature answer of the view being drawn.
 *
 * @param string $file_name the drawing's file name; '' for an unsigned field
 * @param int    $file_id   its files row
 * @return string|null
 */
function pg_form_view_signature_text($file_name, $file_id)
{
    if ((string) $file_name === '') {
        return null;
    }

    $context = function_exists('pg_sw_render_context') ? pg_sw_render_context() : array();
    $email = !empty($context['email']);
    $refused = false;

    if (!$email) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_open.php');
        $refused = pg_file_refused((int) $file_id);
    }

    return pg_form_view_signature_words($email, $refused, pg_signature_file_method_note($file_name));
}
