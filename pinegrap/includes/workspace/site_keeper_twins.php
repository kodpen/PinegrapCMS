<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the Site keeper wrote before and no visitor finds yet: a
 * proposal of its own that waits, a draft it made, a page it made. A new
 * article on the subject of one is refused, as one the site has is
 * (site_keeper_articles.php). A draft of somebody else stops nothing; the run
 * is told that it is there. A new post whose sources all stand under one post
 * it wrote before is refused too, a published one included. The titles a run
 * may be told stand here too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_articles.php');

/** Own articles, and drafts of others, a new one is laid against, the newest first. */
define('WS_KEEPER_TWINS_BACK', 100);

/** The most characters of a title a run is told. */
define('WS_KEEPER_TITLE_CHARS', 120);

/**
 * The title and the plain text of an article by what was written for it.
 *
 * @param int   $home   the collection, 0 for a page
 * @param array $values field => text; title and text for a page
 * @return array title, text
 */
function ws_keeper_article_words($home, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
    $title = ($home > 0) ? (string) ws_change_form_title($home, $values) : '';
    $title = ($title !== '') ? $title : ws_ai_posts_title($values, array());
    $texts = array_filter((array) $values, function ($value) use ($title) {
        return is_string($value) && (trim($value) !== $title);
    });

    return array('title' => $title, 'text' => trim(html_entity_decode(strip_tags(str_replace('<', ' <', implode(' ', $texts))), ENT_QUOTES, 'UTF-8')));
}

/**
 * The title and text of a change that makes a record or a page.
 *
 * @param array $change record_type, fields
 * @return array title, text
 */
function ws_keeper_change_words($change)
{
    $to = array_column((array) json_decode((string) $change['fields'], true), 'to', 'name');

    if ((string) $change['record_type'] === 'page_new') {
        $words = is_array($to['words'] ?? null) ? implode(' ', array_filter($to['words'], 'is_string')) : '';

        return ws_keeper_article_words(0, array('title' => is_scalar($to['title'] ?? null) ? (string) $to['title'] : '', 'text' => $words));
    }

    return ws_keeper_article_words(is_scalar($to['form'] ?? null) ? (int) $to['form'] : 0, is_array($to['answers'] ?? null) ? $to['answers'] : array());
}

// ----------------------------------------------------------------------------
// Its own, not found by a visitor yet
// ----------------------------------------------------------------------------

/**
 * The changes by which the keeper wrote an article that is no published one:
 * a proposal that waits, a draft of a record, a page it made. What a person
 * refused or took back is not among them, nor what the run itself still has
 * waiting: its corrected proposal takes that one's place.
 *
 * @param int  $job_id the run that asks
 * @param bool $all    the published ones too
 * @return array[] id, record_type, record_id, status, fields, complete (of a record)
 */
function ws_keeper_own_unseen($job_id, $all = false)
{
    $rows = (array) db_items("SELECT c.id, c.record_type, c.record_id, c.status, c.fields, f.id AS form_there, f.complete, p.page_folder FROM ws_ai_changes c
        INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id
        LEFT JOIN forms f ON c.record_type = 'record_new' AND f.id = c.record_id
        LEFT JOIN page p ON c.record_type = 'page_new' AND p.page_id = c.record_id
        WHERE j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND j.trial = 0 AND c.action = 'create' AND c.record_type IN ('record_new', 'page_new')
            AND (c.status = 'applied' OR (c.status IN ('pending', 'applying') AND c.assist_job_id <> '" . (int) $job_id . "'))
            " . ($all ? '' : "AND (c.record_type = 'page_new' OR c.status <> 'applied' OR f.complete = 0)") . "
        ORDER BY c.id DESC LIMIT " . WS_KEEPER_TWINS_BACK);
    $bin = function_exists('pg_recycle_bin_folder_ids') ? array_map('intval', (array) pg_recycle_bin_folder_ids()) : array();

    return array_values(array_filter($rows, function ($row) use ($bin) {
        if ((string) $row['status'] !== 'applied') {
            return true;
        }

        return ((string) $row['record_type'] === 'page_new') ? (($row['page_folder'] !== null) && !in_array((int) $row['page_folder'], $bin, true)) : ($row['form_there'] !== null);
    }));
}

/**
 * The nearest of some articles that is on the subject of a new one, by the
 * rule the site's own articles are compared with. Pure.
 *
 * @param string  $title
 * @param string  $text
 * @param array[] $others title, text and whatever else they carry
 * @return array|null one of $others
 */
function ws_keeper_nearest_same($title, $text, $others)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_content.php');
    $words = pg_site_content_words($title);
    $best = null;
    $near = 0;

    foreach ($words ? $others : array() as $other) {
        $close = pg_site_content_near($words, pg_site_content_words($other['title']));

        if (($close > $near) && pg_site_content_same_subject($close, $text, (string) $other['text'])) {
            $best = $other;
            $near = $close;
        }
    }

    return $best;
}

/**
 * The refusal of a new article on a subject the keeper wrote on before, where
 * no visitor finds that one yet, with its line in the run's log; '' for any
 * other call. It names the record by its number, never its words.
 *
 * @param array  $job
 * @param string $name
 * @param array  $args
 * @return string what the assistant is told
 */
function ws_keeper_own_twin_refused($job, $name, $args)
{
    $new = ws_keeper_article_new($name, $args);

    if (!$new) {
        return '';
    }

    $words = ws_keeper_article_words($new['home'], $new['values']);
    $there = ws_keeper_nearest_same($words['title'], $words['text'], array_map(function ($row) {
        return ws_keeper_change_words($row) + $row;
    }, ws_keeper_own_unseen((int) $job['id'])));

    if (!$there) {
        return '';
    }

    $made = ((string) $there['status'] === 'applied');
    $record = $made ? '<#' . (((string) $there['record_type'] === 'page_new') ? 'page' : 'form') . ':' . (int) $there['record_id'] . '>' : '';
    ws_assist_log((int) $job['id'], 'refused', array('why' => 'own_twin', 'what' => trim($record, '<>')));

    return $made ? 'Not written: an earlier run of yours made ' . $record . ' on this subject. Go on with that one where it needs it, or choose another subject.'
        : 'Not written: a proposal of an earlier run of yours on this subject waits for a person. Choose another subject.';
}

// ----------------------------------------------------------------------------
// From the same news
// ----------------------------------------------------------------------------

/**
 * The addresses outside the site under "Sources" of an article's texts, each
 * with its key. Null where they could not be read to their end.
 *
 * @param array $values
 * @return array|null key => address
 */
function ws_keeper_change_sources($values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');
    $read = true;
    $part = ws_keeper_sources_part(ws_keeper_change_texts($values), $read);
    $out = array();

    foreach (ws_keeper_links_in($part, $whole) as $link) {
        if (ws_keeper_link_read($link)[1]['result'] !== null) {
            $out[ws_keeper_link_key($link, $read)] = $link;
        }
    }

    return ($read && $whole) ? $out : null;
}

/**
 * The refusal of a new article whose sources all stand under one article the
 * keeper wrote before, with its line in the run's log; '' for any other call.
 * Only addresses a feed gave its entries as their own say so: a list, a listed
 * page and the front page of a site are shared by all that stands there.
 *
 * @param array  $job
 * @param array  $state keeper_told
 * @param string $name
 * @param array  $args
 * @return string what the assistant is told
 */
function ws_keeper_source_twin_refused($job, $state, $name, $args)
{
    $new = ws_keeper_article_new($name, $args);
    $sources = $new ? ws_keeper_change_sources($new['values']) : null;

    if (!$sources) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news.php');
    $duty = ws_keeper_job_duty($job);
    $shared = array_flip(array_map('ws_keeper_link_key', (array) ($duty['web'] ?? array())));

    foreach ($sources as $key => $link) {
        if (isset($shared[$key]) || (strpos((string) $key, '/') === false) || (!isset($state['keeper_told']['items'][$key]) && (ws_keeper_news_named_by($duty, $link) === ''))) {
            return '';
        }
    }

    foreach (ws_keeper_own_unseen((int) $job['id'], true) as $row) {
        $before = ws_keeper_change_sources(array_column((array) json_decode((string) $row['fields'], true), 'to', 'name'));

        if (($before === null) || array_diff_key($sources, $before)) {
            continue;
        }

        $made = ((string) $row['status'] === 'applied');
        $record = $made ? '<#' . (((string) $row['record_type'] === 'page_new') ? 'page' : 'form') . ':' . (int) $row['record_id'] . '>' : '';
        ws_assist_log((int) $job['id'], 'refused', array('why' => ($made && ((int) ($row['complete'] ?? 0) === 1)) ? 'twin' : 'own_twin', 'what' => trim($record, '<>')));

        return $made ? 'Not written: you wrote ' . $record . ' from this same news before. Renew that one where it needs it, or choose other news.'
            : 'Not written: a proposal of an earlier run of yours from this same news waits for a person. Choose other news.';
    }

    return '';
}

// ----------------------------------------------------------------------------
// Drafts of somebody else
// ----------------------------------------------------------------------------

/**
 * Drafts the keeper did not make: records of a collection that are not
 * complete, or pages in the Drafts folder.
 *
 * @param int $home the collection, 0 for pages
 * @return array[] type, id, title, text
 */
function ws_keeper_others_drafts($home)
{
    $own = "SELECT c.record_id FROM ws_ai_changes c INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id
        WHERE j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND c.action = 'create' AND c.record_type = '" . (($home > 0) ? 'record_new' : 'page_new') . "' AND c.record_id > 0";

    if ($home > 0) {
        $titles = array_keys(array_filter(ws_change_form_known($home)['fields'], function ($field) {
            return !empty($field['title']);
        }));

        return !$titles ? array() : array_map(function ($row) {
            return array('type' => 'form', 'text' => '') + $row;
        }, (array) db_items("SELECT forms.id, form_data.data AS title FROM forms
            INNER JOIN form_data ON form_data.form_id = forms.id INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
            WHERE forms.page_id = '" . (int) $home . "' AND forms.complete = 0 AND form_data.data <> '' AND form_fields.name IN ('" . implode("','", array_map('e', $titles)) . "')
                AND forms.id NOT IN (" . $own . ") ORDER BY forms.id DESC LIMIT " . WS_KEEPER_TWINS_BACK));
    }

    $drafts = function_exists('pg_page_draft_folder_id') ? (int) pg_page_draft_folder_id(false) : 0;

    return ($drafts <= 0) ? array() : array_map(function ($row) {
        return array('type' => 'page', 'text' => '') + $row;
    }, (array) db_items("SELECT page_id AS id, page_title AS title FROM page WHERE page_folder = '" . $drafts . "' AND page_title <> '' AND page_id NOT IN (" . $own . ")
        ORDER BY page_id DESC LIMIT " . WS_KEEPER_TWINS_BACK));
}

/**
 * What a run is told beside a new article it proposed, where somebody else
 * has a draft on the subject: its number alone, as its words may be a
 * visitor's. '' where there is none.
 *
 * @param string $name
 * @param array  $args
 * @return string
 */
function ws_keeper_drafts_beside($name, $args)
{
    $new = ws_keeper_article_new($name, $args);

    if (!$new) {
        return '';
    }

    $words = ws_keeper_article_words($new['home'], $new['values']);
    $there = ws_keeper_nearest_same($words['title'], $words['text'], ws_keeper_others_drafts($new['home']));

    return $there ? 'Somebody else has a draft with nearly this title: <#' . $there['type'] . ':' . (int) $there['id'] . '>. Yours is proposed all the same; name that draft in your answer, so that a person can choose.' : '';
}

// ----------------------------------------------------------------------------
// Titles a run is told
// ----------------------------------------------------------------------------

/**
 * Proposals that wait, each with the title of its article where a run may be
 * told it: the words the keeper itself wrote, in a run that knew none from
 * outside. A title of anybody else, or of any other run, stays out.
 *
 * @param array[] $waiting ws_keeper_waiting()
 * @return array[] the same, with title
 */
function ws_keeper_waiting_titled($waiting)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
    $makes = array('form' => 'record_new', 'page' => 'page_new', 'page_text' => 'page_new', 'page_publish' => 'page_new');
    $clean = array();

    foreach ($waiting as $at => $row) {
        $wrote = $row;

        if ((int) $row['record_id'] > 0) {
            $kind = $makes[(string) $row['record_type']] ?? '';
            $wrote = ($kind === '') ? null : db_item("SELECT c.record_type, c.fields, c.assist_job_id, j.assistant FROM ws_ai_changes c INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id
                WHERE c.record_type = '" . $kind . "' AND c.record_id = '" . (int) $row['record_id'] . "' AND c.action = 'create' AND c.status = 'applied'
                    AND j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND j.trial = 0 LIMIT 1");
        }

        if (!is_array($wrote) || !in_array((string) $wrote['record_type'], array('record_new', 'page_new'), true)) {
            continue;
        }

        $job = (int) $wrote['assist_job_id'];
        $clean[$job] = $clean[$job] ?? !ws_outside_words_read(array('id' => $job, 'assistant' => (string) ($wrote['assistant'] ?? '')));

        if ($clean[$job]) {
            $waiting[$at]['title'] = ws_keeper_title_cut(ws_keeper_change_words($wrote)['title']);
        }
    }

    return $waiting;
}

/**
 * A title as a line of a brief holds it: one line, without tags, cut. Pure.
 *
 * @param string $title
 * @return string
 */
function ws_keeper_title_cut($title)
{
    $title = trim(preg_replace('/\s+/u', ' ', str_replace(array('<', '>', '"'), ' ', strip_tags((string) $title))));

    return (mb_strlen($title) > WS_KEEPER_TITLE_CHARS) ? rtrim(mb_substr($title, 0, WS_KEEPER_TITLE_CHARS)) . '…' : $title;
}
