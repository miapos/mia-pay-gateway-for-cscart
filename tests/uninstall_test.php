<?php
// Runs the add-on's uninstall function with a stubbed database connection: the records of the add-on (the
// amounts saved for the payments, for one) leave the shop's storage with it. Usage: php uninstall_test.php <add-on tree>
namespace {
    require __DIR__ . '/stubs/tygh_stubs.php';
    define('AREA', 'A');
    class_alias('Tygh\Tygh', 'Tygh');

    class H_UninstallDb
    {
        public $queries = array();
        public function getField($sql) { return 11; }
        public function query($sql) { $this->queries[] = $sql; }
    }

    $db = new H_UninstallDb();
    Tygh::$app['db'] = $db;
    require $argv[1] . '/app/addons/mia_pos/func.php';
    fn_mia_pos_uninstall();
    $ok = in_array("DELETE FROM ?:storage_data WHERE data_key LIKE 'mia\\_pos\\_%'", $db->queries, true);
    echo ($ok ? 'PASS' : 'FAIL') . " uninstall: the saved amounts and the other records in the shop's storage are deleted\n";
    echo 'uninstall on PHP ' . PHP_VERSION . ': ' . ($ok ? '1 passed, 0 failed' : '0 passed, 1 failed') . "\n";
    exit($ok ? 0 : 1);
}
