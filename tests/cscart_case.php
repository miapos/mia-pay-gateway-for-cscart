<?php
// Runs one scenario through the real CS-Cart payment script with stubbed CS-Cart functions and a stubbed
// API client: a callback (processCallback), a buyer's return (r_* cases, through the script's own entry
// code with $mode = success or fail), a payment start (p_* cases), for case __sign__ the sign strings of
// h_sign_vectors(), or for case __contract__ what the add-on makes of the bodies of h_contract_bodies().
// Usage: php cscart_case.php <add-on tree> <case> <out json>
require __DIR__ . '/common.php';
require __DIR__ . '/stubs/tygh_stubs.php';

$pluginDir = $argv[1];
$caseName = $argv[2];
$outFile = $argv[3];

$isSign = $caseName === '__sign__';
$isContract = $caseName === '__contract__';
$isRedirect = strpos($caseName, 'r_') === 0;
$isPay = strpos($caseName, 'p_') === 0;
if ($isPay) {
    $pc = h_pay_cases();
    $state = $pc[$caseName][0];
    $body = '';
} elseif ($isSign || $isContract) {
    $state = array('status' => 'pending', 'payments' => array(), 'api' => array(), 'fail_update' => false);
    $body = '';
} elseif ($isRedirect) {
    list($state, $query) = h_redirect_case($caseName);
} else {
    list($state, $body) = h_case($caseName);
}

$STATUS = array('pending' => 'O', 'paid' => 'P', 'failed' => 'F', 'cancelled' => 'I', 'shipped' => 'A', 'new' => 'N');
$keyStorage = 'mia_pos_public_key_' . md5('https://ecomm.invalid');
// The shop's storage keeps the amount of each payment under this prefix and the payment id.
define('H_CREATED_KEY', 'mia_pos_payment_');
// And the time a refused callback was last logged, under this prefix and the hash of the reason.
define('H_REFUSAL_KEY', 'mia_pos_refusal_');
$details = isset($state['notes']) ? implode("\n", $state['notes']) : '';
$method = isset($state['method']) ? 8 : 7;
$GLOBALS['H'] = array(
    'status' => $STATUS[$state['status']],
    // The payment ids started for the order: CS-Cart keeps the latest one.
    'payments' => $state['payments'],
    // The paying payment: the transaction id in the order's payment information.
    'marker' => isset($state['paid_by']) ? $state['paid_by'] : '',
    'api' => $state['api'],
    'fail_update' => $state['fail_update'],
    'throw_after_status' => !empty($state['throw_after_status']),
    'mail_error' => isset($state['mail_error']) ? $state['mail_error'] : null,
    'throw_before_status' => !empty($state['throw_before_status']),
    'params_unreadable' => !empty($state['params_unreadable']),
    'method_loads' => 0,
    'db_error' => isset($state['db_error']) ? $state['db_error'] : null,
    // Log entries written before the log fails (null: it does not fail).
    'log_fails' => !isset($state['log_fails']) || $state['log_fails'] === false ? null : ($state['log_fails'] === true ? 0 : (int)$state['log_fails']),
    'log_writes' => 0,
    'outage' => false,
    'restore_fails' => !empty($state['restore_fails']),
    'marker_writes' => 0,
    'key_down' => !empty($state['key_down']),
    'lock' => isset($state['lock']) ? $state['lock'] : 'ok',
    'mia_order' => !isset($state['mia_order']) || $state['mia_order'],
    'method' => $method,
    'second_method' => isset($state['method']) ? $state['method'] : null,
    // The terminal of the shop's payment methods.
    'terminal' => isset($state['terminal']) ? $state['terminal'] : H_T_VIC,
    'user_id' => empty($state['guest']) ? 1 : 0,
    'api_calls' => array(),
    'status_changes' => array(),
    'events' => array(),
    'log' => array(),
    'redirect' => null,
    'notify' => array(),
    'locks' => 0,
    'held' => 0,
    'create_calls' => 0,
    'key_calls' => 0,
    'lock_names' => array(),
    'details' => $details,
    // The storage reads of this request, which CS-Cart keeps, and the order locks held at each write of an amount.
    'storage_read' => array(),
    'created_held' => array(),
    'created_fails' => isset($state['created_fails']) ? $state['created_fails'] : null,
    'refusal_fails' => isset($state['refusal_fails']) ? $state['refusal_fails'] : null,
    'started_meanwhile' => isset($state['started_meanwhile']) ? $state['started_meanwhile'] : null,
    'storage' => isset($state['key_cache']) ? array($keyStorage => json_encode(h_cache_entry($state['key_cache']))) : array(),
    'concurrent_payer' => isset($state['concurrent_payer']) ? $state['concurrent_payer'] : null,
    'note_lock_busy' => !empty($state['note_lock_busy']),
    'create' => isset($state['create']) ? $state['create'] : 'throw',
    // The shop's order: 5, or the order of a payment start scenario with 'order'.
    'order' => $isPay && isset($state['order']) ? (int)$state['order'] : 5,
    // The secret key of the payment start's settings.
    'secret' => isset($state['secret']) ? $state['secret'] : H_SECRET,
    // Every payment of the order was saved with the order's one token (h_saved_token()), computed with this key.
    'one_token' => !empty($state['one_token']),
    'token_secret' => isset($state['token_secret']) ? $state['token_secret'] : H_SECRET,
    // The createPayment requests (the API client stub) and the return tokens the started payments are saved with.
    'create_payloads' => array(),
    'saved_tokens' => array(),
    'lang_params' => array(),
    'cart_users' => array(),
    'rebuilds' => 0,
    // The order total as CS-Cart keeps it, in the shop's primary currency, and the currency the buyer chose.
    'total' => isset($state['total']) ? $state['total'] : '150.75',
    'buyer_currency' => isset($state['buyer_currency']) ? $state['buyer_currency'] : 'MDL',
    // The shop's currencies (code => data): by default MDL is the primary currency, with the rate 1.
    'currencies' => array(),
);
foreach (isset($state['currencies']) ? $state['currencies'] : array('MDL' => 1) as $code => $coefficient) {
    $GLOBALS['H']['currencies'][$code] = array('currency_code' => $code, 'coefficient' => $coefficient,
        'decimals' => $code === 'MDL' && isset($state['mdl_decimals']) ? $state['mdl_decimals'] : 2);
}
define('CART_PRIMARY_CURRENCY', isset($state['primary']) ? $state['primary'] : 'MDL');
// The currency of the shop's page: not MDL by itself, so a conversion must name the currency it converts to.
define('CART_SECONDARY_CURRENCY', CART_PRIMARY_CURRENCY);
// The amounts saved for the payments started before: payment id => [amount, order total, order] or the text saved.
foreach (isset($state['created']) ? $state['created'] : array() as $paymentId => $saved) {
    $GLOBALS['H']['storage'][H_CREATED_KEY . $paymentId] = is_array($saved)
        ? json_encode(array('order' => isset($saved[2]) ? $saved[2] : 5, 'amount' => $saved[0], 'total' => $saved[1])) : $saved;
}
if ($isContract) {
    // The guide's test key, as if fetched from MIA POS a moment ago: signatures are checked with it, and one that
    // does not match does not make the add-on fetch the key again.
    $vector = h_doc_vector();
    $GLOBALS['H']['storage'][$keyStorage] = json_encode(array('key' => $vector['public_key'], 'fetched_at' => time()));
}
if (isset($state['key_failed_ago'])) {
    $GLOBALS['H']['storage'][$keyStorage . '_failed_at'] = (string)(time() - $state['key_failed_ago']);
}
if (isset($state['refusal_logged_ago'])) {
    $refusals = h_other_terminal_refusals();
    $GLOBALS['H']['storage'][H_REFUSAL_KEY . md5($refusals['cscart'])] = (string)(time() - $state['refusal_logged_ago']);
}
// The PHP error log, read back by h_finish(): CS-Cart writes errors there whatever its log settings.
$GLOBALS['H_ERRLOG'] = tempnam(sys_get_temp_dir(), 'herr');
ini_set('log_errors', '1');
ini_set('error_log', $GLOBALS['H_ERRLOG']);
$GLOBALS['H_KEY_STORAGE'] = $keyStorage;
$GLOBALS['H_LANG_MISSING'] = !empty($state['lang_missing']);
$GLOBALS['H_STATUS'] = $STATUS;
// The add-on's debug log switch (config.local.php in a shop), on unless the scenario turns it off.
define('MIA_POS_DEBUG', !isset($state['debug']) || $state['debug']);

function h_params($secret = H_SECRET)
{
    return array(
        'merchant_id' => 'm1', 'terminal_id' => $GLOBALS['H']['terminal'], 'secret_key' => $secret,
        'base_url' => 'https://ecomm.invalid', 'pending_status_id' => 'O',
        'completed_status_id' => 'P', 'failed_status_id' => 'F',
    );
}

/** Settings of payment method 7, or 8: a second method of the same terminal (scenario 'method'). */
function h_method_params($payment_id)
{
    if ((int)$payment_id === 7) {
        return h_params();
    }
    if ((int)$payment_id === 8 && $GLOBALS['H']['second_method'] !== null) {
        return h_params($GLOBALS['H']['second_method'] === 'other_settings' ? 's2' : 's1');
    }
    return array('other' => 'x');
}

/**
 * Scenarios db_error down and persistent: the outage begins at the first write of the request (saving the
 * started payment, or the paying payment record), down_at_token at the return's token read (then as down).
 * With the connection (down), MySQL drops the named locks.
 */
function h_outage_begins()
{
    $H = &$GLOBALS['H'];
    if ($H['db_error'] === 'down_at_token') {
        $H['db_error'] = 'down';
    }
    if ($H['db_error'] === 'down' || $H['db_error'] === 'persistent') {
        $H['outage'] = true;
        if ($H['db_error'] === 'down') {
            $H['held'] = 0;
        }
        h_outage();
    }
}

/**
 * Once the outage has begun, every database call fails; GET_LOCK and RELEASE_LOCK ($isLock) only when the
 * connection is lost (down).
 */
function h_outage($isLock = false)
{
    $H = $GLOBALS['H'];
    if ($H['outage'] && (!$isLock || $H['db_error'] === 'down')) {
        throw new \Tygh\Exceptions\DatabaseException(h_db_error_text('cscart', 'HARNESS_SQL_DETAIL MySQL server has gone away', 2006, true));
    }
}

function fn_get_order_info($order_id)
{
    h_outage();
    if ((int)$order_id !== $GLOBALS['H']['order']) {
        return false;
    }
    $H = $GLOBALS['H'];
    $payment_id = $H['mia_order'] ? $H['method'] : 9;
    return array(
        'order_id' => $H['order'], 'status' => $H['status'], 'total' => $H['total'], 'user_id' => $H['user_id'],
        'secondary_currency' => $H['buyer_currency'],
        'payment_id' => $payment_id,
        'payment_method' => array('processor_params' => h_method_params($payment_id)),
        'payment_info' => $H['marker'] !== '' ? array('transaction_id' => $H['marker']) : array(),
    );
}

function fn_get_payment_method_data($payment_id)
{
    h_outage();
    $GLOBALS['H']['method_loads']++;
    return array('processor_params' => h_method_params($payment_id));
}

/** The MIA POS payment methods with their stored (serialized) settings, as the payments table holds them. */
function db_get_array($sql)
{
    h_outage();
    if (strpos($sql, 'payment_processors') === false) {
        return array();
    }
    $rows = array();
    foreach (db_get_fields($sql) as $payment_id) {
        $rows[] = array('payment_id' => (string)$payment_id,
            'processor_params' => $GLOBALS['H']['params_unreadable'] ? 'not serialized' : serialize(h_method_params($payment_id)));
    }
    return $rows;
}

/**
 * Merges into the order's payment information, as CS-Cart does. Scenario 'db_error' exception: the first
 * write fails; 'restore_fails': the second one (putting the earlier record back) fails.
 */
function fn_update_order_payment_info($order_id, $data)
{
    h_outage();
    h_outage_begins();
    if ($GLOBALS['H']['db_error'] === 'exception') {
        $GLOBALS['H']['db_error'] = null;
        throw new \Tygh\Exceptions\DatabaseException(h_db_error_text('cscart', 'HARNESS_SQL_DETAIL Lock wait timeout exceeded', 1205));
    }
    if ($GLOBALS['H']['db_error'] === 'plain') {
        $GLOBALS['H']['db_error'] = null;
        throw new Exception(h_db_error_text('plain', 'HARNESS_SQL_DETAIL Lock wait timeout exceeded', 1205));
    }
    if ($GLOBALS['H']['restore_fails'] && ++$GLOBALS['H']['marker_writes'] === 2) {
        throw new \Tygh\Exceptions\DatabaseException(h_db_error_text('cscart', 'HARNESS_RESTORE_DETAIL MySQL server has gone away', 2006));
    }
    if ((int)$order_id === 5 && array_key_exists('transaction_id', $data)) {
        $GLOBALS['H']['marker'] = (string)$data['transaction_id'];
        $GLOBALS['H']['events'][] = array('marker', (string)$data['transaction_id']);
    }
}

function db_get_fields($sql)
{
    h_outage();
    // Payment methods with the mia_pos.php processor: 7, and 8 when the scenario has a second one (method 9
    // is another processor).
    if (strpos($sql, 'payment_processors') === false) {
        return array();
    }
    return $GLOBALS['H']['second_method'] !== null ? array(7, 8) : array(7);
}

function db_get_field($sql)
{
    $args = func_get_args();
    h_outage(strpos($sql, 'GET_LOCK') !== false || strpos($sql, 'RELEASE_LOCK') !== false);
    if (strpos($sql, 'GET_LOCK') !== false || strpos($sql, 'RELEASE_LOCK') !== false) {
        $GLOBALS['H']['lock_names'][] = $args[1];
    }
    if (strpos($sql, 'SELECT details FROM ?:orders') === 0) {
        return (int)$args[1] === 5 ? $GLOBALS['H']['details'] : '';
    }
    if (strpos($sql, 'GET_LOCK') !== false) {
        list($locked, $paidMeanwhile) = h_lock_attempt($GLOBALS['H']);
        $GLOBALS['H']['held'] += $locked;
        if ($locked && $GLOBALS['H']['lock'] === 'concurrent_cancelled') {
            // The staff cancelled the order while this request waited for the lock.
            $GLOBALS['H']['status'] = 'I';
        }
        if ($locked && $GLOBALS['H']['started_meanwhile'] !== null) {
            // Another request started a payment for the order while this one waited for the lock.
            $GLOBALS['H']['payments'][] = $GLOBALS['H']['started_meanwhile'];
            $GLOBALS['H']['started_meanwhile'] = null;
        }
        if ($paidMeanwhile) {
            // Another request completed the order while this one waited for the lock, recording its payment
            // as the paying one when it was a MIA POS payment.
            $GLOBALS['H']['status'] = 'P';
            if ($GLOBALS['H']['concurrent_payer'] !== null) {
                $GLOBALS['H']['marker'] = $GLOBALS['H']['concurrent_payer'];
                $GLOBALS['H']['concurrent_payer'] = null;
            }
        }
        return $locked;
    }
    if (strpos($sql, 'RELEASE_LOCK') !== false) {
        $GLOBALS['H']['held']--;
        return 1;
    }
    $p = $GLOBALS['H']['payments'];
    return ((int)$args[1] === 5 && $p) ? end($p) : '';
}

function db_get_row($sql, $order_id)
{
    h_outage();
    if ($GLOBALS['H']['db_error'] === 'down_at_token') {
        h_outage_begins();
    }
    if ($GLOBALS['H']['db_error'] === 'token_read') {
        $GLOBALS['H']['db_error'] = null;
        throw new \Tygh\Exceptions\DatabaseException(h_db_error_text('cscart', 'HARNESS_SQL_DETAIL Too many connections', 1040));
    }
    $p = $GLOBALS['H']['payments'];
    if ((int)$order_id !== 5 || !$p) {
        return array();
    }
    return array('payment_id' => end($p), 'salt' => h_saved_token($GLOBALS['H'], count($p) - 1));
}

function fn_change_order_status($order_id, $status_to, $status_from = '', $force = array())
{
    h_outage();
    if ($GLOBALS['H']['db_error'] === 'error') {
        // A PHP error before the status is changed (an add-on's hook, for one); its text holds server details.
        $GLOBALS['H']['db_error'] = null;
        throw new TypeError('HARNESS_SQL_DETAIL fn_change_order_status(): Argument #1 must be of type int, called in /var/www/shop/app/functions/fn.cart.php');
    }
    if ($GLOBALS['H']['throw_before_status'] && $status_to === 'P') {
        // The shop fails before the status is saved (an add-on's hook, for one).
        $GLOBALS['H']['throw_before_status'] = false;
        throw new Exception('HARNESS: a hook failed before the status change');
    }
    $GLOBALS['H']['status_changes'][] = array($status_from, $status_to);
    if ($GLOBALS['H']['fail_update'] || $status_from === $status_to) {
        return false;
    }
    $GLOBALS['H']['status'] = $status_to;
    $GLOBALS['H']['events'][] = array('status', $status_to);
    if ($GLOBALS['H']['throw_after_status'] && $status_to === 'P') {
        // The status is saved, then a notification fails.
        $GLOBALS['H']['throw_after_status'] = false;
        throw new Exception('HARNESS: the order mail could not be sent');
    }
    if ($GLOBALS['H']['mail_error'] !== null && $status_to === 'P') {
        // The status is saved, then the mail to the customer fails with this text.
        $text = $GLOBALS['H']['mail_error'];
        $GLOBALS['H']['mail_error'] = null;
        throw new Exception($text);
    }
    return true;
}

function db_query($sql)
{
    h_outage();
    $args = func_get_args();
    // Earlier versions replaced the order's payment id with the paying one.
    if (strpos($sql, 'UPDATE ?:mia_pos_payments SET payment_id') === 0 && (int)$args[2] === 5) {
        $GLOBALS['H']['payments'][] = $args[1];
    }
    if (strpos($sql, 'UPDATE ?:orders SET details') === 0 && (int)$args[2] === 5) {
        $GLOBALS['H']['details'] = $args[1];
    }
}

/** A value is read from the database once per request, also one that is not there. */
function fn_get_storage_data($key)
{
    h_outage();
    $H = &$GLOBALS['H'];
    if (($H['created_fails'] === 'read' && strpos($key, H_CREATED_KEY) === 0) || ($H['refusal_fails'] === 'read' && strpos($key, H_REFUSAL_KEY) === 0)) {
        throw new \Tygh\Exceptions\DatabaseException(h_db_error_text('cscart', 'HARNESS_SQL_DETAIL Too many connections', 1040));
    }
    if (!array_key_exists($key, $H['storage_read'])) {
        $H['storage_read'][$key] = isset($H['storage'][$key]) ? $H['storage'][$key] : '';
    }
    return $H['storage_read'][$key];
}

function fn_set_storage_data($key, $data = '')
{
    h_outage();
    $H = &$GLOBALS['H'];
    if (strpos($key, H_CREATED_KEY) === 0) {
        if ($H['created_fails'] === 'write') {
            throw new \Tygh\Exceptions\DatabaseException(h_db_error_text('cscart', "HARNESS_SQL_DETAIL Table 'hx_storage_data' is full", 1114));
        }
        $H['created_held'][] = $H['held'];
    }
    if ($H['refusal_fails'] === 'write' && strpos($key, H_REFUSAL_KEY) === 0) {
        throw new \Tygh\Exceptions\DatabaseException(h_db_error_text('cscart', "HARNESS_SQL_DETAIL Table 'hx_storage_data' is full", 1114));
    }
    $H['storage'][$key] = $H['storage_read'][$key] = $data;
}

/** The amounts saved for the payments: payment id => [amount, order total, order], or the text saved. */
function h_created($storage)
{
    $created = array();
    foreach ($storage as $key => $data) {
        if (strpos($key, H_CREATED_KEY) === 0) {
            $record = json_decode($data, true);
            $created[substr($key, strlen(H_CREATED_KEY))] = isset($record['amount'], $record['total'], $record['order'])
                ? array($record['amount'], $record['total'], $record['order']) : $data;
        }
    }
    return $created;
}

function h_refusal_age($storage)
{
    $refusals = h_other_terminal_refusals();
    $key = H_REFUSAL_KEY . md5($refusals['cscart']);
    return isset($storage[$key]) ? time() - (int)$storage[$key] : null;
}

/**
 * The CS-Cart database connection of the payment start: the payment saved for the order. Scenarios db_error
 * down and persistent: the outage begins here.
 */
class H_CsDb
{
    public function query($sql)
    {
        $args = func_get_args();
        h_outage();
        h_outage_begins();
        $H = &$GLOBALS['H'];
        if ($H['db_error'] === 'exception') {
            // As CS-Cart's database connection throws it: the error text, its code and the SQL statement.
            $H['db_error'] = null;
            throw new \Tygh\Exceptions\DatabaseException(h_db_error_text('cscart', "HARNESS_SQL_DETAIL Duplicate entry '5' for key 'order_payment'", 1062));
        }
        if ($H['db_error'] === 'plain') {
            $H['db_error'] = null;
            throw new Exception(h_db_error_text('plain', "HARNESS_SQL_DETAIL Duplicate entry '5' for key 'order_payment'", 1062));
        }
        if (strpos($sql, 'INSERT INTO ?:mia_pos_payments') !== false && (int)$args[1] === $H['order']) {
            $H['payments'][] = $args[2];
            $H['saved_tokens'][] = $args[3];
        }
    }
}
\Tygh\Tygh::$app['db'] = new H_CsDb();

function fn_get_notification_rules($a) { return array(); }
/**
 * CS-Cart's conversion between two of the shop's currencies, with its formula: the price divided by the ratio of
 * the rates of the target and the source currency, rounded to the decimals of the target currency (2 by default).
 */
function fn_format_price_by_currency($price, $currency_from = CART_PRIMARY_CURRENCY, $currency_to = CART_SECONDARY_CURRENCY)
{
    $currencies = \Tygh\Registry::get('currencies');
    $price = $price / ($currencies[$currency_to]['coefficient'] / $currencies[$currency_from]['coefficient']);
    return round($price, isset($currencies[$currency_to]['decimals']) ? $currencies[$currency_to]['decimals'] : 2);
}
// [carts, search parameters], as CS-Cart returns them; the buyers whose cart is read are recorded.
function fn_get_carts($p)
{
    h_outage();
    $GLOBALS['H']['cart_users'][] = isset($p['user_id']) ? $p['user_id'] : null;
    return array(array(array('user_id' => isset($p['user_id']) ? $p['user_id'] : 2)), array());
}
function fn_update_order($cart, $order_id) { h_outage(); $GLOBALS['H']['rebuilds']++; }
function fn_get_cart_products($u, $p) { return array(); }
function fn_extract_cart_content(&$cart, $u) {}
function fn_clear_cart(&$cart) {}
function fn_save_cart_content(&$cart, $u) {}
// Scenario 'log_fails': the database log fails for every entry (or every entry after the first ones), as the
// database connection throws.
function fn_log_event($t, $a, $d)
{
    h_outage();
    $H = &$GLOBALS['H'];
    if ($H['log_fails'] !== null && ++$H['log_writes'] > $H['log_fails']) {
        throw new \Tygh\Exceptions\DatabaseException(h_db_error_text('cscart', "HARNESS_LOG_DETAIL Table 'hx_logs' is full", 1114));
    }
    $H['log'][] = $d['data'];
}
// Statuses that take the goods from stock, as CS-Cart counts paid ones: the pending status 'O' is one of them.
function fn_get_order_paid_statuses() { return array('O', 'P', 'C', 'B', 'A'); }
// An installed language value comes back marked; a value the shop does not have comes back as CS-Cart shows it.
// CS-Cart reads the values from the database.
function __($k, $p = array()) { h_outage(); if ($p) { $GLOBALS['H']['lang_params'][] = $p; } return !empty($GLOBALS['H_LANG_MISSING']) && strpos($k, 'mia_pos.') === 0 ? '_' . $k : 'L:' . $k; }
// The state: '' (CS-Cart takes a notice away after some seconds), K (it stays until the buyer closes it).
function fn_set_notification($type, $title, $message, $state = '')
{
    $GLOBALS['H']['notify'][] = $message;
    $GLOBALS['H']['notify_types'][] = $type;
    $GLOBALS['H']['notify_states'][] = $state;
}
function fn_redirect($u) { $GLOBALS['H']['redirect'] = $u; }
function fn_url($u, $a = '') { return $u; }

/** Whether the paying payment was recorded before the order took the completed status (null: it did not). */
function h_marker_first($H)
{
    $marked = '';
    foreach ($H['events'] as $event) {
        if ($event[0] === 'marker') {
            $marked = $event[1];
        } elseif ($event[1] === 'P') {
            return $marked !== '' && $marked === $H['marker'];
        }
    }
    return null;
}

function h_finish()
{
    if ($GLOBALS['isSign'] || $GLOBALS['isContract']) {
        return;
    }
    $body = ob_get_contents();
    $err = error_get_last();
    $H = $GLOBALS['H'];
    register_shutdown_function(function () { @unlink($GLOBALS['H_ERRLOG']); });
    $neutral = array_search($H['status'], $GLOBALS['H_STATUS'], true);
    $page = null;
    if ($H['redirect'] !== null) {
        $page = strpos($H['redirect'], 'checkout.complete') === 0 ? 'success' : ($H['redirect'] === 'checkout.checkout' ? 'checkout' : $H['redirect']);
    }
    $notice = $H['notify'] ? preg_replace('/^(L:)?mia_pos\./', '', end($H['notify'])) : null;
    $cache = isset($H['storage'][$GLOBALS['H_KEY_STORAGE']]) ? json_decode($H['storage'][$GLOBALS['H_KEY_STORAGE']], true) : null;
    $cacheKey = null;
    if (is_array($cache) && isset($cache['key'])) {
        $right = h_keys();
        $cacheKey = $cache['key'] === $right['pub_b64'] ? 'right' : 'other';
    }
    file_put_contents($GLOBALS['outFile'], json_encode(array(
        'code' => http_response_code() === false ? 200 : http_response_code(), // unset = 200 on a real server
        'body' => $body,
        'status' => $neutral,
        'api_calls' => $H['api_calls'],
        'status_changes' => $H['status_changes'],
        'notes' => implode(' | ', $H['log']),
        'stored' => $H['payments'] ? end($H['payments']) : '',
        'marker' => $H['marker'],
        'marker_first' => h_marker_first($H),
        'new_rows' => null,
        'page' => $page,
        'redirect_url' => $H['redirect'],
        'error_key' => $notice,
        'logs' => $H['log'],
        'create_calls' => $H['create_calls'],
        'key_calls' => $H['key_calls'],
        'locks' => $H['locks'],
        'held' => $H['held'],
        'lock_names' => $H['lock_names'],
        'staff_notes' => $H['details'],
        'customer_notes' => array(),
        'notify_types' => isset($H['notify_types']) ? $H['notify_types'] : array(),
        'notify_states' => isset($H['notify_states']) ? $H['notify_states'] : array(),
        'cache' => $cacheKey,
        'errlog' => (string)@file_get_contents($GLOBALS['H_ERRLOG']),
        'key_failed' => isset($H['storage'][$GLOBALS['H_KEY_STORAGE'] . '_failed_at']),
        'recorded' => in_array(H_P_NEW, $H['payments'], true),
        'notify' => $H['notify'],
        'lang_params' => $H['lang_params'],
        'cart_users' => $H['cart_users'],
        'rebuilds' => $H['rebuilds'],
        'method_loads' => $H['method_loads'],
        'start_token' => isset($H['start_token']) ? $H['start_token'] : '',
        'create_payloads' => $H['create_payloads'],
        'saved_tokens' => $H['saved_tokens'],
        'created' => h_created($H['storage']),
        // Seconds since the last logged refusal of a callback of another terminal, as the storage keeps it.
        'refusal_age' => h_refusal_age($H['storage']),
        'created_held' => $H['created_held'],
        'error' => $err && in_array($err['type'], array(E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR), true) ? $err['message'] : null,
    )));
}
register_shutdown_function('h_finish');

define('AREA', 'C');
if ($isPay) {
    // Payment start: the script runs processPaymentRequest($order_info, $processor_data) on include.
    $order_info = fn_get_order_info($GLOBALS['H']['order']) + array('firstname' => 'A', 'lastname' => 'B', 'phone' => '+37369000000', 'email' => 'a@example.invalid');
    $processor_data = array('processor_params' => h_params($GLOBALS['H']['secret']) + array('language' => 'ro', 'payment_type' => 'qr', 'direct_redirect' => 'N'));
} else {
    define('PAYMENT_NOTIFICATION', true);
}
if ($isRedirect) {
    $_REQUEST = $query;
    $mode = $state['url']; // the script's entry code runs processRedirectUrl
} else {
    $mode = 'harness'; // no branch of the script runs on include
}
set_include_path(__DIR__ . '/stubs');
ob_start();
require $pluginDir . '/app/addons/mia_pos/payments/mia_pos.php';
if ($isSign) {
    $out = array();
    foreach (h_sign_vectors() as $name => $result) {
        $out[$name] = formSignStringByResult($result, 5);
    }
    file_put_contents($outFile, json_encode($out));
    exit(0);
}
if ($isContract) {
    // For each body, read as processCallback() reads it up to the signature check: the string the add-on
    // verifies (null when it refuses the result first) and whether the signature verifies.
    $sdk = MiaPosSdk::getInstance('https://ecomm.invalid', 'm1', 's1');
    $out = array();
    foreach (h_contract_bodies() as $name => $raw) {
        $data = json_decode($raw, true);
        $string = null;
        $verified = false;
        if (is_array($data) && isset($data['result'], $data['signature']) && is_array($data['result']) && is_string($data['signature'])) {
            try {
                $string = formSignStringByResult($data['result']);
                $verified = miaVerifySignature($sdk, 'https://ecomm.invalid', $string, $data['signature']);
            } catch (InvalidArgumentException $e) {
                $string = null;
            }
        }
        $out[$name] = array('string' => $string, 'verified' => $verified, 'key_calls' => $GLOBALS['H']['key_calls']);
    }
    file_put_contents($outFile, json_encode($out));
    exit(0);
}
if (!$isRedirect && !$isPay) {
    processCallback($body);
}
