<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * HTML / ZIP import for the visual designer.
 *
 * Turns a plain HTML file, or a whole HTML project in a ZIP, into visual
 * designer pages: every .html/.htm becomes a page with its own layout tree,
 * every stylesheet, script, image and font referenced by them is stored in
 * the file manager, and the pages' <head> is thrown away in favour of the
 * designer's own — Bootstrap from our sentinels, imported stylesheets and
 * scripts as design assets, Google Fonts in the fonts list.
 *
 * Two callers share this: the designer's "Add Page → Import HTML / ZIP"
 * (adds pages to the open design; the operator reviews and saves) and the
 * file manager's Import ZIP screen (creates a new design outright).
 *
 * What is deliberately NOT carried over:
 *   • <head> markup other than title, meta description, stylesheets, scripts
 *     and Google Fonts — canonical/og/charset/viewport are the renderer's job
 *   • bootstrap*.css / bootstrap*.js / jquery*.js, local or CDN — a design
 *     built on Bootstrap 5 ships its own via the assets panel sentinels; a
 *     second copy would fight. A custom design has no framework of its own,
 *     so there they are the page's and come through like any other file
 *     ('keep_framework'): a project on another Bootstrap (6, say) keeps it.
 *   • the original folder layout of the URLs — files are flat on disk (that
 *     is how files.name works), so assets/css/site.css becomes site.css. The
 *     file manager keeps the folders (Import/<project>/assets/css/…) so the
 *     project stays browsable.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The most an HTML page in an imported ZIP may unpack to, in bytes. A page is
// parsed into a DOM; libxml's memory for it is several times the page and is
// not counted against memory_limit.
define('PG_DI_MAX_HTML', 8 * 1024 * 1024);

// The most folders an archive entry may lie in. Each folder of its path is a
// file manager folder row; a web project is a handful deep.
define('PG_DI_MAX_DEPTH', 16);

// ── Public entry points ─────────────────────────────────────────────────────

/**
 * The refusal of an import request, or null when it may run. The endpoint
 * answers the designer's fetch() in JSON, so it asks this before
 * validate_user() (a login redirect) and validate_token_field() (an HTML
 * page); both stay behind it.
 *
 * @param bool  $logged_in     USER_LOGGED_IN
 * @param int   $role          USER_ROLE (0 administrator, 1 designer, ...)
 * @param mixed $session_token The token kept in the session
 * @param mixed $posted_token  The posted token
 * @return array|null  array(HTTP status, message)
 */
function pg_designer_import_refusal($logged_in, $role, $session_token, $posted_token)
{
    if (!$logged_in) {
        return array(401, lang('Your session has expired. Reload the page and sign in again.'));
    }

    if ((int) $role > 1) {
        return array(403, lang('Access denied.'));
    }

    $session_token = is_string($session_token) ? $session_token : '';
    $posted_token = is_string($posted_token) ? $posted_token : '';

    if (($session_token === '') || !hash_equals($session_token, $posted_token)) {
        return array(403, lang('Your session expired. Reload the page and try again.'));
    }

    return null;
}

/**
 * Import a ZIP archive.
 *
 * @param string $zip_path     Path to the uploaded archive (tmp file is fine)
 * @param string $project_name Folder name under Import/ and default design name
 * @param array  $user         Validated user row
 * @param array  $opts         'skip_names' => page names already in use by the
 *                             caller (open tabs), so new names avoid them;
 *                             'keep_framework' => true for a design without a
 *                             framework of its own (keep Bootstrap / jQuery)
 * @return array  see pg_designer_import_result()
 */
function pg_designer_import_zip($zip_path, $project_name, $user, $opts = array())
{
    $res = pg_designer_import_result();

    // Measured from its directory before anything is inflated: too many
    // entries, too many bytes or not enough disk, and nothing is imported.
    $zip_error = '';
    $zip = pg_zip_import_open($zip_path, $zip_error);
    if ($zip === null) {
        $res['errors'][] = $zip_error;
        return $res;
    }

    // First pass: classify every entry. Nothing is written yet — the final
    // file names have to be known before any HTML or CSS can be rewritten.
    // Each entry keeps its index in the archive, which is what it is read by.
    $entries = array();   // path => array('type' => html|css|js|asset|skip, 'index' => int)
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $it = $zip->statIndex($i, ZipArchive::FL_ENC_RAW);
        $path = ($it === false) ? '' : (string)$it['name'];
        if ($path === '' || substr($path, -1) === '/') continue;
        $norm = pg_di_norm_path('', $path);
        if ($norm === '') continue;
        $type = pg_di_entry_type($norm);
        if ($type === 'skip') continue;
        if ($type === 'blocked') {
            $res['warnings'][] = lang(array('string' => 'Not uploaded, files of that type are not allowed: {var:1}', 'vars' => $norm));
            continue;
        }
        if ($type === 'deep') {
            $res['warnings'][] = lang(array('string' => '{var:1} was not imported: it lies more than {var:2} folders deep.', 'vars' => array(mb_substr($norm, 0, 200), PG_DI_MAX_DEPTH)));
            continue;
        }
        $entries[$norm] = array('type' => $type, 'index' => $i);
    }
    if (empty($entries)) {
        $zip->close();
        $res['errors'][] = lang('The archive contains nothing that can be imported.');
        return $res;
    }
    // Refused before any folder or file is written: an archive without a
    // page used to leave its folders and files behind in the File Manager.
    if (!pg_di_entries_have_html($entries)) {
        $zip->close();
        $res['errors'][] = lang('The archive contains no HTML page.');
        return $res;
    }

    // Strip a common leading directory ("mysite/index.html" → "index.html")
    // so folders in the file manager start at the project, not at the ZIP's
    // wrapper directory.
    $entries = pg_di_strip_common_prefix($entries);

    // Bootstrap / jQuery bundles are replaced by the design's own sentinels;
    // do not even upload them, they would sit unused in the file manager.
    // A design without a framework keeps them: they are its framework.
    $keep_framework = !empty($opts['keep_framework']);
    $fw_skipped = array();
    foreach ($entries as $path => $e) {
        if (!$keep_framework && ($e['type'] === 'css' || $e['type'] === 'js') && pg_di_is_framework_file($path)) {
            $entries[$path]['type'] = 'skip';
            $fw_skipped[] = $path;
            $res['warnings'][] = lang(array('string' => '{var:1} was not imported: the design uses its own Bootstrap / jQuery.', 'vars' => $path));
        }
    }

    // Folder tree in the file manager: Import / <project> / <relative dir>
    $ctx = new stdClass();
    $ctx->user_id    = (int)$user['id'];
    $ctx->folders    = array();
    // What this import writes, so a refused import can take it back
    // (pg_designer_import_undo()).
    $ctx->created    = array('folders' => array(), 'files' => array());
    $ctx->root_id    = pg_di_folder_path(array('Import', $project_name), $ctx);
    $ctx->project    = $project_name;
    $ctx->keep_framework = $keep_framework;
    $ctx->files      = array();  // archive path => array('name','url','type')
    $ctx->warnings   = array();
    $ctx->read_error = '';       // why the last read came back null
    $ctx->read_limit = 0;        // the ceiling of the last read, in bytes
    $ctx->read       = function ($path) use ($zip, $entries, $ctx) {
        // By the entry's own index: the path is the one the common prefix
        // was stripped from, and a name match could find another file that
        // ends the same way (about/index.html for index.html).
        if (!isset($entries[$path]['index'])) { $ctx->read_error = 'missing'; return null; }
        // Whole, but no larger than one entry may be and no further than the
        // size it declares (pg_di_unread_warning() says which it was). A page
        // is parsed into a DOM, whose memory libxml does not count against
        // memory_limit, so it has a ceiling of its own.
        $ctx->read_limit = ($entries[$path]['type'] === 'html') ? PG_DI_MAX_HTML : PG_ZIP_IMPORT_MAX_ENTRY;
        $error = '';
        $content = pg_zip_entry_contents($zip, $entries[$path]['index'], $ctx->read_limit, $error);
        $ctx->read_error = $error;
        return $content;
    };

    // A project on another Bootstrap than the design's 5 loses its own copy
    // above and gets 5 instead — say so, the page will not look the same.
    foreach ($fw_skipped as $path) {
        if (!preg_match('#(?:^|/)bootstrap[^/]*\.(?:css|js)$#i', $path)) continue;
        $code = call_user_func($ctx->read, $path);
        pg_di_note_bootstrap_major(pg_di_bootstrap_major($path, is_string($code) ? substr($code, 0, 400) : ''), $path, $ctx);
    }

    // Second pass: reserve a flat, unique file name for every non-HTML entry
    // so cross-references can be rewritten before anything is written.
    foreach ($entries as $path => $e) {
        if ($e['type'] === 'html' || $e['type'] === 'skip') continue;
        $ctx->files[$path] = array(
            'name' => pg_di_reserve_file_name(basename($path), $ctx),
            'type' => $e['type'],
            'ext'  => strtolower(pathinfo($path, PATHINFO_EXTENSION)),
        );
        $ctx->files[$path]['url'] = OUTPUT_PATH . $ctx->files[$path]['name'];
    }

    // Third pass: write files. CSS gets its url() references rewritten first
    // — a stylesheet pointing at ../img/bg.png must point at the file's new
    // flat name, or every background vanishes on import.
    foreach ($entries as $path => $e) {
        if ($e['type'] === 'html' || $e['type'] === 'skip') continue;
        $content = call_user_func($ctx->read, $path);
        if ($content === null) { $res['warnings'][] = pg_di_unread_warning($path, $ctx); continue; }
        if ($e['type'] === 'css') {
            $content = pg_di_rewrite_css_urls($content, dirname($path), $ctx);
        }
        pg_di_store_file($path, $content, $ctx);
    }

    // Fourth pass: pages. Names are settled for ALL pages first — a link
    // from index.html to hakkinda/index.html has to know what that second
    // file will be called before the first one is converted.
    $taken = isset($opts['skip_names']) && is_array($opts['skip_names']) ? $opts['skip_names'] : array();
    $seen  = array();
    $ctx->page_names = array();
    foreach ($entries as $path => $e) {
        if ($e['type'] !== 'html') continue;
        $ctx->page_names[$path] = pg_di_page_name($path, $taken, $seen);
        $seen[] = $ctx->page_names[$path];
    }
    foreach ($entries as $path => $e) {
        if ($e['type'] !== 'html') continue;
        $html = call_user_func($ctx->read, $path);
        if ($html === null) { $res['warnings'][] = pg_di_unread_warning($path, $ctx); continue; }
        $page = pg_designer_import_html($html, $path, $ctx);
        $page['page_name'] = $ctx->page_names[$path];
        // Each stylesheet and script remembers the pages that used it, so
        // one page's script does not run on every page of the design
        // (pg_di_scope_assets()).
        foreach ($page['css'] as $a)   { $a['page_names'] = array($page['page_name']); $res['css'][] = $a; }
        foreach ($page['js'] as $a)    { $a['page_names'] = array($page['page_name']); $res['js'][]  = $a; }
        foreach ($page['fonts'] as $f) $res['fonts'][] = $f;
        foreach ($page['warnings'] as $w) $res['warnings'][] = $w;
        unset($page['css'], $page['js'], $page['fonts'], $page['warnings']);
        $res['pages'][] = $page;
    }
    $zip->close();
    foreach ($ctx->warnings as $w) $res['warnings'][] = $w;
    $res['css']   = pg_di_scope_assets(pg_di_dedupe_assets($res['css']), count($res['pages']));
    $res['js']    = pg_di_scope_assets(pg_di_dedupe_assets($res['js']), count($res['pages']));
    $res['fonts'] = pg_di_dedupe_fonts($res['fonts']);
    $res['folder_id']    = $ctx->root_id;
    $res['folder_label'] = 'Import / ' . $project_name;
    $res['created']      = $ctx->created;
    if (empty($res['pages'])) {
        // Every page was unreadable: nothing of the import stays.
        $res['errors'][] = lang('None of the pages in the archive could be read.');
        pg_designer_import_undo($res);
    }
    pg_audit_brought('folder', $res['created']['folders']);
    pg_audit_brought('files', array_column($res['created']['files'], 'id'));
    return $res;
}

// True when one of the classified archive entries is an HTML page. Pure.
function pg_di_entries_have_html($entries)
{
    foreach ((array) $entries as $e) {
        if (is_array($e) && isset($e['type']) && $e['type'] === 'html') {
            return true;
        }
    }
    return false;
}

/**
 * Take back what a refused import wrote: its files (disk and row) and the
 * folders it created, newest first, each only while nothing else is in it.
 * Clears $res['created'], so a second call does nothing.
 *
 * @param array $res pg_designer_import_zip()'s result
 */
function pg_designer_import_undo(&$res)
{
    $created = isset($res['created']) && is_array($res['created']) ? $res['created'] : array();
    $res['created'] = array('folders' => array(), 'files' => array());

    foreach ((isset($created['files']) ? $created['files'] : array()) as $f) {
        $id = (int) $f['id'];
        if ($id <= 0) continue;
        db("DELETE FROM files WHERE id = '$id'");
        $name = pg_basename((string) $f['name']);
        if ($name !== '' && is_file(FILE_DIRECTORY_PATH . '/' . $name)) {
            @unlink(FILE_DIRECTORY_PATH . '/' . $name);
        }
    }

    foreach (array_reverse(isset($created['folders']) ? $created['folders'] : array()) as $folder_id) {
        $folder_id = (int) $folder_id;
        if ($folder_id <= 0) continue;
        if ((int) db_value("SELECT COUNT(*) FROM folder WHERE folder_parent = '$folder_id'") > 0) continue;
        if ((int) db_value("SELECT COUNT(*) FROM files WHERE folder = '$folder_id'") > 0) continue;
        if ((int) db_value("SELECT COUNT(*) FROM page WHERE page_folder = '$folder_id'") > 0) continue;
        db("DELETE FROM folder WHERE folder_id = '$folder_id'");
    }

    $res['folder_id'] = 0;
}

/**
 * Import a single HTML document that arrived on its own (no archive).
 * Local stylesheet / script / image references cannot be resolved — there
 * is nothing to resolve them against — so they are reported as warnings
 * and left as-is. CDN references and inline <style>/<script> come through.
 */
function pg_designer_import_single_html($html, $file_name, $user, $opts = array())
{
    $res = pg_designer_import_result();
    // The ceiling a page in an archive has (PG_DI_MAX_HTML): libxml's memory
    // for the DOM is several times the page and escapes memory_limit.
    if (strlen((string)$html) > PG_DI_MAX_HTML) {
        $res['errors'][] = lang(array('string' => '{var:1} is larger than {var:2} MB.', 'vars' => array(pg_basename((string)$file_name), PG_DI_MAX_HTML / 1048576)));
        return $res;
    }
    $ctx = new stdClass();
    $ctx->user_id  = (int)$user['id'];
    $ctx->files    = array();
    $ctx->folders  = array();
    $ctx->warnings = array();
    $ctx->root_id  = 0;
    $ctx->project  = pg_file_name_stem($file_name);
    $ctx->keep_framework = !empty($opts['keep_framework']);
    $taken = isset($opts['skip_names']) && is_array($opts['skip_names']) ? $opts['skip_names'] : array();
    $seen  = array();
    $page  = pg_designer_import_html($html, $file_name, $ctx);
    $page['page_name'] = pg_di_page_name($file_name, $taken, $seen);
    $res['css'] = $page['css']; $res['js'] = $page['js']; $res['fonts'] = $page['fonts'];
    $res['warnings'] = array_merge($page['warnings'], $ctx->warnings);
    unset($page['css'], $page['js'], $page['fonts'], $page['warnings']);
    $res['pages'][] = $page;
    return $res;
}

/**
 * A pasted HTML FRAGMENT as designer nodes.
 *
 * The same DOM walker the file import uses, with three deliberate
 * differences, because a paste is not an import:
 *
 *   - Nothing is written to disk. An import brings a project and its assets;
 *     a paste is markup off somebody's clipboard, and it must not leave
 *     files behind in the file manager.
 *   - <style> and <script> are counted and dropped, never folded into the
 *     design's shared assets. Ctrl+V changing every page of a design is not
 *     something anyone asks for, and the undo stack does not cover assets.
 *   - Unresolvable references are left exactly as written. The archive that
 *     would say what "images/hero.png" or "about.html" means is not here, so
 *     guessing produces a link that looks right and goes nowhere.
 *
 * Returns array('children' => [...], 'warnings' => [...]).
 */
function pg_designer_import_fragment($html, $user, $opts = array())
{
    $out = array('children' => array(), 'warnings' => array());
    $html = (string)$html;
    if (trim($html) === '') return $out;

    $ctx = new stdClass();
    $ctx->user_id   = (int)$user['id'];
    $ctx->files     = array();
    $ctx->folders   = array();
    $ctx->warnings  = array();
    $ctx->root_id   = 0;
    $ctx->project   = '';
    $ctx->base_dir  = '';
    $ctx->page_slug = 'paste';
    $ctx->fragment  = true;              // read by pg_di_rewrite_ref

    // Count what is being dropped before it is dropped, so the operator is
    // told rather than left wondering why the paste looks unstyled.
    $n_style  = preg_match_all('/<style\b/i', $html);
    $n_script = preg_match_all('/<script\b/i', $html);

    $html = preg_replace('/<!--\s*BEGIN\s+DYNAMIC\s+CODE.*?END\s+DYNAMIC\s+CODE\s*-->/is', '', $html);

    // Same reason as the page importer: libxml does not know SVG's
    // self-closing elements and turns "<path/><path/>" into nested paths.
    $ctx->svg_raw = array();
    $html = pg_di_lift_svgs($html, $ctx);

    $doc = new DOMDocument('1.0', 'UTF-8');
    libxml_use_internal_errors(true);
    $loaded = $doc->loadHTML('<?xml encoding="UTF-8">' . '<body>' . $html . '</body>', LIBXML_NONET);
    libxml_clear_errors();
    if (!$loaded) {
        $out['warnings'][] = lang('The pasted content could not be read as HTML.');
        return $out;
    }
    foreach ($doc->childNodes as $cn) {
        if ($cn->nodeType === XML_PI_NODE) { $doc->removeChild($cn); break; }
    }
    pg_di_settle_voids($doc);
    pg_di_settle_img_sources($doc);

    $xp   = new DOMXPath($doc);
    $body = $xp->query('//body')->item(0);
    if ($body) {
        foreach ($body->childNodes as $cn) {
            $n = pg_di_node($cn, $ctx);
            if ($n !== null) $out['children'][] = $n;
        }
    }
    $out['warnings'] = array_merge($out['warnings'], $ctx->warnings);
    if ($n_style) {
        $out['warnings'][] = lang(array(
            'string' => '{var:1} <style> block{suffix:1} left out. Paste brings markup only; use Import HTML / ZIP for a page with its stylesheets.',
            'vars'   => $n_style,
            'suffix' => ($n_style == 1 ? '' : 's'),
        ));
    }
    if ($n_script) {
        $out['warnings'][] = lang(array(
            'string' => '{var:1} <script> block{suffix:1} left out.',
            'vars'   => $n_script,
            'suffix' => ($n_script == 1 ? '' : 's'),
        ));
    }
    return $out;
}

/**
 * Turn an import result into a SAVED design: one style row carrying the
 * imported stylesheets / scripts / fonts, one page row per imported page,
 * every page in the project's Import/<name> folder. This is the file
 * manager's path — no editor is open to hand unsaved tabs to — and it ends
 * with the browser sent to the editor on the new design.
 *
 * The Bootstrap / jQuery / User Styles sentinels are NOT written here: the
 * assets panel seeds any that are missing the first time the design opens,
 * and the renderer injects Bootstrap on its own when no sentinel is stored.
 *
 * Returns array('style_id' => int, 'page_ids' => [...], 'warnings' => [...], 'errors' => [...]).
 */
function pg_designer_create_design_from_import($res, $design_name, $user)
{
    $out = array('style_id' => 0, 'page_ids' => array(), 'warnings' => isset($res['warnings']) ? $res['warnings'] : array(), 'errors' => array());
    if (empty($res['pages'])) {
        $out['errors'][] = lang('The archive contains no HTML page.');
        return $out;
    }
    $design_name = trim((string)$design_name);
    if ($design_name === '') $design_name = (string)$res['pages'][0]['page_name'];
    $design_name = get_unique_name(array('name' => $design_name, 'type' => 'style'));

    $style_id = (int)save_system_style(array(
        'style_id'                          => 0,
        'name'                              => $design_name,
        'theme_id'                          => 0,
        'additional_body_classes'           => '',
        'collection'                        => 'a',
        'social_networking_position'        => (SOCIAL_NETWORKING == TRUE) ? 'bottom_left' : '',
        'style_head'                        => '',
        'style_empty_cell_width_percentage' => '',
        'user_id'                           => (int)$user['id'],
        'style_custom_css'                  => json_encode(array_values($res['css']),   JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'style_custom_js'                   => json_encode(array_values($res['js']),    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'style_custom_fonts'                => json_encode(array_values($res['fonts']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ));
    if ($style_id <= 0) {
        $out['errors'][] = lang('The style could not be created.');
        return $out;
    }
    $out['style_id'] = $style_id;

    $folder_id = isset($res['folder_id']) ? (int)$res['folder_id'] : 0;
    $seq = 0;
    $saved_ids = array();
    foreach ($res['pages'] as $p) {
        $tree = isset($p['tree']) && is_array($p['tree']) ? $p['tree'] : array('type' => 'root', 'props' => array(), 'children' => array());
        pg_di_assign_ids($tree, $seq);
        $r = pg_designer_save_page($style_id, array(
            'page_id'               => 0,
            'page_name'             => (string)$p['page_name'],
            'tree_json'             => pg_designer_tree_encode($tree),
            'page_folder'           => $folder_id,
            'page_title'            => isset($p['page_title']) ? (string)$p['page_title'] : '',
            'page_meta_description' => isset($p['page_meta_description']) ? (string)$p['page_meta_description'] : '',
            'page_search'           => 1,
            'page_sitemap'          => 1,
            'page_home'             => 0,
            'pg_comments_allow_new' => 1,
            'revision_source'       => 'import',
        ), $user);
        if (!empty($r['ok'])) {
            $out['page_ids'][] = (int)$r['page_id'];
            $saved_ids[(string)$p['page_name']] = (int)$r['page_id'];
        } else {
            foreach ((isset($r['errors']) ? $r['errors'] : array()) as $e) {
                $out['warnings'][] = $p['page_name'] . ': ' . $e;
            }
        }
        foreach ((isset($r['warnings']) ? $r['warnings'] : array()) as $w) $out['warnings'][] = $w;
    }
    if (empty($out['page_ids'])) {
        db("DELETE FROM style WHERE style_id = '$style_id'");
        $out['style_id'] = 0;
        $out['errors'][] = lang('None of the pages could be saved.');
        return $out;
    }
    pg_audit_brought('page', $out['page_ids']);
    // The files only some pages used are limited to those pages, by the ids
    // they were just saved under.
    if (pg_multi_page_design_ready()) {
        $css = json_encode(array_values(pg_di_asset_pages_by_id($res['css'], $saved_ids)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $js  = json_encode(array_values(pg_di_asset_pages_by_id($res['js'], $saved_ids)),  JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        db("UPDATE style
            SET style_custom_css = '" . escape($css) . "', style_custom_js = '" . escape($js) . "'
            WHERE style_id = '" . $style_id . "'");
    }
    return $out;
}

// The editor keys DOM ↔ node by _id and backfills missing ones on load;
// giving the saved tree ids up front keeps the first load and the first
// save identical.
function pg_di_assign_ids(&$node, &$seq)
{
    if (!is_array($node)) return;
    if (empty($node['_id'])) $node['_id'] = 'sd_' . (++$seq);
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$c) pg_di_assign_ids($c, $seq);
        unset($c);
    }
}

function pg_designer_import_result()
{
    return array(
        'pages'     => array(),   // [{page_name, page_title, page_meta_description, tree, source}]
        'css'       => array(),   // assets-panel entries
        'js'        => array(),
        'fonts'     => array(),   // [{family, weights[], enabled, movedToCss}]
        'warnings'  => array(),
        'errors'    => array(),
        'folder_id' => 0,         // Import/<project> folder the pages belong in
        'folder_label' => '',
    );
}

// Why an archive entry was left out, after $ctx->read gave null: larger than
// that entry may be read ($ctx->read_limit), or missing or damaged.
function pg_di_unread_warning($path, $ctx)
{
    if (isset($ctx->read_error) && $ctx->read_error === 'large') {
        return lang(array('string' => '{var:1} is larger than {var:2} MB.', 'vars' => array($path, $ctx->read_limit / 1048576)));
    }
    return lang(array('string' => '{var:1} could not be read from the archive.', 'vars' => $path));
}

// ── HTML → page ─────────────────────────────────────────────────────────────

/**
 * One HTML document → page descriptor + the assets its head referenced.
 *
 * @param string   $html
 * @param string   $html_path  Path inside the archive (for relative refs)
 * @param stdClass $ctx        files map, folder ids, warnings sink
 */
function pg_designer_import_html($html, $html_path, $ctx)
{
    $out = array(
        'page_name' => '', 'page_title' => '', 'page_meta_description' => '',
        'tree' => null, 'source' => $html_path,
        'css' => array(), 'js' => array(), 'fonts' => array(), 'warnings' => array(),
    );
    $base_dir = str_replace('\\', '/', dirname($html_path));
    if ($base_dir === '.' || $base_dir === '/') $base_dir = '';
    $ctx->base_dir = $base_dir;
    $ctx->page_slug = pg_di_slug(pg_file_name_stem($html_path));

    // Strip Pinegrap's own dynamic-code markers left by a previous export.
    $html = preg_replace('/<!--\s*BEGIN\s+DYNAMIC\s+CODE.*?END\s+DYNAMIC\s+CODE\s*-->/is', '', $html);

    // A classic style's own tags, taken out before libxml sees them.
    $html = pg_di_classic_placeholders($html, $ctx);

    // Inline SVG is lifted out BEFORE parsing. libxml's HTML parser does not
    // know SVG's self-closing elements, so "<path/><path/>" comes back as
    // nested paths and the drawing is gone. Each <svg> is kept verbatim and
    // stands in the document as a placeholder element.
    $ctx->svg_raw = array();
    $html = pg_di_lift_svgs($html, $ctx);

    $doc = new DOMDocument('1.0', 'UTF-8');
    libxml_use_internal_errors(true);
    // The XML prolog tells libxml the bytes are UTF-8; without it a document
    // with no <meta charset> is read as ISO-8859-1 and every ş/ğ/ı breaks.
    $loaded = $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET);
    libxml_clear_errors();
    if (!$loaded) {
        $out['warnings'][] = lang(array('string' => '{var:1} could not be parsed as HTML.', 'vars' => $html_path));
        $out['tree'] = pg_di_root(array());
        return $out;
    }
    // Drop the prolog node libxml inserted for the encoding hint.
    foreach ($doc->childNodes as $cn) {
        if ($cn->nodeType === XML_PI_NODE) { $doc->removeChild($cn); break; }
    }
    // A lazily loaded image keeps its picture outside src.
    pg_di_settle_voids($doc);
    pg_di_settle_img_sources($doc);

    $xp = new DOMXPath($doc);

    // ── <head> ────────────────────────────────────────────────────────
    $t = $xp->query('//head/title')->item(0);
    if ($t) $out['page_title'] = trim($t->textContent);
    $m = $xp->query('//head/meta[translate(@name,"DESCRIPTION","description")="description"]')->item(0);
    if ($m) $out['page_meta_description'] = trim((string)$m->getAttribute('content'));

    foreach ($xp->query('//link[@href]') as $ln) {
        $rel  = strtolower((string)$ln->getAttribute('rel'));
        $href = trim((string)$ln->getAttribute('href'));
        if ($href === '') continue;
        if (strpos($rel, 'stylesheet') === false) {
            // Google Fonts links sometimes carry rel="preload" too; only the
            // stylesheet form matters.
            continue;
        }
        if (pg_di_is_google_fonts($href)) {
            foreach (pg_di_parse_google_fonts($href) as $f) $out['fonts'][] = $f;
            continue;
        }
        if (empty($ctx->keep_framework) && pg_di_is_framework_url($href)) {   // our sentinels cover it
            pg_di_note_bootstrap_major(pg_di_bootstrap_major($href, ''), $href, $ctx);
            continue;
        }
        $kept = pg_di_kept_address($href, $ctx);
        if ($kept !== null) {
            $out['css'][] = pg_di_asset_entry('external-css', basename(parse_url($kept, PHP_URL_PATH) ?: 'external.css'), $kept, false);
            continue;
        }
        $url = pg_di_resolve_ref($href, $ctx);
        if ($url !== null) {
            $out['css'][] = pg_di_asset_entry('external-css', basename($url), $url, true);
        } else {
            $out['warnings'][] = lang(array('string' => '{var:1}: stylesheet "{var:2}" is not in the archive and was left out.', 'vars' => array($html_path, $href)));
        }
    }
    $inline_css = '';
    foreach ($xp->query('//style') as $st) {
        $inline_css .= trim($st->textContent) . "\n";
    }
    if (trim($inline_css) !== '') {
        $out['css'][] = pg_di_asset_entry('css', $ctx->page_slug . '-inline.css', pg_di_rewrite_css_urls($inline_css, $base_dir, $ctx), false);
    }

    // ES modules keep their type: a module script loaded as a classic one
    // stops at its first import / export. Inline modules are collected apart
    // from classic code — the two cannot share one <script> block.
    $inline_js  = '';
    $inline_mod = '';
    foreach ($xp->query('//script') as $sc) {
        $src  = trim((string)$sc->getAttribute('src'));
        $type = strtolower(trim((string)$sc->getAttribute('type')));
        $is_module = ($type === 'module');
        if ($src !== '') {
            // A script of another type is not one the page runs: a consent
            // manager holds back a tracker as type="text/plain" until the
            // visitor agrees. Loaded as a design script it would run on
            // every visit, agreed or not.
            if (!pg_di_script_type_runs($type)) {
                $out['warnings'][] = lang(array('string' => '{var:1}: script "{var:2}" was left out: its type "{var:3}" does not run on the page (a script waiting for cookie consent, for example).', 'vars' => array($html_path, $src, $type)));
                continue;
            }
            if (empty($ctx->keep_framework) && pg_di_is_framework_url($src)) {
                pg_di_note_bootstrap_major(pg_di_bootstrap_major($src, ''), $src, $ctx);
                continue;
            }
            $entry = null;
            $kept = pg_di_kept_address($src, $ctx);
            if ($kept !== null) {
                $entry = pg_di_asset_entry('external-js', basename(parse_url($kept, PHP_URL_PATH) ?: 'external.js'), $kept, false);
            } else {
                $url = pg_di_resolve_ref($src, $ctx);
                if ($url !== null) $entry = pg_di_asset_entry('external-js', basename($url), $url, true);
                else $out['warnings'][] = lang(array('string' => '{var:1}: script "{var:2}" is not in the archive and was left out.', 'vars' => array($html_path, $src)));
            }
            if ($entry !== null) {
                if ($is_module) $entry['module'] = true;
                $out['js'][] = $entry;
            }
            continue;
        }
        // Inline script — only real JavaScript. JSON-LD, templates and the
        // like stay out; they would only run as errors.
        if (!pg_di_script_type_runs($type)) continue;
        $code = trim($sc->textContent);
        if ($code === '') continue;
        if ($is_module) $inline_mod .= $code . "\n";
        else            $inline_js  .= $code . "\n";
    }
    if (trim($inline_js) !== '') {
        $out['js'][] = pg_di_asset_entry('js', $ctx->page_slug . '-inline.js', $inline_js, false);
    }
    if (trim($inline_mod) !== '') {
        $entry = pg_di_asset_entry('js', $ctx->page_slug . '-inline-module.js', $inline_mod, false);
        $entry['module'] = true;
        $out['js'][] = $entry;
    }

    // ── <body> → tree ─────────────────────────────────────────────────
    $body = $xp->query('//body')->item(0);
    $root_props = array();
    $children = array();
    if ($body) {
        if ($body->hasAttribute('class')) $root_props['cssClass'] = trim((string)$body->getAttribute('class'));
        if ($body->hasAttribute('id'))    $root_props['id'] = trim((string)$body->getAttribute('id'));
        if ($body->hasAttribute('style')) $root_props['inlineStyle'] = trim((string)$body->getAttribute('style'));
        $extra = array();
        foreach ($body->attributes as $a) {
            if (in_array($a->name, array('class', 'id', 'style'), true)) continue;
            $extra[] = array('name' => $a->name, 'value' => (string)$a->value);
        }
        if ($extra) $root_props['_attrs'] = $extra;
        foreach ($body->childNodes as $cn) {
            $n = pg_di_node($cn, $ctx);
            if ($n !== null) $children[] = $n;
        }
    }
    // A classic style's title is the one a page without a title of its own
    // shows (get_page_content.php): the root keeps it, the emitter prints it.
    if (!empty($ctx->classic) && $out['page_title'] !== '') $root_props['title'] = $out['page_title'];
    $out['tree'] = pg_di_restore_region_tags(pg_di_root($children, $root_props), $ctx);
    return $out;
}

// Whether a <script> of this type attribute (lower-cased, trimmed) is one a
// browser runs: none, a JavaScript MIME type or "module". Pure.
function pg_di_script_type_runs($type)
{
    $type = trim(strtolower((string)$type));
    if (($semi = strpos($type, ';')) !== false) $type = trim(substr($type, 0, $semi));
    return in_array($type, array('', 'module', 'text/javascript', 'application/javascript', 'application/x-javascript',
        'text/ecmascript', 'application/ecmascript'), true);
}

/**
 * The tags of a classic style (style_code) before the document is parsed.
 * <meta_tags> and <stylesheet> go: the page frame prints both. The region
 * placeholders (<pregion>, <system>, <cregion>, <dregion>, <menu>, ...,
 * <!--pg-comments-block-->) become region nodes, the inverse of
 * _render_region_tag(), lifted out as pg_di_lift_region_tags() does for a
 * designer region: libxml would move an unknown tag out of <head> and read
 * <menu> as a list. $ctx->region_lookup, when set, decides what a <cregion>
 * becomes (as the $lookup of pg_di_designer_region_tree()); without it every
 * one is a common region node. Sets $ctx->classic when the document had any.
 */
function pg_di_classic_placeholders($html, $ctx)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_region_import.php');
    if (!isset($ctx->lifted))   $ctx->lifted = array();
    if (!isset($ctx->consumed)) $ctx->consumed = array();
    $html = preg_replace('~<(meta_tags|stylesheet)\s*>\s*</\1\s*>~i', '', (string)$html, -1, $dropped);
    // The designer's own code view writes the clearing div after a menu
    // without the space; both forms go with the menu.
    $html = preg_replace('~(</menu\s*>)\s*<div style="clear:\s*both;?"></div>~i', '$1<div style="clear: both"></div>', $html);
    // The emitter writes a name escaped (h()); the lookup and the node take
    // it as typed.
    $decode = function ($name) {
        return html_entity_decode((string)$name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    };
    $lookup = null;
    if (isset($ctx->region_lookup) && is_callable($ctx->region_lookup)) {
        $inner = $ctx->region_lookup;
        $lookup = function ($name) use ($inner, $decode) {
            return call_user_func($inner, $decode($name));
        };
    }
    // A tag inside a comment, a script, a style, a text area or the title
    // is text there: it stays as written (libxml would end a script at the
    // placeholder's closing tag).
    $before = count($ctx->lifted);
    $parts = preg_split('~(<!--(?!pg-comments-block-->).*?-->|<(?:script|style|textarea|title)\b[^>]*>.*?</(?:script|style|textarea|title)\s*>)~is',
        $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ($parts as $i => $part) {
        if ($i % 2 === 0) $parts[$i] = pg_di_lift_region_tags($part, $lookup, $ctx);
    }
    $html = implode('', $parts);
    foreach ($ctx->lifted as $key => $node) {
        if (strpos($key, 'region:') === 0 && isset($node['props']['regionName'])) {
            $ctx->lifted[$key]['props']['regionName'] = $decode($node['props']['regionName']);
        }
    }
    if ($dropped || count($ctx->lifted) > $before) $ctx->classic = true;
    return $html;
}

/**
 * A lifted placeholder that came back as text (inside a block kept as
 * markup, such as an iframe) written back as the tag it was, in every string
 * of a node tree.
 */
function pg_di_restore_region_tags($value, $ctx)
{
    if (is_array($value)) {
        foreach ($value as $k => $v) $value[$k] = pg_di_restore_region_tags($v, $ctx);
        return $value;
    }
    if (!is_string($value) || empty($ctx->lifted) || strpos($value, '<pg-region') === false) return $value;
    return preg_replace_callback('~<pg-region data-i="(\d+)"></pg-region>~', function ($m) use ($ctx) {
        $key = 'region:' . $m[1];
        if (!isset($ctx->lifted[$key])) return '';
        $node = $ctx->lifted[$key];
        if ($node['type'] === 'shared_ref') {
            return _render_region_tag(array('regionType' => 'designer', 'regionName' => $node['props']['sharedName']));
        }
        return _render_region_tag($node['props']);
    }, $value);
}

// ── DOM → tree ──────────────────────────────────────────────────────────────

function pg_di_root($children, $props = array())
{
    return array('type' => 'root', 'props' => $props, 'children' => array_values($children));
}

function pg_di_mk($type, $props, $children = array())
{
    return array('type' => $type, 'props' => $props, 'children' => array_values($children));
}

// Tags whose content is kept verbatim as custom_html: too structured or too
// opaque to be worth exploding into semantic nodes.
function pg_di_opaque_tags()
{
    static $t = array('math' => 1, 'video' => 1, 'audio' => 1, 'iframe' => 1, 'canvas' => 1,
                      'object' => 1, 'embed' => 1, 'map' => 1, 'template' => 1);
    return $t;
}

// Every top-level <svg> of $html, taken out whole into $ctx->svg_raw and
// replaced by a <pg-svg data-i="n"> placeholder. Nested <svg> elements are
// counted, so a drawing that holds another one leaves in one piece instead
// of being cut at the inner closing tag.
function pg_di_lift_svgs($html, $ctx)
{
    $html = (string)$html;
    $out  = '';
    $pos  = 0;
    while (($i = stripos($html, '<svg', $pos)) !== false) {
        $next = substr($html, $i + 4, 1);
        if ($next !== '' && !ctype_space($next) && $next !== '>' && $next !== '/') {
            $out .= substr($html, $pos, $i + 4 - $pos);
            $pos  = $i + 4;
            continue;
        }
        $depth = 0;
        $at    = $i;
        $end   = false;
        while (preg_match('~<(/?)svg\b[^>]*>~i', $html, $m, PREG_OFFSET_CAPTURE, $at)) {
            $tag = $m[0][0];
            if ($m[1][0] === '') {
                if (substr($tag, -2) !== '/>') $depth++;
            } else {
                $depth--;
            }
            $at = $m[0][1] + strlen($tag);
            if ($depth <= 0) { $end = $at; break; }
        }
        // An <svg> that is never closed is left to the HTML parser.
        if ($end === false) break;
        $ctx->svg_raw[] = substr($html, $i, $end - $i);
        $out .= substr($html, $pos, $i - $pos) . '<pg-svg data-i="' . (count($ctx->svg_raw) - 1) . '"></pg-svg>';
        $pos  = $end;
    }
    return $out . substr($html, $pos);
}

/**
 * Inline <svg> → a node of its own, the drawing kept in the page.
 *
 * Bootstrap Icons markup (class="bi bi-alarm") becomes the icon node the
 * palette makes. Any other drawing becomes an svg content node holding its
 * markup: it is drawn where it was, currentColor still follows the text
 * around it, and a logo repeated on every page stays one drawing per page
 * instead of a file per page. Its class moves to the node, so the classes
 * panel edits it; the markup is cleaned when the page is drawn
 * (pg_designer_svg_markup()).
 */
function pg_di_svg_node($raw, $ctx)
{
    $open = '';
    if (preg_match('/^<svg\b([^>]*)>/i', $raw, $m)) $open = $m[1];
    $attr = function ($name) use ($open) {
        return preg_match('/\b' . preg_quote($name, '/') . '\s*=\s*(["\'])(.*?)\1/is', $open, $m) ? html_entity_decode($m[2], ENT_QUOTES, 'UTF-8') : '';
    };
    $cls = trim($attr('class'));
    if (preg_match('/(?:^|\s)(bi-[a-z0-9-]+)(?:\s|$)/', $cls, $m)) {
        $rest  = trim(preg_replace('/\s+/', ' ', preg_replace('/(?:^|\s)bi(?:-[a-z0-9-]+)?(?=\s|$)/', ' ', $cls)));
        $props = array('contentType' => 'icon', 'iconName' => $m[1], 'cssClass' => $rest);
        $size  = trim($attr('width'));
        if (ctype_digit($size)) $props['fontSize'] = $size;
        return pg_di_mk('content', $props);
    }

    $markup = pg_designer_svg_markup($raw);
    if ($markup === '') return null;
    if ($cls !== '') {
        $markup = preg_replace('/^(<svg\b[^>]*?)\s+class\s*=\s*("[^"]*"|\'[^\']*\')/is', '$1', $markup, 1);
    }
    return pg_di_mk('content', array('contentType' => 'svg', 'html' => $markup, 'cssClass' => preg_replace('/\s+/', ' ', $cls)));
}

// Inline formatting that lives INSIDE a heading / paragraph / link text.
function pg_di_inline_tags()
{
    static $t = array('b' => 1, 'strong' => 1, 'i' => 1, 'em' => 1, 'u' => 1, 's' => 1, 'small' => 1,
                      'span' => 1, 'bdi' => 1, 'sup' => 1, 'sub' => 1, 'code' => 1, 'mark' => 1, 'abbr' => 1,
                      'br' => 1, 'wbr' => 1, 'a' => 1, 'time' => 1, 'kbd' => 1, 'q' => 1, 'cite' => 1,
                      'pg-svg' => 1);
    return $t;
}

/**
 * Whether the space at the start and the end of an element's text is kept:
 * in an inline element of a classic page, where "<strong>Price: </strong>19"
 * draws it between the two. Elsewhere it is not seen, and an import leaves
 * it out.
 */
function pg_di_keeps_edge_spaces($el, $ctx)
{
    if (empty($ctx->bare_img) || !$el || $el->nodeType !== XML_ELEMENT_NODE) return false;
    $tag = strtolower($el->nodeName);
    return $tag === 'label' || isset(pg_di_inline_tags()[$tag]);
}

function pg_di_node($node, $ctx)
{
    if ($node->nodeType === XML_TEXT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE) {
        // A no-break space is content (an icon's <i>&nbsp;</i>), not white space.
        $txt = preg_replace('/[ \t\r\n\f]+/', ' ', (string)$node->nodeValue);
        // A classic page's text stands without an element of its own around
        // it (_pg_node_is_bare()): its theme may style every <span>.
        $bare = !empty($ctx->bare_img) ? array('_bare' => 1) : array();
        if (trim($txt) === '') {
            // The line break the page writes between two elements is the
            // space between them, but after a no-break space it writes none
            // (_pg_inline_joins()): a classic page's own space is kept there.
            $prev = $node->previousSibling;
            return ($txt === ' ' && !empty($ctx->bare_img) && $node->nextSibling && $prev && $prev->nodeType === XML_ELEMENT_NODE
                    && isset(pg_di_inline_tags()[strtolower($prev->nodeName)]) && substr((string)$prev->textContent, -2) === "\u{00A0}")
                ? pg_di_mk('content', array('contentType' => 'span', 'text' => ' ', 'cssClass' => '') + $bare) : null;
        }
        // Beside an element (an icon before "Devam"), the space between the
        // two is part of the text: trimmed away, the icon ran into the word.
        $text = trim($txt);
        $prev = $node->previousSibling;
        $next = $node->nextSibling;
        $edge = pg_di_keeps_edge_spaces($node->parentNode, $ctx);
        if ($txt[0] === ' ' && ($prev ? $prev->nodeType === XML_ELEMENT_NODE : $edge)) $text = ' ' . $text;
        if (substr($txt, -1) === ' ' && ($next ? $next->nodeType === XML_ELEMENT_NODE : $edge)) $text .= ' ';
        // A content node's text is markup, and the parser has decoded the
        // entities: what was written as "&lt;b&gt;" stays text.
        $text = str_replace(array('<', '>'), array('&lt;', '&gt;'), preg_replace('/&(?=#?[A-Za-z0-9]+;)/', '&amp;', $text));
        return pg_di_mk('content', array('contentType' => 'span', 'text' => $text, 'cssClass' => '') + $bare);
    }
    if ($node->nodeType !== XML_ELEMENT_NODE) return null;

    $tag = strtolower($node->nodeName);
    $opaque = pg_di_opaque_tags();

    // Never part of the layout.
    if (in_array($tag, array('script', 'style', 'link', 'meta', 'title', 'noscript', 'base'), true)) return null;

    // A designer region's PHP block, raw block or region tag, lifted out
    // before parsing (pg_di_designer_region_tree()).
    if (($tag === 'pg-php' || $tag === 'pg-raw' || $tag === 'pg-region') && !empty($ctx->lifted)) {
        $key = substr($tag, 3) . ':' . (int)$node->getAttribute('data-i');
        if (!isset($ctx->lifted[$key])) return null;
        $ctx->consumed[$key] = isset($ctx->consumed[$key]) ? $ctx->consumed[$key] + 1 : 1;
        return $ctx->lifted[$key];
    }
    // Inline SVG placeholder (see pg_designer_import_html).
    if ($tag === 'pg-svg') {
        $i = (int)$node->getAttribute('data-i');
        return isset($ctx->svg_raw[$i]) ? pg_di_svg_node($ctx->svg_raw[$i], $ctx) : null;
    }
    // <picture> is its <img>; the <source> variants have no home in a
    // single-src image node. An <img> left with a placeholder has already
    // taken its picture from them (pg_di_settle_img_sources()). A classic
    // page's <picture> with a file for one screen size is kept as it is.
    if ($tag === 'picture' && !(!empty($ctx->bare_img) && pg_di_picture_by_media($node))) {
        foreach ($node->getElementsByTagName('img') as $im) return pg_di_node($im, $ctx);
        return null;
    }

    // Opaque blocks keep their markup, with local references rewritten.
    if (isset($opaque[$tag])) {
        $html = pg_di_outer_html($node);
        return pg_di_mk('content', array('contentType' => 'custom_html', 'html' => pg_di_rewrite_html_refs($html, $ctx), 'cssClass' => ''));
    }

    $cls   = trim((string)$node->getAttribute('class'));
    $id    = trim((string)$node->getAttribute('id'));
    $attrs = pg_di_attrs($node, $ctx, array('class', 'id'));

    if (!empty($ctx->lifted)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/designer_region_import.php');
    }

    // An element holding a lifted block is built from nodes: as rich text
    // the placeholder would stay a bare tag inside the text.
    $holds = !empty($ctx->lifted) && pg_di_holds_lifted($node);

    // Headings and paragraphs keep rich inline markup — their `text` is
    // rendered as innerHTML by the designer.
    if (!$holds && preg_match('/^h[1-6]$/', $tag)) {
        return pg_di_mk('content', array_merge(array(
            'contentType' => 'heading', 'tag' => $tag,
            'text' => pg_di_inner_html($node, $ctx), 'align' => '', 'cssClass' => $cls,
        ), $id !== '' ? array('id' => $id) : array(), $attrs ? array('_attrs' => $attrs) : array()));
    }
    if ($tag === 'p' && !$holds) {
        // A paragraph of links and nothing else (a row of buttons) is built
        // from elements: as one text its links could not be selected, edited
        // or moved apart.
        if (pg_di_only_links($node)) {
            $props = array('tag' => 'p', 'cssClass' => $cls);
            if ($id !== '') $props['id'] = $id;
            if ($attrs) $props['_attrs'] = $attrs;
            $children = array();
            foreach ($node->childNodes as $cn) {
                $n = pg_di_node($cn, $ctx);
                if ($n !== null) $children[] = $n;
            }
            return pg_di_mk('semantic', $props, $children);
        }
        return pg_di_mk('content', array_merge(array(
            'contentType' => 'paragraph', 'text' => pg_di_inner_html($node, $ctx),
            'lead' => false, 'align' => '', 'cssClass' => $cls,
        ), $id !== '' ? array('id' => $id) : array(), $attrs ? array('_attrs' => $attrs) : array()));
    }
    if ($tag === 'img') {
        // src is the picture: on a lazily loaded image it was moved there
        // from where the page kept it (pg_di_settle_img_sources()).
        $src = pg_di_rewrite_ref((string)$node->getAttribute('src'), $ctx);
        // srcset/sizes are dropped: the image node has one source, and a
        // srcset left in the raw attributes would beat whatever the picker
        // sets later (the browser prefers it over src).
        $attrs = pg_di_attrs($node, $ctx, array('class', 'id', 'src', 'alt', 'width', 'height', 'srcset', 'sizes'));
        // An <img> without an alt attribute gets no alt prop, so the editor's
        // audit asks for one; alt="" (a decorative image) is kept as written.
        $alt = $node->hasAttribute('alt') ? array('alt' => (string)$node->getAttribute('alt')) : array();
        return pg_di_mk('content', array_merge(array(
            'contentType' => 'image', 'src' => $src,
        ), $alt, array(
            'width' => (string)$node->getAttribute('width'), 'height' => (string)$node->getAttribute('height'),
            'fluid' => false, 'rounded-4' => false, 'objectPosition' => '', 'aspectRatio' => '', 'cssClass' => $cls,
        ), $id !== '' ? array('id' => $id) : array(), $attrs ? array('_attrs' => $attrs) : array(),
        // A classic page's image stands without a <picture> around it: its
        // theme may read or style the direct child ("> img").
        !empty($ctx->bare_img) ? array('_bare' => 1) : array()));
    }
    // Bootstrap Icons markup (<i class="bi bi-alarm">, the same on a <span>)
    // becomes the icon node the palette makes, whatever framework the design
    // is on: clicking it opens the icon picker instead of a bare element.
    if ($tag === 'i' || $tag === 'span') {
        $icon = pg_di_icon_props($node, $cls);
        if ($icon !== null) {
            if ($id !== '') $icon['id'] = $id;
            if ($attrs) $icon['_attrs'] = $attrs;
            return pg_di_mk('content', $icon);
        }
    }
    // A link holding an icon of its own (<a class="btn"><i class="bi …"></i>
    // Devam</a>) is built from nodes, so the icon is one the picker changes;
    // as link text it was markup a text edit dropped.
    if ($tag === 'a' && !$holds && pg_di_only_inline_children($node) && !pg_di_has_icon_child($node)) {
        $attrs = pg_di_attrs($node, $ctx, array('class', 'id', 'href', 'target', 'rel'));
        $text = pg_di_inner_html($node, $ctx);
        if ($text !== '' && pg_di_keeps_edge_spaces($node, $ctx)) {
            $txt = (string)$node->textContent;
            if (preg_match('/^[ \t\r\n\f]/', $txt)) $text = ' ' . $text;
            if (preg_match('/[ \t\r\n\f]$/', $txt)) $text .= ' ';
        }
        return pg_di_mk('content', array_merge(array(
            'contentType' => 'link', 'text' => $text,
            'href' => pg_di_rewrite_ref((string)$node->getAttribute('href'), $ctx),
            'target' => (string)$node->getAttribute('target'), 'rel' => (string)$node->getAttribute('rel'),
            'cssClass' => $cls,
        ), $id !== '' ? array('id' => $id) : array(), $attrs ? array('_attrs' => $attrs) : array()));
    }

    // Everything else is a semantic element. Text-only content goes on
    // `text`; mixed content becomes children, with text runs as spans so
    // their order against sibling elements survives (semantic `text` is
    // rendered BEFORE children).
    $props = array('tag' => $tag, 'cssClass' => $cls);
    if ($id !== '') $props['id'] = $id;
    if ($tag === 'a') {
        $props['href']   = pg_di_rewrite_ref((string)$node->getAttribute('href'), $ctx);
        $props['target'] = (string)$node->getAttribute('target');
        $props['rel']    = (string)$node->getAttribute('rel');
        $attrs = pg_di_attrs($node, $ctx, array('class', 'id', 'href', 'target', 'rel'));
    }
    if ($attrs) $props['_attrs'] = $attrs;

    $children = array();
    if (pg_di_only_text_children($node)) {
        $txt = preg_replace('/[ \t\r\n\f]+/', ' ', (string)$node->textContent);
        if (pg_di_keeps_edge_spaces($node, $ctx)) {
            if ($txt !== '') $props['text'] = $txt;
        } elseif (trim($txt) !== '') {
            $props['text'] = trim($txt);
        }
    } else {
        foreach ($node->childNodes as $cn) {
            $n = pg_di_node($cn, $ctx);
            if ($n !== null) $children[] = $n;
        }
        // Written without a space between its parts, a classic page's element
        // is printed so: a line break is a space beside an inline part, or
        // after an icon its theme puts in front (_pg_node_is_tight()).
        if ($children && !empty($ctx->bare_img) && !pg_di_has_white_space($node)) $props['_tight'] = count($children);
    }
    return pg_di_mk('semantic', $props, $children);
}

/**
 * Icon node props for an element that is a Bootstrap icon and nothing else:
 * a bi-* class, no text and no child elements. null otherwise. The other
 * classes stay on the node.
 */
function pg_di_icon_props($node, $cls)
{
    if (!preg_match('/(?:^|\s)(bi-[a-z0-9-]+)(?:\s|$)/', $cls, $m)) return null;
    if (trim((string)$node->textContent) !== '') return null;
    foreach ($node->childNodes as $cn) {
        if ($cn->nodeType === XML_ELEMENT_NODE) return null;
    }
    $rest = array();
    foreach (preg_split('/\s+/', $cls, -1, PREG_SPLIT_NO_EMPTY) as $c) {
        if ($c !== 'bi' && $c !== $m[1]) $rest[] = $c;
    }
    return array('contentType' => 'icon', 'iconName' => $m[1], 'cssClass' => implode(' ', $rest));
}

// Whether one of the element's children is a Bootstrap icon (pg_di_icon_props()).
function pg_di_has_icon_child($node)
{
    foreach ($node->childNodes as $cn) {
        if ($cn->nodeType !== XML_ELEMENT_NODE) continue;
        $t = strtolower($cn->nodeName);
        if (($t === 'i' || $t === 'span') && pg_di_icon_props($cn, trim((string)$cn->getAttribute('class'))) !== null) return true;
    }
    return false;
}

// Links and nothing else, the separators between them aside (" · ", " | ").
function pg_di_only_links($node)
{
    $links = 0;
    foreach ($node->childNodes as $cn) {
        if ($cn->nodeType === XML_TEXT_NODE || $cn->nodeType === XML_CDATA_SECTION_NODE) {
            if (!preg_match('/^[\s\x{00a0}·•|\/–—-]*$/u', (string)$cn->nodeValue)) return false;
            continue;
        }
        if ($cn->nodeType === XML_COMMENT_NODE) continue;
        if ($cn->nodeType !== XML_ELEMENT_NODE || strtolower($cn->nodeName) !== 'a') return false;
        $links++;
    }
    return $links > 0;
}

// Whether white space stands on its own between an element's children, or
// before the first or after the last one.
function pg_di_has_white_space($node)
{
    foreach ($node->childNodes as $cn) {
        if (($cn->nodeType === XML_TEXT_NODE || $cn->nodeType === XML_CDATA_SECTION_NODE) && trim((string)$cn->nodeValue) === '') return true;
    }
    return false;
}

function pg_di_only_text_children($node)
{
    foreach ($node->childNodes as $cn) {
        if ($cn->nodeType === XML_ELEMENT_NODE) return false;
    }
    return true;
}

function pg_di_only_inline_children($node)
{
    $inline = pg_di_inline_tags();
    foreach ($node->childNodes as $cn) {
        if ($cn->nodeType === XML_ELEMENT_NODE) {
            $t = strtolower($cn->nodeName);
            if (!isset($inline[$t]) || $t === 'a') return false;
            if (!pg_di_only_inline_children($cn)) return false;
        }
    }
    return true;
}

// Attributes other than the ones the node shape already owns, with any
// URL-bearing value rewritten to the imported file.
function pg_di_attrs($node, $ctx, $skip)
{
    $out = array();
    foreach ($node->attributes as $a) {
        $n = $a->name;
        if (in_array($n, $skip, true)) continue;
        $v = (string)$a->value;
        if (in_array($n, array('src', 'href', 'poster', 'data-src', 'data-bg', 'data-background'), true)) {
            $v = pg_di_rewrite_ref($v, $ctx);
        } elseif ($n === 'srcset' || $n === 'data-srcset') {
            $v = pg_di_rewrite_srcset($v, $ctx);
        } elseif ($n === 'style') {
            $v = pg_di_rewrite_css_urls($v, $ctx->base_dir, $ctx);
        }
        $out[] = array('name' => $n, 'value' => $v);
    }
    return $out;
}

function pg_di_inner_html($node, $ctx)
{
    $html = '';
    foreach ($node->childNodes as $cn) {
        // A script inside the text is not text: a page import has already
        // made it the page's script, a paste drops it. Kept here as well it
        // ran a second time, or ran after the paste said it was left out.
        if ($cn->nodeType === XML_ELEMENT_NODE) {
            if (strtolower($cn->nodeName) === 'script') continue;
            if ($cn->getElementsByTagName('script')->length > 0) {
                $cn = $cn->cloneNode(true);
                $scripts = array();
                foreach ($cn->getElementsByTagName('script') as $sc) $scripts[] = $sc;
                foreach ($scripts as $sc) $sc->parentNode->removeChild($sc);
            }
        }
        $html .= pg_di_dom_html($cn);
    }
    // An icon inside a heading or link text stays inline markup; the
    // placeholder gives way to the original <svg>.
    if (!empty($ctx->svg_raw) && strpos($html, '<pg-svg') !== false) {
        $html = preg_replace_callback('/<pg-svg data-i="(\d+)"><\/pg-svg>/', function ($m) use ($ctx) {
            return isset($ctx->svg_raw[(int)$m[1]]) ? $ctx->svg_raw[(int)$m[1]] : '';
        }, $html);
    }
    return pg_di_rewrite_html_refs(trim($html), $ctx);
}

function pg_di_outer_html($node)
{
    return pg_di_dom_html($node);
}

/**
 * pg_dom_html() with every address as the page wrote it. libxml
 * percent-encodes href, src and action as it writes them: an encoded {path}
 * is never filled, and the browser asks for "/%7Bpath%7Dvideo.mp4". The
 * addresses pass the serializer as plain marks. It also closes the void
 * elements it does not know, which HTML does not.
 */
function pg_di_dom_html($node)
{
    if ($node->nodeType !== XML_ELEMENT_NODE) return pg_dom_html($node);
    $copy = $node->cloneNode(true);
    $elements = array($copy);
    foreach ($copy->getElementsByTagName('*') as $el) $elements[] = $el;
    $held = array();
    foreach ($elements as $el) {
        foreach (array('href', 'src', 'action') as $name) {
            if (!$el->hasAttribute($name)) continue;
            $mark = 'pg-di-address-' . count($held) . '-';
            $held[$mark] = htmlspecialchars($el->getAttribute($name), ENT_COMPAT, 'UTF-8');
            $el->setAttribute($name, $mark);
        }
    }
    return preg_replace('~</(?:source|track|wbr)>~i', '', strtr(pg_dom_html($copy), $held));
}

/**
 * Stand every <source>, <track> and <wbr> of a parsed document beside what
 * follows it. They are void elements libxml does not know: written without a
 * closing tag, each one took the rest of its parent in as its content.
 */
function pg_di_settle_voids($doc)
{
    foreach (array('source', 'track', 'wbr') as $tag) {
        $found = array();
        foreach ($doc->getElementsByTagName($tag) as $el) $found[] = $el;
        // Innermost first: what an inner one held moves out with it.
        foreach (array_reverse($found) as $el) {
            while ($el->lastChild) $el->parentNode->insertBefore($el->lastChild, $el->nextSibling);
        }
    }
}

// ── Image sources ───────────────────────────────────────────────────────────

// Attributes a lazy-loading script keeps the picture in until the image
// scrolls into view, in the order they are read: data-src (lazysizes, lozad,
// most WordPress plugins), data-lazy-src (Jetpack, WP Rocket), data-original
// (the jQuery lazyload plugin).
function pg_di_lazy_src_attrs()
{
    return array('data-src', 'data-lazy-src', 'data-original');
}

// The srcset forms of the same, read after them.
function pg_di_lazy_srcset_attrs()
{
    return array('data-srcset', 'data-lazy-srcset');
}

/**
 * Give every <img> of a parsed document the picture the page shows as its
 * src, before the document is turned into nodes.
 *
 * An image node has one source, src; srcset and the <source> elements of a
 * <picture> are left behind (pg_di_node()). That is right while src is the
 * picture. On a page built for lazy loading it is not: src holds a
 * placeholder, usually a transparent 1×1 GIF as a data: URI, and the
 * picture waits in a data-src style attribute for the page's script, in
 * srcset, in a <source> of the <picture> or in the <noscript> copy after
 * the image. Imported as written, the image kept the placeholder.
 *
 *   - A lazy source wins over whatever src holds: it is what the page shows
 *     once its script has run. The lazy attributes are removed; left on the
 *     image, the project's script would put their value back over a picture
 *     chosen in the designer later.
 *   - srcset, the <picture> sources and the <noscript> copy are read only
 *     when src is empty or a placeholder (pg_di_is_blank_src()). A src that
 *     is the picture stays as it is.
 *
 * Working on the document rather than on the image node gives an image
 * inside heading or paragraph text, which stays markup, the same source.
 */
function pg_di_settle_img_sources($doc)
{
    // Copied out of the live list: a <noscript> copy is taken out of the
    // document on the way.
    $imgs = array();
    foreach ($doc->getElementsByTagName('img') as $img) $imgs[] = $img;
    $lazy_attrs = array_merge(pg_di_lazy_src_attrs(), pg_di_lazy_srcset_attrs());

    foreach ($imgs as $img) {
        // The image inside a <noscript> is a source of the one before it,
        // not an image of its own (pg_di_node() drops <noscript>).
        if (pg_di_closest($img, 'noscript') !== null) continue;

        $lazy = '';
        foreach (pg_di_lazy_src_attrs() as $a) {
            $v = trim((string)$img->getAttribute($a));
            if (pg_di_is_image_ref($v) && !pg_di_is_blank_src($v)) { $lazy = $v; break; }
        }
        if ($lazy === '') {
            foreach (pg_di_lazy_srcset_attrs() as $a) {
                $lazy = pg_di_srcset_best((string)$img->getAttribute($a));
                if ($lazy !== '') break;
            }
        }
        if ($lazy !== '') {
            $img->setAttribute('src', $lazy);
            foreach ($lazy_attrs as $a) {
                if ($img->hasAttribute($a)) $img->removeAttribute($a);
            }
            continue;
        }

        if (!pg_di_is_blank_src((string)$img->getAttribute('src'))) continue;
        $found = pg_di_srcset_best((string)$img->getAttribute('srcset'));
        if ($found === '') {
            $picture = pg_di_closest($img, 'picture');
            if ($picture !== null) $found = pg_di_picture_source($picture);
        }
        if ($found === '') {
            $noscript = pg_di_noscript_after($img);
            if ($noscript !== null) {
                $found = pg_di_noscript_source($noscript);
                // Used up: in heading or paragraph text it would stay
                // behind as a second copy of the image.
                if ($found !== '') $noscript->parentNode->removeChild($noscript);
            }
        }
        if ($found !== '') $img->setAttribute('src', $found);
    }
}

// A src that is no picture: empty, a bare "#", about:blank, or a data: URI
// too short to hold more than a blank pixel or an empty SVG. A transparent
// 1×1 GIF is 78 characters; a photo as a data: URI runs to thousands.
function pg_di_is_blank_src($src)
{
    $src = trim((string)$src);
    if ($src === '' || $src === '#' || strcasecmp($src, 'about:blank') === 0) return true;
    return strlen($src) <= 512 && stripos($src, 'data:') === 0;
}

// Whether an attribute value can be an image address: a data:image/ URI, an
// http(s) or protocol-relative URL, or a relative path. Not a flag a script
// keeps in the same attribute ("true", "1"), nor javascript:.
function pg_di_is_image_ref($v)
{
    $v = trim((string)$v);
    if ($v === '') return false;
    if (preg_match('#^([a-z][a-z0-9+.\-]*):#i', $v, $m)) {
        $scheme = strtolower($m[1]);
        if ($scheme === 'data') return stripos($v, 'data:image/') === 0;
        return $scheme === 'http' || $scheme === 'https';
    }
    return strpbrk($v, './') !== false;
}

// Whether a <picture> offers a file for some screen sizes only.
function pg_di_picture_by_media($picture)
{
    foreach ($picture->getElementsByTagName('source') as $s) {
        if (trim((string)$s->getAttribute('media')) !== '') return true;
    }
    return false;
}

// The nearest ancestor of $node with the tag $tag, or null.
function pg_di_closest($node, $tag)
{
    for ($p = $node->parentNode; $p !== null; $p = $p->parentNode) {
        if ($p->nodeType === XML_ELEMENT_NODE && strtolower($p->nodeName) === $tag) return $p;
    }
    return null;
}

/**
 * The picture the <source> elements of a <picture> offer: the largest
 * candidate of the first source without a media condition (the one a
 * browser takes when no media query narrows the choice), else of the first
 * source. libxml does not know that <source> is empty and nests what follows
 * it inside, so the sources are looked up anywhere under the <picture>.
 */
function pg_di_picture_source($picture)
{
    $first = '';
    foreach ($picture->getElementsByTagName('source') as $s) {
        $best = '';
        foreach (array_merge(array('srcset'), pg_di_lazy_srcset_attrs()) as $a) {
            $best = pg_di_srcset_best((string)$s->getAttribute($a));
            if ($best !== '') break;
        }
        if ($best === '') continue;
        if (trim((string)$s->getAttribute('media')) === '') return $best;
        if ($first === '') $first = $best;
    }
    return $first;
}

// The <noscript> right after an image, past white space and comments, where
// Next.js, Jetpack, WP Rocket and others keep the same image for a browser
// that does not run their script. null when there is none.
function pg_di_noscript_after($img)
{
    for ($n = $img->nextSibling; $n !== null; $n = $n->nextSibling) {
        if ($n->nodeType === XML_COMMENT_NODE) continue;
        if ($n->nodeType === XML_TEXT_NODE && trim((string)$n->nodeValue) === '') continue;
        return ($n->nodeType === XML_ELEMENT_NODE && strtolower($n->nodeName) === 'noscript') ? $n : null;
    }
    return null;
}

/**
 * The picture of the image inside a <noscript>: its src, else the largest
 * candidate of its srcset; '' when it has neither. libxml 2.9 reads the
 * content of <noscript> as elements, an HTML5 tokenizer keeps it as text,
 * so the first <img> tag of that text is read as well.
 */
function pg_di_noscript_source($noscript)
{
    $img = $noscript->getElementsByTagName('img')->item(0);
    if ($img !== null) {
        $src    = trim((string)$img->getAttribute('src'));
        $srcset = (string)$img->getAttribute('srcset');
    } elseif (preg_match('/<img\b[^>]*>/i', (string)$noscript->textContent, $m)) {
        $src    = trim(pg_di_tag_attr($m[0], 'src'));
        $srcset = pg_di_tag_attr($m[0], 'srcset');
    } else {
        return '';
    }
    if (pg_di_is_image_ref($src) && !pg_di_is_blank_src($src)) return $src;
    return pg_di_srcset_best($srcset);
}

// One attribute of a tag written as markup, entities decoded; '' when the
// tag does not have it. "src" is not found inside "data-src" or "srcset".
function pg_di_tag_attr($tag, $name)
{
    if (!preg_match('/(?<![\w-])' . preg_quote($name, '/') . '\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+)/i', (string)$tag, $m)) return '';
    $v = $m[1];
    if ($v[0] === '"' || $v[0] === "'") $v = (string)substr($v, 1, -1);
    return html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

// ── References ──────────────────────────────────────────────────────────────

// A full address, or one a classic style starts with a site placeholder
// ({path}, {software_directory}) the page fills in: kept as written.
function pg_di_is_absolute($url)
{
    return (bool)preg_match('#^(?:[a-z][a-z0-9+.\-]*:|//|\{(?:path|software_directory)\})#i', $url);
}

// The address a linked stylesheet or script keeps, null when the file has to
// come from the archive. A classic style has no archive: $ctx->site_address
// answers for the addresses of its own site.
function pg_di_kept_address($url, $ctx)
{
    if (!empty($ctx->site_address)) return call_user_func($ctx->site_address, $url);
    return pg_di_is_absolute($url) ? $url : null;
}

function pg_di_is_google_fonts($url)
{
    return stripos($url, 'fonts.googleapis.com') !== false;
}

// bootstrap / bootstrap-icons / jquery / popper, from a CDN or the archive.
function pg_di_is_framework_url($url)
{
    $p = strtolower((string)parse_url($url, PHP_URL_PATH));
    if ($p === '') $p = strtolower($url);
    return (bool)preg_match('#(?:^|/)(?:bootstrap(?:\.bundle|\.min|-icons|-grid|-reboot|-utilities)*|jquery(?:\.slim|\.min|-\d[\d.]*)*|popper(?:\.min)?)(?:\.\d+)*\.(?:css|js)$#', $p)
        || (bool)preg_match('#/npm/bootstrap(?:-icons)?@|/bootstrap/\d|/jquery/\d|/jquery-\d|cdn\.jsdelivr\.net/npm/@popperjs#i', $url);
}

function pg_di_is_framework_file($path)
{
    return pg_di_is_framework_url($path);
}

// Bootstrap major version of a framework file, from its CDN address
// (bootstrap@6.0.0, /bootstrap/4.6.2/) or its banner ("Bootstrap v6.0.0").
// 0 when it cannot be told.
function pg_di_bootstrap_major($url, $head)
{
    if (preg_match('#/(?:npm/)?bootstrap[@/](\d+)\.#i', (string)$url, $m)) return (int)$m[1];
    if (preg_match('#Bootstrap\s+v(\d+)\.#i', (string)$head, $m)) return (int)$m[1];
    // Minified builds without a banner: the 6 palette has shade 025.
    if (strpos((string)$head, '--bs-blue-025') !== false) return 6;
    return 0;
}

// One warning per import when the project's Bootstrap is not the design's 5.
function pg_di_note_bootstrap_major($major, $ref, $ctx)
{
    if ($major <= 0 || $major === 5 || !empty($ctx->bs_major_noted)) return;
    $ctx->bs_major_noted = true;
    if (!isset($ctx->warnings) || !is_array($ctx->warnings)) $ctx->warnings = array();
    $ctx->warnings[] = lang(array(
        'string' => 'The project is built on Bootstrap {var:1} ({var:2}), this design on Bootstrap 5: the project\'s own Bootstrap was left out and the page may look different. To keep it, import the project into a custom design.',
        'vars'   => array($major, $ref),
    ));
}

// Skip archive noise: OS metadata, VCS, editor caches, source files that are
// not web assets.
function pg_di_should_skip($path)
{
    $p = strtolower($path);
    if (strpos($p, '__macosx/') !== false) return true;
    if (preg_match('#(?:^|/)\.(?:ds_store|git|svn|hg|idea|vscode)#', $p)) return true;
    if (preg_match('#(?:^|/)(?:node_modules|\.sass-cache|bower_components)/#', $p)) return true;
    if (preg_match('#\.(?:psd|ai|sketch|fig|xd|scss|sass|less|map|md|txt|log|zip|rar|7z|exe|php|bat|sh)$#', $p)) return true;
    if (preg_match('#(?:^|/)(?:package(?:-lock)?\.json|composer\.(?:json|lock)|gulpfile\.js|webpack\.config\.js|\.htaccess)$#', $p)) return true;
    return false;
}

// What an archive entry is to the import: html, css, js, asset, deep (more
// than PG_DI_MAX_DEPTH folders), skip (noise, pg_di_should_skip()) or blocked (a name the upload rule refuses at every
// other door, pg_upload_name_blocked()). Pure.
function pg_di_entry_type($path)
{
    if (substr_count((string)$path, '/') > PG_DI_MAX_DEPTH) return 'deep';
    if (pg_di_should_skip($path)) return 'skip';
    if (pg_upload_name_blocked(pg_basename($path))) return 'blocked';
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if ($ext === 'html' || $ext === 'htm' || $ext === 'xhtml') return 'html';
    if ($ext === 'css' || $ext === 'js') return $ext;
    return 'asset';
}

// Normalise an archive path: forward slashes, no leading ./ or /, ../ resolved.
function pg_di_norm_path($base_dir, $rel)
{
    $rel = str_replace('\\', '/', (string)$rel);
    $rel = preg_replace('#[?\#].*$#', '', $rel);     // drop query / fragment
    $rel = ltrim($rel, '/');
    $joined = ($base_dir !== '' && $base_dir !== '.') ? $base_dir . '/' . $rel : $rel;
    $out = array();
    foreach (explode('/', $joined) as $seg) {
        if ($seg === '' || $seg === '.') continue;
        if ($seg === '..') { array_pop($out); continue; }
        $out[] = $seg;
    }
    return implode('/', $out);
}

// A relative reference from the page's directory → imported file URL, or
// null when the file is not in the archive.
function pg_di_resolve_ref($ref, $ctx)
{
    $ref = trim($ref);
    if ($ref === '' || pg_di_is_absolute($ref) || $ref[0] === '#') return null;
    if (stripos($ref, 'data:') === 0 || stripos($ref, 'javascript:') === 0 || stripos($ref, 'mailto:') === 0 || stripos($ref, 'tel:') === 0) return null;
    $path = pg_di_norm_path(isset($ctx->base_dir) ? $ctx->base_dir : '', $ref);
    if (isset($ctx->files[$path])) return $ctx->files[$path]['url'];
    // Root-relative reference that the archive satisfies from its top.
    $alt = ltrim(str_replace('\\', '/', preg_replace('#[?\#].*$#', '', $ref)), '/');
    if (isset($ctx->files[$alt])) return $ctx->files[$alt]['url'];
    return null;
}

// Rewrite one URL-bearing value. Links to other pages in the archive become
// links to the imported pages (index.html → /index). Anything we can't map
// is left exactly as written.
function pg_di_rewrite_ref($ref, $ctx)
{
    $ref = trim((string)$ref);
    if ($ref === '') return '';
    if (pg_di_is_absolute($ref) || $ref[0] === '#') return $ref;
    if (stripos($ref, 'data:') === 0 || stripos($ref, 'javascript:') === 0 || stripos($ref, 'mailto:') === 0 || stripos($ref, 'tel:') === 0) return $ref;

    $url = pg_di_resolve_ref($ref, $ctx);
    if ($url !== null) return $url;

    // A paste has no archive to resolve against. Rewriting "about.html" to
    // "/about" would invent a page that may not exist, and the operator
    // would have no way to tell it apart from a link that works.
    if (!empty($ctx->fragment)) return $ref;

    // Page-to-page link? Resolved against the archive's page list when there
    // is one (hakkinda/index.html → whatever THAT page was named), else by
    // the file's own name.
    $clean = preg_replace('#[?\#].*$#', '', $ref);
    $ext = strtolower(pathinfo($clean, PATHINFO_EXTENSION));
    if ($ext === 'html' || $ext === 'htm' || $ext === 'xhtml') {
        $frag = '';
        if (preg_match('#([?\#].*)$#', $ref, $m)) $frag = $m[1];
        $name = null;
        if (!empty($ctx->page_names)) {
            $path = pg_di_norm_path(isset($ctx->base_dir) ? $ctx->base_dir : '', $clean);
            if (isset($ctx->page_names[$path])) $name = $ctx->page_names[$path];
            else {
                $alt = ltrim(str_replace('\\', '/', $clean), '/');
                if (isset($ctx->page_names[$alt])) $name = $ctx->page_names[$alt];
            }
        }
        if ($name === null) $name = pg_di_slug(pg_file_name_stem($clean));
        return OUTPUT_PATH . $name . $frag;
    }
    return $ref;
}

/**
 * The candidates of a srcset as array('url' => …, 'descriptor' => …), split
 * the way a browser splits them: a URL runs to the first white space, so the
 * comma inside a data: URI does not cut it (a URL that ends in commas sheds
 * them and has no descriptor), and a descriptor runs to the next comma.
 */
function pg_di_srcset_candidates($val)
{
    $s   = (string)$val;
    $len = strlen($s);
    $out = array();
    $i   = 0;
    while ($i < $len) {
        $i += strspn($s, ", \t\n\r\f", $i);
        if ($i >= $len) break;
        $n   = strcspn($s, " \t\n\r\f", $i);
        $url = substr($s, $i, $n);
        $i  += $n;
        $desc = '';
        if (substr($url, -1) === ',') {
            $url = rtrim($url, ',');
        } else {
            $n    = strcspn($s, ',', $i);
            $desc = trim(substr($s, $i, $n));
            $i   += $n + 1;
        }
        if ($url !== '') $out[] = array('url' => $url, 'descriptor' => $desc);
    }
    return $out;
}

// The largest picture a srcset offers, '' when it offers none: the widest
// candidate when they carry widths (1200w), else the densest (2x; no
// descriptor is 1x). Placeholders and values that are no address are passed
// over.
function pg_di_srcset_best($val)
{
    $by_w = ''; $max_w = -1;
    $by_x = ''; $max_x = -1.0;
    foreach (pg_di_srcset_candidates($val) as $c) {
        if (!pg_di_is_image_ref($c['url']) || pg_di_is_blank_src($c['url'])) continue;
        if (preg_match('/(?:^|\s)(\d+)w(?:\s|$)/i', $c['descriptor'], $m)) {
            if ((int)$m[1] > $max_w) { $max_w = (int)$m[1]; $by_w = $c['url']; }
            continue;
        }
        $x = preg_match('/(?:^|\s)(\d*\.?\d+)x(?:\s|$)/i', $c['descriptor'], $m) ? (float)$m[1] : 1.0;
        if ($x > $max_x) { $max_x = $x; $by_x = $c['url']; }
    }
    return ($by_w !== '') ? $by_w : $by_x;
}

function pg_di_rewrite_srcset($val, $ctx)
{
    $parts = array();
    foreach (pg_di_srcset_candidates($val) as $c) {
        $url = pg_di_rewrite_ref($c['url'], $ctx);
        $parts[] = ($c['descriptor'] !== '') ? $url . ' ' . $c['descriptor'] : $url;
    }
    return implode(', ', $parts);
}

// src= / href= / poster= / srcset= inside a markup string (heading and
// paragraph innerHTML, custom_html blocks).
function pg_di_rewrite_html_refs($html, $ctx)
{
    if ($html === '' || strpos($html, '=') === false) return $html;
    $html = preg_replace_callback('/\b(src|href|poster|data-src)\s*=\s*(["\'])(.*?)\2/i', function ($m) use ($ctx) {
        return $m[1] . '=' . $m[2] . htmlspecialchars(pg_di_rewrite_ref(html_entity_decode($m[3], ENT_QUOTES, 'UTF-8'), $ctx), $m[2] === '"' ? ENT_COMPAT : ENT_QUOTES, 'UTF-8') . $m[2];
    }, $html);
    $html = preg_replace_callback('/\b(srcset)\s*=\s*(["\'])(.*?)\2/i', function ($m) use ($ctx) {
        return $m[1] . '=' . $m[2] . htmlspecialchars(pg_di_rewrite_srcset(html_entity_decode($m[3], ENT_QUOTES, 'UTF-8'), $ctx), $m[2] === '"' ? ENT_COMPAT : ENT_QUOTES, 'UTF-8') . $m[2];
    }, $html);
    return $html;
}

// url(...) and @import inside CSS text, relative to the stylesheet's own
// directory in the archive.
function pg_di_rewrite_css_urls($css, $css_dir, $ctx)
{
    if ($css === '' || stripos($css, 'url(') === false && stripos($css, '@import') === false) return $css;
    $saved = isset($ctx->base_dir) ? $ctx->base_dir : '';
    $ctx->base_dir = ($css_dir === '.' || $css_dir === '/') ? '' : $css_dir;
    $css = preg_replace_callback('/url\(\s*(["\']?)([^"\')]+)\1\s*\)/i', function ($m) use ($ctx) {
        $r = pg_di_rewrite_ref($m[2], $ctx);
        return 'url(' . $m[1] . $r . $m[1] . ')';
    }, $css);
    $css = preg_replace_callback('/@import\s+(["\'])([^"\']+)\1/i', function ($m) use ($ctx) {
        return '@import ' . $m[1] . pg_di_rewrite_ref($m[2], $ctx) . $m[1];
    }, $css);
    $ctx->base_dir = $saved;
    return $css;
}

// ── Google Fonts ────────────────────────────────────────────────────────────

// https://fonts.googleapis.com/css2?family=Inter:wght@400;700&family=Lora
// https://fonts.googleapis.com/css?family=Roboto:300,400|Open+Sans
function pg_di_parse_google_fonts($url)
{
    $out = array();
    $q = (string)parse_url($url, PHP_URL_QUERY);
    if ($q === '') return $out;
    foreach (explode('&', $q) as $kv) {
        if (strpos($kv, 'family=') !== 0) continue;
        $val = urldecode(substr($kv, 7));
        foreach (explode('|', $val) as $fam) {
            $fam = trim($fam);
            if ($fam === '') continue;
            $name = $fam; $weights = array();
            if (strpos($fam, ':') !== false) {
                list($name, $spec) = explode(':', $fam, 2);
                if (preg_match('/wght@([\d;]+)/', $spec, $m)) {
                    foreach (explode(';', $m[1]) as $w) if ($w !== '') $weights[] = (int)$w;
                } elseif (preg_match('/ital,wght@([^&]+)/', $spec, $m)) {
                    foreach (explode(';', $m[1]) as $pair) { $p = explode(',', $pair); if (isset($p[1])) $weights[] = (int)$p[1]; }
                } else {
                    foreach (preg_split('/[,;]/', $spec) as $w) if (preg_match('/^\d{3}$/', $w)) $weights[] = (int)$w;
                }
            }
            $weights = array_values(array_unique($weights));
            sort($weights);
            if (!$weights) $weights = array(400);
            $out[] = array('family' => str_replace('+', ' ', trim($name)), 'weights' => $weights, 'enabled' => true, 'movedToCss' => false);
        }
    }
    return $out;
}

// ── Assets-panel entries ────────────────────────────────────────────────────

function pg_di_asset_entry($type, $name, $content, $is_file)
{
    return array(
        'id'      => 'imp_' . substr(md5($type . '|' . $name . '|' . $content), 0, 10),
        'name'    => $name,
        'type'    => $type,
        'content' => $content,
        'enabled' => true,
        '_file'   => (bool)$is_file,
        'locked'  => false,
        'meta'    => '',
    );
}

function pg_di_dedupe_assets($list)
{
    $seen = array(); $out = array();
    foreach ($list as $a) {
        $k = $a['type'] . '|' . ($a['type'] === 'css' || $a['type'] === 'js' ? $a['name'] . '|' . md5($a['content']) : $a['content']);
        if (isset($seen[$k])) {
            // The same file on another page: it now belongs to both.
            if (isset($a['page_names'], $out[$seen[$k]]['page_names'])) {
                $out[$seen[$k]]['page_names'] = array_values(array_unique(array_merge($out[$seen[$k]]['page_names'], $a['page_names'])));
            }
            continue;
        }
        $seen[$k] = count($out); $out[] = $a;
    }
    return $out;
}

// The pages an imported file loads on. A file every imported page used is
// the project's own and loads everywhere (its page list is dropped); one only
// some pages used keeps their names in `page_names`. The editor turns the
// names into its tabs (_pgImportApplyPages()), a design created straight from
// the import into page ids (pg_designer_create_design_from_import()), both as
// the asset row's `pages` (pg_design_asset_on_page()).
function pg_di_scope_assets($list, $page_count)
{
    foreach ($list as $i => $a) {
        if (!isset($a['page_names'])) continue;
        if (count($a['page_names']) >= (int)$page_count) unset($list[$i]['page_names']);
    }
    return array_values($list);
}

// An imported asset list with each `page_names` turned into the asset row's
// `pages`, by the ids the pages were saved under ($ids: page name => page id).
// A name with no saved page is left out; a file none of whose pages was saved
// keeps an empty list, which loads it everywhere rather than nowhere.
function pg_di_asset_pages_by_id($list, $ids)
{
    foreach ($list as $i => $a) {
        if (!is_array($a) || !isset($a['page_names'])) continue;
        $refs = array();
        foreach ((array)$a['page_names'] as $name) {
            if (isset($ids[(string)$name])) $refs[] = (string)(int)$ids[(string)$name];
        }
        unset($list[$i]['page_names']);
        if ($refs) $list[$i]['pages'] = $refs;
    }
    return $list;
}

function pg_di_dedupe_fonts($list)
{
    $by = array();
    foreach ($list as $f) {
        $k = strtolower($f['family']);
        if (!isset($by[$k])) { $by[$k] = $f; continue; }
        $by[$k]['weights'] = array_values(array_unique(array_merge($by[$k]['weights'], $f['weights'])));
        sort($by[$k]['weights']);
    }
    return array_values($by);
}

// ── Names ───────────────────────────────────────────────────────────────────

function pg_di_slug($s)
{
    $s = function_exists('pg_address_to_ascii') ? pg_address_to_ascii($s) : $s;
    $s = mb_strtolower($s, 'UTF-8');
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    $s = trim($s, '-');
    return $s === '' ? 'page' : $s;
}

// index.html → index; blog/post.html → post (or blog-post when "post" is
// taken, first by the caller's open tabs, then by the archive, then by the
// database).
function pg_di_page_name($path, $taken, &$seen)
{
    $cands = pg_di_page_name_candidates($path);
    foreach ($cands as $c) {
        if (in_array($c, $taken, true) || in_array($c, $seen, true)) continue;
        $exists = (int)db_value("SELECT page_id FROM page WHERE page_name = '" . e($c) . "' LIMIT 1");
        if ($exists) continue;
        return $c;
    }
    $c = $cands[count($cands) - 1];
    for ($i = 2; $i < 500; $i++) {
        $try = pg_di_page_name_numbered($c, $i);
        if (in_array($try, $taken, true) || in_array($try, $seen, true)) continue;
        if ((int)db_value("SELECT page_id FROM page WHERE page_name = '" . e($try) . "' LIMIT 1")) continue;
        return $try;
    }
    return pg_di_page_name_numbered($c, uniqid());
}

// The names a page file may take, in order: its own (index.html → index),
// then with its folders in front (blog/post.html → blog-post). Each fits the
// 100 characters a page name holds (pg_designer_page_name_error()); a longer
// one lost the page at its save. Pure.
function pg_di_page_name_candidates($path)
{
    $base = pg_di_slug(pg_file_name_stem($path));
    $dir  = str_replace('\\', '/', dirname($path));
    $cands = array(pg_di_page_name_cut($base, 100));
    if ($dir !== '.' && $dir !== '') {
        $cands[] = pg_di_page_name_cut(pg_di_slug(str_replace('/', '-', $dir) . '-' . $base), 100);
    }
    return $cands;
}

// $name with "-$n" after it, the name cut so the whole fits 100. Pure.
function pg_di_page_name_numbered($name, $n)
{
    $suffix = '-' . $n;
    return pg_di_page_name_cut($name, 100 - strlen($suffix)) . $suffix;
}

// A slug cut to $max characters, without a hyphen left at its end. Pure.
function pg_di_page_name_cut($slug, $max)
{
    if (strlen($slug) <= $max) return $slug;
    $cut = rtrim(substr($slug, 0, $max), '-');
    return $cut === '' ? 'page' : $cut;
}

// ── File manager ────────────────────────────────────────────────────────────

// Find-or-create a chain of folders under the root: array('Import','mysite','assets','css').
function pg_di_folder_path($segments, $ctx)
{
    $parent = (int)db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id ASC LIMIT 1");
    $level  = (int)db_value("SELECT folder_level FROM folder WHERE folder_id = '$parent' LIMIT 1");
    $key    = '';
    foreach ($segments as $seg) {
        $seg = pg_di_folder_segment($seg);
        if ($seg === '') continue;
        $key .= '/' . $seg;
        if (isset($ctx->folders[$key])) { $parent = $ctx->folders[$key]; $level++; continue; }
        $found = (int)db_value(
            "SELECT folder_id FROM folder WHERE folder_parent = '$parent' AND folder_name = '" . e($seg) . "' LIMIT 1");
        if (!$found) {
            $level++;
            db("INSERT INTO folder (folder_name, folder_parent, folder_level, folder_order, folder_user, folder_timestamp)
                VALUES ('" . e($seg) . "', '$parent', '$level', '0', '" . (int)$ctx->user_id . "', UNIX_TIMESTAMP())");
            $found = (int)mysqli_insert_id(db::$con);
            if ($found > 0 && isset($ctx->created)) $ctx->created['folders'][] = $found;
        } else {
            $level++;
        }
        $ctx->folders[$key] = $found;
        $parent = $found;
    }
    return $parent;
}

// A folder name as folder_name (100 characters) stores it, so the name that
// is looked up is the name that was written. Pure.
function pg_di_folder_segment($seg)
{
    return trim(mb_substr(trim((string)$seg), 0, 100, 'UTF-8'));
}

// Flat, unique, URL-safe name for an archive file. Reserved up front so
// references can be rewritten before the file is written.
function pg_di_reserve_file_name($basename, $ctx)
{
    static $reserved = array();
    $name = pg_di_free_file_name(prepare_file_name($basename), $reserved, function ($candidate) {
        return (bool)check_name_availability(array('name' => $candidate));
    });
    $reserved[$name] = true;
    return $name;
}

/**
 * The first of name, name[1], name[2] ... that this import has not reserved
 * and the library has free. Two archive entries with one basename in
 * different directories ask for the same name; the second's name[n] has to
 * be free in the library too, or its file overwrites the one stored there.
 *
 * @param string   $name      prepared file name
 * @param array    $reserved  names this import took (name => true)
 * @param callable $free      name => whether no file or page has it
 * @return string
 */
function pg_di_free_file_name($name, $reserved, $free)
{
    $ext  = pathinfo($name, PATHINFO_EXTENSION);
    $stem = $ext !== '' ? substr($name, 0, -strlen($ext) - 1) : $name;
    $candidate = $name;
    for ($i = 1; $i < 10000; $i++) {
        if (!isset($reserved[$candidate]) && $free($candidate)) return $candidate;
        $candidate = $stem . '[' . $i . ']' . ($ext !== '' ? '.' . $ext : '');
    }
    return $stem . '-' . uniqid() . ($ext !== '' ? '.' . $ext : '');
}

function pg_di_store_file($path, $content, $ctx)
{
    $rec  = $ctx->files[$path];
    $name = $rec['name'];
    $ext  = $rec['ext'];
    $dir  = str_replace('\\', '/', dirname($path));
    $segs = array('Import', $ctx->project);
    if ($dir !== '.' && $dir !== '') foreach (explode('/', $dir) as $s) $segs[] = $s;
    $folder_id = pg_di_folder_path($segs, $ctx);

    if (!pg_photo_write_new(FILE_DIRECTORY_PATH . '/' . $name, $content)) {
        $ctx->warnings[] = lang(array('string' => '{var:1} could not be written to disk.', 'vars' => $path));
        return;
    }
    $design = in_array($ext, array('css', 'js', 'svg', 'ttf', 'otf', 'eot', 'woff', 'woff2', 'ico'), true) ? 1 : 0;
    // files.type is VARCHAR(4) — "woff2" is stored as "woff", same as the
    // upload screen does.
    $file_id = pg_file_record_new(FILE_DIRECTORY_PATH . '/' . $name, $name, substr($ext, 0, 4), array(
        'folder'      => (int)$folder_id,
        'description' => '',
        'size'        => (int) filesize(FILE_DIRECTORY_PATH . '/' . $name),
        'design'      => $design,
        'user'        => (int)$ctx->user_id));
    if (!$file_id) {
        $ctx->warnings[] = pg_file_not_recorded_message($path);
        return;
    }
    if (isset($ctx->created)) $ctx->created['files'][] = array('id' => $file_id, 'name' => $name);
}

// Peel a wrapper directory shared by every entry ("site/", "dist/").
function pg_di_strip_common_prefix($entries)
{
    $paths = array_keys($entries);
    if (count($paths) < 1) return $entries;
    $first = explode('/', $paths[0]);
    $prefix = array();
    for ($i = 0; $i < count($first) - 1; $i++) {
        $seg = $first[$i];
        $all = true;
        foreach ($paths as $p) {
            $parts = explode('/', $p);
            if (count($parts) <= $i + 1 || $parts[$i] !== $seg) { $all = false; break; }
        }
        if (!$all) break;
        $prefix[] = $seg;
    }
    if (!$prefix) return $entries;
    $cut = strlen(implode('/', $prefix)) + 1;
    $out = array();
    foreach ($entries as $p => $e) $out[substr($p, $cut)] = $e;
    return $out;
}
