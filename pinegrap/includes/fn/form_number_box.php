<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The number boxes of designed forms: what their answers add up to, and the
 * mark that tells a number box from any other text box.
 *
 * A number box is stored as a text box; its design save writes the kind
 * `number` into form_fields.rules (pg_cf_rules_number_box()). The fields saved
 * before that take it from their stored designs (pg_form_number_box_page()).
 *
 * An answer is read by one function for every reader
 * (pg_form_number_answers()): a total, or a choice counted by a number box.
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

// Words behind a figure that change it: "10 bin" is not 10. An answer with
// one of them is no number here. Lower case, without a full stop at the end.
function pg_form_number_multipliers()
{
    return array(
        'k', 'm', 'b', 'bn', 'mn', 'mr', 'mrd', 'mio', 'mil', 'mill', 'mille', 'bin', 'yüz', 'düzine', 'deste', 'çift', 'yarım', 'buçuk',
        'milyon', 'milyar', 'trilyon', 'hundred', 'thousand', 'million', 'millions', 'billion', 'billions', 'trillion',
        'dozen', 'dozens', 'pair', 'pairs', 'half', 'tausend', 'millionen', 'milliarde', 'milliarden', 'dutzend', 'hundert',
        'cent', 'cents', 'milliers', 'milliard', 'milliards', 'douzaine', 'cien', 'ciento', 'miles', 'millón', 'millones', 'docena',
    );
}

/**
 * One answer as a number: as a number box sends it (12.5, 1e3), or as a person
 * types it into a text box of the panel or an application sends it: the
 * decimal comma, marked thousands, a sign, one unit behind it ("3 kişi",
 * "12 kg") or a currency sign before it. A lone point is the decimal mark on
 * every site, as in the import (pg_submitted_form_import_number()): a number
 * box writes it so in every language. Pure with $comma given.
 *
 * @param string    $text
 * @param bool|null $comma whether the site's decimal mark is a comma, null to read it
 * @return array|null array('value' => float, 'places' => decimals written,
 *                    'unit' => text in lower case, '' for none); null when it
 *                    is no number
 */
function pg_form_number_read($text, $comma = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');

    $text = trim((string) preg_replace('/^[\s\x{00A0}\x{202F}]+|[\s\x{00A0}\x{202F}]+$/u', '', (string) $text));

    if (preg_match('/^([-+]?)([0-9]{1,15})(?:\.([0-9]{0,15}))?[eE]([-+]?[0-9]{1,2})$/', $text, $m)) {
        $value = (float) $text;

        return (abs($value) < 1e15)
            ? array('value' => $value + 0.0, 'places' => max(0, strlen(rtrim($m[3], '0')) - (int) $m[4]), 'unit' => '') : null;
    }

    $unit = '';
    $number = ($text === '') ? null : pg_submitted_form_import_number($text, $comma);

    if ($number === null) {
        if (preg_match('/^([-+]?[0-9][0-9.,\'\x{2019} \x{00A0}\x{2009}\x{202F}]*?)[ \x{00A0}\x{202F}]*([\p{L}\p{Sc}%°][\p{L}\p{Sc}\p{No}%°.\/]{0,14})$/u', $text, $m)) {
            $unit = $m[2];
            $figure = $m[1];
        } elseif (preg_match('/^([\p{Sc}%])[ \x{00A0}\x{202F}]*([0-9].*)$/u', $text, $m)) {
            $unit = $m[1];
            $figure = $m[2];
        } else {
            return null;
        }

        $unit = rtrim(mb_strtolower($unit, 'UTF-8'), '.');
        $number = in_array($unit, pg_form_number_multipliers(), true) ? null : pg_submitted_form_import_number($figure, $comma);
    }

    if (($number === null) || ($number === '') || (abs((float) $number) >= 1e15)) {
        return null;
    }

    $point = strpos($number, '.');

    // Adding 0.0 makes a typed "-0" a plain 0.
    return array(
        'value' => (float) $number + 0.0,
        'places' => ($point === false) ? 0 : strlen(rtrim(substr($number, $point + 1), '0')),
        'unit' => $unit,
    );
}

/**
 * The answers of a number box as numbers. Two units are never added up: the
 * one most answers carry is taken, an answer with another one is none. Pure
 * with $comma given.
 *
 * @param array     $rows  list of array('answer' => the stored text, 'answers'
 *                         => how many submissions gave it)
 * @param bool|null $comma whether the site's decimal mark is a comma, null to read it
 * @return array stored text => pg_form_number_read()'s answer, null for one
 *               that is no number; an answer of spaces alone is left out
 */
function pg_form_number_answers($rows, $comma = null)
{
    if ($comma === null) {
        $comma = (pg_number_separators()['decimal'] === ',');
    }

    $read = array();
    $units = array();

    foreach ((array) $rows as $row) {
        $text = (string) ($row['answer'] ?? '');

        if (preg_match('/^[\s\x{00A0}\x{202F}]*$/u', $text)) {
            continue;
        }

        $read[$text] = pg_form_number_read($text, $comma);

        if (($read[$text] !== null) && ($read[$text]['unit'] !== '')) {
            $unit = $read[$text]['unit'];
            $units[$unit] = (isset($units[$unit]) ? $units[$unit] : 0) + (int) ($row['answers'] ?? 0);
        }
    }

    if (count($units) > 1) {
        // The first by the alphabet of those as many answers carry.
        ksort($units, SORT_STRING);
        $most = (string) array_search(max($units), $units, true);

        foreach ($read as $text => $number) {
            if (($number !== null) && ($number['unit'] !== '') && ($number['unit'] !== $most)) {
                $read[$text] = null;
            }
        }
    }

    return $read;
}

/**
 * What the answers of a number box come to. An answer that is no number is
 * counted apart and never taken as 0. Pure with $comma given.
 *
 * @param array     $rows  as pg_form_number_answers() takes them
 * @param bool|null $comma
 * @return array array('answers', 'numbers' and 'unread' (how many are numbers
 *               and how many are not), 'total', 'average', 'smallest',
 *               'largest' (null without a number), 'places' (the most decimals
 *               written, at most 6), 'points' (how many hold a lone point
 *               before three digits where a comma is the decimal mark) and
 *               'point' (one of them, '' for none))
 */
function pg_form_number_totals($rows, $comma = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');

    if ($comma === null) {
        $comma = (pg_number_separators()['decimal'] === ',');
    }

    $read = pg_form_number_answers($rows, $comma);
    $out = array('answers' => 0, 'numbers' => 0, 'unread' => 0, 'total' => null, 'average' => null,
        'smallest' => null, 'largest' => null, 'places' => 0, 'points' => 0, 'point' => '');
    $sum = 0.0;

    foreach ((array) $rows as $row) {
        $text = (string) ($row['answer'] ?? '');
        $times = (int) ($row['answers'] ?? 0);

        if (($times <= 0) || !array_key_exists($text, $read)) {
            continue;
        }

        $out['answers'] += $times;
        $number = $read[$text];

        if ($number === null) {
            $out['unread'] += $times;
            continue;
        }

        $value = $number['value'];
        $sum += $value * $times;
        $out['numbers'] += $times;
        $out['places'] = max($out['places'], min(6, $number['places']));
        $out['smallest'] = ($out['smallest'] === null) ? $value : min($out['smallest'], $value);
        $out['largest'] = ($out['largest'] === null) ? $value : max($out['largest'], $value);

        if (pg_submitted_form_number_ways($text, $comma) !== null) {
            $out['points'] += $times;
            $out['point'] = ($out['point'] === '') ? trim($text) : $out['point'];
        }
    }

    if ($out['numbers'] > 0) {
        $out['total'] = round($sum, $out['places']);
        $out['average'] = round($sum / $out['numbers'], 2);
    }

    return $out;
}

/**
 * A figure of a number box with the site's separators and no more decimals
 * than it has.
 *
 * @param float|null $value  null for none
 * @param int        $places the most decimals shown
 * @return string
 */
function pg_form_number_shown($value, $places)
{
    if ($value === null) {
        return '–';
    }

    $decimals = strrchr(rtrim(number_format(abs((float) $value), max(0, (int) $places), '.', ''), '0'), '.');

    return pg_format_number($value, ((int) $places > 0) && ($decimals !== false) ? strlen($decimals) - 1 : 0);
}

/**
 * The rows whose control is drawn as a number box and whose rules do not say
 * so, with the rules they get. Pure.
 *
 * @param array $wanted _pg_cf_wanted_fields(): what the page's save writes
 * @param array $fields the page's rows: id, type, rules
 * @return array form_fields.id => the rules as JSON text
 */
function pg_form_number_box_lost($wanted, $fields)
{
    $rows = array();
    $lost = array();

    foreach ((array) $fields as $field) {
        $rows[(int) $field['id']] = $field;
    }

    foreach ((array) $wanted as $field) {
        $id = (int) $field['id'];

        if (!isset($rows[$id]) || ((string) $rows[$id]['type'] !== 'text box')
            || (pg_cf_field_kind($field)['is'] !== 'number') || (pg_cf_field_kind($rows[$id])['is'] === 'number')) {
            continue;
        }

        $stored = json_decode((string) ($rows[$id]['rules'] ?? ''), true);
        $lost[$id] = (string) pg_cf_rules_json(array('kind' => array('is' => 'number')) + (is_array($stored) ? $stored : array()), 'text box');
    }

    return $lost;
}

/**
 * Whether a layout holds a form widget whose stored design cannot be read.
 *
 * @param string $layout the page's layout as stored
 * @return bool
 */
function pg_form_number_box_broken($layout)
{
    if (!preg_match_all('/"sharedId":\s*"?([0-9]+)/', (string) $layout, $found)) {
        return false;
    }

    $rows = db_items("SELECT tree_json, system_region_config FROM shared_components
        WHERE (id IN (" . implode(', ', array_unique(array_map('intval', $found[1]))) . ")) AND (system_region_config LIKE '%custom_form%')") ?: array();

    foreach ($rows as $row) {
        $config = json_decode((string) $row['system_region_config'], true);

        if (!is_array($config) || ((($config['regionType'] ?? '') === 'custom_form') && !is_array(json_decode((string) $row['tree_json'], true)))) {
            return true;
        }
    }

    return false;
}

/**
 * The number boxes of a page's form that their rows do not say, read from the
 * layouts visitors get. The page's own layout decides for the fields it draws;
 * a variant of an experiment is drawn as the live page, and a field only the
 * variant draws has its row there.
 *
 * @param int   $page_id
 * @param int[] $variants the draft pages of the experiments on this page
 * @return array array('lost' => pg_form_number_box_lost()'s answer,
 *               'unread' => whether a design could not be read)
 */
function pg_form_number_box_page($page_id, $variants = array())
{
    $page_id = (int) $page_id;
    $out = array('lost' => array(), 'unread' => false);
    $fields = db_items("SELECT id, name, type, rules FROM form_fields
        WHERE (page_id = '" . $page_id . "') AND (form_type = 'custom') ORDER BY sort_order, id") ?: array();

    foreach (array_merge(array($page_id), array_map('intval', (array) $variants)) as $layout) {
        $stored = $fields ? trim((string) pg_page_tree_json($layout)) : '';

        // A classic page has no layout of the designer.
        if ($stored === '') {
            continue;
        }

        $tree = json_decode($stored, true);

        if (!is_array($tree) || pg_form_number_box_broken($stored)) {
            $out['unread'] = true;
        }

        $widgets = is_array($tree) ? _pg_cf_page_form_widgets($page_id, $tree) : array();
        $wanted = $widgets ? _pg_cf_wanted_fields($widgets, $page_id, $fields) : array();
        $out['lost'] += pg_form_number_box_lost($wanted, $fields);

        $own = array_column($wanted, 'id', 'id');
        $fields = array_filter($fields, function ($field) use ($own) {
            return !isset($own[(int) $field['id']]);
        });
    }

    return $out;
}

/**
 * Whether a form may have a number box its rows do not tell: its design
 * cannot be read, or was not saved since number boxes are told. The next save
 * of the design settles both.
 *
 * @param int[] $page_ids the form's pages
 * @return bool
 */
function pg_form_number_box_waits($page_ids)
{
    if (!pg_cf_page_form_ready() || !pg_schema_has('form_fields', 'rules') || !pg_schema_has('shared_components')) {
        return false;
    }

    foreach ((array) $page_ids as $page_id) {
        $page = pg_form_number_box_page($page_id);

        if ($page['unread'] || $page['lost']) {
            return true;
        }
    }

    return false;
}
