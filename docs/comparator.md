# Hardware comparator

The public site at `/` compares hardware prices between Brazilian stores. The admin panel stays at `/admin`.

## Prices

- `discovery:poll` runs every minute and reads the sources in `config/discovery-hardware.php` that are due (every 30 minutes each). One run starts new work for at most 50 seconds.
- Favorites that leave the listing pages are read one by one.
- `HardwareClassifier` drops search results that are not the component, and reads the specs used by the filters.
- Two stores share a product only when the title has the same part number, or the barcode is the same. Without either, the product stays on its own.
- Discounts compare with the median of the last 30 days that this site recorded. Store list prices are never used.

To add a store on VTEX, check that its robots.txt allows it, then add a line to `$vtex` in the sources file and a name and colour in `config/comparator.php`. An `optional` store does not make the health check fail when it goes silent.

`/health/discovery` lists each store with its fresh sources and the last error, such as `HTTP 403`. The full message is in the log.

## Alerts

A favorite alerts only when all of these hold (`comparator.alerts`):

1. The best price is at least 20% under the 30-day median (each user can pick 15, 20, 30 or 40).
2. There are at least 7 days of recorded prices.
3. A second check of the same store, 20 minutes or more later, still sees it.
4. It is 5% under the last alert, or the price recovered and 7 days passed.

Messages wait in `alert_deliveries` and are retried. One is cancelled if the price went back up first.

## WhatsApp

Set the service in Settings > Notifications > WhatsApp. Each user adds their number at `/favoritos` and can send a test.

- **CallMeBot** (default): free, for personal use. Each user gets a key by following the steps at https://www.callmebot.com/blog/free-api-whatsapp-messages/. Messages pass through that service.
- **WhatsApp Business Cloud API**: the official Meta service. It needs a phone number ID, an access token and an approved template (default name `queda_de_preco`, language `pt_BR`) whose body has three parameters: title, text and link.

ntfy works as an alternative app.

## Hosting

Render Free sleeps when nobody visits. While it sleeps no price is read and no alert is sent, and days without a price do not count as history. Reliable alerts need an instance that stays on (`render.always-on.yaml`).
