# CoinsPay for VirtueMart, HikaShop and JoomShopping: installation

## What you need

- Joomla 3.10, 4, 5 or 6 with PHP 7.0 to 8.5.
- VirtueMart 3.8 or 4, HikaShop 6 (needs PHP 7.2+) or JoomShopping 4.18 / 5.
- A CoinsPay account with a shop: [coinspay.app](https://coinspay.app).

## 1. Install the package

Download the archive of your shop from the releases: `coinspay-virtuemart-<version>.zip`, `coinspay-hikashop-<version>.zip` or `coinspay-joomshopping-<version>.zip`.

In the administrator of Joomla open System → Install → Extensions (Extensions → Manage → Install on Joomla 3) and upload the archive. On Joomla 4.1+ the package also makes the task "CoinsPay: check invoices" in System → Scheduled Tasks, every 5 minutes.

## 2. Make the payment method

- VirtueMart: VirtueMart → Shop → Payment Methods → New. Enter the name buyers see (for example "Crypto: USDT, BTC, ETH"), choose "CoinsPay for VirtueMart" as the payment method, set Published to Yes and save. Then open the Configuration tab.
- HikaShop: Components → HikaShop → System → Payment methods → New → CoinsPay.
- JoomShopping: Components → JoomShopping → Options → Payments → "Cryptocurrency". The installation made it, unpublished.

## 3. Connect your CoinsPay shop

1. In the CoinsPay dashboard open your shop → "API keys", create a key with "Invoices only" access and paste it into "API key".
2. In the dashboard open "Webhook", enter the "Webhook address" shown in the panel at the top of the settings, save, and copy the `whsec_…` secret into "Webhook secret".
3. Save the settings. The panel shows your CoinsPay shop and whether the key is a test or a live one. Press "Send test event" in the dashboard and reload the settings: the panel shows when the event came.
4. Check the order statuses of the events. The defaults: placed → "Awaiting crypto payment", paid → Confirmed (VirtueMart, HikaShop) or Paid (JoomShopping), expired or cancelled unpaid → Cancelled, anything that needs your look → "Crypto payment review".

## 4. Make a test payment

1. Create a key with "Invoices only" access and "Test key" ticked (`cpk_test_…`), paste it into "API key", set "Debug log" to Yes and save.
2. Open "Open the shop as the test buyer" from the panel. In that browser, put a product into the cart and order it with CoinsPay. On the payment page, marked "Test invoice", pick a coin and press "Pay".
3. Within a minute the order gets the "paid" status, with the payment in its history.
4. Cancel the test order, set "Debug log" to No, and replace the test key with a live one.

## 5. Checks of unpaid invoices

Joomla 4.1+: the task "CoinsPay: check invoices" runs every 5 minutes as people visit the site. On a quiet site, set up a cron job for the Joomla scheduler.

Joomla 3: add the cron address shown in the panel to the cron of your hosting, every 5 minutes.

## Updates

New versions show in System → Update → Extensions and install from there; the settings stay. Before 0.1.2 there was no update server: upload the new archive over the installed package once.

## Removal

Uninstall the package "CoinsPay for <shop>" in System → Manage → Extensions, when no CoinsPay invoice is waiting for payment. It removes the module, the task and its tables; the order statuses "Awaiting crypto payment" and "Crypto payment review" stay.

## Help

[CoinsPay support](https://t.me/coinspayapp), support@coinspay.app. Attach `administrator/logs/coinspay.php` and what the panel shows.
