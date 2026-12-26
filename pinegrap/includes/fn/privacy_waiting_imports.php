<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A personal data erasure and the imports that wait or run while it does
 * its work: content imports, the accounts file of the ERP, a workbook whose
 * sheet is not chosen yet, a Data table's file, the imports of a list and of
 * corrected records. None of them brings the person back once it goes on.
 *
 * The first four get the mark of includes/fn/import_erased_marks.php; the
 * last two lose the person's rows (list_import_run_erase.php,
 * record_import_erase.php). All of it is done before the erasure reads whom
 * it is about for the last time, so what an import wrote until then is
 * erased with the rest, and what it reads from then on is left out.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_imports.php');

/**
 * The content imports that wait or run.
 *
 * @return array rows: id, file_name, status
 */
function pg_privacy_open_imports()
{
    return pg_schema_has('imports', 'file_name')
        ? (array) db_items("SELECT id, file_name, status FROM imports WHERE status IN ('uploaded', 'dry_run', 'running') ORDER BY id")
        : array();
}

/**
 * Marks every import that waits or runs, whether an address is found in its
 * file or not: a file may write one in another way. One that cannot be marked
 * ends and its file goes.
 *
 * @param string[] $emails
 * @return array mark => the digests that are new in it
 */
function pg_privacy_imports_mark(array $emails)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');

    $digests = array_values(array_unique(array_map('pg_import_mark_digest', $emails)));
    $cannot = in_array('', $digests, true);
    $added = array();

    // Only addresses of other people too: nothing in a row tells whose it is.
    foreach ($emails ? pg_privacy_open_imports() : array() as $import) {
        $path = pg_import_mark_path($import['id']);
        $new = $cannot ? null : pg_import_marks_add($path, $digests);

        if ($new !== null) {
            $added[$path] = $new;
        } elseif (!pg_import_discard($import['id'])) {
            pg_import_save($import['id'], array('status' => 'failed', 'finished_at' => time()));
            @unlink(pg_import_source_path($import['id'], $import['file_name']));
        }
    }

    foreach ($emails ? pg_import_waiting_files() : array() as $file) {
        $new = $cannot ? null : pg_import_marks_add($file . PG_IMPORT_MARK_ENDING, $digests);

        if ($new !== null) {
            $added[$file . PG_IMPORT_MARK_ENDING] = $new;
        } else {
            @unlink($file);
        }
    }

    return $added;
}

/**
 * What of a waiting file is read for an address: the file, or the parts of a
 * packed workbook that hold cells.
 *
 * @param string $file
 * @return string[] paths fopen() takes
 */
function pg_privacy_waiting_file_parts($file)
{
    if ((@file_get_contents($file, false, null, 0, 2) !== 'PK') || !class_exists('ZipArchive')) {
        return array($file);
    }

    $zip = new ZipArchive();
    $parts = array();

    if ($zip->open($file) === true) {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);

            if (preg_match('/^(xl\/sharedStrings\.xml|xl\/worksheets\/[^\/]+\.xml|content\.xml)$/iD', $name) === 1) {
                $parts[] = 'zip://' . $file . '#' . $name;
            }
        }

        $zip->close();
    }

    return $parts ?: array($file);
}

/**
 * The erasure's entry waiting_imports: counts the imports that wait or run
 * and whose file holds one of the addresses, and marks every one.
 *
 * @param string[] $emails
 * @param bool     $apply false only counts
 * @return int
 */
function pg_privacy_waiting_imports(array $emails, $apply)
{
    $held = 0;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');

    foreach ($emails ? pg_privacy_open_imports() : array() as $import) {
        $path = pg_import_source_path($import['id'], $import['file_name']);
        $held += (is_file($path) && pg_privacy_import_files_hold(array($path), $emails)) ? 1 : 0;
    }

    foreach ($emails ? pg_import_waiting_files() : array() as $file) {
        $held += pg_privacy_import_files_hold(pg_privacy_waiting_file_parts($file), $emails) ? 1 : 0;
    }

    if ($apply) {
        pg_privacy_imports_mark($emails);
    }

    return $held;
}

/**
 * Whether an import waits or runs now, so that an erasure holds it back and
 * reads the person once more.
 *
 * @return bool
 */
function pg_privacy_imports_wait()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_erase.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_import_erase.php');

    return pg_privacy_open_imports() || pg_import_waiting_files() || pg_list_run_tokens() || pg_record_import_tokens();
}

/**
 * Before an erasure writes anything: no import that waits or runs brings the
 * person in any more.
 *
 * @param array $scope pg_privacy_erase_scope(): emails, plain_emails,
 *                     revision_form_ids
 * @return array marks, for pg_privacy_imports_let_go(), and tables, the rows
 *               done already by the erasure's entries
 */
function pg_privacy_imports_hold(array $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_erase.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_import_erase.php');

    $marks = pg_privacy_imports_mark($scope['plain_emails']);
    $tables = array('list_imports' => pg_list_run_erase($scope['emails'], true));

    // The lines still to come leave every plan; the records themselves are
    // taken out by the entry record_imports. Counted first: a preview ends
    // here and holds none of them any more.
    if (pg_record_import_tokens()) {
        $tables['record_imports'] = pg_record_import_erase($scope['revision_form_ids'], false);
        pg_record_import_erase(array(), true);
    }

    return array(
        'marks'  => $marks,
        'tables' => array_filter($tables),
    );
}

/**
 * Takes the marks back when the erasure was not run after all.
 *
 * @param array $held pg_privacy_imports_hold()
 * @return void
 */
function pg_privacy_imports_let_go(array $held)
{
    foreach ($held['marks'] as $path => $digests) {
        pg_import_marks_take($path, $digests);
    }
}
