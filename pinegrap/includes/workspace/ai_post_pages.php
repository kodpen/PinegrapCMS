<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - article pages as a home of posts: a site of the Page Design
 * Studio that keeps each article as a page of its own (pages of one folder,
 * made with one design, each holding a long body of text) is a home of kind
 * page beside the forms of ai_posts.php.
 *
 * Such a home is read from the folder's live article pages and written by
 * the new page change (page_new of assist_page_new.php, the writer of the
 * assistant box's propose_page): a copy of the newest article, its title
 * and body places filled, always made as a draft; a flow's "Write a post"
 * box with its switch on then puts that draft on the site (page_publish). A home's id is its
 * folder's id made negative, so it never meets a form's page id.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Article pages a folder needs, made with one design, to be a home. */
define('WS_AI_POST_PAGES_MIN', 3);

/** Characters of text (markup left out) an article's body holds at least. */
define('WS_AI_POST_PAGES_BODY_MIN', 600);

/** Live pages of one folder and design read to recognise a home. */
define('WS_AI_POST_PAGES_READ_MAX', 12);

/** Folders looked at for article pages at most. */
define('WS_AI_POST_PAGES_FOLDERS_MAX', 8);

/**
 * A home's id for a folder, and the folder of a home id (0 for a form's).
 * Pure.
 *
 * @param int $folder_id
 * @return int
 */
function ws_ai_post_pages_home_id($folder_id)
{
    return -abs((int) $folder_id);
}

/**
 * @param int $home
 * @return int
 */
function ws_ai_post_pages_folder_of($home)
{
    return ((int) $home < 0) ? -((int) $home) : 0;
}

/**
 * The fields of an article page as a home offers them, in the shape of
 * api_form_fields_present(): the title (the page's title and the heading
 * that repeats it), the body (rich text) and the meta description. Pure.
 *
 * @return array[]
 */
function ws_ai_post_pages_fields()
{
    return array(
        array('name' => 'title', 'label' => 'Title', 'type' => 'text box', 'role' => 'title', 'required' => true, 'rich_text' => false, 'options' => array()),
        array('name' => 'body', 'label' => 'Body', 'type' => 'text area', 'role' => null, 'required' => true, 'rich_text' => true, 'options' => array()),
        array('name' => 'description', 'label' => 'Meta description', 'type' => 'text area', 'role' => null, 'required' => false, 'rich_text' => false, 'options' => array()),
    );
}

/**
 * A place's words as the visitor reads them: tags dropped, entities read,
 * white space as one space. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_ai_post_pages_plain($text)
{
    return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

/**
 * The body of an article page: the text place holding the most words, when
 * it is a block of markup (paragraphs, headings, lists) of at least
 * WS_AI_POST_PAGES_BODY_MIN characters; '' when the page has none. Pure.
 *
 * @param array $places ws_assist_pn_places()
 * @return string the place's key
 */
function ws_ai_post_pages_body_key($places)
{
    $best = '';
    $most = 0;

    foreach ((array) $places as $key => $text) {
        $length = mb_strlen(ws_ai_post_pages_plain($text));

        if ($length > $most) {
            $best = (string) $key;
            $most = $length;
        }
    }

    if (($best === '') || ($most < WS_AI_POST_PAGES_BODY_MIN) || !preg_match('~<(p|h[2-6]|ul|ol|blockquote)[\s>]~i', (string) $places[$best])) {
        return '';
    }

    return $best;
}

/**
 * How each text place of a page is drawn, by "<node id>:<field>": inline (a
 * content element's own text, markup printed as it is) or text (escaped when
 * drawn: a heading or paragraph tag's text, a picture's alternative text).
 * Pure.
 *
 * @param array $tree pg_design_ai_tree()
 * @return array key => inline or text
 */
function ws_ai_post_pages_formats($tree)
{
    ws_assist_pt_load();
    $out = array();
    $walk = function ($node) use (&$walk, &$out) {
        if (!is_array($node)) {
            return;
        }

        if (isset($node['_id'], $node['type']) && !empty($node['props']) && is_array($node['props'])) {
            foreach (pg_tr_node_fields((string) $node['type'], $node['props']) as $spec) {
                $out[$node['_id'] . ':' . $spec[0]] = (string) $spec[1];
            }
        }

        foreach ((!empty($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
            $walk($child);
        }
    };

    $walk($tree);

    return $out;
}

/**
 * The places that show an article's title (its heading, a breadcrumb, a
 * picture's alternative text): each whose words are the page's title, as
 * plain words (no tags or values of its own, so a new title fits it). Pure.
 *
 * @param array  $places ws_assist_pn_places()
 * @param string $title  the page's title
 * @param array  $tree   the page's tree
 * @return array the place's key => how it is drawn (ws_ai_post_pages_formats())
 */
function ws_ai_post_pages_title_keys($places, $title, $tree)
{
    $title = mb_strtolower(ws_ai_post_pages_plain($title));

    if ($title === '') {
        return array();
    }

    $formats = ws_ai_post_pages_formats($tree);
    $keys = array();

    foreach ((array) $places as $key => $text) {
        if (!preg_match('~<[^>]*>|\{var:\d+\}~', (string) $text) && (mb_strtolower(ws_ai_post_pages_plain($text)) === $title)) {
            $keys[(string) $key] = $formats[$key] ?? 'text';
        }
    }

    return $keys;
}

/**
 * Whether one folder's live pages keep articles, and how: the pages that
 * are articles (a body, ws_ai_post_pages_body_key()) grouped by their
 * design; the largest group is the home when it holds at least
 * WS_AI_POST_PAGES_MIN pages and at least half the pages read (a folder of
 * a few long pages among many others is not a blog). Its newest
 * page is the template a draft copies. Null when the folder is no home.
 * Pure.
 *
 * @param array[] $pages the folder's newest live pages: id, style, time, article (bool)
 * @return array|null style, template, posts, ids (newest first)
 */
function ws_ai_post_pages_home_of($pages)
{
    $groups = array();

    foreach ((array) $pages as $page) {
        if (!empty($page['article']) && ((int) $page['style'] > 0)) {
            $groups[(int) $page['style']][] = $page;
        }
    }

    $best = null;

    foreach ($groups as $style => $group) {
        usort($group, function ($a, $b) {
            return ((int) $b['time'] <=> (int) $a['time']) ?: ((int) $b['id'] <=> (int) $a['id']);
        });

        $newest = (int) $group[0]['time'];

        if (($best === null) || (count($group) > count($best['group'])) || ((count($group) === count($best['group'])) && ($newest > $best['newest']))) {
            $best = array('style' => (int) $style, 'group' => $group, 'newest' => $newest);
        }
    }

    if (($best === null) || (count($best['group']) < WS_AI_POST_PAGES_MIN) || ((count($best['group']) * 2) < count((array) $pages))) {
        return null;
    }

    $ids = array();

    foreach ($best['group'] as $page) {
        $ids[] = (int) $page['id'];
    }

    return array('style' => $best['style'], 'template' => $ids[0], 'posts' => count($ids), 'ids' => $ids);
}

/**
 * The new page change a drafted article is: page_new of the home's folder,
 * a copy of its template with the title and body places filled, never
 * published. The body is cleaned as anything printed on the site is
 * (pg_sanitize_rich_text(), the visitor's profile); what was taken out is
 * told back. The sentence for the model when a value is wrong. Pure but for
 * the cleaner.
 *
 * @param array $home   ws_ai_post_pages_homes() entry: folder, template, __places, __title_keys, __body_key
 * @param mixed $values title, body, description
 * @return array values (for ws_change_check()/ws_change_write()), removed; or error
 */
function ws_ai_post_pages_change($home, $values)
{
    if (!is_array($values)) {
        return array('error' => 'values must be an object of field name => value.');
    }

    $title = trim((string) preg_replace('/\s+/u', ' ', is_scalar($values['title'] ?? null) ? (string) $values['title'] : ''));
    $body = is_scalar($values['body'] ?? null) ? trim((string) $values['body']) : '';
    $description = is_scalar($values['description'] ?? null) ? trim((string) preg_replace('/\s+/u', ' ', (string) $values['description'])) : '';

    if ($title === '') {
        return array('error' => 'values.title: give the article a title.');
    }

    if (mb_strlen($title) > 255) {
        return array('error' => 'values.title: at most 255 characters.');
    }

    // The new page change reads these as markup in a place of plain words.
    if (preg_match('~<[^>]*>|\{var:\d+\}~', $title)) {
        return array('error' => 'values.title: write it in plain words, without tags.');
    }

    if ($body === '') {
        return array('error' => 'values.body: give the article its body as HTML.');
    }

    if (!function_exists('pg_sanitize_rich_text')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/editor.php');
    }

    $removed = null;
    $body = trim(pg_sanitize_rich_text($body, 'visitor', $removed));

    if (ws_ai_post_pages_plain($body) === '') {
        return array('error' => 'values.body: nothing of it is left once cleaned.');
    }

    // The new page change refuses a longer text as one the template lost.
    if (mb_strlen($body) > WS_ASSIST_PT_TEXT_MAX) {
        return array('error' => 'values.body: at most ' . WS_ASSIST_PT_TEXT_MAX . ' characters with its markup; this one has ' . mb_strlen($body) . '. Write it shorter.');
    }

    $words = array((string) $home['__body_key'] => $body);

    // A place drawn escaped takes the title as it is: escaped here too, an
    // "&" would be read as "&amp;" on the page.
    foreach ((array) $home['__title_keys'] as $key => $format) {
        $words[(string) $key] = ($format === 'inline') ? htmlspecialchars($title, ENT_NOQUOTES, 'UTF-8') : $title;
    }

    ksort($words);

    $change = array(
        'title'          => $title,
        'folder'         => (int) $home['folder'],
        'template'       => (int) $home['template'],
        'words'          => $words,
        '__article_body' => (string) $home['__body_key'],
    );

    if ($description !== '') {
        $change['description'] = mb_substr($description, 0, 1000);
    }

    $out = array();

    foreach ((array) $removed as $kind => $what) {
        if (!empty($what)) {
            $out[$kind] = $what;
        }
    }

    return array('values' => $change, 'removed' => $out);
}

/**
 * The article pages of the site the reader may make a page in: each
 * folder outside the top folder, the drafts and the Recycle Bin, the
 * reader's to edit, whose live pages pass ws_ai_post_pages_home_of(). None
 * for a reader who is not a full designer (the new page change's rule) or
 * a site without visual designs.
 *
 * @param array $viewer ws_viewer()
 * @param int   $max
 * @param int   $only   a folder id to read that one alone, 0 for all
 * @return array[] home id => ws_ai_posts_home_present() with folder, template,
 *                 ids, __fields, __places, __title_keys, __body_key
 */
function ws_ai_post_pages_homes($viewer, $max, $only = 0)
{
    if (!function_exists('ws_change_allowed') || !ws_change_allowed($viewer, 'page_new', 0)) {
        return array();
    }

    ws_assist_pn_load();

    if (!function_exists('pg_multi_page_design_ready') || !pg_multi_page_design_ready()) {
        return array();
    }

    $off = array_values(array_unique(array_merge(array(0), array_map('intval', (array) pg_page_off_site_folder_ids()))));

    // Folders holding WS_AI_POST_PAGES_MIN live pages of one design or more:
    // only these are read further.
    $rows = db_items("SELECT page.page_folder, folder.folder_name, COUNT(*) AS n
        FROM page
        JOIN folder ON folder.folder_id = page.page_folder
        WHERE " . pg_page_visual_design_sql('page.') . "
            AND page.page_home <> 'yes' AND page.page_style > 0
            AND folder.folder_parent > 0
            AND page.page_folder NOT IN (" . implode(',', $off) . ")" . (($only > 0) ? ' AND page.page_folder = \'' . (int) $only . '\'' : '') . "
        GROUP BY page.page_folder, folder.folder_name, page.page_style
        HAVING n >= " . (int) WS_AI_POST_PAGES_MIN . "
        ORDER BY n DESC, page.page_folder ASC
        LIMIT " . (int) (WS_AI_POST_PAGES_FOLDERS_MAX * 2));

    $homes = array();
    $seen = array();

    foreach ((array) $rows as $row) {
        $folder = (int) $row['page_folder'];

        if (isset($seen[$folder]) || (count($homes) >= (int) $max) || (count($seen) >= WS_AI_POST_PAGES_FOLDERS_MAX)) {
            continue;
        }

        $seen[$folder] = true;

        if (!pg_folder_edit_access($folder, $viewer['id'], $viewer['role']) || pg_folder_hidden($folder, $viewer)) {
            continue;
        }

        $home = ws_ai_post_pages_folder_home($folder, (string) $row['folder_name']);

        if ($home !== null) {
            $homes[(int) $home['home']] = $home;
        }
    }

    return $homes;
}

/**
 * One folder as a home, or null: its newest WS_AI_POST_PAGES_READ_MAX
 * pages of a visual design read, each an article or not.
 *
 * @param int    $folder
 * @param string $name
 * @return array|null
 */
function ws_ai_post_pages_folder_home($folder, $name)
{
    ws_assist_pn_load();

    $rows = db_items("SELECT page_id FROM page
        WHERE page_folder = '" . (int) $folder . "' AND page_home <> 'yes' AND " . pg_page_visual_design_sql('page.') . "
        ORDER BY page_timestamp DESC, page_id DESC
        LIMIT " . (int) WS_AI_POST_PAGES_READ_MAX);

    $pages = array();
    $read = array();

    foreach ((array) $rows as $row) {
        $page = pg_design_ai_page((int) $row['page_id']);

        if (!is_array($page)) {
            continue;
        }

        $places = ws_assist_pn_places(pg_design_ai_tree($page['tree_json']));
        $read[(int) $page['page_id']] = array('page' => $page, 'places' => $places);
        $pages[] = array('id' => (int) $page['page_id'], 'style' => (int) $page['style_id'], 'time' => (int) $page['page_timestamp'], 'article' => (ws_ai_post_pages_body_key($places) !== ''));
    }

    $found = ws_ai_post_pages_home_of($pages);

    if ($found === null) {
        return null;
    }

    // Every live page of the design in the folder, beyond the ones read.
    $found['posts'] = max($found['posts'], (int) db_value("SELECT COUNT(*) FROM page WHERE page_folder = '" . (int) $folder . "' AND page_home <> 'yes' AND page_style = '" . (int) $found['style'] . "'"));
    $template = $read[$found['template']];
    $fields = ws_ai_post_pages_fields();
    $home = ws_ai_posts_home_present(array('page_id' => ws_ai_post_pages_home_id($folder), 'name' => $name, 'posts' => $found['posts']), 'page', 'page', $fields);

    $home['folder'] = (int) $folder;
    $home['template'] = (int) $found['template'];
    $home['ids'] = $found['ids'];
    $home['__fields'] = $fields;
    $home['__read'] = $read;
    $home['__places'] = $template['places'];
    $home['__body_key'] = ws_ai_post_pages_body_key($template['places']);
    $home['__title_keys'] = ws_ai_post_pages_title_keys($template['places'], (string) $template['page']['page_title'], pg_design_ai_tree($template['page']['tree_json']));

    return $home;
}

/**
 * The newest article pages of a home as read_posts gives a post: the
 * title, the body's shape, the address.
 *
 * @param array $home
 * @param int   $count
 * @return array[] ws_ai_posts_post_present()
 */
function ws_ai_post_pages_read($home, $count)
{
    $posts = array();

    foreach (array_slice((array) $home['ids'], 0, (int) $count) as $id) {
        $one = $home['__read'][(int) $id] ?? null;

        if (!is_array($one)) {
            continue;
        }

        $key = ws_ai_post_pages_body_key($one['places']);
        $posts[] = ws_ai_posts_post_present(array(
            'id'           => (int) $id,
            'submitted_at' => date('c', (int) $one['page']['page_timestamp']),
            'url'          => OUTPUT_PATH . encode_url_path((string) $one['page']['page_name']),
            'values'       => array(
                array('name' => 'title', 'value' => (string) $one['page']['page_title']),
                array('name' => 'body', 'value' => (string) ($one['places'][$key] ?? '')),
            ),
        ), $home['__fields']);
    }

    return $posts;
}

/**
 * The new page change an article makes in a home, checked: what
 * ws_ai_post_pages_write() refuses before it writes.
 *
 * @param array $viewer ws_viewer()
 * @param array $home   ws_ai_post_pages_homes() entry
 * @param mixed $values title, body, description
 * @return array error ('' when it may be written), values, removed
 */
function ws_ai_post_pages_check($viewer, $home, $values)
{
    if ((string) ($home['__body_key'] ?? '') === '') {
        return array('error' => 'This home\'s newest article has no body to copy.');
    }

    $made = ws_ai_post_pages_change($home, $values);

    if (!empty($made['error'])) {
        return $made;
    }

    return array('error' => ws_change_check($viewer, 'page_new', 'create', null, $made['values'])) + $made;
}

/**
 * Writes an article as a draft page in a home, as the reader, through the
 * new page change: ws_change_check(), then ws_change_write(). With $live the
 * draft is then put on the site by the change that publishes one; a draft
 * that could not be published stays a draft, publish_error saying why.
 *
 * @param array $viewer ws_viewer()
 * @param array $home   ws_ai_post_pages_homes() entry
 * @param mixed $values title, body, description
 * @param bool  $live
 * @return array ws_ai_posts_write(), with publish_error
 */
function ws_ai_post_pages_write($viewer, $home, $values, $live = false)
{
    $fail = function ($error) {
        return array('error' => $error, 'why' => $error, 'unsure' => false);
    };

    $made = ws_ai_post_pages_check($viewer, $home, $values);

    if ($made['error'] !== '') {
        return $fail($made['error']);
    }

    $done = ws_change_write($viewer, 'page_new', 'create', null, $made['values']);

    if (empty($done['ok'])) {
        return $fail((string) ($done['error'] ?? 'The draft was not written.'));
    }

    $publish_error = $live ? ws_ai_post_pages_publish($viewer, (int) $done['id']) : '';
    $shown = $live && ($publish_error === '');

    if (!function_exists('pg_page_edit_url')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
    }

    $page = pg_page_edit_row((int) $done['id']);

    return array(
        'post'    => array(
            'id'    => (int) $done['id'],
            'title' => (string) $made['values']['title'],
            'home'  => (string) $home['name'],
            'url'   => is_array($page) ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_page_edit_url($page) : '',
        ),
        'visible'       => $shown,
        'removed'       => $made['removed'],
        'panel'         => is_array($page) ? URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/' . pg_page_edit_url($page) : '',
        'address'       => $shown ? URL_SCHEME . HOSTNAME_SETTING . PATH . encode_url_path((string) db_value("SELECT page_name FROM page WHERE page_id = '" . (int) $done['id'] . "'")) : '',
        'publish_error' => $publish_error,
    );
}

/**
 * Puts a draft article page on the site, as the viewer: the page_publish
 * change, its right, its check, then its write.
 *
 * @param array $viewer
 * @param int   $page_id
 * @return string '' when it is on the site, else why not
 */
function ws_ai_post_pages_publish($viewer, $page_id)
{
    $record = ws_change_record('page_publish', (int) $page_id);
    $values = array('published' => true);

    if (!is_array($record)) {
        return lang('The draft could not be published.');
    }

    if (!ws_change_allowed($viewer, 'page_publish', (int) $page_id)) {
        return lang('You may not publish pages there.');
    }

    $refusal = ws_change_check($viewer, 'page_publish', 'update', $record, $values);

    if ($refusal !== '') {
        return $refusal;
    }

    $done = ws_change_write($viewer, 'page_publish', 'update', $record, $values);

    return empty($done['ok']) ? ((string) ($done['error'] ?? '') ?: lang('The draft could not be published.')) : '';
}
