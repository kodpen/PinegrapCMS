---
name: workspace-flows-recipe-format
description: How a ready setup (recipe) of Flows quick setup is written: one file an area, the parts it is made of, which language its texts take, what it starts with, when its card is dimmed
---

## Where does a ready setup go?
- `includes/workspace/flow_recipes/<area>.php`, `<area>` a key of `ws_flow_quick_areas()`; one function, `ws_flow_recipes_<area>($make)`, that returns the list. `ws_flow_quick_recipes()` finds the file by its name: no list to add to, no line in `bootstrap.php`. Two PRs in two areas share no file.
- The file is the group the card stands under in "Ready setups"; the start may be another area's (a weekly blog post stands in `content.php`). A recipe that fits any start about a record stands in `workspace.php`. With an assistant's job: [[workspace-flows-recipe-assistant]].

## How is one written?
- `$make->recipe(key, title, icon, fits, steps, help, extra)`. `fits`: start keys (`event:order.created`, `schedule`, `no_order`), the first one the person has is taken; or `record`, any start about a record: the dialog then asks for the start.
- Steps by the parts of `WsFlowRecipeParts` (`flow_recipes.php`): `mail()`, `sms()` (to the record's person), `task()`, `tell()`, `wait()`, and for an e-mail's text `greeting()` and `when_filled()` ([[workspace-flows-mail-recipes]]); any other box is `array('kind' => …, 'config' => …)`, a condition or loop with `steps` of its own.
- `extra`: `config`, the start box's settings (`$make->daily('09:00')`, `weekly('09:00', 1)`, `monthly('09:00')` for a `schedule` start), and `only_when`, rows of field, op and value; a row with value '' is asked on the first stage, and Next waits for it ("Ask for approval on a big order" asks the total's amount this way, #21206).
- A setting only the person can give is left empty ('' or channel 0): the Summary marks its step. A name promises nothing the steps do not do: "big" needs its condition.
- Texts in `lang()` with a literal, Turkish by `tools/tr_add.php`.
- A held step names an earlier one by the id the dialog gives: `step1`, `step2` … in order, held ones after their box (`form_join_list`: `{{node.step1.opt_in}}`). `{{node.read.…}}` is the start's own record.
- A trigger value that is one of a few carries `values` in `ws_flow_event_outputs()`, so its condition reads in words: a parcel's `kind` (`ws_events_problem_kinds()`), a form's `source`, an application's `decision` (`ws_flow_application_decisions()`).

## Which language do its texts take?
- The author writes `lang()` everywhere and does nothing more. Architect (2026-12-25, #21134): what goes to somebody outside the shop is written in the site's own language (`pg_tr_source_language()`), the rest in the panel language of the person who presses it.
- `ws_flow_site_worded()` (`flow_site_words.php`) builds the list twice, in the panel's language and in the site's, and takes the texts of the boxes that write outside from the second: an e-mail to the record's person or a contact group (subject, body), an SMS and a WhatsApp message to the record's person. `ws_flow_outside_keys()` lists them: a new box that writes to a customer gets its line there.
- The gallery's templates (`ws_flow_templates()`) go through the same function. An e-mail to a typed address is the shop's own.
- Why there and not in each recipe: a mark on each text can be forgotten.

## When is a card dimmed, and when is it not there?
- `ws_flow_quick_recipe_usable()` lays the recipe as a graph and asks the templates' reader (`ws_flow_template_usable()`, [[workspace-flows-template-unusable]]); after it e-mail, SMS, WhatsApp and Pinegrap AI for "Write a post". Missing on the site: dimmed with one sentence. Not open to the person (an event, a kind of box): left out.
- E-mail counts as set up while PHP's `mail()` is there: such a site sends today.

Tests: `tests/workspace_flow_recipes_test.php`, `tests/workspace_flow_recipes_shop_test.php`, `tests/workspace_flow_site_words_test.php`.

Related: docs/memory/workspace/workspace-flows-recipe-left-out.md, docs/memory/workspace/workspace-flows-quick-setup.md, docs/memory/workspace/workspace-flows-quick-setup-dialog.md
