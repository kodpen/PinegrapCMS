<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - how a card shows the pictures a flow's assistant puts on a
 * record (assist_picture.php): small, with their alternative text and a
 * photo's credit, the old ones beside the new, on the proposal's row of the
 * work card and in "See the difference". Each reader sees a file by their
 * own right on it: one they may not open is "A picture", with no name and no
 * address in the page. A photo not fetched yet is shown from its source, and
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
 * @return array change id => field => from, to (lists of ws_assist_picture_shown())
 */
function ws_assist_picture_sides($viewer, $changes)
{
    // Waiting (an id) or put (put): any other change's names say enough.
    $changes = array_filter((array) $changes, function ($change) {
        return ((int) ($change['assist_job_id'] ?? 0) > 0) && preg_match(WS_ASSIST_PICTURE_ID, (string) ($change['fields'] ?? ''));
    });

    if (!$changes) {
        return array();
    }

    $jobs = array();

    foreach (array_unique(array_map('intval', array_column($changes, 'assist_job_id'))) as $job_id) {
        $jobs[$job_id] = ws_assist_picture_list($job_id);
    }

    $types = ws_change_types();
    $plan = array();

    foreach ($changes as $change) {
        foreach ((array) json_decode((string) $change['fields'], true) as $item) {
            $field = ws_change_field($types[(string) $change['record_type']] ?? array(), (string) ($item['name'] ?? ''));

            $shape = ws_assist_picture_shape($field);

            if (($shape !== '') && (!empty($item['put']) || ws_assist_picture_ids($item['to'] ?? null, $shape))) {
                $plan[(int) $change['id']][(string) $item['name']] = ws_assist_picture_plan($item, $jobs[(int) $change['assist_job_id']], $shape, (int) ($change['record_id'] ?? 0));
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
 * The two sides of one field before any file is read. Pure but for lang().
 *
 * @param array  $item      name, from, to, put
 * @param array  $list      ws_assist_picture_list() of its job
 * @param string $shape     ws_assist_picture_shape()
 * @param int    $record_id the file whose picture it is
 * @return array from, to (lists of id, file_id, file, alt, credit, thumb, title, new)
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
        $to = array_map(function ($file) use ($none) {
            // A canvas has no file until the change is applied.
            if (!empty($file['canvas'])) {
                return array('title' => lang('A canvas'), 'new' => true) + $none;
            }

            return ws_assist_picture_is($file['id'] ?? null) ? $file['id'] : (string) ($file['name'] ?? '');
        }, $to);
        $from = array_column((array) ($item['from'] ?? array()), 'name');
    } else {
        // Once applied, the file holds the new picture: the old one is a version.
        $from = (($shape === 'one') && !$put) ? array($record_id) : (($shape === 'page') ? array_map('ws_cp_address_file_name', (array) ($item['from']['tags'] ?? array())) : array());
        $to = $put ? array_keys($put) : ws_assist_picture_ids($item['to'] ?? null, $shape);
    }

    foreach (array_unique(array_filter($from)) as $name) {
        $sides['from'][] = (is_int($name) ? array('file_id' => $name) : array('file' => (string) $name)) + $none;
    }

    foreach (array_filter($to) as $value) {
        if (is_array($value)) {
            $sides['to'][] = $value;
            continue;
        }

        if (!ws_assist_picture_is($value)) {
            $had = $put[(string) $value] ?? array();
            $sides['to'][] = (($shape === 'one') ? array('file_id' => $record_id) : array('file' => (string) $value)) + array('new' => (bool) $had) + array_intersect_key($had, array('id' => 0, 'alt' => 0, 'credit' => 0)) + $none;
            continue;
        }

        $one = $list[$value] ?? array();
        $sides['to'][] = array('id' => $value, 'file_id' => (int) ($one['file_id'] ?? 0), 'alt' => (string) ($one['alt'] ?? ''), 'credit' => ws_assist_picture_credit($one),
            'thumb' => (string) ($one['thumb'] ?? ''), 'title' => (($value[0] === 'p') && $one) ? ws_assist_picture_photo_title($one) : '', 'new' => true) + $none;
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
    if ((string) $one['title'] !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/photo_route.php');

        return array('title' => (string) $one['title'], 'alt' => (string) $one['alt'], 'thumb' => pg_photo_route_host_allowed((string) $one['thumb']) ? (string) $one['thumb'] : '') + $out;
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
            $html .= '<span class="pg-text-meta ws-assist-row-line">' . h(implode(' · ', array_filter(array(mb_strimwidth($name, 0, 80, '…', 'UTF-8'), $one['note'], $one['credit']), 'strlen'))) . '</span>';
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
