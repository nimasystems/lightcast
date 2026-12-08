<?php
/**
 * lcValidatorFailure keeps its state (name, message, extra data) through
 * serialize()/unserialize() on PHP 7.4 and 8.x. It serializes with __serialize()/__unserialize()
 * (Serializable is deprecated since PHP 8.1), and a payload written by the old Serializable methods
 * ("C:" format, e.g. in a session) still loads.
 */

$failure_state = function (lcValidatorFailure $f) {
    return [$f->getName(), $f->getMessage(), $f->getExtraData()];
};

$failure = new lcValidatorFailure('email', 'Invalid e-mail', null, ['code' => 7]);
$expected = ['email', 'Invalid e-mail', ['code' => 7]];

$payload = serialize($failure);
lc_assert_true('lcValidatorFailure: serialized with __serialize()', strpos($payload, 'O:18:"lcValidatorFailure"') === 0);
lc_assert_same('lcValidatorFailure: the same state after a round trip', $expected, $failure_state(unserialize($payload)));

// written by Lightcast 1.5.35 on PHP 7.4
$old = 'C:18:"lcValidatorFailure":104:{a:3:{s:4:"name";s:5:"email";s:7:"message";s:14:"Invalid e-mail";s:10:"extra_data";a:1:{s:4:"code";i:7;}}}';
lc_assert_same('lcValidatorFailure: a "C:" payload from PHP 7.4 still loads', $expected, $failure_state(unserialize($old)));
