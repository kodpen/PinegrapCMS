<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the site looks at by code before an article of the Site
 * keeper goes on the site: nothing in it runs, asks a visitor for something or
 * brings another site's page in; its links lead to what a visitor finds; and
 * no other article on its subject came meanwhile. What a run may claim and
 * link to is judged as it writes (site_keeper_proof.php).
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
 * What in a text runs, asks a visitor for something or brings another page in:
 * a script, a form or a field of one, an embedded page or player, a style, a
 * handler on any tag, an address that is a script. A drawing (svg) and a button
 * do nothing without one of these, so they are free. Pure.
 *
 * @param string $text
 * @return string[] each as it stands
 */
function ws_keeper_embeds_in($text)
{
    // A browser reads a tag's name after nothing but the bracket, and an
    // address with its entities and control characters taken away.
    preg_match_all('~<(?:script|style|iframe|frame|frameset|object|embed|applet|portal|form|input|select|textarea|base|meta|link|animate|animatemotion|animatetransform|set|foreignobject)(?=[\s/>]|$)[^>]*>?~i', (string) $text, $tags);
    preg_match_all('~<[a-z][^>]*?[\s/"\'](?:on[a-z]+|srcdoc|formaction)\s*=[^>]*>?~i', (string) $text, $handlers);
    $out = array_merge($tags[0], $handlers[0]);

    preg_match_all('~\b(?:href|src|action|data|poster|xlink:href)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))|\]\(\s*<?([^)\s>]+)~i', (string) $text, $links, PREG_SET_ORDER);

    foreach ($links as $link) {
        $address = (string) preg_replace('/[\x00-\x20]+/', '', html_entity_decode((string) end($link), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if (preg_match('~^(?:javascript|vbscript|data:(?!image/(?:png|jpe?g|gif|webp)[;,]))~i', $address)) {
            $out[] = $link[0];
        }
    }

    return array_values(array_unique($out));
}

/** The embeds of a text as keys, to know them again. Pure. */
function ws_keeper_embed_keys($text)
{
    return array_fill_keys(array_map('md5', ws_keeper_embeds_in($text)), 1);
}

/**
 * The first embed of a text that did not stand in the record before, '' for
 * none. Pure.
 *
 * @param string $text
 * @param array  $own ws_keeper_embed_keys() of the record's text as it was read
 * @return string
 */
function ws_keeper_embed_new($text, $own)
{
    foreach (ws_keeper_embeds_in($text) as $one) {
        if (!isset($own[md5($one)])) {
            return $one;
        }
    }

    return '';
}

/**
 * Why an article of the keeper's does not go on the site now, as it stands
 * stored. '' for a change that publishes none, and for a record the keeper
 * did not make: what people wrote is theirs.
 *
 * @param array $change ws_ai_changes row
 * @return string '' | embed | links | twin
 */
function ws_keeper_before_held($change)
{
    $id = (int) $change['record_id'];

    if (((string) $change['record_type'] !== 'form') || !in_array('complete', ws_assist_change_fields($change), true)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_own_draft.php');

    if (!ws_keeper_own_mark(ws_keeper_own_entries($id))) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_content_look.php');
    $text = implode("\n", (array) db_values("SELECT data FROM form_data WHERE form_id = '" . $id . "'"));

    if (ws_keeper_embeds_in($text)) {
        return 'embed';
    }

    if (ws_keeper_article_links_wrong($text, array())) {
        return 'links';
    }

    $record = ws_change_record('record_new', $id);

    return ws_content_look_home((int) ($record['page_id'] ?? 0), (array) ($record['__rn_answers'] ?? array())) ? 'twin' : '';
}
