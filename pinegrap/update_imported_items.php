<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/**
 * The title of an imported HTML file and the file without its title
 * elements, which the page draws itself. The element may carry attributes,
 * any case and run over several lines, as an editor that formats the head
 * writes it; runs of white space read as one space, as a browser shows the
 * title. A file without one gives '' and comes back as it was. Only the
 * part before the body or the first inline SVG is read, so an SVG icon's
 * own title stays.
 *
 * @param string $content
 * @return array array(<title>, <content>)
 */
function pg_imported_page_take_title($content)
{
    $content = (string) $content;
    $pattern = '/<title\b[^>]*>(.*?)<\/title\s*>/is';

    // Only the document's title, before the body or the first inline SVG:
    // an SVG icon's <title> is its accessible name and stays.
    $head = $content;

    if (preg_match('/<(?:body|svg)\b/i', $content, $end, PREG_OFFSET_CAPTURE)) {
        $head = substr($content, 0, $end[0][1]);
    }

    if (!preg_match($pattern, $head, $match, PREG_OFFSET_CAPTURE)) {
        return array('', $content);
    }

    $title = trim(preg_replace('/[ \t\r\n\f]+/', ' ', unhtmlspecialchars($match[1][0])));
    $stripped = preg_replace($pattern, '', $head);

    if ($stripped === null) {
        return array($title, $content);
    }

    return array($title, $stripped . substr($content, strlen($head)));
}

/**
 * The value of an imported page's meta tag of one name (description,
 * keywords) and the page without those tags, which the page draws itself.
 * The value runs to its own closing quote, so an apostrophe inside double
 * quotes ("Türkiye'nin") stays in it; entities are decoded. The first tag
 * of the name gives the value, every one is taken out. Pure.
 *
 * @param string $content
 * @param string $name
 * @return array array(<value>, <content>)
 */
function pg_imported_page_take_meta($content, $name)
{
    $content = (string) $content;
    $tag = '/<meta\s(?=[^>]*\bname\s*=\s*["\']\s*' . preg_quote((string) $name, '/') . '\s*["\'])[^>]*>/i';

    if (!preg_match($tag, $content, $match)) {
        return array('', $content);
    }

    $value = '';

    if (preg_match('/\scontent\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $match[0], $attribute)) {
        $value = unhtmlspecialchars(trim(isset($attribute[2]) ? $attribute[2] : $attribute[1]));
    }

    $stripped = preg_replace($tag, '', $content);

    return array($value, ($stripped === null) ? $content : $stripped);
}

/**
 * An imported HTML file as UTF-8. The import takes the file's charset tags
 * out and writes its own utf-8 one, so a file saved in another encoding
 * (windows-1254, iso-8859-9) is converted first: kept as it was, its letters
 * came out broken and MySQL cut the stored style code at the first of them.
 * A file that already reads as UTF-8 is left alone; otherwise the charset its
 * meta tag or XML declaration declares is used, and windows-1252 when it declares none or one
 * mbstring does not know, as a browser reads such a file. A charset the
 * server named in its Content-Type header ($charset, Import My Site) comes
 * before the file's own, as a browser takes it. Pure.
 *
 * @param string $content
 * @param string $charset
 * @return string
 */
function pg_imported_page_to_utf8($content, $charset = '')
{
    $content = (string) $content;

    if (mb_check_encoding($content, 'UTF-8')) {
        return $content;
    }

    $declared = strtolower(trim((string) $charset));

    if (($declared === '') && preg_match('/(?:<meta\s[^>]*charset|<\?xml\s[^>]*encoding)\s*=\s*["\']?\s*([a-zA-Z0-9_.:-]+)/i', $content, $match)) {
        $declared = strtolower($match[1]);
    }

    // The labels the HTML standard reads as their Windows supersets.
    $supersets = array(
        'iso-8859-1' => 'windows-1252',
        'latin1' => 'windows-1252',
        'us-ascii' => 'windows-1252',
        'iso-8859-9' => 'windows-1254',
        'latin5' => 'windows-1254',
    );

    if (isset($supersets[$declared])) {
        $declared = $supersets[$declared];
    }

    foreach (array($declared, 'windows-1252') as $candidate) {
        // mbstring also names transfer encodings; none of them is a charset.
        if (in_array($candidate, array('', 'utf-8', 'utf8', 'base64', 'uuencode', 'html-entities', 'html', 'qprint', 'quoted-printable', '7bit', '8bit', 'pass', 'auto'), true)) {
            continue;
        }

        // An encoding mbstring does not know is a warning and false before
        // PHP 8, a ValueError from it.
        try {
            $converted = @mb_convert_encoding($content, 'UTF-8', $candidate);
        } catch (\Throwable $error) {
            $converted = false;
        }

        if (is_string($converted) && mb_check_encoding($converted, 'UTF-8')) {
            return $converted;
        }
    }

    // Invalid bytes are replaced rather than left to cut the stored code.
    return mb_convert_encoding($content, 'UTF-8', 'UTF-8');
}

/**
 * An imported HTML file without the XML declaration it starts with (an
 * XHTML page, a page saved by an XML editor). The page becomes style code,
 * which get_page_content.php runs through PHP when PHP_REGIONS is on: with
 * short_open_tag on, "<?xml" is a PHP open tag and the page stopped with a
 * parse error on every view. The page writes its own utf-8 charset tag, so
 * the declaration says nothing it needs. Pure.
 *
 * @param string $content
 * @return string
 */
function pg_imported_page_drop_xml_declaration($content)
{
    $content = (string) $content;
    $result = preg_replace('/^(?:\xEF\xBB\xBF)?\s*<\?xml\b[^>]*\?>\s*/i', '', $content, 1);

    return ($result === null) ? $content : $result;
}

/**
 * The page name Import ZIP File gives an HTML entry: the name before its
 * first dot after any leading dots (example.min.html -> example,
 * .about.html -> about),
 * the tag after a hyphen, spaces and ampersands as hyphens, cut to the
 * 100-character page column. The cut comes before the uniqueness check: a
 * longer name was cut by the column after it, the check never matched the
 * stored row, and two pages got the same name. Pure.
 *
 * @param string $file_name  the entry's last segment
 * @param string $tag
 * @return string
 */
function pg_zip_import_page_name($file_name, $tag)
{
    $name = ltrim((string) $file_name, '.');
    $dot = strpos($name, '.');

    if ($dot !== false) {
        $name = substr($name, 0, $dot);
    }

    if ($name === '') {
        $name = 'home';
    }

    if ((string) $tag !== '') {
        $name .= '-' . $tag;
    }

    return pg_import_name_fit(str_replace(array(' ', '&'), '-', $name));
}

/**
 * The pattern that finds a tag of an imported page and reads one of its
 * attributes: group 0 is the whole tag, group 1 the attribute's value. The
 * attribute must stand on its own (white space before its name), so
 * data-src or data-href is never read for src or href, and the first such
 * attribute of the tag is the one read.
 *
 * @param string $tag        tag name, e.g. img
 * @param string $attribute  attribute name, e.g. src
 * @return string
 */
function pg_imported_tag_pattern($tag, $attribute)
{
    return '/<\s*' . preg_quote($tag, '/') . '(?=[\s>\/])[^>]*?\s' . preg_quote($attribute, '/') . '\s*=\s*["\'](.*?)["\'].*?>/is';
}

/**
 * A tag of an imported page with one attribute given a new value, written in
 * double quotes. Only the attribute itself changes, once: an attribute whose
 * name ends in the same word (data-src for src) keeps its value. The value
 * is taken literally (already escaped for HTML by the caller).
 *
 * @param string $html_tag
 * @param string $attribute
 * @param string $value
 * @return string
 */
function pg_imported_tag_set_attribute($html_tag, $attribute, $value)
{
    $html_tag = (string) $html_tag;
    $pattern = '/(?<=\s)' . preg_quote($attribute, '/') . '\s*=\s*(["\']).*?\1/is';

    $result = preg_replace_callback($pattern, function () use ($attribute, $value) {
        return $attribute . '="' . $value . '"';
    }, $html_tag, 1);

    return ($result === null) ? $html_tag : $result;
}

/**
 * The new name of the imported item an address points to: the address
 * itself, then without its bookmark, then without its query string as well
 * (a cache buster such as "app.js?v=2"). '' when nothing was imported there
 * or the address did not resolve. Pure.
 *
 * @param array        $imported_items  keyed by address
 * @param string|false $item_url
 * @return string
 */
function pg_imported_item_name($imported_items, $item_url)
{
    if (!is_string($item_url) || ($item_url === '')) {
        return '';
    }

    $without_bookmark = explode('#', $item_url, 2)[0];
    $without_query = explode('?', $without_bookmark, 2)[0];

    foreach (array($item_url, $without_bookmark, $without_query) as $address) {
        if (isset($imported_items[$address]['name']) && ((string) $imported_items[$address]['name'] !== '')) {
            return (string) $imported_items[$address]['name'];
        }
    }

    return '';
}

// Helper: resolve a relative URL against a base URL.
// Uses resolve_url_for_scan() if available (import_design.php), otherwise falls back to url_to_absolute().
function resolve_url_for_update($base, $relative)
{
    if (function_exists('resolve_url_for_scan')) {
        return resolve_url_for_scan($base, $relative);
    }
    return url_to_absolute($base, $relative);
}

// This function is used by the import design and import zip features
// to update all references to items in the content of all imported items.
function update_imported_items($imported_items)
{
    // Loop through the imported items in order to update references to other items,
    // so the references work with our paths and reference the new item names.
    foreach ($imported_items as $item) {
        // If this is an HTML, CSS, or JS item, then update content.
        if (($item['type'] == 'html') || ($item['type'] == 'css') || ($item['type'] == 'js')) {
            $base_url = $item['base_url'];

            // If this is an HTML item then get content from the style.
            if ($item['type'] == 'html') {
                $content = db_value("SELECT style_code FROM style WHERE style_id = '" . $item['style_id'] . "'");

            // Otherwise this is a CSS or JS file, so get content from file.
            } else {
                $content = @file_get_contents(FILE_DIRECTORY_PATH . '/' . $item['name']);
            }

            // If the type is html, then crawl various items in the HTML.
            if ($item['type'] == 'html') {
                // Remove link canonical and og:url tags from the HTML, because they probably
                // won't be correct for this system.
                $content = preg_replace('/<link\s+[^>]*rel\s*=\s*["\']\s*canonical\s*["\'].*?>/is', '', $content);
                $content = preg_replace('/<meta\s+[^>]*property\s*=\s*["\']\s*og:url\s*["\'].*?>/is', '', $content);

                preg_match_all(pg_imported_tag_pattern('img', 'src'), $content, $matches, PREG_SET_ORDER);

                foreach ($matches as $match) {
                    $old_content = $match[0];
                    $old_url = unhtmlspecialchars(trim($match[1]));
                    $item_url = resolve_url_for_update($base_url, $old_url);
                    $item_url_without_bookmark = strtok($item_url, '#');
                    $item_name = $imported_items[$item_url_without_bookmark]['name'] ?? '';

                    // If an imported item was not found for the item URL,
                    // then let's remove the query string also and see if we can find
                    // an imported item for this url without the query string.
                    if ($item_name == '') {
                        $item_url_without_query = strtok($item_url_without_bookmark, '?');
                        $item_name = $imported_items[$item_url_without_query]['name'] ?? '';
                    }

                    // If an item name was found, or the old URL starts with "http://"
                    // then change the URL in the content.
                    if (
                        ($item_name != '')
                        || (mb_substr($old_url, 0, 7) == 'http://')
                    ) {
                        // If an item name was found, then set the new url to the new path.
                        if ($item_name != '') {
                            $new_url = '{path}' . h(encode_url_path($item_name));

                        // Otherwise a file name was not returned, so change http:// in the front
                        // of the URL to a protocol-relative URL (i.e. //example).
                        } else {
                            $new_url = h(get_protocol_relative_url($old_url));
                        }

                        $new_content = pg_imported_tag_set_attribute($old_content, 'src', $new_url);

                        $content = str_replace($old_content, $new_content, $content);
                    }
                }

                preg_match_all(pg_imported_tag_pattern('link', 'href'), $content, $matches, PREG_SET_ORDER);

                foreach ($matches as $match) {
                    $old_content = $match[0];
                    $old_url = unhtmlspecialchars(trim($match[1]));
                    $item_url = resolve_url_for_update($base_url, $old_url);
                    $item_url_without_bookmark = strtok($item_url, '#');
                    $item_name = $imported_items[$item_url_without_bookmark]['name'] ?? '';

                    // If an imported item was not found for the item URL,
                    // then let's remove the query string also and see if we can find
                    // an imported item for this url without the query string.
                    if ($item_name == '') {
                        $item_url_without_query = strtok($item_url_without_bookmark, '?');
                        $item_name = $imported_items[$item_url_without_query]['name'] ?? '';
                    }
                    
                    // If an item name was found, or the old URL starts with "http://"
                    // then change the URL in the content.
                    if (
                        ($item_name != '')
                        || (mb_substr($old_url, 0, 7) == 'http://')
                    ) {
                        // If an item name was found, then set the new url to the new path.
                        if ($item_name != '') {
                            $new_url = '{path}' . h(encode_url_path($item_name));

                        // Otherwise an item name was not found, so change http:// in the front
                        // of the URL to a protocol-relative URL (i.e. //example).
                        } else {
                            $new_url = h(get_protocol_relative_url($old_url));
                        }

                        $new_content = pg_imported_tag_set_attribute($old_content, 'href', $new_url);

                        $content = str_replace($old_content, $new_content, $content);
                    }
                }

                preg_match_all(pg_imported_tag_pattern('script', 'src'), $content, $matches, PREG_SET_ORDER);

                foreach ($matches as $match) {
                    $old_content = $match[0];
                    $old_url = unhtmlspecialchars(trim($match[1]));
                    $item_url = resolve_url_for_update($base_url, $old_url);
                    $item_url_without_bookmark = strtok($item_url, '#');
                    $item_name = $imported_items[$item_url_without_bookmark]['name'] ?? '';

                    // If an imported item was not found for the item URL,
                    // then let's remove the query string also and see if we can find
                    // an imported item for this url without the query string.
                    if ($item_name == '') {
                        $item_url_without_query = strtok($item_url_without_bookmark, '?');
                        $item_name = $imported_items[$item_url_without_query]['name'] ?? '';
                    }

                    // If an item name was found, or the old URL starts with "http://"
                    // then change the URL in the content.
                    if (
                        ($item_name != '')
                        || (mb_substr($old_url, 0, 7) == 'http://')
                    ) {
                        // If an item name was found, then set the new url to the new path.
                        if ($item_name != '') {
                            $new_url = '{path}' . h(encode_url_path($item_name));

                        // Otherwise an item name was not found, so change http:// in the front
                        // of the URL to a protocol-relative URL (i.e. //example).
                        } else {
                            $new_url = h(get_protocol_relative_url($old_url));
                        }

                        $new_content = pg_imported_tag_set_attribute($old_content, 'src', $new_url);

                        $content = str_replace($old_content, $new_content, $content);
                    }
                }

                preg_match_all(pg_imported_tag_pattern('source', 'src'), $content, $matches, PREG_SET_ORDER);

                foreach ($matches as $match) {
                    $old_content = $match[0];
                    $old_url = unhtmlspecialchars(trim($match[1]));
                    $item_url = resolve_url_for_update($base_url, $old_url);
                    $item_url_without_bookmark = strtok($item_url, '#');
                    $item_name = $imported_items[$item_url_without_bookmark]['name'] ?? '';

                    // If an imported item was not found for the item URL,
                    // then let's remove the query string also and see if we can find
                    // an imported item for this url without the query string.
                    if ($item_name == '') {
                        $item_url_without_query = strtok($item_url_without_bookmark, '?');
                        $item_name = $imported_items[$item_url_without_query]['name'] ?? '';
                    }

                    // If an item name was found, or the old URL starts with "http://"
                    // then change the URL in the content.
                    if (
                        ($item_name != '')
                        || (mb_substr($old_url, 0, 7) == 'http://')
                    ) {
                        // If an item name was found, then set the new url to the new path.
                        if ($item_name != '') {
                            $new_url = '{path}' . h(encode_url_path($item_name));

                        // Otherwise an item name was not found, so change http:// in the front
                        // of the URL to a protocol-relative URL (i.e. //example).
                        } else {
                            $new_url = h(get_protocol_relative_url($old_url));
                        }

                        $new_content = pg_imported_tag_set_attribute($old_content, 'src', $new_url);

                        $content = str_replace($old_content, $new_content, $content);
                    }
                }

                preg_match_all(pg_imported_tag_pattern('embed', 'src'), $content, $matches, PREG_SET_ORDER);

                foreach ($matches as $match) {
                    $old_content = $match[0];
                    $old_url = unhtmlspecialchars(trim($match[1]));
                    $item_url = resolve_url_for_update($base_url, $old_url);
                    $item_url_without_bookmark = strtok($item_url, '#');
                    $item_name = $imported_items[$item_url_without_bookmark]['name'] ?? '';

                    // If an imported item was not found for the item URL,
                    // then let's remove the query string also and see if we can find
                    // an imported item for this url without the query string.
                    if ($item_name == '') {
                        $item_url_without_query = strtok($item_url_without_bookmark, '?');
                        $item_name = $imported_items[$item_url_without_query]['name'] ?? '';
                    }

                    // If an item name was found, or the old URL starts with "http://"
                    // then change the URL in the content.
                    if (
                        ($item_name != '')
                        || (mb_substr($old_url, 0, 7) == 'http://')
                    ) {
                        // If an item name was found, then set the new url to the new path.
                        if ($item_name != '') {
                            $new_url = '{path}' . h(encode_url_path($item_name));

                        // Otherwise an item name was not found, so change http:// in the front
                        // of the URL to a protocol-relative URL (i.e. //example).
                        } else {
                            $new_url = h(get_protocol_relative_url($old_url));
                        }

                        $new_content = pg_imported_tag_set_attribute($old_content, 'src', $new_url);

                        $content = str_replace($old_content, $new_content, $content);
                    }
                }

                preg_match_all(pg_imported_tag_pattern('object', 'data'), $content, $matches, PREG_SET_ORDER);

                foreach ($matches as $match) {
                    $old_content = $match[0];
                    $old_url = unhtmlspecialchars(trim($match[1]));
                    $item_url = resolve_url_for_update($base_url, $old_url);
                    $item_url_without_bookmark = strtok($item_url, '#');
                    $item_name = $imported_items[$item_url_without_bookmark]['name'] ?? '';

                    // If an imported item was not found for the item URL,
                    // then let's remove the query string also and see if we can find
                    // an imported item for this url without the query string.
                    if ($item_name == '') {
                        $item_url_without_query = strtok($item_url_without_bookmark, '?');
                        $item_name = $imported_items[$item_url_without_query]['name'] ?? '';
                    }
                    
                    // If an item name was found, or the old URL starts with "http://"
                    // then change the URL in the content.
                    if (
                        ($item_name != '')
                        || (mb_substr($old_url, 0, 7) == 'http://')
                    ) {
                        // If an item name was found, then set the new url to the new path.
                        if ($item_name != '') {
                            $new_url = '{path}' . h(encode_url_path($item_name));

                        // Otherwise an item name was not found, so change http:// in the front
                        // of the URL to a protocol-relative URL (i.e. //example).
                        } else {
                            $new_url = h(get_protocol_relative_url($old_url));
                        }

                        $new_content = pg_imported_tag_set_attribute($old_content, 'data', $new_url);

                        $content = str_replace($old_content, $new_content, $content);
                    }
                }

                preg_match_all(pg_imported_tag_pattern('a', 'href'), $content, $matches, PREG_SET_ORDER);

                foreach ($matches as $match) {
                    $old_content = $match[0];
                    $item_url = unhtmlspecialchars(trim($match[1]));

                    // If the anchor only contains a bookmark (e.g. #example),
                    // then don't do anything to this anchor.
                    if (mb_substr($item_url, 0, 1) == '#') {
                        continue;
                    }

                    $item_url = resolve_url_for_update($base_url, $item_url);
                    $item_url_without_bookmark = strtok($item_url, '#');
                    $item_name = $imported_items[$item_url_without_bookmark]['name'] ?? '';

                    // If an imported item was not found for the item URL,
                    // then let's remove the query string also and see if we can find
                    // an imported item for this url without the query string.
                    if ($item_name == '') {
                        $item_url_without_query = strtok($item_url_without_bookmark, '?');
                        $item_name = $imported_items[$item_url_without_query]['name'] ?? '';
                    }

                    // If an item name was found, then update the URL.
                    if ($item_name != '') {
                        $bookmark = parse_url($item_url, PHP_URL_FRAGMENT);

                        // If there is a bookmark, then add a "#" to the beginning
                        // so it is ready to be added to the new URL.
                        if ($bookmark != '') {
                            $bookmark = '#' . $bookmark;
                        }

                        $new_content = pg_imported_tag_set_attribute($old_content, 'href', '{path}' . h(encode_url_path($item_name) . $bookmark));

                        $content = str_replace($old_content, $new_content, $content);
                    }
                }
            }

            // If the type is HTML or CSS then crawl for CSS items.
            if (($item['type'] == 'html') || ($item['type'] == 'css')) {
                // Crawl all URL references first.  This includes import statements
                // that use "url" syntax, background images, and etc.

                preg_match_all('/url\(\s*["\']?(.*?)["\']?\s*\)/i', $content, $matches, PREG_SET_ORDER);

                foreach ($matches as $match) {
                    $old_content = $match[0];
                    $old_url = $match[1];
                    $item_url = resolve_url_for_update($base_url, trim($old_url));
                    $item_url_without_bookmark = strtok($item_url, '#');
                    $item_name = $imported_items[$item_url_without_bookmark]['name'] ?? '';

                    // If an imported item was not found for the item URL,
                    // then let's remove the query string also and see if we can find
                    // an imported item for this url without the query string.
                    if ($item_name == '') {
                        $item_url_without_query = strtok($item_url_without_bookmark, '?');
                        $item_name = $imported_items[$item_url_without_query]['name'] ?? '';
                    }
                    
                    // If an item name was found, or the old URL starts with "http://"
                    // then change the URL in the content.
                    if (
                        ($item_name != '')
                        || (mb_substr(trim($old_url), 0, 7) == 'http://')
                    ) {
                        // If an item name was found, then set the new url to the new path.
                        if ($item_name != '') {
                            $bookmark = parse_url($item_url, PHP_URL_FRAGMENT);

                            // If there is a bookmark, then add a "#" to the beginning
                            // so it is ready to be added to the new URL.
                            if ($bookmark != '') {
                                $bookmark = '#' . $bookmark;
                            }

                            $new_url = '{path}' . encode_url_path($item_name) . $bookmark;

                        // Otherwise an item name was not found, so change http:// in the front
                        // of the URL to a protocol-relative URL (i.e. //example).
                        } else {
                            $new_url = get_protocol_relative_url(trim($old_url));
                        }

                        $new_content = str_replace($old_url, $new_url, $old_content);

                        $content = str_replace($old_content, $new_content, $content);
                    }
                }

                // Crawl import statements that use @import "example.css" syntax without "url()".

                preg_match_all('/@import\s*["\'](.*?)["\']/i', $content, $matches, PREG_SET_ORDER);

                foreach ($matches as $match) {
                    $old_content = $match[0];
                    $old_url = $match[1];
                    $item_url = resolve_url_for_update($base_url, trim($old_url));
                    $item_url_without_bookmark = strtok($item_url, '#');
                    $item_name = $imported_items[$item_url_without_bookmark]['name'] ?? '';

                    // If an imported item was not found for the item URL,
                    // then let's remove the query string also and see if we can find
                    // an imported item for this url without the query string.
                    if ($item_name == '') {
                        $item_url_without_query = strtok($item_url_without_bookmark, '?');
                        $item_name = $imported_items[$item_url_without_query]['name'] ?? '';
                    }
                    
                    // If an item name was found, or the old URL starts with "http://"
                    // then change the URL in the content.
                    if (
                        ($item_name != '')
                        || (mb_substr(trim($old_url), 0, 7) == 'http://')
                    ) {
                        // If an item name was found, then set the new url to the new path.
                        if ($item_name != '') {
                            $new_url = '{path}' . encode_url_path($item_name);

                        // Otherwise an item name was not found, so change http:// in the front
                        // of the URL to a protocol-relative URL (i.e. //example).
                        } else {
                            $new_url = get_protocol_relative_url(trim($old_url));
                        }

                        $new_content = str_replace($old_url, $new_url, $old_content);

                        $content = str_replace($old_content, $new_content, $content);
                    }
                }
            }

            // If the type is HTML or JS then crawl resources in the JS.
            // This means that we look for files in <script> tags, inline JS (e.g. onmouseover="example")
            // and in the JS files themselves.
            if (($item['type'] == 'html') || ($item['type'] == 'js')) {
                // We just look for any resource enclosed in quotes.
                // We have added support for an optional query string part (e.g. ?name=value)
                // that can appear after the file extension.
                preg_match_all('/["\']\s*([^"\']*\.(css|js|gif|jpg|jpeg|png)(\?.*?)?)\s*["\']/i', $content, $matches, PREG_SET_ORDER);

                foreach ($matches as $match) {
                    $old_content = $match[0];
                    $old_url = $match[1];

                    // If this item has not been crawled already from code up above.
                    // (e.g. not: a href, img src, etc.) then continue to crawl it.
                    // We just want to deal with files in js content.
                    if (mb_strpos($old_url, '{path}') === false) {
                        $item_url = resolve_url_for_update($base_url, $old_url);
                        $item_name = pg_imported_item_name($imported_items, $item_url);
                        
                        // If an item name was found, or the old URL starts with "http://"
                        // then change the URL in the content.
                        if (
                            ($item_name != '')
                            || (mb_substr($old_url, 0, 7) == 'http://')
                        ) {
                            // If an item name was found, then set the new url to the new path.
                            if ($item_name != '') {
                                $new_url = '{path}' . encode_url_path($item_name);

                            // Otherwise an item name was not found, so change http:// in the front
                            // of the URL to a protocol-relative URL (i.e. //example).
                            } else {
                                $new_url = get_protocol_relative_url($old_url);
                            }

                            $new_content = str_replace($old_url, $new_url, $old_content);

                            $content = str_replace($old_content, $new_content, $content);
                        }
                    }
                }
            }

            // If this is an HTML item then update content for style.
            if ($item['type'] == 'html') {
                db(
                    "UPDATE style
                    SET
                        style_code = '" . escape($content) . "',
                        style_user = '" . USER_ID . "',
                        style_timestamp = UNIX_TIMESTAMP()
                    WHERE style_id = '" . $item['style_id'] . "'");

            // Otherwise this is a CSS or JS file, so update content in file.
            } else {
                // Update content of the file on the file system, as a whole:
                // a failed write (full disk, unwritable folder) keeps the
                // imported file and its record as they were.
                if (pg_file_write_whole(FILE_DIRECTORY_PATH . '/' . $item['name'], $content)) {
                    clearstatcache(true, FILE_DIRECTORY_PATH . '/' . $item['name']);

                    // Update file size and last modified info in db.
                    db(
                        "UPDATE files
                        SET
                            size = '" . escape(filesize(FILE_DIRECTORY_PATH . '/' . $item['name'])) . "',
                            user = '" . USER_ID . "',
                            timestamp = UNIX_TIMESTAMP()
                        WHERE id = '" . $item['file_id'] . "'");
                } else {
                    log_activity(lang(array('string' => '{var:1} could not be written to disk.', 'vars' => $item['name'])), $_SESSION['sessionusername'] ?? '');
                }
            }
        }
    }
}
?>