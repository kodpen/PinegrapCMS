---
name: mail-account-token-hosts
description: A connected Google or Microsoft account's mail token goes only to its provider's own IMAP and SMTP hosts: fixed lists, the save's refusal, a stored box that stops, the filtered select
module: mail_accounts
---

## What was decided?
- Architect (2026-12-19, agent channel note 39): a connected account's access token is sent only to that provider's own IMAP and SMTP servers. Reason: an editor of mail boxes (Designer or Manager) must not be able to send an administrator's token to a server of their choosing. Before the fix an "Another server" box could take any connected account, and `ws_mail_box_credentials()` sent its token by XOAUTH2 to the host the box named.

## Which hosts?
- One pure list, `pg_mail_account_hosts()` (`includes/fn/mail_accounts.php`): Google `imap.gmail.com`, `smtp.gmail.com`; Microsoft `outlook.office365.com`, `smtp.office365.com`, `smtp-mail.outlook.com`.
- Matching is exact (`in_array(..., true)`): `imap.gmail.com.evil.example`, an upper-case host, a trailing dot, a port or a space is refused. The save lower-cases the host, so a box typed normally fits.
- `pg_mail_box_account_provider()`: Gmail reads with Google, Microsoft 365 with Microsoft, every other service none.

## Where is it checked?
- `pg_mail_box_account_fit($service, $account_provider, $host)` gives `''`, `service`, `provider` or `host`; both places use it.
- The box's save (`ws_mail_box_save_check()` › `pg_mail_box_account_mismatch()`): "Another server", a service other than Gmail or Microsoft 365, or no service with an account is refused ("… signs in only on its provider's own servers: choose Gmail or Microsoft 365 as the mail service, or sign in with a password."); a Gmail or Microsoft box on another host: "… the IMAP server must be imap.gmail.com." (or outlook.office365.com).
- `ws_mail_box_credentials()` checks the stored box before asking for a token and returns `foreign_server`, so a box saved before the fix sends nothing; its row reads "Sign-in needed" with "The connected account signs in only on its provider's own server, and this mailbox names another: nothing was sent. …".

## Which paths send the token?
- Only the IMAP sign-in (`ws_mail_box_login()`), reached by reading (`mail_fetch.php`), Test connection and Add a mailbox's probe (`ws_mail_box_test()`) and the answer's sent copy (`ws_mail_reply_copy()`): all read `ws_mail_box_credentials()`.
- Not a path: a box with an account keeps no sending server (the save refuses one), and answers through the account go to Graph or the Gmail API at the purpose's fixed URL. The API's mail routes (`api_mail.php`) neither save boxes nor sign in.

## What does the Connected account select show?
- `ws_mail_box_account_option()` hides and disables an account the box's service does not read with (`ws_mail_box_account_fits_service()`); the card's script redoes it when Mail service changes and lets go of a chosen account that no longer fits. A stored box keeps its own account named, so its save says why.

## Released versions?
- The "Another server" plus account path came with Gmail reading by a connected account (2026.11, `workspace/mail-google.md`).

## Tests?
- `tests/workspace_mail_token_hosts_test.php`, `tests/mail_accounts_test.php`.
