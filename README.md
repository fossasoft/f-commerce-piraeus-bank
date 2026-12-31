<p align="center">
  <picture>
    <source media="(prefers-reduced-motion: reduce) and (prefers-color-scheme: dark)" srcset=".github/assets/loop-dark-still.webp">
    <source media="(prefers-reduced-motion: reduce)" srcset=".github/assets/loop-light-still.webp">
    <source media="(prefers-color-scheme: dark)" srcset=".github/assets/loop-dark.webp">
    <img src=".github/assets/loop-light.webp" alt="Looping 3D animation: a card goes into a safe and three equal stacks of coins rise" width="480">
  </picture>
</p>

<h1 align="center">Piraeus Bank for f-commerce</h1>

<p align="center">Card and IRIS payments with ePay Paycenter, on the secure page of the bank.</p>

<p align="center">
  <a href="https://github.com/fossasoft/f-commerce-piraeus-bank/releases/latest"><img src="https://img.shields.io/github/v/release/fossasoft/f-commerce-piraeus-bank?style=flat-square&label=release&color=171717&labelColor=52525b" alt="Latest release"></a>
  <a href="https://f-commerce.io"><img src="https://img.shields.io/badge/f--commerce-2.8.0%20or%20newer-171717?style=flat-square&labelColor=52525b" alt="f-commerce: 2.8.0 or newer"></a>
  <a href="LICENSE.md"><img src="https://img.shields.io/badge/licence-GPL--3.0-171717?style=flat-square&labelColor=52525b" alt="licence: GPL-3.0"></a>
</p>

<p align="center">
  <a href="https://f-commerce.io">f-commerce.io</a> ·
  <a href="https://docs.f-commerce.io/extensions">Documentation</a> ·
  <a href="https://github.com/fossasoft/f-commerce-piraeus-bank/releases/latest">Download</a> ·
  <a href="https://github.com/fossasoft/f-commerce-piraeus-bank/issues">Report a problem</a> ·
  <a href="https://fossasoft.com">Fossasoft</a>
</p>

```sh
php fc package github https://github.com/fossasoft/f-commerce-piraeus-bank
php fc extension install payment piraeus_bank
```

## What it does

| | |
|---|---|
| **Cards and IRIS** | Whatever your account has |
| **Installments** | Interest-free, by the total of the order |
| **Signed answers only** | An order is marked as paid only by an answer that the bank signed |
| **Nothing gets lost** | When the customer closes the browser too early, the shop asks the bank by itself, each hour |
| **Double checks** | Orders that changed while the customer was paying, or were paid twice, are marked for you to look at |
| **Test and live** | Separate accounts, one switch |
| **Languages** | English and Greek |

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/assets/settings-dark.webp">
    <img src=".github/assets/settings-light.webp" alt="The settings page of Piraeus Bank in the f-commerce admin" width="760">
  </picture>
</p>

## How it works

1. The customer chooses card or IRIS at the checkout.
2. They pay on the page of the bank (Euronet Merchant Services, redirection method). Card numbers never reach your shop.
3. The bank sends a signed answer. The shop checks the signature and the amount, and marks the order as paid.

## What you need

- f-commerce 2.8.0 or newer, with euro
- An ePay Paycenter account of Piraeus Bank

## Install

**In the admin**

1. Open **Extensions > Installer > Add from GitHub** and paste:

   ```text
   https://github.com/fossasoft/f-commerce-piraeus-bank
   ```

2. Open **Extensions > Extensions > Payments**, press **Install** beside Piraeus Bank and then **Edit**.

**Over SSH**, in the shop's folder, run the commands at the top of this page.

**From a file:** download `piraeus_bank.fcmod.zip` from the [latest release](https://github.com/fossasoft/f-commerce-piraeus-bank/releases/latest) and upload it in **Extensions > Installer**. Keep the file name: it is the extension's code.

## Set up

1. The settings page shows two addresses. Send them to the bank with the IP address of your server, and ask for the answer with **POST**. The success, failure and backlink address is the same one.
2. The bank gives you a test account: Acquirer ID, Merchant ID, POS ID, username and password. Fill in the **Test account** tab, leave **Mode** on Test, turn **Status** on and do the tests the bank asks for.
3. When the bank gives you the live account, fill in the **Live account** tab and set **Mode** to Live.
4. Turn on the shop's scheduled tasks (`cron.php`), if they are not on. Without them, a payment whose answer got lost stays unpaid in the shop.

| Setting | |
|---|---|
| Installments | `100:3, 300:6` means up to 3 from 100 € and up to 6 from 300 €. The bank must turn them on in your account. IRIS has none. |
| Orders | The order status after a payment, while IRIS is waiting, and when the order changed while the customer was paying |

Other user groups need access to `extension/piraeus_bank/payment/piraeus_bank` in System > Users > User Groups.

## Good to know

- It was tested against a stand-in of the bank's service, not with a real account yet. Do the bank's tests on the test account before you go live.
- Refunds are made on the page of the bank, not in the shop.
- Orders that went to the bank and were not paid have no status. Find them in Sales > Orders with the filter for missing orders. The **Piraeus Bank** tab of an order can ask the bank what happened.
- If a firewall in front of the shop blocks the answers of the bank, payments are found an hour later. Let the callback address through.

## Update

**Extensions > Installer > Check** looks for a new release here, then press **Update**. Your settings stay. To update by itself, turn on **Automatic updates** for the package and schedule this from the shop's folder:

```sh
php fc package auto-update
```

## Remove

Uninstall it in Extensions > Payments, then in Extensions > Installer. The table with the payments (`piraeus_bank_payment`, after your table prefix) stays.

## For developers

`./build.sh` writes `dist/piraeus_bank.fcmod.zip` and its checksum. Raise the version in `package/install.json` for each release.

How extensions are made: [docs.f-commerce.io/extensions](https://docs.f-commerce.io/extensions).

## More for your shop

| | |
|---|---|
| Payments | [myPOS](https://github.com/fossasoft/f-commerce-mypos) |
| Couriers | [ACS Courier](https://github.com/fossasoft/f-commerce-acs-courier) · [ELTA Courier](https://github.com/fossasoft/f-commerce-elta-courier) |
| Marketplaces and feeds | [Skroutz](https://github.com/fossasoft/f-commerce-skroutz) · [BestPrice](https://github.com/fossasoft/f-commerce-bestprice) · [Product Feeds](https://github.com/fossasoft/f-commerce-product-feeds) |
| Analytics and ads | [Google Analytics and Ads](https://github.com/fossasoft/f-commerce-google) · [Meta Pixel](https://github.com/fossasoft/f-commerce-meta) · [TikTok Pixel](https://github.com/fossasoft/f-commerce-tiktok) |
| Search | [Smart Search](https://github.com/fossasoft/f-commerce-smart-search) |
| Alerts | [Telegram Alerts](https://github.com/fossasoft/f-commerce-telegram) |
| Languages | [Greek language pack](https://github.com/fossasoft/f-commerce-greek) |

The extensions that come with the shop are in the [catalog](https://f-commerce.io/marketplace).

## Licence

[GNU GPL version 3](LICENSE.md). This extension is made by Fossasoft. Piraeus Bank and Euronet did not make it and do not support it.

---

<p align="center">
  Made by <a href="https://fossasoft.com">Fossasoft</a> for <a href="https://f-commerce.io">f-commerce</a>, the free, open source shop you host yourself.<br>
  <a href="https://github.com/fossasoft/f-commerce">Source code</a> · <a href="https://docs.f-commerce.io">Documentation</a> · <a href="https://demo.f-commerce.io">Live demo</a> · <a href="https://discord.gg/4hR8AMYH6">Discord</a>
</p>
