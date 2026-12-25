<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which of a product's four custom fields the papers a buyer gets print: the
 * packing slip (print_packing_slip.php) and Print Order (print_order.php).
 * The shop ticks it per field beside the field's label in Site Settings; the
 * four ticks are one config_text row, and every field prints until a tick is
 * taken away. Loaded by the screens that ask, never on every request.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The config_text row the ticks are kept in.
const PG_PRODUCT_FIELDS_PRINTED = 'product_fields_printed';

/**
 * The four ticks from the stored text. A missing row, a text that is not
 * JSON, a missing number and a value that is no tick read as on; any other
 * key is left out. Pure.
 *
 * @param mixed $text
 * @return array number (1 to 4) => bool
 */
function pg_product_fields_printed_read($text)
{
    $stored = is_string($text) ? json_decode($text, true) : null;
    $ticks = array();

    for ($number = 1; $number <= 4; $number++) {
        $value = is_array($stored) ? ($stored[$number] ?? 1) : 1;
        $ticks[$number] = !in_array($value, array(0, '0', false), true);
    }

    return $ticks;
}

/**
 * The text the ticks are stored as. Pure.
 *
 * @param array $ticks number => bool
 * @return string JSON
 */
function pg_product_fields_printed_text(array $ticks)
{
    $stored = array();

    for ($number = 1; $number <= 4; $number++) {
        $stored[(string) $number] = !empty($ticks[$number]) ? 1 : 0;
    }

    return (string) json_encode($stored);
}

/**
 * Whether the papers a buyer gets print a custom product field: the field has
 * a label and its tick is on. The setting of the day the paper is printed
 * counts, whenever the order was placed.
 *
 * @param int $number 1 to 4
 * @return bool
 */
function pg_product_field_printed($number)
{
    $constant = 'ECOMMERCE_CUSTOM_PRODUCT_FIELD_' . (int) $number . '_LABEL';

    return defined($constant) && ((string) constant($constant) !== '')
        && !empty(pg_product_fields_printed_read(pg_config_text(PG_PRODUCT_FIELDS_PRINTED))[(int) $number]);
}

/**
 * The sentence under a custom field on the product form. Pure but for lang().
 *
 * @param bool $printed pg_product_field_printed()
 * @return string plain text
 */
function pg_product_field_printed_sentence($printed)
{
    return $printed
        ? lang('The buyer can read this: it prints on the packing slip and on the printed order.')
        : lang('Does not print on the packing slip or on the printed order.');
}

/**
 * The tick under a custom field's label in Site Settings. Pure but for
 * lang().
 *
 * @param int  $number 1 to 4
 * @param bool $on
 * @return string HTML
 */
function pg_product_field_printed_tick($number, $on)
{
    $name = 'product_field_' . (int) $number . '_printed';

    return '
                        <div class="d-flex align-items-center gap-3 mt-3"><input type="checkbox" class="pg-checkbox" name="' . $name . '" id="' . $name . '" value="1"' . ($on ? ' checked="checked"' : '') . ' aria-describedby="product_fields_printed_help"/><label class="pg-text-2" for="' . $name . '">' . h(lang('Print on the packing slip and the order')) . '</label></div>';
}

/**
 * Store the four ticks when they differ from what is stored, with a line in
 * the audit trail under the Ecommerce settings.
 *
 * @param array $ticks number => bool
 * @return bool false when the write failed
 */
function pg_product_fields_printed_save(array $ticks)
{
    $before = pg_product_fields_printed_text(pg_product_fields_printed_read(pg_config_text(PG_PRODUCT_FIELDS_PRINTED)));
    $after = pg_product_fields_printed_text($ticks);

    if ($after === $before) {
        return true;
    }

    if (!pg_config_text_save(PG_PRODUCT_FIELDS_PRINTED, $after)) {
        return false;
    }

    pg_audit('update', 'settings', 0, array(PG_PRODUCT_FIELDS_PRINTED => $before), array(PG_PRODUCT_FIELDS_PRINTED => $after), 'commerce');

    return true;
}
