<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the advisor's tokens of a job of the "Complete with an
 * assistant" flow box: those of a second model the gateway asked during a
 * call (ws_ai_usage_tokens(), advisor). A request's calls add them up in the
 * job's config and its end puts them on its item's line in the log; they are
 * in no other token count. Apart from assist_jobs.php, with the change of a
 * job's config they need, because the parts that answer a question about the
 * assistants (parts.php) load what a call's answer reaches.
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
 * Changes a job's config as it stands now: written only over the text it was
 * read from, else read again, so two workers' changes both stay.
 *
 * @param int      $job_id
 * @param callable $change the config, decoded => the config; may run again
 * @return bool whether it stands as $change left it
 */
function ws_assist_config_change($job_id, $change)
{
    for ($try = 0; $try < 8; $try++) {
        $had = db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'");
        $config = json_decode((string) $had, true);

        if (!is_array($config)) {
            return false;
        }

        $new = (string) json_encode($change($config), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($new === (string) $had) {
            return true;
        }

        if ($new === '') {
            return false;
        }

        db_q("UPDATE ws_assist_jobs SET config = ? WHERE id = ? AND BINARY config = ?", array($new, (int) $job_id, (string) $had));

        if ((int) mysqli_affected_rows(db::$con) === 1) {
            return true;
        }

        usleep(20000 * ($try + 1));
    }

    return false;
}

/**
 * The advisor's tokens a job's requests used: request id => tokens, from its
 * config. They are in no token count of the job. Pure.
 *
 * @param array|string|null $config ws_assist_jobs.config, decoded or as kept
 * @return int[]
 */
function ws_assist_advisor_tokens($config)
{
    $config = is_array($config) ? $config : json_decode((string) $config, true);
    $kept = is_array($config) ? ($config['advisor_tokens'] ?? null) : null;

    return array_filter(array_map('intval', array_filter(is_array($kept) ? $kept : array(), 'is_numeric')), function ($tokens) {
        return $tokens > 0;
    });
}

/**
 * A job's config with a call's advisor tokens added to its request. Pure.
 *
 * @param array $config
 * @param int   $request_id
 * @param int   $tokens
 * @return array
 */
function ws_assist_advisor_added($config, $request_id, $tokens)
{
    $kept = ws_assist_advisor_tokens($config);
    $kept[(int) $request_id] = (int) min(WS_AI_TOKENS_MAX, ($kept[(int) $request_id] ?? 0) + (int) $tokens);
    $config['advisor_tokens'] = $kept;

    return $config;
}

/**
 * Adds a call's advisor tokens to its request on the request's job; a request
 * outside a job keeps none.
 *
 * @param int $request_id
 * @param int $tokens above 0
 */
function ws_assist_advisor_add($request_id, $tokens)
{
    $job_id = pg_schema_has('ws_ai_requests', 'assist_job_id') ? (int) db_value("SELECT assist_job_id FROM ws_ai_requests WHERE id = '" . (int) $request_id . "'") : 0;

    if ($job_id > 0) {
        ws_assist_config_change($job_id, function ($config) use ($request_id, $tokens) {
            return ws_assist_advisor_added($config, $request_id, $tokens);
        });
    }
}

/**
 * A log with an item's advisor tokens on the line that shows its tokens
 * (ws_assist_record_item_tokens()): its first record_read line, else its
 * first line while nothing is folded. They replace what the line had, as the
 * item's tokens are its latest request's. Pure.
 *
 * @param array[] $lines  ws_assist_log_lines()
 * @param int     $item
 * @param int     $tokens 0 takes them off
 * @return array[]
 */
function ws_assist_advisor_on_line($lines, $item, $tokens)
{
    $at = null;
    $folded = false;

    foreach ($lines as $index => $line) {
        $folded = $folded || isset($line['values']['folded']);

        if (((int) ($line['item'] ?? 0) === (int) $item) && (($at === null) || (((string) $line['kind'] === 'record_read') && ((string) $lines[$at]['kind'] !== 'record_read')))) {
            $at = $index;
        }
    }

    if (($at === null) || ($folded && ((string) $lines[$at]['kind'] !== 'record_read'))) {
        return $lines;
    }

    unset($lines[$at]['advisor']);

    if ((int) $tokens > 0) {
        $lines[$at]['advisor'] = (int) $tokens;
    }

    return $lines;
}

/**
 * Puts a request's advisor tokens on its item's line in the job's log:
 * written only over the text it was read from, else read again, so a line
 * added meanwhile stays.
 *
 * @param int $job_id
 * @param int $item
 * @param int $tokens
 */
function ws_assist_advisor_put($job_id, $item, $tokens)
{
    for ($try = 0; $try < 8; $try++) {
        $had = (string) db_value("SELECT log FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'");
        $lines = ws_assist_log_lines($had);
        $put = ws_assist_advisor_on_line($lines, $item, $tokens);

        if ($put === $lines) {
            return;
        }

        db_q("UPDATE ws_assist_jobs SET log = ? WHERE id = ? AND BINARY log = ?", array(implode('', array_map('ws_assist_log_line', $put)), (int) $job_id, $had));

        if ((int) mysqli_affected_rows(db::$con) === 1) {
            return;
        }

        usleep(20000 * ($try + 1));
    }
}
