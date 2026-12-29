<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the Site keeper's mail says of the site's own watchers:
 * addresses not found, no backup or an old one, refused sign-ins, requests
 * the firewall blocked. A run names the code; the figure and its period are
 * taken from what read_watch gave that run, and a code whose watcher it did
 * not read, or which found nothing, is not said. So is a line about a kind of
 * record that names none the run opened.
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
 * The codes of the watchers with the sentence each is kept under. Not kept
 * for the request: two readers may read two languages.
 *
 * @return array code => sentence
 */
function ws_keeper_watched_codes()
{
    return array(
        'pages_missing'    => lang('Addresses that were not found'),
        'backup_none'      => lang('The site has no backup'),
        'backup_old'       => lang('The last backup is more than a month old'),
        'sign_ins_refused' => lang('Sign-ins that were refused'),
        'firewall_blocked' => lang('Requests the firewall blocked'),
    );
}

/**
 * What an answer of read_watch lets a mail say. A kind that was read again
 * takes the place of its earlier reading; a record opened by its id changes
 * nothing. Pure.
 *
 * @param array $watched code => array(count, days) of the run so far
 * @param array $result  the tool's answer
 * @return array the same
 */
function ws_keeper_watched_by($watched, $result)
{
    $kind = $result['kind'] ?? '';

    if ($kind === 'backup_state') {
        unset($watched['backup_none'], $watched['backup_old']);

        if (($result['state'] ?? '') === 'fail') {
            $watched['backup_none'] = array(1, 0);
        } elseif (($result['state'] ?? '') === 'warn') {
            $watched['backup_old'] = array(1, (int) ($result['age_days'] ?? 0));
        }

        return $watched;
    }

    $counts = array('missing_pages' => array('pages_missing', 'count'), 'sign_in_counts' => array('sign_ins_refused', 'refused'), 'firewall_counts' => array('firewall_blocked', 'blocked'));

    if (!isset($counts[$kind], $result['days'])) {
        return $watched;
    }

    list($code, $field) = $counts[$kind];
    unset($watched[$code]);

    if ((int) ($result[$field] ?? 0) > 0) {
        $watched[$code] = array((int) $result[$field], (int) $result['days']);
    }

    return $watched;
}

/**
 * A line as it may go: one of a watcher with the site's own figure, null
 * where the run was shown none, any other as it came. Pure.
 *
 * @param array $line    code, type, id, count, about
 * @param array $watched ws_keeper_watched_by()
 * @return array|null
 */
function ws_keeper_watched_line($line, $watched)
{
    $code = is_string($line['code'] ?? null) ? $line['code'] : '';

    if (!isset(ws_keeper_watched_codes()[$code])) {
        return $line;
    }

    return isset($watched[$code]) ? array('code' => $code, 'type' => '', 'id' => 0, 'count' => (int) $watched[$code][0], 'about' => (string) (int) $watched[$code][1]) : null;
}

/**
 * The sentence of a watcher's line, with its figure and period; '' for any
 * other code. Pure but for lang().
 *
 * @param array $line one of ws_keeper_report_lines()
 * @return string
 */
function ws_keeper_watched_said($line)
{
    $said = ws_keeper_watched_codes()[$line['code']] ?? '';
    $days = (int) $line['about'];

    if (($said === '') || ($line['code'] === 'backup_none')) {
        return $said;
    }

    if ($line['code'] === 'backup_old') {
        return $said . ' (' . lang(array('string' => '{var:1} days', 'vars' => pg_format_number($days, 0))) . ')';
    }

    return $said . ', ' . (($days > 1) ? lang(array('string' => 'last {var:1} days', 'vars' => $days)) : lang('last day')) . ': ' . pg_format_number($line['count'], 0);
}

/**
 * Does a line about a record stand on nothing? One of these codes has to name
 * a record of its kind, or a number of them that a tool gave. Whether the
 * record was opened is asked by the caller. Pure.
 *
 * @param array $line
 * @param array $figures the figures the run was told, k<number> => 1
 * @return bool
 */
function ws_keeper_line_bare($line, $figures)
{
    $kinds = array('payment_failed' => 'order', 'order_unpaid' => 'order', 'order_late' => 'order', 'stock_low' => 'product', 'form_unread' => 'form', 'comment_waiting' => 'comment');
    $code = is_string($line['code'] ?? null) ? $line['code'] : '';

    if (!isset($kinds[$code])) {
        return false;
    }

    if ((is_scalar($line['id'] ?? null) ? (int) $line['id'] : 0) > 0) {
        return ($line['type'] ?? '') !== $kinds[$code];
    }

    $count = is_scalar($line['count'] ?? null) ? (int) $line['count'] : 1;

    return ($count < 2) || !isset($figures['k' . $count]);
}
