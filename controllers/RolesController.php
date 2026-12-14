<?php

require_once __DIR__ . '/../models/Model.php';

class RolesController
{
    private Model $model;
    private array $authenticatedUser;

    public function __construct(PDO $db, array $authenticatedUser)
    {
        $this->model = new Model($db);
        $this->authenticatedUser = $authenticatedUser;
    }

    public function handle(): void
    {
        switch ($_SERVER['REQUEST_METHOD']) {
            case 'GET':
                if (isset($_GET['id'])) {
                    $this->getRole($_GET['id']);
                } else {
                    $this->getRoles();
                }
                return;
            case 'POST':
                $this->createRole();
                return;
            case 'PUT':
                $this->updateRole();
                return;
            case 'DELETE':
                $this->deleteRole();
                return;
            default:
                $this->respond(['message' => 'Method not allowed'], 405);
        }
    }

    private function getRole($id): void
    {
        $role = $this->model->getOne(
            'roles',
            ['id_roles' => $id],
            ['id_roles', 'description', 'statut']
        );
        $this->respond($role ?: ['message' => 'Role not found']);
    }

    private function getRoles(): void
    {
        $roles = $this->model->getList(
            'roles',
            ['statut' => 1],
            ['id_roles', 'description'],
            ['id_roles' => 'ASC']
        );
        $this->respond($roles);
    }

    private function createRole(): void
    {
        $data = $this->readJsonBody();
        $required = ['description'];
        if (!$this->hasRequiredFields($data, $required)) {
            $this->respond(['message' => 'Invalid input'], 400);
            return;
        }

        $created = $this->model->create('roles', [
            'description' => $data['description'],
            'statut' => 1,
        ]);
        if ($created === false) {
            $this->respond(['message' => 'Failed to create role'], 500);
            return;
        }

        $this->respond(['message' => 'Role created successfully'], 201);
    }

    private function updateRole(): void
    {
        $data = $this->readJsonBody();
        $required = ['id', 'description'];
        if (!$this->hasRequiredFields($data, $required)) {
            $this->respond(['message' => 'Invalid input'], 400);
            return;
        }

        $updated = $this->model->updateData('roles',
            ['id_roles' => $data['id']],
            ['description' => $data['description']]
        );
        if (!$updated) {
            $this->respond(['message' => 'Failed to update role'], 500);
            return;
        }

        $this->respond(['message' => 'Role updated successfully']);
    }


    private function readJsonBody(): array
    {
        $data = json_decode(file_get_contents('php://input'), true);

        return is_array($data) ? $data : [];
    }

    private function hasRequiredFields(array $data, array $fields): bool
    {
        foreach ($fields as $field) {
            if (!isset($data[$field])) {
                return false;
            }
        }

        return true;
    }

    private function respond(array $body, int $status = 200): void
    {
        http_response_code($status);
        echo json_encode($body);
    }

}