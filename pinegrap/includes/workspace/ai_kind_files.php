<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the kinds of change of ws_change_types() that live in files of
 * their own, with what they read records by. Loaded by the functions that
 * read the catalogue, check, show or write a change; the kinds call one
 * another, so none is loaded alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/file_edits.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_reads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_own_plans.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_ws_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_note_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_plan_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_memory_write.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_picture.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_store_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_subscription.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_invoice.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_make.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_maintenance.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rhythm.php');
