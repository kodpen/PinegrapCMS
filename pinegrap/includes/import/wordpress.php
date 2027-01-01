<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The WordPress export (WXR) reader of the import framework
 * (includes/fn/importers.php). The file is walked with XMLReader one <item>
 * at a time, never read whole. Each item becomes one framework item:
 *
 * - post and custom post types: a record of the chosen form (kind record),
 *   followed by its approved and held comments (kind comment), threads kept;
 * - page: a page (kind page, written by the pages path);
 * - attachment: a file (kind file, fetched by the media path).
 *
 * Menu items, revisions, block editor internals, posts in the bin and
 * auto-drafts are not imported. Source keys carry the old site's host, so
 * exports of two sites never share a key.
 *
 * An export that breaks off (an interrupted download) or holds what XML does
 * not allow ends the reading there: the item it breaks in is not given, and
 * pg_import_wordpress_cut() names the last whole one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

const PG_IMPORT_WP_NS = 'http://wordpress.org/export/';

/**
 * An element's children of one of the export's namespaces. A file whose
 * addresses were all rewritten to https:// (a search and replace over the
 * export) names its namespaces so too. Pure.
 *
 * @param SimpleXMLElement $node
 * @param string           $ns   in either form
 * @return SimpleXMLElement
 */
function pg_import_wp_children($node, $ns)
{
    $name = preg_replace('#^https?://#', '', $ns);
    $children = $node->children('http://' . $name);

    return (count($children) > 0) ? $children : $node->children('https://' . $name);
}

/**
 * An item's name as it reads: the export keeps its entities ("Tips &amp;
 * Tricks"). The writers take tags out of a name and decode it again, so what
 * would become a tag or another entity there stays as written. Pure.
 *
 * @param SimpleXMLElement|string $title
 * @return string
 */
function pg_import_wp_name($title)
{
    return trim(preg_replace_callback('/&(?:#\d+|#x[0-9a-f]+|[a-z][a-z0-9]*);(?=(.{0,40}))/is', function ($match) {
        $char = html_entity_decode($match[0], ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return (in_array($char, array('<', '>'), true) || (($char === '&') && (preg_match('/^(?:#\w+|[a-z]\w*);/i', $match[1]) === 1))) ? $match[0] : $char;
    }, (string) $title));
}

/**
 * Post types that are WordPress internals or a shop's own records, never
 * content. WooCommerce keeps its variations, coupons and orders as posts too:
 * as articles a coupon's title would give its code away.
 *
 * @return string[]
 */
function pg_import_wp_skipped_types()
{
    return array(
        'nav_menu_item', 'revision', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request',
        'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'wp_font_family', 'wp_font_face',
        'product_variation', 'shop_coupon', 'shop_order', 'shop_order_refund', 'shop_order_placehold', 'shop_subscription',
    );
}

/**
 * A WooCommerce product of the export. Products come in with the shop's
 * products CSV, which carries no address, so what this file adds is the old
 * address: a redirect item to the product that CSV made, none for a product
 * the old shop did not show. Pure.
 *
 * @param SimpleXMLElement $item
 * @param SimpleXMLElement $wp   the item's children of the export namespace
 * @param array            $site pg_import_wp_site()
 * @return array[]|null null for a post of another shop or catalogue, whose
 *                      type has the same name: that one is content
 */
function pg_import_wp_product($item, $wp, $site)
{
    $meta = array();

    foreach ($wp->postmeta as $row) {
        $meta[(string) $row->meta_key] = trim((string) $row->meta_value);
    }

    if (!array_intersect_key($meta, array('_stock_status' => 1, '_product_version' => 1, '_regular_price' => 1))) {
        return null;
    }

    $link = trim((string) $item->link);

    // A link with a query alone ("/?post_type=product&p=9") is a draft's.
    if ((strtolower(trim((string) $wp->status)) !== 'publish') || (trim((string) parse_url($link, PHP_URL_PATH), '/') === '')) {
        return array();
    }

    $title = pg_import_wp_name($item->title);

    return array(array(
        'kind'       => 'redirect',
        'source_key' => 'redirect:' . $site['key'] . ':post:' . (int) $wp->post_id,
        'title'      => $title,
        'data'       => array('from' => $link, 'product' => array('key' => 'woo:product:' . (int) $wp->post_id, 'sku' => (string) ($meta['_sku'] ?? ''), 'name' => $title)),
    ));
}

/**
 * A WordPress status as the record's: published or draft; '' when the post
 * is not imported (in the bin, an auto-draft). Pure.
 *
 * @param string $status
 * @return string
 */
function pg_import_wp_status($status)
{
    $status = strtolower(trim((string) $status));

    if (in_array($status, array('publish', 'inherit'), true)) {
        return 'published';
    }

    if (in_array($status, array('draft', 'pending', 'future', 'private'), true)) {
        return 'draft';
    }

    return '';
}

/**
 * The time of a post: its GMT date when it has one (a draft carries
 * 0000-00-00), else its local date read in the old site's zone. 0 when
 * neither is a date. Pure.
 *
 * @param string $gmt
 * @param string $local
 * @param string $zone a time zone name, '' for UTC
 * @return int
 */
function pg_import_wp_time($gmt, $local, $zone = '')
{
    $pattern = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/';
    $gmt = trim((string) $gmt);
    $local = trim((string) $local);

    if ((preg_match($pattern, $gmt) === 1) && (strncmp($gmt, '0000', 4) !== 0)) {
        $date = DateTime::createFromFormat('Y-m-d H:i:s', $gmt, new DateTimeZone('UTC'));

        return ($date !== false) ? $date->getTimestamp() : 0;
    }

    if ((preg_match($pattern, $local) === 1) && (strncmp($local, '0000', 4) !== 0)) {
        try {
            $tz = new DateTimeZone(($zone !== '') ? $zone : 'UTC');
        } catch (\Exception $error) {
            $tz = new DateTimeZone('UTC');
        }

        $date = DateTime::createFromFormat('Y-m-d H:i:s', $local, $tz);

        return ($date !== false) ? $date->getTimestamp() : 0;
    }

    return 0;
}

/**
 * Shortcodes of the fixed list handled; every other one stays as text. A
 * caption keeps what it wraps (the image and its text), an embed becomes its
 * address as a link, as does an address that stands alone on a line, in a
 * paragraph or in the editor's embed block (WordPress shows its player
 * there), a gallery goes: its pictures are the post's attachments. Pure.
 *
 * @param string $html
 * @return string
 */
function pg_import_wp_shortcodes($html)
{
    $html = (string) $html;

    $html = preg_replace('/\[caption\b[^\]]*\](.*?)\[\/caption\]/is', '$1', $html);

    $link = function ($address) {
        $url = htmlspecialchars(html_entity_decode($address, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');

        return '<a href="' . $url . '">' . $url . '</a>';
    };

    $html = preg_replace_callback('/\[embed\b[^\]]*\](.*?)\[\/embed\]/is', function ($match) use ($link) {
        $url = trim(strip_tags($match[1]));

        return (preg_match('#^https?://#i', $url) === 1) ? $link($url) : '';
    }, $html);

    foreach (array('#^([ \t]*)(https?://[^\s<>"]+)([ \t\r]*)$#im', '#(<(?:p|div class="wp-block-embed__wrapper")(?:\s[^>]*)?>\s*)(https?://[^\s<>"]+)(\s*</(?:p|div)>)#i') as $alone) {
        $html = preg_replace_callback($alone, function ($match) use ($link) {
            return $match[1] . $link($match[2]) . $match[3];
        }, $html);
    }

    $html = preg_replace('/\[gallery\b[^\]]*\]/i', '', $html);

    return trim($html);
}

/**
 * The classic editor's text as HTML: text apart by a blank line becomes
 * paragraphs and a single line break a <br>, as WordPress shows them, also
 * beside a <p> the editor wrote for a paragraph with a style of its own. Text
 * the block editor wrote (<!-- wp: --> marks) stays as it is, and so does HTML
 * with <p> in which no text stands bare beside a blank line. Pure.
 *
 * @param string $html
 * @return string
 */
function pg_import_wp_autop($html)
{
    $html = trim(str_replace(array("\r\n", "\r"), "\n", (string) $html));

    if (($html === '') || (strpos($html, '<!-- wp:') !== false)) {
        return $html;
    }

    // What keeps its lines is set aside: \x01p<n>\x01 a <pre>, \x01c<n>\x01
    // what shows nothing, \x01i<n>\x01 what stands in a line. A line break
    // inside a tag is \x02 until the end.
    $kept = array();
    $raw = '~<!--.*?-->|<(pre|script|style|textarea|select|svg|math|iframe|object|video|audio)(?=[\s/>]).*?</\1\s*>|</?[a-z][^>]*>~is';
    $text = preg_replace_callback($raw, function ($match) use (&$kept) {
        $name = strtolower($match[1] ?? '');

        if (($name === '') && (strncmp($match[0], '<!--', 4) !== 0)) {
            return str_replace("\n", "\x02", $match[0]);
        }

        $kept[] = $match[0];

        return "\x01" . (($name === 'pre') ? 'p' : (in_array($name, array('', 'script', 'style'), true) ? 'c' : 'i')) . (count($kept) - 1) . "\x01";
    }, $html);

    $holders = 'div|section|article|aside|header|footer|main|nav|blockquote|form|address|details|center|fieldset';
    $block = '~(\x01p\d+\x01|</?(?:p|h[1-6]|' . $holders . '|li|td|th|dd|ul|ol|dl|dt|table|caption|colgroup|col|thead|tbody|tfoot|tr|pre|figure|figcaption|summary|legend|hr)(?=[\s/>\x02])[^>]*>)~i';
    $pieces = is_string($text) ? preg_split($block, $text, -1, PREG_SPLIT_DELIM_CAPTURE) : false;

    if ($pieces === false) {
        return $html;
    }

    $written = (preg_match('/<p[\s>]/i', $html) === 1);
    $holders = explode('|', $holders);
    $open = array();
    $out = '';
    $changed = false;

    foreach ($pieces as $n => $piece) {
        $in = (string) end($open);

        if (($n % 2) === 0) {
            list($made, $wrapped) = pg_import_wp_lines($piece, $in, in_array($in, $holders, true), $written);
            $out .= $made;
            $changed = $changed || $wrapped;
            continue;
        }

        $name = (preg_match('~^</?([a-z0-9]+)~i', $piece, $match) === 1) ? strtolower($match[1]) : '';

        if (strncmp($piece, '</', 2) !== 0) {
            // A block ends the paragraph it stands in, as a browser reads it.
            if ($in === 'p') {
                array_pop($open);
                $out = rtrim($out) . "</p>\n";
            }

            if (!in_array($name, array('', 'hr', 'col'), true)) {
                $open[] = $name;
            }
        } elseif (in_array($name, $open, true)) {
            while (($last = array_pop($open)) !== $name) {
                $out .= ($last === 'p') ? '</p>' : '';
            }
        } elseif ($name === 'p') {
            continue;
        }

        $out .= $piece;
    }

    if (!$changed) {
        return $html;
    }

    $out .= (end($open) === 'p') ? '</p>' : '';

    return trim(preg_replace_callback('/\x01[pci](\d+)\x01/', function ($match) use ($kept) {
        return $kept[(int) $match[1]] ?? '';
    }, str_replace("\x02", "\n", $out)));
}

/**
 * The text between two block tags for pg_import_wp_autop(), and whether it
 * holds a bare paragraph: one beside a blank line, or any at the top of a text
 * without <p>. Pure.
 *
 * @param string $text
 * @param string $in      the block it stands in, '' at the top
 * @param bool   $holder  whether that block holds paragraphs of its own
 * @param bool   $written whether the text holds a <p> already
 * @return array{0:string,1:bool}
 */
function pg_import_wp_lines($text, $in, $holder, $written)
{
    $blank = '/\n[ \t\n]*\n/';
    $inner = trim($text, " \t\n");

    if ($inner === '') {
        return array(preg_replace($blank, "\n", $text), false);
    }

    $breaks = function ($part) {
        return preg_replace_callback('~(<br\s*/?>|\x01c\d+\x01)?[ \t]*\n\s*~i', function ($match) {
            return ((($match[1] ?? '') !== '') ? $match[1] : '<br>') . "\n";
        }, $part);
    };
    $parts = preg_split($blank, $inner);
    $beside = (count($parts) > 1) || ((($in === '') || $holder) && (preg_match($blank, $text) === 1));

    if ($in === 'p') {
        return array(implode("</p>\n<p>", array_map($breaks, $parts)), false);
    }

    $start = preg_replace($blank, "\n", substr($text, 0, strspn($text, " \t\n")));
    $end = preg_replace($blank, "\n", substr($text, strlen(rtrim($text, " \t\n"))));

    // A list item or a cell holds paragraphs only when it has several.
    if (($in !== '') && !($holder && $beside) && !(in_array($in, array('li', 'td', 'th', 'dd'), true) && (count($parts) > 1))) {
        return array($start . $breaks($inner) . $end, false);
    }

    $bare = false;

    foreach ($parts as $n => $part) {
        $words = trim(preg_replace('~\x01[ci]\d+\x01|<[^>]*>~', '', $part));

        // A comment, a lone tag or a picture by itself is no paragraph.
        if (($words === '') && ((preg_match('~\x01i|<(?:img|embed|input)\b~i', $part) !== 1) || (preg_match('~^<img\b[^>]*>$~i', $part) === 1))) {
            continue;
        }

        $parts[$n] = '<p>' . $breaks($part) . '</p>';
        $bare = $bare || !$written || ($beside && ($words !== ''));
    }

    return array($start . implode("\n", $parts) . $end, $bare);
}

/**
 * One <item> as framework items: the post, page or attachment first, then
 * its comments. Empty when the item is not imported. Pure.
 *
 * @param SimpleXMLElement $item
 * @param array            $site pg_import_wp_site(): key, ns, zone, authors
 * @return array[]
 */
function pg_import_wp_item($item, $site)
{
    $ns = (string) ($site['ns'] ?? PG_IMPORT_WP_NS . '1.2/');
    $wp = pg_import_wp_children($item, $ns);
    $content = pg_import_wp_children($item, 'http://purl.org/rss/1.0/modules/content/');
    $excerpt = pg_import_wp_children($item, $ns . 'excerpt/');
    $dc = pg_import_wp_children($item, 'http://purl.org/dc/elements/1.1/');

    $type = trim((string) $wp->post_type);
    $status = pg_import_wp_status((string) $wp->status);
    $post_id = (int) $wp->post_id;

    // WordPress numbers posts from 1, Squarespace's export from 0: an item
    // is left out only when it carries no number at all.
    if (($type === '') || !ctype_digit(trim((string) $wp->post_id)) || ($status === '') || in_array($type, pg_import_wp_skipped_types(), true)) {
        return array();
    }

    if ($type === 'product') {
        $product = pg_import_wp_product($item, $wp, $site);

        if ($product !== null) {
            return $product;
        }
    }

    $key = (string) $site['key'];
    $title = pg_import_wp_name($item->title);
    $time = pg_import_wp_time((string) $wp->post_date_gmt, (string) $wp->post_date, (string) ($site['zone'] ?? ''));

    if ($type === 'attachment') {
        $url = trim((string) $wp->attachment_url);

        return array(array(
            'kind'       => 'file',
            'source_key' => $key . ':post:' . $post_id,
            'title'      => ($title !== '') ? $title : pg_basename((string) parse_url($url, PHP_URL_PATH)),
            'data'       => array('url' => $url, 'caption' => trim((string) $excerpt->encoded), 'parent' => (int) $wp->post_parent, 'time' => $time),
        ));
    }

    $login = trim((string) $dc->creator);
    $author = $site['authors'][$login] ?? array('login' => $login, 'name' => $login, 'email' => '');

    $categories = array();
    $tags = array();

    foreach ($item->category as $term) {
        $domain = (string) $term['domain'];
        $name = trim((string) $term);

        if ($name === '') {
            continue;
        }

        if ($domain === 'category') {
            $categories[] = $name;
        } elseif ($domain === 'post_tag') {
            $tags[] = $name;
        }
    }

    $thumbnail = 0;

    foreach ($wp->postmeta as $meta) {
        if ((string) $meta->meta_key === '_thumbnail_id') {
            $thumbnail = (int) $meta->meta_value;
        }
    }

    $post = array(
        'kind'       => ($type === 'page') ? 'page' : 'record',
        'source_key' => $key . ':post:' . $post_id,
        'title'      => $title,
        'data'       => array(
            'post_type'  => $type,
            'status'     => $status,
            // What the old site kept from its readers: a private or
            // password-protected post is not made a record.
            'wp_status'  => strtolower(trim((string) $wp->status)),
            'protected'  => (trim((string) $wp->post_password) !== ''),
            'body'       => pg_import_wp_autop(pg_import_wp_shortcodes((string) $content->encoded)),
            'excerpt'    => trim((string) $excerpt->encoded),
            'time'       => $time,
            'slug'       => trim((string) $wp->post_name),
            'link'       => trim((string) $item->link),
            'parent'     => (int) $wp->post_parent,
            'author'     => $author,
            'categories' => $categories,
            'tags'       => $tags,
            // The featured image as the attachment's source key: the file
            // item may come later in the export, the writer finds it then.
            'picture'    => ($thumbnail > 0) ? $key . ':post:' . $thumbnail : '',
        ),
    );

    $items = array($post);

    foreach ($wp->comment as $comment) {
        $comment_type = trim((string) $comment->comment_type);
        $approved = trim((string) $comment->comment_approved);

        // Pingbacks and trackbacks are not conversations; spam and the bin
        // are not kept.
        if (!in_array($comment_type, array('', 'comment'), true) || !in_array($approved, array('0', '1'), true)) {
            continue;
        }

        $comment_id = (int) $comment->comment_id;
        $parent = (int) $comment->comment_parent;

        $items[] = array(
            'kind'       => 'comment',
            'source_key' => $key . ':comment:' . $comment_id,
            'title'      => mb_substr(trim(strip_tags((string) $comment->comment_content)), 0, 80),
            'data'       => array(
                'post'      => $post['source_key'],
                'post_kind' => $post['kind'],
                'parent'    => ($parent > 0) ? $key . ':comment:' . $parent : '',
                'name'      => trim((string) $comment->comment_author),
                'email'     => trim((string) $comment->comment_author_email),
                'message'   => trim((string) $comment->comment_content),
                'published' => ($approved === '1'),
                'time'      => pg_import_wp_time((string) $comment->comment_date_gmt, (string) $comment->comment_date, (string) ($site['zone'] ?? '')),
            ),
        );
    }

    return $items;
}

/**
 * The site part of an export: its host as the key prefix and the authors by
 * login. Read from the channel head, before the first <item>. The host is
 * base_site_url's; an export without one (Squarespace's) takes the channel's
 * own <link>, so two such sites never share source keys.
 *
 * @param string $file
 * @return array{key:string,ns:string,authors:array,zone:string}
 */
function pg_import_wp_site($file)
{
    $site = array('key' => 'wp', 'ns' => PG_IMPORT_WP_NS . '1.2/', 'authors' => array(), 'zone' => '');
    $reader = pg_import_wp_reader($file);
    $channel_host = '';
    $site_url = '';
    $blog_url = '';

    if ($reader === null) {
        return $site;
    }

    while (@$reader->read()) {

        if ($reader->nodeType !== XMLReader::ELEMENT) {
            continue;
        }

        if ($reader->localName === 'item') {
            break;
        }

        // rss > channel > link, not a link inside the channel's <image>.
        if (($reader->localName === 'link') && ((string) $reader->namespaceURI === '') && ($reader->depth === 2) && ($channel_host === '')) {
            $channel_host = (string) preg_replace('/^www\./', '', strtolower((string) parse_url(trim($reader->readString()), PHP_URL_HOST)));
            continue;
        }

        $ns = preg_replace('#^https://#', 'http://', (string) $reader->namespaceURI);

        if (strpos($ns, PG_IMPORT_WP_NS) !== 0) {
            continue;
        }

        // WXR 1.0, 1.1 and 1.2 files are all in use: the namespace is read
        // from the file.
        if (preg_match('#^' . preg_quote(PG_IMPORT_WP_NS, '#') . '\d+\.\d+/$#', $ns) === 1) {
            $site['ns'] = $ns;
        }

        if ($reader->localName === 'base_site_url') {
            $site_url = trim($reader->readString());
        } elseif ($reader->localName === 'base_blog_url') {
            $blog_url = trim($reader->readString());
        } elseif ($reader->localName === 'author') {
            $node = @simplexml_load_string($reader->readOuterXml(), 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);

            if ($node !== false) {
                $author = $node->children($reader->namespaceURI);
                $login = trim((string) $author->author_login);

                if ($login !== '') {
                    $site['authors'][$login] = array(
                        'login' => $login,
                        'name'  => (trim((string) $author->author_display_name) !== '') ? trim((string) $author->author_display_name) : $login,
                        'email' => trim((string) $author->author_email),
                        'first' => trim((string) $author->author_first_name),
                        'last'  => trim((string) $author->author_last_name),
                    );
                }
            }

            // Not next(): the loop's read() would step over an author that
            // follows without a line break between them.
        }
    }

    $reader->close();

    $key = pg_import_wp_site_key($site_url, $blog_url);

    if ($key !== '') {
        $site['key'] = $key;
    }

    if (($site['key'] === 'wp') && ($channel_host !== '')) {
        $site['key'] = $channel_host;
    }

    return $site;
}

/**
 * The source key prefix of an export: the host of base_site_url, www.
 * dropped. A subsite of a multisite network exports the network's address
 * there and its own in base_blog_url; its posts are numbered from 1 as every
 * subsite's are, so it is keyed by its own host and path, or two subsites'
 * posts would share keys and the second import would skip them as imported
 * already. '' without a base_site_url address. Pure.
 *
 * @param string $site_url base_site_url
 * @param string $blog_url base_blog_url
 * @return string
 */
function pg_import_wp_site_key($site_url, $blog_url)
{
    $place = function ($url) {
        $parts = parse_url(trim((string) $url));
        $host = is_array($parts) ? preg_replace('/^www\./', '', strtolower((string) ($parts['host'] ?? ''))) : '';

        return ($host === '') ? array('', '') : array($host, trim((string) ($parts['path'] ?? ''), '/'));
    };

    list($site_host, $site_path) = $place($site_url);
    list($blog_host, $blog_path) = $place($blog_url);

    // Without base_site_url (Squarespace) the channel's link keys it.
    if ($site_host === '') {
        return '';
    }

    if (($blog_host !== '') && (($blog_host !== $site_host) || ($blog_path !== $site_path))) {
        return mb_substr($blog_host . (($blog_path !== '') ? '/' . $blog_path : ''), 0, 120);
    }

    return $site_host;
}

/**
 * An XMLReader on the export, null when it cannot be opened. Nothing here
 * asks libxml to resolve entities (no LIBXML_NOENT, always LIBXML_NONET).
 *
 * @param string $file
 * @return XMLReader|null
 */
function pg_import_wp_reader($file)
{
    $reader = new XMLReader();

    return @$reader->open((string) $file, null, LIBXML_NONET) ? $reader : null;
}

/**
 * Runs $work with libxml's errors kept to be asked for instead of written to
 * the error log as warnings, and leaves the setting as it was.
 *
 * @param callable $work
 * @return mixed its answer
 */
function pg_import_wp_quietly($work)
{
    $before = libxml_use_internal_errors(true);
    libxml_clear_errors();

    try {
        return $work();
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($before);
    }
}

/**
 * The code of the first error since the last call that stops the parser, 0
 * for none.
 *
 * @return int
 */
function pg_import_wp_fatal_error()
{
    $code = 0;

    foreach (libxml_get_errors() as $error) {
        if (((int) $error->level === LIBXML_ERR_FATAL) && ($code === 0)) {
            $code = (int) $error->code;
        }
    }

    libxml_clear_errors();

    return $code;
}

/**
 * Whether the last 64 KB of an export hold its closing tag with no item
 * opened before it (a post's text may speak of </rss>): a look that costs the
 * same for a file of any size.
 *
 * @param string $file
 * @return bool
 */
function pg_import_wp_closed($file)
{
    $size = (int) @filesize($file);
    $tail = (string) @file_get_contents($file, false, null, max(0, $size - 65536));
    $end = strrpos($tail, '</rss>');

    if ($end === false) {
        return false;
    }

    $tail = substr($tail, 0, $end);

    return strpos((string) substr($tail, (int) strrpos($tail, '</item>')), '<item>') === false;
}

/**
 * The whole <item>s the parser left at the end of an export it could not read
 * through: it stops as soon as it sees the fault and does not hand out what
 * ends within a few hundred bytes before it. Read back from the last closed
 * item, in the last megabyte, to the last one that was read. Null when they do
 * not lead back to it: the fault lies between.
 *
 * @param string     $file
 * @param string     $ns
 * @param array|null $last pg_import_wp_mark() of the last item read, null for none
 * @return SimpleXMLElement[]|null
 */
function pg_import_wp_left_items($file, $ns, $last)
{
    $size = (int) @filesize($file);
    $tail = (string) @file_get_contents($file, false, null, max(0, $size - 1048576));
    $length = strlen($tail);
    $end = strrpos($tail, '</item>');
    $items = array();

    while ($end !== false) {

        $start = strrpos($tail, '<item>', $end - $length);
        $item = ($start !== false) ? pg_import_wp_node(substr($tail, $start, $end + 7 - $start), $ns) : null;

        if ($item === null) {
            return null;
        }

        if (pg_import_wp_mark($item, $ns) === $last) {
            return $items;
        }

        array_unshift($items, $item);
        $end = strrpos($tail, '</item>', $start - $length);
    }

    return (($last === null) && ($size <= 1048576)) ? $items : null;
}

// One <item>'s XML as an element, null when it is not whole.
function pg_import_wp_node($xml, $ns)
{
    $node = ($xml !== '') ? simplexml_load_string(pg_import_wp_wrap($xml, $ns), 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA) : false;
    libxml_clear_errors();

    return (($node !== false) && isset($node->item)) ? $node->item : null;
}

// An item's number and title, what the last one read is known by.
function pg_import_wp_mark($item, $ns)
{
    $title = pg_import_wp_name($item->title);

    return array('id' => trim((string) pg_import_wp_children($item, $ns)->post_id), 'title' => mb_substr(($title !== '') ? $title : trim((string) $item->link), 0, 200));
}

// ---- The reader contract --------------------------------------------------

function pg_import_wordpress_open($file)
{
    $site = pg_import_wp_quietly(function () use ($file) {
        return pg_import_wp_site((string) $file);
    });

    return array(
        'file'    => (string) $file,
        'index'   => 0,
        // The authors come first, so a record finds its author's account.
        'pending' => pg_import_wp_author_items($site),
        'site'    => $site,
    );
}

/**
 * The export's authors as user items, keyed by the old site and the login.
 * Pure.
 *
 * @param array $site pg_import_wp_site()
 * @return array[]
 */
function pg_import_wp_author_items($site)
{
    $items = array();

    foreach ((array) ($site['authors'] ?? array()) as $login => $author) {
        $items[] = array(
            'kind'       => 'user',
            'source_key' => $site['key'] . ':author:' . $login,
            'title'      => (string) $author['name'],
            'data'       => $author,
        );
    }

    return $items;
}

/**
 * The next item; null at the end. The cursor counts the <item> elements
 * read and holds the comments of the last one still to hand out. Within one
 * request the XMLReader stays open between calls; a new request opens the
 * file again and skips the items already read. last is the last whole <item>
 * (pg_import_wp_mark()); at the end cut says whether the file breaks off there.
 *
 * @param array $cursor
 * @return array|null
 */
function pg_import_wordpress_next(&$cursor)
{
    if (!empty($cursor['pending'])) {
        return array_shift($cursor['pending']);
    }

    return pg_import_wp_quietly(function () use (&$cursor) {
        return pg_import_wp_read_next($cursor);
    });
}

/**
 * Where the export breaks off: what the reader found when it came to its
 * end, else (the check's time ran out before) what the file's tail shows,
 * without the item. Null for a whole file.
 *
 * @param array $cursor
 * @return array{last:string}|null
 */
function pg_import_wordpress_cut($cursor)
{
    if (isset($cursor['cut'])) {
        return $cursor['cut'] ? array('last' => (string) ($cursor['last']['title'] ?? '')) : null;
    }

    return pg_import_wp_closed((string) ($cursor['file'] ?? '')) ? null : array('last' => '');
}

// pg_import_wordpress_next() from the file, libxml's errors at hand.
function pg_import_wp_read_next(&$cursor)
{
    static $open = null;

    // The end was reached: the file is not walked again to find it.
    if (isset($cursor['cut'])) {
        return null;
    }

    $file = (string) ($cursor['file'] ?? '');
    $index = (int) ($cursor['index'] ?? 0);
    $ns = (string) ($cursor['site']['ns'] ?? PG_IMPORT_WP_NS . '1.2/');

    if (($open === null) || ($open['file'] !== $file) || ($open['index'] !== $index)) {

        if ($open !== null) {
            $open['reader']->close();
        }

        $reader = pg_import_wp_reader($file);

        if ($reader === null) {
            $open = null;

            return null;
        }

        $open = array('file' => $file, 'index' => 0, 'reader' => $reader, 'half' => false, 'error' => 0);
        $found = pg_import_wp_seek($reader);

        while ($found && ($open['index'] < $index)) {
            $reader->next('item');
            $open['index']++;
            $found = ($reader->nodeType === XMLReader::ELEMENT) && ($reader->localName === 'item');
        }

        $open['at_item'] = $found;
        $open['error'] = pg_import_wp_fatal_error();
    }

    while (!empty($open['at_item'])) {

        $xml = $open['reader']->readOuterXml();
        $error = pg_import_wp_fatal_error();
        $node = ($error === 0) ? pg_import_wp_node($xml, $ns) : null;

        // The parser could not finish this item: the file breaks off.
        if ($node === null) {
            $open['half'] = true;
            break;
        }

        $open['reader']->next('item');
        $open['index']++;
        $open['at_item'] = ($open['reader']->nodeType === XMLReader::ELEMENT) && ($open['reader']->localName === 'item');
        $open['error'] = $open['error'] ?: pg_import_wp_fatal_error();
        $cursor['index'] = $open['index'];
        $cursor['last'] = pg_import_wp_mark($node, $ns);
        $items = pg_import_wp_item($node, (array) $cursor['site']);

        if ($items) {
            $first = array_shift($items);
            $cursor['pending'] = $items;

            return $first;
        }
    }

    // The parser stops at a file's break, and at other text after a closed
    // </rss>, where nothing is missing once the items it left are read.
    $stopped = $open['half'] || ($open['error'] !== 0);
    $open['reader']->close();
    $open = null;
    $left = $stopped ? pg_import_wp_left_items($file, $ns, $cursor['last'] ?? null) : array();
    $cursor['cut'] = $stopped && (($left === null) || !pg_import_wp_closed($file));
    $cursor['pending'] = array();

    foreach ((array) $left as $node) {
        $cursor['index'] = (int) ($cursor['index'] ?? 0) + 1;
        $cursor['last'] = pg_import_wp_mark($node, $ns);
        $cursor['pending'] = array_merge($cursor['pending'], pg_import_wp_item($node, (array) $cursor['site']));
    }

    return array_shift($cursor['pending']);
}

// Moves a fresh reader to the first <item>; false when there is none.
function pg_import_wp_seek($reader)
{
    while (@$reader->read()) {
        if (($reader->nodeType === XMLReader::ELEMENT) && ($reader->localName === 'item')) {
            return true;
        }
    }

    return false;
}

// readOuterXml() may give the item without the namespaces declared on
// <rss>; it is read inside an element that declares them again.
function pg_import_wp_wrap($xml, $ns)
{
    return '<wrap xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/"'
        . ' xmlns:wfw="http://wellformedweb.org/CommentAPI/" xmlns:wp="' . htmlspecialchars($ns, ENT_QUOTES, 'UTF-8') . '"'
        . ' xmlns:excerpt="' . htmlspecialchars($ns . 'excerpt/', ENT_QUOTES, 'UTF-8') . '">' . $xml . '</wrap>';
}

/**
 * The dry run's line for an item.
 *
 * @param array $item
 * @return array{title:string,detail:string}
 */
function pg_import_wordpress_plan($item)
{
    $data = (array) ($item['data'] ?? array());
    $kind = (string) ($item['kind'] ?? '');

    if ($kind === 'file') {
        return array('title' => (string) $item['title'], 'detail' => (string) ($data['url'] ?? ''));
    }

    if ($kind === 'user') {
        return array('title' => (string) $item['title'], 'detail' => (string) ($data['email'] ?? ''));
    }

    if ($kind === 'comment') {
        return array('title' => (string) $item['title'], 'detail' => (string) ($data['name'] ?? ''));
    }

    if ($kind === 'redirect') {
        return array('title' => (string) $item['title'], 'detail' => (string) ($data['from'] ?? ''));
    }

    $detail = array((string) ($data['post_type'] ?? ''));

    if (($data['status'] ?? '') === 'draft') {
        $detail[] = lang('Draft');
    }

    if (!empty($data['author']['name'])) {
        $detail[] = (string) $data['author']['name'];
    }

    return array('title' => (string) $item['title'], 'detail' => implode(', ', array_filter($detail)));
}

/**
 * The mapping rows import.php asks for: the form posts become records of,
 * which of its fields takes each part of a post, and the folders pages and
 * files go to. A field row's field_types are the field types its part is
 * written into (includes/import/write_record.php); only those are offered.
 * A formatted row's text has headings, links and pictures a plain field loses.
 *
 * @return array
 */
function pg_import_wordpress_mapping()
{
    $field = function ($label, $types) {
        return array('label' => $label, 'type' => 'form_field', 'form' => 'form', 'field_types' => $types);
    };
    $text = array('text box', 'text area');
    $terms = array('check box', 'pick list', 'radio button', 'text box', 'text area');

    return array(
        'form'        => array('label' => lang('Form the posts become records of'), 'type' => 'form', 'required' => true),
        'title'       => $field(lang('Title'), $text) + array('required' => true),
        'body'        => $field(lang('Body'), $text) + array('formatted' => true),
        'excerpt'     => $field(lang('Summary'), $text),
        'date'        => $field(lang('Date'), array('date', 'date and time', 'text box')),
        'picture'     => $field(lang('Featured image'), array('file upload')),
        'categories'  => $field(lang('Categories'), $terms),
        'tags'        => $field(lang('Tags'), $terms),
        'authors'     => array('label' => lang('Authors'), 'type' => 'select', 'choices' => array('users' => lang('As disabled panel users')), 'makes' => 'user', 'left_out' => lang('The authors are left out: their articles name no author.')),
        'page_folder' => pg_import_folder_row('pages'),
        'file_folder' => pg_import_folder_row('files'),
    );
}
