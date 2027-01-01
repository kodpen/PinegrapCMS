<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the "New page" area of an assistant's job (the "Complete
 * with an assistant" flow box): the change kinds page_new and
 * page_publish, the tool propose_page and the difference drawer of a new
 * page. A new page is a copy of the page the box names as its template
 * ("Template page" on the Permissions tab's row): the assistant writes
 * words into the template's text places and never its layout. The page is
 * always made as a draft, which keeps it out of the site, its site map and
 * search; with the box's "May publish" on, publishing it is a second
 * change after the draft (page_publish).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Template pages the Permissions tab offers at most. */
define('WS_ASSIST_PN_TEMPLATES_MAX', 200);

/** Texts of the page's content the drawer shows before "and N more". */
define('WS_ASSIST_PN_SHOWN', 6);

/** Pictures a proposal puts into a new page at most. */
define('WS_ASSIST_PN_PICTURES_MAX', 12);

/**
 * Loads the designer's functions this module calls.
 */
function ws_assist_pn_load()
{
    ws_assist_pt_load();

    if (!function_exists('_pg_cf_page_form_widgets')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
    }

    if (!function_exists('pg_coll_pages_page_fields')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_pages.php');
    }
}

/**
 * The text places of a template page: the words a visitor reads, by
 * "<node id>:<field>", as the page text area reads them
 * (ws_assist_pt_words()). Pure.
 *
 * @param array $tree pg_design_ai_tree()
 * @return array key => text
 */
function ws_assist_pn_places($tree)
{
    return ws_assist_pt_words($tree);
}

/**
 * The texts a job gives for a template's places, checked: every key one
 * of the places, a text not empty, and only the words changed (the tags,
 * links and values of the place stay, ws_assist_pt_keeps()). A place given
 * nothing keeps the template's words. $free names the one place whose
 * markup may change: an article's body, which a drafted post fills with its
 * own cleaned HTML (ai_post_pages.php). The sentence for the assistant when
 * one is wrong. Pure.
 *
 * @param array  $places ws_assist_pn_places()
 * @param mixed  $texts  key => text
 * @param string $free   a place's key, '' for none
 * @return array|string key => text
 */
function ws_assist_pn_texts($places, $texts, $free = '')
{
    if (!is_array($texts) || empty($texts)) {
        return 'texts: give the words for at least one of the template\'s text places.';
    }

    if (count($texts) > WS_ASSIST_PT_TEXTS_MAX) {
        return 'texts: at most ' . WS_ASSIST_PT_TEXTS_MAX . ' places.';
    }

    $out = array();

    foreach ($texts as $key => $text) {
        $key = (string) $key;

        if (!array_key_exists($key, (array) $places)) {
            return 'texts: "' . $key . '" is not a text place of the template. Use the keys it gave.';
        }

        $text = is_scalar($text) ? trim((string) $text) : '';

        if ($text === '') {
            return 'texts["' . $key . '"]: give the words, or leave the place out to keep the template\'s.';
        }

        if (mb_strlen($text) > WS_ASSIST_PT_TEXT_MAX) {
            return 'texts["' . $key . '"]: at most ' . WS_ASSIST_PT_TEXT_MAX . ' characters.';
        }

        if ((($free === '') || ($key !== (string) $free)) && !ws_assist_pt_keeps(array($key => (string) $places[$key]), array($key => $text))) {
            return 'texts["' . $key . '"]: write words only; keep the tags, links and {var:N} values the place has.';
        }

        $out[$key] = $text;
    }

    ksort($out);

    return $out;
}

/**
 * The template's tree with a form placed: every Custom Form block of the
 * template (a reference to one of $form_sids) shows the form instead,
 * where it stood; a template without one gets the form at its end. Pure.
 *
 * @param array $tree      the template's tree
 * @param int[] $form_sids the shared components of the tree that are Custom Form blocks
 * @param int   $sid       the block that shows the form
 * @param string $sname    its name
 * @return array the tree
 */
function ws_assist_pn_place_form($tree, $form_sids, $sid, $sname)
{
    $placed = false;
    $swap = function (&$node) use (&$swap, &$placed, $form_sids, $sid, $sname) {
        if (((string) ($node['type'] ?? '') === 'shared_ref') && in_array((int) ($node['props']['sharedId'] ?? 0), array_map('intval', (array) $form_sids), true)) {
            $node['props']['sharedId'] = (int) $sid;
            $node['props']['sharedName'] = (string) $sname;
            $placed = true;

            return;
        }

        foreach ((!empty($node['children']) && is_array($node['children'])) ? array_keys($node['children']) : array() as $n) {
            $swap($node['children'][$n]);
        }
    };

    $swap($tree);

    if (!$placed) {
        $tree['children'] = isset($tree['children']) && is_array($tree['children']) ? $tree['children'] : array();
        $tree['children'][] = array('_id' => 'sd_pn_form', 'type' => 'shared_ref', 'props' => array('sharedId' => (int) $sid, 'sharedName' => (string) $sname), 'children' => array());
    }

    return $tree;
}

/**
 * The fields the design save takes for the new page: always a draft and
 * never the home page, as "Add Page" makes one; a draft is kept off the
 * site, its site map and search, and returns to $folder when published.
 * Pure.
 *
 * @param array $values name (the address), title, description, folder
 * @param array $tree
 * @return array
 */
function ws_assist_pn_draft_fields($values, $tree)
{
    $fields = pg_coll_pages_page_fields((string) ($values['name'] ?? ''), (string) ($values['title'] ?? ''), (int) ($values['folder'] ?? 0), $tree, true);
    $fields['page_meta_description'] = (string) ($values['description'] ?? '');

    return $fields;
}

/**
 * Why a job may not publish the page it makes, '' when it may: only with
 * the box's "May publish" on, as a second change after the draft. Pure but
 * for the words.
 *
 * @param array $config ws_step_assist_normalize()
 * @param bool  $publish asked for
 * @return string
 */
function ws_assist_pn_publish_refusal($config, $publish)
{
    if (!$publish || !empty($config['publish'])) {
        return '';
    }

    return 'publish: "May publish" is off in this job, so the page opens as a draft and a person publishes it. Propose it without publish.';
}

/**
 * Whether a kind publishes, for the gate's line seven. Pure.
 *
 * @param string $type
 * @return bool
 */
function ws_assist_pn_publishes($type)
{
    return (string) $type === 'page_publish';
}

/**
 * Whether a job made this page itself, by its own applied new page. The
 * draft just made, whose change is not marked applied yet, comes with the
 * job as made_page (ws_assist_pn_publish_after()).
 *
 * @param array $job     ws_assist_jobs
 * @param int   $page_id
 * @return bool
 */
function ws_assist_pn_own_draft($job, $page_id)
{
    $making = ws_assist_pn_making();

    return ((int) $page_id > 0) && (((int) ($job['made_page'] ?? 0) === (int) $page_id) || (($making['page'] === (int) $page_id) && ($making['job'] === (int) ($job['id'] ?? 0)))
        || ((int) db_value("SELECT COUNT(*) FROM ws_ai_changes WHERE assist_job_id = '" . (int) ($job['id'] ?? 0) . "' AND record_type = 'page_new' AND action = 'create'
            AND status = 'applied' AND record_id = '" . (int) $page_id . "'") > 0));
}

/**
 * Why a publication waits for a person though "May publish" is on, for the
 * job's journal. '' for another change, or where nothing of this holds it.
 *
 * @param array $job    ws_assist_jobs
 * @param array $change ws_ai_changes, pending
 * @return string not_own | outside_words | ''
 */
function ws_assist_pn_held_why($job, $change)
{
    if (!ws_assist_pn_publishes((string) $change['record_type']) || empty(ws_assist_job_settings($job)['publish'])) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_after_web.php');

    if (ws_keeper_after_web_lets($job, $change)) {
        return '';
    }

    $own = ws_assist_pn_own_draft($job, (int) $change['record_id']) || (pg_user_id_is_keeper($job['actor_id'] ?? 0) && ws_keeper_after_web_draft($job, (int) $change['record_id']));

    return !$own ? 'not_own' : (ws_outside_words_read($job) ? 'outside_words' : '');
}

/**
 * The kinds of this area: a new page, made as a draft from the template,
 * and the draft put on the site. Neither field of a new page is read back
 * from the page (it is edited as any page once made); undo takes a draft
 * back to the Recycle Bin, and a published page back to the drafts. Pure
 * but for the words.
 *
 * @return array type => kind
 */
function ws_assist_pn_kinds()
{
    $max = array(0, 4294967295);

    return array(
        'page_new' => array(
            'label'    => lang('New page'),
            'area'     => 'pages',
            'right'    => '',
            'tag'      => 'page',
            'table'    => 'page',
            'key'      => 'page_id',
            'actions'  => array('create', 'delete'),
            'required' => array('title'),
            'names'    => array('page_title', 'page_name'),
            'fields'   => array(
                'title'       => array('text', 255, lang('Title'), ''),
                'name'        => array('text', 100, lang('Page name'), ''),
                'description' => array('long', 1000, lang('Meta description'), ''),
                'folder'      => array('int', $max, lang('Folder'), ''),
                'template'    => array('int', $max, lang('Template page'), ''),
                'form'        => array('int', $max, lang('Form'), ''),
                'words'       => array('words', array(WS_ASSIST_PT_TEXTS_MAX, WS_ASSIST_PT_TEXT_MAX), lang('The page\'s content'), ''),
                'publish'     => array('bool', 0, lang('Publish after the draft'), ''),
            ),
            // Pictures of the job in the template's places (assist_picture.php).
            'job'      => array(
                'pictures' => array('page_pictures', WS_ASSIST_PN_PICTURES_MAX, lang('Pictures'), ''),
            ),
            // The page goes to the Recycle Bin like any page.
            'create_reversible' => true,
        ),
        'page_publish' => array(
            'label'   => lang('Page publishing'),
            'area'    => 'pages', 'hint' => 'its draft',
            'right'   => '',
            'tag'     => 'page',
            'table'   => 'page',
            'key'     => 'page_id',
            'actions' => array('update'),
            'names'   => array('page_title', 'page_name'),
            'fields'  => array(
                'published' => array('bool', 0, lang('On the site'), '__pn_live'),
            ),
        ),
    );
}

/**
 * A page read for these kinds: whether it is on the site (neither a draft
 * nor in the Recycle Bin) and whether it is in the Recycle Bin.
 *
 * @param string $type
 * @param array  $row the page row
 * @return array
 */
function ws_assist_pn_record_of($type, $row)
{
    if (!in_array($type, array('page_new', 'page_publish'), true)) {
        return $row;
    }

    ws_assist_pn_load();
    $folder = db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $row['id'] . "'");
    $bin = function_exists('pg_recycle_bin_folder_ids') ? array_map('intval', (array) pg_recycle_bin_folder_ids()) : array();
    $row['__pn_binned'] = ($folder !== null) && ($folder !== false) && in_array((int) $folder, $bin, true);
    $row['__pn_live'] = ($folder !== null) && ($folder !== false) && !$row['__pn_binned'] && !pg_page_is_draft((int) $folder);

    return $row;
}

/**
 * Who may make, publish or take back a new page: a full designer
 * (administrator or designer), as for a page's words and a new form; a
 * made page's folder must be theirs to edit. Null for another kind.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $record_id
 * @return bool|null
 */
function ws_assist_pn_allowed($viewer, $type, $record_id)
{
    if (!in_array($type, array('page_new', 'page_publish'), true)) {
        return null;
    }

    // The Site keeper has no designer's right: its permission says what it makes.
    if (pg_user_id_is_keeper($viewer['id'] ?? 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_page.php');

        return ws_keeper_page_allowed($type, (int) $record_id);
    }

    if (!function_exists('pg_designer_is_full')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
    }

    if (!pg_designer_is_full($viewer)) {
        return false;
    }

    if ((int) $record_id <= 0) {
        return true;
    }

    $folder = db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $record_id . "'");

    return ($folder !== null) && ($folder !== false) && pg_folder_edit_access($folder, $viewer['id'], $viewer['role']);
}

/**
 * The Custom Form blocks a tree references: shared components whose
 * region is a custom form.
 *
 * @param array $tree
 * @return int[]
 */
function ws_assist_pn_form_sids($tree)
{
    $sids = array();
    $walk = function ($node) use (&$walk, &$sids) {
        if ((string) ($node['type'] ?? '') === 'shared_ref') {
            $sids[] = (int) ($node['props']['sharedId'] ?? 0);
        }

        foreach ((!empty($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
            $walk($child);
        }
    };

    $walk($tree);
    $sids = array_values(array_unique(array_filter($sids)));
    $out = array();

    foreach ($sids ? (array) db_items("SELECT id, system_region_config FROM shared_components WHERE id IN (" . implode(',', $sids) . ")") : array() as $row) {
        $config = json_decode((string) $row['system_region_config'], true);

        if (is_array($config) && ((string) ($config['regionType'] ?? '') === 'custom_form')) {
            $out[] = (int) $row['id'];
        }
    }

    return $out;
}

/**
 * The template page, '' when it may be one, else why not: a page of a
 * visual design, outside the Recycle Bin.
 *
 * @param int $page_id
 * @return array|string pg_design_ai_page() or the refusal
 */
function ws_assist_pn_template($page_id)
{
    ws_assist_pn_load();

    if ((int) $page_id <= 0) {
        return lang('The job names no template page: choose one on the New page row of its Permissions tab.');
    }

    $page = pg_design_ai_page((int) $page_id);

    return is_array($page) ? $page : lang('The template page is no page of a visual design any more: choose another on the Permissions tab.');
}

/**
 * A form a new page may show: a page holding a form of its own. Its name,
 * '' for none.
 *
 * @param int $page_id the form's page
 * @return string
 */
function ws_assist_pn_form_name($page_id)
{
    return ((int) $page_id > 0) ? (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '" . (int) $page_id . "' LIMIT 1") : '';
}

/**
 * Why a new page cannot be made, published or taken back, '' when it can.
 * Made: a template, its places, a folder the person edits, a form that is
 * there. Published: a draft nothing holds. Taken back: still a draft.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return string
 */
function ws_assist_pn_check($viewer, $type, $action, $record, $values)
{
    ws_assist_pn_load();

    // A page a person sent to the Recycle Bin is restored there, not
    // published or binned again from a proposal.
    if ((($type === 'page_publish') || ($action === 'delete')) && !empty($record['__pn_binned'])) {
        return lang('This page is in the Recycle Bin.');
    }

    if ($type === 'page_publish') {
        if (empty($values['published'])) {
            return '';
        }

        if (!empty($record['__pn_live'])) {
            return lang('This page is on the site already.');
        }

        // A draft an open experiment or release bundle holds stays a draft,
        // as the Page Design Studio's own save refuses it.
        $held = pg_experiment_variant_hold_message((int) ($record['id'] ?? 0), (string) ($record['page_name'] ?? ''));

        // So does one whose folder a person has to choose.
        return ($held !== '') ? $held : pg_page_draft_folder_said((int) ($record['id'] ?? 0), (string) ($record['page_name'] ?? ''))['refusal'];
    }

    if ($action === 'delete') {
        return !empty($record['__pn_live']) ? lang('This page is on the site now, so it is not taken back from here.') : '';
    }

    $template = ws_assist_pn_template((int) ($values['template'] ?? 0));

    if (!is_array($template)) {
        return $template;
    }

    // __article_body is set only by a drafted post's writer in this request
    // (ws_ai_post_pages_change()); a proposal carries the kind's fields
    // alone (ws_changes_input()), so a job's page keeps words only.
    $texts = ws_assist_pn_texts(ws_assist_pn_places(pg_design_ai_tree($template['tree_json'])), (array) ($values['words'] ?? array()), (string) ($values['__article_body'] ?? ''));

    if (is_string($texts)) {
        return lang('A text of this change is no longer on the template page. Ask the assistant again.');
    }

    if (!empty($values['pictures'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');

        if (array_diff_key((array) $values['pictures'], ws_assist_picture_places(pg_design_ai_tree($template['tree_json'])))) {
            return lang('A picture of this change has no place on the template page any more. Ask the assistant again.');
        }
    }

    if (!pg_folder_edit_access((int) ($values['folder'] ?? 0), $viewer['id'], $viewer['role'])) {
        return lang('You may not add pages to this folder.');
    }

    $form = (int) ($values['form'] ?? 0);

    if (($form > 0) && (ws_assist_pn_form_name($form) === '')) {
        return lang('The form this page shows is no longer there.');
    }

    // A template whose block holds a form of its own would give the copy
    // that form's fields as a form of its own: such a block shows a form
    // named here instead.
    if (($form <= 0) && !empty(_pg_cf_page_direct_forms((int) $template['page_id']))) {
        return lang('The template page holds a form of its own: name the form the new page shows.');
    }

    return '';
}

/**
 * The block that shows a form on another page: a copy of the form's own
 * Custom Form block with its source set to that form
 * (designer/custom-form-model.md, form_source existing), so its fields and
 * records stay the form's. Null when the form has no block.
 *
 * @param int $form_page the form's page
 * @param int $user_id
 * @return array|null id, name
 */
function ws_assist_pn_form_block($form_page, $user_id)
{
    $widgets = _pg_cf_page_direct_forms((int) $form_page) ?: _pg_cf_page_form_widgets((int) $form_page);

    if (empty($widgets)) {
        return null;
    }

    $name = (string) db_value("SELECT page_name FROM page WHERE page_id = '" . (int) $form_page . "'");

    return pg_shared_component_insert(array(
        'name'                 => (($name !== '') ? $name : 'form') . '-form-widget',
        'tree_json'            => (string) $widgets[0]['tree_json'],
        'system_region_config' => json_encode(array('regionType' => 'custom_form', 'form_source' => 'existing', 'form_id' => (int) $form_page, 'custom_form_page_id' => (int) $form_page)),
    ), (int) $user_id);
}

/**
 * Makes the draft, or takes it back. Made: the template's tree with the
 * texts written into its places (the page text area's way) and the form's
 * block placed, saved by the design save (pg_designer_save_page()) as a
 * new draft page of the template's design, at the next free address. With
 * publish asked, the second change follows (ws_assist_pn_publish_after()).
 * Taken back: the draft goes to the Recycle Bin (pg_recycle_page()).
 *
 * @param array      $viewer
 * @param string     $action create or delete
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id (the page), binned
 */
function ws_change_write_page_new($viewer, $action, $record, $values)
{
    ws_assist_pn_load();

    $fail = function ($error) use ($record) {
        return array('ok' => false, 'error' => $error, 'id' => is_array($record) ? (int) $record['id'] : 0);
    };

    if ($action === 'delete') {
        $refusal = ws_assist_pn_check($viewer, 'page_new', 'delete', $record, array());

        if (($refusal === '') && !ws_change_recycle_ready()) {
            $refusal = lang('This site has no Recycle Bin, so a page is not deleted from here.');
        }

        $binned = ($refusal === '') ? pg_recycle_page((int) $record['id'], $viewer) : array('status' => 'error', 'message' => $refusal);

        return ($binned['status'] === 'binned') ? array('ok' => true, 'error' => '', 'id' => (int) $record['id'], 'binned' => true) : $fail((string) $binned['message']);
    }

    $template = ws_assist_pn_template((int) ($values['template'] ?? 0));

    if (!is_array($template)) {
        return $fail($template);
    }

    // A job's page is a copy of the template its box names, whichever tool proposed it.
    $change = function_exists('ws_assist_up_in_hand') ? ws_assist_up_in_hand() : array();
    $job = (((int) ($change['assist_job_id'] ?? 0) > 0) && function_exists('ws_assist_job')) ? ws_assist_job((int) $change['assist_job_id']) : null;

    if ($job && ((int) ws_assist_job_settings($job)['template'] !== (int) $template['page_id'])) {
        return $fail(lang('The template page is not the one the job\'s box names.'));
    }

    // The Site keeper's page is held here, whoever applies it: at once, or by
    // a person's press on its card.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_page.php');
    $keeps = ws_keeper_page_is($change, $job) || pg_user_id_is_keeper($viewer['id'] ?? 0);

    if ($keeps) {
        $refused = ws_keeper_page_said(ws_keeper_page_why($job, $values, (int) ($change['id'] ?? 0)));

        if ($refused !== '') {
            return $fail($refused);
        }

        // Its address comes from the title, as a page's made by hand does.
        unset($values['name']);
    }

    $tree = pg_design_ai_tree($template['tree_json']);
    $index = pg_design_ai_index($tree);

    foreach ((array) ($values['words'] ?? array()) as $key => $text) {
        list($node, $name) = array_pad(explode(':', (string) $key, 2), 2, '');

        if (!isset($index[$node]) || ($name === '')) {
            return $fail(lang('A text of this change is no longer on the template page. Ask the assistant again.'));
        }

        $slot = &_pg_dai_at($tree, $index[$node]);
        pg_tr_field_set($slot['props'], $name, (string) $text);
        unset($slot);
    }

    if (!empty($values['pictures'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
        $tree = ws_assist_picture_placed($tree, $values['pictures'], (array) ($values['words'] ?? array()));

        if ($tree === null) {
            return $fail(lang('A picture of this change has no place on the template page any more. Ask the assistant again.'));
        }
    }

    $block = null;

    if ((int) ($values['form'] ?? 0) > 0) {
        $block = ws_assist_pn_form_block((int) $values['form'], (int) $viewer['id']);

        if ($block === null) {
            return $fail(lang('The form this page shows is no longer there.'));
        }

        $tree = ws_assist_pn_place_form($tree, ws_assist_pn_form_sids($tree), $block['id'], $block['name']);
    }

    $check = _validate_and_clean_tree_json(pg_designer_tree_encode($tree));
    $clean = empty($check['ok']) ? null : json_decode($check['cleaned_json'], true);

    // The form's block made above is the new page's alone: a page that is
    // not saved takes it back, so no unused block is left in the list.
    $unblock = function () use (&$block) {
        if (is_array($block) && ((int) $block['id'] > 0)) {
            db("DELETE FROM shared_components WHERE id = '" . (int) $block['id'] . "' LIMIT 1");
        }
    };

    if (!is_array($clean)) {
        $unblock();

        return $fail(lang('The page could not be read.'));
    }

    // Another page or address holding the name moves it on to the next free one.
    $base = ws_assist_fn_address(((string) ($values['name'] ?? '') !== '') ? (string) $values['name'] : (string) ($values['title'] ?? ''), 'page');
    $address = $base;

    for ($n = 2; pg_coll_pages_taken(array($address)) && ($n < 50); $n++) {
        $address = $base . '-' . $n;
    }

    // The save's Site Log line names who made the page; a job applying at
    // once runs with no one signed in, so the applying person lends a name.
    if (!isset($_SESSION) || !is_array($_SESSION)) {
        $_SESSION = array();
    }

    $lent = !isset($_SESSION['sessionusername']);

    if ($lent) {
        $_SESSION['sessionusername'] = ws_account_username($viewer['id']);
    }

    $fields = ws_assist_pn_draft_fields(array('name' => $address) + $values, pg_design_ai_tree($clean));
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

    try {
        pg_designer_new_page_let($keeps ? array((int) $template['style_id'], $fields) : null);
        $saved = pg_designer_save_page((int) $template['style_id'], $fields, $viewer);
    } finally {
        pg_designer_new_page_let(null);
    }

    if ($lent) {
        unset($_SESSION['sessionusername']);
    }

    if (empty($saved['ok']) || ((int) $saved['page_id'] <= 0)) {
        $unblock();

        return $fail(trim(implode(' ', (array) ($saved['errors'] ?? array()))) ?: lang('The operation failed.'));
    }

    $page_id = (int) $saved['page_id'];
    // A form inside a component of the template is shown on this page too.
    pg_cf_reconcile_page_form($page_id, (int) $viewer['id']);
    pg_announce('page.created', array('id' => $page_id, 'name' => $address));
    ws_change_log(lang(array('string' => 'Page ({var:1}) was made as a draft in the Workspace, on an assistant\'s proposal.', 'vars' => $address)));

    if (!empty($values['publish'])) {
        $up = ws_assist_up_in_hand();
        ws_assist_pn_making(array('job' => (int) ($up['assist_job_id'] ?? 0), 'page' => $page_id, 'change' => (int) ($up['id'] ?? 0)));
        ws_assist_pn_publish_after($page_id);
        ws_assist_pn_making(array());
    }

    return array('ok' => true, 'error' => '', 'id' => $page_id);
}

/**
 * The second change after the draft, when the proposal asked to publish
 * it: page_publish of the new page, kept beside the draft's own proposal
 * (the same request and card), checked as any proposal. The job's gate
 * then decides whether it is applied at once or waits for a person.
 *
 * @param int $page_id
 */
function ws_assist_pn_publish_after($page_id)
{
    $change = function_exists('ws_assist_up_in_hand') ? ws_assist_up_in_hand() : array();
    $request = ((int) ($change['request_id'] ?? 0) > 0) ? db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $change['request_id'] . "' LIMIT 1") : null;

    if (!is_array($request)) {
        return;
    }

    $checked = ws_changes_input(array(array('type' => 'page_publish', 'action' => 'update', 'id' => (int) $page_id,
        'fields' => array('published' => true), 'reason' => lang('The draft made just before is put on the site.'))), (int) $request['requested_by'], (int) $request['channel_id']);

    if (empty($checked['ok']) || empty($checked['rows'])) {
        return;
    }

    ws_changes_store($request, (int) $change['message_id'], $checked['rows']);

    // Applied at once where the job's permissions allow it.
    $job = function_exists('ws_assist_job') ? ws_assist_job((int) ($request['assist_job_id'] ?? 0)) : null;
    $row = $job ? db_item("SELECT * FROM ws_ai_changes WHERE request_id = '" . (int) $request['id'] . "' AND record_type = 'page_publish' AND record_id = '" . (int) $page_id . "' AND status = 'pending' ORDER BY id DESC LIMIT 1") : null;

    // The Site keeper's follows once the draft itself is written
    // (ws_keeper_after_web_follow()).
    if (is_array($row) && !pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        $was = ws_assist_applying();
        ws_assist_apply_at_once(array('made_page' => (int) $page_id) + $job, ws_ai_viewer((int) $job['actor_id']), $row, 0);
        ws_assist_applying($was);
    }
}

/**
 * The page whose making is still being written, while its publication is
 * asked: the journal names no page for it yet, and whoever reads the job anew
 * has no made_page.
 *
 * @param array|null $making job, page, change (ids), array() for none; null to read
 * @return array job, page, change
 */
function ws_assist_pn_making($making = null)
{
    static $now = array();

    if ($making !== null) {
        $now = $making;
    }

    return $now + array('job' => 0, 'page' => 0, 'change' => 0);
}

/**
 * What the proposal or the job that made a page did at once to put it on the
 * site, and still stands, newest first.
 *
 * @param array $change the page_new row of ws_ai_changes
 * @return array[] id
 */
function ws_assist_pn_own_publishing($change)
{
    $job_id = (int) ($change['assist_job_id'] ?? 0);

    return (array) db_items("SELECT id FROM ws_ai_changes WHERE (request_id = '" . (int) $change['request_id'] . "'" . (($job_id > 0) ? " OR assist_job_id = '" . $job_id . "'" : '') . ")
        AND record_type = 'page_publish' AND record_id = '" . (int) $change['record_id'] . "' AND status = 'applied'
        AND applied_by_kind IN ('" . implode("','", ws_agent_undo_kinds()) . "') ORDER BY decided_at DESC, id DESC");
}

/**
 * Why the undo of a new page would be refused for where the page is now, so
 * that a card offers none: a person put it on the site or into the Recycle
 * Bin since. The page its own job published comes off the site with the undo.
 *
 * @param array $change a row of ws_ai_changes
 * @return string the reason, '' where nothing holds it and for another kind
 */
function ws_assist_pn_undo_held($change)
{
    if ((string) $change['record_type'] !== 'page_new') {
        return '';
    }

    $record = ws_assist_pn_record_of('page_new', array('id' => (int) $change['record_id']));

    if ($record['__pn_live'] && ws_assist_pn_own_publishing($change)) {
        return '';
    }

    return ws_assist_pn_check(null, 'page_new', 'delete', $record, array());
}

/**
 * Takes a new page off the site before its creation is undone, where the
 * same proposal or job put it there at once: each such publishing is undone
 * as its own card's Undo does. A page a person published stays on the site,
 * and ws_assist_pn_check() then refuses the undo. A page the Recycle Bin
 * would not take is left as it is, so no half of the undo is done.
 *
 * @param array $viewer
 * @param array $change the page_new row of ws_ai_changes
 * @return string why the page cannot be taken back, '' when it can go on
 */
function ws_assist_pn_undo_publishing($viewer, $change)
{
    $page_id = (int) $change['record_id'];
    $rows = ws_assist_pn_own_publishing($change);

    if (empty($rows)) {
        return '';
    }

    ws_assist_pn_load();

    if (!ws_change_recycle_ready()) {
        return lang('This site has no Recycle Bin, so a page is not deleted from here.');
    }

    $held = pg_experiment_variant_hold_message($page_id, (string) db_value("SELECT page_name FROM page WHERE page_id = '" . $page_id . "'"));

    if ($held !== '') {
        return $held;
    }

    foreach ($rows as $row) {
        $undone = ws_agent_change_undo($viewer, (int) $row['id']);

        if (!$undone['ok']) {
            return (string) $undone['error'];
        }
    }

    return '';
}

/**
 * Puts a draft on the site, or takes it back off: the move the designs
 * list makes for a page (pg_page_draft_move()), to the folder the draft
 * returns to.
 *
 * @param array  $viewer
 * @param string $action update
 * @param array  $record
 * @param array  $values published
 * @return array ok, error, id
 */
function ws_change_write_page_publish($viewer, $action, $record, $values)
{
    ws_assist_pn_load();
    $id = (int) $record['id'];
    $on = !empty($values['published']);

    if ($on && !empty($record['__pn_binned'])) {
        return array('ok' => false, 'error' => lang('This page is in the Recycle Bin.'), 'id' => $id);
    }
    $folder = (int) db_value("SELECT page_folder FROM page WHERE page_id = '" . $id . "'");

    // Taking back the Site keeper's own publication is no change of the page by
    // a person, so its Undo still finds the page as the keeper left it.
    $kept = !$on && pg_user_id_is_keeper(db_value("SELECT page_user FROM page WHERE page_id = '" . $id . "'"));

    $said = $on ? pg_page_draft_folder_said($id, (string) ($record['page_name'] ?? '')) : array('refusal' => '', 'note' => '');

    if (!pg_page_draft_move($id, !$on, $folder, $kept ? null : (int) $viewer['id'])) {
        return array('ok' => false, 'error' => $on ? ($said['refusal'] ?: lang('The draft could not be published.')) : lang('The page could not be taken off the site.'), 'id' => $id);
    }

    if (function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    ws_change_log(lang(array('string' => $on ? 'Page ({var:1}) was published in the Workspace, on an assistant\'s proposal.' : 'Page ({var:1}) was taken back to the drafts in the Workspace.',
        'vars' => (string) db_value("SELECT page_name FROM page WHERE page_id = '" . $id . "'"))));

    if ($said['note'] !== '') {
        ws_change_log($said['note']);
    }

    return array('ok' => true, 'error' => '', 'id' => $id, 'notice' => $said['note'], 'kinds' => ws_change_said_kinds($said['note'], array('page' => $id)));
}

/**
 * The template pages the Permissions tab offers: pages of a visual design
 * outside the Recycle Bin and the drafts, in a folder the person edits, by
 * title.
 *
 * @param array $viewer
 * @return array[] id, label
 */
function ws_assist_pn_templates_offered($viewer)
{
    if (!function_exists('pg_multi_page_design_ready') || !pg_multi_page_design_ready()) {
        return array();
    }

    $off = array_map('intval', function_exists('pg_page_off_site_folder_ids') ? pg_page_off_site_folder_ids() : array());
    $rows = db_items("SELECT page.page_id, page.page_name, page.page_title, page.page_folder FROM page
        INNER JOIN style ON style.style_id = page.page_style AND style.style_layout = 'visual_designer'
        WHERE page.page_tree_json <> ''" . ($off ? " AND page.page_folder NOT IN (" . implode(',', $off) . ")" : '') . "
        ORDER BY page.page_title, page.page_name LIMIT " . (WS_ASSIST_PN_TEMPLATES_MAX * 2));
    $out = array();

    foreach ((array) $rows as $row) {
        if ((count($out) < WS_ASSIST_PN_TEMPLATES_MAX) && ws_viewer_folder_open($viewer, (int) $row['page_folder'])) {
            $out[] = array('id' => (int) $row['page_id'], 'label' => ((string) $row['page_title'] !== '') ? (string) $row['page_title'] : (string) $row['page_name']);
        }
    }

    return $out;
}

/**
 * What the Permissions tab needs for this area: the template pages and
 * the words of the template's chooser and the "May publish" switch.
 *
 * @param array $viewer
 * @return array templates, words
 */
function ws_assist_pn_offer($viewer)
{
    return array(
        'templates' => ws_assist_pn_templates_offered($viewer),
        'words'     => array(
            'template'      => lang('Template page'),
            'template_none' => lang('Choose a page'),
            'template_help' => lang('The new page is a copy of this page; the assistant writes only its words.'),
            'publish'       => lang('May publish'),
            'publish_help'  => lang('puts the draft it made on the site; not after reading words from outside, nor for an outside assistant or web search'),
        ),
    );
}

/**
 * propose_page for a job (assist_jobs.php), offered while the job may
 * propose a new page.
 *
 * @param array $changes type => actions the job may propose
 * @return array|null the tool, in the chat API's function format
 */
function ws_assist_pn_tool($changes)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_everyday_words.php');
    if (!in_array('create', (array) ($changes['page_new'] ?? array()), true)) {
        return null;
    }

    return array('type' => 'function', 'function' => array(
        'name'        => 'propose_page',
        'description' => 'Propose a new page, a copy of the job\'s template page with your words in its text places; its layout stays the template\'s. It is always made as a draft. Call it first without texts: the answer gives the template\'s text places, key => the template\'s words; then call it again with texts for those keys.',
        'parameters'  => array('type' => 'object', 'properties' => (object) array(
            'title'       => array('type' => 'string', 'description' => 'The page\'s title.'),
            'address'     => array('type' => 'string', 'description' => 'The page\'s address, plain letters and hyphens; the title\'s when left out.'),
            'description' => array('type' => 'string', 'description' => 'The meta description, at most 160 characters.'),
            'folder'      => array('type' => 'integer', 'description' => 'The folder id the page is published to; the template\'s when left out.'),
            'texts'       => array('type' => 'object', 'description' => 'Text place key => the words for it. A place left out keeps the template\'s words.'),
            'pictures'    => array('type' => 'object', 'description' => 'Picture place key => a picture made in this job (m1) or a photo {source, id}. A place left out keeps the template\'s.'),
            'form'        => array('type' => 'integer', 'description' => 'The page id of a form the page shows, such as one proposed with propose_form and made.'),
            'publish'     => array('type' => 'boolean', 'description' => 'Publish the page after the draft, only where the job may publish.'),
            'reason'      => array('type' => 'string', 'description' => ws_ai_reason_told()),
            'rule'        => array('type' => 'string', 'description' => 'Title of the memory entry whose rule this follows.'),
        ), 'required' => array('title')),
    ));
}

/**
 * The arguments of propose_page as propose_change calls of page_new, a
 * field each, in order; or the template's places when no texts are given
 * ('places'); or an error for the assistant. Pure but for nothing: the
 * template's places, the job's settings and the folder's are given.
 *
 * @param array $args     title, address, description, folder, texts, form, publish, reason, rule
 * @param array $config   ws_step_assist_normalize()
 * @param array $places   ws_assist_pn_places() of the template
 * @param int   $folder   the template's folder, for a page that names none
 * @param int[] $reach    the folders the area reaches, empty for any
 * @return array list of propose_change arguments, places, or error
 */
function ws_assist_pn_tool_args($args, $config, $places, $folder, $reach)
{
    $title = trim((string) preg_replace('/\s+/u', ' ', is_scalar($args['title'] ?? null) ? (string) $args['title'] : ''));

    if ($title === '') {
        return array('error' => 'title: give the page a title.');
    }

    if (mb_strlen($title) > 255) {
        return array('error' => 'title: at most 255 characters.');
    }

    $publish = ($args['publish'] ?? false) === true;
    $refusal = ws_assist_pn_publish_refusal($config, $publish);

    if ($refusal !== '') {
        return array('error' => $refusal);
    }

    if (empty($args['texts'])) {
        return array('places' => $places, 'note' => 'These are the template\'s text places. Call propose_page again with texts: {key: words} for the places this page needs.');
    }

    $texts = ws_assist_pn_texts($places, $args['texts']);

    if (is_string($texts)) {
        return array('error' => $texts);
    }

    $folder = (isset($args['folder']) && is_numeric($args['folder'])) ? (int) $args['folder'] : (int) $folder;

    if (!empty($reach) && !in_array($folder, array_map('intval', $reach), true)) {
        return array('error' => 'folder: this job makes pages only in its folder ' . (int) $reach[0] . ' and the folders under it.');
    }

    $values = array('title' => $title);
    $address = is_scalar($args['address'] ?? null) ? trim((string) $args['address']) : '';

    if ($address !== '') {
        $values['name'] = ws_assist_fn_address($address, 'page');
    }

    $description = is_scalar($args['description'] ?? null) ? trim((string) $args['description']) : '';

    if ($description !== '') {
        $values['description'] = $description;
    }

    $values += array('folder' => $folder, 'template' => (int) $config['template'], 'words' => $texts);

    if (!empty($args['pictures'])) {
        $values['pictures'] = $args['pictures'];
    }

    if ((int) ($args['form'] ?? 0) > 0) {
        $values['form'] = (int) $args['form'];
    }

    if ($publish) {
        $values['publish'] = true;
    }

    $out = array();

    // The rule followed is logged once, with the first field.
    foreach ($values as $field => $value) {
        $out[] = array('type' => 'page_new', 'action' => 'create', 'id' => 0, 'field' => $field, 'value' => $value,
            'reason' => (string) ($args['reason'] ?? ''), 'rule' => empty($out) ? (string) ($args['rule'] ?? '') : '');
    }

    return $out;
}

/**
 * Runs propose_page: the template read, the page checked, then each field
 * proposed as propose_change of the kind through the job's own runner, so
 * the gate, the limit and the log are the job's.
 *
 * @param array $row   the request
 * @param array $state the conversation, by reference
 * @param array $args
 * @return array what the assistant is told
 */
function ws_assist_pn_tool_run($row, &$state, $args)
{
    ws_assist_pn_load();

    $job = ws_assist_job((int) $row['assist_job_id']);

    if (!$job) {
        return array('error' => 'The job is no longer open.');
    }

    $config = ws_assist_job_settings($job);
    $template = ws_assist_pn_template((int) $config['template']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_page.php');

    if (ws_keeper_page_is(array(), $job)) {
        // Told before a word is written; asked again as the page is made.
        $why = ws_keeper_page_why($job, array('template' => (int) $config['template'], 'form' => (int) ($args['form'] ?? 0),
            'folder' => (int) ($config['scope']['page_new']['folder'] ?? 0), 'title' => is_scalar($args['title'] ?? null) ? (string) $args['title'] : ''));
        $refused = ws_keeper_page_said($why);

        if ($refused !== '') {
            ws_assist_log((int) $job['id'], 'refused', array('why' => 'keeper_page', 'about' => $why));

            return array('error' => $refused . ' Say so in the answer.');
        }

        unset($args['address']);
    }

    if (!is_array($template)) {
        return array('error' => $template . ' Say so in the answer.');
    }

    $narrowed = $config['scope']['page_new']['folder'] ?? 0;
    $reach = ((int) $narrowed > 0) ? ws_assist_folder_tree((int) $narrowed) : array();
    $start = in_array((int) $template['page_folder'], $reach, true) || empty($reach) ? (int) $template['page_folder'] : (int) $narrowed;
    $calls = ws_assist_pn_tool_args((array) $args, $config, ws_assist_pn_places(pg_design_ai_tree($template['tree_json'])), $start, $reach);

    if (isset($calls['error']) || isset($calls['places'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
        $places = isset($calls['places']) ? ws_assist_picture_places(pg_design_ai_tree($template['tree_json'])) : array();

        // Its pictures, by what they show now.
        return $calls + ($places ? array('picture_places' => $places) : array());
    }

    // A key that is no picture place is told before anything is proposed.
    if (!empty($args['pictures'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
        $given = ws_assist_picture_parts($args['pictures'], 'places');
        $places = ws_assist_picture_places(pg_design_ai_tree($template['tree_json']));

        if (($given === null) || array_diff_key($given, $places)) {
            return array('error' => 'pictures: give an object of picture place => picture. ' . ($places ? 'The template\'s picture places are: ' . implode(', ', array_keys($places)) . '.' : 'The template has no picture place.') . ' Nothing was proposed.');
        }
    }

    $form = (int) ($args['form'] ?? 0);

    if (($form > 0) && (ws_assist_pn_form_name($form) === '')) {
        return array('error' => 'form: page ' . $form . ' holds no form. Give the page id of a form that is made.');
    }

    // A turn of a list works on its record in hand; the new page is the
    // turn's own while it is proposed.
    $record = $state['record'] ?? null;
    $out = null;
    $before = $state['proposals'] ?? null;

    foreach ($calls as $call) {
        if ($record !== null) {
            $state['record'] = 'page_new:0';
        }

        $out = ws_assist_tool_run($row, $state, 'propose_change', $call);

        if ($record !== null) {
            $state['record'] = $record;
        }

        if (!empty($out['error'])) {
            // No half of a page is left behind: a job that applies its own
            // changes would make it without the field that was refused.
            if ($before === null) {
                unset($state['proposals']);
            } else {
                $state['proposals'] = $before;
            }

            return $out;
        }
    }

    return $out;
}

/**
 * The drawer of a new page, in place of the side by side one: its title,
 * "New page · <address> · opens as a draft" and the pill "New"; "The
 * page's content" (the texts written, the form it shows) beside "Page
 * information" (template, title, description, "In search: off (draft)");
 * "Publishing:", why, where it looked and the rule; the foot "Approve and
 * open the draft", "Edit" (the title and the description), "Dismiss" and,
 * while made (not undone), the draft's link. Pure but for the words.
 *
 * @param array  $data   ws_assist_diff_data()
 * @param array  $change ws_ai_changes (record_id, status, fields)
 * @param array  $names  template, form (their names), address (the page made)
 * @param string $url    the made page in the editor, '' before
 * @return array head, body, foot (markup)
 */
function ws_assist_pn_diff_html($data, $change, $names, $url)
{
    $values = array();

    foreach ((array) json_decode((string) $change['fields'], true) as $item) {
        $values[(string) ($item['name'] ?? '')] = $item['to'] ?? '';
    }

    $title = trim((string) ($values['title'] ?? ''));
    $description = trim((string) ($values['description'] ?? ''));
    $address = '/' . (((string) ($names['address'] ?? '') !== '') ? (string) $names['address'] : ws_assist_fn_address(((string) ($values['name'] ?? '') !== '') ? (string) $values['name'] : $title, 'page'));
    // Undone, the page is in the Recycle Bin: no draft to open.
    $made = ((int) $change['record_id'] > 0) && ((string) $change['status'] === 'applied');
    $state = $made ? lang('made as a draft') : (((string) $change['status'] === 'pending') ? lang('opens as a draft') : ws_assist_diff_status_text((string) $change['status']));
    $edit = !empty($data['may_edit']);
    $box = function ($label, $value, $long) use ($edit) {
        $named = ' aria-label="' . h(lang(array('string' => 'New value of {var:1}', 'vars' => $label))) . '" hidden';

        if (!$edit) {
            return '';
        }

        return $long ? '<textarea class="pg-input ws-diff-input" rows="3"' . $named . '>' . h($value) . '</textarea>'
            : '<input type="text" class="pg-input ws-diff-input" value="' . h($value) . '"' . $named . '>';
    };

    $head = '<div class="ws-diff-head">'
        . '<span class="pg-icon-tile pg-tone-blue" aria-hidden="true"><i class="bi bi-file-earmark-plus"></i></span>'
        . '<div class="ws-diff-head-text ws-diff-pane" data-field="title"><h5 class="drawer-title ws-diff-title" title="' . h($title) . '" data-ws-diff-shown>' . h(($title !== '') ? $title : lang('New page')) . '</h5>'
        . $box(lang('Title'), $title, false)
        . '<p class="pg-text-meta ws-diff-meta">' . h(lang('New page') . ' · ' . $address . ' · ' . $state) . '</p></div>'
        . '<div class="ws-diff-head-side"><span class="pg-pill pg-tone-violet">' . h(lang('New')) . '</span></div></div>';

    if (!empty($data['hidden'])) {
        $body = '<p class="pg-text-2 ws-diff-empty">' . h(lang('You may not read this record, so the values are not shown.')) . '</p>';
    } else {
        $texts = array_values(array_filter(array_map(function ($text) {
            return ws_change_plain_text($text);
        }, (array) ($values['words'] ?? array())), 'strlen'));
        $content = '';

        foreach (array_slice($texts, 0, WS_ASSIST_PN_SHOWN) as $n => $text) {
            $content .= ($n === 0) ? '<p class="ws-diff-line"><strong>' . h($text) . '</strong></p>' : '<p class="ws-diff-line">' . h(mb_strimwidth($text, 0, 160, '…')) . '</p>';
        }

        if (count($texts) > WS_ASSIST_PN_SHOWN) {
            $content .= '<p class="ws-diff-line pg-text-meta">' . h(lang(array('string' => 'and {var:1} more text{suffix:1}', 'vars' => count($texts) - WS_ASSIST_PN_SHOWN, 'suffix' => ((int) (count($texts) - WS_ASSIST_PN_SHOWN) === 1) ? '' : 's'))) . '</p>';
        }

        if ((string) ($names['form'] ?? '') !== '') {
            $content .= '<p class="ws-diff-line">' . h(lang('Form') . ' · ' . $names['form']) . '</p>';
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_card.php');

        foreach ((array) ($data['pictures'] ?? array()) as $sides) {
            $content .= ws_assist_picture_list_html($sides['to']);
        }

        $info = '<p class="ws-diff-line">' . h(lang('Template:')) . ' <strong>' . h((string) ($names['template'] ?? '')) . '</strong> <span class="pg-text-meta">' . h(lang('(copied from the chosen template)')) . '</span></p>'
            . '<p class="ws-diff-line">' . h(lang('Title:') . ' ' . $title) . '</p>'
            . '<div class="ws-diff-pane" data-field="description"><p class="ws-diff-line" data-ws-diff-shown>' . h(lang('Meta description:') . ' ' . (($description === '') ? lang('(empty)') : lang(array('string' => '{var:1} character{suffix:1}', 'vars' => mb_strlen($description), 'suffix' => (mb_strlen($description) === 1) ? '' : 's')))) . '</p>'
            . $box(lang('Meta description'), $description, true) . '</div>'
            . '<p class="ws-diff-line">' . h(lang('In search: off (draft)')) . '</p>';

        $body = '<div class="ws-diff-cols">'
            . '<section class="ws-diff-col"><h6 class="pg-field-label">' . h(lang('The page\'s content')) . '</h6><div class="ws-diff-text">' . $content . '</div></section>'
            . '<section class="ws-diff-col"><h6 class="pg-field-label">' . h(lang('Page information')) . '</h6><div class="ws-diff-text">' . $info . '</div></section></div>';

        $publish = !empty($values['publish'])
            ? lang('"May publish" is on. Approved, the page opens as a draft; publishing it is a second change after it.')
            : lang('"May publish" is off. Approved, the page opens as a draft; a person publishes it.');
        $notes = '';

        foreach (array(array(lang('Publishing:'), $publish), array(lang('Why:'), (string) $data['reason']), array(lang('Where it looked:'), implode(' · ', (array) $data['looked'])),
            array(lang('Rule followed:'), ((string) $data['rule'] !== '') ? '"' . $data['rule'] . '"' : '')) as $line) {
            if (trim($line[1]) !== '') {
                $notes .= '<p class="ws-diff-note"><strong>' . h($line[0]) . '</strong> ' . h($line[1]) . '</p>';
            }
        }

        foreach (array('warning', 'approvals') as $key) {
            $notes .= ((string) $data[$key] !== '') ? '<p class="pg-text-meta ws-diff-note">' . h($data[$key]) . '</p>' : '';
        }

        $body .= '<div class="ws-diff-notes">' . $notes . '</div>';
    }

    $foot = '';

    if (!empty($data['may_apply'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
        $foot .= '<button type="button" class="pg-button pg-button-fill" data-ws-diff="apply"' . ws_change_asks_attribute($data['asks'] ?? '') . '><i class="bi bi-check2" aria-hidden="true"></i>' . h(lang('Approve and open the draft')) . '</button>';
    }

    if ($edit) {
        $foot .= '<button type="button" class="pg-button pg-button-quiet" data-ws-diff="edit"><i class="bi bi-pencil" aria-hidden="true"></i>' . h(lang('Edit')) . '</button>'
            . '<button type="button" class="pg-button pg-button-fill" data-ws-diff="save" hidden>' . h(lang('Save')) . '</button>'
            . '<button type="button" class="pg-button pg-button-quiet" data-ws-diff="cancel" hidden>' . h(lang('Cancel')) . '</button>';
    }

    $foot .= ws_assist_diff_correct_html($data);

    if (empty($data['may_apply']) && ((string) $change['status'] !== 'pending') && !$made) {
        $foot .= '<span class="pg-text-meta">' . h(ws_assist_diff_status_text((string) $change['status'])) . '</span>';
    }

    $foot .= '<span class="flex-grow-1"></span>';

    if (!empty($data['may_dismiss'])) {
        $foot .= '<button type="button" class="pg-button pg-button-ghost" data-ws-diff="dismiss">' . h(lang('Dismiss')) . '</button>';
    }

    if ($made && ($url !== '')) {
        $foot .= '<a class="pg-button pg-button-ghost" href="' . h($url) . '" target="_blank" rel="noopener" data-ws-diff="open">' . h((string) $data['open']) . '</a>';
    }

    return array('head' => $head, 'body' => $body, 'foot' => $foot);
}

/**
 * The drawer of a proposal when it is a new page (ws_assist_diff()), null
 * for any other.
 *
 * @param array $data ws_assist_diff_data()
 * @return array|null head, body, foot
 */
function ws_assist_pn_diff($data)
{
    $change = db_item("SELECT record_type, record_id, status, fields FROM ws_ai_changes WHERE id = '" . (int) $data['change_id'] . "' LIMIT 1");

    if (!is_array($change) || ((string) $change['record_type'] !== 'page_new')) {
        return null;
    }

    if (!function_exists('pg_page_edit_url')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
    }

    $values = array();

    foreach ((array) json_decode((string) $change['fields'], true) as $item) {
        $values[(string) ($item['name'] ?? '')] = $item['to'] ?? '';
    }

    $template = (int) ($values['template'] ?? 0);
    $page = ((int) $change['record_id'] > 0) ? pg_page_edit_row((int) $change['record_id']) : false;
    $names = array(
        // A page without a title is named by its address, as the Permissions tab offers it.
        'template' => ($template > 0) ? pg_row_own_name((string) db_value("SELECT IF(page_title <> '', page_title, page_name) FROM page WHERE page_id = '" . $template . "'"), $template) : '',
        'form'     => ws_assist_pn_form_name((int) ($values['form'] ?? 0)),
        'address'  => is_array($page) ? pg_row_own_name((string) db_value("SELECT page_name FROM page WHERE page_id = '" . (int) $change['record_id'] . "'"), (int) $change['record_id']) : '',
    );
    $url = is_array($page) ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_page_edit_url($page) : '';

    return ws_assist_pn_diff_html($data, $change, $names, $url);
}

/**
 * The picture places of a template: its pictures by their node, each with
 * its alternative text. One that shows a record's own picture is none. Pure.
 *
 * @param array $tree pg_design_ai_tree()
 * @return array node id => alternative text
 */
function ws_assist_picture_places($tree)
{
    ws_assist_pn_load();
    $nodes = array();
    $out = array();
    _pg_dai_collect($tree, $nodes);

    foreach ($nodes as $id => $node) {
        if (_pg_dai_owns_attr($node, 'src') && empty($node['props']['_bindings']['src'])) {
            $alt = $node['props']['alt'] ?? '';
            $out[(string) $id] = is_scalar($alt) ? trim((string) $alt) : '';
        }
    }

    return $out;
}

/**
 * The tree of a new page with its pictures in their places: the address, the
 * alternative text and, where the place names a size, the picture's own.
 * Pure but for the designer's tree functions.
 *
 * @param array $tree
 * @param array $pictures node id => url, alt, width, height
 * @param array $words    "<node id>:<field>" => the words the change gives
 * @return array|null null when a place is no longer on the template
 */
function ws_assist_picture_placed($tree, $pictures, $words = array())
{
    ws_assist_pn_load();
    $index = pg_design_ai_index($tree);
    $places = ws_assist_picture_places($tree);

    foreach ((array) $pictures as $id => $picture) {
        if (!isset($index[$id], $places[$id]) || !is_array($picture) || ((string) ($picture['url'] ?? '') === '')) {
            return null;
        }

        $slot = &_pg_dai_at($tree, $index[$id]);
        $slot['props']['src'] = (string) $picture['url'];
        // Words the change gives for the place stay.
        $slot['props']['alt'] = isset($words[$id . ':alt']) ? (string) $words[$id . ':alt'] : (string) ($picture['alt'] ?? '');
        unset($slot['props']['srcset'], $slot['props']['sizes']);

        foreach (array('width', 'height') as $side) {
            if (is_numeric($slot['props'][$side] ?? null) && ((int) ($picture[$side] ?? 0) > 0)) {
                $slot['props'][$side] = (string) (int) $picture[$side];
            }
        }

        unset($slot);
    }

    return $tree;
}
