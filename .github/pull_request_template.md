<!-- Fill every section; write "none" rather than deleting one. Turkish or English. -->

## What

<!-- What changed, in one or two paragraphs. -->

## Why

<!-- The problem this solves and why this approach. Name the owner decision in docs/memory/workflow/decisions-made.md if one applies. -->

## Side changes in the same flow

<!-- One line each: things fixed or moved because they were in the same code path, and what was met on a screen this PR changes and fixed with it, an old part or a fault (docs/memory/workflow/screen-step-fixes-what-it-meets.md). What was met and left, with its reason. "none" if there are none. -->

- 

## Affects released version?

Affects released version: yes/no (2026.x) <!-- name the release line when yes; a migration or changelog line is then expected -->

## Changelog

<!-- The merging session writes changelog.txt when it lands this PR; the PR itself does not edit the file. Name the one-line "[NEW] Added …" of a plan-driven major feature, the item for the version's one "[SCHEME] …" line, or "none". -->

none

## Verified by running

<!-- Exact requests, commands or screens and their results. One per line. -->

- 

## Screen check

<!-- A PR that draws or changes a panel or Workspace screen opens it on a sandbox before the ready label (docs/memory/workflow/screen-step-opens-screen.md). One line a screen: its address, the widths, the states looked at (the plan's sample, empty, all done, one row of each kind, the longest name) and what was seen. A part every screen carries (main menu, header): two more screens that are not its own. "none: <why no screen changes>" otherwise. -->

- 

## Could not verify

<!-- What was not executed (for example: no runnable instance, no IIS at hand) and why. -->

- 

## Decision question

<!-- A schema or product-behaviour question, or one this PR cannot settle: ask it in the agent channel naming the architect (docs/memory/workflow/architect-asking.md) and write "Decision: channel message <id>" here, or write the question here when you have no channel key; turn the PR back to draft and end the session. The architect answers in the channel. Never ask the owner here or in your reply. Leave "none" otherwise. -->

none

## Checklist

- [ ] `php tools/lint.php` exits 0
- [ ] `php tools/check_lang.php` exits 0 (new `lang()` / `_sdT()` keys added with `php tools/tr_add.php`, never by hand)
- [ ] New PHP/JS files carry the Pinegrap header block; new `includes/` files start with the `PG_API_ENTRY` gate
- [ ] Comments are English and describe the code, not the process that produced it
- [ ] Schema changes go through the migration runner and are re-runnable
- [ ] `.src.js` and `.min.js` updated together
- [ ] `changelog.txt` not edited; the Changelog section above names its line or says "none"
- [ ] Open PRs (drafts included) checked for the same files; overlaps noted above
- [ ] A screen this PR draws or changes was opened on a sandbox; "Screen check" names the screen, the widths and the states
- [ ] When CI is green and nothing is left: the `ready` label, then unsubscribe and end; no merge of `development` into it after that
