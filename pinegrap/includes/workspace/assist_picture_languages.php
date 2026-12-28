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
 * takes the pictures under its words along: the server reads only what every
 * visitor may open.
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

    return array('words' => $read['words'], 'told' => $told + ($told ? array('words_note' => 'These texts of the picture have no words in the languages named, whose pages show the picture as it is until they do. Give them with edit_canvas: made, version, operations "[]" and words_in.'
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

    ws_assist_pl_unseen((int) $job['id'], $id);

    return ($alone ? array('ok' => true, 'made' => $id, 'version' => $target['version']) : $answer) + $words['told'];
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
 * Copies the pictures under a public picture's words beside it, where a
 * visitor may not open them: the server draws the other languages from them.
 * What they show stands in the public picture already.
 *
 * @param object $doc    the picture's document; the layers name the copies then
 * @param int    $folder the public picture's
 * @param array  $user   who the flow runs for
 * @return int[] the copies' file ids
 */
function ws_assist_pl_ground($doc, $folder, $user)
{
    $copies = array();
    $names = array();

    if (!ws_assist_pl_languages()['drawn'] || !pg_picture_tr_doc_words($doc)) {
        return $copies;
    }

    foreach ((array) ($doc->layers ?? array()) as $layer) {
        $src = (is_object($layer) && is_string($layer->src ?? null)) ? $layer->src : '';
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
 * Takes back what the second check said of the waiting changes that put a
 * picture, now that the picture is another one: they are asked about again.
 *
 * @param int    $job_id
 * @param string $id m1
 */
function ws_assist_pl_unseen($job_id, $id)
{
    $changes = array();

    foreach ((array) db_items("SELECT id, fields FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job_id . "' AND status = 'pending'") as $row) {
        if (in_array($id, ws_assist_pl_ids(json_decode((string) $row['fields'], true)), true)) {
            $changes[(int) $row['id']] = true;
        }
    }

    if ($changes) {
        ws_assist_config_change((int) $job_id, function ($config) use ($changes) {
            if (isset($config['second_seen'])) {
                $config['second_seen'] = array_diff_key((array) $config['second_seen'], $changes);
            }

            return $config;
        });
    }
}
