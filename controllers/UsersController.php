<?php
ini_set('max_execution_time', '0');
ini_set('memory_limit','-1');
date_default_timezone_set("africa/Bujumbura");

require_once __DIR__ . '/../models/Model.php';

class UsersController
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
        $method = $_SERVER['REQUEST_METHOD'];
        if (
            $method === 'POST'
            && isset($_POST['_method'])
            && strtoupper((string) $_POST['_method']) === 'PUT'
        ) {
            $method = 'PUT';
        }

        switch ($method) {
            case 'GET':
                if (isset($_GET['id'])) {
                    $this->getUser($_GET['id']);
                } else {
                    $this->getUsers();
                    // $this->getUsersInactifs();
                }
                return;
            case 'POST':
                $this->createUser();
                return;
            case 'PUT':
                $this->updateUser();
                return;
            case 'PATCH':
                $this->ChangeStatus();
                return;
            case 'DELETE':
                $this->deleteUser();
                return;
            default:
                $this->respond(['message' => 'Method not allowed'], 405);
        }
    }

    private function requireAuthenticatedUserId(): ?int
    {
        $user = $this->authenticatedUser ?? null;

        if (!is_array($user) || empty($user['id_users'])) {
            $this->respond(['message' => 'Non authentifié ou session expirée'], 401);
            return null;
        }

        return (int) $user['id_users'];
    }

    private function getUser($id): void
    {
        $sql = "SELECT u.id_users, u.nom_users, u.prenom_users, u.phone_users, u.role_id,
                       r.description AS role,
                       CASE
                           WHEN u.genre = 1 THEN 'Masculin'
                           WHEN u.genre = 2 THEN 'Féminin'
                           ELSE 'Inconnu'
                       END AS genre,u.path_image,u.cni_users, u.email_users,
                       u.fait_par, CONCAT_WS(' ', creator.nom_users, creator.prenom_users) AS nom_createur,
                        u.statut_users
                FROM users u
                LEFT JOIN roles r ON u.role_id = r.id_roles
                LEFT JOIN users creator ON u.fait_par = creator.id_users
                WHERE u.id_users = :id";

        $user = $this->model->getRequeteOne($sql, [':id' => $id]);
        if ($user === null) {
            $this->respond(['message' => 'Utilisateur non trouvé'], 404);
            return;
        }

        $this->respond($user);
    }

    // private function getUsers(): void
    // {
    //     $sql = "SELECT u.id_users, u.nom_users, u.prenom_users, u.phone_users, u.role_id,
    //                    r.description AS role,
    //                    CASE
    //                        WHEN u.genre = 1 THEN 'Masculin'
    //                        WHEN u.genre = 2 THEN 'Féminin'
    //                        ELSE 'Inconnu'
    //                    END AS genre,u.email_users,
    //                    u.fait_par,u.date_creation, CONCAT_WS(' ', creator.nom_users, creator.prenom_users) AS nom_createur,
    //                 u.statut_users
    //             FROM users u
    //             LEFT JOIN roles r ON u.role_id = r.id_roles
    //             LEFT JOIN users creator ON u.fait_par = creator.id_users
    //             WHERE u.statut_users = :status
    //             ORDER BY u.id_users ASC";

    //     $users = $this->model->getRequete($sql, [':status' => 1]);
    //     $this->respond($users);
    // }

    private function getUsers(): void
    {
        try {
            // Par défaut: actifs. ?status=0 => inactifs, ?status=all => tous
            $status = $_GET['status'] ?? '1';

            $where  = '';
            $params = [];
            if ($status === '0' || $status === '1') {
                $where  = 'WHERE u.statut_users = :status';
                $params = [':status' => (int) $status];
            } elseif ($status !== 'all') {
                $this->respond(['message' => 'Statut invalide'], 400);
                return;
            }

            $sql = "SELECT u.id_users, u.nom_users, u.prenom_users, u.phone_users, u.role_id,
                        r.description AS role,
                        CASE
                            WHEN u.genre = 1 THEN 'Masculin'
                            WHEN u.genre = 2 THEN 'Féminin'
                            ELSE 'Inconnu'
                        END AS genre,u.path_image,u.cni_users, u.email_users,
                        u.fait_par, u.date_creation,
                        CONCAT_WS(' ', creator.nom_users, creator.prenom_users) AS nom_createur,
                        u.statut_users
                    FROM users u
                    LEFT JOIN roles r ON u.role_id = r.id_roles
                    LEFT JOIN users creator ON u.fait_par = creator.id_users
                    $where
                    ORDER BY u.nom_users ASC";

            $this->respond($this->model->getRequete($sql, $params));
        } catch (\Throwable $e) {
            error_log($e->getMessage());
            $this->respond(['message' => 'Erreur serveur'], 500);
        }
    }

    // private function getUsersInactifs(): void
    // {
    //     $sql = "SELECT u.id_users, u.nom_users, u.prenom_users, u.phone_users, u.role_id,
    //                    r.description AS role,
    //                    CASE
    //                        WHEN u.genre = 1 THEN 'Masculin'
    //                        WHEN u.genre = 2 THEN 'Féminin'
    //                        ELSE 'Inconnu'
    //                    END AS genre,u.email_users,
    //                    u.fait_par,u.date_creation, CONCAT_WS(' ', creator.nom_users, creator.prenom_users) AS nom_createur,
    //                 u.statut_users
    //             FROM users u
    //             LEFT JOIN roles r ON u.role_id = r.id_roles
    //             LEFT JOIN users creator ON u.fait_par = creator.id_users
    //             WHERE u.statut_users = :status
    //             ORDER BY u.id_users ASC";

    //     $users = $this->model->getRequete($sql, [':status' => 0]);
    //     $this->respond($users);
    // }

    private function uploadImage(string $fieldName): ?string
    {
        if (!isset($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        $file = $_FILES[$fieldName];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $message = match ($file['error']) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Image trop lourde (2 Mo maximum)',
                UPLOAD_ERR_PARTIAL => 'Le transfert de l’image est incomplet',
                UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'Erreur lors du transfert de l’image',
                default => 'Fichier image invalide',
            };
            throw new \RuntimeException($message);
        }

        if (!is_uploaded_file($file['tmp_name'])) {
            throw new \RuntimeException('Fichier image invalide');
        }

        if ($file['size'] > 2 * 1024 * 1024) {
            throw new \RuntimeException('Image trop lourde (2 Mo maximum)');
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $extensions = [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
        ];
        if (!isset($extensions[$mimeType])) {
            throw new \RuntimeException('Format image invalide (png, jpg)');
        }

        $uploadDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'team';
        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
            throw new \RuntimeException('Impossible de créer le dossier uploads/team');
        }

        $newName = bin2hex(random_bytes(16)) . '.' . $extensions[$mimeType];
        if (!move_uploaded_file($file['tmp_name'], $uploadDirectory . DIRECTORY_SEPARATOR . $newName)) {
            throw new \RuntimeException('Impossible d\'enregistrer l\'image');
        }

        return 'uploads/team/' . $newName;
    }

    private function removeUploadedImage(?string $path): void
    {
        if ($path === null || strpos($path, 'uploads/team/') !== 0) {
            return;
        }

        $fullPath = dirname(__DIR__) . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $path);
        if (is_file($fullPath) && !unlink($fullPath)) {
            error_log('Unable to remove uploaded image: ' . $fullPath);
        }
    }

    private function createUser(): void
    {
        $pathImage = null;
        try {
            // 1. Vérifier le token / l'utilisateur connecté
            $authId = $this->requireAuthenticatedUserId();
            if ($authId === null) {
                return; // réponse 401 déjà envoyée
            }

            // $data = $this->readJsonBody();
            $data = $_POST ?: $this->readJsonBody();
            $required = ['nom', 'prenom', 'email', 'phone', 'role_id', 'genre'];

            if (!$this->hasRequiredFields($data, $required)) {
                $this->respond(['message' => 'Invalid input'], 400);
                return;
            }

            if (
                !empty($data['path_image'])
                && (!isset($_FILES['image']) || $_FILES['image']['error'] === UPLOAD_ERR_NO_FILE)
            ) {
                $this->respond([
                    'message' => 'Envoyez le fichier avec multipart/form-data dans le champ "image"; ne renseignez pas path_image.',
                ], 400);
                return;
            }

            $email = strtolower(trim($data['email']));
            $phone = trim($data['phone']);

            if($data['nom'] === '' || $data['prenom'] === '' || $email === '' || $phone === '' || $data['role_id'] === '' || $data['genre'] === '') {
                $this->respond(['message' => 'Ce champs sont obligatoires'], 400);
                return;
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->respond(['message' => 'Format email invalide'], 400);
                return;
            }

            if ($this->model->exists('users', ['email_users' => $email])) {
                $this->respond(['message' => 'Cet email existe déjà'], 409);
                return;
            }

            if ($this->model->exists('users', ['phone_users' => $phone])) {
                $this->respond(['message' => 'Ce numéro de téléphone existe déjà'], 409);
                return;
            }

            try {
                $pathImage = $this->uploadImage('image');
            } catch (\RuntimeException $e) {
                $this->respond(['message' => $e->getMessage()], 400);
                return;
            }

            $created = $this->model->create('users', [
                'nom_users'     => $data['nom'],
                'prenom_users'  => $data['prenom'],
                'phone_users'   => $phone,
                'role_id'       => $data['role_id'],
                'genre'         => $data['genre'],
                'path_image'    => $pathImage,
                'cni_users'     => $data['cni_users'] ?? null,
                'fait_par'      => $authId,
                'email_users'   => $email,
                'password'      => password_hash('123456', PASSWORD_DEFAULT),
                'date_creation' => date('Y-m-d H:i:s'),
                'statut_users'  => 1,
            ]);

            if ($created === false) {
                $this->removeUploadedImage($pathImage);
                $this->respond(['message' => 'Failed to create user'], 500);
                return;
            }

            $this->respond(['message' => 'User created successfully'], 201);

        } catch (\PDOException $e) {
            $this->removeUploadedImage($pathImage);
            if ($e->getCode() === '23000') {
                $this->respond(['message' => 'Email ou téléphone déjà utilisé'], 409);
                return;
            }
            error_log($e->getMessage());
            $this->respond(['message' => 'Erreur base de données'], 500);
        } catch (\Throwable $e) {
            $this->removeUploadedImage($pathImage);
            error_log($e->getMessage());
            $this->respond(['message' => 'Erreur serveur'], 500);
        }
    }

    // private function createUser(): void
    // {
    //     $data = $this->readJsonBody();
    //     $required = ['nom', 'prenom', 'email', 'phone','role_id', 'genre'];
    //     if (!$this->hasRequiredFields($data, $required)) {
    //         $this->respond(['message' => 'Invalid input'], 400);
    //         return;
    //     }

    //     $created = $this->model->create('users', [
    //         'nom_users' => $data['nom'],
    //         'prenom_users' => $data['prenom'],
    //         'phone_users' => $data['phone'],
    //         'role_id' => $data['role_id'],
    //         'genre' => $data['genre'],
    //         'fait_par' => $this->authenticatedUser['id_users'],
    //         'email_users' => $data['email'],
    //         'password' => password_hash(123456, PASSWORD_DEFAULT),
    //         'date_creation' => date('Y-m-d H:i:s'),
    //         'statut_users' => 1,
    //     ]);
    //     if ($created === false) {
    //         $this->respond(['message' => 'Failed to create user'], 500);
    //         return;
    //     }

    //     $this->respond(['message' => 'User created successfully'], 201);
    // }

    private function updateUser(): void
    {
        $pathImage = null;
        $oldImage = null;
        try {
            // 1. Vérifier l'utilisateur connecté
            $authId = $this->requireAuthenticatedUserId();
            if ($authId === null) {
                return;
            }

            $data = $_POST ?: $this->readJsonBody();
            $required = ['id', 'nom', 'prenom', 'phone', 'email', 'role_id', 'genre'];
            if (!$this->hasRequiredFields($data, $required)) {
                $this->respond(['message' => 'Invalid input'], 400);
                return;
            }

            $id    = (int) $data['id'];
            $email = strtolower(trim($data['email']));
            $phone = trim($data['phone']);

            if ($id <= 0) {
                $this->respond(['message' => 'ID invalide'], 400);
                return;
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->respond(['message' => 'Format email invalide'], 400);
                return;
            }

            // 2. Vérifier que l'utilisateur existe
            if (!$this->model->exists('users', ['id_users' => $id])) {
                $this->respond(['message' => 'Utilisateur introuvable'], 404);
                return;
            }

            $existingUser = $this->model->getRequeteOne(
                'SELECT path_image FROM users WHERE id_users = :id',
                [':id' => $id]
            );
            $oldImage = $existingUser['path_image'] ?? null;

            // 3. Doublon email chez un AUTRE utilisateur
            $dupEmail = $this->model->getRequeteOne(
                'SELECT 1 FROM users WHERE email_users = :v AND id_users != :id LIMIT 1',
                [':v' => $email, ':id' => $id]
            );
            if ($dupEmail !== null) {
                $this->respond(['message' => 'Cet email existe déjà'], 409);
                return;
            }

            // 4. Doublon téléphone chez un AUTRE utilisateur
            $dupPhone = $this->model->getRequeteOne(
                'SELECT 1 FROM users WHERE phone_users = :v AND id_users != :id LIMIT 1',
                [':v' => $phone, ':id' => $id]
            );
            if ($dupPhone !== null) {
                $this->respond(['message' => 'Ce numéro de téléphone existe déjà'], 409);
                return;
            }

            try {
                $pathImage = $this->uploadImage('image');
            } catch (\RuntimeException $e) {
                $this->respond(['message' => $e->getMessage()], 400);
                return;
            }

            $userData = [
                'nom_users'    => $data['nom'],
                'prenom_users' => $data['prenom'],
                'phone_users'  => $phone,
                'role_id'      => $data['role_id'],
                'genre'        => $data['genre'],
                'email_users'  => $email,
                'cni_users'    => trim((string) ($data['cni_users'] ?? '')) ?: null,
            ];
            if ($pathImage !== null) {
                $userData['path_image'] = $pathImage;
            }

            $updated = $this->model->updateData('users',
                ['id_users' => $id],
                $userData
            );

            if (!$updated) {
                $this->removeUploadedImage($pathImage);
                $this->respond(['message' => 'Failed to update user'], 500);
                return;
            }

            if ($pathImage !== null && $oldImage !== $pathImage) {
                $this->removeUploadedImage($oldImage);
            }

            $this->respond(['message' => 'User updated successfully']);

        } catch (\PDOException $e) {
            $this->removeUploadedImage($pathImage);
            if ($e->getCode() === '23000') {
                $this->respond(['message' => 'Email ou téléphone déjà utilisé'], 409);
                return;
            }
            error_log($e->getMessage());
            $this->respond(['message' => 'Erreur base de données'], 500);
        } catch (\Throwable $e) {
            $this->removeUploadedImage($pathImage);
            error_log($e->getMessage());
            $this->respond(['message' => 'Erreur serveur'], 500);
        }
    }

     private function ChangeStatus(): void
    {
        try {
            $authId = $this->requireAuthenticatedUserId();
            if ($authId === null) {
                return;
            }

            $data = $this->readJsonBody();
            $required = ['id', 'statut_users'];
            if (!$this->hasRequiredFields($data, $required)) {
                $this->respond(['message' => 'Invalid input'], 400);
                return;
            }

            $id      = (int) $data['id'];
            $current = (int) $data['statut_users'];

            if ($id <= 0) {
                $this->respond(['message' => 'ID invalide'], 400);
                return;
            }

            if ($current !== 0 && $current !== 1) {
                $this->respond(['message' => 'Statut invalide'], 400);
                return;
            }

            if ($id === $authId) {
                $this->respond(['message' => 'Vous ne pouvez pas modifier votre propre statut'], 403);
                return;
            }

            if (!$this->model->exists('users', ['id_users' => $id])) {
                $this->respond(['message' => 'Utilisateur introuvable'], 404);
                return;
            }

            $newStatus = $current === 1 ? 0 : 1;

            $updated = $this->model->updateData('users', ['id_users' => $id], ['statut_users' => $newStatus]);
            if (!$updated) {
                $this->respond(['message' => 'Failed to update status'], 500);
                return;
            }

            $this->respond([
                'message' => $newStatus === 0
                    ? 'Utilisateur désactivé avec succès'
                    : 'Utilisateur activé avec succès',
            ]);

        } catch (\Throwable $e) {
            error_log($e->getMessage());
            $this->respond(['message' => 'Erreur serveur'], 500);
        }
    }

    // private function updateUser(): void
    // {
    //     // $data = $this->readJsonBody();
    //     $required = ['id', 'nom', 'prenom', 'phone', 'email', 'role_id', 'genre'];
    //     if (!$this->hasRequiredFields($data, $required)) {
    //         $this->respond(['message' => 'Invalid input'], 400);
    //         return;
    //     }

    //     $updated = $this->model->updateData('users',
    //         ['id_users' => $data['id']],
    //         [
    //             'nom_users' => $data['nom'],
    //             'prenom_users' => $data['prenom'],
    //             'phone_users' => $data['phone'],
    //             'role_id' => $data['role_id'],
    //             'genre' => $data['genre'],
    //             'email_users' => $data['email'],
    //         ]
    //     );
    //     if (!$updated) {
    //         $this->respond(['message' => 'Failed to update user'], 500);
    //         return;
    //     }

    //     $this->respond(['message' => 'User updated successfully']);
    // }

    private function deleteUser(): void
    {
        $data = $this->readJsonBody();
        if (!$this->hasRequiredFields($data, ['id'])) {
            $this->respond(['message' => 'Invalid input'], 400);
            return;
        }

        $deleted = $this->model->deleteData('users', ['id_users' => $data['id']]);
        if (!$deleted) {
            $this->respond(['message' => 'Failed to delete user'], 500);
            return;
        }

        $this->respond(['message' => 'User deleted successfully']);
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
