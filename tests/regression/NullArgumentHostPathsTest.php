<?php
/**
 * More null arguments to internal functions (deprecated since PHP 8.1; in debug mode each deprecation
 * throws), found by running a host app on PHP 8.5: an action filter camelizing a missing module name,
 * a request without REQUEST_URI, a file size that is not set, a response listener that empties the
 * content. The results are PHP 7.4's.
 */

if (!defined('LIGHTCAST_VER')) {
    define('LIGHTCAST_VER', 'test');
}

$errors = [];
set_error_handler(function ($no, $message, $file, $line) use (&$errors) {
    $errors[] = $message . ' in ' . basename($file) . ':' . $line;
    return true;
});

// lcInflector::underscore(null)
lc_assert_same('lcInflector::underscore(null)', '', lcInflector::underscore(null));
lc_assert_same('lcInflector::underscore(): a camel-cased word', 'some_word', lcInflector::underscore('SomeWord'));

// lcSys::formatObjectSize() of a size that is not set
lc_assert_same('lcSys::formatObjectSize(null)', lcSys::formatObjectSize(0), lcSys::formatObjectSize(null));

// lcWebRequest: no REQUEST_URI (and no rewrite URL or argv): an empty request URI
$request = (new ReflectionClass('lcWebRequest'))->newInstanceWithoutConstructor();
foreach (['env' => []] as $name => $value) {
    $p = new ReflectionProperty('lcRequest', $name);
    if (PHP_VERSION_ID < 80100) {
        $p->setAccessible(true);
    }
    $p->setValue($request, $value);
}
$m = new ReflectionMethod('lcWebRequest', '_set_request_uri');
if (PHP_VERSION_ID < 80100) {
    $m->setAccessible(true);
}
lc_assert_same('lcWebRequest: no request URI', '', $m->invoke($request));

// lcWebResponse: a send_response listener that returns null as the content (an HTML response)
class lcTestNullContentListener extends lcObj
{
    public function emptyContent(lcEvent $event, $value)
    {
        $event->processed = true;
        return null;
    }
}

$dispatcher = new lcEventDispatcher();
$dispatcher->connect('response.send_response', new lcTestNullContentListener(), 'emptyContent', false);
$response = (new ReflectionClass('lcWebResponse'))->newInstanceWithoutConstructor();
$req = (new ReflectionClass('lcWebRequest'))->newInstanceWithoutConstructor();
foreach (['event_dispatcher' => $dispatcher, 'request' => $req, 'content' => '<html></html>',
             'content_type' => 'text/html', 'exit_code' => 0, 'content_should_be_processed' => true] as $name => $value) {
    $p = new ReflectionProperty('lcWebResponse', $name);
    if (PHP_VERSION_ID < 80100) {
        $p->setAccessible(true);
    }
    $p->setValue($response, $value);
}
$m = new ReflectionMethod('lcWebResponse', '_internalSend');
if (PHP_VERSION_ID < 80100) {
    $m->setAccessible(true);
}
// only the content processing matters here: the headers sent after it need a booted app
try {
    $m->invoke($response);
} catch (Throwable $e) {
}

restore_error_handler();
lc_assert_same('no deprecations or warnings', [], $errors);
