# Phase 7–8 — Remaining operational hardening

## Implemented

### Contact Us email notifications
- Contact messages continue to be written to `contact_messages` first.
- The application then sends a plain-text notification through the Resend email API.
- The customer's validated email is used as `Reply-To`.
- A mail/API failure is logged server-side and does not discard the stored message or show a false delivery claim.
- The Docker image installs PHP cURL.

Render environment variables:
- `RESEND_API_KEY`: Resend API key (secret).
- `CONTACT_NOTIFICATION_EMAIL`: inbox that should receive Contact Us notifications.
- `CONTACT_FROM_EMAIL`: verified sender, e.g. `Adey Beauty <support@your-verified-domain>`.

Verify the sender domain in Resend before production use. Do not commit real credentials.

### Login rate limiting
- Added migration `008_login_rate_limits.sql`.
- Apply after migrations 001–007.
- Failed attempts are tracked using SHA-256 hashes of normalized email and client IP (using the reverse-proxy forwarding header when available); raw values are not stored in this table.
- Thresholds: 10 failed attempts per email and 30 per IP within a 15-minute window.
- A bucket is blocked for 15 minutes after its threshold is reached.
- Successful authentication clears both buckets.
- Stale rows older than one day are cleaned during failed-login processing.

## Still needs account-owner input / production access

- Actual Instagram, Facebook, TikTok, and YouTube URLs were not supplied. Configure the existing `SOCIAL_*_URL` variables only for profiles owned by Adey Beauty.
- Resend credentials and a verified sender domain must be supplied/configured in Render by the account owner.
- Migration 008 and migration 007 must be applied to the target database. The current execution environment has no PDO drivers/MySQL client, so no live TiDB migration or browser/database integration test can honestly be claimed here.

## Deployment order
1. Back up the TiDB database.
2. Apply migrations 007 and 008 in order if 007 has not already been applied. Inspect the tables first because fresh-install `schema.sql` now includes them; `CREATE TABLE IF NOT EXISTS` makes the migration safe for an already-created table, but the migration runner should still record the version.
3. Configure the three Resend variables and any real social URLs in Render.
4. Deploy to a staging service/database first.
5. Verify a contact message appears in the admin inbox and the configured inbox receives its email.
6. Verify repeated invalid logins trigger throttling, a successful login clears the bucket, and normal users behind the same network are not unintentionally blocked.
7. Only after staging checks pass, deploy to production.
