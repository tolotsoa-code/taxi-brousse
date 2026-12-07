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
        $isManager = in_array($user['role'], ['gestionnaire', 'administrateur'], true);
        $dashboard = $this->taxi->dashboard($isManager ? 0 : (int) $user['id']);
        if (!$isManager) {
            unset($dashboard['stats']['revenue']);
        }
        $this->renderPage('dashboard/index', [
            'title' => 'Tableau de bord',
            'stats' => $dashboard['stats'],
            'chart' => $dashboard['chart'],
            'is_manager' => $isManager,
        ]);
    }
}
