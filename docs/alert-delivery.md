# Alert delivery

ntfy is the direct phone-alert path; Resend is ready as an email option once its
sender domain is verified. The in-app inbox remains available independently.

## Direct phone alerts with ntfy

ntfy is the active delivery path for the local SSD, processor and RAM evaluation.
Resend remains configured, with the evaluation user's mail preference disabled
until a verified sender is available. The new shared outbox is `alert_deliveries`,
with a `channel` column so mail and ntfy do not interfere with each other.

Install the ntfy Android/iOS app, set the server to `https://ntfy.sh`, and subscribe
to the random topic saved in the gitignored `source-probe/ntfy-subscription.txt`.
Allow phone notifications. The topic has 128 bits of random entropy and is not
published in source control; anyone who knows it can read/post messages on the
public service. This is an unguessable topic, not an authenticated private channel.
The app supports authenticated/self-hosted ntfy servers through existing global
server and basic-auth settings too.

```sh
php artisan discovery:enable-ntfy recipient@example.com --test
php artisan discovery:deliver-push
# After subscribing, request another explicitly labeled test:
php artisan discovery:enable-ntfy recipient@example.com --test --test-reference=phone-confirmation-v1
php artisan discovery:deliver-push
```

Repeated setup preserves the same topic and deduplicates a given test reference.
`discovery:deliver-push` runs every minute. ntfy notifications commit with the
observation, then send separately with bounded timeouts, backoff, opt-out checks,
and persistent status. A provider outage cannot roll back price ingestion.
Accepted messages are not republished by subsequent worker runs. ntfy has no
Resend-style idempotency guarantee: a timeout/crash after publication but before
saving acceptance may produce a duplicate on retry. Watch cooldowns still limit
new alerts. JSON publication preserves Unicode titles and retailer click links.

The live test was accepted by ntfy with a message ID. Actual phone receipt requires
the user's subscription and a fresh post-subscription test; server acceptance alone
is not proof of phone delivery. The local scheduler and web feed continue while
this machine and the containers run. This session does not deploy hosted code.



## Resend setup

Use a sender on a verified Resend domain:

```env
RESEND_API_KEY=re_...
MAIL_FROM_ADDRESS=alerts@your-verified-domain.example
MAIL_FROM_NAME=PriceTicker
MAIL_MAILER=resend
```

The key alone is insufficient. Resend's `onboarding@resend.dev` sender only permits
test messages to the Resend account owner's email. The live test to the requested
Gmail recipient was rejected with HTTP 403 for exactly this reason; no test email
was accepted. The existing key has send-only permissions, so it cannot enumerate
verified domains or retrieve delivery events. Use the Resend dashboard or a
separately configured signed webhook for delivery/bounce confirmation. API
acceptance is not proof of arrival in a phone's inbox.

After manually deploying code and applying migrations:

```sh
php artisan migrate --force
php artisan config:clear
php artisan discovery:enable-email recipient@example.com --test
php artisan discovery:deliver-emails
```

The account must already exist. The command enables the application mail service,
the user's mail preference, and `mail` on that user's active watches. Existing
watch rules and channels are preserved. Users can opt out in notification
settings or remove `mail` from a watch's channels. Paused/deleted watches and
changed recipient addresses cancel pending delivery rather than emailing stale
account data. New watches still need email enabled explicitly.

`discovery:deliver-emails` runs every minute through the existing scheduler.
Emails are stored in `alert_deliveries` in the same database transaction as
the observation and inbox notification. Resend is contacted only after that
transaction commits. Each request retains its exact payload and idempotency key
through retries. Connection errors, HTTP 429/409/5xx retry with exponential delays,
up to six attempts. Permanent errors stop immediately. The retry window expires
after 23 hours to stay within Resend's 24-hour idempotency period. The worker
handles at most 50 due records per run and uses a per-delivery cache lock.

Status `accepted` means Resend returned a message ID; `pending` awaits delivery or
retry, `failed` needs operator attention, and `cancelled` reflects an opt-out or
watch change. Failures record only sanitized HTTP codes and log the delivery ID;
keys, device tokens and provider response bodies are excluded from logs. Email
payloads contain recipient and alert content in the application's private DB.
Existing watch cooldowns limit alert frequency. Same-price refreshes stay silent.

Inspect local delivery state without printing payloads or secrets:

```sql
select id, status, attempts, provider_id, last_error, accepted_at
from alert_deliveries order by id desc;
```

For the isolated local evaluation, `scripts/enable_hardware_email.php <email>`
updates only the evaluation account, applies settings migrations, enables its
three watches, and queues the labeled delivery test. The default test reference is stable so
re-running setup cannot send duplicates. A permanently rejected test remains
failed; after correcting the sender, queue a new explicitly labeled test with a
`--test-reference=verified-sender-v1`. Never change an existing request payload under its idempotency key.
The gitignored `source-probe/hardware.env` supplies secrets to local containers;
containers need recreation to pick up changed environment values. Credentials in
`source-probe/hardware-login.txt` now use the requested recipient as the login.

## Native phone push

The old FCM server-key endpoint has been removed. Configure either
`FCM_SERVICE_ACCOUNT_PATH` (a private file readable by PHP) or
`FCM_SERVICE_ACCOUNT_JSON` (a secret JSON string). Enable FCM in application
notification settings. The service account must have permission to send messages
for its Firebase project, and the Firebase Cloud Messaging API must be enabled.

The backend uses Google's official PHP auth library to exchange service account
credentials for short-lived OAuth tokens, caches them, and sends HTTP v1
`message` envelopes. It refreshes authorization once on HTTP 401 and retries
transient failures. Only an explicit FCM `UNREGISTERED` error removes the device
registration, scoped to its owner; generic 404/403 errors do not delete devices.

No Firebase service account or real device is configured in the evaluation.
The Flutter app still needs its matching Firebase configuration, device token
registration/rotation, and notification tap routing before native delivery can be
claimed as working. This backend migration is covered by transport tests, not a
physical-device delivery claim. Email does not depend on these mobile steps.

References:
- https://resend.com/docs/send-with-laravel
- https://resend.com/changelog/idempotency-keys
- https://firebase.google.com/docs/cloud-messaging/send/v1-api

ntfy references:
- https://docs.ntfy.sh/publish/
- https://docs.ntfy.sh/subscribe/phone/
