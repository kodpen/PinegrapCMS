<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the pictures of what the Site keeper puts on the site, as its
 * second check reads them. A picture's words are read by visitors as an
 * article's are, so the check is given every one of them as it stands, with
 * the alternative text and the file's name. A picture that may hold words
 * nobody can read out of it as text waits for a person.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_reading.php');

/**
 * Every word a document's layers draw, as it stands, whether a translation has
 * use of it or not. An icon is given by its name, an emoji as itself. Pure but
 * for the icons' map.
 *
 * @param array $doc the document as arrays
 * @return string[]
 */
function ws_keeper_picture_words($doc)
{
    $out = array();

    foreach (ws_keeper_picture_layers($doc) as $layer) {
        $type = $layer['type'] ?? '';
        $text = ($type === 'text') ? ($layer['text'] ?? '') : (($type === 'sticker') ? ($layer['label'] ?? '')
            : (($type === 'glyph') ? ws_keeper_picture_glyph($layer) : (($type === 'svg') ? ws_keeper_picture_tabler($layer) : '')));

        if (is_scalar($text) && (trim((string) $text) !== '')) {
            $out[] = (string) $text;
        }
    }

    return array_values(array_unique($out));
}

/**
 * The layers of a document that are not hidden. Pure.
 *
 * @param mixed $doc
 * @return array[]
 */
function ws_keeper_picture_layers($doc)
{
    return array_values(array_filter((is_array($doc) && is_array($doc['layers'] ?? null)) ? $doc['layers'] : array(), function ($layer) {
        return is_array($layer) && empty($layer['hidden']);
    }));
}

/**
 * What an icon layer shows, in words; '' for one that is not known.
 *
 * @param array $layer
 * @return string
 */
function ws_keeper_picture_glyph($layer)
{
    static $names = null;
    $code = $layer['code'] ?? null;

    if (!is_int($code) || ($code <= 0)) {
        return '';
    }

    if (($layer['set'] ?? '') === 'emoji') {
        return html_entity_decode('&#' . $code . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    if ($names === null) {
        $map = json_decode((string) @file_get_contents(PG_FUNCTIONS_DIR . '/assets/fonts/bootstrap-icons/bootstrap-icons.json'), true);
        $names = is_array($map) ? array_flip(array_filter($map, 'is_int')) : array();
    }

    return ((($layer['set'] ?? '') === 'bi') && isset($names[$code])) ? 'icon: ' . $names[$code] : '';
}

/**
 * What a Tabler icon's layer shows, in words; '' for one whose drawing is not
 * the icon's own.
 *
 * @param array $layer
 * @return string
 */
function ws_keeper_picture_tabler($layer)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_tabler.php');

    $m = ws_canvas_tabler_is($layer) ? ws_keeper_reading('match', '/^<path d="([^"]*)"/', $layer['markup'], $read) : array();

    if (!$m) {
        return '';
    }

    $own = ws_canvas_tabler_icons()[$layer['tabler']] ?? '';

    return (($own !== '') && ($m[1] === htmlspecialchars((string) $own, ENT_COMPAT, 'UTF-8'))) ? 'icon: ' . $layer['tabler'] : '';
}

/**
 * The addresses of the pictures laid in a drawing, whatever part of it holds
 * them. Pure.
 *
 * @param mixed $doc
 * @return array
 */
function ws_keeper_picture_srcs($doc)
{
    $out = array();
    $doc = (array) $doc;
    array_walk_recursive($doc, function ($value, $key) use (&$out) {
        if (($key === 'src') && ($value !== '') && ($value !== null)) {
            $out[] = $value;
        }
    });

    return array_values(array_unique($out, SORT_REGULAR));
}

/**
 * May a drawing hold words that cannot be read out of it as text: a picture
 * laid in it that the site does not stand behind, a layer of a kind this does
 * not know, a line drawn freely, or art with a text or a picture in it?
 * Closed by default. Pure but for the icons' maps.
 *
 * @param mixed         $doc    the document as arrays, null for a picture without one
 * @param callable|null $stands whether the site stands behind the picture at an address
 * @return bool
 */
function ws_keeper_picture_unread($doc, $stands = null)
{
    if (!is_array($doc) || !is_array($doc['layers'] ?? null) || !empty($doc['source'])) {
        return true;
    }

    foreach (ws_keeper_picture_srcs($doc) as $src) {
        if (!$stands || !is_string($src) || !$stands($src)) {
            return true;
        }
    }

    if (!ws_keeper_picture_art_plain($doc['svgDefs'] ?? '')) {
        return true;
    }

    // Under a clipping mask, hidden or not, its group is seen in its shape.
    foreach ($doc['layers'] as $layer) {
        if (is_array($layer) && !empty($layer['clipMask'])) {
            return true;
        }
    }

    // A free line (pen, path) can draw anything, so it is not among them.
    $plain = array('text', 'sticker', 'rect', 'ellipse', 'line', 'arrow', 'triangle', 'polygon', 'star', 'bubble');

    foreach (ws_keeper_picture_layers($doc) as $layer) {
        $type = $layer['type'] ?? '';

        if ($type === 'svg') {
            $known = is_string($layer['markup'] ?? null) && ((ws_keeper_picture_tabler($layer) !== '') || ws_keeper_picture_art_plain($layer['markup']));
        } elseif ($type === 'image') {
            $known = is_string($layer['src'] ?? null) && ($layer['src'] !== '');
        } else {
            $known = ($type === 'glyph') ? (ws_keeper_picture_glyph($layer) !== '') : in_array($type, $plain, true);
        }

        if (!$known) {
            return true;
        }
    }

    return false;
}

/**
 * Does a piece of SVG hold plain shapes alone: no text, no picture and no
 * line drawn freely? Pure.
 *
 * @param mixed $markup
 * @return bool false for one that cannot be parsed
 */
function ws_keeper_picture_art_plain($markup)
{
    if (!is_string($markup)) {
        return $markup === null;
    }

    if (trim($markup) === '') {
        return true;
    }

    $shapes = array('svg', 'g', 'defs', 'symbol', 'title', 'desc', 'metadata', 'rect', 'circle', 'ellipse', 'line',
        'linearGradient', 'radialGradient', 'stop', 'clipPath', 'mask', 'pattern', 'marker', 'use', 'style', 'filter');
    $dom = new DOMDocument('1.0', 'UTF-8');
    $errors = libxml_use_internal_errors(true);
    // Inside a root of its own a prolog or a document type is no XML.
    $loaded = $dom->loadXML('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">' . $markup . '</svg>', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($errors);

    foreach ($loaded ? $dom->getElementsByTagName('*') : array() as $node) {
        $name = (string) $node->localName;

        if (!in_array($name, $shapes, true) && ((strncmp($name, 'fe', 2) !== 0) || ($name === 'feImage'))) {
            return false;
        }

        foreach ($node->attributes as $attribute) {
            if (($attribute->localName === 'href') && (strncmp(trim($attribute->value), '#', 1) !== 0)) {
                return false;
            }

            if (ws_keeper_picture_brings($attribute->value)) {
                return false;
            }
        }

        if (($name === 'style') && (ws_keeper_picture_brings($node->textContent) || (stripos($node->textContent, '@import') !== false))) {
            return false;
        }
    }

    return (bool) $loaded;
}

/** Does a style bring something in from outside its drawing, draw a free line, or hide in an escape whether it does? One not read to its end may. Pure. */
function ws_keeper_picture_brings($text)
{
    return ws_keeper_reading('match', '/url\(\s*["\']?\s*(?!["\'#\s])|\b(path|polygon|shape)\(|\\\\/i', $text, $read) || !$read;
}

/**
 * A picture of a change as the check is given it. A photo's author is a
 * stranger's words, written by the site and never shown to an assistant.
 * Pure but for the icons' map.
 *
 * @param array      $one ws_keeper_pictures_of()'s entry
 * @param array|null $doc  its document as arrays
 * @param array[]    $laid ws_keeper_picture_laid_in()
 * @return array as drawn, each language, file name, alternative text, pictures laid in it; what is empty is left out
 */
function ws_keeper_picture_given($one, $doc, $laid = array())
{
    if (array_key_exists('stood', $one)) {
        return $one['stood'] ? ws_keeper_picture_said($one['stood']) : array();
    }

    // Only the words a job looked for stand for a photo; its own title, too, is a stranger's.
    $strange = isset($one['photo']) && empty($one['apart']);

    return array_filter(array('as drawn' => ws_keeper_picture_words($doc)) + array_map('array_values', array_filter((array) ($one['words_in'] ?? array()), 'is_array')) + array(
        'file name' => array_filter(array((string) ($one['name'] ?? '')), 'strlen'),
        'alternative text' => array_filter(array($strange ? '' : trim((string) ($one['alt'] ?? ''))), 'strlen'),
        'pictures laid in it' => $laid,
    ));
}

/**
 * Does a picture of a job wait for a person, its words unread? A photo and a
 * picture taken from a source are let through by what let them in, a file of
 * the site by the site standing behind it.
 *
 * @param array         $one
 * @param array|null    $doc
 * @param callable|null $stands see ws_keeper_picture_unread()
 * @return bool
 */
function ws_keeper_picture_waits($one, $doc, $stands = null)
{
    if (array_key_exists('stood', $one)) {
        return !$one['stood'];
    }

    return !isset($one['photo']) && empty($one['from']) && ws_keeper_picture_unread($doc, $stands);
}

/**
 * The file at an address in a drawing, when the site itself stands behind it:
 * its logo, a photo of its pages, any file every visitor could open before
 * the run began and that was not touched since. A form's upload is somebody
 * else's, and a file the run made or fetched is its own; neither counts.
 *
 * @param string|int $src the file's address, or its id
 * @param array      $one the config's entry, with ws_keeper_pictures_of()'s began and own
 * @return array|null files row
 */
function ws_keeper_picture_stood($src, $one)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_languages.php');
    $began = (int) ($one['began'] ?? 0);
    $id = ($began > 0) ? (is_int($src) ? $src : (int) ws_assist_pl_io('file', $src)) : 0;
    $file = (($id > 0) && !in_array($id, (array) ($one['own'] ?? array()), true))
        ? db_item("SELECT id, name, folder, timestamp, attachment, description FROM files WHERE id = '" . $id . "'") : null;

    if (!$file || !empty($file['attachment']) || ((int) $file['timestamp'] <= 0) || ((int) $file['timestamp'] >= $began) || !ws_assist_pl_io('open', $id)) {
        return null;
    }

    // A folder opened since the run began did not stand open before it.
    $folder = (int) $file['folder'];
    $seen = array();

    while (($folder > 0) && !isset($seen[$folder])) {
        $seen[$folder] = 1;
        $row = db_item("SELECT folder_parent, folder_timestamp FROM folder WHERE folder_id = '" . $folder . "'");

        if (!$row || ((int) $row['folder_timestamp'] >= $began)) {
            return null;
        }

        $folder = (int) $row['folder_parent'];
    }

    return $file;
}

/**
 * The names and descriptions of the pictures laid in a drawing that the site
 * stands behind. The description of a photo with its credit names its author,
 * a stranger, and is left out.
 *
 * @param array      $one
 * @param array|null $doc
 * @return array[] each: file name, alternative text
 */
function ws_keeper_picture_laid_in($one, $doc)
{
    $out = array();

    foreach (ws_keeper_picture_srcs($doc) as $src) {
        $file = is_string($src) ? ws_keeper_picture_stood($src, $one) : null;

        if ($file) {
            $out[] = array_map('current', ws_keeper_picture_said($file));
        }
    }

    return $out;
}

/**
 * A file of the site in words: its name and its description.
 *
 * @param array $file ws_keeper_picture_stood()
 * @return array file name, alternative text, each a list of one; what is empty is left out
 */
function ws_keeper_picture_said($file)
{
    $said = trim((string) $file['description']);

    return array_filter(array(
        'file name' => array_filter(array((string) $file['name']), 'strlen'),
        'alternative text' => array_filter(array(ws_keeper_picture_credited($said) ? '' : $said), 'strlen'),
    ));
}

/** Does a file's description hold a photo's credit (ws_canvas_photo_credit_line())? Pure. */
function ws_keeper_picture_credited($text)
{
    return (strpos((string) $text, ' · ') !== false) || (stripos((string) $text, 'unsplash') !== false) || (stripos((string) $text, 'openverse') !== false);
}

/** The document a file was drawn from, as arrays; null for none. */
function ws_keeper_picture_doc($file_id)
{
    $doc = ((int) $file_id > 0) ? ws_canvas_open_doc((int) $file_id) : null;

    return $doc ? json_decode(json_encode($doc), true) : null;
}

/**
 * What one value of a picture field puts. Closed by default: a form not known
 * here is null, which waits. Pure.
 *
 * @param mixed $one   an id, or array(id or file, name, canvas, tags)
 * @param bool  $names whether a text is a file's name, as in a list of pictures
 * @return array none (nothing put, or the job's own by its id), or one: int, string or null
 */
function ws_keeper_picture_form($one, $names = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');

    if (is_array($one)) {
        if (!empty($one['canvas']) || ($one && !array_key_exists('id', $one) && !array_key_exists('file', $one))) {
            return ((array_keys($one) === array('canvas')) && !$one['canvas']) ? array() : array(null);
        }

        // Tags without a file show an address.
        $id = $one['file'] ?? ($one['id'] ?? 0);
        $one = (!$id && !empty($one['tags'])) ? 'tags' : $id;
        $names = false;
    }

    if (in_array($one, array(null, '', 0, '0', false, array()), true) || ws_assist_picture_is($one)) {
        return array();
    }

    if (is_int($one) || (is_string($one) && ctype_digit($one) && (strlen($one) <= 10) && !$names)) {
        return array(((int) $one > 0) ? (int) $one : null);
    }

    return array(($names && is_string($one)) ? $one : null);
}

/**
 * The files of the site a change's fields put somewhere by their own number
 * or name: a record's upload fields, a page's share picture, a product's and
 * its variants' pictures, and the pictures written into a text. What is taken
 * off is not among them, nor what the text showed before. Pure.
 *
 * @param mixed  $value the fields, or a part of them
 * @param string $name  the field the part belongs to
 * @return array each: int (files.id), string (files.name), array(src) for an address, or null for what is no file of the site: a canvas, a film, a frame
 */
function ws_keeper_pictures_named($value, $name = '')
{
    $out = array();

    if (!is_array($value)) {
        return $out;
    }

    // One item of the change: what stood there before is not put.
    if (is_string($value['name'] ?? null) && array_key_exists('to', $value)) {
        return array_merge(ws_keeper_pictures_named(array($value['name'] => $value['to'])), ws_keeper_pictures_written($value['to'], $value['from'] ?? null));
    }

    // The answers of a record go by its form's own field names.
    if ($name === 'answers') {
        return $out;
    }

    foreach ($value as $key => $part) {
        $key = is_string($key) ? $key : '';

        if (in_array($key, array('files', 'images', 'pictures'), true)) {
            foreach (is_array($part) ? $part : array($part) as $one) {
                $out = array_merge($out, ws_keeper_picture_form($one, $key === 'images'));
            }
        } elseif (in_array($key, array('share_image', 'picture', 'canvas'), true)) {
            $out = array_merge($out, ws_keeper_picture_form(($key === 'canvas') ? array('canvas' => $part) : $part));
        } else {
            $out = array_merge($out, ws_keeper_pictures_named($part, $key));
        }
    }

    return $out;
}

/**
 * The address of an img tag, its attributes read one by one from the start as
 * a browser reads them. Closed: a tag of another shape, two addresses or an
 * address with a sign that two readers may take differently is null, and so
 * is one not read to its end. Pure.
 *
 * @param string $tag
 * @return string|null
 */
function ws_keeper_picture_tag_src($tag)
{
    // Taken whole, never split at a second look: "/a/b=c" is one value.
    $space = '[\t\n\f\r \/]';
    $attribute = $space . '++([a-z][a-z0-9:_-]*+)(?:[\t\n\f\r ]*+=[\t\n\f\r ]*+("[^"]*+"|\'[^\']*+\'|[^\s\x0b"\'=<>`]++))?+(?=[\t\n\f\r \/>])';

    $read = true;

    if (!ws_keeper_reading('match', '/^<img(?:' . $attribute . ')*+' . $space . '*+>$/iD', $tag, $read)) {
        return null;
    }

    $src = array();

    foreach (ws_keeper_reading('all', '/\G' . $attribute . '/i', substr((string) $tag, 4), $read) as $one) {
        if (strtolower($one[1]) === 'src') {
            $src[] = trim($one[2] ?? '', '"\'');
        }
    }

    if (count($src) !== 1) {
        return null;
    }

    $address = trim(html_entity_decode($src[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $path = ws_keeper_reading('replace', '/&[a-z0-9#]+;/i', strtok($src[0] . '?', '?'), $read, '');
    $odd = ws_keeper_reading('match', '/[\x00-\x20\x7f"\'<>`\\\\]/', $address, $read);

    return (!$read || ($address === '') || $odd || (strpos($path, '&') !== false)) ? null : $address;
}

/**
 * The pictures the texts of a value show by their markup. Closed by default:
 * a tag that shows something else than one picture at one address is null, and
 * so is a text whose tags were not all read. Pure.
 *
 * @param mixed $to
 * @param mixed $from the value before: a tag that stood in it is left out
 * @return array each: array(src), or null
 */
function ws_keeper_pictures_written($to, $from = null)
{
    $read = true;
    $tags = function ($value) use (&$read) {
        $text = '';
        $value = array($value);
        array_walk_recursive($value, function ($part) use (&$text) {
            $text .= (is_string($part) && (strpos($part, '<') !== false)) ? $part . "\n" : '';
        });

        return array_unique(array_column(ws_keeper_reading('all', '/<[a-z][^>]*(?:>|$)/i', $text, $read), 0));
    };
    $out = array();
    $put = $tags($to);

    if (!$read) {
        return array(null);
    }

    // Where the value before was not read, every tag counts as new.
    foreach (array_diff($put, $tags($from)) as $tag) {
        $read = true;
        // A browser reads a style after its character references, one without its semicolon too.
        $plain = html_entity_decode($tag, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $brings = ws_keeper_reading('match', '/srcset|\burl\s*\(|image-set|\bbackground\s*=|\\\\|&#/i', $plain, $read);
        $img = ws_keeper_reading('match', '/^<img\b/i', $tag, $read);
        $shows = ws_keeper_reading('match', '/^<(?:picture|source|image|svg|video|audio|iframe|frame|object|embed|canvas|input|style|link|base|meta|script)\b/i', $tag, $read);

        if ($img && $read) {
            $src = $brings ? null : ws_keeper_picture_tag_src($tag);
            $out[] = ($src === null) ? null : array('src' => $src);
        } elseif ($brings || $shows || !$read) {
            $out[] = null;
        }
    }

    return $out;
}

/**
 * The pictures a change's fields name, by id: those the job made, the photos
 * it chose, and by its name each file of the site.
 *
 * @param int   $job_id
 * @param mixed $fields
 * @return array id => the config's entry, with began (when the run began) and own (the files it made or fetched); a file of the site has stood instead, its row or null
 */
function ws_keeper_pictures_of($job_id, $fields)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
    $ids = array();
    $fields = (array) $fields;
    array_walk_recursive($fields, function ($value) use (&$ids) {
        if (ws_assist_picture_is($value)) {
            $ids[$value] = 1;
        }
    });

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_languages.php');
    $named = ws_keeper_pictures_named($fields);

    if ((!$ids && !$named) || ((int) $job_id <= 0)) {
        return array();
    }

    $all = ws_assist_picture_list((int) $job_id);
    $own = array();

    $made = array();

    foreach ($all as $id => $one) {
        $mine = array((int) ($one['file_id'] ?? 0), (int) ($one['put']['id'] ?? 0));
        $made += array_fill_keys(array_filter($mine), $id);
        $own = array_merge($own, $mine, array_map('intval', array_values((array) ($one['put']['beside'] ?? array()))));
    }

    $run = array('began' => (int) db_value("SELECT created_at FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'"), 'own' => array_values(array_filter($own)));

    $files = array();

    foreach ($named as $at => $file) {
        $id = is_array($file) ? (int) ws_assist_pl_io('file', $file['src'])
            : (is_string($file) ? (int) db_value("SELECT id FROM files WHERE name = '" . e($file) . "' LIMIT 1") : (int) $file);

        // The job's own by its file is the one its id names.
        if (isset($made[$id])) {
            $ids[$made[$id]] = 1;
            continue;
        }

        $stood = ($id > 0) ? ws_keeper_picture_stood($id, $run) : null;
        $files[$stood ? (string) $stood['name'] : 'file ' . $at] = array('stood' => $stood);
    }

    return array_map(function ($one) use ($run) {
        return $run + $one;
    }, array_intersect_key($all, $ids)) + $files;
}

/**
 * The pictures that changes applied before laid on the record or the page a
 * publication puts on the site: they are shown with it.
 *
 * @param array $change ws_ai_changes row
 * @return array file name => the config's entry, its file_id the public file
 */
function ws_keeper_pictures_laid($change)
{
    $kinds = array('form' => array('record_new', 'form'), 'page_publish' => array('page_new', 'page'))[(string) $change['record_type']] ?? array();
    $id = (int) $change['record_id'];
    $out = array();

    if (!$kinds || ($id <= 0) || (((string) $change['record_type'] === 'form') && !in_array('complete', ws_assist_change_fields($change), true))) {
        return $out;
    }

    foreach ((array) db_items("SELECT assist_job_id, fields FROM ws_ai_changes WHERE record_type IN ('" . implode("','", $kinds) . "') AND record_id = '" . $id . "'
        AND status = 'applied' AND assist_job_id > 0 ORDER BY id") as $row) {
        foreach (ws_keeper_pictures_of((int) $row['assist_job_id'], json_decode((string) $row['fields'], true)) as $key => $one) {
            $file = (int) ($one['put']['id'] ?? 0);
            $name = ($file > 0) ? (string) db_value("SELECT name FROM files WHERE id = '" . $file . "'") : '';

            // Taken off the site since, it is not shown either.
            if (($file > 0) && ($name === '')) {
                continue;
            }

            $out[($name !== '') ? $name : (int) $row['assist_job_id'] . ' ' . $key] = (($file > 0) ? array('file_id' => $file) : array()) + (($name !== '') ? array('name' => $name) : array()) + $one;
        }
    }

    return $out;
}

/**
 * The pictures a change shows, as the check reads them.
 *
 * @param int   $job_id
 * @param mixed $fields
 * @return array id => ws_keeper_picture_given()
 */
function ws_keeper_pictures_shown($job_id, $fields)
{
    return ws_keeper_pictures_read(ws_keeper_pictures_of($job_id, $fields));
}

/**
 * @param array[] $pictures key => the config's entry
 * @return array key => ws_keeper_picture_given(), those with nothing left out
 */
function ws_keeper_pictures_read($pictures)
{
    return array_filter(array_map(function ($one) {
        $doc = ws_keeper_picture_doc($one['file_id'] ?? 0);

        return ws_keeper_picture_given($one, $doc, ws_keeper_picture_laid_in($one, $doc));
    }, (array) $pictures));
}

/**
 * Does a change show a picture whose words nobody can read out of it?
 *
 * @param array $job    ws_assist_jobs row
 * @param array $change ws_ai_changes row
 * @return bool
 */
function ws_keeper_pictures_unread($job, $change)
{
    foreach (array_merge(array_values(ws_keeper_pictures_of((int) ($job['id'] ?? 0), json_decode((string) ($change['fields'] ?? ''), true))), array_values(ws_keeper_pictures_laid($change))) as $one) {
        $stands = function ($src) use ($one) {
            return ws_keeper_picture_stood($src, $one) !== null;
        };

        if (ws_keeper_picture_waits($one, ws_keeper_picture_doc($one['file_id'] ?? 0), $stands)) {
            return true;
        }
    }

    return false;
}

/**
 * Every picture of a change in one list: those it names, those that lie on
 * what it publishes, and what the translation store holds of a record's.
 *
 * @param array $job    ws_assist_jobs row
 * @param array $change ws_ai_changes row
 * @param array $stored ws_assist_pl_record(), array() for no record
 * @return array
 */
function ws_keeper_pictures_all($job, $change, $stored)
{
    $out = ws_keeper_pictures_shown((int) $job['id'], json_decode((string) ($change['fields'] ?? ''), true)) + ws_keeper_pictures_read(ws_keeper_pictures_laid($change));

    // The site shows a language's words as the store has them.
    foreach ($stored as $name => $languages) {
        foreach ($languages as $language => $texts) {
            $out[$name][$language] = array_values(array_unique(array_merge($out[$name][$language] ?? array(), $texts)));
        }
    }

    return $out;
}
