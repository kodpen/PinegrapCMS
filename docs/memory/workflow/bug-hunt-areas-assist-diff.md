---
name: bug-hunt-areas-assist-diff
description: Bug hunt of the difference drawer of an assistant's proposal ("See the difference", assist-diff, PR #14326): five faults fixed, what read clean, what was left
---

## What was the area?
- Given by the coordinator on 2026-12-08: `includes/workspace/assist_diff.php`, its script in `assets/js/workspace_assist.js` (`openDiff()`) and the trial's copy of the drawer in `assets/js/workspace_flow_assist_trial.js` (`difference()`); tests `tests/workspace_flow_assist_diff_test.php`. `assist_card.php` was only read.

## What did it fix? (PR #14326, tests in `workspace_flow_assist_diff_test.php`)
- A text with a "<" that opens no tag ("Size<10cm", "x<y") was cut at the "<" on both sides (strip_tags()), so a change after it showed no marked word. `ws_assist_diff_untag()` drops only real tags and comments.
- Edit, Save with a value the field keeps as already proposed ("12.5" for "12.50", a trailing space) said "Somebody has already decided about this proposal.": MySQL counts no changed row. `ws_assist_change_edit()` now answers ok without writing or logging when the fields stay the same.
- A refused Edit (a number out of range, a wrong e-mail) read the drawer again and dropped what was typed. The boxes now stay open with the typed values after the error toast.
- The field tabs left only the chosen one in the Tab order with no arrow keys, so a keyboard user could not reach the second field. Arrow keys (mirrored right to left), Home and End move between them (`diffKey()`).
- The trial's drawer (Try tab) drew the tabs and the previous and next arrows but bound none: a second field could not be seen. It now turns tabs, takes the keys and goes to the other proposals.

## What read clean?
- The word diff (`ws_assist_diff_words()`, the shared head and tail, joined places, the count), escaping of every side, note and head (`h()`), who reads (`ws_assist_diff_context()`: the report channel, the card's entry), Edit's refusal (status, can_apply, approvals, kind, delete), the `AND status = 'pending'` guard, the place among the proposals, the address and last edit.

## What was left?
- The card's own row (`ws_change_show()` in `changes.php`) still cuts a text at a lone "<": outside this area.
- `WS_ASSIST_DIFF_CELLS` (4M word pairs) takes about 70 MB at its ceiling (two 1,000-word texts that differ through): fits a 128 MB limit, not lowered without a failing case.
- Moving to the previous or next proposal while Edit is open drops the typed values without asking.
- A field that is empty on the site and not a text (a decimal such as Tax rate) shows "(empty)" struck through as a removed word, since `ws_change_show()` gives the word and the diff marks it: seen on the sandbox, cosmetic, left.
