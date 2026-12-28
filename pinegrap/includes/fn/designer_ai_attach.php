<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Page Design Studio - what a request to the Assistant carries along: the
 * files and folders of the writing box's "+" menu.
 *
 * "Upload a file" stores the file in the design's folder, a public folder
 * beside the site's other top folders named after the design, made at the
 * first upload. "Choose a file" and "Choose a folder" use the file manager's
 * picker. A request asks again for every attachment with the picker's own
 * rules (pg_picker_resolve_answer(), pg_picker_list_answer()), so it never
 * carries a file the person could not choose there, nor a team chat
 * attachment get_file.php keeps from them.
 *
 * The attachments are kept in the request's work file (designer_ai_work.php),
 * not in a column. The assistant is told of them inside a data block: a
 * picture by its address and size, any other file by its name, kind and
 * size, a folder as its files' names, kinds and sizes, never their contents.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

/** The most attachments one request carries. */
define('PG_DESIGN_AI_ATTACH_MAX', 6);

/** The most files of a folder a request is told about. */
define('PG_DESIGN_AI_ATTACH_FOLDER_FILES', 100);

/**
 * The attachments a request asks for: kind file or folder with a whole id,
 * each once, at most PG_DESIGN_AI_ATTACH_MAX. Pure.
 *
 * @param mixed $input the request's attachments, [{kind, id}]
 * @return array[] [{kind, id}]
 */
function pg_design_ai_attach_wanted($input)
{
    $wanted = array();
    $seen = array();

    foreach ((is_array($input) ? $input : array()) as $entry) {
        if (!is_array($entry)) {
            continue;
        }

        $kind = (string) ($entry['kind'] ?? '');
        $id = is_numeric($entry['id'] ?? null) ? (int) $entry['id'] : 0;

        if (!in_array($kind, array('file', 'folder'), true) || ($id <= 0) || isset($seen[$kind . $id])) {
            continue;
        }

        $seen[$kind . $id] = true;
        $wanted[] = array('kind' => $kind, 'id' => $id);

        if (count($wanted) >= PG_DESIGN_AI_ATTACH_MAX) {
            break;
        }
    }

    return $wanted;
}

/**
 * Whether a file of this type goes to the assistant as a picture it can
 * place: the picture types the picker's image kind lists. Pure.
 *
 * @param string $type the file's ending
 * @return bool
 */
function pg_design_ai_attach_is_picture($type)
{
    return in_array(mb_strtolower(trim((string) $type)), pg_picker_image_types(), true);
}

/**
 * One file as a request keeps it. Pure.
 *
 * @param array $item a picker item (pg_picker_file_details())
 * @return array kind, id, name, type, size, size_label, url, width, height, picture
 */
function pg_design_ai_attach_file_entry($item)
{
    $type = (string) ($item['type'] ?? '');

    return array(
        'kind' => 'file',
        'id' => (int) ($item['id'] ?? 0),
        'name' => (string) ($item['text'] ?? ''),
        'type' => $type,
        'size' => (int) ($item['size'] ?? 0),
        'size_label' => (string) ($item['size_label'] ?? ''),
        'url' => (string) ($item['url'] ?? ''),
        'width' => (int) ($item['width'] ?? 0),
        'height' => (int) ($item['height'] ?? 0),
        'picture' => pg_design_ai_attach_is_picture($type),
    );
}

/**
 * The lines a request's first message tells of its attachments, inside one
 * data block: what a file or a folder is called is data, never an
 * instruction. Empty when there are none. Pure.
 *
 * @param array[] $attachments pg_design_ai_attach_resolve()
 * @return string[]
 */
function pg_design_ai_attach_brief($attachments)
{
    $lines = array();

    foreach ((array) $attachments as $entry) {
        if (($entry['kind'] ?? '') === 'folder') {
            $lines[] = 'Folder "' . $entry['name'] . '" (' . (int) $entry['count'] . ' files' . (!empty($entry['more']) ? ', the first ' . count((array) $entry['files']) . ' listed' : '') . '):';

            foreach ((array) $entry['files'] as $file) {
                $lines[] = '- ' . pg_design_ai_attach_file_line($file);
            }

            continue;
        }

        $lines[] = pg_design_ai_attach_file_line($entry);
    }

    if (!$lines) {
        return array();
    }

    return array(
        'The person attached these files to the request. A picture can be placed by its address; other files and folders are told by name, kind and size only:',
        pg_ai_data_block('attachments', implode("\n", $lines)),
        '',
    );
}

/**
 * One file's line in the attachments block. Pure.
 *
 * @param array $file pg_design_ai_attach_file_entry()
 * @return string
 */
function pg_design_ai_attach_file_line($file)
{
    $parts = array((string) $file['name'], (!empty($file['picture']) ? 'picture' : 'file') . ' (' . ($file['type'] !== '' ? $file['type'] : 'no ending') . ')');

    if (!empty($file['picture']) && ((int) $file['width'] > 0) && ((int) $file['height'] > 0)) {
        $parts[] = (int) $file['width'] . ' x ' . (int) $file['height'];
    }

    if ((string) $file['size_label'] !== '') {
        $parts[] = (string) $file['size_label'];
    }

    if (!empty($file['picture']) && ((string) $file['url'] !== '')) {
        $parts[] = 'address ' . $file['url'];
    }

    return implode(', ', $parts);
}

/**
 * The files among picker items a request may carry: not the signing key,
 * none the person may not open (pg_file_open()).
 *
 * @param array[] $items picker items
 * @param array   $user
 * @return array[]
 */
function pg_design_ai_attach_allowed_items($items, $user)
{
    $refused = function_exists('pg_files_refused_ids')
        ? pg_files_refused_ids(array_map(function ($item) { return (int) ($item['id'] ?? 0); }, (array) $items), $user)
        : array();

    return array_values(array_filter((array) $items, function ($item) use ($refused) {
        return !pg_file_withheld((string) ($item['text'] ?? '')) && !in_array((int) ($item['id'] ?? 0), array_map('intval', $refused), true);
    }));
}

/**
 * Where the attachments of an asked request come from: 'request' when it
 * takes up another one without chips of its own and so carries that one's,
 * else 'box'. Pure.
 *
 * @param int   $continues the request taken up, 0 for none
 * @param mixed $input     [{kind, id}] sent with the request
 * @return string box | request
 */
function pg_design_ai_attach_place($continues, $input)
{
    return (((int) $continues > 0) && !pg_design_ai_attach_wanted($input)) ? 'request' : 'box';
}

/**
 * What the person reads when an attachment cannot be used: each place has
 * its own way on, as only the box has a chip to take out.
 *
 * @param string $place box (Send) | request ("Go on" and "Start again" of a
 *                      stopped request) | pick (a file or folder just chosen)
 * @return string
 */
function pg_design_ai_attach_gone_text($place)
{
    if ($place === 'request') {
        return lang('A file or folder this request carried cannot be used any more. Write the request again in the box and attach what it needs there.');
    }

    if ($place === 'pick') {
        return lang('This file or folder cannot be attached. Choose another one.');
    }

    return lang('An attached file or folder cannot be used any more. Take it out of the box and choose it again.');
}

/**
 * The attachments of a request, each asked again as the picker would answer
 * the person now.
 *
 * @param array   $user
 * @param mixed   $input [{kind, id}]
 * @param string  $place where they come from (pg_design_ai_attach_gone_text())
 * @return array ok, error, attachments
 */
function pg_design_ai_attach_resolve($user, $input, $place = 'box')
{
    $wanted = pg_design_ai_attach_wanted($input);
    $out = array('ok' => true, 'error' => '', 'attachments' => array());

    if (!$wanted) {
        return $out;
    }

    $gone = array('ok' => false, 'error' => pg_design_ai_attach_gone_text($place), 'attachments' => array());
    $file_ids = array();

    foreach ($wanted as $entry) {
        if ($entry['kind'] === 'file') {
            $file_ids[] = (string) $entry['id'];
        }
    }

    $files = array();

    if ($file_ids) {
        $answer = pg_picker_resolve_answer(array('kind' => 'file', 'values' => $file_ids), $user);
        $ok = array_filter((array) $answer['items'], function ($item) { return ($item['state'] ?? '') === 'ok'; });

        foreach (pg_design_ai_attach_allowed_items($ok, $user) as $item) {
            $files[(int) $item['id']] = $item;
        }
    }

    $kinds = pg_picker_kinds();
    $granted = pg_picker_granted_folders($user, $kinds['file']);
    $bin_ids = pg_recycle_bin_folder_ids();

    foreach ($wanted as $entry) {
        if ($entry['kind'] === 'file') {
            if (!isset($files[$entry['id']])) {
                return $gone;
            }

            $out['attachments'][] = pg_design_ai_attach_file_entry($files[$entry['id']]);
            continue;
        }

        $name = db_value("SELECT folder_name FROM folder WHERE folder_id = '" . (int) $entry['id'] . "'");

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');

        if (($name === null) || ($name === false) || pg_folder_hidden($entry['id'], $user) || !pg_picker_folder_allowed($entry['id'], $bin_ids, $granted)) {
            return $gone;
        }

        $list = pg_picker_list_answer(pg_picker_request(array('kind' => 'file', 'request' => 'list', 'folder' => $entry['id'], 'per_page' => PG_DESIGN_AI_ATTACH_FOLDER_FILES)), $user);
        $items = pg_design_ai_attach_allowed_items((array) $list['items'], $user);
        $count = !empty($list['more'])
            ? (int) db_value("SELECT COUNT(*) FROM files WHERE " . pg_picker_where_for($kinds['file'], $user, $entry['id']))
            : count($items);

        $out['attachments'][] = array(
            'kind' => 'folder',
            'id' => (int) $entry['id'],
            'name' => (string) $name,
            'count' => $count,
            'more' => !empty($list['more']),
            'files' => array_map('pg_design_ai_attach_file_entry', $items),
        );
    }

    return $out;
}

/**
 * The attachments as the editor draws them over the person's words: name,
 * kind, a picture's address and small picture, a folder's count.
 *
 * @param array[] $attachments
 * @return array[]
 */
function pg_design_ai_attach_present($attachments)
{
    $shown = array();

    foreach ((array) $attachments as $entry) {
        $shown[] = (($entry['kind'] ?? '') === 'folder')
            ? array('kind' => 'folder', 'id' => (int) $entry['id'], 'name' => (string) $entry['name'], 'count' => (int) $entry['count'])
            : array('kind' => 'file', 'id' => (int) $entry['id'], 'name' => (string) $entry['name'], 'type' => (string) $entry['type'], 'picture' => !empty($entry['picture']), 'url' => (string) $entry['url'],
                'thumb' => (!empty($entry['picture']) && ((string) $entry['url'] !== '') && function_exists('pg_image_panel_thumb_url')) ? pg_image_panel_thumb_url((string) $entry['url']) : '');
    }

    return $shown;
}

/**
 * The folder "Upload a file" stores into: directly under the top folder,
 * named after the page's design, public, so a placed picture shows to
 * visitors. Found by that name outside the Recycle Bin, else made.
 *
 * @param array $user
 * @param int   $page_id the page the editor stands on, 0 for none saved
 * @param int   $component_id the shared component open on its own, 0 for none
 * @return array ok, error, folder, name
 */
function pg_design_ai_attach_folder($user, $page_id, $component_id = 0)
{
    $fail = array('ok' => false, 'error' => lang('The design\'s folder could not be made.'), 'folder' => 0, 'name' => '');

    if ((int) $page_id <= 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_alone.php');

        return array_merge($fail, array('error' => pg_design_ai_alone($user, $component_id)['problem']));
    }

    $style = db_item("SELECT style.style_id, style.style_name FROM page INNER JOIN style ON style.style_id = page.page_style WHERE page.page_id = '" . (int) $page_id . "'");
    $name = is_array($style) ? trim((string) $style['style_name']) : '';

    if ($name === '') {
        // Saved, but deleted since, or without a design.
        $problem = pg_design_ai_page_problem($page_id);

        return ($problem !== '') ? array_merge($fail, array('error' => pg_design_ai_page_problem_text($problem))) : $fail;
    }

    $found = pg_design_ai_attach_top_folder(mb_substr($name, 0, 100), $user);

    if (!$found['ok']) {
        return array_merge($fail, ($found['folder'] > 0) ? array('error' => lang('You may not upload into the design\'s folder.')) : array());
    }

    return $found;
}

/**
 * Which of the folders found by the name is the one to store into: the
 * first outside the Recycle Bin that every visitor may open. A private
 * folder of the same name is passed over, as a picture placed from it would
 * not show on the site. Pure.
 *
 * @param array $found  folder ids, oldest first
 * @param array $bin    the Recycle Bin's folder ids
 * @param array $public pg_public_folder_ids()
 * @return int 0 for none
 */
function pg_design_ai_attach_pick_folder($found, $bin, $public)
{
    $bin = array_map('intval', (array) $bin);
    $public = array_map('intval', (array) $public);

    foreach ((array) $found as $id) {
        if (!in_array((int) $id, $bin, true) && in_array((int) $id, $public, true)) {
            return (int) $id;
        }
    }

    return 0;
}

/**
 * A public folder directly under the top folder, found by its name outside
 * the Recycle Bin (pg_design_ai_attach_pick_folder()), else made by $user. ok is false when it could not be
 * made (folder 0) or $user may not add files to it (folder its id).
 *
 * @param string $name
 * @param array  $user
 * @return array ok, folder, name
 */
function pg_design_ai_attach_top_folder($name, $user)
{
    $fail = array('ok' => false, 'error' => '', 'folder' => 0, 'name' => $name);
    $root = (int) db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");

    if ($root <= 0) {
        return $fail;
    }

    $id = pg_design_ai_attach_pick_folder(
        (array) db_values("SELECT folder_id FROM folder WHERE folder_parent = '$root' AND folder_name = '" . e($name) . "' ORDER BY folder_id"),
        pg_recycle_bin_folder_ids(),
        pg_public_folder_ids()
    );

    if ($id <= 0) {
        $level = (int) db_value("SELECT folder_level FROM folder WHERE folder_id = '$root'");
        db("INSERT INTO folder (folder_name, folder_parent, folder_level, folder_order, folder_access_control_type, folder_archived, folder_timestamp, folder_user)
            VALUES ('" . e($name) . "', '$root', '" . ($level + 1) . "', '0', 'public', '0', UNIX_TIMESTAMP(), '" . (int) $user['id'] . "')");
        $id = (int) mysqli_insert_id(db::$con);

        if ($id <= 0) {
            return $fail;
        }

        // The tree of this request was read before it: without it a file put
        // there would count as closed to visitors.
        $GLOBALS['ws_person_asks'] = (int) ($GLOBALS['ws_person_asks'] ?? 0) + 1;
        log_activity(lang(array('string' => 'folder ({var:1}) was created', 'vars' => array($name))), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');
    }

    if (!pg_folder_edit_access($id, (int) $user['id'], (int) $user['role'])) {
        return array_merge($fail, array('folder' => $id));
    }

    return array('ok' => true, 'error' => '', 'folder' => $id, 'name' => $name);
}
