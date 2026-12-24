<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pictures written inside an SVG (data: addresses) that Import brings
 * into the Artifact Canvas: each one becomes a picture layer in its place,
 * the art cut around it. Which picture can be a layer is decided in one
 * place, ws_canvas_words_svg() (includes/workspace/canvas_split_words.php).
 * Nothing is written here: the pictures go back to the page, whose save
 * keeps them as files.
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
 * The picture a data: address holds, by its bytes: the type the address
 * names is often wrong (image/jpg, a JPEG called PNG). Pure.
 *
 * @param string $href
 * @return array url (written with its own type; '' for one that is no PNG,
 *               JPEG, WebP or GIF), type (its name in capitals), width, height
 */
function pg_image_editor_svg_picture_read($href)
{
    $comma = strpos($href, ',');
    $head = strtolower(substr($href, 0, ($comma === false) ? 200 : $comma));
    $body = ($comma === false) ? '' : substr($href, $comma + 1);
    $bytes = (strpos($head, ';base64') !== false) ? (string) base64_decode((string) preg_replace('/\s+/', '', rawurldecode($body))) : rawurldecode($body);
    $size = ($bytes === '') ? false : @getimagesizefromstring($bytes);
    $kinds = array(IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpeg', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif');

    if ($size && isset($kinds[$size[2]]) && ($size[0] > 0) && ($size[1] > 0)) {
        $kind = $kinds[$size[2]];

        return array('url' => 'data:image/' . $kind . ';base64,' . base64_encode($bytes), 'type' => strtoupper($kind), 'width' => (int) $size[0], 'height' => (int) $size[1]);
    }

    $mime = ($size && !empty($size['mime'])) ? strtolower($size['mime']) : preg_replace('/^data:|;.*$/s', '', $head);
    $type = preg_match('#^image/(?:x-|vnd\.)?(?:ms-)?([a-z0-9]{2,12})#', (string) $mime, $m) ? strtoupper($m[1]) : '?';

    return array('url' => '', 'type' => $type, 'width' => 0, 'height' => 0);
}

/**
 * The answer of svg_import for an SVG with pictures written in it, beside
 * its status and name; null when it holds none (the answer is then the
 * cleaned drawing alone).
 *
 *   svg       the cleaned drawing, when no picture comes out of it
 *   w, h, layers  else: its layers in drawing order, as svg_words answers
 *             them, its texts left in the art; an image layer names its
 *             picture (an index of pictures) and has no src
 *   pictures  the data: addresses, one for a picture drawn twice
 *   left      why each picture that is still in a drawing stayed there
 *   out       the types left out, one a picture
 *
 * @param string   $text  the SVG, one pg_svg_sanitize() takes
 * @param string[] $taken ids the document already holds
 * @return array|null
 */
function pg_image_editor_svg_pictures($text, $taken)
{
    if ((stripos($text, '<!DOCTYPE') !== false) || (stripos($text, '<!ENTITY') !== false)) {
        return null;
    }

    $doc = new DOMDocument();
    $errors = libxml_use_internal_errors(true);
    $loaded = $doc->loadXML($text, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($errors);

    if (!$loaded || ($doc->doctype !== null)) {
        return null;
    }

    $xlink = 'http://www.w3.org/1999/xlink';
    $files = array();
    $out = array();

    foreach (iterator_to_array($doc->getElementsByTagNameNS('http://www.w3.org/2000/svg', 'image'), false) as $image) {
        $href = trim($image->hasAttribute('href') ? $image->getAttribute('href') : $image->getAttributeNS($xlink, 'href'));

        if (strncasecmp($href, 'data:', 5) !== 0) {
            continue;
        }

        $picture = pg_image_editor_svg_picture_read($href);
        $image->removeAttributeNS($xlink, 'href');

        if ($picture['url'] === '') {
            $image->removeAttribute('href');
            $out[] = $picture['type'];
            continue;
        }

        $image->setAttribute('href', $picture['url']);
        $files += array($picture['url'] => array('id' => 0, 'url' => (string) count($files), 'width' => $picture['width'], 'height' => $picture['height']));
    }

    if (!$files && !$out) {
        return null;
    }

    $svg = (string) $doc->saveXML($doc->documentElement);
    $got = null;

    if ($files) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split_words.php');

        $got = ws_canvas_words_svg($svg, $taken, function ($href) use ($files) {
            return isset($files[$href]) ? $files[$href] : null;
        }, false);
    }

    $left = array();
    $stay = array();

    foreach ($got ? $got['report']['pictures_left'] : array() as $row) {
        if (isset($files[$row['picture']])) {
            $left[] = $row['reason'];
            $stay[$row['picture']] = true;
        }
    }

    $answer = array('left' => $left, 'out' => $out);

    if (!$got || !in_array('image', array_column($got['layers'], 'type'), true)) {
        return array('svg' => pg_svg_sanitize($svg)) + $answer;
    }

    $layers = array();
    $urls = array_keys($files);
    $sent = array();

    foreach ($got['layers'] as $layer) {
        if ($layer['type'] === 'image') {
            $sent += array($layer['src'] => count($sent));
            $layer['picture'] = $sent[$layer['src']];
            unset($layer['src'], $layer['fileId']);
        } else {
            // A picture that stays gets its pixels back; one the drawing
            // never shows does not.
            $layer['markup'] = preg_replace_callback('/ href="#[^"]*pgfile-[0-9a-f]{8}-([0-9]+)"/', function ($m) use ($got, $stay) {
                $href = isset($got['files'][(int) $m[1]]) ? $got['files'][(int) $m[1]]['href'] : '';

                return isset($stay[$href]) ? ' href="' . $href . '"' : '';
            }, $layer['markup']);

            // Groups the pictures left empty draw nothing.
            if (!preg_match('/<(?:path|rect|circle|ellipse|line|polyline|polygon|text|image|use)[\s\/>]/', $layer['markup'])) {
                continue;
            }
        }

        $layers[] = $layer;
    }

    $pictures = array_map(function ($n) use ($urls) {
        return $urls[$n];
    }, array_keys($sent));

    return array('w' => $got['w'], 'h' => $got['h'], 'layers' => $layers, 'pictures' => $pictures) + $answer;
}
