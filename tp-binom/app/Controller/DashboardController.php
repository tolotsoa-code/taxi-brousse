<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\ReservationService;
use flight\Engine;
use flight\Session;
use App\Utils\AuthService;

class DashboardController extends BaseController
{
    /** @var ReservationService */
    private $reservations;

    public function __construct(
        Engine $app,
        Session $session,
        AuthService $auth,
        ReservationService $reservations
    ) {
        parent::__construct($app, $session, $auth);
        $this->reservations = $reservations;
    }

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
            'notifications' => $this->reservations->notificationsForUser((int) $user['id']),
        ]);
    }

}
