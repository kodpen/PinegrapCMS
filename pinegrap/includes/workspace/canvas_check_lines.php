<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the check of a canvas's drawing (canvas_check.php) found, in
 * sentences: apart from the check, since a screen that lists them reads no
 * drawing. Loaded by its callers.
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
 * The findings as sentences, at most a dozen and how many more there are.
 *
 * @param array[] $found ws_canvas_check()'s answer
 * @param bool    $ids   the layers' ids beside their names, for whoever
 *                       mends them
 * @return string[]
 */
function ws_canvas_check_lines($found, $ids = false)
{
    $lines = array();

    foreach (array_slice($found, 0, 12) as $f) {
        $id = $ids ? ' [' . (($f['scene'] !== null) ? $f['scene'] . ' / ' : '') . $f['layer'] . ']' : '';
        $words = (mb_strlen($f['words']) > 40) ? mb_substr($f['words'], 0, 39) . '…' : $f['words'];
        $name = $f['name'] . (($words !== '') ? ' · "' . $words . '"' : '') . $id;
        $by = (int) $f['by'];
        $other = (string) $f['other_name'];

        switch ($f['kind']) {
            case 'outside':
                $lines[] = lang(array('string' => '{var:1}: it lies outside the artboard.', 'vars' => array($name)));
                break;

            case 'edge':
                $lines[] = lang(array('string' => '{var:1}: the words run {var:2} px past the artboard\'s edge.', 'vars' => array($name, $by)));
                break;

            case 'wide':
                $lines[] = ($other === '')
                    ? lang(array('string' => '{var:1}: the words are {var:2} px wider than their box.', 'vars' => array($name, $by)))
                    : lang(array('string' => '{var:1}: the words are {var:2} px wider than their box ({var:3}).', 'vars' => array($name, $by, $other)));
                break;

            case 'tall':
                $lines[] = ($other === '')
                    ? lang(array('string' => '{var:1}: the words are {var:2} px taller than their box.', 'vars' => array($name, $by)))
                    : lang(array('string' => '{var:1}: the words are {var:2} px taller than their box ({var:3}).', 'vars' => array($name, $by, $other)));
                break;

            case 'covered':
                $lines[] = ($other === '')
                    ? lang(array('string' => '{var:1}: a shape drawn over it covers it.', 'vars' => array($name)))
                    : lang(array('string' => '{var:1}: {var:2} covers it.', 'vars' => array($name, $other)));
                break;

            case 'empty':
                $lines[] = lang(array('string' => '{var:1}: it is empty.', 'vars' => array($name)));
                break;
        }
    }

    if (count($found) > 12) {
        $lines[] = lang(array('string' => 'And {var:1} more.', 'vars' => array(count($found) - 12)));
    }

    return $lines;
}
