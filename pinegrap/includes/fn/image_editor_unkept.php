<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Why a canvas's save wrote its picture but could not keep its layers: the
 * code pg_image_editor_canvas_keep() gives, and the sentence the person
 * reads with what helps.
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
 * Why a canvas's document may not be kept in a version row: svg_picture (a
 * picture written inside an SVG layer), picture (a picture layer still
 * holding its pixels: it could not become a file), too_large, or failed for
 * what is no canvas document; '' for one that may be. A picture is named
 * before the size: it is mostly what makes the document large. Pure.
 *
 * @param mixed $doc the editor's document, decoded as objects
 * @return string
 */
function pg_image_editor_canvas_unkept_why($doc)
{
    if (pg_image_editor_canvas_doc_json($doc) !== '') {
        return '';
    }

    if (!is_object($doc) || !pg_image_editor_canvas_is_doc($doc)) {
        return 'failed';
    }

    $doc = pg_image_editor_doc_svg_clean(pg_image_editor_animation_strip($doc));
    $json = json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if (!is_string($json)) {
        return 'failed';
    }

    $inline = '#data:[a-z]+\\\\?/[a-z0-9.+-]+;base64,#i';

    if (!preg_match($inline, $json)) {
        return 'too_large';
    }

    $lists = array(isset($doc->layers) ? $doc->layers : null);

    foreach ((isset($doc->scenes) && is_array($doc->scenes)) ? $doc->scenes : array() as $scene) {
        $lists[] = (is_object($scene) && isset($scene->layers)) ? $scene->layers : null;
    }

    $svg = array(isset($doc->svgDefs) ? $doc->svgDefs : '');

    foreach ($lists as $layers) {
        foreach (is_array($layers) ? $layers : array() as $layer) {
            if (is_object($layer) && isset($layer->type, $layer->markup) && ($layer->type === 'svg')) {
                $svg[] = $layer->markup;
            }
        }
    }

    foreach ($svg as $markup) {
        if (is_string($markup) && preg_match($inline, $markup)) {
            return 'svg_picture';
        }
    }

    return 'picture';
}

/**
 * The sentence for a code pg_image_editor_canvas_keep() gives as why, with
 * what helps; '' for ''.
 *
 * @param string $why
 * @return string
 */
function pg_image_editor_canvas_why_text($why)
{
    switch ((string) $why) {
        case '':
            return '';
        case 'too_large':
            return lang('The picture is saved, but its layers are not: the canvas is larger than 1 MB. Delete or simplify its largest drawings, then save again.');
        case 'svg_picture':
            return lang('The picture is saved, but its layers are not: an SVG on the canvas holds a picture. Take the picture out of the SVG and add it as a layer of its own, then save again.');
        case 'picture':
            return lang('The picture is saved, but its layers are not: a picture on the canvas could not be kept as a file. Delete it and add it again, then save again.');
        case 'no_versions':
            return lang('The picture is saved, but its layers are not: this site keeps no versions yet. Finish the software update, then save again.');
    }

    return lang('The picture is saved, but its layers are not: the version could not be written. Save again.');
}

/**
 * The sentence for the same code when the canvas was sent to a channel or
 * kept for a note: the editor has closed, so it says that the canvas opens
 * again as one flat picture and what keeps the layers of another; '' for ''.
 *
 * @param string $why
 * @return string
 */
function pg_image_editor_canvas_sent_why_text($why)
{
    switch ((string) $why) {
        case '':
            return '';
        case 'too_large':
            return lang('The picture is there, but its layers were not kept: the canvas is larger than 1 MB. It opens again as one flat picture. A canvas with fewer or simpler drawings keeps its layers.');
        case 'svg_picture':
            return lang('The picture is there, but its layers were not kept: an SVG on the canvas holds a picture. It opens again as one flat picture. A picture added as a layer of its own keeps the layers.');
        case 'picture':
            return lang('The picture is there, but its layers were not kept: a picture on the canvas could not be kept as a file. It opens again as one flat picture.');
        case 'no_versions':
            return lang('The picture is there, but its layers were not kept: this site keeps no versions yet. It opens again as one flat picture. Layers are kept once the software update is finished.');
    }

    return lang('The picture is there, but its layers were not kept: the version could not be written. It opens again as one flat picture.');
}

/**
 * The sentence for the same code when an agent or an assistant draws or
 * changes a canvas: it says only that the layers could not be kept, since
 * a new one has no picture yet and a changed one stays as it was; '' for ''.
 *
 * @param string $why
 * @return string
 */
function pg_image_editor_canvas_layers_why_text($why)
{
    switch ((string) $why) {
        case '':
            return '';
        case 'too_large':
            return lang('The layers of the canvas could not be kept: it is larger than 1 MB. Use fewer or simpler drawings.');
        case 'svg_picture':
            return lang('The layers of the canvas could not be kept: an SVG on it holds a picture as data. A picture inside an SVG has to be a file of the site.');
        case 'picture':
            return lang('The layers of the canvas could not be kept: a picture on it is not a file of the site.');
        case 'no_versions':
            return lang('The layers of the canvas could not be kept: this site keeps no versions yet. The software update has to be finished first.');
    }

    return lang('The layers of the canvas could not be kept: the version could not be written. Try again.');
}
