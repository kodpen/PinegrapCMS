<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A form's rich text answer in a text without tags: the subject and the
 * plain text body of a form's e-mails
 * (get_variable_submitted_form_data_for_content()) and the values of a
 * flow's box that reads a submission (workspace/flow_record_get.php).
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
 * Whether a stored text area answer is a rich text. The type it was stored
 * with says so; an answer of a rich text field that carries another type (one
 * written before the type was, or before the editor was switched on) is one
 * when it holds a closing tag or a line break tag. Pure.
 *
 * @param mixed  $data      form_data.data
 * @param string $data_type form_data.type
 * @param bool   $editor    form_fields.wysiwyg: the field uses the editor now
 * @return bool
 */
function pg_form_answer_is_rich($data, $data_type, $editor)
{
    if ((string) $data_type === 'html') {
        return true;
    }

    return $editor && (preg_match('#</[a-z][a-z0-9]*\s*>|<br\s*/?>#i', (string) $data) === 1);
}

/**
 * A rich text answer as text. A link of the site is stored with {path}: the
 * path goes in first, then the scheme and the host, so the text names the
 * whole address behind the link's words.
 *
 * @param mixed $html
 * @return string
 */
function pg_form_rich_answer_text($html)
{
    return trim((string) convert_html_to_text(prepare_page_for_email(prepare_rich_text_editor_content_for_output((string) $html))));
}
