<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An option of a product attribute drawn small in the panel: a color as a
 * dot, a swatch as its picture, a button with its label, anything else as its
 * words. The Product Attributes list and the attribute's form draw with it;
 * the form's script draws what is being typed the same way (sample() in
 * init_product_attribute_options(), backend.src.js).
 *
 * Loaded where an option is drawn (require_once), not by functions.php.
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
 * Whether options of a kind are drawn as a thing (a dot, a picture, a
 * button), not as words. Pure.
 *
 * @param string $kind PG_ATTRIBUTE_KIND_…
 * @return bool
 */
function pg_product_attribute_sample_drawn($kind)
{
    return in_array($kind, array(PG_ATTRIBUTE_KIND_COLOR, PG_ATTRIBUTE_KIND_SWATCH, PG_ATTRIBUTE_KIND_BUTTON), true);
}

/**
 * One option as it is drawn (pg_product_attribute_option_drawn()): one that
 * lacks its color or picture is a button with its label. A dot and a picture
 * carry the label as their name.
 *
 * @param string $kind   its attribute's
 * @param array  $option label, color, color2, image_name
 * @param string $unit   the attribute's unit, written after a number
 * @return string HTML
 */
function pg_product_attribute_sample($kind, $option, $unit = '')
{
    $label = (string) ($option['label'] ?? '');
    $drawn = pg_product_attribute_option_drawn($kind, $option);
    $class = 'pg-option-sample pg-option-sample-' . $drawn;

    if ($drawn === PG_ATTRIBUTE_KIND_COLOR) {
        $second = (string) ($option['color2'] ?? '');

        return '<span class="' . $class . '" style="--pg-option-1: #' . h($option['color']) . (($second !== '') ? '; --pg-option-2: #' . h($second) : '') . '" title="' . h($label) . '"><span class="visually-hidden">' . h($label) . '</span></span>';
    }

    if ($drawn === PG_ATTRIBUTE_KIND_SWATCH) {
        return '<span class="' . $class . '" title="' . h($label) . '"><img src="' . h(pg_image_panel_thumb_url(pg_file_page_address($option['image_name']))) . '" alt="" loading="lazy" width="24" height="24"><span class="visually-hidden">' . h($label) . '</span></span>';
    }

    if ($drawn === PG_ATTRIBUTE_KIND_BUTTON) {
        return '<span class="' . $class . '">' . h($label) . '</span>';
    }

    return h(pg_product_attribute_value_text(array('kind' => $drawn, 'unit' => $unit), $label));
}

/**
 * An option's color or picture to stand before its words, which say its name:
 * '' for an option drawn as anything else.
 *
 * @param string $kind
 * @param array  $option label, color, color2, image_name
 * @return string HTML
 */
function pg_product_attribute_dot($kind, $option)
{
    return in_array(pg_product_attribute_option_drawn($kind, $option), array(PG_ATTRIBUTE_KIND_COLOR, PG_ATTRIBUTE_KIND_SWATCH), true)
        ? '<span class="flex-shrink-0" aria-hidden="true">' . pg_product_attribute_sample($kind, $option) . '</span>'
        : '';
}

/**
 * The first options of an attribute, then how many more there are ("+N",
 * their labels its tooltip and kept in the text a list is searched by).
 *
 * @param string $kind
 * @param array  $options rows with label, color, color2, image_name
 * @param string $unit
 * @param int    $first
 * @return string HTML, '' without options
 */
function pg_product_attribute_samples($kind, $options, $unit = '', $first = 5)
{
    $samples = array();

    foreach (array_slice($options, 0, $first) as $option) {
        $samples[] = pg_product_attribute_sample($kind, $option, $unit);
    }

    if (!$samples) {
        return '';
    }

    $rest = implode(', ', array_map(function ($option) use ($kind, $unit) {
        return pg_product_attribute_value_text(array('kind' => $kind, 'unit' => $unit), (string) $option['label']);
    }, array_slice($options, $first)));
    $more = ($rest === '') ? '' : ' <span class="pg-text-meta" title="' . h($rest) . '"><span aria-hidden="true">+' . (count($options) - $first) . '</span><span class="visually-hidden">, ' . h($rest) . '</span></span>';

    return pg_product_attribute_sample_drawn($kind)
        ? '<span class="pg-option-samples">' . implode('<span class="visually-hidden">, </span>', $samples) . $more . '</span>'
        : implode(', ', $samples) . $more;
}

/**
 * A color field: the text box with the hex value is the field, named and
 * posted, and the browser's color box beside it only writes into it when a
 * color is picked, as that box always holds one and cannot say "none". The
 * screen's script joins the two; without it the text box works alone.
 *
 * @param string $name    the text box's name
 * @param string $label   plain text, its name for a screen reader
 * @param string $value   six hex digits, '' for none
 * @param string $classes further classes of the text box, a script's hook
 * @return string HTML
 */
function pg_product_attribute_color_field($name, $label, $value = '', $classes = '')
{
    $hex = ($value === '') ? '' : '#' . $value;

    return '<span class="pg-color-field">'
        . '<input type="color" class="form-control form-control-color pg-color-box" value="' . h(($hex === '') ? '#ffffff' : $hex) . '" aria-label="' . h($label . ': ' . lang('Pick a colour')) . '" title="' . h(lang('Pick a colour')) . '">'
        . '<input type="text" class="pg-input pg-color-hex' . (($classes === '') ? '' : ' ' . h($classes)) . '" name="' . h($name) . '" value="' . h($hex) . '" maxlength="7" size="8" dir="ltr" spellcheck="false" autocomplete="off" placeholder="#RRGGBB" aria-label="' . h($label) . '">'
        . '</span>';
}
