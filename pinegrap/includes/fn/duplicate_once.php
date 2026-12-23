<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's Duplicate link pressed twice (duplicate_*.php). The copy opens
 * in the same screen, so its own Duplicate link stands where the first one
 * stood: the second press of a double click copied the copy. For a few
 * seconds after a copy, a request to copy the same record or the copy itself
 * opens the copy already made.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Counted from the moment the copy was made: as long as the panel's own
// guard ignores a second press of one link.
define('PG_DUPLICATE_REPEAT_SECONDS', 3);

/**
 * Whether a request to copy record $id is the second press of the one that
 * made the last copy. Pure.
 *
 * @param mixed  $last  what pg_duplicate_remember() kept, or null
 * @param string $kind  the kind of record, e.g. 'menu'
 * @param int    $id    the record asked to be copied
 * @param int    $now
 * @return bool
 */
function pg_duplicate_is_repeat($last, $kind, $id, $now)
{
    if (!is_array($last) || !isset($last['kind'], $last['source'], $last['copy'], $last['at'], $last['url'])) {
        return false;
    }

    $age = (int) $now - (int) $last['at'];

    return ($last['kind'] === $kind)
        && ((int) $id > 0)
        && in_array((int) $id, array((int) $last['source'], (int) $last['copy']), true)
        && ($age >= 0)
        && ($age <= PG_DUPLICATE_REPEAT_SECONDS);
}

/**
 * Opens the copy just made and ends the request when this one is a second
 * press; otherwise returns and the copy is made. The two requests carry the
 * same session, whose lock lets the second one read what the first kept.
 *
 * @param string $kind
 * @param int    $id
 */
function pg_duplicate_open_repeat($kind, $id)
{
    $last = $_SESSION['software']['last_duplicate'] ?? null;

    if (!pg_duplicate_is_repeat($last, $kind, $id, time())) {
        return;
    }

    // The screen the first press opened may have printed its notice already:
    // the one that stays on the screen says it again.
    if (!empty($last['notices'])) {
        include_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
        $form = new liveform($last['form'], $last['index']);

        if (!$form->check_form_notices()) {
            foreach ($last['notices'] as $notice) {
                $form->add_notice($notice);
            }
        }
    }

    go($last['url']);
    exit;
}

/**
 * Keeps the copy just made for pg_duplicate_open_repeat().
 *
 * @param string        $kind
 * @param int           $source  the record copied
 * @param int           $copy    the new record
 * @param string        $url     where the copy is edited
 * @param liveform|null $form    the form holding the notices of that screen
 */
function pg_duplicate_remember($kind, $source, $copy, $url, $form = null)
{
    $_SESSION['software']['last_duplicate'] = array(
        'kind'    => (string) $kind,
        'source'  => (int) $source,
        'copy'    => (int) $copy,
        'at'      => time(),
        'url'     => (string) $url,
        'form'    => $form ? $form->form : '',
        'index'   => $form ? $form->index : 0,
        'notices' => $form ? array_values((array) ($_SESSION['software']['liveforms'][$form->form][$form->index]['notices'] ?? array())) : array(),
    );
}
