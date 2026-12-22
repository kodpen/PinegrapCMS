<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the rest of a task an assistant proposes as change kinds of
 * ws_change_types(): a note changed or deleted, a task restored or copied, a
 * checklist item made a sub-task, its repeat, its hand-over to an assistant,
 * time written on it and the person's timer. Each is applied by the person
 * who asked, through the functions the task drawer and the Site API's
 * routes call, with their checks made when it is proposed and again when it
 * is applied.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}
