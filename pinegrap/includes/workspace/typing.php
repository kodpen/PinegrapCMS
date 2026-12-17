<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the typing line: "{name} is typing…" above the writing box of
 * a channel, a discussion and a direct message.
 *
 * A browser whose writing box changed in the last few seconds says so with
 * its next look (ws_sync), never with a request of its own. The marks live
 * in one small stamp file per channel under data/temp, as a live call's
 * stamp does (calls.php): a channel nobody writes in costs one file check
 * and no query. A mark older than WS_TYPING_LIFE seconds is not shown and
 * is swept; a stamp left with no live mark is deleted. Where data/temp
 * cannot be written no mark is kept and the line is simply not shown.
 *
 * Agents and assistants write no mark (their work shows in their own
 * waiting line); a talk with an assistant and a mailbox's room keep none.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Seconds a typing mark is shown after the browser last said so. */
define('WS_TYPING_LIFE', 8);

/** The most marks one stamp keeps: a bound on what a read decodes. */
define('WS_TYPING_MAX_MARKS', 20);

/**
 * The stamp file of one channel's typing marks.
 *
 * @param int $channel_id
 * @return string
 */
function ws_typing_stamp_path($channel_id)
{
    return PG_FUNCTIONS_DIR . '/data/temp/ws_typing_' . (int) $channel_id;
}

/**
 * Can stamps be kept: the folder is there and can be written?
 *
 * @return bool
 */
function ws_typing_stamp_usable()
{
    static $usable = null;

    if ($usable === null) {
        $directory = dirname(ws_typing_stamp_path(0));
        $usable = is_dir($directory) && (function_exists('pg_dir_writable') ? pg_dir_writable($directory) : is_writable($directory));
    }

    return $usable;
}

/**
 * Does the channel keep a typing line at all? A talk with an assistant and a
 * mailbox's room do not.
 *
 * @param array $channel
 * @return bool
 */
function ws_typing_channel_has_line($channel)
{
    if (!is_array($channel) || ((int) ($channel['id'] ?? 0) <= 0)) {
        return false;
    }

    return !in_array((string) ($channel['kind'] ?? ''), array('assistant', 'mailbox'), true);
}

/**
 * The marks a stamp's text holds, as user id => array(at, name). Anything
 * that is not a well-formed mark is left out. Pure.
 *
 * @param string $raw
 * @return array
 */
function ws_typing_marks_read($raw)
{
    $data = json_decode((string) $raw, true);
    $marks = array();

    if (!is_array($data)) {
        return $marks;
    }

    foreach ($data as $user_id => $mark) {
        $user_id = (int) $user_id;

        if (($user_id <= 0) || !is_array($mark) || !isset($mark[0], $mark[1]) || !is_numeric($mark[0]) || !is_string($mark[1]) || (trim($mark[1]) === '')) {
            continue;
        }

        $marks[$user_id] = array((int) $mark[0], $mark[1]);

        if (count($marks) >= WS_TYPING_MAX_MARKS) {
            break;
        }
    }

    return $marks;
}

/**
 * The marks still live at $now: those older than WS_TYPING_LIFE seconds
 * are swept. A mark from the future (a clock moved back) counts as now. Pure.
 *
 * @param array $marks ws_typing_marks_read()
 * @param int   $now
 * @return array
 */
function ws_typing_marks_live($marks, $now)
{
    $live = array();

    foreach ((array) $marks as $user_id => $mark) {
        if (($now - min((int) $mark[0], $now)) < WS_TYPING_LIFE) {
            $live[(int) $user_id] = $mark;
        }
    }

    return $live;
}

/**
 * The marks after one person said they are writing ($on) or stopped. Old
 * marks are swept on the way. Pure.
 *
 * @param array  $marks
 * @param int    $user_id
 * @param string $name
 * @param bool   $on
 * @param int    $now
 * @return array
 */
function ws_typing_marks_put($marks, $user_id, $name, $on, $now)
{
    $marks = ws_typing_marks_live($marks, $now);
    unset($marks[(int) $user_id]);

    if ($on && ((int) $user_id > 0) && (trim((string) $name) !== '')) {
        // The newest first, so a full stamp drops its oldest writer.
        $marks = array((int) $user_id => array((int) $now, (string) $name)) + $marks;
        $marks = array_slice($marks, 0, WS_TYPING_MAX_MARKS, true);
    }

    return $marks;
}

/**
 * The names the line shows to one reader: the live marks of everyone else,
 * the longest-writing first. Pure.
 *
 * @param array $marks
 * @param int   $reader_id
 * @param int   $now
 * @return string[]
 */
function ws_typing_names($marks, $reader_id, $now)
{
    $live = ws_typing_marks_live($marks, $now);
    unset($live[(int) $reader_id]);

    uasort($live, function ($a, $b) {
        return $a[0] - $b[0];
    });

    $names = array();

    foreach ($live as $mark) {
        $names[] = $mark[1];
    }

    return $names;
}

/**
 * Writes one person's mark in a channel's stamp, or takes it away. A
 * writer who is not in the stamp and stops changes nothing: no file is
 * opened beyond the check.
 *
 * @param int    $channel_id
 * @param int    $user_id
 * @param string $name
 * @param bool   $on
 */
function ws_typing_mark($channel_id, $user_id, $name, $on)
{
    if (!ws_typing_stamp_usable() || ((int) $channel_id <= 0) || ((int) $user_id <= 0)) {
        return;
    }

    $path = ws_typing_stamp_path($channel_id);

    if (!$on && !is_file($path)) {
        return;
    }

    $handle = @fopen($path, 'c+');

    if (!$handle) {
        return;
    }

    if (@flock($handle, LOCK_EX)) {
        $now = time();
        $before = ws_typing_marks_read((string) stream_get_contents($handle));
        $after = ws_typing_marks_put($before, $user_id, $name, $on, $now);

        if (empty($after)) {
            flock($handle, LOCK_UN);
            fclose($handle);
            @unlink($path);
            clearstatcache(true, $path);
            return;
        }

        if ($after !== $before) {
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($after));
            fflush($handle);
        }

        flock($handle, LOCK_UN);
    }

    fclose($handle);
}

/**
 * The names the typing line shows one reader of a channel. Without a stamp:
 * one file check, no query. A stamp whose newest mark is too old is swept.
 *
 * @param int $channel_id
 * @param int $reader_id
 * @return string[]
 */
function ws_typing_for($channel_id, $reader_id)
{
    $path = ws_typing_stamp_path($channel_id);

    if (((int) $channel_id <= 0) || !is_file($path)) {
        return array();
    }

    $now = time();
    $changed = (int) @filemtime($path);

    // Nobody said anything for a mark's whole life: the stamp is swept.
    if ($changed && (($now - $changed) >= WS_TYPING_LIFE)) {
        @unlink($path);
        clearstatcache(true, $path);
        return array();
    }

    return ws_typing_names(ws_typing_marks_read((string) @file_get_contents($path)), $reader_id, $now);
}

/**
 * The ws_sync part of the typing line: takes the reader's own mark as their
 * browser sent it, then gives the names of everyone else writing there.
 *
 * @param array      $viewer
 * @param array      $channel
 * @param mixed|null $typing the request's typing: 1 writing, 0 stopped, null not said
 * @return string[]|null null where the channel keeps no line
 */
function ws_typing_sync($viewer, $channel, $typing)
{
    if (!ws_typing_channel_has_line($channel)) {
        return null;
    }

    $channel_id = (int) $channel['id'];
    $viewer_id = (int) ($viewer['id'] ?? 0);

    if ($typing !== null) {
        $on = !empty($typing) && ws_can_post_channel($viewer, $channel);
        ws_typing_mark($channel_id, $viewer_id, $on ? ws_person_name($viewer_id) : '', $on);
    }

    return ws_typing_for($channel_id, $viewer_id);
}

/**
 * The typing line's words in the workspace script.
 *
 * @return array key => text
 */
function ws_typing_js_strings()
{
    return array(
        'typing_one'     => ws_js_template('{var:1} is typing…', 1),
        'typing_two'     => ws_js_template('{var:1} and {var:2} are typing…', 2),
        'typing_several' => lang('Several people are typing…'),
    );
}
