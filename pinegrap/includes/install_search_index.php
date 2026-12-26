<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The last request of an installation made with a design template: the site
 * search lines of the pages the template brought
 * (includes/install_design_template.php), so a visitor's first search finds
 * them although no scheduled task has run yet.
 *
 * A request of its own because the template may switch features on (the shop,
 * the calendars) that init.php reads once, and because the installer's screen
 * does not wait for it. The template's answer hands the screen a key, whose
 * hash waits here for an hour and is good for one run. Without it, or when
 * the run does not come, the next scheduled run reads the same pages.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_INSTALL_SEARCH_INDEX')) {
    exit;
}

require_once(dirname(__FILE__) . '/install_search_index_note.php');

$isi_language = pg_isi_note_take(isset($_POST['key']) ? $_POST['key'] : '', pg_isi_note_path(), time());

if ($isi_language === '') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('status' => 'error', 'code' => 'key'));
    exit();
}

// The site as its visitors have it (see includes/install_design_template.php).
define('SOFTWARE_LANGUAGE', $isi_language);
define('NON_ROOT_INDEX', true);
define('PG_SEARCH_INDEX_INSTALL', true);
require(dirname(__FILE__) . '/../update_search_index.php');
