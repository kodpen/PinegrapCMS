<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A new site installed with "I will choose the design later in the panel":
 * closed to visitors with a "being set up" page until its first design is on
 * the site, then open by itself.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php. The installer's owed step design_later writes
// the config_text row install_design_later (the time) and switches
// maintenance mode on, so the closed start is maintenance mode itself: the
// same gate (pg_maintenance_gate()), the same people pass (manager and above,
// the listed addresses), the same 503 with Retry-After on page renders only,
// and the page cache, System Status, health.php and "Go live" already know
// it. The row only changes the visitor's words and says who switched the mode
// on: while it is there and the site has a design, the mode is switched off
// and the row deleted. Switching the mode on in Site Settings deletes the row,
// so a mode the owner turned on is never ended by a design.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The config_text row that says the installing person chose the design later
// in the panel; its value is the time of the installation.
function pg_install_design_later_name()
{
    return 'install_design_later';
}

/**
 * Where a site installed with its design chosen later stands. Pure.
 *
 * - none     no row: not such a site, or it has opened (maintenance mode,
 *            whoever switched it on, is as it is)
 * - open     the row and a design on the site: open the site now
 * - closed   the row, no design, maintenance mode holds: the "being set up" page
 * - waiting  the row, no design, the mode was switched off ("Go live",
 *            Site Settings): open, but the design is still to choose
 *
 * @param bool $marked   the install_design_later row is there
 * @param bool $holds    maintenance mode holds
 * @param bool $designed a page of a visual design is on the site
 * @return string
 */
function pg_design_later_verdict($marked, $holds, $designed)
{
    if (!$marked) {
        return 'none';
    }

    if ($designed) {
        return 'open';
    }

    return $holds ? 'closed' : 'waiting';
}

/**
 * The WHERE condition of the pages that put a design on the site: a page of a
 * visual design (its own style one, or its own layout tree), outside the
 * folders given (the recycle bin, the drafts folder). Pure.
 *
 * @param string $visual_sql pg_page_visual_design_sql()
 * @param array  $folders    folder ids left out
 * @return string
 */
function pg_design_later_designed_where($visual_sql, $folders)
{
    return (string) $visual_sql . pg_designer_not_binned_sql_for($folders, 'page.page_folder');
}

/**
 * Whether the site has its first design: a page of a visual design outside
 * the recycle bin and the drafts folder. Every way to a design writes such a
 * page: the designer's save of any start of the New design window, a template
 * installed from the panel, an import, a classic style moved to the studio.
 *
 * @return bool
 */
function pg_design_later_designed()
{
    $folders = pg_recycle_bin_folder_ids();
    $drafts = pg_page_draft_folder_id(false);

    if ($drafts > 0) {
        $folders[] = $drafts;
    }

    return (bool) db_value("SELECT page.page_id FROM page WHERE " . pg_design_later_designed_where(pg_page_visual_design_sql(), $folders) . " LIMIT 1");
}

/**
 * Open the site: maintenance mode off and the row deleted, a Site Log line,
 * System Status told at once.
 *
 * @return void
 */
function pg_design_later_open()
{
    if (pg_schema_has('config', 'maintenance_mode')) {
        db_q("UPDATE config SET maintenance_mode = '0' WHERE maintenance_mode <> '0'");
    }

    pg_config_text_save(pg_install_design_later_name(), '');
    log_activity(pg_log_lang(array('string' => 'The site opened to visitors with its first design.')));

    if (function_exists('pg_system_status_forget')) {
        pg_system_status_forget();
    }
}

/**
 * Where the site stands (pg_design_later_verdict()), opening it when its first
 * design is there. Read once per request; the row is read first, so a site
 * without it costs one row lookup.
 *
 * @param bool $holds maintenance mode holds
 * @return string none, open (it was opened now), closed, waiting
 */
function pg_design_later_settle($holds)
{
    static $verdict = null;

    if ($verdict !== null) {
        return $verdict;
    }

    $marked = (pg_config_text(pg_install_design_later_name()) !== '');
    $verdict = pg_design_later_verdict($marked, $holds, $marked && pg_design_later_designed());

    if ($verdict === 'open') {
        pg_design_later_open();
    }

    return $verdict;
}
