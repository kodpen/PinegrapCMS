<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The alt texts of products' pictures: their one reader, and the pass that
 * puts them where a page of the shop shows the pictures. The pass goes by the
 * picture's address, so a widget, a classic page and a site's own layout file
 * are read alike, and markup without a text comes back as it was.
 *
 * Loaded by shop_pictures.php for a page with products, and by
 * product_pictures_write.php; not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_pictures.php');

/**
 * Whether the pictures have a stored order and an alt text: sort_order is the
 * last column its update step adds.
 *
 * @return bool
 */
function pg_product_pictures_ready()
{
    return pg_schema_has('products_images_xref', 'sort_order');
}

/**
 * The alt texts of some products' pictures.
 *
 * @param int[] $product_ids
 * @return array product id => pg_product_picture_key() => text, those with a
 *               text alone
 */
function pg_product_image_alts($product_ids)
{
    $ids = implode(',', array_filter(array_unique(array_map('intval', (array) $product_ids))));
    $alts = array();

    foreach ((($ids !== '') && pg_product_pictures_ready()) ? (array) db_items("SELECT id AS product, image_name AS file_name, image_alt AS alt FROM products WHERE (id IN (" . $ids . ")) AND (image_alt != '')
        UNION ALL SELECT product, file_name, alt FROM products_images_xref WHERE (product IN (" . $ids . ")) AND (alt != '')") : array() as $row) {
        $alts += array((int) $row['product'] => array());
        $alts[(int) $row['product']] += array(pg_product_picture_key($row['file_name']) => (string) $row['alt']);
    }

    return $alts;
}

/**
 * The condition of a product with a picture that has no alt text. Pure.
 *
 * @param bool $ready pg_product_pictures_ready(): before that no picture has one
 * @return string SQL condition on products
 */
function pg_product_pictures_no_text_where($ready)
{
    return "(products.image_name != ''" . ($ready ? " AND products.image_alt = ''" : '') . ")
        OR products.id IN (SELECT product FROM products_images_xref WHERE file_name != ''" . ($ready ? " AND alt = ''" : '') . ')';
}

/**
 * The texts of some products as one list by picture. A picture two products
 * share has the text of each, the first product's first. Pure.
 *
 * @param array $texts product id => pg_product_picture_key() => text
 * @return array pg_product_picture_address_key() => texts
 */
function pg_product_picture_texts_by_key($texts)
{
    $by_key = array();

    foreach ($texts as $of) {
        foreach ($of as $key => $text) {
            $key = (strpos($key, '//') === false) ? (string) $key : pg_product_picture_key(rawurldecode($key));
            $by_key[$key][] = (string) $text;
        }
    }

    return $by_key;
}

/**
 * Where an attribute's value stands in a tag. Pure.
 *
 * @param string $attributes the tag without its name and its brackets
 * @param string $name
 * @return array|null array(value without entities, offset, length with its quotes)
 */
function pg_product_picture_attribute($attributes, $name)
{
    preg_match_all('/([^\s"\'=<>\/]+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?/', $attributes, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

    foreach ($found as $one) {
        if (strcasecmp($one[1][0], $name) === 0) {
            $value = $one[2][0] ?? '';

            return array(html_entity_decode(trim($value, '"\''), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                isset($one[2]) ? $one[2][1] : $one[1][1] + strlen($one[1][0]), strlen($value));
        }
    }

    return null;
}

/**
 * HTML with the texts on its pictures: the alt of an <img>, and the name of a
 * link that opens the picture in the full screen viewer, which the viewer
 * reads too. Only in place of what the software writes there by itself: no
 * alt, the product's name, "Image 1 of 3", or the alt of an image bound to
 * the product's picture; one written by hand in a description stays. What stood there before is kept in data-pg-alt, for the scripts
 * that swap a picture. Scripts, styles and comments are left alone. Pure.
 *
 * @param string $html
 * @param array  $by_key pg_product_picture_texts_by_key()
 * @param array  $names  the products' names as keys
 * @return string
 */
function pg_product_picture_texts_html($html, $by_key, $names = array())
{
    $html = (string) $html;

    if (!$by_key || (stripos($html, '<img') === false)) {
        return $html;
    }

    // Asked for on a page with a carousel alone: the words are in a language
    // file no other page has to read.
    $numbered = (strpos($html, 'carousel') === false) ? ''
        : '/^' . preg_replace('/\d+/', '\\\\d+', preg_quote(pg_carousel_image_label(1, 1), '/')) . '$/u';
    $out = preg_replace_callback('~<!--.*?-->|<(script|style|svg|textarea|template)\b.*?</\1\s*>|<(img|a)(?=\s)((?:[^>"\']++|"[^"]*"|\'[^\']*\')*+)>~is', function ($m) use ($by_key, $names, $numbered) {
        if (!isset($m[3])) {
            return $m[0];
        }

        $link = (strtolower($m[2]) === 'a');
        $says = pg_product_picture_attribute($m[3], $link ? 'aria-label' : 'alt');

        if ($link && (!$says || (stripos($m[3], 'data-fancybox') === false))) {
            return $m[0];
        }

        $address = pg_product_picture_attribute($m[3], $link ? 'href' : 'src');
        $texts = $by_key[$address ? pg_product_picture_address_key($address[0]) : ''] ?? array();

        if (!$texts || ($says && in_array($says[0], $texts, true))) {
            return $m[0];
        }

        $given = $says ? $says[0] : '';
        $before = pg_product_picture_attribute($m[3], 'data-pg-alt');

        if ((trim($given) !== '') && !$before && !isset($names[$given]) && (($numbered === '') || !preg_match($numbered, $given))
            && !preg_match('/\sdata-pg-bind\s*=\s*["\'](?:[^"\']*;)?\s*src:/i', $m[3])) {
            return $m[0];
        }

        $value = '"' . h($texts[0]) . '"';
        $kept = $before ? '' : ' data-pg-alt="' . h($given) . '"';

        // An alt written without a value has a place and no length.
        return '<' . $m[2] . $kept . ($says
            ? substr_replace($m[3], (($says[2] === 0) ? '=' : '') . $value, $says[1], $says[2])
            : ' alt=' . $value . $m[3]) . '>';
    }, $html);

    return is_string($out) ? $out : $html;
}
