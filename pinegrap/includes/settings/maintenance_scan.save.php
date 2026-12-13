<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - what the Maintenance scan screen writes: nothing yet. Scan
 * now, a finding's buttons and the tools each go to their own api.php
 * action; the schedule the dialog's Save will write comes later.
 *
 * Runs in the scope of includes/settings/screen.php, after the token check and
 * after post_value() is defined.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}
