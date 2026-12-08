<?php

declare(strict_types=1);

namespace App\Controller;

class DashboardController extends BaseController
{
    public function index(): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }
        $this->renderPage('dashboard/index', [
            'title' => 'Mon compte',
            'user' => $user,
        ]);
    }
}
