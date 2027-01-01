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
 * What a PHP block of a style's code does, read as text: whether it can
 * print (an output or an include in it), and the blocks it opens and closes.
 * A text or a comment inside it counts for nothing.
 *
 * @param string $block  "<?php ... ?>"
 * @param array  $open   the open blocks before it: true for each branch
 * @return array  'prints' (bool), 'open' (after it)
 */
function pg_legacy_own_files_php($block, $open)
{
    $code = (string)preg_replace('~\'(?:\\\\.|[^\'\\\\])*\'|"(?:\\\\.|[^"\\\\])*"|/\*.*?\*/|(?://|#)[^\r\n]*?(?=\?>|[\r\n]|\z)~s', "''", (string)$block);
    $prints = strpos($code, '<?=') === 0
        || preg_match('~(?<!\$|->|::|\w)(?:echo|print|printf|vprintf|print_r|var_dump|readfile|passthru|include|include_once|require|require_once)\b(?!\s*=[^=])~i', $code);
    preg_match_all('~[{}]|\bend(?:if|for|foreach|while|switch)\b|\b(?:if|for|foreach|while|switch)\s*(\((?:[^()]++|(?1))*\))\s*:~i', (string)preg_replace('~\belse\s*if\b~i', 'elseif', $code), $marks);
    foreach ($marks[0] as $mark) {
        if ($mark === '}' || stripos($mark, 'end') === 0) array_pop($open);
        else $open[] = true;
    }
    return array('prints' => (bool)$prints, 'open' => $open);
}

/**
 * The line of a PHP block a person looks for in the style: the first one
 * that prints or includes, else the block's own first line.
 *
 * @param string $block
 * @return string  at most 121 characters
 */
function pg_legacy_own_files_php_line($block)
{
    $lines = array_values(array_filter(array_map('trim', preg_split('~\r\n|\r|\n~', (string)$block)), 'strlen'));
    $line = $lines ? $lines[0] : '';
    foreach ($lines as $l) {
        if (pg_legacy_own_files_php($l, array())['prints']) {
            $line = $l;
            break;
        }
    }
    return mb_strlen($line) > 120 ? mb_substr($line, 0, 120) . '…' : $line;
}

/**
 * The files a classic style's link and script tags name, in document order.
 * Hints (preconnect, preload and the like) load nothing by themselves and
 * are left out. A tag inside a comment (a conditional comment too), a script or a
 * style block is text there, as the HTML importer reads the code.
 *
 * @param string $code
 * @return array  'files' (list of array('kind' => 'css'|'js'|'other' (an
 *                icon, a manifest, a data script), 'address' (the one
 *                the design keeps, else as written; a data script is
 *                named by its tag), 'late' (a preload
 *                its onload turns into a stylesheet), 'when' (bool: it stands
 *                between a PHP block's branches, or its media or rel
 *                holds it back))),
 *                'php' (list of lines: the PHP between the tags that can
 *                print, and so may load more)
 */
function pg_legacy_own_files($code)
{
    $mask = pg_legacy_own_files_mask(pg_legacy_own_files_code($code));
    // Comments go blank and keep their length: a block in one runs too, and
    // where each block stands says which tags it holds.
    $text = (string)preg_replace_callback('~<!--.*?-->~s', function ($m) {
        return str_repeat(' ', strlen($m[0]));
    }, $mask['code']);
    // What stands inside a tag, a script or a style is not between tags.
    $between = (string)preg_replace('~<(script|style|textarea|title)\b[^>]*>.*?</\1\s*>|<[a-z/!][^>]*>~is', '', $text);
    $steps = array();
    $open = array();
    $php = array();
    preg_match_all('~pgphp\d+block~', $mask['code'], $words, PREG_OFFSET_CAPTURE);
    foreach ($words[0] as $word) {
        if (!isset($mask['blocks'][$word[0]])) continue;
        $block = $mask['blocks'][$word[0]];
        $does = pg_legacy_own_files_php($block, $open);
        $open = $does['open'];
        $steps[] = array($word[1], (bool)$open);
        if ($does['prints'] && strpos($between, $word[0]) !== false) $php[pg_legacy_own_files_php_line($block)] = true;
    }
    $under = function ($at) use ($steps) {
        $held = false;
        foreach ($steps as $step) {
            if ($step[0] > $at) break;
            $held = $step[1];
        }
        return $held;
    };
    $attr = function ($attrs, $name) use ($mask) {
        if (!preg_match('~\s' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~i', ' ' . $attrs, $m)) return '';
        return strtr(trim(html_entity_decode((string)end($m), ENT_QUOTES | ENT_HTML5, 'UTF-8')), $mask['blocks']);
    };
    $out = array('files' => array(), 'php' => array_map('strval', array_keys($php)));
    preg_match_all('~<script\b([^>]*)>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>|<link\b([^>]*)>~is', $text, $hits, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($hits as $hit) {
        $at = $hit[0][1];
        // A group that took no part stands at -1.
        foreach ($hit as $i => $part) {
            if ($part[1] < 0) unset($hit[$i]);
            else $hit[$i] = $part[0];
        }
        $late = false;
        $held = $under($at);
        $kind = 'css';
        if (isset($hit[2])) {
            $rel = $attr($hit[2], 'rel');
            if (stripos($rel, 'stylesheet') === false) {
                $late = stripos($rel, 'preload') !== false && stripos($attr($hit[2], 'onload'), 'stylesheet') !== false;
                if (!$late && ($rel === '' || preg_match('~\b(?:preconnect|dns-prefetch|prefetch|preload|modulepreload|prerender)\b~i', $rel))) continue;
                if (!$late) $kind = 'other';
            }
            $address = $attr($hit[2], 'href');
            // A design row carries no media: a sheet for print, or one the
            // visitor picks, would apply on every screen.
            if ($kind === 'css' && (stripos($rel, 'alternate') !== false
                || !preg_match('~^(?:|all|screen)$~i', $attr($hit[2], 'media')))) $held = true;
        } elseif (isset($hit[1])) {
            $kind = 'js';
            $address = $attr($hit[1], 'src');
            $type = $attr($hit[1], 'type');
            if ($address === '' && !pg_di_script_type_runs($type)) {
                $kind = 'other';
                $address = '<script type="' . $type . '">';
            }
        } else {
            continue;
        }
        if ($address === '') continue;
        $kept = $address[0] !== '<' ? pg_legacy_own_files_address($address) : null;
        $out['files'][] = array('kind' => $kind, 'address' => $kept !== null ? $kept : $address, 'late' => $late, 'when' => $held);
    }
    return $out;
}

/**
 * The PHP of a style that the move does not carry, by the text of one block:
 * the first that can print, else the first.
 *
 * @param string $code
 * @return string  '' for none
 */
function pg_legacy_own_files_first_php($code)
{
    $blocks = array_values(pg_legacy_own_files_mask(pg_legacy_own_files_code($code))['blocks']);
    foreach ($blocks as $block) {
        if (pg_legacy_own_files_php($block, array())['prints']) return pg_legacy_own_files_php_line($block);
    }
    return $blocks ? pg_legacy_own_files_php_line($blocks[0]) : '';
}

/**
 * What a classic page's code loads and the design would not, or would load
 * another way. Every link and script tag of the code is either in the
 * design's rows, a Google Fonts link the design keeps among its fonts, a
 * hint, or named here.
 *
 * @param string $code                the classic style's code
 * @param array  $rows                'css', 'js': the design's asset rows
 * @param string $path                PATH
 * @param string $software_directory  SOFTWARE_DIRECTORY
 * @return array  'files' (lost: addresses, stylesheets first, as the page
 *                loads them), 'when' (addresses the design loads on every
 *                page and the classic page under a condition),
 *                'php' (lines of the PHP that may load more)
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
    $lost = array('css' => array(), 'js' => array(), 'other' => array());
    $always = array();
    $when = array();
    foreach ($read['files'] as $f) {
        $address = trim(pg_designer_resolve_output_placeholders($f['address'], (string)$path, (string)$software_directory));
        if (isset($loaded[$f['kind'] . '|' . $address])) {
            if ($f['when']) $when[$address] = true;
            else $always[$address] = true;
            continue;
        }
        if ($f['kind'] === 'css' && pg_di_is_google_fonts($address) && pg_di_parse_google_fonts($address)) continue;
        $lost[$f['kind']][$address] = true;
    }
    return array('files' => array_map('strval', array_merge(array_keys($lost['css']), array_keys($lost['js']), array_keys($lost['other']))),
                 'when' => array_map('strval', array_keys(array_diff_key($when, $always))), 'php' => $read['php']);
}
