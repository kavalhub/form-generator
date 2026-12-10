<?php

declare(strict_types=1);

namespace Kavalhub\Tests\FormGenerator\Validator;

use Kavalhub\FormGenerator\Html\CsrfHiddenInput;
use Kavalhub\FormGenerator\Html\Form;
use Kavalhub\FormGenerator\Html\InputSubmit;
use Kavalhub\FormGenerator\Html\InputText;
use Kavalhub\FormGenerator\Html\Table\Table;
use Kavalhub\FormGenerator\Html\Table\Td;
use Kavalhub\FormGenerator\Html\Table\Tr;
use Kavalhub\FormGenerator\Request\ArrayRequest;
use Kavalhub\FormGenerator\Storage\SessionElementStorage;
use Kavalhub\FormGenerator\Validator\ElementValidator;
use LogicException;
use PHPUnit\Framework\TestCase;

final class ElementValidatorTest extends TestCase
{
    public function testCheckSubmitDetectsPostedButton(): void
    {
        $submit = new InputSubmit('save');
        $validator = new ElementValidator(new ArrayRequest(['save' => 'Save']));

        $this->assertTrue($validator->checkSubmit($submit));
    }

    public function testCheckSubmitReturnsFalseWhenButtonMissing(): void
    {
        $submit = new InputSubmit('save');
        $validator = new ElementValidator(new ArrayRequest([]));

        $this->assertFalse($validator->checkSubmit($submit));
    }

    public function testCheckSubmitReturnsFalseForEmptyPostedValue(): void
    {
        $submit = new InputSubmit('save');
        $validator = new ElementValidator(new ArrayRequest(['save' => '']));

        $this->assertFalse($validator->checkSubmit($submit));
    }

    public function testHandleValidatesRequiredField(): void
    {
        $input = (new InputText('name'))->setRequired();
        $validator = new ElementValidator(new ArrayRequest([]));

        $this->assertFalse($validator->handle($input));
        $this->assertTrue($input->isError());
        $this->assertSame(['Поле должно быть заполнено'], $input->getError());
    }

    public function testHandlePassesWhenRequiredFieldHasValue(): void
    {
        $input = (new InputText('name'))->setRequired();
        $validator = new ElementValidator(new ArrayRequest(['name' => 'test']));

        $this->assertTrue($validator->handle($input));
        $this->assertFalse($input->isError());
    }

    public function testHandleFailsRequiredWhenEmptySubmitOverridesDefaultValue(): void
    {
        $input = (new InputText('name'))->setRequired()->setDefaultValue('etalon');
        $validator = new ElementValidator(new ArrayRequest(['name' => '']));

        $this->assertFalse($validator->handle($input));
        $this->assertTrue($input->isError());
        $this->assertSame(['Поле должно быть заполнено'], $input->getError());
        $this->assertSame('', $input->getValue());
    }

    public function testHandlePassesRequiredWhenSubmitMatchesDefaultValue(): void
    {
        $input = (new InputText('name'))->setRequired()->setDefaultValue('etalon');
        $validator = new ElementValidator(new ArrayRequest(['name' => 'etalon']));

        $this->assertTrue($validator->handle($input));
        $this->assertFalse($input->isError());
        $this->assertSame('etalon', $input->getValue());
    }

    public function testHandleDoesNotDuplicateRequiredValidatorsOnRevalidation(): void
    {
        $input = (new InputText('name'))->setRequired();
        $validator = new ElementValidator(new ArrayRequest([]));

        $validator->handle($input);
        $errorCountAfterFirst = count($input->getError());

        $validator->handle($input);
        $errorCountAfterSecond = count($input->getError());

        $this->assertSame($errorCountAfterFirst, $errorCountAfterSecond);
    }

    public function testHandleRunsCallbackValidators(): void
    {
        $input = (new InputText('email'))->addCallbackValidator(static function (InputText $element): bool {
            if (!str_contains($element->getValue(), '@')) {
                $element->addError(['Некорректный email']);

                return false;
            }

            return true;
        });
        $validator = new ElementValidator(new ArrayRequest(['email' => 'invalid']));

        $this->assertFalse($validator->handle($input));
        $this->assertSame(['Некорректный email'], $input->getError());
    }

    public function testHandleValidatesCompositeChildren(): void
    {
        $form = new Form('test');
        $form->addElement((new InputText('a'))->setRequired());
        $validator = new ElementValidator(new ArrayRequest(['test_a' => 'value']));

        $this->assertTrue($validator->handle($form));
    }

    public function testHandleSkipsLayoutTableWithoutGetFormName(): void
    {
        $form = new Form('f');
        $name = (new InputText('name'))->setRequired();
        $table = (new Table())->addElement(
            (new Tr())->addElement(new Td('row')),
        );
        $form->addElement($name)->addElement($table);

        $validator = new ElementValidator(new ArrayRequest(['f_name' => 'ok']));

        $this->assertTrue($validator->handle($form));
        $this->assertSame('ok', $name->getValue());
        $this->assertFalse($name->isError());
    }

    public function testPrepareSeedsCsrfTokenForRender(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $_SESSION = [];
        session_id('test-csrf-prepare');
        session_start();

        $storage = new SessionElementStorage();
        $form = (new Form('secure'))->enableCsrf();
        /** @var CsrfHiddenInput $csrf */
        $csrf = $form->getByName('csrf_token');

        $validator = new ElementValidator(new ArrayRequest([]), $storage);
        $validator->prepare($form);

        $this->assertNotEmpty($csrf->getValue());
        $this->assertStringContainsString('value="' . $csrf->getValue() . '"', $form->render());

        session_write_close();
        $_SESSION = [];
    }

    public function testCsrfWithoutStorageThrows(): void
    {
        $form = (new Form('secure'))->enableCsrf();
        $validator = new ElementValidator(new ArrayRequest([]));

        $this->expectException(LogicException::class);
        $validator->prepare($form);
    }

    public function testCsrfValidationFailsWithInvalidToken(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $_SESSION = [];
        session_id('test-csrf-invalid');
        session_start();

        $storage = new SessionElementStorage();
        $form = (new Form('secure'))->enableCsrf();
        /** @var CsrfHiddenInput $csrf */
        $csrf = $form->getByName('csrf_token');

        (new ElementValidator(new ArrayRequest([]), $storage))->prepare($form);
        $this->assertNotEmpty($csrf->getValue());

        $validator = new ElementValidator(
            new ArrayRequest(['secure_csrf_token' => 'wrong-token']),
            $storage
        );
        $this->assertFalse($validator->handle($form));
        $this->assertSame(['Неверный CSRF-токен'], $csrf->getError());

        session_write_close();
        $_SESSION = [];
    }

    public function testCsrfValidationPassesWithValidToken(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $_SESSION = [];
        session_id('test-csrf-valid');
        session_start();

        $storage = new SessionElementStorage();
        $form = (new Form('secure2'))->enableCsrf();
        /** @var CsrfHiddenInput $csrf */
        $csrf = $form->getByName('csrf_token');

        (new ElementValidator(new ArrayRequest([]), $storage))->prepare($form);
        $token = $csrf->getValue();
        $this->assertNotEmpty($token);

        $validator = new ElementValidator(
            new ArrayRequest(['secure2_csrf_token' => $token]),
            $storage
        );
        $this->assertTrue($validator->handle($form));

        session_write_close();
        $_SESSION = [];
    }
}
