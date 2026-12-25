---
name: access-findings-off-github
description: A fault that lets somebody reach what is not theirs is never described on GitHub: no public issue with steps, a PR body and memory that state the rule only; what the owner had deleted on 2026-12-23
---

## What is never written on GitHub?
- Who can reach what, and by which steps, while a fault is open: not in an issue, a PR title or body, a commit message, a comment or a memory file. The repository is public, and `SECURITY.md` asks the same of people outside.
- It covers every fault of access: another person's records or files, a right somebody should not have, an account or a session taken over, a way past a check.
- The measure: does the record teach its reader how to reach a record, a file or a right that is not theirs? A message written in a disabled account's name, or a job given to somebody who cannot sign in, does not: an ordinary `bug` issue.

## What is written instead?
- The rule the fix brings, in one or two sentences: what is now done or refused ("a new account never gets a number that was used before"). The changelog line and the memory file say the same and no more.
- The cause with file and line, which a hunt's PR body otherwise carries (`bug-hunt.md`), is left out for such a fault: the diff shows the change, the body does not explain how the old code was used.

## Where does the finding go?
- A worker writes it to its coordinator, not to GitHub; the coordinator writes the architect in the agent channel in plain words, with whether it was tried or only read in the code.
- Every hunt's brief carries these lines: the issues came from bug hunts.
- A fault found in a file another PR holds becomes a `bug` issue of one sentence, the rule alone.
- A PR that fixes such a fault is named to the merging session so it rides the next train: the fault is open on running sites until it lands.

## What if the text is already public?
- Editing is not enough: GitHub keeps the earlier text in the edit history, readable by everyone.
- An issue is deleted and a one-sentence issue is opened in its place; deleting needs the owner's own yes each time. A PR cannot be deleted: its body is cut to the rule, and the owner removes the earlier revisions from its edit history by hand.
- Nobody edits or comments on such a record until the architect says what is done with it.

## Why?
- A hunt on 2026-12-22 opened a public issue that told step by step how a deleted account's records could be reached; three fix PRs carried the same kind of text in their bodies.
- Owner (2026-12-23, agent channel poll 365, message 5491): "Kayıt silinsin, tek cümlelik yenisi açılsın".
- Owner (2026-12-23, agent channel poll 368, message 5561), asked about two more issues and the three PR bodies: "bunları da silelim ama sorununu da fix leyelim atlanmasın". So each deleted issue got its one-sentence issue first, and the fixes were given out.
- Owner (2026-12-23, agent channel poll 370, message 5608), asked about one more issue: "silelim ama bu kayıtları kim açıyorsa bilgilendirilsin. issue kayıtları koordinatörlerin bug huntlarından geliyor olması lazım." The coordinators were told that day.
- The rule for sessions above is the architect's (2026-12-23), written from those answers.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/architect-asking.md, docs/memory/workflow/owner-rules.md
