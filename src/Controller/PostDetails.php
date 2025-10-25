<?php

namespace silverorange\DevTest\Controller;

use silverorange\DevTest\Context;
use silverorange\DevTest\Template;
use silverorange\DevTest\Model\Post;
use silverorange\DevTest\Config;
use silverorange\DevTest\Database;
use League\CommonMark\CommonMarkConverter;
use HTMLPurifier;
use HTMLPurifier_Config;

class PostDetails extends Controller
{
    /**
     * TODO: When this property is assigned in loadData this PHPStan override
     * can be removed.
     *
     * @phpstan-ignore property.unusedType
     */
    private ?Post $post = null;

    public function getContext(): Context
    {
        $context = new Context();

        if ($this->post === null) {
            $context->title = 'Not Found';
            $context->content = "A post with id {$this->params[0]} was not found.";
            $context->post = null;
        } else {
            
            $context->title = $this->post->title ?? 'Post';
            $context->content = (string)($this->post->id ?? $this->params[0]);
            $context->post = $this->post;
        }

        return $context;
    }

    public function getTemplate(): Template\Template
    {
        if ($this->post === null) {
            return new Template\NotFound();
        }

        return new Template\PostDetails();
    }

    public function getStatus(): string
    {
        if ($this->post === null) {
            return $this->getProtocol() . ' 404 Not Found';
        }

        return $this->getProtocol() . ' 200 OK';
    }

    protected function loadData(): void
    {
        // TODO: Load post from database here. $this->params[0] is the post id.

        // Ensure we have a post ID
        if (empty($this->params[0])) {
            $this->post = null;
            return;
        }

        $postId = trim((string)$this->params[0]);
        $config = new Config();
        $pdo = (new Database($config->dsn))->getConnection();

        $sql = <<<'SQL'
            SELECT p.id, p.title, p.body, p.created_at, p.modified_at, p.author,
                   COALESCE(a.full_name) AS author_name
            FROM posts p
            LEFT JOIN authors a ON p.author = a.id
            WHERE p.id = :id
            LIMIT 1
        SQL;

        $stmt = $pdo->prepare($sql);
        $stmt->execute(['id' => $postId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$row) {
            $this->post = null;
            return;
        }

        $post = new Post();
        $post->id = $row['id'] ?? null;
        $post->title = $row['title'] ?? '';
        $post->body = $row['body'] ?? ''; // raw markdown kept
        $post->author = $row['author'] ?? null;
        $post->author_name = $row['author_name'] ?? 'Unknown';
        $post->created_at = $row['created_at'] ?? null;
        $post->modified_at = $row['modified_at'] ?? null;

        // 1) Escaped fields for template use (safe plain text output)
        $post->title_escaped = htmlspecialchars((string)$post->title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $post->author_name_escaped = htmlspecialchars((string)$post->author_name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        // 2) Convert Markdown -> HTML and sanitize for safe rendering
        $converter = new CommonMarkConverter([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
        $html = $converter->convertToHtml((string)$post->body);

        // HTMLPurifier config (tight allow-list)
        $purifierConfig = HTMLPurifier_Config::createDefault();
        $purifierConfig->set('HTML.Allowed', 'p,br,strong,em,a[href|title|rel|target],ul,ol,li,blockquote,pre,code,img[src|alt|title|width|height]');
        $purifierConfig->set('URI.DisableExternalResources', true);
        $purifierConfig->set('URI.DisableResources', true);
        $purifierConfig->set('Attr.AllowedFrameTargets', ['_blank']);
        $purifier = new HTMLPurifier($purifierConfig);

        $post->body_sanitized = $purifier->purify($html);

        $this->post = $post;


    }

    public function handle(): string
    {
        $this->loadData();

        // Pass to template
        return (new Template('postdetails', [
            'post' => $this->post,
        ]))->render();
    }

    private function sanitizeHtml(string $html): string
{
    $allowedTags = ['p','br','ul','ol','li','em','strong','a','pre','code','h1','h2','h3','blockquote','img'];
    $allowedAttrs = ['href','src','alt','title','rel','target'];

    $doc = new \DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8" ?><body>' . $html . '</body>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();

    foreach (['script','style'] as $tag) {
        $nodes = $doc->getElementsByTagName($tag);
        for ($i = $nodes->length - 1; $i >= 0; $i--) {
            $node = $nodes->item($i);
            $node->parentNode->removeChild($node);
        }
    }

    $xpath = new \DOMXPath($doc);
    foreach ($xpath->query('//*') as $node) {
        $tag = $node->nodeName;

        if (!in_array($tag, $allowedTags, true)) {
            while ($node->firstChild) {
                $node->parentNode->insertBefore($node->firstChild, $node);
            }
            $node->parentNode->removeChild($node);
            continue;
        }

        if ($node->hasAttributes()) {
            foreach (iterator_to_array($node->attributes) as $attr) {
                $name = strtolower($attr->nodeName);
                $value = $attr->nodeValue;

                if (strpos($name, 'on') === 0 || !in_array($name, $allowedAttrs, true)) {
                    $node->removeAttribute($name);
                    continue;
                }

                if (in_array($name, ['href','src'], true)) {
                    $lower = strtolower(trim($value));
                    if (strpos($lower, 'javascript:') === 0 || strpos($lower, 'data:') === 0) {
                        $node->removeAttribute($name);
                        continue;
                    }
                }
            }
        }
    }


    $bodyNode = $doc->getElementsByTagName('body')->item(0);
    $out = '';

    if ($bodyNode !== null) {
        foreach ($bodyNode->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
    }

    return $out;

}




    
}
