<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - how a card shows the pictures a flow's assistant puts on a
 * record (assist_picture.php): small, with their alternative text and a
 * photo's credit, the old ones beside the new, on the proposal's row of the
 * work card and in "See the difference". Each reader sees a file by their
 * own right on it: one they may not open is "A picture", with no name and no
 * address. A chosen photo is shown by its source's own small copy, as the
 * Photos panel shows it, until the change is applied. Loaded where a card or
 * a drawer with such a proposal is drawn.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');

/** Pictures a row of the work card shows on each side; the rest are counted. */
define('WS_ASSIST_PICTURE_SHOWN', 3);

/**
 * Whether the fields of a stored change name a picture of a job, waiting
 * (an id) or put (put). Pure.
 *
 * @param string $fields ws_ai_changes.fields
 * @return bool
 */
function ws_assist_picture_in($fields)
{
    return preg_match('/"[mp][1-9][0-9]{0,3}"/', (string) $fields) === 1;
}

/**
 * The pictures of the changes on a page for one reader, by field: what the
 * record has (from) and what the change puts (to). One read of the files and
 * one of the jobs for all of them.
 *
 * @param array   $viewer
 * @param array[] $changes ws_ai_changes: id, assist_job_id, record_type, record_id, action, status, fields
 * @return array change id => field => from, to (lists of id, title, alt, credit, thumb, new)
 */
function ws_assist_picture_sides($viewer, $changes)
{
    $changes = array_filter((array) $changes, function ($change) {
        return ((int) ($change['assist_job_id'] ?? 0) > 0) && ws_assist_picture_in($change['fields'] ?? '');
    });

    if (!$changes) {
        return array();
    }

    $jobs = array();

    foreach ((array) db_items("SELECT id, config FROM ws_assist_jobs WHERE id IN (" . implode(',', array_unique(array_map('intval', array_column($changes, 'assist_job_id')))) . ")") as $job) {
        $jobs[(int) $job['id']] = ws_assist_picture_list(json_decode((string) $job['config'], true));
    }

    $types = ws_change_types();
    $plan = array();

    foreach ($changes as $change) {
        $kind = $types[(string) $change['record_type']] ?? array();

        foreach ((array) json_decode((string) $change['fields'], true) as $item) {
            $shape = ws_assist_picture_shape(ws_change_field($kind, (string) ($item['name'] ?? '')));

            if (($shape !== '') && (ws_assist_picture_ids($item['to'] ?? null) || !empty($item['put']))) {
                $plan[(int) $change['id']][(string) $item['name']] = ws_assist_picture_plan($change, $item, $shape, $jobs[(int) $change['assist_job_id']] ?? array());
            }
        }
    }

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
 * The two sides of one field before any file is read. Pure.
 *
 * @param array  $change record_id, action, status
 * @param array  $item   name, from, to, put
 * @param string $shape
 * @param array  $list   ws_assist_picture_list() of its job
 * @return array from, to (lists of id, file_id, file, alt, credit, thumb, title, new)
 */
function ws_assist_picture_plan($change, $item, $shape, $list)
{
    $none = array('id' => '', 'file_id' => 0, 'file' => '', 'alt' => '', 'credit' => '', 'thumb' => '', 'title' => '', 'new' => false);
    $sides = array('from' => array(), 'to' => array());
    $put = array_column((array) ($item['put'] ?? array()), null, 'name');
    $waits = !$put;

    if (($shape === 'many') && ((string) $change['action'] === 'update')) {
        foreach ((array) ($item['from'] ?? array()) as $name) {
            $sides['from'][] = array('file' => (string) $name, 'title' => (string) $name) + $none;
        }
    }

    // Once applied, the file holds the new picture: the old one is a version.
    if (($shape === 'one') && $waits) {
        $sides['from'][] = array('file_id' => (int) $change['record_id']) + $none;
    }

    if (($shape !== 'many') && !$waits) {
        foreach ($put as $one) {
            $sides['to'][] = array('id' => (string) $one['id'], 'file_id' => ($shape === 'one') ? (int) $change['record_id'] : 0, 'file' => ($shape === 'one') ? '' : (string) $one['name'],
                'alt' => (string) $one['alt'], 'credit' => (string) $one['credit'], 'title' => (string) $one['name'], 'new' => true) + $none;
        }

        return $sides;
    }

    foreach (is_array($item['to'] ?? null) ? $item['to'] : array($item['to'] ?? '') as $value) {
        $one = ws_assist_picture_is($value) ? ($list[$value] ?? null) : null;

        if (ws_assist_picture_is($value)) {
            $sides['to'][] = array('id' => (string) $value, 'file_id' => (int) ($one['file_id'] ?? 0), 'alt' => (string) ($one['alt'] ?? ''), 'credit' => $one ? ws_assist_picture_credit($one) : '',
                'thumb' => (string) ($one['thumb'] ?? ''), 'title' => (string) ($one['title'] ?? ''), 'new' => true) + $none;
        } else {
            $had = $put[(string) $value] ?? array();
            $sides['to'][] = array('id' => (string) ($had['id'] ?? ''), 'file' => (string) $value, 'title' => (string) $value, 'alt' => (string) ($had['alt'] ?? ''),
                'credit' => (string) ($had['credit'] ?? ''), 'new' => (bool) $had) + $none;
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
 * @return array id, title, alt, credit, thumb, note, new
 */
function ws_assist_picture_shown($one, $file, $reason)
{
    $out = array('id' => (string) $one['id'], 'title' => lang('A picture'), 'alt' => '', 'credit' => (string) $one['credit'], 'thumb' => '', 'note' => '', 'new' => !empty($one['new']));

    // A photo not fetched yet: its source's small copy.
    if (($one['id'] !== '') && ($one['id'][0] === 'p') && ((int) $one['file_id'] <= 0) && ((string) $one['file'] === '')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/photo_route.php');
        $title = ((string) $one['title'] !== '') ? (string) $one['title'] : (string) $one['alt'];

        return array('title' => ($title !== '') ? lang(array('string' => 'Photo “{var:1}”', 'vars' => $title)) : lang('Photo'), 'alt' => (string) $one['alt'],
            'thumb' => pg_photo_route_host_allowed((string) $one['thumb']) ? (string) $one['thumb'] : '') + $out;
    }

    if (($reason !== '') || !is_array($file)) {
        // A picture shown from another site has no file here.
        if (!is_array($file) && preg_match('~^https?://~i', (string) $one['file'])) {
            return array('title' => (string) $one['file']) + $out;
        }

        return array('note' => in_array($reason, array('missing', 'bin'), true) ? lang('Its file was deleted.') : lang('You may not open its folder.')) + $out;
    }

    $name = (string) $file['name'];

    return array(
        'title' => function_exists('pg_row_own_name') ? pg_row_own_name($name, (int) $file['id']) : $name,
        'alt'   => (string) $one['alt'],
        // Stamped: another picture may stand under the same address.
        'thumb' => preg_match('/\.(jpe?g|jpe|png|gif|webp|avif|svg)$/i', $name) ? ws_file_thumb_url(PATH . encode_url_path($name) . '?v=' . (int) $file['timestamp']) : '',
    ) + $out;
}

/**
 * The changes of a page with the ids of their waiting pictures as words the
 * reader understands, for what lists a change's values as text.
 *
 * @param array   $viewer
 * @param array[] $rows ws_ai_changes
 * @return array[]
 */
function ws_assist_picture_worded($viewer, $rows)
{
    $sides = ws_assist_picture_sides($viewer, $rows);

    foreach ($sides ? $rows : array() as $at => $row) {
        if (!isset($sides[(int) $row['id']])) {
            continue;
        }

        $fields = (array) json_decode((string) $row['fields'], true);

        foreach ($fields as $n => $item) {
            $titles = array_column($sides[(int) $row['id']][(string) ($item['name'] ?? '')]['to'] ?? array(), 'title', 'id');

            if ($titles && is_array($item['to'] ?? null)) {
                $fields[$n]['to'] = array_map(function ($value) use ($titles) {
                    return ws_assist_picture_is($value) ? ($titles[$value] ?? lang('A picture')) : $value;
                }, $item['to']);
            }
        }

        $rows[$at]['fields'] = (string) json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    return $rows;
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
        : '<span class="ws-assist-pic" role="img" aria-label="' . h($one['title']) . '" title="' . h($one['title']) . '"><i class="bi bi-image" aria-hidden="true"></i></span>';
}

/**
 * What stands beside a picture: its alternative text and its credit, or why
 * it is not shown. Pure.
 *
 * @param array $one
 * @return string
 */
function ws_assist_picture_line($one)
{
    return implode(' · ', array_filter(array(mb_strimwidth(($one['note'] !== '') ? $one['title'] : (($one['alt'] !== '') ? $one['alt'] : $one['title']), 0, 80, '…', 'UTF-8'), $one['note'], $one['credit']), 'strlen'));
}

/**
 * The pictures of a proposal's row on the work card: those that go, an
 * arrow, those that come, and a line for each that comes. Pure but for
 * lang().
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
        $side = function ($list, $label) {
            $more = count($list) - WS_ASSIST_PICTURE_SHOWN;

            return '<span class="ws-assist-pics-side" role="group" aria-label="' . h($label) . '">' . implode('', array_map('ws_assist_picture_img', array_slice($list, 0, WS_ASSIST_PICTURE_SHOWN)))
                . (($more > 0) ? '<span class="pg-text-meta">+' . $more . '</span>' : '') . '</span>';
        };

        if (!$come) {
            continue;
        }

        $html .= '<span class="ws-assist-pics">' . ($go ? $side($go, lang('On the site now')) . '<i class="bi bi-arrow-right" aria-hidden="true"></i>' : '')
            . $side($come, lang('The assistant\'s proposal')) . '</span>';

        foreach (array_slice($come, 0, WS_ASSIST_PICTURE_SHOWN) as $one) {
            $html .= '<span class="pg-text-meta ws-assist-row-line">' . h(ws_assist_picture_line($one)) . '</span>';
        }
    }

    return $html;
}

/**
 * One side of a field's pictures in the drawer: each with its name and its
 * line. Pure but for lang().
 *
 * @param array[] $list
 * @return string
 */
function ws_assist_picture_list_html($list)
{
    $html = '';

    foreach ((array) $list as $one) {
        $line = implode(' · ', array_filter(array((($one['alt'] !== '') && (strpos($one['title'], $one['alt']) === false)) ? $one['alt'] : '', $one['note'], $one['credit']), 'strlen'));
        $html .= '<li class="ws-diff-pic">' . ws_assist_picture_img($one) . '<span class="ws-diff-pic-text"><span>' . h($one['title']) . '</span>'
            . (($line !== '') ? '<span class="pg-text-meta">' . h($line) . '</span>' : '') . '</span></li>';
    }

    return ($html !== '') ? '<ul class="ws-diff-pics">' . $html . '</ul>' : '<span class="pg-text-meta">' . h(lang('(empty)')) . '</span>';
}
