<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page writer of a content import: an item of kind page (a WordPress
 * page) becomes a draft page of a visual design. Its pictures are fetched
 * into the file library first (includes/import/media.php), then the body goes
 * through the designer's HTML importer (pg_designer_import_single_html()),
 * so lazy picture sources, framework files and the element mapping follow
 * the designer's own import rules.
 *
 * The item's data: body (HTML), title, slug, excerpt. The mapping's
 * page_folder is the folder the page is published to once it leaves the
 * drafts; the design is the one that folder takes, else the home page's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/import/media.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_style_design.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_fit.php');

/**
 * The page's name: its slug, else its title, made safe for an address. Pure.
 *
 * @param array $item
 * @return string
 */
function pg_import_page_name($item)
{
    $data = (array) ($item['data'] ?? array());

    foreach (array(rawurldecode((string) ($data['slug'] ?? '')), (string) ($item['title'] ?? '')) as $candidate) {
        $name = strtolower(trim(preg_replace('/[^A-Za-z0-9_-]+/', '-', pg_ascii_file_name($candidate)), '-'));

        if ($name !== '') {
            return mb_substr($name, 0, 90);
        }
    }

    return 'page';
}

/**
 * The visual design an imported page belongs to: the one its folder takes,
 * else the home page's, else the newest. 0 when the site has none.
 *
 * @param int $folder_id
 * @return int
 */
function pg_import_page_style($folder_id)
{
    $folders = db_items("SELECT folder_id, folder_parent, folder_style, folder_level FROM folder");
    $styles = pg_classic_style_folder_styles(is_array($folders) ? $folders : array());
    $candidates = array(
        (int) ($styles[(int) $folder_id] ?? 0),
        (int) db_value("SELECT page_style FROM page WHERE page_home = 'yes' LIMIT 1"),
    );

    foreach ($candidates as $style_id) {
        if (($style_id > 0) && (int) db_value("SELECT COUNT(*) FROM style WHERE style_id = '" . $style_id . "' AND style_layout = 'visual_designer'") > 0) {
            return $style_id;
        }
    }

    return (int) db_value("SELECT style_id FROM style WHERE style_layout = 'visual_designer' ORDER BY style_id DESC LIMIT 1");
}

/**
 * Why no page of an import can be written on this site, '' when they can.
 * Asked by the check and by the writer, so the check never counts a page as
 * new that the run refuses. The folder plays no part: a page falls back to
 * any design of the site (pg_import_page_style()).
 *
 * @param array $import pg_import_get()
 * @return string
 */
function pg_import_page_refusal($import)
{
    $role = db_value("SELECT user_role FROM user WHERE user_id = '" . (int) ($import['user_id'] ?? 0) . "'");

    // A page's tree is the design's markup: only a designer or an
    // administrator writes one (pg_designer_is_full()).
    if (!is_numeric($role) || ((int) $role > 1)) {
        return lang('Only a designer or an administrator can import pages.');
    }

    if (!pg_import_has_design()) {
        return pg_import_no_design_reason();
    }

    return '';
}

/**
 * The check's question for one page item (pg_import_precheck()), and in the
 * run whether the pages were left out, which is chosen after the check.
 *
 * @param array $item
 * @param array $import pg_import_get()
 * @return string
 */
function pg_import_precheck_page($item, $import = array())
{
    return pg_import_left_out($import, 'page_folder') ? lang('Pages are left out of this import.') : pg_import_page_refusal($import);
}

/**
 * A page's name as plain text: exports keep entities ("Tips &amp; Tricks")
 * and now and then markup in it. Pure.
 *
 * @param string $title
 * @return string
 */
function pg_import_page_title($title)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

    $title = html_entity_decode(pg_product_title_text($title), ENT_QUOTES | ENT_HTML5, 'UTF-8');

    return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $title));
}

/**
 * Whether a page's text has an h1 that says something: words, or a picture
 * with an alternative text. An empty one is none. Pure.
 *
 * @param string $html
 * @return bool
 */
function pg_import_page_has_heading($html)
{
    if (stripos((string) $html, '<h1') === false) {
        return false;
    }

    $document = new DOMDocument('1.0', 'UTF-8');
    $before = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($before);

    foreach ($document->getElementsByTagName('h1') as $heading) {
        $text = $heading->textContent;

        foreach ($heading->getElementsByTagName('img') as $picture) {
            $text .= $picture->getAttribute('alt');
        }

        if (preg_match('/[^\s\x{00A0}\x{200B}\x{FEFF}]/u', $text) === 1) {
            return true;
        }
    }

    return false;
}

/**
 * A page's tree with its name as the first heading, inside the main element
 * when the page brings one. A page without a name stays as it is. Pure.
 *
 * @param array  $tree
 * @param string $title plain text
 * @return array
 */
function pg_import_page_headed($tree, $title)
{
    if ($title === '') {
        return $tree;
    }

    $heading = array('type' => 'content', 'props' => array('contentType' => 'heading', 'tag' => 'h1', 'text' => h($title), 'align' => '', 'cssClass' => ''), 'children' => array());
    $tree['children'] = array_values((array) ($tree['children'] ?? array()));

    foreach ($tree['children'] as $index => $node) {
        if ((($node['type'] ?? '') === 'semantic') && (($node['props']['tag'] ?? '') === 'main')) {
            $tree['children'][$index]['children'] = array_merge(array($heading), (array) ($node['children'] ?? array()));

            return $tree;
        }
    }

    array_unshift($tree['children'], $heading);

    return $tree;
}

/**
 * What a picture needs beside the responsive class, which gives it the width
 * of its place at most and the height that follows the file's proportions.
 * null: a picture up to 320 px wide fits any phone and stays as written (in a
 * table cell the class would let a long text beside it shrink it).
 *
 * A height the class cannot undo, or must not, is settled by the style: one
 * beside a width keeps the shape the writer gave, one alone stays and the
 * picture is not squashed. Pure.
 *
 * @param string $width  the attribute
 * @param string $height the attribute
 * @param string $style  the attribute
 * @return array{style:string,height:string}|null height: one that goes from the attribute into the style, else ''
 */
function pg_import_picture_fit($width, $height, $style)
{
    // "width:auto" beside a height: the height alone is given.
    $sized = preg_replace('/(^|;)\s*width\s*:\s*auto\s*(?=;|$)/i', '$1', $style, -1, $auto);
    $width = $auto ? '' : trim($width);
    $drawn = preg_match('/(?:^|;)\s*width\s*:\s*([^;]*)/i', $sized, $match) ? trim($match[1]) : $width;

    if (preg_match('/^([0-9]+(?:\.[0-9]+)?)(?:px)?$/i', $drawn, $match) && ($match[1] > 0) && ($match[1] <= 320)) {
        return null;
    }

    list($kind, $ratio) = _pg_rich_text_fit_image('<img width="' . h($width) . '" height="' . h($height) . '" style="' . h($sized) . '">');
    $style = rtrim($style, "; \t\r\n");
    $add = '';
    $moved = '';

    if ($kind === 'style') {
        $style = preg_replace('/(^|;)(\s*)height\s*:[^;]*/i', '$1$2height:auto', $style);
        $add = 'aspect-ratio:' . $ratio;
    } elseif ($kind === 'height') {
        $moved = preg_match('/(?:^|;)\s*height\s*:/i', $style) ? '' : (float) $height . 'px';
        $add = preg_match('/(?:^|;)\s*object-fit\s*:/i', $style) ? '' : 'object-fit:contain';
    }

    // A limit in pixels would outrank the class's.
    $style = preg_replace('/(^|;)(\s*)max-width\s*:\s*([0-9.]+px)\s*(?=;|$)/i', '$1$2max-width:min(100%,$3)', $style);

    return array('style' => $style . ((($style !== '') && ($add !== '')) ? ';' : '') . $add, 'height' => $moved);
}

/**
 * The tree of a page's body with the page editor's responsive picture class,
 * on an image element and on a picture that stands in the text of a
 * paragraph or a heading. Pure.
 *
 * @param array $node
 * @return array
 */
function pg_import_page_pictures_fit($node)
{
    if (($node['type'] ?? '') === 'content') {
        $props = (array) ($node['props'] ?? array());

        if (($props['contentType'] ?? '') === 'image') {
            $node['props'] = _pg_import_image_fit($props);
        } elseif (stripos((string) ($props['text'] ?? ''), '<img') !== false) {
            $text = preg_replace_callback('~<img(?=[\s/>])(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~i', function ($match) {
                return _pg_import_img_tag_fit($match[0]);
            }, $props['text']);

            // A text past the regular expression limits stays as written.
            $node['props']['text'] = is_string($text) ? $text : $props['text'];
        }
    }

    foreach ((array) ($node['children'] ?? array()) as $index => $child) {
        $node['children'][$index] = pg_import_page_pictures_fit($child);
    }

    return $node;
}

/**
 * A class attribute with the responsive picture class, once. Pure.
 *
 * @param string $class
 * @return string
 */
function _pg_import_fluid_class($class)
{
    return preg_match('/(?:^|\s)img-fluid(?:\s|$)/', $class) ? $class : trim($class . ' img-fluid');
}

/**
 * An image element's props with the responsive class among its classes, where
 * the editor puts it (_sdPictureFit()) and a person can take it off; the prop
 * fluid has no control in the element's options. Pure.
 *
 * @param array $props
 * @return array
 */
function _pg_import_image_fit($props)
{
    // "900px" in the attribute is 900; kept with its unit it would be a style.
    foreach (array('width', 'height') as $side) {
        $props[$side] = preg_replace('/^\s*([0-9]+)px\s*$/i', '$1', (string) ($props[$side] ?? ''));
    }

    $attrs = (array) ($props['_attrs'] ?? array());
    $at = array_search('style', array_column($attrs, 'name'), true);
    $fit = pg_import_picture_fit($props['width'], $props['height'], ($at === false) ? '' : (string) $attrs[$at]['value']);

    if ($fit === null) {
        return $props;
    }

    $props['cssClass'] = _pg_import_fluid_class((string) ($props['cssClass'] ?? ''));

    if ($fit['height'] !== '') {
        $props['height'] = $fit['height'];
    }

    if ($at !== false) {
        $attrs[$at]['value'] = $fit['style'];
    } elseif ($fit['style'] !== '') {
        $attrs[] = array('name' => 'style', 'value' => $fit['style']);
    }

    if ($attrs) {
        $props['_attrs'] = $attrs;
    }

    return $props;
}

/**
 * An <img> tag inside a text with the responsive class. Pure.
 *
 * @param string $tag
 * @return string
 */
function _pg_import_img_tag_fit($tag)
{
    $attrs = pg_img_tag_attrs($tag);
    $value = function ($name) use ($attrs) {
        return isset($attrs[$name]) ? html_entity_decode($attrs[$name][0], ENT_QUOTES, 'UTF-8') : '';
    };
    $fit = pg_import_picture_fit($value('width'), $value('height'), $value('style'));

    if ($fit === null) {
        return $tag;
    }

    $style = $fit['style'] . (($fit['height'] !== '') ? ';height:' . $fit['height'] : '');

    foreach (array('class' => _pg_import_fluid_class($value('class')), 'style' => $style) as $name => $new) {
        if ($new === $value($name)) {
            continue;
        }

        // Read again for each, as the first change moves the second's place.
        $attrs = pg_img_tag_attrs($tag);

        // Of two attributes of a name the browser takes the first.
        $tag = (isset($attrs[$name]) && ($attrs[$name][1] !== ''))
            ? substr_replace($tag, h($new), $attrs[$name][2], strlen($attrs[$name][0]))
            : substr_replace($tag, ' ' . $name . '="' . h($new) . '"', 4, 0);
    }

    return $tag;
}

/**
 * Writes one page item as a draft page.
 *
 * @param array $item
 * @param array $import pg_import_get()
 * @return array{result:string,id:int,reason:string}
 */
function pg_import_write_page($item, $import)
{
    $fail = function ($reason) {
        return array('result' => 'failed', 'id' => 0, 'reason' => $reason);
    };

    $refusal = pg_import_page_refusal($import);

    if ($refusal !== '') {
        return $fail($refusal);
    }

    $owner = db_item("SELECT user_id AS id, user_role AS role, user_username AS username FROM user WHERE user_id = '" . (int) $import['user_id'] . "'");
    $user = array('id' => (int) $owner['id'], 'role' => (int) $owner['role'], 'username' => (string) $owner['username']);

    $folder = (int) ($import['mapping']['page_folder'] ?? 0);
    $style_id = pg_import_page_style($folder);

    $data = (array) ($item['data'] ?? array());
    $title = pg_import_page_title((string) ($item['title'] ?? ''));
    $media = pg_import_media_localize($import, pg_import_related_ids($import), (string) ($data['body'] ?? ''));
    $name = get_unique_name(array('name' => pg_import_page_name($item), 'type' => 'page'));

    require_once(PG_FUNCTIONS_DIR . '/includes/designer_import.php');

    $document = '<!DOCTYPE html><html><head><title>' . h($title) . '</title></head><body>' . $media['html'] . '</body></html>';
    $imported = pg_designer_import_single_html($document, $name . '.html', $user);
    $page = $imported['pages'][0] ?? null;

    if (!is_array($page) || !is_array($page['tree'] ?? null)) {
        return $fail(lang('The page body could not be read as HTML.'));
    }

    // The old site's theme kept its pictures inside the screen.
    $page['tree'] = pg_import_page_pictures_fit($page['tree']);

    // The old site's theme printed the page's name above its text.
    if (!pg_import_page_has_heading($media['html'])) {
        $page['tree'] = pg_import_page_headed($page['tree'], $title);
    }

    // The export holds the page's body only: the design's own header and
    // footer go round it. Read once a request, as an import writes many
    // pages into one design.
    static $frames = array();

    if (!isset($frames[$style_id])) {
        $frames[$style_id] = pg_design_frame($style_id);
    }

    $tree = pg_design_frame_around($frames[$style_id], $page['tree']);
    $seq = 0;
    pg_di_assign_ids($tree, $seq);

    $excerpt = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($data['excerpt'] ?? ''))));

    // The save writes its log lines in the name of the person who started
    // the import, also when the general job runs it.
    $had_name = isset($_SESSION) && array_key_exists('sessionusername', $_SESSION);
    $old_name = $had_name ? $_SESSION['sessionusername'] : null;
    $_SESSION['sessionusername'] = $user['username'];

    $saved = pg_designer_save_page($style_id, array(
        'page_id'               => 0,
        'page_name'             => $name,
        'tree_json'             => pg_designer_tree_encode($tree),
        'page_folder'           => $folder,
        'page_title'            => mb_substr($title, 0, 255),
        'page_meta_description' => mb_substr($excerpt, 0, 255),
        'page_search'           => 1,
        'page_sitemap'          => 1,
        'page_home'             => 0,
        'page_draft'            => 1,
        'revision_source'       => 'import',
    ), $user);

    if ($had_name) {
        $_SESSION['sessionusername'] = $old_name;
    } else {
        unset($_SESSION['sessionusername']);
    }

    if (empty($saved['ok']) || ((int) ($saved['page_id'] ?? 0) <= 0)) {
        return $fail(implode(' ', (array) ($saved['errors'] ?? array())) ?: lang('The page could not be saved.'));
    }

    // The design's header or footer may hold a form.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_widget_settle.php');
    pg_form_page_settle((int) $saved['page_id'], $user['id']);

    return array('result' => 'made', 'id' => (int) $saved['page_id'], 'reason' => pg_import_media_notes_line($media['notes']));
}

/**
 * What undo is told of a page delete: true when the page went, or
 * array('kept' => name) when the delete path refused it (the page took form
 * submissions after the import), so the page and its report line stay.
 * Pure.
 *
 * @param mixed  $deleted pg_delete_page_record()
 * @param string $name
 * @return true|array{kept:string}
 */
function pg_import_page_unwrite_answer($deleted, $name)
{
    if (is_array($deleted) && (($deleted['status'] ?? '') === 'error')) {
        return array('kept' => (string) $name);
    }

    return true;
}

/**
 * Removes one imported page through the pages screen's delete path.
 *
 * @param int $page_id
 * @return true|array{kept:string}
 */
function pg_import_unwrite_page($page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_bin.php');

    $name = (string) db_value("SELECT page_name FROM page WHERE page_id = '" . (int) $page_id . "'");

    // Undo is the importing screen's, which only staff open; the folder
    // right was checked when the page was made.
    return pg_import_page_unwrite_answer(pg_delete_page_record((int) $page_id, array('id' => 0, 'role' => 0, 'delete_pages' => true)), $name);
}
