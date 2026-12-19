---
name: prototype-comments-hunt
description: Bug hunt of prototype comments (2026-12-19): a blank name or comment of invisible characters, the designer's list past 2,000 rows; what read clean and what was left
module: prototype_comments
---

## What was fixed?
- `pg_proto_comment_plain()` trimmed with `trim()`, which leaves no-break and ideographic spaces, zero width characters and the byte order mark: a guest's name or comment of only those was kept and listed blank. The ends now lose them; a joiner inside an emoji stays. The designer's answer, the approver's name and a verdict's note use the same function.
- #16709 (bug #16707): the trim still kept a value of only a soft hyphen (U+00AD), another format character (U+2061–U+2064) or a blank letter (Hangul fillers U+115F, U+1160, U+3164, U+FFA0; Braille blank U+2800), stored and listed blank. The ends now lose all of `\p{Cf}` and those letters; a soft hyphen inside a word stays (`test_prototype_comments_blank_looking_only_is_empty`).
- `pg_proto_comments_list_of_style()` read the oldest 2,000 rows of a design, so past them a new comment never reached the Comments list or its badge while the presence stamp moved. It now reads every open thread and then the newest resolved ones, 1,000 threads at most, with their answers (`pg_proto_comment_list_pick()`); numbers are counted over all first comments.
- Tests: `tests/prototype_comments_test.php` (`test_prototype_comments_invisible_only_is_empty`), `tests/prototype_comments_designer_test.php` (`test_proto_comment_list_pick_keeps_the_open_and_newest_threads`, `test_proto_comment_list_of_style_reads_the_threads_picked`).

## What read clean?
- The door's gates in order: method, same origin, form token, one 'link' answer for revoked, expired, gone and unknown, the session mark written only past the password and team gates, a team link's role read on every post, "Allow comments", a draft page of the link's own design that the link shows. The ping passes the same gates and writes nothing.
- A guest's answer: only to the first comment of an open thread of the same link and page; node and place from it. A staff answer to a resolved thread takes its resolved state.
- Limits: name 60 and text 1,000 characters counted as characters (the viewer's maxlength counts UTF-16 units, so it never lets past more); the burst after the field check; 200 open guest comments a link.
- Escaping: the designer list (`esc()`), the viewer (`textContent`), the bell (`h()`), the task (`pg_proto_comment_task_words()`), the webhook payload (`pg_proto_event_words()`).
- Deletes: every designer design delete path calls `pg_proto_comments_delete_design()`; a thread delete takes its answers and the bell rows; Delete comments checks the link is the design's. The badge and the Open tab count the same `open` numbers.
- "Make a task" twice opens two tasks, as decided (P16).

## What was left?
- The viewer reads one page of one link oldest first, 2,000 rows (`pg_proto_comments_of_link_page()`); past them its newest comments are missing. Out of reach in practice: 200 open guest comments a link.
- The bell goes to the link's maker whatever their role is now; a maker no longer a designer gets a line to an editor they cannot open.
- The bell line keeps the page's name when it was written; a page renamed later shows its old name there (the list reads the name now).

Related: docs/memory/designer/designer-prototype-comments-door.md, docs/memory/designer/designer-prototype-comments-list.md, docs/memory/designer/prototype-approval-hunt.md
