<?php

declare(strict_types=1);

namespace App\Http\Controllers\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowTransaction;
use App\Models\Escrow\TransactionAttachment;
use App\Services\Escrow\AuditLogger;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvidenceController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function store(Request $request, EscrowTransaction $transaction): RedirectResponse
    {
        $user = $request->user();

        $isParty = $transaction->parties()->where('user_id', $user->id)->exists()
            || (int) $transaction->created_by === (int) $user->id;

        abort_unless($isParty, 403);

        $validated = $request->validate([
            'description' => ['nullable', 'string', 'max:1000'],
            'category' => ['required', 'in:EVIDENCE,DELIVERY,AGREEMENT,OTHER'],
            'document' => ['required', 'file', 'max:'.(int) config('escrow.uploads.max_kilobytes')],
        ]);

        $file = $request->file('document');

        if (! in_array(strtolower($file->getClientOriginalExtension()), (array) config('escrow.uploads.allowed_mimes'), true)) {
            return back()->withErrors(['document' => 'This file type is not accepted.']);
        }

        $path = $file->storeAs(
            config('escrow.uploads.directory').'/transactions/'.$transaction->id,
            now()->getTimestampMs().'-'.$file->getClientOriginalName(),
            config('escrow.uploads.disk'),
        );

        $attachment = $transaction->attachments()->create([
            'uploaded_by' => $user->id,
            'category' => $validated['category'],
            'document_path' => $path,
            'document_name' => $file->getClientOriginalName(),
            'document_mime' => $file->getMimeType() ?: 'application/octet-stream',
            'document_size' => (int) $file->getSize(),
            'description' => $validated['description'] ?? null,
        ]);

        $this->audit->log('escrow.evidence.uploaded', $attachment, null, null, null, $user);

        return back()->with('status', 'Evidence uploaded.');
    }

    public function download(Request $request, EscrowTransaction $transaction, TransactionAttachment $attachment): StreamedResponse
    {
        abort_unless((int) $attachment->escrow_transaction_id === (int) $transaction->id, 404);

        $user = $request->user();
        $isParty = $transaction->parties()->where('user_id', $user->id)->exists()
            || (int) $transaction->created_by === (int) $user->id;

        abort_unless($isParty || $user->isStaff(), 403, 'Only transaction parties can access attachments.');

        abort_unless(\Illuminate\Support\Facades\Storage::disk(config('escrow.uploads.disk'))->exists($attachment->document_path), 404);

        $this->audit->log('escrow.evidence.downloaded', $attachment, null, null, null, $user);

        return \Illuminate\Support\Facades\Storage::disk(config('escrow.uploads.disk'))->download(
            $attachment->document_path,
            $attachment->document_name,
            ['Content-Type' => $attachment->document_mime],
        );
    }
}
