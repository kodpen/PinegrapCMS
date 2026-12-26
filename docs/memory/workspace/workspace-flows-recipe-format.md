---
name: workspace-flows-recipe-format
description: How a ready setup (recipe) of Flows quick setup is written: one file an area, the parts it is made of, which language its texts take, what it starts with, when its card is dimmed
---

## Where does a ready setup go?
- `includes/workspace/flow_recipes/<area>.php`, `<area>` a key of `ws_flow_quick_areas()`; one function, `ws_flow_recipes_<area>($make)`, that returns the list. `ws_flow_quick_recipes()` finds the file by its name: no list to add to, no line in `bootstrap.php`. Two PRs in two areas share no file.
- The file is the group the card stands under in "Ready setups"; the start may be another area's (a weekly blog post stands in `content.php`). A recipe that fits any start about a record stands in `workspace.php`.

## How is one written?
- `$make->recipe(key, title, icon, fits, steps, help, extra)`. `fits`: start keys (`event:order.created`, `schedule`, `no_order`), the first one the person has is taken; or `record`, any start about a record: the dialog then asks for the start.
- Steps by the parts of `WsFlowRecipeParts` (`flow_recipes.php`): `mail()`, `sms()` (to the record's person), `task()`, `tell()`, `wait()`; any other box is `array('kind' => …, 'config' => …)`, a condition or loop with `steps` of its own.
- `extra`: `config`, the start box's settings (`$make->daily('09:00')`, `weekly('09:00', 1)`, `monthly('09:00')` for a `schedule` start), and `only_when`, rows of field, op and value; a row with value '' is asked on the first stage, and Next waits for it.
- A message prints an event's moment and amount by its `_text` value ([[workspace-flows-trigger-values]]), never `start_at` or `amount`. A fixed `only_when` value needs a `values` list on that output, or the dialog shows the bare code.
- What the site sends by itself is no recipe; which ones were left out: [[workspace-flows-recipes-people]].
- Texts in `lang()` with a literal, Turkish by `tools/tr_add.php`.

## Which language do its texts take?
- The author writes `lang()` everywhere and does nothing more. Architect (2026-12-25, #21134): what goes to somebody outside the shop is written in the site's own language (`pg_tr_source_language()`), the rest in the panel language of the person who presses it.
- `ws_flow_site_worded()` (`flow_site_words.php`) builds the list twice, in the panel's language and in the site's, and takes the texts of the boxes that write outside from the second: an e-mail to the record's person or a contact group (subject, body), an SMS and a WhatsApp message to the record's person. `ws_flow_outside_keys()` lists them: a new box that writes to a customer gets its line there.
- The gallery's templates (`ws_flow_templates()`) go through the same function. An e-mail to a typed address is the shop's own.
- Why there and not in each recipe: a mark on each text can be forgotten, and dozens of recipes are added by several PRs.

## When is a card dimmed, and when is it not there?
- `ws_flow_quick_recipe_usable()` lays the recipe as a graph and asks the templates' reader (`ws_flow_template_usable()`, [[workspace-flows-template-unusable]]); after it e-mail, SMS, WhatsApp and Pinegrap AI for "Write a post". Missing on the site: dimmed with one sentence. Not open to the person (an event, a kind of box): left out.
- E-mail counts as set up while PHP's `mail()` is there: such a site sends today.

Tests: `tests/workspace_flow_recipes_test.php`, `tests/workspace_flow_site_words_test.php`.

Related: docs/memory/workspace/workspace-flows-quick-setup.md, docs/memory/workspace/workspace-flows-quick-setup-dialog.md
