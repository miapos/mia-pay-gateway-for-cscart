# Tests

Tests of the CS-Cart add-on. They are not part of the module: they are not in `mia-pos.zip`, and `.gitattributes` leaves `tests/` out of archives made with `git archive`.

- `run_plugin.php` runs every callback, buyer's return and payment start scenario of `common.php` through the payment script `app/addons/mia_pos/payments/mia_pos.php`, each in its own PHP process, with stubbed CS-Cart functions (`stubs/tygh_stubs.php` and `cscart_case.php`) and a stubbed MIA POS API client (`stubs/`), and compares the outcome with the expected one. Two presses of "Pay" for one order are two requests: for each pair of payment starts in `h_pay_pairs()`, each run in its own process, it also compares the two requests sent to `createPayment`.
- `sign_test.php` checks that the string the module verifies the signature over is the string MIA POS signs.
- `contract_test.php` checks the module against the test data of the MIA POS signature guide (`docs/en/signature-verification.md` of `mia-pay-ecomm-integration`, version 2, section 9), copied into `h_doc_vector()` of `common.php`: for the published callback the module verifies exactly the published string and the signature is valid with the published test key; with any one character of the result changed, the callback is refused: a changed value reaches the signature check with another sign string and the signature is not accepted, a changed field name or JSON character is refused before a sign string is built. The key is a test key made for that guide only.
- `uninstall_test.php` checks that uninstalling the add-on deletes the amounts saved for the payments.
- `net_test.php` runs the bundled HTTP clients (`app/addons/mia_pos/payments`) against a local fake API (`fake_server.php` on 127.0.0.1:8099): the payment id is encoded in the URL, and a request to a server that does not answer ends after about 10 seconds. This part takes about 20 seconds.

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

- `miaRedirectToCheckout()` during a full outage: with the shop's database stopped, return from a payment to the success URL and to the fail URL. The buyer is sent to the checkout with the English notice "Your payment is being processed. The order status will be updated shortly.", not an error page (with the SEO add-on, `fn_url()` may need the database too).
- Two presses of "Pay" for one order, the second while the first payment can still be paid, with a MIA POS server that returns the payment of a repeated request: MIA POS has one payment for the order, and both presses lead to its checkout page.
- The saved amount of a payment. The stubs model `fn_set_storage_data()` and `fn_get_storage_data()` (one value per key, read from the database once per request) and the `storage_data` table; CS-Cart itself was not run. On a shop whose primary currency is not MDL:
  - start a payment and look at `storage_data`: one row with the key `mia_pos_payment_<payment id>`, the order number, the amount in MDL shown on the payment page and the order total;
  - change the MDL rate and then pay: the order is paid;
  - start a payment, disable the MDL currency and then pay: the order is paid;
  - start a payment, change the order total in the admin panel and then pay: the order waits for payment, with one staff note that names both totals;
  - start two payments of one order at different MDL rates: two rows, and paying either one pays the order;
  - start a payment, rename the `storage_data` table, pay and return to the success URL: the buyer sees that the payment is being processed, the order waits and has no staff note; name the table back: the callback MIA POS repeats pays the order (the callbacks in between are answered with an error, as the public key is kept in the same table). The stubs make the storage throw when the database fails;
  - after copying the files over version 1.0.3, the first payment is started and paid without any other step.

## Data

All data is synthetic. The RSA keys that sign the test callbacks are generated for each run in a temporary directory and removed after it; no key or credential is stored in the repository. Nothing leaves the machine: the fake API listens on the loopback interface only.
