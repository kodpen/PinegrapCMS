<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * 3D drawings: the share of the day's number that applications connected over
 * the API may draw, all of them together, so that people in the panel still
 * draw when one of them has asked for its last. A figure in percent, half
 * without a setting, kept in the config_text row drawing_3d; what they have
 * drawn is counted in the client's state (drawing_3d.php).
 *
 * An order is counted before it goes out, under the state's lock, and given
 * back when nothing was drawn. The drawing service's own numbers, the
 * licence's and the site's, hold beside it.
 *
 * Loaded where it is needed, never by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The share without a setting, in percent.
if (!defined('PG_DRAWING_3D_SHARE')) {
    define('PG_DRAWING_3D_SHARE', 50);
}

/**
 * The share in percent.
 *
 * @param array $context share: the value a test hands in
 * @return int 0 to 100
 */
function pg_drawing_3d_share(array $context = array())
{
    $row = isset($context['share']) ? array('applications' => $context['share']) : json_decode(pg_config_text('drawing_3d'), true);
    $share = is_array($row) ? ($row['applications'] ?? null) : null;

    return (is_int($share) && ($share >= 0) && ($share <= 100)) ? $share : PG_DRAWING_3D_SHARE;
}

/**
 * Writes the share beside the site's mark, which stays as it is.
 *
 * @param int $share 0 to 100
 * @return bool
 */
function pg_drawing_3d_share_set($share)
{
    if (($share < 0) || ($share > 100) || pg_demo()) {
        return false;
    }

    $text = pg_config_text('drawing_3d');
    $row = json_decode($text, true);
    $row = is_array($row) ? $row : array();

    if (($row['applications'] ?? null) === (int) $share) {
        return true;
    }

    return pg_config_text_claim('drawing_3d', $text, (string) json_encode(array('applications' => (int) $share) + $row));
}

/**
 * How many drawings of a kind applications may make in a day: the share of
 * the licence's number, or of this site's where that is smaller. Pure.
 *
 * @param array  $state pg_drawing_3d_state()
 * @param string $group draft, final or long
 * @param int    $share percent
 * @return int|null null while the day's number is not known
 */
function pg_drawing_3d_share_most(array $state, $group, $share)
{
    if ($share <= 0) {
        return 0;
    }

    $count = $state['daily'][$group] ?? array();
    $most = min(array_filter(array($count['most'] ?? 0, $count['site_most'] ?? 0)) ?: array(0));

    return ($most > 0) ? (int) ceil($most * $share / 100) : null;
}

/**
 * What applications have drawn today. Pure.
 *
 * @param array $state
 * @param int   $now
 * @return array until (when the day ends), draft, final, long
 */
function pg_drawing_3d_share_used(array $state, $now)
{
    $used = $state['applications'];

    if ($used['until'] > $now) {
        return $used;
    }

    // The day ends when the service says; past that moment a day later, until
    // the service is asked again.
    $until = $state['resets_at'];
    $until += ($until > $now) ? 0 : 86400 * (int) ceil(($now + 1 - $until) / 86400);

    return array('until' => $until, 'draft' => 0, 'final' => 0, 'long' => 0);
}

/**
 * Whether applications have drawn their share, and when they may go on.
 *
 * @param string $group
 * @param array  $context pg_drawing_3d_call()'s
 * @return int seconds, 0 while drawings are left
 */
function pg_drawing_3d_share_wait($group, array $context = array())
{
    $now = (int) ($context['now'] ?? time());
    $state = pg_drawing_3d_state($context);
    $used = pg_drawing_3d_share_used($state, $now);
    $most = pg_drawing_3d_share_most($state, $group, pg_drawing_3d_share($context));

    return (($most !== null) && ($used[$group] >= $most)) ? $used['until'] - $now : 0;
}

/**
 * Counts an order of an application, or gives it back.
 *
 * @param string $group
 * @param int    $n       1 or -1
 * @param array  $context
 * @return bool false when the share is drawn: nothing was counted
 */
function pg_drawing_3d_share_count($group, $n, array $context)
{
    $now = (int) ($context['now'] ?? time());
    $share = pg_drawing_3d_share($context);
    $counted = true;

    pg_drawing_3d_state_change(function ($state) use ($group, $n, $now, $share, &$counted) {
        $used = pg_drawing_3d_share_used($state, $now);
        $most = pg_drawing_3d_share_most($state, $group, $share);
        $counted = ($n < 0) || ($most === null) || ($used[$group] < $most);

        return $counted ? array('applications' => array($group => max(0, $used[$group] + $n)) + $used) : array();
    }, $context);

    return $counted;
}

/**
 * Orders a drawing for an application: counted once however often it is asked
 * for, and not at all where the site has it already.
 *
 * @param string   $id
 * @param string   $group
 * @param callable $send    orders it, pg_drawing_3d_order()'s answer
 * @param array    $context
 * @return array pg_drawing_3d_order()'s
 */
function pg_drawing_3d_share_order($id, $group, $send, array $context)
{
    $kept = pg_drawing_3d_kept($id, $context);
    $counted = !empty($kept->applications);

    if (isset($kept->answer)) {
        return $send();
    }

    if (!$counted && !pg_drawing_3d_share_count($group, 1, $context)) {
        return array('id' => $id, 'result' => 'used', 'wait' => pg_drawing_3d_share_wait($group, $context), 'body' => (object) array('reason' => 'applications_share_used'), 'fault' => '');
    }

    $read = $send();
    $kept = pg_drawing_3d_kept($id, $context);

    // The order was kept anew: that it is counted is written again.
    if (($read['result'] === 'running') && ($kept !== null)) {
        $kept->applications = true;
        pg_drawing_3d_keep($id . '.json', (string) json_encode($kept, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $context);
    } elseif ($read['result'] !== 'done') {
        pg_drawing_3d_share_count($group, -1, $context);
    }

    return $read;
}

/**
 * Gives back an application's drawing that ended without a picture after it
 * was waited for.
 *
 * @param stdClass $kept    pg_drawing_3d_kept()'s, before the question
 * @param array    $read    pg_drawing_3d_read()'s
 * @param array    $context
 * @return void
 */
function pg_drawing_3d_share_ended($kept, array $read, array $context)
{
    if (!in_array($read['result'], array('refused', 'failed', 'stopped', 'missing'), true)) {
        return;
    }

    pg_drawing_3d_share_count(pg_drawing_3d_group($kept->kind), -1, $context);

    $now = pg_drawing_3d_kept($read['id'], $context);

    if ($now !== null) {
        unset($now->applications);
        pg_drawing_3d_keep($read['id'] . '.json', (string) json_encode($now, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $context);
    }
}
