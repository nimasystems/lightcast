<?php
/**
 * Null values from nullable database columns in the XML and gettext helpers, the collections and the array
 * formatter (null to an internal function: deprecated since PHP 8.1; null as an array offset: deprecated in 8.5;
 * in debug mode each deprecation throws), and a stream as the response content. The results are PHP 7.4's.
 */

require_once ROOT . DS . 'source/3rdparty/propel/runtime/lib/Propel.php';

$errors = [];
set_error_handler(function ($no, $message, $file, $line) use (&$errors) {
    $errors[] = $message . ' in ' . basename($file) . ':' . $line;
    return true;
});

// lcXMLUtils::cdata()
lc_assert_same('lcXMLUtils::cdata(null)', '', lcXMLUtils::cdata(null));
lc_assert_same('lcXMLUtils::cdata(): a bare ampersand', 'a &amp; b &lt;', lcXMLUtils::cdata('a & b &lt;'));

// lcPoFile: untranslated messages (null), a header without a value
$po = new lcPoFile();
$po->setHeaders(['Language' => null]);
$po->setDescription(null);
$po->setTranslatorComment('Chairs', 'id:1');
$po->mergeTemplate(['Chairs' => null, 'Tables' => 'Маси', '12' => null, '' => null]);
$expected = "msgid \"\"\nmsgstr \"\"\n\"Language: \\n\"\n";
$compiled = $po->compile();
lc_assert_same('lcPoFile: a header without a value', 0, strpos($compiled, $expected));
lc_assert_true('lcPoFile: an untranslated message with its comment',
    strpos($compiled, "# id:1\nmsgid \"Chairs\"\nmsgstr \"\"\n") !== false);
lc_assert_true('lcPoFile: a numeric message id', strpos($compiled, "msgid \"12\"\nmsgstr \"\"\n") !== false);
lc_assert_true('lcPoFile: the translated message comes after the untranslated ones',
    strpos($compiled, "msgid \"Tables\"\nmsgstr \"Маси\"\n") > strpos($compiled, 'msgid "Chairs"'));
$po->setHeader('Language', null);
lc_assert_same('lcPoFile::setHeader() without a value', '', $po->getHeaders()['Language']);

// collections indexed by a column that is null: the '' key
class lcTestNullKeyModel
{
    private $name;

    public function __construct($name)
    {
        $this->name = $name;
    }

    public function getName()
    {
        return $this->name;
    }

    public function toArray()
    {
        return ['Name' => $this->name];
    }
}

$a = new lcTestNullKeyModel(null);
$b = new lcTestNullKeyModel('b');
$objects = new PropelObjectCollection([$a, $b]);
lc_assert_same('PropelObjectCollection::toKeyValue()', ['' => null, 'b' => 'b'], $objects->toKeyValue('Name', 'Name'));
lc_assert_same('PropelObjectCollection::getArrayCopy()', ['' => $a, 'b' => $b], $objects->getArrayCopy('Name'));
lc_assert_same('PropelObjectCollection::toArray()', ['' => ['Name' => null], 'b' => ['Name' => 'b']], $objects->toArray('Name'));
$arrays = new PropelArrayCollection([['Name' => null], ['Name' => 'b']]);
lc_assert_same('PropelArrayCollection::toKeyValue()', ['' => null, 'b' => 'b'], $arrays->toKeyValue('Name', 'Name'));
lc_assert_same('PropelArrayCollection::toArray()', ['' => ['Name' => null], 'b' => ['Name' => 'b']], $arrays->toArray('Name'));

// lcWebResponse: a stream as the content (_outputContent() and _internalSend() handle one)
$response = (new ReflectionClass('lcWebResponse'))->newInstanceWithoutConstructor();
$stream = fopen('php://memory', 'rb');
$actual = null;
try {
    $response->setContent($stream);
    $actual = $response->getContent();
} catch (TypeError $e) {
    $actual = 'TypeError';
}
lc_assert_true('lcWebResponse::setContent() keeps a stream', $actual === $stream);
fclose($stream);

// ... and sends what it contains
$stream = fopen('php://memory', 'r+b');
fwrite($stream, "file & content\n");
rewind($stream);
$response = (new ReflectionClass('lcWebResponse'))->newInstanceWithoutConstructor();
foreach (['event_dispatcher' => new lcEventDispatcher(), 'exit_code' => 0, 'content_type' => 'application/binary',
             'content_should_be_processed' => true] as $name => $value) {
    $p = new ReflectionProperty('lcWebResponse', $name);
    if (PHP_VERSION_ID < 80100) {
        $p->setAccessible(true);
    }
    $p->setValue($response, $value);
}
$sent = '';
try {
    $response->setContent($stream);
    ob_start();
    foreach (['_internalSend', '_outputContent'] as $name) {
        $m = new ReflectionMethod('lcWebResponse', $name);
        if (PHP_VERSION_ID < 80100) {
            $m->setAccessible(true);
        }
        try {
            $m->invoke($response);
        } catch (Error $e) {
            // the headers sent after the content is prepared need a booted app
        }
    }
    $sent = ob_get_clean();
} catch (TypeError $e) {
    $sent = 'TypeError';
}
lc_assert_same('lcWebResponse: the stream is sent', "file & content\n", $sent);

$response->setContent(12);
lc_assert_same('lcWebResponse::setContent(): a number is content text', '12', $response->getContent());
$response->setContent(null);
lc_assert_same('lcWebResponse::setContent(null)', null, $response->getContent());

restore_error_handler();
lc_assert_same('no deprecation or warning', [], $errors);
