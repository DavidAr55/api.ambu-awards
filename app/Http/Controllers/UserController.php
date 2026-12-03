<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;

class UserController extends Controller
{
    /** The people who can be nominated. Employee numbers are credentials, so they are never listed. */
    public function index(): JsonResponse
    {
        return response()->json(['users' => User::orderBy('full_name')->get(['id', 'full_name'])]);
    }
}
