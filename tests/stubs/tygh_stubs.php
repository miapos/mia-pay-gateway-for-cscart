<?php
// Minimal CS-Cart classes the payment script references.
namespace Tygh\Enum {
    class NotificationSeverity
    {
        const ERROR = 'E';
        const NOTICE = 'N';
    }
}

namespace Tygh {
    class Tygh
    {
        public static $app = array();
    }

    class Registry
    {
        public static function get($key)
        {
            $config = array('config.db_name' => 'harness_db', 'config.table_prefix' => 'hx_');
            return isset($config[$key]) ? $config[$key] : null;
        }
    }
}
