<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The repository part of a channel's Activity tab (channel_activity.php):
 * today's pull requests opened, merged and closed, checks green and red,
 * and the newest lines of every linked repository, counted from the lines
 * the GitHub application wrote into the channel since local midnight. Only that application's messages
 * count, by its id, so a typed look-alike counts nothing; GitHub itself is
 * not asked. The lines are read back by pg_github_line_read()
 * (includes/fn/github_links.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The newest lines the tab lists.
define('WS_CHANNEL_ACTIVITY_REPO_LINES', 5);

// The channel's newest messages looked through for today's lines, so a
// long channel is never read to its start.
define('WS_CHANNEL_ACTIVITY_REPO_SCAN', 5000);

/**
 * Every repository linked to a channel, owner/name in the order linked,
 * when the reader may see the links: in a private channel only its
 * members do (ws_channel_activity_link_name()). Empty for none.
 *
 * @param array $viewer
 * @param array $channel
 * @return string[]
 */
function ws_channel_activity_link_names($viewer, $channel)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_activity.php');

    if (ws_channel_activity_link_name($viewer, $channel) === '') {
        return array();
    }

    $rows = db_items("SELECT repository FROM ws_channel_links
        WHERE channel_id = '" . (int) $channel['id'] . "' AND provider = 'github'
        ORDER BY id");

    return array_values(array_filter(array_map(function ($row) {
        return (string) ($row['repository'] ?? '');
    }, is_array($rows) ? $rows : array()), 'strlen'));
}

/**
 * The repository block from the linked repositories and today's lines.
 * With one link the block names it and a line without its own address
 * links to that repository's pull request. With more, a written line does
 * not say which repository it came from, so the block names every linked
 * repository, says the counts cover all of them (combined) and links no
 * such line to a pull request. Pure.
 *
 * @param string[] $repositories owner/name, in the order linked
 * @param array[]  $rows         id, body, created_at; newest first
 * @param int      $shown        the newest lines kept
 * @return array|null name, url, combined, repositories (name, url),
 *                    pull_requests, checks, lines (pg_github_day_counts())
 */
function ws_channel_activity_repo_block($repositories, $rows, $shown)
{
    $repositories = array_values(array_unique(array_map('strval', (array) $repositories)));

    if (!$repositories) {
        return null;
    }

    $combined = count($repositories) > 1;
    $listed = array();

    foreach ($repositories as $name) {
        $listed[] = array('name' => $name, 'url' => 'https://github.com/' . $name);
    }

    return array(
        'name'         => implode(', ', $repositories),
        'url'          => $combined ? '' : $listed[0]['url'],
        'combined'     => $combined,
        'repositories' => $listed,
    ) + pg_github_day_counts((array) $rows, $combined ? '' : $repositories[0], $shown);
}

/**
 * The repositories' numbers of today in a channel, for a reader who may
 * see its links (ws_channel_activity_link_names()); null when there is
 * none.
 *
 * @param array $viewer
 * @param array $channel
 * @param int   $now
 * @return array|null ws_channel_activity_repo_block()
 */
function ws_channel_activity_repo($viewer, $channel, $now)
{
    $repositories = ws_channel_activity_link_names($viewer, $channel);

    if (!$repositories) {
        return null;
    }

    // Read, never made here: ws_github_app_id() would make the application.
    $stored = pg_connect_service_get('github_channel_app');
    $app_id = (int) ($stored['app_id'] ?? 0);
    $rows = array();

    if ($app_id > 0) {
        $rows = db_items("SELECT id, body, created_at FROM (
                SELECT id, sender_kind, sender_id, body, created_at, deleted_at FROM ws_messages
                WHERE channel_id = '" . (int) $channel['id'] . "'
                ORDER BY id DESC LIMIT " . WS_CHANNEL_ACTIVITY_REPO_SCAN . "
            ) recent
            WHERE sender_kind = 'app' AND sender_id = '" . $app_id . "' AND deleted_at = 0
                AND created_at >= '" . (int) strtotime('today', (int) $now) . "'
            ORDER BY id DESC");
    }

    return ws_channel_activity_repo_block($repositories, is_array($rows) ? $rows : array(), WS_CHANNEL_ACTIVITY_REPO_LINES);
}
