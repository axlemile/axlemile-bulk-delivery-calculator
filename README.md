# AxleMile Bulk Delivery Calculator for WordPress & WooCommerce

Native WooCommerce Shipping Zones live US road-mile rates, automatic multi-truck payload/bed-volume/separate-material splits, and click-to-drop driveway pin maps for bulk material yards (mulch, gravel, stone, topsoil, sand, firewood, sod, and lumber).

- **License:** GPLv2 or later (`LICENSE`)
- **Current Version:** `1.2.2`
- **Compatibility:** WordPress 6.0+ (tested up to 7.2), WooCommerce 8.0+ (tested up to 11.4.1), PHP 7.4+, **HPOS** (`custom_order_tables`) + **Checkout Blocks** + **Classic Checkout**
- **Try it live in your browser (1 click, zero install):** [Launch WooCommerce Playground Sandbox](https://playground.wordpress.net/?blueprint-url=https%3A%2F%2Fwww.axlemile.com%2Fplayground-blueprint.json)
- **60-second walkthrough (v1.2.2):** [Watch on YouTube](https://youtu.be/F7wTdmmCFwo)
- **Plugin home & pricing:** [axlemile.com/wordpress](https://www.axlemile.com/wordpress) ($0/yr standalone shortcode calculator with no API key needed; 7-day staging test key with no credit card at [axlemile.com/start](https://www.axlemile.com/start); Starter Annual $490/yr, Starter + 48-Hr Done-For-You Staging Install $789 [$299 setup + $490/yr], Pro Annual $990/yr [$1,489 Multi-Yard DFY], Agency 5-Site Bundle $990/yr, always 0% per-order fees and a 30-day 100% money-back guarantee)

## What It Does

1. **Native WooCommerce Shipping Method (`axlemile_bulk_delivery`)**
   - Adds **AxleMile Bulk Dump-Truck Delivery** inside WooCommerce -> Settings -> Shipping -> Shipping Zones.
   - Quotes real US road-mile distance from your yard ZIP to the customer's shipping address at checkout via AxleMile Cloud (`/api/wp/rate`, 5-minute transient cache).
   - Automatically selects the lowest-cost legal truck (or displays all eligible fleet trucks when `show_all_trucks` is enabled) and splits overweight, over-volume, or mixed-material carts across multiple dump-truck trips (for example, keeping 6 cu yd bark mulch and 10 tons #57 crushed stone in separate beds instead of mixing them).
   - Supports per-product bulk configuration on WooCommerce Product Data -> Shipping (`_axlemile_show_calc`, `_axlemile_material_id`, `_axlemile_wc_unit` for `ton` / `cu_yd` / `cord`, and `_axlemile_wc_qty_per_item`).

2. **Click-to-Drop Driveway Pin Map (Classic + Checkout Blocks)**
   - Ships with bundled **Leaflet 1.9.4** (zero external JS/CSS CDNs).
   - Customers click their exact driveway, gravel pad, or jobsite drop spot at checkout and add optional unload notes.
   - Coordinates and delivery details save directly to HPOS order metadata (`_axlemile_drop_lat`, `_axlemile_drop_lng`, `_axlemile_drop_maps_url`, `_axlemile_drop_notes`, `_axlemile_truck_summary`, plus line-item shipping keys `_axlemile_truck`, `_axlemile_truck_id`, `_axlemile_trips`, `_axlemile_distance_miles`, `_axlemile_weight_lbs`, `_axlemile_cubic_yards`, `_axlemile_split_reason`, `_axlemile_origin_yard`) and render in an **AxleMile Dump-Pin & Truck Dispatch** order meta box with a one-click **Open Drop Pin in Google Maps** link.

3. **Free Standalone WordPress Calculator (`[axlemile_calculator]` & Gutenberg Block)**
   - Works standalone on any WordPress page with zero WooCommerce dependency and zero cloud account required.
   - Calculates volume/tonnage from length x width x depth, auto-splits loads across configured trucks, and displays landed pricing with local yard branding.

## Installation

### Option 1: WordPress Admin Upload
1. Download [`axlemile-bulk-delivery-calculator-1.2.2.zip`](https://www.axlemile.com/downloads/axlemile-bulk-delivery-calculator-1.2.2.zip) directly from [axlemile.com/wordpress](https://www.axlemile.com/wordpress).
2. In WordPress Admin, go to **Plugins -> Add New -> Upload Plugin** and activate.
3. For WooCommerce live checkout rates, paste your AxleMile Cloud API key under **Settings -> AxleMile Delivery** and click **Sync Yard & Fleet**, then add **AxleMile Bulk Dump-Truck Delivery** to a WooCommerce Shipping Zone.

### Option 2: WP-CLI
```bash
wp plugin install https://www.axlemile.com/downloads/axlemile-bulk-delivery-calculator-1.2.2.zip --activate
```

Automatic in-dashboard plugin updates are powered by `YahnisElsts/plugin-update-checker` pointing to `https://www.axlemile.com/api/plugin/update.json`.

## Architecture & Repository Layout

- `axlemile-bulk-delivery-calculator/` - Ready-to-install WordPress plugin directory (zero build step, 100% local assets).
  - `includes/class-axlemile-calculator.php` - Pure PHP bulk density, tonnage, cubic-yard, and multi-truck split calculator.
  - `includes/class-axlemile-wc-shipping.php` - Native `WC_Shipping_Method` (`axlemile_bulk_delivery`) for WooCommerce Shipping Zones.
  - `includes/class-axlemile-woocommerce.php` - WooCommerce integration, product shipping fields (`_axlemile_material_id`, `_axlemile_wc_unit`, `_axlemile_wc_qty_per_item`), and product-page calculator toggle (`_axlemile_show_calc`).
  - `includes/class-axlemile-droppin.php` - WooCommerce Checkout Blocks (`woocommerce_store_api_checkout_update_order_from_request` + `woocommerce_set_additional_field_value` + `woocommerce_store_api_checkout_order_processed`) + Classic Checkout interactive Leaflet driveway pin, unload notes, and HPOS order meta box with Google Maps driver link.
  - `includes/class-axlemile-cloud.php` - Authenticated HTTPS client for `/api/wp/config`, `/api/wp/rate`, and `/api/wp/ticket` (with `_axlemile_cloud_synced` order flag).
  - `includes/class-axlemile-settings.php` & `includes/class-axlemile-ajax.php` - WordPress admin settings, yard sync, and shortcode AJAX handlers.
  - `assets/` - Bundled Leaflet 1.9.4 + front-end checkout/calculator JS & CSS (`assets/axlemile-droppin.js` for Classic & Checkout Blocks).
- `tests/` - Automated PHP and JavaScript test suites (200 assertions):
  - `tests/test-calculator.php` - Calculator rules + WordPress coding/security compliance checks.
  - `tests/test-wc-shipping.php` - WooCommerce shipping method, HPOS order meta, drop-pin validation, and Cloud sync/push tests.
  - `tests/test-js-parity.js` - Cross-engine JS <-> PHP math parity suite.

## Running Tests Locally

```bash
# PHP syntax check
for f in axlemile-bulk-delivery-calculator/*.php axlemile-bulk-delivery-calculator/includes/*.php; do php -l "$f"; done

# JS syntax check
for f in axlemile-bulk-delivery-calculator/assets/*.js; do node --check "$f"; done

# Automated unit + parity suites
php tests/test-calculator.php
php tests/test-wc-shipping.php
node tests/test-js-parity.js
```

## Support & Questions

- Email: `marcus@axlemile.com`
- Phone: `+1 (978) 662-8361`
- Website: [https://www.axlemile.com/wordpress](https://www.axlemile.com/wordpress)
