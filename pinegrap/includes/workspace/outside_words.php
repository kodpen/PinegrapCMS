<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - whether an assistant's job knows words from outside the team: it
 * was started by them, its instruction was filled with them, or it read them
 * (a form record, a comment, a mail, a guest's message, a web page). Kept with
 * the job (outside_words of its config), so every later request of it sees it.
 * What is inside is listed here by name; anything not listed is outside.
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
 * What only the team writes: kinds of record, the starts of a flow, the kinds
 * of box whose values fill an instruction, and a job's tools; of a tool read
 * by kinds, its kinds. Pure.
 *
 * @return array records, starts, boxes, tools (names), kinds (tool => names)
 */
function ws_outside_words_inside()
{
    return array(
        'records' => array('page', 'page_text', 'product', 'product_group', 'variant_set', 'offer', 'file', 'folder', 'setting', 'translation'),
        'starts'  => array('manual', 'schedule'),
        'boxes'   => array('constants'),
        'tools'   => array('propose_change', 'write_translation', 'propose_page_text', 'propose_form', 'propose_record', 'propose_page', 'mark_checks', 'ask_question',
            'note_for_next_time', 'keeper_note', 'hand_over', 'set_wake', 'propose_rhythm', 'load_tools', 'read_memory', 'read_flow', 'draw_picture', 'draw_canvas', 'read_canvas', 'edit_canvas', 'read_3d_guide', 'draw_3d',
            'read_page', 'page_set', 'page_replace', 'page_insert', 'page_remove', 'page_css', 'page_rewrite', 'page_details', 'replace_text_many', 'find_components',
            'find_collections', 'read_recipe', 'check_design', 'place_component', 'bind_list', 'place_photo', 'draw_illustration', 'make_live_page', 'edit_live_page',
            'write_document', 'propose_task', 'add_task_note', 'propose_scheduled_action', 'draft_post',
            // Counts, with words of the page's own design alone (ws_mend_own()).
            'read_stuck_pages', 'name_stuck_cause'),
        'kinds'   => array(
            'read_module' => array('languages', 'translation_progress', 'translation_strings', 'glossary', 'forms', 'form_fields', 'calendar_events'),
            'read_site'   => array('pages', 'folders', 'menus', 'short_links', 'files', 'artifacts', 'products', 'products_picture_no_text', 'product_groups', 'product_attributes', 'inventory', 'offers'),
            'read_report' => array('top_content', 'vitals', 'seo_issues'),
            // Counts and ids; an opened record is outside (below).
            'read_watch'  => array('site_alerts', 'firewall_counts', 'backup_state', 'missing_pages', 'scheduled_jobs', 'sign_in_counts', 'file_integrity', 'update_state', 'orders_waiting'),
        ),
    );
}

/**
 * Whether a tool call of a job brings words from outside, by its name and
 * what it reads. Pure.
 */
function ws_outside_words_tool($name, $args)
{
    $inside = ws_outside_words_inside();

    if (in_array((string) $name, array('read_record', 'search_records', 'propose_bulk_change'), true)) {
        return !in_array(strtolower(trim((string) ($args['type'] ?? ''))), $inside['records'], true);
    }

    // A form record's translation: what it is answered quotes the record.
    if (($name === 'write_translation') && (strtolower(trim(is_scalar($args['type'] ?? null) ? (string) $args['type'] : '')) === 'form')) {
        return true;
    }

    // One record of the site's watchers opened: its text may be a visitor's.
    if (($name === 'read_watch') && (($args['id'] ?? '') !== '')) {
        return true;
    }

    if (isset($inside['kinds'][(string) $name])) {
        $kind = $args[($name === 'read_report') ? 'report' : 'kind'] ?? '';

        return !in_array(is_scalar($kind) ? strtolower(trim((string) $kind)) : '', $inside['kinds'][(string) $name], true);
    }

    return !in_array((string) $name, $inside['tools'], true);
}

/**
 * The owners of a text of the translation store (translation_uses.owner_type)
 * whose texts the team writes. A form record's (form_records) are not, nor is
 * an owner not named here; a picture's (file) are unless a form record holds
 * it (ws_outside_words_given()). Pure.
 *
 * @return string[]
 */
function ws_outside_words_team_texts()
{
    return array('page', 'page_seo', 'shared', 'menu', 'product', 'product_picture', 'product_form', 'product_group', 'attribute', 'offer', 'booking_service',
        'calendar_event', 'shipping_method', 'contact_group', 'campaign_profile', 'form', 'gallery_album', 'gallery_photo', 'file', 'ui');
}

/**
 * Whether a tool call brought words from outside, once its answer is there:
 * ws_outside_words_tool(), and for the texts of the translation store whose
 * they are. A row names the owner its neighbours and its earlier wording are
 * read from too (pg_tr_context()), so that owner says it for the whole row; a
 * text the team also uses is told by the team's owner. A picture's row is the
 * team's only where it says no form record holds the picture. Asked before the
 * answer is handed over. Pure.
 *
 * @param string $name
 * @param array  $args
 * @param mixed  $result the tool's answer
 * @return bool
 */
function ws_outside_words_given($name, $args, $result)
{
    if (ws_outside_words_tool($name, $args)) {
        return true;
    }

    if (((string) $name !== 'read_module') || (strtolower(trim((string) $args['kind'])) !== 'translation_strings')) {
        return false;
    }

    if (is_array($result) && isset($result['error'])) {
        return false;
    }

    $rows = is_array($result) ? ($result['read']['data'] ?? null) : null;

    foreach (is_array($rows) ? $rows : array(null) as $row) {
        $owner = $row['where']['owner_type'] ?? '';

        if (!in_array($owner, ws_outside_words_team_texts(), true) || (($owner === 'file') && (($row['where']['from_record'] ?? null) !== false))) {
            return true;
        }
    }

    return false;
}

/**
 * Does a call read one record by a number no record has? Such a record holds
 * no words, so the job is not marked for it; the caller answers the call
 * itself (ws_outside_words_missing_said()) and reads nothing. True only where
 * the database counted no row: an error, a kind that is not named here and a
 * call without a number are not known to be missing.
 *
 * @param string $name
 * @param array  $args
 * @return bool
 */
function ws_outside_words_missing($name, $args)
{
    $word = function ($key) use ($args) {
        return is_scalar($args[$key] ?? null) ? strtolower(trim((string) $args[$key])) : '';
    };
    $tables = array('form' => 'forms', 'order' => 'orders', 'contact' => 'contacts', 'comment' => 'comments');
    $id = (int) $word('id');
    $of = 0;

    if ((string) $name === 'read_record') {
        $table = $tables[$word('type')] ?? '';
    } else {
        $table = (((string) $name === 'read_module') && ($word('kind') === 'form_submissions')) ? 'forms' : '';
        // The form it is asked of: a record of another form is not found there.
        $of = (int) $word('of_id');
    }

    if (($table === '') || ($id <= 0)) {
        return false;
    }

    $count = db_value("SELECT COUNT(*) FROM " . $table . " WHERE id = '" . $id . "'" . (($of > 0) ? " AND page_id = '" . $of . "'" : ''));

    return is_numeric($count) && ((int) $count === 0);
}

/**
 * What a call by a number no record has is answered. The number of a form is
 * the number of the page it stands on, and is easily taken for a record's:
 * the answer says so and how that form's records are read, to a job whose
 * person may read form records. The first sentence is the one a record the
 * person may not see is answered with, so the two are not told apart.
 *
 * @param array  $job
 * @param string $name
 * @param array  $args a call ws_outside_words_missing() is true for
 * @return string
 */
function ws_outside_words_missing_said($job, $name, $args)
{
    $type = ((string) $name === 'read_module') ? 'form' : strtolower(trim((string) $args['type']));
    $id = (int) $args['id'];
    $said = 'There is no such record, or the person who asked may not see it.';

    if (($type !== 'form') || !isset(ws_ai_readable_types(ws_ai_viewer((int) $job['actor_id']))['form'])) {
        return $said;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/blog_form.php');
    $collections = function_exists('pg_coll_ready') && pg_coll_ready();
    $form = db_item("SELECT page.page_id" . ($collections ? ', custom_form_pages.collection' : '') . "
        FROM page LEFT JOIN custom_form_pages ON custom_form_pages.page_id = page.page_id
        WHERE page.page_id = '" . $id . "' AND " . pg_form_page_sql('page') . pg_designer_not_binned_sql('page.page_folder'));

    if (!$form) {
        return $said;
    }

    $home = !empty($form['collection']) || ($id === (int) pg_blog_form_page_id());

    return $said . ' ' . $id . ' is the number of a ' . ($home ? 'collection' : 'form') . ', not of a record: its records are read with '
        . ($home ? 'read_posts (home ' . $id . ') or ' : '') . 'search_records (type form).';
}

/**
 * Whether a job begins with words from outside: by what started its run, the
 * values its instruction is filled with and the records its list goes
 * through. An event is inside when its name begins with an inside kind of
 * record (product.updated); of the flow's variables, a number alone is. Pure.
 *
 * @param array  $run         ws_flow_runs: subject_type
 * @param array  $context     ws_flow_run_context(): trigger, event
 * @param array  $graph       the run's graph, its variables declared in it
 * @param string $instruction as the box holds it, its values not filled
 * @param string $list        the kind of record of its list, '' for none
 * @return bool
 */
function ws_outside_words_start($run, $context, $graph, $instruction, $list)
{
    $inside = ws_outside_words_inside();
    $subject = (string) ($run['subject_type'] ?? '');
    $start = (string) ($context['trigger'] ?? '');
    $about = explode('.', (string) ($context['event'] ?? ''))[0];

    if ((($subject !== '') && !in_array($subject, $inside['records'], true)) || (($list !== '') && !in_array($list, $inside['records'], true))
        || (!in_array($start, $inside['starts'], true) && !(($start === 'event') && in_array($about, $inside['records'], true)))) {
        return true;
    }

    $boxes = array_column((array) ($graph['nodes'] ?? array()), 'kind', 'id');
    preg_match_all(WS_STEP_VALUE_PATTERN, (string) $instruction, $values);

    foreach (array_filter($values[1], 'strlen') as $id) {
        if (!in_array((string) ($boxes[$id] ?? ''), $inside['boxes'], true)) {
            return true;
        }
    }

    // A variable of the flow is not placed inside, whoever wrote it last; a
    // number alone carries no words.
    foreach (ws_flow_variable_names_read((string) $instruction) as $name) {
        if (ws_flow_variable_kind_in($graph, $name) !== 'number') {
            return true;
        }
    }

    return false;
}

/**
 * Marks a job as one that knows words from outside.
 *
 * @param array $job
 * @param bool  $else they are not a web page's that the job's own list names
 *                    (site_keeper_after_web.php)
 * @param bool  $own  they are titles of the articles its duty wrote
 * @param string $record the one record they stand in (kind:id), '' for none
 */
function ws_outside_words_mark($job, $else = true, $own = false, $record = '')
{
    $marks = array('outside_words' => 1) + ($else ? array('outside_else' => 1) : array()) + ($own ? array('outside_own' => 1) : array());

    if (array_diff_key($marks, array_filter((array) json_decode((string) ($job['config'] ?? ''), true)))) {
        ws_assist_config_change((int) $job['id'], function ($config) use ($marks, $record) {
            // The first one stays: it is what makes the run wait.
            return $marks + $config + ((($record !== '') && empty($config['outside_else'])) ? array('outside_record' => $record) : array());
        });
    }
}

/**
 * Does a job know words from outside? Asked of the job as it is kept now, as
 * the call before may have marked it. A job done by an outside assistant, or
 * one that may search the web, reads where it is not seen, so it does.
 *
 * @param array $job ws_assist_jobs
 * @return bool
 */
function ws_outside_words_read($job)
{
    $config = json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) ($job['id'] ?? 0) . "'"), true);
    $assistant = (string) ($job['assistant'] ?? '');

    return !is_array($config) || !empty($config['outside_words']) || !empty($config['web_search'])
        || (($assistant !== 'ai') && (strpos($assistant, 'model:') !== 0));
}
