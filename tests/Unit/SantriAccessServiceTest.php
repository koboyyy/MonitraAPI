<?php

use App\Enums\Role;
use App\Models\Asrama;
use App\Models\Kelas;
use App\Models\Santri;
use App\Models\User;
use App\Models\Ustadz;
use App\Models\Wali;
use App\Services\SantriAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('AC-02.5 filters santri scope for every role', function (Role $role, array $expectedNis) {
    $user = User::factory()->create(['role' => $role]);
    $ustadz = Ustadz::factory()->for($user)->create();
    $assignedClass = Kelas::factory()->create();
    $assignedDormitory = Asrama::factory()->for($ustadz, 'musyrif')->create();
    $outsideClass = Kelas::factory()->create();
    $wali = Wali::factory()->create();

    Santri::factory()->for($assignedClass)->for($wali)->create(['nis' => 'scope-class']);
    Santri::factory()->for($assignedDormitory)->for($wali)->create(['nis' => 'scope-dormitory']);
    Santri::factory()->for($outsideClass)->for($wali)->create(['nis' => 'scope-outside']);
    $ustadz->kelas()->attach($assignedClass);

    $actualNis = app(SantriAccessService::class)
        ->santriScope($user)
        ->orderBy('nis')
        ->pluck('nis')
        ->all();

    expect($actualNis)->toBe($expectedNis);
})->with([
    'admin sees all' => [Role::Admin, ['scope-class', 'scope-dormitory', 'scope-outside']],
    'pimpinan sees all' => [Role::Pimpinan, ['scope-class', 'scope-dormitory', 'scope-outside']],
    'kepala pengasuhan sees all' => [Role::KepalaPengasuhan, ['scope-class', 'scope-dormitory', 'scope-outside']],
    'bendahara sees all' => [Role::Bendahara, ['scope-class', 'scope-dormitory', 'scope-outside']],
    'ustadz sees assigned class and dormitory only' => [Role::Ustadz, ['scope-class', 'scope-dormitory']],
    'wali has no staff scope' => [Role::Wali, []],
]);

it('AC-02.3 checks wali ownership for every role', function (Role $role, bool $isOwner) {
    $user = User::factory()->create(['role' => $role]);
    $wali = Wali::factory()->for($user)->create();
    $santri = Santri::factory()->for($wali)->create();

    expect(app(SantriAccessService::class)->waliOwnsSantri($user, $santri->id))
        ->toBe($isOwner);
})->with([
    'admin is not a wali owner' => [Role::Admin, false],
    'pimpinan is not a wali owner' => [Role::Pimpinan, false],
    'kepala pengasuhan is not a wali owner' => [Role::KepalaPengasuhan, false],
    'bendahara is not a wali owner' => [Role::Bendahara, false],
    'ustadz is not a wali owner' => [Role::Ustadz, false],
    'wali owns own santri' => [Role::Wali, true],
]);

it('AC-02.3 does not treat another wali santri as owned', function () {
    $user = User::factory()->create(['role' => Role::Wali]);
    $wali = Wali::factory()->for($user)->create();
    $otherWali = Wali::factory()->create();
    $santri = Santri::factory()->for($otherWali)->create();

    expect(app(SantriAccessService::class)->waliOwnsSantri($user, $santri->id))
        ->toBeFalse();
});
