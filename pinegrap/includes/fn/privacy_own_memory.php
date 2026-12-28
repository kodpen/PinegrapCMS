<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A person's own assistant memory (ws_channel_memory.user_id) in the
 * personal data export, and what an erasure says of other people's own
 * memory. Nobody reads another person's memory, whatever their role: its
 * title and text are only in the file the person takes themselves, and an
 * erasure says whose memory is to be asked about, nothing of a record.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The accounts whose memory goes whole into a file sent to an address: those
 * whose own address it is. One found through a contact or another address
 * may be somebody else's. Pure.
 *
 * @param array  $users    user rows
 * @param string $sent_to  the address the file's link is sent to, '' for a
 *                         file or a screen staff read
 * @return int[]
 */
function pg_privacy_own_memory_readers(array $users, $sent_to)
{
    $address = mb_strtolower(trim((string) $sent_to), 'UTF-8');
    $ids = array();

    foreach ($users as $user) {
        if (($address !== '') && (mb_strtolower(trim((string) ($user['user_email'] ?? '')), 'UTF-8') === $address)) {
            $ids[] = (int) $user['user_id'];
        }
    }

    return $ids;
}

/**
 * The person's own memory for the export: number and dates, and the record
 * itself for the accounts that read the file themselves.
 *
 * @param array $user_ids
 * @param int[] $readers  pg_privacy_own_memory_readers()
 * @return array rows, truncated
 */
function pg_privacy_own_memory_export(array $user_ids, array $readers)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');
    $user_ids = array_values(array_diff(array_map('intval', $user_ids), array(PG_SITE_KEEPER_ID)));

    if (!$user_ids || !pg_schema_has('ws_channel_memory', 'user_id')) {
        return array('rows' => array(), 'truncated' => false);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');
    $named = $readers && pg_user_ws_load();
    $read = _pg_privacy_export_select("SELECT * FROM ws_channel_memory WHERE " . _pg_privacy_export_in('user_id', $user_ids) . " ORDER BY id", $user_ids);

    foreach ($read['rows'] as $index => $row) {
        $whole = in_array((int) $row['user_id'], $readers, true);
        $read['rows'][$index] = pg_privacy_own_memory_row($row, $whole, ($whole && $named) ? 'ws_memory_writer_name' : null);
    }

    return $read;
}

/**
 * One record as the export gives it. Pure but for the names.
 *
 * @param array         $row    ws_channel_memory
 * @param bool          $whole  with what it says and who wrote it
 * @param callable|null $name   kind (user, app) and id => a writer's name
 * @return array
 */
function pg_privacy_own_memory_row(array $row, $whole, $name = null)
{
    $out = array(
        'record'     => 'memory',
        'id'         => $row['id'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
        'expires_at' => $row['expires_at'],
    );

    if (!$whole) {
        return $out;
    }

    return $out + array(
        'title'       => (string) $row['title'],
        'text'        => (string) $row['text'],
        'tags'        => (string) $row['tags'],
        'project'     => (string) ($row['project'] ?? ''),
        'pinned'      => (int) $row['pinned'],
        'author'      => $name ? (string) $name($row['author_kind'], $row['author_id']) : '',
        'updated_by'  => $name ? (string) $name($row['updated_by_kind'], $row['updated_by_id']) : '',
        'written_via' => (string) ($row['written_via'] ?? ''),
    );
}

/**
 * The line an export carries that lists records of an own memory without
 * what they say, on the screen, in the JSON file and in the PDF summary.
 *
 * @param array $rows the export's Workspace rows
 * @return string '' when it lists none that way
 */
function pg_privacy_own_memory_line(array $rows)
{
    foreach ($rows as $row) {
        if ((($row['record'] ?? '') === 'memory') && !isset($row['title'])) {
            return lang('Own assistant memory is listed here by number and dates only, as nobody else may read it. The titles and texts are in the file the person downloads by the link of an answered request sent to their account\'s e-mail address.');
        }
    }

    return '';
}

/**
 * How the person's numbers are looked for in a text somebody wrote: with or
 * without the country's prefix, with spaces, dashes or brackets between the
 * digits, and never as a part of a longer number. Pure.
 *
 * @param string[] $numbers  as pg_sms_number() writes them
 * @return array  sql: the REGEXP that brings the rows (their last digits),
 *                pattern: the one that decides; '' both for no number
 */
function pg_privacy_number_text_pattern(array $numbers)
{
    $forms = array();
    $ends = array();

    foreach ($numbers as $number) {
        foreach (pg_sms_number_variants((string) $number) as $form) {
            $form = (string) preg_replace('/\D/', '', $form);
            $forms[$form] = implode('[\s\p{Z}().\/-]{0,3}', str_split($form));
            $ends[substr($form, -7)] = implode('[^0-9]{0,9}', str_split(substr($form, -7)));
        }
    }

    return $forms
        ? array('sql' => implode('|', $ends), 'pattern' => '/(?<!\d)(?:' . implode('|', $forms) . ')(?!\d)/u')
        : array('sql' => '', 'pattern' => '');
}

/**
 * The person's address and numbers for a kind of
 * pg_privacy_names_left_kinds() ("also"). Pure.
 *
 * @param array $scope  see pg_privacy_erase_scope()
 * @return array
 */
function pg_privacy_memory_also(array $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_sent_copies.php');

    return array('emails' => $scope['plain_emails'] ?? array(), 'usernames' => array(), 'column' => 'title', 'cleaned' => array(),
        'numbers' => pg_privacy_note_numbers($scope + array('phones' => array())));
}

/**
 * The list of what an erasure leaves, as its dry run may show it: without
 * the people whose own memory holds the name. A dry run writes nothing and
 * leaves no trace, so it would tell anybody what a colleague's memory holds;
 * pg_privacy_own_memory_ahead_line() is said instead. Pure.
 *
 * @param array $left  pg_privacy_names_left()
 * @return array
 */
function pg_privacy_own_memory_unsaid(array $left)
{
    unset($left['ws_own_memory']);

    return $left;
}

/**
 * What the dry run says, whether something was found or not.
 *
 * @return string
 */
function pg_privacy_own_memory_ahead_line()
{
    return lang('People\'s own assistant memory is looked through when the erasure runs. You are then told whom to ask, never what is written there.');
}

/**
 * The people whose own memory holds the name, by name, for the list.
 *
 * @param int[] $user_ids
 * @return string[]
 */
function pg_privacy_own_memory_people(array $user_ids)
{
    $where = _pg_privacy_export_in('user_id', $user_ids);

    return ($where === '') ? array() : array_map('strval', (array) db_values("SELECT user_username FROM user WHERE " . $where . " ORDER BY user_username"));
}
