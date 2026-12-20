---
name: problem-report-faults-slow
description: Plan problem-report-faults, part slow screens: PF4 light requests that wait, PF5 the dashboard, PF6 the Site API, PF7 a submitted form, PF8 Translations, PF9 the second round
---

## Where does this part belong?
- `problem-report-faults.md` is the start file: what a slow hit means, the order, the close-out. Figures are slow hits of all hits, the average and the longest request, over the eight days.

## PF4: light requests that wait
- Seen: `toolbar.php` 46 of 274 (longest 7 s), `manifest.php` 37 of 542 on three sites (3.9 s), `manifest_icon.php`, `session_state.php` (8.3 s), `consent_answer.php`. They do little and still pass a second.
- First suspect: they open the session and wait for its lock behind a slow page of the same browser. The panel's polls already release it (`ui/panel-background-polls.md`).
- Do: read which of them open the session and when they let it go; show the wait on a sandbox with one slow page and a request beside it; let go of the session once it is read. If the suspicion fails, the PR and memory say what the wait is.

## PF5: the dashboard
- Seen: `welcome.php` on five of the six sites, 127 of 215 slow, average 2.2 s, longest 19.7 s. The most widespread signature of all.
- Do: time the first paint card by card and query by query on a seeded sandbox; fix the three largest costs (a card drawn on the server that could come after the page, a count without its index, a call to another server in the page's request). What is left is written down with its figure.

## PF6: the Site API
- Seen: `integration.php` on two sites, 8,609 of 95,133 slow (9 %), average 569 ms, longest 21 s. One label holds every route.
- Do: first tell apart a request that is long by its nature (a file sent or fetched, a held request) from a slow one. Then time the routes an agent calls most (`/workspace/agent-requests` and its claim, brief and answer, `/workspace/channels/{id}/context`, `/workspace/agent-instructions`) and the cost every request pays before its route runs. Fix what repeats.
- If the cause cannot be seen without a label for each route, the PR says so and names what the label would hold; the architect decides.

## PF7: a submitted form
- Seen: `edit_submitted_form.php` on one site, 225 of 281 slow (80 %), average 3.9 s, longest 45 s.
- Do: open a submitted form of a form with many fields, files and submissions on a seeded sandbox; find the query or the loop that grows with the rows; fix it.

## PF8: Translations
- Seen on two sites: `translations.php` 48 of 49 slow, average 2.7 s; `translations_action.php` 109 of 2,174, longest 18 s.
- Do: time the screen's first draw and its saves on a site with several languages and the full key list; the screen should not read every language whole to draw one page of keys.

## PF9: the second round
- After PF4 has landed, one screen a task, only where the next reports still show it: `page_view.php` (82 of 513, three sites, longest 15.6 s), `settings_pane.php` (51 of 172, three sites), `workspace.php` (45 of 199, one site), `get_share_card.php` (21 of 39), `edit_system_style.php` (15 of 24).
- Each: measured first, the largest cost fixed, the rest written down.

## What does every slow step keep?
- A screen's look and what it shows stay; a step that moves a part's drawing after the page keeps `ui/screen-composition-rules.md` and fills the PR's "Screen check".
- No schema without asking: a missing index is named in the PR and asked through the architect.

Related: docs/memory/plans/problem-report-faults.md, docs/memory/platform/performance-monitor-cost.md, docs/memory/ui/panel-background-polls.md
