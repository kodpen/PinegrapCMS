<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The upgrade's walk over the pages that hold a Messages element on the page
 * itself. Such a page was saved with the messages the editor's own session
 * had waiting, and shows them to every visitor; drawn again it keeps a
 * placeholder, which each request fills with its own visitor's messages.
 *
 * Only the upgrade needs it, so the step loads it, not functions.php.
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
 * Whether a page's own tree holds a Messages element. A widget or a shared
 * component stands in it as a reference and is drawn at each request, so
 * what it holds does not count.
 *
 * @return bool
 */
function pg_page_messages_in_tree($node)
{
    if (!is_array($node) || (($node['type'] ?? '') === 'shared_ref')) {
        return false;
    }

    if ((($node['type'] ?? '') === 'content') && (($node['props']['contentType'] ?? '') === 'messages')) {
        return true;
    }

    foreach ((array) ($node['children'] ?? array()) as $child) {
        if (pg_page_messages_in_tree($child)) {
            return true;
        }
    }

    return false;
}

/**
 * Draws those pages again, one at a time in id order, as a save without a
 * change would (pg_designer_redraw_page()). Data only, called by an upgrade
 * step (the install_* helpers are the upgrade runner's).
 *
 * The config_text row page_messages_redraw keeps the page reached and, at
 * the end, that all are done: a pass goes on where the one before it
 * stopped, and a second run draws nothing.
 */
function pg_page_messages_redraw_run()
{
    $nothing = 'Page Design Studio: no page holds the messages of its editor';

    if (!install_table_exists('page') || !install_column_exists('page', 'page_tree_json')
        || !install_column_exists('page', 'page_tree_code') || (install_place('page_messages_redraw') === 'done')) {
        install_skipped($nothing);
        return;
    }

    $place = json_decode(install_place('page_messages_redraw'), true);
    $last = (int) ($place['page'] ?? 0);
    $changed = (int) ($place['changed'] ?? 0);
    $failed = (array) ($place['failed'] ?? array());
    $since = install_pass_seconds();
    $body_classes = array();

    while (true) {
        $row = db_item("SELECT page_id, page_name, page_style, page_tree_json, page_tree_code
            FROM page
            WHERE (page_id > '" . $last . "') AND (page_tree_json LIKE '%\"messages\"%')
            ORDER BY page_id
            LIMIT 1");

        if (!$row) {
            break;
        }

        $last = (int) $row['page_id'];

        if (pg_page_messages_in_tree(json_decode((string) $row['page_tree_json'], true))) {
            try {
                if (pg_designer_redraw_page($row, $body_classes)) {
                    // Steps that run again at the version the site already had
                    // leave the page cache's key as it was, so a stored page
                    // would keep the old body.
                    if (($changed === 0) && function_exists('pg_page_cache_bump')) {
                        pg_page_cache_bump();
                    }

                    $changed++;
                }
            } catch (InstallQueryException $e) {
                throw $e;
            } catch (Throwable $e) {
                // One page that cannot be drawn does not hold up the update.
                install_log('page ' . $last . ' could not be drawn again: ' . $e->getMessage());

                $failed[] = (string) $row['page_name'];
            }
        }

        if (install_slice_spent($since)) {
            install_place_keep('page_messages_redraw', json_encode(array('page' => $last, 'changed' => $changed, 'failed' => $failed)));
            install_pause('Page Design Studio: the pages with a Messages element are being drawn again, up to page ' . $last . '.');
        }
    }

    install_place_keep('page_messages_redraw', 'done');

    if ($changed > 0) {
        install_note(lang(array('string' => 'Page Design Studio: a Messages element on a page now shows each visitor their own messages. Pages drawn again for it: {var:1}.', 'vars' => $changed)));
    }

    if ($failed) {
        install_note(lang(array('string' => 'Page Design Studio: these pages with a Messages element could not be drawn again: {var:1}. Open each one in Page Design Studio and save it.', 'vars' => implode(', ', $failed))), 'do');
    } elseif ($changed === 0) {
        install_skipped($nothing);
    }
}
