<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a customer's list that holds only the newest rows says of the rest:
 * how many there are, the sentence, and its place in the widget's tree. My
 * Account's orders, subscriptions and tickets and the My Invoices widget
 * use it.
 *
 * Loaded by the widgets that list, not by functions.php.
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
 * How many rows there are in all. A list that is not full holds them all,
 * so only a full one asks the database.
 *
 * @param int    $listed how many rows the list holds
 * @param int    $limit  the most it was asked for
 * @param string $sql    the query that counts every row
 * @return int
 */
function pg_acct_newest_total($listed, $limit, $sql)
{
    if ((int) $listed < (int) $limit) {
        return (int) $listed;
    }

    return max((int) $listed, (int) db_value($sql));
}

/**
 * The sentence of a list that leaves rows out. Pure but for the language.
 *
 * @param string $kind   documents, orders, subscriptions or tickets
 * @param int    $listed
 * @param int    $total  pg_acct_newest_total()
 * @return string plain text, '' when everything is listed
 */
function pg_acct_newest_note($kind, $listed, $total)
{
    if ((int) $total <= (int) $listed) {
        return '';
    }

    $vars = array((int) $listed, (int) $total);

    switch ($kind) {
        case 'documents':
            return lang(array('string' => 'Showing the newest {var:1} of {var:2} documents.', 'vars' => $vars));
        case 'orders':
            return lang(array('string' => 'Showing the newest {var:1} of {var:2} orders. An older one opens from the link in its e-mail; if you no longer have it, please contact us.', 'vars' => $vars));
        case 'subscriptions':
            return lang(array('string' => 'Every subscription that can still charge you is listed. Of the cancelled and ended ones, the newest {var:1} of {var:2} are shown; for an older one, please contact us.', 'vars' => $vars));
        case 'tickets':
            return lang(array('string' => 'Showing the newest {var:1} of {var:2} orders with tickets. Older tickets open from the link in their e-mail; if you no longer have it, please contact us.', 'vars' => $vars));
    }

    return '';
}

/**
 * The element that shows such a sentence: small text over the list.
 *
 * @param string $token the value that holds the sentence
 * @param string $flag  the flag that is on while rows are left out
 * @return array a tree node
 */
function pg_acct_newest_element($token, $flag)
{
    return array('type' => 'semantic', 'props' => array(
        'tag' => 'div', 'cssClass' => 'small text-muted mb-2', 'text' => '',
        '_bindings' => array('text' => $token, 'eo_visible_if' => $flag),
    ), 'children' => array());
}

/**
 * Puts an element above the first child, at any depth, that $is_list takes,
 * or with $every above each of them.
 *
 * @param array    $tree
 * @param array    $note    the element
 * @param callable $is_list function (array $node): bool
 * @param bool     $every
 * @param bool     $placed  set to whether it found a place
 * @return array the tree
 */
function pg_acct_newest_above($tree, $note, $is_list, $every = false, &$placed = false)
{
    $placed = false;
    $place = function ($node) use (&$place, &$placed, $note, $is_list, $every) {
        if (empty($node['children']) || !is_array($node['children'])) {
            return $node;
        }

        $kept = array();

        foreach ($node['children'] as $child) {
            if (is_array($child) && ($every || !$placed)) {
                if (call_user_func($is_list, $child)) {
                    $kept[] = $note;
                    $placed = true;
                } else {
                    $child = $place($child);
                }
            }

            $kept[] = $child;
        }

        $node['children'] = $kept;

        return $node;
    };

    return $place($tree);
}

/**
 * Gives a my account tree that has no element for the sentence one above
 * each place that shows the list: the section, or the box around the opened
 * list (a table or a list group holds no line of text). Pure.
 *
 * @param array  $tree
 * @param string $kind    orders, subscriptions or tickets
 * @param string $section the section that prints the list
 * @return array
 */
function pg_acct_newest_place($tree, $kind, $section)
{
    if (strpos((string) json_encode($tree), '__' . $kind . '_note') !== false) {
        return $tree;
    }

    $holds = function ($node) use (&$holds, $kind) {
        foreach ((array) ($node['children'] ?? array()) as $child) {
            if (is_array($child) && (((($child['type'] ?? '') === 'loop_area') && (($child['props']['source'] ?? '') === 'account.' . $kind)) || $holds($child))) {
                return true;
            }
        }

        return false;
    };

    return pg_acct_newest_above($tree, pg_acct_newest_element('__' . $kind . '_note', 'has_more_' . $kind), function ($node) use ($holds, $kind, $section) {
        $props = (array) ($node['props'] ?? array());

        if (($node['type'] ?? '') === 'loop_area') {
            return ($props['source'] ?? '') === 'account.' . $kind;
        }

        if (($props['_bindings']['section'] ?? '') === $section) {
            return true;
        }

        $box = in_array(strtolower((string) ($props['tag'] ?? '')), array('table', 'ul', 'ol', 'dl'), true)
            || (strpos(' ' . (string) ($props['cssClass'] ?? '') . ' ', ' list-group ') !== false);

        return $box && $holds($node);
    }, true);
}
