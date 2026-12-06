<?php

/*
 * Lightcast - A PHP MVC Framework
* Copyright (C) 2005 Nimasystems Ltd
*
* This program is NOT free software; you cannot redistribute and/or modify
* it's sources under any circumstances without the explicit knowledge and
* agreement of the rightful owner of the software - Nimasystems Ltd.
*
* This program is distributed WITHOUT ANY WARRANTY; without even the
* implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR
* PURPOSE.  See the LICENSE.txt file for more information.
*
* You should have received a copy of LICENSE.txt file along with this
* program; if not, write to:
* NIMASYSTEMS LTD
* Plovdiv, Bulgaria
* ZIP Code: 4000
* Address: 95 "Kapitan Raycho" Str.
* E-Mail: info@nimasystems.com
*/

abstract class lcValidator extends lcValidatorBase implements ArrayAccess
{
    protected $options;

    abstract public function validate($data);

    public function getOptions()
    {
        return $this->options;
    }

    public function setOptions(array $options)
    {
        $this->options = $options;
    }

    #[\ReturnTypeWillChange]
    public function offsetExists($name)
    {
        return isset($this->options[$name]);
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($name)
    {
        return $this->options[$name];
    }

    #[\ReturnTypeWillChange]
    public function offsetSet($name, $value)
    {
        $this->options[$name] = $value;
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset($name)
    {
        unset($this->options[$name]);
    }
}
