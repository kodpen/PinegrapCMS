<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A PowerPoint presentation written from pictures, without a library: one
 * slide per picture, each picture filling its slide. The Artifact Canvas
 * saves a presentation through it, a slide per scene.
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

/**
 * A slide's size in EMU for a picture of width x height pixels: a pixel is
 * 9525 EMU, scaled as a whole when a side would leave PowerPoint's limits,
 * so the slide keeps the picture's shape. Pure.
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

    return array(
        'cx' => max(1, (int) round($width * PG_PPTX_WRITE_EMU_PX * $scale)),
        'cy' => max(1, (int) round($height * PG_PPTX_WRITE_EMU_PX * $scale)),
    );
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
 * Pure.
 *
 * @param array  $size  cx, cy (pg_pptx_write_size())
 * @param array  $names each slide's name, in order
 * @param string $title the presentation's title ('' for none)
 * @return array
 */
function pg_pptx_write_parts($size, $names, $title = '')
{
    $ns = 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';
    $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
    $group = '<p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
        . '<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>';
    $cx = (int) $size['cx'];
    $cy = (int) $size['cy'];
    $parts = array();
    $count = count($names);

    $types = '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Default Extension="jpeg" ContentType="image/jpeg"/>'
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
        $name = pg_pptx_write_xml($names[$n - 1]);

        $parts['ppt/slides/slide' . $n . '.xml'] = $head . '<p:sld ' . $ns . '>'
            . '<p:cSld name="' . $name . '"><p:spTree>' . $group
            . '<p:pic><p:nvPicPr><p:cNvPr id="2" name="' . $name . '"/><p:cNvPicPr><a:picLocks noChangeAspect="1"/></p:cNvPicPr><p:nvPr/></p:nvPicPr>'
            . '<p:blipFill><a:blip r:embed="rId2"/><a:stretch><a:fillRect/></a:stretch></p:blipFill>'
            . '<p:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></p:spPr></p:pic>'
            . '</p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sld>';
        $parts['ppt/slides/_rels/slide' . $n . '.xml.rels'] = $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . $rel . 'slideLayout" Target="../slideLayouts/slideLayout1.xml"/>'
            . '<Relationship Id="rId2" Type="' . $rel . 'image" Target="../media/image' . $n . '.jpeg"/>'
            . '</Relationships>';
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
 * Writes a presentation of one slide per picture, each filling its slide.
 *
 * @param string $path   where to write it; anything there is replaced
 * @param int    $width  the pictures' width in pixels (the slide's shape)
 * @param int    $height
 * @param array  $slides each array('name' => string, 'jpeg' => a JPEG file's path), in order
 * @param string $title  the presentation's title
 * @return bool
 */
function pg_pptx_write_slides($path, $width, $height, $slides, $title = '')
{
    if (!class_exists('ZipArchive') || !is_array($slides) || !$slides) {
        return false;
    }

    $names = array();

    foreach ($slides as $slide) {
        if (!is_array($slide) || empty($slide['jpeg']) || !is_file($slide['jpeg'])) {
            return false;
        }

        $names[] = isset($slide['name']) ? (string) $slide['name'] : '';
    }

    $zip = new ZipArchive();

    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return false;
    }

    foreach (pg_pptx_write_parts(pg_pptx_write_size($width, $height), $names, $title) as $part => $xml) {
        $zip->addFromString($part, $xml);
    }

    foreach (array_values($slides) as $index => $slide) {
        $zip->addFile($slide['jpeg'], 'ppt/media/image' . ($index + 1) . '.jpeg');
    }

    return $zip->close() && is_file($path);
}
