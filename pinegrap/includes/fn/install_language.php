<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's language: another one chosen on the screen (what is kept of
 * the form, the step that opens again), and what a version's database step
 * says in it.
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
 * What the session keeps of the form while the page is drawn in another
 * language. No password is among it, and neither is the answer that lets an
 * existing site be replaced: both are asked again. Pure.
 *
 * @param array  $posted   the request
 * @param string $language the language chosen, one that is offered
 * @return array field => value
 */
function pg_install_language_fields($posted, $language)
{
    $left = array('token', 'install_action', 'install_step', 'typed_passwords', 'local', 'submit', 'progress_id', 'restore_id', 'reinstall_software', 'design_template_starters', 'pg_language_choice');
    $kept = array();

    foreach ($posted as $field => $value) {
        if (!is_string($value) || in_array((string) $field, $left, true) || (stripos((string) $field, 'password') !== false)) {
            continue;
        }

        $kept[$field] = $value;
    }

    $kept['default_software_language'] = (string) $language;

    return $kept;
}

/**
 * The step that opens after the language changed and the passwords to type
 * again. A step past one of them would let the installation start without it,
 * so the first step that asks one opens instead. Pure.
 *
 * @param mixed $step  the step that was open
 * @param mixed $typed the password fields that held something, by comma
 * @return array ('step' => 1 to 5, 'again' => array of field names)
 */
function pg_install_language_step($step, $typed)
{
    $step = is_scalar($step) ? max(1, min(5, (int) $step)) : 1;
    $typed = is_string($typed) ? explode(',', $typed) : array();
    $again = array();

    foreach (array('db_password' => 2, 'admin_password' => 3) as $field => $asked) {
        if (in_array($field, $typed, true)) {
            $again[] = $field;
            $step = min($step, $asked);
        }
    }

    return array('step' => $step, 'again' => $again);
}

/**
 * The versions whose database step warns the person, and the warning.
 * changelog.txt is English only, so the screens never print its [SCHEME]
 * line; tests/install_language_test.php fails for a line that warns and is
 * missing here.
 *
 * @return array version => sentence
 */
function pg_install_schema_warnings()
{
    return array(
        '2026.3.6' => lang('The visitor table is converted; this can take a while on large sites.'),
        '2026.4.2' => lang('The dashboard notes column is removed, so copy your notes before upgrading.'),
        '2026.4.8' => lang('The remaining MyISAM tables move to InnoDB; this can take a while.'),
    );
}

/**
 * The administrators' note of the old dashboard as plain text, for the
 * upgrade screen: version 2026.4.2 removes the column, and while the upgrade
 * waits every panel screen leads here, so the note can be read nowhere else.
 *
 * @param string|null $stored dashboard.notes_widget_data: the editor's HTML,
 *                            quoted-printable inside base64
 * @return string '' for an empty note and for the sample every site began with
 */
function pg_install_dashboard_note($stored)
{
    $stored = trim((string) $stored);

    if (($stored === '') || (sha1($stored) === 'c8caa7b600eb31b8eeeb2a9054661c3ebf4f447b')) {
        return '';
    }

    $note = quoted_printable_decode((string) base64_decode($stored));
    $note = preg_replace('/<li\b[^>]*>/i', '- ', $note);
    $note = preg_replace('/<br\s*\/?>|<\/(p|div|h[1-6]|li|blockquote|pre|tr)>/i', "\n", $note);
    $note = str_replace("\xC2\xA0", ' ', html_entity_decode(strip_tags($note), ENT_QUOTES, 'UTF-8'));

    return trim((string) preg_replace("/[ \t]*\r?\n(?:[ \t]*\r?\n){2,}/", "\n\n", $note));
}

/**
 * What the upgrade's list and the run's steps say of a version that changes
 * the database.
 *
 * @param string $version
 * @return string plain text
 */
function pg_install_schema_note($version)
{
    $warnings = pg_install_schema_warnings();

    return isset($warnings[(string) $version]) ? $warnings[(string) $version] : lang('the database is updated');
}
