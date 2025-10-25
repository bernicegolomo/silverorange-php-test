<?php

namespace silverorange\DevTest\Controller;

use silverorange\DevTest\Context;
use silverorange\DevTest\Model\Post;
use silverorange\DevTest\Template;
use silverorange\DevTest\Config;
use silverorange\DevTest\Database;
use HTMLPurifier;
use HTMLPurifier_Config;

class PostIndex extends Controller
{
    /**
     * @var array<Post>
     */
    private array $posts = [];

    public function getContext(): Context
    {
        $context = new Context();
        $context->title = 'Posts';
        $context->posts = $this->posts; 
        $context->content = strval(count($this->posts));
        return $context;
    }

    public function getTemplate(): Template\Template
    {
        return new Template\PostIndex();
    }

    protected function loadData(): void
    {
        // TODO: Load posts from database here.
        //$this->posts = [];

        // connect to DB
        $config = new Config();
        $pdo = (new Database($config->dsn))->getConnection();

        // load published posts (created_at <= now()) in reverse chronological order
        $sql = <<<'SQL'
            SELECT p.id, p.title, p.body, p.created_at, p.modified_at, p.author,
                COALESCE(a.full_name) AS author_name
            FROM posts p
            LEFT JOIN authors a ON p.author = a.id
            WHERE p.created_at <= now()
            ORDER BY p.created_at DESC
            SQL;
            

        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Preprocess: escape HTML safely
        $this->posts = array_map(function ($row) {
            $post = [];
            $post['id'] = htmlspecialchars($row['id'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $post['title'] = htmlspecialchars($row['title'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); // safe for listing
            $post['author_name'] = htmlspecialchars($row['author_name'] ?? 'Unknown', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $post['created_at'] = $row['created_at'] ?? '';
            // optional excerpt (strip markdown/html and truncate)
            $excerpt = strip_tags((string)$row['body']);
            $post['excerpt'] = mb_substr(preg_replace('/\s+/u', ' ', $excerpt), 0, 200);
            return $post;
        }, $rows);

        $this->posts = array_map(function ($row) {
            return [
                'id' => $row['id'] ?? '',
                'title' => $row['title'] ?? '',
                'author_name' => $row['author_name'] ?? 'Unknown',
                'created_at' => $row['created_at'] ?? '',
                'excerpt' => mb_substr(strip_tags($row['body'] ?? ''), 0, 200),
            ];
        }, $rows);


    }
    
}
