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

/**
 * How many of the rows picked one by one the list no longer held when the
 * action read them back: deleted, or moved out of the view, by somebody else
 * since the list was drawn. 0 for a whole-list selection, which names no
 * rows. Pure.
 *
 * @param mixed $selection the posted selection, JSON
 * @param array $ids       the ids read back with the list's own query
 * @return int
 */
function pg_bulk_result_gone_count($selection, array $ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    $selection = pg_list_table_selection_parse(is_string($selection) ? json_decode($selection, true) : null, time());

    return (($selection !== null) && ($selection['mode'] === 'ids')) ? count(array_diff($selection['ids'], array_map('intval', $ids))) : 0;
}

/**
 * The sentence about such rows, '' for none, so the action never comes back
 * without a word or with a smaller number than was picked and no reason.
 *
 * @param mixed $selection the posted selection, JSON
 * @param array $ids       the ids read back
 * @return string plain text
 */
function pg_bulk_result_gone_text($selection, array $ids)
{
    return pg_bulk_result_gone_sentence(pg_bulk_result_gone_count($selection, $ids));
}

/**
 * The same sentence for a screen that counts its missing rows itself (the
 * File Manager, whose items are of several kinds). '' for none.
 *
 * @param int $count
 * @return string plain text
 */
function pg_bulk_result_gone_sentence($count)
{
    $count = (int) $count;

    return ($count > 0)
        ? lang(array('string' => '{var:1} of the selected rows were no longer in this list, so nothing was done to them.', 'vars' => array(pg_format_number($count, 0))))
        : '';
}

/**
 * The most rows one action takes, for the page that refuses a larger
 * selection: without the number nobody knows how many to leave out.
 *
 * @return string plain text
 */
function pg_bulk_result_limit_text()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    return lang(array('string' => 'Up to {var:1} records can be selected at once.', 'vars' => array(pg_format_number(PG_LIST_SELECTION_MAX, 0))));
}
