---
name: assistant-recipes
description: The recipes (SA12, #15257): six sub-topics of the guide's designer topic, read over guide_read and by the Assistant's read_recipe; the start's link lists them
module: designer_ai_recipe, agent_guide_designer_recipes
---

## What are the recipes?
- Six sub-topics of the guide's designer topic, each how a common page job is done well: `designer/hero`, `designer/landing-page`, `designer/shop-page`, `designer/forms`, `designer/type-and-colour`, `designer/pictures`.
- Text in `includes/fn/agent_guide_designer_recipes.php`: `pg_agent_guide_designer_subtopics()` (name => title, when, builder), one builder each returning sections as a topic's builder does. Loaded by `agent_guide_designer.php`.
- Each builder is marked `/* @pg-site-output */`: the recipes name the site's Bootstrap 5.3 classes, which `check_bs6.php` and `check_look.php` would read as panel markup.
- Largest at SA12: hero 2,044 bytes; each is held to the topic limit (4,096) by `tests/agent_guide_recipes_test.php`.

## How does the guide engine give a sub-topic?
- A topic's file may declare `pg_agent_guide_<id>_subtopics()`; `pg_agent_guide_subtopics()` keys them `<id>/<name>`. `pg_agent_guide_sections()`, `pg_agent_guide_about()` (title, when) and `pg_agent_guide_topic_text()` take either id.
- A sub-topic is open to whoever its topic is listed to (`pg_agent_guide_answer()`); `topics` in the answer stays the topics alone.
- An id is `[a-z][a-z_]{0,31}` with an optional `/[a-z][a-z-]{0,31}` (`pg_agent_guide_id_valid()`): the panel's `agent_guide.php?topic=`, and the MCP template `pinegrap://guide/{topic}` (`pg_mcp_resource_variable_pattern('topic')`). The route's `topic` stays at 32 characters.

## Where are they named?
- The topic list: a line `  - designer/<name>: <title>.` under designer (1,062 bytes with all eight topics at SA12, limit 1,536).
- The start's `next` section names all six; the designer topic's worked lists end "Recipes: designer/<name> topics, listed by guide_read." To make room the designer topic's own lines were shortened (4,089 bytes at SA12); the lines it shares with the assistant's prompt were not touched.

## What does read_recipe do?
- A page tool of every request (`pg_design_ai_tool_names()`), so `includes/workspace/ai.php` routes it through the designer: `name` an enum of the six names; its description pairs each with its English title.
- `pg_design_ai_recipe_read()` (`includes/fn/designer_ai_recipe.php`) answers recipe, title and the guide's own text for `designer/<name>`; `designer/hero` is read as hero; an unknown name is an error naming the six.
- Its answer counts as Recipes in Context (`pg_design_ai_context_tool_kind()` matches `recipe`). Its work line is kind `recipe`: "Read the recipe “<title>”" in the person's language (`pg_design_ai_recipe_title()`).

## What does the start show?
- Under the start's rows the link "Recipes: how a good page is made" (`drawRecipes()`, `designer_ai.js`; class `.sd-ai-recipes-link`, board A's `.lnk`). Opened, the six as start rows (`.sd-ai-qa`); one writes "Follow the recipe “<title>” on this page." into the box.
- The list is `recipes` of the editor config (`pg_design_ai_recipes()`: name, translated title), held to the guide's names by the test.

Related: docs/memory/api/agent-guide-engine.md, docs/memory/api/agent-guide-designer.md, docs/memory/designer/designer-assistant-tab.md
