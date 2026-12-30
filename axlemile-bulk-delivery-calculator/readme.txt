=== AxleMile Bulk Delivery Calculator ===
Contributors: axlemile
Tags: delivery calculator, dump truck, bulk materials, woocommerce, shipping
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free WordPress bulk delivery calculator plus Cloud-Key WooCommerce multi-truck checkout rates, load splits, and driveway drop-pin maps.

== Description ==

AxleMile Bulk Delivery Calculator gives US landscape supply, quarry, aggregate, mulch, topsoil, firewood, and bulk rock salt yards a free white-label WordPress delivery quote calculator, plus native WooCommerce multi-truck checkout shipping rates and click-to-drop driveway pin maps powered by an AxleMile Cloud Key.

Instead of flat shipping rates that lose money on heavy stone or multi-trip loads, AxleMile converts tons, cubic yards, and firewood cords using each material's real density, checks every dump truck in your fleet for both payload weight and bed volume limits, splits multi-material carts into separate dump beds automatically, and prices road-mile delivery accurately.

Compatible with WordPress 6.2+ and WooCommerce 7.0+ (tested through WooCommerce 11.4, High-Performance Order Storage / HPOS, and Cart & Checkout Blocks).

= Free Forever vs. AxleMile Cloud Key =

* **Free WordPress Page Calculator ($0/yr, no API key needed):** Embed `[axlemile_calculator]`, the Gutenberg block, or the optional single-product delivery estimator on any page. Includes custom material SKUs, density presets, ton/cubic-yard/cord conversions, L x W x Depth coverage helper, US road-mile quoting, multi-truck fleet comparison, and `wp_mail()` dispatch quote emails.
* **AxleMile Cloud Key (7-day staging test key with no credit card required at [axlemile.com/start](https://www.axlemile.com/start); then Starter Annual $490/yr, Starter + 48-Hr Done-For-You Staging Install $789 total [$299 setup + $490/yr], Pro Annual $990/yr [$1,489 Multi-Yard DFY], or Agency 5-Site Bundle $990/yr, always 0% per-order fees and a 30-day 100% money-back guarantee):** Unlocks live WooCommerce Checkout multi-truck shipping rates via `/api/wp/rate`, automatic weight/volume/multi-material bed splits, click-to-drop interactive driveway pin maps (WooCommerce Classic/Block Checkout and calculator map panel), hosted `/q/` links, catalog sync, and Driver Load Ticket push. Historical drop-pin coordinates saved on existing WooCommerce orders always remain visible even if a staging key later expires.

= Key Features =

* **Standalone Bulk Delivery Calculator (Free Forever):** Embed anywhere using `[axlemile_calculator]` (with optional `title`, `material`, `accent`, and `origin_zip` attributes), the native **AxleMile Bulk Delivery Calculator** Gutenberg block, or optional WooCommerce single-product placement with per-product controls under **Product Data > Shipping**.
* **Custom Material SKU Table:** Add, edit, and remove bulk materials with real density (`lbs/cu yd` or `lbs/cord`), unit pricing (`ton`, `cu_yd`, or `cord`), delivery-only mode (set unit price to `0`), and optional Length x Width x Depth coverage estimation for spreadable materials.
* **Multi-Truck Dump Fleet Optimization:** Configure 1 to 5 dump trucks (preloaded with Single-Axle, Tandem, and Tri-Axle defaults) with max payload tons, max cubic yards, base fee, per-mile rate, free miles, and max service radius.
* **Native Dispatch Load Requests via wp_mail():** Sends plain-text Load Request Tickets straight to your dispatch email with `Reply-To` set to the buyer and a buyer confirmation copy. All totals are recalculated server-side from saved WordPress settings, protected by WordPress nonces, a honeypot field, and per-IP transient rate limiting.
* **WooCommerce Multi-Truck Checkout Shipping Method (Cloud Key):** Adds **AxleMile Bulk Dump-Truck Delivery** inside WooCommerce Shipping Zones. Aggregates cart line items by linked material SKU, per-product checkout unit (`ton`, `cu_yd`, `cord`), quantity per item, or fallback WooCommerce weight/density, queries AxleMile Cloud `/api/wp/rate` with 5-minute transient caching, and exposes either the cheapest legal truck or all eligible fleet trucks at checkout with structured HPOS shipping item metadata (`Truck`, `Distance`, `Trips`, `Split Reason`, `Estimated Weight`, `Estimated Volume`, and machine-readable `_axlemile_*` keys).
* **Click-to-Drop Interactive Driveway Pin Map (Cloud Key):** Lets buyers click their exact driveway, gravel pad, or jobsite dump spot right inside WooCommerce Checkout or the calculator map panel. Powered by locally bundled Leaflet 1.9.4 and OpenStreetMap tiles (zero external CDN JavaScript/CSS). Saves coordinates and drop instructions safely to HPOS WooCommerce orders and attaches clickable Google Maps drop-pin links to dispatch emails and the WooCommerce Admin Order screen.
* **Automatic Self-Hosted Plugin Updates:** Includes bundled `YahnisElsts/plugin-update-checker` v6.0 pointing to `https://www.axlemile.com/api/plugin/update.json` so WordPress notifies admins cleanly when new releases ship.
* **100% Local Assets & Privacy Friendly:** All JavaScript, CSS, and Leaflet 1.9.4 map assets are bundled locally. Zero external CDN scripts, zero Google Fonts, zero analytics, zero tracking cookies, and zero default powered-by attribution links (strictly opt-in in Settings).

= Shortcode Attributes =

`[axlemile_calculator title="Get an Instant Delivery Quote" material="crushed-limestone-57" accent="#1447E6" origin_zip="43215"]`

* `title` (optional): Custom heading for the calculator card.
* `material` (optional): Pre-select a configured material SKU by slug or exact name.
* `accent` (optional): Override the hex accent color for that specific page.
* `origin_zip` (optional): Override the 5-digit yard origin ZIP for multi-yard websites.

= Support =

Questions or feature feedback? Email `marcus@axlemile.com` or visit [axlemile.com/wordpress](https://www.axlemile.com/wordpress).

== External services ==

This plugin uses the following external services to provide road-mile pricing, interactive map tiles, Cloud-Key WooCommerce rates, and automatic update checks:

1. **AxleMile Distance API**
   * **Service Endpoint:** `https://www.axlemile.com/api/distance`
   * **What data is sent:** Only the 5-digit US origin ZIP code (your yard ZIP configured in plugin settings) and the 5-digit US delivery ZIP code entered by the visitor. No customer name, street address, email address, phone number, or IP address is sent.
   * **When data is sent:** When a visitor calculates a quote on the free `[axlemile_calculator]` widget and the ZIP pair is not already cached locally in WordPress transients (cached for 24 hours under `axlemile_dist_{origin}_{destination}`).
   * **Why data is sent:** To calculate accurate US road-mile driving distance for per-mile dump truck delivery pricing and fleet radius checks.
   * **Service Policies:** [AxleMile Terms of Service](https://www.axlemile.com/terms) | [AxleMile Privacy Policy](https://www.axlemile.com/privacy)

2. **AxleMile Cloud API (Required for WooCommerce Checkout Rates & Drop-Pin Maps)**
   * **Service Endpoints:** `https://www.axlemile.com/api/wp/config`, `https://www.axlemile.com/api/wp/rate`, and `https://www.axlemile.com/api/wp/ticket`
   * **What data is sent:** Nothing is sent unless a site administrator enters an AxleMile Cloud Key (`axm_live_...`) in **Settings > AxleMile Delivery**. When connected, `GET /api/wp/config` sends the site URL and Cloud Key to verify trial or subscription entitlement and optionally sync fleet/material settings. During WooCommerce Checkout, `POST /api/wp/rate` sends the destination ZIP/city/state/street, aggregated cart weight (`weightLbs`), volume (`cubicYards`), and distinct bulk material count (cached for 5 minutes in WordPress transients under `axm_wc_rate_*`). When Dispatch Board Push is also enabled, `POST /api/wp/ticket` sends completed bulk order or quote dispatch details asynchronously to your AxleMile Dispatch Board.
   * **When data is sent:** On explicit admin sync, during WooCommerce checkout shipping calculation when entitled and not cached, or asynchronously after order/quote completion when Dispatch Board Push is enabled.
   * **Why data is sent:** To verify Cloud Key entitlement (7-day staging test key, Starter Annual, Pro Annual, or Agency 5-Site Bundle), return authoritative multi-truck checkout shipping rates and load splits, and deliver Driver Load Tickets with Google Maps drop-pin links.
   * **Service Policies:** [AxleMile Terms of Service](https://www.axlemile.com/terms) | [AxleMile Privacy Policy](https://www.axlemile.com/privacy)

3. **OpenStreetMap Standard Tile Server**
   * **Service Endpoint:** `https://tile.openstreetmap.org/{z}/{x}/{y}.png`
   * **What data is sent:** Standard browser map tile image requests (`z/x/y` tile coordinates, browser user-agent, and visitor IP address) directly from the visitor's browser when the interactive Dump-Pin map is enabled and entitled by an active Cloud Key. Leaflet 1.9.4 JS and CSS are bundled locally inside this plugin with no third-party CDN script requests.
   * **When data is sent:** Only when an active AxleMile Cloud Key is connected, the Dump-Pin Map toggle is enabled, and a visitor opens the dump-pin picker on the quote form or visits WooCommerce Checkout.
   * **Why data is sent:** To display street and property map imagery so customers can click their exact driveway or jobsite dump spot.
   * **Service Policies:** [OpenStreetMap Foundation Privacy Policy](https://osmfoundation.org/wiki/Privacy_Policy) | [OpenStreetMap Tile Usage Policy](https://operations.osmfoundation.org/policies/tiles/)

4. **AxleMile Plugin Update Check**
   * **Service Endpoint:** `https://www.axlemile.com/api/plugin/update.json`
   * **What data is sent:** Standard WordPress update-checker metadata (plugin slug, installed version, WordPress/PHP version) via bundled `YahnisElsts/plugin-update-checker` v6.0.
   * **When data is sent:** Periodically during standard WordPress plugin update checks in WP Admin.
   * **Why data is sent:** To notify WordPress administrators when new plugin versions are available for one-click updates.

No third-party CDN scripts, Google Fonts, analytics, or advertising trackers are loaded by this plugin.

== Installation ==

1. Upload the `axlemile-bulk-delivery-calculator` folder to `/wp-content/plugins/`, or install the plugin ZIP through **Plugins > Add New > Upload Plugin** in WordPress.
2. Activate the plugin through the **Plugins** menu.
3. Go to **Settings > AxleMile Delivery** and enter your 5-digit US Origin ZIP, Yard Name, Dispatch Email, custom Material SKUs, and Dump Truck Fleet rates.
4. For the free standalone quote calculator, embed `[axlemile_calculator]` on any page or post or insert the **AxleMile Bulk Delivery Calculator** Gutenberg block.
5. For live WooCommerce checkout shipping rates and click-to-drop driveway pin maps, get a 7-day staging test key (no credit card required) at [axlemile.com/start](https://www.axlemile.com/start) or book a 48-hour Done-For-You staging install ($789 total: $299 setup + $490/yr Starter, 30-day 100% money-back guarantee) at [axlemile.com/setup](https://www.axlemile.com/setup), paste your key at the top of **Settings > AxleMile Delivery**, click **Connect & Sync Yard**, and add **AxleMile Bulk Dump-Truck Delivery** under **WooCommerce > Settings > Shipping**.

== Frequently Asked Questions ==

= Does this plugin work without WooCommerce or an AxleMile account? =

Yes. The standalone `[axlemile_calculator]` shortcode, Gutenberg block, and optional single-product estimator work free forever (`$0/mo`, zero API key required) on any standard WordPress site with US road-mile quoting, coverage calculation, multi-truck fleet comparisons, and `wp_mail()` dispatch quote emails.

= What requires an AxleMile Cloud Key? =

Live WooCommerce Checkout multi-truck shipping rates, automatic cart load and multi-material splits, and interactive click-to-drop driveway pin maps require an active AxleMile Cloud Key (`axm_live_...`). Start with a **7-day staging test key (no credit card required)** at [axlemile.com/start](https://www.axlemile.com/start), or activate **Starter Annual ($490/yr)**, **Starter + 48-Hr Done-For-You Staging Install ($789 total: $299 setup + $490/yr)**, **Pro Annual ($990/yr, or $1,489 Multi-Yard DFY)**, or **Agency 5-Site Bundle ($990/yr)**, all with **0% per-order fees** and a **30-day 100% money-back guarantee**.

= What happens to existing orders if my 7-day staging test key expires? =

Your historical WooCommerce orders are never modified or hidden. Already-saved driveway drop-pin coordinates, Google Maps links, drop-off notes, and truck summaries continue displaying on existing WooCommerce Admin orders and emails. Your standalone `[axlemile_calculator]` page calculator also keeps working free forever. Live checkout shipping calculation and new drop-pin map rendering pause cleanly until you upgrade in your Yard Portal at [axlemile.com/app](https://www.axlemile.com/app).

= Is it compatible with WooCommerce HPOS and Cart/Checkout Blocks? =

Yes. AxleMile Bulk Delivery Calculator explicitly declares compatibility with WooCommerce High-Performance Order Storage (`custom_order_tables`) and Cart & Checkout Blocks (`cart_checkout_blocks`), tested through WooCommerce 11.4. All order metadata uses WooCommerce CRUD methods, and checkout blocks capture dump notes and coordinates alongside structured shipping line metadata.

= How does multi-material cart splitting work in WooCommerce Checkout? =

When a customer adds multiple distinct bulk materials to their WooCommerce cart (for example, crushed limestone and hardwood mulch), they cannot be dumped mixed together from a single dump bed. AxleMile counts distinct bulk materials alongside total payload weight and total cubic yards, ensuring at least one separate dump trip per distinct bulk material and displaying the split reason on the order.

= Can I quote delivery only without displaying material prices? =

Yes. Set a material SKU's Unit Price to `0` (or leave it empty) in **Settings > AxleMile Delivery**. The calculator will still use that material's density to calculate weight, volume, truck selection, and multi-trip splits, while clearly displaying a delivery-only quote.

= Does the plugin add a "Powered by" link to my website? =

No. Attribution is strictly off by default and only displays if you manually check the opt-in box in **Settings > AxleMile Delivery**.

== Screenshots ==

1. Frontend white-label bulk delivery calculator with material cards, ton/cubic-yard toggle, coverage helper, and multi-truck quote breakdown.
2. Expandable fleet comparison table showing weight vs. volume trip counts and service radius checks across all configured dump trucks.
3. Native WordPress Admin settings under Settings > AxleMile Delivery with prominent Cloud Key entitlement status, custom material SKUs, density presets, and 1 to 5 dump truck fleet rates.
4. WooCommerce checkout multi-truck delivery rates, click-to-drop driveway pin map, and HPOS Admin Order dispatch summary with Google Maps link.

== Changelog ==

= 1.2.2 =
* Hardened WooCommerce Checkout Blocks HPOS persistence by hooking `woocommerce_store_api_checkout_update_order_from_request` and `woocommerce_set_additional_field_value` alongside existing Classic Checkout and Store API fallback hooks so `_axlemile_drop_lat`, `_axlemile_drop_lng`, `_axlemile_drop_maps_url` (Google Maps driver link), `_axlemile_drop_notes`, and `_axlemile_truck_summary` always persist cleanly to `wc_orders_meta` without duplicate order saves.
* Updated Cloud Key status badges, WP Admin settings, and WooCommerce Shipping Zone notices to current annual pricing (`7-Day Staging Key`, `Active · Starter ($490/yr)`, `Active · Pro ($990/yr)`, `Active · Agency 5-Site ($990/yr)`, `0%` per-order fees, 30-day 100% money-back guarantee) with a non-intrusive 48-hour Done-For-You Staging Install (`$789`) callout banner.

= 1.2.1 =
* Mounted the interactive Click-to-Drop Leaflet driveway pin map directly inside WooCommerce Checkout Blocks above the Dump Pin Coordinates field, with two-way React controlled input sync (`_wc_other/axlemile/drop-coords`), safe DOM construction, and automatic re-mounting on React re-renders.
* Added automatic map centering on entered 5-digit US shipping or billing ZIP codes in WooCommerce Checkout Blocks (`#shipping-postcode` and `#billing-postcode`) alongside Classic Checkout.
* Hardened WooCommerce Checkout Blocks asset enqueuing with `has_block( 'woocommerce/checkout' )` fallback and CheckoutFields service API metadata read fallback for WooCommerce 8.9 through 11.4.

= 1.2.0 =
* Bundled `YahnisElsts/plugin-update-checker` v6.0 for automatic WordPress admin update notifications from `https://www.axlemile.com/api/plugin/update.json`.
* Added Cloud Key entitlement sync and caching (`cloud_entitled`, `cloud_plan`, `cloud_trial_ends_at`, `cloud_trial_days_left`) with live status badges prominently at the top of Settings > AxleMile Delivery.
* Switched WooCommerce Checkout multi-truck shipping rates (`AxleMile_BDC_WC_Shipping_Method`) to authoritative AxleMile Cloud `/api/wp/rate` calculation with 5-minute transient caching (`axm_wc_rate_*`), automatic HTTP 402 expiry detection, structured `_axlemile_*` HPOS shipping item metadata, and an inline Shipping Zone admin notice when unentitled.
* Gated interactive click-to-drop driveway pin maps (WooCommerce Classic/Block Checkout and calculator map panel) behind active AxleMile Cloud Key entitlement while keeping historical drop-pin metadata on existing WooCommerce orders and emails permanently visible.
* Kept the standalone `[axlemile_calculator]` page calculator, Gutenberg block, and optional single-product estimator 100% free forever (`$0/yr`, zero API key needed).
* Updated WooCommerce tested compatibility header to WooCommerce 11.4 and Plugin URI to `https://www.axlemile.com/wordpress`.

= 1.1.0 =
* Added native WooCommerce Shipping Method (`AxleMile Bulk Dump-Truck Delivery`) for Shipping Zones with road-mile lookup, weight/volume checks, multi-material bed splitting, optional all-trucks display, and structured order shipping metadata.
* Declared full WooCommerce HPOS (`custom_order_tables`) and Cart & Checkout Blocks (`cart_checkout_blocks`) compatibility with WooCommerce CRUD order metadata handling.
* Added per-product WooCommerce checkout bulk unit (`ton`, `cu_yd`, `cord`, or linked SKU unit) and bulk quantity per cart item controls under Product Data > Shipping.
* Added Click-to-Drop interactive Dump-Pin Map powered by locally bundled Leaflet 1.9.4 and OpenStreetMap tiles on both the standalone quote form and WooCommerce Checkout, with clickable Google Maps links in dispatch emails and the Admin Order screen.
* Added graceful Haversine distance fallback protection for WooCommerce checkout when the remote distance service is temporarily unreachable.
* Added in-admin AxleMile Cloud Connect card (`Settings > AxleMile Delivery`) for yard catalog sync, copyable hosted `/q/` links, and non-blocking Driver Load Ticket push with HPOS idempotency protection.

= 1.0.0 =
* Initial public release.
* Added `[axlemile_calculator]` shortcode and native `axlemile/bulk-delivery-calculator` Gutenberg block.
* Added custom material SKU table with density presets, ton/cubic-yard/cord support, delivery-only mode, and L x W x Depth coverage helper.
* Added 1 to 5 truck multi-truck optimization engine in both PHP and JavaScript.
* Added transient-cached US road-mile lookup proxy (`axlemile_dist_{from}_{to}`, 24-hour TTL).
* Added server-verified `wp_mail()` dispatch quote requests with nonce, honeypot, and per-IP transient rate limiting.
* Added auto-detected WooCommerce single product page and per-product checkbox integration.

== Upgrade Notice ==

= 1.2.2 =
Hardens WooCommerce Checkout Blocks HPOS drop-pin persistence via Store API order-update and additional-field hooks without duplicate saves, and updates admin entitlement badges and pricing to current annual and Done-For-You plans.

= 1.2.1 =
Mounts the interactive Click-to-Drop Leaflet driveway pin map directly inside WooCommerce Checkout Blocks with automatic delivery ZIP centering and two-way coordinate sync.

= 1.2.0 =
Adds automatic WordPress plugin update checks (PUC v6.0), authoritative Cloud-Key WooCommerce Checkout rates via /api/wp/rate, and clear Cloud Key entitlement status badges while keeping the standalone page calculator free forever.

= 1.1.0 =
Adds native WooCommerce multi-truck checkout shipping rates (HPOS and Checkout Blocks ready), Click-to-Drop Leaflet dump-pin maps, and AxleMile Cloud Connect sync.

= 1.0.0 =
Initial release of AxleMile Bulk Delivery Calculator.
