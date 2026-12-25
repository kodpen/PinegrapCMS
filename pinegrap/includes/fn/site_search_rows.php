<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rows of a record (a "Record rows" field, collection_rows.php) in the
 * record's site search entry: what of them the entry holds, which records'
 * entries a changed or deleted row makes due, and the records a search on a
 * page in another language finds by a row's translated text.
 *
 * Which rows a page shows is not decided here: the index draws the page's
 * own list of them as a visitor who is not signed in.
 *
 * Loaded where it is needed, not by functions.php.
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
 * The values of a list's rows without those of fields for office use only.
 * Pure.
 *
 * @param array $data_rows form_data rows with field_office_use
 * @return array
 */
function pg_search_rows_open_data($data_rows)
{
    return array_values(array_filter((array) $data_rows, function ($row) {
        return empty($row['field_office_use']);
    }));
}

/**
 * A list's row template that prints no field for office use only. A
 * condition on such a field still reads it (its carrier,
 * widgets_finish.php), so a part the page hides stays hidden. Pure.
 *
 * @param string $template
 * @param array  $data_rows form_data rows as the list reads them
 * @return string
 */
function pg_search_rows_open_template($template, $data_rows)
{
    $names = array();

    foreach (pg_sw_index_form_data(array_filter((array) $data_rows, function ($row) {
        return !empty($row['field_office_use']);
    })) as $fields) {
        $names += $fields;
    }

    if (!$names) {
        return $template;
    }

    return preg_replace_callback('/(<!--pg-cv:[^>]*-->)?\^\^(.*?)\^\^(%%.*?%%)?/', function ($token) use ($names) {
        return (($token[1] === '') && isset($names[mb_strtolower(trim($token[2]), 'UTF-8')])) ? '' : $token[0];
    }, (string) $template);
}

/**
 * The Record rows fields: of which form's records, with the rows of which.
 *
 * @return array[] id, page_id, reference_page_id
 */
function pg_search_rows_fields()
{
    if (!pg_coll_ready()) {
        return array();
    }

    return (array) db_items(
        "SELECT id, page_id, reference_page_id
        FROM form_fields
        WHERE (collection_kind = 'rows') AND (type = 'text box') AND (reference_page_id > 0)");
}

/**
 * The newest change among each record's rows. Pure.
 *
 * @param array $lists   rows: reference_code (the record's), data (its rows'
 *                       codes)
 * @param array $changed row's reference code => time it changed
 * @return array record's reference code => time
 */
function pg_search_rows_newest(array $lists, array $changed)
{
    $times = array();

    foreach ($lists as $list) {
        foreach (pg_coll_rows_codes($list['data']) as $code) {
            if (isset($changed[$code])) {
                $parent = (string) $list['reference_code'];
                $times[$parent] = max($times[$parent] ?? 0, (int) $changed[$code]);
            }
        }
    }

    return $times;
}

/**
 * The records one of whose rows changed since the oldest entry of the index
 * was written, read once a run. Each field's lists are read once, however
 * many rows changed.
 *
 * @return array record's reference code => time of its rows' newest change
 */
function pg_search_rows_changed()
{
    static $times = null;

    if ($times !== null) {
        return $times;
    }

    $times = array();
    $since = (int) db_value("SELECT MIN(timestamp) FROM search_items");

    foreach (pg_search_rows_fields() as $field) {
        $changed = array();

        foreach ((array) db_items(
            "SELECT reference_code, last_modified_timestamp
            FROM forms
            WHERE (page_id = '" . (int) $field['reference_page_id'] . "') AND (last_modified_timestamp > '" . $since . "')") as $row) {
            $changed[(string) $row['reference_code']] = (int) $row['last_modified_timestamp'];
        }

        if (!$changed) {
            continue;
        }

        $lists = (array) db_items(
            "SELECT forms.reference_code, form_data.data
            FROM form_data
            INNER JOIN forms ON forms.id = form_data.form_id
            WHERE (form_data.form_field_id = '" . (int) $field['id'] . "') AND (form_data.data != '')");

        foreach (pg_search_rows_newest($lists, $changed) as $code => $time) {
            $times[$code] = max($times[$code] ?? 0, $time);
        }
    }

    return $times;
}

/**
 * forms rows with the time of their rows' newest change where that is the
 * later one. Pure.
 *
 * @param array $forms reference_code, last_modified_timestamp
 * @param array $times pg_search_rows_changed()
 * @return array
 */
function pg_search_rows_dated($forms, array $times)
{
    foreach ((array) $forms as $i => $form) {
        $forms[$i]['last_modified_timestamp'] = max((int) $form['last_modified_timestamp'], $times[(string) $form['reference_code']] ?? 0);
    }

    return (array) $forms;
}

/**
 * Note that a row of a record was deleted, before the quick update of the
 * index next runs: nothing else tells, since the record keeps the row's code
 * and its own time. A row deleted with its record, or by the record's own
 * save, stands in no list any more.
 *
 * @param int    $page_id the row's form
 * @param string $code    the row's reference code
 */
function pg_search_rows_deleted($page_id, $code)
{
    static $fields = null;

    if ($fields === null) {
        $fields = pg_search_rows_fields();
    }

    foreach ($fields as $field) {
        if (((int) $field['reference_page_id'] !== (int) $page_id) || ((string) $code === '')) {
            continue;
        }

        foreach ((array) db_values(
            "SELECT forms.reference_code
            FROM form_data
            INNER JOIN forms ON forms.id = form_data.form_id
            WHERE (form_data.form_field_id = '" . (int) $field['id'] . "')
                AND " . pg_coll_reference_holds_sql('form_data.data', $code)) as $parent) {
            // The text column holds some 5,900 codes; what comes past them
            // waits for the daily pass.
            db_q(
                "INSERT INTO config_text (name, value) VALUES ('search_rows_due', ?)
                ON DUPLICATE KEY UPDATE value = IF(FIND_IN_SET(VALUES(value), value) OR (LENGTH(value) > 65000), value, CONCAT(value, ',', VALUES(value)))",
                array((string) $parent));
        }
    }
}

/**
 * The records pg_search_rows_deleted() noted, forgotten here. One noted
 * while they are read stays for the next run.
 *
 * @return array reference code => true
 */
function pg_search_rows_due()
{
    if (!pg_schema_has('config_text')) {
        return array();
    }

    $value = (string) db_value("SELECT value FROM config_text WHERE name = 'search_rows_due'");

    if ($value === '') {
        return array();
    }

    db_q("DELETE FROM config_text WHERE (name = 'search_rows_due') AND (value = ?)", array($value));

    return array_fill_keys(explode(',', $value), true);
}

/**
 * The forms whose records a page lists as rows of the record it shows, in
 * the language it is served in.
 *
 * @param int $page_id
 * @return array form page id => true
 */
function pg_search_rows_page_forms($page_id)
{
    $forms = array();

    foreach (pg_sw_page_widgets((int) $page_id) as $widget) {
        $cfg = $widget['cfg'];

        if (in_array((string) ($cfg['regionType'] ?? ''), pg_sw_form_list_types(), true)
            && !empty($cfg['translate_records']) && pg_coll_rows_lists_shown($cfg['filters'] ?? array())) {
            $forms[pg_sw_form_widget_form_page_id($cfg)] = true;
        }
    }

    return $forms;
}

/**
 * Whether an entry holds a text as whole words: what a row's translation was
 * made from. A row its page hides, or a field it does not print, is not in
 * the entry. Pure.
 *
 * @param string $content search_items.content
 * @param string $source  the text as stored, HTML or plain
 * @return bool
 */
function pg_search_rows_entry_holds($content, $source)
{
    $plain = function ($text) {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string) $text)), ENT_QUOTES, 'UTF-8')));
    };
    $source = $plain($source);

    return ($source !== '')
        && (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($source, '/') . '(?![\p{L}\p{N}])/u', $plain($content)) === 1);
}

/**
 * Whether translated texts, taken together, hold every word searched, of
 * those whose source stands in the entry. Pure.
 *
 * @param string  $content search_items.content
 * @param array[] $texts   source_text, text (its translation)
 * @param array   $words   pg_tr_search_words()
 * @return bool
 */
function pg_search_rows_entry_found($content, array $texts, array $words)
{
    $held = array();

    foreach ($texts as $text) {
        if (pg_search_rows_entry_holds($content, $text['source_text'])) {
            $held[] = html_entity_decode(strip_tags((string) $text['text']), ENT_QUOTES, 'UTF-8');
        }
    }

    return $held && pg_tr_search_rank(array(array('seo' => '', 'body' => implode("\n", $held))), $words);
}

/**
 * The entries of the records found, on a page in another language, by the
 * translated texts of their rows, their own counted with them: only where
 * the record's page lists its rows in that language and its entry holds the
 * texts translated. The first hundred records.
 *
 * @param string $query
 * @param string $fence as pg_tr_search_record_items()
 * @param string $live  as pg_tr_search_record_items()
 * @return array search_items rows
 */
function pg_search_rows_translated($query, $fence, $live)
{
    $fields = pg_search_rows_fields();
    $words = $fields ? pg_tr_search_words($query) : array();

    if (!$words) {
        return array();
    }

    // Record id, a row's or a record's with rows => its texts with a word.
    $texts = array();
    $forms = array_unique(array_map('intval', array_merge(array_column($fields, 'reference_page_id'), array_column($fields, 'page_id'))));

    foreach ((array) db_items(
        "SELECT u.field, s.source_text, t.text
        FROM translations t
        INNER JOIN translation_uses u ON u.string_id = t.string_id
        INNER JOIN translation_strings s ON s.id = t.string_id
        WHERE (t.language = '" . e(pg_tr_language()) . "')
            AND (u.owner_type = 'form_records')
            AND (u.owner_id IN (" . implode(', ', $forms) . "))
            AND " . pg_tr_search_like_sql('t.text', $words) . "
        LIMIT 2000") as $row) {
        $texts[pg_tr_search_record_id($row['field'])][] = $row;
    }

    if (!$texts) {
        return array();
    }

    $rows = (array) db_items("SELECT id, page_id, reference_code FROM forms WHERE id IN (" . implode(', ', array_map('intval', array_keys($texts))) . ")", 'reference_code');

    // Record id => form of its rows => the rows with a word.
    $parents = array();

    foreach ($rows ? $fields : array() as $field) {
        foreach ((array) db_items("SELECT form_id, data FROM form_data WHERE (form_field_id = '" . (int) $field['id'] . "') AND (data != '')") as $list) {
            foreach (pg_coll_rows_codes($list['data']) as $code) {
                if (isset($rows[$code]) && ((int) $rows[$code]['page_id'] === (int) $field['reference_page_id'])) {
                    $parents[(int) $list['form_id']][(int) $field['reference_page_id']][] = (int) $rows[$code]['id'];
                }
            }
        }
    }

    $parents = array_slice($parents, 0, 100, true);
    $items = $parents ? pg_tr_search_record_items(array_keys($parents), $fence, $live) : array();

    if (!$items) {
        return array();
    }

    $urls = array();

    foreach ($items as $item) {
        $urls[] = "'" . e($item['url']) . "'";
    }

    $contents = (array) db_items("SELECT url, content FROM search_items WHERE url IN (" . implode(', ', $urls) . ")", 'url');
    $records = (array) db_items("SELECT id, reference_code, address_name FROM forms WHERE id IN (" . implode(', ', array_keys($parents)) . ")", 'id');
    $page_forms = array();
    $out = array();

    foreach ($items as $item) {
        $page_id = (int) $item['page_id'];
        $page_forms[$page_id] = $page_forms[$page_id] ?? pg_search_rows_page_forms($page_id);

        foreach ($records as $id => $record) {
            if (!pg_tr_search_record_item_matches($item['url'], (string) $item['page_name'], $record)) {
                continue;
            }

            $found = $texts[$id] ?? array();
            $listed = array_intersect_key($parents[$id], $page_forms[$page_id]);

            foreach ($listed as $ids) {
                foreach ($ids as $row_id) {
                    $found = array_merge($found, $texts[$row_id]);
                }
            }

            if ($listed && pg_search_rows_entry_found($contents[$item['url']]['content'] ?? '', $found, $words)) {
                $out[] = $item;
            }
        }
    }

    return $out;
}
