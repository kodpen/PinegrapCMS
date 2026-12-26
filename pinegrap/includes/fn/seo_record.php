<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The SEO audit's rows of a record (2026.11.0, 11.0.311): a blog post or a
 * collection record shown on its record page is audited as a page of its own.
 *
 * seo_record holds a record's scores, one row per submitted form
 * (submitted_form_id), with the record page it was audited on (page_id) and
 * the score columns page has. Its findings are seo_issue rows of entity_type
 * 'record' and its links seo_link rows of from_type 'record'; a link to it
 * from a page is a seo_link row of to_type 'record'.
 *
 * A record deleted for good loses all of them (pg_seo_record_delete(), from
 * pg_submitted_form_delete(), the import's undo and the personal data
 * erasure); a record in the recycle bin keeps them, as a page there does.
 *
 * The pass (pg_seo_record_pass(), from the structure job's batch) audits the
 * records sitemap.xml lists (get_sitemap_info()), each rendered at its own
 * address on its record page: never-audited records first, then the most
 * viewed, then the oldest audit, inside the job's time budget. The audit's
 * time is seo_struct_checked_at, the score's seo_checked_at (0 while the
 * record page has not rendered it). An audit is stale once the record is
 * saved after it (forms.last_modified_timestamp) or once marked
 * (seo_struct_current = 0); a record the sitemap no longer lists loses its
 * rows on the next pass. The score job recomposes the scores when
 * the record page's measured speed moves (pg_seo_record_recompose()).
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
 * The statements that remove the SEO rows of the given records: their
 * scores, their findings, the links on them and the links to them. Ids are
 * cast to whole numbers; zero, negative and repeated ids are dropped. Pure.
 *
 * @param array $form_ids  submitted form ids
 * @return array  table => DELETE statement; empty when no id is left
 */
function pg_seo_record_delete_sql(array $form_ids)
{
    $ids = array();

    foreach ($form_ids as $id) {
        $id = (int) $id;

        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    if (!$ids) {
        return array();
    }

    $in = implode(',', $ids);

    return array(
        'seo_record'  => "DELETE FROM seo_record WHERE submitted_form_id IN (" . $in . ")",
        'seo_issue'   => "DELETE FROM seo_issue WHERE (entity_type = 'record') AND (entity_id IN (" . $in . "))",
        'seo_link'    => "DELETE FROM seo_link WHERE (from_type = 'record') AND (from_id IN (" . $in . "))",
        'seo_link_to' => "DELETE FROM seo_link WHERE (to_type = 'record') AND (to_id IN (" . $in . "))",
    );
}

/**
 * Removes the SEO rows of records deleted for good. Before the upgrade step
 * there is no seo_record and no row of kind 'record', so nothing is run: the
 * step gives seo_issue and seo_link the kind before it makes the table.
 *
 * @param array $form_ids  submitted form ids
 * @return void
 */
function pg_seo_record_delete(array $form_ids)
{
    if (!pg_schema_has('seo_record')) {
        return;
    }

    foreach (pg_seo_record_delete_sql($form_ids) as $sql) {
        db($sql);
    }
}

/**
 * Whether a record's stored audit no longer holds: it was marked stale, or the
 * record was saved after it was audited. Every save of a record moves
 * forms.last_modified_timestamp (the panel, the API, the list's edits, the
 * editor's record edit, the Workspace), so the save itself is the mark, as a
 * page's page_timestamp is for the structure pass. A record never audited is
 * not stale, it is new (pg_seo_record_queue() puts those first). Pure.
 *
 * @param array $row  audited_at (seo_struct_checked_at), seo_struct_current,
 *                    last_modified_timestamp
 * @return bool
 */
function pg_seo_record_stale(array $row)
{
    $checked = isset($row['audited_at']) ? (int) $row['audited_at'] : 0;

    if ($checked <= 0) {
        return false;
    }

    if (isset($row['seo_struct_current']) && ((string) $row['seo_struct_current'] === '0')) {
        return true;
    }

    // A save in the second of the audit may have come after it: audited once
    // more rather than missed.
    return (isset($row['last_modified_timestamp']) ? (int) $row['last_modified_timestamp'] : 0) >= $checked;
}

/**
 * The records the pass audits, in the order it audits them. Due is a record
 * never audited, one whose audit is stale (pg_seo_record_stale()) and one
 * audited before $refresh_before (the periodic refresh that catches a change
 * to its record page or style). Never-audited records come first, then the
 * most viewed, then the oldest audit; the id breaks a tie. Pure.
 *
 * @param array $rows  each: id, audited_at (seo_struct_checked_at, 0 when
 *                     never audited), seo_struct_current,
 *                     last_modified_timestamp, views
 * @param int $refresh_before  an audit older than this is due again
 * @return array  record ids
 */
function pg_seo_record_queue(array $rows, $refresh_before)
{
    $due = array();

    foreach ($rows as $row) {
        $id = isset($row['id']) ? (int) $row['id'] : 0;

        if ($id <= 0) {
            continue;
        }

        $checked = isset($row['audited_at']) ? (int) $row['audited_at'] : 0;

        if (($checked > 0) && !pg_seo_record_stale($row) && ($checked >= (int) $refresh_before)) {
            continue;
        }

        $due[$id] = array(
            'id' => $id,
            'new' => ($checked <= 0) ? 1 : 0,
            'views' => isset($row['views']) ? (int) $row['views'] : 0,
            'checked' => $checked,
        );
    }

    usort($due, function ($a, $b) {
        if ($a['new'] !== $b['new']) {
            return $b['new'] - $a['new'];
        }

        if ($a['views'] !== $b['views']) {
            return $b['views'] - $a['views'];
        }

        if ($a['checked'] !== $b['checked']) {
            return $a['checked'] - $b['checked'];
        }

        return $a['id'] - $b['id'];
    });

    $ids = array();

    foreach ($due as $row) {
        $ids[] = $row['id'];
    }

    return $ids;
}

/**
 * The records whose SEO rows go: stored but no longer listed by the sitemap
 * (made private, moved behind a sign-in, onto a noindex page, out of every
 * public list, or deleted). Pure.
 *
 * @param array $stored_ids  ids that have a seo_record, seo_issue or seo_link row
 * @param array $public_ids  ids the sitemap lists
 * @return array  ids, ascending
 */
function pg_seo_record_departed(array $stored_ids, array $public_ids)
{
    $public = array();

    foreach ($public_ids as $id) {
        $public[(int) $id] = true;
    }

    $departed = array();

    foreach ($stored_ids as $id) {
        $id = (int) $id;

        if (($id > 0) && !isset($public[$id])) {
            $departed[$id] = $id;
        }
    }

    sort($departed);

    return array_values($departed);
}

/**
 * The meta half's view of a record, from what its record page printed in the
 * head for it: the title and the description, its address name as the slug.
 * The keyword check does not apply (a record has no promote-on-keyword
 * field), nor the page checks (slug rules of a page name, the site map
 * switch). Pure.
 *
 * @param int $id
 * @param string $address_name
 * @param string $title  the head's title, as printed
 * @param string $description  the meta description, as printed
 * @return array  an entity for pg_seo_evaluate_meta()
 */
function pg_seo_record_entity($id, $address_name, $title, $description)
{
    $decode = function ($text) {
        return trim(html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    };

    return array(
        'type' => 'record',
        'id' => (int) $id,
        'name' => '',
        'slug' => (string) $address_name,
        'title' => $decode($title),
        'description' => $decode($description),
        'keywords' => '',
        'searchable' => false,
    );
}

/**
 * The records sitemap.xml lists, by id (get_sitemap_info()).
 *
 * @return array  id => page_id, page_name, page_type, reference_code,
 *                address_name, last_modified_timestamp
 */
function pg_seo_record_public()
{
    require_once(PG_FUNCTIONS_DIR . '/get_sitemap_info.php');

    $records = array();
    get_sitemap_info($records);

    return $records;
}

/**
 * Views of each record in the impact window, from the visitor rollup: one
 * grouped read.
 *
 * @return array  id => views
 */
function pg_seo_record_views()
{
    if (!function_exists('pg_seo_traffic_ready') || !pg_seo_traffic_ready()) {
        return array();
    }

    $views = array();

    foreach ((array) db_items(
        "SELECT item_id, SUM(views) AS views
        FROM visitor_content_hourly
        WHERE
            (stat_date >= '" . e(pg_seo_impact_since(pg_seo_impact_window_days())) . "')
            AND (item_type = 'form')
            AND (item_id > 0)
        GROUP BY item_id") as $row) {
        $views[(int) $row['item_id']] = (int) $row['views'];
    }

    return $views;
}

/**
 * Removes the rows of the records the sitemap no longer lists.
 *
 * @param array $public  pg_seo_record_public()
 * @return int  records cleared
 */
function pg_seo_record_clean(array $public)
{
    $stored = array();

    foreach (array(
        "SELECT submitted_form_id AS id FROM seo_record",
        "SELECT DISTINCT entity_id AS id FROM seo_issue WHERE entity_type = 'record'",
        "SELECT DISTINCT from_id AS id FROM seo_link WHERE from_type = 'record'",
    ) as $sql) {
        foreach ((array) db_items($sql) as $row) {
            $stored[] = (int) $row['id'];
        }
    }

    $departed = pg_seo_record_departed($stored, array_keys($public));

    foreach (array_chunk($departed, 500) as $chunk) {
        pg_seo_record_delete($chunk);
    }

    return count($departed);
}

/**
 * Audits one public record at its own address on its record page and writes
 * its seo_record row: the structure findings and the links of the rendered
 * document (kind record), the meta half from its head, the speed of its
 * record page (every request to that page shows a record), composed with all
 * four groups as a page's score is (pg_seo_compose()).
 *
 * Needs seo.php, seo_structure.php and seo_links.php loaded.
 *
 * @param int $id  submitted form id
 * @param array $record  pg_seo_record_public()'s entry
 * @param array $speed  pg_seo_speed_map('page') of the record pages
 * @return bool  false when the record could not be rendered
 */
function pg_seo_record_audit($id, array $record, array $speed = array())
{
    $id = (int) $id;
    $page_id = (int) $record['page_id'];

    if (($id <= 0) || ($page_id <= 0)) {
        return false;
    }

    static $pages = array();

    if (!isset($pages[$page_id])) {
        $pages[$page_id] = db_item(
            "SELECT page_id, page_name, page_type, page_style, system_region_header, system_region_footer
            FROM page
            WHERE page_id = '" . $page_id . "'");

        if ($pages[$page_id]) {
            $pages[$page_id]['layers'] = pg_seo_page_layers($page_id, $pages[$page_id]);
            $pages[$page_id]['submitter_security'] = (int) db_value(
                "SELECT submitter_security FROM form_item_view_pages WHERE (page_id = '" . $page_id . "') AND (collection = 'a')");
        }
    }

    $page = $pages[$page_id];

    db(pg_seo_record_audit_start_sql($id, $page_id));

    // A record page that shows each record only to its submitter is not
    // rendered for anyone else (pg_seo_render_context()).
    if (!$page || ((int) $page['submitter_security'])) {
        pg_seo_forget_findings('record', $id);
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/background_render.php');

    // The legacy record page takes its record as a property, a designed one
    // from the address (?r=), as a visitor's request gives it.
    $properties = ($page['page_type'] === 'form item view') ? array('form_id' => $id) : array();
    $get = array('page' => $page['page_name'], 'r' => (string) $record['reference_code']);

    $render = pg_background_render(function () use ($page_id, $properties) {
        return get_page_content($page_id, '', '', 'preview', false, $properties, false, 'desktop');
    }, $get);

    $html = (string) $render['html'];

    // What the page told the record before goes; the failure is recorded so
    // the record's panel says why it has no score.
    if ($render['error'] !== '') {
        pg_seo_forget_findings('record', $id);
        pg_seo_store_issues('record', $id, array(array(
            'code' => 'render_failed',
            'severity' => 'notice',
            'occurrences' => 1,
            'source' => 'document',
            'detail' => mb_substr($render['error'], 0, 250),
        )));

        return false;
    }

    if (trim($html) === '') {
        pg_seo_forget_findings('record', $id);
        return false;
    }

    $title = pg_head_title_text($html);
    $description = '';
    $xpath = pg_seo_html_xpath($html);

    if ($xpath) {
        $meta = $xpath->query('//head/meta[translate(@name, "DESCRIPTION", "description") = "description"]/@content');

        if ($meta && $meta->length) {
            $description = (string) $meta->item(0)->nodeValue;
        }
    }

    $entity = pg_seo_record_entity($id, $record['address_name'], $title, $description);
    $raw_links = array();
    $context = pg_seo_document_context($entity['title'], true, $page['page_type']);
    $findings = pg_seo_attribute_sources(pg_seo_analyze_html($html, 'document', $context, $raw_links), $page['layers'], $context);

    pg_seo_store_issues('record', $id, $findings, 'structure');
    $structure_score = pg_seo_structure_score($findings);
    $link_score = null;

    if (function_exists('pg_seo_process_links') && pg_seo_link_schema_ready()) {
        pg_seo_store_issues('record', $id, pg_seo_process_links('record', $id, $raw_links, array('source_public' => true)), 'links');
        $link_score = (int) pg_seo_link_score('record', $id);
    }

    // The meta half. The uniqueness checks see no other record: the titles
    // of the others are known only once each is rendered.
    $result = pg_seo_evaluate_meta(
        $entity,
        array('site_title' => defined('TITLE') ? (string) TITLE : '', 'duplicate_titles' => array(), 'duplicate_descriptions' => array()));

    $speed_result = pg_seo_evaluate_speed(isset($speed[$page_id]) ? $speed[$page_id] : null);
    $flags = (int) $result['flags'] | (int) $speed_result['flags'];
    $structure_flags = pg_seo_structure_flag_map('record', array($id));

    if (isset($structure_flags[$id])) {
        $flags |= (int) $structure_flags[$id];
    }

    $score = pg_seo_compose((int) $result['score'], $structure_score, $link_score, $speed_result['score']);
    $null_or = function ($value) {
        return ($value === null) ? 'NULL' : "'" . (int) $value . "'";
    };

    db(
        "UPDATE seo_record
        SET
            seo_score = '" . (int) $score . "',
            seo_flags = '" . $flags . "',
            seo_meta_score = '" . (int) $result['score'] . "',
            seo_struct_score = " . $null_or($structure_score) . ",
            seo_link_score = " . $null_or($link_score) . ",
            seo_speed_score = " . $null_or($speed_result['score']) . ",
            seo_checked_at = UNIX_TIMESTAMP()
        WHERE submitted_form_id = '" . $id . "'");

    return true;
}

/**
 * The statement that opens a record's audit, before its render. The audit
 * time is written first, so a render that ends the process leaves the record
 * audited rather than first in the queue for ever. The score goes with the
 * structure score until the render gives a new one: seo_checked_at is the
 * score's own time, 0 while the record page has not rendered the record, and
 * a record whose render now fails (an error, an empty page, its record page
 * gone or showing records only to their submitters) would otherwise go on
 * showing the score of an earlier render beside its render_failed finding.
 * Pure.
 *
 * @param int $id  submitted form id
 * @param int $page_id  its record page
 * @return string
 */
function pg_seo_record_audit_start_sql($id, $page_id)
{
    return
        "INSERT INTO seo_record (submitted_form_id, page_id, seo_struct_score, seo_struct_current, seo_struct_checked_at, seo_checked_at)
        VALUES ('" . (int) $id . "', '" . (int) $page_id . "', NULL, 1, UNIX_TIMESTAMP(), 0)
        ON DUPLICATE KEY UPDATE
            page_id = VALUES(page_id),
            seo_struct_score = NULL,
            seo_struct_current = 1,
            seo_struct_checked_at = VALUES(seo_struct_checked_at),
            seo_checked_at = 0";
}

/**
 * One bounded pass over the public records, from the structure job's batch
 * (pg_seo_analyze_batch()): the rows of records no longer public go, then the
 * due records are audited in queue order until the budget is spent. What is
 * left waits for the next run.
 *
 * @param float $deadline  microtime(true) after which no record is started
 * @return array  analyzed, remaining, cleared
 */
function pg_seo_record_pass($deadline)
{
    $run = array('analyzed' => 0, 'remaining' => 0, 'cleared' => 0);

    if (!pg_schema_has('seo_record')) {
        return $run;
    }

    $public = pg_seo_record_public();
    $run['cleared'] = pg_seo_record_clean($public);

    if (!$public) {
        return $run;
    }

    $stored = array();

    foreach ((array) db_items("SELECT submitted_form_id, seo_struct_checked_at, seo_struct_current FROM seo_record") as $row) {
        $stored[(int) $row['submitted_form_id']] = $row;
    }

    $views = pg_seo_record_views();
    $rows = array();
    $page_ids = array();

    foreach ($public as $id => $record) {
        $rows[] = array(
            'id' => $id,
            'audited_at' => isset($stored[$id]) ? (int) $stored[$id]['seo_struct_checked_at'] : 0,
            'seo_struct_current' => isset($stored[$id]) ? (string) $stored[$id]['seo_struct_current'] : '1',
            'last_modified_timestamp' => (int) $record['last_modified_timestamp'],
            'views' => isset($views[$id]) ? $views[$id] : 0,
        );
        $page_ids[(int) $record['page_id']] = (int) $record['page_id'];
    }

    $refresh_days = defined('SEO_ANALYZE_FULL_REFRESH_DAYS') ? (int) SEO_ANALYZE_FULL_REFRESH_DAYS : 7;
    $queue = pg_seo_record_queue($rows, time() - ($refresh_days * 86400));
    $speed = pg_seo_speed_map('page', array_values($page_ids));

    foreach ($queue as $position => $id) {
        if (microtime(true) > $deadline) {
            $run['remaining'] = count($queue) - $position;
            break;
        }

        pg_seo_record_audit($id, $public[$id], $speed);
        $run['analyzed']++;
    }

    return $run;
}

/**
 * Recomposes the records' scores whose record page's measured speed moved
 * since their audit, without rendering them again (the score job).
 *
 * @return int  records rescored
 */
function pg_seo_record_recompose()
{
    if (!pg_schema_has('seo_record') || !pg_seo_speed_schema_ready()) {
        return 0;
    }

    $rows = (array) db_items(
        "SELECT submitted_form_id, page_id, seo_flags, seo_meta_score, seo_struct_score, seo_link_score, seo_speed_score
        FROM seo_record
        WHERE seo_checked_at > 0");

    if (!$rows) {
        return 0;
    }

    $page_ids = array();

    foreach ($rows as $row) {
        $page_ids[(int) $row['page_id']] = (int) $row['page_id'];
    }

    $speed = pg_seo_speed_map('page', array_values($page_ids));
    $defs = pg_seo_flag_defs();
    $done = 0;

    foreach ($rows as $row) {
        $result = pg_seo_evaluate_speed(isset($speed[(int) $row['page_id']]) ? $speed[(int) $row['page_id']] : null);
        $old = ($row['seo_speed_score'] === null) ? null : (int) $row['seo_speed_score'];

        if ($old === $result['score']) {
            continue;
        }

        $structure = ($row['seo_struct_score'] === null) ? null : (int) $row['seo_struct_score'];
        $links = ($row['seo_link_score'] === null) ? null : (int) $row['seo_link_score'];
        $flags = ((int) $row['seo_flags'] & ~$defs['speed_slow']) | (int) $result['flags'];

        db(
            "UPDATE seo_record
            SET
                seo_score = '" . (int) pg_seo_compose((int) $row['seo_meta_score'], $structure, $links, $result['score']) . "',
                seo_speed_score = " . (($result['score'] === null) ? 'NULL' : "'" . (int) $result['score'] . "'") . ",
                seo_flags = '" . $flags . "'
            WHERE submitted_form_id = '" . (int) $row['submitted_form_id'] . "'");

        $done++;
    }

    return $done;
}

/**
 * A seo_record row shaped for the shared SEO checklist
 * (pg_seo_render_checklist()): the score, its time, and an analysis whose
 * groups are the stored group scores. The meta half's checks are not stored
 * (they are known only while the record page renders), so its lines are the
 * meta problems the flags hold, each a 'record_flag' check without points,
 * or one passing line when none is set. Pure.
 *
 * @param array $row  seo_score, seo_flags, seo_checked_at, seo_meta_score,
 *                    seo_struct_score, seo_link_score, seo_speed_score
 * @return array  seo_score, seo_flags, seo_checked_at, seo_analysis (JSON)
 */
function pg_seo_record_analysis(array $row)
{
    $defs = pg_seo_flag_defs();
    $flags = (int) ($row['seo_flags'] ?? 0);

    // The meta half's problems, worst first; a missing text fails, the rest
    // warn, as the meta evaluator rates them.
    $meta = array(
        'title_missing' => 'fail',
        'desc_missing' => 'fail',
        'url_non_ascii' => 'warn',
        'title_long' => 'warn',
        'desc_long' => 'warn',
        'title_short' => 'warn',
        'desc_short' => 'warn',
        'title_filler' => 'warn',
    );
    $checks = array();

    foreach ($meta as $code => $status) {
        if ($flags & $defs[$code]) {
            $checks[] = array('c' => 'record_flag', 's' => $status, 'd' => array('flag' => $defs[$code]));
        }
    }

    if (!$checks) {
        $checks[] = array('c' => 'record_flag', 's' => 'ok', 'd' => array('flag' => 0));
    }

    $groups = array('meta' => (int) ($row['seo_meta_score'] ?? $row['seo_score'] ?? 0));

    foreach (array('structure' => 'seo_struct_score', 'links' => 'seo_link_score', 'speed' => 'seo_speed_score') as $group => $column) {
        if (isset($row[$column]) && ($row[$column] !== '')) {
            $groups[$group] = (int) $row[$column];
        }
    }

    return array(
        'seo_score' => (int) ($row['seo_score'] ?? 0),
        'seo_flags' => $flags,
        'seo_checked_at' => (string) ($row['seo_checked_at'] ?? '0'),
        'seo_analysis' => json_encode(array('checks' => $checks, 'groups' => $groups)),
    );
}

/**
 * Which of the given forms show their records' SEO audit on the panel's
 * screens (the Edit Submitted Form card, the Submitted Forms column): a
 * content form (blog form, collection) and every form whose records the site
 * map lists, as the pass audits exactly those. Pure.
 *
 * @param array $forms   form page ids
 * @param array $content the content forms among them (pg_form_content_page_ids())
 * @param array $listed  the forms with a record in the site map (pg_seo_record_listed_forms())
 * @return int[] the forms that show it, in the given order
 */
function pg_seo_record_screen_forms(array $forms, array $content, array $listed)
{
    $show = array_flip(array_map('intval', array_merge($content, $listed)));
    $out = array();

    foreach ($forms as $form) {
        $form = (int) $form;

        if (($form > 0) && isset($show[$form]) && !in_array($form, $out, true)) {
            $out[] = $form;
        }
    }

    return $out;
}

/**
 * Does every one of the given forms show the SEO audit (the Submitted Forms
 * column while the list is narrowed to them)? False for none. Pure.
 *
 * @param array $forms   form page ids
 * @param array $content pg_form_content_page_ids()
 * @param array $listed  pg_seo_record_listed_forms()
 * @return bool
 */
function pg_seo_record_screen_every(array $forms, array $content, array $listed)
{
    $ids = array_unique(array_filter(array_map('intval', $forms), function ($id) {
        return $id > 0;
    }));

    return $ids && (count(pg_seo_record_screen_forms($ids, $content, $listed)) === count($ids));
}

/**
 * Which of the given forms have a record in the site map, read in one query.
 * The pass keeps a seo_record row for exactly the records sitemap.xml lists
 * (pg_seo_record_clean()), so a form is listed once the pass found one of
 * its records there; building the site map itself is too slow for a screen.
 *
 * @param array $page_ids form page ids
 * @return int[]
 */
function pg_seo_record_listed_forms(array $page_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $page_ids), function ($id) {
        return $id > 0;
    })));

    if (!$ids || !pg_schema_has('seo_record')) {
        return array();
    }

    $listed = array();

    foreach ((array) db_items(
        "SELECT DISTINCT forms.page_id
        FROM seo_record
        INNER JOIN forms ON forms.id = seo_record.submitted_form_id
        WHERE forms.page_id IN (" . implode(',', $ids) . ")") as $row) {
        $listed[] = (int) $row['page_id'];
    }

    return $listed;
}

/**
 * Do the given forms all show their records' SEO audit on the panel's
 * screens? Reads which are content forms and which the site map lists.
 *
 * @param array $page_ids form page ids
 * @return bool
 */
function pg_seo_record_screen_shows(array $page_ids)
{
    if (!$page_ids || !pg_schema_has('seo_record')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

    return pg_seo_record_screen_every($page_ids, pg_form_content_page_ids($page_ids), pg_seo_record_listed_forms($page_ids));
}

/**
 * The Submitted Forms list narrowed to the given forms (the dashboard's
 * Records row): their page ids, joined with commas, as the form picklist
 * keeps a pick of several pages. Pure.
 *
 * @param array $page_ids  form page ids
 * @return string  address relative to the panel folder
 */
function pg_seo_record_list_url(array $page_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $page_ids), function ($id) {
        return $id > 0;
    })));
    sort($ids, SORT_NUMERIC);

    if (!$ids) {
        return 'view_submitted_forms.php';
    }

    return 'view_submitted_forms.php?advanced_filters=false&custom_form=' . rawurlencode(implode(',', $ids));
}

/**
 * The stored audit of one record, or null when it has none (never audited,
 * not public, or before the upgrade step).
 *
 * @param int $id  submitted form id
 * @return array|null  the seo_record row
 */
function pg_seo_record_row($id)
{
    if (!pg_schema_has('seo_record') || ((int) $id <= 0)) {
        return null;
    }

    $row = db_item(
        "SELECT submitted_form_id, page_id, seo_score, seo_flags, seo_checked_at, seo_meta_score,
            seo_struct_score, seo_link_score, seo_speed_score
        FROM seo_record
        WHERE submitted_form_id = '" . (int) $id . "'");

    return $row ? $row : null;
}

/**
 * The scores of the given records that have one (seo_checked_at > 0), read
 * in one query.
 *
 * @param array $ids  submitted form ids
 * @param bool $fresh  only of records not changed since (pg_seo_record_stale())
 * @return array  id => score
 */
function pg_seo_record_scores(array $ids, $fresh = false)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) {
        return $id > 0;
    })));

    if (!$ids || !pg_schema_has('seo_record')) {
        return array();
    }

    $scores = array();

    foreach (array_chunk($ids, 500) as $chunk) {
        foreach ((array) db_items(
            "SELECT submitted_form_id, seo_score
            FROM seo_record
            WHERE (submitted_form_id IN (" . implode(',', $chunk) . ")) AND (seo_checked_at > 0)" . ($fresh
                ? " AND (seo_struct_current = 1) AND EXISTS (SELECT 1 FROM forms WHERE (forms.id = seo_record.submitted_form_id) AND (forms.last_modified_timestamp < seo_record.seo_struct_checked_at))"
                : '')) as $row) {
            $scores[(int) $row['submitted_form_id']] = (int) $row['seo_score'];
        }
    }

    return $scores;
}

/**
 * The scored records the dashboard's SEO health card counts in its average,
 * and the forms they were made on, in one query. The pass keeps rows of
 * public records only (pg_seo_record_clean()).
 *
 * @return array  'rows' => seo_score, seo_checked_at each; 'forms' => page ids
 */
function pg_seo_record_summary()
{
    if (!pg_schema_has('seo_record')) {
        return array('rows' => array(), 'forms' => array());
    }

    $rows = (array) db_items(
        "SELECT seo_record.seo_score, seo_record.seo_checked_at, forms.page_id
        FROM seo_record
        INNER JOIN forms ON forms.id = seo_record.submitted_form_id
        WHERE seo_record.seo_checked_at > 0");

    $forms = array();

    foreach ($rows as $row) {
        $forms[(int) $row['page_id']] = (int) $row['page_id'];
    }

    return array('rows' => $rows, 'forms' => array_values($forms));
}

/**
 * The site's SEO score as the dashboard shows it: the pages the Pages
 * screen's SEO summary reads (pg_seo_pages_summary_rows(): archived folders
 * and the Recycle Bin out) and the scored public records, averaged by
 * pg_seo_pages_average(). The SEO health card and the greeting's Average SEO
 * score tile both read it, so their figures agree.
 *
 * @return array 'pages' => the page rows, 'records' => pg_seo_record_summary(),
 *               'score' => pg_seo_pages_average() over pages and records
 */
function pg_seo_site_score()
{
    $pages = pg_seo_pages_summary_rows();
    $records = pg_seo_record_summary();

    return array(
        'pages'   => $pages,
        'records' => $records,
        'score'   => pg_seo_pages_average(array_merge($pages, $records['rows'])),
    );
}

/**
 * What Analyze HTML does with a record: audit it when the site map lists it,
 * else clear its stored audit, as the next pass's clean-up would
 * (pg_seo_record_clean()); a record made private after its audit would
 * otherwise go on showing the earlier score. Pure.
 *
 * @param int $id  submitted form id
 * @param array $public  pg_seo_record_public()
 * @return string  'audit', 'clear' or 'none' (no record)
 */
function pg_seo_record_run_step($id, array $public)
{
    $id = (int) $id;

    if ($id <= 0) {
        return 'none';
    }

    return isset($public[$id]) ? 'audit' : 'clear';
}

/**
 * Audits one record now (the panel's Analyze HTML), if the site map lists
 * it: the same audit as the pass's, with its record page's speed. A record
 * it no longer lists loses its stored audit (pg_seo_record_run_step()).
 * Needs seo.php, seo_structure.php and seo_links.php loaded.
 *
 * @param int $id  submitted form id
 * @return bool  false when the record is not public or could not be rendered
 */
function pg_seo_record_run($id)
{
    $id = (int) $id;

    if (($id <= 0) || !pg_schema_has('seo_record')) {
        return false;
    }

    $public = pg_seo_record_public();
    $step = pg_seo_record_run_step($id, $public);

    if ($step === 'clear') {
        pg_seo_record_delete(array($id));
    }

    if ($step !== 'audit') {
        return false;
    }

    $page_id = (int) $public[$id]['page_id'];

    return pg_seo_record_audit($id, $public[$id], pg_seo_speed_map('page', array($page_id)));
}

/**
 * The line of a record's SEO panel while it has no score: why its record
 * page could not render it, when the last audit recorded a render_failed
 * finding (pg_seo_record_audit()), else when it will get one. Pure.
 *
 * @param array $issues  pg_seo_load_issues('record', $id)
 * @return string  plain text
 */
function pg_seo_record_unscored_note(array $issues)
{
    foreach ($issues as $issue) {
        if (($issue['code'] ?? '') === 'render_failed') {
            return pg_seo_issue_label('render_failed', (int) ($issue['occurrences'] ?? 1), (string) ($issue['detail'] ?? ''));
        }
    }

    return lang('A record gets its SEO score once it is public on its record page and listed in the site map.');
}

/**
 * The record's SEO panel, as a page's edit screen draws it: the checklist of
 * the stored audit with its run button, or, while there is no score, a line
 * that says when there will be one, with the same button. Needs seo.php.
 *
 * @param int $id  submitted form id
 * @return string  HTML (one .pg_seo_panel_wrap, which the button replaces)
 */
function pg_seo_record_panel($id)
{
    $row = pg_seo_record_row($id);

    if ($row && pg_seo_row_scored($row)) {
        return pg_seo_render_checklist(pg_seo_record_analysis($row), 'record', (int) $id);
    }

    return
        '<div class="mt-3 pg_seo_panel_wrap">
            <div class="form-text mb-0">
                <span class="bi bi-hourglass-split me-1"></span>' . h(pg_seo_record_unscored_note(pg_seo_load_issues('record', (int) $id))) . '
            </div>
            ' . pg_seo_render_run_buttons('record', (int) $id) . '
        </div>';
}
