<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Only employees already on the list can sign in, using their employee number. */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_number' => ['required', 'string', 'regex:/^\d{1,10}$/'],
        ]);

        $user = User::where('employee_number', $data['employee_number'])->first();

        if (! $user) {
            throw ValidationException::withMessages(['employee_number' => 'Ese número de empleado no está en la lista']);
        }

        return response()->json([
            'user' => $user->toPublic(),
            'token' => $user->createToken('api')->plainTextToken,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['ok' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $request->user()->toPublic()]);
    }
}
