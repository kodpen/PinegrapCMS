<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a product's options mean outside the shop (product_attributes.meaning:
 * a color, a size, a material, a pattern, a gender, an age group). One reader
 * for every receiver, pg_product_meanings_of(), and one list of the names a
 * meaning goes by, pg_product_meaning_names(), for an imported attribute and
 * a marketplace's. What Google takes of a meaning, in the product feeds, the
 * push and a page's product data, is pg_product_meanings_google(): a value
 * its product data specification refuses is left out, never changed into
 * another.
 *
 * Loaded by what sends a product out or imports one (require_once), not by
 * every page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_several.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_several_options.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_meaning_values.php');

/* ------------------------------------------------------------------ *
 * What a product's options mean
 * ------------------------------------------------------------------ */

/**
 * The attributes that have a meaning; a way to look at a product
 * (PG_ATTRIBUTE_ROLE_VIEW) says nothing of the product itself.
 *
 * @return array attribute id => meaning
 */
function pg_product_attribute_meaning_ids()
{
    return array_filter(array_map(function ($setting) {
        return ($setting['role'] === PG_ATTRIBUTE_ROLE_VIEW) ? '' : $setting['meaning'];
    }, pg_product_attribute_settings()), 'strlen');
}

/**
 * What one product's options say by what they mean: in the order of the
 * product's attributes, those of one attribute in its own order. An option
 * says its label; of a gender or an age group the value it was given, where
 * it has one, and of the kind number its amount. A "nothing selected" option
 * is none.
 *
 * @param array $rows the product's of pg_product_several_rows()
 * @return array meaning => labels as the shop wrote them, or values, each once
 */
function pg_product_meanings_of($rows)
{
    $ids = pg_product_attribute_meaning_ids();
    $places = array();
    $found = array();

    foreach ($ids ? (array) $rows : array() as $row) {
        $attribute_id = (int) $row['attribute_id'];

        if (!isset($ids[$attribute_id]) || !empty($row['no_value']) || (trim((string) $row['option_label']) === '')) {
            continue;
        }

        $places[$attribute_id] = $places[$attribute_id] ?? count($places);
        $said = pg_product_attribute_meaning_said($ids[$attribute_id], trim((string) $row['option_label']), $row['meaning_value'] ?? '');

        if (pg_product_attribute_setting($attribute_id)['kind'] === PG_ATTRIBUTE_KIND_NUMBER) {
            $said = pg_product_meaning_amount($said, $row['amount'] ?? null);
        }

        $found[] = array($places[$attribute_id], (int) $row['option_sort'], (int) $row['option_id'], $ids[$attribute_id], $said);
    }

    sort($found);
    $meanings = array();

    foreach ($found as $option) {
        if (!in_array($option[4], $meanings[$option[3]] ?? array(), true)) {
            $meanings[$option[3]][] = $option[4];
        }
    }

    return $meanings;
}

/**
 * The number an option of the kind number goes out as: its amount with a full
 * stop, whatever decimal mark the label has. An import keeps a label that is
 * no number, and its amount is 0 then: the label stays. Pure.
 *
 * @param string      $label
 * @param string|null $amount as stored, null on a site without the column
 * @return string
 */
function pg_product_meaning_amount($label, $amount)
{
    if (!preg_match('/^-?\d+(\.\d+)?$/D', (string) $amount) || (((float) $amount === 0.0) && !preg_match('/^[+-]?[0٠۰]+([.,٫][0٠۰]+)?$/uD', $label))) {
        return $label;
    }

    return (strpos($amount, '.') === false) ? (string) $amount : rtrim(rtrim($amount, '0'), '.');
}

/**
 * A label as it goes out: its one comma, between a digit and exactly one digit
 * after it, is a decimal mark and goes out as a full stop ("42,5"). Any other
 * comma stays: "32,34" and "8,10" are as well two sizes. Pure.
 *
 * @param string $label
 * @return string
 */
function pg_product_meaning_decimal($label)
{
    return (substr_count($label, ',') === 1) ? preg_replace('/(?<=[0-9]),(?=[0-9](?![0-9]))/', '.', $label) : $label;
}

/**
 * What Google takes of the meanings of several products, in one read; none
 * where no attribute has a meaning.
 *
 * @param int[] $product_ids
 * @return array product id => pg_product_meanings_google(), where not empty
 */
function pg_products_meanings_google($product_ids)
{
    return pg_product_attribute_meaning_ids()
        ? array_filter(array_map(function ($rows) {
            return pg_product_meanings_google(pg_product_meanings_of($rows));
        }, pg_product_several_rows($product_ids)))
        : array();
}

/* ------------------------------------------------------------------ *
 * What Google takes
 * ------------------------------------------------------------------ */

/**
 * The values of Google's product data specification: color and material hold
 * three values at most and size any number, written as one with "/" between
 * them; pattern, gender and age_group hold one. A meaning with more, or with
 * a value the specification refuses, is left out whole, as a part of it
 * would say something else of the product. Gender and age group are Google's
 * own English words, and an option a person said is not sent is none of them.
 * Color, size, material and pattern are in the page's
 * language, as the page around them.
 *
 * @param array $meanings pg_product_meanings_of()
 * @return array color, size, material, pattern, gender, age_group: those that go out
 */
function pg_product_meanings_google($meanings)
{
    // Characters in all, values at most, characters of one value.
    $limits = array('color' => array(100, 3, 40), 'size' => array(100, 100, 100), 'material' => array(200, 3, 200), 'pattern' => array(100, 1, 100));
    $words = pg_product_attribute_meaning_values();
    $out = array();

    foreach (array_intersect_key((array) $meanings, $limits) as $meaning => $labels) {
        $text = implode('/', array_map(function ($label) {
            return pg_product_meaning_decimal(trim(preg_replace('/\s+/u', ' ', (string) pg_tr_data_text($label, 'text', 'option'))));
        }, $labels));
        $labels = array_map('pg_product_meaning_decimal', $labels);
        // A label may name several itself ("Red/Green"). A size's "/" is part of it too ("48 1/2").
        $parts = ($meaning === 'pattern') ? $labels : explode('/', $text);

        if ((mb_strlen($text) > $limits[$meaning][0]) || (count($parts) > $limits[$meaning][1]) || (max(array_map('mb_strlen', $parts)) > $limits[$meaning][2])) {
            continue;
        }

        // Whole labels too: "N/A" would pass as an N and an A.
        foreach (array_merge($labels, $parts) as $part) {
            if (!pg_product_meaning_google_takes($meaning, $part)) {
                continue 2;
            }
        }

        $out[$meaning] = $text;
    }

    foreach (array_intersect_key((array) $meanings, $words) as $meaning => $labels) {
        $word = strtolower((string) $labels[0]);

        if ((count($labels) === 1) && in_array($word, $words[$meaning], true)) {
            $out[$meaning] = $word;
        }
    }

    return $out;
}

/**
 * Whether a color, a size, a material or a pattern is one Google's
 * specification takes: no list with commas, no words that name none, and a
 * color in letters, more than one of them outside Chinese, Japanese and
 * Korean. Pure.
 *
 * @param string $meaning
 * @param string $value one value, or several with "/" between them
 * @return bool
 */
function pg_product_meaning_google_takes($meaning, $value)
{
    if (($value === '') || preg_match('/[,،、，]/u', $value)
        || in_array(mb_strtolower($value), array('n/a', 'none', 'multisize', 'variety', 'mens', 'womens', 'see image'), true)) {
        return false;
    }

    return ($meaning !== 'color')
        || (preg_match('~^[\p{L}\p{M}\p{N} ./\'’-]+$~u', $value) && preg_match('/\p{L}.*\p{L}|[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $value));
}

/**
 * The Merchant API's names and values of what Google takes
 * (ProductAttributes of the Merchant Products API). Pure.
 *
 * @param array $values pg_product_meanings_google()
 * @return array
 */
function pg_product_meanings_merchant_api($values)
{
    $attributes = array();

    foreach ((array) $values as $meaning => $value) {
        $word = ($meaning === 'gender') || ($meaning === 'age_group');
        $attributes[($meaning === 'age_group') ? 'ageGroup' : $meaning] = $word ? strtoupper($value) : $value;
    }

    return $attributes;
}

/**
 * The schema.org properties of what Google takes: color, size, material and
 * pattern as text, gender and age group as the audience, an age group by the
 * years Google reads for it. Pure.
 *
 * @param array $values pg_product_meanings_google()
 * @return array
 */
function pg_product_meanings_jsonld($values)
{
    $years = array('newborn' => array(0, 0.25), 'infant' => array(0.25, 1), 'toddler' => array(1, 5), 'kids' => array(5, 13), 'adult' => array(13));
    $audience = array();

    if (isset($values['gender'])) {
        $audience['suggestedGender'] = $values['gender'];
    }

    foreach (isset($values['age_group']) ? $years[$values['age_group']] : array() as $at => $year) {
        $audience[$at ? 'suggestedMaxAge' : 'suggestedMinAge'] = $year;
    }

    unset($values['gender'], $values['age_group']);

    return $values + ($audience ? array('audience' => array('@type' => 'PeopleAudience') + $audience) : array());
}

/* ------------------------------------------------------------------ *
 * What a name says
 * ------------------------------------------------------------------ */

/**
 * The names an attribute of each meaning goes by at the shops and the
 * marketplaces, in English and Turkish, in small letters.
 *
 * @return array meaning => names
 */
function pg_product_meaning_names()
{
    return array(
        'color'     => array('color', 'colour', 'web color', 'renk'),
        'size'      => array('size', 'beden'),
        'material'  => array('material', 'materyal', 'malzeme'),
        'pattern'   => array('pattern', 'desen'),
        'gender'    => array('gender', 'cinsiyet'),
        'age_group' => array('age group', 'yaş grubu'),
    );
}

/**
 * The meaning an attribute's name says, '' for none: the whole name, never a
 * word of it ("Frame color" is no product's color). Pure.
 *
 * @param string $name
 * @return string
 */
function pg_product_meaning_of_name($name)
{
    $name = pg_list_search_fold(trim(preg_replace('/[\s_]+/u', ' ', (string) $name), ' :'));

    foreach (pg_product_meaning_names() as $meaning => $names) {
        if (in_array($name, array_map('pg_list_search_fold', $names), true)) {
            return $meaning;
        }
    }

    return '';
}
