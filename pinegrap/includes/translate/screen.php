<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - the Translations screen's own questions: why a
 * page is kept out of the search engines in a language (which of the texts
 * drawn on it have no translation, or one nobody has approved), and the
 * selected texts kept as they are written in the source language and
 * approved in one go.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The names the note on contents left out of the translation gives. */
define('PG_TR_LEFT_OUT_NAMES', 3);

/** The most texts one "keep as in the source" call writes. */
define('PG_TR_ACCEPT_SOURCE_LIMIT', 500);

/**
 * The number of texts the list holds when the scope's figures already give
 * it: no search, and a filter that is one of the states those figures count
 * (pg_tr_language_stats() on the same owners). Texts are never deleted from
 * translation_strings, so the list's join to it drops no use. Null when the
 * list has to count its rows itself (a search, "Suspicious", "Keeping pages
 * out of search"). Pure.
 *
 * @param string $filter all | pending | machine | reviewed | suspicious | blocking
 * @param string $search
 * @param array  $scope_stats total, pending, machine, reviewed
 * @return int|null
 */
function pg_tr_screen_known_total($filter, $search, $scope_stats)
{
    if (((string) $search !== '') || !in_array($filter, array('all', 'pending', 'machine', 'reviewed'), true)) {
        return null;
    }

    $key = ($filter === 'all') ? 'total' : $filter;

    return isset($scope_stats[$key]) ? max(0, (int) $scope_stats[$key]) : null;
}

/**
 * Where the list says which contents are not in the translation: above the
 * texts of the whole site and of the group "Forms", and under "No text matches
 * the filter." when a search found nothing, there and on a page's texts. It
 * stands once, so an empty search has it under that line alone. Pure.
 *
 * @param int    $page_id the page chosen in the rail, 0 for none
 * @param string $group   the group chosen in the rail, '' for none
 * @param string $search
 * @param bool   $found   does the list hold a text?
 * @return string top | empty | '' for nowhere
 */
function pg_tr_screen_left_out_place($page_id, $group, $search, $found)
{
    if (!in_array((string) $group, array('', 'forms'), true)) {
        return '';
    }

    if (((string) $search !== '') && !$found) {
        return 'empty';
    }

    return ((int) $page_id > 0) ? '' : 'top';
}

/**
 * The note's sentence: the first names of the collections, how many more
 * there are, and what turns their contents on. A name opens the page that
 * draws the records in the designer, for who may change the design. Pure but
 * for lang().
 *
 * @param array $forms  pg_tr_record_forms_left_out()
 * @param bool  $linked may the viewer change the design?
 * @return string HTML, '' for no form
 */
function pg_tr_screen_left_out_html($forms, $linked)
{
    if (!$forms) {
        return '';
    }

    $names = array();

    foreach (array_slice($forms, 0, PG_TR_LEFT_OUT_NAMES) as $form) {
        $url = $linked ? pg_tr_record_page_url($form['page']) : '';
        $names[] = ($url !== '') ? '<a href="' . h($url) . '">' . h($form['name']) . '</a>' : '<b class="fw-medium">' . h($form['name']) . '</b>';
    }

    $more = count($forms) - count($names);

    return implode(', ', $names)
        . (($more > 0) ? ' ' . h(lang(array('string' => 'and {var:1} more', 'vars' => (string) $more))) : '') . ': '
        . h((count($forms) === 1)
            ? lang('Its contents are not in the translation. Turn on “Include the contents in translation” for each list and page that shows them.')
            : lang('Their contents are not in the translation. Turn on “Include the contents in translation” for each list and page that shows them.'));
}

/**
 * What a page answered the search engines the last time it was drawn in a
 * language, as the page list shows it.
 *
 * The stored answer is made from the page's texts only; a page its own SEO
 * setting (page.noindex) closes writes noindex in every language anyway, so
 * that state comes first and the stored answer is not read.
 *
 * @param array $verdicts     page id => 0|1 (pg_tr_page_verdicts())
 * @param int   $page_id
 * @param bool  $page_noindex the page's own noindex setting
 * @return string indexed | noindex | unknown (not drawn since the
 *                translations last changed) | own_noindex (closed by the
 *                page's own setting)
 */
function pg_tr_screen_verdict_state($verdicts, $page_id, $page_noindex = false)
{
    if ($page_noindex) {
        return 'own_noindex';
    }

    $page_id = (int) $page_id;

    if (!is_array($verdicts) || !isset($verdicts[$page_id])) {
        return 'unknown';
    }

    return ((int) $verdicts[$page_id] === 1) ? 'indexed' : 'noindex';
}

/**
 * SQL condition on translation_strings s LEFT JOIN translations t: a text
 * that keeps a page out of the search engines under the reviewed policy - no
 * translation at all, or one that is not reviewed and is not the source text
 * itself. The same test the page draws with (pg_tr_render_text()) and the
 * sitemap counts with (pg_tr_index_stats()).
 *
 * @return string
 */
function pg_tr_screen_blocking_sql()
{
    return "(t.id IS NULL OR (t.status <> 'reviewed'
        AND CAST(LOWER(TRIM(t.text)) AS BINARY) <> CAST(LOWER(TRIM(s.source_text)) AS BINARY)))";
}

/**
 * The forms whose records count toward a page's search verdict: those a
 * record view (form_item_view) includes in the translation, as the record
 * is the words of its own page. A list's records never keep a page out
 * (pg_tr_record_fields()).
 *
 * @param array $configs system_region_config values of system widgets
 * @return array form page ids
 */
function pg_tr_record_view_forms($configs)
{
    $forms = array();

    foreach ((array) $configs as $json) {
        $config = (is_string($json) && ($json !== '')) ? json_decode($json, true) : null;

        if (!is_array($config) || !isset($config['regionType']) || ($config['regionType'] !== 'form_item_view')) {
            continue;
        }

        $form_page_id = pg_tr_widget_record_form($json);

        if ($form_page_id > 0) {
            $forms[$form_page_id] = $form_page_id;
        }
    }

    return array_values($forms);
}

/**
 * pg_tr_record_view_forms() of the widgets among a page's owners
 * (pg_tr_page_owners()), or of every widget of the site for null.
 *
 * @param array|null $owners
 * @return array form page ids
 */
function pg_tr_item_view_forms($owners = null)
{
    $where = "system_region_config LIKE '%translate_records%' AND system_region_config LIKE '%form_item_view%'";

    if ($owners !== null) {
        $ids = array();

        foreach ((array) $owners as $owner) {
            if (is_array($owner) && ($owner[0] === 'shared') && ((int) $owner[1] > 0)) {
                $ids[(int) $owner[1]] = (int) $owner[1];
            }
        }

        if (!$ids) {
            return array();
        }

        $where .= ' AND id IN (' . implode(',', $ids) . ')';
    }

    $rows = db_items("SELECT system_region_config FROM shared_components WHERE $where");

    return pg_tr_record_view_forms(array_column(is_array($rows) ? $rows : array(), 'system_region_config'));
}

/**
 * A page's owners without the records a list includes, which never keep it
 * out: only a record view's form keeps its records ($forms).
 *
 * @param array $owners array of array(owner_type, owner_id)
 * @param array $forms  pg_tr_record_view_forms()
 * @return array
 */
function pg_tr_verdict_owners($owners, $forms)
{
    $forms = array_map('intval', (array) $forms);
    $kept = array();

    foreach ((array) $owners as $owner) {
        if (is_array($owner) && ($owner[0] === 'form_records') && !in_array((int) $owner[1], $forms, true)) {
            continue;
        }

        $kept[] = $owner;
    }

    return $kept;
}

/**
 * The owners whose texts can keep a page out of the search engines
 * (pg_tr_verdict_owners() of pg_tr_page_owners()).
 *
 * @param int $page_id
 * @return array of array(owner_type, owner_id)
 */
function pg_tr_page_verdict_owners($page_id)
{
    $owners = pg_tr_page_owners($page_id);

    return pg_tr_verdict_owners($owners, pg_tr_item_view_forms($owners));
}

/**
 * SQL condition on translation_uses u for the texts that keep pages out of
 * the search engines: a form's records only when a record view shows them
 * ($forms, pg_tr_record_view_forms()), an automatic e-mail's words never, as
 * they stand on no page.
 *
 * @param array $forms
 * @return string
 */
function pg_tr_screen_blocking_records_sql($forms)
{
    $ids = array();

    foreach ((array) $forms as $form) {
        if ((int) $form > 0) {
            $ids[(int) $form] = (int) $form;
        }
    }

    return ($ids ? "(u.owner_type <> 'form_records' OR u.owner_id IN (" . implode(',', $ids) . '))' : "u.owner_type <> 'form_records'")
        . " AND u.owner_type <> 'campaign_profile'";
}

/**
 * The places the texts that keep a page out come from, one line each: the
 * page itself first, then its title and description, then what it places
 * (shared components, menus, the records a record view shows) with the most
 * texts first. Rows of the same place are added up; a place with no text is
 * left out.
 *
 * @param array $rows  array of array(owner_type, owner_id, count)
 * @param array $names 'owner_type:owner_id' => name
 * @return array of array(kind, id, name, count)
 */
function pg_tr_screen_reason_lines($rows, $names = array())
{
    $lines = array();

    foreach ((array) $rows as $row) {
        if (!is_array($row) || !isset($row['owner_type'])) {
            continue;
        }

        $kind = (string) $row['owner_type'];
        $id = isset($row['owner_id']) ? (int) $row['owner_id'] : 0;
        $count = isset($row['count']) ? (int) $row['count'] : 0;

        if ($count <= 0) {
            continue;
        }

        $key = $kind . ':' . $id;

        if (!isset($lines[$key])) {
            $lines[$key] = array(
                'kind'  => $kind,
                'id'    => $id,
                'name'  => isset($names[$key]) ? (string) $names[$key] : '',
                'count' => 0,
            );
        }

        $lines[$key]['count'] += $count;
    }

    $rank = array('page' => 0, 'page_seo' => 1);

    usort($lines, function ($a, $b) use ($rank) {
        $ra = isset($rank[$a['kind']]) ? $rank[$a['kind']] : 2;
        $rb = isset($rank[$b['kind']]) ? $rank[$b['kind']] : 2;

        if ($ra !== $rb) {
            return $ra - $rb;
        }

        if ($a['count'] !== $b['count']) {
            return $b['count'] - $a['count'];
        }

        $by_kind = strcmp($a['kind'], $b['kind']);

        return ($by_kind !== 0) ? $by_kind : pg_geo_label_compare($a['name'], $b['name']);
    });

    return $lines;
}

/**
 * The names of the places a page draws texts from, for the reason lines:
 * a shared component's name, a menu's name, the form page whose records a
 * record view shows.
 *
 * @param array $owners array of array(owner_type, owner_id)
 * @return array 'owner_type:owner_id' => name
 */
function pg_tr_screen_owner_names($owners)
{
    $ids = array('shared' => array(), 'menu' => array(), 'form_records' => array());

    foreach ((array) $owners as $owner) {
        if (is_array($owner) && isset($ids[$owner[0]]) && ((int) $owner[1] > 0)) {
            $ids[$owner[0]][(int) $owner[1]] = true;
        }
    }

    $queries = array(
        'shared'       => 'SELECT id, name FROM shared_components WHERE id IN (%s)',
        'menu'         => 'SELECT id, name FROM menus WHERE id IN (%s)',
        'form_records' => 'SELECT page_id AS id, page_name AS name FROM page WHERE page_id IN (%s)',
    );

    $names = array();

    foreach ($queries as $kind => $sql) {
        if (!$ids[$kind]) {
            continue;
        }

        foreach ((array) db_items(sprintf($sql, implode(',', array_keys($ids[$kind])))) as $row) {
            $names[$kind . ':' . (int) $row['id']] = (string) $row['name'];
        }
    }

    return $names;
}

/**
 * Where the texts that keep a page out of the search engines in a language
 * come from: counted over the page's texts as last read and those of what
 * it places, a list's records left out (pg_tr_page_verdict_owners()).
 *
 * @param string $language
 * @param int    $page_id
 * @return array of array(kind, id, name, count) (pg_tr_screen_reason_lines())
 */
function pg_tr_screen_reasons($language, $page_id)
{
    $owners = pg_tr_page_verdict_owners($page_id);
    $owner_where = pg_tr_owner_where($owners);

    $rows = db_items("SELECT u.owner_type, u.owner_id, COUNT(DISTINCT u.string_id) AS count
                      FROM translation_uses u
                      INNER JOIN translation_strings s ON s.id = u.string_id
                      LEFT JOIN translations t ON t.string_id = s.id AND t.language = '" . e($language) . "'
                      WHERE u.string_id > 0 AND ($owner_where) AND " . pg_tr_screen_blocking_sql() . "
                      GROUP BY u.owner_type, u.owner_id");

    return pg_tr_screen_reason_lines(is_array($rows) ? $rows : array(), pg_tr_screen_owner_names($owners));
}

/**
 * For each of the listed texts, one place of the page it is drawn from: the
 * page itself first, then its title and description, then the others by
 * kind and id. A list's records are not among them
 * (pg_tr_page_verdict_owners()).
 *
 * @param array $string_ids
 * @param int   $page_id
 * @return array string id => array(kind, id)
 */
function pg_tr_screen_string_owners($string_ids, $page_id)
{
    $string_ids = array_values(array_filter(array_map('intval', (array) $string_ids)));
    $owners = array();

    if (!$string_ids) {
        return $owners;
    }

    $rows = db_items("SELECT u.string_id, u.owner_type, u.owner_id FROM translation_uses u
                      WHERE u.string_id IN (" . implode(',', $string_ids) . ") AND (" . pg_tr_owner_where(pg_tr_page_verdict_owners($page_id)) . ")");

    $rank = array('page' => 0, 'page_seo' => 1);
    $sort_key = function ($kind, $owner_id) use ($rank) {
        return sprintf('%d|%s|%010d', isset($rank[$kind]) ? $rank[$kind] : 2, $kind, $owner_id);
    };

    foreach ((array) $rows as $row) {
        $id = (int) $row['string_id'];
        $owner = array('kind' => (string) $row['owner_type'], 'id' => (int) $row['owner_id']);

        if (!isset($owners[$id]) || (strcmp($sort_key($owner['kind'], $owner['id']), $sort_key($owners[$id]['kind'], $owners[$id]['id'])) < 0)) {
            $owners[$id] = $owner;
        }
    }

    return $owners;
}

/**
 * The text ids a request names: positive whole numbers, each once. More
 * than $limit is refused as a whole (an empty answer) rather than cut, so a
 * selection is never half done.
 *
 * @param mixed $value
 * @param int   $limit
 * @return array of int
 */
function pg_tr_screen_string_ids($value, $limit = PG_TR_ACCEPT_SOURCE_LIMIT)
{
    if (!is_array($value)) {
        return array();
    }

    $ids = array();

    foreach ($value as $item) {
        if (is_int($item) || (is_string($item) && preg_match('/^\d{1,10}$/', $item))) {
            $id = (int) $item;

            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
    }

    if (count($ids) > (int) $limit) {
        return array();
    }

    return array_values($ids);
}

/**
 * The source text "keep as in the source" writes as the translation: the
 * sanitized source, only when sanitizing leaves it as it is. A plain text is
 * stored decoded and escaped on output, so the sanitizer's strip_tags() and
 * entity decoding would shorten one like "Size <M>" to "Size"; such a source
 * gets '' and is not written.
 *
 * @param string $source the stored source text
 * @param string $format text | inline
 * @return string the text to write, or '' when it would change or is empty
 */
function pg_tr_accept_source_text($source, $format)
{
    $format = ($format === 'inline') ? 'inline' : 'text';
    $text = pg_tr_sanitize_incoming((string) $source, $format);

    if (($text === '') || ($text !== pg_tr_normalize((string) $source, $format))) {
        return '';
    }

    return $text;
}

/**
 * Keeps the selected texts as they are written in the source language: the
 * source text becomes the translation, approved by hand - a name, a code, a
 * word that reads the same in both languages. A text that already has a
 * reviewed translation is left as it is.
 *
 * @param string $language
 * @param array  $string_ids
 * @param int    $user_id
 * @return array('written' => int, 'kept' => int, 'changed' => int,
 *         'ids' => array) kept: reviewed ones left alone; changed: sources
 *         the incoming-text sanitizer would alter, not written
 *         (pg_tr_accept_source_text()); ids: the texts written
 */
function pg_tr_accept_source($language, $string_ids, $user_id = 0)
{
    $result = array('written' => 0, 'kept' => 0, 'changed' => 0, 'ids' => array());
    $string_ids = array_values(array_filter(array_map('intval', (array) $string_ids)));

    if (!$string_ids) {
        return $result;
    }

    $rows = db_items("SELECT s.id, s.source_text, s.format, t.status
                      FROM translation_strings s
                      LEFT JOIN translations t ON t.string_id = s.id AND t.language = '" . e($language) . "'
                      WHERE s.id IN (" . implode(',', $string_ids) . ")");

    foreach ((array) $rows as $row) {
        if ($row['status'] === 'reviewed') {
            $result['kept']++;
            continue;
        }

        $text = pg_tr_accept_source_text((string) $row['source_text'], (string) $row['format']);

        if ($text === '') {
            if (trim((string) $row['source_text']) !== '') {
                $result['changed']++;
            }

            continue;
        }

        if (pg_tr_save_translation((int) $row['id'], $language, $text, 'manual', 'reviewed', (int) $user_id, 0, true)) {
            $result['written']++;
            $result['ids'][] = (int) $row['id'];
        }
    }

    return $result;
}

/**
 * The status of each of the given texts' translation in a language: id =>
 * machine | reviewed, or null for a text with none. An id that is no text
 * is left out.
 *
 * @param string $language
 * @param array  $string_ids
 * @return array
 */
function pg_tr_screen_statuses($language, $string_ids)
{
    $string_ids = array_values(array_filter(array_map('intval', (array) $string_ids)));
    $statuses = array();

    if (!$string_ids) {
        return $statuses;
    }

    $rows = db_items("SELECT s.id, t.status
                      FROM translation_strings s
                      LEFT JOIN translations t ON t.string_id = s.id AND t.language = '" . e($language) . "'
                      WHERE s.id IN (" . implode(',', $string_ids) . ")");

    foreach ((array) $rows as $row) {
        $statuses[(int) $row['id']] = ($row['status'] === null) ? null : (string) $row['status'];
    }

    return $statuses;
}

/**
 * "Translate again" of the ticked texts: the ones sent and the reviewed ones
 * left as they are (pg_tr_reviewed_kept_status(): a reviewed text is
 * replaced only when the dialog's "Replace the reviewed ones as well" is
 * ticked). An id missing from $statuses is no text and is dropped.
 *
 * @param array $string_ids in the order ticked
 * @param array $statuses   pg_tr_screen_statuses()
 * @param bool  $replace_reviewed
 * @return array('send' => int[], 'kept' => int[])
 */
function pg_tr_screen_again_split($string_ids, $statuses, $replace_reviewed)
{
    $split = array('send' => array(), 'kept' => array());

    foreach ((array) $string_ids as $id) {
        $id = (int) $id;

        if (!array_key_exists($id, (array) $statuses)) {
            continue;
        }

        $split[pg_tr_reviewed_kept_status($statuses[$id], 'machine', (bool) $replace_reviewed) ? 'kept' : 'send'][] = $id;
    }

    return $split;
}

/**
 * "Approve" of the selection bar: the ticked machine translations marked as
 * reviewed as they are. A pending text has nothing to approve; a reviewed
 * one stays. The suspicious flag stays, as with a row's eye button.
 *
 * @return int[] the texts marked
 */
function pg_tr_screen_approve($language, $string_ids, $user_id = 0)
{
    $marked = array();

    foreach (pg_tr_screen_statuses($language, $string_ids) as $id => $status) {
        if ($status === 'machine') {
            $marked[] = $id;
        }
    }

    if (!$marked) {
        return $marked;
    }

    db("UPDATE translations SET status = 'reviewed', updated_by = '" . ((int) $user_id) . "', updated_at = '" . time() . "'
        WHERE language = '" . e($language) . "' AND status = 'machine' AND string_id IN (" . implode(',', $marked) . ")");

    pg_tr_invalidate_pages($language, 0, false);

    return $marked;
}

/**
 * "Clear" of the selection bar: the ticked texts' translations deleted, so
 * the next update sends them again; the reviewed ones only with
 * $with_reviewed. A text has one translation wherever it is used.
 *
 * @return int[] the texts whose translation was deleted
 */
function pg_tr_screen_clear($language, $string_ids, $with_reviewed = false)
{
    $cleared = array();

    foreach (pg_tr_screen_statuses($language, $string_ids) as $id => $status) {
        if (($status === 'machine') || (($status === 'reviewed') && $with_reviewed)) {
            $cleared[] = $id;
        }
    }

    if (!$cleared) {
        return $cleared;
    }

    db("DELETE FROM translations WHERE language = '" . e($language) . "' AND string_id IN (" . implode(',', $cleared) . ")"
        . ($with_reviewed ? '' : " AND status = 'machine'"));

    pg_tr_invalidate_pages($language);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    pg_picture_tr_translations_removed($language);

    return $cleared;
}

/**
 * "Translate again" of the ticked texts: their translations are deleted
 * (a reviewed one only with $replace_reviewed) and a job of the language's
 * engine opens with them, as "Translate pending" opens one. A job only
 * sends texts with no translation (pg_tr_job_skip_translated()), so the
 * old wording goes first; until the engine answers the page shows the
 * source text, and a text that fails is pending as any other.
 *
 * @param string $language
 * @param string $scope    the screen's scope, which the job is filed under
 * @param array  $string_ids
 * @param bool   $replace_reviewed
 * @param int    $user_id
 * @param string $engine   '' = the language's engine
 * @return array ok, error, engine, pending, sent (ids), kept (ids), and
 *               pg_tr_job_open()'s job_id, job, finished, queue
 */
function pg_tr_screen_translate_again($language, $scope, $string_ids, $replace_reviewed, $user_id = 0, $engine = '')
{
    $row = pg_tr_language_row($language);
    $engine = ($engine !== '') ? $engine : ($row ? (string) $row['engine'] : '');
    $spec = pg_tr_engine($engine);
    $result = array('ok' => false, 'error' => '', 'engine' => $engine, 'pending' => 0, 'sent' => array(), 'kept' => array(), 'job_id' => 0, 'job' => null, 'finished' => true);

    if (!$row || !$spec || ($engine === 'import')) {
        $result['error'] = lang('The engine is not known.');
        return $result;
    }

    if ($spec['kind'] === 'panel') {
        $result['error'] = lang('This language is translated by hand: there is no engine to send the texts to.');
        return $result;
    }

    if (!$spec['ready']) {
        $result['error'] = $spec['reason'];
        return $result;
    }

    $split = pg_tr_screen_again_split($string_ids, pg_tr_screen_statuses($language, $string_ids), $replace_reviewed);
    $result['kept'] = $split['kept'];
    $result['ok'] = true;

    if (!$split['send']) {
        return $result;
    }

    pg_tr_screen_clear($language, $split['send'], (bool) $replace_reviewed);

    $result['sent'] = $split['send'];
    $result['pending'] = count($split['send']);

    return pg_tr_job_open($language, $engine, $spec, $scope, $split['send'], $user_id) + $result;
}

/**
 * The query string of the view a form of the screen was posted from: the
 * language, the page or group, the filter and the search. The screen checks
 * each value again when it is opened, so this only keeps them well formed.
 *
 * @param string $language
 * @param array  $source   the posted fields (page_id, group, filter, q)
 * @return string
 */
function pg_tr_screen_view_query($language, $source)
{
    $value = function ($key) use ($source) {
        return (isset($source[$key]) && is_scalar($source[$key])) ? trim((string) $source[$key]) : '';
    };

    $group = $value('group');
    $group = preg_match('/^[a-z0-9_]{1,40}$/', $group) ? $group : '';
    $page_id = ($group === '') ? max(0, (int) $value('page_id')) : 0;
    $filter = $value('filter');
    $filter = in_array($filter, array('pending', 'machine', 'reviewed', 'suspicious', 'blocking'), true) ? $filter : '';
    $search = mb_substr($value('q'), 0, 255);
    // The tab the form was posted from: "texts" is the screen's default.
    $tab = $value('tab');
    $tab = in_array($tab, array('activity', 'glossary'), true) ? $tab : '';

    $params = array('language' => (string) $language, 'page_id' => $page_id, 'group' => $group, 'filter' => $filter, 'q' => $search, 'tab' => $tab);
    $query = array();

    foreach ($params as $key => $param) {
        if (($param === '') || ($param === 0)) {
            continue;
        }

        $query[] = rawurlencode($key) . '=' . rawurlencode((string) $param);
    }

    return implode('&', $query);
}

/**
 * The glossary row a term would repeat: the same term, compared without
 * regard to case unless both rows match case exactly. The row being edited
 * ($id) is not a repeat of itself.
 *
 * @param array  $rows           glossary rows (id, term, case_sensitive)
 * @param int    $id             the row being saved, 0 for a new one
 * @param string $term
 * @param bool   $case_sensitive
 * @return array|null the row, or null when there is none
 */
function pg_tr_glossary_duplicate($rows, $id, $term, $case_sensitive)
{
    $term = (string) $term;

    foreach ((array) $rows as $row) {
        if ((int) $row['id'] === (int) $id) {
            continue;
        }

        $other = (string) $row['term'];
        $exact = $case_sensitive && ((int) $row['case_sensitive'] === 1);

        if ($exact ? ($other === $term) : (mb_strtolower($other, 'UTF-8') === mb_strtolower($term, 'UTF-8'))) {
            return $row;
        }
    }

    return null;
}

/**
 * Whether a row shows its source as code with the "HTML" mark. A design's
 * heading or paragraph is stored as inline markup whether or not it holds a
 * tag; one with no tag and no entity reads as the plain text it is.
 *
 * @param string $format 'text' or 'inline'
 * @param string $text   the source text
 * @return bool
 */
function pg_tr_screen_shows_markup($format, $text)
{
    if ((string) $format !== 'inline') {
        return false;
    }

    return (bool) preg_match('~<[a-z/!]|&(?:[a-z][a-z0-9]*|#[0-9]+|#x[0-9a-f]+);~i', (string) $text);
}

/**
 * The rows a translation box opens with: enough for its text at about 50
 * characters a row (the box shares the row with the source), at least 1 and
 * at most 12 (the box scrolls past that). Browsers that size a box to its
 * content (field-sizing) grow it as it is typed in as well.
 *
 * @param string $text
 * @return int
 */
function pg_tr_screen_target_rows($text)
{
    $rows = 0;

    foreach (preg_split('/\r\n?|\n/', (string) $text) as $line) {
        $rows += max(1, (int) ceil(mb_strlen($line, 'UTF-8') / 50));
    }

    return max(1, min(12, $rows));
}

/**
 * The share of a scope's texts that has a translation, in whole percent, as
 * the language menu and the rail show it: never 100 while a text is left and
 * never 0 once one is translated, so a nearly done or a just started language
 * does not read as finished or untouched.
 *
 * @param int $translated
 * @param int $total
 * @return int 0 to 100
 */
function pg_tr_screen_share($translated, $total)
{
    $translated = max(0, (int) $translated);
    $total = max(0, (int) $total);

    if (($total === 0) || ($translated === 0)) {
        return 0;
    }

    if ($translated >= $total) {
        return 100;
    }

    return min(99, max(1, (int) round(($translated / $total) * 100)));
}

/**
 * Why a translation is flagged suspicious, in the words a row's "Details"
 * shows: the check (pg_tr_result_check()) stores only the flag, so the
 * reason is read again from the two texts. An answer that is the source
 * given back, case and outer spaces aside, is one; a length out of proportion
 * (pg_tr_result_length_off()) the second; what is neither was flagged because
 * it looks like the neighbour's translation (pg_tr_answer_is_beside()).
 *
 * @param string $source
 * @param string $text
 * @return string
 */
function pg_tr_screen_suspicious_reason($source, $text)
{
    if (mb_strtolower(trim((string) $text), 'UTF-8') === mb_strtolower(trim((string) $source), 'UTF-8')) {
        return lang('The translation is the same as the source text.');
    }

    if (pg_tr_result_length_off($source, $text)) {
        return lang('The length of the translation is out of proportion to the source text.');
    }

    return lang('This may be the translation of the text before or after it.');
}

/**
 * An owner's stored name as plain text, unescaped. A product's or a group's
 * may carry an editor's markup, and any other "<" in it is part of the name
 * (pg_product_title_text()); an event's, a campaign profile's,
 * an album's and a photo's are plain text. Pure.
 *
 * @param string $type owner type
 * @param string $name
 * @return string
 */
function pg_tr_owner_name($type, $name)
{
    if (in_array($type, array('calendar_event', 'campaign_profile', 'gallery_album', 'gallery_photo'), true)) {
        return $name;
    }

    return in_array($type, array('product', 'product_picture', 'product_form', 'product_group'), true) ? pg_product_title_text($name) : strip_tags($name);
}

/**
 * The places a text is used, as a row's "Used in:" lists them: one line a
 * place, a page's title and description folded into the page, pages first,
 * then shared components, menus, the catalog, the services, calendar events,
 * shipping methods, mailing lists and automatic e-mails, the forms, the
 * galleries, the pictures and the cookie window, each by name. A line's scope is the screen's query
 * that lists that place's texts: a page, or the group it belongs to; a
 * shared component and a menu have none.
 *
 * @param array $uses  rows of translation_uses (owner_type, owner_id)
 * @param array $names 'owner_type:owner_id' => name (a page's under 'page:ID')
 * @return array of array(kind, id, label, icon, scope)
 */
function pg_tr_screen_use_lines($uses, $names)
{
    $order = array('page', 'shared', 'menu', 'product', 'product_picture', 'product_form', 'product_group', 'attribute', 'offer', 'booking_service', 'calendar_event', 'shipping_method', 'contact_group', 'campaign_profile', 'form', 'form_records', 'gallery_album', 'gallery_photo', 'file', 'ui');
    $icons = array(
        'page'          => 'bi-file-earmark-text',
        'shared'        => 'bi-layers',
        'menu'          => 'bi-list',
        'product'       => 'bi-bag',
        'product_picture' => 'bi-image',
        'product_form'  => 'bi-ui-checks',
        'product_group' => 'bi-bag',
        'attribute'     => 'bi-bag',
        'offer'         => 'bi-bag',
        'booking_service' => 'bi-calendar-check',
        'calendar_event' => 'bi-calendar-event',
        'shipping_method' => 'bi-truck',
        'contact_group' => 'bi-envelope',
        'campaign_profile' => 'bi-envelope-at',
        'form'          => 'bi-ui-checks',
        'form_records'  => 'bi-ui-checks',
        'gallery_album' => 'bi-images',
        'gallery_photo' => 'bi-images',
        'file'          => 'bi-image',
        'ui'            => 'bi-shield-check',
    );
    $groups = array('product' => 'catalog', 'product_picture' => 'catalog', 'product_form' => 'catalog', 'product_group' => 'catalog', 'attribute' => 'catalog', 'offer' => 'catalog', 'booking_service' => 'services', 'calendar_event' => 'events', 'shipping_method' => 'shipping', 'contact_group' => 'lists', 'campaign_profile' => 'mails', 'form' => 'forms', 'form_records' => 'forms', 'gallery_album' => 'gallery', 'gallery_photo' => 'gallery', 'file' => 'pictures', 'ui' => 'ui');
    $names = is_array($names) ? $names : array();
    $lines = array();

    foreach ((array) $uses as $use) {
        if (!is_array($use) || !isset($use['owner_type'])) {
            continue;
        }

        $kind = ((string) $use['owner_type'] === 'page_seo') ? 'page' : (string) $use['owner_type'];
        $id = isset($use['owner_id']) ? (int) $use['owner_id'] : 0;

        if (!isset($icons[$kind]) || isset($lines[$kind . ':' . $id])) {
            continue;
        }

        $name = isset($names[$kind . ':' . $id]) ? (string) $names[$kind . ':' . $id] : '';

        switch ($kind) {
            case 'page':
                $label = $name;
                break;
            case 'shared':
                $label = lang(array('string' => 'Shared component "{var:1}"', 'vars' => array($name)));
                break;
            case 'menu':
                $label = lang(array('string' => 'Menu "{var:1}"', 'vars' => array($name)));
                break;
            case 'form_records':
                $label = lang(array('string' => 'Records of the form "{var:1}"', 'vars' => array($name)));
                break;
            case 'product_picture':
                $label = lang(array('string' => 'Pictures of the product "{var:1}"', 'vars' => array($name)));
                break;
            case 'product_form':
                $label = lang('Product Form') . ': ' . $name;
                break;
            case 'ui':
                $label = lang('Cookie window');
                break;
            default:
                $label = $name;
        }

        $lines[$kind . ':' . $id] = array(
            'kind'  => $kind,
            'id'    => $id,
            'label' => ($label !== '') ? $label : '#' . $id,
            'icon'  => $icons[$kind],
            'scope' => ($kind === 'page') ? array('page_id' => $id) : (isset($groups[$kind]) ? array('group' => $groups[$kind]) : null),
        );
    }

    $rank = array_flip($order);

    usort($lines, function ($a, $b) use ($rank) {
        if ($rank[$a['kind']] !== $rank[$b['kind']]) {
            return $rank[$a['kind']] - $rank[$b['kind']];
        }

        $by_name = pg_geo_label_compare($a['label'], $b['label']);

        return ($by_name !== 0) ? $by_name : ($a['id'] - $b['id']);
    });

    return $lines;
}

/**
 * Whether a row's translation was changed after the row was drawn, so that
 * writing now would undo work the writer has not seen. A save asks only
 * about a reviewed translation: hand-written words replace an engine's. An
 * approval ($typed null) asks about any other wording, and about one deleted
 * since, because it approves what it cannot see.
 *
 * @param string|null $drawn  the translation the row showed ('' for none);
 *                            null when the caller does not say
 * @param array|null  $stored the row of translations now, null for none
 * @param string|null $typed  the text about to be saved; null for an approval
 * @return bool
 */
function pg_tr_screen_row_changed($drawn, $stored, $typed = null)
{
    if ($drawn === null) {
        return false;
    }

    $words = function ($text) {
        return trim(preg_replace('/\s+/u', ' ', (string) $text));
    };
    $now = is_array($stored) ? $words($stored['text']) : '';

    if ($words($drawn) === $now) {
        return false;
    }

    if ($typed === null) {
        return true;
    }

    return is_array($stored) && ((string) $stored['status'] === 'reviewed') && ($words($typed) !== $now);
}

/**
 * The earlier wording "Details" shows: of the wordings a text's places had
 * before, the first with a translation, else the first.
 *
 * @param array $previous_ids string ids in the order of the places
 * @param array $rows         string id => array(source_text, text)
 * @return array|null array(source, translation); null for none
 */
function pg_tr_screen_earlier($previous_ids, $rows)
{
    $earlier = null;

    foreach ($previous_ids as $id) {
        if (!isset($rows[$id])) {
            continue;
        }

        $found = array('source' => (string) $rows[$id]['source_text'], 'translation' => (string) $rows[$id]['text']);

        if ($found['translation'] !== '') {
            return $found;
        }

        $earlier = $earlier ? $earlier : $found;
    }

    return $earlier;
}

/**
 * What a row's "Details" shows for a text in a language: where it is used
 * (pg_tr_screen_use_lines(), the first $limit lines and how many more), the
 * wording it replaced with that wording's translation, and why its
 * translation is flagged suspicious.
 *
 * @param int    $string_id
 * @param string $language
 * @param int    $limit
 * @return array|null array(used, more, earlier, reason); null for an unknown text
 */
function pg_tr_screen_details($string_id, $language, $limit = 12)
{
    $string_id = (int) $string_id;
    $string = db_item("SELECT s.id, s.source_text, t.text, t.suspicious
                       FROM translation_strings s
                       LEFT JOIN translations t ON t.string_id = s.id AND t.language = '" . e($language) . "'
                       WHERE s.id = '$string_id' LIMIT 1");

    if (!is_array($string)) {
        return null;
    }

    $uses = db_items("SELECT owner_type, owner_id, prev_string_id FROM translation_uses WHERE string_id = '$string_id' ORDER BY owner_type, owner_id, position LIMIT 500");
    $uses = is_array($uses) ? $uses : array();
    $ids = array();
    $previous_ids = array();

    foreach ($uses as $use) {
        $kind = ((string) $use['owner_type'] === 'page_seo') ? 'page' : (string) $use['owner_type'];
        $ids[$kind][(int) $use['owner_id']] = true;

        if ((int) $use['prev_string_id'] > 0) {
            $previous_ids[(int) $use['prev_string_id']] = (int) $use['prev_string_id'];
        }
    }

    $queries = array(
        'page'          => 'SELECT page_id AS id, page_name AS name FROM page WHERE page_id IN (%s)',
        'shared'        => 'SELECT id, name FROM shared_components WHERE id IN (%s)',
        'menu'          => 'SELECT id, name FROM menus WHERE id IN (%s)',
        'product'       => 'SELECT id, name FROM products WHERE id IN (%s)',
        'product_picture' => 'SELECT id, name FROM products WHERE id IN (%s)',
        'product_form'  => 'SELECT id, name FROM products WHERE id IN (%s)',
        'product_group' => 'SELECT id, name FROM product_groups WHERE id IN (%s)',
        'attribute'     => 'SELECT id, name FROM product_attributes WHERE id IN (%s)',
        'offer'         => 'SELECT id, code AS name FROM offers WHERE id IN (%s)',
        'booking_service' => 'SELECT id, name FROM booking_services WHERE id IN (%s)',
        'calendar_event' => 'SELECT id, name FROM calendar_events WHERE id IN (%s)',
        'shipping_method' => 'SELECT id, name FROM shipping_methods WHERE id IN (%s)',
        'contact_group' => 'SELECT id, name FROM contact_groups WHERE id IN (%s)',
        'campaign_profile' => 'SELECT id, name FROM email_campaign_profiles WHERE id IN (%s)',
        'form'          => 'SELECT page_id AS id, form_name AS name FROM custom_form_pages WHERE page_id IN (%s)',
        'form_records'  => 'SELECT page_id AS id, form_name AS name FROM custom_form_pages WHERE page_id IN (%s)',
        'gallery_album' => 'SELECT folder_id AS id, folder_name AS name FROM folder WHERE folder_id IN (%s)',
        'gallery_photo' => 'SELECT id, name FROM files WHERE id IN (%s)',
        'file'          => 'SELECT id, name FROM files WHERE id IN (%s)',
    );
    $names = array();

    foreach ($queries as $kind => $sql) {
        if (empty($ids[$kind])) {
            continue;
        }

        foreach ((array) db_items(sprintf($sql, implode(',', array_map('intval', array_keys($ids[$kind]))))) as $row) {
            $names[$kind . ':' . (int) $row['id']] = pg_tr_owner_name($kind, (string) $row['name']);
        }
    }

    $lines = pg_tr_screen_use_lines($uses, $names);
    $earlier = null;

    if ($previous_ids) {
        $rows = array();

        foreach ((array) db_items("SELECT s.id, s.source_text, t.text
                        FROM translation_strings s
                        LEFT JOIN translations t ON t.string_id = s.id AND t.language = '" . e($language) . "'
                        WHERE s.id IN (" . implode(',', $previous_ids) . ")") as $row) {
            $rows[(int) $row['id']] = $row;
        }

        $earlier = pg_tr_screen_earlier($previous_ids, $rows);
    }

    return array(
        'used'    => array_slice($lines, 0, max(1, (int) $limit)),
        'more'    => max(0, count($lines) - max(1, (int) $limit)),
        'earlier' => $earlier,
        'reason'  => (($string['text'] !== null) && ((int) $string['suspicious'] === 1)) ? pg_tr_screen_suspicious_reason((string) $string['source_text'], (string) $string['text']) : '',
    );
}
