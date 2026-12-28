<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - the site search on a page served in another
 * language: the visual pages whose translated texts hold every typed word,
 * with i, I, ı and İ read as one letter.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** At most this many words of a search are compared. */
define('PG_TR_SEARCH_MAX_WORDS', 8);

/**
 * A text as the search compares it in PHP: lower case, i, I, ı and İ one
 * letter (_pg_search_fold()), and the marks of Latin letters dropped as the
 * database's collation drops them (ş as s, ü as u), so a row the query read
 * is not lost here. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_tr_search_fold($text)
{
    return pg_transliterate_to_ascii(_pg_search_fold($text));
}

/**
 * The words of a search typed on a page in another language: the text cut at
 * spaces, a quoted phrase kept whole, operators and lone signs dropped, each
 * word once (compared folded), at most eight. Every word comes with its
 * readings of pg_search_i_variants() for the database, whose collation keeps
 * ı apart from i. Pure.
 *
 * @param string $query
 * @return array of array('text' => string, 'readings' => string[])
 */
function pg_tr_search_words($query)
{
    if (!preg_match_all('/"([^"]*)"|(\S+)/u', (string) $query, $matches, PREG_SET_ORDER)) {
        return array();
    }

    $out = array();
    $seen = array();

    foreach ($matches as $m) {
        $text = _pg_search_phrase_text(isset($m[2]) && ($m[2] !== '') ? $m[2] : $m[1]);
        $key = pg_tr_search_fold($text);

        if (($text === '') || isset($seen[$key])) {
            continue;
        }

        $seen[$key] = true;
        $out[] = array('text' => $text, 'readings' => pg_search_i_variants($text));

        if (count($out) >= PG_TR_SEARCH_MAX_WORDS) {
            break;
        }
    }

    return $out;
}

/**
 * The SQL condition a translated text must meet to be read for a search: any
 * reading of any word inside it; '' without words.
 *
 * @param string $column
 * @param array  $words pg_tr_search_words()
 * @return string
 */
function pg_tr_search_like_sql($column, array $words)
{
    $likes = array();

    foreach ($words as $word) {
        foreach ($word['readings'] as $reading) {
            $likes[] = $column . " LIKE '%" . e(escape_like($reading)) . "%'";
        }
    }

    return $likes ? '(' . implode(' OR ', array_unique($likes)) . ')' : '';
}

/**
 * The items (pages, products) a search finds among the translated texts read
 * for it, best first. An item is found when every word is in its texts taken
 * together. The items holding the whole typed phrase come first; then the
 * most hits, a hit in the 'seo' part (a page's title and description, a
 * product's name line, title and keywords) counting three times; then the
 * key in natural order. Compared folded (pg_tr_search_fold()). Pure.
 *
 * @param array $texts key => array('seo' => string, 'body' => string), plain text
 * @param array $words pg_tr_search_words()
 * @return array the keys
 */
function pg_tr_search_rank(array $texts, array $words)
{
    if (!$words) {
        return array();
    }

    $folded_words = array();

    foreach ($words as $word) {
        $folded_words[] = pg_tr_search_fold($word['text']);
    }

    $phrase = implode(' ', $folded_words);
    $rows = array();

    foreach ($texts as $key => $text) {
        $seo = pg_tr_search_fold(isset($text['seo']) ? $text['seo'] : '');
        $body = pg_tr_search_fold(isset($text['body']) ? $text['body'] : '');
        $hits = 0;

        foreach ($folded_words as $word) {
            $found = 3 * mb_substr_count($seo, $word) + mb_substr_count($body, $word);

            if ($found === 0) {
                continue 2;
            }

            $hits += $found;
        }

        $whole = (count($folded_words) < 2) || (mb_strpos($seo . "\n" . $body, $phrase) !== false);
        $rows[] = array($key, $whole ? 1 : 0, $hits);
    }

    usort($rows, function ($a, $b) {
        if ($a[1] !== $b[1]) {
            return $b[1] - $a[1];
        }

        if ($a[2] !== $b[2]) {
            return $b[2] - $a[2];
        }

        return strnatcmp((string) $a[0], (string) $b[0]);
    });

    $out = array();

    foreach ($rows as $row) {
        $out[] = $row[0];
    }

    return $out;
}

/**
 * The words an excerpt is centred on: the whole phrase where the text holds
 * it, else the first word the text holds, else the typed text. Pure.
 *
 * @param string $text plain text
 * @param array  $words pg_tr_search_words()
 * @param string $query
 * @return string
 */
function pg_tr_search_excerpt_needle($text, array $words, $query)
{
    $candidates = array();

    if (count($words) > 1) {
        $candidates[] = implode(' ', array_map(function ($w) { return $w['text']; }, $words));
    }

    foreach ($words as $word) {
        foreach ($word['readings'] as $reading) {
            $candidates[] = $reading;
        }
    }

    foreach ($candidates as $needle) {
        if (mb_stripos((string) $text, $needle) !== false) {
            return $needle;
        }
    }

    return (string) $query;
}

/**
 * The site search on a page served in another language: the visual pages
 * whose translated texts (body, title, description) hold every word, best
 * first. What the visitor may see is the caller's to check.
 *
 * @param string $query
 * @param int    $limit
 * @return array of array(page_id, name, folder_id, title, excerpt)
 */
function pg_tr_search_pages_find($query, $limit = 100)
{
    $language = pg_tr_language();
    $words = pg_tr_search_words($query);

    if (($language === '') || !$words) {
        return array();
    }

    $rows = db_items("SELECT u.owner_id AS page_id, u.owner_type, t.text
                      FROM translations t
                      INNER JOIN translation_uses u ON u.string_id = t.string_id
                      WHERE t.language = '" . e($language) . "'
                        AND u.owner_type IN ('page', 'page_seo')
                        AND " . pg_tr_search_like_sql('t.text', $words) . "
                      LIMIT 2000");

    $texts = array();

    foreach ((array) $rows as $row) {
        $pid = (int) $row['page_id'];
        $plain = html_entity_decode(strip_tags((string) $row['text']), ENT_QUOTES, 'UTF-8');
        $part = ($row['owner_type'] === 'page_seo') ? 'seo' : 'body';

        if (!isset($texts[$pid])) {
            $texts[$pid] = array('seo' => '', 'body' => '');
        }

        $texts[$pid][$part] .= ($texts[$pid][$part] === '' ? '' : "\n") . $plain;
    }

    $ranked = pg_tr_search_rank($texts, $words);

    if (!$ranked) {
        return array();
    }

    $binned = function_exists('pg_designer_not_binned_sql') ? pg_designer_not_binned_sql('page.page_folder') : '';
    $pages = db_items("SELECT page.page_id, page.page_name, page.page_folder, page.page_title, page.page_meta_description
                       FROM page
                       LEFT JOIN folder ON page.page_folder = folder.folder_id
                       WHERE page.page_search = '1' AND folder.folder_archived = '0'
                         AND page.page_id IN (" . implode(',', array_map('intval', $ranked)) . ")$binned", 'page_id');

    $out = array();

    foreach ($ranked as $pid) {
        if (!isset($pages[$pid])) {
            continue;
        }

        $page = $pages[$pid];
        $description = pg_tr_render_text((string) $page['page_meta_description'], 'text', 'seo');
        $excerpt = ($description !== (string) $page['page_meta_description']) ? $description : '';
        $body = $texts[$pid]['body'];

        if (($excerpt === '') && ($body !== '')) {
            $excerpt = function_exists('_pg_sw_snippet') ? _pg_sw_snippet($body, pg_tr_search_excerpt_needle($body, $words, $query)) : mb_substr($body, 0, 200);
        }

        $out[] = array(
            'page_id'   => (int) $pid,
            'name'      => (string) $page['page_name'],
            'folder_id' => (int) $page['page_folder'],
            'title'     => (string) $page['page_title'],
            'excerpt'   => $excerpt,
        );

        if (count($out) >= $limit) {
            break;
        }
    }

    return $out;
}

/**
 * The part of a product's or product group's text a translated field belongs
 * to for the ranking: the lines read as its name (short_description, and a
 * group's name), its title and keywords count as 'seo', the rest as 'body'.
 * A field stored in several texts ("full_description#2", "details@3#0") is
 * read by its base.
 * Pure.
 *
 * @param string $field translation_uses.field
 * @return string 'seo' or 'body'
 */
function pg_tr_search_catalog_part($field)
{
    $base = preg_replace('~[@#].*$~', '', (string) $field);

    return in_array($base, array('name', 'short_description', 'title', 'keywords'), true) ? 'seo' : 'body';
}

/**
 * The translated texts of the catalog, as pg_tr_search_rank() reads them:
 * keyed "product:<id>" or "product_group:<id>", HTML dropped. Pure.
 *
 * @param array $rows array(owner_type, owner_id, field, text)
 * @return array key => array('seo' => string, 'body' => string)
 */
function pg_tr_search_catalog_texts(array $rows)
{
    $texts = array();

    foreach ($rows as $row) {
        $key = $row['owner_type'] . ':' . (int) $row['owner_id'];
        $plain = html_entity_decode(strip_tags((string) $row['text']), ENT_QUOTES, 'UTF-8');
        $part = pg_tr_search_catalog_part($row['field']);

        if (!isset($texts[$key])) {
            $texts[$key] = array('seo' => '', 'body' => '');
        }

        $texts[$key][$part] .= ($texts[$key][$part] === '' ? '' : "\n") . $plain;
    }

    return $texts;
}

/**
 * The site and catalog search on a page served in another language: the
 * products and product groups whose translated texts hold every word, best
 * first. Which of them may be listed (enabled, inside the searched group) is
 * the caller's to check.
 *
 * @param string $query
 * @param int    $limit
 * @return string[] "product:<id>" and "product_group:<id>" keys
 */
function pg_tr_search_catalog_find($query, $limit = 100)
{
    $language = pg_tr_language();
    $words = pg_tr_search_words($query);

    if (($language === '') || !$words) {
        return array();
    }

    $rows = db_items("SELECT u.owner_type, u.owner_id, u.field, t.text
                      FROM translations t
                      INNER JOIN translation_uses u ON u.string_id = t.string_id
                      WHERE t.language = '" . e($language) . "'
                        AND u.owner_type IN ('product', 'product_group')
                        AND " . pg_tr_search_like_sql('t.text', $words) . "
                      LIMIT 2000");

    return array_slice(pg_tr_search_rank(pg_tr_search_catalog_texts((array) $rows), $words), 0, (int) $limit);
}

/**
 * The texts a shop's search typed on a page in another language looks for,
 * as the source search does (pg_product_search_where()): the whole text, and
 * each word where several are typed. Pure.
 *
 * @param string $query
 * @return array the text => as pg_tr_search_fold() compares it
 */
function pg_tr_search_shop_terms($query)
{
    $terms = array();

    foreach (array_merge(array(pg_list_search_phrase($query)), pg_product_search_words($query)) as $term) {
        $folded = trim((string) preg_replace('/\s+/u', ' ', pg_tr_search_fold($term)));

        if ($folded !== '') {
            $terms[$term] = $folded;
        }
    }

    return $terms;
}

/**
 * What one translated text finds in the shop's search: the product, the
 * product group or the attribute option it belongs to, for each term it
 * holds. Read are the fields the source search reads, so a text finds the
 * same things in every language. Pure.
 *
 * @param array $row   owner_type, owner_id, field, text
 * @param array $terms pg_tr_search_shop_terms()
 * @return array of array(term, 'products' | 'groups' | 'options', id)
 */
function pg_tr_search_shop_row(array $row, array $terms)
{
    $base = preg_replace('~[@#].*$~', '', (string) $row['field']);
    $id = (int) $row['owner_id'];

    if ($row['owner_type'] === 'product') {
        $kind = in_array($base, array('short_description', 'full_description', 'details', 'keywords', 'meta_description'), true) ? 'products' : '';
    } elseif ($row['owner_type'] === 'product_group') {
        $kind = in_array($base, array('name', 'short_description'), true) ? 'groups' : '';
    } else {
        $kind = preg_match('~^option:(\d+)$~', $base, $m) ? 'options' : '';
        $id = $kind ? (int) $m[1] : 0;
    }

    if ($kind === '') {
        return array();
    }

    $text = html_entity_decode(strip_tags((string) $row['text']), ENT_QUOTES, 'UTF-8');
    $text = (string) preg_replace('/\s+/u', ' ', pg_tr_search_fold($text));
    $hits = array();

    foreach ($terms as $term => $folded) {
        if (strpos($text, $folded) !== false) {
            $hits[] = array((string) $term, $kind, $id);
        }
    }

    return $hits;
}

/**
 * Whether a field still holds the source text a translation was made of;
 * where it does not, the page shows the field's new words and not the
 * translation. Compared without markup and spaces. Pure.
 *
 * @param string $current the field as it is stored now, HTML or plain
 * @param string $source  translation_strings.source_text
 * @return bool
 */
function pg_tr_search_source_held($current, $source)
{
    $flat = function ($text) {
        return (string) preg_replace('/[\s\x{00A0}]+/u', '', html_entity_decode($text, ENT_QUOTES, 'UTF-8'));
    };
    $source = $flat(strip_tags((string) $source));

    // The second place is an attribute of the HTML (an alt text).
    return ($source !== '')
        && ((strpos($flat(strip_tags((string) $current)), $source) !== false) || (strpos($flat((string) $current), $source) !== false));
}

/**
 * What the shop's search finds in the translated texts of a page served in
 * another language, by its terms (pg_tr_search_shop_terms()). Every text of
 * the catalog is looked at, 2,000 matches at a time. Which of the products
 * and groups may be listed is the caller's to check.
 *
 * @param string $query
 * @return array term => array('products' => ids, 'groups' => ids,
 *               'options' => attribute option ids), a kind only when found
 */
function pg_tr_search_shop_find($query)
{
    $terms = pg_tr_search_shop_terms($query);
    $words = pg_tr_search_words(pg_list_search_phrase($query));
    $language = pg_tr_language();

    if (($language === '') || !$terms || !$words) {
        return array();
    }

    $found = array();
    $after = 0;

    do {
        $rows = (array) db_items("SELECT u.id, u.owner_type, u.owner_id, u.field, u.seen_at, u.string_id, t.text
                                  FROM translation_uses u
                                  INNER JOIN translations t ON t.string_id = u.string_id AND t.language = '" . e($language) . "'
                                  WHERE u.owner_type IN ('product', 'product_group', 'attribute')
                                    AND u.id > '$after'
                                    AND " . pg_tr_search_like_sql('t.text', $words) . "
                                  ORDER BY u.id
                                  LIMIT 2000");
        $hits = array();

        foreach ($rows as $key => $row) {
            $after = (int) $row['id'];
            $row_hits = pg_tr_search_shop_row($row, $terms);

            if ($row_hits) {
                $hits[$key] = $row_hits;
            }
        }

        foreach (array_diff_key($hits, pg_tr_search_shop_stale(array_intersect_key($rows, $hits))) as $row_hits) {
            foreach ($row_hits as $hit) {
                $found[$hit[0]][$hit[1]][$hit[2]] = $hit[2];
            }
        }
    } while (count($rows) === 2000);

    return array_map(function ($kinds) { return array_map('array_values', $kinds); }, $found);
}

/**
 * The rows of pg_tr_search_shop_find() whose field was changed after its
 * texts were read and no longer holds the translated one: with no
 * translation engine a save does not read an item again.
 *
 * @param array $rows key => id, owner_type, owner_id, field, seen_at, string_id
 * @return array key => true
 */
function pg_tr_search_shop_stale(array $rows)
{
    $tables = array('product' => 'products', 'product_group' => 'product_groups', 'attribute' => 'product_attribute_options');
    $asked = array();
    $stale = array();

    // An option has no time of its last change, so it is always looked at.
    foreach ($tables as $type => $table) {
        $ids = array();

        foreach ($rows as $key => $row) {
            if ($row['owner_type'] === $type) {
                $ids[$key] = ($type === 'attribute') ? (int) substr($row['field'], strlen('option:')) : (int) $row['owner_id'];
            }
        }

        if (!$ids) {
            continue;
        }

        $changed = ($type === 'attribute') ? array() : (array) db_items("SELECT id, timestamp FROM $table WHERE id IN (" . implode(',', array_unique($ids)) . ")", 'id');

        foreach ($ids as $key => $id) {
            if (($type === 'attribute') || !isset($changed[$id]) || ((int) $changed[$id]['timestamp'] > (int) $rows[$key]['seen_at'])) {
                $base = ($type === 'attribute') ? 'label' : preg_replace('~[@#].*$~', '', $rows[$key]['field']);
                $asked[$type][$base][$key] = $id;
            }
        }
    }

    foreach ($asked as $type => $fields) {
        foreach ($fields as $field => $ids) {
            $strings = array();

            foreach ($ids as $key => $id) {
                $strings[] = (int) $rows[$key]['string_id'];
            }

            $sources = (array) db_items("SELECT id, source_text FROM translation_strings WHERE id IN (" . implode(',', array_unique($strings)) . ")", 'id');
            $current = (array) db_items("SELECT id, $field AS text FROM {$tables[$type]} WHERE id IN (" . implode(',', array_unique($ids)) . ")", 'id');

            foreach ($ids as $key => $id) {
                $string_id = (int) $rows[$key]['string_id'];

                if (!isset($current[$id], $sources[$string_id]) || !pg_tr_search_source_held($current[$id]['text'], $sources[$string_id]['source_text'])) {
                    $stale[$key] = true;
                }
            }
        }
    }

    return $stale;
}

/**
 * The record a form_records use belongs to, from its field
 * ("r<record>:<form field>", maybe "#n" or "@n#n" after it); 0 when the
 * field names none. Pure.
 *
 * @param string $field translation_uses.field
 * @return int forms.id
 */
function pg_tr_search_record_id($field)
{
    return preg_match('~^r(\d+):~', (string) $field, $m) ? (int) $m[1] : 0;
}

/**
 * The translated texts of form records, as pg_tr_search_rank() reads them:
 * keyed by record id, every field in the body (which field names a record
 * is the record view's to say). Pure.
 *
 * @param array $rows array(field, text)
 * @return array record id => array('seo' => '', 'body' => string)
 */
function pg_tr_search_record_texts(array $rows)
{
    $texts = array();

    foreach ($rows as $row) {
        $id = pg_tr_search_record_id($row['field']);

        if ($id <= 0) {
            continue;
        }

        $plain = html_entity_decode(strip_tags((string) $row['text']), ENT_QUOTES, 'UTF-8');

        if (!isset($texts[$id])) {
            $texts[$id] = array('seo' => '', 'body' => '');
        }

        $texts[$id]['body'] .= ($texts[$id]['body'] === '' ? '' : "\n") . $plain;
    }

    return $texts;
}

/**
 * Whether a search item is a record's: its address is the record's on the
 * item's page, by address name or by reference code, as
 * pg_sw_search_index_record_url() writes it. Pure.
 *
 * @param string $url       search_items.url
 * @param string $page_name the item's page
 * @param array  $record    reference_code, address_name
 * @return bool
 */
function pg_tr_search_record_item_matches($url, $page_name, array $record)
{
    $url = (string) $url;
    $base = encode_url_path((string) $page_name);
    $code = trim((string) $record['reference_code']);
    $name = trim((string) $record['address_name']);

    if (($code !== '') && ($url === $base . '?r=' . rawurlencode($code))) {
        return true;
    }

    return ($name !== '') && ($url === $base . '/' . encode_url_path($name));
}

/**
 * The site search on a page served in another language: the form records
 * whose translated texts hold every word, best first.
 *
 * @param string $query
 * @param int    $limit
 * @return int[] forms.id
 */
function pg_tr_search_records_find($query, $limit = 100)
{
    $language = pg_tr_language();
    $words = pg_tr_search_words($query);

    if (($language === '') || !$words) {
        return array();
    }

    $rows = db_items("SELECT u.field, t.text
                      FROM translations t
                      INNER JOIN translation_uses u ON u.string_id = t.string_id
                      WHERE t.language = '" . e($language) . "'
                        AND u.owner_type = 'form_records'
                        AND " . pg_tr_search_like_sql('t.text', $words) . "
                      LIMIT 2000");

    return array_slice(pg_tr_search_rank(pg_tr_search_record_texts((array) $rows), $words), 0, (int) $limit);
}

/**
 * The search index items of the records a translated search found, in the
 * records' order: only a record the index holds is listed, at that item's
 * address, and only where the caller's fence lets the item through.
 *
 * @param int[]  $record_ids pg_tr_search_records_find()
 * @param string $fence      SQL on search_items ending in "AND " or ''
 *                           (the visitor's folders), written as it is
 * @param string $live       SQL starting with " AND " (pg_search_items_live_sql())
 * @return array search_items rows (url, title, description, page_id,
 *               page_name, page_title)
 */
function pg_tr_search_record_items(array $record_ids, $fence, $live)
{
    $ids = array_values(array_filter(array_map('intval', $record_ids)));

    if (!$ids) {
        return array();
    }

    $records = db_items("SELECT id, reference_code, address_name FROM forms
                         WHERE id IN (" . implode(',', $ids) . ") AND complete = '1'", 'id');

    $likes = array();

    foreach ((array) $records as $record) {
        if (trim((string) $record['reference_code']) !== '') {
            $likes[] = "search_items.url LIKE '%?r=" . e(escape_like(rawurlencode(trim((string) $record['reference_code'])))) . "'";
        }

        if (trim((string) $record['address_name']) !== '') {
            $likes[] = "search_items.url LIKE '%/" . e(escape_like(encode_url_path(trim((string) $record['address_name'])))) . "'";
        }
    }

    if (!$likes) {
        return array();
    }

    $items = db_items("SELECT search_items.url, search_items.title, search_items.description, search_items.page_id,
                              sp.page_name, sp.page_title
                       FROM search_items LEFT JOIN page AS sp ON sp.page_id = search_items.page_id
                       WHERE $fence (" . implode(' OR ', $likes) . ")$live
                       LIMIT 500");

    $out = array();

    foreach ($ids as $id) {
        if (!isset($records[$id])) {
            continue;
        }

        foreach ((array) $items as $item) {
            if (pg_tr_search_record_item_matches($item['url'], (string) $item['page_name'], $records[$id])) {
                $out[] = $item;
            }
        }
    }

    return $out;
}

/**
 * The form field a form_records use belongs to, from its field name
 * (r<record>:<field>, a rich text's parts with a suffix); 0 for other field
 * names. Pure.
 *
 * @param string $field translation_uses.field
 * @return int form_fields.id
 */
function pg_tr_search_record_field_id($field)
{
    return preg_match('~^r\d+:(\d+)~', (string) $field, $m) ? (int) $m[1] : 0;
}

/**
 * The records a list's own search box finds among translated record texts:
 * only the texts of the fields the box searches are read, and a record is
 * found when every word is in them taken together. Pure.
 *
 * @param array $rows      array(field, text)
 * @param int[] $field_ids the fields the box searches
 * @param array $words     pg_tr_search_words()
 * @return int[] forms.id, best first
 */
function pg_tr_search_list_record_ids(array $rows, array $field_ids, array $words)
{
    $fields = array_flip(array_map('intval', $field_ids));
    $kept = array();

    foreach ($rows as $row) {
        if (isset($fields[pg_tr_search_record_field_id($row['field'])])) {
            $kept[] = $row;
        }
    }

    return array_map('intval', pg_tr_search_rank(pg_tr_search_record_texts($kept), $words));
}

/**
 * A list's own search box on a page served in another language: the records
 * of a form whose translated texts, in the fields the box searches, hold
 * every typed word.
 *
 * @param int    $form_page_id custom form page
 * @param int[]  $field_ids    the fields the box searches
 * @param string $query
 * @return int[] forms.id
 */
function pg_tr_search_list_records_find($form_page_id, array $field_ids, $query)
{
    $language = pg_tr_language();
    $words = pg_tr_search_words($query);
    $form_page_id = (int) $form_page_id;

    if (($language === '') || !$words || ($form_page_id <= 0) || !$field_ids) {
        return array();
    }

    $rows = db_items("SELECT u.field, t.text
                      FROM translations t
                      INNER JOIN translation_uses u ON u.string_id = t.string_id
                      WHERE t.language = '" . e($language) . "'
                        AND u.owner_type = 'form_records'
                        AND u.owner_id = '$form_page_id'
                        AND " . pg_tr_search_like_sql('t.text', $words) . "
                      LIMIT 2000");

    return pg_tr_search_list_record_ids((array) $rows, $field_ids, $words);
}
