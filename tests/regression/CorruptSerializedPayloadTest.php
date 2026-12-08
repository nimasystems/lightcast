<?php
/**
 * Serializable::unserialize() of a payload that is valid but not an array (what a corrupt cache or session entry
 * can look like) leaves the object empty (null fields); it must not turn into [false] and store false in the
 * first field.
 */

function lc_test_concrete_subclass($class)
{
    $name = 'LcTestConcrete' . $class;
    if (!class_exists($name, false)) {
        $methods = '';
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_ABSTRACT) as $m) {
            $params = [];
            foreach ($m->getParameters() as $p) {
                $params[] = '$' . $p->getName() . ($p->isOptional() ? ' = null' : '');
            }
            $methods .= ($m->isProtected() ? 'protected' : 'public') . ($m->isStatic() ? ' static' : '')
                . ' function ' . $m->getName() . '(' . implode(', ', $params) . ') {}' . "\n";
        }
        eval('class ' . $name . ' extends ' . $class . ' {' . $methods . '}');
    }
    return $name;
}

foreach (['lcRequest', 'lcWebRequest', 'lcConfigurationHolder', 'lcValidatorFailure', 'lcInternalTranslationSource'] as $class) {
    $ref = new ReflectionClass($class);
    if ($ref->isAbstract()) {
        // lcRequest: a concrete subclass inherits its unserialize()
        $o = (new ReflectionClass(lc_test_concrete_subclass($class)))->newInstanceWithoutConstructor();
    } else {
        $o = $ref->newInstanceWithoutConstructor();
    }

    set_error_handler(function () {
        return true; // missing offsets of an empty payload are not what this checks
    });
    $o->unserialize(serialize(false));
    restore_error_handler();

    $false_fields = [];
    foreach ($o->__serialize() as $k => $v) {
        if ($v === false) {
            $false_fields[] = $k;
        }
    }

    lc_assert_same($class . ': a non-array payload leaves no field set to false', [], $false_fields);
}
