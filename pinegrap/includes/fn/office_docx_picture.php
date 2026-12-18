<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A picture put into a Word document after a paragraph, as a paragraph of
 * its own, in the file itself (the file window and a channel's preview
 * send it with a save's paragraphs, through pg_office_docx_save()).
 *
 * A PNG, JPEG or GIF goes into the package as a part of its own under
 * word/media, named by a relationship of the main part, its extension given
 * a content type when the package has none for it, and is drawn inline at
 * its own size (its pixels at 96 per inch), made smaller to the width and
 * height of the text where it is larger. A JPEG's EXIF orientation (a phone
 * photo) turns the drawing, so it stands as the preview shows it. A picture
 * the preview would not show (over
 * PG_OFFICE_MAX_IMAGE, or the document's pictures together over
 * PG_OFFICE_MAX_IMAGES) is refused.
 *
 * A paragraph whose only drawings are plain pictures may be deleted like a
 * paragraph of text; a text box, a chart, a shape, a legacy (VML) picture
 * or an embedded object keeps its paragraph.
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
 * The widest or tallest picture taken, in pixels.
 */
define('PG_OFFICE_DOCX_PICTURE_MAX_SIDE', 20000);

/**
 * The longest description (alternative text) a picture keeps, in characters.
 */
define('PG_OFFICE_DOCX_PICTURE_MAX_NAME', 255);

/**
 * English Metric Units in a pixel at 96 per inch, and in a twip.
 */
define('PG_OFFICE_DOCX_PICTURE_EMU_PIXEL', 9525);
define('PG_OFFICE_DOCX_PICTURE_EMU_TWIP', 635);

/**
 * The kinds of picture taken: extension of the part => [content type, getimagesize() type].
 *
 * @return array
 */
function pg_office_docx_picture_kinds()
{
    return array(
        'png'  => array('image/png', IMAGETYPE_PNG),
        'jpeg' => array('image/jpeg', IMAGETYPE_JPEG),
        'gif'  => array('image/gif', IMAGETYPE_GIF),
    );
}

/**
 * The kind of a picture by its first bytes; '' when it is none taken.
 *
 * @param string $bytes
 * @return string png, jpeg, gif or ''
 */
function pg_office_docx_picture_sniff($bytes)
{
    if (strncmp($bytes, "\x89PNG\r\n\x1a\n", 8) === 0) {
        return 'png';
    }

    if (strncmp($bytes, "\xFF\xD8\xFF", 3) === 0) {
        return 'jpeg';
    }

    if ((strncmp($bytes, 'GIF87a', 6) === 0) || (strncmp($bytes, 'GIF89a', 6) === 0)) {
        return 'gif';
    }

    return '';
}

/**
 * A picture asked by a save, checked: [data => the picture's bytes in
 * base64, name => its description, optional].
 *
 * @param mixed $picture
 * @return array|string bytes, kind (png, jpeg, gif), width, height (pixels as stored), name, turn (EXIF orientation); or the refusal's code
 */
function pg_office_docx_picture_request($picture)
{
    if (!is_array($picture) || !isset($picture['data']) || !is_string($picture['data'])) {
        return 'none';
    }

    // Base64 is a third larger than what it holds; its white space (line
    // breaks) is not counted, though a text far over the limit is not read.
    $most = (int) ceil(PG_OFFICE_MAX_IMAGE * 4 / 3) + 4;

    if (strlen($picture['data']) > 2 * $most) {
        return 'picture_large';
    }

    $data = preg_replace('/\s+/', '', $picture['data']);

    if (strlen((string) $data) > $most) {
        return 'picture_large';
    }

    $bytes = base64_decode((string) $data, true);

    if (($bytes === false) || ($bytes === '')) {
        return 'picture_type';
    }

    if (strlen($bytes) > PG_OFFICE_MAX_IMAGE) {
        return 'picture_large';
    }

    $kind = pg_office_docx_picture_sniff($bytes);
    $kinds = pg_office_docx_picture_kinds();
    $size = ($kind !== '') ? @getimagesizefromstring($bytes) : false;

    if (($size === false) || ((int) $size[2] !== $kinds[$kind][1])) {
        return 'picture_type';
    }

    $width = (int) $size[0];
    $height = (int) $size[1];

    if (($width < 1) || ($height < 1) || ($width > PG_OFFICE_DOCX_PICTURE_MAX_SIDE) || ($height > PG_OFFICE_DOCX_PICTURE_MAX_SIDE)) {
        return 'picture_type';
    }

    // A photo stored on its side with an EXIF orientation is shown upright
    // by browsers; Word and LibreOffice draw the stored pixels, so the
    // drawing is turned instead (pg_office_docx_picture_paragraph()).
    $turn = ($kind === 'jpeg') ? pg_office_docx_picture_turn($bytes) : 1;
    $name = '';

    if (isset($picture['name'])) {
        if (!is_string($picture['name'])) {
            return 'none';
        }

        $name = pg_office_xlsx_clean_text($picture['name']);

        if ($name === null) {
            return 'text';
        }

        $name = mb_substr(trim(preg_replace('/\s+/u', ' ', $name)), 0, PG_OFFICE_DOCX_PICTURE_MAX_NAME, 'UTF-8');
    }

    return array('bytes' => $bytes, 'kind' => $kind, 'width' => $width, 'height' => $height, 'name' => $name, 'turn' => $turn);
}

/**
 * A JPEG's EXIF orientation, read from its own bytes as browsers read it:
 * 1 to 8, 1 when it has none or it cannot be read.
 *
 * @param string $bytes
 * @return int
 */
function pg_office_docx_picture_turn($bytes)
{
    $file = @tempnam(sys_get_temp_dir(), 'pg_docx_picture_');

    if (!is_string($file) || ($file === '')) {
        return 1;
    }

    $turn = (@file_put_contents($file, $bytes) === strlen($bytes)) ? pg_image_jpeg_exif_orientation($file) : 1;
    @unlink($file);

    return (($turn >= 1) && ($turn <= 8)) ? $turn : 1;
}

/**
 * What a save putting pictures in works with: the media parts' names taken,
 * the size of the pictures the document holds, the next drawing id.
 *
 * @param ZipArchive  $zip
 * @param DOMDocument $document the main part
 * @return array strict, exact (pg_office_docx_picture_exact_lines()), names (lower case => true), size, id, parts (part name => bytes), shared (digest => relationship id)
 */
function pg_office_docx_picture_context($zip, $document)
{
    $names = array();
    $size = 0;
    $media = array('png', 'jpg', 'jpeg', 'gif', 'bmp', 'webp');
    $stories = array();

    for ($index = 0; $index < $zip->numFiles; $index++) {
        $stat = $zip->statIndex($index);

        if ($stat === false) {
            continue;
        }

        $name = strtolower((string) $stat['name']);
        $names[$name] = true;

        // Headers, footers, notes and comments draw in the same id space.
        if (preg_match('#^word/(header\d*|footer\d*|footnotes|endnotes|comments)\.xml$#', $name)) {
            $stories[] = (string) $stat['name'];
        }

        // The pictures the preview shows count against its limit together.
        if ((strpos($name, 'word/media/') === 0) && in_array(pathinfo($name, PATHINFO_EXTENSION), $media, true)) {
            $size += (int) $stat['size'];
        }
    }

    // A drawing's id is unique in the whole document, its headers, footers,
    // notes and comments too: Word reports a clash as unreadable content.
    $id = 0;

    foreach ($document->getElementsByTagNameNS('*', 'docPr') as $properties) {
        $id = max($id, (int) $properties->getAttribute('id'));
    }

    foreach ($stories as $story) {
        $xml = pg_zip_entry_contents($zip, $story, PG_OFFICE_EDIT_MAX_DOCUMENT, $unread);

        if (is_string($xml) && preg_match_all('#<(?:[A-Za-z_][\w.-]*:)?docPr\b[^>]*?\sid\s*=\s*["\'](\d+)["\']#', $xml, $found)) {
            $id = max($id, (int) max(array_map('intval', $found[1])));
        }
    }

    return array(
        'strict' => ($document->documentElement->namespaceURI === 'http://purl.oclc.org/ooxml/wordprocessingml/main'),
        'exact' => pg_office_docx_picture_exact_lines(pg_office_xml($zip, 'word/styles.xml', $status)),
        'names' => $names,
        'size' => $size,
        'id' => $id,
        'parts' => array(),
        'shared' => array(),
    );
}

/**
 * Whether a paragraph of the default paragraph style is set to an exact line
 * height (its own, a style it is based on, or the document's defaults): an
 * inline picture in such a paragraph is cut to that height in Word. A rule
 * not written is single lines, which a picture grows.
 *
 * @param DOMDocument|null $styles word/styles.xml
 * @return bool
 */
function pg_office_docx_picture_exact_lines($styles)
{
    if (!($styles instanceof DOMDocument) || ($styles->documentElement === null)) {
        return false;
    }

    $rule = function ($holder) {
        $properties = ($holder !== null) ? pg_office_docx_child($holder, 'pPr') : null;
        $spacing = ($properties !== null) ? pg_office_docx_child($properties, 'spacing') : null;

        return ($spacing !== null) ? pg_office_attr($spacing, 'lineRule') : '';
    };
    $by_id = array();
    $style = null;

    foreach ($styles->documentElement->childNodes as $child) {
        if (!($child instanceof DOMElement) || ($child->localName !== 'style') || (pg_office_attr($child, 'type') !== 'paragraph')) {
            continue;
        }

        $by_id[pg_office_attr($child, 'styleId')] = $child;

        if (($style === null) && in_array(strtolower(pg_office_attr($child, 'default')), array('1', 'true', 'on'), true)) {
            $style = $child;
        }
    }

    // The style, then the ones it is based on, then the defaults: the first
    // rule written counts.
    for ($depth = 0; ($style !== null) && ($depth < 20); $depth++) {
        if ($rule($style) !== '') {
            return ($rule($style) === 'exact');
        }

        $based = pg_office_docx_child($style, 'basedOn');
        $style = (($based !== null) && isset($by_id[pg_office_attr($based, 'val')])) ? $by_id[pg_office_attr($based, 'val')] : null;
    }

    $defaults = pg_office_docx_child($styles->documentElement, 'docDefaults');
    $paragraph = ($defaults !== null) ? pg_office_docx_child($defaults, 'pPrDefault') : null;

    return ($rule($paragraph) === 'exact');
}

/**
 * The namespaces a picture is written in, in a transitional and in a strict
 * document.
 *
 * @param bool $strict
 * @return array wp, a, pic, r, uri (the graphic's kind), type (the relationship's)
 */
function pg_office_docx_picture_namespaces($strict)
{
    if ($strict) {
        return array(
            'wp' => 'http://purl.oclc.org/ooxml/drawingml/wordprocessingDrawing',
            'a' => 'http://purl.oclc.org/ooxml/drawingml/main',
            'pic' => 'http://purl.oclc.org/ooxml/drawingml/picture',
            'r' => pg_office_docx_link_namespace(true),
            'uri' => 'http://purl.oclc.org/ooxml/drawingml/picture',
            'type' => 'http://purl.oclc.org/ooxml/officeDocument/relationships/image',
        );
    }

    return array(
        'wp' => 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing',
        'a' => 'http://schemas.openxmlformats.org/drawingml/2006/main',
        'pic' => 'http://schemas.openxmlformats.org/drawingml/2006/picture',
        'r' => pg_office_docx_link_namespace(false),
        'uri' => 'http://schemas.openxmlformats.org/drawingml/2006/picture',
        'type' => 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/image',
    );
}

/**
 * The relationship a picture is written with: its part put among the ones
 * the save writes, under word/media with a name no entry has. The same
 * picture asked twice in a save is one part.
 *
 * @param array $context pg_office_docx_picture_context()
 * @param array $links   pg_office_docx_link_context(): the relationship goes there
 * @param array $picture pg_office_docx_picture_request()
 * @return string the relationship's id
 */
function pg_office_docx_picture_rel(&$context, &$links, $picture)
{
    $digest = sha1($picture['bytes']);

    if (isset($context['shared'][$digest])) {
        return $context['shared'][$digest];
    }

    $number = 1;

    while (isset($context['names']['word/media/image' . $number . '.' . $picture['kind']])) {
        $number++;
    }

    $part = 'word/media/image' . $number . '.' . $picture['kind'];
    $context['names'][$part] = true;
    $context['parts'][$part] = $picture['bytes'];

    // Listed with the links' so the relationships part is written once; a
    // link's address always has a scheme, so no link takes this one.
    $id = pg_office_docx_rel_add($links, pg_office_docx_picture_namespaces($context['strict'])['type'], substr($part, strlen('word/')));
    $context['shared'][$digest] = $id;

    return $id;
}

/**
 * How tall the text is where a picture goes after a paragraph, in twips:
 * the page's height less its top and bottom margins in the paragraph's
 * section (a cell's too). An inline picture taller than that is cut at the
 * page's foot in Word and LibreOffice alike.
 *
 * @param DOMElement $paragraph
 * @return int
 */
function pg_office_docx_picture_text_height($paragraph)
{
    $section = pg_office_docx_paragraph_section($paragraph);
    $size = ($section !== null) ? pg_office_docx_child($section, 'pgSz') : null;
    $margins = ($section !== null) ? pg_office_docx_child($section, 'pgMar') : null;
    $height = (($size !== null) && (pg_office_attr($size, 'h') !== '')) ? (int) pg_office_attr($size, 'h') : 16838;

    // A negative margin lets the text run under a header or footer; the
    // page keeps the same room either way.
    foreach (array('top', 'bottom') as $side) {
        $height -= (($margins !== null) && (pg_office_attr($margins, $side) !== '')) ? abs((int) pg_office_attr($margins, $side)) : 1440;
    }

    return ($height > 1000) ? $height : 13958;
}

/**
 * The size a picture is drawn at, in EMU: its pixels at 96 per inch, made
 * smaller (keeping its shape) to the given width, then to the given height.
 *
 * @param int $width   pixels, as shown
 * @param int $height  pixels, as shown
 * @param int $widest  twips
 * @param int $tallest twips; 0 for no limit
 * @return int[] width, height
 */
function pg_office_docx_picture_extent($width, $height, $widest, $tallest = 0)
{
    $cx = $width * PG_OFFICE_DOCX_PICTURE_EMU_PIXEL;
    $cy = $height * PG_OFFICE_DOCX_PICTURE_EMU_PIXEL;
    $own = array($cx, $cy);
    $most = max(1, $widest) * PG_OFFICE_DOCX_PICTURE_EMU_TWIP;

    if ($cx > $most) {
        $cy = max(1, (int) round($cy * $most / $cx));
        $cx = $most;
    }

    $most = $tallest * PG_OFFICE_DOCX_PICTURE_EMU_TWIP;

    if (($tallest > 0) && ($cy > $most)) {
        $cx = max(1, (int) round($own[0] * $most / $own[1]));
        $cy = $most;
    }

    return array($cx, $cy);
}

/**
 * How a picture's EXIF orientation is drawn: the drawing's turn (in
 * 60,000ths of a degree, clockwise) and mirror, the mirror applied first.
 *
 * @param int $turn 1 to 8
 * @return array rot, flipH, flipV
 */
function pg_office_docx_picture_turn_xfrm($turn)
{
    $all = array(
        2 => array(0, true, false),
        3 => array(10800000, false, false),
        4 => array(0, false, true),
        5 => array(16200000, true, false),
        6 => array(5400000, false, false),
        7 => array(5400000, true, false),
        8 => array(16200000, false, false),
    );

    return isset($all[$turn]) ? $all[$turn] : array(0, false, false);
}

/**
 * A paragraph holding a picture inline, as Word writes one; the namespaces
 * the drawing needs are declared on the paragraph.
 *
 * @param DOMElement $near   an element of the main part
 * @param string     $align  the paragraph's alignment (jc), '' for none
 * @param string     $rel_id the picture part's relationship
 * @param int        $id     the drawing's id in the document
 * @param int[]      $extent width, height in EMU, as shown on the page
 * @param string     $name   the picture's description
 * @param bool       $strict
 * @param bool       $bidi   right to left
 * @param bool       $single single lines, over an exact line height the paragraph would take
 * @param int        $turn   the picture's EXIF orientation, 1 to 8
 * @return DOMElement not yet placed
 */
function pg_office_docx_picture_paragraph($near, $align, $rel_id, $id, $extent, $name, $strict, $bidi = false, $single = false, $turn = 1)
{
    $ns = pg_office_docx_picture_namespaces($strict);
    $text = function ($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    };
    $title = 'Picture ' . (int) $id;
    $alt = ($name !== '') ? ' descr="' . $text($name) . '"' : '';
    // A drawing turned a quarter keeps its own (stored) size and gives the
    // line the shown one through its effect extent, as Word writes a
    // turned picture.
    list($rot, $flip_h, $flip_v) = pg_office_docx_picture_turn_xfrm($turn);
    $own = ($turn >= 5) ? array((int) $extent[1], (int) $extent[0]) : array((int) $extent[0], (int) $extent[1]);
    $side = intdiv((int) $extent[0] - $own[0], 2);
    $top = intdiv((int) $extent[1] - $own[1], 2);
    $effect = 'l="' . $side . '" t="' . $top . '" r="' . ((int) $extent[0] - $own[0] - $side) . '" b="' . ((int) $extent[1] - $own[1] - $top) . '"';
    $size = 'cx="' . $own[0] . '" cy="' . $own[1] . '"';
    $xfrm = (($rot !== 0) ? ' rot="' . $rot . '"' : '') . ($flip_h ? ' flipH="1"' : '') . ($flip_v ? ' flipV="1"' : '');

    // In CT_PPr order: bidi, spacing, jc.
    $properties = ($bidi ? '<w:bidi/>' : '') . ($single ? '<w:spacing w:line="240" w:lineRule="auto"/>' : '')
        . (($align !== '') ? '<w:jc w:val="' . $text($align) . '"/>' : '');
    $xml = '<w:p xmlns:w="' . $text($near->namespaceURI) . '" xmlns:wp="' . $ns['wp'] . '" xmlns:a="' . $ns['a'] . '" xmlns:pic="' . $ns['pic'] . '" xmlns:r="' . $ns['r'] . '">'
        . (($properties !== '') ? '<w:pPr>' . $properties . '</w:pPr>' : '')
        . '<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0">'
        . '<wp:extent ' . $size . '/><wp:effectExtent ' . $effect . '/>'
        . '<wp:docPr id="' . (int) $id . '" name="' . $title . '"' . $alt . '/>'
        . '<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
        . '<a:graphic><a:graphicData uri="' . $ns['uri'] . '"><pic:pic>'
        . '<pic:nvPicPr><pic:cNvPr id="0" name="' . $title . '"' . $alt . '/><pic:cNvPicPr/></pic:nvPicPr>'
        . '<pic:blipFill><a:blip r:embed="' . $text($rel_id) . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
        . '<pic:spPr><a:xfrm' . $xfrm . '><a:off x="0" y="0"/><a:ext ' . $size . '/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
        . '</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';

    $fragment = new DOMDocument('1.0', 'UTF-8');
    $fragment->loadXML($xml, LIBXML_NONET);

    return $near->ownerDocument->importNode($fragment->documentElement, true);
}

/**
 * Puts a picture in after a paragraph (or what was added after it) as a
 * paragraph of its own, which takes only the alignment of the paragraph it
 * follows: a heading's or a list's look is not a picture's.
 *
 * @param DOMElement $anchor  the paragraph it goes after
 * @param DOMElement $after   the node it is placed after (the anchor, or what was added after it)
 * @param array      $picture pg_office_docx_picture_request()
 * @param array      $context pg_office_docx_picture_context()
 * @param array      $links   pg_office_docx_link_context()
 * @return DOMElement|string the new paragraph, or the refusal's code
 */
function pg_office_docx_picture_add($anchor, $after, $picture, &$context, &$links)
{
    // The preview counts a picture each time it is drawn: the same picture
    // again is the same part but takes its room again.
    if ($context['size'] + strlen($picture['bytes']) > PG_OFFICE_MAX_IMAGES) {
        return 'picture_room';
    }

    $context['size'] += strlen($picture['bytes']);

    $rel_id = pg_office_docx_picture_rel($context, $links, $picture);
    $context['id']++;

    $properties = pg_office_docx_child($anchor, 'pPr');
    $align = ($properties !== null) ? pg_office_docx_child($properties, 'jc') : null;
    $align = ($align !== null) ? pg_office_attr($align, 'val') : '';

    // A right-to-left paragraph starts at the right; the picture stands
    // where it does.
    $bidi = ($properties !== null) ? pg_office_docx_child($properties, 'bidi') : null;
    $bidi = ($bidi !== null) && !in_array(strtolower(pg_office_attr($bidi, 'val')), array('0', 'false', 'off'), true);
    // Sized as it is shown: a photo turned a quarter by its orientation
    // swaps its sides.
    $turn = isset($picture['turn']) ? (int) $picture['turn'] : 1;
    $shown = ($turn >= 5) ? array($picture['height'], $picture['width']) : array($picture['width'], $picture['height']);
    $extent = pg_office_docx_picture_extent($shown[0], $shown[1], pg_office_docx_table_text_width($anchor), pg_office_docx_picture_text_height($anchor));
    $paragraph = pg_office_docx_picture_paragraph($anchor, $align, $rel_id, $context['id'], $extent, $picture['name'], $context['strict'], $bidi, !empty($context['exact']), $turn);
    $after->parentNode->insertBefore($paragraph, $after->nextSibling);

    return $paragraph;
}

/**
 * The parts a save putting pictures in writes beside the main part and its
 * relationships: each picture, and the content types when an extension
 * had none. Null when the content types cannot be read.
 *
 * @param ZipArchive  $zip
 * @param array       $context pg_office_docx_picture_context()
 * @param string|null $types   the content types as the save already changed them (a part a paragraph's kind added); null to read the package's
 * @return array|null part name => its bytes
 */
function pg_office_docx_picture_parts($zip, $context, $types = null)
{
    if (empty($context['parts'])) {
        return array();
    }

    $xml = ($types !== null) ? $types : pg_zip_entry_contents($zip, '[Content_Types].xml', PG_OFFICE_EDIT_MAX_DOCUMENT, $unread);

    if (($xml === null) || (stripos($xml, '<!DOCTYPE') !== false)) {
        return null;
    }

    $types = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $loaded = $types->loadXML($xml, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    if (!$loaded || ($types->documentElement === null) || ($types->documentElement->localName !== 'Types')) {
        return null;
    }

    $root = $types->documentElement;
    $defaults = array();

    foreach ($root->childNodes as $child) {
        if (($child instanceof DOMElement) && ($child->localName === 'Default')) {
            $defaults[strtolower($child->getAttribute('Extension'))] = strtolower($child->getAttribute('ContentType'));
        }
    }

    $kinds = pg_office_docx_picture_kinds();
    $changed = false;

    foreach (array_keys($context['parts']) as $part) {
        $extension = pathinfo($part, PATHINFO_EXTENSION);
        $type = $kinds[$extension][0];

        if (!isset($defaults[$extension])) {
            // Defaults come before overrides, as Word writes them.
            $default = $types->createElementNS((string) $root->namespaceURI, 'Default');
            $default->setAttribute('Extension', $extension);
            $default->setAttribute('ContentType', $type);
            $first = null;

            foreach ($root->childNodes as $child) {
                if (($child instanceof DOMElement) && ($child->localName === 'Override')) {
                    $first = $child;
                    break;
                }
            }

            $root->insertBefore($default, $first);
            $defaults[$extension] = $type;
            $changed = true;
        } elseif ($defaults[$extension] !== $type) {
            // An extension given another type keeps it; this part says its own.
            $override = $types->createElementNS((string) $root->namespaceURI, 'Override');
            $override->setAttribute('PartName', '/' . $part);
            $override->setAttribute('ContentType', $type);
            $root->appendChild($override);
            $changed = true;
        }
    }

    $parts = $context['parts'];

    if ($changed) {
        $xml = $types->saveXML();

        if (!is_string($xml)) {
            return null;
        }

        $parts['[Content_Types].xml'] = $xml;
    }

    return $parts;
}

/**
 * Whether a drawing is a plain picture: an inline or anchored picture and
 * nothing else (no text box, chart, shape or group).
 *
 * @param DOMElement $drawing w:drawing
 * @return bool
 */
function pg_office_docx_picture_plain($drawing)
{
    $graphics = $drawing->getElementsByTagNameNS('*', 'graphicData');

    if ($graphics->length !== 1) {
        return false;
    }

    $count = 0;

    foreach ($graphics->item(0)->childNodes as $child) {
        if (!($child instanceof DOMElement)) {
            continue;
        }

        if ($child->localName !== 'pic') {
            return false;
        }

        $count++;
    }

    return ($count === 1) && ($drawing->getElementsByTagNameNS('*', 'txbxContent')->length === 0);
}

/**
 * The plain picture drawings of a paragraph, each directly in a run; null
 * when it holds a drawing of another kind, a legacy picture or an embedded
 * object, or a drawing outside a run.
 *
 * @param DOMElement $paragraph
 * @return DOMElement[]|null
 */
function pg_office_docx_picture_drawings($paragraph)
{
    foreach (array('pict', 'object') as $local) {
        if ($paragraph->getElementsByTagNameNS('*', $local)->length > 0) {
            return null;
        }
    }

    $drawings = array();

    foreach ($paragraph->getElementsByTagNameNS('*', 'drawing') as $drawing) {
        $run = $drawing->parentNode;

        if (!($run instanceof DOMElement) || ($run->localName !== 'r') || !pg_office_docx_picture_plain($drawing)) {
            return null;
        }

        $drawings[] = $drawing;
    }

    return $drawings;
}

/**
 * Why a paragraph keeps its content, its plain pictures set aside: the lock
 * pg_office_docx_paragraph_edit() gives the paragraph without them. It is
 * looked at on a copy, so the document is not touched.
 *
 * @param DOMElement   $paragraph
 * @param DOMElement[] $drawings  pg_office_docx_picture_drawings()
 * @return string '' when nothing else keeps it
 */
function pg_office_docx_picture_lock($paragraph, $drawings)
{
    if (empty($drawings)) {
        return pg_office_docx_paragraph_edit($paragraph)['lock'];
    }

    // Where it stands (a content control, a text box, a merged cell).
    $lock = pg_office_docx_place_lock($paragraph);

    if ($lock !== '') {
        return $lock;
    }

    $copy = $paragraph->cloneNode(true);

    foreach (iterator_to_array($copy->getElementsByTagNameNS('*', 'drawing')) as $drawing) {
        $drawing->parentNode->removeChild($drawing);
    }

    return pg_office_docx_paragraph_edit($copy)['lock'];
}
