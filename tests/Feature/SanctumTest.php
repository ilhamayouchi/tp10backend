<?php

namespace Tests\Feature;

use App\Models\{User, Role, Order, Client};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SanctumTest extends TestCase
{
    use RefreshDatabase;

    private function register(): string
    {
        return $this->postJson('/api/auth/register', [
            'name'=>'Alice', 'email'=>'alice@example.test', 'role'=>'ADMIN',
            'password'=>'Secret123!', 'password_confirmation'=>'Secret123!',
        ])->assertCreated()->assertJsonPath('token_type', 'Bearer')->json('access_token');
    }

    public function test_login_profile_and_revocation_only_for_current_device(): void
    {
        $first = $this->register();
        $login = ['email'=>'alice@example.test', 'device_name'=>'phone'];
        $this->postJson('/api/auth/login', $login + ['password'=>'wrong'])->assertUnauthorized();
        $token = $this->postJson('/api/auth/login', $login + ['password'=>'Secret123!'])
            ->assertOk()->json('access_token');
        $this->withToken($token)->getJson('/api/auth/me')->assertOk()
            ->assertJsonPath('roles.0.name', 'USER')->assertJsonMissingPath('password');
        $this->postJson('/api/auth/logout')->assertOk();
        auth()->forgetGuards();
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->withToken($first)->getJson('/api/auth/me')->assertOk();
    }

    public function test_guest_and_user_permissions(): void
    {
        $this->getJson('/api/products')->assertOk();
        $this->getJson('/api/orders')->assertUnauthorized();
        $this->withToken($this->register())->postJson('/api/products')->assertForbidden();
        $this->getJson('/api/clients')->assertForbidden();
    }

    public function test_owner_filter_and_admin_update(): void
    {
        $this->withToken($this->register());
        $user = User::firstOrFail();
        $other = Client::create(['first_name'=>'B','last_name'=>'C','email'=>'b@example.test']);
        $order = Order::create(['client_id'=>$other->id,'total_amount'=>10]);
        $mine = Order::create(['client_id'=>$user->client_id,'total_amount'=>15]);
        $this->getJson('/api/orders')->assertJsonCount(1,'data')->assertJsonPath('data.0.id',$mine->id);
        $this->getJson('/api/orders/'.$mine->id)->assertOk();
        $this->getJson('/api/orders/'.$order->id)->assertForbidden();
        $this->postJson('/api/orders',['client_id'=>$other->id])->assertForbidden();
        $this->putJson('/api/orders/'.$mine->id,['status'=>'paid'])->assertForbidden();
        auth()->forgetGuards();
        $user->roles()->attach(Role::whereName('ADMIN')->firstOrFail());
        $this->withToken($user->createToken('admin',['order:update'])->plainTextToken)
            ->putJson('/api/orders/'.$order->id,['status'=>'paid'])->assertOk()->assertJsonPath('data.status','paid');
    }

    public function test_policy_and_abilities_are_both_required(): void
    {
        $this->register();
        $user = User::firstOrFail();
        $this->withToken($user->createToken('limited',['order:view'])->plainTextToken)
            ->postJson('/api/orders')->assertForbidden();
        auth()->forgetGuards();
        $this->withToken($user->createToken('broad',['*'])->plainTextToken)
            ->postJson('/api/products')->assertForbidden();
    }

    public function test_invalid_requests_and_throttle(): void
    {
        $this->postJson('/api/auth/register',[])->assertUnprocessable();
        for ($i=0; $i<5; $i++) {
            $this->postJson('/api/auth/login',[])->assertUnprocessable();
        }
        $this->postJson('/api/auth/login',[])->assertStatus(429);
    }
}
