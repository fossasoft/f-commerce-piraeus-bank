# Piraeus Bank for f-commerce

Card and IRIS payments with ePay Paycenter of Piraeus Bank (Euronet Merchant Services, redirection method). The customer pays on the secure page of the bank and comes back to the shop.

- Cards and IRIS, whatever your account has
- Interest-free installments, by the total of the order
- The order is marked as paid only by an answer that the bank signed
- When the customer closes the browser too early, the shop asks the bank by itself, each hour
- Orders that changed while the customer was paying, or were paid twice, are marked for you to look at
- Separate test and live accounts
- English and Greek

Needs f-commerce 2.8.0 or newer, and euro.

## Install

In the admin, open **Extensions > Installer > Add from GitHub** and paste `https://github.com/fossasoft/f-commerce-piraeus-bank`. Then open **Extensions > Extensions > Payments**, press **Install** beside Piraeus Bank and then **Edit**.

Or over SSH, in the shop's folder:

```sh
php fc package github https://github.com/fossasoft/f-commerce-piraeus-bank
php fc extension install payment piraeus_bank
```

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

- Refunds are made on the page of the bank, not in the shop.
- Orders that went to the bank and were not paid have no status. Find them in Sales > Orders with the filter for missing orders. The **Piraeus Bank** tab of an order can ask the bank what happened.
- If a firewall in front of the shop blocks the answers of the bank, payments are found an hour later. Let the callback address through.

## Remove

Uninstall it in Extensions > Payments, then in Extensions > Installer. The table with the payments (`piraeus_bank_payment`, after your table prefix) stays.

## Build

`./build.sh` writes `dist/piraeus_bank.fcmod.zip` and its checksum. Raise the version in `package/install.json` for each release.

This extension is made by Fossasoft. Piraeus Bank and Euronet did not make it and do not support it.
