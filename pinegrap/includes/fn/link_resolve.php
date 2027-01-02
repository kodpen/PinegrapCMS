<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Link resolution: what one href on a page leads to, answered in the order
 * router.php dispatches an address, with no HTTP.
 *
 * The resolution is pure: pg_link_parse() reads the href against the site's
 * host, path and software directory, pg_link_resolve_item() looks the item
 * name up in name maps handed in, pg_link_resolve() does both. The maps are
 * loaded separately: pg_seo_link_maps() reads every name once for the SEO
 * pass, which resolves every link of every page; pg_link_maps_for_items()
 * reads only the names a handful of links can reach, for a viewer that
 * resolves the links of one page (prototype.php). The SEO link graph
 * (seo_links.php, pg_seo_resolve_link()) keeps answering type and id exactly
 * as before; the class a result carries says what an "external" answer was
 * (an e-mail address, an anchor, another host...), for callers that treat
 * them apart.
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
 * The site values an href is read against: the host this request names, the
 * installation's path and the software directory. Defaults where a constant
 * is missing (a run from the command line).
 *
 * @return array host, path, software_directory (null when not defined)
 */
function pg_link_resolve_env()
{
    return array(
        'host' => defined('HOSTNAME') ? (string) HOSTNAME : '',
        'path' => defined('PATH') ? (string) PATH : '/',
        'software_directory' => defined('SOFTWARE_DIRECTORY') ? (string) SOFTWARE_DIRECTORY : null,
    );
}

/**
 * A host as two are compared: without letter case, a port, "www." and a
 * closing dot. Pure.
 *
 * @param string $host
 * @return string
 */
function pg_link_host_plain($host)
{
    return rtrim((string) preg_replace('~^www\.|:\d+$~', '', strtolower(trim((string) $host))), '.');
}

/**
 * The hosts this site is known to answer at: its Hostname setting and the
 * host the request named, each as pg_link_host_plain() gives it.
 *
 * @return string[]
 */
function pg_link_own_hosts()
{
    $hosts = array();

    foreach (array('HOSTNAME_SETTING', 'HOSTNAME') as $constant) {
        if (defined($constant) && ((string) constant($constant) !== '')) {
            $hosts[] = pg_link_host_plain(constant($constant));
        }
    }

    return array_values(array_unique($hosts));
}

/**
 * An address the owner typed in a settings field as "a path on this site",
 * for a site installed in a subfolder of its domain: a path from the root
 * ("/privacy") gets the site's folder in front ("/shop/privacy"), one that
 * already starts with the folder keeps it once. A full address, "//host", a
 * name without a leading slash and a fragment stay as written. Pure.
 *
 * @param string $address
 * @param string $base the site's base path (PATH), "/" at the root
 * @return string
 */
function pg_site_path_in_folder($address, $base)
{
    $address = (string) $address;
    $folder = '/' . trim((string) $base, '/');

    if (($folder === '/') || (substr($address, 0, 1) !== '/') || (substr($address, 0, 2) === '//')
        || preg_match('#^' . preg_quote($folder, '#') . '(?:[/?\#]|$)#D', $address)) {
        return $address;
    }

    return $folder . $address;
}

/**
 * A page read away from its address (the PDF maker reads it from its
 * standard input): the links get whole addresses and the head a base tag for
 * everything else. A name ("shop") is below the site's folder, a path from
 * the root ("/shop/x") and "../x" are below the host. An address that names
 * its scheme (tel:, mailto:, data: ...), "//host", a fragment and an empty
 * href stay as written; a base tag of the page's own is kept. Pure.
 *
 * @param string $html
 * @param string $site scheme and host, no trailing slash
 * @param string $base the site's base path (PATH), "/" at the root
 * @return string
 */
function pg_page_links_whole($html, $site, $base)
{
    $folder = trim((string) $base, '/');
    $root = $site . '/';
    $home = ($folder === '') ? $root : $root . $folder . '/';

    $html = (string) preg_replace_callback(
        '/(<\s*a\s+[^>]*?\bhref\s*=\s*(["\'])\s*+)(?![a-z][a-z0-9+.\-]*:|\/\/|#|\2)(\/|(?:\.\.\/)+|\.\/|)/i',
        function ($match) use ($root, $home) {
            return $match[1] . ((($match[3] === '') || ($match[3] === './')) ? $home : $root);
        },
        (string) $html
    );

    if (preg_match('/<\s*base\s+[^>]*href\s*=\s*["\'](?:http:\/\/|https:\/\/|ftp:\/\/)/i', $html)) {
        return $html;
    }

    return (string) preg_replace_callback('/<head>/i', function () use ($home) {
        return '<head>' . "\n" . '<base href="' . h($home) . '" />';
    }, $html, 1);
}

/**
 * An href with the two placeholders a page fills last, the case ignored:
 * {path} as the site's path, {software_directory} as the software's folder.
 * The code of a classic style and the designs made from one keep their
 * addresses as "{path}name". A value the site's values lack stays as written.
 *
 * @param string $href
 * @param array  $env pg_link_resolve_env()
 * @return string
 */
function pg_link_fill_placeholders($href, $env)
{
    if (strpos($href, '{') === false) {
        return $href;
    }

    foreach (array('{path}' => 'path', '{software_directory}' => 'software_directory') as $placeholder => $key) {
        if (isset($env[$key])) {
            $href = str_ireplace($placeholder, (string) $env[$key], $href);
        }
    }

    return $href;
}

/**
 * Reads one href as far as it can be read without any name: an answer for
 * what is not an address of this site (or not an address at all), else the
 * item name the router would look up.
 *
 * Classes of an early answer: empty, invalid (types 'unknown'); mailto, tel,
 * sms, script, data, ftp, anchor, host (another host), scheme (any other
 * scheme but http and https: whatsapp:, skype:, geo:...), self (a bare query
 * string, or this host with no path), outside (another application on this
 * host), robots (robots.txt, sitemap.xml), backend (the control panel)
 * (type 'external').
 *
 * @param mixed $href
 * @param array $env pg_link_resolve_env()
 * @return array result (type, id, class) or null, item (string)
 */
function pg_link_parse($href, $env)
{
    $href = trim((string) $href);

    if ($href === '') {
        return array('result' => array('type' => 'unknown', 'id' => 0, 'class' => 'empty'), 'item' => '');
    }

    $href = pg_link_fill_placeholders($href, $env);

    // Not addresses of anything this software serves.
    if (preg_match('/^(mailto:|tel:|sms:|javascript:|data:|ftp:|#)/i', $href, $scheme)) {
        $classes = array('mailto:' => 'mailto', 'tel:' => 'tel', 'sms:' => 'sms', 'javascript:' => 'script', 'data:' => 'data', 'ftp:' => 'ftp', '#' => 'anchor');

        return array('result' => array('type' => 'external', 'id' => 0, 'class' => $classes[strtolower($scheme[1])]), 'item' => '');
    }

    $parts = parse_url($href);

    if ($parts === false) {
        return array('result' => array('type' => 'unknown', 'id' => 0, 'class' => 'invalid'), 'item' => '');
    }

    // A host that is not ours is somebody else's problem; a link check that
    // followed it would need HTTP, which this does not do.
    if (!empty($parts['host'])) {
        $own_host = preg_replace('/:\d+$/', '', isset($env['host']) ? (string) $env['host'] : '');
        $link_host = preg_replace('/:\d+$/', '', $parts['host']);

        if (($own_host === '') || (strcasecmp($link_host, $own_host) !== 0)) {
            return array('result' => array('type' => 'external', 'id' => 0, 'class' => 'host'), 'item' => '');
        }
    }

    // Any other scheme (whatsapp:, skype:, geo:...) opens an application
    // or another kind of address, never a name the router looks up.
    if (isset($parts['scheme']) && !in_array(strtolower($parts['scheme']), array('http', 'https'), true)) {
        return array('result' => array('type' => 'external', 'id' => 0, 'class' => 'scheme'), 'item' => '');
    }

    $path = isset($parts['path']) ? $parts['path'] : '';

    // A bare query string or fragment points at the page it sits on.
    if ($path === '') {
        return array('result' => array('type' => 'external', 'id' => 0, 'class' => 'self'), 'item' => '');
    }

    $site_path = isset($env['path']) ? (string) $env['path'] : '/';

    // A relative link is resolved against the site root rather than against
    // the containing page: Pinegrap writes absolute paths everywhere, so a
    // relative one is hand-written and its base is not knowable from here.
    if (strpos($path, '/') !== 0) {
        $path = $site_path . $path;
    }

    if (($site_path === '') || (strpos($path, $site_path) !== 0)) {
        // Outside the installation's own path - another application on the
        // same host.
        return array('result' => array('type' => 'external', 'id' => 0, 'class' => 'outside'), 'item' => '');
    }

    $item_name = ltrim(rawurldecode(substr($path, strlen($site_path))), '/');

    $lowercase = mb_strtolower($item_name);

    if (($lowercase === 'robots.txt') || ($lowercase === 'sitemap.xml')) {
        return array('result' => array('type' => 'external', 'id' => 0, 'class' => 'robots'), 'item' => '');
    }

    // Anything inside the control panel directory, or the directory itself
    // (the web server adds its slash), is a backend address, not site
    // content.
    if (isset($env['software_directory'])
        && (($item_name === (string) $env['software_directory']) || (strpos($item_name, $env['software_directory'] . '/') === 0))
    ) {
        return array('result' => array('type' => 'external', 'id' => 0, 'class' => 'backend'), 'item' => '');
    }

    return array('result' => null, 'item' => $item_name);
}

/**
 * The key of a name map that a name reaches, as the router's database
 * lookup finds it: the exact key, else one that differs only in letter case
 * (the name columns compare without case, so /About opens the page about).
 * The map's folded index (pg_link_maps_fold()) is used when the maps carry
 * one; else the map is walked.
 *
 * @param array  $maps the name maps
 * @param string $kind pages, files, short_links, products or product_groups
 * @param string $name
 * @return string|null the key; null when the name reaches none
 */
function pg_link_map_key($maps, $kind, $name)
{
    $name = (string) $name;
    $map = isset($maps[$kind]) ? $maps[$kind] : array();

    if (isset($map[$name])) {
        return $name;
    }

    $folded = mb_strtolower($name, 'UTF-8');

    if (isset($maps['folded'][$kind])) {
        return isset($maps['folded'][$kind][$folded]) ? (string) $maps['folded'][$kind][$folded] : null;
    }

    foreach ($map as $key => $value) {
        if (mb_strtolower((string) $key, 'UTF-8') === $folded) {
            return (string) $key;
        }
    }

    return null;
}

/**
 * The maps with a folded index added: for each name map, the lower-case
 * name => the map's key (the first one when two differ only in case).
 *
 * @param array $maps
 * @return array
 */
function pg_link_maps_fold($maps)
{
    $maps['folded'] = array();

    foreach (array('pages', 'files', 'short_links', 'products', 'product_groups') as $kind) {
        $maps['folded'][$kind] = array();

        foreach ((isset($maps[$kind]) ? $maps[$kind] : array()) as $key => $value) {
            $folded = mb_strtolower((string) $key, 'UTF-8');

            if (!isset($maps['folded'][$kind][$folded])) {
                $maps['folded'][$kind][$folded] = (string) $key;
            }
        }
    }

    return $maps;
}

/**
 * The name an address in the old format (pages/about, files/logo.png) is
 * sent to for good by the router: the rest after that first part, which
 * the router compares without letter case.
 *
 * @param string $name
 * @return string
 */
function pg_link_old_address_name($name)
{
    $name = (string) $name;

    while (in_array(strtolower(substr($name, 0, 6)), array('pages/', 'files/'), true)) {
        $name = (string) substr($name, 6);
    }

    return $name;
}

/**
 * The form a short link stores a pasted old address in, which the router
 * also looks a name up by: _ for a space, one slash between parts, none at
 * either end. The rule of pg_short_link_path_name(), kept here as the
 * resolver does not load the short link module.
 *
 * @param string $name
 * @return string
 */
function pg_link_short_link_stored_name($name)
{
    return trim((string) preg_replace('#/{2,}#', '/', str_replace(' ', '_', (string) $name)), '/');
}

/**
 * How router.php answers a stored short link: 'exact' when a request for its
 * name is answered by it, 'pattern' when it is a * pattern tried at a 404
 * (pg_short_link_not_found()), '' when the router passes it over. The router
 * skips a link with no name (a token link), in the Recycle Bin, or whose
 * page, catalog page or file is gone (pg_short_link_destination_gone()); one
 * expired or a one-time link already used sends the visitor to the page that
 * says the link is gone. A pattern to the workspace guest door is never
 * tried. A column a later step adds is read as its default when missing.
 *
 * @param array $row   short_links.* with page_name and file_name joined
 * @param int   $now
 * @return string exact, pattern or ''
 */
function pg_link_short_link_answers($row, $now)
{
    if (((string) ($row['name'] ?? '')) === '' || !empty($row['recycled'])) {
        return '';
    }

    $expires = (int) ($row['expires_at'] ?? 0);

    if (($expires > 0) && ($expires <= (int) $now)) {
        return '';
    }

    $destination = (string) ($row['destination_type'] ?? '');

    if (!empty($row['is_pattern'])) {
        return ($destination === 'workspace_guest') ? '' : 'pattern';
    }

    if ((((string) ($row['link_mode'] ?? 'permanent')) === 'once') && ((int) ($row['used_at'] ?? 0) > 0)) {
        return '';
    }

    if (in_array($destination, array('page', 'product_group', 'product'), true) && (((string) ($row['page_name'] ?? '')) === '')) {
        return '';
    }

    if (($destination === 'file') && (((string) ($row['file_name'] ?? '')) === '')) {
        return '';
    }

    return 'exact';
}

/**
 * Looks one item name up in the router's own order: the home page, files,
 * short links, pages, then a pretty address (a page name, a slash, an item
 * that page shows). 'unknown' is the only answer that counts as broken, and
 * it is given reluctantly: a page of the system layout, whose widgets read a
 * path segment this cannot check, is reported as reaching that page.
 *
 * @param string         $item_name  pg_link_parse() item
 * @param array          $maps       pages (name => id, type, layout_type,
 *                                   folder), files (name => id),
 *                                   short_links (name => true), products and
 *                                   product_groups (address name => id),
 *                                   home_page_id
 * @param array|callable $form_names address names of submitted forms (name
 *                                   => true), or a function returning them,
 *                                   called only when a form list address is
 *                                   met
 * @return array type, id, class
 */
function pg_link_resolve_item($item_name, $maps, $form_names = array())
{
    $item_name = pg_link_old_address_name($item_name);
    $pages = isset($maps['pages']) ? $maps['pages'] : array();

    if (($item_name === '') || ($item_name === 'index.php')) {
        return array('type' => 'page', 'id' => isset($maps['home_page_id']) ? (int) $maps['home_page_id'] : 0, 'class' => 'page');
    }

    $file = pg_link_map_key($maps, 'files', $item_name);

    if ($file !== null) {
        return array('type' => 'file', 'id' => (int) $maps['files'][$file], 'class' => 'file');
    }

    if (pg_link_map_key($maps, 'short_links', $item_name) !== null) {
        return array('type' => 'short_link', 'id' => 0, 'class' => 'short_link');
    }

    // The router looks an old address up in the form a short link stores it
    // (/blog/post/, /Old%20Page), when it is no name as it came.
    $stored = pg_link_short_link_stored_name($item_name);

    if (($stored !== '') && ($stored !== $item_name) && (pg_link_map_key($maps, 'short_links', $stored) !== null)) {
        return array('type' => 'short_link', 'id' => 0, 'class' => 'short_link');
    }

    $page_name = pg_link_map_key($maps, 'pages', $item_name);

    if ($page_name !== null) {
        return array('type' => 'page', 'id' => (int) $pages[$page_name]['id'], 'class' => 'page');
    }

    $unknown = array('type' => 'unknown', 'id' => 0, 'class' => 'unknown');

    if (mb_strpos($item_name, '/') === false) {
        return $unknown;
    }

    $prefix = mb_substr($item_name, 0, mb_strpos($item_name, '/'));
    $slug = trim(mb_substr($item_name, mb_strpos($item_name, '/') + 1), '/');

    $prefix = pg_link_map_key($maps, 'pages', $prefix);

    if ($prefix === null) {
        return $unknown;
    }

    $page = $pages[$prefix];
    $reaches_page = array('type' => 'page', 'id' => (int) $page['id'], 'class' => 'page');

    // get_page.php reads what follows the slash only for these; any other
    // page is looked up by the whole name, slash included, and answers 404
    // (a calendar view of a custom layout, or /contact/ with only a slash).
    if (!in_array($page['type'], array('catalog', 'catalog detail', 'form list view'), true) && ($page['layout_type'] !== 'system')) {
        return $unknown;
    }

    // A trailing slash with nothing after it is the page itself.
    if ($slug === '') {
        return $reaches_page;
    }

    if (($page['type'] === 'catalog') || ($page['type'] === 'catalog detail') || ($page['layout_type'] === 'system')) {

        $product = pg_link_map_key($maps, 'products', $slug);

        if ($product !== null) {
            return array('type' => 'product', 'id' => (int) $maps['products'][$product], 'class' => 'product');
        }

        $group = pg_link_map_key($maps, 'product_groups', $slug);

        if ($group !== null) {
            return array('type' => 'product_group', 'id' => (int) $maps['product_groups'][$group], 'class' => 'product_group');
        }

        // A system-layout page can host widgets this resolver does not
        // model, so an unmatched slug there is not proof of a dead link.
        if ($page['layout_type'] === 'system') {
            return $reaches_page;
        }

        return $unknown;
    }

    if ($page['type'] === 'form list view') {
        // A list of names is never taken for a callable: an array of two
        // keys could otherwise read as [class, method].
        if (!is_array($form_names) && is_callable($form_names)) {
            $form_names = call_user_func($form_names);
        }

        return (pg_link_map_key(array('form_names' => (array) $form_names), 'form_names', $slug) !== null) ? $reaches_page : $unknown;
    }

    return $unknown;
}

/**
 * What a visitor meets beyond the name lookup, for the SEO pass, from two
 * keys the callers that judge links fill: a page in gone_pages (an archived
 * folder or the Recycle Bin, get_page.php answers 410), a file in gone_files
 * (the Recycle Bin, get_file.php asks a visitor to sign in) or a product or
 * group in gone_products / gone_product_groups (switched off, the shop's
 * pages answer 410) leads nowhere, nor does a record in gone_records (taken
 * off the site, its page answers 404), and a
 * name nothing answers is redirected when one of short_link_patterns matches
 * it, as pg_short_link_not_found() does at the 404: the name as it came and
 * in a short link's stored form, without letter case. The pattern rule of
 * pg_short_link_pattern_regex(), kept here as the resolver does not load the
 * short link module.
 *
 * @param array  $result pg_link_resolve_item() of the item
 * @param string $item   the item name without its language directory
 * @param array  $maps   see pg_link_resolve_item(), with gone_pages (page id
 *                       => true), gone_files (file id => true),
 *                       gone_products and gone_product_groups (id => true),
 *                       gone_records (page id => lower-case names => true) and
 *                       short_link_patterns (names)
 * @return array type, id, class
 */
function pg_link_seo_verdict($result, $item, $maps)
{
    if ((($result['type'] === 'page') && isset($maps['gone_pages'][(int) $result['id']]))
        || (($result['type'] === 'file') && isset($maps['gone_files'][(int) $result['id']]))
        || (($result['type'] === 'product') && isset($maps['gone_products'][(int) $result['id']]))
        || (($result['type'] === 'product_group') && isset($maps['gone_product_groups'][(int) $result['id']]))
        || (($result['type'] === 'page') && !empty($maps['gone_records'][(int) $result['id']])
            && isset($maps['gone_records'][(int) $result['id']][pg_link_record_segment($item, $maps)]))
    ) {
        return array('type' => 'unknown', 'id' => 0, 'class' => 'gone');
    }

    if (($result['type'] !== 'unknown') || ($result['class'] !== 'unknown') || empty($maps['short_link_patterns'])) {
        return $result;
    }

    $name = trim(pg_link_old_address_name($item), '/');

    if ($name === '') {
        return $result;
    }

    $forms = array_unique(array($name, pg_link_short_link_stored_name($name)));

    foreach ($maps['short_link_patterns'] as $pattern) {
        $quoted = array();

        foreach (explode('*', (string) $pattern) as $part) {
            $quoted[] = preg_quote($part, '#');
        }

        $regex = '#^' . implode('(.*?)', $quoted) . '$#iu';

        foreach ($forms as $form) {
            if (@preg_match($regex, $form) === 1) {
                return array('type' => 'short_link', 'id' => 0, 'class' => 'short_link');
            }
        }
    }

    return $result;
}

/**
 * The record name an address asks a page for (/<page>/<name>), in lower case;
 * '' for the page itself, a page named with a slash included.
 *
 * @param string $item the item name without its language directory
 * @param array  $maps see pg_link_resolve_item()
 * @return string
 */
function pg_link_record_segment($item, $maps)
{
    $item = pg_link_old_address_name($item);
    $slash = mb_strpos($item, '/');

    if (($slash === false) || (pg_link_map_key($maps, 'pages', $item) !== null)) {
        return '';
    }

    return mb_strtolower(trim(mb_substr($item, $slash + 1), '/'), 'UTF-8');
}

/**
 * Of the names records off the site hold, those no record on the site
 * answers, under its name of today or an earlier one, without letter case.
 *
 * @param string[] $off  names of the records off the site
 * @param string[] $live names the records on the site answer
 * @return array lower-case name => true
 */
function pg_link_gone_record_names($off, $live)
{
    $fold = function ($names) {
        $folded = array();

        foreach ((array) $names as $name) {
            $folded[mb_strtolower(trim((string) $name), 'UTF-8')] = true;
        }

        unset($folded['']);

        return $folded;
    };

    return array_diff_key($fold($off), $fold($live));
}

/**
 * Cuts the language directory off an item name (/de/about is the page
 * "about" in German): only a prefix the site has, compared as written, the
 * way router.php compares it.
 *
 * @param string $item      pg_link_parse() item
 * @param array  $languages prefix => language code (pg_tr_prefix_map())
 * @return array language (the prefix, '' for none), item (the rest)
 */
function pg_link_split_language($item, $languages)
{
    $item = (string) $item;
    $slash = strpos($item, '/');
    $first = ($slash === false) ? $item : substr($item, 0, $slash);

    if (($first === '') || !is_array($languages) || !array_key_exists($first, $languages)) {
        return array('language' => '', 'item' => $item);
    }

    return array('language' => $first, 'item' => ($slash === false) ? '' : ltrim((string) substr($item, $slash + 1), '/'));
}

/**
 * One item name of this site resolved as the router does: the language
 * directory cut off first (router.php routes the rest as an address without
 * one), then pg_link_resolve_item().
 *
 * @param string         $item       pg_link_parse() item
 * @param array          $maps       see pg_link_resolve_item()
 * @param array          $languages  prefix => language code (pg_tr_prefix_map())
 * @param array|callable $form_names see pg_link_resolve_item()
 * @return array type, id, class (see pg_link_resolve_item())
 */
function pg_link_resolve_site_item($item, $maps, $languages, $form_names = array())
{
    $split = pg_link_split_language($item, $languages);

    return pg_link_resolve_item($split['item'], $maps, $form_names);
}

/**
 * One href resolved: pg_link_parse(), then pg_link_resolve_item().
 *
 * @param mixed          $href
 * @param array          $maps       see pg_link_resolve_item()
 * @param array          $env        pg_link_resolve_env()
 * @param array|callable $form_names see pg_link_resolve_item()
 * @return array type (page, product, product_group, file, short_link,
 *               external, unknown), id, class
 */
function pg_link_resolve($href, $maps, $env, $form_names = array())
{
    $parsed = pg_link_parse($href, $env);

    if ($parsed['result'] !== null) {
        return $parsed['result'];
    }

    return pg_link_resolve_item($parsed['item'], $maps, $form_names);
}

/**
 * The names a set of item names can be looked up by: each item itself, the
 * form a short link stores it in and, for a pretty address, the page name
 * before its slash; and the slugs after it (products, product groups, form
 * records). Kept in first-seen order, each once.
 *
 * @param string[] $items pg_link_parse() items
 * @return array items, slugs
 */
function pg_link_lookup_names($items)
{
    $names = array();
    $slugs = array();

    foreach ((array) $items as $item) {
        $item = pg_link_old_address_name($item);

        if ($item === '') {
            continue;
        }

        $names[$item] = true;

        $stored = pg_link_short_link_stored_name($item);

        if ($stored !== '') {
            $names[$stored] = true;
        }

        if (mb_strpos($item, '/') !== false) {
            $names[mb_substr($item, 0, mb_strpos($item, '/'))] = true;
            $slug = trim(mb_substr($item, mb_strpos($item, '/') + 1), '/');

            if ($slug !== '') {
                $slugs[$slug] = true;
            }
        }
    }

    return array('items' => array_map('strval', array_keys($names)), 'slugs' => array_map('strval', array_keys($slugs)));
}

/**
 * Name maps holding only what the given item names can reach, in the shape
 * pg_seo_link_maps() returns, plus form_names (address names of submitted
 * forms among the slugs). For a caller that resolves the links of one page:
 * a few small IN() reads instead of every name of the site.
 *
 * @param string[] $items pg_link_parse() items
 * @return array
 */
function pg_link_maps_for_items($items)
{
    $maps = array(
        'pages' => array(),
        'files' => array(),
        'short_links' => array(),
        'products' => array(),
        'product_groups' => array(),
        'home_page_id' => (int) db_value("SELECT page_id FROM page WHERE page_home = 'yes' ORDER BY page_id LIMIT 1"),
        'form_names' => array(),
    );

    $names = pg_link_lookup_names($items);

    $in = function ($values) {
        return "'" . implode("','", array_map('e', $values)) . "'";
    };

    if ($names['items']) {
        foreach (db_items("SELECT page_id, page_name, page_type, layout_type, page_folder FROM page WHERE page_name IN (" . $in($names['items']) . ")") as $row) {
            $maps['pages'][(string) $row['page_name']] = array(
                'id' => (int) $row['page_id'],
                'type' => (string) $row['page_type'],
                'layout_type' => (string) $row['layout_type'],
                'folder' => (int) $row['page_folder'],
            );
        }

        foreach (db_items("SELECT id, name FROM files WHERE name IN (" . $in($names['items']) . ")") as $row) {
            $maps['files'][(string) $row['name']] = (int) $row['id'];
        }

        foreach (db_items("SELECT name FROM short_links WHERE name IN (" . $in($names['items']) . ")") as $row) {
            $maps['short_links'][(string) $row['name']] = true;
        }
    }

    if ($names['slugs']) {
        if (defined('ECOMMERCE') && (ECOMMERCE == true)) {
            foreach (db_items("SELECT id, address_name FROM products WHERE address_name IN (" . $in($names['slugs']) . ")") as $row) {
                $maps['products'][(string) $row['address_name']] = (int) $row['id'];
            }

            foreach (db_items("SELECT id, address_name FROM product_groups WHERE address_name IN (" . $in($names['slugs']) . ")") as $row) {
                $maps['product_groups'][(string) $row['address_name']] = (int) $row['id'];
            }
        }

        foreach (db_items("SELECT address_name FROM forms WHERE address_name IN (" . $in($names['slugs']) . ")") as $row) {
            $maps['form_names'][(string) $row['address_name']] = true;
        }
    }

    return pg_link_maps_fold($maps);
}

// Name lookups the SEO resolver needs, loaded once per request.
//
// Three maps and two small sets, all keyed by the exact string the router
// compares against. Building them costs three scans of narrow columns; the
// alternative is a query per link, and a page with a navigation menu has
// dozens.
function pg_seo_link_maps()
{
    static $maps = null;

    if ($maps !== null) {
        return $maps;
    }

    $maps = array(
        'pages' => array(),
        'files' => array(),
        'short_links' => array(),
        'products' => array(),
        'product_groups' => array(),
        'home_page_id' => 0,
        'gone_pages' => array(),
        'gone_files' => array(),
        'gone_products' => array(),
        'gone_product_groups' => array(),
        'gone_records' => pg_seo_gone_records(),
        'short_link_patterns' => array(),
    );

    // Whether a folder is in the Recycle Bin, asked once per folder.
    $binned_folders = array();
    $binned = function ($folder_id) use (&$binned_folders) {
        if (!isset($binned_folders[$folder_id])) {
            $binned_folders[$folder_id] = function_exists('pg_folder_binned') && pg_folder_binned($folder_id);
        }

        return $binned_folders[$folder_id];
    };

    foreach (db_items(
        "SELECT page.page_id, page.page_name, page.page_type, page.layout_type, page.page_home, page.page_folder, folder.folder_archived
        FROM page
        LEFT JOIN folder ON page.page_folder = folder.folder_id") as $row
    ) {
        $maps['pages'][(string) $row['page_name']] = array(
            'id' => (int) $row['page_id'],
            'type' => (string) $row['page_type'],
            'layout_type' => (string) $row['layout_type'],
            'folder' => (int) $row['page_folder'],
        );

        if (((string) $row['page_home']) === 'yes') {
            $maps['home_page_id'] = (int) $row['page_id'];
        }

        // Archived or in the Recycle Bin: get_page.php answers 410 to a
        // visitor (pg_link_seo_verdict()).
        if ((((string) $row['folder_archived']) === '1')
            || $binned((int) $row['page_folder'])
        ) {
            $maps['gone_pages'][(int) $row['page_id']] = true;
        }
    }

    foreach (db_items("SELECT id, name, folder FROM files") as $row) {
        $maps['files'][(string) $row['name']] = (int) $row['id'];

        if ($binned((int) $row['folder'])) {
            $maps['gone_files'][(int) $row['id']] = true;
        }
    }

    // Only the links the router answers by name (pg_link_short_link_answers()).
    // short_links.* so a column a later step adds is read where it exists.
    foreach (db_items(
        "SELECT short_links.*, page.page_name, files.name AS file_name
        FROM short_links
        LEFT JOIN page ON short_links.page_id = page.page_id
        LEFT JOIN files ON short_links.file_id = files.id
        ORDER BY short_links.id") as $row
    ) {
        $answers = pg_link_short_link_answers($row, time());

        if ($answers === 'exact') {
            $maps['short_links'][(string) $row['name']] = true;
        } elseif (($answers === 'pattern') && (count($maps['short_link_patterns']) < 5000)) {
            // As many as the router tries (PG_SHORT_LINK_PATTERN_LIMIT), in
            // its id order.
            $maps['short_link_patterns'][] = (string) $row['name'];
        }
    }

    // Item namespaces reachable through a slash in a pretty URL. Only these
    // three exist, which is what makes an unresolved slug a confident
    // finding rather than a guess.
    if (defined('ECOMMERCE') && (ECOMMERCE == true)) {
        foreach (db_items("SELECT id, address_name, enabled FROM products WHERE address_name <> ''") as $row) {
            $maps['products'][(string) $row['address_name']] = (int) $row['id'];

            // Off sale or in the Recycle Bin (which switches it off): the
            // shop's pages answer 410 (pg_link_seo_verdict()).
            if ((string) $row['enabled'] !== '1') {
                $maps['gone_products'][(int) $row['id']] = true;
            }
        }

        foreach (db_items("SELECT id, address_name, enabled FROM product_groups WHERE address_name <> ''") as $row) {
            $maps['product_groups'][(string) $row['address_name']] = (int) $row['id'];

            if ((string) $row['enabled'] !== '1') {
                $maps['gone_product_groups'][(int) $row['id']] = true;
            }
        }
    }

    $maps = pg_link_maps_fold($maps);

    return $maps;
}

/**
 * The addresses of records taken off the site (or never on it), by the page
 * that shows the form's records to everyone: that page answers 404 for them.
 * A form without such a page is left out, as is a view people read their own
 * unfinished records on (pg_ap_record_page()).
 *
 * @return array page id => array(lower-case name => true)
 */
function pg_seo_gone_records()
{
    $gone = array();
    $form_page_ids = db_values("SELECT DISTINCT page_id FROM forms WHERE complete = 0 AND address_name <> ''");

    if (!$form_page_ids) {
        return $gone;
    }

    if (!function_exists('pg_ap_record_page')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');
    }

    $old_names = function_exists('pg_record_old_address_ready') && pg_record_old_address_ready();

    foreach ($form_page_ids as $form_page_id) {
        $form_page_id = (int) $form_page_id;

        if (!check_if_pretty_urls_are_enabled($form_page_id)) {
            continue;
        }

        $page = pg_ap_record_page($form_page_id);

        if ($page === null) {
            continue;
        }

        $names = array();

        foreach (array('off' => 0, 'live' => 1) as $side => $complete) {
            $names[$side] = db_values(
                "SELECT address_name FROM forms
                WHERE page_id = '" . $form_page_id . "' AND complete = " . $complete . " AND address_name <> ''");

            if ($old_names) {
                $names[$side] = array_merge($names[$side], db_values(
                    "SELECT form_old_address.address_name
                    FROM form_old_address
                    INNER JOIN forms ON forms.id = form_old_address.form_id AND forms.page_id = form_old_address.page_id
                    WHERE form_old_address.page_id = '" . $form_page_id . "' AND forms.complete = " . $complete));
            }
        }

        $gone_names = pg_link_gone_record_names($names['off'], $names['live']);

        if ($gone_names) {
            $gone[$page['page_id']] = (isset($gone[$page['page_id']]) ? $gone[$page['page_id']] : array()) + $gone_names;
        }
    }

    return $gone;
}

// Address names of submitted forms, loaded only if a form list view link is
// actually seen. Sites with a large blog have many, and most pages never
// link to one.
function pg_seo_form_address_names()
{
    static $names = null;

    if ($names === null) {
        $names = array();

        foreach (db_items("SELECT address_name FROM forms WHERE address_name <> ''") as $row) {
            $names[(string) $row['address_name']] = true;
        }
    }

    return $names;
}

/**
 * Edges of the SEO link graph from stored seo_link rows that point at a page:
 * how many links each page receives and which pages each page links to.
 *
 * A page's link to itself (the navigation item of the page being viewed, a
 * breadcrumb's last step) is neither: counted as incoming it hid an orphan
 * page whose only link was its own menu item.
 *
 * @param array $rows from_type, from_id, to_id
 * @return array incoming (page id => link count), outgoing (page id => array(page id => true))
 */
function pg_seo_link_graph_edges($rows)
{
    $incoming = array();
    $outgoing = array();

    foreach ($rows as $row) {
        $to_id = (int) $row['to_id'];
        $from_id = (int) $row['from_id'];
        $from_page = (((string) $row['from_type']) === 'page');

        if ($from_page && ($from_id === $to_id)) {
            continue;
        }

        $incoming[$to_id] = isset($incoming[$to_id]) ? $incoming[$to_id] + 1 : 1;

        // A link from a product description counts as an incoming link but
        // not as a step in the click path: a visitor reaches the product
        // through a page first.
        if ($from_page) {
            $outgoing[$from_id][$to_id] = true;
        }
    }

    return array('incoming' => $incoming, 'outgoing' => $outgoing);
}

/**
 * The graph findings of one page: orphan_page when nothing links to it,
 * depth_too_deep when the click path from the home page is longer than three.
 * The home page is never an orphan: the site's own address reaches it, and a
 * link to it written as the bare host or only from its own menu counts as no
 * incoming link.
 *
 * @param int   $page_id
 * @param array $incoming     page id => link count (pg_seo_link_graph_edges())
 * @param array $depth        page id => clicks from the home page
 * @param int   $home_page_id
 * @param array $severities   code => severity (pg_seo_link_severities())
 * @return array code => finding
 */
function pg_seo_link_graph_findings($page_id, $incoming, $depth, $home_page_id, $severities)
{
    $page_id = (int) $page_id;
    $findings = array();

    if (empty($incoming[$page_id]) && ($page_id !== (int) $home_page_id)) {
        $findings['orphan_page'] = array(
            'code' => 'orphan_page',
            'severity' => $severities['orphan_page'],
            'occurrences' => 1,
            'source' => 'generated',
            'detail' => '',
        );
    }

    if (isset($depth[$page_id]) && ($depth[$page_id] > 3)) {
        $findings['depth_too_deep'] = array(
            'code' => 'depth_too_deep',
            'severity' => $severities['depth_too_deep'],
            'occurrences' => 1,
            'source' => 'generated',
            'detail' => (string) $depth[$page_id],
        );
    }

    return $findings;
}
