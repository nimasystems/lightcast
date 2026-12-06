<?php
/**
 * PropelPDO::query() must stay compatible with PDO::query() on PHP 8 (the old no-argument signature is a
 * fatal error there) and still pass its arguments, fetch mode included, through to PDO.
 */

require_once ROOT . DS . 'source/3rdparty/propel/runtime/lib/Propel.php';
require_once ROOT . DS . 'source/3rdparty/propel/runtime/lib/connection/PropelPDO.php';

$pdo = new PropelPDO('sqlite::memory:');
$pdo->exec('CREATE TABLE t (a INTEGER)');
$pdo->exec('INSERT INTO t (a) VALUES (1), (2)');

$stmt = $pdo->query('SELECT * FROM t');
lc_assert_true('query() returns a PDOStatement', $stmt instanceof PDOStatement);
lc_assert_same('query() returns both rows', 2, count($stmt->fetchAll()));

$column = $pdo->query('SELECT a FROM t', PDO::FETCH_COLUMN, 0)->fetchAll();
lc_assert_true('query() passes the fetch mode arguments through', $column == ['1', '2']);
