<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the words of a job's picture in the site's other languages.
 * draw_picture, draw_canvas and edit_canvas take them (words_in), they stand
 * with the made thing in the job's config, and once the picture is put on a
 * record they are written to the site's translation store as the assistant's,
 * where a text has no translation yet. The site then draws each language's
 * picture itself (includes/fn/picture_server_draw.php), so the public copy
 * takes the pictures the job drew under its words along: the server reads
 * only what every visitor may open.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_translation.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

/** The longest translated text of a picture, in characters. */
define('WS_ASSIST_PL_TEXT_MAX', 1000);

/**
 * The site's other languages, those a picture is drawn in and those it is
 * not (right to left).
 *
 * @return array drawn, undrawn: each code => label
 */
function ws_assist_pl_languages()
{
    $all = ws_assist_tr_languages();

    if (!$all || !pg_picture_tr_ready() || !pg_picture_tr_store_ready()) {
        return array('drawn' => array(), 'undrawn' => array());
    }

    $drawn = array_intersect_key($all, array_flip(pg_picture_tr_languages()));

    return array('drawn' => $drawn, 'undrawn' => array_diff_key($all, $drawn));
}

/**
 * The making tools with words_in, on a site with another language. Pure.
 *
 * @param array[] $tools     ws_assist_making_tools()'s
 * @param array   $languages ws_assist_pl_languages()
 * @return array[]
 */
function ws_assist_pl_tools($tools, $languages)
{
    if (!$languages['drawn'] && !$languages['undrawn']) {
        return $tools;
    }

    $named = array();

    foreach ($languages['drawn'] as $code => $label) {
        $named[] = $label . ' (' . $code . ')';
    }

    $about = 'The picture\'s words in the site\'s other languages, ' . implode(', ', $named) . ': a JSON object such as {"' . key($languages['drawn']) . '": {"<a text as it stands in the picture>": "<that text in this language>"}}, every text in every language. '
        . 'Once the picture is on a record, each language\'s page shows it with its own words.';

    foreach ($tools as $at => $tool) {
        $name = $tool['function']['name'];

        if (!in_array($name, array('draw_picture', 'draw_canvas', 'edit_canvas'), true)) {
            continue;
        }

        if ($languages['undrawn'] && ($name !== 'edit_canvas')) {
            $tools[$at]['function']['description'] .= ' This site is also in ' . implode(', ', $languages['undrawn']) . ', in which no picture is drawn: put no words in a picture for a record or a page.';
        } elseif ($languages['drawn']) {
            $tools[$at]['function']['parameters']['properties'] = (object) ((array) $tool['function']['parameters']['properties'] + array('words_in' => array('type' => 'string',
                'description' => $about . (($name === 'edit_canvas') ? ' With operations "[]" only these words are taken.' : ''))));
        }
    }

    return $tools;
}

/**
 * The words given for a picture's texts: those that can be kept, and what is
 * missing or refused. A text no layer holds is left out. Pure but for the
 * store's own checks.
 *
 * @param mixed    $value     words_in as the model gave it
 * @param string[] $texts     the picture's own
 * @param array    $languages code => label
 * @param array    $before    code => [text => translation], given earlier
 * @param callable $keep      code => the glossary's kept terms
 * @return array words (code => [text => translation]), missing (label => texts), refused (label => texts)
 */
function ws_assist_pl_read($value, $texts, $languages, $before, $keep)
{
    pg_tr_load();

    $value = is_string($value) ? json_decode(trim($value), true) : $value;
    $out = array('words' => array(), 'missing' => array(), 'refused' => array());

    foreach ($languages as $code => $label) {
        $given = array();

        foreach ((array) (is_array($value) ? ($value[$code] ?? array()) : array()) as $text => $translated) {
            if (is_string($translated)) {
                $given[pg_tr_normalize((string) $text, 'text')] = pg_tr_sanitize_incoming($translated, 'text');
            }
        }

        foreach (array_unique($texts) as $text) {
            $translated = $given[$text] ?? ($before[$code][$text] ?? null);

            if ($translated === null) {
                $out['missing'][$label][] = $text;
            } elseif ((mb_strlen($translated) > WS_ASSIST_PL_TEXT_MAX) || !pg_tr_result_check($text, $translated, 'text', $keep($code))['ok']) {
                $out['refused'][$label][] = $text;
            } else {
                $out['words'][$code][$text] = $translated;
            }
        }
    }

    return $out;
}

/**
 * The words of a picture just drawn or changed, and what its tool's answer
 * says of them.
 *
 * @param mixed $doc    its document
 * @param mixed $value  words_in
 * @param array $before the made thing's words_in
 * @return array words, told (keys of the tool's answer)
 */
function ws_assist_pl_of($doc, $value, $before = array())
{
    $languages = ws_assist_pl_languages()['drawn'];
    $texts = ($languages && $doc) ? array_column(pg_picture_tr_doc_words($doc), 'text') : array();

    if (!$texts) {
        return array('words' => array(), 'told' => array());
    }

    $read = ws_assist_pl_read($value, $texts, $languages, (array) $before, 'pg_tr_keep_terms');
    $told = array_filter(array('words_missing' => $read['missing'], 'words_refused' => $read['refused']));

    return array('words' => $read['words'], 'told' => $told + ($told ? array('words_note' => 'These texts of the picture have no words in the languages named, whose pages show the picture as it is until they do. Give them with edit_canvas (made, version, operations "[]" and words_in) before the picture is put on a record: later they no longer reach it.'
        . ($read['refused'] ? ' One is refused when it is empty, too long or lost a number or a placeholder of the text.' : '')) : array()));
}

/**
 * edit_canvas with the words of a changed design, or with words alone.
 *
 * @param array    $job
 * @param array    $config
 * @param array    $actor
 * @param array    $args  made, version, operations, words_in
 * @param callable $edit  () => ws_assist_making_edit()'s answer
 * @return array
 */
function ws_assist_pl_edit($job, $config, $actor, $args, $edit)
{
    $given = isset($args['words_in']) && ws_assist_pl_languages()['drawn'];
    $alone = $given && (json_decode(trim((string) (is_scalar($args['operations'] ?? '') ? ($args['operations'] ?? '') : 'x')), true) === array() || (($args['operations'] ?? '') === ''));
    $answer = $alone ? array() : $edit();

    if (isset($answer['error'])) {
        return $answer;
    }

    $target = ws_assist_making_target($config, $actor, $args['made'] ?? '');

    if (isset($target['error'])) {
        return $alone ? $target : $answer;
    }

    $id = (string) $target['one']['id'];
    $words = ws_assist_pl_of($target['doc'], $args['words_in'] ?? null, $target['one']['words_in'] ?? array());

    if ($words['words'] !== ($target['one']['words_in'] ?? array())) {
        ws_assist_config_change((int) $job['id'], function ($config) use ($id, $words) {
            foreach ((array) ($config['made'] ?? array()) as $at => $one) {
                if ((string) ($one['id'] ?? '') === $id) {
                    $config['made'][$at]['words_in'] = $words['words'];
                }
            }

            return $config;
        });
    }

    $waiting = ws_assist_pl_waiting((int) $job['id'], $id);
    ws_assist_pl_unseen((int) $job['id'], $waiting);

    // Words enter the store as a change is applied, and none waits any more.
    if (!$waiting && $given && ws_assist_pl_stands($target['one']['put'] ?? null)) {
        return ($alone ? array('ok' => false, 'made' => $id, 'version' => $target['version']) : $answer) + array('words_late' => $id . ' was put on its record before these words were given, so they do not reach it: '
            . 'its pages in the other languages keep the words they have, or show the picture as it was drawn. Do not say that the words were added. They are used only if ' . $id . ' is put on a record again.');
    }

    return ($alone ? array('ok' => true, 'made' => $id, 'version' => $target['version']) : $answer) + $words['told'];
}

/**
 * Whether the file put for a picture is still where it was put.
 *
 * @param array|null $put ws_assist_picture_put_before()
 * @return bool
 */
function ws_assist_pl_stands($put)
{
    if (!is_array($put)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');

    return ws_assist_picture_put_before($put, (int) ($put['folder'] ?? 0), (string) ($put['sum'] ?? '')) !== '';
}

/**
 * Writes the words of a picture put on a record to the translation store: a
 * text that has a translation keeps it, whoever wrote it.
 *
 * @param int   $file_id the public copy
 * @param array $words   the made thing's words_in
 * @param int   $user_id
 * @return int how many were written
 */
function ws_assist_pl_put($file_id, $words, $user_id)
{
    pg_tr_load();

    $languages = $words ? ws_assist_pl_languages()['drawn'] : array();
    $written = 0;

    foreach (array_intersect_key((array) $words, $languages) as $code => $texts) {
        $rows = db_items("SELECT DISTINCT s.id, s.source_text FROM translation_uses u INNER JOIN translation_strings s ON s.id = u.string_id
            LEFT JOIN translations t ON t.string_id = s.id AND t.language = '" . e($code) . "'
            WHERE u.owner_type = 'file' AND u.owner_id = '" . (int) $file_id . "' AND t.string_id IS NULL");

        foreach (is_array($rows) ? $rows : array() as $row) {
            $text = $texts[(string) $row['source_text']] ?? null;

            if (is_string($text)) {
                $check = pg_tr_result_check((string) $row['source_text'], $text, 'text', pg_tr_keep_terms($code));
                $written += ($check['ok'] && pg_tr_save_translation((int) $row['id'], $code, $text, WS_ASSIST_TR_ENGINE, 'machine', (int) $user_id, $check['suspicious'] ? 1 : 0)) ? 1 : 0;
            }
        }
    }

    return $written;
}

/**
 * The picture files a job drew itself: its designs and pictures, and the
 * pixels of the 3D drawings it laid into them. One taken from a source is
 * none of them. Pure.
 *
 * @param array[] $made ws_assist_made_done()
 * @return array pictures (file id => file id), drew (file id => the bytes'
 *               SHA-1 as they were kept)
 */
function ws_assist_pl_drew($made)
{
    $out = array('pictures' => array(), 'drew' => array());

    foreach ((array) $made as $one) {
        if (empty($one['from']) && in_array((string) ($one['kind'] ?? ''), array('picture', 'design'), true)) {
            $out['pictures'][(int) $one['file_id']] = (int) $one['file_id'];
            $out['drew'] += (array) ($one['drew'] ?? array());
        }
    }

    return $out;
}

/**
 * Whether every picture a document names, in whatever layer, scene or place,
 * is one every visitor may open or one the job drew itself. A picture the job
 * drew is asked the same of its own document: what it was drawn from counts,
 * and one whose document is not to be read counts as somebody else's. Pure
 * but for $io.
 *
 * @param object   $doc  decoded as objects
 * @param array    $drew ws_assist_pl_drew()
 * @param callable $io   ws_assist_pl_io(): ($what, $value)
 * @param int[]    $seen the pictures asked about above it
 * @return bool
 */
function ws_assist_pl_own($doc, $drew, $io, $seen = array())
{
    foreach (array_unique(ws_assist_making_sources(json_decode((string) json_encode($doc), true))) as $src) {
        if (($src === '') || (strncmp($src, 'data:', 5) === 0)) {
            continue;
        }

        $id = (int) $io('file', $src);

        if (($id > 0) && $io('open', $id)) {
            continue;
        }

        if (($id > 0) && isset($drew['drew'][$id]) && ((string) $drew['drew'][$id] !== '') && ($io('sum', $id) === $drew['drew'][$id])) {
            continue;
        }

        $under = (($id > 0) && isset($drew['pictures'][$id]) && !in_array($id, $seen, true)) ? $io('doc', $id) : null;

        if (!$under || !ws_assist_pl_own($under, $drew, $io, array_merge($seen, array($id)))) {
            return false;
        }
    }

    return true;
}

/**
 * What ws_assist_pl_own() asks of a file: its id by a layer's address (0 for
 * none of this site's), whether every visitor may open it, what it holds, and
 * its document as long as the job was the last to change it and its picture
 * is drawn.
 *
 * @param string $what  file, open, sum, doc
 * @param mixed  $value
 * @return mixed
 */
function ws_assist_pl_io($what, $value)
{
    if ($what === 'file') {
        $name = pg_picture_tr_url_name($value, PATH, pg_picture_tr_hosts());

        return ($name !== '') ? (int) db_value("SELECT id FROM files WHERE name = '" . e($name) . "' LIMIT 1") : 0;
    }

    if ($what === 'open') {
        return pg_file_open_to_everyone((int) $value);
    }

    if ($what === 'sum') {
        return ws_assist_picture_sum((int) $value);
    }

    $doc = ws_canvas_open_doc((int) $value);
    $newest = $doc ? pg_file_versions_newest((int) $value) : null;

    return ($newest && ((string) $newest['source'] === 'agent') && !ws_canvas_doc_pending($doc, $newest['source'])) ? $doc : null;
}

/**
 * Whether a layer is seen on the picture: not hidden, not wholly clear, and
 * on the board at least in part. Pure.
 *
 * @param mixed      $layer decoded as an object
 * @param array|null $board pg_picture_tr_board()
 * @return bool
 */
function ws_assist_pl_layer_shows($layer, $board)
{
    $layer = is_object($layer) ? get_object_vars($layer) : array();

    return $layer && empty($layer['hidden']) && (!is_numeric($layer['opacity'] ?? null) || ((float) $layer['opacity'] > 0)) && pg_picture_tr_layer_on_board($layer, $board);
}

/**
 * Copies the pictures under a public picture's words beside it, where a
 * visitor may not open them: the server draws the other languages from them.
 * A picture goes public only where the job made it itself and the cover shows
 * it. With any other closed picture in the document nothing is copied, and
 * every language shows the picture as it was drawn.
 *
 * @param object  $doc    the picture's document; the layers name the copies then
 * @param int     $folder the public picture's
 * @param array   $user   who the flow runs for
 * @param array[] $made   the job's made things (ws_assist_made_done())
 * @return int[] the copies' file ids
 */
function ws_assist_pl_ground($doc, $folder, $user, $made)
{
    $copies = array();
    $names = array();

    if (!ws_assist_pl_languages()['drawn'] || !pg_picture_tr_doc_words($doc) || !ws_assist_pl_own($doc, ws_assist_pl_drew($made), 'ws_assist_pl_io')) {
        return $copies;
    }

    $board = pg_picture_tr_board(json_decode((string) json_encode($doc), true));

    foreach ((array) ($doc->layers ?? array()) as $layer) {
        $src = (ws_assist_pl_layer_shows($layer, $board) && is_string($layer->src ?? null)) ? $layer->src : '';
        $name = ($src !== '') ? pg_picture_tr_url_name($src, PATH, pg_picture_tr_hosts()) : '';

        if ($name === '') {
            continue;
        }

        if (!array_key_exists($name, $names)) {
            $names[$name] = null;
            $id = (int) db_value("SELECT id FROM files WHERE name = '" . e($name) . "' LIMIT 1");
            $path = (($id > 0) && !pg_file_open_to_everyone($id) && !ws_assist_made_closed($id, $user)) ? (string) pg_file_local_copy($id) : '';
            $bytes = (($path !== '') && is_file($path)) ? @file_get_contents($path) : false;
            $extension = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
            $added = ($bytes !== false) ? pg_image_editor_canvas_file_add($bytes, $name, (int) $folder, ($extension === 'jpg') ? 'jpeg' : $extension, (int) $user['id']) : array('ok' => false);

            if ($added['ok']) {
                $copies[] = (int) $added['id'];
                $names[$name] = $added;
            }
        }

        if ($names[$name] !== null) {
            $layer->src = PATH . encode_url_path($names[$name]['name']);

            if (isset($layer->fileId)) {
                $layer->fileId = (int) $names[$name]['id'];
            }
        }
    }

    return $copies;
}

/**
 * Notes the files of the 3D drawings a job kept for one of its pictures, with
 * what they hold.
 *
 * @param int    $job_id
 * @param string $id    m1
 * @param int[]  $files
 */
function ws_assist_pl_drew_note($job_id, $id, $files)
{
    $sums = ws_assist_pl_drew_sums($files);

    if (!$sums) {
        return;
    }

    ws_assist_config_change((int) $job_id, function ($config) use ($id, $sums) {
        foreach ((array) ($config['made'] ?? array()) as $at => $one) {
            if ((string) ($one['id'] ?? '') === (string) $id) {
                $config['made'][$at]['drew'] = $sums + (array) ($one['drew'] ?? array());
            }
        }

        return $config;
    });
}

/**
 * @param int[] $files
 * @return array file id => the bytes' SHA-1
 */
function ws_assist_pl_drew_sums($files)
{
    $sums = array();

    if ($files) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
    }

    foreach ((array) $files as $file_id) {
        $sums[(int) $file_id] = ws_assist_picture_sum((int) $file_id);
    }

    return array_filter($sums, 'strlen');
}

/**
 * The pictures put for a change that was refused after all, or undone, moved
 * to the Recycle Bin with the copies under their words. One without copies
 * stays noted for the next press, and one the site shows stays.
 *
 * @param array $viewer
 * @param array $change ws_ai_changes row; its fields name the job's pictures
 * @return string[] the names of those moved
 */
function ws_assist_pl_left($viewer, $change)
{
    $ids = ((int) ($change['assist_job_id'] ?? 0) > 0) ? ws_assist_pl_ids(json_decode((string) $change['fields'], true)) : array();

    if (!$ids) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');

    $files = array();
    $beside = array();

    foreach (array_intersect_key(ws_assist_picture_list((int) $change['assist_job_id']), array_flip($ids)) as $one) {
        if (!empty($one['put']['beside'])) {
            $files[(int) $one['put']['id']] = (string) ($one['put']['bytes'] ?? '');
            $beside[(int) $one['put']['id']] = (array) $one['put']['beside'];
        }
    }

    return $files ? ws_assist_pictures_take_back($viewer, $files, $beside) : array();
}

/**
 * The ids of a job's own pictures in a change's fields. Pure.
 *
 * @param mixed $fields
 * @return string[] m1, m2
 */
function ws_assist_pl_ids($fields)
{
    $ids = array();
    $fields = (array) $fields;
    array_walk_recursive($fields, function ($value) use (&$ids) {
        if (is_string($value) && preg_match('/^m[1-9]\d*$/D', $value)) {
            $ids[$value] = $value;
        }
    });

    return array_values($ids);
}

/**
 * The words of the pictures a change puts, as they stand and in each
 * language: they are read wherever the article's own words are.
 *
 * @param int   $job_id
 * @param mixed $fields the change's
 * @return array id => [language => texts]; "as drawn" for the picture's own
 */
function ws_assist_pl_shown($job_id, $fields)
{
    $ids = ws_assist_pl_ids($fields);
    $out = array();

    if (!$ids) {
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');

    foreach (array_intersect_key(ws_assist_picture_list($job_id), array_flip($ids)) as $id => $one) {
        $doc = ws_canvas_open_doc((int) ($one['file_id'] ?? 0));
        $own = $doc ? array_values(array_unique(array_column(pg_picture_tr_doc_words($doc), 'text'))) : array();

        if ($own) {
            $out[$id] = array('as drawn' => $own) + array_map('array_values', (array) ($one['words_in'] ?? array()));
        }
    }

    return $out;
}

/**
 * The words of the pictures a record holds, as the store has them.
 *
 * @param int $record_id forms.id
 * @return array file name => [language => texts], as ws_assist_pl_shown()
 */
function ws_assist_pl_record($record_id)
{
    $out = array();

    if (!pg_picture_tr_store_ready()) {
        return $out;
    }

    foreach ((array) db_items("SELECT DISTINCT files.name, s.source_text, t.language, t.text AS translated FROM form_data
        INNER JOIN files ON files.id = form_data.file_id
        INNER JOIN translation_uses u ON u.owner_type = 'file' AND u.owner_id = files.id
        INNER JOIN translation_strings s ON s.id = u.string_id
        LEFT JOIN translations t ON t.string_id = s.id
        WHERE form_data.form_id = '" . (int) $record_id . "' ORDER BY files.id, s.id") as $row) {
        $out[(string) $row['name']]['as drawn'][(string) $row['source_text']] = (string) $row['source_text'];

        if ((string) $row['language'] !== '') {
            $out[(string) $row['name']][(string) $row['language']][] = (string) $row['translated'];
        }
    }

    return array_map(function ($languages) {
        return array_map('array_values', $languages);
    }, $out);
}

/**
 * The waiting changes that put a picture of a job.
 *
 * @param int    $job_id
 * @param string $id m1
 * @return array change id => true
 */
function ws_assist_pl_waiting($job_id, $id)
{
    $changes = array();

    foreach ((array) db_items("SELECT id, fields FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job_id . "' AND status = 'pending'") as $row) {
        if (in_array($id, ws_assist_pl_ids(json_decode((string) $row['fields'], true)), true)) {
            $changes[(int) $row['id']] = true;
        }
    }

    return $changes;
}

/**
 * Takes back what the second check said of the waiting changes that put a
 * picture, now that the picture is another one: they are asked about again.
 *
 * @param int   $job_id
 * @param array $changes ws_assist_pl_waiting()
 */
function ws_assist_pl_unseen($job_id, $changes)
{
    if ($changes) {
        ws_assist_config_change((int) $job_id, function ($config) use ($changes) {
            if (isset($config['second_seen'])) {
                $config['second_seen'] = array_diff_key((array) $config['second_seen'], $changes);
            }

            return $config;
        });
    }
}
