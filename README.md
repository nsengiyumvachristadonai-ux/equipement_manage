# restapibackend

## Structure

- `api/auth.php`: public sign-in endpoint.
- `api/users.php` and `api/equipement.php`: protected API entry points.
- `controllers/`: HTTP request handling and CRUD behavior.
- `models/Model.php`: reusable PDO CRUD operations.
- `models/AuthService.php`: password verification and stateless signed-token validation.
- `config/databases.php`: MySQL PDO connection.

## Authentication

`POST /api/auth` accepts JSON containing `email` and `password`. It returns a signed Bearer token that expires after 8 hours. No token table is used; the token is validated using an HMAC signature and the account is checked against the `users` table on each protected request.

The server needs one private signing secret; this is **not** an authentication token and is never sent to the browser. The API first reads `REST_API_TOKEN_SECRET`. If Apache does not have that environment variable, it reads `config/token_secret.php`. Keep this secret private and never commit it. To generate a 64-character hexadecimal secret:

```powershell
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Set the generated value as a Windows environment variable available to Apache, or place it in the ignored local file `config/token_secret.php` with this content:

```php
<?php
return 'PASTE_THE_GENERATED_SECRET_HERE';
```

The local secret file is excluded from Git. The authentication endpoints return an error if neither source provides a secret of at least 32 characters.

The API cannot access browser `localStorage`; that must be done by the frontend. After a successful login, store the returned `token`:

```javascript
localStorage.setItem('auth_token', response.token);
```

Send it with every request to `/api/users` or `/api/equipement`:

```javascript
const token = localStorage.getItem('auth_token');
fetch('/api/users', {
  headers: { Authorization: `Bearer ${token}` }
});
```

To log out, remove it in the frontend:

```javascript
localStorage.removeItem('auth_token');
```

Since tokens are stateless, removing a token from local storage does not invalidate a stolen copy; it remains valid until its 8-hour expiration. `localStorage` is also accessible to JavaScript, so protect the frontend against cross-site scripting (XSS).

Legacy SHA-256 password hashes are verified at sign-in and upgraded to `password_hash()` after successful authentication.

## Users API

- `GET /api/users` — list active users.
- `GET /api/users?id=1` — get one user.
- `POST /api/users` — create a user; JSON fields: `nom`, `prenom`, `phone`, `email`, `password`, `status`.
- `PUT /api/users` — update a user; JSON fields: `id`, `nom`, `prenom`, `phone`, `email`, `status`.
- `DELETE /api/users` — delete a user; JSON field: `id`.

All of these endpoints require `Authorization: Bearer <token>`.
