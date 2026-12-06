<?php
/**
 * lcErrorHandler::handlePHPError() ignores errors silenced with @, on PHP 8 too: there, @ no longer sets
 * error_reporting() to 0 but masks it to the fatal error types, so every @-silenced warning (e.g. the
 * framework's own @include of an optional file) became an lcPHPException. Errors that are not silenced
 * still throw.
 */

$handler = (new ReflectionClass('lcErrorHandler'))->newInstanceWithoutConstructor();
set_error_handler([$handler, 'handlePHPError']);

$thrown = null;
try {
    $content = @file_get_contents(ROOT . DS . 'tests' . DS . 'no-such-file.txt');
} catch (Throwable $e) {
    $thrown = get_class($e) . ': ' . $e->getMessage();
}
lc_assert_same('a warning silenced with @: ignored', null, $thrown);

$thrown = null;
try {
    $content = file_get_contents(ROOT . DS . 'tests' . DS . 'no-such-file.txt');
} catch (lcPHPException $e) {
    $thrown = get_class($e);
}
lc_assert_same('a warning that is not silenced: still an lcPHPException', 'lcPHPException', $thrown);

restore_error_handler();
