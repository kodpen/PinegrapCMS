---
name: site-keeper-screen
description: Site keeper, its screens in words: the empty state, the three set-up steps with the permission, then the status band, Duties, Waiting wakes, Runs, Notebook, Permission, Report
---

## Where is it?
- Workspace › Assistants gets the row "Site keeper"; the screen is `site_keeper.php`, drawn from the Design examples screen (`ui/screen-composition-rules.md`). Administrators only.

## What shows before a keeper is set up?
- The empty state: one sentence saying what a keeper does, and "Set up the site keeper".
- Step 1 "Assistant": the site's assistants as rows, each with its security test's state; one that has not passed shows "Run the test" and cannot be picked.
- Step 2 "Duties": ready duties as chips ("Watch the site", "Write a blog post", "Follow the orders", "Answer the comments", "Watch security") that fill the text box, and the box where the person writes or changes them in their own words; under it "Voice and limits" and "Quiet hours". "Continue".
- Step 3 "Permission": the keeper's plan, one card a duty: "What I do", "When I wake", "What I read", "What I change" (level by area), tier 3 kinds as lines in the warning tint with a switch each, "Sources", the day's estimate. Under the cards: "Emergency steps" (switch rows), "Report to" (addresses), the keeper's share of the day, "Try for a week first" (on). "Allow and start" filled, "Back" quiet.
- A duty the keeper cannot do shows its reason on its card and is left out of what is allowed.

## What shows once it runs?
- A status band: On or Paused (a switch), the assistant's name, the next wake, today's use of its share as a bar; in the trial week a line "Trying: nothing is changed until <day>" with "Start now".
- "Duties": a row a duty with its rhythm, last run, result pill and worth of the week, "Run now", "Pause", "Change" (opens step 2 for that duty; only the difference is asked).
- "Waiting wakes": the single wakes the keeper set, with time, duty and note, each with "Remove".
- "Runs": the log, newest first; a row opens what it read, changed, refused and did not do, with "Undo this run" and "Why?" while it can be undone, and "Add to the permission" on a "Not done" line.
- "Notebook": the pages with their size against the ceiling, each line deletable, "Removed lines".
- "Permission": the plan as allowed, who allowed it and when, "Change", "Remove the keeper".
- "Report": addresses, at once or summary, daily or weekly, "Send a test mail".

## What holds on a phone and in the dark theme?
- The cards stack, the log's row keeps time, duty and result; no sideways scroll at 390 px; both themes by the look's own tokens.

## Which texts?
- Every label through `lang()`, added with `tools/tr_add.php`; the keeper's mails by the site's mail templates in the site's language.
