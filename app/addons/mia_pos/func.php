<?php

if (!defined('AREA')) {
    die('Access denied');
}

/**
 * Installs MIA POS payment processor
 *
 * @return void
 */
function fn_mia_pos_install()
{
    /** @var \Tygh\Database\Connection $db */
    $db = Tygh::$app['db'];

    if ($db->getField('SELECT processor_id FROM ?:payment_processors WHERE processor_script = ?s', 'mia_pos.php')) {
        return;
    }

    $db->query(
        'INSERT INTO ?:payment_processors ?e',
        [
            'processor'          => 'MIA POS',
            'processor_script'   => 'mia_pos.php',
            'processor_template' => 'views/orders/components/payments/cc_outside.tpl',
            'admin_template'     => 'mia_pos.tpl',
            'callback'           => 'N',
            'type'               => 'P',
            'addon'              => 'mia_pos',
        ]
    );
}

/**
 * Disables MIA POS payment methods when the module is removed
 *
 * @return void
 */
function fn_mia_pos_uninstall()
{
    /** @var \Tygh\Database\Connection $db */
    $db = Tygh::$app['db'];

    $processor_id = $db->getField(
        'SELECT processor_id FROM ?:payment_processors WHERE processor_script = ?s',
        'mia_pos.php'
    );

    if (!$processor_id) {
        return;
    }

    $db->query('DELETE FROM ?:payment_processors WHERE processor_id = ?i', $processor_id);

    $db->query(
        'UPDATE ?:payments SET ?u WHERE processor_id = ?i',
        [
            'processor_id'     => 0,
            'processor_params' => '',
            'status'           => 'D',
        ],
        $processor_id
    );

    $db->query("DELETE FROM ?:language_values WHERE name LIKE '%mia_pos.%'");

    $db->query('DROP TABLE IF EXISTS ?:mia_pos_payments');

    // Everything the payment script keeps in the shop's storage: the amounts saved for the payments
    // (miaSaveCreatedAmount()), the MIA POS public key and the times of the logged refusals.
    $db->query("DELETE FROM ?:storage_data WHERE data_key LIKE 'mia\\_pos\\_%'");
}

/**
 * Hook update_payment_pre, before CS-Cart saves a payment method. The settings page does not contain the saved
 * secret key, and the settings are replaced as a whole: a MIA POS payment method sent with an empty key keeps the
 * one it has. A key is not taken over from or for another processor.
 *
 * @param array $payment_data The sent data of the payment method.
 * @param int   $payment_id   The payment method, 0 for a new one.
 *
 * @return void
 */
function fn_mia_pos_update_payment_pre(&$payment_data, $payment_id)
{
    if (empty($payment_id) || !isset($payment_data['processor_params']) || !is_array($payment_data['processor_params'])) {
        return;
    }
    $key = isset($payment_data['processor_params']['secret_key']) ? $payment_data['processor_params']['secret_key'] : '';
    if (is_string($key) && trim($key) !== '') {
        return;
    }
    $saved = fn_get_processor_data($payment_id);
    if (!isset($saved['processor_script'], $saved['processor_params']['secret_key']) || $saved['processor_script'] !== 'mia_pos.php'
        || $saved['processor_params']['secret_key'] === '') {
        return;
    }
    if (isset($payment_data['processor_id']) && (int)$payment_data['processor_id'] !== (int)$saved['processor_id']) {
        return;
    }
    $payment_data['processor_params']['secret_key'] = $saved['processor_params']['secret_key'];
}
