<?php
declare(strict_types=1);

namespace Kavalhub\FormGenerator\Request;

use Kavalhub\FormGenerator\Element\CompositeElementWithValue;
use Kavalhub\FormGenerator\Element\ElementWithValue;
use Kavalhub\FormGenerator\Element\Interface\ElementInterface;
use Kavalhub\FormGenerator\Request\Interface\RequestInterface;

abstract class AbstractElementRequest implements RequestInterface
{
    abstract public function get(string $name): ?array;

    public function setValue(ElementInterface $element): void
    {
        $valueElement = $this->valueElement($element);
        if ($valueElement === null) {
            return;
        }

        $valueElement->clearValue();
        $value = $this->get($valueElement->getFormName());
        if ($value === null) {
            return;
        }

        foreach ($value as $item) {
            $valueElement->setValue((string)$item);
        }
    }

    private function valueElement(ElementInterface $element): ElementWithValue|CompositeElementWithValue|null
    {
        if ($element instanceof ElementWithValue || $element instanceof CompositeElementWithValue) {
            return $element;
        }

        return null;
    }
}
