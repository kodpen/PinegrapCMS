<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The index of the shipped design templates the installer's Design step
 * reads (includes/design_templates/index.json): of each template what its
 * tile shows, the pages its preview can open and the starter layouts it asks
 * the editor's code for, without including the template's files. An included
 * file leaves its strings and closures in memory until the request ends, some
 * 50 MB for all of them on PHP 7.1 without OPcache, however little of a
 * template is kept.
 *
 * tools/build_design_index.php writes the file: one line a template, its
 * words in English (lang() translates them when they are read) beside a hash
 * of the files it was read from. A template changed or added since has no
 * line with its hash and is read from its own files.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

function pg_install_design_index_path()
{
    return PG_FUNCTIONS_DIR . '/includes/design_templates/index.json';
}

// The index's lines, template id => entry; empty without a readable index.
function pg_install_design_index()
{
    $path = pg_install_design_index_path();
    $index = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

    return is_array($index) ? $index : array();
}

// The hash of what a template is built from: its file and the parts in the
// folder of its name. Line endings do not count.
function pg_install_design_index_hash($file)
{
    $parts = glob(substr($file, 0, -4) . '/*.php');
    $hash = '';

    foreach (array_merge(array($file), $parts ? $parts : array()) as $part) {
        $hash .= basename($part) . ':' . md5(str_replace("\r", '', (string) file_get_contents($part))) . "\n";
    }

    return md5($hash);
}

// The entry of a whole template (_pg_tpl_builtin_load(), read in English on
// a site with the shop, so no page is missing). Pure but for its helpers.
function pg_install_design_index_entry($template, $hash)
{
    $entry = array('hash' => (string) $hash);

    foreach (array('name', 'version', 'framework', 'description', 'icon', 'thumb', 'look', 'looks', 'palette', 'palettes', 'highlights', 'order', 'requires') as $key) {
        if (isset($template[$key])) {
            $entry[$key] = $template[$key];
        }
    }

    $preview = pg_design_template_preview_pages($template);
    $entry['pages'] = array();

    foreach ($template['pages'] as $page) {
        $line = array('key' => (string) $page['key']);

        if (isset($page['requires'])) {
            $line['requires'] = $page['requires'];
        }

        if (isset($preview[$line['key']])) {
            $line['preview'] = true;
        }

        $entry['pages'][] = $line;
    }

    $entry['starter_kinds'] = pg_design_template_starter_kinds($template, true);

    return $entry;
}

// The template an entry stands for, as pg_install_ui_design_templates()
// lists it: enough for pg_design_template_summary(), its theme and pairs,
// its preview pages and its starter kinds. Its pages have no titles: the step
// counts them and opens them by key. null for one this site is not
// offered, as _pg_tpl_builtin_load() gives.
function pg_install_design_index_template($entry, $id)
{
    if (!_pg_tpl_requirement_met(isset($entry['requires']) ? $entry['requires'] : '')) {
        return null;
    }

    foreach (array('name', 'description') as $key) {
        if (isset($entry[$key])) {
            $entry[$key] = lang($entry[$key]);
        }
    }

    if (isset($entry['highlights'])) {
        $entry['highlights'] = array_map('lang', $entry['highlights']);
    }

    $entry['preview_pages'] = array();

    foreach ($entry['pages'] as $at => $page) {
        if (!empty($page['preview']) && _pg_tpl_requirement_met(isset($page['requires']) ? $page['requires'] : '')) {
            $entry['preview_pages'][$page['key']] = $page['key'];
        }

        unset($page['preview']);
        $entry['pages'][$at] = $page + array('tree' => array());
    }

    unset($entry['hash']);
    $entry['builtin'] = true;

    return _pg_tpl_normalize($entry, $id);
}

// What the Design step shows of a template, to compare one read from the
// index with one read from its files.
function pg_install_design_index_shown($template)
{
    $summary = pg_design_template_summary($template);
    $summary['pages'] = count($summary['pages']);

    return array(
        'summary' => $summary,
        'pairs' => pg_design_template_pairs($template),
        'preview_pages' => array_keys(pg_design_template_preview_pages($template)),
        'starter_kinds' => isset($template['starter_kinds']) ? $template['starter_kinds'] : pg_design_template_starter_kinds($template, true),
        'order' => isset($template['order']) ? (int) $template['order'] : 100,
    );
}
