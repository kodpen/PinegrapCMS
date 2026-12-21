---
name: pinegrap-ai-claude-parity-steps-6
description: Steps PP20, PP4f and PP4g of the plan pinegrap-ai-claude-parity: Pinegrap AI reads a person's own plans only in that person's own talk and only while they have switched it on
---

Plan: `pinegrap-ai-claude-parity.md`.

## What does PP20 change? (screen)
- Owner (2026-12-21, `workflow/decisions-made-product-276.md`): with the person's own permission, only in their own talk.
- A switch "Read my plans" in the head menu of the panel's Assistant column and of the person's own talk with Pinegrap AI in the Workspace, beside "Watch my screen" (PP10). Off for everybody; kept for the session as that switch is, so nothing is stored and there is no schema. While on, the Context row shows a pill "Reading my plans" with "Stop".
- Its help line: "While this is on, the assistant reads your own plans, and their words are sent to its provider."
- A tool `read_my_plans` (a day range, or one plan), offered only when all of these hold: the request was asked in the asker's own talk with the assistant, the switch is on for that request, the asker is on the team. It reads through `personal_plans.php` (`ws_personal_plan_for_reader()`), never a plan table by name: the guard of `tests/workspace_personal_plans_test.php` stays.
- Only the asker's own plans: a plan another person opened to them is not read, as the API does (`workspace/workspace-personal-plans-api.md`). Nothing is written; a plan is not proposed, changed or deleted here.
- Never offered in a channel, a discussion, a task, a note, a flow's box, the daily digest or a request asked for somebody else; there the assistant says the plans can be read only in the person's own talk, and how. It never turns the switch on.
- An answer that holds a plan's words is not carried out of the talk: "Open in Workspace" of such a talk opens the same private talk, and nothing of it is quoted into a channel by the assistant.
- `ws_ai_parity()` names personal plans as read under this rule. Claude is unchanged: the person's own connection with "My plans" ticked.
- Tests: the tool is offered only in the own talk with the switch on; a channel request refuses it, a tool call written as text too; only own plans come back. Opens the Assistant column on a sandbox, light and dark, and fills "Screen check". About 500 lines; after PP3d and PP10.

## What does PP4f change?
- What PP4e left (#17349). Content: the translation routes (a glossary entry saved and deleted, an update started), a new campaign (it builds its recipients), a contact group's members.
- Design: the routes `designer/studio-assistant-design-routes.md` names as owed: a page's update times, ads and ad regions, auto dialogs, common regions, revisions, bundles, prototype comments and verdicts, the designs list.
- Each write passes the leave card as PP4 says; a campaign's send and a delete ask every time. Claude's half as the plan's "Both ways" rule says.
- After PP4d lands: it owns `includes/workspace/changes.php`, where the kind checks of PP4e are joined. About 900 lines; the design routes become a PR of their own if it grows past that.

## What does PP4g change?
- What PP4d left (#17352): product attributes (made, changed with their options, deleted), an offer made new, and the store's settings.
- The attribute writes live inline in `includes/api/resources/product_attributes.php`: they move into a shared function first, and the route and the tool both call it. A new offer goes through `api_offer_create_checked()`, as `POST /offers` does.
- Store settings: each write names the setting and its new value on the leave card; a payment or tax setting asks every time.
- After PP4d lands. About 800 lines; the store settings become a PR of their own if it grows past that. `workspace/pinegrap-ai-store-writes-more.md` holds what was built before it.
