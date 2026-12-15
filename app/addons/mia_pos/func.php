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
 * one it has. The API address and the key are saved together: a new address needs its key and must start with
 * https://, otherwise both stay as they were and the administrator is told why. A key is not taken over from or for
 * another processor.
 *
 * @param array $payment_data The sent data of the payment method.
 * @param int   $payment_id   The payment method, 0 for a new one.
 *
 * @return void
 */
function fn_mia_pos_update_payment_pre(&$payment_data, $payment_id)
{
    if (!isset($payment_data['processor_params']) || !is_array($payment_data['processor_params'])) {
        return;
    }
    $saved = empty($payment_id) ? [] : fn_get_processor_data($payment_id);
    $is_saved = isset($saved['processor_id'], $saved['processor_script']) && $saved['processor_script'] === 'mia_pos.php'
        && (!isset($payment_data['processor_id']) || (int)$payment_data['processor_id'] === (int)$saved['processor_id']);
    if (!$is_saved && !fn_mia_pos_is_processor(isset($payment_data['processor_id']) ? $payment_data['processor_id'] : 0)) {
        return;
    }

    $saved_address = $is_saved && isset($saved['processor_params']['base_url']) ? $saved['processor_params']['base_url'] : '';
    $saved_key = $is_saved && isset($saved['processor_params']['secret_key']) ? $saved['processor_params']['secret_key'] : '';
    $sent = $payment_data['processor_params'];
    $address = isset($sent['base_url']) ? $sent['base_url'] : $saved_address; // one that is not sent is not changed
    $address = is_string($address) ? trim($address) : '';
    $has_key = isset($sent['secret_key']) && is_string($sent['secret_key']) && trim($sent['secret_key']) !== '';
    $is_new_address = !$is_saved || fn_mia_pos_normalize_address($address) !== fn_mia_pos_normalize_address($saved_address);

    $error = '';
    if ($is_new_address && !preg_match('~^https://[^\s/?#@:][^\s/?#]*([/?#]\S*)?$~iD', $address)) {
        $error = 'mia_pos.error_base_url_https';
    } elseif ($is_new_address && !$has_key && $saved_key !== '') {
        $error = 'mia_pos.error_secret_key_address';
    }
    if ($error !== '') {
        $payment_data['processor_params']['base_url'] = $saved_address;
        $payment_data['processor_params']['secret_key'] = $saved_key;
        fn_set_notification('W', __('warning'), fn_mia_pos_settings_text($error), 'K');
        return;
    }
    $payment_data['processor_params']['base_url'] = $address;
    if (!$has_key && $saved_key !== '') {
        $payment_data['processor_params']['secret_key'] = $saved_key;
    }
}

/**
 * Whether a payment processor of the shop is MIA POS.
 *
 * @param int|string $processor_id The payment processor.
 *
 * @return bool
 */
function fn_mia_pos_is_processor($processor_id)
{
    /** @var \Tygh\Database\Connection $db */
    $db = Tygh::$app['db'];

    return $db->getField('SELECT processor_script FROM ?:payment_processors WHERE processor_id = ?i', $processor_id) === 'mia_pos.php';
}

/**
 * The form in which two API addresses are compared: without spaces around, slashes at the end and the default port,
 * the scheme and the host in small letters. Any other difference makes another address.
 *
 * @param mixed $address The API address.
 *
 * @return string
 */
function fn_mia_pos_normalize_address($address)
{
    $address = is_string($address) ? rtrim(trim($address), '/') : '';
    if (!preg_match('~^(https?)://([^/?#]+)(.*)$~isD', $address, $parts)) {
        return $address;
    }
    $scheme = strtolower($parts[1]);
    $host = preg_replace($scheme === 'https' ? '/:443$/D' : '/:80$/D', '', strtolower($parts[2]));

    return $scheme . '://' . $host . $parts[3];
}

/**
 * A message of the settings in the administrator's language. A shop updated by copying the files does not have these
 * texts: CS-Cart returns the name with an underscore for them, and the message is in English.
 *
 * @param string $name The language variable.
 *
 * @return string
 */
function fn_mia_pos_settings_text($name)
{
    $english = [
        'mia_pos.error_base_url_https'     => 'The API address and the secret key were not saved: the address must start with https://.',
        'mia_pos.error_secret_key_address' => 'The API address was not changed: enter the secret key for the new address together with it.',
    ];
    $text = __($name);

    return $text === '_' . $name ? $english[$name] : $text;
}
