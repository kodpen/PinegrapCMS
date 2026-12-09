<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The site's one home page: the value a page save writes into
 * page.page_home and the step that takes the flag from every other page
 * when a page becomes the home page. Edit Page (edit_page.php) and the
 * visual designer's saves (includes/fn/designer.php) both use it, so the
 * site root (get_page.php) always finds a single row.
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
 * The page_home value for a submitted switch. The column is
 * ENUM('no','yes'): an empty string is refused by a strict server and
 * stored as the invalid empty member otherwise, so anything but 'yes' is
 * 'no'. Pure.
 *
 * @param mixed $posted
 * @return string 'yes' or 'no'
 */
function pg_page_home_value($posted)
{
    return (is_scalar($posted) && (string) $posted === 'yes') ? 'yes' : 'no';
}

/**
 * The statement that makes the given page the only home page: the page
 * gets the flag and every other page loses it, in one statement, so two
 * pages claimed at the same moment leave the last one as the home page
 * instead of each taking the flag from the other. Pure.
 *
 * @param int $page_id The page that is the home page now
 * @return string
 */
function pg_page_home_claim_sql($page_id)
{
    $page_id = (int) $page_id;

    return "UPDATE page SET page_home = IF(page_id = '" . $page_id . "', 'yes', 'no') WHERE page_home = 'yes' OR page_id = '" . $page_id . "'";
}

/**
 * Whether a page in this folder can be the home page: not in the Drafts
 * folder (the root would send every visitor to the sign-in page) and not
 * in the recycle bin (the root never serves a binned page, so the site
 * would have no home page). Pure.
 *
 * @param int   $folder_id    The page's folder
 * @param int[] $off_site_ids The Drafts folder and the bin's folders
 * @return bool
 */
function pg_page_home_claimable($folder_id, $off_site_ids)
{
    $folder_id = (int) $folder_id;

    return ($folder_id > 0) && !in_array($folder_id, array_map('intval', (array) $off_site_ids), true);
}

/**
 * The folders whose pages cannot be the home page (pg_page_home_claimable()).
 *
 * @return int[]
 */
function pg_page_home_off_site_folder_ids()
{
    return function_exists('pg_page_off_site_folder_ids') ? (array) pg_page_off_site_folder_ids() : array();
}

/**
 * Makes the given page the only home page: every other page loses the
 * flag. Call it after the page itself was saved with page_home = 'yes'.
 * A page in the Drafts folder or the recycle bin takes nothing: it loses
 * its own flag and the home page stays where it was.
 *
 * @param int $page_id
 * @return string[] Names of the pages that stopped being the home page
 */
function pg_page_home_claim($page_id)
{
    $page_id = (int) $page_id;

    if ($page_id <= 0) {
        return array();
    }

    $folder_id = (int) db_value("SELECT page_folder FROM page WHERE page_id = '$page_id' LIMIT 1");

    if (!pg_page_home_claimable($folder_id, pg_page_home_off_site_folder_ids())) {
        db("UPDATE page SET page_home = 'no' WHERE page_id = '$page_id'");

        return array();
    }

    $names = array();

    foreach ((array) db_items("SELECT page_name FROM page WHERE page_home = 'yes' AND page_id <> '$page_id' ORDER BY page_name") as $row) {
        $names[] = (string) $row['page_name'];
    }

    db(pg_page_home_claim_sql($page_id));

    return $names;
}
