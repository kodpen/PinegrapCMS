<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How a shop page draws the options of a product attribute by its kind
 * (product_attribute_kinds.php): a color as a dot, a swatch as a small
 * picture, the rest as a button with the option's label. The designed and the
 * classic product page draw an option with the one function here, and its
 * styles are beside it. Loaded where it is used, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds.php');

/**
 * Whether the options of a kind are drawn here, as a row of labels a shopper
 * presses; the other kinds stay the list the page always had. Pure.
 *
 * @param string $kind PG_ATTRIBUTE_KIND_…
 * @return bool
 */
function pg_product_attribute_kind_pressed($kind)
{
    return in_array($kind, array(PG_ATTRIBUTE_KIND_COLOR, PG_ATTRIBUTE_KIND_SWATCH, PG_ATTRIBUTE_KIND_BUTTON), true);
}

/**
 * The dot of a color or the small picture of a swatch, hidden from screen
 * readers: the option's label always stands with it. A second color fills the
 * dot's other half. Pure but for the picture's version.
 *
 * @param string      $kind   PG_ATTRIBUTE_KIND_…
 * @param array       $option a product_attribute_options row
 * @param string|null $base   the site's root for the picture, PATH when not given
 * @param bool        $beside a mark beside its word in a text: as high as a letter, with
 *                            its styles on it, since a list is also drawn where the page
 *                            has no styles of the options (a variant's list by itself)
 * @return string HTML, '' when the option is drawn by its label alone
 */
function pg_product_attribute_option_mark($kind, $option, $base = null, $beside = false)
{
    $drawn = pg_product_attribute_option_drawn($kind, $option);
    $style = $beside ? 'display:inline-block;width:1em;height:1em;margin-inline-end:.35em;border-radius:50%;object-fit:cover;vertical-align:-.125em;box-shadow:0 0 0 1px rgba(128,128,128,.6)' : '';

    if ($drawn === PG_ATTRIBUTE_KIND_COLOR) {
        $color = (string) $option['color'];
        $second = (string) ($option['color2'] ?? '');

        if (!preg_match('/^[0-9a-f]{6}\z/i', $color)) {
            return '';
        }

        $fill = preg_match('/^[0-9a-f]{6}\z/i', $second)
            ? 'linear-gradient(135deg,#' . $color . ' 50%,#' . $second . ' 50%)'
            : '#' . $color;

        return '<span class="pg-attr-mark" style="background:' . $fill . ($beside ? ';' . $style : '') . '" aria-hidden="true"></span>';
    }

    if ($drawn === PG_ATTRIBUTE_KIND_SWATCH) {
        $address = pg_file_page_address($option['image_name'], $base);

        return ($address === '') ? '' : '<img class="pg-attr-mark" src="' . h($address) . '" alt="" ' . ($beside ? 'width="16" height="16" style="' . $style . '"' : 'width="44" height="44"') . ' loading="lazy">';
    }

    return '';
}

/**
 * One option of a shopper's choice as the label of its radio, which stands
 * right before it with the class pg-attr-input. An option without the color
 * or the picture its kind needs is a button with its label. A dot and a
 * swatch carry the label as hidden text, the radio's name, and as a tooltip.
 *
 * @param string      $kind   PG_ATTRIBUTE_KIND_…
 * @param array       $option a product_attribute_options row: label, color, color2, image_name
 * @param string      $for    the radio's id
 * @param string      $class  classes added to the label
 * @param string|null $base   the site's root for the picture, PATH when not given
 * @return string HTML
 */
function pg_product_attribute_option_label($kind, $option, $for, $class = '', $base = null)
{
    $mark = pg_product_attribute_option_mark($kind, $option, $base);
    $label = (string) ($option['label'] ?? '');
    $look = ($mark === '') ? PG_ATTRIBUTE_KIND_BUTTON : $kind;

    return '<label class="pg-attr-option pg-attr-' . $look . (($class === '') ? '' : ' ' . h($class)) . '" for="' . h($for) . '"'
        . (($mark === '') ? '' : ' title="' . h($label) . '"') . '>' . $mark
        . '<span class="pg-attr-name">' . h($label) . '</span></label>';
}

/**
 * Option rows without the pictures not every visitor can open: one would be
 * drawn broken, with no word beside it. An address on another site stays. Pure.
 *
 * @param array $rows option rows with their image_name
 * @param array $open pg_product_pictures_open()
 * @return array the rows, image_name '' where the picture is not open
 */
function pg_product_attribute_open_pictures($rows, $open)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures.php');

    foreach ($rows as $index => $row) {
        $name = trim((string) $row['image_name']);

        if (!pg_product_picture_is_address($name) && !isset($open[mb_strtolower($name, 'UTF-8')])) {
            $rows[$index]['image_name'] = '';
        }
    }

    return $rows;
}

/**
 * What the options of a product's attributes are drawn with, for those of a
 * kind drawn here: one query by the options' ids, and one more where a swatch
 * has a picture, whose file may be deleted or in a folder not every visitor
 * may open (it is then a button). No query where every attribute is a list.
 *
 * @param array $attributes attribute id => array('options' => array(option id => label))
 * @return array attribute id => array('kind' => PG_ATTRIBUTE_KIND_…, 'options' => option id => row); without the others
 */
function pg_product_attribute_looks($attributes)
{
    $looks = array();
    $ids = array();

    foreach ((array) $attributes as $attribute_id => $attribute) {
        $kind = pg_product_attribute_setting($attribute_id)['kind'];

        if (pg_product_attribute_kind_pressed($kind)) {
            $looks[(int) $attribute_id] = array('kind' => $kind, 'options' => array());

            if ($kind !== PG_ATTRIBUTE_KIND_BUTTON) {
                $ids = array_merge($ids, array_map('intval', array_keys((array) $attribute['options'])));
            }
        }
    }

    if (!$ids) {
        return $looks;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures.php');

    $rows = (array) db_items("SELECT id, product_attribute_id, color, color2, image_name
        FROM product_attribute_options WHERE id IN (" . implode(',', array_unique($ids)) . ")");

    $names = array();

    foreach ($rows as $index => $row) {
        $name = trim((string) $row['image_name']);
        $swatch = ($looks[(int) $row['product_attribute_id']]['kind'] === PG_ATTRIBUTE_KIND_SWATCH);
        $rows[$index]['image_name'] = $swatch ? $name : '';

        if ($swatch && ($name !== '') && !pg_product_picture_is_address($name)) {
            $names[$index] = $name;
        }
    }

    foreach (pg_product_attribute_open_pictures($rows, $names ? pg_product_pictures_open($names) : array()) as $row) {
        $looks[(int) $row['product_attribute_id']]['options'][(int) $row['id']] = $row;
    }

    return $looks;
}

/**
 * The styles of the options, for a page that draws one. Lines and rings take
 * the text's own color, so a dark design needs nothing of its own. The radio
 * is out of sight, not gone: the keyboard moves through it. Sizes are in px,
 * as a theme may set the root's font to 10px, where a rem would be too small.
 *
 * pg-attr-options holds the options, pg-attr-chosen is the chosen option's
 * name beside the title, pg-attr-closed an option that cannot be chosen.
 *
 * @return string <style> element
 */
function pg_product_attribute_option_styles()
{
    return '<style>'
        . '.pg-attr-options{position:relative;display:flex;flex-wrap:wrap;align-items:center;gap:12px;padding:4px}'
        . '.pg-attr-input{position:absolute;opacity:0;width:1px;height:1px;margin:0;pointer-events:none}'
        . '.pg-attr-option{position:relative;display:inline-flex;align-items:center;justify-content:center;max-width:100%;margin:0;cursor:pointer;outline:0 solid currentColor;outline-offset:2px}'
        . '.pg-attr-button{min-width:44px;min-height:40px;padding:4px 12px;border:1px solid;border-color:color-mix(in srgb,currentColor 50%,transparent);border-radius:6px;overflow-wrap:anywhere}'
        . '.pg-attr-color,.pg-attr-color .pg-attr-mark{width:36px;height:36px;border-radius:50%}'
        . '.pg-attr-swatch,.pg-attr-swatch .pg-attr-mark{width:44px;height:44px;border-radius:6px;object-fit:cover}'
        . '.pg-attr-option .pg-attr-mark{display:block;flex:none;box-shadow:0 0 0 1px color-mix(in srgb,currentColor 50%,transparent);forced-color-adjust:none}'
        . '.pg-attr-color .pg-attr-name,.pg-attr-swatch .pg-attr-name,.pg-attr-why{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}'
        . '.pg-attr-input:checked+.pg-attr-option{outline-width:2px}'
        . '.pg-attr-input:focus-visible+.pg-attr-option{outline-width:2px;box-shadow:0 0 0 7px color-mix(in srgb,currentColor 35%,transparent)}'
        . 'a.pg-attr-option{color:inherit;text-decoration:none}'
        . '.pg-attr-option[aria-checked=true]{outline-width:2px}'
        . 'a.pg-attr-option:focus-visible{outline-width:2px;box-shadow:0 0 0 7px color-mix(in srgb,currentColor 35%,transparent)}'
        . '.pg-attr-option.pg-attr-closed{cursor:not-allowed}'
        . '.pg-attr-closed .pg-attr-mark{opacity:.4}'
        . '.pg-attr-button.pg-attr-closed .pg-attr-name{opacity:.65}'
        . '.pg-attr-option.pg-attr-closed::after{content:"";position:absolute;inset:0;border-radius:inherit;background:linear-gradient(to top right,transparent calc(50% - 1px),currentColor calc(50% - 1px),currentColor calc(50% + 1px),transparent calc(50% + 1px))}'
        // A contrast theme drops the closed option's line, a fill, and the
        // keyboard's ring, a shadow: both are drawn in the system's colours.
        . '@media (forced-colors:active){.pg-attr-option.pg-attr-closed::after{forced-color-adjust:none;background:linear-gradient(to top right,transparent calc(50% - 1px),CanvasText calc(50% - 1px),CanvasText calc(50% + 1px),transparent calc(50% + 1px))}'
        . '.pg-attr-input:focus-visible+.pg-attr-option,a.pg-attr-option:focus-visible{outline:4px double Highlight}}'
        . '.pg-attr-chosen::before{content:" ";white-space:pre}'
        . '.pg-attr-colon:not(:empty)::before{content:": "}'
        . '</style>';
}

/**
 * What the designer's canvas draws its sample choice with: the pressed kinds
 * the shop's choices have, and the styles. Empty in a shop whose choices are
 * all lists, where the canvas draws lists as the page does. The filters are
 * the kinds the Catalog List filters by a range or a tick.
 *
 * @return array kinds (PG_ATTRIBUTE_KIND_… => true) and styles, filters (the
 *               same) and filter_styles, or none
 */
function pg_product_attribute_canvas_sample()
{
    $kinds = array();

    foreach (pg_product_attribute_settings() as $setting) {
        if (($setting['role'] === PG_ATTRIBUTE_ROLE_CHOICE) && pg_product_attribute_kind_pressed($setting['kind'])) {
            $kinds[$setting['kind']] = true;
        }
    }

    $sample = $kinds ? array('kinds' => $kinds, 'styles' => pg_product_attribute_option_styles()) : array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_list_range.php');
    $filters = array_fill_keys(pg_catalog_range_kinds(), true);

    return $sample + ($filters ? array('filters' => $filters, 'filter_styles' => pg_catalog_range_styles()) : array());
}
