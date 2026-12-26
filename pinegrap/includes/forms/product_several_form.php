<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ticks of Create and Edit Product for the attributes marked "A product
 * can have several of these": a list for each, with a search and the chosen
 * options as tags once it is long. On Create Product a quality of one option
 * has such a list too, of radio buttons: the attribute cards there make
 * variants. Plain posted fields, read by
 * pg_product_several_posted(); assets/js/product_several.js adds the search,
 * the tags and "Add Option".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** A list with more options than this has a search over it and tags. */
define('PG_PRODUCT_SEVERAL_SHORT', 12);

/**
 * One option's row.
 *
 * @param array $option  id ('' for the row that chooses none), label, and
 *                       color, color2, image_name where the site has them
 * @param bool  $ticked
 * @param array $setting its attribute's pg_product_attribute_setting()
 * @param int   $single  the attribute's id where one option is chosen, else 0
 * @return string
 */
function pg_product_several_option_html($option, $ticked, $setting, $single = 0)
{
    $unit = (($option['id'] !== '') && ($setting['kind'] === PG_ATTRIBUTE_KIND_NUMBER) && ($setting['unit'] !== '')) ? ' ' . $setting['unit'] : '';

    return '<li><label class="pg-several-option"><input ' . (($single > 0) ? 'type="radio" class="radio" name="several_options[' . $single . ']"' : 'type="checkbox" class="pg-checkbox" name="several_options[]"')
        . ' value="' . (($option['id'] === '') ? '' : (int) $option['id']) . '"' . ($ticked ? ' checked' : '') . ' /><span>' . h($option['label'] . $unit) . '</span>' . pg_product_attribute_dot($setting['kind'], $option) . '</label></li>';
}

/**
 * The lists of every marked attribute that has options, and what the save
 * needs to know: the attributes drawn here and the options the product had.
 *
 * @param array $attributes pg_pb_attributes()
 * @param int[] $selected   the product's options, of any attribute
 * @param bool  $qualities  the qualities of one option too: Create Product
 * @return string
 */
function pg_product_several_fields_html($attributes, $selected, $qualities = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_sample.php');

    $selected = array_map('intval', (array) $selected);
    $several = pg_product_attribute_marked_ids();
    $marked = array_filter(array_intersect_key((array) $attributes, array_flip($qualities ? pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_QUALITY) : $several)), function ($attribute) {
        return !empty($attribute['options']);
    });
    $output = '';

    foreach ($marked as $attribute) {
        $id = (int) $attribute['id'];
        $name = (string) $attribute['name'];
        $long = count($attribute['options']) > PG_PRODUCT_SEVERAL_SHORT;
        $setting = pg_product_attribute_setting($id);
        $single = in_array($id, $several, true) ? 0 : $id;
        $rows = '';
        $count = 0;

        foreach ($attribute['options'] as $option) {
            $ticked = in_array((int) $option['id'], $selected, true);
            $count += $ticked ? 1 : 0;
            $rows .= pg_product_several_option_html($option, $ticked, $setting, $single);
        }

        if ($single > 0) {
            $rows = pg_product_several_option_html(array('id' => '', 'label' => lang('None')), $count === 0, $setting, $single) . $rows;
        }

        $search = h(lang(array('string' => 'Search the options of {var:1}', 'vars' => array($name))));
        $add = h(lang(array('string' => 'New option for {var:1}', 'vars' => array($name))));

        $output .= '
            <div class="card mb-3" role="' . (($single > 0) ? 'radiogroup' : 'group') . '" aria-labelledby="pg_several_' . $id . '" data-pg-several="' . $id . '"
                data-remove="' . h(lang(array('string' => 'Remove {var:1}', 'vars' => array('{name}')))) . '"
                data-more="' . h(lang(array('string' => '{var:1} more', 'vars' => array('{n}')))) . '"
                data-none="' . h(lang('No option matches your search.')) . '"
                data-none-chosen="' . h(lang('No option is ticked yet.')) . '">
                <div class="card-body py-3 px-5">
                    <div class="pg-group-pick-head mb-3">
                        <div class="fw-semibold text-break" id="pg_several_' . $id . '">' . h($name) . '</div>
                        ' . ($long ? '<div class="pg-group-pick-bar">
                            <label class="pg-input pg-input-sm pg-group-pick-search"><i class="bi bi-search" aria-hidden="true"></i><input type="search" placeholder="' . h(lang('Search options')) . '" aria-label="' . $search . '" autocomplete="off" data-pg-several-search /></label>
                            <div class="pg-seg" role="group" aria-label="' . h(lang('Which options to show')) . '">
                                <button type="button" class="pg-seg-item" aria-pressed="true" data-pg-several-view="all">' . h(lang('All')) . '</button>
                                <button type="button" class="pg-seg-item" aria-pressed="false" data-pg-several-view="chosen">' . h(lang('Chosen')) . ' <em class="pg-seg-count" data-pg-several-count>' . $count . '</em></button>
                            </div>
                        </div>
                        <div class="ws-bar-tags pg-group-pick-tags" role="list" aria-label="' . h(lang('Chosen options')) . '" data-pg-several-tags hidden></div>' : '') . '
                    </div>
                    <ul class="pg-several-list">' . $rows . '</ul>
                    <p class="pg-text-2 mb-0" role="status" data-pg-several-empty></p>
                    <div class="pg-group-pick-bar mt-3">
                        <label class="pg-input pg-input-sm pg-group-pick-search"><input type="text" maxlength="255" placeholder="' . h(lang('New option')) . '" aria-label="' . $add . '" autocomplete="off" data-pg-several-new /></label>
                        <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-several-add>' . h(lang('Add Option')) . '</button>
                    </div>
                </div>
            </div>';
    }

    if ($output !== '') {
        $output = '
            <div class="mt-5">
                <p class="pg-text-2 mb-3">' . h(lang('Tick everything that applies to this product. Shoppers read these on the product page and can filter by them; they do not choose by them.')
            . (array_diff(array_keys($marked), $several) ? ' ' . lang('Where only one can be chosen, a product has one of these.') : '')) . '</p>' . $output . '
            </div>
            <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/product_several.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/product_several.js') . '" defer></script>';
    }

    return $output . '
        <input type="hidden" name="several_shown" value="' . h(implode(',', array_keys($marked))) . '" />
        <input type="hidden" name="several_were" value="' . h(implode(',', $selected)) . '" />';
}
