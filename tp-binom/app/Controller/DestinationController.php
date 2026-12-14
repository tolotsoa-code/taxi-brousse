<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuthService;
use App\Utils\DestinationService;
use flight\Engine;
use flight\Session;

class DestinationController extends BaseController
{
    /** @var DestinationService */
    private $destinations;

    public function __construct(
        Engine $app,
        Session $session,
        AuthService $auth,
        DestinationService $destinations
    ) {
        parent::__construct($app, $session, $auth);
        $this->destinations = $destinations;
    }

    public function index(): void
    {
        $this->renderBrowser('Destinations', false);
    }

    public function show(string $id): void
    {
        $departures = $this->destinations->departures();
        $requestedDeparture = $this->app->request()->query['depart'] ?? null;
        $departure = is_string($requestedDeparture)
            && in_array($requestedDeparture, $departures, true)
                ? $requestedDeparture
                : ($departures[0] ?? '');
        $route = $departure === '' ? null : $this->destinations->routeFor($departure, (int) $id);

        if ($route === null) {
            $this->app->response()->status(404);
            $this->renderPage('destinations/not_found', ['title' => 'Destination introuvable']);
            return;
        }

        $this->renderPage('destinations/show', [
            'title' => $route['destination'],
            'departure' => $departure,
            'route' => $route,
        ]);
    }

    public function reservation(): void
    {
        if ($this->requireUser([], '/reservation') === null) {
            return;
        }
        $this->renderBrowser('Réservation', true);
    }

    private function renderBrowser(string $title, bool $reservation): void
    {
        $departures = $this->destinations->departures();
        $requestedDeparture = $this->app->request()->query['depart'] ?? null;
        $selectedDeparture = is_string($requestedDeparture)
            && in_array($requestedDeparture, $departures, true)
                ? $requestedDeparture
                : ($departures[0] ?? '');
        $routes = $selectedDeparture === ''
            ? []
            : $this->destinations->routesFor($selectedDeparture);

        $this->renderPage($reservation ? 'reservation/index' : 'destinations/index', [
            'title' => $title,
            'reservation_page' => $reservation,
            'departures' => $departures,
            'selected_departure' => $selectedDeparture,
            'routes' => $routes,
        ]);
    }
}
