<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page that stands for a design: its card on the Page Design Studio home
 * shows it, and the editor opens on it when no page is named. Loaded by
 * those two (includes/designer_screen.php, edit_system_style.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_answer.php');

/**
 * The page types that show nothing at their own address: they need a record,
 * a cart, a step before them or a signed-in visitor.
 *
 * @return array  page type => true
 */
function pg_design_dependent_page_types()
{
    return array_fill_keys(array('form item view', 'custom form confirmation', 'calendar event view', 'catalog detail',
        'shipping address and arrival', 'shipping method', 'billing information', 'order preview', 'order receipt', 'view order',
        'set password', 'change password', 'logout', 'error', 'my account', 'my account profile', 'email preferences', 'update address book',
        'membership confirmation', 'registration confirmation', 'affiliate sign up confirmation', 'affiliate welcome'), true);
}

/**
 * The front page among a design's pages: the site's home page when the
 * design draws it, else the first standard page every visitor may open, else
 * the first page of another type that shows itself, else the first page.
 *
 * Pure but for $access.
 *
 * @param array         $pages   rows with 'type', 'home', 'draft' and 'folder', in the design's order
 * @param callable|null $access  folder id => its access type; null reads the folders, once a request
 * @return int|null  the row's key, null for no page
 */
function pg_design_front_page_key($pages, $access = null)
{
    if ($access === null) $access = 'pg_short_link_folder_access';
    $first = null;
    $other = null;
    $dependent = pg_design_dependent_page_types();
    foreach ($pages as $key => $p) {
        if (!empty($p['home'])) return $key;
        if ($first === null) $first = $key;
    }
    foreach ($pages as $key => $p) {
        $type = (string)($p['type'] ?? '');
        $standard = ($type === '' || $type === 'standard');
        if (!empty($p['draft']) || isset($dependent[$type]) || (!$standard && $other !== null)) continue;
        if (isset($p['folder']) && call_user_func($access, (int)$p['folder']) !== 'public') continue;
        if ($standard) return $key;
        $other = $key;
    }
    return ($other !== null) ? $other : $first;
}
