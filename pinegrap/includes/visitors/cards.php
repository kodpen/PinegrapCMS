<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cards the tabs of the Visitors screen are put together from, in the
 * look of its Overview tab (overview.php, which draws the figure cards, the
 * chart card and a card's head): a section as a row of cards, a bars card
 * and a table card. A section has no title row of its own: its name is kept
 * for a screen reader and for the anchor of an old address, and each card
 * under it names what it shows.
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
 * A section of cards. Pure.
 *
 * @param string $name  a key of pg_visitors_sections()
 * @param string $title
 * @param string $cards HTML
 * @return string HTML
 */
function pg_visitors_cards($name, $title, $cards)
{
    $anchor = pg_visitors_anchor($name);

    return '
        <section id="' . h($anchor) . '" class="pg-visitors-cards" aria-labelledby="' . h($anchor) . '_heading">
            <h2 class="visually-hidden" id="' . h($anchor) . '_heading">' . h($title) . '</h2>' . $cards . '
        </section>';
}

/**
 * A card with a head. Pure.
 *
 * @param string $title
 * @param string $body HTML
 * @param string $note  text beside the title
 * @param int    $level of the heading
 * @return string HTML
 */
function pg_visitors_card($title, $body, $note = '', $level = 3)
{
    static $cards = 0;

    $id = 'pg_visitors_card_' . ++$cards;

    return '
            <section class="pg-card pg-visitors-card" aria-labelledby="' . $id . '">
                ' . pg_visitors_card_head($id, $title, $note, '', '', $level) . '
                ' . $body . '
            </section>';
}

/**
 * Names, their share of the longest as a bar, and their figures.
 *
 *   label   text
 *   kind    small text after the label, optional
 *   figure  text at the bar's end
 *   share   text after it, '' for none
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

    foreach ($rows as $row) {
        $items .= '
                    <li class="pg-report-bar' . (!empty($row['class']) ? ' ' . h($row['class']) : '') . '"><span class="pg-report-bar-name" title="' . h($row['label']) . '">' . h($row['label']) . (!empty($row['kind']) ? ' <small>· ' . h($row['kind']) . '</small>' : '') . '</span>'
            . '<span class="pg-report-bar-track" aria-hidden="true">' . (($row['width'] > 0) ? '<b style="width:' . h(pg_visitors_card_width($row['width'])) . '%"></b>' : '') . '</span>'
            . '<span class="pg-report-bar-figure">' . h($row['figure']) . '</span><span class="pg-report-bar-share">' . h($row['share']) . '</span></li>';
    }

    return '<ul class="pg-report-bars has-share" aria-label="' . h($label) . '">' . $items . '</ul>';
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
 * A table in its frame: the title, then pg_visitors_table() in the look of
 * the report screen's table.
 *
 * @param string $title
 * @param array  $headings see pg_visitors_table()
 * @param array  $rows
 * @param array  $opts     the same options; 'caption' is the title when not given
 * @param string $note     text beside the title
 * @return string HTML
 */
function pg_visitors_card_table($title, array $headings, array $rows, array $opts = array(), $note = '')
{
    return '
            <div class="pg-card pg-report-frame">
                <div class="pg-report-frame-head"><h3 class="pg-report-frame-title">' . h($title) . '</h3>' . (($note !== '') ? '<span class="pg-report-frame-note">' . h($note) . '</span>' : '') . '</div>
                ' . pg_visitors_table($headings, $rows, $opts + array('caption' => $title, 'report' => true)) . '
            </div>';
}
