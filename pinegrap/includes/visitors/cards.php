<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cards the tabs of the Visitors screen are put together from, in the
 * look of its Overview tab (overview.php, which draws the figure cards, the
 * chart card and a card's head): a section as a row of cards, a bars card
 * and a table card.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_VISITORS_SCREEN')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/visitors/frame.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/shell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/overview.php');

/**
 * A section of cards. Its name is read out only, as each card names itself.
 * With $end the name is shown over the cards: for a section whose cards need
 * its word (the clicks of Google) or whose filters rule all of them. Pure.
 *
 * @param string      $name  a key of pg_visitors_sections()
 * @param string      $title
 * @param string      $cards HTML
 * @param string|null $end   HTML at the name's end, '' for the name alone
 * @return string HTML
 */
function pg_visitors_cards($name, $title, $cards, $end = null)
{
    $anchor = h(pg_visitors_anchor($name));
    $heading = ($end === null)
        ? '<h2 class="visually-hidden" id="' . $anchor . '_heading">' . h($title) . '</h2>'
        : '<header class="pg-visitors-cards-head"><h2 class="pg-visitors-cards-title" id="' . $anchor . '_heading">' . h($title) . '</h2>'
            . (($end !== '') ? '<div class="pg-visitors-card-end">' . $end . '</div>' : '') . '</header>';

    return '
        <section id="' . $anchor . '" class="pg-visitors-cards" aria-labelledby="' . $anchor . '_heading">
            ' . $heading . $cards . '
        </section>';
}

/**
 * A card with a head. Pure.
 *
 * @param string $title
 * @param string $body HTML
 * @param string $note  text beside the title
 * @param int    $level of the heading
 * @param string $end   HTML at the head's end
 * @return string HTML
 */
function pg_visitors_card($title, $body, $note = '', $level = 3, $end = '')
{
    static $cards = 0;

    $id = 'pg_visitors_card_' . ++$cards;

    return '
            <section class="pg-card pg-visitors-card" aria-labelledby="' . $id . '">
                ' . pg_visitors_card_head($id, $title, $note, $end, '', $level) . '
                ' . $body . '
            </section>';
}

/**
 * The names of a chart's two lines, for the end of its card's head: the
 * chart itself is drawn 'headed'. Pure.
 *
 * @param string $solid
 * @param string $dashed
 * @return string HTML
 */
function pg_visitors_card_legend($solid, $dashed)
{
    return '<span class="pg-report-legends"><span class="pg-report-legend"><i class="pg-report-legend-mark"></i>' . h($solid) . '</span>'
        . '<span class="pg-report-legend"><i class="pg-report-legend-mark is-compare"></i>' . h($dashed) . '</span></span>';
}

/**
 * Names, their share of the longest as a bar, and their figures.
 *
 *   label   text
 *   kind    small text after the label, optional
 *   figure  text at the bar's end
 *   share   text after it, '' for none; without any the column is not kept
 *   width   the bar's length in percent; 0 draws none
 *   class   of the row, optional
 *
 * @param array  $rows
 * @param string $label the list's accessible name
 * @return string HTML; the empty line without a row
 */
function pg_visitors_card_bars(array $rows, $label)
{
    if (!$rows) {
        return pg_visitors_empty();
    }

    $items = '';
    $shares = (implode('', array_column($rows, 'share')) !== '');

    foreach ($rows as $row) {
        $items .= '
                    <li class="pg-report-bar' . (!empty($row['class']) ? ' ' . h($row['class']) : '') . '"><span class="pg-report-bar-name" title="' . h($row['label']) . '">' . h($row['label']) . (!empty($row['kind']) ? ' <small>· ' . h($row['kind']) . '</small>' : '') . '</span>'
            . '<span class="pg-report-bar-track" aria-hidden="true">' . (($row['width'] > 0) ? '<b style="width:' . h(pg_visitors_card_width($row['width'])) . '%"></b>' : '') . '</span>'
            . '<span class="pg-report-bar-figure">' . h($row['figure']) . '</span>' . ($shares ? '<span class="pg-report-bar-share">' . h($row['share']) . '</span>' : '') . '</li>';
    }

    return '<ul class="pg-report-bars' . ($shares ? ' has-share' : '') . '" aria-label="' . h($label) . '">' . $items . '</ul>';
}

/**
 * The rows of a list as bars, each as long as its share of the largest.
 * Pure.
 *
 * @param array $rows list of array('label', 'value', 'figure', 'share')
 * @return array rows for pg_visitors_card_bars()
 */
function pg_visitors_card_bar_rows(array $rows)
{
    $max = $rows ? max(array_column($rows, 'value')) : 0;

    foreach ($rows as $index => $row) {
        $rows[$index]['width'] = ($max > 0) ? $row['value'] / $max * 100 : 0;
    }

    return $rows;
}

/**
 * A width in percent as CSS reads it, with a dot in every locale. Pure.
 *
 * @param float $percent
 * @return string
 */
function pg_visitors_card_width($percent)
{
    return str_replace(',', '.', (string) round((float) $percent, 1));
}

/**
 * A table in its frame: the title, then pg_visitors_table().
 *
 *   end    HTML at the head's end
 *   hint   text under the head: what the table lists
 *   empty  the line without a row, "Nothing in this period." when not given
 *   foot   HTML under the table, never behind "Show all"
 *
 * @param string $title
 * @param array  $headings see pg_visitors_table()
 * @param array  $rows
 * @param array  $opts     the same options; 'caption' is the title when not given
 * @param string $note     text beside the title
 * @param array  $parts    see above, each optional
 * @return string HTML
 */
function pg_visitors_card_table($title, array $headings, array $rows, array $opts = array(), $note = '', array $parts = array())
{
    $parts += array('end' => '', 'hint' => '', 'empty' => '', 'foot' => '');

    return '
            <div class="pg-card pg-report-frame">
                <div class="pg-report-frame-head"><h3 class="pg-report-frame-title">' . h($title) . '</h3>' . (($note !== '') ? '<span class="pg-report-frame-note">' . h($note) . '</span>' : '')
        . (($parts['end'] !== '') ? '<div class="pg-visitors-card-end">' . $parts['end'] . '</div>' : '') . '</div>
                ' . (($parts['hint'] !== '') ? '<p class="pg-visitors-frame-hint">' . h($parts['hint']) . '</p>' : '')
        . ($rows ? pg_visitors_table($headings, $rows, $opts + array('caption' => $title)) : pg_visitors_empty($parts['empty']))
        . (($parts['foot'] !== '') ? '<div class="pg-visitors-frame-foot">' . $parts['foot'] . '</div>' : '') . '
            </div>';
}
