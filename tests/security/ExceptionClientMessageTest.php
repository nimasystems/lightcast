<?php
/**
 * Outside debug mode, the message of a system exception (SQL from PDO/Propel, paths from PHP errors) is
 * not sent to the client (XHR/JSON, text and XML error output, web service errors); an lcException's
 * message, thrown on purpose for the user, still is.
 */

$sql = new PDOException("SQLSTATE[42S22]: Column not found: 1054 Unknown column 'x' in 'where clause' (SELECT * FROM member)");
lc_assert_same('PDO error, production: generic', lcErrorHandler::GENERIC_CLIENT_MESSAGE, lcErrorHandler::getClientMessage($sql, false));
lc_assert_same('PDO error, debugging: the message', $sql->getMessage(), lcErrorHandler::getClientMessage($sql, true));
lc_assert_same('plain Exception, production: generic', lcErrorHandler::GENERIC_CLIENT_MESSAGE,
    lcErrorHandler::getClientMessage(new Exception('/var/www/app/lib/x.php failed'), false));
lc_assert_same('lcException, production: the message', 'Invalid authentication',
    lcErrorHandler::getClientMessage(new lcAuthException('Invalid authentication'), false));

lc_assert_same('lcDatabaseException, production: generic', lcErrorHandler::GENERIC_CLIENT_MESSAGE,
    lcErrorHandler::getClientMessage(new lcDatabaseException('Unknown column x in SELECT ...'), false));
lc_assert_same('lcSystemException, production: generic', lcErrorHandler::GENERIC_CLIENT_MESSAGE,
    lcErrorHandler::getClientMessage(new lcSystemException('Could not open /var/www/app/x'), false));
lc_assert_same('lcException wrapping a PDO error: generic', lcErrorHandler::GENERIC_CLIENT_MESSAGE,
    lcErrorHandler::getClientMessage(new lcInvalidArgumentException('Save failed: ' . $sql->getMessage(), 0, $sql), false));
lc_assert_same('filter exception wrapping an auth error: the auth message', 'Access denied',
    lcErrorHandler::getClientMessage(new lcFilterException('Could not apply action filter (x): Access denied', 0,
        new lcAuthException('Access denied')), false));
