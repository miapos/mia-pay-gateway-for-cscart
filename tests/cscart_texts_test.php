<?php
// The texts of the CS-Cart add-on (app/addons/mia_pos/database/data.sql, added to the shop at installation): every
// text exists in English, Romanian and Russian, every text the add-on asks for exists, and miaText() of the payment
// script, which shops updated by copying the files depend on: a text the shop does not have comes from the script.
// Usage: php cscart_texts_test.php <add-on tree> [language: prints what miaText() returns in it, as JSON]
$addon = $argv[1] . '/app/addons/mia_pos';

/** The standard texts of versions 1.0.1-1.0.4 that 1.0.5 replaces. */
$previous = array(
    'en' => 'Your payment is being processed. The order status will be updated shortly.',
    'ro' => 'Plata dvs. este în curs de procesare. Statusul comenzii va fi actualizat în curând.',
    'ru' => 'Ваш платёж обрабатывается. Статус заказа скоро обновится.',
);

if (isset($argv[2])) {
    require __DIR__ . '/stubs/tygh_stubs.php';
    define('AREA', 'C');
    define('CART_LANGUAGE', $argv[2]);
    define('PAYMENT_NOTIFICATION', true);
    $mode = 'harness'; // no branch of the script runs on include
    $shop = array();
    // A text the shop does not have comes back as CS-Cart shows it.
    function __($key) { return isset($GLOBALS['shop'][$key]) ? $GLOBALS['shop'][$key] : '_' . $key; }
    set_include_path(__DIR__ . '/stubs');
    require $addon . '/payments/mia_pos.php';
    $processing = 'mia_pos.text_payment_processing';
    $out = array('missing' => array(), 'previous' => array());
    foreach (json_decode(stream_get_contents(STDIN), true) as $key) {
        $out['missing'][$key] = miaText($key);
    }
    foreach ($previous as $language => $text) {
        $shop = array($processing => $text);
        $out['previous'][$language] = miaText($processing);
    }
    $shop = array($processing => 'Own text', 'mia_pos.text_order_processed' => $previous['en']);
    $out['own'] = array(miaText($processing), miaText('mia_pos.text_order_processed'));
    echo json_encode($out);
    exit(0);
}

$pass = 0;
$fail = 0;
function t_report($ok, $text, $got = null)
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    printf("%-4s texts: %s%s\n", $ok ? 'PASS' : 'FAIL', $text, $ok ? '' : ' got ' . json_encode($got, JSON_UNESCAPED_UNICODE));
}

$texts = array('en' => array(), 'ro' => array(), 'ru' => array());
preg_match_all("/\\('([a-z]{2})', '(mia_pos\\.[a-z_]+)', '((?:[^'\\\\]|\\\\.)*)'\\)/u", (string)file_get_contents($addon . '/database/data.sql'), $rows, PREG_SET_ORDER);
foreach ($rows as $row) {
    $texts[$row[1]][$row[2]] = stripslashes($row[3]);
}
foreach ($texts as $language => $values) {
    $bad = array_merge(array_keys(array_diff_key($texts['en'], $values) + array_diff_key($values, $texts['en'])),
        array_keys(array_filter($values, function ($text) { return trim($text) === ''; })));
    t_report($values && !$bad, "$language has the texts of en", $bad);
}

// Where the add-on names its texts: [file, pattern].
$uses = array(
    array($addon . '/payments/mia_pos.php', "/'(mia_pos\\.(?!php')[a-z_]+)'/"),
    array($addon . '/func.php', "/'(mia_pos\\.(?!php'|tpl')[a-z_]+)'/"),
    array($argv[1] . '/design/backend/templates/addons/mia_pos/views/payments/components/cc_processors/mia_pos.tpl', '/__\\("(mia_pos\\.[a-z_]+)"\\)/'),
);
foreach ($uses as $use) {
    preg_match_all($use[1], (string)file_get_contents($use[0]), $m);
    $unknown = array_diff(array_unique($m[1]), array_keys($texts['en']));
    t_report($m[1] && !$unknown, 'every text of ' . basename($use[0]) . ' exists', array_values($unknown));
}
$template = (string)file_get_contents($uses[2][0]);
t_report(isset($texts['en']['mia_pos.secret_key_saved']) && strpos($template, '"' . $texts['en']['mia_pos.secret_key_saved'] . '"') !== false,
    'the settings page has the English text about the saved key for a shop without it');

$processing = 'mia_pos.text_payment_processing';
foreach (array('en' => 'do not pay again', 'ro' => 'nu plătiți din nou', 'ru' => 'не платите повторно') as $language => $phrase) {
    t_report(strpos($texts[$language][$processing], $phrase) !== false, "$language $processing: $phrase", $texts[$language][$processing]);
}

// Texts of the payment script in the buyer's language, and the ones only in English (older than 1.0.5).
$translated = array($processing, 'mia_pos.text_order_processed');
$english = array('mia_pos.error_order_busy', 'mia_pos.error_payment_start', 'mia_pos.error_no_order', 'mia_pos.error_payment_verification', 'mia_pos.payment_failed');
foreach (array('en' => 'en', 'ro' => 'ro', 'ru' => 'ru', 'RO' => 'ro', 'de' => 'en') as $language => $source) {
    $process = proc_open(sprintf('php %s %s %s', escapeshellarg(__FILE__), escapeshellarg($argv[1]), escapeshellarg($language)), array(array('pipe', 'r'), array('pipe', 'w')), $pipes);
    fwrite($pipes[0], json_encode(array_merge($translated, $english)));
    fclose($pipes[0]);
    $out = json_decode(stream_get_contents($pipes[1]), true);
    proc_close($process);
    $expected = array();
    foreach ($translated as $key) {
        $expected[$key] = isset($texts[$source][$key]) ? $texts[$source][$key] : null;
    }
    foreach ($english as $key) {
        $expected[$key] = $texts['en'][$key];
    }
    t_report($out['missing'] === $expected, "$language: a text the shop does not have comes from the script", $out['missing']);
    t_report($out['previous'] === array_fill_keys(array('en', 'ro', 'ru'), $expected[$processing]), "$language: the standard text of an earlier version is replaced", $out['previous']);
    t_report($out['own'] === array('Own text', $previous['en']), "$language: a text the shop changed is kept", $out['own']);
}

printf("texts on PHP %s: %d passed, %d failed\n", PHP_VERSION, $pass, $fail);
exit($fail ? 1 : 0);
