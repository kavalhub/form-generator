<?php
declare(strict_types=1);

namespace Kavalhub\FormGenerator\Validator\Interface;

use Kavalhub\FormGenerator\Element\Interface\ElementInterface;
use Kavalhub\FormGenerator\Html\InputSubmit;

interface ElementValidatorInterface
{
    public function checkSubmit(InputSubmit $submit): bool;

    /**
     * Hydrate persisted fields / seed CSRF before render.
     */
    public function prepare(ElementInterface $element): void;

    public function handle(ElementInterface $element): bool;

    public function isValid(): ?bool;
}
