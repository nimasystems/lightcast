<?php
/**
 * lcApp::logFatalError(): fatal errors (which bypass the error handler) reach the application log;
 * other error types are ignored. lcConsoleRequest::isSecure() exists (it was missing: calling it from
 * shared URL-building code was a fatal error).
 */

class lcTestCapturingLogger
{
    public $lines = [];

    public function emerg($message)
    {
        $this->lines[] = $message;
    }
}

$app = (new ReflectionClass('lcApp'))->newInstanceWithoutConstructor();
$logger = new lcTestCapturingLogger();
$prop = new ReflectionProperty('lcApp', 'logger');
if (PHP_VERSION_ID < 80100) {
    $prop->setAccessible(true);
}
$prop->setValue($app, $logger);

lc_assert_same('no error: nothing logged', false, $app->logFatalError(null));
lc_assert_same('a warning: not a fatal', false, $app->logFatalError(['type' => E_WARNING, 'message' => 'w', 'file' => 'f', 'line' => 1]));
lc_assert_same('a fatal: logged', true, $app->logFatalError(['type' => E_COMPILE_ERROR, 'message' => 'Cannot declare class X',
    'file' => '/app/x.php', 'line' => 7]));
lc_assert_same('the log line', ['PHP fatal error (64): Cannot declare class X in /app/x.php:7'], $logger->lines);

$console = (new ReflectionClass('lcConsoleRequest'))->newInstanceWithoutConstructor();
lc_assert_same('lcConsoleRequest::isSecure() without configuration', false, $console->isSecure());
