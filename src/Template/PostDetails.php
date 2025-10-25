<?php

namespace silverorange\DevTest\Template;

use silverorange\DevTest\Context;

class PostDetails extends Layout
{
    protected function renderPage(Context $context): string
    {

        $post = $context->post ?? null;

        // If post not found
        if (!$post) {
            return <<<HTML
                <main class="post-details">
                    <h1>Post Not Found</h1>
                    <p>The requested post could not be found or is not published.</p>
                </main>
                HTML;
        }

        $title = htmlspecialchars($post->title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $author = htmlspecialchars($post->author_name ?? 'Unknown', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $created = $post->created_at ?? '';
        $body = $post->body_sanitized ?? '';

        $dateHtml = $created ? " &middot; <time datetime=\"{$created}\">{$created}</time>" : '';

        return <<<HTML
        <main class="posts-index">
            <article class="post-card">
                <header>
                    <h2>{$title}</h2>
                    <div class="post-card-meta">By {$author}{$dateHtml}</div>
                </header>
                <section class="post-body">
                    {$body}
                </section>
            </article>
        </main>
        HTML;
    }
}
