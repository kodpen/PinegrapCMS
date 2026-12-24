---
name: mail-away-stand-in-told
description: "I am away": the stand-in is told when named, moved or released, the line "Given to B, as A is away", the "Away" plan and the range kept as one from both sides, a check-in and a person on leave
---

## When is a stand-in told? (#19146)
- Inbox kinds `stand_in_named`, `stand_in_moved`, `stand_in_released`, actor = who is away; no schema. `ws_mail_away_news()` (pure) decides: a changed text, a save that changes nothing and a range that is over tell nobody, nor does the person themselves hear. A disabled or removed account is not told.
- `ws_mail_away_tell()` takes the unread lines about the same person away first, so one line stands; days moved before "named" was read stay "named". The line's days are read live (`ws_mail_away_inbox_describe()`), so an old line never names old days.
- Before, the stand-in learned it from the first conversation that arrived.

## What does the conversation say?
- "Given to B, as A is away: subject", a system line in the conversation's channel (`ws_mail_away_given_line()`), when given by hand, over the API or by a "Give it to" rule; B is who holds it at the end of the chain. The subject is the sender's: `<` and `>` are stripped.
- None for a plain box (it shows no holder) or a mailbox's own room (it draws no system lines), as in `conversation-of-gone-holder.md`.
- Architect (2026-12-24): nothing goes back by itself when A returns.

## Does the "Away" plan move the answer? (#19147)
- Yes, from every writer (drawer, drag, API, MCP): `ws_personal_plan_save()` when the days change and `ws_personal_plans_remove()` call `ws_mail_away_plan_changed()`. While the range writes its own plan, `ws_mail_away_plan_writing()` stops the echo. Deleting the plan clears the range.
- The plan keeps the range's limit of 366 days (`ws_personal_plan_save_check()`, so the dry run too).
- A repeating plan: the range stands on the first time. That time changed alone ("This one") takes the range to its new plan (`ws_personal_plan_away_time()`); the other times leave it alone.
- Only the owner may change a plan, so nobody else moves the range. The drawer and the delete question say the answer goes along (`away` on the plan, also in the API object).

## What does Clear leave on the calendar?
- A running range ends its plan yesterday, in the person's today (`ws_mail_away_been()`); one that begins today or later is deleted. Before, Clear took the days really spent away off the team's calendar.
- A plan whose days change keeps its own title, note and reminder; before, each save of My e-mail settings wrote them over.

## Does a check-in wait for somebody on leave? (#19149)
- No. They stay on the card, named "(on leave)", are not counted in the total and do not keep the open items line; their answer is still taken and then counted. With nobody else left the card says "Not answered".
- On leave (`ws_on_leave_ids()`, status.php): a whole-day leave on the plan that applies to them, or "I am away" today in their time zone. Not a holiday, not some hours off.
- The API's check-in has them in `on_leave`, not in `waiting`. A guest is not told of anybody's leave.

Tests: `tests/workspace_leave_told_test.php`. Related: `mail-away.md`, `channel-open-items-line.md`.
