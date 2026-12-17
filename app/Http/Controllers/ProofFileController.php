<?php

namespace App\Http\Controllers;

use App\Models\BookingCancellation;
use App\Models\Payment;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class ProofFileController extends Controller
{
    public const DISK = 'local';

    public function paymentProof(Payment $payment): Response
    {
        $payment->loadMissing('booking');

        $this->authorizeFor($payment->booking?->user_id);

        return $this->serve($payment->proof_image);
    }

    public function refundProof(BookingCancellation $cancellation): Response
    {
        $cancellation->loadMissing('booking');

        $this->authorizeFor($cancellation->booking?->user_id);

        return $this->serve($cancellation->refund_proof_image);
    }

    public static function delete(?string $path): void
    {
        if (blank($path)) {
            return;
        }

        Storage::disk(self::DISK)->delete($path);
        Storage::disk('public')->delete($path);
    }

    private function authorizeFor(?int $ownerId): void
    {
        $user = Auth::user();

        abort_unless($user && ($user->isStaff() || $user->id === $ownerId), 403);
    }

    private function serve(?string $path): Response
    {
        abort_if(blank($path), 404);

        foreach ([self::DISK, 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return response()->file(Storage::disk($disk)->path($path), [
                    'Cache-Control' => 'private, max-age=600',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }
        }

        abort(404);
    }
}
