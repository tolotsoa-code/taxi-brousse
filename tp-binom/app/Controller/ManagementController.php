<?php

declare(strict_types=1);

namespace App\Controller;

use InvalidArgumentException;
use Throwable;

class ManagementController extends BaseController
{
    /**
     * @var array<string,array{label:string,singular:string,columns:array<string,string>,fields:array<int,array<string,mixed>>}>
     */
    private const RESOURCES = [
        'passagers' => [
            'label' => 'Passagers',
            'singular' => 'passager',
            'columns' => ['last_name' => 'Nom', 'phone' => 'Téléphone', 'email' => 'E-mail', 'created_at' => 'Ajouté le'],
            'fields' => [
                ['name' => 'first_name', 'label' => 'Prénom', 'type' => 'text', 'required' => true],
                ['name' => 'last_name', 'label' => 'Nom', 'type' => 'text', 'required' => true],
                ['name' => 'phone', 'label' => 'Téléphone', 'type' => 'tel', 'required' => true],
                ['name' => 'email', 'label' => 'E-mail', 'type' => 'email'],
                ['name' => 'address', 'label' => 'Adresse / ville', 'type' => 'text'],
                ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea'],
            ],
        ],
        'lignes' => [
            'label' => 'Lignes',
            'singular' => 'ligne',
            'columns' => ['name' => 'Ligne', 'category_name' => 'Catégorie', 'origin_city' => 'Départ', 'destination_city' => 'Arrivée', 'base_price' => 'Tarif (Ar)', 'active' => 'État'],
            'fields' => [
                ['name' => 'category_id', 'label' => 'Catégorie', 'type' => 'category', 'required' => true],
                ['name' => 'name', 'label' => 'Nom de la ligne', 'type' => 'text', 'required' => true],
                ['name' => 'origin_city', 'label' => 'Ville de départ', 'type' => 'text', 'required' => true],
                ['name' => 'destination_city', 'label' => 'Ville d’arrivée', 'type' => 'text', 'required' => true],
                ['name' => 'duration_minutes', 'label' => 'Durée (minutes)', 'type' => 'number', 'required' => true],
                ['name' => 'base_price', 'label' => 'Tarif par place (Ar)', 'type' => 'number', 'required' => true],
                ['name' => 'active', 'label' => 'Ligne active', 'type' => 'checkbox'],
            ],
        ],
        'vehicules' => [
            'label' => 'Véhicules',
            'singular' => 'véhicule',
            'columns' => ['registration' => 'Immatriculation', 'model' => 'Modèle', 'seat_count' => 'Places', 'active' => 'État'],
            'fields' => [
                ['name' => 'registration', 'label' => 'Immatriculation', 'type' => 'text', 'required' => true],
                ['name' => 'model', 'label' => 'Modèle', 'type' => 'text', 'required' => true],
                ['name' => 'seat_count', 'label' => 'Nombre de places', 'type' => 'number', 'required' => true],
                ['name' => 'active', 'label' => 'Véhicule actif', 'type' => 'checkbox'],
            ],
        ],
        'departs' => [
            'label' => 'Départs',
            'singular' => 'départ',
            'columns' => ['departure_at' => 'Date et heure', 'route_name' => 'Ligne', 'registration' => 'Véhicule', 'booked_seats' => 'Places réservées', 'status' => 'Statut'],
            'fields' => [
                ['name' => 'product_id', 'label' => 'Ligne', 'type' => 'product', 'required' => true],
                ['name' => 'vehicle_id', 'label' => 'Véhicule', 'type' => 'vehicle', 'required' => true],
                ['name' => 'departure_at', 'label' => 'Date et heure de départ', 'type' => 'datetime-local', 'required' => true],
                ['name' => 'status', 'label' => 'Statut', 'type' => 'status_trip'],
                ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea'],
            ],
        ],
        'reservations' => [
            'label' => 'Réservations',
            'singular' => 'réservation',
            'columns' => ['reference' => 'Référence', 'last_name' => 'Passager', 'route_name' => 'Ligne', 'departure_at' => 'Départ', 'quantity' => 'Places', 'total_amount' => 'Total (Ar)', 'status' => 'Statut'],
            'fields' => [
                ['name' => 'customer_id', 'label' => 'Passager', 'type' => 'customer', 'required' => true],
                ['name' => 'trip_id', 'label' => 'Départ', 'type' => 'trip', 'required' => true],
                ['name' => 'quantity', 'label' => 'Nombre de places', 'type' => 'number', 'required' => true],
                ['name' => 'status', 'label' => 'Statut', 'type' => 'status_order'],
            ],
        ],
    ];

    public function index(string $resource): void
    {
        if (!isset(self::RESOURCES[$resource])) {
            $this->app->halt(404, 'Rubrique introuvable.');
            return;
        }
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }
        $filters = $this->app->request()->query->getData();
        $ownerId = $resource === 'reservations' && $user['role'] === 'utilisateur'
            ? (int) $user['id']
            : 0;
        $listing = $this->taxi->listResource($resource, $filters, false, $ownerId);
        $options = $resource === 'lignes' ? $this->taxi->formOptions('lignes') : [];
        $this->renderPage('manage/index', [
            'title' => self::RESOURCES[$resource]['label'],
            'resource' => $resource,
            'meta' => self::RESOURCES[$resource],
            'listing' => $listing,
            'filters' => $filters,
            'categories' => $options['categories'] ?? [],
            'can_manage' => in_array($user['role'], ['gestionnaire', 'administrateur'], true),
        ]);
    }

    public function createForm(string $resource): void
    {
        if (!isset(self::RESOURCES[$resource])) {
            $this->app->halt(404, 'Rubrique introuvable.');
            return;
        }
        $user = $this->requireUser();
        if ($user === null || !$this->canCreate($resource, (string) $user['role'])) {
            return;
        }
        $this->renderPage('manage/form', array_merge($this->formData($resource), [
            'title' => 'Ajouter un(e) ' . self::RESOURCES[$resource]['singular'],
            'resource' => $resource,
            'meta' => self::RESOURCES[$resource],
            'action' => '/' . $resource . '/nouveau',
        ]));
    }

    public function create(string $resource): void
    {
        if (!isset(self::RESOURCES[$resource])) {
            $this->app->halt(404, 'Rubrique introuvable.');
            return;
        }
        $user = $this->requireUser();
        if ($user === null || !$this->canCreate($resource, (string) $user['role'])) {
            return;
        }
        if (!$this->verifyCsrf()) {
            return;
        }
        try {
            $id = $this->taxi->saveResource($resource, $this->input(), (int) $user['id']);
            $this->flash('success', 'Enregistrement effectué.');
            $this->app->redirect('/' . $resource . '/' . $id);
        } catch (InvalidArgumentException $e) {
            $this->renderFormError($resource, 0, $e->getMessage(), $this->input());
        }
    }

    public function show(string $resource, string $id): void
    {
        if (!isset(self::RESOURCES[$resource])) {
            $this->app->halt(404, 'Rubrique introuvable.');
            return;
        }
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }
        $ownerId = $resource === 'reservations' && $user['role'] === 'utilisateur'
            ? (int) $user['id']
            : 0;
        $record = $this->taxi->resource($resource, (int) $id, false, $ownerId);
        if ($record === null) {
            $this->app->halt(404, 'Élément introuvable.');
            return;
        }
        $this->renderPage('manage/show', [
            'title' => self::RESOURCES[$resource]['singular'] . ' ' . $id,
            'resource' => $resource,
            'meta' => self::RESOURCES[$resource],
            'record' => $record,
            'can_manage' => in_array($user['role'], ['gestionnaire', 'administrateur'], true),
        ]);
    }

    public function editForm(string $resource, string $id): void
    {
        if (!isset(self::RESOURCES[$resource])) {
            $this->app->halt(404, 'Rubrique introuvable.');
            return;
        }
        $user = $this->requireUser();
        if ($user === null || !$this->canEdit($resource, (string) $user['role'])) {
            return;
        }
        $ownerId = $resource === 'reservations' && $user['role'] === 'utilisateur'
            ? (int) $user['id']
            : 0;
        try {
            $formData = $this->formData($resource, (int) $id, $ownerId);
        } catch (InvalidArgumentException $e) {
            $this->app->halt(404, $e->getMessage());
            return;
        }
        $this->renderPage('manage/form', array_merge($formData, [
            'title' => 'Modifier ' . self::RESOURCES[$resource]['singular'],
            'resource' => $resource,
            'meta' => self::RESOURCES[$resource],
            'action' => '/' . $resource . '/' . (int) $id . '/modifier',
        ]));
    }

    public function update(string $resource, string $id): void
    {
        if (!isset(self::RESOURCES[$resource])) {
            $this->app->halt(404, 'Rubrique introuvable.');
            return;
        }
        $user = $this->requireUser();
        if ($user === null || !$this->canEdit($resource, (string) $user['role'])) {
            return;
        }
        if (!$this->verifyCsrf()) {
            return;
        }
        $ownerId = $resource === 'reservations' && $user['role'] === 'utilisateur'
            ? (int) $user['id']
            : 0;
        if ($this->taxi->resource($resource, (int) $id, false, $ownerId) === null) {
            $this->app->halt(404, 'Élément introuvable.');
            return;
        }
        $data = $this->input();
        try {
            $this->taxi->saveResource($resource, $data, (int) $user['id'], (int) $id);
            $this->flash('success', 'Modifications enregistrées.');
            $this->app->redirect('/' . $resource . '/' . (int) $id);
        } catch (InvalidArgumentException $e) {
            $this->renderFormError($resource, (int) $id, $e->getMessage(), $data);
        }
    }

    public function confirmDelete(string $resource, string $id): void
    {
        if (!isset(self::RESOURCES[$resource])) {
            $this->app->halt(404, 'Rubrique introuvable.');
            return;
        }
        $user = $this->requireUser(['gestionnaire', 'administrateur']);
        if ($user === null) {
            return;
        }
        $record = $this->taxi->resource($resource, (int) $id);
        if ($record === null) {
            $this->app->halt(404, 'Élément introuvable.');
            return;
        }
        $this->renderPage('manage/confirm_delete', [
            'title' => 'Confirmer la suppression',
            'resource' => $resource,
            'id' => (int) $id,
            'label' => $this->recordLabel($resource, $record),
        ]);
    }

    public function delete(string $resource, string $id): void
    {
        if (!isset(self::RESOURCES[$resource])) {
            $this->app->halt(404, 'Rubrique introuvable.');
            return;
        }
        $user = $this->requireUser(['gestionnaire', 'administrateur']);
        if ($user === null || !$this->verifyCsrf()) {
            return;
        }
        try {
            $this->taxi->deleteResource($resource, (int) $id, (int) $user['id']);
            $this->flash('success', 'Élément déplacé dans la corbeille.');
            $this->app->redirect('/' . $resource);
        } catch (InvalidArgumentException $e) {
            $this->app->halt(404, $e->getMessage());
        }
    }

    public function trash(): void
    {
        if ($this->requireUser(['gestionnaire', 'administrateur']) === null) {
            return;
        }
        $collections = [];
        foreach (array_keys(self::RESOURCES) as $resource) {
            $collections[$resource] = $this->taxi->listResource($resource, ['page' => 1], true)['rows'];
        }
        $this->renderPage('manage/trash', [
            'title' => 'Corbeille',
            'resources' => self::RESOURCES,
            'collections' => $collections,
        ]);
    }

    public function restore(string $resource, string $id): void
    {
        if (!isset(self::RESOURCES[$resource])) {
            $this->app->halt(404, 'Rubrique introuvable.');
            return;
        }
        $user = $this->requireUser(['gestionnaire', 'administrateur']);
        if ($user === null || !$this->verifyCsrf()) {
            return;
        }
        try {
            $this->taxi->restoreResource($resource, (int) $id, (int) $user['id']);
            $this->flash('success', 'Élément restauré.');
        } catch (InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
        }
        $this->app->redirect('/corbeille');
    }

    public function users(): void
    {
        if ($this->requireUser(['administrateur']) === null) {
            return;
        }
        $this->renderPage('manage/users', ['title' => 'Comptes utilisateurs', 'users' => $this->taxi->users()]);
    }

    public function updateUser(string $id): void
    {
        $user = $this->requireUser(['administrateur']);
        if ($user === null || !$this->verifyCsrf()) {
            return;
        }
        $data = $this->input();
        try {
            $this->taxi->updateUserRole(
                (int) $id,
                (string) ($data['role'] ?? ''),
                isset($data['is_active']),
                (int) $user['id']
            );
            $this->flash('success', 'Compte mis à jour.');
        } catch (InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
        }
        $this->app->redirect('/admin/comptes');
    }

    public function audit(): void
    {
        if ($this->requireUser(['administrateur']) === null) {
            return;
        }
        $this->renderPage('manage/audit', [
            'title' => 'Journal des actions',
            'events' => $this->taxi->auditLogs(),
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    private function formData(string $resource, int $id = 0, int $ownerId = 0): array
    {
        $options = $this->taxi->formOptions($resource, 0);
        if ($id > 0) {
            $record = $this->taxi->resource($resource, $id, false, $ownerId);
            if ($record === null) {
                throw new InvalidArgumentException('Élément introuvable.');
            }
            $options['record'] = $record;
            if ($resource === 'reservations') {
                $line = $this->taxi->orderLine($id);
                $options['record']['quantity'] = $line['quantity'] ?? 1;
            }
        }
        return $options;
    }

    /**
     * @param array<string,mixed> $values
     */
    private function renderFormError(string $resource, int $id, string $error, array $values): void
    {
        if (!isset(self::RESOURCES[$resource])) {
            $this->app->halt(404, 'Rubrique introuvable.');
            return;
        }
        $formData = $this->formData($resource, $id);
        $formData['record'] = array_merge($formData['record'] ?? [], $values);
        $this->renderPage('manage/form', array_merge($formData, [
            'title' => $id > 0 ? 'Modifier ' . self::RESOURCES[$resource]['singular'] : 'Ajouter un(e) ' . self::RESOURCES[$resource]['singular'],
            'resource' => $resource,
            'meta' => self::RESOURCES[$resource],
            'action' => '/' . $resource . ($id > 0 ? '/' . $id . '/modifier' : '/nouveau'),
            'error' => $error,
        ]));
    }

    private function canCreate(string $resource, string $role): bool
    {
        if (in_array($role, ['gestionnaire', 'administrateur'], true)) {
            return isset(self::RESOURCES[$resource]);
        }
        if ($role === 'utilisateur' && $resource === 'reservations') {
            return true;
        }
        $this->app->halt(403, 'Vous ne pouvez pas créer cet élément.');
        return false;
    }

    private function canEdit(string $resource, string $role): bool
    {
        if (in_array($role, ['gestionnaire', 'administrateur'], true)) {
            return isset(self::RESOURCES[$resource]);
        }
        if ($role === 'utilisateur' && $resource === 'reservations') {
            return true;
        }
        $this->app->halt(403, 'Vous ne pouvez pas modifier cet élément.');
        return false;
    }

    /**
     * @param array<string,mixed> $record
     */
    private function recordLabel(string $resource, array $record): string
    {
        if ($resource === 'passagers') {
            return trim((string) $record['first_name'] . ' ' . (string) $record['last_name']);
        }
        if ($resource === 'reservations') {
            return (string) $record['reference'];
        }
        return (string) ($record['name'] ?? $record['registration'] ?? $record['route_name'] ?? 'Élément #' . $record['id']);
    }
}
