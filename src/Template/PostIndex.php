<?php

namespace silverorange\DevTest\Template;

use silverorange\DevTest\Context;

class PostIndex extends Layout
{
    protected function renderPage(Context $context): string
    {
        //$posts = $context->posts ?? $this->posts ?? [];
        $posts = $context->posts ?? $context->content ?? [];

        
        //return <<<HTML
            //<p>SHOW ALL {$context->content} POSTS HERE</p>
            //HTML;

        // If no posts are available
        if (empty($posts)) {
            return <<<HTML
                <main class="posts-index">
                    <h1>Posts</h1>
                    <p>No published posts available.</p>
                </main>
                HTML;
        }

        $cards = '';
            foreach ($posts as $post) {
                // Escape dynamic content to prevent XSS
                $id = htmlspecialchars($post['id'], ENT_QUOTES, 'UTF-8');
                $title = htmlspecialchars($post['title'], ENT_QUOTES, 'UTF-8');
                $author = htmlspecialchars($post['author_name'], ENT_QUOTES, 'UTF-8');
                $createdAt = htmlspecialchars($post['created_at'] ?? '', ENT_QUOTES, 'UTF-8');

                $cards .= <<<HTML
                    <article class="post-card">
                        <a href="/posts/{$id}" class="post-card-link">
                            <h2>{$title}</h2>
                        </a>
                        <div class="post-card-meta">
                            <span>By {$author}</span>
                HTML;

                if (!empty($createdAt)) {
                    $cards .= " &middot; <time datetime=\"{$createdAt}\">{$createdAt}</time>";
                }

                $cards .= '</div></article>';
            }

            return <<<HTML
                <main class="posts-index">
                    <h1>All Posts</h1>
                    <div class="posts-grid">
                        {$cards}
                    </div>
                </main>
            HTML;

    }
}
