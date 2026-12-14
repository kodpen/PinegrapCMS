<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Security Scan's scheduled task, kept for a server task that still names
 * it: the scan runs inside the maintenance scan, on its schedule
 * (maintenance_scan_job.php), so the files are walked once and "By hand
 * only" stops it too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require(__DIR__ . '/maintenance_scan_job.php');
