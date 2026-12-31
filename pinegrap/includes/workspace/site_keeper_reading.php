<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - how a check of the Site keeper reads a text by a pattern. A
 * pattern can give up before a text's end; what it could not read is never
 * taken as clean, so the reading says so and the check answers "wait". Every
 * reading whose answer decides a check goes through here; one that only
 * formats a text does not have to.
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
 * Reads a text by a pattern and says whether it was read to its end. Pure.
 *
 *     $read = true;
 *     $found = ws_keeper_reading('all', $pattern, $text, $read);
 *     return !$found && $read;
 *
 * @param string $how     match | all | replace | split
 * @param string $pattern
 * @param string $text
 * @param bool   $read    set to false where the pattern gave up, never back to
 *                        true: one flag serves several readings of a check
 * @param mixed  $more    replace: the new text, or a closure that makes it;
 *                        the others: the flags of preg_match() and its kin
 * @param int    $at      match and all: where the reading begins
 * @return array|string match: the match; all: the matches, one after another;
 *                      split: the parts; replace: the new text. Empty where
 *                      the pattern found nothing or gave up
 */
function ws_keeper_reading($how, $pattern, $text, &$read, $more = 0, $at = 0)
{
    $read = ($read === null) || $read;
    $text = (string) $text;
    $out = array();

    if ($how === 'match') {
        $done = preg_match($pattern, $text, $out, (int) $more, $at);
    } elseif ($how === 'all') {
        $done = preg_match_all($pattern, $text, $out, PREG_SET_ORDER | (int) $more, $at);
    } elseif ($how === 'split') {
        $done = $out = preg_split($pattern, $text, -1, (int) $more);
    } elseif ($how === 'replace') {
        $done = $out = ($more instanceof Closure) ? preg_replace_callback($pattern, $more, $text) : preg_replace($pattern, (string) $more, $text);
    } else {
        $done = false;
    }

    // Some versions hand back what they had when they gave up.
    if (($done === false) || ($done === null) || (preg_last_error() !== PREG_NO_ERROR)) {
        $read = false;

        return ($how === 'replace') ? '' : array();
    }

    return $out;
}
