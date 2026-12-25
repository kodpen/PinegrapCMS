<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether an installation switches the e-mail campaign job on in
 * data/config.php. Loaded by install/index.php.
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
 * The email_campaign_job field pg_config_install_content() writes. Pure.
 *
 * A new site sends its campaigns and automatic e-mails from the first day, so
 * the job is on unless the installation says otherwise. A restored backup may
 * hold campaigns that have waited for long, so there the field stays as given.
 *
 * @param string $new_site_language The new site's language, '' for a restore.
 * @param mixed  $typed             The form's value, null when it has none.
 * @return string 'true', 'false', or '' when nothing is said
 */
function pg_install_campaign_job_value($new_site_language, $typed)
{
    $typed = is_scalar($typed) ? strtolower(trim((string) $typed)) : '';

    if ($typed === '') {
        return ((string) $new_site_language !== '') ? 'true' : '';
    }

    return in_array($typed, array('true', '1'), true) ? 'true' : 'false';
}
