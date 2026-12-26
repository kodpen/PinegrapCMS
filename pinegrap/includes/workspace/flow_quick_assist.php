<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the box "Complete with an assistant" as a step of a ready
 * setup of Flows quick setup. The box is no step a person adds there one by
 * one (ws_flow_quick_kinds_left_out()): a ready setup brings it with its job
 * preset - who does it, what it may read and propose, its records - and the
 * dialog asks only what it should do and where it reports.
 *
 * The preset is the server's: the dialog sends the setup's key with the two
 * answers, and every other setting is taken from the setup as this site and
 * this person have it (ws_flow_quick_assist_steps()). A preset never goes
 * above "Proposes" nor above the site's highest level.
 *
 * Loaded where the quick setup's recipes are read, not on every request.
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
 * What the presets need to know of the site and the person: null for a
 * person who may not add the box, so no setup with it is shown to them.
 *
 * @param array            $viewer
 * @param array|false|null $form   ws_step_assist_form() when at hand
 * @return array|null ready (the jobs' tables are there), on and ceiling (the
 *                    site's settings), assistant (its request key, Pinegrap
 *                    AI first; '' for none), store, records (the kinds of
 *                    record the person reads), seo (pages keep their SEO
 *                    problems)
 */
function ws_flow_quick_assist_fill($viewer, $form = null)
{
    // Nobody of role 3, nor a manager where the site leaves it to designers.
    if (!ws_assist_site_builder($viewer)) {
        return null;
    }

    $site = ws_assist_site_settings();
    $ready = ws_assist_ready();
    $assistant = '';

    foreach (is_array($form) ? $form['assistants'] : ($ready ? ws_step_assist_assistants($viewer) : array()) as $item) {
        if (((string) ($item['off'] ?? '') === '') && (($assistant === '') || ($item['key'] === 'ai'))) {
            $assistant = (string) $item['key'];
        }
    }

    return array(
        'ready'     => $ready,
        'on'        => !empty($site['on']),
        'ceiling'   => (string) $site['ceiling'],
        'assistant' => $assistant,
        'store'     => defined('ECOMMERCE') && (ECOMMERCE === true),
        'records'   => array_keys(ws_ref_types($viewer)),
        'seo'       => ws_assist_up_seo_ready(),
    );
}

/**
 * The level of each area for a preset: "Proposes" where the job proposes,
 * "Reads" elsewhere, none above the site's highest level. Pure.
 *
 * @param string[]|null $proposes area keys, null for every area
 * @param string        $ceiling  the site's highest level
 * @return array area => level
 */
function ws_flow_quick_assist_levels($proposes, $ceiling)
{
    $out = array();

    foreach (array_keys(ws_assist_area_rows()) as $area) {
        $out[$area] = ws_assist_area_level_kept($area, ws_assist_level_min((($proposes === null) || in_array($area, $proposes, true)) ? 'propose' : 'read', $ceiling));
    }

    return $out;
}

/**
 * Why a preset's job cannot be done: hidden when the person may not add the
 * box or read its records, else the code of what the site lacks, '' when
 * it can. A job that may do anything still reads and reports on a site
 * whose highest level is "Reads"; one made to propose does not. Pure.
 *
 * @param array|null $fill ws_flow_quick_assist_fill()
 * @param array      $job  see WsFlowRecipeParts::assist()
 * @return string
 */
function ws_flow_quick_assist_lacks($fill, $job)
{
    if (!is_array($fill)) {
        return 'hidden';
    }

    $record = (string) ($job['record'] ?? '');

    if (($record === 'product') && empty($fill['store'])) {
        return 'store';
    }

    if (($record !== '') && !in_array($record, $fill['records'], true)) {
        return 'hidden';
    }

    if (empty($fill['ready']) || ((($job['source'] ?? '') === 'seo') && empty($fill['seo']))) {
        return 'update';
    }

    if (empty($fill['on'])) {
        return 'assist';
    }

    if ((string) $fill['assistant'] === '') {
        return 'ai';
    }

    return (is_array($job['proposes'] ?? null) && ($fill['ceiling'] === 'read')) ? 'assist_level' : '';
}

/**
 * The box of a preset, as WsFlowRecipeParts::assist() gives it. Pure.
 *
 * @param array|null $fill ws_flow_quick_assist_fill()
 * @param string     $instruction
 * @param array      $job  see WsFlowRecipeParts::assist()
 * @return array kind, config, lacks
 */
function ws_flow_quick_assist_box($fill, $instruction, $job)
{
    $source = (string) ($job['source'] ?? '');

    return array('kind' => 'assist', 'lacks' => ws_flow_quick_assist_lacks($fill, $job), 'config' => ws_step_assist_normalize(array(
        'assistant'     => (string) ($fill['assistant'] ?? ''),
        'mode'          => ($source !== '') ? 'list' : 'single',
        'instruction'   => $instruction,
        'source'        => $source,
        'closes_in'     => (int) ($job['closes_in'] ?? WS_ASSIST_CLOSES_DEFAULT),
        'areas'         => ws_flow_quick_assist_levels($job['proposes'] ?? null, (string) ($fill['ceiling'] ?? 'read')),
        'quiet_nothing' => true,
    )));
}

/**
 * The one sentence for a code only these setups have, '' for another. Pure
 * but for lang().
 *
 * @param string $code
 * @return string
 */
function ws_flow_quick_assist_reason($code)
{
    switch ((string) $code) {
        case 'assist':
            return lang('Turn on “Assistant jobs in flows” in Site Settings to use this template.');
        case 'assist_level':
            return lang('Set the “Highest level” of “Assistant jobs in flows” in Site Settings to “Proposes” to use this template.');
    }

    return '';
}

/**
 * The steps the dialog sent with the settings of each assistant's box put
 * back from its preset: of what was sent only the instruction and the report
 * channel are read. A box that names no preset this person can use here is
 * refused. Pure.
 *
 * @param mixed   $steps
 * @param array[] $recipes the catalogue's recipes
 * @return array ok, steps, used (a box of a preset is among them)
 */
function ws_flow_quick_assist_steps($steps, $recipes)
{
    $out = array('ok' => true, 'steps' => $steps, 'used' => false);

    foreach (is_array($steps) ? $steps : array() as $at => $step) {
        if (!is_array($step)) {
            continue;
        }

        if (($step['kind'] ?? '') === 'assist') {
            $preset = null;

            foreach ($recipes as $recipe) {
                if (!empty($recipe['usable']) && ($recipe['key'] === ($step['preset'] ?? ''))) {
                    foreach ($recipe['steps'] as $own) {
                        $preset = ($own['kind'] === 'assist') ? $own['config'] : $preset;
                    }
                }
            }

            if ($preset === null) {
                return array('ok' => false) + $out;
            }

            $sent = ws_step_assist_normalize($step['config'] ?? array());
            $step['config'] = array('instruction' => $sent['instruction'], 'channel_id' => $sent['channel_id'], 'checks' => $sent['checks']) + $preset;
            $out['used'] = true;
        }

        if (!empty($step['steps'])) {
            $inner = ws_flow_quick_assist_steps($step['steps'], $recipes);

            if (!$inner['ok']) {
                return $inner;
            }

            $step['steps'] = $inner['steps'];
            $out['used'] = $out['used'] || $inner['used'];
        }

        $out['steps'][$at] = $step;
    }

    return $out;
}
