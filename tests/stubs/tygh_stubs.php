<?php
// Minimal CS-Cart classes the payment script references. Classes that CS-Cart 4.7.2, the oldest supported version,
// may not have (NotificationSeverity and ObjectStatuses of Tygh\Enum) are left out: the add-on must not need them.
namespace Tygh\Exceptions {
    class AException extends \Exception
    {
    }

    /** As CS-Cart throws it: the database error, its code and the SQL query in the message. */
    class DatabaseException extends AException
    {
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
            // The shop's currencies (code => data), as CS-Cart keeps them: the scenario's table.
            if ($key === 'currencies') {
                return isset($GLOBALS['H']['currencies']) ? $GLOBALS['H']['currencies'] : null;
            }
            $config = array('config.db_name' => 'harness_db', 'config.table_prefix' => 'hx_');
            return isset($config[$key]) ? $config[$key] : null;
        }
    }
}
