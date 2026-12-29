<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the upgrade screen shows of the steps' notes after an update that went
 * well: "To do after this update" under the Result line, and "What changed on
 * this site" folded under the buttons. The runner keeps the notes that speak
 * to people apart from its technical lines (install_told(),
 * includes/migrations/runner.php).
 *
 * The screen applies one version per request, and a version that pauses runs
 * again in the next one: what each request said is joined in a file under
 * data/temp, which also gives the notes to the request that asks again after
 * the answer of the last one was cut. Without a writable folder the last
 * request's notes are shown.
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
 * @return string
 */
function pg_install_told_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/upgrade_notes.json';
}

/**
 * The notes of the requests before and of this one: version => list of
 * array(text, kind). A text said again by the same version stands once, as a
 * to-do when one of the two was. Of the kinds 'room' and 'refused' the text is
 * the name of a table that stayed on MyISAM: the disk had no room, or the
 * server refused the move for another reason; the later reason counts. Pure.
 *
 * @param mixed $kept what the requests before said, as read back
 * @param array $said install_told()
 * @return array
 */
function pg_install_told_join($kept, array $said)
{
    $kinds = array();

    foreach (array(is_array($kept) ? $kept : array(), $said) as $told) {
        foreach ($told as $version => $notes) {
            foreach (is_array($notes) ? $notes : array() as $note) {
                if (!is_array($note) || !isset($note[0], $note[1]) || !is_string($note[0]) || ($note[0] === '')) {
                    continue;
                }

                $said_as = array(isset($kinds[$version][$note[0]]) ? $kinds[$version][$note[0]] : 'tell', $note[1]);
                $left = array_values(array_intersect($said_as, array('room', 'refused')));
                $kinds[$version][$note[0]] = in_array('do', $said_as, true) ? 'do' : ($left ? end($left) : 'tell');
            }
        }
    }

    $joined = array();

    foreach ($kinds as $version => $texts) {
        foreach ($texts as $text => $kind) {
            // A text of digits alone comes back from the array's key as a number.
            $joined[(string) $version][] = array((string) $text, $kind);
        }
    }

    return $joined;
}

/**
 * What is shown, and in which order: the to-dos once each, those of the
 * newest version first, and the other notes under their version, the newest
 * first and in the order the steps said them. A note without a version comes
 * last. Pure.
 *
 * @param array $told   pg_install_told_join()
 * @param array $undone the texts the result already names as steps left undone
 * @return array todo (texts), room and refused (tables), changes (version => texts), count (of changes)
 */
function pg_install_told_shown(array $told, array $undone = array())
{
    uksort($told, function ($a, $b) {
        $a = ((string) $a === '-') ? '0' : (string) $a;
        $b = ((string) $b === '-') ? '0' : (string) $b;

        return version_compare($b, $a);
    });

    $shown = array('todo' => array(), 'room' => array(), 'refused' => array(), 'changes' => array(), 'count' => 0);

    foreach ($told as $version => $notes) {
        foreach ($notes as $note) {
            if (in_array($note[0], $undone, true)) {
                continue;
            }

            if (($note[1] === 'room') || ($note[1] === 'refused')) {
                if (!in_array($note[0], $shown[$note[1]], true)) {
                    $shown[$note[1]][] = $note[0];
                }
            } elseif ($note[1] !== 'do') {
                $shown['changes'][(string) $version][] = $note[0];
                $shown['count']++;
            } elseif (!in_array($note[0], $shown['todo'], true)) {
                $shown['todo'][] = $note[0];
            }
        }
    }

    return $shown;
}

/**
 * Leaves out the tables that are not on an old engine any more: a paused
 * version runs its step again and may have moved the table on that pass.
 *
 * @param array    $shown  pg_install_told_shown()
 * @param callable $engine table => its engine in lower case, '' for no table
 * @return array $shown
 */
function pg_install_told_still(array $shown, $engine)
{
    foreach (array('room', 'refused') as $reason) {
        $still = array();

        foreach ($shown[$reason] as $table) {
            if (!in_array((string) call_user_func($engine, $table), array('', 'innodb'), true)) {
                $still[] = $table;
            }
        }

        $shown[$reason] = $still;
    }

    return $shown;
}

/**
 * Joins what this request said to what the requests before it said, and
 * keeps the whole.
 *
 * @param array  $said  install_told()
 * @param bool   $first whether the update starts with this request
 * @param string $path
 * @return array pg_install_told_join()
 */
function pg_install_told_keep(array $said, $first, $path)
{
    $kept = (!$first && is_file($path)) ? json_decode((string) @file_get_contents($path), true) : null;
    $told = pg_install_told_join($kept, $said);

    if ($first || $said) {
        @file_put_contents($path, json_encode($told), LOCK_EX);
    }

    return $told;
}

// A note as text. The upgrade's result fills in {from}, {to} and {count}
// after it is drawn, so a brace of a note is written as its code.
function pg_install_told_text($text)
{
    return str_replace('{', '&#123;', h($text));
}

// The notice with what the update leaves to the operator, '' for nothing.
function pg_install_ui_told_todo(array $shown)
{
    $lines = array_map('pg_install_told_text', $shown['todo']);

    $link = ' <a href="../database_engine.php">' . h(lang('Database Engine')) . '</a>';

    if ($shown['room']) {
        $lines[] = pg_install_told_text(lang(array(
            'string' => 'The disk of the database server had no room, so these tables stayed in the old MyISAM format: {var:1}. The site works with them. Make room, then move them on the Database Engine screen.',
            'vars' => array(implode(', ', $shown['room'])),
        ))) . $link;
    }

    if ($shown['refused']) {
        $lines[] = pg_install_told_text(lang(array(
            'string' => 'The database server refused to move these tables, so they stayed in the old MyISAM format: {var:1}. The site works with them. Try again on the Database Engine screen; the PHP error log holds the reason.',
            'vars' => array(implode(', ', $shown['refused'])),
        ))) . $link;
    }

    if (!$lines) {
        return '';
    }

    return pg_install_ui_notice('warning', 'bi-list-check', '<b>' . h(lang('To do after this update')) . '</b>'
        . '<ul class="mt-1 mb-0 ps-6 text-break"><li>' . implode('</li><li>', $lines) . '</li></ul>', 'pg_install_todo');
}

// The folded line with what changed, '' for nothing. The list scrolls inside
// a fixed height and takes the focus, so the keyboard can scroll it too.
function pg_install_ui_told_changes(array $shown)
{
    if (!$shown['changes']) {
        return '';
    }

    $rows = '';

    foreach ($shown['changes'] as $version => $texts) {
        $rows .= (((string) $version !== '-') ? '<h3 class="pg-group-label">' . h($version) . '</h3>' : '')
            . '<ul><li>' . implode('</li><li>', array_map('pg_install_told_text', $texts)) . '</li></ul>';
    }

    $title = h(lang('What changed on this site'));

    return '<details class="pg-install-checks pg-install-told" id="pg_install_changes">'
        . '<summary>' . $title . ' <span class="pg-text-meta">' . h(number_format($shown['count'])) . '</span></summary>'
        . '<div class="pg-install-told-list" tabindex="0" role="region" aria-label="' . $title . '">' . $rows . '</div>'
        . '</details>';
}
