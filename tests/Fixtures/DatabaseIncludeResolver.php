<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use MarkupCarve\Carve\Include\IncludeFailure;
use MarkupCarve\Carve\Include\IncludeRequest;
use MarkupCarve\Carve\Include\IncludeResolver;
use MarkupCarve\Carve\Include\IncludeResponse;
use MarkupCarve\Tempest\IncludeCacheKeyProvider;

final class DatabaseIncludeResolver implements IncludeResolver, IncludeCacheKeyProvider
{
    public int $cacheKeyCalls = 0;

    /**
     * @param array<string, string> $documents
     * @param string $version
     * @param bool $changeVersionOnResolve
     */
    public function __construct(
        public array $documents = ['chapter' => '# Database chapter'],
        public string $version = '1',
        public bool $changeVersionOnResolve = false,
    ) {
    }

    public function resolve(IncludeRequest $request): IncludeResponse
    {
        if ($this->changeVersionOnResolve) {
            $this->version = '2';
        }

        $path = $request->path;
        if (!isset($this->documents[$path])) {
            return new IncludeResponse(failure: IncludeFailure::NotFound);
        }

        return new IncludeResponse(text: $this->documents[$path], id: 'db:' . $path);
    }

    public function includeCacheKey(array $dependencies): string
    {
        $this->cacheKeyCalls++;

        return $this->version;
    }
}
