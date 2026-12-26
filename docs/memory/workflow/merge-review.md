---
name: merge-review
description: Rule (2026-10-25): the merging session reviews each PR once, fixes only blocking findings, digs deeper for access, payments, SQL, schema; an architect decision counts as the owner's
---

## How deep is the review before a merge?
- One reading of the PR's diff and the files it shares with `development` and the other PRs in the train, by the merging session itself. No reviewer fan-out, no refuter rounds. In one day the old "two lenses, three refuters" review cost about 26 million sub-agent tokens for 13 merged PRs and hit the session limit three times, while more than 17 new PRs opened.
- Deeper verification (a second reader, or a refuter for a blocking finding) only for a PR that touches access control or roles, payments, SQL that builds queries from input, or the schema.
- A PR within the size limit that touches none of those areas and no shared file (`git-branches-and-shared-files.md`) is read as its body and file list, not line by line: CI and the author's own checks carry it. Reading every diff of a ten-PR train is tens of thousands of lines per window.
- Before a train is built: `php tools/overlap.php --all` names the PRs that change one function's signature; a pair whose calls no longer fit does not land untouched (`overlap-tool.md`).

## Which findings are fixed before merging?
- Blocking ones only: a security hole, data loss, a wrong result on a real path, a broken install or upgrade, red CI. Fix it on the branch (small) or send the PR back (below).
- A PR whose file list changes a panel or Workspace screen and whose "Screen check" is empty or "none" is sent back: the screen was not opened (`screen-step-opens-screen.md`).
- A new item in a Workspace channel's menu is checked against the channel-menu rule (`workspace/README.md` key rules): one that creates or changes other records is blocking.
- Everything else (naming, style, a missing test for an edge case, a memory wording) is left as it is: no follow-up issue, no comment. The next session in the area meets it in the code and fixes what is worth its own small PR.

## Who fixes a PR that is sent back?
- A small blocker (a few lines, clear fix) is fixed by the merging session on the branch itself before the train. A larger one gets one comment on the PR naming it and the PR stays out of the train. The session that opened it ended at the label (`session-lifecycle.md`): its coordinator sees the comment at a check-in and gives the branch to a new session, which pushes the fix and marks it ready again.

## Does a PR resting on an architect decision wait for the owner?
- No. The architect's answer in the agent channel, quoting the owner where it is his decision, counts as the owner's approval (owner, 2026-10-28; until 2026-11-13 a `Karar:` comment on an `architect` issue): the architect asks the owner, in Turkish, and records the answer.
- Only a PR whose body says `Approval: channel` waits, for the `Karar` comment on the PR itself (`architect-asking.md`). The merging session does not check who decided, does not hold the PR and does not ask the owner; on 2026-10-27/28 it held 15 ready PRs for hours over decisions already recorded.
- When the merging session is unsure what to do (a decision that looks missing, a clash, a rule that seems to contradict a PR), it asks the architect in one agent-channel message (`architect-asking.md`) instead of waiting or asking the owner, lands the rest of the train, and acts on the answer.

## What else stays the merging session's job?
- The PR body cleanup and footer removal (`pr-footer-and-trailers.md`), the title of each PR's merge commit in the train (`<PR title> (#n)`), the `changelog.txt` lines (`merge-train.md`), and marking the plan steps a PR finishes when its author could not write the PR number.

Related: docs/memory/workflow/merge-train.md, docs/memory/workflow/working-mode.md
