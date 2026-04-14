<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentResource;
use App\Jobs\GenerateAccountStatement;
use App\Models\Document;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    /**
     * POST /api/v1/documents/statements
     *
     * Queue a PDF statement for a date range. Returns 202 immediately.
     */
    public function requestStatement(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['required', 'date', 'before_or_equal:today'],
            'to'   => ['required', 'date', 'after_or_equal:from', 'before_or_equal:today'],
        ]);

        $user    = auth('api')->user();
        $account = $user->account;

        if (! $account) {
            return response()->json(['message' => 'No account linked to this user.'], 422);
        }

        $document = Document::create([
            'user_id'    => $user->id,
            'account_id' => $account->id,
            'type'       => 'statement',
            'status'     => 'pending',
            'parameters' => $validated,
        ]);

        GenerateAccountStatement::dispatch($document);

        return (new DocumentResource($document))
            ->response()
            ->setStatusCode(202);
    }

    /**
     * GET /api/v1/documents
     *
     * List the authenticated user's documents, newest first.
     */
    public function index(Request $request): JsonResponse
    {
        $documents = auth('api')->user()
            ->documents()
            ->paginate(20);

        return DocumentResource::collection($documents)->response();
    }

    /**
     * GET /api/v1/documents/{document}
     *
     * Single document status/metadata.
     */
    public function show(Document $document): JsonResponse
    {
        $this->authorize('view', $document);

        return (new DocumentResource($document))->response();
    }

    /**
     * GET /api/v1/documents/{document}/download
     *
     * Stream the file to the client. Authorization + expiry checked here.
     */
    public function download(Document $document): StreamedResponse|JsonResponse
    {
        $this->authorize('download', $document);

        if (! $document->isReady()) {
            return response()->json([
                'message' => 'Document is not ready yet.',
                'status'  => $document->status,
            ], 409);
        }

        if ($document->isExpired()) {
            return response()->json(['message' => 'Document link has expired.'], 410);
        }

        $disk = $document->file_disk ?? 'local';
        $path = $document->file_path;

        if (! Storage::disk($disk)->exists($path)) {
            return response()->json(['message' => 'File not found.'], 404);
        }

        $filename = "statement-{$document->parameters['from']}-to-{$document->parameters['to']}.pdf";

        return Storage::disk($disk)->download($path, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }
}
