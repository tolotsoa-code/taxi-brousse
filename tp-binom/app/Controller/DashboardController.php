<?php

declare(strict_types=1);

namespace App\Controller;

class DashboardController extends BaseController
{
    public function index(): void
    {
        $this->renderPage('home/index', ['title' => 'Accueil']);
    }

    public function account(): void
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

    public function reservation(): void
    {
        $user = $this->requireUser([], '/reservation');
        if ($user === null) {
            return;
        }
        $this->renderPage('reservation/index', [
            'title' => 'Réservation',
            'user' => $user,
        ]);
    }
}
