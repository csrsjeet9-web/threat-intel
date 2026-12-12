<?php

declare(strict_types=1);

namespace Tests\Support\Abac;

use Illuminate\Http\JsonResponse;

/**
 * Test fixture: a controller that forgot to authorize. The architecture test must flag it.
 */
class UnguardedController
{
    public function show(Document $document): JsonResponse
    {
        // $this->authorize('view', $document);   (a comment does not count)
        return response()->json(['data' => $document->toArray()]);
    }
}
