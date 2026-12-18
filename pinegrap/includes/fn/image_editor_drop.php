<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Artifact Canvas's site item taken by its address: a picture, an SVG,
 * a video or a sound of this site dragged in from another tab or pasted as
 * an address. The editor reaches it as the action site_file
 * (pg_image_editor_api()); the file is read through the gates of Import's
 * own lists, and an address of another site is never fetched.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The name of the Files item an address's path names on this site: the one
 * segment after the site's base path, decoded, its query and fragment left
 * out; '' when the path names none (another site's address, a folder, a
 * name with a slash, a dot name or a control character). Pure.
 *
 * @param string $path the address's path, as the browser sends it
 * @param string $base the site's base path (PATH), ending with a slash
 * @return string
 */
function pg_image_editor_site_file_name($path, $base)
{
    $path = is_string($path) ? $path : '';
    $base = (string) $base;
    $base = ($base === '') ? '/' : $base;
    $cut = strcspn($path, '?#');
    $path = substr($path, 0, $cut);

    // Only a path of this site: never a scheme, a host or a protocol-relative
    // address, which the server would otherwise be asked to reach.
    if (($path === '') || ($path[0] !== '/') || (substr($path, 0, 2) === '//') || (strpos($path, '\\') !== false)) {
        return '';
    }

    if (strncmp($path, $base, strlen($base)) !== 0) {
        return '';
    }

    $rest = substr($path, strlen($base));

    if (($rest === '') || (strpos($rest, '/') !== false)) {
        return '';
    }

    $name = rawurldecode($rest);

    if (($name === '') || ($name[0] === '.') || (strpos($name, '/') !== false) || (strpos($name, '\\') !== false)
        || preg_match('/[\x00-\x1f\x7f]/', $name) || (strlen($name) > 255)) {
        return '';
    }

    return $name;
}

/**
 * The kind of layer a Files item makes by its name's extension: 'picture',
 * 'svg', 'video' (pg_image_editor_clip_types()), 'sound'
 * (pg_image_editor_sound_types()), '' for any other. Pure.
 *
 * @param string $name
 * @return string
 */
function pg_image_editor_site_file_kind($name)
{
    $type = strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION));

    if (in_array($type, array('jpg', 'jpeg', 'png', 'gif', 'webp'), true)) {
        return 'picture';
    }

    if ($type === 'svg') {
        return 'svg';
    }

    if (in_array($type, pg_image_editor_clip_types(), true)) {
        return 'video';
    }

    if (in_array($type, pg_image_editor_sound_types(), true)) {
        return 'sound';
    }

    return '';
}

/**
 * Action site_file: the Files item a same-site address names, read through
 * the gates of From the site (pictures and SVG), Video from the site and the
 * sound list: the Recycle Bin, the Workspace's folders, ERP and volunteer
 * documents, a role-3 user's folders, a conversation's files. A missing
 * file and one the person may not read are refused in the same words, so an
 * address tells nothing about a closed file. Writes nothing.
 *
 *   { path: string } -> { status, file: { id, name, url, kind, size,
 *       width, height, svg } }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_site_file($request, $user)
{
    $missing = pg_image_editor_refusal(lang('Sorry, we could not find the file.'));
    $name = pg_image_editor_site_file_name(isset($request['path']) ? $request['path'] : '', defined('PATH') ? PATH : '/');
    $kind = ($name === '') ? '' : pg_image_editor_site_file_kind($name);

    if ($kind === '') {
        return $missing;
    }

    $folders = ((int) $user['role'] === 3) ? get_folders_that_user_has_access_to($user['id']) : null;
    $closed = pg_image_editor_closed_folder_ids();
    $picture = ($kind === 'picture') || ($kind === 'svg');

    if ($picture) {
        $where = pg_image_editor_sticker_where('', $folders, $closed, null, true);
    } else {
        $where = pg_image_editor_sound_where('', $folders, $closed, null, ($kind === 'video') ? pg_image_editor_clip_types() : null);
    }

    $row = ($where === null) ? null : db_item(
        "SELECT id, name, type, folder, size, image_width, image_height
        FROM files
        WHERE $where AND (name = '" . e($name) . "')" . ($picture ? pg_picture_tr_hidden_sql('id') : '') . "
        LIMIT 1");

    if (!$row) {
        return $missing;
    }

    $rows = $picture
        ? pg_image_editor_sticker_rows(array($row), $folders, true)
        : pg_image_editor_sound_rows(array($row), $folders, ($kind === 'video') ? pg_image_editor_clip_types() : null);

    // A conversation's file opens only for its readers, as by its address.
    if (!$rows || pg_image_editor_workspace_closed($row, $user)
        || pg_chat_attachment_files_refused(pg_chat_attachment_conversations_by_file(array((int) $row['id']), array()), (int) $user['id'], (int) $user['role'])) {
        return $missing;
    }

    return array(array('status' => 'success', 'file' => array(
        'id'     => (int) $row['id'],
        'name'   => (string) $row['name'],
        'url'    => PATH . encode_url_path((string) $row['name']),
        'kind'   => $kind,
        'size'   => convert_bytes_to_string((int) $row['size']),
        'width'  => (int) $row['image_width'],
        'height' => (int) $row['image_height'],
        'svg'    => ($kind === 'svg'))), 200);
}
