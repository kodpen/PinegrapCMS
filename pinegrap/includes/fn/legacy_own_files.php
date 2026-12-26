<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The own stylesheets and scripts of a classic style (or of a region), as
 * the move to the Page Design Studio reads them from the code. A classic
 * page is evaluated as PHP, so a file is often loaded through the cache
 * helper, href="/<?=smart_cache('x.css')?>"; the page of a design is not,
 * and the code importer cannot resolve such an address. The helper's calls
 * are turned into the plain address first (get_page.php versions every
 * local stylesheet and script address it prints, so the file still loads
 * fresh after a change), and what the design would still not load is named.
 *
 * Reads the code as text: no PHP of a style is ever run here.
 *
 * Pure: no query, no file.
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
 * The code with every cache helper call that stands inside an href or src
 * value replaced by the file name it names: <?=smart_cache('x.css')?> and
 * <?php echo smart_cache("x.css"); ?>, in any spacing. A call whose argument
 * is not one plain text stays, and so does one the address goes on after
 * with "&": the version query it continues would be gone.
 *
 * @param string $code
 * @param bool   $assets_only  only names ending in .css or .js: a region's
 *                             image keeps its call, its address gets no
 *                             version anywhere else
 * @return string
 */
function pg_legacy_own_files_code($code, $assets_only = false)
{
    $code = (string)$code;
    if (stripos($code, 'smart_cache') === false) return $code;
    $call = '~<\?(?:=|php\s+(?:echo|print)\b|\s*(?:echo|print)\b)\s*(\(\s*)?\\\\?smart_cache\s*\(\s*([\'"])([^\'"$\\\\<>\r\n]+)\2\s*\)\s*(?(1)\)\s*);?\s*\?>(?!&)~i';
    if (!preg_match_all($call, $code, $hits, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) return $code;
    $out = '';
    $at = 0;
    foreach ($hits as $hit) {
        $out .= substr($code, $at, $hit[0][1] - $at);
        $at = $hit[0][1] + strlen($hit[0][0]);
        $name = trim($hit[3][0]);
        // What stands before the call has to be the start of the value.
        $address = preg_match('~(?<![\w-])(?:href|src)\s*=\s*(?:"[^"<>]*|\'[^\'<>]*|[^\s"\'<>]*)$~i', (string)substr($out, -512))
            && (!$assets_only || preg_match('~\.(?:css|js)$~i', $name));
        $out .= $address ? $name : $hit[0][0];
    }
    return $out . substr($code, $at);
}

/**
 * The address a design's asset row keeps for one in a classic style's code:
 * a full address, one from the site's root and one starting with a site
 * placeholder as written; a plain relative one from the root, where the
 * site's pages stand. null for what a design cannot print: PHP, a way up.
 *
 * @param string $address
 * @return string|null
 */
function pg_legacy_own_files_address($address)
{
    $address = trim((string)$address);
    if ($address === '' || strpos($address, '<?') !== false) return null;
    if ($address[0] === '/' || preg_match('#^(?:[a-z][a-z0-9+.\-]*:|\{(?:path|software_directory)\})#i', $address)) return $address;
    while (strpos($address, './') === 0) $address = (string)substr($address, 2);
    if ($address === '' || strpos('?#', $address[0]) !== false || strpos($address, '..') !== false) return null;
    return '{path}' . $address;
}

/**
 * The code with each remaining PHP block replaced by a word, so that its
 * quotes and its closing mark do not cut a tag, and what it prints is not
 * read as markup.
 *
 * @param string $code
 * @return array  'code', 'blocks' (word => PHP block)
 */
function pg_legacy_own_files_mask($code)
{
    $blocks = array();
    $masked = preg_replace_callback('~<\?(?!xml\b).*?(?:\?>|\z)~is', function ($m) use (&$blocks) {
        $word = 'pgphp' . count($blocks) . 'block';
        $blocks[$word] = $m[0];
        return $word;
    }, (string)$code);
    return array('code' => (string)$masked, 'blocks' => $blocks);
}

/**
 * The stylesheets and scripts a classic style's code loads, in document
 * order. A tag inside a comment (a conditional comment too), a script or a
 * style block is text there, as the HTML importer reads the code.
 *
 * @param string $code
 * @return array  'files' (list of array('kind' => 'css'|'js', 'address' (the
 *                one the design keeps, else as written), 'late' (a preload
 *                its onload turns into a stylesheet), 'type' (a script's))),
 *                'php' (bool: PHP stands outside those addresses)
 */
function pg_legacy_own_files($code)
{
    $mask = pg_legacy_own_files_mask(pg_legacy_own_files_code($code));
    $text = (string)preg_replace('~<!--.*?-->~s', '', $mask['code']);
    $attr = function ($attrs, $name) use ($mask) {
        if (!preg_match('~\s' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~i', ' ' . $attrs, $m)) return '';
        return strtr(trim(html_entity_decode((string)end($m), ENT_QUOTES | ENT_HTML5, 'UTF-8')), $mask['blocks']);
    };
    $out = array('files' => array(), 'php' => false);
    preg_match_all('~<script\b([^>]*)>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>|<link\b([^>]*)>~is', $text, $hits, PREG_SET_ORDER);
    foreach ($hits as $hit) {
        $late = false;
        $type = '';
        if (isset($hit[2])) {
            $rel = $attr($hit[2], 'rel');
            if (stripos($rel, 'stylesheet') === false) {
                $late = stripos($rel, 'preload') !== false && stripos($attr($hit[2], 'onload'), 'stylesheet') !== false;
                if (!$late) continue;
            }
            $kind = 'css';
            $address = $attr($hit[2], 'href');
        } elseif (isset($hit[1])) {
            $kind = 'js';
            $address = $attr($hit[1], 'src');
            $type = strtolower($attr($hit[1], 'type'));
        } else {
            continue;
        }
        if ($address === '') continue;
        $kept = pg_legacy_own_files_address($address);
        $out['files'][] = array('kind' => $kind, 'address' => $kept !== null ? $kept : $address, 'late' => $late, 'type' => $type);
    }
    // The PHP of an address goes with the address.
    foreach ($mask['blocks'] as $word => $block) {
        if (strpos($text, $word) === false) continue;
        foreach ($out['files'] as $f) {
            if (strpos($f['address'], $block) !== false) continue 2;
        }
        $out['php'] = true;
    }
    return $out;
}

/**
 * What a classic page's code loads and the design would not. A Google Fonts
 * link kept as fonts and a script of a type no browser runs are left out by
 * the importer on purpose; they are not lost.
 *
 * @param string $code                the classic style's code
 * @param array  $rows                'css', 'js': the design's asset rows
 * @param string $path                PATH
 * @param string $software_directory  SOFTWARE_DIRECTORY
 * @return array  'files' (addresses, stylesheets first, as the page loads
 *                them), 'php' (bool: other PHP that may load more)
 */
function pg_legacy_own_files_lost($code, $rows, $path, $software_directory)
{
    $loaded = array();
    foreach (array('css', 'js') as $kind) {
        foreach ((array)($rows[$kind] ?? array()) as $a) {
            if (!is_array($a) || ($a['type'] ?? '') !== 'external-' . $kind) continue;
            $loaded[$kind . '|' . pg_design_asset_address($a['content'] ?? '', $path, $software_directory)] = true;
        }
    }
    $read = pg_legacy_own_files($code);
    $lost = array('css' => array(), 'js' => array());
    foreach ($read['files'] as $f) {
        $address = trim(pg_designer_resolve_output_placeholders($f['address'], (string)$path, (string)$software_directory));
        if (isset($loaded[$f['kind'] . '|' . $address])) continue;
        if ($f['kind'] === 'css' && pg_di_is_google_fonts($address) && pg_di_parse_google_fonts($address)) continue;
        if ($f['kind'] === 'js' && !pg_di_script_type_runs($f['type'])) continue;
        $lost[$f['kind']][$address] = true;
    }
    return array('files' => array_map('strval', array_merge(array_keys($lost['css']), array_keys($lost['js']))), 'php' => $read['php']);
}
