<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the box a price with up to ERP_PRICE_DECIMALS decimals is typed in:
 * how it is filled, and what assets/js/pg_price_box.js needs to write it out
 * as it was read when it is left. The server reads it with erp_price_typed(),
 * which takes the written-out figure for the same price.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * The marks a box is written with: the site's, its grouping mark only where
 * the reading takes it (a point, a comma or a space; not an apostrophe).
 *
 * @return array  decimal, thousands
 */
function erp_price_box_marks()
{
    $marks = erp_number_separators();

    return array(
        'decimal' => $marks['decimal'],
        'thousands' => in_array($marks['thousands'], array('.', ',', ' ', "\u{00A0}", "\u{202F}"), true) ? $marks['thousands'] : '',
    );
}

/**
 * An exact price as its box is filled: grouped, two decimals at least and
 * more only where the price has them. The twin is pgPriceBox.text().
 *
 * @param string $price
 * @return string  Plain text
 */
function erp_price_box_text($price)
{
    return erp_decimal_text($price, erp_price_box_marks(), 2);
}

/**
 * The line under a typed figure that can be meant two ways, '' for any other:
 * the mark that is not the site's decimal mark once, one to three digits
 * before it that do not begin with 0 and three behind it. The twin is
 * pgPriceBox.told(); a cell the server answers for takes it from here.
 *
 * @param mixed $typed  the text of the box
 * @return string  Plain text
 */
function erp_price_box_told($typed)
{
    $figure = is_string($typed) ? preg_replace('/[^0-9.,-]/', '', $typed) : '';

    if ((preg_match('/^([1-9][0-9]{0,2})([.,])([0-9]{3})$/D', $figure, $match) !== 1) || ($match[2] === erp_price_box_marks()['decimal'])) {
        return '';
    }

    return lang(array('string' => 'Read as {var:1}. For the smaller price write {var:2}.', 'vars' => array(
        erp_price_box_text($match[1] . $match[3]), erp_price_box_text($match[1] . '.' . $match[3]))));
}

/**
 * The attribute that makes an input such a box, for output_field() or, put
 * through h(), for a raw tag.
 *
 * @return array  attribute => value, plain text
 */
function erp_price_box_attributes()
{
    return array('data-pg-price-box' => json_encode(erp_price_box_marks_told(), JSON_UNESCAPED_UNICODE));
}

/**
 * What the script needs to write such a box out: the attribute's value, and
 * the 'price_box' of a list column that changes in place
 * (pg_list_edit_table()).
 *
 * @return array  decimal, thousands, places, told
 */
function erp_price_box_marks_told()
{
    return erp_price_box_marks() + array(
        'places' => ERP_PRICE_DECIMALS,
        'told' => lang('Read as {var:1}. For the smaller price write {var:2}.'),
    );
}

/**
 * The scripts of the box, for a page that has one.
 *
 * @return string  HTML
 */
function erp_price_box_scripts()
{
    $html = '';

    foreach (array('pg_typed_amount.js', 'pg_price_box.js') as $file) {
        $html .= '
    <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/' . $file . '?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . '/assets/js/' . $file) . '"></script>';
    }

    return $html;
}
