<?php

namespace App\Http\Controllers;

use App\Http\Requests\IssueTokenRequest;
use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TokenController extends Controller
{
    public function store(IssueTokenRequest $request): JsonResponse
    {
        $email = $request->input('email');
        $password = $request->input('password');

        $user = is_string($email) && is_string($password)
            ? User::where('email', Str::lower($email))->first()
            : null;

        if ($user === null || ! Hash::check($password, $user->password)) {
            return response()->json(['error' => 'invalid_credentials'], 401);
        }

        return response()->json(['token' => ApiToken::issueFor($user)], 201);
    }

    public function destroy(Request $request): Response
    {
        ApiToken::findByPlainText($request->bearerToken())?->delete();

        return response()->noContent();
    }
}
