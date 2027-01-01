---
name: install-command-line-scheme
description: PG_INSTALL_SCHEME=https: a command line or Docker site recorded on https without a forced redirect; the port rule, over http, why sign-in needs the certificate
module: install_first_day
---

## How is a site installed from the command line recorded on https? (#24310)
- `PG_INSTALL_SCHEME`, `http` or `https` (any case); another value is a named problem, exit 2, nothing written. Not set, `config.url_scheme` is `http://` as before: the command line has no request to take a scheme from.
- It becomes `config.url_scheme` and the installer's `URL_SCHEME`, so the printed panel address, the site's links and its e-mails start with it. The starter site and a `PG_INSTALL_DESIGN=later` site alike. The sample content stores no address of its own.
- With https `PG_INSTALL_HOSTNAME` is required. Docker's `install.sh` then fills in no `localhost:8080`: the web container speaks http, https is a proxy's in front of it.

## What of a port in the host name?
- The scheme's own port is taken off (`:443` with https, `:80` with http), as a browser sends none; the other scheme's port is refused; any other port stays. Without the variable the host name stays as it was given.

## Why does data/config.php get REQUIRE_SECURE_MODE false?
- `https://` in `url_scheme` is Secure Mode itself: there is no column for the one without the other. Alone it sends every http request to https, and behind a proxy not on Trusted Proxies every page is the redirect loop guard's 500.
- The installer cannot prove the certificate, so `install_cli_config_content()` writes the line with a comment, and a `note:` line says it. Taking the line out turns the redirect on.

## What does such a site do when it is opened over http?
- Tried with nothing on port 443: pages and the sign-in screen answer 200. The sign-in form posts to `https://` (`get_login.php`, a Secure Mode site's password never travels over http) and panel redirects go there too, so signing in needs the working certificate. Kept so (2027-01-01): a password over http is the worse harm, and https is asked for on purpose.
- The way back without a certificate: `url_scheme` in the `config` table set to `http://` (tried; the form is relative again). The usage text and the note say it.

Tests: `tests/install_cli_test.php`.

Related: docs/memory/platform/install-command-line.md, docs/memory/waf/waf-secure-mode-query-param.md, docs/memory/platform/proxy-https-trust.md
