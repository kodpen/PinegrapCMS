---
name: flow-ready-setups
description: Plan (owner 2026-12-26): dozens of ready choices in Flows quick setup (a post written, a daily job for the assistant, more) and valuable flow templates, seven of them complex; RS1-RS10
priority: 6
---

## What is asked?
- Owner (2026-12-26, `workflow/decisions-made-product-388.md`): dozens of new ready choices in the quick setup, among them "have a blog post written" and "give the assistant a daily job", and valuable ready templates of which at least five solve complex work.
- Today: nine recipes (`ws_flow_quick_recipes()`, `includes/workspace/flow_quick.php`) and some forty templates (`ws_flow_templates()`); no recipe uses an assistant, and the box "Complete with an assistant" is never a step of the quick setup.

## Which rules stay?
- `workspace/workspace-flows-quick-setup-rules.md`: a recipe is data, uses only boxes and starts that exist, and only creates a normal draft. A template by `workspace/workspace-flows-template-format.md`; one the site cannot run is dimmed with one sentence (`workspace/workspace-flows-template-unusable.md`), and a recipe now the same way.
- Global first: no recipe or template names a country's provider, tax, carrier or currency.
- A text a customer reads (a mail, a message to the buyer or the guest) is written in the site's own language, as the order e-mails are (`commerce/order-completion-mails-language.md`); a text staff read, in the language of the person who sets it up (architect, 2026-12-26; plain `lang()` put a customer's mail in the panel language of whoever pressed "Use"). Texts through `lang()`, Turkish by `tools/tr_add.php`; a message is short, neutral and carries the record's values.
- What an assistant writes on the site starts at the level "Proposes", and a post as a draft: nothing is published or sent to a customer by an assistant unasked. The site's highest level wins over a preset.
- A message the shop already sends by itself (Communication › Automatic sends) is no recipe; the worker leaves it out and says so.
- A chain of steps one after the other is a recipe; branches, a wait with a follow-up, an approval with two ways out or a loop make a template. Neither repeats the other.
- A recipe or template whose start or box the code lacks is left out and named in the PR; no box is made for one alone. No schema.

## How does the quick setup show dozens of recipes?
- The dialog's rail gets a first entry "Ready setups": every recipe, grouped by the areas the rail already has, the six most used first, with a search field over titles and help lines. Under an area the recipes that fit stand as today.
- A recipe's card is the gallery's template card (icon, title, one help line, its steps as small box marks); dimmed with its sentence when the site cannot run it. Nothing new in the look (Design examples: cards in a grid).
- `workspace_flows.php?quick=<recipe key>` opens a recipe as today.

## How does a recipe carry an assistant?
- "Complete with an assistant" becomes a step the quick setup may carry when the recipe brings its job preset: what it may read and change, the level, where it reports. Its step setting asks only "What should it do" and "Report to"; the Job tab stays on the canvas, and the box stays out of the free step list.
- "Write a post" and "Ask Pinegrap AI" are steps of the quick setup already.

## Where are the lists and the steps?
- `flow-ready-setups-recipes.md`, `flow-ready-setups-templates.md`, `flow-ready-setups-steps.md`.
