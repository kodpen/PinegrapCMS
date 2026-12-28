---
name: site-keeper-lifecycle
description: Site keeper, its life: the first day and the site's profile, languages, the calendar, an assistant out of reach, the permission's history, removal, what leaves the site, how long things are kept
---

## What happens on the first day?
- After "Allow and start" the keeper reads the site once (its pages' summaries, its menu, what it sells, its languages, the voice of its texts) and writes "About this site" to the common notebook page. A person reads and corrects it on the screen; a corrected line is never overwritten by the keeper.
- The team is told: one Workspace message that the site has a keeper, what it may do and where its runs are seen.
- A site that updates the software gets no keeper by it: nothing runs until an administrator sets one up.

## Which languages?
- It writes for visitors in each language the site has, as a translation of its own text through the site's translation, never a second article of its own for each language.
- It writes to the owner in the panel language of the report's reader, and to a customer in the language of that customer's record.

## Does it know the site's calendar?
- "Calendar" on the screen: days a person marks (a campaign, a holiday, a closed week, a launch). Duties read it: no article on a closed day, more watching in a campaign, quiet hours for a whole day.
- Wakes follow the site's clock; an hour that a clock change skips runs once at the next hour, and one that comes twice runs once.

## What if the assistant cannot be reached?
- A provider that does not answer is not the duty's failure: the run is tried again later with growing gaps and does not count towards the three failures that pause a duty. After a day without the assistant the owner gets one mail.
- The watch that needs no assistant (the site's own alerts and their mails) goes on.

## Who changed the permission?
- "History" under "Permission": every change with who, when and the difference, kept as long as the keeper. The keeper's own acts are never in it, since it cannot change its permission.

## What happens when the keeper is removed?
- "Remove the keeper" stops every run at once and removes the waiting wakes. The duties' texts, the notebook and the log stay for 30 days ("Removed keeper", readable, "Download"), then their words are deleted; the runs' rows stay, emptied, with number, times, state and figures, as an Undo reads them, and leave with the run log's own days. Changes already made stay, with their Undo while it lasts.
- A new keeper starts with an empty notebook unless a person chooses "Keep the notebook".

## What leaves the site?
- The permission step says it in one line a duty: to which provider the duty's texts and which kinds of records go. A person who does not accept that does not allow the duty.
- Nothing goes to a provider other than the keeper's assistant and the outside sources the permission names.

## How long is what kept?
- The run log 180 days, the journal as the site's rule for it, "Removed lines" 30 days, mails as the site's mail log; all settings. "Download" gives the log as a file for an audit.

## How are the steps tested without a provider?
- A stand-in model with fixed answers runs every gate, check and refusal in the tests, so CI needs no key. A real provider is tried on a sandbox, by `site-keeper-before-start.md`.
