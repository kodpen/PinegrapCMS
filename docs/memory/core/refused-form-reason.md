---
name: refused-form-reason
description: Which reason a refused form or sign-in gives (server could not keep the session, no cookie, session ended), how a full or unwritable session folder is found, and where the administrator reads it
module: request_scheme, auth, content, system_status
---

## Which sentence does a refused form give?
- `validate_token_field()` and `require_cookies()` print `pg_session_refusal_page($_COOKIE)` (`includes/fn/request_scheme.php`); JSON endpoints use `pg_session_refusal_message()`, which asks the same questions in the same order:
  1. the server cannot keep a session: the administrator has to look at it (no path, nothing of the server);
  2. no cookie came at all: cookies are needed, and inside another site the page is opened in its own window;
  3. else the session expired or the person signed out.
- The server is asked first: without a session the browser may have no cookie to send, and would be told to allow cookies.
- Before: any missing session cookie read "cookies are disabled", and a full session folder read "your session expired" at every sign-in (#18036, #18057).
- Every case keeps the "Go back" link: the browser still holds what was typed. The page does not advise a reload first.
- Social sign-in (`pg_signin_finish()`) gives the server's sentence too when its pending sign-in was lost that way.

## How is a server that keeps no session found?
- `pg_session_store_failed()`, asked only after a refusal: `pg_session_store_keeps()` writes a mark, closes, reopens and reads it.
- `session_write_close()` is no test: on a full disk it answers true, and `session_start()` succeeds with an empty file. A folder that takes no file fails `session_start()`.
- It answers false (not known) on the command line, under `PG_NO_SESSION` and once the headers have left, where a session cannot be opened again.

## Where does the administrator read it?
- Site Log, user SYSTEM, with the folder: at most one line a day for a place (`pg_session_store_report()`). The log row is itself the once-a-day record, found by the untranslated `session.save_path: <folder>`; a state file in `data/temp` could not be written on the disk that is full.
- A handler other than files is named without its save path, which may hold a password.
- System Status, chip "Sessions" (check `Session Storage`, red, weight 12): only while a line of the last day exists and the folder still refuses an 8 KB file. It goes at the next reading once there is room.
- Not an operations alert: no bell row or e-mail is sent.

Tests: `tests/refused_form_reason_test.php`.
Related: docs/memory/platform/visitor-blocks-cookies-hunt.md, docs/memory/platform/disk-full-hunt.md
