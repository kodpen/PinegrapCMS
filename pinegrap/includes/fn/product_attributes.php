<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An attribute's shown title (product_attributes): the label the customer
 * sees, or the name when the attribute has no label. Every reader that
 * prints an attribute takes its title from here; the API keeps giving the
 * stored label.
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
 * The title an attribute is shown by: its label, or its name when the label
 * is empty or spaces only. A closing colon of the label stays, because the
 * catalogue layouts print the label before the pick list as it is.
 *
 * @param string|null $label product_attributes.label
 * @param string|null $name  product_attributes.name
 * @return string the trimmed title, '' when both are empty
 */
function pg_product_attribute_title($label, $name)
{
    $label = trim((string) $label);

    return ($label !== '') ? $label : trim((string) $name);
}

/**
 * The title where it stands without the option after it (a switch, a tick, a
 * chip): in the page's language and without its closing colon. It is
 * translated before the cut, as the translation belongs to the stored title
 * ("Color:") and "Color" alone has none.
 *
 * @param string $title pg_product_attribute_title()
 * @return string
 */
function pg_product_attribute_title_alone($title)
{
    return rtrim((string) pg_tr_data_text($title, 'text', 'option'), ': ');
}

/**
 * One chosen option as "Title: option" for a list that prints the title
 * before the option (the packing list, the pick list). The title's closing
 * colon and spaces are cut, so a label saved as "Color:" does not print
 * "Color:: Green". Without a title the option stands alone.
 *
 * @param string|null $label  product_attributes.label
 * @param string|null $name   product_attributes.name
 * @param string|null $choice product_attribute_options.label
 * @return string
 */
function pg_product_attribute_choice_text($label, $name, $choice)
{
    $title = rtrim(pg_product_attribute_title($label, $name), ': ');

    return (($title !== '') ? $title . ': ' : '') . (string) $choice;
}
