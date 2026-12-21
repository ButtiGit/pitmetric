<?php

namespace App\Http\Controllers;

use App\Services\StudioBackupExchange;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class StudioBackupController extends Controller
{
    public function __construct(private StudioBackupExchange $exchange) {}

    public function index(): View
    {
        return view('studio.backups.index', $this->exchange->overview());
    }

    public function store(Request $request): RedirectResponse
    {
        $this->exchange->enqueue((int) $request->user()?->getAuthIdentifier());

        return to_route('studio.backups.index')->with('status', __('backups.queued'));
    }

    public function export(Request $request, string $snapshot): RedirectResponse
    {
        $this->exchange->enqueue((int) $request->user()?->getAuthIdentifier(), $snapshot);

        return to_route('studio.backups.index')->with('status', __('backups.queued'));
    }

    public function download(Request $request, string $archive): BinaryFileResponse
    {
        $path = $this->exchange->downloadPath($archive);
        Log::notice('Studio backup archive downloaded', ['actor' => $request->user()?->getAuthIdentifier(), 'id' => $archive]);

        return response()->download($path, 'pitmetric-backup-'.$archive.'.tar', ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store']);
    }

    public function startUpload(Request $request): JsonResponse
    {
        $request->validate(['total' => ['required', 'integer', 'min:1', 'max:'.StudioBackupExchange::MAX_BYTES]]);

        return response()->json(['id' => $this->exchange->startUpload((int) $request->user()?->getAuthIdentifier(), $request->integer('total'))], 201);
    }

    public function chunk(Request $request, string $upload): JsonResponse
    {
        $request->validate(['offset' => ['required', 'integer', 'min:0'], 'chunk' => ['required', 'file', 'max:8192']]);
        $file = $request->file('chunk');
        abort_unless($file instanceof UploadedFile, 422);

        return response()->json($this->exchange->append((int) $request->user()?->getAuthIdentifier(), $upload, $request->integer('offset'), $file));
    }

    public function cancelUpload(Request $request): RedirectResponse
    {
        $this->exchange->cancelUpload((int) $request->user()?->getAuthIdentifier());

        return to_route('studio.backups.index');
    }
}
