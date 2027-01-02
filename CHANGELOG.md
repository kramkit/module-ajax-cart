# Release notes

## 1.3.1 · 2027-01-02

Use AI Assistant 0.1.2 to review Quick View ratings and review counts, and to control navigation to previous and next products in the current listing. Both settings support default, website and store-view scope.

Release verification passed 316 PHP tests and 63 JavaScript tests. The installed integration checks covered scoped configuration readback and revert. See [release verification](README.md#release-verification) for the tested Magento stack.

## 1.3.1-rc.1 · 2027-01-02

Review Quick View ratings and review counts, and previous and next product navigation, from KramKit AI Assistant 0.1.2-rc.2. The profile covers default, website and store-view scope.

Install this prerelease on staging and follow the [Assistant verification steps](README.md#review-settings-with-ai-assistant).

## 1.3.0-rc.2 · 2026-12-30

- Align the Magento Framework, Checkout and Quote requirements with the components shipped on Magento Open Source 2.4.8-p5.
- Verify installation through Composer with the Adobe-maintained JWT provider and security checks enabled. Test the candidate on an isolated store before enabling the drawer.

## 1.3.0-rc.1 · 2026-12-30

- Public release candidate for evaluation in an isolated Magento store. Review the platform dependency advisories with security checks enabled before installation.
* Change the color, size and quantity of a supported saved item in the drawer. Keep Magento’s editor for other options. Reject duplicate combinations and check the replacement against the saved cart.
* Select two or three eligible recommendations, preview their combined price and add one unit of each with a single action. The existing one-click setting controls this feature.
* Require the current cart version and displayed prices. Confirm every saved line and use the existing receipt check after a lost reply.
* Share option controls between preview and cart editing. Load `variants.js` only when needed. Restore keyboard focus on cancellation and announce the selection total.
* Follow the [upgrade guide](README.md) to refresh all four scripts, styles and templates together.

## 1.2.0 · 29 December 2026

* Add an eligible single-unit recommendation straight from the drawer. This store setting defaults to off. Configurable products and items needing shopper input keep Quick view.
* Verify the displayed price on submission. A changed offer leaves the original selection intact. Lost replies use receipt recovery and rapid clicks share the existing write lock.
* Provide a native **Edit options** link on supported saved items. Escape cancels a pending removal and returns focus to its button. Quantity guidance shows the last valid increment.
* Ship compressed storefront scripts and styles with readable sources and a reproducible build check. Avoid constructing higher-quantity price lists for ordinary one-unit add validation.
* Wait for Magento’s native form key on an early Luma click. Closing before the key is ready leaves the cart untouched.
* Follow the [upgrade guide](README.md) and refresh the assets and template together.

## 1.1.0 · 29 December 2026

* Start configurable selection with any attribute, reset the options and revisit choices within the open dialog. Valid quantities survive a variant change.
* Adjust quantities with labeled buttons and a numeric input. Drawer edits respect the saved variant’s pack size and limits. Magento checks them again on **Update**.
* Optionally show the current store’s published review count and rating with a link to the product page. This setting defaults to off.
* Load cart actions with the first purchase-enabled preview. Keep listing assets within a smaller initial budget. Preserve product details when a purchase script is unavailable. Guard against delayed results affecting another product and preserve focus when a quantity button reaches its limit.
* Refresh the [module files and storefront assets](README.md) together, including the new cart script.

## 1.0.0 · 29 December 2026

* Added optional Quick view on related and upsell lists and CMS product widgets. A featured product link widget uses Magento’s product chooser and keeps a direct link when the dialog is disabled.
* Added store-view button text, three color choices and independent confirmation modes for the new placements.
* Added an optional checkout link based on the saved cart and Magento’s checkout rules. Eligible products can also use native wish list and comparison actions.
* Improved dialog naming, keyboard navigation, quantity feedback, removal confirmation and focus recovery after a card replacement. Isolated modal keys from the underlying product gallery.
* Configurable previews now send quantity rules once when the selected variant shares its parent’s limits.
* Kept product and cart controls within the available viewport when a storefront magnifies the page with CSS.
* Reduced repeated scans on dynamic listings and deferred offscreen cart images. Added a regression check for the compressed listing assets.
* The new features are opt-in. Follow the [upgrade and setup guide](README.md) and verify your theme on an isolated store.

## 1.0.0-rc.1 · 29 December 2026

* Added color and image swatches, variant photos, per-variant quantity rules and quantity price breaks. Increased the bounded configurable matrix to 64 linked children.
* Added eligible personalizations, grouped lines, fixed and dynamic bundles and downloadable selections. Purchase confirmation checks every expected saved line and detects changed options.
* Added store and placement controls for inline, theme minicart and drawer confirmation. Added optional coupons, cart discounts, selected free shipping and recommendations with an in-dialog second purchase.
* Added explicit consent checks for local storefront events. No external analytics client is bundled.
* Reduced repeat requests on Magento customer-data storefronts by returning the native cart and messages with a verified response. Additional controls load only for products that use them.
* Kept the module and new optional features off by default. Review the selection limits and upgrade procedure in the [guide](README.md). This candidate is for isolated evaluation.

## 0.2.0-alpha.1 · 29 December 2026

* Added an optional cart drawer with item options, quantity changes, confirmed removal and saved quote totals. The new store-view setting defaults to off.
* Verified the resulting product, variant and quantity after native adds and merges. Added version checks for stale edits and removals.
* Added short-lived checkout-session receipts, read-only recovery after lost replies, unit-price reconfirmation and in-place correction of failed adds.
* Added private section refresh sequencing on Luma and regression coverage for cart state, configuration, network interruptions and simultaneous input.
* Updated the required Magento framework, quote and checkout component versions for the tested Magento 2.4.9 integration. Refresh compiled code, static assets and caches together on upgrade.

This is a private test build. Broader storefront and production acceptance remain open.

## 0.1.0-alpha.1 · 29 December 2026

Initial local alpha for category and search listings.

* Added store-view configuration, preview-only rollout, optional navigation and a dedicated settings permission.
* Added a responsive product dialog with a gallery, short summary, eligible option combinations and whole-unit quantity limits.
* Added native Magento AJAX cart submission, acknowledgement after completion, private cart refresh and a full product page fallback.
* Included regression tests for scope, visibility, price eligibility, summaries, quantities and confirmation.

Production acceptance and broader compatibility checks remain open.
