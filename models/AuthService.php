<?php

class AuthService
{
    private PDO $db;
    private string $tokenSecret;

    public function __construct(PDO $db, string $tokenSecret)
    {
        if (strlen($tokenSecret) < 32) {
            throw new RuntimeException('REST_API_TOKEN_SECRET must contain at least 32 characters.');
        }

        $this->db = $db;
        $this->tokenSecret = $tokenSecret;
    }

    public static function getSigningSecret(): string
    {
        $secret = getenv('REST_API_TOKEN_SECRET');
        if (!is_string($secret) || $secret === '') {
            $secretFile = __DIR__ . '/../config/token_secret.php';
            if (is_file($secretFile)) {
                $secret = require $secretFile;
            }
        }

        if (!is_string($secret) || strlen($secret) < 32) {
            throw new RuntimeException(
                'Configure REST_API_TOKEN_SECRET or create config/token_secret.php with at least 32 characters.'
            );
        }

        return $secret;
    }

    
    public function login(string $email, string $password): array
    {
        // 1. Rechercher l'utilisateur par son email
        $statement = $this->db->prepare(
    'SELECT u.id_user, u.nom_user, u.prenom_user, u.email, u.password,
            u.role_id, u.telephone, u.path_image, u.statut, u.date_action,
            u.fait_par, u.genre,
            r.description AS role_name,
            fp.nom_user AS fait_par_nom,
            fp.prenom_user AS fait_par_prenom
     FROM users u
     LEFT JOIN roles r ON u.role_id = r.id_role
     LEFT JOIN users fp ON u.fait_par = fp.id_user
     WHERE u.email_user = :email
     LIMIT 1'
);

        $statement->execute([':email' => $email]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);

        // 2. Vérifier si l'utilisateur existe
        if ($user === false) {
            return [
                'success' => false,
                'message' => 'Utilisateur introuvable.'
            ];
        }

        // 3. Vérifier le mot de passe
        if (!$this->verifyPassword($password, $user['password'])) {
            return [
                'success' => false,
                'message' => 'Mot de passe incorrect.'
            ];
        }

        // 4. Vérifier le statut du compte
        if ((int) $user['statut'] !== 1) {
            return [
                'success' => false,
                'message' => 'Votre compte est désactivé. Veuillez contacter l\'administrateur.'
            ];
        }

        // 5. Mettre à niveau le hash si nécessaire
        $this->upgradePasswordHash($user, $password);

        // 6. Générer le token JWT
        $issuedAt = time();
        $expiresAt = $issuedAt + 8 * 60 * 60;

        $token = $this->createToken(
            (int) $user['id_user'],
            $issuedAt,
            $expiresAt,
            $user['path_image'],
            $user['cni_users']
        );

        return [
            'success' => true,
            'message' => 'Connexion réussie.',
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => 8 * 60 * 60,
            'expires_at' => gmdate('Y-m-d H:i:s', $expiresAt) . ' UTC',
            'user' => [
                'id_user' => $user['id_user'],
                'nom_user' => $user['nom_users'],
                'prenom_user' => $user['prenom_user'],
                'email_user' => $user['email_user'],
                'role_id' => $user['role_id'],
                'telephone' => $user['telephone'],
                'path_image' => $user['path_image'],
                'statut' => $user['statut'],
                'date_creation' => $user['date_action'],
                'fait_par' => $user['fait_par'],
                'genre' => $user['genre'],
                'role_name' => $user['role_name'],
                'fait_par_nom' => $user['fait_par_nom'],
                'fait_par_prenom' => $user['fait_par_prenom'],
            ],
        ];
    }


    public function getAuthenticatedUser(): ?array
    {
        $token = $this->getBearerToken();
        if ($token === null) {
            return null;
        }

        $claims = $this->verifyToken($token);
        if ($claims === null) {
            return null;
        }

        $statement = $this->db->prepare(
            'SELECT u.id_user, u.nom_user, u.prenom_user, u.email, u.role_id, u.path_image, u.statut,
            u.date_action, u.fait_par, u.genre, r.description AS role_name, fp.nom_user AS fait_par_nom,
            fp.prenom_user AS fait_par_prenom
             FROM users u
             JOIN roles r ON u.role_id = r.id_role
             JOIN users fp ON u.fait_par = fp.id_user
             WHERE u.id_user = :id AND u.statut_user = 1
             LIMIT 1'
        );
        $statement->execute([':id' => $claims['sub']]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);

        return $user === false ? null : $user;
    }

    private function createToken(
        int $userId,
        int $issuedAt,
        int $expiresAt,
        ?string $pathImage,
        ?string $cni
    ): string
    {
        $header = $this->base64UrlEncode(json_encode(
            ['typ' => 'JWT', 'alg' => 'HS256'],
            JSON_THROW_ON_ERROR
        ));
        $payload = $this->base64UrlEncode(json_encode([
            'iss' => 'restapibackend',
            'sub' => $userId,
            'iat' => $issuedAt,
            'exp' => $expiresAt,
            'path_image' => $pathImage,
            'cni_users' => $cni,
        ], JSON_THROW_ON_ERROR));
        $unsignedToken = $header . '.' . $payload;
        $signature = hash_hmac('sha256', $unsignedToken, $this->tokenSecret, true);

        return $unsignedToken . '.' . $this->base64UrlEncode($signature);
    }

    private function verifyToken(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;
        $header = json_decode($this->base64UrlDecode($encodedHeader), true);
        $claims = json_decode($this->base64UrlDecode($encodedPayload), true);
        $signature = $this->base64UrlDecode($encodedSignature);

        if (
            !is_array($header)
            || ($header['alg'] ?? null) !== 'HS256'
            || !is_array($claims)
            || ($claims['iss'] ?? null) !== 'restapibackend'
            || !isset($claims['sub'], $claims['iat'], $claims['exp'])
            || !is_numeric($claims['sub'])
            || !is_int($claims['iat'])
            || !is_int($claims['exp'])
            || (int) $claims['sub'] < 1
            || $claims['iat'] > time()
            || $claims['exp'] <= time()
            || $claims['exp'] <= $claims['iat']
        ) {
            return null;
        }

        $expectedSignature = hash_hmac(
            'sha256',
            $encodedHeader . '.' . $encodedPayload,
            $this->tokenSecret,
            true
        );
        if (!hash_equals($expectedSignature, $signature)) {
            return null;
        }

        $claims['sub'] = (int) $claims['sub'];

        return $claims;
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? '' : $decoded;
    }

    private function getBearerToken(): ?string
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        $authorization = $headers['Authorization'] ?? $headers['authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '';

        if (!preg_match('/^Bearer\s+([a-zA-Z0-9_-]+\.[a-zA-Z0-9_-]+\.[a-zA-Z0-9_-]+)$/', trim($authorization), $matches)) {
            return null;
        }

        return $matches[1];
    }

    private function verifyPassword(string $password, string $storedHash): bool
    {
        if (password_get_info($storedHash)['algo'] !== null) {
            return password_verify($password, $storedHash);
        }

        return preg_match('/^[a-f0-9]{64}$/i', $storedHash) === 1
            && hash_equals(strtolower($storedHash), hash('sha256', $password));
    }

    private function upgradePasswordHash(array $user, string $password): void
    {
        if (password_get_info($user['password'])['algo'] !== null) {
            return;
        }

        $statement = $this->db->prepare(
            'UPDATE users SET password = :new_password
             WHERE id_users = :id AND password = :old_password'
        );
        $statement->execute([
            ':new_password' => password_hash($password, PASSWORD_DEFAULT),
            ':id' => $user['id_user'],
            ':old_password' => $user['password'],
        ]);
    }
}
