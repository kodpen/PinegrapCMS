<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the site already says: its published pages and records (blog posts,
 * news, collection entries) as any visitor may open them, by title,
 * address, language, date, summary and key words, the newest first or the
 * nearest to a subject first (pg_site_content_list()), and the look for an
 * article on the same subject before a new one is written
 * (pg_site_content_look()).
 *
 * Read from the site search index (search_items), which keeps the title,
 * description, keywords and text of each; nothing is stored here. The index
 * holds pages of every folder and never asks about noindex, so each row is
 * held against the site as it stands now: the page it stands on and the page
 * its address opens are in public folders, off the drafts, the archive and
 * the bin, and open to search engines; a record is still on the site.
 *
 * "Include in site search" says what the site's own search finds, not who may
 * open a page. What is not ticked is not in the index, so it is read from the
 * pages and the records themselves, behind the same doors
 * (pg_site_content_unticked()).
 *
 * Loaded by its readers, not with the general functions.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search_order.php');

/** Rows ranked for a subject at most. */
define('PG_SITE_CONTENT_NEAR_ROWS', 60);

/** Titles the look before writing compares at most, the newest first. */
define('PG_SITE_CONTENT_LOOK_TITLES', 5000);

/** Characters of a record's field read where the index has no text of it. */
define('PG_SITE_CONTENT_FIELD_READ', 2000);

/** How far back the look reads records the index may not hold yet, in seconds. */
define('PG_SITE_CONTENT_LOOK_BACK', 172800);

/** From this nearness (0 to 1) two titles alone say the same subject. */
define('PG_SITE_CONTENT_SAME', 0.7);

/** From this one they do when the texts share their words as well. */
define('PG_SITE_CONTENT_CLOSE', 0.5);

/**
 * Words that carry no subject, folded (pg_search_order_fold()): by them the
 * language of a text is told as well. Pure.
 */
function pg_site_content_small_words()
{
    static $words = null;

    if ($words === null) {
        $words = array(
            'tr' => array_fill_keys(explode(' ', 've veya ile icin bir bu su o da de ki mi ne en cok daha gibi kadar olan olarak olur var yok her ya ama ancak hem nasil nedir neden nicin hangi kac nerede sonra once uzerinde hakkinda icinde degil ise eger tum bazi'), true),
            'en' => array_fill_keys(explode(' ', 'the a an and or of to in on for with from by at as is are was be it its this that these those how what why when which who where do does can your you our we not but if than then more most about into all some'), true),
        );
    }

    return $words;
}

/**
 * The language a text is written in: tr or en, 'other' for a text long
 * enough to tell that is neither, '' when it cannot be told. Pure.
 */
function pg_site_content_language($text)
{
    $words = array_slice(array_filter(explode(' ', pg_search_order_fold(mb_substr((string) $text, 0, 6000)))), 0, 600);
    $hits = array('tr' => 0, 'en' => 0);

    foreach ($words as $word) {
        foreach (pg_site_content_small_words() as $language => $small) {
            $hits[$language] += isset($small[$word]) ? 1 : 0;
        }
    }

    $first = ($hits['tr'] >= $hits['en']) ? 'tr' : 'en';
    $second = ($first === 'tr') ? 'en' : 'tr';

    if (($hits[$first] >= 3) && ($hits[$first] >= 2 * $hits[$second]) && ($hits[$first] * 25 >= count($words))) {
        return $first;
    }

    return (count($words) >= 40) ? 'other' : '';
}

/**
 * The words of a text that carry its subject, folded, with how often it says
 * each, in their order. Pure.
 */
function pg_site_content_said($text)
{
    $said = array();
    $small = pg_site_content_small_words();

    foreach (array_filter(explode(' ', pg_search_order_fold($text)), 'strlen') as $word) {
        foreach ((isset($small['tr'][$word]) || isset($small['en'][$word])) ? array() : pg_search_order_word_parts($word) as $part) {
            $said[$part] = ($said[$part] ?? 0) + 1;
        }
    }

    return $said;
}

/**
 * The words of a text that carry its subject, folded, each once, in their
 * order. Pure.
 */
function pg_site_content_words($text)
{
    return array_map('strval', array_keys(pg_site_content_said($text)));
}

/**
 * Whether two folded words are one word with other endings: the shorter one,
 * of four letters or more, begins the longer one, or they share three
 * quarters of it and five letters ("degirmeni", "degirmenleri"); at most four
 * letters are left of either. Pure.
 */
function pg_site_content_word_same($a, $b)
{
    if ($a === $b) {
        return true;
    }

    $short = min(mb_strlen($a), mb_strlen($b));

    // A number is another number with another digit.
    if (($short < 4) || preg_match('/\d/', $a . $b)) {
        return false;
    }

    for ($same = 0; ($same < $short) && (mb_substr($a, $same, 1) === mb_substr($b, $same, 1)); $same++);

    return (max(mb_strlen($a), mb_strlen($b)) - $same <= 4) && (($same === $short) || (($same >= 5) && ($same * 4 >= $short * 3)));
}

/**
 * How near two titles are, 0 to 1: the share of their words they have in
 * common, a word that stands in many titles of the site counting less.
 * Pure.
 */
function pg_site_content_near($a, $b, $often = array())
{
    $weight = function ($word) use ($often) {
        return 1 / (1 + log(max(1, (int) ($often[$word] ?? 1))));
    };
    $total = array_sum(array_map($weight, $a)) + array_sum(array_map($weight, $b));
    $shared = 0;

    foreach ($a as $word) {
        foreach ($b as $at => $other) {
            if (pg_site_content_word_same($word, $other)) {
                $shared += $weight($word) + $weight($other);
                unset($b[$at]);
                break;
            }
        }
    }

    return ($total > 0) ? min(1.0, $shared / $total) : 0.0;
}

/**
 * The words a text says most, folded, words of four letters or more: what
 * two articles are compared by beside their titles. Pure.
 */
function pg_site_content_main_words($text, $count = 12)
{
    $said = array_filter(pg_site_content_said(mb_substr((string) $text, 0, 20000)), function ($word) {
        return (mb_strlen((string) $word) >= 4) || preg_match('/\p{Han}|\p{Katakana}/u', (string) $word);
    }, ARRAY_FILTER_USE_KEY);

    // The same order on every PHP: by count, then by the word.
    uksort($said, function ($a, $b) use ($said) {
        return ($said[$b] - $said[$a]) ?: strcmp((string) $a, (string) $b);
    });

    return array_map('strval', array_slice(array_keys($said), 0, $count));
}

/**
 * Whether a title and text say the subject of an article that is there: the
 * titles say it alone, or they are close and the texts share half of their
 * main words. The same article in another language is no second one. Pure.
 */
function pg_site_content_same_subject($near, $text, $old)
{
    if ($near < PG_SITE_CONTENT_CLOSE) {
        return false;
    }

    $languages = array(pg_site_content_language($text), pg_site_content_language($old));

    if (!in_array('', $languages, true) && ($languages[0] !== $languages[1])) {
        return false;
    }

    if ($near >= PG_SITE_CONTENT_SAME) {
        return true;
    }

    $main = pg_site_content_main_words($text);
    $there = pg_site_content_main_words($old, 24);
    $shared = array_filter($main, function ($word) use ($there) {
        return (bool) array_filter($there, function ($other) use ($word) {
            return pg_site_content_word_same($word, $other);
        });
    });

    return (count($main) >= 6) && (count($shared) * 2 >= count($main));
}

/**
 * A subject or a whole text as a query of the site search: its words, the
 * ones said most first, without an ending of a long one ("değirmeni" finds
 * "değirmenleri"). Pure.
 */
function pg_site_content_query($about)
{
    $about = trim((string) $about);

    if (pg_text_unspaced($about)) {
        return mb_substr($about, 0, 100);
    }

    $small = pg_site_content_small_words();
    $said = array();
    preg_match_all('/[\p{L}\p{M}\p{N}]+/u', mb_substr($about, 0, 8000), $matches);

    foreach ($matches[0] as $word) {
        $folded = pg_search_order_fold($word);

        if (($folded === '') || isset($small['tr'][$folded]) || isset($small['en'][$folded])) {
            continue;
        }

        $length = mb_strlen($word);
        $key = ($length >= 7) ? mb_substr($word, 0, $length - 2) . '*' : $word;
        $said[$key] = ($said[$key] ?? 0) + 1;
    }

    $order = array_flip(array_keys($said));
    uksort($said, function ($a, $b) use ($said, $order) {
        return ($said[$b] - $said[$a]) ?: ($order[$a] - $order[$b]);
    });

    return implode(' ', array_slice(array_keys($said), 0, 16));
}

/**
 * The page an index row's address opens beside the one it stands on, by its
 * name: the record page of "name?r=", the page
 * itself, or null for an address no page of the row explains. Pure.
 */
function pg_site_content_opener($url, $page_name)
{
    $path = (string) substr((string) $url, 0, strcspn((string) $url, '?#'));
    $own = encode_url_path((string) $page_name);

    if (($path === $own) || (($own !== '') && (strpos($path, $own . '/') === 0))) {
        return (string) $page_name;
    }

    return (strpos((string) $url, '?') !== false) ? rawurldecode($path) : null;
}

/**
 * The folders everyone may open: public, not archived, not the drafts and
 * not the bin.
 */
function pg_site_content_folders()
{
    $closed = array_map('intval', pg_recycle_bin_folder_ids());
    $closed[] = (int) pg_page_draft_folder_id();
    $open = array();

    foreach ((array) db_items("SELECT folder_id FROM folder WHERE folder_archived = '0'") as $row) {
        $id = (int) $row['folder_id'];

        if (!in_array($id, $closed, true) && (get_access_control_type($id) === 'public')) {
            $open[$id] = $id;
        }
    }

    return $open;
}

/**
 * The index rows whose own page is open to everyone, with that page.
 *
 * @param int[]  $folders pg_site_content_folders()
 * @param string $match   a further condition with ? placeholders, '' for none
 * @param array  $params  its values
 * @param string $order   ORDER BY and LIMIT
 * @param string $score   a score to order by, with its values first in $params
 * @param int    $text    characters of the text to read
 * @return array[]
 */
function pg_site_content_rows($folders, $match, $params, $order, $score = '', $text = 0)
{
    if (!$folders) {
        return array();
    }

    $in = implode(',', array_map('intval', $folders));

    return (array) db_items(pg_db_bind("SELECT search_items.id, search_items.url, search_items.title, search_items.description, search_items.keywords, search_items.timestamp, search_items.page_id,
            page.page_name, page.page_type, page.page_timestamp, page.page_meta_keywords"
            . (($text > 0) ? ", SUBSTR(search_items.content, 1, " . (int) $text . ") AS content" : '')
            . (($score !== '') ? ", " . $score . " AS score" : '') . "
        FROM search_items INNER JOIN page ON page.page_id = search_items.page_id
        WHERE search_items.folder_id IN ($in) AND page.page_folder IN ($in) AND page.page_search = '1'"
            . (pg_page_noindex_ready() ? " AND page.noindex = '0'" : '') . (($match !== '') ? ' AND ' . $match : '') . "
        " . $order, $params, 'e'));
}

/**
 * The rows any visitor may open now, each with 'kind' (page or
 * record) and 'date': the page its address opens is as open as its own, and
 * its record is still on the site. A record of a classic list changed since
 * the index read it waits for the next run; a calendar event is no article.
 */
function pg_site_content_open($rows, $folders, &$lists = null)
{
    $named = array();
    $asked = array('designed' => array(), 'classic' => array());

    foreach ($rows as $at => $row) {
        $opener = pg_site_content_opener($row['url'], $row['page_name']);

        if ($opener === null) {
            unset($rows[$at]);
            continue;
        }

        $rows[$at]['opener'] = mb_strtolower($opener, 'UTF-8');
        $named[$rows[$at]['opener']] = "'" . e($opener) . "'";
        $record = pg_search_item_record($row['url'], $opener);

        if ((string) $row['url'] === encode_url_path((string) $row['page_name'])) {
            $rows[$at]['kind'] = 'page';
        } elseif ($record !== null) {
            $rows[$at]['kind'] = 'record';
            $rows[$at]['of'] = $record;
            $asked[($row['page_type'] === 'standard') ? 'designed' : 'classic'][] = $record;
        } else {
            unset($rows[$at]);
        }
    }

    if (!$rows) {
        return array();
    }

    // The classic list a record stands on opens it on its record page, which
    // a pretty address does not name. A list has a row for each collection of
    // its page: every one that is set has to be open.
    $views = array();

    foreach ((array) db_items("SELECT list.page_id, list.custom_form_page_id, page.page_name
        FROM form_list_view_pages AS list LEFT JOIN page ON page.page_id = list.form_item_view_page_id
        WHERE list.page_id IN (" . implode(',', array_map('intval', array_column($rows, 'page_id'))) . ")") as $view) {
        if ((int) $view['custom_form_page_id'] === 0) {
            continue;
        }

        $views[(int) $view['page_id']][] = $view;
        $named[mb_strtolower((string) $view['page_name'], 'UTF-8')] = "'" . e((string) $view['page_name']) . "'";
    }

    $pages = array();

    foreach ((array) db_items("SELECT page_name, page_folder" . (pg_page_noindex_ready() ? ", noindex" : ", 0 AS noindex") . "
        FROM page WHERE page_name IN (" . implode(',', $named) . ")") as $page) {
        $pages[mb_strtolower((string) $page['page_name'], 'UTF-8')] = isset($folders[(int) $page['page_folder']]) && ((int) $page['noindex'] === 0);
    }

    $match = function ($records) {
        $sql = array();

        foreach ($records as $record) {
            $sql[] = isset($record['code']) ? "forms.reference_code = '" . e($record['code']) . "'" : "forms.address_name = '" . e($record['name']) . "'";
        }

        return '(' . implode(' OR ', $sql) . ')';
    };
    $live = array();

    if ($asked['designed']) {
        $lists = ($lists === null) ? pg_search_open_lists() : $lists;

        foreach ($lists as $open) {
            foreach (pg_search_open_list_records($open, 500, ' AND ' . $match($asked['designed'])) as $record) {
                $live[$record['url']] = (int) $record['id'];
            }
        }
    }

    $classic = array();

    foreach ($asked['classic'] ? (array) db_items("SELECT id, page_id, reference_code, address_name, last_modified_timestamp FROM forms WHERE complete = '1' AND " . $match($asked['classic'])) : array() as $form) {
        foreach (array('code' => $form['reference_code'], 'name' => mb_strtolower((string) $form['address_name'], 'UTF-8')) as $by => $value) {
            $classic[(int) $form['page_id'] . '|' . $by . '|' . $value] = $form;
        }
    }

    $out = array();
    $forms = array();

    foreach ($rows as $row) {
        if (empty($pages[$row['opener']])) {
            continue;
        }

        $row['form'] = 0;
        $row['date'] = (int) $row['page_timestamp'];

        if (($row['kind'] === 'record') && ($row['page_type'] === 'standard')) {
            if (!isset($live[$row['url']])) {
                continue;
            }

            $row['form'] = $live[$row['url']];
        } elseif ($row['kind'] === 'record') {
            $by = isset($row['of']['code']) ? 'code' : 'name';
            $form = null;

            foreach ($views[(int) $row['page_id']] ?? array() as $view) {
                if (empty($pages[mb_strtolower((string) $view['page_name'], 'UTF-8')])) {
                    continue 2;
                }

                $form = $form ?? ($classic[(int) $view['custom_form_page_id'] . '|' . $by . '|' . $row['of'][$by]] ?? null);
            }

            if (($form === null) || ((int) $form['last_modified_timestamp'] > (int) $row['timestamp'])) {
                continue;
            }

            $row['form'] = (int) $form['id'];
        }

        if ($row['form'] > 0) {
            $forms[$row['form']] = $row['form'];
        }

        $out[] = $row;
    }

    return pg_site_content_record_facts($out, $forms);
}

/**
 * What a visitor may open and the index does not hold, as its page is not
 * ticked "Include in site search": pages, and the records their lists show.
 * Rows as pg_site_content_open() gives them, with title and description in
 * place of the drawn text. What a record page shows is not known without
 * drawing it, so the record's fields are in `fields`, to compare with and
 * never to be told. Pages the index leaves out even when ticked stay out.
 *
 * @param int[]       $folders pg_site_content_folders()
 * @param string|null $address null for all; else what stands at this address
 * @param bool        $end     whether it is the end of a record's address
 * @return array[]
 */
function pg_site_content_unticked($folders, $address = null, $end = false)
{
    if (!$folders) {
        return array();
    }

    $in = implode(',', array_map('intval', $folders));
    $open = " AND page_folder IN ($in)" . (pg_page_noindex_ready() ? " AND noindex = '0'" : '');
    $rows = $end ? array() : pg_site_content_unticked_pages($open, $address);

    if ($rows && ($address !== null)) {
        return $rows;
    }

    $where = '';

    if ($address !== null) {
        $code = $end ? ((strpos($address, '=') === 0) ? (string) substr($address, 1) : '') : pg_search_index_record_code($address);
        $slash = strrpos($address, '/');
        $name = (($code === '') && ($slash !== false)) ? rawurldecode((string) substr($address, $slash + 1)) : '';

        if (($code === '') && ($name === '')) {
            return array();
        }

        $where = ($code !== '') ? "forms.reference_code = '" . e($code) . "'" : "forms.address_name = '" . e($name) . "'";

        // Most addresses are no record's: the lists are not read for them.
        if (!db_value("SELECT id FROM forms WHERE complete = '1' AND " . $where . ' LIMIT 1')) {
            return array();
        }

        $where = ' AND (' . $where . ')';
    }

    $pages = array_column((array) db_items("SELECT page_id, page_name, page_search FROM page WHERE page_type IN ('standard', 'form list view', 'form item view')" . $open), null, 'page_id');
    $records = array();

    foreach (array_merge(pg_search_open_lists(false), pg_site_content_classic_lists($pages)) as $list) {
        if (!isset($pages[(int) $list['page']['page_id']])) {
            continue;
        }

        foreach (pg_site_content_list_records($list, $where) as $record) {
            if (($address === null) || ($end ? (strcasecmp(substr($record['url'], -strlen($address)), $address) === 0)
                : in_array(mb_strtolower(rawurldecode($record['url']), 'UTF-8'), array(mb_strtolower($address, 'UTF-8'), mb_strtolower(rawurldecode($address), 'UTF-8')), true))) {
                $records += array($record['url'] => $record + array('list' => $list));
            }
        }
    }

    return array_merge($rows, pg_site_content_unticked_records($records));
}

/**
 * The classic lists on open pages, one of the two not ticked, as entries of
 * pg_search_open_lists(). Their filters are read as a designed list's are; a
 * list no visitor sees whole is left out: one that shows each viewer his own
 * records, or a filter on a field it cannot name.
 *
 * @param array[] $pages open pages by id: page_name, page_search
 * @return array[]
 */
function pg_site_content_classic_lists($pages)
{
    $lists = array();
    $views = $pages ? (array) db_items("SELECT page_id, custom_form_page_id, form_item_view_page_id, viewer_filter, collection FROM form_list_view_pages
        WHERE custom_form_page_id > 0 AND page_id IN (" . implode(',', array_map('intval', array_keys($pages))) . ") ORDER BY page_id, collection") : array();
    $closed = array();

    foreach ($views as $view) {
        // Every collection of the page that is set has to be open.
        if (!isset($pages[(int) $view['form_item_view_page_id']])) {
            $closed[(int) $view['page_id']] = true;
        }
    }

    foreach ($views as $view) {
        $list = $pages[(int) $view['page_id']];
        $item = $pages[(int) $view['form_item_view_page_id']] ?? null;

        if (isset($closed[(int) $view['page_id']]) || ((string) $view['collection'] !== 'a') || ((int) $view['viewer_filter'] !== 0)
            || (((int) $list['page_search'] === 1) && ((int) $item['page_search'] === 1))) {
            continue;
        }

        $filters = pg_site_content_classic_filters((array) db_items("SELECT standard_field, form_field_id, operator, value, dynamic_value, dynamic_value_attribute
            FROM form_list_view_filters WHERE page_id = '" . (int) $view['page_id'] . "'"),
            (array) db_items("SELECT id, name FROM form_fields WHERE page_id = '" . (int) $view['custom_form_page_id'] . "'"), get_standard_fields_for_view());

        if ($filters !== null) {
            $lists[] = array('page' => array('page_id' => (int) $item['page_id'], 'page_name' => (string) $item['page_name']), 'form' => (int) $view['custom_form_page_id'],
                'list' => array('filters' => $filters), 'view' => array(), 'classic' => array('page_id' => (int) $list['page_id'], 'page_name' => (string) $list['page_name']));
        }
    }

    return $lists;
}

/**
 * The filters of a classic list as a designed list keeps them. Pure but for
 * the names of the standard fields.
 *
 * @param array[] $filters         form_list_view_filters rows
 * @param array[] $custom_fields   the form's fields: id, name
 * @param array[] $standard_fields get_standard_fields_for_view()
 * @return array[]|null null for a list that is not one for everyone, or that
 *                      a filter it cannot apply closes
 */
function pg_site_content_classic_filters($filters, $custom_fields, $standard_fields)
{
    $said = array();
    $names = array_column($custom_fields, 'name', 'id');
    // A filter that cannot be applied closes the list for every visitor.
    $filters_closed = pg_form_list_view_filters_closed($filters, $custom_fields, $standard_fields);

    if ($filters_closed || pg_sitemap_legacy_filters_compare_viewer($filters)) {
        return null;
    }

    foreach ($filters_closed ? array() : $filters as $filter) {
        $standard = (string) $filter['standard_field'];
        $name = ($standard !== '') ? $standard : (string) ($names[(int) $filter['form_field_id']] ?? '');

        if (($standard === '') && ((int) $filter['form_field_id'] === 0)) {
            continue;
        }

        // By its name alone the filter would compare another field.
        if (($name === '') || (($standard === '') && isset(pg_sw_standard_fields()[$name]))) {
            return null;
        }

        $said[] = array('field' => $name) + $filter;
    }

    return $said;
}

/**
 * The records of a list with their addresses (pg_search_open_list_records());
 * those of a classic list with a name stand under the list's page.
 *
 * @param array  $list
 * @param string $where
 * @return array[]
 */
function pg_site_content_list_records($list, $where)
{
    $records = pg_search_open_list_records($list, PG_SITE_CONTENT_LOOK_TITLES, $where);

    if (!isset($list['classic'])) {
        return $records;
    }

    $pretty = check_if_pretty_urls_are_enabled($list['form']);

    foreach ($records as $at => $record) {
        $records[$at]['url'] = ($pretty && ((string) $record['address_name'] !== '')) ? encode_url_path($list['classic']['page_name']) . '/' . $record['address_name']
            : encode_url_path($list['page']['page_name']) . '?r=' . $record['reference_code'];
    }

    return $records;
}

/**
 * The pages of pg_site_content_unticked().
 *
 * @param string      $open    the condition of an open page, from AND on
 * @param string|null $address
 * @return array[]
 */
function pg_site_content_unticked_pages($open, $address)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/background_render.php');
    $types = pg_render_pass_scope('index')['types'];
    $names = ($address === null) ? '' : " AND page_name IN ('" . e($address) . "', '" . e(rawurldecode($address)) . "')";
    $pages = (array) db_items("SELECT page_id, page_name, page_type, page_timestamp, page_title, page_meta_description, page_meta_keywords FROM page
        WHERE page_search <> '1'" . $open . " AND page_type IN ('" . implode("', '", array_map('e', $types)) . "')" . $names . '
        ORDER BY page_timestamp DESC, page_id DESC LIMIT ' . PG_SITE_CONTENT_LOOK_TITLES);
    $skipped = array();

    // A record page without a record, a basket: no content of their own.
    foreach ($pages ? pg_search_index_skipped_widget_types($types) : array() as $type) {
        $skipped += array_flip(array_map('intval', array_column((array) pg_sw_widget_pages($type), 'page_id')));
    }

    $rows = array();

    foreach ($pages as $page) {
        if (!isset($skipped[(int) $page['page_id']])) {
            $title = ((string) $page['page_title'] !== '') ? (string) $page['page_title'] : (string) $page['page_name'];
            $rows[] = array('id' => 0, 'url' => encode_url_path((string) $page['page_name']), 'title' => $title, 'description' => (string) $page['page_meta_description'], 'keywords' => '',
                'content' => $title . ' ' . $page['page_meta_description'], 'kind' => 'page', 'form' => 0, 'date' => (int) $page['page_timestamp']) + $page;
        }
    }

    return $rows;
}

/**
 * The records of pg_site_content_unticked(), without those the index holds.
 *
 * @param array[] $records address => pg_search_open_list_records() with list
 * @return array[]
 */
function pg_site_content_unticked_records($records)
{
    $rows = array();

    foreach (array_chunk($records, 200, true) as $some) {
        $urls = implode(',', array_map(function ($url) {
            return "'" . e((string) $url) . "'";
        }, array_keys($some)));
        $some = array_diff_key($some, array_column((array) db_items("SELECT search_items.url FROM search_items INNER JOIN page ON page.page_id = search_items.page_id
            WHERE search_items.url IN ($urls) AND page.page_search = '1'"), 'url', 'url'));

        if (!$some) {
            continue;
        }

        $values = array();

        foreach ((array) db_items("SELECT form_data.form_id, form_fields.name, form_fields.rss_field, form_fields.office_use_only, SUBSTR(form_data.data, 1, " . PG_SITE_CONTENT_FIELD_READ . ") AS data, form_data.type
            FROM form_data LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
            WHERE form_data.form_id IN (" . implode(',', array_map('intval', array_column($some, 'id'))) . ")
            ORDER BY form_fields.sort_order ASC, form_data.id ASC") as $value) {
            $values[(int) $value['form_id']][] = $value;
        }

        foreach ($some as $url => $record) {
            $row = pg_site_content_record_row((string) $url, $record, $record['list']['view'], $values[(int) $record['id']] ?? array());
            $rows[] = array('id' => 0, 'page_id' => (int) ($record['list']['classic'] ?? $record['list']['page'])['page_id'], 'form' => (int) $record['id'], 'date' => 0,
                'fields' => $row['content'], 'content' => trim($row['title'] . ' ' . $row['description'])) + $row;
        }
    }

    return pg_site_content_record_facts($rows, array_column($rows, 'form', 'form'));
}

/**
 * A record of a list as a row of the index, from its own fields.
 *
 * @param string  $url
 * @param array   $record pg_search_open_list_records()
 * @param array   $view   the record view's settings
 * @param array[] $values its fields, in their order
 * @return array
 */
function pg_site_content_record_row($url, $record, $view, $values)
{
    $values = pg_form_list_view_search_fields($values, false);
    $texts = pg_sw_search_index_record_texts($view, $values, $record['reference_code']);

    return array('url' => $url, 'title' => $texts['title'], 'description' => $texts['description'], 'keywords' => '', 'page_meta_keywords' => '', 'kind' => 'record',
        'content' => trim(html_entity_decode(strip_tags(str_replace('<', ' <', implode(' ', array_column($values, 'data')))), ENT_QUOTES, 'UTF-8')));
}

/**
 * What a visitor finds at an address of the site, from the index or, where
 * the page is not ticked for the search, from the site itself.
 *
 * @param int[]  $folders pg_site_content_folders()
 * @param string $address below the site
 * @param bool   $end     whether it is the end of a record's address alone:
 *                        "/name" or "=CODE"
 * @param int    $text    characters of the text to read
 * @return array|null a row of pg_site_content_open()
 */
function pg_site_content_at($folders, $address, $end = false, $text = 0)
{
    $match = $end ? '(RIGHT(search_items.url, CHAR_LENGTH(?)) = ?)' : '(search_items.url = ? OR search_items.url = ?)';
    $rows = pg_site_content_open(pg_site_content_rows($folders, $match, array($end ? $address : encode_url_path($address), $address), 'ORDER BY search_items.id DESC LIMIT 1', '', $text), $folders);
    $rows = $rows ? $rows : pg_site_content_unticked($folders, $address, $end);

    return $rows ? reset($rows) : null;
}

/**
 * The rows with their record's day and its category, the key words a post
 * has where nobody wrote any.
 */
function pg_site_content_record_facts($rows, $forms)
{
    if (!$forms) {
        return $rows;
    }

    $in = implode(',', $forms);
    $dates = array();
    $categories = array();

    foreach ((array) db_items("SELECT id, submitted_timestamp FROM forms WHERE id IN ($in)") as $form) {
        $dates[(int) $form['id']] = (int) $form['submitted_timestamp'];
    }

    foreach ((array) db_items("SELECT form_data.form_id, form_data.data FROM form_data
        INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE form_data.form_id IN ($in) AND form_fields.rss_field = 'category' AND form_fields.office_use_only = '0'") as $value) {
        $categories[(int) $value['form_id']][] = (string) $value['data'];
    }

    foreach ($rows as $at => $row) {
        if ($row['form'] > 0) {
            $rows[$at]['date'] = $dates[$row['form']] ?? $row['date'];
            $rows[$at]['categories'] = implode(',', $categories[$row['form']] ?? array());
        }
    }

    return $rows;
}

/**
 * A row as it is told: title, url, kind, language, date (a page's last
 * change, a record's day), summary (the description, else the opening of the
 * text) and key words.
 */
function pg_site_content_present($row)
{
    $plain = function ($text) {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $text));
    };
    $title = $plain($row['title']);
    $text = $plain($row['content'] ?? '');
    $summary = $plain($row['description']);

    if ($summary === '') {
        // The kept text starts with the title.
        $summary = (($title !== '') && (strpos($text, $title) === 0)) ? trim((string) substr($text, strlen($title))) : $text;
    }

    $language = pg_site_content_language($title . ' ' . $summary . ' ' . $text . ' ' . mb_substr($row['fields'] ?? '', 0, 700));
    $words = array();

    foreach (explode(',', $row['keywords'] . ',' . (($row['kind'] === 'page') ? $row['page_meta_keywords'] : '') . ',' . ($row['categories'] ?? '')) as $word) {
        $word = $plain($word);

        if ($word !== '') {
            $words[pg_search_order_fold($word)] = $word;
        }
    }

    return array(
        'title'    => $title,
        'url'      => URL_SCHEME . HOSTNAME_SETTING . PATH . $row['url'],
        'kind'     => (string) $row['kind'],
        'language' => in_array($language, array('tr', 'en'), true) ? $language : pg_tr_source_language(),
        'date'     => (int) $row['date'],
        'summary'  => (mb_strlen($summary) > 200) ? rtrim(mb_substr($summary, 0, 200)) . '…' : $summary,
        'keywords' => array_slice(array_values($words), 0, 8),
    );
}

/**
 * Narrows the lists of this request: what each batch of open rows goes through
 * before it is counted and told. Set for one reading, taken away after it.
 *
 * @param callable|null|false $rows false only asks
 * @return callable|null
 */
function pg_site_content_narrow($rows = false)
{
    static $kept = null;

    if ($rows !== false) {
        $kept = $rows;
    }

    return $kept;
}

/**
 * The site's published content, a page at a time: the newest in the index
 * first and then what the site search leaves out, or, for a subject or a
 * text, the nearest first.
 *
 * @param string $about '' for all of it
 * @param int    $limit
 * @param int    $after next of the page before, 0 for the first; below 0 past
 *                      the index
 * @return array rows (pg_site_content_present()), next (0 when there is no more)
 */
function pg_site_content_list($about, $limit, $after = 0)
{
    $folders = pg_site_content_folders();
    $lists = null;
    $rows = array();
    $next = 0;
    $narrow = pg_site_content_narrow() ?? 'array_values';

    if (trim((string) $about) !== '') {
        $near = $narrow(pg_site_content_nearest($about, $folders));
        $after = max(0, $after);
        $rows = array_slice($near, $after, $limit);
        $next = (count($near) > $after + $limit) ? $after + $limit : 0;
    } else {
        // Rows of the index that are not open now are passed over, so more
        // are read until the page is full.
        $past = ($after < 0) ? -1 - $after : 0;

        while ($after >= 0) {
            $read = pg_site_content_rows($folders, ($after > 0) ? 'search_items.id < ?' : '', ($after > 0) ? array($after) : array(), 'ORDER BY search_items.id DESC LIMIT 100', '', 700);

            foreach ($narrow(pg_site_content_open($read, $folders, $lists)) as $row) {
                if (count($rows) === $limit) {
                    $next = (int) $rows[$limit - 1]['id'];
                    break 2;
                }

                $rows[] = $row;
            }

            $after = (count($read) === 100) ? (int) $read[count($read) - 1]['id'] : -1;
        }

        if ($next === 0) {
            $rest = $narrow(pg_site_content_unticked($folders));
            $some = array_slice($rest, $past, $limit - count($rows));
            $rows = array_merge($rows, $some);
            $next = (count($rest) > $past + count($some)) ? -1 - $past - count($some) : 0;
        }
    }

    return array('next' => $next, 'rows' => array_map('pg_site_content_present', $rows));
}

/**
 * The open rows nearest to a subject or a text: by the site search's own
 * score, a title that says the subject before one that does not. What the
 * search leaves out has no score and comes after what has an equal title.
 */
function pg_site_content_nearest($about, $folders)
{
    $match = pg_search_index_match(pg_site_content_query($about));

    if ($match === null) {
        return array();
    }

    $rows = pg_site_content_open(pg_site_content_rows($folders, '(' . $match['where'] . ')', $match['params'], 'ORDER BY score DESC, search_items.id DESC LIMIT ' . PG_SITE_CONTENT_NEAR_ROWS, $match['score'], 700), $folders);
    $words = array_slice(pg_site_content_words(mb_substr((string) $about, 0, 200)), 0, 12);
    $asked = array_map(function ($word) {
        return (mb_strlen($word) >= 7) ? mb_substr($word, 0, -2) : $word;
    }, array_slice(pg_site_content_words(mb_substr((string) $about, 0, 8000)), 0, 40));

    foreach (pg_site_content_unticked($folders) as $row) {
        $said = ' ' . pg_search_order_fold($row['title'] . ' ' . $row['content']);

        foreach ($asked as $word) {
            // The start of a word, as the search's own query has it.
            if (strpos($said, ' ' . $word) !== false) {
                $rows[] = $row;
                break;
            }
        }
    }

    foreach ($rows as $at => $row) {
        $rows[$at]['place'] = array(round(pg_site_content_near($words, pg_site_content_words($row['title'])), 1), -$at);
    }

    usort($rows, function ($a, $b) {
        return ($a['place'] == $b['place']) ? 0 : (($a['place'] < $b['place']) ? 1 : -1);
    });

    return array_slice($rows, 0, PG_SITE_CONTENT_NEAR_ROWS);
}

/**
 * The articles of the site on the subject of a new one, in its language, the
 * nearest first. Every title of the index is compared, the records of the
 * last two days as they stand, which the index may not hold yet, and what the
 * site search leaves out.
 *
 * @param string $title the new article's title, or its subject
 * @param string $text  its text, '' when there is none yet
 * @param int    $now
 * @return array[] at most 3, pg_site_content_present() with near
 */
function pg_site_content_look($title, $text, $now)
{
    $words = pg_site_content_words($title);
    $folders = $words ? pg_site_content_folders() : array();

    if (!$folders) {
        return array();
    }

    $lists = pg_search_open_lists();
    $rows = pg_site_content_fresh($lists, $folders, $now);
    // A record that stands among them is not read from the index as well,
    // where it may have the title and the text it had before.
    foreach (pg_site_content_unticked($folders) as $row) {
        $rows[] = array('fresh' => true) + $row;
    }

    $now_known = array_column($rows, 'url', 'url');
    $rows = array_merge($rows, array_filter(pg_site_content_rows($folders, '', array(), 'ORDER BY search_items.id DESC LIMIT ' . PG_SITE_CONTENT_LOOK_TITLES), function ($row) use ($now_known) {
        return !isset($now_known[$row['url']]);
    }));
    $often = array();
    $close = array();

    foreach ($rows as $at => $row) {
        $rows[$at]['words'] = pg_site_content_words($row['title']);

        foreach ($rows[$at]['words'] as $word) {
            $often[$word] = ($often[$word] ?? 0) + 1;
        }
    }

    foreach ($rows as $row) {
        $row['near'] = pg_site_content_near($words, $row['words'], $often);

        if (($row['near'] >= PG_SITE_CONTENT_CLOSE) && !isset($close[$row['url']])) {
            $close[$row['url']] = $row;
        }
    }

    usort($close, function ($a, $b) {
        return ($a['near'] == $b['near']) ? ((int) $b['id'] - (int) $a['id']) : (($a['near'] < $b['near']) ? 1 : -1);
    });
    $close = array_slice($close, 0, 20);
    $kept = pg_site_content_open(array_filter($close, function ($row) {
        return !isset($row['fresh']);
    }), $folders, $lists);
    $fresh = array_filter($close, function ($row) {
        return isset($row['fresh']);
    });
    $texts = $kept ? array_column((array) db_items("SELECT id, SUBSTR(content, 1, 20000) AS content FROM search_items WHERE id IN (" . implode(',', array_map('intval', array_column($kept, 'id'))) . ")"), 'content', 'id') : array();
    $out = array();

    foreach (array_merge($fresh, $kept) as $row) {
        $row['content'] = (string) ($row['content'] ?? ($texts[$row['id']] ?? ''));

        if (pg_site_content_same_subject($row['near'], $text, $row['fields'] ?? $row['content'])) {
            $out[] = array('near' => $row['near']) + pg_site_content_present($row);
        }
    }

    usort($out, function ($a, $b) {
        return ($a['near'] == $b['near']) ? 0 : (($a['near'] < $b['near']) ? 1 : -1);
    });

    return array_slice($out, 0, 3);
}

/**
 * The records written or changed lately that a list of the site shows now,
 * as rows of the index.
 */
function pg_site_content_fresh($lists, $folders, $now)
{
    $rows = array();

    foreach ($lists as $open) {
        $page = $open['page'];

        if (!isset($folders[(int) $page['page_folder']])
            || (pg_page_noindex_ready() && ((int) db_value("SELECT noindex FROM page WHERE page_id = '" . (int) $page['page_id'] . "'") !== 0))) {
            continue;
        }

        foreach (pg_search_open_list_records($open, 30, " AND (forms.last_modified_timestamp > '" . ((int) $now - PG_SITE_CONTENT_LOOK_BACK) . "')") as $record) {
            if (isset($rows[$record['url']])) {
                continue;
            }

            $values = (array) db_items(
                "SELECT form_fields.name, form_fields.rss_field, form_fields.office_use_only, form_data.data, form_data.type
                FROM form_data LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
                WHERE form_data.form_id = '" . (int) $record['id'] . "'
                ORDER BY form_fields.sort_order ASC, form_data.id ASC");
            $rows[$record['url']] = array('id' => 0, 'fresh' => true, 'date' => (int) $now) + pg_site_content_record_row($record['url'], $record, $open['view'], $values);
        }
    }

    return array_values($rows);
}
