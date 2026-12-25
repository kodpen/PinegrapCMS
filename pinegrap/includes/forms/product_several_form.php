<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ticks of Create and Edit Product for the attributes marked "A product
 * can have several of these": a list for each, with a search and the chosen
 * options as tags once it is long. Plain posted check boxes, read by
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
 * @param array $option id, label
 * @param bool  $ticked
 * @return string
 */
function pg_product_several_option_html($option, $ticked)
{
    return '<li><label class="pg-several-option"><input type="checkbox" class="pg-checkbox" name="several_options[]" value="' . (int) $option['id'] . '"' . ($ticked ? ' checked' : '') . ' /><span>' . h($option['label']) . '</span></label></li>';
}

/**
 * The lists of every marked attribute that has options, and what the save
 * needs to know: the attributes drawn here and the options the product had.
 *
 * @param array $attributes pg_pb_attributes()
 * @param int[] $selected   the product's options, of any attribute
 * @return string
 */
function pg_product_several_fields_html($attributes, $selected)
{
    $selected = array_map('intval', (array) $selected);
    $marked = array_filter(array_intersect_key((array) $attributes, array_flip(pg_product_attribute_several_ids())), function ($attribute) {
        return !empty($attribute['options']);
    });
    $output = '';

    foreach ($marked as $attribute) {
        $id = (int) $attribute['id'];
        $name = (string) $attribute['name'];
        $long = count($attribute['options']) > PG_PRODUCT_SEVERAL_SHORT;
        $rows = '';
        $count = 0;

        foreach ($attribute['options'] as $option) {
            $ticked = in_array((int) $option['id'], $selected, true);
            $count += $ticked ? 1 : 0;
            $rows .= pg_product_several_option_html($option, $ticked);
        }

        $search = h(lang(array('string' => 'Search the options of {var:1}', 'vars' => array($name))));
        $add = h(lang(array('string' => 'New option for {var:1}', 'vars' => array($name))));

        $output .= '
            <div class="card mb-3" role="group" aria-labelledby="pg_several_' . $id . '" data-pg-several="' . $id . '"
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
                <p class="pg-text-2 mb-3">' . h(lang('Tick everything that applies to this product. Shoppers read these on the product page and can filter by them; they do not choose by them.')) . '</p>' . $output . '
            </div>
            <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/product_several.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/product_several.js') . '" defer></script>';
    }

    return $output . '
        <input type="hidden" name="several_shown" value="' . h(implode(',', array_keys($marked))) . '" />
        <input type="hidden" name="several_were" value="' . h(implode(',', $selected)) . '" />';
}
