<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The classic product page (get_catalog_detail.php): a shopper's choice drawn
 * by its attribute's kind. The page prints its drop-down as ever; for a kind
 * that is drawn, each option's markup (product_attribute_choice.php) goes out
 * beside its label and assets/js/pg_product_choices.js puts it over the
 * drop-down. With text attributes only, the page prints what it always did.
 * Loaded by that page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_choice.php');

/**
 * The page's attributes, each drawn one marked (drawn) and its options with
 * their markup (look). No query where every attribute is a list.
 *
 * @param array $attributes each id, options (id, label, no_value)
 * @return array
 */
function pg_product_choices_drawn($attributes)
{
    $labels = array();

    foreach ($attributes as $key => $attribute) {
        // A number has its unit in the drop-down.
        foreach ($attribute['options'] as $at => $option) {
            if (empty($option['no_value'])) {
                $attributes[$key]['options'][$at]['label'] = pg_product_attribute_value_text($attribute['id'], (string) $option['label']);
            }
        }

        $labels[(int) $attribute['id']] = array('options' => array_column($attribute['options'], 'label', 'id'));
    }

    return pg_product_choices_marked($attributes, pg_product_attribute_looks($labels));
}

/**
 * The radio of an option belongs to no form: the drop-down is what is sent. Pure
 * but for a picture's version.
 *
 * @param array $attributes each id, options (id, label, no_value)
 * @param array $looks      pg_product_attribute_looks()
 * @return array
 */
function pg_product_choices_marked($attributes, $looks)
{
    foreach ($attributes as $key => $attribute) {
        $look = $looks[(int) $attribute['id']] ?? null;

        if (!$look) {
            continue;
        }

        $attributes[$key]['drawn'] = true;

        foreach ($attribute['options'] as $at => $option) {
            $name = 'pg_choice_' . (int) $attribute['id'];
            $id = $name . '_' . (int) $option['id'];
            $attributes[$key]['options'][$at]['look'] = '<input type="radio" class="pg-attr-input" form="" name="' . $name . '" id="' . $id . '" value="' . (int) $option['id'] . '">'
                . pg_product_attribute_option_label($look['kind'], $option + ($look['options'][(int) $option['id']] ?? array()), $id);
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

    $file = '/assets/js/pg_product_choices.js';

    return pg_product_attribute_option_styles() . '
                            <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . $file . '?v=' . @filemtime(PG_FUNCTIONS_DIR . $file) . '"></script>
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

    return '(window.pg_product_choices || Object)(' . $argument . ', ' . encode_json(lang(array('string' => 'Not available with {var:1}', 'vars' => array('{option}')))) . ')';
}
