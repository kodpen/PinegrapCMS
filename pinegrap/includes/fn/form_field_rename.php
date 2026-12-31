<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What names a custom form's field by its name and has to follow when the
 * field is renamed: the ^^name^^ variables of the form's e-mails and
 * messages, the layouts of the form list and form item view pages that show
 * the form, and the settings of the application and volunteer programmes on
 * it. Everything that names a field by its id needs nothing.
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
 * The names a save changed, as old => new. A change of letter case alone
 * counts: a programme's settings and an e-mail's variables compare the name
 * exactly. Pure.
 *
 * @param array $before field id => name
 * @param array $after  field id => name
 * @return array
 */
function pg_form_field_renames($before, $after)
{
    $names = array();

    foreach ((array) $after as $id => $name) {
        $old = isset($before[$id]) ? (string) $before[$id] : '';

        if (($old !== '') && ((string) $name !== '') && ($old !== (string) $name)) {
            $names[$old] = (string) $name;
        }
    }

    return $names;
}

/**
 * A text with its ^^old^^ variables, and a list's advanced search fields
 * ({{name: 'old'}}), naming the new fields. All names change in one pass, so
 * two fields that swap their names swap their variables. Pure.
 *
 * @param string $text
 * @param array  $names old => new
 * @return string
 */
function pg_form_field_rename_text($text, array $names)
{
    $new = array();

    foreach ($names as $old => $name) {
        $new[mb_strtolower((string) $old, 'UTF-8')] = $name;
    }

    $renamed = preg_replace_callback('/\^\^([^\^]+)\^\^/u', function ($match) use ($new) {
        $key = mb_strtolower($match[1], 'UTF-8');

        return isset($new[$key]) ? '^^' . $new[$key] . '^^' : $match[0];
    }, (string) $text);

    // A name with a quote would end the string it is written into.
    $renamed = preg_replace_callback('/(\{\{[^{}]*?\bname[\'"]?\s*:\s*([\'"]))([^\'"{}]+)\2/u', function ($match) use ($new) {
        $key = mb_strtolower($match[3], 'UTF-8');

        return (isset($new[$key]) && (strpbrk($new[$key], '\'"\\') === false)) ? $match[1] . $new[$key] . $match[2] : $match[0];
    }, is_string($renamed) ? $renamed : (string) $text);

    return is_string($renamed) ? $renamed : (string) $text;
}

/**
 * An application programme's eligibility rules and blind fields with the new
 * names. Pure.
 *
 * @param array $eligibility rules: type, field, ...
 * @param array $blind       field names
 * @param array $names       old => new
 * @return array array('eligibility' => rules, 'blind_fields' => names)
 */
function pg_form_field_rename_programme(array $eligibility, array $blind, array $names)
{
    foreach ($eligibility as $index => $rule) {
        if (is_array($rule) && isset($rule['field']) && isset($names[(string) $rule['field']])) {
            $eligibility[$index]['field'] = $names[(string) $rule['field']];
        }
    }

    foreach ($blind as $index => $name) {
        if (is_scalar($name) && isset($names[(string) $name])) {
            $blind[$index] = $names[(string) $name];
        }
    }

    return array('eligibility' => $eligibility, 'blind_fields' => $blind);
}

/**
 * Writes the new names wherever a custom form's renamed fields are named.
 * Called by every save that can rename a field: Edit Field, the Fields
 * list's in-place edit and the designer's form sync.
 *
 * @param int   $page_id the custom form's page
 * @param array $names   old => new (pg_form_field_renames())
 * @param array $written columns of custom_form_pages that name the fields as
 *                       they are now already
 * @return void
 */
function pg_form_fields_renamed($page_id, array $names, array $written = array())
{
    $page_id = (int) $page_id;

    if (($page_id <= 0) || !$names) {
        return;
    }

    $json = function ($value) {
        return json_encode($value, JSON_UNESCAPED_UNICODE);
    };
    $list = function ($text) {
        $value = json_decode((string) $text, true);

        return is_array($value) ? $value : array();
    };

    if (pg_schema_has('application_programs', 'blind_fields')) {
        foreach ((array) db_items("SELECT id, eligibility, blind_fields FROM application_programs WHERE page_id = '" . $page_id . "'") as $row) {
            $was = array('eligibility' => $list($row['eligibility']), 'blind_fields' => $list($row['blind_fields']));
            $now = pg_form_field_rename_programme($was['eligibility'], $was['blind_fields'], $names);

            if ($now !== $was) {
                db_q("UPDATE application_programs SET eligibility = ?, blind_fields = ? WHERE id = ?", array($json($now['eligibility']), $json($now['blind_fields']), (int) $row['id']));
            }
        }
    }

    if (pg_schema_has('volunteer_programmes', 'form_fields')) {
        foreach ((array) db_items("SELECT id, form_fields FROM volunteer_programmes WHERE page_id = '" . $page_id . "'") as $row) {
            $was = $list($row['form_fields']);
            $now = array_map(function ($name) use ($names) {
                return (is_scalar($name) && isset($names[(string) $name])) ? $names[(string) $name] : $name;
            }, $was);

            if ($now !== $was) {
                db_q("UPDATE volunteer_programmes SET form_fields = ? WHERE id = ?", array($json($now), (int) $row['id']));
            }
        }
    }

    // A standard variable (^^submitter^^) of the same name stays what it is.
    foreach (get_standard_fields_for_view() as $standard) {
        foreach (array_keys($names) as $old) {
            if (mb_strtolower((string) $old, 'UTF-8') === $standard['value']) {
                unset($names[$old]);
            }
        }
    }

    if (!$names) {
        return;
    }

    pg_form_field_rename_columns(
        'custom_form_pages',
        array_values(array_diff(array('administrator_email_subject', 'administrator_email_body', 'submitter_email_subject', 'submitter_email_body', 'confirmation_message', 'return_message'), $written)),
        "page_id = '" . $page_id . "'",
        $names);

    // A view's second collection has a row of its own that names no form.
    foreach (array(
        'form_list_view_pages' => array('layout', 'search_advanced_layout', 'header', 'footer'),
        'form_item_view_pages' => array('layout'),
    ) as $table => $columns) {
        $pages = array_map('intval', (array) db_values("SELECT DISTINCT page_id FROM " . $table . " WHERE custom_form_page_id = '" . $page_id . "'"));

        if ($pages) {
            pg_form_field_rename_columns($table, $columns, "page_id IN (" . implode(', ', $pages) . ") AND custom_form_page_id IN (0, " . $page_id . ")", $names);
        }
    }
}

/**
 * Writes the new names into the text columns of the rows $where matches; a
 * subject the new name makes longer than its column stays as it is.
 *
 * @param string   $table
 * @param string[] $columns
 * @param string   $where SQL condition
 * @param array    $names old => new
 * @return void
 */
function pg_form_field_rename_columns($table, array $columns, $where, array $names)
{
    foreach ((array) db_items("SELECT id, " . implode(', ', $columns) . " FROM " . $table . " WHERE " . $where) as $row) {
        foreach ($columns as $column) {
            $text = pg_form_field_rename_text($row[$column], $names);

            if (($text === (string) $row[$column]) || ((substr($column, -8) === '_subject') && (mb_strlen($text, 'UTF-8') > 255))) {
                continue;
            }

            db_q("UPDATE " . $table . " SET " . $column . " = ? WHERE id = ?", array($text, (int) $row['id']));
        }
    }
}
