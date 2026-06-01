<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Services\ProfileExtractor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

class ExtractProfileController extends Controller
{
    public function __invoke(Request $request, Contact $contact, ProfileExtractor $extractor): JsonResponse
    {
        abort_unless($contact->user_id === $request->user()?->id, 404);

        try {
            $profile = $extractor->extract($contact->description);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Profile extraction failed. Please try again later.',
            ], 502);
        }

        $contact->update([
            'extracted_profile' => $profile,
        ]);

        return response()->json([
            'data' => $contact->refresh(),
        ]);
    }
}
