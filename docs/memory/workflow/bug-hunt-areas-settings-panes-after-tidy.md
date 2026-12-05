---
name: bug-hunt-areas-settings-panes-after-tidy
description: Bug hunt of five Site Settings panes after their tidy rounds (2026-12-04, #13136): Team, Languages, SEO, Channels, Integrations; five faults fixed, what read clean, what was left
---

## What was the area?
- What the rows of Team, Languages, SEO, Channels and Integrations do after their tidy rounds of 2026-11-28/29: adding, editing and removing, the live site after a save, keys saved, cleared and masked, refused values and their texts.
- Not again: where each setting sits and the row line after an unchanged save (`bug-hunt-areas-settings-layout.md`); Fediverse (`bug-hunt-areas-fediverse.md`).

## How was it run?
- Sandbox (starter dump, Turkish panel, `admin` and the role-3 `ayse.yilmaz` with the Workspace and Workspace settings rights); Playwright clicking with the mouse, then `curl` of the live home page, robots.txt, llms.txt, sitemap.xml and the API.
- A select or a field set by script (`selectOption`, `fill`) is put back by the autofill guard: press it first, then set it. Escape closes the drawer: leave a date box with Tab.
- Every pane through `tools/screenshots/settings_panes.js` at 1440 and 390 px, light and dark, before and after.

## What was fixed?
- SEO › Structured data: a Shipping rate with no figure ("abc") was saved as 0, free shipping told to Google. Refused now (`settings-refused-not-clamped.md`).
- Team › Working calendar: a date typed into Add a day off was put back by the autofill guard and the save answered "A holiday needs a name and a first day." (`settings-modal-autofill-restore.md`).
- Languages › Automatic language redirect: with "The home page only" and a home page not drawn from a design nobody is redirected, while the row said On and the check "you would be sent to Deutsch" (`settings-languages-redirect-engines.md`).
- SEO: an edit of a code field alone (Additional robots.txt Content and the rest) left Save disabled; Block All Search Engines wrote its rule into a pane that could not be saved (`settings-modal-dirty-tracking.md`).
- Languages › a language's drawer: the format hint said a malformed og:locale is cleared on save; the save refuses it.

## What read clean?
- Languages: a language added, its prefix served (/de/), removed after the confirm with its row; source language set to a target (its row is skipped everywhere); og:locale refused with the drawer reopened; the redirect by browser language decided right.
- Team: a member's hours refused and the drawer reopened, taken out of the team, a department with "&" in its name; a role-3 operator's drawer of an admin is read-only and a forged post is skipped; Working week refusals.
- SEO: Redirect other host names (301; localhost and IP addresses exempt by design), large image previews, AI rules and llms.txt (named by the organization first), robots.txt closed by the catch-all.
- Channels: Link previews and Calls switches, a bad relay address refused, every link answers 200. Integrations: the API switches answer on the live API (503 off, HTTPS required), the Google reviews key saved and shown masked with Disconnect.

## What was left?
- Team's department drawer and a member's "Not in the team" still use the old `div.switch` and `check` boxes (style, not a fault of this hunt).
- A Shipping rate shows "12.50" with a dot on a Turkish panel after a save; it is read back right.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-settings-layout.md
