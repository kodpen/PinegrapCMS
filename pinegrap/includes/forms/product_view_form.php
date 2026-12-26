<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The slots of Edit Product for the attributes that are a way to look at the
 * product: one an option, with the product's picture that shows it and the
 * button that chooses one. The rows are the "Value rows" of the Design
 * examples screen. Read by pg_product_view_posted();
 * assets/js/product_view_pictures.js opens the choice and follows the
 * Pictures card.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_view_pictures.php');

/**
 * One option's slot.
 *
 * @param array  $option  id, label
 * @param string $picture the bound picture, '' for none
 * @param bool   $gone    its file was deleted
 * @return string
 */
function pg_product_view_slot_html($option, $picture, $gone)
{
    $id = (int) $option['id'];
    $name = (string) $option['label'];
    $button = ($picture === '') ? lang('Choose a picture') : lang('Change');

    // An empty slot and a picture whose file was deleted show the icon.
    $thumb = (($picture === '') || $gone)
        ? '<i class="bi bi-image" aria-hidden="true"></i>'
        : '<img class="pg-pic-img" src="' . h((pg_product_picture_outside($picture) !== '') ? pg_product_picture_url($picture, OUTPUT_PATH) : pg_image_panel_thumb_url(pg_product_picture_url($picture, OUTPUT_PATH))) . '" alt="" draggable="false" loading="lazy" />';

    return '
                    <div class="pg-value-row" data-pg-view-slot="' . $id . '" data-pg-view-name="' . h($name) . '">
                        <span class="pg-pics-vt d-flex align-items-center justify-content-center fg-3">' . $thumb . '</span>
                        <span class="pg-value-row-text"><span class="pg-value-row-name text-break">' . h($name) . '</span><span class="pg-value-row-line text-break" data-pg-view-file>' . h(($picture === '') ? lang('No picture chosen') : basename($picture)) . '</span></span>
                        <button type="button" class="pg-button pg-button-quiet pg-button-sm" aria-haspopup="dialog" aria-expanded="false" aria-label="' . h($button . ': ' . $name) . '" data-pg-view-choose>' . h($button) . '</button>
                        <input type="hidden" name="view_pictures[' . $id . ']" value="' . h($picture) . '" />
                        <input type="hidden" name="view_were[' . $id . ']" value="' . h($picture) . '" />
                    </div>';
}

/**
 * The slots of every view that has options, '' without one.
 *
 * @param array    $attributes pg_pb_attributes()
 * @param array    $bound      option id => the picture stored for it
 * @param string[] $images     the product's pictures
 * @return string
 */
function pg_product_view_fields_html($attributes, $bound, $images)
{
    $views = array_filter(array_intersect_key((array) $attributes, array_flip(pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_VIEW))), function ($attribute) {
        return !empty($attribute['options']);
    });

    if (!$views) {
        return '';
    }

    // A picture the product has no more leaves its slot; the files are asked
    // for once.
    $slots = array();

    foreach ($bound as $option_id => $picture) {
        $slots[(int) $option_id] = array('image_name' => pg_product_view_own_picture($picture, $images));
    }

    $shown = pg_product_rows_pictures_shown($slots);
    $output = '';

    foreach ($views as $attribute) {
        $id = (int) $attribute['id'];
        $rows = '';

        foreach ($attribute['options'] as $option) {
            $picture = (string) ($slots[(int) $option['id']]['image_name'] ?? '');
            $rows .= pg_product_view_slot_html($option, $picture, ($picture !== '') && ($shown[(int) $option['id']]['image_name'] === ''));
        }

        $output .= '
            <div class="card mb-3" role="group" aria-labelledby="pg_view_' . $id . '" aria-describedby="pg_view_' . $id . '_help" data-pg-view="' . $id . '">
                <div class="card-body py-3 px-5">
                    <div class="fw-semibold text-break" id="pg_view_' . $id . '">' . h($attribute['name']) . '</div>
                    <div class="form-text mb-3" id="pg_view_' . $id . '_help">' . h(lang('Say which of this product\'s pictures shows each one. It changes the picture shoppers see, not the product they buy.')) . '</div>
                    <div class="pg-card-inner">' . $rows . '
                    </div>
                </div>
            </div>';
    }

    $words = array(
        'change'   => lang('Change'),
        'choose'   => lang('Choose a picture'),
        'none'     => lang('No picture chosen'),
        'off'      => lang('Take the picture off'),
        'title'    => lang('Picture of {option}'),
        'from'     => lang('From this product\'s pictures'),
        'empty'    => lang('This product has no pictures yet.'),
        'pictures' => lang('Go to the pictures'),
    );

    return '
        <div class="mt-5" id="pg_pb_views" data-pg-words="' . h(json_encode($words)) . '">' . $output . '
        </div>
        <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/product_view_pictures.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/product_view_pictures.js') . '" defer></script>';
}
