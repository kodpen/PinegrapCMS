<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A PowerPoint presentation written without a library: a slide per scene of
 * the Artifact Canvas, either one picture filling the slide or, for a plain
 * scene, PowerPoint's own boxes (text boxes, pictures, rectangles and
 * ellipses) in the scene's layer order.
 *
 * A .pptx is a zip of XML parts. The writer builds the few parts PowerPoint,
 * Keynote, Google Slides and LibreOffice need - the presentation, one slide
 * master with a blank layout, a theme, the slides and their JPEG pictures.
 * Reading a presentation is the business of includes/fn/office.php and
 * includes/fn/office_pptx_design.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// English Metric Units in one CSS pixel (96 per inch, 914400 EMU an inch).
define('PG_PPTX_WRITE_EMU_PX', 9525);
// PowerPoint's limits on a slide's side: 1 inch to 56 inches.
define('PG_PPTX_WRITE_SIDE_MIN', 914400);
define('PG_PPTX_WRITE_SIDE_MAX', 51206400);
// The most boxes a plain slide takes, and the most letters a text box.
define('PG_PPTX_WRITE_MAX_BOXES', 500);
define('PG_PPTX_WRITE_MAX_TEXT', 20000);
// A run's letter spacing in hundredths of a point (ST_TextPoint).
define('PG_PPTX_WRITE_SPC_MAX', 400000);
// An outline's widest in EMU, 1584 points (ST_LineWidth).
define('PG_PPTX_WRITE_LINE_MAX', 20116800);

/**
 * A slide's size in EMU for a picture of width x height pixels: a pixel is
 * 9525 EMU, scaled as a whole when a side would leave PowerPoint's limits,
 * so the slide keeps the picture's shape. A board longer than 56:1 cannot
 * keep it: each side is then held inside the limits on its own
 * (pg_pptx_write_size_kept() tells). Pure.
 *
 * @param int $width
 * @param int $height
 * @return array cx, cy
 */
function pg_pptx_write_size($width, $height)
{
    $width = max(1, (int) $width);
    $height = max(1, (int) $height);
    $scale = 1.0;
    $long = max($width, $height) * PG_PPTX_WRITE_EMU_PX;
    $short = min($width, $height) * PG_PPTX_WRITE_EMU_PX;

    if ($long > PG_PPTX_WRITE_SIDE_MAX) {
        $scale = PG_PPTX_WRITE_SIDE_MAX / $long;
    } elseif ($short < PG_PPTX_WRITE_SIDE_MIN) {
        // Raised to the shortest side, but never past the longest.
        $scale = min(PG_PPTX_WRITE_SIDE_MIN / $short, PG_PPTX_WRITE_SIDE_MAX / $long);
    }

    // ST_SlideSizeCoordinate: PowerPoint repairs a file with a side
    // outside it.
    return array(
        'cx' => (int) min(PG_PPTX_WRITE_SIDE_MAX, max(PG_PPTX_WRITE_SIDE_MIN, round($width * PG_PPTX_WRITE_EMU_PX * $scale))),
        'cy' => (int) min(PG_PPTX_WRITE_SIDE_MAX, max(PG_PPTX_WRITE_SIDE_MIN, round($height * PG_PPTX_WRITE_EMU_PX * $scale))),
    );
}

// Whether a slide of pg_pptx_write_size() keeps the board's shape (within
// a hundredth), so boxes placed by the board's pixels land where they were
// drawn. Pure.
function pg_pptx_write_size_kept($size, $width, $height)
{
    $width = max(1, (int) $width);
    $height = max(1, (int) $height);

    return abs(($size['cx'] / $width) / ($size['cy'] / $height) - 1) < 0.01;
}

// Text for an XML attribute or element. Pure.
function pg_pptx_write_xml($value)
{
    // Characters XML 1.0 refuses are dropped.
    $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value);

    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/**
 * The parts of the presentation, as path => XML, without the pictures.
 * A slide is its name (one picture filling it, ppt/media/imageN.jpeg) or
 * array(name, boxes) with boxes of pg_pptx_write_boxes_clean() at the
 * board's width (its pictures pg_pptx_write_box_media()). Pure.
 *
 * @param array  $size   cx, cy (pg_pptx_write_size())
 * @param array  $slides each slide, in order
 * @param string $title  the presentation's title ('' for none)
 * @param int    $width  the board's width in pixels (boxes' scale)
 * @return array
 */
function pg_pptx_write_parts($size, $slides, $title = '', $width = 0)
{
    $ns = 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';
    $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
    $group = '<p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
        . '<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>';
    $cx = (int) $size['cx'];
    $cy = (int) $size['cy'];
    $parts = array();
    $slides = array_values($slides);
    $count = count($slides);
    // EMU in one of the board's pixels, the slide's size over the board's.
    $emu = ($width > 0) ? $cx / $width : PG_PPTX_WRITE_EMU_PX;

    $types = '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Default Extension="jpeg" ContentType="image/jpeg"/>'
        . '<Default Extension="png" ContentType="image/png"/>'
        . '<Override PartName="/ppt/presentation.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml"/>'
        . '<Override PartName="/ppt/presProps.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.presProps+xml"/>'
        . '<Override PartName="/ppt/slideMasters/slideMaster1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideMaster+xml"/>'
        . '<Override PartName="/ppt/slideLayouts/slideLayout1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideLayout+xml"/>'
        . '<Override PartName="/ppt/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>'
        . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
        . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>';

    for ($n = 1; $n <= $count; $n++) {
        $types .= '<Override PartName="/ppt/slides/slide' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slide+xml"/>';
    }

    $parts['[Content_Types].xml'] = $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' . $types . '</Types>';

    $parts['_rels/.rels'] = $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="' . $rel . 'officeDocument" Target="ppt/presentation.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
        . '<Relationship Id="rId3" Type="' . $rel . 'extended-properties" Target="docProps/app.xml"/>'
        . '</Relationships>';

    $parts['docProps/core.xml'] = $head . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        . '<dc:title>' . pg_pptx_write_xml($title) . '</dc:title>'
        . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\TH:i:s\Z') . '</dcterms:modified>'
        . '</cp:coreProperties>';

    $parts['docProps/app.xml'] = $head . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties">'
        . '<Application>Pinegrap</Application><Slides>' . $count . '</Slides></Properties>';

    // The presentation: the master (rId1), the theme (rId2), the
    // properties (rId3), then the slides from rId4 in their order.
    $list = '';
    $rels = '<Relationship Id="rId1" Type="' . $rel . 'slideMaster" Target="slideMasters/slideMaster1.xml"/>'
        . '<Relationship Id="rId2" Type="' . $rel . 'theme" Target="theme/theme1.xml"/>'
        . '<Relationship Id="rId3" Type="' . $rel . 'presProps" Target="presProps.xml"/>';

    for ($n = 1; $n <= $count; $n++) {
        $list .= '<p:sldId id="' . (255 + $n) . '" r:id="rId' . (3 + $n) . '"/>';
        $rels .= '<Relationship Id="rId' . (3 + $n) . '" Type="' . $rel . 'slide" Target="slides/slide' . $n . '.xml"/>';
    }

    $parts['ppt/presentation.xml'] = $head . '<p:presentation ' . $ns . ' saveSubsetFonts="1">'
        . '<p:sldMasterIdLst><p:sldMasterId id="2147483648" r:id="rId1"/></p:sldMasterIdLst>'
        . '<p:sldIdLst>' . $list . '</p:sldIdLst>'
        . '<p:sldSz cx="' . $cx . '" cy="' . $cy . '"/><p:notesSz cx="6858000" cy="9144000"/>'
        . '</p:presentation>';
    $parts['ppt/_rels/presentation.xml.rels'] = $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>';
    $parts['ppt/presProps.xml'] = $head . '<p:presentationPr ' . $ns . '/>';

    $parts['ppt/slideMasters/slideMaster1.xml'] = $head . '<p:sldMaster ' . $ns . '>'
        . '<p:cSld><p:bg><p:bgRef idx="1001"><a:schemeClr val="bg1"/></p:bgRef></p:bg><p:spTree>' . $group . '</p:spTree></p:cSld>'
        . '<p:clrMap bg1="lt1" tx1="dk1" bg2="lt2" tx2="dk2" accent1="accent1" accent2="accent2" accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6" hlink="hlink" folHlink="folHlink"/>'
        . '<p:sldLayoutIdLst><p:sldLayoutId id="2147483649" r:id="rId1"/></p:sldLayoutIdLst>'
        . '</p:sldMaster>';
    $parts['ppt/slideMasters/_rels/slideMaster1.xml.rels'] = $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="' . $rel . 'slideLayout" Target="../slideLayouts/slideLayout1.xml"/>'
        . '<Relationship Id="rId2" Type="' . $rel . 'theme" Target="../theme/theme1.xml"/>'
        . '</Relationships>';

    $parts['ppt/slideLayouts/slideLayout1.xml'] = $head . '<p:sldLayout ' . $ns . ' type="blank" preserve="1">'
        . '<p:cSld name="Blank"><p:spTree>' . $group . '</p:spTree></p:cSld>'
        . '<p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sldLayout>';
    $parts['ppt/slideLayouts/_rels/slideLayout1.xml.rels'] = $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="' . $rel . 'slideMaster" Target="../slideMasters/slideMaster1.xml"/>'
        . '</Relationships>';

    $parts['ppt/theme/theme1.xml'] = $head . pg_pptx_write_theme();

    for ($n = 1; $n <= $count; $n++) {
        $slide = is_array($slides[$n - 1]) ? $slides[$n - 1] : array('name' => $slides[$n - 1]);
        $name = pg_pptx_write_xml(isset($slide['name']) ? $slide['name'] : '');
        $links = '<Relationship Id="rId1" Type="' . $rel . 'slideLayout" Target="../slideLayouts/slideLayout1.xml"/>';

        if (!empty($slide['boxes'])) {
            $drawn = pg_pptx_write_boxes_xml($slide['boxes'], $emu, $n);
            $background = '<p:bg><p:bgPr><a:solidFill><a:srgbClr val="' . substr($slide['boxes']['background'], 1) . '"/></a:solidFill><a:effectLst/></p:bgPr></p:bg>';
            $tree = $drawn['tree'];

            foreach ($drawn['media'] as $id => $target) {
                $links .= '<Relationship Id="' . $id . '" Type="' . $rel . 'image" Target="../media/' . $target . '"/>';
            }
        } else {
            $background = '';
            $tree = '<p:pic><p:nvPicPr><p:cNvPr id="2" name="' . $name . '"/><p:cNvPicPr><a:picLocks noChangeAspect="1"/></p:cNvPicPr><p:nvPr/></p:nvPicPr>'
                . '<p:blipFill><a:blip r:embed="rId2"/><a:stretch><a:fillRect/></a:stretch></p:blipFill>'
                . '<p:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></p:spPr></p:pic>';
            $links .= '<Relationship Id="rId2" Type="' . $rel . 'image" Target="../media/image' . $n . '.jpeg"/>';
        }

        $parts['ppt/slides/slide' . $n . '.xml'] = $head . '<p:sld ' . $ns . '>'
            . '<p:cSld name="' . $name . '">' . $background . '<p:spTree>' . $group . $tree
            . '</p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sld>';
        $parts['ppt/slides/_rels/slide' . $n . '.xml.rels'] = $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $links . '</Relationships>';
    }

    return $parts;
}

// The theme every slide sits on: Office's colours and Calibri, the three
// fills, lines and effects a theme must list. Pure.
function pg_pptx_write_theme()
{
    $colours = array('dk1' => '<a:sysClr val="windowText" lastClr="000000"/>', 'lt1' => '<a:sysClr val="window" lastClr="FFFFFF"/>',
        'dk2' => '<a:srgbClr val="44546A"/>', 'lt2' => '<a:srgbClr val="E7E6E6"/>', 'accent1' => '<a:srgbClr val="4472C4"/>',
        'accent2' => '<a:srgbClr val="ED7D31"/>', 'accent3' => '<a:srgbClr val="A5A5A5"/>', 'accent4' => '<a:srgbClr val="FFC000"/>',
        'accent5' => '<a:srgbClr val="5B9BD5"/>', 'accent6' => '<a:srgbClr val="70AD47"/>', 'hlink' => '<a:srgbClr val="0563C1"/>',
        'folHlink' => '<a:srgbClr val="954F72"/>');
    $scheme = '';

    foreach ($colours as $key => $colour) {
        $scheme .= '<a:' . $key . '>' . $colour . '</a:' . $key . '>';
    }

    $fill = '<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>';
    $line = '<a:ln w="9525"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:ln>';
    $effect = '<a:effectStyle><a:effectLst/></a:effectStyle>';
    $font = '<a:latin typeface="Calibri"/><a:ea typeface=""/><a:cs typeface=""/>';

    return '<a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="Office Theme"><a:themeElements>'
        . '<a:clrScheme name="Office">' . $scheme . '</a:clrScheme>'
        . '<a:fontScheme name="Office"><a:majorFont>' . $font . '</a:majorFont><a:minorFont>' . $font . '</a:minorFont></a:fontScheme>'
        . '<a:fmtScheme name="Office"><a:fillStyleLst>' . $fill . $fill . $fill . '</a:fillStyleLst>'
        . '<a:lnStyleLst>' . $line . $line . $line . '</a:lnStyleLst>'
        . '<a:effectStyleLst>' . $effect . $effect . $effect . '</a:effectStyleLst>'
        . '<a:bgFillStyleLst>' . $fill . $fill . $fill . '</a:bgFillStyleLst></a:fmtScheme>'
        . '</a:themeElements><a:objectDefaults/><a:extraClrSchemeLst/></a:theme>';
}

/**
 * Writes a presentation of a slide per scene: one picture filling the
 * slide, or a plain scene's boxes when the slide has them (its pictures on
 * the disk), else its picture.
 *
 * @param string $path   where to write it; anything there is replaced
 * @param int    $width  the board's width in pixels (the slide's shape)
 * @param int    $height
 * @param array  $slides each array('name' => string, 'jpeg' => a JPEG
 *                       file's path, 'boxes' => pg_pptx_write_boxes_clean()
 *                       with each picture's 'file' and 'ext'), in order
 * @param string $title  the presentation's title
 * @return bool
 */
function pg_pptx_write_slides($path, $width, $height, $slides, $title = '')
{
    if (!class_exists('ZipArchive') || !is_array($slides) || !$slides) {
        return false;
    }

    $parts = array();
    $media = array();
    $size = pg_pptx_write_size($width, $height);
    // A slide that could not keep the board's shape takes each scene as its
    // picture, stretched to it: boxes would sit away from where they were
    // drawn.
    $kept = pg_pptx_write_size_kept($size, $width, $height);

    foreach (array_values($slides) as $index => $slide) {
        if (!is_array($slide)) {
            return false;
        }

        $name = isset($slide['name']) ? (string) $slide['name'] : '';
        $boxes = $kept ? pg_pptx_write_boxes_on_disk(isset($slide['boxes']) ? $slide['boxes'] : null) : null;

        if ($boxes) {
            $parts[] = array('name' => $name, 'boxes' => $boxes);
            $k = 0;

            foreach ($boxes['items'] as $item) {
                if ($item['kind'] === 'picture') {
                    $media[pg_pptx_write_box_media($index + 1, ++$k, $item['ext'])] = $item['file'];
                }
            }

            continue;
        }

        if (empty($slide['jpeg']) || !is_file($slide['jpeg'])) {
            return false;
        }

        $parts[] = $name;
        $media['image' . ($index + 1) . '.jpeg'] = $slide['jpeg'];
    }

    $zip = new ZipArchive();

    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return false;
    }

    foreach (pg_pptx_write_parts($size, $parts, $title, $width) as $part => $xml) {
        $zip->addFromString($part, $xml);
    }

    foreach ($media as $target => $file) {
        $zip->addFile($file, 'ppt/media/' . $target);
    }

    return $zip->close() && is_file($path);
}

// A plain slide's boxes when every picture's file is on the disk as the
// kind it names; null otherwise (the slide is then its picture).
function pg_pptx_write_boxes_on_disk($boxes)
{
    if (!is_array($boxes) || empty($boxes['items']) || !isset($boxes['background'])) {
        return null;
    }

    foreach ($boxes['items'] as $item) {
        if ($item['kind'] !== 'picture') {
            continue;
        }

        $size = (!empty($item['file']) && is_file($item['file'])) ? @getimagesize($item['file']) : false;
        $type = (isset($item['ext']) && ($item['ext'] === 'png')) ? IMAGETYPE_PNG : IMAGETYPE_JPEG;

        if (!$size || ((int) $size[2] !== $type)) {
            return null;
        }
    }

    return $boxes;
}

// The media part of plain slide n's k-th picture. Pure.
function pg_pptx_write_box_media($n, $k, $ext)
{
    return 'slide' . (int) $n . '-' . (int) $k . '.' . (($ext === 'png') ? 'png' : 'jpeg');
}

// A number from the browser, finite and within [min, max]; null otherwise.
// Pure.
function pg_pptx_write_number($value, $min, $max)
{
    if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
        return null;
    }

    $value = (float) $value;

    return (is_finite($value) && ($value >= $min) && ($value <= $max)) ? $value : null;
}

// A #rrggbb colour in lower case, '' for none when allowed; null otherwise.
// Pure.
function pg_pptx_write_colour($value, $none = false)
{
    if ($none && (($value === '') || ($value === null))) {
        return '';
    }

    return (is_string($value) && preg_match('/^#[0-9a-f]{6}$/i', $value)) ? strtolower($value) : null;
}

/**
 * A plain scene's boxes as the browser sent them, checked: the board's
 * background and the boxes in layer order, each text, picture, rect or
 * ellipse with its box in the board's pixels. Anything out of place
 * refuses the whole scene (false), which then stays one picture: never half
 * of a scene as boxes. A picture keeps its data: address for the caller.
 * Pure.
 *
 * @param mixed $boxes  background, items
 * @param int   $width  the board's
 * @param int   $height
 * @return array|false background, items
 */
function pg_pptx_write_boxes_clean($boxes, $width, $height)
{
    $boxes = is_object($boxes) ? json_decode(json_encode($boxes), true) : $boxes;

    if (!is_array($boxes) || !isset($boxes['items']) || !is_array($boxes['items']) || !$boxes['items']
        || (count($boxes['items']) > PG_PPTX_WRITE_MAX_BOXES)) {
        return false;
    }

    $background = pg_pptx_write_colour(isset($boxes['background']) ? $boxes['background'] : null);
    $far = 10 * max((int) $width, (int) $height, 1);
    $items = array();

    if ($background === null) {
        return false;
    }

    foreach ($boxes['items'] as $item) {
        if (!is_array($item) || !isset($item['kind'], $item['x'], $item['y'], $item['w'], $item['h'])) {
            return false;
        }

        $box = array(
            'kind'    => (string) $item['kind'],
            'x'       => pg_pptx_write_number($item['x'], -$far, $far),
            'y'       => pg_pptx_write_number($item['y'], -$far, $far),
            'w'       => pg_pptx_write_number($item['w'], 0.01, $far),
            'h'       => pg_pptx_write_number($item['h'], 0.01, $far),
            'opacity' => pg_pptx_write_number(isset($item['opacity']) ? $item['opacity'] : 1, 0, 1),
        );

        if (in_array(null, $box, true)) {
            return false;
        }

        if ($box['kind'] === 'text') {
            $font = isset($item['font']) ? trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9 _\-.]/', '', (string) $item['font']))) : '';
            $box += array(
                'text'       => (isset($item['text']) && is_string($item['text']) && (mb_strlen($item['text']) <= PG_PPTX_WRITE_MAX_TEXT)) ? str_replace("\r", '', $item['text']) : null,
                'font'       => ($font !== '') ? mb_substr($font, 0, 60) : null,
                'size'       => pg_pptx_write_number(isset($item['size']) ? $item['size'] : null, 1, 4000),
                'bold'       => !empty($item['bold']),
                'italic'     => !empty($item['italic']),
                'align'      => (isset($item['align']) && in_array($item['align'], array('left', 'center', 'right'), true)) ? $item['align'] : null,
                'lineHeight' => pg_pptx_write_number(isset($item['lineHeight']) ? $item['lineHeight'] : 1.2, 0.5, 3),
                'spacing'    => pg_pptx_write_number(isset($item['spacing']) ? $item['spacing'] : 0, -1, 2),
                'color'      => pg_pptx_write_colour(isset($item['color']) ? $item['color'] : null),
            );
        } elseif ($box['kind'] === 'picture') {
            $data = isset($item['data']) ? $item['data'] : '';
            $box['data'] = (is_string($data) && preg_match('#^data:image/(png|jpeg);base64,#', substr($data, 0, 32))) ? $data : null;
        } elseif (($box['kind'] === 'rect') || ($box['kind'] === 'ellipse')) {
            $box += array(
                'fill'      => pg_pptx_write_colour(isset($item['fill']) ? $item['fill'] : '', true),
                'fillAlpha' => pg_pptx_write_number(isset($item['fillAlpha']) ? $item['fillAlpha'] : 1, 0, 1),
                'line'      => pg_pptx_write_colour(isset($item['line']) ? $item['line'] : '', true),
                'lineWidth' => pg_pptx_write_number(isset($item['lineWidth']) ? $item['lineWidth'] : 0, 0, $far),
                'radius'    => pg_pptx_write_number(isset($item['radius']) ? $item['radius'] : 0, 0, $far),
            );
        } else {
            return false;
        }

        if (in_array(null, $box, true)) {
            return false;
        }

        $items[] = $box;
    }

    return array('background' => $background, 'items' => $items);
}

// An EMU length from board pixels. Pure.
function pg_pptx_write_emu($px, $emu)
{
    return (int) round($px * $emu);
}

// A colour fill with its alpha (0-1) when not whole. Pure.
function pg_pptx_write_fill($colour, $alpha)
{
    $amount = (int) round($alpha * 100000);

    return '<a:solidFill><a:srgbClr val="' . strtoupper(substr($colour, 1)) . '"'
        . (($amount < 100000) ? '><a:alpha val="' . $amount . '"/></a:srgbClr>' : '/>') . '</a:solidFill>';
}

/**
 * A plain slide's shape tree: each box as PowerPoint's own, in order (the
 * first under the rest): a text box of one paragraph per line, without
 * insets, wrap or autofit, its first run's font by family name only; a
 * picture stretched to its box; a rect (roundRect with a radius) or an
 * ellipse with its fill and outline. Pure.
 *
 * @param array $boxes pg_pptx_write_boxes_clean()
 * @param float $emu   EMU in a board pixel
 * @param int   $n     the slide's number (its pictures' media names)
 * @return array tree (XML), media (relationship id => media name)
 */
function pg_pptx_write_boxes_xml($boxes, $emu, $n)
{
    $tree = '';
    $media = array();
    $id = 1;
    $picture = 0;
    $aligns = array('left' => 'l', 'center' => 'ctr', 'right' => 'r');

    foreach ($boxes['items'] as $item) {
        $id++;
        $place = '<a:xfrm><a:off x="' . pg_pptx_write_emu($item['x'], $emu) . '" y="' . pg_pptx_write_emu($item['y'], $emu) . '"/>'
            . '<a:ext cx="' . max(1, pg_pptx_write_emu($item['w'], $emu)) . '" cy="' . max(1, pg_pptx_write_emu($item['h'], $emu)) . '"/></a:xfrm>';

        if ($item['kind'] === 'text') {
            // Points from px (96 a inch, 72 points), in hundredths.
            $sz = (int) min(400000, max(100, round($item['size'] * $emu / 12700 * 100)));
            $face = pg_pptx_write_xml($item['font']);
            // Letter spacing in em times the size, held in ST_TextPoint: a
            // wide spacing on a very large text would pass it.
            $spc = (int) max(-PG_PPTX_WRITE_SPC_MAX, min(PG_PPTX_WRITE_SPC_MAX, round($item['spacing'] * $sz)));
            $run = '<a:rPr lang="en-US" sz="' . $sz . '" b="' . ($item['bold'] ? 1 : 0) . '" i="' . ($item['italic'] ? 1 : 0) . '"'
                . ($spc ? ' spc="' . $spc . '"' : '') . ' dirty="0">'
                . pg_pptx_write_fill($item['color'], $item['opacity'])
                . '<a:latin typeface="' . $face . '"/><a:ea typeface="' . $face . '"/><a:cs typeface="' . $face . '"/></a:rPr>';
            // PowerPoint's single spacing is 1.2 times the size.
            $props = '<a:pPr algn="' . $aligns[$item['align']] . '"><a:lnSpc><a:spcPct val="' . (int) round($item['lineHeight'] / 1.2 * 100000) . '"/></a:lnSpc></a:pPr>';
            $body = '';

            foreach (explode("\n", $item['text']) as $line) {
                $body .= '<a:p>' . $props . (($line !== '') ? '<a:r>' . $run . '<a:t>' . pg_pptx_write_xml($line) . '</a:t></a:r>' : '')
                    . str_replace('<a:rPr ', '<a:endParaRPr ', str_replace('</a:rPr>', '</a:endParaRPr>', $run)) . '</a:p>';
            }

            $tree .= '<p:sp><p:nvSpPr><p:cNvPr id="' . $id . '" name="Text ' . $id . '"/><p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr>'
                . '<p:spPr>' . $place . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/></p:spPr>'
                . '<p:txBody><a:bodyPr wrap="none" lIns="0" tIns="0" rIns="0" bIns="0" rtlCol="0" anchor="t"><a:noAutofit/></a:bodyPr><a:lstStyle/>'
                . $body . '</p:txBody></p:sp>';
        } elseif ($item['kind'] === 'picture') {
            $rid = 'rId' . (++$picture + 1);
            $media[$rid] = pg_pptx_write_box_media($n, $picture, isset($item['ext']) ? $item['ext'] : 'jpeg');
            $amount = (int) round($item['opacity'] * 100000);

            $tree .= '<p:pic><p:nvPicPr><p:cNvPr id="' . $id . '" name="Picture ' . $id . '"/><p:cNvPicPr><a:picLocks noChangeAspect="1"/></p:cNvPicPr><p:nvPr/></p:nvPicPr>'
                . '<p:blipFill><a:blip r:embed="' . $rid . '"' . (($amount < 100000) ? '><a:alphaModFix amt="' . $amount . '"/></a:blip>' : '/>')
                . '<a:stretch><a:fillRect/></a:stretch></p:blipFill>'
                . '<p:spPr>' . $place . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></p:spPr></p:pic>';
        } else {
            $short = min($item['w'], $item['h']);
            $geometry = '<a:prstGeom prst="ellipse"><a:avLst/></a:prstGeom>';

            if ($item['kind'] === 'rect') {
                $geometry = ($item['radius'] > 0) && ($short > 0)
                    ? '<a:prstGeom prst="roundRect"><a:avLst><a:gd name="adj" fmla="val ' . (int) round(min(0.5, $item['radius'] / $short) * 100000) . '"/></a:avLst></a:prstGeom>'
                    : '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>';
            }

            $fill = ($item['fill'] !== '') ? pg_pptx_write_fill($item['fill'], $item['fillAlpha'] * $item['opacity']) : '<a:noFill/>';
            $line = (($item['line'] !== '') && ($item['lineWidth'] > 0))
                ? '<a:ln w="' . max(1, min(PG_PPTX_WRITE_LINE_MAX, pg_pptx_write_emu($item['lineWidth'], $emu))) . '">' . pg_pptx_write_fill($item['line'], $item['opacity']) . '<a:round/></a:ln>'
                : '<a:ln><a:noFill/></a:ln>';

            $tree .= '<p:sp><p:nvSpPr><p:cNvPr id="' . $id . '" name="Shape ' . $id . '"/><p:cNvSpPr/><p:nvPr/></p:nvSpPr>'
                . '<p:spPr>' . $place . $geometry . $fill . $line . '</p:spPr></p:sp>';
        }
    }

    return array('tree' => $tree, 'media' => $media);
}
