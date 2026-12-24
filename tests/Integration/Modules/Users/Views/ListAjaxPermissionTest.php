<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Users\Views;

use AppException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\RecordPermissionTestCase;
use Vtiger_Loader;
use Vtiger_Request;
use Vtiger_View_Controller;

/**
 * module=Users&view=ListAjax は管理者だけが開ける
 *
 * Users のクラスが無いと Vtiger_ListAjax_View に回り、isPermitted('Users', ...) は設定画面以外を素通りするため
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ListAjaxPermissionTest extends RecordPermissionTestCase
{
    private function checkPermission(): mixed
    {
        $className = Vtiger_Loader::getComponentClassName('View', 'ListAjax', 'Users');
        $request = new Vtiger_Request(['module' => 'Users', 'view' => 'ListAjax', 'mode' => 'getRecordsCount']);
        $view = new $className();
        $this->assertInstanceOf(Vtiger_View_Controller::class, $view);
        return $view->checkPermission($request);
    }

    public function testRejectsNonAdmin(): void
    {
        $this->setCurrentUser($this->createRestrictedUser([]));

        $this->expectException(AppException::class);
        $this->checkPermission();
    }

    public function testAllowsAdmin(): void
    {
        $this->setCurrentUser($this->user);

        $this->assertTrue($this->checkPermission());
    }
}
