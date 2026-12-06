---
name: workspace-composer-send-once
description: One Send of the Workspace composer with waiting files posts one message: a second Send, Enter or tap while the files upload does not post the words again alone (#13293)
---

## Can one Send post the words twice?
- No. The words stay in the box until the first file is posted, so `sendWaiting()` marks them going (`filesGoing`: the channel and the words) until `uploadFiles()` calls its `end()`. Meanwhile `send()` ignores Send or Enter while the box holds those same words; other words typed meanwhile are sent as usual. After a failed upload the file and the words wait for Send again.
- #13293 (owner, 2026-12-04, Chrome on an Android phone): a message with a 460 KB picture was posted, and two seconds later the same words alone. A second Send while the picture uploaded found no waiting file and posted the words as a text message.

## How is it checked?
- tests/workspace_composer_files_test.php, `test_workspace_composer_files_second_send_while_uploading`: under Node, a slow upload and three sends post one message; other words typed meanwhile are sent; a failed picture goes again with its words.
