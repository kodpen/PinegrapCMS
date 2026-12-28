<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * System Status' "Workspace Memory" tile: how many stored memory records hold
 * what ws_memory_check() would refuse today (a password, a key, a card number;
 * an e-mail address or a phone number where others read). It only counts:
 * numbers for the general memory, the channels' and people's own, no title,
 * no channel, no person and no value. Loaded by its caller.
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
 * How many records, the newest ones, are read, and for how long (seconds).
 */
define('PG_MEMORY_SECRET_RECORDS', 2000);
define('PG_MEMORY_SECRET_SECONDS', 1.0);

/**
 * Of the records given, how many would be refused, by kind of memory. Pure.
 *
 * @param array[] $rows ws_channel_memory
 * @return array general, channel, person
 */
function pg_memory_secret_counts($rows)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/memory_secrets.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

    $counts = array('general' => 0, 'channel' => 0, 'person' => 0);

    foreach ((array) $rows as $row) {
        // The Site keeper's notebook is nobody's memory.
        if (pg_user_id_is_keeper($row['user_id'])) {
            continue;
        }

        $kind = ((int) $row['user_id'] > 0) ? 'person' : (((int) $row['channel_id'] > 0) ? 'channel' : 'general');

        if (ws_memory_secret_fault($row, $kind === 'person') !== null) {
            $counts[$kind]++;
        }
    }

    return $counts;
}

/**
 * The tile for these counts, null while there is nothing to say. Pure but
 * for lang().
 *
 * @param array $counts pg_memory_secret_counts()
 * @param bool  $more   older records were not read
 * @return array|null count, more, rows
 */
function pg_memory_secret_status_of($counts, $more)
{
    $count = array_sum($counts);

    if ($count === 0) {
        return null;
    }

    $rows = array();

    foreach (array('general' => lang('General memory'), 'channel' => lang('Channel memory'), 'person' => lang('People\'s own memory')) as $kind => $label) {
        if ($counts[$kind] > 0) {
            $rows[] = array('label' => $label, 'state' => 'info', 'when' => pg_format_number($counts[$kind], 0));
        }
    }

    return array('count' => $count, 'more' => (bool) $more, 'rows' => $rows);
}

/**
 * Counts the stored records, the newest first, inside both limits.
 *
 * @return array|null pg_memory_secret_status_of()
 */
function pg_memory_secret_status()
{
    if (!pg_schema_has('ws_channel_memory', 'text')) {
        return null;
    }

    $user_id = pg_schema_has('ws_channel_memory', 'user_id') ? 'user_id' : '0 AS user_id';
    $project = pg_schema_has('ws_channel_memory', 'project') ? 'project' : "'' AS project";
    $counts = array('general' => 0, 'channel' => 0, 'person' => 0);
    $started = microtime(true);
    $read = 0;

    // The ids first, so that the texts are read a hundred at a time.
    $ids = array_map('intval', array_column((array) db_items("SELECT id FROM ws_channel_memory ORDER BY id DESC LIMIT " . (PG_MEMORY_SECRET_RECORDS + 1)), 'id'));

    foreach (array_chunk(array_slice($ids, 0, PG_MEMORY_SECRET_RECORDS), 100) as $chunk) {
        if ((microtime(true) - $started) > PG_MEMORY_SECRET_SECONDS) {
            break;
        }

        $rows = (array) db_items("SELECT channel_id, " . $user_id . ", title, text, tags, " . $project . " FROM ws_channel_memory WHERE id IN (" . implode(',', $chunk) . ")");

        foreach (pg_memory_secret_counts($rows) as $kind => $found) {
            $counts[$kind] += $found;
        }

        $read += count($chunk);
    }

    return pg_memory_secret_status_of($counts, $read < count($ids));
}
