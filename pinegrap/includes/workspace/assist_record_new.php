<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - new records and products of an assistant's job (the
 * "Complete with an assistant" flow box): the change kinds record_new and
 * product_new, the tool propose_record, their difference drawer, and the
 * checklist of the box's instruction (its "[ ]" lines) with the card row
 * that counts the checks met.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Checks one instruction holds at most. */
define('WS_ASSIST_CHECKS_MAX', 20);

/**
 * The checklist of an instruction: every line starting with "[ ]" (spaces
 * before it allowed) is a check, its text the rest of the line. A line
 * with no text after the mark is not a check. Pure.
 *
 * @param mixed $instruction
 * @return string[]
 */
function ws_assist_checklist($instruction)
{
    $out = array();

    foreach (preg_split('/\R/u', is_scalar($instruction) ? (string) $instruction : '') as $line) {
        if (!preg_match('/^\s*\[ \]\s*(.*)$/u', $line, $m)) {
            continue;
        }

        $text = trim(preg_replace('/\s+/u', ' ', $m[1]));

        if (($text !== '') && (count($out) < WS_ASSIST_CHECKS_MAX)) {
            $out[] = mb_substr($text, 0, 255);
        }
    }

    return $out;
}
