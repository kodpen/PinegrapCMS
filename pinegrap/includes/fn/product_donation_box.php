<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The amount box a product page draws for a donation without a price: which
 * products ask for it, its markup, its place above Add to Cart, and the
 * quantity box it stands in for. catalog_detail.php reads it
 * (pg_product_donation_read()).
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
 * Whether the visitor types the amount of this product: a donation with no
 * price, in the visitor's market either.
 *
 * @param array $row id, selection_type, price (products.price, minor units)
 * @return bool
 */
function pg_product_donation_asked($row)
{
    if (((string) ($row['selection_type'] ?? '')) !== 'donation') {
        return false;
    }

    return pg_product_price_shown((int) ($row['id'] ?? 0), $row['price'] ?? 0)['price'] <= 0;
}

/**
 * The typed amount of a post to catalog_detail.php, read as the order form
 * reads its boxes: in the cart's own currency in a market's cart, else
 * divided back from the visitor's currency into the base one.
 *
 * @param mixed $typed
 * @param int   $product_id
 * @return array [minor units, why it cannot be taken or '']
 */
function pg_product_donation_read($typed, $product_id)
{
    $typed = is_scalar($typed) ? (string) $typed : '';
    $minor = pg_market_cart_typed_minor(pg_parse_amount($typed));

    return array($minor, pg_donation_amount_refusal($typed, $minor, pg_donation_amount_in_cart($product_id)));
}

/**
 * What the visitor typed in the amount box of a post that was sent back:
 * nothing when it was for a product this page does not offer. The page is
 * then this visitor's alone. Read before the page's messages are drawn,
 * which empty the form.
 *
 * @param array|null $fields      the form as the session holds it
 * @param array      $product_ids the ids the page offers
 * @return array ['value' => string, 'error' => bool]
 */
function pg_product_donation_typed($fields, $product_ids)
{
    $value = $fields['donation_amount']['value'] ?? '';
    $error = !empty($fields['donation_amount']['error']);
    $product_id = (int) (is_scalar($fields['product_id']['value'] ?? 0) ? ($fields['product_id']['value'] ?? 0) : 0);

    if (!in_array($product_id, array_map('intval', $product_ids), true)) {
        return array('value' => '', 'error' => false);
    }

    $value = is_scalar($value) ? (string) $value : '';

    if (($value !== '') || $error) {
        pg_page_cache_personal('message');
    }

    return array('value' => $value, 'error' => $error);
}

/**
 * The products the amount box of a page is for, named in its label where the
 * page also offers products with a price and no script switches the box: an
 * amount typed for one of those would count for nothing. Pure.
 *
 * @param array $products id => array('name' => string, 'asked' => bool)
 * @return string '' when the box is for all of them
 */
function pg_product_donation_box_for($products)
{
    $names = array();
    $priced = false;

    foreach ($products as $product) {
        if ($product['asked']) {
            $names[] = (string) $product['name'];
        } else {
            $priced = true;
        }
    }

    return $priced ? implode(', ', array_unique($names)) : '';
}

/**
 * The amount box: its label, the visitor's currency beside it. Pure.
 *
 * @param array $box id, for (pg_product_donation_box_for()), value, error, symbol (as stored, may be an entity),
 *                   code, switched (bool: the variant script shows it for
 *                   the variants it is for), hidden (bool: not for the
 *                   product shown first)
 * @return string
 */
function pg_product_donation_box_html($box)
{
    $id = h((string) $box['id']);
    $symbol = trim(html_entity_decode((string) ($box['symbol'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $code = trim((string) ($box['code'] ?? ''));

    return '<div class="pg-donation-amount form-group mb-3" data-pg-donation-amount'
        . (!empty($box['switched']) ? ' data-pg-variant-flag="amount_asked"' : '') . (!empty($box['hidden']) ? ' hidden' : '') . '>'
        . '<label class="form-label" for="' . $id . '">' . h(pg_sw_amount_label($box['for'] ?? '')) . '</label>'
        . '<div class="input-group">'
        . (($symbol !== '') ? '<span class="input-group-text input-group-addon">' . h($symbol) . '</span>' : '')
        . '<input type="text" inputmode="decimal" autocomplete="off" class="form-control" name="donation_amount" id="' . $id . '"'
        . ' value="' . h((string) ($box['value'] ?? '')) . '"' . (!empty($box['error']) ? ' aria-invalid="true"' : '') . '>'
        . (($code !== '') ? '<span class="input-group-text input-group-addon">' . h($code) . '</span>' : '')
        . '</div></div>';
}

/**
 * The amount box of a page that offers its products in one pick list, with
 * what was typed in it before a refusal.
 *
 * @param array  $products products rows: id, name, short_description,
 *                         selection_type, price (minor units), inventory,
 *                         inventory_quantity, backorder
 * @param string $form     the liveform the page posts
 * @param string $id       the box's id
 * @return array ['ids' => the products it is for, 'for' => named in its
 *               label, 'html' => '' when none of them can be ordered]
 */
function pg_product_donation_list_box($products, $form, $id)
{
    $offered = array();
    $ids = array();

    foreach ($products as $product) {
        $asked = pg_product_donation_asked($product);

        if ($asked) {
            $ids[] = (int) $product['id'];
        }

        if (empty($product['inventory']) || ((int) $product['inventory_quantity'] > 0) || !empty($product['backorder'])) {
            $offered[(int) $product['id']] = array('name' => pg_product_store_name($product['short_description'], $product['name']), 'asked' => $asked);
        }
    }

    $box = array('ids' => $ids, 'for' => pg_product_donation_box_for($offered), 'html' => '');

    if (in_array(true, array_column($offered, 'asked'), true)) {
        $box['html'] = pg_product_donation_box_html(array(
            'id' => $id,
            'for' => $box['for'],
            'symbol' => defined('VISITOR_CURRENCY_SYMBOL') ? VISITOR_CURRENCY_SYMBOL : '',
            'code' => defined('VISITOR_CURRENCY_CODE_FOR_OUTPUT') ? VISITOR_CURRENCY_CODE_FOR_OUTPUT : '',
        ) + pg_product_donation_typed($_SESSION['software']['liveforms'][$form][0] ?? null, array_keys($offered)));
    }

    return $box;
}

/**
 * A page's markup with $box above its Add to Cart: before the widest element
 * around the button that holds controls alone, so it stands on a line of its
 * own and not in the button's narrow column. The markup as it is when it has
 * no such button, or a box already. Pure.
 *
 * @param string $html
 * @param string $box
 * @param string $button the pattern of the button's opening tag
 * @param int    $from   where to look for it
 * @return string
 */
function pg_product_donation_place($html, $box, $button, $from = 0)
{
    $html = (string) $html;

    if (preg_match('/\sname="donation_amount"/', $html) || !preg_match($button, $html, $found, PREG_OFFSET_CAPTURE, $from)) {
        return $html;
    }

    $at = $found[0][1];
    $void = array('area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr');
    $open = array();
    preg_match_all('/<!--.*?-->|<(script|style)\b.*?<\/\1\s*>|<(\/?)([a-z][a-z0-9-]*)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/is', substr($html, 0, $at), $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

    // The elements still open at the button, outermost first.
    foreach ($tags as $tag) {
        $name = strtolower($tag[3][0] ?? '');

        if (($name === '') || in_array($name, $void, true) || (substr($tag[0][0], -2) === '/>')) {
            continue;
        }

        if ($tag[2][0] === '') {
            $open[] = array($name, $tag[0][1], strlen($tag[0][0]));
            continue;
        }

        for ($i = count($open) - 1; $i >= 0; $i--) {
            if ($open[$i][0] === $name) {
                array_splice($open, $i);
                break;
            }
        }
    }

    // Words, pictures, lists and the pickers stay above the box.
    $other = '/<(?:h[1-6]|p|img|picture|select|ul|ol|table|form)\b|data-pg-civ-section|pg-civ-variant/i';

    while ($open) {
        list($name, $start, $length) = array_pop($open);

        if (!in_array($name, array('div', 'span', 'section', 'fieldset', 'p'), true) || preg_match($other, substr($html, $start + $length, $at - $start - $length))) {
            break;
        }

        $at = $start;
    }

    return substr($html, 0, $at) . $box . substr($html, $at);
}

/**
 * A page's markup without the brackets around a value that came out empty.
 * Brackets with nothing between them, as in a text about code, stay. Pure.
 *
 * @param string $html
 * @return string
 */
function pg_product_donation_no_brackets($html)
{
    return (string) preg_replace('~\(\s*(<span\b[^>]*>\s*</span>)\s*\)~', '$1', (string) $html);
}

/**
 * Whether a branch of a widget's design holds the quantity box and nothing
 * else the page needs: no other binding, no value of the product, no region,
 * list or picture. Pure.
 *
 * @param mixed $node
 * @return bool
 */
function pg_product_quantity_alone($node)
{
    if (!is_array($node)) {
        return true;
    }

    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    $type = (string) ($node['type'] ?? '');
    $bindings = (isset($props['_bindings']) && is_array($props['_bindings'])) ? array_filter($props['_bindings']) : array();

    if ($bindings && ($bindings !== array('value' => 'quantity'))) {
        return false;
    }

    if (in_array($type, array('region', 'shared_ref', 'loop_area'), true)
        || (($type === 'content') && !in_array($props['contentType'] ?? '', array('paragraph', 'heading', 'text', 'icon'), true))
        || in_array($props['tag'] ?? '', array('img', 'picture', 'form'), true)
        || (strpos((string) json_encode($props), '^^') !== false)) {
        return false;
    }

    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
        if (!pg_product_quantity_alone($child)) {
            return false;
        }
    }

    return true;
}

/**
 * Puts the quantity boxes of a widget's design, with their captions and step
 * buttons, under the condition 'quantity_asked', which the widget resolves
 * once it knows its products. A box with a condition of its own keeps it.
 *
 * @param array $tree
 */
function pg_product_quantity_condition(&$tree)
{
    $paths = _pg_civ_matching_paths($tree, function ($node) {
        return is_array($node) && (($node['props']['_bindings']['value'] ?? '') === 'quantity') && (($node['props']['tag'] ?? '') === 'input');
    });

    foreach ($paths as $path) {
        while (count($path) > 1) {
            $around = array_slice($path, 0, -1);

            if (!pg_product_quantity_alone(_pg_civ_node_at($tree, $around))) {
                break;
            }

            $path = $around;
        }

        $node = &_pg_civ_node_at($tree, $path);

        if ($path && empty($node['props']['_bindings']['eo_visible_if'])) {
            if (!isset($node['props']['_bindings']) || !is_array($node['props']['_bindings'])) {
                $node['props']['_bindings'] = array();
            }

            $node['props']['_bindings']['eo_visible_if'] = 'quantity_asked';
        }

        unset($node);
    }
}
