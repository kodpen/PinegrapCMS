---
name: untried-work-hunt
description: Hunt of 2026-12-28 (#22687) on what the PRs since 14 December said they had not tried, outside the shop: tried and good on a sandbox, the eight faults mended, what stays untried
---

## What was looked at?
- 5,151 PRs merged since 14 December, 8,900 lines under "Could not verify" and the like. Left out: the shop (3,465, another hunt), a real provider, model, phone or browser (1,089, the list in `workflow/untried-work-for-tester.md`), PHP versions and CI (487), the Site keeper (88). The rest was sorted by harm; the upper part of that list was read, the lower part was not.

## What was fixed?
- The erasure letter said the law keeps comments and team rows: `core/privacy-request-answer.md`.
- An erased person's name stayed in the flow runs they had started: `core/contact-holders-flow-runs.md`.
- The Forgot Password link of a German mail opened the page in the site's language: `core/outside-mails-language.md`.
- Edit User opened while a folder was in the Recycle Bin took the user's rights on it once it was back: `core/records-restored-from-bin-hunt.md`.
- A correction's restore file imported "as it is" added copies: `ui/record-import-screen.md`.
- A flow's e-mail with a page that cannot be drawn stopped the scheduled job; an automatic campaign with one ended a visitor's form in an error, and the flows behind it never started: `workspace/flow-mail-campaign-hunt.md`.
- Two colons after "Your password must contain at least" in German.

## What was tried and is good?
- Privacy: information answer with its link, a new link, a withdrawn one; "Erase and send" for a member with a topic, comments, a flow, a scheduled message and a channel.
- Forum: topic, comments, watcher mails. Edit Page, Edit Submitted Form and Create Page by a basic user: only the changed columns change.
- Data tables as Gallery, Calendar and Board for a view-only reader; the Share window; a poll that tags a private channel, read by an outsider.
- A flow's Quick setup for a basic user at 1440 and 390 px, up to its summary, not saved.
- German: the proof of an address, in the same and in another browser.
- API: an account created and deleted while its flow waited (the box says why it stopped); a submission with a hidden required question.
- Duplicate Folder with a form and its confirmation page: the copies name each other. The File Manager's own copy was not tried.
- Import Users from a workbook (a zero date, leading zeros, Turkish letters, refused addresses named); submitted forms added, corrected and put back.
- Site search and the photo gallery for a visitor without access: nothing of the private page or album. The tag cloud gave no answer without a page around it.

## What is a trap of the sandbox?
- Mail links carry no `?t=` code there: the host has a port.
- The mail program must be a stand-in for the web server and for each job run by hand.

## What stays untried here?
- Membership and passkey code mails in German, the clock in a form's e-mail, a reminder moved over the API, Workspace guests.

Related: docs/memory/workflow/untried-work-for-tester.md, docs/memory/workflow/bug-hunt.md
