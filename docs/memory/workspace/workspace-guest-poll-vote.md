---
name: workspace-guest-poll-vote
description: A guest's vote on the guest page (ws_guest_vote()): chosen through ws_poll_vote_choice() as a person's vote is; a vote for an option staff left out is refused and the earlier vote stays (#14246)
---

## How is a guest's vote chosen?
- `ws_guest_vote()` in `includes/workspace/guests.php` reads the poll's options now and passes the guest's ids to `ws_poll_vote_choice($option_ids, $valid, $multiple)` (pure, `interact.php`), the same rule `ws_poll_vote()` uses for a person: each option once, in the order chosen, only the first where the poll takes one answer.
- When it answers `ok` false (an id that is not the poll's any more), the vote is refused with "That option is no longer in the poll." before the guest's earlier vote is deleted. An empty choice still takes the vote back.
- The other checks stay: the poll's message in reach (`workspace-guest-cleared-room.md`), never an agent's poll or an agent question, taken back, closed; the "Other" row needs the guest's words (`poll-option-parts.md`), in an anonymous poll with the page's mark that they are shown (`poll-anonymous-voters.md`).

## What did it fix?
- Staff opened Edit on a poll and left out an option while the guest page still showed it; a guest who clicked it got ok, and the guest's earlier vote was gone. `ws_guest_vote()` kept only the ids still in the poll (`array_intersect`), so nothing was left, and the empty choice deleted the earlier vote. Issue #14246, PR #14256. Test: `tests/workspace_guest_vote_test.php`.
- It needs `ws_poll_vote_choice()`, added to `interact.php` by #14248 with the same fix for a person's vote.
