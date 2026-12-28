---
name: workspace-flows-assist-notes
description: Working notes of the assistant job box: the report channel's entry, note_for_next_time and its cap, how jobs read it, a dismissal offered as a rule, "Add to memory"
---

## Where is it?
- `includes/workspace/assist_notes.php` (prefix `ws_assist_notes_`), tests `tests/workspace_flow_assist_notes_test.php`. Built in #13850.
- Switch "Keep working notes" at the end of Memory on the Job tab (`assistMemoryField()` in workspace_flow.js, string `fl_assist_notes`); key `notes`, on by default (`ws_step_assist_normalize()`).

## What is the entry?
- Only of what the channel is told: a note of any other job stays with the box (`workspace-flows-assist-told.md`).
- One memory entry of the report channel a box: title "Working notes · <box name>" (`ws_assist_notes_title()`), tags `working-notes` and `notes-<12 hex of md5(flow:node)>` (`ws_assist_notes_key()`, found by `ws_assist_notes_entry()`). Made at the first note; a renamed box keeps its entry, a moved report channel starts a new one.
- Text: one note a line, `- ` first; a person may edit it on the Memory tab (a line without a dash still counts).

## How is a note written?
- Tool `note_for_next_time` {note}, the last of `ws_assist_tools()`; its case is the last of `ws_assist_tool_run()`. Refused when `notes` is off, or after 5 notes of one job (`WS_ASSIST_NOTES_PER_JOB`).
- A note is one line of 500 characters at most (`WS_ASSIST_NOTE_MAX`); `ws_assist_notes_add()` keeps 20 (`WS_ASSIST_NOTES_MAX`), the oldest dropped, also while the text is over the entry's 4,000; the same note again moves to the end.
- Written through `ws_memory_check()` and `ws_memory_save()` with the flow's person's rights, as the assistant's application (`ws_assist_card_writer()`), else as that person. Read and saved under the lock `pg_ws_notes_…` of the box, so two jobs at one moment keep both notes. Log kind `note` {note}: "Working note written".

## How do jobs read it?
- `ws_assist_notes_with()` adds the entry last to what `ws_assist_memory_given()` hands over, while `notes` is on and the person may read it; another box's notes are not handed over. The record's "Memory read" names it "Working notes (N)" (`ws_assist_notes_read_title()`).
- A note that may repeat words from outside marks the job it is given to: `job-outside-words-mark.md`.

## What is the dismissal offered as a rule?
- At a job's end (`ws_assist_job_settle()`, after `ended`) with a proposal a person dismissed (`status` dismissed, `decided_by` > 0) and `notes` on, `ws_assist_notes_ask_later()` asks the assistant once, after the response has gone, for one rule in a sentence (`pg_ai_chat()`, a model assistant through `ws_model_running()`). Claude is not asked: it has no one-call route.
- An answer (not NONE) is kept as log kind `rule_offered` {rule}: "Rule offered". Nothing goes to the notes yet.
- The done card draws "Make your dismissal a rule?", the rule and "Add to memory" (`ws_assist_notes_card_html()`, `.ws-assist-rule`, amber, before the figures).
- The rule is shown only to who is told the job's words; only a decider of one of the dismissed proposals sees the button (`ws_assist_notes_rule_may()` over `ws_assist_decider_is()` with dismiss); the press (`ws_assist_rule_add`, `ws_assist_notes_rule_add()`) writes it as that person and logs `rule_added` {by}; then the pill "Added to memory".

## What is left out?
- Claude writes no notes (its jobs work over the API, no route for the tool) and is not asked for a rule; app and MCP agents (AB23) neither.

Related: docs/memory/workspace/workspace-flows-assist-box.md, docs/memory/workspace/workspace-flows-assist-card.md, docs/memory/workspace/channel-memory-general.md
