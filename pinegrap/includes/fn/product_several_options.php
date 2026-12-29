<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The options a product has of an attribute it may hold several of
 * (pg_product_attribute_hold_ids()): what a save of the
 * product screen leaves in products_attributes_xref, and the line "Fits: A,
 * B, C" the product page and the product lists print. The ticks themselves
 * are drawn by includes/forms/product_several_form.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_parts.php');

/* ------------------------------------------------------------------ *
 * The save of the product screen
 * ------------------------------------------------------------------ */

/**
 * What the product screen posted of its ticks. Pure.
 *
 * @param array $post
 * @return array picked: the option ids ticked; shown: the attributes drawn
 *               as ticks; were: the options the product had when the screen
 *               was opened, of any attribute
 */
function pg_product_several_posted($post)
{
    $ids = function ($value) {
        $value = is_array($value) ? array_filter($value, 'is_scalar') : array();

        return array_values(array_unique(array_filter(array_map('intval', $value))));
    };
    $list = function ($name) use ($post, $ids) {
        return $ids((isset($post[$name]) && is_string($post[$name])) ? explode(',', $post[$name]) : array());
    };

    return array(
        'picked' => $ids($post['several_options'] ?? array()),
        'shown'  => $list('several_shown'),
        'were'   => $list('several_were'),
    );
}

/**
 * The options a save of the product screen leaves. A plain attribute has the
 * one posted. Of a marked attribute only what was ticked or unticked on the
 * screen changes: an option another person gave the product meanwhile stays,
 * also where the attribute was no marked one yet when the screen was opened.
 * An attribute whose mark was taken off meanwhile keeps one of its ticks, the
 * one the product already had if it is among them. Pure.
 *
 * @param array      $stored pairs (attribute_id, option_id) the product has now, in order
 * @param array|null $plain  pairs chosen on the attribute cards, null when none were posted
 * @param array      $picked attribute id => option ids ticked
 * @param int[]      $shown  attributes the screen drew as ticks
 * @param int[]      $were   options the product had when the screen was opened
 * @param int[]      $marked attributes marked now
 * @return array pairs: the plain attributes first; cut: the attributes that kept one tick of several
 */
function pg_product_options_after($stored, $plain, $picked, $shown, $were, $marked)
{
    $by_attribute = function ($pairs) {
        $out = array();

        foreach ((array) $pairs as $pair) {
            $out[(int) $pair['attribute_id']][(int) $pair['option_id']] = (int) $pair['option_id'];
        }

        return $out;
    };

    $has = $by_attribute($stored);
    $posted = $by_attribute($plain);

    foreach ($picked as $attribute_id => $option_ids) {
        foreach ($option_ids as $option_id) {
            $posted[(int) $attribute_id][(int) $option_id] = (int) $option_id;
        }
    }

    // The order of the attributes: as posted, or as stored without a post.
    $order = array_keys(($plain === null) ? $has + $posted : $posted + $has);
    $pairs = array(false => array(), true => array());
    $cut = array();

    foreach ($order as $attribute_id) {
        $now = $has[$attribute_id] ?? array();
        $new = $posted[$attribute_id] ?? array();
        $several = in_array($attribute_id, $marked, true);
        $asked = ($plain !== null) || isset($posted[$attribute_id]) || in_array($attribute_id, $shown, true);

        if (!$asked) {
            $left = $now;
        } elseif ($several) {
            $were_here = array_combine($were, $were) ?: array();
            $left = array_diff_key($now, array_diff_key($were_here, $new)) + array_diff_key($new, $were_here);
        } else {
            $left = $new;

            if (count($left) > 1) {
                $left = array_slice(array_intersect_key($left, $now) ?: $left, 0, 1);
                $cut[] = $attribute_id;
            }
        }

        foreach ($left as $option_id) {
            $pairs[$several][] = array('attribute_id' => $attribute_id, 'option_id' => $option_id);
        }
    }

    return array('pairs' => array_merge($pairs[false], $pairs[true]), 'cut' => $cut);
}

/**
 * Writes the options the product screen posted, under the lock a change of a
 * mark takes and with the marks read again under it. Nothing is written when
 * the product already has them.
 *
 * @param int        $product_id
 * @param array|null $plain pairs chosen on the attribute cards, null to keep the product's
 * @param array      $post
 * @return string what the operator has to be told (plain text), or ''
 */
function pg_product_options_screen_write($product_id, $plain, $post)
{
    $product_id = (int) $product_id;
    $posted = pg_product_several_posted($post);
    $locked = pg_product_attribute_several_ready() && pg_product_attribute_several_lock();
    $marked = pg_product_attribute_hold_ids(true);
    $views = array_flip(pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_VIEW));
    $stored = db_items("SELECT attribute_id, option_id" . (pg_product_attribute_kinds_ready() ? ", image_name" : "") . " FROM products_attributes_xref WHERE product_id = '" . $product_id . "' ORDER BY sort_order, attribute_id, option_id");

    // Not read, nothing is known to keep: the options stay as they are.
    if (!is_array($stored)) {
        if ($locked) {
            pg_product_attribute_several_unlock();
        }

        return '';
    }

    $rows_now = $stored;

    // A way to look at the product has slots of its own on the screen: its
    // options stay with their pictures but for the slots changed, whatever a
    // card drawn before it became one posts.
    $no_view = function ($pair) use ($views) {
        return !isset($views[(int) $pair['attribute_id']]);
    };
    $kept = array_values(array_diff_key($stored, array_filter($stored, $no_view)));
    $stored = array_values(array_filter($stored, $no_view));
    $plain = ($plain === null) ? null : array_values(array_filter($plain, $no_view));

    // The ticked options that still exist, and the order marked ones are
    // kept in: the attribute's own.
    $places = array();
    $picked = array();
    $slots = array();
    $view_options = array();

    if ($views) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_view_pictures.php');
        $slots = pg_product_view_posted($post);
    }

    $ids = array_merge(array_keys($slots), $posted['picked'], array_map('intval', array_column($stored, 'option_id')), array_map('intval', array_column((array) $plain, 'option_id')));

    foreach ($ids ? (array) db_items("SELECT product_attribute_options.id, product_attribute_options.product_attribute_id
        FROM product_attribute_options
        INNER JOIN product_attributes ON product_attributes.id = product_attribute_options.product_attribute_id
        WHERE product_attribute_options.id IN (" . implode(',', array_unique($ids)) . ")
        ORDER BY product_attributes.name, product_attributes.id, product_attribute_options.sort_order, product_attribute_options.id") : array() as $row) {
        $places[(int) $row['id']] = count($places);

        if (in_array((int) $row['id'], $posted['picked'], true)) {
            $picked[(int) $row['product_attribute_id']][] = (int) $row['id'];
        }

        if (isset($views[(int) $row['product_attribute_id']])) {
            $view_options[(int) $row['id']] = (int) $row['product_attribute_id'];
        }
    }

    $kept_after = array();

    if ($slots || $kept) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures_write.php');
        $kept_after = pg_product_view_rows_after($kept, $slots, $view_options, pg_product_images_stored($product_id));
    }

    $in_order = function ($pairs) use ($marked, $places) {
        $plain = array();
        $several = array();

        foreach ($pairs as $pair) {
            $pair = array((int) $pair['attribute_id'], (int) $pair['option_id']);

            if (in_array($pair[0], $marked, true)) {
                $several[($places[$pair[1]] ?? count($places)) . '-' . $pair[1]] = $pair;
            } else {
                $plain[] = $pair;
            }
        }

        ksort($several, SORT_NATURAL);

        return array_map(function ($pair) {
            return array('attribute_id' => $pair[0], 'option_id' => $pair[1]);
        }, array_merge($plain, array_values($several)));
    };

    $after = pg_product_options_after($stored, $plain, array_diff_key($picked, $views), $posted['shown'], $posted['were'], $marked);
    $pairs = $in_order($after['pairs']);

    if (($pairs !== $in_order($stored)) || ($kept_after !== $kept)) {
        foreach (pg_product_options_statements($product_id, array_merge($pairs, $kept_after), $rows_now) as $sql) {
            db($sql);
        }
    }

    if ($locked) {
        pg_product_attribute_several_unlock();
    }

    if (!$after['cut']) {
        return '';
    }

    $names = array();

    foreach ((array) db_items("SELECT name, label FROM product_attributes WHERE id IN (" . implode(',', $after['cut']) . ") ORDER BY name") as $row) {
        $names[] = rtrim(pg_product_attribute_title($row['label'], $row['name']), ': ');
    }

    return lang('The mark "A product can have several of these" was taken off while this screen was open, so only one of the options you ticked was saved for:')
        . ' ' . pg_product_attribute_several_names($names);
}

/* ------------------------------------------------------------------ *
 * A whole list sent by the API or a change of the Workspace
 * ------------------------------------------------------------------ */

/** The most options one list may name: a part can fit hundreds of models. */
define('PG_PRODUCT_OPTIONS_MOST', 1000);

/**
 * The options of a list as a product can hold them: a second option only of
 * an attribute it may hold several of, whose option named again is one. Pure
 * when those attributes are given.
 *
 * @param array      $pairs  each attribute_id, option_id
 * @param int[]|null $marked null for the site's
 * @return array pairs, and twice: the plain attributes named again (their
 *               first option is the one in pairs)
 */
function pg_product_options_held($pairs, $marked = null)
{
    $marked = ($marked === null) ? pg_product_attribute_hold_ids() : $marked;
    $held = array();
    $twice = array();
    $seen = array();

    foreach ($pairs as $pair) {
        $attribute_id = (int) $pair['attribute_id'];
        $option_id = (int) $pair['option_id'];

        if (!isset($seen[$attribute_id]) || (in_array($attribute_id, $marked, true) && !isset($seen[$attribute_id][$option_id]))) {
            $held[] = array('attribute_id' => $attribute_id, 'option_id' => $option_id);
        } elseif (!in_array($attribute_id, $marked, true)) {
            $twice[$attribute_id] = $attribute_id;
        }

        $seen[$attribute_id][$option_id] = true;
    }

    return array('pairs' => $held, 'twice' => array_values($twice));
}

/**
 * Runs a write of a product's options under the lock a change of a mark
 * takes, with the marks read again: an attribute that lost its mark since the
 * list was checked keeps the first option named.
 *
 * @param array    $pairs
 * @param callable $write takes the pairs to write
 * @return mixed what $write returns
 */
function pg_product_options_locked($pairs, $write)
{
    $locked = $pairs && pg_product_attribute_several_ready() && pg_product_attribute_several_lock();

    try {
        return $write(pg_product_options_held($pairs, pg_product_attribute_hold_ids(true))['pairs']);
    } finally {
        if ($locked) {
            pg_product_attribute_several_unlock();
        }
    }
}

/* ------------------------------------------------------------------ *
 * What a visitor reads
 * ------------------------------------------------------------------ */

/**
 * Options in one line, with the comma of the language: Arabic, Persian and
 * Urdu have their own, Japanese and Chinese the enumeration comma. Pure when
 * the language is given.
 *
 * @param string[]    $labels
 * @param string|null $language null for the page's
 * @return string plain text
 */
function pg_product_several_join($labels, $language = null)
{
    if ($language === null) {
        $language = pg_tr_active() ? pg_tr_language() : pg_tr_source_language();
    }

    $language = strtolower(substr((string) $language, 0, 2));
    $commas = array('ar' => '، ', 'fa' => '، ', 'ur' => '، ', 'ja' => '、', 'zh' => '、');

    return implode($commas[$language] ?? ', ', $labels);
}

/**
 * The attribute rows of one product with one row for each quality, after
 * the choices, and none for a way to look at it, which is no property: its options joined in the attribute's own order.
 * Title and options are taken in the page's language here, since the joined
 * line is no text of the Translations screen. A number has its unit
 * (pg_product_attribute_value_text()); the other rows come back as they are.
 *
 * @param array $rows each attribute_id, name, label, option_id, option_label, option_sort, no_value, sort_order
 * @param array $marks option id => HTML that stands before the option's word: the
 *                     quality's row then has option_html beside option_label
 * @return array
 */
function pg_product_several_fold_rows($rows, $marks = array())
{
    $marked = pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_QUALITY);
    $views = pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_VIEW);
    $plain = array();
    $several = array();

    foreach ((array) $rows as $row) {
        if (in_array((int) $row['attribute_id'], $views, true)) {
            continue;
        }

        if (!in_array((int) $row['attribute_id'], $marked, true)) {
            $row['option_label'] = empty($row['no_value']) ? pg_product_attribute_value_text($row['attribute_id'], (string) $row['option_label']) : $row['option_label'];
            $plain[] = $row;
        } elseif (empty($row['no_value']) && (trim((string) $row['option_label']) !== '')) {
            $several[(int) $row['attribute_id']][(int) $row['option_id']] = $row;
        }
    }

    foreach ($several as $options) {
        uasort($options, function ($a, $b) {
            return array((int) $a['option_sort'], (int) $a['option_id']) <=> array((int) $b['option_sort'], (int) $b['option_id']);
        });

        $row = reset($options);
        $row['label'] = pg_tr_data_text(pg_product_attribute_title($row['label'], $row['name']), 'text', 'option');
        $words = array_map(function ($option) {
            $label = trim((string) $option['option_label']);
            $text = pg_product_attribute_value_text($option['attribute_id'], $label);

            return ($text === $label) ? pg_tr_data_text($label, 'text', 'option') : $text;
        }, $options);
        $row['option_label'] = pg_product_several_join($words);

        if (array_intersect_key($marks, $words)) {
            foreach ($words as $id => $word) {
                $words[$id] = ($marks[$id] ?? '') . h($word);
            }

            $row['option_html'] = pg_product_several_join($words);
        }

        $row['sort_order'] = PHP_INT_MAX;
        $plain[] = $row;
    }

    return $plain;
}

/**
 * The attribute rows of products as pg_product_several_fold_rows() takes
 * them, in the order the products' attributes were given.
 *
 * @param int[] $product_ids
 * @return array product id => rows
 */
function pg_product_several_rows($product_ids)
{
    $by_product = array();
    $ids = array_unique(array_filter(array_map('intval', (array) $product_ids)));

    foreach ($ids ? (array) db_items(
        "SELECT pax.product_id, pax.attribute_id, pax.option_id, pax.sort_order, pa.name, pa.label,
                pao.label AS option_label, pao.no_value, pao.sort_order AS option_sort"
            . (pg_product_attribute_kinds_ready() ? ', pao.amount' : '') . (pg_product_attribute_meaning_value_ready() ? ', pao.meaning_value' : '') . "
         FROM products_attributes_xref pax
         INNER JOIN product_attributes pa ON pa.id = pax.attribute_id
         INNER JOIN product_attribute_options pao ON pao.id = pax.option_id
         WHERE pax.product_id IN (" . implode(',', $ids) . ")
         ORDER BY pax.product_id ASC, pax.sort_order ASC, pa.id ASC, pao.sort_order ASC") : array() as $row) {
        $by_product[(int) $row['product_id']][] = $row;
    }

    return $by_product;
}

/**
 * One product's options as "Title: option", a quality once with all
 * of its options ("Fits: A, B, C"); a "nothing selected" option is none.
 *
 * @param array $rows the product's of pg_product_several_rows()
 * @return string[] plain text
 */
function pg_product_option_texts($rows)
{
    $texts = array();

    foreach (pg_product_several_fold_rows($rows) as $row) {
        if (empty($row['no_value'])) {
            $texts[] = pg_product_attribute_choice_text($row['label'], $row['name'], $row['option_label']);
        }
    }

    return $texts;
}

/**
 * One product's options as a product feed takes them: the attribute's title
 * without its closing colon => its option, the options of a quality in one
 * value. Two attributes may have one title: the first, a choice before a
 * quality, keeps it, and the other goes by its name.
 *
 * @param array $rows the product's of pg_product_several_rows()
 * @return array
 */
function pg_product_option_values($rows)
{
    $values = array();
    $keys = array();

    foreach (pg_product_several_fold_rows($rows) as $row) {
        if (empty($row['no_value'])) {
            $id = (int) $row['attribute_id'];
            $title = rtrim(pg_product_attribute_title($row['label'], $row['name']), ': ');
            $key = $keys[$id] ?? (isset($values[$title]) ? rtrim(trim((string) $row['name']), ': ') : $title);

            for ($number = 2; !isset($keys[$id]) && isset($values[$key]); $number++) {
                $key = $title . ' ' . $number;
            }

            $keys[$id] = $key;
            $values[$key] = (string) $row['option_label'];
        }
    }

    return $values;
}

/**
 * One product's qualities as "Fits: A, B, C".
 *
 * @param array $rows the product's of pg_product_several_rows()
 * @return string[] plain text
 */
function pg_product_several_lines_of($rows)
{
    $marked = pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_QUALITY);
    $lines = array();

    foreach (pg_product_several_fold_rows($rows) as $row) {
        if (in_array((int) $row['attribute_id'], $marked, true)) {
            $lines[] = pg_product_attribute_choice_text($row['label'], $row['name'], $row['option_label']);
        }
    }

    return $lines;
}

/**
 * The lines of products that have a dot or a small picture beside a word,
 * found by their plain text. Pure.
 *
 * @param array $by_product pg_product_several_rows()
 * @param array $marks      option id => HTML that stands before its word
 * @return array line of pg_product_several_lines_of() => HTML
 */
function pg_product_several_drawn_lines($by_product, $marks)
{
    $drawn = array();

    foreach ($marks ? $by_product : array() as $rows) {
        foreach (pg_product_several_fold_rows($rows, $marks) as $row) {
            if (isset($row['option_html'])) {
                $drawn[pg_product_attribute_choice_text($row['label'], $row['name'], $row['option_label'])]
                    = h(pg_product_attribute_choice_text($row['label'], $row['name'], '')) . $row['option_html'];
            }
        }
    }

    return $drawn;
}

/**
 * The lines of a classic product page. Of a group's products, what all of
 * them share is printed once; the rest hidden until the attribute system
 * finds the product chosen (software.init_product_attributes()), or, where
 * products are picked from one list, after the product's name. Pure.
 *
 * @param array $lines  product id => its lines
 * @param array $names  product id => the name a shopper reads
 * @param bool  $chosen whether the page has a selector for each attribute
 * @param array $drawn  pg_product_several_drawn_lines()
 * @return string HTML
 */
function pg_product_several_lines_html($lines, $names, $chosen, $drawn = array())
{
    $html_of = function ($line) use ($drawn) {
        return $drawn[$line] ?? h($line);
    };
    $shared = $lines ? reset($lines) : array();

    foreach ($lines as $own) {
        $shared = array_intersect($shared, $own);
    }

    $html = '';

    foreach ($shared as $line) {
        $html .= '<div class="product_quality">' . $html_of($line) . '</div>';
    }

    foreach ($lines as $product_id => $own) {
        foreach (array_diff($own, $shared) as $line) {
            $html .= $chosen
                ? '<div class="product_quality" data-pg-quality-of="' . (int) $product_id . '" hidden>' . $html_of($line) . '</div>'
                : '<div class="product_quality">' . h($names[$product_id] . ' – ') . $html_of($line) . '</div>';
        }
    }

    return ($html === '') ? '' : '<div class="product_qualities" style="margin-bottom: 1em">' . $html . '</div>';
}

/**
 * pg_product_several_lines_html() for the products a classic page shows, ''
 * on a site with no quality.
 *
 * @param array $products each id, name, short_description
 * @param bool  $chosen
 * @return string HTML
 */
function pg_product_several_page_html($products, $chosen)
{
    if (!pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_QUALITY)) {
        return '';
    }

    $rows = pg_product_several_rows(array_column((array) $products, 'id'));
    $lines = array();
    $names = array();

    foreach ((array) $products as $product) {
        $lines[(int) $product['id']] = pg_product_several_lines_of($rows[(int) $product['id']] ?? array());
        $names[(int) $product['id']] = pg_product_store_name($product['short_description'] ?? '', $product['name'] ?? '');
    }

    return pg_product_several_lines_html($lines, $names, $chosen, pg_product_several_drawn_lines($rows, pg_sw_list_product_quality_marks($rows)));
}
