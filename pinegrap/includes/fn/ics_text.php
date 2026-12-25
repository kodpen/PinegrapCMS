<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Writing text into a calendar file (.ics, RFC 5545): the escape of a text
 * value and the fold of a content line. Every calendar file the software
 * writes calls these two: a site event's (includes/fn/calendar.php), a
 * booking's (includes/fn/booking_messages.php) and the Workspace's calendar
 * address (includes/workspace/calendar_feed.php). Each of the three loads
 * this file itself.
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
 * A text value: backslash, semicolon, comma and line break escaped, other
 * control characters except the tab dropped, a broken UTF-8 sequence
 * replaced (pure).
 *
 * @param string $text
 * @return string
 */
function pg_ics_text($text)
{
    $text = mb_convert_encoding((string) $text, 'UTF-8', 'UTF-8');
    $text = str_replace(array("\r\n", "\r"), "\n", $text);
    $text = (string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $text);

    return str_replace(array('\\', ';', ',', "\n"), array('\\\\', '\\;', '\\,', '\\n'), $text);
}

/**
 * A content line folded at 75 octets, never inside a UTF-8 character; each
 * continuation starts with a space, which counts towards its 75 (pure).
 *
 * @param string $line
 * @return string lines joined with CRLF, without the last CRLF
 */
function pg_ics_fold($line)
{
    $line = (string) $line;

    if (strlen($line) <= 75) {
        return $line;
    }

    if (!preg_match_all('/./us', $line, $characters)) {
        return implode("\r\n ", str_split($line, 74));
    }

    $out = '';
    $width = 0;

    foreach ($characters[0] as $character) {
        $bytes = strlen($character);

        if (($width + $bytes) > 75) {
            $out .= "\r\n ";
            $width = 1;
        }

        $out .= $character;
        $width += $bytes;
    }

    return $out;
}
