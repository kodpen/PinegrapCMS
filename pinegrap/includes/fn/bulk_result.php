<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a list says after one action on many selected rows: the rows that
 * could not take it are counted, named and given their reason, beside the
 * number that were done.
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
 * The names of rows in one line, a long list cut: "#1001, #1004 and 12 more".
 * Plain text: escaped by the caller.
 *
 * @param array $names
 * @param int   $max
 * @return string
 */
function pg_bulk_result_names(array $names, $max = 10)
{
    $names = array_values($names);
    $more = count($names) - (int) $max;

    return implode(', ', array_slice($names, 0, (int) $max))
        . (($more > 0) ? ' ' . lang(array('string' => 'and {var:1} more', 'vars' => array(pg_format_number($more, 0)))) : '');
}

/**
 * The refusals of a run as error lines of a screen's liveform, each on its
 * own (mark_error() keeps one message a field, so the last would replace the
 * others); the same sentence once, a long list cut.
 *
 * @param liveform $liveform
 * @param array    $errors plain sentences
 * @param int      $max
 */
function pg_bulk_result_errors($liveform, array $errors, $max = 10)
{
    $errors = array_values(array_unique(array_map('strval', $errors)));

    foreach (array_slice($errors, 0, (int) $max) as $error) {
        $liveform->add_error(h($error));
    }

    if (count($errors) > (int) $max) {
        $liveform->add_error(h(lang(array('string' => 'and {var:1} more', 'vars' => array(pg_format_number(count($errors) - (int) $max, 0))))));
    }
}
