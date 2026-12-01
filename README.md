# MIA POS Payment Gateway for CS-Cart

Integrate the **MIA POS** payment system into your CS-Cart store to accept online payments via QR codes and Request to Pay (RTP).

Version 1.0.1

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
- PHP 7.2 or higher.
- Enabled PHP extensions: **curl**, **json**.
- Active SSL certificate for secure transactions.

## Installation
1. Download the MIA POS module archive.
2. In the CS-Cart admin panel, go to **Add-ons** > **Manage add-ons**.
3. Upload the MIA POS module using the **Upload & Install** button.
4. Once installed, go to **Administration** > **Payment methods** and click “+” to add a new payment method.
5. In the **Processor** dropdown menu, find and select **MIA POS**.
6. Configure the required settings in the **Configure** tab and save.

## Updating from version 1.0
1. Copy the files of the new archive over the installed ones, keeping their paths. Do **not** uninstall and reinstall the add-on: uninstalling drops the `mia_pos_payments` table, clears the settings of the MIA POS payment methods and disables them, so the orders in progress lose their MIA POS payment and can no longer be paid by it.
2. Version 1.0.1 adds the language variable `mia_pos.text_payment_processing`. Copying the files does not add it: until you add it in **Administration** > **Languages** > **Translations**, the message shows in English in every language. The EN, RO and RU texts are in `app/addons/mia_pos/database/data.sql`.

## Settings
1. **Merchant ID**: Your unique MIA POS merchant identifier.
2. **Terminal ID**: Provided by MIA POS during registration.
3. **Secret Key**: Secret key for API authentication.
4. **API Base URL**: Endpoint for communication with MIA POS API.
5. **Order Statuses**:
    - **Pending Payment**: Status when the payment is pending.
    - **Successful Payment**: Status when the payment is completed successfully.
    - **Failed Payment**: Status when the payment fails.
6. **Language**: Choose the preferred language for the payment page (RO, RU, EN).
7. **Direct Redirect** *(optional)*: When enabled and Payment Type is QR, mobile users are automatically redirected to the banking app when the checkout page opens, without needing to tap a button manually. The page continues polling payment status in the background and redirects to the success/fail URL upon completion.

## Testing
1. Use the MIA POS test environment and credentials provided by Finergy Tech.
2. Simulate payments using test QR codes and validate order status updates.
3. Verify callback notifications for successful and failed payments.

## Changelog

### 1.0.1
- An order is marked paid only after the MIA POS API confirms the payment: this shop's terminal, the order, its total and currency. An order in any paid status counts as paid.
- Callbacks with a field MIA POS does not sign, a value with `;` or a missing required field are refused. Every callback refused before the signature check gets the same answer, so a caller cannot learn which orders and terminals are this shop's.
- The buyer's return to the success or fail page changes the order only by the MIA POS API answer. When the buyer returns while a callback is updating the same order, the buyer sees a neutral "Your payment is being processed" message instead of an error.
- A new payment starts only for an order that is new or waits for payment. Starting it locks the order and re-reads it: an order paid or closed meanwhile keeps its status, and no new payment is started.
- If the buyer started the payment twice and paid the earlier QR, that payment pays the order while the order still waits for payment.
- A confirmed payment that cannot be applied (the order is closed, the amount differs, or another payment already paid the order: a possible double payment) leaves the order unchanged and gets a note for the staff, "received but not applied - check manually", added once.
- Refusals of callbacks with a valid signature (unknown order, another payment method, no MIA POS payment) and payments that cannot be applied are always logged as errors, in the event log and in the PHP error log.
- The buyer sees a fixed error text when a payment cannot be started; the API error details go to the log only.
- API requests time out after 10 seconds. The MIA POS public key is cached; after a failed fetch it is not fetched again for 60 seconds.

## Support
For any issues or questions, please contact:
- Website: [https://finergy.md/](https://finergy.md/)
- Email: [info@finergy.md](mailto:info@finergy.md)
