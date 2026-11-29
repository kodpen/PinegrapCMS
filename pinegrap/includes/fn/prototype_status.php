<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Prototype view's Status lens, its review marks (the designer's
 * sub-action prototype_status): over a design's share links that ask for
 * approval and still open, one mark a draft page: "approved",
 * "changes_requested" or "waiting". The newest verdict of any of those
 * links wins; a verdict given to an older draft (its fingerprint is not the
 * draft's now, prototype_approval.php) waits again, as does a page no
 * verdict reached. A page no such link shows has no mark.
 *
 * Read-only, for administrators and designers as the Share prototype dialog;
 * a content-level operator sees the publish state only, which the editor
 * already holds. Needs prototype.php and prototype_links.php.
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
 * The ids of the links whose verdicts count: asking for approval, neither
 * revoked nor expired. Pure.
 *
 * @param array[] $links prototype_links rows
 * @param int     $now
 * @return int[]
 */
function pg_proto_status_links($links, $now)
{
    $out = array();

    foreach ((array) $links as $link) {
        if (is_array($link) && !empty($link['approval']) && (pg_proto_link_state($link, $now) === 'ok')) {
            $out[] = (int) $link['id'];
        }
    }

    return $out;
}

/**
 * One review mark a page the counted links show. Pure.
 *
 * @param array   $shown        link id => the page ids it shows
 * @param array[] $rows         prototype_verdicts rows (link_id, page_id,
 *                              verdict, fingerprint, created_at, id)
 * @param array   $fingerprints page id => the draft's fingerprint now
 * @return array page id => approved | changes_requested | waiting
 */
function pg_proto_status_fold($shown, $rows, $fingerprints)
{
    $pages = array();

    foreach ((array) $shown as $link_id => $page_ids) {
        foreach ((array) $page_ids as $page_id) {
            if ((int) $page_id > 0) {
                $pages[(int) $page_id][(int) $link_id] = true;
            }
        }
    }

    $newest = array();

    foreach ((array) $rows as $row) {
        if (!is_array($row) || !isset($row['page_id'], $row['link_id'])) {
            continue;
        }

        $page_id = (int) $row['page_id'];

        // Only a link that counts and shows the page speaks for it.
        if (!isset($pages[$page_id][(int) $row['link_id']])) {
            continue;
        }

        if (!isset($newest[$page_id]) || pg_proto_verdict_is_newer($row, $newest[$page_id])) {
            $newest[$page_id] = $row;
        }
    }

    $out = array();

    foreach ($pages as $page_id => $links) {
        $fingerprint = isset($fingerprints[$page_id]) ? (string) $fingerprints[$page_id] : '';

        if (!isset($newest[$page_id]) || ($fingerprint === '')) {
            $out[$page_id] = 'waiting';
            continue;
        }

        $state = pg_proto_verdict_state($newest[$page_id], $fingerprint);
        $out[$page_id] = ($state['older'] || ($state['state'] === 'not_reviewed')) ? 'waiting' : $state['state'];
    }

    ksort($out);

    return $out;
}

/**
 * The sub-action prototype_status: the review marks of a design's drafts.
 * A site without share links or verdicts answers no marks.
 *
 * @param array $request style_id
 * @param array $user
 * @return array status, pages (page id => mark, an object)
 */
function pg_proto_status($request, $user)
{
    if (!isset($user['role']) || ((int) $user['role'] > 1)) {
        return array('status' => 'error', 'message' => lang('Permission denied.'));
    }

    $style_id = isset($request['style_id']) ? (int) $request['style_id'] : 0;

    if (!pg_proto_links_ready() || !pg_proto_approval_ready()) {
        return array('status' => 'success', 'pages' => (object) array());
    }

    if (pg_proto_link_design_name($style_id) === null) {
        return array('status' => 'error', 'message' => lang('The design could not be found.'));
    }

    $rows = pg_proto_links_of_design($style_id);
    $counted = pg_proto_status_links($rows, time());
    $links = array();

    foreach ($rows as $row) {
        if (in_array((int) $row['id'], $counted, true)) {
            $links[] = $row;
        }
    }

    $page_ids = array();

    foreach (pg_proto_design_pages($style_id) as $page) {
        $page_ids[] = (int) $page['id'];
    }

    if (!$links || !$page_ids) {
        return array('status' => 'success', 'pages' => (object) array());
    }

    // A page a link does not show cannot be reviewed on it.
    $access = array();

    foreach ($page_ids as $id) {
        $access[$id] = pg_proto_link_page_access($id);
    }

    $shown = array();

    foreach ($links as $link) {
        $shown[(int) $link['id']] = pg_proto_review_pages_shown($page_ids, isset($link['audience']) ? (string) $link['audience'] : '', $access);
    }

    $marks = pg_proto_status_fold($shown, pg_proto_verdicts_of_style($style_id), pg_proto_draft_fingerprints($page_ids));
    $pages = array();

    foreach ($marks as $id => $mark) {
        $pages[(string) $id] = $mark;
    }

    return array('status' => 'success', 'pages' => (object) $pages);
}
