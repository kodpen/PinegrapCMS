<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The two Pinegrap AI actions of the visual designer's Sketch tool
 * (style_designer_sketchai.js): "Describe the page" turns a person's words
 * into the boxes of a sketch page, "Write the texts" writes the texts of one
 * built section that still holds its sample content. One request is one
 * model call through pg_ai_chat(), under the limits of "Write with AI"
 * (includes/fn/ai_write.php): its per-person pace and the site's daily
 * allowance. Nothing is asked while Pinegrap AI is not set up on the site.
 *
 * Memory: docs/memory/designer/sketch-ai.md
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_brief.php');

// Requests a person may make in a minute: one section's texts are one
// request, so a page of ten sections fits.
define('PG_SKETCH_AI_PER_MINUTE', 20);
// Boxes one description may draw.
define('PG_SKETCH_AI_BOXES', 40);
// Sample texts one section may send.
define('PG_SKETCH_AI_ITEMS', 24);

/**
 * The longest text of each kind a section's texts may be.
 *
 * @return array type => characters
 */
function pg_sketch_ai_lengths()
{
    return array('heading' => 80, 'link' => 40, 'paragraph' => 600);
}

/**
 * Plain words of a string: no markup, no Markdown marks, one space between
 * words, at most $max characters cut at a word.
 *
 * @param mixed $text
 * @param int   $max
 * @return string
 */
function pg_sketch_ai_plain($text, $max)
{
    $text = is_scalar($text) ? (string) $text : '';
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
    $text = preg_replace('/(\*\*|__|^#+\s*|`)/mu', '', $text);
    $text = trim((string) preg_replace('/\s+/u', ' ', (string) $text));

    if (mb_strlen($text) <= $max) {
        return $text;
    }

    $cut = mb_substr($text, 0, $max);
    $space = mb_strrpos($cut, ' ');

    return rtrim(($space !== false && $space > $max / 2) ? mb_substr($cut, 0, $space) : $cut, ' ,;:');
}

/**
 * The JSON object of a model's answer, read past a think block, a code
 * fence or words around it; null when there is none.
 *
 * @param string $text
 * @return array|null
 */
function pg_sketch_ai_json($text)
{
    $text = preg_replace('/<think>.*?<\/think>/isu', '', (string) $text);
    $start = strpos((string) $text, '{');
    $end = strrpos((string) $text, '}');

    if ($start === false || $end === false || $end <= $start) {
        return null;
    }

    $json = json_decode(substr($text, $start, $end - $start + 1), true);

    return is_array($json) ? $json : null;
}

/**
 * Why an answer of the Sketch tool could not be used. A cut answer (the
 * model stopped at the length it was given) says so and what to ask less
 * of; otherwise the mode's plain failure. Pure.
 *
 * @param string $mode describe or texts
 * @param bool   $cut  pg_ai_chat()'s cut
 * @return string
 */
function pg_sketch_ai_unread($mode, $cut)
{
    if ($mode === 'describe') {
        return $cut
            ? lang('The answer was cut short: the sketch came out too long. Try again with a shorter description.')
            : lang('The sketch could not be drawn. Nothing was changed.');
    }

    return $cut
        ? lang('The answer was cut short: the texts came out too long. Try again with fewer boxes.')
        : lang('The texts could not be written.');
}

/**
 * The kinds a box of a description's answer may name: the sketch reader's
 * KINDS (assets/js/pg_sketch_reader.js), in its order. Pure.
 *
 * @return string[]
 */
function pg_sketch_ai_kinds()
{
    return array('header', 'intro', 'features', 'cards', 'text', 'picture', 'gallery', 'form', 'cta', 'footer', 'catalog', 'blog', 'booking');
}

/**
 * The boxes of a description's answer, in units of a page 100 wide: kept
 * inside the width, at most PG_SKETCH_AI_BOXES, each rectangle once, the
 * heading tidied, a known kind kept ('' for none or another), and what the
 * box asks (pg_sketch_ai_box_asks()). The editor makes them frame units;
 * the reader takes the kind over the heading.
 *
 * @param mixed $answer {"boxes": [{x, y, w, h, kind, text, picture, photo, buttons, slides}]}
 * @return array
 */
function pg_sketch_ai_boxes($answer)
{
    $out = array();
    $seen = array();

    foreach ((is_array($answer) && isset($answer['boxes']) && is_array($answer['boxes'])) ? $answer['boxes'] : array() as $b) {
        if (count($out) >= PG_SKETCH_AI_BOXES) {
            break;
        }

        if (!is_array($b) || !isset($b['x'], $b['y'], $b['w'], $b['h'])
            || !is_numeric($b['x']) || !is_numeric($b['y']) || !is_numeric($b['w']) || !is_numeric($b['h'])) {
            continue;
        }

        $left = max(0.0, (float) $b['x']);
        $top = max(0.0, (float) $b['y']);
        $right = min(100.0, (float) $b['x'] + (float) $b['w']);
        $bottom = min(5000.0, (float) $b['y'] + (float) $b['h']);

        if ($right - $left <= 0 || $bottom - $top <= 0) {
            continue;
        }

        $box = array('x' => round($left, 1), 'y' => round($top, 1), 'w' => round($right - $left, 1), 'h' => round($bottom - $top, 1));
        $key = implode(',', $box);

        if (isset($seen[$key])) {
            continue;
        }

        $seen[$key] = true;
        $kind = (isset($b['kind']) && is_string($b['kind'])) ? strtolower(trim($b['kind'])) : '';
        $kind = in_array($kind, pg_sketch_ai_kinds(), true) ? $kind : '';
        $box += array('kind' => $kind, 'text' => pg_sketch_ai_plain(isset($b['text']) ? $b['text'] : '', 80));
        $out[] = $box + pg_sketch_ai_box_asks($b, $kind);
    }

    return $out;
}

/**
 * What a box of a description's answer asks of its section beyond its
 * kind: a picture, with the words a free photo is searched by (English, at
 * most 60 characters, only with a picture); 0 to 2 buttons; three slides,
 * only for an intro with a picture. Pure.
 *
 * @param array  $b    the answer's box
 * @param string $kind the box's kept kind
 * @return array picture, buttons, slides, photo
 */
function pg_sketch_ai_box_asks($b, $kind)
{
    $picture = isset($b['picture']) && ($b['picture'] === true || $b['picture'] === 1 || $b['picture'] === 'true');
    $buttons = (isset($b['buttons']) && is_numeric($b['buttons'])) ? max(0, min(2, (int) $b['buttons'])) : 0;
    $slides = (isset($b['slides']) && is_numeric($b['slides']) && (int) $b['slides'] >= 2) ? 3 : 0;

    return array(
        'picture' => $picture,
        'buttons' => $buttons,
        'slides'  => ($picture && $kind === 'intro') ? $slides : 0,
        'photo'   => $picture ? pg_sketch_ai_plain(isset($b['photo']) ? $b['photo'] : '', 60) : '',
    );
}

/**
 * A section's new texts, one for each sample text in its order and cut to
 * its kind's length; null when the answer has another count or an empty
 * text.
 *
 * @param mixed $answer {"texts": [string]}
 * @param array $items  the section's sample texts (type, text)
 * @return array|null
 */
function pg_sketch_ai_texts($answer, $items)
{
    $texts = (is_array($answer) && isset($answer['texts']) && is_array($answer['texts'])) ? array_values($answer['texts']) : array();

    if (count($texts) !== count($items)) {
        return null;
    }

    $lengths = pg_sketch_ai_lengths();
    $out = array();

    foreach (array_values($items) as $i => $item) {
        $text = pg_sketch_ai_plain($texts[$i], $lengths[$item['type']]);

        if ($text === '') {
            return null;
        }

        $out[] = $text;
    }

    return $out;
}

/**
 * The brief of a "Describe it" run sent with a section's texts, checked
 * and cut with the brief's own limits (pg_site_brief_limits()); null when
 * there is none, or it has neither a name nor a description. Pure.
 *
 * @param mixed $brief {name, what, customers, tone}
 * @return array|null name, what, customers, tone ('' when not one of
 *                    pg_site_brief_tones())
 */
function pg_sketch_ai_brief($brief)
{
    if (!is_array($brief)) {
        return null;
    }

    $limits = pg_site_brief_limits();
    $out = array(
        'name'      => pg_sketch_ai_plain($brief['name'] ?? '', $limits['name']),
        'what'      => pg_sketch_ai_plain($brief['what'] ?? '', $limits['what']),
        'customers' => pg_sketch_ai_plain($brief['customers'] ?? '', $limits['customers']),
        'tone'      => '',
    );
    $tone = is_scalar($brief['tone'] ?? null) ? (string) $brief['tone'] : '';

    if (in_array($tone, pg_site_brief_tones(), true)) {
        $out['tone'] = $tone;
    }

    return ($out['name'] === '' && $out['what'] === '') ? null : $out;
}

/**
 * What a request may send, checked and cut: error '' when it can be asked.
 *
 * @param array $request
 * @return array mode, error, and words (describe) or kind, heading, items,
 *               page, brief (null without one) and others, the headings of
 *               the page's other sections (texts)
 */
function pg_sketch_ai_input($request)
{
    $mode = isset($request['mode']) ? (string) $request['mode'] : '';

    if ($mode === 'describe') {
        $words = pg_sketch_ai_plain(isset($request['words']) ? $request['words'] : '', 2000);

        return array('mode' => $mode, 'words' => $words, 'error' => ($words === '') ? lang('Say what the page is for first.') : '');
    }

    if ($mode !== 'texts') {
        return array('mode' => '', 'error' => lang('Invalid request.'));
    }

    $lengths = pg_sketch_ai_lengths();
    $items = array();

    foreach ((isset($request['items']) && is_array($request['items'])) ? $request['items'] : array() as $item) {
        $type = (is_array($item) && isset($item['type'])) ? (string) $item['type'] : '';
        $text = isset($lengths[$type]) ? pg_sketch_ai_plain($item['text'] ?? '', 600) : '';

        if ($text !== '' && count($items) < PG_SKETCH_AI_ITEMS) {
            $items[] = array('type' => $type, 'text' => $text);
        }
    }

    $page = (isset($request['page']) && is_array($request['page'])) ? $request['page'] : array();
    $others = array();

    foreach ((isset($request['others']) && is_array($request['others'])) ? $request['others'] : array() as $other) {
        $other = pg_sketch_ai_plain($other, 80);

        if ($other !== '' && count($others) < PG_SKETCH_AI_ITEMS) {
            $others[] = $other;
        }
    }

    return array(
        'mode'    => $mode,
        'kind'    => preg_replace('/[^a-z_]/', '', strtolower((string) ($request['kind'] ?? ''))),
        'heading' => pg_sketch_ai_plain($request['heading'] ?? '', 80),
        'items'   => $items,
        'page'    => array(
            'name'        => pg_sketch_ai_plain($page['name'] ?? '', 255),
            'title'       => pg_sketch_ai_plain($page['title'] ?? '', 255),
            'description' => pg_sketch_ai_plain($page['description'] ?? '', 255),
        ),
        'brief'   => pg_sketch_ai_brief($request['brief'] ?? null),
        'others'  => $others,
        'error'   => $items ? '' : lang('This section has no texts to write.'),
    );
}

/**
 * The model's messages for a checked request (pg_sketch_ai_input()).
 *
 * @param array  $in
 * @param string $language the pages' language, by name
 * @return array
 */
function pg_sketch_ai_messages($in, $language)
{
    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
    $site = defined('ORGANIZATION_NAME') ? (string) ORGANIZATION_NAME : '';

    if ($in['mode'] === 'describe') {
        $rules = array(
            'You plan the wireframe of one web page from its owner\'s description, the way a designer draws boxes on paper.',
            'The page is 100 units wide; y and h are in the same units, from the top of the page.',
            'From top to bottom: a header (full width, about 8 high), an intro, the bands the page needs (cards, features, text, pictures, a gallery, a form, a call to action) and a footer (full width).',
            'Inside a band of cards, features or pictures give one box per item, side by side with equal widths and gaps.',
            'text is the heading of the box in ' . $language . ', at most six words, or an empty string.',
            'kind says what the box is, one of: ' . implode(', ', pg_sketch_ai_kinds()) . '; an empty string for a button or a box inside another box.',
            'catalog lists the shop\'s products, blog its posts, booking takes appointments: use them only on the page that is for them, never because a heading mentions products, posts or appointments.',
            'picture is true for a band that shows a photo (an intro, a picture, a gallery, cards with pictures); photo is then a common two-word English phrase a free photo of it is searched by, about the business and the band, e.g. "olive grove" or "control room"; the search has to match every word, so a longer or rarer phrase finds nothing.',
            'buttons is how many buttons a band has, 0 to 2; a button is not drawn as a box of its own then.',
            'The home page\'s intro has a picture and one or two buttons; it may be a carousel of three slides: slides 3.',
            'Never more than two text bands in a row. A page about the business has at least one band with a picture or a gallery. A page ends with a call to action or a form before the footer.',
        );
        // The shared rules, then the answer's shape as the last line.
        $rules = array_merge($rules, pg_ai_prompt_rules('writer', ''));
        $rules[] = 'Answer only with JSON: {"boxes": [{"x": 0, "y": 0, "w": 100, "h": 8, "kind": "header", "text": ""}, {"x": 0, "y": 8, "w": 100, "h": 40, "kind": "intro", "text": "…", "picture": true, "photo": "…", "buttons": 2}]}, at most ' . PG_SKETCH_AI_BOXES . ' boxes.';

        return array(
            array('role' => 'system', 'content' => implode("\n", $rules)),
            array('role' => 'user', 'content' => $in['words']),
        );
    }

    $count = count($in['items']);
    $rules = array(
        'You write the texts of one section of a web page in ' . $language . ', replacing its sample texts.',
        'A heading is at most eight words, a link is a button label of at most four words, a paragraph one to three sentences.',
        'Use the page\'s name, title, description and the section\'s heading. Plain text, no markup.',
        'Never invent prices, discounts, specifications, delivery times, guarantees, names of people or contact details.',
    );
    $page = $in['page'];
    $brief = $in['brief'] ?? null;
    $business = null;

    // A "Describe it" run: the business is the brief's, its description
    // the only facts the texts may state, and the page's other sections
    // are named so two sections do not say the same thing.
    if ($brief) {
        $site = ($brief['name'] !== '') ? $brief['name'] : $site;
        if ($site !== '') {
            $rules[] = 'The business is "' . $site . '": name it only so, never by another name.';
        }

        $rules[] = 'business.facts is the owner\'s own description and holds the only facts you may state. Where the section is about one of them (delivery, shipping, returns, certificates, figures, branches, hours), state it plainly with its numbers and words; never only say that the section shares or explains it. Invent no fact that is not there.';
        $rules[] = 'page.other_sections are the headings of the page\'s other sections: do not repeat what they cover; write what this section alone says.';
        $business = array('name' => $site, 'facts' => $brief['what'], 'customers' => $brief['customers'], 'tone' => $brief['tone']);
        $page['other_sections'] = $in['others'] ?? array();
    }

    $rules = array_merge($rules, pg_ai_prompt_rules('writer', ''));
    $rules[] = 'Answer only with JSON: {"texts": [...]}, exactly ' . $count . ' strings, the n-th replacing the n-th sample text and of its type.';
    $data = array('site' => $site);

    if ($business) {
        $data['business'] = $business;
    }

    $data += array('page' => $page, 'section' => array('kind' => $in['kind'], 'heading' => $in['heading'], 'samples' => $in['items']));

    return array(
        array('role' => 'system', 'content' => implode("\n", $rules)),
        array('role' => 'user', 'content' => (string) json_encode($data, $flags)),
    );
}

/**
 * The editor's request (designer/sketch_ai): the boxes of a description,
 * or one section's texts. off is true when Pinegrap AI is not there, so the
 * editor takes the actions away.
 *
 * @param array $request
 * @param array $user    validate_user()
 * @return array the JSON answer
 */
function pg_sketch_ai_request($request, $user)
{
    $fail = function ($message, $off = false) {
        return array('status' => 'error', 'message' => $message, 'off' => $off);
    };

    $problem = pg_ai_write_problem();

    if ($problem !== '') {
        return $fail(lang('Pinegrap AI is off.') . ' ' . $problem, true);
    }

    $in = pg_sketch_ai_input($request);

    if ($in['error'] !== '') {
        return $fail($in['error']);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/translate/engine_ai.php');
    $state = pg_ai_state();

    if (!$state['ready']) {
        return $fail($state['reason']);
    }

    if (function_exists('waf_rate_exceeded') && waf_rate_exceeded('sketch_ai|' . (int) $user['id'], 'sketch_ai', PG_SKETCH_AI_PER_MINUTE, 60)) {
        return $fail(lang('You are asking for drafts too quickly. Please wait a moment.'));
    }

    $cap = pg_ai_write_daily_cap();

    if (!pg_ai_write_usage_take($cap)['taken']) {
        return $fail(lang(array('string' => 'This site has used its {var:1} drafts for today. Writing with AI is open again tomorrow.', 'vars' => $cap)));
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    if (function_exists('set_time_limit') && function_exists('ws_ai_call_timeout')) {
        pg_time_limit(ws_ai_call_timeout() + 30);
    }

    $reply = pg_ai_chat(pg_sketch_ai_messages($in, pg_ai_write_site_language()['name']), array(
        'temperature' => ($in['mode'] === 'describe') ? 0.3 : 0.7,
        'max_tokens'  => ($in['mode'] === 'describe') ? 3000 : 2000,
    ));

    if (!$reply['ok']) {
        return $fail($reply['error']);
    }

    $answer = pg_sketch_ai_json($reply['text']);

    if ($in['mode'] === 'describe') {
        $boxes = pg_sketch_ai_boxes($answer);

        return $boxes ? array('status' => 'success', 'boxes' => $boxes) : $fail(pg_sketch_ai_unread('describe', !empty($reply['cut'])));
    }

    $texts = pg_sketch_ai_texts($answer, $in['items']);

    return ($texts !== null) ? array('status' => 'success', 'texts' => $texts) : $fail(pg_sketch_ai_unread('texts', !empty($reply['cut'])));
}
