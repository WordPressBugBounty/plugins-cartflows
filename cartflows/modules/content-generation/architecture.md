---
module: content-generation
---

# content-generation

## Responsibility

Owns the CartFlows AI **account-connection handshake** and the **outbound transport to the credit server**: it builds the auth-portal URL, receives and decrypts the returned access key into the `cartflows_auth` option, exposes two REST routes under `/ai/auth`, and provides `send_get_request` / `send_api_request` helpers.

Ownership stops at the token — it never generates, prompts, or renders any AI content. Consumers of the credits API live outside this module, as does `ApiBase::validate_permission()`.

## Why it is this way

The access key is delivered by an external portal through the browser, so the redirect URL can end up in logs and history. The site therefore asks for a v2 key (`"v": 2`), which the portal encrypts with the key the site sent and a random IV and which carries no email. The site keeps that key in a short-lived user meta row (one per flow) and decrypts only with keys it kept. Old v1 keys carried their own key next to the ciphertext, so anyone holding the URL could read them; they are refused. The WordPress nonce still ties the answer to a flow this user started.

The credit server used to accept `base64(email)` as the only credential, so anyone who knew a customer's email could spend their AI credits. The token is now a random per-account `account_ref` from the auth provider, sent as `base64( "ref:" . account_ref )`; the `ref:` prefix keeps it apart from a license key, which is also a UUID. `save_auth()` keeps only `account_ref`, and refuses a key without a valid one. A site still holding an email-only connection keeps sending the email during the transition, because the credit server accepts email tokens until its cutoff anyway and cutting the site off earlier would only stop AI; the admin is asked to reconnect. When the credit server answers the email with `401 reconnect_required`, the site drops it and shows Connect again. The Reconnect notice finishes the handshake in PHP (`admin-post.php`), so it also works in the legacy admin. `cartflows_auth` is saved with autoload off and deleted on uninstall.

Three separate load-bearing comments already exist in this source precisely because prior readers got the VIP argument positions, the nonce, and the key handling wrong.
