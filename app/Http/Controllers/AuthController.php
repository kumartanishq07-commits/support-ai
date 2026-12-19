<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Sign up a new company: creates the tenant, its owner and the widget key. */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        [$tenant, $user] = DB::transaction(function () use ($data) {
            $tenant = Tenant::create(['name' => $data['company']]);

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],   // hashed by the model cast
                'tenant_id' => $tenant->id,
                'role' => 'owner',
            ]);

            return [$tenant, $user];
        });

        return response()->json($this->session($user, $tenant), 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }

        return response()->json($this->session($user, $user->tenant));
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => $user->only('id', 'name', 'email', 'role'),
            'tenant' => $this->tenantPayload($user->tenant),
        ]);
    }

    private function session(User $user, Tenant $tenant): array
    {
        return [
            'token' => $user->createToken('agent-inbox')->plainTextToken,
            'user' => $user->only('id', 'name', 'email', 'role'),
            'tenant' => $this->tenantPayload($tenant),
        ];
    }

    private function tenantPayload(Tenant $tenant): array
    {
        $base = rtrim(config('app.url'), '/');

        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'widget_key' => $tenant->widget_key,
            'embed_snippet' => '<script src="'.$base.'/widget.js" data-key="'.$tenant->widget_key.'" defer></script>',
            'tokens_used_this_month' => $tenant->tokensUsedThisMonth(),
            'token_limit' => $tenant->tokenLimit(),
        ];
    }
}
