<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pure parts of one Theme Designer module (get_theme_designer_module.php):
 * which area, object (row and column, ad region or menu region) and module a
 * module id names, the stored length values split into amount and unit, and
 * the full set of properties a module form reads.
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

/**
 * The area, object and module a Theme Designer module id names, or null for
 * an id with a character no module id has. Module ids are built from area
 * names, r<row>c<col> objects and ad or menu region names, which take only
 * English letters, numbers, dashes and underscores (pg_tag_name_error()).
 *
 * The region name is cut off by its length, not replaced, so a region whose
 * name is also part of a module id (a menu region called "menu") keeps its
 * module.
 *
 * @param string $module_id
 * @return array|null array('area' => ..., 'object' => ..., 'module' => ...)
 */
function pg_theme_designer_module_parse($module_id)
{
    $module_id = (string) $module_id;

    if (preg_match('/[^A-Za-z0-9_-]/', $module_id) === 1) {
        return null;
    }

    $area = '';

    if (preg_match('/site_wide|site_border|site_top|site_header|area_border|area_header|page_border|page_wrapper|page_header|page_content_left|page_content_right|page_content|sidebar|page_footer|area_footer|site_footer_border|site_footer|ad_region|menu_region/i', $module_id, $matches) === 1) {
        $area = $matches[0];
    }

    $object = 'base_object';
    $module = $module_id;

    if (($area == 'ad_region') && (preg_match('/^ad_region_(.*?)_(?:ad_region_layout|ad_region_background_borders_and_spacing|ad_region_menu|ad_region_menu_item|ad_region_menu_item_hover|ad_region_previous_and_next_buttons|background_borders_and_spacing|text|headings_general|heading_[1-6]|paragraph|links|links_hover|image_primary|image_secondary)$/i', $module_id, $matches) === 1)) {
        $object = $matches[1];
        $module = (string) substr($module_id, strlen('ad_region_' . $object));

    } elseif (($area == 'menu_region') && (preg_match('/^menu_region_(.*?)_(?:menu_region_layout|menu_region_background_borders_and_spacing|menu_region_menu_item|menu_region_menu_item_hover|menu_region_submenu_background_borders_and_spacing|menu_region_submenu_menu_item|menu_region_submenu_menu_item_hover)$/i', $module_id, $matches) === 1)) {
        $object = $matches[1];
        $module = (string) substr($module_id, strlen('menu_region_' . $object));

    } elseif (preg_match('/.*?_(r\d*c\d*)_*?/i', $module_id, $matches) === 1) {
        $object = $matches[1];
        $module = preg_replace('/' . preg_quote($area . '_' . $object, '/') . '/i', '', $module_id);

    } elseif (($area != '') && ($area != 'site_wide')) {
        $module = preg_replace('/' . preg_quote($area, '/') . '/i', '', $module_id);
    }

    return array('area' => $area, 'object' => $object, 'module' => $module);
}

/**
 * A stored length (12px, 1.5em, 100%) split into the amount and the unit the
 * module's two fields show. The amount is matched as text, never as a
 * pattern, so a value with a pattern character in it ("1(", "50/2") still
 * splits instead of failing with a PCRE warning.
 *
 * @param string $value
 * @return array array(amount, unit)
 */
function pg_theme_designer_split_length($value)
{
    $value = (string) $value;

    if ($value === '') {
        return array('', '');
    }

    $amount = (string) preg_replace('/(.*?)\%|px|em/i', '$1', $value);
    $unit = ($amount === '') ? $value : str_ireplace($amount, '', $value);

    return array($amount, $unit);
}

/**
 * The module's properties with every property a module form reads present:
 * only properties with a value are stored, so a module never saved, or saved
 * with some fields blank, lacked keys and each field logged an "Undefined
 * array key" warning.
 *
 * @param array $properties property => value
 * @return array
 */
function pg_theme_designer_module_properties($properties)
{
    static $names = array(
        'advanced_styling', 'background_color', 'background_horizontal_position', 'background_image',
        'background_repeat', 'background_type', 'background_vertical_position', 'border_color',
        'border_position', 'border_size', 'border_style', 'borders_toggle', 'font_color', 'font_family',
        'font_size', 'font_style', 'font_weight', 'height', 'line_height', 'margin_bottom', 'margin_left',
        'margin_right', 'margin_top', 'menu_orientation', 'padding_bottom', 'padding_left', 'padding_right',
        'padding_top', 'position', 'pre_styling', 'previous_and_next_buttons_horizontal_offset',
        'previous_and_next_buttons_toggle', 'previous_and_next_buttons_vertical_offset', 'primary_color',
        'rounded_corner_bottom_left', 'rounded_corner_bottom_right', 'rounded_corner_top_left',
        'rounded_corner_top_right', 'rounded_corners_toggle', 'secondary_color', 'shadow_blur_radius',
        'shadow_color', 'shadow_horizontal_offset', 'shadow_vertical_offset', 'shadows_toggle',
        'text_decoration', 'width',
    );

    $properties = is_array($properties) ? $properties : array();

    foreach ($names as $name) {
        if (!array_key_exists($name, $properties) || ($properties[$name] === null)) {
            $properties[$name] = '';
        }
    }

    return $properties;
}
