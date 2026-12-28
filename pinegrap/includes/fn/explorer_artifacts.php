<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The files made in the Artifact Canvas: which files are artifacts, of what
 * kind each is, and how many of each kind a list holds. The File Manager's
 * lists read it, and so does whoever else lists files by it.
 *
 * Not a module of functions.php: whoever needs it loads it with require_once
 * (pg_explorer_file_payload(), includes/explorer/handle_list.php,
 * includes/api/resources/files.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The kinds, in the order the File Manager's chips list them.
function pg_artifact_kinds()
{
    return array('picture', 'animation', 'video', 'presentation');
}

// Whether the mark is there to be read: between the new files and the
// upgrade the column is missing, and then no file is an artifact.
function pg_artifacts_ready()
{
    return pg_schema_has('file_versions', 'artifact');
}

/**
 * The kind of an artifact, from its newest version. A moving PNG or WebP is
 * told from a still one by how it was saved, not by its format. A PDF of a
 * canvas's scenes is saved that way too and does not move.
 *
 * @param string $format the version's format (file_versions.format)
 * @param string $source how it was saved (file_versions.source)
 * @return string one of pg_artifact_kinds()
 */
function pg_artifact_kind($format, $source = '')
{
    $format = strtolower(ltrim(trim((string) $format), '.'));

    if ($format === 'pptx') {
        return 'presentation';
    }

    if (in_array($format, array('mp4', 'm4v', 'webm'), true)) {
        return 'video';
    }

    if (($format === 'gif') || (((string) $source === 'animation') && ($format !== 'pdf'))) {
        return 'animation';
    }

    return 'picture';
}

// The rows of the versions that make their file an artifact: marked, and with
// no newer version of the same file. Read through idx_artifact, each file's
// newest looked up in idx_file_version; a MAX() over the table would sort it.
// A file rotated, optimized or written over outside the canvas gets no
// version: its size tells that it no longer holds the newest one, whose
// layers the canvas then does not open.
// Only 1 is the mark: a paused upgrade leaves 2 on rows it read as none.
function pg_artifacts_from_sql()
{
    return "FROM file_versions artifact_version
        INNER JOIN files artifact_file ON artifact_file.id = artifact_version.file_id AND artifact_file.size = artifact_version.size
        WHERE artifact_version.artifact = 1
        AND NOT EXISTS (
            SELECT 1 FROM file_versions newer_version
            WHERE newer_version.file_id = artifact_version.file_id
            AND newer_version.version_no > artifact_version.version_no)";
}

/**
 * The condition that keeps the artifacts of a list of files. Which of them a
 * person may see stays with the list's own rules.
 *
 * @param string $column the file's id column
 * @param string $kind   one of pg_artifact_kinds() to keep that kind alone
 * @return string SQL, '0 = 1' while the mark cannot be read
 */
function pg_artifacts_where_sql($column = 'files.id', $kind = '')
{
    if (!pg_artifacts_ready()) {
        return '0 = 1';
    }

    $of_kind = '';

    // pg_artifact_kind() alone says what a kind is: it is asked for each
    // format and way of saving that stands on a marked version.
    if ((string) $kind !== '') {
        $pairs = array();
        $rows = db_items("SELECT DISTINCT format, source FROM file_versions WHERE artifact = 1");

        foreach (($rows ? $rows : array()) as $row) {
            if (pg_artifact_kind($row['format'], $row['source']) === (string) $kind) {
                $pairs[] = "((artifact_version.format = '" . escape($row['format']) . "') AND (artifact_version.source = '" . escape($row['source']) . "'))";
            }
        }

        if (!$pairs) {
            return '0 = 1';
        }

        $of_kind = ' AND (' . implode(' OR ', $pairs) . ')';
    }

    return $column . " IN (SELECT artifact_version.file_id " . pg_artifacts_from_sql() . $of_kind . ")";
}

/**
 * The kinds of the files given, read as they stand now: for one page of a
 * list, where pg_artifacts_map() would read every artifact of the site.
 *
 * @param array $file_ids
 * @return array file id => one of pg_artifact_kinds(), the artifacts alone
 */
function pg_artifact_kinds_of($file_ids)
{
    $ids = array_unique(array_filter(array_map('intval', (array) $file_ids)));

    if (!$ids || !pg_artifacts_ready()) {
        return array();
    }

    $kinds = array();
    $rows = db_items("SELECT artifact_version.file_id, artifact_version.format, artifact_version.source
        " . pg_artifacts_from_sql() . " AND artifact_version.file_id IN (" . implode(', ', $ids) . ")");

    foreach (($rows ? $rows : array()) as $row) {
        $kinds[(int) $row['file_id']] = pg_artifact_kind($row['format'], $row['source']);
    }

    return $kinds;
}

/**
 * Every artifact of the site, read once per request: a list asks it for each
 * of its rows without a query a row.
 *
 * @return array file id => kind, versions (how many the file keeps)
 */
function pg_artifacts_map()
{
    static $map = null;

    if ($map !== null) {
        return $map;
    }

    $map = array();

    if (!pg_artifacts_ready()) {
        return $map;
    }

    $rows = db_items(
        "SELECT artifact_version.file_id, artifact_version.format, artifact_version.source,
            (SELECT COUNT(*) FROM file_versions kept_version WHERE kept_version.file_id = artifact_version.file_id) AS versions
        " . pg_artifacts_from_sql());

    foreach (($rows ? $rows : array()) as $row) {
        $map[(int) $row['file_id']] = array(
            'kind' => pg_artifact_kind($row['format'], $row['source']),
            'versions' => (int) $row['versions']);
    }

    return $map;
}

/**
 * One file as an artifact.
 *
 * @param int $file_id
 * @return array kind ('' for a file that is none) and versions
 */
function pg_artifact_of($file_id)
{
    $map = pg_artifacts_map();

    return isset($map[(int) $file_id]) ? $map[(int) $file_id] : array('kind' => '', 'versions' => 0);
}

/**
 * How many of each kind a list holds. It is counted over the kinds of the
 * rows already chosen for the person, so a count never tells of a file the
 * list leaves out.
 *
 * @param array $kinds one kind per file, '' for a file that is none
 * @return array 'all' and every kind of pg_artifact_kinds() => count
 */
function pg_artifact_counts($kinds)
{
    $counts = array('all' => 0) + array_fill_keys(pg_artifact_kinds(), 0);

    foreach ($kinds as $kind) {
        if (($kind !== 'all') && isset($counts[$kind])) {
            $counts[$kind]++;
            $counts['all']++;
        }
    }

    return $counts;
}
