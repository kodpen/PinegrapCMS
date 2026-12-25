<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A form's rich text answer in a text without tags: the subject and the
 * plain text body of a form's e-mails
 * (get_variable_submitted_form_data_for_content()), the values of a flow's
 * box that reads a submission (workspace/flow_record_get.php), the orders
 * CSV, the notes of the ShipWorks feed, a form's WhatsApp message and the
 * request a form opens in the Workspace.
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

/**
 * The select-list items of a form_data row that pg_form_answer_text() reads,
 * over the joined form_fields row: a field that is no text area (any more)
 * holds no rich text, whatever its editor switch was left at.
 *
 * @return string
 */
function pg_form_answer_text_sql()
{
    return "form_data.type AS data_type, IF(form_fields.type = 'text area', form_fields.wysiwyg, 0) AS editor";
}

/**
 * A stored answer as text: a rich text answer without its tags, any other as
 * it was typed.
 *
 * @param array $row data, with data_type and editor of
 *                   pg_form_answer_text_sql() (missing: a typed answer)
 * @return string
 */
function pg_form_answer_text(array $row)
{
    $data = (string) ($row['data'] ?? '');

    return pg_form_answer_is_rich($data, (string) ($row['data_type'] ?? ''), (int) ($row['editor'] ?? 0) === 1)
        ? pg_form_rich_answer_text($data)
        : $data;
}

/**
 * The stored answers of a submission, a rich text answer as text.
 *
 * @param int $form_id forms.id
 * @return array rows of form_field_id and data, in the order they were stored
 */
function pg_form_answers_as_text($form_id)
{
    $answers = array();

    foreach ((array) db_items("SELECT form_data.form_field_id, form_data.data, " . pg_form_answer_text_sql() . "
        FROM form_data
        LEFT JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE form_data.form_id = '" . (int) $form_id . "'
        ORDER BY form_data.id") as $row) {
        $answers[] = array('form_field_id' => $row['form_field_id'], 'data' => pg_form_answer_text($row));
    }

    return $answers;
}
