<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreContactRequest;
use App\Http\Requests\UpdateContactRequest;
use App\Models\Contact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContactController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $contacts = $request->user()
            ->contacts()
            ->latest()
            ->get();

        return response()->json(['data' => $contacts]);
    }

    public function store(StoreContactRequest $request): JsonResponse
    {
        $contact = $request->user()
            ->contacts()
            ->create($request->validated());

        return response()->json(['data' => $contact], 201);
    }

    public function show(Request $request, Contact $contact): JsonResponse
    {
        $this->ensureOwnsContact($request, $contact);

        return response()->json(['data' => $contact]);
    }

    public function update(UpdateContactRequest $request, Contact $contact): JsonResponse
    {
        $this->ensureOwnsContact($request, $contact);

        $contact->update($request->validated());

        return response()->json(['data' => $contact->refresh()]);
    }

    public function destroy(Request $request, Contact $contact): JsonResponse
    {
        $this->ensureOwnsContact($request, $contact);

        $contact->delete();

        return response()->json(status: 204);
    }

    private function ensureOwnsContact(Request $request, Contact $contact): void
    {
        abort_unless($contact->user_id === $request->user()?->id, 404);
    }
}
