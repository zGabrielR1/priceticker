# Design notes: promotech.app.br

Studied 2026-12-26 as the second reference for PriceTicker, after hardwareprecos.com.br.
Goal: restructure PriceTicker along these lines. Use our own name, logo, texts, images and data; copy ideas, not content.

## The main idea: chip first, then versions

1. `/produtos/placa-de-video`: one card per chip (RTX 5060), "A partir de" price, "Ver 36 modelos".
2. `/produtos/placa-de-video/{id}/rtx-5060`: one card per version (GALAX RTX 5060 1-Click OC), "Ver produto".
3. Product page of one version. NOT STUDIED YET.

The chip page opens with a sentence written from data: number of versions and brands, cheapest version and its store, lowest price of the last 90 days with its date.

## Look

- Dark by default with a light mode button. Background #111111, panels #191919 and #333333, white text.
- One accent, lime #85E903: key words, search button, icons, arrows.
- Inter for text, a heavy rounded sans for headings (60px on the home page). Large rounded cards with thin borders.
- Product photos on white tiles, with a "+ Comparar" pill on the photo.
- Header: logo, Categorias menu, Grupos, search, Padrão/Avançado switch, guided tour, theme, Meus Alertas.

## Pages

- Home: promise and numbers on the left, "Como a gente te ajuda a decidir" (alerts, comparator, history) on the right; then first-visit help, category grid, alerts, community, reasons to use it, FAQ.
- Category: breadcrumb, title, short intro, dismissible groups banner, search inside the category, sort (relevance, cash, instalments), filter pills (price, product, memory, brand, PCIe) and "Mais filtros".
- Card: photo, name, two specs, cash price, instalment price, PromoScore, open, compare.
- `/comparar/{category}`: up to 4 products side by side, by chip or by version, best value of each row highlighted, plus ready-made popular duels.
- `/alertas`: the user names the price worth paying. The empty state has one button to create the first alert.
- `/grupos-de-ofertas`: Telegram and Discord deal groups.
- Also linked: `/lojas`, `/blog`, `/sobre`.

PromoScore is 0 to 100 and compares today's price with the 180-day median. History goes up to 365 days.

## PriceTicker today, and what to change

| Topic | Now | Suggested order |
|---|---|---|
| Structure | Category, then product | 1. Add the chip level between them |
| Comparing | One product across stores | 2. `/comparar/{category}`, up to 4 products |
| Deal quality | Percent under the 30-day median | 3. A 0 to 100 score; hide it until there is enough history |
| Prices | One price | 4. Cash and instalment prices, where stores give both |
| Look | See `resources/css/site.css` | 5. Restyle header, cards and filter pills |
| Home | Categories and drops | 6. Promise, three tools, categories, FAQ |

Chip pages also help with a known gap: only 39 products matched across stores, because matching needs the same part number or barcode. A chip groups versions without claiming they are the same product. `HardwareClassifier` already reads specs from titles and is the place to start.

Keep: WhatsApp alerts only for heavy, confirmed drops, not momentary ones. A target price like Promotech's can be an extra option, not a replacement.

## Still to study

Product page, history chart, filled comparison table, alert form, "Avançado" mode, mobile layout, light mode.

# Design notes: comparahardware.com.br

Studied 2026-12-27 as the third reference. Same caution: ideas, not content.

- Light look: white background, near-black text, Geist font, blue highlights, orange main button, thin borders, coloured bar on the left of cards.
- Home: "find your hardware" with a compare box, three ready-made duels, most wanted GPUs and processors (ranked), categories with model counts, a guide, newsletter.
- SSD SATA and SSD M.2 are separate categories. Ours are mixed under "Armazenamento".
- Category: number of models, lowest price, makers, "what to look at when choosing", then cards with rating, three key specs, price tier and price.
- Product: price with the date it was checked, buyer rating, price tier, strong and weak points, spec table, who it suits, alternatives, quick comparison.
- Comparison page: a verdict on top ("menor preço"), then a spec table with missing data shown as N/D, then FAQ.
- `/metodologia` explains where prices, ratings and specs come from. Worth having.
- Limit: every price seen came from KaBuM. Copy its product and comparison pages, not its coverage. Promotech is the model for structure and number of stores.

# Priority: more stores and more offers

The user's complaint of 2026-12-27, and the first thing to fix. Example: storage filtered by 480 GB and 500 GB.

## What is wrong (measured 2026-12-27)

1. **KaBuM is missing from production.** None of the six categories lists KaBuM as a store; only Waz and Ibyte appear. The same API answers 200 from the user's PC. Cause not confirmed: `discovery:poll` discards the error (the schedule writes to /dev/null and the status keeps only `healthy: false`). First step: store the error in `discovery:status:*`. Suspect: KaBuM refusing Render's address in Oregon.
2. **The filter shows 5 products**, from R$ 549,90. KaBuM alone had 91 in-stock titles with 480 or 500 GB, from R$ 418,28. The user's example, Husky 480GB (id 1068020), was on page 1 at R$ 429,99.
3. **We read too little.** KaBuM `ssd-2-5` has 767 items and we read 300, which holds 47 of those 91. NVMe drives and hard disks are not read from KaBuM at all (`disco-rigido-hd` has 584; the NVMe path still has to be found, `ssd-m-2` is 404).
4. External and enterprise SSDs are mixed with normal ones. Separate them by type.
5. Brand filter has duplicates: "A-DATA", "Adata" and "XPG"/"ADATA" spellings.
6. While Render Free sleeps, nothing is read. After waking, health was 0 of 18.

If KaBuM refuses Render: do not disguise requests. Options are the KaBuM feed on Awin, or a collector on a machine it accepts that pushes to the existing `/api` ingest (see `docs/discovery.md`).

## Stores

| Store | Result | Way in |
|---|---|---|
| Webcontinental | VTEX catalogue answers, 20 results for "ssd 480gb"; robots.txt allows it | Add to `$vtex`. It is a marketplace: show the seller |
| Bemol | Catalogue answers, but robots.txt disallows everything | Leave out unless they agree |
| Mercado Livre | Open search API returns 403 | Register an app and test `/products/search`. Developers report the old search blocked even with a token |
| Shopee | Page opens, no open catalogue | Affiliate programme, then its Open API (App ID and secret, manual approval) |
| Magalu, Casas Bahia, Ponto, Extra, Carrefour | 403 | Affiliate feeds. Casas Bahia and KaBuM have pages on Awin; Magalu not found there |
| Amazon | Page opens | Its affiliate product API; requirements not checked |
| Pichau, Terabyte | 403 | Affiliate or direct agreement |
| Kalunga, Patoloco | Pages open, not VTEX | Check for structured data on product pages and their robots.txt |
| Google Shopping | Not tested | A paid search API could cover many stores at once; cost to be checked |

Accounts must be created by the user, who then puts the keys in the server settings, never in the chat or the repository.

Marketplace offers need rules before they go in: show the seller, separate new from used, and drop suspiciously cheap or mislabelled items (fake-capacity SSDs are common).

## Done on 2026-12-27

Items 1 (recording errors), 2 and 3 below, and item 6. Webcontinental, Infostore and Americanas were added; Americanas also carries offers sold by Magazine Luiza. A real read from the user's PC gave 3,989 products in 6 stores, and the 480/500 GB filter went from 5 to 111. Still open: whether KaBuM answers Render. Look at `stores.kabum.error` in `/health/discovery` after the deploy.

## Layout done on 2026-12-27

Topics 1, 2, 5 and 6 of the table above: model pages, comparison, look and home page. Also seen that day: the product page has a photo and price box, then tabs for stores, history and specs; a chip page repeats the category layout with the maker, colour and clock as filters.

Still open: the 0 to 100 score (needs weeks of history), sorting by instalment price (only KaBuM states a total), light mode, ready-made duels, SSD SATA and SSD NVMe as separate categories.

## Order for next session (written before the work above)

1. Record poll errors, then get KaBuM working in production.
2. Read all KaBuM pages, add NVMe and hard disks, split storage types, merge brand names.
3. Add Webcontinental, then look for other stores that answer.
4. Add an affiliate feed reader, ready for the keys the user obtains.
5. Build the Promotech structure (chip or model, then versions, then stores), with product and comparison pages in the style of Compara Hardware.
6. Make the footer list stores with current offers, not the configured ones. Today it names KaBuM while showing none of its prices.
