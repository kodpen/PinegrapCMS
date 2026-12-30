---
name: pinegrap-ai-campaigns
description: Plan pinegrap-ai-campaigns (PC1, PC2): the Site keeper's gateway calls are marked and its day counts the extra allowance; the licence card shows a campaign apart from the licence's own allowance
---

## What is this?
- The vendor can give a campaign on top of a licence's daily tokens for a time. The licence's own allowance does not change and comes back by itself. The fields: `workspace/pinegrap-ai-gateway-licence-fields.md`.
- Asked by the platform's side and handed over by the owner on 2026-12-30. A site that does nothing already gets a campaign for all; the two steps make it seen and make a keeper's campaign work.

## PC1 (S): what changes in the keeper's calls and its day?
- The header `X-Pinegrap-Actor: site-keeper` on every gateway call of the keeper's own job and on no other (`ws_ai_http()` and what calls it).
- The keeper's day in `site_keeper_allowance.php` adds `site_keeper.extra_tokens`. A spent shared day, and the hold it sets (`workspace-ai-allowance-refusal.md`), does not stop the keeper while its extra allowance is not used up.
- `ws_ai_quota_keep()` keeps the new fields beside what it keeps now. No table changes.
- `ws_ai_quota_sentence()`: the month's sentence loses its date and reads "This month's Pinegrap AI budget is used up." whatever `Retry-After` says. The hold until `Retry-After` stays, so the site asks again each day.
- Tests: the keeper's day with and without the field, the header on a keeper's run and on no other call, the sentence.

## PC2 (S): how does the licence card show a campaign?
- On the licence card's Pinegrap AI part the day's figure stays today's allowance. Beneath it, only while `campaigns` is not empty: a line "Licence's own allowance" with `base_daily_tokens`, then one row a campaign: its title, a badge "Site keeper" when `applies_to` is `site_keeper`, "until" with the last day in the site's date order (no date when `ends_on` is null), and its terms as secondary text under it.
- While `site_keeper` is there, one more line: the keeper's extra allowance, used of the whole.
- Copied from the Design examples screen: a list group's rows, the secondary text, the badge. No new part and no colour of its own.
- Title and terms: `tr` on a Turkish panel, `en` on every other and where `tr` is empty. They are a stranger's text: printed escaped as plain text, never as HTML, no link made of them, cut at 120 and 600 characters.
- The advisor's line of RW2 (`pinegrap-ai-research-writing-steps.md`) stands on the same card: one worker takes both, in one PR where they fit.
- Screen check on a sandbox with a kept answer that holds a campaign for all, one for the keeper with no end, and none.
- A campaign may stop before its `ends_on`, when the vendor's budget for it is used up: the card shows a campaign only while the kept licence answer holds it and promises no day by itself. The last day is the vendor's calendar day, shown as given and not moved to the site's time zone.
- A campaign does not raise `strong_daily_cents`: the strong model's line keeps its own figure.
- The allowance is the licence's and its sites spend it together. Whether the used figure in the answer counts the licence or the one site is not known: the card's words must be right for both.
- The first campaign (told by the owner, 2026-12-30) gives five times the daily allowance until 2027-01-19; its terms are about 430 characters, so the Screen check uses a text of that length.

## What is not part of it?
- The search tool: RW1 of the plan `pinegrap-ai-research-writing`.