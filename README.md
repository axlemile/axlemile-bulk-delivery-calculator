# AxleMile Bulk Delivery Calculator for WordPress & WooCommerce

Native WooCommerce Shipping Zones live US road-mile rates, automatic multi-truck payload/bed-volume/separate-material splits, and click-to-drop driveway pin maps for bulk material yards (mulch, gravel, stone, topsoil, sand, firewood, sod, lumber, propane, equipment rental, and roll-off dumpsters).

- **License:** GPLv2 or later (`LICENSE`)
- **Current Version:** `1.2.1`
- **Compatibility:** WordPress 6.0+ (tested up to 7.2), WooCommerce 8.0+ (tested up to 11.4.1), PHP 7.4+, **HPOS** (`custom_order_tables`) + **Checkout Blocks** + **Classic Checkout**
- **Try it live in your browser (1 click, zero install):** [Launch WooCommerce Playground Sandbox](https://playground.wordpress.net/?blueprint-url=https%3A%2F%2Fwww.axlemile.com%2Fplayground-blueprint.json)
- **60-second product walkthrough:** [Watch on YouTube](https://youtu.be/RSmpekhEf0Y)
- **Plugin home & pricing:** [axlemile.com/wordpress](https://www.axlemile.com/wordpress) ($0/mo standalone shortcode calculator; $49/mo Starter / $99/mo Pro for live WooCommerce Cloud checkout rates, 0% per-order fees, $0/mo off-season pause, 60-day free trial with no credit card)

## What It Does

1. **Native WooCommerce Shipping Method (`axlemile_delivery`)**
   - Adds **AxleMile Heavy Delivery** inside WooCommerce -> Settings -> Shipping -> Shipping Zones.
   - Quotes real US road-mile distance from your yard ZIP to the customer's shipping address at checkout.
   - Automatically selects the right truck and splits overweight, over-volume, or mixed-material carts across multiple dump-truck trips (for example, keeping 6 cu yd bark mulch and 10 tons #57 crushed stone in separate beds instead of mixing them).
   - Supports per-product bulk metadata (`_axm_lbs_per_unit`, `_axm_cuyd_per_unit`, `_axm_material_group`, `_axm_unload_surcharge`) right on the WooCommerce Product Data -> Shipping tab.

2. **Click-to-Drop Driveway Pin Map (Classic + Checkout Blocks)**
   - Ships with bundled **Leaflet 1.9.4** (zero external JS/CSS CDNs).
   - Customers click their exact driveway, gravel pad, or jobsite drop spot at checkout.
   - Coordinates (`lat, lng`) and dump-off instructions save directly to HPOS order meta and show in an **AxleMile Heavy Delivery Dispatch** meta box inside WooCommerce Orders (with one-click Google Maps + Apple Maps driver navigation links).

3. **Free Standalone WordPress Calculator (`[axlemile_calculator]` & Gutenberg Block)**
   - Works standalone on any WordPress page with zero WooCommerce dependency and zero cloud account required.
   - Calculates volume/tonnage from length x width x depth, auto-splits loads across configured trucks, and displays landed pricing with local yard branding.

## Installation

### Option 1: WordPress Admin Upload
1. Download `axlemile-bulk-delivery-calculator-1.2.1.zip` from the [latest release](https://www.axlemile.com/downloads/axlemile-bulk-delivery-calculator.zip) (or GitHub Releases).
2. In WordPress Admin, go to **Plugins -> Add New -> Upload Plugin** and activate.
3. For WooCommerce live checkout rates, paste your AxleMile Cloud API key under **Settings -> AxleMile Delivery** and click **Sync Yard & Fleet**, then add **AxleMile Heavy Delivery** to a WooCommerce Shipping Zone.

### Option 2: WP-CLI
```bash
wp plugin install https://www.axlemile.com/downloads/axlemile-bulk-delivery-calculator.zip --activate
```

Automatic in-dashboard plugin updates are powered by `YahnisElsts/plugin-update-checker` pointing to `https://www.axlemile.com/api/plugin/update.json`.

## Architecture & Repository Layout

- `axlemile-bulk-delivery-calculator/` - Ready-to-install WordPress plugin directory (zero build step, 100% local assets).
  - `includes/class-axlemile-calculator.php` - Pure PHP bulk density, tonnage, cubic-yard, and multi-truck split calculator.
  - `includes/class-axlemile-wc-shipping.php` - Native `WC_Shipping_Method` for WooCommerce Shipping Zones.
  - `includes/class-axlemile-woocommerce.php` - WooCommerce integration, product shipping fields, and HPOS order meta box.
  - `includes/class-axlemile-droppin.php` - WooCommerce Checkout Blocks (`StoreEndpoint` / `IntegrationInterface`) + Classic Checkout interactive Leaflet driveway pin & dump instructions.
  - `includes/class-axlemile-cloud.php` - Authenticated HTTPS client for `/api/wp/config`, `/api/wp/rate`, and `/api/wp/ticket`.
  - `includes/class-axlemile-settings.php` & `includes/class-axlemile-ajax.php` - WordPress admin settings, yard sync, and shortcode AJAX handlers.
  - `assets/` - Bundled Leaflet 1.9.4 + front-end checkout/calculator JS & CSS (`assets/axlemile-droppin.js` for Classic & Checkout Blocks).
- `tests/` - Automated PHP and JavaScript test suites (181 assertions):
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
