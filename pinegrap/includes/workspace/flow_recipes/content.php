<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the ready setups of Flows quick setup listed under the area
 * "Content and campaigns" (ws_flow_quick_areas()). How one is written: flow_recipes.php.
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
 * @param WsFlowRecipeParts $make
 * @return array[] WsFlowRecipeParts::recipe()
 */
function ws_flow_recipes_content($make)
{
    return array(
        // Written in the site's own language, or as the newest posts of the
        // place are; which place is asked where the site has several.
        $make->recipe('weekly_post', lang('Have a blog post written every week'), 'bi-journal-plus', array('schedule'), array(
            array('kind' => 'write_post', 'config' => array('home' => 0, 'publish' => false, 'closes_in' => 24,
                'prompt' => lang('Write about something our readers often ask or a subject close to what we do. Choose one that none of our newest posts is about.'))),
            $make->tell(lang('A new post waits for you as a draft: {{node.step1.title}}') . "\n" . '{{node.step1.link}}'),
        ), lang('Writes on Mondays and saves the post as a draft. You publish it.'), array('config' => $make->weekly('09:00'))),
        $make->recipe('assist_page_titles', lang('Have page titles and descriptions proposed'), 'bi-search', array('schedule'), array(
            $make->assist(lang('Give the page a search title of at most 60 characters and a description of at most 160 where one is missing or too long, saying what the page is about. Change nothing else.'),
                array('proposes' => array('page_info'), 'source' => 'seo', 'record' => 'page', 'closes_in' => 72)),
            $make->tell(lang('Page titles and descriptions: {{node.step1.summary}}') . "\n" . '{{node.step1.error}}'),
        ), lang('Looks on Mondays at the pages whose search title or description is missing or too long.'), array('config' => $make->weekly('10:00'))),
    );
}
