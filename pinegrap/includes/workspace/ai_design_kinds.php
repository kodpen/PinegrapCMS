<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the design writes an assistant proposes beside the kinds of
 * changes.php: a page's earlier version put back, and a release bundle
 * published. Both go on the site at once, so a person presses every time:
 * no leave, no flow and no scheduled change applies one. The press runs the
 * write the History panel, the Bundles screen and the Site API's routes
 * (/design/pages/{id}/revisions/{no}/restore, /design/bundles/{id}/publish)
 * run, with the holds they ask.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_list.php');

/**
 * The permissions of the application each kind of the design is read and
 * written under: the scopes of the Site API's /design routes. Pure.
 *
 * @return array kind => read, write
 */
function ws_ai_dk_scopes()
{
    return array_fill_keys(array('page_restore', 'bundle_publish', 'page_times', 'ad', 'ad_region', 'auto_dialog', 'common_region'),
        array('read' => 'design:read', 'write' => 'design:write'));
}

/**
 * The kinds this file adds to ws_change_types(): an earlier version of a
 * page put back (the id is the page's), a release bundle published, a
 * page's times to go on the site and come off it. person_only keeps every
 * path but a person's own press from applying one
 * (ws_change_person_only()); with it each field is tier 3 and ask_always
 * is set, so neither an agent's tier nor a leave reaches them.
 *
 * @param array|null $ready revisions, bundles, times: whether their tables are there; null asks
 * @return array kind => as ws_change_types() holds one
 */
function ws_ai_dk_kinds($ready = null)
{
    $ready = ($ready !== null) ? $ready : array(
        'revisions' => pg_page_revisions_ready(),
        'bundles'   => pg_page_bundles_ready(),
        'times'     => pg_page_schedule_ready() && pg_page_draft_ready(),
    );
    $page = array('right' => 'designs', 'tag' => 'page', 'scope' => 'design:read', 'table' => 'page', 'key' => 'page_id',
        'actions' => array('update'), 'names' => array('page_title', 'page_name'), 'ask_always' => true, 'person_only' => true);
    $kinds = array();

    if (!empty($ready['revisions'])) {
        $kinds['page_restore'] = $page + array(
            'label'  => lang('Earlier version of a page'),
            'area'   => 'pages', 'hint' => 'earlier version',
            'fields' => array('revision' => array('int', array(1, 2147483647), lang('Revision'), '__revision')),
            'tier3'  => array('revision'),
            'guide'  => 'Puts an earlier version of a page back, live at once unless the page is a draft. id is the page\'s (search_records type page); revision is one of the numbers search_records gives for type page_restore with the page\'s id as the query. The page\'s name, title, settings and times stay, and what it shows now stays in its History. Only a person applies it, by its own button',
        );
    }

    if (!empty($ready['times'])) {
        $kinds['page_times'] = $page + array(
            'label'  => lang('Publish times of a page'),
            'area'   => 'pages', 'hint' => 'goes on, comes off',
            'fields' => array(
                'publish_at'   => array('text', 40, lang('Goes on the site'), '__publish_at'),
                'unpublish_at' => array('text', 40, lang('Comes off the site'), '__unpublish_at'),
            ),
            'tier3'  => array('publish_at', 'unpublish_at'),
            'guide'  => 'When a page goes on the site and comes off it. id is the page\'s (search_records type page). Each time is YYYY-MM-DD HH:MM in the site\'s time zone, "" for none; name only the ones to change. A publish time ahead keeps the page a draft until then, so a page on the site goes off it at once. The home page takes neither. Only a person applies it, by its own button',
        );
    }

    if (!empty($ready['bundles'])) {
        $kinds['bundle_publish'] = array(
            'label'       => lang('Release bundle'),
            'area'        => 'pages', 'hint' => 'a release',
            'right'       => 'designs',
            'tag'         => '',
            'scope'       => 'design:read',
            'table'       => 'page_bundle',
            'actions'     => array('update'),
            'names'       => array('name'),
            'fields'      => array('published' => array('bool', 0, lang('On the site'), '__published')),
            'tier3'       => array('published'),
            'ask_always'  => true,
            'person_only' => true,
            'guide'       => 'published true puts every waiting page of a release bundle on the site at once. Find the bundle with search_records (type bundle_publish). A bundle is made, changed and taken back on the Bundles screen. Only a person applies it, by its own button',
        );
    }

    return $kinds + ws_ai_dp_kinds();
}

/**
 * ws_change_allowed() for the design's kinds: whoever may do the same in
 * the editor's History panel and on the Bundles and Ads screens, an
 * administrator or a designer. Null for another kind. Pure.
 *
 * @param array  $viewer
 * @param string $type
 * @return bool|null
 */
function ws_ai_dk_allowed($viewer, $type)
{
    return isset(ws_ai_dk_scopes()[(string) $type]) ? pg_page_bundle_user_may($viewer) : null;
}

/**
 * The person as the design's writers take one.
 *
 * @param array $viewer
 * @return array id, role, username
 */
function ws_ai_dk_user($viewer)
{
    return array('id' => (int) $viewer['id'], 'role' => (int) $viewer['role'],
        'username' => ws_account_username($viewer['id']));
}

/**
 * The page a change is about, of a visual design and not in the Recycle
 * Bin, or why it is none.
 *
 * @param int $page_id
 * @return array page (pg_design_ai_page(), null for none), error
 */
function ws_ai_dk_page($page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

    $page = pg_design_ai_page($page_id);

    return array('page' => $page, 'error' => $page ? '' : pg_design_ai_page_problem_text(pg_design_ai_page_problem($page_id)));
}

/**
 * The times a change sets, as unix times (0 for none). Pure but for the
 * site's time zone.
 *
 * @param array $values
 * @return array|string publish_at and unpublish_at, the ones given; the field that is no time
 */
function ws_ai_dk_times($values)
{
    $times = array();

    foreach (array('publish_at', 'unpublish_at') as $field) {
        if (array_key_exists($field, (array) $values)) {
            $parsed = pg_page_schedule_parse($values[$field]);

            if (!$parsed['ok']) {
                return $field;
            }

            $times[$field] = (int) $parsed['time'];
        }
    }

    return $times;
}

/**
 * ws_change_check() for the design's kinds, asked when a change is proposed
 * and again as it is pressed: the holds of the screens (a page open in the
 * editor, a prototype's approval, an experiment, a page of a bundle
 * published by hand since), each in the screen's own words.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return string why not, or ''
 */
function ws_ai_dk_check($viewer, $type, $action, $record, $values)
{
    if (ws_ai_dk_allowed($viewer, $type) !== true) {
        return lang('Access denied.');
    }

    if (($action !== 'create') && !is_array($record)) {
        return lang('Record not found.');
    }

    if ($type === 'bundle_publish') {
        return ws_ai_dk_bundle_check($viewer, $record, $values);
    }

    if (($type === 'page_restore') || ($type === 'page_times')) {
        return ws_ai_dk_page_write($viewer, $type, $record, $values, true)['error'];
    }

    return ws_ai_dp_check($type, $action, $record, $values);
}

/**
 * Whether a bundle may be published now, as its Publish dialog checks it.
 * The dialog's choice for a page published by hand since its copy was made
 * is the screen's, so such a bundle is refused here.
 *
 * @param array $viewer
 * @param array $record the page_bundle row
 * @param array $values
 * @return string why not, or ''
 */
function ws_ai_dk_bundle_check($viewer, $record, $values)
{
    if (empty($values['published'])) {
        return lang('A release bundle is taken back on the Bundles screen.');
    }

    $check = pg_page_bundle_publish_check($record, ws_ai_dk_user($viewer));
    $reason = pg_page_bundle_time_held_reason($check['plan'], $check['error']);

    return (($reason === '') && empty($check['plan']['ok'])) ? lang('Some pages are in the way; nothing was published.') : $reason;
}

/**
 * Puts an earlier version of a page back or sets its times, through the
 * writers of the Site API's routes (pg_page_revision_restore(),
 * pg_page_rewrite()); with $dry_run every check of theirs and no write.
 *
 * @param array  $viewer
 * @param string $type   page_restore | page_times
 * @param array  $record the page row
 * @param array  $values
 * @param bool   $dry_run
 * @return array ok, error
 */
function ws_ai_dk_page_write($viewer, $type, $record, $values, $dry_run)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error);
    };
    $found = ws_ai_dk_page((int) $record['id']);
    $page = $found['page'];

    if (!$page) {
        return $fail($found['error']);
    }

    $user = ws_ai_dk_user($viewer);

    if ($type === 'page_restore') {
        $revision = pg_page_revision_get($page['page_id'], (int) ($values['revision'] ?? 0));

        if (!$revision) {
            return $fail(lang('That revision of the page is no longer kept.'));
        }

        $done = pg_page_revision_restore($page, $revision, $user, $dry_run);

        return ($done['ok'] && !$done['changed']) ? $fail(lang('The page has this layout already.')) : $done;
    }

    $times = ws_ai_dk_times($values);

    if (is_string($times)) {
        return $fail(pg_page_schedule_message(($times === 'publish_at') ? 'publish_invalid' : 'unpublish_invalid', $page['page_name']));
    }

    $plan = pg_page_schedule_request_plan($times, $record, pg_page_is_draft($page['page_folder']), (string) $record['page_home'] === 'yes', time());

    if ($plan['error'] !== '') {
        return $fail(($plan['error'] === 'home')
            ? lang('The home page stays on the site, so it takes no publish time and no time to come off it.')
            : pg_page_schedule_message($plan['error'], $page['page_name']));
    }

    $changes = array();

    foreach ($times as $field => $time) {
        $changes['page_' . $field] = $time;
    }

    return pg_page_rewrite($page, $changes, $user, $dry_run);
}

/* ---------------------------------------------------------------------------
   Showing
   --------------------------------------------------------------------------- */

/**
 * The fields of the design's kinds that code reads: the page's newest
 * revision, which a publish made since the proposal moves on, its times as
 * text, whether a bundle is on the site and which pages wait in it.
 *
 * @param string $type
 * @param array  $row
 * @return array
 */
function ws_ai_dk_record_of($type, $row)
{
    if ($type === 'page_restore') {
        $row['__revision'] = (int) db_value("SELECT MAX(revision_no) FROM page_revisions WHERE page_id = '" . (int) $row['id'] . "'");
    }

    if ($type === 'page_times') {
        foreach (array('publish_at', 'unpublish_at') as $field) {
            $row['__' . $field] = str_replace('T', ' ', pg_page_schedule_format($row[$field] ?? 0));
        }
    }

    if ($type === 'bundle_publish') {
        $row['__published'] = ((string) $row['status'] === 'published') ? 1 : 0;
        $row['__pages'] = implode(',', array_map('intval', array_column(ws_ai_dk_bundle_items($row['id'], true), 'id')));
    }

    return ws_ai_dp_record_of($type, $row);
}

/**
 * A bundle's pages: the ones that wait, or the ones it put on the site.
 *
 * @param int  $bundle_id
 * @param bool $waiting
 * @return array[] page_bundle_item rows
 */
function ws_ai_dk_bundle_items($bundle_id, $waiting)
{
    return array_values(array_filter(pg_page_bundle_items($bundle_id), function ($item) use ($waiting) {
        return (string) $item['status'] === ($waiting ? 'waiting' : 'written');
    }));
}

/**
 * Pages by their titles, the first ten and how many there are when there
 * are more. Pure but for lang().
 *
 * @param string[] $titles
 * @return string
 */
function ws_ai_dk_titles($titles)
{
    $titles = array_values((array) $titles);
    $first = implode(', ', array_slice($titles, 0, 10));

    return (count($titles) > 10)
        ? lang(array('string' => '{var:1} and {var:2} more ({var:3} pages)', 'vars' => array($first, count($titles) - 10, count($titles))))
        : $first;
}

/**
 * The titles of a bundle's pages: the live page's for a replacement, the
 * draft's for a new one; a page without a title goes by its name.
 *
 * @param array[] $items ws_ai_dk_bundle_items()
 * @return string[]
 */
function ws_ai_dk_bundle_titles($items)
{
    $names = array();

    foreach ($items as $item) {
        $live = (int) $item['live_page_id'] > 0;
        $names[(int) ($live ? $item['live_page_id'] : $item['draft_page_id'])] = (string) ($live ? $item['live_name'] : $item['draft_name']);
    }

    $rows = $names ? (array) db_items("SELECT page_id, page_title FROM page WHERE page_title <> '' AND page_id IN (" . implode(',', array_keys($names)) . ")") : array();

    return array_values(array_replace($names, array_column($rows, 'page_title', 'page_id')));
}

/**
 * What a page's times do as they are set, when they move it on or off the
 * site at once (pg_page_schedule_plan()). Pure but for lang().
 *
 * @param array $times publish_at, unpublish_at: unix times, 0 for none
 * @param bool  $draft the page is a draft now
 * @param int   $now
 * @return string '' when nothing moves
 */
function ws_ai_dk_times_note($times, $draft, $now)
{
    $plan = pg_page_schedule_plan($times['publish_at'] ?? 0, $times['unpublish_at'] ?? 0, $draft, false, $now);

    if (($plan['error'] !== '') || ($plan['draft'] === (bool) $draft)) {
        return '';
    }

    if (!$plan['draft']) {
        return lang('The publish time has passed: the page goes on the site as soon as this is applied.');
    }

    return ($plan['publish_at'] > 0)
        ? lang('The page is on the site now: it goes off it until its publish time.')
        : lang('The time to come off the site has passed: the page comes off it as soon as this is applied.');
}

/**
 * What a card says beside its fields: what is to be done, the
 * pages a bundle holds and the quiet line on what the press does.
 *
 * @param array $row ws_ai_changes
 * @return array action, rows (label, from, to, html), note
 */
function ws_ai_dk_card($row)
{
    $out = array('action' => '', 'rows' => array(), 'note' => '');
    $id = (int) $row['record_id'];

    switch ((string) $row['record_type']) {
        case 'page_restore':
            $out['action'] = lang('To be put back');
            $out['note'] = lang('What the page shows today stays in its History as a revision, so it can be put back.');

            // What that version shows and the site no longer has, as the
            // Studio's own question names it.
            if ((string) $row['status'] === 'pending') {
                $fields = array_column((array) json_decode((string) $row['fields'], true), 'to', 'name');
                $revision = pg_page_revision_get($id, (int) ($fields['revision'] ?? 0));

                if (!empty($revision['gone'])) {
                    $out['note'] .= ' ' . lang(array('string' => 'Deleted since, so they do not come back: {var:1}.', 'vars' => array(ws_ai_dk_titles($revision['gone']))));
                }
            }
            break;

        case 'bundle_publish':
            $written = ((string) $row['status'] === 'applied') ? ws_ai_dk_bundle_items($id, false) : array();
            $out['action'] = lang('To be published');
            $out['rows'][] = array('name' => 'pages', 'label' => lang('Pages'), 'from' => '', 'html' => '',
                'to' => ws_ai_dk_titles(ws_ai_dk_bundle_titles($written ? $written : ws_ai_dk_bundle_items($id, true))));
            $out['note'] = lang('The pages go on the site together. The Bundles screen can take them back.');
            break;

        case 'page_times':
            $fields = array_column((array) json_decode((string) $row['fields'], true), 'to', 'name');
            $times = ws_ai_dk_times($fields);

            if (((string) $row['status'] === 'pending') && is_array($times)) {
                $page = (array) db_item("SELECT page_folder, publish_at, unpublish_at FROM page WHERE page_id = '" . $id . "'");
                $out['note'] = ws_ai_dk_times_note($times + $page, pg_page_is_draft((int) ($page['page_folder'] ?? 0)), time());
            }
            break;
    }

    return $out;
}

/**
 * A revision by its number, date and author, a page's time as the site
 * writes one, and the words of an ad's and an auto dialog's choices; null
 * for the rest (ws_change_show()).
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @param int    $record_id the page
 * @return string|null
 */
function ws_ai_dk_show($type, $name, $value, $record_id)
{
    if ($type === 'page_restore') {
        $row = ((int) $record_id > 0) ? (pg_page_revisions_list((int) $record_id, 1, (int) $value + 1)[0] ?? null) : null;
        $parts = array('#' . (int) $value);

        if ($row && ((int) $row['revision_no'] === (int) $value)) {
            $parts[] = pg_short_time_text((int) $row['created_at']);
            $parts[] = (string) $row['user_username'];
        }

        return implode(' · ', array_filter($parts, 'strlen'));
    }

    if ($type === 'page_times') {
        $time = pg_page_schedule_parse($value);

        return empty($time['time']) ? lang('No time') : pg_short_time_text((int) $time['time']);
    }

    return ws_ai_dp_show($type, $name, $value);
}

/* ---------------------------------------------------------------------------
   Writers
   --------------------------------------------------------------------------- */

/**
 * An earlier version of a page put back.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_page_restore($viewer, $action, $record, $values)
{
    return ws_ai_dk_page_change($viewer, 'page_restore', $record, $values,
        array('string' => 'Page ({var:1}) was put back to revision {var:2} in the Workspace.', 'vars' => array((string) ($record['page_name'] ?? ''), (int) ($values['revision'] ?? 0))));
}

/**
 * A page's time to go on the site and to come off it.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_page_times($viewer, $action, $record, $values)
{
    return ws_ai_dk_page_change($viewer, 'page_times', $record, $values,
        array('string' => 'The publish times of page ({var:1}) were set in the Workspace.', 'vars' => array((string) ($record['page_name'] ?? ''))));
}

/**
 * Writes one of the two kinds a page takes, logs it and announces the page.
 *
 * @param array      $viewer
 * @param string     $type
 * @param array|null $record
 * @param array      $values
 * @param array      $log lang() text
 * @return array ok, error, id
 */
function ws_ai_dk_page_change($viewer, $type, $record, $values, $log)
{
    $id = is_array($record) ? (int) $record['id'] : 0;
    $refusal = ws_ai_dk_check($viewer, $type, 'update', $record, $values);
    $done = ($refusal === '') ? ws_ai_dk_page_write($viewer, $type, $record, $values, false) : array('ok' => false, 'error' => $refusal);

    if (!$done['ok']) {
        return array('ok' => false, 'error' => $done['error'], 'id' => $id);
    }

    ws_change_log(lang($log));
    pg_announce('page.updated', array('id' => $id, 'name' => (string) $record['page_name']));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * A release bundle published under its lock, as the Bundles screen and
 * POST /design/bundles/{id}/publish do it.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_bundle_publish($viewer, $action, $record, $values)
{
    $id = is_array($record) ? (int) $record['id'] : 0;
    $refusal = ws_ai_dk_check($viewer, 'bundle_publish', $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => $id);
    }

    $user = ws_ai_dk_user($viewer);
    $done = pg_page_bundle_as_person($user, function () use ($record, $user) {
        return pg_page_bundle_publish($record, $user);
    });

    if (!$done['ok']) {
        // A page opened between the check and the lock is named.
        $reason = isset($done['check']['plan']) ? pg_page_bundle_time_held_reason($done['check']['plan'], $done['error']) : '';

        return array('ok' => false, 'error' => ($reason !== '') ? $reason : (string) $done['error'], 'id' => $id);
    }

    ws_change_log(lang(array('string' => 'Release bundle ({var:1}) was published in the Workspace.', 'vars' => array((string) $record['name']))));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/* ---------------------------------------------------------------------------
   Reading: search_records and read_record (record_ai_site.php)
   --------------------------------------------------------------------------- */

/**
 * The kinds search_records reads of the design: page_restore gives a page's
 * earlier versions, design a design with, read alone, what was answered on
 * its prototype.
 *
 * @return array kind => label, scope
 */
function ws_ai_dk_read_kinds()
{
    $labels = array('ad' => 'Ads', 'ad_region' => 'Ad regions', 'auto_dialog' => 'Auto dialogs', 'common_region' => 'Common regions')
        + array('design' => 'Designs, one read by its id with the comments and approvals on its shared prototype')
        + (pg_page_revisions_ready() ? array('page_restore' => 'Earlier versions of a page, the query is the page\'s id') : array())
        + (pg_page_bundles_ready() ? array('bundle_publish' => 'Release bundles') : array());

    return array_map(function ($label) {
        return array('label' => $label, 'scope' => 'design:read');
    }, $labels);
}

/**
 * Rows of a kind by a number (the id) or a word of the name, newest first.
 * Marking them read is the caller's (ws_ai_content_rows()).
 *
 * @param array  $viewer
 * @param string $kind
 * @param string $try
 * @param int    $id  one row by id
 * @param int    $max
 * @return array[]
 */
function ws_ai_dk_rows($viewer, $kind, $try, $id, $max)
{
    $try = trim((string) $try);
    $id = ($id > 0) ? (int) $id : (ctype_digit($try) ? (int) $try : 0);
    $like = "LIKE '%" . e(escape_like($try)) . "%'";

    if ($kind === 'page_restore') {
        return ws_ai_dk_revision_rows($id, $max);
    }

    if ($kind === 'design') {
        return ws_ai_dk_design_rows($viewer, $id, $like, $max);
    }

    if ($kind !== 'bundle_publish') {
        return ws_ai_dp_rows($kind, $id, $like, $max);
    }

    $out = array();

    foreach ((array) db_items("SELECT id, name, status, publish_at" . ws_ai_changed_sql('page_bundle') . " FROM page_bundle WHERE " . (($id > 0) ? "id = '" . $id . "'" : 'name ' . $like) . " ORDER BY id DESC LIMIT " . (int) $max) as $row) {
        $out[] = array('id' => (int) $row['id'], 'name' => (string) $row['name'], 'status' => (string) $row['status'],
            'publish_at' => str_replace('T', ' ', pg_page_schedule_format($row['publish_at'])),
            'waiting_pages' => ws_ai_dk_titles(ws_ai_dk_bundle_titles(ws_ai_dk_bundle_items($row['id'], true)))) + ws_ai_changed_of($row);
    }

    return $out;
}

/**
 * A page's earlier versions as one row under the page's id, the newest
 * first: the first is what the last publish left on the page.
 *
 * @param int $page_id
 * @param int $max
 * @return array[]
 */
function ws_ai_dk_revision_rows($page_id, $max)
{
    $page = ws_ai_dk_page($page_id)['page'];

    if (!$page) {
        return array();
    }

    return array(array('id' => $page['page_id'], 'page' => $page['page_name'], 'revisions' => array_map(function ($row) {
        return array('revision' => $row['revision_no'], 'at' => date('Y-m-d H:i', $row['created_at']), 'by' => $row['user_username'], 'source' => $row['source']);
    }, pg_page_revisions_list($page['page_id'], $max)), // Who published each is told beside it.
        'last_changed' => ws_ai_changed_told(array('__changed_at' => $page['page_timestamp']), false)));
}

/**
 * Designs with how many pages each has; one read by its id also gives the
 * open comments and the answers on its shared prototype, as
 * GET /design/designs/{id}/prototype-comments and /prototype-verdicts do.
 *
 * @param array  $viewer
 * @param int    $id
 * @param string $like the search on the name
 * @param int    $max
 * @return array[]
 */
function ws_ai_dk_design_rows($viewer, $id, $like, $max)
{
    $rows = (array) db_items("SELECT style.style_id AS id, style.style_name AS name, COUNT(page.page_id) AS pages" . ws_ai_changed_sql('style', '', 'style_id') . "
        FROM style LEFT JOIN page ON page.page_style = style.style_id
        WHERE " . pg_designer_listed_style_sql() . " AND " . (($id > 0) ? "style.style_id = '" . (int) $id . "'" : 'style.style_name ' . $like) . "
        GROUP BY style.style_id, style.style_name ORDER BY style.style_id DESC LIMIT " . (int) $max);

    if (($id <= 0) || empty($rows)) {
        return $rows;
    }

    $params = array('id' => (int) $id, 'limit' => (int) $max);
    $review = ws_ai_setting_call(function () use ($viewer, $params) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/design.php');

        return array(
            'prototype_comments'  => array_map('api_design_prototype_comment_present', api_design_prototype_review_rows($viewer, $params, 'prototype_comments', pg_proto_comments_ready(), array('resolved_at = 0'))['rows']),
            'prototype_approvals' => api_design_prototype_verdicts_read($viewer, $params)['rows'],
        );
    });

    return array($rows[0] + (array) $review['value']);
}

// The ads, ad regions, auto dialogs and common regions.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_design_part_kinds.php');
