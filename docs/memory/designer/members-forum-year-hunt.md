---
name: members-forum-year-hunt
description: Bug hunt of a members' forum's first year (Forum and Social templates): topics, long threads, reports, a blocked and a leaving member, search, mails, counts; what was opened, read clean
---

## What was walked?
- 2026-12-24, sandbox: the Forum template installed in Turkish, the Social one in English, both through the installer; four members, an administrator and a moderator with a user's role; 1440 and 390 px. The hunts of the comments code itself: `comment-likes-own-hunt.md`, `page-comments-hunt.md`.

## What was found and is fixed elsewhere?
- A site installed with a template kept no upload folder for its forms' file fields, so members' photos lay in no folder: #19309 (`platform/design-template-install-at-setup.md`).

## What was opened?
- #19359 a disabled member still gets the answer e-mails; #19360 a reply hidden and shown again is mailed again; #19365 the broken picture of a file in no folder; #19364 the answer e-mail does not name the topic; #19366 two untrue texts of the Social template.
- For a decision: #19361 an erased member's topic takes other people's answers along; #19362 the topic's author cannot stop its e-mails. #19363 (members could not correct an own reply) is fixed: [[comments-widget-own-edit]].

## What read clean?
- A topic with a picture, a link, code, emoji, Turkish letters and a 200-letter word on every list, in the e-mails and the feed; the quote in the e-mail.
- 343 answers on 15 pages: the page links, the new answer's own page after sending, an old e-mail link, a page number past the end.
- Three members answering at one moment, a double click on Send: each answer once, the count right.
- Hidden, moved, closed, pinned and shown again: page, home, forum, both boards, tag, feed, My topics and the desk agree; a hidden topic's link says so with 404. The Social template's hidden photo the same.
- A hidden and a deleted reply: count and newest reply. Replies stopped: a form opened before is refused with the reason.
- A disabled member is signed out at the next request. A deleted account: topic and answers stay under the name.
- Search after the index run: i/ı and İ, small and capital letters, an answer on the last page.
- Contact conversation, held guide feedback and its publish, a report and its notes; the moderator's pages with folder rights alone.
- 24 Forum and 19 Social pages at 390 px: no sideways scroll, no open placeholder.

## What was not tried?
- Likes (off in both templates), the other design looks, the dark theme, real mail delivery, a MySQL server (MariaDB only), personal data erasure on the Social template.

Related: docs/memory/designer/design-template-forum.md, docs/memory/designer/design-template-social.md
