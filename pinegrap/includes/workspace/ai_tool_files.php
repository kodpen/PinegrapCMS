<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the tools of an assistant's step (ws_ai_step()) and the kinds
 * of change it proposes. Loaded by what runs an assistant: 76 files and
 * 7 MB without OPcache.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_answer_shapes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/page_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_module_reads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_reads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_drawn_page.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_web_search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_side_read.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/search_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_job_recipes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/runs_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_channel_tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/record_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_own_plans.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_allowance.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_memory.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_feedback.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_questions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_past.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_permission_needs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_studio_records.php');
