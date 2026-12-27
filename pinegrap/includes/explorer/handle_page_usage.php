<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The file manager's "Where used" sub-action for a page: the content and the
 * settings that link to its address, read from the list a file's search reads
 * (handle_file_usage.php), and the records that keep its id: menu items,
 * short links, other pages' settings, widgets, products, offers, events,
 * campaigns, courses, programmes, experiments, flows and site settings.
 * The handler answers through respond(), which ends the request.
 * Called by pg_explorer_handle() and loaded by view_folder_and_files_f.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// What keeps a page by its name is matched as a rename follows it.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/rename_follow.php');

// Where this site answers: its host names, its folder and its language
// directories. No host known (a run without a request) takes any.
function pg_explorer_page_link_site()
{
    $hosts = array();

    foreach (array('HOSTNAME_SETTING', 'HOSTNAME') as $constant) {
        if (defined($constant) && ((string) constant($constant) !== '')) {
            $hosts[] = pg_explorer_page_link_host(constant($constant));
        }
    }

    return array(
        'hosts' => array_values(array_unique($hosts)),
        'path' => defined('PATH') ? (string) PATH : '/',
        'languages' => function_exists('pg_tr_prefix_map') ? array_map('strval', array_keys(pg_tr_prefix_map())) : array());
}

// A host as it is compared: without letter case, a port and "www.".
function pg_explorer_page_link_host($host)
{
    return preg_replace('~^www\.|:\d+$~', '', strtolower((string) $host));
}

// Whether what an address carries before the page's name leads to this
// site's pages: nothing, {path}, the site's folder, alone or after one of its
// hosts, then a language's directory and the older pages/ and files/ parts.
// Another host, another page (/blog/about is a record of blog) and another
// folder do not. $in_href: whether the address stands in an href, where a
// name alone is an address too.
function pg_explorer_page_link_start_ours($start, $in_href, $site)
{
    $start = preg_replace('~\\\\+/~', '/', $start);

    // "See:/about": a word before the address is no part of it.
    if (preg_match('~^(?!https?://).*:(?=/(?!/))~is', $start, $word)) {
        $start = substr($start, strlen($word[0]));
    }

    if (stripos($start, '{path}') === 0) {
        $rest = substr($start, 6);
    } else {
        if (preg_match('~^(?:https?:)?//([^/?#]+)(/.*)$~is', $start, $parts)) {
            if ($site['hosts'] && !in_array(pg_explorer_page_link_host($parts[1]), $site['hosts'], true)) {
                return false;
            }

            $start = $parts[2];
        } elseif (preg_match('~^([^/?#]+\.[^/?#]+|localhost(?::\d+)?)(/.*)$~is', $start, $parts) && in_array(pg_explorer_page_link_host($parts[1]), $site['hosts'], true)) {
            // A host typed without https:// in a plain text.
            $start = $parts[2];
        }

        if (strpos($start, '/') === 0) {
            $path = '/' . ltrim($site['path'], '/');

            if (strpos($start, $path) !== 0) {
                return false;
            }

            $rest = substr($start, strlen($path));
        } elseif ($in_href) {
            $rest = preg_replace('~^(?:\.{1,2}/)+~', '', $start);
        } else {
            return false;
        }
    }

    $rest = ltrim($rest, '/');
    $slash = strpos($rest, '/');

    if (($slash !== false) && in_array(substr($rest, 0, $slash), $site['languages'], true)) {
        $rest = substr($rest, $slash + 1);
    }

    return (bool) preg_match('~^(?:(?:pages|files)/)*$~i', $rest);
}

// Whether a text links to the page's address. A page is reached at
// OUTPUT_PATH . page_name, so a link carries "/<name>" (a site path or a
// full address of this site; "\/<name>" in JSON), "{path}<name>" as the rich
// text editor stores it (prepare_rich_text_editor_content_for_input()) or
// the bare name in an href, with a language's directory before the name or
// not, followed by the end of the address: a quote, a query, a fragment, a
// space, the full stop of a sentence or the end of the text. "/about" is not
// found in "/about-us", "/about.html" nor "/about/team".
function pg_explorer_page_link_found($text, $name, $site = null)
{
    $text = (string) $text;
    $name = (string) $name;

    if (($name === '') || ($text === '')) {
        return false;
    }

    $forms = array();

    foreach (pg_explorer_file_usage_name_forms($name) as $form) {
        $forms[] = preg_quote($form, '~');
    }

    // Letters beyond ASCII lose their case only when the text is read as
    // UTF-8, which a text cut inside a letter is not.
    $pattern = '~(?:(?<=[/"\'])|(?<=\{path\}))(?:' . implode('|', $forms) . ')(?=/?(?:$|["\'?#<>\s)\\\\&,;\]}|`]|[.!:](?:$|[\s<])))~i';
    $found = preg_match_all($pattern . 'u', $text, $matches, PREG_OFFSET_CAPTURE);

    if ($found === false) {
        $found = preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE);
    }

    if (!$found) {
        return false;
    }

    $site = ($site === null) ? pg_explorer_page_link_site() : $site;

    foreach ($matches[0] as $match) {
        // The address up to the name, read back to where it begins.
        $before = substr($text, max(0, $match[1] - 300), min(300, $match[1]));
        $length = strcspn(strrev($before), " \t\r\n\"'<>()=,;[|`");
        $start = substr($before, strlen($before) - $length);
        $in_href = (bool) preg_match('~\bhref\s*=\s*\\\\*["\']$~i', substr($before, 0, strlen($before) - $length));

        if (pg_explorer_page_link_start_ours($start, $in_href, $site)) {
            return true;
        }
    }

    return false;
}

// The LIKE patterns that narrow a table to the rows whose text may link to
// the page: every way of writing the link pg_explorer_page_link_found()
// takes, which then drops the longer names.
function pg_explorer_page_link_likes($name)
{
    $likes = array();

    foreach (pg_explorer_file_usage_name_forms($name) as $form) {
        foreach (array('/', '{path}', 'href="', "href='", 'href=\\"', "href=\\'") as $start) {
            $likes[] = '%' . escape_like($start . $form) . '%';
        }
    }

    return $likes;
}

// The condition of those patterns. The name alone is asked first: most rows
// do not hold it, and are then read once instead of once a pattern.
function pg_explorer_page_link_where($columns, $name)
{
    $names = array();
    $where = array();

    foreach (pg_explorer_file_usage_name_forms($name) as $form) {
        $names[] = '%' . escape_like($form) . '%';
    }

    foreach ($columns as $column) {
        $where[] = '((' . pg_explorer_file_usage_like_where(array($column), $names) . ') AND (' . pg_explorer_file_usage_like_where(array($column), pg_explorer_page_link_likes($name)) . '))';
    }

    return implode(' OR ', $where);
}

// Texts only a page can be named in, beside the list shared with a file's
// search.
function pg_explorer_page_usage_text_columns()
{
    return array('page' => array('canonical_url'));
}

// The texts that keep a page by its id, each with the LIKE that narrows its
// rows: a widget's settings, a design's links kept by page id (its drawn
// body, page_tree_code, repeats them) and a flow's boxes. One pattern a
// column, as a site's trees are its largest texts and each pattern reads
// them whole.
function pg_explorer_page_usage_json_columns()
{
    return array(
        'page' => array('page_tree_json' => 'page_id'),
        'style' => array('style_tree_json' => 'page_id'),
        'shared_components' => array('system_region_config' => 'page', 'tree_json' => 'page_id'),
        'ws_flows' => array('draft' => 'page_id'),
        'ws_flow_versions' => array('graph' => 'page_id'));
}

// The condition for those of a table that are there. $columns: the list
// above, cut to them.
function pg_explorer_page_usage_json_where($table, $columns, $page_id)
{
    $where = array();

    foreach ($columns as $column => $key) {
        $where[] = pg_explorer_file_usage_like_where(array($table . '.' . $column), array('%' . escape_like($key) . '%' . (int) $page_id . '%'));
    }

    return implode(' OR ', $where);
}

// Whether such a text keeps the page: 12 is not found in 120.
function pg_explorer_page_usage_json_found($text, $page_id)
{
    $id = (int) $page_id;

    return ($id > 0) && (bool) preg_match('~"(?:[a-z0-9_]*page_id|email_page)"\s*:\s*"?' . $id . '(?![0-9])|"[a-z0-9_]*page_ids"\s*:\s*\[[^\]]*(?<![0-9])' . $id . '(?![0-9])~', (string) $text);
}

// Whether a contact group's rules ask for this form: the "Sent a form"
// condition holds its page's id, in a group of conditions or alone.
function pg_explorer_page_usage_rule_found($rules, $page_id)
{
    $rules = is_array($rules) ? $rules : json_decode((string) $rules, true);

    if (!is_array($rules)) {
        return false;
    }

    if ((($rules['key'] ?? '') === 'submitted_form') && is_scalar($rules['value'] ?? null) && ((int) $rules['value'] === (int) $page_id)) {
        return true;
    }

    foreach ($rules as $rule) {
        if (is_array($rule) && pg_explorer_page_usage_rule_found($rule, $page_id)) {
            return true;
        }
    }

    return false;
}

// The tables whose page column has a name of its own, or whose page_id is
// not the row's own page: the campaign is made from it, the programme runs on
// it, the experiment tries it, the lesson is it.
function pg_explorer_page_usage_id_columns()
{
    return array(
        'menu_items' => array('link_page_id'),
        'form_fields' => array('reference_page_id'),
        'email_campaigns' => array('page_id'),
        'email_campaign_profiles' => array('page_id'),
        'form_view_directories_form_list_views_xref' => array('form_list_view_page_id'),
        'short_links' => array('page_id'),
        'course' => array('classroom_page_id'),
        'course_lesson' => array('page_id', 'quiz_page_id'),
        'application_programs' => array('page_id'),
        'volunteer_programmes' => array('page_id'),
        'experiments' => array('page_id', 'goal_target'),
        'experiment_variants' => array('draft_page_id'),
        'user' => array('user_home'));
}

// The columns of a table that hold a page another page or record chooses:
// every "<something>_page_id", never the owner's own page_id, and the cart
// page's two next pages (next_page_id_with_shipping, ..._without_shipping).
// The product table's two older columns (send_to_page, email_page) are named
// outright.
function pg_explorer_page_usage_pointer_columns($columns)
{
    $out = array();

    foreach ((array) $columns as $column) {
        $column = (string) $column;

        if (($column !== 'page_id') && (preg_match('/^[a-z0-9_]+_page_id(_with(out)?_shipping)?$/', $column) || in_array($column, array('send_to_page', 'email_page'), true))) {
            $out[] = $column;
        }
    }

    return $out;
}

// The site settings that hold the page's id, one item each, in the order of
// the labels.
function pg_explorer_page_usage_setting_hits($config, $labels, $page_id)
{
    $hits = array();
    $page_id = (int) $page_id;

    if ($page_id <= 0) {
        return $hits;
    }

    foreach ($labels as $column => $label) {
        if (isset($config[$column]) && ((int) $config[$column] === $page_id)) {
            $hits[] = array('name' => $label, 'note' => '', 'url' => '');
        }
    }

    return $hits;
}

// Rows that pass $keep, capped: 'items' are what $item makes of them,
// 'truncated' whether more passed than the cap.
function pg_explorer_page_usage_take($rows, $keep, $item, $cap)
{
    $items = array();
    $truncated = false;

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        if (!$keep($row)) {
            continue;
        }

        if (count($items) >= $cap) {
            $truncated = true;
            break;
        }

        $items[] = $item($row);
    }

    return array('items' => $items, 'truncated' => $truncated);
}

// Rows read window by window ($fetch($offset, $limit), in a fixed order)
// until the cap is filled, the rows run out or $max_rows were read. A LIKE
// on "/<name>" also matches every longer address ("/en" in "/engine",
// "/en-us"), so on a large site the first window could be all such rows
// while the real links sat past it, and the answer said "not used".
// 'truncated' when more passed than the cap, or rows were left unread.
function pg_explorer_page_usage_take_paged($fetch, $keep, $item, $cap, $window, $max_rows)
{
    $items = array();
    $offset = 0;
    $window = max(1, (int) $window);

    while ($offset < $max_rows) {
        $rows = $fetch($offset, $window);
        $rows = is_array($rows) ? $rows : array();

        foreach ($rows as $row) {
            if (!$keep($row)) {
                continue;
            }

            if (count($items) >= $cap) {
                return array('items' => $items, 'truncated' => true);
            }

            $items[] = $item($row);
        }

        if (count($rows) < $window) {
            return array('items' => $items, 'truncated' => false);
        }

        $offset += $window;
    }

    $rest = $fetch($offset, 1);

    return array('items' => $items, 'truncated' => is_array($rest) && (count($rest) > 0));
}

// The flows, of rows with their published graph, that send one of the pages
// as an e-mail: a Send an e-mail box keeps its id. Pure.
function pg_explorer_page_mail_flows_of($rows, $page_ids)
{
    $page_ids = array_filter(array_map('intval', (array) $page_ids));

    return array_values(array_filter((array) $rows, function ($row) use ($page_ids) {
        $graph = json_decode((string) $row['graph'], true);

        foreach ((array) ($graph['nodes'] ?? array()) as $node) {
            if ((($node['kind'] ?? '') === 'email') && in_array((int) ($node['config']['page_id'] ?? 0), $page_ids, true)) {
                return true;
            }
        }

        return false;
    }));
}

// The names of the live flows that send one of the pages as an e-mail, only
// those the person reaches, as "Where used" lists them. The Workspace's
// files are loaded only when a flow does.
function pg_explorer_page_mail_flows($user, $page_ids)
{
    if (!$page_ids || !defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED || !pg_flows_enabled()) {
        return array();
    }

    $rows = pg_explorer_page_mail_flows_of(
        db_items(
            "SELECT ws_flows.id, ws_flows.owner_id, ws_flows.channel_id, ws_flows.name, ws_flows.status, ws_flow_versions.graph
            FROM ws_flows
            INNER JOIN ws_flow_versions ON ws_flow_versions.id = ws_flows.version_id
            WHERE ws_flows.status = 'live'
            AND ws_flow_versions.graph LIKE '%\"email\"%'
            ORDER BY ws_flows.name"),
        $page_ids);

    if (!$rows) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    $viewer = ws_viewer($user);

    return array_column(array_filter($rows, function ($row) use ($viewer) {
        return ws_flow_access($viewer, $row) !== '';
    }), 'name');
}

// How many flows there are, and the first five by name: a long list is cut
// alike in every question and in the Site API's answer. Pure.
function pg_explorer_page_mail_flows_first($names)
{
    return array('count' => count($names), 'names' => array_slice(array_values($names), 0, 5));
}

// What the question before a page is moved to the Recycle Bin or deleted
// adds: the flows that send it. From the bin it is still sent, so their
// e-mail ends with the page itself. $many: the question is about several
// pages, 'bin' for all those in the Recycle Bin. Pure but for lang().
function pg_explorer_page_mail_flows_text($names, $many)
{
    if (!$names) {
        return '';
    }

    $first = pg_explorer_page_mail_flows_first($names);
    $more = $first['count'] - count($first['names']);
    $list = implode(', ', $first['names']) . (($more > 0) ? ' ' . lang(array('string' => 'and {var:1} more', 'vars' => array($more))) : '');

    if ($many === 'bin') {
        return lang(array('string' => 'Live flows send pages in the Recycle Bin as an e-mail: {var:1}. Once the bin is emptied, those e-mails are no longer sent.', 'vars' => array($list)));
    }

    return $many
        ? lang(array('string' => 'Live flows send selected pages as an e-mail: {var:1}. Once such a page is deleted for good, that e-mail is no longer sent.', 'vars' => array($list)))
        : lang(array('string' => 'Live flows send this page as an e-mail: {var:1}. Once it is deleted for good, that e-mail is no longer sent.', 'vars' => array($list)));
}

// "Can I delete, move or rename this page?" Menus, short links and settings
// keep the page by id, so deleting it leaves them pointing nowhere; content
// keeps its address, so renaming or moving it under another name breaks
// those links. On demand only: the content scan walks text columns without
// an index.
function pg_explorer_handle_page_usage($type, $request, $user, $folders_that_user_has_access_to)
{
    $usage_page = db_item(
        "SELECT page_id, page_name, page_folder
        FROM page
        WHERE page_id = '" . (int) (isset($request['page_id']) ? $request['page_id'] : 0) . "'");

    if (!$usage_page) {
        respond(array('status' => 'error', 'message' => lang('Page not found.')));
    }

    if (pg_explorer_folder_visible(pg_page_judged_folder($usage_page['page_id'], $usage_page['page_folder']), $folders_that_user_has_access_to) == false) {
        log_activity(lang('access denied to page usage because user does not have access to page'), $_SESSION['sessionusername']);
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    $usage_page_id = (int) $usage_page['page_id'];
    $usage_name = pg_explorer_usage_search_name($usage_page['page_name'], $usage_page_id);
    $usage_site = pg_explorer_page_link_site();
    $usage_groups = array();
    $usage_total = 0;
    $usage_cap = 40;
    $usage_window = 200;
    $usage_max_rows = 5000;
    $usage_truncated = false;
    $usage_role = (int) $user['role'];
    $usage_commerce = defined('USER_MANAGE_ECOMMERCE') && USER_MANAGE_ECOMMERCE;

    // Columns are asked for: several arrived with later upgrades.
    $usage_column_cache = array();

    $usage_columns = function ($table, $wanted = null) use (&$usage_column_cache) {

        if (!isset($usage_column_cache[$table])) {
            $have = array();

            foreach ((array) db_items("SHOW COLUMNS FROM " . $table) as $row) {
                $have[] = (string) $row['Field'];
            }

            $usage_column_cache[$table] = $have;
        }

        return ($wanted === null) ? $usage_column_cache[$table] : array_values(array_intersect($wanted, $usage_column_cache[$table]));
    };

    // The columns of a table that may name the page: the texts, one list
    // with a file's, the texts that keep its id, and the ids.
    $usage_text_columns = array_merge_recursive(pg_explorer_file_usage_text_columns(), pg_explorer_page_usage_text_columns());
    $usage_json_columns = pg_explorer_page_usage_json_columns();
    $usage_id_columns = pg_explorer_page_usage_id_columns();

    $usage_ids = function ($table) use ($usage_columns, $usage_id_columns) {
        return array_values(array_unique(array_merge(pg_explorer_page_usage_pointer_columns($usage_columns($table)), $usage_columns($table, $usage_id_columns[$table] ?? array()))));
    };

    $usage_folder_answers = array();

    $usage_folder_editable = function ($folder_id) use (&$usage_folder_answers) {
        $folder_id = (int) $folder_id;

        if (!isset($usage_folder_answers[$folder_id])) {
            $usage_folder_answers[$folder_id] = (bool) check_edit_access($folder_id);
        }

        return $usage_folder_answers[$folder_id];
    };

    $usage_open = function ($screen, $allowed) use ($usage_role) {
        return pg_explorer_file_usage_screen_open($screen, $usage_role, $allowed);
    };

    // A kind of record found in two places (a page by its settings' id and
    // by their text) is one group, each record once: an item another source
    // already listed is not added again.
    $usage_add = function ($label, $taken) use (&$usage_groups, &$usage_total, &$usage_truncated) {

        if ($taken['items']) {
            $at = null;

            foreach ($usage_groups as $index => $group) {
                if ($group['label'] === $label) {
                    $at = $index;
                    break;
                }
            }

            if ($at === null) {
                $usage_groups[] = array('label' => $label, 'items' => array());
                $at = count($usage_groups) - 1;
            }

            foreach ($taken['items'] as $taken_item) {
                if (!in_array($taken_item, $usage_groups[$at]['items'], true)) {
                    $usage_groups[$at]['items'][] = $taken_item;
                    $usage_total++;
                }
            }
        }

        if ($taken['truncated']) {
            $usage_truncated = true;
        }
    };

    $usage_page_item = function ($row) use ($usage_folder_editable) {
        return array(
            'name' => (string) $row['page_name'],
            'note' => pg_explorer_page_type_name($row['page_type']),
            'url' => $usage_folder_editable($row['page_folder']) ? ('edit_page.php?id=' . (int) $row['page_id']) : '');
    };

    // One table, every way it may name the page asked in one pass. LIKE and
    // the ids narrow the rows, the address test drops "/about-us" for
    // "/about". Each window starts after the last row's key rather than at
    // an offset, so no window reads the rows before it again. $more adds a
    // condition of the table's own: 'select', 'where' and 'keep'.
    $usage_scan = function ($table, $from, $select, $key, $item, $more = array()) use ($usage_columns, $usage_ids, $usage_text_columns, $usage_json_columns, $usage_name, $usage_page_id, $usage_site, $usage_cap, $usage_window, $usage_max_rows) {
        $texts = $usage_columns($table, $usage_text_columns[$table] ?? array());
        $json_keys = array_intersect_key($usage_json_columns[$table] ?? array(), array_flip($usage_columns($table)));
        $jsons = array_keys($json_keys);
        $ids = $usage_ids($table);
        $where = array();
        $qualified = function ($columns) use ($table) {
            return array_map(function ($column) use ($table) {
                return $table . '.' . $column;
            }, $columns);
        };

        foreach ($qualified($ids) as $column) {
            $where[] = $column . " = '" . $usage_page_id . "'";
        }

        if ($jsons) {
            $where[] = pg_explorer_page_usage_json_where($table, $json_keys, $usage_page_id);
        }

        if ($texts) {
            $where[] = pg_explorer_page_link_where($qualified($texts), $usage_name);
        }

        if (isset($more['where'])) {
            $where[] = $more['where'];
        }

        if (!$where) {
            return array('items' => array(), 'truncated' => false);
        }

        // Aliased, as a joined name may be spelled like one of them.
        $read = array($select, $table . '.' . $key . ' AS usage_key');

        foreach (array('id' => $ids, 'json' => $jsons, 'text' => $texts) as $kind => $columns) {
            foreach ($columns as $column) {
                $read[] = $table . '.' . $column . ' AS usage_' . $kind . '_' . $column;
            }
        }

        if (isset($more['select'])) {
            $read[] = $more['select'];
        }

        $last = 0;

        return pg_explorer_page_usage_take_paged(
            function ($offset, $limit) use (&$last, $read, $from, $where, $table, $key) {
                $rows = db_items(
                    "SELECT " . implode(', ', $read) . "
                    FROM " . $from . "
                    WHERE (" . $table . "." . $key . " > '" . (int) $last . "') AND (" . implode(' OR ', $where) . ")
                    ORDER BY " . $table . "." . $key . "
                    LIMIT " . (int) $limit);
                $rows = is_array($rows) ? $rows : array();
                $last = $rows ? (int) $rows[count($rows) - 1]['usage_key'] : $last;

                return $rows;
            },
            function ($row) use ($ids, $jsons, $texts, $more, $usage_page_id, $usage_name, $usage_site) {
                foreach ($ids as $column) {
                    if ((int) $row['usage_id_' . $column] === $usage_page_id) {
                        return true;
                    }
                }

                foreach ($jsons as $column) {
                    if (pg_explorer_page_usage_json_found($row['usage_json_' . $column], $usage_page_id)) {
                        return true;
                    }
                }

                foreach ($texts as $column) {
                    // A page's own address as its canonical one is no use of it.
                    if (($column === 'canonical_url') && ((int) $row['usage_key'] === $usage_page_id)) {
                        continue;
                    }

                    if (pg_explorer_page_link_found($row['usage_text_' . $column], $usage_name, $usage_site)) {
                        return true;
                    }
                }

                return isset($more['keep']) && $more['keep']($row);
            },
            $item,
            $usage_cap,
            $usage_window,
            $usage_max_rows);
    };

    // What a table keeps beside its texts and ids.
    $usage_name_sql = e($usage_name);
    $usage_more = array(
        // An address stored without its start (pg_menu_item_url_whole()).
        'menu_items' => array(
            'select' => 'menu_items.link_url',
            'where' => "menu_items.link_url LIKE '" . e(escape_like($usage_name)) . "%'",
            'keep' => function ($row) use ($usage_name, $usage_site) {
                return pg_explorer_page_link_found(pg_menu_item_url_whole($row['link_url'], PATH), $usage_name, $usage_site);
            }),
        // The pages a dialog opens on, by a part of their name: the whole
        // name is this page.
        'auto_dialogs' => array(
            'select' => 'auto_dialogs.page',
            'where' => "auto_dialogs.page = '" . $usage_name_sql . "'",
            'keep' => function ($row) use ($usage_name) {
                return pg_rename_same_page_name($row['page'], $usage_name);
            }),
        // The widgets that keep a page by its name.
        'shared_components' => array(
            'where' => "shared_components.system_region_config LIKE '%" . e(escape_like('_page')) . "%" . e(escape_like($usage_name)) . "%'",
            'keep' => function ($row) use ($usage_name) {
                return pg_rename_widget_settings($row['usage_json_system_region_config'], $usage_name, $usage_name . '-') !== null;
            }),
        // The form a profile waits for.
        'email_campaign_profiles' => array(
            'select' => 'email_campaign_profiles.action, email_campaign_profiles.action_item_id',
            'where' => "(email_campaign_profiles.action = 'custom_form_submitted' AND email_campaign_profiles.action_item_id = '" . $usage_page_id . "')",
            'keep' => function ($row) use ($usage_page_id) {
                return ($row['action'] === 'custom_form_submitted') && ((int) $row['action_item_id'] === $usage_page_id);
            }));

    if (!$usage_columns('shared_components', array('system_region_config'))) {
        unset($usage_more['shared_components']);
    }

    $usage_keys = array('pregion' => 'pregion_id', 'cregion' => 'cregion_id', 'dregion' => 'dregion_id', 'page' => 'page_id', 'style' => 'style_id');

    foreach (pg_explorer_usage_text_sources($user, $usage_open, $usage_folder_editable) as $usage_table => $usage_source) {
        if (!$usage_columns($usage_table)) {
            continue;
        }

        // Unnamed columns of a joined table would read as either's.
        $usage_select = preg_replace('~(?<![\w.])(\w+)(?=,|$)~', $usage_table . '.$1', $usage_source['select']);
        $usage_select = str_replace(' AS ' . $usage_table . '.', ' AS ', $usage_select);

        $usage_add($usage_source['label'], $usage_scan(
            $usage_table,
            $usage_source['from'],
            $usage_select,
            $usage_keys[$usage_table] ?? 'id',
            ($usage_table === 'page') ? $usage_page_item : $usage_source['item'],
            $usage_more[$usage_table] ?? array()));
    }

    // Short links whose destination is this page (a page, a catalog or a
    // catalog detail page keep it in page_id), or its typed address. Only the
    // column of the destination a link has now is read.
    if (count($usage_columns('short_links', array('destination_type', 'page_id', 'url'))) == 3) {
        $usage_add(lang('Short Links'), pg_explorer_page_usage_take(
            db_items(
                "SELECT id, name, destination_type, url
                FROM short_links
                WHERE (destination_type IN ('page', 'product_group', 'product') AND page_id = '" . $usage_page_id . "')
                OR (destination_type = 'url' AND (" . pg_explorer_page_link_where(array('url'), $usage_name) . "))
                ORDER BY name
                LIMIT " . $usage_max_rows),
            function ($row) use ($usage_name, $usage_site) {
                return ($row['destination_type'] !== 'url') || pg_explorer_page_link_found($row['url'], $usage_name, $usage_site);
            },
            function ($row) use ($usage_role) {
                return array(
                    'name' => ((string) $row['name'] !== '') ? ('/' . $row['name']) : ('#' . (int) $row['id']),
                    'note' => '',
                    'url' => ($usage_role <= 2) ? ('edit_short_link.php?id=' . (int) $row['id']) : '');
            },
            $usage_cap));
    }

    // Pages whose settings send visitors or e-mails to this page (a form's
    // next or confirmation page, a cart's next page, a catalog's detail
    // page) or link to it in a text. They live on one table per page type
    // ("<type>_pages", keyed by page_id); every "<something>_page_id" column
    // is asked, so a column a later upgrade adds is asked too.
    $usage_setting_tables = pg_explorer_file_usage_page_setting_tables();

    foreach ((array) db_items("SHOW TABLES") as $usage_row) {
        $usage_table = (string) reset($usage_row);

        if (preg_match('/^[a-z0-9_]+_pages$/', $usage_table)) {
            $usage_setting_tables[] = $usage_table;
        }
    }

    $usage_setting_rows = array();

    foreach (array_unique($usage_setting_tables) as $usage_table) {
        if (!in_array('page_id', $usage_columns($usage_table), true)) {
            continue;
        }

        $usage_taken = $usage_scan(
            $usage_table,
            $usage_table . ' INNER JOIN page ON page.page_id = ' . $usage_table . '.page_id',
            'page.page_id, page.page_name, page.page_folder, page.page_type',
            'page_id',
            function ($row) {
                return $row;
            });
        $usage_truncated = $usage_truncated || $usage_taken['truncated'];

        foreach ($usage_taken['items'] as $usage_row) {
            $usage_setting_rows[(int) $usage_row['page_id']] = $usage_row;
        }
    }

    // A form view directory lists its form list views in a table of its own.
    if ($usage_ids('form_view_directories_form_list_views_xref')) {
        foreach ((array) db_items(
            "SELECT DISTINCT page.page_id, page.page_name, page.page_folder, page.page_type
            FROM form_view_directories_form_list_views_xref
            INNER JOIN page ON page.page_id = form_view_directories_form_list_views_xref.form_view_directory_page_id
            WHERE form_view_directories_form_list_views_xref.form_list_view_page_id = '" . $usage_page_id . "'
            LIMIT " . $usage_window) as $usage_row) {
            $usage_setting_rows[(int) $usage_row['page_id']] = $usage_row;
        }
    }

    $usage_setting_rows = pg_geo_sort_by_label($usage_setting_rows, 'page_name');
    $usage_all = function () {
        return true;
    };

    $usage_add(lang('Page Settings'), pg_explorer_page_usage_take($usage_setting_rows, $usage_all, $usage_page_item, $usage_cap));

    // Records of other kinds that choose the page by id: the tables asked
    // for, the label, the query and the screen, linked by its own rule.
    $usage_forms = !empty($user['manage_forms']);
    $usage_records = array(
        array(array('course', 'course_lesson'), lang('Courses'),
            "SELECT DISTINCT course.id, course.name
            FROM course
            LEFT JOIN course_lesson ON course_lesson.course_id = course.id
            WHERE course.classroom_page_id = '" . $usage_page_id . "' OR course_lesson.page_id = '" . $usage_page_id . "' OR course_lesson.quiz_page_id = '" . $usage_page_id . "'
            ORDER BY course.name",
            'edit_course.php?id=',
            function () use ($usage_open) {
                return $usage_open('manager', false);
            }),
        array(array('application_programs'), lang('Application programmes'),
            "SELECT id, name FROM application_programs WHERE page_id = '" . $usage_page_id . "' ORDER BY name",
            'edit_application_program.php?id=',
            function () use ($usage_role, $usage_forms, $usage_folder_editable, $usage_page) {
                return ($usage_role < 3) || ($usage_forms && $usage_folder_editable($usage_page['page_folder']));
            }),
        array(array('volunteer_programmes'), lang('Volunteering'),
            "SELECT id, name, coordinators FROM volunteer_programmes WHERE page_id = '" . $usage_page_id . "' ORDER BY name",
            'edit_volunteer_programme.php?id=',
            function ($row) use ($user) {
                return pg_volunteer_user_sees(array('coordinators' => json_decode((string) $row['coordinators'], true)), $user);
            }),
        // The page tried, a draft tried against it, the page a goal names.
        array(array('experiments', 'experiment_variants'), lang('Experiments'),
            "SELECT experiments.id, experiments.name, page.page_folder
            FROM experiments
            LEFT JOIN page ON page.page_id = experiments.page_id
            WHERE experiments.page_id = '" . $usage_page_id . "'
            OR (experiments.goal_kind IN ('form', 'page') AND experiments.goal_target = '" . $usage_page_id . "')
            OR experiments.id IN (SELECT experiment_id FROM experiment_variants WHERE draft_page_id = '" . $usage_page_id . "')
            ORDER BY experiments.name",
            'experiments.php?id=',
            function ($row) use ($usage_open, $usage_folder_editable) {
                return $usage_open('designer', false) && $usage_folder_editable($row['page_folder']);
            }));

    foreach ($usage_records as $usage_record) {
        list($usage_tables, $usage_label, $usage_sql, $usage_url, $usage_may_open) = $usage_record;

        foreach ($usage_tables as $usage_table) {
            if (count($usage_columns($usage_table, $usage_id_columns[$usage_table])) < count($usage_id_columns[$usage_table])) {
                continue 2;
            }
        }

        $usage_add($usage_label, pg_explorer_page_usage_take(
            db_items($usage_sql . " LIMIT " . $usage_window),
            $usage_all,
            function ($row) use ($usage_url, $usage_may_open) {
                return array(
                    'name' => ((string) $row['name'] !== '') ? (string) $row['name'] : ('#' . (int) $row['id']),
                    'note' => '',
                    'url' => $usage_may_open($row) ? ($usage_url . (int) $row['id']) : '');
            },
            $usage_cap));
    }

    // A contact group filled by who sent the page's form.
    if ($usage_columns('contact_groups', array('rules'))) {
        $usage_add(lang('Contact Groups'), pg_explorer_page_usage_take(
            db_items("SELECT id, name, rules FROM contact_groups WHERE rules LIKE '%" . e(escape_like('"submitted_form"')) . "%' ORDER BY name LIMIT " . $usage_max_rows),
            function ($row) use ($usage_page_id) {
                return pg_explorer_page_usage_rule_found($row['rules'], $usage_page_id);
            },
            function ($row) use ($usage_open) {
                return array('name' => (string) $row['name'], 'note' => '', 'url' => $usage_open('manager', false) ? ('edit_contact_group.php?id=' . (int) $row['id']) : '');
            },
            $usage_cap));
    }

    // The people who start on the page. A person is no content: only those
    // whose Edit User screen admits the viewer are listed or counted, as a
    // file's search does with contacts.
    if (($usage_role < 3) && $usage_ids('user')) {
        $usage_add(lang('Users'), pg_explorer_page_usage_take(
            db_items(
                "SELECT user_id, user_username
                FROM user
                WHERE user_home = '" . $usage_page_id . "'" . (($usage_role > 0) ? " AND user_role > '" . $usage_role . "'" : '') . "
                ORDER BY user_username
                LIMIT " . $usage_window),
            $usage_all,
            function ($row) {
                return array('name' => (string) $row['user_username'], 'note' => '', 'url' => 'edit_user.php?id=' . (int) $row['user_id']);
            },
            $usage_cap));
    }

    // A translated text carries the links of its source text, which is
    // searched; a link the translator chose is found here, one line a
    // language.
    if ($usage_columns('translations', array('text')) && $usage_columns('translation_strings', array('source_text'))) {
        $usage_languages = array();
        $usage_last = 0;
        $usage_read = 0;

        do {
            $usage_rows = (array) db_items(
                "SELECT translations.id, translations.language, translations.text, translation_strings.source_text
                FROM translations
                INNER JOIN translation_strings ON translation_strings.id = translations.string_id
                WHERE translations.id > '" . $usage_last . "' AND (" . pg_explorer_page_link_where(array('translations.text'), $usage_name) . ")
                ORDER BY translations.id
                LIMIT " . $usage_window);

            foreach ($usage_rows as $usage_row) {
                $usage_last = (int) $usage_row['id'];

                if (!isset($usage_languages[$usage_row['language']])
                    && pg_explorer_page_link_found($usage_row['text'], $usage_name, $usage_site)
                    && !pg_explorer_page_link_found($usage_row['source_text'], $usage_name, $usage_site)) {
                    $usage_languages[$usage_row['language']] = array(
                        'name' => (string) $usage_row['language'],
                        'note' => '',
                        'url' => $usage_open('manager', false) ? ('translations.php?language=' . rawurlencode((string) $usage_row['language'])) : '');
                }
            }

            $usage_read += count($usage_rows);
        } while ((count($usage_rows) == $usage_window) && ($usage_read < $usage_max_rows));

        ksort($usage_languages);
        $usage_add(lang('Translations'), array('items' => array_values($usage_languages), 'truncated' => count($usage_rows) == $usage_window));
    }

    // The flows that wait for the page's form, read its records or link to
    // it. As a file's Workspace messages: only those the person reaches are
    // listed or counted.
    if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

        if (ws_enabled() && ws_flows_ready()) {
            $usage_viewer = ws_viewer($user);

            if ($usage_viewer['member']) {
                $usage_flow_texts = array('ws_flows.draft', 'ws_flow_versions.graph');

                $usage_add(lang('Flows'), pg_explorer_page_usage_take(
                    db_items(
                        "SELECT ws_flows.id, ws_flows.owner_id, ws_flows.channel_id, ws_flows.name, ws_flows.status, ws_flows.draft, ws_flow_versions.graph
                        FROM ws_flows
                        LEFT JOIN ws_flow_versions ON ws_flow_versions.id = ws_flows.version_id
                        WHERE ws_flows.status <> 'binned'
                        AND (" . pg_explorer_page_usage_json_where('ws_flows', $usage_json_columns['ws_flows'], $usage_page_id) . "
                        OR " . pg_explorer_page_usage_json_where('ws_flow_versions', $usage_json_columns['ws_flow_versions'], $usage_page_id) . "
                        OR " . pg_explorer_page_link_where($usage_flow_texts, $usage_name) . ")
                        ORDER BY ws_flows.name
                        LIMIT " . $usage_window),
                    function ($row) use ($usage_viewer, $usage_page_id, $usage_name, $usage_site) {
                        foreach (array($row['draft'], $row['graph']) as $text) {
                            if (pg_explorer_page_usage_json_found($text, $usage_page_id) || pg_explorer_page_link_found($text, $usage_name, $usage_site)) {
                                return ws_flow_access($usage_viewer, $row) !== '';
                            }
                        }

                        return false;
                    },
                    function ($row) {
                        return array('name' => (string) $row['name'], 'note' => '', 'url' => 'workspace_flows.php?flow=' . (int) $row['id']);
                    },
                    $usage_cap));
            }
        }
    }

    // Site settings that choose the page.
    $usage_setting_labels = array(
        'ecommerce_retrieve_order_next_page_id' => lang('Reorder/Retrieve Order Next Page'),
        'ecommerce_reward_program_email_page_id' => lang('Reward Program, Reward Points'),
        'ecommerce_kvkk_page_id' => lang('KVKK Notice Page'),
        'membership_expiration_warning_email_page_id' => lang('Send Expiration Warning E-mail to Members'));

    $usage_setting_columns = $usage_columns('config', array_keys($usage_setting_labels));

    $usage_config = $usage_setting_columns ? db_item("SELECT " . implode(', ', $usage_setting_columns) . " FROM config LIMIT 1") : null;
    $usage_setting_hits = $usage_config ? pg_explorer_page_usage_setting_hits($usage_config, $usage_setting_labels, $usage_page_id) : array();

    // The settings that hold a text or an address, the same as a file's.
    $usage_setting_texts = array();
    $usage_text_labels = pg_explorer_usage_setting_labels();
    $usage_setting_columns = $usage_columns('config', $usage_text_columns['config']);
    $usage_config = $usage_setting_columns ? db_item("SELECT " . implode(', ', $usage_setting_columns) . " FROM config LIMIT 1") : null;

    foreach ($usage_config ? $usage_setting_columns : array() as $usage_column) {
        $usage_text = (string) $usage_config[$usage_column];

        // The cookie notice puts the site's folder before a path typed
        // without it.
        if ($usage_column === 'cookie_consent_policy_url') {
            $usage_text = pg_site_path_in_folder($usage_text, PATH);
        }

        $usage_setting_texts[] = array($usage_text_labels[$usage_column], $usage_text);
    }

    // The settings kept as rows of config_text: their texts, and the rows
    // that choose a page.
    if ($usage_columns('config_text', array('name', 'value'))) {
        $usage_text_labels = pg_explorer_usage_setting_text_labels();
        $usage_rows = array_column((array) db_items(
            "SELECT name, value FROM config_text
            WHERE name IN ('" . implode("', '", array_merge(array_keys($usage_text_labels), array('search_promoted', 'lead_score', 'blog_form_page_id'))) . "')"), 'value', 'name');

        foreach ($usage_text_labels as $usage_column => $usage_label) {
            $usage_setting_texts[] = array($usage_label, (string) ($usage_rows[$usage_column] ?? ''));
        }

        if (pg_rename_promoted_results($usage_rows['search_promoted'] ?? '', $usage_name, $usage_name . '-') !== null) {
            $usage_setting_hits[] = array('name' => lang('Promoted Results'), 'note' => '', 'url' => '');
        }

        $usage_lead = json_decode((string) ($usage_rows['lead_score'] ?? ''), true);

        foreach (array('pricing_pages' => lang('Pricing pages'), 'contact_pages' => lang('Contact pages')) as $usage_column => $usage_label) {
            if (is_array($usage_lead) && in_array($usage_page_id, array_map('intval', (array) ($usage_lead[$usage_column] ?? array())), true)) {
                $usage_setting_hits[] = array('name' => $usage_label, 'note' => '', 'url' => '');
            }
        }

        if ((int) ($usage_rows['blog_form_page_id'] ?? 0) === $usage_page_id) {
            $usage_setting_hits[] = array('name' => lang('New Post'), 'note' => '', 'url' => '');
        }
    }

    foreach ($usage_setting_texts as $usage_text) {
        if (pg_explorer_page_link_found($usage_text[1], $usage_name, $usage_site)) {
            $usage_setting_hits[] = array('name' => $usage_text[0], 'note' => '', 'url' => '');
        }
    }

    $usage_add(lang('Settings'), array('items' => $usage_setting_hits, 'truncated' => false));

    respond(array(
        'status' => 'success',
        'request' => $type,
        'page' => $usage_name,
        'total' => $usage_total,
        'truncated' => $usage_truncated,
        'groups' => $usage_groups));
}
