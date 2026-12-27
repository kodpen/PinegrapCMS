<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the times in what an assistant's reading tools answer. The
 * Site API writes a moment in UTC ("2026-12-24T22:22:00Z"). A model that
 * is handed it tells the bare day, which near midnight is not the site's:
 * that moment is 25 December, 01:22, in Istanbul. So every reading tool
 * passes its answer through here: the day and the hour are the site's, with
 * their distance from UTC ("2026-12-25T01:22:00+03:00"). It is still one
 * moment, also in the hour that comes twice when the clocks go back, and a
 * filter or a proposal's date takes it as it stands (api_time_parse(),
 * ws_change_local_moment()).
 *
 * The Site API and its MCP twin answer UTC, as they tell outside
 * applications; only what a tool of ws_ai_step() reads is changed.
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
 * A moment as a model reads it, in the site's zone. Pure.
 *
 * @param int $unix
 * @return string YYYY-MM-DDTHH:MM:SS+hh:mm
 */
function ws_ai_time_in_zone($unix)
{
    return date('Y-m-d\TH:i:sP', (int) $unix);
}

/**
 * A UTC time as api_time() writes it, in the site's zone; anything else as
 * it is. Pure.
 *
 * @param mixed $value
 * @return mixed
 */
function ws_ai_time_told($value)
{
    if (!is_string($value) || (strlen($value) !== 20) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})Z$/D', $value, $part)
        || !checkdate((int) $part[2], (int) $part[3], (int) $part[1]) || ((int) $part[4] > 23) || ((int) $part[5] > 59) || ((int) $part[6] > 59)) {
        return $value;
    }

    return ws_ai_time_in_zone(gmmktime((int) $part[4], (int) $part[5], (int) $part[6], (int) $part[2], (int) $part[3], (int) $part[1]));
}

/**
 * What an assistant's tool read, its times in the site's zone. The same
 * tools run for a Site API route (ws_ai_tool_caller()): an application is
 * answered in UTC, as everywhere there.
 *
 * @param array $read
 * @return array
 */
function ws_ai_times_tell($read)
{
    return (function_exists('ws_ai_tool_caller') && ws_ai_tool_caller()) ? $read : ws_ai_times_walk($read);
}

/**
 * The versions of a canvas a model reads, "2026-12-24 22:22 UTC" in the
 * site's zone. What the canvas says is not looked at. Pure.
 *
 * @param array $read ws_canvas_ai_read()
 * @return array
 */
function ws_ai_times_versions($read)
{
    foreach ((array) ($read['versions'] ?? array()) as $i => $version) {
        if (preg_match('/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2}) UTC$/D', (string) ($version['created_at'] ?? ''), $part)) {
            $read['versions'][$i]['created_at'] = ws_ai_time_told($part[1] . 'T' . $part[2] . ':00Z');
        }
    }

    return $read;
}

/**
 * Every UTC time in it in the site's zone, at any depth. A list's cursor
 * goes back as it came. Pure.
 *
 * @param array $node
 * @return array
 */
function ws_ai_times_walk($node)
{
    foreach ($node as $name => $value) {
        if (is_array($value)) {
            $node[$name] = ws_ai_times_walk($value);
        } elseif ($name !== 'next_cursor') {
            $node[$name] = ws_ai_time_told($value);
        }
    }

    return $node;
}
