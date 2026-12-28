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

    $language = pg_site_content_language($title . ' ' . $summary . ' ' . $text);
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
 * first, or, for a subject or a text, the nearest first.
 *
 * @param string $about '' for all of it
 * @param int    $limit
 * @param int    $after next of the page before, 0 for the first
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
        $rows = array_slice($near, $after, $limit);
        $next = (count($near) > $after + $limit) ? $after + $limit : 0;
    } else {
        // Rows of the index that are not open now are passed over, so more
        // are read until the page is full.
        do {
            $read = pg_site_content_rows($folders, ($after > 0) ? 'search_items.id < ?' : '', ($after > 0) ? array($after) : array(), 'ORDER BY search_items.id DESC LIMIT 100', '', 700);

            foreach ($narrow(pg_site_content_open($read, $folders, $lists)) as $row) {
                if (count($rows) === $limit) {
                    $next = (int) $rows[$limit - 1]['id'];
                    break 2;
                }

                $rows[] = $row;
            }

            $after = $read ? (int) $read[count($read) - 1]['id'] : 0;
        } while (count($read) === 100);
    }

    return array('next' => $next, 'rows' => array_map('pg_site_content_present', $rows));
}

/**
 * The open rows nearest to a subject or a text: by the site search's own
 * score, a title that says the subject before one that does not.
 */
function pg_site_content_nearest($about, $folders)
{
    $match = pg_search_index_match(pg_site_content_query($about));

    if ($match === null) {
        return array();
    }

    $rows = pg_site_content_open(pg_site_content_rows($folders, '(' . $match['where'] . ')', $match['params'], 'ORDER BY score DESC, search_items.id DESC LIMIT ' . PG_SITE_CONTENT_NEAR_ROWS, $match['score'], 700), $folders);
    $words = array_slice(pg_site_content_words(mb_substr((string) $about, 0, 200)), 0, 12);

    foreach ($rows as $at => $row) {
        $rows[$at]['place'] = array(round(pg_site_content_near($words, pg_site_content_words($row['title'])), 1), -$at);
    }

    usort($rows, function ($a, $b) {
        return ($a['place'] == $b['place']) ? 0 : (($a['place'] < $b['place']) ? 1 : -1);
    });

    return $rows;
}

/**
 * The articles of the site on the subject of a new one, in its language, the
 * nearest first. Every title of the index is compared, and the records of
 * the last two days as they stand, which the index may not hold yet.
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

        if (pg_site_content_same_subject($row['near'], $text, $row['content'])) {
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

            $values = pg_form_list_view_search_fields((array) db_items(
                "SELECT form_fields.name, form_fields.rss_field, form_fields.office_use_only, form_data.data, form_data.type
                FROM form_data LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
                WHERE form_data.form_id = '" . (int) $record['id'] . "'
                ORDER BY form_fields.sort_order ASC, form_data.id ASC"), false);
            $texts = pg_sw_search_index_record_texts($open['view'], $values, $record['reference_code']);
            $rows[$record['url']] = array(
                'id' => 0, 'url' => $record['url'], 'title' => $texts['title'], 'description' => $texts['description'], 'keywords' => '', 'page_meta_keywords' => '',
                'kind' => 'record', 'fresh' => true, 'date' => (int) $now,
                'content' => trim(html_entity_decode(strip_tags(str_replace('<', ' <', implode(' ', array_column($values, 'data')))), ENT_QUOTES, 'UTF-8')),
            );
        }
    }

    return array_values($rows);
}
