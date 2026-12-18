---
name: audiences-hunt
description: Second audiences bug hunt (#16362): the large-pass announce, the membership job and rule rows, Refresh now's request loop; what read clean and what was left
module: audiences
---

## Which area did this hunt read?
- `includes/fn/audiences.php`, `audience_doors.php`, `page_audience.php`, Edit Contact Group's rule card and `assets/js/pg_audience_editor.js`, `includes/panel/audiences.php`, the join triggers (`pg_announce_contact_group_members()`, `contact_group.joined`, the "joined a group" campaign profile) and every writer that deletes xref rows.
- The first hunt (#16222, same day) fixed "is not in" a deleted group and rules saved mid-pass; its read-clean list is in that PR's body.

## What was fixed?
- A large first pass stalled the job at its end: `pg_contact_group_members_event()` dropped repeats with `in_array()` per id, about 4 s for 100,000 ids, run twice an announce. Now a keyed set (`test_audiences_joined_event_takes_a_large_pass_at_once`).
- `membership_job.php` deleted the rule rows of a membership group filled by rules; with a rule such as "Membership: is a member" the next recompute put them back and announced each as joining every day (flows, campaign-profile mail). It now leaves `source = 'rule'` rows to the rules (`test_membership_group_removal_leaves_rule_rows`).
- Refresh now asked again at once when the general job held the group (a busy answer), request after request for up to 20 s. The answer carries `wait` (`pg_audience_refresh_answer()`), and the screen asks again a second later (`test_audiences_refresh_answer_waits_when_nothing_ran`).

## What read clean?
- Date bounds: membership active, expired and "ends within n days" read the site-zone day, as the contact list and the membership job do; day windows count back n times 86,400 s from the run.
- Empty and NULL values: contact text fields and country/city go through `COALESCE`, so "is not" keeps contacts with no value; every `NOT IN` sub-query returns non-NULL ids.
- Page audience: the group token reads only for a signed-in contact with an int id; signed-out answers are the same for all; Preview as answers '' for a group.
- Editor and pickers: role < 3 on the pick request, the count and the rules; the card escapes its config; the script builds DOM nodes. Every text goes through `lang()`.
- Panel refresh and count: contacts right, group access, token.

## What was left?
- The end of a pass also records one `contact_group.joined` row and one campaign-profile call per added contact in the same tick: a first pass over 100,000 contacts writes 100,000 rows at once. Bounded by the rule; not changed without a decision on batching.
- Delete of a group filled by rules removes its rule rows without a `members_changed` removal, as the API delete does.
- The membership job's removals announce nothing for any group (pre-existing).
- Country is free text in the editor; checkout stores a code, the contact form free text, so "Country is Türkiye" misses coded rows.

Related: docs/memory/core/audiences-overview.md, docs/memory/core/audiences-doors.md, docs/memory/commerce/memberships-hunt.md
