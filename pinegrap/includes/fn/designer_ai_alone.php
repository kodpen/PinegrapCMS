<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the Page Design Studio's Assistant tab says where no saved page is
 * open: a page never saved, or a shared component opened on its own
 * (edit_system_style.php?component=), whose tab has no page and gets none
 * by saving. There the assistant works from a page that carries the
 * component, in a request for the whole design; one such page is linked.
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
 * The sentence for a tab without a saved page. Pure but for lang().
 *
 * @param bool $component a shared component is open on its own
 * @param bool $placed    a page the person may open carries it
 * @param bool $able      a ready assistant changes shared components:
 *                        Pinegrap AI or a model assistant; Claude proposes
 *                        for pages only
 * @return string
 */
function pg_design_ai_alone_sentence($component, $placed, $able)
{
    if (!$component) {
        return lang('Save the page once before asking an assistant to change it.');
    }

    if (!$able) {
        return lang('The Assistant does not work on a shared component opened alone; change it here yourself.');
    }

    return $placed
        ? lang('The Assistant does not work on a shared component opened alone; open a page that carries it and ask there with “Whole design” chosen.')
        : lang('The Assistant does not work on a shared component opened alone, and no page carries this one yet; place it on a page and ask there with “Whole design” chosen.');
}

/**
 * The first page of a component's usage where the Assistant works and the
 * person may open the Studio, or null.
 *
 * @param array[]  $usage one component's list of pg_shared_component_usage()
 * @param callable $opens page id => whether that page may be offered
 * @return array|null page_id, page_name, style_id, style_name, binned
 */
function pg_design_ai_alone_page($usage, $opens)
{
    foreach ((array) $usage as $place) {
        if (empty($place['binned']) && ((int) $place['page_id'] > 0) && ((int) $place['style_id'] > 0) && $opens((int) $place['page_id'])) {
            return $place;
        }
    }

    return null;
}

/**
 * What the tab answers where no saved page is open.
 *
 * @param array $user         validate_user()
 * @param int   $component_id the shared component open on its own, 0 for none
 * @return array problem (the sentence), page (null, or name and url)
 */
function pg_design_ai_alone($user, $component_id)
{
    $component_id = (int) $component_id;

    if (($component_id <= 0) || !pg_design_ai_component_target($component_id)) {
        return array('problem' => pg_design_ai_alone_sentence(false, false, false), 'page' => null);
    }

    $able = false;

    foreach (pg_design_ai_agents(false, $user) as $agent => $one) {
        $able = $able || (!empty($one['ready']) && pg_design_ai_in_steps($agent));
    }

    $place = null;

    if ($able) {
        require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
        $usage = pg_shared_component_usage(array($component_id));
        $place = pg_design_ai_alone_page($usage[$component_id] ?? array(), function ($page_id) use ($user) {
            return pg_designer_page_opens($page_id, $user) && pg_design_ai_page($page_id);
        });
    }

    return array(
        'problem' => pg_design_ai_alone_sentence(true, $place !== null, $able),
        'page'    => $place ? array(
            'name' => (string) $place['page_name'],
            'url'  => 'edit_system_style.php?id=' . (int) $place['style_id'] . '&page=' . (int) $place['page_id'],
        ) : null,
    );
}
