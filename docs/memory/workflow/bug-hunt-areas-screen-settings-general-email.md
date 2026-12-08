---
name: bug-hunt-areas-screen-settings-general-email
description: Screen hunt of Site Settings › General, Communication and E-mail (E-mail sending, Mailboxes) on a sandbox (2026-12-08): five faults fixed, what read clean, what was left
---

## What was looked at?
- The panes of `includes/settings/general.php`, `contact.php`, `email.php`, `mail_sending.php`, `mailboxes.php` and their saves, as pages (`settings_<key>.php`) and in the settings dialog, at 1,440 and 390 px, light and dark, every folded row open, the ways sheets and Add a mailbox. Test: `tests/settings_general_email_hunt_test.php`.
- States tried: an empty Support E-mail Address, the longest organization name, a failed save in each pane (a bad address, a way without its account, a port of 99999, a blank number box).

## What was fixed?
- General › Site address: a Hostname pasted from the browser ("https://example.com/") was stored with its slash or path, doubling the slash of every link built from `HOSTNAME_SETTING`. The save keeps the host and port (`pg_general_hostname_posted()`).
- General › Organization: the Support E-mail Address was checked trimmed and written as typed, so a pasted blank went into every From. Written trimmed.
- E-mail sending › Send a test: with no Support E-mail Address it read "The test goes to ." and the button sent to nobody. The card names the field with a link to General (`pg_mail_test_recipient()`), and the test is refused with that reason.
- E-mail sending › Sending domain: with no sending domain its first line read "The DNS records of - that tell …". It speaks of the sending domain.
- Communication › Chat on the site: Images per conversation was clamped to 1–20 (blank saved 1). Refused with the box marked (`ui/settings-refused-not-clamped.md`).

## What read clean?
- No PHP warning, no console error, no horizontal scroll on any pane or sheet at either width or theme; the fold lines cut with an ellipsis.
- Failed saves: the field marked, its row (or its ways sheet) reopened, the typed values kept; the campaign job switch opens Max. a run.
- Mailboxes: the rows with no box, Add a mailbox's first step at 390 px.

## What was left?
- Choosing "Not chosen yet" under What is this site for? keeps the purpose chosen before (`pg_launch_journey_stored_change()` takes only a listed purpose); left as it is.
- Campaign mail's switch still uses the old `div.switch` beside a tile, and the DKIM selector/domain box cuts the domain at 390 px (style, not a fault of this hunt).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/ui/settings-mail-sending-rows.md
