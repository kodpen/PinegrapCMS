<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the assistant of a Site keeper's duty fills in an article:
 * the title, the summary, the text, the pictures, and categories that exist.
 * That list is closed. Every other field is the site's to say: a value given
 * for one is left out, in a new record and in a changed one, and the run's
 * record says which. A new article gets the form's starting value there, the
 * site's own name under it and, at its publication, the moment.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_reading.php');

/**
 * The fields of a collection an article's writer fills, and which of the
 * others is the name under it. The text is every formatted text of the form,
 * else its first text area; a picture is an upload named as one, never the
 * author's; a category is the field with that role and one named as tags. The
 * title and the summary are known by their role or their name. Pure.
 *
 * @param array[] $fields id, name, type, wysiwyg, role (api_form_field_roles())
 * @param int     $author the field the author is read from, 0 for none
 * @return array writes (name => title | summary | text | picture | category), byline ('' for none)
 */
function ws_keeper_article_roles($fields, $author)
{
    $writes = array();
    $byline = '';
    $area = '';
    $names = array();
    $given = array_column((array) $fields, 'role');

    foreach ((array) $fields as $field) {
        $name = (string) $field['name'];
        $names[$name] = mb_strtolower(trim($name), 'UTF-8');

        if (($byline === '') && ((($author > 0) && ((int) $field['id'] === (int) $author)) || in_array($names[$name], array('byline', 'written_by', 'author', 'yazar'), true))) {
            $byline = $name;
        }
    }

    foreach ((array) $fields as $field) {
        $name = (string) $field['name'];
        $type = (string) $field['type'];
        $role = (string) ($field['role'] ?? '');
        $line = in_array($type, array('text box', 'text area'), true);

        if (($name === '') || ($name === $byline) || (($byline !== '') && (strpos($names[$name], $names[$byline] . '_') === 0)) || in_array($role, array('slug', 'status'), true)) {
            continue;
        }

        if ($line && (($role === 'title') || (!in_array('title', $given, true) && !in_array('title', $writes, true) && in_array($names[$name], array('title', 'subject'), true)))) {
            $writes[$name] = 'title';
        } elseif ($line && (($role === 'summary') || (!in_array('summary', $given, true) && in_array($names[$name], array('summary', 'excerpt', 'description'), true)))) {
            $writes[$name] = 'summary';
        } elseif (($type === 'text area') && !empty($field['wysiwyg'])) {
            $writes[$name] = 'text';
        } elseif (($role === 'category') || ($line && in_array($names[$name], array('category', 'categories', 'tags', 'topics', 'keywords'), true))) {
            $writes[$name] = 'category';
        } elseif (($type === 'file upload') && (($role === 'cover') || ws_keeper_reading('match', '/(^|_)(image|images|photo|photos|picture|pictures|cover|gallery)(_|$)/', $names[$name], $read))) {
            $writes[$name] = 'picture';
        } elseif (($area === '') && ($type === 'text area')) {
            $area = $name;
        }
    }

    if (($area !== '') && !in_array('text', $writes, true)) {
        $writes[$area] = 'text';
    }

    return array('writes' => $writes, 'byline' => $byline);
}

/**
 * ws_keeper_article_roles() of a form with the names of all its fields; null
 * for one that is no collection of articles. One with no title or no text is
 * none, but for a duty that publishes after reading the web: there the list
 * is closed for any collection.
 *
 * @param int  $form   the form's page id
 * @param bool $closed ws_keeper_article_closed()
 * @return array|null writes, byline, names, unfilled
 */
function ws_keeper_article_form($form, $closed)
{
    static $known = array();
    $form = (int) $form;

    if (!array_key_exists($form, $known)) {
        // The API's files end the request where its gate is closed.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
        ws_report_ai_api_load();
        require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');
        $collection = ($form > 0) ? api_form_collection_settings($form) : null;
        $known[$form] = null;

        if ($collection) {
            $fields = (array) db_items("SELECT id, name, label, type, wysiwyg, rss_field, required FROM form_fields WHERE page_id = '" . $form . "' AND type <> 'information' ORDER BY sort_order, id");
            $roles = api_form_field_roles($fields, $collection['share_image_field_id'], $collection['filters']);

            foreach ($fields as $at => $field) {
                $fields[$at]['role'] = $roles[(int) $field['id']] ?? '';
            }

            $author = pg_blogposting_author_setting_ready() ? pg_blogposting_author_choice(db_value("SELECT schema_author FROM custom_form_pages WHERE page_id = '" . $form . "'"))['field_id'] : 0;
            $known[$form] = ws_keeper_article_roles($fields, (int) $author) + array('names' => array_values(array_filter(array_map('strval', array_column($fields, 'name')), 'strlen')));
            $known[$form]['unfilled'] = ws_keeper_article_unfilled($fields, $known[$form], ws_keeper_article_starts($form), $collection['filters'], pg_submitted_form_statements($form));
        }
    }

    $kinds = $known[$form]['writes'] ?? array();

    return ($known[$form] && ($closed || (in_array('title', $kinds, true) && in_array('text', $kinds, true)))) ? $known[$form] : null;
}

/**
 * The fields a form requires that nobody fills in an article of a duty: not
 * its writer's, without a starting value, and neither the name under it nor
 * what its publication sets. A box in which a person states something about
 * themselves stays empty and stops no article, so it is not named. Pure.
 *
 * @param array[]  $fields  id, name, label, type, required, role
 * @param array    $of      ws_keeper_article_roles()
 * @param string[] $starts  ws_keeper_article_starts()
 * @param array    $filters the article page's live filters
 * @param array    $states  pg_submitted_form_statements(): field id => how it is called
 * @return string[] their labels
 */
function ws_keeper_article_unfilled($fields, $of, $starts, $filters, $states = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
    $kinds = array();
    $out = array();

    foreach ((array) $fields as $field) {
        $kinds[(string) $field['name']] = array('type' => (string) $field['type'], 'choice' => in_array($field['type'], array('pick list', 'radio button'), true));
    }

    $asks = ws_publish_asks($filters, $kinds);

    foreach ((array) $fields as $field) {
        $name = (string) $field['name'];

        if (!empty($field['required']) && !isset($states[(string) $field['id']]) && !isset($of['writes'][$name]) && ($name !== $of['byline']) && ((string) ($starts[$name] ?? '') === '') && !isset($asks['live'][$name]) && !isset($asks['dates'][$name])) {
            // A box to tick has a whole sentence for its label.
            $label = rtrim(trim(strip_tags((string) ($field['label'] ?? ''))), ':');
            $out[] = '“' . (($label === '') ? $name : ((mb_strlen($label) > 60) ? rtrim(mb_substr($label, 0, 60)) . '…' : $label)) . '”';
        }
    }

    return $out;
}

/**
 * What a person is told before a duty starts: the collections it writes in
 * that require a field it may not fill, so that no new article of its goes
 * there.
 *
 * @param array $duty ws_keeper_duty()
 * @return string[] one sentence a collection
 */
function ws_keeper_article_unfilled_lines($duty)
{
    $forms = array();
    $out = array();

    foreach ((array) ($duty['scope'] ?? array()) as $area => $scope) {
        $forms = ((($duty['areas'][$area] ?? 'read') !== 'read') && is_array($scope['forms'] ?? null)) ? array_merge($forms, $scope['forms']) : $forms;
    }

    foreach (array_unique(array_map('intval', $forms)) as $form) {
        $unfilled = ws_keeper_article_form($form, !empty($duty['after_web']))['unfilled'] ?? array();

        if ($unfilled) {
            $name = trim((string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '" . $form . "'"));
            $out[] = lang(array('string' => '{var:1} requires fields that I may not fill: {var:2}. I can add no new article there until each has a starting value or is no longer required.', 'vars' => array(($name !== '') ? $name : '#' . $form, implode(', ', $unfilled))));
        }
    }

    return $out;
}

/**
 * Is the list closed for every collection of this run: may its duty publish
 * after reading the web?
 *
 * @param array $job
 * @return bool
 */
function ws_keeper_article_closed($job)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    return !empty(ws_keeper_job_duty($job)['after_web']);
}

/**
 * The categories of an answer that exist, in the words they are kept in. An
 * answer not read to its end is left whole. Pure.
 *
 * @param string   $given one or several, with commas between
 * @param string[] $kept  answers the field has already
 * @return array kept (string), left (string[])
 */
function ws_keeper_article_categories($given, $kept)
{
    $known = array();
    $out = array('kept' => array(), 'left' => array());

    foreach ((array) $kept as $answer) {
        foreach (ws_keeper_reading('split', '/\s*[,;\n]\s*/u', trim((string) $answer), $unread, PREG_SPLIT_NO_EMPTY) as $one) {
            $known += array(mb_strtolower($one, 'UTF-8') => $one);
        }
    }

    $read = true;
    $asked = ws_keeper_reading('split', '/\s*[,;\n]\s*/u', trim((string) $given), $read, PREG_SPLIT_NO_EMPTY);

    foreach ($read ? $asked : array((string) $given) as $one) {
        $has = $known[mb_strtolower($one, 'UTF-8')] ?? null;

        if ($has === null) {
            $out['left'][] = $one;
        } elseif (!in_array($has, $out['kept'], true)) {
            $out['kept'][] = $has;
        }
    }

    return array('kept' => implode(', ', $out['kept']), 'left' => $out['left']);
}

/**
 * What a category field of a form knows: its choices, else the answers of the
 * records on the site.
 *
 * @param int    $form
 * @param string $name
 * @return string[]
 */
function ws_keeper_article_known($form, $name)
{
    static $known = array();
    $key = (int) $form . ':' . $name;

    if (!isset($known[$key])) {
        $id = (int) db_value("SELECT id FROM form_fields WHERE page_id = '" . (int) $form . "' AND name = '" . e($name) . "' LIMIT 1");
        $known[$key] = array_column((array) db_items("SELECT value FROM form_field_options WHERE form_field_id = '" . $id . "'"), 'value')
            ?: array_column((array) db_items("SELECT DISTINCT form_data.data FROM form_data INNER JOIN forms ON forms.id = form_data.form_id
                WHERE form_data.form_field_id = '" . $id . "' AND forms.complete = 1 AND form_data.data <> '' LIMIT 1000"), 'data');
    }

    return $known[$key];
}

/**
 * The answers of an article without what is the site's to say. A new one gets
 * the site's own value there; of a changed one the field is left as it is. A
 * value that is the site's already is no other. Pure but for $known.
 *
 * @param array      $values field name => answer
 * @param array      $of     ws_keeper_article_form()
 * @param array|null $own    ws_keeper_article_site_values() for a new article; null for a changed one
 * @param callable   $known  given a category field's name, what exists of it
 * @param array      $stored a changed article's answers
 * @return array values, left (names the writer gave another value for)
 */
function ws_keeper_article_laid($values, $of, $own, $known, $stored = array())
{
    $left = array();
    $out = array();

    foreach ($values as $name => $given) {
        $name = (string) $name;
        $kind = $of['writes'][$name] ?? '';

        // An unknown name is refused by the form's own check.
        if (!in_array($name, $of['names'], true) || (($kind !== '') && ($kind !== 'category'))) {
            $out[$name] = $given;
            continue;
        }

        // What stands in a changed article already is not the run's.
        $same = is_scalar($given) && (trim((string) $given) === trim((string) (($own === null) ? ($stored[$name] ?? '') : ($own[$name] ?? ''))));

        if ($kind === 'category') {
            if ($same && ($own === null)) {
                $out[$name] = $given;
                continue;
            }

            $read = ws_keeper_article_categories(is_scalar($given) ? $given : '', $known($name));

            if (!$read['left']) {
                $out[$name] = $given;
                continue;
            }

            $left[] = $name;

            if ($read['kept'] !== '') {
                $out[$name] = $read['kept'];
            }

            continue;
        }

        if (!$same && !in_array($given, array(null, '', array()), true)) {
            $left[] = $name;
        }
    }

    foreach ((array) $own as $name => $value) {
        if ($value !== '') {
            $out[$name] = $value;
        }
    }

    return array('values' => $out, 'left' => $left);
}

/**
 * The files of an article without those that are no picture of it. Pure.
 *
 * @param array $files upload field name => file
 * @param array $of    ws_keeper_article_form()
 * @return array files, left
 */
function ws_keeper_article_files($files, $of)
{
    $kept = array_filter($files, function ($name) use ($of) {
        return !in_array((string) $name, $of['names'], true) || isset($of['writes'][(string) $name]);
    }, ARRAY_FILTER_USE_KEY);

    return array('files' => $kept, 'left' => array_map('strval', array_keys(array_diff_key($files, $kept))));
}

/**
 * A map whose "from" is compared whole when the change is written: what is
 * the site's keeps the value it had, instead of going out of the map. Pure.
 *
 * @param array $from
 * @param array $to
 * @param array $names the keys that are the site's
 * @param mixed $none  what stands for a key "from" does not hold
 * @return array to (empty where nothing else changes), left (the keys another value was given for)
 */
function ws_keeper_article_back($from, $to, $names, $none)
{
    $left = array();
    $had = $from;
    $now = $to;

    foreach ($names as $name) {
        if (!array_key_exists($name, $to)) {
            continue;
        }

        if ($to[$name] !== ($from[$name] ?? $none)) {
            $left[] = $name;
        }

        if (array_key_exists($name, $from)) {
            $to[$name] = $from[$name];
        } else {
            unset($to[$name]);
        }

        unset($now[$name], $had[$name]);
    }

    ksort($now);
    $had = array_intersect_key($had, $now);
    ksort($had);

    return array('to' => ($left && ($now === $had)) ? array() : $to, 'left' => $left);
}

/**
 * The starting values of the site's fields of a form that "New post" fills.
 *
 * @param int $form
 * @return array field name => value
 */
function ws_keeper_article_starts($form)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record_new.php');
    $out = array();

    foreach (ws_assist_rn_fields((int) $form) as $name => $field) {
        $out[$name] = (string) ($field['start'] ?? '');
    }

    return $out;
}

/**
 * What the site itself puts in the fields of a new article its writer does
 * not fill: the starting value, and the site's name under it where there is
 * none. Pure.
 *
 * @param array    $of     ws_keeper_article_form()
 * @param string[] $starts ws_keeper_article_starts()
 * @param string   $by     ws_keeper_article_by()
 * @return string[] field name => value, '' for one that stays empty
 */
function ws_keeper_article_own_of($of, $starts, $by)
{
    $own = array_diff_key(array_intersect_key($starts, array_flip($of['names'])), $of['writes']);

    if (($own[$of['byline']] ?? null) === '') {
        $own[$of['byline']] = (string) $by;
    }

    return $own;
}

/**
 * ws_keeper_article_own_of() of a form.
 *
 * @param int  $form
 * @param bool $closed ws_keeper_article_closed()
 * @return string[]|null null for one that is no collection of articles
 */
function ws_keeper_article_site_values($form, $closed)
{
    $of = ws_keeper_article_form($form, $closed);

    return $of ? ws_keeper_article_own_of($of, ws_keeper_article_starts($form), ws_keeper_article_by()) : null;
}

/**
 * A new article's answers and files without what is the site's.
 *
 * @param int   $form
 * @param array $answers
 * @param mixed $files   upload field name => file
 * @param bool  $closed  ws_keeper_article_closed()
 * @return array answers, files, left
 */
function ws_keeper_article_new_laid($form, $answers, $files, $closed)
{
    $of = ws_keeper_article_form($form, $closed);
    $files = is_string($files) ? (json_decode($files, true) ?: $files) : $files;

    if (!$of) {
        return array('answers' => $answers, 'files' => $files, 'left' => array());
    }

    $laid = ws_keeper_article_laid((array) $answers, $of, ws_keeper_article_site_values($form, $closed), function ($name) use ($form) {
        return ws_keeper_article_known($form, $name);
    });
    $sorted = is_array($files) ? ws_keeper_article_files($files, $of) : array('files' => $files, 'left' => array());

    return array('answers' => $laid['values'], 'files' => $sorted['files'], 'left' => array_values(array_unique(array_merge($laid['left'], $sorted['left']))));
}

/**
 * The name under an article a duty writes: the site's.
 *
 * @return string
 */
function ws_keeper_article_by()
{
    return defined('ORGANIZATION_NAME') ? (string) ORGANIZATION_NAME : '';
}

/**
 * Says in the run's record which values were left to the site.
 *
 * @param array    $job
 * @param string[] $left
 */
function ws_keeper_article_left_log($job, $left)
{
    if ($left) {
        ws_assist_log((int) $job['id'], 'not_done', array('why' => 'site_fields', 'names' => array_values(array_unique(array_map('strval', $left)))));
    }
}

/**
 * A call of a run that writes a new article, its values laid before the
 * form's own checks see them, so that a name the form asks for is there.
 *
 * @param array  $job
 * @param string $name the tool
 * @param array  $args
 * @return array args, left
 */
function ws_keeper_article_call($job, $name, $args)
{
    if (($name !== 'propose_record') || ((string) ($args['type'] ?? '') !== 'record_new') || !is_array($args['answers'] ?? null) || !$args['answers']) {
        return array('args' => $args, 'left' => array());
    }

    $laid = ws_keeper_article_new_laid((int) ($args['form'] ?? 0), $args['answers'], $args['files'] ?? array(), ws_keeper_article_closed($job));
    $args['answers'] = $laid['answers'];
    $args = $laid['files'] ? array('files' => $laid['files']) + $args : array_diff_key($args, array('files' => 1));

    return array('args' => $args, 'left' => $laid['left']);
}

/**
 * The new articles of an outside agent's changes, laid as
 * ws_keeper_article_call() lays the site's own assistant's.
 *
 * @param array $job
 * @param mixed $sent the changes as sent, chains among them
 * @return mixed
 */
function ws_keeper_article_sent($job, $sent)
{
    foreach (is_array($sent) ? array_keys($sent) : array() as $at) {
        if (is_array($sent[$at]) && isset($sent[$at]['chain'])) {
            $sent[$at]['chain'] = ws_keeper_article_sent($job, $sent[$at]['chain']);
            continue;
        }

        $fields = is_array($sent[$at]) ? ($sent[$at]['fields'] ?? null) : null;

        if (is_array($fields) && ((string) ($sent[$at]['type'] ?? '') === 'record_new') && is_array($fields['answers'] ?? null)) {
            $laid = ws_keeper_article_new_laid((int) (is_scalar($fields['form'] ?? null) ? $fields['form'] : 0), $fields['answers'], $fields['files'] ?? array(), ws_keeper_article_closed($job));
            ws_keeper_article_left_log($job, $laid['left']);
            $fields['answers'] = $laid['answers'];
            $sent[$at]['fields'] = $laid['files'] ? array('files' => $laid['files']) + $fields : array_diff_key($fields, array('files' => 1));
        }
    }

    return $sent;
}

/**
 * The texts of a record that stand in the site's fields alone, as a
 * translation names them.
 *
 * @param int      $id    the record
 * @param int      $form  its form's page id
 * @param string[] $names the fields the writer does not fill
 * @return array text id => field name
 */
function ws_keeper_article_texts($id, $form, $names)
{
    $out = array();
    $else = array();

    foreach ((array) db_items("SELECT u.string_id, form_fields.name FROM translation_uses u
        INNER JOIN form_fields ON form_fields.page_id = u.owner_id AND u.field = CONCAT('r" . (int) $id . ":', form_fields.id)
        WHERE u.owner_type = 'form_records' AND u.owner_id = '" . (int) $form . "'") as $row) {
        if (in_array((string) $row['name'], $names, true)) {
            $out[(int) $row['string_id']] = (string) $row['name'];
        } else {
            $else[(int) $row['string_id']] = 1;
        }
    }

    return array_diff_key($out, $else);
}

/**
 * The checked changes of a run, each without what is the site's to say. A
 * chain a step of which has nothing left goes as a whole, as its steps name
 * each other by their order.
 *
 * @param array   $job
 * @param array[] $rows ws_changes_input()'s
 * @return array[]
 */
function ws_keeper_article_rows($job, $rows)
{
    $kept = array();
    $broken = false;
    // The record an earlier step makes has no number yet.
    $made = 0;

    foreach ((array) $rows as $row) {
        $to = array_column((array) $row['fields'], 'to', 'name');
        $made = ((string) $row['type'] === 'record_new') ? (int) (is_scalar($to['form'] ?? null) ? $to['form'] : 0) : $made;
        $laid = ws_keeper_article_row($job, $row, $made);
        $broken = $broken || (($laid === null) && isset($row['chain']));

        if ($laid !== null) {
            $kept[] = $laid;
        }
    }

    return array_values(array_filter($kept, function ($row) use ($broken) {
        return !$broken || !isset($row['chain']);
    }));
}

/**
 * A checked change of a run without what is the site's to say: the last look
 * before it is kept, whatever way it came.
 *
 * @param array $job
 * @param array $row  ws_changes_input()'s
 * @param int   $made the form of the record an earlier step of its chain makes
 * @return array|null null where nothing is left of it
 */
function ws_keeper_article_row($job, $row, $made = 0)
{
    $type = (string) $row['type'];
    $new = ($type === 'record_new') && ((string) $row['action'] === 'create');

    // The address of a page it makes is written from the title.
    if (($type === 'page_new') && ((string) $row['action'] === 'create')) {
        $to = array_column((array) $row['fields'], 'to', 'name');

        if ((trim((string) ($to['title'] ?? '')) !== '') && ((string) ($to['name'] ?? '') !== '')) {
            ws_keeper_article_left_log($job, array(lang('Page name')));
            $row['fields'] = array_values(array_filter((array) $row['fields'], function ($field) {
                return (string) $field['name'] !== 'name';
            }));
        }

        return $row;
    }

    if (!$new && !(in_array($type, array('form', 'record_translation'), true) && ((string) $row['action'] === 'update'))) {
        return $row;
    }

    $to = array_column((array) $row['fields'], 'to', 'name');
    $form = $new ? (int) ($to['form'] ?? 0) : (int) (((int) $row['record_id'] > 0) ? db_value("SELECT page_id FROM forms WHERE id = '" . (int) $row['record_id'] . "'") : $made);
    $of = ws_keeper_article_form($form, ws_keeper_article_closed($job));

    if (!$of) {
        return $row;
    }

    $own = $new ? ws_keeper_article_site_values($form, ws_keeper_article_closed($job)) : null;
    $texts = ($type === 'record_translation') ? ws_keeper_article_texts((int) $row['record_id'], $form, array_diff($of['names'], array_keys($of['writes']))) : array();
    $left = array();
    $fields = array();

    foreach ((array) $row['fields'] as $field) {
        $name = (string) $field['name'];
        $had = is_array($field['to'] ?? null) && $field['to'];

        if ($had && ($type === 'record_translation')) {
            $back = ws_keeper_article_back((array) ($field['from'] ?? array()), $field['to'], array_keys($texts), '');
            $left = array_merge($left, array_values(array_intersect_key($texts, array_flip($back['left']))));
            $field['to'] = $back['to'];
        } elseif ($had && ($name === 'answers')) {
            $laid = ws_keeper_article_laid($field['to'], $of, $own, function ($name) use ($form) {
                return ws_keeper_article_known($form, $name);
            }, (array) ($field['from'] ?? array()));
            $left = array_merge($left, $laid['left']);
            // An update carries the whole record: with the site's fields
            // gone, one that changes nothing else is none.
            $field['to'] = (!$new && $laid['left'] && ($laid['values'] == array_intersect_key((array) ($field['from'] ?? array()), $laid['values']))) ? array() : $laid['values'];
        } elseif ($had && ($name === 'files')) {
            $sorted = ws_keeper_article_files($field['to'], $of);
            $back = $new ? array('to' => $sorted['files'], 'left' => $sorted['left']) : ws_keeper_article_back((array) ($field['from'] ?? array()), $field['to'], $sorted['left'], null);
            $left = array_merge($left, $back['left']);
            $field['to'] = $back['to'];
        }

        // Only a record's answers are compared at the fields named there.
        if ($had && !$new && ($name === 'answers') && is_array($field['from'] ?? null)) {
            $field['from'] = array_intersect_key($field['from'], $field['to']);
        }

        if (!$had || $field['to']) {
            $fields[] = $field;
        }
    }

    ws_keeper_article_left_log($job, $left);

    return $fields ? array('fields' => $fields) + $row : null;
}
