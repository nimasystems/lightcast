<?php
/**
 * Framework code on the request, routing, view and database paths doesn't pass null to internal functions
 * (deprecated since PHP 8.1), use null as an array offset (deprecated in 8.5) or call curl_close() (deprecated
 * in 8.5, a no-op since 8.0). In debug mode each deprecation throws. The results are PHP 7.4's.
 */

require_once ROOT . DS . 'source/3rdparty/propel/runtime/lib/Propel.php';
require_once ROOT . DS . 'source/3rdparty/propel/runtime/lib/connection/PropelPDO.php';
require_once ROOT . DS . 'source/libs/database/propel/lcPropelConnection.class.php';

$errors = [];
set_error_handler(function ($no, $message, $file, $line) use (&$errors) {
    $errors[] = $message . ' in ' . basename($file) . ':' . $line;
    return true;
});

/**
 * @param object $obj
 * @param string $class
 * @param string $name
 * @param mixed $value
 */
function lc_test_null85_set($obj, $class, $name, $value)
{
    $p = new ReflectionProperty($class, $name);
    if (PHP_VERSION_ID < 80100) {
        $p->setAccessible(true);
    }
    $p->setValue($obj, $value);
}

/**
 * @param object $obj
 * @param string $class
 * @param string $name
 * @return mixed
 */
function lc_test_null85_get($obj, $class, $name)
{
    $p = new ReflectionProperty($class, $name);
    if (PHP_VERSION_ID < 80100) {
        $p->setAccessible(true);
    }
    return $p->getValue($obj);
}

/**
 * @param object $obj
 * @param string $class
 * @param string $name
 * @param array $args
 * @return mixed
 */
function lc_test_null85_call($obj, $class, $name, array $args = [])
{
    $m = new ReflectionMethod($class, $name);
    if (PHP_VERSION_ID < 80100) {
        $m->setAccessible(true);
    }
    return $m->invokeArgs($obj, $args);
}

// lcRoute: a "/" segment is a text token without a value
$route = new lcNamedRoute('test', '/news/');
lc_assert_same('lcRoute: a route with a trailing slash matches', ['module' => null, 'action' => null],
    $route->matchesUrl('/news/', []));
$route = new lcNamedRoute('test', '/');
lc_assert_same('lcRoute: the root route matches', ['module' => null, 'action' => null], $route->matchesUrl('/', []));

// lcStrings::splitLocaleCode() without a locale
lc_assert_same('splitLocaleCode(null)', ['country' => null, 'locale' => null], lcStrings::splitLocaleCode(null));

// lcHttpAcceptParser without an Accept header: the parsed list (the 1.5.36 results on PHP 7.4)
$p = new lcHttpAcceptParser(lcHttpAcceptType::ACCEPT_MIMETYPES, null);
lc_test_null85_call($p, 'lcHttpAcceptParser', '_parseInternal');
lc_assert_same('lcHttpAcceptParser: no Accept header', [''], array_values(lc_test_null85_get($p, 'lcHttpAcceptParser', 'accepts')));
$p = new lcHttpAcceptParser(lcHttpAcceptType::ACCEPT_LANGUAGE, null);
lc_test_null85_call($p, 'lcHttpAcceptParser', '_parseInternal');
lc_assert_same('lcHttpAcceptParser: no Accept-Language header', [''], array_values(lc_test_null85_get($p, 'lcHttpAcceptParser', 'accepts')));

// lcWebRequest::setUrlPrefix(): a request with a query string and no path prefix
class lcTestNull85PrefixConfig
{
    public function getPathInfoPrefix()
    {
        return null;
    }
}

$r = (new ReflectionClass('lcWebRequest'))->newInstanceWithoutConstructor();
lc_test_null85_set($r, 'lcWebRequest', 'configuration', new lcTestNull85PrefixConfig());
lc_test_null85_set($r, 'lcWebRequest', 'event_dispatcher', new lcEventDispatcher());
lc_test_null85_set($r, 'lcWebRequest', 'env', ['PATH_INFO' => '/health_check', 'REQUEST_URI' => '/health_check?token=x']);
lc_test_null85_call($r, 'lcWebRequest', 'setUrlPrefix');
lc_assert_same('lcWebRequest: no URL prefix for a request with a query string', null, lc_test_null85_get($r, 'lcWebRequest', 'prefix'));

// lcHTMLTemplateLayoutView::render() with no content to decorate
class lcTestNull85LayoutView extends lcHTMLTemplateLayoutView
{
    protected function getViewContent()
    {
        return '<body>{CONTENT}</body>';
    }
}

$view = (new ReflectionClass('lcTestNull85LayoutView'))->newInstanceWithoutConstructor();
lc_test_null85_set($view, 'lcHTMLTemplateLayoutView', 'replacement_string', '{CONTENT}');
$rendered = null;
try {
    $rendered = $view->render();
} catch (Throwable $e) {
    $rendered = get_class($e) . ': ' . $e->getMessage();
}
lc_assert_same('lcHTMLTemplateLayoutView: no content to decorate', '<body></body>', $rendered);

// lcHtmlTag::addClass(null)
$tag = new lcTagTd();
$tag->addClass(null);
lc_assert_same('lcHtmlTag::addClass(null): the class attribute', '', $tag->getClass());

// lcPropelConnection::quoteTrimmed(null)
$con = new lcPropelConnection('sqlite::memory:');
lc_assert_same('lcPropelConnection::quoteTrimmed(null)', '', $con->quoteTrimmed(null));
lc_assert_same('lcPropelConnection::quoteTrimmed(0)', '0', $con->quoteTrimmed(0));

// DebugPDOStatement: the debug query string with a null bound value
$pdo = new PropelPDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, ['DebugPDOStatement', [$pdo]]);
$stmt = $pdo->prepare('SELECT :p1, :p2');
$stmt->bindValue(':p1', null);
$stmt->bindValue(':p2', 'x');
lc_assert_same('DebugPDOStatement: a null bound value', "SELECT , 'x'", $stmt->getExecutedQueryString());

// ModelCriteria::endUse() of a secondary query without a model alias
$primary = new Criteria('test');
$secondary = (new ReflectionClass('ModelCriteria'))->newInstanceWithoutConstructor();
lc_test_null85_set($secondary, 'Criteria', 'dbName', 'test');
lc_test_null85_set($secondary, 'ModelCriteria', 'primaryCriteria', $primary);
lc_assert_true('ModelCriteria::endUse() without a model alias returns the primary criteria', $secondary->endUse() === $primary);

// lcCurl: a request (curl_close() is a no-op since PHP 8.0 and deprecated in 8.5)
class lcTestNull85CurlConfig
{
    public function getTempDir()
    {
        return sys_get_temp_dir();
    }
}

$file = tempnam(sys_get_temp_dir(), 'lc_curl');
file_put_contents($file, 'curl body');
$curl = new lcCurl('file://' . $file);
lc_test_null85_set($curl, 'lcCurl', 'configuration', new lcTestNull85CurlConfig());
lc_assert_same('lcCurl: the response', 'curl body', $curl->makeRequest());
unlink($file);
$jar = sys_get_temp_dir() . DS . lcCurl::COOKIE_NAME;
if (is_file($jar)) {
    unlink($jar);
}

restore_error_handler();
lc_assert_same('no deprecation or warning', [], $errors);

// lcWebResponse::sendChunkedStream() with a stream context (in its own process: it exits)
$cmd = escapeshellarg(PHP_BINARY) . ' -d error_reporting=-1 -d display_errors=1 '
    . escapeshellarg(__DIR__ . DS . 'php8' . DS . 'chunked_stream.php') . ' 2>&1';
$output = (string)shell_exec($cmd);
$lines = explode("\n", trim($output));
lc_assert_true('lcWebResponse::sendChunkedStream() with a stream context: the content', strpos($output, 'streamed body') === 0);
lc_assert_same('lcWebResponse::sendChunkedStream() with a stream context: no deprecation or warning', [],
    json_decode((string)end($lines), true));
