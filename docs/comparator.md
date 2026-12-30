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

## Speed

The database is far from the server, so each query costs a visitor time. People without a
login get pages with no session, and plain addresses are kept ready on the server's disk
for 5 minutes (`comparator.pages`). Guest pages are shared, so they must hold no form token
or personal data. Anyone with a session cookie always gets a fresh page.

## Models

A model is what versions of different makers share: "RTX 5060", "Ryzen 5 5600", "SSD SATA 480 GB". `HardwareClassifier::model()` reads it from the title, and a title that does not say it clearly gets none and stays on its own. Versions of a model are different products: their prices are listed together, never merged.

- `/categoria/{category}` opens on models for video cards and processors, and on products for the rest (`by_model` in `config/comparator.php`). `?ver=modelos` and `?ver=produtos` switch.
- `/categoria/{category}/{model}` lists the versions, cheapest first, with the lowest price of each day.
- `/comparar?p=slug,slug` puts up to 4 products of one category side by side. The selection is kept in the visitor's browser.

After changing how models are read, add a migration like `2026_12_28_000000_add_model_to_catalog_products.php`: products keep the model they were stored with.

## Awin product files

KaBuM answers the hosted server with HTTP 403, so its prices need another way in: the product file it publishes for its affiliates on Awin. Requests are not disguised to get around the refusal. Direct reading still works from other networks, such as a development PC.

To turn it on:

1. Join Awin as a publisher and apply to the KaBuM programme.
2. Once approved, open Toolbox > Create-a-Feed, pick Portuguese and the KaBuM feed. Its approval can take an hour to show there.
3. Choose all columns, or at least: `aw_deep_link`, `product_name`, `merchant_product_id`, `merchant_image_url`, `search_price`, `currency`, `brand_name`, `ean`, `mpn`, `in_stock`, `condition`, `last_updated`. Any delimiter works, and so does no compression, gzip or zip.
4. Copy the address it generates into `AWIN_FEED_KABUM` in Render's environment settings. **It contains your key**: do not put it in the repository, an issue or a chat.
5. Check `stores.kabum` in `/health/discovery`.

`AWIN_FEED_CASASBAHIA` does the same for Casas Bahia. For another store, add a line to `$feeds` in the sources file and its name in `config/comparator.php`.

How it works: the file is downloaded once an hour and only hardware is kept. A file that did not change is not stored again, so it can never confirm a price drop. Lines older than 48 hours, used items and prices in other currencies are dropped. While a file is set up, the store is no longer read directly, its links are Awin's, and the footer says that some links are affiliate links.

Not tested with a real KaBuM file yet: whether it publishes one, how often it changes, and whether its price is the PIX or the card price. Compare a few products with the store before trusting it.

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

## WhatsApp group

`offers:post-group` posts heavy, confirmed drops to one group, at most one message every five minutes and 8 a day. It does nothing until the values below are set.

It uses [Green API](https://green-api.com), which drives an ordinary WhatsApp account and is not an official Meta service. WhatsApp can ban a number used this way, and Green API can read what that account reads, so connect a spare number, never a personal one. The free Developer plan allows 3 chats, and a group counts as one.

1. Put the spare number in a phone with WhatsApp and create the group with it.
2. Create a Developer instance at green-api.com and link the number with the QR code.
3. Find the group id, which ends in `@g.us`, with the instance's `getContacts` method.
4. Add `GREEN_API_URL` (the instance's apiUrl), `GREEN_API_INSTANCE`, `GREEN_API_TOKEN` and `WHATSAPP_GROUP_ID` to `envs/.env.render`, then deploy.

The first run sends a greeting to the group, which confirms the connection.

## Hosting

Render Free sleeps when nobody visits, so the app requests its own public address every five minutes. While it sleeps no price is read and no alert is sent, and days without a price do not count as history. Reliable alerts need an instance that stays on (`render.always-on.yaml`).
