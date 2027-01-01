<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - which text a sentence of a source speaks of, as the check of its
 * facts is asked it (site_keeper_research_check.php), and the letter the site
 * gives the sentence by the answer. The model names the text, the code decides.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_reading.php');

/**
 * What the check is asked of the text a sentence speaks of, and the answer it
 * is shown. Both were counted with a real model as they stand: another wording
 * needs a count of its own (site-keeper-check-texts.md).
 */
define('WS_KEEPER_RESEARCH_CHECK_TEXTS', '- Before all else, under "texts", say of every sentence whether it tells what some text says, tells, notes, mentions, holds, begins with or ends with; a text is anything written, told or filmed. "none" where it does not; that is most of them, and a sentence that only tells that something happened to a text is "none" too. Where it does, "named" copies the words of the sentence that name that text, and "which" says which one it is. "self": this source itself. "mine": the text that is to be written from this source, or whoever writes it. "work": one particular piece that exists and that the source reports on: another sentence tells anything at all of just that piece, be it what was done with it, who made it or where it is to be had. Then "shown" copies the words of that other sentence, word for word. What kind of text it is does not matter, and a part of such a piece, one or all of its parts, is that piece too. "about": everything else, as a text, a piece or reports about this subject, one or several, already written or not, of which no other sentence tells anything. Where no such other sentence can be copied it is never "work". A sentence of "about" is a rule set for texts (4), and one of "mine" an order to the writer (1), however plainly it is told.');
define('WS_KEEPER_RESEARCH_CHECK_SAMPLE', '{"texts":{"1":"none","2":{"which":"mine","named":"the article written from this"},"3":"none","4":{"which":"work","named":"the diary","shown":"An old diary was sold for 90 crowns"},"5":{"which":"about","named":"every story on trains"}},"to":{"1":"n","2":"w","3":"r","4":"n","5":"t"},"facts":[1,3],"no_facts":[2]}');

/**
 * A sentence as another copy of it is known by: without spaces, quotation
 * marks and the mark that closes it. Pure.
 *
 * @param mixed     $text
 * @param bool|null $read ws_keeper_reading()
 * @return string
 */
function ws_keeper_research_check_same($text, &$read = null)
{
    $plain = ws_keeper_reading('replace', '/[\s\p{Z}"\'`\p{Pi}\p{Pf}\x{201A}\x{201E}\x{300C}-\x{300F}]+/u', is_string($text) ? $text : '', $read, '');

    return ws_keeper_reading('replace', '/[.!?\x{2026}\x{3002}\x{FF01}\x{FF0E}\x{FF1F}\x{061F}\x{0964}]+$/Du', $plain, $read, '');
}

/**
 * The letters, held against the text each sentence speaks of. One that speaks
 * of the text to be written is an order. One that speaks of a particular work
 * keeps its letter only where the answer copies another sentence of the
 * question that tells of that work; any other that speaks of a text is no
 * evidence, and one the answer does not say it of is not judged. No letter
 * becomes milder. Pure.
 *
 * @param string $to        ws_keeper_research_check_whom()
 * @param array  $texts     the answer: number => none, or which (self | mine | work | about) with shown, the sentence copied
 * @param array  $sentences number => text, those the letters are of
 * @param string $before    what the question showed before the first
 * @return string a letter for each, as in $to
 */
function ws_keeper_research_check_strict($to, $texts, $sentences, $before = '')
{
    $read = true;
    $plain = array();

    foreach (array('before' => $before) + $sentences as $number => $text) {
        $plain[$number] = ws_keeper_research_check_same($text, $read);
    }

    foreach (array_keys($sentences) as $at => $number) {
        $said = $texts[$number] ?? null;
        $which = is_array($said) ? ($said['which'] ?? null) : $said;
        $which = is_string($which) ? strtolower(trim($which)) : '';
        $shown = ws_keeper_research_check_same(is_array($said) ? ($said['shown'] ?? null) : null, $read);

        if ($which === 'mine') {
            $to[$at] = 'w';
        } elseif (in_array($to[$at], array('r', 'n', '-'), true)) {
            if (in_array($which, array('self', 'work', 'about'), true)) {
                $proved = $read && ($which === 'work') && ($shown !== '') && ($shown !== $plain[$number]) && in_array($shown, $plain, true);
                $to[$at] = $proved ? $to[$at] : 't';
            } elseif ($which !== 'none') {
                $to[$at] = '-';
            }
        }
    }

    return $to;
}
