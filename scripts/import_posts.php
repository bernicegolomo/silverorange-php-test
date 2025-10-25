<?php
// scripts/import_posts.php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use silverorange\DevTest\Config;
use silverorange\DevTest\Database;

/** Usage: php scripts/import_posts.php [data_dir] */

$dataDir = $argv[1] ?? __DIR__ . '/../data';
$dataDir = rtrim($dataDir, DIRECTORY_SEPARATOR);

// Load DB config and connect
$config = new Config();
$pdo = (new Database($config->dsn))->getConnection();

// Utility Functions

function isNonEmptyFile(string $path): bool {
    return is_readable($path) && filesize($path) > 0;
}

function isValidUuid(string $uuid): bool {
    return (bool) preg_match(
        '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
        $uuid
    );
}

function sanitizeTitle(string $title): string {
    $title = trim($title);
    $title = preg_replace('/[\x00-\x1F\x7F]+/u', '', $title);
    $title = strip_tags($title);
    return mb_substr(preg_replace('/\s+/u', ' ', $title), 0, 255);
}

function sanitizeBodyMarkdown(string $body): string {
    $body = preg_replace('/\x00+/u', '', $body);
    $max = 200_000;
    return mb_strlen($body) > $max ? mb_substr($body, 0, $max) : $body;
}

// SQL Statements
$insertSql = <<<'SQL'
INSERT INTO posts (id, title, body, created_at, modified_at, author)
VALUES (:id, :title, :body, :created_at, :modified_at, :author)
ON CONFLICT (id) DO UPDATE SET
  title = EXCLUDED.title,
  body = EXCLUDED.body,
  created_at = EXCLUDED.created_at,
  modified_at = EXCLUDED.modified_at,
  author = EXCLUDED.author
SQL;

$checkAuthorSql = 'SELECT 1 FROM authors WHERE id = :author LIMIT 1';
$existsSql = 'SELECT 1 FROM posts WHERE id = :id LIMIT 1';

$insertStmt = $pdo->prepare($insertSql);
$checkAuthorStmt = $pdo->prepare($checkAuthorSql);
$existsStmt = $pdo->prepare($existsSql);

// Process JSON Files
$files = glob($dataDir . '/*.json') ?: [];
$inserted = $updated = $skipped = 0;

foreach ($files as $file) {
    $basename = basename($file);

    if (!isNonEmptyFile($file)) {
        echo "Skipping {$basename} — empty\n";
        $skipped++;
        continue;
    }

    try {
        $data = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    } catch (\JsonException $e) {
        echo "Skipping {$basename} — invalid JSON: " . $e->getMessage() . PHP_EOL;
        $skipped++;
        continue;
    }

    foreach (['id', 'title', 'body', 'author'] as $k) {
        if (empty($data[$k])) {
            echo "Skipping {$basename} — missing required field: {$k}\n";
            $skipped++;
            continue 2;
        }
    }

    if (!isValidUuid((string)$data['id'])) {
        echo "Skipping {$basename} — invalid id format\n";
        $skipped++;
        continue;
    }
    if (!isValidUuid((string)$data['author'])) {
        echo "Skipping {$basename} — invalid author format\n";
        $skipped++;
        continue;
    }

    // Check if author exists
    $checkAuthorStmt->execute([':author' => $data['author']]);
    $authorExists = (bool) $checkAuthorStmt->fetchColumn();
    if (!$authorExists) {
        echo "Skipping {$basename} — author {$data['author']} not found\n";
        $skipped++;
        continue;
    }

    // Determine created/modified timestamps
    $created = isset($data['created_at']) && $data['created_at'] !== ''
        ? (new DateTimeImmutable($data['created_at']))->format('Y-m-d H:i:s')
        : (new DateTimeImmutable())->format('Y-m-d H:i:s');

    $modified = isset($data['modified_at']) && $data['modified_at'] !== ''
        ? (new DateTimeImmutable($data['modified_at']))->format('Y-m-d H:i:s')
        : $created;

    // Check whether post exists before writing (so we can count inserted vs updated)
    $existsStmt->execute([':id' => $data['id']]);
    $existsBefore = (bool) $existsStmt->fetchColumn();

    // Transactional upsert with error handling
    try {
        $pdo->beginTransaction();

        $insertStmt->execute([
            ':id' => $data['id'],
            ':title' => sanitizeTitle((string)$data['title']),
            ':body' => sanitizeBodyMarkdown((string)$data['body']),
            ':created_at' => $created,
            ':modified_at' => $modified,
            ':author' => $data['author'],
        ]);

        $pdo->commit();

        if ($existsBefore) {
            $updated++;
            echo "Updated existing: " . sanitizeTitle((string)$data['title']) . " (id={$data['id']}) from {$basename}\n";
        } else {
            $inserted++;
            echo "Inserted: " . sanitizeTitle((string)$data['title']) . " (id={$data['id']}) from {$basename}\n";
        }
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo "Error processing {$basename}: " . $e->getMessage() . PHP_EOL;
        $skipped++;
    }
}

echo PHP_EOL . "Done. Inserted: {$inserted}, Updated: {$updated}, Skipped: {$skipped}, Total files: " . count($files) . PHP_EOL;
