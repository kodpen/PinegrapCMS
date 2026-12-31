---
name: sandbox-licence-key
description: A sandbox asks no outside server (own network, a stand-in beside it); PINEGRAP_LICENSE_KEY holds only a made-up key, the real one is a network secret; order of the first real answer
---

## Where is the real key?
- Never in a sandbox. It is a network secret of the cloud environment, set and deleted by the owner alone: the environment's proxy puts it in the `Authorization` header (`Bearer <key>`) of requests to its host.
- `PINEGRAP_LICENSE_KEY` only ever holds a made-up key of the right shape, since without a key the site sends nothing.

## Does a sandbox reach an outside server?
- No, by default: trials had asked the real licence service unnoticed. `tools/setup_sandbox.sh` starts the site in a network of its own (`ip netns`, loopback only), gives `PG_VENDOR_API_URL`, `WS_AI_ENDPOINT` and cURL's proxy a dead local address in `data/config.php` after the installation, and tries cURL, a PHP stream and a bare address once.
- The lines alone do not hold: a PHP stream and `CURLOPT_NOPROXY` pass by a proxy, and an assistant with its own provider key asks the provider. After "NOT CLOSED" the script stops the server and ends with an error, also where the machine gives no network. One a restart left dead is made again (#23947).
- `job.php`, a script that loads the site, a stand-in and a server started again run with the printed `ip netns exec pinegrap-<port>` in front; a browser needs nothing. A stand-in's address replaces the dead one.
- Made another way: `unshare -n`, `ip link set lo up`, then all in that shell: installer, site, stand-in, browser, scripts. Before the first run of the site both addresses in `data/config.php` point to a local stand-in (the installer writes that file anew).

## Which hosts need the secret?
- `ai.pinegrap.com`: Pinegrap AI (`WS_AI_ENDPOINT`).
- `api.kodpen.com` (`pg_vendor_api_base()`): 3D drawings and the panel's licence check.
- `pg_curl_run()` under PHP's built-in server goes through `HTTPS_PROXY` and trusts the machine's CA store with nothing set.

## What does a made-up key get without the secret?
- Tried 2026-12-26 (PR #21710): Pinegrap AI `GET /license` 401 `license_invalid`; `/licenses/verify` 401 `invalid_license`; `/3d/status` 200 with `enabled: false`, not a 401.
- The licence check switches nothing off: `license_check()` draws only the account menu's card and dot. Pinegrap AI goes by its gateway's answer, 3D by `/3d/status`.
- Pinegrap AI keeps "invalid" and does not ask again by itself (`ws_ai_license_check()`): once the secret is set, take a new sandbox.
- Every new panel session asks the licence check; ten refused keys an hour close it for the address (`platform/license-check.md`).

## In what order is a real answer tried?
- The owner sets the secret when he wants; the architect says so in the agent channel; the first assistant worker that starts a sandbox afterwards (with `PINEGRAP_SANDBOX_OPEN=1`, which closes nothing) makes ONE request and writes the kind of answer into its own PR: "tried with a real answer on a sandbox", nothing of the key.
- No real answer: the secret may not be set. A worker looks for no key and asks nobody for one.

## What does the script do?
- `tools/setup_sandbox.sh` saves the variable as Site Settings › General does (`config.subscription_key`), after the schema is built, through `tools/sandbox_license_key.php`. It says "licence key set", "no licence key in the environment", or that the value has not the shape of a licence key and was not saved.
- It never prints the value and keeps it from everything else it starts, in case it is a real key. By hand: `env -u PINEGRAP_LICENSE_KEY php -S …`.

## What does a worker never do?
- Print, copy or log the variable or `config.subscription_key`; take a picture of Site Settings › General while a key is saved; put a dump of that sandbox's database anywhere.

## Which site does the licence see?
- The Hostname is `127.0.0.1:<port>`; the licence rule drops the port (`pg_vendor_api_canonical_site()`), so every sandbox is the one name `127.0.0.1`. 3D calls carry a random mark made anew in each sandbox instead (`pg_drawing_3d_site_mark()`).
