<?php
/**
 * Web service errors: with settings.send_http_error_code on, the exception's HTTP status is the one sent.
 * settings.exception_http_header is a raw status line ("HTTP/1.0 500 ..."), and custom headers go out after the
 * status line, so it replaced every 401/403/404 with a 500. It is now used only when no status code is sent.
 */

class lcTestWsErrorSent extends Exception
{
}

class lcTestWsErrorConfig implements ArrayAccess
{
    private $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    #[\ReturnTypeWillChange]
    public function offsetExists($offset)
    {
        return isset($this->data[$offset]);
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return isset($this->data[$offset]) ? $this->data[$offset] : null;
    }

    #[\ReturnTypeWillChange]
    public function offsetSet($offset, $value)
    {
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset($offset)
    {
    }

    public function getApiLevel()
    {
        return 1;
    }
}

class lcTestWsErrorResponse
{
    public $headers = [];
    public $status = 200;

    public function clear()
    {
    }

    public function header($name, $value)
    {
        $this->headers[$name] = $value;
    }

    public function setStatusCode($code)
    {
        $this->status = (int)$code;
    }

    public function getServerCharset()
    {
        return 'utf-8';
    }

    public function setContent($content)
    {
    }

    /** The real method is followed by exit(0), which would end the whole test run. */
    public function sendResponse()
    {
        throw new lcTestWsErrorSent();
    }
}

class lcTestWsErrorController extends lcFrontWebServiceController
{
    public function err($message_code, $channel = null)
    {
    }
}

$run = function ($exception, array $settings) {
    $c = (new ReflectionClass('lcTestWsErrorController'))->newInstanceWithoutConstructor();
    $response = new lcTestWsErrorResponse();

    foreach (['configuration' => new lcTestWsErrorConfig($settings), 'response' => $response] as $name => $value) {
        $class = new ReflectionClass('lcTestWsErrorController');
        while (!$class->hasProperty($name) || $class->getProperty($name)->getDeclaringClass()->getName() !== $class->getName()) {
            $class = $class->getParentClass();
        }
        $p = $class->getProperty($name);
        if (PHP_VERSION_ID < 80100) {
            $p->setAccessible(true);
        }
        $p->setValue($c, $value);
    }

    try {
        $c->sendErrorResponseFromException($exception);
    } catch (lcTestWsErrorSent $sent) {
        return $response;
    }

    throw new Exception('sendErrorResponseFromException() did not send a response');
};

$raw = 'HTTP/1.0 500 Internal Server Error';
$on = ['settings.exception_http_header.enabled' => true, 'settings.exception_http_header.header' => $raw,
    'settings.send_http_error_code' => true];

$r = $run(new lcControllerNotFoundException('gone'), $on);
lc_assert_same('not found: its own status', (int)(new lcControllerNotFoundException('gone'))->getStatusCode(), $r->status);
lc_assert_true('... a 404, not a 500', $r->status === 404);
lc_assert_true('... and no raw status line after it', !array_key_exists($raw, $r->headers));

$r = $run(new lcAccessDeniedException('no'), $on);
lc_assert_same('access denied: its own status', (int)(new lcAccessDeniedException('no'))->getStatusCode(), $r->status);
lc_assert_true('... no raw status line', !array_key_exists($raw, $r->headers));

$r = $run(new Exception('boom'), $on);
lc_assert_same('an exception without a status: 500', 500, $r->status);

$r = $run(new lcControllerNotFoundException('gone'), array_merge($on, ['settings.send_http_error_code' => false]));
lc_assert_true('send_http_error_code off: the configured header is sent as before', array_key_exists($raw, $r->headers));
lc_assert_same('... and no status is set', 200, $r->status);

$r = $run(new lcControllerNotFoundException('gone'), array_merge($on, ['settings.exception_http_header.enabled' => false,
    'settings.send_http_error_code' => false]));
lc_assert_true('both off: neither', !array_key_exists($raw, $r->headers) && $r->status === 200);
