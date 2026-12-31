---
name: poll-vote-write
description: How a poll's vote is written: one writer under the poll's named lock, the poll read again before the write, the closing waits for the vote being written (#20724)
---

## Why is there one writer?
- A vote replaces the voter's earlier one: the chosen options are written in one statement, then the ones no longer chosen go, so a refused write leaves the earlier vote. Without the lock two devices of one person voting at the same moment both wrote theirs: a poll of one answer held two or three votes of one voter (15 of 60 tries on a sandbox).
- A vote that had read the poll open could be stored after the closing had counted.

## What does it do now?
- `ws_poll_vote_write()` (`includes/workspace/poll_vote_write.php`) is the only place that inserts into `ws_poll_votes`; `ws_poll_vote()` and `ws_guest_vote()` call it, so the panel, the API and the guest page share it.
- It takes the poll's lock, reads the poll again and refuses a closed, expired or withdrawn one with the usual sentence and field.
- `ws_poll_close()` marks the poll closed, then waits for the lock (`ws_poll_votes_wait()`) before it counts.
- `ws_poll_edit()` holds the same lock (`ws_poll_votes_hold()` / `ws_poll_votes_release()`) from its check for votes to its last write, and a vote on an option taken out meanwhile is refused with "That option is no longer in the poll." (field `option_ids`). Before, 277 of 295 votes raced against such a change stood on an option that no longer was (#23530).
- In an anonymous poll the voter is replaced once it closes (`poll-anonymous-voters.md`).
- An agent question is closed by its own first answer, so that answer is written without the lock and without the second look.

Tests: `tests/workspace_poll_vote_write_test.php`, `tests/two_saves_one_list_test.php`.

Related: docs/memory/workspace/polls-support-hunt.md
