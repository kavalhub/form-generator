<?php

declare(strict_types=1);

namespace Kavalhub\Tests\FormGenerator\Storage;

use Kavalhub\FormGenerator\Html\InputText;
use Kavalhub\FormGenerator\Storage\SessionElementStorage;
use PHPUnit\Framework\TestCase;

final class ElementStorageTest extends TestCase
{
    protected function setUp(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $_SESSION = [];
        session_id('test-element-storage');
        session_start();
    }

    protected function tearDown(): void
    {
        session_write_close();
        $_SESSION = [];
    }

    public function testRoundTripStoresValueAsListAndRestores(): void
    {
        $storage = new SessionElementStorage();
        $input = (new InputText('host'))->useStorage()->setValue('10.0.0.1');

        $storage->set($input);

        $restored = (new InputText('host'))->useStorage();
        $storage->setDefaultValue($restored);

        $this->assertSame('10.0.0.1', $restored->getValue());
        $this->assertSame(['10.0.0.1'], $storage->get($input->getFormName()));
    }

    public function testHydrateAcceptsLegacyScalarSessionValue(): void
    {
        $storage = new SessionElementStorage();
        $_SESSION['_fg_host'] = 'legacy';

        $input = (new InputText('host'))->useStorage();
        $storage->setDefaultValue($input);

        $this->assertSame('legacy', $input->getValue());
    }
}
