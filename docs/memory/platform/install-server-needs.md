---
name: install-server-needs
description: The installer on a server whose PHP is too old or lacks an extension: a page that names it, before anything is loaded or written; which extensions, what an existing site is let through for
module: install_first_day
---

## What does the installer answer when PHP lacks something it needs?
- 503 with a short page, Turkish or English, that names each missing extension or says that PHP 7.1 or later is needed, and what to do. On the command line the same as text and exit status 1. No path and no version of the software.
- `install/index.php` asks at its top, before `data/config.php` is written; `includes/install/server_needs.php` is loaded on such a server only. Before (2026.11.0 and older), its own "Server check" was never reached: `mb_internal_encoding()` and `mysqli_report()` ran 1,200 lines above it, and the answer was an empty 500.

## Which extensions are asked for?
- `mysqli`, `mbstring`, `json`, `session`: without one no address of the installer opens. `ctype`: the screen opens and the installation breaks off half way (`ctype_space()`). `openssl`, `curl`: the README's requirements; the installation itself ends without them.
- Not refused: `gd`/`imagick` and `zip` (the server check of the Language step says so), `iconv`, `dom`, `xml`, `simplexml`, `fileinfo`, `tokenizer`, `intl`. A whole command line installation on PHP 7.1 ends well without any one of `iconv`, `dom`, `xml`, `simplexml`, `fileinfo`, `tokenizer` (tried 2026-12-30).
- A site that is there (`data/config.php` holds more than the PHP tags) is let through without `openssl` or `curl`: its pages open so, and its upgrade is not stopped.

## Why does install/index.php hold no "??"?
- A PHP older than 7 reads the whole file before it runs its first line. Both files stay readable for PHP 5.6 (`php -l` there); `tests/install_server_needs_test.php` refuses the newer signs. `router.php` and `init.php` are not: there the site's own address is a parse error on PHP 5, only the installer's address answers.
- The texts are in the file and not in `lang()`, which needs `json` and PHP 7.

## And the ordinary site?
- A new folder's own address goes to the installer without `mbstring` too: `router.php` sets the encoding after that. `/pinegrap/` (`init.php`) still ends in a 500 there.
- An installed site moved to a host without `mbstring`, `mysqli` or `ctype` answers an empty 500 at every address but the installer's, which names what is missing (tried on PHP 8.6). Without `curl` its pages open.

## How is it tried?
- The newest PHP: `php -n` with `-d extension=` for all but one. PHP 7.1: `alpine:3.7`, whose `php7-*` packages hold `json`, `session`, `ctype` and `openssl` apart; the official image has them built in.

Related: docs/memory/platform/install-screen-frame.md, docs/memory/platform/install-command-line.md, docs/memory/release/release-rehearsal.md
