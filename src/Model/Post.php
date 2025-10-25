<?php

namespace silverorange\DevTest\Model;

class Post
{
    public ?string $id = null;
    public ?string $title = null;
    public ?string $body = null;           
    public ?string $created_at = null;
    public ?string $modified_at = null;
    public ?string $author = null;
    public ?string $author_name = null;

    // explicit escape/sanitized fields
    public ?string $title_escaped = null;
    public ?string $author_name_escaped = null;
    public ?string $body_sanitized = null;
}
