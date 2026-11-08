# SSD, processor and RAM evaluation

The local evaluation uses its own SQLite database (`storage/hardware-eval.sqlite`),
account, and three bounded Ibyte catalogs. It never changes hosted data.

Open http://127.0.0.1:8088/admin/deal-feed. Login is saved in the gitignored
`source-probe/hardware-login.txt` (email on the first line, password on the second).
The Notifications entry in the user menu includes discovery alerts.

Default BRL ceilings: SSD 1,000; processor 3,000; RAM 1,000. These are evaluation
thresholds, not value recommendations. Edit the watches to change them. Complete
computers and TVs are excluded. Notebook RAM and SSDs are allowed. Sources fetch
ten products each, so this is a bounded sample rather than full market coverage.

The local Podman containers `priceticker-hardware-web` and
`priceticker-hardware-scheduler` keep the app running and check catalogs every five
minutes while this machine and the containers are running. The page refreshes
every 30 seconds. Same-price refreshes do not create duplicate notifications;
further drops can alert after the 60-minute watch cooldown. One notification per
category per cooldown is intentional; all matching products remain in the feed.

Repeat the live check (requires installed Composer dependencies and PHP 8.4):

```sh
php scripts/evaluate_hardware.php
```

The report is `source-probe/hardware-evaluation.json`. Temporary API tokens are
revoked after checks. Raw live snapshots and reports are gitignored. The committed
nine-product fixture was captured on 2026-11-08 and trimmed to adapter inputs.

To enable the same watches on an existing installation after manually deploying:

```sh
# Set DISCOVERY_PROFILE=hardware in the installation environment first.
php artisan config:clear
php artisan discovery:watch-hardware your-account@example.com --ssd=1000 --processor=3000 --ram=1000
php artisan discovery:poll --force
```

The setup command preserves existing watches and preferences on repeated runs.
The regular Laravel scheduler must be running. DISCOVERY_SOURCES entries override
profile entries with matching source IDs and preserve other configured sources.

Validation: the real live poller → SQLite → authenticated deals/alerts API path
returned 6 SSD, 8 processor, and 4 RAM cards and three inbox notifications. A second
live poll retained three notifications. The isolated regression exercises nine
real snapshot products, same-price refresh, a simulated 10% drop after cooldown,
and account isolation. Simulated prices are never written to the live evaluation.
Web feed rendering and discovery notification visibility are covered too.

Inbox delivery and ntfy server publication are verified. Subscribe using
`source-probe/ntfy-subscription.txt`; see `docs/alert-delivery.md`. Resend is ready
but inactive pending a verified sender. Phone receipt still needs confirmation;
notification transport tests use an injected transport. No production deployment
or external messages were sent.

Stop the local evaluation:

```sh
podman stop priceticker-hardware-web priceticker-hardware-scheduler
```

Restart it:

```sh
podman start priceticker-hardware-web priceticker-hardware-scheduler
```
