<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The visual editor's Messages node: the alert boxes it prints for a
 * liveform's errors, notices and warnings, and its two settings.
 *
 * `alertLook` changes the box ('' the standard alert, 'accent' a coloured
 * line on the left, 'solid' a filled box, 'compact' a smaller box);
 * `dismissButton` shows the close button the box always carries hidden.
 * With neither set the markup is the one liveform::output_errors() prints
 * without its icon; the last line keeps no space under it.
 *
 * Inside a widget the node is drawn by _render_tree_node(); in a page's own
 * body it is saved as a placeholder (pg_messages_marker()), which
 * get_page_content.php fills per request. The editor's twin is the
 * `messages` entry of the content registry in assets/js/style_designer.js.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The known alert looks; anything else reads as the standard alert.
 */
function pg_messages_look_normalize($look)
{
    $look = is_string($look) ? $look : '';
    return in_array($look, array('accent', 'solid', 'compact'), true) ? $look : '';
}

/**
 * The look, the dismiss button and the style of a Messages node's props.
 *
 * @param array  $props the node's props
 * @param string $style the node's own CSS declarations, unescaped
 * @return array('look' => string, 'dismiss' => bool), and 'style' when it has one
 */
function pg_messages_settings($props, $style = '')
{
    $props = is_array($props) ? $props : array();
    $settings = array(
        'look'    => pg_messages_look_normalize(isset($props['alertLook']) ? $props['alertLook'] : ''),
        'dismiss' => !empty($props['dismissButton']),
    );
    if ((string)$style !== '') {
        $settings['style'] = (string)$style;
    }
    return $settings;
}

/**
 * The placeholder a page's own body keeps for a Messages node:
 * `<!--pg-messages-placeholder-->` with nothing set,
 * `<!--pg-messages-placeholder:<look>:<0|1>-->` with a look or the dismiss
 * button, and a third part, base64 of the JSON of `class` and `style`, with
 * either of them: no character of theirs can end the comment. Twin of the
 * `messages` entry's toHTML() in the designer, byte for byte.
 *
 * @param array  $settings pg_messages_settings()
 * @param string $class    the node's CSS class
 * @return string
 */
function pg_messages_marker($settings, $class = '')
{
    $look    = pg_messages_look_normalize(isset($settings['look']) ? $settings['look'] : '');
    $dismiss = !empty($settings['dismiss']);
    $own     = array();
    if ((string)$class !== '') {
        $own['class'] = (string)$class;
    }
    if (isset($settings['style']) && (string)$settings['style'] !== '') {
        $own['style'] = (string)$settings['style'];
    }
    // json_encode() answers false for text that is not valid UTF-8: the box
    // then goes without its class and style.
    $json = $own ? json_encode($own, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS) : false;
    $set  = ($look !== '' || $dismiss || is_string($json)) ? ':' . $look . ':' . ($dismiss ? '1' : '0') : '';

    return '<!--pg-messages-placeholder' . $set . (is_string($json) ? ':' . base64_encode($json) : '') . '-->';
}

/**
 * The regular expression, without delimiters, of every form of the
 * placeholder pg_messages_marker() writes or wrote.
 */
function pg_messages_marker_pattern()
{
    return '<!--pg-messages-placeholder(?::([a-z]*):([01])(?::([A-Za-z0-9+\/=]*))?)?-->';
}

/**
 * The settings a page-level placeholder carries. A page's HTML can be
 * edited by hand, so the class and the style come back as untrusted text:
 * pg_messages_alert_html() escapes both. What cannot be read is left out.
 *
 * @param string $marker the whole comment
 * @return array('look' => string, 'dismiss' => bool), and 'class' and
 *         'style' when it carries them
 */
function pg_messages_marker_settings($marker)
{
    if (!is_string($marker) || !preg_match('/^' . pg_messages_marker_pattern() . '$/D', $marker, $m)) {
        return array('look' => '', 'dismiss' => false);
    }
    $settings = array(
        'look'    => pg_messages_look_normalize(isset($m[1]) ? $m[1] : ''),
        'dismiss' => isset($m[2]) && $m[2] === '1',
    );
    $json = isset($m[3]) ? base64_decode($m[3], true) : false;
    $own  = is_string($json) ? json_decode($json, true) : null;
    foreach (array('class', 'style') as $name) {
        if (is_array($own) && isset($own[$name]) && is_string($own[$name]) && $own[$name] !== '') {
            $settings[$name] = $own[$name];
        }
    }
    return $settings;
}

/**
 * One alert box of the Messages node.
 *
 * @param string $kind        'error', 'notice' or 'warning'
 * @param string $lines_html  the message lines, already made safe
 * @param array  $settings    pg_messages_settings(); its style is escaped here
 * @param string $extra_class the node's CSS class (escaped here)
 * @param bool   $heading     false: an error box without its heading
 * @return string
 */
function pg_messages_alert_html($kind, $lines_html, $settings = array(), $extra_class = '', $heading = true)
{
    $colours = array('error' => 'danger', 'notice' => 'success', 'warning' => 'warning');
    $kind    = isset($colours[$kind]) ? $kind : 'notice';
    $colour  = $colours[$kind];
    $look    = pg_messages_look_normalize(isset($settings['look']) ? $settings['look'] : '');
    $dismiss = !empty($settings['dismiss']);

    $look_class = '';
    $look_style = '';
    $close_class = 'btn-close no-popover';
    if ($look === 'accent') {
        $look_class = ' border-0 border-start border-4 border-' . $colour;
    } elseif ($look === 'solid') {
        $look_class = ' text-bg-' . $colour;
        // A link inside the box (a field link, "My Account") takes the box's
        // text colour: the theme's blue link on the red or green fill could
        // hardly be read. Bootstrap's link colour is a custom property, so
        // it is set on the box and every link inside inherits it.
        $link_rgb   = ($colour === 'warning') ? '0,0,0' : '255,255,255';
        $look_style = '--bs-link-color-rgb:' . $link_rgb . ';--bs-link-hover-color-rgb:' . $link_rgb . ';';
        if ($colour !== 'warning') $close_class .= ' btn-close-white';
    } elseif ($look === 'compact') {
        $look_class = ' py-2 small';
    }
    $extra = ((string)$extra_class !== '') ? ' ' . h($extra_class) : '';
    // The node's own style comes after the look's and wins on a repeat.
    $style = $look_style . (isset($settings['style']) ? (string)$settings['style'] : '');
    $style_attr = ($style !== '') ? ' style="' . h($style) . '"' : '';

    return '<div class="software_' . $kind . ' alert alert-' . $colour . ' alert-dismissible show' . $look_class . $extra . '"' . $style_attr . ' role="alert">'
        . '<button type="button"' . ($dismiss ? '' : ' style="display:none;"') . ' class="' . $close_class . '" data-bs-dismiss="alert" aria-label="' . h(lang('Close')) . '"></button>'
        . (($kind === 'error' && $heading) ? '<h5 class="alert-heading description">' . lang('An error occurred') . ':</h5>' : '')
        . $lines_html
        . '</div>';
}

/**
 * A box's lines with no space under the last one: a paragraph's own bottom
 * margin there is an empty strip inside the box.
 *
 * @param string $lines the lines, each a paragraph of the class $kind
 * @param string $kind  'error', 'notice' or 'warning'
 * @param int    $at    where the last line starts
 * @return string
 */
function pg_messages_last_line($lines, $kind, $at)
{
    $tag = '<p class="' . $kind . '">';

    if (substr($lines, $at, strlen($tag)) !== $tag) {
        return $lines;
    }

    return substr_replace($lines, '<p class="' . $kind . ' mb-0">', $at, strlen($tag));
}

/**
 * The alert boxes of one liveform index, in the node's settings: one box of
 * errors, one of notices, one of warnings, in that order, each only when it
 * has something to say.
 *
 * As liveform::output_errors(): a field marked without a sentence of its own
 * still shows the error box with its heading, and two fields failing in the
 * same words are read once. The heading is left out when every error is a
 * plain refusal (mark_error()'s $heading). A message is HTML (it may carry a link) and is
 * printed through pg_defuse_page_message(); a line that is empty or no
 * string is left out.
 *
 * @param array  $lf_data     $_SESSION['software']['liveforms'][form][index]
 * @param array  $settings    pg_messages_settings()
 * @param string $extra_class the node's CSS class
 * @return string[] the boxes
 */
function pg_messages_form_alerts($lf_data, $settings = array(), $extra_class = '')
{
    if (!is_array($lf_data)) {
        return array();
    }

    $boxes     = array();
    $marked    = false;
    $heading   = false;
    $err_lines = '';
    $err_last  = 0;
    $err_seen  = array();
    foreach ($lf_data as $field) {
        if (!is_array($field) || !isset($field['error']) || $field['error'] != true) {
            continue;
        }
        $marked  = true;
        $heading = $heading || !isset($field['error_heading']);
        $message = (isset($field['error_message']) && is_scalar($field['error_message'])) ? (string)$field['error_message'] : '';
        if ($message === '' || isset($err_seen[$message])) {
            continue;
        }
        $err_seen[$message] = true;
        $err_last   = strlen($err_lines);
        $err_lines .= '<p class="error">' . pg_defuse_page_message($message) . '</p>';
    }
    if ($marked) {
        // Without the heading every sentence stands alone, with no space
        // under it.
        $err_lines = $heading
            ? pg_messages_last_line($err_lines, 'error', $err_last)
            : str_replace('<p class="error">', '<p class="error mb-0">', $err_lines);
        $boxes[] = pg_messages_alert_html('error', $err_lines, $settings, $extra_class, $heading);
    }

    foreach (array('notices' => 'notice', 'warnings' => 'warning') as $key => $kind) {
        if (empty($lf_data[$key]) || !is_array($lf_data[$key])) {
            continue;
        }
        $lines = '';
        $last  = 0;
        foreach ($lf_data[$key] as $line) {
            if (!is_string($line) || $line === '') {
                continue;
            }
            $last   = strlen($lines);
            $lines .= '<p class="' . $kind . '">' . pg_defuse_page_message($line) . '</p>';
        }
        if ($lines !== '') {
            $boxes[] = pg_messages_alert_html($kind, pg_messages_last_line($lines, $kind, $last), $settings, $extra_class);
        }
    }

    return $boxes;
}
