<?php

declare(strict_types=1);

namespace Tests\Support\Abac;

use App\Authorization\Abilities;
use App\Authorization\Contracts\AccessSubject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Test fixture: how controllers use the module.
 */
class DocumentController
{
    public function index(Request $request, Abilities $abilities): JsonResponse
    {
        $user = $request->user();
        $subject = $user instanceof AccessSubject ? $user : null;
        $documents = Document::query()->whereAccessible($subject, 'view')->orderBy('id')->get();
        $can = $abilities->forMany($subject, $documents, ['update', 'delete', 'share']);

        return response()->json([
            'data' => $documents->map(fn (Document $d) => ['id' => $d->id, 'title' => $d->title, 'can' => $can[$d->id] ?? []])->values(),
            'total' => $documents->count(),
        ]);
    }

    public function show(Document $document): JsonResponse
    {
        Gate::authorize('view', $document);

        return response()->json(['data' => ['id' => $document->id, 'title' => $document->title]]);
    }

    public function update(Request $request, Document $document): JsonResponse
    {
        Gate::authorize('update', $document);
        $document->update(['title' => (string) $request->string('title')]);

        return response()->json(['data' => ['id' => $document->id, 'title' => $document->title]]);
    }

    public function destroy(Document $document): Response
    {
        Gate::authorize('delete', $document);
        $document->delete();

        return response()->noContent();
    }
}
