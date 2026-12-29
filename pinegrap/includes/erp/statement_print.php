<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the head an account's statement or a till's cash book carries on
 * paper. Edit Account and Edit Till print their movements alone (Ctrl+P):
 * the form, the menus and the buttons stay on the screen, so the sheet says
 * here whose movements they are. The print rules are the "An ERP statement
 * on paper" block of backend.src.css.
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
 * How many movements the table lists and the days they lie between, or ''
 * for a table with none. A table read for a period names the period's own
 * days, also when no movement falls in it.
 *
 * The rows of deposits held follow the others, whatever their days, and the
 * total between the two is no movement.
 *
 * @param array $rows    Rows with a doc_date (Y-m-d)
 * @param array $period  from and to (Y-m-d) the table was read for, '' for none
 * @return string
 */
function erp_statement_print_period($rows, $period = array())
{
    $days = array();

    foreach ($rows as $row) {
        if (empty($row['heading'])) {
            $days[] = (string) $row['doc_date'];
        }
    }

    $from = (string) ($period['from'] ?? '');
    $to = (string) ($period['to'] ?? '');

    if (($from === '') || ($to === '')) {
        if (empty($days)) {
            return '';
        }

        $from = min($days);
        $to = max($days);
    }

    return lang(array('string' => '{var:1} movement(s) between {var:2} and {var:3}', 'vars' => array(
        count($days),
        prepare_form_data_for_output($from, 'date', false),
        prepare_form_data_for_output($to, 'date', false),
    )));
}

/**
 * A movement's description where the sheet's words are not the screen's: the
 * sheet is handed to the customer or the supplier (movement_words.php), the
 * screen is the staff's. The rules are beside the sheet's own in
 * assets/css/backend.src.css.
 *
 * @param string $html    The description as the screen shows it, HTML
 * @param string $stored  The same as plain text
 * @param string $paper   erp_outsider_movement_text()
 * @return string  HTML
 */
function erp_statement_print_words($html, $stored, $paper)
{
    if ((string) $stored === (string) $paper) {
        return $html;
    }

    return '<span class="erp-paper-off">' . $html . '</span><span class="erp-paper-words d-none">' . h($paper) . '</span>';
}

/**
 * The printed head: hidden on the screen, drawn above the table on paper.
 *
 * @param string $document  What the sheet is ("Statement", "Cash Book")
 * @param string $title     Whose movements they are
 * @param array  $facts     Label => plain text; an empty one is left out
 * @param string $printed   When the page was made, as text
 * @return string  HTML
 */
function erp_statement_print_head($document, $title, $facts, $printed)
{
    $issuer = defined('ORGANIZATION_NAME') ? trim((string) constant('ORGANIZATION_NAME')) : '';
    $output_facts = '';

    foreach ($facts as $label => $value) {
        if (trim((string) $value) === '') {
            continue;
        }

        $output_facts .= '<div><dt>' . h($label) . '</dt><dd>' . h($value) . '</dd></div>';
    }

    return '
        <div class="erp-paper-head d-none">
            <div class="erp-paper-line"><span>' . h($issuer) . '</span><span>' . h(lang('Generated at')) . ': ' . h($printed) . '</span></div>
            <div class="erp-paper-document">' . h($document) . '</div>
            <div class="erp-paper-title">' . h($title) . '</div>
            <dl class="erp-paper-facts">' . $output_facts . '</dl>
        </div>';
}
