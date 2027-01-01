---
name: untried-december-hunt
description: Bug hunt on a sandbox of what the Workspace hunts of 30 and 31 December 2026 only read: difference drawer, earlier talk, saved replies, long upload, count sentences; what read clean, what was left
module: assistant_panel
---

## What does the hunt cover?
- The places the "What was left?" sections of `assistants-pane-hunt.md`, `agent-marks-hunt.md`, `licence-card-allowance-hunt.md`, `read-not-tried-hunt.md`, `workspace-agent-settings-hunt.md` and `ui/agent-guide-foot-hunt.md` named as read or tried in tests alone, each opened in a browser (2026-12-31, #24008).

## What was fixed?
- Difference drawer: with "Next" pressed and its answer on the way, "Approve and apply" applied the proposal not yet on the screen; a late answer took the place of the newer one (`workspace-flows-assist-diff.md`).
- Talk with an assistant: "Show earlier" answered after "New conversation" put the old lines into the new one; its failure said that something "could not be sent".
- Saved replies: Cancel and a new form while a reply was being saved: the late answer cleared the form being written, and a late refusal was not seen.
- Upload: a 502 or 504 from a gateway was read as a refusal, and sending again posted the file twice (`workspace-attachment-uploads.md`).
- Count sentences: "1 steps" on a roadmap template; "1 Zeilen", "1 tareas", "1 outils" in the three packs (`core/lang-count-in-scripts.md`).

## What read clean?
- Settings window, assistants' pane: two administrators on different fields, a save answered with a 500 (typed text stays), a sign-in that ended (a dialog, nothing lost).
- Agents' marks on the guest page, the dashboard's digest and the conversation list: an application's agent, a model assistant, a paused one, a removed one, a 48 letter name.
- Licence card, row and badge: the gateway's answer late, empty and without `ai`; the licence server's late, empty and no JSON, with a state kept and in a new session; two campaigns.
- Long upload: progress, Cancel, a sign-in that ended before the send (words and file stay).
- The guide's line in the File Manager's window and in the picker after a real upload; the foot and the guide under a private label.
- "1 request" in an agent's drawer, in four languages.

## What was left?
- A deleted agent's answers were gone from a guest's page: they stay now (`deleted-agent-lines.md`).
- "Scheduled actions" with its filter is not reachable once Flows lists them, so a late answer of a filter was not tried; the person's own scheduled messages have no filter.
- The settings save without its second read, and the page without the window, still take every field: known (`ui/site-settings-after-tidy-hunt.md`).

## Which traps did the sandbox set?
- Playwright's own `click()` can scroll the settings dialog sideways when a question opens over it; a mouse click does not. Press with `page.mouse` before calling it a fault.
- A field filled by a script without a gesture is put back by the settings window's guard against password managers: open the row, click, type.

Tests: `failed_read_told_test.php`, `workspace_count_texts_test.php`.

Related: docs/memory/workspace/read-not-tried-hunt.md, docs/memory/workspace/agent-marks-hunt.md
