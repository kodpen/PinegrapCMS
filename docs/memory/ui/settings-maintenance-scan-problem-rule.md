---
name: settings-maintenance-scan-problem-rule
description: Maintenance scan, the rule its list keeps: what counts as a problem line (only what a check found wrong, never a tool with nothing wrong), its fields, its fix kind, what is one line
priority: 6
---

## What is a problem line?
- Only something a check found wrong at this scan. Owner (2026-12-13), of a drawing that listed "Caches" and "Server rules" among eight problems: "önbellek ve sunucu kuıralları nasıl 8 sorundan birisi olabilir", "bunlarda sorun yokken bile sorun diyor aptal bir sistem gibi" (`workflow/decisions-made-product-229.md`).
- A tool is never a problem. Clearing caches, the table scan, Storage and "Notifications on this device" live in the Tools row as buttons and are never listed or counted.
- With nothing wrong there is no line: the Problems row says "Nothing to do" and the head "No problem found".

## Where do the lines come from?
- A System Status check in fail or warn (`get_system_status_checks()`), never a healthy one.
- A tool only through its check: server rules with missing rules, folders or files that refuse a write, a missing or old CA bundle, a table the deep check found broken.
- Clean Up only while a retired release file exists on the disk (`pg_clean_up_file_list()`). Files in `data/temp` alone are never a problem: they are always there.
- An open Security Scan finding (`security_finding`, state open). Quarantined and ignored ones are not problems, nor is a finding of an info kind (below).

## Is a new application key a problem?
- No. `api_key_new` is an info kind (`pg_security_info_kinds()`): no line, no count in the head, the Problems row, the warning or the Firewall card, no checkbox, no Ignore.
- The head says it instead in one quiet line, "{N} application keys were created in the last 30 days" ("1 application key was created…" for one), a link to Application Access (`api_settings.php`); no key, no line. Counted from `api_apps` (`pg_security_new_key_count_now()`), shown to roles 0-2.
- Owner (2026-12-19): "Do not count it as a problem, make it an info line": a key the team created is expected work, not a fault; it stays visible as information (agent channel message 4314, PR #16876).
- The new Administrator or Designer account stays a problem.

## What is one line?
- A check and the tool that repairs it are one line: the check's words, the tool's fix.
- More than three open findings of one kind are one line with their count ("7 Designer accounts were created"), opened to the single findings.
- The count in the head, the row and the alert is the number of lines, the same number everywhere.

## Which fields does a line carry?
- `id` (stable between scans: source, key and place), `source` (`check`, `tool`, `security`), `severity` (critical, high, medium, warning), `title`, `place`, `found_at` (the first scan that saw it), `fix` (kind, the sentence of what it does, the role that may run it), `where` (for kind `none`: the Site Settings row or the screen that settles it).

## Which fix kind does a line get?
- `safe`, ticked when the list is drawn: the fix can be run again and loses nothing. Server rules repair (a copy of the file is kept), write permissions repair, CA bundle update, table repair.
- `asks`, never ticked by the screen: it moves or deletes a file or changes a record a person made. Quarantine, Ignore, "Turn it off", Clean Up's delete.
- `none`, no tick box: a person decides elsewhere (a trusted proxy, the PHP version, a password rule, a backup, an update). The line says in place what is wrong and names where it is settled.
- The kind is one map in the module, keyed by check key, tool key and finding kind. A test fails for a key with no entry, so a check or a rule added later cannot be left out.

## What never happens?
- A fix without a tick in the same request; a fix from a scheduled run, the API or MCP; a tick on `file_server_config`; a line for a healthy check; a count that differs between two places.
