<?php

use App\Models\User;
use App\Services\Pluggy\FakePluggyClient;

beforeEach(function () {
    // The 15th always has a fixed entry in the simulated data, so "HOJE" exists.
    $this->travelTo('2026-11-15 12:00:00');
});

// Task 5.4: login → Bancos → Sincronizar agora (simulated Pluggy) → Transações lists the items.
test('the owner logs in, syncs the banks and sees the transactions', function () {
    config()->set('services.pluggy.fake', true);
    $user = User::factory()->create(['email' => 'owner@buggcoin.test']);
    $this->artisan('bank:connect', ['itemId' => FakePluggyClient::ITEM_ALFA])->assertSuccessful();

    $page = visit('/login')->on()->iPhone14Pro()->inDarkMode();

    $page->screenshot(filename: 'login')
        ->fill('email', $user->email)
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/dashboard')
        ->screenshot(filename: 'home')
        ->click('[data-test="tab-Bancos"]')
        ->assertPathIs('/banks')
        ->assertSee('Banco Alfa')
        ->assertSee('Ainda não sincronizado')
        ->press('Sincronizar agora')
        ->waitForText('transações no mês')
        ->screenshot(filename: 'banks')
        ->click('[data-test="tab-Transações"]')
        ->assertPathIs('/transactions')
        ->assertSee('HOJE · 15 NOV')
        ->assertSee('Banco Alfa')
        ->assertNoJavaScriptErrors()
        ->screenshot(filename: 'transactions');
});

test('privacy mode hides every amount', function () {
    config()->set('services.pluggy.fake', true);
    $this->artisan('bank:demo')->assertSuccessful();
    $this->actingAs(User::factory()->create());

    visit('/transactions')->on()->iPhone14Pro()->inDarkMode()
        ->assertSee('R$')
        ->click('[data-test="privacy-mobile"]')
        ->assertSee('R$ ••••')
        ->assertNoJavaScriptErrors()
        ->screenshot(filename: 'transactions-private');
});

test('Início shows the month summary', function () {
    config()->set('services.pluggy.fake', true);
    $this->artisan('bank:demo')->assertSuccessful();
    $this->actingAs(User::factory()->create());

    visit('/dashboard')->on()->iPhone14Pro()->inDarkMode()
        ->assertSee('LIVRE PARA GASTAR ATÉ O FIM DO MÊS')
        ->assertSee('DESTAQUES')
        ->assertSee('RITMO DO MÊS')
        ->assertSee('ONDE FOI O DINHEIRO')
        ->assertNoJavaScriptErrors()
        ->screenshot(filename: 'home-summary');
});
