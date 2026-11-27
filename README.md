# CoinsPay for VirtueMart, HikaShop and JoomShopping

Accept cryptocurrency in a Joomla shop. The buyer pays on the CoinsPay payment page, the order gets its status by itself, and the money goes on to your own wallets.

## Requirements

- Joomla 3.10, 4, 5 or 6 with PHP 7.0 to 8.5.
- One of the shops:
  - VirtueMart 3.8 or 4 (Joomla 3.10 to 5), or VirtueMart 5.0 RC (Joomla 6). VirtueMart 5 is still a release candidate, and the checkout of 5.0 RC has a bug of its own that affects every payment method: "Confirm Purchase" can send the buyer back to the cart with "Your cart has been updated" instead of placing the order. Use VirtueMart 4 for a live shop until VirtueMart 5 is released.
  - HikaShop 6 (Starter, Essential or Business) on Joomla 3.10 to 6. HikaShop 6 itself needs PHP 7.2 or newer.
  - JoomShopping 4.18 (Joomla 3) or 5 (Joomla 4 to 6).
- A [CoinsPay](https://coinspay.app) account with a shop.

## Description

The module adds a payment method to the shop. The buyer places the order, goes to the CoinsPay payment page, picks a coin and a network and pays. When the payment is confirmed, the order gets the status you chose for "Paid", the way it does with any payment method of the shop: stock, e-mails and invoices follow your shop's settings.

Prices stay in your shop's currency. CoinsPay converts the amount at the current rate and holds the coin amount for 30 minutes, so the rate does not change while the buyer opens their wallet.

### Coins and networks

More than 30 coins and tokens on TRON, Ethereum, BNB Smart Chain, Solana, Bitcoin and Litecoin, among them USDT, USDC, BTC, ETH, BNB, TRX, LTC and SOL. The full list is on [coinspay.app/coins](https://coinspay.app/coins). You can limit the payment page to stablecoins.

### What the module takes care of

- Every event of the invoice has its own order status that you choose: placed and waiting, money on its way, partly paid, paid, paid late, overpaid, marked as paid in the dashboard, expired, cancelled. The module adds two statuses of its own, "Awaiting crypto payment" and "Crypto payment review"; each event also writes a comment with the amount, the coin, the network and the transaction to the order history.
- An order is marked paid exactly once, even when the webhook, the buyer's return and the polling arrive at the same moment.
- Webhooks are signed and checked, and the module reads every invoice back from CoinsPay instead of trusting the event.
- If webhooks do not arrive, the module checks unpaid invoices every 5 minutes: on Joomla 4.1+ with the task "CoinsPay: check invoices" of the Joomla scheduler, on Joomla 3 with a cron address.
- When the buyer comes back from the payment page, the module checks the invoice at once.
- Money that does not fit the order is not lost: a payment of a different amount, a payment for an order you cancelled, a payment after the invoice expired, a partly paid invoice that expired. The order gets the status you chose for that event, "Crypto payment review" by default, with the details in its history.
- When you cancel an unpaid order in the shop, the module cancels its invoice, so the buyer can no longer pay it: in HikaShop at once, in VirtueMart and JoomShopping at the next check.
- With a test key the payment method works only for the test buyer (a link in the settings), so real buyers do not pay test invoices while you test.
- Several payment methods with CoinsPay in one shop (VirtueMart, HikaShop), each with its own key.
- A live invoice is not lost when you put a test key in for a while: it waits for the live key, and the panel says how many wait.
- English and Russian.

### Why CoinsPay

Payments go straight to your wallets. Each network takes up to five payout addresses with percentage shares, for example 70% to you and 30% to a partner, and nothing is kept on the platform.

The fee is as low as 0.3% of each payout: the rate goes down as the monthly turnover of all your shops grows. There is no monthly or setup fee. For the first 10 days after your first payment, payouts up to $500 carry no fee. You can let the buyer pay the CoinsPay fee and the network fee on top of the price. Details are on the [pricing page](https://coinspay.app/pricing).

## Installation

Each shop has its own archive in the releases of this repository:

| Shop | Archive |
|---|---|
| VirtueMart | `coinspay-virtuemart-<version>.zip` |
| HikaShop | `coinspay-hikashop-<version>.zip` |
| JoomShopping | `coinspay-joomshopping-<version>.zip` |

The HikaShop plugin is also listed in the [HikaShop Marketplace](https://www.hikashop.com/marketplace/product/385-coinspay-payment.html); its download button leads to the latest release here.

In the Joomla Extensions Directory: [CoinsPay for HikaShop](https://extensions.joomla.org/extension/coinspay-for-hikashop/) and [CoinsPay for JoomShopping](https://extensions.joomla.org/extension/coinspay-for-joomshopping/).

In the administrator of Joomla open System → Install → Extensions (Extensions → Manage → Install on Joomla 3), choose the archive and upload it. It is a Joomla package with two parts: the payment method of the shop and the task of the scheduler. On Joomla 4.1+ the package turns the task on and makes "CoinsPay: check invoices (<shop>)" in System → Scheduled Tasks, every 5 minutes.

The module adds the tables `#__coinspay_<shop>_invoice` and `#__coinspay_<shop>_kv` and the two order statuses.

The installation guide is also available as a separate document in [English](docs/install-en.md) and [Russian](docs/install-ru.md).

## Configuration

Where the settings are:

| Shop | Where |
|---|---|
| VirtueMart | VirtueMart → Shop → Payment Methods → New: choose "CoinsPay for VirtueMart" as the payment method and save, then open the Configuration tab |
| HikaShop | Components → HikaShop → System → Payment methods → New → CoinsPay |
| JoomShopping | Components → JoomShopping → Options → Payments → Cryptocurrency (made by the installation, unpublished) |

Then:

1. In the CoinsPay dashboard open your shop:
   - under "API keys" create a key with "Invoices only" access and paste it into "API key". The module needs nothing more, and such a key cannot withdraw money;
   - under "Webhook" enter the "Webhook address" the panel of the settings shows, save, and copy the `whsec_…` secret into "Webhook secret".
2. Save. The panel at the top of the settings shows your CoinsPay shop and the key mode. Press "Send test event" in the CoinsPay dashboard and reload the settings: the panel shows when the event came.
3. Check the order statuses of the events (the defaults are below), publish the method, and make a test payment before you take real ones, as described in [First payment: a test one](#first-payment-a-test-one).

| Event | Default status |
|---|---|
| Order placed, waiting for the payment | Awaiting crypto payment |
| Paid; paid late, overpaid, marked as paid manually | the shop's "paid" status: Confirmed (VirtueMart, HikaShop), Paid (JoomShopping) |
| Payment on its way, partially paid | the status stays, a comment is written |
| Paid with a different amount, paid order the shop cancelled, test payment not by the test buyer, expired or cancelled partly paid | Crypto payment review |
| Expired or cancelled unpaid | Cancelled |

Other settings:

| Field | Default | What it does |
|---|---|---|
| Time to pay, minutes | 60 | From 15 to 1440 |
| Return the buyer to the shop automatically | Yes | After the payment the payment page takes the buyer back to the shop |
| Accept stablecoins only | No | The buyer can pay in USDT, USDC and other stablecoins only |
| The buyer pays the CoinsPay fee / network fee | No | The fees are added to the buyer's amount |
| With a test key, show the method to the test buyer only | Yes | See [Test mode](#test-mode) |
| Order cancel statuses | Cancelled (and Denied in VirtueMart) | Putting an order into one of them cancels its open invoice |
| Debug log | No | Every step goes to `administrator/logs/coinspay.php`; errors are logged always |
| API address | Empty | Leave empty: the module then uses `https://coinspay.app/api/v1`. Another address must start with `https://` |

The prices must be in a currency CoinsPay accepts; the panel says whether the shop's currency is. When the buyer's currency is not accepted, the invoice is made in the shop's main currency at the rate of that moment, and the order expects that amount while its total stays the same.

In HikaShop the module also:

- adds "Awaiting crypto payment" to the unpaid order statuses of the HikaShop configuration on the first installation, so the buyer can pay the order later from their account ("Pay now"). If you take it out, updates leave it out;
- sends the payment notification of HikaShop (the "Payment notifications email address" of its configuration) whenever an invoice event changes the order status, with the note of the event.

The module makes its two order statuses once. If you delete one, it is not made again: choose another status for its events.

### Languages

The texts of the module (order notes, messages to the buyer, the settings) are in the language files of the extension, in English and Russian, as `COINSPAY_…` strings: `plg_vmpayment_coinspay.ini`, `plg_hikashoppayment_coinspay.ini` and, for JoomShopping, `files_coinspay_joomshopping.ini` (in `components/com_jshopping/payments/pm_coinspay/language`). Change any of them in System → Language Overrides, or add a translation in `administrator/language/<tag>/<tag>.<file>.ini`; a language without a file shows English. Order notes are written in the default administrator language, messages to the buyer in the language of the page.

### Checks of unpaid invoices

On Joomla 4.1+ the task "CoinsPay: check invoices" runs every 5 minutes. With the lazy scheduler of Joomla (on by default) it runs as people visit the site; on a quiet site set up a cron job for the scheduler as the Joomla documentation describes. On Joomla 3 add the cron address the panel shows to the cron of your hosting, every 5 minutes. The panel tells when the last check ran.

## Test mode

With a test key (`cpk_test_…`) invoices are paid with a button on the payment page and no coins move. The payment method then works only in the browser that opened the test buyer link of the panel ("Open the shop as the test buyer"), for a day: VirtueMart and HikaShop do not show it to other buyers, JoomShopping shows it but refuses it at the payment step. A test payment completes only the orders of the test buyer; for any other order it gives "Crypto payment review".

### First payment: a test one

Every shop is set up its own way: its address, web server rules, other extensions. Pay one order in test mode first. It takes five minutes and goes through the whole path a real payment takes, with no money moving.

1. In the CoinsPay dashboard create a key with "Invoices only" access and tick "Test key": it starts with `cpk_test_`. Paste it into "API key", set "Debug log" to Yes and save.
2. Open the link "Open the shop as the test buyer" of the panel, put a product into the cart and order it with the CoinsPay method. On the CoinsPay payment page, marked "Test invoice", pick a coin and press "Pay".
3. Within a minute the order should get the "paid" status, with the payment in its history.
4. Clean up: cancel the test order, set "Debug log" back to No, and replace the test key with a live one (without "Test key").

If the order does not change, send `administrator/logs/coinspay.php` and what the panel shows to [CoinsPay support](https://t.me/coinspayapp) or support@coinspay.app.

## Support

The module is made and supported by CoinsPay: support@coinspay.app, [Telegram](https://t.me/coinspayapp), or an issue in this repository. The makers of the shops (iStraxx, Hikari Software, MAXXmarketing) and the Joomla! Project do not support it.

## Updates

From 0.1.2 the package has an update server: a new version shows in System → Update → Extensions and installs from there, with the settings kept. Version 0.1.1 and older have none: upload the new archive in System → Install → Extensions over the installed package once, and later versions come through the update.

## Removal

Uninstall the package "CoinsPay for <shop>" in System → Manage → Extensions. It removes the payment plugin, the task and the tables `#__coinspay_<shop>_invoice` and `#__coinspay_<shop>_kv`. The two order statuses stay, since orders may have them, and so do the payment methods (in JoomShopping unpublished); an installation again takes them back.

Uninstall only when no CoinsPay invoice is waiting for payment: with the tables gone, the module no longer knows the invoices made before, and a payment that comes for one of them does not reach its order. Such a payment shows in the CoinsPay dashboard: complete the order by hand or refund it.

## Development

```
core/                 the core: API client, decisions, payment, webhook, polling; en and ru texts
core/joomla/          Joomla 3 to 6: database, settings of a method, webhook and cron, panel, fields, task
virtuemart/           plg_vmpayment_coinspay: the payment plugin (vmPSPlugin), VmStore, form fields
hikashop/             plg_hikashoppayment_coinspay: the payment plugin (hikashopPaymentPlugin), HikaStore
joomshopping/         file_coinspay_joomshopping: pm_coinspay (PaymentRoot), JsStore, the installer
task/                 the task plugins of the scheduler, one per shop
package/              the package manifest and installer
bin/build.php         dist/: the three packages
```

The core makes no Joomla calls; each shop implements `CoinsPay_Store` (orders, statuses, addresses) on top of the shared Joomla layer. A new status goes through the shop's own code: `updateStatusForOneOrder` of VirtueMart, `modifyOrder` of HikaShop, the order status model of JoomShopping (which also finishes the order the way it does after an online payment). The code uses only classes that Joomla 3.10 and 6 both have and PHP 7.0 syntax; the build checks it.

Checks and the build:

```bash
P=$(pwd)
docker run --rm -v "$P:/app" -w /app composer:2 install
docker run --rm -v "$P:/app" -w /app php:7.4-cli vendor/bin/phpunit
docker run --rm -v "$P:/app" -w /app php:8.5-cli vendor/bin/phpunit
docker run --rm -v "$P:/app" -w /app php:7.4-cli vendor/bin/phpcs -q
docker run --rm -v "$P:/app" -w /app composer:2 php bin/build.php
```

## License

GPL-3.0-or-later, see [LICENSE](LICENSE).

VirtueMart, HikaShop, JoomShopping and Joomla are trademarks of their owners. This module is made by CoinsPay and is not affiliated with or endorsed by them.
