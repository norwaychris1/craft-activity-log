<?php
// Finds Composer's autoloader: ACTIVITYLOG_AUTOLOAD, then this plugin's own vendor, then a Craft project above it.
$candidates = array_filter([
    getenv('ACTIVITYLOG_AUTOLOAD') ?: null,
    __DIR__ . '/../vendor/autoload.php',
    __DIR__ . '/../../../vendor/autoload.php',
]);
foreach ($candidates as $file) {
    if (is_file($file)) {
        require $file;
        require_once dirname($file) . '/yiisoft/yii2/Yii.php';
        spl_autoload_register(function ($class) {
            $prefix = 'urgesta\\activitylog\\';
            if (strpos($class, $prefix) === 0) {
                $path = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                if (is_file($path)) {
                    require $path;
                }
            }
        });
        require_once __DIR__ . '/unit/TestSupport.php';
        return;
    }
}
fwrite(STDERR, "No Composer autoloader found. Set ACTIVITYLOG_AUTOLOAD to a vendor/autoload.php that has yiisoft/yii2.\n");
exit(1);
