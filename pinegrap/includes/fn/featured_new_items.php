<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Edit Featured & New Items: what its save writes.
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
 * The new_date a New on Date box is stored as: the box converted to
 * YYYY-MM-DD, or the zero date when it is empty. The column is DATE NOT NULL
 * DEFAULT '0000-00-00', and strict mode refuses '' ("Incorrect date value"),
 * so a save of an item without a New on Date failed. Checked with
 * validate_date() before. Pure but for DATE_FORMAT.
 *
 * @param mixed $value the posted box
 * @return string
 */
function pg_featured_new_date_value($value)
{
    $value = trim((string) $value);

    if ($value === '') {
        return '0000-00-00';
    }

    return (string) prepare_form_data_for_input($value, 'date');
}
