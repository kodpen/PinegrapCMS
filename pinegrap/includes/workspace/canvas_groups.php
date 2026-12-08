<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - an agent's Group and Ungroup on a canvas. A group lives on its
 * layers (l.grp, the outermost first) and its members lie next to each
 * other in the layer list. Each step is the PHP twin of the image editor's
 * (M.groupMake(), M.groupBreak(), M.groupTidy(), M.groupNewId() in
 * assets/js/pg_image_editor_model.js), so the document is the one the
 * editor would have made.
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
 * The groups a layer is in, the outermost first (M.groupPath()). Pure.
 *
 * @param mixed $layer
 * @return string[]
 */
function ws_canvas_group_path($layer)
{
    if (!is_array($layer) || !isset($layer['grp']) || !is_array($layer['grp'])) {
        return array();
    }

    return array_values(array_filter($layer['grp'], function ($g) {
        return is_string($g) && ($g !== '');
    }));
}

/**
 * The ids of the layers of group gid, bottom first. Pure.
 *
 * @param array  $layers
 * @param string $gid
 * @return string[]
 */
function ws_canvas_group_members($layers, $gid)
{
    $ids = array();

    foreach ($layers as $layer) {
        if (in_array($gid, ws_canvas_group_path($layer), true)) {
            $ids[] = $layer['id'];
        }
    }

    return $ids;
}

/**
 * The longest start the paths share (M.commonPath()). Pure.
 *
 * @param array[] $paths
 * @return string[]
 */
function ws_canvas_group_common($paths)
{
    $out = $paths ? array_values($paths[0]) : array();

    foreach ($paths as $path) {
        $i = 0;

        while (($i < count($out)) && ($i < count($path)) && ($out[$i] === $path[$i])) {
            $i++;
        }

        $out = array_slice($out, 0, $i);
    }

    return $out;
}

/**
 * The group a set of layers sits in: their shared groups without the ones
 * they hold whole (M.groupScope()). Pure.
 *
 * @param array $layers all of the document's
 * @param array $picked the layers picked
 * @return string[]
 */
function ws_canvas_group_scope($layers, $picked)
{
    $ids = array_column($picked, 'id');
    $scope = ws_canvas_group_common(array_map('ws_canvas_group_path', $picked));

    while ($scope && !array_diff(ws_canvas_group_members($layers, end($scope)), $ids)) {
        array_pop($scope);
    }

    return $scope;
}

/**
 * The layers as a tree, each group gathered where its topmost member lies,
 * the top first (M.groupTree()). Pure.
 *
 * @param array $layers
 * @return array kids of array('group', 'kids') and array('layer')
 */
function ws_canvas_group_tree($layers)
{
    $root = array('kids' => array());

    foreach (array_reverse($layers) as $layer) {
        $at = &$root;

        foreach (ws_canvas_group_path($layer) as $g) {
            $found = -1;

            foreach ($at['kids'] as $k => $kid) {
                if (isset($kid['group']) && ($kid['group'] === $g)) {
                    $found = $k;
                }
            }

            if ($found < 0) {
                $at['kids'][] = array('group' => $g, 'kids' => array());
                $found = count($at['kids']) - 1;
            }

            $at = &$at['kids'][$found];
        }

        $at['kids'][] = array('layer' => $layer);
        unset($at);
    }

    return $root;
}

/**
 * A tree back to layers, the bottom first (M.groupFlat()). Pure.
 *
 * @param array $node
 * @return array
 */
function ws_canvas_group_flat($node)
{
    $out = array();

    foreach (array_reverse($node['kids']) as $kid) {
        $out = array_merge($out, isset($kid['layer']) ? array($kid['layer']) : ws_canvas_group_flat($kid));
    }

    return $out;
}

/**
 * The layers with every group of fewer than two layers taken out (its look,
 * gfx, with it) and each group's members next to each other where the
 * topmost lies (M.groupTidy()). Pure.
 *
 * @param array $layers
 * @return array
 */
function ws_canvas_group_tidy($layers)
{
    $layers = array_values((array) $layers);
    $count = array();

    foreach ($layers as $layer) {
        foreach (ws_canvas_group_path($layer) as $g) {
            $count[$g] = ($count[$g] ?? 0) + 1;
        }
    }

    $layers = array_map(function ($layer) use ($count) {
        $path = array_values(array_filter(ws_canvas_group_path($layer), function ($g) use ($count) {
            return $count[$g] > 1;
        }));
        $gfx = (isset($layer['gfx']) && is_array($layer['gfx'])) ? $layer['gfx'] : null;
        $stale = $gfx ? array_diff(array_map('strval', array_keys($gfx)), $path) : array();

        if ((!isset($layer['grp']) || ($path && (count($path) === count($layer['grp'])))) && !$stale) {
            return $layer;
        }

        if ($path) {
            $layer['grp'] = $path;
        } else {
            unset($layer['grp']);
        }

        foreach ($stale as $g) {
            unset($layer['gfx'][$g]);
        }

        if (isset($layer['gfx']) && ($layer['gfx'] === array())) {
            unset($layer['gfx']);
        }

        return $layer;
    }, $layers);

    return ws_canvas_group_flat(ws_canvas_group_tree($layers));
}

/**
 * A group id no layer of the document uses, its scenes included
 * (M.groupNewId()). Pure.
 *
 * @param array $doc
 * @return string
 */
function ws_canvas_group_new_id($doc)
{
    $used = array();
    $lists = array((array) ($doc['layers'] ?? array()));

    foreach ((array) ($doc['scenes'] ?? array()) as $scene) {
        $lists[] = (is_array($scene) && isset($scene['layers']) && is_array($scene['layers'])) ? $scene['layers'] : array();
    }

    foreach ($lists as $list) {
        foreach ($list as $layer) {
            foreach (ws_canvas_group_path($layer) as $g) {
                $used[$g] = true;
            }
        }
    }

    $n = 1;

    while (isset($used['g' . $n])) {
        $n++;
    }

    return 'g' . $n;
}

/**
 * The layers ids made one group gid in the group they sit in: each layer,
 * or each whole group inside it, an item; on the place of the topmost
 * (M.groupMake()). Null for fewer than two items. Pure.
 *
 * @param array    $layers
 * @param string[] $ids
 * @param string   $gid
 * @return array|null
 */
function ws_canvas_group_make($layers, $ids, $gid)
{
    $layers = array_values($layers);
    $picked = array_values(array_filter($layers, function ($layer) use ($ids) {
        return in_array($layer['id'], $ids, true);
    }));
    $scope = ws_canvas_group_scope($layers, $picked);
    $d = count($scope);
    $key = function ($layer) use ($d) {
        $path = ws_canvas_group_path($layer);

        return (count($path) > $d) ? 'g:' . $path[$d] : 'l:' . $layer['id'];
    };
    $keys = array_values(array_unique(array_map($key, $picked)));

    if (count($keys) < 2) {
        return null;
    }

    return ws_canvas_group_tidy(array_map(function ($layer) use ($scope, $d, $key, $keys, $gid) {
        $path = ws_canvas_group_path($layer);

        if ((count(ws_canvas_group_common(array($path, $scope))) !== $d) || !in_array($key($layer), $keys, true)) {
            return $layer;
        }

        $layer['grp'] = array_merge(array_slice($path, 0, $d), array($gid), array_slice($path, $d));

        return $layer;
    }, $layers));
}

/**
 * Group gid taken apart: its layers stay where they are, in the groups
 * around it (M.groupBreak()). Pure.
 *
 * @param array  $layers
 * @param string $gid
 * @return array
 */
function ws_canvas_group_break($layers, $gid)
{
    return ws_canvas_group_tidy(array_map(function ($layer) use ($gid) {
        $path = ws_canvas_group_path($layer);

        if (!in_array($gid, $path, true)) {
            return $layer;
        }

        $layer['grp'] = array_values(array_diff($path, array($gid)));

        return $layer;
    }, (array) $layers));
}

/**
 * The open scene with a group operation applied: group (members, two
 * layers or more named by id or name; the items they make in the group
 * they share become a new group, its id the first free g<n>) or ungroup
 * (group, the id of a group of the open scene). A locked member is
 * refused, a locked layer of a whole group a member brings too. Pure.
 *
 * @param array $doc
 * @param array $op
 * @return array|string the document, or the refusal (group, layer, locked)
 */
function ws_canvas_group_op($doc, $op)
{
    $layers = array_values((array) ($doc['layers'] ?? array()));

    if (($op['op'] ?? '') === 'ungroup') {
        $gid = $op['group'] ?? null;
        $members = is_string($gid) ? ws_canvas_group_members($layers, $gid) : array();

        if (!$members) {
            return 'group';
        }

        $ids = $members;
    } else {
        $names = $op['members'] ?? null;

        if (!is_array($names) || (count($names) < 2) || (count($names) > 500) || (array_values($names) !== $names)) {
            return 'group';
        }

        $ids = array();

        foreach ($names as $name) {
            $at = is_string($name) ? ws_canvas_layer_index($doc, $name) : -1;

            if ($at < 0) {
                return 'layer';
            }

            $ids[] = $layers[$at]['id'];
        }
    }

    foreach ($layers as $layer) {
        if (in_array($layer['id'], $ids, true) && !empty($layer['locked'])) {
            return 'locked';
        }
    }

    if (($op['op'] ?? '') === 'ungroup') {
        $doc['layers'] = ws_canvas_group_break($layers, $gid);

        return $doc;
    }

    $gid = ws_canvas_group_new_id($doc);
    $made = ws_canvas_group_make($layers, array_values(array_unique($ids)), $gid);

    if ($made === null) {
        return 'group';
    }

    // A member names a whole group of its own: every layer of it joins the
    // new group, so a locked one among them is refused as a named one is.
    foreach ($made as $layer) {
        if (!empty($layer['locked']) && in_array($gid, ws_canvas_group_path($layer), true)) {
            return 'locked';
        }
    }

    $doc['layers'] = $made;

    return $doc;
}
