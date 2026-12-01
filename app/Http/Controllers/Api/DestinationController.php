<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Destination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DestinationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:150']]);
        $search = trim($validated['search'] ?? '');

        return response()->json(Destination::query()
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%");
            }))
            ->orderBy('name')->orderBy('id')->get());
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['worker', 'admin'], true), 403);

        foreach (['name', 'city', 'address'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => trim($request->input($field))]);
            }
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:80'],
            'address' => [
                'required', 'string', 'max:150',
                Rule::unique('destinations', 'address')->where('city', $request->input('city')),
            ],
        ], ['address.unique' => 'Questo indirizzo e gia presente per la localita indicata.']);

        return response()->json(Destination::query()->create($validated)->refresh(), 201);
    }
}
