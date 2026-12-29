<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what this server can draw for a "Complete with an assistant"
 * flow box. In a talk or a channel a design the server cannot draw waits for
 * a reader's browser; nobody stands behind a job, so what the server cannot
 * draw is not made. Said here in one place: whether it draws at all (the
 * job's tools, its first message, the box's Permissions tab) and, for a
 * design it refused, which part it cannot draw and what it can.
 *
 * Loaded where one of these is asked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');

/**
 * Why this server draws nothing, '' when it draws: paused (after a drawing
 * that did not finish, until it is tried again by itself), engine (no
 * Imagick) or check (its Imagick does not draw the test shapes). Pure.
 *
 * @param array $can pg_image_draw_can()
 * @return string
 */
function ws_assist_making_cause($can)
{
    if (!empty($can['shapes'])) {
        return '';
    }

    return !empty($can['paused']) ? 'paused' : (((string) ($can['engine'] ?? '') === '') ? 'engine' : 'check');
}

/**
 * What an assistant is told where this server draws nothing.
 *
 * @param array|null $can pg_image_draw_can(), asked when left out
 * @return string '' when it draws
 */
function ws_assist_making_closed($can = null)
{
    $causes = array(
        'paused' => 'drawing is paused on this server for up to a day after a drawing that did not finish, and starts again by itself',
        'engine' => 'this server has no Imagick, the PHP extension that draws them; the site\'s hosting company can add it',
        'check'  => 'the Imagick of this server does not draw correctly; the site\'s hosting company can look at it',
    );
    $cause = ws_assist_making_cause(($can === null) ? pg_image_draw_can() : $can);

    return ($cause === '') ? '' : 'No picture or design can be made here: ' . $causes[$cause] . '.';
}

/**
 * Whether an instruction asks for a picture or a design to be made; one that
 * names free photos alone does not. Pure.
 *
 * @param string $words
 * @return bool
 */
function ws_assist_making_named($words)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');

    $groups = array_intersect_key(ws_assist_reading_groups(), array('make' => 1, 'drawing3d' => 1));
    $groups['make']['words'] = array_filter($groups['make']['words'], function ($word) {
        return !preg_match('/foto|photo/', $word);
    });

    return (bool) ws_ai_tool_groups_called((string) $words, false, array(), $groups);
}

/**
 * The line of a job's first message where this server draws nothing, for an
 * instruction that asks for a picture or a design.
 *
 * @param array  $job
 * @param string $words the instruction
 * @return string '' for none
 */
function ws_assist_making_closed_line($job, $words)
{
    if (!ws_assist_making_named($words) || !in_array(ws_assist_gate($job, '', 'make', 0, array(), 'makes'), array('propose', 'apply'), true)) {
        return '';
    }

    $closed = ws_assist_making_closed();

    return ($closed === '') ? '' : $closed . ' You have no tool for one. Say so with this reason in one plain sentence, in the language of the request, and do the rest of the job. '
        . 'Offer no other font, size or kind of drawing, as none can be made; free photos (find_photos) and documents (write_document) are still at hand.';
}

/**
 * What the box's Permissions tab says beside "Pictures and designs" where
 * this server draws nothing.
 *
 * @param array|null $can pg_image_draw_can(), asked when left out
 * @return string '' when it draws
 */
function ws_assist_making_offer_text($can = null)
{
    $cause = ws_assist_making_cause(($can === null) ? pg_image_draw_can() : $can);

    if ($cause === '') {
        return '';
    }

    return ($cause === 'paused')
        ? lang('This server has paused making pictures and designs and tries again by itself within a day. Until then the assistant can only use free photos and write documents.')
        : lang('This server cannot make pictures or designs. The assistant can only use free photos and write documents.');
}

/**
 * Whether a job that was to draw made a new record without a picture as this
 * server draws nothing. Pure.
 *
 * @param string  $cause   ws_assist_making_cause()
 * @param string  $words   the job's instruction
 * @param array[] $changes its new records: fields (JSON)
 * @return bool
 */
function ws_assist_making_missed($cause, $words, $changes)
{
    if (($cause === '') || !$changes || !ws_assist_making_named($words)) {
        return false;
    }

    foreach ($changes as $change) {
        $files = array_filter((array) json_decode((string) ($change['fields'] ?? ''), true), function ($field) {
            return is_array($field) && (($field['name'] ?? '') === 'files') && !empty($field['to']);
        });

        if (!$files) {
            return true;
        }
    }

    return false;
}

/* ---------------------------------------------------------------------------
   A design it refused
   --------------------------------------------------------------------------- */

/**
 * The first part of a design this server does not draw: the reason, as
 * pg_image_draw_plan() gives it, and the layer when one alone is refused.
 *
 * @param mixed         $doc     arrays or objects
 * @param array         $can     pg_image_draw_can()
 * @param callable|null $picture see pg_image_draw_plan()
 * @return array why ('' when every part is drawn), layer (null for none)
 */
function ws_assist_making_unable($doc, $can, $picture = null)
{
    $doc = json_decode((string) json_encode($doc), true);
    $doc = is_array($doc) ? $doc : array();
    $why = pg_image_draw_plan($doc, $can, $picture)['error'];

    if (!in_array($why, array('', 'board', 'layers'), true)) {
        foreach ($doc['layers'] as $layer) {
            $one = pg_image_draw_plan(array('layers' => array($layer)) + $doc, $can, $picture)['error'];

            if ($one !== '') {
                return array('why' => $one, 'layer' => is_array($layer) ? $layer : null);
            }
        }
    }

    return array('why' => $why, 'layer' => null);
}

/**
 * A refused part in words: what it is, why, and only advice this server
 * draws. Pure.
 *
 * @param string     $why   ws_assist_making_unable()
 * @param array|null $layer
 * @param array      $can   pg_image_draw_can()
 * @return string
 */
function ws_assist_making_unable_text($why, $layer, $can)
{
    $limits = pg_image_draw_limits();
    $texts = !empty($can['text']);
    $roboto = 'a Google font such as Roboto in weight 400 or 700 (never sans, serif or another system font)';
    $plain = $texts ? 'text and shape layers' : 'shape layers';

    switch ($why) {
        case 'board':
            return 'the board. Give it one plain colour, with no gradient and no texture, and at most ' . $limits['pixels'] . ' pixels in all (width times height).';

        case 'layers':
            return 'so many layers. Use at most ' . $limits['layers'] . '.';

        case 'svg':
            return empty($can['svg'])
                ? 'SVG art, whatever is in it, so draw_canvas and a chart cannot be used. Build it from ' . $plain . ' with draw_picture.'
                : 'something in its SVG art: text or a picture inside the art, a filter, a mask, a blend mode or a CSS function. Use plain shapes, gradients and clip paths, and '
                    . ($texts ? 'draw with layers "words", which takes the words out of the art; give them ' . $roboto . '.' : 'no words.');

        case 'text':
            if (!$texts) {
                return 'text, in any font. Make it without words.';
            }

            return pg_image_draw_text_plain($layer['text'] ?? '')
                ? 'a text with an effect or of more than 2000 letters. Leave the effects out (gradient, shadow, outline, curve and the like).'
                : 'some letters of the text. Use Latin, Greek or Cyrillic letters, with no emoji.';

        case 'font':
            return ($layer === null) ? 'so much text. Use at most ' . $limits['letters'] . ' letters in all.'
                : ((($layer['type'] ?? '') === 'data') ? 'the letters of its table. Write its numbers as text and shape layers.'
                    : 'the font of the text, or a letter that font lacks. Give every text ' . $roboto . '.');

        case 'picture':
            $formats = strtoupper(implode(', ', (array) ($can['pictures'] ?? array())));

            return ($formats === '') ? 'pictures laid on a design. Leave them out and use ' . $plain . '.'
                : 'the picture. Use a picture this job may open, as ' . $formats . ', of at most ' . ($limits['file'] / 1048576) . ' MB and ' . $limits['picture'] . ' pixels, with no effects.';

        case 'data':
            return 'a layer that shows a table. ' . ($texts ? 'Write its numbers as text and shape layers.' : 'Leave it out.');

        case 'kind':
            return (($layer['type'] ?? '') === 'glyph') && empty($can['icons']) ? 'icons. Leave them out.'
                : 'its kind or an effect on it (a gradient, a mask, a blend mode, a video, a free path). Use a rectangle, an ellipse or a line in one plain colour.';
    }

    return 'it in the time it has, or the drawing failed. Make it simpler, with fewer layers and smaller pictures.';
}

/**
 * What an assistant reads when a design was not drawn: the part this server
 * cannot draw, by its layer, and what to do instead.
 *
 * @param mixed         $doc     arrays or objects
 * @param callable|null $picture see pg_image_draw_plan()
 * @param array|null    $can     pg_image_draw_can(), asked when left out
 * @return string
 */
function ws_assist_making_undrawn($doc, $picture = null, $can = null)
{
    $can = ($can === null) ? pg_image_draw_can() : $can;
    $closed = ws_assist_making_closed($can);

    if ($closed !== '') {
        return $closed . ' Do not try again. Nothing was saved.';
    }

    $unable = ws_assist_making_unable($doc, $can, $picture);
    $layer = $unable['layer'];
    $names = array();

    foreach (array('id', 'type', 'name', 'text') as $key) {
        if (is_scalar($layer[$key] ?? null) && (trim((string) $layer[$key]) !== '')) {
            $names[] = $key . ' ' . json_encode(mb_substr(trim((string) $layer[$key]), 0, 60), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
    }

    return 'Not drawn, and nothing was saved. ' . ($names ? 'In the layer with ' . implode(', ', $names) . ' this server cannot draw ' : 'This server cannot draw ')
        . ws_assist_making_unable_text($unable['why'], $layer, $can);
}
