<?php

require_once __DIR__ . '/../models/Model.php';

class ArticlesController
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
                    $this->getArticle($_GET['id']);
                } else {
                    $this->getArticles();
                }
                return;
            case 'POST':
                $this->createArticle();
                return;
            case 'PUT':
                $this->updateArticle();
                return;
            case 'DELETE':
                $this->deleteArticle();
                return;
            default:
                $this->respond(['message' => 'Method not allowed'], 405);
        }
    }

    private function getArticle($id): void
    {
        $article = $this->model->getOne(
            'articles',
            ['id_articles' => $id],
            ['id_articles', 'nom_article', 'statut']
        );
        $this->respond($article ?: ['message' => 'Article not found']);
    }

    private function getArticles(): void
    {
        $articles = $this->model->getList(
            'articles',
            ['statut' => 1],
            ['id_articles', 'nom_article'],
            ['id_articles' => 'ASC']
        );
        $this->respond($articles);
    }

    private function createArticle(): void
    {
        $data = $this->readJsonBody();
        $required = ['nom_article'];
        if (!$this->hasRequiredFields($data, $required)) {
            $this->respond(['message' => 'Invalid input'], 400);
            return;
        }

        $created = $this->model->create('articles', [
            'nom_article' => $data['nom_article'],
            'statut' => 1,
        ]);
        if ($created === false) {
            $this->respond(['message' => 'Failed to create article'], 500);
            return;
        }

        $this->respond(['message' => 'Article created successfully'], 201);
    }

    private function updateArticle(): void
    {
        $data = $this->readJsonBody();
        $required = ['id', 'nom_article'];
        if (!$this->hasRequiredFields($data, $required)) {
            $this->respond(['message' => 'Invalid input'], 400);
            return;
        }

        $updated = $this->model->updateData('articles',
            ['id_articles' => $data['id']],
            ['nom_article' => $data['nom_article']]
        );
        if (!$updated) {
            $this->respond(['message' => 'Failed to update article'], 500);
            return;
        }

        $this->respond(['message' => 'Article updated successfully']);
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