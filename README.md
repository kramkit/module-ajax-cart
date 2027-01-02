# KramKit AJAX Cart & Quick View

**1.3.1 · Stable release · Magento Open Source**

Shoppers can inspect an item, browse the next result, select a variant and add a quantity while staying on the current listing. Existing product links and storefront add buttons keep their normal behavior. Magento validates and saves purchases. An optional side drawer shows the saved lines, selected options, quantities, subtotal and estimated total. Shoppers can switch a saved variant, edit a quantity and add two or three recommended accessories together without leaving the listing.

## Release verification

Release checks used a fresh Magento Open Source 2.4.8-p5 installation with Adobe patches, `magento/magento-jwt-framework` 2.0.3, PHP 8.4, MySQL 8.4, OpenSearch 3.10.1 and Composer 2.11.4. The checks used Magento Admin and Luma on an isolated store with seven KramKit modules. The PHP suite passed 316 tests and the JavaScript suite passed 63. The installed Assistant checks covered scoped configuration readback and revert.

Composer blocked dependency resolution on a clean Magento Open Source 2.4.9 installation under its security policy for `predis/predis`. Composer security enforcement stayed enabled.

## Review settings with AI Assistant

The Assistant is optional. To test this integration on staging, install the matching packages together from the Magento root. Follow the upgrade and cache steps below. Grant only the required Assistant and native configuration permissions. You can review settings locally without an AI account.

```sh
composer require kramkit/module-ajax-cart:1.3.1 kramkit/module-ai-assistant:^0.1.3 kramkit/module-core:0.1.2 --with-dependencies
```

KramKit AI Assistant 0.1.3 can help you review two Quick View settings. Show the product rating and review count, or let shoppers move to the previous and next products in the current listing. Both settings support default, website and store-view scope.

On staging, select an enabled Quick View store view in **Stores → Configuration → KramKit → AJAX Cart & Quick View**. Open **Assistant → Settings**, select **AJAX Cart & Quick View**, then preview and apply a test change. Reload an eligible listing and check both the review link and navigation. Ratings require a published Magento review summary for the store view. Use **Undo this plan** and verify the original display.

## Install on a test store

The verified Composer profile uses Magento Open Source 2.4.8-p5, PHP 8.4 and Adobe’s maintained JWT package `magento/magento-jwt-framework:2.0.3`. Apply the applicable Adobe security patches. Test the exact theme and extensions you use before wider rollout. This build is disabled by default. It adds no database tables, background jobs or external services.

Install the Composer package on an isolated Magento installation. Run the following from the Magento root under the application owner. Review the dependencies in [composer.json](composer.json). For an archive installation, the `composer.json` and `registration.php` files must sit directly in `app/code/KramKit/AjaxCart`.

~~~sh
composer require kramkit/module-ajax-cart:1.3.1
bin/magento module:enable KramKit_AjaxCart
bin/magento setup:upgrade
bin/magento setup:db:status
bin/magento setup:di:compile
bin/magento setup:static-content:deploy -f en_US
bin/magento cache:clean config layout block_html full_page
~~~

For an upgrade, verify the Magento component requirements in the manifest and update the previous module files before running the deployment steps. Refresh static assets and page caches together. Reload the PHP workers or invalidate OPcache during the release switch so that compiled constructor metadata and loaded classes belong to the same release. This matters especially when upgrading in place from an archive that preserves timestamps. Earlier settings and cart items remain in place. Deploy all four compiled scripts, the stylesheet and the updated template together. This release includes ready-to-serve assets. No Node build is required to install the module. Direct recommendation purchases default to off and require the drawer and recommendations. Stores already using one-click recommendations also receive group selection when two or more eligible items are available. Eligible configurable lines in the drawer gain a variant editor. Ratings also default to off. Each new placement inherits the store confirmation mode until configured. The featured link widget uses Magento Widget and a catalog URL rewrite. Keep a backup of the previous code and configuration. Do not install a second copy through Composer alongside an app/code copy.

## Try one store view

1. Give the test administrator the **AJAX Cart and Quick View Settings** permission.
2. Go to **Stores → Configuration → KramKit → AJAX Cart & Quick View**. Choose one test store view. Set **Enable Quick View** to **Yes** and **Allow Add to Cart in Quick View** to **No**. Choose category pages, search results or both. Save and refresh the affected caches.
3. Open a listing as a guest. Use **Quick view**, change photos and move between products. The arrows follow visible products on the current page. Press Escape and check that focus returns to the original trigger. **View full details** opens the normal product page.
4. Enable **Allow Add to Cart in Quick View**. Select a color and quantity, add once and check the minicart against the chosen product. If Magento redirects to the shopping cart after adding an item, that store setting takes precedence.
5. Set **Enable Cart Drawer** to **Yes**. Open Quick view and use **Cart** to review the current basket, or add an item to see the saved result. Change the quantity and choose **Update**. Choose **Remove**, then **Cancel** to keep the item or **Confirm removal** to delete it. **Back to product** returns to the selection. **Continue shopping** closes the dialog.
6. Try an unavailable quantity and correct it in the dialog. Open the same basket in two tabs and change the same line in both. The second edit should show the latest saved quantities for review. Check a product with custom fields, then repeat on a store view with the drawer disabled.

## Compare variants and check reviews

* Choose any attribute first. For example, choose a size to filter colors, or choose a color to filter sizes. Changing an earlier selection can clear a later incompatible choice. Use **Reset options** to start over.
* Use the minus and plus buttons to move by the allowed increment, or type a whole number. Switching variants keeps a valid quantity. If the quantity no longer fits, the dialog explains the adjustment. In the drawer, check the new amount and choose **Update** to save. Reaching the minimum leaves the item in the cart.
* Use **Next** and **Previous** to compare products. For configurable items the dialog remembers selected attributes and quantity while it stays open. Returning fetches current product data and checks the choices again. Closing the dialog clears this memory. Personalization fields are excluded.
* Enable **Show Product Rating and Review Count** to link to reviews on the product page. This needs the optional `Magento_Review` module, reviews enabled for the store and an available product review summary with a positive count. A summary without a score shows the count alone. Only the store's published aggregate is read. Check the review anchor if the theme moves this section.

## Change a variant in the cart drawer

1. With the drawer enabled, add a configurable item with a color and size. Open **Change variant** on its saved line. The editor starts with the current selection and quantity.
2. Choose a new combination. Use **Reset options** to start with a different attribute. Check the displayed unit price and pack limits. If an earlier choice invalidates a dependent one, select that option again. Enter a valid quantity and choose **Save changes**.
3. Verify the selected combination and subtotal in the drawer. The cart saves the requested quantity on the replacement line. If the target combination is already in the cart, edit the matching line instead. The editor rejects an implicit merge.
4. **Cancel** or Escape inside the editor returns focus to **Change variant** without saving. A changed price requires opening the editor again and reviewing a fresh price. A change from another tab shows the latest saved cart.

The inline editor supports visible, whole-unit configurable items with a local Magento edit link, one selected child and ordinary variant attributes. Custom prices, extra options and unsupported matrices use the native route. When a previously saved combination is unavailable, review current choices or use **Edit options**. No customer text or full buy request is returned for editing.

## Add recommendations in the drawer

1. Enable **Allow Add to Cart in Quick View**, **Enable Cart Drawer** and **Show Cart Recommendations**. Check any placement overrides. Assign a visible simple accessory to the main product’s cross-sells or configure the optional recommendation provider.
2. Enable **Allow One-Click Add from Recommendations** for the test store view. Refresh the configuration and storefront caches. Add the main product and locate the accessory in the drawer.
3. The **Add 1** button includes the displayed price. It adds one eligible simple or virtual product directly. The shopper can also open Quick view for more details. A product with options, a non-unit increment, a higher minimum, decimal ordering or missing stock rules retains the normal preview path.
4. Check that both products appear in the full cart with the expected totals. A direct add carries its own product, price and quantity. It does not copy fields from the original product. A price change requires a fresh decision. If Magento refuses an item, review the message before trying again.
5. Assign two or three eligible accessories. Select the checkboxes next to the items to combine. Check the count and the sum of their displayed one-unit prices before cart discounts. **Add selected** becomes available at two selections. For one item, use **Add 1**.
6. Choose **Add selected** once. The drawer shows all saved lines and Magento totals. If a price changes, an item is unavailable or the cart was changed elsewhere, review the refreshed recommendations before selecting again. Check the full cart after an unconfirmed response.
7. To turn off single and grouped recommendation purchases while keeping preview links, disable **Allow One-Click Add from Recommendations** and refresh caches.

For visible items with saved options, **Edit options** opens Magento’s native configuration page for that line when the theme supplies a local edit link. Save the changes there and verify the resulting variant and totals. Use the full cart if the link is unavailable. In a removal prompt, Escape cancels and returns focus to **Remove**. A second Escape closes the dialog.

## Feature a product on a landing page

1. Enable **Show in CMS Product Widgets** for the intended store view. Standard catalog product list widgets on the home page and CMS pages can now show a preview button on eligible cards.
2. To feature one item, edit a CMS page and use **Insert Widget**. Select **KramKit Quick View Product Link**, choose **Featured Product** and insert the widget. Use a product that has a URL rewrite for that store. Save the page and refresh caches.
3. Open the page as a guest. The product name opens its normal page. The adjacent button previews only that item. The link still works when Quick View is off or JavaScript is unavailable. Missing URL rewrites yield no link.
4. Enable **Show on Related Products and Upsells** to offer the same dialog on product page recommendations. Navigation stays inside the originating list. A single featured product has no neighboring results.

### Adapt the controls to a store view

* **Button Color** offers Forest, Navy and Graphite. **Quick View Button Text** accepts a plain label of up to 48 characters. Leave it blank for the translated default. Check contrast against the actual theme and test the longest store label on a narrow screen.
* **Show Wish List and Compare Actions** lets a shopper activate the original product card's supported controls from the dialog. These shortcuts require an eligible purchase form without option selection. Luma activates the native card action. Hyvä uses its form helper for the matching Magento action, including when the card is outside the viewport. The store controls sign-in, navigation and confirmation. No shortcut appears when the relevant card control is missing.
* **Offer Direct Checkout** can show **Proceed to checkout** after a verified add or when reviewing the drawer. It requires a saved active cart with visible prices, no quote error, the minimum order amount, one-page checkout and either a signed-in shopper or guest eligibility. The link opens Magento checkout. Magento validates the order there.

### Keyboard and display checks

Tab to the product-specific Quick view button and press Enter. The dialog uses the product name. Use Tab and Shift+Tab to reach the labeled photo and product controls, choose options and edit the quantity. Review the status after saving. In the drawer, toggle recommendation checkboxes with Space and verify the announced estimate. Use Enter to open **Change variant** and Escape to cancel. Cancel a removal and press Escape again. Focus should return to the triggering card. Repeat after changing the list, with a narrow viewport, increased text size and forced colors. Verify the actual screen readers and browser combinations used by your customers.

## Choose what happens after a purchase

With **Enable Cart Drawer** and **Open Theme Minicart** both off, confirmation appears in Quick view. The drawer takes priority if both are enabled. The **After Adding** fields for category, search, related products or upsells, and CMS widgets can each override this choice. For example, open the native minicart on categories and keep the editable drawer on search. For a complete drawer rollback, reset all four overrides to **Use the store setting**, turn the drawer off and clean the affected caches.

* **Allow Coupons in the Drawer** lets shoppers apply or remove a single Magento coupon. After an invalid replacement, check that the existing discount is still visible. The drawer shows the saved discount and estimated total. It reports free shipping only after Magento has selected a matching zero-cost rate for a destination.
* **Show Cart Recommendations** uses the optional KramKit Automatic Related Products cart block when its module, main switch and **Show in Shopping Cart** are all enabled. Its policy can return no results. Otherwise, Magento cart cross-sells supply the candidates. Up to three eligible products have a product link and their own Quick view button. A shopper can add a second item and close the drawer to return to the original listing card.
* **Enable Consented Storefront Events** allows a local event only when the storefront's `window.kramKitAjaxCartConsent()` callback returns the boolean `true`. With a missing or failing callback the event is skipped. The module makes no analytics requests. The `kramkit:ajax-cart` event on `window` carries `detail.type` (preview, selection, added, failure or handoff), `detail.product` (catalog ID) and, when available, `detail.lines` (number of confirmed lines). A selection refers to a completed configurable choice. An added event represents a verified cart action, never a paid order. Do not count it again when the native cart refreshes.

Before uninstalling, replace any **KramKit Quick View Product Link** widgets in CMS content with regular product links. For removal of an app/code installation, disable the module with `bin/magento module:disable KramKit_AjaxCart` before removing its directory. Follow the store's normal deployment procedure, rebuild the generated files and assets, then clean caches. Saved Magento cart items remain available.

The preview-only setting controls the dialog. Native add-to-cart buttons remain available on the listing. To roll back, disable **Enable Quick View** for the affected scope and refresh configuration, layout, block HTML and full-page caches. Previously added items remain in the quote.

## Product coverage

| Scenario | Behavior in this build |
|---|---|
| Simple and virtual | The current unit price and applicable quantity breaks follow the selected quantity. Eligible custom options include text, text areas, dates, dropdowns, radio buttons, checkboxes and multiple selections. |
| Configurable | Up to 64 linked children. Start with any attribute using swatches or labeled selectors. An incompatible dependent choice resets. Each saleable variant has its own price, eligible tiers and quantity constraints. A neutral state replaces an unavailable variant photo. |
| Grouped | Up to 12 associated products. Enter a quantity for each desired available member. The displayed amount covers the selected group. Each saved member is checked separately. |
| Bundle | Up to 12 options and 32 eligible selections. Fixed and dynamic pricing support select, radio, checkbox and multiple choices with supported whole-number quantities. |
| Downloadable | Up to 32 links, either included together or chosen individually. Magento guest restrictions apply. The preview never returns file URLs. |
| Product-page handoff | Use the full page for uploads, unsupported time fields, decimal orders, oversized combinations and complex pricing such as tiered bundles. Priced customizations, bundles and downloads require compatible tax and base currency settings. |
| Hidden prices, minimum advertised price, fixed product tax or simultaneous tax-inclusive and tax-exclusive display | Keep pricing and purchase on the product page. |
| Missing, disabled, non-visible or wrong-website products | Return the same unavailable response. Out-of-stock products follow the store's visibility setting. |
| Minimum, increment, stock or option failure | Keep the selection and quantity in the add form for correction. If the option is no longer offered, reopen the product for current choices. |
| Catalog unit price changed since preview | Show the new amount and require a new submission. A saved quote may also reflect quantity rules and discounts. |
| Expired form key | Reload the listing and check the cart before trying again. |
| Network interruption | Automatically check the saved result once after a lost write response. Check the full cart if the result is uncertain. |
| Another tab changed a line | Refuse stale quantity, variant, group and removal requests. Show the current cart for review. |

When the store enables minimum advertised price (MAP), simple and virtual products without an assigned or calculated minimum can still qualify. MAP-applicable composites and products with an assigned minimum use the full product page.

The preview shows up to five product images and a short plain-text summary. Page Builder content and CMS directives are omitted. Price breaks use the quantity being added. If Magento merges an existing line, the saved line can receive a different quantity discount. The drawer reflects Magento’s resulting totals. Magento applies current stock, quantity, tax, promotion and purchase rules when the item is submitted.

## How cart recovery works

On a cached Luma listing, a shopper can click before Magento has initialized the form key. When the cookie is absent, Quick view waits up to four seconds for the native form key provider. Closing during that wait cancels the pending action. No add is sent without a key. A server-side session rejection still requires a reload.

The browser sends a fresh operation identifier with each deliberate change. It holds an unresolved identifier in tab storage when available. If a reply is lost, Quick view checks the saved cart without repeating the write. A tab that closed the dialog during a write checks again the next time it opens Quick view. Magento's checkout session retains up to 12 outcomes for 15 minutes, tied to the store, customer and quote. A missing or expired record cannot confirm a purchase. Keep session locking enabled. Independent sessions, simultaneous writes with session locking disabled and expired records fall outside replay protection.

The drawer uses saved Magento quote totals and the theme's cart-item information. Final shipping and tax can change at checkout. It edits whole-unit quantities on visible simple, virtual and configurable lines when their prices are available. Use the native edit link for additional saved options or open the full cart to handle fractional quantities and complex pricing. Removing a line always requires confirmation. If an item has a restricted price, the drawer omits its price and the cart totals.

## Integration boundaries

* Standard category, search, product and CMS layouts load the enhancement only for enabled placements. The current adapter expects Magento-style product cards with a product link and a product ID. A modern browser with native modal dialogs, fetch, AbortController and Web Crypto is required. Without the enhancement, shoppers can still use the listing.
* On the first Quick view with purchasing enabled, the browser loads `cart.js` alongside the product request. Preview-only pages skip it. Configurable products and the inline editor share `variants.js`. Additional option controls use `product-fields.js` on demand. Simple purchases without options need neither file. Ensure storefront asset rules allow these scripts. If the cart script or required option controls fail to load, the preview keeps the product details and directs the shopper to the full page. A timed-out preview retains the product link. Keep versioned assets available to shoppers with an older page open.
* A same-origin GET request to `kkquickview/product/preview` supplies the selected product ID as `id`. The response is private and must bypass shared proxy caches. The optional `reviews` object contains only `count` and `percent`. The inline editor reuses a matrix within the open dialog or requests a compact variant response with `edit=1`, omitting product descriptions, media and reviews. No quote identifier, form key, raw product HTML or child SKU is returned.
* The dialog sends one POST at a time to `checkout/cart/add` with the active form key. Only marked requests carrying an operation identifier enter the new flow. Magento's add controller saves the item. The module checks completion, the observed quote item and its options, then verifies the saved product, variant and quantity on a fresh quote. The confirmation shows the resulting line quantity, including any earlier units. Luma can apply Magento’s cart and messages sections from the same private response. It reloads sections when that data is missing. Hyvä uses its private content reload event.
* An eligible drawer recommendation can supply an `offer` with the formatted price of one unit. The button submits a marked native add using that displayed price. The server rechecks the current product and order limits. It verifies the resulting quote before reporting success. Ordinary one-unit adds skip formatting higher quantity breaks while the storefront preview and multi-unit submissions retain applicable prices.
* The group action sends a single versioned POST with the selected recommendation IDs and displayed prices. It checks the current recommendation list and product prices, runs the native cart model for each selected product and saves once inside the quote transaction. The response must match every saved line. Check integrations that depend on controller events, because group actions use the cart model directly.
* The private POST route `kkquickview/cart/manage` accepts a review, a quantity update, a variant replacement, a recommendation group, a removal or an enabled coupon action. It uses the active checkout session, the Magento form key and an AJAX request. Editable lines include a `quantity` object with `min`, `max` and `step`. Edits require the current cart version and run under Magento's quote lock. The server checks the current item and variant limits before saving. Keep this endpoint and all cart writes outside shared caches. The module accepts no quote ID from the browser.
* The dialog does not replace the listing's native form or intercept third-party buttons. Test plugins that customize price rendering, restrict catalog access, require extra form fields, listen for theme-specific analytics events or replace the minicart. Keep the module disabled on restricted catalogs until those policies have been checked against direct preview requests.
* The local storefront checks covered Luma 100.4.9 and Hyvä Default and Default CSP 1.5.7. Verify custom themes, access policies, tax rules, customer segments and optional recommendation providers in your deployment. Breeze, headless storefronts, Adobe Commerce B2B permissions and custom checkout integrations remain outside the verified scope of this release.

## Development checks

From a Magento installation with development dependencies and a refreshed copy under `app/code`, run the following checks.

~~~sh
php vendor/bin/phpunit --no-configuration --do-not-cache-result --bootstrap app/autoload.php app/code/KramKit/AjaxCart/Test/Unit
php vendor/bin/phpcs --standard=Magento2 --extensions=php,phtml app/code/KramKit/AjaxCart
node --check app/code/KramKit/AjaxCart/view/frontend/web/js/quick-view.js
node --check app/code/KramKit/AjaxCart/view/frontend/web/js/cart.js
node --check app/code/KramKit/AjaxCart/view/frontend/web/js/product-fields.js
node --check app/code/KramKit/AjaxCart/view/frontend/web/js/variants.js
~~~

The frontend suite renders the template, simulates network timing and runs the delivered JavaScript. The initial script and stylesheet must stay under 7.5 KiB with gzip. A simple purchase has an 8.6 KiB JavaScript budget and a 12 KiB budget including styles. Variant controls must stay below 2.5 KiB, configurable JavaScript below 11 KiB and optional fields below 1.6 KiB. Fetching all four scripts in one session has a 12.5 KiB budget.

Edit the readable JavaScript and CSS in [dev/frontend](dev/frontend/js/quick-view.js). The [asset builder](dev/build-assets.cjs) writes the production copies under `view/frontend/web`. Use Node.js 22 or newer. Run the following from the Magento root. To regenerate assets after a source change, run the build command without `--check`, rerun the checks and redeploy static content.

~~~sh
(
    set -e
    test_dir=$(mktemp -d)
    trap 'rm -r "$test_dir"' EXIT
    npm install --prefix "$test_dir" --ignore-scripts --no-audit --no-fund --no-save jsdom@26.1.0 terser@5.44.1 clean-css@5.3.3
    export NODE_PATH="$test_dir/node_modules"
    node app/code/KramKit/AjaxCart/dev/build-assets.cjs --check
    node --test app/code/KramKit/AjaxCart/Test/Frontend/*.test.cjs
)
~~~

See [release notes](CHANGELOG.md) and the [license](LICENSE).
