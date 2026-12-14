<?php

require_once __DIR__ . '/../models/Model.php';

ini_set('max_execution_time', '0');
ini_set('memory_limit','-1');
date_default_timezone_set("africa/Bujumbura");


class EquipController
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
                    $this->getEquipement($_GET['id']);
                } else {
                    $this->getEquipements();
                }
                return;
            case 'POST':
                $this->createEquipement();
                return;
            case 'PUT':
                $this->updateEquipement();
                return;
            case 'PATCH':
                $this->changeStatus();
                return;
            case 'DELETE':
                $this->deleteEquipement();
                return;
            default:
                $this->respond(['message' => 'Method not allowed'], 405);
        }
    }

    private function getEquipement($id): void
    {

        // SELECT `id_equipements`, `nom_equip`, `quantite_equip`, `fait_par`, `date_creation`, `satatut_equip` FROM `equipements` WHERE 1
        $equipement = $this->model->getOne(
            'equipements',
            ['id_equipements' => $id],
            ['id_equipements', 'nom_equip', 'nom_equip', 'quantite_equip', 'date_creation', 'fait_par', 'statut_equip']
        );
        $this->respond($equipement ?: ['message' => 'Equipement not found']);
    }

    private function getEquipements(): void
    {
        $status = $_GET['status'] ?? '1';
        if ($status !== '0' && $status !== '1') {
            $this->respond(['message' => 'Statut invalide'], 400);
            return;
        }

        $equipements = $this->model->getList(
            'equipements',
            ['statut_equip' => (int) $status],
            ['id_equipements', 'nom_equip', 'quantite_equip', 'date_creation', 'fait_par', 'statut_equip'],
            ['id_equipements' => 'ASC']
        );
        $this->respond($equipements);
    }

    private function createEquipement(): void
    {
        $data = $this->readJsonBody();
        $required = ['nom', 'quantite'];
        if (!$this->hasRequiredFields($data, $required)) {
            $this->respond(['message' => 'Invalid input'], 400);
            return;
        }

        $created = $this->model->create('equipements', [
            'nom_equip' => $data['nom'],
            'quantite_equip' => $data['quantite'],
            'fait_par' => $this->authenticatedUser['id_users'],
            // 'date_creation' => $data['date_creation'],
            'date_creation' => date('Y-m-d H:i:s'), // Use current date and time
            'statut_equip' => 1,
        ]);
        if ($created === false) {
            $this->respond(['message' => 'Failed to create equipement'], 500);
            return;
        }

        $this->respond(['message' => 'Equipement created successfully'], 201);
    }

    private function updateEquipement(): void
    {
        $data = $this->readJsonBody();
        $required = ['id', 'nom', 'quantite'];
        if (!$this->hasRequiredFields($data, $required)) {
            $this->respond(['message' => 'Invalid input'], 400);
            return;
        }

        $updated = $this->model->updateData(
            'equipements',
            ['id_equipements' => $data['id']],
            [
                'nom_equip' => $data['nom'],
                'quantite_equip' => $data['quantite'],
                'date_creation' => date('Y-m-d H:i:s'), // Use current date and time
            ]
        );
        if (!$updated) {
            $this->respond(['message' => 'Failed to update equipement'], 500);
            return;
        }

        $this->respond(['message' => 'Equipement updated successfully']);
    }

    private function changeStatus(): void
    {
        try {
            $data = $this->readJsonBody();
            if (!$this->hasRequiredFields($data, ['id', 'statut_equip'])) {
                $this->respond(['message' => 'Invalid input'], 400);
                return;
            }

            $id = (int) $data['id'];
            $currentStatus = (string) $data['statut_equip'];
            if ($id <= 0) {
                $this->respond(['message' => 'ID invalide'], 400);
                return;
            }

            if ($currentStatus !== '0' && $currentStatus !== '1') {
                $this->respond(['message' => 'Statut invalide'], 400);
                return;
            }

            if (!$this->model->exists('equipements', ['id_equipements' => $id])) {
                $this->respond(['message' => 'Equipement introuvable'], 404);
                return;
            }

            $newStatus = $currentStatus === '1' ? 0 : 1;
            $updated = $this->model->updateData(
                'equipements',
                ['id_equipements' => $id],
                ['statut_equip' => $newStatus]
            );
            if (!$updated) {
                $this->respond(['message' => 'Failed to update equipement status'], 500);
                return;
            }

            $this->respond([
                'message' => $newStatus === 0
                    ? 'Equipement arrêté avec succès'
                    : 'Equipement activé avec succès',
            ]);
        } catch (\Throwable $error) {
            error_log($error->getMessage());
            $this->respond(['message' => 'Erreur serveur'], 500);
        }
    }

    private function deleteEquipement(): void
    {
        $data = $this->readJsonBody();
        if (!$this->hasRequiredFields($data, ['id'])) {
            $this->respond(['message' => 'Invalid input'], 400);
            return;
        }

        $deleted = $this->model->deleteData('equipements', ['id_equipements' => $data['id']]);
        if (!$deleted) {
            $this->respond(['message' => 'Failed to delete equipement'], 500);
            return;
        }

        $this->respond(['message' => 'Equipement deleted successfully']);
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
