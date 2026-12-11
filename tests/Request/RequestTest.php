<?php
declare(strict_types=1);

namespace Kavalhub\Tests\FormGenerator\Request;

use Kavalhub\FormGenerator\Html\InputCheckbox;
use Kavalhub\FormGenerator\Html\InputText;
use Kavalhub\FormGenerator\Html\Select;
use Kavalhub\FormGenerator\Html\Table\Table;
use Kavalhub\FormGenerator\Request\ArrayRequest;
use Kavalhub\FormGenerator\Request\ElementRequest;
use Kavalhub\FormGenerator\Request\PostOnlyRequest;
use PHPUnit\Framework\TestCase;

final class RequestTest extends TestCase
{
    public function testArrayRequestReturnsScalarAsArray(): void
    {
        $request = new ArrayRequest(['name' => 'Alice']);

        $this->assertSame(['Alice'], $request->get('name'));
    }

    public function testArrayRequestReturnsNullForMissingKey(): void
    {
        $request = new ArrayRequest([]);

        $this->assertNull($request->get('missing'));
    }

    public function testArrayRequestSetValueOnElement(): void
    {
        $input = new InputText('email');
        $request = new ArrayRequest(['email' => 'a@b.c']);
        $request->setValue($input);

        $this->assertSame('a@b.c', $input->getValue());
    }

    public function testArrayRequestSetValueIgnoresLayoutWithoutGetFormName(): void
    {
        $request = new ArrayRequest(['any' => 'x']);
        $request->setValue(new Table());

        $this->assertNull($request->get('missing'));
    }

    public function testElementRequestReadsGetAndPost(): void
    {
        $_GET = ['filter' => 'from-get'];
        $_POST = [];
        $_REQUEST = ['filter' => 'from-get'];
        $request = new ElementRequest();

        $this->assertSame(['from-get'], $request->get('filter'));

        unset($_GET['filter'], $_REQUEST['filter']);
    }

    public function testElementRequestReadsPost(): void
    {
        $_POST = ['field' => 'value'];
        $_REQUEST = ['field' => 'value'];
        $request = new ElementRequest();

        $this->assertSame(['value'], $request->get('field'));

        unset($_POST['field'], $_REQUEST['field']);
    }

    public function testPostOnlyRequestIgnoresGet(): void
    {
        $_GET = ['field' => 'from-get'];
        $_POST = [];
        $request = new PostOnlyRequest();

        $this->assertNull($request->get('field'));

        unset($_GET['field']);
    }

    public function testPostOnlyRequestReadsPost(): void
    {
        $_POST = ['field' => 'posted'];
        $request = new PostOnlyRequest();

        $this->assertSame(['posted'], $request->get('field'));

        unset($_POST['field']);
    }

    public function testCheckboxClearsDefaultCheckedWhenMissingFromRequest(): void
    {
        $checkbox = (new InputCheckbox('field', 'client_active'))->setChecked();
        $request = new ArrayRequest([]);
        $request->setValue($checkbox);

        $this->assertFalse($checkbox->isChecked());
    }

    public function testCheckboxGroupBindsOnlyPostedValues(): void
    {
        $clientActive = (new InputCheckbox('field', 'client_active'))->setChecked();
        $userActive = (new InputCheckbox('field', 'user_active'))->setChecked();
        $login = new InputCheckbox('field', 'login');
        $request = new ArrayRequest([
            'field' => ['client_active', 'login'],
        ]);

        $request->setValue($clientActive);
        $request->setValue($userActive);
        $request->setValue($login);

        $this->assertTrue($clientActive->isChecked());
        $this->assertFalse($userActive->isChecked());
        $this->assertTrue($login->isChecked());
    }

    public function testSelectBindsPostedOption(): void
    {
        $select = new Select('category', [
            '1' => 'Electronics',
            '2' => 'Furniture',
        ]);
        $request = new ArrayRequest(['category' => '1']);
        $request->setValue($select);

        $this->assertSame('1', $select->getValue());
        $this->assertSame(['1'], $select->getSelected());
    }

    public function testSelectClearsSelectionWhenMissingFromRequest(): void
    {
        $select = new Select('category', ['1' => 'Electronics']);
        $select->setValue('1');
        $request = new ArrayRequest([]);
        $request->setValue($select);

        $this->assertSame('', $select->getValue());
        $this->assertSame([], $select->getSelected());
    }

    public function testOptionClearValueKeepsOptionKey(): void
    {
        $select = new Select('category', ['1' => 'Electronics']);
        $option = null;
        foreach ($select->getAll() as $child) {
            $option = $child;
            break;
        }
        $this->assertNotNull($option);
        $option->setSelected();
        $option->clearValue();

        $this->assertSame('1', $option->getValue());
        $this->assertFalse($option->isSelected());
    }
}
