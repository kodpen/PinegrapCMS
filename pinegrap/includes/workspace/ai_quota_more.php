<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a newer Pinegrap AI gateway tells in its licence answer beside the
 * day's count: the campaigns in force, the licence's own allowance, the Site
 * keeper's extra one, the searches and the advisor's figures. Read here once,
 * as the answer is kept (pg_ai_quota_from()), so whoever reads the kept row
 * finds each value whole or not at all. Loaded only for an answer that
 * carries one of them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The campaigns kept, and the room they take together in the row, which
// holds 65,535 bytes: over that the day's count would be lost with them.
define('PG_AI_CAMPAIGNS_MOST', 10);
define('PG_AI_CAMPAIGNS_BYTES', 40000);
define('PG_AI_CAMPAIGN_TITLE', 120);
define('PG_AI_CAMPAIGN_TERMS', 600);

/**
 * The fields as they are kept: a value of the wrong type is left out. Pure.
 *
 * @param array $sent the answer's fields of pg_ai_quota_more_names()
 * @return array the same names
 */
function pg_ai_quota_more($sent)
{
    $out = array();

    foreach (pg_ai_quota_more_names() as $name) {
        $value = $sent[$name] ?? null;

        if ($name === 'campaigns') {
            if (is_array($value)) {
                $out[$name] = pg_ai_campaigns($value);
            }
        } elseif ($name === 'site_keeper') {
            $extra = is_array($value) ? ($value['extra_tokens'] ?? null) : null;
            $used = is_array($value) ? ($value['extra_used'] ?? null) : null;

            if (is_int($extra) && ($extra > 0) && is_int($used) && ($used >= 0)) {
                $out[$name] = array('extra_tokens' => $extra, 'extra_used' => $used);
            }
        } elseif (is_int($value) && ($value >= 0)) {
            $out[$name] = $value;
        }
    }

    return $out;
}

/**
 * The campaigns that can be read, in the order sent. Pure.
 *
 * @param array $sent
 * @return array[] id, multiplier, applies_to (all | site_keeper), starts_on
 *                 and ends_on (Y-m-d or null), title and terms (tr, en)
 */
function pg_ai_campaigns($sent)
{
    $out = array();
    $bytes = 0;

    foreach (array_slice(array_values($sent), 0, PG_AI_CAMPAIGNS_MOST) as $one) {
        $one = is_array($one) ? pg_ai_campaign($one) : null;
        $bytes += ($one === null) ? 0 : strlen((string) json_encode($one));

        if (($one !== null) && ($bytes <= PG_AI_CAMPAIGNS_BYTES)) {
            $out[] = $one;
        }
    }

    return $out;
}

/**
 * One campaign, null for one that cannot be shown truthfully: with no title,
 * for nobody known, or with an end that cannot be read. Pure.
 *
 * @param array $sent
 * @return array|null
 */
function pg_ai_campaign($sent)
{
    $ends_on = $sent['ends_on'] ?? null;
    $title = pg_ai_campaign_text($sent['title'] ?? null, PG_AI_CAMPAIGN_TITLE);

    if (!in_array($sent['applies_to'] ?? null, array('all', 'site_keeper'), true) || (implode('', $title) === '')
        || (($ends_on !== null) && (pg_ai_campaign_day($ends_on) === null))) {
        return null;
    }

    $id = $sent['id'] ?? '';
    $multiplier = $sent['multiplier'] ?? null;

    return array(
        'id'         => is_int($id) ? $id : (is_string($id) ? mb_substr(pg_ai_campaign_line($id), 0, 64) : ''),
        'multiplier' => ((is_int($multiplier) || is_float($multiplier)) && ($multiplier > 0)) ? $multiplier : null,
        'applies_to' => $sent['applies_to'],
        'starts_on'  => pg_ai_campaign_day($sent['starts_on'] ?? null),
        'ends_on'    => $ends_on,
        'title'      => $title,
        'terms'      => pg_ai_campaign_text($sent['terms'] ?? null, PG_AI_CAMPAIGN_TERMS),
    );
}

/**
 * A day written Y-m-d that the calendar has. Pure.
 *
 * @param mixed $value
 * @return string|null
 */
function pg_ai_campaign_day($value)
{
    return (is_string($value) && preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $part) && checkdate((int) $part[2], (int) $part[3], (int) $part[1])) ? $value : null;
}

/**
 * A text in the two languages it is sent in, '' where one is missing. Pure.
 *
 * @param mixed $value
 * @param int   $most characters
 * @return array tr, en
 */
function pg_ai_campaign_text($value, $most)
{
    $out = array();

    foreach (array('tr', 'en') as $language) {
        $text = is_array($value) ? ($value[$language] ?? '') : '';
        $out[$language] = is_string($text) ? rtrim(mb_substr(pg_ai_campaign_line($text), 0, (int) $most)) : '';
    }

    return $out;
}

/**
 * Words of the gateway as one line of plain text: no control character and
 * none that turns or hides the text around it. Markup stays as the letters
 * it is written with; whoever prints it escapes it. Pure.
 *
 * @param string $text
 * @return string '' for a text that is not UTF-8
 */
function pg_ai_campaign_line($text)
{
    $text = (string) preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u', '', (string) $text);

    return trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', $text));
}
