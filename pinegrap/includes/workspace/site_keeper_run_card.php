<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the work card of a run of the Site keeper. It is posted once
 * there is something on it: a change, a proposal, a question, something found,
 * a failure or a stop. A run that changed, proposed and found nothing posts
 * none, so an hourly duty rings nobody for nothing; it stands in the run list
 * and is counted in the summary.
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
 * Does a job post its card late? A run of a duty does. Its trial and a run a
 * person asked for (site_keeper_person.php), which somebody waits to read, do
 * not, nor does a run of an assistant outside the site, whose answer has no
 * word on what it found and whose proposals come while it works. Pure.
 *
 * @param array $job ws_assist_jobs
 * @return bool
 */
function ws_keeper_card_late($job)
{
    $config = json_decode((string) ($job['config'] ?? ''), true);

    return pg_user_id_is_keeper($job['actor_id'] ?? 0) && empty($job['trial']) && empty($config['asked_by']) && (preg_match('/^(ai$|model:)/', (string) ($job['assistant'] ?? '')) === 1);
}

/**
 * A run's tools with the closing answer's word on whether it found anything.
 * Pure.
 *
 * @param array[] $tools
 * @return array[]
 */
function ws_keeper_found_tools($tools)
{
    foreach ($tools as $at => $tool) {
        if (($tool['function']['name'] ?? '') === 'answer') {
            $tools[$at]['function']['parameters']['properties'] = (object) ((array) $tool['function']['parameters']['properties'] + array(
                'found' => array('type' => 'boolean', 'description' => 'false when you looked and there was nothing: nothing to change, to propose or to tell a person. No card is posted then. true for anything a person should read, also when you were kept from it.'),
            ));
        }
    }

    return $tools;
}

/**
 * Keeps with the job what its closing answer says of having found anything,
 * before the answer is delivered, as the job ends in there. Only a plain
 * false counts: an answer without it found something.
 *
 * @param array $row  ws_ai_requests
 * @param array $args the closing answer's fields
 */
function ws_keeper_found_keep($row, $args)
{
    $job = ((int) ($row['assist_job_id'] ?? 0) > 0) ? ws_assist_job((int) $row['assist_job_id']) : null;

    if (!$job || !ws_keeper_card_late($job) || ws_assist_second_is($row)) {
        return;
    }

    $none = (($args['found'] ?? null) === false) && (($args['tell'] ?? null) !== true);
    ws_assist_config_change((int) $job['id'], function ($config) use ($none) {
        return array('found' => !$none) + $config;
    });
}

/**
 * Does a run that ended leave no card? Pure.
 *
 * @param array  $job     ws_assist_jobs, with its config
 * @param string $outcome ws_assist_outcome()
 * @return bool
 */
function ws_keeper_card_none($job, $outcome)
{
    $config = json_decode((string) ($job['config'] ?? ''), true);

    return ((string) $outcome === 'nothing') && (($config['found'] ?? null) === false);
}

/**
 * Posts the card of a run of a duty, once.
 *
 * @param int $job_id
 * @return int the message's id, 0 for none
 */
function ws_keeper_card_post($job_id)
{
    $job = ws_assist_job((int) $job_id);

    if (!$job || !ws_keeper_card_late($job)) {
        return (int) ($job['message_id'] ?? 0);
    }

    $channel = ((int) $job['message_id'] === 0) ? ws_channel((int) $job['channel_id']) : null;

    return $channel ? ws_assist_card_post($job, $channel, array('assistant' => (string) $job['assistant']) + (array) json_decode((string) $job['config'], true)) : (int) $job['message_id'];
}
