<?php

if (!defined('AREA')) {
    die('Access denied');
}

use Tygh\Registry;
use Tygh\Tygh;

require_once 'MiaPosSdk.php'; // Include the MiaPos SDK

// Seconds a request waits for another one (a callback or the buyer's return) that is updating the same order.
defined('MIA_POS_ORDER_LOCK_SECONDS') || define('MIA_POS_ORDER_LOCK_SECONDS', 10);
// Longest part of a received text that is written to the log.
defined('MIA_POS_LOG_MAX_LENGTH') || define('MIA_POS_LOG_MAX_LENGTH', 2000);
// Seconds a cached MIA POS public key is used before it is fetched again. The key is not secret.
defined('MIA_POS_PUBLIC_KEY_TTL') || define('MIA_POS_PUBLIC_KEY_TTL', 86400);
// A cached key younger than this is not fetched again when a signature does not match it, so callbacks
// with a signature that does not match do not make the shop call the API on every request.
defined('MIA_POS_PUBLIC_KEY_MIN_AGE') || define('MIA_POS_PUBLIC_KEY_MIN_AGE', 300);
// Seconds after a failed key fetch before the key is fetched again, so a flood of callbacks while the key
// is not cached does not turn into a flood of API calls.
defined('MIA_POS_PUBLIC_KEY_RETRY_SECONDS') || define('MIA_POS_PUBLIC_KEY_RETRY_SECONDS', 60);
// The key of the order's payment information that holds the MIA POS payment that paid the order: the key
// CS-Cart payment processors keep the paying transaction under.
defined('MIA_POS_PAID_BY_KEY') || define('MIA_POS_PAID_BY_KEY', 'transaction_id');
// The shop's storage (fn_set_storage_data()) keeps what each payment was created for under this prefix and the
// payment id: the amount in MDL, the order and its total (miaSaveCreatedAmount()).
defined('MIA_POS_CREATED_AMOUNT_KEY') || define('MIA_POS_CREATED_AMOUNT_KEY', 'mia_pos_payment_');
// Callbacks whose signature is not verified yet reach the shop's database log only when this is set to true
// (in config.local.php, for example) to look into a problem. The refusals an operator must notice are logged
// without it too (miaRefuseCallback()).
defined('MIA_POS_DEBUG') || define('MIA_POS_DEBUG', false);
// Seconds after such a refusal is logged before the same one is logged again.
defined('MIA_POS_REFUSAL_LOG_SECONDS') || define('MIA_POS_REFUSAL_LOG_SECONDS', 600);
// Code of an error of the payment start whose message is a text of the add-on, shown to the buyer as it is.
// The buyer gets one fixed text for any other error.
defined('MIA_POS_BUYER_ERROR') || define('MIA_POS_BUYER_ERROR', 7710301);
// Code of the error of a payment start that did not fail: the order is busy, the buyer is asked to repeat it.
defined('MIA_POS_BUYER_RETRY') || define('MIA_POS_BUYER_RETRY', 7710302);
// The MIA POS answer to a payment request while an earlier one for the same order is still being processed: the
// HTTP status and the errorCode.
defined('MIA_POS_HTTP_CONFLICT') || define('MIA_POS_HTTP_CONFLICT', 409);
defined('MIA_POS_REQUEST_IN_PROGRESS') || define('MIA_POS_REQUEST_IN_PROGRESS', '6');
// The types of a message to the buyer, as fn_set_notification() takes them. The core's class with their names is not
// in every CS-Cart version the add-on supports.
defined('MIA_POS_MESSAGE_ERROR') || define('MIA_POS_MESSAGE_ERROR', 'E');
defined('MIA_POS_MESSAGE_NOTICE') || define('MIA_POS_MESSAGE_NOTICE', 'N');

if (defined('PAYMENT_NOTIFICATION')) {
    $order_id = !empty($_REQUEST['orderId']) ? (int)$_REQUEST['orderId'] : 0;
    $salt = isset($_REQUEST['salt']) && is_string($_REQUEST['salt']) ? $_REQUEST['salt'] : '';

    if ($mode == 'success') {
        processRedirectUrl('MIA POS success', $order_id, $salt);
    } elseif ($mode == 'fail') {
        processRedirectUrl('MIA POS fail', $order_id, $salt);
    } elseif ($mode == 'return') {
        $data = file_get_contents("php://input");
        processCallback($data);
    }
} else {
    processPaymentRequest($order_info, $processor_data);
}

function processPaymentRequest($order_info, $processor_data)
{
    // The order's return token, left out of every text logged here.
    $salt = '';
    try {
        // Validate order information
        if (!$order_info) {
            throw miaBuyerError(__('mia_pos.error_no_order'));
        }

        // Validate module configuration
        if (empty($processor_data['processor_params']['merchant_id']) ||
            empty($processor_data['processor_params']['terminal_id']) ||
            empty($processor_data['processor_params']['secret_key'])) {
            throw miaBuyerError(__('mia_pos.error_configuration'));
        }

        // A new payment only for an order that is new or still waits for payment. A paid, shipped or
        // cancelled order would be set back to pending.
        if (!isOrderPayableByMia($order_info, $processor_data['processor_params'])) {
            throw miaBuyerError(__('mia_pos.error_invalid_session'));
        }

        // The payment is created in MDL: the order must be placed in MDL and the shop must have a usable MDL
        // rate. The amount is saved with the payment and checked when the payment is confirmed.
        $amount = miaOrderAmountMdl($order_info, $problem);
        if ($amount === null) {
            miaLogSafely('[MIA POS] Payment for order ID ' . (int)(isset($order_info['order_id']) ? $order_info['order_id'] : 0) . ' not started: the order has no usable MDL amount (currency code or exchange rate): ' . $problem);
            throw miaBuyerError(__('mia_pos.error_currency_not_supported'));
        }

        // The order's one token for the success and fail URLs, which the buyer's return must carry: every
        // payment start of the order sends MIA POS the same request
        $order_id = $order_info['order_id'];
        $salt = miaReturnToken(
            $processor_data['processor_params']['terminal_id'],
            $order_id,
            $processor_data['processor_params']['secret_key']
        );

        // Prepare payment request data
        $payment_data = [
            'terminalId' => $processor_data['processor_params']['terminal_id'],
            'orderId' => (string)$order_id,
            'amount' => (float)$amount,
            'currency' => 'MDL',
            'language' => $processor_data['processor_params']['language'],
            'payDescription' => sprintf(__('mia_pos.text_order_description'), $order_id),
            'paymentType' => $processor_data['processor_params']['payment_type'],
            'clientName' => substr(trim($order_info['firstname'] . ' ' . $order_info['lastname']), 0, 128),
            'clientPhone' => getCleanPhoneNumber($order_info['phone']),
            'clientEmail' => $order_info['email'],
            'callbackUrl' => fn_url('payment_notification.return?payment=mia_pos', 'C'),
            'successUrl' => fn_url('payment_notification.success?payment=mia_pos&orderId=' . $order_id . '&salt=' . $salt, 'C'),
            'failUrl' => fn_url('payment_notification.fail?payment=mia_pos&orderId=' . $order_id . '&salt=' . $salt, 'C'),
            'directRedirect' => $processor_data['processor_params']['payment_type'] === 'qr'
                && ($processor_data['processor_params']['direct_redirect'] ?? '') === 'Y',
        ];

        // Log payment request data, without the buyer's personal data and the return token
        logEvent('[MIA POS] Payment request data: ' . json_encode(
            array_diff_key($payment_data, array_flip(['clientName', 'clientPhone', 'clientEmail', 'successUrl', 'failUrl'])),
            JSON_PRETTY_PRINT
        ));

        // Create payment via SDK. Its error text can hold the API URL or answer: it goes to the log only, the
        // buyer gets a fixed text.
        try {
            $sdk = MiaPosSdk::getInstance(
                $processor_data['processor_params']['base_url'],
                $processor_data['processor_params']['merchant_id'],
                $processor_data['processor_params']['secret_key']);

            $response = $sdk->createPayment($payment_data);
        } catch (Exception $e) {
            if (miaIsRequestInProgress($e)) {
                // "Pay" was pressed twice: no payment was created for this request, the buyer may retry and gets the
                // payment of the first one.
                miaLogSafely("[MIA POS] Payment for order ID $order_id not started: MIA POS is still processing an earlier request for this order");
                throw new Exception('', MIA_POS_BUYER_RETRY);
            }
            miaLogError("[MIA POS] Payment for order ID $order_id could not be created: " . miaLogText(miaHideToken(miaStripStatement($e->getMessage()), $salt)));
            throw miaBuyerError(__('mia_pos.error_invalid_response'));
        }

        // Validate SDK response
        if (!isset($response['paymentId']) || !isset($response['checkoutPage'])) {
            throw miaBuyerError(__('mia_pos.error_invalid_response'));
        }

        // A callback of an earlier payment may have paid the order meanwhile: the order is read again under its
        // lock, and the new payment is saved and the order set to pending only while it is still payable.
        if (!miaLockOrder($order_id)) {
            // Another request (a callback, the buyer's return) is updating the order: the buyer may retry.
            miaLogSafely("[MIA POS] Payment for order ID $order_id not started: another request is updating the order", false);
            throw new Exception('', MIA_POS_BUYER_RETRY);
        }
        try {
            $current = fn_get_order_info($order_id);
            if (empty($current) || !isOrderPayableByMia($current, $processor_data['processor_params'])) {
                logEvent("[MIA POS] Order ID $order_id no longer waits for payment, new payment {$response['paymentId']} not used", 'error');
                throw miaBuyerError(__('mia_pos.error_invalid_session'));
            }

            updateOrderInfoByCreatedMiaPay($order_id, $response['paymentId'], $salt);
            miaSaveCreatedAmount($order_id, $response['paymentId'], $amount, miaMoney($order_info['total']));

            // The order is not rebuilt from a cart: CS-Cart placed it already, and the payment was created for
            // its amount in MDL.

            // Change order status to "Pending Payment"
            fn_change_order_status(
                (int)$order_id,
                $processor_data['processor_params']['pending_status_id'],
                $current['status'],
                fn_get_notification_rules(['notify_user' => true])
            );
        } finally {
            miaUnlockOrder($order_id);
        }

        // Log successful payment initialization
        logEvent(
            '[MIA POS] Payment initiated successfully. Payment ID: ' . $response['paymentId'] . ', orderId: ' . $order_id,
            miaHideToken('Redirecting to: ' . $response['checkoutPage'], $salt)
        );

        // Redirect the user to the payment page
        header('Location: ' . $response['checkoutPage']);
        exit;
    } catch (Throwable $e) {
        if ($e instanceof Exception && $e->getCode() === MIA_POS_BUYER_RETRY) {
            // The attempt did not fail: a notice, without "Payment failed". The log has its line already.
            miaRedirectToCheckout('mia_pos.error_order_busy', MIA_POS_MESSAGE_NOTICE);
            return;
        }
        // The buyer gets only texts of the add-on. Any other error (of the database, whose text holds the SQL
        // statement, or a PHP error) goes to the log only, without the statement, and a log that fails too does
        // not stop the answer.
        $order_id = is_array($order_info) && isset($order_info['order_id']) ? (int)$order_info['order_id'] : 0;
        if ($e instanceof Exception && $e->getCode() === MIA_POS_BUYER_ERROR) {
            miaLogSafely('[MIA POS] Payment error: ' . miaHideToken(miaStripStatement($e->getMessage()), $salt) . ', orderId: ' . $order_id, false);
            $error_message = $e->getMessage();
        } else {
            miaLogSafely("[MIA POS] Payment for order ID $order_id could not be started: " . miaLogText(miaHideToken(miaStripStatement($e->getMessage()), $salt)));
            $error_message = miaText('mia_pos.error_payment_start');
        }

        // Show the error to the buyer. The texts are read from the database, which may be down: the buyer then
        // gets the message alone under an English title.
        try {
            $failed_message = __('mia_pos.payment_failed_note', ['[error]' => $error_message]);
        } catch (Throwable $text_error) {
            $failed_message = $error_message;
        }
        fn_set_notification(MIA_POS_MESSAGE_ERROR, miaNotificationTitle(MIA_POS_MESSAGE_ERROR), $failed_message);

        // Redirect the customer back to the checkout page
        fn_redirect(fn_url('checkout.checkout'));
    }
}

/** An error of the payment start whose message, a text of the add-on, is shown to the buyer as it is. */
function miaBuyerError($text)
{
    return new Exception($text, MIA_POS_BUYER_ERROR);
}

/**
 * MIA POS answered a payment request with "another request for this order is still being processed" (HTTP 409
 * with its error code): it created nothing for this request.
 */
function miaIsRequestInProgress($e)
{
    if ($e->getCode() !== MIA_POS_HTTP_CONFLICT) {
        return false;
    }
    // The text of the error is "HTTP Error: 409, Response: " and the answer, a JSON object.
    $answer = json_decode((string)strstr($e->getMessage(), '{'), true);
    return is_array($answer) && isset($answer['errorCode']) && is_scalar($answer['errorCode'])
        && (string)$answer['errorCode'] === MIA_POS_REQUEST_IN_PROGRESS;
}

/**
 * The return token of the order's success and fail URLs: one per order, computed from the shop's secret key,
 * the terminal and the order, so that every payment start of the order sends MIA POS the same request. It
 * cannot be computed without the secret key.
 *
 * @param string     $terminal_id The terminal of the payment method.
 * @param int|string $order_id    The order.
 * @param string     $secret_key  The merchant's secret key.
 * @return string 32 hexadecimal characters.
 */
function miaReturnToken($terminal_id, $order_id, $secret_key)
{
    return substr(hash_hmac('sha256', 'mia-pos-return-token|' . $terminal_id . '|' . $order_id, (string)$secret_key), 0, 32);
}

/**
 * The buyer's return to the success or fail URL. The token in the URL is the order's one token
 * (miaReturnToken()), saved with the order's current payment: the links of the order's earlier payments carry
 * it too and lead to the check of its current payment, and a buyer who paid an earlier QR gets the order
 * completed by that payment's callback. The token is checked before anything about the order is read.
 * Only an order paid with MIA POS that still waits for payment is
 * changed, and only by what the MIA POS API answers for the order's payment: paid when the API shows a
 * successful payment of this shop's terminal for this order and the amount it was created for; failed when
 * that payment ended without success, on the fail URL only. An API error, an answer without a known status or an answer
 * for another order, terminal or amount change nothing. An API error, a payment that is not successful on the
 * success URL, and a successful payment that did not complete the order otherwise than by not matching it,
 * show the neutral "being processed" notice, as the token has matched and the buyer may have paid; an order the
 * shop has processed further shows that; the other answers show the verification error, a successful payment
 * that does not match the order with a line for the shop whatever the log settings.
 */
function processRedirectUrl($mode, $order_id, $received_salt)
{
    try {
        $payment_data = $order_id
            ? db_get_row('SELECT payment_id, salt FROM ?:mia_pos_payments WHERE order_id = ?i', $order_id)
            : [];
    } catch (Throwable $e) {
        // The token cannot be checked: nothing about the order is read, the buyer gets the neutral page.
        miaLogSafely("{$mode} URL: the token for order ID {$order_id} could not be checked: " . miaLogText(miaStripStatement($e->getMessage())));
        $payment_data = [];
    }
    if (!is_string($received_salt) || $received_salt === ''
        || empty($payment_data['salt']) || empty($payment_data['payment_id'])
        || !hash_equals((string)$payment_data['salt'], $received_salt)
    ) {
        // One neutral page for every token that does not match: a wrong one (the link of a payment that a version
        // before 1.0.2 started with a random token, once the order has a newer payment, for one) or one for an
        // order that does not exist.
        miaLogUnverified("{$mode} URL: missing or wrong token for order ID {$order_id}");
        miaRedirectToCheckout('mia_pos.text_payment_processing', MIA_POS_MESSAGE_NOTICE);
        return;
    }
    $pay_id = (string)$payment_data['payment_id'];

    try {
        processVerifiedReturn($mode, $order_id, $pay_id);
    } catch (Throwable $e) {
        miaReturnFailed($mode, $order_id, $e);
    }
}

/**
 * The buyer's return with a token that matches the order's current payment $pay_id: see processRedirectUrl().
 */
function processVerifiedReturn($mode, $order_id, $pay_id)
{
    $order_info = fn_get_order_info($order_id);
    $methods = getMiaPaymentMethods();
    if (empty($order_info) || !isset($methods[(int)$order_info['payment_id']])) {
        logEvent("{$mode} URL: order ID {$order_id} is not paid with MIA POS");
        miaRedirectToCheckout('mia_pos.error_no_order');
        return;
    }
    $params = $methods[(int)$order_info['payment_id']];

    if (!isOrderAwaitingMiaPayment($order_info)) {
        // Usually the callback has completed the order already: show the result, change nothing.
        if ($order_info['status'] === $params['completed_status_id']) {
            fn_redirect(fn_url('checkout.complete?order_id=' . $order_id));
            return;
        }
        logEvent("{$mode} URL: order ID {$order_id} does not wait for payment (status {$order_info['status']}), not changed");
        if (isOrderPayableByMia($order_info, $params)) {
            // Incomplete, without a status of its own yet: the shop has not processed it.
            miaRedirectToCheckout('mia_pos.error_payment_verification');
            return;
        }
        // The shop has processed the order further (shipped, cancelled): nothing is checked, so not the
        // verification error.
        miaRedirectToCheckout('mia_pos.text_order_processed', MIA_POS_MESSAGE_NOTICE);
        return;
    }

    logEvent("{$mode} URL - Mia Payment ID: $pay_id by orderId: $order_id start check");
    try {
        $sdk = MiaPosSdk::getInstance($params['base_url'], $params['merchant_id'], $params['secret_key']);
        $payment = $sdk->getPaymentStatus($pay_id);
    } catch (Exception $e) {
        miaLogError("{$mode} URL: status of payment {$pay_id} for order ID {$order_id} could not be checked, order not changed: " . miaLogText(miaStripStatement($e->getMessage())));
        // Not an error: a buyer who has paid may pay again; the callback, retried by MIA POS, completes the order.
        miaRedirectToCheckout('mia_pos.text_payment_processing', MIA_POS_MESSAGE_NOTICE);
        return;
    }
    logEvent("{$mode} URL - Payment status response: " . miaLogText(miaPaymentSummary($payment)));

    $status = miaPaymentStatus($payment);
    if ($status === 'SUCCESS') {
        $outcome = completeMiaOrderByPayment($order_id, $pay_id, $payment, $params['terminal_id'], $mode, $differ);
        if ($outcome === 'paid' || $outcome === 'already_paid') {
            fn_redirect(fn_url('checkout.complete?order_id=' . $order_id));
            return;
        }
        $paid_otherwise = $outcome === 'paid_by_other' || $outcome === 'paid_unmarked';
        if ($paid_otherwise) {
            // The order was paid meanwhile, by another payment or otherwise: a note for the staff, a neutral
            // message for the buyer.
            miaRecordUnappliedPayment($order_id, $pay_id, miaDoublePaymentReason($order_id));
        }
        if ($outcome === 'busy' || $paid_otherwise) {
            // Not an error for the buyer: the callback is updating the order right now, or has paid it.
            logEvent("{$mode} URL: order ID {$order_id} is being updated by another request ({$outcome})");
            miaRedirectToCheckout('mia_pos.text_payment_processing', MIA_POS_MESSAGE_NOTICE);
            return;
        }
        if ($outcome === 'mismatch') {
            // A successful payment for another amount, terminal, order or currency: the callback refuses it too, so
            // the order does not complete by itself. The buyer gets the verification error and the shop, from the
            // log whatever its settings, reconciles the payment by hand.
            $detail = miaDifferenceDetail($differ);
            miaLogError("{$mode} URL: payment {$pay_id} of order ID {$order_id} is successful in MIA POS but does not match the order (differing: " . ($differ ? implode(', ', array_keys($differ)) : 'unknown') . "), order not changed; the shop must check the payment" . ($detail === '' ? '' : ": $detail"));
            miaRedirectToCheckout('mia_pos.error_payment_verification');
            return;
        }
        logEvent("{$mode} URL: payment {$pay_id} of order ID {$order_id} not applied ({$outcome}), order not changed", 'error');
        // The API shows the payment as successful: the buyer has paid. Not an error, also when the status could not
        // be changed (an event handler blocked it, for one), so the buyer does not pay again.
        miaRedirectToCheckout('mia_pos.text_payment_processing', MIA_POS_MESSAGE_NOTICE);
        return;
    }

    if (!miaPaymentInProgress($status) && !miaPaymentFailed($status)) {
        logEvent("{$mode} URL: unknown status of payment {$pay_id} for order ID {$order_id}, order not changed", 'error');
        miaRedirectToCheckout('mia_pos.error_payment_verification');
        return;
    }
    if (!miaPaymentIsOfOrder($payment, $pay_id, $order_id, $params['terminal_id'])) {
        logEvent("{$mode} URL: the API answer for payment {$pay_id} is not for order ID {$order_id}, order not changed", 'error');
        miaRedirectToCheckout('mia_pos.error_payment_verification');
        return;
    }
    if ($mode === 'MIA POS success') {
        // Back from the success page, but the payment is not successful: another payment of the order may have
        // paid it, or the payment is not confirmed yet. The order is left to the callback, and the buyer, who may
        // have paid, gets the neutral notice.
        logEvent("{$mode} URL: payment {$pay_id} of order ID {$order_id} is {$status}, order not changed, left to the callback");
        miaRedirectToCheckout('mia_pos.text_payment_processing', MIA_POS_MESSAGE_NOTICE);
        return;
    }

    $is_failed = miaPaymentFailed($status);
    $outcome = setMiaOrderStatusByPayment($order_id, $is_failed ? 'failed' : 'pending', $pay_id, $payment, $mode);
    if ($outcome === 'not_current') {
        // A new payment was started meanwhile: the buyer goes back to the checkout without an error.
        logEvent("{$mode} URL: payment {$pay_id} is no longer the current payment of order ID {$order_id}, order not changed");
    } elseif ($is_failed) {
        miaRedirectToCheckout('mia_pos.payment_failed');
        return;
    }
    fn_redirect(fn_url('checkout.checkout'));
}

/**
 * The buyer's return, with a valid token, stopped on an error: of the database (its text holds the SQL query),
 * of a mail or of a hook. The detail goes to the log only, and the order is read again: paid, the buyer sees
 * the order result page; otherwise, or when the order cannot be read, the answer of a token that does not
 * match, the neutral "being processed" notice. Not an error: a buyer who has paid and reads "payment
 * verification failed" may pay again, while the callback, retried by MIA POS, completes the order once the
 * database is back.
 */
function miaReturnFailed($mode, $order_id, $e)
{
    miaLogSafely("{$mode} URL: the return for order ID {$order_id} failed, order left to the callback: " . miaLogText(miaStripStatement($e->getMessage())));
    $is_paid = false;
    try {
        $order_info = fn_get_order_info($order_id);
        $is_paid = !empty($order_info) && isOrderPaidForMia($order_info);
    } catch (Throwable $read_error) {
        miaLogSafely("{$mode} URL: order ID {$order_id} could not be read again: " . miaLogText(miaStripStatement($read_error->getMessage())));
    }
    if ($is_paid) {
        fn_redirect(fn_url('checkout.complete?order_id=' . $order_id));
        return;
    }
    miaRedirectToCheckout('mia_pos.text_payment_processing', MIA_POS_MESSAGE_NOTICE);
}

function processCallback($raw_post)
{
    try {
        // Nothing of the body is logged before the signature is verified: only its length and a short hash.
        miaLogUnverified('MIA POS callback received: ' . strlen((string)$raw_post) . ' bytes, sha256 ' . substr(hash('sha256', (string)$raw_post), 0, 12));

        $callback_data = json_decode($raw_post, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            miaRefuseCallback('JSON decode error: ' . json_last_error_msg());
        }

        // Проверка структуры данных
        if (!is_array($callback_data) || !isset(
            $callback_data['result'],
            $callback_data['signature'],
            $callback_data['result']['orderId'],
            $callback_data['result']['status'],
            $callback_data['result']['paymentId']
        ) || !is_array($callback_data['result'])) {
            miaRefuseCallback('invalid callback data structure');
        }

        $result = $callback_data['result'];

        // The payment must be of a terminal of this shop. This is checked before the order is looked up.
        $methods = isset($result['terminalId']) && is_string($result['terminalId'])
            ? getMiaPaymentMethods($result['terminalId'])
            : [];
        if (empty($methods)) {
            // Logged whatever the log settings: after a change of the Terminal ID, the orders started before it
            // are not completed by their callbacks (README). No value of the request or of the settings.
            miaRefuseCallback('the terminal of the payment is not the Terminal ID of any MIA POS payment method', true);
        }
        $processor_params = reset($methods);

        $sdk = MiaPosSdk::getInstance(
            $processor_params['base_url'],
            $processor_params['merchant_id'],
            $processor_params['secret_key']
        );

        try {
            $result_str = formSignStringByResult($result);
        } catch (InvalidArgumentException $e) {
            // The message names fields of the request: not logged before the signature is verified.
            // Logged whatever the log settings: a field MIA POS starts sending makes every callback fail here.
            miaRefuseCallback('result fields missing, not signed by MIA POS or not signable', true);
        }
        if (!is_string($callback_data['signature']) || $callback_data['signature'] === '') {
            miaRefuseCallback('signature missing or not a string');
        }
        try {
            $is_signature_valid = miaVerifySignature($sdk, $processor_params['base_url'], $result_str, $callback_data['signature']);
        } catch (Exception $e) {
            miaLogUnverified('MIA POS callback: the signature could not be checked, MIA POS will retry: ' . miaLogText(miaStripStatement($e->getMessage())), true);
            http_response_code(503);
            exit('Signature check failed, retry later');
        }
        if (!$is_signature_valid) {
            miaRefuseCallback('invalid signature');
        }

        $pay_id = (string)$result['paymentId'];
        // The add-on sends the order number in digits only: any other one is for no order of the shop.
        if (!preg_match('/^[0-9]+$/D', (string)$result['orderId'])) {
            miaLogError('MIA POS callback refused: the order number is not made of digits only, payment ID ' . miaLogText($pay_id));
            miaRespond(404, 'Order not found');
        }
        $order_id = (int)$result['orderId'];
        logEvent("MIA POS callback signature is valid for order ID: $order_id, payment ID: $pay_id. Data: " . miaLogText(miaPaymentSummary($result)));

        $order_info = fn_get_order_info($order_id);
        if (!$order_info) {
            miaLogError("MIA POS callback refused: order ID $order_id not found, payment ID $pay_id");
            http_response_code(404);
            exit('Order not found');
        }

        $result_status = (string)$result['status'];
        if (!isset($methods[(int)$order_info['payment_id']])) {
            miaRefuseSignedCallback($order_id, $pay_id, $result_status, 'order is not paid with MIA POS', 400, 'Payment does not belong to this order');
        }
        $order_params = $methods[(int)$order_info['payment_id']];
        $terminal_id = (string)$order_params['terminal_id'];
        // The MIA POS client was set up from the first payment method of the terminal, to check the signature
        // before the order is looked up, and serves one set of credentials per request. The API must be asked
        // with the credentials of the order's own payment method: another method of the same terminal with
        // other credentials is a configuration error. MIA POS retries it, but only for about two days: a
        // successful payment also gets a note for the staff on the order, so a paid order does not stay waiting
        // unseen.
        if (miaApiSettings($order_params) !== miaApiSettings($processor_params)) {
            miaLogError("MIA POS callback: the payment methods of terminal $terminal_id have different API settings, order ID $order_id not changed, MIA POS will retry");
            if ($result_status === 'SUCCESS') {
                miaRecordUnappliedPayment($order_id, $pay_id, 'API settings of the payment methods differ');
            }
            miaRespond(500, 'Configuration error');
        }

        $stored_pay_id = getStoredMiaPaymentId($order_id);
        if ($stored_pay_id === '') {
            miaRefuseSignedCallback($order_id, $pay_id, $result_status, 'order has no MIA POS payment', 400, 'Order has no MIA POS payment');
        }

        // A callback for another payment than the one saved for the order: the buyer may have started
        // paying again, and a paid earlier QR must still pay the order.
        if (strtolower($pay_id) !== strtolower($stored_pay_id)) {
            handleOtherMiaPayment($sdk, $order_id, $pay_id, (string)$result['status'], $stored_pay_id, $terminal_id);
        }

        // The order read above only routes the callback. Whether the order is paid, closed or waiting, and by
        // which payment it was paid, is decided under the order lock from the order as it is then: another
        // request may be completing it right now.
        switch ($result_status) {
            case 'SUCCESS':
                confirmAndCompleteMiaPayment($sdk, $order_id, $stored_pay_id, $terminal_id);
                break;

            case 'PENDING':
            case 'CREATED':
            case 'DECLINED':
            case 'FAILED':
            case 'EXPIRED':
                $target = miaPaymentFailed($result_status) ? 'failed' : 'pending';
                $outcome = setMiaOrderStatusByPayment($order_id, $target, $pay_id, $result, 'callback');
                if ($outcome === 'busy') {
                    logEvent("MIA POS callback: order ID $order_id is being updated by another request, MIA POS will retry");
                    http_response_code(503);
                    exit('Order is busy, retry later');
                }
                if ($outcome === 'not_awaiting') {
                    logEvent("MIA POS callback: order ID $order_id does not wait for payment, callback for status $result_status ignored");
                }
                if ($outcome === 'not_current') {
                    logEvent("MIA POS callback: payment $pay_id is no longer the current payment of order ID $order_id, callback for status $result_status ignored");
                }
                break;

            default:
                miaLogError("MIA POS callback refused: unknown payment status for order ID $order_id, payment ID $pay_id, status " . miaLogText($result_status));
                http_response_code(400);
                exit('Unknown payment status');
        }

        logEvent("MIA POS callback successfully processed for order ID: $order_id, payment ID: $pay_id");
        http_response_code(200);
        exit('OK');
    } catch (Throwable $e) {
        // Also when an error stops the request after the order was marked paid (a mail that cannot be sent,
        // for one): the operator must see it whatever the log settings. A log that fails too does not stop
        // the answer: MIA POS retries a 500.
        miaLogSafely("MIA POS callback processing error, MIA POS will retry: " . miaLogText(miaStripStatement($e->getMessage())));
        http_response_code(500);
        exit('Internal server error');
    }
}


/**
 * @return bool True when the order status was changed to the completed status.
 */
function processPaymentSuccess($order_id, $order_info, $payment, $source)
{
    $order_note = sprintf(
        "Source %s, Success mia_payment_info: %s",
        $source,
        miaPaymentSummary($payment)
    );

    logEvent($order_note);

    $completed_status_id = $order_info['payment_method']['processor_params']['completed_status_id'];
    fn_change_order_status(
        $order_id,
        $completed_status_id,
        $order_info['status'],
        fn_get_notification_rules(['notify_user' => true])
    );

    $updated = fn_get_order_info($order_id);
    if (empty($updated) || $updated['status'] !== $completed_status_id) {
        return false;
    }

    // The order is paid: the buyer's cart is emptied after the status change, so an error here leaves a paid
    // order, not a paid buyer with an order still waiting. Only a registered buyer's: fn_get_carts() without a
    // user lists the saved carts of every customer.
    if (empty($order_info['user_id'])) {
        return true;
    }
    list($carts) = fn_get_carts(['user_id' => $order_info['user_id']]);
    $cart = reset($carts);
    if (!empty($cart)) {
        $cart['products'] = fn_get_cart_products($cart['user_id'], []);
        fn_extract_cart_content($cart, $order_info['user_id']);
        fn_clear_cart($cart);
        fn_save_cart_content($cart, $order_info['user_id']);
    }
    return true;
}

/**
 * A callback for another payment than the one saved for the order. The signature is verified and the
 * terminal is this shop's. The order keeps only its latest payment id, so an earlier payment of the order
 * (the buyer started paying again) cannot be told from any other payment by its id: the MIA POS API, asked
 * under this shop's credentials, must show it as this shop's payment for this order.
 *  - a SUCCESS callback the API does not show as finished yet, or without a status: 503, MIA POS retries;
 *  - the API shows another order or terminal, or a payment that is not SUCCESS: 200, nothing changes;
 *  - SUCCESS for the amount the payment was created for, order still waiting: the payment pays the order (the
 *    buyer paid the earlier QR) and is recorded as the payment that paid it; order paid by another payment, paid with
 *    no payment recorded or closed already: a staff note on the order and an error in the log for the
 *    merchant to check, 200 (503 while another request holds the order); order paid by this payment (a
 *    repeated callback): 200. Amount or currency differ: the same note, 200, order unchanged.
 * The API not answering is 503, so MIA POS retries later; an order that could not be updated is 500.
 * Always ends the request.
 */
function handleOtherMiaPayment($sdk, $order_id, $pay_id, $callback_status, $stored_pay_id, $terminal_id)
{
    logEvent("MIA POS callback for payment $pay_id of order ID $order_id; the order's payment is $stored_pay_id");

    try {
        $payment = $sdk->getPaymentStatus($pay_id);
    } catch (Exception $e) {
        miaLogError("MIA POS callback: payment $pay_id for order ID $order_id could not be checked, MIA POS will retry: " . miaLogText(miaStripStatement($e->getMessage())));
        miaRespond(503, 'Payment status check failed, retry later');
    }

    $status = miaPaymentStatus($payment);
    if ($callback_status === 'SUCCESS' && $status !== 'SUCCESS' && !miaPaymentFailed($status)) {
        logEvent("MIA POS callback: payment $pay_id for order ID $order_id is not finished in MIA POS yet (status '$status'), MIA POS will retry", 'error');
        miaRespond(503, 'Payment not confirmed yet, retry later');
    }

    if (!miaPaymentIsOfOrder($payment, $pay_id, $order_id, $terminal_id)) {
        miaLogError("MIA POS callback refused: payment $pay_id is not a payment of this shop for order ID $order_id, order not changed. API answer: " . miaLogText(miaPaymentSummary($payment)));
        miaRespond(200, 'OK');
    }

    if ($status !== 'SUCCESS') {
        logEvent("MIA POS callback for payment $pay_id (status $status) of order ID $order_id ignored; the order's payment is $stored_pay_id");
        miaRespond(200, 'OK');
    }

    $outcome = completeMiaOrderByPayment($order_id, $pay_id, $payment, $terminal_id, 'callback, earlier payment', $differ);
    respondToMiaCompletion($outcome, $order_id, $pay_id, $payment, $differ);
}

/**
 * A SUCCESS callback for the order's payment. The status comes from the MIA POS API, asked under this
 * shop's credentials (it finds only this merchant's payments), not from the callback: the order is
 * marked paid only when the API shows a successful payment of this shop's terminal for this order and the
 * amount it was created for (miaAmountDifference()). The API not answering, or not showing the payment as
 * finished yet, is 503, so MIA POS retries later; a payment the API shows as failed, or that does not match the order, is 200 and the order
 * is not changed; an order that could not be updated is 500. Always ends the request.
 */
function confirmAndCompleteMiaPayment($sdk, $order_id, $pay_id, $terminal_id)
{
    try {
        $payment = $sdk->getPaymentStatus($pay_id);
    } catch (Exception $e) {
        miaLogError("MIA POS callback: status of payment $pay_id for order ID $order_id could not be checked, MIA POS will retry: " . miaLogText(miaStripStatement($e->getMessage())));
        miaRespond(503, 'Payment status check failed, retry later');
    }

    $status = miaPaymentStatus($payment);
    if ($status !== 'SUCCESS' && !miaPaymentFailed($status)) {
        logEvent("MIA POS callback: payment $pay_id for order ID $order_id is not finished in MIA POS yet (status '$status'), MIA POS will retry", 'error');
        miaRespond(503, 'Payment not confirmed yet, retry later');
    }
    if ($status !== 'SUCCESS') {
        miaLogError("MIA POS callback refused: MIA POS shows payment $pay_id of order ID $order_id as $status, order not changed");
        miaRespond(200, 'OK');
    }

    $outcome = completeMiaOrderByPayment($order_id, $pay_id, $payment, $terminal_id, 'callback', $differ);
    respondToMiaCompletion($outcome, $order_id, $pay_id, $payment, $differ);
}

/**
 * Answers a callback by the outcome of completeMiaOrderByPayment() and, for a mismatch, what differs. Always ends
 * the request.
 */
function respondToMiaCompletion($outcome, $order_id, $pay_id, $payment, $differ)
{
    switch ($outcome) {
        case 'paid':
        case 'already_paid':
            miaRespond(200, 'OK');
            break;
        case 'paid_by_other':
        case 'paid_unmarked':
            miaRespondAfterNote(miaRecordUnappliedPayment($order_id, $pay_id, miaDoublePaymentReason($order_id)));
            break;
        case 'not_awaiting':
            miaRespondAfterNote(miaRecordUnappliedPayment($order_id, $pay_id, 'order does not wait for payment'));
            break;
        case 'mismatch':
            miaLogError("MIA POS callback: payment $pay_id is not confirmed by MIA POS as a successful payment of order ID $order_id (terminal, order, amount or currency differ), order not changed. API answer: " . miaLogText(miaPaymentSummary($payment)));
            if (miaPaymentStatus($payment) === 'SUCCESS') {
                miaRespondAfterNote(miaRecordUnappliedPayment($order_id, $pay_id, 'terminal, order, amount or currency differ', miaDifferenceDetail($differ)));
            }
            miaRespond(200, 'OK');
            break;
        case 'busy':
            logEvent("MIA POS callback: order ID $order_id is being updated by another request, MIA POS will retry");
            miaRespond(503, 'Order is busy, retry later');
            break;
        default:
            miaLogError("MIA POS callback: order ID $order_id could not be completed by payment $pay_id, MIA POS will retry");
            miaRespond(500, 'Order could not be updated');
    }
}

/**
 * Marks the order paid by a payment as the MIA POS API returned it. The order is read again under a lock on
 * the order, so two requests (two callbacks, or a callback and the buyer's return) cannot complete it twice,
 * and every decision about a paid order is taken from that read. The payment is recorded in the order's
 * payment information as the one that paid it before the status changes, so a paid order shows its paying
 * payment at every moment, also when an error stops the request after the status change.
 *
 * @param array $differ Set to what differs when the outcome is 'mismatch' (miaPaymentDifferences()).
 * @return string 'paid' when this request completed the order; 'mismatch' when the API answer is not a
 *                successful payment of this shop's terminal for this order and the amount it was created for;
 *                for an order that is paid (isOrderPaidForMia()): 'already_paid' when this payment paid it
 *                (the amount and the currency are not checked again: the order may have changed since), 'paid_by_other'
 *                when another payment did and 'paid_unmarked' when no payment is recorded as paying it (paid
 *                by hand, by another method or before this version); 'not_awaiting' when the order is
 *                otherwise closed; 'busy' when the lock was not obtained; 'update_failed' when the status could
 *                not be changed. Only 'paid' changes the order.
 */
function completeMiaOrderByPayment($order_id, $pay_id, $payment, $terminal_id, $source, &$differ = null)
{
    $differ = [];
    if (!miaLockOrder($order_id)) {
        return 'busy';
    }
    try {
        $order_info = fn_get_order_info($order_id);
        if (empty($order_info)) {
            return 'not_awaiting';
        }
        $paid_by = miaPayingPaymentId($order_info);
        $is_paid = isOrderPaidForMia($order_info);
        if ($is_paid && strtolower($paid_by) === strtolower((string)$pay_id)
            && miaPaymentIsOfOrder($payment, $pay_id, $order_id, $terminal_id)) {
            return 'already_paid';
        }
        $differ = miaPaymentDifferences($payment, $pay_id, $order_id, $order_info, $terminal_id);
        if ($differ || miaPaymentStatus($payment) !== 'SUCCESS') {
            return 'mismatch';
        }
        if ($is_paid) {
            return $paid_by === '' ? 'paid_unmarked' : 'paid_by_other';
        }
        if (!isOrderAwaitingMiaPayment($order_info)) {
            return 'not_awaiting';
        }
        fn_update_order_payment_info($order_id, [MIA_POS_PAID_BY_KEY => (string)$pay_id]);
        try {
            $paid = processPaymentSuccess($order_id, $order_info, $payment, $source);
        } catch (Throwable $e) {
            miaRestorePayingPaymentId($order_id, $paid_by, $e);
            throw $e;
        }
        if (!$paid) {
            miaRestorePayingPaymentId($order_id, $paid_by);
            return 'update_failed';
        }
        return 'paid';
    } finally {
        miaUnlockOrder($order_id);
    }
}

/**
 * Puts back the paying payment record the order had, after a completion that did not change the status or
 * that an error stopped before it did, while the order, read again, is still not paid. An order paid before
 * an error (a mail that could not be sent) keeps the new record. $error is the error that stopped the
 * completion: when putting the record back fails as well, the failure is logged and $error is the one that
 * goes on. Without $error, the failure is thrown.
 */
function miaRestorePayingPaymentId($order_id, $paid_by, $error = null)
{
    try {
        $current = fn_get_order_info($order_id);
        if (!empty($current) && !isOrderPaidForMia($current)) {
            fn_update_order_payment_info($order_id, [MIA_POS_PAID_BY_KEY => $paid_by]);
        }
    } catch (Throwable $restore_error) {
        if ($error === null) {
            throw $restore_error;
        }
        miaLogSafely("MIA POS: the previous paying payment of order ID $order_id could not be put back: " . miaLogText(miaStripStatement($restore_error->getMessage())));
    }
}

/**
 * The MIA POS payment recorded in the order's payment information as the one that paid the order, or '' when
 * none is.
 */
function miaPayingPaymentId($order_info)
{
    $info = isset($order_info['payment_info']) && is_array($order_info['payment_info']) ? $order_info['payment_info'] : [];
    return isset($info[MIA_POS_PAID_BY_KEY]) && is_string($info[MIA_POS_PAID_BY_KEY]) ? $info[MIA_POS_PAID_BY_KEY] : '';
}

/**
 * Sets the order to the failed or the pending status under the order lock, only while it waits for payment and
 * $pay_id is its current payment, both read under the lock: while this request waited, the buyer may have started
 * a new payment, which the order then waits for. An order already in that status is left alone, so the buyer gets
 * no second notification.
 *
 * @param string $target 'failed' or 'pending'.
 * @return string 'done', 'unchanged', 'not_awaiting', 'not_current' or 'busy' (the lock was not obtained).
 */
function setMiaOrderStatusByPayment($order_id, $target, $pay_id, $payment, $source)
{
    if (!miaLockOrder($order_id)) {
        return 'busy';
    }
    try {
        $order_info = fn_get_order_info($order_id);
        if (empty($order_info) || !isOrderAwaitingMiaPayment($order_info)) {
            return 'not_awaiting';
        }
        if (strtolower(getStoredMiaPaymentId($order_id)) !== strtolower((string)$pay_id)) {
            return 'not_current';
        }
        $params = $order_info['payment_method']['processor_params'];
        $target_status = $target === 'failed' ? $params['failed_status_id'] : $params['pending_status_id'];
        if ((string)$order_info['status'] === (string)$target_status) {
            return 'unchanged';
        }
        if ($target === 'failed') {
            processPaymentFailure($order_id, $order_info, $payment, $source);
        } else {
            processPaymentPending($order_id, $order_info, $payment, $source);
        }
        return 'done';
    } finally {
        miaUnlockOrder($order_id);
    }
}

/** An amount of money as the add-on sends, saves and compares it: a string with two decimals. */
function miaMoney($amount)
{
    return number_format((float)$amount, 2, '.', '');
}

/**
 * The order's amount in MDL (miaMoney()) at the MDL rate set in the shop now: the order total, which CS-Cart
 * keeps in the shop's primary currency, converted to MDL. A payment is created for this amount. Null, with the
 * reason for the log in $problem, when the order was not placed in MDL, or the amount cannot be worked out: the
 * total is not a number, or the MDL or the primary currency is missing or has a rate that is not a positive
 * number.
 */
function miaOrderAmountMdl($order_info, &$problem = null)
{
    if (!is_array($order_info) || !isset($order_info['secondary_currency']) || $order_info['secondary_currency'] !== 'MDL') {
        $problem = 'the order is not in MDL';
        return null;
    }
    if (!isset($order_info['total']) || !is_numeric($order_info['total'])) {
        $problem = 'the order total is not a number';
        return null;
    }
    $currencies = Registry::get('currencies');
    foreach (array('MDL', CART_PRIMARY_CURRENCY) as $code) {
        if (!is_array($currencies) || !isset($currencies[$code]['coefficient'])
            || !is_numeric($currencies[$code]['coefficient']) || (float)$currencies[$code]['coefficient'] <= 0) {
            $problem = 'the shop has no usable MDL exchange rate';
            return null;
        }
    }
    return miaMoney(fn_format_price_by_currency($order_info['total'], CART_PRIMARY_CURRENCY, 'MDL'));
}

/**
 * The key of the shop's storage for what a payment was created for, or null for a payment id the add-on does not
 * save: MIA POS ids are UUIDs, 36 characters, and with at most 40 the key stays shorter than the keys the add-on
 * already keeps there (miaVerifySignature()). The id is compared without letter case everywhere, so also here.
 */
function miaCreatedAmountKey($pay_id)
{
    return preg_match('/^[0-9a-z-]{1,40}$/iD', (string)$pay_id) ? MIA_POS_CREATED_AMOUNT_KEY . strtolower((string)$pay_id) : null;
}

/**
 * What miaSaveCreatedAmount() saved for a payment.
 *
 * @return array|null 'order', 'amount' (in MDL) and 'total' (of the order, in the shop's primary currency); an
 *                    empty array when the saved text is damaged; null when nothing is saved for the payment.
 * @throws Exception When the storage cannot be read.
 */
function miaCreatedAmount($pay_id)
{
    $key = miaCreatedAmountKey($pay_id);
    $saved = $key === null ? '' : (string)fn_get_storage_data($key);
    if ($saved === '') {
        return null;
    }
    $created = json_decode($saved, true);
    if (!is_array($created) || !isset($created['order']) || !is_int($created['order'])) {
        return [];
    }
    foreach (['amount', 'total'] as $field) {
        if (!isset($created[$field]) || !is_string($created[$field]) || !preg_match('/^[0-9]+\.[0-9]{2}$/D', $created[$field])) {
            return [];
        }
    }
    return $created;
}

/**
 * Saves what a payment was created for: the amount in MDL, the order and the order total (miaMoney()). The
 * payment is checked against them when it is confirmed, so a later change of the MDL rate does not matter. Each
 * payment of the order has its own record: a paid earlier QR still pays the order. Called under the order lock.
 * When MIA POS answers with a payment it created before, the same amount is saved with the order total of now,
 * and a record of another amount or order is kept. A record that cannot be saved does not stop the payment
 * (miaAmountDifference()).
 */
function miaSaveCreatedAmount($order_id, $pay_id, $amount, $total)
{
    try {
        $key = miaCreatedAmountKey($pay_id);
        if ($key === null) {
            throw new Exception('the payment id has another form than expected');
        }
        $created = miaCreatedAmount($pay_id);
        if ($created !== null && (!$created || $created['order'] !== (int)$order_id || $created['amount'] !== $amount)) {
            miaLogSafely("[MIA POS] Payment $pay_id of order ID $order_id already has another saved amount, which is kept");
            return;
        }
        fn_set_storage_data($key, json_encode(['order' => (int)$order_id, 'amount' => $amount, 'total' => $total]));
    } catch (Throwable $e) {
        miaLogSafely("[MIA POS] The amount of the new payment of order ID $order_id could not be saved, the payment will be checked against the order total at the MDL rate of that moment: " . miaLogText(miaStripStatement($e->getMessage())));
    }
}

/**
 * Why a payment, as the MIA POS API shows it, does not pay the order by its amount; null when it does. The amount
 * must be the one the payment was created for, and the order total the one it was then. Nothing saved for the
 * payment (it was started before version 1.0.4, or the amount could not be saved): the amount must be the order's
 * amount at the MDL rate of now. A damaged record or one of another order is a difference.
 *
 * @throws Exception When the storage cannot be read: the payment is not checked another way.
 */
function miaAmountDifference($payment, $order_id, $order_info)
{
    if (!isset($payment['amount'], $payment['paymentId']) || !is_numeric($payment['amount'])) {
        return 'the MIA POS API answer has no amount';
    }
    $amount = miaMoney($payment['amount']);
    $created = miaCreatedAmount($payment['paymentId']);
    if ($created === null) {
        $expected = miaOrderAmountMdl($order_info, $problem);
        if ($expected === null) {
            return 'no amount is saved for the payment and ' . $problem;
        }
        return $amount === $expected ? null
            : "$amount MDL, no amount is saved for the payment and the order total is $expected MDL at the current rate";
    }
    if (!$created) {
        return 'the amount saved for the payment is damaged';
    }
    if ($created['order'] !== (int)$order_id) {
        return 'the amount saved for the payment is of another order';
    }
    if ($amount !== $created['amount']) {
        return "$amount MDL, the payment was created for {$created['amount']} MDL";
    }
    $total = isset($order_info['total']) ? miaMoney($order_info['total']) : '';
    return $total === $created['total'] ? null
        : "the order total is $total now and was {$created['total']} when the payment was created";
}

/**
 * The fields of a MIA POS API answer that differ from the order's payment (a missing field is different): the
 * payment, the order, the shop's terminal, the amount (miaAmountDifference()) and MDL, the only currency a
 * payment is created in.
 *
 * @return array Field name => what differs, a text for the amount and '' for paymentId, orderId, terminalId and
 *               currency; empty when nothing differs.
 */
function miaPaymentDifferences($payment, $pay_id, $order_id, $order_info, $terminal_id)
{
    $payment = is_array($payment) ? $payment : [];
    $differ = [];
    if (!isset($payment['paymentId']) || strtolower((string)$payment['paymentId']) !== strtolower((string)$pay_id)) {
        $differ['paymentId'] = '';
    }
    if (!isset($payment['orderId']) || (string)$payment['orderId'] !== (string)$order_id) {
        $differ['orderId'] = '';
    }
    if (!isset($payment['terminalId']) || (string)$payment['terminalId'] !== (string)$terminal_id) {
        $differ['terminalId'] = '';
    }
    $amount_difference = miaAmountDifference($payment, $order_id, $order_info);
    if ($amount_difference !== null) {
        $differ['amount'] = $amount_difference;
    }
    if (!isset($payment['currency']) || strtoupper((string)$payment['currency']) !== 'MDL') {
        $differ['currency'] = '';
    }
    return $differ;
}

/** The detail of a mismatch for the log and the staff note: what is wrong with the amount, or '' when it is right. */
function miaDifferenceDetail($differ)
{
    return isset($differ['amount']) ? 'amount: ' . $differ['amount'] : '';
}

/** The MIA POS API answer shows the payment as a payment of this shop's terminal for the order. */
function miaPaymentIsOfOrder($payment, $pay_id, $order_id, $terminal_id)
{
    return is_array($payment)
        && isset($payment['paymentId'], $payment['status'], $payment['terminalId'], $payment['orderId'])
        && strtolower((string)$payment['paymentId']) === strtolower((string)$pay_id)
        && (string)$payment['terminalId'] === (string)$terminal_id
        && (string)$payment['orderId'] === (string)$order_id;
}

/** The status in a MIA POS API answer, or '' when there is none. */
function miaPaymentStatus($payment)
{
    return is_array($payment) && isset($payment['status']) && is_string($payment['status']) ? $payment['status'] : '';
}

/** The payment is not finished yet: the buyer may still pay. */
function miaPaymentInProgress($status)
{
    return in_array($status, ['CREATED', 'PENDING'], true);
}

/** The payment ended without success. */
function miaPaymentFailed($status)
{
    return in_array($status, ['DECLINED', 'FAILED', 'EXPIRED'], true);
}

/** The order still waits for a MIA POS payment: its status is the pending or the failed one. */
function isOrderAwaitingMiaPayment($order_info)
{
    $params = $order_info['payment_method']['processor_params'];
    return in_array((string)$order_info['status'], [(string)$params['pending_status_id'], (string)$params['failed_status_id']], true);
}

/**
 * The order is paid: its status is the completed one of the payment method, or one CS-Cart counts as paid
 * (statuses that take the goods from stock, processed, complete or a shop's own shipped status, for example)
 * other than the statuses in which the order waits for a MIA POS payment.
 */
function isOrderPaidForMia($order_info)
{
    $params = $order_info['payment_method']['processor_params'];
    if ((string)$order_info['status'] === (string)$params['completed_status_id']) {
        return true;
    }
    if (isOrderAwaitingMiaPayment($order_info) || !function_exists('fn_get_order_paid_statuses')) {
        return false;
    }
    return in_array((string)$order_info['status'], array_map('strval', (array)fn_get_order_paid_statuses()), true);
}

/**
 * A new MIA POS payment may be started for the order: it is new (incomplete) or still waits for payment.
 * Any other status (paid, processed, shipped, cancelled and so on) is refused.
 */
function isOrderPayableByMia($order_info, $params)
{
    return in_array(
        (string)$order_info['status'],
        ['', 'N', (string)$params['pending_status_id'], (string)$params['failed_status_id']],
        true
    );
}

/** The settings of a MIA POS payment method that the API client is set up with. */
function miaApiSettings($params)
{
    return [(string)$params['base_url'], (string)$params['merchant_id'], (string)$params['secret_key']];
}

/** The MIA POS payment id saved when the payment for the order was created, or '' when there is none. */
function getStoredMiaPaymentId($order_id)
{
    return (string)db_get_field('SELECT payment_id FROM ?:mia_pos_payments WHERE order_id = ?i', $order_id);
}

/**
 * The shop's payment methods that use MIA POS, as payment method id => processor params; with a terminal
 * id, only the methods of that terminal. For the terminal id of a callback, one query reads
 * the stored settings of every MIA POS method, and a method whose stored settings name another terminal is
 * not loaded. Settings that cannot be read that way are loaded and checked as before.
 */
function getMiaPaymentMethods($terminal_id = null)
{
    $methods = [];
    $rows = db_get_array(
        'SELECT p.payment_id, p.processor_params FROM ?:payments AS p'
        . ' INNER JOIN ?:payment_processors AS pp ON pp.processor_id = p.processor_id'
        . ' WHERE pp.processor_script = ?s',
        'mia_pos.php'
    );
    foreach ($rows as $row) {
        $payment_id = $row['payment_id'];
        if ($terminal_id !== null && is_string($row['processor_params'])) {
            $stored = @unserialize($row['processor_params'], ['allowed_classes' => false]);
            if (is_array($stored) && isset($stored['terminal_id']) && is_scalar($stored['terminal_id'])
                && (string)$stored['terminal_id'] !== (string)$terminal_id) {
                continue;
            }
        }
        $data = fn_get_payment_method_data($payment_id);
        $params = isset($data['processor_params']) ? $data['processor_params'] : null;
        if (empty($params['terminal_id'])) {
            continue;
        }
        if ($terminal_id === null || (string)$params['terminal_id'] === (string)$terminal_id) {
            $methods[(int)$payment_id] = $params;
        }
    }
    return $methods;
}

/** Takes the database lock of the order, waiting for another request that holds it. */
function miaLockOrder($order_id)
{
    return (int)db_get_field('SELECT GET_LOCK(?s, ?i)', miaOrderLockName($order_id), MIA_POS_ORDER_LOCK_SECONDS) === 1;
}

function miaUnlockOrder($order_id)
{
    db_get_field('SELECT RELEASE_LOCK(?s)', miaOrderLockName($order_id));
}

/**
 * The name of the order lock. GET_LOCK names are shared by the whole MySQL server, so the database name and
 * the table prefix keep shops on one server apart. At most 64 characters, the MySQL limit.
 */
function miaOrderLockName($order_id)
{
    $shop = substr(sha1(Registry::get('config.db_name') . '|' . Registry::get('config.table_prefix')), 0, 16);
    return 'mia_pos_' . $shop . '_' . (int)$order_id;
}

/**
 * Verifies the callback signature with the MIA POS public key kept in the shop's storage. The key is fetched
 * when there is none or it is older than MIA_POS_PUBLIC_KEY_TTL, and once more when the signature does not
 * match a key older than MIA_POS_PUBLIC_KEY_MIN_AGE (MIA POS may have changed the key). After a failed fetch,
 * the key is not fetched again for MIA_POS_PUBLIC_KEY_RETRY_SECONDS.
 *
 * @throws Exception When the key cannot be fetched or parsed, or a fetch failed a moment ago.
 */
function miaVerifySignature($sdk, $base_url, $result_str, $signature)
{
    $storage_key = 'mia_pos_public_key_' . md5((string)$base_url);
    $now = time();
    $cached = json_decode((string)fn_get_storage_data($storage_key), true);
    if (is_array($cached) && isset($cached['key'], $cached['fetched_at']) && is_string($cached['key'])
        && $now - (int)$cached['fetched_at'] < MIA_POS_PUBLIC_KEY_TTL
    ) {
        try {
            $verified = $sdk->verifySignatureWithKey($result_str, $signature, $cached['key']);
        } catch (Exception $e) {
            $verified = false;
        }
        if ($verified) {
            return true;
        }
        if ($now - (int)$cached['fetched_at'] < MIA_POS_PUBLIC_KEY_MIN_AGE) {
            return false;
        }
    }

    $failed_key = $storage_key . '_failed_at';
    if ($now - (int)fn_get_storage_data($failed_key) < MIA_POS_PUBLIC_KEY_RETRY_SECONDS) {
        throw new Exception('the MIA POS public key could not be fetched a moment ago, not fetched again yet');
    }
    try {
        $public_key = $sdk->getPublicKey();
        // Throws when the key cannot be parsed, so a broken key is never kept.
        $verified = $sdk->verifySignatureWithKey($result_str, $signature, $public_key);
    } catch (Exception $e) {
        fn_set_storage_data($failed_key, (string)$now);
        throw $e;
    }
    fn_set_storage_data($storage_key, json_encode(['key' => $public_key, 'fetched_at' => $now]));
    return $verified;
}

/**
 * A successful payment that MIA POS confirmed but that was not applied to the order: a note for the staff on
 * the order (not shown to the buyer, added once) and an error that is logged whatever the log settings,
 * once with the note. The note is added under the order lock, so parallel callbacks add it once. It is
 * added even if the order has become paid meanwhile: a note too many is safer than a double payment nobody
 * sees. $detail is added after the note; a note with the same payment and reason is not added again, whatever
 * its detail.
 *
 * @return bool False when the order lock was not obtained: the note is not added yet, MIA POS should retry.
 */
function miaRecordUnappliedPayment($order_id, $pay_id, $reason, $detail = '')
{
    $note = sprintf(
        'MIA POS: payment %s received but not applied (%s) - check manually',
        preg_replace('/[^A-Za-z0-9-]/', '', (string)$pay_id),
        $reason
    );
    $full_note = $detail === '' ? $note : "$note: $detail";
    if (!miaLockOrder($order_id)) {
        miaLogError("$full_note, order ID $order_id (order busy, note not added yet, MIA POS will retry)");
        return false;
    }
    try {
        $details = (string)db_get_field('SELECT details FROM ?:orders WHERE order_id = ?i', $order_id);
        if (strpos($details, $note) === false) {
            db_query(
                'UPDATE ?:orders SET details = ?s WHERE order_id = ?i',
                ltrim($details . "\n" . date('Y-m-d H:i:s') . ' ' . $full_note),
                $order_id
            );
            miaLogError("$full_note, order ID $order_id");
        }
    } finally {
        miaUnlockOrder($order_id);
    }
    return true;
}

/** The reason of a double payment note: the payment recorded as having paid the order, when there is one. */
function miaDoublePaymentReason($order_id)
{
    $paid_by = preg_replace('/[^A-Za-z0-9-]/', '', miaPayingPaymentId(fn_get_order_info($order_id)));
    return $paid_by === ''
        ? 'order already marked paid, no MIA POS payment recorded as paying it, possible double payment'
        : 'order already paid by payment ' . $paid_by . ', possible double payment';
}

/** Answers a callback after miaRecordUnappliedPayment(): 200, or 503 when the note could not be added yet. */
function miaRespondAfterNote($recorded)
{
    if ($recorded) {
        miaRespond(200, 'OK');
    }
    miaRespond(503, 'Order is busy, retry later');
}

/**
 * Refuses a callback before its signature is verified. Every such refusal gets the same answer; the reason
 * goes to the log only: with MIA_POS_DEBUG every time (miaLogUnverified()), and when $always_log, whatever the
 * settings, once in MIA_POS_REFUSAL_LOG_SECONDS (miaLogSafely()), so the log does not fill up.
 * Ends the request.
 */
function miaRefuseCallback($reason, $always_log = false)
{
    $line = 'MIA POS callback refused: ' . $reason;
    if ($always_log && miaIsRefusalToLog($reason)) {
        miaLogSafely($line);
    } else {
        miaLogUnverified($line);
    }
    miaRespond(400, 'Invalid callback');
}

/**
 * The refusal was not logged in the last MIA_POS_REFUSAL_LOG_SECONDS; the time of this one is kept in the shop's
 * storage. Without the storage, it is logged.
 */
function miaIsRefusalToLog($reason)
{
    try {
        $key = 'mia_pos_refusal_' . md5($reason);
        $now = time();
        if ($now - (int)fn_get_storage_data($key) < MIA_POS_REFUSAL_LOG_SECONDS) {
            return false;
        }
        fn_set_storage_data($key, (string)$now);
    } catch (Throwable $e) {
        error_log(miaLogText('MIA POS: the time of a logged refusal could not be kept: ' . miaStripStatement($e->getMessage())));
    }
    return true;
}

/**
 * Logs a line about a callback whose signature is not verified: it reaches the shop's
 * database log only with MIA_POS_DEBUG. With $always, also the PHP error log, whatever the settings, for what
 * an operator must notice (MIA POS sends a field the addon does not know, the key cannot be fetched).
 */
function miaLogUnverified($line, $always = false)
{
    if (MIA_POS_DEBUG) {
        try {
            logEvent($line, 'error');
        } catch (Throwable $e) {
            miaLogFailure($e);
        }
    }
    if ($always) {
        error_log(miaLogText($line));
    }
}

/**
 * Refuses a callback whose signature is valid, logged whatever the log settings. For a successful payment, the
 * staff also get a note on the order (503 while another request holds the order, so MIA POS retries). Ends
 * the request.
 */
function miaRefuseSignedCallback($order_id, $pay_id, $status, $reason, $code, $body)
{
    miaLogError("MIA POS callback refused: $reason, order ID $order_id, payment ID $pay_id, status " . miaLogText($status));
    if ($status === 'SUCCESS' && !miaRecordUnappliedPayment($order_id, $pay_id, $reason)) {
        miaRespond(503, 'Order is busy, retry later');
    }
    miaRespond($code, $body);
}

/**
 * Logs an error whatever the shop's log settings: in the PHP error log and in the CS-Cart log, in this order,
 * so the line is kept when the database log fails too. The line can hold values from a callback (a payment
 * id, a status): in the PHP error log, one line per entry, control characters are replaced, so each entry
 * stays on one line. The SQL statement of a database error is left out (miaCutStatement()).
 */
function miaLogError($line)
{
    $line = miaCutStatement($line);
    error_log(miaLogText($line));
    logEvent($line, 'error');
}

/**
 * Logs a line in a catch block that must still answer: as an error (miaLogError()) or as an event (logEvent()).
 * When the log fails as well (the database log fails with the database), the failure goes to the PHP error
 * log and does not escape. The SQL statement of a database error is left out of both (miaCutStatement()).
 */
function miaLogSafely($line, $as_error = true)
{
    $line = miaCutStatement($line);
    try {
        if ($as_error) {
            miaLogError($line);
        } else {
            logEvent($line);
        }
    } catch (Throwable $e) {
        miaLogFailure($e);
    }
}

/** A log entry the CS-Cart log could not take (it fails with the database): the reason goes to the PHP error log. */
function miaLogFailure($e)
{
    error_log(miaLogText('MIA POS: a log entry could not be written: ' . miaStripStatement($e->getMessage())));
}

/** Ends the request with the HTTP code and body. */
function miaRespond($code, $body)
{
    http_response_code($code);
    exit($body);
}

/**
 * Sends the buyer back to the checkout with a message, an error unless another severity is given. The message stays
 * until the buyer closes it (K): CS-Cart takes a notice away after some seconds, and the buyer may pay again.
 */
function miaRedirectToCheckout($message_key, $severity = MIA_POS_MESSAGE_ERROR)
{
    fn_set_notification($severity, miaNotificationTitle($severity), miaText($message_key), 'K');
    fn_redirect(fn_url('checkout.checkout'));
}

/** The title of a message to the buyer: "Error" or "Notice", in English when the texts cannot be read. */
function miaNotificationTitle($severity)
{
    $error = $severity === MIA_POS_MESSAGE_ERROR;
    try {
        return $error ? __('error') : __('notice');
    } catch (Throwable $e) {
        // The texts are read from the database, which may be down.
        return $error ? 'Error' : 'Notice';
    }
}

/**
 * A message of the addon. A shop that installed the addon before a message was added, or whose database
 * cannot be read, gets the text from here instead of the bare key: in the buyer's language for the messages of
 * version 1.0.5, in English for the others and for another language. The standard text of versions 1.0.1-1.0.4
 * that 1.0.5 has changed is replaced the same way, a text the shop has changed is not.
 */
function miaText($message_key)
{
    $translated = [
        'mia_pos.text_payment_processing' => [
            'en' => 'Your payment is being processed. Please do not pay again. The order status will be updated shortly.',
            'ro' => 'Plata dvs. este în curs de procesare. Vă rugăm să nu plătiți din nou. Statusul comenzii va fi actualizat în curând.',
            'ru' => 'Ваш платёж обрабатывается. Пожалуйста, не платите повторно. Статус заказа скоро обновится.',
        ],
        'mia_pos.text_order_processed' => [
            'en' => 'This order has already been processed. To learn its status, see your order history or contact the store.',
            'ro' => 'Această comandă a fost deja procesată. Pentru a afla statusul ei, consultați istoricul comenzilor sau contactați magazinul.',
            'ru' => 'Этот заказ уже обработан. Узнать его статус можно в истории заказов или у магазина.',
        ],
    ];
    $replaced = [
        'mia_pos.text_payment_processing' => [
            'Your payment is being processed. The order status will be updated shortly.',
            'Plata dvs. este în curs de procesare. Statusul comenzii va fi actualizat în curând.',
            'Ваш платёж обрабатывается. Статус заказа скоро обновится.',
        ],
    ];
    $fallback = [
        'mia_pos.error_order_busy' => 'The order is being updated right now. Please try again in a minute.',
        'mia_pos.error_payment_start' => 'The payment could not be started. Please try again or choose another payment method.',
        'mia_pos.error_no_order' => 'Order information is missing or invalid.',
        'mia_pos.error_payment_verification' => 'Payment verification failed. Please contact support.',
        'mia_pos.payment_failed' => 'Payment failed. Please try another method or contact support.',
    ];
    try {
        $text = __($message_key);
    } catch (Throwable $e) {
        // The texts are read from the database, which may be down.
        $text = '';
    }
    $is_missing = $text === '' || $text === $message_key || $text === '_' . $message_key;
    if (isset($translated[$message_key])) {
        if (!$is_missing && !(isset($replaced[$message_key]) && in_array($text, $replaced[$message_key], true))) {
            return $text;
        }
        $language = defined('CART_LANGUAGE') ? strtolower((string)CART_LANGUAGE) : 'en';
        return isset($translated[$message_key][$language]) ? $translated[$message_key][$language] : $translated[$message_key]['en'];
    }
    return $is_missing && isset($fallback[$message_key]) ? $fallback[$message_key] : $text;
}

/**
 * What a log keeps of a payment as MIA POS sends it (an API answer or a callback): the identifiers and the
 * fields compared with the order, as JSON. Any data of the payer stays out.
 */
function miaPaymentSummary($payment)
{
    $summary = [];
    foreach (['paymentId', 'orderId', 'status', 'amount', 'currency', 'terminalId'] as $field) {
        if (is_array($payment) && array_key_exists($field, $payment)) {
            $summary[$field] = $payment[$field];
        }
    }
    return json_encode($summary);
}

/**
 * A text with the return token of an order replaced by "[token]" before it is logged: an API error can echo
 * the success and fail URLs, which carry the token.
 */
function miaHideToken($text, $token)
{
    return $token === '' ? (string)$text : str_ireplace($token, '[token]', (string)$text);
}

/** A received text as it may go to the log: control characters replaced, cut to a bounded length. */
function miaLogText($text)
{
    $text = preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string)$text);
    return strlen($text) > MIA_POS_LOG_MAX_LENGTH ? substr($text, 0, MIA_POS_LOG_MAX_LENGTH) . '...' : $text;
}

/**
 * A whole log line without the SQL statement of a database error, which can hold the buyer's data and the
 * return token: CS-Cart's database errors carry the statement after "<p>", and the line is cut there. Only
 * this cut: the line's own text may hold words such as "update", at which miaStripStatement() cuts exception
 * texts where they are logged.
 */
function miaCutStatement($text)
{
    $text = (string)$text;
    $pos = stripos($text, '<p>');
    return $pos === false ? $text : rtrim(strip_tags(substr($text, 0, $pos))) . ' (SQL statement not logged)';
}

/**
 * An exception text as it may go to the log: without the SQL statement of a database error, cut at "<p>"
 * (miaCutStatement()) and then at its first SQL keyword, for errors in another form and for the part of a
 * syntax error that quotes the statement; and without e-mail addresses, as a mail error names the buyer's.
 */
function miaStripStatement($text)
{
    $text = miaCutStatement($text);
    if (preg_match('/\b(?:INSERT|UPDATE|SELECT|DELETE|REPLACE)\b/i', $text, $match, PREG_OFFSET_CAPTURE)) {
        $text = rtrim(strip_tags(substr($text, 0, $match[0][1]))) . ' (SQL statement not logged)';
    }
    return preg_replace('/[^\s<>\'"]+@[^\s<>\'"]+/', '[e-mail]', $text);
}

function processPaymentFailure($order_id, $order_info, $payment, $source)
{
    $order_note = sprintf(
        "Source %s, Fail mia_payment_info: %s",
        $source,
        miaPaymentSummary($payment)
    );

    logEvent($order_note);

    fn_change_order_status(
        $order_id,
        $order_info['payment_method']['processor_params']['failed_status_id'],
        $order_info['status'],
        fn_get_notification_rules(['notify_user' => true])
    );
}

function processPaymentPending($order_id, $order_info, $payment, $source)
{
    $order_note = sprintf(
        "Source %s, Pending mia_payment_info: %s",
        $source,
        miaPaymentSummary($payment)
    );

    logEvent($order_note);

    fn_change_order_status(
        $order_id,
        $order_info['payment_method']['processor_params']['pending_status_id'],
        $order_info['status'],
        fn_get_notification_rules(['notify_user' => true])
    );
}


function updateOrderInfoByCreatedMiaPay($order_id, $pay_id, $salt)
{
    /** @var \Tygh\Database\Connection $db */
    $db = Tygh::$app['db'];

    // Save payment data, update when order_id is duplicated
    $db->query(
        'INSERT INTO ?:mia_pos_payments (order_id, payment_id, salt, created_at, updated_at)
     VALUES (?i, ?s, ?s, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
     ON DUPLICATE KEY UPDATE payment_id = VALUES(payment_id), salt = VALUES(salt), updated_at = CURRENT_TIMESTAMP',
        $order_id,
        $pay_id,
        $salt
    );

}

/**
 * Trims and formats a phone number to extract the last 8 digits if valid.
 *
 * @param string|null $phone The full phone number, including the country code.
 * @return string|null Returns the last 8 digits of the phone number if valid; otherwise, null.
 */
function getCleanPhoneNumber($phone)
{
    // Check for null or empty input
    if (is_null($phone) || empty($phone)) {
        return null;
    }

    // Remove all non-digit characters from the phone number
    $cleaned_phone = preg_replace('/\D/', '', $phone);

    // Check if the cleaned phone number has more than 8 digits
    if (!empty($cleaned_phone) && strlen($cleaned_phone) > 8) {
        // Return the last 8 digits of the phone number
        return substr($cleaned_phone, -8);
    }

    // Return null if the phone number is invalid
    return null;
}

/**
 * Builds the string MIA POS signs: the values of the result fields sorted by name, joined with ';'.
 * Field names and the separator are not signed, so only the fields MIA POS signs are accepted and no
 * value may contain ';'. The fields every result carries must be present and not empty.
 *
 * @throws InvalidArgumentException For a field MIA POS does not sign, a value that cannot be signed or a
 *                                  missing required field.
 */
function formSignStringByResult($result_data)
{
    $signed_fields = [
        'amount', 'currency', 'orderId', 'paymentDate', 'paymentId',
        'paymentType', 'status', 'swiftMessageId', 'swiftPayerBank', 'terminalId'
    ];

    $invalid_fields = [];
    foreach ($result_data as $key => $value) {
        $signable = $value === null
            || ((is_string($value) || is_int($value) || is_float($value))
                && ($key !== 'amount' || is_numeric($value))
                && strpos((string)$value, ';') === false);
        if (!in_array((string)$key, $signed_fields, true) || !$signable) {
            $invalid_fields[] = (string)$key;
        }
    }
    if (!empty($invalid_fields)) {
        throw new InvalidArgumentException('Result fields not signed by MIA POS or not signable: ' . implode(', ', $invalid_fields));
    }
    foreach (['terminalId', 'orderId', 'paymentId', 'status', 'amount', 'currency'] as $required_field) {
        if (!isset($result_data[$required_field]) || (string)$result_data[$required_field] === '') {
            throw new InvalidArgumentException('Required result field missing or empty: ' . $required_field);
        }
    }

    // A null field is left out, as MIA POS does when it signs.
    $result_data = array_filter($result_data, function ($value) {
        return $value !== null;
    });
    ksort($result_data);

    $result_str = implode(
        ';',
        array_map(function ($key, $value) {
            if ($key === 'amount') {
                return number_format((float)$value, 2, '.', '');
            }
            return (string)$value;
        }, array_keys($result_data), $result_data)
    );

    return $result_str;
}

function logEvent($data_message, $response = '')
{
    fn_log_event('requests', 'http', [
        'url' => '',
        'data' => $data_message,
        'response' => $response,
    ]);
}


