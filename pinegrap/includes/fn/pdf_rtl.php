<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Right-to-left letters (Arabic, Persian, Urdu, Kurdish, Pashto, Hebrew) in
 * the PDFs dompdf draws. dompdf writes the characters in the order they are
 * stored, from left to right, and joins no letters. So a document that holds
 * such a letter is prepared in between its two steps:
 *
 *   1. dompdf breaks the lines itself; it only measures a word with the width
 *      of its joined letters (pg_pdf_rtl_metrics, includes/pdf_rtl_metrics.php);
 *   2. before a page is drawn, every line of it gets its joined forms and then
 *      the order it is read in (pg_pdf_rtl_page(), Unicode's bidirectional
 *      algorithm, UAX #9).
 *
 * A document without such a letter is not touched: pg_pdf_rtl_prepare() looks
 * at its text once and does nothing.
 *
 * A paper written in one of these languages is also laid out from right to
 * left. dompdf lays it out from left to right as ever, and what it draws lands
 * on the other side of the sheet (pg_pdf_rtl_canvas, includes/pdf_rtl_canvas.php);
 * a line, a picture and a number keep their own order. The paper asks for it
 * with pg_pdf_rtl_mirror_attr() on its <html>.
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
 * Whether a text holds a letter, digit or mark of a right-to-left script. The
 * same test finds one written as a numeric entity (&#1605;). Pure.
 *
 * @param string $text
 * @return bool
 */
function pg_pdf_rtl_has($text)
{
    $text = (string) $text;

    // U+0590..U+08FF, U+FB1D..U+FDFF and U+FE70..U+FEFE by their bytes, so a
    // text that is not UTF-8 is answered too.
    if (preg_match('/\xD6[\x90-\xBF]|[\xD7-\xDF][\x80-\xBF]|\xE0[\xA0-\xA3][\x80-\xBF]|\xEF(?:\xAC[\x9D-\xBF]|[\xAD-\xB6][\x80-\xBF]|\xB7[\x80-\xBF]|\xB9[\xB0-\xBF]|\xBA[\x80-\xBF]|\xBB[\x80-\xBE])/', $text)) {
        return true;
    }

    if ((strpos($text, '&#') === false) || !preg_match_all('/&#(?:x([0-9a-f]+)|([0-9]+))/i', $text, $entities, PREG_SET_ORDER)) {
        return false;
    }

    foreach ($entities as $entity) {
        $code = ($entity[1] !== '') ? hexdec($entity[1]) : (int) $entity[2];

        if ((($code >= 0x590) && ($code <= 0x8FF)) || (($code >= 0xFB1D) && ($code <= 0xFDFF)) || (($code >= 0xFE70) && ($code <= 0xFEFE))) {
            return true;
        }
    }

    return false;
}

/**
 * Prepare a dompdf document for its right-to-left letters. Called before
 * loadHtml(); a document without one is left as it is.
 *
 * @param \Dompdf\Dompdf $dompdf
 * @param string         $html  what loadHtml() is given
 * @return bool whether the document has such letters
 */
function pg_pdf_rtl_prepare($dompdf, $html)
{
    if (!pg_pdf_rtl_has($html)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/pdf_rtl_metrics.php');

    $mirror = (bool) preg_match('~<html\b[^>]*\sdata-pg-mirror\b~i', (string) $html);

    if ($mirror) {
        require_once(PG_FUNCTIONS_DIR . '/includes/pdf_rtl_canvas.php');

        // dompdf makes its canvas anew for another paper size, by this name.
        $options = $dompdf->getOptions();
        $options->setPdfBackend('pg_pdf_rtl_canvas');
        $dompdf->setOptions($options);
    }

    $metrics = new pg_pdf_rtl_metrics($dompdf->getCanvas(), $dompdf->getOptions());
    $dompdf->setFontMetrics($metrics);
    $dompdf->getCss()->setFontMetrics($metrics);

    $language_rtl = $mirror || preg_match('~<html\b[^>]*\s(?:dir\s*=\s*["\']?rtl\b|lang\s*=\s*["\']?(?:ar|arc|ckb|dv|fa|he|iw|ku-arab|ps|sd|syr|ug|ur|yi)(?![a-z]))~i', (string) $html);

    $callbacks = array(array(
        'event' => 'begin_page_render',
        'f' => function ($body, $canvas, $font_metrics) use ($language_rtl, $mirror) {
            pg_pdf_rtl_page($body, $font_metrics, $language_rtl ? 1 : 0, $mirror);
        },
    ));

    if ($mirror) {
        $callbacks[] = array(
            'event' => 'begin_frame',
            'f' => function ($frame, $canvas) {
                $canvas->pg_list_number = ($frame instanceof \Dompdf\FrameDecorator\ListBullet);
            },
        );
    }

    $dompdf->setCallbacks($callbacks);

    return true;
}

/**
 * What a paper's <html> carries to be laid out from right to left: an
 * attribute for a language read that way, nothing for any other, so the HTML
 * of those stays as it was. Pure.
 *
 * @param string $language the language the paper is written in
 * @return string
 */
function pg_pdf_rtl_mirror_attr($language)
{
    return pg_tr_language_rtl($language) ? ' data-pg-mirror="1"' : '';
}

/**
 * Whether a text of no known language is written from right to left: most of
 * its letters are. Pure.
 *
 * @param string $text plain text
 * @return bool
 */
function pg_pdf_rtl_written($text)
{
    $right = preg_match_all('/(?=\p{L})[\x{590}-\x{8FF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFC}]/u', (string) $text);

    return ($right > 0) && ($right * 2 > preg_match_all('/\p{L}/u', (string) $text));
}

/**
 * The code points of a UTF-8 text. Pure.
 *
 * @param string $text
 * @return int[]
 */
function pg_pdf_rtl_codes($text)
{
    $wide = mb_convert_encoding((string) $text, 'UTF-32BE', 'UTF-8');

    return ($wide === '') ? array() : array_values(unpack('N*', $wide));
}

/**
 * The text of a list of code points. Pure.
 *
 * @param int[] $codes
 * @return string
 */
function pg_pdf_rtl_text(array $codes)
{
    return $codes ? mb_convert_encoding(pack('N*', ...array_values($codes)), 'UTF-8', 'UTF-32BE') : '';
}

/**
 * The joined forms of the Arabic letters Unicode gives a code point to: letter
 * => its first form and how many there are (2: isolated, final; 4: isolated,
 * final, initial, medial, one after the other). Pure.
 *
 * @return array code => array(final, initial, medial), 0 where there is none
 */
function pg_pdf_rtl_forms()
{
    static $forms = null;

    if ($forms !== null) {
        return $forms;
    }

    $two = array(
        0x622 => 0xFE81, 0x623 => 0xFE83, 0x624 => 0xFE85, 0x625 => 0xFE87, 0x627 => 0xFE8D, 0x629 => 0xFE93,
        0x62F => 0xFEA9, 0x630 => 0xFEAB, 0x631 => 0xFEAD, 0x632 => 0xFEAF, 0x648 => 0xFEED,
        0x671 => 0xFB50, 0x688 => 0xFB88, 0x68C => 0xFB84, 0x68D => 0xFB82, 0x68E => 0xFB86, 0x691 => 0xFB8C,
        0x698 => 0xFB8A, 0x6C0 => 0xFBA4, 0x6C5 => 0xFBE0, 0x6C6 => 0xFBD9, 0x6C7 => 0xFBD7, 0x6C8 => 0xFBDB,
        0x6C9 => 0xFBE2, 0x6CB => 0xFBDE, 0x6D2 => 0xFBAE, 0x6D3 => 0xFBB0,
        // The Kurdish and Uyghur letter e has the shape of a heh at a word's
        // end and never joins the letter after it.
        0x6D5 => 0xFEE9,
    );

    $four = array(
        0x626 => 0xFE89, 0x628 => 0xFE8F, 0x62A => 0xFE95, 0x62B => 0xFE99, 0x62C => 0xFE9D, 0x62D => 0xFEA1,
        0x62E => 0xFEA5, 0x633 => 0xFEB1, 0x634 => 0xFEB5, 0x635 => 0xFEB9, 0x636 => 0xFEBD, 0x637 => 0xFEC1,
        0x638 => 0xFEC5, 0x639 => 0xFEC9, 0x63A => 0xFECD, 0x641 => 0xFED1, 0x642 => 0xFED5, 0x643 => 0xFED9,
        0x644 => 0xFEDD, 0x645 => 0xFEE1, 0x646 => 0xFEE5, 0x647 => 0xFEE9, 0x64A => 0xFEF1,
        0x679 => 0xFB66, 0x67A => 0xFB5E, 0x67B => 0xFB52, 0x67E => 0xFB56, 0x67F => 0xFB62, 0x680 => 0xFB5A,
        0x683 => 0xFB76, 0x684 => 0xFB72, 0x686 => 0xFB7A, 0x687 => 0xFB7E, 0x6A4 => 0xFB6A, 0x6A6 => 0xFB6E,
        0x6A9 => 0xFB8E, 0x6AD => 0xFBD3, 0x6AF => 0xFB92, 0x6B1 => 0xFB9A, 0x6B3 => 0xFB96, 0x6BB => 0xFBA0,
        0x6BE => 0xFBAA, 0x6C1 => 0xFBA6, 0x6CC => 0xFBFC, 0x6D0 => 0xFBE4,
    );

    // These two take their forms from two places.
    $forms = array(
        0x649 => array(0xFEF0, 0xFBE8, 0xFBE9),
        0x6BA => array(0xFB9F, 0, 0),
    );

    foreach ($two as $letter => $first) {
        $forms[$letter] = array($first + 1, 0, 0);
    }

    foreach ($four as $letter => $first) {
        $forms[$letter] = array($first + 1, $first + 2, $first + 3);
    }

    return $forms;
}

/**
 * The letter drawn in place of one the font does not hold: the nearest in
 * shape, or 0 for a sign that is left out. A code that is not in the list
 * comes back as it is. Pure.
 *
 * @param int $code
 * @return int
 */
function pg_pdf_rtl_nearest($code)
{
    static $nearest = array(
        0x60D => 0x2F, 0x620 => 0x64A, 0x63B => 0x6A9, 0x63C => 0x6A9, 0x63D => 0x6CC, 0x63E => 0x6CC, 0x63F => 0x6CC,
        0x671 => 0x627, 0x672 => 0x623, 0x673 => 0x625, 0x675 => 0x623, 0x676 => 0x624, 0x677 => 0x6C7, 0x678 => 0x626,
        0x6C0 => 0x647, 0x6C1 => 0x647, 0x6C2 => 0x647, 0x6C3 => 0x629, 0x6C4 => 0x648, 0x6C5 => 0x648, 0x6C9 => 0x6C6,
        0x6CA => 0x648, 0x6CD => 0x6CC, 0x6CF => 0x648, 0x6D1 => 0x6D0, 0x6D2 => 0x6CC, 0x6D3 => 0x626, 0x6D4 => 0x2E,
        0x6EE => 0x62F, 0x6EF => 0x631, 0x6FF => 0x647,
    );

    if (isset($nearest[$code])) {
        return $nearest[$code];
    }

    return (pg_pdf_rtl_class($code) === 'NSM') ? 0 : $code;
}

/**
 * The bidirectional class of a character (UAX #9, table 4), exact for the
 * characters a document's text can hold. The embedding and override signs are
 * read as BN: they are never drawn. Pure.
 *
 * @param int $code
 * @return string L R AL EN AN ES ET CS NSM B WS ON BN LRI RLI FSI PDI
 */
function pg_pdf_rtl_class($code)
{
    static $classes = array();

    if (isset($classes[$code])) {
        return $classes[$code];
    }

    return $classes[$code] = pg_pdf_rtl_class_read($code);
}

/**
 * pg_pdf_rtl_class() without its memory. Pure.
 *
 * @param int $code
 * @return string
 */
function pg_pdf_rtl_class_read($code)
{
    static $signs = array(
        0x0A => 'B', 0x0D => 'B', 0x2029 => 'B', 0x09 => 'WS', 0x0B => 'WS', 0x0C => 'WS', 0x20 => 'WS', 0x2028 => 'WS',
        0x1680 => 'WS', 0x205F => 'WS', 0x3000 => 'WS', 0xA0 => 'CS', 0x202F => 'CS',
        0x2B => 'ES', 0x2D => 'ES', 0x207A => 'ES', 0x207B => 'ES', 0x208A => 'ES', 0x208B => 'ES', 0x2212 => 'ES', 0xFB29 => 'ES',
        0x2C => 'CS', 0x2E => 'CS', 0x2F => 'CS', 0x3A => 'CS', 0x60C => 'CS', 0x2044 => 'CS',
        0x23 => 'ET', 0x24 => 'ET', 0x25 => 'ET', 0xA2 => 'ET', 0xA3 => 'ET', 0xA4 => 'ET', 0xA5 => 'ET', 0xB0 => 'ET', 0xB1 => 'ET',
        0x609 => 'ET', 0x60A => 'ET', 0x66A => 'ET', 0x212E => 'ET', 0x2213 => 'ET',
        0xB2 => 'EN', 0xB3 => 'EN', 0xB9 => 'EN', 0x2070 => 'EN',
        0x66B => 'AN', 0x66C => 'AN', 0x6DD => 'AN', 0x8E2 => 'AN',
        0x200E => 'L', 0x200F => 'R', 0x61C => 'AL', 0xAD => 'BN', 0xFEFF => 'BN',
        0x2066 => 'LRI', 0x2067 => 'RLI', 0x2068 => 'FSI', 0x2069 => 'PDI',
        0x606 => 'ON', 0x607 => 'ON', 0x60E => 'ON', 0x60F => 'ON', 0x6DE => 'ON', 0x6E9 => 'ON', 0xFD3E => 'ON', 0xFD3F => 'ON',
    );

    if (isset($signs[$code])) {
        return $signs[$code];
    }

    if ((($code >= 0x30) && ($code <= 0x39)) || (($code >= 0x6F0) && ($code <= 0x6F9)) || (($code >= 0x2074) && ($code <= 0x2079)) || (($code >= 0x2080) && ($code <= 0x2089))) {
        return 'EN';
    }

    if ((($code >= 0x660) && ($code <= 0x669)) || (($code >= 0x600) && ($code <= 0x605))) {
        return 'AN';
    }

    if ((($code >= 0x20A0) && ($code <= 0x20CF)) || (($code >= 0x2030) && ($code <= 0x2034))) {
        return 'ET';
    }

    if (($code >= 0x2000) && ($code <= 0x200A)) {
        return 'WS';
    }

    if (($code < 0x20) || (($code >= 0x7F) && ($code <= 0x9F)) || (($code >= 0x200B) && ($code <= 0x200D)) || (($code >= 0x202A) && ($code <= 0x202E)) || (($code >= 0x2060) && ($code <= 0x206F))) {
        return 'BN';
    }

    if ($code < 0x80) {
        return ((($code >= 0x41) && ($code <= 0x5A)) || (($code >= 0x61) && ($code <= 0x7A))) ? 'L' : 'ON';
    }

    $character = pg_pdf_rtl_text(array($code));

    if (preg_match('/^[\p{Mn}\p{Me}]$/u', $character)) {
        return 'NSM';
    }

    if ((($code >= 0x590) && ($code <= 0x5FF)) || (($code >= 0x7C0) && ($code <= 0x85F)) || (($code >= 0xFB1D) && ($code <= 0xFB4F))) {
        return 'R';
    }

    if ((($code >= 0x606) && ($code <= 0x7BF)) || (($code >= 0x860) && ($code <= 0x8FF)) || (($code >= 0xFB50) && ($code <= 0xFDFF)) || (($code >= 0xFE70) && ($code <= 0xFEFE))) {
        return 'AL';
    }

    return preg_match('/^[\p{L}\p{N}\p{Mc}\p{Co}]$/u', $character) ? 'L' : 'ON';
}

/**
 * The letters of a line in their joined forms: the letter at place i becomes
 * the form it has between its neighbours, a lam with the alef after it becomes
 * one sign, and signs that are never seen (joiners, direction marks) go. A
 * form the font lacks is not taken: the letter stays in its plain form and its
 * neighbours do not reach out to it. Pure.
 *
 * @param int[]         $codes    a line's characters in the order they are read
 * @param callable|null $supports function (int $code): bool, whether the font
 *                                has the character; null: it has every one
 * @return array place => code, in the same order; a place that is gone is missing
 */
function pg_pdf_rtl_join(array $codes, $supports = null)
{
    static $ligatures = array(0x622 => 0xFEF5, 0x623 => 0xFEF7, 0x625 => 0xFEF9, 0x627 => 0xFEFB);

    $forms = pg_pdf_rtl_forms();
    $drawn = array();
    // The letters alone, without the marks on them: place, code, and whether
    // the letter reaches to the one before it and to the one after it.
    $letters = array();
    $broken = false;

    foreach ($codes as $place => $code) {
        if (($code >= 0x590) && ($supports !== null) && !$supports($code)) {
            $class = pg_pdf_rtl_class($code);

            if (($class === 'AL') || ($class === 'R') || ($class === 'NSM') || ($class === 'CS')) {
                $code = pg_pdf_rtl_nearest($code);

                if (($code === 0) || !$supports($code)) {
                    if ($code !== 0) {
                        $drawn[$place] = $codes[$place];
                        $letters[] = array($place, 0, false, false);
                    }

                    continue;
                }
            }
        }

        if ($code === 0x200D) {
            // A joiner makes the letter beside it reach out to nothing.
            $letters[] = array($place, 0, true, true);
            continue;
        }

        if (($code === 0x200C) || ($code === 0x200B)) {
            $letters[] = array($place, 0, false, false);
            continue;
        }

        $class = ($code < 0x80) ? '' : pg_pdf_rtl_class($code);

        if (($code === 0x200E) || ($code === 0x200F) || ($code === 0x61C) || (($class === 'BN') && ($code !== 0xAD)) || (substr($class, -1) === 'I')) {
            continue;
        }

        $drawn[$place] = $code;

        if ($class === 'NSM') {
            continue;
        }

        if ($code === 0x640) {
            $letters[] = array($place, 0, true, true);
            continue;
        }

        if (!isset($forms[$code])) {
            $letters[] = array($place, 0, false, false);
            continue;
        }

        list($final, $initial, $medial) = $forms[$code];

        if ($supports !== null) {
            $final = ($final && $supports($final)) ? $final : 0;
            $initial = ($initial && $final && $supports($initial) && $supports($medial)) ? $initial : 0;
        }

        $letters[] = array($place, $code, $final !== 0, $initial !== 0);
    }

    $count = count($letters);

    for ($i = 0; $i < $count; $i++) {
        list($place, $code, $backward, $forward) = $letters[$i];

        if ($code === 0) {
            continue;
        }

        $before = $backward && ($i > 0) && $letters[$i - 1][3];
        $after = $forward && ($i + 1 < $count) && $letters[$i + 1][2];

        if (($code === 0x644) && $after && isset($ligatures[$letters[$i + 1][1]])) {
            $ligature = $ligatures[$letters[$i + 1][1]] + ($before ? 1 : 0);

            if (($supports === null) || $supports($ligature)) {
                $drawn[$place] = $ligature;
                unset($drawn[$letters[$i + 1][0]]);
                $i++;
                continue;
            }
        }

        if ($before || $after) {
            $drawn[$place] = $before ? $forms[$code][$after ? 2 : 0] : $forms[$code][1];
        }
    }

    return $drawn;
}

/**
 * The places of a paragraph's text that are read from left to right as one
 * piece, whatever stands around them: a telephone number in groups, a date
 * written with the year first, an amount with its sign, "3B". Between Arabic
 * letters the algorithm alone would turn their parts round. Pure.
 *
 * @param string $text
 * @return array place => true, counted in characters
 */
function pg_pdf_rtl_figures($text)
{
    $places = array();
    $text = (string) $text;

    if (!preg_match('/\p{Nd}/u', $text)) {
        return $places;
    }

    $start = '(?<![\p{L}\p{N}.,\/:+\x{2212}-])';
    $patterns = array(
        // "+971 50 123 4567", "00971 4 ...", "(04) 123 4567", "800 1234",
        // "555-123-4567": seven digits or more in two groups or more.
        $start . '(?=(?:[ ().\x{A0}+-]{0,3}\p{Nd}){7})(?:\+\p{Nd}{1,4}|\(?[0\x{660}\x{6F0}]\p{Nd}{1,5}|[8\x{668}\x{6F8}][0\x{660}\x{6F0}]{2}|\p{Nd}{3}(?=-))(?:(?:\)[ -]?|[ ]\(|[ \x{A0}.-])\p{Nd}{1,8}){1,6}(?![\p{Nd}\/:])',
        // "2026-12-24", "2026-12-24 15:30".
        $start . '\p{Nd}{1,4}([-.\/])\p{Nd}{1,2}\1\p{Nd}{1,4}(?:[T ]\p{Nd}{1,2}:\p{Nd}{2}(?::\p{Nd}{2})?)?(?![\p{L}\p{N}])',
        // "-$36.50", "$-36.50", "−36,50".
        $start . '(?=[^\p{Nd}]*[+\x{2212}\p{Sc}-])(?:[+\x{2212}-]?(?:\p{Sc}[ \x{A0}]?)?|\p{Sc}[ \x{A0}]?[+\x{2212}-])\p{Nd}[\p{Nd}.,\x{A0}\x{202F}\x{66B}\x{66C}]*(?<=\p{Nd})',
        // "3B", "12/3B".
        $start . '\p{Nd}+(?:[\/-]\p{Nd}+)?\p{Latin}+(?![\p{L}\p{N}])',
    );

    foreach ($patterns as $pattern) {
        if (!preg_match_all('/' . $pattern . '/u', $text, $found, PREG_OFFSET_CAPTURE)) {
            continue;
        }

        foreach ($found[0] as $figure) {
            $first = mb_strlen(substr($text, 0, $figure[1]), 'UTF-8');
            $last = $first + mb_strlen($figure[0], 'UTF-8');

            for ($place = $first; $place < $last; $place++) {
                $places[$place] = true;
            }
        }
    }

    return $places;
}

/**
 * The direction a run of classes is read in by its first letter, what stands
 * inside an isolate passed over (UAX #9, P2 and P3). Pure.
 *
 * @param string[] $classes
 * @param int      $from
 * @param int      $fallback 0 or 1, for a run without a letter
 * @param bool     $isolate  stop at the sign that closes the isolate
 * @return int 0 from left to right, 1 from right to left
 */
function pg_pdf_rtl_first_strong(array $classes, $from, $fallback, $isolate = false)
{
    $depth = 0;

    for ($i = $from, $count = count($classes); $i < $count; $i++) {
        $class = $classes[$i];

        if (($class === 'LRI') || ($class === 'RLI') || ($class === 'FSI')) {
            $depth++;
        } elseif ($class === 'PDI') {
            if ($depth > 0) {
                $depth--;
            } elseif ($isolate) {
                break;
            }
        } elseif (($depth === 0) && (($class === 'L') || ($class === 'R') || ($class === 'AL'))) {
            return ($class === 'L') ? 0 : 1;
        }
    }

    return $fallback;
}

/**
 * The embedding level of every character of a paragraph: an even one is read
 * from left to right, an odd one from right to left (UAX #9 without the
 * embedding and override signs, which a document does not use). Pure.
 *
 * @param int[]    $codes
 * @param string[] $classes pg_pdf_rtl_class() of each
 * @param int      $base    the paragraph's own direction, 0 or 1
 * @return int[]
 */
function pg_pdf_rtl_levels(array $codes, array $classes, $base)
{
    $count = count($codes);
    $levels = array();
    // Runs of one level, those before and after an isolate joined (BD13).
    $sequences = array(array());
    $edges = array(array($base, $base));
    $stack = array(array($base, 0));

    for ($i = 0; $i < $count; $i++) {
        $class = $classes[$i];
        $top = count($stack) - 1;

        if ($class === 'BN') {
            $levels[$i] = $stack[$top][0];
            continue;
        }

        if ($class === 'PDI') {
            if ($top > 0) {
                array_pop($stack);
                $top--;
            }

            $levels[$i] = $stack[$top][0];
            $sequences[$stack[$top][1]][] = $i;
            continue;
        }

        $levels[$i] = $stack[$top][0];
        $sequences[$stack[$top][1]][] = $i;

        if (($class === 'LRI') || ($class === 'RLI') || ($class === 'FSI')) {
            $rtl = ($class === 'FSI') ? pg_pdf_rtl_first_strong($classes, $i + 1, 0, true) : (($class === 'RLI') ? 1 : 0);
            $level = $stack[$top][0] + 1;
            $level += (($level & 1) === $rtl) ? 0 : 1;

            // Deeper than the algorithm goes: read as part of what is around it.
            if ($level > 125) {
                $level = $stack[$top][0];
            }

            $sequences[] = array();
            $edges[] = array($stack[$top][0], $stack[$top][0]);
            $stack[] = array($level, count($sequences) - 1);
        }
    }

    foreach ($sequences as $number => $places) {
        if ($places) {
            pg_pdf_rtl_resolve($codes, $classes, $places, $levels, max($edges[$number][0], $levels[$places[0]]) & 1);
        }
    }

    return $levels;
}

/**
 * The levels of one run (UAX #9, W1 to W7, N0 to N2, I1 and I2). Pure.
 *
 * @param int[]    $codes
 * @param string[] $classes
 * @param int[]    $places  the run's places, all of one level
 * @param int[]    $levels  written here
 * @param int      $edge    the direction outside the run, 0 or 1
 */
function pg_pdf_rtl_resolve(array $codes, array $classes, array $places, array &$levels, $edge)
{
    $level = $levels[$places[0]];
    $own = ($level & 1) ? 'R' : 'L';
    $edge = $edge ? 'R' : 'L';
    $count = count($places);
    $types = array();
    $previous = $edge;
    $strong = $edge;

    // W1 to W3.
    foreach ($places as $k => $place) {
        $type = $classes[$place];

        if ($type === 'NSM') {
            $type = in_array($previous, array('LRI', 'RLI', 'FSI', 'PDI'), true) ? 'ON' : $previous;
        }

        $previous = $type;

        if (($type === 'L') || ($type === 'R') || ($type === 'AL')) {
            $strong = $type;
        } elseif (($type === 'EN') && ($strong === 'AL')) {
            $type = 'AN';
        }

        $types[$k] = ($type === 'AL') ? 'R' : $type;
    }

    // W4: one separator between two numbers of the same kind.
    for ($k = 1; $k < $count - 1; $k++) {
        $around = $types[$k - 1];

        if (($around === $types[$k + 1]) && ((($around === 'EN') && (($types[$k] === 'ES') || ($types[$k] === 'CS'))) || (($around === 'AN') && ($types[$k] === 'CS')))) {
            $types[$k] = $around;
        }
    }

    // W5 to W7.
    for ($k = 0; $k < $count; $k++) {
        if ($types[$k] === 'ET') {
            $end = $k;

            while (($end < $count) && ($types[$end] === 'ET')) {
                $end++;
            }

            $type = ((($k > 0) && ($types[$k - 1] === 'EN')) || (($end < $count) && ($types[$end] === 'EN'))) ? 'EN' : 'ON';

            for (; $k < $end; $k++) {
                $types[$k] = $type;
            }

            $k--;
        } elseif (($types[$k] === 'ES') || ($types[$k] === 'CS')) {
            $types[$k] = 'ON';
        }
    }

    $strong = $edge;

    for ($k = 0; $k < $count; $k++) {
        if (($types[$k] === 'L') || ($types[$k] === 'R')) {
            $strong = $types[$k];
        } elseif (($types[$k] === 'EN') && ($strong === 'L')) {
            $types[$k] = 'L';
        }
    }

    pg_pdf_rtl_brackets($codes, $classes, $places, $types, $own, $edge);

    // N1 and N2: what is neither letter nor number goes with its neighbours
    // when both read the same way, else with the run.
    for ($k = 0; $k < $count; $k++) {
        if (($types[$k] === 'L') || ($types[$k] === 'R') || ($types[$k] === 'EN') || ($types[$k] === 'AN')) {
            continue;
        }

        $end = $k;

        while (($end < $count) && !in_array($types[$end], array('L', 'R', 'EN', 'AN'), true)) {
            $end++;
        }

        $left = ($k > 0) ? (($types[$k - 1] === 'L') ? 'L' : 'R') : $edge;
        $right = ($end < $count) ? (($types[$end] === 'L') ? 'L' : 'R') : $edge;

        for (; $k < $end; $k++) {
            $types[$k] = ($left === $right) ? $left : $own;
        }

        $k--;
    }

    foreach ($places as $k => $place) {
        if ($level & 1) {
            $levels[$place] = $level + (($types[$k] === 'R') ? 0 : 1);
        } else {
            $levels[$place] = $level + (($types[$k] === 'L') ? 0 : (($types[$k] === 'R') ? 1 : 2));
        }
    }
}

/**
 * The characters that are drawn the other way round in a run read from right
 * to left. Pure.
 *
 * @return array code => code
 */
function pg_pdf_rtl_mirrors()
{
    static $mirrors = null;

    if ($mirrors === null) {
        $mirrors = array();

        foreach (array('()', '[]', '{}', '<>', '«»', '‹›', '≤≥', '⟨⟩', '❨❩', '⟦⟧', '⁅⁆', '≪≫') as $pair) {
            list($open, $close) = pg_pdf_rtl_codes($pair);
            $mirrors[$open] = $close;
            $mirrors[$close] = $open;
        }
    }

    return $mirrors;
}

/**
 * A pair of brackets reads the way of what stands inside it (UAX #9, N0). Pure.
 *
 * @param int[]    $codes
 * @param string[] $classes
 * @param int[]    $places
 * @param string[] $types   written here
 * @param string   $own     the run's direction, L or R
 * @param string   $edge    the direction outside the run, L or R
 */
function pg_pdf_rtl_brackets(array $codes, array $classes, array $places, array &$types, $own, $edge)
{
    static $open = array(0x28 => 0x29, 0x5B => 0x5D, 0x7B => 0x7D, 0x2045 => 0x2046, 0x27E8 => 0x27E9, 0x27E6 => 0x27E7, 0x2768 => 0x2769);

    $stack = array();
    $pairs = array();

    foreach ($places as $k => $place) {
        if ($types[$k] !== 'ON') {
            continue;
        }

        $code = $codes[$place];

        if (isset($open[$code])) {
            if (count($stack) >= 63) {
                break;
            }

            $stack[] = array($open[$code], $k);
        } elseif (in_array($code, $open, true)) {
            for ($i = count($stack) - 1; $i >= 0; $i--) {
                if ($stack[$i][0] === $code) {
                    $pairs[$stack[$i][1]] = $k;
                    array_splice($stack, $i);
                    break;
                }
            }
        }
    }

    ksort($pairs);
    $count = count($places);

    foreach ($pairs as $first => $last) {
        $same = false;
        $other = false;

        for ($k = $first + 1; $k < $last; $k++) {
            $type = in_array($types[$k], array('R', 'EN', 'AN'), true) ? 'R' : $types[$k];

            if ($type === $own) {
                $same = true;
                break;
            }

            $other = $other || ($type === 'L') || ($type === 'R');
        }

        if (!$same && !$other) {
            continue;
        }

        $direction = $own;

        if (!$same) {
            $before = $edge;

            for ($k = $first - 1; $k >= 0; $k--) {
                if (in_array($types[$k], array('L', 'R', 'EN', 'AN'), true)) {
                    $before = ($types[$k] === 'L') ? 'L' : 'R';
                    break;
                }
            }

            $direction = ($before !== $own) ? $before : $own;
        }

        foreach (array($first, $last) as $bracket) {
            $types[$bracket] = $direction;

            // A mark on the bracket goes with it.
            for ($k = $bracket + 1; ($k < $count) && ($classes[$places[$k]] === 'NSM'); $k++) {
                $types[$k] = $direction;
            }
        }
    }
}

/**
 * The places of a line in the order they are seen in from left to right
 * (UAX #9, L1 and L2). Pure.
 *
 * @param int[]    $levels  place => level, the line's places alone
 * @param string[] $classes place => class
 * @param int      $base    the paragraph's direction
 * @return int[] places
 */
function pg_pdf_rtl_order(array $levels, array $classes, $base)
{
    $places = array_keys($levels);

    // Space at the line's end belongs to the paragraph, not to its last run.
    for ($k = count($places) - 1; $k >= 0; $k--) {
        if (!in_array($classes[$places[$k]], array('WS', 'B', 'BN', 'LRI', 'RLI', 'FSI', 'PDI'), true)) {
            break;
        }

        $levels[$places[$k]] = $base;
    }

    $highest = $levels ? max($levels) : 0;
    $count = count($places);

    for ($level = $highest; $level > 0; $level--) {
        for ($k = 0; $k < $count; $k++) {
            if ($levels[$places[$k]] < $level) {
                continue;
            }

            $end = $k;

            while (($end < $count) && ($levels[$places[$end]] >= $level)) {
                $end++;
            }

            array_splice($places, $k, $end - $k, array_reverse(array_slice($places, $k, $end - $k)));
            $k = $end;
        }
    }

    return $places;
}

/**
 * One line of plain text as it is drawn from left to right: letters joined,
 * right-to-left runs turned, brackets mirrored. For a text that is not broken
 * into lines. Pure.
 *
 * @param string        $text
 * @param callable|null $supports see pg_pdf_rtl_join()
 * @param int|null      $base     0 or 1; null: by the text's first letter
 * @return string
 */
function pg_pdf_rtl_line($text, $supports = null, $base = null)
{
    if (!pg_pdf_rtl_has($text)) {
        return (string) $text;
    }

    $codes = pg_pdf_rtl_codes($text);

    if (!$codes) {
        return (string) $text;
    }

    list($levels, $classes, $base) = pg_pdf_rtl_paragraph($codes, $text, $base, 0);
    $drawn = pg_pdf_rtl_join($codes, $supports);
    $seen = array();

    foreach (pg_pdf_rtl_order($levels, $classes, $base) as $place) {
        if (isset($drawn[$place])) {
            $seen[] = pg_pdf_rtl_mirrored($drawn[$place], $levels[$place]);
        }
    }

    return pg_pdf_rtl_text($seen);
}

/**
 * An SVG picture whose texts are drawn from left to right as they stand: the
 * PDF writer breaks no line in it, so each text is one line. Pure.
 *
 * @param string $svg
 * @return string
 */
function pg_pdf_rtl_svg($svg)
{
    if (!pg_pdf_rtl_has($svg)) {
        return (string) $svg;
    }

    $drawn = preg_replace_callback('~<(style|script)\b.*?</\1\s*+>(*SKIP)(*FAIL)|<!--.*?-->(*SKIP)(*FAIL)|(?<=>)[^<>]++(?=<)~is', function ($match) {
        return pg_pdf_rtl_has($match[0]) ? h(pg_pdf_rtl_line(html_entity_decode($match[0], ENT_QUOTES | ENT_XML1, 'UTF-8'))) : $match[0];
    }, $svg);

    return ($drawn === null) ? (string) $svg : $drawn;
}

/**
 * A character as it is drawn on its level. Pure.
 *
 * @param int $code
 * @param int $level
 * @return int
 */
function pg_pdf_rtl_mirrored($code, $level)
{
    $mirrors = pg_pdf_rtl_mirrors();

    return (($level & 1) && isset($mirrors[$code])) ? $mirrors[$code] : $code;
}

/**
 * Levels, classes and direction of a paragraph. Pure.
 *
 * @param int[]    $codes
 * @param string   $text     the same characters as a text
 * @param int|null $base     null: by its first letter
 * @param int      $fallback the direction of a paragraph without a letter
 * @return array (levels, classes, direction)
 */
function pg_pdf_rtl_paragraph(array $codes, $text, $base, $fallback)
{
    $classes = array_map('pg_pdf_rtl_class', $codes);

    if ($base === null) {
        $base = pg_pdf_rtl_first_strong($classes, 0, $fallback);
    }

    $figured = $classes;

    foreach (pg_pdf_rtl_figures($text) as $place => $unused) {
        $figured[$place] = 'L';
    }

    return array(pg_pdf_rtl_levels($codes, $figured, $base), $classes, $base);
}

/**
 * Every line of a laid out page in the order it is seen in. dompdf calls it
 * when the page is broken into lines and nothing of it is drawn yet.
 *
 * @param \Dompdf\Frame $frame
 * @param pg_pdf_rtl_metrics $metrics
 * @param int           $fallback the document's own direction, 0 or 1
 * @param bool          $mirror   whether the page is drawn on pg_pdf_rtl_canvas
 */
function pg_pdf_rtl_page($frame, $metrics, $fallback, $mirror = false)
{
    if ($frame instanceof \Dompdf\FrameDecorator\Block) {
        $lines = array();

        foreach ($frame->get_line_boxes() as $line) {
            $frames = $line->get_frames();

            if ($frames) {
                $lines[] = $frames;
                $last = end($frames);
            }

            // A line break ends the paragraph, one of its own in a text that
            // keeps them (white-space: pre-line) as well.
            if ($line->br || ($frames && $last->is_text_node() && (substr($last->get_text(), -1) === "\n"))) {
                pg_pdf_rtl_lines($frame, $lines, $metrics, $fallback, $mirror);
                $lines = array();
            }
        }

        if ($lines) {
            pg_pdf_rtl_lines($frame, $lines, $metrics, $fallback, $mirror);
        }
    }

    // A line's frames are cut in pieces above, so the list is taken now.
    $children = array();

    foreach ($frame->get_children() as $child) {
        $children[] = $child;
    }

    foreach ($children as $child) {
        if (!$child->is_text_node()) {
            pg_pdf_rtl_page($child, $metrics, $fallback, $mirror);
        }
    }
}

/**
 * The direction signs an element's own direction stands for around its text:
 * <bdi> and an inline element with a dir attribute are set apart from what is
 * around them.
 *
 * @param \Dompdf\Frame $frame a frame of a line
 * @param \Dompdf\Frame $block the block it stands in
 * @return array list of array(element, sign), the outermost first
 */
function pg_pdf_rtl_isolates($frame, $block)
{
    $isolates = array();

    for ($parent = $frame->get_parent(); $parent && ($parent !== $block); $parent = $parent->get_parent()) {
        $node = $parent->get_node();

        if (!($node instanceof \DOMElement)) {
            continue;
        }

        $direction = strtolower($node->getAttribute('dir'));

        if (($direction !== '') || (strtolower($node->nodeName) === 'bdi')) {
            array_unshift($isolates, array($node->getAttribute('frame_id') . '/' . $direction . '/' . $node->getNodePath(), ($direction === 'rtl') ? 0x2067 : (($direction === 'ltr') ? 0x2066 : 0x2068)));
        }
    }

    return $isolates;
}

/**
 * Where a line's parts begin and end when it is put together from several
 * ("Carrier  Tax ID: 55", "Shop · Invoice 12"): the document templates set
 * them apart with a hard space beside a space or a middle dot, which nobody
 * types inside a name. Each part keeps its own direction, and the parts follow
 * each other in the document's. Pure.
 *
 * @param string $text
 * @return array list of array(first place, place after the last) in
 *               characters; empty when the text is one part
 */
function pg_pdf_rtl_parts($text)
{
    if (!preg_match_all('/(?:[ ]\x{A0}|\x{A0}[ \x{B7}])[ \x{A0}\x{B7}]*/u', (string) $text, $found, PREG_OFFSET_CAPTURE)) {
        return array();
    }

    $parts = array();
    $from = 0;

    foreach ($found[0] as $gap) {
        $to = mb_strlen(substr($text, 0, $gap[1]), 'UTF-8');

        if ($to > $from) {
            $parts[] = array($from, $to);
        }

        $from = $to + mb_strlen($gap[0], 'UTF-8');
    }

    $end = mb_strlen($text, 'UTF-8');

    if ($end > $from) {
        $parts[] = array($from, $end);
    }

    return (count($parts) > 1) ? $parts : array();
}

/**
 * The lines of one paragraph, joined and in the order they are seen in.
 *
 * @param \Dompdf\Frame $block
 * @param array         $lines    lists of a line's frames, in reading order
 * @param pg_pdf_rtl_metrics $metrics
 * @param int           $fallback
 * @param bool          $mirror
 */
function pg_pdf_rtl_lines($block, array $lines, $metrics, $fallback, $mirror = false)
{
    $text = '';

    foreach ($lines as $frames) {
        foreach ($frames as $frame) {
            $text .= $frame->is_text_node() ? $frame->get_text() : '';
        }
    }

    // On a mirrored page the parts of a Latin line follow each other from right
    // to left too.
    if (!pg_pdf_rtl_has($text) && (!$mirror || !pg_pdf_rtl_parts($text))) {
        foreach ($mirror ? $lines : array() as $frames) {
            pg_pdf_rtl_line_turn($block, $frames, pg_pdf_rtl_line_edges($frames));
        }

        return;
    }

    // The paragraph as one text: place => character, its line and its frame.
    $codes = array();
    $owners = array();
    $inside = array();

    foreach ($lines as $number => $frames) {
        if ($number > 0) {
            // The space the line was broken at is no longer in it.
            $codes[] = 0x20;
            $owners[] = null;
        }

        foreach ($frames as $index => $frame) {
            $isolates = pg_pdf_rtl_isolates($frame, $block);
            $common = 0;

            while (isset($isolates[$common], $inside[$common]) && ($isolates[$common] === $inside[$common])) {
                $common++;
            }

            for ($i = count($inside); $i > $common; $i--) {
                $codes[] = 0x2069;
                $owners[] = null;
            }

            for ($i = $common; $i < count($isolates); $i++) {
                $codes[] = $isolates[$i][1];
                $owners[] = null;
            }

            $inside = $isolates;

            // A picture counts as one sign.
            foreach ($frame->is_text_node() ? pg_pdf_rtl_codes($frame->get_text()) : array(0xFFFC) as $code) {
                $codes[] = $code;
                $owners[] = array($number, $index);
            }
        }
    }

    // From the last part to the first, so the places before it stay.
    foreach (array_intersect($codes, array(0x2066, 0x2067, 0x2068)) ? array() : array_reverse(pg_pdf_rtl_parts(pg_pdf_rtl_text($codes))) as $part) {
        array_splice($codes, $part[1], 0, array(0x2069));
        array_splice($owners, $part[1], 0, array(null));
        array_splice($codes, $part[0], 0, array(0x2068));
        array_splice($owners, $part[0], 0, array(null));
    }

    $base = null;

    for ($parent = $block; $parent; $parent = $parent->get_parent()) {
        $node = $parent->get_node();
        $direction = ($node instanceof \DOMElement) ? strtolower($node->getAttribute('dir')) : '';

        // The document's own direction is a fallback, not an order: a line of
        // Latin letters keeps its full stop at its end.
        if (($direction !== '') && ($node->nodeName !== 'html') && ($node->nodeName !== 'body')) {
            $base = ($direction === 'rtl') ? 1 : (($direction === 'ltr') ? 0 : null);
            break;
        }
    }

    list($levels, $classes, $base) = pg_pdf_rtl_paragraph($codes, pg_pdf_rtl_text($codes), $base, $fallback);

    $line_levels = array();
    $line_codes = array();

    foreach ($owners as $place => $owner) {
        if ($owner !== null) {
            $line_levels[$owner[0]][$place] = $levels[$place];
            $line_codes[$owner[0]][$place] = $codes[$place];
        }
    }

    foreach ($line_levels as $number => $of_line) {
        $edges = $mirror ? pg_pdf_rtl_line_edges($lines[$number]) : null;
        $placed = pg_pdf_rtl_place($lines[$number], $owners, $line_codes[$number], $of_line, pg_pdf_rtl_order($of_line, $classes, $base), $metrics);

        if ($mirror) {
            pg_pdf_rtl_line_turn($block, $placed, $edges);
        }
    }
}

/**
 * Where the frames of a line begin and end.
 *
 * @param \Dompdf\Frame[] $frames
 * @return float[] left, right
 */
function pg_pdf_rtl_line_edges(array $frames)
{
    $left = array();
    $right = array();

    foreach ($frames as $frame) {
        $left[] = $frame->get_position('x');
        $right[] = $frame->get_position('x') + $frame->get_margin_width();
    }

    return array(min($left), max($right));
}

/**
 * Turn the places of a line's frames round, so that the mirrored page shows
 * them in the order they have now. The line as a whole goes to the other side;
 * one of a block read from left to right (dir="ltr", <pre>) keeps its side.
 *
 * @param \Dompdf\Frame   $block
 * @param \Dompdf\Frame[] $frames
 * @param float[]         $edges the line's edges as dompdf laid it out
 */
function pg_pdf_rtl_line_turn($block, array $frames, array $edges)
{
    list($left, $right) = pg_pdf_rtl_line_edges($frames);
    $sum = $left + $right;
    $keeps = false;

    for ($parent = $block; $parent && !$keeps; $parent = $parent->get_parent()) {
        $node = $parent->get_node();
        $direction = ($node instanceof \DOMElement) ? strtolower($node->getAttribute('dir')) : '';

        if ($direction === 'rtl') {
            break;
        }

        $keeps = ($direction === 'ltr') || ($node->nodeName === 'pre');
    }

    if ($keeps) {
        $box = $block->get_content_box();
        $sum = 2 * $box['x'] + $box['w'];
    } elseif ($right < $edges[1]) {
        // Joined letters are set without letter spacing, so the line is
        // shorter than it was laid out: it stays at the edge it stood at.
        $align = $block->get_style()->text_align;
        $sum += ($edges[1] - $right) * (($align === 'right') ? 2 : (($align === 'center') ? 1 : 0));
    }

    foreach ($frames as $frame) {
        $x = $frame->get_position('x');
        $frame->move($sum - $x - $frame->get_margin_width() - $x, 0);
    }
}

/**
 * How far a mark is moved from where the font draws it, as parts of the font
 * size: to the right, so that it stands over the middle of its letter, and
 * down (above: less than 0), past a tall letter or the mark under it. The font
 * draws a mark for a letter of middle width and height. Pure.
 *
 * @param int   $mark
 * @param int   $letter the form its letter is drawn in
 * @param float $width  that form's width, as a part of the font size
 * @param int[] $marks  every mark on the letter
 * @return float[] right, down; two zeros where it already stands well
 */
function pg_pdf_rtl_mark_shift($mark, $letter, $width, array $marks)
{
    // Marks of one kind lie below the letter; the rest above it.
    $below = in_array($mark, array(0x64D, 0x650, 0x655), true);

    if ((($mark >= 0x5B0) && ($mark <= 0x5B8)) || ($mark === 0x5BB)) {
        $right = $width / 2 - 0.33;

        return array((abs($right) > 0.06) ? $right : 0.0, 0.0);
    }

    if ((($mark < 0x64B) || ($mark > 0x65F)) && ($mark !== 0x670)) {
        return array(0.0, 0.0);
    }

    $right = $width / 2 - 0.25;
    $down = 0.0;

    if ($below) {
        $down = in_array($letter, array(0x625, 0xFE88, 0xFEF9, 0xFEFA), true) ? 0.2 : 0.0;
    } elseif (in_array($letter, array(0x622, 0x623, 0xFE82, 0xFE84, 0xFEF5, 0xFEF6, 0xFEF7, 0xFEF8), true)) {
        $down = -0.3;
    } elseif (in_array($letter, array(0x625, 0x627, 0x644, 0xFE88, 0xFE8E, 0xFEF9, 0xFEFA, 0xFEFB, 0xFEFC), true) || (($letter >= 0xFEDD) && ($letter <= 0xFEE0))) {
        $down = -0.18;
    }

    // A vowel stands on the doubling sign, not in it, whichever was typed first.
    if (!$below && ($mark !== 0x651) && in_array(0x651, $marks, true)) {
        $down -= 0.28;
    }

    return ((abs($right) > 0.06) || ($down !== 0.0)) ? array($right, $down) : array(0.0, 0.0);
}

/**
 * Write one line back into its frames: each gets the text it draws and stands
 * where it is seen. A frame whose text is seen in two places is cut in two.
 *
 * @param \Dompdf\Frame[] $frames
 * @param array  $owners  place => array(line, frame)
 * @param int[]  $codes   place => character, in reading order
 * @param int[]  $levels  place => level
 * @param int[]  $order   the places from left to right
 * @param pg_pdf_rtl_metrics $metrics
 * @return \Dompdf\Frame[] the line's frames as they stand now
 */
function pg_pdf_rtl_place(array $frames, array $owners, array $codes, array $levels, array $order, $metrics)
{
    $fonts = array();

    foreach ($frames as $index => $frame) {
        $fonts[$index] = $frame->is_text_node() ? $frame->get_style()->font_family : null;
    }

    // Letters join across the edge of an element too (<b> inside a word), so
    // the line is asked for its forms once, by the font that holds them.
    $font = '';

    foreach (array_unique(array_filter($fonts)) as $candidate) {
        $supports = $metrics->pg_supports($candidate);

        if (($font === '') || $supports(0x628)) {
            $font = $candidate;
        }

        if ($supports(0x628)) {
            break;
        }
    }

    $drawn = pg_pdf_rtl_join($codes, $metrics->pg_supports($font));
    $shifts = array();
    $marks = array();
    $letter = null;

    foreach ($drawn as $place => $code) {
        if (pg_pdf_rtl_class($code) !== 'NSM') {
            $letter = $place;
        } elseif (($letter !== null) && ($levels[$place] & 1) && $fonts[$owners[$place][1]]) {
            $marks[$letter][$place] = $code;
        }
    }

    foreach ($marks as $letter => $on_letter) {
        $size = $frames[$owners[key($on_letter)][1]]->get_style()->font_size;
        $width = ($size > 0) ? $metrics->getTextWidth(pg_pdf_rtl_text(array($drawn[$letter])), $font, $size) / $size : 0.0;

        foreach ($on_letter as $place => $code) {
            $shift = pg_pdf_rtl_mark_shift($code, $drawn[$letter], $width, $on_letter);

            if (($shift[0] !== 0.0) || ($shift[1] !== 0.0)) {
                $shifts[$place] = array($shift[0] * $size, $shift[1] * $size);
            }
        }
    }

    $pieces = array();

    foreach ($order as $place) {
        $index = $owners[$place][1];
        $last = count($pieces) - 1;

        // A mark that is moved is drawn as a piece of its own.
        if (($last < 0) || ($pieces[$last][0] !== $index) || isset($shifts[$place]) || $pieces[$last][2]) {
            $pieces[] = array($index, array(), isset($shifts[$place]) ? $shifts[$place] : null);
            $last++;
        }

        if (isset($drawn[$place])) {
            $pieces[$last][1][] = pg_pdf_rtl_mirrored($drawn[$place], $levels[$place]);
        }
    }

    // The space before each frame (the padding of an element around it) stays
    // before it.
    $x = null;
    $gaps = array();
    $end = 0.0;

    foreach ($frames as $index => $frame) {
        $position = $frame->get_position('x');
        $x = ($x === null) ? $position : min($x, $position);
        $gaps[$index] = ($index === 0) ? 0.0 : max(0.0, $position - $end);
        $end = $position + $frame->get_margin_width();
    }

    $texts = array();

    foreach ($pieces as $number => $piece) {
        $texts[$piece[0]][$number] = pg_pdf_rtl_text($piece[1]);
    }

    $parts = array();

    foreach ($texts as $index => $list) {
        $frame = $frames[$index];

        if (!$frame->is_text_node()) {
            $parts[key($list)] = $frame;
            continue;
        }

        $spacing = $frame->get_text_spacing();
        list($left, $top) = $frame->get_position();
        $list = array_filter($list, 'strlen');
        $frame->set_text(implode('', $list));

        foreach ($list as $number => $part) {
            $next = (count($list) > 1) ? $frame->split_text(mb_strlen($part, 'UTF-8'), false) : null;
            unset($list[$number]);

            if (preg_match('/[\x{620}-\x{6FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFC}]/u', $part)) {
                // Space between joined letters would tear them apart.
                $frame->get_style()->set_used('letter_spacing', 0.0);
            }

            $frame->set_position($left, $top);
            $frame->set_text_spacing($spacing);
            $parts[$number] = $frame;
            $frame = $next;
        }
    }

    ksort($parts);

    foreach ($parts as $number => $frame) {
        $index = $pieces[$number][0];

        if ($pieces[$number][2]) {
            // It takes no room: its letter is drawn from the same point.
            $frame->move($x + $gaps[$index] + $pieces[$number][2][0] - $frame->get_position('x'), $pieces[$number][2][1]);
            continue;
        }

        $x += $gaps[$index];
        $gaps[$index] = 0.0;

        // A picture moves with what is inside it.
        $frame->move($x - $frame->get_position('x'), 0);
        $x += $frame->get_margin_width();
    }

    return $parts;
}
