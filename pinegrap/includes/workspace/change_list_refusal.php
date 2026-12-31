<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - why a list proposed for a field is refused: the entry that is
 * wrong and what it must be (ws_change_value_refusal() asks this before it
 * says that the value is not of the right kind).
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
 * What is wrong with a list value ws_change_value() refused, named by its
 * entry ("choices[2]"); '' for a kind that is no list, or a fault not known
 * here. Reads as the kind's own check does.
 *
 * @param array  $field ws_change_types() field
 * @param mixed  $value
 * @param string $label the field as the sentence names it
 * @return string
 */
function ws_change_list_refusal($field, $value, $label)
{
    switch ($field[0]) {
        case 'form_fields':
            return function_exists('ws_assist_fn_value_refusal') ? ws_assist_fn_value_refusal($value, $label) : '';

        case 'lines':
        case 'images':
        case 'task_items':
            return ws_change_texts_refusal($field, $value, $label);

        case 'answers':
            return ws_change_answers_refusal($value, $field[1], $label);

        case 'objects':
            $value = is_string($value) ? json_decode($value, true) : $value;

            if (!is_array($value) || ($value !== array_values($value))) {
                return lang(array('string' => '{var:1} is a list of objects, each with its fields by name.', 'vars' => $label));
            }

            foreach ($value as $n => $row) {
                if (!is_array($row) || empty($row) || ($row === array_values($row))) {
                    return lang(array('string' => '{var:1} is an object with its fields by name.', 'vars' => $label . '[' . $n . ']'));
                }
            }

            return ws_change_list_over($value, (int) $field[1][0], $label)
                ?: lang(array('string' => '{var:1} is longer than the {var:2} characters accepted.', 'vars' => array($label, (int) $field[1][1])));

        case 'options':
            return ws_change_pairs_refusal($value, array('attribute_id', 'option_id'), 1, $label)
                ?: lang(array('string' => '{var:1} takes one option of an attribute, unless a product can have several of it, and at most {var:2} attributes.', 'vars' => array($label, (int) $field[1])));

        case 'bundle_items':
            return ws_change_pairs_refusal($value, array('product_id', 'quantity'), null, $label) ?: ws_change_list_over($value, (int) $field[1], $label);
    }

    return '';
}

/**
 * The sentence for a list of more entries than its field takes, or ''.
 *
 * @param mixed  $value
 * @param int    $most
 * @param string $label
 * @return string
 */
function ws_change_list_over($value, $most, $label)
{
    return (is_array($value) && (count($value) > $most)) ? lang(array('string' => '{var:1} takes at most {var:2} entries.', 'vars' => array($label, $most))) : '';
}

/**
 * What is wrong with a list of texts: lines, file names, checklist items.
 *
 * @param array  $field its second part is array(at most, longest)
 * @param mixed  $value a list, or one text of several lines
 * @param string $label
 * @return string
 */
function ws_change_texts_refusal($field, $value, $label)
{
    // As each kind divides one text (a checklist's items may hold commas).
    $entries = is_scalar($value) ? preg_split(($field[0] === 'task_items') ? '/[\r\n]+/' : ws_change_lines_ends($field), (string) $value) : $value;

    if (!is_array($entries)) {
        return lang(array('string' => '{var:1} is a list of texts.', 'vars' => $label));
    }

    foreach ($entries as $n => $entry) {
        $entry = (($field[0] === 'task_items') && is_array($entry)) ? ($entry['text'] ?? null) : $entry;
        $at = $label . '[' . $n . ']';

        if (!is_scalar($entry)) {
            return lang(array('string' => '{var:1} is one text, not a list or an object.', 'vars' => $at));
        }

        if (mb_strlen(trim(preg_replace('/\s+/u', ' ', (string) $entry))) > (int) $field[1][1]) {
            return lang(array('string' => '{var:1} is longer than the {var:2} characters accepted.', 'vars' => array($at, (int) $field[1][1])));
        }
    }

    if (($field[0] === 'task_items') && (trim(implode('', array_filter($entries, 'is_scalar'))) === '')) {
        return lang(array('string' => '{var:1} needs at least one entry.', 'vars' => $label));
    }

    return ws_change_list_over($entries, (int) $field[1][0], $label);
}

/**
 * What is wrong with an object of name => answer.
 *
 * @param mixed  $value
 * @param int[]  $limit array(at most, longest)
 * @param string $label
 * @return string
 */
function ws_change_answers_refusal($value, $limit, $label)
{
    $shape = lang(array('string' => '{var:1} is an object of name => value, at least one of them.', 'vars' => $label));

    if (!is_array($value) || empty($value)) {
        return $shape;
    }

    foreach ($value as $name => $answer) {
        $name = trim((string) $name);

        if (($name === '') || is_numeric($name)) {
            return $shape;
        }

        if (mb_strlen($name) > 100) {
            return lang(array('string' => '{var:1} is longer than the {var:2} characters accepted.', 'vars' => array($label . ': ' . mb_substr($name, 0, 40) . '…', 100)));
        }

        if (!is_scalar($answer) && ($answer !== null)) {
            return lang(array('string' => '{var:1} is one text, not a list or an object.', 'vars' => $label . '.' . $name));
        }

        if (mb_strlen(trim(str_replace("\r\n", "\n", (string) $answer))) > (int) $limit[1]) {
            return lang(array('string' => '{var:1} is longer than the {var:2} characters accepted.', 'vars' => array($label . '.' . $name, (int) $limit[1])));
        }
    }

    return ws_change_list_over($value, (int) $limit[0], $label);
}

/**
 * What is wrong with the shape of a list of two whole numbers by name.
 *
 * @param mixed    $value
 * @param string[] $keys  the two names
 * @param int|null $least the smallest number taken; null for any
 * @param string   $label
 * @return string
 */
function ws_change_pairs_refusal($value, $keys, $least, $label)
{
    $shape = '{' . implode(', ', $keys) . '}';

    if (!is_array($value)) {
        return lang(array('string' => '{var:1} is a list of {var:2}, each a whole number.', 'vars' => array($label, $shape)));
    }

    // An object of one number => the other is read as a list is.
    if ($value !== array_values($value)) {
        $list = array();

        foreach ($value as $first => $seconds) {
            foreach ((array) $seconds as $second) {
                $list[] = array($keys[0] => $first, $keys[1] => $second);
            }
        }

        $value = $list;
    }

    foreach ($value as $n => $entry) {
        foreach ($keys as $key) {
            $number = is_array($entry) ? ($entry[$key] ?? null) : null;

            if (!is_numeric($number) || ((float) $number != (int) $number) || (($least !== null) && ((int) $number < $least))) {
                return lang(array('string' => '{var:1} takes {var:2}, each a whole number.', 'vars' => array($label . '[' . $n . ']', $shape)));
            }
        }
    }

    return '';
}
