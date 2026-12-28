<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's posts in the site's other languages. A text
 * can be translated only once the store has it, and it reads a form's records
 * at a person's "Update translations" alone. So the texts of an article the
 * keeper put on the site are read into the store right after, that one record's,
 * and the duty's next run is told which of its articles lack a language.
 *
 * A caller loads this file itself, after bootstrap.php.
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
 * Reads the texts of the record a change of the keeper's has just written,
 * where it is on the site and its form's records are included in the
 * translation: its publication, or a later change of its words. Nothing is
 * translated and no engine is called.
 *
 * @param int $change_id ws_ai_changes.id, applied
 * @return int texts read
 */
function ws_keeper_texts_collect($change_id)
{
    if (!pg_tr_ready() || !ws_assist_tr_languages()) {
        return 0;
    }

    $id = (int) db_value("SELECT forms.id FROM ws_ai_changes c INNER JOIN forms ON forms.id = c.record_id
        WHERE c.id = '" . (int) $change_id . "' AND c.record_type IN ('form', 'record_new') AND forms.complete = '1'");

    if ($id <= 0) {
        return 0;
    }

    pg_tr_load();

    // As "Update translations" reads it, of this record alone.
    return (int) pg_tr_scope_extract('record:' . $id)['segments'];
}

/**
 * The languages in which some of an article's texts have no translation. Pure.
 *
 * @param int[]    $texts string ids
 * @param array[]  $done  translations: string_id, language
 * @param string[] $codes the languages asked about
 * @return string[]
 */
function ws_keeper_languages_lacking($texts, $done, $codes)
{
    $has = array();

    foreach ((array) $done as $row) {
        $has[(string) $row['language']][(int) $row['string_id']] = true;
    }

    return array_values(array_filter((array) $codes, function ($code) use ($texts, $has) {
        return (bool) array_diff((array) $texts, array_keys($has[(string) $code] ?? array()));
    }));
}

/**
 * The languages a job is told to write one of its articles in: those the
 * permission lets it write that lack a text, that no engine's open job is
 * writing, and that the keeper has proposed nothing for yet, whatever became
 * of it.
 *
 * @param array $job     ws_assist_jobs row
 * @param int   $id      forms.id
 * @param int   $page_id its form's page
 * @return string[]
 */
function ws_keeper_post_languages($job, $id, $page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_shown.php');
    $codes = array_filter(ws_assist_tr_codes_open(ws_assist_tr_languages(), ws_assist_job_settings($job)['scope']), function ($code) use ($job, $id) {
        return in_array(ws_assist_gate($job, 'record_translation', 'update', (int) $id, array(strtolower($code))), array('propose', 'apply'), true);
    });
    $texts = $codes ? ws_keeper_shown_texts($id, ws_keeper_shown_fields($id, (string) $job['node_id'])) : array();

    if (!$texts) {
        return array();
    }

    pg_tr_load();
    $lacking = ws_keeper_languages_lacking($texts, db_items('SELECT string_id, language FROM translations WHERE string_id IN (' . implode(',', $texts) . ')'), $codes);

    return array_values(array_filter($lacking, function ($code) use ($id, $page_id) {
        return (pg_tr_update_open($code, 'records:' . (int) $page_id) === 0)
            && ((int) db_value("SELECT COUNT(*) FROM ws_ai_changes c INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id WHERE j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND j.trial = 0
                AND c.record_type = 'record_translation' AND c.record_id = '" . (int) $id . "' AND c.fields LIKE '%\"name\":\"" . e(strtolower($code)) . "\"%'") === 0);
    }));
}
