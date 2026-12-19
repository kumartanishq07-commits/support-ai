<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessDocument;
use App\Models\Document;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class DocumentController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Document::class);

        return response()->json(Document::latest('id')->get());
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Document::class);

        $request->validate([
            'title' => ['nullable', 'string', 'max:150'],
            'file' => [
                'required', 'file', 'max:'.config('support_ai.max_upload_kb'),
                // checked by extension: markdown files are often sniffed as plain text
                function (string $attribute, $value, $fail) {
                    if (! in_array(strtolower($value->getClientOriginalExtension()), ['pdf', 'txt', 'md'], true)) {
                        $fail('Only PDF, TXT and MD files are allowed.');
                    }
                },
            ],
        ]);

        $file = $request->file('file');
        $tenantId = $request->user()->tenant_id;

        $document = Document::create([
            'title' => $request->input('title') ?: $file->getClientOriginalName(),
            'path' => $file->store("documents/{$tenantId}", 'local'),
            'mime' => $file->getMimeType(),
            'status' => 'pending',
        ]);

        // heavy work happens on a queue worker; the request returns immediately
        ProcessDocument::dispatch($document->id, $tenantId);

        return response()->json($document, 202);
    }

    public function destroy(int $id): JsonResponse
    {
        $document = Document::findOrFail($id);   // tenant scope => 404 for other companies' ids

        Gate::authorize('delete', $document);

        Storage::disk('local')->delete($document->path);
        $document->delete();                      // chunks are removed by the foreign key cascade

        return response()->json(['deleted' => true]);
    }
}
