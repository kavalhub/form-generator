<?php
declare(strict_types=1);

namespace Kavalhub\Tests\FormGenerator\Form;

use Kavalhub\FormGenerator\Html\Form;
use Kavalhub\FormGenerator\Html\Group;
use Kavalhub\FormGenerator\Html\InputText;
use Kavalhub\FormGenerator\Html\Label;
use Kavalhub\FormGenerator\Html\Textarea;
use Kavalhub\FormGenerator\Html\Table\Td;
use Kavalhub\FormGenerator\Html\Table\Tr;
use Kavalhub\FormGenerator\Request\ArrayRequest;
use Kavalhub\FormGenerator\Storage\SessionElementStorage;
use Kavalhub\FormGenerator\Validator\ElementValidator;
use PHPUnit\Framework\TestCase;

final class FormRenderingTest extends TestCase
{
    public function testFormRendersWrapperTag(): void
    {
        $form = new Form('login');
        $form->addElement(new InputText('user'));

        $html = $form->render();
        $this->assertStringStartsWith('<form', $html);
        $this->assertStringEndsWith('</form>', $html);
        $this->assertStringContainsString('name="login_user"', $html);
    }

    public function testInputTextEscapesValueAttribute(): void
    {
        $input = (new InputText('q'))->setValue('"><script>');
        $html = $input->render();

        $this->assertStringContainsString('value="&quot;&gt;&lt;script&gt;"', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function testTextareaEscapesBodyContent(): void
    {
        $textarea = (new Textarea('desc'))->setValue('<b>bold</b>');
        $html = $textarea->render();

        $this->assertStringContainsString('&lt;b&gt;bold&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>bold</b>', $html);
    }

    public function testLabelEscapesByDefault(): void
    {
        $label = (new Label('l'))->setLabel('<script>x</script>');
        $html = $label->render();

        $this->assertStringContainsString('&lt;script&gt;x&lt;/script&gt;', $html);
    }

    public function testLabelAllowHtmlWhenEnabled(): void
    {
        $label = (new Label('l'))->setLabel('<h3>Title</h3>')->setAllowHtml();
        $html = $label->render();

        $this->assertStringContainsString('<h3>Title</h3>', $html);
    }

    public function testTdEscapesCellContent(): void
    {
        $td = new Td('<img onerror=alert(1)>');
        $html = $td->render();

        $this->assertStringContainsString('&lt;img onerror=alert(1)&gt;', $html);
    }

    public function testTdAllowHtmlRendersRawContent(): void
    {
        $td = (new Td('<span class="badge">ok</span>'))->setAllowHtml();
        $html = $td->render();

        $this->assertStringContainsString('<span class="badge">ok</span>', $html);
        $this->assertStringNotContainsString('&lt;span', $html);
    }

    public function testGroupRendersChildrenWithNamePrefix(): void
    {
        $group = new Group('address');
        $group->addElement(new InputText('street'));
        $html = $group->render();

        $this->assertStringContainsString('name="address_street"', $html);
    }

    public function testFormEnableCsrfAddsHiddenField(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $_SESSION = [];
        session_id('test-csrf-render');
        session_start();

        $storage = new SessionElementStorage();
        $form = (new Form('f'))->enableCsrf();
        (new ElementValidator(new ArrayRequest([]), $storage))->prepare($form);

        $html = $form->render();
        $token = $form->getByName('csrf_token')->getValue();

        $this->assertStringContainsString('type="hidden"', $html);
        $this->assertStringContainsString('name="f_csrf_token"', $html);
        $this->assertNotEmpty($token);
        $this->assertStringContainsString('value="' . $token . '"', $html);

        session_write_close();
        $_SESSION = [];
    }

    public function testTrRendersRow(): void
    {
        $tr = (new Tr())->addElement(new Td('1'))->addElement(new Td('2'));
        $html = $tr->render();

        $this->assertStringContainsString('<tr>', $html);
        $this->assertStringContainsString('</tr>', $html);
        $this->assertSame(2, substr_count($html, '<td'));
    }
}
