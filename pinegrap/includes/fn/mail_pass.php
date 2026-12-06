<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The mail pass: what a designed e-mail body goes through after the e-mail
 * render of its page, before it is stored as a campaign's body. Mail
 * programs drop linked style sheets and most read no class rules, so a
 * designed body carries its look inline; the pass takes out what would only
 * weigh (stylesheet links, the page's CSS, scripts), writes every
 * var(--x, fallback) as its palette's colour or else its fallback (no mail
 * program knows the page's custom properties), puts in one small head style for phones and says
 * whether the design draws its own footer and whether the result is over
 * the size Gmail clips at. Pure: no database, no files.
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
 * The size from which Gmail shows a mail cut, with "View entire message",
 * in bytes.
 *
 * @return int
 */
function pg_mail_pass_clip_bytes()
{
    return 102 * 1024;
}

/**
 * The style the pass puts in the head: on a phone a frame takes the whole
 * width, columns stack and a part marked for wide screens only is hidden.
 * Inline styles carry everything else, so a program that drops this style
 * still shows the design, only less fitted to a phone.
 *
 * @return string
 */
function pg_mail_pass_head_style()
{
    return '<style>'
        . '@media (max-width: 620px) {'
        . '.pg-mail-frame { width: 100% !important; max-width: 100% !important; }'
        . '.pg-mail-col { display: block !important; width: 100% !important; max-width: 100% !important; }'
        . '.pg-mail-wide-only { display: none !important; }'
        . '}'
        . '</style>';
}

/**
 * Whether a value may be written for a custom property: a hex colour or an
 * rgb()/rgba() of plain numbers, nothing that could close the declaration.
 *
 * @param mixed $value
 * @return bool
 */
function pg_mail_pass_value_ok($value)
{
    return is_string($value)
        && (bool) preg_match('/^(#[0-9A-Fa-f]{3,8}|rgba?\([0-9.,%\s]+\))$/', $value);
}

/**
 * Every var(--name, fallback) written as its fallback, the innermost first,
 * so var(--a, var(--b, #123)) becomes #123. A name given in $vars (the
 * colours of the design's palette) is written as that value instead, with
 * or without a fallback. A var() without a fallback and without a value is
 * left as it is: there is nothing to write in its place.
 *
 * @param string $text
 * @param array  $vars '--name' => colour
 * @return string
 */
function pg_mail_pass_var_fallbacks($text, $vars = array())
{
    $text = (string) $text;
    $vars = is_array($vars) ? $vars : array();
    $pattern = '/var\(\s*(--[A-Za-z0-9_-]+)\s*(?:,\s*((?:[^()]|\([^()]*\))*?)\s*)?\)/';

    for ($round = 0; $round < 5; $round++) {
        $next = preg_replace_callback($pattern, function ($m) use ($vars) {
            if (isset($vars[$m[1]]) && pg_mail_pass_value_ok($vars[$m[1]])) {
                return $vars[$m[1]];
            }

            return (isset($m[2]) && $m[2] !== '') ? trim($m[2]) : $m[0];
        }, $text);

        if (($next === null) || ($next === $text)) {
            break;
        }

        $text = $next;
    }

    return $text;
}

/**
 * A start tag with its attributes; a quoted value may hold a ">".
 *
 * @return string
 */
function pg_mail_pass_tag_pattern()
{
    return '/<[A-Za-z][^>"\']*(?:(?:"[^"]*"|\'[^\']*\')[^>"\']*)*>/';
}

/**
 * The pass. The design marks its own footer block with data-pg-mail-footer;
 * the caller then leaves the fixed campaign footer out.
 *
 * @param string $html the e-mail render of a design (a whole document)
 * @param array  $vars the palette's colours by custom property name
 *                     (pg_email_palette_vars()); none: the fallbacks
 * @return array html, has_footer, bytes, clipped (over pg_mail_pass_clip_bytes())
 */
function pg_mail_pass($html, $vars = array())
{
    $html = (string) $html;

    // What only weighs: scripts and style sheets of the page, linked or not.
    $html = (string) preg_replace('#<script\b[^>]*>.*?</script\s*>#is', '', $html);
    $html = (string) preg_replace('#<style\b[^>]*>.*?</style\s*>#is', '', $html);
    $html = (string) preg_replace('#<link\b[^>]*>#i', '', $html);

    // Only inside tags: the words of a paragraph or a code sample that read
    // var(--x, y) are text, not a style, and stay as written.
    $html = (string) preg_replace_callback(pg_mail_pass_tag_pattern(), function ($m) use ($vars) {
        return pg_mail_pass_var_fallbacks($m[0], $vars);
    }, $html);

    if (preg_match('#</head\s*>#i', $html)) {
        $html = (string) preg_replace('#</head\s*>#i', pg_mail_pass_head_style() . '</head>', $html, 1);
    } elseif (preg_match('#<body\b#i', $html)) {
        $html = (string) preg_replace('#<body\b#i', '<head>' . pg_mail_pass_head_style() . '</head><body', $html, 1);
    } else {
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8">' . pg_mail_pass_head_style() . '</head><body>' . $html . '</body></html>';
    }

    // Blank lines the removals left; a code block or text area keeps its
    // own, where a line break is content.
    $html = (string) preg_replace('#<(pre|textarea)\b[^>]*>.*?</\1\s*>(*SKIP)(*FAIL)|\n\s*\n+#is', "\n", $html);
    $bytes = strlen($html);

    // The footer mark as an attribute of a tag: the same words in a
    // sentence or in another attribute's value are no footer, and the
    // campaign's own footer with its unsubscribe link must then stay.
    $has_footer = false;

    if (preg_match_all(pg_mail_pass_tag_pattern(), $html, $tags)) {
        foreach ($tags[0] as $tag) {
            $tag = (string) preg_replace('/"[^"]*"|\'[^\']*\'/', '""', $tag);

            if (preg_match('#\sdata-pg-mail-footer[\s=/>]#i', $tag)) {
                $has_footer = true;
                break;
            }
        }
    }

    return array(
        'html'       => $html,
        'has_footer' => $has_footer,
        'bytes'      => $bytes,
        'clipped'    => $bytes > pg_mail_pass_clip_bytes(),
    );
}
