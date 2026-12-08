<?php
/**
 * lcFileLoggerNG writes its buffered (web request) logs on PHP 8. flushLogs() wrote each file in chunks of
 * ini_get('log_errors_max_len'), a setting removed in PHP 8.1: the chunk size was 0 and nothing was written.
 * The first log file was also registered under a null key (null as an array offset is deprecated in 8.5).
 */

class lcTestLoggerFlushConfig implements ArrayAccess
{
    public $log_dir;

    #[\ReturnTypeWillChange]
    public function offsetExists($offset)
    {
        return false;
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return null;
    }

    #[\ReturnTypeWillChange]
    public function offsetSet($offset, $value)
    {
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset($offset)
    {
    }

    public function getLogDir()
    {
        return $this->log_dir;
    }
}

$errors = [];
set_error_handler(function ($no, $message, $file, $line) use (&$errors) {
    $errors[] = $message . ' in ' . basename($file) . ':' . $line;
    return true;
});

$log_dir = sys_get_temp_dir() . DS . 'lc_logger_flush_' . getmypid();
if (!is_dir($log_dir)) {
    mkdir($log_dir, 0777, true);
}

$config = new lcTestLoggerFlushConfig();
$config->log_dir = $log_dir;

$logger = (new ReflectionClass('lcFileLoggerNG'))->newInstanceWithoutConstructor();

foreach (['configuration' => $config, 'is_logging' => true] as $name => $value) {
    $p = new ReflectionProperty('lcFileLoggerNG', $name);
    if (PHP_VERSION_ID < 80100) {
        $p->setAccessible(true);
    }
    $p->setValue($logger, $value);
}

// the setup of logger.log_files: {app.log: info, error.log: err}
$setup = new ReflectionMethod('lcFileLoggerNG', 'setupLogFile');
if (PHP_VERSION_ID < 80100) {
    $setup->setAccessible(true);
}
$setup->invoke($logger, 'generic', 'app.log', 'info');
$setup->invoke($logger, 'generic', 'error.log', 'err');

// buffered, as in a web request
$logger->info('an info line');
$logger->err('an error line');
$logger->flushLogs();

$read = function ($name) use ($log_dir) {
    return is_file($log_dir . DS . $name) ? (string)file_get_contents($log_dir . DS . $name) : '';
};
$app = $read('app.log');
$error = $read('error.log');

lc_assert_true('buffered logs: the info line is written to the first log file', strpos($app, 'an info line') !== false);
lc_assert_true('buffered logs: the error line is written to the first log file', strpos($app, 'an error line') !== false);
lc_assert_true('buffered logs: the error line is written to the second log file', strpos($error, 'an error line') !== false);
lc_assert_true('buffered logs: the info line is not in the second log file', strpos($error, 'an info line') === false);

// a buffer longer than PHP 7.4's default log_errors_max_len (1024) is written whole
$long = str_repeat('x', 3000);
$logger->info($long);
$logger->flushLogs();
$app2 = $read('app.log');
lc_assert_true('buffered logs: a 3000-byte line is written whole', strpos($app2, $long . "\r\n") !== false);

// PHP 7: log_errors_max_len=0 still writes nothing, as before (behaviour unchanged there)
if (PHP_VERSION_ID < 80000) {
    $saved_max_len = ini_get('log_errors_max_len');
    ini_set('log_errors_max_len', '0');
    $before = $read('app.log');
    $logger->info('a line with log_errors_max_len=0');
    $logger->flushLogs();
    lc_assert_same('PHP 7, log_errors_max_len=0: nothing written, as before', $before, $read('app.log'));
    ini_set('log_errors_max_len', $saved_max_len);
}

restore_error_handler();

foreach (['app.log', 'error.log'] as $name) {
    if (is_file($log_dir . DS . $name)) {
        unlink($log_dir . DS . $name);
    }
}
rmdir($log_dir);

lc_assert_same('logger: no deprecation or warning', [], $errors);
