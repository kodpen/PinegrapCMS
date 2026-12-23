<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether the stored answer of a date field, or of a date and time field, is
 * a date at all. A text field turned into a date field keeps the words its
 * visitors typed, and those are printed as they were given.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * Whether a stored answer can be printed as the field's type. Without a
 * format the whole value has the shape the type is stored in. A format is
 * filled in from any value that starts with a stored date, so a date and time
 * under a date field, or the other way round, is still read. Pure.
 *
 * @param string $type      'date' or 'date and time'
 * @param mixed  $stored    the stored value
 * @param bool   $formatted a date format, or 'relative', was asked for
 * @return bool
 */
function pg_form_stored_date_readable($type, $stored, $formatted)
{
    $stored = is_scalar($stored) ? trim((string) $stored) : '';

    if ($formatted) {
        return preg_match('/^\d{4}-\d{1,2}-\d{1,2}(?:$|[ T]\d)/', $stored) === 1;
    }

    if ($type === 'date') {
        return preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $stored) === 1;
    }

    return preg_match('/^\d{4}-\d{1,2}-\d{1,2}[ T]\d{1,2}:\d{2}/', $stored) === 1;
}
