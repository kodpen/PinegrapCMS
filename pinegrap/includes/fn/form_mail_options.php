<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the e-mails of a submitted form print for a chosen option: the
 * option's text, for a form made in the designer. A classic form, and a form
 * whose page is gone, print the stored value.
 *
 * Only what a reader reads changes. A condition, an address and any other
 * attribute go on with the stored value, and nothing here writes a row.
 *
 * Loaded where an e-mail is filled in, never by a page of the site.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(dirname(__FILE__) . '/form_option_names.php');

/**
 * The texts of a form's options by field: field id => stored value => text,
 * in the form's own language. Only the values that print otherwise than
 * stored; none for a classic form or a page that is gone. Read once a page.
 *
 * @param int $page_id the page of the submission's form
 * @return array
 */
function pg_form_mail_option_texts($page_id)
{
    static $read = array();

    $page_id = (int) $page_id;

    if (!isset($read[$page_id])) {
        $read[$page_id] = pg_page_has_designer_form($page_id)
            ? pg_form_mail_option_map(db_items(
                "SELECT
                    form_fields.id,
                    form_fields.type,
                    " . (pg_schema_has('form_fields', 'rules') ? 'form_fields.rules' : 'NULL AS rules') . ",
                    form_field_options.value,
                    form_field_options.label
                FROM form_fields
                INNER JOIN form_field_options ON form_field_options.form_field_id = form_fields.id
                WHERE form_fields.page_id = '" . $page_id . "'
                ORDER BY form_field_options.sort_order, form_field_options.id"))
            : array();
    }

    return $read[$page_id];
}

/**
 * pg_form_mail_option_texts() of the rows of a form's options. The first of
 * two options with one value counts. An option without a text prints its
 * value, a value an option had before prints as the option does today, and the
 * numbers of a rating or a scale stay numbers. Pure.
 *
 * @param array[] $rows id, type and rules of the field, value and label
 * @return array
 */
function pg_form_mail_option_map($rows)
{
    $fields = array();
    $texts = array();

    foreach ((array) $rows as $row) {
        $id = (int) $row['id'];

        if (!isset($fields[$id])) {
            $fields[$id] = (pg_cf_type_has_options($row['type']) && !pg_cf_kind_numbers(pg_cf_field_kind($row))) ? $row : false;
        }

        if ($fields[$id] === false) {
            continue;
        }

        $value = (string) $row['value'];
        $label = (string) $row['label'];

        if (($value !== '') && !isset($texts[$id][$value])) {
            $texts[$id][$value] = (trim($label) === '') ? $value : $label;
        }
    }

    foreach ($texts as $id => $list) {
        foreach (pg_cf_option_earlier($fields[$id]) as $was => $is) {
            $texts[$id] += array($was => $list[$is] ?? $is);
        }

        foreach ($texts[$id] as $value => $text) {
            if ((string) $value === (string) $text) {
                unset($texts[$id][$value]);
            }
        }
    }

    return array_filter($texts);
}

/**
 * One answer, or the several of a list joined as an e-mail joins them, as
 * printed: plain text, each in the language being written in (pg_tr_text()).
 * Null when they print as stored.
 *
 * @param array           $texts  stored value => text, of one field
 * @param string|string[] $values the stored answers
 * @return string|null
 */
function pg_form_mail_option_text($texts, $values)
{
    $out = '';
    $any = false;

    foreach ((array) $values as $value) {
        $value = (string) $value;

        if (isset($texts[$value])) {
            $any = true;
            $marked = (preg_match('~</?[a-z][^<>]*>~i', $texts[$value]) === 1);
            $value = (string) pg_tr_text($texts[$value], $marked ? 'inline' : 'text');

            // The label of a radio button or a check box may hold markup.
            if ($marked) {
                $value = trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }

        $out .= (($out !== '') ? ', ' : '') . $value;
    }

    return $any ? $out : null;
}

/**
 * For each variable (^^name^^, with its format) of a text, in order: whether
 * it stands where a reader reads it. One inside an address does not, nor, in
 * HTML, one inside a tag, an element that holds text alone or a carrier of a
 * condition. Pure.
 *
 * @param string $text
 * @param bool   $html
 * @return bool[]
 */
function pg_form_mail_option_places($text, $html)
{
    $text = (string) $text;

    if (!preg_match_all('/\^\^(.*?)\^\^(%%(.*?)%%)?/', $text, $m, PREG_OFFSET_CAPTURE)) {
        return array();
    }

    // Each variable as letters of its own length, so an address with one
    // inside reads as an address and every offset stays.
    $masked = preg_replace_callback('/\^\^(.*?)\^\^(%%(.*?)%%)?/', function ($hit) {
        return str_repeat('x', strlen($hit[0]));
    }, $text);
    $patterns = array();

    if ($html) {
        $masked = str_ireplace('&nbsp;', '      ', $masked);
        $patterns[] = '~<!--(pg-[cl]v):[^>]*-->.*?<!--/\1:[^>]*-->|<!--.*?-->|<(textarea|title|option|script|style)\b[^>]*>.*?</\2\s*>|</?[a-z](?:[^<>"\']++|"[^"]*"|\'[^\']*\')*+>~is';
    }

    $end = '[^\s<>"\']';
    $patterns[] = '~(?:[a-z][a-z0-9+.\-]*://|\b(?:www\.|mailto:|tel:|sms:)|\{path\})' . $end . '*'
        . '|' . $end . '*[?&](?:amp;)?[a-z0-9_.%\-\[\]]+=' . $end . '*'
        . '|\b[a-z0-9\-]+(?:\.[a-z0-9\-]+)*\.[a-z]{2,}/' . $end . '*'
        . '|[^\s<>"\'(),;:]+@' . $end . '+~i';
    $spans = array();

    foreach ($patterns as $pattern) {
        // Not readable: every variable keeps its stored value.
        if (preg_match_all($pattern, $masked, $found, PREG_OFFSET_CAPTURE) === false) {
            return array_fill(0, count($m[0]), false);
        }

        foreach ($found[0] as $span) {
            $spans[] = array($span[1], $span[1] + strlen($span[0]));
        }
    }

    $places = array();

    foreach ($m[0] as $hit) {
        $read = true;

        foreach ($spans as $span) {
            if (($hit[1] >= $span[0]) && ($hit[1] < $span[1])) {
                $read = false;
                break;
            }
        }

        $places[] = $read;
    }

    return $places;
}

/**
 * An HTML template with the variables named in $names replaced by the
 * variable of their text where a reader reads them. Any other place keeps the
 * variable of the stored value. Pure.
 *
 * @param string $html
 * @param array  $names variable name in lower case => name of its text
 * @return string
 */
function pg_form_mail_option_tokens($html, $names)
{
    $html = (string) $html;

    if (!$names || (strpos($html, '^^') === false)) {
        return $html;
    }

    $places = pg_form_mail_option_places($html, true);
    $i = 0;

    return preg_replace_callback('/\^\^(.*?)\^\^(%%(.*?)%%)?/', function ($hit) use ($names, $places, &$i) {
        $name = mb_strtolower($hit[1], 'UTF-8');

        return ($places[$i++] && isset($names[$name])) ? '^^' . $names[$name] . '^^' . ($hit[2] ?? '') : $hit[0];
    }, $html);
}

/**
 * The rows of a submission's answers as the record view of an e-mail prints
 * them: 'option_text' on each row whose option has a text of its own.
 *
 * @param array[] $rows    each with field_id and data
 * @param int     $page_id the page of the submission's form
 * @return array[]
 */
function pg_form_mail_option_rows($rows, $page_id)
{
    $texts = null;

    foreach ((array) $rows as $i => $row) {
        if (!pg_cf_type_has_options($row['field_type'] ?? '')) {
            continue;
        }

        $texts = ($texts === null) ? pg_form_mail_option_texts($page_id) : $texts;
        $text = pg_form_mail_option_text($texts[(int) ($row['field_id'] ?? 0)] ?? array(), $row['data']);

        if ($text !== null) {
            $rows[$i]['option_text'] = $text;
        }
    }

    return $rows;
}

/**
 * What the record view's templates take from pg_form_mail_option_rows():
 * 'names' (variable => variable of its text) for pg_form_mail_option_tokens(),
 * 'custom' the values of those variables, 'fields' the texts of the record's
 * fields for the elements outside the widget (__fieldtext_<name>).
 *
 * @param array[] $rows
 * @param int     $form_id the submission
 * @param array   $custom  the record's values by name, as stored
 * @param array   $taken   names a form's field does not answer (name => anything)
 * @return array
 */
function pg_form_mail_option_values($rows, $form_id, $custom, $taken)
{
    $out = array('names' => array(), 'custom' => array(), 'fields' => array());

    if (!array_filter(array_column((array) $rows, 'option_text'), 'strlen')) {
        return $out;
    }

    foreach ($rows as $i => $row) {
        $rows[$i]['data'] = $row['option_text'] ?? $row['data'];
    }

    $index = pg_sw_index_form_data($rows);
    $shown = $index[(int) $form_id] ?? array();

    foreach ($shown as $name => $value) {
        if (!isset($custom[$name]) || isset($taken[$name]) || !pg_cf_type_has_options($value['type']) || ($value['data'] === $custom[$name]['data'])) {
            continue;
        }

        $out['names'][$name] = $name . '__option_text';
        $out['custom'][$name . '__option_text'] = $value;
    }

    $with_text = array_filter($rows, function ($row) {
        return isset($row['option_text']);
    });

    foreach (pg_sw_entity_field_values($with_text, $shown) as $token => $text) {
        $out['fields']['__fieldtext_' . substr($token, 8)] = $text;
    }

    return $out;
}

/**
 * A drawn e-mail with the placeholders of the record's fields
 * (page_facts.php) that stand as text filled with their options' texts,
 * escaped once. The others stay for pg_page_record_fill().
 *
 * @param string      $html
 * @param array       $values the published values of the page's record
 * @param string|null $nonce  as pg_page_record_fill() takes it
 * @return string
 */
function pg_form_mail_option_record($html, $values, $nonce)
{
    $names = array();
    $map = array();
    $mark = ($nonce === null) ? '' : '.' . $nonce;

    foreach ((array) $values as $token => $text) {
        if (strpos((string) $token, '__fieldtext_') !== 0) {
            continue;
        }

        $slot = '{pg-rv' . $mark . ':__record__field_' . substr($token, 12) . '}';

        if (strpos($html, $slot) !== false) {
            $names[$slot] = $slot;
            $map[$slot] = h($text);
        }
    }

    if (!$map) {
        return $html;
    }

    // The placeholder as a variable, for the one rule of places.
    $as_variables = str_replace('^^', '^ ^', $html);
    $as_variables = strtr($as_variables, array_combine(array_keys($map), array_map(function ($slot) {
        return '^^' . $slot . '^^';
    }, array_keys($map))));
    $places = pg_form_mail_option_places($as_variables, true);
    $i = 0;

    return preg_replace_callback('/' . implode('|', array_map(function ($slot) {
        return preg_quote($slot, '/');
    }, array_keys($map))) . '/', function ($hit) use ($map, $places, &$i) {
        return $places[$i++] ? $map[$hit[0]] : $hit[0];
    }, $html);
}
