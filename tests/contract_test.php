<?php
// The add-on against the test data of the MIA POS signature guide (h_doc_vector()): for the published callback it
// verifies exactly the string the guide gives and the signature is valid with the guide's key; with any one
// character of the result changed (h_contract_bodies()) the signature is not accepted, and the key is never
// fetched again. Usage: php contract_test.php <cscart> <module tree>
require __DIR__ . '/common.php';

$plugin = $argv[1];
$out = tempnam(sys_get_temp_dir(), 'hcontract');
$cmd = sprintf('php %s %s __contract__ %s 2>&1', escapeshellarg(__DIR__ . '/' . $plugin . '_case.php'), escapeshellarg($argv[2]), escapeshellarg($out));
$stdout = trim((string)shell_exec($cmd));
$got = json_decode((string)file_get_contents($out), true);
unlink($out);
$vector = h_doc_vector();
$bodies = h_contract_bodies();
$pass = 0;
$fail = 0;
foreach ($bodies as $name => $raw) {
    $have = is_array($got) && isset($got[$name]) ? $got[$name] : null;
    $ok = is_array($have) && $have['key_calls'] === 0
        && ($name === 'published' ? $have['string'] === $vector['string'] && $have['verified'] === true : $have['verified'] === false);
    $ok ? $pass++ : $fail++;
    if (!$ok || $name === 'published') {
        printf("%-4s contract %-20s %s\n", $ok ? 'PASS' : 'FAIL', $name, $ok ? '' : json_encode($have) . ' ' . $stdout);
    }
}
printf("%s contract with the guide's test data on PHP %s: %d passed, %d failed (%d changed bodies refused)\n",
    $plugin, PHP_VERSION, $pass, $fail, $pass - 1);
exit($fail > 0 || $pass !== count($bodies) ? 1 : 0);
