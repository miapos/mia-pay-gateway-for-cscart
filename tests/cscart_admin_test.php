<?php
// The settings of the CS-Cart payment method: the settings page (the template) does not contain the saved secret
// key, and saving the method with an empty key field keeps it (the hook update_payment_pre, run here as CS-Cart's
// fn_update_payment() runs it: with the sent data, before they replace the saved settings). A changed API address is
// saved only with its secret key, and must start with https://. Also the CS-Cart versions the add-on is for: it names
// no enum class of the core, and addon.xml and the READMEs agree.
// Usage: php cscart_admin_test.php <add-on tree>
require __DIR__ . '/stubs/tygh_stubs.php';
class_alias('Tygh\Tygh', 'Tygh');
define('AREA', 'A');
define('A_SAVED_KEY', 'harness-saved-key');
define('A_TYPED_KEY', 'harness-typed-key');
define('A_MIA', 11); // processor ids
define('A_OTHER', 12);

$hooks = array();
function fn_register_hooks()
{
    $GLOBALS['hooks'] = array_merge($GLOBALS['hooks'], func_get_args());
}

/** The saved payment methods, payment id => [processor id, its script, settings], read as CS-Cart reads them. */
$methods = array();
function fn_get_processor_data($payment_id)
{
    if (!isset($GLOBALS['methods'][$payment_id])) {
        return false;
    }
    list($id, $script, $params) = $GLOBALS['methods'][$payment_id];
    return ($script === null ? array() : array('processor_id' => (string)$id, 'processor_script' => $script)) + array('processor_params' => $params);
}

/** The shop's payment processors, id => script, read from the database for a method that is not saved yet. */
class A_Db
{
    public function getField($query, $id)
    {
        $scripts = array(A_MIA => 'mia_pos.php', A_OTHER => 'other.php');
        return isset($scripts[(int)$id]) ? $scripts[(int)$id] : '';
    }
}
Tygh::$app['db'] = new A_Db();

/** The messages the administrator gets: [type, title, text, state]. */
$notices = array();
function fn_set_notification($type, $title, $message, $state = '')
{
    $GLOBALS['notices'][] = array($type, $title, $message, $state);
}

/** The shop's texts. One it does not have comes back as CS-Cart shows it. */
$shopTexts = array('warning' => 'Warning');
function __($key)
{
    return isset($GLOBALS['shopTexts'][$key]) ? $GLOBALS['shopTexts'][$key] : '_' . $key;
}

$pass = 0;
$fail = 0;
function a_report($ok, $text, $got = null)
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    printf("%-4s settings: %s%s\n", $ok ? 'PASS' : 'FAIL', $text, $ok ? '' : ' got ' . json_encode($got));
}

/** What CS-Cart saves for the payment method (0: a new one) when $data is sent: the hook has changed the data first. */
function a_save($data, $payment_id)
{
    $GLOBALS['notices'] = array();
    if (in_array('update_payment_pre', $GLOBALS['hooks'], true) && function_exists('fn_mia_pos_update_payment_pre')) {
        $rest = array('ro', null, '/certificates', array(), 'x', true);
        fn_mia_pos_update_payment_pre($data, $payment_id, $rest[0], $rest[1], $rest[2], $rest[3], $rest[4], $rest[5]);
    }
    return $data;
}

$addon = $argv[1] . '/app/addons/mia_pos';
require $addon . '/init.php';
require $addon . '/func.php';
a_report($hooks === array('update_payment_pre'), 'the hook is registered', $hooks);

// The settings as a version before 1.0.5 saved them.
$saved = array('merchant_id' => 'm1', 'secret_key' => A_SAVED_KEY, 'terminal_id' => 'T1', 'base_url' => 'https://ecomm.invalid',
    'payment_type' => 'qr', 'direct_redirect' => 'Y', 'language' => 'ro', 'pending_status_id' => 'O', 'completed_status_id' => 'P', 'failed_status_id' => 'F');
$methods = array(
    7 => array(A_MIA, 'mia_pos.php', $saved),
    8 => array(A_MIA, 'mia_pos.php', array('secret_key' => '') + $saved),
    9 => array(A_OTHER, 'other.php', array('secret_key' => 'harness-other-key')),
    10 => array(0, null, array()),
    11 => array(A_MIA, 'mia_pos.php', array('base_url' => 'http://ecomm.invalid') + $saved),
    12 => array(A_MIA, 'mia_pos.php', array('base_url' => '') + $saved),
    13 => array(A_MIA, 'mia_pos.php', array('base_url' => 'https://ecomm.invalid/api') + $saved),
);

// The key field empty, only spaces, not sent or not a text: the saved key stays, every other setting is as sent.
foreach (array('empty' => '', 'of spaces' => '  ', 'not sent' => null, 'not a text' => array('x')) as $kind => $key) {
    $sent = array('secret_key' => $key, 'terminal_id' => 'T2') + $saved;
    if ($key === null) {
        unset($sent['secret_key']);
    }
    foreach (array('the processor sent' => array('processor_id' => (string)A_MIA), 'no processor sent' => array()) as $with => $processor) {
        $data = $processor + array('payment' => 'MIA', 'processor_params' => $sent);
        $got = a_save($data, 7);
        $expected = array('processor_params' => array('terminal_id' => 'T2') + $saved) + $data;
        a_report($got == $expected && !$notices, "a key field $kind keeps the saved key ($with)", array($got, $notices));
    }
}

// Saved as sent: [what, sent data, payment id].
$asSent = array(
    array('a new key replaces the saved one', array('processor_id' => A_MIA, 'processor_params' => array('secret_key' => A_TYPED_KEY) + $saved), 7),
    array('a method without a saved key', array('processor_id' => A_MIA, 'processor_params' => array('secret_key' => '') + $saved), 8),
    array('a new method', array('processor_id' => A_MIA, 'processor_params' => array('secret_key' => '') + $saved), 0),
    array('a method that does not exist', array('processor_id' => A_MIA, 'processor_params' => array('secret_key' => '') + $saved), 99),
    array('a method of another processor', array('processor_id' => A_OTHER, 'processor_params' => array('secret_key' => '')), 9),
    array('a method of another processor changed to MIA POS', array('processor_id' => A_MIA, 'processor_params' => array('secret_key' => '') + $saved), 9),
    array('a method without a processor changed to MIA POS', array('processor_id' => A_MIA, 'processor_params' => array('secret_key' => '') + $saved), 10),
    array('a MIA POS method changed to another processor', array('processor_id' => A_OTHER, 'processor_params' => array('secret_key' => '')), 7),
    array('a MIA POS method changed to no processor', array('processor_id' => '', 'processor_params' => array('secret_key' => '')), 7),
    array('the settings tab was not opened', array('processor_id' => A_MIA, 'payment' => 'MIA'), 7),
);
foreach ($asSent as $case) {
    list($what, $data, $paymentId) = $case;
    $got = a_save($data, $paymentId);
    a_report($got === $data && !$notices, "saved as sent: $what", array($got, $notices));
}

// A changed API address is saved only with its secret key. [what, payment id, sent address, sent key, saved
// address, saved key, text of the message or null]; a key of null is not sent, every other setting is saved as sent.
preg_match_all("/\\('en', '(mia_pos\\.[a-z_]+)', '([^']*)'\\)/", (string)file_get_contents($addon . '/database/data.sql'), $rows);
$english = array_combine($rows[1], $rows[2]);
$askKey = 'mia_pos.error_secret_key_address';
$askHttps = 'mia_pos.error_base_url_https';
$api = 'https://ecomm.invalid';
$addresses = array();
foreach (array('another host' => 'https://other.invalid', 'a longer host' => 'https://ecomm.invalid.other.invalid',
    'another port' => 'https://ecomm.invalid:8443', 'another path' => 'https://ecomm.invalid/api') as $what => $address) {
    foreach (array('empty' => '', 'of spaces' => ' ', 'not sent' => null) as $kind => $key) {
        $addresses[] = array("$what, a key field $kind", 7, $address, $key, $api, A_SAVED_KEY, $askKey);
    }
    $addresses[] = array("$what and a key", 7, $address, A_TYPED_KEY, $address, A_TYPED_KEY, null);
}
foreach (array('a slash at the end' => 'https://ecomm.invalid/', 'capital letters' => 'HTTPS://Ecomm.Invalid', 'the default port' => 'https://ecomm.invalid:443') as $what => $address) {
    $addresses[] = array("the same address with $what", 7, $address, '', $address, A_SAVED_KEY, null);
}
$addresses[] = array('the same address with spaces around', 7, " $api ", '', $api, A_SAVED_KEY, null);
$addresses[] = array('a new address with spaces around and a key', 7, ' https://other.invalid ', A_TYPED_KEY, 'https://other.invalid', A_TYPED_KEY, null);
$addresses[] = array('a new address in capital letters and a key', 7, 'HTTPS://Other.Invalid', A_TYPED_KEY, 'HTTPS://Other.Invalid', A_TYPED_KEY, null);
$addresses[] = array('the path in other letters', 13, 'https://ecomm.invalid/API', '', 'https://ecomm.invalid/api', A_SAVED_KEY, $askKey);
$addresses[] = array('a saved key without an address', 12, $api, '', '', A_SAVED_KEY, $askKey);
$addresses[] = array('a saved key without an address, and a key', 12, $api, A_TYPED_KEY, $api, A_TYPED_KEY, null);
foreach (array('http' => 'http://ecomm.invalid', 'no scheme' => 'ecomm.invalid', 'no host' => 'https://', 'only a port' => 'https://:443', 'a space in it' => 'https://ecomm .invalid', 'no address' => '', 'not a text' => array('x')) as $what => $address) {
    $addresses[] = array("not https ($what), an empty key field", 7, $address, '', $api, A_SAVED_KEY, $askHttps);
    $addresses[] = array("not https ($what) and a key", 7, $address, A_TYPED_KEY, $api, A_SAVED_KEY, $askHttps);
    $addresses[] = array("a new method, not https ($what)", 0, $address, A_TYPED_KEY, '', '', $askHttps);
}
$addresses[] = array('not sent, an empty key field', 7, null, '', $api, A_SAVED_KEY, null);
$addresses[] = array('not sent, and a key', 7, null, A_TYPED_KEY, $api, A_TYPED_KEY, null);
$addresses[] = array('a new method, not sent', 0, null, A_TYPED_KEY, '', '', $askHttps);
$addresses[] = array('another processor changed to MIA POS, not https', 9, 'http://ecomm.invalid', A_TYPED_KEY, '', '', $askHttps);
$addresses[] = array('a new method', 0, $api, A_TYPED_KEY, $api, A_TYPED_KEY, null);
// A saved http address goes on working until it is changed.
$addresses[] = array('a saved http address not changed', 11, 'http://ecomm.invalid', '', 'http://ecomm.invalid', A_SAVED_KEY, null);
$addresses[] = array('a saved http address not changed, with its default port', 11, 'http://ecomm.invalid:80/', '', 'http://ecomm.invalid:80/', A_SAVED_KEY, null);
$addresses[] = array('a saved http address not changed, and a key', 11, 'http://ecomm.invalid', A_TYPED_KEY, 'http://ecomm.invalid', A_TYPED_KEY, null);
$addresses[] = array('a saved http address changed to https', 11, $api, '', 'http://ecomm.invalid', A_SAVED_KEY, $askKey);
$addresses[] = array('a saved http address changed to https, and a key', 11, $api, A_TYPED_KEY, $api, A_TYPED_KEY, null);
$addresses[] = array('a saved http address changed to another one', 11, 'http://other.invalid', A_TYPED_KEY, 'http://ecomm.invalid', A_SAVED_KEY, $askHttps);
foreach ($addresses as $case) {
    list($what, $paymentId, $address, $key, $savedAddress, $savedKey, $text) = $case;
    $sent = array('base_url' => $address, 'secret_key' => $key, 'terminal_id' => 'T2') + $saved;
    foreach (array('base_url' => $address, 'secret_key' => $key) as $field => $value) {
        if ($value === null) {
            unset($sent[$field]);
        }
    }
    $got = a_save(array('payment' => 'MIA', 'processor_id' => (string)A_MIA, 'processor_params' => $sent), $paymentId);
    $expected = array('payment' => 'MIA', 'processor_id' => (string)A_MIA, 'processor_params' => array('base_url' => $savedAddress, 'secret_key' => $savedKey) + $sent);
    // A warning that stays until it is closed, in English in a shop that does not have the text.
    $expectedNotices = $text === null ? array() : array(array('W', 'Warning', isset($english[$text]) ? $english[$text] : $text, 'K'));
    a_report($got == $expected && $notices === $expectedNotices, "API address: $what", array($got, $notices));
}
$shopTexts[$askKey] = 'Own text';
a_save(array('processor_id' => A_MIA, 'processor_params' => array('base_url' => 'https://other.invalid', 'secret_key' => '') + $saved), 7);
a_report(isset($notices[0][2]) && $notices[0][2] === 'Own text', "API address: the message is the shop's text", $notices);
$got = a_save($data = array('processor_id' => A_OTHER, 'processor_params' => array('base_url' => 'http://other.invalid', 'secret_key' => '')), 0);
a_report($got === $data && !$notices, 'API address: another processor is saved as sent', array($got, $notices));

// The template: the key is only tested for, never printed, and neither are the settings as a whole.
$template = (string)file_get_contents($argv[1] . '/design/backend/templates/addons/mia_pos/views/payments/components/cc_processors/mia_pos.tpl');
preg_match_all('/\{[^{}]*\$processor_params(?:\.secret_key|\[[^\]]*\]|(?![.\w]))[^{}]*\}/', $template, $uses);
a_report($uses[0] === array('{if $processor_params.secret_key}'), 'the page uses the saved key only to tell that there is one', $uses[0]);
preg_match('/<input name="payment_data\[processor_params\]\[secret_key\]"[^>]*>/', $template, $input);
a_report(isset($input[0]) && strpos($input[0], 'type="password"') !== false && strpos($input[0], 'value=""') !== false, 'the key field is an empty password field', $input);
// The text is read and printed inside that condition (the English text for a shop without it: cscart_texts_test.php).
a_report((bool)preg_match('/\{if \$processor_params\.secret_key\}\s*\{\$secret_key_saved = __\("mia_pos\.secret_key_saved"\)\}\s*\{if [^}]*\}[^}]*\}\s*\{\/if\}\s*\{\$secret_key_saved\}\s*\{\/if\}/', $template),
    'the page tells that a key is saved');
a_report(strpos($template, '{if $addons.mia_pos.status == "D"}') === 0, 'the page of a disabled add-on says so', strtok($template, "\n"));

// The supported CS-Cart versions: the classes of Tygh\Enum differ between them, so the add-on uses the values.
$named = array();
foreach (array('app', 'design') as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($argv[1] . '/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (preg_match('/Tygh\\\\+Enum|\|\s*enum\b|\b(?:NotificationSeverity|ObjectStatuses)::/', (string)file_get_contents($file->getPathname()))) {
            $named[] = $file->getFilename();
        }
    }
}
a_report($named === array(), 'no enum class of CS-Cart is needed', $named);
$scheme = simplexml_load_file($addon . '/addon.xml');
$oldest = (string)$scheme->compatibility->core_version->min;
foreach (array('README.md', 'README.ro.md', 'README.ru.md') as $readme) {
    preg_match('/CS-Cart[^*\n]*\*\*([\d.]+)\+\*\*/', (string)file_get_contents($argv[1] . '/' . $readme), $m);
    a_report(isset($m[1]) && $m[1] === $oldest, "$readme names the oldest CS-Cart version of addon.xml", array($m, $oldest));
}

printf("settings on PHP %s: %d passed, %d failed\n", PHP_VERSION, $pass, $fail);
exit($fail ? 1 : 0);
