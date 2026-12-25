<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The classic product page (get_catalog_detail.php): a shopper's choice drawn
 * by its attribute's kind. The page prints its drop-down as ever; for a kind
 * that is drawn, each option's markup goes out beside its label and
 * assets/js/pg_product_choices.js puts it over the drop-down. With text
 * attributes only, the page prints what it always did. Loaded by that page.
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
 * Whether the options of an attribute are drawn, not listed.
 *
 * @param int $attribute_id
 * @return bool
 */
function pg_product_choice_is_drawn($attribute_id)
{
    return in_array(
        pg_product_attribute_setting($attribute_id)['kind'],
        array(PG_ATTRIBUTE_KIND_COLOR, PG_ATTRIBUTE_KIND_SWATCH, PG_ATTRIBUTE_KIND_BUTTON),
        true
    );
}

/**
 * The further columns of product_attribute_options that drawing an
 * attribute's options takes, '' for one that is listed.
 *
 * @param int $attribute_id
 * @return string SQL
 */
function pg_product_choice_columns($attribute_id)
{
    return pg_product_choice_is_drawn($attribute_id) ? ', color, color2, image_name' : '';
}

/**
 * The page's attributes with each drawn one marked (drawn) and its options'
 * markup (look) in place of their colors and pictures.
 *
 * @param array $attributes each id, options (rows of product_attribute_options)
 * @return array
 */
function pg_product_choices_drawn($attributes)
{
    foreach ($attributes as $key => $attribute) {
        if (!pg_product_choice_is_drawn($attribute['id'])) {
            continue;
        }

        $kind = pg_product_attribute_setting($attribute['id'])['kind'];
        $attributes[$key]['drawn'] = true;

        foreach ($attribute['options'] as $at => $option) {
            $look = pg_product_choice_look($kind, $option);
            unset($option['color'], $option['color2'], $option['image_name']);
            $attributes[$key]['options'][$at] = $option + array('look' => $look);
        }
    }

    return $attributes;
}

/**
 * What the page loads before the call of software.init_product_attributes().
 *
 * @param array $attributes pg_product_choices_drawn()
 * @return string HTML, '' where nothing is drawn
 */
function pg_product_choices_script($attributes)
{
    if (!array_filter(array_column($attributes, 'drawn'))) {
        return '';
    }

    $address = function ($file) {
        return h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . $file . '?v=' . @filemtime(PG_FUNCTIONS_DIR . $file));
    };

    return '<link rel="stylesheet" href="' . $address('/assets/css/pg_product_choices.css') . '">
                            <script src="' . $address('/assets/js/pg_product_choices.js') . '"></script>
                            ';
}

/**
 * The argument of software.init_product_attributes(): as it is where nothing
 * is drawn, else through the script that draws. A page that could not load
 * that script keeps its drop-downs.
 *
 * @param array  $attributes pg_product_choices_drawn()
 * @param string $argument   JavaScript, an object
 * @return string JavaScript
 */
function pg_product_choices_call($attributes, $argument)
{
    if (!array_filter(array_column($attributes, 'drawn'))) {
        return $argument;
    }

    return '(window.pg_product_choices || Object)(' . $argument . ', ' . encode_json(lang('Not available with {option}')) . ')';
}

/**
 * The lines of the color and swatch qualities with each option's dot or
 * picture before its word. Asks the database only where a product has one.
 *
 * @param array $rows pg_product_several_rows()
 * @return array line of pg_product_several_lines_of() => HTML
 */
function pg_product_choices_quality_lines($rows)
{
    $qualities = array();

    foreach (pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_QUALITY) as $attribute_id) {
        $kind = pg_product_attribute_setting($attribute_id)['kind'];

        if (($kind === PG_ATTRIBUTE_KIND_COLOR) || ($kind === PG_ATTRIBUTE_KIND_SWATCH)) {
            $qualities[(int) $attribute_id] = $kind;
        }
    }

    $by_product = array();
    $ids = array();

    foreach ($qualities ? $rows : array() as $product_id => $own) {
        foreach ($own as $row) {
            if (isset($qualities[(int) $row['attribute_id']]) && empty($row['no_value']) && (trim((string) $row['option_label']) !== '')) {
                $by_product[$product_id][(int) $row['attribute_id']][(int) $row['option_id']] = $row;
                $ids[(int) $row['option_id']] = (int) $row['option_id'];
            }
        }
    }

    $looks = $ids ? db_items("SELECT id, label, color, color2, image_name FROM product_attribute_options WHERE id IN (" . implode(',', $ids) . ")") : array();

    return $looks ? pg_product_choices_quality_lines_of($by_product, $qualities, array_column($looks, null, 'id')) : array();
}

/**
 * @param array $by_product product id => attribute id => option id => its row
 * @param array $qualities  attribute id => kind
 * @param array $looks      option id => its color, color2, image_name
 * @return array line => HTML
 */
function pg_product_choices_quality_lines_of($by_product, $qualities, $looks)
{
    $lines = array();

    foreach ($by_product as $attributes) {
        foreach ($attributes as $attribute_id => $options) {
            $words = array();
            $marked = array();
            $row = reset($options);
            $title = pg_tr_data_text(pg_product_attribute_title($row['label'], $row['name']), 'text', 'option');

            foreach (pg_product_several_in_order($options) as $option_id => $option) {
                $word = pg_tr_data_text(trim((string) $option['option_label']), 'text', 'option');
                $look = $looks[$option_id] ?? array();
                $mark = (pg_product_attribute_option_drawn($qualities[$attribute_id], $look) === $qualities[$attribute_id])
                    ? '<span class="pg-quality-mark" aria-hidden="true">' . pg_product_choice_look($qualities[$attribute_id], $look) . '</span>'
                    : '';
                $words[] = $word;
                $marked[] = $mark . h($word);
            }

            $line = pg_product_attribute_choice_text($title, '', pg_product_several_join($words));
            $lines[$line] = h(pg_product_attribute_choice_text($title, '', '')) . pg_product_several_join($marked);
        }
    }

    return $lines;
}

/**
 * TODO: a stand-in with plain inline styles, to be replaced by the drawing
 * function the designed product page shares (product_attribute_choice.php).
 *
 * @param string $kind
 * @param array  $option a product_attribute_options row
 * @return string HTML
 */
function pg_product_choice_look($kind, $option)
{
    $drawn = pg_product_attribute_option_drawn($kind, $option);
    if ($drawn === 'color') return '<span class="tmp-dot" style="display:inline-block;width:2rem;height:2rem;border-radius:50%;background:linear-gradient(90deg,#' . $option['color'] . ' 50%,#' . ($option['color2'] ?: $option['color']) . ' 50%)"></span>';
    if ($drawn === 'swatch') return '<img alt="" width="40" height="40" src="' . h(pg_product_picture_url($option['image_name'], PATH)) . '">';
    return '<span style="border:1px solid;padding:.4em .8em;display:inline-block">' . h($option['label']) . '</span>';
}
