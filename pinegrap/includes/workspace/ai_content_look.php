<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the look before a new article is written: what the site
 * already says on its subject (includes/fn/site_content.php), told to the
 * assistant that is about to write it. In a window a person asks in, the
 * first try is held and the article that is there is named; it is written
 * when the person says so. Where nobody can be asked, or a caller of the API
 * writes a draft, nothing is held: the article is named beside what was
 * written.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** What to do about an article that is there, for the assistant. */
define('WS_CONTENT_LOOK_TOLD', 'The site already has an article on this subject. Offer to renew that one, or tell the person that both would exist, naming it with its address.');

/**
 * The articles of the site on the subject of a post about to be written.
 *
 * @param mixed   $values field name => value
 * @param array[] $fields the home's fields
 * @return array[] title, url, language; none when there is no such article
 */
function ws_content_look_post($values, $fields)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_content.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');

    $title = ws_ai_posts_title($values, $fields);
    $texts = array_filter((array) $values, function ($value) use ($title) {
        return is_string($value) && (trim($value) !== $title);
    });
    $text = html_entity_decode(strip_tags(str_replace('<', ' <', implode(' ', $texts))), ENT_QUOTES, 'UTF-8');

    return array_map(function ($row) {
        return array_intersect_key($row, array('title' => 1, 'url' => 1, 'language' => 1));
    }, ($title === '') ? array() : pg_site_content_look($title, $text, time()));
}

/**
 * ws_content_look_post() for a home by its id: a form's title is the field
 * with that role, a folder of article pages (below 0) has no fields.
 *
 * @param int   $home
 * @param mixed $values
 * @return array[]
 */
function ws_content_look_home($home, $values)
{
    if ($home <= 0) {
        return ws_content_look_post($values, array());
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
    ws_report_ai_api_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');

    return ws_content_look_post($values, api_form_fields_present($home));
}

/**
 * ws_ai_tools()'s maker with what the look adds to the post tools: the
 * subject find_post_homes looks for, and the person's word for draft_post.
 *
 * @param callable $tool
 * @return callable
 */
function ws_content_look_tool($tool)
{
    return function ($name, $description, $properties, $required) use ($tool) {
        $added = array(
            'find_post_homes' => array('about' => array('type' => 'string', 'description' => 'The subject of the post to write: what the site already has on it comes as already. Renew that one instead of writing a second.')),
            'draft_post'      => array('anyway' => array('type' => 'boolean', 'description' => 'Only when the person said to write it although the site has an article on the subject.')),
        );

        return call_user_func($tool, $name, $description, $properties + ($added[$name] ?? array()), $required);
    };
}

/**
 * Runs a post tool (ws_ai_posts_tool_run()) with the look before it: a
 * second article on a subject is not written until the person says so, and
 * the one that is there is named beside whatever is.
 *
 * @param array      $row
 * @param array      $state by reference: content_look_near, for the draft's card
 * @param string     $name
 * @param array      $args
 * @param array|null $asker
 * @return array
 */
function ws_content_look_tool_run($row, &$state, $name, $args, $asker)
{
    $near = array();

    if (ws_ai_posts_offered($row, $asker) || ($name === 'find_post_homes')) {
        if (($name === 'find_post_homes') && is_string($args['about'] ?? null)) {
            $near = ws_content_look_post(array('title' => trim(mb_substr($args['about'], 0, 200))), array());
        } elseif (($name === 'draft_post') && is_array($args['values'] ?? null)) {
            $near = ws_content_look_home((int) (is_scalar($args['home'] ?? null) ? $args['home'] : 0), $args['values']);
            $held = ws_content_look_hold($state, $near, ($args['anyway'] ?? false) === true);

            if ($held) {
                return $held;
            }
        }
    }

    $state['content_look_near'] = $near;
    $told = ws_ai_posts_tool_run($row, $state, $name, $args, $asker);

    return ($near && empty($told['error'])) ? array('already' => $near, 'already_note' => WS_CONTENT_LOOK_TOLD) + $told : $told;
}

/**
 * What a call that would write a second article on a subject is answered in
 * a window, empty where it may write. The person's own word lets it through,
 * and so does a request that the site's content rules held already: one
 * request is stopped once (content_rules_at, content_rules.php). Pure.
 *
 * @param array   $state  the conversation
 * @param array[] $near   ws_content_look_post()
 * @param bool    $anyway the person said to write it all the same
 * @return array empty, or error and already
 */
function ws_content_look_hold($state, $near, $anyway)
{
    if (!$near || $anyway || ((int) ($state['content_rules_at'] ?? -1) >= 0)) {
        return array();
    }

    return array(
        'error'   => 'Not written. ' . WS_CONTENT_LOOK_TOLD . ' Only when the person says to write it all the same, in this request too, call again with anyway true.',
        'already' => $near,
    );
}
