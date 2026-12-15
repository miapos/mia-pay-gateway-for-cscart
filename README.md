# MIA POS Payment Gateway for CS-Cart

Integrate the **MIA POS** payment system into your CS-Cart store to accept online payments via QR codes and Request to Pay (RTP).

Version 1.0.6

## Description

MIA POS, provided by Finergy Tech, allows secure payment processing using QR codes and direct payment requests. This module supports automatic order status updates and multilingual integration.

### Features
- Accept payments via QR codes.
- Support for Request to Pay (RTP) payments.
- Automatic order status updates.
- Secure signature-based payment processing.
- Multilingual support: RO, RU, EN.

## Requirements
- MIA POS account registration with Finergy Tech.
- CS-Cart version **4.7.2+**.
- The MDL currency must be set up in the store (code MDL, with its rate to the primary currency); the buyer places the order in MDL.
- The MDL rate is taken from the store settings when the payment is created. The payment keeps its amount in MDL, so a later change of the rate does not affect payments already started. The amount is rounded to the number of decimal places the MDL currency has in the store: keep two.
- PHP 7.2 or higher.
- Enabled PHP extensions: **curl**, **json**, **openssl**.
- Active SSL certificate for secure transactions.

## Installation
1. Download the MIA POS module archive.
2. In the CS-Cart admin panel, go to **Add-ons** > **Manage add-ons**.
3. Upload the MIA POS module using the **Upload & Install** button.
4. Once installed, go to **Administration** > **Payment methods** and click “+” to add a new payment method.
5. In the **Processor** dropdown menu, find and select **MIA POS**.
6. Configure the required settings in the **Configure** tab and save.

## Updating from version 1.0
1. Copy only the `app/` and `design/` folders of the new archive over the installed ones, keeping their paths. Do not copy the README files or the `var/` folder of the archive into the shop's web root: the README files would be readable by anyone, and the add-on uses the `var/langs` files only at installation. Do **not** uninstall and reinstall the add-on: uninstalling drops the `mia_pos_payments` table, clears the settings of the MIA POS payment methods and disables them, so the orders in progress lose their MIA POS payment and can no longer be paid by it.
2. Version 1.0.1 adds the language variables `mia_pos.text_payment_processing`, `mia_pos.error_order_busy` and `mia_pos.error_payment_start`. Copying the files does not add them: until you add them in **Administration** > **Languages** > **Translations**, the messages show in English in every language. The EN, RO and RU texts are in `app/addons/mia_pos/database/data.sql`.
3. A payment started on version 1.0.2 in a store whose primary currency is not MDL does not match by amount after the update to 1.0.3, and the order is not marked paid; the order gets a note for the staff. Check such orders manually. If the buyer's payment has been received, decide manually whether to count it toward the order or return it to the buyer; ask the buyer to pay again only if the payment has not been received. It is best to update when there are no started but unpaid MIA POS payments.
4. Version 1.0.4 works as soon as the files are copied: the amounts of new payments are kept in the store's own storage (the `storage_data` table), and no table is changed. A payment started on an earlier version has no saved amount and is checked as in 1.0.3: against the order total converted at the MDL rate of the moment when the payment is confirmed. Until such payments are finished, do not change the MDL rate and do not disable the MDL currency.
5. Version 1.0.5: the settings do not have to be entered again. Copy both folders before you open the payment method: the new settings page without the new `app/` folder would erase the saved secret key. Then clear the template cache, or the store may keep showing the old settings page: open the admin panel once with `?ctpl` added to its address (`admin.php?ctpl`, with the name of your admin script).
6. Version 1.0.5 adds the language variables `mia_pos.text_order_processed` and `mia_pos.secret_key_saved` and changes the text of `mia_pos.text_payment_processing`. Nothing has to be added: the buyer gets both messages in EN, RO or RU from the add-on itself, also instead of the previous standard text. Only the note under the key field on the settings page shows in English until you add `mia_pos.secret_key_saved`. If you changed the text of `mia_pos.text_payment_processing` yourself, it is kept: add the request not to pay again to it.
7. Version 1.0.6 adds the language variables `mia_pos.error_secret_key_address` and `mia_pos.error_base_url_https`, two messages for the administrator. Nothing has to be added: until you add them, these messages show in English.

## Settings
1. **Merchant ID**: Your unique MIA POS merchant identifier.
2. **Terminal ID**: Provided by MIA POS during registration.
3. **Secret Key**: Secret key for API authentication. The settings page does not show the saved key: leave the field empty to keep it, or enter a new key to replace it.
4. **API Base URL**: Endpoint for communication with MIA POS API. A new address must start with `https://`. When you change it, enter the secret key for the new address.
5. **Order Statuses**:
    - **Pending Payment**: Status when the payment is pending.
    - **Successful Payment**: Status when the payment is completed successfully.
    - **Failed Payment**: Status when the payment fails.
6. **Language**: Choose the preferred language for the payment page (RO, RU, EN).
7. **Direct Redirect** *(optional)*: When enabled and Payment Type is QR, mobile users are automatically redirected to the banking app when the checkout page opens, without needing to tap a button manually. The page continues polling payment status in the background and redirects to the success/fail URL upon completion.

### Changing the Terminal ID
The add-on accepts only payments of a Terminal ID set in one of the store's MIA POS payment methods. When the Terminal ID is changed, a payment started before the change no longer completes its order: the callback is refused, and the PHP error log and the shop's event log get the line "the terminal of the payment is not the Terminal ID of any MIA POS payment method".
1. Change the Terminal ID when no order waits for a MIA POS payment.
2. If such orders remain, find the payment of each order in MIA POS by the order number. If it is paid, set the order status by hand. If it is not, the buyer can pay again.

## Debug log
Callbacks refused before the signature check are written to the shop's event log only when `MIA_POS_DEBUG` is on. Two refusals are logged whatever this setting, in the PHP error log and the event log, each at most once every 10 minutes: a callback of a terminal that is not in the settings (see "Changing the Terminal ID") and one with fields the add-on does not know. To see every refusal while you set up the add-on, add `define('MIA_POS_DEBUG', true);` to `config.local.php`, and remove it when you are done. Callbacks with a valid signature are logged in the event log whatever this setting; refusals of them, payments that cannot be applied, a signature check that cannot run (HTTP 503) and errors while a callback is processed (HTTP 500) also go to the PHP error log; MIA POS sends such callbacks again.

## Testing
1. Use the MIA POS test environment and credentials provided by Finergy Tech.
2. Simulate payments using test QR codes and validate order status updates.
3. Verify callback notifications for successful and failed payments.

## Changelog

### 1.0.6
- When the API address is changed, the secret key for that address has to be entered.
- A new API address must start with `https://`. An address that is already saved goes on working.
- The messages to the buyer are shown on every supported CS-Cart version, 4.7.2 and later. `addon.xml` now names 4.7.2 as the oldest version too.

### 1.0.5
- The key field on the settings page is always empty: the saved secret key is not shown. An empty field keeps the saved key. After an update from 1.0.0-1.0.4 the settings do not have to be entered again.
- A callback refused because its terminal is not the Terminal ID of any MIA POS payment method leaves a line in the PHP error log and the event log, without any values, also with `MIA_POS_DEBUG` off (then at most one every 10 minutes). What to do with orders started before a change of the Terminal ID: see "Changing the Terminal ID".
- The order number of a callback is accepted only when it is made of digits.
- A buyer who opens the return link of an order the store has already processed further (shipped or cancelled, for example) sees that the order has already been processed, not a payment verification error.
- The message "Your payment is being processed" now asks the buyer not to pay again, and it stays on the page until the buyer closes it.
- The order's current payment is read again under the order lock, together with the order status: when the buyer has just started a new payment, a callback or a return from the fail page for an earlier payment that did not succeed no longer changes the order.
- When the buyer presses the pay button again while MIA POS is still processing the first request, or while the order is being updated, the buyer is asked to try again in a minute, without the words "Payment failed".
- Uninstalling the add-on deletes everything it keeps in the store's own storage, not only the saved amounts.

### 1.0.4
- A payment is checked against the amount in MDL it was created for, not against the order total converted again at the current rate. A change of the MDL rate, or disabling the MDL currency, after the payment was started no longer keeps a paid order waiting. The amount is saved for each payment of the order, so an earlier payment of the order is checked against its own amount.
- If the order total has changed since the payment was started, the payment for the previous total does not complete the order, and the staff gets a note.
- When the amount does not match, the staff note and the log say what was compared: the amount of the payment and the saved amount, the previous and the current order total, or that the store has no usable MDL rate. The log line about an order without a usable MDL amount names the reason.
- A repeated callback for an order this payment has already paid is answered as already paid, also when the order total or the MDL rate has changed since.
- If the amount cannot be saved when the payment is started, the payment goes on, the log gets a line, and the payment is checked as in 1.0.3. If the saved amount is damaged, the order keeps waiting and the staff gets a note; if it cannot be read, the callback is answered with an error and MIA POS repeats it.
- Uninstalling the add-on deletes the saved amounts.

### 1.0.3
- The MIA POS payment amount is now in MDL: when the store's primary currency is not MDL, the order total is converted with the MDL exchange rate set in the store, and the same amount is checked when the payment is confirmed.
- An order without a usable MDL rate (the currency is missing or its rate is zero or invalid) is not paid with this method: no payment is created and the buyer sees the message that the currency is not supported.

### 1.0.2
- When the buyer starts the payment for the same order again (presses the pay button twice or pays from a second tab), the add-on sends MIA POS the same request, so while the earlier payment can still be paid the buyer gets that payment instead of a second one. This needs a MIA POS server that returns the payment of a repeated request; a server without that rule creates a new payment, as before.
- The return links carry one token per order, computed from the secret key, the terminal and the order. The links of the order's earlier payments lead to the check of its current payment; a paid earlier payment still pays the order through its callback.
- A payment does not start without the secret key: the buyer sees "MIA POS configuration is incomplete. Please check the settings.", and MIA POS is not called.
- A return to the success page while the payment is not confirmed yet shows "Your payment is being processed" and does not change the order: the callback updates it. The return to the fail page works as before.

### 1.0.1
- An order is marked paid only after the MIA POS API confirms the payment: this shop's terminal, the order, its total and currency. An order in any paid status counts as paid.
- Callbacks with a field MIA POS does not sign, a value with `;` or a missing required field are refused. Every callback refused before the signature check gets the same answer.
- The buyer's return to the success or fail page changes the order only by the MIA POS API answer. When the buyer returns while a callback is updating the same order, the buyer sees a neutral "Your payment is being processed" message instead of an error.
- A new payment starts only for an order that is new or waits for payment. Starting it locks the order and re-reads it: an order paid or closed meanwhile keeps its status, and no new payment is started.
- If the buyer started the payment twice and paid the earlier QR, that payment pays the order while the order still waits for payment.
- A confirmed payment that cannot be applied (the order is closed, the amount differs, or another payment already paid the order: a possible double payment) leaves the order unchanged and gets a note for the staff, "received but not applied - check manually", added once.
- Refusals of callbacks with a valid signature (unknown order, another payment method, no MIA POS payment) and payments that cannot be applied are always logged as errors, in the event log and in the PHP error log.
- The buyer sees a fixed error text when a payment cannot be started; the details of the error (of the API, the database or PHP) go to the log only.
- An error on the buyer's return to the success or fail page (of the database, a mail or PHP) goes to the log only. The buyer sees the order page when the order is paid, and otherwise, also when the order cannot be read, the neutral "Your payment is being processed" message, not an error, so that a buyer who has paid does not pay again. The same message is shown when the MIA POS API cannot be asked about the payment on the return (it cannot be reached or answers with an error), or shows the payment as successful while the order could not be completed with it (its status could not be changed, for one). The callback then completes the order: MIA POS sends it again for about two days. A successful payment that does not match the order (another amount, terminal or order) shows the verification error instead, as the callback refuses it too: the shop must check that payment, which the log names whatever its settings.
- API requests time out after 10 seconds. The MIA POS public key is cached; after a failed fetch it is not fetched again for 60 seconds.
- A successful callback is decided under the order lock, from the order as it is at that moment. The MIA POS payment that pays an order is recorded in the order's payment information (transaction ID) before the order is marked paid, so a second payment of the same order is always recognised, also while the first one is still being applied.
- A confirmed payment for an order that is already paid without a recorded MIA POS payment (marked paid by hand, by another payment method, or before this version) also gets the staff note and an error in the log: a possible double payment.
- Starting a payment no longer rewrites the order (products, total, customer details) from a shopping cart; the cart is emptied after a payment only for a registered buyer. When the order is being updated at that moment, the buyer is asked to try again in a minute.
- A buyer who returns with a link that does not match the order's current payment, for example the link of an earlier QR code of the same order, sees the neutral "Your payment is being processed" message instead of "Session expired or invalid". The order is then updated by the callback.
- A callback is checked with the API settings of the order's own payment method. Payment methods of the same terminal with different API settings are a configuration error: the callback is answered with an error and logged, and the order is not changed. A successful payment also gets the staff note on the order, since MIA POS stops sending the callback after about two days.
- Callbacks refused before the signature check are written to the event log only with `MIA_POS_DEBUG` (see Debug log). Logged texts that come from a callback have their control characters replaced, also in the PHP error log.

## Support
For any issues or questions, please contact:
- Website: [https://finergy.md/](https://finergy.md/)
- Email: [info@finergy.md](mailto:info@finergy.md)
