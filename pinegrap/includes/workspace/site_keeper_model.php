<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the stop for a faulty model version, for a site's own connected
 * models: the licence's daily answer may name versions that must not run
 * unattended. The Site keeper on such a version starts nothing, tells it once
 * and waits for another version or another assistant. The list only stops:
 * nothing starts by it.
 *
 * The site knows a version by the name in an answer of the assistant. A
 * keeper that stands still gets none, so a stop by such a name lets one run
 * begin once a day; it is cut before any tool runs while the name is the same.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

/** The name the list has in the block ai of a licence answer. */
define('WS_KEEPER_MODELS_FIELD', 'unattended_stop');

/** The rows of config_text: the list, and the version each assistant answered with. */
define('WS_KEEPER_MODELS_ROW', 'ws_site_keeper_models_stopped');
define('WS_KEEPER_MODEL_SEEN_ROW', 'ws_site_keeper_model_seen');

/** How long an answer's version stands before it is looked at again. */
define('WS_KEEPER_MODEL_SECONDS', 86400);

/**
 * The list as it is kept: names in small letters, each once. Pure.
 *
 * @param mixed $list
 * @return string[]|null null for anything but a list of short names, which is
 *                       then ignored whole
 */
function ws_keeper_models_list($list)
{
    $out = array();

    if (!is_array($list) || (count($list) > 500) || ($list && (array_keys($list) !== range(0, count($list) - 1)))) {
        return null;
    }

    foreach ($list as $name) {
        $name = is_string($name) ? mb_strtolower(trim($name)) : '';

        if (($name === '') || (mb_strlen($name) > 190)) {
            return null;
        }

        $out[$name] = $name;
    }

    return array_values($out);
}

/**
 * Keeps the list of a licence answer (ws_ai_quota_keep()).
 * An answer without it, or with anything else in its place, leaves what is
 * kept; an empty list clears it.
 *
 * @param array $json
 */
function ws_keeper_models_keep($json)
{
    $list = ws_keeper_models_list(is_array($json['ai'] ?? null) ? ($json['ai'][WS_KEEPER_MODELS_FIELD] ?? null) : null);

    if ($list !== null) {
        $text = (string) json_encode($list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($text !== (pg_config_text(WS_KEEPER_MODELS_ROW) ?: '[]')) {
            pg_config_text_save(WS_KEEPER_MODELS_ROW, $text);
        }
    }
}

/**
 * The versions the assistants answered with: assistant => version, at, told.
 *
 * @return array
 */
function ws_keeper_models_seen()
{
    $kept = &pg_config_texts_kept();
    unset($kept[WS_KEEPER_MODEL_SEEN_ROW]);
    $seen = json_decode(pg_config_text(WS_KEEPER_MODEL_SEEN_ROW), true);

    return is_array($seen) ? $seen : array();
}

/**
 * Keeps the version of a connected model's answer to one of the keeper's requests. Written
 * only when it is another one or the kept one grew old.
 *
 * @param array $row  ws_ai_requests
 * @param mixed $json the answer
 * @param int   $now
 */
function ws_keeper_model_answered($row, $json, $now)
{
    $version = is_array($json) && is_string($json['model'] ?? null) ? mb_substr(trim($json['model']), 0, 190) : '';
    $assistant = (string) ($row['agent'] ?? '');

    if (!pg_user_id_is_keeper($row['requested_by'] ?? 0) || ($version === '') || (strpos($assistant, 'model:') !== 0)) {
        return;
    }

    $seen = ws_keeper_models_seen();
    $was = is_array($seen[$assistant] ?? null) ? $seen[$assistant] : array();

    if ((($was['version'] ?? '') === $version) && ((int) $now - (int) ($was['at'] ?? 0) < WS_KEEPER_MODEL_SECONDS)) {
        return;
    }

    $seen[$assistant] = array('version' => $version, 'at' => (int) $now) + $was;
    pg_config_text_save(WS_KEEPER_MODEL_SEEN_ROW, (string) json_encode($seen, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/**
 * The name by which an assistant must not run unattended now: the model it is
 * set to, or the version it answered with within the last day. Pure.
 *
 * @param string[] $list    ws_keeper_models_list()
 * @param string   $set     the model it is set to
 * @param array    $seen    version, at
 * @param int      $now
 * @return string '' when it may
 */
function ws_keeper_model_stopped_by($list, $set, $seen, $now)
{
    $version = ((int) $now - (int) ($seen['at'] ?? 0) < WS_KEEPER_MODEL_SECONDS) ? (string) ($seen['version'] ?? '') : '';

    foreach (array((string) $set, $version) as $name) {
        if (($name !== '') && in_array(mb_strtolower($name), (array) $list, true)) {
            return $name;
        }
    }

    return '';
}

/**
 * ws_keeper_model_stopped_by() for an assistant of this site.
 *
 * @param string $assistant model:<id>; nothing is compared for another one
 * @param int    $now
 * @return string
 */
function ws_keeper_model_stopped($assistant, $now)
{
    $list = (strpos((string) $assistant, 'model:') === 0) ? ws_keeper_models_list(json_decode(pg_config_text(WS_KEEPER_MODELS_ROW), true)) : array();
    $model = $list ? ws_model_agent_row((int) substr((string) $assistant, 6)) : null;

    if (!$model) {
        return '';
    }

    return ws_keeper_model_stopped_by($list, (string) $model['model'], (array) (ws_keeper_models_seen()[(string) $assistant] ?? array()), $now);
}

/**
 * Whether this stop is still to be told: once for a version of an assistant,
 * whatever the day. It counts as told from then on.
 *
 * @param string $assistant
 * @param string $version ws_keeper_model_stopped()
 * @return bool
 */
function ws_keeper_model_tell_due($assistant, $version)
{
    $seen = ws_keeper_models_seen();
    $was = is_array($seen[$assistant] ?? null) ? $seen[$assistant] : array();

    if (($was['told'] ?? '') === (string) $version) {
        return false;
    }

    $seen[$assistant] = array('told' => (string) $version) + $was + array('version' => '', 'at' => 0);

    return pg_config_text_save(WS_KEEPER_MODEL_SEEN_ROW, (string) json_encode($seen, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/**
 * The sentence of the stop for the keeper's screen, '' while there is none.
 *
 * @param string $assistant
 * @param int    $now
 * @return string
 */
function ws_keeper_model_said($assistant, $now)
{
    $version = ws_keeper_model_stopped($assistant, $now);

    return ($version === '') ? '' : lang(array('string' => 'The Site keeper was stopped: the version “{var:1}” of its assistant must not work unattended for now. It goes on with another version or another assistant.', 'vars' => $version));
}
