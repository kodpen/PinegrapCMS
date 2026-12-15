---
name: decisions-made-product-235
description: Decisions made, product part 235 (2026-12-15): Send feedback carries an installation id of its own, never the problem report's
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-234.md`.

## Which installation id does a feedback carry? (owner, 2026-12-15, agent channel poll message 2371)
- One of its own. He chose "Geri bildirime ayrı kimlik"; not chosen: no id when the site's address is included, both together, stay as before.
- Feedback never reads or makes the problem report's `install_id`. It keeps a random id of its own in the same state file, made at the first feedback.
- `X-Pinegrap-Install` still goes with every feedback, now with that id; the body, the other headers and the answers do not change, so the intake's side needs no change.
- A site whose report is off: feedback no longer makes the report's id; the report makes its own when it is switched on.
- This replaces "it makes one and uses the report's own" of `decisions-made-product-224.md`.
- Why: with "Include this site's address" on, a feedback carried the site's address beside the report's id, which tied that site's anonymous reports to its address; an anonymous report names no Hostname (`decisions-made-product-155.md`).
- Known with the choice: the feedbacks of one site share the feedback id, so one sent with the address names the site of those sent without it.
- No data to move: Send feedback was not released when this was decided.

Related: docs/memory/platform/send-feedback.md, docs/memory/platform/problem-report.md
