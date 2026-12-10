<?php

declare(strict_types=1);

namespace Kavalhub\FormGenerator\Validator;

use Kavalhub\FormGenerator\Element\ElementWithValue;
use Kavalhub\FormGenerator\Element\Interface\ElementInterface;
use Kavalhub\FormGenerator\Html\CsrfHiddenInput;
use Kavalhub\FormGenerator\Html\InputSubmit;
use Kavalhub\FormGenerator\Request\Interface\RequestInterface;
use Kavalhub\FormGenerator\Storage\Interface\ElementStorageInterface;
use Kavalhub\FormGenerator\Validator\Interface\ElementValidatorInterface;
use LogicException;

class ElementValidator implements ElementValidatorInterface
{
    private ?bool $valid = null;
    private array $checkList = [];

    public function __construct(
        private readonly RequestInterface $request,
        private readonly ?ElementStorageInterface $storage = null
    ) {
    }

    public function checkSubmit(InputSubmit $submit): bool
    {
        $posted = $this->request->get($submit->getFormName());

        return is_array($posted) && (string)($posted[0] ?? '') !== '';
    }

    /**
     * Hydrate useStorage-полей и гарантировать CSRF-токен до render.
     * Вызывать перед HTML, когда форма с enableCsrf() / useStorage().
     */
    public function prepare(ElementInterface $element): void
    {
        if ($element->getComposite()) {
            foreach ($element->getComposite()->getAll() as $composite) {
                $this->prepare($composite);
            }
        }

        if ($element instanceof CsrfHiddenInput) {
            $this->ensureCsrfToken($element);

            return;
        }

        $this->storage?->setDefaultValue($element);
    }

    public function handle(ElementInterface $element): bool
    {
        $this->checkList = [];

        if (method_exists($element, 'clearErrors')) {
            $element->clearErrors();
        }

        if ($element->getComposite()) {
            foreach ($element->getComposite()->getAll() as $composite) {
                $this->checkList[] = (new self($this->request, $this->storage))->handle($composite);
            }
        }

        $this->request->setValue($element);
        $this->storage?->setDefaultValue($element);

        if ($element instanceof CsrfHiddenInput) {
            $this->ensureCsrfToken($element);
            if ($this->validateCsrfToken($element) === false) {
                $this->checkList[] = false;
            }
        } elseif ($this->validateRequired($element) === false) {
            $this->checkList[] = false;
        }

        foreach ($element->getCallbackValidatorList() as $callbackValidator) {
            $this->checkList[] = $callbackValidator($element);
        }

        $isValid = !in_array(false, $this->checkList, true);

        if ($isValid) {
            $element->setValid();
            $this->valid = true;
            $this->storage?->set($element);

            return true;
        }

        $this->valid = false;

        return false;
    }

    private function ensureCsrfToken(CsrfHiddenInput $element): void
    {
        if ($this->storage === null) {
            throw new LogicException(
                'CSRF requires ElementStorageInterface. Pass storage to ElementValidator when using Form::enableCsrf().'
            );
        }

        $this->storage->setDefaultValue($element);

        if ($element->getValue() !== '') {
            return;
        }

        $token = bin2hex(random_bytes(32));
        $element->setStoredValue($token);
        $this->storage->set($element);
    }

    private function validateCsrfToken(CsrfHiddenInput $element): bool
    {
        $requestValue = $this->request->get($element->getFormName());
        $submittedToken = is_array($requestValue) ? (string)($requestValue[0] ?? '') : '';
        $storedToken = $element->getValue();

        if (!$element->validateToken($submittedToken, $storedToken)) {
            $element->addError(['Неверный CSRF-токен']);

            return false;
        }

        $element->setStoredValue(bin2hex(random_bytes(32)));

        return true;
    }

    private function validateRequired(ElementInterface $element): ?bool
    {
        if (!$element->isRequired() || !$element instanceof ElementWithValue) {
            return null;
        }
        if (empty($element->getValue())) {
            $element->addError(['Поле должно быть заполнено']);

            return false;
        }

        return true;
    }

    public function isValid(): ?bool
    {
        return $this->valid;
    }
}
