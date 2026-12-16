<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Assistant's recipes: the tool read_recipe, which gives one sub-topic
 * of the guide's designer topic (includes/fn/agent_guide_designer_recipes.php)
 * to the model, and the list the Studio's start shows under its link
 * "Recipes: how a good page is made". The text a model reads is the guide's,
 * the same an agent reads over guide_read, so the two never drift apart.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_designer_recipes.php');

/**
 * The recipes as the Studio's start lists them, in the guide's order: name
 * and the title in the person's language. A test holds these names to the
 * guide's (pg_agent_guide_designer_subtopics()).
 *
 * @return array list of array(name, title)
 */
function pg_design_ai_recipes()
{
    $titles = array(
        'hero'            => lang('A hero that sells'),
        'landing-page'    => lang('A landing page'),
        'shop-page'       => lang('A shop page'),
        'forms'           => lang('Forms people finish'),
        'type-and-colour' => lang('Type and colour'),
        'pictures'        => lang('Pictures that fit'),
        'bind-list'       => lang('A list bound to a collection'),
        'move-to-variables' => lang('Values moved to variables'),
    );
    $out = array();

    foreach (array_keys(pg_agent_guide_designer_subtopics()) as $name) {
        $out[] = array('name' => $name, 'title' => isset($titles[$name]) ? $titles[$name] : $name);
    }

    return $out;
}

/**
 * The tool read_recipe, in the chat API's function format: the names as an
 * enum, each with its English title in the description, so a request that
 * names a recipe by its title in any language finds it.
 *
 * @return array
 */
function pg_design_ai_recipe_tool()
{
    $names = array();
    $pairs = array();

    foreach (pg_agent_guide_designer_subtopics() as $name => $recipe) {
        $names[] = $name;
        $pairs[] = $name . ' (' . $recipe['title'] . ')';
    }

    return array('type' => 'function', 'function' => array(
        'name'        => 'read_recipe',
        'description' => 'Read a recipe: how a common job on a page is done well, how it is built, how it looks and what to check. Read the one that fits before that job, once a request: ' . implode(', ', $pairs) . '.',
        'parameters'  => array('type' => 'object', 'properties' => (object) array(
            'name' => array('type' => 'string', 'enum' => $names),
        ), 'required' => array('name')),
    ));
}

/**
 * What read_recipe answers: the recipe's name, title and text (Markdown, as
 * guide_read gives designer/<name>), or an error naming the recipes. A name
 * written with its topic (designer/hero) is read as hero.
 *
 * @param array $args name
 * @return array
 */
function pg_design_ai_recipe_read($args)
{
    $name = strtolower(trim((string) ($args['name'] ?? '')));
    $name = (strpos($name, 'designer/') === 0) ? substr($name, 9) : $name;
    $recipes = pg_agent_guide_designer_subtopics();

    if (!isset($recipes[$name])) {
        return array('error' => 'There is no recipe ' . ($name === '' ? 'without a name' : '"' . $name . '"') . '; the recipes are ' . implode(', ', array_keys($recipes)) . '.');
    }

    $text = pg_agent_guide_topic_text(pg_agent_guide_registry(), 'designer/' . $name, pg_agent_guide_modules_on());

    if (!is_string($text)) {
        return array('error' => 'The recipe ' . $name . ' could not be read.');
    }

    return array('recipe' => $name, 'title' => $recipes[$name]['title'], 'text' => $text);
}

/**
 * The title of a recipe in the person's language, for its line on the
 * work's list; the name itself for one that is no longer a recipe.
 *
 * @param string $name
 * @return string
 */
function pg_design_ai_recipe_title($name)
{
    foreach (pg_design_ai_recipes() as $recipe) {
        if ($recipe['name'] === (string) $name) {
            return $recipe['title'];
        }
    }

    return (string) $name;
}
