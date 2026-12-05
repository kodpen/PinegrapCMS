<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Claude as the assistant of the "Complete with an assistant"
 * flow box (assistant value claude). The job waits in Claude's queue as a
 * request of its own; the site's claude.ai routine reads the job's
 * hand-over (instruction, memory, the list's records and the job token),
 * works through the external API or the site's MCP server with that token
 * and ends the job with answer or fail.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}
