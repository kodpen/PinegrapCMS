---
name: person-status-command
description: /mystatus (/durumum) in a Workspace writing box (PS4): a person sets, clears or reads their own status; the words it reads, the save it shares with the Status dialog, its live line
module: person_status
---

## What does /mystatus (/durumum) do?
- `/durumum dışarıda 18:00 Dişçideyim`: the writer's own status through `ws_person_status_save()`, the Status dialog's save, with its refusals (note over 80 characters, a time beyond a year, no column). Never another person's; an application key never reaches it (the API's run route is the team devices session only).
- `/mystatus clear` (temizle, sil) clears it. Alone it shows the status in force and the words that change it. Every answer is `ephemeral`, to the writer alone; nothing is posted.
- The answer carries `person_status` and `person_status_set`; `send()` in workspace.js hands it to `personStatusKeep()`, so the marks and the account menu's row follow at once.

## Which words does it read? (`ws_person_status_command_read()`, pure)
- First word, the kind (folded with `ws_command_fold()`): müsait, available, free; meşgul, busy; toplantı, toplantıda, meeting; dışarıda, dışarı, out; uyuyor, uykuda, sleeping, asleep; izinde, izin, leave. Any other word is refused with "Write a status first: …".
- Then an optional end: 30m/30dk, 1h/1sa/1saat, 4h/4sa, today/bugün, morning/sabah, süresiz/noend; or a time `18:00`, `9.30'a`, `18:00’e` (with "until" before or "kadar" after dropped), read by `ws_person_status_command_clock_until()` as the next time the person's clock reads it (today, else tomorrow) and sent as the end `at`. No end takes the kind's default (`person-status-rule.md`).
- A typographic apostrophe (`18:00’e`, a phone's keyboard) is read as /remind reads it; before #14361 the time fell into the note and the kind's default end was set.
- The rest is the note, as written. A first word of the note that looks like an end is read as the end.

## Where is it offered?
- Group Plan, after /remind (`ws_command_registry_plan()`, order 127), `where` any: a discussion too. Gate `ws_command_gate_mystatus()`: a team member once `ws_person_status_ready()`. API class `run`: a dry run never sets it.
- `/durumum` is its own name; `/durum` stays the task status command (`workspace-command-status.md`).

## The live line?
- "Will set your status: Out of office · until 18:00 today · “Dişçideyim”" from `ws_person_status_save_check()`, so it never says what the save would refuse; "Will clear your status"; the refusal as a warning; nothing for the bare command.

## Tests and what was not tried?
- tests/person_status_command_test.php: entry, words in both languages, a time in the person's zone, the request through the rule, answers, gate. The order and live lists in `workspace_command_registry_test.php` and `workspace_commands_test.php`.
- Setting, ending and an agent's brief were not tried on dev from the cloud session that wrote it (no dev access); the save, the decode of an ended status and the brief's lines are covered by `person_status_test.php` and `person_status_brief_test.php`.
