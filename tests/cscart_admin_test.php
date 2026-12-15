<?php
// The settings of the CS-Cart payment method: the settings page (the template) does not contain the saved secret
// key, and saving the method with an empty key field keeps it (the hook update_payment_pre, run here as CS-Cart's
// fn_update_payment() runs it: with the sent data, before they replace the saved settings). Also the CS-Cart
// versions the add-on is for: it names no enum class of the core, and addon.xml and the READMEs agree.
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
        a_report($got == $expected, "a key field $kind keeps the saved key ($with)", $got);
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
    a_report($got === $data, "saved as sent: $what", $got);
}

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
