<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel actions - the visual designer, and the page styles and designer
 * regions the LiveSite migration reads.
 *
 *   get_designer_regions             the designer regions (LiveSite migration)
 *   get_styles                       the page styles (LiveSite migration)
 *   update_toolbar_properties        the front-end toolbar's open or closed
 *                                    state, in the session
 *   designer                         the visual designer's endpoint and its
 *                                    sub-actions
 *   designer_file                    the visual designer's new CSS/JS/JSON
 *                                    files
 *   dynamic_region_code              a dynamic region's PHP code, read and
 *                                    saved from the visual designer's code
 *                                    tab
 *   layout_code                      a page's custom layout (PHP), read,
 *                                    regenerated and saved from the visual
 *                                    designer's code tab
 *
 * Called by pg_panel_dispatch() (includes/panel/actions.php); see that file
 * for the contract.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_PANEL_ACTIONS')) {
    exit;
}

function pg_panel_get_designer_regions($request, $action)
{
    $sql_content = "";

    if (!empty($request['content'])) {
        $sql_content = ", cregion_content AS content";
    }

    // The LiveSite migration sends only "content"; a missing or non-text
    // search means no filter.
    $search = (isset($request['search']) && is_scalar($request['search'])) ? (string) $request['search'] : '';

    $sql_search = "";

    if ($search != '') {
        $sql_search = "AND (cregion_name LIKE '%" . escape(escape_like($search)) . "%')";
    }

    $designer_regions = db_items(
        "SELECT
                cregion_id AS id,
                cregion_name AS name
                $sql_content
            FROM cregion
            WHERE
                (cregion_designer_type = 'yes')
                $sql_search
            ORDER BY cregion_timestamp DESC"
    );

    $response = array(
        'status' => 'success',
        'designer_regions' => $designer_regions
    );

    echo encode_json($response);
    exit();
}

// The Migration screen of another site reads the visual designs with a user
// name and a password in the body; the general gate lets only a designer or
// an administrator in, as turning a design into a template.
function pg_panel_get_designs($request, $action)
{
    respond(array(
        'status'  => 'success',
        'designs' => pg_migration_export_designs(),
    ));
}

function pg_panel_get_styles($request, $action)
{
    $sql_code = "";

    if (!empty($request['code'])) {
        $sql_code = "style_code AS code,";
    }

    $sql_where = "";

    if (($request['type'] ?? '') != '') {
        $sql_where .= "WHERE (style_type = '" . escape($request['type']) . "')";
    }

    if (($request['search'] ?? '') != '') {
        if ($sql_where == '') {
            $sql_where .= "WHERE ";
        } else {
            $sql_where .= " AND ";
        }

        $sql_where .= "(style_name LIKE '%" . escape(escape_like($request['search'])) . "%')";
    }

    $styles = db_items(
        "SELECT
                style_id AS id,
                style_name AS name,
                style_type AS type,
                style_layout AS layout,
                style_empty_cell_width_percentage AS empty_cell_width_percentage,
                $sql_code
                style_head AS head,
                social_networking_position,
                additional_body_classes,
                collection,
                layout_type
            FROM style
            $sql_where
            ORDER BY style_timestamp DESC"
    );

    // Loop through the styles in order to get cells for system styles.
    foreach ($styles as $key => $style) {
        // If this style is a system style, then get cells.
        if ($style['type'] == 'system') {
            $cells = db_items(
                "SELECT
                        area,
                        `row`, # Backticks for reserved word.
                        col,
                        region_type,
                        region_name
                    FROM system_style_cells
                    WHERE style_id = '" . $style['id'] . "'"
            );

            $styles[$key]['cells'] = $cells;
        }
    }

    $response = array(
        'status' => 'success',
        'styles' => $styles
    );

    echo encode_json($response);
    exit();
}

function pg_panel_update_toolbar_properties($request, $action)
{
    // Exempt from the general gate, so the session is checked here, with
    // the general gate's own refusal.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    validate_token();

    $_SESSION['software']['toolbar_enabled'] = (bool) ($request['enabled'] ?? false);

    respond(array('status' => 'success'));
}

/**
 * Whether this person may read a page's revisions: the page exists and they
 * may edit it. pg_designer_page_access() answers 'edit' to a designer for
 * any id, so the row is asked for first.
 *
 * @param int   $page_id
 * @param array $user
 * @return bool
 */
function pg_designer_revision_page_ok($page_id, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

    $page_id = (int)$page_id;
    if ($page_id <= 0 || !db_value("SELECT COUNT(*) FROM page WHERE page_id = '$page_id'")) {
        return false;
    }
    return pg_designer_page_access($page_id, $user) === 'edit';
}

function pg_panel_designer($request, $action)
{
    // VISUAL DESIGNER — PAGE TABS
    // Internal endpoint for the multi-page designer. Session + token auth,
    // same gate as the editor screens themselves (designer = role <= 1).

    // Kept global: helpers read the session user and the folder list
    // through `global`; see includes/panel/actions.php.
    global $user, $folders_that_user_has_access_to;

    validate_token();
    $user = validate_user();
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

    $sub = isset($request['sub_action']) ? $request['sub_action'] : '';

    // Content changes that wait for approval, as the page's tab shows them
    // (includes/fn/content_proposals.php): every role that opens the editor,
    // each reading or changing only what is their own.
    if (in_array($sub, array('content_change_state', 'content_change_withdraw', 'content_change_seen'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');
        respond(pg_content_proposals_studio($sub, $request, $user));
    }

    // A content-level operator (manager, user) gets the endpoints the
    // editor needs to READ a page and to work inside it. Everything that
    // shapes the design — adding, detaching or deleting pages, saving a
    // theme, rewriting a shared component — stays with designers.
    //
    // The list is an allow-list on purpose: a new endpoint is closed
    // until somebody decides it is safe, which is the right default for
    // a file that grows an action a month.
    // The refusal is JSON, not validate_area_access(): that answers with
    // an HTML error page, and every caller here is waiting for JSON — it
    // would read the page as "unexpected token <" and show the operator
    // nothing about why the button did nothing.
    if (!pg_designer_is_full($user)) {
        $content_ok = array('presence', 'leave', 'lock_release', 'note_save', 'notes_fetch',
                            'page_load', 'seo_check', 'import_fragment', 'activity_list',
                            'form_fields', 'preview_widgets', 'preview_widgets_batch', 'preview_records', 'widget_ghosts', 'legacy_region_preview',
                            'revisions_list', 'revision_get', 'prototype_map');
        // The "Clicks" layer's figures: the sub action asks the Visitors
        // right itself.
        $content_ok[] = 'page_clicks';
        $content_ok[] = 'page_clicks_records';
        // The Prototype view's Visitors lens: the same right, asked by the
        // sub action; pages hidden from the operator are left out.
        $content_ok[] = 'prototype_visitors';
        // My library: the content roles see the items and add a copy; the
        // calls check pg_library_may() themselves.
        $content_ok[] = 'library_list';
        $content_ok[] = 'library_prepare';
        // A bound element's row "Edit this record's content" / "Open the
        // record": the answer checks the record's own rights.
        $content_ok[] = 'preview_record_open';
        // The Pages window's "Content" tab: the read lists only the
        // collections whose records the person may edit on their own screen.
        $content_ok[] = 'content_records';
        // The "New post" window of that tab: its read and the address
        // asked as the Title is typed, and "Create and write"; each checks
        // the record's own rights (includes/fn/record_new.php).
        $content_ok[] = 'record_new_read';
        $content_ok[] = 'record_new_address';
        $content_ok[] = 'record_new_create';
        if (pg_designer_access($user) === PG_DESIGNER_ACCESS_NONE
            || !in_array($sub, $content_ok, true)) {
            respond(array('status' => 'error', 'message' => lang('Permission denied.')));
        }
    }

    // Collaboration endpoints all speak the same two parameters, so they
    // are resolved once rather than in each branch.
    if (in_array($sub, array('presence', 'leave', 'lock_release', 'note_save', 'notes_fetch'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');
    }

    // Page changes proposed by an assistant (includes/designer_ai.php):
    // asking, waiting, applying onto the tab, a request's set of page
    // proposals applied or taken back together. Designers only - the list
    // above does not open them to a content-level operator. The answer is
    // JSON whatever PHP reports on the way (pg_error_json_action()): the
    // editor reads it with JSON.parse().
    if (in_array($sub, array('ai_state', 'ai_give', 'ai_ask', 'ai_console_result', 'ai_look_check', 'ai_attach_folder', 'ai_attach_check', 'ai_picture_take', 'ai_screen', 'ai_status', 'ai_short', 'ai_cancel', 'ai_compress', 'ai_earlier', 'ai_new_conversation', 'ai_apply', 'ai_apply_page', 'ai_preview', 'ai_preview_page', 'ai_dismiss',
                            'ai_set', 'ai_set_apply', 'ai_set_revert', 'ai_check_tree', 'ai_check_save', 'ai_tab_open'), true)) {
        respond(pg_error_json_action(function () use ($sub, $request, $user) {
            require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/panel/sent_once.php');

            // A request asked again after its answer was lost (ai_ask) is
            // given that answer; the others run as they are.
            return pg_panel_sent_once($sub, $request, (int) $user['id'], function () use ($sub, $request, $user) {
                return pg_design_ai_panel($sub, $request, $user);
            });
        }, array('status' => 'error', 'code' => 'server_error', 'message' => pg_error_json_action_sentence())));
    }

    // My library (includes/fn/designer_library.php): the Blocks list's
    // group, "Save to my library", a copy added to a page and "Manage
    // library" (rename, move to a group, order, delete).
    if (in_array($sub, array('library_list', 'library_save', 'library_prepare',
                             'library_rename', 'library_move', 'library_order', 'library_delete'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_library.php');
        respond(pg_library_editor($sub, $request, $user));
    }

    // A live page's new version (includes/fn/page_versions.php): started
    // from a live tab with that tab's state, discarded from its draft's tab.
    // Designers only: the list above does not open them to a content-level
    // operator, and the module asks the bundle's right again.
    if ($sub === 'version_start') {
        $nv_page = isset($request['page']) ? $request['page'] : null;
        if (is_string($nv_page)) $nv_page = json_decode($nv_page, true);
        respond(pg_page_version_start(isset($request['page_id']) ? (int)$request['page_id'] : 0,
            is_array($nv_page) ? $nv_page : null, $user));
    }
    if ($sub === 'version_discard') {
        respond(pg_page_version_discard(isset($request['page_id']) ? (int)$request['page_id'] : 0, $user));
    }
    // Publish of a version's draft from the Publish sheet; `replace` is
    // "Replace anyway" for a live page changed since the version started;
    // `session_key` is the editor's, whose own page locks do not count.
    if ($sub === 'version_publish') {
        respond(pg_page_version_publish(isset($request['page_id']) ? (int)$request['page_id'] : 0, $user,
            !empty($request['replace']), isset($request['session_key']) ? (string)$request['session_key'] : ''));
    }

    switch ($sub) {

        // ── PRESENCE ─────────────────────────────────────────────────
        // One call does everything the editor needs on a heartbeat: says
        // this tab is alive, claims (or renews) the lock on the page it
        // is showing, and reports back who else is here and whether this
        // tab may edit. One round trip because it runs every twenty
        // seconds in every open editor — three would be three times the
        // load for the same answer.
        case 'presence':
            $co_key   = isset($request['session_key']) ? (string)$request['session_key'] : '';
            $co_style = isset($request['style_id'])    ? (int)$request['style_id']       : 0;
            $co_page  = isset($request['page_id'])     ? (int)$request['page_id']        : 0;
            require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');
            // A page this person may not edit is no page here: its lock is
            // neither taken nor kept, so who may edit it finds it free. The
            // save refuses the page by the same right.
            if ($co_page > 0 && pg_designer_page_access($co_page, $user) !== 'edit') {
                pg_collab_release_page($co_key, $co_page);
                $co_page = 0;
            }
            if (!pg_collab_ready()) {
                // No schema yet: the editor behaves exactly as it did
                // before this feature existed.
                respond(array('status' => 'success', 'ready' => false,
                              'may_edit' => true, 'peers' => array(), 'holder' => null));
            }
            pg_collab_beat($co_key, $co_style, $co_page, $user['id']);
            // A designer's editor hears of prototype comments on this
            // design through the newest comment's id; a content operator
            // never reads them.
            $co_proto = pg_designer_is_full($user) && pg_proto_comments_ready();
            // `takeover`: this person's OTHER tab holds the page and they
            // asked for it here. The claim evicts a holder only when it
            // is the same user — the flag cannot take a page from
            // somebody else.
            $co_take = !empty($request['takeover']);
            $co_lock = ($co_page > 0)
                ? pg_collab_claim_page($co_key, $co_page, $co_style, $user['id'], $co_take)
                : array('held' => true, 'holder' => null);
            $co_holder = null;
            if (!$co_lock['held'] && is_array($co_lock['holder'])) {
                $co_brief  = pg_collab_user_brief($co_lock['holder']['user_id']);
                $co_holder = array(
                    'user_id' => (int)$co_lock['holder']['user_id'],
                    'name'    => $co_brief['name'],
                    'avatar'  => $co_brief['avatar'],
                    'since'   => (int)$co_lock['holder']['acquired_at'],
                );
            }
            // `since`: when this tab's lock was taken. It differs from the one
            // the tab knows after the lock was away (lapsed, taken over, handed
            // back), and only then is the stored page compared with the one the
            // tab holds: `changed`, the page was written meanwhile.
            $co_since   = ($co_lock['held'] && is_array($co_lock['holder'])) ? (int)$co_lock['holder']['acquired_at'] : 0;
            $co_changed = false;
            if ($co_since > 0 && isset($request['base_hash']) && $co_since !== (int)(isset($request['since']) ? $request['since'] : 0)) {
                $co_changed = pg_page_base_is_stale($co_page, (string)$request['base_hash'], pg_page_tree_json($co_page));
            }
            respond(array(
                'status'   => 'success',
                'ready'    => true,
                'may_edit' => (bool)$co_lock['held'],
                'since'    => $co_since,
                'changed'  => $co_changed,
                'holder'   => $co_holder,
                'peers'    => pg_collab_peers($co_key, $co_style, pg_designer_is_full($user) ? null : pg_designer_pages_open($user)),
                'beat'     => PG_COLLAB_BEAT,
                // page_id => when a note was last written there. The
                // editor compares this with what it already has and only
                // asks for the notes of a page whose number moved.
                'notes'    => pg_designer_is_full($user) ? pg_collab_note_stamps($co_style)
                                  : array_intersect_key(pg_collab_note_stamps($co_style), pg_designer_pages_open($user)),
            ) + ($co_proto ? array('proto_comments' => pg_proto_comments_style_stamp($co_style)) : array()));
            break;

        // ── PROTOTYPE COMMENTS ───────────────────────────────────────
        // The designer's Comments list of a design (all its links and draft
        // pages) and what the list does with a thread. Designers only: the
        // content operator's allow-list above does not name them.
        case 'proto_comments':
            $pc_style = isset($request['style_id']) ? (int)$request['style_id'] : 0;
            if (!pg_proto_comments_ready() || $pc_style <= 0) {
                respond(array('status' => 'error', 'message' => lang('Invalid ID.')));
            }
            respond(array(
                'status' => 'success',
                'stamp'  => pg_proto_comments_style_stamp($pc_style),
                'pages'  => pg_proto_comments_list_of_style($pc_style),
                // "Make a task" is drawn only with the Workspace on, for a
                // member of its team.
                'task'   => pg_proto_comment_task_offered_to($user),
            ));
            break;

        // The Comments tab came in sight with something new on it: the bell
        // rows of the design's comments and verdicts are read. The list is
        // also fetched for the count alone, so fetching it reads nothing.
        case 'proto_comments_seen':
            pg_proto_comments_bell_seen(isset($request['style_id']) ? (int)$request['style_id'] : 0, $user);
            respond(array('status' => 'success'));
            break;

        // "Make a task" on a thread: the designer's own Workspace task about
        // the comment; the list does not change, so the answer is the task.
        case 'proto_comment_task':
            $pc_task = pg_proto_comment_task_open($user, isset($request['comment_id']) ? (int)$request['comment_id'] : 0, isset($request['style_id']) ? (int)$request['style_id'] : 0);
            if (!$pc_task['ok']) {
                respond(array('status' => 'error', 'message' => $pc_task['error']));
            }
            respond(array('status' => 'success', 'task_id' => $pc_task['task_id']));
            break;

        case 'proto_comment_answer':
        case 'proto_comment_resolve':
        case 'proto_comment_delete':
            $pc_style = isset($request['style_id']) ? (int)$request['style_id'] : 0;
            // The Share prototype dialog's "Delete comments" names a link
            // instead of a comment: every comment of that link, which must
            // be one of the design named.
            if (($sub === 'proto_comment_delete') && !empty($request['link_id'])) {
                $pc_gone = pg_proto_comments_delete_link_of_design((int)$request['link_id'], $pc_style, (string)$user['username']);
                if ($pc_gone === null) {
                    respond(array('status' => 'error', 'message' => lang('The link could not be found.')));
                }
                respond(array(
                    'status'  => 'success',
                    'deleted' => $pc_gone,
                    'stamp'   => pg_proto_comments_style_stamp($pc_style),
                    'pages'   => pg_proto_comments_list_of_style($pc_style),
                ));
            }
            $pc_row = pg_proto_comment_get(isset($request['comment_id']) ? (int)$request['comment_id'] : 0);
            // The comment must be one of the design the list was asked for.
            if (!$pc_row || (int)$pc_row['style_id'] !== $pc_style) {
                respond(array('status' => 'error', 'message' => lang('This comment is no longer there.')));
            }
            $pc_ok = false;
            if ($sub === 'proto_comment_answer') {
                require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');
                $pc_brief = pg_collab_user_brief($user['id']);
                $pc_ok = pg_proto_comment_answer($pc_row['id'], isset($request['text']) ? $request['text'] : '', $user['id'], $pc_brief['name']) > 0;
                if (!$pc_ok) {
                    respond(array('status' => 'error', 'message' => lang('Write an answer of at most 1,000 characters.')));
                }
            } elseif ($sub === 'proto_comment_resolve') {
                $pc_ok = pg_proto_comment_resolve($pc_row['id'], $user['id'], !empty($request['resolved']));
            } else {
                $pc_ok = pg_proto_comment_delete($pc_row['id']) > 0;
            }
            if (!$pc_ok) {
                respond(array('status' => 'error', 'message' => lang('Sorry, we could not accept your request.')));
            }
            respond(array(
                'status' => 'success',
                'stamp'  => pg_proto_comments_style_stamp($pc_style),
                'pages'  => pg_proto_comments_list_of_style($pc_style),
            ));
            break;

        // Closing the editor. Explicit so the next person does not have to
        // wait out the staleness window; a crash still resolves on its own.
        case 'leave':
            require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');
            pg_collab_leave(isset($request['session_key']) ? (string)$request['session_key'] : '');
            respond(array('status' => 'success'));
            break;

        // Switching to another tab inside the editor: drop the lock on the
        // page being left before claiming the next one, so a colleague can
        // pick it up immediately.
        case 'lock_release':
            require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');
            pg_collab_release_page(
                isset($request['session_key']) ? (string)$request['session_key'] : '',
                isset($request['page_id']) ? (int)$request['page_id'] : 0);
            respond(array('status' => 'success'));
            break;

        // The one write a view-mode session may make. Notes live on the
        // node, in the page tree — which is exactly what a locked-out
        // session cannot save — so writing one has its own endpoint and
        // is deliberately NOT gated on the lock. Bounded to one property
        // on one node, so it cannot become a way around the lock.
        case 'note_save':
            require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');
            if (!pg_collab_note_save(
                    isset($request['page_id']) ? (int)$request['page_id'] : 0,
                    isset($request['node_id']) ? (string)$request['node_id'] : '',
                    isset($request['note']) ? (string)$request['note'] : '',
                    $user)) {
                respond(array('status' => 'error', 'message' => lang('Sorry, we could not accept your request.')));
            }
            respond(array('status' => 'success'));
            break;

        // The notes on one page, and nothing else.
        //
        // Asked for when the heartbeat says the page's note stamp moved.
        // Not the tree: the person asking has the page open and is
        // part-way through their own edits, so returning a tree would
        // force a choice between discarding their work and merging two
        // layouts. A notification should never be making that choice.
        case 'notes_fetch':
            $nf_page = isset($request['page_id']) ? (int)$request['page_id'] : 0;
            if ($nf_page <= 0) {
                respond(array('status' => 'error', 'message' => lang('Invalid ID.')));
            }
            // Same visibility rule as opening the page: a folder whose
            // pages this operator may not even know about does not leak
            // its notes either.
            $nf_row = db_item("SELECT page_id, page_folder FROM page WHERE page_id = '" . e($nf_page) . "' LIMIT 1");
            if (!is_array($nf_row) || pg_designer_page_access($nf_row, $user) === 'hidden') {
                respond(array('status' => 'error', 'message' => lang('Permission denied.')));
            }
            require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');
            respond(array(
                'status'  => 'success',
                'page_id' => $nf_page,
                'notes'   => pg_collab_page_notes($nf_page),
            ));
            break;

        // One form, whole: every column the field editor can set, plus
        // the options. Asked for when the widget points at a form that is
        // not this page's own — the boot payload only carries the pages
        // that are open as tabs.
        case 'form_fields':
            $cf_pid = isset($request['page_id']) ? (int)$request['page_id'] : 0;
            if ($cf_pid <= 0 || !function_exists('pg_cf_load_page_fields')) {
                respond(array('status' => 'error', 'message' => lang('Invalid ID.')));
            }
            // A page behind a folder this operator may not know about is
            // not listed in the editor; its form is not handed out either.
            if (pg_designer_page_access($cf_pid, $user) === 'hidden') {
                respond(array('status' => 'error', 'message' => lang('Invalid ID.')));
            }
            respond(array(
                'status'   => 'success',
                'fields'   => pg_cf_load_page_fields($cf_pid),
                'settings' => pg_cf_load_page_form_settings($cf_pid),
            ));
            break;

        // Adopt an orphaned form: its own page is gone, so the page that
        // renders it becomes its page. Refused for a form whose page is
        // alive — see pg_cf_form_is_orphaned().
        case 'form_adopt':
            $cf_from = isset($request['from_page_id']) ? (int)$request['from_page_id'] : 0;
            $cf_to   = isset($request['to_page_id'])   ? (int)$request['to_page_id']   : 0;
            if (!function_exists('pg_cf_adopt_form') || !pg_cf_adopt_form($cf_from, $cf_to, $user)) {
                respond(array('status' => 'error', 'message' => lang('Sorry, we could not accept your request.')));
            }
            respond(array(
                'status'   => 'success',
                'fields'   => pg_cf_load_page_fields($cf_to),
                'settings' => pg_cf_load_page_form_settings($cf_to),
            ));
            break;

        // The design chooser (pg_designer_target_modal()): the designs a
        // page can be added to, moved to or copied to, and the one to
        // offer for the folder. Design-level, like adding a page.
        case 'design_targets':
            // One design asked about: the names of the shared components a new
            // page of it starts with, in page order; none, it starts blank.
            if (!empty($request['frame_style_id'])) {
                $frame = pg_design_frame((int)$request['frame_style_id']);
                respond(array('status' => 'success', 'parts' => $frame['names']));
            }
            respond(array('status' => 'success') + pg_designer_design_targets(
                isset($request['folder_id']) ? (int)$request['folder_id'] : 0,
                isset($request['exclude_style_id']) ? (int)$request['exclude_style_id'] : 0
            ));
            break;

        // "New collection with pages" (includes/fn/collection_pages.php):
        // the collections there are, which addresses are taken, and one of
        // the collection, its list page and its detail page made. Design-
        // level, like adding a page.
        case 'collection_pages':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_pages.php');
            respond(pg_coll_pages_panel($request, $user));
            break;

        // "Page details" of a sketch page in the Prototype view: the menus,
        // or who has an address already. Read-only, design-level like
        // adding a page.
        case 'sketch_details':
            respond(pg_designer_sketch_details($request));
            break;

        // "Describe the page" and "Write the texts" of a sketch page: one
        // Pinegrap AI call, nothing written on the server.
        case 'sketch_ai':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/sketch_ai.php');
            respond(pg_sketch_ai_request($request, $user));
            break;

        // Free photos for the picture bands a "Describe it" run built:
        // searched through the Kodpen API and kept as files in the "Photos" folder;
        // no page is changed until the editor saves.
        case 'site_photos':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_photos.php');
            respond(pg_site_photos_request($request, $user));
            break;

        // The home page's banner of a "Describe it" run, drawn by Pinegrap
        // AI on the Artifact Canvas and kept in the "Photos" folder; only
        // when Pinegrap AI may draw for this person.
        case 'site_banner':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_banner.php');
            respond(pg_site_banner_request($request, $user));
            break;

        // The plan of pages of the New design window's "Describe it"
        // start: one Pinegrap AI call, nothing written on the server.
        case 'site_plan':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');
            respond(pg_site_plan_request($request, $user));
            break;

        // Pages the "Select Page" picker may offer: every visual-designer
        // page not already on this design, with the design it belongs to
        // now so the picker can say what attaching it will change.
        case 'selectable_pages':
            $style_id = isset($request['style_id']) ? (int)$request['style_id'] : 0;
            respond(array(
                'status' => 'success',
                'pages'  => pg_designer_selectable_pages($style_id),
            ));
            break;

        // One page, shaped exactly like the entries the screen embeds at
        // load time, so a picked page opens as a tab with no special
        // casing. Its page_style is left alone here — the page only moves
        // to the design when the operator saves.
        case 'page_load':
            $page_id = isset($request['page_id']) ? (int)$request['page_id'] : 0;
            // A page behind a private or membership folder the operator
            // has no access to is left out of the editor's tab list
            // (pg_designer_page_access() 'hidden'); asked for by its id it
            // answers as a page that does not exist.
            if ($page_id <= 0 || !pg_designer_page_opens($page_id, $user)) {
                respond(array('status' => 'error', 'message' => lang('Page not found.')));
            }
            $owner = (int)db_value(
                "SELECT page_style FROM page
                     WHERE page_id = '$page_id' AND " . pg_page_visual_design_sql() . " LIMIT 1");
            if ($owner <= 0) {
                respond(array('status' => 'error', 'message' => lang('Page not found.')));
            }
            $found = null;
            foreach (pg_designer_load_pages($owner) as $p) {
                if ((int)$p['page_id'] === $page_id) { $found = $p; break; }
            }
            if ($found === null) {
                respond(array('status' => 'error', 'message' => lang('Page not found.')));
            }
            $tree = null;
            if ($found['tree_json'] !== '') {
                $tree = json_decode($found['tree_json']);
            }
            // The stored tree's base hash, as the editor's first load gives
            // each page: a tab laid from this answer sends it with Save. The
            // settings' digests go behind it.
            $found['baseHash'] = pg_page_base_hash((string)$found['tree_json']);
            $found['baseHash'] = pg_page_base_with_settings($found['baseHash'], $found);
            unset($found['tree_json']);
            $found['tree'] = $tree;
            $found['key']  = 'p' . $page_id;
            // The page's form-level settings come with it; its fields are
            // the controls in its widget tree.
            $found['formSettings'] = function_exists('pg_cf_load_page_form_settings')
                                         ? pg_cf_load_page_form_settings($page_id) : array();
            respond(array('status' => 'success', 'page' => $found));
            break;

        // Take a page OUT of its design. The page is not deleted — it
        // becomes a design of its own, carrying a copy of the shared
        // assets and theme so it keeps rendering exactly as before. This
        // is the reversible move: "Select Page" brings it back. Deleting a
        // page is the pages list's job.
        //
        // Refused for the design's last page: a design with no pages is a
        // style row nothing renders, and the operator almost certainly
        // meant "delete the design" — which the toolbar offers once the
        // pages are gone.
        case 'page_detach':
            $page_id  = isset($request['page_id']) ? (int)$request['page_id'] : 0;
            $style_id = isset($request['style_id']) ? (int)$request['style_id'] : 0;
            if ($page_id <= 0 || $style_id <= 0) {
                respond(array('status' => 'error', 'message' => lang('Page not found.')));
            }
            $page = db_item(
                "SELECT page_id, page_name, page_style FROM page
                     WHERE page_id = '$page_id' AND page_style = '$style_id' AND " . pg_page_visual_design_sql() . " LIMIT 1");
            if (!$page) {
                respond(array('status' => 'error', 'message' => lang('Page not found.')));
            }
            $siblings = (int)db_value(
                "SELECT COUNT(*) FROM page WHERE page_style = '$style_id' AND " . pg_page_visual_design_sql() . pg_designer_not_binned_sql('page_folder'));
            if ($siblings <= 1) {
                respond(array('status' => 'error', 'message' => lang('The last page cannot be detached from its design. Delete the design instead.')));
            }
            $src = db_item("SELECT * FROM style WHERE style_id = '$style_id' LIMIT 1");
            if (!$src) {
                respond(array('status' => 'error', 'message' => lang('The style could not be found.')));
            }

            $new_name = get_unique_name(array('name' => (string)$page['page_name'], 'type' => 'style'));
            $new_style_id = (int)save_system_style(array(
                'style_id'                          => 0,
                'name'                              => $new_name,
                'theme_id'                          => $src['theme_id'],
                'additional_body_classes'           => $src['additional_body_classes'],
                'collection'                        => $src['collection'],
                'social_networking_position'        => $src['social_networking_position'],
                'style_head'                        => $src['style_head'],
                'style_empty_cell_width_percentage' => $src['style_empty_cell_width_percentage'],
                'user_id'                           => $user['id'],
                // What the page loaded: the files kept to other pages of
                // the design stay behind (pg_design_assets_for_page()).
                'style_custom_css'                  => isset($src['style_custom_css'])   ? pg_design_assets_for_page($src['style_custom_css'], $page_id) : '',
                'style_custom_js'                   => isset($src['style_custom_js'])    ? pg_design_assets_for_page($src['style_custom_js'], $page_id)  : '',
                'style_custom_fonts'                => isset($src['style_custom_fonts']) ? $src['style_custom_fonts'] : '',
                // The page was drawn on the design's framework, in its
                // look and colours.
                'framework'                         => isset($src['style_framework']) ? $src['style_framework'] : '',
                'look'                              => isset($src['style_look']) ? $src['style_look'] : '',
                'palette'                           => isset($src['style_palette']) ? $src['style_palette'] : '',
                'color_mode'                        => isset($src['style_color_mode']) ? $src['style_color_mode'] : '',
                // ...and keeps the design's meta tags in its head.
                'style_meta_tags'                   => isset($src['style_meta_tags']) ? (string)$src['style_meta_tags'] : '',
            ));
            if ($new_style_id <= 0) {
                respond(array('status' => 'error', 'message' => lang('The style could not be created.')));
            }
            db("UPDATE page SET page_style = '$new_style_id', page_timestamp = UNIX_TIMESTAMP(), page_user = '" . (int)$user['id'] . "'
                    WHERE page_id = '$page_id'");
            // Un-migrated database: the page has no tree column, so the new
            // style must carry the layout itself.
            if (!pg_multi_page_design_ready()) {
                db("UPDATE style dst, style s
                        SET dst.style_tree_json = s.style_tree_json, dst.style_code = s.style_code
                        WHERE dst.style_id = '$new_style_id' AND s.style_id = '$style_id'");
            }
            log_activity(lang(array('string' => 'page ({var:1}) was detached into its own style ({var:2})', 'vars' => array($page['page_name'], $new_name))), $_SESSION['sessionusername']);
            respond(array(
                'status'       => 'success',
                'new_style_id' => $new_style_id,
                'new_style_name' => $new_name,
                'edit_url'     => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_system_style.php?id=' . $new_style_id,
            ));
            break;

        // Send a page to the recycle bin. This IS the file explorer's
        // delete, called with a single page, so the rules are the same
        // ones the operator meets there: folder edit access, the
        // delete-pages right for a basic user, name parked while the page
        // waits in the bin. The page keeps its page_style, so restoring it
        // from the bin puts it back on this design's tab strip.
        case 'page_delete':
            $page_id  = isset($request['page_id']) ? (int)$request['page_id'] : 0;
            $style_id = isset($request['style_id']) ? (int)$request['style_id'] : 0;
            if ($page_id <= 0 || $style_id <= 0) {
                respond(array('status' => 'error', 'message' => lang('Page not found.')));
            }
            $page = db_item(
                "SELECT page_id, page_name, page_folder FROM page
                     WHERE page_id = '$page_id' AND page_style = '$style_id' AND " . pg_page_visual_design_sql() . " LIMIT 1");
            if (!$page) {
                respond(array('status' => 'error', 'message' => lang('Page not found.')));
            }
            if (($user['role'] == 3) && !$user['delete_pages']) {
                respond(array('status' => 'error', 'message' => lang('You do not have access to delete pages.')));
            }
            // The last page may go too: the design then has no pages,
            // the editor returns to its home screen, and the design is
            // listed there as empty (open it to add a page, or delete
            // it). Keeping the style row is what lets the binned page
            // come back with its assets.
            require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
            if (pg_recycle_ready() == false) {
                respond(array('status' => 'error', 'message' => lang('The Recycle Bin is not available. Delete the page from the pages list instead.')));
            }
            $folders_that_user_has_access_to = ($user['role'] == 3) ? get_folders_that_user_has_access_to($user['id']) : array();
            // Replies on its own: {status, binned, errors, message}.
            pg_explorer_handle(
                array('type' => 'explorer_recycle_delete', 'items' => array(array('kind' => 'page', 'id' => $page_id))),
                $user,
                $folders_that_user_has_access_to);
            break;

        // Pasted HTML, as a whole page. Same parser and the same reply
        // shape as designer_import.php, which cannot serve this: it
        // reads multipart because it carries a file, and there is no
        // file here — the markup arrives as text in the JSON body.
        case 'import_paste':
            include_once(PG_FUNCTIONS_DIR . '/includes/designer_import.php');
            $paste_html = isset($request['html']) ? (string)$request['html'] : '';
            if (strlen($paste_html) > 4000000) {
                respond(array('status' => 'error', 'message' => lang('The pasted content is too large.')));
            }
            if (trim($paste_html) === '') {
                respond(array('status' => 'error', 'message' => lang('Paste some HTML first.')));
            }
            $paste_name = isset($request['page_name']) ? trim((string)$request['page_name']) : '';
            if ($paste_name === '') $paste_name = 'page';
            $paste_name = mb_substr(preg_replace('/[\/\\:*?"<>|]+/', '-', $paste_name), 0, 60);
            $paste_skip = array();
            if (!empty($request['skip_names']) && is_array($request['skip_names'])) {
                foreach ($request['skip_names'] as $sn) {
                    if (is_string($sn) && $sn !== '') $paste_skip[] = $sn;
                }
            }
            // A design without a framework keeps the markup's own
            // Bootstrap / jQuery links (pg_designer_import_zip()).
            $paste_res = pg_designer_import_single_html(
                $paste_html, $paste_name . '.html', $user, array('skip_names' => $paste_skip,
                    'keep_framework' => isset($request['framework_bootstrap']) && (string)$request['framework_bootstrap'] === '0'));
            if (!empty($paste_res['errors'])) {
                respond(array('status' => 'error', 'message' => implode(' ', $paste_res['errors'])));
            }
            log_activity(lang(array('string' => 'HTML import ({var:1}): {var:2} page(s)',
                'vars' => array($paste_name, count($paste_res['pages'])))), $_SESSION['sessionusername']);
            $paste_res['status'] = 'success';
            respond($paste_res);
            break;

        // Pasted HTML, as a fragment dropped into the page being edited.
        // Writes nothing and touches no design asset — see
        // pg_designer_import_fragment() for why that is not an omission.
        case 'import_fragment':
            include_once(PG_FUNCTIONS_DIR . '/includes/designer_import.php');
            $frag_html = isset($request['html']) ? (string)$request['html'] : '';
            if (strlen($frag_html) > 2000000) {
                respond(array('status' => 'error', 'message' => lang('The pasted content is too large.')));
            }
            $frag = pg_designer_import_fragment($frag_html, $user);
            respond(array(
                'status'   => 'success',
                'children' => $frag['children'],
                'warnings' => $frag['warnings'],
            ));
            break;

        // Live SEO check for the page open in the editor — the same two
        // halves the site-wide score is made of, run on what is on the
        // canvas RIGHT NOW rather than on the saved row:
        //   meta      pg_seo_evaluate_meta on the settings-panel fields
        //   structure pg_seo_analyze_html on the draft rendered by the
        //             server as a whole page (document mode,
        //             pg_seo_check_draft_render()); for a page not saved
        //             yet, on the markup the editor generates (fragment
        //             mode: the <head> is not there to judge)
        // Nothing is stored; the stored score is refreshed on save.
        case 'seo_check':
            require_once(PG_FUNCTIONS_DIR . '/seo.php');
            require_once(PG_FUNCTIONS_DIR . '/seo_structure.php');
            if (!pg_seo_schema_ready()) {
                respond(array('status' => 'error', 'message' => lang('SEO scoring is not available on this installation.')));
            }
            $page_id = isset($request['page_id']) ? (int)$request['page_id'] : 0;
            // The stored findings, link score and speed below are read by
            // this id: a page the operator may not know is there is refused,
            // as page_load refuses it.
            if ($page_id > 0 && pg_designer_page_access($page_id, $user) === 'hidden') {
                respond(array('status' => 'error', 'message' => lang('Permission denied.')));
            }
            $folder_id = isset($request['page_folder']) ? (int)$request['page_folder'] : 0;
            $folder = $folder_id > 0 ? db_item("SELECT folder_access_control_type, folder_archived FROM folder WHERE folder_id = '$folder_id' LIMIT 1") : null;
            $row = array(
                'page_id'               => $page_id,
                'page_name'             => isset($request['page_name']) ? (string)$request['page_name'] : '',
                'page_title'            => isset($request['page_title']) ? (string)$request['page_title'] : '',
                'page_meta_description' => isset($request['page_meta_description']) ? (string)$request['page_meta_description'] : '',
                'page_search_keywords'  => isset($request['page_search_keywords']) ? (string)$request['page_search_keywords'] : '',
                'page_search'           => !empty($request['page_search']) ? '1' : '0',
                'page_type'             => 'standard',
                'sitemap'               => (!empty($request['page_sitemap']) && empty($request['page_noindex'])) ? '1' : '0',
                'folder_public'         => ($folder ? ($folder['folder_access_control_type'] == 'public' || $folder['folder_access_control_type'] == '') : true),
                'folder_archived'       => ($folder ? !empty($folder['folder_archived']) : false),
            );
            $entity  = pg_seo_normalize_entity('page', $row);
            $context = pg_seo_build_context('page', $page_id > 0 ? array($page_id) : array());
            $meta    = pg_seo_evaluate_meta($entity, $context);
            $checks  = array();
            foreach ((isset($meta['analysis']['checks']) ? $meta['analysis']['checks'] : array()) as $c) {
                $checks[] = array('code' => $c['c'], 'status' => $c['s'], 'weight' => (int)$c['w'], 'earned' => (int)$c['e'], 'label' => pg_seo_check_label($c));
            }

            $html = isset($request['html']) ? (string)$request['html'] : '';
            if (strlen($html) > 2000000) $html = substr($html, 0, 2000000);
            $findings = array();
            $structure_score = null;
            $raw = null;
            // A saved page's draft is rendered by the server as the
            // structure pass renders the saved page (head, shared
            // components and system widgets drawn) and judged as a whole
            // document with the page's Open Graph and JSON-LD context. A
            // page not saved yet, or a draft the server cannot render, falls
            // back to the markup the editor generates, judged as a fragment.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_draft.php');
            $document = false;
            $a11y = null;
            $tree_json = (isset($request['tree_json']) && is_string($request['tree_json'])) ? $request['tree_json'] : '';
            if ($page_id > 0 && $tree_json !== '' && strlen($tree_json) <= 4000000) {
                $draft = pg_seo_check_draft_render($page_id, array(
                    'page_title'            => $row['page_title'],
                    'page_meta_description' => $row['page_meta_description'],
                    'page_search_keywords'  => $row['page_search_keywords'],
                    'noindex'               => !empty($request['page_noindex']) ? '1' : '0',
                ), $tree_json, (isset($request['widgets']) && is_array($request['widgets'])) ? $request['widgets'] : array(), $user);
                if ($draft !== null && $draft['error'] === '' && stripos((string)$draft['html'], '<html') !== false) {
                    $document = true;
                    // The accessibility report's checks on the same render,
                    // each finding naming the editor nodes it was found on.
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/a11y.php');
                    $a11y = pg_seo_check_a11y_rows(pg_a11y_check_html($draft['html']));
                    $raw = pg_seo_analyze_html($draft['html'], 'document',
                        pg_seo_check_draft_context($row, $draft['page_type']));
                }
            }
            // The Publish check's weight on the same render, asked only by
            // the Publish sheet: null when not asked or the page is not
            // saved, false when the draft did not render.
            $weight = null;
            if (!empty($request['weight']) && $page_id > 0) {
                $weight = $document ? pg_designer_publish_weight($draft['html'], $page_id) : false;
            }
            if (!$document && trim($html) !== '') {
                $raw = pg_seo_analyze_html($html, 'fragment', array(
                    'title'         => $row['page_title'],
                    'in_sitemap'    => ($row['sitemap'] === '1'),
                    'open_graph'    => false,
                    'expect_jsonld' => false,
                ));
            }
            if ($raw !== null) {
                foreach ($raw as $code => $f) {
                    $findings[] = array(
                        'code'        => $code,
                        'severity'    => $f['severity'],
                        'occurrences' => (int)$f['occurrences'],
                        'detail'      => (string)$f['detail'],
                        'label'       => pg_seo_issue_label($code, (int)$f['occurrences'], (string)$f['detail']),
                    );
                }
                // A fragment cannot answer the document-level checks, so
                // pg_seo_analyze_html() skips them and the fragment would
                // score against a shorter rule set than the stored score did.
                // The stored answers are carried over - as this endpoint does
                // for the link and speed groups - so the canvas and the pages
                // list report the same number, and the ones the operator can
                // act on from here are listed rather than silently priced in.
                // A rendered draft answers them itself: nothing is carried.
                $carried = ($page_id > 0) ? pg_seo_check_carried($raw, pg_seo_load_issues('page', $page_id), $document) : array();
                foreach ($carried as $code => $issue) {
                    $raw[$code] = $issue;
                    $findings[] = array(
                        'code'        => $code,
                        'severity'    => $issue['severity'],
                        'occurrences' => $issue['occurrences'],
                        'detail'      => $issue['detail'],
                        'label'       => pg_seo_issue_label($code, $issue['occurrences'], $issue['detail']),
                        'stored'      => TRUE,
                    );
                }
                $structure_score = pg_seo_structure_score($raw);
            }
            // The stored score is composed from FOUR groups, not two:
            // meta, structure, links and speed. Composing only the first
            // two here gave the editor a different arithmetic from the
            // pages list - the designer read 48 on the canvas and 46 in
            // the list, with nothing on screen to explain the gap.
            //
            // Meta and structure come from what is on the canvas right
            // now; links and speed cannot - links are counted from the
            // saved markup and speed from measurements that arrive with
            // traffic - so those two are read exactly as the stored
            // score read them. The number therefore moves on save only
            // when the save itself changed the link graph.
            $link_score = null;
            if ($page_id > 0 && pg_seo_link_schema_ready()) {
                $stored = db_value("SELECT seo_link_score FROM page WHERE page_id = '$page_id' LIMIT 1");
                if ($stored !== null && $stored !== '') $link_score = (int)$stored;
            }
            $speed_score = null;
            if ($page_id > 0) {
                $speed = pg_seo_evaluate_speed(
                    isset($context['speed'][$page_id]) ? $context['speed'][$page_id] : null);
                $speed_score = $speed['score'];
            }
            respond(array(
                'status'          => 'success',
                'score'           => pg_seo_compose($meta['score'], $structure_score, $link_score, $speed_score),
                'meta_score'      => $meta['score'],
                'structure_score' => $structure_score,
                'link_score'      => $link_score,
                'speed_score'     => $speed_score,
                'weights'         => pg_seo_group_weights($structure_score, $link_score, $speed_score),
                'checks'          => $checks,
                'findings'        => $findings,
                'mode'            => $document ? 'document' : 'fragment',
                // The accessibility findings of the rendered draft (null on a
                // fragment) and the registry the panel groups everything by.
                'a11y'            => $a11y,
                'concepts'        => pg_seo_check_concepts(),
                'weight'          => $weight,
            ));
            break;

        // Delete a design from the home screen list: its live pages go
        // to the recycle bin (each keeps its own tree, so it can be
        // restored and attached to another design with "Select Page"),
        // pages already in the bin stay there, then the style row goes.
        // A template opened in the editor (add_system_style.php?start=template):
        // its pages as unsaved tabs, with unique names, and the rows of
        // the system widgets they place. No page is written here - see
        // pg_design_template_prepare().
        // The editor's Preview: the system widgets its blob page cannot
        // draw, rendered from the editor's own trees and settings, inside
        // the page once it has been saved (pg_designer_preview_widgets()).
        // The canvas's real records: a listing widget's repeated part for
        // up to ten records, drawn after the card being designed
        // (pg_designer_widget_ghosts()).
        case 'widget_ghosts':
            $gh_page = isset($request['page_id']) ? (int)$request['page_id'] : 0;
            $gh_read = pg_designer_widgets_read(array(array(
                pg_designer_preview_request_widget(isset($request['widget']) ? $request['widget'] : null, pg_designer_is_full($user)))), $user);
            respond(array(
                'status' => 'success',
                'rows'   => pg_designer_widget_ghosts(
                    pg_designer_page_opens($gh_page, $user) ? $gh_page : 0,
                    isset($gh_read[0][0]) ? $gh_read[0][0] : array(),
                    isset($request['limit']) ? (int)$request['limit'] : 10
                ),
            ));
            break;

        // The Data widget's panel: the Data tables the person manages, each
        // open or closed to the site, with only the columns the site reads
        // (pg_data_view_widget_tables()). Designers only: the content roles
        // do not change a widget's settings.
        case 'data_view_tables':
            pg_widget_load('data_view');
            respond(array('status' => 'success') + pg_data_view_widget_tables($user));
            break;

        // The canvas's read-only picture of every region of a page, as the
        // server draws it for the signed-in user (pg_layout_regions_preview()):
        // everyone who may open the page in the editor, drawn as the caller;
        // a content-level operator not for a page hidden from them.
        case 'legacy_region_preview':
            $lrp_page = isset($request['page_id']) ? (int)$request['page_id'] : 0;
            if (pg_designer_page_access($lrp_page, $user) === 'hidden') {
                respond(array('status' => 'error', 'message' => lang('Permission denied.')));
            }
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');
            respond(array(
                'status'  => 'success',
                'regions' => pg_layout_regions_preview($lrp_page),
            ));
            break;

        // A page's own regions as blocks of its tree, one per page region
        // node the editor counts on it (pg_page_region_blocks()). Placing
        // them changes the page's structure: the designer's right, as the
        // other region conversions ask. Nothing is written here; the page's
        // Save does.
        case 'page_regions_import':
            $pr_page = isset($request['page_id']) ? (int)$request['page_id'] : 0;
            if ((int)$user['role'] > 1) {
                respond(array('status' => 'error', 'message' => lang('Permission denied.')));
            }
            if ($pr_page <= 0 || !db_value("SELECT page_id FROM page WHERE page_id = '$pr_page' LIMIT 1")) {
                respond(array('status' => 'error', 'message' => lang('Record not found.')));
            }
            require_once(PG_FUNCTIONS_DIR . '/includes/designer_region_import.php');
            $pr = pg_page_region_blocks($pr_page, isset($request['count']) ? (int)$request['count'] : 0);
            respond(array('status' => 'success', 'blocks' => $pr['blocks'], 'warnings' => $pr['warnings']));
            break;

        // The Prototype view's pictures: several pages' widgets in one
        // request (`batch`, pg_designer_preview_batch()), each drawn as
        // preview_widgets draws a page, without "Preview as" or node
        // marks; one widget map an entry, in the order asked.
        case 'preview_widgets_batch':
            $pvb_full  = pg_designer_is_full($user);
            $pvb_out   = array();
            $pvb_batch = pg_designer_preview_batch(isset($request['batch']) ? $request['batch'] : null);
            $pvb_lists = array();
            foreach ($pvb_batch as $pvb_key => $pvb_one) {
                $pvb_lists[$pvb_key] = array();
                foreach ($pvb_one['widgets'] as $pvb_w) {
                    $pvb_lists[$pvb_key][] = pg_designer_preview_request_widget($pvb_w, $pvb_full);
                }
            }
            $pvb_lists = pg_designer_widgets_read($pvb_lists, $user);
            foreach ($pvb_batch as $pvb_key => $pvb_one) {
                $pvb = pg_designer_preview_input(
                    $pvb_one['page_id'],
                    $pvb_one['comment_settings'],
                    pg_designer_preview_page_access($pvb_one['page_id'], $user)
                );
                $pvb_out[] = (object)pg_designer_preview_widgets($pvb['page_id'], $pvb_lists[$pvb_key], $pvb['comment_settings'], null, $user);
            }
            respond(array('status' => 'success', 'batch' => $pvb_out));
            break;

        // A page the user may not know is drawn as an unsaved one: a
        // comments widget then shows no thread of it. The comment settings
        // are the page's as the editor holds them, saved or not, on a page
        // the user may edit; any other page keeps its stored ones
        // (pg_designer_preview_input()).
        case 'preview_widgets':
            $pv_page = isset($request['page_id']) ? (int)$request['page_id'] : 0;
            $pv = pg_designer_preview_input(
                $pv_page,
                isset($request['comment_settings']) ? $request['comment_settings'] : null,
                pg_designer_preview_page_access($pv_page, $user)
            );
            // "Preview as": the page's record, visitor and case, read back
            // against the page's widgets; a record only the user may open.
            // "Edit content here" asks for the widgets' node marks
            // (data-pg-node), by which the Preview finds the elements of a
            // record to frame; this answer only, never a stored page.
            // A caller who may not change the widgets sends their case and
            // record only: each is drawn from its stored tree and settings.
            $pv_full    = pg_designer_is_full($user);
            $pv_widgets = array();
            foreach ((isset($request['widgets']) && is_array($request['widgets'])) ? $request['widgets'] : array() as $pv_w) {
                $pv_widgets[] = pg_designer_preview_request_widget($pv_w, $pv_full);
            }
            $pv_read    = pg_designer_widgets_read(array($pv_widgets), $user);
            $pv_widgets = $pv_read[0];
            $pv_marks = !empty($request['marks']);
            $pv_setups = array();
            // The canvas (never the Preview) draws a Data view for the
            // person designing when they read its table in the Workspace.
            $pv_canvas = !empty($request['canvas']);
            if ($pv_canvas) pg_widget_load('data_view');
            if ($pv_marks) pg_designer_audit_render(true);
            if ($pv_canvas) pg_data_view_widget_designer($user);
            try {
                $pv_html = pg_designer_preview_widgets(
                    $pv['page_id'],
                    $pv_widgets,
                    $pv['comment_settings'],
                    (!$pv_canvas && isset($request['preview_as']) && is_array($request['preview_as'])) ? $request['preview_as'] : null,
                    $user,
                    $pv_setups
                );
            } finally {
                if ($pv_marks) pg_designer_audit_render(false);
                if ($pv_canvas) pg_data_view_widget_designer(false);
            }
            respond(array(
                'status' => 'success',
                'html'   => $pv_html,
                'setups' => $pv_setups,
            ));
            break;

        // The "Preview as" record chooser: the records of a single-record
        // widget's own source the user may open on its panel screen,
        // matching the search text (pg_preview_as_record_search()). A page
        // the user may not know filters as an unsaved one.
        case 'preview_records':
            $pr_page = isset($request['page_id']) ? (int)$request['page_id'] : 0;
            if (!pg_designer_page_opens($pr_page, $user)) $pr_page = 0;
            $pr_widget = pg_designer_preview_request_widget(isset($request['widget']) ? $request['widget'] : null, pg_designer_is_full($user));
            $pr_read   = pg_designer_widgets_read(array(array($pr_widget)), $user);
            $pr_widget = isset($pr_read[0][0]) ? $pr_read[0][0] : array();
            $pr_rows   = pg_designer_preview_override_rows(array($pr_widget));
            $pr_sid    = isset($pr_widget['id']) ? (int)$pr_widget['id'] : 0;
            $pr_cfg    = isset($pr_rows[$pr_sid]) ? $pr_rows[$pr_sid]['cfg'] : null;
            if (!is_array($pr_cfg) && $pr_sid > 0) {
                $pr_cfg = json_decode((string)db_value("SELECT system_region_config FROM shared_components WHERE id = '" . $pr_sid . "' LIMIT 1"), true);
            }
            respond(array(
                'status' => 'success',
                'rows'   => pg_preview_as_record_search(is_array($pr_cfg) ? $pr_cfg : array(), $pr_page, isset($request['q']) ? $request['q'] : '', $user),
            ));
            break;

        // A bound element's canvas row: the record its widget shows in the
        // Preview (the one kept in "Preview as", else the default) and
        // whether it is edited in place or opened on its own screen
        // (pg_rec_edit_open()).
        case 'preview_record_open':
            $po_page = isset($request['page_id']) ? (int)$request['page_id'] : 0;
            if (!pg_designer_page_opens($po_page, $user)) $po_page = 0;
            $po_widget = pg_designer_preview_request_widget(isset($request['widget']) ? $request['widget'] : null, pg_designer_is_full($user));
            $po_read   = pg_designer_widgets_read(array(array($po_widget)), $user);
            $po_widget = isset($po_read[0][0]) ? $po_read[0][0] : array();
            $po_rows   = pg_designer_preview_override_rows(array($po_widget));
            $po_sid    = isset($po_widget['id']) ? (int)$po_widget['id'] : 0;
            $po_cfg    = isset($po_rows[$po_sid]) ? $po_rows[$po_sid]['cfg'] : null;
            if (!is_array($po_cfg) && $po_sid > 0) {
                $po_cfg = json_decode((string)db_value("SELECT system_region_config FROM shared_components WHERE id = '" . $po_sid . "' LIMIT 1"), true);
            }
            $po_record = (isset($request['record']) && is_scalar($request['record'])) ? (int)$request['record'] : 0;
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');
            respond(array('status' => 'success', 'open' => pg_rec_edit_open($user, $po_cfg, $po_page, $po_record)));
            break;

        // The Pages window's "Content" tab: each collection with a record
        // page in this design, its count and latest records; with `form`,
        // more of one group; with `q`, the records whose title or address
        // holds the text (includes/fn/record_content.php).
        case 'content_records':
            respond(array('status' => 'success', 'content' => pg_rec_content_read($user, array(
                'form'   => isset($request['form']) && is_scalar($request['form']) ? (int)$request['form'] : 0,
                'q'      => isset($request['q']) ? $request['q'] : '',
                'offset' => isset($request['offset']) && is_scalar($request['offset']) ? (int)$request['offset'] : 0,
            ), pg_rec_content_io($user, isset($request['style_id']) && is_scalar($request['style_id']) ? (int)$request['style_id'] : 0))));
            break;

        // The "New post" window: the collection's fields with their
        // controls; the address a Title or a typed address gives; the
        // record made not complete (includes/fn/record_new.php).
        case 'record_new_read':
            respond(array('status' => 'success', 'record_new' => pg_rec_new_read($user, array(
                'form' => isset($request['form']) && is_scalar($request['form']) ? (int)$request['form'] : 0,
                'page' => isset($request['page']) && is_scalar($request['page']) ? (int)$request['page'] : 0,
            ), pg_rec_new_io($user))));
            break;

        case 'record_new_address':
            respond(array('status' => 'success', 'record_new' => pg_rec_new_address($user, array(
                'form'    => isset($request['form']) && is_scalar($request['form']) ? (int)$request['form'] : 0,
                'title'   => isset($request['title']) ? $request['title'] : '',
                'address' => isset($request['address']) ? $request['address'] : '',
            ), pg_rec_new_io($user))));
            break;

        case 'record_new_create':
            respond(array('status' => 'success', 'record_new' => pg_rec_new_create($user, array(
                'form'    => isset($request['form']) && is_scalar($request['form']) ? (int)$request['form'] : 0,
                'values'  => isset($request['values']) && is_array($request['values']) ? $request['values'] : array(),
                'address' => isset($request['address']) ? $request['address'] : '',
                'spots'   => isset($request['spots']) && is_array($request['spots']) ? $request['spots'] : array(),
            ), pg_rec_new_io($user))));
            break;

        case 'template_prepare':
            $tp = pg_design_template_prepare(isset($request['template']) ? (string)$request['template'] : '', $user);
            if (empty($tp['ok'])) {
                respond(array('status' => 'error', 'message' => isset($tp['error']) ? $tp['error'] : lang('An error occurred')));
            }
            unset($tp['ok']);
            $tp['status'] = 'success';
            respond($tp);
            break;

        // The pages a "Describe it" site needs to work (the site kit of its
        // approved plan), opened as template_prepare opens a template's: the
        // run adds them as draft tabs (pg_site_kit_prepare()).
        case 'site_kit':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_kit.php');
            $sk = pg_site_kit_prepare(
                (isset($request['kit']) && is_array($request['kit'])) ? $request['kit'] : array(),
                (isset($request['pages']) && is_array($request['pages'])) ? $request['pages'] : array(),
                $user,
                (isset($request['legal']) && is_array($request['legal'])) ? $request['legal'] : array());
            if (empty($sk['ok'])) {
                respond(array('status' => 'error', 'message' => isset($sk['error']) ? $sk['error'] : lang('An error occurred')));
            }
            unset($sk['ok']);
            $sk['status'] = 'success';
            respond($sk);
            break;

        // A page, form, folder or part of the site kit an applied Assistant
        // proposal adds (pg_design_ai_site_prepare()): opened as
        // template_prepare opens a template, for the Studio to add as draft
        // tabs.
        case 'ai_site_add':
            require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
            $sa = pg_design_ai_site_prepare((isset($request['add']) && is_array($request['add'])) ? $request['add'] : array(), $user);
            if (empty($sa['ok'])) {
                respond(array('status' => 'error', 'message' => isset($sa['error']) ? $sa['error'] : lang('An error occurred')));
            }
            unset($sa['ok']);
            $sa['status'] = 'success';
            respond($sa);
            break;

        // A free photo or a drawing of an applied Assistant proposal, kept
        // as a file in the "Photos" folder for the Studio to put in its
        // place (pg_design_ai_photo_keep()); no page is changed here.
        case 'ai_photo_keep':
            require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
            respond(pg_design_ai_photo_keep($request, $user));
            break;

        // The palettes and looks the design's template suggests, which the
        // Theme pane lists first (pg_design_template_suggestions()), and its
        // ready themes in order (pg_design_template_pairs()). An id no
        // template has answers three empty lists.
        case 'template_theme':
            $tt_tpl = (isset($request['template']) && is_scalar($request['template']) && (string)$request['template'] !== '')
                ? pg_design_template((string)$request['template']) : null;
            respond(array('status' => 'success') + pg_design_template_suggestions($tt_tpl) + array('pairs' => pg_design_template_pairs($tt_tpl)));
            break;

        // The legal settings a "Describe it" run's plan points at a page,
        // posted by the editor after the save that gave its pages their ids:
        // the KVKK notice page, the checkout's Terms Page, and the rows left
        // for later, kept for the set-up card (pg_site_legal_settings_setup()).
        case 'site_legal_setup':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');
            if (!pg_design_template_publish_may($user)) {
                respond(array('status' => 'error', 'message' => lang('Access denied')));
            }
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_legal.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey_site.php');
            $sl_later = array_values(array_intersect(array_keys(pg_site_legal_items()),
                (isset($request['later']) && is_array($request['later'])) ? array_filter($request['later'], 'is_string') : array()));
            respond(array(
                'status' => 'success',
                'items'  => pg_site_legal_settings_setup(pg_site_legal_set_clean(isset($request['set']) ? $request['set'] : array()), $sl_later),
            ));
            break;

        // The Publish sheet of a design opened from a template and never
        // saved: what Publish sets up on the site (the features the
        // template needs that are off, its sample bookings), listed
        // first; with `run`, done just before the save. Each set-up does only what is still
        // missing, so a second run does nothing.
        case 'template_setup':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');
            $ts_run = !empty($request['run']);
            // The site kit a "Describe it" run added (`kit`, its parts):
            // the switches its pages need, and no page is replaced, as the
            // kit's names are unique against the site's.
            if (isset($request['kit']) && is_array($request['kit'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_kit.php');
                $ts_kit = pg_site_kit(array_filter($request['kit'], 'is_string'));
                if (is_array($ts_kit) && !(defined('ECOMMERCE') && ECOMMERCE)) {
                    $ts_kit['kit_parts'] = array_values(array_diff($ts_kit['kit_parts'], array('shop')));
                }
                // A capability the Assistant added is a marker part
                // 'capability:<key>' (pg_site_capability_setup()).
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_capability.php');
                $ts_setup = is_array($ts_kit) ? pg_site_capability_setup(pg_site_kit_setup_template($ts_kit), $request['kit'], defined('ECOMMERCE') && ECOMMERCE) : null;
                $ts_items = $ts_setup ? ($ts_run ? pg_design_template_publish_run($ts_setup, $user) : pg_design_template_publish_preview($ts_setup, $user)) : array();
                // "Switch it on" of the plan's legal documents row, carried
                // as the marker part 'legal_documents' (pg_site_legal_kit()).
                if (in_array('legal_documents', $request['kit'], true) && pg_design_template_publish_may($user)) {
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_legal.php');
                    $ts_items = array_merge($ts_items, pg_site_legal_documents_setup($ts_run));
                }
                respond(array(
                    'status'  => 'success',
                    'items'   => $ts_items,
                    'heading' => $ts_run ? lang('Set up on the site') : lang('Publish also sets up the site'),
                    'note'    => ($ts_run || !$ts_items) ? '' : lang('The pages the site needs to work use these: Publish switches them on in Site Settings, Features, where you can switch them off later.'),
                    'replace' => null,
                ));
            }
            $ts_tpl = (isset($request['template']) && is_scalar($request['template'])) ? pg_design_template((string)$request['template']) : null;
            if (!$ts_tpl) {
                respond(array('status' => 'error', 'message' => lang('The template could not be found.')));
            }
            // A site with a home page or a page of a name the template
            // brings: the sheet asks first. "Make this the site's design"
            // is done by the save (pg_design_template_replace_run()).
            $ts_replace = $ts_run ? null : pg_design_template_replace_preview($ts_tpl, $user,
                (isset($request['tabs']) && is_array($request['tabs'])) ? pg_design_template_replace_tabs($request['tabs']) : null);
            $ts_items = $ts_run ? pg_design_template_publish_run($ts_tpl, $user) : pg_design_template_publish_preview($ts_tpl, $user);
            respond(array(
                'status'  => 'success',
                'items'   => $ts_items,
                'heading' => $ts_run ? lang('Set up on the site') : lang('Publish also sets up the site'),
                'note'    => $ts_run ? '' : pg_design_template_publish_note($ts_items),
                'replace' => $ts_replace,
            ));
            break;

        // Design settings › "Turn this design into a template": the
        // design's saved pages, with everything they place, become a
        // template under Choose a Template
        // (pg_design_template_from_style()). The card is read from the
        // new row itself: the template list may already be cached in
        // this request.
        case 'template_from_design':
            $tf = pg_design_template_from_style(
                isset($request['style_id']) ? (int)$request['style_id'] : 0,
                array(
                    'name'        => isset($request['name']) && is_scalar($request['name']) ? (string)$request['name'] : '',
                    'description' => isset($request['description']) && is_scalar($request['description']) ? (string)$request['description'] : '',
                ),
                $user
            );
            if (empty($tf['ok'])) {
                respond(array('status' => 'error', 'message' => isset($tf['error']) ? $tf['error'] : lang('An error occurred')));
            }
            $tf_tpl = pg_design_template_custom_get($tf['template_id']);
            respond(array(
                'status'   => 'success',
                'template' => $tf_tpl ? pg_design_template_summary($tf_tpl) : null,
                'message'  => lang(array('string' => 'The template "{var:1}" is ready. You will find it under Choose a Template.', 'vars' => array((string)$tf['template']['name']))),
            ));
            break;

        // A template made from a design, deleted from the template
        // dialog. The shipped ones cannot be (pg_design_template_custom_delete()).
        case 'template_delete':
            $tdel = pg_design_template_custom_delete(isset($request['template']) && is_scalar($request['template']) ? (string)$request['template'] : '', $user);
            if (empty($tdel['ok'])) {
                respond(array('status' => 'error', 'message' => $tdel['error']));
            }
            respond(array('status' => 'success', 'message' => lang('The template was deleted.')));
            break;

        // Leaving the editor without publishing a template's tabs: the
        // widgets and shared components it made for them go, unless a
        // page places them (pg_design_template_discard()). Sent as a
        // beacon from `pagehide`, so nobody reads the answer.
        case 'template_discard':
            $td_deleted = pg_design_template_discard(isset($request['ids']) && is_array($request['ids']) ? $request['ids'] : array());
            respond(array('status' => 'success', 'deleted' => $td_deleted));
            break;

        // ── TAB LAYOUT ───────────────────────────────────────────────
        // The order of the page tabs and their groups (2026.4.8). Written
        // the moment the operator rearranges the strip, apart from Save:
        // it is how the editor looks, not what the site shows.
        case 'tab_layout':
            $tl = pg_designer_tab_layout_save(
                isset($request['style_id']) ? (int)$request['style_id'] : 0,
                isset($request['layout']) ? $request['layout'] : null,
                $user);
            if (!$tl['ok']) {
                respond(array('status' => 'error', 'message' => $tl['error']));
            }
            respond(array('status' => 'success', 'layout' => $tl['layout']));
            break;

        // Every page of a design off the site, or its drafts back on it,
        // from the designs list (pg_designer_design_set_draft()). The
        // answer carries the design's new status block.
        case 'design_publish':
            $dp_style_id = isset($request['style_id']) ? (int)$request['style_id'] : 0;
            $dp_off      = !empty($request['draft']);
            $dp = pg_designer_design_set_draft($dp_style_id, $dp_off, $user);
            if (!$dp['ok']) {
                respond(array('status' => 'error', 'message' => $dp['error']));
            }
            // The drafts something else holds, and what holds them. When it
            // held every draft, that is the whole answer.
            $dp_held = pg_designer_held_note($dp['held'], $dp['reasons']);
            if ($dp['changed'] === 0 && $dp_held !== '') {
                $dp_message = '';
            } elseif ($dp['changed'] === 0) {
                $dp_message = $dp_off ? lang('Nothing to take off the site.') : lang('Nothing to publish.');
            } elseif ($dp_off) {
                $dp_message = ($dp['changed'] > 1) ? str_replace('{var}', $dp['changed'], lang('{var} pages are kept as drafts, off the site.')) : lang('The page is kept as a draft, off the site.');
            } else {
                $dp_message = ($dp['changed'] > 1) ? str_replace('{var}', $dp['changed'], lang('{var} pages were published.')) : lang('The page was published.');
            }
            // Named, so the operator knows which address the site root
            // still answers with after the design came off.
            if ($dp['home'] > 0) $dp_message .= ' ' . pg_designer_home_stays_note($dp['home_names']);
            if ($dp_held !== '') $dp_message = trim($dp_message . ' ' . $dp_held);
            // The pages whose own folder is in the Recycle Bin.
            if (!empty($dp['notes'])) $dp_message = trim($dp_message . ' ' . implode(' ', $dp['notes']));
            require_once(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
            $dp_counts = pg_designer_design_draft_counts(array($dp_style_id));
            $dp_row = array(
                'style_id'    => $dp_style_id,
                'style_name'  => (string)db_value("SELECT style_name FROM style WHERE style_id = '$dp_style_id' LIMIT 1"),
                'page_count'  => $dp_counts[$dp_style_id]['pages'],
                'draft_count' => $dp_counts[$dp_style_id]['drafts'],
                'home_count'  => $dp_counts[$dp_style_id]['home'],
            );
            // A page moved by hand loses the scheduled move it made
            // unnecessary (pg_page_draft_move()): the badge and the chips'
            // clocks are drawn from what is stored now.
            $dp_sched = function_exists('pg_page_schedule_design_counts') ? pg_page_schedule_design_counts(array($dp_style_id)) : array();
            $dp_row['scheduled_count'] = isset($dp_sched[$dp_style_id]) ? $dp_sched[$dp_style_id]['scheduled'] : 0;
            $dp_row['scheduled_next']  = isset($dp_sched[$dp_style_id]) ? $dp_sched[$dp_style_id]['next'] : 0;
            $dp_scheduled = array();
            if ($dp_row['scheduled_count'] > 0 && function_exists('pg_page_schedule_times')) {
                $dp_page_ids = array_map('intval', (array)db_values("SELECT page_id FROM page WHERE page_style = '$dp_style_id'"));
                foreach (pg_page_schedule_times($dp_page_ids) as $dp_pid => $dp_t) {
                    $dp_scheduled[(string)$dp_pid] = ($dp_t['publish_at'] > 0)
                        ? lang(array('string' => 'Goes on the site {var:1}', 'vars' => array(pg_page_schedule_label($dp_t['publish_at']))))
                        : lang(array('string' => 'Comes off the site {var:1}', 'vars' => array(pg_page_schedule_label($dp_t['unpublish_at']))));
                }
            }
            // The pages still drafts after the move, for the chips: a draft
            // something holds stays one, and so does a page the move could
            // not take.
            $dp_draft_ids = array();
            foreach ((array)db_items("SELECT page_id, page_folder FROM page WHERE page_style = '$dp_style_id' AND " . pg_page_visual_design_sql() . pg_designer_not_binned_sql()) as $dp_p) {
                if (pg_page_is_draft($dp_p['page_folder'])) $dp_draft_ids[] = (int)$dp_p['page_id'];
            }
            respond(array(
                'status'    => 'success',
                'message'   => $dp_message,
                'changed'   => $dp['changed'],
                'held'      => $dp['held'],
                'drafts'    => $dp_row['draft_count'],
                'draft_ids' => $dp_draft_ids,
                'cell'      => pg_designer_list_status_cell($dp_row),
                'scheduled' => (object)$dp_scheduled,
            ));
            break;

        // The Figma start of the New design window: a file's frame list
        // (figma_file), then its frames' small pictures (figma_pictures).
        // The server reads with the token sealed on Connections; the
        // browser gets the list and Figma's picture addresses, never the
        // token. A designer's own (the list above does not open them).
        case 'figma_file':
        case 'figma_pictures':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/figma.php');
            $fg_link = pg_figma_file_link(isset($request['link']) ? $request['link'] : null);
            if ($fg_link === null) {
                respond(array('status' => 'error', 'code' => 'not_link', 'message' => lang('This is not a Figma file link. Copy it in Figma with Share, then “Copy link”.')));
            }
            $fg_read = ($sub === 'figma_file') ? pg_figma_read_file($fg_link['key']) : pg_figma_read_pictures($fg_link['key']);
            if (!$fg_read['ok']) {
                respond(pg_figma_refusal($fg_read['error']));
            }
            respond(($sub === 'figma_file')
                ? array('status' => 'success', 'key' => $fg_link['key'], 'list' => $fg_read['list'])
                : array('status' => 'success', 'key' => $fg_link['key'], 'pictures' => (object)$fg_read['pictures']));
            break;

        // The Canva start of the New design window: one exported page a
        // request, stored in the file manager as an upload and measured
        // (canva_page); then the colours of all the pages added, for the
        // colours card (canva_colors). No Canva call. A designer's own.
        case 'canva_page':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/canva_start.php');
            respond(pg_canva_store_page(isset($_FILES['file']) ? $_FILES['file'] : null));
            break;
        // The pages a Canva start leaves (the bin, Cancel, the window's
        // close): only ids this session's start stored, never one a saved
        // page uses (pg_canva_drop_pages()).
        case 'canva_drop':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/canva_start.php');
            respond(array('status' => 'success', 'deleted' => pg_canva_drop_pages(isset($request['ids']) ? $request['ids'] : array())));
            break;
        case 'canva_colors':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/canva_start.php');
            respond(array(
                'status' => 'success',
                'colors' => pg_canva_pick_colors((isset($request['lists']) && is_array($request['lists'])) ? array_slice($request['lists'], 0, pg_canva_max_pages()) : array(), pg_canva_max_colors()),
            ));
            break;

        // The Figma start's import, in steps the window drives so it can
        // show progress: start (the ticked frames read and converted, the
        // variables found), frame (one frame's pictures fetched into the
        // file manager), finish (shared components, pages, the report),
        // stop (what was fetched removed). The token stays on the server.
        case 'figma_import':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/figma.php');
            $fg_step = isset($request['step']) && is_string($request['step']) ? $request['step'] : '';
            $fg_id = isset($request['id']) && is_string($request['id']) ? $request['id'] : '';
            if ($fg_step === 'start') {
                $fg_link = pg_figma_file_link(isset($request['link']) ? $request['link'] : null);
                $fg_run = $fg_link ? pg_figma_import_start($fg_link['key'], isset($request['ids']) && is_array($request['ids']) ? $request['ids'] : array())
                                   : array('ok' => false, 'error' => array('kind' => 'other', 'retry' => 0));
                if (!$fg_run['ok']) {
                    respond(pg_figma_refusal($fg_run['error']));
                }
                respond(array('status' => 'success', 'id' => $fg_run['id'], 'frames' => $fg_run['frames'], 'found' => $fg_run['found']));
            }
            if ($fg_step === 'frame') {
                $fg_run = pg_figma_import_frame($fg_id, isset($request['index']) ? (int)$request['index'] : -1, $user);
            } elseif ($fg_step === 'finish') {
                $fg_run = pg_figma_import_finish($fg_id, $user, !empty($request['variables']));
            } elseif ($fg_step === 'stop') {
                $fg_run = array('ok' => pg_figma_import_stop($fg_id));
            } else {
                $fg_run = array('ok' => false);
            }
            if (!$fg_run['ok']) {
                respond(array('status' => 'error', 'code' => 'gone', 'message' => lang('The import was not found. Start it again.')));
            }
            unset($fg_run['ok']);
            respond(array('status' => 'success') + $fg_run);
            break;

        // A design renamed from the designs list (pg_designer_rename_design()).
        case 'design_rename':
            $dr = pg_designer_rename_design(
                isset($request['style_id']) ? (int)$request['style_id'] : 0,
                (isset($request['name']) && is_scalar($request['name'])) ? (string)$request['name'] : '',
                $user);
            if (!$dr['ok']) {
                respond(array('status' => 'error', 'message' => $dr['error']));
            }
            respond(array('status' => 'success', 'name' => $dr['name'], 'message' => lang('The design was renamed.')));
            break;

        case 'design_delete':
            $style_id = isset($request['style_id']) ? (int)$request['style_id'] : 0;
            $style = $style_id > 0 ? db_item("SELECT style_id, style_layout FROM style WHERE style_id = '$style_id' LIMIT 1") : null;
            if (!$style) {
                respond(array('status' => 'error', 'message' => lang('The style could not be found.')));
            }
            if ($style['style_layout'] !== 'visual_designer') {
                respond(array('status' => 'error', 'message' => lang('Only designs made in the Page Design Studio can be deleted here.')));
            }
            $dd = pg_designer_delete_design($style_id, $user);
            if (!$dd['ok']) {
                respond(array('status' => 'error', 'message' => $dd['error']));
            }
            respond(array('status' => 'success', 'binned' => $dd['binned'], 'folders' => $dd['folders'], 'recycled' => $dd['recycled'], 'message' => pg_designer_delete_design_message($dd)));
            break;

        // ── REVISIONS ────────────────────────────────────────────────
        // The published revisions of a page (includes/fn/page_revisions.php):
        // the list for the History panel, without trees, and one revision
        // with its tree for compare and restore. Reading the history of a
        // page takes the right to edit it: a revision carries the whole
        // tree, which a page's viewers are not entitled to.
        case 'revisions_list':
            $rv_page = isset($request['page_id']) ? (int)$request['page_id'] : 0;
            if ($rv_page <= 0 || !pg_designer_revision_page_ok($rv_page, $user)) {
                respond(array('status' => 'error', 'message' => lang('Page not found.')));
            }
            if (!pg_page_revisions_ready()) {
                respond(array('status' => 'success', 'ready' => false, 'revisions' => array(), 'more' => false));
            }
            $rv_before = isset($request['before_no']) ? (int)$request['before_no'] : 0;
            // One row over the page size tells whether older ones remain.
            list($rv_list, $rv_more) = pg_page_revisions_page(pg_page_revisions_list($rv_page, 51, $rv_before), 50);
            respond(array('status' => 'success', 'ready' => true, 'revisions' => $rv_list, 'more' => $rv_more));
            break;

        // The design's events for History's Activity tab
        // (includes/fn/designer_activity.php), fifty at a time. Every role
        // that opens the editor may ask; the reader keeps a content editor
        // to the pages they may edit. `person`, `page` and `kind` narrow it.
        case 'activity_list':
            $ac_style = isset($request['style_id']) ? (int)$request['style_id'] : 0;
            if ($ac_style <= 0 || !db_value("SELECT COUNT(*) FROM style WHERE style_id = '$ac_style'")) {
                respond(array('status' => 'error', 'message' => lang('Design not found.')));
            }
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_activity.php');
            $ac_before = isset($request['before']) ? (string)$request['before'] : '';
            // The tab's three choosers: person, page, kind.
            $ac_filter = pg_designer_activity_filter(
                isset($request['person']) ? (string)$request['person'] : '',
                isset($request['page']) ? (string)$request['page'] : '',
                isset($request['kind']) ? (string)$request['kind'] : '',
                $user
            );
            respond(array('status' => 'success') + pg_designer_activity_read($ac_style, $user, $ac_before, $ac_filter));
            break;

        case 'revision_get':
            $rv_page = isset($request['page_id']) ? (int)$request['page_id'] : 0;
            $rv_no   = isset($request['revision_no']) ? (int)$request['revision_no'] : 0;
            if ($rv_page <= 0 || !pg_designer_revision_page_ok($rv_page, $user)) {
                respond(array('status' => 'error', 'message' => lang('Page not found.')));
            }
            $rv = pg_page_revision_get($rv_page, $rv_no);
            if (!$rv) {
                respond(array('status' => 'error', 'message' => lang('The revision could not be found.')));
            }
            $rv_tree = json_decode($rv['tree_json']);
            unset($rv['tree_json'], $rv['revision_id']);
            $rv['tree'] = is_object($rv_tree) ? $rv_tree : null;
            respond(array('status' => 'success', 'revision' => $rv));
            break;

        // One picture of Compare's Look tab: a tree of the page (the page on
        // the site, a revision or the draft) drawn as a whole page the way a
        // signed-out visitor is served it, with each element's tree id
        // (data-pg-node), through the SEO check's draft render. Nothing is
        // written and no visit is counted. An empty html tells the editor to
        // draw the picture itself (a page it may only view, a tree the save
        // would refuse, a render that failed).
        case 'compare_render':
            $cr_page = isset($request['page_id']) ? (int)$request['page_id'] : 0;
            $cr_tree = (isset($request['tree_json']) && is_string($request['tree_json'])) ? $request['tree_json'] : '';
            if ($cr_page <= 0 || !pg_designer_revision_page_ok($cr_page, $user)) {
                respond(array('status' => 'error', 'message' => lang('Page not found.')));
            }
            $cr_html = '';
            if ($cr_tree !== '' && strlen($cr_tree) <= 4000000) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_draft.php');
                $cr_render = pg_seo_check_draft_render($cr_page, array(), $cr_tree,
                    (isset($request['widgets']) && is_array($request['widgets'])) ? $request['widgets'] : array(), $user);
                if ($cr_render !== null && $cr_render['error'] === '' && stripos((string)$cr_render['html'], '<html') !== false) {
                    $cr_html = (string)$cr_render['html'];
                }
            }
            respond(array('status' => 'success', 'html' => $cr_html));
            break;

        // Save a stylesheet as a theme: a design CSS file in the file
        // manager (design = 1 is what get_theme_options() lists), written
        // from the Themes panel's light/dark variable blocks. Nothing is
        // changed on the design itself — the editor selects the new
        // file in the theme list and the operator saves as usual.
        case 'theme_save':
            $name = isset($request['name']) ? trim((string)$request['name']) : '';
            $css  = isset($request['css'])  ? (string)$request['css'] : '';
            if ($name === '' || trim($css) === '') {
                respond(array('status' => 'error', 'message' => lang('A theme name and some CSS are required.')));
            }
            if (strlen($css) > 512000) {
                respond(array('status' => 'error', 'message' => lang('The stylesheet is too large.')));
            }
            if (!preg_match('/\.css$/i', $name)) $name .= '.css';
            $file_name = prepare_file_name($name);
            if ($file_name === '' || $file_name === '.css') {
                respond(array('status' => 'error', 'message' => lang('Please enter a valid theme name.')));
            }
            if (check_name_availability(array('name' => $file_name)) == false) {
                respond(array('status' => 'error', 'message' => lang(array('string' => 'The Theme ({var:1}) already exists.', 'vars' => $file_name))));
            }
            // Asked before the file is written: a query that fails ends the
            // request and would leave the file behind.
            $folder_id = (int)db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");
            if (!pg_file_write_whole(FILE_DIRECTORY_PATH . '/' . $file_name, $css)) {
                respond(array('status' => 'error', 'message' => lang(array('string' => '{var:1} could not be written to disk.', 'vars' => $file_name))));
            }
            $theme_id = pg_file_record_new(FILE_DIRECTORY_PATH . '/' . $file_name, $file_name, 'css', array(
                'folder'      => $folder_id,
                'description' => '',
                'size'        => strlen($css),
                'user'        => (int)$user['id'],
                'design'      => '1',
                'theme'       => '0'));
            if (!$theme_id) {
                respond(array('status' => 'error', 'message' => pg_file_not_recorded_message($file_name)));
            }
            log_activity(lang(array('string' => 'theme ({var:1}) was created', 'vars' => $file_name)), $_SESSION['sessionusername']);
            respond(array('status' => 'success', 'id' => $theme_id, 'name' => $file_name));
            break;

        // The look builder and the palette builder of Settings > Design >
        // Theme (includes/fn/design_themes.php). They send choices - a
        // base look and a few picks, or two colours - never CSS; the
        // stylesheet is written here. *_css answers with the stylesheet
        // for the canvas to try on; *_save writes it to the file manager
        // as a design CSS file every design can wear.
        case 'theme_look_css':
        case 'theme_look_save':
            $base     = isset($request['base']) ? (string)$request['base'] : '';
            $controls = (isset($request['controls']) && is_array($request['controls'])) ? $request['controls'] : array();
            $name     = isset($request['name']) ? trim((string)$request['name']) : '';
            $looks    = pg_design_looks();
            if (!isset($looks[$base])) {
                respond(array('status' => 'error', 'message' => lang('Choose the look to start from.')));
            }
            $css = pg_design_custom_look_css($base, $controls, $name !== '' ? $name : $looks[$base]['name']);
            if ($css === false) {
                respond(array('status' => 'error', 'message' => lang('The look could not be made.')));
            }
            if ($sub === 'theme_look_css') {
                respond(array('status' => 'success', 'css' => $css));
            }
            $saved = pg_design_theme_save_file('look', $name, $css, $user['id']);
            if (!is_array($saved)) {
                respond(array('status' => 'error', 'message' => $saved));
            }
            log_activity(lang(array('string' => 'theme ({var:1}) was created', 'vars' => $saved['file'])), $_SESSION['sessionusername']);
            respond(array('status' => 'success', 'key' => 'file-' . $saved['id'], 'name' => $saved['name'], 'url' => $saved['url'],
                'base' => $base, 'controls' => $controls));
            break;

        case 'theme_palette_css':
        case 'theme_palette_save':
            $primary   = isset($request['primary'])   ? trim((string)$request['primary'])   : '';
            $secondary = isset($request['secondary']) ? trim((string)$request['secondary']) : '';
            $name      = isset($request['name']) ? trim((string)$request['name']) : '';
            $css = pg_design_palette_css($primary, $secondary, $name);
            if ($css === false) {
                respond(array('status' => 'error', 'message' => lang('Enter both colours as #RRGGBB.')));
            }
            if ($sub === 'theme_palette_css') {
                respond(array('status' => 'success', 'css' => $css));
            }
            $p = _pg_theme_hex(_pg_theme_rgb($primary));
            $s = _pg_theme_hex(_pg_theme_rgb($secondary));
            $css = pg_design_theme_header(array('kind' => 'palette', 'name' => $name, 'primary' => $p, 'secondary' => $s)) . "\n" . $css;
            $saved = pg_design_theme_save_file('palette', $name, $css, $user['id']);
            if (!is_array($saved)) {
                respond(array('status' => 'error', 'message' => $saved));
            }
            log_activity(lang(array('string' => 'theme ({var:1}) was created', 'vars' => $saved['file'])), $_SESSION['sessionusername']);
            respond(array('status' => 'success', 'key' => 'file-' . $saved['id'], 'name' => $saved['name'], 'url' => $saved['url'],
                'primary' => $p, 'secondary' => $s));
            break;

        // The Variables tab of Settings > Theme
        // (includes/fn/design_variables.php): the model it sends - or, the
        // first time, the design's stored one - on the look and palette of
        // the moment, with the defaults, the stylesheet the canvas tries on,
        // the contrast rows and the tab's rows; with `questions` also the
        // start questions' data. Nothing is written: the design's save
        // writes the file.
        case 'variables_state':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_variables.php');
            $look    = isset($request['look']) ? (string)$request['look'] : '';
            $palette = isset($request['palette']) ? (string)$request['palette'] : '';
            $model   = null;
            if (isset($request['model']) && is_array($request['model'])) {
                $model = $request['model'];
            } elseif (isset($request['style_id']) && (int)$request['style_id'] > 0) {
                $model = pg_design_variables_stored((int)$request['style_id']);
            }
            $state = pg_design_variables_state($model, $look, $palette);
            // "Ask me again": the answers replace the four groups' values.
            if (isset($request['answers'])) {
                $state = pg_design_variables_state(pg_design_variables_from_answers($state['model'],
                    pg_design_variables_answers($request['answers']), $state['defaults']), $look, $palette);
            }
            // Export: the model as a Design Tokens file the editor offers
            // as a download. Import: the text of a file, read in the
            // browser since api.php reads JSON only, answered with the
            // model it gives and what it would change, or the reason it is
            // refused; the tab asks before it uses the model.
            $extra = array();
            if (!empty($request['export'])) {
                $extra['export'] = array('text' => pg_design_variables_tokens_text($state['model']),
                    'count' => pg_design_variables_tokens_export($state['model'])['count'],
                    'name' => pg_design_variables_tokens_file_name(isset($request['name']) ? (string)$request['name'] : ''));
            }
            if (isset($request['tokens']) && is_string($request['tokens'])) {
                $extra['import'] = pg_design_variables_tokens_import($request['tokens'], $state['model'], $state['defaults']);
            }
            respond(array('status' => 'success', 'model' => $state['model'], 'defaults' => $state['defaults'],
                'css' => $state['css'], 'contrast' => $state['contrast'], 'stored' => $model !== null,
                'list' => pg_design_variables_client_list()) + $extra
                + (empty($request['questions']) ? array() : array('questions' => pg_design_variables_questions())));
            break;

        // "Clean up" (includes/fn/design_cleanup_list.php): the saved
        // design's style rules, files, shared components and variables
        // nothing uses, each with what the window shows. Read only.
        case 'cleanup_list':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_cleanup_list.php');
            $lists = pg_cleanup_design_lists(isset($request['style_id']) ? (int)$request['style_id'] : 0);
            if ($lists === null) {
                respond(array('status' => 'error', 'message' => lang('Not found.')));
            }
            foreach ($lists['files']['rows'] as $i => $f) {
                $lists['files']['rows'][$i]['url'] = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . rawurlencode($f['name']) . '?v=' . $f['time'];
            }
            respond(array('status' => 'success') + $lists);
            break;

        // "Remove" of the Clean up window
        // (includes/fn/design_cleanup_remove.php): what is ticked and still
        // unused. Files go to the Recycle Bin and shared components are
        // deleted here; the rules and variables come back without the
        // ticked ones, for the editor to save after its snapshot.
        case 'cleanup_remove':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_cleanup_remove.php');
            $cu_ticked = isset($request['ticked']) && is_array($request['ticked']) ? $request['ticked'] : array();
            $cu_done = pg_cleanup_remove(isset($request['style_id']) ? (int)$request['style_id'] : 0, $cu_ticked, $user);
            if ($cu_done === null) {
                respond(array('status' => 'error', 'message' => lang('Not found.')));
            }
            respond(array('status' => 'success') + $cu_done);
            break;

        // The Style guide sheet of the Preview menu
        // (includes/fn/design_style_guide.php): the model of what the
        // design is made of, from the variables the editor holds (or, with
        // none sent, the stored file), the look and palette of the moment,
        // the canvas's own stylesheet text and the shared components with
        // the pages each is on. Reads only.
        case 'style_guide':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_variables.php');
            $look    = isset($request['look']) ? (string)$request['look'] : '';
            $palette = isset($request['palette']) ? (string)$request['palette'] : '';
            $model   = null;
            if (isset($request['model']) && is_array($request['model'])) {
                $model = $request['model'];
            } elseif (isset($request['style_id']) && (int)$request['style_id'] > 0) {
                $model = pg_design_variables_stored((int)$request['style_id']);
            }
            $state = pg_design_variables_state($model, $look, $palette);
            $css = (isset($request['css']) && is_string($request['css'])) ? substr($request['css'], 0, PG_STYLE_GUIDE_CSS_MAX) : '';
            $sg_rows = db_items("SELECT id, name, system_region_config FROM shared_components");
            $sg_rows = is_array($sg_rows) ? $sg_rows : array();
            $guide = pg_style_guide_model($model === null ? null : $state['model'], $state['defaults'], $css, $sg_rows);
            $sg_ids = array();
            foreach ($guide['blocks']['components']['rows'] as $sg_row) $sg_ids[] = $sg_row['id'];
            $guide['blocks']['components']['rows'] = pg_style_guide_component_pages($guide['blocks']['components']['rows'],
                $sg_ids ? pg_shared_component_usage($sg_ids) : array());
            respond(array('status' => 'success', 'guide' => $guide));
            break;

        // ── MY LIBRARY'S FILE ────────────────────────────────────────
        // includes/fn/designer_library_io.php. Export answers with the text
        // of one file holding the chosen items (every item when none is
        // chosen), named after the site; the editor offers it as a
        // download. Import takes the text of such a file, read in the
        // browser since api.php reads JSON only, refuses it whole with the
        // reason when one item fails the checks, and answers with one row
        // per item kept. Designer roles only (pg_library_may()); the list
        // above does not open them to a content-level operator.
        case 'library_export':
        case 'library_import':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_library_io.php');
            if (!pg_library_may($sub === 'library_export' ? 'export' : 'import', $user)) {
                respond(array('status' => 'error', 'message' => lang('Permission denied.')));
            }
            if ($sub === 'library_export') {
                $lib_items = pg_library_export_items(isset($request['ids']) && is_array($request['ids']) ? $request['ids'] : array());
                $lib_text = $lib_items ? pg_library_export_text($lib_items, date('Y-m-d')) : '';
                respond(array('status' => 'success', 'count' => count($lib_items),
                              'name' => pg_library_export_file_name(defined('ORGANIZATION_NAME') ? ORGANIZATION_NAME : ''),
                              'text' => $lib_text,
                              // Said at once: Import would refuse the file.
                              'too_large' => strlen($lib_text) > PG_LIBRARY_EXPORT_MAX));
            }
            $lib_file = isset($request['file']) ? basename((string)$request['file']) : '';
            $lib_read = pg_library_import_read(isset($request['text']) ? (string)$request['text'] : '');
            if (isset($lib_read['error'])) {
                respond(array('status' => 'error', 'code' => $lib_read['error'],
                              'message' => pg_library_import_message($lib_read['error'], $lib_file, $lib_read['item'], $lib_read['detail'])));
            }
            $lib_kept = pg_library_import_save($lib_read['items'], $user['id']);
            if (!is_array($lib_kept)) {
                respond(array('status' => 'error', 'message' => $lib_kept));
            }
            log_activity(lang(array('string' => '{var:1} item(s) were imported into My library', 'vars' => count($lib_kept['rows']))), $_SESSION['sessionusername']);
            respond(array('status' => 'success', 'rows' => $lib_kept['rows']));
            break;

        // ── PROTOTYPE SHARE LINKS ────────────────────────────────────
        // The Share prototype dialog (includes/fn/prototype_links.php): a
        // design's links, a new one, a link's address shown again, and
        // revoking one. Designers only, like the Schedule section: the
        // list above does not open them to a content-level operator.
        // What the links of a design lead to, for the Prototype view
        // (includes/fn/prototype_map.php): read-only, and a content-level
        // operator is told nothing about pages hidden from them.
        case 'prototype_map':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_map.php');
            respond(pg_proto_map($request, $user));
            break;

        // The Status lens's review marks (includes/fn/prototype_status.php):
        // read-only, designers only like the share links it reads; the
        // list above does not open it to a content-level operator.
        case 'prototype_status':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_links.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_status.php');
            respond(pg_proto_status($request, $user));
            break;

        // The Visitors lens's views a live page (includes/fn/prototype_visitors.php):
        // read-only, for whoever may open Visitors as the Clicks layer.
        case 'prototype_visitors':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_visitors.php');
            respond(pg_proto_visitors($request, $user));
            break;

        case 'prototype_links':
        case 'prototype_link_create':
        case 'prototype_link_address':
        case 'prototype_link_revoke':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_links.php');
            respond(pg_proto_links_panel($sub, $request, $user));
            break;

        // "Preview on a phone" (includes/fn/prototype_phone.php): the
        // person's phone link of the design found again or made, and ended.
        // Designers only, like the share links above.
        case 'prototype_phone':
        case 'prototype_phone_end':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_links.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_phone.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/qr.php');
            // The answer holds the link's address and its code: never kept
            // by a browser or a proxy.
            header('Cache-Control: no-store, private');
            respond(pg_proto_phone_panel($sub, $request, $user));
            break;

        // The figures of the "Clicks" layer (assets/js/style_designer_clicks.js):
        // one page over the last 30 or 7 days, all devices or one, in the
        // shape GET /reports/page-clicks gives a page; with a record, its
        // rows on the page, and all records' when it is not told to the
        // person. page_clicks_records names the page's counted records for
        // the layer's choice. Read-only, for whoever may open Visitors, the
        // right sdDesign.clicks is handed by
        // (pg_page_clicks_designer_config()). Labels and addresses were sent
        // by visitors' browsers: the part draws them as text.
        case 'page_clicks':
        case 'page_clicks_records':
            if (!pg_page_clicks_may_view($user)) {
                respond(array('status' => 'error', 'message' => lang('Permission denied.')));
            }
            if (!pg_page_clicks_ready()) {
                respond(array('status' => 'error', 'message' => lang('The database has not been upgraded yet. Run the software update first.')));
            }
            $pc_page = isset($request['page_id']) ? (int)$request['page_id'] : 0;
            if (!pg_designer_page_opens($pc_page, $user)) $pc_page = 0;
            $pc_name = ($pc_page > 0) ? db_value("SELECT page_name FROM page WHERE page_id = '" . $pc_page . "'") : null;
            if (($pc_name === null) || ($pc_name === false)) {
                respond(array('status' => 'error', 'message' => lang('Invalid ID.')));
            }
            $pc_device = (isset($request['device']) && is_string($request['device'])) ? $request['device'] : '';
            $pc_window = pg_page_clicks_designer_window(time(), isset($request['days']) ? $request['days'] : 30);
            require_once(PG_FUNCTIONS_DIR . '/includes/panel/designer_clicks.php');
            if ($sub === 'page_clicks_records') {
                respond(array('status' => 'success') + pg_designer_clicks_records($user, $pc_page, $pc_window[1], 30, isset($request['q']) ? $request['q'] : ''));
            }
            $pc_asked = (isset($request['record']) && is_string($request['record'])) ? $request['record'] : '';
            $pc_record = ($pc_asked !== '') ? pg_designer_clicks_one($user, $pc_asked) : null;
            $pc_item = $pc_record ? array('type' => $pc_record['type'], 'id' => $pc_record['id']) : array();
            $pc_figures = pg_page_clicks_page($pc_page, $pc_window[0], $pc_window[1], $pc_device, PG_PAGE_CLICKS_ELEMENTS, $pc_item);
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_trouble.php');
            $pc_figures['trouble'] = pg_page_trouble_page($pc_page, $pc_window[0], $pc_window[1], $pc_device, $pc_figures['views'], PG_PAGE_TROUBLE_ELEMENTS, $pc_item);
            $pc_since = '';
            if ($pc_record && !$pc_figures['elements'] && !$pc_figures['other']) {
                $pc_since = pg_designer_clicks_since($pc_page, $pc_window[1], 400);
            }
            if (!defined('PG_API_PANEL')) {
                define('PG_API_PANEL', true);
            }
            require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/page_clicks.php');
            // on: the switch as saved, which the layer's "Turn on" reads
            // back, its post's answer telling nothing.
            respond(array(
                'status' => 'success',
                'on'     => pg_page_clicks_switch_on(),
                'page'   => api_page_clicks_page_present($pc_page, (string)$pc_name, $pc_figures),
                // Whether the page has counted records at all; the record
                // the figures are of, null for all; asked for one that could
                // not be shown; the first day a record was counted here,
                // told when the asked one has no clicks.
                'records' => (pg_designer_clicks_since($pc_page, date('Y-m-d'), 30) !== ''),
                'record'  => $pc_record ? array('key' => $pc_record['key'], 'name' => $pc_record['name']) : null,
                'record_missing' => ($pc_asked !== '') && !$pc_record,
                'since'   => ($pc_since !== '') ? prepare_form_data_for_output($pc_since, 'date', false) : '',
            ));
            break;

        default:
            respond(array('status' => 'error', 'message' => lang('Unknown action.')));
    }
}

// Whether the file of this stored name is a document the ERP module keeps
// (an issued invoice's PDF, a receipt's scan): get_file.php serves it only
// with the ERP right, and nothing outside that module writes or deletes it.
function pg_panel_designer_file_erp_refused($name)
{
    return pg_files_include_erp_document(db_values("SELECT id FROM files WHERE name = '" . e((string) $name) . "'"));
}

function pg_panel_designer_file($request, $action)
{
    // DESIGNER FILES
    // Visual Pinegrap Editor's "New CSS/JS/JSON File" actions create a real
    // file (disk + `files` row) at click time so the asset is available
    // immediately in View Files and is referenced via a stable URL — same
    // mechanism create_file.php uses for manual file creation.

    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    validate_token();
    $user = validate_user();

    // Admin (0) and designer (1) only — symmetric with shared_component.
    // Manager is 2 and does not shape the design.
    if ((int) $user['role'] > 1) {
        respond(array('status' => 'error', 'message' => lang('Permission denied.')));
    }

    if (!defined('FILE_DIRECTORY_PATH')) {
        respond(array('status' => 'error', 'message' => 'FILE_DIRECTORY_PATH is not defined.'));
    }

    $df_sub = isset($request['sub_action']) ? $request['sub_action'] : '';

    switch ($df_sub) {

        // LIST_FOLDERS — return both flat data AND the rendered <option>
        // HTML produced by select_folder() so the assets panel modal can
        // either dump the HTML (matching the panel's folder lists:
        // hierarchical indent + access-control colour + [ARCHIVED] tag)
        // or render its own UI from the data.
        case 'list_folders':
            $df_options_html = select_folder(0);
            respond(array(
                'status'       => 'success',
                'options_html' => $df_options_html,
            ));
            break;

        case 'create':
            $df_type   = isset($request['type'])   ? strtolower(trim($request['type'])) : '';
            $df_base   = isset($request['name'])   ? trim($request['name'])             : '';
            $df_folder = isset($request['folder']) ? (int) $request['folder']            : 0;
            // Design flag (1 = design file). Only honoured for admin (0) /
            // designer (1) — basic users in folder ACLs shouldn't be able
            // to upload "design files" they cannot manage. Manager (2)
            // never reaches this endpoint via the assets panel anyway
            // because they don't have designer-area access.
            $df_design = !empty($request['design']) ? 1 : 0;
            if ((int) $user['role'] > 1) {
                $df_design = 0;
            }
            // Optional file description — same column View Files surfaces.
            $df_desc = isset($request['description']) ? trim((string)$request['description']) : '';

            if (!in_array($df_type, array('css', 'js', 'json'), true)) {
                respond(array('status' => 'error', 'message' => 'Invalid file type.'));
            }
            // Folder is required — the file lists join on folder.folder_id
            // and leave out rows where the join misses, so a folder=0 file
            // is invisible in the file manager. Reject the create instead
            // of silently writing an unreachable file.
            if ($df_folder <= 0) {
                respond(array('status' => 'error', 'message' => 'Folder is required.'));
            }
            $df_folder_ok = db_value("SELECT folder_id FROM folder WHERE folder_id = '" . (int)$df_folder . "' LIMIT 1");
            if (!$df_folder_ok) {
                respond(array('status' => 'error', 'message' => 'Folder not found.'));
            }
            // Role-3 (contributor) must actually have access to the folder.
            if ((int)$user['role'] === 3) {
                $df_acl = get_folders_that_user_has_access_to($user['id']);
                if (!in_array($df_folder, $df_acl)) {
                    respond(array('status' => 'error', 'message' => lang('Permission denied.')));
                }
            }
            // Default base name when caller omits it
            if ($df_base === '') {
                $df_base = ($df_type === 'css' ? 'style' : ($df_type === 'js' ? 'script' : 'data')) . '.' . $df_type;
            }
            // Force the extension to match the requested type
            $df_ext = strtolower(pathinfo($df_base, PATHINFO_EXTENSION));
            if ($df_ext !== $df_type) {
                $df_base = preg_replace('/\.[^.]+$/', '', $df_base) . '.' . $df_type;
            }
            $df_base = prepare_file_name($df_base);
            // get_unique_name walks the page/file/folder name space so the URL
            // path won't collide with an existing page route either.
            $df_name = get_unique_name(array('name' => $df_base, 'type' => 'file'));

            // Caller may seed initial content (used by the upload flow,
            // which already has the file body in memory). Empty string and
            // missing key both fall back to a type-appropriate default.
            if (array_key_exists('content', $request) && is_string($request['content']) && $request['content'] !== '') {
                $df_content = $request['content'];
            } else {
                $df_content = ($df_type === 'json') ? '{}' : '';
            }

            // Written whole or not at all, so a full disk or an unwritable
            // folder never leaves a cut-off file with a row of its own.
            $df_path = FILE_DIRECTORY_PATH . '/' . $df_name;
            if (!pg_file_write_whole($df_path, $df_content)) {
                respond(array('status' => 'error', 'message' => lang(array('string' => '{var:1} could not be written to disk.', 'vars' => $df_name))));
            }
            $df_size = strlen($df_content);

            $df_id = pg_file_record_new($df_path, $df_name, $df_type, array(
                'folder'      => (int)$df_folder,
                'description' => (string)$df_desc,
                'size'        => (int)$df_size,
                'design'      => (int)$df_design,
                'user'        => (int)$user['id']));
            if (!$df_id) {
                respond(array('status' => 'error', 'message' => pg_file_not_recorded_message($df_name)));
            }

            log_activity(lang(array('string' => 'file ({var:1}) was created', 'vars' => $df_name)), $_SESSION['sessionusername']);

            respond(array(
                'status'  => 'success',
                'name'    => $df_name,
                'url'     => OUTPUT_PATH . $df_name,
                'type'    => $df_type,
                'content' => $df_content,
            ));
            break;

        // READ — return the on-disk content of a managed file. Bound to
        // `files` rows so we never serve arbitrary paths from the host.
        case 'read':
            $df_name = isset($request['name']) ? trim($request['name']) : '';
            if ($df_name === '') {
                respond(array('status' => 'error', 'message' => 'Name is required.'));
            }
            $df_name_safe = prepare_file_name(basename($df_name));
            if ($df_name_safe === '' || $df_name_safe !== $df_name) {
                respond(array('status' => 'error', 'message' => 'Invalid file name.'));
            }
            $df_row = db_value("SELECT type FROM files WHERE name = '" . e($df_name_safe) . "' LIMIT 1");
            if (!$df_row && $df_row !== '0') {
                respond(array('status' => 'error', 'message' => 'File is not registered in files table.'));
            }
            if (pg_panel_designer_file_erp_refused($df_name_safe)) {
                respond(array('status' => 'error', 'message' => lang('ERP documents are read-only in the file manager.')));
            }
            // The key that signs the site's mail never leaves the server
            // and only the SMTP settings write it.
            if (pg_file_withheld($df_name_safe)) {
                respond(array('status' => 'error', 'message' => lang('Access denied')));
            }
            $df_path = FILE_DIRECTORY_PATH . '/' . $df_name_safe;
            if (!file_exists($df_path)) {
                respond(array('status' => 'error', 'message' => 'File missing on disk.'));
            }
            $df_content = @file_get_contents($df_path);
            if ($df_content === false) {
                respond(array('status' => 'error', 'message' => 'Could not read file.'));
            }
            respond(array(
                'status'  => 'success',
                'name'    => $df_name_safe,
                'content' => $df_content,
            ));
            break;

        // DELETE — destructive: remove the on-disk file + its `files` row.
        // The caller should confirm with the user first; this endpoint
        // does not prompt. Limited to rows already in `files` so callers
        // can't unlink arbitrary host paths.
        case 'delete':
            $df_name = isset($request['name']) ? trim($request['name']) : '';
            if ($df_name === '') {
                respond(array('status' => 'error', 'message' => 'Name is required.'));
            }
            $df_name_safe = prepare_file_name(basename($df_name));
            if ($df_name_safe === '' || $df_name_safe !== $df_name) {
                respond(array('status' => 'error', 'message' => 'Invalid file name.'));
            }
            $df_row_q = db_q("SELECT id, name, folder, activated_desktop_theme, activated_mobile_theme FROM files WHERE name = ? LIMIT 1", array((string) $df_name_safe));
            if (!$df_row_q || mysqli_num_rows($df_row_q) === 0) {
                respond(array('status' => 'error', 'message' => 'File is not registered in files table.'));
            }
            $df_row = mysqli_fetch_assoc($df_row_q);
            if (pg_panel_designer_file_erp_refused($df_name_safe)) {
                respond(array('status' => 'error', 'message' => lang('ERP documents are read-only in the file manager.')));
            }
            // Role-3 (contributor) needs explicit access to the file's folder.
            if ((int)$user['role'] === 3) {
                $df_acl = get_folders_that_user_has_access_to($user['id']);
                if (!in_array($df_row['folder'], $df_acl)) {
                    respond(array('status' => 'error', 'message' => lang('Permission denied.')));
                }
            }
            // The theme the site is drawn with stays, as in the File Manager.
            require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
            $df_live_theme_refusal = pg_recycle_live_theme_refusal($df_row);
            if ($df_live_theme_refusal !== '') {
                respond(array('status' => 'error', 'message' => $df_live_theme_refusal));
            }
            $df_path = FILE_DIRECTORY_PATH . '/' . $df_name_safe;
            if (file_exists($df_path)) {
                if (!@unlink($df_path)) {
                    respond(array('status' => 'error', 'message' => 'Could not delete file from disk.'));
                }
            }
            pg_cloudflare_note_files(array($df_row['id']));
            db("DELETE FROM files WHERE id = '" . (int)$df_row['id'] . "' LIMIT 1");
            log_activity(lang(array('string' => 'file ({var:1}) was deleted', 'vars' => $df_name_safe)), $_SESSION['sessionusername']);
            respond(array('status' => 'success', 'name' => $df_name_safe));
            break;

        // SAVE — overwrite an existing managed file. Limited to file rows
        // already present in `files` (so callers can't write arbitrary paths).
        case 'save':
            $df_name = isset($request['name']) ? trim($request['name']) : '';
            $df_content = isset($request['content']) ? (string)$request['content'] : '';
            if ($df_name === '') {
                respond(array('status' => 'error', 'message' => 'Name is required.'));
            }
            $df_name_safe = prepare_file_name(basename($df_name));
            if ($df_name_safe === '' || $df_name_safe !== $df_name) {
                respond(array('status' => 'error', 'message' => 'Invalid file name.'));
            }
            $df_exists = db_value("SELECT COUNT(*) FROM files WHERE name = '" . e($df_name_safe) . "'");
            if (!$df_exists) {
                respond(array('status' => 'error', 'message' => 'File is not registered in files table.'));
            }
            if (pg_panel_designer_file_erp_refused($df_name_safe)) {
                respond(array('status' => 'error', 'message' => lang('ERP documents are read-only in the file manager.')));
            }
            // The key that signs the site's mail never leaves the server
            // and only the SMTP settings write it.
            if (pg_file_withheld($df_name_safe)) {
                respond(array('status' => 'error', 'message' => lang('Access denied')));
            }
            $df_path = FILE_DIRECTORY_PATH . '/' . $df_name_safe;
            // A full disk or an unwritable folder leaves the stored file and
            // its row as they were.
            if (!pg_file_write_whole($df_path, $df_content)) {
                respond(array('status' => 'error', 'message' => lang(array('string' => '{var:1} could not be written to disk.', 'vars' => $df_name_safe))));
            }
            db("UPDATE files SET size = '" . (int)strlen($df_content) . "', timestamp = UNIX_TIMESTAMP()
                    WHERE name = '" . e($df_name_safe) . "'");
            respond(array('status' => 'success', 'name' => $df_name_safe, 'size' => (int)strlen($df_content)));
            break;

        default:
            respond(array('status' => 'error', 'message' => 'Unknown sub_action.'));
    }
}

function pg_panel_dynamic_region_code($request, $action)
{
    // The visual designer's code tab of a dynamic region (the region node
    // names it). The code runs as PHP on every page that places the region,
    // so the right is the one edit_dynamic_region.php asks for, and the row
    // and the log are written as that screen writes them.

    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    validate_token();
    $user = validate_user();

    // Administrators only, as the classic screen
    // (validate_area_access($user, 'administrator')). The general gate has
    // already let designers (1) through; they place the region but do not
    // write its code.
    if ((int) $user['role'] !== 0) {
        respond(array('status' => 'error', 'message' => lang('Permission denied.')));
    }

    $name = (isset($request['name']) && is_string($request['name'])) ? $request['name'] : '';
    $region = ($name !== '')
        ? db_item("SELECT dregion_id AS id, dregion_name AS name, dregion_code AS code FROM dregion WHERE dregion_name = '" . escape($name) . "'")
        : false;

    if (!$region) {
        respond(array('status' => 'error', 'message' => lang('Record not found.')));
    }

    $sub = isset($request['sub_action']) ? $request['sub_action'] : '';

    if ($sub === 'read') {
        respond(array('status' => 'success', 'id' => (int) $region['id'], 'name' => $region['name'], 'content' => (string) $region['code']));
    }

    if ($sub === 'save') {
        if (!isset($request['content']) || !is_string($request['content'])) {
            respond(array('status' => 'error', 'message' => lang('Invalid request.')));
        }

        db(
            "UPDATE dregion
            SET
                dregion_code = '" . escape($request['content']) . "',
                dregion_user = '" . (int) $user['id'] . "',
                dregion_timestamp = UNIX_TIMESTAMP()
            WHERE dregion_id = '" . (int) $region['id'] . "'"
        );

        log_activity(lang(array('string' => '{var:1} ({var:2}) was modified', 'vars' => array(lang('dynamic region'), $region['name']))), $_SESSION['sessionusername']);

        respond(array('status' => 'success'));
    }

    respond(array('status' => 'error', 'message' => lang('Invalid action.')));
}

function pg_panel_layout_code($request, $action)
{
    // The visual designer's code tab of a page's custom layout (the page's
    // system region opens it), and the layout editor screen of a page not
    // on a visual design (edit_page_layout.php). The layout is a PHP file
    // the page render includes, so the right is the layout editor's: the
    // general gate's role 1 or better, checked here again.

    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    validate_token();
    $user = validate_user();

    if ((int) $user['role'] > 1) {
        respond(array('status' => 'error', 'message' => lang('Permission denied.')));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

    $page_id = isset($request['page_id']) ? $request['page_id'] : '';
    $drawn = (pg_layout_file_name($page_id) !== '') ? pg_layout_drawn_pages(array((int) $page_id)) : array();
    $page = isset($drawn[(int) $page_id]) ? $drawn[(int) $page_id] : false;

    if (!$page) {
        respond(array('status' => 'error', 'message' => lang('Record not found.')));
    }

    // Only a page that draws a custom layout has one to edit: its layout
    // type custom, or its style's override, as render_layout() reads it.
    if (!pg_layout_drawn_custom($page['drawn'])) {
        respond(array('status' => 'error', 'message' => lang('This page does not use a custom layout.')));
    }

    $sub = isset($request['sub_action']) ? $request['sub_action'] : '';

    if ($sub === 'read') {
        $layout = pg_layout_read($page_id);

        respond(array(
            'status' => 'success',
            'content' => $layout ? (string) $layout['content'] : '',
            'modified' => $layout ? (int) $layout['modified'] : 0,
            'read_only' => pg_hosted(),
        ));
    }

    // The generated layout, for the editor to show; nothing is saved until
    // the tab is.
    if ($sub === 'regenerate') {
        respond(array('status' => 'success', 'content' => (string) pg_layout_generated((int) $page_id)));
    }

    // A custom form page's layout as the elements of a custom_form widget
    // (includes/fn/layout_convert.php); nothing is written, the editor
    // places the widget beside the region.
    if ($sub === 'convert') {
        if ($page['type'] !== 'custom form') {
            respond(array('status' => 'error', 'message' => lang('Only a custom form layout can be converted.')));
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
        // generate_form_layout_content() below: pg_layout_read() loads the
        // file only for a page with no saved layout.
        require_once(PG_FUNCTIONS_DIR . '/generate_layout_content.php');

        $layout = pg_layout_read($page_id);
        $fields = pg_cf_load_page_fields((int) $page_id);
        $result = pg_layout_form_convert(
            $layout ? (string) $layout['content'] : '',
            $fields,
            array(
                'page_id' => (int) $page_id,
                'submit_label' => (string) db_value("SELECT submit_button_label FROM custom_form_pages WHERE page_id = '" . (int) $page_id . "'"),
                'generated' => (string) generate_form_layout_content(array('page_id' => (int) $page_id)),
            )
        );

        if (!$result['ok']) {
            respond(array('status' => 'error', 'message' => lang('The layout could not be read.')));
        }

        respond(array(
            'status' => 'success',
            'tree' => $result['tree'],
            'dropped' => $result['dropped'],
            'missing' => count($result['missing']),
            // Read by the save's own rule, so the editor names them before it.
            'choices' => pg_layout_form_choice_losses($result['tree'], $fields, (int) $page_id),
        ));
    }

    // A page's own layout file of a type the converter maps as its
    // widget's design elements (pg_layout_type_file_convert()), the row
    // template from the starter the editor sends; nothing is written, the
    // editor puts the widget in the region's place.
    if ($sub === 'convert_type') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');

        $facts = pg_classic_type_facts(array((int) $page_id));
        $f = isset($facts[(int) $page_id]) ? $facts[(int) $page_id] : null;
        $code = $f ? pg_layout_type_code((int) $page_id, $f) : null;

        if ($code === null) {
            respond(array('status' => 'error', 'message' => lang('This page\'s layout cannot be converted.')));
        }

        $starter = (isset($request['starter']) && is_array($request['starter'])) ? $request['starter'] : array();
        $result = pg_layout_type_file_convert($f, $code, $starter);

        if (!$result['ok']) {
            respond(array('status' => 'error', 'message' => lang('The layout could not be read.')));
        }

        respond(array(
            'status' => 'success',
            'kind' => (string) $f['kind'],
            'tree' => $result['tree'],
            'cfg' => (object) $result['cfg'],
            'dropped' => pg_layout_dropped_rows($result['dropped']),
        ));
    }

    if ($sub === 'save') {
        if (!isset($request['content']) || !is_string($request['content'])) {
            respond(array('status' => 'error', 'message' => lang('Invalid request.')));
        }

        $result = pg_layout_save($page_id, $request['content']);

        if (!$result['ok']) {
            respond(array('status' => 'error', 'message' => $result['message']));
        }

        respond(array('status' => 'success', 'modified' => (int) $result['modified']));
    }

    respond(array('status' => 'error', 'message' => lang('Invalid action.')));
}
