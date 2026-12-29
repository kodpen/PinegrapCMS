---
name: likes-contest-hunt
description: Bug hunt of a photo contest and a suggestion board decided by likes (2026-12-28): one vote each, an entry given to its voter, deleted accounts, the end of the voting; fixed, clean, left
module: record_likes
---

## Which story was walked?
- On a sandbox (MariaDB, Turkish, over HTTP): three members vote on entries, the gallery goes by likes, an entry gets its account later, a voter's account is deleted, the voting ends. A suggestion board: a list of the open ones by likes, a Status field that moves one to done or hides it, with the page cache on. Sending an entry, its pictures and its approval: `photo-contest-hunt.md`.

## What was fixed?
- An entry without an account that was given to a member who had liked it kept that like: it counted for good, as the member could neither like nor take back their own. `pg_record_likes_forget_own()` now removes it at the four places that give a record an account: by staff, to another sender, by a set password link, by a payer's link. A new place must call it (`tests/record_likes_test.php` lists them).

## What read clean?
- One like a member from two browsers, and from ten presses at once; the limit of 30 a minute.
- A record not complete, or gone: no like, not in the list. A deleted account's likes go, and its open session is refused.
- Without the script the form comes back to the record. A visitor is sent to sign in, with the way back.
- A suggestion that is done leaves the open list and keeps its likes on its page; a hidden one takes none, and has its number again when it is shown again.
- The page cache: a visitor's kept list and record page show the older number until their time is over, a member always today's. A kept copy holds no token and no other member's like; a visitor who signs in from it comes back to the record and likes it (390 px).
- A personal data erasure, on a sandbox: the export lists the member's likes, the erasure takes them, and the member's own record with the likes others gave it; other members' likes of other records stay.
- An offset page: when likes come between two pages, a record can stand on both or on neither, as in every list that goes by a number.

## What was left?
- The voting had no closing date: it is a setting of its own (`likes_until`, `record-likes-rules.md`).
- No panel screen, submissions export or flow box knows the likes; the list page and the API's `like_count` do.
- Two alike suggestions have no merge: staff delete or hide one, and its likes go with it or stay on it; they are not moved to the other.

Related: docs/memory/designer/record-likes-rules.md, docs/memory/designer/record-likes-page.md, docs/memory/core/record-given-to-an-account.md
