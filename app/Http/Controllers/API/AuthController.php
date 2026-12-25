<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\{Client, Role, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Hash};

class AuthController extends Controller
{
    public function register(RegisterRequest $request)
    {
        $data = $request->validated();
        return DB::transaction(function () use ($data) {
            $client = Client::create([
                'first_name' => $data['name'], 'last_name' => '', 'email' => $data['email'],
            ]);
            $user = User::create([
                'name' => $data['name'], 'email' => $data['email'],
                'password' => Hash::make($data['password']), 'client_id' => $client->id,
            ]);
            $user->roles()->attach(Role::whereName('USER')->firstOrFail());
            return $this->issue($user, 'api-token', 201);
        });
    }

    public function login(LoginRequest $request)
    {
        $data = $request->validated();
        $user = User::whereEmail($data['email'])->first();
        if (!$user || !Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Identifiants invalides'], 401);
        }
        return $this->issue($user, $data['device_name']);
    }

    private function issue(User $user, string $device, int $status = 200)
    {
        $abilities = ['order:create', 'order:view'];
        if ($user->hasRole('ADMIN')) {
            $abilities[] = 'order:update';
            $abilities[] = 'admin:write';
        }
        return response()->json([
            'access_token' => $user->createToken($device, $abilities)->plainTextToken,
            'token_type' => 'Bearer',
        ], $status);
    }

    public function me(Request $request)
    {
        return $request->user()->load('roles:id,name');
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Déconnexion réussie']);
    }
}
