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
//           refuses any other address, and <field>__player prints a play
//           button; only its press puts the service's own player there, so
//           nothing of another site loads before the visitor asks for it.
//           The player's address is built here from the video's id, never
//           from the text that was typed, so no address a person writes
//           becomes a frame of the page.
// `updated` on a date and time: when the record was updated, filled by hand
//           for a change worth telling. It counts only once it has come and
//           only when it is later than the field its `after` names (the
//           publication); otherwise the record reads as if it were empty.

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The services a video field takes, the one list of them: name =>
 * 'hosts' (without www., m. or music.) and 'read', which gives the parts of
 * an address ('host', 'path' => its segments, 'query', 'hash' => its
 * parameters) as array('id', 'player', 'page'), or null when it names no
 * video. A new service is a row here.
 *
 * @return array
 */
function pg_video_services()
{
    return array(
        'YouTube' => array('hosts' => array('youtube.com', 'youtube-nocookie.com', 'youtu.be'), 'read' => 'pg_video_read_youtube'),
        'Vimeo'   => array('hosts' => array('vimeo.com', 'player.vimeo.com'), 'read' => 'pg_video_read_vimeo'),
    );
}

/**
 * The video an address names, or null when it is no video's address of the
 * services taken (pg_video_services()). Takes the forms a service gives: the
 * address bar, Share, Shorts, a live stream, an unlisted Vimeo video, a
 * player's own address, with or without https://. The start time of the
 * address is kept. Pure.
 *
 * @param mixed $address
 * @return array|null 'service' => its name, 'id', 'player' => the address of
 *                    the service's privacy-friendly player, 'page' => the
 *                    video's own page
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

    $given = array(
        'host' => preg_replace('/^(?:www|m|music)\./', '', strtolower($parts['host'])),
        'path' => array_values(array_filter(explode('/', isset($parts['path']) ? $parts['path'] : ''), 'strlen')),
    );
    foreach (array('query' => 'query', 'fragment' => 'hash') as $part => $name) {
        parse_str(isset($parts[$part]) ? $parts[$part] : '', $values);
        $given[$name] = array_filter($values, 'is_string');
    }

    foreach (pg_video_services() as $name => $service) {
        if (!in_array($given['host'], $service['hosts'], true)) continue;
        $video = call_user_func($service['read'], $given);
        return ($video === null) ? null : array('service' => $name) + $video;
    }
    return null;
}

// A YouTube address read (pg_video_services()).
function pg_video_read_youtube($given)
{
    $path  = $given['path'];
    $first = isset($path[0]) ? strtolower($path[0]) : '';
    $id    = '';
    if ($given['host'] === 'youtu.be') {
        $id = isset($path[0]) ? $path[0] : '';
    } elseif (in_array($first, array('embed', 'shorts', 'live', 'v', 'e'), true)) {
        $id = isset($path[1]) ? $path[1] : '';
    } elseif ($first === 'watch') {
        $id = isset($path[1]) ? $path[1] : (isset($given['query']['v']) ? $given['query']['v'] : '');
    }
    // A video's id is 11 characters; "videoseries" is the player of a list.
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id) || $id === 'videoseries') return null;

    $start = 0;
    foreach (array(array('query', 't'), array('query', 'start'), array('hash', 't')) as $at) {
        if ($start === 0 && isset($given[$at[0]][$at[1]])) $start = pg_video_start_seconds($given[$at[0]][$at[1]]);
    }
    return array('id' => $id,
        'player' => 'https://www.youtube-nocookie.com/embed/' . $id . '?rel=0' . ($start > 0 ? '&start=' . $start : ''),
        'page'   => 'https://www.youtube.com/watch?v=' . $id);
}

// A Vimeo address read (pg_video_services()). The video's number stands
// alone or last after the place it was opened from: /channels/<name>/<id>,
// /groups/<name>/videos/<id>, /showcase/<id>/video/<id>, /video/<id>.
function pg_video_read_vimeo($given)
{
    if (!preg_match('#^(?:(?:channels/[^/]+|ondemand/[^/]+|groups/[^/]+/videos|(?:showcase|album)/[0-9]+/video|video|videos|manage/videos)/)?([0-9]{1,15})(?:/([0-9a-f]{6,40}))?$#i', implode('/', $given['path']), $m)) {
        return null;
    }
    // An unlisted video plays only with the key of its address.
    $key = isset($m[2]) ? $m[2] : (isset($given['query']['h']) ? $given['query']['h'] : '');
    if (!preg_match('/^[0-9a-f]{6,40}$/i', $key)) $key = '';
    $start = pg_video_start_seconds(isset($given['hash']['t']) ? $given['hash']['t'] : '');
    return array('id' => $m[1],
        'player' => 'https://player.vimeo.com/video/' . $m[1] . '?' . ($key !== '' ? 'h=' . $key . '&' : '') . 'dnt=1' . ($start > 0 ? '#t=' . $start . 's' : ''),
        'page'   => 'https://vimeo.com/' . $m[1] . ($key !== '' ? '/' . $key : ''));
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
 * What stands for a video on a page, '' when the address names none: a
 * button of the player's size (Bootstrap's 16:9 ratio) with the field's label
 * and the service's name, over the record's own picture. Its press puts the
 * service's player in its place and starts it; before that nothing is asked
 * of the service, no picture either. Without scripts it is a link to the
 * video's page.
 *
 * @param mixed  $address
 * @param string $label   the video field's label, plain text
 * @param string $title   the record's title, plain text: names the player
 * @param string $picture the address of the record's picture, '' for none
 * @return string HTML
 */
function pg_video_player_html($address, $label = '', $title = '', $picture = '')
{
    $video = pg_video_address($address);
    if ($video === null) return '';
    $label = (trim((string)$label) !== '') ? trim((string)$label) : lang('Video');
    $title = trim((string)$title);

    // The visitor's press is what starts it.
    $player = preg_replace('/(?=#|$)/', '&autoplay=1', $video['player'], 1);
    $html = '<div class="ratio ratio-16x9">'
          . '<button type="button" class="btn btn-dark border-0 rounded-0 p-0 overflow-hidden" data-pg-play="' . h($player) . '" data-pg-play-title="' . h($title !== '' ? $title : $label) . '">'
          . ($picture !== '' ? '<img src="' . h($picture) . '" alt="" loading="lazy" class="position-absolute top-0 start-0 w-100 h-100 object-fit-cover">' : '')
          . '<span class="position-absolute top-50 start-50 translate-middle d-inline-flex align-items-center gap-2 px-3 py-2 rounded-pill bg-black text-white text-nowrap mw-100">'
          . '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true" class="flex-shrink-0"><path d="M4 2.5v11l9-5.5z"/></svg>'
          . '<span class="text-truncate">' . h($label) . '</span><span class="small">' . h($video['service']) . '</span></span></button>'
          . '<noscript><a class="d-flex align-items-center justify-content-center w-100 h-100 bg-black text-white" href="' . h($video['page']) . '">' . h($label) . ' (' . h($video['service']) . ')</a></noscript>'
          . pg_video_player_script() . '</div>';
    // A title's carets must not read as a token of the template.
    return str_replace('^', '&#94;', $html);
}

// The script of the play button: one listener a page, however many videos.
function pg_video_player_script()
{
    return '<script>if(!window.pgVideoPlay){window.pgVideoPlay=1;document.addEventListener("click",function(e){'
         . 'var b=e.target.closest?e.target.closest("button[data-pg-play]"):null;if(!b)return;'
         . 'var f=document.createElement("iframe");f.title=b.getAttribute("data-pg-play-title");'
         . 'f.allow="autoplay; fullscreen; picture-in-picture; encrypted-media";f.allowFullscreen=true;'
         // YouTube's player asks which site shows it and stays dark without it.
         . 'f.referrerPolicy="strict-origin-when-cross-origin";f.src=b.getAttribute("data-pg-play");'
         . 'b.parentNode.replaceChild(f,b);f.focus();});}</script>';
}

/**
 * Whether an answer is refused by a video field: it is filled and names no
 * video of the services taken. Never for a field of another kind.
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
    return lang(array('string' => 'Please enter the address of a video for {var:1}, as your browser shows it. These services are taken: {var:2}.',
        'vars' => array(h($label), h(implode(', ', array_keys(pg_video_services()))))));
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
 * What <field>__player prints for one record: the video's play button
 * (pg_video_player_html()) over the record's share picture; the player's
 * address alone where markup cannot stand (an attribute, a condition); ''
 * without a video.
 *
 * @param array $entry   the record's value (pg_sw_index_form_data()): data,
 *                       label, form_id, title_key (the identifier of the
 *                       title field)
 * @param array $custom  the record's values, translated for the page
 * @param bool  $as_text
 * @return string HTML
 */
function pg_sw_player_output($entry, $custom, $as_text)
{
    $video = pg_video_address(isset($entry['data']) ? $entry['data'] : '');
    if ($video === null) return '';
    if ($as_text) return h($video['player']);

    $key   = isset($entry['title_key']) ? (string)$entry['title_key'] : '';
    $title = ($key !== '' && isset($custom[$key]['data'])) ? (string)$custom[$key]['data'] : '';
    $label = isset($entry['label']) ? (string)$entry['label'] : '';
    if (function_exists('pg_tr_label')) $label = pg_tr_label($label);

    $picture = null;
    if (!empty($entry['form_id'])) {
        $page_id = (int)db_value("SELECT page_id FROM forms WHERE id = '" . (int)$entry['form_id'] . "'");
        $picture = pg_resolve_submitted_form_og_image($page_id, (int)$entry['form_id']);
    }
    return pg_video_player_html($entry['data'], $label, $title, isset($picture['url']) ? (string)$picture['url'] : '');
}
