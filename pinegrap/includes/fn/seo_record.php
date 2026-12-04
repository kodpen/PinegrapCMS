<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The SEO audit's rows of a record (2026.11.0, 11.0.311): a blog post or a
 * collection record shown on its record page is audited as a page of its own.
 *
 * seo_record holds a record's scores, one row per submitted form
 * (submitted_form_id), with the record page it was audited on (page_id) and
 * the score columns page has. Its findings are seo_issue rows of entity_type
 * 'record' and its links seo_link rows of from_type 'record'; a link to it
 * from a page is a seo_link row of to_type 'record'.
 *
 * A record deleted for good loses all of them (pg_seo_record_delete(), from
 * pg_submitted_form_delete(), the import's undo and the personal data
 * erasure); a record in the recycle bin keeps them, as a page there does.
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
 * The statements that remove the SEO rows of the given records: their
 * scores, their findings, the links on them and the links to them. Ids are
 * cast to whole numbers; zero, negative and repeated ids are dropped. Pure.
 *
 * @param array $form_ids  submitted form ids
 * @return array  table => DELETE statement; empty when no id is left
 */
function pg_seo_record_delete_sql(array $form_ids)
{
    $ids = array();

    foreach ($form_ids as $id) {
        $id = (int) $id;

        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    if (!$ids) {
        return array();
    }

    $in = implode(',', $ids);

    return array(
        'seo_record'  => "DELETE FROM seo_record WHERE submitted_form_id IN (" . $in . ")",
        'seo_issue'   => "DELETE FROM seo_issue WHERE (entity_type = 'record') AND (entity_id IN (" . $in . "))",
        'seo_link'    => "DELETE FROM seo_link WHERE (from_type = 'record') AND (from_id IN (" . $in . "))",
        'seo_link_to' => "DELETE FROM seo_link WHERE (to_type = 'record') AND (to_id IN (" . $in . "))",
    );
}

/**
 * Removes the SEO rows of records deleted for good. Before the upgrade step
 * there is no seo_record and no row of kind 'record', so nothing is run: the
 * step gives seo_issue and seo_link the kind before it makes the table.
 *
 * @param array $form_ids  submitted form ids
 * @return void
 */
function pg_seo_record_delete(array $form_ids)
{
    if (!pg_schema_has('seo_record')) {
        return;
    }

    foreach (pg_seo_record_delete_sql($form_ids) as $sql) {
        db($sql);
    }
}
