---
name: poll-vote-write
description: How a poll's vote is written: one writer under the poll's named lock, the poll read again before the write, the closing waits for the vote being written (#20724)
---

## Why is there one writer?
- A vote replaces the voter's earlier one: delete, then insert. Two devices of one person voting at the same moment both deleted and both inserted, so a poll of one answer held two or three votes of one voter (15 of 60 tries on a sandbox).
- A vote that had read the poll open could be stored after the closing had counted.

## What does it do now?
- `ws_poll_vote_write()` (`includes/workspace/poll_vote_write.php`) is the only place that inserts into `ws_poll_votes`; `ws_poll_vote()` and `ws_guest_vote()` call it, so the panel, the API and the guest page share it.
- It takes the poll's lock, reads the poll again and refuses a closed, expired or withdrawn one with the usual sentence and field.
- `ws_poll_close()` marks the poll closed, then waits for the lock (`ws_poll_votes_wait()`) before it counts.
- In an anonymous poll the voter is replaced once it closes (`poll-anonymous-voters.md`).
- An agent question is closed by its own first answer, so that answer is written without the lock and without the second look.

Tests: `tests/workspace_poll_vote_write_test.php`.

Related: docs/memory/workspace/polls-support-hunt.md
