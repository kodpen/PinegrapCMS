<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A long table in a PDF drawn by dompdf. At each page break dompdf puts every
 * row still to come back to its beginning and measures it again for the next
 * page, so the time grows with the rows times the pages. The widths of the
 * columns are settled on the table's first page and kept, so a page needs no
 * more rows than it can hold: here the others are held out of the table while
 * a page is laid out and given back for the next one.
 *
 * It works through dompdf's own callbacks; the embedded library is not
 * changed. Loaded by the places that draw a long table.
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
 * Lay the long tables of a document out page by page. Called after every
 * other callback is set (pg_pdf_rtl_prepare()) and before render().
 *
 * @param \Dompdf\Dompdf $dompdf
 * @return object  what pg_pdf_long_table_failed() is asked with after render()
 */
function pg_pdf_long_table_prepare($dompdf)
{
    // Not a cast array: the garbage collector of PHP 7.1 mixes the values of an
    // object cast from a written-out array with those of the next one.
    $state = new stdClass();
    $state->held = array();
    $state->failed = false;
    $callbacks = array();

    foreach ($dompdf->getCallbacks() as $event => $functions) {
        foreach ($functions as $function) {
            $callbacks[] = array('event' => $event, 'f' => $function);
        }
    }

    $callbacks[] = array(
        'event' => 'begin_page_reflow',
        'f' => function ($body) use ($state) {
            pg_pdf_long_table_page($body, $state);
        },
    );

    $dompdf->setCallbacks($callbacks);

    return $state;
}

/**
 * Whether a page took all the rows it was given, so that the document has to
 * be drawn again without pg_pdf_long_table_prepare(). Asked after render().
 *
 * @param object $state
 * @return bool
 */
function pg_pdf_long_table_failed($state)
{
    return $state->failed || $state->held;
}

/**
 * Before a page is laid out: give the held rows back to the table that goes on
 * here, and hold those back that cannot be on this page.
 *
 * @param \Dompdf\FrameDecorator\AbstractFrameDecorator $body   the page
 * @param object                                        $state  pg_pdf_long_table_prepare()
 */
function pg_pdf_long_table_page($body, $state)
{
    if ($state->failed) {
        return;
    }

    $group = pg_pdf_long_table_group($body);

    if ($state->held) {
        // The page before must have ended inside the rows it was given, with
        // one to spare: what follows the last of them was not known to it.
        if (($group === null) || ($group->get_first_child() === $group->get_last_child())) {
            $state->failed = true;

            return;
        }

        foreach ($state->held as $row) {
            $group->append_child($row);
        }

        $state->held = array();
    }

    if ($group === null) {
        return;
    }

    $keep = pg_pdf_long_table_keep($body, $group);

    if ($keep === 0) {
        return;
    }

    $count = 0;

    foreach (iterator_to_array($group->get_children(), false) as $row) {
        if (++$count > $keep) {
            $group->remove_child($row);
            $state->held[] = $row;
        }
    }
}

/**
 * The rows of the table that goes on at the top of a page. A table with more
 * than its repeated heads and one group of rows left, or one inside another
 * table, is left to dompdf.
 *
 * @param \Dompdf\FrameDecorator\AbstractFrameDecorator $body
 * @return \Dompdf\FrameDecorator\TableRowGroup|null
 */
function pg_pdf_long_table_group($body)
{
    $frame = $body;

    while (!($frame instanceof \Dompdf\FrameDecorator\Table)) {
        $next = null;

        foreach ($frame->get_children() as $child) {
            if (($child instanceof \Dompdf\FrameDecorator\AbstractFrameDecorator) && $child->is_split_off) {
                $next = $child;
                break;
            }
        }

        if ($next === null) {
            return null;
        }

        $frame = $next;
    }

    $group = null;

    foreach ($frame->get_children() as $child) {
        if ($child->get_style()->display === 'table-header-group') {
            continue;
        }

        if (($group !== null) || !($child instanceof \Dompdf\FrameDecorator\TableRowGroup) || !$child->is_split_off || ($child->get_style()->display !== 'table-row-group')) {
            return null;
        }

        $group = $child;
    }

    return $group;
}

/**
 * How many rows a page is given: twice what it holds of the lowest row on the
 * page before, and ten more.
 *
 * @param \Dompdf\FrameDecorator\AbstractFrameDecorator $body
 * @param \Dompdf\FrameDecorator\TableRowGroup          $group
 * @return int  0 when the page before says nothing of the rows' height
 */
function pg_pdf_long_table_keep($body, $group)
{
    $before = $body->get_prev_sibling();
    $lowest = 0.0;

    if ($before) {
        $rows = pg_pdf_long_table_rows_before($before, $group);

        foreach ($rows as $row) {
            $height = (float) $row->get_style()->height;

            if (($height > 0) && (($lowest <= 0) || ($height < $lowest))) {
                $lowest = $height;
            }
        }
    }

    return ($lowest > 0) ? pg_pdf_long_table_rows_given((float) $body->get_containing_block('h'), $lowest) : 0;
}

/**
 * The count for a page of that height and rows no lower than that. Pure.
 *
 * @param float $page    in points
 * @param float $lowest  in points
 * @return int
 */
function pg_pdf_long_table_rows_given($page, $lowest)
{
    return 2 * (int) ceil($page / $lowest) + 10;
}

/**
 * The rows of the same table on the page before: the last of its groups that
 * was cut.
 *
 * @param \Dompdf\Frame                        $before
 * @param \Dompdf\FrameDecorator\TableRowGroup $group
 * @return array
 */
function pg_pdf_long_table_rows_before($before, $group)
{
    $frame = $before;

    while ($frame && !($frame instanceof \Dompdf\FrameDecorator\TableRowGroup)) {
        $next = null;

        foreach ($frame->get_children() as $child) {
            if (($child instanceof \Dompdf\FrameDecorator\AbstractFrameDecorator) && $child->is_split) {
                $next = $child;
            }
        }

        $frame = $next;
    }

    return $frame ? iterator_to_array($frame->get_children(), false) : array();
}
