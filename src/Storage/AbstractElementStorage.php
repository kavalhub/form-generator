<?php

declare(strict_types=1);

namespace Kavalhub\FormGenerator\Storage;

use Kavalhub\FormGenerator\Element\Interface\ElementInterface;
use Kavalhub\FormGenerator\Storage\Interface\ElementStorageInterface;

abstract class AbstractElementStorage implements ElementStorageInterface
{
    abstract public function get(string $key): mixed;

    abstract public function has(string $key): bool;

    abstract public function remove(string $key): void;

    public function set(ElementInterface $element): void
    {
        if (!method_exists($element, 'isUsingStorage') || !$element->isUsingStorage()) {
            return;
        }

        $this->attach($element->getFormName(), [$element->getValue()]);
    }

    public function setDefaultValue(ElementInterface $element): void
    {
        if (!method_exists($element, 'isUsingStorage') || !$element->isUsingStorage()) {
            return;
        }

        $raw = $this->get($element->getFormName());
        if ($raw === null) {
            return;
        }

        $value = is_array($raw) ? (string)($raw[0] ?? '') : (string)$raw;

        if (method_exists($element, 'setStoredValue')) {
            $element->setStoredValue($value);

            return;
        }

        if (method_exists($element, 'setValue')) {
            $element->setValue($value);
        }
    }

    abstract protected function attach(string $key, $value): void;
}
