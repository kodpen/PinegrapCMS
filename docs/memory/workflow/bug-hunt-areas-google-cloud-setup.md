---
name: bug-hunt-areas-google-cloud-setup
description: Bug hunt of what setting up the site's Google application needs (2026-12-09): redirect addresses on every host, the Picker API for Drive; what read clean
module: google_cloud
---

## What was read?
- `includes/fn/google_cloud.php` and its callers: Google's and Microsoft's pages on Connections (`connections.php?service=google`, `connections_google_cloud_parts()`, `connections_error_html()`), the registry's `apis` (`includes/fn/connections_registry.php`), the mailboxes' set-up drawers (`ws_mail_setup_parts()`, `ws_mail_setup_steps()` in `includes/workspace/mail_settings.php`).

## What was fixed?
- The sign-in redirect address was listed only on the host the panel was open on (`pg_signin_redirect_uri()` uses the request's host, `connections-provider-page.md`).
- Symptom: with www and the bare name both answering (Redirect other host names to the site address is off by default), a visitor on the other host met Google's or Microsoft's `redirect_uri_mismatch`.
- Now `pg_google_cloud_redirect_list()` lists it on the site address and, when the panel is on another host (case and a trailing dot aside), on that host too; the texts then say "Add every address" and "Every address must be added".
- Google Drive's row named only the Google Drive API, while the Upload File screen's "Pick from Google Drive" loads the Google Picker, which Google refuses until the Google Picker API (`picker.googleapis.com`) is on in the project. Drive's `apis` now lists both.
- Met on the screen: the provider's set-up step said "Add the redirect address below" over two or three addresses; Google's and Microsoft's steps now say "every redirect address shown below", right for a drawer's one address too.

## What read clean?
- The enable links (`pg_google_cloud_enable_url()`, the API's service name and the project from Google's answer), a site in a subfolder (`PATH` and `SOFTWARE_DIRECTORY`), http and https (both addresses follow `URL_SCHEME`), escaping of every address and API name in the markup (`h()`), the verification notes and the Gmail variant.
- Every Google API the code calls is on the list: Gmail, Drive, Calendar, Analytics Admin and Data, Search Console, Site Verification, Merchant API; Picker added.

## What was left, and why?
- `pg_google_cloud_api_disabled()` does not read a name with a bracket after "API" (Google's "Places API (New) has not been used ..."). The Places key's errors (Google reviews) never pass through `connections_error_html()`, so no user meets it.
- The connect flow returns to `connect.php` on the site address while a panel opened on another host keeps its session cookie there: outside this module (`includes/fn/connect.php`).

Related: docs/memory/ui/connections-provider-page.md, docs/memory/workflow/bug-hunt.md
