<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The tree of a shared component as the designer's assistant works on it.
 * The Studio stores a component from its own element (a header from its
 * <nav>), or from a root of its own when it was made of several elements.
 * Everything the assistant runs on a tree starts at a root, so a component
 * without one is read inside a root made for the reading and stored again
 * without it. This file is the one place that puts the root on and takes it
 * off.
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
 * A stored component's tree with a root and an id on every node, the same
 * ids on every reading.
 *
 * @param string $json shared_components.tree_json
 * @return array|null null when it is no component's tree
 */
function pg_design_ai_component_tree($json)
{
    $tree = json_decode((string) $json, true);

    if (!is_array($tree) || !isset($tree['type']) || !is_string($tree['type']) || ($tree['type'] === '')) {
        return null;
    }

    if ($tree['type'] !== 'root') {
        $tree = array('type' => 'root', '_id' => PG_DESIGN_AI_COMPONENT_ROOT, 'props' => array(), 'children' => array($tree));
    }

    return pg_design_ai_tree($tree);
}

/**
 * Whether a tree is a component's own element inside a root made for the
 * reading.
 *
 * @param array $tree
 * @return bool
 */
function pg_design_ai_component_wrapped($tree)
{
    return is_array($tree) && (($tree['type'] ?? '') === 'root') && (($tree['_id'] ?? '') === PG_DESIGN_AI_COMPONENT_ROOT);
}

/**
 * The JSON a component is stored with: the tree without the root made for
 * the reading. A tree nothing was changed in keeps the stored bytes.
 *
 * @param string $stored shared_components.tree_json as it is now
 * @param array  $tree   pg_design_ai_component_tree(), changed
 * @return string '' when it cannot be stored
 */
function pg_design_ai_component_json($stored, $tree)
{
    $now = pg_design_ai_component_tree($stored);

    if ($now && (pg_design_ai_hash($now) === pg_design_ai_hash($tree))) {
        return (string) $stored;
    }

    if (!pg_design_ai_component_wrapped($tree)) {
        return pg_designer_tree_encode($tree);
    }

    return (count($tree['children']) === 1) ? pg_designer_tree_encode(reset($tree['children'])) : '';
}

/**
 * A changed component's tree as it may be stored: its own element is one
 * element, and what the component keeps there (its variants, options and
 * the order of its fields) stays when the element was written anew.
 *
 * @param array $before pg_design_ai_component_tree()
 * @param array $after  the tree the operations left
 * @return array error ('' when it may be stored), tree
 */
function pg_design_ai_component_kept($before, $after)
{
    if (!pg_design_ai_component_wrapped($before)) {
        return array('error' => '', 'tree' => $after);
    }

    $after['children'] = array_values((array) $after['children']);

    if (count($after['children']) !== 1) {
        return array(
            'error' => 'This shared component is one element (' . (string) $before['children'][0]['_id'] . ') and stays one: it cannot be removed, and nothing goes beside it. Put new parts inside it, or replace it with one element that holds them all.',
            'tree'  => $after,
        );
    }

    foreach (array('_variants', '_options', '_openOrder') as $key) {
        if (isset($before['children'][0]['props'][$key]) && !isset($after['children'][0]['props'][$key])) {
            $after['children'][0]['props'][$key] = $before['children'][0]['props'][$key];
        }
    }

    return array('error' => '', 'tree' => $after);
}
