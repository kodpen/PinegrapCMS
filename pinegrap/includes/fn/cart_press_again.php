<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Add to Cart of a page of the page cache, sent before the form had its
 * values: by a browser without scripts, or one whose call for them failed
 * (pg_form_values_kept_post()). Nothing is added. A small page in the site's
 * design names the product, the options and the quantity chosen and has one
 * button, whose form carries every posted field and a token of its own.
 * Drawing the shop page afresh would lose the card pressed in a list and
 * the options chosen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Which post it is, and the way back for one that names no product.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');

/**
 * catalog_detail.php, before validate_token_field(): answers the post of a
 * kept page without its values and ends the request. Returns for any other.
 *
 * @return void
 */
function pg_cart_press_again()
{
    if (!pg_form_values_kept_post($_POST, $_GET, $_SERVER)) {
        return;
    }

    $product = pg_cart_press_product($_POST);

    // The options name no product, or one that is not shown: the page says
    // so, as it does after a press that had its token.
    if (!$product) {
        header('Location: ' . pg_form_values_again('catalog_detail',
            is_string($_POST['current_url'] ?? null) ? $_POST['current_url'] : '',
            lang('Sorry, we could not determine which item you wanted to add. Please make sure you complete the selections.')));
        exit();
    }

    pg_small_page_answer(lang('One more step'), pg_cart_press_html(
        PATH . SOFTWARE_DIRECTORY . '/catalog_detail.php', $_POST,
        (string) pg_tr_data_text(pg_product_store_name($product['short_description'], $product['name'])),
        pg_cart_press_options($product['id'], $_POST), pg_cart_press_quantity($_POST),
        pg_upgrade_post_has_file($_FILES), get_token_field()));
}

/**
 * The product the post stands for, found as catalog_detail.php finds it: the
 * options decide where they were chosen without a script.
 *
 * @param array $post
 * @return array|null id, name, short_description; null for none, one switched
 *                    off, or one only pages closed to the visitor list
 */
function pg_cart_press_product(array $post)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');

    $id = is_string($post['product_id'] ?? null) ? (int) $post['product_id'] : 0;
    $page = is_string($post['current_url'] ?? null) ? $post['current_url'] : '';

    if ($id <= 0) {
        $id = pg_catalog_posted_options_product_id($post, $page);
    } elseif (($post['page_id'] ?? '') === '') {
        list($id) = pg_catalog_designed_options_product($post, $id, $page);
    }

    if (($id <= 0) || pg_catalog_product_closed($id)) {
        return null;
    }

    $product = db_item("SELECT id, name, short_description FROM products WHERE (id = '" . (int) $id . "') AND (enabled = '1')");

    return $product ? $product : null;
}

/**
 * The options chosen, as the shop writes them: those of the attributes the
 * form asked for.
 *
 * @param int   $product_id
 * @param array $post
 * @return array list of array(attribute, option), plain text
 */
function pg_cart_press_options($product_id, array $post)
{
    $asked = array_keys(pg_catalog_designed_options($post));

    if (!$asked) {
        return array();
    }

    $options = array();

    foreach (db_items(
        "SELECT product_attributes.id, product_attributes.name, product_attributes.label, product_attribute_options.label AS option_label
        FROM products_attributes_xref
        INNER JOIN product_attributes ON product_attributes.id = products_attributes_xref.attribute_id
        INNER JOIN product_attribute_options ON product_attribute_options.id = products_attributes_xref.option_id
        WHERE (products_attributes_xref.product_id = '" . (int) $product_id . "')
            AND (product_attributes.id IN (" . implode(',', array_map('intval', $asked)) . "))
        ORDER BY products_attributes_xref.sort_order, product_attributes.id") as $row) {
        $options[(int) $row['id']] = array(
            (string) pg_tr_data_text(pg_product_attribute_title($row['label'], $row['name']), 'text', 'option'),
            (string) pg_tr_data_text(pg_product_attribute_value_text((int) $row['id'], (string) $row['option_label']), 'text', 'option'),
        );
    }

    return array_values($options);
}

/**
 * The quantity as it will be read, for the page to name; '' for one that
 * will be refused or that the product decides.
 *
 * @param array $post
 * @return string
 */
function pg_cart_press_quantity(array $post)
{
    $quantity = pg_cart_posted_quantity($post['quantity'] ?? null);

    return ($quantity > 0) ? number_format($quantity, 0, '', pg_number_separators()['thousands']) : '';
}

/**
 * The posted fields as hidden ones, lists with their keys. Left out: the
 * token and the kept page's mark, which this page has no use for, and what
 * is never handed back (pg_upgrade_post_field_kind()). Pure.
 *
 * @param array  $fields
 * @param string $list   the name of the list they belong to
 * @return string HTML
 */
function pg_cart_press_fields_html(array $fields, $list = '')
{
    $html = '';

    foreach ($fields as $key => $value) {
        if (($list === '') && (($key === 'pg_kept') || (pg_upgrade_post_field_kind($key) !== 'keep'))) {
            continue;
        }

        $name = ($list === '') ? (string) $key : $list . '[' . $key . ']';
        $html .= is_array($value) ? pg_cart_press_fields_html($value, $name)
            : '<input type="hidden" name="' . h($name) . '" value="' . h((string) $value) . '">';
    }

    return $html;
}

/**
 * What the small page says. The button has the classes of both frames: the
 * site's Bootstrap 5 and the plain frame's Bootstrap 6. Pure but for lang().
 *
 * @param string $action   the form's script
 * @param array  $post     the posted fields
 * @param string $product  plain text
 * @param array  $options  pg_cart_press_options()
 * @param string $quantity '' for none
 * @param bool   $file     a file had been chosen
 * @param string $token    the token field
 * @return string HTML
 */
function pg_cart_press_html($action, array $post, $product, array $options, $quantity, $file, $token)
{
    $rows = array_merge(array(array(lang('Product'), $product)), $options, ($quantity !== '') ? array(array(lang('Quantity'), $quantity)) : array());
    $list = '';

    foreach ($rows as $row) {
        $list .= '<dt>' . h($row[0]) . '</dt><dd>' . h($row[1]) . '</dd>';
    }

    return '<p>' . h(lang('Press the button to add this to your cart.')) . '</p>
        <dl style="overflow-wrap: anywhere">' . $list . '</dl>'
        . ($file ? '<p>' . h(lang('A chosen file does not come along; it has to be chosen again.')) . '</p>' : '') . '
        <form method="post" action="' . h($action) . '">' . $token . pg_cart_press_fields_html($post)
            . '<button type="submit" class="btn btn-primary btn-lg btn-solid theme-primary">' . h(lang('Add to Cart')) . '</button></form>';
}

/**
 * Answers with a small page in the site's design, the frame its error page
 * stands in, and ends the request. The site's own page is drawn around an
 * empty place, and $html is put there afterwards: a page's text is run
 * through PHP and its markers, and what a visitor posted must never be.
 *
 * @param string $title plain text
 * @param string $html
 * @return void
 */
function pg_small_page_answer($title, $html)
{
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex, nofollow');

    pg_widget_load('error');

    $place = '<div data-pg-small-page="' . bin2hex(random_bytes(8)) . '"></div>';
    $html = '<div class="container py-5"><div style="max-width: 32rem; margin: 0 auto">
        <h1 class="h3">' . h($title) . '</h1>' . $html . '</div></div>';

    pg_sw_error_context('', 200);
    pg_sw_error_place($place);

    $screen = pg_tr_finalize(get_error_screen($place));

    // A page of the site that shows its error block nowhere has no place.
    if (strpos($screen, $place) === false) {
        $screen = output_header_secure(array('title' => $title)) . $place . output_footer_secure();
    }

    echo str_replace($place, $html, pg_head_title_replace($screen, h($title)));
    exit();
}
