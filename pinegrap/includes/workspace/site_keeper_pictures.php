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
        $text = ($type === 'text') ? ($layer['text'] ?? '') : (($type === 'sticker') ? ($layer['label'] ?? '') : (($type === 'glyph') ? ws_keeper_picture_glyph($layer) : ''));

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
 * May a drawing hold words that cannot be read out of it as text: another
 * picture laid in it, a layer of a kind this does not know, or art with a
 * text or a picture in it? Closed by default. Pure but for the icons' map.
 *
 * @param mixed $doc the document as arrays, null for a picture without one
 * @return bool
 */
function ws_keeper_picture_unread($doc)
{
    if (!is_array($doc) || !is_array($doc['layers'] ?? null) || !empty($doc['source'])) {
        return true;
    }

    $laid = false;
    array_walk_recursive($doc, function ($value, $key) use (&$laid) {
        $laid = $laid || (($key === 'src') && ($value !== '') && ($value !== null));
    });

    if ($laid || !ws_keeper_picture_art_plain($doc['svgDefs'] ?? '')) {
        return true;
    }

    $plain = array('text', 'sticker', 'rect', 'ellipse', 'line', 'arrow', 'pen', 'path', 'triangle', 'polygon', 'star', 'bubble');

    foreach (ws_keeper_picture_layers($doc) as $layer) {
        $type = $layer['type'] ?? '';

        if ($type === 'svg') {
            $known = is_string($layer['markup'] ?? null) && ws_keeper_picture_art_plain($layer['markup']);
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
 * Does a piece of SVG hold shapes alone, no text and no picture? Pure.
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

    $shapes = array('svg', 'g', 'defs', 'symbol', 'title', 'desc', 'metadata', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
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

/** Does a style bring something in from outside its drawing, or hide in an escape whether it does? Pure. */
function ws_keeper_picture_brings($text)
{
    return preg_match('/url\(\s*["\']?\s*(?!["\'#\s])|\\\\/i', (string) $text) === 1;
}

/**
 * A picture of a job as the check is given it. A photo's author is a
 * stranger's words, written by the site and never shown to an assistant.
 * Pure but for the icons' map.
 *
 * @param array      $one the config's entry (ws_assist_picture_list())
 * @param array|null $doc its document as arrays
 * @return array as drawn, each language, file name, alternative text; what is empty is left out
 */
function ws_keeper_picture_given($one, $doc)
{
    // Only the words a job looked for stand for a photo; its own title, too, is a stranger's.
    $strange = isset($one['photo']) && empty($one['apart']);

    return array_filter(array('as drawn' => ws_keeper_picture_words($doc)) + array_map('array_values', array_filter((array) ($one['words_in'] ?? array()), 'is_array')) + array(
        'file name' => array_filter(array((string) ($one['name'] ?? '')), 'strlen'),
        'alternative text' => array_filter(array($strange ? '' : trim((string) ($one['alt'] ?? ''))), 'strlen'),
    ));
}

/**
 * Does a picture of a job wait for a person, its words unread? A photo and a
 * picture taken from a source are let through by what let them in.
 *
 * @param array      $one
 * @param array|null $doc
 * @return bool
 */
function ws_keeper_picture_waits($one, $doc)
{
    return !isset($one['photo']) && empty($one['from']) && ws_keeper_picture_unread($doc);
}

/** The document a file was drawn from, as arrays; null for none. */
function ws_keeper_picture_doc($file_id)
{
    $doc = ((int) $file_id > 0) ? ws_canvas_open_doc((int) $file_id) : null;

    return $doc ? json_decode(json_encode($doc), true) : null;
}

/**
 * The pictures a change's fields name, by id: those the job made and the
 * photos it chose.
 *
 * @param int   $job_id
 * @param mixed $fields
 * @return array id => the config's entry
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

    return ($ids && ((int) $job_id > 0)) ? array_intersect_key(ws_assist_picture_list((int) $job_id), $ids) : array();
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
        return ws_keeper_picture_given($one, ws_keeper_picture_doc($one['file_id'] ?? 0));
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
        if (ws_keeper_picture_waits($one, ws_keeper_picture_doc($one['file_id'] ?? 0))) {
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
