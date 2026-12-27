---
name: poll-anonymous-voters
description: An anonymous poll keeps no link between a vote and its voter once it takes no more votes; the words of "Other" are shown without names; the replaced voter's numbers, the job, old words
---

## What does an anonymous poll promise?
- While it is open a vote names its voter in `ws_poll_votes`, so that they can change it or take it back. Nobody is shown it.
- Closed, past its time, taken back, or in an earlier version of the conversation, it keeps no voter. It never opens again; Ask again makes a new poll.
- Owner (2026-12-26, poll 556): "Adsız gösterilsin". The words of "Other" are shown to whoever sees the result, without name, picture or time.
- An agent question is never anonymous (`ws_agent_question_settings()`, at create and change).

## What replaces the voter?
- Both numbers at once: `user_id` 2147483647 (`WS_POLL_NOBODY`) and a `guest_id` counted down from it, `created_at` 0. A person's vote has `guest_id` 0 and a guest's `user_id` 0, so both set is a kind of its own and no account or guest reads it as theirs. The columns are unsigned: a negative number does not fit.
- One number a voter, whatever options they ticked, so the count of voters stays. The order is shuffled.
- An agent's vote gets such a number too and keeps `app_id` 2147483647: the agents' count stays (`agent-poll-votes.md`).
- Whoever reads `ws_poll_votes` asks `ws_poll_vote_is_nobodys()` or only counts; a test lists the files that read the table.

## When is it done?
- `ws_poll_anonymise()`, under the poll's vote lock: `ws_poll_close()` after the count, `ws_poll_withdraw_write()`, `ws_polls_freeze()` for the first twenty.
- `ws_polls_anonymous_sweep()` in the general job takes the rest, 50 polls a run: those closed before the update, past their time with nothing closing them, or whose question was deleted. One Site Log line counts the first round.
- Until then `ws_polls_map()` already reads such a poll as for somebody who did not vote: `voted`, `mine` and `my_text` are empty.

## Which words are shown?
- Those typed under the sentence "Your words are shown to everyone without your name." only. The moment is `config_text` `ws_poll_words_since`, kept before the first new vote is written; a vote is stored at least a second after it.
- Older words are not shown and are emptied by the job, or by the closing when that comes first. The vote and its count stay.
- A form without the sentence sends no `other_shown`; its words are refused with the sentence and "Reload the page to send them." (`ws_poll_words_untold()`). The API has no such mark: its description of `other_text` tells the client to say so.
- `options[].words`, a list of texts in the order of a hash (`ws_poll_words_sort()`): the same for every reader, telling nothing of who voted when. A named poll's list is empty, its words stand with the voter.
- Panel, guest page, channel export, mail forward and API (`WorkspacePoll`, `WorkspacePollResult`) read that list.

Tests: `tests/workspace_poll_anonymous_test.php`.

Related: docs/memory/workspace/poll-vote-write.md, docs/memory/workspace/poll-option-parts.md
