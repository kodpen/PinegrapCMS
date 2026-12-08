---
name: poll-box
description: The poll box (pollNode(), AQ3 #9647): three shapes and their rule, option parts, "Other" words, taken back, asked again, the asker's actions; the New poll form's parts and channel pictures
---

## Which shape does a poll box take?
- A question with a picture of its own takes a fourth shape, `question`, whatever the options carry (`poll-question-picture-box.md`). Otherwise `pollShape()` in `assets/js/workspace.js`, by what the options carry: `split` (one large picture beside the options) when the poll is single choice, has no "Other" row and every option has a picture; `rows` (a picture on each row that has one) when any option has a picture otherwise; `text` when none has.
- The card carries `ws-poll-shape-<shape>` (`ws-poll-split` is the inner picture-and-list grid). The rule fits the three boxes of the approved drawing (`agent-questions/drawing.html`). The agent question's box shares `pollShape()`, `pollOptionText()` and `pollPictures()` (`poll-agent-question-box.md`).
- `split`: the large picture follows the row pointed at or focused, starting on the reader's choice, else the recommended option, else the first. It opens the image viewer over the poll's pictures (`pollPictures()`); a row's thumbnail opens it too without ticking the row. Under 576 px the picture stands above the options.
- The viewer holds each picture once; two or more put the count mark on the figure, fixed as the rows change (#10023, `poll-question-picture-box.md`).

## What does a row show?
- A soft bar (`--pg-quiet`) the result fills; choice and winner an inset line (WC1). Label, description, links (new tab, noopener); "Recommended" (`pg-pill pg-tone-blue`), faces and count in `.ws-poll-meta` at its end. Under 576 px or 30 rem a meta with a pill or faces (`.ws-poll-meta-rich`) takes its own last line (messages 4045, 4093).
- The "Other" row lists the voters' words with their names (none in an anonymous poll). Ticking it opens a words field ("Write your own answer") with Send under it; it is not sent without words. The reader's own words (`my_text`) fill it again.
- A poll made before has no parts: it draws as the `text` shape, counted and closed as before.

## Which states and actions does the box draw?
- Edited: the question message's own "edited" mark.
- Head and foot are the channel cards' (`cardHead()`, `.ws-card-foot`, [[workspace-channel-cards]]); the agent question's too.
- Taken back (`withdrawn`): head and options greyed (`.ws-poll-withdrawn`), "Taken back" in place of the closing time, the foot "The asker took this poll back."; no vote.
- "The earlier poll" (`again_of_message`) and "Asked again" (`asked_again_message`) buttons jump between the polls of one question.
- Under 576 px beside the asker's Close or menu (`.ws-poll-foot-tight`), plain foot buttons show only their icon, the label their name (message 4093).
- The foot is one line. The voter's "Take back my vote", "See the result", the poll links and the asker's Close stay in the open; the asker's Edit (`can_edit`), Ask again (`can_ask_again`, only on the newest box: not once `asked_again_message` is set) and Take back the poll (`can_withdraw`, asked first) are one three-dot menu at its end. Architect, message 4045.
- Ask again opens the form filled from the poll (`ws_poll_again`), without a closing time since none is carried.

## What does the New poll form offer?
- `pollForm(defaults, onCreated, editing, again)`. Each option has a fold (sliders button) with its description, picture, up to three links and "Mark it as recommended" (one per poll); an "Add an "Other" option" switch adds the words row, locked once it has votes.
- Options go as objects (`label`, `description`, `file_id`, `links`, `recommended`, `other`), on a change with their `id`, so a cleared part is cleared.
- An option's picture is chosen from the pictures posted in the channel (`ws_channel_files`), never uploaded or drawn inline: the message payload's `file.id` names it. The question's own picture is uploaded in its "Question picture" field (`poll-question-picture-box.md`).
