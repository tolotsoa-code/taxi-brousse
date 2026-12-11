<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\ReservationService;

class AdminReservationController extends BaseController
{
    /** @var ReservationService */
    private $reservations;

    public function __construct(
        \flight\Engine $app,
        \flight\Session $session,
        \App\Utils\AuthService $auth,
        ReservationService $reservations
    ) {
        parent::__construct($app, $session, $auth);
        $this->reservations = $reservations;
    }

    public function index(): void
    {
        if ($this->requireUser(['administrateur'], '/admin/reservations') === null) {
            return;
        }

        $this->renderPage('reservations/admin', [
            'title' => 'Réservations',
            'reservations' => $this->reservations->all(),
        ]);
    }

    public function delete(string $id): void
    {
        if ($this->requireUser(['administrateur']) === null || !$this->verifyCsrf()) {
            return;
        }

        if ($this->reservations->delete((int) $id)) {
            $this->flash('success', 'La réservation a été supprimée.');
        } else {
            $this->flash('error', 'Cette réservation n’existe plus.');
        }
        $this->app->redirect('/admin/reservations');
    }

    public function validate(string $id): void
    {
        if ($this->requireUser(['administrateur']) === null || !$this->verifyCsrf()) {
            return;
        }

        if ($this->reservations->validate((int) $id)) {
            $this->flash('success', 'La réservation est validée.');
        } else {
            $this->flash('error', 'Cette réservation n’existe plus.');
        }
        $this->app->redirect('/admin/reservations');
    }
}
