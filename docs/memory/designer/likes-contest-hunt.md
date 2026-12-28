---
name: likes-contest-hunt
description: Bug hunt of a photo contest and a suggestion board decided by likes (2026-12-28): one vote each, an entry given to its voter, deleted accounts, the end of the voting; fixed, clean, left
module: record_likes
---

## Which story was walked?
- On a sandbox (MariaDB, Turkish, over HTTP): three members vote on entries, the gallery goes by likes, an entry gets its account later, a voter's account is deleted, the voting ends. Sending an entry, its pictures and its approval: `photo-contest-hunt.md`.

## What was fixed?
- An entry without an account that was given to a member who had liked it kept that like: it counted for good, as the member could neither like nor take back their own. `pg_record_likes_forget_own()` now removes it at the four places that give a record an account: by staff, to another sender, by a set password link, by a payer's link. A new place must call it (`tests/record_likes_test.php` lists them).

## What read clean?
- One like a member from two browsers, and from ten presses at once; the limit of 30 a minute.
- A record not complete, or gone: no like, not in the list. A deleted account's likes go, and its open session is refused.
- Without the script the form comes back to the record. A visitor is sent to sign in, with the way back.
- An offset page: when likes come between two pages, a record can stand on both or on neither, as in every list that goes by a number.

## What was left?
- The voting has no closing date. Switched off, the record page takes no like and hides the number too, while a list still shows and sorts by it.
- No panel screen, submissions export or flow box knows the likes; the list page and the API's `like_count` do.
- Not looked at: the kept copy of a page with likes in the page cache, and a personal data erasure, on a running site.

Related: docs/memory/designer/record-likes-rules.md, docs/memory/designer/record-likes-page.md, docs/memory/core/record-given-to-an-account.md
