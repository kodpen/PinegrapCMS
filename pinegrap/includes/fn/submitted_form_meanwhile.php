<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Two people change the same field of one record. The last save wins and
 * nobody is stopped, so the one who saves is told: which field a colleague
 * had changed while the form was open, who it was, and where the text that
 * was replaced can be read.
 *
 * The doors that save a record's fields use it: Edit Submitted Form and the
 * edit form of a form item view page (edit_submitted_form.php), the quick
 * edit of the Submitted Forms list, the designer's Preview (who changed the
 * field it asks about) and the API's update.
 *
 * A form posts "<field id>_opened" for every field it draws: a mark of the
 * answer that was stored when it opened (pg_submitted_form_opened_mark()).
 * "<field id>_was" cannot tell it for a rich text field, as the editor writes
 * its own spelling of the text into it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

// The revisions looked through for the one that holds a replaced text.
const PG_SUBMITTED_FORM_MEANWHILE_REVISIONS = 30;

// How much of a replaced text a notice prints when no revision holds it.
const PG_SUBMITTED_FORM_MEANWHILE_TEXT = 2000;

/**
 * An answer's values as two of them are compared: line breaks as LF, outer
 * space and empty values away, in no order. Pure.
 *
 * @param mixed $answer a value or a list of them
 * @return string[]
 */
function pg_submitted_form_plain_values($answer)
{
    $values = array();

    foreach ((array) $answer as $value) {
        $value = is_scalar($value) ? trim(str_replace("\r\n", "\n", (string) $value)) : '';

        if ($value !== '') {
            $values[] = $value;
        }
    }

    sort($values, SORT_STRING);

    return $values;
}

/**
 * The mark of an answer a form opened with, for its "<field id>_opened". Pure.
 *
 * @param mixed $shown the stored answer as the form shows it
 * @return string
 */
function pg_submitted_form_opened_mark($shown)
{
    return sha1(serialize(pg_submitted_form_plain_values($shown)));
}

/**
 * Whether writing a posted answer replaces one somebody stored after the
 * form was opened. The same answer given by both replaces nothing, and a
 * form without the mark (drawn before the update, or a design's own) tells
 * nothing. Pure.
 *
 * @param array $field  form_fields row: type
 * @param mixed $posted the answer about to be written
 * @param mixed $opened the posted "<field id>_opened"
 * @param mixed $shown  the answer stored now, as the form shows it
 * @return bool
 */
function pg_submitted_form_replaces_change($field, $posted, $opened, $shown)
{
    if (!is_string($opened) || ($opened === '') || hash_equals(pg_submitted_form_opened_mark($shown), $opened)) {
        return false;
    }

    return pg_submitted_form_comparable_answer($field, $posted) !== pg_submitted_form_comparable_answer($field, $shown);
}

/**
 * One field whose change by somebody else a save replaced.
 *
 * @param array  $field  form_fields row: id, label, name, wysiwyg
 * @param array  $stored the stored values that go, as form_data holds them
 * @param string $kind   'text', 'file' or 'rows'
 * @param string $text   the file's name for a file
 * @return array field_id, label, kind, values (as a revision holds them), text
 */
function pg_submitted_form_replaced_item($field, $stored, $kind = 'text', $text = '')
{
    $values = array_values(array_filter((array) $stored, function ($value) {
        return is_array($value) || ((string) $value !== '');
    }));

    if ($kind === 'text') {
        $text = implode("\n", array_map('strval', $values));

        if (!empty($field['wysiwyg'])) {
            $text = html_entity_decode(strip_tags((string) preg_replace('~<br\b[^>]*>|</(?:p|div|li|h[1-6]|tr|blockquote)>~i', "$0\n", $text)), ENT_QUOTES, 'UTF-8');
        }

        $text = trim((string) preg_replace("/\n{3,}/", "\n\n", str_replace("\r\n", "\n", $text)));
    }

    return array(
        'field_id' => (int) ($field['id'] ?? 0),
        'label'    => pg_submitted_form_field_caption($field),
        'kind'     => $kind,
        'values'   => $values,
        'text'     => (string) $text,
    );
}

/**
 * The revision that holds a replaced answer and who gave it. The number is
 * the newest revision with the answer, the one to compare with; the person
 * is who saved the first of the revisions in a row that have it, and is
 * known only when an older revision without it is there. Pure.
 *
 * @param array $rows     record_revisions rows, newest first: revision_no, values_json, user_id, name
 * @param int   $field_id
 * @param array $values   the answer as a revision holds it
 * @return array revision_no (0 for none), user_id and name (0 and '' when not known)
 */
function pg_submitted_form_replaced_revision($rows, $field_id, $values)
{
    $out = array('revision_no' => 0, 'user_id' => 0, 'name' => '');
    $first = null;

    foreach ((array) $rows as $row) {
        $held = pg_record_revision_decode($row['values_json'] ?? '')[(string) (int) $field_id] ?? array();

        if ($held === $values) {
            $out['revision_no'] = $out['revision_no'] ?: (int) $row['revision_no'];
            $first = $row;
        } elseif ($first !== null) {
            $out['user_id'] = (int) $first['user_id'];
            $out['name'] = (string) ($first['name'] ?? '');
            break;
        }
    }

    return $out;
}

/**
 * The file a record's upload field has now.
 *
 * @param int|string $form_id  forms.id
 * @param int|string $field_id form_fields.id
 * @return array file_id ('' for none) and name
 */
function pg_submitted_form_stored_file($form_id, $field_id)
{
    $file = db_item(
        "SELECT form_data.file_id, files.name
        FROM form_data
        INNER JOIN files ON files.id = form_data.file_id
        WHERE (form_data.form_id = '" . (int) $form_id . "') AND (form_data.form_field_id = '" . (int) $field_id . "')
        ORDER BY form_data.id
        LIMIT 1");

    return $file ? array('file_id' => (string) (int) $file['file_id'], 'name' => (string) $file['name']) : array('file_id' => '', 'name' => '');
}

/**
 * The replaced change of an upload field, null when nobody else put a file
 * there since the form was opened. A file taken away meanwhile is no loss:
 * the save puts one in its place. Pure.
 *
 * @param array $field  form_fields row: id, label, name
 * @param mixed $opened the posted "<field id>_opened"
 * @param array $file   pg_submitted_form_stored_file(), read before the save
 * @return array|null pg_submitted_form_replaced_item()
 */
function pg_submitted_form_replaced_file($field, $opened, $file)
{
    if (($file['file_id'] === '') || !pg_submitted_form_replaces_change(array('type' => 'file upload'), '', $opened, $file['file_id'])) {
        return null;
    }

    return pg_submitted_form_replaced_item($field, array(array('file_id' => (int) $file['file_id'])), 'file', $file['name']);
}

/**
 * Where the History holds a replaced answer, read after the save: the first
 * save of an item records the state before it then.
 *
 * @param int   $form_id forms.id
 * @param array $item    pg_submitted_form_replaced_item()
 * @return array pg_submitted_form_replaced_revision()
 */
function pg_submitted_form_replaced_found($form_id, $item)
{
    $rows = array();

    if (($item['field_id'] > 0) && ((int) $form_id > 0) && pg_record_revisions_ready()) {
        $rows = db_items(
            "SELECT record_revisions.revision_no, record_revisions.values_json, record_revisions.user_id,
                user.user_username, contacts.first_name, contacts.last_name, contacts.business_country
            FROM record_revisions
            LEFT JOIN user ON user.user_id = record_revisions.user_id
            LEFT JOIN contacts ON contacts.id = user.user_contact
            WHERE record_revisions.form_id = '" . (int) $form_id . "'
            ORDER BY record_revisions.revision_no DESC
            LIMIT " . PG_SUBMITTED_FORM_MEANWHILE_REVISIONS);

        foreach ((array) $rows as $index => $row) {
            $rows[$index]['name'] = pg_user_display_name($row['first_name'], $row['last_name'], $row['user_username'], $row['business_country']);
        }
    }

    return pg_submitted_form_replaced_revision($rows, $item['field_id'], $item['values']);
}

/**
 * Who gave the answer a field holds now, for the Preview's question about a
 * field changed meanwhile: '' when the History does not tell, or when it was
 * the person asking, in another window.
 *
 * @param int $form_id  forms.id
 * @param int $field_id form_fields.id
 * @param int $user_id  who is asking
 * @return string
 */
function pg_submitted_form_changed_by($form_id, $field_id, $user_id)
{
    $stored = pg_record_revision_values(db_items("SELECT form_field_id, data, file_id FROM form_data
        WHERE form_id = '" . (int) $form_id . "' AND form_field_id = '" . (int) $field_id . "' ORDER BY id"));
    $found = pg_submitted_form_replaced_found($form_id, array('field_id' => (int) $field_id, 'values' => $stored[(string) (int) $field_id] ?? array()));

    return ($found['user_id'] === (int) $user_id) ? '' : $found['name'];
}

/**
 * What the one who saved is told about one replaced change, as HTML. Staff
 * read who it was and get the link to the History; when no revision holds
 * the text (a form that keeps none), the notice prints the text itself.
 * Anybody else, a visitor on the site's own edit form, reads only that it
 * happened. Pure.
 *
 * @param array  $item    pg_submitted_form_replaced_item()
 * @param array  $found   pg_submitted_form_replaced_revision()
 * @param int    $user_id who saved
 * @param bool   $staff   whether they manage the form's records
 * @param string $url     the record's Edit Submitted Form address
 * @return string
 */
function pg_submitted_form_replaced_notice($item, $found, $user_id, $staff, $url)
{
    $label = $item['label'];
    $say = function ($string, $vars) {
        return h(lang(array('string' => $string, 'vars' => $vars)));
    };

    if (!$staff) {
        return $say('"{var:1}" was also changed by someone else while you had this form open. What you entered was saved.', array($label));
    }

    if (($found['user_id'] > 0) && ($found['user_id'] === (int) $user_id)) {
        $said = $say('"{var:1}" was also changed in another window of yours while this one was open. The change made here was saved.', array($label));
    } elseif ($found['name'] !== '') {
        $said = $say('"{var:1}" was also changed by {var:2} while you had it open. Your change was saved.', array($label, $found['name']));
    } else {
        $said = $say('"{var:1}" was also changed by someone else while you had it open. Your change was saved.', array($label));
    }

    if ($item['kind'] === 'file') {
        return $said . (($item['text'] !== '') ? ' ' . $say('The file it had by then: {var:1}.', array($item['text'])) : '');
    }

    if ($found['revision_no'] > 0) {
        return $said . ' <a href="' . h($url . '&compare=' . (int) $found['revision_no'] . '#history') . '">' . h(lang('Compare the two in the History')) . '</a>';
    }

    if ($item['text'] === '') {
        return $said;
    }

    $text = (mb_strlen($item['text']) > PG_SUBMITTED_FORM_MEANWHILE_TEXT)
        ? mb_substr($item['text'], 0, PG_SUBMITTED_FORM_MEANWHILE_TEXT) . '…'
        : $item['text'];

    return $said . ' ' . h(lang('The text it replaced:')) . '<br />' . nl2br(h($text));
}

/**
 * The notices of a save, one a replaced change.
 *
 * @param int   $form_id  forms.id
 * @param array $replaced pg_submitted_form_replaced_item() list
 * @param int   $user_id
 * @param bool  $staff
 * @return string[] HTML
 */
function pg_submitted_form_replaced_notices($form_id, $replaced, $user_id, $staff)
{
    $url = PATH . SOFTWARE_DIRECTORY . '/edit_submitted_form.php?id=' . (int) $form_id;
    $unknown = array('revision_no' => 0, 'user_id' => 0, 'name' => '');
    $notices = array();

    foreach ($replaced as $item) {
        $notices[] = pg_submitted_form_replaced_notice($item, $staff ? pg_submitted_form_replaced_found($form_id, $item) : $unknown, $user_id, $staff, $url);
    }

    return $notices;
}

/**
 * What the Submitted Forms list says after a quick edit of the Form Editor
 * replaced one somebody gave after the list was drawn, '' for nothing. The
 * answer is a plain text (a toast). Pure.
 *
 * @param string      $field  the edited column
 * @param string|null $was    the value the cell opened with (pg_list_edit_was())
 * @param string      $stored the value stored before the write
 * @param string      $value  the value written
 * @return string
 */
function pg_submitted_form_quick_replaced_notice($field, $was, $stored, $value)
{
    $same = function ($one, $other) {
        return mb_strtolower(trim((string) $one)) === mb_strtolower(trim((string) $other));
    };

    if (($field !== 'form_editor') || ($was === null) || $same($was, $stored) || $same($value, $stored)) {
        return '';
    }

    return (trim((string) $stored) === '')
        ? lang('The form editor had been taken off since this list was drawn. Your change was saved.')
        : lang(array('string' => 'The form editor had been changed to {var:1} since this list was drawn. Your change was saved.', 'vars' => array((string) $stored)));
}
