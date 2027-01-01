<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - the protected e-mail links of a page.
 *
 * get_page_content.php replaces every mailto: link of a page with a script
 * that writes the link in the browser and a sentence for a visitor without
 * JavaScript, so that no address stands in the page. A paragraph with such a
 * link is then no longer the text that was stored, and its translation is
 * not found. The language pass therefore works on the page with the links
 * back in place, and every mail link is protected again before the page goes
 * on: an address the translator wrote as well.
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
 * The pattern of a mail link. It is the one get_page_content.php protects
 * by: change both.
 *
 * @return string
 */
function pg_tr_mail_link_pattern()
{
    return '/<\s*a\s+[^>]*href\s*=\s*["\']mailto:.*?["\'].*?>.*?<\/a>/is';
}

/**
 * One mail link as the page carries it, the way get_page_content.php writes
 * it: software.output_email_link() decodes it in the browser.
 *
 * @param string $link the <a> element
 * @return string
 */
function pg_tr_mail_link_protected($link)
{
    return '<script>software.output_email_link(\'' . base64_encode(str_rot13($link)) . '\')</script><noscript>'
        . lang('You may enable JavaScript to see this email address.') . '</noscript>';
}

/**
 * Puts the protected mail links of a page back in place. A page drawn before
 * the script lost its id is read as well.
 *
 * @param string $content
 * @param array  $opened  receives the links that were protected, link => true
 * @return string|null null when the page could not be read
 */
function pg_tr_mail_links_open($content, &$opened)
{
    $opened = array();

    if (strpos($content, 'software.output_email_link(') === false) {
        return $content;
    }

    return preg_replace_callback(
        '~<script(?: id="software_email_link_script")?>software\.output_email_link\(\'([A-Za-z0-9+/=]+)\'\)</script><noscript>[^<]*</noscript>~',
        function ($match) use (&$opened) {
            $link = str_rot13((string) base64_decode($match[1]));

            // Only what the closing step protects again may stand open.
            if (!preg_match(pg_tr_mail_link_pattern(), $link, $found) || ($found[0] !== $link)) {
                return $match[0];
            }

            $opened[$link] = true;

            return $link;
        },
        $content
    );
}

/**
 * Protects every mail link of a page.
 *
 * @param string $content
 * @param array  $plain   links the page printed unprotected, link => true
 * @return string|null null when the page could not be read
 */
function pg_tr_mail_links_close($content, $plain = array())
{
    if (stripos($content, 'mailto:') === false) {
        return $content;
    }

    return preg_replace_callback(pg_tr_mail_link_pattern(), function ($match) use ($plain) {
        return isset($plain[$match[0]]) ? $match[0] : pg_tr_mail_link_protected($match[0]);
    }, $content);
}

/**
 * Whether the pages of this request are drawn with protected mail links: the
 * site's setting, and not the page editor (get_page_content.php).
 *
 * @return bool
 */
function pg_tr_mail_links_protected()
{
    if (defined('EMAIL_PROTECTION') && !EMAIL_PROTECTION) {
        return false;
    }

    return !isset($_SESSION['software']['view_page_mode']) || ($_SESSION['software']['view_page_mode'] !== 'edit');
}

/**
 * Runs a pass over a page with its mail links in place, and hands the page
 * back with every one of them protected. A page without protected links on a
 * site that does not protect them goes through the pass as it is.
 *
 * @param string    $content
 * @param callable  $pass      function ($content) returning the new content
 * @param bool|null $protected whether mail links are protected; null reads the site's setting
 * @return string
 */
function pg_tr_mail_links_pass($content, $pass, $protected = null)
{
    $opened = array();
    $open = pg_tr_mail_links_open($content, $opened);

    if (($open !== null) && !$opened && !(($protected === null) ? pg_tr_mail_links_protected() : $protected)) {
        return $pass($content);
    }

    if ($open !== null) {
        // A link that stood unprotected before the pass stays so, unless the
        // same link was protected elsewhere on the page.
        $plain = array();

        if ((stripos($content, 'mailto:') !== false) && preg_match_all(pg_tr_mail_link_pattern(), $content, $matches)) {
            $plain = array_diff_key(array_fill_keys($matches[0], true), $opened);
        }

        $closed = pg_tr_mail_links_close($pass($open), $plain);

        if ($closed !== null) {
            return $closed;
        }
    }

    // The page could not be protected again: the texts beside a mail link
    // stay in the source language, and no address is shown.
    $done = $pass($content);

    return ((stripos($done, 'mailto:') === false) || (stripos($content, 'mailto:') !== false)) ? $done : $content;
}
