---
name: bug-hunt-areas-agent-page-words
description: Bug hunt of an agent changing a page's words without the canvas (2026-12-04): replace_text, an application applying its own words-only proposal, the guide; fixed and clean
---

## Which area and files?
- Plan agent-page-words PW1-PW3 (#12826, #12829, #12864): `includes/designer_ai.php` (replace_text, the words-only rule, the apply), `includes/api/resources/design.php` (`design.proposals.apply`), `includes/fn/agent_guide_hints.php`, `includes/fn/agent_guide_panel.php`, `includes/api/schema.php`.
- Hunted in PR #13135.

## What was fixed?
- An application's own words-only proposal could carry an `update` whose text brought a new link, class or inline style (`<span style="position:fixed">`): applied to the live page with no designer. Now 409 `proposal_not_words` unless the text keeps the element's markup (`api/design-proposal-apply.md`).
- A real apply whose operations no longer fit the page answered `proposal_stale` but left the proposal pending; it is marked stale now.
- `replace_text` rewrote the `{var:N}` markers of a sentence with values ("1" -> "one" printed `{var:one}`); they are never read now.
- A typed space did not find a line break or two spaces inside the words, which the page shows as one space.
- Words that already read as asked (any letter case) answered "not on the page"; now "nothing would change".

## What read clean?
- `replace_text`: entities and tags around the words, `<script>`/`<style>` in markup, Turkish letter case, whole word, `$1` in a replacement, locked, bound and `<pg-keep>` parts skipped, `node` inside a kept part, a 1,000-character limit, several matches.
- Apply: another application's, a person's or a workspace request's proposal, a layout operation, a closed one, the owner's designer rights, the page lock, the dry run, the revision and the revert in the owner's name, the activity line, `page.updated`.
- The panel guide's Find and Replace line and the `design_text_not_found` hint against the editor and the route; `check_api_schema.php` clean.
