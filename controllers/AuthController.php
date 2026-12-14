
<?php

require_once __DIR__ . '/../models/AuthService.php';

class AuthController
{
    private AuthService $auth;

    public function __construct(PDO $db, string $tokenSecret)
    {
        $this->auth = new AuthService($db, $tokenSecret);
    }

    public function handle(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->respond([
                'success' => false,
                'message' => 'Méthode non autorisée'
            ], 405);
            return;
        }

        $this->login();
    }

    private function login(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);

        // Vérification des champs
        if (
            !is_array($data)
            || !isset($data['email'], $data['password'])
            || !is_string($data['email'])
            || !is_string($data['password'])
            || trim($data['email']) === ''
            || $data['password'] === ''
        ) {
            $this->respond([
                'success' => false,
                'message' => 'Veuillez renseigner votre adresse email et votre mot de passe.'
            ], 400);
            return;
        }

        $email = trim($data['email']);
        $password = $data['password'];

        // Vérification de l'utilisateur et du mot de passe
        $session = $this->auth->login($email, $password);

        if (!($session['success'] ?? false)) {
            $this->respond([
                'success' => false,
                'message' => $session['message'] ?? 'Email ou mot de passe incorrect.'
            ], 401);
            return;
        }

        $this->respond([
            'success' => true,
            'message' => 'Connexion réussie.',
            'data' => $session
        ]);
    }

    private function respond(array $body, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');

        echo json_encode($body, JSON_UNESCAPED_UNICODE);
    }
}
