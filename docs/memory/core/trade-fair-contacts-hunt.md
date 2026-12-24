---
name: trade-fair-contacts-hunt
description: Bug hunt of one story (2026-12-23, #19087): three hundred contacts from a trade fair, from the stand's form and two imports to leads, mails, a merge and the counts; what was fixed, read clean, left
module: contact_group_joined_once, contact_merged_into, audiences
---

## Which story was walked?
- Tried on a sandbox: a file of 300 people (Turkish letters, five phone spellings, 30 without an address, five wrong ones) imported, corrected and imported again in both modes; a stand form filled by people who are in the file and one who is not; a group with a "joined a group" profile; a group filled by rules for those who did not answer; notes and tasks about a lead; two leads merged, then every duplicate merged; kiosk mode with a campaign address.
- Read only: handing a task over, the sales quote and order of a lead, Lead sources, SMS consent by phone spelling.

## What was fixed?
- The follow-up to "did not send the form" went to somebody who had answered: the form made a contact of its own (`audiences-did-not.md`).
- The thank-you of the "joined a group" profile went twice to a person imported again, or on file and at the stand (`contact-group-joined-once.md`).
- A sign-up link pressed after the contact was merged was refused and the yes lost (`contact-merged-into.md`).

## What read clean?
- After 271 merges no "no" had become a yes. The group's members, the rule count, the recipient pick and the campaign screen's two counts agreed (366 members, 271 with an address, 181 opted in).
- A second import in "unique addresses" mode mails only the corrected people and known contacts that join a ticked group for the first time.
- Kiosk mode starts each visitor afresh at the form's address with its campaign.
- Two leads with an ERP account each, so with a quote each, are not merged and it is said (`contact-merge-refused.md`).

## What was left?
- #19145 a Workspace text about a merged contact reads "Deleted record".
- #19148 the note of the merged contact is lost when both have one (a decision).
- #19150 of several hundred joins at once only 60 start a flow (a decision).
- #19151, fixed in #19645: in "unique addresses" mode known people join the chosen groups and rows without an address are counted (`contact-import-member-update.md`).
- #19152 an address typed into Create Campaign becomes an opted-in contact; after #19003.
- The contact list has no column or filter for leads nobody follows: "Followed by" is on Hot Contacts only.

Related: docs/memory/core/import-contacts-hunt.md, docs/memory/core/contact-merge-hunt.md
