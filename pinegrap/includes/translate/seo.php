<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - what search engines see of the other languages:
 * the language addresses in sitemap.xml with their
 * alternates, which of them may be offered at all (and what the pages
 * answered when they were drawn) and the robots.txt rules repeated under every
 * language directory.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Google reads at most this many addresses from one sitemap file. */
define('PG_TR_SITEMAP_LIMIT', 50000);

/**
 * The enabled target languages, keyed by code.
 *
 * @return array code => site_languages row
 */
function pg_tr_target_languages()
{
    $source = pg_tr_source_language();
    $targets = array();

    foreach (pg_tr_languages() as $code => $row) {
        if ($code !== $source) {
            $targets[$code] = $row;
        }
    }

    return $targets;
}

/**
 * The page an address of this site is, when it is one: the home page for the
 * root, the page of that name for "/name". Deeper addresses (an item below a
 * catalog or form page) are not pages of their own and answer 0.
 *
 * @param string $url absolute address, unescaped
 * @return int page id or 0
 */
function pg_tr_page_id_of_url($url)
{
    return pg_tr_page_id_of_path($url, PATH, pg_tr_page_index());
}

/**
 * pg_tr_page_id_of_url() without the database: the page an address is, given
 * the site's root path and its pages (pg_tr_page_index()). The root itself,
 * with or without its closing slash, is the home page.
 *
 * @param string $url   absolute address, unescaped
 * @param string $root  PATH, with its closing slash
 * @param array  $index names (lower-cased name => page id), home (page id)
 * @return int page id or 0
 */
function pg_tr_page_id_of_path($url, $root, $index)
{
    $path = (string) parse_url($url, PHP_URL_PATH);
    $path = rawurldecode(($path === '') ? '/' : $path);
    $root = (string) $root;

    // An address without a path (https://example.com) is the root too.
    if (rtrim($path, '/') === rtrim($root, '/')) {
        return isset($index['home']) ? (int) $index['home'] : 0;
    }

    if (strpos($path, $root) !== 0) {
        return 0;
    }

    $rest = trim(substr($path, strlen($root)), '/');

    if ($rest === '') {
        return isset($index['home']) ? (int) $index['home'] : 0;
    }

    if (strpos($rest, '/') !== false) {
        return 0;
    }

    $key = mb_strtolower($rest, 'UTF-8');

    return isset($index['names'][$key]) ? (int) $index['names'][$key] : 0;
}

/**
 * The item an address of this site is, when it is one: one segment below a
 * page (/blog-detay/<item>, a record or a product on its own address), given
 * the site's root path and its pages (pg_tr_page_index()). The segment is
 * decoded and lower-cased, as page_item_translations keeps it; one longer
 * than the column (255 letters) is no item, so it keeps no answer.
 *
 * @param string $url   absolute address, unescaped
 * @param string $root  PATH, with its closing slash
 * @param array  $index names (lower-cased name => page id), home (page id)
 * @return array|null page_id, item; null when the address is no item
 */
function pg_tr_item_of_path($url, $root, $index)
{
    $path = rawurldecode((string) parse_url($url, PHP_URL_PATH));
    $root = (string) $root;

    if (($root === '') || (strpos($path, $root) !== 0)) {
        return null;
    }

    $parts = explode('/', trim(substr($path, strlen($root)), '/'));

    if ((count($parts) !== 2) || ($parts[0] === '') || ($parts[1] === '')) {
        return null;
    }

    $name = mb_strtolower($parts[0], 'UTF-8');
    $item = mb_strtolower($parts[1], 'UTF-8');

    if (!isset($index['names'][$name]) || (mb_strlen($item, 'UTF-8') > 255)) {
        return null;
    }

    return array('page_id' => (int) $index['names'][$name], 'item' => $item);
}

/**
 * pg_tr_item_of_path() for this site.
 *
 * @param string $url absolute address, unescaped
 * @return array|null page_id, item
 */
function pg_tr_item_of_url($url)
{
    return pg_tr_item_of_path($url, PATH, pg_tr_page_index());
}

/**
 * Whether a language's address of a page may be offered to the search
 * engines - listed in sitemap.xml, named as an alternate on any page - under
 * the language's index policy (pg_tr_index_decide()). For "reviewed" the
 * page answers with its own robots meta, which weighs the page's own words as
 * drawn (shared components, menus, a record view's record); what it
 * answered the last time it was drawn in the language is kept
 * (pg_tr_page_verdict_keep()) and read here, for a page's own address and
 * for an item one segment below a page (page_item_translations). An address
 * with a query string, a deeper one, and an address not drawn in the
 * language since its answer was dropped have none, and are not offered.
 *
 * @param array  $row      site_languages row
 * @param string $url      the source address, unescaped
 * @param bool   $one_page true when only this page is asked about (the
 *                         alternates in a page's head): reads its rows alone
 *                         instead of the whole language's
 * @return bool
 */
function pg_tr_indexable($row, $url, $one_page = false)
{
    $policy = (string) $row['index_policy'];
    $verdict = null;

    if (($policy !== 'none') && ($policy !== 'all')) {
        $page_id = pg_tr_page_id_of_url($url);

        if ((string) parse_url($url, PHP_URL_QUERY) !== '') {
            $verdict = null;
        } elseif ($page_id > 0) {
            $verdicts = pg_tr_page_verdicts((string) $row['code'], $one_page ? $page_id : 0);
            $verdict = isset($verdicts[$page_id]) ? $verdicts[$page_id] : null;
        } elseif ($item = pg_tr_item_of_url($url)) {
            $verdicts = pg_tr_item_verdicts((string) $row['code'], $item['page_id']);
            $verdict = isset($verdicts[$item['item']]) ? $verdicts[$item['item']] : null;
        }
    }

    return pg_tr_index_decide($policy, $verdict);
}

/**
 * The one rule behind sitemap.xml and every hreflang alternate: never for the
 * "none" policy, always for "all", and for "reviewed" only when the page's
 * own address answered "index" the last time it was drawn in the language.
 * No answer is no: the words a page draws from elsewhere (shared components,
 * menus, a record view's record) are known only by drawing it, so counting
 * the page's stored texts instead listed addresses whose robots meta said
 * noindex.
 *
 * @param string   $policy  site_languages.index_policy
 * @param int|null $verdict 1 index, 0 noindex, null not known
 * @return bool
 */
function pg_tr_index_decide($policy, $verdict)
{
    if ($policy === 'none') {
        return false;
    }

    if ($policy === 'all') {
        return true;
    }

    return ($verdict === 1);
}

/**
 * Whether a page's robots meta keeps it out of the search engines: a
 * "noindex" directive, or "none" (noindex and nofollow together). Only whole
 * comma-separated directives count, so the value of "max-image-preview:none"
 * does not.
 *
 * @param string $html the page
 * @return bool
 */
function pg_tr_robots_says_noindex($html)
{
    if (!preg_match('~<meta\s+name="robots"\s+content="([^"]*)"~i', (string) $html, $match)) {
        return false;
    }

    return (bool) preg_match('~(?:^|,)\s*(?:noindex|none)\s*(?:,|$)~i', $match[1]);
}

/**
 * Whether a drawn page names its language versions in its head: only for a
 * page with an address of its own that the search engines may index, and
 * that does not name them already. A page that says noindex (page.noindex,
 * a language's policy) is left out of sitemap.xml under every policy, so its
 * head offers no alternates either; under "all" it used to name its own
 * noindex copies in the other languages.
 *
 * @param string $html      the page
 * @param string $canonical the page's own address, '' when it has none
 * @return bool
 */
function pg_tr_head_alternates_wanted($html, $canonical)
{
    $html = (string) $html;

    if (((string) $canonical === '') || preg_match('~<link\b[^>]*\shreflang=~i', $html)) {
        return false;
    }

    return !pg_tr_robots_says_noindex($html);
}

/**
 * Whether the schema keeps what a page answered (page_translations.indexable,
 * 2026.4.9). Code that runs before the database upgrade asks first.
 *
 * @return bool
 */
function pg_tr_page_verdict_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has') && pg_schema_has('page_translations', 'indexable');
    }

    return $ready;
}

/**
 * What pages answered the search engines the last time they were drawn in a
 * language under the reviewed policy: 1 indexable, 0 noindex. A page not
 * drawn since something that could turn its answer to noindex changed has
 * none: pg_tr_invalidate_pages() drops it with the drawn body (a translation
 * taken back or overwritten, the page or a component it places saved, the
 * caches purged); a translation that can only let it be indexed keeps a
 * "1".
 *
 * @param string $language
 * @param int    $page_id  one page (read with its other languages), or 0 for
 *                         every page of the language
 * @return array page id => 0|1
 */
function pg_tr_page_verdicts($language, $page_id = 0)
{
    static $by_language = array();
    static $by_page = array();

    if (!pg_tr_page_verdict_ready()) {
        return array();
    }

    // Answers given under older rules are not read.
    pg_tr_render_rules_check();

    $language = (string) $language;
    $page_id = (int) $page_id;

    if ($page_id > 0) {
        if (!isset($by_page[$page_id])) {
            $by_page[$page_id] = array();

            foreach (db_items("SELECT language, indexable FROM page_translations
                               WHERE page_id = '$page_id' AND indexable IS NOT NULL") as $row) {
                $by_page[$page_id][(string) $row['language']] = (int) $row['indexable'];
            }
        }

        return isset($by_page[$page_id][$language]) ? array($page_id => $by_page[$page_id][$language]) : array();
    }

    if (!isset($by_language[$language])) {
        $by_language[$language] = array();

        foreach (db_items("SELECT page_id, indexable FROM page_translations
                           WHERE language = '" . e($language) . "' AND indexable IS NOT NULL") as $row) {
            $by_language[$language][(int) $row['page_id']] = (int) $row['indexable'];
        }
    }

    return $by_language[$language];
}

/**
 * Whether the schema keeps what an item address answered
 * (page_item_translations, 2026.11.0). A site that has not run the step
 * keeps no item answer, so its item addresses stay not offered.
 *
 * @return bool
 */
function pg_tr_item_verdict_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_tr_page_verdict_ready() && pg_schema_has('page_item_translations');
    }

    return $ready;
}

/**
 * What the items below a page answered the search engines the last time each
 * was drawn in a language under the reviewed policy: 1 indexable, 0 noindex.
 * Read a page at a time (with its other languages), so sitemap.xml reads one
 * query per page that lists items. Dropped with the page's answers
 * (pg_tr_invalidate_pages()).
 *
 * @param string $language
 * @param int    $page_id
 * @return array item (lower-cased segment) => 0|1
 */
function pg_tr_item_verdicts($language, $page_id)
{
    static $by_page = array();

    $page_id = (int) $page_id;

    if (($page_id <= 0) || !pg_tr_item_verdict_ready()) {
        return array();
    }

    // Answers given under older rules are not read.
    pg_tr_render_rules_check();

    if (!isset($by_page[$page_id])) {
        $by_page[$page_id] = array();

        $rows = db_q("SELECT language, item, indexable FROM page_item_translations WHERE page_id = ?", array($page_id));

        if ($rows) {
            while ($row = mysqli_fetch_assoc($rows)) {
                $by_page[$page_id][(string) $row['language']][(string) $row['item']] = (int) $row['indexable'];
            }
        }
    }

    $language = (string) $language;

    return isset($by_page[$page_id][$language]) ? $by_page[$page_id][$language] : array();
}

/**
 * Keeps what a page drawn in a language answered the search engines, for
 * pg_tr_indexable(). Only an address answered in full counts: a page's own,
 * or an item one segment below a page (a record or a product on its own
 * address, kept in page_item_translations); one with a query string (a
 * filtered list, one event, ?r=), a deeper one or an error answer keeps
 * none. Written only when the answer changed.
 *
 * @param string $url       the source address of the page, unescaped
 * @param string $language
 * @param bool   $indexable
 * @return int|null the answer the address now holds, 1 or 0; null when it
 *                  holds none, which pg_tr_indexable() reads as "not offered"
 */
function pg_tr_page_verdict_keep($url, $language, $indexable)
{
    if (!pg_tr_page_verdict_ready() || ((string) parse_url($url, PHP_URL_QUERY) !== '')) {
        return null;
    }

    $status = function_exists('http_response_code') ? http_response_code() : false;

    if (($status !== false) && ((int) $status !== 200)) {
        return null;
    }

    $page_id = pg_tr_page_id_of_url($url);
    $value = $indexable ? 1 : 0;

    if ($page_id === 0) {
        return pg_tr_item_verdict_keep($url, $language, $value);
    }
    $known = pg_tr_page_verdicts($language, $page_id);

    if (isset($known[$page_id]) && ($known[$page_id] === $value)) {
        return $value;
    }

    // A page without a drawn body (one that is not built in the visual
    // editor, or whose body was dropped) gets a row with an empty one, which
    // the body cache never serves.
    db("INSERT INTO page_translations (page_id, language, tree_code, indexable)
        VALUES ('$page_id', '" . e($language) . "', '', '$value')
        ON DUPLICATE KEY UPDATE indexable = VALUES(indexable)");

    return $value;
}

/**
 * pg_tr_page_verdict_keep() for an item address: the answer goes into
 * page_item_translations under the page and the item's segment.
 *
 * @param string $url      the source address, unescaped, without a query string
 * @param string $language
 * @param int    $value    1 index, 0 noindex
 * @return int|null the answer the address now holds; null when it is no
 *                  item or the schema has no table for it
 */
function pg_tr_item_verdict_keep($url, $language, $value)
{
    $item = pg_tr_item_verdict_ready() ? pg_tr_item_of_url($url) : null;

    if (!$item) {
        return null;
    }

    $value = $value ? 1 : 0;
    $known = pg_tr_item_verdicts($language, $item['page_id']);

    if (isset($known[$item['item']]) && ($known[$item['item']] === $value)) {
        return $value;
    }

    db_q("INSERT INTO page_item_translations (page_id, language, item, indexable)
          VALUES (?, ?, ?, ?)
          ON DUPLICATE KEY UPDATE indexable = VALUES(indexable)",
        array($item['page_id'], (string) $language, $item['item'], $value));

    return $value;
}

/**
 * sitemap.xml with the other languages: every listed address gets its
 * alternates (xhtml:link, the source, each language whose address may be
 * indexed, and x-default on the source), and each such language address is
 * listed as an entry of its own carrying the same alternates, the way Google
 * asks for them. A site without target languages gets its sitemap unchanged.
 *
 * @param string $content the sitemap as get_sitemap_info() built it
 * @return string
 */
function pg_tr_sitemap_render($content)
{
    $targets = pg_tr_target_languages();

    if (!$targets) {
        return $content;
    }

    $source = pg_tr_source_language();
    $count = substr_count($content, '<url>');
    $namespace = ' xmlns:xhtml="http://www.w3.org/1999/xhtml"';
    // The file as it grows, the namespace the alternates need counted in.
    $size = strlen($content) + strlen($namespace);
    $added = false;

    $content = preg_replace_callback('~([ \t]*)<url>\s*<loc>([^<]+)</loc>(.*?)</url>\n?~s', function ($match) use ($targets, $source, &$count, &$size, &$added) {
        $indent = $match[1];
        $loc = html_entity_decode($match[2], ENT_QUOTES | ENT_XML1, 'UTF-8');
        $rest = $match[3];
        $versions = array();

        foreach ($targets as $code => $row) {
            if (!pg_tr_indexable($row, $loc)) {
                continue;
            }

            $url = pg_tr_alternate_url($loc, $code);

            if (($url !== '') && ($url !== $loc)) {
                $versions[$code] = $url;
            }
        }

        if (!$versions) {
            return $match[0];
        }

        $out = pg_tr_sitemap_entry($match[0], $indent, $loc, $rest, $source, $versions, $count, $size, PG_TR_SITEMAP_LIMIT, PG_SITEMAP_BYTE_LIMIT);

        if ($out !== $match[0]) {
            $added = true;
        }

        return $out;
    }, $content);

    if ($added && (strpos($content, 'xmlns:xhtml=') === false)) {
        $content = preg_replace('~<urlset\b~', '<urlset' . $namespace, $content, 1);
    }

    return $content;
}

/**
 * One sitemap entry with its alternates (the source, each language version,
 * x-default on the source) and an entry of its own for each language version,
 * within what one file may hold: $count_limit addresses and $byte_limit
 * bytes. The pages come first in the file, so on a large site the items
 * behind them give way. A version that does not fit is left out; when the
 * alternates themselves do not fit, the entry stays as it was. Pure.
 *
 * @param string $entry       the entry as the sitemap holds it
 * @param string $indent      the whitespace before its <url>
 * @param string $loc         its address, unescaped
 * @param string $rest        what follows </loc> up to </url>
 * @param string $source      the source language code
 * @param array  $versions    code => address of each language version, unescaped
 * @param int    $count       addresses in the file (updated)
 * @param int    $size        bytes in the file with $entry in it (updated)
 * @param int    $count_limit
 * @param int    $byte_limit
 * @return string
 */
function pg_tr_sitemap_entry($entry, $indent, $loc, $rest, $source, array $versions, &$count, &$size, $count_limit, $byte_limit)
{
    $links = $indent . '    <xhtml:link rel="alternate" hreflang="' . h($source) . '" href="' . h($loc) . '"/>' . "\n";

    foreach ($versions as $code => $url) {
        $links .= $indent . '    <xhtml:link rel="alternate" hreflang="' . h($code) . '" href="' . h($url) . '"/>' . "\n";
    }

    $links .= $indent . '    <xhtml:link rel="alternate" hreflang="x-default" href="' . h($loc) . '"/>' . "\n";

    // The lastmod of the source entry holds for its translations too:
    // a translation changes the page only together with its source.
    $lastmod = '';

    if (preg_match('~<lastmod>[^<]*</lastmod>~', $rest, $lm)) {
        $lastmod = $indent . '    ' . $lm[0] . "\n";
    }

    $out = $indent . '<url>' . "\n"
         . $indent . '    <loc>' . h($loc) . '</loc>' . rtrim($rest) . "\n"
         . $links
         . $indent . '</url>' . "\n";

    $grown = $size - strlen($entry) + strlen($out);

    if ($grown > $byte_limit) {
        return $entry;
    }

    $size = $grown;

    foreach ($versions as $code => $url) {
        if ($count >= $count_limit) {
            break;
        }

        $copy = $indent . '<url>' . "\n"
              . $indent . '    <loc>' . h($url) . '</loc>' . "\n"
              . $lastmod
              . $links
              . $indent . '</url>' . "\n";

        if (($size + strlen($copy)) > $byte_limit) {
            break;
        }

        $count++;
        $size += strlen($copy);
        $out .= $copy;
    }

    return $out;
}

/**
 * A Location header a script sends after a form posted from a page in
 * another language: a page address of this site gets the language's
 * directory, so the visitor lands on the confirmation, the cart or the
 * checkout step in the language they were using.
 */
function pg_tr_redirect_rewrite()
{
    if (!pg_tr_active()) {
        return;
    }

    foreach (headers_list() as $header) {
        if (stripos($header, 'Location:') !== 0) {
            continue;
        }

        $value = trim(substr($header, 9));

        // The rewrite works on attribute values, escaped in and out.
        $rewritten = html_entity_decode(pg_tr_rewrite_url(h($value), pg_tr_prefix(pg_tr_language()), true), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // On to another script of the visitor's (the second sign-in step, the
        // sign-up screen): it has no directory to carry the language.
        $rewritten = pg_tr_redirect_script_url($rewritten, pg_tr_language());

        if ($rewritten !== $value) {
            header('Location: ' . $rewritten, true);
        }
    }
}
