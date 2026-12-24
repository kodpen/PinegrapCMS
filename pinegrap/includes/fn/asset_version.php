<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The version of a local file's address: ?v= and the file's change time,
 * written where an address leaves the server, so a file replaced under its
 * name is asked for again by browsers and CDNs. pg_version_assets() does it
 * for a page, pg_file_page_address() for one address in an answer,
 * pg_css_versioned() for an uploaded stylesheet.
 *
 * Loaded by includes/fn/output.php, and on its own by get_file.php, which
 * never loads functions.php. The functions here call each other, PHP and
 * includes/http_range.php; the two that need more are only used where
 * functions.php is loaded: pg_file_page_address() (encode_url_path()) and
 * pg_version_assets(), which asks for its image helper first.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(dirname(__DIR__) . '/http_range.php');

/**
 * Resolve a site URL to a file on disk, or '' if it is not one of ours.
 *
 * Two roots, because a Pinegrap URL can mean two different places:
 * uploaded files are served from the site root but physically live in
 * data/files, while software assets sit where their URL says they do.
 */
function pg_asset_path($url)
{
    // Anything with a host is somebody else's server.
    if (preg_match('#^(?:[a-z][a-z0-9+.-]*:)?//#i', $url) || strpos($url, 'data:') === 0) {
        return '';
    }

    $path = $url;

    // Strip the install path so "/sub/styles.css" becomes "styles.css".
    if (defined('PATH') && PATH !== '' && PATH !== '/' && strpos($path, PATH) === 0) {
        $path = substr($path, strlen(PATH));
    }

    $path = pg_asset_decoded_path(ltrim($path, '/'));

    if ($path === '') {
        return '';
    }

    // Uploaded files first: that is where a designer's own assets live.
    // Then the web root, for software assets and anything dropped in by hand.
    // A file a link leads out of its root to is not one of ours.
    foreach (array(FILE_DIRECTORY_PATH, dirname(PG_FUNCTIONS_DIR)) as $root) {
        $candidate = $root . '/' . $path;
        $real = is_file($candidate) ? realpath($candidate) : false;
        $real_root = realpath($root);

        if ($real !== false && $real_root !== false && strpos($real, rtrim($real_root, '/\\') . DIRECTORY_SEPARATOR) === 0) {
            return $candidate;
        }
    }

    return '';
}

/**
 * The path part of a local asset address, decoded, or '' when it is empty
 * or could leave its root: a "..", a backslash or a NUL byte, written plain
 * or percent-encoded. Decoded before the check, so "%2e%2e/" is caught.
 *
 * @param string $path the address without the install path and leading slash
 * @return string
 */
function pg_asset_decoded_path($path)
{
    $path = rawurldecode((string) $path);

    if ($path === '' || strpos($path, '..') !== false || strpbrk($path, "\\\0") !== false) {
        return '';
    }

    return $path;
}

/**
 * Append ?v=<last modified> to local asset URLs, at output time.
 *
 * The version never enters the stored markup. A designer writes
 * src="{path}avatar-1.png" and that is what stays in the database; the query
 * string is added to the response on its way out, so editing the file changes
 * the URL the browser sees without anyone editing the page.
 *
 * This is the only thing that reliably invalidates a CDN. A browser can be
 * told to reload, but Cloudflare caches .css, .js and images by default and
 * neither Ctrl+F5 nor DevTools "disable cache" reaches it — those bypass the
 * browser and the request still lands on the edge, which answers from its own
 * copy. Changing the URL changes the cache key, so there is nothing to purge.
 *
 * Matching is by FILE EXTENSION, not by tag. Rewriting every href would
 * rewrite page links too, and appending a version to /urun/xyz would be a
 * visible bug on every link in the site. An extension list cannot do that:
 * ordinary page URLs do not end in .css or .png.
 *
 * URLs that already carry a query string are left alone — an explicit ?v= is
 * someone's deliberate choice and overriding it would be rude. The exception
 * is a stamp of this function's own form (a ?v= of nine digits or more) that
 * a saved region stored: it is written afresh, or a file replaced since
 * would keep its old address, and its old copy in every browser and cache.
 *
 * A document (.pdf, .docx) is not stamped: get_file.php has browsers ask for
 * it again each time (pg_file_cache_lifetime()), so its link stays as written.
 */
function pg_version_assets($html)
{
    if (!is_string($html) || $html === '') {
        return $html;
    }

    $extensions = pg_version_extension_pattern();

    // A #fragment (a video's #t=0.1, a sprite's #icon) stays after the stamp.
    $html = pg_version_replace(
        '#\b(src|href)(\s*=\s*)(["\'])([^"\'>]+?\.(?:css|js|mjs|' . $extensions . ')(?:\?v=\d{9,})?)((?:\#[^"\'>]*)?\3)#i',
        'pg_version_assets_callback',
        $html
    );

    // A video's poster: a picture, or a frame of the video itself, asked for
    // by the video's address and ?w=&f=.
    if (stripos($html, 'poster') !== false) {
        $html = pg_version_replace(
            '#(\sposter\s*=\s*)(["\'])([^"\'>]*)(\2)#i',
            function ($match) {
                return $match[1] . $match[2] . pg_version_address($match[3], 'pg_asset_version') . $match[4];
            },
            $html
        );
    }

    // CSS backgrounds and fonts of the page itself: a hero picture is mostly
    // a url() in an element's style, or in a <style> block of the design.
    if (stripos($html, 'url(') !== false) {
        $html = pg_version_replace(
            '#(\sstyle\s*=\s*)("[^"]*"|\'[^\']*\')#i',
            function ($match) {
                return $match[1] . pg_version_css($match[2], '&amp;');
            },
            $html
        );
        $html = pg_version_replace(
            '#(<style\b[^>]*>)(.*?)(</style>)#is',
            function ($match) {
                return $match[1] . pg_version_css($match[2], '&') . $match[3];
            },
            $html
        );
    }

    // A srcset lists several addresses of one picture: the responsive ones
    // the visual designer writes (pg_img_responsive_sets()) carry their own
    // ?w= and &f=, and are versioned too, or a replaced file would keep
    // answering from a browser's or a CDN's copy of its derivatives for as
    // long as max-age allows.
    if (stripos($html, 'srcset') !== false) {
        // A file replaced by a narrower one keeps the widths drawn at
        // publish in a stored page: fitted to the file first.
        if (function_exists('pg_img_fit_tags')) {
            $html = pg_img_fit_tags($html, 'pg_img_current_width');
        }

        $html = preg_replace_callback(
            '#(\ssrcset\s*=\s*)(["\'])([^"\']*)(\2)#i',
            function ($match) {
                return $match[1] . $match[2] . pg_version_srcset($match[3], 'pg_asset_version') . $match[4];
            },
            $html
        );
    }

    return $html;
}

/**
 * preg_replace_callback() that leaves the text as it was when PCRE gives up
 * (a limit reached on a very large page): a page without its stamps, not an
 * empty one.
 *
 * @param string   $pattern
 * @param callable $callback
 * @param string   $text
 * @return string
 */
function pg_version_replace($pattern, $callback, $text)
{
    $replaced = preg_replace_callback($pattern, $callback, $text);

    return ($replaced === null) ? $text : $replaced;
}

/**
 * The extensions pg_version_assets() stamps beside scripts and styles, as a
 * part of a pattern.
 *
 * @return string
 */
function pg_version_extension_pattern()
{
    return implode('|', pg_file_stamped_extensions());
}

/**
 * One address as written in a page, with the version of its local picture,
 * font, video or sound: joined to a query the address already has (?w=&f=).
 * A stored stamp (a v= of nine digits or more at its end) is written afresh;
 * any other v= is someone's deliberate choice and stays.
 *
 * @param string   $address    as written, its ampersands as $ampersand
 * @param callable $version_of address (no query, decoded) => version or false
 * @param string   $ampersand  '&amp;' in an attribute, '&' in a <style> block
 * @return string
 */
function pg_version_address($address, $version_of, $ampersand = '&amp;')
{
    $address = (string) $address;
    $hash = preg_match('/(?<!&)#/', $address, $found, PREG_OFFSET_CAPTURE) ? $found[0][1] : strlen($address);
    $fragment = substr($address, $hash);
    $url = preg_replace('/(?:\?|&amp;|&)v=\d{9,}$/D', '', substr($address, 0, $hash));
    $question = strpos($url, '?');
    $base = ($question === false) ? $url : substr($url, 0, $question);

    if (!preg_match('#\.(?:' . pg_version_extension_pattern() . ')$#Di', $base)) {
        return $address;
    }

    if (($question !== false) && preg_match('/(?:^|&amp;|&)v=/', substr($url, $question + 1))) {
        return $address;
    }

    $version = call_user_func($version_of, html_entity_decode($base, ENT_QUOTES, 'UTF-8'));

    if (!$version) {
        return $address;
    }

    // "font.eot?#iefix": the question mark stands with nothing after it.
    if (($question !== false) && ($question === strlen($url) - 1)) {
        return $url . 'v=' . $version . $fragment;
    }

    return $url . (($question === false) ? '?' : $ampersand) . 'v=' . $version . $fragment;
}

/**
 * The address of a picture kept on another site (a CDN), for a name that is
 * one: "https://…", "http://…" or "//…", which goes out as https because a
 * feed or an e-mail has no page to take the scheme from. A space, a letter
 * outside ASCII, a quote and a lone "%" are encoded; what is encoded already
 * stays as it is. Nothing is fetched. Pure.
 *
 * @param mixed $name products.image_name, a gallery's file_name …
 * @return string '' for a file of this site
 */
function pg_product_picture_outside($name)
{
    if (!preg_match('~^(https?:)?//([^/?#\s\\\\]+)(.*)$~Dis', trim((string) $name), $match)) {
        return '';
    }

    $host = $match[2];

    if (preg_match('/[^\x00-\x7F]/', $host) && function_exists('idn_to_ascii') && defined('INTL_IDNA_VARIANT_UTS46')
        && preg_match('/^([^:@]+)(:\d+)?$/D', $host, $parts)) {
        $ascii = @idn_to_ascii(mb_strtolower($parts[1], 'UTF-8'), defined('IDNA_NONTRANSITIONAL_TO_ASCII') ? IDNA_NONTRANSITIONAL_TO_ASCII : 0, INTL_IDNA_VARIANT_UTS46);

        if (is_string($ascii) && ($ascii !== '')) {
            $host = $ascii . (isset($parts[2]) ? $parts[2] : '');
        }
    }

    return (($match[1] === '') ? 'https:' : $match[1]) . '//' . preg_replace_callback(
        '/%(?![0-9A-Fa-f]{2})|[^\x21-\x7E]|["\'<>\\\\^`{|}]/',
        function ($found) {
            return rawurlencode($found[0]);
        },
        $host . $match[3]
    );
}

/**
 * The public address of a product's or a product group's picture: a file of
 * this site with the site's address in front, a picture on another site by
 * its own address (pg_product_picture_outside()).
 *
 * @param mixed       $name products.image_name, a gallery's file_name …
 * @param string|null $base what stands before a file of this site: PATH on a
 *                          page, the site's full address when not given
 * @return string '' for no name, and for a text no browser or service opens a
 *                picture by (data:, javascript:, an address with no host)
 */
function pg_product_picture_url($name, $base = null)
{
    $name = trim((string) $name);

    if ($name === '') {
        return '';
    }

    $outside = pg_product_picture_outside($name);

    if ($outside !== '') {
        return $outside;
    }

    if (preg_match('~^(?:(?:https?:)?//|(?:data|javascript|vbscript|blob):)~i', $name)) {
        return '';
    }

    return (($base === null) ? URL_SCHEME . HOSTNAME_SETTING . PATH : (string) $base) . encode_url_path($name);
}

/**
 * Is an address on another site, where no small copy of a picture can be
 * asked for? The site's own full address is not.
 *
 * @param mixed $url
 * @return bool
 */
function pg_address_is_outside($url)
{
    if (!preg_match('~^(?:https?:)?//([^/?#]+)~i', (string) $url, $match)) {
        return false;
    }

    return !defined('HOSTNAME_SETTING') || (strcasecmp($match[1], (string) HOSTNAME_SETTING) !== 0);
}

/**
 * The address a picture or another file of Files is drawn by where the
 * page's output cannot stamp it (a JSON answer, a script's data, a panel
 * list): its encoded name with the file's change time, so a file replaced
 * under its name shows at once. A name with no file here stays bare, and a
 * product's picture on another site keeps its own address.
 *
 * @param string|null $name files.name
 * @param string|null $base PATH when not given
 * @return string '' for no name
 */
function pg_file_page_address($name, $base = null)
{
    if ((string) $name === '') {
        return '';
    }

    $address = pg_product_picture_url($name, ($base === null) ? PATH : $base);

    return (pg_product_picture_outside($name) !== '') ? $address : pg_version_address($address, 'pg_asset_version', '&');
}

/**
 * A file's name with its version, for a script that builds the address
 * itself from the site's root and the name through encodeURI() (the classic
 * catalog detail's attribute picker, frontend.src.js).
 *
 * @param string|null $name files.name
 * @return string the name as it is when the file is not here
 */
function pg_file_script_name($name)
{
    $name = (string) $name;
    $version = ($name === '') ? false : pg_asset_version('/' . rawurlencode($name));

    return $version ? ($name . '?v=' . $version) : $name;
}

/**
 * CSS with every url() of a local picture or font versioned. A data: address
 * is passed over without being read: an embedded font is megabytes long.
 *
 * @param string   $css        a style attribute's value, a <style> block or
 *                             a stylesheet
 * @param string   $ampersand  pg_version_address()
 * @param callable $version_of pg_version_address()
 * @return string
 */
function pg_version_css($css, $ampersand, $version_of = 'pg_asset_version')
{
    if (stripos($css, 'url(') === false) {
        return $css;
    }

    return pg_version_replace(
        '~(url\(\s*)(&quot;|&#0*39;|&apos;|"|\'|)(?!data:)([^"\'()<>]*?)(\2)(\s*\))~i',
        function ($match) use ($ampersand, $version_of) {
            return $match[1] . $match[2] . pg_version_address($match[3], $version_of, $ampersand) . $match[4] . $match[5];
        },
        $css
    );
}

function pg_version_assets_callback($match)
{
    // A stored stamp is taken off and a fresh one asked for.
    $url = preg_replace('/\?v=\d{9,}$/D', '', $match[4]);

    // Carrying its own parameters.
    if (strpos($url, '?') !== false) {
        return $match[0];
    }

    $version = pg_asset_version($url);

    if (!$version) {
        return $match[0];
    }

    return $match[1] . $match[2] . $match[3] . $url . '?v=' . $version . $match[5];
}

/**
 * The version of a local asset address: its file's modification time (an
 * uploaded stylesheet's: pg_css_version()), or false when it is not a file
 * of this site. Asked once per address.
 *
 * @param string $url without a query string
 * @return int|false
 */
function pg_asset_version($url)
{
    static $versions = array();

    if (!array_key_exists($url, $versions)) {
        $file = pg_asset_path($url);

        if ($file === '') {
            $versions[$url] = false;
        } elseif (pg_css_served_versioned($file)) {
            $versions[$url] = pg_css_version($file, pg_css_placeholders((string) @file_get_contents($file)));
        } else {
            $versions[$url] = @filemtime($file);
        }
    }

    return $versions[$url];
}

/**
 * A srcset value with every local image address versioned.
 *
 * The value is the attribute as written in the HTML, so its ampersands are
 * &amp;: the version joins an address that has a query with &amp;v=. An
 * address already carrying v= is someone's deliberate choice and is left as
 * it is, but one of nine digits or more at its end is a stored stamp and is
 * written afresh, like in pg_version_assets().
 *
 * @param string   $value      the srcset attribute value
 * @param callable $version_of address (no query, decoded) => version or false
 * @return string
 */
function pg_version_srcset($value, $version_of)
{
    $candidates = preg_split('/,\s+/', trim((string) $value));

    foreach ($candidates as $i => $candidate) {

        $parts = preg_split('/\s+/', trim($candidate), 2);
        $address = pg_version_address($parts[0], $version_of);

        if ($address === $parts[0]) {
            continue;
        }

        $parts[0] = $address;
        $candidates[$i] = implode(' ', $parts);
    }

    return implode(', ', $candidates);
}

/**
 * Whether a file is a stylesheet get_file.php sends with its pictures'
 * versions: a .css of Files. A stylesheet of the software is sent by the web
 * server as it lies on the disk.
 *
 * @param string $file path on disk
 * @return bool
 */
function pg_css_served_versioned($file)
{
    return (strtolower(pathinfo((string) $file, PATHINFO_EXTENSION)) === 'css')
        && (strpos((string) $file, FILE_DIRECTORY_PATH . '/') === 0);
}

/**
 * An uploaded stylesheet with its {path} and {software_directory} filled in,
 * as get_file.php sends it.
 *
 * @param string $css
 * @return string
 */
function pg_css_placeholders($css)
{
    $path = defined('PATH') ? PATH : '/';
    $directory = defined('SOFTWARE_DIRECTORY') ? SOFTWARE_DIRECTORY : basename(PG_FUNCTIONS_DIR);

    return str_ireplace(array('{path}', '{software_directory}'), array($path, $directory), (string) $css);
}

/**
 * The change time of an uploaded stylesheet as a browser sees it: its own or
 * that of the newest local picture or font its url()s name. A picture
 * replaced under its name changes the stylesheet's address in the pages
 * (pg_asset_version()) and its Last-Modified (get_file.php), so the copy a
 * browser holds, with the picture's old address in it, is asked for again.
 *
 * @param string $file path on disk
 * @param string $css  its content, placeholders filled in
 * @return int|false
 */
function pg_css_version($file, $css)
{
    $version = @filemtime($file);

    if (($version === false) || (stripos($css, 'url(') === false)) {
        return $version;
    }

    // The addresses are read with the pattern they are stamped with; the
    // stamped text itself is not kept.
    pg_version_css($css, '&', function ($url) use (&$version) {
        $picture = pg_asset_version($url);
        $version = max($version, (int) $picture);

        return false;
    });

    return $version;
}

/**
 * HTML a script writes into a page later (a variant's description in a JSON
 * answer), with its {path} filled in and its pictures' versions: the page's
 * own output never sees it.
 *
 * @param string|null $html
 * @return string
 */
function pg_version_html_answer($html)
{
    return (string) pg_version_assets(str_replace('{path}', defined('PATH') ? PATH : '/', (string) $html));
}
