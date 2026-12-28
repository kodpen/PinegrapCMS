<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A record of a form whose words no person typed on its screen: written by an
 * application over the external API, by an assistant of the site through the
 * same handlers, brought by a design as a sample, or imported from a list.
 * Such a save stands under a person's account, so it leaves its own line in
 * the audit trail: one a record (saved_by_app), renewed by its next save, and
 * one a run for an import. Who asks later whether people alone wrote a record
 * reads those lines; a later save by a person takes none away.
 *
 * Saves from before the lines cannot be told apart, nor can those whose lines
 * the trail no longer keeps: pg_form_app_saves_since() says from when on a
 * record without a line had no such save.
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

/** The row of config_text with the time from which every save has its line. */
define('PG_FORM_APP_SAVES_ROW', 'form_app_saves_since');

/** A request that began before an update may still end after it. */
define('PG_FORM_APP_SAVES_MARGIN', 3600);

/**
 * Writes a line, or renews the one that says the same: a record saved a
 * thousand times has one. When neither can be written, the time from which
 * every save has its line begins anew.
 *
 * @param string $action
 * @param string $type
 * @param int    $id
 * @param array  $after
 * @param string $label
 * @return bool
 */
function pg_form_app_line($action, $type, $id, $after, $label)
{
    $line = pg_audit_ready() ? (int) db_value("SELECT id FROM audit_log WHERE entity_type = '" . e($type) . "' AND entity_id = '" . (int) $id . "'
        AND action = '" . e($action) . "' AND label = '" . e($label) . "' ORDER BY id DESC LIMIT 1") : 0;
    $kept = ($line > 0) ? (db_q("UPDATE audit_log SET created_at = ? WHERE id = ?", array((string) time(), (string) $line)) !== false) : pg_audit($action, $type, (int) $id, array(), $after, $label);

    if (!$kept) {
        pg_config_text_save(PG_FORM_APP_SAVES_ROW, '');
    }

    return $kept;
}

/**
 * Keeps that an application wrote a record.
 *
 * @param int    $form_id        forms.id
 * @param string $reference_code
 * @param string $app            the application's name, '' for a sample a design brought
 * @return bool whether the line stands
 */
function pg_form_app_saved($form_id, $reference_code, $app)
{
    return pg_form_app_line('saved_by_app', 'submitted_form', (int) $form_id, ($app === '') ? array('sample' => 1) : array('application' => (string) $app), (string) $reference_code);
}

/**
 * Keeps that a list is being imported into a form's records; called before
 * each part of a run writes.
 *
 * @param int    $page_id the form's page
 * @param string $run     the run's own mark; '' for a line of its own
 * @param int    $from    when it began
 * @return bool whether the line stands
 */
function pg_form_import_kept($page_id, $run, $from)
{
    // Two runs of one mark would share a line, whose time then reaches from
    // the first to the last.
    $run = ((string) $run === '') ? bin2hex(random_bytes(8)) : $run;

    return pg_form_app_line('import', 'form_records', (int) $page_id, array('from' => (int) $from), substr(sha1((string) $run), 0, 16));
}

/**
 * The times in which a list was imported into some forms.
 *
 * @param int[] $page_ids
 * @return array page id => array[] from, to
 */
function pg_form_import_spans($page_ids)
{
    $ids = array_unique(array_filter(array_map('intval', (array) $page_ids)));
    $out = array();

    foreach (($ids && pg_audit_ready()) ? (array) db_items("SELECT entity_id, created_at, after_json FROM audit_log
        WHERE entity_type = 'form_records' AND action = 'import' AND entity_id IN (" . implode(',', $ids) . ")") : array() as $line) {
        $from = (int) (((array) json_decode((string) $line['after_json'], true))['from'] ?? 0);
        $out[(int) $line['entity_id']][] = array($from, (int) $line['created_at'] + PG_FORM_APP_SAVES_MARGIN);
    }

    return $out;
}

/**
 * From when on a record without a line was saved by no application; the first
 * question sets the day. A time to come means that nothing can be told yet.
 *
 * @param int $now
 * @return int unix time
 */
function pg_form_app_saves_since($now)
{
    if (!pg_audit_ready()) {
        return PHP_INT_MAX;
    }

    $since = (int) db_value("SELECT value FROM config_text WHERE name = '" . PG_FORM_APP_SAVES_ROW . "'");

    if ($since <= 0) {
        $since = (int) $now + PG_FORM_APP_SAVES_MARGIN;

        if (!pg_config_text_save(PG_FORM_APP_SAVES_ROW, (string) $since)) {
            return PHP_INT_MAX;
        }
    }

    // Lines older than the trail keeps are gone; so are those older than its
    // oldest, where it was cut by a shorter keep that was changed since.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php');
    $oldest = (int) db_value("SELECT MIN(created_at) FROM audit_log");

    return max($since, ($oldest > 0) ? $oldest : (int) $now, (int) pg_privacy_retention_cutoff(pg_audit_retention_years(), $now));
}
