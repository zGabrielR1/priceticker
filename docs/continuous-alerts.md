# Continuous hardware alerts

Alert policy is now separate from feed matching. Feed cards still show subscribed
products and prices during history collection. Notifications require all of:

- An active watch with explicit matching keywords and an allowed source.
- In-stock availability and any configured maximum price or stronger watch rules.
- At least seven distinct prior observation days inside the last 30 days.
- At least 20% below the median of those observed daily prices (or a stronger
  configured watch percentage). MSRP/list prices are never a baseline.
- An enabled delivery channel, the watch cooldown, and a price lower than the
  last price actually alerted for that watch/product.

The first verified discount can alert after history warm-up even if the feed's
price has not just changed. Removing and recreating a feed match does not reset
its last-alert price. Pending messages recheck current subscription rules,
availability, freshness, discount eligibility and the quoted price before sending.
Opt-outs, expired/changed offers and subscriptions that no longer match cancel
pending messages. Explicitly requested `[TEST]` notifications are separate.

The current local data has only one observation day. Normal deal alerts will
remain quiet until a real seven-day baseline exists. No historical data is
fabricated. A new hosted database starts its own observation history.

## Hosting state and prepared rollout

Local feed and price/delivery workers run in Podman. They do not operate while
the laptop is off. The existing production service is Render Free, backed by
Supabase Postgres; its GitHub uptime workflow is active, but observed runs have
multi-hour gaps. This cannot be represented as reliable 24/7 operation.

Render Free sleeps after inactivity. The existing free uptime workflow is
best-effort, not a replacement for always-on compute. Render Starter is currently
US$7/month per instance; changing billing needs user approval. The repository
already has `render.always-on.yaml` as a concrete Starter blueprint. The user approved deployment to the existing Free plan on 2026-11-08; no paid
upgrade is authorized. The rollout retains best-effort availability.

The prepared rollout keeps the same Render service, persistent Postgres, one
instance, and Supervisor-managed scheduler/worker. No extra database or worker
service is necessary. Apply the prepared hardware environment values only when
the rollout is authorized:

```env
DISCOVERY_PROFILE=hardware
DISCOVERY_DISCOUNT_ALERTS_ONLY=true
HARDWARE_ALERT_EMAIL=<subscriber email>
HARDWARE_ALERT_NTFY_TOPIC=<the already subscribed secret topic>
HARDWARE_ALERT_PASSWORD=<initial strong account password, if creating the user>
```

Actual values are in the gitignored, mode-0600
`source-probe/hosted-hardware.env`, ready to merge into the existing Render
configuration. Do not copy them into source control, workflow YAML or images.
The Docker context and deploy preflight exclude the entire `source-probe` tree.

On boot, regular and settings migrations run, then
`discovery:provision-hardware` provisions the configured subscriber exactly once.
It creates only a normal user, preserves existing passwords, attaches the three
hardware watches and the existing ntfy topic, and leaves Resend inactive for this
subscriber. Later restarts preserve paused/deleted watches and opt-outs. No test
notification is sent automatically during deployment.

`/health/discovery` checks source freshness, the ntfy worker heartbeat, and recent
permanent ntfy failures. It returns 503 if polling or delivery needs attention;
it exposes no account/topic/product data. The uptime workflow now checks this
path alongside app/login health, so a healthy login page cannot conceal a dead
price worker. This check must ship together with the new application routes.

Release steps after authorization:

1. Commit/push the reviewed code and verify CI.
2. Merge the prepared secret environment into the existing Render environment.
3. If approved, change only this service's compute plan to Starter; otherwise
   retain Free and explicitly accept best-effort operation.
4. Deploy the new commit; verify `/up`, login, `/health/discovery`, hosted feed
   ownership, source checks and successful worker heartbeats.
5. Send a separately labeled post-deployment test to the existing ntfy topic.
6. Stop the local scheduler after hosted delivery is verified, so both installs
   cannot publish duplicate alerts to the same topic.

References:
- https://render.com/docs/free
- https://render.com/pricing
- https://docs.github.com/en/actions/reference/workflows-and-actions/events-that-trigger-workflows
