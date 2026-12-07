<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine $app
 * @var \App\Utils\Config $config
 */

use App\Controller\AuthController;
use App\Controller\DashboardController;
use App\Controller\ManagementController;
use App\Middleware\SecurityHeadersMiddleware;
use App\Utils\DatabaseFactory;
use flight\net\Router;

$router->group('', function (Router $router) use ($config) {
    if (!DatabaseFactory::isEnabled($config)) {
        return;
    }

    $router->get('/', [DashboardController::class, 'index']);
    $router->get('/inscription', [AuthController::class, 'registerForm']);
    $router->post('/inscription', [AuthController::class, 'register']);
    $router->get('/connexion', [AuthController::class, 'loginForm']);
    $router->post('/connexion', [AuthController::class, 'login']);
    $router->post('/deconnexion', [AuthController::class, 'logout']);
    $router->get('/mot-de-passe-oublie', [AuthController::class, 'forgotForm']);
    $router->post('/mot-de-passe-oublie', [AuthController::class, 'forgot']);
    $router->get('/reinitialiser/@token:[a-f0-9]{64}', [AuthController::class, 'resetForm']);
    $router->post('/reinitialiser/@token:[a-f0-9]{64}', [AuthController::class, 'reset']);
    $router->get('/profil', [AuthController::class, 'profile']);
    $router->post('/profil', [AuthController::class, 'updateProfile']);
    $router->post('/profil/mot-de-passe', [AuthController::class, 'changePassword']);

    $router->get('/corbeille', [ManagementController::class, 'trash']);

    $router->get('/@resource:[a-z]+', [ManagementController::class, 'index']);
    $router->get('/@resource:[a-z]+/nouveau', [ManagementController::class, 'createForm']);
    $router->post('/@resource:[a-z]+/nouveau', [ManagementController::class, 'create']);
    $router->get('/@resource:[a-z]+/@id:[0-9]+', [ManagementController::class, 'show']);
    $router->get('/@resource:[a-z]+/@id:[0-9]+/modifier', [ManagementController::class, 'editForm']);
    $router->post('/@resource:[a-z]+/@id:[0-9]+/modifier', [ManagementController::class, 'update']);
    $router->get('/@resource:[a-z]+/@id:[0-9]+/supprimer', [ManagementController::class, 'confirmDelete']);
    $router->post('/@resource:[a-z]+/@id:[0-9]+/supprimer', [ManagementController::class, 'delete']);
    $router->post('/@resource:[a-z]+/@id:[0-9]+/restaurer', [ManagementController::class, 'restore']);

    $router->get('/admin/comptes', [ManagementController::class, 'users']);
    $router->post('/admin/comptes/@id:[0-9]+', [ManagementController::class, 'updateUser']);
    $router->get('/admin/journal', [ManagementController::class, 'audit']);
}, [SecurityHeadersMiddleware::class]);
