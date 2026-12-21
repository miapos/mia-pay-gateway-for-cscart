# Tests

Tests of the CS-Cart add-on. They are not part of the module: they are not in `mia-pos.zip`, and `.gitattributes` leaves `tests/` out of archives made with `git archive`.

- `run_plugin.php` runs every callback, buyer's return and payment start scenario of `common.php` through the payment script `app/addons/mia_pos/payments/mia_pos.php`, each in its own PHP process, with stubbed CS-Cart functions (`stubs/tygh_stubs.php` and `cscart_case.php`) and a stubbed MIA POS API client (`stubs/`), and compares the outcome with the expected one. Two presses of "Pay" for one order are two requests: for each pair of payment starts in `h_pay_pairs()`, each run in its own process, it also compares the two requests sent to `createPayment`.
- `sign_test.php` checks that the string the module verifies the signature over is the string MIA POS signs.
- `contract_test.php` checks the module against the test data of the MIA POS signature guide (`docs/en/signature-verification.md` of `mia-pay-ecomm-integration`, version 2, section 9), copied into `h_doc_vector()` of `common.php`: for the published callback the module verifies exactly the published string and the signature is valid with the published test key; with any one character of the result changed, the callback is refused: a changed value reaches the signature check with another sign string and the signature is not accepted, a changed field name or JSON character is refused before a sign string is built. The key is a test key made for that guide only.
- `cscart_admin_test.php` checks the settings of the payment method: the settings page (the template, read as text) does not print the saved secret key, and the hook the add-on registers keeps the saved key when the method is saved with an empty key field, and nothing else. When the API address is changed, the secret key for that address has to be entered, and a new address must start with `https://`; the administrator gets one message when it is not so. It also checks that the add-on needs no class of `Tygh\Enum`, which older supported CS-Cart versions may not have (the stubs leave these classes out too), and that `addon.xml` and the READMEs name the same oldest CS-Cart version.
- `cscart_texts_test.php` checks the texts: the same keys in English, Romanian and Russian in `database/data.sql`, every text the add-on asks for exists, the "being processed" text asks the buyer not to pay again, and a shop updated by copying the files gets the new texts from the payment script, while a text the shop changed is kept.
- `uninstall_test.php` checks that uninstalling the add-on deletes its records in the shop's storage.
- `net_test.php` runs the bundled HTTP clients (`app/addons/mia_pos/payments`) against a local fake API (`fake_server.php` on 127.0.0.1:8099): the payment id is encoded in the URL, an error answer is thrown with its HTTP status as the code, and a request to a server that does not answer ends after about 10 seconds. This part takes about 20 seconds.

## Running

From the repository root, on PHP 7.2 and 8.3, without network access:

```sh
docker run --rm --network none -v "$PWD":/m:ro php:7.2-cli sh /m/tests/run.sh /m
docker run --rm --network none -v "$PWD":/m:ro php:8.3-cli sh /m/tests/run.sh /m
```

With PHP 7.2 or newer (with the openssl extension) installed locally: `sh tests/run.sh`.

To run these tests against the module of an older commit, check that commit out and pass its tree: `git worktree add /tmp/old <commit>`, then `sh tests/run.sh /tmp/old`. An archive made with `git archive` does not do: it leaves `tests/` out.

The last line is `ALL PASSED` and the exit code is 0 when every check passes; a failed check is printed as a `FAIL` line with what was expected.

## Smoke test on a real shop

What the stubs cannot show is checked by hand on a CS-Cart shop before a release:

- `miaRedirectToCheckout()` during a full outage: with the shop's database stopped, return from a payment to the success URL and to the fail URL. The buyer is sent to the checkout with the notice "Your payment is being processed. Please do not pay again. The order status will be updated shortly." in the buyer's language (its title is in English), not an error page (with the SEO add-on, `fn_url()` may need the database too).
- Two presses of "Pay" for one order, the second while the first payment can still be paid, with a MIA POS server that returns the payment of a repeated request: MIA POS has one payment for the order, and both presses lead to its checkout page. When the second press comes while the first request is still being processed, the checkout shows the notice "try again in a minute", without "Payment failed", and the notice stays until it is closed.
- The saved amount of a payment. The stubs model `fn_set_storage_data()` and `fn_get_storage_data()` (one value per key, read from the database once per request) and the `storage_data` table; CS-Cart itself was not run. On a shop whose primary currency is not MDL:
  - start a payment and look at `storage_data`: one row with the key `mia_pos_payment_<payment id>`, the order number, the amount in MDL shown on the payment page and the order total;
  - change the MDL rate and then pay: the order is paid;
  - start a payment, disable the MDL currency and then pay: the order is paid;
  - start a payment, change the order total in the admin panel and then pay: the order waits for payment, with one staff note that names both totals;
  - start two payments of one order at different MDL rates: two rows, and paying either one pays the order;
  - start a payment, rename the `storage_data` table, pay and return to the success URL: the buyer sees that the payment is being processed, the order waits and has no staff note; name the table back: the callback MIA POS repeats pays the order (the callbacks in between are answered with an error, as the public key is kept in the same table). The stubs make the storage throw when the database fails;
  - after copying the files over version 1.0.3, the first payment is started and paid without any other step.
- The oldest CS-Cart version that can be had, 4.7.2 or later: install the add-on, pay an order, and return from an unpaid one to the success URL and to the fail URL. The buyer sees the message of the add-on, not a PHP error, and the settings page opens, also while the add-on is disabled.
- A change of the Terminal ID: start a payment, change the Terminal ID in the settings, then pay. The order still waits for payment, the PHP error log and the event log have the line about the Terminal ID with `MIA_POS_DEBUG` off, and a new order is paid with the new Terminal ID. Put the first Terminal ID back: the next repeat of the callback completes the first order.
- The settings page after an update from an earlier version, with the template cache cleared: the key field is empty with the note that the saved key is not shown, the page source has no key, and after saving with the empty field, and again without opening the **Configure** tab, a payment still starts. The stubs do not run CS-Cart's own `fn_update_payment()` and its hook.
- A change of the API address: the add-on asks for the secret key for it with a message that stays until it is closed. With the key entered there is no message, the page shows the new address, and a payment starts.

## Data

All data is synthetic. The RSA keys that sign the test callbacks are generated for each run in a temporary directory and removed after it; no key or credential is stored in the repository. Nothing leaves the machine: the fake API listens on the loopback interface only.
