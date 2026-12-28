---
name: flow-assist-abilities-hunt
description: Bug hunt over what an assistant in a flow can do beside changing records (documents, designs, live pages, tasks, drafted posts, bulk changes) - fixed, walked and right, not walked, left (#22806)
---

## What was fixed?
- A bulk change sent again to correct it added up with the first: 10 % then 5 % wrote both, and both counted in the limit. It takes the first's place (`workspace-flows-assist-bulk.md`).
- A reply under the card replaced every waiting bulk change of that kind of record: only the one of the same records and field goes.
- A bulk change approved after all its records were deleted left the box by "Changed": now "Rejected".
- A failed job that had changed a live page was tried again and changed it twice (`workspace-flows-retry-waiting.md`).
- New tasks and bulk changes were one unnamed row in the outputs, without a link: a row each.
- A trial met neither "Made things a run" nor, with bulk changes, the most changes (`workspace-flows-assist-trial-guard.md`).

## What was walked on a sandbox and is right?
- With a stand-in for the model: "Made things a run" at the limit and over it, in one turn and over several, the same document asked twice; a job with nothing to do; a job that fails after making; a card that waits while the next run starts; a bulk change with one record deleted, and one of 50 products; Approve all by a decider who may not apply it; a run by hand for a deactivated person (refused).
- Without Imagick `draw_picture` and `draw_canvas` say so and the job goes on; the post is drafted without a picture.

## What was read only, or not looked at?
- Read: live pages, 3D drawings, `assist_tools_api.php` (Claude and an app agent).
- Not walked: a picture drawn and put into a post, a page's banner redrawn, mail sorted into tasks, a right lost in the middle of a run, starts by schedule, record and another flow, the API walk.
- Not read: `assist_making_server.php`, `assist_picture_card.php`, `assist_picture_file.php`, `assist_readers.php`, `assist_told.php`, `assist_second.php`, `assist_list.php`.

## What was left?
- Approve all says "1 change applied" for a bulk change that wrote nothing; the row itself says "Not applied" (`ws_assist_decide_each()`, #22826).
- A trial lists a corrected bulk change twice under "Would change".
- A process that dies between saving a drafted post and noting its number writes the post again on the next try: read in the code, not seen.

Related: docs/memory/workspace/workspace-flows-assist-abilities.md, docs/memory/workspace/workspace-flows-assist-work.md, docs/memory/workspace/flow-assist-box-hunt.md
