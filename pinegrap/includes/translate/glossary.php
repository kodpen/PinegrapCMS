<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - a glossary term saved and removed: the one path
 * of the Translations screen's Glossary tab, the Site API
 * (/translations/glossary) and a change proposed in the Workspace
 * (includes/workspace/ai_content_more_kinds.php). Who may do it is the
 * caller's check.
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
 * The row a save writes, cleaned as the glossary form cleans it: a kept
 * term has no translation and may hold for every language (language ''), a
 * translated term is for one language. Whether the language is one of the
 * site's is the caller's check. Pure but for lang().
 *
 * @param array $input language, term, translation, keep, all_languages,
 *                     case_sensitive, note
 * @return array error ('' when it can be saved), field, row
 */
function pg_tr_glossary_row($input)
{
    $line = function ($name) use ($input) {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($input[$name] ?? ''))), 0, 255);
    };
    $keep = !empty($input['keep']);
    $row = array(
        'language'       => ($keep && !empty($input['all_languages'])) ? '' : trim((string) ($input['language'] ?? '')),
        'term'           => $line('term'),
        'translation'    => $keep ? '' : $line('translation'),
        'keep'           => $keep ? 1 : 0,
        'case_sensitive' => !empty($input['case_sensitive']) ? 1 : 0,
        'note'           => mb_substr(trim((string) ($input['note'] ?? '')), 0, 255),
    );

    if ($row['term'] === '') {
        return array('error' => lang('Please enter the term.'), 'field' => 'term', 'row' => $row);
    }

    if (!$keep && ($row['translation'] === '')) {
        return array('error' => lang('Enter the translation to use, or mark the term as one to keep as written.'), 'field' => 'translation', 'row' => $row);
    }

    return array('error' => '', 'field' => '', 'row' => $row);
}

/**
 * The term a save would repeat: one row per term and language, since a
 * second would send the engines two instructions for it. A term for every
 * language is held against every row, a term for one language against that
 * language's rows and the ones for every language.
 *
 * @param array $row pg_tr_glossary_row()
 * @param int   $id  the term being saved, 0 for a new one
 * @return array|null
 */
function pg_tr_glossary_repeat($row, $id)
{
    $where = ($row['language'] === '') ? '' : " WHERE language IN ('', '" . e($row['language']) . "')";

    return pg_tr_glossary_duplicate(db_items("SELECT id, term, case_sensitive FROM translation_glossary" . $where), (int) $id, $row['term'], (bool) $row['case_sensitive']);
}

/**
 * Writes a checked term. The caller writes the site log's line
 * (pg_tr_glossary_log_text()) in the name it acts in.
 *
 * @param array $row pg_tr_glossary_row()
 * @param int   $id  the term changed, 0 for a new one
 * @return int the term's id
 */
function pg_tr_glossary_save($row, $id)
{
    $id = (int) $id;
    $set = array();

    foreach (array('language', 'term', 'translation', 'keep', 'case_sensitive', 'note') as $column) {
        $set[] = $column . " = '" . e((string) $row[$column]) . "'";
    }

    if ($id > 0) {
        db("UPDATE translation_glossary SET " . implode(', ', $set) . " WHERE id = '" . $id . "'");

        return $id;
    }

    db("INSERT INTO translation_glossary SET " . implode(', ', $set));

    return (int) mysqli_insert_id(db::$con);
}

/**
 * Removes a term. Texts already translated keep their wording.
 *
 * @param int $id
 */
function pg_tr_glossary_delete($id)
{
    db("DELETE FROM translation_glossary WHERE id = '" . (int) $id . "'");
}

/**
 * The site log's line of a term saved or removed.
 *
 * @param array $row     term, language
 * @param bool  $removed
 * @return string
 */
function pg_tr_glossary_log_text($row, $removed = false)
{
    if ($removed) {
        return lang(array('string' => 'the glossary term "{var:1}" was removed', 'vars' => array($row['term'])));
    }

    return lang(array('string' => 'the glossary term "{var:1}" was saved ({var:2})', 'vars' => array($row['term'], ($row['language'] === '') ? lang('all languages') : $row['language'])));
}
