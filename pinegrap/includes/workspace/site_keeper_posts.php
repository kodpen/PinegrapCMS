<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's posts over more than one run: the brief that
 * tells a writing duty of its own earlier articles (a draft that waits to be
 * published, a live article no older text links to or that lacks a language), and the line that says a
 * text was written with an assistant. A new article has its address only once it is applied, after the
 * assistant's last word, so the next run is the first that can go on from it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_articles.php');

/** Own articles looked back at, and days they are looked back at for. */
define('WS_KEEPER_POSTS_BACK', 10);
define('WS_KEEPER_POSTS_DAYS', 60);

/** A text shorter than this is no article and gets no mark, in characters. */
define('WS_KEEPER_MARK_CHARS', 200);

/** The row of config_text that holds 'off' where the site wants no mark. */
define('WS_KEEPER_MARK_ROW', 'ws_site_keeper_mark');

// ----------------------------------------------------------------------------
// The next run
// ----------------------------------------------------------------------------

/**
 * What a duty's run is told of the articles its earlier runs made. Pure.
 *
 * @param array $drafts   list of id, title, held (the gate lets the job not
 *                        even propose its publication)
 * @param array $unlinked list of id, title, url
 * @param array $languages list of id, title, codes: live ones that lack a text
 *                        in a language the job writes
 * @return string '' for none
 */
function ws_keeper_posts_said($drafts, $unlinked, $languages = array())
{
    $parts = array();
    $held = array_filter($drafts, function ($one) {
        return !empty($one['held']);
    });
    $drafts = array_diff_key($drafts, $held);

    if ($held) {
        $parts[] = "Your earlier drafts that are not on the site yet. You may not publish them: a person publishes each on its screen. Name them in your answer, and write no other article on their subjects:\n"
            . pg_ai_data_block('keeper drafts for a person', implode("\n", array_map(function ($one) {
                return rtrim('<#form:' . (int) $one['id'] . '> ' . $one['title']);
            }, $held)));
    }

    if ($drafts) {
        $parts[] = "Your earlier drafts that are not on the site yet. Open each with read_record; when it is ready, propose its publication (type form, action update, complete true). One that is not ready is mended first:\n"
            . pg_ai_data_block('keeper drafts', implode("\n", array_map(function ($one) {
                return rtrim('<#form:' . (int) $one['id'] . '> ' . $one['title']);
            }, $drafts)));
    }

    if ($unlinked) {
        $parts[] = "Your earlier articles no older text links to yet. For each, if an older article in the same language fits, open it and add one link to it where it helps the reader, changing nothing else there. If none fits, leave it:\n"
            . pg_ai_data_block('keeper articles', implode("\n", array_map(function ($one) {
                return rtrim('<#form:' . (int) $one['id'] . '> ' . $one['title'] . ' ' . $one['url']);
            }, $unlinked)));
    }

    if ($languages) {
        $parts[] = "Your articles on the site that lack a translation, each with its languages. Open each with read_record, then write the texts it names under \"missing\" with write_translation, one language a call:\n"
            . pg_ai_data_block('keeper articles to translate', implode("\n", array_map(function ($one) {
                return rtrim('<#form:' . (int) $one['id'] . '> ' . $one['title']) . ' (' . implode(', ', $one['codes']) . ')';
            }, $languages)));
    }

    return $parts ? "\n\n" . implode("\n\n", $parts) : '';
}

/**
 * ws_keeper_posts_said() for a job: the records its duty made in the last
 * weeks. One the keeper already proposed something for, about its publication
 * or a link to it, is not named again, whatever became of that proposal. One
 * known to be of another hand is named by its number.
 *
 * @param array      $job  ws_assist_jobs row
 * @param array|null $duty ws_keeper_job_duty()
 * @param int        $now
 * @return string
 */
function ws_keeper_posts_brief($job, $duty, $now)
{
    if (!in_array($duty['areas']['records'] ?? 'off', array('propose', 'apply'), true)) {
        return '';
    }

    $changes = "FROM ws_ai_changes c INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id WHERE j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND j.trial = 0";
    $made = array_map('intval', (array) db_values("SELECT c.record_id " . $changes . " AND j.node_id = '" . e((string) $job['node_id']) . "'
        AND c.record_type = 'record_new' AND c.action = 'create' AND c.status = 'applied' AND c.record_id > 0
        AND c.created_at >= '" . ((int) $now - WS_KEEPER_POSTS_DAYS * 86400) . "' ORDER BY c.id DESC LIMIT " . WS_KEEPER_POSTS_BACK));

    if (!$made) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_content.php');
    $folders = pg_site_content_folders();
    $drafts = array();
    $unlinked = array();
    $languages = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_languages.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_whose_words.php');
    $others = ws_keeper_words_asked($job) ? ws_keeper_texts_foreign($made) : array();
    $title = function ($id) use ($others) {
        return in_array($id, $others, true) ? '' : ws_keeper_post_title($id);
    };

    foreach ((array) db_items('SELECT id, page_id, reference_code, address_name, complete FROM forms WHERE id IN (' . implode(',', $made) . ') ORDER BY id') as $form) {
        $id = (int) $form['id'];

        if ((int) $form['complete'] === 0) {
            if ((int) db_value('SELECT COUNT(*) ' . $changes . " AND c.record_type = 'form' AND c.record_id = '" . $id . "' AND c.fields LIKE '%\"name\":\"complete\"%'") === 0) {
                $drafts[] = array('id' => $id, 'title' => $title($id),
                    'held' => !in_array(ws_assist_gate($job, 'form', 'update', $id, array('complete')), array('propose', 'apply'), true));
            }

            continue;
        }

        $codes = ws_keeper_post_languages($job, $id, (int) $form['page_id']);

        if ($codes) {
            $languages[] = array('id' => $id, 'title' => $title($id), 'codes' => $codes);
        }

        $end = ((string) $form['address_name'] !== '') ? '/' . $form['address_name'] : '=' . $form['reference_code'];
        $found = pg_site_content_at($folders, $end, true, 300);

        // Not in the site's list: no visitor finds it, or it is not indexed yet.
        if (!$found) {
            continue;
        }

        $linked = (int) db_value("SELECT COUNT(*) FROM form_data INNER JOIN forms ON forms.id = form_data.form_id
                WHERE forms.page_id = '" . (int) $form['page_id'] . "' AND forms.id <> '" . $id . "' AND INSTR(form_data.data, '" . e($end) . "') > 0")
            + (int) db_value('SELECT COUNT(*) ' . $changes . " AND c.record_id <> '" . $id . "' AND INSTR(REPLACE(c.fields, '\\\\/', '/'), '" . e($end) . "') > 0");

        if ($linked === 0) {
            $row = in_array($id, $others, true) ? array('title' => '', 'url' => '') : pg_site_content_present($found);
            $unlinked[] = array('id' => $id, 'title' => (string) $row['title'], 'url' => (string) $row['url']);
        }
    }

    return ws_keeper_posts_said($drafts, $unlinked, $languages);
}

/**
 * The first line of a record's answers, as its name; never one of a field
 * for office use only.
 *
 * @param int $form_id
 * @return string
 */
function ws_keeper_post_title($form_id)
{
    return mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string) db_value("SELECT form_data.data FROM form_data
        INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE form_data.form_id = '" . (int) $form_id . "' AND form_data.data <> '' AND form_fields.type = 'text box' AND form_fields.office_use_only = '0'
        ORDER BY (form_fields.rss_field = 'title') DESC, form_fields.sort_order, form_fields.id LIMIT 1")))), 0, 150);
}

// ----------------------------------------------------------------------------
// "Written with the help of AI"
// ----------------------------------------------------------------------------

/**
 * Is the mark put on what the keeper writes? On unless the site turned it off.
 *
 * @return bool
 */
function ws_keeper_mark_on()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');

    return pg_config_text(WS_KEEPER_MARK_ROW) !== 'off';
}

/**
 * Turns the mark on or off for the texts written from now on.
 *
 * @param array|null $viewer ws_viewer()
 * @param bool       $on
 * @return array ok, error
 */
function ws_keeper_mark_save($viewer, $on)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');

    if (!ws_site_keeper_may($viewer)) {
        return array('ok' => false, 'error' => lang('Only an administrator sets up or changes the Site keeper.'));
    }

    if (!pg_config_text_save(WS_KEEPER_MARK_ROW, $on ? '' : 'off')) {
        return array('ok' => false, 'error' => lang('The Site keeper could not be saved. Try again.'));
    }

    $kept = &pg_config_texts_kept();
    unset($kept[WS_KEEPER_MARK_ROW]);

    return array('ok' => true, 'error' => '');
}

/**
 * The longest text, which is the one that carries the mark. Pure.
 *
 * @param array $texts name => text
 * @return string|int|null its name, null where there is no text
 */
function ws_keeper_mark_place($texts)
{
    $body = null;

    foreach ($texts as $name => $text) {
        if (is_string($text) && (($body === null) || (strlen($text) > strlen($texts[$body])))) {
            $body = $name;
        }
    }

    return $body;
}

/**
 * A new article's texts with the mark at the end of its longest one, which is
 * the article itself: a paragraph of its own in HTML, a line in plain text.
 * Texts with no article among them are given back as they are. Pure.
 *
 * @param array    $texts name => text
 * @param callable $mark  the sentence for a text, in that text's language
 * @return array
 */
function ws_keeper_marked_texts($texts, $mark)
{
    $body = ws_keeper_mark_place($texts);

    if (($body === null) || (mb_strlen(trim(strip_tags($texts[$body]))) < WS_KEEPER_MARK_CHARS)) {
        return $texts;
    }

    $said = (string) $mark($texts[$body]);

    if (strpos($texts[$body], $said) === false) {
        $texts[$body] = rtrim($texts[$body]) . (preg_match('/<(p|h[1-6]|div|ul|ol)\b/i', $texts[$body]) ? "\n<p><em>" . h($said) . '</em></p>' : "\n\n" . $said);
    }

    return $texts;
}

/**
 * The texts as they were before ws_keeper_marked_texts(): without the mark
 * where putting it on again gives these very texts, else as they are. So the
 * same sentence at another place, or with a letter more, stays. Pure.
 *
 * @param array    $texts name => text
 * @param callable $mark  as for ws_keeper_marked_texts()
 * @return array
 */
function ws_keeper_unmarked_texts($texts, $mark)
{
    $body = ws_keeper_mark_place($texts);

    foreach (($body === null) ? array() : array("\n<p><em>", "\n\n") as $start) {
        $at = strrpos($texts[$body], $start);

        if ($at) {
            $without = $texts;
            $without[$body] = substr($texts[$body], 0, $at);

            if (ws_keeper_marked_texts($without, $mark) === $texts) {
                return $without;
            }
        }
    }

    return $texts;
}

/**
 * The changes as the second check reads them, without the mark: the site put
 * it there, so no source holds it and the writer does not answer for it. Of a
 * change to an article that is there, only where the text it changes carried
 * the mark before: one the change brings or takes away is shown. Pure but for
 * the mark's language.
 *
 * @param array[]  $changes id => ws_keeper_second_change(), an article beside it
 * @param array[]  $rows    ws_ai_changes rows
 * @param callable $mark    as for ws_keeper_marked_texts()
 * @return array[] the changes
 */
function ws_keeper_unmarked_changes($changes, $rows, $mark = 'ws_keeper_mark_said')
{
    $names = array('record_new' => 'answers', 'page_new' => 'words', 'form' => 'answers', 'page_text' => 'words');

    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $name = $names[(string) $row['record_type']] ?? '';

        if (is_array($changes[$id]['article'] ?? null)) {
            $changes[$id]['article'] = ws_keeper_unmarked_texts($changes[$id]['article'], $mark);
        }

        if (($name === '') || !is_array($changes[$id]['fields'][$name]['after'] ?? null)) {
            continue;
        }

        $field = $changes[$id]['fields'][$name];

        if ((string) $row['action'] === 'create') {
            $field['after'] = ws_keeper_unmarked_texts($field['after'], $mark);
        } else {
            $from = array_column((array) json_decode((string) $row['fields'], true), 'from', 'name')[$name] ?? null;
            $from = is_array($from) ? $from : array();
            $body = ws_keeper_mark_place($from);
            $was = ws_keeper_unmarked_texts($from, $mark);

            if (($was !== $from) && is_string($field['after'][$body] ?? null)) {
                $text = array($body => $field['after'][$body]);
                $is = ws_keeper_unmarked_texts($text, $mark);

                if ($is !== $text) {
                    $field['after'][$body] = $is[$body];

                    if (isset($field['before'][$body]) && is_array($field['before'])) {
                        $field['before'][$body] = $was[$body];
                    }
                }
            }
        }

        $changes[$id]['fields'][$name] = $field;
    }

    return $changes;
}

/**
 * The language the mark is said in: the article's, as far as it can be told.
 * Of the others the site's own comes first, then the only one it serves. Pure.
 *
 * @param string   $language pg_site_content_language()
 * @param string   $own      the site's own language
 * @param string[] $served   the languages it serves
 * @return string
 */
function ws_keeper_mark_language($language, $own, $served)
{
    if (in_array($language, array('tr', 'en'), true)) {
        return $language;
    }

    $others = array_values(array_diff($served, array('tr', 'en')));

    return (($language === 'other') && !in_array($own, $others, true) && (count($others) === 1)) ? $others[0] : $own;
}

/**
 * The mark for a text, in that text's language.
 *
 * @param string $text
 * @return string
 */
function ws_keeper_mark_said($text)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_content.php');
    $language = pg_site_content_language(html_entity_decode(strip_tags(str_replace('<', ' <', $text)), ENT_QUOTES, 'UTF-8'));

    return pg_tr_hold_language(ws_keeper_mark_language($language, pg_tr_source_language(), pg_tr_served_languages()), function () {
        return lang('Written with the help of AI.');
    });
}

/**
 * The fields of a change of the keeper's as they are stored: a new article
 * carries the mark. Every other change, and anybody else's, stays as it is.
 *
 * @param int   $job_id the job the change comes from
 * @param array $row    type, fields (list of name, from, to)
 * @return array the fields
 */
function ws_keeper_marked_fields($job_id, $row)
{
    $names = array('record_new' => 'answers', 'page_new' => 'words');
    $name = $names[(string) ($row['type'] ?? '')] ?? '';
    $fields = (array) ($row['fields'] ?? array());

    if (($name === '') || !pg_user_id_is_keeper(db_value("SELECT actor_id FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'")) || !ws_keeper_mark_on()) {
        return $fields;
    }

    foreach ($fields as $i => $field) {
        if ((($field['name'] ?? '') === $name) && is_array($field['to'] ?? null)) {
            $fields[$i]['to'] = ws_keeper_marked_texts($field['to'], 'ws_keeper_mark_said');
        }
    }

    return $fields;
}
