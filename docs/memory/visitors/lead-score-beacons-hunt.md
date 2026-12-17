---
name: lead-score-beacons-hunt
description: Bug hunt of the interest score, hot contacts, lead sources, the clicks, speed and page-view beacons and experiment goals (2026-12-17): the scoring pass that never finished; what read clean
module: lead_score, lead_tell, page_clicks, page_vitals, experiments
---

## What was fixed?
- The scoring pass (`pg_lead_score_run()`) took a contact it had already worked out again on every run when the contact was left without a score row: a deleted contact (its browser still ties new visits to the id, `lead_visits` is not cleaned on delete), a contact with panel work, a journey row with no visit. With 200 of them the batch was full every run and the pass never finished. Now the pass record keeps a contact id cursor (`after`): `visitors/lead-score-pass.md`.
- Symptom: scores no longer faded, contacts with a higher id were never scored or turned hot, and the daily "Contacts became hot" alert stopped.

## What read clean?
- `page_view.php`: every part (search click, pop-up, clicks, speed, click goal, page view) is POST only, answers 204, checks its own signature or cookie and stops crawlers; clicks and speed have their waf rate limits (`clicks`, `vitals`), click goals `exp_goal`.
- Clicks: the gate (switch, crawler, signed in, statistics refused), the shape checks, the 200-element bound and the `other` row; the script sends once a page view and hands its fields to the speed beacon when that is on the page.
- Speed: the day signature, the parse bounds, the upsert of only measured figures, staff and previews without the script.
- Experiment goals: once a day by the cookie's mark, the rate limit before the write, staff and crawlers out, the click goal matched to its own experiment.
- Interest score: settings bounds and rework, the merge plan, the hot and returned events (`pg_lead_tell_moves()`), the alert's since, the Interest card and the list cell (escaped).
- `GET /customers/hot` (owner filter, keyset), the Lead sources screen (Visitors gate, revenue only with the order reports right).

## What was left?
- A deleted contact's browser keeps tying new visits to the gone contact id (`pg_lead_page_view()`); the pass now passes over it, the rows go with the privacy erase or the keep period trim. Not changed here: it is the journey store's behaviour.
