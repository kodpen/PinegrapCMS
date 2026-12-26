<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The File management card: the room the files take as a ring (images,
 * documents, other, and the disk's free space where the host tells it) and
 * the last uploads, and the Needs optimizing part (widget 18's list, off at
 * first). Scoped by widget 18's condition
 * (pg_dashboard_files_where()), so a person never sees a file they could
 * not open from the files screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

/**
 * The group a file type counts under in the ring.
 *
 * @param string $type the stored extension
 * @return string image, document or other
 */
function pg_dashboard_v2_file_group($type)
{
    $type = strtolower((string) $type);

    if (in_array($type, array('jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'tif', 'webp', 'svg', 'avif', 'ico'), true)) {
        return 'image';
    }

    if (in_array($type, array('pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'txt', 'csv'), true)) {
        return 'document';
    }

    return 'other';
}

/**
 * The ring's parts from bytes per stored type and the free space.
 *
 * @param array      $sizes rows of type and bytes
 * @param float|null $free  free bytes, null when unknown
 * @return array used (bytes), parts: key => bytes (image, document, other,
 *               and free when known)
 */
function pg_dashboard_v2_file_parts($sizes, $free)
{
    $parts = array('image' => 0, 'document' => 0, 'other' => 0);

    foreach ((array) $sizes as $row) {
        $parts[pg_dashboard_v2_file_group($row['type'] ?? '')] += max(0, (float) ($row['bytes'] ?? 0));
    }

    $used = array_sum($parts);

    if (($free !== null) && ($free >= 0)) {
        $parts['free'] = (float) $free;
    }

    return array('used' => $used, 'parts' => $parts);
}

/**
 * The Needs optimizing part: at most five images, largest first, each with
 * its size (in the warning tone above the size ceiling) and the one-click
 * "Optimize this image" link where widget 18 draws it, then "N more" to the
 * images list while more are waiting. With none, one line in the good tone.
 * Pure.
 *
 * @param array  $items     rows of pg_dashboard_files_needs_optimizing()
 * @param int    $total     every image that needs optimizing
 * @param bool   $available an image optimizer runs on the server
 * @param string $token     the CSRF token for optimize.php
 * @return array title, rows (type, text, note, tone, url, optimize), more,
 *               more_url, none, optimize_label
 */
function pg_dashboard_v2_files_optimize($items, $total, $available, $token)
{
    $large = pg_dashboard_files_large_image_bytes();
    $items = array_slice(array_values((array) $items), 0, 5);
    $rows = array();

    foreach ($items as $file) {
        $size = (int) ($file['size'] ?? 0);
        $id = (int) ($file['id'] ?? 0);

        // send_to is a fixed keyword optimize.php turns into the dashboard's
        // address, never a URL taken from the query string.
        $rows[] = array(
            'type'     => strtoupper(mb_substr((string) ($file['type'] ?? ''), 0, 4)),
            'text'     => (string) ($file['name'] ?? ''),
            'note'     => convert_bytes_to_string($size, 'auto'),
            'tone'     => ($size > $large) ? 'warn' : '',
            'url'      => 'view_folders.php?file=' . $id . '&window=1',
            'optimize' => pg_dashboard_files_can_optimize($file, $available)
                ? 'optimize.php?id=' . $id . '&token=' . rawurlencode((string) $token) . '&send_to=welcome'
                : '',
        );
    }

    $more = max(0, (int) $total - count($rows));

    return array(
        'title'          => lang('Needs optimizing'),
        'rows'           => $rows,
        'more'           => ($more > 0) ? lang(array('string' => '{var:1} more', 'vars' => pg_format_number($more, 0))) : '',
        'more_url'       => ($more > 0) ? 'view_folders.php?view=images' : '',
        'none'           => $rows ? '' : lang('Every image is optimized.'),
        'optimize_label' => lang('Optimize this image'),
    );
}

function pg_dashboard_v2_card_files($user, $period, $compare, $parts = array())
{
    if (((int) $user['role'] >= 3) && !no_acl_check($user['id'])) {
        return array('status' => 'denied');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_18.php');

    $where = pg_dashboard_files_where($user);

    if ($where === null) {
        return array('status' => 'success', 'data' => array('empty' => lang('No files yet.')));
    }

    $sizes = db_items(
        "SELECT LOWER(files.type) AS type, SUM(files.size) AS bytes
         FROM files
         LEFT JOIN folder ON files.folder = folder.folder_id
         WHERE " . $where . "
         GROUP BY LOWER(files.type)");

    // Many hosts switch disk_free_space() off; the ring then shows the
    // files alone.
    $free = function_exists('disk_free_space') ? @disk_free_space(FILE_DIRECTORY_PATH) : false;
    $ring = pg_dashboard_v2_file_parts($sizes, ($free === false) ? null : (float) $free);

    $names = array(
        'image'    => lang('Images'),
        'document' => lang('Documents'),
        'other'    => lang('Other'),
        'free'     => lang('Free space'),
    );

    $ring_parts = array();

    foreach ($ring['parts'] as $key => $bytes) {
        $ring_parts[] = array(
            'key'   => $key,
            'label' => $names[$key],
            'value' => $bytes,
            'note'  => convert_bytes_to_string($bytes, 'auto'),
        );
    }

    $rows = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    foreach (db_items(
        "SELECT files.id, files.name, files.type, files.size, files.timestamp
         FROM files
         LEFT JOIN folder ON files.folder = folder.folder_id
         WHERE " . $where . pg_picture_tr_hidden_sql('files.id') . "
         ORDER BY files.id DESC
         LIMIT 3") as $file) {
        $rows[] = array(
            'type' => strtoupper(mb_substr((string) $file['type'], 0, 4)),
            'text' => (string) $file['name'],
            'note' => convert_bytes_to_string($file['size'], 'auto') . ' · ' . get_relative_time(array('timestamp' => (int) $file['timestamp'], 'format' => 'plain_text')),
            'url'  => 'view_folders.php?file=' . (int) $file['id'] . '&window=1',
        );
    }

    $total = $ring['used'] + ($ring['parts']['free'] ?? 0);

    $data = array(
        'used'       => convert_bytes_to_string($ring['used'], 'auto'),
        'used_note'  => isset($ring['parts']['free']) && ($total > 0)
            ? lang(array('string' => '{var:1}% full', 'vars' => pg_format_number(($ring['used'] / $total) * 100, 0)))
            : lang('in files'),
        'ring_label' => lang('Storage used by files'),
        'parts'      => $ring_parts,
        'rows_title' => lang('Last uploads'),
        'rows'       => $rows,
        'empty'      => (empty($rows) && ($ring['used'] <= 0)) ? lang('No files yet.') : '',
        'url'        => 'view_folders.php?view=files',
        'link'       => lang('Go to files'),
    );

    // The Needs optimizing part, only on a card that holds files.
    if (!empty($parts['optimize']) && ($data['empty'] === '')) {
        $needs = pg_dashboard_files_needs_optimizing($user, 5);
        $data['optimize'] = pg_dashboard_v2_files_optimize($needs['items'], $needs['total'], extension_loaded('imagick') || extension_loaded('gd'), $_SESSION['software']['token'] ?? '');
    }

    return array('status' => 'success', 'data' => $data);
}
