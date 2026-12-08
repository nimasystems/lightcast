<?php
/**
 * lcPropelConnection::query() matches PropelPDO::query() (a warning at class load on PHP 7.4 and a fatal
 * error on PHP 8 otherwise), passes its arguments, fetch mode included, through to PDO and still counts
 * the query.
 */

require_once ROOT . DS . 'source/3rdparty/propel/runtime/lib/Propel.php';
require_once ROOT . DS . 'source/3rdparty/propel/runtime/lib/connection/PropelPDO.php';

$errors = [];
set_error_handler(function ($no, $message) use (&$errors) {
    $errors[] = $message;
    return true;
});
require_once ROOT . DS . 'source/libs/database/propel/lcPropelConnection.class.php';
restore_error_handler();

lc_assert_same('lcPropelConnection loads without an error or warning', [], $errors);

$con = new lcPropelConnection('sqlite::memory:');
$con->exec('CREATE TABLE t (a INTEGER)');
$con->exec('INSERT INTO t (a) VALUES (1), (2)');

$before = $con->getQueryCount();
lc_assert_same('query() returns both rows', 2, count($con->query('SELECT * FROM t')->fetchAll()));
lc_assert_true('query() passes the fetch mode arguments through',
    $con->query('SELECT a FROM t', PDO::FETCH_COLUMN, 0)->fetchAll() == ['1', '2']);
lc_assert_same('each query() is counted', $before + 2, $con->getQueryCount());
