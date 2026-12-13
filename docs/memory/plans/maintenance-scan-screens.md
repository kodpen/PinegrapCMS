---
name: maintenance-scan-screens
description: The screens of the plan maintenance-scan in words: the section's head, the Problems row with its tick boxes and Fix the selected, the confirm, the Tools, Security Scan and Schedule rows
priority: 6
---

## How is the section put together?
- Site Settings, heading "Running the site", after "Updates and maintenance": "Maintenance scan". A settings pane by `ui/screen-composition-rules.md` [Settings pane]: a purpose line, the head, then folded rows, one open at a time: Problems, Tools, Security Scan, Schedule.
- Purpose line: "Checks the site's health, files and security in one scan and lists what needs attention."
- The dialog's Save stays the pane's one filled button; it saves the Schedule only. Every other button is `type="button"` with `no-submit`.

## What does the head show?
- One line of state [Result line]: "Last scan today 03:00 · 26 checks, 6,515 files · 8 problems"; "Not scanned yet"; "Scanning now: files, 2,140 so far". Beside it the quiet button "Scan now", turned off while a scan runs.

## What does the Problems row show?
- Closed: "8 problems · 2 high" with the pill of the worst open severity, or "Nothing to do" with a teal pill. A high or critical problem opens it.
- Opened: list rows [Settings pane, its MCP servers row], worst first, then the tools' lines. Each row: a tick box, the severity pill (Critical, High, Medium, Warning, Tool), the title, the place in a second line, and at the right what the fix does in a few words ("Cleared", "Rewritten", "Moved to quarantine", "Ignored").
- A row opens to its detail in place: the reason, "What to do", when it was found, and for a tool its list (the files Clean Up deletes, the rules that are missing, the folders that refuse a write).
- Safe fixes come ticked; a fix that moves a file, or changes a key, an account or a setting, comes unticked. A row the person may not fix, or with no fix, has no tick box and says who can or where.
- Above the list: "8 problems · 4 selected", "Select all" and "Select none" as quiet links, and "Fix the selected (4)", turned off at 0.
- At 390 px a row stacks: tick box and title, the place, the fix's words.

## What does "Fix the selected" do on screen?
- When a ticked row moves or deletes a file, or changes a key, an account or a setting, a confirm opens first [Confirm with its effects]: it names each such row and what happens to it, and says a quarantined file can be restored. Its danger button is "Fix 4 problems"; Cancel is quiet. Only safe fixes ticked: no confirm.
- The rows then run one after another: a spinner on the row at work, then its result in place of the fix's words, "Fixed" teal or "Could not be fixed" rose with the reason under it. A row that was fixed leaves the list at the next draw.
- At the end one result line above the list: "3 fixed, 1 could not be fixed".

## What do the moved rows look like?
- Tools: the lines it has today (`ui/settings-maintenance-tools.md`), each with its own button. Closed line as today.
- Security Scan: the findings list with Quarantine, Ignore, Restore and Reopen a row at a time, the quarantined and ignored ones under the open ones (`waf/security-scan-section.md`). Closed line as today.
- At the old places, in Updates and maintenance and in Firewall and HTTPS, one line each: "The tools moved to Maintenance scan." and "The Security Scan moved to Maintenance scan.", with the quiet button "Open Maintenance scan".

## What does the Schedule row show?
- Closed: "Every day", "Every week, on Monday", "Every month, on the 1st" or "By hand only" (amber pill).
- Opened: the choice as a segmented control [Tabs with a state]: Daily, Weekly, Monthly, By hand only; under it one help line: "A scheduled scan lists what it finds and sends an operations alert. It never fixes anything by itself."
- With Operations alerts off the line adds "Alerts are off: nobody is told." and the button "Open Operations alerts".

## Which Turkish names are given?
- The section is "Bakım taraması", the button "Seçilenleri çöz".
