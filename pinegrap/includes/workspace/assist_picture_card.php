<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - how a card shows the pictures a flow's assistant puts on a
 * record (assist_picture.php): small, with their alternative text and a
 * photo's credit, the old ones beside the new, on the proposal's row of the
 * work card and in "See the difference". Each reader sees a file by their
 * own right on it: one they may not open is "A picture", with no name and no
 * address in the page; a record's file keeps the name its change says and a
 * canvas is "A canvas", neither with its picture. A photo not fetched yet is shown from its source, and
 * a new photo is never left out of a row: nobody approves one unseen.
 * Loaded where such a card is drawn.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');

/** Pictures a row shows on each side, a new photo beside them always. */
define('WS_ASSIST_PICTURE_SHOWN', 3);

/**
 * The pictures of a page's changes for one reader, by field: what the record
 * has (from) and what the change puts (to). One read of the files and one of
 * the jobs for all of them.
 *
 * @param array   $viewer
 * @param array[] $changes ws_ai_changes: id, assist_job_id, record_type, record_id, action, fields
 * @param bool    $files   a record's upload fields too when no picture of the job is in them
 * @return array change id => field => from, to (lists of ws_assist_picture_shown())
 */
function ws_assist_picture_sides($viewer, $changes, $files = false)
{
    // Waiting (an id) or put (put): any other change's names say enough.
    $changes = array_filter((array) $changes, function ($change) use ($files) {
        return ((int) ($change['assist_job_id'] ?? 0) > 0) && ($files || preg_match(WS_ASSIST_PICTURE_ID, (string) ($change['fields'] ?? '')));
    });

    if (!$changes) {
        return array();
    }

    $jobs = array();

    // A job is read only where a picture of its own is named.
    foreach ($changes as $change) {
        $job_id = (int) $change['assist_job_id'];

        if (!isset($jobs[$job_id]) && preg_match(WS_ASSIST_PICTURE_ID, (string) $change['fields'])) {
            $jobs[$job_id] = ws_assist_picture_list($job_id);
        }
    }

    $types = ws_change_types();
    $plan = array();

    foreach ($changes as $change) {
        foreach ((array) json_decode((string) $change['fields'], true) as $item) {
            $field = ws_change_field($types[(string) $change['record_type']] ?? array(), (string) ($item['name'] ?? ''));

            $shape = ws_assist_picture_shape($field);

            if (($shape !== '') && (($files && ($shape === 'files')) || !empty($item['put']) || ws_assist_picture_ids($item['to'] ?? null, $shape))) {
                $plan[(int) $change['id']][(string) $item['name']] = ws_assist_picture_plan($item, $jobs[(int) $change['assist_job_id']] ?? array(), $shape, (int) ($change['record_id'] ?? 0));
            }
        }
    }

    $plan = ws_assist_picture_canvases($plan);
    $ids = array();
    $names = array();
    array_walk_recursive($plan, function ($value, $key) use (&$ids, &$names) {
        if (($key === 'file_id') && ((int) $value > 0)) {
            $ids[(int) $value] = (int) $value;
        } elseif (($key === 'file') && ((string) $value !== '')) {
            $names[(string) $value] = "'" . e((string) $value) . "'";
        }
    });
    $where = array_filter(array($ids ? 'id IN (' . implode(',', $ids) . ')' : '', $names ? 'name IN (' . implode(',', $names) . ')' : ''), 'strlen');
    $files = array();

    foreach ($where ? (array) db_items("SELECT id, name, timestamp FROM files WHERE " . implode(' OR ', $where)) : array() as $file) {
        $files['#' . (int) $file['id']] = $file;
        $files[(string) $file['name']] = $file;
    }

    $asked = array_values(array_unique(array_map('intval', array_column($files, 'id'))));
    $refused = $asked ? (function_exists('pg_files_refusals') ? pg_files_refusals($asked, $viewer) : array_fill_keys($asked, 'unknown')) : array();

    foreach ($plan as $change_id => $fields) {
        foreach ($fields as $name => $sides) {
            foreach ($sides as $side => $list) {
                $plan[$change_id][$name][$side] = array_map(function ($one) use ($files, $refused) {
                    $file = $files[((int) $one['file_id'] > 0) ? '#' . (int) $one['file_id'] : (string) $one['file']] ?? null;

                    return ws_assist_picture_shown($one, $file, $file ? (string) ($refused[(int) $file['id']] ?? '') : 'missing');
                }, $list);
            }
        }
    }

    return $plan;
}

/**
 * The canvases of a plan with the file each one's picture is kept in: that
 * file's own rule says who sees it. One not drawn yet is a blank, which
 * would read as its picture, so it is marked.
 *
 * @param array $plan change id => field => from, to (ws_assist_picture_plan())
 * @return array the same, canvases with file_id and blank
 */
function ws_assist_picture_canvases($plan)
{
    $files = array();

    foreach ($plan as $fields) {
        foreach ($fields as $sides) {
            foreach ($sides['to'] as $one) {
                if (!empty($one['canvas'])) {
                    $files[$one['canvas']] = 0;
                }
            }
        }
    }

    if (!$files) {
        return $plan;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_cover.php');
    $messages = array();

    foreach (array_keys($files) as $canvas) {
        $files[$canvas] = ws_change_cover_file($canvas);

        if ($files[$canvas] === 0) {
            $messages[] = (int) $canvas;
        }
    }

    // Read in sets, however many proposals a page of cards has.
    foreach ($messages ? (array) db_items("SELECT id, file_id FROM ws_messages WHERE deleted_at = 0 AND id IN (" . implode(',', $messages) . ")") : array() as $message) {
        $files[(int) $message['id']] = (int) $message['file_id'];
    }

    $states = ws_canvas_message_states($files);

    foreach ($plan as $change_id => $fields) {
        foreach ($fields as $name => $sides) {
            foreach ($sides['to'] as $at => $one) {
                if (!empty($one['canvas'])) {
                    $file_id = $files[$one['canvas']];
                    $plan[$change_id][$name]['to'][$at] = array('file_id' => $file_id, 'blank' => !empty($states[$file_id]['pending'])) + $one;
                }
            }
        }
    }

    return $plan;
}

/**
 * The files a job's change gives a record's upload fields, or a new record,
 * for the drawer of the change: every kind of them, each with its field's
 * label and what is said of the texts drawn into it.
 *
 * @param array $viewer
 * @param array $data   ws_assist_diff_data(): change_id, hidden, status, pictures
 * @return array the data, its pictures with files
 */
function ws_assist_picture_record_files($viewer, $data)
{
    $change = empty($data['hidden']) ? db_item("SELECT id, assist_job_id, record_type, record_id, action, fields, snapshot FROM ws_ai_changes WHERE id = '" . (int) $data['change_id'] . "' LIMIT 1") : null;

    if (!is_array($change) || !in_array((string) $change['record_type'], array('form', 'record_new'), true) || !in_array((string) $change['action'], array('create', 'update'), true)) {
        return $data;
    }

    $sides = ws_assist_picture_sides($viewer, array($change), true)[(int) $change['id']]['files'] ?? null;

    if ($sides === null) {
        return $data;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_cover.php');

    $values = array_column((array) json_decode((string) $change['fields'], true), 'to', 'name');
    $asked = ws_change_form_known(ws_change_form_id_of($change, $values))['fields'];

    foreach ($sides as $side => $list) {
        foreach ($list as $at => $one) {
            $one['label'] = ws_change_answer_label($asked[$one['field']]['label'] ?? '', $one['field']);

            if ($side === 'to') {
                $words = ((string) $data['status'] === 'pending') ? ws_change_cover_words((array) ($values['files'][$one['field']] ?? array())) : 0;
                $one = array('new' => true, 'said' => ($words > 0) ? ws_change_cover_words_text($words) : '') + $one;
            }

            $sides[$side][$at] = $one;
        }
    }

    $data['pictures']['files'] = $sides;

    return $data;
}

/**
 * The two sides of one field before any file is read. Pure but for lang().
 *
 * @param array  $item      name, from, to, put
 * @param array  $list      ws_assist_picture_list() of its job
 * @param string $shape     ws_assist_picture_shape()
 * @param int    $record_id the file whose picture it is
 * @return array from, to (lists of id, file_id, file, alt, credit, thumb, title, new; of a
 *               record's files also field, named and for a canvas canvas)
 */
function ws_assist_picture_plan($item, $list, $shape = 'many', $record_id = 0)
{
    $none = array('id' => '', 'file_id' => 0, 'file' => '', 'alt' => '', 'credit' => '', 'thumb' => '', 'title' => '', 'new' => false);
    $sides = array('from' => array(), 'to' => array());
    $put = array_column((array) ($item['put'] ?? array()), null, 'name');

    $to = (array) ($item['to'] ?? array());

    if ($shape === 'many') {
        $from = (array) ($item['from'] ?? array());
    } elseif ($shape === 'files') {
        return ws_assist_picture_plan_files($item, $list, $put, $none);
    } else {
        // Once applied, the file holds the new picture: the old one is a version.
        $from = (($shape === 'one') && !$put) ? array($record_id) : (($shape === 'page') ? array_map('ws_cp_address_file_name', (array) ($item['from']['tags'] ?? array())) : array());
        $to = $put ? array_keys($put) : ws_assist_picture_ids($item['to'] ?? null, $shape);
    }

    foreach (array_unique(array_filter($from)) as $name) {
        $sides['from'][] = (is_int($name) ? array('file_id' => $name) : array('file' => (string) $name)) + $none;
    }

    foreach (array_filter($to) as $value) {
        if (!ws_assist_picture_is($value)) {
            $had = $put[(string) $value] ?? array();
            $sides['to'][] = (($shape === 'one') ? array('file_id' => $record_id) : array('file' => (string) $value)) + array('new' => (bool) $had) + array_intersect_key($had, array('id' => 0, 'alt' => 0, 'credit' => 0)) + $none;
            continue;
        }

        $sides['to'][] = ws_assist_picture_plan_own((string) $value, $list, $none);
    }

    return $sides;
}

/**
 * One picture of the job in a plan. Pure but for lang().
 *
 * @param string $id   m1, p1
 * @param array  $list ws_assist_picture_list()
 * @param array  $none an empty entry
 * @return array
 */
function ws_assist_picture_plan_own($id, $list, $none)
{
    $one = $list[$id] ?? array();

    return array('id' => $id, 'file_id' => (int) ($one['file_id'] ?? 0), 'alt' => (string) ($one['alt'] ?? ''), 'credit' => ws_assist_picture_credit($one),
        'thumb' => (string) ($one['thumb'] ?? ''), 'title' => (($id[0] === 'p') && $one) ? ws_assist_picture_photo_title($one) : '', 'new' => true)
        + (empty($one['words_in']) ? array() : array('languages' => ws_assist_picture_languages_line($one['words_in']))) + $none;
}

/**
 * A picture's words in the other languages as one line of its card. Pure.
 *
 * @param array $words the made thing's words_in
 * @return string '' for none
 */
function ws_assist_picture_languages_line($words)
{
    $out = array();

    foreach ((array) $words as $code => $texts) {
        $out[] = strtoupper((string) $code) . ': ' . implode(' / ', array_map('strval', (array) $texts));
    }

    return implode(' · ', $out);
}

/**
 * The two sides of a record's upload fields, each entry with its field. A
 * file is read by its id, as its name may be another file's by now. Pure but
 * for lang().
 *
 * @param array $item name, from, to: upload field => id, name, canvas
 * @param array $list ws_assist_picture_list()
 * @param array $put  the pictures put as it was applied, by file name
 * @param array $none an empty entry
 * @return array from, to
 */
function ws_assist_picture_plan_files($item, $list, $put, $none)
{
    $sides = array('from' => array(), 'to' => array());

    foreach (array_keys($sides) as $side) {
        foreach ((array) ($item[$side] ?? array()) as $field => $file) {
            $id = $file['id'] ?? null;
            $name = (string) ($file['name'] ?? '');

            if (!empty($file['canvas'])) {
                // It has no file of its own until the change is applied.
                $one = array('title' => lang('A canvas'), 'new' => true, 'canvas' => ws_cp_canvas($file)) + $none;
            } elseif (ws_assist_picture_is($id)) {
                $one = ws_assist_picture_plan_own($id, $list, $none);
            } elseif (((int) $id > 0) || ($name !== '')) {
                $had = ($side === 'to') ? ($put[$name] ?? array()) : array();
                $one = array('file_id' => (int) $id, 'file' => $name, 'named' => $name, 'new' => (bool) $had) + array_intersect_key($had, array('id' => 0, 'alt' => 0, 'credit' => 0)) + $none;
            } else {
                continue;
            }

            $sides[$side][] = $one + array('field' => (string) $field);
        }
    }

    return $sides;
}

/**
 * One picture as its reader sees it. Pure but for lang() and PATH.
 *
 * @param array      $one    ws_assist_picture_plan()'s
 * @param array|null $file   id, name, timestamp
 * @param string     $reason pg_files_refusals()'s, '' for a file they may open
 * @return array id, title, alt, credit, thumb, note, new; a record's file also field
 */
function ws_assist_picture_shown($one, $file, $reason)
{
    $out = array('id' => (string) $one['id'], 'title' => lang('A picture'), 'alt' => '', 'credit' => (string) $one['credit'], 'thumb' => '', 'note' => '', 'new' => !empty($one['new'])) + array_intersect_key($one, array('field' => 0));
    $canvas = !empty($one['canvas']);

    // A photo not fetched yet: its source's small copy.
    if (((string) $one['title'] !== '') && !$canvas) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/photo_route.php');

        return array('title' => (string) $one['title'], 'alt' => (string) $one['alt'], 'thumb' => pg_photo_route_host_allowed((string) $one['thumb']) ? (string) $one['thumb'] : '') + $out;
    }

    if (($reason !== '') || !is_array($file)) {
        // A picture shown from another site has no file here.
        if (!is_array($file) && preg_match('~^https?://~i', (string) $one['file'])) {
            return array('title' => (string) $one['file']) + $out;
        }

        // Named as its change names it, a canvas by its kind alone.
        $title = $canvas ? (string) $one['title'] : (string) ($one['named'] ?? '');

        return (($title !== '') ? array('title' => $title) : array()) + array('note' => in_array($reason, array('missing', 'bin'), true) ? lang('Its file was deleted.') : lang('You may not open its folder.')) + $out;
    }

    $name = (string) $file['name'];

    return array(
        'title' => function_exists('pg_row_own_name') ? pg_row_own_name($name, (int) $file['id']) : $name,
        'alt'   => (string) $one['alt'],
        'languages' => (string) ($one['languages'] ?? ''),
        // Stamped: another picture may stand under the same address.
        'thumb' => (empty($one['blank']) && preg_match('/\.(jpe?g|jpe|png|gif|webp|avif|svg)$/i', $name)) ? ws_file_thumb_url(PATH . encode_url_path($name) . '?v=' . (int) $file['timestamp']) : '',
    ) + $out;
}

/**
 * One picture, or a tile where there is none to show. Pure.
 *
 * @param array $one ws_assist_picture_shown()
 * @return string
 */
function ws_assist_picture_img($one)
{
    return ($one['thumb'] !== '')
        ? '<img class="ws-assist-pic" src="' . h($one['thumb']) . '" alt="' . h(($one['alt'] !== '') ? $one['alt'] : $one['title']) . '" title="' . h($one['title']) . '" width="56" height="40" loading="lazy" referrerpolicy="no-referrer">'
        : '<span class="ws-assist-pic" role="img" aria-label="' . h($one['title']) . '" title="' . h($one['title']) . '"><i class="bi ' . (preg_match('/\.(?!(?:jpe?g|jpe|png|gif|webp|avif|svg)$)[a-z0-9]{1,8}$/i', $one['title']) ? 'bi-file-earmark' : 'bi-image') . '" aria-hidden="true"></i></span>';
}

/**
 * The pictures of a proposal's row on the work card: those that go, an
 * arrow, those that come, and a line for each that comes. Of a long list the
 * first are shown and the rest counted, but a photo is always shown. Pure
 * but for lang().
 *
 * @param array $fields field => from, to
 * @return string '' for none
 */
function ws_assist_picture_row_html($fields)
{
    $html = '';

    foreach ((array) $fields as $sides) {
        $stay = array_column($sides['to'], 'title');
        $go = array_values(array_filter($sides['from'], function ($one) use ($stay) {
            return !in_array($one['title'], $stay, true) || ($one['title'] === lang('A picture'));
        }));
        $come = array_values(array_filter($sides['to'], function ($one) {
            return $one['new'];
        }));
        $first = function ($list) {
            return array_filter($list, function ($one, $at) {
                return ($at < WS_ASSIST_PICTURE_SHOWN) || (strncmp((string) $one['id'], 'p', 1) === 0);
            }, ARRAY_FILTER_USE_BOTH);
        };
        $side = function ($list, $label) use ($first) {
            $shown = $first($list);
            $more = count($list) - count($shown);

            return '<span class="ws-assist-pics-side" role="group" aria-label="' . h($label) . '">' . implode('', array_map('ws_assist_picture_img', $shown))
                . (($more > 0) ? '<span class="pg-text-meta">+' . $more . '</span>' : '') . '</span>';
        };

        if (!$come) {
            continue;
        }

        $html .= '<span class="ws-assist-pics">' . ($go ? $side($go, lang('On the site now')) . '<i class="bi bi-arrow-right" aria-hidden="true"></i>' : '')
            . $side($come, lang('The assistant\'s proposal')) . '</span>';

        foreach ($first($come) as $one) {
            $name = (($one['note'] === '') && ($one['alt'] !== '')) ? $one['alt'] : $one['title'];
            $html .= '<span class="pg-text-meta ws-assist-row-line">' . h(implode(' · ', array_filter(array(mb_strimwidth($name, 0, 80, '…', 'UTF-8'), $one['note'], $one['credit'], mb_strimwidth((string) ($one['languages'] ?? ''), 0, 160, '…', 'UTF-8')), 'strlen'))) . '</span>';
        }
    }

    return $html;
}

/**
 * One side of a field's pictures in the drawer: each with its name and its
 * line, a record's file with its field first (label). Pure but for lang().
 *
 * @param array[] $list
 * @return string
 */
function ws_assist_picture_list_html($list)
{
    $html = '';

    foreach ((array) $list as $one) {
        $line = implode(' · ', array_filter(array((string) ($one['label'] ?? ''), (($one['alt'] !== '') && (strpos($one['title'], $one['alt']) === false)) ? $one['alt'] : '', $one['note'], $one['credit'], (string) ($one['said'] ?? ''), (string) ($one['languages'] ?? '')), 'strlen'));
        $html .= '<li class="ws-diff-pic">' . ws_assist_picture_img($one) . '<span class="ws-diff-pic-text"><span>' . h($one['title']) . '</span>'
            . (($line !== '') ? '<span class="pg-text-meta">' . h($line) . '</span>' : '') . '</span></li>';
    }

    return ($html !== '') ? '<ul class="ws-diff-pics">' . $html . '</ul>' : '<span class="pg-text-meta">' . h(lang('(empty)')) . '</span>';
}
