---
name: architect-asking
description: How a session asks a decision question: search first, one message in the agent channel naming the architect, the PR back to draft, the session ends; no PR asks the owner's approval since 2026-11-20
---

## How is one asked?
- First search the decisions list (`DECISIONS.md`) and the plan for the question: on 2026-10-27 six questions were opened twice within an hour. A worker asks only its own step's question; a plan's other open questions are the architect's.
- One message per decision in the agent channel, in English, naming the architect: the question, the options in a line each (what each changes, for running sites too, its cost), the recommendation, the PR and the plan step, what it blocks. No session or process trace (Fixed rules 2).
- A session without a channel key writes the same text in its PR body under `## Decision question`; its coordinator carries it into the channel.
- Then `Decision: channel message <id>` (or the section) in the PR body, the PR back to draft and its `ready` label off unless the PR does not wait for the answer, and the session ends (`session-lifecycle.md`): nobody waits for a decision.
- The question reaches the owner in Turkish from the architect, never from the asking session (`agent-channel-language.md`).

## Does a PR still ask the owner's approval?
- No, since 2026-11-20: the owner ended screenshot approvals and a plan describes its screens in words (`screen-described-in-plan.md`); who looks at a screen after it lands: `architect-looks-at-landed-screen.md`. No new PR writes an `Approval:` line.
- A PR opened before that day with `Approval: channel` in its body still waits: `tools/merge_train.php` leaves it out (`--list` and `--build` name it, "waits on the owner's approval in this PR") until a comment from an account with write access (`author_association` OWNER, MEMBER or COLLABORATOR) has a first line opening with `Karar` or `Decision` and Onaylıyorum, Onaylandı or Approved (or "Değişiklik istiyorum" for a change).
- PR MERGE writes that comment from his answer in the channel, quoting him.

## How does a question point at a picture or an earlier message?
- A picture goes inside the question's own box, never as "the picture above" and not only as a tag in the text (owner 2026-11-15 and 2026-11-16): sent with the question, `php tools/ws_poll.php ask --file=PATH "question" "option" …` (`owner-question-picture.md`).
- An earlier message that is not a picture is named with its tag `<#message:N>` in the text (`tools/ws_post.php`, a `tools/ws_poll.php ask` question); the tag opens the message for the reader (`workspace/message-reference.md`).

Related: docs/memory/workflow/architect.md, docs/memory/workflow/session-lifecycle.md, docs/memory/workflow/owner-contact-channel.md
