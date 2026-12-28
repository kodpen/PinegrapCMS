<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Content switch of the product screen: products.content_amount and
 * products.content_unit typed as an amount and a unit, with one line that
 * says the price per kilo, litre, metre or piece the shop shows for it, or
 * why it shows none.
 *
 * What a content is and how its unit price is worked out is
 * includes/fn/unit_price.php alone. The line is worked out here for the
 * drawn page and for api.php (product_unit_price), which
 * assets/js/product_content.js asks while the operator types; the script
 * holds no rule of its own.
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
 * Whether the kind of product never shows a unit price, so the row is not
 * offered and a save leaves what is stored: a gift card or a donation. Pure.
 *
 * @param array $post gift_card, selection_type
 * @return bool
 */
function pg_content_not_offered($post)
{
    return !empty($post['gift_card']) || (($post['selection_type'] ?? '') === 'donation');
}

/**
 * A typed amount as the plain decimal pg_product_content_parse() reads. A
 * text with anything but digits, separators and spaces is given back as it
 * is, for that function to refuse: "250 g" is no 250 and "-5" no 5.
 *
 * @param mixed $typed
 * @return mixed
 */
function pg_content_typed_amount($typed)
{
    if (!is_scalar($typed) || (preg_match('/^[0-9.,\s\x{00A0}]+$/u', (string) $typed) !== 1) || pg_amount_typed_unreadable($typed)) {
        return $typed;
    }

    return pg_amount_typed_figure($typed);
}

/**
 * The content a form posts, null for none (its switch off, both boxes
 * empty), false for one that cannot be stored.
 *
 * @param array $post content_enabled, content_amount, content_unit
 * @return array|null|false
 */
function pg_content_read($post)
{
    return empty($post['content_enabled']) ? null
        : pg_product_content_parse(pg_content_typed_amount($post['content_amount'] ?? ''), $post['content_unit'] ?? '');
}

/**
 * The columns a save of the product screen writes. None where the form did
 * not draw the row (one opened before the upgrade, another caller) or the
 * kind of product hides it: what is stored stays.
 *
 * @param array $post
 * @return array|false column => value; false for a content to refuse
 */
function pg_content_columns($post)
{
    if (!isset($post['content_amount'], $post['content_unit']) || pg_content_not_offered($post)) {
        return array();
    }

    $content = pg_content_read($post);

    if ($content === false) {
        return false;
    }

    return array('content_amount' => $content['amount'] ?? null, 'content_unit' => $content['unit'] ?? '');
}

/**
 * The field a content cannot be stored for.
 *
 * @param array $post
 * @return string content_amount, content_unit, '' when it can be stored
 */
function pg_content_refused_field($post)
{
    if (pg_content_columns($post) !== false) {
        return '';
    }

    $unit = $post['content_unit'];
    $known = is_scalar($unit) && isset(pg_product_content_units()[trim((string) $unit)]);

    // A wrong amount is told first; one that would do with a unit is not.
    return ($known || (pg_product_content_parse(pg_content_typed_amount($post['content_amount']), 'g') === false)) ? 'content_amount' : 'content_unit';
}

/**
 * Why a posted content cannot be stored.
 *
 * @param array $post
 * @return string plain text, '' when it can
 */
function pg_content_refusal($post)
{
    $field = pg_content_refused_field($post);

    if ($field === '') {
        return '';
    }

    if ($field === 'content_unit') {
        return lang(array('string' => '{var:1} is required.', 'vars' => array(lang('Unit'))));
    }

    if (is_scalar($post[$field]) && (trim((string) $post[$field]) === '')) {
        return lang(array('string' => '{var:1} is required.', 'vars' => array(lang('Content amount'))));
    }

    return lang('The amount is a number above zero, with at most eight digits before the decimal mark and four after it.');
}

/**
 * A stored amount as its box shows it: the panel's decimal mark, no grouping
 * and no closing zeros.
 *
 * @param mixed $amount products.content_amount
 * @return string
 */
function pg_content_box($amount)
{
    $amount = (string) $amount;

    if (strpos($amount, '.') !== false) {
        $amount = rtrim(rtrim($amount, '0'), '.');
    }

    return str_replace('.', pg_number_separators()['decimal'], $amount);
}

/**
 * An amount of money in the shop's own currency, as the shop window writes it
 * for a visitor in no market.
 *
 * @param int $minor
 * @return string plain text
 */
function pg_content_money($minor)
{
    return html_entity_decode(pg_format_money($minor / 100, BASE_CURRENCY_SYMBOL, '', pg_shop_currency_code()), ENT_QUOTES, 'UTF-8');
}

/**
 * The line under the two fields: the unit price a visitor with no agreed
 * price and in no market is shown, or why there is none.
 *
 * @param array      $post   the form's price, content_enabled, content_amount,
 *                           content_unit, selection_type, gift_card, bundle
 *                           and bundle_pricing, as typed
 * @param array|null $stored price, bundle and bundle_pricing of the product as
 *                           it is stored; null for a new one
 * @param mixed      $offer  what an offer makes of the stored price
 *                           (get_discounted_product_prices(false)), null for none
 * @return array text (plain) and refused (the field the save refuses this
 *               content for, '' when it takes it)
 */
function pg_content_line($post, $stored = null, $offer = null)
{
    $say = function ($text, $refused = '') {
        return array('text' => $text, 'refused' => $refused);
    };
    $refusal = pg_content_refusal($post);

    if ($refusal !== '') {
        return $say($refusal, pg_content_refused_field($post));
    }

    $content = pg_content_read($post);

    if (!$content) {
        return $say(lang('Both empty is none.'));
    }

    $step = pg_shop_money_step();
    $typed = is_scalar($post['price'] ?? '') ? (string) ($post['price'] ?? '') : '';
    $price = pg_pb_price_above_column_top($typed) ? 0 : pg_pb_price_to_cents($typed);

    if (!empty($post['bundle']) && (($post['bundle_pricing'] ?? '') === 'sum')) {
        if (!pg_bundle_price_is_summed($stored)) {
            return $say(lang('The price of this bundle is worked out when it is saved, and the unit price from it.'));
        }

        $price = (int) $stored['price'];
    }

    $note = '';

    if (is_numeric($offer) && $stored) {
        if ($price === (int) $stored['price']) {
            $price = (int) pg_round_to_step((int) round((float) $offer), $step);
            $note = lang(array('string' => 'At the offer price, {var:1}.', 'vars' => array(pg_content_money($price))));
        } else {
            $note = lang(array('string' => 'At the price typed here, {var:1}. The offer on this product is worked out after the save.', 'vars' => array(pg_content_money($price))));
        }
    }

    $product = array('content_amount' => $content['amount'], 'content_unit' => $content['unit'],
        'gift_card' => $post['gift_card'] ?? '', 'selection_type' => $post['selection_type'] ?? '');
    $unit_price = pg_unit_price((int) pg_round_to_step($price, $step), $product, $step, $none);

    if ($unit_price === null) {
        $reasons = array(
            'price' => lang('The shop shows no unit price while the price is zero.'),
            'base'  => lang('The price is already for this unit, so the shop shows no unit price.'),
            'under' => lang('The unit price is below the smallest amount of the currency, so the shop does not show it.'),
            'over'  => lang('The unit price is too large, so the shop does not show it.'),
        );

        return $say($reasons[$none] ?? '');
    }

    $text = pg_unit_price_text(pg_content_money($unit_price), $content['unit']);

    // A mark read as a grouping one ("1,250" is 1250) is told with its figure.
    if (preg_match_all('/[.,]/', (string) $post['content_amount']) > substr_count((string) pg_content_typed_amount($post['content_amount']), '.')) {
        $text = pg_product_content_text($product) . ' · ' . $text;
    }

    return $say($text . (($note === '') ? '' : ' · ' . $note));
}

/**
 * pg_content_line() for a product of the shop, with its stored price and the
 * offer that runs on it for every visitor.
 *
 * @param array $post
 * @param int   $product_id 0 for a new one
 * @return array text, refused
 */
function pg_content_line_of($post, $product_id)
{
    $product_id = (int) $product_id;
    $stored = null;
    $offer = null;

    // Offers are read only for a line that will name a price.
    if (($product_id > 0) && pg_content_read($post)) {
        $stored = db_item("SELECT price" . (pg_bundles_ready() ? ', bundle, bundle_pricing' : '') . " FROM products WHERE id = '" . $product_id . "'") ?: null;
        $offer = $stored ? (get_discounted_product_prices(false)[$product_id] ?? null) : null;
    }

    return pg_content_line($post, $stored, $offer);
}

/**
 * The row, under Compare-at Price in "Name and price". A content belongs to
 * one article: the row is hidden while a variant set is being built, and each
 * variant has its own on its edit screen.
 *
 * @param array $values     the values the screen draws: price, content_amount
 *                          (as its box shows it), content_unit,
 *                          selection_type, gift_card, bundle, bundle_pricing
 * @param int   $product_id 0 for a new product
 * @return string HTML, '' before the upgrade has added the columns
 */
function pg_content_row($values, $product_id)
{
    if (!pg_product_content_ready()) {
        return '';
    }

    $on = trim((string) ($values['content_unit'] ?? '')) !== '';
    $units = '<option value="">' . h(lang('Select')) . '</option>';

    foreach (pg_product_content_units() as $unit => $told) {
        $units .= '<option value="' . $unit . '"' . (($unit === ($values['content_unit'] ?? '')) ? ' selected="selected"' : '') . '>' . h(($told['sign'] === '') ? lang('piece') : $told['sign']) . '</option>';
    }

    $line = pg_content_line_of(array('content_enabled' => '1', 'content_amount' => $values['content_amount'] ?? '', 'content_unit' => $values['content_unit'] ?? '') + $values, $product_id);
    $script = '/assets/js/product_content.js';

    return '<div class="pg-pb-single-only">
            <div id="pg_pb_content" class="' . (pg_content_not_offered($values) ? 'd-none' : '') . '" data-pg-product="' . (int) $product_id . '" data-pg-failed="' . h(lang('The unit price could not be worked out now. The save checks the content again.')) . '">' .
                pg_pb_render_switch_row(pg_pb_render_switch(array(
                    'id'      => 'content_enabled',
                    'name'    => 'content_enabled',
                    'label'   => lang('Content'),
                    'checked' => $on,
                    'help'    => '<span data-pg-content="on">' . lang('What one of this product contains, without its packaging. The shop shows the price per kilo, litre, metre or piece from it.') . '</span>'
                        . ($on ? '<span data-pg-content="off" class="d-none">' . lang('The save takes the content away. The price, the stock and the shipping weight stay as they are.') . '</span>' : ''),
                    'panel'   =>
                        '<div class="col-6 md:col-3">
                            <label for="content_amount" class="form-label">' . lang('Content amount') . '</label>
                            <input value="' . h($values['content_amount'] ?? '') . '" type="text" name="content_amount" id="content_amount" aria-describedby="content_line" class="form-control" maxlength="16" inputmode="decimal" autocomplete="off" />
                        </div>
                        <div class="col-6 md:col-3">
                            <label for="content_unit" class="form-label">' . lang('Unit') . '</label>
                            <select name="content_unit" id="content_unit" aria-describedby="content_line" class="form-control">' . $units . '</select>
                        </div>
                        <div class="col-12">
                            <div class="form-text" id="content_line" role="status">' . h($line['text']) . '</div>
                        </div>',
                ))) .
            '</div>
        </div>
        <script defer src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . $script . '?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . $script) . '"></script>';
}
