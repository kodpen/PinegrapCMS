<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The home page's banner of a "Describe it" run, drawn on the Artifact
 * Canvas (designer/site_banner). Pinegrap AI draws one SVG picture from the
 * words of the intro band's photo and the business's name; it is built into
 * a canvas document and drawn by the server the way draw_canvas's drawing
 * is (ws_canvas_from_svg(), pg_image_draw_document()), then kept as a site
 * file in the public folder "Photos" beside the free photos, its document
 * as the file's newest version so it opens in the Artifact Canvas with its
 * layers. Only when Pinegrap AI may draw for the person who asks; otherwise,
 * or on any failure, the answer says why and the run keeps a free photo.
 *
 * Memory: docs/memory/designer/site-banner.md
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_photos.php');

// The banner's size: the intro's background picture (PGSketchBuilder's
// carousel slide).
define('PG_SITE_BANNER_WIDTH', 1600);
define('PG_SITE_BANNER_HEIGHT', 900);
// Banners a person may ask for in a minute: one a run.
define('PG_SITE_BANNER_PER_MINUTE', 4);

/**
 * Why Pinegrap AI may not draw the banner, '' when it may. The checks
 * draw_canvas makes for its asker and its application, said for the
 * editor. Pure but for lang().
 *
 * @param array $state ai: pg_ai_write_problem() ('' when Pinegrap AI is set
 *                     up with its application's permissions); ready,
 *                     reason: pg_ai_state(); assistants: the asker's "May
 *                     use assistants"; versions: the file versions table
 *                     is there; draws: the server draws an SVG layer
 * @return string
 */
function pg_site_banner_refusal($state)
{
    $state = is_array($state) ? $state : array();

    if (!array_key_exists('ai', $state) || ((string) $state['ai'] !== '')) {
        return trim(lang('Pinegrap AI is off.') . ' ' . (string) ($state['ai'] ?? ''));
    }

    if (empty($state['assistants'])) {
        return lang('You may not use the assistants.');
    }

    if (empty($state['ready'])) {
        return (string) ($state['reason'] ?? '');
    }

    if (empty($state['versions']) || empty($state['draws'])) {
        return lang('This server cannot draw a canvas picture.');
    }

    return '';
}

/**
 * What pg_site_banner_refusal() is asked with, for the person drawing.
 * Loads what draws a canvas once Pinegrap AI is set up.
 *
 * @param array $user validate_user()
 * @return array
 */
function pg_site_banner_state($user)
{
    $ai = pg_ai_write_problem();
    $state = array('ai' => $ai, 'ready' => false, 'reason' => '', 'assistants' => false, 'versions' => false, 'draws' => false);

    if ($ai === '') {
        pg_picture_load();
        require_once(PG_FUNCTIONS_DIR . '/includes/translate/engine_ai.php');
        $ready = pg_ai_state();
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_svg.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_guide.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');
        $state = array(
            'ai'         => '',
            'ready'      => $ready['ready'],
            'reason'     => $ready['reason'],
            'assistants' => function_exists('ws_user_may_use_assistants') && ws_user_may_use_assistants($user),
            'versions'   => pg_file_versions_ready(),
            // The drawing is one SVG layer, which not every server that
            // draws shapes can draw.
            'draws'      => !empty(pg_image_draw_can()['svg']),
        );
    }

    return $state;
}

/**
 * What a banner request may ask, checked and cut. Pure.
 *
 * @param array $request q: the intro's photo words; name: the business;
 *                       about: the business in a line
 * @return array q, name, about ('' when not given)
 */
function pg_site_banner_input($request)
{
    $request = is_array($request) ? $request : array();
    $line = function ($text, $max) {
        $text = is_scalar($text) ? strip_tags((string) $text) : '';

        return trim(mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, $max));
    };

    return array(
        'q'     => pg_site_photos_words($request['q'] ?? ''),
        'name'  => $line($request['name'] ?? '', 80),
        'about' => $line($request['about'] ?? '', 300),
    );
}

/**
 * The messages Pinegrap AI draws the banner from: the canvas guide
 * draw_canvas gives, then what the banner is for. Pure but for the guide.
 *
 * @param array  $in    pg_site_banner_input()
 * @param string $guide ws_canvas_guide_text()
 * @return array
 */
function pg_site_banner_messages($in, $guide)
{
    $system = 'You draw the banner picture at the top of a website\'s home page, as one SVG for the Artifact Canvas. '
        . 'The page\'s heading and buttons are laid over it on a light panel, so the picture has no words, letters, numbers or logos of its own. '
        . 'Draw a calm illustration of the subject by the guide\'s part Illustration, in soft colours that fill the whole board, with no empty white. '
        . 'Answer with the <svg> element alone: xmlns="http://www.w3.org/2000/svg", width="' . PG_SITE_BANNER_WIDTH . '" height="' . PG_SITE_BANNER_HEIGHT . '", '
        . 'no scripts, no outside addresses, no pictures as data, no text elements, no filter, mask or blend mode (the server draws it alone), at most 120 elements. '
        . "\n" . implode("\n", pg_ai_prompt_rules('writer', '')) . "\n"
        . "Draw it by this guide:\n\n" . (string) $guide;
    $user = 'Subject: ' . (($in['q'] !== '') ? $in['q'] : $in['name']) . "\n";

    if ($in['name'] !== '') {
        $user .= 'Business: ' . $in['name'] . "\n";
    }

    if ($in['about'] !== '') {
        $user .= 'About it: ' . $in['about'] . "\n";
    }

    return array(
        array('role' => 'system', 'content' => $system),
        array('role' => 'user', 'content' => $user),
    );
}

/**
 * The <svg> element of the model's answer, '' when there is none: a code
 * fence and words around it, also those that name an <svg>, are left out.
 * Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_site_banner_svg($text)
{
    $text = is_string($text) ? $text : '';

    if (!preg_match('~<svg\s[^>]*=.*</svg>~is', $text, $m) && !preg_match('~<svg\b.*</svg>~is', $text, $m)) {
        return '';
    }

    return $m[0];
}

/**
 * The drawing at the banner's size: the root's own size becomes its viewBox
 * when it has none, so what is drawn is scaled to fill the board rather
 * than kept as the small picture the model may have sized it as. Pure.
 *
 * @param string $svg pg_site_banner_svg()
 * @return string
 */
function pg_site_banner_board($svg)
{
    if (!preg_match('~^<svg\b([^>]*)>~i', $svg, $m)) {
        return '';
    }

    $size = array('width' => PG_SITE_BANNER_WIDTH, 'height' => PG_SITE_BANNER_HEIGHT);

    if (preg_match('~\swidth\s*=\s*["\']\s*(\d+)(?:\.\d+)?(?:px)?\s*["\']~i', $m[1], $w) && preg_match('~\sheight\s*=\s*["\']\s*(\d+)(?:\.\d+)?(?:px)?\s*["\']~i', $m[1], $h)
        && ((int) $w[1] > 0) && ((int) $h[1] > 0)) {
        $size = array('width' => (int) $w[1], 'height' => (int) $h[1]);
    }

    $attributes = rtrim((string) preg_replace('~\s(?:width|height|preserveAspectRatio)\s*=\s*(?:"[^"]*"|\'[^\']*\')~i', '', $m[1]));

    if (!preg_match('~\sviewBox\s*=~i', $attributes)) {
        $attributes .= ' viewBox="0 0 ' . $size['width'] . ' ' . $size['height'] . '"';
    }

    return '<svg' . $attributes . ' width="' . PG_SITE_BANNER_WIDTH . '" height="' . PG_SITE_BANNER_HEIGHT . '" preserveAspectRatio="xMidYMid slice">' . substr($svg, strlen($m[0]));
}

/**
 * The editor's request (designer/site_banner): the banner kept as a site
 * file, {url, alt, width, height}; or status error with the reason, off
 * true when Pinegrap AI may not draw for this person, so the run asks no
 * more and keeps the free photo.
 *
 * @param array $request pg_site_banner_input()'s
 * @param array $user    validate_user()
 * @return array the JSON answer
 */
function pg_site_banner_request($request, $user)
{
    $fail = function ($message, $off = false) {
        return array('status' => 'error', 'message' => $message, 'off' => $off);
    };
    $in = pg_site_banner_input($request);

    if (($in['q'] === '') && ($in['name'] === '')) {
        return $fail(lang('There is nothing to draw the banner of.'));
    }

    $refusal = pg_site_banner_refusal(pg_site_banner_state($user));

    if ($refusal !== '') {
        return $fail($refusal, true);
    }

    if (function_exists('waf_rate_exceeded') && waf_rate_exceeded('site_banner|' . (int) $user['id'], 'site_banner', PG_SITE_BANNER_PER_MINUTE, 60)) {
        return $fail(lang('You are asking for drafts too quickly. Please wait a moment.'));
    }

    $cap = pg_ai_write_daily_cap();

    if (!pg_ai_write_usage_take($cap)['taken']) {
        return $fail(lang(array('string' => 'This site has used its {var:1} drafts for today. Writing with AI is open again tomorrow.', 'vars' => $cap)), true);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    if (function_exists('set_time_limit') && function_exists('ws_ai_call_timeout')) {
        pg_time_limit(ws_ai_call_timeout() + 30);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_guide.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/engine_ai.php');
    $reply = pg_ai_chat(pg_site_banner_messages($in, ws_canvas_guide_text()), array('temperature' => 0.6, 'max_tokens' => 8000));

    if (!$reply['ok']) {
        return $fail($reply['error']);
    }

    $alt = ($in['q'] !== '') ? $in['q'] : $in['name'];
    $kept = pg_site_banner_keep(pg_site_banner_board(pg_site_banner_svg($reply['text'])), pg_site_photos_words(lang('Banner') . ' ' . $alt), $user);

    if ($kept['error'] !== '') {
        return $fail(array('drawn' => lang('Pinegrap AI could not draw the banner.'), 'folder' => lang('The folder for the pictures could not be made.'),
            'kept' => lang('The banner could not be kept.'))[$kept['error']]);
    }

    return array('status' => 'success', 'banner' => array(
        'url'    => $kept['url'],
        'alt'    => mb_substr($alt, 0, 120),
        'width'  => $kept['width'],
        'height' => $kept['height'],
    ));
}

/**
 * An SVG Pinegrap AI drew, kept as a site file in the public folder
 * "Photos": built into a canvas document and drawn by the server the way
 * draw_canvas's drawing is, its document the file's newest version, so it
 * opens in the Artifact Canvas with its layers. pg_site_banner_state() has
 * loaded what draws it.
 *
 * @param string $svg
 * @param string $name the file's name
 * @param array  $user
 * @return array error ('' or drawn, folder, kept: what failed), url, width, height
 */
function pg_site_banner_keep($svg, $name, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_svg.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    $made = ws_canvas_from_svg($svg, '', false);
    $png = '';

    if ($made['error'] === '') {
        // Pinegrap AI as the maker, as ws_canvas_ai_by() names it.
        $made['doc']->by = (object) array('id' => 0, 'kind' => 'ai', 'handle' => 'ai');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');
        $png = pg_image_draw_document($made['doc']);
    }

    if ($png === '') {
        return array('error' => 'drawn');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_attach.php');
    $folder = pg_design_ai_attach_top_folder(lang('Photos'), $user);

    if (!$folder['ok']) {
        return array('error' => 'folder');
    }

    pg_picture_load();

    $file = pg_image_editor_keep_picture($png, 'png', (int) $folder['folder'], $user, $name);

    if ($file === null) {
        return array('error' => 'kept');
    }

    // The picture is the one the server drew.
    $made['doc']->picture = 'server';
    pg_image_editor_canvas_keep((int) $file['id'], $made['doc'], (int) $user['id'], 'agent');
    $size = @getimagesizefromstring($png);

    return array('error' => '', 'url' => (string) $file['url'], 'width' => $size ? (int) $size[0] : 0, 'height' => $size ? (int) $size[1] : 0);
}
