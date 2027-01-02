---
name: assist-answer-with-request
description: A person's answer to a question of a flow's assistant job and the request that carries it to the assistant are written in one transaction (#24431)
---

## What happens when the process that takes a person's answer to a job's question ends half way?
- `ws_assist_answer_write()` (`includes/workspace/assist_answers.php`) writes the answer on the item, its line in the job's log, the further request and the item's `request_id` in one transaction. Ended before the commit, the question is open again and the job's next look puts it back to waiting; the person answers again.
- Before: the question was closed first. A cut before the request was written let the job end with "nothing" and the flow went on, the answer lost; a cut before `request_id` sent the answer to the assistant as a reply, without its question.
- A database that refuses a write gives "Sorry, we could not accept your request.", and the question stays open.

## And the assistant's answer to that request?
- It goes the road of every outside answer (`assist-job-answer-cut.md`). On a sandbox (2027-01-02) the process was killed before each of its writes, with a proposal and with words alone: after the general job's turn the job stood as after an answer that was not cut, each line once.

## Tests
- `tests/workspace_assist_answer_cut_test.php` cuts at every write in an in-memory database.
