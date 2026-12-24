<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: two kinds of a designed form field
// (custom_form_kind.php) that change what a record's page prints.
//
// `video`   on a text box: the address of a YouTube or Vimeo video. A save
//           refuses any other address, and <field>__player prints the
//           service's own player. The player is built here from the video's
//           id, never from the text that was typed, so no address a person
//           writes becomes a frame of the page.
// `updated` on a date and time: when the record was updated, filled by hand
//           for a change worth telling. It counts only once it has come and
//           only when it is later than the field its `after` names (the
//           publication); otherwise the record reads as if it were empty.

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The video an address names, or null when it is no address of a YouTube or
 * Vimeo video. Takes the forms the two services give: the address bar, Share,
 * Shorts, a live stream, an unlisted Vimeo video, a player's own address,
 * with or without https://. The start time of the address is kept. Pure.
 *
 * @param mixed $address
 * @return array|null 'service' => YouTube|Vimeo, 'id', 'player' => the
 *                    address of the service's privacy-friendly player
 */
function pg_video_address($address)
{
    $address = is_scalar($address) ? trim((string)$address) : '';
    if ($address === '' || strlen($address) > 2000 || preg_match('/[\s<>"\']/', $address)) return null;
    if (!preg_match('#^[a-z][a-z0-9+.-]*:#i', $address)) $address = 'https://' . ltrim($address, '/');

    $parts = parse_url($address);
    if (!is_array($parts) || empty($parts['host']) || isset($parts['user']) || isset($parts['port'])
        || !in_array(strtolower(isset($parts['scheme']) ? $parts['scheme'] : ''), array('http', 'https'), true)) {
        return null;
    }

    $host  = preg_replace('/^(?:www|m|music)\./', '', strtolower($parts['host']));
    $path  = array_values(array_filter(explode('/', isset($parts['path']) ? $parts['path'] : ''), 'strlen'));
    $query = array();
    parse_str(isset($parts['query']) ? $parts['query'] : '', $query);
    $hash = array();
    parse_str(isset($parts['fragment']) ? $parts['fragment'] : '', $hash);
    $given = function ($from, $key) {
        return (isset($from[$key]) && is_string($from[$key])) ? $from[$key] : '';
    };

    if (in_array($host, array('youtube.com', 'youtube-nocookie.com', 'youtu.be'), true)) {
        $first = isset($path[0]) ? strtolower($path[0]) : '';
        if ($host === 'youtu.be') {
            $id = isset($path[0]) ? $path[0] : '';
        } elseif (in_array($first, array('embed', 'shorts', 'live', 'v', 'e'), true)) {
            $id = isset($path[1]) ? $path[1] : '';
        } elseif ($first === 'watch') {
            $id = isset($path[1]) ? $path[1] : $given($query, 'v');
        } else {
            $id = '';
        }
        // A video's id is 11 characters; "videoseries" is the player of a list.
        if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id) || $id === 'videoseries') return null;

        $start = 0;
        foreach (array($given($query, 't'), $given($query, 'start'), $given($hash, 't')) as $time) {
            if ($start === 0) $start = pg_video_start_seconds($time);
        }
        return array('service' => 'YouTube', 'id' => $id,
            'player' => 'https://www.youtube-nocookie.com/embed/' . $id . '?rel=0' . ($start > 0 ? '&start=' . $start : ''));
    }

    if ($host === 'vimeo.com' || $host === 'player.vimeo.com') {
        // The video's number stands alone or last after the place it was
        // opened from: /channels/<name>/<id>, /groups/<name>/videos/<id>,
        // /showcase/<id>/video/<id>, /video/<id>, /manage/videos/<id>.
        if (!preg_match('#^(?:(?:channels/[^/]+|ondemand/[^/]+|groups/[^/]+/videos|(?:showcase|album)/[0-9]+/video|video|videos|manage/videos)/)?([0-9]{1,15})(?:/([0-9a-f]{6,40}))?$#i', implode('/', $path), $m)) {
            return null;
        }
        // An unlisted video plays only with the key of its address.
        $key = isset($m[2]) ? $m[2] : $given($query, 'h');
        if (!preg_match('/^[0-9a-f]{6,40}$/i', $key)) $key = '';
        $start = pg_video_start_seconds($given($hash, 't'));
        return array('service' => 'Vimeo', 'id' => $m[1],
            'player' => 'https://player.vimeo.com/video/' . $m[1] . '?' . ($key !== '' ? 'h=' . $key . '&' : '') . 'dnt=1' . ($start > 0 ? '#t=' . $start . 's' : ''));
    }

    return null;
}

/**
 * A start time as the two services write it ("90", "90s", "1m30s", "1h2m3s")
 * in seconds; 0 when it is none, or a day or more. Pure.
 *
 * @param mixed $time
 * @return int
 */
function pg_video_start_seconds($time)
{
    $time = is_scalar($time) ? strtolower(trim((string)$time)) : '';
    if ($time === '' || strlen($time) > 12 || !preg_match('/^(?:([0-9]+)h)?(?:([0-9]+)m)?(?:([0-9]+)s?)?$/', $time, $m)) return 0;
    $seconds = 3600 * (int)(isset($m[1]) ? $m[1] : 0) + 60 * (int)(isset($m[2]) ? $m[2] : 0) + (int)(isset($m[3]) ? $m[3] : 0);
    return ($seconds < 86400) ? $seconds : 0;
}

/**
 * The player of a video address, '' when it names no video. Nothing plays
 * before the visitor presses it, the frame waits until it is near the screen,
 * and it takes the size of the box it stands in (Bootstrap's `ratio`). It
 * carries no cookie mark, like the starter design's players: the notice holds
 * known players by its own rule. Pure.
 *
 * @param mixed  $address
 * @param string $title the frame's name for a screen reader, plain text
 * @return string
 */
function pg_video_player_html($address, $title = '')
{
    $video = pg_video_address($address);
    if ($video === null) return '';
    $title = trim((string)$title);
    // YouTube's player asks which site shows it and stays dark without it.
    $html = '<iframe src="' . h($video['player']) . '" title="' . h($title !== '' ? $title : $video['service'])
          . '" allow="fullscreen; picture-in-picture; encrypted-media" allowfullscreen loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>';
    // A title's carets must not read as a token of the template.
    return str_replace('^', '&#94;', $html);
}

/**
 * Whether an answer is refused by a video field: it is filled and names no
 * YouTube or Vimeo video. Never for a field of another kind.
 *
 * @param array $field form_fields row: id, type; its rules are read when the
 *                     row does not carry them
 * @param mixed $value
 * @return bool
 */
function pg_cf_video_refused($field, $value)
{
    if (!is_array($field) || !isset($field['type']) || $field['type'] !== 'text box') return false;
    $value = is_scalar($value) ? trim((string)$value) : '';
    if ($value === '' || pg_video_address($value) !== null) return false;
    if (!array_key_exists('rules', $field)) {
        $field['rules'] = (!empty($field['id']) && pg_schema_has('form_fields', 'rules'))
            ? (string)db_value("SELECT rules FROM form_fields WHERE id = '" . (int)$field['id'] . "'") : '';
    }
    return pg_cf_field_kind($field)['is'] === 'video';
}

/**
 * The error a form shows for an answer pg_cf_video_refused() refuses, as
 * HTML; null when it passes.
 *
 * @param array $field form_fields row: id, type, label
 * @param mixed $value
 * @return string|null
 */
function pg_cf_video_error($field, $value)
{
    if (!pg_cf_video_refused($field, $value)) return null;
    $label = (isset($field['label']) && (string)$field['label'] !== '') ? (string)$field['label'] : (string)(isset($field['name']) ? $field['name'] : '');
    if (function_exists('pg_tr_label')) $label = pg_tr_label($label);
    return lang(array('string' => 'Please enter the address of a YouTube or Vimeo video for {var:1}, as your browser shows it.', 'vars' => h($label)));
}

/**
 * The moment an update time counts from, or 0 when it does not count: it is
 * empty, has not come yet, or is not later than the publication. Pure.
 *
 * @param mixed $updated   the stored date and time
 * @param mixed $published the stored publication date (and time), '' for none
 * @param int   $now
 * @return int unix time
 */
function pg_record_update_stamp($updated, $published, $now)
{
    $stamp = function ($text) {
        $text = is_scalar($text) ? trim((string)$text) : '';
        return ($text === '' || strpos($text, '0000') === 0) ? 0 : (int)strtotime($text);
    };
    $at = $stamp($updated);
    return ($at > 0 && $at <= $now && $at > $stamp($published)) ? $at : 0;
}

/**
 * form_data rows as a page prints them: an update time that does not count
 * (pg_record_update_stamp()) is emptied, so its words leave with it. Rows
 * carry form_id, data, field_name, field_type and field_rules; rows without
 * rules come back as they are. Pure.
 *
 * @param array    $data_rows
 * @param int|null $now
 * @return array
 */
function pg_record_update_rows($data_rows, $now = null)
{
    if (!is_array($data_rows)) return $data_rows;
    foreach ($data_rows as $i => $row) {
        if (empty($row['field_rules']) || strpos((string)$row['field_rules'], '"updated"') === false) continue;
        $kind = pg_cf_field_kind(array('type' => isset($row['field_type']) ? $row['field_type'] : '', 'rules' => $row['field_rules']));
        if ($kind['is'] !== 'updated') continue;
        $published = '';
        foreach ($data_rows as $other) {
            if ($kind['after'] !== '' && $other['form_id'] == $row['form_id']
                && mb_strtolower((string)$other['field_name'], 'UTF-8') === mb_strtolower($kind['after'], 'UTF-8')) {
                $published = (string)$other['data'];
                break;
            }
        }
        if (pg_record_update_stamp($row['data'], $published, $now === null ? time() : $now) === 0) $data_rows[$i]['data'] = '';
    }
    return $data_rows;
}

/**
 * When a record was last modified, for search engines and shared links: the
 * update time its editor gave while it counts, else its last save.
 *
 * @param int $form_id  the submitted form
 * @param int $modified forms.last_modified_timestamp
 * @return int unix time
 */
function pg_record_modified_time($form_id, $modified)
{
    if (!pg_schema_has('form_fields', 'rules')) return (int)$modified;
    $rows = db_items(
        "SELECT form_data.form_id, form_data.data, form_fields.name AS field_name,
                form_fields.type AS field_type, form_fields.rules AS field_rules
         FROM form_data
         INNER JOIN form_fields ON form_data.form_field_id = form_fields.id
         WHERE form_data.form_id = '" . (int)$form_id . "'
           AND form_fields.type IN ('date and time', 'date')");
    foreach (pg_record_update_rows((array)$rows) as $row) {
        if ($row['data'] === '' || pg_cf_field_kind(array('type' => $row['field_type'], 'rules' => $row['field_rules']))['is'] !== 'updated') continue;
        return (int)strtotime($row['data']);
    }
    return (int)$modified;
}

// What a video field's identifier ends with when it prints the player.
function pg_sw_player_suffix()
{
    return '__player';
}

/**
 * What <field>__player prints for one record: the player, named by the
 * record's title; its address alone where markup cannot stand (an attribute,
 * a condition); '' without a video.
 *
 * @param array $entry   the record's value (pg_sw_index_form_data()): data,
 *                       title_key (the identifier of the title field)
 * @param array $custom  the record's values, translated for the page
 * @param bool  $as_text
 * @return string HTML
 */
function pg_sw_player_output($entry, $custom, $as_text)
{
    $video = pg_video_address(isset($entry['data']) ? $entry['data'] : '');
    if ($video === null) return '';
    if ($as_text) return h($video['player']);
    $key = isset($entry['title_key']) ? (string)$entry['title_key'] : '';
    return pg_video_player_html($entry['data'], ($key !== '' && isset($custom[$key]['data'])) ? (string)$custom[$key]['data'] : '');
}
