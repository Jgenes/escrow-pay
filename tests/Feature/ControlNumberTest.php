<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('users can generate one permanent 12-digit control number', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('control-numbers.show'))
        ->assertOk()
        ->assertSee('Generate my personal number')
        ->assertSee('not a GePG, Selcom, bank, or mobile-money bill control number');

    $this->post(route('control-numbers.store'))
        ->assertRedirect(route('control-numbers.show'))
        ->assertSessionHas('control_number_notice');

    $controlNumber = $user->fresh()->control_number;

    expect(strlen($controlNumber))->toBe(12)
        ->and(ctype_digit($controlNumber))->toBeTrue();
    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'control_number' => $controlNumber,
    ]);

    $this->post(route('control-numbers.store'))
        ->assertRedirect(route('control-numbers.show'));

    expect($user->fresh()->control_number)->toBe($controlNumber);
});

test('different users receive unique personal control numbers', function () {
    $firstUser = User::factory()->create();
    $secondUser = User::factory()->create();

    $this->actingAs($firstUser)->post(route('control-numbers.store'));
    $this->actingAs($secondUser)->post(route('control-numbers.store'));

    expect($firstUser->fresh()->control_number)
        ->not->toBe($secondUser->fresh()->control_number);
});

test('control number routes require authentication', function () {
    $this->get(route('control-numbers.show'))->assertRedirect(route('login'));
    $this->post(route('control-numbers.store'))->assertRedirect(route('login'));
});
