---
name: session-per-install
description: An install in a subfolder keeps a session of its own: the cookie name and path, the install mark in the session, and the function every session opener calls
---

## Which session does an install use when several share a host?
- Its own. An install in a subfolder names the session cookie after its folder (`<the server's name>_<ten letters and digits>`) and gives it the folder as its path.
- An install at the root of the host keeps the server's name (`PHPSESSID` unless the server says otherwise) and its path. Nothing changes there.
- An install whose folder does not stand at the start of the visited address (a rewrite hides it) still has the name of its own; the cookie's path then stays as the server gives it, as the browser would not send it back otherwise.
- The name does not change with the letter case the address was typed in.

## What is the mark in the session?
- `$_SESSION['pg_install']`, a hash of the software folder on the disk. A session is read only by the install whose mark it carries; one with another install's mark is left as it is and the visitor starts an empty session.
- A session without a mark is taken as the install's own and gets the mark.
- The mark is no content: the page cache still counts such a session as an anonymous visitor's.

## How does a new entry point open the session?
- `includes/fn/session_install.php` holds the rule. `pg_session_install_cookie()` sets name and path, `pg_session_install_open()` opens the session and checks the mark. No file calls `session_start()` on its own.
- Both run before the database and load nothing else, so `get_file.php` and the installer use them too.
- Code that needs the cookie's name asks `session_name()` after `pg_session_install_cookie()`, never a fixed `PHPSESSID`.

## What does the update to it cost?
- In a subfolder, the sessions open at the update end once: people sign in again. At the root nobody notices.

## Which cookies are still the host's?
- The other cookies keep their path and name; only the session's changed.
