<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A personal data erasure and the content imports (includes/fn/importers.php).
 *
 * - The source keys of the person's rows in import_items become a one-way
 *   hash keyed with the site's secret; the importer looks for a key and for
 *   its hash, so the same file does not bring the person back while the row
 *   is there: it goes with the sweep of its import, and no digest of an
 *   erased address is kept for good.
 * - One that runs or waits to be started has the mark of the erased
 *   addresses beside its file (includes/fn/import_erased_marks.php) and
 *   skips their rows too.
 * - The uploaded file and the kept place of a finished import that holds the
 *   person are deleted; the imports row and its import_items stay. The file
 *   of one that runs or waits to be started stays until its sweep and is
 *   listed by
 *   includes/fn/privacy_names_left.php.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_erased_marks.php');

// What a hashed source key starts with.
const PG_IMPORT_ERASED_PREFIX = 'erased:';

// The bytes of an uploaded file read at once, and those of a piece looked at
// again with the next one: longer than any address.
const PG_PRIVACY_IMPORT_FILE_PIECE = 1048576;
const PG_PRIVACY_IMPORT_FILE_OVERLAP = 1024;

// ---- The importer's side ---------------------------------------------------

/**
 * What a source key becomes once its person is erased. The database compares
 * keys without regard to case, so the hash does too. Pure but for the key.
 *
 * @param string      $source_key
 * @param string|null $secret ENCRYPTION_KEY when null
 * @return string '' for no key, or without a secret
 */
function pg_import_erased_key($source_key, $secret = null)
{
    $source_key = mb_strtolower(mb_substr(trim((string) $source_key), 0, 191), 'UTF-8');

    if ($secret === null) {
        $secret = defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '';
    }

    return (($source_key === '') || ((string) $secret === '')) ? '' : PG_IMPORT_ERASED_PREFIX . hash_hmac('sha256', 'import:' . $source_key, (string) $secret);
}

/**
 * Whether an item is the row of a person erased here: the hash stands on the
 * import that made the row, until its rows are swept.
 *
 * @param int[] $related pg_import_related_ids()
 * @param array $item
 * @return bool
 */
function pg_import_item_erased($related, $item)
{
    $kind = (string) ($item['kind'] ?? '');
    $key = in_array($kind, array('contact', 'user'), true) ? pg_import_erased_key($item['source_key'] ?? '') : '';

    return ($key !== '') && (pg_import_item_id($related, $kind, $key) > 0);
}

/**
 * Such an item as a report may name it: neither the name nor the key, as a
 * report is kept. Pure but for lang().
 *
 * @param array $item
 * @return array
 */
function pg_import_erased_item($item)
{
    return array(
        'kind'       => (string) ($item['kind'] ?? ''),
        'source_key' => '',
        'title'      => lang('Deleted customer'),
        'data'       => array(),
    );
}

/**
 * Where an import's mark stands.
 *
 * @param int $import_id
 * @return string
 */
function pg_import_mark_path($import_id)
{
    return PG_FUNCTIONS_DIR . '/data/temp/import_' . (int) $import_id . PG_IMPORT_MARK_ENDING;
}

/**
 * The addresses that say whose an item is, as digests. A customer names them
 * in any cell; an author and a comment have one of their own; of a record
 * only a field that is an address and nothing else counts, not a text that
 * holds one, nor who wrote it. A page, a file and a product are nobody's.
 *
 * @param array $item
 * @return string[]
 */
function pg_import_item_digests($item)
{
    $data = (array) ($item['data'] ?? array());

    switch ((string) ($item['kind'] ?? '')) {
        case 'contact':
            return pg_import_mark_digests($data);
        case 'user':
        case 'comment':
            return pg_import_mark_digests(array($data['email'] ?? ''));
        case 'record':
            return pg_import_mark_digests((array) ($data['columns'] ?? array()), true);
    }

    return array();
}

/**
 * What a running or waiting import has kept so far, without the names and
 * keys of the lines about somebody erased meanwhile.
 *
 * @param array    $lines  lines of the report, or of the check
 * @param array    $of     line => digests (pg_import_item_digests())
 * @param string[] $marks
 * @return array
 */
function pg_import_lines_erased($lines, $of, array $marks)
{
    foreach ($marks ? (array) $of : array() as $index => $digests) {
        if (isset($lines[$index]) && array_intersect((array) $digests, $marks)) {
            $blank = array('title' => lang('Deleted customer'), 'key' => '', 'detail' => '', 'email' => '', 'reason' => pg_import_erased_reason(), 'refusal' => pg_import_erased_reason(), 'seen' => false, 'gone' => false);
            $lines[$index] = array_intersect_key($blank, $lines[$index]) + $lines[$index];
        }
    }

    return $lines;
}

// ---- The erasure's side ----------------------------------------------------

/**
 * What an erasure finds of a person in the imports. Read before it writes:
 * the rows are found by the contacts and accounts it deletes.
 *
 * @param array $scope see pg_privacy_copied_scope()
 * @return array the scope with import_item_ids, import_file_ids,
 *               import_running_ids, import_waiting_ids
 */
function pg_privacy_import_scope(array $scope)
{
    $scope += array('import_item_ids' => array(), 'import_file_ids' => array(), 'import_running_ids' => array(), 'import_waiting_ids' => array());

    if (!pg_schema_has('imports', 'file_name') || !pg_schema_has('import_items', 'source_key')) {
        return $scope;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');

    $items = pg_privacy_import_items($scope);
    $scope['import_item_ids'] = $items['ids'];
    $tied = array_flip(array_merge($items['import_ids'], array_map('intval', $scope['import_report_ids'] ?? array())));
    $lists = array('uploaded' => 'import_waiting_ids', 'dry_run' => 'import_waiting_ids', 'running' => 'import_running_ids', 'done' => 'import_file_ids', 'failed' => 'import_file_ids');
    $last = 0;

    do {
        $rows = (array) db_items("SELECT id, file_name, status FROM imports WHERE status <> 'undone' AND id > " . $last . " ORDER BY id LIMIT 200");

        foreach ($rows as $row) {
            $last = (int) $row['id'];
            $paths = pg_privacy_import_paths($last, $row['file_name']);

            if ($paths && isset($lists[$row['status']]) && (isset($tied[$last]) || pg_privacy_import_files_hold($paths, $scope['plain_emails']))) {
                $scope[$lists[$row['status']]][] = $last;
            }
        }
    } while (count($rows) === 200);

    return $scope;
}

/**
 * The person's rows of import_items whose source key is still readable: those
 * their contacts and accounts were made from, and those keyed by one of their
 * addresses (a contact merged into another since keeps such a key).
 *
 * @param array $scope contact_ids, user_ids, plain_emails
 * @return array ids; import_ids, the imports they are of
 */
function pg_privacy_import_items(array $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    $rows = array();

    foreach (array('contact' => pg_privacy_scope_contact_numbers($scope), 'user' => $scope['user_ids']) as $kind => $ids) {
        foreach (array_chunk($ids, 200) as $some) {
            $rows = array_merge($rows, (array) db_items("SELECT id, import_id, source_key FROM import_items WHERE kind = '" . $kind . "' AND " . _pg_privacy_export_in('item_id', $some)));
        }
    }

    $keys = array();

    foreach (pg_email_spellings($scope['plain_emails']) as $email) {
        foreach (array('shopify', 'squarespace', 'wix') as $shop) {
            $keys[] = "'" . e(mb_substr($shop . ':email:' . $email, 0, 191)) . "'";
        }
    }

    // Through the imports, whose id leads the key's index.
    if ($keys) {
        $rows = array_merge($rows, (array) db_items("SELECT import_items.id, import_items.import_id, import_items.source_key FROM imports
            INNER JOIN import_items ON import_items.import_id = imports.id AND import_items.kind = 'contact' AND import_items.source_key IN (" . implode(', ', $keys) . ")"));
    }

    $found = array('ids' => array(), 'import_ids' => array());

    foreach ($rows as $row) {
        $found['import_ids'][(int) $row['import_id']] = (int) $row['import_id'];

        if (strncmp((string) $row['source_key'], PG_IMPORT_ERASED_PREFIX, strlen(PG_IMPORT_ERASED_PREFIX)) !== 0) {
            $found['ids'][(int) $row['id']] = (int) $row['id'];
        }
    }

    return array_map('array_values', $found);
}

/**
 * The files an import keeps now: the upload and the place it reached.
 *
 * @param int    $import_id
 * @param string $file_name
 * @return string[]
 */
function pg_privacy_import_paths($import_id, $file_name)
{
    $place = pg_import_cursor_path($import_id);

    return array_values(array_filter(array(pg_import_source_path($import_id, $file_name), $place, $place . '.tmp'), 'is_file'));
}

/**
 * Whether one of the addresses stands in one of the files.
 *
 * @param string[] $paths
 * @param string[] $emails
 * @return bool a file that cannot be read counts as one that holds it
 */
function pg_privacy_import_files_hold(array $paths, array $emails)
{
    $any = array_map(function ($email) {
        return preg_quote($email, '/');
    }, array_filter(pg_email_spellings($emails), 'strlen'));

    if (!$any) {
        return false;
    }

    // Bytes, not characters: a piece may end inside a letter.
    $pattern = '/(?<![A-Za-z0-9._%+-])(?:' . implode('|', $any) . ')(?![A-Za-z0-9-]|\.[A-Za-z0-9])/i';

    foreach ($paths as $path) {
        $file = @fopen($path, 'rb');

        if (!$file) {
            return true;
        }

        $holds = pg_privacy_import_file_holds($file, $pattern);
        fclose($file);

        if ($holds) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a pattern stands in an open file, read piece by piece. What ends
 * where a piece does is judged with the next one, when what follows it is
 * known. A file of two bytes a character is read without its zero bytes.
 *
 * @param resource $file
 * @param string   $pattern
 * @param int      $piece
 * @return bool
 */
function pg_privacy_import_file_holds($file, $pattern, $piece = PG_PRIVACY_IMPORT_FILE_PIECE)
{
    $kept = '';

    do {
        $read = (string) fread($file, $piece);
        $end = feof($file) || ($read === '');
        $text = $kept . str_replace("\0", '', $read);

        if (preg_match_all($pattern, $text, $found, PREG_OFFSET_CAPTURE) > 0) {
            foreach ($found[0] as $match) {
                // Two bytes after it decide whether it is a longer address.
                if (($end || ($match[1] + strlen($match[0]) + 2 <= strlen($text))) && (($match[1] > 0) || ($kept === ''))) {
                    return true;
                }
            }
        }

        $kept = (string) substr($text, -PG_PRIVACY_IMPORT_FILE_OVERLAP);
    } while (!$end);

    return false;
}

/**
 * Deletes the files of finished imports, or counts the imports that have one
 * (entry import_files of pg_privacy_erase_tables()).
 *
 * @param int[] $import_ids
 * @param bool  $apply false only counts
 * @return int
 */
function pg_privacy_import_files_delete(array $import_ids, $apply)
{
    $held = 0;

    if ($import_ids) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
    }

    foreach (array_chunk($import_ids, 200) as $ids) {
        foreach ((array) db_items("SELECT id, file_name FROM imports WHERE status IN ('done', 'failed') AND " . _pg_privacy_export_in('id', $ids)) as $row) {
            $paths = pg_privacy_import_paths((int) $row['id'], $row['file_name']);
            $held += $paths ? 1 : 0;

            foreach ($apply ? $paths : array() as $path) {
                @unlink($path);
            }
        }
    }

    return $held;
}

/**
 * How many imports keep an uploaded file now, for the personal data
 * inventory.
 *
 * @return int
 */
function pg_privacy_import_files_kept()
{
    return count((array) glob(PG_FUNCTIONS_DIR . '/data/temp/import_*_source.*'));
}

/**
 * The erasure's step for import_items: each source key becomes its hash on
 * the row itself, until the import's 30 days are over. An author's row kept
 * past them for the account goes at once.
 */
function _pg_privacy_erase_apply_import_items($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');

    foreach (array_chunk($scope['import_item_ids'], 200) as $ids) {
        db("DELETE FROM import_items WHERE kind = 'user' AND " . _pg_privacy_export_in('id', $ids) . "
            AND import_id IN (SELECT id FROM imports WHERE finished_at > 0 AND finished_at < " . (time() - (PG_IMPORT_UNDO_DAYS * 86400)) . ")");

        foreach ((array) db_items("SELECT id, source_key FROM import_items WHERE " . _pg_privacy_export_in('id', $ids)) as $row) {
            // Hashed by an earlier run of the same erasure.
            if (strncmp((string) $row['source_key'], PG_IMPORT_ERASED_PREFIX, strlen(PG_IMPORT_ERASED_PREFIX)) === 0) {
                continue;
            }

            $key = pg_import_erased_key($row['source_key']);

            // Without a secret nothing can be recognised, and the key goes.
            db("UPDATE import_items SET source_key = '" . e(($key !== '') ? $key : PG_IMPORT_ERASED_PREFIX . (int) $row['id']) . "' WHERE id = '" . (int) $row['id'] . "'");
        }
    }
}
