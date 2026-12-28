<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The advanced site search over search_items, shared by the search widget
 * (_pg_sw_search_collect()) and the legacy Search Results page
 * (get_search_results.php): what a visitor's words become in
 * MATCH ... AGAINST, which items a search may still return, and the request
 * for a fresh index after a design template is installed.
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
 * The system widgets that keep a page built in the visual editor from being
 * a search item itself: the widget standing in for each legacy page type the
 * index leaves out ($index_types, pg_render_pass_scope('index')['types']: a
 * checkout step, an order or event view, the e-mail preferences and set
 * password pages), the error page, and the detail widgets that show a record
 * or a product only through the address (form_item_view, catalog_item_view).
 * Drawn without a record or a product such a page shows its not-found state:
 * the bare product page was found as "Product not found" (#9053). The records
 * and the products are items under their own addresses. sitemap.xml leaves
 * the same pages out (pg_sitemap_unlisted_widget_types()).
 *
 * @param string[] $index_types the legacy page types the index draws
 * @return string[]
 */
function pg_search_index_skipped_widget_types($index_types)
{
    return pg_sitemap_unlisted_widget_types(pg_sw_page_type_widgets(), $index_types);
}

/**
 * A visitor's search text as a valid fulltext string, so no input reaches
 * MySQL's boolean parser as a syntax error (a lone "*" or "+*" did and ended
 * the page with "Query failed."). Pure.
 *
 * - A word keeps a leading + or - and one trailing * ("+foo", "-bar",
 *   "foo*"); other operators (< > ( ) ~ @ and inner *) are dropped.
 * - A word with an inner joining character ("multi-recipient", "v2.1",
 *   "Pinegrap'in") and a quoted phrase are searched as an exact phrase, in
 *   double quotes (a wildcard is dropped there).
 * - A single plain word is quoted too, as the search always did, so it is a
 *   boolean exact-phrase search.
 * - A word or phrase with i, I, ı or İ is searched in each of its readings
 *   (pg_search_i_variants()): the index's utf8mb4_unicode_ci folds I and İ
 *   to i but keeps ı apart, so "KAHVALTI" and "kahvalti" found no
 *   "kahvaltı". With an operator the readings are grouped: "+(a b)".
 * - Anything without a letter or a digit is dropped; '' when nothing is left.
 *
 * @param string $query
 * @return string
 */
function pg_search_boolean_terms($query)
{
    $query = (string) $query;
    if (preg_match_all('/([+\-]?)"([^"]*)"|(\S+)/u', $query, $matches, PREG_SET_ORDER) === false) {
        return '';
    }
    // Each term: array(prefix, text, wildcard, phrase).
    $terms = array();
    foreach ($matches as $m) {
        if (isset($m[3]) && $m[3] !== '') {
            $chunk = $m[3];
            $prefix = '';
            if (preg_match('/^[+\-~<>(]+/u', $chunk, $lead)) {
                $chunk = (string) substr($chunk, strlen($lead[0]));
                $first = strpbrk($lead[0], '+-');
                if ($first !== false) $prefix = $first[0];
            }
            $wild = '';
            if (preg_match('/\*+\)*$/u', $chunk, $tail)) {
                $chunk = (string) substr($chunk, 0, -strlen($tail[0]));
                $wild = '*';
            }
            $core = _pg_search_phrase_text($chunk);
            if ($core === '') continue;
            if (preg_match('/^[\p{L}\p{N}_]+$/u', $core)) {
                $terms[] = array($prefix, $core, $wild, false);
            } else {
                $terms[] = array($prefix, $core, '', true);
            }
        } else {
            $core = _pg_search_phrase_text($m[2]);
            if ($core === '') continue;
            $terms[] = array($m[1], $core, '', true);
        }
    }
    if (count($terms) === 1 && $terms[0][0] === '' && $terms[0][2] === '') {
        $terms[0][3] = true;
    }
    $out = array();
    foreach ($terms as $term) {
        list($prefix, $core, $wild, $phrase) = $term;
        $readings = array();
        foreach (pg_search_i_variants($core) as $variant) {
            $readings[] = $phrase ? '"' . $variant . '"' : $variant . $wild;
        }
        if (count($readings) > 1 && $prefix !== '') {
            $out[] = $prefix . '(' . implode(' ', $readings) . ')';
        } else {
            $out[] = $prefix . implode(' ', $readings);
        }
    }
    return implode(' ', $out);
}

/**
 * Every reading of a search word's i letters, the word as typed first:
 * i, I, ı and İ are one letter to a Turkish reader, typed without a Turkish
 * keyboard or in capitals. A word with such a letter is lower cased, I read
 * as ı and İ as i; with up to two of them each mix of i and ı is given,
 * past that the typed reading, all i and all ı. A word without one comes
 * back alone and unchanged. Pure.
 *
 * @param string $word
 * @return string[]
 */
function pg_search_i_variants($word)
{
    $word = (string) $word;
    if (!preg_match('/[iIıİ]/u', $word)) return array($word);
    // A dot written as U+0307 belongs to the letter before it.
    $word = str_replace(array("I\u{307}", "i\u{307}"), array('İ', 'i'), $word);
    $word = mb_strtolower(str_replace(array('İ', 'I'), array('i', 'ı'), $word), 'UTF-8');
    $letters = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($letters)) return array($word);
    $at = array();
    foreach ($letters as $n => $letter) {
        if ($letter === 'i' || $letter === 'ı') $at[] = $n;
    }
    $variants = array();
    if (count($at) <= 2) {
        for ($mask = 0; $mask < (1 << count($at)); $mask++) {
            $copy = $letters;
            foreach ($at as $bit => $n) {
                if ($mask & (1 << $bit)) $copy[$n] = ($copy[$n] === 'i') ? 'ı' : 'i';
            }
            $variants[] = implode('', $copy);
        }
    } else {
        $variants[] = $word;
        $variants[] = str_replace('ı', 'i', $word);
        $variants[] = str_replace('i', 'ı', $word);
    }
    return array_values(array_unique($variants));
}

/**
 * The text of a phrase without boolean operators, its spaces collapsed; ''
 * when it holds no letter or digit.
 *
 * @param string $text
 * @return string
 */
function _pg_search_phrase_text($text)
{
    $text = preg_replace('/[*"()<>~@+]+/u', ' ', (string) $text);
    $text = trim((string) preg_replace('/\s+/u', ' ', (string) $text));
    // A joining character at either end joins nothing.
    $text = trim($text, " -.'_");
    if ($text === '' || !preg_match('/[\p{L}\p{N}]/u', $text)) return '';
    return $text;
}

/**
 * Whether a pg_search_boolean_terms() string needs IN BOOLEAN MODE (quotes,
 * a required or excluded word, a wildcard). Without them it is searched in
 * natural language mode, as before. Pure.
 *
 * @param string $terms
 * @return bool
 */
function pg_search_needs_boolean_mode($terms)
{
    return strpbrk((string) $terms, '"+-*') !== false;
}

/**
 * The words of a pg_search_boolean_terms() string for the relevance score,
 * which is computed in natural language mode. Pure.
 *
 * @param string $terms
 * @return string
 */
function pg_search_score_terms($terms)
{
    $text = str_replace(array('"', '*', '(', ')'), '', (string) $terms);
    return trim((string) preg_replace('/(^|\s)[+\-]/u', '$1', $text));
}

/**
 * What a visitor's text becomes over search_items: the condition and the
 * score of the featured items (their keywords) and of the other results
 * (their text), as SQL with ? placeholders and the values of each, those of
 * the score first. null when nothing searchable is left, then no query runs.
 *
 * A text in a script without blanks, or a Korean one, is looked for with
 * LIKE (pg_search_unspaced_match()): the fulltext index holds the run
 * between two blanks as one word, so "京都" found no page that says
 * "京都旅行の案内". Any other text is a fulltext search. Pure.
 *
 * @param string $query
 * @return array|null featured_score, featured_where, featured_params, score,
 *                    where, params
 */
function pg_search_index_match($query)
{
    if (pg_text_unspaced($query)) return pg_search_unspaced_match($query);
    // Boolean operators a word does not carry are dropped, so no input is a
    // syntax error. The score is a natural language search even for a boolean
    // one, whose own relevance is poor.
    $filter = pg_search_boolean_terms($query);
    if ($filter === '') return null;
    $score = pg_search_score_terms($filter);
    $mode = pg_search_needs_boolean_mode($filter) ? ' IN BOOLEAN MODE' : '';
    return array(
        'featured_score' => 'MATCH(keywords) AGAINST (?)',
        'featured_where' => 'MATCH(keywords) AGAINST(?' . $mode . ')',
        'featured_params' => array($score, $filter),
        'score' => '((3 * (MATCH(title) AGAINST (?))) + (2 * (MATCH(description) AGAINST (?))) + (1 * (MATCH(content) AGAINST (?))))',
        'where' => 'MATCH(content) AGAINST(?' . $mode . ')',
        'params' => array($score, $score, $score, $filter),
    );
}

/**
 * SQL conditions (each starting with " AND ") that keep a search_items row
 * only while what it points to can still be opened: its page exists, sits in
 * a folder that exists, is not archived and is not in the Recycle Bin, and
 * is still in the site search; an item without a page (a file) is not in a
 * binned folder, and there is a file of its name (the row's title) in its
 * folder, which is not archived. A comment's or a form's upload is never
 * found: the folder says nothing of who may open it. The index is rebuilt once a day, so a page binned or
 * removed after a run was still found, with a link that answered 404, and a
 * page taken out of the site search was listed until then: the hourly delta
 * pass reads only searchable pages.
 *
 * A page taken off the site into the Drafts folder (by hand or at its
 * scheduled time) keeps the row the index wrote under its public folder
 * until the next delta run, up to an hour: the visitor's folder fence reads
 * the row's folder, so the page's title and text were still listed. A row
 * of a page now in the Drafts folder counts only when it was indexed there.
 * Pure when $draft_folder_id is given; null reads the Drafts folder
 * (pg_page_draft_folder_id()).
 *
 * @param int[]    $binned_folder_ids pg_recycle_bin_folder_ids()
 * @param int|null $draft_folder_id   0 for none
 * @return string
 */
function pg_search_items_live_sql(array $binned_folder_ids, $draft_folder_id = null)
{
    $ids = array();
    foreach ($binned_folder_ids as $id) {
        if ((int) $id > 0) $ids[(int) $id] = (int) $id;
    }
    if ($draft_folder_id === null) {
        $draft_folder_id = function_exists('pg_page_draft_folder_id') ? pg_page_draft_folder_id() : 0;
    }
    $draft_folder_id = (int) $draft_folder_id;
    $not_binned = $ids ? " AND page.page_folder NOT IN (" . implode(',', $ids) . ")" : '';
    $not_drafted = ($draft_folder_id > 0)
        ? " AND (page.page_folder <> '$draft_folder_id' OR search_items.folder_id = '$draft_folder_id')" : '';
    $sql = " AND (search_items.page_id = 0 OR EXISTS (SELECT 1 FROM page"
         . " INNER JOIN folder ON folder.folder_id = page.page_folder"
         . " WHERE page.page_id = search_items.page_id AND page.page_search = '1'"
         . " AND folder.folder_archived = '0'" . $not_binned . $not_drafted . "))"
         . " AND (search_items.page_id <> 0 OR EXISTS (SELECT 1 FROM files"
         . " INNER JOIN folder ON folder.folder_id = files.folder"
         . " WHERE files.name = search_items.title AND files.folder = search_items.folder_id"
         . " AND files.design = '0' AND files.attachment = '0' AND folder.folder_archived = '0'))";
    if ($ids) {
        $sql .= " AND search_items.folder_id NOT IN (" . implode(',', $ids) . ")";
    }
    return $sql;
}

/**
 * The files the hourly run reads again: those whose row (its title is the
 * file's name) names another folder than the one the file lies in now, or is
 * no newer than the file's last change. The file is read and its row written
 * whole, as another file may have taken the name since. Pure.
 *
 * @return string
 */
function pg_search_index_changed_files_sql()
{
    return "SELECT DISTINCT files.id, files.name, files.folder AS folder_id, files.attachment, files.description, files.type, files.size"
        . " FROM search_items INNER JOIN files ON files.name = search_items.title"
        . " INNER JOIN folder ON folder.folder_id = files.folder"
        . " WHERE search_items.page_id = 0"
        . " AND (search_items.folder_id <> files.folder OR search_items.timestamp <= files.timestamp)"
        . " AND files.design = '0' AND files.attachment = '0' AND folder.folder_archived = '0'"
        . " ORDER BY files.id ASC";
}

/**
 * Take out of the index the rows of files whose folder alone does not say who
 * may open them (pg_files_beyond_folder()). A search asks the file gate as well
 * (pg_search_items_files_open()). Every run starts with it, so a row
 * from before this rule, or of a file that became one since, goes within the
 * hour.
 *
 * @return int rows taken out
 */
function pg_search_index_drop_beyond()
{
    $after = 0;
    $dropped = 0;

    do {
        $rows = db_items(
            "SELECT search_items.id AS item_id, files.id, files.name, files.folder AS folder_id, files.attachment
            FROM search_items INNER JOIN files ON files.name = search_items.title
            WHERE search_items.page_id = 0 AND search_items.id > '" . $after . "'
            ORDER BY search_items.id ASC
            LIMIT 500");
        $rows = is_array($rows) ? $rows : array();
        $beyond = pg_files_beyond_folder($rows);
        $items = array();

        foreach ($rows as $row) {
            $after = (int) $row['item_id'];

            if (isset($beyond[(int) $row['id']])) {
                $items[] = (int) $row['item_id'];
            }
        }

        if ($items) {
            db("DELETE FROM search_items WHERE id IN (" . implode(',', $items) . ")");
            $dropped += count($items);
        }
    } while (count($rows) === 500);

    return $dropped;
}

/**
 * Keep the row of a file this run could not read, as pg_search_index_keep_item()
 * does; a row written for another folder than the file's goes instead.
 *
 * @param string $url       the item's address, as stored
 * @param int    $folder_id the file's folder now
 * @param int    $timestamp the run's timestamp
 */
function pg_search_index_keep_file($url, $folder_id, $timestamp)
{
    db("DELETE FROM search_items WHERE url = '" . e((string) $url) . "' AND folder_id <> '" . (int) $folder_id . "'");
    pg_search_index_keep_item($url, $timestamp);
}

/**
 * The page or file name a link's address leads to, in small letters: its last
 * part, without the place in the document ("#page=4") or the query behind it.
 * Pure.
 *
 * @param string $href as the page's markup holds it
 * @return string
 */
function pg_search_linked_item_name($href)
{
    $address = html_entity_decode(trim((string) $href), ENT_QUOTES, 'UTF-8');
    $address = (string) substr($address, 0, strcspn($address, '?#'));
    $slash = strrpos($address, '/');

    return mb_strtolower(rawurldecode(trim(($slash === false) ? $address : (string) substr($address, $slash + 1))));
}

/**
 * The search text a visitor sent: trimmed, '' for anything not a string (a
 * list sent as ?query[]=), at most $max characters, as the highlight script
 * and the search rollup read it. Pure.
 *
 * @param mixed $raw
 * @param int   $max
 * @return string
 */
function pg_search_query_text($raw, $max = 100)
{
    if (!is_string($raw)) return '';
    // The full-width blank a Japanese input method types is one.
    $text = trim(str_replace("\u{3000}", ' ', $raw));
    if (mb_strlen($text, 'UTF-8') > $max) $text = rtrim(mb_substr($text, 0, $max, 'UTF-8'));
    return $text;
}

/**
 * How many results the legacy Search Results page found: featured and
 * catalog items, then the pages of a simple search ($pages, page id =>
 * matches) or the rows of an advanced one ($results). Pure.
 *
 * @param string $search_type SEARCH_TYPE
 * @param array  $featured
 * @param array  $catalog
 * @param array  $pages
 * @param array  $results
 * @return int
 */
function pg_search_legacy_result_count($search_type, array $featured, array $catalog, array $pages, array $results)
{
    return count($featured) + count($catalog) + count(($search_type === 'simple') ? $pages : $results);
}

/**
 * What a search_items row points to: 'file' (no page), 'page' (the page's own
 * address) or 'record' (an address the page shows: a form record by ?r= or
 * its pretty address, an event by ?id=). Pure.
 *
 * @param array $item url, page_id and page_name (null: the page is gone)
 * @return string
 */
function pg_search_item_type(array $item)
{
    if (empty($item['page_id'])) return 'file';
    if (!isset($item['page_name'])) return 'page';
    return ((string) $item['url'] === encode_url_path((string) $item['page_name'])) ? 'page' : 'record';
}

/**
 * Rows of a fulltext query over search_items; an empty array when the query
 * fails, so a search MySQL refuses lists no results instead of ending the
 * page with the database error.
 *
 * @param string $sql    with ? placeholders (db_q())
 * @param array  $params
 * @return array
 */
function pg_search_fulltext_items($sql, array $params)
{
    $result = db_q($sql, $params);
    if (!($result instanceof mysqli_result)) {
        if ($result === false) error_log('Pinegrap: site search query failed: ' . (isset(db::$con) && db::$con ? mysqli_error(db::$con) : ''));
        return array();
    }
    $items = array();
    while ($row = mysqli_fetch_assoc($result)) $items[] = $row;
    mysqli_free_result($result);
    return pg_search_items_open($items);
}

/**
 * The record a search_items row's address names below its page: array('code'
 * => reference code) for ?r=, array('name' => address name) for
 * <page>/<name>, null for any other address (the page itself, an event, a
 * file). Pure.
 *
 * @param string $url       search_items.url
 * @param string $page_name the name of the row's page
 * @return array|null
 */
function pg_search_item_record($url, $page_name)
{
    $url = (string) $url;
    $code = pg_search_index_record_code($url);
    if ($code !== '') return array('code' => $code);
    $base = encode_url_path((string) $page_name) . '/';
    if ((string) $page_name === '' || strpos($url, $base) !== 0) return null;
    $name = (string) substr($url, strlen($base));
    if ($name === '' || strpbrk($name, '/?#') !== false) return null;
    return array('name' => mb_strtolower(rawurldecode($name), 'UTF-8'));
}

/**
 * The rows of a search whose record can still be opened: a row naming a
 * record of a page in $open stays only when that record is listed there.
 * Rows of other pages stay. Pure.
 *
 * @param array $items   search_items rows with 'url' and 'page_id'
 * @param array $names   page id => page name
 * @param array $open    page id => array('codes' => code => true,
 *                       'names' => address name => true)
 * @return array
 */
function pg_search_items_keep_open(array $items, array $names, array $open)
{
    $out = array();
    foreach ($items as $item) {
        $page_id = isset($item['page_id']) ? (int) $item['page_id'] : 0;
        if (isset($open[$page_id], $names[$page_id])) {
            $record = pg_search_item_record(isset($item['url']) ? $item['url'] : '', $names[$page_id]);
            if (isset($record['code']) && !isset($open[$page_id]['codes'][$record['code']])) continue;
            if (isset($record['name']) && !isset($open[$page_id]['names'][$record['name']])) continue;
        }
        $out[] = $item;
    }
    return $out;
}

/**
 * The record views of a page built in the visual editor: form page id =>
 * the view's settings, the first view of each form.
 *
 * @param int $page_id
 * @return array
 */
function pg_search_page_record_views($page_id)
{
    $views = array();
    foreach (pg_sw_page_widgets($page_id) as $widget) {
        if (!isset($widget['cfg']['regionType']) || $widget['cfg']['regionType'] !== 'form_item_view') continue;
        $form_page_id = pg_sw_form_widget_form_page_id($widget['cfg']);
        if ($form_page_id > 0 && !isset($views[$form_page_id])) $views[$form_page_id] = $widget['cfg'];
    }
    return $views;
}

/**
 * The rows of a search without the files the request's visitor may not open,
 * by the rule of the place a file lies in (pg_files_open()): the search's
 * folder fence knows only the folders. All files are asked in one question.
 * What the folder's own access refuses is left to that fence, which lists a
 * member's or a guest's page and file so the visitor can sign in to it. A row
 * that no file has the name of goes.
 *
 * @param array $items search_items rows with 'page_id' and 'title'
 * @return array
 */
function pg_search_items_files_open(array $items)
{
    $names = array();

    foreach ($items as $item) {
        if (empty($item['page_id'])) {
            $names[(string) $item['title']] = "'" . e((string) $item['title']) . "'";
        }
    }

    if (!$names) {
        return $items;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_open.php');

    $files = db_items("SELECT id, name, folder AS folder_id, attachment FROM files WHERE name IN (" . implode(',', $names) . ") AND design = '0' AND attachment = '0'");
    $files = is_array($files) ? $files : array();
    $answers = pg_files_open($files);
    $by_folder = array('private', 'private_ended', 'guest', 'registration', 'membership', 'membership_none', 'membership_ended');
    $open = array();

    // Files of one name: the row stays only when none of them is refused.
    foreach ($files as $file) {
        $answer = $answers[(int) $file['id']];
        $name = mb_strtolower((string) $file['name'], 'UTF-8');
        $open[$name] = ($open[$name] ?? true) && ($answer['open'] || in_array($answer['reason'], $by_folder, true));
    }

    return array_values(array_filter($items, function ($item) use ($open) {
        return !empty($item['page_id']) || !empty($open[mb_strtolower((string) $item['title'], 'UTF-8')]);
    }));
}

/**
 * The rows of a search without the records deleted, taken off the site or
 * filtered out of their record page since the index was built: the index
 * lets them go only with its next full pass, a day later at most, and until
 * then the row led to "not found". Read for the pages built in the visual
 * editor whose record view names the records, one query a view; an earlier
 * address name still counts, as its address answers with a redirect.
 *
 * @param array $items search_items rows
 * @return array
 */
function pg_search_items_open(array $items)
{
    $items = pg_search_items_files_open($items);
    $page_ids = array();
    foreach ($items as $item) {
        if (!empty($item['page_id'])) $page_ids[(int) $item['page_id']] = (int) $item['page_id'];
    }
    if (!$page_ids || !function_exists('pg_sw_page_widgets')) return $items;

    $names = array();
    foreach (db_items("SELECT page_id, page_name FROM page WHERE page_type = 'standard' AND page_id IN (" . implode(',', $page_ids) . ")") as $page) {
        $names[(int) $page['page_id']] = (string) $page['page_name'];
    }

    $asked = array();
    foreach ($items as $item) {
        $page_id = isset($item['page_id']) ? (int) $item['page_id'] : 0;
        $record = isset($names[$page_id]) ? pg_search_item_record($item['url'], $names[$page_id]) : null;
        if (isset($record['code'])) $asked[$page_id]['codes'][$record['code']] = "'" . e($record['code']) . "'";
        if (isset($record['name'])) $asked[$page_id]['names'][$record['name']] = "'" . e($record['name']) . "'";
    }

    $open = array();
    foreach ($asked as $page_id => $wanted) {
        foreach (pg_search_page_record_views($page_id) as $form_page_id => $view_cfg) {
            if (!isset($open[$page_id])) $open[$page_id] = array('codes' => array(), 'names' => array());

            $filter = pg_sw_record_filter_clause($form_page_id, pg_sw_record_view_filters($view_cfg), $page_id, true);
            $where = "forms.page_id = '" . (int) $form_page_id . "' AND forms.complete = 1";
            $match = array();
            if (!empty($wanted['codes'])) $match[] = 'forms.reference_code IN (' . implode(',', $wanted['codes']) . ')';
            if (!empty($wanted['names'])) $match[] = 'forms.address_name IN (' . implode(',', $wanted['names']) . ')';
            foreach (db_items("SELECT forms.reference_code, forms.address_name FROM forms " . $filter['join'] . "
                WHERE $where AND (" . implode(' OR ', $match) . ')' . $filter['where']) as $row) {
                $open[$page_id]['codes'][(string) $row['reference_code']] = true;
                $open[$page_id]['names'][mb_strtolower((string) $row['address_name'], 'UTF-8')] = true;
            }
            if (!empty($wanted['names']) && function_exists('pg_record_old_address_ready') && pg_record_old_address_ready()) {
                foreach (db_items("SELECT form_old_address.address_name FROM form_old_address
                    INNER JOIN forms ON forms.id = form_old_address.form_id AND forms.page_id = form_old_address.page_id " . $filter['join'] . "
                    WHERE $where AND form_old_address.address_name IN (" . implode(',', $wanted['names']) . ')' . $filter['where']) as $row) {
                    $open[$page_id]['names'][mb_strtolower((string) $row['address_name'], 'UTF-8')] = true;
                }
            }
        }
    }

    return $open ? pg_search_items_keep_open($items, $names, $open) : $items;
}

/**
 * How long a search index run that the dispatcher did not start holds the
 * job's lock: a panel window request works within its budget and takes the
 * catalogue's lock (null); a command-line run does the whole pass in one
 * process and holds the job for up to four hours. Pure.
 *
 * @param bool $web The run answers an HTTP request.
 * @return int|null Seconds, or null for the catalogue's lock.
 */
function pg_search_index_claim_seconds($web)
{
    return $web ? null : 14400;
}

/**
 * Whether a search index run asked for over HTTP from the panel may start: a
 * POST carrying the session's form token. A GET, or a POST without the
 * token, is what a cross-site link or form sends, and would start a crawl in
 * a manager's session. Pure.
 *
 * @param mixed $method        The request method.
 * @param mixed $posted_token  The token field of the POST body.
 * @param mixed $session_token The token kept in the session.
 * @return bool
 */
function pg_search_index_web_request_valid($method, $posted_token, $session_token)
{
    if (!is_string($method) || (strtoupper($method) !== 'POST')) {
        return false;
    }

    if (!is_string($posted_token) || !is_string($session_token) || ($session_token === '')) {
        return false;
    }

    return hash_equals($session_token, $posted_token);
}

/**
 * The closing sweep of a search index run: every row older than the run's
 * start goes. Older, not different: a run started later has rewritten its
 * rows with its own, newer time, and an earlier run that ends first must
 * leave them (before, the first run to finish deleted them all). Pure.
 *
 * @param int $timestamp The run's start time.
 * @return string
 */
function pg_search_index_sweep_sql($timestamp)
{
    return "DELETE FROM search_items WHERE timestamp < '" . (int) $timestamp . "'";
}

/**
 * Make the search index job due now, so the next scheduled tick rebuilds the
 * index instead of the next day's run. It moves the job's last run back by
 * its interval, no further: the maintenance panel still reads it as having
 * run recently. Silent without the cron_runs table.
 *
 * @return bool true when the job was made due
 */
function pg_search_index_refresh_soon()
{
    if (!function_exists('pg_cron_jobs') || !pg_schema_has('cron_runs')) return false;
    $jobs = pg_cron_jobs();
    $interval = isset($jobs['update_search_index']['interval']) ? (int) $jobs['update_search_index']['interval'] : 86400;
    // The new pages have no rows yet, which a delta run leaves to the full
    // pass: the end of the last full pass moves back a day too, so the next
    // tick starts one (pg_search_index_full_due()).
    db_q(
        "UPDATE cron_runs SET last_run_at = LEAST(last_run_at, UNIX_TIMESTAMP() - 86400)
         WHERE job_name = 'update_search_index_done'",
        array());
    // Without a row the job has never run and is due already.
    return db_q(
        "UPDATE cron_runs SET last_run_at = LEAST(last_run_at, UNIX_TIMESTAMP() - ?)
         WHERE job_name = 'update_search_index'",
        array($interval)) !== false;
}

/**
 * Have the whole index written again from the next scheduled tick, a pass
 * under way included: it starts over.
 *
 * @return bool true when the job was made due
 */
function pg_search_index_rebuild_soon()
{
    pg_search_index_state_write(array('done' => true));

    return pg_search_index_refresh_soon();
}

/**
 * The text the search index stores for a drawn page: the page's own content,
 * so a word that appears only in the shared regions does not find every page
 * of the site. Pure.
 *
 * - The head, scripts, styles, comments, SVG and the cookie window
 *   (div#pg-cc) never count.
 * - With a <main>, only its content counts (a <header> inside it, which
 *   holds the page title in visual designs, stays).
 * - Without one, every <header>, <nav> and <footer> goes, except one inside
 *   an <article> or <section>, which belongs to that content.
 * - A link gives its text, never its address; an image gives nothing.
 * - Blocks are kept apart by a line break, spaces are folded and entities
 *   read.
 * - A tag name ends at a space, / or >, not at a word boundary: a custom
 *   element such as <main-banner> or <nav-menu> is not <main> or <nav>
 *   (\b matched before its hyphen and dropped the page's text).
 *
 * @param string $html the page as get_page_content() draws it
 * @return string
 */
function pg_search_index_text($html)
{
    $html = (string) $html;

    $html = _pg_search_index_replace('/<!--.*?-->/s', ' ', $html);
    $html = _pg_search_index_replace('/<(head|script|style|noscript|template|svg|title|textarea|select)(?=[\s\/>])[^>]*>.*?<\/\1\s*>/is', ' ', $html);
    $html = _pg_search_index_drop_consent($html);

    $main = _pg_search_index_main($html);
    if ($main !== null) {
        $html = $main;
    } else {
        $html = _pg_search_index_drop_regions($html, array('header', 'nav', 'footer'), array('article', 'section'));
    }

    $html = _pg_search_index_replace('/<\/?(?:p|div|br|hr|li|ul|ol|dl|dt|dd|h[1-6]|table|thead|tbody|tfoot|tr|td|th|caption|section|article|aside|header|footer|nav|main|blockquote|pre|figure|figcaption|address|details|summary|form|fieldset|legend|label|button|option)\b[^>]*>/i', "\n", $html);
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

    $text = str_replace("\xC2\xA0", ' ', $text);
    $text = _pg_search_index_replace('/[ \t\f\v\r]+/', ' ', $text);
    $text = _pg_search_index_replace('/ ?\n[ \n]*/', "\n", $text);

    return trim($text);
}

/**
 * preg_replace() that keeps the input when PCRE gives up (backtrack limit on
 * a very large page, invalid UTF-8) instead of returning null.
 *
 * @param string $pattern
 * @param string $replacement
 * @param string $subject
 * @return string
 */
function _pg_search_index_replace($pattern, $replacement, $subject)
{
    $result = preg_replace($pattern, $replacement, $subject);
    return ($result === null) ? $subject : $result;
}

/**
 * The offset just after the close tag that ends the element opened at
 * $start (same-named elements nested inside are counted); the end of the
 * text when it is never closed.
 *
 * @param string $html
 * @param string $name tag name, lower case
 * @param int $start offset of the element's "<"
 * @return int
 */
function _pg_search_index_element_end($html, $name, $start)
{
    $depth = 0;
    $offset = $start;
    while (preg_match('/<(\/?)' . $name . '(?=[\s\/>])[^>]*>/i', $html, $tag, PREG_OFFSET_CAPTURE, $offset)) {
        $depth += ($tag[1][0] === '/') ? -1 : 1;
        $offset = $tag[0][1] + strlen($tag[0][0]);
        if ($depth <= 0) {
            return $offset;
        }
    }

    return strlen($html);
}

/**
 * The inner HTML of every <main> that is not inside another one, joined; null
 * when the page has none.
 *
 * @param string $html
 * @return string|null
 */
function _pg_search_index_main($html)
{
    $parts = array();
    $offset = 0;
    while (preg_match('/<main(?=[\s\/>])[^>]*>/i', $html, $open, PREG_OFFSET_CAPTURE, $offset)) {
        $inner_start = $open[0][1] + strlen($open[0][0]);
        $end = _pg_search_index_element_end($html, 'main', $open[0][1]);
        $inner = substr($html, $inner_start, $end - $inner_start);
        $parts[] = (string) preg_replace('/<\/main\s*>$/i', '', $inner);
        $offset = $end;
    }

    return $parts ? implode("\n", $parts) : null;
}

/**
 * $html without the cookie window (div#pg-cc, pg_consent_notice_html()).
 *
 * @param string $html
 * @return string
 */
function _pg_search_index_drop_consent($html)
{
    while (preg_match('/<div(?=[\s\/>])[^>]*\bid\s*=\s*["\']?pg-cc["\'\s\/>]/i', $html, $match, PREG_OFFSET_CAPTURE)) {
        $at = $match[0][1];
        $html = substr($html, 0, $at) . ' ' . substr($html, _pg_search_index_element_end($html, 'div', $at));
    }

    return $html;
}

/**
 * $html without the $names elements, unless they sit inside one of the
 * $keep_inside elements.
 *
 * @param string $html
 * @param array $names tag names to drop, lower case
 * @param array $keep_inside tag names, lower case
 * @return string
 */
function _pg_search_index_drop_regions($html, array $names, array $keep_inside)
{
    $scan = '/<(\/?)(' . implode('|', array_merge($names, $keep_inside)) . ')(?=[\s\/>])[^>]*>/i';
    $depth = 0;
    $offset = 0;
    while (preg_match($scan, $html, $match, PREG_OFFSET_CAPTURE, $offset)) {
        $at = $match[0][1];
        $name = strtolower($match[2][0]);
        if (in_array($name, $keep_inside, true)) {
            $depth = max(0, $depth + (($match[1][0] === '/') ? -1 : 1));
            $offset = $at + strlen($match[0][0]);
        } elseif ($depth > 0 || $match[1][0] === '/') {
            $offset = $at + strlen($match[0][0]);
        } else {
            $html = substr($html, 0, $at) . ' ' . substr($html, _pg_search_index_element_end($html, $name, $at));
            $offset = $at + 1;
        }
    }

    return $html;
}

/**
 * One line naming an item that the search index run could not read, for
 * the run's Site Log line: "<kind> <page> (<reference code>): <message>",
 * the kind (already translated) and the reference code left out when empty
 * (a record list, a page, a file). The message is put on one line and cut to
 * $max characters (UTF-8 safe), so a long stack trace does not fill the log.
 * Pure.
 *
 * @param string $page_name page or file name
 * @param string $reference_code record reference code or event id; '' for none
 * @param string $message the error's message
 * @param int $max characters of the message kept
 * @param string $kind the item's kind ("Page", "Event", "File"); '' for none
 * @return string
 */
function pg_search_index_failure_note($page_name, $reference_code, $message, $max = 200, $kind = '')
{
    $message = trim(_pg_search_index_replace('/\s+/u', ' ', (string) $message));
    $max = max(1, (int) $max);

    if (preg_match('/^.{' . ($max + 1) . '}/su', $message) === 1) {
        $message = rtrim((string) preg_replace('/^(.{' . $max . '}).*$/su', '$1', $message)) . '...';
    } elseif ((preg_match('//u', $message) !== 1) && (strlen($message) > $max)) {
        // Not valid UTF-8: the pattern above cannot measure it.
        $message = substr($message, 0, $max) . '...';
    }

    $label = (string) $page_name;

    if ((string) $reference_code !== '') {
        $label .= ' (' . $reference_code . ')';
    }

    if ((string) $kind !== '') {
        $label = $kind . ' ' . $label;
    }

    return $label . ': ' . $message;
}

/**
 * Counts an item the search index run could not read and keeps its note
 * while fewer than $keep are kept, for the run's Site Log line. Pure.
 *
 * @param int $failures the run's count, raised by one
 * @param array $notes the run's notes
 * @param string $note pg_search_index_failure_note()
 * @param int $keep notes kept at most
 */
function pg_search_index_failed(&$failures, array &$notes, $note, $keep = 5)
{
    $failures++;

    if (count($notes) < $keep) {
        $notes[] = (string) $note;
    }
}

/**
 * Draws one page for the search index so that a bad page cannot end the
 * run: under pg_error_throws(true) a failed query throws instead of printing
 * an error screen and exiting, and any Throwable (an Error on PHP 8 too) is
 * caught. $_GET, the output buffer level (a PHP region that throws never
 * closes its buffer) and the flag are put back whatever happens.
 *
 * @param int $page_id
 * @param array $properties get_page_content()'s dynamic properties
 *                          (calendar_event_id, form_id)
 * @param callable $renderer get_page_content() unless a test passes its own
 * @return array 'content' => HTML, or null when the render failed;
 *               'error' => the failure's message, '' on success
 */
function pg_search_index_render($page_id, $properties = array(), $renderer = 'get_page_content')
{
    $saved_get = $_GET;
    $saved_error_throws = pg_error_throws();
    $saved_ob_level = ob_get_level();

    pg_error_throws(true);

    try {
        if ($renderer === 'get_page_content') {
            $content = get_page_content($page_id, '', '', 'preview', false, $properties);
        } else {
            $content = call_user_func($renderer, $page_id, $properties);
        }

        return array('content' => (string) $content, 'error' => '');
    } catch (Throwable $throwable) {
        return array('content' => null, 'error' => (string) $throwable->getMessage());
    } finally {
        while (ob_get_level() > $saved_ob_level) {
            ob_end_clean();
        }

        pg_error_throws($saved_error_throws);
        $_GET = $saved_get;
    }
}

/**
 * Keeps the search item of an address the run could not read: its timestamp
 * becomes the run's, so the sweep at the end spares it and the item keeps
 * its last indexed text until a later run reads it again. No row: nothing.
 *
 * @param string $url
 * @param int $timestamp the run's timestamp
 */
function pg_search_index_keep_item($url, $timestamp)
{
    db("UPDATE search_items SET timestamp = '" . (int) $timestamp . "' WHERE url = '" . e((string) $url) . "'");
}

/**
 * The bytes of a file for the old office readers, '' when the path is not a
 * readable file or holds nothing. fread() on a failed fopen() is a TypeError
 * on PHP 8, and on a length of 0 a ValueError.
 *
 * @param string $path
 * @return string
 */
function pg_search_index_file_bytes($path)
{
    $path = (string) $path;

    if (!is_file($path) || !is_readable($path)) {
        return '';
    }

    $size = (int) @filesize($path);

    if ($size <= 0) {
        return '';
    }

    $bytes = @file_get_contents($path, false, null, 0, $size);

    return is_string($bytes) ? $bytes : '';
}

/**
 * What a search index run that stopped before its end was doing, for its
 * Site Log line: "<stage>, <item>: <message> (<file>:<line>)". The error
 * part comes from error_get_last() and only for a fatal kind; a warning left
 * over from earlier in the run did not stop it. The message is on one line
 * and cut to 200 characters. Pure.
 *
 * @param string $stage pages, records, files ...
 * @param string $item the item last started, '' for none
 * @param array|null $error error_get_last()
 * @return string
 */
function pg_search_index_stop_note($stage, $item, $error)
{
    $note = (string) $stage;

    if ((string) $item !== '') {
        $note .= ', ' . $item;
    }

    $fatal = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;

    if (is_array($error) && isset($error['type']) && (((int) $error['type'] & $fatal) !== 0)) {
        $where = isset($error['file']) ? basename((string) $error['file']) . ':' . (isset($error['line']) ? (int) $error['line'] : 0) : '';
        $message = pg_search_index_failure_note('', '', isset($error['message']) ? $error['message'] : '');
        $note .= ': ' . substr($message, 2) . (($where !== '') ? ' (' . $where . ')' : '');
    }

    return $note;
}

/**
 * The stages of a search index pass, in order. Pure.
 *
 * @return string[]
 */
function pg_search_index_stages()
{
    // A page's calendar events and form records are read with the page, as
    // one item; the visual editor's records follow all pages, since the
    // page loop collects the lists they come from.
    return array('pages', 'designer', 'files', 'sweep');
}

/**
 * Where a search index pass stands, as read back from its cursor file: a
 * state that is missing, unreadable or names no known stage starts a new pass
 * at $now. Pure.
 *
 * The state: started (the pass's start time: every row it writes carries it
 * and the sweep removes the rows older than it), stage, after (the key of the
 * stage's last finished item, '' at its start), current (the item started and
 * not finished: a tick that ended inside it), part (the last finished part of
 * the current item: its checkpoint), paused (the tick ran out of time inside
 * the current item, after that part), dead_parts (the parts of the current
 * item a tick ended inside), skipped (notes of the items
 * skipped this pass), carry (what one stage hands the next: the linked names
 * the files stage reads, the record lists, the addresses already written),
 * done.
 *
 * @param mixed $state the decoded cursor file, or null
 * @param int   $now
 * @return array
 */
function pg_search_index_next($state, $now)
{
    if (!is_array($state) || !isset($state['stage'], $state['started'])
        || !in_array($state['stage'], pg_search_index_stages(), true)
        || ((int) $state['started'] <= 0) || !empty($state['done'])) {
        return array('started' => (int) $now, 'stage' => 'pages', 'after' => '', 'current' => '', 'part' => '', 'paused' => false, 'dead_parts' => array(), 'skipped' => array(), 'carry' => array(), 'done' => false);
    }

    return array(
        'started' => (int) $state['started'],
        'stage'   => (string) $state['stage'],
        'after'   => (string) ($state['after'] ?? ''),
        'current' => (string) ($state['current'] ?? ''),
        'part'    => (string) ($state['part'] ?? ''),
        'paused'  => !empty($state['paused']),
        'dead_parts' => array_values(array_map('strval', array_slice((array) ($state['dead_parts'] ?? array()), 0, 50))),
        'skipped' => array_values(array_slice((array) ($state['skipped'] ?? array()), 0, 50)),
        'carry'   => (isset($state['carry']) && is_array($state['carry'])) ? $state['carry'] : array(),
        'done'    => false,
    );
}

/**
 * A stage's name for the panel window.
 *
 * @param string $stage
 * @return string
 */
function pg_search_index_stage_label($stage)
{
    switch ((string) $stage) {
        case 'pages':
            return lang('pages');
        case 'designer':
            return lang('records');
        case 'files':
            return lang('files');
        default:
            return lang('removing old items');
    }
}

/**
 * Whether the next search index run starts a full pass: when none has
 * finished for a day. Between full passes a dispatched run only re-indexes
 * what changed since its row (the delta stage). Pure.
 *
 * @param int $last_done the end of the last full pass (the job's completion
 *                       marker), 0 for none
 * @param int $now
 * @param int $interval  seconds between full passes
 * @return bool
 */
function pg_search_index_full_due($last_done, $now, $interval = 86400)
{
    return ((int) $last_done <= 0) || (((int) $now - (int) $last_done) >= ((int) $interval - 300));
}

/**
 * The pages the delta stage re-indexes: those whose own row exists and is
 * older than the page's last change. A page with no row waits for the full
 * pass. Pure.
 *
 * @param array $pages [{id, url (its indexed address), page_timestamp}]
 * @param array $rows  url => the row's timestamp
 * @return int[]
 */
function pg_search_index_delta_pages($pages, $rows)
{
    $ids = array();

    foreach ((array) $pages as $page) {
        $url = (string) ($page['url'] ?? '');

        if (($url !== '') && isset($rows[$url]) && ((int) $page['page_timestamp'] > (int) $rows[$url])) {
            $ids[] = (int) $page['id'];
        }
    }

    return $ids;
}

/**
 * The records of one page indexed at their address names that the delta
 * stage re-indexes: each changed after its row was written, and each whose
 * row still stands at a name it had before. Pure.
 *
 * @param array $rows  address name => the row's timestamp
 * @param array $live  forms rows of today's names (reference_code,
 *                     address_name, last_modified_timestamp)
 * @param array $old   rows of earlier names (old_name, reference_code,
 *                     address_name: today's), newest first
 * @return array records (reference code => true), moved (earlier name =>
 *               array(reference_code, address_name))
 */
function pg_search_index_delta_named(array $rows, array $live, array $old)
{
    $out = array('records' => array(), 'moved' => array());
    $taken = array();

    foreach ($live as $form) {
        $name = mb_strtolower((string) $form['address_name'], 'UTF-8');
        $taken[$name] = true;

        if (isset($rows[$name]) && ((int) $form['last_modified_timestamp'] > (int) $rows[$name])) {
            $out['records'][(string) $form['reference_code']] = true;
        }
    }

    foreach ($old as $form) {
        $name = mb_strtolower((string) $form['old_name'], 'UTF-8');

        // A name another record has today is that record's row.
        if (!isset($rows[$name]) || isset($taken[$name]) || isset($out['moved'][$name])) {
            continue;
        }

        $out['records'][(string) $form['reference_code']] = true;
        $out['moved'][$name] = array('reference_code' => (string) $form['reference_code'], 'address_name' => (string) $form['address_name']);
    }

    return $out;
}

/**
 * The records indexed at their address names (/<page>/<name>) that changed
 * since their row, for the pages built in the visual editor. The row of a
 * renamed record moves to its address of today first, so the delta stage
 * writes that row and the record is not listed twice until the full pass.
 *
 * @return array reference code => true
 */
function pg_search_index_delta_named_targets()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search_rows.php');

    $pages = array();

    foreach (db_items(
        "SELECT search_items.url, search_items.timestamp, search_items.page_id, page.page_name
        FROM search_items
        INNER JOIN page ON (page.page_id = search_items.page_id) AND (page.page_type = 'standard')
        WHERE (search_items.url LIKE '%/%') AND (search_items.url NOT LIKE '%?%')") as $row) {
        $record = pg_search_item_record($row['url'], $row['page_name']);

        if (isset($record['name'])) {
            $pages[(int) $row['page_id']]['name'] = (string) $row['page_name'];
            $pages[(int) $row['page_id']]['rows'][$record['name']] = (int) $row['timestamp'];
            $pages[(int) $row['page_id']]['urls'][$record['name']] = (string) $row['url'];
        }
    }

    $codes = array();
    $old_ready = function_exists('pg_record_old_address_ready') && pg_record_old_address_ready();

    foreach ($pages as $page_id => $page) {
        $forms = array_keys(pg_search_page_record_views($page_id));

        if (!$forms) {
            continue;
        }

        $in_forms = "forms.page_id IN (" . implode(', ', array_map('intval', $forms)) . ") AND (forms.complete = 1)";

        foreach (array_chunk($page['rows'], 500, true) as $rows) {
            $names = array();

            foreach (array_keys($rows) as $name) {
                $names[] = "'" . e((string) $name) . "'";
            }

            $names = implode(', ', $names);
            $found = pg_search_index_delta_named(
                $rows,
                pg_search_rows_dated(db_items("SELECT reference_code, address_name, last_modified_timestamp FROM forms WHERE $in_forms AND (address_name IN ($names))"), pg_search_rows_changed()),
                $old_ready ? (array) db_items(
                    "SELECT form_old_address.address_name AS old_name, forms.reference_code, forms.address_name
                    FROM form_old_address
                    INNER JOIN forms ON (forms.id = form_old_address.form_id) AND (forms.page_id = form_old_address.page_id)
                    WHERE $in_forms AND (form_old_address.address_name IN ($names))
                    ORDER BY form_old_address.id DESC") : array());

            $codes += $found['records'];

            foreach ($found['moved'] as $name => $record) {
                $from = $page['urls'][$name];
                $to = pg_sw_search_index_record_url($page['name'], $record['reference_code'], $record['address_name'], true);

                if (($to === '') || ($to === $from)) {
                    continue;
                }

                if (db_value("SELECT COUNT(*) FROM search_items WHERE url = '" . e($to) . "'")) {
                    db("DELETE FROM search_items WHERE url = '" . e($from) . "'");
                } else {
                    db("UPDATE search_items SET url = '" . e($to) . "' WHERE url = '" . e($from) . "'");
                }
            }
        }
    }

    return $codes;
}

/**
 * The reference code a record's indexed address carries in ?r=, '' when it
 * carries none (a record at its address name:
 * pg_search_index_delta_named_targets()). Pure.
 *
 * @param string $url
 * @return string
 */
function pg_search_index_record_code($url)
{
    $query = (string) parse_url('/' . ltrim((string) $url, '/'), PHP_URL_QUERY);

    if ($query === '') {
        return '';
    }

    parse_str($query, $params);

    return (isset($params['r']) && is_string($params['r'])) ? trim($params['r']) : '';
}

/**
 * The records the delta stage re-indexes: reference code => true for each
 * record changed after its row was written. Pure.
 *
 * @param array $rows  url => the row's timestamp (rows of record addresses)
 * @param array $forms reference_code => forms.last_modified_timestamp
 * @return array
 */
function pg_search_index_delta_records($rows, $forms)
{
    $codes = array();

    foreach ((array) $rows as $url => $timestamp) {
        $code = pg_search_index_record_code($url);

        if (($code !== '') && isset($forms[$code]) && ((int) $forms[$code] > (int) $timestamp)) {
            $codes[$code] = true;
        }
    }

    return $codes;
}

/**
 * The record lists of the visual editor whose records every visitor can
 * open: a list on a searchable page of an open folder whose detail page,
 * open and searchable too, shows the list's collection to everyone. Each
 * list of a detail page with the same filters counts once. After them, one
 * entry a record page for the records only tree lists lead to
 * (pg_sw_tree_reach()).
 *
 * @param bool $ticked false also those of pages not ticked "Include in site
 *                     search", which the index does not hold
 * @return array[] page (page_id, page_name, page_title, page_folder: the
 *                 detail page), form (the collection's page id), list and
 *                 view (the two widgets' settings), ids (of a tree lists'
 *                 entry: its records)
 */
function pg_search_open_lists($ticked = true)
{
    $pages = array();
    $closed = pg_recycle_bin_folder_ids();
    $closed[] = pg_page_draft_folder_id();

    foreach ((array) db_items(
        "SELECT page.page_id, page.page_name, page.page_title, page.page_folder
        FROM page
        INNER JOIN folder ON page.page_folder = folder.folder_id
        WHERE (page.page_type = 'standard')" . ($ticked ? " AND (page.page_search = '1')" : '') . " AND (folder.folder_archived = '0')") as $page) {
        if (!in_array((int) $page['page_folder'], $closed, true)
            && pg_sw_search_index_folder_open(get_access_control_type((int) $page['page_folder']))) {
            $pages[(int) $page['page_id']] = $page;
        }
    }

    $lists = array();

    foreach (pg_sw_form_list_types() as $type) {
        foreach (pg_sw_widget_pages($type) as $host) {
            if (!isset($pages[(int) $host['page_id']])) {
                continue;
            }

            foreach (pg_sw_page_widgets((int) $host['page_id']) as $widget) {
                $list = $widget['cfg'];
                $detail = (int) ($list['detail_page_id'] ?? 0);

                if ((($list['regionType'] ?? '') !== $type) || !isset($pages[$detail])) {
                    continue;
                }

                $form = pg_sw_form_widget_form_page_id($list);
                $views = pg_search_page_record_views($detail);

                if (!isset($views[$form]) || !pg_sw_search_index_eligible($list, $views[$form])) {
                    continue;
                }

                $key = $detail . '|' . $form . '|' . md5(serialize($list['filters'] ?? array()));
                $lists[$key] = array('page' => $pages[$detail], 'page_id' => $detail, 'form' => $form, 'list' => $list, 'view' => $views[$form]);
            }
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_tree_reach.php');

    $lists = array_values($lists);
    $trees = array();

    foreach (pg_sw_tree_reach($pages, $pages, $lists) as $id => $record) {
        $key = $record['page_id'] . '|' . $record['form'];

        if (!isset($trees[$key])) {
            $trees[$key] = array(
                'page'    => $pages[$record['page_id']],
                'page_id' => $record['page_id'],
                'form'    => $record['form'],
                'list'    => array(),
                'view'    => _pg_sw_list_tree_page($record['form'])['cfg'],
                'ids'     => array(),
            );
        }

        $trees[$key]['ids'][] = $id;
    }

    return array_merge($lists, array_values($trees));
}

/**
 * The condition that keeps the records of a tree lists' entry. Pure.
 *
 * @param array $ids
 * @return string starting with AND
 */
function pg_search_record_ids_sql(array $ids)
{
    return " AND (forms.id IN (" . implode(', ', array_map('intval', array_merge(array(0), $ids))) . "))";
}

/**
 * The records one of those lists shows now, the newest first, each with its
 * address as the index keeps it.
 *
 * @param array  $open  an entry of pg_search_open_lists()
 * @param int    $limit
 * @param string $where a further condition on forms, starting with AND
 * @return array[] id, reference_code, url
 */
function pg_search_open_list_records(array $open, $limit, $where = '')
{
    $page_id = (int) $open['page']['page_id'];
    $filter = pg_sw_list_record_filter_clause($open['form'], $open['list'], $open['view'], $page_id);
    $pretty = pg_sw_record_named_on_page($page_id, $open['form']);
    $records = array();

    if (isset($open['ids'])) {
        $where = pg_search_record_ids_sql($open['ids']) . $where;
    }

    foreach ((array) db_items(
        "SELECT forms.id, forms.reference_code, forms.address_name
        FROM forms
        " . $filter['join'] . "
        WHERE (forms.page_id = '" . (int) $open['form'] . "') AND (forms.complete = 1) AND (forms.reference_code != '')
            " . $filter['where'] . $where . "
        ORDER BY forms.id DESC
        LIMIT " . (int) $limit) as $row) {
        $url = pg_sw_search_index_record_url($open['page']['page_name'], $row['reference_code'], $row['address_name'], $pretty);

        if ($url !== '') {
            $records[] = array('id' => (int) $row['id'], 'reference_code' => (string) $row['reference_code'], 'address_name' => (string) $row['address_name'], 'url' => $url);
        }
    }

    return $records;
}

/**
 * The records on the site that have no row in the index yet: one published
 * since the last full pass was found by no search until the next one, up to
 * a day later. The newest 500 of each list are looked at, and every record
 * only tree lists lead to (one under a category that came back on the site
 * may be an old one); the full pass reads the rest.
 *
 * @return array reference code => true
 */
function pg_search_index_delta_new_targets()
{
    $codes = array();

    foreach (pg_search_open_lists() as $open) {
        $codes += pg_search_index_delta_new_of_list($open);
    }

    return $codes;
}

/**
 * The records one of those lists shows that have no row in the index yet.
 *
 * @param array $open an entry of pg_search_open_lists()
 * @return array reference code => true
 */
function pg_search_index_delta_new_of_list(array $open)
{
    $codes = array();

    foreach (array_chunk(pg_search_open_list_records($open, isset($open['ids']) ? max(1, count($open['ids'])) : 500), 500) as $records) {
        $urls = array();

        foreach ($records as $record) {
            $urls[] = "'" . e($record['url']) . "'";
        }

        $rows = (array) db_values("SELECT url FROM search_items WHERE url IN (" . implode(', ', $urls) . ")");
        $codes += pg_search_index_delta_new($records, $rows);
    }

    return $codes;
}

/**
 * The records whose address is not among the index's rows; the column's
 * collation ignores case, and so does this. Pure.
 *
 * @param array[]  $records pg_search_open_list_records()
 * @param string[] $urls    the addresses the index has
 * @return array reference code => true
 */
function pg_search_index_delta_new(array $records, array $urls)
{
    $have = array();
    $codes = array();

    foreach ($urls as $url) {
        $have[mb_strtolower((string) $url, 'UTF-8')] = true;
    }

    foreach ($records as $record) {
        if (!isset($have[mb_strtolower((string) $record['url'], 'UTF-8')])) {
            $codes[(string) $record['reference_code']] = true;
        }
    }

    return $codes;
}

/**
 * What the delta stage re-indexes now: the pages of the index's scope whose
 * own row is older than the page's last change, and the reference codes of
 * the records whose row is older than the last change of the record or of
 * one of its Record rows (site_search_rows.php), and of those on the site
 * that have no row yet.
 *
 * @return array pages (int[]), records (reference code => true)
 */
function pg_search_index_delta_targets()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/background_render.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search_rows.php');

    $types = array();

    foreach (pg_render_pass_scope('index')['types'] as $type) {
        $types[] = "'" . e($type) . "'";
    }

    $pages = array();

    foreach (db_items(
        "SELECT page.page_id AS id, page.page_name AS name, page.page_timestamp
        FROM page
        LEFT JOIN folder ON page.page_folder = folder.folder_id
        WHERE
            (page.page_search = '1')
            AND (folder.folder_archived = '0')
            AND (page.page_type IN (" . implode(', ', $types) . "))") as $page) {
        $page['url'] = encode_url_path($page['name']);
        $pages[(int) $page['id']] = $page;
    }

    $page_rows = array();

    if ($pages) {
        foreach (db_items("SELECT url, timestamp FROM search_items WHERE page_id IN (" . implode(', ', array_keys($pages)) . ")") as $row) {
            $page_rows[$row['url']] = (int) $row['timestamp'];
        }
    }

    $record_rows = array();
    $codes = array();

    foreach (db_items("SELECT url, timestamp FROM search_items WHERE url LIKE '%?r=%' OR url LIKE '%&r=%'") as $row) {
        $code = pg_search_index_record_code($row['url']);

        if ($code !== '') {
            $record_rows[$row['url']] = (int) $row['timestamp'];
            $codes[$code] = "'" . e($code) . "'";
        }
    }

    $forms = array();

    foreach (array_chunk(array_values($codes), 500) as $chunk) {
        foreach (pg_search_rows_dated(db_items("SELECT reference_code, last_modified_timestamp FROM forms WHERE reference_code IN (" . implode(', ', $chunk) . ")"), pg_search_rows_changed()) as $form) {
            $forms[$form['reference_code']] = (int) $form['last_modified_timestamp'];
        }
    }

    return array(
        'pages'   => pg_search_index_delta_pages($pages, $page_rows),
        'records' => pg_search_index_delta_records($record_rows, $forms) + pg_search_index_delta_named_targets() + pg_search_index_delta_new_targets() + pg_search_rows_due(),
    );
}

/**
 * The records only tree lists lead to (pg_search_open_lists()) as hosts of
 * update_search_index.php's record stage, read after the lists: one host a
 * record page, which is its own host page, with the records' ids where a
 * list has its filters.
 *
 * @param array[] $open pg_search_open_lists()
 * @return array[] page (id, name, folder_id), lists (one)
 */
function pg_search_index_tree_hosts(array $open)
{
    $hosts = array();

    foreach ($open as $entry) {
        if (!isset($entry['ids'])) {
            continue;
        }

        $hosts[] = array(
            'page'  => array(
                'id'        => (int) $entry['page']['page_id'],
                'name'      => (string) $entry['page']['page_name'],
                'page_name' => (string) $entry['page']['page_name'],
                'folder_id' => (int) $entry['page']['page_folder'],
            ),
            'lists' => array(array(
                'custom_form_page_id' => (int) $entry['form'],
                'detail_page_id'      => (int) $entry['page']['page_id'],
                'record_ids'          => array_values($entry['ids']),
            )),
        );
    }

    return $hosts;
}

/**
 * Where an unfinished search index pass keeps its place. Losing the file (the
 * clean up tool empties data/temp) only starts the pass again.
 *
 * @return string
 */
function pg_search_index_state_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/search_index.json';
}

/**
 * The cursor file decoded, or null when there is none to read.
 *
 * @return array|null
 */
function pg_search_index_state_read()
{
    $state = json_decode((string) @file_get_contents(pg_search_index_state_path()), true);

    return is_array($state) ? $state : null;
}

/**
 * Write the cursor file; at the end of a pass, remove it.
 *
 * @param array $state
 */
function pg_search_index_state_write($state)
{
    if (!empty($state['done'])) {
        @unlink(pg_search_index_state_path());
        return;
    }

    @file_put_contents(pg_search_index_state_path(), json_encode($state), LOCK_EX);
}

/**
 * Start one item of the stage. When it is the item the state names as
 * started and not finished, an earlier tick stopped inside it:
 * - paused (out of time between two parts): the item is resumed after its
 *   last finished part;
 * - ended inside a part (a fatal error, an exit, a killed process), which the
 *   marker names: the item is resumed and only that part is skipped, keeps
 *   its row and is named;
 * - ended outside any part (a host's list queries), or a cursor written
 *   before items had parts: the item is skipped, named in the state's notes
 *   and counted as finished, and keeps its rows ('keep'), so the pass never
 *   stops at the same item twice. Pure.
 *
 * @param array      $state  from pg_search_index_next()
 * @param string     $key    the item's key in its stage
 * @param array|null $marker the part marker read back (pg_search_index_marker_read())
 * @return array state, skip (bool), keep (bool: keep the skipped item's rows)
 */
function pg_search_index_begin($state, $key, $marker = null)
{
    $key = (string) $key;

    if (($state['current'] !== '') && ($state['current'] === $key)) {
        if (!empty($state['paused'])) {
            $state['paused'] = false;

            return array('state' => $state, 'skip' => false, 'keep' => false);
        }

        $dead_parts = (array) ($state['dead_parts'] ?? array());
        $part = is_array($marker) ? (string) ($marker['part'] ?? '') : '';

        // A part already skipped named again: the tick ended after it, outside
        // any part.
        if (
            ($part !== '')
            && ((int) ($marker['started'] ?? 0) === (int) $state['started'])
            && ((string) ($marker['stage'] ?? '') === (string) $state['stage'])
            && ((string) ($marker['item'] ?? '') === $key)
            && !in_array($part, $dead_parts, true)
            && (count($dead_parts) < 50)
        ) {
            $state['dead_parts'][] = $part;

            if (count($state['skipped']) < 50) {
                $state['skipped'][] = $state['stage'] . ' ' . $key . ' ' . $part;
            }

            return array('state' => $state, 'skip' => false, 'keep' => false);
        }

        $state = pg_search_index_finish($state, $key);

        if (count($state['skipped']) < 50) {
            $state['skipped'][] = $state['stage'] . ' ' . $key;
        }

        return array('state' => $state, 'skip' => true, 'keep' => true);
    }

    $state['current'] = $key;
    $state['part'] = '';
    $state['paused'] = false;
    $state['dead_parts'] = array();

    return array('state' => $state, 'skip' => false, 'keep' => false);
}

/**
 * Mark an item of the stage finished. Pure.
 *
 * @param array  $state
 * @param string $key
 * @return array
 */
function pg_search_index_finish($state, $key)
{
    $state['after'] = (string) $key;
    $state['current'] = '';
    $state['part'] = '';
    $state['paused'] = false;
    $state['dead_parts'] = array();

    return $state;
}

/**
 * What to do with one part of the current item (a page's own render, a
 * calendar event, a classic record, a visual editor record; its key is its
 * address): 'skip' when a tick ended inside it (it keeps its row and is
 * named), 'done' when this pass already wrote it ($written: its address is in
 * the carry, or for a page's own render, the item has a checkpoint), else
 * 'run'. Pure.
 *
 * @param array  $state
 * @param string $part
 * @param bool   $written
 * @return string
 */
function pg_search_index_part_step($state, $part, $written)
{
    if (in_array((string) $part, (array) ($state['dead_parts'] ?? array()), true)) {
        return 'skip';
    }

    return $written ? 'done' : 'run';
}

/**
 * A part of the current item finished: the item's checkpoint. Pure.
 *
 * @param array  $state
 * @param string $part
 * @return array
 */
function pg_search_index_part_done($state, $part)
{
    $state['part'] = (string) $part;

    return $state;
}

/**
 * The tick is out of time between two parts of the current item: the item
 * stays current and the next tick resumes it after its checkpoint. Pure.
 *
 * @param array $state
 * @return array
 */
function pg_search_index_pause($state)
{
    $state['paused'] = true;

    return $state;
}

/**
 * The query that keeps the rows of an item a tick ended inside outside any
 * part: every row carrying one of the pages, at the pass's start time, so the
 * sweep spares them. A row kept one pass too long is acceptable, a live row
 * swept is not. '' for no page. Pure.
 *
 * @param array $page_ids
 * @param int   $timestamp the pass's start time
 * @return string
 */
function pg_search_index_keep_pages_sql($page_ids, $timestamp)
{
    $ids = array();

    foreach ((array) $page_ids as $id) {
        if ((int) $id > 0) {
            $ids[(int) $id] = "'" . (int) $id . "'";
        }
    }

    if (!$ids) {
        return '';
    }

    return "UPDATE search_items SET timestamp = '" . (int) $timestamp . "' WHERE page_id IN (" . implode(', ', $ids) . ")";
}

/**
 * The pages whose rows a record list host keeps: its lists' detail pages,
 * which its records carry. Pure.
 *
 * @param array $host array('page' => page row, 'lists' => list configs)
 * @return int[]
 */
function pg_search_index_host_pages($host)
{
    $ids = array();

    foreach ((array) ($host['lists'] ?? array()) as $list) {
        $id = (int) ($list['detail_page_id'] ?? 0);

        if (($id > 0) && !in_array($id, $ids, true)) {
            $ids[] = $id;
        }
    }

    return $ids;
}

/**
 * Where the part being read is named: a small file written before each part
 * and removed after it, so the cursor and its large carry need not be.
 *
 * @return string
 */
function pg_search_index_marker_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/search_index_part.json';
}

/**
 * The part marker, or null when no part is being read.
 *
 * @return array|null
 */
function pg_search_index_marker_read()
{
    $marker = json_decode((string) @file_get_contents(pg_search_index_marker_path()), true);

    return is_array($marker) ? $marker : null;
}

/**
 * Name the part about to be read (started, stage, item, part), or with null
 * remove the marker after it.
 *
 * @param array|null $marker
 */
function pg_search_index_marker_write($marker)
{
    if ($marker === null) {
        @unlink(pg_search_index_marker_path());
        return;
    }

    @file_put_contents(pg_search_index_marker_path(), json_encode($marker), LOCK_EX);
}

/**
 * Move to the next stage; after the sweep the pass is done. Pure.
 *
 * @param array $state
 * @return array
 */
function pg_search_index_advance($state)
{
    $stages = pg_search_index_stages();
    $at = array_search($state['stage'], $stages, true);

    $state['after'] = '';
    $state['current'] = '';

    if (($at === false) || ($at + 1 >= count($stages))) {
        $state['done'] = true;
    } else {
        $state['stage'] = $stages[$at + 1];
    }

    return $state;
}

/**
 * A visit's site search terms with one more search added, separated by "|"
 * as the visitor report and the visit detail split them. An empty term adds
 * nothing; a "|" in the term becomes a space, so it stays one term.
 *
 * The column is varchar(255) and the session's sql_mode is not strict, so
 * MySQL cut a longer value: half a term was stored and every later search of
 * the visit was lost. The value now stays within $max characters: a lone term
 * is cut to it, and a term that no longer fits after the earlier ones is not
 * added. Pure.
 *
 * @param string $existing visitors.site_search_terms as stored
 * @param string $term     what the visitor searched for
 * @param int    $max      characters the column holds
 * @return string
 */
function pg_search_visit_terms_append($existing, $term, $max = 255)
{
    $existing = (string) $existing;
    $max = max(1, (int) $max);
    $term = trim(_pg_search_index_replace('/[\s|]+/u', ' ', (string) $term));

    if ($term === '') {
        return $existing;
    }

    if ($existing === '') {
        return (mb_strlen($term, 'UTF-8') > $max) ? rtrim(mb_substr($term, 0, $max, 'UTF-8')) : $term;
    }

    $joined = $existing . '|' . $term;

    return (mb_strlen($joined, 'UTF-8') > $max) ? $existing : $joined;
}

/**
 * Add a site search to the current visit (visitors.site_search_terms), for
 * the visitor report's "Site Search Terms" summary and the visit detail.
 * Shared by the search widget and the legacy Search Results page; does
 * nothing when the term is empty, visitor tracking is off or the visit has
 * not been started.
 *
 * @param string $term
 * @return void
 */
function pg_search_record_visit_term($term)
{
    $term = trim((string) $term);

    if (
        ($term === '')
        || !defined('VISITOR_TRACKING') || (VISITOR_TRACKING != true)
        || empty($_SESSION['software']['visitor_id'])
    ) {
        return;
    }

    $visitor_id = (string) $_SESSION['software']['visitor_id'];

    $result = db_q("SELECT site_search_terms FROM visitors WHERE id = ?", array($visitor_id));
    $row = $result ? mysqli_fetch_assoc($result) : null;

    // The session can name a row that is gone: a restored backup carries no
    // visitor rows.
    if (!is_array($row)) {
        return;
    }

    db_q(
        "UPDATE visitors
        SET
            site_search_terms = ?,
            stop_timestamp = UNIX_TIMESTAMP()
        WHERE (id = ?)",
        array(pg_search_visit_terms_append((string) $row['site_search_terms'], $term), $visitor_id)
    );
}

/**
 * The folder a Search Results widget searches only in ("Search only in",
 * cfg `search_folder_id`), with its sub-folders; 0 for the whole site. Pure.
 *
 * @param mixed $cfg the widget's settings
 * @return int
 */
function pg_search_folder_setting($cfg)
{
    if (!is_array($cfg) || !isset($cfg['search_folder_id']) || !is_scalar($cfg['search_folder_id'])) return 0;
    return max(0, (int) $cfg['search_folder_id']);
}

/**
 * The folders a search narrowed to one folder reads: the folder and its
 * sub-folders ($subtree), and of them only the ones the visitor may view
 * ($visible), or all of them for staff ($visible null). Positive ids, each
 * once, in the subtree's order. Pure.
 *
 * @param array      $subtree folder ids
 * @param array|null $visible folder ids, or null for no visitor fence
 * @return int[]
 */
function pg_search_narrow_folders(array $subtree, $visible)
{
    $allowed = null;
    if (is_array($visible)) {
        $allowed = array();
        foreach ($visible as $id) $allowed[(int) $id] = true;
    }
    $out = array();
    foreach ($subtree as $id) {
        $id = (int) $id;
        if ($id <= 0 || isset($out[$id])) continue;
        if ($allowed !== null && !isset($allowed[$id])) continue;
        $out[$id] = $id;
    }
    return array_values($out);
}

// How many article suggestions an address may ask for in the window: a
// visitor typing a subject asks once a pause, so a few a minute.
define('PG_ARTICLE_SUGGEST_LIMIT', 120);
define('PG_ARTICLE_SUGGEST_WINDOW', 600);
// The suggestions one answer lists.
define('PG_ARTICLE_SUGGEST_ROWS', 5);

/**
 * The text a form's subject field sent to article_suggest.php: as the site
 * search reads it (pg_search_query_text()), '' under three characters (two in
 * a script without blanks, pg_search_text_length()), which match too much to
 * help. Pure.
 *
 * @param mixed $raw
 * @return string
 */
function pg_article_suggest_query($raw)
{
    $text = pg_search_query_text($raw);
    return (pg_search_text_length($text) < 3) ? '' : $text;
}

/**
 * The suggestions of one answer from a site search (_pg_sw_search_collect()):
 * featured results, then the others, each address once, no file and no
 * catalog item, at most $limit; the excerpt cut to 160 characters. Raw
 * values: the script writes them as text. Pure.
 *
 * @param array         $found   ['featured' => rows, 'pages' => rows]
 * @param int           $limit
 * @param callable|null $address turns a row's address into the one offered
 *                               (pg_article_suggest_address())
 * @return array[] ['title', 'url', 'excerpt']
 */
function pg_article_suggest_rows(array $found, $limit, $address = null)
{
    $rows = array();
    $seen = array();
    foreach (array('featured', 'pages') as $group) {
        if (empty($found[$group]) || !is_array($found[$group])) continue;
        foreach ($found[$group] as $r) {
            if (count($rows) >= (int) $limit) break 2;
            if (!is_array($r) || !isset($r['url']) || (string) $r['url'] === '') continue;
            if (isset($r['type']) && $r['type'] === 'file') continue;
            $url = (string) $r['url'];
            if (isset($seen[$url])) continue;
            $seen[$url] = true;
            $excerpt = trim(preg_replace('/\s+/u', ' ', strip_tags(isset($r['excerpt']) ? (string) $r['excerpt'] : '')));
            if (mb_strlen($excerpt, 'UTF-8') > 160) $excerpt = rtrim(mb_substr($excerpt, 0, 160, 'UTF-8')) . '…';
            $rows[] = array(
                'title'   => isset($r['title']) ? (string) $r['title'] : '',
                'url'     => ($address !== null) ? (string) call_user_func($address, $url) : $url,
                'excerpt' => $excerpt,
            );
        }
    }
    return $rows;
}

/**
 * A suggestion's address in the language the form's page is in: the answer
 * is no page, whose links get the language's directory on their way out
 * (pg_tr_rewrite_links()).
 *
 * @param string $url root-relative
 * @return string
 */
function pg_article_suggest_address($url)
{
    if (!pg_tr_active() || (string) pg_tr_language() === '') return (string) $url;
    pg_tr_load();
    return html_entity_decode(pg_tr_rewrite_url(h($url), pg_tr_prefix(pg_tr_language()), true), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Whether this address asked article_suggest.php too often
 * (PG_ARTICLE_SUGGEST_LIMIT in PG_ARTICLE_SUGGEST_WINDOW seconds). Counted
 * in waf_rate per address, so it works with the firewall off; a refusal is
 * logged as rate-article-suggest and registers no offence.
 *
 * @return bool
 */
function pg_article_suggest_throttled()
{
    if (!function_exists('waf_rate_exceeded') || !function_exists('waf_client_ip') || !function_exists('waf_ip_subject')) {
        return false;
    }
    $ip = (string) waf_client_ip();
    if ($ip === '') return false;

    $exceeded = waf_rate_exceeded(waf_ip_subject($ip), 'article_suggest', PG_ARTICLE_SUGGEST_LIMIT, PG_ARTICLE_SUGGEST_WINDOW);
    if (function_exists('waf_rate_sweep') && (mt_rand(1, 50) === 1)) {
        waf_rate_sweep();
    }
    if (!$exceeded) return false;

    if (function_exists('waf_log_event') && isset(db::$con) && db::$con) {
        waf_log_event('rate', 'rate-article-suggest', 'rate', 5, 'article_suggest.php', PG_ARTICLE_SUGGEST_LIMIT . '/' . (int) round(PG_ARTICLE_SUGGEST_WINDOW / 60) . 'min');
    }
    if (function_exists('waf_text_log')) {
        waf_text_log('DENY', $ip, array('status' => 429, 'rule' => 'rate-article-suggest'));
    }
    return true;
}
