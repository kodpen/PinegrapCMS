<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a new canvas over the API may start from beside an svg: a
 * design file of the channel, a canvas template and a ready layout
 * (POST /workspace/channels/{id}/canvases, api_canvas.php); and a canvas
 * drawn anew from svg over the one that is there (api_canvases.php).
 *
 * Loaded by those calls alone, never by bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The design file a canvas is opened from (design: a message of the
 * channel carrying a .pptx) and its pages read, or the refusal.
 *
 * @param array $channel
 * @param int   $design the message's id
 * @param mixed $pages
 * @return array array(source: name and path, read)
 */
function ws_api_canvas_design_read($channel, $design, $pages)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_design.php');
    $source = ws_canvas_design_source($channel, $design);

    if ($source === null) {
        api_fail_validation(lang('design is a message of this channel that carries a design file (.pptx).'), 'design');
    }

    $read = ws_canvas_design_read($source['path'], $pages);

    if ($read['error'] === 'pages') {
        api_fail_validation(lang('pages lists page numbers of the design file, from 1.'), 'pages');
    }

    if ($read['error'] === 'scenes') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_board.php');
        api_fail_validation(lang(array('string' => 'A canvas holds at most {var:1} scenes.', 'vars' => ws_canvas_board_scene_max())), 'pages');
    }

    if ($read['error'] !== '') {
        api_fail_validation($read['error'], 'design');
    }

    return array($source, $read['read']);
}

/**
 * A canvas document from a template with its fill, marked pending for a
 * browser to draw, or the refusal.
 *
 * @param int   $template the template's file id
 * @param mixed $fill
 * @param int   $channel_id
 * @param bool  $public the agent may read Files
 * @return object decoded as objects
 */
function ws_api_canvas_from_template($template, $fill, $channel_id, $public)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_template_fill.php');
    $doc = ws_canvas_template_doc($template);

    if ($doc === null) {
        api_fail_validation(lang('That is not a canvas template: see GET /workspace/canvas/templates.'), 'template');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_layer_write.php');
    $filled = ws_canvas_template_fill($doc, $fill, ws_canvas_write_file_resolver($channel_id, $public));

    if ($filled['error'] !== '') {
        api_fail_validation(ws_canvas_template_fill_error_text($filled), 'fill');
    }

    $made = json_decode(json_encode($filled['doc']));
    $made->picture = 'pending';

    return $made;
}

/**
 * A canvas document from a ready layout with its fill, marked pending for
 * a browser to draw, or the refusal.
 *
 * @param string $layout a key of ws_canvas_layouts()
 * @param string $theme
 * @param mixed  $fill
 * @return object decoded as objects
 */
function ws_api_canvas_from_layout($layout, $theme, $fill)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_layouts.php');

    if (!isset(ws_canvas_layouts()[$layout])) {
        api_fail_validation(lang('That is not a ready layout: see layouts of GET /workspace/canvas/templates.'), 'layout');
    }

    if (!in_array($theme, ws_canvas_layout_themes(), true)) {
        api_fail_validation(lang('theme is light or dark.'), 'theme');
    }

    $filled = ws_canvas_layout_fill($layout, $theme, $fill);

    if ($filled['error'] !== '') {
        api_fail_validation(ws_canvas_layout_fill_error_text($filled), 'fill');
    }

    $made = json_decode(json_encode($filled['doc']));
    $made->picture = 'pending';

    return $made;
}

/**
 * The canvas document a call's SVG makes, signed by the agent, or the
 * refusal. Never returns on a refusal.
 *
 * @param array $params  svg, background, layers
 * @param array $channel
 * @param array $agent   id, kind, handle
 * @param array $words   filled with ws_canvas_words_report() for layers words
 * @return object decoded as objects
 */
function ws_api_canvas_svg_doc($params, $channel, $agent, &$words = array())
{
    $public = api_has_scope(api_current_scopes(), 'files:read');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_files.php');
    $mode = ws_canvas_split_mode($params['layers'] ?? null);
    $made = ($mode === null) ? array('error' => 'layers') : ws_canvas_from_svg($params['svg'] ?? '', (string) ($params['background'] ?? ''), ($mode === 'words') ? 'words' : ($mode === 'split'), ws_canvas_split_resolver((int) $channel['id'], $public));
    $words = $made['words'] ?? array();

    if ($made['error'] !== '') {
        api_fail_validation(ws_canvas_from_svg_error_text($made['error']), in_array($made['error'], array('background', 'layers'), true) ? $made['error'] : 'svg');
    }

    $doc = $made['doc'];
    $doc->by = (object) $agent;

    pg_picture_load();

    if (ws_canvas_doc_json($doc) === '') {
        api_fail_validation(pg_image_editor_canvas_layers_why_text(pg_image_editor_canvas_unkept_why($doc)), 'svg');
    }

    return $doc;
}

/**
 * Draws the canvas of a message anew from SVG, as its maker
 * (ws_api_canvas_changer()): the version the call was made against is checked, then the
 * document is kept as the next version and its picture drawn. The
 * canvas's own address writes through here (api_canvases.php); the caller
 * has checked that the person may post in the channel. Never returns on a
 * refusal.
 *
 * @param array $viewer
 * @param array $message ws_messages row carrying the drawing
 * @param array $channel
 * @param array $params  version, svg, background, layers
 * @return array ws_canvas_words_report() for layers words, else empty
 */
function ws_api_canvas_new_version($viewer, $message, $channel, $params)
{
    $agent = ws_api_canvas_changer($viewer, $channel, $message);

    pg_picture_load();

    $newest = pg_file_versions_newest((int) $message['file_id']);
    $version = $newest ? (int) $newest['version_no'] : 0;

    if ((int) $params['version'] !== $version) {
        api_fail(409, 'conflict', lang(array('string' => 'The canvas changed since: its newest version is {var:1}. Read it again.', 'vars' => $version)));
    }

    $words = array();
    $doc = ws_api_canvas_svg_doc($params, $channel, $agent, $words);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_check.php');
    api_dry_run_stop('updated', 'workspace_canvas', array(
        'message_id' => (int) $message['id'],
        'version'    => $version + 1,
        'layers'     => count($doc->layers),
        'warnings'   => ws_canvas_check_warnings($doc),
    ) + $words);

    $why = '';

    if (!pg_image_editor_canvas_keep((int) $message['file_id'], $doc, (int) $viewer['id'], 'agent', false, $version, $why)) {
        ws_api_canvas_keep_failed((int) $message['file_id'], $version, $why);
    }

    pg_file_versions_prune((int) $message['file_id']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_draw.php');
    ws_canvas_draw_now($message);

    // A person's canvas: its author hears that an agent changed it.
    if (($message['sender_kind'] === 'user') && ((int) $message['sender_id'] !== (int) $viewer['id'])) {
        ws_notify_reader((int) $message['sender_id'], 'canvas_edited', array('channel_id' => (int) $message['channel_id'], 'message_id' => (int) $message['id'], 'actor_id' => 0));
    }

    ws_message_touch((int) $message['id']);

    return $words;
}
