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
 * Reads the texts of an article of the keeper's right after a change of it was
 * written, by the keeper itself or by a person's press on its card: its
 * publication, or a later change of its words. Only where it is on the site
 * and its form's records are included in the translation. Nothing is
 * translated and no engine is called.
 *
 * @param string $type form | record_new, the kind of the change
 * @param int    $id   forms.id
 * @param int    $job_id the job that wrote it, whose record says that its
 *                       contents are not included where it may translate
 * @return int texts read
 */
function ws_keeper_texts_collect($type, $id, $job_id = 0)
{
    $id = (int) $id;

    if (($id <= 0) || !pg_tr_ready() || !ws_assist_tr_languages() || ((int) db_value("SELECT complete FROM forms WHERE id = '" . $id . "'") !== 1)) {
        return 0;
    }

    // Another's post the keeper changed is read by "Update translations", as
    // it always was. A record being made now is its own.
    if (((string) $type !== 'record_new') && !ws_keeper_article_own($id)) {
        return 0;
    }

    pg_tr_load();

    if (!in_array((int) db_value("SELECT page_id FROM forms WHERE id = '" . $id . "'"), array_map('intval', pg_tr_record_forms()), true)) {
        $job = ((int) $job_id > 0) ? ws_assist_job((int) $job_id) : null;

        if ($job && in_array(ws_assist_job_settings($job)['areas']['translations'] ?? 'off', array('propose', 'apply'), true)) {
            ws_assist_log((int) $job_id, 'not_translated', array('record_type' => 'form', 'record_id' => $id));
        }

        return 0;
    }

    // As "Update translations" reads it, of this record alone.
    return (int) pg_tr_scope_extract('record:' . $id)['segments'];
}

/**
 * Where a person includes a form's records in the translation: the page that
 * draws its records, a visitor's before others and one record's before a
 * list's, in the designer. Only for
 * who may change the design; '' for anybody else and where no page draws them.
 *
 * @param array $viewer
 * @param int   $form   the form's page id
 * @return string unescaped address
 */
function ws_keeper_translated_url($viewer, $form)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

    if (((int) $form <= 0) || !pg_designer_is_full($viewer)) {
        return '';
    }

    pg_tr_load();

    $pages = array();

    foreach (array('form_item_view', 'form_list_view') as $type) {
        $pages = array_merge($pages, pg_sw_widget_pages($type, function ($config) use ($form) {
            return pg_tr_widget_record_form(json_encode($config), false) === (int) $form;
        }));
    }

    // Mails and staff pages draw the same records: a visitor's page first.
    $page = pg_sw_first_viewable_page($pages, function ($folder) {
        return get_access_control_type($folder) === 'public';
    }) ?: ($pages[0] ?? null);

    return $page ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_system_style.php?id=' . (int) $page['page_style'] . '&page=' . (int) $page['page_id'] : '';
}

/**
 * The link of ws_keeper_translated_url().
 *
 * @param array $viewer
 * @param int   $form
 * @return string HTML, '' for none
 */
function ws_keeper_translated_link($viewer, $form)
{
    $url = ws_keeper_translated_url($viewer, $form);

    return ($url !== '') ? ' <a href="' . h($url) . '">' . h(lang('Open the page that shows them')) . '</a>' : '';
}

/**
 * Did a job of the keeper's make a record, whoever pressed Apply?
 *
 * @param int $id forms.id
 * @return bool
 */
function ws_keeper_article_own($id)
{
    return (int) db_value("SELECT COUNT(*) FROM ws_ai_changes c INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id WHERE j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND j.trial = 0
        AND c.record_type = 'record_new' AND c.action = 'create' AND c.status = 'applied' AND c.record_id = '" . (int) $id . "'") > 0;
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
