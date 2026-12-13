---
name: maintenance-scan-screens-rows
description: Plan maintenance-scan, the screen in words, part 2: a row at work and its result, the confirm, the Tools row with Clean Up in place, Quarantine and ignored, Schedule, the old places, the Turkish names
priority: 6
---

## What does a row show while it is fixed?
- The row at work: its box off and a spinner in place of the sentence, "Fixing". Then the result in the same place: "Fixed" in teal, or "Could not be fixed" in rose with the reason on the next line.
- Above the list one `.pg-result` when the run ends: "3 fixed, 1 could not be fixed". A row that was fixed leaves the list at the next draw; the head and the row's pill follow at once.

## What does the confirm look like?
- Copied from "Confirm with its effects": `.pg-card-sheet`, a rose icon tile, the title "Fix 3 problems?", under it `.pg-effects`: a `.pg-effect-go` line for each file that is moved or deleted, a `.pg-effect-keep` line "Safe fixes run as they are", a `.pg-effect-info` line "A quarantined file can be put back with Restore". Foot: Cancel quiet, the danger button "Fix 3 problems".
- A group being ignored adds the note field "Why are they ignored?" above the foot; the danger button is off until it is filled.

## What does the Tools row show?
- Closed: grey tile `bi-tools`, "Nothing to do"; amber with the names of what asks for attention ("Clean Up: 4 retired items").
- Opened: the lines as they are drawn today (`pg_maintenance_tools_row_html()`): icon, name with its meta, one sentence, the small button at the right: Table scan "Run", Caches "Clear", CA certificate bundle "Update", Clean Up "Show the list", Storage, Notifications on this device. Each result opens under its line.
- Clean Up opened in place: a `.pg-card-inner` under the line with "To be deleted", the items one a row with a file icon and the path in `font-monospace`, then one line: left "3 files, 1 folder · cannot be undone", right the small danger button "Delete 4 items". Empty: "Nothing to clean up."

## What does "Quarantine and ignored" show?
- Closed: grey tile `bi-archive`; "2 in quarantine · 3 ignored", or "Nothing in quarantine · nothing ignored".
- Opened: the scan's own rows (`pg_security_section_row()`), quarantined first with "Restore", then ignored, dimmed, with the note and "Reopen".

## What does the Schedule row show?
- Closed: teal tile `bi-calendar-check`; "Every day · scans and reports, fixes nothing by itself" with the teal pill "On"; "Every week, on Monday"; "Every month, on the 1st"; "By hand only" with an amber pill "Off".
- Opened: a `.pg-seg` with Daily, Weekly, Monthly, By hand only, and one help line: "A scheduled scan lists what it finds and sends an operations alert. It never fixes anything by itself." Saved by the dialog's Save.
- With Operations alerts off: "Alerts are off: nobody is told." and the quiet button "Open Operations alerts".

## What stays at the old places?
- Updates and maintenance: "The tools moved to Maintenance scan." Firewall and HTTPS: "The Security Scan moved to Maintenance scan." Each with the quiet button "Open Maintenance scan".

## Which Turkish names are given?
- "Bakım taraması", "Sorunlar", "Araçlar", "Karantina ve yok sayılanlar", "Zamanlama", "Şimdi tara", "Seçilenleri çöz", "Seçileni çöz", "Tümünü seç", "Hiçbirini seçme", "Yapılacak bir şey yok", "Sorun bulunmadı", "Listeyi göster", "Listeyi gizle", "Silinecekler".
- Every other sentence through `lang()` with its Turkish by `tools/tr_add.php`; no inner term ("line", "kind", "state row") reaches the screen.

## What does every screen step show in "Screen check"?
- Pictures at 1440 and 390 px, light and dark; the states it added, each named; one picture with nothing wrong.
