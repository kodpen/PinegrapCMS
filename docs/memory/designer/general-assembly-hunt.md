---
name: general-assembly-hunt
description: Bug hunt of an association's general assembly (2026-12-25, #20724): one answer a member, a saved form sent late, a vote from two devices; what read clean, what a voting module would need
---

## What was the walk?
- An association's yearly assembly: the invitation to members with paid dues, their answers and proxies, the desk at the door, the votes, the result page, the minutes, the change of the board, a member who leaves.

## What was fixed (#20724)?
- A form that takes one answer per member stored one answer for each device posting at the same moment (`form-one-answer.md`).
- A form saved for later could be sent after the form was switched off, and as a second answer (`form-one-answer.md`).
- A Workspace poll counted a person twice who voted from two devices at once, and could store a vote after the closing had counted (`workspace/poll-vote-write.md`).

## What was tried and read clean?
- A member whose membership ended last week: the form, the page of an answer they once sent, and saving a change to it are all refused; the page names the day it ended.
- Two sessions voting and closing at the same moment: the result agrees with the stored votes.

## What read clean in the code only?
- An anonymous poll's voters: not in the message, the channel export, the API, the timeline or the open items; a voter sees only their own vote.
- An approval (the minutes signed by several people): each person's answer is taken once.
- Export of contacts: it holds the postal addresses and the mail status, so the letters can be addressed from it.

## What was not walked here?
- The campaign's sending, members' files, tickets at the door, page scheduling, notes, panel roles and personal data: their own hunts are the source (`commerce/association-dues-hunt.md`, `commerce/event-day-door-hunt.md`, `designer/page-revisions-schedule-hunt.md`, `core/rights-changed-while-signed-in-hunt.md`).

## What was left?
- A sent answer can still be changed by its sender after the form is switched off: issue #20730.

## What is missing for an assembly?
- There is no voting module. A form names its sender in the list and the export, so it is no secret ballot; an anonymous poll hides the voter on every screen but keeps the voter's id in `ws_poll_votes`, shows counts while it runs, and reaches only Workspace members and room guests.
- A module would need: proxies with a cap a person, the proxy's vote counted for its giver, the quorum of present and represented members, a second date when it is not reached, who voted stored apart from what was voted, a closing hour for a form, and a result kept back until the close.

Related: docs/memory/designer/form-one-answer.md, docs/memory/workspace/poll-vote-write.md, docs/memory/commerce/association-dues-hunt.md
