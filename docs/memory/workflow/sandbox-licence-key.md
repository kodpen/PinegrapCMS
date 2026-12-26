---
name: sandbox-licence-key
description: PINEGRAP_LICENSE_KEY: how tools/setup_sandbox.sh gives a sandbox a Pinegrap licence key for a real answer from Pinegrap AI or 3D, and what a worker never does with the key or that sandbox
---

## How does a sandbox get a licence key?
- The owner sets the environment variable `PINEGRAP_LICENSE_KEY` in the cloud environment and deletes the key when the work is done. The owner alone does both: no session asks for a key, sets one or replaces it.
- `tools/setup_sandbox.sh` saves it as Site Settings › General does (`config.subscription_key`, normalised, its shape checked) once the installer has built the schema, through `tools/sandbox_license_key.php`. It says one of: "licence key set", "no licence key in the environment", or that the value has not the shape of a licence key and was not saved. It never says the value.
- The script takes the variable out of the environment of everything it starts (MariaDB, PHP's server, the installer's requests); only the saving step sees it. A server started again by hand is started as `env -u PINEGRAP_LICENSE_KEY php -S …`.

## Can the variable hold a made-up key?
- Yes: the owner may keep the real one as a network secret of the environment, whose proxy puts the `Authorization` header on requests to an address. The variable then holds a made-up key of the right shape, since without one the site sends nothing.
- Two addresses need it: `ai.pinegrap.com` (Pinegrap AI, `WS_AI_ENDPOINT`) and `api.kodpen.com` (3D drawings and the panel's licence check, `pg_vendor_api_base()`).
- `pg_curl_run()` run by PHP's built-in server goes through `HTTPS_PROXY` and trusts the machine's CA store with nothing set (PR #21710, 2026-12-26). A made-up key with no secret behind it got 401 `license_invalid` from Pinegrap AI, and 200 with `enabled: false` from `/3d/status`, not a 401.
- Every new panel session asks the licence check, and ten refused keys an hour close it for the whole address (`platform/license-check.md`): a made-up key is used only with the secret on `api.kodpen.com` too.

## Which site does the licence see?
- The Hostname is `127.0.0.1:<port>`, from the installer's request. The licence rule drops the port (`pg_vendor_api_canonical_site()`), so every sandbox is the one name `127.0.0.1`. 3D calls carry no Hostname but a random mark made anew in each sandbox (`pg_drawing_3d_site_mark()`).

## What does a worker never do with it?
- Never prints, copies or logs the key or a part of it: no `echo`, `env`, `printenv` or `set` whose output shows it, no command that has it as an argument, no `SELECT` of `config.subscription_key`.
- Takes no picture of Site Settings › General while a key is saved: the box shows it.
- Never puts a dump of that sandbox's database anywhere, a PR, an issue, a channel or an artifact.

## What does the PR say?
- "Tried with a real answer on a sandbox", and nothing of the key.
