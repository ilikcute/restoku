<?php

use App\Models\Category;
use App\Models\DailyClosing;
use App\Models\Product;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Repositories\DailyClosingRepository;
use App\Repositories\RoleRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

test('finding 8: dead code classes are removed', function () {
    expect(class_exists('App\Helpers\ResponseHelper'))->toBeFalse()
        ->and(class_exists('App\Http\Resources\PaginateResource'))->toBeFalse();
});

test('finding 9: system roles cannot be renamed', function () {
    $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $roleRepo = app(RoleRepository::class);

    expect(function () use ($roleRepo, $role) {
        $roleRepo->update($role->id, ['name' => 'super-admin']);
    })->toThrow(Exception::class, 'Cannot rename system roles.');
});

test('finding 11: product slug is preserved when updating non-name fields', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    Permission::findOrCreate('view-products');
    Permission::findOrCreate('edit-products');
    $admin->givePermissionTo(['view-products', 'edit-products']);

    $category = Category::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create(['tenant_id' => $tenant->id]);

    $product = Product::factory()->create([
        'tenant_id' => $tenant->id,
        'category_id' => $category->id,
        'unit_id' => $unit->id,
        'name' => 'Original Burger',
        'slug' => 'original-burger-1234',
        'price' => 25000,
    ]);

    $response = $this->actingAs($admin, 'sanctum')
        ->putJson("/api/v1/products/{$product->id}", [
            'name' => 'Original Burger', // same name
            'price' => 30000,           // updated price
            'category_id' => $category->id,
            'unit_id' => $unit->id,
        ]);

    $response->assertOk();
    $product->refresh();
    expect($product->slug)->toBe('original-burger-1234')
        ->and((float) $product->price)->toBe(30000.0);
});

test('finding 12: daily closing does not block when today shift is open for yesterday closing', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    $yesterday = now()->subDay()->format('Y-m-d');
    $today = now()->format('Y-m-d');

    // Yesterday's closed shift
    Shift::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $admin->id,
        'status' => 'closed',
        'start_time' => $yesterday.' 09:00:00',
        'end_time' => $yesterday.' 22:00:00',
    ]);

    // Today's active open shift (should NOT block yesterday's closing)
    Shift::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $admin->id,
        'status' => 'open',
        'start_time' => $today.' 08:00:00',
    ]);

    $closingRepo = app(DailyClosingRepository::class);
    $closing = $closingRepo->processClosing($tenant->id, $admin->id, [
        'closing_date' => $yesterday,
        'notes' => 'Closing kemarin',
    ]);

    expect($closing)->toBeInstanceOf(DailyClosing::class)
        ->and($closing->closing_date->format('Y-m-d'))->toBe($yesterday);
});
